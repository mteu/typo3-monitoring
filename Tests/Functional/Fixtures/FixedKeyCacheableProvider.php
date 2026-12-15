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

namespace mteu\Monitoring\Tests\Functional\Fixtures;

use mteu\Monitoring\Provider\CacheableMonitoringProvider;
use mteu\Monitoring\Result\MonitoringResult;
use mteu\Monitoring\Result\Result;
use mteu\Monitoring\Result\Status;

/**
 * FixedKeyCacheableProvider.
 *
 * Cacheable provider whose cache key is passed in, so tests can use keys TYPO3 rejects as cache identifiers.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
final readonly class FixedKeyCacheableProvider implements CacheableMonitoringProvider
{
    /**
     * @param non-empty-string $name
     */
    public function __construct(
        private string $cacheKey,
        private string $name = 'fixed-key-provider',
        private Status $status = Status::Healthy,
    ) {}

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): string
    {
        return 'Cacheable provider with a caller-defined cache key';
    }

    public function isEnabled(): bool
    {
        return true;
    }

    public function isActive(): bool
    {
        return true;
    }

    public function execute(): Result
    {
        return new MonitoringResult($this->name, $this->status);
    }

    public function getCacheKey(): string
    {
        return $this->cacheKey;
    }

    public function getCacheLifetime(): int
    {
        return 900;
    }
}
