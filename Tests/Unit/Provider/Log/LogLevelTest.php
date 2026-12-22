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
use PHPUnit\Framework;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[Framework\Attributes\CoversClass(LogLevel::class)]
final class LogLevelTest extends Framework\TestCase
{
    /**
     * @return \Generator<string, array{LogLevel, int}>
     */
    public static function rfc5424Ranks(): \Generator
    {
        yield 'emergency' => [LogLevel::Emergency, 0];
        yield 'alert' => [LogLevel::Alert, 1];
        yield 'critical' => [LogLevel::Critical, 2];
        yield 'error' => [LogLevel::Error, 3];
        yield 'warning' => [LogLevel::Warning, 4];
        yield 'notice' => [LogLevel::Notice, 5];
        yield 'info' => [LogLevel::Info, 6];
        yield 'debug' => [LogLevel::Debug, 7];
    }

    #[Test]
    #[DataProvider('rfc5424Ranks')]
    public function rankMatchesTheRfc5424SeverityThatTypo3Persists(LogLevel $level, int $expectedRank): void
    {
        self::assertSame($expectedRank, $level->rank());
    }

    /**
     * @return \Generator<string, array{LogLevel, LogLevel, bool}>
     */
    public static function severityComparisons(): \Generator
    {
        yield 'more severe level passes' => [LogLevel::Critical, LogLevel::Error, true];
        yield 'same level passes' => [LogLevel::Error, LogLevel::Error, true];
        yield 'less severe level fails' => [LogLevel::Warning, LogLevel::Error, false];
        yield 'emergency passes every floor' => [LogLevel::Emergency, LogLevel::Debug, true];
        yield 'debug fails every other floor' => [LogLevel::Debug, LogLevel::Info, false];
    }

    #[Test]
    #[DataProvider('severityComparisons')]
    public function isAtLeastAsSevereAsComparesBySeverity(LogLevel $level, LogLevel $floor, bool $expected): void
    {
        self::assertSame($expected, $level->isAtLeastAsSevereAs($floor));
    }
}
