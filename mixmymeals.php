<?php
/**
 * Plugin Name: MixMyMeals
 * Version: 4.46.0
 * Plugin URI:
 * Description: Build recipes, plan weekly meals and generate shopping lists — with a frontend planner and nutrition data.
 * Author: Timo Fricke
 * Requires PHP: 8.0
 * Requires at least: 6.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * Text Domain: mixmymeals
 * Domain Path: /lang/
 *
 * @package MixMyMeals
 * @author  Timo Fricke
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * EWWW Image Optimizer: keine PNG-Platzhalter (PIIP) für Lazy Load.
 *
 * EWWW zeichnet sie mit GD, einmal je Bildgröße, und auf dem Live-Host reißt
 * ein GD, das dabei stirbt, den ganzen PHP-Prozess mit: kein Fehler, keine
 * Logzeile, ein nackter 500er im Frontend, während wp-admin weiterläuft. EWWW
 * nimmt dann seinen mitgelieferten SVG-Platzhalter, der genauso aussieht.
 *
 * Bisher stand das nur im Social-Add-on — wer es deaktivierte, legte die
 * Seite lahm. Hier hält es, solange MixMyMeals aktiv ist. Bewusst auf
 * Dateiebene vor allen require_once: EWWW liest den Filter in seinem eigenen
 * Konstruktor, und er muss auch gelten, wenn eine Klassendatei nicht lädt.
 * Unabhängig von jedem Plugin wirkt nur die Konstante in der wp-config.php:
 * define( 'EWWW_IMAGE_OPTIMIZER_USE_PIIP', false );
 */
add_filter( 'eio_use_piip', '__return_false' );

// Load plugin class files.
require_once 'includes/class-mixmymeals.php';
require_once 'includes/class-mixmymeals-settings.php';

// Load plugin libraries.
require_once 'includes/lib/class-mixmymeals-admin-api.php';
require_once 'includes/lib/class-mixmymeals-post-types.php';
require_once 'includes/lib/class-mixmymeals-taxonomies.php';
require_once 'includes/lib/class-mixmymeals-shortcodes.php';
require_once 'includes/lib/class-mixmymeals-post-meta.php';
require_once 'includes/lib/class-mixmymeals-author.php';
require_once 'includes/lib/class-mixmymeals-recipe.php';
require_once 'includes/lib/class-mixmymeals-ingredient.php';
require_once 'includes/lib/class-mixmymeals-nutrition-table.php';
require_once 'includes/lib/class-mixmymeals-diet.php';
require_once 'includes/lib/class-mixmymeals-ingredient-amount.php';
require_once 'includes/lib/class-mixmymeals-product.php';
require_once 'includes/lib/class-mixmymeals-meal.php';
require_once 'includes/lib/class-mixmymeals-meal-plan.php';
require_once 'includes/lib/class-mixmymeals-cart.php';
require_once 'includes/lib/class-mixmymeals-equipment.php';
require_once 'includes/lib/class-mixmymeals-search.php';
require_once 'includes/lib/class-mixmymeals-planner-tools.php';

require_once 'includes/lib/class-mixmymeals-rest-api.php';
require_once 'includes/lib/class-mixmymeals-cleanup.php';
require_once 'includes/lib/class-mixmymeals-mail-log.php';
require_once 'includes/lib/class-mixmymeals-mailer.php';
require_once 'includes/lib/class-mixmymeals-subscriptions.php';
require_once 'includes/lib/class-mixmymeals-ratings.php';
require_once 'includes/lib/class-mixmymeals-photos.php';
require_once 'includes/lib/class-mixmymeals-yoast.php';
require_once 'includes/lib/class-mixmymeals-privacy.php';
require_once 'includes/lib/class-mixmymeals-mcp.php';


/**
 * Writes a message to the PHP error log when WP_DEBUG and WP_DEBUG_LOG are both enabled.
 *
 * @param mixed $message String, array, or object to log.
 * @return void
 */
