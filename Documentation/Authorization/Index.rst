..  _authorization:

=============
Authorization
=============

The endpoint is closed by default. Authorizers open it. The extension ships
two:

..  list-table::
    :header-rows: 1

    *   -   Authorizer
        -   For
        -   Default
    *   -   Token authorizer
        -   Monitoring systems and scripts
        -   Off
    *   -   Admin user authorizer
        -   Administrators who look at the endpoint in the browser
        -   Off

A request is allowed as soon as one active authorizer grants access. If
none does, the endpoint answers `401`. With both authorizers off, nobody can
read the endpoint.

The command line and the backend module need no authorizer. The command line
has shell access, and the module is limited to system maintainers.

..  _authorization-token:

Token authorizer
================

The monitoring system sends a token in an HTTP header:

..  code-block:: bash

    curl -H 'X-TYPO3-MONITORING-AUTH: <token>' https://www.example.org/monitor/health

To turn it on, set :confval:`extconf-token-enabled` and
:confval:`extconf-token-secret`. The authorizer stays inactive while the
secret is empty, even when enabled. The backend module warns about that.

..  _authorization-token-value:

The secret is not the token
---------------------------

You configure a secret. The monitoring system sends a token. TYPO3 derives
the token as an HMAC-SHA1 of the endpoint path. Its key is the TYPO3
encryption key followed by the secret.

This has consequences:

*   The token changes when the secret, the endpoint path or the encryption
    key changes. Your monitoring system then gets `401` until it has the new
    token.
*   Two instances with the same secret still have different tokens, because
    their encryption keys differ. Staging and production each need their own
    token.
*   You cannot compute the token without the encryption key.

..  _authorization-token-get:

Getting the token
-----------------

The simplest way is the backend module. Open
:guilabel:`System > Monitoring > Authorizers`. With the token authorizer
active, :guilabel:`Copy Auth Header` copies the header name and the token.
The example link next to it shows a ready-made :bash:`curl` command.

To compute it in a deployment script, use the encryption key from
:php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey']`:

..  code-block:: bash

    ENDPOINT='/monitor/health'
    printf '%s' "$ENDPOINT" \
        | openssl dgst -sha1 -hmac "${TYPO3_ENCRYPTION_KEY}${TYPO3_MONITORING_SECRET}" \
        | awk '{print $NF}'

Use the endpoint path exactly as the extension normalizes it: one leading
slash and no trailing slash.

..  _authorization-token-security:

Security properties
-------------------

..  warning::

    The token never expires. It holds no timestamp and no nonce, so anyone
    who sees it can use it again, forever. Treat it like a password.

*   Send it over HTTPS only. Over plain HTTP, anyone on the network path can
    read it.
*   Store it in the secret store of your monitoring system, not in shared
    dashboards or tickets.
*   The token only opens the health report. It grants no backend access and
    no write access.
*   To revoke it, change :confval:`extconf-token-secret`. That invalidates
    the old token at once. Rotating the encryption key works too, but it
    affects much more than this extension.

You may rename the header with :confval:`extconf-token-auth-header-name`.
That does not make the token any safer.

..  _authorization-admin:

Admin user authorizer
=====================

With :confval:`extconf-admin-enabled` on, a logged-in backend administrator
can open the endpoint in the browser. Any administrator qualifies, not only
system maintainers.

The browser has to send the backend login cookie. This works when the
backend and the endpoint run on the same domain. On a different domain, log
in to the backend there first, or use the token.

In :guilabel:`System > Monitoring > Authorizers`, the preview link opens the
response in a modal.

This authorizer is meant for people, not for monitoring systems. Keep it off
in production if you do not need it.

..  _authorization-priority:

Priority
========

Authorizers are asked in the order of their priority, highest first. The
token authorizer has `10`, the admin user authorizer `-10`. Since any
authorizer that grants access wins, the order hardly matters for these two.
It matters when other extensions add authorizers that are slow, for example
because they call an external service.

TYPO3 fixes the order when it builds its service container. After you change
a priority, flush all caches, for example with
:bash:`vendor/bin/typo3 cache:flush`.
