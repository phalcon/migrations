# The documentation site

The site of this package, built with the Phalcon docs kit
([`@phalcon/docs-kit`](https://github.com/phalcon/assets/tree/master/docs-kit)).
The kit has the components, the layouts, the styles and the scripts; this
folder has the values of the site (`src/lib/site.mjs`), the pages
(`src/content/docs-<version>/`) and the sidebars (`src/sidebar/<version>.mjs`).

The folder is not in the Composer package (`/docs export-ignore` in
`.gitattributes`, and `archive.exclude` in `composer.json`).

- Serve it locally: `docs/serve` (then http://localhost:<port of package.json>).
- Build and check it: see the guide of the kit.

The guide of the kit lists the files of a site, the `docs-kit` commands, and
how to add a version.

## The versions

The text of `master` is in the newest folder (`src/content/docs-6.0/`). A
change of behavior on `master` also changes the pages of that folder. The
folders of the released versions change only for a correction. Nothing is
shared between the versions: correct each version that has the error.

| Version | Status                         | Pages                        |
|---------|--------------------------------|------------------------------|
| 6.0     | In development (`PRERELEASES`) | 11, the text of `master`     |
| 5.0     | Stable (`STABLE_VERSIONS`)     | 11                           |
| 4.0     | Deprecated (`DEPRECATED`)      | 11                           |
| 3.0     | Deprecated                     | 1 (`introduction`)           |
| 2.2     | Deprecated                     | 1 (`introduction`, also 1.x) |

The pages of 6.0, 5.0 and 4.0 are `introduction`, `quick-start`,
`configuration`, `log`, `php-api`, `migration-files`, `migration-methods`,
`other-actions`, `cli`, `versions` and `upgrade`, and the changelog page.

## The changelog

The changelog page of each version comes from `CHANGELOG.md` at the root of
the repository. To change a page, change `CHANGELOG.md`: add an entry to its
group under `## [Unreleased]`, in the format of phalcon, cphalcon and crest:

```markdown
## [Unreleased]

### Fixed

- The description of the change [#<number>](https://github.com/phalcon/migrations/issues/<number>)
```

The groups are `### Added`, `### Changed`, `### Fixed` and `### Removed`.
Each release goes to the newest version that is not newer than the release,
`[Unreleased]` goes to the newest version, and a release that is older than
all the versions goes to the oldest version:

| Version | Releases                   |
|---------|----------------------------|
| 6.0     | `[Unreleased]`, then 6.0.x |
| 5.0     | 5.0.x                      |
| 4.0     | 4.0.x                      |
| 3.0     | 3.0.x                      |
| 2.2     | 2.x and 1.x                |

## Publish a release

When 6.0.0 is released:

1. In `src/lib/site.mjs`, set `STABLE_VERSIONS` to `["6.0", "5.0"]` and remove
   `6.0` from `PRERELEASES`.
2. If a new version starts on `master`, add it to `PRERELEASES`, and copy
   the pages and the sidebar of 6.0 with this command, from the root of the
   repository (the Node commands run in the `phalcon-docs` image):

   ```bash
   docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs pnpm exec docs-kit new-version 6.0 <next>
   ```

The first entry of `STABLE_VERSIONS` is where `/` and `/latest` lead.
