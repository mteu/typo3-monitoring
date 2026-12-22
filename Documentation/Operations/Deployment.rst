..  _deployment:

====================
Deployment checklist
====================

Check these points before you rely on the extension in production.

..  rst-class:: bignums

#.  The endpoint is reachable over HTTPS only.
#.  The token secret comes from the environment, not from version control.
#.  Caching proxies and CDNs do not cache the endpoint.
#.  :php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['systemMaintainers']` is set.
#.  Cron runs the scheduler, and the notifications are scheduled.
#.  Your monitoring system has the token of *this* instance.

..  _deployment-https:

Serve the endpoint over HTTPS only
==================================

The token travels in a request header and never expires. Over plain HTTP,
anyone on the network path can read and reuse it. Redirect HTTP to HTTPS in
the web server or the load balancer.

:confval:`extconf-api-enforce-https` adds a second line of defense inside
TYPO3. Turn it on only when TYPO3 knows the real protocol. Behind a reverse
proxy that ends TLS, configure
:php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP']` and
:php:`reverseProxySSL` first. Otherwise every request is rejected with
`403`.

..  _deployment-secret:

Keep the secret out of version control
======================================

:file:`config/system/settings.php` is often committed. Set
:confval:`extconf-token-secret` in :file:`config/system/additional.php` from
an environment variable instead. See :ref:`configuration-where`.

..  _deployment-proxy:

Do not cache the endpoint
=========================

The endpoint sends no caching headers. A caching proxy or CDN might store
the response. It would then report an old state, and might hand the report to
clients without a token. Add the endpoint path to the bypass list of every
cache in front of TYPO3.

Restricting the endpoint to the IP addresses of your monitoring system in the
web server is a good extra layer, too.

..  _deployment-system-maintainers:

Name the system maintainers
===========================

The backend module shows the token. It is open to system maintainers only,
but without the list in
:php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['systemMaintainers']` every
administrator counts as one. Run production in the Production context, too:
in Development, every administrator is a system maintainer whatever the list
says. See :ref:`installation-access`.

..  _deployment-scheduler:

Schedule what needs scheduling
==============================

*   If the scheduler extension is installed, cron must run
    :bash:`scheduler:run`. Otherwise the scheduler provider reports
    `unhealthy`.
*   E-mail needs a scheduled :bash:`monitoring:report` or the
    :guilabel:`Monitoring: Dispatch Reporters` task. See
    :ref:`notifications-trigger`.

..  _deployment-token:

Hand each instance its own token
================================

The token depends on the encryption key, so staging and production have
different tokens even with the same secret. After a new encryption key, a
new secret or a changed endpoint path, update the token in your monitoring
system. See :ref:`authorization-token-value`.
