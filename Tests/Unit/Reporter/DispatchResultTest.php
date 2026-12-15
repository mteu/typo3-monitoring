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

use mteu\Monitoring\Reporter\DispatchResult;
use mteu\Monitoring\Reporter\NotificationDecision;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * DispatchResultTest.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(DispatchResult::class)]
final class DispatchResultTest extends TestCase
{
    /**
     * @return \Generator<string, array{NotificationDecision, bool, bool}>
     */
    public static function deliveryProvider(): \Generator
    {
        yield 'nothing due, nothing sent' => [NotificationDecision::None, false, false];
        yield 'nothing due, reported as sent' => [NotificationDecision::None, true, false];
        yield 'outage due and delivered' => [NotificationDecision::Unhealthy, true, false];
        yield 'outage due but not delivered' => [NotificationDecision::Unhealthy, false, true];
        yield 'reminder due but not delivered' => [NotificationDecision::Reminder, false, true];
        yield 'recovery due but not delivered' => [NotificationDecision::Recovered, false, true];
    }

    #[Test]
    #[DataProvider('deliveryProvider')]
    public function resultIsUndeliveredOnlyWhenANotificationWasDueButNotDelivered(
        NotificationDecision $decision,
        bool $delivered,
        bool $expectedUndelivered,
    ): void {
        self::assertSame($expectedUndelivered, (new DispatchResult($decision, $delivered))->isUndelivered());
    }
}
