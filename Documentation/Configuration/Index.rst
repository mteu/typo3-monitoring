..  _configuration:

=============
Configuration
=============

All settings live in the extension configuration of `monitoring`. The
defaults keep the endpoint closed and send no e-mail.

..  _configuration-where:

Where to set the values
=======================

There are two places:

*   :guilabel:`Admin Tools > Settings > Extension Configuration > monitoring`.
    It writes to :file:`config/system/settings.php`.
*   :file:`config/system/additional.php`. Values set here override the
    stored ones on every request.

Use :file:`additional.php` for the token secret and for values that differ
per environment. Read them from environment variables, so they never land in
version control:

..  code-block:: php
    :caption: config/system/additional.php

    $monitoring = &$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring'];
    $monitoring['authorizer']['mteu\Monitoring\Authorization\TokenAuthorizer']['enabled'] = true;
    $monitoring['authorizer']['mteu\Monitoring\Authorization\TokenAuthorizer']['secret'] = (string)getenv('TYPO3_MONITORING_SECRET');
    $monitoring['reporter']['mteu\Monitoring\Reporter\EmailReporter']['recipients'] = (string)getenv('TYPO3_MONITORING_RECIPIENTS');
    unset($monitoring);

Some keys contain a PHP class name, such as
``mteu\Monitoring\Authorization\TokenAuthorizer``. That is only the name of the
setting. Write it exactly like this, with single backslashes inside single
quotes.

..  confval-menu::
    :name: extconf-overview
    :display: table
    :type:
    :default:

..  _configuration-endpoint:

Endpoint
========

..  confval:: api.endpoint
    :name: extconf-api-endpoint
    :type: string
    :default: /monitor/health
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['api']['endpoint']

    The URL path of the health endpoint. A missing leading slash is added and
    trailing slashes are removed, so `monitor/health/` becomes
    `/monitor/health`.

    An empty value turns the endpoint off. Requests to the old path then
    reach TYPO3 like any other page request.

    The token is derived from this path. Changing it invalidates the token,
    and your monitoring system needs the new one. See
    :ref:`authorization-token-value`.

..  confval:: api.enforceHttps
    :name: extconf-api-enforce-https
    :type: boolean
    :default: false
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['api']['enforceHttps']

    Rejects plain HTTP requests with `403` and the error
    `unsupported-protocol`.

    Prefer to enforce HTTPS in the web server or the load balancer. If TLS
    ends at a reverse proxy, configure
    :php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP']` and
    :php:`reverseProxySSL` first. Otherwise TYPO3 sees every request as HTTP
    and this setting rejects all of them.

..  confval:: api.includeServicesHealth
    :name: extconf-api-include-services-health
    :type: boolean
    :default: true
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['api']['includeServicesHealth']

    Lists the state of every check in the JSON response. When off, the
    response holds the overall state only. The HTTP status code is the same
    either way. See :ref:`endpoint-response`.

..  _configuration-cache:

Cache
=====

..  confval:: cache.defaultLifetime
    :name: extconf-cache-default-lifetime
    :type: integer
    :default: 900
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['cache']['defaultLifetime']

    How long, in seconds, the result of a cacheable check is reused. A
    provider can set its own lifetime, which then wins.

    Only providers that declare themselves cacheable are cached. The
    scheduler provider is not, so it runs on every request. See
    :ref:`caching`.

..  _configuration-token-authorizer:

Token authorizer
================

..  confval:: TokenAuthorizer.enabled
    :name: extconf-token-enabled
    :type: boolean
    :default: false
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['authorizer']['mteu\\Monitoring\\Authorization\\TokenAuthorizer']['enabled']

    Lets requests with a valid token in the HTTP header read the endpoint.
    The authorizer stays inactive while :confval:`extconf-token-secret` is
    empty. See :ref:`authorization-token`.

..  confval:: TokenAuthorizer.secret
    :name: extconf-token-secret
    :type: string
    :default: (empty)
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['authorizer']['mteu\\Monitoring\\Authorization\\TokenAuthorizer']['secret']

    The secret the token is derived from. Use a long random value, for
    example from :bash:`openssl rand -hex 32`. Treat it like a password.

    Changing it invalidates the token at once. That is how you revoke access.

