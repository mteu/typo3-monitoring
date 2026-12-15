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

use mteu\Monitoring\Backend\Controller\FlushProviderCacheController;
use mteu\Monitoring\Backend\Controller\ProviderController;
use mteu\Monitoring\Handler\MonitoringExecutionHandler;
use mteu\Monitoring\Provider\MonitoringProvider;
use mteu\Monitoring\Result\Status;
use mteu\Monitoring\Tests\Functional\Fixtures\CacheableProvider;
use mteu\Monitoring\Tests\Functional\Fixtures\ConfigurableProvider;
use mteu\Monitoring\Tests\Functional\Fixtures\HtmlReasonProvider;
use mteu\Monitoring\Tests\Functional\Fixtures\NonCacheableProvider;
use mteu\Monitoring\Tests\Functional\Fixtures\ThrowingProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\FormProtection\FormProtectionFactory;
use TYPO3\CMS\Core\Http\Error\MethodNotAllowedException;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * ProviderControllerTest.
 *
 * Renders the providers module and asserts on the provider panels an administrator sees.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(ProviderController::class)]
final class ProviderControllerTest extends BackendModuleTestCase
{
    #[Test]
    public function moduleExplainsHowToRegisterAProviderWhenNoneExists(): void
    {
        $text = self::visibleTextOf($this->dispatchProviders([]));

        self::assertStringContainsString(
            'No monitoring providers found. Providers must implement mteu\Monitoring\Provider\MonitoringProvider to become available.',
            $text,
        );
    }

    #[Test]
    public function providersAreListedAlphabeticallyIgnoringCase(): void
    {
        $panels = $this->renderProviderPanels([
            new ConfigurableProvider('charlie'),
            new CacheableProvider('Beta'),
            new ThrowingProvider('alpha'),
        ]);

        self::assertSame(
            ['alpha', 'Beta', 'charlie'],
            array_map(static fn(array $panel): string => explode(' ', $panel['text'])[0], $panels),
        );
    }

    #[Test]
    public function twoProvidersOfTheSameClassAreListedSeparately(): void
    {
        $panels = $this->renderProviderPanels([
            new ConfigurableProvider('primary-db', healthy: false),
            new ConfigurableProvider('replica-db'),
        ]);

        self::assertSame(
            [
                ['state' => 'danger', 'text' => 'primary-db unhealthy Configurable provider for reporter dispatcher tests'],
                ['state' => 'success', 'text' => 'replica-db healthy Configurable provider for reporter dispatcher tests'],
            ],
            $panels,
        );
    }

    #[Test]
    public function expandableProviderPanelShowsTheProviderClassOnHover(): void
    {
        $body = self::bodyOf($this->dispatchProviders([
            new ConfigurableProvider('database'),
            new ConfigurableProvider('disabled', enabled: false),
        ]));

        preg_match_all(
            '#<button class="panel-button collapsed"[^>]*data-bs-target="\#collapsible-panel-complex-[^"]*"[^>]*title="([^"]*)"#',
            $body,
            $titles,
        );

        self::assertSame([ConfigurableProvider::class, ConfigurableProvider::class], $titles[1]);
    }

    /**
     * @return \Generator<string, array{Status, string}>
     */
    public static function statusProvider(): \Generator
    {
        yield 'healthy' => [Status::Healthy, 'success'];
        yield 'degraded' => [Status::Degraded, 'warning'];
        yield 'unhealthy' => [Status::Unhealthy, 'danger'];
    }

    #[Test]
    #[DataProvider('statusProvider')]
    public function activeProviderShowsItsCurrentStatusAndDescription(Status $status, string $expectedState): void
    {
        $provider = new ConfigurableProvider('database');
        $provider->setStatus($status);

        self::assertSame(
            [[
                'state' => $expectedState,
                'text' => 'database ' . $status->value . ' Configurable provider for reporter dispatcher tests',
            ]],
            $this->renderProviderPanels([$provider]),
        );
    }

    #[Test]
    public function providerThatThrowsIsShownUnhealthy(): void
    {
        $panels = $this->renderProviderPanels([new ThrowingProvider()]);

        self::assertSame('danger', $panels[0]['state']);
        self::assertStringStartsWith('throwing-provider unhealthy', $panels[0]['text']);
    }

    #[Test]
    public function inactiveProviderIsNotExecutedAndPointsToItsClass(): void
    {
        $provider = new ConfigurableProvider('inactive', active: false, enabled: true);

        $panels = $this->renderProviderPanels([$provider]);

        self::assertSame(0, $provider->getExecutionCount());
        self::assertSame(
            [[
                'state' => 'default',
                'text' => 'inactive inactive Configurable provider for reporter dispatcher tests '
                    . 'Although enabled, this provider is inactive at the moment. Please review '
                    . ConfigurableProvider::class . ' to activate.',
            ]],
            $panels,
        );
    }

    #[Test]
    public function disabledProvidersAreNotExecutedAndListedInTheirOwnGroup(): void
    {
        $disabled = new ConfigurableProvider('switched-off', active: true, enabled: false);

        $response = $this->dispatchProviders([$disabled, new NonCacheableProvider()]);
        $body = self::bodyOf($response);
        $text = self::visibleTextOf($response);

        self::assertSame(0, $disabled->getExecutionCount());
        self::assertSame(
            [
                ['state' => 'success', 'text' => 'test-non-cacheable-provider healthy Test non-cacheable provider for functional tests'],
                [
                    'state' => 'placeholder',
                    'text' => 'switched-off disabled Configurable provider for reporter dispatcher tests This provider is disabled at the moment.',
                ],
            ],
            self::providerPanelsOf($body),
        );
        self::assertStringContainsString(
            'test-non-cacheable-provider healthy Test non-cacheable provider for functional tests Disabled Providers 1 switched-off disabled',
            $text,
        );
    }

