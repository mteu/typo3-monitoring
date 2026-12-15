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

namespace mteu\Monitoring\Tests\Unit\Fixtures\Scheduler;

use mteu\Monitoring\Provider\Scheduler\SchedulerTask;
use mteu\Monitoring\Provider\Scheduler\SchedulerTaskRepository;

/**
 * SchedulerTaskRepositoryStub.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
final readonly class SchedulerTaskRepositoryStub implements SchedulerTaskRepository
{
    /**
     * @param int $overdueCount overdue tasks counted regardless of the cutoff passed in
     * @param list<SchedulerTask> $failedSample
     * @param list<SchedulerTask> $overdueSample
     * @param list<string> $failingQueries names of repository methods that throw instead of answering
     * @param list<int> $nextExecutions next execution times of enabled tasks, counted as overdue when before the cutoff
     */
    public function __construct(
        private int $failedCount = 0,
        private int $overdueCount = 0,
        private array $failedSample = [],
        private array $overdueSample = [],
        private bool $hasRunningTask = false,
        private array $failingQueries = [],
        private array $nextExecutions = [],
    ) {}

    public function countFailedTasks(): int
    {
        $this->failIfConfigured(__FUNCTION__);

        return $this->failedCount;
    }

    public function countOverdueTasks(int $overdueBefore): int
    {
        $this->failIfConfigured(__FUNCTION__);

        $overdueByCutoff = array_filter(
            $this->nextExecutions,
            static fn(int $nextExecution): bool => $nextExecution > 0 && $nextExecution < $overdueBefore,
        );

        return $this->overdueCount + count($overdueByCutoff);
    }

    public function hasRunningTask(): bool
    {
        $this->failIfConfigured(__FUNCTION__);

        return $this->hasRunningTask;
    }

    public function getFailedTaskSample(int $limit): array
    {
        $this->failIfConfigured(__FUNCTION__);

        return array_slice($this->failedSample, 0, $limit);
    }

    public function getOverdueTaskSample(int $overdueBefore, int $limit): array
    {
        $this->failIfConfigured(__FUNCTION__);

        return array_slice($this->overdueSample, 0, $limit);
    }

    private function failIfConfigured(string $query): void
    {
        if (in_array($query, $this->failingQueries, true)) {
            throw new \RuntimeException(sprintf('%s query failed', $query), 1783028166);
        }
    }
}
