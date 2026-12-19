# Contributing

Contributions are **welcome** and will be fully **credited**.

We accept contributions via Pull Requests on [Github](https://github.com/tomaj/nette-api).


## Pull Requests

- **[PSR-12 Coding Standard](https://www.php-fig.org/psr/psr-12/)** - `composer cs` checks `src/` with PHP_CodeSniffer.

- **Add tests!** - Your patch won't be accepted if it doesn't have tests.

- **Document any change in behaviour** - Update `README.md` and the documentation in `docs/`, in English and in Slovak (`docs/sk/`). `npm run check` in `docs/` fails when a Slovak page is missing.

- **Add a CHANGELOG entry** - Put it under Unreleased in `CHANGELOG.md`.

- **Add an UPGRADE entry** - If users must change their code or configuration, describe the change in `UPGRADE-4.0.md`.

- **Consider our release cycle** - We try to follow [SemVer v2.0.0](http://semver.org/). Randomly breaking public APIs is not an option.

- **Create feature branches** - Don't ask us to pull from your master branch.

- **One pull request per feature** - If you want to do more than one thing, send multiple pull requests.

- **Send coherent history** - Make sure each individual commit in your pull request is meaningful. If you had to make multiple intermediate commits while developing, please [squash them](http://www.git-scm.com/book/en/v2/Git-Tools-Rewriting-History#Changing-Multiple-Commit-Messages) before submitting.


## Checks

A pull request must pass the checks CI runs on it:

| Check | Command |
|-------|---------|
| PSR-12 coding style (`src/`) | `composer cs` |
| PHPStan, level max (`src/`) | `composer phpstan` |
| Rector, dry run (`src/`, `tests/`) | `composer rector` |
| PHPUnit (PHP 8.4 to 8.6, and lowest dependencies) | `composer test` |

Infection (mutation testing) is not one of the routine checks, and a change does not need it to pass CI. Run it only when a maintainer asks for it, or when a change seems to need it and a maintainer confirms. The manually started `Infection` workflow in GitHub Actions runs it for a branch of your choice: `changed-lines` mutates only the lines changed against a base branch and needs 100% mutation score on them (`--min-msi=100 --min-covered-msi=100`), while `full` mutates all of `src/` and sets no minimum score. Locally, run the changed-lines check after `git fetch origin master`:

``` bash
$ vendor/bin/infection --git-diff-lines --git-diff-base=origin/master --min-msi=100 --min-covered-msi=100 --ignore-msi-with-no-mutations
```

Infection uses PCOV for coverage, so install PCOV and enable it (`pcov.enabled=1`); Xdebug is not needed. The CORS header tests read `xdebug_get_headers()` and are skipped without Xdebug, so mutants they would kill can survive under PCOV. Before you add a test for a surviving mutant in CORS code, check that the CORS tests ran. Keep a memory limit in your `php.ini`, `memory_limit=1G`, because some mutants loop forever and keep taking memory, and a test process can outlive the timeout that stops its PHPUnit run; `-d memory_limit` does not reach the test processes. The Redis tests are skipped without a Redis server, so mutants they would kill are only caught when Redis runs locally (`ext-redis` or `predis` and a server on port 6379).

For the documentation, run `php docs/scripts/check-neon.php` in the repository root after `composer install`, then `npm run check`, `npm run docs:build` and `npm run docs:links` in `docs/`. The neon check parses every neon and YAML code block in `docs/` and every `.neon` file in `examples/`, and fails on one that does not parse, such as one with a duplicated key, or that is indented with spaces; the npm scripts do not parse them. CI parses the snippets, builds the site and checks its links. The examples in `examples/` run their own `e2e.sh` checks.


## Running Tests

``` bash
$ composer test
```

Coverage reports (`build/logs/clover.xml`, `build/coverage/`) are opt-in and need Xdebug:

``` bash
$ composer coverage
```


## Releasing

Releases follow [SemVer](http://semver.org/). Versions are plain numbers without a `v` prefix, such as `3.7.0`.

1. Collect the changes under `## [Unreleased]` in `CHANGELOG.md`, using the headings `### Added`, `### Changed`, `### Deprecated`, `### Removed`, `### Fixed` and `### Security`.
2. To release, rename the Unreleased heading to `## [X.Y.Z] - YYYY-MM-DD` (the release date), put a new empty `## [Unreleased][unreleased]` heading above it, add the link `[X.Y.Z]: https://github.com/tomaj/nette-api/compare/PREVIOUS...X.Y.Z` directly under `[unreleased]` at the top of the links, and point `[unreleased]` at `X.Y.Z...HEAD`.
3. Preview the release notes with `.github/scripts/release-notes.sh X.Y.Z`. It prints the section without its heading and fails when the section is missing or empty.
4. Commit the changelog and tag that commit with `X.Y.Z`. Push the tag.
5. The `Release` workflow (`.github/workflows/release.yml`) runs when a version tag is pushed from a commit that contains it, which GitHub takes from the tagged commit. It creates a GitHub release titled `X.Y.Z` with the notes from the section, and fails if the section is missing, so add the section before tagging. The release with the highest version is marked as the latest release; releases of older lines, such as a 3.x patch after 4.0.0, are not.
6. Patch releases of 3.x are made on the `3.x` branch, which does not have the workflow or the script. Create their release by hand: copy the version's section from that branch's `CHANGELOG.md` without its heading into `FILE`, then run `gh release create X.Y.Z --verify-tag --notes-file FILE`, adding `--latest` while the 3.x version is the highest release and `--latest=false` once 4.0.0 is released.


**Happy coding**!
