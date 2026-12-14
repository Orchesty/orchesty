# Changelog

All notable changes to Orchesty Community Edition are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [3.0.10] - 2026-12-14

### Removed

- **Backend:** Removed the unused `POST /api/user/register` route; accounts come from the setup and invites.

### Security

- **Backend:** Fixed security issues in the user accounts.

## [3.0.9] - 2026-12-11

### Security

- **Backend:** Fixed a security issue in the login.
- **CRON, Starting Point:** Fixed a security issue in the starting point.

## [3.0.8] - 2026-12-09

### Changed

- **UI:** Buttons are smaller, with less padding, so forms, tables and toolbars look lighter.

## [3.0.7] - 2026-12-07

### Fixed

- **Backend:** A new topology version created with Clone ignored the rate limits of its applications, so its runs
  called the external systems without any limit. Versions cloned before keep the problem until their schema is saved
  again.
- **UI:** Creating or importing a topology that failed, for example because a topology with the same name already
  exists, showed only a generic error. The error message now says why it failed.

## [3.0.6] - 2026-12-03

### Security

- **Backend:** The env of a worker (`GET /sdks/{id}/env` and `GET /sdks/{id}/tunnel-env`) no longer contains the
  instance's system key. Each worker gets its own `ORCHESTY_API_KEY` with only the scopes a worker needs (`worker:all`,
  `topology:run`, `actions:run`, `log:write`, `metric:write`), so it can't read application settings. The key isn't
  listed among the tokens, can't be deleted there (`DELETE /apiTokens/{id}` returns 409) and is deleted together with
  the worker. Workers set up with the system key keep working.
- **Backend:** The log filter (`GET /logs`) accepted MongoDB operators like `$regex` or `$ne` as a filter value. A
  filter value can now only be a value or a list of values, anything else returns 400.
- **Topology Generator:** The topology API accepted requests from anyone who could reach it. Requests to
  `/v1/api/topologies` now need the instance's system key in the `orchesty-api-key` header, which the backend sends.
  Instances without a system key keep working without it.

## [3.0.5] - 2026-12-01

### Fixed

- **UI:** On a new installation without any user, the browser kept reloading between `/setup` and `/sign-in`, so the
  first user couldn't be created. The UI now loads data only after signing in and doesn't reload sign-in pages.

## [3.0.4] - 2026-11-30

### Changed

- **Backend, UI:** The worker key of the instance (`ORCHESTY_API_KEY`) is a system token. The token list shows it with
  a System badge and only its last four characters, and it can't be copied or deleted (`DELETE /apiTokens/{id}`
  returns 409). `api-token:create` has a new `--system` option. When `ORCHESTY_API_KEY` changes, the previous worker
  key keeps working for 24 hours and then expires.

### Fixed

- **Backend:** Deleting the worker token in Settings made every application look uninstalled and broke connectors,
  because workers could no longer read application installations, and no update recreated it. Every
  `migrations:migrate` run now marks the token as a system token and recreates it when it is missing.
- **Worker API:** The status endpoint (`GET /`) left a MongoDB connection open on every call while MongoDB was
  unreachable.

### Security

- **Backend:** Application routes (`/api/applications`) and usage statistics (`POST /api/usage-stats/emit-event`)
  answered requests without an API key or token, so anyone who could reach the backend could list, install,
  uninstall and change applications. They now return 401 without credentials. The OAuth callbacks
  (`/api/applications/authorize/token`) stay public.
- **Backend:** SDK URLs with a query string (`?`), a fragment (`#`) or a scheme other than `http` and `https` are
  rejected when an SDK is created or updated, and SDKs already saved with such a URL are no longer called. Saving a
  topology that uses such an SDK fails with an error naming the SDK. Calls to SDKs no longer follow redirects and
  reject `.` and `..` path segments.
- **Backend:** Unknown routes, disallowed methods and denied access answer with a JSON error and the matching status
  code instead of an HTML error page, and error responses no longer repeat the request's `Authorization`, `Cookie` and
  `X-Auth` headers.
