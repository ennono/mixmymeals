---
paths:
  - "includes/lib/class-mixmymeals-meal-plan.php"
  - "includes/lib/class-mixmymeals-recipe.php"
  - "includes/lib/class-mixmymeals-shortcodes.php"
  - "includes/lib/class-mixmymeals-ingredient-amount.php"
  - "includes/lib/class-mixmymeals-nutrition-table.php"
  - "includes/lib/class-mixmymeals-subscriptions.php"
  - "includes/class-mixmymeals-settings.php"
---

# Add-ons (Social, Printer) and the API they read

## Add-ons

Social (`mixmymeals-social`) and Printer (`mixmymeals-printer`, `ennono/mixmymeals-printer`) depend on this plugin; it knows neither. Anything else they need should become a hook here, not a reference back.

| Hook | Purpose |
|---|---|
| `mixmymeals_settings_fields` | Adds a settings tab (options keep the `mixmymeals_` prefix) |
| `mixmymeals_render_settings_field` | Renders a field `Mixmymeals_Admin_API::display_field()` does not know; return non-null to take over |
| `mixmymeals_cleanup_tally_line` | Wording for a `record()` key |
| `mixmymeals_privacy_policy_items` | Plain-text item for the privacy section |
| `mixmymeals_meal_plan_actions` | Plan actions (`label`, `icon`, `url`, `new_tab`, `data`, `servings`); `servings => true` appends the request's `?mmm_persons_to_add` and marks `data-servings-link`, rewritten by `frontend.js` |

**PDF export is the Printer's, in wp-admin only** (since Printer 2.5.0, site owner's decision: visitors cannot create PDFs) — **except a premium plan's**, which its buyers download through `[mmm_plan_pdf]` (Printer 3.1.0, see *Access codes*). Action `mmm_generate_pdf` needs a nonce and `edit_post`; entry points are a box on the plan's edit screen, row actions in the plan list and the Printer's PDF studio; a visitor on an old link is redirected to the plan page. It no longer adds a plan action or a privacy item. It reads plans through public methods, which are therefore **an add-on's API** — renaming or narrowing one breaks the PDF with no error here: `calc_nutrition_per_day_person()`, `calc_nutrition_by_day()`, `calc_shopping_list()`, `get_ingredients_scaled()`, `get_nutrition_pinned()`, `format_nutrition_value()`, `format_nutrition_percentage()`, `reference_intake_note()`, `build_needed_amount_string()`, `weekday_name()`, `calc_prep_by_day()`, `nutrition_bar()`, `nutrition_bar_note()`, since Printer 3.2.1 `nutrition_room_text()`, `Mixmymeals_Recipe::step_prep()`, `prep_label()`, `requested_servings_offset()`, `with_servings_offset()`, `disclosure_label_for()`, since Printer 3.5.0 `Mixmymeals_Shortcodes::eaten_text()`, `row_eaten()`, `Mixmymeals_Recipe::get_eaten_ingredients()`, `Mixmymeals_Nutrition_Table::eaten_note()`, `config()`, since Printer 3.4.0 `has_eaters()`, `get_eaters()`, `for_eater()`, `with_reference_profile()`, since Printer 3.3.0 `create_access_key()` (its `code` and `url`) and `ACCESS_QUERY_VAR`, since Printer 3.1.0 `is_premium()`, `access_key_unlocks()`, `requested_access()`, `add_servings_arg()`, and since Printer 3.0.0 `parse_servings_value()`, `servings_offset_bounds()`, `get_servings_range_string()` (on the offset plan), `number_label()`, `Mixmymeals_Recipe::get_equipment()`, `format_prep_time()`, `Mixmymeals_Settings::settings_url()`. Amounts are to be worded there by `Mixmymeals_Ingredient_Amount::format_text()` / `format_units()` / `format_count()` / `format_weight()` (4.17.0) and shopping-list lines by `format_line( $line, 'pdf' )` with `level( 'pdf' )` (4.18.0, never reading the options itself), shopping costs by `calc_shopping_cost()`, instead of the Printer's own `amount()` / `number()` — still open (HG-114, HG-115). Until then its `build_needed_amount_string()` calls print at the shopping list's level. Its context class is the one place there that reads this plugin (its PDF studio screen also asks the plan for its servings bounds). The studio (`admin.php?page=mixmymeals-printer-studio`, in no menu) lets staff set title, recipient, servings, parts and resolution for one PDF; nothing of it is stored. Without the add-on there is simply no PDF.

