<?php
/**
 * Nutrition filters and sort on the recipe archive (BUS-124).
 *
 *  1. The index: both bases, diet variants, no row for what cannot be
 *     judged (unreliable figure, no energy).
 *  2. Invalidation through an ingredient and a product.
 *  3. The query: steps, combination, sort, implicit sort, unreliable out,
 *     unchanged without nutrition.
 *  4. Steps: defaults, saved, empty, parser.
 *  5. Request, addresses, basis switch, chips, noindex.
 *  6. Counts and the filter rows.
 *  7. A forged index row moves a position, never a printed figure.
 *
 * Test posts are titled "T …" / "R<n>" and carry the brand ZZ.
 *
 * wp --require=<dbhost.php> eval-file \
 *    wp-content/plugins/mixmymeals/tools/nutrition-filter-test.php
 *
 * @package MixMyMeals
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$GLOBALS['NF_PASS']  = 0;
$GLOBALS['NF_FAIL']  = 0;
$GLOBALS['NF_TRASH'] = array();

/**
 * One assertion.
 *
 * @param string $label    What is checked.
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Got.
 * @return void
 */
function nf_is( string $label, $expected, $actual ): void {
	$e = is_array( $expected ) ? implode( ',', $expected ) : (string) $expected;
	$a = is_array( $actual ) ? implode( ',', $actual ) : (string) $actual;
	if ( $e === $a ) {
		++$GLOBALS['NF_PASS'];
		echo "ok   $label\n";
		return;
	}
	++$GLOBALS['NF_FAIL'];
	echo "FAIL $label (expected [$e], got [$a])\n";
}

/**
 * Complete, consistent figures per 100 g for a protein content.
 *
 * @param float $protein Protein per 100 g.
 * @return array<string,float>
 */
function nf_nutri( float $protein ): array {
	return array(
		'calories_100' => 4 * $protein + 4 * 10 + 9 * 2,
		'fat'          => 2,
		'saturates'    => 0.5,
		'carbs'        => 10,
		'protein'      => $protein,
		'sugar'        => 1,
		'fiber'        => 2,
		'salt'         => 0.1,
	);
}

/**
 * An ingredient.
 *
 * @param string $title Title.
 * @param array  $nutri Figures; empty for none.
 * @param array  $diets Diet slugs.
 * @return int
 */
function nf_ing( string $title, array $nutri, array $diets = array() ): int {
	$id                     = (int) wp_insert_post( array( 'post_type' => 'mmm_ingredient', 'post_title' => $title, 'post_status' => 'publish' ) );
	$GLOBALS['NF_TRASH'][] = $id;
	$ingredient             = new Mixmymeals_Ingredient( $id );
	if ( $nutri ) {
		$ingredient->set_nutrition( $nutri );
	}
	if ( $diets ) {
		$ingredient->set_diets( $diets );
	}
	return $id;
}

/**
 * A recipe of one serving.
 *
 * @param string  $title Title.
 * @param array[] $rows  [ingredient id, grams].
 * @return int
 */
function nf_recipe( string $title, array $rows ): int {
	$id                     = (int) wp_insert_post( array( 'post_type' => 'mmm_recipe', 'post_title' => $title, 'post_status' => 'publish' ) );
	$GLOBALS['NF_TRASH'][] = $id;
	update_post_meta( $id, '_mmm_servings', 1 );
	( new Mixmymeals_Recipe( $id ) )->set_steps(
		array(
			array(
				'title'       => 'S',
				'description' => 'x',
				'ingredients' => array_map(
					static fn( $row ) => array(
						'id'        => $row[0],
						'amount'    => $row[1],
						'amount_id' => 0,
					),
					$rows
				),
			),
		)
	);
	return $id;
}

/**
 * The recipe's index as stored: key without prefix => value.
 *
 * @param int $id Recipe.
 * @return array<string,string>
 */
function nf_index( int $id ): array {
	$out = array();
	foreach ( get_post_meta( $id ) as $key => $values ) {
		if ( str_starts_with( $key, Mixmymeals_Recipe::NUTRITION_INDEX_PREFIX ) ) {
			$out[ substr( $key, strlen( Mixmymeals_Recipe::NUTRITION_INDEX_PREFIX ) ) ] = (string) $values[0];
		}
	}
	ksort( $out );
	return $out;
}

