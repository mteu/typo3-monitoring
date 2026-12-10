..  _known-problems:

==============
Known problems
==============

These limits are known. Each links to the page that explains it.

*   The token never expires and can be replayed. Send it over HTTPS only,
    and rotate the secret to revoke it. See
    :ref:`authorization-token-security`.
*   The endpoint sends no caching headers. Keep it out of caching proxies.
    See :ref:`deployment-proxy`.
*   A task that crashed while marked as running keeps the scheduler
    heartbeat healthy. See :ref:`checks-scheduler-running`.
*   A failed task stays failed until it runs successfully again. See
    :ref:`troubleshooting-failed-task`.
*   The failure set of the notifications holds check names only. A new
    problem inside a check that already fails does not notify at once. See
    :ref:`notifications-rules`.
*   Notification e-mails are plain text in English. See
    :ref:`notifications-email-message`.
*   Flushing all caches clears the notification state, so an ongoing failure
    may be reported again. See :ref:`notifications-state`.

Report other problems in the
`issue tracker <https://github.com/mteu/typo3-monitoring/issues>`__.
Report vulnerabilities as the
`security policy <https://github.com/mteu/typo3-monitoring/blob/main/SECURITY.md>`__
describes, not in the issue tracker.
