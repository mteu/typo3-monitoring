..  _introduction:

============
Introduction
============

Uptime checks tell you whether a site answers. They do not tell you whether
the parts behind it still work. A cron job can stop, a scheduler task can
fail every night, and the home page still loads.

The Monitoring extension closes that gap. It runs a set of health checks
inside TYPO3 and reports the result in a form an external monitoring system
understands.

..  _introduction-what-is-checked:

What is checked
===============

Each check is called a *provider*. The extension ships one:

*   The scheduler provider. It checks that cron still runs the TYPO3
    scheduler, that no task failed and that no task is overdue. See
    :ref:`checks-scheduler`.

Other extensions can register more providers. They show up in the same
report without any extra configuration here.

..  _introduction-where-results-show:

Where the results show
======================

*   The health endpoint, by default :samp:`https://<your-site>/monitor/health`.
    It answers with a JSON report and an HTTP status code. See
    :ref:`endpoint`.
*   The command :bash:`monitoring:run`, for scripts and cron. See
    :ref:`commands-run`.
*   The backend module :guilabel:`System > Monitoring`. See
    :ref:`backend-module`.
*   E-mail, sent by :bash:`monitoring:report` or a scheduler task. See
    :ref:`notifications`.

..  _introduction-states:

Health states
=============

Every check reports one of three states:

..  list-table::
    :header-rows: 1

    *   -   State
        -   Meaning
        -   HTTP status of the endpoint
    *   -   `healthy`
        -   Everything works.
        -   `200`
    *   -   `degraded`
        -   It still works, but something needs attention.
        -   `200`
    *   -   `unhealthy`
        -   Something is broken.
        -   `503`

The overall state is the worst state of all checks. One `unhealthy` check
makes the whole report `unhealthy`.

`degraded` is not an outage. It keeps the endpoint at `200` and, by default,
sends no e-mail. You decide per scheduler condition whether it counts as
`degraded` or `unhealthy`. See :ref:`checks-scheduler-severity`.

..  _introduction-access:

Who can read the report
=======================

The endpoint is closed by default. You open it with one or both of these
*authorizers*:

*   The token authorizer. The monitoring system sends a secret token in an
    HTTP header.
*   The admin user authorizer. A logged-in backend administrator opens the
    endpoint in the browser.

See :ref:`authorization`.

..  _introduction-requirements:

Requirements
============

*   TYPO3 13.4.23 or later, or TYPO3 14.3 or later.
*   PHP 8.3, 8.4 or 8.5.
*   The system extension `scheduler` for the scheduler provider and the
    scheduler task. Without it the provider is inactive, and you trigger
    notifications from cron instead.

..  _introduction-not-covered:

What it does not do
===================

*   It does not poll anything by itself. An external system polls the
    endpoint, or you schedule :bash:`monitoring:report`.
*   It does not keep a history. Each request reports the current state.
*   The endpoint reports states only. The reasons behind a failure show in
    the backend module and in the e-mail, not in the JSON.

..  _introduction-more-documentation:

More documentation
==================

The guides for writing your own providers, authorizers and reporters live in
the `repository <https://github.com/mteu/typo3-monitoring/blob/main/Documentation/README.md>`__.
This manual covers installation, configuration and operation.