/**
 * The archive's selection for a filter set, among the given recipes only.
 *
 * @param array $filters Filter set.
 * @param int[] $within  Recipes to look among.
 * @return int[]
 */
function nf_query( array $filters, array $within ): array {
	$filters = array_merge(
		array(
			'view'        => '',
			'time'        => 0,
			'ingredients' => array(),
			'title'       => '',
			'nutrition'   => array(),
			'basis'       => 'serving',
			'sort'        => array(),
		),
		Mixmymeals_Shortcodes::archive_filters_with_diets( array(), $filters['diets'] ?? array() ),
		$filters
	);
	$args    = Mixmymeals_Shortcodes::archive_filter_query_args( $filters );
	$args    = array_merge(
		array(
			'orderby' => 'ID',
			'order'   => 'ASC',
		),
		$args,
		array(
			'post_type'      => 'mmm_recipe',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'post__in'       => $within,
		)
	);
	return array_map( 'intval', get_posts( $args ) );
}

/**
 * Runs the end of a request: the index flush.
 *
 * @return void
 */
function nf_flush(): void {
	Mixmymeals_Recipe::flush_recipe_indexes();
}

foreach ( array( 'calories', 'protein' ) as $figure ) {
	foreach ( Mixmymeals_Recipe::NUTRITION_BASES as $basis ) {
		delete_option( Mixmymeals_Recipe::archive_nutrition_steps_option( $figure, $basis ) );
	}
}
delete_transient( 'mmm_archive_nutrition_counts' );

// Bohnen 20 g protein / 138 kcal per 100 g (vegan); Rind 26 g / 162 kcal
// with a vegan product (Soja, 10 g / 98 kcal); Reis 3 g / 70 kcal (vegan);
// Halb states energy and fat only; Wasser zeros.
$bohnen = nf_ing( 'T Bohnen', nf_nutri( 20 ), array( 'vegan' ) );
$reis   = nf_ing( 'T Reis', nf_nutri( 3 ), array( 'vegan' ) );
$rind   = nf_ing( 'T Rind', nf_nutri( 26 ) );
$soja   = (int) wp_insert_post( array( 'post_type' => 'mmm_product', 'post_title' => 'T Soja', 'post_status' => 'publish', 'post_parent' => $rind ) );

$GLOBALS['NF_TRASH'][] = $soja;
$soja_p                = new Mixmymeals_Product( $soja );
$soja_p->set_brand( 'ZZ' );
$soja_p->set_diets( array( 'vegan' ) );
$soja_p->set_nutrition(
	array(
		'calories_100' => 98,
		'fat'          => 2,
		'saturates'    => 0.5,
		'carbs'        => 10,
		'protein'      => 10,
		'sugar'        => 1,
		'fiber'        => 2,
		'salt'         => 0.1,
	)
);
$halb   = nf_ing(
	'T Halb',
	array(
		'calories_100' => 300,
		'fat'          => 10,
	)
);
$wasser = nf_ing( 'T Wasser', array_fill_keys( array( 'calories_100', 'fat', 'saturates', 'carbs', 'protein', 'sugar', 'fiber', 'salt' ), 0 ) );

$r1 = nf_recipe( 'R1 Bohnen', array( array( $bohnen, 200 ) ) );          // 276 kcal, 40 g.
$r2 = nf_recipe( 'R2 Reis', array( array( $reis, 400 ) ) );              // 280 kcal, 12 g.
$r3 = nf_recipe( 'R3 Chili', array( array( $rind, 300 ) ) );             // 486 kcal, 78 g; vegan 294 kcal, 30 g.
$r4 = nf_recipe( 'R4 Halb', array( array( $bohnen, 100 ), array( $halb, 100 ) ) );
$r5 = nf_recipe( 'R5 Wasser', array( array( $wasser, 500 ) ) );
$all = array( $r1, $r2, $r3, $r4, $r5 );
nf_flush();

