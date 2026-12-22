..  _upgrade:

================
Upgrading to 1.0
================

Version 1.0 changes the response of the endpoint. Update every monitoring
system that reads the JSON before you deploy it.

..  _upgrade-states:

Three states instead of two
===========================

A check is now `healthy`, `degraded` or `unhealthy`. `degraded` keeps the
endpoint at `200`. Only `unhealthy` returns `503`. A monitor that checks the
status code only needs no change. See :ref:`introduction-states`.

..  _upgrade-response:

The new response shape
======================

*   The top-level boolean `isHealthy` is gone. Read the string `status`
    instead.
*   Sub-checks are objects with their own `status`, not bare strings.

Before:

..  code-block:: json

    {
        "isHealthy": false,
        "services": {
            "Scheduler": {
                "status": "unhealthy",
                "subResults": {
                    "Overdue Tasks": "healthy",
                    "Failed Tasks": "unhealthy"
                }
            }
        }
    }

After:

..  code-block:: json

    {
        "status": "unhealthy",
        "services": {
            "Scheduler": {
                "status": "unhealthy",
                "subResults": {
                    "Overdue Tasks": { "status": "healthy" },
                    "Failed Tasks": { "status": "unhealthy" }
                }
            }
        }
    }

A keyword check for `"isHealthy":true` now always fails. Check the status
code instead. If you need a keyword, match the start of the body,
`{"status":"healthy"`. The sub-checks contain `"status":"healthy"` too, so
that text alone proves nothing.

..  _upgrade-new-settings:

New settings
============

*   :confval:`extconf-scheduler-overdue-severity` and
    :confval:`extconf-scheduler-heartbeat-stale-severity` decide whether
    scheduler problems are `degraded` or `unhealthy`.
*   :confval:`extconf-dispatcher-notify-from` decides whether `degraded`
    checks notify.

Run :bash:`vendor/bin/typo3 extension:setup` after the update, so the new
defaults are written.

..  _upgrade-custom-checks:

Checks from other extensions
============================

The interfaces for providers changed in 1.0. A check from another extension
that does not support 1.0 causes a PHP error. Update those extensions
together with this one. Developers find the details in the
`migration guide <https://github.com/mteu/typo3-monitoring/blob/main/Documentation/Migration/Migrate_to_v1.md>`__.
