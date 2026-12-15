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

use mteu\Monitoring\Backend\Controller\ReporterController;
use mteu\Monitoring\Configuration\Authorizer\AdminUserAuthorizerConfiguration;
use mteu\Monitoring\Configuration\Authorizer\TokenAuthorizerConfiguration;
use mteu\Monitoring\Configuration\MonitoringConfiguration;
use mteu\Monitoring\Configuration\Reporter\EmailReporterConfiguration;
use mteu\Monitoring\Configuration\Reporter\ReportDispatcherConfiguration;
use mteu\Monitoring\Reporter\EmailReporter;
use mteu\Monitoring\Reporter\Reporter;
use mteu\Monitoring\Reporter\ReportThreshold;
use mteu\Monitoring\Tests\Functional\Fixtures\RecordingReporter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Http\Error\MethodNotAllowedException;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Mail\MailerInterface;

/**
 * ReporterControllerTest.
 *
 * Renders the reporters module and asserts on the reporter rows, the email settings and the dispatcher settings an
 * administrator sees. The reporter's transport behaviour is covered by the EmailReporter tests, not here.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[CoversClass(ReporterController::class)]
final class ReporterControllerTest extends BackendModuleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $configuration = $GLOBALS['TYPO3_CONF_VARS'];
        self::assertIsArray($configuration);

        $configuration['MAIL'] = [
            'transport' => 'null',
            'defaultMailFromName' => 'TYPO3 Monitoring Test',
            'defaultMailFromAddress' => 'system@example.com',
        ];
        $GLOBALS['TYPO3_CONF_VARS'] = $configuration;
    }

    #[Test]
    public function moduleExplainsHowToRegisterAReporterWhenNoneExists(): void
    {
        $text = self::visibleTextOf($this->dispatchReporters([], $this->configuration()));

        self::assertStringContainsString(
            'No monitoring reporters found. Reporters must either be enabled in the extension configuration or implement '
            . 'mteu\Monitoring\Reporter\Reporter to become available.',
            $text,
        );
    }

    /**
     * @return \Generator<string, array{RecordingReporter, string}>
     */
    public static function reporterRowProvider(): \Generator
    {
        yield 'active' => [new RecordingReporter(ReportThreshold::Always), 'RecordingReporter active 0 always'];
        yield 'inactive' => [new RecordingReporter(ReportThreshold::StateChange, active: false), 'RecordingReporter inactive 0 state-change'];
    }

    #[Test]
    #[DataProvider('reporterRowProvider')]
    public function reporterIsListedWithItsStateAndThreshold(RecordingReporter $reporter, string $expectedRow): void
    {
        $rows = self::reporterRowsOf(self::bodyOf($this->dispatchReporters([$reporter], $this->configuration())));

        self::assertSame([$expectedRow], $rows);
    }

    #[Test]
    public function emailReporterListsItsConfiguredRecipientsSubjectAndSender(): void
    {
        $emailConfiguration = new EmailReporterConfiguration(
            enabled: true,
            threshold: 'unhealthy',
            recipients: 'ops@example.com, admin@example.com',
            senderAddress: 'monitoring@example.com',
            subjectPrefix: '[Custom]',
        );

        $rows = self::reporterRowsOf(self::bodyOf($this->dispatchReporters(
            [$this->emailReporter($emailConfiguration), new RecordingReporter()],
            $this->configuration($emailConfiguration),
        )));

        self::assertCount(2, $rows);
        self::assertMatchesRegularExpression(
            '/^Email Reporter active -?\d+ unhealthy '
            . 'Recipients: ops@example\.com, admin@example\.com '
            . 'Subject prefix: \[Custom\] '
            . 'Sender: TYPO3 Monitoring Test <monitoring@example\.com>$/',
            $rows[0],
        );
        self::assertSame('RecordingReporter active 0 unhealthy', $rows[1]);
    }

    #[Test]
    public function emailReporterWithoutRecipientsOrSenderFallsBackToTheSystemDefaults(): void
    {
        $emailConfiguration = new EmailReporterConfiguration(enabled: true);

        $rows = self::reporterRowsOf(self::bodyOf($this->dispatchReporters(
            [$this->emailReporter($emailConfiguration)],
            $this->configuration($emailConfiguration),
        )));

        self::assertMatchesRegularExpression(
            '/^Email Reporter inactive -?\d+ state-change '
            . 'Recipients: No email recipients configured\. '
            . 'Subject prefix: \[Monitoring\] '
            . 'Sender: TYPO3 Monitoring Test <system@example\.com> \(System default\)$/',
            $rows[0],
        );
    }

    #[Test]
    public function emailSettingsUseTheBackendUsersLanguage(): void
    {
        $this->switchBackendUserLanguageTo('de');
        $emailConfiguration = new EmailReporterConfiguration(enabled: true);

        $rows = self::reporterRowsOf(self::bodyOf($this->dispatchReporters(
            [$this->emailReporter($emailConfiguration)],
            $this->configuration($emailConfiguration),
        )));

        self::assertStringContainsString('Keine E-Mail-Empfänger konfiguriert.', $rows[0]);
        self::assertStringContainsString('(Systemstandard)', $rows[0]);
    }

    /**
     * @return \Generator<string, array{ReportDispatcherConfiguration, string}>
     */
    public static function dispatcherSettingsProvider(): \Generator
    {
        yield 'defaults' => [
            new ReportDispatcherConfiguration(),
            'Reminder interval (seconds) 86400 Notify on recovery enabled Notify when no previous state is stored enabled',
        ];
        yield 'quiet' => [
            new ReportDispatcherConfiguration(reminderInterval: 3600, notifyOnRecovery: false, failOpenOnMissingState: false),
            'Reminder interval (seconds) 3600 Notify on recovery disabled Notify when no previous state is stored disabled',
        ];
        yield 'recovery only' => [
            new ReportDispatcherConfiguration(reminderInterval: 0, notifyOnRecovery: true, failOpenOnMissingState: false),
            'Reminder interval (seconds) 0 Notify on recovery enabled Notify when no previous state is stored disabled',
        ];
    }

    #[Test]
    #[DataProvider('dispatcherSettingsProvider')]
    public function dispatcherCardShowsTheActiveSettings(ReportDispatcherConfiguration $dispatcherConfiguration, string $expected): void
    {
        $text = self::visibleTextOf($this->dispatchReporters(
            [new RecordingReporter()],
            $this->configuration(dispatcherConfiguration: $dispatcherConfiguration),
        ));

        self::assertStringContainsString('Report Dispatcher Active settings ' . $expected, $text);
    }

    #[Test]
    public function moduleCanBeBookmarkedUnderItsOwnRoute(): void
    {
        self::skipBookmarkTestBelowTypo3V14();

        $body = self::bodyOf($this->dispatchReporters([], $this->configuration()));

        self::assertSame(
            ['route' => 'monitoring_reporters', 'displayName' => 'Monitoring: Reporters'],
            self::bookmarkButtonOf($body),
        );
    }

    #[Test]
    public function moduleRejectsRequestsOtherThanGet(): void
    {
        $this->expectException(MethodNotAllowedException::class);

        $this->dispatchReporters([], $this->configuration(), 'POST');
    }

    private function emailReporter(EmailReporterConfiguration $configuration): EmailReporter
    {
        return new EmailReporter(
            $configuration,
            $this->get(MailerInterface::class),
            new NullLogger(),
            $this->get(LanguageServiceFactory::class),
        );
    }

    private function configuration(
        EmailReporterConfiguration $emailConfiguration = new EmailReporterConfiguration(),
        ReportDispatcherConfiguration $dispatcherConfiguration = new ReportDispatcherConfiguration(),
    ): MonitoringConfiguration {
        return new MonitoringConfiguration(
            new TokenAuthorizerConfiguration(),
            new AdminUserAuthorizerConfiguration(),
            $emailConfiguration,
            $dispatcherConfiguration,
        );
    }

    /**
     * @return list<string>
     */
    private static function reporterRowsOf(string $body): array
    {
        self::assertSame(1, preg_match('#<tbody>(.*?)</tbody>#s', $body, $tableBody));
        preg_match_all('#<tr>(.*?)</tr>#s', $tableBody[1], $rows);

        return array_map(
            static fn(string $row): string => trim((string)preg_replace(
                '/\s+/u',
                ' ',
                html_entity_decode(strip_tags($row), ENT_QUOTES | ENT_HTML5),
            )),
            $rows[1],
        );
    }

    /**
     * @param list<Reporter> $reporters
     */
    private function dispatchReporters(
        array $reporters,
        MonitoringConfiguration $configuration,
        string $method = 'GET',
    ): ResponseInterface {
        $controller = new ReporterController(
            $this->get(ModuleTemplateFactory::class),
            $this->get(LanguageServiceFactory::class),
            $this->get(ModuleProvider::class),
            $this->get(UriBuilder::class),
            $reporters,
            $configuration,
        );

        return $controller($this->createModuleRequest('monitoring_reporters', $method));
    }
}
