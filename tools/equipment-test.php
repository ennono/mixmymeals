<?php
/**
 * Round trip through save_equipment_metabox(), the shape the units and meals
 * boxes are tested in: through the callback, not through the setters.
 */

$fails = 0;
$ok    = function ( $label, $cond ) use ( &$fails ) {
	if ( ! $cond ) {
		$fails++;
	}
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . PHP_EOL;
};

wp_set_current_user( 1 );

$recipe_id = wp_insert_post( array( 'post_type' => 'mmm_recipe', 'post_title' => 'ZZ Equip Recipe', 'post_status' => 'publish' ) );
$other_id  = wp_insert_post( array( 'post_type' => 'mmm_recipe', 'post_title' => 'ZZ Equip Recipe 2', 'post_status' => 'publish' ) );

$pan  = Mixmymeals_Equipment::create( 'ZZ Eisenpfanne' );
$pot  = Mixmymeals_Equipment::create( 'ZZ Bräter' );
$meta = new Mixmymeals_Post_Meta();

$post_box = function ( array $fields ) use ( $recipe_id, $meta ) {
	$_POST                         = $fields;
	$_POST['mmm_equipment_nonce']  = wp_create_nonce( 'mmm_equipment_save' );
	$meta->save_equipment_metabox( $recipe_id );
	$_POST = array();
};

$equip_of = function ( $id = null ) use ( $recipe_id ) {
	return array_map( 'intval', ( new Mixmymeals_Recipe( $id ?: $recipe_id ) )->get_equipment() );
};

echo '-- 1. Ticking' . PHP_EOL;
$post_box( array( 'mmm_equipment' => array( $pan->get_id() ) ) );
$ok( 'pan stored', array( $pan->get_id() ) === $equip_of() );

echo '-- 2. Ticking a second, unticking the first' . PHP_EOL;
$post_box( array( 'mmm_equipment' => array( $pot->get_id() ) ) );
$ok( 'only the pot left', array( $pot->get_id() ) === $equip_of() );

echo '-- 3. Renaming' . PHP_EOL;
$post_box( array(
	'mmm_equipment'        => array( $pot->get_id() ),
	'mmm_equipment_titles' => array( $pot->get_id() => 'ZZ Schmortopf' ),
) );
$ok( 'renamed', 'ZZ Schmortopf' === ( new Mixmymeals_Equipment( $pot->get_id() ) )->get_title() );

echo '-- 4. An empty name keeps the stored one' . PHP_EOL;
$post_box( array(
	'mmm_equipment'        => array( $pot->get_id() ),
	'mmm_equipment_titles' => array( $pot->get_id() => '   ' ),
) );
$ok( 'name kept', 'ZZ Schmortopf' === ( new Mixmymeals_Equipment( $pot->get_id() ) )->get_title() );

echo '-- 5. A rename reaches the other recipe too' . PHP_EOL;
( new Mixmymeals_Recipe( $other_id ) )->set_equipment( array( $pot->get_id() ) );
$post_box( array(
	'mmm_equipment'        => array( $pot->get_id() ),
	'mmm_equipment_titles' => array( $pot->get_id() => 'ZZ Römertopf' ),
) );
$ok( 'one post, one name', 'ZZ Römertopf' === get_post( $pot->get_id() )->post_title );
$ok( 'other recipe still points at it', in_array( $pot->get_id(), $equip_of( $other_id ), true ) );

echo '-- 6. The empty row creates and ticks' . PHP_EOL;
$before = wp_count_posts( 'mmm_equipment' )->publish;
$post_box( array( 'mmm_equipment' => array( $pot->get_id() ), 'mmm_equipment_new' => 'ZZ Springform 26 cm' ) );
$new = get_posts( array( 'post_type' => 'mmm_equipment', 'title' => 'ZZ Springform 26 cm', 'posts_per_page' => 1, 'fields' => 'ids', 'post_status' => 'any' ) );
$ok( 'created', 1 === count( $new ) );
$ok( 'ticked on the recipe', in_array( (int) $new[0], $equip_of(), true ) );
$ok( 'the pot is still ticked', in_array( $pot->get_id(), $equip_of(), true ) );

