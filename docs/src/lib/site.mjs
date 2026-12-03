/**
 * Site settings that are not part of the nimbus config schema.
 *
 * - `googleAnalytics(id)` returns the `<head>` elements for a Google
 *   Analytics 4 property; add them to `head` in astro.config.ts, or leave
 *   the id empty to disable analytics.
 * - `iconHead(themeColor)` returns the `<head>` elements of the icons of
 *   phalcon/assets (copies in public/); add them to `head` in astro.config.ts.
 * - `SITE_TITLE` and `SITE_DESCRIPTION` are the name and the description of
 *   the docs: the nimbus config, the web app manifest and its check use them.
 * - `versionBanner(version, latest)` returns the banner shown on every page
 *   of a documentation version.
 * - `versionTag(version)` returns the tag of a version in the version picker.
 * - `indexedVersions(versions, groups)` and `llmsVersions(versions)` give the
 *   versions of the root /llms.txt and their labels.
 */

/** The name of the docs (the nimbus `title`). */
export const SITE_TITLE = "Phalcon Migrations";

/** The description of the docs (the nimbus `description`). A page can have its own. */
export const SITE_DESCRIPTION =
  "Phalcon Migrations. Generate and run the database migrations of your application for MySQL, PostgreSQL and SQLite.";

/**
 * The changelog of the repository. `scripts/changelog.mjs` writes the
 * changelog page of each version from these files (paths from the root of
 * the repository, newest first), and links to them on GitHub.
 */
export const CHANGELOG = {
  repository: "https://github.com/phalcon/migrations",
  branch: "master",
  files: ["CHANGELOG.md"],
};

/** @param {string} id - A GA4 measurement id such as `G-XXXXXXXXXX`. */
export function googleAnalytics(id) {
  if (!id) return [];
  return [
    {
      tag: "script",
      attrs: { async: "true", src: `https://www.googletagmanager.com/gtag/js?id=${id}` },
    },
    {
      tag: "script",
      content:
        "window.dataLayer = window.dataLayer || [];" +
        "function gtag(){dataLayer.push(arguments);}" +
        "gtag('js', new Date());" +
        `gtag('config', '${id}');`,
    },
  ];
}

/**
 * The `<head>` elements of the icons of phalcon/assets (copies in public/): the
 * ICO, the apple-touch icon, the web app manifest and the browser bar color.
 * nimbus writes the SVG icon itself, from public/favicon.svg, before these. The
 * ICO has sizes="32x32", so that Chrome takes the SVG when it can.
 *
 * @param {string | null} themeColor - The value of --ph-dark-bg in the tokens.
 */
export function iconHead(themeColor) {
  if (!themeColor) {
    throw new Error("the tokens have no value for --ph-dark-bg");
  }

  return [
    { tag: "link", attrs: { rel: "icon", href: "/favicon.ico", sizes: "32x32" } },
    { tag: "link", attrs: { rel: "apple-touch-icon", href: "/apple-touch-icon.png" } },
    { tag: "link", attrs: { rel: "manifest", href: "/site.webmanifest" } },
    { tag: "meta", attrs: { name: "theme-color", content: themeColor } },
  ];
}

/**
 * The stable releases, newest first. It is a decision, not the newest
 * number: a pre-release (6.0 RC) is newer but not stable. Stable versions
 * show no banner; the first one is where `/` and `/latest/` lead and gets
 * the "latest" tag in the picker, the others get "stable". When 6.0 is
 * released: `["6.0", "5.0"]`, and remove it from PRERELEASES.
 */
export const STABLE_VERSIONS = ["5.0"];

/** The version that `/` and `/latest/` lead to. */
export const STABLE_VERSION = STABLE_VERSIONS[0];

/** Versions that are published but not stable yet, with their tag. */
export const PRERELEASES = { "6.0": "in development" };

