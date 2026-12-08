<?php
/**
 * Paging between the recipes of one meal (BUS-128): the meals of a plan on
 * the same day with the same meal type, in the plan page's order. The
 * place (Mixmymeals_Meal::slot_meal_ids()), its neighbours, the links and
 * what they carry, [mmm_meal_slot_nav], "Continue with …" on the cooking
 * mode button, locked plans, the Matomo event and its privacy sentence.
 */

$fails = 0;
$ok    = function ( $label, $cond ) use ( &$fails ) {
	if ( ! $cond ) {
		$fails++;
	}
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . PHP_EOL;
};

// Access checks are memoised per request.
$reset = static function () {
	foreach ( array( 'access_checks' => array(), 'access_plans' => array(), 'access_use_recorded' => false ) as $name => $value ) {
		$prop = new ReflectionProperty( 'Mixmymeals_Meal_Plan', $name );
		$prop->setAccessible( true );
		$prop->setValue( null, $value );
	}
};

wp_set_current_user( 1 );

$steps = array(
	array(
		'title'       => 'Kochen',
		'description' => 'Alles kochen.',
		'ingredients' => array(),
	),
);

$recipes = array();
foreach ( array( 'R1 Hauptgericht', 'R2 Beilage', 'R3 Salat', 'R4 Mittag', 'R5 Dienstag', 'R6 Ohne Tag' ) as $title ) {
	$id = wp_insert_post( array( 'post_type' => 'mmm_recipe', 'post_title' => $title, 'post_status' => 'publish' ) );
	( new Mixmymeals_Recipe( $id ) )->set_steps( $steps );
	$recipes[] = $id;
}

$plan_id = wp_insert_post( array( 'post_type' => 'mmm_meal_plan', 'post_title' => 'T Blätterplan', 'post_status' => 'publish' ) );
update_post_meta( $plan_id, 'start_day', 1 );
update_post_meta( $plan_id, 'end_day', 7 );

// Day, type and menu order of each meal. The side (R2) is filed with a
// lower menu order than its creation order suggests, so the test sees the
// plan page's order rather than the IDs'.
$layout = array(
	array( 1, 'dinner', 1 ),
	array( 1, 'dinner', 3 ),
	array( 1, 'dinner', 2 ),
	array( 1, 'lunch', 4 ),
	array( 2, 'dinner', 5 ),
	array( 0, 'dinner', 6 ),
);

$meals = array();
foreach ( $layout as $i => list( $day, $type, $order ) ) {
	$meal = Mixmymeals_Meal::create( 'T Mahlzeit ' . ( $i + 1 ), $plan_id );
	$meal->set_recipe_id( $recipes[ $i ] );
	$meal->set_servings( 2 );
	$meal->set_type( $type );
	if ( $day ) {
		$meal->set_day( $day );
	}
	wp_update_post( array( 'ID' => $meal->get_id(), 'menu_order' => $order ) );
	$meals[] = $meal;
}

list( $m1, $m2, $m3, $m4, $m5, $m6 ) = $meals;

echo '-- 1. The place on the plan' . PHP_EOL;
$order = array_map( static fn( $p ) => (int) $p->ID, ( new Mixmymeals_Meal_Plan( $plan_id ) )->get_meals() );
$slot  = array_values( array_filter( $order, static fn( $id ) => in_array( $id, array( $m1->get_id(), $m2->get_id(), $m3->get_id() ), true ) ) );
$ok( 'Monday dinner holds three meals, in the plan page\'s order', $slot === $m2->slot_meal_ids() && array( $m1->get_id(), $m3->get_id(), $m2->get_id() ) === $slot );
$ok( 'every meal of it answers the same', $m1->slot_meal_ids() === $m3->slot_meal_ids() );
$ok( 'Monday lunch is a place of its own', array( $m4->get_id() ) === $m4->slot_meal_ids() );
$ok( 'Tuesday dinner too', array( $m5->get_id() ) === $m5->slot_meal_ids() );
$ok( 'a meal without a day has no place', array() === $m6->slot_meal_ids() );
$ok( 'and no neighbours', null === $m6->slot_neighbours() );
$ok( 'a meal alone in its place has none either', null === $m4->slot_neighbours() );

$n = $m3->slot_neighbours();
$ok( 'the middle one sees both sides', is_array( $n ) && $m1->get_id() === $n['prev'] && $m2->get_id() === $n['next'] && 2 === $n['position'] && 3 === $n['count'] );
$n = $m1->slot_neighbours();
$ok( 'the first has nothing before it', is_array( $n ) && 0 === $n['prev'] && $m3->get_id() === $n['next'] && 1 === $n['position'] );
$n = $m2->slot_neighbours();
$ok( 'the last nothing after it', is_array( $n ) && $m3->get_id() === $n['prev'] && 0 === $n['next'] && 3 === $n['position'] );

