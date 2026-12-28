# Core compatibility check

`core-compat.yml` tests the plugin against released and upcoming WordPress every week, and files an issue when something breaks.

## What runs, and when

The workflow runs every Monday at 06:17 UTC, and on demand from the Actions tab. GitHub runs both only from `stable`. It tests three versions of WordPress: the latest release, the current beta or release candidate when there is one, and the nightly build (`master`).

Each version gets two checks:

- The browser suite, with a check of the debug log for PHP errors.
- The core surface snapshot described below. It has to match only on the latest release. On the other versions it is for information.

## What it opens

It opens issues, never pull requests. A failing version gets one issue, titled `Core compat: WordPress <version>` and labeled `core-compat`. A later failing run comments on that issue only when the report has changed, and a passing run closes it.

It also runs on pull requests that change the check itself, where it files nothing.

## Core surface snapshot

The snapshot records the parts of WordPress that Disable Blog depends on, such as post type properties, REST routes, feeds, sitemaps, admin menus and dashboard widgets. It measures WordPress without the plugin and compares the result with `baseline/surface.json`. These commands need the test site to be running (`npm run env:test -- start`):

- `npm run compat:dump` prints the current surface.
- `npm run compat:check` compares it with the baseline, writes a report to `artifacts/surface-diff.md` and exits with an error on any difference.
- `npm run compat:update` overwrites the baseline with the current surface.

A new WordPress release usually changes the surface, so expect an issue after each one. When the report shows a new place where posts can appear, such as a REST route, feed or sitemap, fix the plugin first. Then run `npm run compat:update` on that release and commit the new baseline.

`npm run compat:test` runs the unit tests of the snapshot tooling. The tests of the workflow scripts run with `node --test ".github/scripts/**/*.test.ts"`.