/**
 * Versions that are no longer maintained. They are kept as a reference for
 * finished applications, not as documentation for active development.
 * nimbus (`versions.deprecated` in astro.config.ts) gives them the
 * deprecation banner, a sidebar badge and the Pagefind `status:deprecated`
 * facet, so `versionBanner()` adds nothing for them.
 */
export const DEPRECATED = ["4.0", "3.0", "2.2"];

/** The picker tag of a version, or undefined. */
export function versionTag(version, stable = STABLE_VERSIONS, prereleases = PRERELEASES) {
  if (version === stable[0]) return "latest";
  if (stable.includes(version)) return "stable";
  return prereleases[version];
}

/**
 * The versions that have a /<version>/llms.txt, in the order of `versions`:
 * each has a group of the kind "version" in `getIndexedTopLevel()` that is
 * not hidden ([section]/llms.txt.ts skips the hidden groups).
 *
 * @param {string[]} versions - The published versions, newest first.
 * @param {{ slug: string, kind: string, hidden: boolean }[]} groups - The groups of getIndexedTopLevel().
 * @returns {string[]}
 */
export function indexedVersions(versions, groups) {
  const indexed = new Set(groups.filter((group) => group.kind === "version" && !group.hidden).map((group) => group.slug));
  return versions.filter((version) => indexed.has(version));
}

/**
 * The versions of the root /llms.txt, in its order: the first stable
 * version, then the others in the order of `versions` (the newest first).
 * The label has the picker tag of the version, or "deprecated".
 *
 * @param {string[]} versions - The versions that have a /<version>/llms.txt, newest first.
 * @param {string[]} stable - The stable releases, newest first.
 * @param {Record<string, string>} prereleases - Pre-release tags by version.
 * @param {string[]} deprecated - The versions that are no longer maintained.
 * @returns {{ version: string, label: string }[]}
 */
export function llmsVersions(versions, stable = STABLE_VERSIONS, prereleases = PRERELEASES, deprecated = DEPRECATED) {
  const ordered = [
    ...versions.filter((version) => version === stable[0]),
    ...versions.filter((version) => version !== stable[0]),
  ];

  return ordered.map((version) => {
    const tag = deprecated.includes(version) ? "deprecated" : versionTag(version, stable, prereleases);
    return { version, label: tag ? `${version} (${tag})` : version };
  });
}

/**
 * The banner of a page of `version`, or null for a stable or a deprecated
 * version.
 *
 * An older version points to the stable release of its own major line
 * when there is one (5.19 → 5.20), otherwise to the newest stable. A
 * deprecated version gets nimbus's own deprecation banner instead, which
 * links the same page of the current version.
 *
 * @param {string} version - The version of the page, e.g. `5.20`.
 * @param {string[]} stable - The stable releases, newest first.
 * @param {Record<string, string>} prereleases - Pre-release tags by version.
 * @param {string[]} deprecated - The versions that are no longer maintained.
 * @returns {{ content: string, type: "note" | "tip" | "caution" | "danger" } | null}
 */
export function versionBanner(
  version,
  stable = STABLE_VERSIONS,
  prereleases = PRERELEASES,
  deprecated = DEPRECATED
) {
  if (stable.includes(version) || deprecated.includes(version)) return null;
  const major = version.split(".")[0];
  const target = stable.find((v) => v.split(".")[0] === major) ?? stable[0];
  // Slashless, like every other URL the site hands out; the version root
  // redirects to that version's introduction (`redirects` in astro.config.ts).
  const link = `<a href="/${target}">${target}</a>`;
  if (prereleases[version]) {
    return {
      content:
        `You are reading the documentation for Phalcon Migrations <strong>${version}</strong> (${prereleases[version]}). ` +
        `${link} remains the current stable release.`,
      type: "caution",
    };
  }
  return {
    content:
      `You are reading the documentation for Phalcon Migrations <strong>${version}</strong>. ` +
      `The current stable release is ${link}.`,
    type: "caution",
  };
}
