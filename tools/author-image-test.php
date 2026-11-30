<?php
/**
 * Author-box picture of WordPress authors (3.76.0): profile field round trip,
 * accounts without upload_files, deleted attachments, external authors.
 *
 * Creates its own users (zz_*), posts (T …) and images and deletes them again.
 *
 *   wp --exec="define('DB_HOST','localhost:<socket>');" \
 *      eval-file wp-content/plugins/mixmymeals/tools/author-image-test.php
 *
 * @package MixMyMeals
 */
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

$fail = 0;
$ok   = function ( $cond, $label ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ), $label, "\n";
	if ( ! $cond ) { $fail++; }
};
$box = function ( $pid ) {
	$GLOBALS['post'] = get_post( $pid );
	setup_postdata( $GLOBALS['post'] );
	return do_shortcode( '[mmm_recipe_author_box]' );
};
$make_image = function ( $name ) {
	$up   = wp_upload_dir();
	$file = $up['path'] . "/$name.png";
	$im   = imagecreatetruecolor( 200, 200 );
	imagepng( $im, $file );
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'T ' . $name, 'post_status' => 'inherit' ), $file );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	return $id;
};

$img  = $make_image( 'zz-user-img' );
$img2 = $make_image( 'zz-user-img2' );
$doc  = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'T kein Bild', 'post_status' => 'publish' ) );

$editor  = wp_insert_user( array( 'user_login' => 'zz_editor', 'user_pass' => wp_generate_password(), 'role' => 'editor', 'display_name' => 'ZZ Redakteur', 'user_email' => 'zz_editor@example.invalid' ) );
$visitor = wp_insert_user( array( 'user_login' => 'zz_visitor', 'user_pass' => wp_generate_password(), 'role' => 'subscriber', 'display_name' => 'ZZ Besucher', 'user_email' => 'zz_visitor@example.invalid' ) );
$admin   = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
wp_set_current_user( $admin->ID );

$r_ed  = wp_insert_post( array( 'post_type' => 'mmm_recipe', 'post_title' => 'T Bild Redakteur', 'post_status' => 'publish', 'post_author' => $editor ) );
$r_vis = wp_insert_post( array( 'post_type' => 'mmm_recipe', 'post_title' => 'T Bild Besucher', 'post_status' => 'publish', 'post_author' => $visitor ) );

// 1. No picture yet: box without media block, never a Gravatar.
$h = $box( $r_ed );
$ok( str_contains( $h, 'ZZ Redakteur' ) && ! str_contains( $h, '<img' ), 'no picture: name, no img' );
$ok( ! str_contains( $h, 'gravatar' ), 'no gravatar' );

// 2. Round trip through the profile save callback.
$_POST = array(
	'mmm_author_user_image_nonce' => wp_create_nonce( 'mmm_author_user_image' ),
	'mmm_author_image'            => (string) $img,
);
Mixmymeals_Author::save_user_fields( $editor );
$ok( Mixmymeals_Author::get_user_image_id( $editor ) === $img, 'callback stores picture' );
$h = $box( $r_ed );
$ok( str_contains( $h, 'mmm-author-box__avatar' ) && str_contains( $h, 'zz-user-img' ) && str_contains( $h, 'alt="ZZ Redakteur"' ), 'box shows picture' );

// 3. Profile field renders with the stored picture and the shared picker classes.
ob_start();
Mixmymeals_Author::render_user_fields( get_userdata( $editor ) );
$f = ob_get_clean();
$ok( str_contains( $f, 'mmm-author-image-field' ) && str_contains( $f, 'value="' . $img . '"' ) && str_contains( $f, 'mmm_author_user_image_nonce' ), 'profile field rendered' );

// 4. Wrong nonce changes nothing.
$_POST = array( 'mmm_author_user_image_nonce' => 'x', 'mmm_author_image' => (string) $img2 );
Mixmymeals_Author::save_user_fields( $editor );
$ok( Mixmymeals_Author::get_user_image_id( $editor ) === $img, 'bad nonce ignored' );

// 5. A non-image id clears; empty clears.
$_POST = array( 'mmm_author_user_image_nonce' => wp_create_nonce( 'mmm_author_user_image' ), 'mmm_author_image' => (string) $doc );
Mixmymeals_Author::save_user_fields( $editor );
$ok( Mixmymeals_Author::get_user_image_id( $editor ) === 0 && '' === get_user_meta( $editor, '_mmm_author_image', true ), 'non-image clears' );
Mixmymeals_Author::set_user_image_id( $editor, $img );
$_POST = array( 'mmm_author_user_image_nonce' => wp_create_nonce( 'mmm_author_user_image' ), 'mmm_author_image' => '' );
Mixmymeals_Author::save_user_fields( $editor );
$ok( '' === get_user_meta( $editor, '_mmm_author_image', true ), 'empty clears row' );

// 6. Visitor account: no field, not stored, not shown even if forced into meta.
ob_start();
Mixmymeals_Author::render_user_fields( get_userdata( $visitor ) );
$ok( '' === ob_get_clean(), 'visitor: no field' );
Mixmymeals_Author::set_user_image_id( $visitor, $img );
$ok( '' === get_user_meta( $visitor, '_mmm_author_image', true ), 'visitor: not stored' );
update_user_meta( $visitor, '_mmm_author_image', $img );
$h = $box( $r_vis );
$ok( str_contains( $h, 'ZZ Besucher' ) && ! str_contains( $h, '<img' ), 'visitor: forced meta not shown' );

