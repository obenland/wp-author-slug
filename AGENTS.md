# AGENTS.md

This file provides guidance to coding agents (Claude Code, Codex, etc.) when working with code in this repository.

## What this is

WP Author Slug is a single-purpose WordPress plugin published on WordPress.org. It rewrites the author archive URL slug (`user_nicename`) to a sanitized version of the user's `display_name` instead of the login name.

The plugin itself is plain PHP loaded by WordPress — no build step, no JS/CSS pipeline. The `wp-env` + PHPUnit setup exists only for local development and CI.

Default branch is `trunk` (not `main`).

## Commands

Setup:

```bash
composer install   # PHPCS + WPCS + phpunit-polyfills
npm install        # @wordpress/env (requires Docker)
```

Local WordPress (Docker via `@wordpress/env`):

```bash
npm run start      # boot wp-env (first run downloads WP + MySQL images)
npm run stop
npm run destroy    # full reset
```

Lint:

```bash
composer lint      # PHPCS, matches CI
composer lint:fix  # PHPCBF auto-fix
```

Tests (require `npm run start` first; PHPUnit runs inside the `tests-cli` container):

```bash
npm test                    # alias for test-php (single-site)
npm run test-php            # PHPUnit single-site
npm run test-php-multisite  # PHPUnit multisite
```

To run a single test, append the PHPUnit `--filter` flag through the wp-env wrapper:

```bash
npm run test-php -- --filter test_slug_follows_display_name
```

CI runs both `wpcs.yml` (PHPCS, **`continue-on-error: true` + `cs2pr` annotations** — violations surface as PR annotations but do not block merges) and `phpunit.yml` (PHP 7.4 + 8.4 matrix against WP latest, single-site **and** multisite).

## Architecture

Three PHP files form a small inheritance chain:

- `wp-author-slug.php` — plugin bootstrap. Registers `register_activation_hook` / `register_deactivation_hook` and instantiates the singleton via `Obenland_Wp_Author_Slug::get_instance()`.
- `class-obenland-wp-author-slug.php` — plugin logic. Hooks `pre_user_nicename` and `wp_pre_insert_user_data` (base the nicename on the display name whenever a user is saved) and `admin_notices` (surfaces slug/page conflicts).
- `class-obenland-wp-plugins-v5.php` — Konstantin's reusable base class for his plugins. Provides the `hook()` helper (auto-maps WP hook names to method names by replacing `.`/`-` with `_`), donate-link plumbing, `donate_box`, and `feed_box`. Treat it as vendored utility code — changes here affect the inheritance contract, but it is rarely the right place to add plugin-specific behavior. Note the parent always loads its strings under the `obenland-wp` text domain even though the plugin's text domain is `wp-author-slug`.

Tests live in `tests/` and use the WordPress core PHPUnit harness:

- `tests/bootstrap.php` resolves `WP_TESTS_DIR` from env (set by wp-env), loads composer autoload, force-activates the plugin via `$GLOBALS['wp_tests_options']['active_plugins']`, then loads the plugin on `muplugins_loaded`.
- The `npm run test-php*` scripts execute `composer test[-multisite]` inside the wp-env `tests-cli` container with `--env-cwd=/var/www/html/wp-content/plugins/wp-author-slug`. Don't try to run `phpunit` directly on the host — it has no WP test harness.

### Activation/deactivation are bulk user mutations

`wp_author_slug_activation()` and `wp_author_slug_deactivation()` go through **every** user (on multisite, of the whole network) with `update_nicenames()`. Activation replaces nicenames that are based on the login, deactivation restores the nicename WordPress would have created from `user_login` where it is based on the display name. Everything else is kept.

- This has to work on sites with 100,000 users, within one request. WP-Cron is not an option, since events of a deactivated plugin never run. `save_nicenames()` therefore writes up to 500 users per query instead of calling `wp_update_user()`, and has to do what that would have: keep nicenames unique, clear caches, and fire `profile_update` with the same arguments. Other plugins use that action to update stored author URLs. Everything per user has to come from the cache that `cache_users()` fills, without queries of its own.
- Users that are already right are skipped, and core changes the plugin's status only after these functions return, so an interrupted run can be repeated and updates the remaining nicenames. Database errors end the request for the same reason. `profile_update` fires after a batch is written: if the request ends in between, the rest of that batch has the right nicenames but isn't announced again. That is a deliberate trade for speed, announcing each user right after writing it takes several times as long.
- Nicenames stay as they are if WordPress wouldn't accept the slug of the login, for example for a login like `...`.

