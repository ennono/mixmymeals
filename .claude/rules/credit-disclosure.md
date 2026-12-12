---
paths:
  - "includes/lib/class-mixmymeals-author.php"
  - "includes/lib/class-mixmymeals-post-meta.php"
  - "includes/lib/class-mixmymeals-shortcodes.php"
  - "includes/lib/class-mixmymeals-taxonomies.php"
  - "includes/lib/class-mixmymeals-subscriptions.php"
  - "tools/disclosure-test.php"
---

# Author box, image credit, disclosure

## Author box

External author credit for recipes and plans, read via `Mixmymeals_Post_Meta` — `get_author_name/text/url/link_text/nofollow/social/image_id/image_url()`, `has_external_author()`, all through **`get_author_data()`**, the one decider. Edited by `render_author_metabox()` / `save_author_meta()`. Empty name → the post's WordPress author.

**Data lives on a term** of `mmm_author` (`Mixmymeals_Author::TAXONOMY`, registered in `Mixmymeals_Taxonomies::register_author_taxonomy()`): name = author, description = bio, five term metas under the `_mmm_author_*` keys. `get_author_data()` reads the term only (the legacy post meta not since 4.34.0). `save_author_data()` find-or-creates by name, assigns, clears the post's legacy meta. Consequence: editing the bio changes it everywhere; a typo in the name creates a second person. The one-off migration (`mixmymeals_author_taxonomy_version`) left the old rows; it was removed in 4.34.0.

**Public author archive is off** (`publicly_queryable`, `query_var`, `rewrite` false). The slug option `mixmymeals_author_slug` defaults to plural `authors`, because core owns `/author/`.

