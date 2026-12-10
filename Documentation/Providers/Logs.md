# Log Provider

Counts recent log entries per PSR-3 level and degrades the health status once a
configured level is reached. Many failures never take TYPO3 down: a broken
plugin or a failing API call keeps the page online but logs an error. This
provider makes those failures visible on the endpoint.

The provider is **disabled by default**. Enable it in the configuration.

## What a log level means in TYPO3

A log level describes one event, not the state of the whole instance:

- Every uncaught exception is logged at `critical`. That is one failed request.
  Other pages keep working.
- A content element that throws in the frontend is logged at `alert`. The page
  still renders, with an error box in place of that element.

When TYPO3 is really down, the health endpoint is down too, because it runs
inside TYPO3. Your external monitor sees a timeout or an HTTP 500 anyway.

So the provider answers "did things go wrong recently?", not "is the site up?".

## Data source

The provider reads the core `sys_log` table. It counts entries whose `tstamp`
lies within the time window.

Out of the box, the core writes these entries to `sys_log`:

- every uncaught exception (stored with level `error`),
- PHP errors, when `$GLOBALS['TYPO3_CONF_VARS']['SYS']['belogErrorReporting']`
  includes them.

Calls to a PSR-3 logger, like `$logger->error()` in your own code or in
extensions, go to the log **file** by default. To count them too, add the core
`DatabaseWriter` for the lowest level you want to monitor:

```php
# config/system/additional.php
$GLOBALS['TYPO3_CONF_VARS']['LOG']['writerConfiguration'][\Psr\Log\LogLevel::ERROR][
    \TYPO3\CMS\Core\Log\Writer\DatabaseWriter::class
] = [];
```

> [!NOTE]
> A component with its own `writerConfiguration` replaces the root
> configuration for that component. Add the `DatabaseWriter` there as well if
> you want those entries counted.

`sys_log` grows over time. Use the core "Table garbage collection" scheduler
task to prune it.

## Configuration

Set via Extension Configuration (`monitoring`) or `config/system/settings.php`:

```php
return [
    'EXTENSIONS' => [
        'monitoring' => [
            'provider' => [
                'mteu\\Monitoring\\Provider\\LogProvider' => [
                    'enabled' => true,
                    'degradedLevel' => 'error',
                    'unhealthyLevel' => '',
                    'timeWindow' => 900,
                    'minimumEntries' => 1,
                ],
            ],
        ],
    ],
];
```

| Setting          | Default | Description                                                                                          |
|------------------|---------|------------------------------------------------------------------------------------------------------|
| `enabled`        | `false` | Enables the provider.                                                                                |
| `degradedLevel`  | `error` | Lowest level that reports `degraded` (HTTP 200). An empty string disables this tier.                 |
| `unhealthyLevel` | (empty) | Lowest level that reports `unhealthy` (HTTP 503). Disabled by default. See the warning below.       |
| `timeWindow`     | `900`   | Only entries within the last this many seconds count. Must be at least `1`.                          |
| `minimumEntries` | `1`     | Number of matching entries within the window before a tier applies. Must be at least `1`.            |

Accepted levels: `emergency`, `alert`, `critical`, `error`, `warning`,
`notice`, `info`, `debug`. A threshold includes every level that is at least as
severe. For example, `error` also counts `critical`, `alert` and `emergency`.

The provider checks the unhealthy tier first, then the degraded tier:

1. At least `minimumEntries` entries at `unhealthyLevel` or worse → `unhealthy`.
2. Otherwise, at least `minimumEntries` entries at `degradedLevel` or worse → `degraded`.
3. Otherwise → `healthy`.

An invalid value, such as an unknown level or a time window of `0`, does not
break the endpoint. The provider reports `degraded` and names the setting in
its reason.

> [!WARNING]
> Visitors can trigger log entries, for example by crawling a broken plugin
> URL. If a load balancer or orchestrator takes a node out of rotation when the
> endpoint returns HTTP 503, an anonymous visitor could take your site offline.
> Only enable `unhealthyLevel` when nothing routes traffic based on the
> endpoint, and combine it with a `minimumEntries` above `1`.

A `degraded` result does not notify by default. Pair it with
`reportDispatcher.notifyFrom = degraded` (see [Reporters](../Reporters.md)) if
you want degradation to send a notification.

## Result

The provider returns a single result named `Logs`. Its reason lists **counts
per level only**, for example:

```
4 log entries at level "error" or worse within the last 900 seconds (critical: 1, error: 3).
```

It never includes log messages. Messages can contain secrets or personal data,
and reasons are sent in report emails. Look up the entries in the backend
module *System > Log* or in your log files.

## Example output

```json
{
  "status": "degraded",
  "services": {
    "Logs": { "status": "degraded" }
  }
}
```
