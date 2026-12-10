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

use mteu\Monitoring\Provider\Log\LogLevel;
use mteu\Monitoring\Provider\Log\LogLevelCount;
use PHPUnit\Framework;
use PHPUnit\Framework\Attributes\Test;

/**
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[Framework\Attributes\CoversClass(LogLevelCount::class)]
final class LogLevelCountTest extends Framework\TestCase
{
    #[Test]
    public function itAcceptsZeroEntries(): void
    {
        self::assertSame(0, (new LogLevelCount(LogLevel::Error, 0))->count);
    }

    #[Test]
    public function itThrowsOnANegativeCount(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1795262401);

        new LogLevelCount(LogLevel::Error, -1);
    }
}
