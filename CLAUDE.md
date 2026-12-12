# CLAUDE.md

Guidance for Claude Code in this repository. What applies to every task stands here; each subject has its own file in `.claude/rules/` (loaded when a matching file is read), recurring workflows are skills in `.claude/skills/`. A reference like "see *Products*" names the rule file on that subject.

## What this is

MixMyMeals is a WordPress plugin (text domain `mixmymeals`, PHP 8.0+; version in `mixmymeals.php`) for meal planning: recipes, ingredients, products, meals and meal plans, with a shopping list generator and a frontend planner (the "cart") for building custom plans. Two companion plugins depend on it but are unknown to it: `mixmymeals-social` (Instagram/Pinterest) and `mixmymeals-printer` (PDF export). They reach this plugin only through the extension points in `.claude/rules/addons-api.md`. This plugin makes no external API calls.

## Commands

```bash
./vendor/bin/phpcs --standard=phpcs.xml <file>        # not on PATH; may abort silently → skill lint
./vendor/bin/phpcbf --standard=WordPress --exclude=Squiz.PHP.EmbeddedPhp <file>   # never without the exclusion
npx terser@5.51.2 assets/js/frontend.js -c -m -o assets/js/frontend.min.js && node --check assets/js/frontend.min.js
wp i18n make-pot … / make-mo / make-php                # → skill translations
wp --exec="define('DB_HOST','localhost:<socket>');" eval-file wp-content/plugins/mixmymeals/tools/<subject>-test.php   # → skill run-test
```

- **Skills**: `run-test` (socket, `home_url()` check, all test subjects, cleanup), `lint` (phpcs traps, Plugin Check), `translations` (`.po` by hand, blank-line trap), `release` (version bump, minify, changelog, deploy and live check).
- **Tests**: no PHPUnit; `tools/*-test.php` are assertion scripts against the real local install. Run the one for the subject you touched.
- **JavaScript** ships as `assets/js/*.js` (debug) and `*.min.js` (production), chosen by `SCRIPT_DEBUG`. **Keep both in sync**; terser pinned to 5.51.2 with only `-c -m` so a rebuild of an unchanged source is byte-identical. Never hand-edit a `.min.js`.
- **Translations**: `.mo` and `.l10n.php` are only ever compiled from the `.po`.

## Environment

- Local dev: **Local (by Flywheel)**, site `mixmymeals.local`, root `/Users/timo/Local Sites/mixmymeals/app/public/`. MySQL on a private socket whose id changes; several sites may run — **check `home_url()` before writing anything**.
- The local active theme is **Twenty Twenty-Five**, not `mixmymeals-hello-child`: loading a page proves nothing about the child theme and `get_stylesheet_directory()` does not point at it; read its files by path. The install holds almost no content — build test data and remove it afterwards.
- Production is **speisengeplant.de** (formerly stopfnicht.de; old comments still name it). **Pushing does not deploy**; the `?ver=` in the live page source tells what is live — check it, never state it from memory. Each user-visible fix gets its own patch release.
- `/audit` returns `plugin_version`; every group the running version knows is always present. A group missing *entirely* means the deployed plugin is older.
- **EWWW Image Optimizer on live** kills PHP when its Lazy Load draws placeholders with GD (bare 500, no log). `mixmymeals.php` sets `add_filter( 'eio_use_piip', '__return_false' )` at file scope, before any `require_once` — keep it there, not in a class (Social sets it too; the plugin-independent switch is `EWWW_IMAGE_OPTIMIZER_USE_PIIP` = false in `wp-config.php`). Locally EWWW's binaries crash PHP-FPM differently (`objc … fork()` in `logs/php/php-fpm.log`).
- Plugin Check flags `.claude/`, `CLAUDE.md` etc.; `.distignore` keeps them out of the package.

## Rules that hold everywhere

These are the lessons behind most of the bugs this codebase has had. Each rule file names its own instances.

