import { test } from "node:test";
import assert from "node:assert/strict";
import {
  googleAnalytics,
  iconHead,
  indexedVersions,
  llmsVersions,
  SITE_DESCRIPTION,
  SITE_TITLE,
  STABLE_VERSIONS,
  versionBanner,
  versionTag,
} from "./site.mjs";

test("the site is the documentation of Phalcon Migrations, and 5.0 is the stable version", () => {
  assert.equal(SITE_TITLE, "Phalcon Migrations");
  assert.match(SITE_DESCRIPTION, /MySQL, PostgreSQL and SQLite/);
  assert.deepEqual(STABLE_VERSIONS, ["5.0"]);
});

test("the banners name Phalcon Migrations", () => {
  assert.match(versionBanner("6.0", ["5.0"], { "6.0": "in development" }, []).content, /documentation for Phalcon Migrations <strong>6\.0<\/strong>/);
  assert.match(versionBanner("4.0", ["5.0"], {}, []).content, /documentation for Phalcon Migrations <strong>4\.0<\/strong>/);
});

test("analytics head elements carry the measurement id", () => {
  const head = googleAnalytics("G-TEST");
  assert.equal(head.length, 2);
  assert.equal(head[0].attrs.src, "https://www.googletagmanager.com/gtag/js?id=G-TEST");
  assert.match(head[1].content, /gtag\('config', 'G-TEST'\)/);
  assert.deepEqual(googleAnalytics(""), []);
});

test("the icon head elements link the copies of phalcon/assets, with the browser bar color", () => {
  // nimbus writes the SVG icon itself, from public/favicon.svg. The ICO has sizes="32x32", so that Chrome takes the
  // SVG when it can.
  assert.deepEqual(iconHead("the-color"), [
    { tag: "link", attrs: { rel: "icon", href: "/favicon.ico", sizes: "32x32" } },
    { tag: "link", attrs: { rel: "apple-touch-icon", href: "/apple-touch-icon.png" } },
    { tag: "link", attrs: { rel: "manifest", href: "/site.webmanifest" } },
    { tag: "meta", attrs: { name: "theme-color", content: "the-color" } },
  ]);
});

test("the icon head elements need a browser bar color", () => {
  assert.throws(() => iconHead(null), /--ph-dark-bg/);
});

test("stable versions have no banner; others point to the stable release", () => {
  const prereleases = { "6.0": "beta" };
  assert.equal(versionBanner("5.20", ["5.20"], prereleases), null);
  const older = versionBanner("5.19", ["5.20"], prereleases);
  assert.equal(older.type, "caution");
  assert.match(older.content, /The current stable release is <a href="\/5.20">5.20<\/a>/);
  const beta = versionBanner("6.0", ["5.20"], prereleases);
  assert.equal(beta.type, "caution");
  assert.match(beta.content, /6.0<\/strong> \(beta\)\. <a href="\/5.20">5.20<\/a> remains/);
});

test("with two stable releases, an older 5.x points to 5.20 and nothing shows on either stable", () => {
  const stable = ["6.0", "5.20"];
  assert.equal(versionBanner("6.0", stable, {}), null);
  assert.equal(versionBanner("5.20", stable, {}), null);
  assert.match(versionBanner("5.19", stable, {}).content, /<a href="\/5.20">5.20<\/a>/);
  // 4.2 is deprecated in production, so the fallback is asserted on its own.
  assert.match(versionBanner("4.2", stable, {}, []).content, /<a href="\/6.0">6.0<\/a>/);
});

test("a deprecated version has no banner of ours; nimbus shows its own", () => {
  const stable = ["5.20"];
  assert.equal(versionBanner("3.4", stable, {}, ["3.4"]), null);
  assert.match(versionBanner("3.4", stable, {}, []).content, /<a href="\/5.20">5.20<\/a>/);
});

test("picker tags: latest for the first stable, stable for the others, the pre-release tag otherwise", () => {
  const stable = ["6.0", "5.20"];
  assert.equal(versionTag("6.0", stable, {}), "latest");
  assert.equal(versionTag("5.20", stable, {}), "stable");
  assert.equal(versionTag("5.19", stable, {}), undefined);
  assert.equal(versionTag("7.0", stable, { "7.0": "alpha" }), "alpha");
});

test("llms.txt versions: the first stable version first, then the others newest first, with their tags", () => {
  const versions = ["6.0", "5.22", "5.21", "4.2", "3.4"];
  assert.deepEqual(llmsVersions(versions, ["5.22"], { "6.0": "RC" }, ["4.2", "3.4"]), [
    { version: "5.22", label: "5.22 (latest)" },
    { version: "6.0", label: "6.0 (RC)" },
    { version: "5.21", label: "5.21" },
    { version: "4.2", label: "4.2 (deprecated)" },
    { version: "3.4", label: "3.4 (deprecated)" },
  ]);
});

test("llms.txt versions: the other stable versions get the stable tag", () => {
  assert.deepEqual(llmsVersions(["6.0", "5.22", "5.21"], ["6.0", "5.22"], {}, []), [
    { version: "6.0", label: "6.0 (latest)" },
    { version: "5.22", label: "5.22 (stable)" },
    { version: "5.21", label: "5.21" },
  ]);
});

test("llms.txt versions: only the versions with an index group that is not hidden, in the order of versions", () => {
  const groups = [
    { slug: "3.4", kind: "version", hidden: false },
    { slug: "5.21", kind: "version", hidden: true },
    { slug: "5.22", kind: "version", hidden: false },
    { slug: "6.0", kind: "secondary", hidden: false },
    { slug: "guide", kind: "primary", hidden: false },
  ];
  assert.deepEqual(indexedVersions(["6.0", "5.22", "5.21", "3.4"], groups), ["5.22", "3.4"]);
});

test("llms.txt versions: a stable version with no index is not listed", () => {
  assert.deepEqual(llmsVersions(["6.0", "5.21"], ["5.22"], { "6.0": "RC" }, []), [
    { version: "6.0", label: "6.0 (RC)" },
    { version: "5.21", label: "5.21" },
  ]);
});

test("6.0 is in development and points to 5.0; 4.0, 3.0 and 2.2 are deprecated", () => {
  const banner = versionBanner("6.0");

  assert.equal(banner.type, "caution");
  assert.match(banner.content, /Phalcon Migrations <strong>6\.0<\/strong> \(in development\)/);
  assert.match(banner.content, /<a href="\/5\.0">5\.0<\/a>/);
  assert.equal(versionBanner("4.0"), null);
  assert.deepEqual(
    llmsVersions(["6.0", "5.0", "4.0", "3.0", "2.2"]).map((entry) => entry.label),
    ["5.0 (latest)", "6.0 (in development)", "4.0 (deprecated)", "3.0 (deprecated)", "2.2 (deprecated)"],
  );
});