echo '-- 7. The same form posted twice, as the block editor does' . PHP_EOL;
/*
 * The second save carries the checkbox list the first one was rendered with,
 * so it cannot contain what the first save created. That is exactly how the
 * new piece used to lose its tick.
 */
$row = array( 'mmm_equipment' => array( $pot->get_id() ), 'mmm_equipment_new' => 'ZZ Dampfgarer' );
$post_box( $row );
$post_box( $row );
$steamer = get_posts( array( 'post_type' => 'mmm_equipment', 'title' => 'ZZ Dampfgarer', 'posts_per_page' => -1, 'fields' => 'ids', 'post_status' => 'any' ) );
$ok( 'exactly one created', 1 === count( $steamer ) );
$ok( 'and it is still ticked after the second save', in_array( (int) $steamer[0], $equip_of(), true ) );

echo '-- 8. A name that already exists is reused, not duplicated' . PHP_EOL;
$post_box( array( 'mmm_equipment' => array(), 'mmm_equipment_new' => 'ZZ Römertopf' ) );
$ok( 'no second pot', 1 === count( get_posts( array( 'post_type' => 'mmm_equipment', 'title' => 'ZZ Römertopf', 'posts_per_page' => -1, 'fields' => 'ids', 'post_status' => 'any' ) ) ) );
$ok( 'the existing one is ticked', in_array( $pot->get_id(), $equip_of(), true ) );

echo '-- 9. Without the nonce nothing is written' . PHP_EOL;
$_POST = array( 'mmm_equipment' => array(), 'mmm_equipment_titles' => array( $pot->get_id() => 'ZZ Gehackt' ) );
$meta->save_equipment_metabox( $recipe_id );
$_POST = array();
$ok( 'unsigned post ignored', 'ZZ Römertopf' === ( new Mixmymeals_Equipment( $pot->get_id() ) )->get_title() );
$ok( 'selection untouched', in_array( $pot->get_id(), $equip_of(), true ) );

echo '-- 10. Counting in one pass' . PHP_EOL;
$post_box( array( 'mmm_equipment' => array( $pot->get_id(), $pan->get_id() ) ) );
$counts = Mixmymeals_Equipment::usage_counts();
$ok( 'pot counted in both recipes', 2 === (int) ( $counts[ $pot->get_id() ] ?? 0 ) );
$ok( 'pan counted in one', 1 === (int) ( $counts[ $pan->get_id() ] ?? 0 ) );
$ok( 'count_recipes agrees', 2 === ( new Mixmymeals_Equipment( $pot->get_id() ) )->count_recipes() );

echo '-- 11. The cached list is dropped when a recipe changes' . PHP_EOL;
$fresh = Mixmymeals_Equipment::create( 'ZZ Wok' );
( new Mixmymeals_Recipe( $recipe_id ) )->set_equipment( array( $fresh->get_id() ) );
$ok( 'list picks the recipe up at once', in_array( $recipe_id, $fresh->get_recipe_ids(), true ) );
( new Mixmymeals_Recipe( $recipe_id ) )->set_equipment( array() );
$ok( 'and drops it again', ! in_array( $recipe_id, ( new Mixmymeals_Equipment( $fresh->get_id() ) )->get_recipe_ids(), true ) );

echo '-- 12. The AJAX that adds and renames without saving the recipe' . PHP_EOL;
/*
 * wp_send_json_* ends the request, so each call runs behind a handler that
 * turns the exit into an exception. That is the only way to drive these from
 * a script; everything they do happens before the send.
 */
