..  _caching:

=======
Caching
=======

The extension uses two caches. Both use the database backend.

..  list-table::
    :header-rows: 1

    *   -   Cache
        -   Holds
        -   Cache group
    *   -   `typo3_monitoring`
        -   Results of cacheable checks
        -   `system`
    *   -   `typo3_monitoring_notification`
        -   The notification state. See :ref:`notifications-state`.
        -   none

The tables are created by :bash:`vendor/bin/typo3 extension:setup` or the
database analyzer.

..  _caching-results:

Cached check results
====================

Some checks are expensive, for example when they call an external service. A
provider can declare itself cacheable. Its result is then reused for
:confval:`extconf-cache-default-lifetime` seconds, or for the lifetime the
provider sets itself. The endpoint, :bash:`monitoring:run`, the notifications
and the backend module all share these cached results.

Checks that are not cacheable run every time. The scheduler provider is one
of them.

Caching means a fresh failure can take up to one lifetime to show. Pick a
lifetime that matches how quickly you need to know.

To get a fresh result:

*   :bash:`vendor/bin/typo3 monitoring:run --no-cache` runs every check and
    stores the new results.
*   The flush button of a check in :guilabel:`System > Monitoring > Providers`
    drops its cached result.
*   Flushing the system caches drops all cached results.

..  _caching-backend:

Changing the cache backend
==========================

Both caches are only defined when no configuration exists for them yet. To
use another backend, for example Redis, define the cache in
:file:`config/system/additional.php`:

..  code-block:: php
    :caption: config/system/additional.php

    $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['typo3_monitoring'] = [
        'frontend' => \TYPO3\CMS\Core\Cache\Frontend\VariableFrontend::class,
        'backend' => \TYPO3\CMS\Core\Cache\Backend\RedisBackend::class,
        'options' => [
            'hostname' => 'redis',
            'database' => 3,
        ],
        'groups' => ['system'],
    ];

Keep `typo3_monitoring_notification` on a persistent backend and out of all
cache groups. If it loses its content, ongoing failures are reported again.
