<?php
/**
 * Prüft „davon verzehrt“ (`eaten` an einer Zutatenzeile): nur der gegessene
 * Teil zählt für Nährwerte, Portionsgewicht, Abdeckung und Produktvergleich;
 * Einkaufsliste und Kosten behalten die volle Menge.
 *
 * Läuft gegen eine echte Installation, legt eigene Posts an („T …“, Marke ZZ)
 * und löscht sie wieder.
 *
 * wp --require=<dbhost.php> eval-file \
 *    wp-content/plugins/mixmymeals/tools/eaten-share-test.php
 *
 * @package MixMyMeals
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$GLOBALS['MMM_ES_PASS']  = 0;
$GLOBALS['MMM_ES_FAIL']  = 0;
$GLOBALS['MMM_ES_TRASH'] = array();

/**
 * Eine Zusicherung.
 *
 * @param bool   $ok    Ergebnis.
 * @param string $label Beschreibung.
 * @return void
 */
function mmm_es_assert( bool $ok, string $label ): void {
	++$GLOBALS[ $ok ? 'MMM_ES_PASS' : 'MMM_ES_FAIL' ];
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
}

/**
 * Legt einen Post an und merkt ihn zum Aufräumen.
 *
 * @param array $args wp_insert_post()-Argumente.
 * @return int
 */
function mmm_es_post( array $args ): int {
	$id = (int) wp_insert_post( $args + array( 'post_status' => 'publish' ) );

	$GLOBALS['MMM_ES_TRASH'][] = $id;

	return $id;
}

/**
 * Ungefähr gleich.
 *
 * @param float $a Wert.
 * @param float $b Wert.
 * @return bool
 */
function mmm_es_near( float $a, float $b ): bool {
	return abs( $a - $b ) < 0.01;
}

/**
 * Die Zeile einer Zutat auf der Einkaufsliste, wo immer sie gruppiert ist.
 *
 * @param array $list   calc_shopping_list().
 * @param int   $ing_id Zutat.
 * @return array|null
 */
function mmm_es_line( array $list, int $ing_id ): ?array {
	foreach ( $list as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		if ( isset( $item['ingredient_id'] ) && (int) $item['ingredient_id'] === $ing_id ) {
			return $item;
		}
		$found = mmm_es_line( $item, $ing_id );
		if ( null !== $found ) {
			return $found;
		}
	}
	return null;
}

$mmm_es_admins = get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) );
wp_set_current_user( (int) ( $mmm_es_admins[0] ?? 1 ) );

