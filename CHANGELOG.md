# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0] - Unreleased

### Added

- `verifyIdToken()`: LINE verifies an ID token and returns its claims, including the user's email.
- Result classes `AccessToken`, `TokenInfo`, `IdToken` and `Profile`. Each has `toArray()`, which returns LINE's own keys.
- `Scope` enum with `Profile`, `OpenId` and `Email`. Scopes can also be plain strings.
- `authorizationUrl()` takes scopes, a nonce and extra LINE options, such as `prompt` and `bot_prompt`.
- `LineApiException` and `InvalidConfigurationException`. Both implement the `LineException` interface.
- The `scopes` and `timeout` config keys, and the `LINE_TIMEOUT` env variable.
- The `laravel-line-config` publish tag.
- Tests (Pest), static analysis (Larastan at the max level), code style checks (Pint) and a GitHub Actions workflow.

### Changed

- PHP 8.3 or higher and Laravel 12 or 13 are required.
- The client uses Laravel's HTTP client instead of Guzzle directly, so `Http::fake()` works in tests.
- `authorize()` is now `authorizationUrl(string $state, ...)`. Your app creates the state and checks it on the callback.
- `refresh_token()` is now `refreshToken()`, `verify_token()` is now `verifyToken()`, and `logout()` is now `revokeToken()`.
- Methods return objects instead of arrays.
- Failed LINE calls throw `LineApiException` instead of Guzzle exceptions.
- Config defaults are `null` instead of placeholder text. Config keys and env names are the same.
- The facade resolves the `LineManager` binding from the container.

### Removed

- The `HttpClient` class, and the `guzzlehttp/guzzle` and `laravel/helpers` dependencies.
- The `TOKEN_URL`, `PROFILE_URL`, `REFRESH_TOKEN_URL`, `VERIFY_TOKEN_URL` and `REVOKE_URL` constants of `LineService`. `AUTHORIZE_URL` stays.

### Fixed

- Config defaults are merged in `register()`, so they are ready before other providers boot.
- No error in CLI commands and queue jobs from reading `$_SERVER['REMOTE_ADDR']`.
- A missing setting throws `InvalidConfigurationException` with a clear message, instead of sending placeholder values to LINE.

### Security

- A CSRF check on the callback is now possible: your app creates the state and compares it. In 1.x the state was never returned, so it could not be checked.
- The channel secret is no longer sent in GET query strings. In 1.x, `profile()` and `verify_token()` put it in the URL.

## [1.0.0] - 2020-03-27

Initial release.

[2.0.0]: https://github.com/naingminkhant/laravel-line/compare/1.0.0...2.0.0
[1.0.0]: https://github.com/naingminkhant/laravel-line/releases/tag/1.0.0
