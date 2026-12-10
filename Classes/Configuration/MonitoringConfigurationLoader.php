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

namespace mteu\Monitoring\Configuration;

use mteu\Monitoring\Configuration\Exception\InvalidMonitoringConfigurationException;
use mteu\TypedExtConf\Exception\ConfigurationException;
use mteu\TypedExtConf\Exception\SchemaValidationException;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * Defers mapping the extension configuration until it is needed. Services on the frontend request path depend on
 * this loader instead of MonitoringConfiguration, so a broken configuration cannot fail their construction.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
final readonly class MonitoringConfigurationLoader
{
    /**
     * @param \Closure(): MonitoringConfiguration $createConfiguration
     */
    public function __construct(
        #[AutowireServiceClosure(MonitoringConfiguration::class)]
        private \Closure $createConfiguration,
    ) {}

    /**
     * @throws InvalidMonitoringConfigurationException
     */
    public function load(): MonitoringConfiguration
    {
        try {
            return ($this->createConfiguration)();
        } catch (SchemaValidationException $exception) {
            throw InvalidMonitoringConfigurationException::fromSchemaValidation($exception);
        } catch (ConfigurationException $exception) {
            throw InvalidMonitoringConfigurationException::fromConfigurationError($exception);
        }
    }
}
