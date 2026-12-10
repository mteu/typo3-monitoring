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

namespace mteu\Monitoring\Tests\Unit\Fixtures\Authorization;

use mteu\Monitoring\Authorization\Authorizer;
use Psr\Http\Message\ServerRequestInterface;

/**
 * AuthorizerStub.
 *
 * Abstract because getPriority() is static: each priority needs its own (anonymous) subclass.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
abstract class AuthorizerStub implements Authorizer
{
    final public function isActive(): bool
    {
        return true;
    }

    final public function isAuthorized(ServerRequestInterface $request): bool
    {
        return false;
    }

    final public function getDescription(): string
    {
        return static::class;
    }
}
