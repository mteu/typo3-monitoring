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

namespace mteu\Monitoring\Tests\Unit\Provider;

use mteu\Monitoring\Configuration\Provider\SchedulerProviderConfiguration;
use mteu\Monitoring\Provider\Scheduler\SchedulerProvider;
use mteu\Monitoring\Provider\Scheduler\SchedulerTask;
use mteu\Monitoring\Result\MonitoringResult;
use mteu\Monitoring\Result\Status;
use mteu\Monitoring\Tests\Unit\Fixtures\Language\XliffLanguageServiceFactoryTrait;
use mteu\Monitoring\Tests\Unit\Fixtures\Log\CollectingLogger;
use mteu\Monitoring\Tests\Unit\Fixtures\Scheduler\SchedulerHeartbeatStub;
use mteu\Monitoring\Tests\Unit\Fixtures\Scheduler\SchedulerTaskRepositoryStub;
use PHPUnit\Framework;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Routing\UriBuilder as BackendUriBuilder;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * SchedulerProviderTest.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[Framework\Attributes\CoversClass(SchedulerProvider::class)]
#[Framework\Attributes\UsesClass(SchedulerTask::class)]
final class SchedulerProviderTest extends Framework\TestCase
{
    use XliffLanguageServiceFactoryTrait;

    private const int NOW = 1_700_000_000;

    #[Test]
    public function getName(): void
    {
        self::assertSame('Scheduler', $this->createProvider()->getName());
    }

    #[Test]
    public function getDescriptionMentionsTheScheduler(): void
    {
        self::assertStringContainsString('scheduler', $this->createProvider()->getDescription());
    }

    #[Test]
    public function isEnabledReturnsTrueByDefault(): void
    {
        self::assertTrue($this->createProvider()->isEnabled());
    }

    #[Test]
    public function isEnabledReturnsFalseWhenDisabledInConfiguration(): void
    {
        $provider = $this->createProvider(
            configuration: new SchedulerProviderConfiguration(enabled: false),
        );

        self::assertFalse($provider->isEnabled());
    }

    #[Test]
    public function executeProducesThreeSubResultsByDefault(): void
    {
        $result = $this->createProvider()->execute();

        self::assertCount(3, $result->getSubResults());
    }

    #[Test]
    public function executeReportsHealthyWhenHeartbeatIsRecentAndNoTasksFailedOrOverdue(): void
    {
        $result = $this->createProvider()->execute();

        self::assertInstanceOf(MonitoringResult::class, $result);
        self::assertTrue($result->isHealthy());
    }

    #[Test]
    public function executeReportsUnhealthyWhenHeartbeatIsStale(): void
    {
        $result = $this->createProvider(lastRunEnd: self::NOW - 10_000)->execute();

        self::assertFalse($result->isHealthy());

        $heartbeat = $result->getSubResults()[0];
        self::assertSame('Scheduler', $heartbeat->getName());
        self::assertFalse($heartbeat->isHealthy());
    }

    #[Test]
    public function staleHeartbeatReasonStatesTheRealAgeNotASingleSecond(): void
    {
        // 10 000 s = 2 h 46 m 40 s; formatAge drops seconds when minutes > 0 → "2 hours and 46 minutes".
        $result = $this->createProvider(lastRunEnd: self::NOW - 10_000)->execute();

        $reason = (string)$result->getSubResults()[0]->getReason();

        self::assertStringContainsString('2 hours and 46 minutes ago', $reason);
        self::assertStringNotContainsString('1 seconds ago', $reason);
    }

    #[Test]
    public function executeReportsUnhealthyWhenNoRunWasRecorded(): void
    {
        $result = $this->createProvider(lastRunEnd: null)->execute();

        self::assertFalse($result->isHealthy());
    }

    #[Test]
    public function staleHeartbeatReasonContainsCompoundAge(): void
    {
        $result = $this->createProvider(
            lastRunEnd: self::NOW - 10_000,
            hasRunningTask: true,
        )->execute();

        $heartbeat = $result->getSubResults()[0];
        self::assertSame('Scheduler', $heartbeat->getName());
        self::assertTrue($heartbeat->isHealthy());
        self::assertStringContainsString('currently running', (string)$heartbeat->getReason());
    }

