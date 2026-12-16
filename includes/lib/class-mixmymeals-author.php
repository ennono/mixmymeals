<?php
/**
 * External authors as a taxonomy.
 *
 * @package MixMyMeals/Author
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storage and resolution for the external author of a recipe or meal plan.
 *
 * An author used to be seven meta fields repeated on every single post. That
 * works for a one-off credit but not for a guest-author programme: the same
 * person had to be re-typed for every contribution, a typo silently created a
 * second person, and nobody had a page collecting what they wrote. As a term
 * an author exists once and gets an archive for free — and that archive is the
 * thing a contributor links to from their own site.
 *
 * The term itself carries the name (term name) and the bio (term description,
 * the core field made for exactly this). Everything else is term meta under the
 * same keys the post meta used, so nothing in the reading code had to learn new
 * names.
 *
 * Only the term is read (4.34.0, BUS-137). The old per-post fields were a
 * fallback until the measurement in /audit (`legacy_reads_author`) showed no
 * post left that needed them; the one-off migration went with it.
 */
class Mixmymeals_Author {

	/**
	 * Taxonomy key.
	 *
	 * @var string
	 */
	const TAXONOMY = 'mmm_author';

	/**
	 * Term meta keys. Deliberately identical to the post meta keys in
	 * Mixmymeals_Post_Meta — same field, new home.
	 *
	 * @var string
	 */
	const URL       = '_mmm_author_url';
	const LINK_TEXT = '_mmm_author_link_text';
	const NOFOLLOW  = '_mmm_author_nofollow';
	const SOCIAL    = '_mmm_author_social';
	const IMAGE     = '_mmm_author_image';

	/**
	 * Attaches the admin-side hooks once per request: the extra fields on the
	 * term forms. Called from mixmymeals.php, the
	 * same pattern as Mixmymeals_Recipe::register_cook_count().
	 *
	 * The taxonomy itself is NOT registered here — that belongs in
	 * Mixmymeals_Taxonomies::register_author_taxonomy(), next to the other six.
	 *
	 * @return void
	 */
	public static function register_term_admin(): void {

		static $done = false;

		if ( $done ) {
			return;
		}

		$done = true;

		// Term form fields, add and edit screen.
		add_action( self::TAXONOMY . '_add_form_fields', array( __CLASS__, 'render_add_fields' ) );
		add_action( self::TAXONOMY . '_edit_form_fields', array( __CLASS__, 'render_edit_fields' ) );
		add_action( 'created_' . self::TAXONOMY, array( __CLASS__, 'save_term_fields' ) );
		add_action( 'edited_' . self::TAXONOMY, array( __CLASS__, 'save_term_fields' ) );

		add_filter( 'rest_prepare_taxonomy', array( __CLASS__, 'hide_block_editor_panel' ), 10, 3 );
	}

	/**
	 * Keeps the block editor from rendering its automatic taxonomy panel for
	 * authors.
	 *
	 * Gutenberg builds that panel for every taxonomy it can see over REST, which
	 * would put a second control for the same relation next to the author box —
	 * one that assigns any number of authors, while everything downstream reads
	 * exactly one. Worse, the panel saves with the post's REST request, before
	 * the meta boxes POST, so the two would take turns overwriting each other.
	 *
	 * Only the REST *representation* is changed, so the Authors screen under the
	 * post type menu — where an author is actually edited — stays where it is.
	 *
	 * @param WP_REST_Response $response Response object.
	 * @param WP_Taxonomy      $taxonomy Taxonomy being prepared.
	 * @param WP_REST_Request  $request  Request object.
	 * @return WP_REST_Response
	 */
	public static function hide_block_editor_panel( $response, $taxonomy, $request ) {

		if ( ! isset( $taxonomy->name ) || self::TAXONOMY !== $taxonomy->name ) {
			return $response;
		}

		if ( 'edit' !== $request->get_param( 'context' ) ) {
			return $response;
		}

		$data = $response->get_data();

		if ( isset( $data['visibility'] ) ) {
			$data['visibility']['show_ui'] = false;
			$response->set_data( $data );
		}

		return $response;
	}

	/*
	---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------ */

	/**
	 * The author term of a post, or null when it has none.
	 *
	 * A post can only sensibly have one author, but a taxonomy allows several,
	 * so the first one wins rather than the call failing — a second term is a
	 * data glitch, not a reason to drop the credit entirely.
	 *
	 * @param int $post_id Post ID.
	 * @return WP_Term|null
	 */
	public static function get_post_term( int $post_id ): ?WP_Term {

		if ( ! $post_id ) {
			return null;
		}

		$terms = get_the_terms( $post_id, self::TAXONOMY );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return null;
		}

