import assert from "node:assert/strict";
import { existsSync, readFileSync } from "node:fs";
import { test } from "node:test";

import { CHANGELOG } from "../src/lib/site.mjs";
import { versions } from "../src/versions.generated.mjs";
import { changelogPage, changelogPages, folderOf, releases } from "./changelog.mjs";

const ROOT = new URL("../../", import.meta.url);

const SITE = {
  name: "Phalcon Migrations",
  repository: "https://github.com/phalcon/migrations",
  branch: "master",
  files: ["CHANGELOG.md"],
};

/** The format of phalcon, cphalcon and crest. */
const FORMAT = [
  "# Changelog",
  "",
  "All notable changes are documented here. The format is based on [Keep a Changelog][keep_a_changelog].",
  "",
  "## [Unreleased]",
  "",
  "### Added",
  "",
  "- Added a dry run. [#9](https://github.com/phalcon/migrations/issues/9)",
  "",
  "## [6.0.0 RC 4](https://github.com/phalcon/phalcon/releases/tag/v6.0.0RC4) (2026-11-01)",
  "",
  "### Tools",
  "",
  "- Zephir 1.11.0",
  "",
  "### Changed",
  "",
  "### Upgrade Notes",
  "",
  "- Read the notes.",
  "",
  "## [6.0.0 alpha 1](https://github.com/phalcon/phalcon/releases/tag/v6.0.0alpha1) (2026-06-19)",
  "",
  "",
  "[keep_a_changelog]: https://keepachangelog.com/en/1.1.0/",
  "[Unreleased]: https://github.com/phalcon/crest/commits/master",
  "",
].join("\n");

/** The old format: migrations before #417, the old files of cphalcon. */
const OLD = [
  "# [Unreleased]",
  "",
  "## Added",
  "",
  "- Added a dry run ([#9](https://github.com/phalcon/migrations/issues/9))",
  "",
  "# [4.0.0](https://github.com/phalcon/cphalcon/releases/tag/v4.0.0) (2019-12-21)",
  "## Fixed",
  "- Fixed the log",
  "",
  "# 0.2.6",
  " - Added Phalcon_Cache with adapter File",
  "",
].join("\n");