- **Topology Generator:** The topology info (`GET /v1/api/topologies/{id}`) no longer returns the environment variables
  of topology containers, and topology requests are read only from the JSON body, not from query parameters. When
  `APP_PASS_BRIDGE_IMAGE` is set, topologies always use that bridge image instead of the one sent in the request.
- **UI:** The UI sends HSTS, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` and `Permissions-Policy`
  headers, can't be embedded in frames, and no longer reveals the nginx version.

## [3.0.3] - 2026-11-11

### Added

- **Actions:** Catalog of actions provided by workers (`GET /actions`) with an Actions page in the UI, an authorization
  check before a worker runs an action on behalf of a user (`POST /actions/grant`) and the `actions:run` API token
  scope.
- **Bridge:** Error, pending and stopped events of the main branch (nodes from which a Response node is reachable) are
  reported to synchronous callers, so they no longer wait for a timeout.
- **Starting Point:** `run-sync` endpoints that start a topology and wait for its main branch. They return the Response
  payload (200), an error (422), a run waiting for a person (202) or a run that stopped without a result (204).
  Configured by `SYNC_TIMEOUT`, `SYNC_WAIT_LIMIT` and `SYNC_REPLY_BASE_URL`.
- **UI:** Copy URL dialog in the topology designer with async and sync start URLs for the active and the strict
  topology version, and a warning when the main branch can return more than one sync result.

### Fixed

- **Bridge:** Bridge did not wait for in-flight messages on shutdown because the topology timeout was read as
  nanoseconds instead of seconds, so unacknowledged messages were redelivered after every restart. Docker Compose
  topologies also get a `stop_grace_period` of the longest node timeout plus 10 seconds.

## [3.0.2] - 2026-11-05

### Added

- **UI:** Failed message links (`trashId`) open the failed message detail directly.
- **UI:** Quick worker filter in the topology editor action menu.

### Changed

- **All services:** PHP 8.4.27, Node.js 26.13.0 and updated Go, PHP and Node.js dependencies.
- **Backend:** System and OAuth2 topologies are updated for Orchesty 3.0.
- **Bridge, Counter:** The process finish time is calculated from the moment the Bridge processed the message.

### Fixed

- **Bridge:** Bridge kept counting failures of a worker that had already recovered. The counter now resets after 10
  minutes without failures.

## [3.0.1] - 2026-08-06

### Added

- **Backend:** `CreateMetricsExpireIndexCommand` that creates expiration indexes for metrics collections.
- **Backend, UI:** Starting a topology returns its `correlationId`, and the UI uses it to open the started run.
- **UI:** Progress bar while topologies are being published.

### Changed

- **Backend:** Deleting a topology also removes its messages waiting in Limiter and Repeater.
- **Backend:** Faster process queries, user task accept / reject and user task removal, and fewer MongoDB indexes. New
  `MONGODB_TIMEOUT`.
- **Counter:** Faster processing (`APP_COMMIT_DELAY_MS`, `APP_ENABLE_SUBPROCESS_COUNTERS`).
- **UI:** The new UI replaced the legacy UI and moved to `app-ui`.
- **UI:** A topology has to be published before its first run.
- **Worker API:** Worker logs go directly to Loki, and the service uses fewer MongoDB indexes.

### Removed

- **Fluentd:** Remaining Fluentd image and configuration.
- **UI:** Legacy UI.

### Fixed

- **Backend:** Metrics returned different empty time slots on MongoDB 7 and 8.
- **Backend:** Polling of running topologies, which now uses a dedicated index.
- **Bridge:** Message headers were lost when a worker returned a malformed response.
- **Bridge:** Wrong minimum log level.
- **Bridge:** Shared service queues were included in the queue registry.
- **Starting Point:** A queue it published to was not declared.
- **UI:** CRON parameters were not saved correctly.
- **UI:** Pages could scroll outside their borders.
- **UI:** Deleting invited users.
- **UI:** Links to help pages.

## [3.0.0] - 2026-05-14

### Added

- **Backend:** API for the new UI: `/applications`, `/topologies/nodes`, `/processes`, `/processes/<id>`, `/logs`,
  `/user-tasks` and `/metrics/connectors`, `/metrics/processes`, `/metrics/requests`, `/metrics/limits` and
  `/metrics/user-tasks`, with configurable bucket sizes for aggregations.
- **Backend:** Names of deleted topologies and nodes in name lookups, so older metrics stay readable.
- **Backend:** Topology execution source. Breakpoints stop only topologies started from the UI.
- **Backend:** New webhooks flow.
- **Backend:** `MigrateTopologyCommand` that migrates topologies from XML to JSON.
- **Backend:** The Topology class can be extended.
- **Backend:** The same application installed on several workers can be told apart.
- **Backend:** New `INSTANCE_URL_PREFIX` and `EMAIL_DSN`.
- **Backend, Limiter:** Repeater metrics with incoming and outgoing message counts, and Limiter and user task metrics.
- **Bridge:** Bridge stops calling a failing worker for a few seconds and moves a process to failed messages after
  `WORKER_MAX_FAILURES` (default 10) failures.
- **Topology Generator:** Settings for Bridge resources (`BRIDGE_PORT`, `BRIDGE_REQUEST_CPU`, `BRIDGE_REQUEST_MEMORY`,
  `BRIDGE_LIMIT_CPU`, `BRIDGE_LIMIT_MEMORY`).
- **UI:** New UI written from scratch in Vue.js, shipped next to the legacy UI:
  - sign-in, password reset, password change, initial setup and user invitations
  - dashboard with heatmap, metrics and lazy-loaded tabs
  - topology designer with metrics on the canvas, breakpoints and topology import with worker mapping
  - applications with form validation, OAuth and activation flow
  - scheduled tasks with crontab validation and next run preview
  - failed message view with message detail, message removal and process termination
  - process detail drawer and a direct link to every process
  - in-app help

### Changed

- **All services:** `hanaboso/mongo-data-grid` ^2.0 and PNPM 11.
- **Backend:** Enabling a topology version disables all its other versions.
- **Backend:** Node metrics use the worker processing time without the time spent in the queue.
- **Backend:** Connector and limit metrics are grouped by node name.
- **Backend, Counter, CRON, Limiter:** MongoDB indexes are created the same way in all services, and missing Limiter
  indexes are added.
- **UI:** Application forms without fields are hidden.

### Removed

- **Backend:** ACL support. Access control is part of Orchesty Enterprise.
- **Backend, Topology Generator:** `WORKER_DEFAULT_PORT` and the `WORKER_DEFAULT_*` resource settings of the topology
  generator.
- **Fluentd:** Removed from deployments. Backend, Bridge, Counter, Limiter and Topology Generator no longer send logs
  over UDP (`UDP_LOGGER_URL` is removed).
- **PHP SDK:** PHP SDK, PHP connectors and comparator are maintained outside this repository.

### Fixed

- **Backend:** The failed messages chart included user tasks.
- **Backend, Limiter:** Wrong current Limiter message count and start time of Limiter metrics collection.
- **Bridge:** The event exchange was not removed correctly.
- **Limiter:** Messages that were processed longer than usual were duplicated.

[Unreleased]: https://github.com/Orchesty/orchesty/compare/3.0.10...master
[3.0.10]: https://github.com/Orchesty/orchesty/compare/3.0.9...3.0.10
[3.0.9]: https://github.com/Orchesty/orchesty/compare/3.0.8...3.0.9
[3.0.8]: https://github.com/Orchesty/orchesty/compare/3.0.7...3.0.8
[3.0.7]: https://github.com/Orchesty/orchesty/compare/3.0.6...3.0.7
[3.0.6]: https://github.com/Orchesty/orchesty/compare/3.0.5...3.0.6
[3.0.5]: https://github.com/Orchesty/orchesty/compare/3.0.4...3.0.5
[3.0.4]: https://github.com/Orchesty/orchesty/compare/3.0.3...3.0.4
[3.0.3]: https://github.com/Orchesty/orchesty/compare/3.0.2...3.0.3
[3.0.2]: https://github.com/Orchesty/orchesty/compare/3.0.1...3.0.2
[3.0.1]: https://github.com/Orchesty/orchesty/compare/3.0.0...3.0.1
[3.0.0]: https://github.com/Orchesty/orchesty/compare/2.1.1...3.0.0
