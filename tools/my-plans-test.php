<?php
/**
 * „Meine Pläne“: das Planarchiv mit ?mmm_mine=<IDs> zeigt genau diese Pläne
 * (nicht gelistete eingeschlossen, Entwürfe und Passwortpläne nicht),
 * bereinigt die Liste, ist noindex, der Umschalter trägt den Link, der
 * Datenschutztext nennt den Speicher.
 *
 * Läuft gegen eine echte Installation, legt Pläne „T …“ an und löscht sie.
 *
 * wp --exec="define('DB_HOST','localhost:<socket>');" eval-file \
 *    wp-content/plugins/mixmymeals/tools/my-plans-test.php
 *
 * @package MixMyMeals
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$GLOBALS['MMM_MP_FAIL'] = 0;
$GLOBALS['MMM_MP_PASS'] = 0;

$ok = static function ( string $label, bool $cond ): void {
	if ( $cond ) {
		++$GLOBALS['MMM_MP_PASS'];
	} else {
		++$GLOBALS['MMM_MP_FAIL'];
	}
	echo esc_html( ( $cond ? 'ok   ' : 'FAIL ' ) . $label ) . PHP_EOL;
};

echo '-- 0. Richtige Seite?' . PHP_EOL;
echo '     home_url() = ' . esc_url( home_url() ) . PHP_EOL;
if ( preg_match( '/(^|\.)(speisengeplant|stopfnicht)\.de$/', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
	echo 'Abbruch: das ist keine lokale Seite.' . PHP_EOL;
	return;
}

wp_set_current_user( 0 );

$made = array();
$plan = static function ( string $title, string $status = 'publish', string $password = '' ) use ( &$made ): int {
	$id     = (int) wp_insert_post(
		array(
			'post_type'     => 'mmm_meal_plan',
			'post_title'    => $title,
			'post_status'   => $status,
			'post_password' => $password,
		)
	);
	$made[] = $id;
	return $id;
};

$listed   = $plan( 'T Mein Plan gelistet' );
$unlisted = $plan( 'T Mein Plan nicht gelistet' );
Mixmymeals_Post_Types::set_unlisted( $unlisted, true );
$draft  = $plan( 'T Mein Plan Entwurf', 'draft' );
$locked = $plan( 'T Mein Plan Passwort', 'publish', 'geheim' );
$other  = $plan( 'T Fremder Plan' );

/**
 * Stellt die Archivanfrage als Hauptabfrage, wie WordPress sie stellt.
 *
 * @param array $get $_GET der Anfrage.
 * @return int[] Gefundene IDs.
 */
function mmm_mp_archive( array $get ): array {
	$_GET                    = $get;
	$GLOBALS['wp_the_query'] = new WP_Query();
	$GLOBALS['wp_query']     = $GLOBALS['wp_the_query'];
	$posts                   = $GLOBALS['wp_query']->query(
		array_merge(
			array(
				'post_type'      => 'mmm_meal_plan',
				'posts_per_page' => 100,
			),
			isset( $get['mmm_uncategorized'] ) ? array( 'mmm_uncategorized' => $get['mmm_uncategorized'] ) : array()
		)
	);
	return array_map( static fn( $p ) => (int) $p->ID, $posts );
}

echo '-- 1. Auswahl' . PHP_EOL;
$mine = implode( ',', array( $unlisted, $listed, $draft, $locked, 'x', -3, $listed ) );
$ids  = mmm_mp_archive( array( 'mmm_mine' => $mine ) );
$ok( 'Ansicht erkannt', Mixmymeals_Shortcodes::my_plans_requested() );
$ok( 'IDs bereinigt (Müll, Doppelte, negative raus)', array( $unlisted, $listed, $draft, $locked, 3 ) === Mixmymeals_Shortcodes::my_plan_ids() );
$ok( 'gelisteter Plan dabei', in_array( $listed, $ids, true ) );
$ok( 'nicht gelisteter Plan dabei', in_array( $unlisted, $ids, true ) );
$ok( 'Entwurf nicht dabei', ! in_array( $draft, $ids, true ) );
$ok( 'Passwortplan nicht dabei', ! in_array( $locked, $ids, true ) );
$ok( 'fremder Plan nicht dabei', ! in_array( $other, $ids, true ) );

$found = Mixmymeals_Shortcodes::my_plans_found();
sort( $found );
$want = array( $listed, $unlisted );
sort( $want );
$ok( 'found = was gezeigt werden kann', $want === $found );

$ok( 'noindex', true === Mixmymeals_Shortcodes::filter_archive_noindex( false ) );

$switch = ( new Mixmymeals_Shortcodes() )->mmm_meal_plan_category_switcher_callback();
// Ohne Kategorien gibt der Umschalter nichts aus; dann gibt es nichts zu prüfen.
if ( '' !== $switch ) {
	$ok( 'Link aktiv und sichtbar', (bool) preg_match( '/class="meal-plan-switcher__mine active"[^>]*data-my-plans-link[^>]*>/', $switch ) && false === strpos( $switch, 'data-my-plans-link data-archive-url="' . esc_url( get_post_type_archive_link( 'mmm_meal_plan' ) ) . '" hidden' ) );
	$ok( '„Liste vergessen“ da', false !== strpos( $switch, 'data-my-plans-forget' ) );
} else {
	echo '     (keine Plan-Kategorien: Umschalter leer, übersprungen)' . PHP_EOL;
}

echo '-- 2. Leer und ohne Ansicht' . PHP_EOL;
$ids = mmm_mp_archive( array( 'mmm_mine' => '' ) );
$ok( 'leere Liste zeigt nichts', array() === $ids );
$ok( 'leere Liste: found leer', array() === Mixmymeals_Shortcodes::my_plans_found() );

$many = implode( ',', range( 1, 80 ) );
mmm_mp_archive( array( 'mmm_mine' => $many ) );
$ok( 'höchstens MY_PLANS_MAX IDs', Mixmymeals_Shortcodes::MY_PLANS_MAX === count( Mixmymeals_Shortcodes::my_plan_ids() ) );

$ids = mmm_mp_archive( array() );
$ok( 'ohne Parameter keine Ansicht', ! Mixmymeals_Shortcodes::my_plans_requested() && null === Mixmymeals_Shortcodes::my_plans_found() );
$ok( 'ohne Parameter kein nicht gelisteter Plan', ! in_array( $unlisted, $ids, true ) );
$ok( 'ohne Parameter nicht noindex', false === Mixmymeals_Shortcodes::filter_archive_noindex( false ) );

echo '-- 3. Datenschutztext' . PHP_EOL;
$policy = Mixmymeals_Privacy::policy_section_html();
$ok( 'nennt mmm_my_plans_v1', false !== strpos( $policy, 'mmm_my_plans_v1' ) );

echo '-- Aufräumen' . PHP_EOL;
foreach ( $made as $mmm_mp_id ) {
	wp_delete_post( $mmm_mp_id, true );
}
$_GET = array();

printf( '%d ok, %d FAIL' . PHP_EOL, (int) $GLOBALS['MMM_MP_PASS'], (int) $GLOBALS['MMM_MP_FAIL'] );
