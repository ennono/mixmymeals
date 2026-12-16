=== MixMyMeals ===
Contributors: frickemedia
Tags: meal planning, recipes, shopping list, nutrition, meal plan
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 4.46.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build recipes, plan weekly meals and generate shopping lists — with a frontend planner and nutrition data.

== Description ==

MixMyMeals is a meal-planning toolkit for WordPress. It lets you manage a recipe
and ingredient database, assemble weekly meal plans, and automatically generate
categorised shopping lists.

Visitors can build their own plan in a frontend planner, review the combined
shopping list and nutrition totals. A PDF of a plan is offered by the
separate add-on MixMyMeals Printer.

= Features =

* **Recipes** with step-by-step instructions, per-step ingredients and images.
* **Ingredients** with nutrition values (energy, fat, carbohydrate, sugars,
  fibre, protein, salt), configurable units and an optional price per 100 g.
  A unit states how finely it may be split — one number: 1 for whole ones
  only, 2 for halves, 4 for quarters — so a recipe asks for half a tin
  instead of an arbitrary fraction of one.
* **Meals & meal plans** spanning any range of weekdays, grouped by meal type
  (breakfast, lunch, dinner, snack), with per-day calorie totals.
* **Shopping list generator** that scales ingredient amounts to the chosen
  servings and groups items by ingredient category. Quantities are rounded up
  once over the whole plan, so two recipes each needing half a tin buy one
  tin, not two.
* **Nutrition in context**: every figure can be shown against a reference
  intake for an average adult (2 000 kcal), laid out like the panel on a food
  packet — on recipes, on plans, in the PDF and in the subscription mails,
  all quoting the same numbers. The values are configurable.
* **Products**: the concrete, branded articles an ingredient can be bought as,
  each with the figures its packet states and a note saying where they came
  from. One of them can supply the ingredient's nutrition, and the ingredient
  page lists them all side by side.
* **Product choice**, on a plan and on a dish: for every ingredient that comes
  in more than one product, what picking each of them would do to all seven
  nutrition figures. Per day and person on a plan, under the shopping list
  where the decision is made; per serving on a meal or recipe, where the
  portion itself is the unit.
* **Frontend planner** for logged-in users and (optionally) guests, with a
  server-side cart, live day totals and configurable size limits.
* **PDF export** of a meal plan — overview, shopping list and all recipes —
  through the add-on MixMyMeals Printer, which hooks its button into the
  plan's action row (`mixmymeals_meal_plan_actions`).
* **Meal-plan e-mail subscriptions** with GDPR-friendly double opt-in, and
  placeholders for the day's nutrition, a breakdown per dish and the plan's
  daily average.
* **Frontend admin panel** on plan and recipe pages (admins only): set to
  draft or trash without leaving the page. Add-ons can contribute their own
  actions to it.
* **Social publishing** is available separately as the MixMyMeals Social
  add-on (Instagram and Pinterest). This plugin makes no external API calls
  of its own.
* **SEO built in**: schema.org Recipe markup for Google rich results (rating,
  nutrition, steps), ItemList for plans, Open Graph / Twitter Cards.
* **Related recipes** (“goes well with” / “fits with”) and a “featured in
  these plans” section on recipe pages.
* **Recipe ratings & reviews** (logged-in users and newsletter subscribers)
  with moderation.
* **Community meal photos**: visitors upload photos of their cooked meals,
  reviewed before publication; embedded EXIF/location data is stripped.
* **Configurable visitor-input notices** on all forms (ratings, photo upload,
  subscription, plan creation).
* **GDPR tooling**: personal-data exporters and erasers, suggested privacy
  policy text, consent records, clean uninstall with optional data removal.
* **REST API** covering recipes, ingredients, units, plans, meals, recipe
  search and publishing — automation-ready, including an AI-friendly
  one-call meal-plan builder.
* **JSON recipe importer** for administrators.

== Installation ==

1. Upload the `mixmymeals` folder to `/wp-content/plugins/`, or install the ZIP
   via Plugins → Add New → Upload Plugin.
2. Activate the plugin through the "Plugins" screen in WordPress. Permalinks
   are flushed automatically.
3. Open Settings → MixMyMeals and configure the basics on the General tab
   (slugs, public planner mode, limits).

== Frequently Asked Questions ==

= Does it require any external service? =

No. This plugin makes no external requests at all — everything runs against
your own WordPress database. Social publishing, which does talk to the Meta
and Pinterest APIs, lives in the separate MixMyMeals Social add-on and only
acts when a user connects their own account there.

= Can visitors create meal plans without an account? =

Yes, if you enable "public mode" in the settings. You can additionally save
visitor-created plans as drafts and rate-limit them per hour.

= Which third-party libraries are bundled? =

None since 3.61.0. dompdf, which the PDF export needs, moved into the
MixMyMeals Printer add-on together with the export.

= Is it GDPR-compliant? =

The plugin ships double opt-in subscriptions with consent records, WordPress
personal-data exporters/erasers, a suggested privacy-policy text, EXIF
stripping for visitor photos and a clean uninstall. Review the suggested
privacy text under Settings → Privacy after installation.

== Changelog ==

= 4.46.0 =

Added:
* Recipe pages can show the cooking and nutrition tips that link or embed
  the recipe: shortcode [mmm_recipe_tips], filled automatically when a post
  is saved (existing posts are read once).

= 4.45.1 =

Fixed:
* Recipe schema: the author has no url while author pages are switched off
  (the address showed the start page).

= 4.45.0 =

Added:
* Ingredient pages with fewer recipes than a threshold (Ingredients tab,
  "Search engines", default 3) are noindex, follow and leave both sitemaps.
  They are indexed again by themselves once enough recipes use them.
* Recipe list in wp-admin: column "Image"; the block editor warns while a
  recipe has no featured image.

Changed:
* Recipe schema: the author is a Person (name, author page, website and
  profiles) where the recipe names one, else the site as before.
* Recipe schema: keywords also come from categories and diets, so recipes
  without tags have keywords too.

= 4.44.0 =

Changed:
* A meal page names its recipe as canonical address (core and Yoast)
  instead of noindex, so the links from every plan count for the recipe.
  A meal whose recipe has no page (hidden, unpublished, protected) or whose
  plan has a password stays noindex, follow.
* Meals are left out of both sitemaps (core and Yoast).

Added:
* [mmm_recipe_link_for_single_meal label=""]: a link from the meal to its
  recipe ("Zum Rezept"), a.mmm-meal-recipe-link; empty when there is no
  recipe page or the plan is locked.

= 4.43.2 =

Changed:
* [mmm_meal_plan_category_switcher] groups its links: the categories in
  div.meal-plan-switcher__group--categories, "Individual" and "My plans"
  in div.meal-plan-switcher__group--visitors, so a theme can set the
  visitors' plans apart.

= 4.43.1 =

Changed:
* "My plans": the note under the switcher is one short line ("Nur in
  diesem Browser gemerkt."), and "Forget this list" is a link (to the
  archive) instead of a button.

= 4.43.0 =

Added:
* "My plans" in the plan archive's switcher: plans saved in the planner
  are remembered in the visitor's browser (localStorage mmm_my_plans_v1,
  at most 50), without an account or a cookie. The link lists exactly
  those plans (?mmm_mine=), unlisted ones included, drafts and
  password-protected plans not; the view is noindex. The IDs are never
  stored on the server; plans deleted since are forgotten by the browser.
  "Forget this list" clears it. Named in the privacy-policy section.

= 4.42.0 =

Changed:
* A meal photo is now shown with the rating it was sent with, in
  [mmm_recipe_reviews], instead of in a separate gallery. Photos stored
  earlier are linked once to their uploader's rating; photos without a
  rating stay listed in /audit (photos_without_rating).
* The privacy-policy section says that a photo is shown with its rating,
  under the name given there.

= 4.41.0 =

Added:
* Personal-data export and erasure now cover the e-mail send log, the
  suppression list (exported; kept on erasure and reported as retained,
  since it is what stops further mail) and meal plans saved under an
  account (deleted with their meals; plans of editorial accounts are kept
  and reported as retained).
* Mixmymeals_Shortcodes::tracking_private_params(): the query parameters
  that must never reach the web analytics (access codes, subscription
  tokens), read by the theme before the Matomo code.

Changed:
* The photo eraser deletes a person's meal photos instead of only removing
  the name beside them.
* Recipe ratings are stored without IP address and user agent; those of
  older ratings are cleared once, on the first wp-admin page view after
  the update. The privacy policy section says so.
* Cleanup report: lines for items deleted on erasure requests and for
  ratings cleared of IP address and user agent.

= 4.40.4 =

Fixed:
* Meal photos: embedded metadata (EXIF including GPS location) is now
  removed from the uploaded file before WordPress makes any copy of it.
  With ImageMagick it used to stay in the image, and the unscaled original
  of a large photo was never cleaned. The orientation is kept.
* Photos already stored are cleaned once, on the first wp-admin page view
  after the update.

= 4.40.3 =

Fixed:
* The meal planner's cookie (mixmymeals_cart_uuid) was set for every
  visitor on the first page view, because the menu badge reads the planner
  on every page. It is now set only once something is put into the
  planner; reading an empty planner sets none.
* Privacy policy section: says when the planner cookie is set.

= 4.40.2 =

Changed:
* A photo of a meal now comes only with a rating. Recipe page: a logged-in
  visitor rates and may add a photo in the same submit; once rated, there
  is no form any more. Subscribers: the rating form from the mail takes the
  photo alongside the stars, and the mails link only "Rate".
* Older "upload your photo" links still work: the upload page shows the
  rating form with its photo field instead.
* The photo gallery shows only the photos; the upload button is gone.
* /audit (scope recipes): new group photos_without_rating lists the photos
  sent without a rating by the same person, from before this change.

= 4.40.1 =

Changed:
* Recipe page: the rating form is its own shortcode, [mmm_recipe_review_form].
  It shows only to a logged-in visitor who has not rated the recipe yet;
  guests no longer see a log-in prompt, and the reviews no longer appear
  twice (the theme's comment list is not needed any more).
* Photo gallery: the "Upload your photo" link shows only to logged-in
  visitors, the only ones the upload page takes without the link from a
  subscription mail. Without photos and without that link the gallery
  prints nothing.

Fixed:
* One rating per recipe and account is now enforced when the rating is sent.

= 4.40.0 =

Changed:
* Recipe archive filters: instead of six rows of pills, a few quick filters
  and an "All filters" button that opens a window with every row, grouped
  (diet, time, nutrition, sorting). Without JavaScript it opens in place.
* Settings → Recipes → Filters in the archive: which choices are quick
  filters, and for each row whether it sits in the window, is always
  visible or is not offered.

= 4.39.5 =

Fixed:
* Critical error on every page of sites where another plugin asks for the
  current user before WordPress has set up its rewrite rules: 4.39.4's check
  whether a request is addressed to the MCP endpoint called rest_url(),
  which needs them. The address is now built without it.

= 4.39.4 =

Security:
* Remote MCP: programs may only be registered with return addresses on
  claude.ai, claude.com or the user's own computer (filter
  `mixmymeals_mcp_redirect_hosts`); checked again on every authorization, so
  a program registered earlier with another address is refused. Stops a
  stranger from registering a program named "Claude" and collecting a key
  through a consent link.
* The generic `wp_*` tools reach only posts, pages and the plugin's own
  content types and their taxonomies — no users, settings or other REST
  collections, whatever the account behind the key may do.
* A key logs its account in on the MCP route only, and the route is now
  checked where WordPress decides it (`rest_pre_dispatch`): until now an
  address like `…/mcp?rest_route=/wp/v2/users` passed the address check and
  ran another route with the key's rights.

Fixed:
* `wp_get_posts` without `post_type` asked for the non-existent route
  `/wp/v2/post`; the default is `posts` now.

= 4.39.3 =

Added:
* Remote MCP: the profile screen shows administrators the last ten requests
  the endpoint turned away in the past day (time, host, reason: no key,
  unknown, expired, revoked …), to tell why a connected assistant gets no
  access. No token is kept.

= 4.39.2 =

Fixed:
* Remote MCP: claude.ai stopped after the consent page because the answer
  named the www host as `iss` while the client had discovered the issuer
  without it. The metadata on the twin host now names an authorize address
  on that host, which forwards to the home host with `mmm_iss`, and the
  answer returns exactly that issuer.

= 4.39.1 =

Fixed:
* Remote MCP: a connector entered without "www." (or with it, where the site
  lives without) failed, because the server named the resource on the home
  host and MCP clients stop when it differs from the address they were given.
  Resource and issuer now follow the host the request came in on, as long as
  it is the home host or its www twin; the consent page stays on the home
  host, where the login cookie is.

= 4.39.0 =

Added:
* Remote MCP server: the plugin's tools for AI assistants are served by the
  plugin itself at `/wp-json/mixmymeals/v1/mcp` (MCP Streamable HTTP, JSON
  answers, no stream), so Claude can use them from claude.ai, the phone app
  or Claude Code without a local server. Every tool is a WordPress ability
  (`mixmymeals/…`, core's Abilities API) that dispatches the plugin's own REST
  route; definitions in `includes/lib/mcp-tools.json`. No other plugin needed.
* OAuth 2.1 for it: discovery under `/.well-known/oauth-protected-resource`
  and `/.well-known/oauth-authorization-server`, dynamic client registration,
  consent page after the WordPress login (editors and administrators only),
  PKCE S256, rotating refresh tokens, revocation. Tokens are stored as hashes
  and open the MCP endpoint only. Application passwords keep working there.
* Profile screen: section "AI assistants (MCP)" with the server address and
  the account's connections, each of which can be ended.
* Privacy policy item while a connection exists; expired tokens and unused
  registrations are pruned daily (cleanup report line).

Changed:
* `mmm_upload_image` takes `url` or `attachment_id`; the local `file` path of
  the old stdio server is gone. Instagram and Pinterest tools are not served
  (they belong to the Social add-on).

= 4.38.0 =

Removed:
* The review of stored zeros in nutrition fields (BUS-137): `/audit`'s
  group `nutrition_legacy_zeros`, the review mark
  `_mmm_nutrition_zeros_reviewed` and `POST /nutrition-zeros/review` (MCP
  `mmm_review_nutrition_zeros`). All 214 entries were checked on the live
  site; four implausible zeros were emptied, the rest are real. Nothing
  changes on public pages.

= 4.37.1 =

Removed:
* The ingredient list view "Check zeros" and the notice with the tick "The
  zeros are correct" from 4.37.0 (site owner's decision: the zeros are
  reviewed through the REST endpoint instead). Saving a changed figure still
  sets the review mark.

= 4.37.0 =

Added:
* Review mark for stored zeros in nutrition fields (BUS-137, part B):
  `_mmm_nutrition_zeros_reviewed` is set by `POST /nutrition-zeros/review`
  (`ids`, `dry_run`; MCP `mmm_review_nutrition_zeros`) and by any save of
  the nutrition box or a product row that changes a figure — not by a save
  that changes nothing. Read by `/audit`'s `nutrition_legacy_zeros` through
  `Mixmymeals_Ingredient::legacy_zeros()`. No screen of its own (site
  owner's decision); nothing changes on public pages.

= 4.36.0 =

Changed:
* Cooking mode: one link "Switch recipe" instead of the list of the meal's
  other recipes. It opens the next recipe of the same meal in the cooking
  mode, after the last one the first again (BUS-133). `data-cook-slot` is in
  that cycling order; markup `a.mmm-cook-mode-switch` (icon
  `svg.__icon`, `span.__text`) in `nav.mmm-cook-mode-slot`, centred.

= 4.35.2 =

Fixed:
* Cooking mode: the list of the meal's other recipes is aligned with the
  step above it instead of the left edge.

= 4.35.1 =

Changed:
* Cooking mode: the other recipes of the meal stand below the step, above
  the buttons, one per line (BUS-133).

= 4.35.0 =

Changed:
* `[mmm_meal_slot_nav]` lists the other recipes of the same meal as "Also in
  this meal: A · B" instead of previous/next with "Recipe 2 of 3"
  (BUS-133). New markup: `span.mmm-meal-slot-nav__label`,
  `ul.mmm-meal-slot-nav__list` › `li.__item` › `a.__link`.

Added:
* The cooking mode lists the same recipes above the steps, so a cook can
  switch at any step, not only at the last (`data-cook-slot`,
  `nav.mmm-cook-mode-slot`). The Matomo event `cook_next` covers both ways.

= 4.34.0 =

Removed:
* The fallbacks to pre-taxonomy data (BUS-137, release 2), after /audit
  showed nothing left that used them: diets are read from the `mmm_diet`
  terms only (no more `_mmm_diet_type` / `_mmm_product_diet_type`), a unit's
  step only from its divisor (no more `_mmm_is_indivisible`), the author box
  only from the `mmm_author` term (no more per-post `_mmm_author_*`). The
  one-off migrations of the unit flag and the author fields are gone, and so
  is the REST registration of `_mmm_diet_type`. The old rows stay in the
  database; the `legacy_reads_*` groups of /audit keep listing them.

Fixed:
* The author box's "Link Text" field read the old per-post meta, so for an
  author stored as a term it showed empty, and saving the recipe or plan
  cleared that author's link text everywhere.

= 4.33.0 =

Added:
* /audit measures where old data is still read (BUS-137, release 1 of the
  clean-up; read only, nothing changes on the site): `legacy_reads_diet`,
  `legacy_reads_indivisible`, `legacy_reads_author`, and
  `nutrition_legacy_zeros` — stored zeros in nutrition fields that may be
  blanks from before 3.52.0, with reasons for suspicion and reach.

= 4.32.0 =

Added:
* /audit (scope plans) reports meals that silently show something other than
  planned (BUS-138): `meals_diet_fallback` (a diet choice the recipe no longer
  offers, with what applies now) and `meals_recipe_missing` (recipe deleted,
  in the trash or unpublished). The plan's Meals box notes both in the
  meal's row. Nothing is corrected automatically, and saving the plan without
  touching the diet keeps what the meal was planned as.

= 4.31.0 =

Changed:
* A product's nutrition counts all or nothing (BUS-135). A reference product,
  a pinned product or the product a meal's diet picks that states at least
  one figure now supplies all eight; a figure it leaves empty stays open and
  is no longer taken from the ingredient. A product that states none (only
  price or package) leaves the ingredient's figures in force. /bulk-update
  reports every nutrition key as `shadowed` under such a reference, and
  /missing (mode effective) lists the figures it leaves empty. The meal's
  nutrition calculator previews a product exactly as pinning it would count.

Fixed:
* Ingredient screen: the nutrition fields showed the reference product's
  figures, so every save copied them into the ingredient and its own figures
  were lost (BUS-136). The fields now show the ingredient's own figures and
  are greyed out while a reference product supplies the nutrition, with a
  note naming it; switching the reference in the Products box toggles them
  without reloading.

= 4.30.2 =

Changed:
* Release that brings 4.29.0 (paging between the recipes of one meal) and
  4.30.x (nutrition filters in the recipe archive) together.

= 4.30.1 =

Fixed:
* Settings → Recipes: the steps of the archive's nutrition filters now have
  their input fields (they were registered but not drawn).

= 4.30.0 =

Added:
* Recipe archive: filter by energy (up to …) and protein (from …), per
  serving or per 100 g, and sort by either. Steps per figure and basis on
  the Recipes settings tab. Recipes whose figure is incomplete stay out;
  with a diet chosen, the figures are those of the dish cooked for it.
  Such pages are noindex.

= 4.29.0 =

Added:
* Paging between the recipes of one meal (the meals of a plan on the same
  day with the same meal type): `[mmm_meal_slot_nav]` on the meal page, and
  "Continue with …" at the end of the cooking mode, which opens the next
  meal's page with the cooking mode already open. Links keep the page's
  servings and access code. New Matomo event "Cooking mode: next recipe".

= 4.28.2 =

Fixed:
* Nutrition calculator: at another amount the reference-intake column
  follows the recalculated serving column, and that column keeps its
  footnote marks.

= 4.28.1 =

Fixed:
* The meal's nutrition calculator is now the meal's nutrition table with a
  field for the grams eaten; its serving column follows the field live, and
  a reset link brings the table back as printed; its figures
  come from the table's own calculation (per serving of the recipe,
  saturates included) instead of a sum of its own. Below it the products the
  figures rest on (pinned, default, chosen by the diet, or assumed as the
  least favourable where the diet leaves it open); where an ingredient comes
  in other products, choosing one moves that column. Replace
  [mmm_meal_nutrition_table_for_a_single_meal] with it rather than placing
  both.

