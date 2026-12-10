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

namespace mteu\Monitoring\Tests\Unit\Configuration;

use mteu\Monitoring\Configuration\Exception\InvalidMonitoringConfigurationException;
use mteu\Monitoring\Configuration\MonitoringConfiguration;
use mteu\Monitoring\Configuration\MonitoringConfigurationLoader;
use mteu\TypedExtConf\Mapper\TreeMapperFactory;
use mteu\TypedExtConf\Provider\TypedExtensionConfigurationProvider;
use PHPUnit\Framework;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;

/**
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(MonitoringConfigurationLoader::class)]
#[CoversClass(InvalidMonitoringConfigurationException::class)]
final class MonitoringConfigurationLoaderTest extends Framework\TestCase
{
    private const string SECRET = 'do-not-leak-this-secret';

    #[Test]
    public function validConfigurationIsLoaded(): void
    {
        $loader = $this->createLoaderFromExtensionConfiguration([
            'api' => ['endpoint' => 'status/'],
        ]);

        self::assertSame('/status', $loader->load()->endpoint);
    }

    #[Test]
    public function schemaViolationIsReportedWithInvalidPathsButWithoutConfiguredValues(): void
    {
        $loader = $this->createLoaderFromExtensionConfiguration([
            'api' => ['endpoint' => ['not', 'a', 'string']],
            'authorizer' => [
                'mteu\\Monitoring\\Authorization\\TokenAuthorizer' => [
                    'enabled' => '1',
                    'secret' => self::SECRET,
                    'priority' => ['not', 'an', 'int'],
                ],
            ],
        ]);

        try {
            $loader->load();
            self::fail('Expected an InvalidMonitoringConfigurationException');
        } catch (InvalidMonitoringConfigurationException $exception) {
            self::assertNotSame([], $exception->invalidPaths);
            self::assertStringNotContainsString(self::SECRET, $this->collectMessages($exception));
        }
    }

    #[Test]
    public function unreadableExtensionConfigurationIsReportedAsInvalid(): void
    {
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willThrowException(
            new ExtensionConfigurationExtensionNotConfiguredException('Not configured', 1795944797),
        );
        $provider = new TypedExtensionConfigurationProvider($extensionConfiguration, new TreeMapperFactory());
        $loader = new MonitoringConfigurationLoader(
            static fn(): MonitoringConfiguration => $provider->get(MonitoringConfiguration::class),
        );

        $this->expectException(InvalidMonitoringConfigurationException::class);
        $this->expectExceptionCode(1795944796);

        $loader->load();
    }

    /**
     * @param array<string, mixed> $extensionConfigurationData
     */
    private function createLoaderFromExtensionConfiguration(array $extensionConfigurationData): MonitoringConfigurationLoader
    {
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturn($extensionConfigurationData);
        $provider = new TypedExtensionConfigurationProvider($extensionConfiguration, new TreeMapperFactory());

        return new MonitoringConfigurationLoader(
            static fn(): MonitoringConfiguration => $provider->get(MonitoringConfiguration::class),
        );
    }

    private function collectMessages(\Throwable $exception): string
    {
        $messages = [];

        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            $messages[] = $current->getMessage();
        }

        return implode(PHP_EOL, $messages);
    }
}
