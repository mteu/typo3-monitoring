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

namespace mteu\Monitoring\Tests\Functional\Handler;

use mteu\Monitoring\Cache\MonitoringCacheManager;
use mteu\Monitoring\Handler\MonitoringExecutionHandler;
use mteu\Monitoring\Handler\ProviderExecutionOutcome;
use mteu\Monitoring\Provider\CacheableMonitoringProvider;
use mteu\Monitoring\Result\MonitoringResult;
use mteu\Monitoring\Result\Result;
use mteu\Monitoring\Result\Status;
use mteu\Monitoring\Tests\Functional\Fixtures\CacheableProvider;
use mteu\Monitoring\Tests\Functional\Fixtures\ConfigurableProvider;
use mteu\Monitoring\Tests\Functional\Fixtures\FixedKeyCacheableProvider;
use mteu\Monitoring\Tests\Functional\Fixtures\NonCacheableProvider;
use mteu\Monitoring\Tests\Functional\Fixtures\ShortCacheProvider;
use mteu\Monitoring\Tests\Functional\Fixtures\ThrowingProvider;
use mteu\Monitoring\Tests\Functional\MonitoringFunctionalTestCase;
use mteu\Monitoring\Tests\Unit\Fixtures\Log\CollectingLogger;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LogLevel;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheException;

