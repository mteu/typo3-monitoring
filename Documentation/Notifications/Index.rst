..  _notifications:

=============
Notifications
=============

The endpoint waits to be asked. Notifications push. They suit sites where no
monitoring system polls the endpoint, or where you want an e-mail in
addition.

Notifications are sent by *reporters*. The extension ships one, the e-mail
reporter. Other extensions can add more, for example for chat tools.

..  toctree::
    :titlesonly:

    Email

..  _notifications-trigger:

Triggering the notifications
============================

Nothing is sent by itself, and requests to the endpoint send nothing either.
Schedule the notifications with one of these:

The scheduler
    Add a task of the type :guilabel:`Monitoring: Dispatch Reporters` and
    let it recur, for example every five minutes. This needs the scheduler
    extension.

cron
    Call the command directly:

    ..  code-block:: bash
        :caption: crontab

        */5 * * * * /var/www/html/vendor/bin/typo3 monitoring:report

The interval is your alert latency.

..  note::

    The scheduler task depends on the scheduler it watches. If cron stops,
    the task stops too, and no e-mail tells you. Use the cron variant, or
    have an external system poll the endpoint, if a dead cron job must not
    go unnoticed.

Both variants do the same. See :ref:`commands-report` for the output and the
exit codes.

..  _notifications-rules:

When a notification is sent
===========================

Each run works through these steps:

#.  It runs all enabled and active checks. Cached results are reused. See
    :ref:`caching`.
#.  It collects the *failure set*: the names of all checks whose state is at
    or above :confval:`extconf-dispatcher-notify-from`.
#.  It compares the failure set with the one stored by the previous run, and
    decides:

    ..  list-table::
        :header-rows: 1

        *   -   Situation
            -   Decision
        *   -   The failure set is new or has changed
            -   *Unhealthy*, sent at once
        *   -   The failure set is unchanged, and
                :confval:`extconf-dispatcher-reminder-interval` has passed
                since the last notification
            -   *Reminder*
        *   -   The failure set is unchanged, and the interval has not passed
            -   Nothing
        *   -   The failure set is empty after a failure, and
                :confval:`extconf-dispatcher-notify-on-recovery` is on
            -   *Recovered*, sent once
        *   -   The failure set is empty, and was empty before
            -   Nothing
        *   -   The failure set is not empty, and no state is stored
            -   *Unhealthy* if
                :confval:`extconf-dispatcher-fail-open-on-missing-state` is
                on, otherwise nothing

#.  It hands the decision to every active reporter whose threshold takes
    it. See :ref:`notifications-threshold`.
#.  It stores the new state.

The failure set holds check names only. When another task fails inside the
already failing `Scheduler` check, the set does not change. You hear about
it with the next reminder.

A failed delivery does not count as sent. The reminder interval keeps
running from the last notification, so the run after the interval sends
the next attempt as a *Reminder*. A *Recovered* notice is tried once only.

..  _notifications-notify-from:

Which states count as a failure
===============================

:confval:`extconf-dispatcher-notify-from` decides it for all reporters:

..  list-table::
    :header-rows: 1

    *   -   Value
        -   Notifies on
        -   `degraded` checks
    *   -   `unhealthy` (default)
        -   `unhealthy`
        -   Stay silent. They show on the endpoint and in the module only.
    *   -   `degraded`
        -   `degraded` and `unhealthy`
        -   Notify, remind and recover like an outage.

With `degraded`, *Recovered* means that every check is `healthy` again.

..  _notifications-threshold:

Which decisions a reporter takes
================================

Each reporter has a threshold. It picks the decisions the reporter sends:

..  list-table::
    :header-rows: 1

    *   -   Threshold
        -   Unhealthy
        -   Reminder
        -   Recovered
    *   -   `always`
        -   yes
        -   yes
        -   yes
    *   -   `unhealthy`
        -   yes
        -   yes
        -   no
    *   -   `state-change`
        -   yes
        -   no
        -   yes

`state-change` is the quietest choice: one message when something breaks,
one when it is fixed. Choose `always` if an ongoing outage should be
repeated, too.

The threshold works on top of
:confval:`extconf-dispatcher-notify-from`. That setting decides what a
failure is. The threshold decides which messages about it a reporter sends.

..  _notifications-state:

Where the state is kept
=======================

The previous failure set and the time of the last notification are stored in
the cache `typo3_monitoring_notification`. This cache belongs to no cache
group, so flushing a group, such as the system caches, keeps it.

Flushing all caches clears it, for example
:bash:`vendor/bin/typo3 cache:flush` or
:guilabel:`Admin Tools > Maintenance > Flush TYPO3 and PHP Cache`. The next
run then finds no state. With
:confval:`extconf-dispatcher-fail-open-on-missing-state` on, an ongoing
failure is reported again. That is a deliberate choice: one extra e-mail
after a deployment is better than a missed outage.