echo "\n=== 1. Index ===\n";
$i1 = nf_index( $r1 );
nf_is( 'R1 per serving: energy', '276', $i1['calories_serving'] ?? '' );
nf_is( 'R1 per serving: protein', '40', $i1['protein_serving'] ?? '' );
nf_is( 'R1 per 100 g: energy', '138', $i1['calories_100g'] ?? '' );
nf_is( 'R1 per 100 g: protein', '20', $i1['protein_100g'] ?? '' );
nf_is( 'R1 vegan as written: a vegan variant too', '276', $i1['calories_serving__vegan'] ?? '' );
$i3 = nf_index( $r3 );
nf_is( 'R3 as written: the beef', '78', $i3['protein_serving'] ?? '' );
nf_is( 'R3 cooked vegan: the soy', '30', $i3['protein_serving__vegan'] ?? '' );
nf_is( 'R3 cooked vegetarian: the soy as well', '294', $i3['calories_serving__vegetarian'] ?? '' );
$i4 = nf_index( $r4 );
nf_is( 'R4: energy can be judged', true, isset( $i4['calories_serving'] ) );
nf_is( 'R4: protein cannot — no row, never a 0', false, isset( $i4['protein_serving'] ) || isset( $i4['protein_100g'] ) );
nf_is( 'R5 without energy: no row at all', 0, count( nf_index( $r5 ) ) );
nf_is( 'the page reads its own figures, not the index', 40.0, round( ( new Mixmymeals_Recipe( $r1 ) )->calculate_nutrition_per_serving()['protein'], 2 ) );

echo "\n=== 2. Invalidation ===\n";
( new Mixmymeals_Ingredient( $bohnen ) )->set_nutrition( nf_nutri( 25 ) );
nf_flush();
nf_is( 'an ingredient\'s figures reach its recipes by the end of the request', '50', nf_index( $r1 )['protein_serving'] ?? '' );
$soja_p->set_nutrition( array( 'protein' => 12 ) );
nf_flush();
nf_is( 'a product\'s figures reach the diet variant', '36', nf_index( $r3 )['protein_serving__vegan'] ?? '' );
nf_is( 'and leave the recipe as written alone', '78', nf_index( $r3 )['protein_serving'] ?? '' );
( new Mixmymeals_Ingredient( $reis ) )->set_cooking_factor( 2.0 );
nf_flush();
nf_is( 'a cooking factor moves per 100 g', '35', nf_index( $r2 )['calories_100g'] ?? '' );
nf_is( 'and not per serving', '280', nf_index( $r2 )['calories_serving'] ?? '' );
nf_is( 'a repair run after that finds nothing to change', 0, ( static function () use ( $all ) {
	$changed = 0;
	foreach ( $all as $id ) {
		$changed += ( new Mixmymeals_Recipe( $id ) )->recount_indexes() ? 1 : 0;
	}
	return $changed;
} )() );

// Now: R1 50 g / 316 kcal, R2 12 g / 280 kcal, R3 78 g / 486 kcal (vegan 36 g /
// 318 kcal), R4 458 kcal and no protein, R5 nothing.
$c3 = (int) nf_index( $r3 )['calories_serving__vegan'];

