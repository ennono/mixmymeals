<?php
/**
 * Prüft die Ernährungsform einer Mahlzeit: ein Rezept, das über seine
 * Produkte vegan gekocht werden kann, wird in einer Mahlzeit „vegan“ auch so
 * gerechnet — Produkte, Nährwerte, Kosten, Ernährungsform, Einkaufsliste.
 *
 * Läuft gegen eine echte Installation, legt eigene Posts und zwei Diät-Terme
 * an und löscht alles wieder. Alles heißt „ZZ …“.
 *
 * wp --require=<dbhost.php> eval-file \
 *    wp-content/plugins/mixmymeals/tools/meal-diet-test.php
 *
 * @package MixMyMeals
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// In $GLOBALS: wp-cli führt eval-file in einem Funktionsgeltungsbereich aus.
$GLOBALS['MMM_MD_PASS']  = 0;
$GLOBALS['MMM_MD_FAIL']  = 0;
$GLOBALS['MMM_MD_TRASH'] = array();
$GLOBALS['MMM_MD_TERMS'] = array();

/**
 * Eine Zusicherung.
 *
 * @param bool   $ok    Ergebnis.
 * @param string $label Beschreibung.
 * @return void
 */
function mmm_md_assert( bool $ok, string $label ): void {
	if ( $ok ) {
		++$GLOBALS['MMM_MD_PASS'];
		echo "ok   $label\n";
		return;
	}
	++$GLOBALS['MMM_MD_FAIL'];
	echo "FAIL $label\n";
}

/**
 * Legt einen Post an und merkt ihn zum Aufräumen.
 *
 * @param string $type   Post-Typ.
 * @param string $title  Titel.
 * @param int    $parent Eltern-Post.
 * @return int
 */
function mmm_md_post( string $type, string $title, int $parent = 0 ): int {
	$id = (int) wp_insert_post(
		array(
			'post_type'   => $type,
			'post_title'  => $title,
			'post_status' => 'publish',
			'post_parent' => $parent,
		)
	);

	$GLOBALS['MMM_MD_TRASH'][] = $id;

	return $id;
}

/**
 * Ein Produkt mit Marke, Energie und Ernährungsform.
 *
 * @param int    $ingredient Zutat.
 * @param string $title      Titel.
 * @param float  $kcal       kcal je 100 g.
 * @param string $diet       Diät-Slug oder ''.
 * @return int
 */
function mmm_md_product( int $ingredient, string $title, float $kcal, string $diet ): int {
	$id  = mmm_md_post( 'mmm_product', $title, $ingredient );
	$obj = new Mixmymeals_Product( $id );
	$obj->set_brand( 'ZZ' );
	$obj->set_nutrition( array( 'calories_100' => $kcal ) );
	if ( '' !== $diet ) {
		Mixmymeals_Diet::set_for_post( $id, array( $diet ) );
	}
	return $id;
}

/**
 * Eine Zutat mit eigener Energie und eigener Ernährungsform.
 *
 * @param string $title Titel.
 * @param float  $kcal  kcal je 100 g.
 * @param string $diet  Diät-Slug oder ''.
 * @return int
 */
function mmm_md_ingredient( string $title, float $kcal, string $diet ): int {
	$id = mmm_md_post( 'mmm_ingredient', $title );
	( new Mixmymeals_Ingredient( $id ) )->set_nutrition( array( 'calories_100' => $kcal ) );
	Mixmymeals_Diet::set_for_post( $id, '' !== $diet ? array( $diet ) : array() );
	return $id;
}

wp_set_current_user( 1 );

echo "-- 0. Diäten als Terme (Vegan unter Vegetarisch)\n";

$vegetarian = get_term_by( 'slug', 'zz-vegetarisch', 'mmm_diet' );
if ( ! $vegetarian ) {
	$vegetarian                = (object) wp_insert_term( 'ZZ Vegetarisch', 'mmm_diet', array( 'slug' => 'zz-vegetarisch' ) );
	$vegetarian->term_id       = (int) $vegetarian->term_id;
	$GLOBALS['MMM_MD_TERMS'][] = $vegetarian->term_id;
}
$vegan = get_term_by( 'slug', 'zz-vegan', 'mmm_diet' );
if ( ! $vegan ) {
	$vegan                     = (object) wp_insert_term( 'ZZ Vegan', 'mmm_diet', array( 'slug' => 'zz-vegan', 'parent' => (int) $vegetarian->term_id ) );
	$GLOBALS['MMM_MD_TERMS'][] = (int) $vegan->term_id;
}
update_term_meta( (int) $vegetarian->term_id, '_mmm_diet_axis', 'diet' );
Mixmymeals_Diet::reset_types();

$VEGAN = 'zz-vegan';
$VEGGI = 'zz-vegetarisch';

mmm_md_assert( in_array( $VEGGI, Mixmymeals_Diet::expand( array( $VEGAN ) ), true ), 'vegan schließt vegetarisch ein' );

echo "\n-- 1. Ein Chili, das vegan gekocht werden kann\n";

$hack   = mmm_md_ingredient( 'ZZ Hackfleisch', 250, '' );
$rind   = mmm_md_product( $hack, 'ZZ Rinderhack', 250, '' );
$soja   = mmm_md_product( $hack, 'ZZ Sojahack', 180, $VEGAN );
Mixmymeals_Product::set_reference_id( $hack, $rind );

