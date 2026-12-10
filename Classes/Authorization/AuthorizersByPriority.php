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

namespace mteu\Monitoring\Authorization;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * AuthorizersByPriority.
 *
 * Orders the tagged authorizers when they are iterated, not when the container is compiled. Priorities come from
 * extension configuration, which may change without a container rebuild. Higher priorities come first; authorizers
 * with equal priority keep their registration order.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 *
 * @implements \IteratorAggregate<int, Authorizer>
 */
final readonly class AuthorizersByPriority implements \IteratorAggregate
{
    /**
     * @param iterable<Authorizer> $authorizers
     */
    public function __construct(
        #[AutowireIterator(tag: 'monitoring.authorizer')]
        private iterable $authorizers,
    ) {}

    /**
     * @return \ArrayIterator<int, Authorizer>
     */
    public function getIterator(): \ArrayIterator
    {
        $authorizers = iterator_to_array($this->authorizers, false);
        $priorities = array_map(
            static fn(Authorizer $authorizer): int => $authorizer::getPriority(),
            $authorizers,
        );

        // Sorting the keys keeps each priority lookup to one call and leaves ties in registration order.
        $order = array_keys($authorizers);
        usort($order, static fn(int $a, int $b): int => $priorities[$b] <=> $priorities[$a]);

        return new \ArrayIterator(array_map(
            static fn(int $index): Authorizer => $authorizers[$index],
            $order,
        ));
    }
}