..  confval:: TokenAuthorizer.authHeaderName
    :name: extconf-token-auth-header-name
    :type: string
    :default: X-TYPO3-MONITORING-AUTH
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['authorizer']['mteu\\Monitoring\\Authorization\\TokenAuthorizer']['authHeaderName']

    The HTTP header that carries the token. Header names are not case
    sensitive.

..  confval:: TokenAuthorizer.priority
    :name: extconf-token-priority
    :type: integer
    :default: 10
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['authorizer']['mteu\\Monitoring\\Authorization\\TokenAuthorizer']['priority']

    The order in which authorizers are asked. Higher values go first. See
    :ref:`authorization-priority`.

..  _configuration-admin-authorizer:

Admin user authorizer
=====================

..  confval:: AdminUserAuthorizer.enabled
    :name: extconf-admin-enabled
    :type: boolean
    :default: false
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['authorizer']['mteu\\Monitoring\\Authorization\\AdminUserAuthorizer']['enabled']

    Lets a logged-in backend administrator open the endpoint in the browser.
    See :ref:`authorization-admin`.

..  confval:: AdminUserAuthorizer.priority
    :name: extconf-admin-priority
    :type: integer
    :default: -10
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['authorizer']['mteu\\Monitoring\\Authorization\\AdminUserAuthorizer']['priority']

    The order in which authorizers are asked. Higher values go first. See
    :ref:`authorization-priority`.

..  _configuration-scheduler-provider:

Scheduler provider
==================

The key path ends in ``Provider\SchedulerProvider``. It is the name of the
setting, not the class name, so write it as shown.

..  confval:: SchedulerProvider.enabled
    :name: extconf-scheduler-enabled
    :type: boolean
    :default: true
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['provider']['mteu\\Monitoring\\Provider\\SchedulerProvider']['enabled']

    Runs the scheduler checks. The provider is inactive anyway while the
    scheduler extension is not installed. See :ref:`checks-scheduler`.

..  confval:: SchedulerProvider.heartbeatThreshold
    :name: extconf-scheduler-heartbeat-threshold
    :type: integer
    :default: 900
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['provider']['mteu\\Monitoring\\Provider\\SchedulerProvider']['heartbeatThreshold']

    The maximum age of the last scheduler run, in seconds. An older run means
    cron no longer calls the scheduler. Set it well above your cron
    interval. `0` turns the check off.

..  confval:: SchedulerProvider.overdueThreshold
    :name: extconf-scheduler-overdue-threshold
    :type: integer
    :default: 300
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['provider']['mteu\\Monitoring\\Provider\\SchedulerProvider']['overdueThreshold']

    The grace period, in seconds, after a task's next execution time. A task
    still waiting after it counts as overdue. `0` turns the check off.

..  confval:: SchedulerProvider.overdueSeverity
    :name: extconf-scheduler-overdue-severity
    :type: string
    :default: unhealthy
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['provider']['mteu\\Monitoring\\Provider\\SchedulerProvider']['overdueSeverity']

    The state an overdue task causes: `unhealthy` or `degraded`. See
    :ref:`checks-scheduler-severity`.

..  confval:: SchedulerProvider.heartbeatStaleSeverity
    :name: extconf-scheduler-heartbeat-stale-severity
    :type: string
    :default: unhealthy
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['provider']['mteu\\Monitoring\\Provider\\SchedulerProvider']['heartbeatStaleSeverity']

    The state a too-old scheduler run causes: `unhealthy` or `degraded`. A
    scheduler that has never run is always `unhealthy`.

..  _configuration-dispatcher:

Notification rules
==================

These settings apply to all reporters. See :ref:`notifications-rules`.

..  confval:: reportDispatcher.reminderInterval
    :name: extconf-dispatcher-reminder-interval
    :type: integer
    :default: 86400
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reportDispatcher']['reminderInterval']

    The minimum time, in seconds, between two notifications about the same
    failure. The default sends one reminder a day. A new or changed failure
    always notifies at once.

..  confval:: reportDispatcher.notifyOnRecovery
    :name: extconf-dispatcher-notify-on-recovery
    :type: boolean
    :default: true
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reportDispatcher']['notifyOnRecovery']

    Sends one notice when all checks are back below
    :confval:`extconf-dispatcher-notify-from` after a failure.

