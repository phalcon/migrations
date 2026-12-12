import { test } from "node:test";
import assert from "node:assert/strict";

import { DEPRECATED, PRERELEASES, SITE_DESCRIPTION, SITE_TITLE, STABLE_VERSIONS } from "./site.mjs";

test("the site is the documentation of Phalcon Migrations: 5.0 is stable, 6.0 is in development, 4.0, 3.0 and 2.2 are deprecated", () => {
  assert.equal(SITE_TITLE, "Phalcon Migrations");
  assert.match(SITE_DESCRIPTION, /MySQL, PostgreSQL and SQLite/);
  assert.deepEqual(STABLE_VERSIONS, ["5.0"]);
  assert.deepEqual(PRERELEASES, { "6.0": "in development" });
  assert.deepEqual(DEPRECATED, ["4.0", "3.0", "2.2"]);
});
