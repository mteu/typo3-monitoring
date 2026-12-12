..  _backend-module:

==============
Backend module
==============

The module :guilabel:`System > Monitoring` shows what the endpoint hides:
the reason behind every result. Only system maintainers can open it. See
:ref:`installation-access`.

The module has four views. In TYPO3 14 they are listed in the module menu.
In TYPO3 13 you switch between them with the drop-down in the doc header.

Opening the module runs the checks, just like a request to the endpoint.
Cached results are reused.

..  _backend-module-overview:

Overview
========

*   The URL of the endpoint on the current domain.
*   The overall state, with the number of `unhealthy` and `degraded`
    checks.
*   Links to the other three views.

..  _backend-module-providers:

Providers
=========

Every registered check, with:

*   Whether it is enabled and active. A check that is enabled but not
    active did not run. See :ref:`checks`.
*   Its state, and the state and reason of every sub-check. For
    the scheduler provider, this names the affected tasks and links to
    them.
*   For a cacheable check: whether the result came from the cache, its
    lifetime and when it expires. A button flushes the cached result of this
    one check, so the next request runs it again.

..  _backend-module-authorizers:

Authorizers
===========

Every registered authorizer, with its state and priority.

*   Token authorizer: :guilabel:`Copy Auth Header` copies the header with
    the current token. The example link shows a ready-made :bash:`curl`
    command. A warning appears when the authorizer is enabled but has no
    secret.
*   Admin user authorizer: the preview link opens the endpoint response in a
    modal.

The token shown is computed for the endpoint path and the encryption key of
this instance. See :ref:`authorization-token-value`.

..  _backend-module-reporters:

Reporters
=========

Every registered reporter, with its state, its priority and its threshold. A
reporter that is enabled but inactive is usually missing a setting, such as
the recipients of the e-mail reporter.
