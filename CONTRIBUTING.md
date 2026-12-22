# Working on StoryEngine

The repository root **is** the WordPress plugin directory. Do not initialise Git in a parent containing a development site, exported stories, local uploads or test credentials. Use synthetic fixtures only.

## Local checks

Use Node.js 20+ and PHP CLI (7.4 or newer). No Composer or npm install is needed. Set `RSE_PHP` to the executable path for the check runner if PHP is not on PATH.

```sh
node scripts/check.cjs
php scripts/package.php
```

The first command checks PHP and JavaScript syntax, release metadata and each standalone smoke test. The second requires PHP's ZIP extension, validates the runtime file set and verifies the resulting archive entry by entry. Pick up `dist/refresh-storyengine-<version>.zip`; GitHub's generic source archive is not the release package.

## Before handing off a build

1. Keep plugin header, `RSE_VERSION`, README and changelog in sync. Update the capability and data-flow notes if changing a service.
2. Run both commands. Install the ZIP on a disposable site. Test local Gutenberg composition first without API keys. Use [the acceptance checklist](tests/acceptance-checklist.md) before enabling a new feature on production.
3. On a configured staging site, compare library and stock previews of the same synthetic article. Test stock outages, account permissions, credits, reduced motion, responsive layouts, save/reopen and a linked shortcode story. A successful offline test does not prove a provider account is configured.
4. GitHub Actions runs checks on PHP 7.4 and 8.3. Only pushes to `main` attach the install ZIP from the PHP 8.3 job. Download and unpack the Actions artifact wrapper before uploading the plugin ZIP. The workflow has read-only repository permissions and does not tag, publish, push or deploy anything.

## Code map

- `includes/AI/ReadingPlan.php`: source-anchored Gutenberg decisions; `includes/Media/CinematicLibrary.php`: candidate pools and approvals.
- `assets/js/gutenberg-block.js`: author controls; `edition.js`: ordinary core blocks; `cinema.js`: optional motion and chapter navigation.
- `includes/AI/StoryPlanner.php`, `includes/Renderer/` and `includes/Integrations/`: reusable stories and placement.
- `includes/REST/Routes.php`: capabilities, rate limits and requests. Keep provider credentials and raw model responses out of the editor.

## Public changes

Keep changes focused. Include the check results and, for visual work, desktop and phone captures using [the fictional demo](docs/demo/README.md). Use a clean local installation. Never post site addresses, real articles, admin screenshots with identifying details, provider responses or local configuration. Inspect the staged diff and metadata before pushing. Report sensitive problems privately as described in [SECURITY.md](SECURITY.md).

Documentation media is explicitly allowlisted. Keep it outside the runtime ZIP. If changing the cinematic reader, open `docs/demo/index.html` from a checkout and check that the screenshots and recording still represent the reader. The demo uses the same CSS and JavaScript shipped with the plugin.
