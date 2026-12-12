---
name: release
description: Cut a new plugin version — bump the version, rebuild minified JS, update translations, write the readme changelog, commit on main, then hand over deployment to the user and verify what is live. Use when asked to release, ship, bump the version or prepare a deploy.
---

# Release a version

Each user-visible fix gets its own patch release (the `?ver=` in the live page source is how anyone tells what is live). Features: minor. Work happens on `main`.

## 1. Bump the version (three places)

- `mixmymeals.php`: header `* Version: X.Y.Z` **and** `Mixmymeals::instance( __FILE__, 'X.Y.Z' )`.
- `readme.txt`: `Stable tag: X.Y.Z` and a new `= X.Y.Z =` entry at the top of `== Changelog ==`, German, user-facing, in the style of the entries below it.

## 2. Rebuild minified scripts whose source changed

```bash
npx terser@5.51.2 assets/js/frontend.js -c -m -o assets/js/frontend.min.js   # likewise admin.js, settings.js
node --check assets/js/frontend.min.js
```

terser pinned to 5.51.2, only `-c -m`, no header comment: a rebuild of an unchanged source must leave the file unchanged, so the `.min.js` diff shows only what its source changed. Never hand-edit a `.min.js`.

## 3. Translations

If strings changed: the `translations` skill.

## 4. Test and lint

The `run-test` skill for every subject touched; `lint` for changed PHP files. Update CLAUDE.md or the matching `.claude/rules/*.md` where a rule, name or decision changed.

## 5. Commit

Message `Version X.Y.Z: <German summary>`, body in German (what changed for the site, which test covers it, YouTrack id if any). Commit only when the user asked; pushing does **not** deploy.

## 6. Deploy and verify (the user does it)

- **Plugin**: PhpStorm deployment „IONOS WP Hosting“ (mapping `/plugins/mixmymeals`; `tools/`, `CLAUDE.md`, `.claude/`, `vendor/`, `.git` excluded). Tell the user it must be uploaded — never report a release as live before checking.
- **Theme** (`mixmymeals-hello-child`): uploaded by hand by the user.
- Verify the live version:

```bash
curl -sL -A "Mozilla/5.0" https://www.speisengeplant.de/ | grep -oE "wp-content/plugins/mixmymeals[^\"']*\?ver=[0-9.]+"
```

  For single files, compare `md5sum` on live (user runs it over SSH) with `git show HEAD:<file> | md5`.
- `/audit` answers `plugin_version`; a group missing *entirely* means the deployed plugin is older than whatever named it.
