..  _endpoint:

===============
Health endpoint
===============

The endpoint is what your monitoring system polls. It runs all enabled
checks and answers with a JSON report and a matching HTTP status code.

..  _endpoint-request:

The request
===========

..  code-block:: http

    GET /monitor/health HTTP/1.1
    Host: www.example.org
    X-TYPO3-MONITORING-AUTH: <token>

*   The path is :confval:`extconf-api-endpoint`. A trailing slash is
    accepted. A query string is ignored.
*   The endpoint answers on every domain TYPO3 serves in the frontend. It
    takes precedence over a page with the same path.
*   Only `GET` and `HEAD` are accepted. `HEAD` runs the same checks and
    returns the same status code, without a body.
*   Each request needs an authorizer to grant access. See
    :ref:`authorization`.

The extension checks a request in this order. The first failing step
answers:

#.  The method must be `GET` or `HEAD`. Otherwise: `405`.
#.  With :confval:`extconf-api-enforce-https` on, the request must be HTTPS.
    Otherwise: `403`.
#.  An authorizer must grant access. Otherwise: `401`.
#.  The checks run, and the report is sent with `200` or `503`.

..  _endpoint-response:

The response
============

The response is JSON with the content type
`application/json; charset=utf-8`. The top level holds the overall
`status`. `services` holds one entry per check, keyed by its name. A check
with sub-checks lists them under `subResults`, in the same shape.

..  code-block:: json
    :caption: 200 OK

    {
        "status": "healthy",
        "services": {
            "Scheduler": {
                "status": "healthy",
                "subResults": {
                    "Scheduler": { "status": "healthy" },
                    "Overdue Tasks": { "status": "healthy" },
                    "Failed Tasks": { "status": "healthy" }
                }
            }
        }
    }

..  code-block:: json
    :caption: 503 Service Unavailable

    {
        "status": "unhealthy",
        "services": {
            "Scheduler": {
                "status": "unhealthy",
                "subResults": {
                    "Scheduler": { "status": "healthy" },
                    "Overdue Tasks": { "status": "healthy" },
                    "Failed Tasks": { "status": "unhealthy" }
                }
            }
        }
    }

`status` is always one of `healthy`, `degraded` or `unhealthy`. The overall
status is the worst status of all checks. See :ref:`introduction-states`.

The report holds states only. It never says *why* a check failed, so it
leaks no task names or error messages. The reasons show in the backend
module and in the e-mail.

With :confval:`extconf-api-include-services-health` turned off, the response
shrinks to the overall status:

..  code-block:: json

    { "status": "healthy" }

..  _endpoint-errors:

Error responses
===============

Errors use their own small JSON shape:

..  code-block:: json
    :caption: 401 Unauthorized

    { "code": 401, "error": "unauthorized" }

..  list-table::
    :header-rows: 1

    *   -   Status
        -   `error`
        -   Cause
    *   -   `401`
        -   `unauthorized`
        -   No active authorizer granted access. The token or header name is
            wrong, or no authorizer is enabled.
    *   -   `403`
        -   `unsupported-protocol`
        -   The request was plain HTTP while
            :confval:`extconf-api-enforce-https` is on.
    *   -   `405`
        -   `method-not-allowed`
        -   The method was not `GET` or `HEAD`. The response carries an
            `Allow: GET, HEAD` header.

..  _endpoint-status-codes:

Status codes at a glance
========================

..  list-table::
    :header-rows: 1

    *   -   Code
        -   Meaning
    *   -   `200`
        -   All checks are `healthy` or `degraded`.
    *   -   `503`
        -   At least one check is `unhealthy`.
    *   -   `401`
        -   Access denied.
    *   -   `403`
        -   HTTPS is required.
    *   -   `405`
        -   Method not allowed.
    *   -   anything else
        -   The request did not reach the endpoint. Usually the path is
            wrong or the endpoint is turned off, and TYPO3 answered with its
            own page, for example `404`.

..  _endpoint-monitor-setup:

Setting up a monitoring system
==============================

Any system that can send an HTTP header and check a status code works, for
example Uptime Kuma, Icinga, Zabbix, Prometheus with the Blackbox Exporter,
or a hosted uptime service.

*   Send the token header with every request. Never put the token in the
    URL.
*   Alert when the status code is not `200`. This catches `unhealthy`
    checks, a broken token and an unreachable site alike.
*   To see `degraded` as well, also alert when the body contains
    `"degraded"`. Many systems call this a keyword check.
*   Poll every one to five minutes. Each request runs the checks that are not
    cached, which means a few database queries.
*   Set a timeout of a few seconds. A slow check makes the whole request
    slow.

..  warning::

    The endpoint sends no caching headers. Exclude its path from every
    caching proxy and CDN in front of TYPO3. A cached response shows a state
    that is no longer true, and a shared cache may serve the report to
    clients without a token.
