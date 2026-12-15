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
use mteu\Monitoring\Backend\Controller\MonitoringController;
use mteu\Monitoring\Handler\MonitoringExecutionHandler;
use mteu\Monitoring\Provider\MonitoringProvider;
use mteu\Monitoring\Reporter\Reporter;
use mteu\Monitoring\Result\Status;
use mteu\Monitoring\Tests\Functional\Fixtures\ConfigurableProvider;
use mteu\Monitoring\Tests\Functional\Fixtures\RecordingReporter;
use mteu\Monitoring\Tests\Functional\Fixtures\ThrowingProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Http\Error\MethodNotAllowedException;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * MonitoringControllerTest.
 *
 * Renders the overview module and asserts on the status box and service cards an administrator sees.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(MonitoringController::class)]
final class MonitoringControllerTest extends BackendModuleTestCase
{
    #[Test]
    public function overviewIsHealthyWhenOnlyInactiveOrDisabledProvidersFail(): void
    {
        $text = $this->renderOverview([
            new ConfigurableProvider('inactive', healthy: false, active: false, enabled: true),
            new ConfigurableProvider('disabled', healthy: false, active: true, enabled: false),
            new ConfigurableProvider('healthy'),
        ]);

        self::assertStringContainsString('Looking good All active providers report a healthy state.', $text);
    }

    #[Test]
    public function overviewIsUnhealthyWhenAnActiveProviderAfterAnInactiveOneFails(): void
    {
        $text = $this->renderOverview([
            new ConfigurableProvider('inactive', active: false),
            new ConfigurableProvider('failing', healthy: false),
        ]);

        self::assertStringContainsString('Unhealthy The monitoring check indicates an unhealthy state.', $text);
    }

    #[Test]
    public function overviewCountsEveryUnhealthyProviderButNotDegradedOnes(): void
    {
        $text = $this->renderOverview([
            new ConfigurableProvider('first-failing', healthy: false),
            new ConfigurableProvider('second-failing', healthy: false),
            $this->degradedProvider('degraded'),
        ]);

        self::assertStringContainsString('Unhealthy 2 monitoring checks indicate an unhealthy state.', $text);
    }

    #[Test]
    public function overviewReportsASingleDegradedProviderWithoutACount(): void
    {
        $text = $this->renderOverview([$this->degradedProvider('degraded'), new ConfigurableProvider('healthy')]);

        self::assertStringContainsString('Degraded At least one provider needs attention.', $text);
        self::assertStringNotContainsString('providers report a degraded state', $text);
    }

    #[Test]
    public function overviewCountsDegradedProvidersOfActiveProvidersOnly(): void
    {
        $inactiveDegraded = new ConfigurableProvider('inactive-degraded', active: false);
        $inactiveDegraded->setStatus(Status::Degraded);

        $text = $this->renderOverview([
            $this->degradedProvider('first-degraded'),
            $this->degradedProvider('second-degraded'),
            $inactiveDegraded,
        ]);

        self::assertStringContainsString('Degraded 2 providers report a degraded state.', $text);
    }

    #[Test]
    public function throwingProviderTurnsTheOverviewUnhealthyInsteadOfBreakingIt(): void
    {
        $text = $this->renderOverview([new ThrowingProvider()]);

        self::assertStringContainsString('Unhealthy The monitoring check indicates an unhealthy state.', $text);
    }

    #[Test]
    public function overviewWithoutActiveProvidersAsksToConfigureOne(): void
    {
        $text = $this->renderOverview([new ConfigurableProvider('inactive', active: false)]);

        self::assertStringContainsString('No active monitoring providers are configured yet.', $text);
        self::assertStringNotContainsString('Looking good', $text);
    }

    /**
     * @return \Generator<string, array{int, list<string>}>
     */
    public static function cardLinkLabelProvider(): \Generator
    {
        yield 'none registered' => [0, [
            'There are currently no monitoring providers active.',
            'No authorizers configured',
            'No reporters registered',
        ]];
        yield 'one registered' => [1, ['View 1 provider', 'View 1 authorizer', 'View 1 reporter']];
        yield 'two registered' => [2, ['View all 2 providers', 'View all 2 authorizers', 'View all 2 reporters']];
    }

    /**
     * @param list<string> $expectedLabels
     */
    #[Test]
    #[DataProvider('cardLinkLabelProvider')]
    public function serviceCardsLabelTheirLinksByRegisteredCount(int $count, array $expectedLabels): void
    {
        $authorizers = [$this->get(TokenAuthorizer::class), $this->get(AdminUserAuthorizer::class)];

        $text = $this->renderOverview(
            array_slice([new ConfigurableProvider('first'), new ConfigurableProvider('second')], 0, $count),
            array_slice($authorizers, 0, $count),
            array_slice([new RecordingReporter(), new RecordingReporter()], 0, $count),
        );

        foreach ($expectedLabels as $expectedLabel) {
            self::assertStringContainsString($expectedLabel, $text);
        }
    }

