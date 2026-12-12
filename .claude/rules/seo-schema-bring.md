---
paths:
  - "includes/lib/class-mixmymeals-post-types.php"
  - "includes/lib/class-mixmymeals-yoast.php"
  - "includes/lib/class-mixmymeals-recipe.php"
  - "includes/lib/class-mixmymeals-meal-plan.php"
---

# Structured data, social tags, noindex, Bring!

## Structured data, social tags, Bring!

No SEO class — each post type builds its structure, printing is central:
- `Mixmymeals_Recipe::get_schema()`: schema.org/Recipe (ingredients, `HowToStep`, nutrition per serving with salt ÷ 2.5 as sodium, `aggregateRating`, `suitableForDiet`), filter `mixmymeals_recipe_schema`. `Mixmymeals_Meal_Plan::get_schema()`: `ItemList` of published recipes, filter `mixmymeals_meal_plan_schema`.
- `Mixmymeals_Post_Types` prints schema in `wp_head` (`output_schema()`, prio 8) and OG/Twitter tags for `OG_POST_TYPES` (`output_og_tags()`, prio 6), skipped when Yoast/Rank Math/AIOSEO/Slim SEO is active. Filters `mixmymeals_seo_schema_enabled`, `mixmymeals_seo_og_enabled`. Helpers `meta_description()`, `social_image_id()` (featured → `mixmymeals_placeholder_image_id`; the placeholder is used only here and as Instagram fallback), `schema_image_urls()`.
- **Meals are reachable but not findable**: `NOINDEX_POST_TYPES` → `noindex, follow` via `filter_robots()` (`wp_robots`) and `filter_yoast_robots()` (`wpseo_robots_array`), both prio 20 (`index` must be unset); `is_noindex_view()` is the one decision (filter `mixmymeals_seo_noindex`; also servings and eater parameters). Plus `exclude_from_search => true`. The core sitemap selects on `public`, so the robots filters are not redundant. No canonical to the recipe; `follow` is what leads crawlers there. The unlisted flag (`UNLISTED_POST_TYPES`, recipes and plans; `exclude_unlisted()`) does not cover meals. An unlisted recipe or plan is `noindex, follow` too (`is_noindex_view()`, 4.27.0) and leaves both sitemaps (`filter_sitemap_query_args()` on `wp_sitemaps_posts_query_args`, `filter_yoast_sitemap_exclusions()` on `wpseo_exclude_from_sitemap_by_post_ids` — Yoast's sitemap does not read the robots filters). **A hidden recipe has no page** (4.27.0, site owner's decision): `hide_unlisted_recipe()` (`template_redirect` 0) answers 404 unless the viewer may edit it; it is seen only as a meal. Links to a recipe that may stand on a plan go through `Mixmymeals_Post_Types::recipe_url()` ('' when hidden; planner picker and week at a glance, prep notes, spotlight → meal), `is_hidden_recipe()` keeps it out of related cards (plugin and theme), embeds and the plan's `ItemList`; front-end `get_photos( 0 )` skips its photos (`hidden_recipe_ids()`, memoised, emptied by `set_unlisted()`). **Hidden plans keep their page** — every plan a visitor saves from the planner is hidden, and its link is mailed and shared.
- **Bring!**: `<plan permalink>?mmm_bring=1` (`BRING_QUERY_VAR`, `register_bring()`) renders a minimal noindex page on `template_redirect` holding the shopping list as a schema.org/Recipe, which Bring! fetches itself. `bring_deeplink()`, `get_bring_shopping_list_lines()` ("405 g Möhren" — amount, unit, name; no brand).
