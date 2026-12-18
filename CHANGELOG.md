# Changelog

All notable changes to Orchesty Community Edition are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [3.0.11] - 2026-12-18

### Changed

- **Backend:** Topologies, nodes and applications load faster when only one topology or some workers are needed.
- **UI:** The topology detail opens faster.
- **UI:** The topologies sidebar keeps its folders open and marks topologies without a published or enabled version.

## [3.0.10] - 2026-12-14

### Removed

- **Backend:** Removed the unused user registration; accounts come from the setup and invites.

### Security

- **Backend:** Fixed security issues in the user accounts.

## [3.0.9] - 2026-12-11

### Security

- **Backend:** Fixed a security issue in the login.
- **CRON, Starting Point:** Fixed a security issue in the starting point.

## [3.0.8] - 2026-12-09

### Changed

- **UI:** Smaller buttons.

## [3.0.7] - 2026-12-07

### Fixed

- **Backend:** Topology versions created with Clone keep the rate limits of their applications. Versions cloned before
  get them back when their schema is saved again.
- **UI:** A failed topology create or import says why it failed.

## [3.0.6] - 2026-12-03

### Security

- **Backend:** Each worker gets its own API key with only the scopes a worker needs instead of the instance's system
  key. Workers set up with the system key keep working.
- **Backend:** Fixed a security issue in the log filter.
- **Topology Generator:** Fixed a security issue in the topology API.

## [3.0.5] - 2026-12-01

### Fixed

- **UI:** The first user can be created on a new installation again.

## [3.0.4] - 2026-11-30

### Changed

- **Backend, UI:** The worker key of the instance (`ORCHESTY_API_KEY`) is a system token that can't be copied or
  deleted. `api-token:create` has a new `--system` option.

### Fixed

- **Backend:** Deleting the worker token no longer breaks applications; `migrations:migrate` recreates it.
- **Worker API:** The status endpoint no longer leaves MongoDB connections open.

### Security

- **Backend:** Fixed security issues in the application API, SDK calls and error responses.
- **Topology Generator:** Fixed a security issue in the topology API.
- **UI:** Added security headers.

## [3.0.3] - 2026-11-11

### Added

- **Actions:** Catalog of actions provided by workers with an Actions page in the UI.
- **Bridge:** Synchronous callers get errors and stopped runs of the main branch without waiting for a timeout.
- **Starting Point:** Synchronous start of a topology that waits for its result (`SYNC_TIMEOUT`, `SYNC_WAIT_LIMIT`,
  `SYNC_REPLY_BASE_URL`).
- **UI:** Copy URL dialog in the topology designer with async and sync start URLs.

### Fixed

- **Bridge:** Bridge waits for in-flight messages on shutdown, so they are no longer redelivered after a restart.

## [3.0.2] - 2026-11-05

### Added

- **UI:** Failed message links open the message detail directly.
- **UI:** Quick worker filter in the topology editor action menu.

### Changed

- **All services:** PHP 8.4.27, Node.js 26.13.0 and updated Go, PHP and Node.js dependencies.
- **Backend:** System and OAuth2 topologies are updated for Orchesty 3.0.
- **Bridge, Counter:** The process finish time is calculated from the moment the Bridge processed the message.

### Fixed

- **Bridge:** The failure counter of a worker resets after it recovers.

## [3.0.1] - 2026-08-06

### Added

- **Backend:** Command that creates expiration indexes for metrics collections.
- **Backend, UI:** The UI opens the run a user just started.
- **UI:** Progress bar while topologies are being published.

### Changed

- **Backend:** Deleting a topology also removes its messages waiting in Limiter and Repeater.
- **Backend:** Faster process and user task queries with fewer MongoDB indexes (`MONGODB_TIMEOUT`).
- **Counter:** Faster processing (`APP_COMMIT_DELAY_MS`, `APP_ENABLE_SUBPROCESS_COUNTERS`).
- **UI:** The new UI replaced the legacy UI and moved to `app-ui`.
- **UI:** A topology has to be published before its first run.
- **Worker API:** Worker logs go directly to Loki.

### Removed

- **Fluentd:** Remaining Fluentd image and configuration.
- **UI:** Legacy UI.

### Fixed

- **Backend:** Metrics time slots on MongoDB 7 and 8 and polling of running topologies.
- **Bridge:** Message headers of malformed worker responses, log level and the queue registry.
- **Starting Point:** Missing queue declaration.
- **UI:** Saving CRON parameters, page scrolling, deleting invited users and help links.

## [3.0.0] - 2026-05-14

### Added

- **Backend:** API for the new UI with configurable metrics aggregations.
- **Backend:** Older metrics keep the names of deleted topologies and nodes.
- **Backend:** Breakpoints stop only topologies started from the UI.
- **Backend:** New webhooks flow.
- **Backend:** Command that migrates topologies from XML to JSON.
- **Backend:** The Topology class can be extended.
- **Backend:** The same application installed on several workers can be told apart.
- **Backend:** New `INSTANCE_URL_PREFIX` and `EMAIL_DSN`.
- **Backend, Limiter:** Repeater, Limiter and user task metrics.
- **Bridge:** Bridge pauses calls to a failing worker and moves the process to failed messages after
  `WORKER_MAX_FAILURES` failures.
- **Topology Generator:** Settings for Bridge resources (`BRIDGE_PORT`, `BRIDGE_REQUEST_CPU`, `BRIDGE_REQUEST_MEMORY`,
  `BRIDGE_LIMIT_CPU`, `BRIDGE_LIMIT_MEMORY`).
- **UI:** New UI written from scratch in Vue.js, shipped next to the legacy UI.

### Changed

- **All services:** `hanaboso/mongo-data-grid` ^2.0 and PNPM 11.
- **Backend:** Enabling a topology version disables all its other versions.
- **Backend:** Node metrics use the worker processing time without the time spent in the queue.
- **Backend:** Connector and limit metrics are grouped by node name.
- **Backend, Counter, CRON, Limiter:** MongoDB indexes are created the same way in all services.
- **UI:** Application forms without fields are hidden.

### Removed

- **Backend:** ACL support. Access control is part of Orchesty Enterprise.
- **Backend, Topology Generator:** `WORKER_DEFAULT_PORT` and the `WORKER_DEFAULT_*` resource settings.
- **Fluentd:** Removed from deployments (`UDP_LOGGER_URL` is removed).
- **PHP SDK:** PHP SDK, PHP connectors and comparator are maintained outside this repository.

### Fixed

- **Backend:** The failed messages chart included user tasks.
- **Backend, Limiter:** Limiter message count and metrics start time.
- **Bridge:** Removing the event exchange.
- **Limiter:** Duplicated messages after long processing.

[Unreleased]: https://github.com/Orchesty/orchesty/compare/3.0.11...master
[3.0.11]: https://github.com/Orchesty/orchesty/compare/3.0.10...3.0.11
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
