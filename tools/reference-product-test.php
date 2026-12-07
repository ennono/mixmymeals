<?php
/**
 * Prüft die Wahl des Referenzprodukts auf dem Zutatenbildschirm.
 *
 * Jedes Produkt trägt ein Radio in der Gruppe mmm_products_reference. Ein
 * gewähltes Radio lässt sich im Browser nicht wieder abwählen, und bis 3.48
 * gab es keine Option mit dem Wert 0 — wer einmal ein Produkt als Referenz
 * gesetzt hatte, kam an die eigenen Werte der Zutat nicht mehr heran. Der
 * Rundlauf geht durch Rendern und save_ingredient_products(), so wie das
 * Formular es täte.
 *
 * wp --require=<dbhost.php> eval-file \
 *    wp-content/plugins/mixmymeals/tools/reference-product-test.php
 *
 * @package MixMyMeals
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Zaehler in $GLOBALS: eval-file laeuft in einem Funktionsgeltungsbereich.
$GLOBALS['MMM_REF_PASS'] = 0;
$GLOBALS['MMM_REF_FAIL'] = 0;
$GLOBALS['MMM_REF_META'] = new Mixmymeals_Post_Meta();

/**
 * Eine Zusicherung.
 *
 * @param bool   $ok    Ergebnis.
 * @param string $label Beschreibung.
 * @return void
 */
function mmm_ref_assert( bool $ok, string $label ): void {
	if ( $ok ) {
		++$GLOBALS['MMM_REF_PASS'];
		echo "ok   $label\n";
		return;
	}
	++$GLOBALS['MMM_REF_FAIL'];
	echo "FAIL $label\n";
}

/**
 * Rendert die Produkte-Box einer Zutat.
 *
 * @param int $ingredient_id Zutat.
 * @return string
 */
function mmm_ref_render( int $ingredient_id ): string {
	ob_start();
	$GLOBALS['MMM_REF_META']->render_ingredient_products_meta_box_content( get_post( $ingredient_id ) );
	return (string) ob_get_clean();
}

/**
 * Ob das Radio mit diesem Wert angehakt ist.
 *
 * @param string $html  Markup.
 * @param int    $value Wert des Radios.
 * @return bool
 */
function mmm_ref_checked( string $html, int $value ): bool {
	return (bool) preg_match(
		'/<input type="radio" name="mmm_products_reference" value="' . $value . '"[^>]*\schecked=/',
		$html
	);
}

/**
 * Speichert die Box so, wie das Formular sie absendet.
 *
 * @param int      $ingredient_id Zutat.
 * @param int|null $reference     Gewaehltes Radio, null = keines gesendet.
 * @return void
 */
function mmm_ref_save( int $ingredient_id, ?int $reference ): void {
	$_POST                                  = array();
	$_POST['mmm_ingredient_products_nonce'] = wp_create_nonce( 'mmm_ingredient_products_meta_box' );
	if ( null !== $reference ) {
		$_POST['mmm_products_reference'] = (string) $reference;
	}
	$GLOBALS['MMM_REF_META']->save_ingredient_products( $ingredient_id );
	$_POST = array();
}

wp_set_current_user( 1 );

$ing = wp_insert_post(
	array(
		'post_type'   => 'mmm_ingredient',
		'post_title'  => 'ZZ Referenztest',
		'post_status' => 'publish',
	)
);
$pkt = wp_insert_post(
	array(
		'post_type'   => 'mmm_product',
		'post_title'  => 'ZZ Paket',
		'post_status' => 'publish',
		'post_parent' => $ing,
	)
);
( new Mixmymeals_Product( $pkt ) )->set_brand( 'ZZ' );

echo "-- 1. Ohne Referenz ist die Option der Zutat gewaehlt\n";
$html = mmm_ref_render( $ing );
mmm_ref_assert( false !== strpos( $html, 'name="mmm_products_reference" value="0"' ), 'es gibt ein Radio mit dem Wert 0' );
mmm_ref_assert( mmm_ref_checked( $html, 0 ), 'und es ist angehakt' );
mmm_ref_assert( ! mmm_ref_checked( $html, $pkt ), 'das Produkt nicht' );

