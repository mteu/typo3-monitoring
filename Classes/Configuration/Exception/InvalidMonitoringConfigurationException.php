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

namespace mteu\Monitoring\Configuration\Exception;

use mteu\TypedExtConf\Exception\ConfigurationException;
use mteu\TypedExtConf\Exception\SchemaValidationException;

/**
 * @author Martin Adler <mteu@mailbox.org>
 * @license GPL-2.0-or-later
 */
final class InvalidMonitoringConfigurationException extends \Exception
{
    /**
     * @param list<string> $invalidPaths
     */
    public function __construct(
        string $message,
        public readonly array $invalidPaths = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 1795944796, $previous);
    }

    public static function fromSchemaValidation(SchemaValidationException $exception): self
    {
        return new self(
            'The extension configuration of "monitoring" does not match its schema.',
            $exception->invalidPaths,
            $exception,
        );
    }

    public static function fromConfigurationError(ConfigurationException $exception): self
    {
        return new self(
            'The extension configuration of "monitoring" cannot be loaded.',
            [],
            $exception,
        );
    }
}