$call = function ( $method, array $post ) use ( $meta ) {
	$_POST          = $post;
	$_POST['nonce'] = $post['nonce'] ?? wp_create_nonce( 'mmm_equipment_ajax' );
	$_REQUEST       = $_POST;

	/*
	 * wp_send_json_* echoes and then calls wp_die(), which in a script ends
	 * the process outright — the first assertion would be the last. Swapping
	 * the die handler for one that throws turns the end of the response into
	 * something a test can catch; the JSON is already in the buffer by then.
	 */
	$thrower = static function () {
		return static function () {
			throw new \RuntimeException( 'wp_die' );
		};
	};

	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $thrower );
	add_filter( 'wp_die_handler', $thrower );
	ob_start();

	try {
		$meta->$method();
	} catch ( \Throwable $e ) {
		unset( $e );
	}

	$raw = ob_get_clean();
	remove_filter( 'wp_die_handler', $thrower );
	remove_filter( 'wp_die_ajax_handler', $thrower );
	remove_filter( 'wp_doing_ajax', '__return_true' );
	$_POST = array();
	$_REQUEST = array();

	$out = json_decode( $raw, true );

	return is_array( $out ) ? $out : array( 'raw' => $raw );
};

$res = $call( 'ajax_add_equipment', array( 'title' => 'ZZ Schnellkochtopf' ) );
$ok( 'add answers success', ! empty( $res['success'] ) );
$added = (int) ( $res['data']['id'] ?? 0 );
$ok( 'the piece exists now', 'mmm_equipment' === get_post_type( $added ) );
$ok( 'and comes back as a ready row', false !== strpos( (string) ( $res['data']['html'] ?? '' ), 'mmm_equipment_titles[' . $added . ']' ) );
$ok( 'ticked in that row', (bool) preg_match( '/value="' . $added . '"\s+checked/', (string) ( $res['data']['html'] ?? '' ) ) );
$ok( 'but not yet on the recipe', ! in_array( $added, $equip_of(), true ) );

$again = $call( 'ajax_add_equipment', array( 'title' => 'ZZ Schnellkochtopf' ) );
$ok( 'the same name returns the same piece', $added === (int) ( $again['data']['id'] ?? 0 ) );
$ok( 'and no second one was made', 1 === count( get_posts( array( 'post_type' => 'mmm_equipment', 'title' => 'ZZ Schnellkochtopf', 'posts_per_page' => -1, 'fields' => 'ids', 'post_status' => 'any' ) ) ) );

$empty = $call( 'ajax_add_equipment', array( 'title' => '   ' ) );
$ok( 'an empty name is refused', empty( $empty['success'] ) );

$ren = $call( 'ajax_rename_equipment', array( 'id' => $added, 'title' => 'ZZ Dampfdrucktopf' ) );
$ok( 'rename answers success', ! empty( $ren['success'] ) );
$ok( 'and persisted at once', 'ZZ Dampfdrucktopf' === get_post( $added )->post_title );

$blank = $call( 'ajax_rename_equipment', array( 'id' => $added, 'title' => '' ) );
$ok( 'an empty rename is refused', empty( $blank['success'] ) );
$ok( 'and hands back the stored name', 'ZZ Dampfdrucktopf' === ( $blank['data']['title'] ?? '' ) );
$ok( 'which is still the stored one', 'ZZ Dampfdrucktopf' === get_post( $added )->post_title );

$call( 'ajax_add_equipment', array( 'title' => 'ZZ Ohne Nonce', 'nonce' => 'wrong' ) );
$ok( 'without a nonce nothing is created', ! get_posts( array( 'post_type' => 'mmm_equipment', 'title' => 'ZZ Ohne Nonce', 'posts_per_page' => 1, 'fields' => 'ids', 'post_status' => 'any' ) ) );

echo '-- 13. The box renders what the handler reads' . PHP_EOL;
( new Mixmymeals_Recipe( $recipe_id ) )->set_equipment( array( $pot->get_id() ) );
ob_start();
$meta->render_equipment_meta_box_content( get_post( $recipe_id ) );
$html = ob_get_clean();
$ok( 'nonce present', false !== strpos( $html, 'mmm_equipment_nonce' ) );
$ok( 'rename field present', false !== strpos( $html, 'mmm_equipment_titles[' . $pot->get_id() . ']' ) );
$ok( 'new field present', false !== strpos( $html, 'mmm_equipment_new"' ) );
$ok( 'the ticked one is checked', (bool) preg_match( '/value="' . $pot->get_id() . '"\s+checked/', $html ) );
$ok( 'no delete control', false === stripos( $html, 'mmm_equipment_delete' ) );

