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

namespace mteu\Monitoring\Reporter;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * ReportersByPriority.
 *
 * Orders the tagged reporters when they are iterated, not when the container is compiled. Priorities come from
 * extension configuration, which may change without a container rebuild. Higher priorities come first; reporters
 * with equal priority keep their registration order.
 *
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 *
 * @implements \IteratorAggregate<int, Reporter>
 */
final readonly class ReportersByPriority implements \IteratorAggregate
{
    /**
     * @param iterable<Reporter> $reporters
     */
    public function __construct(
        #[AutowireIterator(tag: 'monitoring.reporter')]
        private iterable $reporters,
    ) {}

    /**
     * @return \ArrayIterator<int, Reporter>
     */
    public function getIterator(): \ArrayIterator
    {
        $reporters = iterator_to_array($this->reporters, false);
        $priorities = array_map(
            static fn(Reporter $reporter): int => $reporter::getPriority(),
            $reporters,
        );

        // Sorting the keys keeps each priority lookup to one call and leaves ties in registration order.
        $order = array_keys($reporters);
        usort($order, static fn(int $a, int $b): int => $priorities[$b] <=> $priorities[$a]);

        return new \ArrayIterator(array_map(
            static fn(int $index): Reporter => $reporters[$index],
            $order,
        ));
    }
}
