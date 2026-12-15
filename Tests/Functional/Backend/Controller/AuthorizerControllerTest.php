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

namespace mteu\Monitoring\Tests\Functional\Backend\Controller;

use mteu\Monitoring\Authorization\AdminUserAuthorizer;
use mteu\Monitoring\Authorization\Authorizer;
use mteu\Monitoring\Authorization\TokenAuthorizer;
use mteu\Monitoring\Backend\Controller\AuthorizerController;
use mteu\Monitoring\Configuration\Authorizer\AdminUserAuthorizerConfiguration;
use mteu\Monitoring\Configuration\Authorizer\TokenAuthorizerConfiguration;
use mteu\Monitoring\Configuration\MonitoringConfiguration;
use mteu\Monitoring\Configuration\Reporter\EmailReporterConfiguration;
use mteu\Monitoring\Configuration\Reporter\ReportDispatcherConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\Error\MethodNotAllowedException;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * AuthorizerControllerTest.
 *
 * Renders the authorizers module and asserts on the rows, example request and copy buttons an administrator uses
 * to set up access to the endpoint.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(AuthorizerController::class)]
final class AuthorizerControllerTest extends BackendModuleTestCase
{
    private const string ENDPOINT_URL = 'https://monitoring.example.com/monitor/health';

    #[Test]
    public function moduleExplainsHowToRegisterAnAuthorizerWhenNoneExists(): void
    {
        $text = self::visibleTextOf($this->dispatchAuthorizers([], $this->configuration()));

        self::assertStringContainsString(
            'No monitoring authorizers found. Authorizers must either be enabled in the extension configuration or implement '
            . 'mteu\Monitoring\Authorization\Authorizer to become available.',
            $text,
        );
    }

    #[Test]
    public function eachAuthorizerIsListedWithItsStateAndPriorityInTheGivenOrder(): void
    {
        $configuration = $this->configuration(adminUserEnabled: false);
        $customAuthorizer = new class () implements Authorizer {
            public function isActive(): bool
            {
                return true;
            }

            public function isAuthorized(ServerRequestInterface $request): bool
            {
                return false;
            }

            public function getDescription(): string
            {
                return 'Grants access from the office network.';
            }

            public static function getPriority(): int
            {
                return 42;
            }
        };

        $rows = self::authorizerRowsOf(self::bodyOf($this->dispatchAuthorizers(
            [
                $customAuthorizer,
                new AdminUserAuthorizer($this->get(Context::class), $configuration),
                new TokenAuthorizer($configuration, $this->get(HashService::class)),
            ],
            $configuration,
        )));

        self::assertCount(3, $rows);
        self::assertMatchesRegularExpression('/^Authorizer@anonymous\S* active 42 Grants access from the office network\.$/', $rows[0]);
        self::assertMatchesRegularExpression(
            '/^AdminUserAuthorizer inactive -?\d+ Allows access to the monitoring endpoint for logged-in TYPO3 backend administrators\. '
            . 'Preview monitoring response\.$/',
            $rows[1],
        );
        self::assertStringStartsWith('TokenAuthorizer inactive', $rows[2]);
    }

    #[Test]
    public function copiedAuthHeaderGrantsAccessToTheEndpoint(): void
    {
        $configuration = $this->configuration(tokenEnabled: true, secret: 's3cret', authHeaderName: 'X-Auth');
        $tokenAuthorizer = new TokenAuthorizer($configuration, $this->get(HashService::class));

        $body = self::bodyOf($this->dispatchAuthorizers([$tokenAuthorizer], $configuration));

        $copyValues = self::copyButtonValuesOf($body);
        self::assertCount(1, $copyValues);
        [$headerName, $token] = explode(':', $copyValues[0], 2);

        self::assertSame('X-Auth', $headerName);
        self::assertTrue($tokenAuthorizer->isAuthorized(
            (new ServerRequest(self::ENDPOINT_URL))->withHeader($headerName, $token),
        ));
        self::assertSame(
            sprintf("curl -s -H 'X-Auth:%s' %s | jq '.'", $token, self::ENDPOINT_URL),
            self::exampleRequestOf($body),
        );
    }

