#!/usr/bin/env node

/**
 * Usage:
 *   node ./tests/bin/set-core-version.js 7.1
 *   node ./tests/bin/set-core-version.js https://wordpress.org/wordpress-7.1.zip
 *   node ./tests/bin/set-core-version.js latest
 *
 * "latest" goes back to the version pinned in .wp-env.test.json.
 */

const fs = require("fs");
const { exit } = require("process");

const path = `${process.cwd()}/.wp-env.test.override.json`;

let config = fs.existsSync(path) ? require(path) : {};

const args = process.argv.slice(2);

if (args.length == 0) exit(0);

const value = args[0].trim();

if (value === "") {
  console.error("Core version is empty. Pass a version, a ref, an https:// zip URL, or latest.");
  exit(1);
}

if (value == "latest") {
  if (fs.existsSync(path)) {
    fs.unlinkSync(path);
  }
  exit(0);
}

if (/^http:\/\//i.test(value)) {
  console.error("Core zip URLs must use https://, got: " + value);
  exit(1);
}

if (/^https:\/\//i.test(value)) {
  config.core = value.replace(/^https:\/\//i, "https://");
} else if (value.match(/^WordPress\/WordPress\#/)) {
  config.core = value;
} else {
  config.core = "WordPress/WordPress#" + value;
}

try {
  fs.writeFileSync(path, JSON.stringify(config));
} catch (err) {
  // Without the exit code, CI would test the pinned version instead of the
  // requested one.
  console.error(err);
  exit(1);
}