    #[Test]
    public function serviceCardsDescribeEachPartOfTheExtension(): void
    {
        $text = $this->renderOverview([new ConfigurableProvider('healthy')]);

        self::assertStringContainsString(
            'Providers Providers define and execute the actual health checks and make their results available to the endpoint and reporters.',
            $text,
        );
        self::assertStringContainsString(
            'Authorizers Access to monitoring results is restricted and granted by Authorizers.',
            $text,
        );
        self::assertStringContainsString(
            'Reporters Reporters can optionally push notifications about changes in the monitoring status.',
            $text,
        );
        self::assertStringContainsString(
            'Documentation This extension can be flexibly extended with custom monitoring checks, authorizers, and reporters. Read on GitHub',
            $text,
        );
    }

    #[Test]
    public function serviceCardsUseTheBackendUsersLanguage(): void
    {
        $this->switchBackendUserLanguageTo('de');

        $text = $this->renderOverview([new ConfigurableProvider('healthy')]);

        self::assertStringContainsString(
            'Reporter Reporter können optional Benachrichtigungen über Änderungen des Monitoring-Status versenden.',
            $text,
        );
    }

    #[Test]
    public function serviceCardsLinkToTheSubmodulesAndOpenTheDocumentationInANewTab(): void
    {
        $body = self::bodyOf($this->dispatchOverview([new ConfigurableProvider('healthy')]));

        preg_match_all('#<a href="([^"?]*)[^"]*" class="btn btn-(?:primary|secondary)"\s*([^>]*)>#', $body, $links, PREG_SET_ORDER);

        self::assertSame(
            [
                ['/typo3/module/system/monitoring/providers', ''],
                ['/typo3/module/system/monitoring/authorizers', ''],
                ['/typo3/module/system/monitoring/reporters', ''],
                ['https://github.com/mteu/typo3-monitoring/blob/main/Documentation/README.md', 'target="_blank"'],
            ],
            array_map(static fn(array $link): array => [$link[1], trim($link[2])], $links),
        );
    }

    #[Test]
    public function overviewCanBeBookmarkedUnderItsOwnRoute(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('TYPO3 v13 derives the bookmark from the route without the extension\'s help.');
        }

        $body = self::bodyOf($this->dispatchOverview([new ConfigurableProvider('healthy')]));

        self::assertSame(['route' => 'monitoring', 'displayName' => 'Monitoring: Overview'], self::bookmarkButtonOf($body));
    }

    #[Test]
    public function moduleMenuOffersTheOverviewFirstAndMarksItSelected(): void
    {
        $overviewTitle = (new Typo3Version())->getMajorVersion() >= 14 ? 'Module overview' : 'Overview';

        $body = self::bodyOf($this->dispatchOverview([new ConfigurableProvider('healthy')]));

        self::assertSame(
            [
                $overviewTitle => '/typo3/module/system/monitoring',
                'Providers' => '/typo3/module/system/monitoring/providers',
                'Authorizers' => '/typo3/module/system/monitoring/authorizers',
                'Reporters' => '/typo3/module/system/monitoring/reporters',
            ],
            self::moduleMenuEntriesOf($body),
        );
        self::assertSame($overviewTitle, self::selectedModuleMenuEntryOf($body));
    }

    #[Test]
    public function overviewRejectsRequestsOtherThanGet(): void
    {
        $this->expectException(MethodNotAllowedException::class);

        $this->dispatchOverview([new ConfigurableProvider('healthy')], method: 'POST');
    }

    private function degradedProvider(string $name): ConfigurableProvider
    {
        $provider = new ConfigurableProvider($name);
        $provider->setStatus(Status::Degraded);

        return $provider;
    }

    /**
     * @param list<MonitoringProvider> $providers
     * @param list<Authorizer> $authorizers
     * @param list<Reporter> $reporters
     */
    private function renderOverview(array $providers, array $authorizers = [], array $reporters = []): string
    {
        return self::visibleTextOf($this->dispatchOverview($providers, $authorizers, $reporters));
    }

    /**
     * @param list<MonitoringProvider> $providers
     * @param list<Authorizer> $authorizers
     * @param list<Reporter> $reporters
     */
    private function dispatchOverview(
        array $providers,
        array $authorizers = [],
        array $reporters = [],
        string $method = 'GET',
    ): ResponseInterface {
        $controller = new MonitoringController(
            $this->get(ModuleTemplateFactory::class),
            $this->get(LanguageServiceFactory::class),
            $this->get(ModuleProvider::class),
            $this->get(UriBuilder::class),
            $providers,
            $authorizers,
            $reporters,
            $this->get(MonitoringExecutionHandler::class),
        );

        return $controller($this->createModuleRequest('monitoring', $method));
    }
}
