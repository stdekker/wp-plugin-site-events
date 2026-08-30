# Repository Guidelines

## Project Structure & Module Organization

`site-events.php` is the plugin loader. `includes/class-site-events-plugin.php` wires WordPress hooks and shared settings; `class-site-events-event.php` owns Event registration, editing, metadata, and recurrence; `class-site-events-archive.php` owns archive settings and public output. Keep date recurrence calculations in `includes/class-site-events-recurrence.php`. The dynamic block is declared in `blocks/grouped-events/block.json`; its editor script and public styles live in `assets/`. Admin-only JavaScript and CSS also live in `assets/`. `templates/archive-event.html` provides the block-theme archive template.

There are currently no generated files, dependencies, or separate test directory. Avoid adding build tooling for small changes unless it clearly reduces maintenance.

## Build, Test, and Development Commands

Run DDEV commands from the WordPress project root (`/home/sdkkr/develop/janvanhoofnl`):

```bash
ddev start
ddev wp plugin activate site-events
ddev exec php -l public_html/wp-content/plugins/site-events/site-events.php
ddev exec php -l public_html/wp-content/plugins/site-events/includes/class-site-events-recurrence.php
```

The first command starts WordPress locally. The second activates the plugin. The final commands syntax-check both PHP files. Assets are plain JavaScript and CSS, so no build step is required.

## Coding Style & Naming Conventions

Follow WordPress coding conventions already used here: tabs for indentation, spaces inside PHP parentheses, Yoda comparisons, escaped output, sanitized input, and translation functions with the `site-events` text domain. Prefix global identifiers with `site_events` or `Site_Events`; use kebab-case filenames and BEM-style CSS classes such as `.site-events-occurrence__title`. Keep JavaScript dependency-free and compatible with the WordPress globals declared during enqueueing.

When changing the plugin version, keep the header, `Site_Events_Plugin::VERSION`, and `blocks/grouped-events/block.json` version aligned.

## Testing Guidelines

No automated test framework or coverage target exists yet. At minimum, run PHP lint and manually verify event creation/editing, recurrence rules, link selection, and the `/events` archive. Test both admin validation and public rendering when changing shared event data.

## Commit & Pull Request Guidelines

History currently contains only `First commit`, so no firm convention exists. Use short, imperative commit subjects, for example `Fix weekly recurrence exceptions`. Keep commits focused. Pull requests should explain user-visible behavior, list checks performed, link related issues, and include screenshots for admin or archive layout changes.
