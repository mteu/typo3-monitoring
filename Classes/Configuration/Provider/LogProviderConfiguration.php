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

namespace mteu\Monitoring\Configuration\Provider;

use mteu\TypedExtConf\Attribute\ExtConfProperty;
use mteu\TypedExtConf\Attribute\ExtensionConfig;

/**
 * Holds the operator's raw settings for the LogProvider without validating them.
 *
 * Providers are instantiated while the endpoint iterates over them, outside the per-provider error handling. A throwing
 * constructor here would turn a typo in the settings of a disabled provider into an HTTP 500 for the whole endpoint
 * (compare #159). The LogProvider validates these values instead and reports a misconfiguration as its own result.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[ExtensionConfig(extensionKey: 'monitoring')]
final readonly class LogProviderConfiguration implements ProviderConfiguration
{
    public function __construct(
        #[ExtConfProperty(path: 'provider.mteu\\Monitoring\\Provider\\LogProvider.enabled')]
        private bool $enabled = false,

        /**
         * Lowest PSR-3 level that turns the result degraded. An empty string disables this tier.
         */
        #[ExtConfProperty(path: 'provider.mteu\\Monitoring\\Provider\\LogProvider.degradedLevel')]
        public string $degradedLevel = 'error',

        /**
         * Lowest PSR-3 level that turns the result unhealthy (HTTP 503). An empty string disables this tier.
         */
        #[ExtConfProperty(path: 'provider.mteu\\Monitoring\\Provider\\LogProvider.unhealthyLevel')]
        public string $unhealthyLevel = '',

        /**
         * Length of the sliding window, in seconds, in which log entries are counted.
         */
        #[ExtConfProperty(path: 'provider.mteu\\Monitoring\\Provider\\LogProvider.timeWindow')]
        public int $timeWindow = 900,

        /**
         * Number of matching entries within the window needed before a tier applies.
         */
        #[ExtConfProperty(path: 'provider.mteu\\Monitoring\\Provider\\LogProvider.minimumEntries')]
        public int $minimumEntries = 1,
    ) {}

    public function isEnabled(): bool
    {
        return $this->enabled;
    }
}