echo "\n-- 2. Produkt als Referenz waehlen\n";
mmm_ref_save( $ing, $pkt );
mmm_ref_assert( $pkt === Mixmymeals_Product::get_reference_id( $ing ), 'die Referenz ist gesetzt' );
$html = mmm_ref_render( $ing );
mmm_ref_assert( mmm_ref_checked( $html, $pkt ), 'das Produkt-Radio ist angehakt' );
mmm_ref_assert( ! mmm_ref_checked( $html, 0 ), 'das der Zutat nicht' );

echo "\n-- 3. Zurueck zu den eigenen Werten der Zutat\n";
mmm_ref_save( $ing, 0 );
mmm_ref_assert( 0 === Mixmymeals_Product::get_reference_id( $ing ), 'die Referenz ist geloescht' );
mmm_ref_assert( mmm_ref_checked( mmm_ref_render( $ing ), 0 ), 'und die Zutat ist wieder gewaehlt' );

echo "\n-- 4. Nährwerte ganz oder gar nicht (BUS-135)\n";
$mmm_i = new Mixmymeals_Ingredient( $ing );
$mmm_i->set_nutrition(
	array(
		'calories_100' => 60,
		'fat'          => 3.5,
		'saturates'    => 2.0,
		'carbs'        => 4.8,
		'sugar'        => 4.8,
		'fiber'        => 0,
		'protein'      => 3.3,
		'salt'         => 0.1,
	)
);
$mmm_p = new Mixmymeals_Product( $pkt );
mmm_ref_assert( ! Mixmymeals_Ingredient::product_supplies_nutrition( $pkt ), 'Produkt ohne Werte liefert keine Nährwerte' );
mmm_ref_save( $ing, $pkt );
mmm_ref_assert( 3.5 === $mmm_i->get_nutrition()['fat'] && 60.0 === $mmm_i->get_nutrition()['calories_100'], 'Produkt ohne Werte: die Werte der Zutat gelten weiter' );
$mmm_p->set_nutrition(
	array(
		'calories_100' => 64,
		'saturates'    => 2.2,
	)
);
mmm_ref_assert( Mixmymeals_Ingredient::product_supplies_nutrition( $pkt ), 'Produkt mit kcal und gesättigten liefert die Nährwerte' );
$mmm_n = $mmm_i->get_nutrition();
mmm_ref_assert( 64.0 === $mmm_n['calories_100'] && 2.2 === $mmm_n['saturates'], 'die beiden genannten Werte gelten' );
mmm_ref_assert( null === $mmm_n['fat'] && null === $mmm_n['carbs'] && null === $mmm_n['sugar'] && null === $mmm_n['fiber'] && null === $mmm_n['protein'] && null === $mmm_n['salt'], 'die übrigen sechs sind null, nicht die der Zutat' );
mmm_ref_assert( 3.5 === $mmm_i->get_nutrition_with_product( 0 )['fat'], 'die eigenen Werte bleiben gespeichert' );
mmm_ref_save( $ing, 0 );
mmm_ref_assert( 0.1 === $mmm_i->get_nutrition()['salt'], 'ohne Referenz wieder die eigenen' );
$mmm_pin = $mmm_i->get_nutrition_pinned( $pkt );
mmm_ref_assert( 64.0 === $mmm_pin['calories_100'] && null === $mmm_pin['fat'], 'ein Pin verhält sich genauso' );

echo "\n-- 5. Nährwertfelder der Zutat: eigene Ebene, ausgegraut (BUS-136)\n";

/**
 * Rendert den Nährwert-Kasten und schickt ihn ab wie ein Browser:
 * deaktivierte Felder fehlen im POST.
 *
 * @param int $ingredient_id Zutat.
 * @return array{html:string, post:array<string,string>}
 */
