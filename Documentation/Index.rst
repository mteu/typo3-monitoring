..  _start:

==========
Monitoring
==========

:Extension key:
    monitoring

:Package name:
    mteu/typo3-monitoring

:Language:
    en

:Author:
    Martin Adler and contributors

:License:
    This document is published under the
    `GNU General Public License, version 2 or later <https://www.gnu.org/licenses/old-licenses/gpl-2.0.html>`__.

----

The Monitoring extension reports the health of a TYPO3 instance to an
external monitoring system. It answers on an HTTP endpoint with a small JSON
report, runs the same checks on the command line, and shows them in a backend
module. It can also send e-mail when a check fails.

Out of the box it checks the TYPO3 scheduler. Other extensions can add their
own checks.

----

..  card-grid::
    :columns: 1
    :columns-md: 2
    :gap: 4
    :class: pb-4
    :card-height: 100

    ..  card:: :ref:`Introduction <introduction>`

        What the extension checks, where it reports, and what the health
        states mean.

    ..  card:: :ref:`Quick start <quick-start>`

        From installation to the first successful request against the
        endpoint.

    ..  card:: :ref:`Configuration <configuration>`

        Every setting, with its type, default and effect.

    ..  card:: :ref:`Health endpoint <endpoint>`

        The request, the response and the HTTP status codes your monitor
        sees.

    ..  card:: :ref:`Notifications <notifications>`

        E-mail alerts, reminders and recovery notices.

    ..  card:: :ref:`Operations <operations>`

        Deployment checklist, caching and troubleshooting.

..  toctree::
    :caption: Integrators
    :hidden:

    Introduction/Index
    Installation/Index
    QuickStart/Index
    Configuration/Index
    Endpoint/Index
    Authorization/Index
    Checks/Index
    Notifications/Index
    BackendModule/Index
    Operations/Index

..  toctree::
    :caption: Reference
    :hidden:

    Reference/Commands
    Upgrade/Index

..  toctree::
    :hidden:

    KnownProblems/Index
    Sitemap
