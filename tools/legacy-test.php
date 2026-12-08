<?php
/**
 * Prüft die Messung alter Lesewege und alter Nullwerte (BUS-137, Release 1).
 *
 * Nur lesende /audit-Gruppen: legacy_reads_author (Scope recipes),
 * legacy_reads_diet, legacy_reads_indivisible und nutrition_legacy_zeros
 * (Scope ingredients). Legt eigene Posts an (Titel „T …“, Marke ZZ) und
 * löscht sie wieder.
 *
 * wp --require=<dbhost.php> eval-file \
 *    wp-content/plugins/mixmymeals/tools/legacy-test.php
 *
 * @package MixMyMeals
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$GLOBALS['MMM_LG_PASS']  = 0;
$GLOBALS['MMM_LG_FAIL']  = 0;
$GLOBALS['MMM_LG_TRASH'] = array();

/**
 * Eine Zusicherung.
 *
 * @param bool   $ok    Ergebnis.
 * @param string $label Beschreibung.
 * @return void
 */
function mmm_lg_assert( bool $ok, string $label ): void {
	if ( $ok ) {
		++$GLOBALS['MMM_LG_PASS'];
		echo "ok   $label\n";
		return;
	}
	++$GLOBALS['MMM_LG_FAIL'];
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
function mmm_lg_post( string $type, string $title, int $parent = 0 ): int {
	$id = (int) wp_insert_post(
		array(
			'post_type'   => $type,
			'post_title'  => $title,
			'post_status' => 'publish',
			'post_parent' => $parent,
		)
	);

	$GLOBALS['MMM_LG_TRASH'][] = $id;

	return $id;
}

/**
 * Die Gruppen eines /audit-Scopes.
 *
 * @param string $scope Scope.
 * @return array{groups: array, counts: array}
 */
function mmm_lg_audit( string $scope ): array {
	$request = new WP_REST_Request( 'GET', '/mixmymeals/v1/audit' );
	$request->set_param( 'scope', $scope );
	return rest_get_server()->dispatch( $request )->get_data();
}

/**
 * Einträge einer Gruppe nach ID.
 *
 * @param array  $data  /audit-Antwort.
 * @param string $group Gruppe.
 * @return array<int, array>
 */
function mmm_lg_by_id( array $data, string $group ): array {
	return array_column( $data['groups'][ $group ] ?? array(), null, 'id' );
}

wp_set_current_user( 1 );

echo "-- 1. Gruppen sind da, bestehende bleiben\n";

$ing_data = mmm_lg_audit( 'ingredients' );
$rec_data = mmm_lg_audit( 'recipes' );

foreach ( array( 'legacy_reads_diet', 'legacy_reads_indivisible', 'nutrition_legacy_zeros' ) as $mmm_key ) {
	mmm_lg_assert( array_key_exists( $mmm_key, $ing_data['counts'] ), "ingredients: $mmm_key vorhanden" );
}
mmm_lg_assert( array_key_exists( 'legacy_reads_author', $rec_data['counts'] ), 'recipes: legacy_reads_author vorhanden' );
mmm_lg_assert( array_key_exists( 'ingredients_without_nutrition', $ing_data['counts'] ) && array_key_exists( 'recipes_without_image', $rec_data['counts'] ), 'bestehende Gruppen unverändert da' );

echo "\n-- 2. Diät: alte Meta ohne Begriffe (gelistet, seit 4.34.0 nicht mehr gelesen)\n";

$ing = mmm_lg_post( 'mmm_ingredient', 'T Altdiät' );
update_post_meta( $ing, Mixmymeals_Diet::LEGACY_META_INGREDIENT, 'vegan' );
$ing_tagged = mmm_lg_post( 'mmm_ingredient', 'T Altdiät mit Begriff' );
update_post_meta( $ing_tagged, Mixmymeals_Diet::LEGACY_META_INGREDIENT, 'vegan' );
$mmm_term = wp_insert_term( 'T Testdiät', Mixmymeals_Diet::TAXONOMY );
wp_set_object_terms( $ing_tagged, array( (int) $mmm_term['term_id'] ), Mixmymeals_Diet::TAXONOMY );

$rows = mmm_lg_by_id( mmm_lg_audit( 'ingredients' ), 'legacy_reads_diet' );
mmm_lg_assert( 'vegan' === ( $rows[ $ing ]['value'] ?? '' ) && 'ingredient' === ( $rows[ $ing ]['type'] ?? '' ), 'ohne Begriffe gelistet, mit altem Wert' );
mmm_lg_assert( ! isset( $rows[ $ing_tagged ] ), 'mit Begriff nicht (die Meta wird nicht gelesen)' );
mmm_lg_assert( 'vegan' === get_post_meta( $ing, Mixmymeals_Diet::LEGACY_META_INGREDIENT, true ) && ! wp_get_object_terms( $ing, Mixmymeals_Diet::TAXONOMY ), 'nichts migriert' );
mmm_lg_assert( array() === Mixmymeals_Diet::for_post( $ing ), 'for_post() liest die alte Meta nicht mehr' );
mmm_lg_assert( ! in_array( 'vegan', Mixmymeals_Diet::for_post( $ing_tagged ), true ), 'mit Begriff: nur der Begriff' );

echo "\n-- 3. Einheit: altes „unteilbar“ ohne Teiler\n";

$unit_old = mmm_lg_post( 'mmm_ingr_unit', 'T Dose alt', $ing );
update_post_meta( $unit_old, Mixmymeals_Ingredient_Amount::META_LEGACY_INDIVISIBLE, '1' );
$unit_new = mmm_lg_post( 'mmm_ingr_unit', 'T Dose neu', $ing );
update_post_meta( $unit_new, Mixmymeals_Ingredient_Amount::META_LEGACY_INDIVISIBLE, '1' );
update_post_meta( $unit_new, Mixmymeals_Ingredient_Amount::META_DIVISOR, 2 );

$rows = mmm_lg_by_id( mmm_lg_audit( 'ingredients' ), 'legacy_reads_indivisible' );
mmm_lg_assert( isset( $rows[ $unit_old ] ) && $ing === $rows[ $unit_old ]['ingredient_id'], 'ohne Teiler gelistet' );
mmm_lg_assert( ! isset( $rows[ $unit_new ] ), 'mit eigenem Teiler nicht' );
mmm_lg_assert( 0 === ( new Mixmymeals_Ingredient_Amount( $unit_old ) )->get_divisor(), 'get_divisor() liest das alte Flag nicht mehr' );
mmm_lg_assert( 2 === ( new Mixmymeals_Ingredient_Amount( $unit_new ) )->get_divisor(), 'eigener Teiler gilt' );
mmm_lg_assert( ! method_exists( 'Mixmymeals_Ingredient_Amount', 'migrate_indivisible' ) && ! method_exists( 'Mixmymeals_Author', 'maybe_migrate' ), 'Migrationen entfernt' );

echo "\n-- 4. Autor: alte Post-Meta ohne Begriff\n";

$rec = mmm_lg_post( 'mmm_recipe', 'T Altautor' );
update_post_meta( $rec, Mixmymeals_Post_Meta::AUTHOR_NAME, 'T Erika' );
$rec_new = mmm_lg_post( 'mmm_recipe', 'T Neuautor' );
Mixmymeals_Post_Meta::save_author_data( $rec_new, array( 'name' => 'T Max' ) );

$rows = mmm_lg_by_id( mmm_lg_audit( 'recipes' ), 'legacy_reads_author' );
mmm_lg_assert( 'T Erika' === ( $rows[ $rec ]['value'][ Mixmymeals_Post_Meta::AUTHOR_NAME ] ?? '' ) && 'mmm_recipe' === ( $rows[ $rec ]['type'] ?? '' ), 'alte Meta gelistet' );
mmm_lg_assert( ! isset( $rows[ $rec_new ] ), 'mit Begriff nicht' );
mmm_lg_assert( '' === Mixmymeals_Post_Meta::get_author_data( $rec )['name'] && ! Mixmymeals_Post_Meta::has_external_author( $rec ), 'get_author_data() liest die alte Meta nicht mehr' );
mmm_lg_assert( 'T Max' === Mixmymeals_Post_Meta::get_author_data( $rec_new )['name'], 'Begriff gilt' );

// Das Feld „Linktext“ im Kasten las bis 4.34.0 die alte Post-Meta, zeigte beim
// Autor als Begriff also nichts und leerte dessen Linktext beim Speichern.
Mixmymeals_Post_Meta::save_author_data( $rec_new, array( 'name' => 'T Max', 'url' => 'https://example.org', 'link_text' => 'T Seite' ) );
ob_start();
( new Mixmymeals_Post_Meta() )->render_author_metabox( get_post( $rec_new ) );
$mmm_box = (string) ob_get_clean();
mmm_lg_assert( (bool) preg_match( '/id="mmm_author_link_text"[^>]*value="T Seite"/', $mmm_box ), 'Kasten zeigt den Linktext des Begriffs' );

echo "\n-- 5. Alte Nullwerte\n";

$cat  = wp_insert_term( 'T Hülsenfrüchte', 'mmm_ingredient_category' );
$cat  = (int) $cat['term_id'];
$full = array(
	'calories_100' => 300,
	'fat'          => 1.5,
	'saturates'    => 0.2,
	'carbs'        => 50,
	'sugar'        => 2,
	'fiber'        => 10,
	'protein'      => 20,
	'salt'         => 0.02,
);
foreach ( array( 'T Kichererbsen', 'T Bohnen' ) as $mmm_title ) {
	$mmm_id = mmm_lg_post( 'mmm_ingredient', $mmm_title );
	( new Mixmymeals_Ingredient( $mmm_id ) )->set_nutrition( $full );
	wp_set_object_terms( $mmm_id, array( $cat ), 'mmm_ingredient_category' );
}

$lentil = mmm_lg_post( 'mmm_ingredient', 'T Linsen' );
( new Mixmymeals_Ingredient( $lentil ) )->set_nutrition( array( 'fiber' => 0 ) + $full );
wp_set_object_terms( $lentil, array( $cat ), 'mmm_ingredient_category' );

$blank = mmm_lg_post( 'mmm_ingredient', 'T Altblank' );
( new Mixmymeals_Ingredient( $blank ) )->set_nutrition(
	array(
		'calories_100' => 120,
		'fat'          => 0,
		'saturates'    => 0,
		'carbs'        => 0,
		'sugar'        => 0,
		'fiber'        => 0,
		'protein'      => 0,
		'salt'         => 0,
	)
);

$cheese = mmm_lg_post( 'mmm_ingredient', 'T Käse' );
( new Mixmymeals_Ingredient( $cheese ) )->set_nutrition( array( 'saturates' => 0, 'fat' => 25 ) + $full );

$reviewed = mmm_lg_post( 'mmm_ingredient', 'T Wasser' );
( new Mixmymeals_Ingredient( $reviewed ) )->set_nutrition( array_fill_keys( array_keys( $full ), 0 ) );
update_post_meta(
	$reviewed,
	Mixmymeals_Ingredient::META_ZEROS_REVIEWED,
	array(
		'time' => time(),
		'user' => 1,
	)
);

$product = Mixmymeals_Product::create( $cheese, 'T Bergkäse' );
$product->set_brand( 'ZZ' );
$product->set_nutrition( array( 'salt' => 0 ) + $full );
$GLOBALS['MMM_LG_TRASH'][] = $product->get_id();

$rows = mmm_lg_by_id( mmm_lg_audit( 'ingredients' ), 'nutrition_legacy_zeros' );
mmm_lg_assert( array( 'fiber' ) === ( $rows[ $lentil ]['zeros'] ?? null ) && in_array( 'category_never_zero:fiber', $rows[ $lentil ]['reasons'] ?? array(), true ), 'Linsen: 0 g Ballaststoffe, wo die Kategorie sonst nie 0 hat' );
mmm_lg_assert( in_array( 'all_zero_but_energy', $rows[ $blank ]['reasons'] ?? array(), true ) && 7 === count( $rows[ $blank ]['zeros'] ?? array() ), 'alles 0 außer kcal' );
mmm_lg_assert( in_array( 'saturates_gap', $rows[ $cheese ]['reasons'] ?? array(), true ), 'Käse: 0 g gesättigte bei 25 g Fett' );
mmm_lg_assert( ! isset( $rows[ $reviewed ] ), 'geprüft: nicht gelistet' );
mmm_lg_assert( 'product' === ( $rows[ $product->get_id() ]['type'] ?? '' ) && array( 'salt' ) === $rows[ $product->get_id() ]['zeros'] && $cheese === $rows[ $product->get_id() ]['ingredient_id'], 'Produkt mit 0 g Salz gelistet' );
mmm_lg_assert( array_key_exists( 'plans', $rows[ $lentil ] ?? array() ), 'Einträge tragen plans' );
$order = array_keys( $rows );
mmm_lg_assert( array_search( $blank, $order, true ) < array_search( $product->get_id(), $order, true ), 'nach Verdacht sortiert (Gründe zuerst)' );
mmm_lg_assert( 0.0 === ( new Mixmymeals_Ingredient( $lentil ) )->get_nutrition()['fiber'], 'nichts geändert: die 0 bleibt' );

echo "\n=== Aufräumen ===\n";
foreach ( array_reverse( $GLOBALS['MMM_LG_TRASH'] ) as $mmm_id ) {
	wp_delete_post( $mmm_id, true );
}
wp_delete_term( (int) $mmm_term['term_id'], Mixmymeals_Diet::TAXONOMY );
wp_delete_term( $cat, 'mmm_ingredient_category' );
foreach ( array( 'T Max' ) as $mmm_name ) {
	$mmm_t = get_term_by( 'name', $mmm_name, Mixmymeals_Author::TAXONOMY );
	if ( $mmm_t ) {
		wp_delete_term( (int) $mmm_t->term_id, Mixmymeals_Author::TAXONOMY );
	}
}

echo "\n=== Ergebnis ===\n";
printf( "  %d bestanden, %d fehlgeschlagen\n", $GLOBALS['MMM_LG_PASS'], $GLOBALS['MMM_LG_FAIL'] );
