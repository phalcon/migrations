# The documentation site: notes for agents

- The site is built with the Phalcon docs kit (`@phalcon/docs-kit`, a folder of
  phalcon/assets). Read its README before a change: it lists the files of a
  site and the `docs-kit` commands.
- Change only the values (`src/lib/site.mjs`), the pages
  (`src/content/docs-<version>/`) and the sidebars (`src/sidebar/<version>.mjs`).
  A change of a component, a layout, a style or a script belongs in the kit.
- Do not edit the generated files (`src/components.ts`, `src/content.config.ts`,
  `src/versions.generated.mjs`, `src/pages/`, the changelog pages): git ignores
  them, and `docs-kit register` and `docs-kit changelog` write them.
- Do not edit the synced files (`astro.config.ts`, `tsconfig.json`,
  `pnpm-workspace.yaml`, `nimbus.json`, `serve`): `docs-kit sync` writes them.
- No tools on the host: the Node commands run in the `phalcon-docs` image, with
  `TMPDIR` in a folder of the repository.
- Write the pages with these rules:
  - Give each page a `title` and a `description` in its frontmatter. The
    layout writes the `title` as the H1 of the page, so the body has no H1. The
    `description` is the description of the page for search engines and link
    previews.
  - Use only the MDX components of the kit, with no import: `Aside`, `Card`,
    `CardGrid`, `PackageManagers`, `Render`, `Sponsors`, `Step`, `Steps`,
    `TabItem` and `Tabs`.
  - Escape a bare `<` in MDX: `<` before an uppercase letter or a word that is
    not an HTML tag starts a component. Write `&lt;`, or put the text in a code
    span or a code block.
  - Add a new page to its sidebar too: a page that no sidebar lists is built,
    but has no link.
  - The heading ids come from `github-slugger`: a new heading text changes its
    anchor and breaks the links to it. `pnpm lint:docs` does not check anchors:
    before you change a heading, search the pages for `#<old-id>`.
  - A link stays in its version (`/<version>/<page>`). From the other sites, a
    link to the documentation of the Phalcon framework goes to
    `https://docs.phalcon.io/latest/<page>`.
- The text of `master` is in the newest folder (`src/content/docs-6.0/`): a
  pull request that changes a behavior of the package also changes the pages
  of that folder. Do not change the facts of a released version, except to
  correct an error. Nothing is shared between the versions: correct each
  version that has the error.
- The versions: 6.0 in development (`PRERELEASES`, the text of `master`), 5.0
  stable (`STABLE_VERSIONS`), 4.0, 3.0 and 2.2 deprecated (`DEPRECATED`; the
  2.2 page also covers 1.x). Link inside the same version
  (`/6.0/configuration#database-options` from a 6.0 page).
- The changelog pages come from `CHANGELOG.md` at the root of the repository:
  add an entry under `## [Unreleased]`, in its group (`### Added`,
  `### Changed`, `### Fixed`, `### Removed`), as
  `- Text [#<number>](<the address of the issue>)`. `[Unreleased]` goes to 6.0;
  each release goes to the newest version that is not newer than it, so the
  2.2 page has 2.x and 1.x.
