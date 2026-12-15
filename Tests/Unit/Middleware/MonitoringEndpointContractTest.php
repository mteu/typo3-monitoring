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

namespace mteu\Monitoring\Tests\Unit\Middleware;

use mteu\Monitoring\Authorization\Authorizer;
use mteu\Monitoring\Cache\MonitoringCacheManager;
use mteu\Monitoring\Configuration\Authorizer\AdminUserAuthorizerConfiguration;
use mteu\Monitoring\Configuration\Authorizer\TokenAuthorizerConfiguration;
use mteu\Monitoring\Configuration\MonitoringConfiguration;
use mteu\Monitoring\Configuration\MonitoringConfigurationLoader;
use mteu\Monitoring\Configuration\Reporter\EmailReporterConfiguration;
use mteu\Monitoring\Configuration\Reporter\ReportDispatcherConfiguration;
use mteu\Monitoring\Handler\MonitoringExecutionHandler;
use mteu\Monitoring\Middleware\MonitoringMiddleware;
use mteu\Monitoring\Provider\MonitoringProvider;
use mteu\Monitoring\Result\MonitoringResult;
use mteu\Monitoring\Result\Result;
use mteu\Monitoring\Result\Status;
use mteu\Monitoring\Tests\Unit\Fixtures\Http\PageRequestHandlerDouble;
use mteu\Monitoring\Tests\Unit\Fixtures\Log\CollectingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Http\ServerRequest;

