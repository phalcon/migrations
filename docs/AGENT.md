# The documentation site of Phalcon Migrations

Astro + [nimbus-docs](https://nimbus-docs.com), in the folder `docs/` of the repository `phalcon/migrations`. The structure is the one of the Phalcon documentation site (`phalcon/documentation`). The `nimbus-docs` package supplies the content schemas, the sidebar, TOC and breadcrumb helpers, the MDX to Markdown route, the build hooks and the `nimbus-docs` CLI. Everything in `docs/src/` belongs to this repository.

`README.md` is the description for people. This file is the description for agents.

## No tooling on the host

Each command runs in the `phalcon-docs` image (Node 26, pnpm 10). Build it with `docker build -t phalcon-docs docs/resources/docker` if it does not exist. Run the commands from the root of the repository. The container mounts the root, so that nimbus can read the git history. `TMPDIR` keeps the temporary files in `docs/.tmp/` (ignored by git); never use the system temp folder.

```bash
docs/serve                                                                                   # dev server, http://localhost:4322
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs pnpm test        # unit tests of src/lib and scripts
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs pnpm typecheck   # astro check
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs pnpm build       # dist/
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs pnpm lint:docs   # frontmatter and internal links, after a build
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs pnpm exec nimbus-docs check
```

`pnpm lint:docs` and `nimbus-docs check` read the routes of the last build (`.nimbus/routes.json`): run them after `pnpm build`, or they report the links of the old routes. Stop `docs/serve` before a build: both use the `.astro/` cache.

## One collection per version

There is no shared content. Each version is a content collection of its own, and a correction applies only to the version whose file you edit. The primary `docs` collection stays empty (one `draft: true` placeholder), so that no page has a URL with no version.

| Version | Status                        | Pages                          |
|---------|-------------------------------|--------------------------------|
| 6.0     | In development (`PRERELEASES`) | 11, the text of `master`       |
| 5.0     | Stable (`STABLE_VERSIONS`)    | 11                             |
| 4.0     | Deprecated (`DEPRECATED`)     | 11                             |
| 3.0     | Deprecated                    | 1 (`introduction`)             |
| 2.2     | Deprecated                    | 1 (`introduction`, also 1.x)   |

The pages of 6.0, 5.0 and 4.0 are: `introduction`, `quick-start`, `configuration`, `log`, `php-api`, `migration-files`, `migration-methods`, `other-actions`, `cli`, `versions`, `upgrade`. Each version also has `changelog`, which the build writes from `CHANGELOG.md` (see [The changelog pages](#the-changelog-pages)).

**The text of `master` is in the newest folder** (`src/content/docs-6.0/`). A pull request that changes a behavior of the package also changes the pages of that folder. Do not change the facts of a released version, except to correct an error.

```
docs/
├── serve                        # the dev server (port 4322)
├── resources/docker/Dockerfile  # the image phalcon-docs
├── resources/og/card.html       # the layout of the social cards
├── public/                      # the icons (copies of phalcon/assets) and assets/images/falcon.svg (the cards)
├── scripts/
│   ├── register-versions.mjs    # writes the generated files from the src/content/docs-* folders
│   ├── changelog.mjs            # writes the changelog page of each version from the changelog files (CHANGELOG in site.mjs)
│   ├── templates/*.tpl          # the templates of the routes of a version
│   ├── new-version.sh           # copies a version to a new one, then runs the register script
│   ├── update-tokens.mjs        # gets the design files of phalcon/assets
│   ├── og-cards.mjs, render-og-cards.mjs, check-og.mjs   # the social cards
│   └── check-icons.mjs          # the icon tags and files of dist/
└── src/
    ├── components.ts            # the MDX globals: a component used in .mdx must be in this list
    ├── components/              # Header (the shared nav), Footer, SiteLinks, Render, ui/<slug>/
    ├── content/
    │   ├── docs/index.mdx       # placeholder only
    │   ├── docs-<version>/*.mdx # the pages of a version
    │   ├── docs-<version>/changelog.md  # GENERATED from CHANGELOG.md (ignored by git)
    │   └── partials/            # referenced with <Render file="..." />
    ├── content.config.ts        # GENERATED
    ├── versions.generated.mjs   # GENERATED: the versions, the sidebars, the redirects /<version> -> /<version>/introduction
    ├── sidebar/<version>.mjs    # the navigation of a version, written by hand
    ├── pages/
    │   ├── <version>/[...slug].astro        # GENERATED route of a version
    │   ├── <version>/[...slug]/index.md.ts  # GENERATED Markdown copy, /<version>/<slug>/index.md
    │   ├── [section]/llms.txt.ts            # /<version>/llms.txt
    │   └── llms.txt.ts, robots.txt.ts, 404.astro, site.webmanifest.ts
    ├── layouts/                 # BaseLayout (head, fan art, AgentDirective), DocsLayout
    ├── lib/site.mjs             # SITE_TITLE, SITE_DESCRIPTION, CHANGELOG, STABLE_VERSIONS, PRERELEASES, DEPRECATED, versionBanner, llmsVersions
    └── styles/                  # globals.css, prose.css; tokens.css, code-theme.json, common.css are copies of phalcon/assets
```

**Do not edit a generated file.** `src/content.config.ts`, `src/versions.generated.mjs` and `src/pages/<version>/*` come from `scripts/register-versions.mjs` and `scripts/templates/*.tpl`. Change the script or the template, then run it again:

```bash
docker run --rm -v "$PWD":/repo -w /repo/docs -e TMPDIR=/repo/docs/.tmp phalcon-docs node scripts/register-versions.mjs
```

A test (`scripts/register-versions.test.mjs`) fails when a generated file is not the output of the script.

## The changelog pages

`scripts/changelog.mjs` writes `src/content/docs-<version>/changelog.md` from the changelog files of the repository. `CHANGELOG` in `src/lib/site.mjs` has the files (paths from the root of the repository, newest first; here only `CHANGELOG.md`), and the address and the branch of the repository for the links. The script has no value of this site, so another site (crest, phalcon, cphalcon) can copy it with no change. `pnpm build` and `pnpm dev` (so also `docs/serve`) run it first. Git ignores these files: to change a changelog page, change `CHANGELOG.md`.

`CHANGELOG.md` has the format of phalcon, cphalcon and crest: `# Changelog` and the Keep a Changelog line, a release `## [5.0.0](url) (date)` or `## [Unreleased]`, its groups `### Added`, `### Changed`, `### Fixed`, `### Removed`, an entry `- Text [#41](url)`, and the link definitions at the end. The script also reads the old format: a release `# [4.0.0](url) (date)` or `# 0.2.6`, with its groups `## Added`.

Each release goes to one version: the newest version that is not newer than the release (5.0.2 goes to 5.0). `[Unreleased]` goes to the newest version. A release that is older than all the versions goes to the oldest version, so the 2.2 page has 2.x and 1.x. A release name with a space or a suffix (`6.0.0 RC 4`, `5.0.0rc4`) goes to the version of its major and minor number. On a page, a release is a heading of level 2, and its highest group heading is of level 3. A group with no entries is not shown. The link definitions of a file are at the end of each page that has a release of that file. The tests are in `scripts/changelog.test.mjs`.

The pages are `.md` on purpose: a `<` or a `{` in `CHANGELOG.md` cannot break the build. The nimbus lint reads `.mdx` files only, so it does not read these pages.

## Writing docs

Frontmatter validates against the docs schema of nimbus. Give `title` and `description`.

```mdx
---
title: "My page"
description: "One-line summary."
---

Content. The H1 of the page comes from `title`: do not repeat it in the body.

## Section heading
```

Rules:

- **A component in `.mdx` must be PascalCase and listed in `src/components.ts`.** Registered: `Aside`, `Card`, `CardGrid`, `PackageManagers`, `Render`, `Sponsors`, `Step`, `Steps`, `TabItem`, `Tabs`.
- **`:::note`, `:::tip`, `:::caution`, `:::danger` and `:::info[NOTE]` work in `.mdx` only.**
- **Escape a bare `<`.** In MDX, `<` before an uppercase letter or a word that is not an HTML tag starts a component: write `&lt;`, or put the text in a code span or a code block.
- **Link inside the same version.** `/6.0/configuration#database-options` from a 6.0 page. A link to another version is almost always an error.
- **A link to the Phalcon framework** goes to `https://docs.phalcon.io/latest/<page>`.
- **The heading ids** are the ones of Astro (`github-slugger`): change the text of a heading and its anchor changes, which breaks the links to it. `pnpm lint:docs` finds them.
- **Keep `<AgentDirective />` in `BaseLayout.astro`.** It points agents to the Markdown copy and to `/llms.txt`.

## Doing things

| Goal                | Action                                                                                                                                                                                                                       |
|---------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Correct a page      | Edit `src/content/docs-<version>/<slug>.mdx`. Do it for each version that has the error: nothing is shared.                                                                                                                  |
| Add a page          | Create `src/content/docs-<version>/<slug>.mdx` **and** add it to `src/sidebar/<version>.mjs`. A page that no sidebar lists is built but has no link.                                                                         |
| Start a new version | `docs/scripts/new-version.sh 6.0 6.1`, then add the version to `PRERELEASES` in `src/lib/site.mjs`.                                                                                                                         |
| Release 6.0         | In `src/lib/site.mjs`, move `6.0` from `PRERELEASES` to the start of `STABLE_VERSIONS` (`["6.0", "5.0"]`). The first entry is where `/` and `/latest` lead. Stable versions show no banner; a version in `DEPRECATED` gets the deprecation banner of nimbus. |
| Upgrade nimbus      | Set the version in `package.json` and install. `pnpm exec nimbus-docs migrate --dry-run` lists the reviews since the version in `nimbus.json`. Do each one that applies, then `pnpm exec nimbus-docs migrate --yes`.          |

## Deployment

`.github/workflows/docs.yml` runs for a pull request or a push to `master` that changes `docs/`, the workflow or `CHANGELOG.md`, by hand, and every Monday at 06:00 UTC: install, get the design tools of `phalcon/assets` (`src/lib/design-checks.mjs`, `src/lib/design-refresh.mjs`, `src/lib/stars.mjs`), `scripts/update-tokens.mjs` (the design files and the icons), `test`, `typecheck`, the fan art, the sponsors, `build`, `lint:docs`, `nimbus-docs check`, the social cards, `check-og`, `check-icons`. A run on `master` that is not a pull request then publishes `dist/` as one new commit with no parent, with `--force`, to the branch `production`, which Cloudflare Pages serves (`migrations.phalcon.io`). `dist/_redirects` sends `/`, `/latest` and `/latest/*` to `STABLE_VERSIONS[0]`.

`main.yml` (the PHP tests) does not run for a push that changes only `docs/`.

## Don't

- Edit a generated file: change the register script or a template, and run it again. For a changelog page, change `CHANGELOG.md`.
- Move a page or change the text of a heading with no reason: both break the links that exist.
- Use a component in `.mdx` that is not in `src/components.ts`.
- Run a build while `docs/serve` runs.
- Type a color in `src/`: use a token (`var(--nb-…)`, `var(--ph-…)`, `var(--code-…)`). `pnpm test` fails on a typed color.
- Edit `src/styles/tokens.css`, `src/styles/code-theme.json`, `src/styles/common.css`, `src/footer.json`, `src/repositories.json`, `src/lib/design-checks.mjs`, `src/lib/design-refresh.mjs`, `src/lib/stars.mjs` or the icons in `public/`: they are copies; change them in phalcon/assets.