/**
 * MonitoringExecutionHandlerTest.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(MonitoringExecutionHandler::class)]
#[CoversClass(ProviderExecutionOutcome::class)]
final class MonitoringExecutionHandlerTest extends MonitoringFunctionalTestCase
{
    private MonitoringExecutionHandler $executionHandler;
    private MonitoringCacheManager $cacheManager;
    private CacheableProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->executionHandler = $this->get(MonitoringExecutionHandler::class);
        $this->cacheManager = $this->get(MonitoringCacheManager::class);
        $this->provider = new CacheableProvider();

        // Clear cache before each test
        $this->cacheManager->flushAll();
    }

    #[Test]
    public function cacheableProviderStoresResultOnInitialExecution(): void
    {
        // First execution should execute provider and cache result
        $result1 = $this->executionHandler->executeProvider($this->provider);

        self::assertTrue($result1->isHealthy());
        self::assertSame('test-cacheable-provider', $result1->getName());
        self::assertSame(1, $this->provider->getExecutionCount());
    }

    #[Test]
    public function cacheableProviderRetrievesResultFromCacheOnSubsequentCall(): void
    {
        // First execution - should miss cache and execute provider
        $result1 = $this->executionHandler->executeProvider($this->provider);
        self::assertSame(1, $this->provider->getExecutionCount());

        // Second execution - should hit cache, skip provider execution
        $result2 = $this->executionHandler->executeProvider($this->provider);

        self::assertSame(1, $this->provider->getExecutionCount(), 'Provider should not execute again');
        self::assertTrue($result2->isHealthy());
        self::assertSame('test-cacheable-provider', $result2->getName());

        // Results should be equivalent but not same instance (deserialized from cache)
        self::assertEquals($result1->isHealthy(), $result2->isHealthy());
        self::assertEquals($result1->getName(), $result2->getName());
    }

    #[Test]
    public function nonCacheableProviderAlwaysExecutes(): void
    {
        $nonCacheableProvider = new NonCacheableProvider();

        // First execution
        $result1 = $this->executionHandler->executeProvider($nonCacheableProvider);
        self::assertSame(1, $nonCacheableProvider->getExecutionCount());

        // Second execution should execute again (no caching)
        $result2 = $this->executionHandler->executeProvider($nonCacheableProvider);
        self::assertSame(2, $nonCacheableProvider->getExecutionCount());

        self::assertTrue($result1->isHealthy());
        self::assertTrue($result2->isHealthy());
    }

    #[Test]
    public function cacheInvalidationForcesProviderReexecution(): void
    {
        // First execution - cache miss
        $result1 = $this->executionHandler->executeProvider($this->provider);
        self::assertSame(1, $this->provider->getExecutionCount());

        // Second execution - cache hit
        $result2 = $this->executionHandler->executeProvider($this->provider);
        self::assertSame(1, $this->provider->getExecutionCount(), 'Provider should not execute again on a cache hit');

        // Flush cache for this provider
        $flushed = $this->cacheManager->flushProviderCache($this->provider::class);
        self::assertTrue($flushed, 'Cache flush should succeed');

        // Third execution - cache miss again after flush
        $result3 = $this->executionHandler->executeProvider($this->provider);
        self::assertSame(2, $this->provider->getExecutionCount(), 'Provider should execute again after cache flush');

        self::assertTrue($result3->isHealthy());
    }

    #[Test]
    public function expirationTimeIsRecordedForCachedResults(): void
    {
        // Execute provider to cache result
        $this->executionHandler->executeProvider($this->provider);

        // Check cache expiration time is set
        $cacheKey = $this->provider->getCacheKey();
        $expirationTime = $this->cacheManager->getCacheExpirationTime($cacheKey);

        self::assertNotNull($expirationTime, 'Cache expiration time should be set');
        self::assertGreaterThan(new \DateTimeImmutable(), $expirationTime, 'Cache should expire in the future');
    }

    #[Test]
    public function expiredCacheEntriesAreNotReused(): void
    {
        $shortCacheProvider = new ShortCacheProvider();

        // First execution - cache result with 1 second TTL
        $result1 = $this->executionHandler->executeProvider($shortCacheProvider);
        self::assertSame(1, $shortCacheProvider->getExecutionCount());

        // Wait for cache to expire
        sleep(2);

        // Second execution should miss cache (expired) and execute provider again
        $result2 = $this->executionHandler->executeProvider($shortCacheProvider);

        // FIXED: Expired cache should not be used, provider should execute again
        self::assertSame(2, $shortCacheProvider->getExecutionCount(), 'Expired cache should not be used');

        self::assertTrue($result1->isHealthy());
        self::assertTrue($result2->isHealthy());
    }

    #[Test]
    public function providersOfDifferentClassesWithTheSameHashedKeyDoNotShareACacheEntry(): void
    {
        $sharedKey = 'shared key/outside the identifier pattern';
        $healthy = new CacheableProvider($sharedKey);
        $unhealthy = new FixedKeyCacheableProvider($sharedKey, 'unhealthy-provider', Status::Unhealthy);

        $this->executionHandler->executeProviderWithMetadata($healthy);
        $outcome = $this->executionHandler->executeProviderWithMetadata($unhealthy);

        self::assertFalse($outcome->fromCache, 'A different provider class must not read another provider\'s cache entry');
        self::assertSame(Status::Unhealthy, $outcome->result->getStatus());
    }

    #[Test]
    public function differentHashedKeysOfTheSameProviderClassDoNotShareACacheEntry(): void
    {
        $first = new FixedKeyCacheableProvider('first key/outside the identifier pattern');
        $second = new FixedKeyCacheableProvider('second key/outside the identifier pattern', status: Status::Unhealthy);

        $this->executionHandler->executeProviderWithMetadata($first);
        $outcome = $this->executionHandler->executeProviderWithMetadata($second);

        self::assertFalse($outcome->fromCache);
        self::assertSame(Status::Unhealthy, $outcome->result->getStatus());
    }

    #[Test]
    public function throwingProviderIsLoggedAsErrorWithItsName(): void
    {
        $logger = new CollectingLogger();
        $executionHandler = new MonitoringExecutionHandler($this->cacheManager, $logger);

        $executionHandler->executeProviderWithMetadata(new ThrowingProvider());

        $errors = $logger->recordsWithLevel(LogLevel::ERROR);
        self::assertCount(1, $errors);
        self::assertSame('throwing-provider', $errors[0]['context']['provider'] ?? null);
        self::assertSame('Provider exploded during execution', $errors[0]['context']['exception'] ?? null);
    }

    #[Test]
    public function cacheExpiryOfAProviderWhoseCacheKeyThrowsIsUnknownAndLogged(): void
    {
        $provider = new class () implements CacheableMonitoringProvider {
            public function getName(): string
            {
                return 'broken-key-provider';
            }

            public function getDescription(): string
            {
                return '';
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
                return new MonitoringResult('broken-key-provider', Status::Healthy);
            }

            public function getCacheKey(): string
            {
                throw new \RuntimeException('cache key needs a site', 1783100002);
            }

            public function getCacheLifetime(): int
            {
                return 900;
            }
        };
        $logger = new CollectingLogger();

        $expiresAt = (new MonitoringExecutionHandler($this->cacheManager, $logger))->findCacheExpirationTime($provider);

        self::assertNull($expiresAt);
        self::assertSame(
            [[
                'level' => LogLevel::WARNING,
                'message' => 'Monitoring provider threw while building its cache key',
                'context' => [
                    'provider' => $provider::class,
                    'exceptionClass' => \RuntimeException::class,
                    'exception' => 'cache key needs a site',
                ],
            ]],
            $logger->records(),
        );
    }

    #[Test]
    public function namespacedCacheKeyIsStoredUnderItsReadableIdentifier(): void
    {
        $this->executionHandler->executeProvider(new FixedKeyCacheableProvider('Vendor\\Extension\\HealthKey'));

        self::assertNotNull(
            $this->cacheManager->getCachedResult('Vendor_Extension_HealthKey'),
            'Readable identifiers keep entries written by earlier versions reachable',
        );
    }

    #[Test]
    public function executeProviderWithMetadataReportsCacheMissOnFirstRun(): void
    {
        $outcome = $this->executionHandler->executeProviderWithMetadata($this->provider);

        self::assertFalse($outcome->fromCache, 'First run must not be reported as a cache hit');
        self::assertSame(1, $this->provider->getExecutionCount());
    }

    #[Test]
    public function executeProviderWithMetadataReportsCacheHitOnSubsequentRun(): void
    {
        $this->executionHandler->executeProviderWithMetadata($this->provider);
        $outcome = $this->executionHandler->executeProviderWithMetadata($this->provider);

        self::assertTrue($outcome->fromCache, 'Warm cache must be reported as a cache hit');
        self::assertSame(1, $this->provider->getExecutionCount(), 'Provider must not execute again');
    }

    #[Test]
    public function executeProviderWithMetadataBypassesCacheWhenUseCacheIsFalse(): void
    {
        $this->executionHandler->executeProviderWithMetadata($this->provider);
        $outcome = $this->executionHandler->executeProviderWithMetadata($this->provider, useCache: false);

        self::assertFalse($outcome->fromCache, 'useCache=false must skip the cache lookup');
        self::assertSame(2, $this->provider->getExecutionCount(), 'Provider must run again when cache is bypassed');
    }

    #[Test]
    public function executeProviderWithMetadataReportsNonCacheableProvidersAsUncached(): void
    {
        $nonCacheableProvider = new NonCacheableProvider();

        $outcome = $this->executionHandler->executeProviderWithMetadata($nonCacheableProvider);

        self::assertFalse($outcome->fromCache);
    }

    /**
     * @return \Generator<string, array{bool, bool}>
     */
    public static function skippedProviderStateProvider(): \Generator
    {
        yield 'enabled but inactive' => [true, false];
        yield 'disabled but active' => [false, true];
        yield 'disabled and inactive' => [false, false];
    }

    #[Test]
    #[DataProvider('skippedProviderStateProvider')]
    public function collectResultsSkipsProviderUnlessEnabledAndActiveAndKeepsGoing(bool $enabled, bool $active): void
    {
        $skipped = new ConfigurableProvider('skipped-provider', active: $active, enabled: $enabled);
        $executed = new ConfigurableProvider('executed-provider');

        $results = $this->executionHandler->collectResults([$skipped, $executed]);

        self::assertSame(['executed-provider'], array_keys($results));
    }

    #[Test]
    public function collectResultsWarnsOnlyAboutDuplicateProviderNames(): void
    {
        $logger = new CollectingLogger();
        $executionHandler = new MonitoringExecutionHandler($this->cacheManager, $logger);

        $executionHandler->collectResults([
            new ConfigurableProvider('unique-provider'),
            new ConfigurableProvider('duplicate-provider'),
            new ConfigurableProvider('duplicate-provider', healthy: false),
        ]);

        $warnings = $logger->recordsWithLevel(LogLevel::WARNING);
        self::assertCount(1, $warnings);
        self::assertSame('duplicate-provider', $warnings[0]['context']['provider'] ?? null);
    }

    #[Test]
    public function executeProviderWithMetadataIsolatesThrowingProviderAsUnhealthy(): void
    {
        $outcome = $this->executionHandler->executeProviderWithMetadata(new ThrowingProvider());

        self::assertFalse($outcome->fromCache);
        self::assertSame(Status::Unhealthy, $outcome->result->getStatus());
        self::assertStringNotContainsString('Provider exploded during execution', (string)$outcome->result->getReason());
    }

    /**
     * @return \Generator<string, array{non-empty-string}>
     */
    public static function cacheKeyOutsideTheTypo3IdentifierPatternProvider(): \Generator
    {
        yield 'spaces, slashes and colons' => ['hostile key/with:invalid*chars'];
        yield 'namespace separators' => ['Vendor\\Extension\\HealthKey'];
        yield 'longer than 250 characters' => [str_repeat('a', 251)];
    }

    #[Test]
    #[DataProvider('cacheKeyOutsideTheTypo3IdentifierPatternProvider')]
    public function cacheKeyOutsideTheTypo3IdentifierPatternIsCachedAndItsExpiryFound(string $cacheKey): void
    {
        $provider = new FixedKeyCacheableProvider($cacheKey);

        $first = $this->executionHandler->executeProviderWithMetadata($provider);
        $second = $this->executionHandler->executeProviderWithMetadata($provider);

        self::assertTrue($first->result->isHealthy(), 'An odd cache key must not turn into a provider failure');
        self::assertFalse($first->fromCache);
        self::assertTrue($second->fromCache);
        self::assertNotNull($this->executionHandler->findCacheExpirationTime($provider));
    }

    #[Test]
    public function collectResultsIsolatesThrowingProviderAsUnhealthy(): void
    {
        $healthy = new NonCacheableProvider();
        $throwing = new ThrowingProvider();

        $results = $this->executionHandler->collectResults([$throwing, $healthy]);

        self::assertCount(2, $results);

        self::assertArrayHasKey('throwing-provider', $results);
        self::assertSame(Status::Unhealthy, $results['throwing-provider']->getStatus());
        $reason = (string)$results['throwing-provider']->getReason();
        self::assertStringContainsString(\RuntimeException::class, $reason);
        self::assertStringNotContainsString(
            'Provider exploded during execution',
            $reason,
            'Exception messages may carry secrets and must stay out of reasons, which reach emails',
        );

        // A misbehaving provider must not prevent the healthy one from reporting.
        self::assertArrayHasKey('test-non-cacheable-provider', $results);
        self::assertTrue($results['test-non-cacheable-provider']->isHealthy());
    }

    #[Test]
    #[AllowMockObjectsWithoutExpectations]
    public function missingCacheBackendHandledGracefully(): void
    {
        // Create a separate MonitoringCacheManager with a non-existent cache identifier
        $cacheManagerMock = $this->createMock(CacheManager::class);
        $cacheManagerMock->method('getCache')
            ->willThrowException(new NoSuchCacheException('Cache does not exist', 1234567890));

        $monitoringCacheManager = new MonitoringCacheManager($cacheManagerMock);

        // This should handle NoSuchCacheException gracefully
        $result = $monitoringCacheManager->getCachedResult('test-key');
        self::assertNull($result, 'Should return null when cache backend is missing');

        $success = $monitoringCacheManager->setCachedResult('test-key', new MonitoringResult('test', Status::Healthy));
        self::assertFalse($success, 'Should return false when cache backend is missing');
    }
}
