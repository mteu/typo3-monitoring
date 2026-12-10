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

namespace mteu\Monitoring\Tests\Functional\Configuration;

use mteu\Monitoring\Authorization\AdminUserAuthorizer;
use mteu\Monitoring\Authorization\Authorizer;
use mteu\Monitoring\Authorization\AuthorizersByPriority;
use mteu\Monitoring\Authorization\TokenAuthorizer;
use mteu\Monitoring\Reporter\EmailReporter;
use mteu\Monitoring\Tests\Functional\MonitoringFunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * ConfiguredPriorityTest.
 *
 * The admin user authorizer's configured 50 beats the token authorizer's default of 10. The token authorizer
 * therefore only comes first if its configured 100 is actually read.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(AuthorizersByPriority::class)]
#[CoversClass(TokenAuthorizer::class)]
#[CoversClass(AdminUserAuthorizer::class)]
#[CoversClass(EmailReporter::class)]
final class ConfiguredPriorityTest extends MonitoringFunctionalTestCase
{
    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance = array_replace_recursive(
            $this->configurationToUseInTestInstance,
            [
                'EXTENSIONS' => [
                    'monitoring' => [
                        'authorizer' => [
                            TokenAuthorizer::class => [
                                'enabled' => false,
                                'secret' => 'functional-test-secret',
                                'priority' => 100,
                            ],
                            AdminUserAuthorizer::class => [
                                'enabled' => false,
                                'priority' => 50,
                            ],
                        ],
                        'reporter' => [
                            EmailReporter::class => [
                                'priority' => 42,
                            ],
                        ],
                    ],
                ],
            ],
        );

        parent::setUp();
    }

    #[Test]
    public function authorizersReadTheirConfiguredPriority(): void
    {
        self::assertSame(100, TokenAuthorizer::getPriority());
        self::assertSame(50, AdminUserAuthorizer::getPriority());
    }

    #[Test]
    public function emailReporterReadsItsConfiguredPriority(): void
    {
        self::assertSame(42, EmailReporter::getPriority());
    }

    #[Test]
    public function authorizersAreOrderedByTheirConfiguredPriority(): void
    {
        $order = array_map(
            static fn(Authorizer $authorizer): string => $authorizer::class,
            iterator_to_array($this->get(AuthorizersByPriority::class)),
        );

        self::assertSame([TokenAuthorizer::class, AdminUserAuthorizer::class], $order);
    }
}
