---
name: lint
description: Lint or reformat plugin PHP against WordPress coding standards and run Plugin Check, avoiding the known traps of this repo's phpcs setup. Use before a release or when asked to lint, format or check code style.
---

# Lint and reformat

Binaries are not on PATH.

```bash
./vendor/bin/phpcs --standard=phpcs.xml <file>
```

`phpcs.xml` **aborts** on some files: the bundled PHPCompatibility sniff triggers a PHP deprecation and stops checking, which looks like a clean result. If the output is suspiciously empty, run `--standard=WordPress` for real output.

## Reformatting

```bash
./vendor/bin/phpcbf --standard=WordPress --exclude=Squiz.PHP.EmbeddedPhp <file>
```

- **Never without the exclusion**: that sniff moves `<?php` / `?>` onto lines of their own and so puts line breaks into the HTML between a tag and its text (inside chips, attributes).
- The whole plugin is formatted this way; what `phpcs` still reports is not auto-fixable (doc comments, Yoda conditions, short ternaries, comment punctuation) — leave it unless asked.
- An embedded call that spans lines on a line that begins with HTML makes `phpcbf` loop ("FAILED TO FIX") — assign it to a variable in a `<?php ?>` block above instead.
- Review the diff afterwards: a reformat must not change rendered markup.

## Plugin Check (WordPress.org)

```bash
wp plugin check mixmymeals --format=json   # once: wp plugin install plugin-check
```

It flags `.DS_Store`, `.idea/`, `.claude/`, `CLAUDE.md` etc.; `.distignore` keeps all of them out of the package. Judge the package, not the checkout. (wp-cli needs the DB socket — see the `run-test` skill.)
