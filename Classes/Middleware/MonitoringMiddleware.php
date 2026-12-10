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

namespace mteu\Monitoring\Middleware;

use mteu\Monitoring\Authorization\Authorizer;
use mteu\Monitoring\Authorization\AuthorizersByPriority;
use mteu\Monitoring\Configuration\Exception\InvalidMonitoringConfigurationException;
use mteu\Monitoring\Configuration\MonitoringConfiguration;
use mteu\Monitoring\Configuration\MonitoringConfigurationLoader;
use mteu\Monitoring\Handler\MonitoringExecutionHandler;
use mteu\Monitoring\Provider\MonitoringProvider;
use mteu\Monitoring\Result\Result;
use mteu\Monitoring\Result\Status;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\Response;
use TYPO3\CMS\Core\Http\NormalizedParams;

/**
 * MonitoringMiddleware.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
final readonly class MonitoringMiddleware implements MiddlewareInterface
{
    /**
     * @var list<non-empty-string>
     */
    private const array ALLOWED_METHODS = ['GET', 'HEAD'];

    public function __construct(
        /** @var iterable<MonitoringProvider> $monitoringProviders */
        #[AutowireIterator(tag: 'monitoring.provider')]
        private iterable $monitoringProviders,

        /** @var iterable<Authorizer> $authorizers */
        #[Autowire(service: AuthorizersByPriority::class)]
        private iterable $authorizers,
        private MonitoringConfigurationLoader $configurationLoader,
        private ResponseFactoryInterface $responseFactory,
        private LoggerInterface $logger,
        private MonitoringExecutionHandler $executionHandler,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // The endpoint path is part of the configuration, so a broken configuration cannot be scoped to the
        // endpoint. Pages keep working and the endpoint stays unreachable, which fails closed.
        try {
            $configuration = $this->configurationLoader->load();
        } catch (InvalidMonitoringConfigurationException $exception) {
            $this->logInvalidConfiguration($exception);
            return $handler->handle($request);
        }

        if ($configuration->endpoint === '') {
            return $handler->handle($request);
        }

        if (!$this->isValid($request, $configuration)) {
            return $handler->handle($request);
        }

        $writeBody = $request->getMethod() !== 'HEAD';

        if (!in_array($request->getMethod(), self::ALLOWED_METHODS, true)) {
            try {
                return $this->jsonResponse(
                    [
                        'code' => Response::HTTP_METHOD_NOT_ALLOWED,
                        'error' => 'method-not-allowed',
                    ],
                    Response::HTTP_METHOD_NOT_ALLOWED,
                    $writeBody,
                )->withHeader('Allow', implode(', ', self::ALLOWED_METHODS));
            } catch (\JsonException $e) {
                $this->logger->error($e->getMessage());
                return $handler->handle($request);
            }
        }

        if ($configuration->enforceHttps && !$this->isHttps($request)) {
            $this->logRejectedRequest($request, 'unsupported-protocol');

            try {
                return $this->jsonResponse(
                    [
                        'code' => Response::HTTP_FORBIDDEN,
                        'error' => 'unsupported-protocol',
                    ],
                    Response::HTTP_FORBIDDEN,
                    $writeBody,
                );
            } catch (\JsonException $e) {
                $this->logger->error($e->getMessage());
                return $handler->handle($request);
            }
        }

        if (!$this->isAuthorized($request)) {
            $this->logRejectedRequest($request, 'unauthorized');

            try {
                return $this->jsonResponse(
                    [
                        'code' => Response::HTTP_UNAUTHORIZED,
                        'error' => 'unauthorized',
                    ],
                    Response::HTTP_UNAUTHORIZED,
                    $writeBody,
                );
            } catch (\JsonException $e) {
                $this->logger->error($e->getMessage());
                return $handler->handle($request);
            }
        }

        try {
            $results = $this->executionHandler->collectResults($this->monitoringProviders);
            $overallStatus = $this->overallStatus($results);

            $responseArray = [
                'status' => $overallStatus->value,
            ];

            if ($configuration->includeServicesHealth) {
                $responseArray['services'] = $this->summarizeResults($results);
            }

            return $this->jsonResponse(
                $responseArray,
                $overallStatus === Status::Unhealthy ? Response::HTTP_SERVICE_UNAVAILABLE : Response::HTTP_OK,
                $writeBody,
            );
        } catch (\JsonException $e) {
            $this->logger->error($e->getMessage());
            return $handler->handle($request);
        }
    }

    private function isValid(ServerRequestInterface $request, MonitoringConfiguration $configuration): bool
    {
        return rtrim($request->getUri()->getPath(), '/') === $configuration->endpoint;
    }

    private function logInvalidConfiguration(InvalidMonitoringConfigurationException $exception): void
    {
        $this->logger->error('Monitoring endpoint is disabled because its extension configuration is invalid', [
            'invalidPaths' => $exception->invalidPaths,
            'exception' => $exception,
        ]);
    }

    private function isHttps(ServerRequestInterface $request): bool
    {
        $normalizedParams = $request->getAttribute('normalizedParams');

        if ($normalizedParams instanceof NormalizedParams) {
            return $normalizedParams->isHttps();
        }

        return $request->getUri()->getScheme() === 'https';
    }

    /**
     * Never log the presented credentials. The remote address helps to tell a misconfigured monitoring client from
     * a scan.
     */
    private function logRejectedRequest(ServerRequestInterface $request, string $reason): void
    {
        $this->logger->warning('Monitoring endpoint rejected a request', [
            'reason' => $reason,
            'method' => $request->getMethod(),
            'remoteAddress' => $this->resolveRemoteAddress($request),
        ]);
    }

    private function resolveRemoteAddress(ServerRequestInterface $request): string
    {
        $normalizedParams = $request->getAttribute('normalizedParams');

        if ($normalizedParams instanceof NormalizedParams) {
            return $normalizedParams->getRemoteAddress();
        }

        $remoteAddress = $request->getServerParams()['REMOTE_ADDR'] ?? '';

        return is_string($remoteAddress) ? $remoteAddress : '';
    }

    /**
     * Checks if the request is authorized by any of the registered authorizers. The first one takes the win!
     */
    private function isAuthorized(ServerRequestInterface $request): bool
    {
        foreach ($this->authorizers as $authorizer) {
            if ($this->grantsAccess($authorizer, $request)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Authorizers are an extension point. A throwing third-party authorizer counts as a denial, so it can neither
     * grant access nor take the endpoint down for clients that a later authorizer would admit.
     */
    private function grantsAccess(Authorizer $authorizer, ServerRequestInterface $request): bool
    {
        try {
            return $authorizer->isActive() && $authorizer->isAuthorized($request);
        } catch (\Throwable $exception) {
            // The message is left out on purpose: it may echo request data such as the presented token.
            $this->logger->error('Monitoring authorizer threw, treating it as not authorized', [
                'authorizer' => $authorizer::class,
                'exception' => $exception::class,
                'code' => $exception->getCode(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return false;
        }
    }

    /**
     * @param array<non-empty-string, Result> $results
     */
    private function overallStatus(array $results): Status
    {
        return Status::worst(
            ...array_map(static fn(Result $result): Status => $result->getStatus(), array_values($results)),
        );
    }

    /**
     * Reduces each provider result to its status, recursively listing the status of every sub-result. Reasons and
     * deeper detail stay in the backend module.
     *
     * @param array<non-empty-string, Result> $results
     * @return array<non-empty-string, array{status: string, subResults?: array<string, mixed>}>
     */
    private function summarizeResults(array $results): array
    {
        $summary = [];

        foreach ($results as $name => $result) {
            $summary[$name] = $this->summarizeResult($result);
        }

        return $summary;
    }

    /**
     * @return array{status: string, subResults?: array<string, mixed>}
     */
    private function summarizeResult(Result $result): array
    {
        $entry = ['status' => $result->getStatus()->value];

        $subResults = $result->getSubResults();
        if ($subResults !== []) {
            $subStatus = [];
            foreach ($subResults as $subResult) {
                $subStatus[$subResult->getName()] = $this->summarizeResult($subResult);
            }
            $entry['subResults'] = $subStatus;
        }

        return $entry;
    }

    /**
     * @param array{code: int, error: string}|array{
     *     status: string,
     *     services?: array<non-empty-string, array{status: string, subResults?: array<string, mixed>}>
     * } $data
     * @throws \JsonException
     */
    private function jsonResponse(array $data, int $statusCode = Response::HTTP_OK, bool $writeBody = true): ResponseInterface
    {
        $response = $this->responseFactory
            ->createResponse()
            ->withStatus($statusCode)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');

        if ($writeBody) {
            $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR));
        }

        return $response;
    }
}