= 4.28.0 =

Added:
* Recipes take a finished weight (Details box, REST/MCP `finished_weight`):
  what the whole recipe weighs when done, e.g. a loaf after baking. It
  replaces the sum of the ingredients wherever a weight is divided by —
  per 100 g, traffic light, serving weight, meal calculator, plans — and
  outranks cooking factors. The nutrients stay those of the ingredients. The
  note under the nutrition table names both weights.

= 4.27.0 =

Changed:
* Recipe list: energy per serving, the main figures per 100 g and the note on
  incomplete nutrition data share one column "Nutrition". The servings
  column is gone. A new column "Hidden" ticks recipes hidden from listings.
* Recipes and meal plans hidden from listings are now noindex, follow and
  left out of the sitemaps (core and Yoast).
* A hidden recipe has no page of its own any more: visitors get a 404, it is
  seen only as a meal on a plan. Links to it are left out (planner, week at a
  glance, preparation notes, "goes well with", photo wall, embeds, the plan's
  structured data). Hidden plans keep their page.

= 4.26.0 =

Added:
* REST: recipes and meal plans read and write `unlisted` (create, update,
  /meal-plans/build). Omitting it leaves the flag alone. The public lists
  /recipes and /meal-plans leave unlisted posts out, like password-protected
  ones; editors still see them. MCP 5.9.0 passes it on.

= 4.25.4 =

Changed:
* Recipe steps: where an ingredient row names a product, a short note under
  "Not an option here" says the exclusions apply only to diets that product
  does not meet.

= 4.25.3 =

Changed:
* A meal plan with a featured image of its own shows that image on its
  cards, embeds and [mmm_meal_plan_collage] instead of the mosaic of recipe
  pictures. Plans without one keep the mosaic.

= 4.25.2 =

Changed:
* The notes block under the page ([mmm_nutrition_notes]) also explains the
  mark of the product comparison ("³ Das Rezept geht von diesem Produkt
  aus." / "Der Plan …"), in number order with the table's notes, wherever
  the comparison stands on the page.

= 4.25.1 =

Fixed:
* Two footnote marks on one heading ("¹,²"): the comma between them stands
  at the height of the digits (raised with <sup>), not above them; the cell
  labels of the phone layout use a thin space instead.

= 4.25.0 =

Changed:
* Footnote marks are superscript numbers (¹, ², ³) instead of asterisks,
  counted once for the whole page: the notes under the nutrition table and
  the mark in the product comparison no longer share a sign. The theme's
  legend under the comparison takes its number from the mark.

= 4.24.0 =

Added:
* "Of which eaten" per ingredient row of a recipe: for oil to deep-fry in,
  a bay leaf taken out and the like, the amount that ends up in the dish.
  Only that part counts for nutrition, weight per serving, traffic light,
  coverage and product comparison; shopping list, packages and costs keep
  the full amount. Ingredient lists add "(of which 20 ml eaten)". REST/MCP
  `eaten` on step ingredient rows.
* Recipe, meal and plan nutrition tables name such ingredients in a footnote
  ("Only the part eaten is counted (Frying oil: 20 ml of 200 ml)"), with its
  own switch per table under Settings.

= 4.23.0 =

Changed:
* A meal's servings move in the portion step of the people (quarters by
  default), in the planner, the Meals box, the meal screen and REST/MCP:
  1 + 0.75 portions are 1.75 servings, no longer rounded up to 2.
* Less eaten lowers the meal: unticking somebody, a smaller portion for one
  meal, a smaller usual portion or a person removed take the servings down
  by as much as the floor drops; a surplus somebody planned stays. More
  eaten still raises them only as far as the floor.

= 4.22.0 =

Added:
* A meal page's servings field sets the servings of that page only
  (?mmm_servings), also below what the plan's people eat, down to one. The
  shopping list, Bring! and the plan page keep the plan's amounts; nothing is
  saved. While the page shows its own number, "As in the plan: 4 servings"
  leads back. A difference brought from the plan page is kept.

Changed:
* The planner's day total no longer shows only the person chosen above the
  figures. Where the people eat differently it is a span from the one who eats
  least to the one who eats most ("1,800–2,700 kcal"), and a rating that does
  not hold for everybody names whom it holds for ("too much (Person 2)").

= 4.21.4 =

Fixed:
* A meal's nutrition table, traffic light and hero state the recipe's figures
  per serving, as the plan, the mails and the meta description do. The table
  no longer scales the amounts to the meal's servings, whose rounding to
  whole units gave slightly different figures (488 instead of 486 kcal) that
  also moved with the servings parameter. Reverts the hero change of 4.21.3.

= 4.21.3 =

Fixed:
* A meal's energy chip in the hero reads the meal's own figures, scaled to its
  servings like its nutrition table, instead of the recipe as written. Both
  now show the same kcal per serving (before: 486 in the hero, 488 below).

= 4.21.2 =

Changed:
* The equipment hero shows the piece's categories as chips beside the recipe
  count, so they wrap in one row instead of standing below the hero.

= 4.21.1 =

Changed:
* The equipment index prints each recipe count in brackets: "Bräter (1)".

Fixed:
* German: the equipment chip read "In 1 Rezepten"; it now says "In 1 Rezept"
  and "In 3 Rezepten".

= 4.21.0 =

Changed:
* Equipment is a top-level admin menu of its own, like Ingredients: All
  Equipment, New Piece Of Equipment, Categories. It used to hang under
  Recipes.

Added:
* `/audit` group `recipes_equipment_unassigned`: recipes whose steps name a
  piece of equipment they do not list, with the matching word and sentence.
  Each piece can carry further names ("Pürierstab" for the hand blender) in
  the new box "Names in recipe texts" and as REST `match_terms`. A piece
  offered as a choice anywhere in the recipe ("pan or wok") does not count.
* Equipment has its own settings tab again (Settings → Equipment): address,
  archive introduction, recipe counts in the index, hiding unused equipment,
  how many recipes and related pieces an equipment page lists, the affiliate
  disclosure. Option names are unchanged.
* Shortcodes for equipment templates: `[mmm_equipment_archive_description]`
  (the archive introduction, stored for years but never printed),
  `[mmm_equipment_count]`, `[mmm_equipment_category_nav]`,
  `[mmm_equipment_popular]`, `[mmm_equipment_recipe_count]`,
  `[mmm_equipment_categories]` and `[mmm_equipment_used_with]` (other
  equipment the same recipes need). `[mmm_equipment_index]` takes `counts`,
  `hide_unused` and `category`, and its groups carry anchors.

Fixed:
* The recipe count in the equipment hero stopped at 24.
* An equipment page could list fewer recipes than its count said: the list
  searched the serialized meta (missing IDs stored as strings, at most 100
  recipes, cached for an hour). List and count now read the same pass.

= 4.20.1 =

Removed:
* Five shortcodes nothing used any more: `[mmm_meta_for_posts_in_meal_plan_archive]`
  (same row as `[mmm_meta_for_a_single_meal_plan]`),
  `[mmm_feature_image_for_a_single_recipe]` (a theme prints the featured
  image itself), `[mmm_latest_plan_title]`,
  `[mmm_random_recipe_title_from_latest_plan]` and
  `[mmm_random_recipe_image_from_latest_plan]` (superseded by
  `[mmm_latest_plan_teaser]`), with the three methods of
  `Mixmymeals_Meal_Plan` behind the last three.

= 4.20.0 =

Added:
* The author box in parts, for templates that lay it out themselves:
  `[mmm_author_label]` ("Recipe by" / "Plan by"), `[mmm_author_name]`,
  `[mmm_author_text]`, `[mmm_author_image_id]` (attachment ID) and
  `[mmm_author_link]`. They work on recipes, meals (crediting the recipe)
  and plans, take `id`, and print nothing where there is nothing to say.
  `[mmm_recipe_author_box]` and `[mmm_meal_plan_author_box]` stay and read
  the same answer.

= 4.19.0 =

Added:
* Setting "Measures on shopping lists" (Language → Amounts and shopping
  costs): spoons, pinches and cups can be summed into the line's weight —
  "Olive oil 54 g" instead of "1× tsp + 5× tbsp + 0.5 g". Off by default;
  units bought whole stay counts, ingredient lists keep their spoons.
* Density (g/ml) on ingredients: one bought by volume shows millilitres or
  litres on shopping lists, in their breakdown and in Bring! — "Olive oil
  59 ml", "Milk 1 l". Nutrition, costs and portions stay in grams. REST
  `density` on ingredients, `/bulk-update`, `/missing?field=density`.

= 4.18.4 =

Changed:
* REST `/audit`: `ingredients_products_without_reference` names for each
  ingredient the number of published plans it reaches, most first — setting
  a reference changes the figures of every recipe using it.

= 4.18.3 =

Added:
* REST `/audit` reports what shopping lists and shopping costs lack:
  products without a package weight or price, ingredients whose units may
  be packages, and ingredients without a price on published plans — each
  entry with the number of published plans it affects, most first.
* REST `/missing` knows `package_weight` (products) and `package_unit`
  (units of ingredients a shopping list has no package for).
* REST `/bulk-update` writes a product's package weight, package price and
  source, and marks units as bought whole (`type: unit`, `is_package`).

= 4.18.2 =

Changed:
* Shopping lists name a product only where the recipes chose it — pinned
  in the recipe or decided by the meal's diet. An ingredient's reference
  product is no longer named, though it still decides packages
  ("1× Packung à 500 g") and the shopping costs.

= 4.18.1 =

Fixed:
* A shopping-list line bought in a product's packets named the product
  twice — in the amount and behind it. The amount now reads "1× Packung
  à 500 g"; the product stays named behind it.
* No "(≈ 500 g)" behind a single package: "à 500 g" says it already.

= 4.18.0 =

Added:
* Units can be marked "Bought whole" (tin, jar, pack) on the ingredient;
  REST and MCP `is_package`.
* Shopping lists are bought in packages: a product with a package
  weight (pinned, else the reference, where the whole plan agrees) is
  bought in its packets, "2× Brand Tomatoes à 400 g"; otherwise a unit
  bought whole is the package. Lines left open by a diet, or where the
  recipes use different products, never name a product's package.
* Setting for lines mixing packages and grams: list both (default) or
  round up into packages. Rounding changes what is bought — list, mail,
  PDF and Bring! follow one number; Bring! gets no brand.
* How much of an amount each place shows — ingredient lists, shopping
  list, teaser, mails, PDF: count, with the weight of a package, with
  the total weight. Defaults are what each showed before.
* Shopping costs under the shopping list of a plan and of the planner,
  following what is bought (whole packages) or what the recipes need
  (setting); "from …" where prices are missing. The price per serving
  is unchanged.

= 4.17.1 =

Fixed:
* A plan's price per serving is weighted by the servings each meal is
  cooked for — a meal for six no longer counts as much as one for one.
* Recipes with missing prices are no longer silently left out or
  under-priced: the plan's price then reads as a lower bound, "from
  3.20 €" (chip text "Price, prices missing").
* The price is read from the plan's rows, so it follows the meal's diet
  and works for plans that are not saved yet.

= 4.17.0 =

Changed:
* Amounts read the same everywhere — ingredient lists, step lists,
  shopping lists and their breakdown, teasers, mails and the recipe's
  backend shopping list: counts as "2× Dose", halves and quarters as
  fractions ("1½× Dose"), other decimals with at most one place, grams
  from 1000 g as kilograms ("1,2 kg"), and an amount without a unit as
  its weight only. One formatter,
  `Mixmymeals_Ingredient_Amount::format_text()` / `format_units()`;
  the former methods forward to it.
* Bring!, schema.org and REST keep their machine-readable amounts.

= 4.16.1 =

Changed:
* Tested up to WordPress 7.2.
* Scripts no longer call `jQuery.trim()`, which jQuery 3.5 deprecated and
  jQuery 4 removes; WordPress 7.2's jQuery Migrate 3.6.0 prepares that
  switch.

Fixed:
* Plugin Check: the plan card's picture count is cast where the check
  can see it, the one error left in the package.

= 4.16.0 =

Changed:
* Subscription mails of a plan with several people print the day's
  nutrition per person ("Person 2"), each from that person's meals and
  portions and against their reference intakes. A plan of one person at
  other portions shows that person's figures.

= 4.15.0 =

Added:
* Public readers for the selections the theme's Elementor loops mirrored:
  `Mixmymeals_Ratings::top_rated_args()`, `Mixmymeals_Recipe::index_ids()`,
  `Mixmymeals_Ingredient::index_args()`, `Mixmymeals_Equipment::index_args()`.
  The four shortcodes use them too, so loop and shortcode cannot drift apart.

= 4.14.0 =

Added:
* Disclosure beyond the pages: recipes name their sponsor in schema.org
  (`sponsor`); the REST API reads and writes `disclosure` on recipes and
  plans (type, sponsor; plus the shown label); subscription mails label a
  sponsored or guest plan at the top and each such dish in the meal list.
  Templates may place `{{ disclosure_html }}` themselves; otherwise it goes
  above their content.

= 4.13.3 =

Changed:
* The room left below a daily maximum ("noch 30,0 g frei") is worded by one
  method, `Mixmymeals_Meal_Plan::nutrition_room_text()`, which the planner's
  tiles and the PDF of MixMyMeals Printer 3.2.1 both call.

= 4.13.2 =

Fixed:
* A unit added in the units table of an ingredient is no longer created
  twice when the block editor saves a second time without reloading.

= 4.13.1 =

Fixed:
* Ingredient lists of recipes and meals no longer state an amount twice
  ("250 g (250 g)", "3 EL (10 g)"): the amount alone is printed. An
  ingredient used in different units across the steps is summed per unit
  ("2 EL + 50 g") instead of adding both numbers under the first unit.
* The ingredients under each step are read from the same scaled list and
  worded the same way: no "à 50 g (≙ 250 g)" any more, a gram amount is no
  longer turned into pieces, and on a meal page the step rows follow the
  meal's diet like the ingredient list does.

= 4.13.0 =

Added:
* Matomo campaign parameters on the links in subscription e-mails (Matomo
  tab, "Links in subscription e-mails": switch, campaign name, keyword with
  {mail} and {plan_id}). Matomo then counts visits that come from the mails,
  per kind of mail (`mtm_kwd` = the template, e.g. `each-day`, or `message`),
  never per subscriber: only links to this site are tagged, and none that
  carries the subscription's token (rating, photos, confirm, unsubscribe).
  The mailer takes a `link_filter` for this. The privacy section gets a
  paragraph while it is on.

= 4.12.0 =

Added:
* Individual messages to subscribers: the subscription's edit screen has a
  box "Messages" (subject, text, "Send message"; row action "Send message"
  in the list). Only for a running (confirmed) subscription while
  subscriptions are on and the address is not on the suppression list —
  pending and finished records are kept as proof of consent, not for
  writing to. The mail uses its own template `message.html` (theme first,
  plugin fallback; filter `mixmymeals_subscription_message_template`)
  inside the shared layout, with the unsubscribe link and the
  List-Unsubscribe header. Each message is recorded on the subscription
  (time, sender, subject, text, outcome; at most 50) and in the send log,
  exported with the subscription and deleted with it. The privacy section
  says so.

Fixed:
* Every mail that fails is now entered in the send log with its reason:
  the hourly limit per address and the mail system's own error message
  ("The mail system refused the mail: SMTP Error …") left no trace before.
  A failed message to a subscriber names its reason in the notice and in
  the subscription's history, also where the send log is switched off.

= 4.11.2 =

Fixed:
* A mail whose template cannot be found is now entered in the send log as
  failed, naming the template ("Template not found: each-day.html"), instead
  of leaving no trace. The drip retries such a slot every 15 minutes; the log
  keeps one row per recipient, subject and template and counts the attempts.

= 4.11.1 =

Changed:
* [mmm_planner_nutrition] no longer folds anything away: heading, tiles and
  the plan table stand open. Both disclosures (`mmm-planner-nutrition__fold`,
  `mmm-planner-nutrition__details`) date from the narrow sidebar; the box now
  sits below the planner at full width.

= 4.11.0 =

Added:
* [mmm_plan_start] takes `category` (recipe category slugs or IDs,
  comma-separated): the categories a suggested plan draws its meals from
  first; the rest of the recipes top up. Editors see a note when a category
  does not exist.

Changed:
* Without `category` a suggestion draws from every recipe. Until now the
  category `hauptgerichte` was built in; filter
  `mixmymeals_suggest_categories` still applies on top.

= 4.10.1 =

Fixed:
* [mmm_nutrition_notes] stayed empty on the live templates: Elementor
  renders a template embedded through the Template widget out of order. The
  shortcode now works out the current page's notes itself where nothing was
  collected yet, and reading no longer uses them up.

= 4.10.0 =

