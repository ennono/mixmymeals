<?php
/**
 * Post Types file.
 *
 * @package MixMyMeals/Includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mixmymeals Post Types class.
 */
class Mixmymeals_Post_Types {

	/**
	 * "Unlisted" flag for single recipes and meal plans. The post keeps its own
	 * public URL and stays indexable, it just disappears from every listing —
	 * archives, taxonomy archives, the search and the browse shortcodes.
	 *
	 * Listed = no meta at all (same idea as the cook counter), so the exclusion
	 * is a cheap NOT EXISTS and existing posts need no migration. The editor UI
	 * lives in Mixmymeals_Post_Meta.
	 *
	 * @var string
	 */
	const META_UNLISTED = '_mmm_unlisted';

	/**
	 * Post types offering the unlisted flag.
	 *
	 * @var string[]
	 */
	const UNLISTED_POST_TYPES = array( 'mmm_recipe', 'mmm_meal_plan' );

	/**
	 * Public post types whose singles receive Open Graph / Twitter tags.
	 *
	 * @var string[]
	 */
	const OG_POST_TYPES = array( 'mmm_recipe', 'mmm_meal_plan', 'mmm_ingredient', 'mmm_equipment' );

	/**
	 * Post types whose singles are reachable but must not be search entry
	 * points.
	 *
	 * A meal is a planning of a recipe: it shows that recipe's title, picture,
	 * ingredients and steps, scaled to the servings the plan asks for. The page
	 * has to exist, because every meal card on a plan links to it — but it is
	 * the same dish the recipe already answers for, once per planning, and a
	 * visitor arriving from a search result would land on an arbitrary serving
	 * size instead of on the recipe.
	 *
	 * Hence a canonical to the recipe (meal_canonical_url(), since 4.44.0):
	 * the meal leaves the index and what links to it — every plan's meal
	 * cards — counts for the recipe page. Until then it was noindex, follow,
	 * on the reasoning that a crawler would walk on to the recipe; but the
	 * meal page never linked it, and links on a page that stays noindex stop
	 * being followed in time. Where there is no recipe page to point at
	 * (hidden, unpublished or password-protected recipe, protected plan) the
	 * meal stays noindex, follow. Either way meals stay out of both sitemaps.
	 *
	 * @var string[]
	 */
	const NOINDEX_POST_TYPES = array( 'mmm_meal' );

	/**
	 * Whether the post is hidden from listings.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_unlisted( int $post_id ): bool {
		return '1' === (string) get_post_meta( $post_id, self::META_UNLISTED, true );
	}

	/**
	 * Hidden recipes, memoised per request; emptied by set_unlisted().
	 *
	 * @var int[]|null
	 */
	private static $hidden_recipe_ids = null;

	/**
	 * Whether the post is a recipe hidden from listings.
	 *
	 * A hidden recipe has no page of its own (hide_unlisted_recipe() answers
	 * 404 to visitors): it is seen only as a meal on a plan. A hidden plan
	 * keeps its page — visitors' plans saved from the planner are hidden,
	 * and their links are mailed and shared.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_hidden_recipe( int $post_id ): bool {
		return $post_id > 0 && 'mmm_recipe' === get_post_type( $post_id ) && self::is_unlisted( $post_id );
	}

	/**
	 * The address of a recipe for a link on a public page: '' for a hidden
	 * recipe, whose page answers 404. Every link to a recipe that may stand
	 * on a plan (planner, prep notes, the front page's dish) asks this.
	 *
	 * @param int $recipe_id Recipe post ID.
	 * @return string
	 */
	public static function recipe_url( int $recipe_id ): string {
		return self::is_hidden_recipe( $recipe_id ) ? '' : (string) get_permalink( $recipe_id );
	}

	/**
	 * The page of the recipe a meal plans, for a link or a canonical: '' when
	 * there is none to point at — the recipe is missing, unpublished, hidden
	 * or password-protected. Says nothing about the meal's own lock; see
	 * meal_canonical_url() and [mmm_recipe_link_for_single_meal].
	 *
	 * @param int $meal_id Meal post ID.
	 * @return string
	 */
	public static function meal_recipe_url( int $meal_id ): string {

		if ( 'mmm_meal' !== get_post_type( $meal_id ) ) {
			return '';
		}

		$recipe_id = ( new Mixmymeals_Meal( $meal_id ) )->get_recipe_id();

		if ( 'mmm_recipe' !== get_post_type( $recipe_id )
			|| 'publish' !== get_post_status( $recipe_id )
			|| self::has_password( $recipe_id ) ) {
			return '';
		}

		return self::recipe_url( $recipe_id );
	}

	/**
	 * The recipe page a meal stands for in search engines: the address its
	 * canonical names. '' when the meal or its plan is password-protected
	 * or meal_recipe_url() has none — the meal stays noindex instead
	 * (is_noindex_view()).
	 *
	 * @param int $meal_id Meal post ID.
	 * @return string
	 */
	public static function meal_canonical_url( int $meal_id ): string {
		return self::has_password( $meal_id ) ? '' : self::meal_recipe_url( $meal_id );
	}

	/**
	 * IDs of all hidden recipes, any status. For queries that cannot join
	 * the recipe's meta (photos are attachments of their recipe).
	 *
	 * @return int[]
	 */
	public static function hidden_recipe_ids(): array {

		if ( null === self::$hidden_recipe_ids ) {
			self::$hidden_recipe_ids = array_map(
				'intval',
				get_posts(
					array(
						'post_type'        => 'mmm_recipe',
						'post_status'      => 'any',
						'fields'           => 'ids',
						'posts_per_page'   => -1,
						'no_found_rows'    => true,
						'suppress_filters' => true,
						'meta_key'         => self::META_UNLISTED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					)
				)
			);
		}

		return self::$hidden_recipe_ids;
	}

	/**
	 * Answers 404 on a hidden recipe's page, except to whoever may edit it
	 * (the editor's preview and "view" link keep working; that view is
	 * noindex through is_noindex_view()).
	 *
	 * @return void
	 */
	public function hide_unlisted_recipe(): void {

		if ( ! is_singular( 'mmm_recipe' ) ) {
			return;
		}

		$recipe_id = (int) get_queried_object_id();

		if ( ! self::is_hidden_recipe( $recipe_id ) || current_user_can( 'edit_post', $recipe_id ) ) {
			return;
		}

		global $wp_query;

		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * The post whose password protects this one: a meal is protected by its
	 * plan (a meal has no password field of its own worth setting — it is
	 * a page of the plan), everything else by itself.
	 *
	 * @param int $post_id Post ID.
	 * @return WP_Post|null
	 */
	private static function password_owner( int $post_id ): ?WP_Post {

		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return null;
		}

		if ( 'mmm_meal' === $post->post_type && $post->post_parent > 0 && '' === (string) $post->post_password ) {
			$parent = get_post( $post->post_parent );

			return $parent instanceof WP_Post ? $parent : $post;
		}

		return $post;
	}

	/**
	 * Whether the post is password-protected at all — the question of every
	 * channel that has no visitor who could have entered the password:
	 * listings, structured data, social tags, the page Bring! fetches, REST.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function has_password( int $post_id ): bool {

		$owner = self::password_owner( $post_id );

		return null !== $owner && '' !== (string) $owner->post_password;
	}

	/**
	 * Whether this visitor is still locked out of the post: it is
	 * password-protected and they have not entered the password (core's
	 * post_password_required(), asked of the plan for a meal).
	 *
	 * **Core protects the_content() and nothing else.** A template or
	 * endpoint that prints a recipe, plan or meal any other way — the child
	 * theme's singles, every AJAX answer about one plan — has to ask here
	 * first; the form to print instead is password_form().
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_locked( int $post_id ): bool {

		$owner = self::password_owner( $post_id );

		return null !== $owner && post_password_required( $owner );
	}

	/**
	 * Core's password form for the post that protects this one.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function password_form( int $post_id ): string {

		$owner = self::password_owner( $post_id );

		return null !== $owner ? get_the_password_form( $owner ) : '';
	}

	/**
	 * Sets or clears the flag. Listed posts carry no meta at all.
	 *
	 * @param int  $post_id  Post ID.
	 * @param bool $unlisted Whether to hide the post from listings.
	 * @return void
	 */
	public static function set_unlisted( int $post_id, bool $unlisted ): void {

		if ( $unlisted ) {
			update_post_meta( $post_id, self::META_UNLISTED, '1' );
		} else {
			delete_post_meta( $post_id, self::META_UNLISTED );
		}

		self::$hidden_recipe_ids = null;
		Mixmymeals_Ingredient::flush_listed_recipe_counts();

		// The archive's filter links count listed recipes only.
		delete_transient( 'mmm_archive_diet_counts' );
		delete_transient( 'mmm_archive_time_counts' );
	}

