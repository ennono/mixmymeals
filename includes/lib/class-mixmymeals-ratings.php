<?php
/**
 * Recipe ratings class file.
 *
 * @package MixMyMeals Plugin/Includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Mixmymeals_Ratings
 *
 * Lets logged-in users rate recipes (1–5 stars) on top of WordPress comments:
 * each rating is a comment on the mmm_recipe with the star value stored in
 * comment meta (_mmm_rating). Reusing comments gives moderation, spam handling
 * and the admin UI for free. The per-recipe aggregate (average + count) is kept
 * in post meta for fast display and sorting.
 *
 * Guest ratings are disabled: the comment form shows a log-in prompt and the
 * server rejects ratings from logged-out users.
 */
class Mixmymeals_Ratings {

	const POST_TYPE = 'mmm_recipe';

	const META_RATING = '_mmm_rating';
	const META_AVG    = '_mmm_rating_avg';
	const META_COUNT  = '_mmm_rating_count';

	// Comment meta linking a rating to the subscription that submitted it, so a
	// subscription can rate each recipe only once.
	const META_SUB = '_mmm_rating_sub';

	/**
	 * Transient prefix (+ user ID) for the thanks the review form shows after
	 * the redirect that follows a rating.
	 */
	const REVIEW_NOTICE_PREFIX = 'mmm_review_notice_';

	/** Option: when the IP addresses of older ratings were cleared (clear_stored_ips()). */
	const OPT_IPS_CLEARED = 'mixmymeals_rating_ips_cleared';

	/**
	 * Constructor: wires up the comment form, validation, persistence and the
	 * aggregate recount, plus the display shortcode.
	 */
	public function __construct() {

		// Recipes always accept ratings, regardless of the per-post comment
		// status stored when the recipe was created.
		add_filter( 'comments_open', array( $this, 'force_comments_open' ), 10, 2 );

		// Require a logged-in user: show the log-in prompt instead of the form.
		add_filter( 'option_comment_registration', array( $this, 'require_registration' ) );
		add_filter( 'comment_form_defaults', array( $this, 'form_defaults' ) );
		add_action( 'comment_form_logged_in_after', array( $this, 'render_rating_field' ) );

		// Validate and persist the star value.
		add_filter( 'preprocess_comment', array( $this, 'validate_comment' ) );

		// A rating is from a logged-in account: no IP address or user agent
		// to keep. Late, so spam checks on priority 1 (Akismet) still see them.
		add_filter( 'preprocess_comment', array( __CLASS__, 'drop_ip_and_agent' ), 99 );
		add_action( 'admin_init', array( __CLASS__, 'clear_stored_ips' ) );
		add_action( 'comment_post', array( $this, 'save_rating' ), 10, 2 );
		add_filter( 'comment_post_redirect', array( $this, 'redirect_to_review_form' ), 10, 2 );

		// Keep the per-recipe aggregate in sync with every status change.
		add_action( 'transition_comment_status', array( $this, 'on_status_change' ), 10, 3 );
		add_action( 'edit_comment', array( $this, 'on_comment_changed' ) );
		add_action( 'trashed_comment', array( $this, 'on_comment_changed' ) );
		add_action( 'untrashed_comment', array( $this, 'on_comment_changed' ) );
		add_action( 'spammed_comment', array( $this, 'on_comment_changed' ) );
		add_action( 'unspammed_comment', array( $this, 'on_comment_changed' ) );
		add_action( 'deleted_comment', array( $this, 'on_comment_deleted' ), 10, 2 );

		// The display shortcodes [mmm_recipe_rating] and [mmm_recipe_reviews] live
		// in Mixmymeals_Shortcodes; the per-review stars are rendered there.
	}

