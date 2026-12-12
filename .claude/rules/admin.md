---
paths:
  - "includes/lib/class-mixmymeals-admin-api.php"
  - "includes/lib/class-mixmymeals-taxonomies.php"
  - "includes/class-mixmymeals-settings.php"
  - "assets/css/admin.css"
  - "assets/js/admin.js"
  - "assets/js/settings.js"
  - "tools/admin-structure-test.php"
---

# Admin area: menus, settings tabs

## Admin area

**Menus**: `mmm_recipe` (30), `mmm_ingredient` (31), `mmm_meal_plan` (32) top level; Social add-on at 33; `mmm_equipment` at 34 (own menu since 4.21.0, until then under Recipes); `mixmymeals_settings` at 35 (Settings, Subscriptions). Meal Photos under Meal Plans.

```
Rezepte        Alle Rezepte · Neues Rezept · Kategorien · Tags · Autoren
Zutaten        Alle Zutaten · Neue Zutat · Kategorien · Ernährungsformen
Essenspläne    Alle Essenspläne · Neuer Essensplan · Kategorien · Tags · Mahlzeiten-Fotos
Social Media   Pinterest-Pins · Einstellungen (→ Pinterest tab)          [add-on]
Küchengeräte   Alle Küchengeräte · Neues Küchengerät · Kategorien
MixMyMeals     Einstellungen · Abos
```

- **Order is declared**: `Mixmymeals_Settings::SUBMENU_ORDER`, applied by `order_submenus()` at `admin_menu` `PHP_INT_MAX` (unlisted entries keep their order below). A new screen in these menus needs a line there; `tools/admin-structure-test.php` asserts each list exactly. A top-level item links to its first entry.
- `mmm_author` belongs to recipes and plans, so `Mixmymeals_Taxonomies::add_submenus()` adds it once, under Recipes (`show_in_menu => false`); the hand-added slug uses `&amp;` like core's. Equipment categories are listed by core under Küchengeräte (until 4.21.0 they were added by hand under Recipes with their own `menu_name`).
- `Mixmymeals_Settings::settings_url( $tab )` is the only place that knows where settings live (public; the add-on uses it).

**Settings tabs follow the menus**: General (currency, placeholder, cleanup, uninstall) · Recipes (author slug, rating notice) · Equipment (4.21.0: slug, archive, equipment pages, affiliate disclosure) · Ingredients (incl. traffic light) · Meal Plans (meal slug, visitor plans, photo approval, notices, planner, subscribe-while-saving, reference intake, plan rating, nutrition tables for meal/plan) · E-Mail & Subscriptions (key `mixmymeals-email`) · Privacy Policy · Language (Chips, Terms, Amounts and shopping costs — `heading` fields with `'level' => 2`, `h2.mmm-settings-section-title`) · add-on tabs. Settings API, one option group, options `mixmymeals_<id>` regardless of tab — so moving a field between tabs is safe (check the set of field ids is unchanged). `Mixmymeals_Settings::resolve_tab()` maps retired keys via `TAB_ALIASES` (`-visitors`, `-subscriptions`, `-chips`; `-equipment` was one until it became a tab again in 4.21.0) and unknown ones to the first tab; tab links carry no nonce. **Renaming a tab means adding its old key to `TAB_ALIASES`.** Notable options: `mixmymeals_public_mode`, `mixmymeals_published_meal_plans_per_hour_limit`, `mixmymeals_save_meal_plans_published_by_visitors_as_draft`, `mixmymeals_placeholder_image_id`.

**`assets/css/admin.css`** is the only admin stylesheet, loaded on every screen, so selectors hang off the plugin's own classes; section 1 holds tokens (WP admin palette). Unifying the admin class prefixes onto `mmm-` is not possible — five short names collide with frontend classes; it would need `mmm-admin-` across ~159 call sites in CSS, PHP, `admin.js` and `admin.min.js`.