try {

	echo "\n=== 1. Normalisieren ===\n";

	mmm_es_assert( null === Mixmymeals_Recipe::normalise_eaten( null, 200 ), 'kein Wert = alles' );
	mmm_es_assert( null === Mixmymeals_Recipe::normalise_eaten( '', 200 ), 'leer = alles' );
	mmm_es_assert( 0.0 === Mixmymeals_Recipe::normalise_eaten( '0', 200 ), '0 ist eine Aussage: nichts' );
	mmm_es_assert( 20.5 === Mixmymeals_Recipe::normalise_eaten( '20,5', 200 ), 'Dezimalkomma' );
	mmm_es_assert( null === Mixmymeals_Recipe::normalise_eaten( 200, 200 ), 'so viel wie die Menge: nicht gespeichert' );
	mmm_es_assert( null === Mixmymeals_Recipe::normalise_eaten( 300, 200 ), 'mehr als die Menge: nicht gespeichert' );
	mmm_es_assert( null === Mixmymeals_Recipe::normalise_eaten( -5, 200 ), 'negativ: nicht angegeben' );
	mmm_es_assert( null === Mixmymeals_Recipe::normalise_eaten( 'viel', 200 ), 'Text: nicht angegeben' );
	mmm_es_assert( mmm_es_near( 0.1, Mixmymeals_Recipe::eaten_share( array( 'amount' => 200, 'eaten' => 20 ) ) ), 'Anteil 20 von 200' );
	mmm_es_assert( 1.0 === Mixmymeals_Recipe::eaten_share( array( 'amount' => 200, 'eaten' => 900 ) ), 'Anteil liest am Speicher vorbei Geschriebenes neu' );

	echo "\n=== 2. Rezept ===\n";

	$oil = mmm_es_post( array( 'post_type' => 'mmm_ingredient', 'post_title' => 'T Frittieröl' ) );
	$o   = new Mixmymeals_Ingredient( $oil );
	$o->set_nutrition( array( 'calories_100' => 900, 'fat' => 100, 'saturates' => 10, 'carbs' => 0, 'sugar' => 0, 'protein' => 0, 'fiber' => 0, 'salt' => 0 ) );
	$o->set_price_per_100g( 1.0 );

	$ml = mmm_es_post( array( 'post_type' => 'mmm_ingr_unit', 'post_title' => 'ml', 'post_parent' => $oil ) );
	( new Mixmymeals_Ingredient_Amount( $ml ) )->set_weight( 1.0 );

	$potato = mmm_es_post( array( 'post_type' => 'mmm_ingredient', 'post_title' => 'T Kartoffel' ) );
	$p      = new Mixmymeals_Ingredient( $potato );
	$p->set_nutrition( array( 'calories_100' => 80, 'fat' => 0.1, 'saturates' => 0, 'carbs' => 17, 'sugar' => 1, 'protein' => 2, 'fiber' => 2, 'salt' => 0 ) );
	$p->set_price_per_100g( 0.2 );

	$recipe = mmm_es_post( array( 'post_type' => 'mmm_recipe', 'post_title' => 'T Pommes' ) );
	update_post_meta( $recipe, '_mmm_servings', 2 );
	$r = new Mixmymeals_Recipe( $recipe );

	$steps = static function ( $eaten ) use ( $oil, $ml, $potato ): array {
		$oil_row = array( 'id' => $oil, 'amount' => 200, 'amount_id' => $ml );
		if ( null !== $eaten ) {
			$oil_row['eaten'] = $eaten;
		}
		return array(
			array(
				'title'       => 'Frittieren',
				'description' => 'x',
				'ingredients' => array(
					array( 'id' => $potato, 'amount' => 400, 'amount_id' => 0 ),
					$oil_row,
				),
			),
		);
	};

	$r->set_steps( $steps( null ) );
	$all      = $r->calculate_nutrition_per_serving();
	$all_cost = $r->calculate_cost_per_serving();
	mmm_es_assert( ! array_key_exists( 'eaten', $r->get_steps()[0]['ingredients'][1] ), 'ohne Angabe kein Schlüssel' );
	mmm_es_assert( mmm_es_near( 300.0, $all['weight_per_serving'] ), 'alles gegessen: 600 g / 2' );

	$r->set_steps( $steps( 20 ) );
	mmm_es_assert( 20.0 === (float) $r->get_steps()[0]['ingredients'][1]['eaten'], 'gespeichert: 20' );

	$part = $r->calculate_nutrition_per_serving();
	// Kartoffel 400 g = 320 kcal, Öl 20 g = 180 kcal; zwei Portionen.
	mmm_es_assert( mmm_es_near( 250.0, $part['calories'] ), 'Energie aus 20 ml Öl: 250 kcal je Portion' );
	mmm_es_assert( mmm_es_near( ( 0.4 + 20 ) / 2, $part['fat'] ), 'Fett aus 20 ml Öl' );
	mmm_es_assert( mmm_es_near( 210.0, $part['weight_per_serving'] ), 'Gewicht: 420 g / 2' );
	mmm_es_assert( mmm_es_near( $all_cost, $r->calculate_cost_per_serving() ), 'Kosten: die volle Menge' );

	$per_100g = $r->calculate_nutrition_per_100g();
	mmm_es_assert( mmm_es_near( 500 / 420 * 100, $per_100g['calories'] ), 'pro 100 g über das gegessene Gewicht' );

	$coverage = $r->nutrition_coverage();
	mmm_es_assert( mmm_es_near( 420.0, $coverage['weight'] ), 'Abdeckung misst das gegessene Gewicht' );

	$rows = $r->get_ingredients_scaled( 1.0 );
	mmm_es_assert( mmm_es_near( 200.0, $rows[1]['weight_g'] ) && mmm_es_near( 20.0, $rows[1]['eaten_g'] ), 'Zeile: weight_g voll, eaten_g gegessen' );

	$rows = $r->get_ingredients_scaled( 0.5 );
	mmm_es_assert( mmm_es_near( 10.0, $rows[1]['eaten_g'] ), 'skaliert: der Anteil bleibt' );

	$r->set_steps( $steps( 0 ) );
	$none = $r->calculate_nutrition_per_serving();
	mmm_es_assert( 0.0 === (float) $r->get_steps()[0]['ingredients'][1]['eaten'], '0 bleibt gespeichert' );
	mmm_es_assert( mmm_es_near( 160.0, $none['calories'] ), '0: Öl zählt gar nicht' );
	mmm_es_assert( mmm_es_near( 400.0, $r->nutrition_coverage()['weight'] ), '0: auch nicht in der Abdeckung' );

	echo "\n=== 3. Anzeige ===\n";

	$r->set_steps( $steps( 20 ) );
	$list = do_shortcode( '[mmm_recipe_ingredients post_id="' . $recipe . '"]' );
	mmm_es_assert( 1 === preg_match( '/class="mmm-ingredient-eaten">\([^)]*20 ml[^)]*\)/u', $list ), 'Zutatenliste: „(davon 20 ml …)“' );
	mmm_es_assert( 1 === substr_count( $list, 'mmm-ingredient-eaten' ), 'nur beim Öl' );

	$r->set_steps( $steps( 0 ) );
	$list = do_shortcode( '[mmm_recipe_ingredients post_id="' . $recipe . '"]' );
	mmm_es_assert( 1 === substr_count( $list, 'mmm-ingredient-eaten' ) && false === strpos( $list, '(davon  ' ), '0: eigener Wortlaut' );

	echo "\n=== 3b. Fußnote unter der Nährwerttabelle ===\n";

	$r->set_steps( $steps( 20 ) );
	$eaten = $r->get_eaten_ingredients();
	mmm_es_assert( 1 === count( $eaten ) && 'T Frittieröl' === $eaten[0]['name'], 'nur das Öl ist teils verzehrt' );
	mmm_es_assert( false !== strpos( $eaten[0]['eaten'], '20 ml' ) && false !== strpos( $eaten[0]['amount'], '200 ml' ), 'mit 20 ml von 200 ml' );

	$table = do_shortcode( '[mmm_nutrition_table_for_a_single_recipe post_id="' . $recipe . '"]' );
	mmm_es_assert( 1 === preg_match( '/mmm-nutri-note--eaten">\s*[¹²³⁴⁵⁶⁷⁸⁹⁰]+ [^<]*T Frittieröl[^<]*20 ml[^<]*200 ml/u', $table ), 'Rezepttabelle: Fußnote nennt Öl, 20 ml von 200 ml' );
	mmm_es_assert( 1 === preg_match( '/mmm-nutri-table__col--label">[^<]*[¹²³⁴⁵⁶⁷⁸⁹⁰]</u', $table ), 'Zeichen an der ersten Spalte' );

	$mmm_es_option = get_option( Mixmymeals_Nutrition_Table::OPTION_PREFIX . 'recipe', false );
	update_option( Mixmymeals_Nutrition_Table::OPTION_PREFIX . 'recipe', Mixmymeals_Nutrition_Table::sanitize( 'recipe', array( 'cooked_note' => '1', 'columns' => array( 'serving' => array( 'show' => '1' ), 'per_100g' => array( 'show' => '1' ) ) ) ) );
	$table = do_shortcode( '[mmm_nutrition_table_for_a_single_recipe post_id="' . $recipe . '"]' );
	mmm_es_assert( false === strpos( $table, 'mmm-nutri-note--eaten' ), 'Schalter aus: keine Fußnote' );
	update_option( Mixmymeals_Nutrition_Table::OPTION_PREFIX . 'recipe', array( 'columns' => array( 'serving' => array( 'show' => '1' ) ) ) );
	mmm_es_assert( true === Mixmymeals_Nutrition_Table::config( 'recipe' )['eaten_note'], 'vor dem Schalter gespeicherte Option: an' );
	if ( false === $mmm_es_option ) {
		delete_option( Mixmymeals_Nutrition_Table::OPTION_PREFIX . 'recipe' );
	} else {
		update_option( Mixmymeals_Nutrition_Table::OPTION_PREFIX . 'recipe', $mmm_es_option );
	}

	// Zwei Hinweise an einer Spalte: hochgestellt getrennt, kein Grundlinien-Komma.
	Mixmymeals_Nutrition_Table::reset_note_numbers();
	$mmm_es_fn = Mixmymeals_Nutrition_Table::footnotes(
		array( 'columns' => array( 'per_100g' => 'x' ), 'cooked_note' => true ),
		array( array( 'name' => 'T', 'factor' => 2.0 ) ),
		array( 'light' => 'Ampel' )
	);
	mmm_es_assert( '¹,²' === ( $mmm_es_fn['marks']['per_100g'] ?? '' ), 'zwei Zeichen an einer Spalte: „¹,²“' );
	mmm_es_assert( 'x¹<sup class="mmm-nutri-mark-sep">,</sup>²' === Mixmymeals_Nutrition_Table::heading_html( 'x¹,²' ), 'Spaltenkopf: Komma hochgestellt' );
	mmm_es_assert( "x¹\u{2009}²" === Mixmymeals_Nutrition_Table::heading_attr( 'x¹,²' ), 'data-label: schmales Leerzeichen statt Komma' );
	mmm_es_assert( 'Pro 100 g, gegart¹' === Mixmymeals_Nutrition_Table::heading_html( 'Pro 100 g, gegart¹' ), 'Komma im Text bleibt unten' );

	$r->set_steps( $steps( 0 ) );
	$eaten = $r->get_eaten_ingredients();
	mmm_es_assert( '' === $eaten[0]['eaten'], '0: kein verzehrter Teil' );
	mmm_es_assert( false !== strpos( Mixmymeals_Nutrition_Table::eaten_note( $eaten ), 'T Frittieröl' ), '0: Fußnote nennt die Zutat' );

	$r->set_steps( $steps( null ) );
	mmm_es_assert( array() === $r->get_eaten_ingredients(), 'alles gegessen: nichts zu nennen' );
	$table = do_shortcode( '[mmm_nutrition_table_for_a_single_recipe post_id="' . $recipe . '"]' );
	mmm_es_assert( false === strpos( $table, 'mmm-nutri-note--eaten' ), 'alles gegessen: keine Fußnote' );

	mmm_es_assert( '(davon 20 ml verzehrt)' === Mixmymeals_Shortcodes::eaten_text( array( 'ml' => array( 'amount' => 200, 'eaten' => 20, 'weight' => 20 ) ) ) || 'de_DE' !== determine_locale(), 'Wortlaut für den Printer' );
	mmm_es_assert( '' === Mixmymeals_Shortcodes::eaten_text( array( 'ml' => array( 'amount' => 200, 'eaten' => 200, 'weight' => 200 ) ) ), 'alles gegessen: kein Text' );

	echo "\n=== 4. Plan ===\n";

	$r->set_steps( $steps( 20 ) );

	$plan = mmm_es_post( array( 'post_type' => 'mmm_meal_plan', 'post_title' => 'T Plan' ) );
	update_post_meta( $plan, 'start_day', 1 );
	update_post_meta( $plan, 'end_day', 1 );
	$meal = mmm_es_post( array( 'post_type' => 'mmm_meal', 'post_title' => 'T Mahlzeit', 'post_parent' => $plan ) );
	$m    = new Mixmymeals_Meal( $meal );
	$m->set_recipe_id( $recipe );
	$m->set_servings( 2 );
	$m->set_day( 1 );

	$table = do_shortcode( '[mmm_nutrition_overview_for_a_single_meal_plan meal_plan_id="' . $plan . '"]' );
	mmm_es_assert( 1 === substr_count( $table, 'mmm-nutri-note--eaten' ), 'Plantabelle: Fußnote einmal' );

	$GLOBALS['post'] = get_post( $meal ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the meal table reads the current post.
	setup_postdata( $GLOBALS['post'] );
	$table = do_shortcode( '[mmm_meal_nutrition_table_for_a_single_meal]' );
	wp_reset_postdata();
	mmm_es_assert( false !== strpos( $table, 'mmm-nutri-note--eaten' ), 'Mahlzeittabelle: Fußnote' );

	$mp   = new Mixmymeals_Meal_Plan( $plan );
	$line = mmm_es_line( $mp->calc_shopping_list(), $oil );
	mmm_es_assert( null !== $line && mmm_es_near( 200.0, (float) $line['total_weight'] ), 'Einkaufsliste: 200 ml Öl' );

	$weights = $mp->get_ingredient_portion_weights();
	mmm_es_assert( mmm_es_near( 10.0, (float) ( $weights[ $oil ]['grams_person'] ?? 0 ) ), 'Portionsgewicht für den Produktvergleich: gegessene 10 g' );

	echo "\n=== 4b. PDF (Printer) ===\n";

	if ( class_exists( 'Mixmymeals_Printer_Plan_PDF' ) ) {
		list( $mmm_es_doc, $mmm_es_settings ) = Mixmymeals_Printer_Plan_PDF::build( $plan );

		$mmm_es_recipe = (array) ( array_values( (array) $mmm_es_doc['recipes'] )[0] ?? array() );
		$mmm_es_oil    = null;
		foreach ( (array) ( $mmm_es_recipe['ingredients'] ?? array() ) as $mmm_es_line ) {
			if ( 'T Frittieröl' === $mmm_es_line['name'] ) {
				$mmm_es_oil = $mmm_es_line;
			}
		}
		mmm_es_assert( null !== $mmm_es_oil && false !== strpos( (string) $mmm_es_oil['eaten'], '20 ml' ), 'PDF-Zutat: „davon 20 ml …“' );
		mmm_es_assert( false !== strpos( (string) ( $mmm_es_recipe['eaten_note'] ?? '' ), 'T Frittieröl' ), 'PDF-Rezept: Hinweis unter den Nährwerten' );
		mmm_es_assert( false !== strpos( (string) ( $mmm_es_doc['nutrition']['eaten_note'] ?? '' ), 'T Frittieröl' ), 'PDF-Plan: Hinweis unter den Nährwerten' );

		$mmm_es_html = Mixmymeals_Printer_Renderer::html( $mmm_es_doc, $mmm_es_settings );
		mmm_es_assert( false !== strpos( $mmm_es_html, 'class="mmp-eaten"' ), 'PDF-HTML: Zutat gekennzeichnet' );
		mmm_es_assert( false !== strpos( $mmm_es_html, 'mmp-note--eaten' ), 'PDF-HTML: Hinweis gedruckt' );
	} else {
		echo "     (Printer nicht aktiv, übersprungen)\n";
	}

	echo "\n=== 5. Speichern im Editor (Rundweg durch den Callback) ===\n";

	$meta  = new Mixmymeals_Post_Meta();
	$_POST = array(
		'mmm_recipe_steps_meta_box_nonce' => wp_create_nonce( 'mmm_recipe_steps_meta_box_action' ),
		'mmm_servings'                    => '2',
		'mmm_recipe_steps'                => array(
			array(
				'title'       => 'Frittieren',
				'description' => 'x',
				'ingredients' => array(
					array( 'id' => (string) $potato, 'amount' => '400', 'amount_id' => '', 'eaten' => '' ),
					array( 'id' => (string) $oil, 'amount' => '200', 'amount_id' => (string) $ml, 'eaten' => '25' ),
				),
			),
		),
	);
	$meta->save_recipe_steps_meta_box( $recipe );
	$_POST  = array();
	$stored = $r->get_steps()[0]['ingredients'];
	mmm_es_assert( 25.0 === (float) ( $stored[1]['eaten'] ?? -1 ), 'Callback reicht „davon verzehrt“ durch' );
	mmm_es_assert( ! array_key_exists( 'eaten', $stored[0] ), 'leeres Feld: kein Schlüssel' );

	ob_start();
	$meta->render_recipe_steps_meta_box_content( get_post( $recipe ) );
	$html = ob_get_clean();
	mmm_es_assert( 1 === preg_match( '/name="mmm_recipe_steps\[0\]\[ingredients\]\[1\]\[eaten\]" value="25"/', $html ), 'Editor zeigt den Wert' );
	mmm_es_assert( false !== strpos( $html, 'class="ingredient-eaten-input" value=""' ), 'Vorlage trägt das Feld ohne Namen' );
	mmm_es_assert( 0 === preg_match( '/ingredient-eaten-input[^>]*small-text|small-text[^>]*ingredient-eaten-input/', $html ), 'Feld ohne small-text (Anker des Einheiten-AJAX)' );

	echo "\n=== 6. REST ===\n";

	$request = new WP_REST_Request( 'POST', '/mixmymeals/v1/recipes/' . $recipe );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( array( 'steps' => $steps( 30 ) ) ) );
	$res = rest_get_server()->dispatch( $request );
	mmm_es_assert( 200 === $res->get_status(), 'REST nimmt eaten an' );
	$data = $res->get_data();
	mmm_es_assert( 30.0 === (float) ( $data['steps'][0]['ingredients'][1]['eaten'] ?? -1 ), 'REST liest eaten zurück' );

	// Die Route prüft verschachtelte Schritte nicht gegen ihr Schema;
	// set_steps() verwirft, was keine Menge ist.
	$request->set_body( wp_json_encode( array( 'steps' => $steps( -3 ) ) ) );
	rest_get_server()->dispatch( $request );
	mmm_es_assert( ! array_key_exists( 'eaten', $r->get_steps()[0]['ingredients'][1] ), 'REST: negativ wird nicht gespeichert (= alles)' );

} finally {

	foreach ( array_reverse( $GLOBALS['MMM_ES_TRASH'] ) as $trash_id ) {
		wp_delete_post( $trash_id, true );
	}
}

printf( "\n%d ok, %d fehlgeschlagen\n", $GLOBALS['MMM_ES_PASS'], $GLOBALS['MMM_ES_FAIL'] );