Added:
* Shortcode [mmm_nutrition_notes]: the footnotes of the nutrition tables
  above it (reference intake, cooking factor, traffic light, day rating,
  open packet), so a template can print them at the foot of the page. The
  table shortcodes for recipe, meal, ingredient and plan take `notes="0"` to
  keep their footnotes back for it; the marks stay on the table headings.
  Without the attribute nothing changes.

Removed:
* Shortcodes [mmm_disclaimer_for_a_single_recipe],
  [mmm_disclaimer_for_a_single_meal] and
  [mmm_disclaimer_for_a_single_ingredient], and the settings behind them
  (Recipes → "Recipe Disclaimer", "Also show on ingredient pages"). A notice
  under recipes, meals and ingredients belongs to the site's templates; a
  theme still printing one of these shortcodes shows its literal text.

= 4.9.1 =

Added:
* Shortcode [mmm_privacy_policy_date]: the date the privacy policy last
  changed, as plain text — the later of the policy page's own edit and the
  last change of the generated MixMyMeals section (settings, updates,
  translations). Attributes `format`, `post_id`.

Changed:
* The generated privacy-policy section names what the plugin keeps in the
  browser besides the planner cookie: shopping-list ticks (local storage)
  and the planner's start day (session storage).

= 4.9.0 =

Added:
* Matomo event when somebody opens the cooking mode on a meal page
  (tokens {recipe}, {recipe_id}, {meal_id}, {plan_id}, {steps}; value:
  number of steps).
* Matomo event when a recipe is added to the planner, from every plan
  button and the planner's recipe picker (tokens {recipe}, {recipe_id},
  {day}, {servings}, {count}, {source} = sheet/dialog/picker; value:
  servings or meals in the planner).
* Matomo events for a subscription requested (plan page form or while
  saving, {source} = form/save) and confirmed (link in the mail; needs a
  confirmation page, the event travels there once as ?mmm_ev=).

Changed:
* The Matomo events have a settings tab of their own (Settings → Matomo);
  the plan event moved there from Meal Plans, its settings kept.
* The recipe archive's filter parameters carry the plugin's prefix:
  ?mmm_diets=, ?mmm_time=, ?mmm_ingredients= instead of ?diaet=, ?zeit=,
  ?zutat=. Addresses with the old names are redirected (301).

= 4.8.2 =

Fixed:
* Recipe and ingredient rankings are cached per plugin version too, so an
  update that changes how a figure is computed shows in the lists at once
  instead of up to a day later.

= 4.8.1 =

Fixed:
* Cost per serving priced every unit at no less than one whole step per
  serving: 1 tbsp of oil in a dish for four counted as 1 tbsp per serving,
  likewise teaspoons, pinches, onions. It is now the whole dish divided by
  its servings, like the nutrition. Price chips, plan averages and price
  rankings drop accordingly.

= 4.8.0 =

Added:
* [mmm_recipe_ranking] takes max_cost: the highest cost per serving
  ("2,50" or "2.50"), e.g. "the richest in protein under 2,50 €". Only
  recipes whose every price is known take part; with a diet the cost is
  that of the dish as cooked for it.

= 4.7.1 =

Fixed:
* [mmm_recipe_ranking] with a diet names dishes that only hold it with
  other packets as a variant ("Königsberger Klopse (Variant: Vegan)"),
  instead of listing a meat dish under "Vegan" as if it were.

= 4.7.0 =

Added:
* Matomo event when a visitor saves a plan from the planner. Switched on
  and configured in Settings → Meal Plans → Matomo (category, action, name
  with {meals}/{days}/{people}/{plan_id}, value). Uses the site's own
  Matomo; the privacy section names the event while it is on.

= 4.6.1 =

Fixed:
* Shopping list details read "200 g for …" and "2× EL for …" instead of
  "200 × g for …", with locale decimals ("1,5× Dose").

= 4.6.0 =

Added:
* [mmm_ingredient_ranking] takes include="…" (ingredient IDs or slugs):
  ranks only the foods named, for hand-picked tables such as "foods rich
  in fibre". Without a limit it shows all of them. Editors see a line
  naming any that dropped out (figure not stated, not public).

= 4.5.1 =

Removed:
* The "To the planner" bar at the foot of the screen is no longer built by
  the plugin's script. A theme or page builder that wants one puts it in
  its own footer: any .mmm-cart-badge there is counted as before, and
  body.mmm-cart-empty still says when the planner is empty.

= 4.5.0 =

Added:
* Shortcode [mmm_ingredient_ranking]: published ingredients ranked by one
  figure per 100 g (protein, energy, fibre, salt …) as a two-column table,
  each food linked to its page. Attributes: by, order, limit (up to 50),
  category, exclude (ingredient IDs or slugs), exclude_category (category
  IDs or slugs), caption. Figures resolve through the reference product;
  ingredients without the figure stated stay out. Cached like the recipe
  ranking.

= 4.4.1 =

Fixed:
* Single facet views of the recipe archive (/rezepte/vegan/,
  /rezepte/unter-20-minuten/ …) name themselves as canonical address and
  og:url instead of /rezepte/, so they can rank. Combinations and searches
  stay noindex as before.

= 4.4.0 =

Added:
* Shortcode [mmm_recipe_ranking]: published recipes ranked by one figure
  per serving (protein, energy, fibre, salt, cost …), by preparation time
  or by shelf life, as a numbered list with the figure on every entry.
  Filters: diet, max_time, category; limit up to 50. Only recipes whose
  figure is complete take part (nutrition coverage, every ingredient
  priced — water and the like count as free). Cached for a day and
  discarded by any change to recipes, ingredients, units or products.

= 4.3.2 =

Fixed:
* The "visitor plans" view of the meal-plan archive lists plans saved
  from the planner again. They are unlisted since 4.0.0, and the view
  dropped them with every other unlisted plan; it now shows them, while
  the main archive, the search and the start page still leave them out.

= 4.3.1 =

Fixed:
* The weekday row on meal-plan archive cards lists the days in the plan's
  own order: a plan starting on Saturday reads Sat, Sun, Mon … instead of
  always beginning with Monday.

= 4.3.0 =

Added:
* Premium plans: a switch in the plan's "Access codes" box (REST/MCP
  `premium`). A premium plan opens with an access code only — in the address
  or typed into the field its page shows. It gets a random password nobody is
  told, so it stays out of listings, REST and search like any protected plan;
  its page offers the code field and no password field. Editors see it
  without a code. Switching it off makes the plan public.
* The MixMyMeals Printer (3.1.0) adds `[mmm_plan_pdf]`: on a premium plan the
  buyer downloads the plan as a PDF.

Changed:
* The code field's intro no longer mentions a PDF.

= 4.2.3 =

Fixed:
* The recipe archive loaded every ingredient, unit and product of each card
  one at a time to work out energy per serving (about 36 database queries per
  card). They are now loaded together, three queries per recipe.

= 4.2.2 =

Removed:
* The "Help under the code field" setting (Meal Plans tab). The code field
  prints no help line of its own; a note on how to reach the shop goes on the
  page in the editor.

= 4.2.1 =

Fixed:
* Settings → Meal Plans showed "Help under the code field" without an input:
  the field was not known to the field renderer.

= 4.2.0 =

Added:
* Access codes for meal plans sold as a PDF. A password-protected plan opens
  for whoever carries one of its codes in the address (?mmm_key=K7F2-9QXM-3T);
  every link to the plan and its meals carries the code along, share, mail
  and canonical do not. One code per buyer, created and revoked in the new
  "Access codes" box on the plan screen or over REST (/access-keys).
* The locked plan asks for the code (the password stays behind a fold);
  [mmm_access_code] puts the field on a page of its own. Typing is forgiving
  (case, spaces, O/0, I/L/1) and a check character tells a typo from an
  unknown code. The browser remembers the code per plan.
* Privacy policy section, daily pruning of revoked and expired codes.

= 4.1.4 =

Fixed:
* "Save Plan" in the planner did nothing after the planner had been redrawn
  without a page reload (adding a recipe, changing the people, loading a
  plan): the click handler was bound to the button, which the redraw replaces.
  It is now bound to the document.

= 4.1.3 =

Fixed:
* A plan card built from `[mmm_meta_for_a_single_meal_plan]` (the loop cards
  of the plan archive, the search and a recipe's "in these plans") carried no
  disclosure. The row now leads with "Werbung" / "Gastautor" wherever it
  describes a plan other than the page's own; on the plan's page the hero
  already says it.
* The numbers beside the archive's diet and time filters counted unlisted and
  password-protected recipes, which the list leaves out: "Vegan 83" stood
  above a result line of 82. Both count what the archive shows.

= 4.1.2 =

Removed:
* The "have it" switch on shopping-list lines. A line is ticked off or it is
  not; a "have it" mark still stored in a browser counts as no mark. A new
  week in the planner now starts with a list without ticks.

Changed:
* The tiles of a plan card's collage say how wide they are (`sizes`), instead
  of core's "as wide as the file": a browser that does not read `sizes="auto"`
  no longer loads three full-width pictures for three tiles.

= 4.1.1 =

Fixed:
* Shopping list ticks were one set for every list on the site, keyed by the
  ingredient's name: onions ticked off in the planner were ticked off on every
  plan page. Each list now keeps its own (the planner's, a saved plan's by its
  number, or the name a theme gives in data-shopping-check="…"); "start over"
  clears the list it stands on. A new week in the planner (cleared, suggested,
  loaded from a plan) forgets what was bought and keeps "have it".

= 4.1.0 =

Added:
* [mmm_archive_results]: what a narrowed recipe or plan archive found — the
  number of matches, every filter in force as a link that drops it, and a
  link back to everything. Prints nothing on an archive nobody has narrowed.
  The filter links of [mmm_archive_filters] jump to it (#mmm-archive-results).
* [mmm_ingredients_index]: a field that narrows the list as it is typed into
  and a row of links to the categories.
* Plan actions (filter mixmymeals_meal_plan_actions): `primary` marks the one
  main action. Both action rows print it first and add the modifier
  `--primary`. "Adjust" is now "Adjust in the planner" and is that action.
* [mmm_meta_for_posts_in_recipe_archive] answers wherever the current post is
  a recipe listed by something else (front page, ingredient page, search,
  related recipes), not only on the recipe archive and category pages. On a
  recipe's own page outside a loop it stays silent, as before.
* [mmm_meta_for_a_single_meal_plan] likewise follows the current post rather
  than the request, so a plan card in the site search carries its figures.
* Servings on the plan page: where the plan's people are what stops "−", the
  field says so (span.mmm-plan-servings__floor).
* Meal calculator: a labelled field that starts at one serving, a unit,
  figures written as the page writes numbers, salt.

Fixed:
* Shopping list ticks ("Got it", the progress bar) disappeared whenever a list
  was redrawn without a reload: after adding a recipe in the planner, after a
  suggested plan, after changing the servings on a plan page.
* Planner: "Clear plan" in the save bar stopped working once the planner had
  been redrawn, and the bar stayed over the save form it leads to.
* "Adjust" on a plan page loaded the plan into the planner and left the
  visitor on the plan page with nothing but a changed number in the header.
  Every such button now leads to the planner.
* Day sheet, recipe picker, confirmation dialog and cook mode keep the
  keyboard focus inside; the picker puts it into its search field, cook mode
  returns it to its button. Cook mode is announced as a dialog.
* A suggested plan scrolls the week into view and is announced.
* Day sheet: the weekday and "today" ran together as one word ("Satoday").

Changed:
* frontend.css gives the day sheet, the recipe picker and cook mode a usable
  floor without a theme: inner spacing, the seven days as a row, list rows
  without bullets, large step text and navigation in cook mode. Colours,
  radii and fonts stay the theme's.
* The empty planner: no "Unassigned Recipes" heading above the way in; an
  empty day names its "+ Recipe" button instead of asking to drag from a
  list that is not there. A planner card without a picture keeps the
  picture's place (span.mmm-plan-item-thumb--none).
* "You can swap every recipe" under the suggestion form promised a control
  that does not exist; it now says that everything can be changed afterwards.

= 4.0.2 =

Fixed:
* Plan archive search ([mmm_archive_search], mmm_s): the title search
  reached the page's main query only. A page builder's loop set to "current
  query" (Elementor) runs its own query from the main query's variables and
  listed every plan despite the search. The hits now travel as post__in, the
  way the recipe search already did.

Added:
* [mmm_meal_plan_collage post_id="" size=""]: the picture of a plan card on
  its own (mosaic from two pictures up, else the single image), for cards
  built by hand in a page builder's loop.
* Chip values as plain text for markup that is not a chip row:
  recipe_stat_texts(), meal_plan_stat_texts(), keeping_text() and
  diet_chip_list(). The chips print exactly these.

= 4.0.1 =

Fixed:
* [mmm_recipes_index]: the grouped recipe overview built its cards from the
  Astra parent theme's class names (ast-blog-featured-section, post-thumb,
  post-content, entry-title) so that its archive CSS would style them. One of
  those names no longer exists in MixMyMeals Hello Child, which left the
  cards half-styled. They now carry mmm-recipes-index__media, __body and
  __name, with __card--noimg on a card without a picture; MixMyMeals Hello
  Child 2.0.1 styles them.
* [mmm_recipes_index]: the picture's link had no accessible name — the
  picture carries alt="", so a screen reader announced "link" and nothing
  else. It is now named like the browse cards' pictures (title, plus the
  disclosure label where there is one).
* The day sheet did not stop the page behind it from scrolling: it now sets
  body.mmm-sheet-open while it is open, as the recipe picker already did.
* The week at a glance drew its own heading, which a theme that names the
  box itself could only hide again with CSS. It now comes with the data,
  through the planner's heading filter (key "mini"), as the other planner
  boxes' headings do — a theme returns an empty text and gets none.
* The planner's reload-free refresh named a class of the child theme's,
  which no theme has carried since 4.0.0. A theme now marks its own planner
  sections with data-planner-part.
* The day sheet and the recipe picker had no structural CSS of their own,
  although the script appends them to the end of the page: without a theme
  that places them they stood below the footer instead of over the page.
  frontend.css now carries the same floor the planner dialog has (covering
  backdrop, opaque panel, z-index); colours, radii and the way they come in
  stay the theme's and override it.

= 4.0.0 =

The planner becomes the way in: a plan can be suggested, filled day by day
and changed without reloading. Its new markup is styled by the child theme
MixMyMeals Hello Child; see the upgrade notice.

Added:
* [mmm_plan_start]: the question "for how many, how many days, what do you
  not eat" with a default for each answer, so one tap on "Suggest a plan" is
  enough. AJAX `mmm_suggest_plan` (Mixmymeals_Planner_Tools) replaces the
  planner with one main dish per day as dinner, from today on, for as many
  servings as there are people, and stores those people as the planner's
  eaters (one person is no list). The page asks before replacing a planner
  that holds something. Main dishes are recipe categories named by the new
  filter `mixmymeals_suggest_categories` (default `hauptgerichte`); too few of
  them and the other recipes top up. Nothing fits: error `no_recipes`, and
  the planner stays as it was.
* The four exclusions (meat and fish, anything animal, gluten, lactose) are
  tied to the former built-in diet keys and reach whatever term took each
  over; a question whose diet the site does not have is not asked. A dish
  that can be cooked for the diet is planned as that diet and checked as the
  planner will read it — never as the original recipe with its meat.
* "+ Recipe" on every day of the planner opens a sheet with the newest
  recipes and one search field for titles and ingredients (AJAX
  `mmm_recipe_picker`); a tap plans the recipe for that day.
* The week at a glance (AJAX `mmm_mini_plan`), drawn into any element with
  `data-mini-plan`: seven lines from today, what is cooked when.
* Planning a recipe asks only for the day (a sheet of weekday chips, "no day
  yet", and "adjust servings and more" for the full dialog).
* The shopping list inside `[data-shopping-check]` can be ticked off and
  marked "have it"; the marks stay in this browser only.
* The recipe archive's search field looks into titles and ingredients
  (filters `mixmymeals_archive_search_combined` and
  `mixmymeals_archive_search_ingredient_field` switch the combined search and
  the second field).

Changed:
* Planner cards show picture, title and servings; day, type, diet and eaters
  are behind "Adjust" (`details.mmm-plan-item-more`).
* One "Week starts on" select instead of a start-day radio on every day; the
  radios stay in the markup, the plan still reads the checked one.
* Adding a recipe or a person and loading a plan refresh the planner in place
  instead of reloading the page.
* The planner's nutrition tiles are folded (`details.mmm-planner-nutrition__fold`)
  with the day's average energy beside the heading.
* Plans saved from the planner by visitors are unlisted: they keep their
  address but leave the archive, search and start page. Filter
  `mixmymeals_unlist_planner_plans` ( $unlist, $plan_id ).

Security:
* A password-protected recipe can be planned only by a visitor who has
  entered the password (Mixmymeals_Cart::recipe_is_plannable()); before, it
  could be added by its ID, and the new suggestion, picker and week view
  would have shown it.
* The suggestion and the picker leave out unlisted and password-protected
  recipes, like the archive and the search. The picker's search term is
  capped at 100 characters, a suggestion checks at most 60 candidates.

Fixed:
* Eaters without an id were counted twice against the limit of 12 and cut
  off at 6 (Mixmymeals_Meal_Plan::sanitize_eaters()).
* The archive's search field and its ingredient field narrow together; with
  the combined search the ingredient field had replaced it.

= 3.76.3 =

Security:
* Password protection of a meal plan is honoured beyond its text.
  WordPress protects only the post content, and a plan is mostly not
  content: its meals, shopping list and figures were readable on the
  Bring! page, through "load into planner", over REST and on listing
  cards, password or not. A protected plan now gives none of them to a
  visitor who has not entered the password, its meals are protected by
  the plan's password, and it is left out of listings, structured data,
  social tags and descriptions and marked noindex. Recipes with a
  password are treated the same over REST and in listings.
* A theme that prints a plan, meal or recipe through shortcodes outside
  the post content must ask `Mixmymeals_Post_Types::is_locked()` first
  and print `password_form()` instead; the MixMyMeals Astra child theme
  does so from 1.18.3.
* REST: `GET /product-impact` checked neither status nor password and
  now does, like the other read routes.

= 3.76.2 =

Security:
* Only published recipes can be planned. The planner and "Save Plan"
  checked the post type but not the status, so a visitor who knew or
  guessed the ID of a draft or private recipe could read its title,
  ingredients and figures in the planner and, where visitors may save
  plans, publish it in full as a meal of a saved plan.
* "Save Plan" keeps to the planner's limit. It read the setting with a
  default of "no limit" and took any number of meals in one request;
  servings had no upper bound either. Meals are now limited as in the
  planner, servings to 50 per meal (more only where a plan loaded into
  the planner already had more).
* Signing up while saving a plan counts against the same hourly limit
  per address as the form on a plan's page (5, filter
  `mixmymeals_subscribe_rate_limit_per_hour`). It had none, so every
  save could send a confirmation mail to any address.