	/**
	 * The meta_query clause that keeps unlisted posts out of a query.
	 *
	 * @return array
	 */
	public static function unlisted_clause(): array {
		return array(
			'key'     => self::META_UNLISTED,
			'compare' => 'NOT EXISTS',
		);
	}

	/**
	 * Adds the exclusion to a get_posts()/WP_Query argument array, preserving
	 * any meta_query the caller already set. Used by the listing shortcodes,
	 * which run their own queries past the main query.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public static function exclude_unlisted( array $args ): array {

		// A password-protected post is not listed either: a card would show
		// its dishes and figures to everybody.
		if ( ! array_key_exists( 'has_password', $args ) ) {
			$args['has_password'] = false;
		}

		$existing = isset( $args['meta_query'] ) && is_array( $args['meta_query'] )
			? $args['meta_query']
			: array();

		if ( empty( $existing ) ) {
			$args['meta_query'] = array( self::unlisted_clause() ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			return $args;
		}

		// Wrap the caller's clauses so their own relation keeps working.
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'relation' => 'AND',
			$existing,
			self::unlisted_clause(),
		);

		return $args;
	}

	/**
	 * Keeps unlisted posts out of the public listings driven by the main query:
	 * post type archives, taxonomy archives and the site search.
	 *
	 * Singular views are untouched on purpose — an unlisted post stays reachable
	 * under its own URL. Admin and feeds are untouched as well, so the editor
	 * still sees everything.
	 *
	 * @param WP_Query $query Query about to run.
	 * @return void
	 */
	public function filter_unlisted_from_main_query( $query ): void {

		if ( is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return;
		}

		if ( $query->is_singular() ) {
			return;
		}

		$relevant = $query->is_search()
			|| $query->is_post_type_archive( self::UNLISTED_POST_TYPES )
			|| $query->is_tax(
				array(
					'mmm_recipe_category',
					'mmm_recipe_tag',
					'mmm_meal_plan_category',
					'mmm_meal_plan_tag',
				)
			);

		if ( ! $relevant ) {
			return;
		}

		// The "Besucherpläne" view (?mmm_uncategorized=1) is where plans
		// saved from the planner are meant to be found — and those are
		// unlisted since 4.0.0, so the clause would empty it. Passwords
		// still keep a plan out (below).
		// "My plans" (?mmm_mine=) lists the visitor's own saved plans,
		// which are unlisted for the same reason.
		$visitor_view = $query->is_post_type_archive( 'mmm_meal_plan' )
			&& ( $query->get( 'mmm_uncategorized' ) || ( $query->is_main_query() && Mixmymeals_Shortcodes::my_plans_requested() ) );

		if ( ! $visitor_view ) {
			$meta_query = $query->get( 'meta_query' );
			$meta_query = is_array( $meta_query ) ? $meta_query : array();

			$meta_query[] = self::unlisted_clause();

			$query->set( 'meta_query', $meta_query );
		}

		// Nor password-protected ones, on the plugin's own archives. The
		// site search is left to core: it also lists posts and pages.
		if ( ! $query->is_search() ) {
			$query->set( 'has_password', false );
		}
	}

	/**
	 * Post types constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_recipe_post_type' ) );
		add_action( 'init', array( $this, 'register_ingredient_post_type' ) );
		add_action( 'init', array( $this, 'register_meal_plan_post_type' ) );
		add_action( 'init', array( $this, 'register_meal_post_type' ) );
		add_action( 'init', array( $this, 'register_equipment_post_type' ) );
		add_action(
			'init',
			array( $this, 'register_ingredient_amount_post_type' )
		);
		add_action( 'init', array( $this, 'register_product_post_type' ) );

		add_filter(
			'manage_mmm_ingredient_posts_columns',
			array( $this, 'ingredients_columns_callback' )
		);
		add_action(
			'manage_mmm_ingredient_posts_custom_column',
			array( $this, 'ingredient_custom_column_callback' ),
			10,
			2
		);
		add_filter(
			'manage_mmm_equipment_posts_columns',
			array( $this, 'equipment_columns_callback' )
		);
		add_action(
			'manage_mmm_equipment_posts_custom_column',
			array( $this, 'equipment_custom_column_callback' ),
			10,
			2
		);
		add_action(
			'restrict_manage_posts',
			array( $this, 'filter_ingredients_by_category' )
		);
		add_action(
			'pre_get_posts',
			array( $this, 'filter_ingredient_query_by_category' )
		);
		add_filter(
			'views_edit-mmm_ingredient',
			array( $this, 'add_ingredient_nutrition_view' )
		);
		add_action(
			'pre_get_posts',
			array( $this, 'filter_ingredients_without_nutrition' )
		);

		add_filter(
			'manage_mmm_recipe_posts_columns',
			array( $this, 'recipe_columns_callback' )
		);
		add_action(
			'manage_mmm_recipe_posts_custom_column',
			array( $this, 'recipe_custom_column_callback' ),
			10,
			2
		);
		add_action(
			'pre_get_posts',
			array( $this, 'add_recipe_column_ordering' )
		);

		// A recipe without a featured image gets no rich result with a photo
		// (BUS-157): say so while it is being edited.
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_recipe_image_notice' ) );

		add_filter(
			'manage_mmm_meal_plan_posts_columns',
			array( $this, 'mealplan_columns_callback' )
		);
		add_action(
			'manage_mmm_meal_plan_posts_custom_column',
			array( $this, 'mealplan_custom_column_callback' ),
			10,
			2
		);
		add_action(
			'pre_get_posts',
			array( $this, 'add_mealplan_column_ordering' )
		);

		// Never hooked up until now: the method and its documented behaviour
		// existed, nothing called it, and the "unlisted" checkbox therefore
		// kept recipes out of the browse rows (which filter themselves) while
		// listing them on the archives it names.
		add_action(
			'pre_get_posts',
			array( $this, 'filter_unlisted_from_main_query' )
		);

		// Priority 0: before anything that renders or redirects the recipe.
		add_action( 'template_redirect', array( $this, 'hide_unlisted_recipe' ), 0 );

		add_action( 'wp_head', array( $this, 'output_og_tags' ), 6 );
		add_action( 'wp_head', array( $this, 'output_schema' ), 8 );

		/*
		 * Priority 20: core registers wp_robots at 10 and Yoast feeds its own
		 * directives into the same filter, so this has to run after both to
		 * have the last word. Yoast is the one that matters in practice — the
		 * production site runs it — and it is also why this goes through
		 * wp_robots rather than printing a tag of its own: two meta robots
		 * tags on one page is worse than none.
		 */
		add_filter( 'wp_robots', array( $this, 'filter_robots' ), 20 );

		// Yoast's own filter, for the case where it prints robots outside the
		// core pipeline. Same decision, so the two cannot disagree.
		add_filter( 'wpseo_robots_array', array( $this, 'filter_yoast_robots' ), 20 );

