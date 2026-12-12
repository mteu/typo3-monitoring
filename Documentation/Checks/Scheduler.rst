..  _checks-scheduler:

==================
Scheduler provider
==================

A broken cron job stops every scheduler task, but no single task fails. No
error is logged and nobody notices. The scheduler provider watches the
scheduler as a whole, so this case shows up.

It runs when the scheduler extension is installed and
:confval:`extconf-scheduler-enabled` is on, which is the default.

..  _checks-scheduler-what:

What it checks
==============

The provider reports one entry named `Scheduler` with three sub-checks. Its
state is the worst of the three.

..  list-table::
    :header-rows: 1

    *   -   Sub-check
        -   Healthy when
        -   Otherwise
    *   -   `Scheduler`
        -   The last scheduler run ended within
            :confval:`extconf-scheduler-heartbeat-threshold`, or a task is
            running right now.
        -   :confval:`extconf-scheduler-heartbeat-stale-severity`. If the
            scheduler has never run, always `unhealthy`.
    *   -   `Overdue Tasks`
        -   No enabled task is past its next execution time plus
            :confval:`extconf-scheduler-overdue-threshold`.
        -   :confval:`extconf-scheduler-overdue-severity`
    *   -   `Failed Tasks`
        -   No enabled task recorded a failure in its last run.
        -   Always `unhealthy`

The first sub-check is the *heartbeat*. It carries the same name as the
provider, `Scheduler`.

Details worth knowing:

*   Disabled and deleted tasks are ignored by all three checks.
*   Only tasks with a next execution time can be overdue. A task that waits
    to be started by hand never is.
*   A failed task stays failed until its next successful run clears the
    failure. To clear it sooner, run the task again in the scheduler module,
    or disable it.
*   If a database query fails, that sub-check reports `unhealthy`.
*   The endpoint shows the states only. The backend module shows the
    reason of each sub-check and names up to five affected tasks, each
    linked to the task. The e-mail only says that a scheduler check failed.

The provider is not cached. It runs on every request to the endpoint.

..  _checks-scheduler-thresholds:

Choosing the thresholds
=======================

Base both thresholds on how often cron runs :bash:`scheduler:run`.

:confval:`extconf-scheduler-heartbeat-threshold`
    Set it to at least two or three cron intervals, so a single late run
    does not alert. The default of 900 seconds fits a cron interval of up to
    five minutes. For a cron interval of 15 minutes, use 1800 or more.

:confval:`extconf-scheduler-overdue-threshold`
    A task can only start at the next cron run after it is due. Long tasks
    before it in the same run delay it further. Set the grace period above
    the cron interval plus the runtime of your longest task.

`0` turns either check off. That makes sense on instances without cron,
such as a local development setup.

..  _checks-scheduler-severity:

Choosing the severity
=====================

Not every scheduler problem is an outage. Two conditions let you choose
between `unhealthy` and `degraded`:

*   :confval:`extconf-scheduler-overdue-severity`, for overdue tasks.
*   :confval:`extconf-scheduler-heartbeat-stale-severity`, for a heartbeat
    older than the threshold.

A failed task and a scheduler that has never run are always `unhealthy`.

`degraded` keeps the endpoint at `200` and sends no e-mail, unless you set
:confval:`extconf-dispatcher-notify-from` to `degraded`. A common choice:
overdue tasks are `degraded`, everything else is `unhealthy`.

..  code-block:: php
    :caption: config/system/additional.php

    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['monitoring']['provider']['mteu\Monitoring\Provider\SchedulerProvider']['overdueSeverity'] = 'degraded';

..  _checks-scheduler-running:

A task that hangs
=================

While any task is marked as running, the heartbeat counts as healthy. A task
that crashed without clearing that mark therefore keeps the heartbeat green.
To clear the mark, stop the task in the scheduler module.