echo '-- 2. [mmm_meal_slot_nav]' . PHP_EOL;
$html = do_shortcode( '[mmm_meal_slot_nav meal_id="' . $m3->get_id() . '"]' );
$ok( 'a nav', false !== strpos( $html, '<nav class="mmm-meal-slot-nav"' ) );
$ok( 'labelled "also in this meal"', false !== strpos( $html, '<span class="mmm-meal-slot-nav__label">' . esc_html__( 'Also in this meal:', 'mixmymeals' ) . '</span>' ) );
$ok( 'lists the main dish', false !== strpos( $html, '<a class="mmm-meal-slot-nav__link" href="' . esc_url( get_permalink( $m1->get_id() ) ) . '">R1 Hauptgericht</a>' ) );
$ok( 'and the side', false !== strpos( $html, '<a class="mmm-meal-slot-nav__link" href="' . esc_url( get_permalink( $m2->get_id() ) ) . '">R2 Beilage</a>' ) );
$ok( 'in the plan page\'s order', strpos( $html, 'R1 Hauptgericht' ) < strpos( $html, 'R2 Beilage' ) );
$ok( 'not itself, no prev/next, no position', false === strpos( $html, 'R3 Salat' ) && false === strpos( $html, '__link--' ) && false === strpos( $html, '__position' ) );
$html = do_shortcode( '[mmm_meal_slot_nav meal_id="' . $m1->get_id() . '"]' );
$ok( 'the first lists the other two', 2 === substr_count( $html, 'mmm-meal-slot-nav__item' ) && false !== strpos( $html, 'R3 Salat' ) && false !== strpos( $html, 'R2 Beilage' ) );
$ok( 'slot_others() is the list', array( $m1->get_id(), $m2->get_id() ) === $m3->slot_others() && array() === $m4->slot_others() );
$ok( 'nothing for a meal alone', '' === do_shortcode( '[mmm_meal_slot_nav meal_id="' . $m4->get_id() . '"]' ) );
$ok( 'nothing for a meal without a day', '' === do_shortcode( '[mmm_meal_slot_nav meal_id="' . $m6->get_id() . '"]' ) );
$ok( 'nothing for a recipe', '' === do_shortcode( '[mmm_meal_slot_nav meal_id="' . $recipes[0] . '"]' ) );

echo '-- 3. Links keep the page\'s parameters' . PHP_EOL;
$_GET['mmm_persons_to_add'] = '1';
$url = $m1->slot_url( $m3->get_id() );
$ok( 'the plan\'s difference', false !== strpos( $url, 'mmm_persons_to_add=1' ) );
unset( $_GET['mmm_persons_to_add'] );
$_GET['mmm_servings'] = '5';
$url = $m1->slot_url( $m3->get_id() );
$ok( 'the page\'s own servings', false !== strpos( $url, 'mmm_servings=5' ) );
$_GET['mmm_servings'] = 'viele';
$ok( 'but not a value the page ignores', false === strpos( $m1->slot_url( $m3->get_id() ), 'mmm_servings' ) );
unset( $_GET['mmm_servings'] );
$ok( 'and nothing where there is nothing to keep', (string) get_permalink( $m3->get_id() ) === $m1->slot_url( $m3->get_id() ) );
$ok( 'the cooking mode asks for itself', false !== strpos( $m1->slot_url( $m3->get_id(), true ), 'mmm_cook=1' ) );

// The access code: the plan is sold, the request carries a code for it.
$key = Mixmymeals_Meal_Plan::create_access_key( $plan_id, 'ZZ-SLOT' );
wp_update_post( array( 'ID' => $plan_id, 'post_password' => 'geheim' ) );
wp_set_current_user( 0 );
$_GET['mmm_key'] = is_array( $key ) ? $key['code'] : '';
$reset();
$ok( 'the access code', false !== strpos( $m1->slot_url( $m3->get_id() ), 'mmm_key=' ) );
$ok( 'and with the code the nav shows', '' !== do_shortcode( '[mmm_meal_slot_nav meal_id="' . $m3->get_id() . '"]' ) );

echo '-- 4. A locked plan names none of its meals' . PHP_EOL;
unset( $_GET['mmm_key'] );
$reset();
$ok( 'the plan is locked to this visitor', Mixmymeals_Post_Types::is_locked( $m3->get_id() ) );
$ok( 'no neighbours', null === $m3->slot_neighbours() );
$ok( 'no nav', '' === do_shortcode( '[mmm_meal_slot_nav meal_id="' . $m3->get_id() . '"]' ) );
wp_set_current_user( 1 );
wp_update_post( array( 'ID' => $plan_id, 'post_password' => '' ) );
$reset();