echo '-- 14. Equipment pages and archive (4.21.0)' . PHP_EOL;
$sc     = new Mixmymeals_Shortcodes();
$third  = wp_insert_post( array( 'post_type' => 'mmm_recipe', 'post_title' => 'ZZ Equip Recipe 3', 'post_status' => 'publish' ) );
$grater = Mixmymeals_Equipment::create( 'ZZ Reibe' );
$unused = Mixmymeals_Equipment::create( 'ZZ Ungenutzt' );
$cat    = wp_insert_term( 'ZZ Töpfe', 'mmm_equipment_category', array( 'slug' => 'zz-toepfe' ) );
wp_set_object_terms( $pot->get_id(), array( (int) $cat['term_id'] ), 'mmm_equipment_category' );

// pot in all three, pan in two, grater in one.
( new Mixmymeals_Recipe( $recipe_id ) )->set_equipment( array( $pot->get_id(), $pan->get_id() ) );
( new Mixmymeals_Recipe( $other_id ) )->set_equipment( array( $pot->get_id(), $pan->get_id(), $grater->get_id() ) );
( new Mixmymeals_Recipe( $third ) )->set_equipment( array( $pot->get_id() ) );

$ok( 'count_recipes reads the fresh recipes (memo emptied by set_equipment)', 3 === $pot->count_recipes() );
$ok( 'list and count agree', count( $pot->get_recipe_ids() ) === $pot->count_recipes() );
// Meta written around set_equipment() (core meta route, old imports) may hold strings.
update_post_meta( $third, '_mmm_equipment', array( (string) $pot->get_id() ) );
Mixmymeals_Equipment::flush_recipe_cache( array() );
$ok( 'string IDs in the meta are found by the list too', in_array( $third, $pot->get_recipe_ids(), true ) && 3 === $pot->count_recipes() );
$ok( 'list is A–Z and honours the limit', array( $recipe_id, $other_id ) === $pot->get_recipe_ids( 2 ) );
$ok( 'used_with: pan twice, grater once, in that order', array( $pan->get_id() => 2, $grater->get_id() => 1 ) === $pot->used_with() );
$ok( 'used_with honours the limit', array( $pan->get_id() => 2 ) === $pot->used_with( 1 ) );
$ok( 'a piece is never used with itself', ! isset( $pan->used_with()[ $pan->get_id() ] ) );
$pop = Mixmymeals_Equipment::popular();
$ok( 'popular ranks pot before pan before grater', array_search( $pot->get_id(), array_keys( $pop ), true ) < array_search( $pan->get_id(), array_keys( $pop ), true )
	&& array_search( $pan->get_id(), array_keys( $pop ), true ) < array_search( $grater->get_id(), array_keys( $pop ), true ) );
$ok( 'popular leaves unused out', ! isset( $pop[ $unused->get_id() ] ) );

wp_update_post( array( 'ID' => $grater->get_id(), 'post_status' => 'draft' ) );
Mixmymeals_Equipment::flush_recipe_cache( array( $grater->get_id() ) );
$ok( 'a draft piece is not offered as used with', ! isset( $pot->used_with()[ $grater->get_id() ] ) );
wp_update_post( array( 'ID' => $grater->get_id(), 'post_status' => 'publish' ) );

// The hero once counted at most 24: it read the capped recipe list.
$html = $sc->mmm_equipment_hero_callback( array( 'id' => $pot->get_id() ) );
$ok( 'hero chip counts 3', false !== strpos( $html, Mixmymeals_Shortcodes::equipment_recipes_text( 3 ) ) );
$ok( 'recipe count text = hero chip text', Mixmymeals_Shortcodes::equipment_recipes_text( 3 ) === html_entity_decode( $sc->mmm_equipment_recipe_count_callback( array( 'post_id' => $pot->get_id() ) ) ) );
$ok( 'recipe count is empty at zero', '' === $sc->mmm_equipment_recipe_count_callback( array( 'post_id' => $unused->get_id() ) ) );
$ok( 'recipe count is empty off equipment', '' === $sc->mmm_equipment_recipe_count_callback( array( 'post_id' => $recipe_id ) ) );

