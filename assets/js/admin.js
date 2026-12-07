jQuery(document).ready(function ($) {
    /* ===========================
       GLOBAL AJAX SETTINGS
    ============================ */
    const ajaxUrl = window.mixmymealsAdmin?.ajaxurl || window.ajaxurl || '/wp-admin/admin-ajax.php';
    const ajaxNonce = window.mixmymealsAdmin?.nonce || '';

    /* ===========================
       DYNAMIC MEAL DATE SELECTION
       — dependent on selected Meal Plan
    ============================ */
    const $mealPlanSelect = $("#mmm_parent_id");
    const $mealDateInput = $("#meal_date");

    const updateMealDateLimits = () => {
        const $selected = $mealPlanSelect.find("option:selected");
        const start = $selected.data("start");
        const end = $selected.data("end");

        if (start && end) {
            $mealDateInput.attr("min", start).attr("max", end);

            // Aktuelles Datum validieren
            const currentDate = $mealDateInput.val();
            if (currentDate < start || currentDate > end) {
                $mealDateInput.val(start);
            }
        } else {
            $mealDateInput.removeAttr("min").removeAttr("max");
        }
    };

    // Initial setzen
    updateMealDateLimits();
    // Bei Änderung des Meal Plans
    $mealPlanSelect.on("change", updateMealDateLimits);

    /* ===========================
       OWN NUTRITION vs. REFERENCE PRODUCT (BUS-136)
       A reference product that states any figure supplies all eight, so
       the ingredient's own fields are disabled while one is chosen —
       disabled fields are not posted and the own figures stay stored.
       Delegated to document: the block editor re-renders meta boxes.
    ============================ */
    $(document).on('change', 'input[name="mmm_products_reference"]', function () {
        const $radio = $('input[name="mmm_products_reference"]:checked');
        const supplied = $radio.attr('data-supplies-nutrition') === '1';
        $('.mmm-own-nutrition-input').prop('disabled', supplied);
        const $note = $('.mmm-nutrition-supplied');
        $note.find('.mmm-nutrition-supplied__product').text(supplied ? ($radio.attr('data-label') || '') : '');
        $note.prop('hidden', !supplied);
    });

    /* ===========================
       CALORIE CALCULATION
    ============================ */
    const updateCaloriesPerItem = () => {
        const cal100 = parseFloat($("input[name='rmm_calories_100']").val()) || 0;
        const weight = parseFloat($("input[name='rmm_weight_item']").val()) || 0;
        const caloriesPerItem = (cal100 / 100) * weight;

        $(".rmm_calories_item").text(
            isNaN(caloriesPerItem) ? "—" : Math.round(caloriesPerItem)
        );
    };

    $(document).on(
        "input",
        "input[name='rmm_calories_100'], input[name='rmm_weight_item']",
        updateCaloriesPerItem
    );
    updateCaloriesPerItem();

    /* ===========================
       IMAGE HANDLING
    ============================ */
    let frame;

    $(document).on("click", ".mixmymeals-select-image", function (e) {
        e.preventDefault();
        const $row = $(this).closest(".mixmymeals-step-row");

        if (frame) frame.off("select");

        frame = wp.media({
            title: "Select or Upload Image",
            button: { text: "Use this image" },
            multiple: false,
        });

        frame.on("select", function () {
            const attachment = frame.state().get("selection").first().toJSON();
            $row.find(".mixmymeals-image-id").val(attachment.id);
            $row.find(".mixmymeals-image-preview").attr("src", attachment.url).show();
            $row.find(".mixmymeals-remove-image").show();
        });

        frame.open();
    });

    $(document).on("click", ".mixmymeals-remove-image", function (e) {
        e.preventDefault();
        const $row = $(this).closest(".mixmymeals-step-row");

        $row.find(".mixmymeals-image-id").val("");
        $row.find(".mixmymeals-image-preview").hide().attr("src", "");
        $(this).hide();
    });

    /* ===========================
       AUTHOR BOX PROFILE PICTURE
    ============================ */
    // Same pattern as the step images. Delegated on document, because in the
    // block editor classic meta boxes are moved after load.
    let authorImageFrame;

    $(document).on("click", ".mmm-author-image-select", function (e) {
        e.preventDefault();
        const $field = $(this).closest(".mmm-author-image-field");

        if (authorImageFrame) authorImageFrame.off("select");

        authorImageFrame = wp.media({
            title: "Profilbild auswählen",
            button: { text: "Übernehmen" },
            library: { type: "image" },
            multiple: false,
        });

        authorImageFrame.on("select", function () {
            const attachment = authorImageFrame.state().get("selection").first().toJSON();
            // Thumbnail is square, matching how the picture is rendered on the
            // frontend; fall back to the full size for images without one.
            const url =
                (attachment.sizes && attachment.sizes.thumbnail && attachment.sizes.thumbnail.url) ||
                attachment.url;

            $field.find(".mmm-author-image-id").val(attachment.id);
            $field.find(".mmm-author-image-preview").attr("src", url).show();
            $field.find(".mmm-author-image-remove").show();
        });

        authorImageFrame.open();
    });

    $(document).on("click", ".mmm-author-image-remove", function (e) {
        e.preventDefault();
        const $field = $(this).closest(".mmm-author-image-field");

        $field.find(".mmm-author-image-id").val("");
        $field.find(".mmm-author-image-preview").hide().attr("src", "");
        $(this).hide();
    });

    /* ===========================
       STEP DESCRIPTION EDITOR (slim TinyMCE via wp.editor)
    ============================ */
    let mmmStepEditorUid = 0;

    const mmmStepEditorSettings = {
        tinymce: {
            wpautop: true,
            // The Visual tab needs its plugins loaded, otherwise buttons like
            // bullist/numlist (lists) and link (wplink) do nothing.
            plugins: "lists paste tabfocus wordpress wpautoresize wpeditimage wpemoji wplink wptextpattern",
            toolbar1: "bold italic bullist numlist link unlink",
            menubar: false,
            statusbar: false,
            branding: false,
        },
        quicktags: { buttons: "strong,em,ul,ol,li,link" },
        mediaButtons: false,
    };

    // Attach a slim editor to a step description <textarea>. Assigns a unique
    // id when the textarea has none (e.g. a freshly cloned row).
    function mmmInitStepEditor(el) {
        const $ta = $(el);
        if (!$ta.length || !window.wp || !wp.editor || !wp.editor.initialize) return;
        let id = $ta.attr("id");
        if (!id) {
            id = "mmm_step_desc_new_" + (mmmStepEditorUid++);
            $ta.attr("id", id);
        }
        wp.editor.initialize(id, mmmStepEditorSettings);
    }

    // Tear an editor down (writes its content back to the textarea first).
    function mmmRemoveStepEditor(el) {
        const id = $(el).attr("id");
        if (id && window.wp && wp.editor && wp.editor.remove) {
            wp.editor.remove(id);
        }
    }

    /* ===========================
       STEP HANDLING
    ============================ */
    const createEmptyStep = (index) => $(`
        <div class="mixmymeals-step-row" data-step="${index}">
            <h3>Step ${index + 1}</h3>
            <p>
                <label>Title</label><br>
                <input name="mmm_recipe_steps[${index}][title]" class="regular-text">
            </p>
            <p class="mixmymeals-step-prep">
                <label class="mixmymeals-step-prep-switch"><input type="checkbox" name="mmm_recipe_steps[${index}][prep]" value="1" class="mixmymeals-step-prep-toggle"> Preparation ahead</label>
                <span class="mixmymeals-step-prep-timing">
                    <input type="number" min="1" step="1" value="1" name="mmm_recipe_steps[${index}][prep_amount]" class="small-text mixmymeals-step-prep-amount" disabled>
                    <select name="mmm_recipe_steps[${index}][prep_unit]" class="mixmymeals-step-prep-unit" disabled>
                        <option value="days">days before</option>
                        <option value="hours">hours before</option>
                    </select>
                </span>
            </p>
            <p>
                <label>Description</label><br>
                <textarea name="mmm_recipe_steps[${index}][description]" class="large-text mmm-step-description"></textarea>
            </p>
            <div class="mixmymeals-step-ingredients-wrapper">
                <div class="mixmymeals-step-ingredients"></div>
                <button type="button" class="button mixmymeals-add-ingredient">+ Add Ingredient</button>
            </div>
            <hr>
        </div>
    `);

    const resetStepFields = ($clone, index) => {
        $clone.attr("data-step", index);
        $clone.find("h3").text(`Step ${index + 1}`);
        $clone.find("input, textarea").val("");
        // The prep box: unticked, timing back to its defaults and disabled.
        // The .val("") above also emptied the checkbox's value.
        $clone.find(".mixmymeals-step-prep").removeClass("is-prep");
        $clone.find(".mixmymeals-step-prep-toggle").val("1").prop("checked", false);
        $clone.find(".mixmymeals-step-prep-amount").val("1").prop("disabled", true);
        $clone.find(".mixmymeals-step-prep-unit").val("days").prop("disabled", true);
        $clone.find(".mixmymeals-step-ingredients").empty();

        $clone.find("input, textarea, select").each(function () {
            const name = $(this).attr("name");
            //if (name) $(this).attr("name", name.replace(/\d+/, index));
            if (name) $(this).attr("name", name.replace(/mmm_recipe_steps\[\d+\]/, `mmm_recipe_steps[${index}]`));

        });
    };

    $("#mixmymeals-add-step").on("click", function () {
        const $container = $(".mixmymeals-recipe-steps");
        const $rows = $container.find(".mixmymeals-step-row");
        const newIndex = $rows.length;

        if ($rows.length === 0) {
            const $clone = createEmptyStep(0);
            $container.append($clone);
            mmmInitStepEditor($clone.find(".mmm-step-description"));
        } else {
            const $last = $rows.last();
            // Tear the editor down before cloning so we clone a clean textarea,
            // not a broken duplicate TinyMCE iframe.
            mmmRemoveStepEditor($last.find(".mmm-step-description"));

            const $clone = $last.clone();
            resetStepFields($clone, newIndex);
            // The clone inherited the source's editor id; drop it so it gets a
            // fresh, unique one on init.
            $clone.find(".mmm-step-description").removeAttr("id");
            $container.append($clone);

            // Rebuild the source editor and initialize the new one.
            mmmInitStepEditor($last.find(".mmm-step-description"));
            mmmInitStepEditor($clone.find(".mmm-step-description"));
        }

        showShoppingListSaveNotice();
    });

    $(document).on("click", ".mixmymeals-delete-step", function (e) {
        e.preventDefault();
        const $row = $(this).closest(".mixmymeals-step-row");
        // Remove the editor instance before dropping the row so TinyMCE does not
        // leak an orphaned instance. Remaining rows keep their (stable) editor
        // ids; only the field names below are reindexed.
        mmmRemoveStepEditor($row.find(".mmm-step-description"));
        $row.remove();

        $(".mixmymeals-step-row").each(function (i) {
            $(this).attr("data-step", i);
            $(this).find("h3").text(`Step ${i + 1}`);
            $(this).find("input, textarea, select").each(function () {
                const name = $(this).attr("name");
                if (name) $(this).attr("name", name.replace(/\d+/, i));
            });
        });

        showShoppingListSaveNotice();
    });

    /* ===========================
       INGREDIENT HANDLING
    ============================ */
    /* ===========================
   DRAG & DROP SORTING (STEPS)
=========================== */

    const $stepsContainer = $(".mixmymeals-recipe-steps");

    if ($stepsContainer.length) {
        $stepsContainer.sortable({
            handle: "h3",
            placeholder: "mixmymeals-step-placeholder",
            items: "> .mixmymeals-step-row",
            tolerance: "pointer",
            start: function () {
                // Moving a row's DOM node breaks its TinyMCE iframe, so tear all
                // step editors down for the drag and rebuild them on stop.
                $stepsContainer.find(".mmm-step-description").each(function () {
                    mmmRemoveStepEditor(this);
                });
            },
            update: function () {
                reindexSteps();
                showShoppingListSaveNotice();
            },
            stop: function () {
                $stepsContainer.find(".mmm-step-description").each(function () {
                    mmmInitStepEditor(this);
                });
                // A step dragged above the preparation goes back below it.
                mmmSortPrepSteps();
            }
        });
    }

    function mmmInitAllStepEditors() {
        $(".mixmymeals-recipe-steps .mmm-step-description").each(function () {
            mmmInitStepEditor(this);
        });
    }

    // The author box text field (recipes and meal plans) uses the same slim
    // editor and the same deferred boot: rendered as a plain textarea by PHP so
    // TinyMCE is only created once the meta box has reached its final place.
    function mmmInitAuthorEditors() {
        $("textarea.mmm-author-editor").each(function () {
            mmmInitStepEditor(this);
        });
    }

    function mmmInitDeferredEditors() {
        mmmInitAllStepEditors();
        mmmInitAuthorEditors();
    }

    // Initialize the editors for the step rows rendered on page load.
    //
    // In the block editor, classic meta boxes are relocated into the Gutenberg
    // meta-box area *after* the page loads. Initializing TinyMCE before that
    // move leaves the iframe with a null selection: it can be focused but you
    // cannot type into it. So wait until the meta boxes report as initialized
    // (their DOM has reached its final location) before creating the editors.
    //
    // In the classic editor there is no such store, so fall back to waiting for
    // window load, by which time window.tinymce is defined.
    function mmmBootStepEditors() {
        const editPost = window.wp && wp.data && wp.data.select("core/edit-post");

        if (editPost && typeof editPost.areMetaBoxesInitialized === "function") {
            if (editPost.areMetaBoxesInitialized()) {
                mmmInitDeferredEditors();
                return;
            }
            const unsubscribe = wp.data.subscribe(function () {
                if (wp.data.select("core/edit-post").areMetaBoxesInitialized()) {
                    unsubscribe();
                    mmmInitDeferredEditors();
                }
            });
            return;
        }

        if (window.tinymce) {
            mmmInitDeferredEditors();
        } else {
            $(window).on("load", mmmInitDeferredEditors);
        }
    }

    mmmBootStepEditors();

    $(document).on("submit", "form#post", function () {
        if (window.tinymce) {
            window.tinymce.triggerSave();
        }
    });

    /* ===========================
       PREPARATION STEPS

       A step marked as preparation ("2 days before") belongs at the top,
       the longest lead time first — the same order set_steps() stores. The
       row moves as soon as the marking is complete, so what the author sees
       is what will be saved.
    ============================ */
    function mmmStepPrepHours($row) {
        if (!$row.find(".mixmymeals-step-prep-toggle").prop("checked")) return 0;
        const amount = parseInt($row.find(".mixmymeals-step-prep-amount").val(), 10);
        const unit = $row.find(".mixmymeals-step-prep-unit").val();
        if (!(amount >= 1) || (unit !== "days" && unit !== "hours")) return 0;
        return unit === "days" ? amount * 24 : amount;
    }

    function mmmSortPrepSteps() {
        const $container = $(".mixmymeals-recipe-steps");
        const rows = $container.children(".mixmymeals-step-row").get();
        const prep = [];
        const other = [];

        rows.forEach(function (row, i) {
            const hours = mmmStepPrepHours($(row));
            if (hours > 0) {
                prep.push({ row: row, hours: hours, i: i });
            } else {
                other.push(row);
            }
        });

        prep.sort(function (a, b) {
            return (b.hours - a.hours) || (a.i - b.i);
        });

        const sorted = prep.map(function (p) { return p.row; }).concat(other);

        if (sorted.every(function (row, i) { return row === rows[i]; })) {
            return;
        }

        // Moving a row breaks its TinyMCE iframe: tear down, move, rebuild.
        $container.find(".mmm-step-description").each(function () {
            mmmRemoveStepEditor(this);
        });
        sorted.forEach(function (row) { $container.append(row); });
        reindexSteps();
        $container.find(".mmm-step-description").each(function () {
            mmmInitStepEditor(this);
        });
    }

    // The box switches the timing on and off; disabled fields post nothing,
    // which is what makes the step an ordinary one again on save.
    $(document).on("change", ".mixmymeals-step-prep-toggle", function () {
        const on = this.checked;
        const $wrap = $(this).closest(".mixmymeals-step-prep");
        const $amount = $wrap.find(".mixmymeals-step-prep-amount");
        $wrap.toggleClass("is-prep", on);
        $wrap.find(".mixmymeals-step-prep-amount, .mixmymeals-step-prep-unit").prop("disabled", !on);
        if (on && !(parseInt($amount.val(), 10) >= 1)) $amount.val("1");
        mmmSortPrepSteps();
        showShoppingListSaveNotice();
    });

    $(document).on("change", ".mixmymeals-step-prep-amount, .mixmymeals-step-prep-unit", function () {
        mmmSortPrepSteps();
        showShoppingListSaveNotice();
    });

    /* Reindex nach Sortierung */
    function reindexSteps() {
        $stepsContainer.find(".mixmymeals-step-row").each(function (stepIndex) {

            const $step = $(this);

            // Step Nummer im Titel
            $step.find("h3").text("Step " + (stepIndex + 1));

            // data-step setzen
            $step.attr("data-step", stepIndex);

            // ALLE Felder updaten (inkl. Ingredients!)
            $step.find("input, textarea, select").each(function () {
                let name = $(this).attr("name");
                if (!name) return;

                // Nur den ersten Index ersetzen (Step Index)
                name = name.replace(/mmm_recipe_steps\[\d+\]/, `mmm_recipe_steps[${stepIndex}]`);

                $(this).attr("name", name);
            });

            // Ingredients neu indexieren (wichtig!)
            $step.find(".mixmymeals-step-ingredient").each(function (ingredientIndex) {
                $(this).find("input, select").each(function () {
                    let name = $(this).attr("name");
                    if (!name) return;

                    name = name.replace(/\[ingredients\]\[\d+\]/, `[ingredients][${ingredientIndex}]`);
                    $(this).attr("name", name);
                });
            });

        });
    }

    $(document).on("click", ".mixmymeals-add-ingredient", function () {
        const $step = $(this).closest(".mixmymeals-step-row");
        const $container = $step.find(".mixmymeals-step-ingredients");
        const $template = $("#mixmymeals-ingredient-template .mixmymeals-step-ingredient").clone();

        const stepIndex = $step.data("step");
        const ingredientIndex = $container.find(".mixmymeals-step-ingredient").length;

        // The row holds two selects now, so each is named by its own class.
        $template.find("select.ingredient-select")
            .attr("name", `mmm_recipe_steps[${stepIndex}][ingredients][${ingredientIndex}][id]`);

        $template.find("select.ingredient-product-select")
            .attr("name", `mmm_recipe_steps[${stepIndex}][ingredients][${ingredientIndex}][product_id]`);

        $template.find("input.ingredient-amount-input")
            .attr("name", `mmm_recipe_steps[${stepIndex}][ingredients][${ingredientIndex}][amount]`);

        $template.find("input.ingredient-optional-input")
            .attr("name", `mmm_recipe_steps[${stepIndex}][ingredients][${ingredientIndex}][optional]`);

        $template.find("input.ingredient-eaten-input")
            .attr("name", `mmm_recipe_steps[${stepIndex}][ingredients][${ingredientIndex}][eaten]`);

        $container.append($template);
        showShoppingListSaveNotice();
    });

    $(document).on("click", ".mixmymeals-remove-ingredient", function () {
        $(this).closest(".mixmymeals-step-ingredient").remove();
        showShoppingListSaveNotice();
    });

    /* ===========================
       PRODUCT SELECT PER STEP INGREDIENT
    ============================ */
    /**
     * Refills the product select of one ingredient row from the localised map.
     *
     * No AJAX: only ingredients that have products appear in MixMyMealsProducts,
     * which is a short list, and a row somebody just added needs its options
     * now rather than after a round trip. The current pin is kept when the same
     * ingredient is re-selected, and dropped when the ingredient changes —
     * a product of the old ingredient would be refused on save anyway.
     */
    function fillProductSelect($container, ingredientId) {
        const $select = $container.find("select.ingredient-product-select");

        if (!$select.length) {
            return;
        }

        const previous = $select.val();
        const products = (window.MixMyMealsProducts || {})[ingredientId] || [];

        // Keep the translated placeholder that PHP rendered into the row.
        const anyLabel = $select.find('option[value="0"]').first().text() || "\u2014";

        $select.empty().append($("<option>").val("0").text(anyLabel));

        products.forEach(function (product) {
            $select.append($("<option>").val(product.id).text(product.label));
        });

        if (previous && $select.find('option[value="' + previous + '"]').length) {
            $select.val(previous);
        }
    }

    /**
     * Rebuilds the "not an option here" boxes of one ingredient row.
     *
     * Which packets there are depends on the ingredient, so the row cannot
     * carry them before one is chosen — the template ships an empty container
     * and this fills it from the same localised map the product select uses.
     *
     * The field name is derived from the ingredient select beside it rather
     * than passed in: that select already carries the step and row index, and
     * a second place computing them would be a second place to get them wrong.
     *
     * Ticks already set survive a refill of the same ingredient and are
     * dropped when the ingredient changes — an exclusion pointing at another
     * ingredient's product is discarded on save anyway.
     */
    function fillExcludeBoxes($container, ingredientId) {
        const $box = $container.find(".mixmymeals-ingredient-excludes");

        if (!$box.length) {
            return;
        }

        const name = $container.find("select.ingredient-select").attr("name");

        if (!name) {
            return;
        }

        const checked = {};
        $box.find("input:checked").each(function () {
            checked[$(this).val()] = true;
        });

        const products = (window.MixMyMealsProducts || {})[ingredientId] || [];
        $box.empty();

        if (!products.length) {
            return;
        }

        const field = name.replace(/\[id\]$/, "[excluded_products][]");

        $box.append(
            $("<span>")
                .addClass("mixmymeals-ingredient-excludes__label")
                .text(window.mixmymealsAdmin?.excludeLabel || "")
        );

        products.forEach(function (product) {
            const $input = $("<input>")
                .attr("type", "checkbox")
                .attr("name", field)
                .val(product.id);

            if (checked[product.id]) {
                $input.prop("checked", true);
            }

            $box.append($("<label>").append($input).append(" " + product.label)).append(" ");
        });

        $box.append(
            $("<span>")
                .addClass("mixmymeals-ingredient-excludes__hint")
                .text(window.mixmymealsAdmin?.excludeHint || "")
        );

        syncPinnedExclude($container);
    }

    /**
     * The product chosen as this row's pin cannot also be ruled out: its box
     * is unticked and disabled while it is the pin. set_steps() drops such an
     * exclusion on save as well, so this only keeps the screen from offering
     * a contradiction.
     */
    function syncPinnedExclude($container) {
        const pinned = String($container.find("select.ingredient-product-select").val() || "0");

        $container.find(".mixmymeals-ingredient-excludes input[type=checkbox]").each(function () {
            const isPin = pinned !== "0" && String($(this).val()) === pinned;

            if (isPin) {
                $(this).prop("checked", false);
            }

            $(this).prop("disabled", isPin).closest("label").toggleClass("is-pinned", isPin);
        });

        $container.find(".mixmymeals-ingredient-excludes__hint").prop("hidden", pinned === "0");
    }

    $(document).on("change", ".mixmymeals-step-ingredient select.ingredient-product-select", function () {
        syncPinnedExclude($(this).closest(".mixmymeals-step-ingredient"));
    });

    /* ===========================
       DYNAMIC UNIT SELECT (AMOUNTS)
    ============================ */
    $(document).on("change", ".mixmymeals-step-ingredient select.ingredient-select", function () {
        const $ingredientSelect = $(this);
        const ingredientId = $ingredientSelect.val();
        const $container = $ingredientSelect.closest(".mixmymeals-step-ingredient");

        fillProductSelect($container, ingredientId);
        fillExcludeBoxes($container, ingredientId);

        if (!ingredientId) {
            $container.find(".ingredient-unit-select").remove();
            return;
        }

        $.ajax({
            url: ajaxUrl,
            method: "POST",
            data: {
                action: "mixmymeals_get_ingredient_units",
                nonce: ajaxNonce,
                ingredient_id: ingredientId
            },
            success: function (response) {
                if (response.success && response.data.html) {
                    $container.find(".ingredient-unit-select").remove();
                    const $unitSelect = $(response.data.html).insertAfter($container.find("input.small-text"));

                    const $stepRow = $container.closest(".mixmymeals-step-row");
                    const stepIndex = $stepRow.data("step");
                    const ingredientIndex = $container.index();
                    $unitSelect.attr("name", `mmm_recipe_steps[${stepIndex}][ingredients][${ingredientIndex}][amount_id]`)
                        .addClass("ingredient-unit-select");
                } else {
                    console.warn("No units found for ingredient", ingredientId);
                }
            },
            error: function (xhr, status, error) {
                console.error("Error loading units:", error, xhr.responseText);
            }
        });
    });

    /* ===========================
       SHOPPING LIST NOTICE
    ============================ */
    const showShoppingListSaveNotice = () => {
        const $container = $("#mixmymeals-shopping-list-container");
        $container.html('<p><em>Bitte speichern, um die Einkaufsliste zu aktualisieren.</em></p>');
    };

    $(document).on(
        "input change",
        ".mixmymeals-step-ingredient select, .mixmymeals-step-ingredient input, #_mmm_servings",
        showShoppingListSaveNotice
    );

    /* ===========================
       DAILY RECIPES – FLEXIBLE MEALS PER DAY
    ============================ */
    $(document).on("click", ".mixmymeals-add-meal", function (e) {
        e.preventDefault();
        const $day = $(this).closest(".mixmymeals-day");
        const $mealsContainer = $day.find(".mixmymeals-meals");

        const year = $day.data("year");
        const month = $day.data("month");
        const day = $day.data("day");
        const mealIndex = $mealsContainer.find(".mixmymeals-meal").length;

        const $mealRow = $(`
            <div class="mixmymeals-meal">
                <select class="mixmymeals-recipe-select" name="${window.mixmymeals_option_name}[${year}][${month}][${day}][${mealIndex}][recipe_id]">
                    <option value="">— Select Recipe —</option>
                </select>
                <input type="number" min="1" step="1" placeholder="Portions" class="mixmymeals-portions-input"
                    name="${window.mixmymeals_option_name}[${year}][${month}][${day}][${mealIndex}][portions]" />
                <button type="button" class="button mixmymeals-remove-meal">×</button>
            </div>
        `);

        if (window.mixmymealsRecipes && Array.isArray(window.mixmymealsRecipes)) {
            window.mixmymealsRecipes.forEach(r => {
                $mealRow.find("select").append($("<option>", { value: r.ID, text: r.post_title }));
            });
        }

        $mealsContainer.append($mealRow);
    });

    $(document).on("click", ".mixmymeals-remove-meal", function (e) {
        e.preventDefault();
        $(this).closest(".mixmymeals-meal").remove();
    });

    /* ===========================
    SHOPPING LIST HANDLING
    — ausgeblendet bei Änderungen
    ============================ */
    const $shoppingListContainer = $("#mixmymeals-shopping-list-container");

    // Funktion zum Verstecken & Hinweis anzeigen
    const hideShoppingListOnChange = () => {
        if ($shoppingListContainer.length) {
            $shoppingListContainer
                .html('<p><em>Bitte speichern, um die Einkaufsliste zu aktualisieren.</em></p>')
                .css({
                    opacity: 0.7,
                    fontStyle: "italic"
                });
        }
    };

    // Auf Änderungen an Zutaten, Einheiten, Mengen oder Portionen reagieren
    $(document).on(
        "input change",
        ".mixmymeals-step-ingredient select, .mixmymeals-step-ingredient input, #mmm_servings",
        hideShoppingListOnChange
    );

    /* ===========================
    MEDIA SELECTOR HANDLING
    ============================ */
    $('.select-media-button').on('click', function (e) {
        e.preventDefault();

        const targetField = $('#' + $(this).data('target'));

        // Create a new frame for each click
        const mediaFrame = wp.media({
            title: 'Bild auswählen',
            button: { text: 'Übernehmen' },
            multiple: false
        });

        mediaFrame.on('select', function () {
            const attachment = mediaFrame.state().get('selection').first().toJSON();

            // Write ID into hidden field
            targetField.val(attachment.id);

            // Replace preview
            const wrapper = targetField.closest('.media-field-wrapper');
            wrapper.find('.media-preview').remove();

            wrapper.prepend(
                '<img src="' + attachment.sizes.thumbnail.url + '" class="media-preview" style="max-width:120px; display:block; margin-bottom:10px;" />'
            );
        });

        mediaFrame.open();
    });

    /* ===========================
       MAILER TEST BUTTON (E-Mail tab)
    ============================ */
    $(document).on('click', '#mmm-send-test-email', function () {
        const $btn = $(this);
        const $result = $('#mmm-test-email-result');
        const to = $('#mmm-test-email-to').val();

        $btn.prop('disabled', true);
        $result.css('color', '').text('…');

        $.ajax({
            url: ajaxUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                action: 'mmm_send_test_email',
                nonce: $btn.data('nonce'),
                to: to
            }
        }).done(function (response) {
            const msg = (response && response.data && response.data.message) ? response.data.message : '';
            if (response && response.success) {
                $result.css('color', '#3F6F1E').text(msg || 'OK');
            } else {
                $result.css('color', '#D2622C').text(msg || 'Error.');
            }
        }).fail(function (xhr) {
            let msg = 'Request failed.';
            if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                msg = xhr.responseJSON.data.message;
            }
            $result.css('color', '#D2622C').text(msg);
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    /* ===========================
       MAILER SEND LOG — CLEAR
    ============================ */
    $(document).on('click', '#mmm-clear-mail-log', function () {
        const $btn = $(this);
        const $result = $('#mmm-clear-mail-log-result');

        $btn.prop('disabled', true);
        $result.css('color', '').text('…');

        $.ajax({
            url: ajaxUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                action: 'mmm_clear_mail_log',
                nonce: $btn.data('nonce')
            }
        }).done(function (response) {
            const msg = (response && response.data && response.data.message) ? response.data.message : '';
            $result.css('color', '#3F6F1E').text(msg || 'OK');
            $('#mmm-mail-log-table tbody').empty();
        }).fail(function () {
            $result.css('color', '#D2622C').text('Request failed.');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    /* ===========================
       SUBSCRIPTION SCHEDULE ROWS
    ============================ */
    let mmmScheduleIndex = $('#mmm-schedule-table tbody tr').length;

    $(document).on('click', '#mmm-schedule-add', function () {
        const tpl = $('#mmm-schedule-row-tpl').html();
        if (!tpl) return;
        const html = tpl.replace(/__INDEX__/g, mmmScheduleIndex++);
        $('#mmm-schedule-table tbody').append(html);
    });

    $(document).on('click', '.mmm-schedule-remove', function () {
        $(this).closest('tr').remove();
    });

    $(document).on('click', '.mmm-schedule-test', function () {
        const $btn = $(this);
        const $row = $btn.closest('tr');
        const $result = $('#mmm-schedule-test-result');

        $btn.prop('disabled', true);
        $result.css('color', '').text('…');

        $.ajax({
            url: ajaxUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                action: 'mmm_sub_test_rule',
                nonce: $btn.data('nonce'),
                subject: $row.find('input[name$="[subject]"]').val(),
                template: $row.find('select[name$="[template]"]').val(),
                append: $row.find('input[name$="[append]"]').is(':checked') ? 'on' : '',
                to: $('#mmm-schedule-test-to').val()
            }
        }).done(function (response) {
            const msg = (response && response.data && response.data.message) ? response.data.message : '';
            if (response && response.success) {
                $result.css('color', '#3F6F1E').text(msg || 'OK');
            } else {
                $result.css('color', '#D2622C').text(msg || 'Error.');
            }
        }).fail(function (xhr) {
            let msg = 'Request failed.';
            if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                msg = xhr.responseJSON.data.message;
            }
            $result.css('color', '#D2622C').text(msg);
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });


    /* ===========================
       EQUIPMENT ON THE RECIPE SCREEN
       — create and rename without saving the post
    ============================ */
    const $equipmentTable = $('.mmm-equipment');

    if ($equipmentTable.length && window.MixMyMealsEquipment) {

        const eq = window.MixMyMealsEquipment;

        // The status line lives beside the table, not in the row: a message
        // inside a cell shifts the column widths of every row while it shows.
        const $eqStatus = $('<p class="mmm-equipment__status" role="status" aria-live="polite"></p>')
            .insertAfter($equipmentTable);

        // Without this script the piece is created by the post's own save, and
        // that is what the rendered hint says. Here it is created on Enter.
        if (eq.hint) {
            $equipmentTable.find('.mmm-equipment__hint').text(eq.hint);
        }

        let eqStatusTimer = null;

        const eqSay = (text, ok) => {
            window.clearTimeout(eqStatusTimer);
            $eqStatus.text(text).toggleClass('is-error', !ok);

            if (ok) {
                eqStatusTimer = window.setTimeout(() => $eqStatus.text(''), 4000);
            }
        };

        const eqPost = (action, data) => $.ajax({
            url: eq.ajaxurl,
            method: 'POST',
            data: $.extend({ action: action, nonce: eq.nonce }, data)
        });

        const eqMessage = (response, fallback) =>
            (response && response.data && response.data.message) ? response.data.message : fallback;

        /* --- Adding --- */

        const $eqNew = $equipmentTable.find('input[name="mmm_equipment_new"]');

        const addEquipment = () => {
            const title = String($eqNew.val() || '').trim();

            if (!title || $eqNew.prop('disabled')) {
                return;
            }

            $eqNew.prop('disabled', true);

            eqPost('mmm_add_equipment', { title: title }).done(function (response) {
                if (!response || !response.success) {
                    eqSay(eqMessage(response, eq.failed), false);
                    return;
                }

                // find-or-create may hand back one the table already shows —
                // then tick that row rather than listing it twice.
                const $existing = $equipmentTable
                    .find('input[name="mmm_equipment[]"][value="' + response.data.id + '"]');

                if ($existing.length) {
                    $existing.prop('checked', true);
                    eqSay(eq.existing, true);
                } else {
                    $(response.data.html).insertBefore($equipmentTable.find('.mmm-equipment__new'));
                    eqSay(eq.saved, true);
                }

                $eqNew.val('');
            }).fail(function (xhr) {
                eqSay(eqMessage(xhr && xhr.responseJSON, eq.failed), false);
            }).always(function () {
                // Focus back in the field: adding one piece of equipment
                // usually means adding the next.
                $eqNew.prop('disabled', false).trigger('focus');
            });
        };

        $equipmentTable.on('keydown', 'input[name="mmm_equipment_new"]', function (event) {
            if (event.key === 'Enter') {
                // Or the block editor takes the Return as a submit.
                event.preventDefault();
                addEquipment();
            }
        });

        $equipmentTable.on('blur', 'input[name="mmm_equipment_new"]', addEquipment);

        /* --- Renaming --- */

        $equipmentTable.on('change', '.mmm-equipment__title', function () {
            const $input = $(this);
            const id = ($input.attr('name') || '').replace(/\D+/g, '');
            const title = String($input.val() || '').trim();

            if (!id || title === $input.data('mmm-title')) {
                return;
            }

            $input.prop('disabled', true);

            eqPost('mmm_rename_equipment', { id: id, title: title }).done(function (response) {
                if (response && response.success) {
                    $input.val(response.data.title).data('mmm-title', response.data.title);
                    eqSay(eq.saved, true);
                    return;
                }

                // An empty name keeps the stored one, and the field has to say
                // so — otherwise it sits there blank and looks saved.
                const kept = response && response.data && response.data.title;

                if (kept) {
                    $input.val(kept);
                }

                eqSay(eqMessage(response, eq.failed), false);
            }).fail(function (xhr) {
                const kept = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.title;

                if (kept) {
                    $input.val(kept);
                }

                eqSay(eqMessage(xhr && xhr.responseJSON, eq.failed), false);
            }).always(function () {
                $input.prop('disabled', false);
            });
        });
    }


    /* ===========================
       THE MEALS OF A PLAN
       — write, add and delete without saving the post
    ============================ */
    if ($('.mmm-plan-meals').length && window.MixMyMealsPlanMeals) {

        const pm = window.MixMyMealsPlanMeals;

        /*
         * The class the rendered box waits for: it carries both ways of
         * deleting and both hints, and CSS shows the ones that are true once
         * this script is running. Set on the body rather than done to the
         * box, because the block editor re-fetches the whole meta-box area
         * after every save of the post — anything edited in place here would
         * silently revert. Which is also why every handler below is bound to
         * the document and not to the table: the table the page started with
         * is not the one a second save leaves behind.
         */
        $('body').addClass('mmm-plan-meals-js');

        let pmStatusTimer = null;

        const pmSay = (text, ok) => {
            window.clearTimeout(pmStatusTimer);

            const $status = $('.mmm-plan-meals__status');

            $status.text(text).toggleClass('is-error', !ok);

            if (ok) {
                pmStatusTimer = window.setTimeout(() => $status.text(''), 4000);
            }
        };

        const pmMessage = (response, fallback) =>
            (response && response.data && response.data.message) ? response.data.message : fallback;

        // The plan is in the markup; on post-new.php it is an auto-draft and
        // has an ID all the same.
        const pmPlanId = ($row) => $row.closest('.mmm-plan-meals').data('plan');

        /*
         * A row posts its own fields, under the names the box rendered them
         * with, so the server reads it through the very same apply_meal_row()
         * as a save of the post — no second description of what a row is.
         */
        const pmPost = (action, $row, mealId) => $.ajax({
            url: pm.ajaxurl,
            method: 'POST',
            data: $.param({
                action: action,
                nonce: pm.nonce,
                plan_id: pmPlanId($row),
                meal_id: mealId
            }) + '&' + $row.find('select, input, textarea').serialize()
        });

        // Beside the title, not in a column of its own: the table is wide
        // enough, and this is gone again in a moment.
        const pmMark = ($row, text) => {
            const $cell = $row.children('td').last().prev();

            $cell.find('.mmm-plan-meals__state').remove();

            const $state = $('<span class="mmm-plan-meals__state"></span>').text(text);

            $cell.append(' ', $state);

            window.setTimeout(() => $state.fadeOut(400, function () {
                $(this).remove();
            }), 2500);
        };

        /* --- Writing a row --- */

        const pmSaveRow = ($row) => {

            const id = String($row.attr('data-id') || '');

            if (!id || $row.data('mmm-busy')) {
                return;
            }

            $row.data('mmm-busy', true).addClass('is-busy');

            /*
             * The answer replaces the row, because half of it depends on the
             * other half: a changed recipe brings its own diet options, and
             * changed eaters their own minimum servings and surplus note. So
             * remember what has the cursor and give it back afterwards —
             * selects fire their change while still focused.
             */
            const active = document.activeElement;
            const $active = (active && $.contains($row[0], active)) ? $(active) : $();
            const focusName = $active.attr('name') || '';
            const focusValue = $active.is(':checkbox, :radio') ? ($active.val() || '') : '';

            pmPost('mmm_plan_meal_save', $row, id).done(function (response) {

                if (!response || !response.success || !response.data || !response.data.html) {
                    pmSay(pmMessage(response, pm.failed), false);
                    return;
                }

                const $fresh = $(response.data.html);

                $row.replaceWith($fresh);
                pmMark($fresh, pm.saved);

                if (focusName) {
                    let $again = $fresh.find('[name="' + focusName + '"]');

                    if (focusValue) {
                        $again = $again.filter('[value="' + focusValue + '"]');
                    }

                    $again.first().trigger('focus');
                }
            }).fail(function (xhr) {
                pmSay(pmMessage(xhr && xhr.responseJSON, pm.failed), false);
            }).always(function () {
                // The row may be gone by now; the replacement carries neither
                // the flag nor the class.
                $row.removeData('mmm-busy').removeClass('is-busy');
            });
        };

        $(document).on(
            'change',
            '.mmm-plan-meals tbody tr[data-id] select, .mmm-plan-meals tbody tr[data-id] input',
            function () {
                pmSaveRow($(this).closest('tr[data-id]'));
            }
        );

        /* --- Adding --- */

        $(document).on('click', '.mmm-plan-meals__add', function () {

            const $btn = $(this);
            const $new = $btn.closest('tr');

            $btn.prop('disabled', true);

            // No recipe is the server's refusal to make, so its wording is
            // the one shown — this script does not word it a second time.
            pmPost('mmm_plan_meal_save', $new, 'new').done(function (response) {

                if (!response || !response.success || !response.data || !response.data.html) {
                    pmSay(pmMessage(response, pm.failed), false);
                    return;
                }

                const $fresh = $(response.data.html);

                $fresh.insertBefore($new);
                pmMark($fresh, pm.added);

                /*
                 * The recipe is cleared and the rest stays: a day usually gets
                 * several meals, and clearing it is also what keeps the post's
                 * own save from planning this one a second time.
                 */
                $new.find('.mmm-plan-meals__recipe').val('').trigger('focus');
            }).fail(function (xhr) {
                pmSay(pmMessage(xhr && xhr.responseJSON, pm.failed), false);
            }).always(function () {
                $btn.prop('disabled', false);
            });
        });

        /* --- Deleting --- */

        $(document).on('click', '.mmm-plan-meals__delete', function () {

            const $btn = $(this);
            const $row = $btn.closest('tr[data-id]');
            const id = String($row.attr('data-id') || '');

            // Gone for good, not into the bin, so it is worth asking.
            if (!id || !window.confirm(pm.confirmDelete)) {
                return;
            }

            $btn.prop('disabled', true);
            $row.addClass('is-busy');

            $.ajax({
                url: pm.ajaxurl,
                method: 'POST',
                data: {
                    action: 'mmm_plan_meal_delete',
                    nonce: pm.nonce,
                    plan_id: pmPlanId($row),
                    meal_id: id
                }
            }).done(function (response) {

                if (response && response.success) {
                    $row.remove();
                    pmSay(pm.removed, true);
                    return;
                }

                pmSay(pmMessage(response, pm.failed), false);
            }).fail(function (xhr) {
                pmSay(pmMessage(xhr && xhr.responseJSON, pm.failed), false);
            }).always(function () {
                $btn.prop('disabled', false);
                $row.removeClass('is-busy');
            });
        });
    }

    /* ===========================
       ACCESS CODES (plan screen)
       Created and revoked over AJAX; a new code is shown once, here.
       Bound to document: the block editor re-fetches the meta-box area.
    ============================ */
    if (window.MixMyMealsAccessKeys) {
        const ak = window.MixMyMealsAccessKeys;

        const copyField = function (label, value) {
            const $p = $('<p class="mmm-access-keys__copy"></p>');
            const $input = $('<input type="text" readonly class="large-text code">').val(value);
            const $button = $('<button type="button" class="button"></button>').text(ak.copy);
            $button.on('click', function () {
                $input.trigger('select');
                const done = function () { $button.text(ak.copied); };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(value).then(done, function () { document.execCommand('copy'); done(); });
                } else {
                    document.execCommand('copy');
                    done();
                }
            });
            $p.append($('<strong></strong>').text(label + ' '), $input, ' ', $button);
            return $p;
        };

        $(document).on('click', '.mmm-access-keys__create', function () {
            const $box = $(this).closest('.mmm-access-keys');
            const $button = $(this).prop('disabled', true);
            const $result = $box.find('.mmm-access-keys__result').empty();

            $.post(ak.ajaxurl, {
                action: 'mmm_access_key_create',
                nonce: ak.nonce,
                plan_id: $box.data('plan'),
                order_ref: $box.find('.mmm-access-keys__order').val() || ''
            }).done(function (response) {
                if (!response || !response.success) {
                    $result.append($('<p class="notice notice-error inline"></p>').text((response && response.data && response.data.message) || ak.failed));
                    return;
                }
                $result.append(
                    $('<p class="mmm-access-keys__once"></p>').text(ak.once),
                    copyField(ak.code, response.data.code),
                    copyField(ak.link, response.data.url)
                );
                $box.find('.mmm-access-keys__order').val('');
                $box.find('.mmm-access-keys__table').prop('hidden', false).find('tbody').prepend(response.data.row);
            }).fail(function (xhr) {
                const msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
                $result.append($('<p class="notice notice-error inline"></p>').text(msg || ak.failed));
            }).always(function () {
                $button.prop('disabled', false);
            });
        });

        $(document).on('click', '.mmm-access-keys__revoke', function () {
            const $row = $(this).closest('tr');
            const revoke = $(this).attr('data-revoke') === '1';
            if (revoke && !window.confirm(ak.confirm)) return;

            $.post(ak.ajaxurl, {
                action: 'mmm_access_key_revoke',
                nonce: ak.nonce,
                plan_id: $row.closest('.mmm-access-keys').data('plan'),
                key_id: $row.data('key-id'),
                revoke: revoke ? 1 : 0
            }).done(function (response) {
                if (response && response.success) $row.replaceWith(response.data.row);
            });
        });
    }

});
