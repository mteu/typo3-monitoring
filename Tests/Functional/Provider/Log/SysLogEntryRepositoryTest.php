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

use mteu\Monitoring\Provider\Log\LogLevel;
use mteu\Monitoring\Provider\Log\LogLevelCount;
use mteu\Monitoring\Provider\Log\SysLogEntryRepository;
use mteu\Monitoring\Tests\Functional\MonitoringFunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Exercises the hand-written query against a real sys_log table: the time boundary, the level filter, and the merge
 * of numeric (DatabaseWriter) and named (direct core writes) level values.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(SysLogEntryRepository::class)]
#[UsesClass(LogLevel::class)]
#[UsesClass(LogLevelCount::class)]
final class SysLogEntryRepositoryTest extends MonitoringFunctionalTestCase
{
    private const int SINCE = 1_700_000_000;

    private SysLogEntryRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new SysLogEntryRepository($this->getConnectionPool());
    }

    #[Test]
    public function itReturnsAnEmptyListWhenNothingWasLogged(): void
    {
        self::assertSame([], $this->repository->countEntriesPerLevelSince(self::SINCE, LogLevel::Error));
    }

    #[Test]
    public function itMergesNumericAndNamedLevelValuesIntoOneCountPerLevel(): void
    {
        $this->insertLogEntry('error');
        $this->insertLogEntry('3');
        $this->insertLogEntry('3');
        $this->insertLogEntry('critical');
        $this->insertLogEntry('2');

        self::assertEquals(
            [new LogLevelCount(LogLevel::Critical, 2), new LogLevelCount(LogLevel::Error, 3)],
            $this->repository->countEntriesPerLevelSince(self::SINCE, LogLevel::Error),
        );
    }

    #[Test]
    public function itExcludesLevelsLessSevereThanRequested(): void
    {
        $this->insertLogEntry('warning');
        $this->insertLogEntry('4');
        $this->insertLogEntry('info');
        $this->insertLogEntry('alert');

        self::assertEquals(
            [new LogLevelCount(LogLevel::Alert, 1)],
            $this->repository->countEntriesPerLevelSince(self::SINCE, LogLevel::Error),
        );
    }

    #[Test]
    public function itIncludesEntriesAtTheBoundaryAndExcludesOlderOnes(): void
    {
        $this->insertLogEntry('error', self::SINCE);
        $this->insertLogEntry('error', self::SINCE - 1);

        self::assertEquals(
            [new LogLevelCount(LogLevel::Error, 1)],
            $this->repository->countEntriesPerLevelSince(self::SINCE, LogLevel::Error),
        );
    }

    #[Test]
    public function itOrdersCountsFromMostToLeastSevere(): void
    {
        $this->insertLogEntry('warning');
        $this->insertLogEntry('emergency');
        $this->insertLogEntry('error');

        $levels = array_map(
            static fn(LogLevelCount $count): LogLevel => $count->level,
            $this->repository->countEntriesPerLevelSince(self::SINCE, LogLevel::Warning),
        );

        self::assertSame([LogLevel::Emergency, LogLevel::Error, LogLevel::Warning], $levels);
    }

    private function insertLogEntry(string $level, int $timestamp = self::SINCE + 60): void
    {
        $this->getConnectionPool()
            ->getConnectionForTable('sys_log')
            ->insert('sys_log', ['level' => $level, 'tstamp' => $timestamp]);
    }
}