$html = $sc->mmm_equipment_used_with_callback( array( 'post_id' => $pot->get_id() ) );
$ok( 'used-with list links the pan', false !== strpos( $html, (string) get_permalink( $pan->get_id() ) ) && false !== strpos( $html, 'mmm-equipment-used-with__count' ) );
$ok( 'used-with is empty without companions', '' === $sc->mmm_equipment_used_with_callback( array( 'post_id' => $unused->get_id() ) ) );

$html = $sc->mmm_equipment_categories_callback( array( 'post_id' => $pot->get_id() ) );
$ok( 'categories chip', false !== strpos( $html, 'ZZ Töpfe' ) && false === strpos( $html, '<a ' ) );
$ok( 'no categories, no output', '' === $sc->mmm_equipment_categories_callback( array( 'post_id' => $pan->get_id() ) ) );
// 4.21.2: the categories stand in the hero's chip row, beside the count.
$html = $sc->mmm_equipment_hero_callback( array( 'id' => $pot->get_id() ) );
$ok( 'hero carries the category chip', 1 === preg_match( '~<div class="mmm-plan-hero__meta">.*mmm-chip--stat.*mmm-chip--category[^>]*>.*ZZ Töpfe</span>.*</div>~s', $html ) );
$ok( 'hero without category has no category chip', false === strpos( $sc->mmm_equipment_hero_callback( array( 'id' => $pan->get_id() ) ), 'mmm-chip--category' ) );

update_option( 'mixmymeals_equipment_index_counts', 'on' );
update_option( 'mixmymeals_equipment_index_hide_unused', '' );
$html = $sc->mmm_equipment_index_callback();
$ok( 'index: group carries its anchor', false !== strpos( $html, 'id="mmm-equipment-cat-zz-toepfe"' ) );
$ok( 'index: count beside the pot', false !== strpos( $html, esc_html( get_the_title( $pot->get_id() ) ) . ' <span class="mmm-equipment-index__count" aria-hidden="true">(3)</' ) );
$ok( 'index: unused piece listed', false !== strpos( $html, 'ZZ Ungenutzt' ) );
$ok( 'index: counts="0" drops the numbers', false === strpos( $sc->mmm_equipment_index_callback( array( 'counts' => '0' ) ), 'mmm-equipment-index__count' ) );
update_option( 'mixmymeals_equipment_index_hide_unused', 'on' );
$ok( 'index: hiding unused (setting)', false === strpos( $sc->mmm_equipment_index_callback(), 'ZZ Ungenutzt' ) );
$ok( 'index: hide_unused="0" overrides the setting', false !== strpos( $sc->mmm_equipment_index_callback( array( 'hide_unused' => '0' ) ), 'ZZ Ungenutzt' ) );
delete_option( 'mixmymeals_equipment_index_hide_unused' );
$html = $sc->mmm_equipment_index_callback( array( 'category' => 'zz-toepfe' ) );
$ok( 'index: category limits to the pot', false !== strpos( $html, esc_html( get_the_title( $pot->get_id() ) ) ) && false === strpos( $html, 'ZZ Reibe' ) );
$ok( 'index: unknown category prints a note for editors', false !== strpos( $sc->mmm_equipment_index_callback( array( 'category' => 'gibt-es-nicht' ) ), 'mmm-embed--missing' ) );

$nav = $sc->mmm_equipment_category_nav_callback();
$ok( 'nav links the index anchors', false !== strpos( $nav, 'href="#mmm-equipment-cat-zz-toepfe"' ) && false !== strpos( $nav, 'href="#mmm-equipment-cat-other"' ) );
$ok( 'count text names a number', (bool) preg_match( '/\d/', $sc->mmm_equipment_count_callback() ) );

