---
name: run-test
description: Run one of the plugin's assertion scripts (tools/*-test.php) against the local Local-by-Flywheel install, including finding the MySQL socket and cleaning up test posts. Use after changing code, when asked to test, or to check a subject.
---

# Run a test script

There is no PHPUnit suite. `tools/*-test.php` are assertion scripts that run against a real install (terms, meta, products and the caches between them are what they test), create their own posts and delete them again. **Run the one for the subject you touched.**

## 1. Find the socket and check the site

MySQL listens on a private socket under `~/Library/Application Support/Local/run/<id>/mysql/mysqld.sock`. The id changes when Local restarts and several sites may run side by side, so **check `home_url()` before running anything** — the wrong socket silently belongs to another site.

```bash
for s in ~/Library/Application\ Support/Local/run/*/mysql/mysqld.sock; do
  echo "$s"
  (cd "/Users/timo/Local Sites/mixmymeals/app/public" && \
   wp --exec="define('DB_HOST','localhost:$s');" eval 'echo home_url(), "\n";' 2>/dev/null)
done
```

Use the socket whose answer is `http://mixmymeals.local`.

## 2. Run

```bash
cd "/Users/timo/Local Sites/mixmymeals/app/public"
wp --exec="define('DB_HOST','localhost:<socket>');" \
   eval-file wp-content/plugins/mixmymeals/tools/<subject>-test.php
```

Subjects: `diet`, `meal-diet`, `excluded-products`, `reference-product`, `product-usage`, `bulk-update`, `cooking-factor`, `nutrition-coverage`, `traffic-light`, `reference-intake`, `prep-steps`, `ingredient-units`, `meal-text`, `ingredient-list`, `password`, `premium`, `plan-meals`, `plan-number`, `plan-servings`, `plan-eaters`, `plan-subscribe`, `planner-shopping`, `planner-templates`, `planner-tools`, `cart-share`, `recipe-ranking`, `ingredient-ranking`, `equipment`, `privacy-policy`, `admin-structure`, `author-image`, `access-key`, `subscription-message`, `mail-campaign`, `disclosure`, `amount-format`, `plan-cost`, `shopping-packages`, `eaten-share`, `unlisted`, `my-plans`, `nutrition-calculator`, `nutrition-filter`, `meal-slot`, `legacy`, `mcp`, `rating-photo`. `ls tools/*-test.php` is the truth.

Report failures with their output; never call a run green that was cut short.

## 3. Clean up after a run cut short

Test posts are titled `T …` or `R<n>` and carry the brand `ZZ`. List them before deleting anything, delete only those.

## Writing or extending a script

- Save callbacks are tested by a **round trip through the callback**, not through the setter behind it.
- AJAX handlers need `define( 'DOING_AJAX', true )` and a filtered `wp_die_handler`, or `wp_send_json()` ends the script at the first call.
- `admin-structure-test.php` builds the real admin menu by requiring `wp-admin/menu.php`; that works under wp-cli once `$pagenow`, `$self` and a current screen are set.
- The install holds almost no content: build plans, nutrition and shopping lists in the script and remove them afterwards.
- The active theme locally is Twenty Twenty-Five, not the Hello child theme — loading a page proves nothing about the child theme's templates.