* Changing a planner item is checked like adding one: only known meal
  types, days 1–7, servings within the cap. The `note` it still stored
  is gone — nothing read it.
* The planner cookie must hold a UUID before it is used as a storage
  key, and shared planner copies are limited to 20 per hour and address
  (filter `mixmymeals_share_rate_limit_per_hour`, 0 = no limit). The
  privacy-policy section names the counter.
* REST: `GET /ingredients/{id}`, its `/units` and `/products`,
  `/units/{id}` and `/products/{id}` no longer answer for an
  unpublished ingredient unless the caller may edit it.

Changed:
* "Max. meals in planner": empty or 0 now means 30 everywhere, at most
  100. Before, 0 meant one meal in the planner and no limit on save.
* REST: the public listings `GET /recipes`, `/ingredients` and
  `/meal-plans` are paged for callers who may not edit (`per_page`,
  default 50, at most 100; `page`), with `X-WP-Total` and
  `X-WP-TotalPages`. Editors, and with them the MCP server, still get
  the whole list unless they pass `per_page`.

Fixed:
* Plugin Check: the "Tested up to" line is in the readme only, three
  outputs are escaped where the check can see it, and the emoji
  setting's description no longer names a host the check takes for an
  offloaded asset. A stray Python wheel is kept out of the package.

= 3.76.1 =

Fixed:
* The picture links on recipe and meal-plan browse cards had no
  accessible name (the pictures carry an empty alt, the title sits
  beside them), so screen readers announced a bare "link" and PageSpeed
  flagged every card. They are now named after the title, followed by
  the "Advertisement" / "Guest author" label where the card carries one.

= 3.76.0 =

Added:
* Recipe structured data: every step (HowToStep) now carries a `url` to
  its anchor on the recipe page and, where the step has its own picture,
  an `image`. Search Console reported both as missing on every recipe.
