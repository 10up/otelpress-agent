---
name: release
description: Prepare and ship an OtelPress Agent release. Use when asked to start, continue, or finish a release or a hotfix, to open the release issue, to cut the release branch, to bump the version, or to write the changelog and credits for a version.
---

# Releasing OtelPress Agent

The checklist in the "Release instructions" section of [CONTRIBUTING.md](../../../CONTRIBUTING.md) is the process. Read it first. This skill says how to carry out each item, what to check, and where to stop and ask. Item numbers below are the checklist's.

## How a release reaches users

1. A `release/X.Y.Z` branch, cut from `develop`, carries the version bump, changelog, and credits. Its pull request is merged into `develop`.
2. `develop` is merged into `trunk` with `--no-ff` and pushed.
3. The push starts the **Build and Tag** action. It reads the version with `tests/check-versions.php`, stops if that tag exists, runs `composer install --no-dev`, commits `vendor-prefixed/` on a throwaway branch, and pushes the tag `X.Y.Z` (no `v` prefix). Neither `develop` nor `trunk` ever contains `vendor-prefixed/`.
4. Publishing a GitHub release for that tag starts the **Release Zip** action, which attaches `otelpress-agent.zip`. The install commands in the README download that file.

## Ground rules

- Ask before each of these, and treat each approval as covering only that action: commit, push, opening or merging a pull request, opening or editing the release issue, pushing `trunk`, publishing the release, and closing the milestone.
- Tick a box in the release issue only when the item is done and visible on GitHub.
- Pushing `trunk` and publishing the release cannot be taken back cleanly: a tag that people may have downloaded must not be moved. Confirm everything before item 11.
- Do not describe a security fix in the changelog, the release notes, or the release issue beyond what the maintainer approved. A fix with a published advisory goes under `### Security` with a link to the advisory.

## Before item 1

- `git fetch origin`, then confirm that `develop` is green on CI and that `origin/trunk` is an ancestor of `origin/develop` (`git merge-base --is-ancestor origin/trunk origin/develop`).
- Find the version: the open milestone, or ask. Confirm that tag does not exist (`git tag -l X.Y.Z`).
- List what is still open in the milestone (`gh issue list --milestone X.Y.Z`, `gh pr list --search "milestone:X.Y.Z"`). Ask what to do with each open item (wait for it, or punt it as in item 16).
- Open the release issue: title `[Release] X.Y.Z`, the checklist from CONTRIBUTING.md with the version numbers, the previous version, and the milestone number filled in, in the milestone of the release.

## Items 1 and 2: branch and version bump

```bash
git checkout -b release/X.Y.Z origin/develop
```

The version is in four places, plus the README:

| File | What |
| --- | --- |
| `otelpress-agent.php` | `Version:` in the header and `define( 'OPA_VERSION', ... )` |
| `otelpress-agent-loader.php` | `Version:` in the header |
| `includes/classes/Bootstrap.php` | `define( 'OPA_VERSION', ... )` |
| `README.md` | The version in the sentence above the install commands and in the download URL |

`composer check-versions` must print `X.Y.Z`. It does not check the README, so search for the previous version there (`grep -n 'releases/download' README.md`).

## Item 3: changelog