		return $terms[0] instanceof WP_Term ? $terms[0] : null;
	}

	/**
	 * All stored fields of one author term, in the shape the author box and the
	 * REST API already expect from Mixmymeals_Post_Meta::get_author_data().
	 *
	 * Returns the *raw* link text, so a read-modify-write round trip never
	 * persists the derived host fallback as if it had been typed in.
	 *
	 * @param int $term_id Term ID.
	 * @return array
	 */
	public static function get_term_data( int $term_id ): array {

		$term = get_term( $term_id, self::TAXONOMY );

		if ( ! $term instanceof WP_Term ) {
			return array();
		}

		return array(
			'name'      => $term->name,
			'text'      => trim( (string) $term->description ),
			'url'       => trim( (string) get_term_meta( $term_id, self::URL, true ) ),
			'link_text' => trim( (string) get_term_meta( $term_id, self::LINK_TEXT, true ) ),
			'nofollow'  => '1' === (string) get_term_meta( $term_id, self::NOFOLLOW, true ),
			'social'    => array_values( (array) get_term_meta( $term_id, self::SOCIAL, true ) ),
			'image'     => (int) get_term_meta( $term_id, self::IMAGE, true ),
		);
	}

	/**
	 * The author fields that apply to a post: the assigned term, or an empty
	 * array when the post has no external author.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_post_data( int $post_id ): array {

		$term = self::get_post_term( $post_id );

		return $term ? self::get_term_data( $term->term_id ) : array();
	}

	/**
	 * Public archive URL of an author, or '' when the term is gone or the
	 * taxonomy has no front end. It has none at the moment
	 * (Mixmymeals_Taxonomies: `publicly_queryable` false): get_term_link()
	 * would still answer `?taxonomy=mmm_author&term=…`, an address that shows
	 * the start page, and the recipe schema named it as the author's page
	 * until 4.45.1.
	 *
	 * @param int $term_id Term ID.
	 * @return string
	 */
	public static function get_archive_url( int $term_id ): string {

		if ( ! is_taxonomy_viewable( self::TAXONOMY ) ) {
			return '';
		}

		$link = get_term_link( $term_id, self::TAXONOMY );

		return is_wp_error( $link ) ? '' : (string) $link;
	}

	/*
	---------------------------------------------------------------------
	 * Writing
	 * ------------------------------------------------------------------ */

	/**
	 * Finds the author term with this name, creating it when it does not exist.
	 *
	 * Matching is by name rather than slug so that clients writing the author
	 * over REST — where the name is all they send — hit the existing person
	 * instead of piling up near-duplicates.
	 *
	 * @param string $name Author name.
	 * @return int Term ID, 0 when the name was empty or the term could not be made.
	 */
	public static function find_or_create( string $name ): int {

		$name = trim( sanitize_text_field( $name ) );

		if ( '' === $name ) {
			return 0;
		}

		$existing = get_term_by( 'name', $name, self::TAXONOMY );

		if ( $existing instanceof WP_Term ) {
			return (int) $existing->term_id;
		}

		$created = wp_insert_term( $name, self::TAXONOMY );

		if ( is_wp_error( $created ) ) {

			// A parallel request may have created it in the meantime; the error
			// carries the winning term, so use that rather than losing the write.
			$term_id = $created->get_error_data( 'term_exists' );

			return $term_id ? (int) $term_id : 0;
		}

		return (int) $created['term_id'];
	}

	/**
	 * Makes this term the post's author, replacing whatever was assigned before.
	 * A term ID of 0 removes the credit, so the post falls back to its
	 * WordPress author.
	 *
	 * @param int $post_id Post ID.
	 * @param int $term_id Term ID, or 0 to clear.
	 * @return void
	 */
	public static function assign( int $post_id, int $term_id ): void {

		if ( ! $post_id ) {
			return;
		}

		if ( ! $term_id ) {
			wp_set_object_terms( $post_id, array(), self::TAXONOMY, false );
			return;
		}

		wp_set_object_terms( $post_id, array( $term_id ), self::TAXONOMY, false );
	}

	/**
	 * Writes the author fields onto a term.
	 *
	 * Destructive by design, exactly like Mixmymeals_Post_Meta::save_author_data():
	 * every supplied key is written, every missing one is cleared. Callers that
	 * want merge semantics (the REST API does) read get_term_data() first and
	 * hand back the merged array.
	 *
	 * @param int   $term_id Term ID.
	 * @param array $data    name, text, url, link_text, nofollow, social, image.
	 * @return void
	 */
	public static function save_term_data( int $term_id, array $data ): void {

		$term = get_term( $term_id, self::TAXONOMY );

		if ( ! $term instanceof WP_Term ) {
			return;
		}

		$core = array();

		if ( isset( $data['name'] ) && '' !== trim( (string) $data['name'] ) ) {
			$core['name'] = sanitize_text_field( $data['name'] );
		}

		if ( array_key_exists( 'text', $data ) ) {
			$core['description'] = wp_kses_post( (string) $data['text'] );
		}

		if ( ! empty( $core ) ) {
			wp_update_term( $term_id, self::TAXONOMY, $core );
		}

		$map = array(
			self::URL       => isset( $data['url'] ) ? esc_url_raw( $data['url'] ) : '',
			self::LINK_TEXT => isset( $data['link_text'] ) ? sanitize_text_field( $data['link_text'] ) : '',
			self::NOFOLLOW  => ! empty( $data['nofollow'] ) ? '1' : '',
		);

		foreach ( $map as $key => $value ) {

			if ( '' === trim( (string) $value ) ) {
				delete_term_meta( $term_id, $key );
				continue;
			}

			update_term_meta( $term_id, $key, $value );
		}

		$image = isset( $data['image'] ) ? absint( $data['image'] ) : 0;

		if ( $image ) {
			update_term_meta( $term_id, self::IMAGE, $image );
		} else {
			delete_term_meta( $term_id, self::IMAGE );
		}

		$social = isset( $data['social'] )
			? Mixmymeals_Post_Meta::parse_author_social( $data['social'] )
			: array();

		if ( empty( $social ) ) {
			delete_term_meta( $term_id, self::SOCIAL );
			return;
		}

		update_term_meta( $term_id, self::SOCIAL, $social );
	}

	/*
	---------------------------------------------------------------------
	 * Term admin screen
	 * ------------------------------------------------------------------ */

	/**
	 * Extra fields on the "add author" form.
	 *
	 * @return void
	 */
	public static function render_add_fields(): void {

		wp_nonce_field( 'mmm_author_term', 'mmm_author_term_nonce' );

		echo '<div class="form-field">'
			. '<label for="mmm_author_url">' . esc_html__( 'Website', 'mixmymeals' ) . '</label>'
			. '<input type="url" name="mmm_author_url" id="mmm_author_url" value="" />'
			. '<p>' . esc_html__( 'Where the author box links to.', 'mixmymeals' ) . '</p>'
			. '</div>';

		echo '<div class="form-field">'
			. '<label for="mmm_author_link_text">' . esc_html__( 'Link text', 'mixmymeals' ) . '</label>'
			. '<input type="text" name="mmm_author_link_text" id="mmm_author_link_text" value="" />'
			. '<p>' . esc_html__( 'Leave empty to use the website\'s domain.', 'mixmymeals' ) . '</p>'
			. '</div>';

		echo '<div class="form-field">'
			. '<label for="mmm_author_social">' . esc_html__( 'Social profiles and contact', 'mixmymeals' ) . '</label>'
			. '<textarea name="mmm_author_social" id="mmm_author_social" rows="4"></textarea>'
			. '<p>' . esc_html__( 'One URL or e-mail address per line.', 'mixmymeals' ) . '</p>'
			. '</div>';

		echo '<div class="form-field">'
			. '<label for="mmm_author_image">' . esc_html__( 'Profile picture', 'mixmymeals' ) . '</label>'
			. '<input type="number" name="mmm_author_image" id="mmm_author_image" value="" min="0" step="1" />'
			. '<p>' . esc_html__( 'Attachment ID of the picture. 0 or empty uses no picture.', 'mixmymeals' ) . '</p>'
			. '</div>';

		echo '<div class="form-field">'
			. '<label><input type="checkbox" name="mmm_author_nofollow" value="1" /> '
			. esc_html__( 'Mark link as nofollow', 'mixmymeals' ) . '</label>'
			. '<p>' . esc_html__( 'Off: the link passes ranking signals (follow). On: rel="nofollow" is added.', 'mixmymeals' ) . '</p>'
			. '</div>';
	}

	/**
	 * Extra fields on the "edit author" form.
	 *
	 * @param WP_Term $term Term being edited.
	 * @return void
	 */
	public static function render_edit_fields( $term ): void {

		if ( ! $term instanceof WP_Term ) {
			return;
		}

		$data = self::get_term_data( (int) $term->term_id );

		wp_nonce_field( 'mmm_author_term', 'mmm_author_term_nonce' );

		echo '<tr class="form-field"><th scope="row">'
			. '<label for="mmm_author_url">' . esc_html__( 'Website', 'mixmymeals' ) . '</label></th>'
			. '<td><input type="url" name="mmm_author_url" id="mmm_author_url" value="' . esc_attr( $data['url'] ) . '" />'
			. '<p class="description">' . esc_html__( 'Where the author box links to.', 'mixmymeals' ) . '</p></td></tr>';

		echo '<tr class="form-field"><th scope="row">'
			. '<label for="mmm_author_link_text">' . esc_html__( 'Link text', 'mixmymeals' ) . '</label></th>'
			. '<td><input type="text" name="mmm_author_link_text" id="mmm_author_link_text" value="' . esc_attr( $data['link_text'] ) . '" />'
			. '<p class="description">' . esc_html__( 'Leave empty to use the website\'s domain.', 'mixmymeals' ) . '</p></td></tr>';

		echo '<tr class="form-field"><th scope="row">'
			. '<label for="mmm_author_social">' . esc_html__( 'Social profiles and contact', 'mixmymeals' ) . '</label></th>'
			. '<td><textarea name="mmm_author_social" id="mmm_author_social" rows="4" cols="50">'
			. esc_textarea( implode( "\n", $data['social'] ) ) . '</textarea>'
			. '<p class="description">' . esc_html__( 'One URL or e-mail address per line.', 'mixmymeals' ) . '</p></td></tr>';

		echo '<tr class="form-field"><th scope="row">'
			. '<label for="mmm_author_image">' . esc_html__( 'Profile picture', 'mixmymeals' ) . '</label></th>'
			. '<td><input type="number" name="mmm_author_image" id="mmm_author_image" value="' . esc_attr( (string) $data['image'] ) . '" min="0" step="1" />';

		if ( $data['image'] ) {
			echo wp_get_attachment_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core markup.
				$data['image'],
				array( 96, 96 ),
				false,
				array( 'style' => 'display:block;margin-top:8px;border-radius:50%;' )
			);
		}

		echo '<p class="description">' . esc_html__( 'Attachment ID of the picture. 0 or empty uses no picture.', 'mixmymeals' ) . '</p></td></tr>';

		echo '<tr class="form-field"><th scope="row">'
			. esc_html__( 'Link attribute', 'mixmymeals' ) . '</th>'
			. '<td><label><input type="checkbox" name="mmm_author_nofollow" value="1" '
			. checked( $data['nofollow'], true, false ) . ' /> '
			. esc_html__( 'Mark link as nofollow', 'mixmymeals' ) . '</label>'
			. '<p class="description">' . esc_html__( 'Off: the link passes ranking signals (follow). On: rel="nofollow" is added.', 'mixmymeals' ) . '</p></td></tr>';
	}

	/**
	 * Persists the extra fields of the term forms.
	 *
	 * Name and bio are not touched here — core has already written them from
	 * its own fields by the time this runs.
	 *
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public static function save_term_fields( int $term_id ): void {

		if ( ! isset( $_POST['mmm_author_term_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['mmm_author_term_nonce'] ) ), 'mmm_author_term' ) ) {
			return;
		}

		$taxonomy = get_taxonomy( self::TAXONOMY );

		if ( ! $taxonomy || ! current_user_can( $taxonomy->cap->edit_terms ) ) {
			return;
		}

		$data = self::get_term_data( $term_id );

		if ( empty( $data ) ) {
			return;
		}

		// Only the fields this form owns; name and description stay as core saved them.
		$data['url']       = isset( $_POST['mmm_author_url'] ) ? esc_url_raw( wp_unslash( $_POST['mmm_author_url'] ) ) : '';
		$data['link_text'] = isset( $_POST['mmm_author_link_text'] ) ? sanitize_text_field( wp_unslash( $_POST['mmm_author_link_text'] ) ) : '';
		$data['nofollow']  = ! empty( $_POST['mmm_author_nofollow'] );
		$data['image']     = isset( $_POST['mmm_author_image'] ) ? absint( wp_unslash( $_POST['mmm_author_image'] ) ) : 0;
		$data['social']    = isset( $_POST['mmm_author_social'] )
			? sanitize_textarea_field( wp_unslash( $_POST['mmm_author_social'] ) )
			: '';

		// Leave name and bio to core: passing them back would re-save what it
		// just wrote, and a stale read here would undo the edit.
		unset( $data['name'], $data['text'] );

		self::save_term_data( $term_id, $data );
	}

	/*
	---------------------------------------------------------------------
	 * Profile picture of a WordPress author
	 * ------------------------------------------------------------------ */

	/**
	 * Registers the picture field on the user profile screens. Once per
	 * request, like register_term_admin().
	 *
	 * @return void
	 */
	public static function register_user_admin(): void {

		static $done = false;

		if ( $done ) {
			return;
		}

		$done = true;

		add_action( 'show_user_profile', array( __CLASS__, 'render_user_fields' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'render_user_fields' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_user_fields' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user_fields' ) );
	}

	/**
	 * Whether a user can carry an author picture: only accounts that may
	 * upload media, i.e. the site's own editors and authors.
	 *
	 * Visitor accounts (meal mixers) save plans whose author box falls back to
	 * their account; the privacy text promises that only the display name is
	 * shown there. Checking on read as well as write keeps that true even for
	 * a picture stored before the account lost the capability.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function user_may_have_image( int $user_id ): bool {
		return $user_id > 0 && user_can( $user_id, 'upload_files' );
	}

	/**
	 * The author-box picture of a WordPress user, or 0.
	 *
	 * Replaces the Gravatar the box used to show (removed in 3.33.0, because
	 * every visitor's browser would have asked Automattic for it). This one is
	 * an attachment of this site. A deleted attachment or a non-image reads
	 * as no picture.
	 *
	 * @param int $user_id User ID.
	 * @return int Attachment ID.
	 */
	public static function get_user_image_id( int $user_id ): int {

		if ( ! self::user_may_have_image( $user_id ) ) {
			return 0;
		}

		$image_id = (int) get_user_meta( $user_id, self::IMAGE, true );

		return $image_id > 0 && wp_attachment_is_image( $image_id ) ? $image_id : 0;
	}

	/**
	 * Stores or clears the author-box picture of a user. 0 or a non-image
	 * deletes the row.
	 *
	 * @param int $user_id  User ID.
	 * @param int $image_id Attachment ID.
	 * @return void
	 */
	public static function set_user_image_id( int $user_id, int $image_id ): void {

		if ( $image_id > 0 && wp_attachment_is_image( $image_id ) && self::user_may_have_image( $user_id ) ) {
			update_user_meta( $user_id, self::IMAGE, $image_id );
			return;
		}

		delete_user_meta( $user_id, self::IMAGE );
	}

	/**
	 * Picture field on the profile screen. Same markup as the post's author
	 * box, so admin.js's media picker drives it unchanged.
	 *
	 * @param WP_User $user Edited user.
	 * @return void
	 */
	public static function render_user_fields( $user ): void {

		if ( ! $user instanceof WP_User || ! self::user_may_have_image( (int) $user->ID ) ) {
			return;
		}

		$image_id  = self::get_user_image_id( (int) $user->ID );
		$image_url = $image_id ? (string) wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';

		wp_nonce_field( 'mmm_author_user_image', 'mmm_author_user_image_nonce' );

		echo '<h2>' . esc_html__( 'Author box', 'mixmymeals' ) . '</h2>'
			. '<table class="form-table" role="presentation"><tr>'
			. '<th scope="row"><label for="mmm_author_image_button">' . esc_html__( 'Profile Picture', 'mixmymeals' ) . '</label></th>'
			. '<td><div class="mmm-author-image-field">'
			. '<input type="hidden" class="mmm-author-image-id" id="mmm_author_image" name="mmm_author_image" value="'
			. esc_attr( $image_id ? (string) $image_id : '' ) . '" />'
			. '<img src="' . esc_url( $image_url ) . '" class="mmm-author-image-preview" alt=""'
			. ( '' === $image_url ? ' style="display:none;"' : '' ) . ' />'
			. '<p>'
			. '<button type="button" class="button mmm-author-image-select" id="mmm_author_image_button">'
			. esc_html__( 'Select Image', 'mixmymeals' ) . '</button> '
			. '<button type="button" class="button-link mmm-author-image-remove"'
			. ( '' === $image_url ? ' style="display:none;"' : '' ) . '>'
			. esc_html__( 'Remove', 'mixmymeals' ) . '</button>'
			. '</p><p class="description">'
			. esc_html__( 'Shown in the author box of recipes and meal plans this account wrote, unless the post names an external author. Served from this site — no Gravatar.', 'mixmymeals' )
			. '</p></div></td></tr></table>';
	}

	/**
	 * Saves the picture field of the profile screen.
	 *
	 * @param int $user_id Edited user.
	 * @return void
	 */
	public static function save_user_fields( int $user_id ): void {

		if ( ! isset( $_POST['mmm_author_user_image_nonce'] )
			|| ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['mmm_author_user_image_nonce'] ) ), 'mmm_author_user_image' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}

		$image_id = isset( $_POST['mmm_author_image'] ) ? absint( wp_unslash( $_POST['mmm_author_image'] ) ) : 0;

		self::set_user_image_id( $user_id, $image_id );
	}
}