$tomate = mmm_md_ingredient( 'ZZ Tomaten', 20, $VEGAN );

// Eigene Angabe vegan, das Referenzpaket nur vegetarisch: vegan geht nur
// über die eigenen Werte der Zutat — PIN_OWN.
$bruehe = mmm_md_ingredient( 'ZZ Bruehe', 5, $VEGAN );
$eibr   = mmm_md_product( $bruehe, 'ZZ Bruehe mit Ei', 10, $VEGGI );
Mixmymeals_Product::set_reference_id( $bruehe, $eibr );

// Optional und nur vegetarisch: fällt in der veganen Umsetzung weg.
$kaese = mmm_md_ingredient( 'ZZ Parmesan', 400, $VEGGI );

$recipe_id = mmm_md_post( 'mmm_recipe', 'ZZ Chili' );
$recipe    = new Mixmymeals_Recipe( $recipe_id );
$recipe->set_servings( 2 );
$recipe->set_steps(
	array(
		array(
			'title'       => 'Kochen',
			'description' => 'Alles in einen Topf.',
			'ingredients' => array(
				array( 'id' => $hack, 'amount' => 400 ),
				array( 'id' => $tomate, 'amount' => 400 ),
				array( 'id' => $bruehe, 'amount' => 200 ),
				array( 'id' => $kaese, 'amount' => 40, 'optional' => true ),
			),
		),
	)
);
$recipe = new Mixmymeals_Recipe( $recipe_id );

mmm_md_assert( array() === array_intersect( array( $VEGAN, $VEGGI ), $recipe->get_diets() ), 'wie geschrieben ist das Chili weder vegan noch vegetarisch' );
mmm_md_assert( $recipe->can_be_cooked_as( $VEGAN ), 'es kann vegan gekocht werden' );
mmm_md_assert( array( Mixmymeals_Diet::NONE, $VEGGI, $VEGAN ) === $recipe->get_diet_choices(), 'zur Wahl stehen Originalrezept, vegetarisch und vegan — kein „wie im Rezept“' );
mmm_md_assert( in_array( Mixmymeals_Diet::choice_label( Mixmymeals_Diet::NONE ), array( 'Original recipe', 'Originalrezept' ), true ), 'die erste Wahl heißt „Originalrezept“' );
update_option( Mixmymeals_Diet::NONE_LABEL_OPTION, '  Wie im Kochbuch ' );
mmm_md_assert( 'Wie im Kochbuch' === Mixmymeals_Diet::choice_label( Mixmymeals_Diet::NONE ), 'der Begriff unter „Sprache“ ersetzt „Originalrezept“' );
update_option( Mixmymeals_Diet::NONE_LABEL_OPTION, '' );
mmm_md_assert( Mixmymeals_Diet::none_label_default() === Mixmymeals_Diet::choice_label( Mixmymeals_Diet::NONE ), 'ein leeres Feld gibt den Wortlaut der Sprache' );
delete_option( Mixmymeals_Diet::NONE_LABEL_OPTION );

$as_meat = $recipe->for_diet( Mixmymeals_Diet::NONE );
mmm_md_assert( '' === $as_meat->get_implemented_diet() && abs( (float) $as_meat->calculate_nutrition_per_serving()['calories'] - 630 ) < 0.01, 'Originalrezept ist das Rezept wie geschrieben' );
mmm_md_assert( ! in_array( $VEGAN, $as_meat->get_diet_suitabilities(), true ), 'so festgelegt ist es nicht mehr „vegan-tauglich“' );
mmm_md_assert( in_array( $VEGAN, $recipe->get_diet_suitabilities(), true ), 'das Rezept selbst bleibt vegan-tauglich' );

$as_vegan = $recipe->for_diet( $VEGAN );
mmm_md_assert( $VEGAN === $as_vegan->get_implemented_diet(), 'for_diet() setzt die Umsetzung' );
mmm_md_assert( '' === $recipe->get_implemented_diet(), 'das Original bleibt wie geschrieben' );

$rows = array();
foreach ( $as_vegan->get_ingredients_scaled( 1.0 ) as $row ) {
	$rows[ (int) $row['id'] ] = $row;
}
mmm_md_assert( $soja === (int) $rows[ $hack ]['product_id'], 'vegan: Hack aus dem Sojapaket' );
mmm_md_assert( $VEGAN === $rows[ $hack ]['implemented_for'], 'die Zeile ist als vegan umgesetzt markiert' );
mmm_md_assert( '' === $rows[ $tomate ]['implemented_for'], 'Tomaten bleiben unberührt' );
mmm_md_assert( Mixmymeals_Ingredient::PIN_OWN === (int) $rows[ $bruehe ]['product_id'], 'Brühe aus den eigenen Werten statt des Referenzpakets' );
mmm_md_assert( ! isset( $rows[ $kaese ] ), 'der optionale Parmesan fällt weg' );
mmm_md_assert( in_array( $VEGAN, $as_vegan->get_diets(), true ), 'umgesetzt ist das Gericht vegan' );