    #[Test]
    public function heartbeatDegradesToUnhealthyWhenTheRunningTaskQueryThrows(): void
    {
        $result = $this->createProvider(failingQueries: ['hasRunningTask'])->execute();

        $heartbeat = $result->getSubResults()[0];
        self::assertSame('Scheduler', $heartbeat->getName());
        self::assertSame(Status::Unhealthy, $heartbeat->getStatus());
        self::assertStringContainsString(\RuntimeException::class, (string)$heartbeat->getReason());
        self::assertStringNotContainsString(
            'hasRunningTask query failed',
            (string)$heartbeat->getReason(),
            'Exception messages may carry secrets and must stay out of reasons, which reach emails',
        );

        self::assertFalse($result->isHealthy());
    }

    #[Test]
    public function failedQueryIsLoggedWithCheckNameExceptionClassAndMessage(): void
    {
        $logger = new CollectingLogger();

        $this->createProvider(failingQueries: ['hasRunningTask'], logger: $logger)->execute();

        $errors = $logger->recordsWithLevel(LogLevel::ERROR);
        self::assertCount(1, $errors);
        self::assertSame('Scheduler monitoring query failed.', $errors[0]['message']);
        self::assertSame(
            [
                'check' => 'Scheduler',
                'exceptionClass' => \RuntimeException::class,
                'exception' => 'hasRunningTask query failed',
            ],
            $errors[0]['context'],
        );
    }

    #[Test]
    public function missingLastRunStaysHealthyWhileATaskIsRunning(): void
    {
        $result = $this->createProvider(
            lastRunEnd: null,
            hasRunningTask: true,
        )->execute();

        self::assertTrue($result->getSubResults()[0]->isHealthy());
    }

    /**
     * @return \Generator<string, array{int, int, int, string}>
     */
    public static function taskCountMessageProvider(): \Generator
    {
        yield 'one failed task' => [1, 0, 2, '1 task reported an execution failure.'];
        yield 'two failed tasks' => [2, 0, 2, '2 tasks reported an execution failure.'];
        yield 'one overdue task' => [0, 1, 1, '1 task is overdue by more than 300 seconds.'];
        yield 'two overdue tasks' => [0, 2, 1, '2 tasks are overdue by more than 300 seconds.'];
    }

    #[Test]
    #[DataProvider('taskCountMessageProvider')]
    public function taskCountMessageUsesSingularOnlyForExactlyOneTask(
        int $failedCount,
        int $overdueCount,
        int $subResultIndex,
        string $expectedReason,
    ): void {
        $result = $this->createProvider(failedCount: $failedCount, overdueCount: $overdueCount)->execute();

        $subResult = $result->getSubResults()[$subResultIndex];
        self::assertFalse($subResult->isHealthy());
        self::assertSame($expectedReason, $subResult->getReason());
    }

    /**
     * @return \Generator<string, array{int, bool}>
     */
    public static function overdueGracePeriodProvider(): \Generator
    {
        yield 'due within the grace period' => [self::NOW - 299, true];
        yield 'due exactly one grace period ago' => [self::NOW - 300, true];
        yield 'due longer than the grace period ago' => [self::NOW - 301, false];
    }

    #[Test]
    #[DataProvider('overdueGracePeriodProvider')]
    public function taskCountsAsOverdueOnlyAfterTheConfiguredGracePeriod(int $nextExecution, bool $expectedHealthy): void
    {
        $result = $this->createProvider(nextExecutions: [$nextExecution])->execute();

        self::assertSame($expectedHealthy, $result->getSubResults()[1]->isHealthy());
    }

    /**
     * @return \Generator<string, array{int, string}>
     */
    public static function heartbeatAgeProvider(): \Generator
    {
        yield 'seconds' => [59, '59 seconds'];
        yield 'one minute' => [61, '1 minute'];
        yield 'just under an hour' => [3_540, '59 minutes'];
        yield 'whole hours' => [7_200, '2 hours'];
        yield 'hours and minutes' => [3_660, '1 hour and 1 minute'];
        yield 'just under a day' => [82_800, '23 hours'];
        yield 'one day' => [86_400, '1 day'];
        yield 'day and hour' => [90_000, '1 day and 1 hour'];
        yield 'days and hours' => [183_600, '2 days and 3 hours'];
    }

