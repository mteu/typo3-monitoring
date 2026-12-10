<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS extension "monitoring".
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace mteu\Monitoring\Provider\Log;

use mteu\Monitoring\Configuration\Provider\LogProviderConfiguration;
use mteu\Monitoring\Provider\MonitoringProvider;
use mteu\Monitoring\Result\MonitoringResult;
use mteu\Monitoring\Result\Result;
use mteu\Monitoring\Result\Status;
use Psr\Clock\ClockInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * Counts recent log entries per level and degrades the health status once a configured level is reached.
 *
 * Reasons only ever contain counts per level, never log messages: messages may carry secrets or personal data, and
 * reasons are sent in report emails.
 *
 * @internal
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
final readonly class LogProvider implements MonitoringProvider
{
    private const string LOCALLANG_FILE = 'LLL:EXT:monitoring/Resources/Private/Language/locallang.be.xlf';

    public function __construct(
        private LogProviderConfiguration $configuration,
        private LogEntryRepository $logEntryRepository,
        private ClockInterface $clock,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function getName(): string
    {
        return 'Logs';
    }

    public function getDescription(): string
    {
        return 'Counts log entries in the sys_log table within a sliding time window and reports degraded '
            . '(or unhealthy, if configured) once a configured log level is reached. Uncaught exceptions are '
            . 'covered out of the box; enable the TYPO3 DatabaseWriter for full PSR-3 coverage.';
    }

    public function isEnabled(): bool
    {
        return $this->configuration->isEnabled();
    }

    public function isActive(): bool
    {
        return true;
    }

    public function execute(): Result
    {
        try {
            $degradedFrom = $this->resolveLevel('degradedLevel', $this->configuration->degradedLevel);
            $unhealthyFrom = $this->resolveLevel('unhealthyLevel', $this->configuration->unhealthyLevel);
            $this->rejectNonPositive('timeWindow', $this->configuration->timeWindow);
            $this->rejectNonPositive('minimumEntries', $this->configuration->minimumEntries);
        } catch (InvalidLogProviderSetting $exception) {
            // A typo in the settings must stay visible without causing an HTTP 503 for the whole instance.
            return new MonitoringResult(
                $this->getName(),
                Status::Degraded,
                $this->translate(
                    'provider.log.invalidSetting',
                    $this->escapeHtml($exception->value),
                    $exception->setting,
                ),
            );
        }

        $leastSevereLevel = $this->selectLeastSevere($degradedFrom, $unhealthyFrom);

        if ($leastSevereLevel === null) {
            return new MonitoringResult($this->getName(), Status::Healthy, $this->translate('provider.log.disabled'));
        }

        $counts = $this->logEntryRepository->countEntriesPerLevelSince(
            $this->clock->now()->getTimestamp() - $this->configuration->timeWindow,
            $leastSevereLevel,
        );

        if ($unhealthyFrom !== null && $this->reachesMinimum($counts, $unhealthyFrom)) {
            return $this->reportThresholdReached(Status::Unhealthy, $unhealthyFrom, $counts);
        }

        if ($degradedFrom !== null && $this->reachesMinimum($counts, $degradedFrom)) {
            return $this->reportThresholdReached(Status::Degraded, $degradedFrom, $counts);
        }

        return $this->reportBelowThreshold($leastSevereLevel, $counts);
    }

    /**
     * @throws InvalidLogProviderSetting
     */
    private function resolveLevel(string $setting, string $configuredValue): ?LogLevel
    {
        $normalized = strtolower(trim($configuredValue));

        if ($normalized === '') {
            return null;
        }

        return LogLevel::tryFrom($normalized) ?? throw new InvalidLogProviderSetting($setting, $configuredValue);
    }

    /**
     * @throws InvalidLogProviderSetting
     */
    private function rejectNonPositive(string $setting, int $configuredValue): void
    {
        if ($configuredValue < 1) {
            throw new InvalidLogProviderSetting($setting, (string)$configuredValue);
        }
    }

    private function selectLeastSevere(?LogLevel $first, ?LogLevel $second): ?LogLevel
    {
        if ($first === null || $second === null) {
            return $first ?? $second;
        }

        return $first->isAtLeastAsSevereAs($second) ? $second : $first;
    }

    /**
     * @param list<LogLevelCount> $counts
     */
    private function reachesMinimum(array $counts, LogLevel $threshold): bool
    {
        return $this->sumEntriesAtLeastAsSevereAs($counts, $threshold) >= $this->configuration->minimumEntries;
    }

    /**
     * @param list<LogLevelCount> $counts
     */
    private function sumEntriesAtLeastAsSevereAs(array $counts, LogLevel $threshold): int
    {
        $sum = 0;

        foreach ($counts as $count) {
            if ($count->level->isAtLeastAsSevereAs($threshold)) {
                $sum += $count->count;
            }
        }

        return $sum;
    }

    /**
     * @param list<LogLevelCount> $counts
     */
    private function reportThresholdReached(Status $status, LogLevel $threshold, array $counts): Result
    {
        return new MonitoringResult(
            $this->getName(),
            $status,
            $this->translate(
                'provider.log.reached',
                $this->sumEntriesAtLeastAsSevereAs($counts, $threshold),
                $threshold->value,
                $this->configuration->timeWindow,
                $this->renderBreakdown($counts),
            ),
        );
    }

    /**
     * @param list<LogLevelCount> $counts
     */
    private function reportBelowThreshold(LogLevel $leastSevereLevel, array $counts): Result
    {
        $sum = $this->sumEntriesAtLeastAsSevereAs($counts, $leastSevereLevel);

        if ($sum === 0) {
            return new MonitoringResult(
                $this->getName(),
                Status::Healthy,
                $this->translate('provider.log.none', $leastSevereLevel->value, $this->configuration->timeWindow),
            );
        }

        return new MonitoringResult(
            $this->getName(),
            Status::Healthy,
            $this->translate(
                'provider.log.belowMinimum',
                $sum,
                $leastSevereLevel->value,
                $this->configuration->timeWindow,
                $this->renderBreakdown($counts),
                $this->configuration->minimumEntries,
            ),
        );
    }

    /**
     * @param list<LogLevelCount> $counts
     */
    private function renderBreakdown(array $counts): string
    {
        return implode(', ', array_map(
            static fn(LogLevelCount $count): string => $count->level->value . ': ' . $count->count,
            $counts,
        ));
    }

    private function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5);
    }

    private function translate(string $key, int|string ...$args): string
    {
        $label = $this->getLanguageService()->sL(self::LOCALLANG_FILE . ':' . $key);

        return $args === [] ? $label : sprintf($label, ...$args);
    }

    private function getLanguageService(): LanguageService
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;

        if ($backendUser instanceof BackendUserAuthentication) {
            return $this->languageServiceFactory->createFromUserPreferences($backendUser);
        }

        return $this->languageServiceFactory->createFromUserPreferences(null);
    }
}