- **One number, one method.** Several of the worst bugs were two channels computing one figure separately. Where a canonical reader exists, call it — never recompute locally. The important ones: `Mixmymeals_Ingredient::get_nutrition()` / `get_nutrition_pinned()`, `has_nutrition()`, `effective_product_id()`, `Mixmymeals_Recipe::get_ingredients_scaled()`, `Mixmymeals_Meal_Plan::calc_nutrition_per_day_person()`, `get_meal_rows()`, `row_recipe()`, `with_servings_offset()`, `for_eater()`, `calc_prep_by_day()`, `Mixmymeals_Meal::get_recipe()`, `resolve_credit_source()`, `Mixmymeals_Post_Meta::get_author_data()`, `Mixmymeals_Ingredient_Amount::get_step_divisor()`, `Mixmymeals_Diet::label()`, `Mixmymeals_Settings::settings_url()`.
- **Null is not zero.** "Not stated" and "contains none / is zero" are different claims, especially about somebody else's product. Setters delete the row for null/''; serialization keeps `null` rather than omitting the key; tables print a dash, never `0,0 g`. Exceptions are named where they occur (preparation time).
- **Omitting a key and sending null are different instructions** on every merge-style write: absent leaves the value alone, null/`""` clears it.
- **Per-request caches need a way back out.** Every memoised read path has an invalidation (`set_steps()`, `register_meal_cache()`, `set_for_post()` …). One request that writes and then serialises what it wrote (`/meal-plans/build`, every REST update) is the ordinary case that breaks without it.
- **Save callbacks rebuild posted arrays key by key**, so a new field must be added to the callback too, or it is silently dropped.
- **A meta box that creates rows with no natural key needs a one-shot token** (`spend_new_row_token( $scope, $token )`): the block editor posts meta boxes again on a second Save without re-rendering them. Rows with a natural key use find-or-create instead.
- **Each meta box has its own nonce and its own `save_post_*` hook**, so a screen that does not render it cannot wipe its data by not posting it. Blanking a required field (brand, recipe, name) keeps the stored value — blanking is a loss, not an edit.
- **Validate closed vocabularies on read as well as write**; an unknown stored value reads as empty/default, never passes through.
- **Bulk endpoints: per-item failures continue, a caller bug (unknown enum, unknown key) rejects the whole request** before anything is written.
- **Plugin computes, theme presents** (see *Plugin vs. theme*).
- **Anything touching personal data changes `Mixmymeals_Privacy::policy_section_html()`**; **anything that deletes data calls `Mixmymeals_Cleanup::record()`**.
- **Core protects `the_content()` and nothing else.** A password on a plan, recipe or meal is honoured only where code asks: `Mixmymeals_Post_Types::is_locked( $id )` for a visitor who may have entered it (pages, AJAX, "load into planner", planning a recipe via `recipe_is_plannable()`, subscribing), `has_password( $id )` for channels with nobody to enter it (REST via `may_read()`, the Bring! page, schema, OG tags, `meta_description()`, noindex), `password_form( $id )` for what to print instead. A meal is protected by its plan's password. `exclude_unlisted()` and the archive main query leave protected posts out (`has_password => false`). A new way to read a plan needs one of these; the child theme's singles call `mmm_render_locked_single()`. The Printer's PDF endpoint is wp-admin only since Printer 2.5.0 (nonce + `edit_post`), so it needs neither.
- **Public names (slugs, query vars, action names, CSS classes used by the theme or add-ons) are API.** Before adding a path under `/rezepte/`, check existing recipe slugs. Before renaming a tab, add the old key to `TAB_ALIASES`. Before changing a method the Printer calls, see *Add-ons*. The planner's names from 4.0.0 (actions, `data-*` hooks, classes the Hello child theme styles) are listed under *Planner tools*.

## Architecture

