# Contributing

Bug reports and pull requests are welcome. For anything bigger than a small fix, please open an issue first so we can talk about it.

The [README](README.md#local-development) explains how to run Undert locally.

## Before you open a pull request

Run all tests and linters:

```bash
./vendor/bin/sail run just test
```

- The tests require 100% code coverage, so new code needs tests.
- Pint and OxFmt fix the formatting for you. Commit what they change.
- The pull request title has to follow [Conventional Commits](https://www.conventionalcommits.org), for example `feat: Add a game filter` or `fix: Keep the focused game after a reload`.

Found a security problem? Please follow the [security policy](SECURITY.md) instead of opening an issue.
