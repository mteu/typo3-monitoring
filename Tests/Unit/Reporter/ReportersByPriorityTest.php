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

namespace mteu\Monitoring\Tests\Unit\Reporter;

use mteu\Monitoring\Reporter\ReportersByPriority;
use mteu\Monitoring\Tests\Unit\Fixtures\Reporter\ReporterStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ReportersByPriorityTest.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(ReportersByPriority::class)]
final class ReportersByPriorityTest extends TestCase
{
    #[Test]
    public function iteratesReportersFromHighestToLowestPriority(): void
    {
        $low = new class extends ReporterStub {
            public static function getPriority(): int
            {
                return -100;
            }
        };
        $high = new class extends ReporterStub {
            public static function getPriority(): int
            {
                return 100;
            }
        };
        $neutral = new class extends ReporterStub {
            public static function getPriority(): int
            {
                return 0;
            }
        };

        $subject = new ReportersByPriority([$low, $high, $neutral]);

        self::assertSame([$high, $neutral, $low], $subject->getIterator()->getArrayCopy());
    }

    #[Test]
    public function keepsRegistrationOrderForEqualPriorities(): void
    {
        $first = new class extends ReporterStub {
            public static function getPriority(): int
            {
                return 5;
            }
        };
        $second = new class extends ReporterStub {
            public static function getPriority(): int
            {
                return 5;
            }
        };

        $subject = new ReportersByPriority([$first, $second]);

        self::assertSame([$first, $second], $subject->getIterator()->getArrayCopy());
    }

    #[Test]
    public function acceptsGeneratorsAndRenumbersKeys(): void
    {
        $reporter = new class extends ReporterStub {
            public static function getPriority(): int
            {
                return 0;
            }
        };
        $generator = (static function () use ($reporter): \Generator {
            yield 'named' => $reporter;
        })();

        $subject = new ReportersByPriority($generator);

        self::assertSame([0 => $reporter], $subject->getIterator()->getArrayCopy());
    }

    #[Test]
    public function iteratesNothingWithoutReporters(): void
    {
        self::assertSame([], (new ReportersByPriority([]))->getIterator()->getArrayCopy());
    }
}
