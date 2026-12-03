# The documentation site of Phalcon Migrations

The source of [migrations.phalcon.io](https://migrations.phalcon.io). The site is an [Astro](https://astro.build) project with [nimbus-docs](https://nimbus-docs.com), with the structure of the [Phalcon documentation](https://github.com/phalcon/documentation) site. `AGENT.md` has the same information for agents.

The folder is not in the Composer package (`/docs export-ignore` in `.gitattributes`, and `archive.exclude` in `composer.json`).

## How it is built

Each version of the documentation is a content collection of its own:

| Path                                                  | Purpose                                                                      |
|-------------------------------------------------------|------------------------------------------------------------------------------|
| `src/content/docs-<version>/`                         | The pages of a version (MDX)                                                 |
| `src/content/docs-<version>/changelog.md`             | The changelog page of a version (generated from `CHANGELOG.md`, ignored)     |
| `src/sidebar/<version>.mjs`                           | The navigation of a version                                                  |
| `src/pages/<version>/`                                | The routes of a version (generated, do not edit)                             |
| `src/versions.generated.mjs`, `src/content.config.ts` | The registry of the versions (generated, do not edit)                        |
| `src/lib/site.mjs`                                    | The stable, pre-release and deprecated versions, and the site name           |
| `src/components/`, `src/components.ts`                | The Astro components. `components.ts` makes a component usable in MDX        |
| `src/styles/`                                         | The stylesheets                                                              |
| `scripts/`                                            | The register script, `new-version.sh`, the social cards, the checks          |

The text of `master` is in the newest folder (`src/content/docs-6.0/`). A change of behavior on `master` also changes the pages of that folder. The folders of the released versions change only for a correction.

| Version | Status         |
|---------|----------------|
| 6.0     | In development |
| 5.0     | Stable         |
| 4.0     | Deprecated     |
| 3.0     | Deprecated     |
| 2.2     | Deprecated     |

The page of 2.2 also covers the versions 1.x.

All the tools run in Docker. Nothing must be installed on the host.

## Local preview

```bash
docs/serve            # http://localhost:4322 (builds the image and installs on the first run)
docs/serve 4400       # another port
docs/serve --build    # builds the image again first
```

The documentation and the blog use port 4321, so this site uses 4322. Stop the preview before a build: both use the `.astro/` cache.

## Build, lint, test

Run these commands from the root of the repository:

```bash
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs pnpm test
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs pnpm typecheck
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs pnpm build
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs pnpm lint:docs
```

`pnpm lint:docs` checks the links against the routes of the last build, so run it after `pnpm build`. The temporary files of Node stay in `docs/.tmp/` (ignored by git).

## Start a new version

```bash
docs/scripts/new-version.sh 6.0 6.1
```

The script copies the pages and the sidebar of `6.0`, changes the links to `/6.1/`, and writes the generated files (`scripts/register-versions.mjs`). Then edit `src/content/docs-6.1/`, and add the version to `PRERELEASES` or `STABLE_VERSIONS` in `src/lib/site.mjs`.

After you add or remove a version folder by hand, run the register script again:

```bash
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs node scripts/register-versions.mjs
```

A test compares the generated files with the output of the script.

## The changelog pages

Each version has a changelog page with its releases from `CHANGELOG.md` at the root of the repository. The build and the local preview write the pages (`scripts/changelog.mjs`), and git ignores them. To change a page, change `CHANGELOG.md`. The files and the address of the repository come from `CHANGELOG` in `src/lib/site.mjs`.

`CHANGELOG.md` has the format of phalcon, cphalcon and crest. Add an entry to its group under `## [Unreleased]`:

```markdown
## [Unreleased]

### Fixed

- The description of the change [#<number>](https://github.com/phalcon/migrations/issues/<number>)
```

The groups are `### Added`, `### Changed`, `### Fixed` and `### Removed`.

| Version | Releases                   |
|---------|----------------------------|
| 6.0     | `[Unreleased]`, then 6.0.x |
| 5.0     | 5.0.x                      |
| 4.0     | 4.0.x                      |
| 3.0     | 3.0.x                      |
| 2.2     | 2.x and 1.x                |

A new version gets the releases that are not older than it, and `[Unreleased]` goes to the newest version.

## Publish a release

When 6.0.0 is released:

1. In `src/lib/site.mjs`, set `STABLE_VERSIONS` to `["6.0", "5.0"]` and remove `6.0` from `PRERELEASES`.
2. If a new version starts on `master`, run `docs/scripts/new-version.sh 6.0 <next>`, and add the new version to `PRERELEASES`.

The first entry of `STABLE_VERSIONS` is where `/` and `/latest` lead. A version in `DEPRECATED` gets the deprecation banner.

## Deployment

`.github/workflows/docs.yml` builds the site for each pull request and each push to `master` that changes `docs/` or `CHANGELOG.md`, by hand, and every Monday at 06:00 UTC. A run on `master` that is not a pull request publishes `dist/` to the branch `production`, which Cloudflare Pages serves. Each publish is one new commit with no parent, so the history of `production` does not grow. The build writes `dist/_redirects`: `/`, `/latest` and `/latest/*` go to the first entry of `STABLE_VERSIONS`.

## The copies of phalcon/assets

The colors, the fonts, the code theme, the shared nav and footer, the icons and the design tools come from [phalcon/assets](https://github.com/phalcon/assets), as on the other Phalcon sites. These files are copies: `src/styles/tokens.css`, `src/styles/code-theme.json`, `src/styles/common.css`, `src/footer.json`, `src/repositories.json`, `src/lib/design-checks.mjs`, `src/lib/design-refresh.mjs`, `src/lib/stars.mjs` and the icons in `public/`. Each run of the workflow gets them again. When a download fails, or a file is not correct, the run keeps the committed copy and shows a warning. Change these files in phalcon/assets, not here.

To get the new files for a local preview:

```bash
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs node scripts/update-tokens.mjs
```

The fan art (`src/fanart.html`) and the sponsors (`src/sponsors.json`) are empty in the repository on purpose. The workflow downloads them before the build.

## Social cards

Each page has a social card: one card for each page name, the same for every version, at `/og/<slug>.png`, and the site card at `/og.png`. The workflow renders them after the build in the Puppeteer image. Locally, after a build, from `docs/`:

```bash
docker run --rm --shm-size=2g -u "$(id -u):$(id -g)" -e HOME=/docs/node_modules/.cache/og \
    -e TMPDIR=/docs/node_modules/.cache/og -e PUPPETEER_CACHE_DIR=/home/pptruser/.cache/puppeteer \
    -v "$PWD":/docs -w /docs ghcr.io/puppeteer/puppeteer:25.12.0 node scripts/render-og-cards.mjs
```

Then, from the root of the repository:

```bash
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs node scripts/check-og.mjs
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs node scripts/check-icons.mjs
```