$kcal_written = (float) $recipe->calculate_nutrition_per_serving()['calories'];
$kcal_vegan   = (float) $as_vegan->calculate_nutrition_per_serving()['calories'];
mmm_md_assert( abs( $kcal_written - 630 ) < 0.01, "wie geschrieben 630 kcal/Portion ($kcal_written)" );
mmm_md_assert( abs( $kcal_vegan - 405 ) < 0.01, "vegan 405 kcal/Portion ($kcal_vegan)" );
mmm_md_assert( abs( (float) ( new Mixmymeals_Recipe( $recipe_id ) )->calculate_nutrition_per_serving()['calories'] - 630 ) < 0.01, 'der Cache hält beide Umsetzungen auseinander' );

$as_veggi = $recipe->for_diet( $VEGGI );
$rows     = array();
foreach ( $as_veggi->get_ingredients_scaled( 1.0 ) as $row ) {
	$rows[ (int) $row['id'] ] = $row;
}
mmm_md_assert( $soja === (int) $rows[ $hack ]['product_id'], 'vegetarisch: ebenfalls Sojahack' );
mmm_md_assert( 0 === (int) $rows[ $bruehe ]['product_id'], 'vegetarisch: die Brühe mit Ei bleibt' );
mmm_md_assert( isset( $rows[ $kaese ] ), 'vegetarisch: der Parmesan bleibt' );

mmm_md_assert( '' === $recipe->for_diet( 'zz-gibtsnicht' )->get_implemented_diet(), 'eine unbekannte Diät gibt das Rezept wie geschrieben' );
mmm_md_assert( ! $recipe->holds_as_written( $VEGAN ) && ! $recipe->for_diet( $VEGAN )->holds_as_written( $VEGAN ), 'holds_as_written(): vegan nur als Variante, auch auf der veganen Instanz' );

echo "\n-- 2. Die Mahlzeit speichert die Umsetzung\n";

$plan_id = mmm_md_post( 'mmm_meal_plan', 'ZZ Woche' );
update_post_meta( $plan_id, 'start_day', 1 );
update_post_meta( $plan_id, 'end_day', 7 );

$meal_meat  = Mixmymeals_Meal::create( 'ZZ Chili Mo', $plan_id );
$meal_vegan = Mixmymeals_Meal::create( 'ZZ Chili Di', $plan_id );
$GLOBALS['MMM_MD_TRASH'][] = $meal_meat->get_id();
$GLOBALS['MMM_MD_TRASH'][] = $meal_vegan->get_id();

foreach ( array( array( $meal_meat, 1 ), array( $meal_vegan, 2 ) ) as $pair ) {
	$pair[0]->set_recipe_id( $recipe_id );
	$pair[0]->set_servings( 2 );
	$pair[0]->set_type( 'dinner' );
	$pair[0]->set_day( $pair[1] );
}

mmm_md_assert( $meal_vegan->set_diet( $VEGAN ), 'vegan wird gespeichert' );
mmm_md_assert( $VEGAN === $meal_vegan->get_diet(), 'und gelesen' );
mmm_md_assert( $VEGAN === $meal_vegan->get_recipe()->get_implemented_diet(), 'get_recipe() kocht vegan' );
mmm_md_assert( Mixmymeals_Diet::NONE === $meal_meat->get_diet(), 'ohne Angabe ist die Mahlzeit auf die erste Wahl festgelegt' );
mmm_md_assert( ! $meal_meat->set_diet( 'zz-gibtsnicht' ) && Mixmymeals_Diet::NONE === $meal_meat->get_diet(), 'eine unbekannte Diät legt die erste Wahl fest' );
mmm_md_assert( Mixmymeals_Diet::NONE === get_post_meta( $meal_meat->get_id(), Mixmymeals_Meal::META_DIET, true ), 'und speichert sie ausdrücklich' );
mmm_md_assert( '' === Mixmymeals_Shortcodes::diet_chips( $meal_meat->get_id() ) || false === strpos( Mixmymeals_Shortcodes::diet_chips( $meal_meat->get_id() ), $VEGAN ), 'eine Mahlzeit nach Originalrezept zeigt keinen Vegan-Chip' );
mmm_md_assert( false !== strpos( Mixmymeals_Shortcodes::diet_chips( $meal_vegan->get_id() ), '--diet-definite' ), 'die vegane Mahlzeit zeigt „Vegan“ als feste Angabe' );

$plain = mmm_md_post( 'mmm_recipe', 'ZZ Steak' );
( new Mixmymeals_Recipe( $plain ) )->set_steps( array( array( 'title' => 'x', 'ingredients' => array( array( 'id' => $rind ? $hack : 0, 'amount' => 200, 'excluded_products' => array( $soja ) ) ) ) ) );
$probe = Mixmymeals_Meal::create( 'ZZ Probe', $plan_id );
$GLOBALS['MMM_MD_TRASH'][] = $probe->get_id();
$probe->set_recipe_id( $plain );
mmm_md_assert( ! $probe->set_diet( $VEGAN ) && '' === $probe->get_diet(), 'ein Rezept, das Soja ausschließt, bietet keine Wahl — die Mahlzeit hat keine' );
mmm_md_assert( array() === ( new Mixmymeals_Recipe( $plain ) )->get_diet_choices(), 'ohne Wahl gibt es keine Auswahl' );
wp_delete_post( $probe->get_id(), true );

echo "\n-- 3. Plan und Einkaufsliste\n";

$plan = new Mixmymeals_Meal_Plan( $plan_id );
$list = $plan->calc_shopping_list( false );
$list = reset( $list );

