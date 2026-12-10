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

namespace mteu\Monitoring\Tests\Unit\Provider\Log;

use mteu\Monitoring\Configuration\Provider\LogProviderConfiguration;
use mteu\Monitoring\Provider\Log\InvalidLogProviderSetting;
use mteu\Monitoring\Provider\Log\LogLevel;
use mteu\Monitoring\Provider\Log\LogLevelCount;
use mteu\Monitoring\Provider\Log\LogProvider;
use mteu\Monitoring\Result\MonitoringResult;
use mteu\Monitoring\Result\Status;
use mteu\Monitoring\Tests\Unit\Fixtures\Language\XliffLanguageServiceFactoryTrait;
use mteu\Monitoring\Tests\Unit\Fixtures\Log\LogEntryRepositoryStub;
use PHPUnit\Framework;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\MockClock;

/**
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[Framework\Attributes\CoversClass(LogProvider::class)]
#[Framework\Attributes\UsesClass(LogProviderConfiguration::class)]
#[Framework\Attributes\UsesClass(InvalidLogProviderSetting::class)]
#[Framework\Attributes\UsesClass(LogLevel::class)]
#[Framework\Attributes\UsesClass(LogLevelCount::class)]
#[Framework\Attributes\UsesClass(MonitoringResult::class)]
#[Framework\Attributes\UsesClass(Status::class)]
final class LogProviderTest extends Framework\TestCase
{
    use XliffLanguageServiceFactoryTrait;

    private const int NOW = 1_700_000_000;

    #[Test]
    public function itIsDisabledByDefault(): void
    {
        self::assertFalse($this->createProvider()->isEnabled());
    }

    #[Test]
    public function itIsEnabledWhenSwitchedOnInConfiguration(): void
    {
        $provider = $this->createProvider(new LogProviderConfiguration(enabled: true));

        self::assertTrue($provider->isEnabled());
    }

    #[Test]
    public function itIsAlwaysActiveBecauseSysLogIsACoreTable(): void
    {
        self::assertTrue($this->createProvider()->isActive());
    }

    #[Test]
    public function itReportsHealthyWhenNoEntriesWereLogged(): void
    {
        $result = $this->createProvider()->execute();

        self::assertSame(Status::Healthy, $result->getStatus());
        self::assertSame('Logs', $result->getName());
        self::assertSame(
            'No log entries at level "error" or worse within the last 900 seconds.',
            $result->getReason(),
        );
    }

    #[Test]
    public function itQueriesTheConfiguredTimeWindowEndingNow(): void
    {
        $repository = new LogEntryRepositoryStub();

        $this->createProvider(new LogProviderConfiguration(timeWindow: 300), $repository)->execute();

        self::assertSame(self::NOW - 300, $repository->requestedSince());
    }

    #[Test]
    public function itReportsDegradedForAnErrorEntryByDefault(): void
    {
        $result = $this->createProvider(counts: [new LogLevelCount(LogLevel::Error, 1)])->execute();

        self::assertSame(Status::Degraded, $result->getStatus());
        self::assertSame(
            '1 log entries at level "error" or worse within the last 900 seconds (error: 1).',
            $result->getReason(),
        );
    }

    #[Test]
    public function itReportsOnlyDegradedForCriticalEntriesWhileTheUnhealthyTierIsOff(): void
    {
        $result = $this->createProvider(counts: [new LogLevelCount(LogLevel::Critical, 5)])->execute();

        self::assertSame(Status::Degraded, $result->getStatus());
    }

    #[Test]
    public function itReportsUnhealthyOnceTheOptInUnhealthyLevelIsReached(): void
    {
        $result = $this->createProvider(
            new LogProviderConfiguration(unhealthyLevel: 'critical'),
            counts: [new LogLevelCount(LogLevel::Critical, 1), new LogLevelCount(LogLevel::Error, 2)],
        )->execute();

        self::assertSame(Status::Unhealthy, $result->getStatus());
        self::assertSame(
            '1 log entries at level "critical" or worse within the last 900 seconds (critical: 1, error: 2).',
            $result->getReason(),
        );
    }

    #[Test]
    public function itFallsBackToDegradedWhenOnlyEntriesBelowTheUnhealthyLevelExist(): void
    {
        $result = $this->createProvider(
            new LogProviderConfiguration(unhealthyLevel: 'critical'),
            counts: [new LogLevelCount(LogLevel::Error, 3)],
        )->execute();

        self::assertSame(Status::Degraded, $result->getStatus());
    }

    #[Test]
    public function itStaysHealthyBelowTheMinimumNumberOfEntries(): void
    {
        $result = $this->createProvider(
            new LogProviderConfiguration(minimumEntries: 5),
            counts: [new LogLevelCount(LogLevel::Error, 4)],
        )->execute();

        self::assertSame(Status::Healthy, $result->getStatus());
        self::assertSame(
            '4 log entries at level "error" or worse within the last 900 seconds (error: 4). This is below the minimum of 5.',
            $result->getReason(),
        );
    }

    #[Test]
    public function itSumsAllLevelsAtOrAboveTheThresholdTowardsTheMinimum(): void
    {
        $result = $this->createProvider(
            new LogProviderConfiguration(minimumEntries: 3),
            counts: [
                new LogLevelCount(LogLevel::Alert, 1),
                new LogLevelCount(LogLevel::Critical, 1),
                new LogLevelCount(LogLevel::Error, 1),
            ],
        )->execute();

        self::assertSame(Status::Degraded, $result->getStatus());
    }

    #[Test]
    public function itIgnoresEntriesLessSevereThanTheDegradedLevel(): void
    {
        $result = $this->createProvider(counts: [new LogLevelCount(LogLevel::Warning, 10)])->execute();

        self::assertSame(Status::Healthy, $result->getStatus());
    }

    /**
     * @return \Generator<string, array{string, string, LogLevel}>
     */
    public static function thresholdCombinations(): \Generator
    {
        yield 'degraded only' => ['error', '', LogLevel::Error];
        yield 'unhealthy only' => ['', 'critical', LogLevel::Critical];
        yield 'degraded less severe than unhealthy' => ['warning', 'critical', LogLevel::Warning];
        yield 'degraded more severe than unhealthy' => ['alert', 'error', LogLevel::Error];
    }

    #[Test]
    #[DataProvider('thresholdCombinations')]
    public function itQueriesFromTheLeastSevereConfiguredLevel(
        string $degradedLevel,
        string $unhealthyLevel,
        LogLevel $expectedLeastSevereLevel,
    ): void {
        $repository = new LogEntryRepositoryStub();

        $this->createProvider(
            new LogProviderConfiguration(degradedLevel: $degradedLevel, unhealthyLevel: $unhealthyLevel),
            $repository,
        )->execute();

        self::assertSame($expectedLeastSevereLevel, $repository->requestedLeastSevereLevel());
    }

    #[Test]
    public function itAcceptsLevelNamesInAnyCaseAndWithSurroundingWhitespace(): void
    {
        $result = $this->createProvider(
            new LogProviderConfiguration(degradedLevel: ' Critical '),
            counts: [new LogLevelCount(LogLevel::Critical, 1)],
        )->execute();

        self::assertSame(Status::Degraded, $result->getStatus());
    }

    #[Test]
    public function itReportsHealthyWithoutQueryingWhenBothTiersAreDisabled(): void
    {
        $repository = new LogEntryRepositoryStub([new LogLevelCount(LogLevel::Emergency, 1)]);

        $result = $this->createProvider(new LogProviderConfiguration(degradedLevel: ''), $repository)->execute();

        self::assertSame(Status::Healthy, $result->getStatus());
        self::assertNull($repository->requestedSince());
        self::assertStringContainsString('disabled', (string)$result->getReason());
    }

    /**
     * @return \Generator<string, array{LogProviderConfiguration, string}>
     */
    public static function invalidConfigurations(): \Generator
    {
        yield 'unknown degraded level' => [new LogProviderConfiguration(degradedLevel: 'fatal'), 'degradedLevel'];
        yield 'unknown unhealthy level' => [new LogProviderConfiguration(unhealthyLevel: 'oops'), 'unhealthyLevel'];
        yield 'zero time window' => [new LogProviderConfiguration(timeWindow: 0), 'timeWindow'];
        yield 'negative minimum entries' => [new LogProviderConfiguration(minimumEntries: -1), 'minimumEntries'];
    }

    #[Test]
    #[DataProvider('invalidConfigurations')]
    public function itReportsAMisconfigurationAsDegradedWithoutQuerying(
        LogProviderConfiguration $configuration,
        string $expectedSetting,
    ): void {
        $repository = new LogEntryRepositoryStub();

        $result = $this->createProvider($configuration, $repository)->execute();

        self::assertSame(Status::Degraded, $result->getStatus());
        self::assertStringContainsString('"' . $expectedSetting . '"', (string)$result->getReason());
        self::assertNull($repository->requestedSince());
    }

    #[Test]
    public function itEscapesTheInvalidValueInTheReason(): void
    {
        $result = $this->createProvider(
            new LogProviderConfiguration(degradedLevel: '<script>alert(1)</script>'),
        )->execute();

        $reason = (string)$result->getReason();

        self::assertStringNotContainsString('<script>', $reason);
        self::assertStringContainsString('&lt;script&gt;', $reason);
    }

    /**
     * @param list<LogLevelCount> $counts
     */
    private function createProvider(
        LogProviderConfiguration $configuration = new LogProviderConfiguration(),
        ?LogEntryRepositoryStub $repository = null,
        array $counts = [],
    ): LogProvider {
        return new LogProvider(
            configuration: $configuration,
            logEntryRepository: $repository ?? new LogEntryRepositoryStub($counts),
            clock: new MockClock((new \DateTimeImmutable())->setTimestamp(self::NOW)),
            languageServiceFactory: $this->createEnglishLanguageServiceFactory(),
        );
    }
}