    #[Test]
    #[DataProvider('heartbeatAgeProvider')]
    public function staleHeartbeatReasonStatesTheAgeInTheLargestUnits(int $ageInSeconds, string $expectedAge): void
    {
        $result = $this->createProvider(
            configuration: new SchedulerProviderConfiguration(heartbeatThreshold: 30),
            lastRunEnd: self::NOW - $ageInSeconds,
        )->execute();

        self::assertStringStartsWith(
            sprintf('Scheduler last ran %s ago (at ', $expectedAge),
            (string)$result->getSubResults()[0]->getReason(),
        );
    }

    /**
     * @return \Generator<string, array{string, int, string}>
     */
    public static function failingCountQueryProvider(): \Generator
    {
        yield 'failed tasks' => ['countFailedTasks', 2, 'Failed Tasks'];
        yield 'overdue tasks' => ['countOverdueTasks', 1, 'Overdue Tasks'];
    }

    #[Test]
    #[DataProvider('failingCountQueryProvider')]
    public function failingCountQueryMakesItsCheckUnhealthyWithoutLeakingTheMessage(
        string $query,
        int $subResultIndex,
        string $checkName,
    ): void {
        $logger = new CollectingLogger();

        $result = $this->createProvider(failingQueries: [$query], logger: $logger)->execute();

        $subResult = $result->getSubResults()[$subResultIndex];
        self::assertSame($checkName, $subResult->getName());
        self::assertSame(Status::Unhealthy, $subResult->getStatus());
        self::assertSame(
            'Could not query scheduler tasks (RuntimeException). See the TYPO3 log for details.',
            $subResult->getReason(),
        );
        self::assertSame($checkName, $logger->recordsWithLevel(LogLevel::ERROR)[0]['context']['check'] ?? null);
    }

    /**
     * @return \Generator<string, array{string, int, int, int}>
     */
    public static function failingSampleQueryProvider(): \Generator
    {
        yield 'failed task sample' => ['getFailedTaskSample', 1, 0, 2];
        yield 'overdue task sample' => ['getOverdueTaskSample', 0, 1, 1];
    }

    #[Test]
    #[DataProvider('failingSampleQueryProvider')]
    public function failingSampleQueryStillReportsTheCountAndLogsAWarning(
        string $query,
        int $failedCount,
        int $overdueCount,
        int $subResultIndex,
    ): void {
        $logger = new CollectingLogger();

        $result = $this->createProvider(
            failedCount: $failedCount,
            overdueCount: $overdueCount,
            failingQueries: [$query],
            logger: $logger,
        )->execute();

        self::assertStringEndsWith('.', (string)$result->getSubResults()[$subResultIndex]->getReason());
        $warnings = $logger->recordsWithLevel(LogLevel::WARNING);
        self::assertCount(1, $warnings);
        self::assertSame($query . ' query failed', $warnings[0]['context']['exception'] ?? null);
    }

    #[Test]
    public function sampleListsEveryTaskAsListItems(): void
    {
        $result = $this->createProvider(
            failedCount: 2,
            failedSample: [new SchedulerTask(42, 'Import task'), new SchedulerTask(43, 'Export task')],
        )->execute();

        self::assertSame(
            '2 tasks reported an execution failure:<ul><li>#42 (Import task)</li><li>#43 (Export task)</li></ul>',
            $result->getSubResults()[2]->getReason(),
        );
    }

    #[Test]
    public function taskLabelQuotesAreEscapedForAttributeContexts(): void
    {
        $result = $this->createProvider(
            failedCount: 1,
            failedSample: [new SchedulerTask(42, 'Say "hi" & \'bye\'')],
        )->execute();

        self::assertStringContainsString(
            'Say &quot;hi&quot; &amp; &apos;bye&apos;',
            (string)$result->getSubResults()[2]->getReason(),
        );
    }

    #[Test]
    public function reasonsUseTheBackendUsersLanguage(): void
    {
        $GLOBALS['BE_USER'] = self::createStub(BackendUserAuthentication::class);

        try {
            $result = $this->createProvider(
                failedCount: 1,
                languageServiceFactory: $this->createLanguageServiceFactoryTaggingTheUser(),
            )->execute();
        } finally {
            unset($GLOBALS['BE_USER']);
        }

        self::assertStringStartsWith('[user] ', (string)$result->getReason());
    }

    #[Test]
    public function unhealthyResultCarriesTopLevelReason(): void
    {
        $result = $this->createProvider(failedCount: 1)->execute();

        self::assertFalse($result->isHealthy());
        self::assertStringContainsString('One or more scheduler health checks failed. See sub-results for details.', (string)$result->getReason());
    }