echo "\n=== 3. Query ===\n";
nf_is( 'without nutrition nothing changes', implode( ',', $all ), nf_query( array(), $all ) );
nf_is( 'up to 300 kcal', array( $r2 ), nf_query( array( 'nutrition' => array( 'calories' => 300.0 ) ), $all ) );
nf_is( 'from 25 g protein, most first (its own order)', array( $r3, $r1 ), nf_query( array( 'nutrition' => array( 'protein' => 25.0 ) ), $all ) );
nf_is( 'both combine', array( $r1 ), nf_query( array( 'nutrition' => array( 'protein' => 25.0, 'calories' => 400.0 ) ), $all ) );
nf_is( 'sorted by energy, lowest first (R4 458 kcal; R5 has none and leaves)', array( $r2, $r1, $r4, $r3 ), nf_query( array( 'sort' => array( 'by' => 'calories', 'order' => 'asc' ) ), $all ) );
nf_is( 'protein, lowest first: R4 is out', array( $r2, $r1, $r3 ), nf_query( array( 'sort' => array( 'by' => 'protein', 'order' => 'asc' ) ), $all ) );
nf_is( 'with a vegan filter: the chili by its soy (36 g, after R1 with 50 g)', array( $r1, $r3 ), nf_query( array( 'diets' => array( 'vegan' ), 'nutrition' => array( 'protein' => 25.0 ) ), $all ) );
nf_is( 'its soy energy is what the steps see', $c3 <= 400 ? 'yes' : 'no', in_array( $r3, nf_query( array( 'diets' => array( 'vegan' ), 'nutrition' => array( 'calories' => 400.0 ) ), $all ), true ) ? 'yes' : 'no' );
nf_is( 'a diet of another axis does not change the figures', '', Mixmymeals_Shortcodes::archive_nutrition_variant( Mixmymeals_Shortcodes::archive_filters_with_diets( array(), array( 'gluten_free' ) ) ) );
nf_is( 'per 100 g', array( $r2 ), nf_query( array( 'basis' => '100g', 'nutrition' => array( 'calories' => 100.0 ) ), $all ) );
$sort = Mixmymeals_Shortcodes::archive_effective_sort(
	array(
		'nutrition'   => array( 'protein' => 25.0 ),
		'title'       => 'Bohnen',
		'ingredients' => array(),
	)
);
nf_is( 'a search keeps its relevance unless a sort is chosen', 0, count( $sort ) );
nf_is( 'two steps imply no order', 0, count( Mixmymeals_Shortcodes::archive_effective_sort( array( 'nutrition' => array( 'protein' => 25.0, 'calories' => 500.0 ), 'title' => '' ) ) ) );
$args = Mixmymeals_Shortcodes::archive_filter_query_args(
	array(
		'ingredients' => array( 'T Bohnen' ),
		'title'       => '',
		'sort'        => array( 'by' => 'protein', 'order' => 'desc' ),
		'nutrition'   => array(),
	)
);
nf_is( 'a chosen sort outranks the ingredient ranking', 'DESC', is_array( $args['orderby'] ) ? $args['orderby']['mmm_nutrition_sort'] : $args['orderby'] );
nf_is( 'ties go by title', 'ASC', $args['orderby']['title'] ?? '' );

echo "\n=== 4. Steps ===\n";
nf_is( 'never saved: the defaults', '300,500,700', Mixmymeals_Recipe::archive_nutrition_steps( 'calories', 'serving' ) );
nf_is( 'per 100 g its own', '5,10,15', Mixmymeals_Recipe::archive_nutrition_steps( 'protein', '100g' ) );
nf_is( 'parser: decimal comma, junk, duplicates, order', '2.5,10,25', Mixmymeals_Recipe::parse_nutrition_steps( '25; 2,5 abc -3 0 10 25' ) );
nf_is( 'saved as the field shows it', '2,5 10 25', Mixmymeals_Recipe::sanitize_archive_nutrition_steps( '25, 2,5, 10' ) );
update_option( Mixmymeals_Recipe::archive_nutrition_steps_option( 'calories', '100g' ), '' );
nf_is( 'saved empty: the row is off', 0, count( Mixmymeals_Recipe::archive_nutrition_steps( 'calories', '100g' ) ) );
update_option( Mixmymeals_Recipe::archive_nutrition_steps_option( 'calories', '100g' ), '80 abc 120' );
nf_is( 'read through the parser', '80,120', Mixmymeals_Recipe::archive_nutrition_steps( 'calories', '100g' ) );
delete_option( Mixmymeals_Recipe::archive_nutrition_steps_option( 'calories', '100g' ) );
nf_is( 'energy is an upper bound', 'max', Mixmymeals_Recipe::archive_nutrition_bound( 'calories' ) );
nf_is( 'protein a lower one', 'min', Mixmymeals_Recipe::archive_nutrition_bound( 'protein' ) );

