<?php
/**
 * Tipps, die ein Rezept nennen (BUS-184): Beiträge, die ein Rezept verlinken
 * oder per [mmm_recipe_embed] einbetten, bekommen je Rezept eine Zeile
 * `_mmm_tip_recipe`; die Rezeptseite liest sie mit [mmm_recipe_tips] zurück.
 *
 * Läuft gegen eine echte Installation, legt Posts „T …“ an und löscht sie
 * wieder.
 *
 * wp --require=<dbhost.php> eval-file \
 *    wp-content/plugins/mixmymeals/tools/recipe-tips-test.php
 *
 * @package MixMyMeals
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$GLOBALS['MMM_RT_FAIL']  = 0;
$GLOBALS['MMM_RT_PASS']  = 0;
$GLOBALS['MMM_RT_TRASH'] = array();

$ok = static function ( string $label, bool $cond ): void {
	if ( $cond ) {
		++$GLOBALS['MMM_RT_PASS'];
	} else {
		++$GLOBALS['MMM_RT_FAIL'];
	}
	echo esc_html( ( $cond ? 'ok   ' : 'FAIL ' ) . $label ) . PHP_EOL;
};

echo '-- 0. Richtige Seite?' . PHP_EOL;
echo '     home_url() = ' . esc_url( home_url() ) . PHP_EOL;
if ( preg_match( '/(^|\.)(speisengeplant|stopfnicht)\.de$/', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
	echo 'Abbruch: das ist keine lokale Seite.' . PHP_EOL;
	return;
}

wp_set_current_user( 1 );

$mmm_rt_post = static function ( string $type, string $title, string $content = '', string $status = 'publish' ): int {
	$id                        = (int) wp_insert_post(
		array(
			'post_type'    => $type,
			'post_title'   => $title,
			'post_content' => $content,
			'post_status'  => $status,
		)
	);
	$GLOBALS['MMM_RT_TRASH'][] = $id;
	return $id;
};

$mmm_rt_a      = $mmm_rt_post( 'mmm_recipe', 'T Tipp-Rezept A' );
$mmm_rt_b      = $mmm_rt_post( 'mmm_recipe', 'T Tipp-Rezept B' );
$mmm_rt_c      = $mmm_rt_post( 'mmm_recipe', 'T Tipp-Rezept C' );
$mmm_rt_slug_b = (string) get_post_field( 'post_name', $mmm_rt_b );
$mmm_rt_path_a = (string) wp_parse_url( (string) get_permalink( $mmm_rt_a ), PHP_URL_PATH );

echo PHP_EOL . '-- 1. Inhalt lesen' . PHP_EOL;
$mmm_rt_content = '<p>Siehe <a href="' . esc_url( $mmm_rt_path_a ) . '">A</a> und noch einmal <a href="' . esc_url( (string) get_permalink( $mmm_rt_a ) ) . '#x">A</a>,'
	. ' fremd <a href="https://example.org/rezepte/' . $mmm_rt_slug_b . '/">B woanders</a>.</p>'
	. "\n[mmm_recipe_embed id=\"" . $mmm_rt_slug_b . "\"]\n"
	. '[mmm_recipe_ranking figure="protein" limit="5"]';
$mmm_rt_ids     = Mixmymeals_Recipe::recipe_ids_in_content( $mmm_rt_content );
$ok( 'relativer und absoluter Link auf A zählen einmal', 1 === count( array_keys( $mmm_rt_ids, $mmm_rt_a, true ) ) );
$ok( 'Einbettung per Slug zählt (B)', in_array( $mmm_rt_b, $mmm_rt_ids, true ) );
$ok( 'fremde Domain und Rangliste zählen nicht', array( $mmm_rt_a, $mmm_rt_b ) === $mmm_rt_ids );
$ok( 'Einbettung per ID zählt', array( $mmm_rt_c ) === Mixmymeals_Recipe::recipe_ids_in_content( '[mmm_recipe_embed id="' . $mmm_rt_c . '"]' ) );

echo PHP_EOL . '-- 2. Speichern schreibt die Zeilen' . PHP_EOL;
$mmm_rt_tip  = $mmm_rt_post( 'post', 'T Tipp eins', $mmm_rt_content );
$mmm_rt_rows = array_map( 'intval', get_post_meta( $mmm_rt_tip, Mixmymeals_Recipe::META_TIP_RECIPE, false ) );
sort( $mmm_rt_rows );
$mmm_rt_want = array( $mmm_rt_a, $mmm_rt_b );
sort( $mmm_rt_want );
$ok( 'eine Zeile je Rezept', $mmm_rt_want === $mmm_rt_rows );
$ok( 'A nennt den Tipp', array( $mmm_rt_tip ) === Mixmymeals_Recipe::tip_posts( $mmm_rt_a ) );
$ok( 'C nennt keinen', array() === Mixmymeals_Recipe::tip_posts( $mmm_rt_c ) );

wp_update_post(
	array(
		'ID'           => $mmm_rt_tip,
		'post_content' => '<a href="' . esc_url( $mmm_rt_path_a ) . '">nur noch A</a>',
	)
);
$ok( 'geänderter Text: B fällt weg', array() === Mixmymeals_Recipe::tip_posts( $mmm_rt_b ) );
$ok( 'A bleibt', array( $mmm_rt_tip ) === Mixmymeals_Recipe::tip_posts( $mmm_rt_a ) );
$ok(
	'Revisionen bekommen keine Zeilen',
	array() === array_filter(
		wp_get_post_revisions( $mmm_rt_tip, array( 'fields' => 'ids' ) ),
		static fn( $rev ) => '' !== get_post_meta( $rev, Mixmymeals_Recipe::META_TIP_RECIPE, true )
	)
);

echo PHP_EOL . '-- 3. Was die Rezeptseite zeigt' . PHP_EOL;
$mmm_rt_draft = $mmm_rt_post( 'post', 'T Tipp Entwurf', '[mmm_recipe_embed id="' . $mmm_rt_a . '"]', 'draft' );
$mmm_rt_pw    = $mmm_rt_post( 'post', 'T Tipp Passwort', '[mmm_recipe_embed id="' . $mmm_rt_a . '"]' );
wp_update_post(
	array(
		'ID'            => $mmm_rt_pw,
		'post_password' => 'geheim',
	)
);
$ok( 'Entwurf und Passwort-Beitrag fehlen', array( $mmm_rt_tip ) === Mixmymeals_Recipe::tip_posts( $mmm_rt_a ) );

$mmm_rt_cat = wp_insert_term( 'T Tippkategorie', 'category' );
$mmm_rt_cat = is_wp_error( $mmm_rt_cat ) ? 0 : (int) $mmm_rt_cat['term_id'];
$mmm_rt_two = $mmm_rt_post( 'post', 'T Tipp zwei', '[mmm_recipe_embed id="' . $mmm_rt_a . '"]' );
wp_set_post_categories( $mmm_rt_two, array( $mmm_rt_cat ) );
$mmm_rt_slug = (string) get_term_field( 'slug', $mmm_rt_cat, 'category' );
$ok( 'beide, ohne Kategorie-Filter', 2 === count( Mixmymeals_Recipe::tip_posts( $mmm_rt_a ) ) );
$ok( 'limit 1', 1 === count( Mixmymeals_Recipe::tip_posts( $mmm_rt_a, 1 ) ) );
$ok( 'Kategorie-Filter', array( $mmm_rt_two ) === Mixmymeals_Recipe::tip_posts( $mmm_rt_a, 3, array( $mmm_rt_slug ) ) );

$mmm_rt_html = do_shortcode( '[mmm_recipe_tips post_id="' . $mmm_rt_a . '" title="Mehr dazu" categories="' . $mmm_rt_slug . '"]' );
$ok(
	'Shortcode: Überschrift und Link',
	str_contains( $mmm_rt_html, '<h2 class="mmm-recipe-tips__title">Mehr dazu</h2>' )
	&& str_contains( $mmm_rt_html, 'href="' . esc_url( (string) get_permalink( $mmm_rt_two ) ) . '"' )
);
$ok( 'Shortcode: leer ohne Tipps', '' === do_shortcode( '[mmm_recipe_tips post_id="' . $mmm_rt_c . '" title="Mehr dazu"]' ) );
$ok( 'Shortcode: leer auf einem Beitrag', '' === do_shortcode( '[mmm_recipe_tips post_id="' . $mmm_rt_tip . '"]' ) );

echo PHP_EOL . '-- 4. Nachtragen für alte Beiträge' . PHP_EOL;
delete_post_meta( $mmm_rt_tip, Mixmymeals_Recipe::META_TIP_RECIPE );
$mmm_rt_version = get_option( Mixmymeals_Recipe::TIP_LINKS_VERSION_OPTION );
delete_option( Mixmymeals_Recipe::TIP_LINKS_VERSION_OPTION );
Mixmymeals_Recipe::maybe_backfill_tip_links();
$ok( 'Zeilen wieder da', array( $mmm_rt_a ) === array_map( 'intval', get_post_meta( $mmm_rt_tip, Mixmymeals_Recipe::META_TIP_RECIPE, false ) ) );
$ok( 'Version gesetzt', Mixmymeals_Recipe::TIP_LINKS_VERSION === (int) get_option( Mixmymeals_Recipe::TIP_LINKS_VERSION_OPTION ) );
if ( false === $mmm_rt_version ) {
	delete_option( Mixmymeals_Recipe::TIP_LINKS_VERSION_OPTION );
	Mixmymeals_Recipe::maybe_backfill_tip_links();
}

echo PHP_EOL . '=== Aufräumen ===' . PHP_EOL;
if ( $mmm_rt_cat ) {
	wp_delete_term( $mmm_rt_cat, 'category' );
}
foreach ( array_reverse( $GLOBALS['MMM_RT_TRASH'] ) as $trash_id ) {
	wp_delete_post( $trash_id, true );
}
echo 'entfernt: ' . count( $GLOBALS['MMM_RT_TRASH'] ) . ' Posts' . PHP_EOL;

echo PHP_EOL . '=== Ergebnis ===' . PHP_EOL;
printf( "  %d bestanden, %d fehlgeschlagen\n", (int) $GLOBALS['MMM_RT_PASS'], (int) $GLOBALS['MMM_RT_FAIL'] );