update_option( 'mixmymeals_equipment_popular_limit', '1' );
$ok( 'popular: limit from the setting', 1 === substr_count( $sc->mmm_equipment_popular_callback(), '<li' ) );
$ok( 'popular: attribute beats the setting', 2 <= substr_count( $sc->mmm_equipment_popular_callback( array( 'limit' => '2' ) ), '<li' ) );
delete_option( 'mixmymeals_equipment_popular_limit' );
$ok( 'limit setting: empty = default', 6 === Mixmymeals_Equipment::limit_setting( 'used_with', 6 ) );
update_option( 'mixmymeals_equipment_used_with_limit', '500' );
$ok( 'limit setting: capped', Mixmymeals_Equipment::LIMIT_MAX === Mixmymeals_Equipment::limit_setting( 'used_with', 6 ) );
delete_option( 'mixmymeals_equipment_used_with_limit' );

update_option( 'mixmymeals_all_equipment_description', 'ZZ Einleitung <strong>fett</strong><script>x</script>' );
$html = $sc->mmm_equipment_archive_description_callback();
$ok( 'archive description printed, filtered', false !== strpos( $html, '<strong>fett</strong>' ) && false === strpos( $html, '<script' ) );
delete_option( 'mixmymeals_all_equipment_description' );
$ok( 'archive description empty = nothing', '' === $sc->mmm_equipment_archive_description_callback() );
delete_option( 'mixmymeals_equipment_index_counts' );

wp_delete_post( $third, true );
wp_delete_term( (int) $cat['term_id'], 'mmm_equipment_category' );

echo '-- 15. Equipment named in the steps but not listed (audit)' . PHP_EOL;
$wok   = Mixmymeals_Equipment::create( 'ZZ Wok' );
$mixer = Mixmymeals_Equipment::create( 'ZZ Stabmixer' );
$wok_recipe = wp_insert_post( array( 'post_type' => 'mmm_recipe', 'post_title' => 'ZZ Equip Mentions', 'post_status' => 'draft' ) );

$mixer->set_match_terms( "ZZ Pürierstab\n zz pürierstab ,x, ZZ Mixgerät" );
$ok( 'match terms: cleaned, unique ignoring case, one letter dropped', array( 'ZZ Pürierstab', 'ZZ Mixgerät' ) === $mixer->get_match_terms() );

( new Mixmymeals_Recipe( $wok_recipe ) )->set_steps(
	array(
		array( 'title' => 'Anbraten', 'description' => '<p>Öl im ZZ Woks erhitzen.</p><p>Alles mit dem zz pürierstab fein pürieren.</p>', 'ingredients' => array() ),
		array( 'title' => 'Garen', 'description' => 'In einer Pfanne oder einem ZZ Wokpfännchen garen.', 'ingredients' => array() ),
	)
);
$hits = static fn() => array_column( Mixmymeals_Equipment::unassigned_mentions( $wok_recipe ), 'term', 'id' );
$found = $hits();
$ok( 'title with ending matches', isset( $found[ $wok->get_id() ] ) );
$ok( 'match term matches, ignoring case', 'ZZ Pürierstab' === ( $found[ $mixer->get_id() ] ?? '' ) );

( new Mixmymeals_Recipe( $wok_recipe ) )->set_equipment( array( $wok->get_id() ) );
$found = $hits();
$ok( 'listed piece is not reported', ! isset( $found[ $wok->get_id() ] ) && isset( $found[ $mixer->get_id() ] ) );

$mixer->set_match_terms( array() );
$ok( 'empty match terms delete the row', '' === get_post_meta( $mixer->get_id(), Mixmymeals_Equipment::META_MATCH_TERMS, true ) );
$ok( 'without the term the mixer is not found', ! isset( $hits()[ $mixer->get_id() ] ) );

( new Mixmymeals_Recipe( $wok_recipe ) )->set_equipment( array() );
( new Mixmymeals_Recipe( $wok_recipe ) )->set_steps(
	array( array( 'title' => 'Garen', 'description' => 'In einer Pfanne oder im ZZ Wok garen.', 'ingredients' => array() ) )
);
$ok( 'a sentence with "oder" does not count', ! isset( $hits()[ $wok->get_id() ] ) );