echo "\n=== 4b. Settings page: each field is drawn ===\n";
// display_field() picks its markup by field id; an id it does not know
// draws nothing at all, which is how the four fields went missing at first.
$mmm      = Mixmymeals::instance( dirname( __DIR__ ) . '/mixmymeals.php', '0' );
$settings = $mmm->settings instanceof Mixmymeals_Settings ? $mmm->settings : Mixmymeals_Settings::instance( $mmm );
$settings->init_settings();
$api   = new Mixmymeals_Admin_API();
$drawn = 0;
$named = 0;
foreach ( $settings->settings['mixmymeals-recipes']['fields'] ?? array() as $field ) {
	if ( ! str_starts_with( (string) ( $field['id'] ?? '' ), 'archive_nutrition_steps_' ) ) {
		continue;
	}
	$html   = (string) $api->display_field( array( 'field' => $field, 'prefix' => 'mixmymeals_' ), null, false );
	$drawn += false !== strpos( $html, '<input' ) ? 1 : 0;
	$named += false !== strpos( $html, 'name="' . Mixmymeals_Recipe::archive_nutrition_steps_option( substr( $field['id'], strlen( 'archive_nutrition_steps_' ), -strlen( strrchr( $field['id'], '_' ) ) ), ltrim( strrchr( $field['id'], '_' ), '_' ) ) . '"' ) ? 1 : 0;
}
nf_is( 'four fields on the Recipes tab, each an input', 4, $drawn );
nf_is( 'each posting under its option', 4, $named );
$field = array(
	'id'      => 'archive_nutrition_steps_calories_serving',
	'default' => '300 500 700',
);
nf_is( 'never saved: the field shows the defaults', true, false !== strpos( (string) $api->display_field( array( 'field' => $field, 'prefix' => 'mixmymeals_' ), null, false ), 'value="300 500 700"' ) );

echo "\n=== 5. Request, addresses, chips, noindex ===\n";
$reflect = new ReflectionMethod( 'Mixmymeals_Shortcodes', 'archive_nutrition_request' );
$reflect->setAccessible( true );
$_GET = array(
	'mmm_kcal'    => '500',
	'mmm_protein' => '24',
	'mmm_sort'    => 'protein',
);
$req  = $reflect->invoke( null );
nf_is( 'an offered step is read', '500', $req['nutrition']['calories'] ?? '' );
nf_is( 'one not offered is ignored', false, isset( $req['nutrition']['protein'] ) );
nf_is( 'a bare sort word takes the figure\'s order', 'protein desc', ( $req['sort']['by'] ?? '' ) . ' ' . ( $req['sort']['order'] ?? '' ) );
$_GET = array(
	'mmm_basis' => '100g',
	'mmm_kcal'  => '150',
	'mmm_sort'  => 'zucker_asc',
);
$req  = $reflect->invoke( null );
nf_is( 'per 100 g, its own steps', '100g 150', $req['basis'] . ' ' . ( $req['nutrition']['calories'] ?? '' ) );
nf_is( 'an unknown sort is ignored', 0, count( $req['sort'] ) );
$_GET = array();