    #[Test]
    public function subResultsAreListedWithStatusAndReason(): void
    {
        $panels = $this->renderProviderPanels([new HtmlReasonProvider()]);

        self::assertStringEndsWith('Component Status Reason sub-check unhealthy click sub reason', $panels[0]['text']);
    }

    #[Test]
    public function cachedProviderShowsItsLifetimeAndExpiry(): void
    {
        $executedAt = time();

        $panels = $this->renderProviderPanels([new CacheableProvider('cached'), new NonCacheableProvider()]);

        self::assertMatchesRegularExpression(
            '/^cached Cached healthy Test cacheable provider for functional tests '
            . 'The monitoring result is cached with an active cache lifetime of 15 minutes\. '
            . 'Expires at (\d{4}-\d\d-\d\d \d\d:\d\d:\d\d) Flush Cache$/',
            $panels[0]['text'],
        );
        preg_match('/Expires at (.+) Flush Cache$/', $panels[0]['text'], $expiry);
        $expiresAt = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $expiry[1]);
        self::assertInstanceOf(\DateTimeImmutable::class, $expiresAt);
        self::assertEqualsWithDelta($executedAt + 900, $expiresAt->getTimestamp(), 5);

        self::assertSame(
            'test-non-cacheable-provider healthy Test non-cacheable provider for functional tests',
            $panels[1]['text'],
        );
    }

    #[Test]
    public function flushFormPostsATokenThatIsOnlyValidForTheCachedProvidersClass(): void
    {
        $request = $this->createModuleRequest('monitoring_providers');
        $body = self::bodyOf($this->createController([new CacheableProvider('cached'), new NonCacheableProvider()])($request));

        self::assertSame(1, preg_match_all('#<form method="post" action="([^"?]*)[^"]*">(.*?)</form>#s', $body, $forms, PREG_SET_ORDER));
        self::assertSame('/typo3/monitoring/flush-provider-cache', $forms[0][1]);
        preg_match_all('#<input type="hidden" name="([^"]+)" value="([^"]*)"#', $forms[0][2], $fields, PREG_PATTERN_ORDER);
        $fields = array_combine($fields[1], $fields[2]);

        self::assertSame(CacheableProvider::class, $fields['providerClass']);
        self::assertTrue($this->isFlushTokenValid($request, $fields['formToken'], CacheableProvider::class));
        self::assertFalse($this->isFlushTokenValid($request, $fields['formToken'], NonCacheableProvider::class));
    }

    #[Test]
    public function moduleCanBeBookmarkedUnderItsOwnRoute(): void
    {
        self::skipBookmarkTestBelowTypo3V14();

        $body = self::bodyOf($this->dispatchProviders([]));

        self::assertSame(
            ['route' => 'monitoring_providers', 'displayName' => 'Monitoring: Providers'],
            self::bookmarkButtonOf($body),
        );
    }

    #[Test]
    public function moduleRejectsRequestsOtherThanGet(): void
    {
        $this->expectException(MethodNotAllowedException::class);

        $this->dispatchProviders([], 'POST');
    }

    private function isFlushTokenValid(ServerRequestInterface $request, string $token, string $providerClass): bool
    {
        return $this->get(FormProtectionFactory::class)->createFromRequest($request)->validateToken(
            $token,
            FlushProviderCacheController::CSRF_TOKEN_FORM_NAME,
            FlushProviderCacheController::CSRF_TOKEN_ACTION,
            $providerClass,
        );
    }

    /**
     * @param list<MonitoringProvider> $providers
     * @return list<array{state: string, text: string}>
     */
    private function renderProviderPanels(array $providers): array
    {
        return self::providerPanelsOf(self::bodyOf($this->dispatchProviders($providers)));
    }

    /**
     * @return list<array{state: string, text: string}>
     */
    private static function providerPanelsOf(string $body): array
    {
        $panels = [];

        foreach (preg_split('#(?=<div class="panel panel-)#', $body) ?: [] as $chunk) {
            if (preg_match('#^<div class="panel panel-([a-z]+)">\s*<h3 class="panel-heading">#', $chunk, $state) !== 1) {
                continue;
            }

            $chunk = (string)preg_replace('#<div class="panel-group".*$#s', '', $chunk);
            $text = html_entity_decode(strip_tags($chunk), ENT_QUOTES | ENT_HTML5);
            $panels[] = ['state' => $state[1], 'text' => trim((string)preg_replace('/\s+/u', ' ', $text))];
        }

        return $panels;
    }

    /**
     * @param list<MonitoringProvider> $providers
     */
    private function dispatchProviders(array $providers, string $method = 'GET'): ResponseInterface
    {
        return $this->createController($providers)($this->createModuleRequest('monitoring_providers', $method));
    }

    /**
     * @param list<MonitoringProvider> $providers
     */
    private function createController(array $providers): ProviderController
    {
        return new ProviderController(
            $this->get(ModuleTemplateFactory::class),
            $this->get(LanguageServiceFactory::class),
            $this->get(ModuleProvider::class),
            $this->get(UriBuilder::class),
            $providers,
            $this->get(MonitoringExecutionHandler::class),
            $this->get(FormProtectionFactory::class),
        );
    }
}
