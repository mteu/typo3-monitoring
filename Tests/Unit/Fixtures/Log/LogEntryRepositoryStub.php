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

namespace mteu\Monitoring\Tests\Unit\Fixtures\Log;

use mteu\Monitoring\Provider\Log\LogEntryRepository;
use mteu\Monitoring\Provider\Log\LogLevel;
use mteu\Monitoring\Provider\Log\LogLevelCount;

/**
 * Returns preset counts filtered like the real gateway, and records the arguments of the last query.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
final class LogEntryRepositoryStub implements LogEntryRepository
{
    private ?int $requestedSince = null;

    private ?LogLevel $requestedLeastSevereLevel = null;

    /**
     * @param list<LogLevelCount> $counts most severe first
     */
    public function __construct(
        private readonly array $counts = [],
    ) {}

    public function countEntriesPerLevelSince(int $since, LogLevel $leastSevereLevel): array
    {
        $this->requestedSince = $since;
        $this->requestedLeastSevereLevel = $leastSevereLevel;

        return array_values(array_filter(
            $this->counts,
            static fn(LogLevelCount $count): bool => $count->level->isAtLeastAsSevereAs($leastSevereLevel),
        ));
    }

    public function requestedSince(): ?int
    {
        return $this->requestedSince;
    }

    public function requestedLeastSevereLevel(): ?LogLevel
    {
        return $this->requestedLeastSevereLevel;
    }
}