**Who is credited: `Mixmymeals_Shortcodes::author_credit( $post_id )`, the one reader** (meal → recipe via `resolve_credit_source()`; recipe and plan themselves; `[]` when nobody): `name`, `text` (HTML), `image_id`, `url`, `link_text`, `nofollow`, `kind`. Markup `render_author_box()` for `[mmm_recipe_author_box]` and `[mmm_meal_plan_author_box]` reads it, and so do the parts (4.20.0) `[mmm_author_label]`, `[mmm_author_name]`, `[mmm_author_text]`, `[mmm_author_image_id]` (digits only) and `[mmm_author_link]` (`a.mmm-author-link`), each '' with nothing to say. On speisengeplant.de the box is the Elementor section template 7888 built from the parts, embedded in recipe 7298, meal 7315 and plan 7305; the picture goes through the theme's image tag "MixMyMeals: Bild-ID aus Shortcode". A template widget never satisfies the theme's `mmm-single-optional`, so the "Autor" blocks carry only `mmm-single-block`; where nobody is credited (a guest's plan, `post_author` 0) 7305's custom CSS hides the block (`:not(:has(.elementor-widget-theme-post-excerpt))`). A section template's own custom CSS is not output. Picture `_mmm_author_image` at `AUTHOR_AVATAR_SIZE`, else no media block. **Never `get_avatar()`** — a Gravatar request on every page sends visitor IPs to Automattic; local-avatar plugins therefore do not reach the box.

**WordPress authors** (no external name) get their picture from their own profile: user meta under the same key `_mmm_author_image`, `Mixmymeals_Author::get_user_image_id()` / `set_user_image_id()`, field on profile/user-edit via `register_user_admin()` (own nonce `mmm_author_user_image`, same `.mmm-author-image-field` markup, so `admin.js`'s picker drives it). Only for accounts with `upload_files` (`user_may_have_image()`), checked on read **and** write: visitor accounts' saved plans fall back to their account, and the privacy text promises only the display name there. A non-image or deleted attachment reads as none. An external author never falls back to the account's picture.

REST: `author` object in recipe/plan serialization and writes (incl. `/meal-plans/build`), plus `GET|POST|PUT|PATCH|DELETE /recipes/{id}/author` and `/meal-plans/{id}/author`. Writes **merge** (`""` / `0` clears a field, `DELETE` clears the box). `save_author_data()` is destructive, so read-modify-write via `get_author_data()`, which returns the **raw** `link_text` (`get_author_link_text()` falls back to the URL host — writing that back would freeze it). Response: `link_text` and `link_text_display`; `image` (0 removes) and read-only `image_url`.

## Image credit

Featured-image attribution in `Mixmymeals_Post_Meta`: `IMAGE_CREDIT_FIELDS` (creator, source, licence, URL → `_mmm_image_credit_*`), `get_image_credit()`, `save_image_credit()`, `has_image_credit()`, `get_image_credit_text()`, `get_image_credit_name()`. `[mmm_image_credit]` reads "Creator / Source (Licence)"; the link wraps creator and source only, always `rel="nofollow"`. REST `image_credit` (merge, read-only `text`, `has_credit`). Templates place it **outside** `.mmm-*-feature-image` (fixed aspect ratio + `overflow: hidden` would clip it).

## Disclosure

How a recipe or plan came about commercially: `DISCLOSURE_TYPE` (`_mmm_disclosure_type`), `DISCLOSURE_SPONSOR` (`_mmm_disclosure_sponsor`), `get_disclosure()`, `save_disclosure()`, `get_disclosure_type/sponsor()`, `is_disclosed()`, `requires_disclosure_label()`; box `render_disclosure_metabox()` / `save_disclosure_meta()`.

| Value | Meaning | Label |
|---|---|---|
| *(no meta)* | editorial | — |
| `guest` | unpaid guest contribution | "Gastautor" (transparency, not legal) |
| `cooperation` | goods/services, no money | "Werbung" |
| `sponsored` | paid | "Werbung" |

**Not the same axis as the author box**: `has_external_author()` = who wrote it, `requires_disclosure_label()` = must it be labelled. Never substitute one for the other. Unknown stored types read as editorial; `save_disclosure()` clears the sponsor unless the type is in `DISCLOSURE_LABELLED_TYPES`. Source strings `Advertisement` / `Guest author` — the German translations are load-bearing ("Kooperation", "sponsored by" are too weak).

**Every public rendering of a recipe or plan must honour it**, visible without scrolling and in listings. `disclosure_label_for()` is the one resolver (meals via `resolve_credit_source()`); wording `disclosure_label_text()` (filter `mixmymeals_disclosure_label_text`). Renderings: `[mmm_disclosure_label]` (theme's `mmm_render_disclosure_label()` right after the hero on all three singles); `disclosure_chip( $post_id, $base )` as the **first** item of hero rows (`mmm-chip`) and in `build_recipe_archive_meta_chips()` (`mmm-meta__item`), with `{$base}--disclosure-{type}`; `disclosure_pill()` above browse-card titles (`render_recipe_browse_cards()`, `render_meal_plan_browse_cards()`, `render_related_recipe_cards()`); the chip leading `[mmm_meta_for_a_single_meal_plan]` wherever that row describes a plan other than the page's own (4.1.3 — the Elementor loop cards are built from it and carried no label); the Printer's PDF. "Werbung" and "Gastautor" must never look alike, and neither may use the green of `.mmm-badge`. `frontend.css` pins its `display`/`visibility` with `!important` so it cannot be themed away.

Beyond the pages (4.14.0, test `tools/disclosure-test.php`):
- **schema.org**: `Mixmymeals_Post_Meta::disclosure_schema_sponsor()` → `sponsor` (Organization) on the Recipe, only for labelled types **with** a sponsor name. Plans get none: `ItemList` is not a CreativeWork and has no `sponsor`.
- **REST/MCP**: `disclosure` on recipes and plans (create, update, `/meal-plans/build`; MCP v5.2), `type` enumerated (`""` = editorial), `sponsor`; merge (absent keys keep), unknown type or key rejects. Read adds `label` (what the page shows) and `requires_label`.
- **Mails**: `Mixmymeals_Subscriptions::disclosure_label_html()` (inline styles, "Werbung" framed in the `text` colour — `heading` is the site's green —, "Gastautor" quiet italic) before each dish in `meal_list_html`; the plan's label + sponsor as `{{ disclosure_html }}` (`disclosure_block_html()`). A template that does not place it gets it put above its content anyway (`disclosure_prepend()` → mailer arg `prepend_html`), drip mails and test mails. Individual messages do not present the plan and carry none.
- **Social** reads `disclosure_label_for()` itself (Pinterest pin image and description first line). Not in the subject line.
