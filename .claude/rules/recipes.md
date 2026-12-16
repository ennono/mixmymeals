---
paths:
  - "includes/lib/class-mixmymeals-recipe.php"
  - "includes/lib/class-mixmymeals-post-meta.php"
  - "assets/js/admin.js"
  - "tools/prep-steps-test.php"
---

# Recipes: steps, counters, preparation, shelf life

## Recipes

**Steps** are a serialized array in `_rmm_steps`. Each step: `title`, `description`, `image`, `ingredients`, optionally `prep_amount` / `prep_unit`. Each ingredient row:

| Key | Meaning |
|---|---|
| `id` | ingredient post ID |
| `amount` | float |
| `amount_id` | unit post ID; none = amount in grams |
| `optional` | bool; absent = required. Printed "(optional)" — wrapped in `span.mmm-ingredient-optional` on the four frontend renderings, bare in PDF and mails |
| `product_id` | the packet this dish is cooked with (the *pin*), see *Products* |
| `excluded_products` | ids of that ingredient's products ruled out for this dish, see *Products* |
| `eaten` | float, same unit as `amount`: how much of it is eaten (4.24.0); absent = all, 0 = none. See *Amounts and weights* |

**`save_recipe_steps_meta_box()` rebuilds the posted array key by key**, so anything it does not name is dropped before `set_steps()` sees it. (It has dropped `optional` and `image` before.) A new step or row field needs a line there, tested by a round trip through the callback.

**The two ingredient markups in `Mixmymeals_Post_Meta` — the rendered row and the hidden `#mixmymeals-ingredient-template` — must carry the same classes.** `admin.js` names cloned fields by selecting `ingredient-amount-input` / `ingredient-optional-input`, and the unit-select AJAX inserts after `input.small-text`. A missing class yields a nameless input the browser omits from the POST.

**Memoised per request**: `calculate_nutrition_per_serving()`, `calculate_cost_per_serving()`, `get_cooked_ingredients()`, keyed `[ post_id ][ diet ]`, cleared by `set_steps()`.

**Cook counter** `_mmm_cook_count` (`META_COOK_COUNT`): how often the recipe sits on a published plan (meal **and** parent plan published). Never incremented — `recount_cook_count()` recomputes from the DB, batched to `shutdown` via `flush_cook_counts()`. Zero = no meta, so `[mmm_uncooked_recipes]` is a `NOT EXISTS` query and `[mmm_popular_recipes]` orders by `meta_value_num`. Editable in Details: `set_cook_total()` stores the signed difference in `_mmm_cook_count_adjust` (result floored at 0). Hooks watch **meal and plan** events (`wp_after_insert_post`, `transition_post_status`, meta writes, `before_delete_post`). Backfill via `mixmymeals_cook_count_version`; `recount_all_cook_counts()` doubles as repair.

**Edit counter** `_mmm_edit_count` (`META_EDIT_COUNT`), fed by `count_edit_on_update()` on `post_updated` (skips auto-draft creation, autosaves, revisions), shown via `[mmm_recipe_edit_count]`. Not built on revisions: WP versions only title/content/excerpt, so meta-only edits create none.

**Preparation time** `_mmm_preparation_time`: `set_preparation_time( 0 )` deletes the row — "0 minutes" is not an answer, so the absence of the row means "not stated" and `compare => '<='` excludes untimed recipes. The core meta route can still write 0; `recount_indexes()` clears it on the next write.

**Preparation steps.** `prep_amount` (int ≥ 1) + `prep_unit` (`days` | `hours`) mark work done ahead (soaking, marinating). `step_prep()` / `normalise_step_prep()` is the rule (anything short of both is an ordinary step), `prep_label()` the wording ("2 Tage zuvor"). Preparation always sorts first, longest lead first, stable otherwise: `sort_steps()` runs in `set_steps()` **and** `get_steps()`, because the core meta route bypasses `set_steps()`. Editor: checkbox `[prep]` (`.mixmymeals-step-prep-toggle`) enables number and unit; the callback reads timing only under a ticked box, so unticking makes a step ordinary. `mmmSortPrepSteps()` reorders live. On recipe and meal pages each `.mmm-step` has `id="mmm-step-<n>"` (`step_anchor()`); prep steps add `mmm-step--prep` and the `step_prep_badge()` line, but are **not coloured** (site owner's decision). For how they land on plan days see *Preparation on the plan*.

**Shelf life and storage** — two fields on both recipe and ingredient, meaning different things (the cooked dish vs. the raw ingredient). **Never fall back from one to the other.**
- `_mmm_shelf_life_days` (`META_SHELF_LIFE`), `get_shelf_life(): ?int` — null = not stated, 0 = eat the same day. The admin input prints nothing for null; the save handler tests the raw string before `absint()`. REST/MCP `shelf_life_days`, type `[integer, null]`, `minimum 0`, serialized as `null` never omitted; null clears.
- `_mmm_storage_type`: closed vocabulary from `Mixmymeals_Post_Types::storage_types()` (`room_temperature`, `cool_dry`, `refrigerated`, `frozen`), `get/set_storage_type()`, `is_storage_type()`. Meta, not a taxonomy, so editors cannot grow four spellings of "fridge". Validated on read and write; unknown clears. REST/MCP `storage_type`, enumerated. Single value, because one shelf life cannot describe fridge and freezer.
- Rendered as **one** chip, `Mixmymeals_Shortcodes::keeping_chip( $post_id, $base )`, last in the hero row of `mmm_recipe_hero` / `mmm_meal_hero` (meal resolves via `resolve_credit_source()`; plans get none; '' when neither is set). Wording translated whole per case: "4 Tage im Kühlschrank", "4 Tage haltbar", "Am selben Tag, im Kühlschrank", "Am selben Tag", or the bare storage noun. A 0 reads "Am selben Tag", never "0 Tage".
- `POST /keeping/bulk` (MCP `mmm_set_keeping`) writes both for many recipes/ingredients at once, answering `id`, `type`, `ok` plus an error list (~12 tokens/item instead of ~500). Per-item errors `not_found`, `wrong_type`, `missing_id`, `no_fields`; an invalid `storage_type` rejects the request.

**Tips that name a recipe** (4.46.0, BUS-184, site owner: automatic, no hand-picked field). A blog post (`post`) that links a recipe page (absolute or root-relative `href` on this host, via `url_to_postid()`) or embeds it with `[mmm_recipe_embed id=""]` (ID or slug) gets one row `_mmm_tip_recipe` (`Mixmymeals_Recipe::META_TIP_RECIPE`) per recipe — on the **post**, so a query by value finds them. `recipe_ids_in_content()` reads, `sync_tip_links()` writes only differences (`wp_after_insert_post`, not revisions/autosaves; `register_tip_links()`), `maybe_backfill_tip_links()` reads every post once per `TIP_LINKS_VERSION` (option `mixmymeals_tip_links_version`, `init` 100). Recipes a ranking shortcode lists do not count (that list moves with the figures). Reader `tip_posts( $recipe_id, $limit, $category_slugs )`: published, unprotected, newest first. Shown by `[mmm_recipe_tips post_id="" limit="3" categories="" title="" heading="h2" excerpt="1"]` → `section.mmm-recipe-tips` › `__title` (only with posts), `ul.__list` › `li.__item` › `a.__link`, `p.__excerpt`; '' without posts or on a locked recipe. Placed in Elementor's recipe template with `categories="kochtipps,ernaehrungstipps"`. Test `tools/recipe-tips-test.php`.
