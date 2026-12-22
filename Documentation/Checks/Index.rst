..  _checks:

======
Checks
======

Each check is a *provider*. A provider runs only when it is both enabled and
active:

Enabled
    You want it to run. This is usually a setting, such as
    :confval:`extconf-scheduler-enabled`.

Active
    It can run. For example, the scheduler provider is inactive while the
    scheduler extension is not installed.

A provider that is enabled but not active is skipped. The backend module
shows it, so you can spot the mismatch. See :ref:`backend-module`.

Providers from other extensions register themselves. They appear in the
endpoint, the command and the module without any setting here. Their own
settings, if any, are described in their documentation.

..  toctree::
    :titlesonly:

    Scheduler