$lines = array();
foreach ( $list as $key => $data ) {
	$lines[ (string) $key ] = $data;
}

mmm_md_assert( isset( $lines[ $hack . '|' . $soja ], $lines[ (string) $hack ] ), 'Hackfleisch steht zweimal auf der Liste: einmal wie geschrieben, einmal vegan' );
mmm_md_assert( 400.0 === (float) $lines[ (string) $hack ]['total_weight'] && $rind === (int) $lines[ (string) $hack ]['product_id'], '400 g Rinderhack für Montag' );
mmm_md_assert( 400.0 === (float) $lines[ $hack . '|' . $soja ]['total_weight'] && $soja === (int) $lines[ $hack . '|' . $soja ]['product_id'], '400 g Sojahack für Dienstag' );
mmm_md_assert( $VEGAN === $lines[ $hack . '|' . $soja ]['diet'] && $hack === (int) $lines[ $hack . '|' . $soja ]['ingredient_id'], 'die vegane Zeile trägt Diät und Zutat' );
mmm_md_assert( isset( $lines[ (string) $tomate ] ) && 800.0 === (float) $lines[ (string) $tomate ]['total_weight'] && '' === $lines[ (string) $tomate ]['diet'], 'Tomaten bleiben eine Zeile über beide Mahlzeiten' );
mmm_md_assert( isset( $lines[ $bruehe . '|0' ] ) && '' === $lines[ $bruehe . '|0' ]['product'], 'vegane Brühe als eigene Zeile, ohne Paket' );
mmm_md_assert( 40.0 === (float) $lines[ (string) $kaese ]['total_weight'], 'Parmesan nur für Montag' );

$keys = array_keys( $list );
mmm_md_assert( array_search( $hack . '|' . $soja, $keys, true ) === array_search( $hack, $keys, true ) + 1, 'beide Hack-Zeilen stehen nebeneinander' );

mmm_md_assert( '(ZZ Vegan)' === Mixmymeals_Shortcodes::shopping_item_diet_text( $lines[ $hack . '|' . $soja ] ), 'die Zeile nennt die Diät' );
mmm_md_assert( '' === Mixmymeals_Shortcodes::shopping_item_diet_text( $lines[ (string) $hack ] ), 'die andere nicht' );

$bring = implode( "\n", $plan->get_bring_shopping_list_lines() );
mmm_md_assert( 2 === substr_count( $bring, 'ZZ Hackfleisch' ), 'Bring! bekommt beide Hack-Zeilen' );

$by_day = $plan->calc_nutrition_by_day();
mmm_md_assert( abs( (float) $by_day[1]['per_person']['calories'] - 630 ) < 0.01 && abs( (float) $by_day[2]['per_person']['calories'] - 405 ) < 0.01, 'die Nährwerte je Tag folgen der Umsetzung' );

mmm_md_assert( in_array( $VEGAN, ( new Mixmymeals_Meal_Plan( $plan_id ) )->get_diets(), true ) === false, 'der Plan ist nicht vegan, solange Montag das Originalrezept ist' );

$meal_meat->set_diet( $VEGAN );
mmm_md_assert( in_array( $VEGAN, ( new Mixmymeals_Meal_Plan( $plan_id ) )->get_diets(), true ), 'mit beiden Mahlzeiten vegan ist der Plan vegan' );
$all_vegan = ( new Mixmymeals_Meal_Plan( $plan_id ) )->calc_shopping_list( false );
$all_vegan = reset( $all_vegan );
mmm_md_assert( isset( $all_vegan[ $hack ] ) && ! isset( $all_vegan[ $hack . '|' . $soja ] ) && 800.0 === (float) $all_vegan[ $hack ]['total_weight'], 'eine Zutat, die nur noch vegan gekauft wird, ist wieder eine Zeile' );
mmm_md_assert( $VEGAN === $all_vegan[ $hack ]['diet'], 'und sagt, wofür' );
$meal_meat->set_diet( '' );

echo "\n-- 4. Planer: dieselbe Rechnung aus dem Warenkorb\n";

$rows = array(
	array( 'recipe_id' => $recipe_id, 'servings' => 2, 'type' => 'dinner', 'day' => 1 ),
	array( 'recipe_id' => $recipe_id, 'servings' => 2, 'type' => 'dinner', 'day' => 2, 'diet' => $VEGAN ),
);
$from_rows = Mixmymeals_Meal_Plan::from_meal_rows( $rows )->calc_shopping_list( false );
$saved     = ( new Mixmymeals_Meal_Plan( $plan_id ) )->calc_shopping_list( false );
mmm_md_assert( serialize( reset( $from_rows ) ) === serialize( reset( $saved ) ), 'Planer und gespeicherter Plan geben dieselbe Liste' );
mmm_md_assert( $VEGAN === Mixmymeals_Cart::clean_diet( $recipe_id, $VEGAN ) && '' === Mixmymeals_Cart::clean_diet( $plain, $VEGAN ), 'der Warenkorb prüft die Diät wie die Mahlzeit' );

$offset = ( new Mixmymeals_Meal_Plan( $plan_id ) )->with_servings_offset( 1 );
mmm_md_assert( array( Mixmymeals_Diet::NONE, $VEGAN ) === array_column( $offset->get_meal_rows(), 'diet' ), '?mmm_persons_to_add behält die Umsetzung' );
mmm_md_assert( Mixmymeals_Diet::NONE === Mixmymeals_Cart::clean_diet( $recipe_id, '' ), 'ein Planer-Eintrag ohne Angabe ist auf die erste Wahl festgelegt' );

