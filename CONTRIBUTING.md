# Contributing

Issues and pull requests are welcome. For a new agent adapter or a change of the scoring, open an issue first.

## Development

```bash
composer install
composer test
claude plugin test integrations/claude-code   # the Claude Code plugin
composer phar                                 # builds hachibu.phar
```

- PHP 8.2 is the minimum version; CI tests every version from 8.2 to 8.6.
- Hachibu has no runtime dependency: keep it that way.
- Cover each change with a test.

## Releasing

1. Set `Application::VERSION`, the date in `CHANGELOG.md` and the PHAR URL in `README.md`.
2. Once merged, tag `main`: `git tag v0.1.0 && git push origin v0.1.0`.

The release workflow runs the tests, checks that the tag matches the version, and publishes the PHAR.

## License

Contributions are licensed under the [MIT License](LICENSE).