..  confval:: reportDispatcher.failOpenOnMissingState
    :name: extconf-dispatcher-fail-open-on-missing-state
    :type: boolean
    :default: true
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reportDispatcher']['failOpenOnMissingState']

    Decides what happens when a check fails and no notification state is
    stored, for example on the first run or after all caches were flushed.
    `true` sends a notification. `false` stays silent on that run. See
    :ref:`notifications-state`.

..  confval:: reportDispatcher.notifyFrom
    :name: extconf-dispatcher-notify-from
    :type: string
    :default: unhealthy
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reportDispatcher']['notifyFrom']

    The lowest state that counts as a failure: `unhealthy` or `degraded`.
    With `unhealthy`, `degraded` checks never notify. With `degraded`, they
    notify like an outage. See :ref:`notifications-notify-from`.

..  _configuration-email-reporter:

E-mail reporter
===============

..  confval:: EmailReporter.enabled
    :name: extconf-email-enabled
    :type: boolean
    :default: false
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reporter']['mteu\\Monitoring\\Reporter\\EmailReporter']['enabled']

    Sends notifications by e-mail. The reporter stays inactive while
    :confval:`extconf-email-recipients` is empty. See
    :ref:`notifications-email`.

..  confval:: EmailReporter.priority
    :name: extconf-email-priority
    :type: integer
    :default: 10
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reporter']['mteu\\Monitoring\\Reporter\\EmailReporter']['priority']

    The order in which reporters send. Higher values go first. This only
    matters when other extensions add reporters.

..  confval:: EmailReporter.threshold
    :name: extconf-email-threshold
    :type: string
    :default: state-change
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reporter']['mteu\\Monitoring\\Reporter\\EmailReporter']['threshold']

    Which notifications this reporter sends: `always`, `unhealthy` or
    `state-change`. An unknown value counts as `unhealthy`. See
    :ref:`notifications-threshold`.

..  confval:: EmailReporter.recipients
    :name: extconf-email-recipients
    :type: string
    :default: (empty)
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reporter']['mteu\\Monitoring\\Reporter\\EmailReporter']['recipients']

    Comma-separated recipients, for example
    `ops@example.org, oncall@example.org`. Invalid addresses are skipped
    and logged.

..  confval:: EmailReporter.senderAddress
    :name: extconf-email-sender-address
    :type: string
    :default: (empty)
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reporter']['mteu\\Monitoring\\Reporter\\EmailReporter']['senderAddress']

    The sender address. Empty, or an invalid address, means
    :php:`$GLOBALS['TYPO3_CONF_VARS']['MAIL']['defaultMailFromAddress']`.

..  confval:: EmailReporter.subjectPrefix
    :name: extconf-email-subject-prefix
    :type: string
    :default: [Monitoring]
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reporter']['mteu\\Monitoring\\Reporter\\EmailReporter']['subjectPrefix']

    Text put in front of every subject, so mail filters can sort the alerts.
    Include the instance name when several sites report to one inbox, for
    example `[Monitoring www.example.org]`. Empty means no prefix.

..  _configuration-environments:

Recommended configurations
==========================

Production
----------

Token access, e-mail on every change and a daily reminder:

..  code-block:: php
    :caption: config/system/settings.php (excerpt)

    'EXTENSIONS' => [
        'monitoring' => [
            'api' => [
                'endpoint' => '/monitor/health',
            ],
            'authorizer' => [
                'mteu\Monitoring\Authorization\TokenAuthorizer' => [
                    'enabled' => true,
                ],
            ],
            'reporter' => [
                'mteu\Monitoring\Reporter\EmailReporter' => [
                    'enabled' => true,
                    'threshold' => 'state-change',
                    'subjectPrefix' => '[Monitoring www.example.org]',
                ],
            ],
        ],
    ],

Set the secret and the recipients in :file:`additional.php` from the
environment, as shown in :ref:`configuration-where`. Then schedule
:bash:`monitoring:report`. See :ref:`notifications-trigger`.

Development
-----------

Open the endpoint for administrators in the browser and keep the token off:

..  code-block:: php
    :caption: config/system/additional.php

    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['authorizer']['mteu\Monitoring\Authorization\AdminUserAuthorizer']['enabled'] = true;
    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['provider']['mteu\Monitoring\Provider\SchedulerProvider']['heartbeatThreshold'] = 0;

The second line turns off the heartbeat check, because a local instance
rarely has cron.