echo "\n-- 5. Admin-Tabelle und REST\n";

$_POST = array(
	'mmm_plan_meals_nonce' => wp_create_nonce( 'mmm_plan_meals_meta_box' ),
	'mmm_plan_meals'       => array(
		$meal_meat->get_id() => array( 'diet' => $VEGGI ),
	),
);
( new Mixmymeals_Post_Meta() )->save_plan_meals( $plan_id );
$_POST = array();
mmm_md_assert( $VEGGI === ( new Mixmymeals_Meal( $meal_meat->get_id() ) )->get_diet(), 'die Plan-Tabelle speichert die Diät' );

ob_start();
( new Mixmymeals_Post_Meta() )->render_meal_plan_overview_meta_box( get_post( $plan_id ) );
$box = (string) ob_get_clean();
mmm_md_assert( 1 === preg_match( '/<option value="' . $VEGGI . '"\s+selected/', $box ), 'und zeigt sie wieder an' );
preg_match_all( '/<select name="[^"]*\[diet\]">.*?<\/select>/s', $box, $mmm_md_selects );
mmm_md_assert( $mmm_md_selects[0] && false === strpos( implode( '', $mmm_md_selects[0] ), '<option value=""' ), 'die Diät-Auswahl der Tabelle bietet keine leere Wahl' );

$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/mixmymeals/v1/meals/' . $meal_vegan->get_id() ) );
$data     = $response->get_data();
mmm_md_assert( $VEGAN === ( $data['diet'] ?? null ) && $VEGAN === ( $data['diet_applied'] ?? null ), 'REST liefert diet und diet_applied' );

$request = new WP_REST_Request( 'POST', '/mixmymeals/v1/meals/' . $meal_vegan->get_id() );
$request->set_param( 'diet', '' );
rest_get_server()->dispatch( $request );
mmm_md_assert( Mixmymeals_Diet::NONE === ( new Mixmymeals_Meal( $meal_vegan->get_id() ) )->get_diet(), 'REST ohne Wahl legt die erste Wahl fest' );

echo "\n-- 6. Speichern aus dem Planer\n";

$_POST = array(
	'nonce' => wp_create_nonce( 'mmm_frontend_nonce' ),
	'items' => array(
		array( 'recipe_id' => $recipe_id, 'servings' => 2, 'type' => 'dinner', 'day' => 1, 'diet' => '' ),
		array( 'recipe_id' => $recipe_id, 'servings' => 2, 'type' => 'dinner', 'day' => 2, 'diet' => $VEGAN ),
	),
);

$die = static function () {
	return static function () {
		throw new RuntimeException( 'mmm_md_die' );
	};
};

$before = (int) max( array( 0 ) + get_posts( array( 'post_type' => 'mmm_meal_plan', 'post_status' => 'any', 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'DESC', 'posts_per_page' => 1 ) ) );

add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_ajax_handler', $die );
ob_start();
try {
	do_action( 'wp_ajax_mmm_create_meal_plan' );
} catch ( RuntimeException $e ) {
	unset( $e );
}
ob_end_clean();
remove_filter( 'wp_die_ajax_handler', $die );
remove_filter( 'wp_doing_ajax', '__return_true' );
$_POST = array();

$created = get_posts( array( 'post_type' => 'mmm_meal_plan', 'post_status' => 'any', 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'DESC', 'posts_per_page' => 1 ) );
$created = (int) ( $created[0] ?? 0 );

if ( $created > $before ) {
	$GLOBALS['MMM_MD_TRASH'][] = $created;
	$diets                     = array();
	foreach ( ( new Mixmymeals_Meal_Plan( $created ) )->get_meal_rows() as $row ) {
		$GLOBALS['MMM_MD_TRASH'][] = (int) $row['meal_id'];
		$diets[ (int) $row['day'] ] = $row['diet'];
	}
	ksort( $diets );
	mmm_md_assert( array( 1 => Mixmymeals_Diet::NONE, 2 => $VEGAN ) === $diets, 'der gespeicherte Plan übernimmt die Diät je Mahlzeit, ohne Angabe die erste Wahl' );
} else {
	mmm_md_assert( false, 'der Planer hat einen Plan gespeichert' );
}

echo "\n-- 7. Mehrere vegane Produkte: das ungünstigste, keine Marke\n";

$jog   = mmm_md_ingredient( 'ZZ Joghurt', 60, '' );
$milch = mmm_md_product( $jog, 'ZZ Kuhmilch', 60, $VEGGI );
$natur = mmm_md_product( $jog, 'ZZ Soja Natur', 50, $VEGAN );
$vanil = mmm_md_product( $jog, 'ZZ Soja Vanille', 80, $VEGAN );
( new Mixmymeals_Product( $natur ) )->set_nutrition( array( 'calories_100' => 50, 'fat' => 2, 'sugar' => 1, 'salt' => 0.1 ) );
( new Mixmymeals_Product( $vanil ) )->set_nutrition( array( 'calories_100' => 80, 'fat' => 2, 'sugar' => 8, 'salt' => 0.1 ) );
Mixmymeals_Product::set_reference_id( $jog, $milch );

