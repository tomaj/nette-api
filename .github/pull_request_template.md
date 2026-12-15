## What changes and why

<!-- A short description. Link the issue it closes, for example: Closes #123 -->

## Checklist

- [ ] Tests cover the change (`composer test`). A bug fix has a test that fails without the fix.
- [ ] Documentation is updated in English (`docs/`) and in Slovak (`docs/sk/`), if behaviour changes.
- [ ] `CHANGELOG.md` has an entry under Unreleased.
- [ ] `UPGRADE-4.0.md` has an entry, if users must change their code or configuration.
- [ ] `composer cs`, `composer phpstan`, `composer rector` and `composer test` pass locally.
- [ ] Mutation testing reports 100% on the changed lines, the rule CI applies (see `CONTRIBUTING.md`).