`mixmymeals.php` requires all class files and instantiates `Mixmymeals::instance(__FILE__, VERSION)` at the bottom. The singleton wires assets, localisation and cart merging on login. Settings, post types, taxonomies, shortcodes and meta boxes are instantiated via wrapper methods on the main class. Several features attach their hooks once per request from `mixmymeals.php` via a static `register_*()` (`Mixmymeals_Recipe::register_cook_count()`, `register_edit_count()`, `register_recipe_index()`, `Mixmymeals_Meal_Plan::register_bring()`, `Mixmymeals_Cart::register_ajax()`, `Mixmymeals_Planner_Tools::register()`, `Mixmymeals_Author::register_term_admin()` …).

**New features go into the existing class that owns the subject** — no new classes for a feature. `includes/lib` holds them all:

| Class | Purpose |
|---|---|
| `Mixmymeals_Search` | Grouped site search the child theme's search page prints |
| `Mixmymeals_Planner_Tools` | Ways into the planner that do not start from a recipe page: suggested plan, recipe picker per day, week at a glance (see *Planner tools*) |
| `Mixmymeals_Privacy` | GDPR exporters/erasers; generated privacy-policy section |
| `Mixmymeals_Subscriptions` | Plan e-mail subscriptions: double opt-in, consent records, drip sending via WP-Cron, token endpoints |
| `Mixmymeals_Mailer` / `Mixmymeals_Mail_Log` | `wp_mail` wrapper with GDPR footer + send log |
| `Mixmymeals_Ratings` | Comment-based star ratings, aggregates in `_mmm_rating_avg/_count` |
| `Mixmymeals_Photos` | Visitor meal-photo uploads (MIME whitelist, EXIF stripped), moderation, gallery |
| `Mixmymeals_Rest_Api` | REST namespace `mixmymeals/v1` |
| `Mixmymeals_Cleanup` | WP-Cron cleanup and its report mail |
| `Mixmymeals_User_Roles` | Custom roles (meal mixer) |
| `Mixmymeals_Admin_API` | Settings-field rendering used by `Mixmymeals_Settings` |

`Mixmymeals_Mcp` (`includes/lib/class-mixmymeals-mcp.php`) is the remote MCP server; `tools/mcp-server.mjs` is the retired stdio client (not distributed). All shortcodes and frontend AJAX handlers live in `Mixmymeals_Shortcodes` (prefix `mmm_`); frontend JS is localised as `mixmymeals`, admin JS as `mixmymealsAdmin`, `mixmymealsRecipes`, `MixMyMealsAmounts`.

### Post types and taxonomies

All prefixed `mmm_`:

| Post type | Class | Notes |
|---|---|---|
| `mmm_recipe` | `Mixmymeals_Recipe` | Public, archive, slug option |
| `mmm_ingredient` | `Mixmymeals_Ingredient` | Public, archive, slug option |
| `mmm_ingr_unit` | `Mixmymeals_Ingredient_Amount` | Hidden, child of an ingredient |
| `mmm_product` | `Mixmymeals_Product` | Hidden, child of an ingredient |
| `mmm_meal_plan` | `Mixmymeals_Meal_Plan` | Public, archive |
| `mmm_meal` | `Mixmymeals_Meal` | Child of a plan; public but noindex, not in menu |
| `mmm_equipment` | `Mixmymeals_Equipment` | Public, archive, slug option; own menu since 4.21.0 |

Slug options: `mixmymeals_recipe_slug`, `_meal_plan_slug`, `_meal_slug`, `_ingredient_slug`, `_equipment_slug`, `_author_slug`. After changing slugs, permalinks must be flushed (ingredient/equipment slug options schedule a flush).

**`public => true` proves nothing**: `publicly_queryable`, `has_archive`, `rewrite` and `query_var` each override it. Equipment had all four `false` for years while its templates and shortcodes kept rendering and every "Required equipment" link 404'd — a post type whose front end nobody visits can lose it without an error. On running installs `Mixmymeals_Post_Types::maybe_flush_equipment_rules()` (`init` 95, gated on `mixmymeals_equipment_rules_version`) raises `mixmymeals_flush_needed` once, before `maybe_flush_rewrite_rules()` at 99.