/** The release names of the second-level headings of a page, in order. */
const headings = (page) => [...page.matchAll(/^## (?:\[([^\]]+)\]|([^\s(]+))/gm)].map((match) => match[1] ?? match[2]);

test("releases reads the format of phalcon, cphalcon and crest: the releases, their groups, and the link definitions", () => {
  const list = releases(FORMAT, "CHANGELOG.md");

  assert.deepEqual(list.map((release) => release.name), ["Unreleased", "6.0.0 RC 4", "6.0.0 alpha 1"]);
  assert.deepEqual(list.map((release) => release.file), ["CHANGELOG.md", "CHANGELOG.md", "CHANGELOG.md"]);
  assert.deepEqual(list[0].lines, [
    "## [Unreleased]",
    "",
    "### Added",
    "",
    "- Added a dry run. [#9](https://github.com/phalcon/migrations/issues/9)",
  ]);
  // A group with no entries ("### Changed") is not shown.
  assert.deepEqual(list[1].lines, [
    "## [6.0.0 RC 4](https://github.com/phalcon/phalcon/releases/tag/v6.0.0RC4) (2026-11-01)",
    "",
    "### Tools",
    "",
    "- Zephir 1.11.0",
    "",
    "### Upgrade Notes",
    "",
    "- Read the notes.",
  ]);
  assert.deepEqual(list[2].lines, ["## [6.0.0 alpha 1](https://github.com/phalcon/phalcon/releases/tag/v6.0.0alpha1) (2026-06-19)"]);
  assert.deepEqual(list[0].definitions, [
    "[keep_a_changelog]: https://keepachangelog.com/en/1.1.0/",
    "[Unreleased]: https://github.com/phalcon/crest/commits/master",
  ]);
});

test("releases reads the old format: a release of level 1, its groups of level 2, and a release with no brackets", () => {
  const list = releases(OLD, "resources/changelogs/CHANGELOG-4.0.md");

  assert.deepEqual(list.map((release) => release.name), ["Unreleased", "4.0.0", "0.2.6"]);
  // No link and no definition: the heading has no brackets.
  assert.deepEqual(list[0].lines, [
    "## Unreleased",
    "",
    "### Added",
    "",
    "- Added a dry run ([#9](https://github.com/phalcon/migrations/issues/9))",
  ]);
  assert.deepEqual(list[1].lines, ["## [4.0.0](https://github.com/phalcon/cphalcon/releases/tag/v4.0.0) (2019-12-21)", "### Fixed", "- Fixed the log"]);
  assert.deepEqual(list[2].lines, ["## 0.2.6", " - Added Phalcon_Cache with adapter File"]);
  assert.deepEqual(list[0].definitions, []);
});

test("releases gives level 3 to the groups of each release, also for a release of level 1 in a file of level 2 (cphalcon 5.0.1)", () => {
  const text = ["## [5.0.2](https://example.com/2) (2022-10-01)", "", "### Fixed", "", "- Fixed a", "", "# [5.0.1](https://example.com/1) (2022-09-23)", "", "### Added", "", "#### Details", "", "- Added b", ""].join("\n");
  const list = releases(text, "CHANGELOG-5.0.md");

  assert.deepEqual(list.map((release) => release.name), ["5.0.2", "5.0.1"]);
  assert.deepEqual(list[1].lines, ["## [5.0.1](https://example.com/1) (2022-09-23)", "", "### Added", "", "#### Details", "", "- Added b"]);
});

test("releases does not read a heading in a code block", () => {
  const text = ["## [1.0.0](https://example.com) (2026-01-01)", "", "```bash", "# 1.2.3 is a comment", "## Not a group", "```", ""].join("\n");
  const list = releases(text, "CHANGELOG.md");

  assert.deepEqual(list.map((release) => release.name), ["1.0.0"]);
  assert.deepEqual(list[0].lines.slice(2), ["```bash", "# 1.2.3 is a comment", "## Not a group", "```"]);
});

test("folderOf gives Unreleased to the newest folder, and a release to the newest folder that is not newer than it", () => {
  // A release older than every folder (1.x, 2.1, 0.2) goes to the oldest folder: the 2.2 page also covers 1.x.
  const folders = ["2.2", "6.0", "5.0", "4.0", "3.0"];
  const cases = {
    Unreleased: "6.0",
    "6.0.0": "6.0",
    "6.0.0 RC 4": "6.0",
    "6.0.0 alpha 1": "6.0",
    "5.0.0rc4": "5.0",
    "5.0.0": "5.0",
    "5.1.2": "5.0",
    "4.0.1": "4.0",
    "3.0.1": "3.0",
    "2.2.4": "2.2",
    "2.1.6": "2.2",
    "1.0.0": "2.2",
    "0.2.6": "2.2",
  };

  for (const [name, folder] of Object.entries(cases)) {
    assert.equal(folderOf(name, folders), folder, name);
  }

  assert.equal(folderOf("5.10.0", ["5.9", "5.10"]), "5.10");
});

test("changelogPage has the frontmatter, the link to the changelog file, the releases, and the link definitions at the end", () => {
  const page = changelogPage("6.0", releases(FORMAT, "CHANGELOG.md").slice(0, 2), SITE);

  assert.ok(page.startsWith("---\n# Generated by scripts/changelog.mjs from the changelog of the repository. Do not edit.\n"), "header");
  assert.match(page, /\ntitle: "Changelog"\ndescription: "The changes of each release of Phalcon Migrations 6\.0\."\n---\n/);
  assert.ok(
    page.includes("The source is [`CHANGELOG.md`](https://github.com/phalcon/migrations/blob/master/CHANGELOG.md) of the repository."),
    "link",
  );
  assert.deepEqual(headings(page), ["Unreleased", "6.0.0 RC 4"]);
  assert.ok(page.includes("\n## [Unreleased]\n\n### Added\n\n- Added a dry run."), "Unreleased");
  assert.ok(
    page.endsWith(
      "- Read the notes.\n\n[keep_a_changelog]: https://keepachangelog.com/en/1.1.0/\n[Unreleased]: https://github.com/phalcon/crest/commits/master\n",
    ),
    "definitions",
  );
  assert.doesNotMatch(page.slice(page.indexOf("\n---\n") + 5), /^# /m, "a first-level heading in the body");
});

test("changelogPage names each file of its releases, and has the link definitions of each file once", () => {
  const list = [...releases(FORMAT, "CHANGELOG-5.0.md").slice(1, 2), ...releases(OLD, "resources/changelogs/CHANGELOG-4.0.md").slice(1)];
  const page = changelogPage("4.0", [...list, ...releases(FORMAT, "CHANGELOG-5.0.md").slice(2)], SITE);

  assert.ok(
    page.includes(
      "The sources are [`CHANGELOG-5.0.md`](https://github.com/phalcon/migrations/blob/master/CHANGELOG-5.0.md) and [`resources/changelogs/CHANGELOG-4.0.md`](https://github.com/phalcon/migrations/blob/master/resources/changelogs/CHANGELOG-4.0.md) of the repository.",
    ),
    "sources",
  );
  assert.equal(page.split("[keep_a_changelog]: ").length, 2, "one definition");
});

test("changelogPage says so when a version has no release yet, and links to the newest file", () => {
  const page = changelogPage("6.1", [], { ...SITE, files: ["CHANGELOG-5.0.md", "resources/changelogs/CHANGELOG-4.0.md"] });

  assert.ok(page.includes("The source is [`CHANGELOG-5.0.md`](https://github.com/phalcon/migrations/blob/master/CHANGELOG-5.0.md)"), "source");
  assert.match(page, /\nThis version has no release yet\.\n$/);
});

test("the changelog of the repository has the format of phalcon, cphalcon and crest", () => {
  assert.deepEqual(CHANGELOG, { repository: "https://github.com/phalcon/migrations", branch: "master", files: ["CHANGELOG.md"] });

  const text = readFileSync(new URL("CHANGELOG.md", ROOT), "utf8");

  assert.ok(text.startsWith("# Changelog\n\nAll notable changes are documented here."), "title");
  assert.deepEqual(text.match(/^# .*$/gm), ["# Changelog"], "one first-level heading");
  assert.doesNotMatch(text, /^## (?!\[)/m, "a second-level heading that is not a release");
  assert.doesNotMatch(text, /\(\[[^\]]+\]\([^)]+\)(?:, ?\[[^\]]+\]\([^)]+\))*\):?$/m, "a reference in parentheses at the end of an entry");
  assert.match(text, /\n\[Unreleased\]: https:\/\/github\.com\/phalcon\/migrations\/commits\/master\n/);
});

test("the changelog of the repository: each release is on one page, and each version has its own releases", () => {
  for (const file of CHANGELOG.files) {
    assert.ok(existsSync(new URL(file, ROOT)), file);
  }

  const sources = CHANGELOG.files.map((file) => ({ file, text: readFileSync(new URL(file, ROOT), "utf8") }));
  const pages = changelogPages(sources, versions, { ...CHANGELOG, name: "Phalcon Migrations" });

  assert.deepEqual([...pages.keys()], versions);
  assert.deepEqual(headings(pages.get("6.0")), ["Unreleased"]);
  assert.ok(pages.get("6.0").endsWith("\n[Unreleased]: https://github.com/phalcon/migrations/commits/master\n"), "the link of Unreleased");
  assert.deepEqual(headings(pages.get("5.0")), ["5.0.0"]);
  assert.deepEqual(headings(pages.get("4.0")), ["4.0.1", "4.0.0"]);
  assert.deepEqual(headings(pages.get("3.0")), ["3.0.1", "3.0.0"]);
  assert.equal(headings(pages.get("2.2"))[0], "2.2.4");
  assert.equal(headings(pages.get("2.2")).at(-1), "1.0.0");

  const total = sources.reduce((count, source) => count + releases(source.text, source.file).length, 0);

  assert.equal(versions.flatMap((version) => headings(pages.get(version))).length, total);
});
