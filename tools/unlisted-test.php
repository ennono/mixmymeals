<?php
/**
 * „Nicht gelistet“ über REST: Lesen und Schreiben von `unlisted` auf Rezepten
 * und Plänen (anlegen, ändern, /meal-plans/build), Weglassen lässt den Wert
 * stehen, öffentliche Listen lassen nicht gelistete Posts aus.
 *
 * Läuft gegen eine echte Installation, legt Posts „T …“ an und löscht sie
 * wieder.
 *
 * wp --require=<dbhost.php> eval-file \
 *    wp-content/plugins/mixmymeals/tools/unlisted-test.php
 *
 * @package MixMyMeals
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$GLOBALS['MMM_UL_FAIL']  = 0;
$GLOBALS['MMM_UL_PASS']  = 0;
$GLOBALS['MMM_UL_TRASH'] = array();

$ok = static function ( string $label, bool $cond ): void {
	if ( $cond ) {
		++$GLOBALS['MMM_UL_PASS'];
	} else {
		++$GLOBALS['MMM_UL_FAIL'];
	}
	echo esc_html( ( $cond ? 'ok   ' : 'FAIL ' ) . $label ) . PHP_EOL;
};

echo '-- 0. Richtige Seite?' . PHP_EOL;
echo '     home_url() = ' . esc_url( home_url() ) . PHP_EOL;
if ( preg_match( '/(^|\.)(speisengeplant|stopfnicht)\.de$/', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
	echo 'Abbruch: das ist keine lokale Seite.' . PHP_EOL;
	return;
}

/**
 * Ruft eine Route des Plugins auf.
 *
 * @param string $method Methode.
 * @param string $path   Pfad unter /mixmymeals/v1.
 * @param array  $body   JSON-Körper.
 * @param array  $query  Query-Parameter.
 * @return WP_REST_Response
 */
function mmm_ul_call( string $method, string $path, array $body = array(), array $query = array() ): WP_REST_Response {
	$request = new WP_REST_Request( $method, '/mixmymeals/v1' . $path );
	if ( $body ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
	}
	if ( $query ) {
		$request->set_query_params( $query );
	}
	return rest_get_server()->dispatch( $request );
}

/**
 * Die IDs einer Listenantwort.
 *
 * @param WP_REST_Response $res Antwort.
 * @return int[]
 */
function mmm_ul_ids( WP_REST_Response $res ): array {
	return array_map( static fn( $row ) => (int) ( $row['id'] ?? 0 ), (array) $res->get_data() );
}

$admins = get_users(
	array(
		'role'   => 'administrator',
		'fields' => 'ID',
		'number' => 1,
	)
);
$admin  = (int) ( $admins[0] ?? 1 );
wp_set_current_user( $admin );

echo '-- 1. Rezept: anlegen nicht gelistet' . PHP_EOL;
$data = mmm_ul_call(
	'POST',
	'/recipes',
	array(
		'title'    => 'T Nicht gelistetes Rezept',
		'status'   => 'publish',
		'unlisted' => true,
	)
)->get_data();
$rid  = (int) ( $data['id'] ?? 0 );
if ( $rid ) {
	$GLOBALS['MMM_UL_TRASH'][] = $rid;
}
$ok( 'Rezept angelegt', $rid > 0 );
$ok( 'Antwort nennt unlisted true', true === ( $data['unlisted'] ?? null ) );
$ok( 'Meta gesetzt', Mixmymeals_Post_Types::is_unlisted( $rid ) );

echo '-- 2. Rezept: Weglassen lässt stehen, false listet wieder' . PHP_EOL;
$data = mmm_ul_call( 'POST', "/recipes/$rid", array( 'title' => 'T Nicht gelistetes Rezept 2' ) )->get_data();
$ok( 'ohne unlisted bleibt es ausgeblendet', true === ( $data['unlisted'] ?? null ) );
$data = mmm_ul_call( 'POST', "/recipes/$rid", array( 'unlisted' => false ) )->get_data();
$ok( 'false listet wieder', false === ( $data['unlisted'] ?? null ) && ! Mixmymeals_Post_Types::is_unlisted( $rid ) );
$ok( 'false löscht die Zeile', '' === (string) get_post_meta( $rid, Mixmymeals_Post_Types::META_UNLISTED, true ) );
$data = mmm_ul_call( 'POST', "/recipes/$rid", array( 'unlisted' => true ) )->get_data();
$ok( 'true blendet wieder aus', true === ( $data['unlisted'] ?? null ) );
$res = mmm_ul_call( 'POST', "/recipes/$rid", array( 'unlisted' => 'vielleicht' ) );
$ok( 'kein Wahrheitswert: 400', 400 === $res->get_status() );