( new Mixmymeals_Recipe( $wok_recipe ) )->set_steps(
	array(
		array( 'title' => 'Ansetzen', 'description' => 'Öl im ZZ Wok oder in einer Pfanne erhitzen.', 'ingredients' => array() ),
		array( 'title' => 'Garen', 'description' => 'Gemüse in den ZZ Wok geben.', 'ingredients' => array() ),
	)
);
$ok( 'a choice offered once rules the piece out for the whole recipe', ! isset( $hits()[ $wok->get_id() ] ) );

( new Mixmymeals_Recipe( $wok_recipe ) )->set_steps(
	array( array( 'title' => 'Garen', 'description' => 'Im ZZ Wokladen kaufen.', 'ingredients' => array() ) )
);
$ok( 'more than three letters of ending is another word', ! isset( $hits()[ $wok->get_id() ] ) );

// Through the box's callback, as the edit screen posts it.
$_POST = array(
	'mmm_equipment_match_terms_nonce' => wp_create_nonce( 'mmm_equipment_match_terms_meta_box' ),
	'mmm_equipment_match_terms'       => "ZZ Pürierstab\nZZ Zauberstab",
);
$meta->save_equipment_match_terms_meta( $mixer->get_id() );
$_POST = array();
$ok( 'meta box round trip', array( 'ZZ Pürierstab', 'ZZ Zauberstab' ) === $mixer->get_match_terms() );
$_POST = array( 'mmm_equipment_match_terms' => '' );
$meta->save_equipment_match_terms_meta( $mixer->get_id() );
$_POST = array();
$ok( 'without its nonce the box changes nothing', 2 === count( $mixer->get_match_terms() ) );

// Through /audit and the REST field.
$req = new WP_REST_Request( 'POST', '/mixmymeals/v1/equipment/' . $mixer->get_id() );
$req->set_param( 'match_terms', array( 'ZZ Pürierstab' ) );
$res = rest_get_server()->dispatch( $req );
$ok( 'REST writes and answers match_terms', array( 'ZZ Pürierstab' ) === ( $res->get_data()['match_terms'] ?? null ) );

( new Mixmymeals_Recipe( $wok_recipe ) )->set_steps(
	array( array( 'title' => 'Pürieren', 'description' => 'Mit dem ZZ Pürierstab pürieren.', 'ingredients' => array() ) )
);
$audit = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/mixmymeals/v1/audit' ) )->get_data();
$entry = array_values( array_filter( $audit['groups']['recipes_equipment_unassigned'] ?? array(), static fn( $e ) => $e['id'] === $wok_recipe ) );
$ok( 'audit lists the recipe with the piece', $entry && $mixer->get_id() === ( $entry[0]['equipment'][0]['id'] ?? 0 ) );
$ok( 'audit: the group is always present', array_key_exists( 'recipes_equipment_unassigned', $audit['counts'] ) );

wp_delete_post( $wok_recipe, true );
wp_delete_post( $wok->get_id(), true );
wp_delete_post( $mixer->get_id(), true );

/*
 * Clean up only what this run made. Deleting every mmm_equipment whose title
 * matches "ZZ" was how an earlier version quietly ate the fixtures another
 * check had built on the same install — a test may not decide that somebody
 * else's post looks like its own.
 */
$made = array_merge(
	array( $pan->get_id(), $pot->get_id(), $fresh->get_id() ),
	array_map( 'intval', $steamer ),
	array_map( 'intval', $new ),
	array( $added, $grater->get_id(), $unused->get_id() )
);

foreach ( array_unique( $made ) as $id ) {
	if ( $id > 0 && 'mmm_equipment' === get_post_type( $id ) ) {
		wp_delete_post( $id, true );
	}
}

wp_delete_post( $recipe_id, true );
wp_delete_post( $other_id, true );

echo PHP_EOL . ( $fails ? "$fails FAILURES" : 'all assertions passed' ) . PHP_EOL;