$filters = array(
	'view'        => '',
	'diets'       => array(),
	'diet'        => '',
	'time'        => 0,
	'ingredients' => array(),
	'title'       => '',
	'nutrition'   => array( 'calories' => 500.0, 'protein' => 25.0 ),
	'basis'       => 'serving',
	'sort'        => array( 'by' => 'calories', 'order' => 'asc' ),
);
$url = Mixmymeals_Shortcodes::archive_url_for( $filters );
nf_is( 'the address carries steps and sort', true, false !== strpos( $url, 'mmm_kcal=500' ) && false !== strpos( $url, 'mmm_protein=25' ) && false !== strpos( $url, 'mmm_sort=kcal_asc' ) );
nf_is( 'and no basis while per serving', false, false !== strpos( $url, 'mmm_basis' ) );
nf_is( 'no new path under the archive', 0, strpos( str_replace( home_url(), '', $url ), '?' ) - strlen( wp_parse_url( get_post_type_archive_link( 'mmm_recipe' ), PHP_URL_PATH ) ) );
$switched = Mixmymeals_Shortcodes::archive_filters_with_basis( $filters, '100g' );
nf_is( 'switching the basis drops a step it lacks', '', implode( ',', array_keys( $switched['nutrition'] ) ) );
nf_is( 'and keeps the sort', 'calories', $switched['sort']['by'] ?? '' );
nf_is( 'and says so in the address', true, false !== strpos( Mixmymeals_Shortcodes::archive_url_for( $switched ), 'mmm_basis=100g' ) );
$without = Mixmymeals_Shortcodes::archive_filters_without( $filters, 'nutrition', 'protein' );
nf_is( 'a chip drops only its own step', 'calories', implode( ',', array_keys( $without['nutrition'] ) ) );
nf_is( 'step label: upper bound', 'bis 500 kcal', Mixmymeals_Shortcodes::archive_nutrition_step_label( 'calories', 500.0 ) );
nf_is( 'step label: lower bound', 'ab 25 g Eiweiß', Mixmymeals_Shortcodes::archive_nutrition_step_label( 'protein', 25.0 ) );
nf_is( 'a step, a sort or a basis is a reader\'s own question', '1,1,1,0', array(
	(int) Mixmymeals_Shortcodes::archive_has_nutrition( array( 'nutrition' => array( 'protein' => 25.0 ) ) ),
	(int) Mixmymeals_Shortcodes::archive_has_nutrition( array( 'sort' => array( 'by' => 'calories', 'order' => 'asc' ) ) ),
	(int) Mixmymeals_Shortcodes::archive_has_nutrition( array( 'basis' => '100g' ) ),
	(int) Mixmymeals_Shortcodes::archive_has_nutrition( array( 'basis' => 'serving' ) ),
) );

echo "\n=== 6. Counts ===\n";
delete_transient( 'mmm_archive_nutrition_counts' );
$before = Mixmymeals_Shortcodes::archive_nutrition_counts( 'protein', 'serving', '' );
wp_update_post( array( 'ID' => $r1, 'post_status' => 'draft' ) );
nf_flush();
$after = Mixmymeals_Shortcodes::archive_nutrition_counts( 'protein', 'serving', '' );
nf_is( 'a step counts what it would list (a draft leaves)', ( $before['35'] ?? 0 ) - 1, $after['35'] ?? 0 );
wp_update_post( array( 'ID' => $r1, 'post_status' => 'publish' ) );
nf_flush();
Mixmymeals_Post_Types::set_unlisted( $r1, true );
delete_transient( 'mmm_archive_nutrition_counts' );
nf_is( 'an unlisted recipe is not counted', ( $before['35'] ?? 0 ) - 1, Mixmymeals_Shortcodes::archive_nutrition_counts( 'protein', 'serving', '' )['35'] ?? 0 );
Mixmymeals_Post_Types::set_unlisted( $r1, false );
delete_transient( 'mmm_archive_nutrition_counts' );
$vegan = Mixmymeals_Shortcodes::archive_nutrition_counts( 'calories', 'serving', 'vegan' );
nf_is( 'with a diet, the counts follow its cooking', true, ( $vegan['500'] ?? 0 ) >= 3 );
update_option( Mixmymeals_Recipe::archive_nutrition_steps_option( 'protein', 'serving' ), '1000' );
nf_is( 'a step without a match is left out', 0, count( Mixmymeals_Shortcodes::archive_nutrition_counts( 'protein', 'serving', '' ) ) );
delete_option( Mixmymeals_Recipe::archive_nutrition_steps_option( 'protein', 'serving' ) );

echo "\n=== 7. A forged row moves a position, not a figure ===\n";
update_post_meta( $r2, Mixmymeals_Recipe::nutrition_index_key( 'protein', 'serving' ), '99' );
nf_is( 'the list follows the index', array( $r2, $r3, $r1 ), nf_query( array( 'sort' => array( 'by' => 'protein', 'order' => 'desc' ) ), $all ) );
nf_is( 'the page still says 12 g', 12.0, round( ( new Mixmymeals_Recipe( $r2 ) )->calculate_nutrition_per_serving()['protein'], 1 ) );
nf_is( 'and the repair puts it right', true, ( new Mixmymeals_Recipe( $r2 ) )->recount_indexes() );

