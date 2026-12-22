..  _commands:

================
Console commands
================

All commands run through the TYPO3 command-line binary, for example
:bash:`vendor/bin/typo3 monitoring:run`. They need no authorizer.

..  _commands-run:

monitoring:run
==============

Runs all enabled and active checks and prints their states.

..  code-block:: bash

    vendor/bin/typo3 monitoring:run [--no-cache]

`--no-cache`
    Ignores cached results and runs every check. The new results are stored
    in the cache.

Example output:

..  code-block:: text

    Checking Monitoring status
     ✅  Scheduler
     ⚠️  Payment API (cached)
    Monitoring status: DEGRADED

`(cached)` marks a result taken from the cache. The last line is `OK`,
`DEGRADED` or `FAILED`.

Exit codes:

..  list-table::
    :header-rows: 1

    *   -   Code
        -   Meaning
    *   -   `0`
        -   All checks are `healthy` or `degraded`.
    *   -   `1`
        -   At least one check is `unhealthy`.
    *   -   `2`
        -   No check is enabled and active. Nothing ran.

The command prints states only. Use the backend module for the reasons.

..  _commands-report:

monitoring:report
=================

Runs the checks and sends notifications to the active reporters. This is the
command to schedule for e-mail alerts. See :ref:`notifications`.

..  code-block:: bash

    vendor/bin/typo3 monitoring:report

It prints its decision:

..  code-block:: text

    No notification dispatched.
    Dispatched: unhealthy status.
    Dispatched: reminder for ongoing unhealthy status.
    Dispatched: recovery notice.

When a notification was due but no reporter delivered it, it prints an
error instead. Usually no reporter is active, for example because the e-mail
reporter has no recipient.

Exit codes:

..  list-table::
    :header-rows: 1

    *   -   Code
        -   Meaning
    *   -   `0`
        -   Nothing was due, or a reporter delivered the notification.
    *   -   `1`
        -   A notification was due, but no reporter delivered it.

The scheduler task :guilabel:`Monitoring: Dispatch Reporters` does the same.
In the case of exit code `1`, it is marked as failed in the scheduler module.
