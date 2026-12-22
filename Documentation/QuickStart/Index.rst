..  _quick-start:

===========
Quick start
===========

These steps take a fresh installation to a monitoring system that polls the
endpoint with a token.

#.  Install the extension:

    ..  code-block:: bash

        composer require mteu/typo3-monitoring
        vendor/bin/typo3 extension:setup

#.  Create a long random secret, for example with
    :bash:`openssl rand -hex 32`.

#.  Enable the token authorizer and set the secret. Keep the secret out of
    version control and read it from the environment:

    ..  code-block:: php
        :caption: config/system/additional.php

        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['authorizer']['mteu\Monitoring\Authorization\TokenAuthorizer']['enabled'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['authorizer']['mteu\Monitoring\Authorization\TokenAuthorizer']['secret'] = (string)getenv('TYPO3_MONITORING_SECRET');

    You can set both values in
    :guilabel:`Admin Tools > Settings > Extension Configuration > monitoring`
    as well. See :ref:`configuration-where`.

#.  Open :guilabel:`System > Monitoring > Authorizers`. Use
    :guilabel:`Copy Auth Header` to copy the header with the ready-made
    token.

    The secret is not the token. The token is derived from the secret, the
    endpoint path and the TYPO3 encryption key. See
    :ref:`authorization-token-value`.

#.  Test the endpoint:

    ..  code-block:: bash

        curl -i -H 'X-TYPO3-MONITORING-AUTH: <token>' https://<your-site>/monitor/health

    A working setup answers `200` or `503` with a JSON body. `401` means
    the token or the header name is wrong.

#.  Point your monitoring system at the URL. Let it send the same header
    and alert when the status code is not `200`. See
    :ref:`endpoint-monitor-setup`.

#.  If the scheduler extension is installed, make sure cron runs
    :bash:`scheduler:run`. A scheduler that has never run makes the
    endpoint `unhealthy`. See :ref:`checks-scheduler`.

Want e-mail as well? See :ref:`notifications-email-setup`.