echo "\n=== 8. Where the rows stand, quick filters ===\n";
$nf_query                       = $GLOBALS['wp_query'];
$GLOBALS['wp_query']            = new WP_Query( array( 'post_type' => 'mmm_recipe', 'posts_per_page' => 1 ) );
$GLOBALS['wp_query']->is_post_type_archive = true;
$GLOBALS['wp_query']->is_archive           = true;
$nf_places = array();
foreach ( array_keys( Mixmymeals_Shortcodes::archive_filter_rows() ) as $row ) {
	$nf_places[ $row ] = get_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_PLACE_PREFIX . $row, null );
	delete_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_PLACE_PREFIX . $row );
}
$nf_quick = get_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_QUICK_OPTION, null );
delete_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_QUICK_OPTION );
nf_is( 'never saved: every row in the panel', 'popup', Mixmymeals_Shortcodes::archive_filter_place( 'protein' ) );
nf_is( 'never saved: the default quick filters', array( 'diet', 'diet', 'time' ), wp_list_pluck( Mixmymeals_Shortcodes::archive_filter_quick(), 'kind' ) );
$html = do_shortcode( '[mmm_archive_filters]' );
nf_is( 'the rows sit inside the panel', true, (bool) preg_match( '/<details class="mmm-archive-filter-panel".*mmm-archive-filters.*<\/details>/s', $html ) );
nf_is( 'nothing stands outside it', 0, substr_count( substr( $html, 0, (int) strpos( $html, '<details' ) ), 'class="mmm-archive-filters"' ) );
preg_match( '/group--time.*?<\/section>/s', $html, $nf_m );
nf_is( 'a group of one row prints no row label', false, strpos( $nf_m[0] ?? 'mmm-archive-filters__label', 'mmm-archive-filters__label' ) );
update_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_PLACE_PREFIX . 'time', 'inline' );
update_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_PLACE_PREFIX . 'sort', 'off' );
update_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_PLACE_PREFIX . 'diet', 'bogus' );
$html = do_shortcode( '[mmm_archive_filters]' );
nf_is( 'an unknown place reads as the panel', 'popup', Mixmymeals_Shortcodes::archive_filter_place( 'diet' ) );
nf_is( 'an inline row stands before the panel', 1, substr_count( substr( $html, 0, (int) strpos( $html, '<details' ) ), 'class="mmm-archive-filters"' ) );
nf_is( 'an inline row keeps its label', true, false !== strpos( substr( $html, 0, (int) strpos( $html, '<details' ) ), 'mmm-archive-filters__label' ) );
nf_is( 'an off row is not offered', false, strpos( $html, 'group--sort' ) );
nf_is( 'sanitiser drops unknown tokens, keeps canonical ones', array( 'time:30', 'protein:25' ), Mixmymeals_Shortcodes::sanitize_archive_filter_quick( array( 'time:30', 'time:31', 'nonsense', 'protein:25' ) ) );
update_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_QUICK_OPTION, array() );
nf_is( 'saved empty: no quick filters', 0, substr_count( do_shortcode( '[mmm_archive_filters]' ), 'mmm-archive-quick__chip' ) );
update_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_QUICK_OPTION, array( 'protein:1000', 'time:30' ) );
nf_is( 'a quick step nothing matches is left out', 1, substr_count( do_shortcode( '[mmm_archive_filters]' ), 'mmm-archive-quick__chip' ) );
foreach ( $nf_places as $row => $value ) {
	null === $value ? delete_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_PLACE_PREFIX . $row ) : update_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_PLACE_PREFIX . $row, $value );
}
null === $nf_quick ? delete_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_QUICK_OPTION ) : update_option( Mixmymeals_Shortcodes::ARCHIVE_FILTER_QUICK_OPTION, $nf_quick );
$GLOBALS['wp_query'] = $nf_query;

// Clean up.
foreach ( array_reverse( $GLOBALS['NF_TRASH'] ) as $id ) {
	wp_delete_post( $id, true );
}
nf_flush();
delete_transient( 'mmm_archive_nutrition_counts' );

echo "\n" . ( $GLOBALS['NF_FAIL'] ? $GLOBALS['NF_FAIL'] . ' FAILURES' : 'all assertions passed' ) . ' (' . $GLOBALS['NF_PASS'] . " ok)\n";
