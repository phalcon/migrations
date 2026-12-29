import nimbus from "@cloudflare/nimbus-docs";
import { defineDocsSite, nimbusConfig, nimbusOptions } from "@phalcon/docs-kit/config";
import * as tools from "./src/lib/design-checks.mjs";
import * as values from "./src/lib/site.mjs";
import * as generated from "./src/versions.generated.mjs";

// The same file in every site on the docs kit (`docs-kit sync` writes it).
// The site makes the nimbus(...) call itself: `nimbus-docs check` reads it here.
const settings = { root: new URL("./", import.meta.url), values, generated, tools };

export default defineDocsSite(settings, nimbus(nimbusConfig(settings), nimbusOptions(settings)));
