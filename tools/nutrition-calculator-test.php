<?php
/**
 * Prüft den Nährstoffrechner der Mahlzeit ([mmm_meal_nutrition_calculator],
 * BUS-132): seine Zahlen kommen aus meal_nutrition_figures() (pro Portion des
 * Rezepts, mit gesättigten Fettsäuren), er nennt die Produkte, auf denen sie
 * beruhen, und die Differenzen anderer Produkte pro Gramm aus
 * calc_product_impact().
 *
 * Läuft gegen eine echte Installation, legt eigene Posts und zwei Diät-Terme
 * an und löscht alles wieder. Alles heißt „ZZ …“.
 *
 * wp --require=<dbhost.php> eval-file \
 *    wp-content/plugins/mixmymeals/tools/nutrition-calculator-test.php
 *
 * @package MixMyMeals
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$GLOBALS['MMM_NC_PASS']  = 0;
$GLOBALS['MMM_NC_FAIL']  = 0;
$GLOBALS['MMM_NC_TRASH'] = array();
$GLOBALS['MMM_NC_TERMS'] = array();

/**
 * Eine Zusicherung.
 *
 * @param bool   $ok    Ergebnis.
 * @param string $label Beschreibung.
 * @return void
 */
function mmm_nc_assert( bool $ok, string $label ): void {
	if ( $ok ) {
		++$GLOBALS['MMM_NC_PASS'];
		echo "ok   $label\n";
		return;
	}
	++$GLOBALS['MMM_NC_FAIL'];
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
function mmm_nc_post( string $type, string $title, int $parent = 0 ): int {
	$id = (int) wp_insert_post(
		array(
			'post_type'   => $type,
			'post_title'  => $title,
			'post_status' => 'publish',
			'post_parent' => $parent,
		)
	);

	$GLOBALS['MMM_NC_TRASH'][] = $id;

	return $id;
}

/**
 * Ein Produkt mit Marke ZZ, Nährwerten und Ernährungsform.
 *
 * @param int    $ingredient Zutat.
 * @param string $title      Titel.
 * @param array  $nutrition  Nährwerte.
 * @param string $diet       Diät-Slug oder ''.
 * @return int
 */
function mmm_nc_product( int $ingredient, string $title, array $nutrition, string $diet ): int {
	$id  = mmm_nc_post( 'mmm_product', $title, $ingredient );
	$obj = new Mixmymeals_Product( $id );
	$obj->set_brand( 'ZZ' );
	$obj->set_nutrition( $nutrition );
	if ( '' !== $diet ) {
		Mixmymeals_Diet::set_for_post( $id, array( $diet ) );
	}
	return $id;
}

/**
 * Ein Attribut aus dem Markup, entschlüsselt.
 *
 * @param string $html Markup.
 * @param string $name Attributname.
 * @return string|null
 */
function mmm_nc_attr( string $html, string $name ): ?string {
	return preg_match( '/\s' . preg_quote( $name, '/' ) . '="([^"]*)"/', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : null;
}

/**
 * Die Differenzen pro Gramm je Produktname.
 *
 * @param string $html Markup des Rechners.
 * @return array<string, array<string,float>>
 */
function mmm_nc_alternatives( string $html ): array {
	$out = array();
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	$xp = new DOMXPath( $doc );
	foreach ( $xp->query( '//table[contains(@class,"alternatives-table")]' ) as $table ) {
		$names = array();
		foreach ( $xp->query( './/thead//th', $table ) as $th ) {
			$names[]                     = trim( $th->textContent );
			$out[ trim( $th->textContent ) ] = array();
		}
		foreach ( $xp->query( './/tbody/tr', $table ) as $tr ) {
			foreach ( $xp->query( './td', $tr ) as $i => $td ) {
				if ( $td->hasAttribute( 'data-per-gram' ) ) {
					$out[ $names[ $i ] ][ $td->getAttribute( 'data-figure' ) ] = (float) $td->getAttribute( 'data-per-gram' );
				}
			}
		}
	}
	return $out;
}

/**
 * Nahe genug.
 *
 * @param float $a Wert.
 * @param float $b Wert.
 * @return bool
 */
function mmm_nc_near( float $a, float $b ): bool {
	return abs( $a - $b ) < 0.001;
}

wp_set_current_user( 1 );

try {

	echo "-- 0. Diäten als Terme\n";

	$veg = get_term_by( 'slug', 'zz-nc-vegetarisch', 'mmm_diet' );
	if ( ! $veg ) {
		$veg                       = (object) wp_insert_term( 'ZZ NC Vegetarisch', 'mmm_diet', array( 'slug' => 'zz-nc-vegetarisch' ) );
		$GLOBALS['MMM_NC_TERMS'][] = (int) $veg->term_id;
	}
	$vgn = get_term_by( 'slug', 'zz-nc-vegan', 'mmm_diet' );
	if ( ! $vgn ) {
		$vgn                       = (object) wp_insert_term( 'ZZ NC Vegan', 'mmm_diet', array( 'slug' => 'zz-nc-vegan', 'parent' => (int) $veg->term_id ) );
		$GLOBALS['MMM_NC_TERMS'][] = (int) $vgn->term_id;
	}
	update_term_meta( (int) $veg->term_id, '_mmm_diet_axis', 'diet' );
	Mixmymeals_Diet::reset_types();
	$VEGAN = 'zz-nc-vegan';

	echo "\n-- 1. Ein Frühstück aus Joghurt und Haferflocken\n";

	$joghurt = mmm_nc_post( 'mmm_ingredient', 'ZZ Joghurt' );
	( new Mixmymeals_Ingredient( $joghurt ) )->set_nutrition( array( 'calories_100' => 60, 'fat' => 3, 'saturates' => 2 ) );
	$kuh  = mmm_nc_product( $joghurt, 'Kuhjoghurt', array( 'calories_100' => 100, 'fat' => 5, 'saturates' => 3 ), '' );
	$soja = mmm_nc_product( $joghurt, 'Sojajoghurt', array( 'calories_100' => 50, 'fat' => 1, 'saturates' => 0.5 ), $VEGAN );
	$kok  = mmm_nc_product( $joghurt, 'Kokosjoghurt', array( 'calories_100' => 80, 'fat' => 4, 'saturates' => 3.5 ), $VEGAN );
	Mixmymeals_Product::set_reference_id( $joghurt, $kuh );

	$hafer = mmm_nc_post( 'mmm_ingredient', 'ZZ Haferflocken' );
	( new Mixmymeals_Ingredient( $hafer ) )->set_nutrition( array( 'calories_100' => 370, 'fat' => 7, 'saturates' => 1.2 ) );
	Mixmymeals_Diet::set_for_post( $hafer, array( $VEGAN ) );
	$zart = mmm_nc_product( $hafer, 'Zarte Flocken', array( 'calories_100' => 372, 'fat' => 7, 'saturates' => 1.3 ), $VEGAN );

	$recipe_id = mmm_nc_post( 'mmm_recipe', 'ZZ Müsli' );
	$recipe    = new Mixmymeals_Recipe( $recipe_id );
	$recipe->set_servings( 2 );
	$recipe->set_steps(
		array(
			array(
				'title'       => 'Mischen',
				'description' => 'Alles in eine Schüssel.',
				'ingredients' => array(
					array( 'id' => $joghurt, 'amount' => 300 ),
					array( 'id' => $hafer, 'amount' => 100, 'product_id' => $zart ),
				),
			),
		)
	);

	$plan_id = mmm_nc_post( 'mmm_meal_plan', 'ZZ Rechnerplan' );
	update_post_meta( $plan_id, 'start_day', 1 );
	update_post_meta( $plan_id, 'end_day', 1 );

	$meal = Mixmymeals_Meal::create( 'ZZ Müsli Mo', $plan_id );
	$GLOBALS['MMM_NC_TRASH'][] = $meal->get_id();
	$meal->set_recipe_id( $recipe_id );
	$meal->set_day( 1 );
	// Drei Portionen eines Rezepts für zwei: die Zahlen bleiben die pro Portion des Rezepts.
	$meal->set_servings( 3 );
	$meal->set_diet( Mixmymeals_Diet::NONE );

	echo "\n-- 2. Wie geschrieben\n";

	$html = do_shortcode( '[mmm_meal_nutrition_calculator meal_id="' . $meal->get_id() . '"]' );
	$per  = ( new Mixmymeals_Meal( $meal->get_id() ) )->get_recipe()->calculate_nutrition_per_serving();

	// 300 g Kuhjoghurt + 100 g Zarte Flocken, zwei Portionen.
	mmm_nc_assert( mmm_nc_near( 336.0, (float) $per['calories'] ), 'Referenz: 336 kcal pro Portion' );
	mmm_nc_assert( mmm_nc_near( (float) $per['calories'], (float) mmm_nc_attr( $html, 'data-calories' ) ), 'Rechner: Energie wie die Nährwerttabelle, nicht auf 3 Portionen skaliert' );
	mmm_nc_assert( mmm_nc_near( (float) $per['saturates'], (float) mmm_nc_attr( $html, 'data-saturates' ) ), 'Rechner: gesättigte Fettsäuren dabei' );
	mmm_nc_assert( mmm_nc_near( 200.0, (float) mmm_nc_attr( $html, 'data-total-weight' ) ), 'Rechner: 200 g pro Portion' );
	mmm_nc_assert( false !== strpos( $html, 'mmmm-meal-nutrition-calculator-saturates' ), 'Rechner: Zeile für gesättigte Fettsäuren' );

	mmm_nc_assert( 1 === preg_match( '/product-ingredient">ZZ Joghurt<\/span>\s*<span class="[^"]*product--reference">\s*<span[^>]*>ZZ Kuhjoghurt<\/span>/', $html ), 'Produkte: Joghurt als Referenzprodukt' );
	mmm_nc_assert( 1 === preg_match( '/product-ingredient">ZZ Haferflocken<\/span>\s*<span class="[^"]*product--pinned">\s*<span[^>]*>ZZ Zarte Flocken<\/span>/', $html ), 'Produkte: Haferflocken vom Rezept vorgegeben' );
	mmm_nc_assert( false === strpos( $html, 'product--open' ), 'Produkte: nichts offen' );

	$alt = mmm_nc_alternatives( $html );
	mmm_nc_assert( array( 'ZZ Sojajoghurt', 'ZZ Kokosjoghurt' ) === array_keys( $alt ), 'Alternativen: Soja und Kokos, nicht der Kuhjoghurt, nicht die vorgegebenen Flocken' );
	// (50 − 100) kcal × 150 g ÷ 100 = −75 kcal pro Portion, ÷ 200 g.
	mmm_nc_assert( mmm_nc_near( -0.375, (float) ( $alt['ZZ Sojajoghurt']['calories'] ?? 0 ) ), 'Alternativen: Soja −0,375 kcal pro Gramm' );
	mmm_nc_assert( ! isset( $alt['ZZ Sojajoghurt']['salt'] ), 'Alternativen: nicht angegebenes Salz fehlt, statt 0' );

	$impact = ( new Mixmymeals_Meal( $meal->get_id() ) )->get_recipe()->calc_product_impact();
	$delta  = null;
	foreach ( $impact[0]['products'] as $row ) {
		if ( $kok === $row['id'] ) {
			$delta = (float) $row['deltas']['fat'];
		}
	}
	mmm_nc_assert( null !== $delta && mmm_nc_near( $delta / 200, (float) ( $alt['ZZ Kokosjoghurt']['fat'] ?? 0 ) ), 'Alternativen: Produktvergleich pro Portion ÷ Portionsgewicht' );

	echo "\n-- 3. Vegan: zwei Joghurts kommen in Frage\n";

	$meal->set_diet( $VEGAN );
	$html = do_shortcode( '[mmm_meal_nutrition_calculator meal_id="' . $meal->get_id() . '"]' );
	$per  = ( new Mixmymeals_Meal( $meal->get_id() ) )->get_recipe()->calculate_nutrition_per_serving();

	mmm_nc_assert( mmm_nc_near( (float) $per['calories'], (float) mmm_nc_attr( $html, 'data-calories' ) ), 'vegan: Energie wie die Tabelle der Mahlzeit' );
	mmm_nc_assert( 1 === preg_match( '/product-ingredient">ZZ Joghurt<\/span>\s*<span class="[^"]*product--open">\s*<span[^>]*>ZZ Kokosjoghurt<\/span>/', $html ), 'vegan: offen, gerechnet mit dem ungünstigsten (Kokos)' );
	mmm_nc_assert( 1 === preg_match( '/(ungünstigsten|least favourable)[^<]*ZZ NC Vegan/u', $html ), 'vegan: als Annahme gekennzeichnet' );
	$alt = mmm_nc_alternatives( $html );
	mmm_nc_assert( array( 'ZZ Sojajoghurt' ) === array_keys( $alt ), 'vegan: Alternative nur der Sojajoghurt' );
	// (50 − 80) × 1,5 = −45 kcal pro Portion.
	mmm_nc_assert( mmm_nc_near( -45 / (float) $per['weight_per_serving'], (float) ( $alt['ZZ Sojajoghurt']['calories'] ?? 0 ) ), 'vegan: Differenz zum Kokosjoghurt' );
} finally {

	foreach ( array_reverse( $GLOBALS['MMM_NC_TRASH'] ) as $trash_id ) {
		wp_delete_post( $trash_id, true );
	}
	foreach ( $GLOBALS['MMM_NC_TERMS'] as $term_id ) {
		wp_delete_term( $term_id, 'mmm_diet' );
	}
	Mixmymeals_Diet::reset_types();
}

printf( "\n%d ok, %d fehlgeschlagen\n", $GLOBALS['MMM_NC_PASS'], $GLOBALS['MMM_NC_FAIL'] );