function mmm_ref_nutrition_round_trip( int $ingredient_id ): array {
	ob_start();
	$GLOBALS['MMM_REF_META']->render_ingredient_meta_box_content( get_post( $ingredient_id ) );
	$html = (string) ob_get_clean();

	$post = array();
	preg_match_all( '/<input[^>]*name="(rmm_(?!ingredient_meta_nonce)[a-z_0-9]+)"[^>]*>/', $html, $m, PREG_SET_ORDER );
	foreach ( $m as $input ) {
		if ( preg_match( '/\sdisabled[\s>=]/', $input[0] ) ) {
			continue;
		}
		preg_match( '/value="([^"]*)"/', $input[0], $v );
		$post[ $input[1] ] = $v[1] ?? '';
	}

	$_POST = $post + array( 'mmm_ingredient_amounts_meta_nonce' => wp_create_nonce( 'mmm_ingredient_amounts_meta_box' ) );
	$GLOBALS['MMM_REF_META']->save_ingredient_meta( $ingredient_id );
	$_POST = array();

	return array(
		'html' => $html,
		'post' => $post,
	);
}

$mmm_own = $mmm_i->get_nutrition_with_product( 0 );
$mmm_rt  = mmm_ref_nutrition_round_trip( $ing );
mmm_ref_assert( 8 === count( $mmm_rt['post'] ), 'ohne Referenz: alle acht Felder frei und gesendet' );
mmm_ref_assert( 1 === preg_match( '/<p class="mmm-nutrition-supplied[^"]*"[^>]*hidden/', $mmm_rt['html'] ), 'ohne Referenz: Hinweis verborgen' );
mmm_ref_assert( $mmm_own === $mmm_i->get_nutrition_with_product( 0 ), 'ohne Referenz: Speichern ändert nichts' );

mmm_ref_save( $ing, $pkt );
$mmm_rt = mmm_ref_nutrition_round_trip( $ing );
mmm_ref_assert( 1 === preg_match( '/name="rmm_fat"[^>]*value="3.5"/', $mmm_rt['html'] ), 'mit Referenz: das Feld zeigt den eigenen Wert (3,5), nicht den des Produkts' );
mmm_ref_assert( 8 === preg_match_all( '/class="small-text mmm-own-nutrition-input" disabled/', $mmm_rt['html'] ), 'mit Referenz: acht Felder disabled' );
mmm_ref_assert( array() === $mmm_rt['post'], 'mit Referenz: nichts gesendet' );
mmm_ref_assert( false !== strpos( $mmm_rt['html'], 'ZZ ZZ Paket' ) && 0 === preg_match( '/<p class="mmm-nutrition-supplied[^"]*"[^>]*hidden/', $mmm_rt['html'] ), 'mit Referenz: Hinweis nennt das Produkt' );
mmm_ref_assert( $mmm_own === $mmm_i->get_nutrition_with_product( 0 ), 'mit Referenz: Speichern ändert die eigenen Werte nicht' );
$mmm_box = mmm_ref_render( $ing );
mmm_ref_assert( 1 === preg_match( '/value="' . $pkt . '" data-supplies-nutrition="1" data-label="ZZ ZZ Paket"/', $mmm_box ) && false !== strpos( $mmm_box, 'value="0" data-supplies-nutrition="0"' ), 'Radios tragen, ob sie Nährwerte liefern' );

$mmm_p->set_nutrition(
	array(
		'calories_100' => null,
		'saturates'    => null,
	)
);
$mmm_rt = mmm_ref_nutrition_round_trip( $ing );
mmm_ref_assert( 8 === count( $mmm_rt['post'] ), 'Referenz ohne Nährwerte: Felder frei' );

wp_delete_post( $pkt, true );
wp_delete_post( $ing, true );

echo "\n=== Ergebnis ===\n";
printf( "  %d bestanden, %d fehlgeschlagen\n", $GLOBALS['MMM_REF_PASS'], $GLOBALS['MMM_REF_FAIL'] );
