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

/**
 * Read access to persisted log entries. Each method maps to one access pattern.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
interface LogEntryRepository
{
    /**
     * Counts entries logged at or after `$since` (Unix timestamp, inclusive) whose level is at least as severe as
     * `$leastSevereLevel`.
     *
     * @return list<LogLevelCount> One count per level that occurred, most severe first. Levels without entries are
     *                             omitted.
     */
    public function countEntriesPerLevelSince(int $since, LogLevel $leastSevereLevel): array;
}
