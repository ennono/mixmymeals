<?php
/**
 * GDPR / privacy integration: WordPress personal-data exporters and erasers
 * for the personal data the plugin stores (newsletter subscriptions and
 * visitor meal-photo uploads), plus a suggested privacy-policy text.
 *
 * Recipe/plan ratings are stored as WordPress comments (with the rater's
 * name/e-mail), so WordPress core's own comment exporter and eraser already
 * cover them — they are intentionally not duplicated here.
 *
 * @package MixMyMeals/Includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers privacy exporters, erasers and suggested policy content.
 */
class Mixmymeals_Privacy {

	const SUBSCRIPTION_POST_TYPE = 'mmm_subscription';

	/**
	 * Option: stop WordPress loading its emoji script and images from s.w.org.
	 */
	const OPT_DISABLE_EMOJI = 'mixmymeals_disable_wp_emoji';

	/**
	 * Option: fingerprint of the generated section and when it last changed
	 * (`hash`, `time` as a Unix timestamp), see section_changed().
	 */
	const OPT_SECTION_STAMP = 'mixmymeals_privacy_section_stamp';

	public function __construct() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_erasers' ) );
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );

		// Front-end hooks exist by init; wp-admin's own (admin-filters.php)
		// are only added after it, so the admin side waits for admin_init.
		add_action( 'init', array( __CLASS__, 'maybe_disable_emoji' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_disable_emoji' ) );
	}

	/**
	 * Whether WordPress's emoji support is switched off (Privacy Policy tab).
	 *
	 * @return bool
	 */
	public static function emoji_disabled(): bool {
		return 'on' === (string) get_option( self::OPT_DISABLE_EMOJI, '' );
	}

	/**
	 * Unhooks WordPress's emoji support when the option says so.
	 *
	 * Core prints a detection script on every page; where the browser lacks
	 * an emoji, it replaces it with an image from s.w.org — a server of the
	 * WordPress Foundation in the USA, which then receives the visitor's IP
	 * address. It is the one third-party request the site makes, and the only
	 * reason a privacy policy for it needs a section on embedded content.
	 * Browsers have drawn emoji themselves for years, so nothing visible is
	 * lost. Mails are covered too: wp_staticize_emoji_for_email() turns an
	 * emoji in any wp_mail() into an <img> on s.w.org, which the recipient's
	 * mail client would load.
	 *
	 * @return void
	 */
	public static function maybe_disable_emoji(): void {

		if ( ! self::emoji_disabled() ) {
			return;
		}

		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'embed_head', 'print_emoji_detection_script' );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'enqueue_embed_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

		// The classic editor's emoji plugin loads the same images.
		add_filter(
			'tiny_mce_plugins',
			static fn( $plugins ) => is_array( $plugins ) ? array_values( array_diff( $plugins, array( 'wpemoji' ) ) ) : $plugins
		);
	}

	/*
	---------------------------------------------------------------------
	 * Registration
	 * ------------------------------------------------------------------ */

	/**
	 * Registers the personal-data exporters.
	 *
	 * @param array $exporters Existing exporters.
	 * @return array
	 */
	public function register_exporters( array $exporters ): array {
		$exporters['mixmymeals-subscriptions'] = array(
			'exporter_friendly_name' => __( 'MixMyMeals newsletter subscriptions', 'mixmymeals' ),
			'callback'               => array( $this, 'export_subscriptions' ),
		);
		$exporters['mixmymeals-photos']        = array(
			'exporter_friendly_name' => __( 'MixMyMeals meal photos', 'mixmymeals' ),
			'callback'               => array( $this, 'export_photos' ),
		);
		$exporters['mixmymeals-mail']          = array(
			'exporter_friendly_name' => __( 'MixMyMeals e-mails sent', 'mixmymeals' ),
			'callback'               => array( $this, 'export_mail' ),
		);
		$exporters['mixmymeals-plans']         = array(
			'exporter_friendly_name' => __( 'MixMyMeals saved meal plans', 'mixmymeals' ),
			'callback'               => array( $this, 'export_plans' ),
		);
		return $exporters;
	}

	/**
	 * Registers the personal-data erasers.
	 *
	 * @param array $erasers Existing erasers.
	 * @return array
	 */
	public function register_erasers( array $erasers ): array {
		$erasers['mixmymeals-subscriptions'] = array(
			'eraser_friendly_name' => __( 'MixMyMeals newsletter subscriptions', 'mixmymeals' ),
			'callback'             => array( $this, 'erase_subscriptions' ),
		);
		$erasers['mixmymeals-photos']        = array(
			'eraser_friendly_name' => __( 'MixMyMeals meal photos', 'mixmymeals' ),
			'callback'             => array( $this, 'erase_photos' ),
		);
		$erasers['mixmymeals-mail']          = array(
			'eraser_friendly_name' => __( 'MixMyMeals e-mails sent', 'mixmymeals' ),
			'callback'             => array( $this, 'erase_mail' ),
		);
		$erasers['mixmymeals-plans']         = array(
			'eraser_friendly_name' => __( 'MixMyMeals saved meal plans', 'mixmymeals' ),
			'callback'             => array( $this, 'erase_plans' ),
		);
		return $erasers;
	}

	/*
	---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Subscription post IDs for one e-mail address.
	 *
	 * @param string $email E-mail address.
	 * @return int[]
	 */
	private function subscription_ids_for( string $email ): array {
		return get_posts(
			array(
				'post_type'      => self::SUBSCRIPTION_POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_mmm_sub_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- targeted lookup on an indexed key, not a scan.
			'meta_value'         => strtolower( $email ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- exact-match lookup; the alternative would be fetching everything and filtering in PHP.
			)
		);
	}

	/*
	---------------------------------------------------------------------
	 * Subscriptions
	 * ------------------------------------------------------------------ */

	/**
	 * Exports newsletter subscription data for one e-mail address.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (unused; a person has few subscriptions).
	 * @return array
	 */
	public function export_subscriptions( string $email, int $page = 1 ): array {

		$export = array();

		foreach ( $this->subscription_ids_for( $email ) as $sub_id ) {

			$consent_time = (int) get_post_meta( $sub_id, '_mmm_sub_consent_time', true );
			$confirm_time = (int) get_post_meta( $sub_id, '_mmm_sub_confirm_time', true );
			$plan_id      = (int) get_post_meta( $sub_id, '_mmm_sub_plan_id', true );

			$data = array(
				array(
					'name'  => __( 'E-mail', 'mixmymeals' ),
					'value' => get_post_meta( $sub_id, '_mmm_sub_email', true ),
				),
				array(
					'name'  => __( 'Name', 'mixmymeals' ),
					'value' => get_post_meta( $sub_id, '_mmm_sub_name', true ),
				),
				array(
					'name'  => __( 'Status', 'mixmymeals' ),
					'value' => get_post_meta( $sub_id, '_mmm_sub_status', true ),
				),
				array(
					'name'  => __( 'Subscribed plan', 'mixmymeals' ),
					'value' => $plan_id ? get_the_title( $plan_id ) : '',
				),
			);
			if ( $consent_time ) {
				$data[] = array(
					'name'  => __( 'Consent given at', 'mixmymeals' ),
					'value' => wp_date( 'c', $consent_time ),
				);
			}
			if ( $confirm_time ) {
				$data[] = array(
					'name'  => __( 'Confirmed at', 'mixmymeals' ),
					'value' => wp_date( 'c', $confirm_time ),
				);
			}
			$consent_ip = (string) get_post_meta( $sub_id, '_mmm_sub_consent_ip', true );
			if ( '' !== $consent_ip ) {
				$data[] = array(
					'name'  => __( 'Consent IP address', 'mixmymeals' ),
					'value' => $consent_ip,
				);
			}

			foreach ( Mixmymeals_Subscriptions::get_messages( $sub_id ) as $message ) {
				$data[] = array(
					'name'  => sprintf(
						/* translators: %s: date and time (ISO 8601). */
						__( 'Message of %s', 'mixmymeals' ),
						wp_date( 'c', $message['time'] )
					),
					'value' => $message['subject'] . "\n\n" . wp_strip_all_tags( $message['message'] ),
				);
			}

			$export[] = array(
				'group_id'    => 'mixmymeals-subscriptions',
				'group_label' => __( 'MixMyMeals newsletter subscriptions', 'mixmymeals' ),
				'item_id'     => 'mmm-subscription-' . $sub_id,
				'data'        => $data,
			);
		}

		return array(
			'data' => $export,
			'done' => true,
		);
	}

	/**
	 * Erases newsletter subscriptions for one e-mail address.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (unused).
	 * @return array
	 */
	public function erase_subscriptions( string $email, int $page = 1 ): array {

		$removed = false;

		foreach ( $this->subscription_ids_for( $email ) as $sub_id ) {
			// Delete this subscription's photos before deleting it — the
			// link (_mmm_photo_sub) would otherwise be lost and the photo
			// eraser (which may run afterwards) could no longer find them.
			$this->delete_photos( $this->photo_ids_by_sub( array( $sub_id ) ) );

			wp_delete_post( $sub_id, true );
			$removed = true;
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/*
	---------------------------------------------------------------------
	 * Meal photos (visitor uploads)
	 * ------------------------------------------------------------------ */

	/**
	 * Attachment IDs of meal photos uploaded by one e-mail address (linked
	 * either via the subscription that uploaded them, or via a matching user).
	 *
	 * @param string $email E-mail address.
	 * @return int[]
	 */
	private function photo_ids_for( string $email ): array {

		$ids = $this->photo_ids_by_sub( $this->subscription_ids_for( $email ) );

		$user = get_user_by( 'email', $email );
		if ( $user ) {
			$ids = array_merge( $ids, $this->photo_ids_by_author( (int) $user->ID ) );
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Meal-photo attachment IDs linked to the given subscription IDs.
	 *
	 * @param int[] $sub_ids Subscription post IDs.
	 * @return int[]
	 */
	private function photo_ids_by_sub( array $sub_ids ): array {

		if ( ! $sub_ids ) {
			return array();
		}

		return get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
			'key'     => '_mmm_meal_photo',
			'compare' => 'EXISTS',
				),
				array(
				'key'     => '_mmm_photo_sub',
				'value'   => array_map( 'intval', $sub_ids ),
				'compare' => 'IN',
				),
				),
			)
		);
	}

	/**
	 * Meal-photo attachment IDs uploaded by a logged-in user.
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	private function photo_ids_by_author( int $user_id ): array {

		if ( ! $user_id ) {
			return array();
		}

		return get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'author'         => $user_id,
				'meta_key'       => '_mmm_meal_photo', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- targeted lookup on an indexed key, not a scan.
			)
		);
	}

	/**
	 * Deletes the given meal photos with all their files.
	 *
	 * @param int[] $att_ids Attachment IDs.
	 * @return int Number deleted.
	 */
	private function delete_photos( array $att_ids ): int {

		$deleted = 0;
		foreach ( $att_ids as $att_id ) {
			if ( wp_delete_attachment( (int) $att_id, true ) ) {
				++$deleted;
			}
		}

		if ( $deleted && class_exists( 'Mixmymeals_Cleanup' ) ) {
			Mixmymeals_Cleanup::record( 'privacy_erased', $deleted );
		}

		return $deleted;
	}

	/**
	 * Exports meal-photo data (uploader name + URL) for one e-mail address.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (unused).
	 * @return array
	 */
	public function export_photos( string $email, int $page = 1 ): array {

		$export = array();

		foreach ( $this->photo_ids_for( $email ) as $att_id ) {
			$export[] = array(
				'group_id'    => 'mixmymeals-photos',
				'group_label' => __( 'MixMyMeals meal photos', 'mixmymeals' ),
				'item_id'     => 'mmm-photo-' . $att_id,
				'data'        => array(
					array(
						'name'  => __( 'Displayed name', 'mixmymeals' ),
						'value' => get_post_meta( $att_id, '_mmm_photo_by', true ),
					),
					array(
						'name'  => __( 'Photo', 'mixmymeals' ),
						'value' => wp_get_attachment_url( $att_id ),
					),
				),
			);
		}

		return array(
			'data' => $export,
			'done' => true,
		);
	}

	/**
	 * Deletes the meal photos of one person, image files included.
	 *
	 * A photo of somebody's own cooking is their personal data as a whole,
	 * not only the name beside it: until 4.41.0 the eraser kept the image
	 * as "anonymous" gallery content and still reported nothing retained.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (unused).
	 * @return array
	 */
	public function erase_photos( string $email, int $page = 1 ): array {

		// Subscription-linked photos are deleted by the subscription eraser
		// (before the link is deleted); here we handle photos uploaded by a
		// logged-in user, plus any subscription-linked ones still present.
		$deleted = $this->delete_photos( $this->photo_ids_for( $email ) );

		return array(
			'items_removed'  => $deleted > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/*
	---------------------------------------------------------------------
	 * E-mails sent: send log and suppression list
	 * ------------------------------------------------------------------ */

	/**
	 * Exports the send-log entries for one address and whether it is on the
	 * suppression list.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (unused; the log is capped).
	 * @return array
	 */
	public function export_mail( string $email, int $page = 1 ): array {

		$export = array();
		$group  = __( 'MixMyMeals e-mails sent', 'mixmymeals' );

		foreach ( Mixmymeals_Mail_Log::entries_for( $email ) as $i => $entry ) {
			$export[] = array(
				'group_id'    => 'mixmymeals-mail',
				'group_label' => $group,
				'item_id'     => 'mmm-mail-' . (int) ( $entry['time'] ?? 0 ) . '-' . $i,
				'data'        => array(
					array(
						'name'  => __( 'Sent at', 'mixmymeals' ),
						'value' => wp_date( 'c', (int) ( $entry['time'] ?? 0 ) ),
					),
					array(
						'name'  => __( 'Subject', 'mixmymeals' ),
						'value' => (string) ( $entry['subject'] ?? '' ),
					),
					array(
						'name'  => __( 'Status', 'mixmymeals' ),
						'value' => (string) ( $entry['status'] ?? '' ),
					),
				),
			);
		}

		if ( Mixmymeals_Mailer::is_suppressed( $email ) ) {
			$export[] = array(
				'group_id'    => 'mixmymeals-mail',
				'group_label' => $group,
				'item_id'     => 'mmm-mail-suppression',
				'data'        => array(
					array(
						'name'  => __( 'Suppression list', 'mixmymeals' ),
						'value' => __( 'This address is on the list of addresses that receive no further e-mails from us.', 'mixmymeals' ),
					),
				),
			);
		}

		return array(
			'data' => $export,
			'done' => true,
		);
	}

	/**
	 * Deletes the send-log entries for one address. The suppression list
	 * keeps it: the entry is what stops further mail to it, so deleting it
	 * would undo the objection it records (Art. 17(3)(b), Art. 21(3) GDPR).
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (unused).
	 * @return array
	 */
	public function erase_mail( string $email, int $page = 1 ): array {

		$removed = Mixmymeals_Mail_Log::forget( $email );
		if ( $removed && class_exists( 'Mixmymeals_Cleanup' ) ) {
			Mixmymeals_Cleanup::record( 'privacy_erased', $removed );
		}

		$suppressed = Mixmymeals_Mailer::is_suppressed( $email );

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => $suppressed,
			'messages'       => $suppressed
				? array( __( 'The address stays on the suppression list so that it receives no further e-mails; that is the only purpose it is kept for.', 'mixmymeals' ) )
				: array(),
			'done'           => true,
		);
	}

	/*
	---------------------------------------------------------------------
	 * Saved meal plans
	 * ------------------------------------------------------------------ */

	/**
	 * Meal plans whose author is the account with this address.
	 *
	 * @param string $email E-mail address.
	 * @return int[]
	 */
	private function plan_ids_for( string $email ): array {

		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array();
		}

		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'mmm_meal_plan',
					'post_status'    => 'any',
					'author'         => (int) $user->ID,
					'posts_per_page' => 500,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			)
		);
	}

	/**
	 * Exports the meal plans saved under one account.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (unused).
	 * @return array
	 */
	public function export_plans( string $email, int $page = 1 ): array {

		$export = array();

		foreach ( $this->plan_ids_for( $email ) as $plan_id ) {
			$export[] = array(
				'group_id'    => 'mixmymeals-plans',
				'group_label' => __( 'MixMyMeals saved meal plans', 'mixmymeals' ),
				'item_id'     => 'mmm-plan-' . $plan_id,
				'data'        => array(
					array(
						'name'  => __( 'Title', 'mixmymeals' ),
						'value' => get_the_title( $plan_id ),
					),
					array(
						'name'  => __( 'Saved at', 'mixmymeals' ),
						'value' => (string) get_post_time( 'c', false, $plan_id ),
					),
					array(
						'name'  => __( 'Address', 'mixmymeals' ),
						'value' => (string) get_permalink( $plan_id ),
					),
				),
			);
		}

		return array(
			'data' => $export,
			'done' => true,
		);
	}

	/**
	 * Deletes the meal plans saved under one account, with their meals.
	 *
	 * Only a visitor's: an account that may edit posts writes the site's own
	 * plans, which are the site's content, not the person's — those are kept
	 * and reported as retained.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (unused).
	 * @return array
	 */
	public function erase_plans( string $email, int $page = 1 ): array {

		$ids = $this->plan_ids_for( $email );
		if ( ! $ids ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		$user = get_user_by( 'email', $email );
		if ( $user && user_can( $user, 'edit_posts' ) ) {
			return array(
				'items_removed'  => false,
				'items_retained' => true,
				'messages'       => array( __( 'Meal plans of an editorial account are content of this website and were kept.', 'mixmymeals' ) ),
				'done'           => true,
			);
		}

		$deleted = 0;
		foreach ( $ids as $plan_id ) {
			$meal_ids = get_posts(
				array(
					'post_type'      => 'mmm_meal',
					'post_status'    => 'any',
					'post_parent'    => $plan_id,
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			foreach ( $meal_ids as $meal_id ) {
				wp_delete_post( (int) $meal_id, true );
			}
			if ( wp_delete_post( $plan_id, true ) ) {
				++$deleted;
			}
		}

		if ( $deleted && class_exists( 'Mixmymeals_Cleanup' ) ) {
			Mixmymeals_Cleanup::record( 'privacy_erased', $deleted );
		}

		return array(
			'items_removed'  => $deleted > 0,
			'items_retained' => $deleted < count( $ids ),
			'messages'       => array(),
			'done'           => true,
		);
	}

	/*
	---------------------------------------------------------------------
	 * Suggested privacy-policy content
	 * ------------------------------------------------------------------ */

	/**
	 * The MixMyMeals section of a privacy policy, built from what this site
	 * actually does — the single source for the "Privacy policy" settings tab,
	 * the [mmm_privacy_policy] shortcode and WordPress's own policy guide.
	 *
	 * It replaces a hand-kept text file. That file had to be edited whenever a
	 * setting changed a fact in it, and drifted: it stated a 48-hour window
	 * and a 7-day retention as figures while the code read both from options,
	 * and it never mentioned that the send log also ages out after 90 days.
	 * Here every figure is read from the constant or option that decides it,
	 * and every conditional sentence is printed only where its condition holds
	 * — the consent IP, the required subscription, photo approval, the send
	 * log, subscriptions at all. A sentence about a processing this site does
	 * not do is not a cautious statement, it is an untrue one.
	 *
	 * Wording follows the structure of the generator text stopfnicht.de uses
	 * (data types, persons, purposes, legal bases, then the processings), so
	 * the section reads like the rest of such a policy. It says "within this
	 * website", never "on our own server": almost every site is on rented
	 * hosting, and the host is a processor the policy names elsewhere.
	 *
	 * Add-ons contribute their own list items through the
	 * `mixmymeals_privacy_policy_items` filter (the Social add-on describes its
	 * Pinterest images that way); the host knows nothing about them.
	 *
	 * Not legal advice — an inventory of what the code does, in policy form.
	 *
	 * @param string $heading Heading tag for the section title ('h2', 'h3', …),
	 *                        or '' for none (the WordPress guide adds its own).
	 * @return string Markup, already escaped.
	 */
	public static function policy_section_html( string $heading = 'h2' ): string {

		$subs_on   = class_exists( 'Mixmymeals_Subscriptions' ) && Mixmymeals_Subscriptions::is_enabled();
		$save_mode = $subs_on ? Mixmymeals_Subscriptions::save_offer_mode_effective() : 'off';
		$log_on    = class_exists( 'Mixmymeals_Mail_Log' ) && Mixmymeals_Mail_Log::is_enabled();

		$p = static fn( string $text ): string => '<p>' . esc_html( $text ) . '</p>';

		$html = '';

		if ( in_array( $heading, array( 'h2', 'h3', 'h4' ), true ) ) {
			$html .= '<' . $heading . '>' . esc_html__( 'Recipes, meal planner and e-mail notifications (MixMyMeals)', 'mixmymeals' ) . '</' . $heading . '>';
		}

		$html .= $p( __( 'This website uses the self-hosted software “MixMyMeals” for its recipe and planning features. All processing described below takes place within this website, that is, on the infrastructure of the hosting provider named in the section on providing the online service and web hosting.', 'mixmymeals' ) );

		// The overview paragraphs, assembled from items so each one is only
		// there while the feature behind it is.
		$types = array(
			__( 'inventory data (e.g. names)', 'mixmymeals' ),
			__( 'contact data (e-mail addresses)', 'mixmymeals' ),
			__( 'content data (recipe selection, ratings, reviews, uploaded photos)', 'mixmymeals' ),
			__( 'usage and metadata (timestamps, IP addresses in hashed form)', 'mixmymeals' ),
		);
		if ( $log_on ) {
			$types[] = __( 'sending metadata of e-mails', 'mixmymeals' );
		}

		$persons = array( __( 'users of the website', 'mixmymeals' ) );
		if ( $subs_on ) {
			$persons[] = __( 'e-mail subscribers', 'mixmymeals' );
		}

		$purposes = array(
			__( 'providing the planning features', 'mixmymeals' ),
			__( 'community features (ratings, photos)', 'mixmymeals' ),
			__( 'protection against abuse and overload', 'mixmymeals' ),
		);
		if ( $subs_on ) {
			$purposes[] = __( 'sending subscribed meal plans', 'mixmymeals' );
		}
		if ( $log_on ) {
			$purposes[] = __( 'traceability of e-mail delivery', 'mixmymeals' );
		}

		/* translators: %s: list of data types, separated by semicolons. */
		$html .= $p( sprintf( __( 'Types of data processed: %s.', 'mixmymeals' ), implode( '; ', $types ) ) );
		/* translators: %s: list of groups of persons, separated by semicolons. */
		$html .= $p( sprintf( __( 'Data subjects: %s.', 'mixmymeals' ), implode( '; ', $persons ) ) );
		/* translators: %s: list of purposes, separated by semicolons. */
		$html .= $p( sprintf( __( 'Purposes of processing: %s.', 'mixmymeals' ), implode( '; ', $purposes ) ) );

		/*
		 * Legal bases, one clause per basis. Ratings and photos are not
		 * consent: neither form asks for one, so naming consent would claim
		 * a declaration nobody made — they are the feature the visitor uses
		 * (lit. b). Legitimate interests name the interest itself (Art. 13(1)(d)
		 * GDPR), each beside the processing it justifies.
		 */
		$interests = array(
			__( 'the meal planner (our interest in a planner that works without an account)', 'mixmymeals' ),
			__( 'abuse protection (our interest in protection against automated abuse and overload)', 'mixmymeals' ),
		);
		if ( $log_on ) {
			$interests[] = __( 'the send log (our interest in tracing and proving the delivery of e-mails)', 'mixmymeals' );
		}
		if ( $subs_on ) {
			$interests[] = __( 'keeping finished subscriptions and the suppression list (our interest in being able to prove consents and in honouring objections)', 'mixmymeals' );
		}

		$bases = array();
		if ( $subs_on ) {
			$bases[] = __( 'consent (Art. 6(1)(a) GDPR) for e-mail subscriptions', 'mixmymeals' );
		}
		$bases[] = __( 'provision of the feature used (Art. 6(1)(b) GDPR) for saving plans, ratings and photo uploads', 'mixmymeals' );
		/* translators: %s: processings with the interest behind each, separated by semicolons. */
		$bases[] = sprintf( __( 'legitimate interests (Art. 6(1)(f) GDPR) for %s', 'mixmymeals' ), implode( '; ', $interests ) );

		/* translators: %s: legal bases, separated by semicolons. */
		$html .= $p( sprintf( __( 'Legal bases: %s.', 'mixmymeals' ), implode( '; ', $bases ) ) );
		$html .= $p( __( 'The planner cookie is technically necessary for the function the user requested (§ 25(2) no. 2 TDDDG).', 'mixmymeals' ) );

		$html .= $p( __( 'Further information on processing operations, procedures and services:', 'mixmymeals' ) );

		$items = array();

		$cart_days  = (int) round( Mixmymeals_Cart::EXPIRATION / DAY_IN_SECONDS );
		$share_days = (int) round( Mixmymeals_Cart::SHARE_EXPIRATION / DAY_IN_SECONDS );

		$items['planner'] = sprintf(
			/* translators: 1: cookie name, 2: number of days. */
			_n(
				'Meal planner: for visitors who are not logged in, a cookie named “%1$s” stores a random, pseudonymous identifier that links the recipe selection to the browser; the selection itself is stored on the server and deleted automatically after %2$d day.',
				'Meal planner: for visitors who are not logged in, a cookie named “%1$s” stores a random, pseudonymous identifier that links the recipe selection to the browser; the selection itself is stored on the server and deleted automatically after %2$d days.',
				$cart_days,
				'mixmymeals'
			),
			Mixmymeals_Cart::COOKIE_NAME,
			$cart_days
		);

		// Since 4.40.3 only a write mints the cookie (Mixmymeals_Cart::get_anon_key()).
		$items['planner'] .= ' ' . __( 'The cookie is only set once something is put into the planner; merely visiting pages sets none.', 'mixmymeals' );

		/*
		 * Since 3.70.0 the selection may say who eats what. Only by number —
		 * the planner asks for no names (Mixmymeals_Cart::get_eaters()) — so
		 * this is a fact about the selection, not a new kind of data, and it
		 * is said wherever the selection is described.
		 */
		$items['planner'] .= ' ' . __( 'Where the planner lists several people, it also stores how many there are, which of them eat each recipe and how many portions each of them eats; they are numbered only (“Person 1”, “Person 2”), no names are asked for.', 'mixmymeals' );

		$items['share'] = sprintf(
			/* translators: %d: number of days. */
			_n(
				'Sharing the planner: using the share button deliberately creates a copy of the recipe selection. It is stored on the server under a random identifier of its own, can be opened by anyone holding the generated link, and is deleted automatically after %d day. The copy is frozen: later changes to one\'s own planner do not appear in it, and the link gives no access to the planner itself. Only recipe IDs, servings, meal type, weekday and which of the numbered people eat along, with their portions, are stored — no identifier of the person sharing. No copy exists unless someone shares. To limit abuse, the IP address is stored in hashed (pseudonymised) form as a counter for at most one hour when a copy is created.',
				'Sharing the planner: using the share button deliberately creates a copy of the recipe selection. It is stored on the server under a random identifier of its own, can be opened by anyone holding the generated link, and is deleted automatically after %d days. The copy is frozen: later changes to one\'s own planner do not appear in it, and the link gives no access to the planner itself. Only recipe IDs, servings, meal type, weekday and which of the numbered people eat along, with their portions, are stored — no identifier of the person sharing. No copy exists unless someone shares. To limit abuse, the IP address is stored in hashed (pseudonymised) form as a counter for at most one hour when a copy is created.',
				$share_days,
				'mixmymeals'
			),
			$share_days
		);

		/*
		 * What frontend.js keeps in the browser without a setting deciding it
		 * (4.9.1): the shopping-list ticks (MMM_SHOP_KEY) and the planner's
		 * start day (sessionStorage). Storage on the device is § 25 TDDDG
		 * whether it is a cookie or not. The access code's own storage is
		 * said in the access item, which only exists once codes do. Key names
		 * must match frontend.js.
		 */
		$items['browser_storage'] = sprintf(
			/* translators: 1: localStorage key, 2: sessionStorage key. */
			__( 'Browser storage: ticks set on a shopping list are kept only in the browser\'s local storage (“%1$s”) so that they are still there on the next visit; they are never sent to us. The planner also remembers the chosen start day in the browser\'s session storage (“%2$s”) until the tab is closed. Both are technically necessary for the function the user requested (§ 25(2) no. 2 TDDDG) and can be removed at any time by deleting this website\'s data in the browser.', 'mixmymeals' ),
			'mmm_shopping_marks_v2',
			'mmm_startday'
		);

		/*
		 * "My plans" (frontend.js MMM_MY_PLANS_KEY, Mixmymeals_Shortcodes::
		 * my_plan_ids()): the numbers of plans saved in this browser. Sent
		 * only in the address of "My plans", never stored on the server.
		 */
		$items['browser_storage'] .= ' ' . sprintf(
			/* translators: 1: localStorage key, 2: number of plans. */
			__( 'When a plan is saved, the browser\'s local storage (“%1$s”) also keeps its number and the time it was saved, so that “My plans” can list it again later without an account; at most %2$d plans are kept. This list comes into being only when a plan is saved. It is sent to us only when “My plans” is opened, as part of that page\'s address, and is not stored by us beyond the usual server log. “Forget this list” on that page removes it. This storage, too, serves only the function requested by saving (§ 25(2) no. 2 TDDDG).', 'mixmymeals' ),
			'mmm_my_plans_v1',
			Mixmymeals_Shortcodes::MY_PLANS_MAX
		);

		/*
		 * Saving a plan publishes it — the public is a recipient (Art. 13(1)(e)
		 * GDPR) and was not named. Each sentence follows what decides it: who
		 * may save (public mode), whether a guest's plan waits as a draft, the
		 * author name on plans of logged-in users (the plan's author box falls
		 * back to the WordPress account), and the cleanup of plans nobody
		 * categorised.
		 */
		$public_mode = 'on' === (string) get_option( 'mixmymeals_public_mode', '' );

		$plans = __( 'Saving plans: a plan saved in the planner becomes a publicly accessible page showing its recipes, servings and weekdays.', 'mixmymeals' );
		// Who eats what goes public with the plan, by number only. Names our
		// editors may note in the administration stay there (3.70.0).
		$plans .= ' ' . __( 'Where a plan lists several people, which of them eat each meal and how many portions each eats is saved with it and the page shows nutrition figures for each of them, naming them by number only (“Person 1”, “Person 2”); names our editors may note for them in the administration are not published.', 'mixmymeals' );
		if ( $public_mode ) {
			$plans .= ' ' . ( 'on' === (string) get_option( 'mixmymeals_save_meal_plans_published_by_visitors_as_draft', '' )
				? __( 'Plans saved by visitors who are not logged in are first stored as drafts and only appear publicly once we publish them; no name is stored with them.', 'mixmymeals' )
				: __( 'Visitors who are not logged in can save plans too; no name is stored with them.', 'mixmymeals' ) );
		}
		$plans .= ' ' . __( 'For logged-in users, the display name of their account is shown as the author.', 'mixmymeals' );
		if ( class_exists( 'Mixmymeals_Cleanup' ) && Mixmymeals_Cleanup::is_enabled() ) {
			$min_age = Mixmymeals_Cleanup::get_min_age_days();
			$plans  .= ' ' . sprintf(
				/* translators: %d: number of days. */
				_n(
					'Plans we do not assign to a category are deleted automatically %d day after they were saved.',
					'Plans we do not assign to a category are deleted automatically %d days after they were saved.',
					$min_age,
					'mixmymeals'
				),
				$min_age
			);
		} else {
			// Art. 13(2)(a) GDPR wants a storage period either way; without the
			// cleanup there is none but deletion on request, and that is said.
			$plans .= ' ' . __( 'Saved plans are kept until their deletion is requested.', 'mixmymeals' );
		}
		$items['plans'] = $plans;

		// The save counter only exists where visitors may save plans and an
		// hourly limit is set (mmm_create_meal_plan_ajax_callback()). The PDF
		// download and its counter moved into the MixMyMeals Printer add-on
		// (3.61.0), which describes them through the filter below.
		$save_counter = $public_mode
			&& (int) get_option( 'mixmymeals_published_meal_plans_per_hour_limit', 0 ) > 0;

		if ( $save_counter ) {
			$items['abuse'] = __( 'Abuse protection: when a visitor saves a meal plan, the IP address is stored in hashed (pseudonymised) form as a short-lived counter and deleted automatically after an hour.', 'mixmymeals' );
		}

		/*
		 * The Matomo events (Mixmymeals_Shortcodes::tracking_event()): the
		 * plugin only hands them to the site's own analytics, whose section
		 * of the policy covers consent and storage. Said here so each
		 * event's content is named — plan and meal numbers only where the
		 * configured name carries them.
		 */
		$analytics = array();
		$name_has  = static fn( string $event, string $token ): bool => str_contains(
			(string) get_option( Mixmymeals_Shortcodes::tracking_option( $event, 'name' ), '' ),
			'{' . $token . '}'
		);

		if ( Mixmymeals_Shortcodes::tracking_enabled( 'plan' ) ) {
			$analytics[] = $name_has( 'plan', 'plan_id' )
				? __( 'saving a plan in the planner, with the number of meals, days and people and the number of the plan', 'mixmymeals' )
				: __( 'saving a plan in the planner, with the number of meals, days and people', 'mixmymeals' );
		}

		if ( Mixmymeals_Shortcodes::tracking_enabled( 'add_recipe' ) ) {
			$analytics[] = __( 'adding a recipe to the planner, with the recipe, the day and servings chosen and the number of meals in the planner', 'mixmymeals' );
		}

		if ( Mixmymeals_Shortcodes::tracking_enabled( 'subscribe' ) ) {
			$analytics[] = $name_has( 'subscribe', 'plan_id' )
				? __( 'signing up for a plan by e-mail (without the address), with the number of the plan', 'mixmymeals' )
				: __( 'signing up for a plan by e-mail (without the address)', 'mixmymeals' );
		}

		if ( Mixmymeals_Shortcodes::tracking_enabled( 'confirm' ) ) {
			$analytics[] = $name_has( 'confirm', 'plan_id' )
				? __( 'confirming a subscription, with the number of the plan', 'mixmymeals' )
				: __( 'confirming a subscription', 'mixmymeals' );
		}

		if ( Mixmymeals_Shortcodes::tracking_enabled( 'cook_mode' ) ) {
			$analytics[] = ( $name_has( 'cook_mode', 'meal_id' ) || $name_has( 'cook_mode', 'plan_id' ) )
				? __( 'opening the cooking mode, with the recipe, the number of its steps and the number of the meal and its plan', 'mixmymeals' )
				: __( 'opening the cooking mode, with the recipe and the number of its steps', 'mixmymeals' );
		}

		if ( Mixmymeals_Shortcodes::tracking_enabled( 'cook_next' ) ) {
			$analytics[] = ( $name_has( 'cook_next', 'meal_id' ) || $name_has( 'cook_next', 'plan_id' ) )
				? __( 'moving in the cooking mode to another recipe of the same meal, with that recipe, its place in the meal and the number of the meal and its plan', 'mixmymeals' )
				: __( 'moving in the cooking mode to another recipe of the same meal, with that recipe and its place in the meal', 'mixmymeals' );
		}

		if ( $analytics ) {
			$items['analytics'] = sprintf(
				/* translators: %s: actions with the data passed along, separated by semicolons. */
				__( 'Usage statistics: the following actions are passed as events to the web analytics (Matomo) described in this privacy policy: %s. They are processed only as that section describes.', 'mixmymeals' ),
				implode( '; ', $analytics )
			);
		}

		// Links in subscription mails (Mixmymeals_Shortcodes::mail_campaign_url()):
		// a visit, not an event, hence a sentence of its own. Counted per kind
		// of mail; links carrying the token are not tagged.
		if ( Mixmymeals_Shortcodes::mail_campaign_enabled() ) {
			$items['analytics_mail'] = ( str_contains( (string) get_option( Mixmymeals_Shortcodes::MAIL_CAMPAIGN_OPTION . '_keyword', '' ), '{plan_id}' )
				? __( 'Links in subscription e-mails: links to this website carry a campaign marker naming the kind of e-mail and the number of the plan, so that the web analytics (Matomo) described in this privacy policy can count visits that come from the e-mails.', 'mixmymeals' )
				: __( 'Links in subscription e-mails: links to this website carry a campaign marker naming the kind of e-mail, so that the web analytics (Matomo) described in this privacy policy can count visits that come from the e-mails.', 'mixmymeals' ) )
				. ' ' . __( 'The marker contains neither the e-mail address nor anything else that would tie a visit to a subscriber; links with a personal access token (rating, photos, unsubscribe) carry none. The visits are processed only as that section describes.', 'mixmymeals' );
		}

		/*
		 * Bought plans: only once a code has been issued. The code is a
		 * pseudonym of the purchase — nothing on this site ties it to a
		 * person unless an order number is noted beside it.
		 */
		if ( Mixmymeals_Meal_Plan::access_codes_in_use() ) {
			$access_days = Mixmymeals_Meal_Plan::access_retention_days();

			$access = __( 'Bought meal plans: whoever buys a meal plan receives a personal access code that opens the plan on this website. For each code we store a check value derived from it (not the code itself), the plan, the order number where one is noted, when it was created, and how often and when it was last used; no name and no e-mail address. The code travels in the page address; the browser also keeps it in its local storage so that the plan opens again later — it is not sent to us from there on its own (§ 25(2) no. 2 TDDDG). Failed attempts are counted per IP address in hashed form and deleted automatically after an hour. Legal basis is the purchase contract (Art. 6(1)(b) GDPR) and, for counting failed attempts, our interest in protection against guessing codes (Art. 6(1)(f) GDPR).', 'mixmymeals' );

			$access .= ' ' . ( $access_days > 0
				? sprintf(
					/* translators: %d: number of days. */
					_n(
						'A code is kept as long as its plan; a revoked or expired code is deleted %d day later.',
						'A code is kept as long as its plan; a revoked or expired code is deleted %d days later.',
						$access_days,
						'mixmymeals'
					),
					$access_days
				)
				: __( 'A code is kept as long as its plan.', 'mixmymeals' ) );

			$items['access'] = $access;
		}

		/*
		 * Editors only, and only while one has connected a program: the
		 * section describes what the site does, and without a connection it
		 * stores nothing of this kind.
		 */
		if ( Mixmymeals_Mcp::in_use() ) {
			$items['mcp'] = __( 'AI assistants: editors of this website can connect AI assistants (via the Model Context Protocol) to their account, in order to maintain recipes, ingredients and meal plans with them. For each connection we store the account, the name and return address the program gave, when it was connected and last used, and check values derived from its access keys (not the keys themselves). Content the assistant reads on an editor’s behalf is passed to its provider. Registrations of programs are counted per IP address in hashed form for an hour. Legal basis is our interest in maintaining the website with such tools (Art. 6(1)(f) GDPR). An access key is valid for an hour, a renewal key for 30 days; keys that have expired or been revoked in the profile, and registrations never used, are deleted a day later.', 'mixmymeals' );
		}

		/*
		 * Two routes, one record: the comment form of logged-in users runs
		 * through wp_new_comment(), whose IP address and user agent
		 * Mixmymeals_Ratings::drop_ip_and_agent() blanks (4.41.0); the
		 * subscriber link goes through wp_insert_comment()
		 * (Mixmymeals_Ratings::add_subscriber_rating()), which stores neither
		 * and approves at once.
		 */
		$items['ratings'] = ( $subs_on
				? __( 'Recipe ratings: logged-in users and e-mail subscribers (via a personalised link) can leave star ratings and reviews. These are published as a comment with the name given and stored together with the e-mail address, until the author objects or requests deletion. Ratings via the subscriber link appear immediately and are stored without an IP address.', 'mixmymeals' )
				: __( 'Recipe ratings: logged-in users can leave star ratings and reviews. These are published as a comment with the name given and stored together with the e-mail address, until the author objects or requests deletion.', 'mixmymeals' ) )
			. ' ' . __( 'Ratings submitted through the comment form are stored without IP address and browser identification (user agent).', 'mixmymeals' );

		$photo_review = class_exists( 'Mixmymeals_Photos' ) && Mixmymeals_Photos::is_auto_approved()
			? __( 'Photos appear publicly without prior review.', 'mixmymeals' )
			: __( 'Photos are reviewed editorially before they appear publicly.', 'mixmymeals' );

		$items['photos'] = ( $subs_on
				? __( 'Meal photos: logged-in users and subscribers (via a personalised link) can upload photos of dishes they cooked. The photo and the display name given are stored; embedded metadata of the image file (EXIF, including GPS location data) is removed automatically on upload.', 'mixmymeals' )
				: __( 'Meal photos: logged-in users can upload photos of dishes they cooked. The photo and the display name given are stored; embedded metadata of the image file (EXIF, including GPS location data) is removed automatically on upload.', 'mixmymeals' ) )
			. ' ' . __( 'A photo can only be sent together with a rating and is shown publicly with that rating, under the name given there.', 'mixmymeals' )
			. ' ' . $photo_review . ' '
			. __( 'They are kept until consent is withdrawn or deletion is requested.', 'mixmymeals' );

		if ( $subs_on ) {

			$sub = 'off' !== $save_mode
				? __( 'E-mail subscriptions: sign-ups use the double opt-in procedure, either on the page of a meal plan or when saving a plan in the planner.', 'mixmymeals' )
				: __( 'E-mail subscriptions: sign-ups use the double opt-in procedure, on the page of a meal plan.', 'mixmymeals' );

			// What the mails contain — the consent covers exactly this, and the
			// rating and photo invitations are what makes them advertising in
			// the sense of § 7 UWG, so they are named rather than implied.
			$sub .= ' ' . ( '' !== trim( (string) get_option( Mixmymeals_Subscriptions::OPT_APPEND_TEXT, '' ) )
				? __( 'The e-mails contain the meals and the shopping list of the subscribed plan, links for rating its recipes and sharing photos, and a short additional text from us.', 'mixmymeals' )
				: __( 'The e-mails contain the meals and the shopping list of the subscribed plan and links for rating its recipes and sharing photos.', 'mixmymeals' ) );

			// Individual messages (Mixmymeals_Subscriptions::send_message()):
			// within the purpose consented to — the subscribed plan — and only
			// while the subscription runs; their text is personal data kept
			// with the record, so storage and deletion are named.
			$sub .= ' ' . __( 'While a subscription runs, we may also write to subscribers individually about the subscribed plan, for example with a correction or an answer to a question. Such a message is stored with the subscription (time, subject and text) and deleted with it.', 'mixmymeals' );

			// Art. 13(2)(e) GDPR: whether the address is required, and what
			// follows if it is not given or not confirmed.
			if ( Mixmymeals_Subscriptions::SAVE_OFFER_REQUIRED === $save_mode ) {
				$sub .= ' ' . sprintf(
					/* translators: %s: confirmation window, e.g. "48 hours". */
					__( 'Providing an e-mail address is required to save a plan in the planner; without it the plan cannot be saved. If the sign-up is not confirmed, the plan stays saved, the address is deleted after %s and no further e-mails are sent.', 'mixmymeals' ),
					/* translators: %d: number of hours. */
					sprintf( _n( '%d hour', '%d hours', Mixmymeals_Subscriptions::get_pending_hours(), 'mixmymeals' ), Mixmymeals_Subscriptions::get_pending_hours() )
				);
			} elseif ( 'off' !== $save_mode ) {
				$sub .= ' ' . __( 'Giving an e-mail address when saving a plan is voluntary; the plan is saved without it.', 'mixmymeals' );
			}

			$sub .= ' ' . __( 'Stored are the e-mail address, optionally a name, the subscribed meal plan, the times of sign-up and confirmation, and an access token that the links in the e-mails rely on. To limit abuse, the IP address is additionally stored in hashed form for at most one hour when signing up.', 'mixmymeals' );

			$sub .= ' ' . ( 'on' === get_option( Mixmymeals_Subscriptions::OPT_LOG_IP, '' )
				? __( 'As proof of consent, the full IP address used to sign up is also stored with the subscription record and deleted with it.', 'mixmymeals' )
				: __( 'No IP address is stored as proof of consent.', 'mixmymeals' ) );

			$pending   = Mixmymeals_Subscriptions::get_pending_hours();
			$retention = Mixmymeals_Subscriptions::get_retention_days();

			$sub .= ' ' . sprintf(
				/* translators: 1: number of hours, 2: number of days. */
				__( 'Deletion: unconfirmed sign-ups are deleted automatically after %1$s. A running subscription is kept while it runs; finished or cancelled subscriptions are deleted %2$s after they ended and are kept until then as proof of consent (Art. 7(1), Art. 6(1)(f) GDPR).', 'mixmymeals' ),
				/* translators: %d: number of hours. */
				sprintf( _n( '%d hour', '%d hours', $pending, 'mixmymeals' ), $pending ),
				/* translators: %d: number of days. */
				sprintf( _n( '%d day', '%d days', $retention, 'mixmymeals' ), $retention )
			);

			$items['subscriptions'] = $sub;

			$items['suppression'] = __( 'Suppression list: unsubscribed e-mail addresses are kept in an internal suppression list so that the objection is honoured permanently (Art. 6(1)(f) GDPR in conjunction with Art. 21(3) GDPR).', 'mixmymeals' );
		}

		if ( $log_on ) {

			$max  = Mixmymeals_Mail_Log::get_max_entries();
			$days = Mixmymeals_Mail_Log::get_retention_days();

			$log = sprintf(
				/* translators: %d: number of entries. */
				__( 'Send log: to trace delivery problems and prove delivery, a limited log of sent e-mails is kept. It records metadata only — recipient address, subject, delivery status and time — never the content of the messages. The log is limited to the %d most recent entries; older ones are dropped automatically.', 'mixmymeals' ),
				$max
			);

			if ( $days > 0 ) {
				$log .= ' ' . sprintf(
					/* translators: %d: number of days. */
					_n( 'Entries are also deleted after %d day at the latest.', 'Entries are also deleted after %d days at the latest.', $days, 'mixmymeals' ),
					$days
				);
			}

			$items['send_log'] = $log;
		}

		/**
		 * Lets add-ons describe their own processing in the MixMyMeals section.
		 *
		 * Items are plain text (escaped on output), keyed so a later filter can
		 * replace or remove one.
		 *
		 * @param array<string,string> $items Plain-text list items.
		 */
		$items = (array) apply_filters( 'mixmymeals_privacy_policy_items', $items );

		$html .= '<ul>';
		foreach ( $items as $item ) {
			$html .= '<li>' . esc_html( (string) $item ) . '</li>';
		}
		$html .= '</ul>';

		$html .= $p( __( 'Access to, export and deletion of the stored data are possible at any time via the channels named in the section on the rights of data subjects.', 'mixmymeals' ) );

		return $html;
	}

	/**
	 * When the generated section last changed its wording, as a Unix
	 * timestamp.
	 *
	 * The text moves with settings, plugin updates, translations and add-ons
	 * without anybody saving the policy page, so no stored date can know it.
	 * Instead the current text is compared with the fingerprint of the last
	 * one seen; a difference records the moment it was first noticed. The
	 * first look records itself as the change — before it, nothing was
	 * tracked, and the page's own date (see policy_updated()) still counts.
	 *
	 * @return int
	 */
	public static function section_changed(): int {

		// Always in the site's language, so a request in another one (wp-cli,
		// a user locale) does not read as a change.
		$site     = (string) get_option( 'WPLANG' );
		$switched = switch_to_locale( '' !== $site ? $site : 'en_US' );
		$hash     = md5( self::policy_section_html( '' ) );
		if ( $switched ) {
			restore_previous_locale();
		}

		$stamp = get_option( self::OPT_SECTION_STAMP );

		if ( is_array( $stamp ) && ( $stamp['hash'] ?? '' ) === $hash && ! empty( $stamp['time'] ) ) {
			return (int) $stamp['time'];
		}

		$time = time();
		update_option(
			self::OPT_SECTION_STAMP,
			array(
				'hash' => $hash,
				'time' => $time,
			),
			false
		);

		return $time;
	}

	/**
	 * When the privacy policy as published last changed: the later of the
	 * policy page's own modification and the generated section's.
	 *
	 * @param int $post_id Policy page; 0 = the site's privacy policy page
	 *                     (Settings → Privacy), else none.
	 * @return int Unix timestamp.
	 */
	public static function policy_updated( int $post_id = 0 ): int {

		if ( $post_id <= 0 ) {
			$post_id = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		}

		// get_post_datetime() also reads drafts, which have no GMT date yet.
		$modified = $post_id > 0 ? get_post_datetime( $post_id, 'modified' ) : false;
		$page     = $modified ? $modified->getTimestamp() : 0;

		return max( $page, self::section_changed() );
	}

	/**
	 * Hands the generated section to WordPress's privacy policy guide
	 * (Settings → Privacy), so a site that builds its policy there gets the
	 * same text as the settings tab and the shortcode.
	 *
	 * @return void
	 */
	public function add_privacy_policy_content(): void {

		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content( 'MixMyMeals', self::policy_section_html( '' ) );
	}
}