echo '-- 5. "Continue with …" on the cooking mode button' . PHP_EOL;
$button = static function ( Mixmymeals_Meal $meal ): string {
	global $post;
	$post = get_post( $meal->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	setup_postdata( $post );
	$html = do_shortcode( '[mmm_cook_mode_button_for_a_single_meal]' );
	wp_reset_postdata();
	return $html;
};

delete_option( 'mixmymeals_matomo_cook_next_event' );
$html = $button( $m1 );
$ok( 'the first leads on to the next', false !== strpos( $html, 'data-cook-next-url="' . esc_url( add_query_arg( 'mmm_cook', '1', get_permalink( $m3->get_id() ) ) ) . '"' ) );
$ok( 'naming it', false !== strpos( $html, 'data-cook-next-title="R3 Salat"' ) );
$ok( 'no event while it is off', false === strpos( $html, 'data-cook-next-track' ) );
$ok( 'the last leads nowhere', false === strpos( $button( $m2 ), 'data-cook-next-url' ) );
$ok( 'nor does a meal alone', false === strpos( $button( $m4 ), 'data-cook-next-url' ) && false === strpos( $button( $m4 ), 'data-cook-slot' ) );
$mmm_slot = preg_match( '/data-cook-slot="([^"]*)"/', $button( $m2 ), $mmm_m ) ? json_decode( html_entity_decode( $mmm_m[1], ENT_QUOTES ), true ) : null;
$ok( 'the last still lists the others for switching', is_array( $mmm_slot ) && array( 'R1 Hauptgericht', 'R3 Salat' ) === array_column( $mmm_slot, 'title' ) );
$mmm_mid = preg_match( '/data-cook-slot="([^"]*)"/', $button( $m3 ), $mmm_m ) ? json_decode( html_entity_decode( $mmm_m[1], ENT_QUOTES ), true ) : null;
$ok( 'in cycling order: after it first, then round', is_array( $mmm_mid ) && array( 'R2 Beilage', 'R1 Hauptgericht' ) === array_column( $mmm_mid, 'title' ) );
$ok( 'each opening the cooking mode there', is_array( $mmm_slot ) && add_query_arg( 'mmm_cook', '1', get_permalink( $m1->get_id() ) ) === $mmm_slot[0]['url'] );

update_option( 'mixmymeals_matomo_cook_next_event', 'on' );
update_option( 'mixmymeals_matomo_cook_next_event_name', '{recipe} ({position}/{count})' );
$html = $button( $m1 );
$ok( 'with the event on, it carries it', false !== strpos( $html, 'data-cook-next-track=' ) );
$ok( 'named after the next recipe and its place', false !== strpos( html_entity_decode( $html ), '"name":"R3 Salat (2\/3)"' ) );

echo '-- 6. Matomo registry and privacy text' . PHP_EOL;
$ok( 'the event is in the registry', isset( Mixmymeals_Shortcodes::tracking_events()['cook_next'] ) );
$sentence = rtrim( __( 'moving in the cooking mode to another recipe of the same meal, with that recipe and its place in the meal', 'mixmymeals' ), '.' );
$ok( 'the privacy text names it while it is on', false !== strpos( wp_strip_all_tags( Mixmymeals_Privacy::policy_section_html() ), $sentence ) );
delete_option( 'mixmymeals_matomo_cook_next_event' );
delete_option( 'mixmymeals_matomo_cook_next_event_name' );
$ok( 'and not once it is off', false === strpos( wp_strip_all_tags( Mixmymeals_Privacy::policy_section_html() ), $sentence ) );

echo '-- 7. Scripts' . PHP_EOL;
$dir = dirname( __DIR__ ) . '/assets/js/';
foreach ( array( 'frontend.js', 'frontend.min.js' ) as $file ) {
	$js = (string) file_get_contents( $dir . $file );
	$ok( $file . ' offers "Continue with …"', false !== strpos( $js, 'mmm-cook-mode-continue' ) && false !== strpos( $js, 'cookNextUrl' ) );
	$ok( $file . ' opens the cooking mode under ?mmm_cook=1', false !== strpos( $js, 'mmm_cook' ) );
	$ok( $file . ' offers "Switch recipe"', false !== strpos( $js, 'mmm-cook-mode-switch' ) && false !== strpos( $js, 'cookSlot' ) );
}

// Clean up.
foreach ( $meals as $meal ) {
	wp_delete_post( $meal->get_id(), true );
}
wp_delete_post( $plan_id, true );
foreach ( $recipes as $id ) {
	wp_delete_post( $id, true );
}

echo PHP_EOL . ( $fails ? "$fails FAILURES" : 'all assertions passed' ) . PHP_EOL;
