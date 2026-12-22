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
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
final readonly class LogLevelCount
{
    /**
     * @throws \InvalidArgumentException
     */
    public function __construct(
        public LogLevel $level,
        public int $count,
    ) {
        if ($count < 0) {
            throw new \InvalidArgumentException(
                sprintf('A log entry count cannot be negative, %d given.', $count),
                1795262401,
            );
        }
    }
}
