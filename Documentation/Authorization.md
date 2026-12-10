# Authorization Guide

Authorizers are evaluated in priority order. The first one that grants access allows the request.

If an authorizer throws from `isActive()` or `isAuthorized()`, the middleware treats it as a denial, logs an error
with the authorizer and exception class, and asks the next authorizer. A faulty authorizer can therefore never grant
access, and it cannot lock out clients that a later authorizer would admit. The exception message is not logged,
because it may contain request data. Debug your authorizer from the file and line in the log entry.

Authorizers are auto-discovered via `#[AutoconfigureTag('monitoring.authorizer')]` on the `Authorizer`
interface. Implementations just need to implement the interface.

## Built-in Authorizers

### Token Authorization
HMAC-based authentication using TYPO3's HashService.

> [!WARNING]
> The generated token is a long-lived shared secret. It contains no nonce, timestamp, or expiry, so it is valid
> indefinitely and can be replayed by anyone who observes it. Rotating the `secret` value is the only way to revoke
> access if you don't want to rotate the TYPO3 encryption key. Treat the token with the same care as a password.

**Configuration:**
```php
'EXTENSIONS' => [
    'monitoring' => [
        'authorizer' => [
            'mteu\Monitoring\Authorization\TokenAuthorizer' => [
                'enabled' => true,
                'secret' => 'your-secure-secret',
                'authHeaderName' => 'X-TYPO3-MONITORING-AUTH',
                'priority' => 10,
            ],
        ],
    ],
];
```

**Token Generation:**
```php
use TYPO3\CMS\Core\Crypto\HashService;

$token = (new HashService())->hmac('/monitor/health', 'your-secure-secret');
```

**Usage:**
```bash
curl -H "X-TYPO3-MONITORING-AUTH: your-token" https://site.com/monitor/health
```

### Admin User Authorization
Allows access for logged-in TYPO3 backend administrators.

**Configuration:**
```php
'mteu\Monitoring\Authorization\AdminUserAuthorizer' => [
    'enabled' => true,
    'priority' => -10, // Lower priority, fallback
],
```

## Custom Authorizers

```php
<?php
declare(strict_types=1);

namespace My\Extension\Authorization;

use mteu\Monitoring\Authorization\Authorizer;
use Psr\Http\Message\ServerRequestInterface;

final class CustomAuthorizer implements Authorizer
{
    public function isActive(): bool
    {
        // Whether this authorizer participates in the chain at all.
        return true;
    }

    public function isAuthorized(ServerRequestInterface $request): bool
    {
        // Your authorization logic
        return $request->getHeaderLine('X-Custom-Auth') === 'valid-token';
    }

    public function getDescription(): string
    {
        // Shown in the backend module.
        return 'Custom header authorizer';
    }

    public static function getPriority(): int
    {
        return 100; // Higher = checked first
    }
}
```

## Priority System

**Default Priorities:**
- `TokenAuthorizer`: 10
- `AdminUserAuthorizer`: -10

Higher values are asked first. Authorizers with equal priority keep their
registration order. The priority is read on every request, so a changed value
in the extension configuration takes effect without rebuilding the DI container.

## Deprecations

`Authorizer::getPriority()` is deprecated as a static method since 1.1.0. In
2.0 it becomes an instance method, so an authorizer can read its priority from
injected configuration instead of calling `GeneralUtility::makeInstance()`.

In 1.x, keep the static method. PHP does not allow a static method to
implement a non-static interface method, so removing `static` early breaks
your authorizer. When you upgrade to 2.0, remove the `static` keyword:

```php
// 1.x
public static function getPriority(): int

// 2.0
public function getPriority(): int
```