    #[Test]
    public function overdueReasonIncludesADeepLinkToTheTask(): void
    {
        $result = $this->createProvider(
            overdueCount: 1,
            overdueSample: [new SchedulerTask(7, 'Cleanup task')],
            taskLinkBaseUri: 'https://example.com/typo3/record/edit',
        )->execute();

        $overdue = $result->getSubResults()[1];
        self::assertSame('Overdue Tasks', $overdue->getName());

        $reason = (string)$overdue->getReason();
        self::assertStringContainsString('#7 (Cleanup task)', $reason);
        self::assertStringContainsString('https://example.com/typo3/record/edit', $reason);
    }

    #[Test]
    public function failedReasonIncludesADeepLinkToTheTask(): void
    {
        $result = $this->createProvider(
            failedCount: 1,
            failedSample: [new SchedulerTask(42, 'Import task')],
            taskLinkBaseUri: 'https://example.com/typo3/record/edit',
        )->execute();

        $failed = $result->getSubResults()[2];
        self::assertSame('Failed Tasks', $failed->getName());

        $reason = (string)$failed->getReason();
        self::assertStringContainsString('#42 (Import task)', $reason);
        self::assertStringContainsString('https://example.com/typo3/record/edit', $reason);
    }

    #[Test]
    public function disabledHeartbeatCheckStaysHealthyWithoutAnyRecordedRun(): void
    {
        $result = $this->createProvider(
            configuration: new SchedulerProviderConfiguration(heartbeatThreshold: 0),
            lastRunEnd: null,
        )->execute();

        $heartbeat = $result->getSubResults()[0];
        self::assertTrue($heartbeat->isHealthy());
        self::assertStringContainsString('disabled', (string)$heartbeat->getReason());
    }

    #[Test]
    public function disabledOverdueCheckStaysHealthyDespiteOverdueTasks(): void
    {
        $result = $this->createProvider(
            configuration: new SchedulerProviderConfiguration(overdueThreshold: 0),
            overdueCount: 5,
        )->execute();

        $overdue = $result->getSubResults()[1];
        self::assertTrue($overdue->isHealthy());
        self::assertStringContainsString('disabled', (string)$overdue->getReason());
    }

    #[Test]
    public function overdueTasksAreUnhealthyByDefault(): void
    {
        $overdue = $this->createProvider(overdueCount: 2)->execute()->getSubResults()[1];

        self::assertSame(Status::Unhealthy, $overdue->getStatus());
    }

    #[Test]
    public function overdueSeverityCanBeDowngradedToDegraded(): void
    {
        $result = $this->createProvider(
            configuration: new SchedulerProviderConfiguration(overdueSeverity: Status::Degraded),
            overdueCount: 2,
        )->execute();

        $overdue = $result->getSubResults()[1];
        self::assertSame(Status::Degraded, $overdue->getStatus());

        // Degraded is not an outage: the aggregated result stays a non-failing 200.
        self::assertSame(Status::Degraded, $result->getStatus());
        self::assertTrue($result->isHealthy());
    }

    #[Test]
    public function staleHeartbeatSeverityCanBeDowngradedToDegraded(): void
    {
        $result = $this->createProvider(
            configuration: new SchedulerProviderConfiguration(heartbeatStaleSeverity: Status::Degraded),
            lastRunEnd: self::NOW - 10_000,
        )->execute();

        $heartbeat = $result->getSubResults()[0];
        self::assertSame(Status::Degraded, $heartbeat->getStatus());
        self::assertTrue($result->isHealthy());
    }

    #[Test]
    public function failedTasksStayUnhealthyEvenWhenOverdueSeverityIsDegraded(): void
    {
        $result = $this->createProvider(
            configuration: new SchedulerProviderConfiguration(overdueSeverity: Status::Degraded),
            failedCount: 1,
        )->execute();

        self::assertSame(Status::Unhealthy, $result->getSubResults()[2]->getStatus());
        self::assertFalse($result->isHealthy());
    }

    #[Test]
    public function heartbeatThatNeverRanStaysUnhealthyEvenWhenStaleSeverityIsDegraded(): void
    {
        $result = $this->createProvider(
            configuration: new SchedulerProviderConfiguration(heartbeatStaleSeverity: Status::Degraded),
            lastRunEnd: null,
        )->execute();

        self::assertSame(Status::Unhealthy, $result->getSubResults()[0]->getStatus());
        self::assertFalse($result->isHealthy());
    }

