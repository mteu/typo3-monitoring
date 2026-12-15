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

use mteu\Monitoring\Configuration\Authorizer\AdminUserAuthorizerConfiguration;
use mteu\Monitoring\Configuration\Authorizer\TokenAuthorizerConfiguration;
use mteu\Monitoring\Configuration\MonitoringConfiguration;
use mteu\Monitoring\Configuration\Provider\SchedulerProviderConfiguration;
use mteu\Monitoring\Configuration\Reporter\EmailReporterConfiguration;
use mteu\Monitoring\Configuration\Reporter\ReportDispatcherConfiguration;
use mteu\TypedExtConf\Mapper\TreeMapperFactory;
use mteu\TypedExtConf\Provider\TypedExtensionConfigurationProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * ExtensionConfigurationDefaultsTest.
 *
 * The constructor defaults apply whenever a key is missing from the stored extension configuration, for example
 * after an update added a setting. They must match the defaults a fresh installation gets from
 * ext_conf_template.txt, or the same site behaves differently depending on its install history.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(MonitoringConfiguration::class)]
#[CoversClass(TokenAuthorizerConfiguration::class)]
#[CoversClass(AdminUserAuthorizerConfiguration::class)]
#[CoversClass(EmailReporterConfiguration::class)]
#[CoversClass(ReportDispatcherConfiguration::class)]
#[CoversClass(SchedulerProviderConfiguration::class)]
final class ExtensionConfigurationDefaultsTest extends TestCase
{
    private const string TEMPLATE_PATH = __DIR__ . '/../../../ext_conf_template.txt';

    /**
     * @return \Generator<string, array{class-string}>
     */
    public static function configurationClassProvider(): \Generator
    {
        yield 'monitoring' => [MonitoringConfiguration::class];
        yield 'token authorizer' => [TokenAuthorizerConfiguration::class];
        yield 'admin user authorizer' => [AdminUserAuthorizerConfiguration::class];
        yield 'email reporter' => [EmailReporterConfiguration::class];
        yield 'report dispatcher' => [ReportDispatcherConfiguration::class];
        yield 'scheduler provider' => [SchedulerProviderConfiguration::class];
    }

    /**
     * @param class-string $configurationClass
     */
    #[Test]
    #[DataProvider('configurationClassProvider')]
    public function missingSettingsFallBackToTheTemplateDefaults(string $configurationClass): void
    {
        self::assertEquals(
            $this->map($configurationClass, self::parseTemplate((string)file_get_contents(self::TEMPLATE_PATH))),
            $this->map($configurationClass, []),
        );
    }

    #[Test]
    public function templateParserReadsNestedBlocksAndSkipsComments(): void
    {
        $template = <<<'TXT'
            # cat=basic/1; type=string; label=Endpoint
            api {
                endpoint=/monitor/health
                # comment inside a block
                vendor\Package\Class {
                    secret=
                }
            }
            flag=1
            TXT;

        self::assertSame(
            ['api' => ['endpoint' => '/monitor/health', 'vendor\Package\Class' => ['secret' => '']], 'flag' => '1'],
            self::parseTemplate($template),
        );
    }

    /**
     * @template T of object
     * @param class-string<T> $configurationClass
     * @param array<string, mixed> $storedConfiguration
     * @return T
     */
    private function map(string $configurationClass, array $storedConfiguration): object
    {
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturn($storedConfiguration);

        return (new TypedExtensionConfigurationProvider($extensionConfiguration, new TreeMapperFactory()))
            ->get($configurationClass);
    }

    /**
     * Values stay strings, as TYPO3 stores them.
     *
     * @return array<string, mixed> nested settings, mixed because blocks and values share one level
     */
    private static function parseTemplate(string $template): array
    {
        $root = [];
        $stack = [&$root];

        foreach (preg_split('/\R/', $template) ?: [] as $line) {
            $line = trim($line);
            $current = &$stack[array_key_last($stack)];

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if ($line === '}') {
                array_pop($stack);
                continue;
            }

            if (str_ends_with($line, '{')) {
                $key = rtrim(substr($line, 0, -1));
                $current[$key] = [];
                $stack[] = &$current[$key];
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $current[trim($key)] = trim($value);
        }

        return $root;
    }
}
