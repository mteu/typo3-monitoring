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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Reads log entries from the core `sys_log` table.
 *
 * The table holds two kinds of rows with different level formats: TYPO3's PSR-3 DatabaseWriter stores the numeric
 * RFC 5424 severity ("3"), while the core's direct writes (uncaught exceptions, PHP errors, backend actions) store the
 * level name ("error"). Both are matched and summed per level.
 *
 * @internal
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[AsAlias(LogEntryRepository::class)]
final readonly class SysLogEntryRepository implements LogEntryRepository
{
    private const string TABLE = 'sys_log';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    public function countEntriesPerLevelSince(int $since, LogLevel $leastSevereLevel): array
    {
        $levels = array_values(array_filter(
            LogLevel::cases(),
            static fn(LogLevel $level): bool => $level->isAtLeastAsSevereAs($leastSevereLevel),
        ));

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        $rows = $queryBuilder
            ->select('level')
            ->addSelectLiteral($queryBuilder->expr()->count('uid', 'entries'))
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->gte(
                    'tstamp',
                    $queryBuilder->createNamedParameter($since, ParameterType::INTEGER),
                ),
                $queryBuilder->expr()->in(
                    'level',
                    $queryBuilder->createNamedParameter($this->listStoredValuesOf($levels), ArrayParameterType::STRING),
                ),
            )
            ->groupBy('level')
            ->executeQuery()
            ->fetchAllAssociative();

        return $this->sumEntriesPerLevel($levels, $rows);
    }

    /**
     * @param list<LogLevel> $levels
     * @return list<string>
     */
    private function listStoredValuesOf(array $levels): array
    {
        $values = [];

        foreach ($levels as $level) {
            $values[] = $level->value;
            $values[] = (string)$level->rank();
        }

        return $values;
    }

    /**
     * @param list<LogLevel> $levels most severe first
     * @param list<array<string, mixed>> $rows
     * @return list<LogLevelCount>
     */
    private function sumEntriesPerLevel(array $levels, array $rows): array
    {
        /** @var array<string, int> $totals */
        $totals = [];

        foreach ($rows as $row) {
            $level = $this->resolveStoredLevel($row['level'] ?? null);
            $entries = $row['entries'] ?? null;

            if ($level === null || !is_numeric($entries)) {
                continue;
            }

            $totals[$level->value] = ($totals[$level->value] ?? 0) + (int)$entries;
        }

        $counts = [];

        foreach ($levels as $level) {
            if (array_key_exists($level->value, $totals)) {
                $counts[] = new LogLevelCount($level, $totals[$level->value]);
            }
        }

        return $counts;
    }

    /**
     * @param mixed $storedLevel raw column value as returned by the database driver
     */
    private function resolveStoredLevel(mixed $storedLevel): ?LogLevel
    {
        if (!is_scalar($storedLevel)) {
            return null;
        }

        $normalized = strtolower(trim((string)$storedLevel));

        foreach (LogLevel::cases() as $level) {
            if ($normalized === $level->value || $normalized === (string)$level->rank()) {
                return $level;
            }
        }

        return null;
    }
}