function mixmymeals_write_to_log( $message ) {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG === true && defined( 'WP_DEBUG_LOG' )
		&& WP_DEBUG_LOG === true ) {
		if ( is_array( $message ) || is_object( $message ) ) {
			error_log( print_r( $message, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log, WordPress.PHP.DevelopmentFunctions.error_log_print_r
		} else {
			error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}


/**
 * Returns the main instance of MixMyMeals to prevent the need to use globals.
 *
 * @return object MixMyMeals
 */
function mixmymeals() {

	// Must match the Version header above: this string is the cache buster on
	// every enqueued script and stylesheet, so a stale value serves old assets
	// to everyone who already has them cached.
	$instance = Mixmymeals::instance( __FILE__, '4.46.0' );

	if ( is_null( $instance->settings ) ) {
		$instance->settings = Mixmymeals_Settings::instance( $instance );
	}

	return $instance;
}

mixmymeals();
mixmymeals()->add_post_types();
mixmymeals()->add_taxonomies();
mixmymeals()->add_shortcodes();
// Warenkorb-AJAX-Endpunkte: statisch registriert, weil die Klasse pro
// Verwendung neu instanziiert wird.
Mixmymeals_Cart::register_ajax();
// Plan vorschlagen, Rezeptwahl im Planer, Wochenübersicht.
Mixmymeals_Planner_Tools::register();
// Bearbeitungszähler: ebenfalls statisch, weil Rezepte pro Post instanziiert
// werden, der Hook aber einmal pro Request hängen muss.
Mixmymeals_Recipe::register_edit_count();
Mixmymeals_Recipe::register_cook_count();
// Tipps, die ein Rezept verlinken oder einbetten: Zeilen am Beitrag, die
// die Rezeptseite zurückliest ([mmm_recipe_tips]).
Mixmymeals_Recipe::register_tip_links();
// Archiv-Index (Ernaehrungsform und Zutaten je Rezept): derselbe Zuschnitt wie
// der Kochzähler — der Wert gehoert zum Rezept, die Ereignisse passieren an
// Zutaten und Produkten.
Mixmymeals_Recipe::register_recipe_index();
// Eigene Pfade für die Browse-Ansichten des Rezeptarchivs (/rezepte/favoriten/):
// Rewrite-Regeln, Query-Var und die Reservierung dieser Slugs gegen Rezepte.
Mixmymeals_Recipe::register_browse_views();
// Ranglisten ([mmm_recipe_ranking]) werden einen Tag gemerkt; jede Änderung an
// Rezepten, Zutaten, Einheiten oder Produkten verwirft sie.
Mixmymeals_Recipe::register_ranking_cache();
// Remote-MCP-Server: Tools als Abilities, Endpunkt /wp-json/mixmymeals/v1/mcp
// und der OAuth-Server, über den Claude sich anmeldet.
Mixmymeals_Mcp::register();
// Yoast-Platzhalter (%%mmm_servings%% und Verwandte). Hängt nur an Yoasts
// eigener Action, ist ohne Yoast also ein No-op.
Mixmymeals_Yoast::register();
// Bring!-Importansicht: ebenso statisch, Pläne werden pro Post instanziiert,
// Query-Var und template_redirect brauchen aber einen Hook pro Request.
Mixmymeals_Meal_Plan::register_bring();
// Mahlzeitenliste eines Plans wird pro Request gemerkt; der Hook leert sie
// wieder, sobald eine Mahlzeit geschrieben wird — sonst antwortet ein Request,
// der Mahlzeiten anlegt und den Plan danach liest, aus der alten Liste.
Mixmymeals_Meal_Plan::register_meal_cache();
// Zugangscodes: ein verkauftes PDF öffnet den passwortgeschützten Plan über
// einen Code in der Adresse (Tabelle, Prüfung, Links, Aufräumen).
Mixmymeals_Meal_Plan::register_access();
// Autoren-Taxonomie: Term-Felder und die einmalige Migration der alten
// Post-Meta-Felder, ebenfalls ein Hook-Satz pro Request. Die Taxonomie selbst
// registriert Mixmymeals_Taxonomies wie alle anderen auch.
Mixmymeals_Author::register_term_admin();
// Autorenbild im Benutzerprofil: das Bild der Autorenbox für WordPress-Autoren.
Mixmymeals_Author::register_user_admin();
add_action( 'admin_init', array( 'Mixmymeals_Meal', 'migrate_notes' ) );
// Between the post type registrations (init:10) and the flush (init:99).
add_action( 'init', array( 'Mixmymeals_Post_Types', 'maybe_flush_equipment_rules' ), 95 );
mixmymeals()->add_post_meta();
mixmymeals()->add_rest_api();
mixmymeals()->add_cleanup();
mixmymeals()->add_mail_log();
mixmymeals()->add_subscriptions();
mixmymeals()->add_ratings();
mixmymeals()->add_photos();
mixmymeals()->add_privacy();