echo '-- 3. Plan: anlegen, ändern, build' . PHP_EOL;
$data = mmm_ul_call(
	'POST',
	'/meal-plans',
	array(
		'title'    => 'T Nicht gelisteter Plan',
		'status'   => 'publish',
		'unlisted' => true,
	)
)->get_data();
$pid  = (int) ( $data['id'] ?? 0 );
if ( $pid ) {
	$GLOBALS['MMM_UL_TRASH'][] = $pid;
}
$ok( 'Plan angelegt, nicht gelistet', $pid > 0 && true === ( $data['unlisted'] ?? null ) && Mixmymeals_Post_Types::is_unlisted( $pid ) );
$data = mmm_ul_call( 'POST', "/meal-plans/$pid", array( 'title' => 'T Nicht gelisteter Plan 2' ) )->get_data();
$ok( 'ohne unlisted bleibt es ausgeblendet', true === ( $data['unlisted'] ?? null ) );
$data = mmm_ul_call( 'POST', "/meal-plans/$pid", array( 'unlisted' => false ) )->get_data();
$ok( 'false listet wieder', false === ( $data['unlisted'] ?? null ) && ! Mixmymeals_Post_Types::is_unlisted( $pid ) );

$res  = mmm_ul_call(
	'POST',
	'/meal-plans/build',
	array(
		'title'    => 'T Gebauter Plan',
		'status'   => 'draft',
		'unlisted' => true,
		'meals'    => array(
			array(
				'recipe_id' => $rid,
				'day'       => 1,
				'type'      => 'dinner',
				'servings'  => 2,
			),
		),
	)
);
$data = $res->get_data();
$bid  = (int) ( $data['id'] ?? $data['plan']['id'] ?? $data['plan_id'] ?? 0 );
if ( $bid ) {
	$GLOBALS['MMM_UL_TRASH'][] = $bid;
}
$ok( 'build setzt unlisted (Status ' . $res->get_status() . ')', $bid > 0 && Mixmymeals_Post_Types::is_unlisted( $bid ) );

echo '-- 4. Öffentliche Listen lassen nicht Gelistetes aus' . PHP_EOL;
$ok( 'Redakteur sieht das Rezept in /recipes', in_array( $rid, mmm_ul_ids( mmm_ul_call( 'GET', '/recipes' ) ), true ) );
wp_set_current_user( 0 );
$public = array();
for ( $list_page = 1; $list_page <= 50; $list_page++ ) {
	$res    = mmm_ul_call( 'GET', '/recipes', array(), array( 'page' => $list_page ) );
	$public = array_merge( $public, mmm_ul_ids( $res ) );
	if ( $list_page >= (int) ( $res->get_headers()['X-WP-TotalPages'] ?? 0 ) ) {
		break;
	}
}
$ok( 'Besucher sieht es nicht in /recipes', ! in_array( $rid, $public, true ) );
$single = mmm_ul_call( 'GET', "/recipes/$rid" );
$ok( 'Besucher erreicht es über seine ID', 200 === $single->get_status() );
$ok( 'Besucher sieht den gelisteten Plan in /meal-plans', in_array( $pid, mmm_ul_ids( mmm_ul_call( 'GET', '/meal-plans', array(), array( 'per_page' => 100 ) ) ), true ) );
wp_set_current_user( $admin );
Mixmymeals_Post_Types::set_unlisted( $pid, true );
wp_set_current_user( 0 );
$ok( 'nicht gelisteter Plan fehlt für Besucher', ! in_array( $pid, mmm_ul_ids( mmm_ul_call( 'GET', '/meal-plans', array(), array( 'per_page' => 100 ) ) ), true ) );
wp_set_current_user( $admin );

