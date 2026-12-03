import { readFileSync } from "node:fs";
import { writeFile } from "node:fs/promises";
import type { AstroUserConfig } from "astro";
import { defineConfig } from "astro/config";
import tailwindcss from "@tailwindcss/vite";
import nimbus, { defineConfig as defineNimbusConfig } from "@cloudflare/nimbus-docs";
import { tableScroll } from "@cloudflare/nimbus-docs/markdown";
import { resolveToken } from "./src/lib/design-checks.mjs";
import { DEPRECATED, googleAnalytics, iconHead, SITE_DESCRIPTION, SITE_TITLE, STABLE_VERSION } from "./src/lib/site.mjs";
import codeTheme from "./src/styles/code-theme.json" with { type: "json" };
import { redirects, sidebars, versions } from "./src/versions.generated.mjs";

/** The type of a Shiki theme in the Astro config. A JSON import has wider types (a string, not "dark"). */
type ShikiTheme = NonNullable<NonNullable<NonNullable<AstroUserConfig["markdown"]>["shikiConfig"]>["theme"]>;

const nimbusConfig = defineNimbusConfig({
  site: "https://migrations.phalcon.io",
  title: SITE_TITLE,
  description: SITE_DESCRIPTION,
  locale: "en",
  github: "https://github.com/phalcon/migrations",
  socialImageAlt: "Phalcon Migrations documentation preview",
  // The icons of phalcon/assets (copies in public/; nimbus writes the SVG tag
  // from public/favicon.svg), with the browser bar color of the tokens, and
  // Google Analytics (an empty id disables it).
  head: [
    ...iconHead(resolveToken(readFileSync(new URL("./src/styles/tokens.css", import.meta.url), "utf8"), "--ph-dark-bg")),
    ...googleAnalytics(""),
  ] as { tag: "link" | "meta" | "script"; attrs?: Record<string, string>; content?: string }[],
  // Every published version is a `docs-<version>` collection listed in
  // `others`. The primary `docs` collection stays empty; `current` is only
  // the label for it. `deprecated` adds the deprecation banner, the sidebar
  // badge and the Pagefind `status:deprecated` facet.
  versions: {
    current: "latest",
    others: versions,
    deprecated: DEPRECATED,
  },
  // Each version route builds its own rail from src/sidebar/<version>.mjs
  // (written by hand for each version). This global config is the newest
  // version's navigation and serves nimbus's own helpers (breadcrumbs,
  // llms.txt).
  sidebar: {
    items: (sidebars as Record<string, unknown>)[versions[0]] as typeof sidebars[keyof typeof sidebars],
    scope: "full",
    defaultCollapsed: true,
  },
});

/**
 * Cloudflare Pages reads `_redirects` from the build root and serves real
 * 301s from it at the edge. Written here rather than committed to public/
 * so the stable version comes from src/lib/site.mjs and cannot go stale.
 *
 * These two routes were Cloudflare zone rules, which intercept before Pages
 * ever sees the request. Zone rules therefore win over this file: the rules
 * have to be deactivated for these lines to take effect, and this file has
 * to be deployed before they are, or /latest/* has nothing to fall back on.
 */
const cloudflareRedirects = {
  name: "cloudflare-redirects",
  hooks: {
    "astro:build:done": async ({ dir, logger }: { dir: URL; logger: { info: (message: string) => void } }) => {
      // First match wins, so the exact paths precede the wildcard. Bare
      // `/latest` needs its own line: the Cloudflare rule this replaces
      // matched `/latest/*`, which never covered it, and it 404s. `/latest/`
      // is listed too, or the wildcard sends it to `/${STABLE_VERSION}/`,
      // which is only a meta-refresh stub and costs an extra hop.
      const body = [
        `/          /${STABLE_VERSION}/introduction  301`,
        `/latest    /${STABLE_VERSION}/introduction  301`,
        `/latest/   /${STABLE_VERSION}/introduction  301`,
        `/latest/*  /${STABLE_VERSION}/:splat        301`,
      ].join("\n");

      await writeFile(new URL("_redirects", dir), `${body}\n`, "utf8");
      logger.info(`_redirects written, /latest -> /${STABLE_VERSION}`);
    },
  },
};

export default defineConfig({
  output: "static",
  // Slashless URLs. Pages still emit as `x/index.html` (the `directory`
  // build format — `file` would leak ".html" into Astro.url.pathname and
  // from there into canonicals, breadcrumbs and pagination), but every URL
  // the site hands out is extensionless and slashless.
  trailingSlash: "never",
  // The primary collection holds no documentation: the root sends readers
  // to the stable version. The root of each version goes to its
  // introduction (src/versions.generated.mjs, scripts/register-versions.mjs).
  redirects: {
    "/": `/${STABLE_VERSION}/introduction`,
    ...(redirects as Record<string, string>),
  },
  // Tailwind v4 via its Vite plugin (the integration Astro recommends for
  // Tailwind v4 — replaces the PostCSS plugin, which doesn't build under
  // Astro 7's Vite 8 bundler).
  vite: {
    plugins: [tailwindcss()],
  },
  // Code blocks use the shared code theme in both modes: src/styles/code-theme.json,
  // a copy of phalcon/css/code-theme.json in phalcon/assets. Its colors are
  // --code-<role> variables, and src/styles/globals.css gives them the syntax
  // tokens of each mode. With a theme of its own, nimbus does not set its two
  // GitHub themes.
  markdown: {
    shikiConfig: {
      theme: codeTheme as unknown as ShikiTheme,
    },
  },
  // Hover-prefetch link targets so full-page navigations feel instant without
  // a client-side router.
  prefetch: {
    prefetchAll: true,
    defaultStrategy: "hover",
  },
  integrations: [
    cloudflareRedirects,
    nimbus(nimbusConfig, {
      // Authoring rules are opt-in by design — your repo, your taste. The
      // two below are the load-bearing pair: frontmatter has to validate
      // against the content schema for the page to render properly, and
      // broken internal links are 404s for your readers. Add the others
      // (heading hierarchy, code-block language, style, etc.) when you're
      // ready to enforce them — see `nimbus-docs lint --help`.
      rules: {
        "nimbus/frontmatter-shape": "error",
        "nimbus/internal-link": "error",
      },
      // Wrap wide tables so they scroll instead of overflowing the page
      // (styled by `.nb-table-scroll` in src/styles/prose.css).
      markdown: {
        hastPlugins: [tableScroll()],
      },
    }),
  ],
});
