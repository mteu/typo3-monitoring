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

namespace mteu\Monitoring\Tests\Unit\Fixtures\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\Response;

/**
 * PageRequestHandlerDouble.
 *
 * Stands in for the rest of the TYPO3 middleware stack. Its responses carry a marker header, so a test can tell a
 * request that passed through to page rendering from one the monitoring endpoint answered.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
final class PageRequestHandlerDouble implements RequestHandlerInterface
{
    public const string MARKER_HEADER = 'X-Handled-By';

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return (new Response())->withHeader(self::MARKER_HEADER, 'page');
    }

    public static function handledThePage(ResponseInterface $response): bool
    {
        return $response->getHeaderLine(self::MARKER_HEADER) === 'page';
    }
}
