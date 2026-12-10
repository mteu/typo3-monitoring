..  _installation:

============
Installation
============

..  _installation-composer:

Install with Composer
=====================

..  code-block:: bash

    composer require mteu/typo3-monitoring
    vendor/bin/typo3 extension:setup

The second command creates the database tables of the extension's two
caches and writes the default settings. Without these tables, the
monitoring caches cannot store anything.

In a classic installation, activate the extension in
:guilabel:`Admin Tools > Extensions`. Then run
:guilabel:`Admin Tools > Maintenance > Analyze Database Structure` and
create the missing tables.

..  _installation-scheduler:

Optional: the scheduler extension
=================================

The scheduler provider and the :guilabel:`Monitoring: Dispatch Reporters`
task need the system extension `scheduler`:

..  code-block:: bash

    composer require typo3/cms-scheduler

Without it, the extension still works. The endpoint then reports no
scheduler check, and you send notifications with a cron job instead. See
:ref:`notifications-trigger`.

..  _installation-access:

Who sees the backend module
===========================

The module :guilabel:`System > Monitoring` is open to system maintainers
only. It shows the token that opens the endpoint, so keep that group small.

TYPO3 core decides who counts as a system maintainer. List the backend user
ids in :php:`$GLOBALS['TYPO3_CONF_VARS']['SYS']['systemMaintainers']`, for
example with
:guilabel:`Admin Tools > Settings > Manage System Maintainers`.

..  warning::

    If that list is not set, core treats every administrator as a system
    maintainer. In the Development context it always does. Set the list on
    every production instance.

..  _installation-next-steps:

Next steps
==========

The endpoint is closed after installation. Every request gets
`401 Unauthorized` until you enable an authorizer. Follow
:ref:`quick-start` to open it for your monitoring system.