### How nicenames are chosen

`Obenland_Wp_Author_Slug::wp_pre_insert_user_data()` runs for every `wp_insert_user()` and `wp_update_user()` call. It is the only core filter that has the nicename, login, and display name together. It replaces a nicename that is based on the login, or on the previous display name, and keeps everything else as chosen on purpose. There is no stored flag; `is_based_on()` compares slugs, allowing for a `-2` style suffix. A chosen slug that looks like that, such as `jane-2024` for the login `jane`, counts as automatic.

- `is_replaceable()` holds the rules for both single saves and activation. `get_display_name_nicename()` feeds it what core would make of the stored nicename, so activating the plugin decides the same as saving each user. Keep it that way: change the rules there, not in either caller.
- Core validates the nicename and makes it unique **before** this filter runs, so the plugin has to return a valid (`get_slug()`) and unique (`get_unique_slug()`) one itself.
- Core runs stored nicenames through `sanitize_user( …, true )` on each update, which strips percent-encoded characters. Slugs must survive that, or the user can't be saved anymore. `pre_user_nicename()` returns a stand-in for nicenames that end up empty, so users with a nicename from version 6 or earlier can be saved and get a new slug.
- If the display name has no usable characters, the slug is `author-` plus a hash of the display name. Never fall back to the login.
- If the display name is the login, so is the slug. Otherwise check for the login first: `jane-1985` can be a login as well as a numbered slug for “Jane”.

### Conflicts with pages

`get_conflicts()` compares the current page and author URLs each time the notice may be shown; nothing is stored. With the default `/author/` base, only children of a page called `author` can conflict. The notice is limited to the Dashboard, Plugins, Users, and Pages screens, to people with the `edit_users` capability. The `wp_author_slug_conflicts` option is a leftover from version 6 and only gets deleted.

## Release / deploy flow

This repo is the source of truth; WordPress.org's SVN is a publish target driven by GitHub Actions:

- **Push any tag** → `.github/workflows/deploy.yml` runs `10up/action-wordpress-plugin-deploy` (publishes to wp.org SVN) **and** `.github/workflows/release.yml` creates a GitHub Release with an auto-generated changelog from `.github/changelog_configuration.json`. Both workflows trigger on `*`.
- **Push to `trunk`** → `.github/workflows/push-asset-readme-update.yml` syncs `readme.txt` and `.wordpress-org/` assets to SVN without cutting a release.
- **Weekly cron (Mon 09:00 UTC)** → `.github/workflows/update-tested-up-to.yml` bumps `Tested up to:` in `readme.txt` to the latest WP major.minor. The workflow first runs a `validate` job (single-site + multisite PHPUnit against latest WP) and only then opens a PR, auto-merges it, and re-syncs to SVN. The merge step branches on `mergeStateStatus` (immediate squash for CLEAN/UNSTABLE, `--auto` for BLOCKED/BEHIND) and refreshes the workspace from merged trunk before the SVN sync — preserve this ordering when editing.

**Cutting a release:**
1. Bump `Version:` in `wp-author-slug.php` and `Stable tag:` in `readme.txt` to the same bare integer (e.g. `6`).
2. Add a `= 6 =` block to the `== Changelog ==` section of `readme.txt`.
3. Tag the commit with the bare integer (`git tag 6 && git push origin 6`). Existing tags are bare integers — match that scheme so `Stable tag` and the git tag align.

`.distignore` controls what `10up/action-wordpress-plugin-deploy` excludes from the SVN checkout. Anything dev-only (build configs, tests, CI, `vendor/`, `node_modules/`, `.wp-env.json`) belongs there.

## Conventions

- WordPress Coding Standards (enforced by CI, but non-blocking — see Commands). PHP `^7.4|^8.0`; composer pins `platform.php: 7.4` so dev installs stay compatible with the floor.
- Docblocks on every class/method/property with aligned `@since`/`@access`/`@param`/`@return` — the existing files use dated `@since` tags (e.g. `1.1 - 03.04.2011`); follow that style when adding new methods.
- Translatable strings in plugin code use the `wp-author-slug` text domain; strings in `class-obenland-wp-plugins-v5.php` use `obenland-wp` (do not "fix" this — it's intentional shared-base behavior).
- The `lang/` directory ships compiled translations (currently `de_DE`); WordPress.org translate handles the rest, so do not regenerate POT files here.