`CHANGELOG.md` follows [Keep a Changelog](https://keepachangelog.com/).

1. Build the list of pull requests in scope: everything merged into `develop` that is not in `trunk`.

   ```bash
   git log origin/trunk..origin/develop --merges --oneline | grep 'Merge pull request'
   gh pr list --state merged --base develop --search "milestone:X.Y.Z" --json number,title,author
   ```

   The two lists must agree. A pull request in one and not the other is either a squash merge or one that is missing its milestone; fix the milestone or ask.
2. Read each pull request (`gh pr view N`), not only its title, and write one line for it under `## [X.Y.Z] - YYYY-MM-DD`, in one of: `### Added`, `### Changed`, `### Deprecated`, `### Removed`, `### Fixed`, `### Security`, `### Developer`. Leave out the sections with no lines. `### Developer` is for changes that do not affect a site running the plugin: tests, CI, linting, and tooling.
3. Write each line for someone who runs the plugin: say what changed for them, not how the code changed. The line shape is:

   ```markdown
   * Description of the change. Props [@handle](https://github.com/handle) via [#12](https://github.com/10up/otelpress-agent/pull/12).
   ```

   Props go to the author of the pull request, to the people who reviewed or tested it, and to whoever reported the issue it closes. Several people or pull requests are joined with commas and "and" before the last one. Closely related pull requests can share a line, but every pull request number in scope must appear in the section.
4. Dependency updates credit `@dependabot` when it opened them. Several updates of the same package become one line, from the oldest version to the newest.
5. Keep `## [Unreleased]` and its commented template at the top. In the footer, add `[X.Y.Z]: https://github.com/10up/otelpress-agent/compare/PREVIOUS...X.Y.Z` under `[Unreleased]`.
6. Use the planned release date. While it is not known, write the year and a placeholder for the rest (`2026-XX-XX`), and replace it before the release pull request is merged (item 8).
7. Coverage check before you are done: the set of pull request numbers from step 1 equals the set linked in the new section. Report any difference instead of shipping a partial changelog.

## Item 4: credits

Everyone who got props in the new changelog section is in `CREDITS.md`, except bots. The format is `[Display Name (@handle)](https://github.com/handle)`, or `[@handle](https://github.com/handle)` when the profile has no name (`gh api users/HANDLE --jq .name`). Keep the file's order and punctuation: new names go before the final "and" entry. Maintainers also appear under Contributors.

## Items 5 to 8

- **Readme**: check that what the release changes (new constants, changed defaults, requirements) is reflected in `README.md`.
- **Security policy**: in `SECURITY.md`, the released version becomes the supported one. Every advisory published with the release gets a row in "Known Vulnerabilities".
- **New files**: compare the files added since the last release with `.gitattributes`. Anything that is not needed to run the plugin (tests, CI, tooling, and agent files) needs an `export-ignore` line. Check the result:

  ```bash
  git diff --stat --diff-filter=A origin/trunk...HEAD
  git archive --format=tar HEAD | tar -t | grep -v '^includes/'
  ```

- **Release date**: the date in the changelog heading is the day the release is published.

Then run `composer lint`, `composer test:smoke`, and `composer test:dependencies`, and ask before committing, pushing, and opening the pull request against `develop` (title `Release X.Y.Z`, in the milestone, linking the release issue).

## Items 9 to 11: merge, test, push

After the release pull request is merged and CI on `develop` is green:

```bash
git fetch origin
git checkout trunk && git pull --ff-only origin trunk
git merge --no-ff origin/develop -m "Merge branch 'develop' into trunk"
```

Test on `trunk` before pushing, as the action will build it:

```bash
composer install --no-dev
composer check-versions     # Prints X.Y.Z.
composer test:smoke
composer install            # The end-to-end tests and the linter need the development dependencies.
npm run env:start && npm run playwright:test
```

Run the end-to-end tests with and without the OpenTelemetry PHP extension (see `AGENTS.md`). If anything fails, do not push: fix it in `develop` through a pull request and merge again.

Ask, then `git push origin trunk`.

## Items 12 to 14: tag, release, and zip file

- Watch the action: `gh run watch $(gh run list --workflow build-and-tag.yml --limit 1 --json databaseId --jq '.[0].databaseId')`.
- Check the tag: `git fetch --tags && git ls-tree --name-only X.Y.Z | grep vendor-prefixed`.
- The release description is the new section of `CHANGELOG.md`, without its heading, followed by `See: https://github.com/10up/otelpress-agent/milestone/N?closed=1`. The title is `Version X.Y.Z`. Show the description and ask before publishing:

  ```bash
  gh release create X.Y.Z --verify-tag --title "Version X.Y.Z" --notes-file <file>
  ```

- Check the zip file: `gh release view X.Y.Z --json assets --jq '.assets[].name'` lists `otelpress-agent.zip`. Then run the README's install commands on a test site and load a page. The plugin must report as active, with no new entries in the debug log.

If the Build and Tag action fails, nothing was released: fix the cause in `develop`, merge into `trunk` again, and push. If the tag exists but is wrong, stop and ask.

## Items 15 and 16: milestone

Ask, then set the due date and description and close the milestone:

```bash
gh api -X PATCH repos/10up/otelpress-agent/milestones/N \
  -f state=closed -f due_on=YYYY-MM-DDT00:00:00Z \
  -f description="https://github.com/10up/otelpress-agent/releases/tag/X.Y.Z"
```

Move anything still open in it to the next milestone, creating that milestone if needed. Then tick the last boxes and ask before closing the release issue.

## Hotfix

Follow "Hotfix release instructions" in CONTRIBUTING.md. The branch is `hotfix/X.Y.Z`, cut from `trunk`, and its pull request targets `trunk`. The changelog covers only the pull requests in the hotfix. After the release, merge `trunk` back into `develop` through a pull request.