$choice = Mixmymeals_Ingredient::diet_product( $jog, 0, $VEGAN );
mmm_md_assert( array( 'id' => $vanil, 'open' => true ) === $choice, 'zwei vegane Produkte: das mit den ungünstigsten Werten (mehr Zucker), offen' );
mmm_md_assert( array( 'id' => $natur, 'open' => false ) === Mixmymeals_Ingredient::diet_product( $jog, 0, $VEGAN, array( $vanil ) ), 'bleibt nach dem Ausschluss eines Pakets nur eins, ist es entschieden' );
mmm_md_assert( array( 'id' => $natur, 'open' => false ) === Mixmymeals_Ingredient::diet_product( $jog, $natur, $VEGAN ), 'ein festgelegtes veganes Paket der Rezeptzeile bleibt' );
mmm_md_assert( array( 'id' => 0, 'open' => false ) === Mixmymeals_Ingredient::diet_product( $jog, 0, $VEGGI ), 'vegetarisch erfüllt schon das Referenzpaket — die Zeile bleibt, wie sie ist' );

$bowl_id = mmm_md_post( 'mmm_recipe', 'ZZ Bowl' );
( new Mixmymeals_Recipe( $bowl_id ) )->set_servings( 1 );
( new Mixmymeals_Recipe( $bowl_id ) )->set_steps(
	array(
		array(
			'title'       => 'Anrichten',
			'ingredients' => array(
				array( 'id' => $jog, 'amount' => 200 ),
				array( 'id' => $tomate, 'amount' => 100 ),
			),
		),
	)
);
$bowl = ( new Mixmymeals_Recipe( $bowl_id ) )->for_diet( $VEGAN );

$jrow = null;
foreach ( $bowl->get_ingredients_scaled( 1.0 ) as $mmm_row ) {
	if ( $jog === (int) $mmm_row['id'] ) {
		$jrow = $mmm_row;
	}
}
mmm_md_assert( $jrow && $vanil === (int) $jrow['product_id'] && ! empty( $jrow['product_open'] ), 'die vegane Bowl rechnet mit Soja Vanille und hält das Paket offen' );
mmm_md_assert( abs( (float) $bowl->calculate_nutrition_per_serving()['calories'] - 180 ) < 0.01, 'die Nährwerte sind die eines Pakets (160 + 20 kcal), kein Mischwert' );

$open = $bowl->get_open_products();
mmm_md_assert( 1 === count( $open ) && 'ZZ Joghurt' === $open[0]['name'] && $VEGAN === $open[0]['diet'] && false !== strpos( $open[0]['product'], 'Soja Vanille' ), 'get_open_products() nennt Zutat, Diät und Paket' );
$note = Mixmymeals_Nutrition_Table::open_note( $open );
mmm_md_assert( false !== strpos( $note, 'ZZ Joghurt (ZZ Vegan)' ) && false !== strpos( $note, 'Soja Vanille' ), 'die Fußnote nennt das Paket der Zahlen' );
mmm_md_assert( array() === ( new Mixmymeals_Recipe( $bowl_id ) )->get_open_products(), 'das Rezept wie geschrieben hat keine offenen Pakete' );

$footnotes = Mixmymeals_Nutrition_Table::footnotes( Mixmymeals_Nutrition_Table::config( 'meal' ), array(), array( 'open' => $note ) );
mmm_md_assert( isset( $footnotes['marks']['label'] ) && 'open' === end( $footnotes['notes'] )['kind'], 'die Fußnote hängt mit ihrer Marke an der Kopfzelle' );

$plan2_id = mmm_md_post( 'mmm_meal_plan', 'ZZ Bowl-Woche' );
update_post_meta( $plan2_id, 'start_day', 1 );
update_post_meta( $plan2_id, 'end_day', 7 );
$bowl_meal = Mixmymeals_Meal::create( 'ZZ Bowl Mi', $plan2_id );
$GLOBALS['MMM_MD_TRASH'][] = $bowl_meal->get_id();
$bowl_meal->set_recipe_id( $bowl_id );
$bowl_meal->set_servings( 1 );
$bowl_meal->set_type( 'lunch' );
$bowl_meal->set_day( 3 );
mmm_md_assert( $bowl_meal->set_diet( $VEGAN ), 'die Bowl-Mahlzeit ist vegan' );

$list2 = ( new Mixmymeals_Meal_Plan( $plan2_id ) )->calc_shopping_list( false );
$list2 = reset( $list2 );
$jline = null;
foreach ( $list2 as $data ) {
	if ( $jog === (int) $data['ingredient_id'] ) {
		$jline = $data;
	}
}
mmm_md_assert( $jline && 0 === (int) $jline['product_id'] && '' === $jline['product'], 'die Einkaufsliste nennt kein Paket' );
mmm_md_assert( $jline && $VEGAN === $jline['diet'] && '(ZZ Vegan)' === Mixmymeals_Shortcodes::shopping_item_product_text( $jline ), 'nur „(Vegan)“ hinter der Zutat' );

