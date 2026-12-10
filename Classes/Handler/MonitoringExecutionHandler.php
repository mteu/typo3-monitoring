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

namespace mteu\Monitoring\Handler;

use mteu\Monitoring\Cache\MonitoringCacheManager;
use mteu\Monitoring\Provider\CacheableMonitoringProvider;
use mteu\Monitoring\Provider\MonitoringProvider;
use mteu\Monitoring\Result\MonitoringResult;
use mteu\Monitoring\Result\Result;
use mteu\Monitoring\Result\Status;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;

/**
 * MonitoringExecutionHandler.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
final readonly class MonitoringExecutionHandler
{
    public function __construct(
        private MonitoringCacheManager $cacheManager,
        private LoggerInterface $logger,
    ) {}

    /**
     * Executes every enabled and active provider.
     *
     * @param iterable<MonitoringProvider> $providers
     * @return array<non-empty-string, Result>
     */
    public function collectResults(iterable $providers): array
    {
        $results = [];

        foreach ($providers as $provider) {
            if (!$provider->isEnabled() || !$provider->isActive()) {
                continue;
            }

            $name = $provider->getName();

            if (array_key_exists($name, $results)) {
                $this->logger->warning('Duplicate monitoring provider name. An earlier result is overwritten', [
                    'provider' => $name,
                    'class' => $provider::class,
                ]);
            }

            $results[$name] = $this->executeProvider($provider);
        }

        return $results;
    }

    public function executeProvider(MonitoringProvider $provider): Result
    {
        return $this->executeProviderWithMetadata($provider)->result;
    }

    /**
     * Providers are an extension point. A throwing provider is reported as unhealthy, so it cannot take down the
     * endpoint, the CLI, the reporter or the backend modules for every other provider.
     */
    public function executeProviderWithMetadata(MonitoringProvider $provider, bool $useCache = true): ProviderExecutionOutcome
    {
        try {
            return $provider instanceof CacheableMonitoringProvider
                ? $this->executeWithCaching($provider, $useCache)
                : $this->executeWithoutCaching($provider);
        } catch (\Throwable $e) {
            $name = $provider->getName();

            $this->logger->error('Monitoring provider threw during execution', [
                'provider' => $name,
                'class' => $provider::class,
                'exceptionClass' => $e::class,
                'exception' => $e->getMessage(),
            ]);

            // Reasons reach the backend module and report emails. Exception messages often carry hosts,
            // credentials or SQL, so they stay in the log.
            return new ProviderExecutionOutcome(
                new MonitoringResult(
                    $name,
                    Status::Unhealthy,
                    sprintf('Provider threw %s during execution. See the TYPO3 log for details.', $e::class),
                ),
                false,
            );
        }
    }

    public function findCacheExpirationTime(CacheableMonitoringProvider $provider): ?\DateTimeImmutable
    {
        try {
            $cacheIdentifier = $this->cacheIdentifierFor($provider);
        } catch (\Throwable $e) {
            $this->logger->warning('Monitoring provider threw while building its cache key', [
                'provider' => $provider::class,
                'exceptionClass' => $e::class,
                'exception' => $e->getMessage(),
            ]);

            return null;
        }

        return $this->cacheManager->getCacheExpirationTime($cacheIdentifier);
    }

    private function executeWithoutCaching(MonitoringProvider $provider): ProviderExecutionOutcome
    {
        return new ProviderExecutionOutcome($provider->execute(), false);
    }

    private function executeWithCaching(
        CacheableMonitoringProvider $provider,
        bool $useCache,
    ): ProviderExecutionOutcome {
        $cacheKey = $this->cacheIdentifierFor($provider);

        if ($useCache) {
            $cachedResult = $this->cacheManager->getCachedResult($cacheKey);

            if ($cachedResult !== null) {
                return new ProviderExecutionOutcome($cachedResult, true);
            }
        }

        $result = $provider->execute();

        $this->cacheManager->setCachedResult(
            $cacheKey,
            $result,
            [$this->cacheManager->providerTag($provider::class)],
            $provider->getCacheLifetime(),
        );

        return new ProviderExecutionOutcome($result, false);
    }

    /**
     * Keys that already form a valid TYPO3 cache identifier keep their readable form, so existing entries survive.
     * Any other key is hashed, together with the provider class to keep providers apart.
     */
    private function cacheIdentifierFor(CacheableMonitoringProvider $provider): string
    {
        $cacheKey = $provider->getCacheKey();
        $readableIdentifier = str_replace('\\', '_', $cacheKey);

        if (preg_match(FrontendInterface::PATTERN_ENTRYIDENTIFIER, $readableIdentifier) === 1) {
            return $readableIdentifier;
        }

        return 'monitoring_' . hash('xxh128', $provider::class . '|' . $cacheKey);
    }
}