echo '-- 5. Nicht Gelistetes ist noindex und fehlt in den Sitemaps' . PHP_EOL;
$mmm_ul_noindex = static function ( int $post_id, string $type ): bool {
	$GLOBALS['wp_query']     = new WP_Query( array( 'p' => $post_id, 'post_type' => $type ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	return Mixmymeals_Post_Types::is_noindex_view();
};
Mixmymeals_Post_Types::set_unlisted( $rid, true );
$ok( 'nicht gelistetes Rezept ist noindex', $mmm_ul_noindex( $rid, 'mmm_recipe' ) );
$ok( 'nicht gelisteter Plan ist noindex', $mmm_ul_noindex( $pid, 'mmm_meal_plan' ) );
Mixmymeals_Post_Types::set_unlisted( $rid, false );
$ok( 'gelistetes Rezept bleibt indexierbar', ! $mmm_ul_noindex( $rid, 'mmm_recipe' ) );
Mixmymeals_Post_Types::set_unlisted( $rid, true );
$sitemap_ids = get_posts( apply_filters( 'wp_sitemaps_posts_query_args', array( 'post_type' => 'mmm_recipe', 'fields' => 'ids', 'posts_per_page' => -1 ), 'mmm_recipe' ) );
$ok( 'Core-Sitemap lässt es aus', ! in_array( $rid, array_map( 'intval', $sitemap_ids ), true ) );
$yoast = apply_filters( 'wpseo_exclude_from_sitemap_by_post_ids', array( 7 ) );
$ok( 'Yoast-Sitemap schließt Rezept und Plan aus, Vorhandenes bleibt', in_array( $rid, $yoast, true ) && in_array( $pid, $yoast, true ) && in_array( 7, $yoast, true ) );
wp_reset_query();

echo '-- 6. Verstecktes Rezept hat keine eigene Seite, versteckter Plan schon' . PHP_EOL;
$mmm_ul_hide = null;
foreach ( (array) ( $GLOBALS['wp_filter']['template_redirect']->callbacks[0] ?? array() ) as $mmm_ul_cb ) {
	if ( is_array( $mmm_ul_cb['function'] ) && $mmm_ul_cb['function'][0] instanceof Mixmymeals_Post_Types && 'hide_unlisted_recipe' === $mmm_ul_cb['function'][1] ) {
		$mmm_ul_hide = $mmm_ul_cb['function'];
	}
}
$ok( 'hide_unlisted_recipe hängt an template_redirect', null !== $mmm_ul_hide );
$mmm_ul_is_404 = static function ( int $post_id, string $type ) use ( $mmm_ul_hide ): bool {
	$GLOBALS['wp_query']     = new WP_Query( array( 'p' => $post_id, 'post_type' => $type ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	call_user_func( $mmm_ul_hide );
	return is_404();
};
wp_set_current_user( 0 );
$ok( 'Besucher: verstecktes Rezept ist 404', $mmm_ul_is_404( $rid, 'mmm_recipe' ) );
$ok( 'Besucher: versteckter Plan bleibt erreichbar', ! $mmm_ul_is_404( $pid, 'mmm_meal_plan' ) );
$ok( 'kein Link auf das versteckte Rezept', '' === Mixmymeals_Post_Types::recipe_url( $rid ) );
$ok( 'versteckte Rezept-ID gelistet', in_array( $rid, Mixmymeals_Post_Types::hidden_recipe_ids(), true ) );
Mixmymeals_Post_Types::set_unlisted( $rid, false );
$ok( 'Besucher: gelistetes Rezept ist nicht 404', ! $mmm_ul_is_404( $rid, 'mmm_recipe' ) );
$ok( 'gelistetes Rezept hat seinen Link', '' !== Mixmymeals_Post_Types::recipe_url( $rid ) );
$ok( 'Cache nach set_unlisted geleert', ! in_array( $rid, Mixmymeals_Post_Types::hidden_recipe_ids(), true ) );
Mixmymeals_Post_Types::set_unlisted( $rid, true );
wp_set_current_user( $admin );
$ok( 'Redakteur sieht das versteckte Rezept', ! $mmm_ul_is_404( $rid, 'mmm_recipe' ) );
wp_reset_query();

echo PHP_EOL . '=== Aufräumen ===' . PHP_EOL;
foreach ( array_reverse( $GLOBALS['MMM_UL_TRASH'] ) as $trash_id ) {
	foreach ( get_children(
		array(
			'post_parent' => $trash_id,
			'post_type'   => 'mmm_meal',
			'fields'      => 'ids',
		)
	) as $child ) {
		wp_delete_post( $child, true );
	}
	wp_delete_post( $trash_id, true );
}
echo 'entfernt: ' . count( $GLOBALS['MMM_UL_TRASH'] ) . ' Posts' . PHP_EOL;

echo PHP_EOL . '=== Ergebnis ===' . PHP_EOL;
printf( "  %d bestanden, %d fehlgeschlagen\n", (int) $GLOBALS['MMM_UL_PASS'], (int) $GLOBALS['MMM_UL_FAIL'] );