* WordPress authors get their picture back in the author box: a
  "Profile Picture" field under "Author box" on the user profile, served
  from this site. Gravatar stays out (removed in 3.33.0 because every
  visitor's browser would have asked Automattic for it). Only for accounts
  that may upload media, so visitor accounts' saved plans keep showing just
  the display name. A post naming an external author keeps that author's
  own picture and never falls back to the account's.

= 3.75.1 =

Fixed:
* With EWWW Image Optimizer's Lazy Load active, deactivating the Social
  add-on took every front-end page down with a bare 500: the add-on was the
  only place that switched off EWWW's PNG placeholders, which it draws with
  GD and which kill the PHP process on the live host. MixMyMeals now does it
  itself. Independent of any plugin:
  define( 'EWWW_IMAGE_OPTIMIZER_USE_PIIP', false ); in wp-config.php.

= 3.75.0 =

Added:
* A meal page has the plan page's servings field above its ingredients,
  "For − 3 + servings". It changes the same ?mmm_persons_to_add the plan
  page uses, so ingredients, steps, nutrition and calculator follow, and the
  link back to the plan brings the reader to the list for the servings
  chosen there. − stops where the meal's eaters stop it.
  Switch off with [mmm_meal_ingredients servings_control="0"].

= 3.74.0 =

Added:
* The meals of a plan are now edited, added and deleted straight in the
  plan's "Meals" box, without saving the plan: a changed field is written
  on the spot, the "Add meal" button plans one meal per press instead of
  one per save, and a meal is deleted by its own button. The written row
  comes back rendered by the box itself, so a changed recipe brings its
  own diet options and changed eaters their own minimum servings.
* Without JavaScript the box works exactly as before — the delete
  checkbox and the plan's own save are still there and still do it.

= 3.73.1 =

Removed:
* The "Share" button in the recipe hero. Meal plans keep theirs.

= 3.73.0 =

Added:
* A meal plan's button row offers "Subscribe", leading to the subscribe form
  further down the page. It appears only where there is one to reach —
  subscriptions on, with at least one send rule
  (Mixmymeals_Subscriptions::is_offered(), new and public for it) — and the
  form carries the id it points at (Mixmymeals_Subscriptions::FORM_ANCHOR).
* New filter `mixmymeals_subscribe_form_anchor` ( $anchor, $plan_id ) for that
  id, '' for none: a theme that wraps the form in a section of its own puts
  the anchor on that section instead, so the jump lands on its heading rather
  than in the first field. MixMyMeals Astra Child 1.18.0 does.
* An action of a meal plan can ask to be shown without its visible caption:
  `icon_only` in the `mixmymeals_meal_plan_actions` filter. The buttons in
  [mmm_meal_plan_hero] then show the icon alone and keep the caption as the
  button's accessible name. MixMyMeals Astra Child 1.18.0 offers this per
  button under Appearance -> Theme Settings, together with switching a button
  off and reordering the row — both of which the filter could already do.
* "Share" on a meal plan (first action, hero and action bar) and in the
  recipe hero: the phone's share sheet, else a copy of the link to the
  clipboard. A plan shares the servings the reader set.

Fixed:
* Servings are called servings: the day heads in [mmm_meals_in_a_single_meal_plan]
  and the field above the shopping list said "people" for what is a number of
  servings since plans can list their eaters. One formatter,
  Mixmymeals_Meal_Plan::format_servings(), for those and the plan's chip.

= 3.72.1 =

Changed:
* The planner's save bar offers "Clear Plan" beside "Save Plan" wherever the
  page has [mmm_clear_cart]; it runs that link.
* Clearing the planner asks first, from the bar and from the link alike.

= 3.72.0 =

Changed:
* The site search moved from the child theme into the plugin
  (Mixmymeals_Search: groups(), ids(), archive_link()). Same stages — title,
  then ingredients resp. the recipes a plan plans, then full text — and the
  theme now only names the groups. Plans are found through all their meals,
  not the first 500.
* Mixmymeals_Meal_Plan::latest_plan_spotlight() gives the front-page teaser
  its plan, dish, meal, addresses and chip row; the chips are worded like the
  archive's and carry the advertising label.
* Mail colours are roles with neutral defaults (Mixmymeals_Subscriptions::
  mail_color(), filter mixmymeals_mail_colors); the brand's colours come from
  the theme.
* The headings in the planner's boxes are worded through the filter
  mixmymeals_planner_heading; an empty text prints none.
* frontend.css keeps structure only: the tints, radius and font sizes of the
  planner's day lists, the start-day selector, preparation notes and steps
  are the theme's, and the dialog and cook mode take the browser's Canvas
  colour until a theme sets one. The two inline margins on the planner's
  message spans are gone.

Fixed:
* The search's ingredient stage dropped the unlisted clause and could list
  unlisted recipes.

= 3.71.0 =

Added:
* Plan numbers: a plan's post ID is its public number, "#4812". Plans
  saved from the planner are titled after it ("Meal Plan #4812", slug to
  match) instead of after the date, which gave every plan saved on one day
  the same name. The plan page shows the number as a label beside the
  title, and [mmm_meal_plan_number] puts the same label on archive cards.
  Subscription mails show it too: placeholders {{ plan_number }} and
  {{ plan_number_html }}, and above the confirmation mail's heading.
  A default subject for a welcome.html template ("Welcome! Your meal plan
  {{ plan_number }}").

= 3.70.0 =

Added:
* Eaters: a plan can list its people, and each meal says which of them eat
  it — a breakfast for one, the dinner for all. The nutrition per day and
  person, the plan rating, the traffic lights in the plan table, the rows
  under the planner's days and the product comparison are then given per
  person, each divided by the days that person has meals; "too little" only
  where that person has breakfast, lunch and dinner. A switch above the
  figures chooses the person on the plan page (?mmm_eater=p2) and in the
  planner. A plan without people has one person who eats everything, which
  is exactly what every plan was before.
* The plan screen has a "People" box (a name per person for the editors,
  never published, and a profile) and a column "Eats along" in its Meals
  box. The planner adds and removes people by number and ticks on each
  recipe who eats it. REST and MCP carry `eaters` on plans and meals.
* Portions per person: each person has a usual amount (a child at 0.5),
  and a meal can say otherwise for one of them (1.5 at dinner). Their
  figures scale by it. How finely portions are entered is a setting
  (Meal Plans → Planner: quarters, halves, whole portions or any amount).
* Servings stay a field of their own for the shopping list, the costs and
  Bring!, but never fall below what a meal's eaters eat together, rounded
  up: ticking another person or a larger portion raises them. More is
  allowed (leftovers, guests) and noted quietly in the planner and the
  Meals box ("1 serving more than eaten").

= 3.69.0 =

Added:
* The planner shows a "Save Plan" bar at the foot of the screen while the
  save form is out of sight and the planner is not empty. A tap scrolls to
  the form and puts the cursor into its first field. The theme decides how
  the bar looks and marks the section to watch with `data-plan-save`.

= 3.68.1 =

Changed:
* The finished plans the empty planner offers as templates are now three
  chosen at random on every visit, instead of always the three newest.

= 3.68.0 =

Added:
* The planner can show the shopping list of the plan it is building, live:
  `[mmm_planner_shopping_list]` (attributes `show_details` and
  `sort_by_category`, both on by default) follows every added or removed
  recipe, every move and every change of servings, type or diet. It is the
  list the plan page will print once the planner is saved — packs rounded up
  once over the whole week — and arrives with the planner's nutrition in the
  same request, which computes it only where the page shows the list.

= 3.67.0 =

Added:
* A meal stores its diet — how the recipe is actually cooked for that
  planning. A chili that is "vegan-capable" through a soy mince packet can
  be planned once as written ("Original recipe") and once "Vegan". Where a recipe offers more
  than one diet, every meal planning it is settled on one of them — there
  is no "as in the recipe"; a meal that has not chosen is cooked as the
  recipe is written, under that diet's name. Chosen in the plan's Meals
  box, on the meal screen, in the "Plan this recipe as a meal" dialog, per
  dish in the planner and over REST/MCP
  (`diet` on meals). A meal settled as written no longer reads
  "Vegan-capable". The name of the first choice ("Original recipe") can be
  changed under Settings → Language → Terms.
* A meal cooked as a diet works as a filter on each ingredient: a row that
  already holds the diet stays as written; otherwise the one product the
  recipe has not ruled out that holds it is used, and where several do, the
  one with the least favourable figures (the largest share of the reference
  intake in fat, saturates, sugars and salt) — one whole product, never a
  mix, so the product comparison still measures against it. Without such a
  product the ingredient's own figures are used; optional ingredients that
  cannot hold the diet are left out. Its ingredient list, nutrition, costs,
  traffic lights, diet chip ("Vegan" instead of "Vegan-capable") and the
  plan's figures follow.
* Where several products would do, no brand is named: the shopping list,
  the meal's ingredient list and the PDF print "Joghurt (Vegan)", and the
  meal's and the plan's nutrition table name the product the figures come
  from in a footnote. The product comparison keeps that ingredient and
  offers only the products holding the diet.
* Shopping list: an ingredient bought for a diet gets a line of its own,
  with its packet where one is decided, and the diet — "Hackfleisch 400 g
  Sojahack (Vegan)" beside "Hackfleisch 400 g Rinderhack" — on the plan
  page, in the mails, in Bring! and over REST (`diet`). Where every meal
  buys it the same way it stays one line.

Fixed:
* MCP `mmm_update_meal` offered `text` but never sent it.
* `GET /product-impact` read a meal as its recipe as written instead of as
  the meal cooks it, unlike `[mmm_meal_product_impact]`.

= 3.66.0 =

Added:
* Shop for more or fewer people on a meal plan page. One quiet line above
  the shopping list adds the same number of people to every meal — "For
  − 4 + people" where all meals agree, "People: − ±0 + at every meal"
  where they differ. Each meal keeps at least one serving. The shopping
  list, the Bring! export and the meal pages behind the cards follow. The
  servings on the cards, the day heads and in the hero keep the plan's own
  number and append the change ("3 servings +1"). The figures per day and
  person, the traffic lights and the day rating do not depend on the
  number of people and stay as they are. Nothing is saved: the address
  carries the choice (`?mmm_persons_to_add=1` or `=-2`), so it works
  without JavaScript and can be shared. Such pages are `noindex, follow`.
  "Adjust in the planner" next to the field loads the plan with the
  difference applied.
* Where a plan's meals differ in servings, each day says how many people
  it is planned for ("4 people", "2–4 people").

Changed:
* The shopping list is computed from the plan's meal rows, the way its
  nutrition already was. A saved plan's list is unchanged.

= 3.65.1 =

Fixed:
* A recipe row could name a product and rule the same product out under
  "Not an option here". The chosen product's box is now disabled while it is
  chosen, and an exclusion of the pinned product is dropped on save — from
  the editor, REST and MCP alike — so the diet claim is never cut by the very
  packet the dish is made with.

= 3.65.0 =

Added:
* `[mmm_recipe_embed id="…"]` and `[mmm_meal_plan_embed id="…"]` put a
  single recipe or meal plan into a blog post or page as a card:
  picture (a mosaic of its dishes for a plan), title, the same chips as
  the recipe or plan page, the excerpt, a link to it and, for a recipe,
  "Add to Planner". A plan also names its dishes. `id` takes the post ID
  or the slug; `image`, `excerpt`, `planner` (recipe), `recipes` (plan,
  how many dish names, 0 = none), `heading` (h2–h4) and `button` (link
  label) are optional. A recipe or plan that is not published prints
  nothing for visitors and a notice for editors. The plugin ships the
  structure; the look comes from the theme (`.mmm-embed`).

= 3.64.3 =

Fixed:
* MixMyMeals Printer printed no preparation notes in the PDF's week
  overview: the grouping it reads, `Mixmymeals_Meal_Plan::calc_prep_by_day()`,
  was missing from 3.64.0. The plan page and the planner now use the same
  method, so all three show the same days in the same order — including
  days that carry only preparation.

= 3.64.2 =

Changed:
* The product comparison and the plan's per-weekday table now look like
  every other nutrition table — the same frame, green head and zebra
  instead of three skins on one page; the per-weekday table had no
  styling of its own at all. Both keep their table head on phones
  rather than collapsing into cards, because that head says which
  product and which weekday a figure belongs to; they scroll sideways
  instead.
* Table heads are now uniform: white type on the same green
  throughout, including everything inside a heading cell — product
  name, brand, package size, source and the reference pill each
  carried their own colour for a light background. Columns that are
  products (comparison and product impact) drop the capitals the
  single-word columns use; a row label stated as a <th>, which the
  per-weekday table does, is now aligned and weighted like the first
  column everywhere else.
* In the product comparison the "used for the nutrition figures" pill
  now sits above the product name rather than under it, since it
  qualifies the whole column; the columns without one hold its space,
  so the product names still start at the same height.
* The indented "of which" rows of that same table are indented too.
  They carried a class of their own, so they were the only ones reading
  as equals, and saturates had been missing from the rule since the
  figure was added.

= 3.64.0 =

Added:
* Preparation steps. A recipe step can be ticked as preparation and timed
  "X days before" or "X hours before" the meal (soaking, marinating, a dough
  that rests overnight). Marked steps move to the top of the step list, the
  earliest first, and carry a "Preparation · 2 days before" label on the
  recipe and the meal page.
* Meal plan pages and the planner show each preparation as a note on the
  weekday it is due — "Vorarbeiten für <meal>: <step>", linked to the step.
  A Monday meal with work two days ahead puts the note under Saturday; on a
  plan without a Saturday, that day is shown ahead of the week for it.
  Hours are counted back from an assumed meal time per type (filter
  `mixmymeals_meal_type_hours`).
* REST and MCP: `prep_amount` and `prep_unit` on recipe steps.

= 3.63.0 =

Added:
* The reference intakes per day are settings now (Meal Plans tab, "Reference
  intake"): one field per figure, empty for the EU value of an average adult.
  Every percentage follows — nutrition tables, tiles and bars, plan rating,
  the traffic light's portion rule, mails and the PDF. Once a value differs,
  the notes under the tables name the site's energy figure instead of "an
  average adult (2 000 kcal)". The `mixmymeals_reference_intake` filter still
  applies, on top of the settings.

Changed:
* Shares of the reference intake name the figure they are measured against
  and are shorter: "57 % von max. 70 g", "40 % von Ziel 30 g",
  "40 % von 2.000 kcal" instead of "57 % der Höchstmenge". In tables, tiles,
  mails and the PDF alike.
* The tiles state the room left below a maximum in grams ("noch 30,0 g
  frei") on a line of its own instead of "· noch 43 % frei".

= 3.62.1 =

Fixed:
* The default heading of the reference-intake column was "der RM*" with the
  footnote star typed into the wording, so the settings screen showed it as
  part of the heading. It is now "der RM"; the star is added when the table
  is printed, matching the footnote that actually appears below it.

= 3.62.0 =

Added:
* The nutrition tiles in the planner carry a bar per figure, drawn the way
  the PDF draws it: for a maximum (fat, saturates, sugars, salt) the room
  left up to the limit ("69 % der Höchstmenge · noch 31 % frei"), full and
  red once it is exceeded; for every other figure the share itself.
* A saved plan's page shows the same eight tiles above its nutrition table,
  in place of the four stat cards for energy, protein, carbohydrate and fat.

= 3.61.1 =

Fixed:
* The "Send via Email" and "Export to Bring!" buttons on a plan page showed
  an empty box before their icon. The hero's buttons had taken on the action
  bar's classes, to which the child theme adds an icon of its own; they now
  carry their own (`mmm-plan-hero__action--<key>`).

= 3.61.0 =

Removed:
* The PDF export of meal plans, its endpoint (`mmm_generate_pdf`), its
  stylesheet and the bundled dompdf (about 12 MB). It lives on, unchanged,
  in the new add-on MixMyMeals Printer; install that to keep the
  "Print to PDF" button. Without it the button is simply not shown.

Added:
* Filter `mixmymeals_meal_plan_actions`: the actions offered for a meal plan
  in `[mmm_meal_plan_actions]` and in the buttons of `[mmm_meal_plan_hero]`,
  one list for both. The Printer add-on adds its PDF button through it.

Changed:
* The privacy-policy section mentions the PDF counter only when the Printer
  add-on is active (it contributes that item itself); the abuse-protection
  item now appears only where the save counter exists.

= 3.60.0 =

Removed:
* The admin panel on recipe and meal plan pages (`[mmm_admin_actions]`), its
  script and styles, and the `mixmymeals_admin_board_services` filter. Posting,
  status changes and trashing are done in wp-admin. Remove the shortcode from
  any template that still prints it.

= 3.59.0 =

Added:
* The planner shows the nutrition of the plan being built, live: the eight
  figures per day and person with their share of the reference intake and
  a rating, the full plan table behind a disclosure. Computed on the server
  from the cart by the same methods the saved plan uses, refreshed after
  every add, remove, move and change of servings or meal type; the tiles
  are marked as averages (Ø). Shortcode
  [mmm_planner_nutrition]; the child theme places it between the board and
  the Save row.
* Plan rating per day and person against the reference intake: "too much"
  for fat, saturates, sugars and salt above 100 % and energy above 110 %,
  "too little" for protein and fibre below 80 % and energy below 90 % —
  the latter only where every planned day has breakfast, lunch and dinner.
  Shown in the reference-intake column of the plan's table. Limits under
  Settings → Meal Plans → Plan rating.
* Footnotes under every light and rating saying what they rest on: the
  per-100 g thresholds (named FSA while they are the FSA's), the portion
  rule, and the reference intake behind the day rating.
* The planner shows each day's own figures per person in a small row
  under the day, with that day's rating — an average hides a single
  salty day. It sits in the day's frame, together with its recipes, and
  replaces the kcal total that stood there.

Changed:
* The traffic light on recipes and meals follows the FSA's portion rule:
  red ("high per serving") when one serving provides more than 30 % of the
  reference intake of fat, saturates, sugars or salt, however it rates per
  100 g. Share adjustable under Settings → Ingredients.
* The light rates the figure as printed: "3,0 g" against "up to 3 g" is
  low, never medium on a digit nobody can see.
* A stored 0 g of saturates beside more than 3 g fat counts as missing:
  no light for saturates on that ingredient, or on any recipe, meal or plan
  using it.
* Shares of the reference intake say which way they point in words —
  "75 % der Höchstmenge", "60 % der Zielmenge" — instead of "· max." and
  "· min." with a footnote explaining them. Where a table carries day
  ratings, their short note replaces the reference-intake note.
* Settings: the light's section is "Traffic light per 100 g" and says which
  figures it is meant for; energy, carbohydrate, protein and fibre keep
  their fields with a note on why they are off.

Fixed:
* Removing a recipe in the planner left the items after it pointing one
  place too far in the cart, so the next change to any of them — servings,
  day, another removal — went to its neighbour or failed.

= 3.58.1 =

Changed:
* The cooking note names each factor beside its ingredient: "… (cooking
  factor for Macaroni: 2.5)", several separated by semicolons, since a
  factor carries a decimal comma in German.

= 3.58.0 =

Added:
* The reference-intake note under a nutrition table can be switched off
  per table, beside the traffic light.

Changed:
* Notes under a nutrition table are footnotes now: the cooking note gets a
  mark too, and so do the headings it refers to (serving and per 100 g).
  Marks are assigned in the order the notes print — "*", "**" — and only to
  notes that print, so every mark points at exactly one note whatever is
  switched on. A mark typed into a heading is removed rather than kept.

= 3.57.0 =

Added:
* Nutrition tables say when a cooking factor was applied: the serving
  weight reads "450 g cooked", and a note under the table names the
  ingredients whose factor moved the weight ("cooking factor for pasta,
  minced meat"). Only where a factor actually changed something — a stated
  1.0 does not count. Switchable per table under Settings, beside the
  traffic light; a custom serving heading places the word with {cooked}.

= 3.56.0 =

Added:
* Cooking factor on ingredients and products: what one gram weighs once
  cooked (dry pasta about 2.4, minced meat about 0.75). It corrects the
  serving weight and every figure per 100 g — and with them the traffic
  light — for water taken up or boiled off. Nutrition per serving, per day
  and the reference-intake shares do not change: water carries no
  nutrients. A product's factor wins; without one the ingredient's applies;
  without either nothing is corrected. Over REST and MCP as
  `cooking_factor` on products; ingredients read `cooking_factor` and
  read/write `own_cooking_factor`.
  `/bulk-update` (MCP `mmm_bulk_update`) sets it for up to 100 ingredients
  and products at once, and `/missing` (`mmm_list_missing`) lists those
  without one (`field=cooking_factor`).

= 3.55.1 =

Changed:
* The product-impact tables (plan and meal) carry the same classes as the
  nutrition tables — `mmm-nutrition-table mmm-nutri-table
  mmm-nutri-table--impact` — so a theme styles them alike, including the
  card layout on phones. Their cell labels now include the brand.
* The plan's per-100 g column is headed "Avg. per 100 g" by default.
* German strings for the nutrition-table settings are compiled.

= 3.55.0 =

Added:
* Nutrition tables are configurable per subject — ingredient and recipe
  under Settings → Ingredients / Recipes, meal and plan under Meal Plans:
  which columns show, what they are called, and whether the traffic light
  is printed. Recipes and meals can also show the share of the reference
  intake per serving.

Changed:
* All four tables share one markup, `mmm-nutrition-table mmm-nutri-table`
  with a `data-label` on every cell, so a theme styles the plan table's
  way for all of them. The meal table now formats figures like the recipe
  table.
* The plan table no longer offers "Total / person": summed over the whole
  plan it is not a figure anyone eats.

= 3.54.0 =

Added:
* Nutrition traffic light: each figure per 100 g is rated low, medium
  or high, on ingredients, recipes, meals and plans. Thresholds are set
  per figure under Settings → Ingredients; fat, saturates, sugars and
  salt start with the UK Food Standards Agency's values, the others off.
  Fibre and protein count the other way round — a high amount is green.
* The light follows the data the way every figure does: a product's
  values reach the ingredient, the recipe, the meal and the plan.
* A figure part of the dish has no value for gets no light rather than
  a green one.
* The plan's nutrition table gained a per-100 g column.
* [mmm_nutrition_traffic_lights] shows the lights on their own, as a
  row for above a table.
* "Also show on ingredient pages" under the recipe disclaimer
  (Settings → Recipes) shows the same text on ingredient pages, in a
  Note section as on recipe pages. Such a text is usually about the
  figures — that they are estimates, that the traffic light is not an
  official labelling, that the packet in the basket is what counts —
  and an ingredient page shows both. Off by default; an empty
  disclaimer prints nothing, so the section stays away.
* [mmm_disclaimer_for_a_single_ingredient] for themes that place it
  themselves. Unlike its recipe and meal siblings it returns nothing
  while the setting is off, so a template can hide the whole section.

= 3.53.0 =

Added:
* POST /bulk-update corrects nutrition, price and diet for up to 100
  ingredients and products in one call and answers with what changed,
  as old and new value per field — never the whole entity. dry_run
  returns the same diff without writing. Fields the reference product
  states itself are named as shadowed, since an own value there changes
  nothing on the page.
* GET /missing lists the ingredients or products lacking one field, a
  page at a time, with only the own value, the inherited one and the
  reference product.
* own_price_per_100g can be set on POST /ingredients/{id}.

Fixed:
* null on /ingredients/{id}/nutrition stored a zero; it now withdraws
  the ingredient's own value. The price route accepts null the same way.
* Merging two ingredients left the source's products attached to a
  deleted post, so every recipe line pinning one of them silently lost
  it. They now move to the ingredient that is kept. The merge also
  checks the rights on both ingredients.

= 3.52.0 =

Added:
* The recipe list now says how much of each dish its nutrition figures
  actually describe, figure by figure. An empty field counts as zero in
  the sum, so a recipe holding such an ingredient printed a figure that
  looked finished and was too low. The column names the worst of the
  eight — "Fibre: 60 % of the weight" — and lists the ingredients short
  of it. Gaps up to two per cent of the weight still count as complete:
  a gram of oregano changes nothing.
* The nutrition box names the empty fields of an ingredient. An
  ingredient stating energy and fat and nothing else may still be
  published — that is a real packet — but each empty field enters every
  recipe's total for that figure as a zero, and until now nothing said
  so anywhere.
* "No nutrition data" above the ingredient list, with a count: the
  ingredients still to be filled in, as a view of the list that is
  already there rather than a screen of its own.
* /audit reports two new groups: recipes_partial_nutrition, recipes
  whose figures are built from only part of the dish, with the worst
  figure, its share and the ingredients missing it; and
  ingredients_partial_nutrition, ingredients stating some of the eight
  figures and not others, with how many recipes use them.
* Saturated fat as an eighth figure, on ingredients and on products, with
  the EU reference intake of 20 g — the one mandatory figure a food label
  carries that this plugin did not store. It appears in every nutrition
  table, in recipe and plan sums, in the subscription mail
  ({{ day_saturates }}), in the PDF and as saturatedFatContent in the
  recipe markup. Nothing is migrated: the field is simply empty until
  somebody fills it in, and the lists above say where.
* Plausibility warnings under the nutrition fields of an ingredient and
  of each product: saturates above total fat, sugars above total
  carbohydrate, more than 100 g in 100 g, an energy figure that does not
  follow from the macros (the EU's own 9/4/4/2 kcal per gram, a fifth of
  slack either way), or more than 900 kcal per 100 g. Warnings only — a
  packet's own rounding must not make a real label unenterable. /audit
  reports them as nutrition_implausible.

Changed:
* Percentages of the reference intake now say which way they point.
  "100 % salt" read as an achievement where it means a day's limit
  reached; fat, saturates, sugars and salt are now marked "max." and
  protein and fibre "min.", with the footnote under every nutrition
  table explaining both. Sites that set their own reference intakes can
  set their own directions through the mixmymeals_nutrition_directions
  filter.
* The nutrition fields of an ingredient are now labelled and ordered
  like the panel on a packet — fat, of which saturates, carbohydrate, of
  which sugars, fibre, protein, salt — and take their wording from the
  same source as every nutrition table on the site. The nutrition table
  under a meal printed "Fiber" and "Salt" in English on a German site;
  it does not any more.
* An ingredient without nutrition data no longer stays published.
  Saving one on the ingredient screen sets it back to a draft, which
  keeps it out of the recipe pickers while the recipes already using it
  go on working unchanged. Figures stated by its reference product
  count. Quick edit, bulk edit and the REST API are untouched, since
  those create an ingredient before its figures exist.

Fixed:
* The recipe markup stated salt where schema.org asks for sodium, so
  every recipe published a sodium figure two and a half times the real
  one — repeated by Google's rich result and anything else reading the
  markup. Salt is now converted (sodium = salt / 2.5).
* An empty nutrition field on the ingredient screen now stays empty
  instead of being saved as a zero. Until now "never stated" and
  "measured zero" could not be told apart afterwards, which is what let
  a recipe total count an undocumented ingredient as water.

= 3.51.1 =

Changed:
* The notice on the recipe rating form now stands under the review text
  field instead of between the stars and the text field.

= 3.51.0 =

Added:
* Several diets can be chosen at once above the recipe archive, e.g.
  gluten-free and vegan; the list shows recipes that suit all of them.
  Choosing a diet of the same kind (vegetarian while vegan is on)
  replaces it. Chosen diets carry a tick, and clicking one again
  removes it.

= 3.50.7 =

Added:
* Saving a plan in the planner with a subscription now asks for a first
  name too (optional), the same one the subscribe form asks for and the
  mails greet with. Name and e-mail sit on their own line above the
  buttons.

Changed:
* The subscribe form labels its name field "Your first name".

= 3.50.6 =

Changed:
* Diets are no longer built into the code. Vegan, vegetarian, gluten-free
  and lactose-free are ordinary terms now; their group, strength and
  schema.org URL were moved onto the terms once, so every recipe and plan
  keeps its classification. Their slug can be changed freely.

Fixed:
* Changing the slug of one of those diets showed it twice when editing
  products, and everything assigned to it stopped counting as that diet.
  The update repairs this: the empty duplicate is removed and the old
  slugs (e.g. "vegetarian") keep working in the API and in archive links.

= 3.50.5 =

Fixed:
* Save Plan stayed disabled after the server refused a save (consent box
  not ticked, invalid address, rate limit), so the plan could not be saved
  even after fixing the problem.

= 3.50.4 =

Removed:
* The week row of bars above the planner (.mmm-plan-week). The day
  headings and day totals below already say the same.

= 3.50.3 =

Added:
* Privacy Policy tab: option to stop WordPress loading its emoji script and
  emoji images from s.w.org (front end, wp-admin, feeds and e-mails).

= 3.50.2 =

Fixed:
* Privacy section: saved plans get a storage period even when the cleanup is
  off ("kept until their deletion is requested").

= 3.50.1 =

Fixed:
* Privacy section, after a data-protection review: correct legal bases for
  ratings and photos, saved plans named as public pages, the planner cookie
  called pseudonymous, the mails' content and the voluntary/required address
  explained, retention described as the code applies it. The consent text
  names what the mails contain and no longer asks to "accept" the policy.
* IP addresses in rate-limit counters are hashed with the site's salt
  (wp_hash) instead of plain md5.

= 3.50.0 =

Changed:
* The planner's footer is one row: Save Plan, Share planner, Clear Plan — in
  that order. The button that used to say "Create Meal Plan" now says "Save
  Plan".
* Visitors can subscribe to a plan's e-mail reminders right when they save
  it: an e-mail field stands beside the Save Plan button. A new setting under
  Meal Plans ("Subscription when saving") makes it off, possible or required;
  in required mode a plan only saves with an address. The text under the
  field is configurable and can be shown either as a checkbox that must be
  ticked or as a plain notice. Double opt-in applies in every case.

* New settings tab "Privacy Policy": a suggestion for the MixMyMeals section
  of the privacy policy, generated from this site's settings (retention
  periods, consent IP, required subscription, photo approval, send log …)
  and kept current by itself. Embed it with [mmm_privacy_policy] so the
  published policy follows changes; WordPress's privacy guide shows the same
  text. Add-ons add their own items via the mixmymeals_privacy_policy_items
  filter.

Fixed:
* "Share planner" no longer shows on an empty planner.

= 3.49.0 =

Changed:
* Settings tabs reworked: General, Recipes, Ingredients, Meal Plans,
  E-Mail & Subscriptions, Language. The Visitors tab is gone — plans built by
  visitors, photo approval and the plan and photo notices are under Meal
  Plans, the rating notice under Recipes, the subscribe notice with the
  subscriptions. E-Mail and Subscriptions are one tab, with a new "Privacy &
  retention" group. "Chip texts" is now "Language", with Chips as its first
  section. No option was renamed; old links to removed tabs open their new
  place.
* Meal Photos moved from the MixMyMeals menu to Meal Plans. The MixMyMeals
  menu now holds Settings and Subscriptions only.

Removed:
* The JSON import for recipes and ingredients: its screen and menu entry, the
  /import-reference REST route and its styles. Content arrives through the
  REST API and the MCP server.

Fixed:
* Approving or rejecting a meal photo returned to a page under Recipes that no
  longer existed.

= 3.48.0 =

Changed:
* Admin menu: the entries inside each MixMyMeals menu now stand in a fixed
  order instead of the order they happened to be registered in. Recipes: All
  Recipes, Add New, Categories, Tags, Authors, Equipment, Equipment
  categories. MixMyMeals: Settings, Meal Photos, Subscriptions, Import. The
  first entry of each content menu reads "All Recipes" (etc.) instead of
  repeating the menu name.
* The Social Media menu of the add-on moved from above Recipes to between
  Meal Plans and MixMyMeals (requires MixMyMeals Social 2.0.3); the MixMyMeals
  menu moved from position 33 to 35.
* Settings tabs follow the menu: General, Recipes, Ingredients, Meal Plans,
  Chip texts, Visitors, Subscriptions, E-Mail. The Equipment tab is gone — its
  fields are under Recipes, where equipment sits in the menu, and so is the
  author slug; the meal slug moved to Meal Plans. General keeps currency,
  placeholder image, cleanup and uninstall. No option was renamed, so every
  stored value stays. Old links to the Equipment tab open Recipes.
* The chip texts start with the recipe chips (servings, time, energy, price)
  rather than with diets.

Fixed:
* Clicking "MixMyMeals" in the sidebar opened the subscription list instead
  of the settings, because Subscriptions was the menu's first entry.
* Equipment categories had no menu entry at all since equipment moved under
  Recipes. They are listed there now and keep Recipes highlighted.
* The Authors entry was never highlighted while its screen was open.
* A settings tab opened without the tab row's own link — the add-on's
  "Settings" entry, a bookmark — showed its fields under a highlighted
  "General" tab.
* An ingredient's own nutrition and price could not be chosen again once a
  product had been made its reference. Each product carries a radio in one
  group, and a picked radio cannot be unticked in the browser; the box now
  offers "Use the ingredient's own nutrition and price" as an option of the
  same group. Saving always understood it — only the form never sent it.

= 3.47.0 =

Fixed:
* The e-mail footer set under Settings → E-Mail never appeared in
  subscription mails. A mail built on a layout is sent without the automatic
  footer (the layout is meant to carry its own), and the layout had nothing to
  carry it with: its footer_note placeholder was never filled by anything.
  The footer is now available to every layout as {{ footer_html }}, and the
  plugin's fallback layout prints it. A theme layout has to include the
  placeholder too; the MixMyMeals child theme does.

Changed:
* Subscription mails: a meal's servings and energy share one quiet line under
  its title ("3 servings · ~531 kcal/serving") instead of the servings
  sitting beside the title in full-size text.
* Subscription mails: the energy row of the nutrition table is no longer set
  apart in bold and colour; it reads like the other rows.
* Subscription mails: the small block headings — meal types, ingredient
  categories, the title of a nutrition table — are 14px bold capitals in the
  accent colour with a rule below. Grey 12px capitals could hardly be told
  from the text under them.
* Subscription mails: the day's meals are grouped by meal type, in the order
  breakfast, lunch, dinner, snack, other, each group under a small heading.
  The type no longer repeats in every row. A day whose meals are all untyped
  gets no heading.
* Subscription mails: the shopping list and the day's ingredients are laid
  out like the nutrition table — a small uppercase header per category, then
  name on the left and amount on the right — instead of a bulleted list with
  rules between the lines.
* Subscription mails: the nutrition table carries one note instead of a
  footnote plus a separate "figures are estimates" line in the template. The
  asterisk is gone from the note and from the "of RI" column header. The
  plan page and the PDF keep theirs.

= 3.46.3 =

Fixed:
* The recipe pictures in the subscription mails' meal list took the shape of
  their file: only the width was fixed, so on a site whose thumbnail size does
  not crop, a portrait photo came out as a narrow strip far taller than the
  text beside it. They are now a 64 px square, cropped where the mail client
  supports it.

Changed:
* The nutrition table in subscription mails sets the energy row in bold and
  the accent colour, so it can stand in for the separate day-total line
  above the meals instead of repeating it.
* Font sizes in subscription mails follow one scale: the reference-intake
  footnote under the nutrition table is 12 px instead of full body size, the
  packet name under a shopping-list item 14 px instead of 13, and the
  shopping list's category headings are h3 rather than a second h2 under
  the template's own.

= 3.46.2 =

Fixed:
* Two places built their own small map of diet labels instead of asking
  Mixmymeals_Diet::label() — the ingredient hero chip and the diet row of the
  product comparison. A diet added through the mixmymeals_diet_types filter
  resolved correctly everywhere else and simply had no name in these two
  spots.
* The taxonomy screen under Ingredients → Diets accepted any term typed
  into it, including ones the plugin has never heard of. They sat in the list
  producing no badge, no filter and no place in schema.org data — creating
  one looked like it had worked and quietly did nothing. Creating an unknown
  term is refused now, with a message pointing at the filter, which is the
  real way to add one.

= 3.46.1 =

Fixed:
* A diet classification could not be removed. Diets moved from a single meta
  field to terms, and the reader falls back to that old field whenever a post
  has no terms — so taking the terms away brought the old value straight back,
  out of a row nobody could see any more. Clearing one was impossible, whether
  through the bulk endpoint with an empty list or through the update route
  with `diet_type: ""`. On stopfnicht.de four ingredients carried a vegan
  badge although their reference product is meat.
* Writing a classification now clears that old row. Non-empty writes too: once
  the terms state it, the field beside them can only disagree. The migration
  is the one exception and keeps it, because it is the way back.
* `own_diet_type` read the old field directly, so after a migration it
  reported "" for every ingredient whose classification sat in a term — the
  opposite of what the field is for. It reads the taxonomy now.

= 3.46.0 =

Added:
* A recipe step can rule single products out for its dish. Each ingredient row
  lists the packets that ingredient has; ticking one takes it out of the
  product comparison and stops it carrying the diet badge.
* That badge is why this exists: an ingredient counts as "vegan possible" as
  soon as *any* of its packets is vegan, which is the point of "possible" —
  but a sweetened soy yoghurt has no business making a savoury dish vegan.
* Set per ingredient row, in force for the whole recipe. The same ingredient
  can appear in two steps; ruling a packet out in one of them is enough,
  because the diets of the rows are intersected. Ticking it in one step and
  forgetting the other therefore honours the exclusion rather than dropping
  it.
* Over REST and MCP as `excluded_products` on the step ingredient. Ids that
  belong to another ingredient are discarded on save, like a misplaced pin.

= 3.45.0 =

Changed:
* The admin area is one plugin again instead of four menus and a settings page
  filed somewhere else. Equipment moved under Recipes, Authors appears once
  instead of under both Recipes and Meal Plans, the two pages called "Import"
  became one with a tab each, and a MixMyMeals menu now holds the settings,
  the import, the meal photos and the subscriptions. Recipes, Ingredients and
  Meal Plans sit at fixed positions 30, 31 and 32; the first two shared 30 and
  pushed each other around depending on registration order.
* The settings screen gained a Visitors tab. What a guest may do was spread
  over three tabs: plans under General, photo approval under Subscriptions,
  and the four notices visitors read back under General. Scheduled cleanup
  moved from Meal Plans to General, since it prunes mail logs and
  subscriptions too. No option was renamed, so nothing stored is lost.
* The settings URL changed from options-general.php to admin.php. Links to it
  go through Mixmymeals_Settings::settings_url() now, including the ones in
  the social add-on, which pointed at the old address.

Fixed:
* assets/css/admin.css carried a 100-line block twice, verbatim, plus rules
  for a calendar that no longer exists. Colours and radii are tokens now
  (four greys did one border's job, three radii one card's), and the import
  screen's inline <style> moved in, so admin CSS has one home.

= 3.44.0 =

Added:
* A setting under Meal Plans → Planner: offer only plans that have a category
  as a template in the empty planner. A plan a visitor built carries no
  category, which is the same thing the cleanup cron goes by when it removes
  them again — so without this the planner could offer a plan that is about to
  be deleted. Off by default; nothing changes until it is switched on.

= 3.43.1 =

Fixed:
* The planner on a phone. The remove button lay over the right edge of the day
  field, the day marker of the timeline sat on the first letter of the day's
  name, and the three actions below the board shared one line of text, so
  "Clear plan" wrapped around the "Create meal plan" button and over it. The
  card is now a grid with a column of its own for the remove button, and each
  action gets its own full-width line.
* Every control in the planner and in the plan-a-recipe dialog is at least
  44px tall. The selects were 36px and the dialog's fields 40px, which is a
  mouse height.
* The hint on an empty day asked the visitor to drag a recipe there. A touch
  device cannot: HTML5 drag and drop does not fire from a touch. It now reads
  "Choose this day on a recipe to plan it here" wherever hovering is
  impossible, which is the way that actually works there.

= 3.43.0 =

Added:
* The week at a glance above the planner: seven bars, one per day, so which
  days are full and which are still empty can be seen without scrolling three
  screens. A day counts as planned by its meals, never by its calories.
* An empty planner offers the latest finished plans as a starting point. One
  tap instead of seven passes through the dialog.
* A planner can be shared without being published. The share button makes a
  copy under a token of its own and hands out a link; opening it offers to
  load that copy. The copy is frozen at the moment of sharing, gives no access
  to the planner it came from, and is deleted after 30 days.

= 3.42.0 =

Added:
* Planning a recipe now says so. A short confirmation names the dish, the day
  and the meal type, counts what is in the planner and carries a link to it —
  announced to screen readers through a live region the site did not have.
* A bar at the foot of the screen while the planner is not empty, on phones:
  the count and the way into the planner, where the thumb already is.

Fixed:
* A recipe added without a meal type showed "Breakfast" in the planner, a
  value nobody chose, and "Other" could not be set there at all — the planner
  kept its own four-entry list instead of the one the rest of the plugin uses.
* The "Add to Planner" button on recipe cards was a <span>: not focusable, no
  role, unreachable by keyboard. It is a button, and 44px tall like the other
  controls it sits beside.

= 3.41.0 =

Fixed:
* The planner could not be used on a phone. A recipe's day could only be set by
  dragging, and HTML5 drag and drop does not fire from a touch — so with the
  dialog defaulting to no day, everything piled up under "unassigned" with no
  way out. Every item now has a day select, which moves it exactly as a drop
  does. The drag handle is hidden where it cannot work.
* The planner card fell apart on a phone: the recipe name was left 77px of a
  386px screen and the controls ran 45px out of the card. It wraps into two
  rows now — 235px for the name, nothing overflowing.

= 3.40.0 =

Changed:
* A meal plan in a carousel shows several of its dishes instead of one, so a
  plan can be told from a recipe at a glance. Recipes are untouched. Plans with
  fewer than two pictures keep the single-image card.

= 3.39.0 =

Fixed:
* Kitchen equipment had no public pages at all. The archive, every equipment
  permalink and every "Required equipment" link on a recipe answered 404,
  although both templates, the hero, the index and the affiliate links had
  been there the whole time. The post type is reachable again and the
  permalinks are flushed once on update.

= 3.38.0 =

Added:
* A product on the ingredient screen says which recipes chose it, and how many
  lines each — the same list the units have had, linked and shortened, drafts
  marked. A reference product still counts nothing here, since supplying the
  figures wherever nothing was chosen is a property of the ingredient, not of
  the packet; it says so in a line of its own.

= 3.37.0 =

Added:
* A meal can carry its own short text — "cook double, freeze half", "the
  evening before the shopping trip". It belongs to that one planning, not to
  the recipe, and never borrows the recipe's own line. Shown under the dish on
  the plan and above the meal page. Editable on the meal screen and through
  the API; visitors planning for themselves are not offered it.

Fixed:
* Saving a meal could silently skip everything a second save carried: the
  recursion guard was raised before its own checks and never lowered again on
  the three paths that return early.

= 3.36.0 =

Added:
* A meal plan's meals are edited in the plan itself: one row per meal with its
  recipe, type, day and servings, a box to delete one and an empty row at the
  foot to add one. Same shape as the units on an ingredient.
* The day list offers the plan's own days in the plan's own order, so a plan
  running Saturday to Tuesday reads Sat, Sun, Mon, Tue. A meal already sitting
  outside that range keeps its day in the list rather than being moved by a
  save that never meant to.
* Ingredient units say which recipes use them — the titles, linked and
  shortened, instead of a bare count.

* Kitchen equipment is picked, renamed and added straight in the recipe, and
  adding one no longer costs a save: type the name, press Enter, and the row
  is there and ticked. Each piece shows how many recipes need it, because a
  rename here reaches all of them; nothing is deleted from this screen.

Changed:
* Meals are gone from the admin menu. They are planned in the plan they belong
  to; a list of every meal of every plan was a list nobody started from. Each
  meal keeps its own screen, linked from the plan's table.

Fixed:
* The product fields on the ingredient screen no longer squeeze each other.
  Six table columns fought over one width, so the brand, the pack size and the
  price were left with whatever the long "use this product" label did not take,
  labels were cut off and the diet checkboxes ran into their own words. Each
  product is a card now whose fields wrap.
* Two stray debug writes on every meal edit screen.

= 3.35.0 =

Added:
* Recipes can be narrowed down by diet, by preparation time and by the
  ingredients you happen to have. Each single filter has an address of its own
  — /rezepte/vegan/, /rezepte/unter-30-minuten/ — so it can be shared and
  bookmarked; combinations sit behind it as parameters.
* A field "I have these in": name a few ingredients and the recipes using most
  of them come first, with a chip on each card saying how many of them it uses.
* The diet filter collects what a dish **can** be cooked as, so a recipe whose
  pill reads "Vegan-capable" is in the list. The view says so in a line under
  its heading, because a filter that quietly means something else is worse than
  none.
* The filters in force are shown as a row of chips above the list, each of them
  removable on its own — with two or three filters running there was nowhere on
  the page that said what the list was narrowed by.
* The preparation time is now on the archive cards. It was the one figure the
  cards never carried, which made "something quick" unanswerable from a listing.

Changed:
* A recipe with no stated preparation time no longer counts as taking zero
  minutes: the field is now empty rather than 0, so "under 20 minutes" lists
  dishes somebody actually timed. The same correction applies to the REST recipe
  search, where an untimed recipe used to pass every time limit.
* A category that happens to be called "Vegan" is shown as a category. It used
  to be reprinted as a diet label, which put an editorial claim beside the one
  computed from the ingredients — two answers to a question people act on.

Fixed:
* The list of recipes on an ingredient page broke off after 24 entries, in the
  middle of the alphabet, and could stay an hour out of date. It is complete and
  current now.

= 3.34.0 =

Added:
* Diets are now a taxonomy on ingredients and products instead of a single
  field, so an ingredient can be vegan *and* gluten-free rather than only one
  of the two. Recipes and plans still work theirs out from their ingredients,
  so nothing has to be kept in step by hand.
* A recipe can name the concrete product an ingredient is cooked with. That
  choice now counts everywhere: its nutrition and its price go into the
  recipe, the meal and the plan, it is named in the ingredient list and on the
  shopping list, and it decides the recipe's diet — a dish whose ingredients
  are all settled reads "Vegan" instead of "Vegan-tauglich".
* The product comparison leaves out every ingredient the recipe has already
  settled: that table asks which packet to buy, and for those the author has
  answered. It anchors on the packet a dish actually uses, and where two
  recipes of one plan choose different ones for the same ingredient, no column
  claims to be the current one — the differences are then measured against
  what the plan really contains.

* The wording of every chip — diets, shelf life, the advertising label,
  servings, times, energy, prices, plan length, categories — is now a setting
  of its own under Settings → MixMyMeals → Chips. Patterns carry placeholders
  in curly braces, so "{count} Portionen" can become "für {count} Personen"
  without touching a translation file. A pattern that leaves out the value the
  chip exists to state is ignored, because it would read the same on every
  recipe.

Fixed:
* A meal plan read in the same request that added meals to it answered from
  the list it had loaded beforehand, and a recipe read straight after being
  saved returned the nutrition it had before the save. Both affected the REST
  API and the plan builder rather than ordinary page views.

= 3.33.1 =

Changed:
* Meals are no longer a search entry point. A meal is a planning of a recipe
  and shows that recipe's dish, scaled to the servings the plan asks for — so
  a visitor arriving from a search result landed on an arbitrary serving size
  instead of on the recipe, once per planning of it. Meal pages now carry
  "noindex, follow" and stay out of the site's own search. They remain fully
  reachable: every meal card on a plan links to one, and those links are
  unchanged.

= 3.33.0 =

Changed:
* Shelf life and storage now sit as a chip in the recipe and meal header,
  beside servings, time and energy, instead of as a sentence under the cooking
  instructions. A sentence alone after the last step read as the opening of a
  section that never came; the header already carries the facts about a dish
  and this is one of them.
* Both facts share one chip. "4 Tage" among stats is a duration with no
  subject — on a plan the same chip means the plan's length — so it reads
  "4 Tage im Kühlschrank", or "4 Tage haltbar" when no storage is recorded.

Removed:
* `[mmm_recipe_keeping]`. It existed only to print that sentence.

= 3.32.0 =

Changed:
* `[mmm_recipe_keeping]` now renders one plain sentence — "Hält sich im
  Kühlschrank 4 Tage." — instead of a labelled block. Two facts on two labelled
  lines announced a section; there is only ever one line of information here,
  and it belongs under the steps as a closing remark, not as a data table of
  size two.
* The sentences are translated whole, not assembled from a verb and a
  preposition at runtime. Word order and plural rules differ per language, and
  a translator handed the parts separately cannot fix a sentence that is put
  together after they are done.
* The child theme drops the heading above it for the same reason: a heading
  over a single sentence promises more than follows.

= 3.31.0 =

Added:
* `[mmm_recipe_keeping]` shows how the finished dish keeps — the shelf life and
  the storage condition together, since neither is an answer without the other.
  On a meal it resolves to the recipe it plans. Renders nothing until somebody
  has filled the fields in.
* A shelf life of 0 reads "Eat on the same day" rather than "0 days": a zero in
  a column of numbers looks like a missing value, and that is the one case that
  has to be unmistakable.

The bundled child theme places it under the cooking instructions on recipe and
meal pages, where the reader has just acquired the question.

= 3.30.0 =

Added:
* `POST /keeping/bulk` writes shelf life and storage for many recipes and
  ingredients in one call — mixed types, up to 500 entries, each judged on its
  own so one bad id does not lose the batch. MCP: `mmm_set_keeping`.
* The answer is deliberately thin: id, type and ok, with failures listed
  separately. Setting these fields one at a time returned each item's whole
  serialization — nutrition, every unit, every product — which is hundreds of
  times more data than the two fields being written.
* `dry_run` reports what would happen and writes nothing.

Omitting a key and sending null are different instructions: an absent key
leaves the stored value alone, `shelf_life_days: null` and `storage_type: ""`
clear it. Without that, filling in shelf lives would wipe every storage type
not mentioned in the same request.

= 3.29.0 =

Added:
* Storage conditions on recipes and ingredients — room temperature, cool and
  dry, refrigerated, frozen — beside the shelf life each already carries. Two
  separate fields again: flour lives in a cupboard, a flour-based sauce lives
  in the fridge.
* Available over REST and MCP as `storage_type`, with the same closed list.
  Anything outside it is rejected with 400, and a value written past the API
  is discarded on read as well.

Stored as post meta with a fixed vocabulary rather than as a taxonomy: this is
guidance about keeping food safe, and a taxonomy would let four spellings of
"refrigerated" grow side by side. There is also nothing to browse — nobody
arrives wanting every recipe that is stored frozen.

= 3.28.0 =

Added:
* `shelf_life_days` on recipes and ingredients over REST and MCP, readable and
  writable. It is serialised as `null` rather than omitted when nothing is
  specified, so a client can tell "nobody has said" from "keeps zero days" —
  which is the whole point of the field.
* Sending `null` clears it, `0` stores a zero, and negative or non-numeric
  values are rejected with 400.

= 3.27.0 =

Added:
* A shelf life in days on recipes and on ingredients — two separate fields
  holding two different quantities: how long the finished dish keeps, and how
  long the raw ingredient keeps. Neither is derived from the other.
* Both distinguish "not specified" from 0. An empty field stores nothing; a
  typed 0 stores a zero, because "has to be eaten the day it is made" is an
  answer and not the absence of one.

= 3.26.1 =

Changed:
* The "(optional)" note moved behind the amount. Wedged between the ingredient
  name and its quantity it split the two things a reader scans a list for.

= 3.26.0 =

Changed:
* The "(optional)" note now sits in its own `span.mmm-ingredient-optional`
  instead of running loose behind the ingredient name — on recipe steps, meal
  steps, both ingredient lists and the shopping list. Themes can style it; the
  bundled child theme sets it in italics.

The PDF and the subscription mails are untouched: neither can reach a theme
stylesheet, so their label stays as it was.

= 3.25.3 =

Fixed:
* The "optional" checkbox added in 3.25.2 did not save. The step save routine
  rebuilds the posted array field by field, and it only rebuilt id, amount and
  amount_id — so the flag was discarded before it reached storage.
* Step images were being cleared on every save, for the same reason: `image`
  was never rebuilt either. Anyone who saved a recipe lost its step images
  without any sign that it had happened.

= 3.25.2 =

Added:
* An "optional" checkbox per ingredient in the recipe step editor. The flag
  itself was already stored and already shown everywhere — on the recipe, in
  the shopping list, in the PDF and in the subscription mails — but nothing in
  the admin ever rendered the field, so it could only be set through the JSON
  importer.

Fixed:
* An ingredient added with "+ Add Ingredient" lost its amount on save. The
  template markup was missing the class the admin script uses to give a cloned
  row its field names, so the amount input went into the form without a name
  and the browser never submitted it.

= 3.25.1 =

Fixed:
* The recipe post type carried "Recipe Description" as its registered
  description, and WordPress hands that to get_the_archive_description() — so
  the placeholder was printed on the public recipe archive. It is empty now.
  The archive text editors maintain is the Recipe Archive Description setting.

= 3.25.0 =

Added:
* `POST /units/bulk-delete` removes several units in one call, each judged on
  its own: units in use are skipped and reported with the recipes holding
  them, the rest go. A batch does not fail as a whole because one unit turned
  out to be in use. MCP: `mmm_delete_ingr_units_bulk`.
* `dry_run` reports what would happen and deletes nothing, and the response
  counts `affected_recipes` — the recipes whose lines would lose their unit.
  With `force` that is the number to look at before agreeing, since those
  lines are read as grams afterwards.

The ids from the audit's `units_unused` group can be passed straight in.

= 3.24.1 =

Added:
* `/audit` reports `plugin_version`. Every group the running version knows is
  always in the response, empty ones with a count of zero — so a group missing
  entirely means the install is older than whatever named it, and that question
  now answers itself instead of looking like a broken endpoint.

= 3.24.0 =

Added:
* `units_unused` in the audit: every unit no recipe references, each entry
  naming the unit *and* its ingredient, since "Dose" on its own identifies
  nothing. Reachable over MCP through `mmm_audit`, and the listed units are
  exactly the ones `mmm_delete_ingr_unit` will remove without a fight.

Changed:
* Unit usage is now collected in a single pass over the recipes
  (`Mixmymeals_Ingredient_Amount::usage_map()`), which `get_usage()` and the
  audit both read. Asking each unit separately opened every recipe once per
  unit — bearable for the one unit an editor is looking at, a cross product for
  an audit over all of them.

= 3.23.0 =

Added:
* `GET /units/{id}/usage` says where a unit is used — which recipes, how many
  lines in each, their status — whether it is the ingredient's default unit,
  and whether it can be deleted. MCP: `mmm_unit_usage`.
* `DELETE /units/{id}`, which did not exist at all: units could be created and
  changed over the API but never removed. It refuses with 409 while recipes
  use the unit and names them; `force=true` deletes anyway. MCP:
  `mmm_delete_ingr_unit`.

Why the refusal matters: deleting a unit in use leaves those recipe lines with
an amount and no unit, and an amount without a unit is read as grams. "1.5
tins" silently becomes 1.5 g — on the recipe, in every plan using it and in the
shopping list.

Changed:
* `Mixmymeals_Ingredient_Amount::get_amount_usage_count()` is now derived from
  a new `get_usage()`, so the admin box and the API answer the same question
  from one scan instead of two.

= 3.22.0 =

Added:
* An ingredient now says over REST which product it resolves through:
  `reference_product`, `reference_product_label`, `product_count`, and
  `own_nutrition` / `own_diet_type` beside the resolved ones. A client could
  previously read 131 kcal without being able to tell whether that figure came
  from the ingredient or from a packet.
* `GET /product-impact?post_id=` returns the product comparison for a recipe
  (per serving), a plan (per day and person) or a meal, which resolves to the
  recipe it plans. MCP: `mmm_product_impact`.
* Two audit groups for product upkeep:
  `ingredients_products_without_reference` (products entered but none chosen,
  so they change nothing) and `products_without_source` (figures with no
  provenance, which go stale invisibly).
* `mmm_audit` in the MCP server. `/audit` had existed over REST for a long
  time but was not reachable from the tool that maintains the data.

= 3.21.0 =

Added:
* Where an ingredient has a reference product, the shopping list names it under
  the amount — brand first, since that is what a shelf is organised by. On the
  plan page, in the PDF and in the subscription mails, which also means it
  appears in the daily ingredient list.

Why: the figures on the page assume that packet. Somebody buying a different
one is not doing anything wrong, but they should be able to see which one the
numbers came from.

The Bring! export is deliberately untouched. Its lines are parsed by Bring!
itself, and a brand in them would change what the app splits on.

= 3.20.0 =

Added:
* The product comparison prints the brand under each product name. Two
  products of one ingredient are often told apart by the brand alone.

Changed:
* A brand is now required. On the ingredient screen the field is marked and
  enforced by the browser for existing products; a new row without one is not
  created, exactly as a row without a name is not.
* `POST /products` requires `brand`, and `mmm_create_product` with it. An
  update sending an empty brand no longer clears the stored one — blanking a
  brand is a loss, not an edit.

Note for API clients: creating a product without `brand` now returns 400. This
also closes a trap, since automation could otherwise create products the admin
screen would refuse to save until somebody filled the brand in by hand.

= 3.19.0 =

Added:
* The product comparison on plans and dishes carries a "Diet" row above the
  figures: what each product states, and what is in force in the leading
  column. It is left out entirely where nobody has classified anything.

Why above the numbers: "can I still call this vegan" is a different kind of
question from "how much fat", and it is the one people scan for.

Note: a product that states nothing gets a dash here, exactly as it does for
nutrition. The ingredient's own classification would stand in that case, but
printing it in the product's column would read as that brand claiming it — and
this is a label people act on.

= 3.18.1 =

Fixed:
* Removed an unused, unescaped parameter from the products meta box. No caller
  ever passed it, so nothing could reach the page through it, but it tripped
  the escaping check and would have been a hole the day somebody used it.

= 3.18.0 =

Added:
* Products carry their own vegan/vegetarian classification. Where one is set,
  it overrides the ingredient's — in both directions, since a product can be
  stricter (pasta with egg) or more precise (a margarine certified vegan where
  the ingredient was only marked vegetarian). Editable on the ingredient
  screen, and available over REST and MCP as `diet_type`.
* Left empty, the packet counts as unchecked and the ingredient's own
  classification stands.

Why: this varies by brand, not by ingredient. Pasta is vegan until a
manufacturer puts egg in it, cheese vegetarian until one uses animal rennet.

Note: because it resolves through the reference product, choosing one can
change what a recipe is labelled — including making it vegan. That label is
only as good as the product data behind it.

= 3.17.0 =

Changed:
* The product currently supplying an ingredient's figures is marked with an
  asterisk after its name instead of a "currently used" line under it. The
  heading row is one line again.
* Explaining the asterisk is the theme's job. The marker carries the class
  `mmm-product-impact__ref-mark`, so a caller can look for it and print a
  legend only when a table actually earned one — the bundled child theme does
  exactly that under both tables.

Note for anyone calling the shortcodes outside the bundled theme: the words
"currently used" are no longer in the output. Add a legend, or the asterisk
stands unexplained.

= 3.16.0 =

Changed:
* The product comparison has no separate "as planned" column any more. The
  reference product leads the table with its own absolute figures instead of a
  column of ±0, and where no reference is set a "Typical values" column of the
  ingredient's own figures takes that place. Every other column still states
  its difference to it.

Why: the extra column repeated what the leading one already said. Whichever
product is in use is what the dish or plan currently holds, so it can carry
those numbers itself.

= 3.15.0 =

Added:
* `[mmm_meal_product_impact]` brings the product comparison to a single meal,
  stated per serving. Placed under the nutrition table on the meal page. It
  answers for a recipe too, so a meal resolves to the recipe it plans.

Why per serving: a plan spreads one meal across its whole length, so a real
choice can arrive as a couple of kilocalories a day. On the dish itself there
is nothing to spread it over — 150 g of an ingredient and a product 28 kcal
richer per 100 g is the full 42 kcal, on the plate.

Changed:
* The comparison itself moved to `Mixmymeals_Product::impact_groups()` and the
  table markup to one renderer, so the plan view and the dish view differ in
  their divisor and two column headings and in nothing else.

= 3.14.2 =

Changed:
* `[mmm_meal_plan_product_impact]` renders the tables only. The sentence
  introducing them moved to the theme, next to the heading it belongs with, so
  both are worded and translated in one place.

Note for anyone calling the shortcode outside the bundled child theme: it no
longer emits that sentence. Add your own if the tables need introducing.

= 3.14.1 =

Removed:
* The per-meal figure added in 3.14.0. Two numbers stacked in every cell of a
  seven-row table made it hard to read, and a comparison nobody can scan is
  worth less than the information the second number added.

= 3.14.0 =

Added:
* A second, smaller figure under every difference: the same difference in the
  meal the ingredient appears in. Removed again in 3.14.1.

= 3.13.1 =

Fixed:
* The product comparison counted a recipe that uses an ingredient in several
  steps as several meals — "in 3 meals" for one dish that seasons in three
  places. The quantities were always right; only the count beside the
  ingredient name was wrong.

= 3.13.0 =

Changed:
* A figure a product does not state takes no part in the plan's product
  comparison at all. It shows a dash, and it is left out of the ranking and of
  the test that decides whether an ingredient is worth listing — no substitute
  value is used anywhere.

Why: 3.12.0 filled the gap with the ingredient's typical value and printed the
resulting difference. That figure is true of the plan and false of the packet,
and this table is about packets. A product that says nothing about fat should
not have a fat number attributed to it.

Note: where a product does state a figure, the comparison remains exact — that
is still verified against actually selecting the product and recomputing.

= 3.12.2 =

Fixed:
* The daily average counted a day by whether it had any energy, not by whether
  it had meals. Two consequences: filling in one recipe's nutrition could
  *lower* a plan's reported daily average, because the divisor grew by a whole
  day while the sum grew by a little; and the product comparison could promise
  a figure the plan would never reach, because a day at zero kcal that a
  product lifts above zero joins the divisor and the average stops being
  linear.

Note: on plans that contain meals whose recipes carry no nutrition figures yet,
the daily average shown on the plan page, in the subscription mail and in the
PDF will drop. Those days were being left out of the division; they are days
somebody eats on, and they now count.

= 3.12.1 =

Fixed:
* The "as planned" column of the product comparison averaged the plan over its
  full length, while the nutrition overview two sections above averaged over
  the days that carry meals. On a seven-day plan with meals on three days the
  same page stated 51 and 120 kcal for the same thing. The rule now lives in
  one method, `Mixmymeals_Meal_Plan::calc_nutrition_per_day_person()`, which
  the overview, the subscription mail, the PDF and the comparison all call.

= 3.12.0 =

Changed:
* The product comparison on a plan covers all seven nutrition figures, not only
  energy. One column holds the plan as it stands, one per product holds the
  differences.
* An ingredient now qualifies when any figure moves, not only when energy does.
  Two hams with identical calories and twice the salt used to be dropped from
  the list entirely — which hid exactly the choice worth making.

Fixed:
* A product silent on a figure showed no difference at all, even when the
  product it would replace stated one. Switching to it really does change the
  plan, because the ingredient's typical value carries over. The figure is now
  shown, faded, with a note saying where it comes from.

= 3.11.0 =

Added:
* `[mmm_meal_plan_product_impact]` answers what the choice of product is worth
  over a week. For each ingredient of the plan that has several products, it
  gives the resulting energy per day and person and the difference to what the
  plan currently states. Rendered under the shopping list.
* Ingredients whose products do not actually pull the figure apart are left
  out, and a product that states no energy of its own gets a dash rather than a
  zero difference — it cannot move the plan because nobody wrote its figure
  down, which is not the same as it matching.

Why: the ingredient page shows what a packet contains per 100 g. What somebody
standing in a shop can act on is what a week comes to, and that is arithmetic
nobody should have to do in their head.

Note: the figures are computed as differences, not by re-running the plan once
per product. Nutrition is linear in weight, so the two agree exactly; this was
verified against actually setting each product as the reference.

= 3.10.2 =

Changed:
* Sources are back in the heading cell of their product column, as "Source: …",
  instead of a footnote list under the table. They sit with the product they
  belong to. The line is width-capped so one wordy source cannot set the width
  of its column and squeeze the figures in all the others.

= 3.10.1 =

Removed:
* The "Comparison basis" chip on the anchor column of the product table. Which
  column the arithmetic starts from is not a property of the product, and the
  note under the table already says which one it is. As a chip beside a brand
  name it looked like a distinction the brand had earned.

= 3.10.0 =

Changed:
* The product table now states figures relative to one column instead of seven
  sets of absolutes. That column keeps its own numbers; the rest read +12,0 g
  or −30 kcal. The reference product anchors it, or failing that the
  lowest-energy product, and the anchor moves to the front.
* A difference needs a figure at both ends. If either the anchor or the product
  is silent on a value, the cell stays a dash rather than counting the silence
  as zero.

Why: seven columns of absolutes make the reader do the subtraction, which is
the one thing a comparison table exists to spare them. Differences are also
deliberately uncoloured — more protein and more salt would get the same green,
and a colour here reads as a verdict on a brand.

= 3.9.1 =

Fixed:
* The heading cells of the product table set the brand and the package size in
  type too small to read, and ran the lines together into one string wherever
  the plugin stylesheet had not arrived. They are block elements now and need
  no stylesheet to stack.
* Sources moved out of the heading cells into a footnote list below the table.
  A real one is a sentence, not a caption, and in the heading it either shrank
  to nothing or pushed the figures off the screen.

= 3.9.0 =

Added:
* `[mmm_ingredient_products]` lists an ingredient's products on its page: one
  column per product with the figures its packet states, the brand, the package
  size and the source of the numbers. The product the ingredient's own nutrition
  comes from is marked.
* A value the product does not state shows a dash, never a zero.

Why: an ingredient carries figures good enough to plan with, a product carries
what one packet says. Yoghurt at 0.1 % or 10 % fat is not a rounding difference,
and a reader deciding which one to buy needs to see the packets, not an average
of them.

= 3.8.2 =

Removed:
* `[mmm_nutrition_comparison]`, added in 3.8.0, and with it the parameter that
  let a caller read an ingredient's own figures past its reference product.
  Ingredient nutrition again has exactly one read path.

Why: putting two sets of figures next to each other asked the reader to
adjudicate between them, which is not something a recipe page can help with.
The nutrition table states one number, which is what the reference product is
for.

= 3.8.1 =

Fixed:
* The nutrition comparison sat flush against the recipe's own nutrition table,
  so its header row read as a second header inside that table rather than the
  start of a different one. It has a heading and space above it now.

= 3.8.0 =

Added:
* `[mmm_nutrition_comparison]` puts a recipe's two nutrition figures side by
  side: the typical values of its ingredients, and what the products they
  resolve through actually state. It names the products responsible and lists
  only the values that differ.
* It renders nothing unless a recipe has a reference product somewhere and the
  two figures really diverge, so an ordinary recipe page is unaffected.

Why: a single figure claims a precision it does not have. "480 kcal" reads as
a measurement when it is a plan built from average ingredients. Showing what
one specific yoghurt does to that number is more honest than either figure on
its own.

= 3.7.4 =

Fixed:
* The nutrition fields in the product table wrapped onto two lines and the
  grey stripe stopped a third of the way across, because the flex layout sat
  on the table cell itself — display:flex takes a <td> out of the table and it
  collapses to the width of the first column. The layout now sits in a
  container inside the cell and the row uses its full width.
* The nutrition block carries a caption, the two action controls share one
  cell, and two labels that were still English are translated.

= 3.7.3 =

Changed:
* The product table alternates white and grey like the units table above it,
  but per product rather than per row — a product spans two rows, and striping
  each row separately is what made it unreadable in the first place.
* Product name, brand and package weight now carry labels instead of relying
  on placeholder text, which disappears as soon as a field is filled and left
  the columns unidentifiable on a table with entries in it.

= 3.7.2 =

Fixed:
* The product table on the ingredient screen was hard to read. It used
  WordPress's striped table style, which alternates the background per row —
  and a product occupies two of them, so every product came out cut in half,
  its top row light and its bottom row dark, while neighbouring products ran
  together. Products are now separated by a rule instead, and the seven
  nutrition fields line up in even columns rather than drifting with the
  length of their labels.
* The styling moved from inline attributes into assets/css/admin.css, where
  it can be overridden.

= 3.7.1 =

Changed:
* The radio button on the ingredient's product table no longer says
  "Reference" but "Use this product's nutrition". That is all it does — it
  does not mark a product as the one to buy, and the old label invited the
  opposite reading. Package weight, brand and source are stored but not yet
  used by anything.
* The explanation above the table is shorter.

= 3.7.0 =

Added:
* Products over REST: `POST /products`, `GET|POST|DELETE /products/{id}` and
  `GET /ingredients/{id}/products`, all in the mixmymeals/v1 namespace. The
  nutrition object touches only the keys it carries, and `null` deletes one
  rather than storing a zero — the response keeps nulls for the same reason.
* The same five as MCP tools, so an assistant can record what a packet says
  and mark which product an ingredient resolves through.

= 3.6.0 =

Added:
* Products can now be edited on the ingredient screen, in a table below the
  units: name, brand, package weight, the seven nutrition values and a note
  on where those figures came from. One product per ingredient can be marked
  as the reference, and the ingredient then uses its values — value by value,
  so anything the packet does not state still comes from the ingredient.
* Nutrition fields left empty delete the stored value rather than saving a
  zero. "Not stated on the packet" and "contains none" are different claims,
  and the second is a claim about somebody else's product.

= 3.5.0 =

Added:
* Products: a concrete, branded article an ingredient can be bought as, with
  its own nutrition, package weight, brand and a note on where the figures
  came from. An ingredient can point at one of them as its reference, and its
  nutrition then resolves through it — key by key, so a packet stating only
  energy still leaves the rest to the ingredient.
* This is the data model only. Nothing changes until products are created,
  and there is no editing screen yet.

= 3.4.1 =

Changed:
* The mail template rate-recipes.html is now rate-recipe.html. Existing
  sending rules are redirected automatically when they are read, including
  ones in a subfolder, so nothing needs changing by hand — and a settings
  backup restored later is covered too. Without that a rule pointing at the
  old name would simply have stopped sending, with nothing but a line in the
  log to show for it.

= 3.4.0 =

Added:
* {{ plan_rating_links_html }} and {{ plan_upload_links_html }}: rating and
  photo-upload links for **every** recipe in the plan, not just one day's.
  after-end.html uses them, which is the point — a mail sent once the plan is
  over asks about everything that was cooked, and the existing per-day blocks
  would only have offered the last day's recipes.
* The per-day blocks {{ rating_links_html }} and {{ upload_links_html }} are
  unchanged.

= 3.3.0 =

Added:
* Two sending rules for the end of a plan: "On the last plan day" and "The
  day after the last plan day", with templates on-end.html and
  after-end.html. The first is a normal day mail that says it is the last
  one; the second looks back and asks for a rating or a photo.
* Note for anyone writing their own after-end template: the plan is over by
  then, so there is no "today" to talk about. Every day-scoped placeholder —
  the weekday, the meal list, the ingredients, all day_* values — resolves to
  the LAST plan day, not to the day the mail goes out.

= 3.2.3 =

Changed:
* The sending rule "The evening before each plan day" is now called "The day
  before each plan day". Every rule carries its own time, defaulting to 08:00,
  so the old label promised an evening the rule never set — out of the box it
  sent at eight in the morning.

Fixed:
* That rule and "The day before the plan starts" both produced a mail on the
  day before the plan begins, both about its first day, so a site running
  both sent two mails covering the same ground. The more specific one wins
  now and the per-day rule starts a day later. On its own it is unchanged and
  still covers the first day — otherwise nobody would hear about it in
  advance. Existing subscriptions drop the redundant slot at their next
  resync unless it has already gone out.

= 3.2.2 =

Fixed:
* The day summary in subscription mails, {{ day_summary_html }}, read "Day
  total per person: ~1 951 kcal · approx. 7,40 €". A price has no business
  under a heading that promises what you take in that day, least of all as
  the most prominent line above the meals. It now carries the day's
  nutrition. The price is unchanged as data and still available on its own
  through {{ day_cost }} and {{ currency }}.
* The summary and the nutrition line were assembled separately — one from the
  energy the meal list added up itself, the other from the plan's nutrition —
  so the same day could be described by two different numbers. Both are built
  from one source now.

= 3.2.1 =

Fixed:
* Paragraphs in subscription mails came out at different sizes and in
  different colours depending on whether the plugin or the template had
  written them. The body's size and colour lived only in the mail layout's
  <style> block, on a class — the least reliable place to put them, since
  Gmail drops that block in clipped and forwarded messages and Outlook
  handles class selectors poorly. When it went, paragraphs carrying no inline
  style of their own fell back to the client's defaults while the rest kept
  theirs. Size, line height and colour now sit inline on the body container,
  in both the plugin's layout and any theme override, and the paragraphs the
  plugin renders no longer carry their own.
* Tables, captions and the day summary keep their smaller, quieter styling on
  purpose: a nutrition table is tabular data laid out like a food label, not
  prose.

= 3.2.0 =

**How divisible a unit is, is now a single number on the unit.** 1 means
whole ones only, 2 that it can be halved, 4 quarters, and an empty field that
any amount will do. The "Indivisible" checkbox next to it is gone: it said
the same thing as a divisor of 1, which meant the state had two
representations, every save had to reconcile them, and entering 1 in the
field did the *opposite* of what it reads like, because the divisor only
counted from 2 upwards.

Existing units are converted automatically on the first visit to wp-admin
after the update — the flag becomes a divisor of 1. Nothing changes about how
a unit behaves at any point: until the conversion runs, the old flag is still
read, so a site whose admin nobody opens keeps working exactly as before. As
with any data migration, take a backup first.

Changed:
* `set_indivisible( false )` now clears the restriction entirely rather than
  only the "whole ones" part. False means "may be split", so leaving a
  divisor of 4 in place would contradict the caller.
* Over REST a unit carries `divisor` and a read-only `step_divisor`.
  `is_indivisible` still works, reads as `divisor === 1` and writes as 1 or
  0; prefer `divisor`, which wins when both are sent.
* The MCP server gained `divisor` on `mmm_create_ingr_unit` and
  `mmm_update_ingr_unit`; its `is_indivisible` parameter is marked deprecated.
* The readme and the code no longer name specific regulations for the
  nutrition reference intakes or the disclosure label. What a site has to
  show, and in what form, depends on its content and market — not on a
  plugin.

= 3.1.0 =

Added:
* Subscription mails can report the full nutrition picture, not just energy
  and the three macros. Sugars, fibre and salt were being calculated for
  every plan and then discarded. New placeholders cover a food-label style
  table with each figure's share of the reference intake, a breakdown per
  dish, and the plan's daily average — see templates/emails/example.html.
* Reference intakes for an average adult (2 000 kcal) put the numbers in
  context: "1 045 kcal" says little, "52 % of the reference intake" says what
  it means. The values and the accompanying note are filterable via
  `mixmymeals_reference_intake` and `mixmymeals_reference_intake_note`, so a
  site aimed at a specific audience can set its own.
* Ingredient units can state how finely they may be split. A tin that can be
  halved carries a divisor of 2, so a scaled recipe asks for half a tin
  rather than 0.37 of one, and the shopping list buys in halves too.

Fixed:
* The plan page computed its nutrition differently from the mail and the
  PDF — a servings-weighted average against one serving of each meal — so
  the same plan quoted different figures depending on where you read it. All
  three now average the days that actually carry meals.
* The shopping list treated any unit that was not marked indivisible as
  something to weigh, and printed counts as whole numbers. Half a tin came
  out as a whole one.

Changed:
* One set of nutrition labels everywhere. Recipes said "Calories" where
  plans said "Energy" and the calculator said "Carbs", for the identical
  figure. Tables now follow a food label's order and wording, with "of which
  sugars" as the sub-entry of carbohydrate.
* The PDF gained a table for an average day with all seven figures and their
  share of the reference intake, after the existing per-day breakdown.

= 3.0.0 =

**Instagram and Pinterest publishing has moved into a separate plugin,
MixMyMeals Social.** Install and activate it to keep posting; your connected
accounts, scheduled posts and settings carry over untouched, because the
option names, user meta and cron hooks are unchanged. Without it this plugin
keeps every recipe, plan and shopping-list feature but posts nowhere — and it
now makes no external API calls at all.

Added:
* Disclosure labelling for commercial and guest content. A recipe or plan can
  be marked as a paid placement, a cooperation or an unpaid guest
  contribution; the first two render a visible "Advertisement" label, guest
  contributions a quieter "Guest author" one. The label appears on single
  pages, archives, browse cards and inside meal plans, and a meal inherits it
  from the recipe it plans. The label is not meant as a display option: its
  structural CSS cannot be themed away, so a disclosure a site owner has
  chosen to show cannot be hidden again by accident.
* External authors are now entities rather than free text repeated on every
  post. An author exists once, is picked from a list on the recipe or plan,
  and is edited on their own screen — so a bio or link is corrected in one
  place instead of per contribution. Existing author fields are migrated
  automatically; the old values are left in the database untouched.
* A `mixmymeals_admin_board_services` filter so add-ons can contribute their
  own actions to the frontend admin panel, plus filters for settings tabs,
  settings fields and cleanup reporting.

Fixed:
* A fatal error that broke saving recipes entirely. Every meta box on the
  recipe screen — steps, details, equipment, image credit — silently failed
  to save.
* Translations were loaded too early for WordPress 6.7, which refused them
  and fell back to the English source strings.
* `[mmm_cart_badge]` printed the translation catalogue's header metadata into
  the page on translated sites, because its default labels were an empty
  translatable string.

Changed:
* The PDF stylesheet moved to `assets/css/pdf.css` and is now editable like
  any other stylesheet.
* `mmm_write_to_log()` is now `mixmymeals_write_to_log()`.
* The plugin passes WordPress's Plugin Check with no findings.

= 2.4.1 =
* Fixed a fatal error on the recipe list in wp-admin (and on any page showing
  recipe nutrition) when an ingredient had a nutrition field that was never
  filled in. PHP 8 rejects '' in arithmetic, where PHP 7 silently read it as 0.
  Mixmymeals_Ingredient::get_nutrition() now returns float|null instead of raw
  strings, and every nutrition calculation casts defensively.

= 2.4.0 =
* New Mixmymeals_Meal_Plan::build_short_amount_string() for teasers: one figure
  per ingredient instead of compounds like "3x EL + 400 g (~ 430 g)", switching
  to kg from 1000 g. The full breakdown stays on the meal plan page.
* Internal: the cart and PDF AJAX endpoints and the amount formatter moved out
  of Mixmymeals_Shortcodes into the classes they belong to. No behaviour change.

= 2.3.0 =
* Settings: own tabs for Ingredients and Equipment. Their URL slugs and archive
  texts moved out of the General tab, together with the affiliate disclosure.
  Option names are unchanged, so saved values are kept.
* Equipment REST: POST and PUT now accept content, categories, affiliate_links
  and featured_image, so a piece of equipment can be created complete in one
  call. Responses include content and featured_image.

= 2.2.0 =
* Equipment: affiliate links per piece of equipment (shop, URL, note) with an
  editor meta box, output on the equipment page as buttons carrying
  rel="sponsored nofollow noopener", and a configurable advertising disclosure
  under Settings -> MixMyMeals.
* Equipment REST responses now include categories, affiliate links and the
  recipe count; both can be written via PUT /equipment/(id).

= 2.1.0 =
* Equipment: new category taxonomy, the archive index is grouped by category,
  and the admin list shows category and recipe count per piece of equipment.
* The recipe lookup for a piece of equipment moved into Mixmymeals_Equipment
  and now caches the full result, so callers with different limits no longer
  share a mismatched cache entry.

= 2.0.1 =
* Meal plan builder: an empty planner now points to the recipe archive instead
  of showing an empty drop zone.

= 2.0.0 =
* Instagram publishing: branded carousels for meal plans (cover, overview, one
  slide per recipe, CTA), single-image recipe posts, per-slide captions,
  immediate and scheduled posting with fresh image rendering.
* Pinterest publishing: immediate and scheduled pins with backlinks.
* Per-user social accounts: users connect their own Instagram/Pinterest
  credentials on their profile; scheduled posts run with the scheduler's
  account. Scheduled-posts overview across channels and users.
* Frontend admin panel on plan/recipe pages (post, schedule, draft, trash).
* SEO: schema.org Recipe rich-results markup, plan ItemList, Open Graph and
  Twitter Card tags.
* Related recipes (“goes well with” / “fits with”) and “featured in these
  plans” sections on recipe pages.
* Community meal photos with moderation and EXIF stripping; ratings extended
  to newsletter subscribers.
* Cookbook-style rendering for recipes without a photo (placeholder image is
  no longer shown on the site).
* Per-day calorie totals in plans and the frontend planner.
* Configurable notices on all visitor-input forms.
* GDPR: personal-data exporters/erasers, suggested privacy-policy text, clean
  uninstall with optional data removal.
* REST API for recipes, ingredients, units, plans, meals, recipe search,
  post status and publishing; AI-friendly one-call meal-plan builder.
* Rewrite rules flush automatically on activation (no more 404s on fresh
  installs); SameSite cart cookie; large dead-code cleanup.

= 1.4.3 =
* Harden REST API authorisation (capability and per-object checks).
* Sanitise recipe step content on write.
* Various security and code-quality improvements.

== Upgrade Notice ==

= 4.8.2 =
Rankings refresh right after a plugin update.

= 4.8.1 =
Cost per serving no longer rounds spoons and pieces up per serving; prices drop.

= 4.8.0 =
[mmm_recipe_ranking] can filter by price per serving (max_cost="2,50").

= 4.7.1 =
Diet rankings mark dishes that are only a variant of the recipe.

= 4.6.1 =
Shopping list details print amounts as "200 g" and "2× EL".

= 4.6.0 =
[mmm_ingredient_ranking] can rank a hand-picked list of ingredients (include="…").

= 4.5.1 =
The bottom "To the planner" bar is no longer built by the plugin; add one to your footer if you want it.

= 4.5.0 =
New shortcode [mmm_ingredient_ranking] for tables like "foods richest in protein", with exclusions per ingredient and category.

= 4.4.1 =
Recipe facet views (vegan, under 20 minutes …) get their own canonical address.

= 4.4.0 =
New shortcode [mmm_recipe_ranking] for ranked recipe lists ("richest in protein", "cheapest per serving").

= 4.3.2 =
The visitor-plans view shows plans saved from the planner again.

= 4.3.1 =
Meal-plan cards show the weekdays in the plan's order.

= 4.3.0 =
Premium plans: meal plans that open with an access code only, with a PDF download for buyers (Printer 3.1.0).

= 4.2.3 =
The recipe archive needs far fewer database queries and loads faster.

= 4.2.2 =
The access-code field no longer has a help-text setting; put such a note on the page itself.

= 4.2.1 =
The help text under the access-code field can be edited again.

= 4.2.0 =
Sell meal plans with access codes: a code in the PDF opens the plan's page.

= 4.1.4 =
"Save Plan" keeps working after the planner has been redrawn without a reload.

= 4.1.3 =
Plan cards carry their disclosure label; the archive's filter counts match the list. Update MixMyMeals Hello Child to 2.3.4 together with this release.

= 4.1.2 =
Removes the "have it" switch from shopping lists. Update MixMyMeals Hello Child to 2.3.3 together with this release.

= 4.1.1 =
Shopping-list ticks are kept per list instead of once for the whole site. Existing ticks move to the planner's list.

= 4.1.0 =
Fixes the shopping-list ticks and the planner's save bar after a redraw; adds [mmm_archive_results] and a main plan action. Update MixMyMeals Hello Child to 2.3.0 together with this release.

= 4.0.2 =
Fixes the plan archive search inside page-builder loops (Elementor). No changes to data or markup.

= 4.0.1 =
The cards of [mmm_recipes_index] no longer carry the Astra parent theme's class names. Update MixMyMeals Hello Child to 2.0.1 together with this release, or the grouped recipe overview loses its card layout.

= 4.0.0 =
The planner's markup changed (cards with "Adjust", one start-day select, a folded nutrition box, day sheet, recipe picker, plan start, week at a glance, shopping-list ticks). These classes are styled by MixMyMeals Hello Child; MixMyMeals Astra Child does not know them yet.

= 3.73.0 =
A meal plan's button row gained "Subscribe". Which buttons it shows, in which order and with or without their captions is set in MixMyMeals Astra Child 1.18.0.

= 3.72.1 =
The save bar's new "Clear Plan" link is styled by MixMyMeals Astra Child 1.17.1.

= 3.72.0 =
Mails use neutral colours unless the theme supplies its own through mixmymeals_mail_colors — update MixMyMeals Astra Child to 1.17.0 alongside.

= 3.35.0 =
Recipes can now be filtered by diet, time and the ingredients you have.

= 3.34.0 =
Diets became a taxonomy, a product chosen in a recipe now counts everywhere, and every chip's wording is configurable.

= 3.33.1 =
Meal pages are no longer indexed; the recipe answers for the dish.

= 3.33.0 =
How a dish keeps moved into the header as a chip.

= 3.32.0 =
How a dish keeps now reads as one sentence.

= 3.31.0 =
Recipe and meal pages can show how the dish keeps.

= 3.30.0 =
Shelf life and storage can be set in bulk.

= 3.29.0 =
Recipes and ingredients can each record how they are stored.

= 3.28.0 =
Shelf life is readable and writable over REST and MCP.

= 3.27.0 =
Recipes and ingredients can each carry a shelf life in days.

= 3.26.1 =
The "(optional)" note follows the amount instead of the name.

= 3.26.0 =
The "(optional)" note is now styleable via span.mmm-ingredient-optional.

= 3.25.3 =
Fixes the optional checkbox not saving, and step images being lost on save.

= 3.25.2 =
Ingredients can be marked optional again, and newly added ingredients keep their amount.

= 3.25.1 =
Removes a placeholder text that showed on the recipe archive.

= 3.25.0 =
Units can be deleted in bulk, with a dry run.

= 3.24.1 =
The audit says which plugin version answered.

= 3.24.0 =
The audit lists units no recipe uses.

= 3.23.0 =
Units can be checked for use and deleted over the API.

= 3.22.0 =
Products are fully reachable over REST and MCP, including the comparison and two audit checks.

= 3.21.0 =
Shopping lists name the chosen product.

= 3.20.0 =
Brands are shown in the comparison and are now required. API clients must send `brand` when creating a product.

= 3.19.0 =
The product comparison shows vegan/vegetarian per product.

= 3.18.1 =
Internal cleanup in the products meta box.

= 3.18.0 =
Products can carry their own vegan/vegetarian classification.

= 3.17.0 =
An asterisk replaces the "currently used" label; the theme supplies its legend.

= 3.16.0 =
The product comparison drops its separate "as planned" column.

= 3.15.0 =
Meals show the product comparison too, per serving.

= 3.14.2 =
The product comparison's intro sentence moved to the theme.

= 3.14.1 =
Reverts the per-meal figure; the comparison reads one number per cell again.

= 3.13.1 =
Fixes the meal count beside an ingredient in the product comparison.

= 3.13.0 =
Unstated product figures show a dash instead of a substituted value.

= 3.12.2 =
Daily averages count days by their meals. Plans with meals lacking nutrition data will show a lower average.

= 3.12.1 =
Fixes a daily average that disagreed with the plan's own nutrition overview.

= 3.12.0 =
The plan's product comparison covers all seven nutrition figures.

= 3.11.0 =
Meal plans show what the choice of product is worth over a week.

= 3.10.2 =
Sources move back into the product column heading.

= 3.10.1 =
Drops the "Comparison basis" chip.

= 3.10.0 =
The product table reads as differences to one column now.

= 3.9.1 =
Readable headings and footnoted sources in the product table.

= 3.9.0 =
Ingredient pages now list the products behind an ingredient.

= 3.8.2 =
The nutrition comparison from 3.8.0 is gone again.

= 3.8.1 =
Spacing and a heading for the nutrition comparison.

= 3.8.0 =
Adds a shortcode comparing a recipe's typical nutrition with the products
chosen for its ingredients. Place it where you want it; it stays silent
otherwise.

= 3.7.4 =
Layout fix for the product table on the ingredient screen.

= 3.7.3 =
Presentation only, on the ingredient's product table.

= 3.7.2 =
Readability fix for the product table on the ingredient screen.

= 3.7.1 =
Wording only, on the ingredient's product table. No behaviour changes.

= 3.7.0 =
Adds REST endpoints and MCP tools for products. Nothing changes for existing
installations.

= 3.6.0 =
Adds a Products table to the ingredient screen. Nothing changes until you
create products and mark one as a reference.

= 3.5.0 =
Adds the data model for products behind ingredients. Inert until you create
any; no action needed.

= 3.4.1 =
Renames one mail template; existing rules are redirected automatically. If
you keep your own copy of rate-recipes.html in a theme, rename it to
rate-recipe.html.

= 3.4.0 =
The end-of-plan mail now lets subscribers rate every recipe of the plan, not
only the last day's. No action needed.

= 3.3.0 =
Adds two sending rules for the end of a plan. Nothing changes unless you add
them under Settings → Subscriptions.

= 3.2.3 =
A sending rule was renamed and no longer duplicates the mail sent the day
before a plan starts. Check Settings → Subscriptions if you run both rules;
subscribers get one mail that morning instead of two.

= 3.2.2 =
The day summary in subscription mails shows nutrition instead of a price. If
your template uses {{ day_summary_html }} and you want the cost somewhere,
{{ day_cost }} still provides it.

= 3.2.1 =
Fixes uneven text size and colour in subscription mails. Worth updating if
you send them; nothing else changes.

= 3.2.0 =
A unit's divisibility is one number now (1 = whole ones, 2 = halves); the
Indivisible checkbox is gone. Existing units convert automatically on the
first wp-admin visit and behave unchanged until then. Take a backup, as with
any data migration.

= 3.1.0 =
Nutrition figures now agree across recipes, plans, the PDF and mails, and are
shown against a reference intake. Expect changed numbers and labels on
the plan page, which had been averaging differently. Units can now be split
in halves or quarters.

= 3.0.0 =
Instagram and Pinterest publishing has moved to the separate MixMyMeals Social
plugin. Install and activate it before updating if you post to either — your
accounts, scheduled posts and settings carry over. Everything else is
unaffected. Also fixes a fatal error that prevented recipes from saving.

= 2.0.0 =
Major release: social publishing (Instagram/Pinterest) with per-user accounts,
SEO rich results, GDPR tooling and a large cleanup. Users who post to social
media must store their credentials on their WordPress profile.

= 1.4.3 =
Security hardening for the REST API and recipe content. Update recommended.