    #[Test]
    public function heartbeatAgeEqualToTheThresholdIsStillHealthy(): void
    {
        $configuration = new SchedulerProviderConfiguration();

        $result = $this->createProvider(
            configuration: $configuration,
            lastRunEnd: self::NOW - $configuration->heartbeatThreshold,
        )->execute();

        self::assertTrue($result->getSubResults()[0]->isHealthy());
    }

    #[Test]
    public function sampleFallsBackToThePlainLabelWhenNoLinkCanBeBuilt(): void
    {
        $result = $this->createProvider(
            failedCount: 1,
            failedSample: [new SchedulerTask(42, 'Import task')],
            taskLinkBaseUri: null,
        )->execute();

        $reason = (string)$result->getSubResults()[2]->getReason();
        self::assertStringContainsString('<li>#42 (Import task)</li>', $reason);
        self::assertStringNotContainsString('<a ', $reason);
    }

    #[Test]
    public function taskLabelIsHtmlEscapedInTheLinkedSample(): void
    {
        $result = $this->createProvider(
            failedCount: 1,
            failedSample: [new SchedulerTask(42, '<script>alert(1)</script>')],
            taskLinkBaseUri: 'https://example.com/typo3/record/edit',
        )->execute();

        $reason = (string)$result->getSubResults()[2]->getReason();
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $reason);
        self::assertStringNotContainsString('<script>', $reason);
    }

    #[Test]
    public function taskLabelIsHtmlEscapedInThePlainSampleFallback(): void
    {
        $result = $this->createProvider(
            failedCount: 1,
            failedSample: [new SchedulerTask(42, '<script>alert(1)</script>')],
            taskLinkBaseUri: null,
        )->execute();

        $reason = (string)$result->getSubResults()[2]->getReason();
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $reason);
        self::assertStringNotContainsString('<script>', $reason);
    }

    #[Test]
    public function usesSchedulerModuleRouteWhenItExists(): void
    {
        $uriBuilder = self::createMock(BackendUriBuilder::class);
        $uriBuilder
            ->expects(self::once())
            ->method('buildUriFromRoute')
            ->with('scheduler_manage', ['action' => 'edit', 'uid' => 42])
            ->willReturn(new Uri('/typo3/module/scheduler?action=edit&uid=42'))
        ;

        $link = $this->createProviderWithRouting(hasSchedulerRoute: true, uriBuilder: $uriBuilder)->buildEditLink(42);

        self::assertSame('/typo3/module/scheduler?action=edit&uid=42', $link);
    }

    #[Test]
    public function usesRecordEditRouteWhenSchedulerModuleRouteIsMissing(): void
    {
        $uriBuilder = self::createMock(BackendUriBuilder::class);
        $uriBuilder
            ->expects(self::once())
            ->method('buildUriFromRoute')
            ->with('record_edit', ['edit' => ['tx_scheduler_task' => [42 => 'edit']]])
            ->willReturn(new Uri('/typo3/record/edit?token=abc'))
        ;

        $link = $this->createProviderWithRouting(hasSchedulerRoute: false, uriBuilder: $uriBuilder)->buildEditLink(42);

        self::assertSame('/typo3/record/edit?token=abc', $link);
    }

    #[Test]
    public function buildEditLinkReturnsNullWhenNoRouteCanBeResolved(): void
    {
        $logger = new CollectingLogger();
        $uriBuilder = self::createStub(BackendUriBuilder::class);
        $uriBuilder->method('buildUriFromRoute')->willThrowException(new RouteNotFoundException('no route'));

        self::assertNull(
            $this->createProviderWithRouting(hasSchedulerRoute: false, uriBuilder: $uriBuilder, logger: $logger)->buildEditLink(42),
        );

        $warnings = $logger->recordsWithLevel(LogLevel::WARNING);
        self::assertCount(1, $warnings);
        self::assertSame(['uid' => 42, 'exception' => 'no route'], $warnings[0]['context']);
    }

    #[Test]
    public function renderEditLinkWrapsTheUriInAnAnchorTag(): void
    {
        $uriBuilder = self::createStub(BackendUriBuilder::class);
        $uriBuilder->method('buildUriFromRoute')->willReturn(new Uri('/typo3/record/edit?uid=42'));

        $rendered = $this->createProviderWithRouting(hasSchedulerRoute: false, uriBuilder: $uriBuilder)
            ->renderEditLink(42, '#42 (Import task)');

        self::assertSame('<a href="/typo3/record/edit?uid=42">#42 (Import task)</a>', $rendered);
    }

    #[Test]
    public function renderEditLinkReturnsNullInsteadOfAnAnchorWithEmptyHref(): void
    {
        $uriBuilder = self::createStub(BackendUriBuilder::class);
        $uriBuilder->method('buildUriFromRoute')->willThrowException(new RouteNotFoundException());

        $rendered = $this->createProviderWithRouting(hasSchedulerRoute: false, uriBuilder: $uriBuilder)
            ->renderEditLink(42, '#42 (Import task)');

        self::assertNull($rendered);
    }

    /**
     * @param list<SchedulerTask> $overdueSample
     * @param list<SchedulerTask> $failedSample
     * @param list<string> $failingQueries
     * @param list<int> $nextExecutions
     */
    private function createProvider(
        ?SchedulerProviderConfiguration $configuration = null,
        ?int $lastRunEnd = self::NOW - 60,
        int $failedCount = 0,
        int $overdueCount = 0,
        array $overdueSample = [],
        array $failedSample = [],
        ?string $taskLinkBaseUri = null,
        bool $hasRunningTask = false,
        array $failingQueries = [],
        array $nextExecutions = [],
        LoggerInterface $logger = new NullLogger(),
        ?LanguageServiceFactory $languageServiceFactory = null,
    ): SchedulerProvider {
        return new SchedulerProvider(
            $configuration ?? new SchedulerProviderConfiguration(),
            new SchedulerTaskRepositoryStub(
                failedCount: $failedCount,
                overdueCount: $overdueCount,
                failedSample: $failedSample,
                overdueSample: $overdueSample,
                hasRunningTask: $hasRunningTask,
                failingQueries: $failingQueries,
                nextExecutions: $nextExecutions,
            ),
            new SchedulerHeartbeatStub($lastRunEnd),
            new MockClock((new \DateTimeImmutable())->setTimestamp(self::NOW)),
            $logger,
            self::createStub(Router::class),
            $this->createUriBuilder($taskLinkBaseUri),
            $languageServiceFactory ?? $this->createEnglishLanguageServiceFactory(),
        );
    }

    private function createProviderWithRouting(
        bool $hasSchedulerRoute,
        BackendUriBuilder $uriBuilder,
        LoggerInterface $logger = new NullLogger(),
    ): SchedulerProvider {
        $router = self::createStub(Router::class);
        $router->method('hasRoute')->willReturn($hasSchedulerRoute);

        return new SchedulerProvider(
            new SchedulerProviderConfiguration(),
            new SchedulerTaskRepositoryStub(
                failedCount: 0,
                overdueCount: 0,
                failedSample: [],
                overdueSample: [],
                hasRunningTask: false,
            ),
            new SchedulerHeartbeatStub(self::NOW - 60),
            new MockClock((new \DateTimeImmutable())->setTimestamp(self::NOW)),
            $logger,
            $router,
            $uriBuilder,
            $this->createEnglishLanguageServiceFactory(),
        );
    }

    private function createLanguageServiceFactoryTaggingTheUser(): LanguageServiceFactory
    {
        $english = $this->createEnglishLanguageServiceFactory()->createFromUserPreferences(null);

        $userLanguage = self::createStub(LanguageService::class);
        $userLanguage->method('sL')->willReturnCallback(static fn(string $key): string => '[user] ' . $english->sL($key));

        $factory = self::createStub(LanguageServiceFactory::class);
        $factory->method('createFromUserPreferences')->willReturnCallback(
            static fn(?BackendUserAuthentication $user): LanguageService => $user === null ? $english : $userLanguage,
        );

        return $factory;
    }

    private function createUriBuilder(?string $baseUri): BackendUriBuilder
    {
        $uriBuilder = self::createStub(BackendUriBuilder::class);

        if ($baseUri === null) {
            $uriBuilder->method('buildUriFromRoute')->willThrowException(new RouteNotFoundException());
        } else {
            $uriBuilder->method('buildUriFromRoute')->willReturn(new Uri($baseUri));
        }

        return $uriBuilder;
    }
}
