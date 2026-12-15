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
use TYPO3\CMS\Core\Information\Typo3Version;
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

    protected static function skipBookmarkTestBelowTypo3V14(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('The extension sets the bookmark context on TYPO3 v14 and later only.');
        }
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
     * TYPO3 v14 renders the module menu as a dropdown of links, v13 as a select box. Both are read into the same
     * shape.
     *
     * @return list<array{title: string, path: string, selected: bool}>
     */
    private static function moduleMenuOf(string $body): array
    {
        $entries = [];

        preg_match_all(
            '#class="dropdown-item[^"]*"( aria-selected="true")? href="([^"?]*)[^"]*" title="([^"]*)"#',
            $body,
            $links,
            PREG_SET_ORDER,
        );
        foreach ($links as $link) {
            $entries[] = ['title' => $link[3], 'path' => $link[2], 'selected' => $link[1] !== ''];
        }

        if (preg_match('#<select[^>]*name="moduleMenu"[^>]*>(.*?)</select>#s', $body, $select) === 1) {
            preg_match_all('#<option value="([^"?]*)[^"]*"\s*(selected="selected")?\s*>([^<]*)</option>#', $select[1], $options, PREG_SET_ORDER);
            foreach ($options as $option) {
                $entries[] = ['title' => $option[3], 'path' => $option[1], 'selected' => $option[2] !== ''];
            }
        }

        return array_map(
            static fn(array $entry): array => [...$entry, 'title' => html_entity_decode(trim($entry['title']), ENT_QUOTES | ENT_HTML5)],
            $entries,
        );
    }

    /**
     * @return array<string, string> link target paths keyed by their title, in document order
     */
    protected static function moduleMenuEntriesOf(string $body): array
    {
        return array_column(self::moduleMenuOf($body), 'path', 'title');
    }

    protected static function selectedModuleMenuEntryOf(string $body): string
    {
        $selected = array_values(array_filter(self::moduleMenuOf($body), static fn(array $entry): bool => $entry['selected']));
        self::assertCount(1, $selected, 'The module menu must have exactly one selected entry.');

        return $selected[0]['title'];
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
