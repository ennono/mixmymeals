---
name: translations
description: Update the plugin's German translation after adding or changing translatable strings — regenerate the .pot, translate new .po entries by hand, compile .mo and .l10n.php. Use whenever __()/_n()/esc_html__() strings changed.
---

# Update translations

```bash
cd "/Users/timo/Local Sites/mixmymeals/app/public/wp-content/plugins/mixmymeals"
wp i18n make-pot . lang/mixmymeals.pot --domain=mixmymeals --exclude=vendor,tools,lang,node_modules --skip-js
```

Then add the new and changed `msgid`s to `lang/mixmymeals-de_DE.po` **by hand**, in German, matching the wording already used for the same terms (grep the `.po` for them). Plurals need both `msgstr[0]` and `msgstr[1]`.

**Every `.po` entry needs a blank line before the next one's comments** — an entry without it was silently dropped from both compiled files from 3.52.0 to 4.0.0.

```bash
wp i18n make-mo lang/mixmymeals-de_DE.po lang
wp i18n make-php lang/mixmymeals-de_DE.po lang
```

Check: the `.mo` and `.l10n.php` must be exactly what these two commands produce from the `.po` — never edit them by hand. Grep the `.l10n.php` for one new string to see it arrived.

Some German translations are load-bearing (disclosure: „Werbung“, „Gastautor“) — never soften them.
