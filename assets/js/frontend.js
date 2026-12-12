jQuery(function ($) {

    /* ==========================================================
       AJAX HELPER
       ========================================================== */
    function mmmPost(action, data) {
        const base = {
            action: action,
            nonce: mixmymeals.nonce
        };
        // A plan opened with an access code: every answer about it needs
        // the code as much as the page did.
        const key = mmmAccessParam();
        if (key) base.mmm_key = key;

        return $.ajax({
            url: mixmymeals.ajax_url,
            method: 'POST',
            dataType: 'json',
            data: Object.assign(base, data || {})
        });
    }

    /* ==========================================================
       ACCESS CODES (a sold PDF opens its plan)
       The code travels in the address. The browser remembers it per plan
       (localStorage, never sent on its own), so whoever comes back over the
       menu or a bookmark without it is let in again rather than stopped.
       ========================================================== */
    const MMM_ACCESS_KEY = 'mmm_access_v1';

    function mmmAccessParam() {
        try {
            return new URLSearchParams(window.location.search).get('mmm_key') || '';
        } catch (err) {
            return '';
        }
    }

    function mmmAccessStore(store) {
        try {
            if (store === undefined) {
                return JSON.parse(window.localStorage.getItem(MMM_ACCESS_KEY) || '{}') || {};
            }
            window.localStorage.setItem(MMM_ACCESS_KEY, JSON.stringify(store));
        } catch (err) { /* private mode: the link still works */ }
        return {};
    }

    (function mmmAccess() {
        const opened = window.mixmymeals && mixmymeals.access;

        // This page was opened with a valid code: remember it.
        if (opened && opened.plan && opened.code) {
            const store = mmmAccessStore();
            store[opened.plan] = { c: opened.code, t: Date.now() };
            mmmAccessStore(store);
            return;
        }

        const $form = $('[data-access-form][data-access-plan]').first();
        if (!$form.length) return;

        const plan = $form.attr('data-access-plan');
        const store = mmmAccessStore();
        const saved = store[plan];
        const param = mmmAccessParam();

        // A remembered code that no longer works is forgotten, so the
        // reader sees why and is not sent round in a circle.
        if (param && $form.is('[data-access-status]')) {
            if (saved && saved.c === param) {
                delete store[plan];
                mmmAccessStore(store);
            }
            return;
        }

        if (!param && saved && saved.c) {
            try {
                const url = new URL(window.location.href);
                url.searchParams.set('mmm_key', saved.c);
                window.location.replace(url.toString());
            } catch (err) { /* the field is there */ }
        }
    })();

    /* ==========================================================
       MY PLANS
       Which saved plans are this visitor's is known only to this
       browser: their numbers, kept in localStorage when a plan is saved
       (no account, no cookie). They reach the server only when "My
       plans" is opened, in that link's address, and are not stored
       there (Mixmymeals_Shortcodes::my_plan_ids()). Max as MY_PLANS_MAX.
       ========================================================== */
    const MMM_MY_PLANS_KEY = 'mmm_my_plans_v1';
    const MMM_MY_PLANS_MAX = 50;

    function mmmMyPlans(store) {
        try {
            if (store === undefined) {
                const read = JSON.parse(window.localStorage.getItem(MMM_MY_PLANS_KEY) || '{}');
                return (read && typeof read === 'object' && !Array.isArray(read)) ? read : {};
            }
            if (!Object.keys(store).length) {
                window.localStorage.removeItem(MMM_MY_PLANS_KEY);
            } else {
                window.localStorage.setItem(MMM_MY_PLANS_KEY, JSON.stringify(store));
            }
        } catch (err) { /* private mode: nothing remembered */ }
        return {};
    }

    // Newest first, as the link lists them.
    function mmmMyPlanIds(store) {
        return Object.keys(store)
            .filter(function (id) { return /^[1-9][0-9]*$/.test(id); })
            .sort(function (a, b) { return (store[b] || 0) - (store[a] || 0); })
            .slice(0, MMM_MY_PLANS_MAX);
    }

    function mmmRememberMyPlan(id) {
        id = parseInt(id, 10);
        if (!id) return;
        const store = mmmMyPlans();
        store[id] = Date.now();
        const keep = {};
        mmmMyPlanIds(store).forEach(function (k) { keep[k] = store[k]; });
        mmmMyPlans(keep);
    }

    function mmmMyPlansLink() {
        const ids = mmmMyPlanIds(mmmMyPlans());
        $('[data-my-plans-link]').each(function () {
            const $a = $(this);
            if (!ids.length) {
                if (!$a.hasClass('active')) $a.prop('hidden', true);
                return;
            }
            try {
                const url = new URL($a.attr('data-archive-url') || $a.attr('href'), window.location.href);
                url.searchParams.set('mmm_mine', ids.join(','));
                $a.attr('href', url.toString()).prop('hidden', false);
            } catch (err) { /* stays hidden */ }
        });
    }

    (function mmmMyPlansInit() {
        // On the view: forget what can no longer be shown (deleted,
        // unpublished) — only plans this browser asked for.
        const found = window.mixmymeals && mixmymeals.my_plans && mixmymeals.my_plans.found;
        if (Array.isArray(found)) {
            let asked = [];
            try {
                asked = (new URLSearchParams(window.location.search).get('mmm_mine') || '').split(',');
            } catch (err) { /* nothing to prune */ }
            const shown = found.map(String);
            const store = mmmMyPlans();
            let changed = false;
            asked.forEach(function (id) {
                if (store[id] && shown.indexOf(id) === -1) {
                    delete store[id];
                    changed = true;
                }
            });
            if (changed) mmmMyPlans(store);
        }
        mmmMyPlansLink();
    })();

    $(document).on('click', '[data-my-plans-forget]', function (e) {
        e.preventDefault();
        const d = (window.mixmymeals && mixmymeals.my_plans) || {};
        const leave = function () {
            mmmMyPlans({});
            const $link = $('[data-my-plans-link]').first();
            window.location.href = $link.attr('data-archive-url') || window.location.pathname;
        };
        if (typeof mmmOpenConfirmDialog !== 'function' || !d.forget_title) {
            leave();
            return;
        }
        mmmOpenConfirmDialog({
            title: d.forget_title,
            message: d.forget_message,
            confirm: d.forget_confirm,
            cancel: d.forget_cancel,
            onConfirm: leave
        });
    });

    /* ==========================================================
       UI HELPERS
       ========================================================== */
    function mmmFlashText($el, text, ms) {
        if (!$el || !$el.length) return;
        const old = $el.text();
        $el.text(text);
        setTimeout(function () {
            // nur zurücksetzen, wenn sich der Text nicht zwischenzeitlich geändert hat
            if ($el.text() === text) $el.text(old);
        }, ms || 1200);
    }

    function mmmShowInlineMessage($el, text, type) {
        if (!$el || !$el.length) return;

        $el.text(text || '');
        $el.removeClass('mmm-msg--ok mmm-msg--error');

        if (type === 'ok') $el.addClass('mmm-msg--ok');
        if (type === 'error') $el.addClass('mmm-msg--error');
    }

    function mmmShowCartBadgeError() {
        const badges = $('.mmm-cart-badge');
        if (!badges.length) return;

        badges.each(function () {
            const badge = $(this);
            const oldText = badge.text();

            badge.text('✕');
            badge.addClass('mmm-cart-badge--error');

            setTimeout(function () {
                badge.text(oldText);
                badge.removeClass('mmm-cart-badge--error');
            }, 900);
        });
    }

    /**
     * Zentrale Fehlerbehandlung:
     * - nutzt response.data.code
     * - zeigt je nach code UI (Badge X / Inline Message)
     * - alert() nur als Fallback
     */
    function mmmHandleAjaxError(response, opts) {
        opts = opts || {};
        const data = (response && response.data) ? response.data : {};
        const code = data.code || '';
        const message = data.message || opts.fallbackMessage || 'Error.';

        // 1) Spezifische Codes -> spezifische UI
        if (code === 'cart_limit_reached') {
            mmmShowCartBadgeError();
            if (opts.inlineEl) mmmShowInlineMessage(opts.inlineEl, message, 'error');
            return;
        }

        if (code === 'rate_limit' || code === 'too_many_requests') {
            // Rate limit: lieber inline als alert
            if (opts.inlineEl) {
                mmmShowInlineMessage(opts.inlineEl, message, 'error');
            } else {
                mmmShowCartBadgeError(); // wenigstens ein Signal
            }
            return;
        }

        if (code === 'login_required') {
            if (opts.inlineEl) {
                mmmShowInlineMessage(opts.inlineEl, message, 'error');
            } else {
                // kein hard alert, aber fallback wenn nix da ist:
                alert(message);
            }
            return;
        }

        if (code === 'invalid_items' || code === 'validation_failed') {
            if (opts.inlineEl) {
                mmmShowInlineMessage(opts.inlineEl, message, 'error');
                return;
            }
        }

        // 2) Wenn wir eine Inline-Box haben, nutze die
        if (opts.inlineEl) {
            mmmShowInlineMessage(opts.inlineEl, message, 'error');
            return;
        }

        // 3) Fallback (nur wenn wirklich nichts Besseres möglich ist)
        alert(message);
    }

    function mmmHandleRequestFail(xhr, opts) {
        opts = opts || {};
        let json = null;
        try { json = xhr.responseJSON; } catch (e) {}

        // Wenn WP json error payload liefert, normal behandeln
        if (json && typeof json === 'object') {
            mmmHandleAjaxError(json, opts);
            return;
        }

        // echter Netzwerk-/Serverfehler ohne JSON
        const msg = opts.failMessage || 'Request failed.';
        if (opts.inlineEl) {
            mmmShowInlineMessage(opts.inlineEl, msg, 'error');
            return;
        }
        // fallback
        alert(msg);
    }

    /* ==========================================================
       CART BADGE
       ========================================================== */
    mmmUpdateCartBadge();

    /* ==========================================================
       ADD TO CART (Einplanen-Dialog)
       ========================================================== */
    function mmmClosePlannerDialog() {
        const backdrop = $('.mmm-planner-dialog-backdrop');
        if (backdrop.length) {
            $(document).off('keydown.mmmPlanner');
            backdrop.remove();
        }
    }

    function mmmOpenPlannerDialog(recipeId, defaultServings, recipeTitle, diets) {
        const labels = mixmymeals.planner_dialog || {};
        const types = labels.types || {};
        const days = labels.days || {};

        mmmClosePlannerDialog();

        // On the planner itself, a new meal starts with what its people
        // usually eat together; the field stays free.
        const plannerServings = parseFloat($('.mmm-plan-builder').attr('data-default-servings')) || 0;
        if (plannerServings > 0) {
            defaultServings = plannerServings;
        }
        // Servings move in the portion step (quarters by default), as the
        // people's portions do.
        const servingsStep = parseFloat(mixmymeals.servings_step) || 1;

        let typeOptions = '<option value="">' + (labels.no_type || '—') + '</option>';
        Object.keys(types).forEach(function (key) {
            typeOptions += '<option value="' + key + '">' + types[key] + '</option>';
        });

        let dayOptions = '<option value="">' + (labels.no_day || '—') + '</option>';
        Object.keys(days).forEach(function (key) {
            dayOptions += '<option value="' + key + '">' + days[key] + '</option>';
        });

        const backdrop = $(
            '<div class="mmm-planner-dialog-backdrop">' +
                '<div class="mmm-planner-dialog" role="dialog" aria-modal="true">' +
                    '<h4>' + (labels.title || '') + '</h4>' +
                    '<label>' + (labels.servings || '') +
                        '<input type="number" min="' + servingsStep + '" step="' + servingsStep + '" class="mmm-planner-dialog-servings" value="' + defaultServings + '">' +
                    '</label>' +
                    '<label class="mmm-planner-dialog-diet-field">' + (labels.diet || '') +
                        '<select class="mmm-planner-dialog-diet"></select>' +
                    '</label>' +
                    '<label>' + (labels.type || '') +
                        '<select class="mmm-planner-dialog-type">' + typeOptions + '</select>' +
                    '</label>' +
                    '<label>' + (labels.day || '') +
                        '<select class="mmm-planner-dialog-day">' + dayOptions + '</select>' +
                    '</label>' +
                    '<div class="mmm-msg mmm-planner-dialog-msg"></div>' +
                    '<div class="mmm-planner-dialog-actions">' +
                        '<button type="button" class="mmm-planner-dialog-cancel">' + (labels.cancel || '') + '</button>' +
                        '<button type="button" class="mmm-planner-dialog-submit">' + (labels.submit || '') + '</button>' +
                    '</div>' +
                '</div>' +
            '</div>'
        );

        /* How the dish is cooked, only where the recipe offers a choice —
           the same choices as in the planner, the first preselected, so the
           meal is settled the moment it is planned. Built with .text(), since
           the labels are term names. */
        if (Array.isArray(diets) && diets.length > 1) {
            const $diet = backdrop.find('.mmm-planner-dialog-diet');
            diets.forEach(function (choice) {
                $diet.append($('<option>').val(choice[0]).text(choice[1]));
            });
        } else {
            backdrop.find('.mmm-planner-dialog-diet-field').remove();
        }

        $('body').append(backdrop);
        backdrop.find('.mmm-planner-dialog-servings').trigger('focus');

        backdrop.on('click', function (e) {
            if (e.target === this) mmmClosePlannerDialog();
        });
        backdrop.find('.mmm-planner-dialog-cancel').on('click', mmmClosePlannerDialog);
        $(document).on('keydown.mmmPlanner', function (e) {
            if (e.key === 'Escape') mmmClosePlannerDialog();
        });

        backdrop.find('.mmm-planner-dialog-submit').on('click', function () {
            const msgBox = backdrop.find('.mmm-planner-dialog-msg');
            const $submit = $(this);
            mmmSetBusy($submit, true);

            mmmPost('mmm_add_to_cart', {
                recipe_id: recipeId,
                servings: parseFloat(backdrop.find('.mmm-planner-dialog-servings').val()) || 1,
                diet: backdrop.find('.mmm-planner-dialog-diet').val() || '',
                type: backdrop.find('.mmm-planner-dialog-type').val() || '',
                day: backdrop.find('.mmm-planner-dialog-day').val() || null,
                source: 'dialog'
            })
                .done(function (response) {
                    if (response && response.success) {
                        mmmTrackEvent(response.data && response.data.tracking);
                        const cfg = (window.mixmymeals && mixmymeals.planner_dialog) || {};
                        const added = cfg.added || {};
                        const count = response.data && response.data.count;
                        const countText = (typeof count === 'number')
                            ? mmmFormat(count === 1 ? added.count_one : added.count_many, String(count))
                            : '';

                        mmmAnnounce(
                            mmmAddedText(
                                recipeTitle,
                                backdrop.find('.mmm-planner-dialog-day').val() || '',
                                backdrop.find('.mmm-planner-dialog-type').val() || ''
                            ),
                            countText
                        );

                        mmmUpdateCartBadge();
                        mmmClosePlannerDialog();
                        // On the planner page, reload so the new item shows
                        // up in the plan builder immediately.
                        if ($('.mmm-plan-builder').length) {
                            mmmSoftReloadPlanner();
                        }
                        return;
                    }
                    mmmSetBusy($submit, false);
                    mmmHandleAjaxError(response, { inlineEl: msgBox, fallbackMessage: 'Error.' });
                })
                .fail(function (xhr) {
                    mmmSetBusy($submit, false);
                    mmmHandleRequestFail(xhr, { inlineEl: msgBox, failMessage: 'Request failed.' });
                });
        });
    }

    /* ==========================================================
       SAVE BAR (planner)
       ========================================================== */

    /**
     * "Save plan" at the foot of the screen while the save form is out of
     * sight and the planner holds something to save.
     *
     * The form sits below the board, the nutrition and the shopping list,
     * so on a full week it is thousands of pixels away from where the plan
     * is being built. The bar follows the cart bar's split: this builds it
     * and decides when it shows, the theme decides how it looks.
     *
     * Its target is the save button's closest [data-plan-save] — the
     * section the theme wraps the form in — or, without one, the block the
     * button sits in. A click scrolls there and puts the focus into the
     * first field (name or address where the plan can be subscribed to,
     * else the button), so the next keystroke lands in the form. Where the
     * page has [mmm_clear_cart], the bar offers clearing the planner too.
     */
    let mmmSaveBar = null;
    let mmmSaveTargetVisible = true;

    let mmmSaveObserver = null;

    // The save button and the block it stands in, looked up when needed:
    // the planner is redrawn without a reload, and whatever was found
    // before that may no longer be on the page.
    function mmmSaveTarget() {
        const button = $('.mmm-plan-builder').length ? $('.mmm-create-meal-plan-link').first() : $();
        let target = button.closest('[data-plan-save]');
        if (button.length && !target.length) target = button.parent();
        return { button: button, target: target };
    }

    // Watches the save block as it is now. An observer left on a block the
    // redraw replaced reports "out of sight" for ever, and the bar then
    // covers the very form it leads to.
    function mmmObserveSaveTarget() {
        if (!mmmSaveBar) return;
        if (mmmSaveObserver) mmmSaveObserver.disconnect();

        const found = mmmSaveTarget();
        if (!found.target.length) {
            mmmSaveTargetVisible = true;
            mmmUpdateSaveBar();
            return;
        }

        mmmSaveObserver = new IntersectionObserver(function (entries) {
            mmmSaveTargetVisible = entries[entries.length - 1].isIntersecting;
            mmmUpdateSaveBar();
        });
        mmmSaveObserver.observe(found.target.get(0));
    }

    function mmmEnsureSaveBar() {
        const first = mmmSaveTarget();
        if (!first.button.length || !('IntersectionObserver' in window)) return;

        const labels = (window.mixmymeals && mixmymeals.planner_dialog) || {};

        mmmSaveBar = $('<div class="mmm-save-bar" hidden></div>');
        $('<a class="mmm-save-bar__link mmm-save-bar__link--save"></a>')
            .attr('href', first.target.attr('id') ? '#' + first.target.attr('id') : '#')
            .text(labels.save_plan || first.button.text().trim())
            .on('click', function (e) {
                e.preventDefault();
                const now = mmmSaveTarget();
                if (!now.target.length) return;
                const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                now.target.get(0).scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
                const field = now.target.find('.mmm-plan-subscribe input:visible').first();
                (field.length ? field : now.button).get(0).focus({ preventScroll: true });
            })
            .appendTo(mmmSaveBar);

        // Beside it the planner's own "Clear Plan" link, where the page has
        // one: a click on it runs that link's handler, so wording, request
        // and message stay the shortcode's. The link is looked up at the
        // click — the one found here may have been redrawn since.
        const clear = $('.mmm-clear-cart-link').first();
        if (clear.length) {
            $('<a href="#" class="mmm-save-bar__link mmm-save-bar__link--clear"></a>')
                .text(clear.text().trim())
                .on('click', function (e) {
                    e.preventDefault();
                    $('.mmm-clear-cart-link').first().trigger('click');
                })
                .appendTo(mmmSaveBar);
        }

        $('body').append(mmmSaveBar);
        mmmObserveSaveTarget();
    }

    // Shown while the form is out of sight and the planner is not empty.
    // Called by the observer and after every removal from the planner.
    function mmmUpdateSaveBar() {
        if (!mmmSaveBar) return;
        const show = !mmmSaveTargetVisible && $('.mmm-plan-item').length > 0;
        mmmSaveBar.prop('hidden', !show);
        $('body').toggleClass('mmm-save-bar-visible', show);
    }

    // Here rather than with the cart bar above: the two lets this reads are
    // declared just before, and calling it earlier throws.
    mmmEnsureSaveBar();

    $(document).on('mmm:planner-refreshed', mmmObserveSaveTarget);

    /* ==========================================================
       SAYING WHAT HAPPENED
       ========================================================== */

    /**
     * The one live region on the page, made on first use.
     *
     * Adding a recipe changed nothing a reader could see: the dialog closed
     * and the only trace was a badge in a header that is far above the fold
     * on a long archive. A screen reader heard nothing at all — there was no
     * aria-live anywhere on the site.
     */
    function mmmStatusRegion() {
        let region = $('#mmm-status');
        if (!region.length) {
            region = $('<div id="mmm-status" class="screen-reader-text" role="status" aria-live="polite"></div>');
            $('body').append(region);
        }
        return region;
    }

    /**
     * Announces something and shows it briefly.
     *
     * One source for both, so what is read aloud and what is shown cannot
     * drift apart. The toast carries a link to the planner where there is one
     * — on a long page that is also the shortest way back to it.
     *
     * @param {string} text  What happened.
     * @param {string} [extra] A second, quieter line.
     */
    function mmmAnnounce(text, extra) {
        if (!text) return;

        mmmStatusRegion().text(extra ? text + ' ' + extra : text);

        $('.mmm-toast').remove();

        const toast = $('<div class="mmm-toast" aria-hidden="true"></div>');
        $('<span class="mmm-toast__text"></span>').text(text).appendTo(toast);

        if (extra) {
            $('<span class="mmm-toast__extra"></span>').text(extra).appendTo(toast);
        }

        // The planner link is wherever the header already points; no second
        // place that has to know the URL.
        const plannerHref = $('.mmm-cart-badge').closest('a').attr('href');
        const toPlan = (window.mixmymeals && mixmymeals.planner_dialog && mixmymeals.planner_dialog.added)
            ? mixmymeals.planner_dialog.added.to_plan
            : '';

        if (plannerHref && toPlan) {
            $('<a class="mmm-toast__link"></a>').attr('href', plannerHref).text(toPlan).appendTo(toast);
        }

        $('body').append(toast);

        // Two frames, so the transition has a state to come from.
        window.requestAnimationFrame(function () {
            window.requestAnimationFrame(function () {
                toast.addClass('is-visible');
            });
        });

        window.setTimeout(function () {
            toast.removeClass('is-visible');
            window.setTimeout(function () { toast.remove(); }, 400);
        }, 5000);
    }

    /**
     * Wording for "this was planned", assembled from what was actually chosen.
     *
     * Three sentences rather than one with holes in it: "X planned for , ."
     * is what a single template produces when nobody picked a day or a type.
     *
     * @param {string} recipe Recipe name.
     * @param {string} day    Day key, '' or null for none.
     * @param {string} type   Type key, '' for none.
     * @returns {string}
     */
    function mmmAddedText(recipe, day, type) {
        const cfg = (window.mixmymeals && mixmymeals.planner_dialog) || {};
        const t = cfg.added || {};
        const dayLabel = (cfg.days && day) ? cfg.days[day] : '';
        const typeLabel = (cfg.types && type) ? cfg.types[type] : '';

        if (dayLabel && typeLabel) return mmmFormat(t.full, recipe, dayLabel, typeLabel);
        if (dayLabel) return mmmFormat(t.day, recipe, dayLabel);
        if (typeLabel) return mmmFormat(t.type, recipe, typeLabel);
        return mmmFormat(t.plain, recipe);
    }

    /** Fills %1$s/%2$s/%3$s or a single %s, the way the PHP side writes them. */
    function mmmFormat(template, ...args) {
        if (!template) return args[0] || '';
        let i = 0;
        return String(template)
            .replace(/%(\d)\$s/g, (m, n) => args[parseInt(n, 10) - 1] || '')
            .replace(/%s/g, () => args[i++] || '');
    }

    /* Unified busy state for AJAX-triggering buttons/links: disables the
       control, exposes aria-busy for assistive tech and adds .is-busy for
       the spinner/opacity styling. */
    function mmmSetBusy($el, busy) {
        $el.prop('disabled', !!busy)
            .toggleClass('is-busy', !!busy);
        if (busy) {
            $el.attr('aria-busy', 'true');
        } else {
            $el.removeAttr('aria-busy');
        }
    }

    /* ==========================================================
       PLANNER WITHOUT RELOADING
       ========================================================== */

    /**
     * Brings the planner up to date without leaving the page.
     *
     * Adding a recipe, adding a person or loading a template used to reload
     * the whole page: the scroll position was lost and, on a phone, so was
     * the place in a plan several screens long. The planner is rendered on
     * the server and stays so — this asks for the same page again and swaps
     * in the parts that show the plan. The handlers are delegated, so the
     * new markup works as it arrives. If anything about the answer is not
     * as expected, the page reloads as it did before.
     */
    let mmmSoftReloadRequest = null;

    function mmmSoftReloadPlanner() {
        // The plugin's own parts, plus whatever the theme marked as belonging
        // to the planner. It used to name a class of the child theme's here,
        // which no theme has carried since 4.0.0 — a hook the theme sets is
        // the way round: the plugin knows no theme's names.
        const parts = ['.mmm-plan-builder', '[data-plan-eaters]', '[data-planner-part]'];
        const $builder = $('.mmm-plan-builder');
        if (!$builder.length || !window.DOMParser) {
            window.location.reload();
            return;
        }

        if (mmmSoftReloadRequest && mmmSoftReloadRequest.abort) {
            mmmSoftReloadRequest.abort();
        }

        $builder.attr('aria-busy', 'true');

        mmmSoftReloadRequest = $.ajax({ url: window.location.href, method: 'GET', dataType: 'html', cache: false })
            .done(function (html) {
                const doc = (new DOMParser()).parseFromString(html, 'text/html');
                const fresh = doc.querySelector('.mmm-plan-builder');
                if (!fresh) {
                    window.location.reload();
                    return;
                }

                // Sections that were open stay open.
                const openIds = [];
                $('.mmm-plan-builder details[open][data-keep]').each(function () {
                    openIds.push(this.getAttribute('data-keep'));
                });

                parts.forEach(function (sel) {
                    const now = document.querySelectorAll(sel);
                    const next = doc.querySelectorAll(sel);
                    // The builder may contain the other parts; a part that
                    // has already been replaced with its parent is skipped.
                    for (let i = 0; i < now.length && i < next.length; i++) {
                        if (!document.body.contains(now[i])) continue;
                        now[i].replaceWith(document.importNode(next[i], true));
                    }
                });

                openIds.forEach(function (id) {
                    $('.mmm-plan-builder details[data-keep="' + id + '"]').prop('open', true);
                });

                mmmUpdateCartBadge();
                mmmRefreshPlannerNutrition();
                if (typeof mmmUpdateSaveBar === 'function') mmmUpdateSaveBar();
                $(document).trigger('mmm:planner-refreshed');
            })
            .fail(function (xhr) {
                if (xhr && xhr.statusText === 'abort') return;
                window.location.reload();
            })
            .always(function () {
                $('.mmm-plan-builder').removeAttr('aria-busy');
            });
    }

    $(document).on('mmm:plan-changed', function () {
        if ($('.mmm-plan-builder').length) mmmSoftReloadPlanner();
    });

    /* ==========================================================
       DAY SHEET (Einplanen mit einem Tipp)
       ========================================================== */

    /**
     * Planning a recipe took five inputs: servings, diet, meal type and day
     * as form fields, then the button. Almost every time only one of them
     * carries a decision — the day. The sheet asks for exactly that: one tap
     * on a weekday plans the recipe, with the servings the planner's people
     * usually eat. Everything else is still there behind "adjust", which
     * opens the full dialog.
     */
    /**
     * Keeps Tab inside an open dialog. aria-modal says the rest of the page
     * is out of reach; without this the focus walked on into the page
     * behind the sheet.
     */
    function mmmTrapFocus($dialog, ev) {
        if (ev.key !== 'Tab') return;
        const items = $dialog.find('a[href], button, input, select, textarea, [tabindex]')
            .filter(':visible').not(':disabled').not('[tabindex="-1"]');
        if (!items.length) return;
        const first = items.get(0);
        const last = items.get(items.length - 1);
        const active = document.activeElement;
        if (!$dialog.get(0).contains(active)) {
            ev.preventDefault();
            first.focus();
        } else if (ev.shiftKey && active === first) {
            ev.preventDefault();
            last.focus();
        } else if (!ev.shiftKey && active === last) {
            ev.preventDefault();
            first.focus();
        }
    }

    // What to do once the planner has been redrawn: where the focus goes
    // (the control that was used is gone with the old markup) and whether
    // the week is scrolled into view.
    let mmmAfterRefresh = null;

    $(document).on('mmm:planner-refreshed', function () {
        const todo = mmmAfterRefresh;
        mmmAfterRefresh = null;
        if (!todo) return;

        if (todo.scroll) {
            const builder = document.querySelector('.mmm-plan-builder');
            if (builder) {
                const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                builder.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
            }
        }
        if (todo.focus) {
            const el = document.querySelector(todo.focus);
            if (el) el.focus({ preventScroll: true });
        }
    });

    function mmmCloseDaySheet() {
        $(document).off('keydown.mmmDaySheet');
        $('.mmm-day-sheet-backdrop').remove();
        $('body').removeClass('mmm-sheet-open');
    }

    function mmmOpenDaySheet(recipeId, defaultServings, recipeTitle, diets, $origin) {
        const cfg = mixmymeals.planner_dialog || {};
        const days = cfg.days || {};
        const sheet = cfg.sheet || {};

        mmmCloseDaySheet();
        mmmClosePlannerDialog();

        const backdrop = $(
            '<div class="mmm-day-sheet-backdrop">' +
                '<div class="mmm-day-sheet" role="dialog" aria-modal="true" aria-labelledby="mmm-day-sheet-title">' +
                    '<p class="mmm-day-sheet__recipe"></p>' +
                    '<h3 class="mmm-day-sheet__title" id="mmm-day-sheet-title"></h3>' +
                    '<div class="mmm-day-sheet__days"></div>' +
                    '<div class="mmm-msg mmm-day-sheet__msg"></div>' +
                    '<div class="mmm-day-sheet__foot">' +
                        '<button type="button" class="mmm-day-sheet__noday"></button>' +
                        '<button type="button" class="mmm-day-sheet__more"></button>' +
                    '</div>' +
                '</div>' +
            '</div>'
        );

        backdrop.find('.mmm-day-sheet__recipe').text(recipeTitle || '');
        backdrop.find('.mmm-day-sheet__title').text(sheet.title || '');
        backdrop.find('.mmm-day-sheet__noday').text(sheet.no_day || '');
        backdrop.find('.mmm-day-sheet__more').text(sheet.more || '');

        const $days = backdrop.find('.mmm-day-sheet__days');
        const today = ((new Date()).getDay() + 6) % 7 + 1; // 1 = Monday

        Object.keys(days).forEach(function (key) {
            const full = String(days[key]);
            const chip = $('<button type="button" class="mmm-day-chip"></button>')
                .attr('data-day', key)
                .attr('aria-label', full);
            $('<span class="mmm-day-chip__short" aria-hidden="true"></span>').text(full.slice(0, 2)).appendTo(chip);
            if (parseInt(key, 10) === today) {
                chip.addClass('mmm-day-chip--today');
                $('<span class="mmm-day-chip__today" aria-hidden="true"></span>').text(sheet.today || '').appendTo(chip);
            }
            $days.append(chip);
        });

        // Same lock as the picker: behind an open sheet the page must not
        // scroll away under the thumb.
        $('body').append(backdrop).addClass('mmm-sheet-open');
        ($days.find('.mmm-day-chip--today').length ? $days.find('.mmm-day-chip--today') : $days.find('.mmm-day-chip').first()).trigger('focus');

        window.requestAnimationFrame(function () { backdrop.addClass('is-open'); });

        function close() {
            mmmCloseDaySheet();
            if ($origin && $origin.length) $origin.trigger('focus');
        }

        backdrop.on('click', function (ev) {
            if (ev.target === backdrop[0]) close();
        });

        $(document).on('keydown.mmmDaySheet', function (ev) {
            if (ev.key === 'Escape') close();
            mmmTrapFocus(backdrop.find('.mmm-day-sheet'), ev);
        });

        function plan(day, $btn) {
            const msgBox = backdrop.find('.mmm-day-sheet__msg');
            const plannerServings = parseFloat($('.mmm-plan-builder').attr('data-default-servings')) || 0;
            const all = backdrop.find('button');
            all.prop('disabled', true);
            $btn.addClass('is-busy');

            mmmPost('mmm_add_to_cart', {
                recipe_id: recipeId,
                servings: plannerServings > 0 ? plannerServings : defaultServings,
                day: day || null,
                source: 'sheet'
            })
                .done(function (response) {
                    if (response && response.success) {
                        mmmTrackEvent(response.data && response.data.tracking);
                        const added = cfg.added || {};
                        const count = response.data && response.data.count;
                        const countText = (typeof count === 'number')
                            ? mmmFormat(count === 1 ? added.count_one : added.count_many, String(count))
                            : '';

                        mmmAnnounce(mmmAddedText(recipeTitle, day || '', ''), countText);
                        mmmUpdateCartBadge();
                        mmmCloseDaySheet();

                        if ($origin && $origin.length) {
                            $origin.addClass('is-planned').trigger('focus');
                        }
                        $(document).trigger('mmm:plan-changed', [{ recipeId: recipeId, day: day }]);
                        return;
                    }
                    all.prop('disabled', false);
                    $btn.removeClass('is-busy');
                    mmmHandleAjaxError(response, { inlineEl: msgBox, fallbackMessage: 'Error.' });
                })
                .fail(function (xhr) {
                    all.prop('disabled', false);
                    $btn.removeClass('is-busy');
                    mmmHandleRequestFail(xhr, { inlineEl: msgBox, failMessage: 'Request failed.' });
                });
        }

        backdrop.on('click', '.mmm-day-chip', function () {
            plan($(this).attr('data-day'), $(this));
        });

        backdrop.on('click', '.mmm-day-sheet__noday', function () {
            plan('', $(this));
        });

        backdrop.on('click', '.mmm-day-sheet__more', function () {
            mmmCloseDaySheet();
            mmmOpenPlannerDialog(recipeId, defaultServings, recipeTitle, diets);
        });
    }

    $(document).on('click', '.mmm-recipe-actions__item--cart', function (e) {
        e.preventDefault();
        const btn = $(this);
        mmmOpenDaySheet(
            btn.data('recipe-id'),
            parseInt(btn.data('servings'), 10) || 1,
            btn.data('recipe-title') || '',
            btn.data('diets') || [],
            btn
        );
    });

    /* A confirmation popup that reuses the planner-dialog markup/styling, so it
       looks exactly like the "Einplanen" dialog. onConfirm receives a context
       with an inline message box and a close() helper, so the caller can keep
       the dialog open and show errors, or close it on success. */
    function mmmOpenConfirmDialog(opts) {
        opts = opts || {};
        mmmClosePlannerDialog();

        const backdrop = $(
            '<div class="mmm-planner-dialog-backdrop">' +
                '<div class="mmm-planner-dialog mmm-planner-dialog--confirm" role="dialog" aria-modal="true">' +
                    '<h4></h4>' +
                    '<p class="mmm-planner-dialog-text"></p>' +
                    '<div class="mmm-msg mmm-planner-dialog-msg"></div>' +
                    '<div class="mmm-planner-dialog-actions">' +
                        '<button type="button" class="mmm-planner-dialog-cancel"></button>' +
                        '<button type="button" class="mmm-planner-dialog-submit"></button>' +
                    '</div>' +
                '</div>' +
            '</div>'
        );

        // Use .text() so labels/messages can never inject markup.
        backdrop.find('h4').text(opts.title || '');
        backdrop.find('.mmm-planner-dialog-text').text(opts.message || '');
        backdrop.find('.mmm-planner-dialog-cancel').text(opts.cancel || '');
        backdrop.find('.mmm-planner-dialog-submit').text(opts.confirm || '');

        $('body').append(backdrop);
        backdrop.find('.mmm-planner-dialog-submit').trigger('focus');

        backdrop.on('click', function (e) {
            if (e.target === this) mmmClosePlannerDialog();
        });
        backdrop.find('.mmm-planner-dialog-cancel').on('click', function () {
            if (typeof opts.onCancel === 'function') {
                opts.onCancel();
            }
            mmmClosePlannerDialog();
        });
        $(document).on('keydown.mmmPlanner', function (e) {
            if (e.key === 'Escape') mmmClosePlannerDialog();
            mmmTrapFocus(backdrop.find('.mmm-planner-dialog'), e);
        });

        backdrop.find('.mmm-planner-dialog-submit').on('click', function () {
            if (typeof opts.onConfirm === 'function') {
                opts.onConfirm({
                    msgBox: backdrop.find('.mmm-planner-dialog-msg'),
                    close: mmmClosePlannerDialog
                });
                return;
            }
            mmmClosePlannerDialog();
        });
    }

    /* ==========================================================
       COOK MODE (Kochmodus)
       ========================================================== */
    let mmmWakeLock = null;

    function mmmReleaseWakeLock() {
        if (mmmWakeLock) {
            try { mmmWakeLock.release(); } catch (err) {}
            mmmWakeLock = null;
        }
    }

    let mmmCookModeOrigin = null;

    function mmmCloseCookMode() {
        const overlay = $('.mmm-cook-mode');
        if (overlay.length) {
            $(document).off('keydown.mmmCookMode');
            overlay.remove();
            $('body').removeClass('mmm-cook-mode-open');
            mmmReleaseWakeLock();
            if (mmmCookModeOrigin && document.body.contains(mmmCookModeOrigin)) {
                mmmCookModeOrigin.focus();
            }
            mmmCookModeOrigin = null;
        }
    }

    function mmmOpenCookMode(origin) {
        const steps = $('.mmm-recipe-steps .mmm-step');
        if (!steps.length) return;

        const labels = mixmymeals.cook_mode || {};
        let current = 0;

        mmmCloseCookMode();

        const overlay = $(
            '<div class="mmm-cook-mode" role="dialog" aria-modal="true">' +
                '<div class="mmm-cook-mode-bar">' +
                    '<span class="mmm-cook-mode-progress" aria-live="polite"></span>' +
                    '<button type="button" class="mmm-cook-mode-exit" aria-label="Kochmodus beenden">' + (labels.exit || '✕') + '</button>' +
                '</div>' +
                '<div class="mmm-cook-mode-step"></div>' +
                '<nav class="mmm-cook-mode-slot" hidden></nav>' +
                '<div class="mmm-cook-mode-nav">' +
                    '<button type="button" class="mmm-cook-mode-prev" aria-label="Vorheriger Schritt">' + (labels.prev || '\u2039') + '</button>' +
                    '<button type="button" class="mmm-cook-mode-next" aria-label="N\u00e4chster Schritt">' + (labels.next || '\u203a') + '</button>' +
                    '<a class="mmm-cook-mode-continue" hidden></a>' +
                '</div>' +
            '</div>'
        );

        // The next recipe of the same meal (same day and meal type), where
        // the server put one on the button: offered at the last step.
        const nextUrl = String($(origin).data('cookNextUrl') || '');
        const nextTitle = String($(origin).data('cookNextTitle') || '');
        const $continue = overlay.find('.mmm-cook-mode-continue');

        if (nextUrl) {
            $continue.attr('href', nextUrl).text(
                (labels['continue'] || '%s').replace('%s', nextTitle)
            );
        }

        // "Switch recipe": at any step, to the next recipe of the same meal
        // (the server orders the list so that it goes round the meal).
        let slot = $(origin).data('cookSlot');
        if (!Array.isArray(slot)) slot = [];
        const $slot = overlay.find('.mmm-cook-mode-slot');
        const target = slot.find(function (item) { return item && item.url; });

        if (target) {
            const $a = $('<a class="mmm-cook-mode-switch"></a>')
                .attr('href', target.url)
                .attr('title', (labels.switch_to || '%s').replace('%s', target.title || ''))
                .append(
                    '<svg class="mmm-cook-mode-switch__icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
                    '<path d="M17 2l4 4-4 4"/><path d="M3 11V10a4 4 0 0 1 4-4h14"/><path d="M7 22l-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/></svg>'
                )
                .append($('<span class="mmm-cook-mode-switch__text"></span>').text(labels['switch'] || ''));
            $a.on('click', function (e) {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.which === 2) return;
                e.preventDefault();
                mmmTrackEvent(target.track).always(function () {
                    window.location.href = target.url;
                });
            });
            $slot.append($a).prop('hidden', false);
        }

        function renderStep() {
            const total = steps.length;
            const progress = (labels.step_of || '%1$s / %2$s')
                .replace('%1$s', current + 1)
                .replace('%2$s', total);
            overlay.find('.mmm-cook-mode-progress').text(progress);
            overlay.find('.mmm-cook-mode-step').empty().append($(steps[current]).clone().removeAttr('id'));
            overlay.find('.mmm-cook-mode-prev').prop('disabled', current === 0);
            overlay.find('.mmm-cook-mode-next').text(
                current === total - 1 ? (labels.done || '') : (labels.next || '')
            );
            $continue.prop('hidden', !nextUrl || current !== total - 1);
        }

        // Matomo first (at most 600 ms), then the next meal's page.
        $continue.on('click', function (e) {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.which === 2) return;
            e.preventDefault();
            mmmTrackEvent($(origin).data('cookNextTrack')).always(function () {
                window.location.href = nextUrl;
            });
        });

        overlay.find('.mmm-cook-mode-exit').on('click', mmmCloseCookMode);
        overlay.find('.mmm-cook-mode-prev').on('click', function () {
            if (current > 0) { current--; renderStep(); }
        });
        overlay.find('.mmm-cook-mode-next').on('click', function () {
            if (current < steps.length - 1) {
                current++;
                renderStep();
            } else {
                mmmCloseCookMode();
            }
        });
        $(document).on('keydown.mmmCookMode', function (e) {
            if (e.key === 'Escape') mmmCloseCookMode();
            if (e.key === 'ArrowRight') overlay.find('.mmm-cook-mode-next').trigger('click');
            if (e.key === 'ArrowLeft') overlay.find('.mmm-cook-mode-prev').trigger('click');
            mmmTrapFocus(overlay, e);
        });

        // Named after the button that opened it; the focus comes back to
        // that button when cooking is over.
        mmmCookModeOrigin = origin || null;
        overlay.attr('aria-label', $(origin).text().trim() || labels.exit || '');

        $('body').addClass('mmm-cook-mode-open').append(overlay);
        renderStep();
        overlay.find('.mmm-cook-mode-next').trigger('focus');

        // The site's Matomo, where the button carries an event (the server
        // puts data-mmm-track on it only while that event is switched on).
        mmmTrackEvent($(origin).data('mmmTrack'));

        // Display anlassen, solange gekocht wird (wo unterstützt)
        if (navigator.wakeLock && navigator.wakeLock.request) {
            navigator.wakeLock.request('screen').then(function (lock) {
                mmmWakeLock = lock;
            }).catch(function () {});
        }
    }

    $(document).on('click', '.mmm-cook-mode-start', function (e) {
        e.preventDefault();
        mmmOpenCookMode(this);
    });

    // Arrived through "Continue with …" (?mmm_cook=1): cooking goes on
    // here. The parameter leaves the address, so a reload shows the page.
    try {
        const cookUrl = new URL(window.location.href);
        if (cookUrl.searchParams.get('mmm_cook') === '1') {
            cookUrl.searchParams.delete('mmm_cook');
            window.history.replaceState(window.history.state, '', cookUrl.toString());
            const $cookStart = $('.mmm-cook-mode-start').first();
            if ($cookStart.length) mmmOpenCookMode($cookStart.get(0));
        }
    } catch (err) {}

    /* ==========================================================
       START DAY SELECTION (reorders the day rail)
       ========================================================== */
    function mmmApplyStartDay(start) {
        const $days = $('.mmm-plan-days');
        if (!$days.length) return;
        const els = $days.children('.mmm-plan-day').get();
        els.sort(function (a, b) {
            const da = parseInt(a.getAttribute('data-day'), 10);
            const db = parseInt(b.getAttribute('data-day'), 10);
            if (!start) return da - db;             // auto: natural Mon→Sun
            return ((da - start + 7) % 7) - ((db - start + 7) % 7);
        });
        // Reattach in new order; keeps :last-child connector line correct.
        els.forEach(function (el) { $days.append(el); });
    }

    $(document).on('change', 'input[name="mmm-plan-startday"]', function () {
        mmmApplyStartDay(parseInt(this.value, 10) || 0);
    });

    /* ==========================================================
       PLANNER NUTRITION (live, from the cart)

       [mmm_planner_nutrition] renders the first answer; from then on
       every change to the planner asks the server again. The figures
       are computed there, from the cart, by the same methods a saved
       plan uses — a second calculation here would disagree with the
       plan the moment it is saved. Debounced, because a drag and a
       servings spinner fire several changes in quick succession.
       [mmm_planner_shopping_list] is refreshed from the same answer.
       ========================================================== */
    let mmmNutritionTimer = null;
    let mmmNutritionRequest = null;
    // Whose figures the planner shows, where it lists several people; the
    // server answers with the person it used, the first for anything else.
    let mmmPlannerEater = '';

    function mmmRefreshPlannerNutrition() {
        const $box = $('[data-planner-nutrition]');
        const $days = $('[data-day-nutrition]');
        const $prep = $('[data-day-prep]');
        const $shop = $('[data-planner-shopping]').first();
        if (!$box.length && !$days.length && !$prep.length && !$shop.length) return;

        clearTimeout(mmmNutritionTimer);
        mmmNutritionTimer = setTimeout(function () {

            // Only the latest answer counts; an older one arriving late
            // would show a plan that no longer exists.
            if (mmmNutritionRequest && mmmNutritionRequest.abort) {
                mmmNutritionRequest.abort();
            }

            $box.add($days).add($prep).add($shop).attr('aria-busy', 'true');

            // The shopping list rides on the same answer, computed from
            // the same cart — asked for only where the page shows one.
            const extra = $shop.length ? {
                shopping: 1,
                show_details: $shop.attr('data-show-details') === '1' ? 1 : 0,
                sort_by_category: $shop.attr('data-sort-by-category') === '1' ? 1 : 0
            } : {};
            extra.eater = mmmPlannerEater;

            mmmNutritionRequest = mmmPost('mmm_planner_nutrition', extra)
                .done(function (response) {
                    if (!response || !response.success || !response.data) return;

                    mmmPlannerEater = response.data.eater || '';

                    $box.html(response.data.html || '');
                    $box.prop('hidden', !!response.data.empty);

                    // The row under each day: that day's own figures.
                    const days = response.data.days || {};
                    $days.each(function () {
                        const html = days[this.getAttribute('data-day-nutrition')] || '';
                        $(this).html(html).prop('hidden', !html);
                    });

                    // Preparation due on each weekday.
                    const prep = response.data.prep || {};
                    $prep.each(function () {
                        const html = prep[this.getAttribute('data-day-prep')] || '';
                        $(this).html(html).prop('hidden', !html);
                    });

                    // The shopping list, keeping open the lines that were open.
                    if ($shop.length && typeof response.data.shopping === 'string') {
                        // A line is its ingredient plus, where a diet split
                        // it, that diet; the amount is what just changed.
                        const lineKey = function (el) {
                            return $(el).find('.mmm-shopping-item-name').text() + '|'
                                + $(el).find('.mmm-shopping-item-diet').text();
                        };
                        const openLines = [];
                        $shop.find('.mmm-shopping-item details[open]').each(function () {
                            openLines.push(lineKey(this));
                        });

                        $shop.html(response.data.shopping);
                        $shop.prop('hidden', !response.data.shopping);

                        $shop.find('.mmm-shopping-item details').each(function () {
                            if (openLines.indexOf(lineKey(this)) !== -1) {
                                this.open = true;
                            }
                        });

                        // The lines are new: their ticks have to be drawn again.
                        mmmDecorateShoppingList();
                    }
                })
                .always(function () {
                    $box.add($days).add($prep).add($shop).removeAttr('aria-busy');
                });
        }, 400);
    }

    /* The switch between the planner's people: the figures, the table and
       the row under each day become that person's. */
    $(document).on('click', '[data-planner-nutrition] .mmm-eater-switch__item', function (e) {
        e.preventDefault();
        mmmPlannerEater = this.getAttribute('data-eater') || '';
        mmmRefreshPlannerNutrition();
    });

    /* Adding or removing a person changes every item's checkboxes, which
       are the server's to render: reload once the cart has the list. */
    /* What one of the planner's people usually eats: every recipe that does
       not say otherwise follows, so the page is drawn again. */
    $(document).on('change', '[data-plan-eaters] .mmm-plan-eaters__portions', function () {
        const $field = $(this);
        mmmSetBusy($field, true);

        mmmPost('mmm_cart_eaters', { op: 'portions', id: $field.attr('data-eater'), portions: $field.val() })
            .done(function (response) {
                if (response && response.success) {
                    mmmSoftReloadPlanner();
                    return;
                }
                mmmSetBusy($field, false);
                mmmHandleAjaxError(response, { fallbackMessage: 'Error.' });
            })
            .fail(function (xhr) {
                mmmSetBusy($field, false);
                mmmHandleRequestFail(xhr, { failMessage: 'Request failed.' });
            });
    });

    $(document).on('click', '[data-plan-eaters] [data-eater-add], [data-plan-eaters] [data-eater-remove]', function (e) {
        e.preventDefault();
        const $btn = $(this);
        const remove = $btn.is('[data-eater-remove]');
        mmmSetBusy($btn, true);

        mmmPost('mmm_cart_eaters', remove ? { op: 'remove', id: $btn.attr('data-eater-remove') } : { op: 'add' })
            .done(function (response) {
                if (response && response.success) {
                    mmmSoftReloadPlanner();
                    return;
                }
                mmmSetBusy($btn, false);
                mmmHandleAjaxError(response, { fallbackMessage: 'Error.' });
            })
            .fail(function (xhr) {
                mmmSetBusy($btn, false);
                mmmHandleRequestFail(xhr, { failMessage: 'Request failed.' });
            });
    });

    /* Who eats a planner item, saved as it changes like the servings.
       Nobody ticked is everybody, so the boxes say so at once. */
    $(document).on('change', '.mmm-plan-item-eater__input', function () {
        const $set = $(this).closest('.mmm-plan-item-eaters');
        const item = $(this).closest('.mmm-plan-item');

        if (!$set.find('.mmm-plan-item-eater__input:checked').length) {
            $set.find('.mmm-plan-item-eater__input').prop('checked', true);
        }

        // A person's portions only count while they eat along.
        $set.find('.mmm-plan-item-eater__input').each(function () {
            $(this).closest('.mmm-plan-item-eater-group')
                .find('.mmm-plan-item-eater__portions').prop('disabled', !this.checked);
        });

        mmmSavePlanChange({
            index: item.data('index'),
            field: 'eaters',
            value: mmmItemEaters(item).join(',')
        }).always(mmmRefreshPlannerNutrition);
    });

    /* How much one person eats of a planner item; empty is their usual. */
    $(document).on('change', '.mmm-plan-item-eater__portions', function () {
        const item = $(this).closest('.mmm-plan-item');

        mmmSavePlanChange({
            index: item.data('index'),
            field: 'portions',
            value: JSON.stringify(mmmItemPortions(item))
        }).always(mmmRefreshPlannerNutrition);
    });

    /**
     * The portions entered on a planner item for the people who eat it,
     * {id: portions}; an empty field is that person's usual amount.
     *
     * @param {jQuery} item The .mmm-plan-item.
     * @return {Object}
     */
    function mmmItemPortions(item) {
        const out = {};
        item.find('.mmm-plan-item-eater__portions:enabled').each(function () {
            const value = (this.value || '').trim();
            if (value !== '') {
                out[this.getAttribute('data-eater')] = value;
            }
        });
        return out;
    }

    /**
     * The ids ticked on a planner item; [] where it has no boxes, which is
     * everybody.
     *
     * @param {jQuery} item The .mmm-plan-item.
     * @return {string[]}
     */
    function mmmItemEaters(item) {
        return item.find('.mmm-plan-item-eater__input:checked').map(function () {
            return this.value;
        }).get();
    }

    /* ==========================================================
       DRAG & DROP
       ========================================================== */
    let draggedItem = null;

    $(document).on('dragstart', '.mmm-plan-item', function (e) {
        draggedItem = this;
        $(this).addClass('dragging');
        e.originalEvent.dataTransfer.setData('text/plain', 'dummy');
        e.originalEvent.dataTransfer.effectAllowed = 'move';
    });

    $(document).on('dragend', '.mmm-plan-item', function () {
        $(this).removeClass('dragging');
        draggedItem = null;
    });

    $(document).on('dragover', '.mmm-plan-day-list, .mmm-plan-item', function (e) {
        if (!draggedItem) return;
        e.preventDefault();
        $(this).closest('.mmm-plan-day-list').addClass('drop-target');
    });

    $(document).on('dragleave', '.mmm-plan-day-list', function () {
        $(this).removeClass('drop-target');
    });

    /**
     * Moves one planner item into the list of a day.
     *
     * Shared by the drop handler and the day select, because the two must do
     * the same thing: the day of an item is read from its containing list when
     * the plan is created, so moving the element IS the change — saving it
     * without moving it would be lost, and moving without saving would be
     * forgotten on the next load.
     *
     * @param {jQuery} item   The .mmm-plan-item.
     * @param {number} newDay 0 for unassigned, 1-7 for a weekday.
     */
    function mmmMoveItemToDay(item, newDay) {
        const targetList = $('.mmm-plan-day-list[data-day-list="' + newDay + '"]').first();
        if (!targetList.length) return;

        targetList.append(item);
        item.attr('data-day', newDay);

        // Keep the select in step when the move came from a drag.
        item.find('.mmm-plan-item-day').val(String(newDay));

        // The figures follow once the cart has the new day, not before.
        mmmSavePlanChange({
            index: item.data('index'),
            field: 'day',
            value: newDay
        }).always(mmmRefreshPlannerNutrition);

    }

    $(document).on('drop', '.mmm-plan-day-list, .mmm-plan-item', function (e) {
        e.preventDefault();
        if (!draggedItem) return;

        const targetList = $(this).hasClass('mmm-plan-day-list')
            ? this
            : $(this).closest('.mmm-plan-day-list')[0];

        $(targetList).removeClass('drop-target');
        mmmMoveItemToDay($(draggedItem), $(targetList).data('day-list'));
    });

    /* The same move without a mouse. Dragging is unreachable on a phone —
       HTML5 drag and drop does not fire from a touch — and this is the only
       other way to give a recipe its day. */
    $(document).on('change', '.mmm-plan-item-day', function () {
        const item = $(this).closest('.mmm-plan-item');
        mmmMoveItemToDay(item, parseInt($(this).val(), 10) || 0);
    });

    /* Servings, meal type and diet of a planner item. Saved as they
       change, so the cart — which the live nutrition is computed from —
       knows them before the plan is saved; the plan itself still reads
       them from the item when it is created. */
    $(document).on('change', '.mmm-plan-item-servings, .mmm-plan-item-type, .mmm-plan-item-diet', function () {
        const $field = $(this);
        const item = $field.closest('.mmm-plan-item');
        let value = $field.val();

        if ($field.hasClass('mmm-plan-item-servings')) {
            // Not below what its eaters eat (the field's min, kept by the server too).
            value = Math.max(parseInt($field.attr('min'), 10) || 1, parseInt(value, 10) || 1);
            $field.val(value);
        }

        mmmSavePlanChange({
            index: item.data('index'),
            field: $field.data('field'),
            value: value
        }).always(mmmRefreshPlannerNutrition);
    });

    /* ==========================================================
       REMOVE CART ITEM
       ========================================================== */
    $(document).on('click', '.mmm-plan-item-remove', function (e) {
        e.preventDefault();

        const btn = $(this);
        const item = btn.closest('.mmm-plan-item');
        const index = item.data('index');

        mmmSetBusy(btn, true);
        item.css('opacity', 0.5);

        mmmPost('mmm_remove_cart_item', { index: index })
            .done(function (response) {
                if (response && response.success) {
                    // The server closes the gap (array_values), so every item
                    // after this one now sits one index lower. Without this,
                    // the next change to any of them — servings, day, another
                    // removal — went to its neighbour or to nothing, and the
                    // live nutrition read a cart the page did not show.
                    $('.mmm-plan-item').not(item).each(function () {
                        const i = parseInt($(this).attr('data-index'), 10);
                        if (i > index) {
                            $(this).attr('data-index', i - 1).data('index', i - 1);
                        }
                    });
                    item.slideUp(200, function () {
                        item.remove();
                        mmmUpdateCartBadge();
                        mmmUpdateSaveBar();
                    });
                    mmmRefreshPlannerNutrition();
                    return;
                }

                // hier lieber leise/inline? du hast keine Box => fallback alert
                item.css('opacity', 1);
                mmmSetBusy(btn, false);
                mmmHandleAjaxError(response, { fallbackMessage: 'Error while removing item.' });
            })
            .fail(function (xhr) {
                item.css('opacity', 1);
                mmmSetBusy(btn, false);
                mmmHandleRequestFail(xhr, { failMessage: 'Request failed.' });
            });
    });

    /* ==========================================================
       CLEAR CART
       ========================================================== */
    // Asked first, from every place that clears: the link of
    // [mmm_clear_cart] and the save bar's, which clicks that link.
    $(document).on('click', '.mmm-clear-cart-link', function (e) {
        e.preventDefault();

        const link = $(this);
        const labels = mixmymeals.clear_cart_dialog || {};

        mmmOpenConfirmDialog({
            title: labels.title,
            message: labels.message,
            confirm: labels.confirm,
            cancel: labels.cancel,
            onConfirm: function (ctx) {
                ctx.close();
                mmmClearCart(link);
            }
        });
    });

    function mmmClearCart(link) {
        const msgBox = link.next('.mmm-clear-cart-message');
        mmmSetBusy(link, true);
        mmmShowInlineMessage(msgBox, 'Clearing...', 'ok');

        mmmPost('mmm_clear_cart', {})
            .done(function (response) {
                if (response && response.success) {
                    mmmSetBusy(link, false);
                    mmmShowInlineMessage(msgBox, (response.data && response.data.message) || 'Planner cleared.', 'ok');
                    mmmShopNewPlannerList();
                    mmmUpdateCartBadge();
                    $('.mmm-plan-item').slideUp(200, function () {
                        $(this).remove();
                        mmmUpdateSaveBar();
                    });
                    mmmRefreshPlannerNutrition();
                    return;
                }

                mmmSetBusy(link, false);
                mmmHandleAjaxError(response, { inlineEl: msgBox, fallbackMessage: 'Error while clearing the planner.' });
            })
            .fail(function (xhr) {
                mmmSetBusy(link, false);
                mmmHandleRequestFail(xhr, { inlineEl: msgBox, failMessage: 'Request failed.' });
            });
    }

    /* ==========================================================
       SUBSCRIBE WHILE SAVING THE PLAN

       A first-name and an e-mail field above the action row
       (render_plan_subscribe_offer() in the plugin), always visible while
       the offer is on. The name is never required. In "required" mode
       the Save button stays disabled until it holds a plausible address —
       and, where the notice is a checkbox, until that is ticked. In
       "optional" mode nothing is gated: an empty field means no
       subscription, and a half-filled one is answered by the server.
       ========================================================== */
    function mmmPlanSubscribeReady($box) {
        if (!$box || !$box.length || $box.data('subscribe-mode') !== 'required') {
            return true;
        }
        const field = $box.find('.mmm-plan-subscribe-email').get(0);
        const $agree = $box.find('.mmm-plan-subscribe-agree');
        const filled = !!field && field.value.trim() !== '' && field.checkValidity();
        return filled && (!$agree.length || $agree.is(':checked'));
    }

    function mmmUpdatePlanSubscribeGate() {
        const ready = mmmPlanSubscribeReady($('.mmm-plan-subscribe[data-subscribe-mode]'));
        $('.mmm-create-meal-plan-link')
            .toggleClass('mmm-is-disabled', !ready)
            .attr('aria-disabled', ready ? null : 'true');
    }

    $(document).on('input change', '.mmm-plan-subscribe-email, .mmm-plan-subscribe-agree', mmmUpdatePlanSubscribeGate);

    // Starts disabled when the page loads with a required, still empty field
    // — matches .mmm-create-meal-plan-link.mmm-is-disabled in style.css.
    mmmUpdatePlanSubscribeGate();

    /**
     * Hands an event to the site's Matomo (`_paq`).
     *
     * The plugin loads no tracker: without Matomo on the page the push lands
     * in an array nobody reads. With Matomo loaded, the returned promise
     * resolves when its request is out (trackEvent's callback, Matomo 4+),
     * at the latest after 600 ms, so a redirect can wait for it without
     * ever hanging on it.
     *
     * @param {?Object|Array} ev One event {category, action, name, value} or a list.
     * @return {jQuery.Promise}
     */
    function mmmTrackEvent(ev) {
        // Several events at once (a plan saved with a subscription).
        if (Array.isArray(ev)) {
            return $.when.apply($, ev.map(function (one) { return mmmTrackEvent(one); }));
        }

        const done = $.Deferred();

        if (!ev || !ev.category || !ev.action) {
            return done.resolve().promise();
        }

        const loaded = !!(window.Matomo || window.Piwik);
        const name = (ev.name === null || ev.name === undefined) ? undefined : String(ev.name);
        const value = (typeof ev.value === 'number') ? ev.value : undefined;

        window._paq = window._paq || [];
        window._paq.push(['trackEvent', ev.category, ev.action, name, value, undefined, function () {
            done.resolve();
        }]);

        window.setTimeout(done.resolve, loaded ? 600 : 0);

        return done.promise();
    }

    // An event a server redirect handed to this page (the confirmation
    // link); the key is taken off the address so a reload sends nothing.
    if (window.mixmymeals && mixmymeals.track) {
        mmmTrackEvent(mixmymeals.track);
        try {
            const url = new URL(window.location.href);
            if (url.searchParams.has('mmm_ev')) {
                url.searchParams.delete('mmm_ev');
                window.history.replaceState(window.history.state, '', url.toString());
            }
        } catch (err) {}
    }

    /* ==========================================================
       CREATE MEAL PLAN (Read directly from DOM)
       ========================================================== */
    // Delegated: the button stands in a part mmmSoftReloadPlanner() replaces
    // ([data-planner-part]); a handler bound to the element died with it.
    $(document).on('click', '.mmm-create-meal-plan-link', function (e) {
        e.preventDefault();

        if ($(this).hasClass('mmm-is-disabled')) {
            return;
        }

        const msgBox = $('.mmm-create-meal-plan-message');
        mmmShowInlineMessage(msgBox, '', '');

        const items = [];
        $('.mmm-plan-item').each(function () {
            const el = $(this);
            // Read the day from the item's current container, not from a
            // data-day attribute on the <li> (which is only present after a
            // drag). data-day-list is 0 for the unassigned list, 1–7 for days.
            const dayList = parseInt(el.closest('.mmm-plan-day-list').attr('data-day-list'), 10);
            items.push({
                recipe_id: el.data('recipe-id'),
                servings: el.find('.mmm-plan-item-servings').val(),
                type: el.find('.mmm-plan-item-type').val(),
                diet: el.find('.mmm-plan-item-diet').val() || '',
                eaters: mmmItemEaters(el).join(','),
                portions: JSON.stringify(mmmItemPortions(el)),
                note: el.find('.mmm-plan-item-note').val(),
                day: (dayList >= 1 && dayList <= 7) ? dayList : null
            });
        });

        // Subscribe-while-saving: whatever the field holds goes along; the
        // server decides what it means (empty in "optional" = no
        // subscription). Without a consent checkbox the notice is plain
        // text, and the server does not ask for a tick at all.
        let subscribe = null;
        const $sub = $('.mmm-plan-subscribe[data-subscribe-mode]');
        if ($sub.length) {
            const $agree = $sub.find('.mmm-plan-subscribe-agree');
            subscribe = {
                email: ($sub.find('.mmm-plan-subscribe-email').val() || '').trim(),
                name: ($sub.find('.mmm-plan-subscribe-name').val() || '').trim(),
                agree: (!$agree.length || $agree.is(':checked')) ? '1' : '0'
            };
        }

        const $create = $(this);
        mmmSetBusy($create, true);
        mmmShowInlineMessage(msgBox, 'Creating...', 'ok');

        const startDay = parseInt($('input[name="mmm-plan-startday"]:checked').val(), 10) || 0;

        const payload = { items: items, start_day: startDay };
        if (subscribe) {
            payload.subscribe = subscribe;
        }

        mmmPost('mmm_create_meal_plan', payload)
            .done(function (response) {
                if (response && response.success) {
                    mmmShowInlineMessage(msgBox, (response.data && response.data.message) || 'Meal Plan created!', 'ok');

                    // "My plans": a published plan is remembered in this
                    // browser (a draft cannot be opened by its maker).
                    if (response.data && response.data.post_status === 'publish') {
                        mmmRememberMyPlan(response.data.meal_plan_id);
                    }

                    // The site's Matomo, when the event is switched on (the
                    // server sends it only then); runs before the redirect,
                    // which would otherwise cut the request off.
                    const tracked = mmmTrackEvent(response.data && response.data.tracking);

                    if (response.data && response.data.redirect_url) {
                        // A moment longer when there is a subscribe notice to
                        // read — otherwise the redirect cuts it off unread.
                        const delay = (response.data && response.data.subscribed) ? 1400 : 0;
                        const shown = $.Deferred();
                        window.setTimeout(shown.resolve, delay);
                        $.when(shown, tracked).always(function () {
                            window.location.href = response.data.redirect_url;
                        });
                        return;
                    }

                    mmmSetBusy($create, false);
                    return;
                }

                // hier wollen wir praktisch NIE alert -> inline
                mmmSetBusy($create, false);
                mmmHandleAjaxError(response, { inlineEl: msgBox, fallbackMessage: 'Error while creating meal plan.' });
            })
            .fail(function (xhr) {
                // Every refusal from the handler arrives here, not in .done():
                // wp_send_json_error() answers with a 4xx status (missing
                // consent, invalid address, rate limit, expired session). The
                // button has to come back, or the visitor who just fixed the
                // one thing the message named cannot save at all.
                mmmSetBusy($create, false);
                mmmHandleRequestFail(xhr, { inlineEl: msgBox, failMessage: 'Request failed.' });
            });
    });

    /* ==========================================================
       UPDATE CART ITEM (silent)
       ========================================================== */
    $(document).on('change', '.mmm-cart-item input, .mmm-cart-item select', function () {
        const itemEl = $(this).closest('.mmm-cart-item');
        const index = itemEl.data('index');
        const servings = itemEl.find('.mmm-servings').val() || 1;
        const type = itemEl.find('.mmm-type').val() || '';
        const note = itemEl.find('.mmm-note').val() || '';
        const day = itemEl.find('.mmm-day').val() || null;

        mmmPost('mmm_update_cart_item', {
            index: index,
            servings: servings,
            type: type,
            note: note,
            day: day
        })
            .done(function (response) {
                if (!response || !response.success) {
                    // silent, aber im dev console sichtbar
                    console.warn('Update failed', response);
                }
            })
            .fail(function () {
                console.warn('Request failed (update_cart_item)');
            });
    });

    /* ==========================================================
       SHARE THE PLANNER
       ========================================================== */

    /**
     * Makes a link to what the planner holds right now.
     *
     * The server stores a copy under its own token rather than handing out
     * the cart's key, so the link says what was planned at that moment and
     * nothing the sharer does afterwards travels with it.
     */
    $(document).on('click', '.mmm-plan-share__button', function (e) {
        e.preventDefault();

        const $btn = $(this);
        const $msg = $btn.siblings('.mmm-plan-share__message');
        const labels = (window.mixmymeals && mixmymeals.planner_dialog && mixmymeals.planner_dialog.share) || {};

        mmmSetBusy($btn, true);
        $msg.text('');

        mmmPost('mmm_share_cart', {})
            .done(function (response) {
                if (!response || !response.success || !response.data.token) {
                    $msg.text(mmmMessageOf(response, labels.failed));
                    return;
                }

                const url = window.location.origin + window.location.pathname
                    + '?mmm_plan=' + encodeURIComponent(response.data.token);

                // The sheet the phone already has, where there is one; the
                // clipboard otherwise. Both end in the same place.
                if (navigator.share) {
                    navigator.share({ title: labels.title, text: labels.text, url: url })
                        .catch(function () { /* dismissed; nothing to report */ });
                    return;
                }

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(url).then(
                        function () { $msg.text(labels.copied || ''); },
                        function () { $msg.text(url); }
                    );
                    return;
                }

                $msg.text(url);
            })
            .fail(function (xhr) {
                $msg.text(mmmMessageOf(xhr && xhr.responseJSON, labels.failed));
            })
            .always(function () {
                mmmSetBusy($btn, false);
            });
    });

    /**
     * "Share" on a plan or a recipe: the phone's share sheet where there is
     * one, the clipboard otherwise — what the planner's own button does. The
     * address is read at the click, so a plan shares the servings the
     * reader set (the servings field rewrites it, data-servings-link).
     */
    $(document).on('click', '[data-share]', function (e) {
        e.preventDefault();

        const url = this.href;
        const title = this.getAttribute('data-share-title') || document.title;
        const labels = (window.mixmymeals && mixmymeals.planner_dialog && mixmymeals.planner_dialog.share) || {};

        if (navigator.share) {
            navigator.share({ title: title, url: url })
                .catch(function () { /* dismissed; nothing to report */ });
            return;
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(
                function () { mmmAnnounce(labels.copied || url); },
                function () { mmmAnnounce(url); }
            );
            return;
        }

        mmmAnnounce(url);
    });

    /** The server's own wording where there is one, ours otherwise. */
    function mmmMessageOf(response, fallback) {
        return (response && response.data && response.data.message) ? response.data.message : (fallback || '');
    }

    /**
     * Opening a shared link: asks first, because it replaces the planner.
     *
     * The token is taken out of the address once it has been dealt with, so a
     * reload does not ask again and the link does not sit in the bar as if it
     * were this visitor's own planner.
     */
    (function mmmMaybeLoadSharedPlanner() {
        const params = new URLSearchParams(window.location.search);
        const token = params.get('mmm_plan');
        if (!token || !$('.mmm-plan-builder').length) return;

        const labels = (window.mixmymeals && mixmymeals.planner_dialog && mixmymeals.planner_dialog.share) || {};
        const dialog = (window.mixmymeals && mixmymeals.load_into_cart_dialog) || {};

        const clean = function () {
            params.delete('mmm_plan');
            const rest = params.toString();
            window.history.replaceState({}, '', window.location.pathname + (rest ? '?' + rest : ''));
        };

        mmmOpenConfirmDialog({
            title: labels.ask_title,
            message: labels.ask,
            confirm: dialog.confirm,
            cancel: dialog.cancel,
            onConfirm: function (ctx) {
                mmmPost('mmm_load_shared_cart', { token: token })
                    .done(function (response) {
                        if (response && response.success) {
                            clean();
                            window.location.reload();
                            return;
                        }
                        mmmHandleAjaxError(response, { inlineEl: ctx.msgBox, fallbackMessage: labels.failed });
                    })
                    .fail(function (xhr) {
                        mmmHandleRequestFail(xhr, { inlineEl: ctx.msgBox, failMessage: labels.failed });
                    });
            },
            onCancel: clean
        });
    })();

    /* ==========================================================
       PLAN SERVINGS (plan page, ?mmm_persons_to_add)

       The field above a plan's shopping list adds the same number of
       people to every meal. The arithmetic stays on the server — packs
       and unit divisors are rounded once over the new total there, by
       the calculation every shopping list goes through — so this only
       asks, and swaps in what comes back: the field, the list, the
       address, the Bring! link and every action marked
       data-servings-link (the PDF), and the change appended to the hero's,
       each day's and each meal card's servings (.mmm-servings-delta,
       "+1"). Without JavaScript the − / + links do the same by
       reloading the page.
       ========================================================== */
    let mmmServingsRequest = null;

    $('[data-plan-shopping]').addClass('is-live');

    // The "+1" behind a number of servings; hidden while there is none.
    function mmmSetServingsDelta($scope, text) {
        $scope.find('.mmm-servings-delta').text(text || '').prop('hidden', !text);
    }

    function mmmRequestPlanServings($wrap, value, focusSelector) {
        const planId = $wrap.attr('data-plan-shopping');
        const $list = $wrap.find('[data-plan-shopping-list]');

        // Only the latest answer counts.
        if (mmmServingsRequest && mmmServingsRequest.abort) {
            mmmServingsRequest.abort();
        }

        $list.attr('aria-busy', 'true');

        mmmServingsRequest = mmmPost('mmm_plan_servings', {
            meal_plan_id: planId,
            persons_to_add: value || '',
            show_details: $wrap.attr('data-show-details') === '1' ? 1 : 0,
            sort_by_category: $wrap.attr('data-sort-by-category') === '1' ? 1 : 0,
            cart_url: $wrap.find('.mmm-plan-servings__planner-link').attr('data-redirect-url') || ''
        })
            .done(function (response) {
                if (!response || !response.success || !response.data) return;
                const data = response.data;

                $wrap.find('.mmm-plan-servings').replaceWith(data.control || '');
                $list.html(data.list || '');
                // The lines are new: their ticks have to be drawn again.
                mmmDecorateShoppingList();

                // Back where the reader was: the same control, or the
                // value when a step link has reached its end.
                if (focusSelector) {
                    let $focus = $wrap.find(focusSelector);
                    if (!$focus.length) $focus = $wrap.find('.mmm-plan-servings__value').first().attr('tabindex', '-1');
                    $focus.trigger('focus');
                }

                if (data.url && window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', data.url);
                }

                if (data.bring) {
                    $('a.mmm-plan-hero__action--bring, a.mmm-meal-plan-actions__item--bring').attr('href', data.bring);
                }

                $('.mmm-meal-plan-actions__item--load-into-cart[data-meal-plan-id="' + planId + '"]')
                    .attr('data-persons', data.value || '');

                // Actions whose address follows the number (the PDF, from
                // MixMyMeals Printer): set or drop the parameter.
                $('a[data-servings-link]').each(function () {
                    try {
                        const url = new URL(this.href, window.location.href);
                        if (data.value) {
                            url.searchParams.set(data.param, data.value);
                        } else {
                            url.searchParams.delete(data.param);
                        }
                        this.href = url.toString();
                    } catch (err) { /* leave an unparsable address alone */ }
                });

                mmmSetServingsDelta($('.mmm-plan-hero__meta .mmm-chip--servings'), data.plan_delta);

                const $rail = $('.mmm-plan-rail[data-meal-plan-id="' + planId + '"]');
                const days = data.days || {};
                $rail.find('[data-plan-servings-day]').each(function () {
                    mmmSetServingsDelta($(this), days[this.getAttribute('data-plan-servings-day')]);
                });

                const meals = data.meals || {};
                $rail.find('.mmm-recipe-card[data-meal-id]').each(function () {
                    const meal = meals[this.getAttribute('data-meal-id')];
                    if (!meal) return;
                    $(this).attr('href', meal.url);
                    mmmSetServingsDelta($(this).find('.mmm-chip--servings'), meal.delta);
                });
            })
            .always(function () {
                $list.removeAttr('aria-busy');
            });
    }

    /*
     * − and + count on from the field's own state rather than from the
     * link's address: three quick clicks must mean three people, not three
     * times the value the link held before the first answer arrived. Only
     * the difference is counted here; what it does to the amounts is the
     * server's answer.
     */
    /* ==========================================================
       PLAN PAGE: WHOSE NUTRITION

       A plan listing several people shows one person's figures, with a
       switch of links (?mmm_eater=p2) above them. The links work on their
       own; with the script the overview, and the per-weekday table and
       product comparison where the page has them, are swapped from the
       `mmm_plan_nutrition` answer, computed on the server like the page.
       ========================================================== */
    let mmmPlanNutritionRequest = null;

    $(document).on('click', '[data-plan-nutrition] a.mmm-eater-switch__item', function (e) {
        const $box = $(this).closest('[data-plan-nutrition]');
        const href = this.getAttribute('href') || '';

        e.preventDefault();

        if (mmmPlanNutritionRequest && mmmPlanNutritionRequest.abort) {
            mmmPlanNutritionRequest.abort();
        }

        $box.attr('aria-busy', 'true');

        mmmPlanNutritionRequest = mmmPost('mmm_plan_nutrition', {
            meal_plan_id: $box.attr('data-plan-nutrition'),
            eater: this.getAttribute('data-eater') || '',
            page_url: window.location.href.split('#')[0],
            notes: $box.attr('data-notes') || '1'
        })
            .done(function (response) {
                if (!response || !response.success || !response.data || !response.data.html) {
                    window.location.href = href;
                    return;
                }

                const parts = response.data.parts || {};
                $('[data-plan-eater-part]').each(function () {
                    const html = parts[this.getAttribute('data-plan-eater-part')];
                    if (typeof html === 'string') {
                        $(this).html(html);
                    }
                });

                // Footnotes the page prints further down ([mmm_nutrition_notes]).
                if (typeof response.data.notes === 'string') {
                    $('[data-nutri-notes]').replaceWith(response.data.notes);
                }

                const $new = $(response.data.html);
                $box.replaceWith($new);
                $new.find('.mmm-eater-switch__item.is-current').trigger('focus');

                if (window.history && window.history.replaceState && href) {
                    window.history.replaceState(null, '', href.split('#')[0]);
                }
            })
            .fail(function (xhr) {
                if (xhr && xhr.statusText === 'abort') return;
                window.location.href = href;
            })
            .always(function () {
                $box.removeAttr('aria-busy');
            });
    });

    $(document).on('click', '[data-plan-shopping] a.mmm-plan-servings__step', function (e) {
        e.preventDefault();
        const $link = $(this);
        const $ctrl = $link.closest('.mmm-plan-servings');
        const down = $link.hasClass('mmm-plan-servings__step--down');
        const base = parseInt($ctrl.attr('data-base'), 10) || 0;
        const min = parseInt($ctrl.attr('data-min'), 10) || 0;
        const max = parseInt($ctrl.attr('data-max'), 10) || 0;
        const offset = Math.max(min, Math.min(max, (parseInt($ctrl.attr('data-offset'), 10) || 0) + (down ? -1 : 1)));

        $ctrl.attr('data-offset', offset);
        $ctrl.find('.mmm-plan-servings__value').text(
            base > 0
                ? String(base + offset)
                : (offset > 0 ? '+' + offset : (offset < 0 ? '−' + (-offset) : '±0'))
        );

        mmmRequestPlanServings(
            $link.closest('[data-plan-shopping]'),
            offset ? String(offset) : '',
            down ? 'a.mmm-plan-servings__step--down' : 'a.mmm-plan-servings__step--up'
        );
    });

    /* ==========================================================
       LOAD PLAN INTO CART
       ========================================================== */
    $(document).on('click', '.mmm-meal-plan-actions__item--load-into-cart', function (e) {
        e.preventDefault();

        const btn = $(this);
        const mealPlanId = btn.data('meal-plan-id');
        // The servings field's link has nowhere else to go: without an
        // address of its own it leads to the header's planner link.
        // Off the planner page a loaded plan showed as nothing but a
        // changed number in the header. Wherever the button stands, it
        // leads to the planner: its own address, else the header's link.
        let redirectUrl = btn.attr('data-redirect-url') || '';
        if (!redirectUrl && !$('.mmm-plan-builder').length) {
            redirectUrl = $('.mmm-cart-badge').first().closest('a').attr('href') || '';
        }
        // Read fresh, not through .data(): the servings field rewrites it.
        const persons = btn.attr('data-persons') || '';
        const labels = mixmymeals.load_into_cart_dialog || {};

        mmmOpenConfirmDialog({
            title: labels.title,
            message: labels.message,
            confirm: labels.confirm,
            cancel: labels.cancel,
            onConfirm: function (ctx) {
                mmmPost('mmm_load_plan_into_cart', { meal_plan_id: mealPlanId, persons_to_add: persons })
                    .done(function (response) {
                        if (response && response.success) {
                            mmmShopNewPlannerList();
                            mmmUpdateCartBadge();
                            ctx.close();
                            if (redirectUrl) {
                                window.location.href = redirectUrl;
                                return;
                            }
                            // On the planner itself the plan has to appear;
                            // the badge alone would say it worked while the
                            // page still showed the empty state.
                            if ($('.mmm-plan-builder').length) {
                                mmmSoftReloadPlanner();
                            }
                            return;
                        }
                        mmmHandleAjaxError(response, { inlineEl: ctx.msgBox, fallbackMessage: 'Error loading plan into the planner.' });
                    })
                    .fail(function (xhr) {
                        mmmHandleRequestFail(xhr, { inlineEl: ctx.msgBox, failMessage: 'Request failed.' });
                    });
            }
        });
    });

    /* ==========================================================
       HELPER FUNCTIONS
       ========================================================== */
    function mmmSavePlanChange(change) {
        const payload = { index: change.index };
        payload[change.field] = change.value;

        return mmmPost('mmm_update_cart_item', payload)
            .done(function (response) {
                if (!response || !response.success) {
                    console.warn('Failed to save cart change', response);
                    return;
                }

                // The servings never fall below what the eaters eat; the
                // server raised them where needed and says whether more is
                // planned than eaten. Both are taken as they come.
                const data = response.data || {};
                const item = $('.mmm-plan-item[data-index="' + change.index + '"]');
                if (data.item && typeof data.min_servings === 'number') {
                    item.find('.mmm-plan-item-servings')
                        .attr('min', data.min_servings)
                        .val(data.item.servings);
                }
                if (typeof data.surplus === 'string') {
                    item.find('[data-servings-surplus]').text(data.surplus).prop('hidden', !data.surplus);
                }
            })
            .fail(function () {
                console.warn('Request failed while saving cart change');
            });
    }

    function mmmUpdateCartBadge() {

        const badges = $('.mmm-cart-badge');
        if (!badges.length) return;

        // HARD RESET
        badges.text('…');

        mmmPost('mmm_get_cart_count', {})
            .done(function (response) {
                if (!response || !response.success) return;

                const count = response.data.count;

                badges.each(function () {
                    const badge = $(this);
                    const singular = badge.data('label-singular') || '';
                    const plural = badge.data('label-plural') || '';
                    badge.text(count + (count === 1 ? singular : plural));
                });

                // One class for "there is something in the planner", so a
                // theme's bottom bar (speisengeplant.de: the Elementor footer)
                // can appear and disappear in CSS. Every .mmm-cart-badge on
                // the page is filled above, wherever it stands.
                $('body').toggleClass('mmm-cart-empty', count === 0);
            })
            .fail(function () {
                // optional
            });
    }

    /* ==========================================================
   MEAL NUTRITION CALCULATOR
   ========================================================== */

    function mmmMealCalcJson(text) {
        try {
            return JSON.parse(text || '{}') || {};
        } catch (err) {
            return {};
        }
    }

    function mmmMealCalcNumber(value, digits, lang) {
        try {
            return value.toLocaleString(lang, { minimumFractionDigits: digits, maximumFractionDigits: digits });
        } catch (err) {
            return value.toFixed(digits);
        }
    }

    // The serving column of the meal's nutrition table: figures per gram
    // from the server (plus the differences of the products chosen below,
    // also per gram from the server) times the grams in the field. At the
    // serving and with the recipe's products the table is put back exactly
    // as the server printed it, so it never differs from the plain table
    // by a rounding.
    function mmmMealCalcUpdate(container, grams) {
        const lang = document.documentElement.lang || undefined;
        const words = mmmMealCalcJson(container.dataset.figures);
        const perGram = mmmMealCalcJson(container.dataset.perGram);
        const initial = parseFloat(container.dataset.initial) || 0;
        let changed = false;

        container.querySelectorAll('.mmmm-meal-nutrition-calculator-product-select').forEach(function (select) {
            const option = select.options[select.selectedIndex];
            const item = select.closest('.mmmm-meal-nutrition-calculator-products-item');
            const chosen = !!(option && option.value);
            if (item) item.classList.toggle('is-changed', chosen);
            if (!chosen) return;
            changed = true;
            const delta = mmmMealCalcJson(option.dataset.perGram);
            Object.keys(delta).forEach(function (key) {
                perGram[key] = (perGram[key] || 0) + delta[key];
            });
        });

        const live = changed || grams !== initial;

        let heading = container.dataset.heading || '{grams}';
        heading = heading.replace('{grams}', !(grams > 0) ? '–' : grams >= 1000
            ? mmmMealCalcNumber(grams / 1000, grams % 1000 ? 1 : 0, lang) + '\u00a0kg'
            : mmmMealCalcNumber(grams, 0, lang) + '\u00a0g');

        container.querySelectorAll('[data-live-heading]').forEach(function (th) {
            if (th.mmmOriginal === undefined) {
                th.mmmOriginal = th.innerHTML;
                // The footnote marks the column carried ("²,³") stay on it.
                const marks = th.textContent.trim().match(/[\u2070\u00b9\u00b2\u00b3\u2074-\u2079,\s]+$/);
                th.mmmMarks = marks ? marks[0].trim() : '';
            }
            if (live) {
                th.textContent = heading + th.mmmMarks;
            } else {
                th.innerHTML = th.mmmOriginal;
            }
            th.classList.toggle('is-live', live);
            th.classList.toggle('is-changed', changed);
        });

        container.querySelectorAll('[data-live-figure]').forEach(function (cell) {
            if (cell.mmmOriginal === undefined) {
                cell.mmmOriginal = cell.innerHTML;
                cell.mmmOriginalLabel = cell.dataset.label || '';
            }
            cell.classList.toggle('is-live', live);
            cell.classList.toggle('is-changed', changed);
            if (!live) {
                cell.innerHTML = cell.mmmOriginal;
                cell.dataset.label = cell.mmmOriginalLabel;
                return;
            }
            cell.dataset.label = heading;
            const key = cell.dataset.liveFigure;
            const word = words[key];
            if (!word || typeof perGram[key] !== 'number' || !(grams > 0)) {
                cell.textContent = '–';
                return;
            }
            cell.textContent = mmmMealCalcNumber(Math.max(0, perGram[key] * grams), word[2], lang) + '\u00a0' + word[1];
        });

        // The reference-intake column: the same share of the same figure.
        container.querySelectorAll('[data-live-share]').forEach(function (cell) {
            if (cell.mmmOriginal === undefined) cell.mmmOriginal = cell.innerHTML;
            cell.classList.toggle('is-live', live);
            const key = cell.dataset.liveShare;
            const word = words[key];
            if (!live || !word || !(word[3] > 0) || typeof perGram[key] !== 'number' || !(grams > 0)) {
                cell.innerHTML = live ? '–' : cell.mmmOriginal;
                return;
            }
            const percent = Math.round(Math.max(0, perGram[key] * grams) / word[3] * 100);
            cell.textContent = String(word[4]).replace('{percent}', percent + ' %');
        });

        const note = container.querySelector('.mmmm-meal-nutrition-calculator-choice-note');
        if (note) note.hidden = !changed;

        const reset = container.querySelector('.mmmm-meal-nutrition-calculator-reset');
        if (reset) reset.hidden = !live;
    }

    // Filled on the server; redraw only if the browser kept a different
    // amount or product (back button, form restore).
    document.querySelectorAll('.mmmm-meal-nutrition-calculator').forEach(function (container) {
        const input = container.querySelector('.mmmm-meal-nutrition-calculator-grams');
        const grams = input ? parseFloat(input.value) || 0 : 0;
        mmmMealCalcUpdate(container, grams);
    });

    // Back to the table as printed: one serving, the recipe's products.
    document.addEventListener('click', function (e) {
        const button = e.target.closest ? e.target.closest('.mmmm-meal-nutrition-calculator-reset') : null;
        if (!button) return;
        const container = button.closest('.mmmm-meal-nutrition-calculator');
        if (!container) return;
        const initial = parseFloat(container.dataset.initial) || 0;
        container.querySelectorAll('.mmmm-meal-nutrition-calculator-grams, .mmmm-meal-nutrition-calculator-grams-slider').forEach(function (field) {
            field.value = initial;
        });
        container.querySelectorAll('.mmmm-meal-nutrition-calculator-product-select').forEach(function (select) {
            select.selectedIndex = 0;
        });
        mmmMealCalcUpdate(container, initial);
        const input = container.querySelector('.mmmm-meal-nutrition-calculator-grams');
        if (input) input.focus();
    });

    document.addEventListener('change', function (e) {
        if (!e.target.classList || !e.target.classList.contains('mmmm-meal-nutrition-calculator-product-select')) return;
        const container = e.target.closest('.mmmm-meal-nutrition-calculator');
        if (!container) return;
        const input = container.querySelector('.mmmm-meal-nutrition-calculator-grams');
        mmmMealCalcUpdate(container, input ? parseFloat(input.value) || 0 : 0);
    });

    document.addEventListener("input", function (e) {

        if (e.target.classList.contains("mmmm-meal-nutrition-calculator-grams")) {
            const container = e.target.closest(".mmmm-meal-nutrition-calculator");
            if (!container) return;

            const grams = parseFloat(e.target.value) || 0;

            const slider = container.querySelector(".mmmm-meal-nutrition-calculator-grams-slider");
            if (slider) slider.value = grams;

            mmmMealCalcUpdate(container, grams);
        }

        if (e.target.classList.contains("mmmm-meal-nutrition-calculator-grams-slider")) {
            const container = e.target.closest(".mmmm-meal-nutrition-calculator");
            if (!container) return;

            const grams = parseFloat(e.target.value) || 0;

            const input = container.querySelector(".mmmm-meal-nutrition-calculator-grams");
            if (input) input.value = grams;

            mmmMealCalcUpdate(container, grams);
        }
    });

    /* ==========================================================
       MEAL PLAN SUBSCRIBE
       ========================================================== */
    $(document).on('submit', '.mmm-subscribe-form', function (e) {
        e.preventDefault();

        const $form = $(this);
        const $msg = $form.find('.mmm-subscribe-message');
        const $btn = $form.find('.mmm-subscribe-submit');

        if (!$form.find('.mmm-subscribe-agree').is(':checked')) {
            return;
        }

        $btn.prop('disabled', true);

        mmmPost('mmm_subscribe', {
            nonce: $btn.data('nonce'),
            plan_id: $form.data('plan-id'),
            email: $form.find('.mmm-subscribe-email').val(),
            name: $form.find('.mmm-subscribe-name').val(),
            start: $form.find('.mmm-subscribe-start').val() || '',
            agree: '1'
        })
            .done(function (response) {
                if (response && response.success) {
                    const tracked = mmmTrackEvent(response.data && response.data.tracking);
                    if (response.data && response.data.redirect) {
                        tracked.always(function () {
                            window.location.assign(response.data.redirect);
                        });
                        return;
                    }
                    mmmShowInlineMessage($msg, (response.data && response.data.message) || '', 'ok');
                    const el = $form.get(0);
                    if (el) el.reset();
                    return;
                }
                mmmHandleAjaxError(response, { inlineEl: $msg, fallbackMessage: 'Could not subscribe.' });
            })
            .fail(function (xhr) {
                mmmHandleRequestFail(xhr, { inlineEl: $msg, failMessage: 'Request failed.' });
            })
            .always(function () {
                $btn.prop('disabled', false);
            });
    });


    /* ==========================================================
       ONE START DAY
       ========================================================== */

    /* The select stands for the seven radios: it checks the one it names,
       which is what the plan reads when it is saved. Remembered for the
       session, because the planner is redrawn after every addition. */
    function mmmStartDayStore(value) {
        try {
            if (typeof value === 'undefined') return parseInt(window.sessionStorage.getItem('mmm_startday'), 10) || 0;
            window.sessionStorage.setItem('mmm_startday', String(value));
        } catch (e) { /* private mode: the choice lasts until the next redraw */ }
        return value || 0;
    }

    function mmmSetStartDay(start) {
        const $radios = $('input[name="mmm-plan-startday"]');
        $radios.prop('checked', false);
        if (start) $radios.filter('[value="' + start + '"]').prop('checked', true);
        $('[data-plan-startday]').val(String(start || 0));
        mmmApplyStartDay(start || 0);
    }

    $(document).on('change', '[data-plan-startday]', function () {
        const start = parseInt(this.value, 10) || 0;
        mmmStartDayStore(start);
        mmmSetStartDay(start);
    });

    $(document).on('mmm:planner-refreshed', function () {
        mmmSetStartDay(mmmStartDayStore());
    });

    if ($('[data-plan-startday]').length && mmmStartDayStore()) {
        mmmSetStartDay(mmmStartDayStore());
    }

    /* ==========================================================
       RECIPE PICKER ("+ Rezept" on a day of the planner)
       ========================================================== */

    /**
     * A day of the planner could only be filled from somewhere else: leave
     * the planner, find a recipe, plan it, come back. The picker brings the
     * search to the day — a sheet with the newest recipes and one field for
     * titles and ingredients; a tap plans the recipe for that day.
     */
    let mmmPickerRequest = null;
    let mmmPickerTimer = null;

    function mmmClosePicker() {
        $(document).off('keydown.mmmPicker');
        clearTimeout(mmmPickerTimer);
        $('.mmm-picker-backdrop').remove();
        $('body').removeClass('mmm-sheet-open');
    }

    function mmmOpenPicker(day, dayLabel, $origin) {
        const cfg = (mixmymeals.planner_dialog || {});
        const labels = cfg.picker || {};

        mmmClosePicker();

        const backdrop = $(
            '<div class="mmm-day-sheet-backdrop mmm-picker-backdrop">' +
                '<div class="mmm-day-sheet mmm-picker" role="dialog" aria-modal="true" aria-labelledby="mmm-picker-title">' +
                    '<div class="mmm-picker__head">' +
                        '<h3 class="mmm-day-sheet__title" id="mmm-picker-title"></h3>' +
                        '<button type="button" class="mmm-picker__close">&times;</button>' +
                    '</div>' +
                    '<input type="search" class="mmm-picker__search" autocomplete="off" enterkeyhint="search">' +
                    '<p class="mmm-picker__hint"></p>' +
                    '<ul class="mmm-picker__list" aria-live="polite"></ul>' +
                    '<div class="mmm-msg mmm-picker__msg"></div>' +
                '</div>' +
            '</div>'
        );

        backdrop.find('.mmm-day-sheet__title').text(mmmFormat(labels.title, dayLabel));
        backdrop.find('.mmm-picker__close').attr('aria-label', labels.close || '');
        backdrop.find('.mmm-picker__search')
            .attr('placeholder', labels.placeholder || '')
            .attr('aria-label', labels.placeholder || '');

        const $list = backdrop.find('.mmm-picker__list');
        const $hint = backdrop.find('.mmm-picker__hint');
        const $msg = backdrop.find('.mmm-picker__msg');

        function close() {
            mmmClosePicker();
            if ($origin && $origin.length) $origin.trigger('focus');
        }

        function draw(recipes, term) {
            $list.empty();
            $hint.text(term ? '' : (labels.newest || '')).prop('hidden', !!term);

            if (!recipes.length) {
                $('<li class="mmm-picker__empty"></li>').text(labels.empty || '').appendTo($list);
                return;
            }

            recipes.forEach(function (r) {
                const btn = $('<button type="button" class="mmm-picker__item"></button>')
                    .attr('data-recipe-id', r.id)
                    .attr('data-servings', r.servings)
                    .attr('data-title', r.title);

                if (r.thumb) {
                    $('<img class="mmm-picker__thumb" alt="" loading="lazy" width="56" height="56">').attr('src', r.thumb).appendTo(btn);
                } else {
                    $('<span class="mmm-picker__thumb mmm-picker__thumb--none" aria-hidden="true"></span>').appendTo(btn);
                }

                const text = $('<span class="mmm-picker__text"></span>').appendTo(btn);
                $('<span class="mmm-picker__name"></span>').text(r.title).appendTo(text);
                if (r.time > 0) {
                    $('<span class="mmm-picker__meta"></span>').text(mmmFormat(labels.minutes, String(r.time))).appendTo(text);
                }
                $('<span class="mmm-picker__plus" aria-hidden="true">+</span>').appendTo(btn);

                $('<li></li>').append(btn).appendTo($list);
            });
        }

        function load(term) {
            if (mmmPickerRequest && mmmPickerRequest.abort) mmmPickerRequest.abort();
            $list.attr('aria-busy', 'true');

            mmmPickerRequest = mmmPost('mmm_recipe_picker', { term: term || '' })
                .done(function (response) {
                    if (response && response.success && response.data) {
                        draw(response.data.recipes || [], response.data.term || '');
                        return;
                    }
                    mmmHandleAjaxError(response, { inlineEl: $msg, fallbackMessage: 'Error.' });
                })
                .fail(function (xhr) {
                    if (xhr && xhr.statusText === 'abort') return;
                    mmmHandleRequestFail(xhr, { inlineEl: $msg, failMessage: 'Request failed.' });
                })
                .always(function () { $list.removeAttr('aria-busy'); });
        }

        $('body').append(backdrop).addClass('mmm-sheet-open');
        window.requestAnimationFrame(function () { backdrop.addClass('is-open'); });
        load('');

        // Into the dialog: the search field where a keyboard is at hand; on
        // a touch screen that would raise the keyboard over the list, so
        // the close button takes the focus there.
        const fine = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        backdrop.find(fine ? '.mmm-picker__search' : '.mmm-picker__close').trigger('focus');

        backdrop.on('input', '.mmm-picker__search', function () {
            const term = String(this.value || '').trim();
            clearTimeout(mmmPickerTimer);
            mmmPickerTimer = setTimeout(function () { load(term.length >= 2 ? term : ''); }, 300);
        });

        backdrop.on('click', function (ev) { if (ev.target === backdrop[0]) close(); });
        backdrop.on('click', '.mmm-picker__close', close);
        $(document).on('keydown.mmmPicker', function (ev) {
            if (ev.key === 'Escape') close();
            mmmTrapFocus(backdrop.find('.mmm-picker'), ev);
        });

        backdrop.on('click', '.mmm-picker__item', function () {
            const $btn = $(this);
            const title = $btn.attr('data-title') || '';
            const plannerServings = parseFloat($('.mmm-plan-builder').attr('data-default-servings')) || 0;

            backdrop.find('.mmm-picker__item').prop('disabled', true);
            $btn.addClass('is-busy');

            mmmPost('mmm_add_to_cart', {
                recipe_id: $btn.attr('data-recipe-id'),
                servings: plannerServings > 0 ? plannerServings : (parseInt($btn.attr('data-servings'), 10) || 1),
                day: day || null,
                source: 'picker'
            })
                .done(function (response) {
                    if (response && response.success) {
                        mmmTrackEvent(response.data && response.data.tracking);
                        mmmAnnounce(mmmAddedText(title, String(day || ''), ''));
                        mmmClosePicker();
                        // The button that opened the picker is redrawn with
                        // the day; the focus goes to its successor.
                        mmmAfterRefresh = { focus: '.mmm-plan-day-add[data-day="' + (parseInt(day, 10) || 0) + '"]' };
                        $(document).trigger('mmm:plan-changed', [{ day: day }]);
                        return;
                    }
                    backdrop.find('.mmm-picker__item').prop('disabled', false);
                    $btn.removeClass('is-busy');
                    mmmHandleAjaxError(response, { inlineEl: $msg, fallbackMessage: 'Error.' });
                })
                .fail(function (xhr) {
                    backdrop.find('.mmm-picker__item').prop('disabled', false);
                    $btn.removeClass('is-busy');
                    mmmHandleRequestFail(xhr, { inlineEl: $msg, failMessage: 'Request failed.' });
                });
        });
    }

    $(document).on('click', '.mmm-plan-day-add', function (e) {
        e.preventDefault();
        const $btn = $(this);
        mmmOpenPicker(parseInt($btn.attr('data-day'), 10) || 0, $btn.attr('data-day-label') || '', $btn);
    });

    /* ==========================================================
       PLAN START (the question that leads to a suggested plan)
       ========================================================== */

    $(document).on('click', '[data-plan-start] [data-step]', function () {
        const $input = $(this).closest('[data-plan-start]').find('.mmm-plan-start__people');
        const min = parseInt($input.attr('min'), 10) || 1;
        const max = parseInt($input.attr('max'), 10) || 12;
        const next = (parseInt($input.val(), 10) || min) + (parseInt($(this).attr('data-step'), 10) || 0);
        $input.val(Math.max(min, Math.min(max, next)));
    });

    $(document).on('submit', '[data-plan-start]', function (e) {
        e.preventDefault();

        const $form = $(this);
        const $submit = $form.find('.mmm-plan-start__submit');
        const $msg = $form.find('.mmm-plan-start__msg');
        const labels = (mixmymeals.planner_dialog && mixmymeals.planner_dialog.start) || {};
        const plannerHref = $('.mmm-cart-badge').closest('a').attr('href') || $form.attr('data-planner-url') || '';

        const data = {
            people: parseInt($form.find('.mmm-plan-start__people').val(), 10) || 2,
            days: parseInt($form.find('input[name="days"]:checked').val(), 10) || 5,
            diets: $form.find('input[name="diets[]"]:checked').map(function () { return this.value; }).get(),
            categories: $form.attr('data-categories') || ''
        };

        function send(ctx) {
            mmmSetBusy($submit, true);
            mmmShowInlineMessage($msg, labels.working || '', 'ok');

            mmmPost('mmm_suggest_plan', data)
                .done(function (response) {
                    if (response && response.success) {
                        if (ctx && ctx.close) ctx.close();
                        mmmShopNewPlannerList();
                        mmmUpdateCartBadge();
                        // The suggestion runs from today on; so does the week it is shown as.
                        mmmStartDayStore(((new Date()).getDay() + 6) % 7 + 1);
                        if (plannerHref && !$('.mmm-plan-builder').length) {
                            window.location.href = plannerHref;
                            return;
                        }
                        mmmSetBusy($submit, false);
                        mmmShowInlineMessage($msg, (response.data && response.data.message) || '', 'ok');
                        mmmAnnounce((response.data && response.data.message) || '');
                        // The week stands below the form: bring it into view.
                        mmmAfterRefresh = { scroll: true };
                        $(document).trigger('mmm:plan-changed', [{}]);
                        return;
                    }
                    if (ctx && ctx.close) ctx.close();
                    mmmSetBusy($submit, false);
                    mmmHandleAjaxError(response, { inlineEl: $msg, fallbackMessage: 'Error.' });
                })
                .fail(function (xhr) {
                    if (ctx && ctx.close) ctx.close();
                    mmmSetBusy($submit, false);
                    mmmHandleRequestFail(xhr, { inlineEl: $msg, failMessage: 'Request failed.' });
                });
        }

        // Something to lose: ask first. An empty planner is simply filled.
        const planned = parseInt($('.mmm-cart-badge').first().attr('data-count') || $('.mmm-cart-badge').first().text(), 10) || 0;

        if (planned > 0) {
            mmmOpenConfirmDialog({
                title: labels.replace_title,
                message: labels.replace,
                confirm: labels.confirm,
                cancel: (mixmymeals.load_into_cart_dialog || {}).cancel,
                onConfirm: send
            });
            return;
        }

        send(null);
    });

    /* ==========================================================
       MINI PLAN (the week at a glance)
       ========================================================== */

    /**
     * Fills every [data-mini-plan] on the page: seven short lines from today
     * on, what is cooked when. The theme decides where it stands (a side
     * column at a desk); it is drawn from the same cart as the planner and
     * redrawn whenever a recipe is planned on this page.
     */
    function mmmRefreshMiniPlan() {
        const $boxes = $('[data-mini-plan]');
        if (!$boxes.length) return;

        const labels = (mixmymeals.planner_dialog && mixmymeals.planner_dialog.mini) || {};
        const plannerHref = $('.mmm-cart-badge').closest('a').attr('href') || '';

        mmmPost('mmm_mini_plan', {}).done(function (response) {
            if (!response || !response.success || !response.data) return;

            const plan = response.data;

            $boxes.each(function () {
                const $box = $(this).empty();

                // Built and escaped by the plugin, through the theme's
                // heading filter — empty where the theme names the box itself.
                if (plan.heading) $box.append(plan.heading);

                if (!plan.count) {
                    $('<p class="mmm-mini-plan__empty"></p>').text(labels.empty || '').appendTo($box);
                    $box.addClass('is-empty');
                    return;
                }

                $box.removeClass('is-empty');
                const $list = $('<ol class="mmm-mini-plan__days"></ol>').appendTo($box);

                const line = function (label, items, today) {
                    const $li = $('<li class="mmm-mini-plan__day"></li>').toggleClass('is-today', !!today).toggleClass('is-free', !items.length);
                    const $label = $('<span class="mmm-mini-plan__label"></span>').text(String(label).slice(0, 2)).attr('title', label);
                    $li.append($label);
                    const $items = $('<span class="mmm-mini-plan__items"></span>').appendTo($li);
                    if (!items.length) {
                        $items.text('–');
                    }
                    items.forEach(function (item) {
                        (item.url
                            ? $('<a class="mmm-mini-plan__item"></a>').attr('href', item.url)
                            : $('<span class="mmm-mini-plan__item"></span>')
                        ).text(item.title).appendTo($items);
                    });
                    $list.append($li);
                };

                (plan.days || []).forEach(function (day) { line(day.label, day.items || [], day.today); });

                if ((plan.unassigned || []).length) {
                    line(labels.unassigned || '?', plan.unassigned, false);
                    $list.children().last().addClass('is-unassigned').find('.mmm-mini-plan__label').text('?');
                }

                if (plannerHref) {
                    $('<a class="mmm-mini-plan__open"></a>').attr('href', plannerHref).text(labels.open || '').appendTo($box);
                }
            });
        });
    }

    mmmRefreshMiniPlan();
    $(document).on('mmm:plan-changed', mmmRefreshMiniPlan);

    /* ==========================================================
       SHOPPING LIST: tick off
       ========================================================== */

    /**
     * The shopping list was a text: nothing on it could be marked. In a shop
     * that means keeping in your head what is already in the trolley. Inside
     * [data-shopping-check] every line gets a box to tick.
     *
     * The state lives in this browser only (localStorage). It is nobody's
     * business but the shopper's and needs no account.
     *
     * Each list keeps its own marks. They used to be one set for every list
     * on the site, keyed by nothing but the ingredient's name: onions ticked
     * off in the planner were ticked off on every plan page too. A list is
     * the planner's (planner page and shopping-list page are the same list),
     * a saved plan's by its number, or whatever the theme names in
     * data-shopping-check="…"; anything else is told apart by its address.
     * Within a list a line is still what it names, so changing the servings
     * keeps what was ticked.
     */
    const MMM_SHOP_KEY = 'mmm_shopping_marks_v2';
    const MMM_SHOP_KEY_OLD = 'mmm_shopping_marks_v1';
    // Plans somebody looked at once must not pile up for ever.
    const MMM_SHOP_LISTS_MAX = 20;

    function mmmShopLoad() {
        try {
            const raw = window.localStorage.getItem(MMM_SHOP_KEY);
            if (raw) {
                const parsed = JSON.parse(raw);
                return (parsed && typeof parsed === 'object') ? parsed : {};
            }
            // Marks from before the lists were told apart were, in practice,
            // the planner's: that is where they go.
            const old = JSON.parse(window.localStorage.getItem(MMM_SHOP_KEY_OLD) || 'null');
            if (old && typeof old === 'object' && Object.keys(old).length) {
                return { planner: { t: Date.now(), m: old } };
            }
        } catch (e) { /* storage blocked or unreadable: start empty */ }
        return {};
    }

    let mmmShopState = mmmShopLoad();

    function mmmShopSave() {
        // Lists without a mark are dropped, the oldest beyond the limit too.
        const names = Object.keys(mmmShopState).filter(function (name) {
            const list = mmmShopState[name];
            if (!list || !list.m || !Object.keys(list.m).length) {
                delete mmmShopState[name];
                return false;
            }
            return true;
        });

        names.sort(function (x, y) { return (mmmShopState[y].t || 0) - (mmmShopState[x].t || 0); });
        names.slice(MMM_SHOP_LISTS_MAX).forEach(function (name) { delete mmmShopState[name]; });

        try {
            window.localStorage.setItem(MMM_SHOP_KEY, JSON.stringify(mmmShopState));
        } catch (e) { /* storage blocked: marks last until the page is left */ }
    }

    // Which list a [data-shopping-check] holds.
    function mmmShopListName($scope) {
        const named = ($scope.attr('data-shopping-check') || '').trim();
        if (named) return named;
        if ($scope.find('[data-planner-shopping]').length || $scope.is('[data-planner-shopping]')) return 'planner';
        const plan = $scope.find('[data-plan-shopping]').first().attr('data-plan-shopping')
            || $scope.closest('[data-plan-shopping]').attr('data-plan-shopping');
        if (plan) return 'plan:' + plan;
        return 'page:' + window.location.pathname;
    }

    function mmmShopListMarks(name) {
        return (mmmShopState[name] && mmmShopState[name].m) || {};
    }

    // A line is ticked or it is not. Until 4.1.2 there was a second mark,
    // "have it"; one still in the storage counts as no mark.
    function mmmShopIsDone(name, key) {
        return mmmShopListMarks(name)[key] === 'done';
    }

    function mmmShopSetMark(name, key, mark) {
        if (!mmmShopState[name]) mmmShopState[name] = { t: 0, m: {} };
        const list = mmmShopState[name];
        if (mark) {
            list.m[key] = mark;
        } else {
            delete list.m[key];
        }
        list.t = Date.now();
        mmmShopSave();
    }

    /**
     * A new week in the planner: what was bought for the last one is not in
     * the trolley for this one.
     */
    function mmmShopNewPlannerList() {
        delete mmmShopState.planner;
        mmmShopSave();
        mmmDecorateShoppingList();
    }

    function mmmShopLineKey(li) {
        return $(li).find('.mmm-shopping-item-name').first().text().trim() + '|'
            + $(li).find('.mmm-shopping-item-diet').first().text().trim();
    }

    function mmmShopSummary($scope) {
        const labels = mixmymeals.shopping_check || {};
        const $items = $scope.find('.mmm-shopping-item');
        const total = $items.length;
        const done = $items.filter('.is-done').length;
        const open = total - done;

        let $bar = $scope.find('.mmm-shop-bar');
        if (!$bar.length) {
            $bar = $(
                '<div class="mmm-shop-bar">' +
                    '<div class="mmm-shop-bar__text" role="status" aria-live="polite"></div>' +
                    '<div class="mmm-shop-bar__track" aria-hidden="true"><span class="mmm-shop-bar__fill"></span></div>' +
                    '<button type="button" class="mmm-shop-bar__reset"></button>' +
                '</div>'
            );
            $bar.find('.mmm-shop-bar__reset').text(labels.reset || '');
            $scope.find('.mmm-simple-shopping-list, .mmm-shopping-list').first().before($bar);
        }

        $bar.find('.mmm-shop-bar__text').text(
            open === 0 && total > 0
                ? (labels.all_done || '')
                : mmmFormat(labels.progress, String(open), String(total))
        );
        $bar.find('.mmm-shop-bar__fill').css('width', total ? Math.round(((total - open) / total) * 100) + '%' : '0');
        $bar.find('.mmm-shop-bar__reset').prop('hidden', done === 0);
        $scope.toggleClass('is-complete', open === 0 && total > 0);
    }

    function mmmDecorateShoppingList() {
        const labels = mixmymeals.shopping_check || {};

        $('[data-shopping-check]').each(function () {
            const $scope = $(this);
            const list = mmmShopListName($scope);

            $scope.find('.mmm-shopping-item').each(function () {
                const $li = $(this);
                const key = mmmShopLineKey(this);
                const done = mmmShopIsDone(list, key);

                if (!$li.children('.mmm-shop-check').length) {
                    const name = $li.find('.mmm-shopping-item-name').first().text().trim();
                    const $check = $('<button type="button" class="mmm-shop-check" role="checkbox"></button>')
                        .attr('aria-label', mmmFormat(labels.tick, name));
                    $li.prepend($check);
                }

                $li.toggleClass('is-done', done);
                $li.children('.mmm-shop-check').attr('aria-checked', done ? 'true' : 'false');
            });

            mmmShopSummary($scope);
        });
    }

    $(document).on('click', '[data-shopping-check] .mmm-shop-check', function () {
        const $li = $(this).closest('.mmm-shopping-item');
        const name = mmmShopListName($li.closest('[data-shopping-check]'));
        const key = mmmShopLineKey($li[0]);
        mmmShopSetMark(name, key, mmmShopIsDone(name, key) ? '' : 'done');
        mmmDecorateShoppingList();
    });

    // "Start over" clears the list it stands on, not every list.
    $(document).on('click', '[data-shopping-check] .mmm-shop-bar__reset', function () {
        delete mmmShopState[mmmShopListName($(this).closest('[data-shopping-check]'))];
        mmmShopSave();
        mmmDecorateShoppingList();
    });

    mmmDecorateShoppingList();

    // The planner is redrawn without a reload; a list that arrives that way
    // has no ticks yet.
    $(document).on('mmm:planner-refreshed', mmmDecorateShoppingList);

    /* ==========================================================
       INGREDIENTS INDEX (narrowing the list as it is typed into)
       ========================================================== */

    // The field is in the markup but hidden: it is this script that makes
    // it do something. Nothing is fetched — the whole list is on the page.
    $('[data-ingredients-index] .mmm-ingredients-index__filter').prop('hidden', false);

    $(document).on('input', '[data-ingredients-index] .mmm-ingredients-index__search', function () {
        const $index = $(this).closest('[data-ingredients-index]');
        const fold = function (text) {
            // "Moehre", "Möhre" and "mohre" are the same search.
            let out = String(text).toLowerCase();
            if (out.normalize) out = out.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            return out;
        };
        const term = fold(String(this.value || '').trim());
        let shown = 0;

        $index.find('.mmm-ingredients-index__group').each(function () {
            let inGroup = 0;
            $(this).find('.mmm-ingredients-index__item').each(function () {
                const match = !term || fold($(this).text()).indexOf(term) !== -1;
                this.hidden = !match;
                if (match) inGroup++;
            });
            this.hidden = inGroup === 0;
            shown += inGroup;
        });

        $index.find('.mmm-ingredients-index__none').prop('hidden', shown > 0);
        $index.find('.mmm-ingredients-index__nav').prop('hidden', !!term);
    });


    /*
     * "All filters" above the recipe archive ([mmm_archive_filters]): a
     * <details> that works without script, opening in place. Here it becomes
     * a modal sheet — fixed over the page, the page held still behind it,
     * Escape, a click beside the sheet and the close buttons shut it, Tab
     * stays inside. The filters themselves are links and reload the page.
     */
    $('[data-archive-filter-panel]').each(function () {
        const panel = this;
        const $panel = $(panel);
        const $sheet = $panel.find('.mmm-archive-filter-panel__sheet');

        $panel.addClass('is-modal');
        $sheet.attr({ role: 'dialog', 'aria-modal': 'true' });

        function close() {
            panel.open = false;
        }

        panel.addEventListener('toggle', function () {
            $('body').toggleClass('mmm-sheet-open', panel.open);
            if (panel.open) {
                $(document).on('keydown.mmmArchiveFilters', function (ev) {
                    if (ev.key === 'Escape') {
                        ev.preventDefault();
                        close();
                        return;
                    }
                    mmmTrapFocus($sheet, ev);
                });
                const first = $sheet.find('a[href], button').get(0);
                if (first) first.focus({ preventScroll: true });
            } else {
                $(document).off('keydown.mmmArchiveFilters');
                $panel.find('summary').trigger('focus');
            }
        });

        // The backdrop is the open <details> itself (its ::before), so a
        // click that lands on it and not on the sheet or the button closes.
        $panel.on('click', function (ev) {
            if (!panel.open) return;
            if ($(ev.target).closest('[data-archive-filter-close]').length) {
                ev.preventDefault();
                close();
                return;
            }
            if (!$(ev.target).closest('.mmm-archive-filter-panel__sheet, summary').length) {
                close();
            }
        });
    });

});