// HG-115: an open line never takes a product's package, even where every
// candidate states one — that would read as a recommendation.
foreach ( array( $natur, $vanil, $milch ) as $mmm_product ) {
	( new Mixmymeals_Product( $mmm_product ) )->set_package_weight( 150 );
}
$list3 = ( new Mixmymeals_Meal_Plan( $plan2_id ) )->calc_shopping_list( false );
$jline = null;
foreach ( reset( $list3 ) as $data ) {
	if ( $jog === (int) $data['ingredient_id'] ) {
		$jline = $data;
	}
}
mmm_md_assert( $jline && 'product' !== $jline['package']['kind'] && 0 === (int) $jline['package']['product_id'], 'offene Zeile: keine Produktpackung (HG-115)' );
mmm_md_assert( $jline && false === strpos( Mixmymeals_Ingredient_Amount::format_line( $jline, 'shopping_list' ), 'Soja' ), 'offene Zeile: die Menge nennt kein Produkt' );

$groups = $bowl_meal->get_recipe()->calc_product_impact();
$jgroup = null;
foreach ( $groups as $group ) {
	if ( $jog === (int) $group['ingredient_id'] ) {
		$jgroup = $group;
	}
}
$ids = $jgroup ? array_column( $jgroup['products'], 'id' ) : array();
sort( $ids );
$expect = array( $natur, $vanil );
sort( $expect );
mmm_md_assert( $jgroup && $expect === $ids, 'der Produktvergleich bleibt und zeigt nur die veganen Pakete' );
$anchor = $jgroup ? array_values( array_filter( $jgroup['products'], static fn( $r ) => $r['is_anchor'] ) ) : array();
mmm_md_assert( $anchor && $vanil === (int) $anchor[0]['id'], 'verankert auf dem Paket, mit dem gerechnet wird' );

echo "\n-- 8. Stille Rückfälle sichtbar (BUS-138)\n";

$bohne  = mmm_md_ingredient( 'ZZ Bohnenhack', 200, '' );
$bohnev = mmm_md_product( $bohne, 'ZZ Bohnenhack vegan', 150, $VEGAN );
$fb_rid = mmm_md_post( 'mmm_recipe', 'ZZ Bohnenpfanne' );
$fb_rec = new Mixmymeals_Recipe( $fb_rid );
$fb_rec->set_servings( 2 );
$fb_rec->set_steps( array( array( 'title' => 'x', 'ingredients' => array( array( 'id' => $bohne, 'amount' => 300 ) ) ) ) );
$fb_plan = mmm_md_post( 'mmm_meal_plan', 'ZZ Rückfallplan' );
$fb_meal = Mixmymeals_Meal::create( 'ZZ Bohnen Mi', $fb_plan );
$GLOBALS['MMM_MD_TRASH'][] = $fb_meal->get_id();
$fb_meal->set_recipe_id( $fb_rid );
$fb_meal->set_day( 3 );
$fb_meal->set_type( 'dinner' );

/**
 * Die beiden neuen /audit-Gruppen, nach Mahlzeit.
 *
 * @return array{diet: array<int,array>, recipe: array<int,array>, counts: array}
 */
function mmm_md_audit(): array {
	$request = new WP_REST_Request( 'GET', '/mixmymeals/v1/audit' );
	$request->set_param( 'scope', 'plans' );
	$data = rest_get_server()->dispatch( $request )->get_data();
	return array(
		'diet'   => array_column( $data['groups']['meals_diet_fallback'] ?? array(), null, 'meal_id' ),
		'recipe' => array_column( $data['groups']['meals_recipe_missing'] ?? array(), null, 'meal_id' ),
		'counts' => $data['counts'] ?? array(),
		'groups' => array_keys( $data['groups'] ?? array() ),
	);
}

mmm_md_assert( $fb_meal->set_diet( $VEGAN ) && null === $fb_meal->diet_fallback(), 'als vegan geplant: kein Rückfall' );
$audit = mmm_md_audit();
mmm_md_assert( in_array( 'meals_diet_fallback', $audit['groups'], true ) && in_array( 'meals_recipe_missing', $audit['groups'], true ) && array_key_exists( 'meals_diet_fallback', $audit['counts'] ), 'beide Gruppen sind da, mit Anzahl' );
mmm_md_assert( in_array( 'plans_days_below_500_kcal', $audit['groups'], true ) && in_array( 'plans_with_placeholder_recipes', $audit['groups'], true ), 'die bisherigen Gruppen bleiben' );
mmm_md_assert( ! isset( $audit['diet'][ $fb_meal->get_id() ] ) && ! isset( $audit['recipe'][ $fb_meal->get_id() ] ), 'die Mahlzeit steht in keiner' );

// Das vegane Paket ist nur noch vegetarisch: vegan steht nicht mehr zur Wahl.
Mixmymeals_Diet::set_for_post( $bohnev, array( $VEGGI ) );
$fb_rec->set_steps( $fb_rec->get_steps() );
$fb_meal = new Mixmymeals_Meal( $fb_meal->get_id() );
mmm_md_assert( array( Mixmymeals_Diet::NONE, $VEGGI ) === ( new Mixmymeals_Recipe( $fb_rid ) )->get_diet_choices(), 'zur Wahl stehen nur noch Original und vegetarisch' );
$fb = $fb_meal->diet_fallback();
mmm_md_assert( null !== $fb && $VEGAN === $fb['stored'] && Mixmymeals_Diet::NONE === $fb['applied'], 'diet_fallback(): gespeichert vegan, gilt jetzt das Originalrezept' );
$audit = mmm_md_audit();
$entry = $audit['diet'][ $fb_meal->get_id() ] ?? array();
mmm_md_assert( $VEGAN === ( $entry['stored'] ?? '' ) && Mixmymeals_Diet::NONE === ( $entry['applied'] ?? '' ) && $fb_plan === ( $entry['plan_id'] ?? 0 ) && $fb_rid === ( $entry['recipe_id'] ?? 0 ) && 'publish' === ( $entry['plan_status'] ?? '' ) && 'publish' === ( $entry['recipe_status'] ?? '' ), '/audit meals_diet_fallback mit stored, applied, Plan und Rezept' );

