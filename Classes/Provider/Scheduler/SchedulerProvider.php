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

namespace mteu\Monitoring\Provider\Scheduler;

use mteu\Monitoring\Configuration\Provider\SchedulerProviderConfiguration;
use mteu\Monitoring\Provider\MonitoringProvider;
use mteu\Monitoring\Result\MonitoringResult;
use mteu\Monitoring\Result\Result;
use mteu\Monitoring\Result\Status;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Routing\UriBuilder as BackendUriBuilder;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * SchedulerMonitoringProvider.
 *
 * Monitors the health of the TYPO3 scheduler with three sub-results:
 *
 *   1. heartbeat: Is cron still invoking the scheduler at all?
 *   2. failed tasks: Did any enabled task record an execution failure?
 *   3. overdue tasks: Is a scheduled task long past its next execution time?
 *
 * @internal
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
final readonly class SchedulerProvider implements MonitoringProvider
{
    /**
     * Number of failing/overdue task descriptions included in a reason to keep
     * the output readable on installations with many tasks.
     */
    private const int SAMPLE_SIZE = 5;

    private const string SCHEDULER_TABLENAME = 'tx_scheduler_task';

    private const string LOCALLANG_FILE = 'LLL:EXT:monitoring/Resources/Private/Language/locallang.be.xlf';

    public function __construct(
        private SchedulerProviderConfiguration $configuration,
        private SchedulerTaskRepository $taskRepository,
        private SchedulerHeartbeat $heartbeat,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private Router $router,
        private BackendUriBuilder $backendUriBuilder,
        private LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function getName(): string
    {
        return 'Scheduler';
    }

    public function getDescription(): string
    {
        return 'Monitors the TYPO3 scheduler: whether cron still triggers it (heartbeat), '
            . 'whether any enabled task recorded an execution failure, and whether any '
            . 'scheduled task is overdue (manually-triggered tasks are excluded). '
            . 'Inactive when the scheduler extension is not installed.';
    }

    public function isEnabled(): bool
    {
        return $this->configuration->isEnabled();
    }

    public function isActive(): bool
    {
        return ExtensionManagementUtility::isLoaded('scheduler');
    }

    public function execute(): Result
    {
        $result = new MonitoringResult($this->getName(), Status::Healthy);

        $result->addSubResult($this->checkHeartbeat());
        $result->addSubResult($this->checkOverdueTasks());
        $result->addSubResult($this->checkFailedTasks());

        if (!$result->isHealthy()) {
            $result->setReason($this->translate('provider.scheduler.unhealthy'));
        }

        return $result;
    }

    private function checkHeartbeat(): Result
    {
        if (!$this->configuration->isHeartbeatCheckEnabled()) {
            return new MonitoringResult('Scheduler', Status::Healthy, $this->translate('provider.scheduler.heartbeat.disabled'));
        }

        try {
            $hasRunningTask = $this->taskRepository->hasRunningTask();
        } catch (\Throwable $exception) {
            return $this->reportQueryFailure('Scheduler', $exception);
        }

        if ($hasRunningTask) {
            return new MonitoringResult('Scheduler', Status::Healthy, $this->translate('provider.scheduler.heartbeat.running'));
        }

        $lastRun = $this->heartbeat->getLastRunEndTime();

        if ($lastRun === null) {
            return new MonitoringResult(
                'Scheduler',
                Status::Unhealthy,
                $this->translate('provider.scheduler.heartbeat.noRun'),
            );
        }

        $age = $this->clock->now()->getTimestamp() - $lastRun;

        if ($age > $this->configuration->heartbeatThreshold) {
            return new MonitoringResult(
                'Scheduler',
                $this->configuration->heartbeatStaleSeverity,
                $this->translate(
                    'provider.scheduler.heartbeat.stale',
                    $this->formatAge($age),
                    date(\DateTimeInterface::ATOM, $lastRun),
                    $this->configuration->heartbeatThreshold,
                ),
            );
        }

        return new MonitoringResult(
            'Scheduler',
            Status::Healthy,
            $this->translate('provider.scheduler.heartbeat.ok', date(\DateTimeInterface::ATOM, $lastRun)),
        );
    }

    private function checkFailedTasks(): Result
    {
        try {
            $count = $this->taskRepository->countFailedTasks();
        } catch (\Throwable $exception) {
            return $this->reportQueryFailure('Failed Tasks', $exception);
        }

        if ($count === 0) {
            return new MonitoringResult('Failed Tasks', Status::Healthy, $this->translate('provider.scheduler.failed.none'));
        }

        return new MonitoringResult(
            'Failed Tasks',
            Status::Unhealthy,
            $this->translate(
                $count > 1 ? 'provider.scheduler.failed.plural' : 'provider.scheduler.failed.singular',
                $count,
                $this->renderSampleList($this->safeFailedSample()),
            ),
        );
    }

    private function checkOverdueTasks(): Result
    {
        if (!$this->configuration->isOverdueCheckEnabled()) {
            return new MonitoringResult('Overdue Tasks', Status::Healthy, $this->translate('provider.scheduler.overdue.disabled'));
        }

        $overdueBefore = $this->clock->now()->getTimestamp() - $this->configuration->overdueThreshold;

        try {
            $count = $this->taskRepository->countOverdueTasks($overdueBefore);
        } catch (\Throwable $exception) {
            return $this->reportQueryFailure('Overdue Tasks', $exception);
        }

        if ($count === 0) {
            return new MonitoringResult('Overdue Tasks', Status::Healthy, $this->translate('provider.scheduler.overdue.none'));
        }

        return new MonitoringResult(
            'Overdue Tasks',
            $this->configuration->overdueSeverity,
            $this->translate(
                $count > 1 ? 'provider.scheduler.overdue.plural' : 'provider.scheduler.overdue.singular',
                $count,
                $this->configuration->overdueThreshold,
                $this->renderSampleList($this->safeOverdueSample($overdueBefore)),
            ),
        );
    }

    /**
     * @return list<string>
     */
    private function safeFailedSample(): array
    {
        try {
            return $this->renderSample($this->taskRepository->getFailedTaskSample(self::SAMPLE_SIZE));
        } catch (\Throwable $exception) {
            $this->logger->warning('Could not fetch failed scheduler task sample.', [
                'exception' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @return list<string>
     */
    private function safeOverdueSample(int $overdueBefore): array
    {
        try {
            return $this->renderSample($this->taskRepository->getOverdueTaskSample($overdueBefore, self::SAMPLE_SIZE));
        } catch (\Throwable $exception) {
            $this->logger->warning('Could not fetch overdue scheduler task sample.', [
                'exception' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @param list<SchedulerTask> $tasks
     * @return list<string>
     */
    private function renderSample(array $tasks): array
    {
        $labels = [];

        foreach ($tasks as $task) {
            // The label is derived from the user-controlled tx_scheduler_task.description column.
            $labels[] = $this->renderEditLink(
                $task->uid,
                $task->getLabel()
            ) ?? $this->escapeHtml($task->getLabel());
        }

        return $labels;
    }

    /**
     * @param list<string> $sample
     */
    private function renderSampleList(array $sample): string
    {
        if ($sample === []) {
            return '.';
        }

        $items = array_map(
            static fn(string $item): string => '<li>' . $item . '</li>',
            $sample,
        );

        return ':<ul>' . implode('', $items) . '</ul>';
    }

    private function reportQueryFailure(string $name, \Throwable $exception): Result
    {
        $this->logger->error('Scheduler monitoring query failed.', [
            'check' => $name,
            'exceptionClass' => $exception::class,
            'exception' => $exception->getMessage(),
        ]);

        return new MonitoringResult(
            $name,
            Status::Unhealthy,
            $this->translate('provider.scheduler.queryFailure', $exception::class),
        );
    }

    private function translate(string $key, int|float|string ...$args): string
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

    private function formatAge(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);
        $hours = intdiv($minutes, 60);
        $days = intdiv($hours, 24);

        $remMinutes = $minutes % 60;
        $remHours = $hours % 24;

        $parts = match (true) {
            $days > 0 => $remHours > 0 ? [[$days, 'day'], [$remHours, 'hour']] : [[$days, 'day']],
            $hours > 0 => $remMinutes > 0 ? [[$hours, 'hour'], [$remMinutes, 'minute']] : [[$hours, 'hour']],
            $minutes > 0 => [[$minutes, 'minute']],
            default => [[$seconds, 'second']],
        };

        $rendered = array_map(
            fn(array $part): string => $part[0] . ' ' . $this->translateAgeUnit($part[1], $part[0]),
            $parts,
        );

        return implode(' ' . $this->translate('provider.scheduler.age.and') . ' ', $rendered);
    }

    private function translateAgeUnit(string $unit, int $value): string
    {
        return $this->translate('provider.scheduler.age.' . $unit . '.' . ($value === 1 ? 'one' : 'other'));
    }

    public function renderEditLink(int $uid, string $label): ?string
    {
        $uri = $this->buildEditLink($uid);

        if ($uri === null) {
            return null;
        }

        return sprintf(
            '<a href="%s">%s</a>',
            $this->escapeHtml($uri),
            $this->escapeHtml($label),
        );
    }

    private function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5);
    }

    public function buildEditLink(int $uid): ?string
    {
        try {
            if (!$this->router->hasRoute('scheduler_manage')) {
                // v14+: scheduler tasks are real DB records edited via record_edit.
                return (string)$this->backendUriBuilder->buildUriFromRoute('record_edit', [
                    'edit' => [self::SCHEDULER_TABLENAME => [$uid => 'edit']],
                ]);
            }

            // v13: dedicated scheduler module route.
            return (string)$this->backendUriBuilder->buildUriFromRoute('scheduler_manage', [
                'action' => 'edit',
                'uid' => $uid,
            ]);
        } catch (RouteNotFoundException $exception) {
            $this->logger->warning('Could not build scheduler task edit link.', [
                'uid' => $uid,
                'exception' => $exception->getMessage(),
            ]);

            return null;
        }
    }
}