// 7. Deleted attachment reads as none.
Mixmymeals_Author::set_user_image_id( $editor, $img2 );
wp_delete_attachment( $img2, true );
$ok( Mixmymeals_Author::get_user_image_id( $editor ) === 0 && ! str_contains( $box( $r_ed ), '<img' ), 'deleted attachment: no img' );

// 8. External author keeps their own picture, not the account's.
Mixmymeals_Author::set_user_image_id( $editor, $img );
$ext = $make_image( 'zz-ext-img' );
Mixmymeals_Post_Meta::save_author_data( $r_ed, array( 'name' => 'ZZ Extern', 'image' => $ext ) );
$h = $box( $r_ed );
$ok( str_contains( $h, 'zz-ext-img' ) && ! str_contains( $h, 'zz-user-img' ) && str_contains( $h, 'ZZ Extern' ), 'external author: own picture' );
Mixmymeals_Post_Meta::save_author_data( $r_ed, array( 'name' => 'ZZ Extern2' ) );
$ok( ! str_contains( $box( $r_ed ), '<img' ), 'external author without picture: no fallback to account' );

// 9. The box in parts (4.20.0): same answer as the box, meal → recipe, plan.
$part = function ( $tag, $pid ) {
	$GLOBALS['post'] = get_post( $pid );
	setup_postdata( $GLOBALS['post'] );
	return do_shortcode( "[$tag]" );
};
Mixmymeals_Post_Meta::save_author_data( $r_ed, array( 'name' => 'ZZ Extern', 'text' => 'Kocht <b>gern</b>.', 'image' => $ext, 'url' => 'https://example.invalid/zz', 'link_text' => 'ZZ Seite', 'nofollow' => true ) );
$ok( 'ZZ Extern' === $part( 'mmm_author_name', $r_ed ), 'part: name' );
$ok( (string) $ext === $part( 'mmm_author_image_id', $r_ed ), 'part: image id' );
$ok( str_contains( $part( 'mmm_author_text', $r_ed ), '<b>gern</b>' ), 'part: text as html' );
$l = $part( 'mmm_author_link', $r_ed );
$ok( str_contains( $l, 'class="mmm-author-link"' ) && str_contains( $l, 'nofollow' ) && str_contains( $l, '>ZZ Seite</a>' ), 'part: link' );
$ok( 'Rezept von' === $part( 'mmm_author_label', $r_ed ) || 'Recipe by' === $part( 'mmm_author_label', $r_ed ), 'part: recipe label' );
$ok( (string) $ext === do_shortcode( '[mmm_author_image_id id="' . $r_ed . '"]' ), 'part: id attribute' );
$plan = wp_insert_post( array( 'post_type' => 'mmm_meal_plan', 'post_title' => 'T Autor Plan', 'post_status' => 'publish', 'post_author' => $editor ) );
$meal = wp_insert_post( array( 'post_type' => 'mmm_meal', 'post_title' => 'T Autor Mahlzeit', 'post_status' => 'publish', 'post_parent' => $plan ) );
update_post_meta( $meal, 'recipe_id', $r_ed );
$ok( 'ZZ Extern' === $part( 'mmm_author_name', $meal ) && (string) $ext === $part( 'mmm_author_image_id', $meal ), 'part: meal credits recipe' );
$ok( 'ZZ Redakteur' === $part( 'mmm_author_name', $plan ) && (string) $img === $part( 'mmm_author_image_id', $plan ), 'part: plan credits its author' );
$lp = $part( 'mmm_author_label', $plan );
$ok( 'Plan von' === $lp || 'Plan by' === $lp, 'part: plan label' );
$ok( '' === $part( 'mmm_author_text', $plan ) && '' === $part( 'mmm_author_link', $plan ), 'part: empty parts print nothing' );
$anon = wp_insert_post( array( 'post_type' => 'mmm_meal_plan', 'post_title' => 'T Autor anonym', 'post_status' => 'publish', 'post_author' => 0 ) );
$ok( '' === $part( 'mmm_author_name', $anon ) && '' === $part( 'mmm_author_label', $anon ), 'part: nobody credited, nothing printed' );
$ok( '' === $part( 'mmm_author_name', $doc ), 'part: other post types print nothing' );
$h = $box( $r_ed );
$ok( str_contains( $h, 'mmm-author-box__link' ) && str_contains( $h, 'nofollow' ) && str_contains( $h, '<b>gern</b>' ), 'box unchanged on the shared reader' );
wp_delete_post( $meal, true );
wp_delete_post( $plan, true );
wp_delete_post( $anon, true );

// Cleanup.
$_POST = array();
foreach ( array( $r_ed, $r_vis ) as $p ) {
	foreach ( wp_get_object_terms( $p, 'mmm_author', array( 'fields' => 'ids' ) ) as $t ) { wp_delete_term( $t, 'mmm_author' ); }
	wp_delete_post( $p, true );
}
foreach ( get_terms( array( 'taxonomy' => 'mmm_author', 'hide_empty' => false, 'search' => 'ZZ ' ) ) as $t ) { wp_delete_term( $t->term_id, 'mmm_author' ); }
wp_delete_post( $doc, true );
wp_delete_attachment( $img, true );
wp_delete_attachment( $ext, true );
wp_delete_user( $editor );
wp_delete_user( $visitor );

echo $fail ? "\n$fail FAILED\n" : "\nall passed\n";