ob_start();
( new Mixmymeals_Post_Meta() )->render_meal_plan_overview_meta_box( get_post( $fb_plan ) );
$box = (string) ob_get_clean();
mmm_md_assert( 1 === substr_count( $box, 'mmm-plan-meals__fallback' ) && false !== strpos( $box, Mixmymeals_Diet::choice_label( $VEGAN ) ), 'der Mahlzeiten-Kasten nennt den Rückfall' );

// Den Plan speichern, ohne die Auswahl anzufassen: die Planung bleibt.
$_POST = array(
	'mmm_plan_meals_nonce' => wp_create_nonce( 'mmm_plan_meals_meta_box' ),
	'mmm_plan_meals'       => array(
		$fb_meal->get_id() => array(
			'diet'       => Mixmymeals_Diet::NONE,
			'diet_shown' => Mixmymeals_Diet::NONE,
			'day'        => 3,
		),
	),
);
( new Mixmymeals_Post_Meta() )->save_plan_meals( $fb_plan );
$_POST = array();
mmm_md_assert( $VEGAN === get_post_meta( $fb_meal->get_id(), Mixmymeals_Meal::META_DIET, true ), 'Speichern ohne Änderung lässt die gespeicherte Wahl stehen' );

// Kein veganes und kein vegetarisches Paket mehr: gar keine Wahl.
Mixmymeals_Diet::set_for_post( $bohnev, array() );
$fb_rec->set_steps( $fb_rec->get_steps() );
$fb = ( new Mixmymeals_Meal( $fb_meal->get_id() ) )->diet_fallback();
mmm_md_assert( null !== $fb && $VEGAN === $fb['stored'] && '' === $fb['applied'], 'ohne Wahl: gespeichert vegan, gilt jetzt nichts Festgelegtes' );

// Fall 2: Rezept als Entwurf, im Papierkorb, gelöscht.
wp_update_post( array( 'ID' => $fb_rid, 'post_status' => 'draft' ) );
clean_post_cache( $fb_rid );
$audit = mmm_md_audit();
mmm_md_assert( 'draft' === ( $audit['recipe'][ $fb_meal->get_id() ]['recipe_status'] ?? '' ) && ! isset( $audit['diet'][ $fb_meal->get_id() ] ), 'Rezept als Entwurf: meals_recipe_missing mit draft, nicht doppelt' );
wp_trash_post( $fb_rid );
$audit = mmm_md_audit();
mmm_md_assert( 'trash' === ( $audit['recipe'][ $fb_meal->get_id() ]['recipe_status'] ?? '' ), 'Rezept im Papierkorb: trash' );
ob_start();
( new Mixmymeals_Post_Meta() )->render_meal_plan_overview_meta_box( get_post( $fb_plan ) );
$box = (string) ob_get_clean();
mmm_md_assert( 1 === substr_count( $box, 'mmm-plan-meals__fallback' ), 'der Kasten nennt das fehlende Rezept' );
wp_delete_post( $fb_rid, true );
$audit = mmm_md_audit();
mmm_md_assert( 'missing' === ( $audit['recipe'][ $fb_meal->get_id() ]['recipe_status'] ?? '' ), 'Rezept gelöscht: missing' );
$fb_draft = Mixmymeals_Meal::create( 'ZZ Entwurfsplan-Mahlzeit', mmm_md_post( 'mmm_meal_plan', 'ZZ AAA Entwurfsplan' ) );
$GLOBALS['MMM_MD_TRASH'][] = $fb_draft->get_id();
wp_update_post( array( 'ID' => wp_get_post_parent_id( $fb_draft->get_id() ), 'post_status' => 'draft' ) );
$audit = mmm_md_audit();
$order = array_keys( $audit['recipe'] );
mmm_md_assert( array_search( $fb_meal->get_id(), $order, true ) < array_search( $fb_draft->get_id(), $order, true ), 'veröffentlichte Pläne zuerst' );

echo "\n=== Aufräumen ===\n";

foreach ( array_reverse( $GLOBALS['MMM_MD_TRASH'] ) as $trash_id ) {
	wp_delete_post( $trash_id, true );
}
foreach ( array_reverse( $GLOBALS['MMM_MD_TERMS'] ) as $term_id ) {
	wp_delete_term( $term_id, 'mmm_diet' );
}
echo 'entfernt: ' . count( $GLOBALS['MMM_MD_TRASH'] ) . ' Posts, ' . count( $GLOBALS['MMM_MD_TERMS'] ) . " Terme\n";

echo "\n=== Ergebnis ===\n";
printf( "  %d bestanden, %d fehlgeschlagen\n", $GLOBALS['MMM_MD_PASS'], $GLOBALS['MMM_MD_FAIL'] );
