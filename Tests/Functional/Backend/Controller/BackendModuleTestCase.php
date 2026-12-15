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

use mteu\Monitoring\Tests\Functional\MonitoringFunctionalTestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * BackendModuleTestCase.
 *
 * Renders the extension's backend modules as a logged-in system maintainer, so tests assert on what an
 * administrator actually sees.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
abstract class BackendModuleTestCase extends MonitoringFunctionalTestCase
{
    protected BackendUserAuthentication $backendUser;

    protected function setUp(): void
    {
        $configuration = $this->configurationToUseInTestInstance;
        $sys = $configuration['SYS'] ?? [];
        self::assertIsArray($sys);
        $sys['systemMaintainers'] = [1];
        $configuration['SYS'] = $sys;
        $this->configurationToUseInTestInstance = $configuration;

        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $this->backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->backendUser);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['LANG']);

        parent::tearDown();
    }

    protected function switchBackendUserLanguageTo(string $languageKey): void
    {
        $this->backendUser->user['lang'] = $languageKey;
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->backendUser);
    }

    protected function createModuleRequest(string $moduleIdentifier, string $method = 'GET'): ServerRequestInterface
    {
        $module = $this->get(ModuleProvider::class)->getModule($moduleIdentifier, $this->backendUser);
        self::assertNotNull($module, sprintf('Module "%s" is not accessible for the test user.', $moduleIdentifier));

        $serverParams = [
            'HTTP_HOST' => 'monitoring.example.com',
            'HTTPS' => 'on',
            'SERVER_PORT' => '443',
            'REQUEST_URI' => '/typo3' . $module->getPath(),
            'SCRIPT_NAME' => '/index.php',
        ];
        $request = (new ServerRequest('https://monitoring.example.com/typo3' . $module->getPath(), $method, 'php://input', [], $serverParams))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('module', $module)
            ->withAttribute('route', new Route($module->getPath(), ['packageName' => 'mteu/typo3-monitoring']));

        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }

    protected static function bodyOf(ResponseInterface $response): string
    {
        self::assertSame(200, $response->getStatusCode());

        return (string)$response->getBody();
    }

    /**
     * @return array{route: string, displayName: string}
     */
    protected static function bookmarkButtonOf(string $body): array
    {
        $found = preg_match('#<typo3-backend-bookmark-button route="([^"]*)"[^>]*display-name="([^"]*)"#', $body, $matches);
        self::assertSame(1, $found, 'The document header has no bookmark button.');

        return [
            'route' => html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5),
            'displayName' => html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5),
        ];
    }

    /**
     * @return array<string, string> link target paths keyed by their title, in document order
     */
    protected static function moduleMenuEntriesOf(string $body): array
    {
        preg_match_all('#class="dropdown-item[^"]*"(?: aria-selected="true")? href="([^"?]*)[^"]*" title="([^"]*)"#', $body, $matches, PREG_SET_ORDER);

        $entries = [];
        foreach ($matches as $match) {
            $entries[html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5)] = $match[1];
        }

        return $entries;
    }

    protected static function selectedModuleMenuEntryOf(string $body): string
    {
        $found = preg_match('#class="dropdown-item[^"]*" aria-selected="true" href="[^"]*" title="([^"]*)"#', $body, $matches);
        self::assertSame(1, $found, 'The module menu has no selected entry.');

        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);
    }

    /**
     * Visible text of the module body with tags removed and whitespace collapsed, so assertions match what an
     * administrator reads instead of markup details.
     */
    protected static function visibleTextOf(ResponseInterface $response): string
    {
        $body = self::bodyOf($response);
        $body = (string)preg_replace('#<(script|style)\b.*?</\1>#si', ' ', $body);
        $text = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5);

        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }
}