    #[Test]
    public function enabledTokenAuthorizerWithoutSecretAsksForOneAndOffersNoHeader(): void
    {
        $configuration = $this->configuration(tokenEnabled: true, secret: '');

        $body = self::bodyOf($this->dispatchAuthorizers(
            [new TokenAuthorizer($configuration, $this->get(HashService::class))],
            $configuration,
        ));

        self::assertSame([], self::copyButtonValuesOf($body));
        self::assertStringContainsString(
            'Please set a secret in the Extension settings to make the Token based authorization available.',
            self::authorizerRowsOf($body)[0],
        );
        self::assertSame(
            "curl -s -H 'X-TYPO3-MONITORING-AUTH:<authentication-token>' " . self::ENDPOINT_URL . " | jq '.'",
            self::exampleRequestOf($body),
        );
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function disabledTokenAuthorizerSecretProvider(): \Generator
    {
        yield 'with secret' => ['s3cret'];
        yield 'without secret' => [''];
    }

    #[Test]
    #[DataProvider('disabledTokenAuthorizerSecretProvider')]
    public function disabledTokenAuthorizerNeitherExposesATokenNorAsksForASecret(string $secret): void
    {
        $configuration = $this->configuration(tokenEnabled: false, secret: $secret, authHeaderName: 'X-Auth');
        $hashService = $this->get(HashService::class);

        $body = self::bodyOf($this->dispatchAuthorizers([new TokenAuthorizer($configuration, $hashService)], $configuration));

        self::assertSame([], self::copyButtonValuesOf($body));
        self::assertStringNotContainsString($hashService->hmac('/monitor/health', 's3cret'), $body);
        self::assertStringNotContainsString('Please set a secret', $body);
        self::assertStringContainsString("'X-TYPO3-MONITORING-AUTH:<authentication-token>'", self::exampleRequestOf($body));
    }

    #[Test]
    public function activeAdminUserAuthorizerOffersTheEndpointForCopyAndPreview(): void
    {
        $configuration = $this->configuration(adminUserEnabled: true);

        $body = self::bodyOf($this->dispatchAuthorizers(
            [new AdminUserAuthorizer($this->get(Context::class), $configuration)],
            $configuration,
        ));

        self::assertSame([self::ENDPOINT_URL], self::copyButtonValuesOf($body));
        self::assertSame(1, preg_match('#data-preview-modal-url="([^"]*)"#', $body, $preview));
        self::assertSame(self::ENDPOINT_URL, $preview[1]);
    }

    #[Test]
    public function withoutTheTokenAuthorizerEveryOtherAuthorizerIsStillListed(): void
    {
        $configuration = $this->configuration(adminUserEnabled: false);
        $otherAuthorizer = new class () implements Authorizer {
            public function isActive(): bool
            {
                return false;
            }

            public function isAuthorized(ServerRequestInterface $request): bool
            {
                return false;
            }

            public function getDescription(): string
            {
                return 'Grants access to the uptime robot.';
            }

            public static function getPriority(): int
            {
                return 5;
            }
        };

        $body = self::bodyOf($this->dispatchAuthorizers(
            [new AdminUserAuthorizer($this->get(Context::class), $configuration), $otherAuthorizer],
            $configuration,
        ));

        self::assertSame([], self::copyButtonValuesOf($body), 'An inactive admin user authorizer offers no endpoint to copy.');
        self::assertCount(2, self::authorizerRowsOf($body));
        self::assertStringEndsWith('inactive 5 Grants access to the uptime robot.', self::authorizerRowsOf($body)[1]);
    }

    #[Test]
    public function twoAuthorizersOfTheSameClassAreBothListed(): void
    {
        $configuration = $this->configuration(adminUserEnabled: false);

        $rows = self::authorizerRowsOf(self::bodyOf($this->dispatchAuthorizers(
            [
                $this->networkAuthorizer('Grants access from the office network.', active: true),
                $this->networkAuthorizer('Grants access from the VPN.', active: false),
            ],
            $configuration,
        )));

        self::assertCount(2, $rows);
        self::assertMatchesRegularExpression('/^Authorizer@anonymous\S* active 7 Grants access from the office network\.$/', $rows[0]);
        self::assertMatchesRegularExpression('/^Authorizer@anonymous\S* inactive 7 Grants access from the VPN\.$/', $rows[1]);
    }

    #[Test]
    public function moduleCanBeBookmarkedUnderItsOwnRoute(): void
    {
        self::skipBookmarkTestBelowTypo3V14();

        $body = self::bodyOf($this->dispatchAuthorizers([], $this->configuration()));

        self::assertSame(
            ['route' => 'monitoring_authorizers', 'displayName' => 'Monitoring: Authorizers'],
            self::bookmarkButtonOf($body),
        );
    }

    #[Test]
    public function moduleRejectsRequestsOtherThanGet(): void
    {
        $this->expectException(MethodNotAllowedException::class);

        $this->dispatchAuthorizers([], $this->configuration(), 'POST');
    }

    private function networkAuthorizer(string $description, bool $active): Authorizer
    {
        return new readonly class ($description, $active) implements Authorizer {
            public function __construct(
                private string $description,
                private bool $active,
            ) {}

            public function isActive(): bool
            {
                return $this->active;
            }

            public function isAuthorized(ServerRequestInterface $request): bool
            {
                return false;
            }

            public function getDescription(): string
            {
                return $this->description;
            }

            public static function getPriority(): int
            {
                return 7;
            }
        };
    }

    private function configuration(
        bool $tokenEnabled = false,
        string $secret = '',
        string $authHeaderName = 'X-TYPO3-MONITORING-AUTH',
        bool $adminUserEnabled = false,
    ): MonitoringConfiguration {
        return new MonitoringConfiguration(
            new TokenAuthorizerConfiguration(enabled: $tokenEnabled, secret: $secret, authHeaderName: $authHeaderName),
            new AdminUserAuthorizerConfiguration(enabled: $adminUserEnabled),
            new EmailReporterConfiguration(),
            new ReportDispatcherConfiguration(),
            '/monitor/health',
        );
    }

    /**
     * @return list<string>
     */
    private static function authorizerRowsOf(string $body): array
    {
        self::assertSame(1, preg_match('#<tbody>(.*?)</tbody>#s', $body, $tableBody));
        preg_match_all('#<tr>(.*?)</tr>#s', $tableBody[1], $rows);

        return array_map(
            static fn(string $row): string => trim((string)preg_replace(
                '/\s+/u',
                ' ',
                html_entity_decode(strip_tags((string)preg_replace('#<script\b.*?</script>#si', '', $row)), ENT_QUOTES | ENT_HTML5),
            )),
            $rows[1],
        );
    }

    /**
     * @return list<string>
     */
    private static function copyButtonValuesOf(string $body): array
    {
        preg_match_all('#data-monitoring-clipboard-value="([^"]*)"#', $body, $values);

        return array_map(static fn(string $value): string => html_entity_decode($value, ENT_QUOTES | ENT_HTML5), $values[1]);
    }

    private static function exampleRequestOf(string $body): string
    {
        self::assertSame(1, preg_match('#class="t3js-modal-trigger"\s+data-title="[^"]*"\s+data-content="([^"]*)"#', $body, $example));

        return html_entity_decode($example[1], ENT_QUOTES | ENT_HTML5);
    }

    /**
     * @param list<Authorizer> $authorizers
     */
    private function dispatchAuthorizers(
        array $authorizers,
        MonitoringConfiguration $configuration,
        string $method = 'GET',
    ): ResponseInterface {
        $controller = new AuthorizerController(
            $this->get(ModuleTemplateFactory::class),
            $this->get(LanguageServiceFactory::class),
            $this->get(ModuleProvider::class),
            $this->get(UriBuilder::class),
            $authorizers,
            $configuration,
            $this->get(HashService::class),
        );

        return $controller($this->createModuleRequest('monitoring_authorizers', $method));
    }
}
