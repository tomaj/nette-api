# Contributing

Contributions are **welcome** and will be fully **credited**.

We accept contributions via Pull Requests on [Github](https://github.com/tomaj/nette-api).


## Pull Requests

- **[PSR-2 Coding Standard](https://github.com/php-fig/fig-standards/blob/master/accepted/PSR-2-coding-style-guide.md)** - The easiest way to apply the conventions is to install [PHP Code Sniffer](http://pear.php.net/package/PHP_CodeSniffer).

- **Add tests!** - Your patch won't be accepted if it doesn't have tests.

- **Document any change in behaviour** - Make sure the `README.md` and any other relevant documentation are kept up-to-date.

- **Consider our release cycle** - We try to follow [SemVer v2.0.0](http://semver.org/). Randomly breaking public APIs is not an option.

- **Create feature branches** - Don't ask us to pull from your master branch.

- **One pull request per feature** - If you want to do more than one thing, send multiple pull requests.

- **Send coherent history** - Make sure each individual commit in your pull request is meaningful. If you had to make multiple intermediate commits while developing, please [squash them](http://www.git-scm.com/book/en/v2/Git-Tools-Rewriting-History#Changing-Multiple-Commit-Messages) before submitting.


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
