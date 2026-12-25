# AGENTS.md

This file provides guidance to coding agents working in this repository.

## What this is

WP Author Slug is a single-purpose WordPress plugin published on WordPress.org. It rewrites the author archive URL slug (`user_nicename`) to a sanitized version of the user’s `display_name` instead of the login name.

The plugin is plain PHP without a build step. The default branch is `trunk`.

## Commands

You need Docker, Composer and the Node version from `.nvmrc`.

```bash
# One-time setup
composer install
npm ci

# PHPUnit, on its own site from .wp-env.tests.json (port 8889)
npm run start:tests
npm run test-php
npm run test-php-multisite

# Both with coverage. Fails if they leave out a line of the plugin
npm run start:tests -- --xdebug=coverage
npm run test-php-coverage

# Development site with the plugin active (port 8888), and Playwright tests on it
npm run start
npm run test-e2e

# The same with a network (port 8890)
npm run start:multisite
npm run test-e2e-multisite

# WordPress Coding Standards, as in CI
vendor/bin/phpcs --standard=WordPress --extensions=php --ignore="node_modules,vendor" .
```

`composer lint` and `composer lint:fix` fail without these arguments, because there is no ruleset file.

To run a single test, call PHPUnit directly. `npm run test-php -- --filter …` ignores the filter and runs everything:

```bash
npx wp-env run cli --config .wp-env.tests.json \
  --env-cwd=/var/www/html/wp-content/plugins/wp-author-slug \
  ./vendor/bin/phpunit -c phpunit.xml --filter test_slug_follows_display_name
```

CI runs PHPUnit on PHP 7.4 and 8.4 against the latest WordPress, single-site and multisite. Both jobs, the Playwright tests and PHPCS, which runs on every push, are required on `trunk`. `phpunit-coverage.yml` runs on every pull request as well. Don’t add `paths:` filters under `pull_request`: a required check that never reports blocks the PR.

## Architecture

The plugin has two PHP files:

- `wp-author-slug.php` — plugin bootstrap. Registers `register_activation_hook` / `register_deactivation_hook` and instantiates the singleton via `Obenland_Wp_Author_Slug::get_instance()`.
- `class-obenland-wp-author-slug.php` — plugin logic. Hooks `pre_user_nicename` and `wp_pre_insert_user_data` (base the nicename on the display name whenever a user is saved), `admin_notices` (surfaces slug/page conflicts), and `plugin_row_meta` (the donate link).

Tests live in `tests/`. `tests/bootstrap.php` loads the plugin on `muplugins_loaded`; the WordPress test suite comes from the wp-env container, so PHPUnit doesn’t run on the host. The bootstrap also measures the lines that run while the plugin loads, which PHPUnit leaves out.

Each feature has a Playwright test in `tests/e2e/`; add one with every new feature. `specs/` runs on the development site, `multisite/` on the network. The helpers in `tests/e2e/utils.js` replace **all** users other than `admin`, so each test that needs users starts with `setUsers()`, and tests of the same site can’t run at the same time. The two sites can, but only once both have started: Chrome drops requests while Docker sets up another site.

### Activation/deactivation are bulk user mutations

`wp_author_slug_activation()` and `wp_author_slug_deactivation()` go through **every** user (on multisite, of the whole network) with `update_nicenames()`. Activation replaces nicenames that are based on the login, deactivation restores the nicename WordPress would have created from `user_login` where it is based on the display name. Everything else is kept.

- This has to work on sites with 100,000 users, within one request. WP-Cron is not an option, since events of a deactivated plugin never run. `save_nicenames()` therefore writes up to 500 users per query instead of calling `wp_update_user()`, and has to do what that would have: keep nicenames unique, clear caches, and fire `profile_update` with the same arguments. Other plugins use that action to update stored author URLs. Everything per user has to come from the cache that `cache_users()` fills, without queries of its own. Only looking for a free slug after a collision queries the database, and `$suffixes` keeps that search short.
- Users that are already right are skipped, and core changes the plugin’s status only after these functions return, so an interrupted run can be repeated and updates the remaining nicenames. Database errors end the request for the same reason. `profile_update` fires after a batch is written: if the request ends in between, the rest of that batch has the right nicenames but isn’t announced again. That is a deliberate trade for speed: announcing each user right after writing it takes several times as long.
- Nicenames stay as they are if WordPress wouldn’t accept the slug of the login, for example for a login like `...`.

