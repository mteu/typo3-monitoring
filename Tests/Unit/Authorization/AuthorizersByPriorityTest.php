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

namespace mteu\Monitoring\Tests\Unit\Authorization;

use mteu\Monitoring\Authorization\AuthorizersByPriority;
use mteu\Monitoring\Tests\Unit\Fixtures\Authorization\AuthorizerStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * AuthorizersByPriorityTest.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(AuthorizersByPriority::class)]
final class AuthorizersByPriorityTest extends TestCase
{
    #[Test]
    public function iteratesAuthorizersFromHighestToLowestPriority(): void
    {
        $low = new class extends AuthorizerStub {
            public static function getPriority(): int
            {
                return -100;
            }
        };
        $high = new class extends AuthorizerStub {
            public static function getPriority(): int
            {
                return 100;
            }
        };
        $neutral = new class extends AuthorizerStub {
            public static function getPriority(): int
            {
                return 0;
            }
        };

        $subject = new AuthorizersByPriority([$low, $high, $neutral]);

        self::assertSame([$high, $neutral, $low], $subject->getIterator()->getArrayCopy());
    }

    #[Test]
    public function keepsRegistrationOrderForEqualPriorities(): void
    {
        $first = new class extends AuthorizerStub {
            public static function getPriority(): int
            {
                return 5;
            }
        };
        $second = new class extends AuthorizerStub {
            public static function getPriority(): int
            {
                return 5;
            }
        };

        $subject = new AuthorizersByPriority([$first, $second]);

        self::assertSame([$first, $second], $subject->getIterator()->getArrayCopy());
    }

    #[Test]
    public function acceptsGeneratorsAndRenumbersKeys(): void
    {
        $authorizer = new class extends AuthorizerStub {
            public static function getPriority(): int
            {
                return 0;
            }
        };
        $generator = (static function () use ($authorizer): \Generator {
            yield 'named' => $authorizer;
        })();

        $subject = new AuthorizersByPriority($generator);

        self::assertSame([0 => $authorizer], $subject->getIterator()->getArrayCopy());
    }

    #[Test]
    public function iteratesNothingWithoutAuthorizers(): void
    {
        self::assertSame([], (new AuthorizersByPriority([]))->getIterator()->getArrayCopy());
    }
}