/**
 * MonitoringEndpointContractTest.
 *
 * What a monitoring client and the rest of the site observe: which requests the endpoint answers, the JSON bodies of
 * its rejections, and what it logs about them.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(MonitoringMiddleware::class)]
final class MonitoringEndpointContractTest extends TestCase
{
    /**
     * @return \Generator<string, array{string}>
     */
    public static function sitePathProvider(): \Generator
    {
        yield 'site root' => ['/'];
        yield 'former endpoint path' => ['/monitor/health'];
        yield 'any page' => ['/about-us'];
    }

    #[Test]
    #[DataProvider('sitePathProvider')]
    public function disabledEndpointLeavesEveryPathToTheSite(string $path): void
    {
        $response = $this->process($this->configuration(endpoint: ''), $this->request('https://example.com' . $path));

        self::assertTrue(PageRequestHandlerDouble::handledThePage($response));
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function nonEndpointPathProvider(): \Generator
    {
        yield 'site root' => ['/'];
        yield 'sibling path' => ['/monitor/healthy'];
        yield 'nested below the endpoint' => ['/monitor/health/details'];
    }

    #[Test]
    #[DataProvider('nonEndpointPathProvider')]
    public function enabledEndpointLeavesOtherPathsToTheSite(string $path): void
    {
        $response = $this->process($this->configuration(), $this->request('https://example.com' . $path));

        self::assertTrue(PageRequestHandlerDouble::handledThePage($response));
    }

    #[Test]
    public function endpointAnswersRequestsWithATrailingSlash(): void
    {
        $response = $this->process($this->configuration(), $this->request('https://example.com/monitor/health/'));

        self::assertFalse(PageRequestHandlerDouble::handledThePage($response));
        self::assertSame(['status' => 'healthy', 'services' => ['database' => ['status' => 'healthy']]], self::jsonOf($response));
    }

    #[Test]
    public function plainHttpRequestIsRejectedWithAJsonBodyWhenHttpsIsEnforced(): void
    {
        $response = $this->process(
            $this->configuration(enforceHttps: true),
            $this->request('http://example.com/monitor/health'),
        );

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame(['code' => 403, 'error' => 'unsupported-protocol'], self::jsonOf($response));
    }

    #[Test]
    public function unauthorizedRequestIsRejectedWithAJsonBody(): void
    {
        $response = $this->process(
            $this->configuration(),
            $this->request('https://example.com/monitor/health'),
            authorizers: [],
        );

        self::assertSame(401, $response->getStatusCode());
        self::assertSame(['code' => 401, 'error' => 'unauthorized'], self::jsonOf($response));
    }

    #[Test]
    public function rejectedRequestIsLoggedWithTheClientAddressSeenBehindTheReverseProxy(): void
    {
        $serverParams = [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
            'HTTP_HOST' => 'example.com',
            'HTTPS' => 'on',
        ];
        $request = (new ServerRequest('https://example.com/monitor/health', 'GET', 'php://input', [], $serverParams))
            ->withAttribute('normalizedParams', new NormalizedParams(
                $serverParams,
                ['reverseProxyIP' => '10.0.0.1', 'reverseProxyHeaderMultiValue' => 'last'],
                '/var/www/html/public/index.php',
                '/var/www/html/public/',
            ));
        $logger = new CollectingLogger();

        $this->process($this->configuration(), $request, authorizers: [], logger: $logger);

        self::assertSame(
            [[
                'level' => LogLevel::WARNING,
                'message' => 'Monitoring endpoint rejected a request',
                'context' => ['reason' => 'unauthorized', 'method' => 'GET', 'remoteAddress' => '203.0.113.7'],
            ]],
            $logger->records(),
        );
    }

    #[Test]
    public function throwingAuthorizerIsLoggedWithWhereItThrew(): void
    {
        $throwingAuthorizer = new class () implements Authorizer {
            public function isActive(): bool
            {
                return true;
            }

            public function isAuthorized(ServerRequestInterface $request): bool
            {
                throw new \RuntimeException('token presented-secret is malformed', 1783100001);
            }

            public function getDescription(): string
            {
                return 'Throws on every request';
            }

            public static function getPriority(): int
            {
                return 0;
            }
        };
        $logger = new CollectingLogger();

        $this->process(
            $this->configuration(),
            $this->request('https://example.com/monitor/health'),
            authorizers: [$throwingAuthorizer],
            logger: $logger,
        );

        $errors = $logger->recordsWithLevel(LogLevel::ERROR);
        self::assertCount(1, $errors);
        self::assertSame('Monitoring authorizer threw, treating it as not authorized', $errors[0]['message']);
        self::assertSame(
            [
                'authorizer' => $throwingAuthorizer::class,
                'exception' => \RuntimeException::class,
                'code' => 1783100001,
                'file' => __FILE__,
            ],
            array_diff_key($errors[0]['context'], ['line' => true]),
        );
        self::assertIsInt($errors[0]['context']['line'] ?? null);
    }

    #[Test]
    public function resultThatCannotBeEncodedLeavesTheRequestToTheSiteAndIsLogged(): void
    {
        $logger = new CollectingLogger();

        $response = $this->process(
            $this->configuration(),
            $this->request('https://example.com/monitor/health'),
            providers: [$this->provider("invalid \xB1 name")],
            logger: $logger,
        );

        self::assertTrue(PageRequestHandlerDouble::handledThePage($response));
        self::assertCount(1, $logger->recordsWithLevel(LogLevel::ERROR));
    }

    /**
     * @param list<MonitoringProvider>|null $providers
     * @param list<Authorizer>|null $authorizers
     */
    private function process(
        MonitoringConfiguration $configuration,
        ServerRequestInterface $request,
        ?array $providers = null,
        ?array $authorizers = null,
        ?CollectingLogger $logger = null,
    ): ResponseInterface {
        $middleware = new MonitoringMiddleware(
            $providers ?? [$this->provider('database')],
            $authorizers ?? [$this->grantingAuthorizer()],
            new MonitoringConfigurationLoader(static fn(): MonitoringConfiguration => $configuration),
            new ResponseFactory(),
            $logger ?? new CollectingLogger(),
            new MonitoringExecutionHandler(new MonitoringCacheManager(new CacheManager()), new NullLogger()),
        );

        return $middleware->process($request, new PageRequestHandlerDouble());
    }

    private function configuration(string $endpoint = '/monitor/health', bool $enforceHttps = false): MonitoringConfiguration
    {
        return new MonitoringConfiguration(
            new TokenAuthorizerConfiguration(),
            new AdminUserAuthorizerConfiguration(),
            new EmailReporterConfiguration(),
            new ReportDispatcherConfiguration(),
            $endpoint,
            $enforceHttps,
        );
    }

    private function request(string $uri): ServerRequestInterface
    {
        return new ServerRequest($uri, 'GET');
    }

    /**
     * @return array<string, mixed> decoded JSON object, mixed because the shape differs per response
     */
    private static function jsonOf(ResponseInterface $response): array
    {
        $json = json_decode((string)$response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($json);

        /** @var array<string, mixed> $json */
        return $json;
    }

    private function provider(string $name): MonitoringProvider
    {
        return new readonly class ($name) implements MonitoringProvider {
            public function __construct(private string $name) {}

            public function getName(): string
            {
                return $this->name;
            }

            public function getDescription(): string
            {
                return 'Always healthy';
            }

            public function isActive(): bool
            {
                return true;
            }

            public function isEnabled(): bool
            {
                return true;
            }

            public function execute(): Result
            {
                return new MonitoringResult($this->name, Status::Healthy);
            }
        };
    }

    private function grantingAuthorizer(): Authorizer
    {
        return new class () implements Authorizer {
            public function isActive(): bool
            {
                return true;
            }

            public function isAuthorized(ServerRequestInterface $request): bool
            {
                return true;
            }

            public function getDescription(): string
            {
                return 'Grants every request';
            }

            public static function getPriority(): int
            {
                return 0;
            }
        };
    }
}
