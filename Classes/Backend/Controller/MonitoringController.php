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

namespace mteu\Monitoring\Backend\Controller;

use mteu\Monitoring\Authorization\Authorizer;
use mteu\Monitoring\Handler\MonitoringExecutionHandler;
use mteu\Monitoring\Provider\MonitoringProvider;
use mteu\Monitoring\Reporter\Reporter;
use mteu\Monitoring\Result\Status;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Http\AllowedMethodsTrait;
use TYPO3\CMS\Core\Http\Error\MethodNotAllowedException;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * MonitoringController.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
#[AsController]
final readonly class MonitoringController extends AbstractSubModuleController
{
    use AllowedMethodsTrait;

    public function __construct(
        ModuleTemplateFactory $moduleTemplateFactory,
        LanguageServiceFactory $languageServiceFactory,
        ModuleProvider $moduleProvider,
        UriBuilder $uriBuilder,

        /** @var MonitoringProvider[] $monitoringProviders */
        #[AutowireIterator(tag: 'monitoring.provider')]
        private iterable $monitoringProviders,
        /** @var Authorizer[] $authorizers */
        #[AutowireIterator(tag: 'monitoring.authorizer')]
        private iterable $authorizers,
        /** @var Reporter[] $reporters */
        #[AutowireIterator(tag: 'monitoring.reporter')]
        private iterable $reporters,
        private MonitoringExecutionHandler $executionHandler,
    ) {
        parent::__construct($moduleTemplateFactory, $languageServiceFactory, $moduleProvider, $uriBuilder);
    }

    /**
     * @throws MethodNotAllowedException
     */
    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $this->assertAllowedHttpMethod($request, 'GET');

        $statuses = $this->collectStatusesOfActiveProviders();

        return $this->createModuleTemplate($request, 'monitoring')
            ->assignMultiple([
                'providerUnhealthyCount' => $this->countStatus($statuses, Status::Unhealthy),
                'providerDegradedCount' => $this->countStatus($statuses, Status::Degraded),
                'serviceCards' => $this->buildCardsTemplateVariables(count($statuses)),
            ])
            ->renderResponse('Backend/Monitoring');
    }

    /**
     * @return list<Status>
     */
    private function collectStatusesOfActiveProviders(): array
    {
        $statuses = [];

        foreach ($this->monitoringProviders as $monitoringProvider) {
            if ($monitoringProvider->isActive() && $monitoringProvider->isEnabled()) {
                $statuses[] = $this->executionHandler->executeProvider($monitoringProvider)->getStatus();
            }
        }

        return $statuses;
    }

    /**
     * @param list<Status> $statuses
     */
    private function countStatus(array $statuses, Status $status): int
    {
        return count(array_filter($statuses, static fn(Status $candidate): bool => $candidate === $status));
    }

    /**
     * @return array<string, array{
     *     iconIdentifier: string,
     *     title: string,
     *     body: string,
     *     url: string,
     *     linkTitle: string,
     *     linkIconIdentifier?: string,
     *     isExternalLink?: bool,
     * }>
     * @throws \TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException
     */
    private function buildCardsTemplateVariables(int $activeProviderCount): array
    {
        return [
            'providers' => [
                'count' => $activeProviderCount,
                'iconIdentifier' => 'actions-rocket',
                'title' => $this->getLanguageService()->sL(self::LOCALLANG_FILE . ':providers.title'),
                'body' => $this->getLanguageService()->sL(self::LOCALLANG_FILE . ':providers.card.body'),
                'url' => (string)$this->uriBuilder->buildUriFromRoute('monitoring_providers'),
                'linkTitle' => $this->buildCardLinkLabel('providers.card.linkLabel', iterator_count($this->monitoringProviders)),
            ],
            'authorizers' => [
                'iconIdentifier' => 'actions-key',
                'title' => $this->getLanguageService()->sL(self::LOCALLANG_FILE . ':authorizers.title'),
                'body' => $this->getLanguageService()->sL(self::LOCALLANG_FILE . ':authorizers.card.body'),
                'url' => (string)$this->uriBuilder->buildUriFromRoute('monitoring_authorizers'),
                'linkTitle' => $this->buildCardLinkLabel('authorizers.card.linkLabel', iterator_count($this->authorizers)),
            ],
            'reporters' => [
                'iconIdentifier' => 'actions-bullhorn',
                'title' => $this->getLanguageService()->sL(self::LOCALLANG_FILE . ':reporters.title'),
                'body' => $this->getLanguageService()->sL(self::LOCALLANG_FILE . ':reporters.card.body'),
                'url' => (string)$this->uriBuilder->buildUriFromRoute('monitoring_reporters'),
                'linkTitle' => $this->buildCardLinkLabel('reporters.card.linkLabel', iterator_count($this->reporters)),
            ],
            'documentation' => [
                'iconIdentifier' => 'actions-notebook-typoscript',
                'title' => $this->getLanguageService()->sL(self::LOCALLANG_FILE . ':documentation.title'),
                'body' => $this->getLanguageService()->sL(self::LOCALLANG_FILE . ':documentation.card.body'),
                'url' => 'https://github.com/mteu/typo3-monitoring/blob/main/Documentation/README.md',
                'isExternalLink' => true,
                'linkIconIdentifier' => 'actions-brand-github',
                'linkTitle' => $this->getLanguageService()->sL(self::LOCALLANG_FILE . ':documentation.card.linkLabel'),
            ],
        ];
    }

    private function buildCardLinkLabel(string $keyPrefix, int $count): string
    {
        $languageService = $this->getLanguageService();

        if ($count === 0) {
            return $languageService->sL(self::LOCALLANG_FILE . ':' . $keyPrefix . '.zero');
        }

        $key = $keyPrefix . ($count === 1 ? '.singular' : '.plural');

        return sprintf($languageService->sL(self::LOCALLANG_FILE . ':' . $key), $count);
    }
}
