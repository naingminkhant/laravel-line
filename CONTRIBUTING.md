# Contributing

Thank you for your help. Here is how to contribute to Laravel LINE.

## Before you start

For a big change, open an issue first. This way we can agree on the idea before you spend time on the code. Small fixes can go straight to a pull request.

## Setup

1. Fork the repository on GitHub.
2. Clone your fork.
3. Install the dependencies:

```bash
composer install
```

## Before you open a pull request

Run these commands. All of them must pass:

```bash
composer test
composer analyse
composer format
```

- `composer test` runs the tests.
- `composer analyse` runs PHPStan (Larastan) at the max level.
- `composer format` fixes the code style with Pint. The style is enforced: CI runs `vendor/bin/pint --test`.

CI runs the tests on the supported PHP and Laravel versions.

## Pull requests

- Add or update tests for your change.
- Add a line to [CHANGELOG.md](CHANGELOG.md) under the next version.
- Keep one topic in each pull request.

## Versions

The project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