	/**
	 * Blanks the IP address and user agent of a comment on a recipe before
	 * WordPress stores them.
	 *
	 * Only logged-in accounts can rate through the form (require_registration()),
	 * so the account is the accountability; an IP kept for ever beside it
	 * was data without a purpose (data-protection review 2026-12, M7).
	 *
	 * @param array $commentdata Comment data.
	 * @return array
	 */
	public static function drop_ip_and_agent( $commentdata ) {

		if ( is_array( $commentdata ) && get_post_type( (int) ( $commentdata['comment_post_ID'] ?? 0 ) ) === self::POST_TYPE ) {
			$commentdata['comment_author_IP'] = '';
			$commentdata['comment_agent']     = '';
		}

		return $commentdata;
	}

	/**
	 * Clears IP address and user agent of the ratings stored before 4.41.0,
	 * once (option OPT_IPS_CLEARED).
	 *
	 * @return void
	 */
	public static function clear_stored_ips(): void {

		if ( get_option( self::OPT_IPS_CLEARED ) ) {
			return;
		}

		update_option( self::OPT_IPS_CLEARED, time(), false );

		global $wpdb;

		$ids = array_map(
			'intval',
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off lookup; the caches are cleaned below.
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT c.comment_ID FROM {$wpdb->comments} c INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
					WHERE p.post_type = %s AND ( c.comment_author_IP <> '' OR c.comment_agent <> '' )",
					self::POST_TYPE
				)
			)
		);

		if ( ! $ids ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- integer list.
		$wpdb->query( "UPDATE {$wpdb->comments} SET comment_author_IP = '', comment_agent = '' WHERE comment_ID IN (" . implode( ',', $ids ) . ')' );

		clean_comment_cache( $ids );
		if ( class_exists( 'Mixmymeals_Cleanup' ) ) {
			Mixmymeals_Cleanup::record( 'comment_ips', count( $ids ) );
		}
	}

	/**
	 * Forces comments (= ratings) open on recipes on the front end.
	 *
	 * @param bool $open    Whether comments are open.
	 * @param int  $post_id Post ID.
	 * @return bool
	 */
	public function force_comments_open( $open, $post_id ) {
		if ( get_post_type( $post_id ) === self::POST_TYPE ) {
			return true;
		}
		return $open;
	}

	/**
	 * Forces "users must be registered to comment" on single recipe pages so the
	 * comment form shows the built-in log-in prompt to guests. Other post types
	 * keep the site-wide setting.
	 *
	 * @param mixed $value Stored option value.
	 * @return mixed
	 */
	public function require_registration( $value ) {
		if ( is_singular( self::POST_TYPE ) ) {
			return '1';
		}
		return $value;
	}

	/**
	 * Tailors the comment form on recipes: rating-oriented labels, an optional
	 * review field and a log-in prompt for guests.
	 *
	 * @param array $defaults Comment form defaults.
	 * @return array
	 */
	public function form_defaults( $defaults ) {

		if ( ! is_singular( self::POST_TYPE ) ) {
			return $defaults;
		}

		$defaults['title_reply']  = __( 'Rate this recipe', 'mixmymeals' );
		$defaults['label_submit'] = __( 'Submit rating', 'mixmymeals' );

		// Strip the blog-comment chrome so the form reads as a review form.
		$defaults['logged_in_as']         = '';
		$defaults['comment_notes_before'] = '';
		$defaults['comment_notes_after']  = '';

		$defaults['comment_field'] = '<p class="comment-form-comment"><label for="comment">'
			. esc_html__( 'Your review', 'mixmymeals' )
			. '</label><textarea id="comment" name="comment" cols="45" rows="6" required></textarea></p>';

		// The site's notice on what happens to a rating, directly under the
		// text it is about rather than between the stars and the textarea.
		// The comment field is only rendered for logged-in users (guests get
		// must_log_in), so it appears exactly where the form does.
		if ( class_exists( 'Mixmymeals_Shortcodes' ) ) {
			$defaults['comment_field'] .= Mixmymeals_Shortcodes::input_notice( 'rating' );
		}

		$defaults['must_log_in'] = '<p class="must-log-in">' . sprintf(
			wp_kses(
				/* translators: %s: log-in URL */
				__( 'You need to be <a href="%s">logged in</a> to rate this recipe.', 'mixmymeals' ),
				array( 'a' => array( 'href' => array() ) )
			),
			esc_url( wp_login_url( (string) get_permalink() ) )
		) . '</p>';

		return $defaults;
	}

	/**
	 * Renders the star input inside the comment form (logged-in users only).
	 * CSS turns the reversed radio group into a star widget.
	 */
	public function render_rating_field(): void {

		if ( get_post_type( get_the_ID() ) !== self::POST_TYPE ) {
			return;
		}

		echo '<p class="comment-form-rating mmm-rating-field"><label>'
			. esc_html__( 'Your rating', 'mixmymeals' ) . ' <span class="required">*</span></label>';
		echo '<span class="mmm-rating-input">';
		for ( $i = 5; $i >= 1; $i-- ) {
			$field_id = 'mmm-rating-' . $i;
			$label    = sprintf(
				/* translators: %s: number of stars */
				_n( '%s star', '%s stars', $i, 'mixmymeals' ),
				number_format_i18n( $i )
			);
			printf(
				'<input type="radio" name="mmm_rating" id="%1$s" value="%2$d" required><label for="%1$s" title="%3$s"><i class="mmm-icon fa-solid fa-star" aria-hidden="true"></i><span class="screen-reader-text">%3$s</span></label>',
				esc_attr( $field_id ),
				(int) $i,
				esc_attr( $label )
			);
		}
		echo '</span>';
		wp_nonce_field( 'mmm_rate', 'mmm_rating_nonce' );
		echo '</p>';
	}

	/**
	 * Validates a recipe rating before the comment is saved: requires log-in, a
	 * valid nonce, a 1–5 star value and prevents a second rating per user.
	 *
	 * @param array $commentdata Comment data.
	 * @return array
	 */
	public function validate_comment( $commentdata ) {

		$post_id = (int) ( $commentdata['comment_post_ID'] ?? 0 );
		if ( get_post_type( $post_id ) !== self::POST_TYPE ) {
			return $commentdata;
		}

		if ( ! is_user_logged_in() ) {
			wp_die(
				esc_html__( 'You need to be logged in to rate this recipe.', 'mixmymeals' ),
				'',
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}

		$nonce = isset( $_POST['mmm_rating_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['mmm_rating_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'mmm_rate' ) ) {
			wp_die(
				esc_html__( 'Your session has expired. Please reload the page.', 'mixmymeals' ),
				'',
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}

		if ( self::user_has_rated( $post_id, get_current_user_id() ) ) {
			wp_die(
				esc_html__( 'You have already rated this recipe.', 'mixmymeals' ),
				'',
				array(
					'response'  => 409,
					'back_link' => true,
				)
			);
		}

		$rating = isset( $_POST['mmm_rating'] ) ? absint( wp_unslash( $_POST['mmm_rating'] ) ) : 0;
		if ( $rating < 1 || $rating > 5 ) {
			wp_die(
				esc_html__( 'Please select a rating.', 'mixmymeals' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}

		return $commentdata;
	}

	/**
	 * Stores the star value on the new comment and refreshes the aggregate.
	 *
	 * @param int        $comment_id Comment ID.
	 * @param int|string $approved   Approval status.
	 * @return void
	 */
	public function save_rating( $comment_id, $approved ): void {

		unset( $approved );

		$comment = get_comment( $comment_id );
		if ( ! $comment || get_post_type( $comment->comment_post_ID ) !== self::POST_TYPE ) {
			return;
		}

		$rating = isset( $_POST['mmm_rating'] ) ? absint( wp_unslash( $_POST['mmm_rating'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in validate_comment().
		if ( $rating >= 1 && $rating <= 5 ) {
			update_comment_meta( $comment_id, self::META_RATING, $rating );
		}

		$this->recount( (int) $comment->comment_post_ID );

		if ( 'spam' !== $approved && $rating >= 1 && $rating <= 5 ) {
			$this->save_review_photo( $comment );
		}
	}

	/**
	 * Stores the optional photo sent with a rating from [mmm_recipe_review_form]
	 * (after the rating, so a failed upload never costs the rating) and leaves
	 * the thanks for the form to show after the redirect.
	 *
	 * @param WP_Comment $comment The rating just saved.
	 * @return void
	 */
	private function save_review_photo( WP_Comment $comment ): void {

		$user_id = (int) $comment->user_id;
		if ( $user_id < 1 || get_current_user_id() !== $user_id ) {
			return;
		}

		$recipe_id = (int) $comment->comment_post_ID;
		$notices   = array(
			array(
				'ok'   => true,
				'text' => __( 'Thank you! Your rating has been saved.', 'mixmymeals' ),
			),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in validate_comment(); the file itself is validated in add_photo().
		if ( ! empty( $_FILES['mmm_photo']['name'] ) && self::user_may_add_photo( $recipe_id, $user_id ) ) {

			$result = Mixmymeals_Photos::add_photo( $recipe_id, 'mmm_photo', wp_get_current_user()->display_name, 0, $user_id, (int) $comment->comment_ID );

			$notices[] = is_wp_error( $result )
				? array(
					'ok'   => false,
					'text' => $result->get_error_message(),
				)
				: array(
					'ok'   => true,
					'text' => self::photo_thanks(),
				);
		}

		set_transient( self::REVIEW_NOTICE_PREFIX . $user_id, $notices, 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * After a rating on a recipe, back to the review form (where the thanks
	 * are shown) instead of the comment's own anchor, which the recipe page
	 * does not print.
	 *
	 * @param string     $location Redirect target.
	 * @param WP_Comment $comment  The comment just posted.
	 * @return string
	 */
	public function redirect_to_review_form( $location, $comment ) {

		if ( ! $comment instanceof WP_Comment || get_post_type( (int) $comment->comment_post_ID ) !== self::POST_TYPE ) {
			return $location;
		}

		return get_permalink( (int) $comment->comment_post_ID ) . '#mmm-review';
	}

	/**
	 * The thanks of the last rating or photo of this user, once (the review
	 * form reads them after the redirect).
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array{ok: bool, text: string}>
	 */
	public static function take_review_notices( int $user_id ): array {

		if ( $user_id < 1 ) {
			return array();
		}

		$notices = get_transient( self::REVIEW_NOTICE_PREFIX . $user_id );
		if ( false === $notices ) {
			return array();
		}

		delete_transient( self::REVIEW_NOTICE_PREFIX . $user_id );
		return is_array( $notices ) ? $notices : array();
	}

	/**
	 * Whether this user may add another photo of the recipe (photo feature
	 * present, below the per-uploader limit).
	 *
	 * @param int $recipe_id Recipe post ID.
	 * @param int $user_id   User ID.
	 * @return bool
	 */
	public static function user_may_add_photo( int $recipe_id, int $user_id ): bool {
		return $user_id > 0
			&& class_exists( 'Mixmymeals_Photos' )
			&& Mixmymeals_Photos::count_by_uploader( $recipe_id, 0, $user_id ) < Mixmymeals_Photos::upload_limit();
	}

	/**
	 * Thanks for a photo, worded by whether it is shown at once.
	 *
	 * @return string
	 */
	public static function photo_thanks(): string {
		return Mixmymeals_Photos::is_auto_approved()
			? __( 'Thank you! Your photo now appears with your rating.', 'mixmymeals' )
			: __( 'Thank you! Your photo will appear with your rating once it has been approved.', 'mixmymeals' );
	}

	/**
	 * Recount trigger: comment status changed (approve/hold/spam/trash).
	 *
	 * @param string     $new_status New status.
	 * @param string     $old_status Old status.
	 * @param WP_Comment $comment    Comment object.
	 * @return void
	 */
	public function on_status_change( $new_status, $old_status, $comment ): void {
		unset( $new_status, $old_status );
		if ( $comment instanceof WP_Comment ) {
			$this->recount( (int) $comment->comment_post_ID );
		}
	}

	/**
	 * Recount trigger: comment edited/trashed/untrashed/spammed/unspammed.
	 *
	 * @param int $comment_id Comment ID.
	 * @return void
	 */
	public function on_comment_changed( $comment_id ): void {
		$comment = get_comment( $comment_id );
		if ( $comment ) {
			$this->recount( (int) $comment->comment_post_ID );
		}
	}

	/**
	 * Recount trigger: comment deleted (the object is still passed).
	 *
	 * @param int             $comment_id Comment ID.
	 * @param WP_Comment|null $comment    Comment object.
	 * @return void
	 */
	public function on_comment_deleted( $comment_id, $comment = null ): void {
		unset( $comment_id );
		if ( $comment instanceof WP_Comment ) {
			$this->recount( (int) $comment->comment_post_ID );
		}
	}

	/**
	 * Recomputes and stores the per-recipe average and count from approved
	 * rating comments.
	 *
	 * @param int $post_id Recipe post ID.
	 * @return void
	 */
	public function recount( int $post_id ): void {
		self::recompute( $post_id );
	}

	/**
	 * The query arguments that select "top rated": recipes with at least
	 * $min_ratings ratings, best average first, then most ratings.
	 *
	 * The one definition for [mmm_top_rated_recipes] and the theme's loop of
	 * the same name. Like Mixmymeals_Recipe::browse_view_args(), it leaves
	 * post type, status, count and the unlisted clause to the caller.
	 *
	 * @param int $min_ratings Fewest ratings a recipe needs (at least 1).
	 * @return array<string,mixed>
	 */
	public static function top_rated_args( int $min_ratings = 1 ): array {

		return array(
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query' => array(
				'rating_avg'   => array(
					'key'  => self::META_AVG,
					'type' => 'DECIMAL(3,2)',
				),
				'rating_count' => array(
					'key'     => self::META_COUNT,
					'value'   => max( 1, $min_ratings ),
					'compare' => '>=',
					'type'    => 'NUMERIC',
				),
			),
			'orderby'    => array(
				'rating_avg'   => 'DESC',
				'rating_count' => 'DESC',
			),
		);
	}

	/**
	 * Recomputes and stores the per-recipe average and count from approved rating
	 * comments. Static so the subscriber-rating path can call it without the
	 * instance.
	 *
	 * @param int $post_id Recipe post ID.
	 * @return void
	 */
	public static function recompute( int $post_id ): void {

		if ( get_post_type( $post_id ) !== self::POST_TYPE ) {
			return;
		}

		$comments = get_comments(
			array(
				'post_id'    => $post_id,
				'status'     => 'approve',
				'meta_key'   => self::META_RATING, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => self::META_RATING,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$sum   = 0;
		$count = 0;
		foreach ( $comments as $cid ) {
			$value = (int) get_comment_meta( $cid, self::META_RATING, true );
			if ( $value >= 1 && $value <= 5 ) {
				$sum += $value;
				++$count;
			}
		}

		if ( $count > 0 ) {
			update_post_meta( $post_id, self::META_AVG, round( $sum / $count, 2 ) );
			update_post_meta( $post_id, self::META_COUNT, $count );
		} else {
			delete_post_meta( $post_id, self::META_AVG );
			delete_post_meta( $post_id, self::META_COUNT );
		}
	}

	/**
	 * Whether the given user already rated this recipe through the comment
	 * form (one rating per recipe per account; pending and spam count too, so
	 * a held rating cannot be sent twice).
	 *
	 * @param int $recipe_id Recipe post ID.
	 * @param int $user_id   User ID.
	 * @return bool
	 */
	public static function user_has_rated( int $recipe_id, int $user_id ): bool {

		if ( $recipe_id < 1 || $user_id < 1 ) {
			return false;
		}

		$found = get_comments(
			array(
				'post_id'    => $recipe_id,
				'user_id'    => $user_id,
				'status'     => 'all',
				'count'      => true,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => self::META_RATING,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		return (int) $found > 0;
	}

	/**
	 * The comment ID of an uploader's rating of a recipe: by subscription if
	 * one is given, else by account; 0 if there is none.
	 *
	 * @param int $recipe_id Recipe post ID.
	 * @param int $sub_id    Subscription post ID (0 for none).
	 * @param int $user_id   User ID (used when there is no subscription).
	 * @return int
	 */
	public static function rating_id_of( int $recipe_id, int $sub_id, int $user_id ): int {

		if ( $recipe_id < 1 || ( $sub_id < 1 && $user_id < 1 ) ) {
			return 0;
		}

		$meta = array(
			array(
				'key'     => self::META_RATING,
				'compare' => 'EXISTS',
			),
		);
		$args = array(
			'post_id' => $recipe_id,
			'status'  => 'all',
			'number'  => 1,
			'orderby' => 'comment_ID',
			'order'   => 'ASC',
			'fields'  => 'ids',
		);

		if ( $sub_id > 0 ) {
			$meta[] = array(
				'key'   => self::META_SUB,
				'value' => $sub_id,
			);
		} else {
			$args['user_id'] = $user_id;
		}

		$args['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		$ids = get_comments( $args );
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Whether the given subscription already rated this recipe (one rating per
	 * recipe per subscription).
	 *
	 * @param int $recipe_id Recipe post ID.
	 * @param int $sub_id    Subscription post ID.
	 * @return bool
	 */
	public static function subscriber_has_rated( int $recipe_id, int $sub_id ): bool {

		if ( $recipe_id < 1 || $sub_id < 1 ) {
			return false;
		}

		$found = get_comments(
			array(
				'post_id'    => $recipe_id,
				'status'     => 'all',
				'number'     => 1,
				'count'      => true,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => self::META_SUB,
						'value' => $sub_id,
					),
				),
			)
		);

		return (int) $found > 0;
	}

	/**
	 * Stores a subscriber's rating for a recipe as an approved comment (no review
	 * text) and refreshes the recipe aggregate. The caller is responsible for
	 * token validation, plan membership and the one-per-subscription check.
	 *
	 * @param int    $recipe_id Recipe post ID.
	 * @param int    $sub_id    Subscription post ID.
	 * @param int    $stars     Rating value (1–5).
	 * @param string $name      Subscriber display name (may be empty).
	 * @param string $email     Subscriber e-mail.
	 * @return int Comment ID, or 0 on failure.
	 */
	public static function add_subscriber_rating( int $recipe_id, int $sub_id, int $stars, string $name, string $email ): int {

		if ( get_post_type( $recipe_id ) !== self::POST_TYPE || $stars < 1 || $stars > 5 ) {
			return 0;
		}

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'      => $recipe_id,
				'comment_author'       => '' !== $name ? $name : __( 'Subscriber', 'mixmymeals' ),
				'comment_author_email' => $email,
				'comment_content'      => '',
				'comment_type'         => 'comment',
				'comment_approved'     => 1,
				'user_id'              => 0,
			)
		);

		if ( ! $comment_id ) {
			return 0;
		}

		update_comment_meta( $comment_id, self::META_RATING, $stars );
		update_comment_meta( $comment_id, self::META_SUB, $sub_id );

		self::recompute( $recipe_id );

		return (int) $comment_id;
	}

	/**
	 * Builds the five-star display (full / half / empty) for an average. Public
	 * and static so Mixmymeals_Shortcodes (the [mmm_recipe_rating] shortcode) and
	 * the per-comment stars can share it.
	 *
	 * @param float $avg Average rating (0–5).
	 * @return string
	 */
	public static function stars_html( float $avg ): string {

		$out = '<span class="mmm-rating__stars" aria-hidden="true">';
		for ( $i = 1; $i <= 5; $i++ ) {
			if ( $avg >= $i ) {
				$class = 'fa-solid fa-star';
			} elseif ( $avg >= $i - 0.5 ) {
				$class = 'fa-solid fa-star-half-stroke';
			} else {
				$class = 'fa-regular fa-star';
			}
			$out .= '<i class="mmm-icon ' . esc_attr( $class ) . '"></i>';
		}
		$out .= '</span>';

		return $out;
	}
}
