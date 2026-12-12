---
paths:
  - "includes/lib/class-mixmymeals-cleanup.php"
  - "includes/lib/class-mixmymeals-diet.php"
  - "includes/lib/class-mixmymeals-author.php"
  - "includes/lib/class-mixmymeals-ingredient-amount.php"
  - "tools/legacy-test.php"
---

# Legacy reads and cleanup

## Legacy reads and legacy zeros (BUS-137)

Old meta is no longer read (fallbacks removed 4.34.0). Remaining step: **export, then delete the old rows**. The `/audit` groups below stay: an entry means old data that **no longer counts** (e.g. a restored backup).
- `legacy_reads_diet` (scope `ingredients`): ingredients/products without `mmm_diet` terms but with `_mmm_diet_type` / `_mmm_product_diet_type` (`type`, `value`). **Never migrated automatically** — whether "no classification" is meant is the site owner's call; `POST /diets/migrate` (MCP `mmm_migrate_diets`) still copies them on request.
- `legacy_reads_indivisible` (scope `ingredients`): units without `_mmm_unit_divisor` and a truthy `_mmm_is_indivisible`.
- `photos_without_rating` (scope `recipes`, 4.40.2): meal photos not linked to a rating of their recipe (`Mixmymeals_Photos::review_of()`, since 4.42.0; before: the uploader — subscription `_mmm_photo_sub`, else the attachment's author — had not rated). Since 4.42.0 such a photo appears nowhere on the recipe page, only on the photo wall: from before a photo came only with a rating, an upload on the moderation screen, or a deleted rating. `source` `subscription` | `user` | `staff` (may edit others' posts; also photos added on the moderation screen), plus `recipe_id`, `recipe_title`, `recipe_status`, `sub_id`, `user_id`, `by`, `approved`, `date`, `url`; newest first. Read only; what happens to them is the site owner's call.
- `legacy_reads_author` (scope `recipes`): recipes/plans without an `mmm_author` term but with old `_mmm_author_*` post meta. Read with one `IN` query — a meta_query of seven OR'ed `EXISTS` joins postmeta seven times and never returns.
- **Legacy zeros are settled**: a 0 in a nutrition field is an answer, as `unstated_nutrition_keys()` says (all live zeros reviewed 2026-12-08). Products never stored blanks as 0.
Writers still delete the old rows they touch (`set_for_post()`, `set_divisor()`, `clear_legacy_author_meta()`). Test `tools/legacy-test.php`.

## Cleanup

Deletions are permanent (`wp_delete_post( …, true )`), so the daily report is the only trace and must be **complete**: `delete_uncategorized_meal_plans()` and `delete_orphaned_meals()` return deleted items, child meals removed with plans, failures and whether the batch limit cut the run short — all in the mail. Other routines (`Mixmymeals_Mail_Log::prune()`, `Mixmymeals_Subscriptions::prune()`, the Social image cleanup, the index repair) report via `Mixmymeals_Cleanup::record( $key, $count )` into option `mixmymeals_cleanup_tally`, drained when the mail goes out; a no-op unless cleanup **and** report are on. Labels in `tally_line()`, add-ons via `mixmymeals_cleanup_tally_line`. **Every routine that deletes data must call `record()`.**
