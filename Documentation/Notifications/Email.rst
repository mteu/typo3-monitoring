..  _notifications-email:

===============
E-mail reporter
===============

The e-mail reporter sends notifications through TYPO3's own mailer.

..  _notifications-email-setup:

Setting it up
=============

#.  Make sure TYPO3 can send mail. Check it with
    :guilabel:`Admin Tools > Environment > Test Mail Setup`.

#.  Turn on :confval:`extconf-email-enabled` and enter at least one address
    in :confval:`extconf-email-recipients`:

    ..  code-block:: php
        :caption: config/system/additional.php

        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reporter']['mteu\Monitoring\Reporter\EmailReporter']['enabled'] = true;
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['reporter']['mteu\Monitoring\Reporter\EmailReporter']['recipients'] = 'ops@example.org, oncall@example.org';

#.  Schedule the notifications. See :ref:`notifications-trigger`.

#.  Check :guilabel:`System > Monitoring > Reporters`. The e-mail reporter
    should show as active.

The reporter is active only when it is enabled *and* has at least one
recipient.

..  _notifications-email-transport:

Transport and sender
====================

The mail goes through the transport in
:php:`$GLOBALS['TYPO3_CONF_VARS']['MAIL']`. The extension stores no SMTP
credentials of its own.

The sender is :confval:`extconf-email-sender-address`. When it is empty or
invalid, TYPO3's
:php:`$GLOBALS['TYPO3_CONF_VARS']['MAIL']['defaultMailFromAddress']` is used.
Invalid recipient addresses are skipped and logged. The other recipients
still get the mail.

When the transport fails, the error is logged and the delivery counts as
failed. See :ref:`notifications-rules` for what happens next.

..  _notifications-email-message:

The message
===========

The message is plain text in English. The subject starts with
:confval:`extconf-email-subject-prefix`:

..  list-table::
    :header-rows: 1

    *   -   Decision
        -   Subject
    *   -   Unhealthy
        -   `[Monitoring] Unhealthy: <failing checks>`
    *   -   Reminder
        -   `[Monitoring] Still unhealthy: <failing checks>`
    *   -   Recovered
        -   `[Monitoring] Monitored services recovered`

The body lists every check with its result and, if there is one, its reason:

..  code-block:: text

    The following services are reporting an unhealthy state:

    [FAILED] Scheduler — One or more scheduler health checks failed. See sub-results for details.
    [OK] Payment API

A check counts as `FAILED` when it is in the failure set, so with
:confval:`extconf-dispatcher-notify-from` set to `degraded`, `degraded`
checks show as `FAILED` too. The details behind a failure are in the backend
module. See :ref:`backend-module`.