### How nicenames are chosen

`Obenland_Wp_Author_Slug::wp_pre_insert_user_data()` runs for every `wp_insert_user()` and `wp_update_user()` call. It is the only core filter that has the nicename, login, and display name together. It replaces a nicename that is based on the login, or on the previous display name, and keeps everything else as chosen on purpose. There is no stored flag; `is_based_on()` compares slugs, allowing for a `-2` style suffix. A chosen slug that looks like that, such as `jane-2024` for the login `jane`, counts as automatic.

- `is_replaceable()` holds the rules for both single saves and activation. `get_display_name_nicename()` feeds it what core would make of the stored nicename, so activating the plugin decides the same as saving each user. Keep it that way: change the rules there, not in either caller.
- Core validates the nicename and makes it unique **before** this filter runs, so the plugin has to return a valid (`get_slug()`) and unique (`get_unique_slug()`) one itself.
- Core runs stored nicenames through `sanitize_user( …, true )` on each update, which strips percent-encoded characters. Slugs must survive that, or the user can’t be saved anymore. `pre_user_nicename()` returns a stand-in for nicenames that end up empty, so users with a nicename from version 6 or earlier can be saved and get a new slug.
- If the display name has no usable characters, the slug is `author-` plus a hash of the display name. Never fall back to the login.
- If the display name is the login, so is the slug. Otherwise check for the login first: `jane-1985` can be a login as well as a numbered slug for “Jane”.

### Conflicts with pages

`get_conflicts()` compares the current page and author URLs each time the notice may be shown; nothing is stored. With the default `/author/` base, only children of a page called `author` can conflict. The notice is limited to the Dashboard, Plugins, Users, and Pages screens, to people with the `edit_users` capability. The `wp_author_slug_conflicts` option is a leftover from version 6 and only gets deleted.

## Release

1. Bump `Version:` in `wp-author-slug.php`, `Stable tag:` in `README.md` and `version` in `package.json`. Add a `### 8` block to the changelog in `README.md`, and replace its upgrade notice, including the version heading above it.
2. Merge, then tag with the bare version number (`git fetch origin && git tag 8 origin/trunk && git push origin 8`). `deploy.yml` ships the tag to WordPress.org, without the files in `.distignore`, and `release.yml` creates the GitHub release.

Add new files that only development needs to `.distignore`, or they ship with the plugin.

Merging a change to `README.md` or `.wordpress-org/` also starts `push-asset-readme-update.yml`, which publishes only `Tested up to:` and the assets to WordPress.org. Other readme changes go out with the next release. It publishes nothing while `Stable tag:` names a version that isn’t on WordPress.org yet; the tag publishes everything.

`update-tested-up-to.yml` runs weekly: it runs PHPUnit and Playwright, on a single site and on a network, against a new WordPress version, then bumps `Tested up to:` and merges that by itself.

## Conventions

- Actions in `.github/workflows/` are pinned to a full commit, with the version in a comment; Dependabot updates both. A tag can be moved to other code, and some of these steps see the WordPress.org password.
- WordPress Coding Standards. The minimum PHP version is 7.4, and Composer resolves dev dependencies for it.
- Docblocks on every class/method/property with aligned `@since`/`@access`/`@param`/`@return` — the existing files use dated `@since` tags (e.g. `1.1 - 03.04.2011`); follow that style when adding new methods.
- Translatable strings in plugin code use the `wp-author-slug` text domain.
- The `lang/` directory ships compiled translations (currently `de_DE`); WordPress.org translate handles the rest, so do not regenerate POT files here.