		/*
		 * A noindex page in a sitemap is a contradiction search consoles
		 * report as an error, so what is unlisted leaves both sitemaps too.
		 */
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'filter_sitemap_query_args' ), 10, 2 );
		add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', array( $this, 'filter_yoast_sitemap_exclusions' ) );

		// Meals are no search entry points either way (canonical to their
		// recipe, else noindex): no sitemap of their own in core or Yoast.
		// Priority 20 on Yoast's: themes answer it at 10 without passing on
		// the value they were given (Astra does).
		add_filter( 'wp_sitemaps_post_types', array( $this, 'filter_sitemap_post_types' ) );
		add_filter( 'wpseo_sitemap_exclude_post_type', array( $this, 'filter_yoast_sitemap_post_type' ), 20, 2 );

		// A meal names its recipe as the original (meal_canonical_url()):
		// core's rel=canonical and Yoast's, which replaces it.
		add_filter( 'get_canonical_url', array( $this, 'filter_meal_canonical' ), 20, 2 );
		add_filter( 'wpseo_canonical', array( $this, 'filter_meal_canonical' ), 20 );

		add_filter( 'parent_file', array( $this, 'highlight_meal_parent_menu' ) );
	}

	/**
	 * Keeps Meal Plans lit while a meal is being edited.
	 *
	 * The meal has no menu entry of its own any more, so without this the
	 * whole menu goes dark on its screen and the one route in — the plan's
	 * Meals box — is nowhere on the page. Meal Plans is where that screen was
	 * reached from and where closing it should lead back to.
	 *
	 * @param string $parent_file The menu item slug core picked.
	 * @return string
	 */
	public function highlight_meal_parent_menu( $parent_file ) {

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && 'mmm_meal' === $screen->post_type ) {
			return 'edit.php?post_type=mmm_meal_plan';
		}

		return $parent_file;
	}

	/**
	 * Register recipe post type
	 *
	 * @return void
	 */
	public function register_recipe_post_type(): void {

		$recipe_labels = array(
			'name'                  => _x(
				'Recipes',
				'Post type general name',
				'mixmymeals'
			),
			'singular_name'         => _x(
				'Recipe',
				'Post type singular name',
				'mixmymeals'
			),
			'menu_name'             => _x(
				'Recipes',
				'Admin Menu text',
				'mixmymeals'
			),
			'name_admin_bar'        => _x(
				'Recipe',
				'Add New on Toolbar',
				'mixmymeals'
			),
			'add_new'               => __( 'Add New', 'mixmymeals' ),
			'add_new_item'          => __( 'Add New Recipe', 'mixmymeals' ),
			'new_item'              => __( 'New Recipe', 'mixmymeals' ),
			'edit_item'             => __( 'Edit Recipe', 'mixmymeals' ),
			'view_item'             => __( 'View Recipe', 'mixmymeals' ),
			// „Alle Rezepte“, nicht „Rezepte“: der erste Unterpunkt wiederholte
			// den Menünamen direkt darüber, und neben „Küchengeräte“ und
			// „Autoren“ las er sich wie ein weiterer Teilbereich statt wie
			// die Liste selbst. Zutaten und Essenspläne ebenso.
			'all_items'             => __( 'All Recipes', 'mixmymeals' ),
			'search_items'          => __( 'Search Recipes', 'mixmymeals' ),
			'parent_item_colon'     => __( 'Parent Recipes:', 'mixmymeals' ),
			'not_found'             => __( 'No recipes found.', 'mixmymeals' ),
			'not_found_in_trash'    => __(
				'No recipes found in Trash.',
				'mixmymeals'
			),
			'featured_image'        => _x(
				'Recipe Cover Image',
				'Overrides the “Featured Image” phrase.',
				'mixmymeals'
			),
			'set_featured_image'    => _x(
				'Set recipe image',
				'Overrides the “Set featured image” phrase.',
				'mixmymeals'
			),
			'remove_featured_image' => _x(
				'Remove recipe image',
				'Overrides the “Remove featured image” phrase.',
				'mixmymeals'
			),
			'use_featured_image'    => _x(
				'Use as recipe image',
				'Overrides the “Use as featured image” phrase.',
				'mixmymeals'
			),
			'archives'              => _x(
				'Recipe archives',
				'The post type archive label.',
				'mixmymeals'
			),
			'insert_into_item'      => _x(
				'Insert into recipe',
				'Overrides “Insert into post/page”.',
				'mixmymeals'
			),
			'uploaded_to_this_item' => _x(
				'Uploaded to this recipe',
				'Overrides “Uploaded to this post/page”.',
				'mixmymeals'
			),
			'filter_items_list'     => _x(
				'Filter recipes list',
				'Screen reader text.',
				'mixmymeals'
			),
			'items_list_navigation' => _x(
				'Recipes list navigation',
				'Screen reader text.',
				'mixmymeals'
			),
			'items_list'            => _x(
				'Recipes list',
				'Screen reader text.',
				'mixmymeals'
			),
		);

		$recipe_args = array(
			'labels'              => $recipe_labels,
			/*
			 * No description on purpose. WordPress hands this to
			 * get_the_archive_description(), so a placeholder here is printed
			 * on the public archive — "Recipe Description" was appearing under
			 * the heading as "Rezeptbeschreibung". The archive text editors
			 * actually maintain is the all_recipes_description setting.
			 */
			'description'         => '',
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_nav_menus'   => true,
			'query_var'           => true,
			'can_export'          => false,
			'rewrite'             => array(
				'slug'       => get_option( 'mixmymeals_recipe_slug' ),
				'with_front' => false,
				'feeds'      => false,
				'pages'      => true,
			),
			'capability_type'     => 'post',
			'has_archive'         => true,
			'hierarchical'        => false,
			'show_in_rest'        => true,  // Important for loading Gutenberg which prevents issues with dropping recipe steps on saving without title.
			'supports'            => array( 'title', 'editor', 'thumbnail', 'excerpt', 'comments' ),

			/*
			 * 30, 31, 32 und 33 — Rezepte, Zutaten, Essenspläne, MixMyMeals.
			 * Rezepte und Zutaten standen beide auf 30 und haben einander aus
			 * dem Platz gedrängt; welche oben landete, entschied die
			 * Registrierungsreihenfolge. Der Bereich hinter Kommentare (25)
			 * und vor dem Trenner (59) ist im Kern frei.
			 */
			'menu_position'       => 30,
			'menu_icon'           => 'dashicons-clipboard',
		);

		register_post_type( 'mmm_recipe', $recipe_args );
	}

	/**
	 * Register ingredient post type
	 *
	 * @return void
	 */
	public function register_ingredient_post_type(): void {

		$ingredient_labels = array(
			'name'                  => _x(
				'Ingredients',
				'Post type general name',
				'mixmymeals'
			),
			'singular_name'         => _x(
				'Ingredient',
				'Post type singular name',
				'mixmymeals'
			),
			'menu_name'             => _x(
				'Ingredients',
				'Admin Menu text',
				'mixmymeals'
			),
			'name_admin_bar'        => _x(
				'Ingredient',
				'Add New on Toolbar',
				'mixmymeals'
			),
			'add_new'               => __( 'Add New', 'mixmymeals' ),
			'add_new_item'          => __( 'Add New Ingredient', 'mixmymeals' ),
			'new_item'              => __( 'New Ingredient', 'mixmymeals' ),
			'edit_item'             => __( 'Edit Ingredient', 'mixmymeals' ),
			'view_item'             => __( 'View Ingredient', 'mixmymeals' ),
			'all_items'             => __( 'All Ingredients', 'mixmymeals' ),
			'search_items'          => __( 'Search Ingredients', 'mixmymeals' ),
			'parent_item_colon'     => __(
				'Parent Ingredients:',
				'mixmymeals'
			),
			'not_found'             => __(
				'No ingredients found.',
				'mixmymeals'
			),
			'not_found_in_trash'    => __(
				'No ingredients found in Trash.',
				'mixmymeals'
			),
			'featured_image'        => __( 'Ingredient Image', 'mixmymeals' ),
			'set_featured_image'    => __(
				'Set ingredient image',
				'mixmymeals'
			),
			'remove_featured_image' => __(
				'Remove ingredient image',
				'mixmymeals'
			),
			'use_featured_image'    => __(
				'Use as ingredient image',
				'mixmymeals'
			),
			'archives'              => __(
				'Ingredient archives',
				'mixmymeals'
			),
			'insert_into_item'      => __(
				'Insert into ingredient',
				'mixmymeals'
			),
			'uploaded_to_this_item' => __(
				'Uploaded to this ingredient',
				'mixmymeals'
			),
			'filter_items_list'     => __(
				'Filter ingredients list',
				'mixmymeals'
			),
			'items_list_navigation' => __(
				'Ingredients list navigation',
				'mixmymeals'
			),
			'items_list'            => __( 'Ingredients list', 'mixmymeals' ),
		);

		$ingredient_args = array(
			'labels'              => $ingredient_labels,
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_nav_menus'   => true,
			'query_var'           => true,
			'can_export'          => false,
			'rewrite'             => array(
				'slug'       => get_option( 'mixmymeals_ingredient_slug', 'ingredients' ),
				'with_front' => false,
				'feeds'      => false,
			),
			'capability_type'     => 'post',
			'has_archive'         => true,
			'hierarchical'        => false,
			'show_in_rest'        => true,
			'supports'            => array( 'title', 'editor' ),
			'menu_position'       => 31,
			'menu_icon'           => 'dashicons-carrot',
		);

		register_post_type( 'mmm_ingredient', $ingredient_args );
	}

	/**
	 * Register meal plan post type (for calendar/week plans)
	 */
	public function register_meal_plan_post_type(): void {
		$labels = array(
			'name'          => __( 'Meal Plans', 'mixmymeals' ),
			'singular_name' => __( 'Meal Plan', 'mixmymeals' ),
			'add_new_item'  => __( 'Add New Meal Plan', 'mixmymeals' ),
			'edit_item'     => __( 'Edit Meal Plan', 'mixmymeals' ),
			'view_item'     => __( 'View Meal Plan', 'mixmymeals' ),
			'all_items'     => __( 'All Meal Plans', 'mixmymeals' ),
		);

		$args = array(
			'labels'        => $labels,
			'public'        => true,
			'show_ui'       => true,
			'show_in_menu'  => true,
			'show_in_rest'  => true,
			'menu_position' => 32,
			'menu_icon'     => 'dashicons-calendar-alt',
			'supports'      => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
			'has_archive'   => true,
			'hierarchical'  => false,
			'rewrite'       => array(
				'slug'       => get_option( 'mixmymeals_meal_plan_slug' ),
				'with_front' => false,
				'feeds'      => false,
				'pages'      => true,
			),
		);

		register_post_type( 'mmm_meal_plan', $args );
	}

	/**
	 * Register meal post type (represents a single meal belonging to a plan)
	 */
	public function register_meal_post_type(): void {
		$labels = array(
			'name'          => __( 'Meals', 'mixmymeals' ),
			'singular_name' => __( 'Meal', 'mixmymeals' ),
			'add_new_item'  => __( 'Add New Meal', 'mixmymeals' ),
			'edit_item'     => __( 'Edit Meal', 'mixmymeals' ),
			'view_item'     => __( 'View Meal', 'mixmymeals' ),
			'all_items'     => __( 'Meals', 'mixmymeals' ),
		);

		$args = array(
			'labels'              => $labels,
			'public'              => true,

			/*
			 * No entry in the admin menu, but the screen stays: meals are
			 * planned in the plan's own Meals box, so a list of every meal of
			 * every plan is a list nobody starts from — it sorts by nothing
			 * that matters and each row means nothing without its plan. The
			 * edit screen is still reachable, because the box links each row
			 * to it for what the table leaves out (note, status, title), so
			 * show_ui has to stay true. show_in_admin_bar follows
			 * show_in_menu, so "+ New → Meal" goes with it.
			 */
			'show_ui'             => true,
			'show_in_menu'        => false,

			'show_in_rest'        => true,
			'supports'            => array( 'title' ),
			'has_archive'         => false,

			/*
			 * Public, but no search result of its own: a meal is a planning of
			 * a recipe and shows that recipe's dish, once per planning. The
			 * permalink has to work, because every meal card on a plan links
			 * to it — being findable on its own is a different question, and
			 * the answer is the same one NOINDEX_POST_TYPES gives external
			 * crawlers.
			 *
			 * Reaches only the site's own search (and WP_Query's post_type
			 * 'any', which nothing here uses); the core sitemap selects on
			 * 'public' and is unaffected, which is why the robots filters
			 * exist beside this.
			 */
			'exclude_from_search' => true,

			'hierarchical'        => false,
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
			'rewrite'             => array(
				'slug'       => get_option( 'mixmymeals_meal_slug' ),
				'with_front' => false,
				'feeds'      => false,
				'pages'      => false,
			),
		);

		register_post_type( 'mmm_meal', $args );
	}

	/**
	 * Register ingredient amount post type (child of ingredient)
	 */
	public function register_ingredient_amount_post_type(): void {
		$labels = array(
			'name'          => __( 'Ingredient Amounts', 'mixmymeals' ),
			'singular_name' => __( 'Ingredient Amount', 'mixmymeals' ),
			'add_new_item'  => __( 'Add New Amount', 'mixmymeals' ),
			'edit_item'     => __( 'Edit Amount', 'mixmymeals' ),
			'all_items'     => __( 'Ingredient Amounts', 'mixmymeals' ),
		);

		$args = array(
			'labels'              => $labels,
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_nav_menus'   => false,
			'show_in_admin_bar'   => false,
			'show_in_rest'        => true,
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
			'supports'            => array( 'title' ),
			/*
			 * Hierarchical set to true to make post_parent available in REST API so that AI can work with it.
			 */
			'hierarchical'        => true,
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,
		);

		register_post_type( 'mmm_ingr_unit', $args );
	}

	/**
	 * Registers the hidden post type "Product": a concrete, branded article an
	 * ingredient can be bought as.
	 *
	 * An ingredient is the abstraction — "yoghurt", with values good enough to
	 * plan with. A product is one specific yoghurt on one specific shelf. Both
	 * are needed because the difference is sometimes noise (red cabbage: 25
	 * against 41 kcal, swamped by cooking losses and portion size) and
	 * sometimes the whole story (yoghurt at 0.1% or 10% fat).
	 *
	 * Child of the ingredient via post_parent, like mmm_ingr_unit, and hidden
	 * for the same reason: it is a detail of its parent, not a page.
	 *
	 * @return void
	 */
	public function register_product_post_type(): void {

		$labels = array(
			'name'          => __( 'Products', 'mixmymeals' ),
			'singular_name' => __( 'Product', 'mixmymeals' ),
			'add_new_item'  => __( 'Add New Product', 'mixmymeals' ),
			'edit_item'     => __( 'Edit Product', 'mixmymeals' ),
			'all_items'     => __( 'Products', 'mixmymeals' ),
		);

		$args = array(
			'labels'              => $labels,
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_nav_menus'   => false,
			'show_in_admin_bar'   => false,
			'show_in_rest'        => true,
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
			'supports'            => array( 'title' ),
			// Hierarchical so post_parent travels over REST, as for units.
			'hierarchical'        => true,
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,
		);

		register_post_type( Mixmymeals_Product::POST_TYPE, $args );
	}

	/**
	 * Register equipment post type
	 */
	/** Option guarding the one-off flush that gives equipment its URLs back. */
	const EQUIPMENT_RULES_OPTION  = 'mixmymeals_equipment_rules_version';
	const EQUIPMENT_RULES_VERSION = '1';

	/**
	 * Flushes the rewrite rules once, after equipment became reachable again.
	 *
	 * An install that has been running carries rules written while the post
	 * type had none, so deploying the registration alone changes nothing — the
	 * pages keep answering 404 until somebody happens to open Settings →
	 * Permalinks. This raises the plugin's existing flag instead, which
	 * maybe_flush_rewrite_rules() consumes at init:99, after every post type
	 * has registered.
	 *
	 * Hooked on init between the two: the registrations run at 10 and the
	 * flush at 99, so asking here means the rules are right within the same
	 * request rather than the next one.
	 *
	 * @return void
	 */
	public static function maybe_flush_equipment_rules(): void {

		if ( get_option( self::EQUIPMENT_RULES_OPTION ) === self::EQUIPMENT_RULES_VERSION ) {
			return;
		}

		update_option( 'mixmymeals_flush_needed', 1 );
		update_option( self::EQUIPMENT_RULES_OPTION, self::EQUIPMENT_RULES_VERSION );
	}

	public function register_equipment_post_type(): void {

		$labels = array(
			'name'          => __( 'Equipment', 'mixmymeals' ),
			'singular_name' => __( 'Equipment', 'mixmymeals' ),
			'add_new_item'  => __( 'Add New Piece Of Equipment', 'mixmymeals' ),
			'edit_item'     => __( 'Edit Piece Of Equipment', 'mixmymeals' ),
			'menu_name'     => __( 'Equipment', 'mixmymeals' ),
			'all_items'     => __( 'All Equipment', 'mixmymeals' ),
			'add_new'       => __( 'New Piece Of Equipment', 'mixmymeals' ),
		);

		/*
		 * Equipment has public pages, like ingredients. It had them switched
		 * off — publicly_queryable, rewrite and query_var were all false — for
		 * long enough that every "Required equipment" link on a recipe pointed
		 * at a 404, and the archive with it. Everything else for those pages
		 * had been there the whole time: both templates in the child theme,
		 * the hero, index and affiliate shortcodes, the archive description
		 * setting, and the slug option whose flush hooks fired for a slug
		 * nothing read.
		 *
		 * Note that `public => true` alone never made them reachable: it is
		 * only the default the three flags below override, and each of them
		 * said no.
		 */
		$args = array(
			'labels'              => $labels,
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => false,
			'show_ui'             => true,

			/*
			 * Ein eigener Hauptpunkt wie Zutaten (4.21.0). Bis dahin hingen
			 * die Geräte unter Rezepte, wo Liste und Kategorien zwischen den
			 * Rezeptpunkten kaum zu finden waren und die Kategorien einen
			 * Eintrag von Hand brauchten. Position 34 ist die freie zwischen
			 * dem Social-Add-on (33) und den Einstellungen (35).
			 */
			'show_in_menu'        => true,
			'menu_position'       => 34,
			'show_in_nav_menus'   => true,
			'show_in_admin_bar'   => false,
			'show_in_rest'        => true,
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
			'supports'            => array( 'title', 'editor', 'thumbnail' ),
			'hierarchical'        => false,
			'has_archive'         => true,
			'rewrite'             => array(
				// Same default as the settings field, or the two would
				// disagree about where these pages live.
				'slug'       => get_option( 'mixmymeals_equipment_slug', 'equipment' ),
				'with_front' => false,
				'feeds'      => false,
			),
			'query_var'           => true,
			'menu_icon'           => 'dashicons-hammer',
		);

		register_post_type( 'mmm_equipment', $args );
	}

	/**
	 * Adds nutrition-per-100g columns to the ingredient list table.
	 *
	 * @param array $columns Existing column definitions.
	 * @return array
	 */
	public function ingredients_columns_callback( array $columns ): array {

		$new = array();

		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;

			if ( $key === 'title' ) {
				$new['kcal_100']    = 'kcal / 100g';
				$new['fat_100']     = 'Fat (g)';
				$new['carbs_100']   = 'Carbs (g)';
				$new['protein_100'] = 'Protein (g)';
				$new['sugar_100']   = 'Sugar (g)';
				$new['fiber_100']   = 'Fiber (g)';
				$new['salt_100']    = 'Salt (g)';
			}
		}

		return $new;
	}

	/**
	 * Renders the content for a custom ingredient list table column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Ingredient post ID.
	 * @return void
	 */
	public function ingredient_custom_column_callback( string $column, int $post_id ): void {

		$ingredient = new Mixmymeals_Ingredient( $post_id );
		$nutri      = $ingredient->get_nutrition();

		switch ( $column ) {

			case 'kcal_100':
				echo esc_html( $nutri['calories_100'] ?? '-' );
				break;

			case 'fat_100':
				echo esc_html( $nutri['fat'] ?? '-' );
				break;

			case 'carbs_100':
				echo esc_html( $nutri['carbs'] ?? '-' );
				break;

			case 'protein_100':
				echo esc_html( $nutri['protein'] ?? '-' );
				break;

			case 'sugar_100':
				echo esc_html( $nutri['sugar'] ?? '-' );
				break;

			case 'fiber_100':
				echo esc_html( $nutri['fiber'] ?? '-' );
				break;

			case 'salt_100':
				echo esc_html( $nutri['salt'] ?? '-' );
				break;
		}
	}


	/**
	 * Adds a recipe-count column to the equipment list table. The category
	 * column comes from the taxonomy itself (show_admin_column).
	 *
	 * @param array $columns Existing column definitions.
	 * @return array
	 */
	public function equipment_columns_callback( array $columns ): array {

		$new = array();

		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;

			if ( 'title' === $key ) {
				$new['mmm_recipes'] = __( 'Recipes', 'mixmymeals' );
			}
		}

		return $new;
	}

	/**
	 * Renders the content for a custom equipment list table column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Equipment post ID.
	 * @return void
	 */
	public function equipment_custom_column_callback( string $column, int $post_id ): void {

		if ( 'mmm_recipes' !== $column ) {
			return;
		}

		$equipment = new Mixmymeals_Equipment( $post_id );
		$count     = $equipment->count_recipes();

		if ( 0 === $count ) {
			echo '—';
			return;
		}

		echo esc_html( number_format_i18n( $count ) );
	}

	/**
	 * Adds cost, nutrition and the unlisted flag to the recipe list table.
	 *
	 * Nutrition is one column: the figures per serving and per 100 g and the
	 * note on how much of the dish they describe belong together — six
	 * narrow columns left the title squeezed into a strip, and the coverage
	 * note stood apart from the figures it qualifies. No servings column:
	 * the number says nothing about the recipe a reader is looking for.
	 *
	 * @param array $columns Existing column definitions.
	 * @return array
	 */
	public function recipe_columns_callback( array $columns ): array {

		$new = array();

		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;

			if ( 'title' === $key ) {
				$new['cost_serv'] = sprintf( __( 'Cost / Serving', 'mixmymeals' ) . ' (%s)', esc_html( get_option( 'mixmymeals_currency', '€' ) ) );
				$new['nutrition'] = __( 'Nutrition', 'mixmymeals' );
				$new['unlisted']  = __( 'Hidden', 'mixmymeals' );
				$new['mmm_image'] = __( 'Image', 'mixmymeals' );
			}
		}

		return $new;
	}


	/**
	 * Renders the content for a custom recipe list table column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Recipe post ID.
	 * @return void
	 */
	public function recipe_custom_column_callback( string $column, int $post_id ): void {

		switch ( $column ) {

			case 'cost_serv':
				$cost = ( new Mixmymeals_Recipe( $post_id ) )->calculate_cost_per_serving();

				echo $cost > 0
					? esc_html( number_format_i18n( $cost, 2 ) )
					: '–';
				break;

			case 'nutrition':
				$this->render_recipe_nutrition_cell( new Mixmymeals_Recipe( $post_id ) );
				break;

			case 'unlisted':
				if ( self::is_unlisted( $post_id ) ) {
					echo '<span aria-hidden="true">✓</span><span class="screen-reader-text">'
						. esc_html__( 'Hidden from listings', 'mixmymeals' )
						. '</span>';
				}
				break;

			case 'mmm_image':
				if ( has_post_thumbnail( $post_id ) ) {
					echo get_the_post_thumbnail( $post_id, array( 40, 40 ), array( 'style' => 'width:40px;height:40px;object-fit:cover;' ) );
				} else {
					echo '<strong style="color:#b32d2e;">' . esc_html__( 'No image', 'mixmymeals' ) . '</strong>';
				}
				break;
		}
	}

	/**
	 * Warns in the block editor while a recipe has no featured image, and
	 * takes the warning away as soon as one is set. Inline, so there is no
	 * second script file to keep in step with a minified copy.
	 *
	 * @return void
	 */
	public function enqueue_recipe_image_notice(): void {

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || 'mmm_recipe' !== $screen->post_type ) {
			return;
		}

		wp_register_script( 'mmm-recipe-image-notice', false, array( 'wp-data', 'wp-notices', 'wp-editor' ), Mixmymeals::instance()->_version, true );
		wp_enqueue_script( 'mmm-recipe-image-notice' );

		$message = __( 'This recipe has no featured image. Without one, Google does not show it as a recipe result with a photo.', 'mixmymeals' );

		wp_add_inline_script(
			'mmm-recipe-image-notice',
			'( function ( data ) {'
			. 'var id = "mmm-recipe-no-image", msg = ' . wp_json_encode( $message ) . ', shown = null;'
			. 'data.subscribe( function () {'
			. 'var editor = data.select( "core/editor" ); if ( ! editor || ! editor.getCurrentPostId() ) { return; }'
			. 'var missing = ! editor.getEditedPostAttribute( "featured_media" );'
			. 'if ( missing === shown ) { return; } shown = missing;'
			. 'var notices = data.dispatch( "core/notices" );'
			. 'if ( missing ) { notices.createWarningNotice( msg, { id: id, isDismissible: true } ); } else { notices.removeNotice( id ); }'
			. '} );'
			. '} )( window.wp.data );'
		);
	}

	/**
	 * The recipe list's nutrition cell: energy per serving, the main figures
	 * per 100 g, and — only where it is not — that the figures do not
	 * describe the whole dish.
	 *
	 * A recipe without any weighed ingredient prints a dash: there is
	 * nothing to sum, which is not the same as a sum of zero.
	 *
	 * @param Mixmymeals_Recipe $recipe The recipe of the row.
	 * @return void
	 */
	private function render_recipe_nutrition_cell( Mixmymeals_Recipe $recipe ): void {

		$coverage = $recipe->nutrition_coverage();

		if ( $coverage['weight'] <= 0 ) {
			echo '–';
			return;
		}

		$serving = $recipe->calculate_nutrition_per_serving();
		$per_100 = $recipe->calculate_nutrition_per_100g();

		printf(
			'<strong>%1$s</strong> %2$s',
			esc_html( Mixmymeals_Meal_Plan::format_nutrition_value( 'calories', (float) ( $serving['calories'] ?? 0 ) ) ),
			esc_html__( 'per serving', 'mixmymeals' )
		);

		$parts = array( Mixmymeals_Meal_Plan::format_nutrition_value( 'calories', (float) ( $per_100['calories'] ?? 0 ) ) );

		foreach ( array( 'protein', 'carbs', 'fat' ) as $key ) {
			$parts[] = Mixmymeals_Ingredient::nutrition_label( $key ) . ' '
				. Mixmymeals_Meal_Plan::format_nutrition_value( $key, (float) ( $per_100[ $key ] ?? 0 ) );
		}

		printf(
			'<br /><span class="mmm-recipe-list__per-100">%1$s: %2$s</span>',
			esc_html__( 'per 100 g', 'mixmymeals' ),
			esc_html( implode( ' · ', $parts ) )
		);

		if ( ! $coverage['complete'] ) {
			echo '<br /><span class="mmm-recipe-list__coverage">';
			$this->render_recipe_nutrition_coverage( $coverage );
			echo '</span>';
		}
	}


	/**
	 * Enables numeric ordering for custom recipe list table columns.
	 *
	 * @param WP_Query $query Current admin query.
	 * @return void
	 */
	public function add_recipe_column_ordering( WP_Query $query ): void {

		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( $query->get( 'orderby' ) === 'kcal_serv' ) {
			$query->set( 'meta_key', '_mixmymeals_kcal_serving' );
			$query->set( 'orderby', 'meta_value_num' );
		}

		if ( $query->get( 'orderby' ) === 'kcal_100' ) {
			$query->set( 'meta_key', '_mixmymeals_kcal_100' );
			$query->set( 'orderby', 'meta_value_num' );
		}
	}

	/**
	 * Adds days and meal-count columns to the meal plan list table.
	 *
	 * @param array $columns Existing column definitions.
	 * @return array
	 */
	public function mealplan_columns_callback( array $columns ): array {

		$new = array();

		foreach ( $columns as $key => $label ) {

			$new[ $key ] = $label;

			if ( $key === 'title' ) {
				$new['days']        = __( 'Days', 'mixmymeals' );
				$new['meals_count'] = __( 'Meals', 'mixmymeals' );
			}
		}

		return $new;
	}

	/**
	 * Renders the content for a custom meal plan list table column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Meal plan post ID.
	 * @return void
	 */
	public function mealplan_custom_column_callback( string $column, int $post_id ): void {

		$meal_plan_obj = new Mixmymeals_Meal_Plan( $post_id );

		$days  = absint( $meal_plan_obj->count_days() );
		$meals = absint( $meal_plan_obj->count_meals() );

		switch ( $column ) {

			case 'days':
				echo esc_html( $days ?: '-' );
				break;

			case 'meals_count':
				echo esc_html( $meals ?: '-' );
				break;
		}
	}

	/**
	 * Enables numeric ordering for custom meal plan list table columns.
	 *
	 * @param WP_Query $query Current admin query.
	 * @return void
	 */
	public function add_mealplan_column_ordering( WP_Query $query ): void {

		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$orderby = $query->get( 'orderby' );

		if ( $orderby === 'days' ) {
			$query->set( 'meta_key', '_mmm_plan_days' );
			$query->set( 'orderby', 'meta_value_num' );
		}

		if ( $orderby === 'meals_count' ) {
			$query->set( 'meta_key', '_mmm_plan_meals_count' );
			$query->set( 'orderby', 'meta_value_num' );
		}
	}

	/**
	 * How much of a recipe the nutrition figures beside it describe.
	 *
	 * The column exists because the sum cannot say it: a missing value counts
	 * as 0 in Mixmymeals_Recipe::_calculate_total_nutrition(), so a recipe
	 * holding an ingredient nobody has filled in prints a figure that looks
	 * finished and is too low. Either the editor sees that here, or nowhere.
	 *
	 * Printed only for an incomplete one (render_recipe_nutrition_cell()):
	 * the only thing worth noticing is the rows that are not complete. Gaps up to
	 * Mixmymeals_Recipe::NUTRITION_TOLERANCE count as complete — see the note
	 * there on why a gram of oregano must not raise a flag.
	 *
	 * The figure named is the **worst of the seven**, not an average over
	 * them: "80 %" beside a table whose fibre row is built from half the dish
	 * would be a promise the table does not keep, and fibre is the row that is
	 * missing in practice. Which ingredients are short of what goes in the
	 * title attribute, because that is what it takes to act, and a list table
	 * column has no room for it.
	 *
	 * @param array $coverage Mixmymeals_Recipe::nutrition_coverage() of the row.
	 * @return void
	 */
	private function render_recipe_nutrition_coverage( array $coverage ): void {

		$lines = array();

		foreach ( array_slice( $coverage['missing'], 0, 8 ) as $row ) {

			$lines[] = sprintf(
				'%1$s (%2$s)',
				$row['name'],
				implode(
					', ',
					array_map(
						array( 'Mixmymeals_Ingredient', 'nutrition_label' ),
						$row['keys']
					)
				)
			);
		}

		if ( count( $coverage['missing'] ) > count( $lines ) ) {
			$lines[] = '…';
		}

		printf(
			'<span title="%1$s">%2$s</span>',
			esc_attr( implode( ' · ', $lines ) ),
			esc_html(
				sprintf(
					/* translators: 1: name of a nutrition figure, e.g. "Fibre", 2: share of the dish weight that figure is built from. */
					__( '%1$s: %2$d %% of the weight', 'mixmymeals' ),
					Mixmymeals_Ingredient::nutrition_label( $coverage['worst'] ),
					(int) round( $coverage['share'] * 100 )
				)
			)
		);
	}

	/**
	 * The query argument that narrows the ingredient list to the backlog.
	 *
	 * @var string
	 */
	const NUTRITION_VIEW_VAR = 'mmm_nutrition';

	/**
	 * Adds "No nutrition data" to the links above the ingredient list.
	 *
	 * A view of the existing list, not a screen of its own: the backlog is
	 * worked through by opening these rows, and a separate page would arrive
	 * without the search box, the category filter, the sorting and the nutrition
	 * columns that are already there — and would need a menu entry, which
	 * SUBMENU_ORDER would then have to carry for a list that is empty once the
	 * work is done.
	 *
	 * Carries its count, because that is the number that says whether this is
	 * an afternoon or a fortnight.
	 *
	 * @param array<string,string> $views The links core assembled.
	 * @return array<string,string>
	 */
	public function add_ingredient_nutrition_view( $views ) {

		$missing = Mixmymeals_Ingredient::ids_without_nutrition();
		$count   = count( $missing );

		if ( ! $count ) {
			return $views;
		}

		$url = add_query_arg(
			array(
				'post_type'              => 'mmm_ingredient',
				self::NUTRITION_VIEW_VAR => 'missing',
			),
			admin_url( 'edit.php' )
		);

		// No nonce: selecting a view changes nothing, and a nonce would make
		// the link unbookmarkable and expire it — the same reasoning the
		// settings tab row follows.
		$views['mmm_nutrition_missing'] = sprintf(
			'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
			esc_url( $url ),
			$this->nutrition_view_is_active() ? ' class="current" aria-current="page"' : '',
			esc_html__( 'No nutrition data', 'mixmymeals' ),
			esc_html( number_format_i18n( $count ) )
		);

		return $views;
	}

	/**
	 * Whether the ingredient list is currently showing that view.
	 *
	 * @return bool
	 */
	private function nutrition_view_is_active(): bool {

		return isset( $_GET[ self::NUTRITION_VIEW_VAR ] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter, see add_ingredient_nutrition_view().
			&& 'missing' === sanitize_key( wp_unslash( $_GET[ self::NUTRITION_VIEW_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same.
	}

	/**
	 * Narrows the ingredient list to the ingredients without nutrition data.
	 *
	 * By ID rather than by meta_query: the rule is "no value above zero in any
	 * of the seven fields, and none supplied by a reference product either",
	 * and that is not a clause — it is Mixmymeals_Ingredient::has_nutrition(),
	 * which is also what the gate on the edit screen and `/audit` ask. A
	 * meta_query spelling of a near-enough version of it would be a second
	 * rule, and the two would answer differently the day either changed.
	 *
	 * @param WP_Query $query Current admin query.
	 * @return void
	 */
	public function filter_ingredients_without_nutrition( WP_Query $query ): void {

		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'mmm_ingredient' !== $query->get( 'post_type' ) ) {
			return;
		}

		if ( ! $this->nutrition_view_is_active() ) {
			return;
		}

		$ids = Mixmymeals_Ingredient::ids_without_nutrition();

		// An empty post__in is ignored by WP_Query, which would show the whole
		// list under a heading promising the opposite.
		$query->set( 'post__in', $ids ? $ids : array( 0 ) );
	}

	/**
	 * Renders a category filter dropdown above the ingredient list table.
	 *
	 * @return void
	 */
	public function filter_ingredients_by_category(): void {
		global $typenow;

		if ( $typenow === 'mmm_ingredient' ) {
			$taxonomy = 'mmm_ingredient_category';

			wp_nonce_field(
				'mmm_filter_ingredients_action',
				'mmm_filter_ingredients_nonce'
			);

			$selected = '';
			if ( isset( $_GET['mmm_filter_ingredients_nonce'], $_GET[ $taxonomy ] ) ) {
				$nonce = sanitize_text_field( wp_unslash( $_GET['mmm_filter_ingredients_nonce'] ) );
				if ( wp_verify_nonce(
					$nonce,
					'mmm_filter_ingredients_action'
				) ) {
					$selected = sanitize_text_field( wp_unslash( $_GET[ $taxonomy ] ) );
				}
			}

			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			);

			echo '<select name="' . esc_attr( $taxonomy ) . '">';
			echo '<option value="">' . esc_html__(
				'All Categories',
				'mixmymeals'
			) . '</option>';
			echo '<option value="0"' . selected( $selected, '0', false ) . '>'
				. esc_html__( 'No Category', 'mixmymeals' ) . '</option>';

			if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					echo '<option value="' . esc_attr( $term->term_id ) . '" '
						. selected( $selected, $term->term_id, false ) . '>'
						. esc_html( $term->name ) . '</option>';
				}
			}

			echo '</select>';
		}
	}


	/**
	 * Modifies the ingredient list table query to filter by the selected category.
	 *
	 * @param WP_Query $query Current admin query.
	 * @return void
	 */
	public function filter_ingredient_query_by_category( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( $query->get( 'post_type' ) !== 'mmm_ingredient' ) {
			return;
		}

		$category = '';

		if ( isset( $_GET['mmm_filter_ingredients_nonce'], $_GET['mmm_ingredient_category'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_GET['mmm_filter_ingredients_nonce'] ) );
			if ( wp_verify_nonce( $nonce, 'mmm_filter_ingredients_action' ) ) {
				$category = sanitize_text_field( wp_unslash( $_GET['mmm_ingredient_category'] ) );
			}
		}

		if ( $category === '0' ) {
			$query->set(
				'tax_query',
				array(
					array(
						'taxonomy' => 'mmm_ingredient_category',
						'operator' => 'NOT EXISTS',
					),
				)
			);
		} elseif ( $category ) {
			$query->set(
				'tax_query',
				array(
					array(
						'taxonomy' => 'mmm_ingredient_category',
						'field'    => 'term_id',
						'terms'    => $category,
					),
				)
			);
		}
	}
	/*
	---------------------------------------------------------------------
	 * Head output: structured data and social meta tags
	 *
	 * The structures themselves are built by the post types that own them
	 * (Mixmymeals_Recipe::get_schema(), Mixmymeals_Meal_Plan::get_schema());
	 * printing them is a per-post-type frontend concern and lives here.
	 * ------------------------------------------------------------------ */

	/**
	 * Whether the current view must be kept out of the search index.
	 *
	 * The single place that decides it, asked by both robots filters — two
	 * channels answering one question separately is how they come to disagree.
	 *
	 * @return bool
	 */
	public static function is_noindex_view(): bool {
		/*
		 * A plan under ?mmm_persons_to_add is one reader's shopping question: the same
		 * plan with other amounts, at as many addresses as there are
		 * numbers. Any value counts, valid or not — the page exists either
		 * way. No canonical: the plan page is the one indexed, and `follow`
		 * leads there. The same for ?mmm_eater, the figures of one of the
		 * plan's people.
		 */
		$noindex = ( is_singular( self::NOINDEX_POST_TYPES ) && '' === self::meal_canonical_url( (int) get_queried_object_id() ) )
			|| ( is_singular() && self::has_password( (int) get_queried_object_id() ) )
			|| ( is_singular( self::UNLISTED_POST_TYPES ) && self::is_unlisted( (int) get_queried_object_id() ) )
			|| ( is_singular( 'mmm_ingredient' ) && Mixmymeals_Ingredient::is_too_thin_to_index( (int) get_queried_object_id() ) )
			|| ( is_singular( 'mmm_meal_plan' ) && ( Mixmymeals_Meal_Plan::has_servings_param() || Mixmymeals_Meal_Plan::has_eater_param() ) )
			|| Mixmymeals_Meal_Plan::has_access_param();

		/**
		 * Allows forcing the noindex on or off for the current view.
		 *
		 * @param bool $noindex Default: true on the singles of
		 *                      NOINDEX_POST_TYPES that have no
		 *                      meal_canonical_url(), on unlisted and
		 *                      password-protected singles, on ingredients
		 *                      with fewer recipes than
		 *                      Mixmymeals_Ingredient::index_min_recipes()
		 *                      and on a plan carrying ?mmm_persons_to_add.
		 */
		return (bool) apply_filters( 'mixmymeals_seo_noindex', $noindex );
	}

	/**
	 * Adds noindex, follow on the singles that are reachable but are not
	 * search entry points. See NOINDEX_POST_TYPES for why.
	 *
	 * Only ever tightens: it never turns somebody else's noindex into an
	 * index, so an SEO plugin's own setting for another post type stands.
	 *
	 * @param array<string,mixed> $robots Directives assembled so far.
	 * @return array<string,mixed>
	 */
	public function filter_robots( array $robots ): array {

		if ( ! self::is_noindex_view() ) {
			return $robots;
		}

		// wp_robots() prints a key whose value is true and drops a false one,
		// so an 'index' left in place would print beside the noindex.
		unset( $robots['index'] );

		$robots['noindex'] = true;
		$robots['follow']  = true;

		return $robots;
	}

	/**
	 * Keeps unlisted recipes and plans, and ingredients too thin to index,
	 * out of the core sitemap.
	 *
	 * @param array  $args      WP_Query arguments of the sitemap page.
	 * @param string $post_type Post type of the sitemap.
	 * @return array
	 */
	public function filter_sitemap_query_args( $args, $post_type ): array {

		$args = is_array( $args ) ? $args : array();

		// Ingredients too thin to index (Mixmymeals_Ingredient::is_too_thin_to_index()).
		if ( 'mmm_ingredient' === $post_type ) {
			$thin = Mixmymeals_Ingredient::thin_ids();

			if ( $thin ) {
				$existing             = isset( $args['post__not_in'] ) ? array_map( 'intval', (array) $args['post__not_in'] ) : array();
				$args['post__not_in'] = array_values( array_unique( array_merge( $existing, $thin ) ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
			}

			return $args;
		}

		if ( ! in_array( $post_type, self::UNLISTED_POST_TYPES, true ) ) {
			return $args;
		}

		return self::exclude_unlisted( $args );
	}

	/**
	 * Keeps unlisted recipes and plans, and ingredients too thin to index,
	 * out of Yoast's sitemap, which reads only its own noindex setting and
	 * not the robots filters above.
	 *
	 * @param int[] $ids Post IDs already excluded.
	 * @return int[]
	 */
	public function filter_yoast_sitemap_exclusions( $ids ): array {

		$ids = is_array( $ids ) ? array_map( 'intval', $ids ) : array();

		$unlisted = get_posts(
			array(
				'post_type'        => self::UNLISTED_POST_TYPES,
				'post_status'      => 'publish',
				'fields'           => 'ids',
				'posts_per_page'   => -1,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'meta_key'         => self::META_UNLISTED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);

		return array_values( array_unique( array_merge( $ids, array_map( 'intval', $unlisted ), Mixmymeals_Ingredient::thin_ids() ) ) );
	}

	/**
	 * The same for Yoast, which states the pair as values rather than as the
	 * presence of a key.
	 *
	 * @param array<string,string> $robots Yoast's directives.
	 * @return array<string,string>
	 */
	public function filter_yoast_robots( $robots ): array {

		$robots = is_array( $robots ) ? $robots : array();

		if ( ! self::is_noindex_view() ) {
			return $robots;
		}

		$robots['index']  = 'noindex';
		$robots['follow'] = 'follow';

		return $robots;
	}

	/**
	 * Names a meal's recipe as its canonical address (meal_canonical_url()).
	 *
	 * Core passes the post (get_canonical_url); Yoast passes its presentation
	 * object (wpseo_canonical), so there the meal is the queried one. A view
	 * that is noindex anyway keeps what it had: the two signals together
	 * contradict each other.
	 *
	 * @param string|false $canonical Address so far.
	 * @param mixed        $post      WP_Post from core; unused otherwise.
	 * @return string|false
	 */
	public function filter_meal_canonical( $canonical, $post = null ) {

		if ( $post instanceof WP_Post ) {
			$meal_id = (int) $post->ID;
		} elseif ( is_singular( 'mmm_meal' ) ) {
			$meal_id = (int) get_queried_object_id();
		} else {
			return $canonical;
		}

		if ( 'mmm_meal' !== get_post_type( $meal_id ) ) {
			return $canonical;
		}

		if ( is_singular( 'mmm_meal' ) && (int) get_queried_object_id() === $meal_id && self::is_noindex_view() ) {
			return $canonical;
		}

		$url = self::meal_canonical_url( $meal_id );

		return '' !== $url ? $url : $canonical;
	}

	/**
	 * Takes meals out of the core sitemap (see NOINDEX_POST_TYPES).
	 *
	 * @param array<string,WP_Post_Type> $post_types Post types in the sitemap.
	 * @return array<string,WP_Post_Type>
	 */
	public function filter_sitemap_post_types( $post_types ): array {

		$post_types = is_array( $post_types ) ? $post_types : array();

		foreach ( self::NOINDEX_POST_TYPES as $post_type ) {
			unset( $post_types[ $post_type ] );
		}

		return $post_types;
	}

	/**
	 * Takes meals out of Yoast's sitemap, which ignores the robots filters
	 * and Yoast's own per-type setting may say otherwise.
	 *
	 * @param bool   $excluded  Excluded so far.
	 * @param string $post_type Post type asked about.
	 * @return bool
	 */
	public function filter_yoast_sitemap_post_type( $excluded, $post_type ): bool {
		return in_array( $post_type, self::NOINDEX_POST_TYPES, true ) ? true : (bool) $excluded;
	}

	/**
	 * Prints the JSON-LD block for the current single view: a full
	 * schema.org/Recipe on recipes, an ItemList of its recipes on meal plans.
	 *
	 * @return void
	 */
	public function output_schema(): void {

		/**
		 * Allows disabling the MixMyMeals structured data output.
		 *
		 * @param bool $enabled Default true.
		 */
		if ( ! apply_filters( 'mixmymeals_seo_schema_enabled', true ) ) {
			return;
		}

		// Structured data is the whole recipe or plan, for a reader who
		// enters no password.
		if ( is_singular() && self::has_password( (int) get_queried_object_id() ) ) {
			return;
		}

		if ( is_singular( 'mmm_recipe' ) ) {
			$schema = ( new Mixmymeals_Recipe( (int) get_queried_object_id() ) )->get_schema();
		} elseif ( is_singular( 'mmm_meal_plan' ) ) {
			$schema = ( new Mixmymeals_Meal_Plan( (int) get_queried_object_id() ) )->get_schema();
		} else {
			return;
		}

		if ( empty( $schema ) ) {
			return;
		}

		echo '<script type="application/ld+json">'
			. wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
			. '</script>' . "\n";
	}

	/**
	 * Prints OG + Twitter meta tags on MixMyMeals singles. Skipped when a
	 * dedicated SEO plugin is active (those handle social tags themselves).
	 *
	 * @return void
	 */
	public function output_og_tags(): void {

		if ( ! is_singular( self::OG_POST_TYPES ) ) {
			return;
		}

		// A dedicated SEO plugin outputs its own social tags — never double up.
		$seo_plugin_active = defined( 'WPSEO_VERSION' )       // Yoast.
			|| defined( 'RANK_MATH_VERSION' )                 // Rank Math.
			|| defined( 'AIOSEO_VERSION' )                    // All in One SEO.
			|| defined( 'SLIM_SEO_VER' );                     // Slim SEO.

		/**
		 * Allows forcing the OG output on or off.
		 *
		 * @param bool $enabled Default: only when no SEO plugin is active.
		 */
		if ( ! apply_filters( 'mixmymeals_seo_og_enabled', ! $seo_plugin_active ) ) {
			return;
		}

		$post_id     = (int) get_queried_object_id();
		$title       = get_the_title( $post_id );
		$description = self::meta_description( $post_id );
		$url         = get_permalink( $post_id );

		printf( '<meta property="og:locale" content="%s" />' . "\n", esc_attr( get_locale() ) );
		printf( '<meta property="og:type" content="article" />' . "\n" );
		printf( '<meta property="og:site_name" content="%s" />' . "\n", esc_attr( get_bloginfo( 'name' ) ) );
		printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( $title ) );
		if ( '' !== $description ) {
			printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( $description ) );
		}
		printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( $url ) );

		$image_id = self::social_image_id( $post_id );
		if ( $image_id ) {
			$src = wp_get_attachment_image_src( $image_id, 'large' );
			if ( $src ) {
				printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $src[0] ) );
				printf( '<meta property="og:image:width" content="%d" />' . "\n", (int) $src[1] );
				printf( '<meta property="og:image:height" content="%d" />' . "\n", (int) $src[2] );
				$alt = (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true );
				if ( '' !== $alt ) {
					printf( '<meta property="og:image:alt" content="%s" />' . "\n", esc_attr( $alt ) );
				}
			}
		}

		printf( '<meta name="twitter:card" content="%s" />' . "\n", $image_id ? 'summary_large_image' : 'summary' );
		printf( '<meta name="twitter:title" content="%s" />' . "\n", esc_attr( $title ) );
		if ( '' !== $description ) {
			printf( '<meta name="twitter:description" content="%s" />' . "\n", esc_attr( $description ) );
		}
	}

	/**
	 * Plain-text description of a post: excerpt first, then trimmed content.
	 * Feeds the OG/Twitter tags and the schema descriptions.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	/**
	 * The storage conditions an ingredient or a dish can be kept under.
	 *
	 * A closed list on purpose, and deliberately **not** a taxonomy. A
	 * taxonomy would let editors invent "Kühlschrank", "kühl", "kalt" and
	 * "Kühlung" side by side, and this is advice about keeping food safe —
	 * four spellings of one condition is worse than none. There is also
	 * nothing to browse here: nobody arrives wanting every recipe that is
	 * stored frozen.
	 *
	 * Defined once and shared, because recipes and ingredients answer the same
	 * question from the same vocabulary even though they store separate
	 * answers. Two copies would drift the day somebody adds a fifth condition.
	 *
	 * @return array<string,string> Value => translated label.
	 */
	public static function storage_types(): array {

		return array(
			'room_temperature' => __( 'Room temperature', 'mixmymeals' ),
			'cool_dry'         => __( 'Cool and dry', 'mixmymeals' ),
			'refrigerated'     => __( 'Refrigerated', 'mixmymeals' ),
			'frozen'           => __( 'Frozen', 'mixmymeals' ),
		);
	}

	/**
	 * The same conditions as a phrase that can stand inside a sentence.
	 *
	 * A second list rather than a clever transformation of the first, because
	 * the two are grammatically different words: a select needs the noun
	 * ("Kühlschrank"), a sentence needs the prepositional phrase ("im
	 * Kühlschrank"), and no rule turns one into the other across languages —
	 * "cool and dry" takes no preposition at all, "room temperature" takes a
	 * different one from "fridge".
	 *
	 * Every phrase is written to sit **mid-sentence**, never at the start.
	 * German capitalises the first word of a sentence, so a template that
	 * opened with the phrase would print "im Kühlschrank aufbewahren." with a
	 * small i, and no amount of CSS fixes a wrong letter.
	 *
	 * @return array<string,string> Value => translated phrase.
	 */
	public static function storage_phrases(): array {

		return array(
			'room_temperature' => __( 'at room temperature', 'mixmymeals' ),
			'cool_dry'         => __( 'in a cool, dry place', 'mixmymeals' ),
			'refrigerated'     => __( 'in the fridge', 'mixmymeals' ),
			'frozen'           => __( 'in the freezer', 'mixmymeals' ),
		);
	}

	/**
	 * Whether a value is one of the known storage conditions.
	 *
	 * @param string $value Candidate.
	 * @return bool
	 */
	public static function is_storage_type( string $value ): bool {

		return array_key_exists( $value, self::storage_types() );
	}

	public static function meta_description( int $post_id ): string {

		$post = get_post( $post_id );
		if ( ! $post || self::has_password( $post_id ) ) {
			return '';
		}

		$text = trim( wp_strip_all_tags( strip_shortcodes( $post->post_excerpt ) ) );
		if ( '' === $text ) {
			$text = trim( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) );
		}
		$text = preg_replace( '/\s+/u', ' ', $text );

		return wp_html_excerpt( (string) $text, 300, '…' );
	}

	/**
	 * The post's featured image ID, falling back to the configured
	 * placeholder image.
	 *
	 * @param int $post_id Post ID.
	 * @return int Attachment ID, or 0.
	 */
	public static function social_image_id( int $post_id ): int {

		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb ) {
			return $thumb;
		}

		return absint( get_option( 'mixmymeals_placeholder_image_id', 0 ) );
	}

	/**
	 * Full-size and large image URLs for the schema image property.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	public static function schema_image_urls( int $post_id ): array {

		$image_id = self::social_image_id( $post_id );
		if ( ! $image_id ) {
			return array();
		}

		$urls = array();
		foreach ( array( 'full', 'large', 'medium_large' ) as $size ) {
			$src = wp_get_attachment_image_src( $image_id, $size );
			if ( $src && ! in_array( $src[0], $urls, true ) ) {
				$urls[] = $src[0];
			}
		}

		return $urls;
	}
}
