<?php
/**
 * Prüft Bewertung und Foto (4.40.1/4.40.2): ein Foto nur zusammen mit einer
 * Bewertung.
 *
 * - [mmm_recipe_review_form]: nur angemeldet und noch nicht bewertet, mit
 *   optionalem Fotofeld; Dank nach der Weiterleitung, einmal.
 * - [mmm_recipe_rating_form] (Abo-Link): Sterne Pflicht, Foto optional,
 *   nichts mehr nach der Bewertung; ein Foto ohne Sterne wird nicht gespeichert.
 * - [mmm_photo_upload_form]: alte Links führen zum passenden Bewertungsformular.
 * - [mmm_recipe_photo_gallery]: nur Fotos, kein Upload-Link.
 * - 4.42.0: Foto hängt an seiner Bewertung (_mmm_photo_review), steht in
 *   [mmm_recipe_reviews] bei ihr; alte Fotos werden einmal zugeordnet.
 * - /audit photos_without_rating: Fotos ohne verknüpfte Bewertung.
 *
 * Legt eigene Posts an (Titel „T …“) und löscht sie wieder.
 *
 * wp --require=<dbhost.php> eval-file \
 *    wp-content/plugins/mixmymeals/tools/rating-photo-test.php
 *
 * @package MixMyMeals
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$GLOBALS['fail'] = 0;

function mmm_rp_ok( $c, $m ) {
	echo ( $c ? 'ok   ' : 'FAIL ' ) . $m . "\n";
	if ( ! $c ) {
		$GLOBALS['fail']++;
	}
}

// --- Formulare ---
$r = wp_insert_post( array( 'post_type' => 'mmm_recipe', 'post_title' => 'T Bewertung', 'post_status' => 'publish' ) );
$page = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'T Upload', 'post_status' => 'publish' ) );
$old = get_option( Mixmymeals_Subscriptions::OPT_UPLOAD_PAGE );
update_option( Mixmymeals_Subscriptions::OPT_UPLOAD_PAGE, $page );
$GLOBALS['post'] = get_post( $r ); setup_postdata( $GLOBALS['post'] );
wp_set_current_user( 0 );
mmm_rp_ok( '' === do_shortcode( '[mmm_recipe_review_form]' ), 'Gast: kein Formular' );
mmm_rp_ok( '' === do_shortcode( "[mmm_recipe_photo_gallery recipe=$r]" ), 'Galerie ohne Fotos: nichts' );
$_GET = array( 'recipe' => $r );
mmm_rp_ok( false !== strpos( do_shortcode( '[mmm_photo_upload_form]' ), 'mmm-rating-notice--error' ), 'Alte Upload-Seite, Gast: Hinweis ungültig' );
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID;
wp_set_current_user( $admin );
$f = do_shortcode( '[mmm_recipe_review_form]' );
mmm_rp_ok( false !== strpos( $f, 'mmm_rating' ) && false !== strpos( $f, 'name="mmm_photo"' ) && false !== strpos( $f, 'enctype=' ), 'Angemeldet: Sterne + Fotofeld' );
mmm_rp_ok( false === strpos( do_shortcode( "[mmm_recipe_photo_gallery recipe=$r upload=\"1\"]" ), 'upload-link' ), 'Galerie ohne Upload-Link' );
$u = do_shortcode( "[mmm_photo_upload_form]" );
mmm_rp_ok( false !== strpos( $u, 'mmm_rating' ) && false !== strpos( $u, 'comment_post_ID' ) && false !== strpos( $u, "value='$r'" ), 'Alte Upload-Seite, angemeldet: Bewertungsformular des Rezepts' );
$c = wp_insert_comment( array( 'comment_post_ID' => $r, 'user_id' => $admin, 'comment_content' => 'x', 'comment_approved' => 0 ) );
update_comment_meta( $c, '_mmm_rating', 4 );
mmm_rp_ok( '' === do_shortcode( '[mmm_recipe_review_form]' ), 'Bewertet: kein Fotoformular mehr' );
mmm_rp_ok( false !== strpos( do_shortcode( '[mmm_photo_upload_form]' ), 'mmm-rating-notice--ok' ), 'Alte Upload-Seite, bewertet: „schon bewertet“' );
set_transient( Mixmymeals_Ratings::REVIEW_NOTICE_PREFIX . $admin, array( array( 'ok' => true, 'text' => 'Danke-Test' ) ), 60 );
mmm_rp_ok( false !== strpos( do_shortcode( '[mmm_recipe_review_form]' ), 'Danke-Test' ), 'Dank nach Bewertung' );
mmm_rp_ok( get_permalink( $r ) . '#mmm-review' === apply_filters( 'comment_post_redirect', 'x', get_comment( $c ) ), 'Weiterleitung zum Formular' );

// --- Abo-Weg ---
wp_set_current_user( 0 );
$plan = wp_insert_post( array( 'post_type' => 'mmm_meal_plan', 'post_title' => 'T Plan', 'post_status' => 'publish' ) );
$meal = wp_insert_post( array( 'post_type' => 'mmm_meal', 'post_title' => 'T Mahlzeit', 'post_status' => 'publish', 'post_parent' => $plan ) );
update_post_meta( $meal, 'recipe_id', $r );
$sub = wp_insert_post( array( 'post_type' => 'mmm_subscription', 'post_title' => 'T Abo', 'post_status' => 'publish' ) );
update_post_meta( $sub, '_mmm_sub_token', 'ttoken123' );
update_post_meta( $sub, '_mmm_sub_status', 'confirmed' );
update_post_meta( $sub, '_mmm_sub_plan_id', $plan );
update_post_meta( $sub, '_mmm_sub_email', 'zz@example.invalid' );
$_GET = array( 'token' => 'ttoken123', 'recipe' => $r );
mmm_rp_ok( Mixmymeals_Subscriptions::subscription_has_recipe( $sub, $r ), 'Abo enthält Rezept' );
$a = do_shortcode( '[mmm_recipe_rating_form]' );
mmm_rp_ok( false !== strpos( $a, 'mmm_rating' ) && false !== strpos( $a, 'name="mmm_photo"' ) && false === strpos( substr( $a, strpos( $a, 'name="mmm_photo"' ), 90 ), 'required' ), 'Abo: Sterne + optionales Foto' );
mmm_rp_ok( false !== strpos( do_shortcode( '[mmm_photo_upload_form]' ), 'mmm_sub_rate_nonce' ), 'Alter Upload-Link aus Mail: Bewertungsformular' );
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = array( 'mmm_sub_rate_nonce' => wp_create_nonce( 'mmm_sub_rate' ) );
$_FILES = array( 'mmm_photo' => array( 'name' => 'x.jpg', 'tmp_name' => '/nonexistent', 'error' => 0, 'size' => 10 ) );
$a = do_shortcode( '[mmm_recipe_rating_form]' );
mmm_rp_ok( false !== strpos( $a, 'mmm-rating-notice--error' ) && ! Mixmymeals_Ratings::subscriber_has_rated( $r, $sub ), 'Foto ohne Sterne: nichts gespeichert' );
$_POST['mmm_rating'] = 5; $_FILES = array();
$a = do_shortcode( '[mmm_recipe_rating_form]' );
mmm_rp_ok( Mixmymeals_Ratings::subscriber_has_rated( $r, $sub ) && false === strpos( $a, '<form' ), 'Sterne ohne Foto: gespeichert, kein Fotoformular danach' );
$_SERVER['REQUEST_METHOD'] = 'GET'; $_POST = array();
mmm_rp_ok( false === strpos( do_shortcode( '[mmm_recipe_rating_form]' ), '<form' ), 'Abo bewertet: kein Formular mehr' );
foreach ( get_comments( array( 'post_id' => $r, 'status' => 'all' ) ) as $cc ) { wp_delete_comment( $cc->comment_ID, true ); }
wp_delete_post( $sub, true ); wp_delete_post( $meal, true ); wp_delete_post( $plan, true );
$_GET = array();
wp_delete_post( $r, true ); wp_delete_post( $page, true );
update_option( Mixmymeals_Subscriptions::OPT_UPLOAD_PAGE, $old );

// --- /audit photos_without_rating ---
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID;
$sub_user = wp_insert_user( array( 'user_login' => 'zz_t_rater', 'user_pass' => wp_generate_password(), 'role' => 'subscriber', 'user_email' => 'zz-rater@example.invalid' ) );
$r = wp_insert_post( array( 'post_type' => 'mmm_recipe', 'post_title' => 'T Foto-Audit', 'post_status' => 'publish' ) );
$sub = wp_insert_post( array( 'post_type' => 'mmm_subscription', 'post_title' => 'T Abo', 'post_status' => 'publish' ) );
$mk = function ( $author, $sub_id ) use ( $r ) {
	$a = wp_insert_attachment( array( 'post_title' => 'T Foto', 'post_mime_type' => 'image/jpeg', 'post_author' => $author, 'post_status' => 'inherit' ), false, $r );
	update_post_meta( $a, Mixmymeals_Photos::META_FLAG, 1 );
	update_post_meta( $a, Mixmymeals_Photos::META_SUB, $sub_id );
	update_post_meta( $a, Mixmymeals_Photos::META_APPROVED, '0' );
	update_attached_file( $a, 'zz-t-' . $a . '.jpg' );
	wp_update_attachment_metadata( $a, array( 'width' => 10, 'height' => 10, 'file' => 'zz-t-' . $a . '.jpg', 'sizes' => array() ) );
	return $a;
};
$p_user  = $mk( $sub_user, 0 );   // Konto, keine Bewertung → Treffer (user)
$p_sub   = $mk( 0, $sub );        // Abo, keine Bewertung → Treffer (subscription)
$p_staff = $mk( $admin, 0 );      // Redaktion → Treffer (staff)
$p_rated = $mk( $sub_user, 0 );   // gleich danach bewertet → kein Treffer? (gleiches Konto)
wp_set_current_user( $admin );
$get = function () {
	$res = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/mixmymeals/v1/audit' ) );
	$d = $res->get_data();
	return $d['groups']['photos_without_rating'] ?? null;
};
$g = $get();
mmm_rp_ok( is_array( $g ), 'Gruppe vorhanden' );
$by = array(); foreach ( (array) $g as $e ) { $by[ $e['id'] ] = $e; }
mmm_rp_ok( isset( $by[ $p_user ] ) && 'user' === $by[ $p_user ]['source'] && $by[ $p_user ]['recipe_id'] === $r, 'Konto-Foto ohne Bewertung: user' );
mmm_rp_ok( isset( $by[ $p_sub ] ) && 'subscription' === $by[ $p_sub ]['source'] && $by[ $p_sub ]['sub_id'] === $sub, 'Abo-Foto ohne Bewertung: subscription' );
mmm_rp_ok( isset( $by[ $p_staff ] ) && 'staff' === $by[ $p_staff ]['source'], 'Redaktions-Foto: staff' );
$c = wp_insert_comment( array( 'comment_post_ID' => $r, 'user_id' => $sub_user, 'comment_author' => 'T Rater', 'comment_content' => 'x', 'comment_approved' => 1 ) );
update_comment_meta( $c, '_mmm_rating', 5 );
$cs = Mixmymeals_Ratings::add_subscriber_rating( $r, $sub, 4, 'T', 'zz@example.invalid' );
$by = array(); foreach ( (array) $get() as $e ) { $by[ $e['id'] ] = $e; }
mmm_rp_ok( isset( $by[ $p_user ] ), 'Bewertet, aber nicht verknüpft: noch drin' );
$old_linked = get_option( Mixmymeals_Photos::OPT_LINKED );
delete_option( Mixmymeals_Photos::OPT_LINKED );
Mixmymeals_Photos::link_stored_photos();
mmm_rp_ok( $c === Mixmymeals_Photos::review_of( $p_user ) && $c === Mixmymeals_Photos::review_of( $p_rated ), 'Zuordnung alter Fotos: Konto' );
mmm_rp_ok( $cs === Mixmymeals_Photos::review_of( $p_sub ), 'Zuordnung alter Fotos: Abo' );
mmm_rp_ok( 0 === Mixmymeals_Photos::review_of( $p_staff ), 'Redaktions-Foto bleibt ohne Bewertung' );
$by = array(); foreach ( (array) $get() as $e ) { $by[ $e['id'] ] = $e; }
mmm_rp_ok( ! isset( $by[ $p_user ] ) && ! isset( $by[ $p_rated ] ), 'Konto hat bewertet: raus' );
mmm_rp_ok( ! isset( $by[ $p_sub ] ), 'Abo hat bewertet: raus' );
mmm_rp_ok( isset( $by[ $p_staff ] ), 'Redaktion bleibt' );
// Anzeige: nur freigegebene Fotos, bei ihrer Bewertung.
update_post_meta( $p_user, Mixmymeals_Photos::META_APPROVED, '1' );
update_post_meta( $p_staff, Mixmymeals_Photos::META_APPROVED, '1' );
$list = do_shortcode( "[mmm_recipe_reviews id=$r]" );
$m_rev = array_values( array_filter( explode( '<li class="mmm-review">', $list ), static fn( $chunk ) => false !== strpos( $chunk, 'T Rater' ) ) );
mmm_rp_ok( isset( $m_rev[0] ) && false !== strpos( $m_rev[0], 'mmm-review__photos' ) && false !== strpos( $m_rev[0], 'zz-t-' . $p_user . '.jpg' ), 'Foto steht bei seiner Bewertung' );
mmm_rp_ok( false === strpos( $list, 'zz-t-' . $p_rated . '.jpg' ) && false === strpos( $list, 'zz-t-' . $p_staff . '.jpg' ), 'Nicht freigegeben bzw. ohne Bewertung: nicht in der Liste' );
mmm_rp_ok( 1 === substr_count( $list, 'mmm-review__photos' ), 'Abo-Bewertung ohne freigegebenes Foto: keine Fotoliste' );
wp_delete_comment( $c, true );
mmm_rp_ok( 0 === Mixmymeals_Photos::review_of( $p_user ), 'Bewertung gelöscht: Foto ohne Bewertung' );
update_option( Mixmymeals_Photos::OPT_LINKED, $old_linked );
foreach ( array( $p_user, $p_sub, $p_staff, $p_rated ) as $a ) { wp_delete_attachment( $a, true ); }
wp_delete_post( $r, true ); wp_delete_post( $sub, true );
require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $sub_user );

// --- 4.40.4: Metadaten (GPS) weg, Drehung bleibt ---
// JPEG 40×20 mit APP1/EXIF: Orientation 6 (90° im Uhrzeigersinn) und ein GPS-IFD.
$mmm_rp_exif = static function (): string {
	$ifd0 = pack( 'v', 2 )
		. pack( 'vvVvv', 0x0112, 3, 1, 6, 0 )        // Orientation = 6
		. pack( 'vvVV', 0x8825, 4, 1, 38 )           // GPS-IFD bei Offset 38
		. pack( 'V', 0 );
	$gps  = pack( 'v', 1 ) . pack( 'vvVa4', 0x0001, 2, 2, "N\0\0\0" ) . pack( 'V', 0 ); // GPSLatitudeRef
	$tiff = 'II' . pack( 'vV', 42, 8 ) . $ifd0 . $gps;
	$app1 = "Exif\0\0" . $tiff;
	return "\xFF\xE1" . pack( 'n', strlen( $app1 ) + 2 ) . $app1;
};
$img = imagecreatetruecolor( 40, 20 );
ob_start(); imagejpeg( $img ); $jpeg = ob_get_clean(); imagedestroy( $img );
$file = wp_tempnam( 'mmm-exif' ) . '.jpg';
file_put_contents( $file, substr( $jpeg, 0, 2 ) . $mmm_rp_exif() . substr( $jpeg, 2 ) );
$before = @exif_read_data( $file );
mmm_rp_ok( 6 === (int) ( $before['Orientation'] ?? 0 ) && isset( $before['GPSLatitudeRef'] ), 'Testbild trägt EXIF mit GPS' );
mmm_rp_ok( Mixmymeals_Photos::strip_metadata( $file ), 'strip_metadata() meldet Erfolg' );
$raw  = file_get_contents( $file );
$size = getimagesize( $file );
mmm_rp_ok( false === strpos( $raw, "Exif\0\0" ), 'kein EXIF mehr in der Datei' );
mmm_rp_ok( 20 === $size[0] && 40 === $size[1], 'Drehung in die Pixel übernommen (20×40)' );
mmm_rp_ok( ! Mixmymeals_Photos::strip_metadata( __FILE__ ), 'keine Bilddatei: false' );
wp_delete_file( $file );

$_SERVER['REQUEST_METHOD'] = 'GET';
echo $GLOBALS['fail'] ? $GLOBALS['fail'] . " FAIL\n" : "alles ok\n";
