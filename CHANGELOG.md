# Changelog

All notable changes to this project will be documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.4.0 (unreleased)

- Use the External API v1 routes under `/api/external/v1`. Requires a server exposing that prefix.
- Warn in the Laravel log when the server announces API deprecation or retirement.

## [Unreleased]

## [0.3.0] - 2026-10-11

### Added

- Fluent `CallScript` and `CallStep` builders for one-off IVR conversations with keypad and spoken answers.
- `SimplyConnect::call()` for scripted or flow-based calls, with local scheduling and deterministic request IDs.
- `CallMessage` for Laravel Notifications, so the Simply Connect channel can queue calls as well as SMS.
- `SimplyConnect::callDetails()` with `reached()`, `answerAt()` and `steps()` to read how a call went.
- `default_call_endpoint` configuration and call details in the package fake.

### Changed

- `OutgoingCall` accepts either a published flow version or a script.

## [0.2.0] - 2026-09-27

### Added

- Optional Telescope-style developer panel with local access and a production authorization gate.
- Message listing, call-queue discovery, queue inspection and outgoing-call creation APIs.
- Call-queue support in the package fake and expressive call assertions.

### Changed

- `simply-connect:install` now publishes configuration and an application authorization provider.

## [0.1.1] - 2026-09-25

### Changed

- Laravel 10 support, including dedicated lowest- and highest-dependency CI jobs.
- Explicit Guzzle dependency required by Laravel's HTTP client on Laravel 10.

## [0.1.0] - 2026-09-09

### Added

- Initial Laravel client for sending idempotent SMS messages.
- Laravel notification channel, named endpoints, typed responses and exceptions.
- Test fake, endpoint discovery and message delivery-status lookup.

[Unreleased]: https://github.com/karlos1998/simply-connect-laravel/compare/v0.2.0...HEAD
[0.2.0]: https://github.com/karlos1998/simply-connect-laravel/compare/v0.1.1...v0.2.0
[0.1.1]: https://github.com/karlos1998/simply-connect-laravel/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/karlos1998/simply-connect-laravel/releases/tag/v0.1.0
