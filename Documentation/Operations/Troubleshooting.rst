..  _troubleshooting:

===============
Troubleshooting
===============

Start with :guilabel:`System > Monitoring`. It shows every check with its
reason, every authorizer and every reporter, with their states.

..  _troubleshooting-401:

The endpoint answers 401
========================

*   No authorizer is active. Enable the token authorizer and set a secret.
    The :guilabel:`Authorizers` view shows which authorizers are active.
*   You send the secret instead of the token. Copy the token from the
    :guilabel:`Authorizers` view. See :ref:`authorization-token-value`.
*   The token belongs to another instance, another endpoint path or an old
    secret. Copy it again from this instance.
*   The header name does not match :confval:`extconf-token-auth-header-name`.
*   A proxy in front of TYPO3 drops custom headers. Check that the header
    arrives.

..  _troubleshooting-404:

The endpoint answers 404 or shows a page
========================================

The request never reached the endpoint.

*   The path does not match :confval:`extconf-api-endpoint`.
*   :confval:`extconf-api-endpoint` is empty, which turns the endpoint off.
*   The web server does not pass the request to TYPO3.

..  _troubleshooting-403:

The endpoint answers 403
========================

:confval:`extconf-api-enforce-https` is on, and TYPO3 sees the request as
plain HTTP. Behind a reverse proxy that ends TLS, configure
:php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP']` and
:php:`reverseProxySSL`, or turn the setting off and enforce HTTPS in the web
server.

..  _troubleshooting-scheduler-never-ran:

The scheduler is unhealthy on a new instance
============================================

The heartbeat reports `unhealthy` while no scheduler run has ever been
recorded. Set up the cron job for :bash:`scheduler:run`. To check it right
away, run it once:

..  code-block:: bash

    vendor/bin/typo3 scheduler:run

On an instance without cron, such as a local setup, set
:confval:`extconf-scheduler-heartbeat-threshold` to `0` or turn off
:confval:`extconf-scheduler-enabled`.

..  _troubleshooting-failed-task:

A fixed task still shows as failed
==================================

TYPO3 keeps the failure of a task's last run until the task runs
successfully again. Run it once in the scheduler module, or wait for its
next run.

..  _troubleshooting-no-scheduler-check:

The endpoint shows no scheduler check
=====================================

*   The scheduler extension is not installed. The provider is then inactive.
*   :confval:`extconf-scheduler-enabled` is off.
*   :confval:`extconf-api-include-services-health` is off, so the response
    lists no checks at all.

..  _troubleshooting-no-mail:

No e-mail arrives
=================

*   Nothing schedules :bash:`monitoring:report` or the
    :guilabel:`Monitoring: Dispatch Reporters` task. Requests to the
    endpoint send no mail.
*   The e-mail reporter is inactive. It needs
    :confval:`extconf-email-enabled` *and* a recipient.
*   The failure is `degraded`. It only notifies with
    :confval:`extconf-dispatcher-notify-from` set to `degraded`.
*   The failure was already reported. Unchanged failures are only repeated
    after :confval:`extconf-dispatcher-reminder-interval`, and only to
    reporters with the threshold `always` or `unhealthy`.
*   TYPO3's mail setup does not work. Test it in
    :guilabel:`Admin Tools > Environment > Test Mail Setup`, and look for
    errors from the e-mail reporter in the TYPO3 log.

Run :bash:`vendor/bin/typo3 monitoring:report` by hand. Its output says what
it decided. See :ref:`commands-report`.

..  _troubleshooting-repeated-mail:

The same failure is mailed again after a deployment
===================================================

The deployment flushed all caches, and with them the notification state.
With :confval:`extconf-dispatcher-fail-open-on-missing-state` on, an ongoing
failure is then reported again. This is by design: without a state, the
extension cannot tell whether anybody has heard about the failure yet. See
:ref:`notifications-state`.

..  _troubleshooting-stale:

A fixed problem still shows
===========================

The result of a cacheable check is reused until it expires. Run
:bash:`vendor/bin/typo3 monitoring:run --no-cache`, or flush the check in
:guilabel:`System > Monitoring > Providers`. See :ref:`caching`.

..  _troubleshooting-no-module:

The module is missing
=====================

The module is open to system maintainers only, not to every administrator.
See :ref:`installation-access`.