Taxonomies: `mmm_recipe_category` (hierarchical), `mmm_recipe_tag`, `mmm_ingredient_category` (groups the shopping list), `mmm_meal_plan_category`, `mmm_meal_plan_tag`, `mmm_diet` (see *Diets*), `mmm_author` (see *Author box*), plus the equipment categories.

## Plugin vs. theme

**The plugin answers what and computes; the theme (`mixmymeals-hello-child`, a Hello Elementor child) decides how it looks and where it stands.** Shortcodes are components: data, markup with `mmm-*` classes, the plugin's wording. Page structure, headings above a shortcode, colours, radii, fonts are the theme's (or Elementor's).
- **The plugin must work without this theme and without Elementor**: `assets/css/frontend.css` is the structural floor only (display, position, layout, `[hidden]`, z-index; plus what `frontend.js` appends to `<body>`), reads no theme custom properties.
- Plugin markup carries `mmm-*` classes and no theme's.
- Elementor loops in the theme call the plugin's readers; **a shortcode's selection changes in its reader, never in the shortcode**.
- Details: `.claude/rules/frontend.md`.

## Add-ons

Social and Printer depend on this plugin; it knows neither. Anything else they need becomes a hook here, not a reference back. Hooks: `mixmymeals_settings_fields`, `mixmymeals_render_settings_field`, `mixmymeals_cleanup_tally_line`, `mixmymeals_privacy_policy_items`, `mixmymeals_meal_plan_actions`. **The Printer calls many public methods directly** — before renaming or narrowing a public method of `Mixmymeals_Meal_Plan`, `Mixmymeals_Recipe`, `Mixmymeals_Shortcodes`, `Mixmymeals_Ingredient_Amount`, `Mixmymeals_Nutrition_Table` or `Mixmymeals_Settings`, read the list in `.claude/rules/addons-api.md`.

## Where the details are (`.claude/rules/`)

| File | Subject |
|---|---|
| `recipes.md` | Steps and row keys, save callback, cook/edit counters, preparation time and prep steps, shelf life and storage |
| `equipment.md` | Equipment links, mentions in steps, equipment pages and shortcodes |
| `nutrition.md` | The eight figures, `get_nutrition()`, publish gate, plausibility, coverage, reference intakes, traffic light, day rating, cooking factor, finished weight, nutrition tables and footnotes |
| `products.md` | Products, reference product, pins, exclusions, comparison, product impact, bulk endpoints |
| `amounts-units.md` | Units, divisors, packages, scaling, eaten share, amount wording and levels, density, measures |
| `diets.md` | Diet taxonomy as rule tree, capable vs. settled, row rule, open rows, fallbacks |
| `meals-plans.md` | Meals, slots, calculator, plans, rows, per day and person, costs, shopping list, packages, eaters, servings, preparation on the plan |
| `access-codes.md` | Sold plans, access codes, premium plans |
| `subscriptions-mail.md` | Messages to subscribers |
| `planner.md` | Cart, live figures, save bar, sharing, templates, subscribe-while-saving, planner tools, day sheet, picker, shopping ticks |
| `frontend.md` | Plugin vs. theme in full, plan actions, embeds, rankings, plan cards, chip wording |
| `archive-search.md` | Recipe index, `/rezepte/` paths, filters, nutrition filters and sort, search |
| `seo-schema-bring.md` | schema.org, OG tags, noindex, unlisted/hidden recipes, sitemaps, Bring! |
| `rest-mcp.md` | REST namespace, media, remote MCP server and OAuth, unlisted |
| `credit-disclosure.md` | Author box, image credit, disclosure ("Werbung") |
| `privacy-tracking.md` | Matomo events and mail campaigns, generated privacy-policy section |
| `legacy-cleanup.md` | Legacy meta still on disk, cleanup report and `record()` |
| `addons-api.md` | Add-on hooks, Printer's PDF and the methods it reads |
| `admin.md` | Menus and their declared order, settings tabs, `TAB_ALIASES`, admin CSS |

When a rule, name or decision changes, update the file that holds it — this one only for what holds for every task.
