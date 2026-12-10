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

namespace mteu\Monitoring\Tests\Functional\Provider\Log;

use mteu\Monitoring\Configuration\Provider\LogProviderConfiguration;
use mteu\Monitoring\Provider\Log\LogLevel;
use mteu\Monitoring\Provider\Log\LogLevelCount;
use mteu\Monitoring\Provider\Log\LogProvider;
use mteu\Monitoring\Provider\Log\SysLogEntryRepository;
use mteu\Monitoring\Result\Status;
use mteu\Monitoring\Tests\Functional\MonitoringFunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Resolves the provider from the container, so the typed extension configuration mapping, the gateway alias and the
 * clock are the real ones.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(LogProvider::class)]
#[UsesClass(LogProviderConfiguration::class)]
#[UsesClass(SysLogEntryRepository::class)]
#[UsesClass(LogLevel::class)]
#[UsesClass(LogLevelCount::class)]
final class LogProviderTest extends MonitoringFunctionalTestCase
{
    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => self::CACHE_CONFIGURATIONS,
            ],
        ],
        'EXTENSIONS' => [
            'monitoring' => [
                'provider' => [
                    // Values are strings on purpose: that is how the extension configuration module stores them.
                    'mteu\\Monitoring\\Provider\\LogProvider' => [
                        'enabled' => '1',
                        'degradedLevel' => 'error',
                        'unhealthyLevel' => 'critical',
                        'timeWindow' => '900',
                        'minimumEntries' => '1',
                    ],
                ],
            ],
        ],
    ];

    #[Test]
    public function itMapsTheExtensionConfiguration(): void
    {
        $provider = $this->get(LogProvider::class);

        self::assertInstanceOf(LogProvider::class, $provider);
        self::assertTrue($provider->isEnabled());
    }

    #[Test]
    public function itReportsHealthyOnAnEmptySysLog(): void
    {
        self::assertSame(Status::Healthy, $this->get(LogProvider::class)->execute()->getStatus());
    }

    #[Test]
    public function itReportsDegradedForAnUncaughtExceptionAsTheCoreWritesItToSysLog(): void
    {
        // AbstractExceptionHandler::writeLog() stores uncaught exceptions with the level name "error".
        $this->insertRecentLogEntry('error');

        self::assertSame(Status::Degraded, $this->get(LogProvider::class)->execute()->getStatus());
    }

    #[Test]
    public function itReportsUnhealthyForACriticalEntryWrittenByTheDatabaseWriter(): void
    {
        // DatabaseWriter stores the numeric RFC 5424 severity; 2 is "critical".
        $this->insertRecentLogEntry('2');

        self::assertSame(Status::Unhealthy, $this->get(LogProvider::class)->execute()->getStatus());
    }

    private function insertRecentLogEntry(string $level): void
    {
        $this->getConnectionPool()
            ->getConnectionForTable('sys_log')
            ->insert('sys_log', ['level' => $level, 'tstamp' => time() - 10]);
    }
}
