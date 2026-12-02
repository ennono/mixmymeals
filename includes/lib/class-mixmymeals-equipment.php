<?php
/**
 * Equipment Handler.
 *
 * @package MixMyMeals/Includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Mixmymeals_Equipment
 *
 * Handles equipment.
 */
class Mixmymeals_Equipment {

	/**
	 * Meta key holding the affiliate links.
	 */
	const META_AFFILIATE_LINKS = '_mmm_affiliate_links';

	/**
	 * Upper bound for affiliate links per piece of equipment. A shopping page
	 * with a dozen buttons helps nobody.
	 */
	const MAX_AFFILIATE_LINKS = 8;

	/**
	 * Meta key holding the words a recipe text names this piece by, besides
	 * its title ("Pürierstab" for the Stabmixer). Read by the recipe check
	 * of /audit (unassigned_mentions()).
	 */
	const META_MATCH_TERMS = '_mmm_equipment_match_terms';

	/**
	 * Upper bound for those words.
	 */
	const MATCH_TERMS_MAX = 12;

	/**
	 * Letters a word may carry beyond a match term: German case and plural
	 * endings ("Woks", "Springformen", "Mörsers"). Not more, or "Topf"
	 * would match "Topfen".
	 */
	const MATCH_SUFFIX_MAX = 3;

	/**
	 * Defaults and ceiling of the count settings on the Equipment tab
	 * (limit_setting()).
	 */
	const RECIPES_LIMIT_DEFAULT   = 24;
	const USED_WITH_LIMIT_DEFAULT = 6;
	const POPULAR_LIMIT_DEFAULT   = 8;
	const LIMIT_MAX               = 100;

	/**
	 * Memo of usage_counts(), emptied by flush_recipe_cache().
	 *
	 * @var array<int,int>|null
	 */
	private static ?array $usage = null;

	/**
	 * Memo of recipe_map(), emptied by flush_recipe_cache().
	 *
	 * @var array<int,int[]>|null
	 */
	private static ?array $recipe_map = null;

	/**
	 * Post ID of the piece of equipment.
	 *
	 * @var int
	 */
	private int $post_id;

	public function __construct( int $post_id ) {
		$this->post_id = $post_id;
	}

	public function get_id(): int {
		return $this->post_id;
	}

	public function is_valid(): bool {
		return $this->post_id > 0 && get_post_type( $this->post_id ) === 'mmm_equipment';
	}

	/**
	 * The query arguments of [mmm_equipment_index]: every published one, A–Z.
	 *
	 * The one selection for the shortcode and the theme's loop of the same
	 * name; count and fields are the caller's.
	 *
	 * @return array<string,mixed>
	 */
	public static function index_args(): array {

		return array(
			'post_type'   => 'mmm_equipment',
			'post_status' => 'publish',
			'orderby'     => 'title',
			'order'       => 'ASC',
		);
	}

	public static function exists_by_id( int $post_id ): bool {
		return $post_id > 0 && get_post_type( $post_id ) === 'mmm_equipment';
	}

	public function get_title(): string {
		if ( ! $this->is_valid() ) {
			return '';
		}
		return get_the_title( $this->post_id );
	}

	public function set_title( string $title ): void {
		if ( ! $this->is_valid() ) {
			return;
		}
		wp_update_post(
			array(
				'ID'         => $this->post_id,
				'post_title' => sanitize_text_field( $title ),
			)
		);
	}

	/** @return WP_Post[] */
	public static function get_all(): array {
		return get_posts(
			array(
				'post_type'      => 'mmm_equipment',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * @throws \Exception On post creation failure.
	 */
	public static function create( string $title, string $status = 'publish' ): self {
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'mmm_equipment',
				'post_title'  => sanitize_text_field( $title ),
				'post_status' => $status,
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			throw new \Exception( esc_html( $post_id->get_error_message() ) );
		}

		return new self( $post_id );
	}

	/**
	 * Returns all categories (terms) of the piece of equipment.
	 *
	 * @return WP_Term[]
	 */
	public function get_categories(): array {

		if ( ! $this->is_valid() ) {
			return array();
		}

		$terms = wp_get_post_terms( $this->post_id, 'mmm_equipment_category' );

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		return $terms;
	}

	/**
	 * Published recipes that require this piece of equipment, A–Z.
	 *
	 * Read from recipe_map(), the pass count_recipes() reads too, so a page
	 * cannot list four recipes under a chip saying eight. Until 4.21.0 this
	 * was a LIKE on the serialized meta, capped at 100 and cached for an
	 * hour, and it drifted from the count.
	 *
	 * @param int $limit Max recipes to return; 0 = all.
	 * @return int[]
	 */
	public function get_recipe_ids( int $limit = 0 ): array {

		if ( ! $this->is_valid() ) {
			return array();
		}

		$ids = array();

		foreach ( self::recipe_map() as $recipe_id => $equipment ) {
			if ( in_array( $this->post_id, $equipment, true ) ) {
				$ids[] = (int) $recipe_id;
			}
		}

		if ( empty( $ids ) ) {
			return array();
		}

		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'mmm_recipe',
					'post_status'    => 'publish',
					'post__in'       => $ids,
					'posts_per_page' => $limit > 0 ? $limit : -1,
					'fields'         => 'ids',
					'orderby'        => 'title',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			)
		);
	}

	/**
	 * How many published recipes require this piece of equipment.
	 *
	 * Derived from usage_counts() rather than counting get_recipe_ids(): two
	 * ways of counting one thing drift, which is the lesson the units box
	 * already learned. The list keeps its own method because a list is what
	 * the front end needs.
	 */
	public function count_recipes(): int {

		if ( ! $this->is_valid() ) {
			return 0;
		}

		$counts = self::usage_counts();

		return (int) ( $counts[ $this->post_id ] ?? 0 );
	}

	/**
	 * How often every piece of equipment is required, in one pass.
	 *
	 * Asking each piece separately opens every recipe once per piece — ten
	 * pieces against a hundred recipes is a thousand reads for ten numbers,
	 * and the recipe screen needs all ten at once. So this is one query over
	 * the recipes that name any equipment, tallied in PHP and memoised for
	 * the request.
	 *
	 * @return array<int, int> Equipment ID => number of recipes.
	 */
	public static function usage_counts(): array {

		if ( null !== self::$usage ) {
			return self::$usage;
		}

		self::$usage = array();

		foreach ( self::recipe_map() as $ids ) {
			foreach ( $ids as $id ) {
				self::$usage[ $id ] = ( self::$usage[ $id ] ?? 0 ) + 1;
			}
		}

		return self::$usage;
	}

	/**
	 * Which equipment every published recipe names, in one query.
	 *
	 * The one pass behind usage_counts() and used_with(): both answer from
	 * the same recipes, so a recipe that counts for one counts for the other.
	 * Memoised; flush_recipe_cache() empties it.
	 *
	 * @return array<int, int[]> Recipe ID => equipment IDs (unique, > 0).
	 */
	private static function recipe_map(): array {

		if ( null !== self::$recipe_map ) {
			return self::$recipe_map;
		}

		$recipe_ids = get_posts(
			Mixmymeals_Post_Types::exclude_unlisted(
				array(
					'post_type'      => 'mmm_recipe',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'meta_query'     => array(
						array(
							'key'     => '_mmm_equipment',
							'compare' => 'EXISTS',
						),
					),
				)
			)
		);

		self::$recipe_map = array();

		update_meta_cache( 'post', array_map( 'intval', $recipe_ids ) );

		foreach ( $recipe_ids as $recipe_id ) {

			$ids = get_post_meta( (int) $recipe_id, '_mmm_equipment', true );

			// One recipe naming a piece twice is still one recipe.
			$ids = array_values(
				array_filter(
					array_unique( array_map( 'intval', (array) $ids ) ),
					static fn( int $id ): bool => $id > 0
				)
			);

			if ( ! empty( $ids ) ) {
				self::$recipe_map[ (int) $recipe_id ] = $ids;
			}
		}

		return self::$recipe_map;
	}

	/**
	 * Other equipment the recipes needing this piece also need.
	 *
	 * "Used together with": for every published recipe that names this
	 * piece, each other piece it names counts once. Only published equipment
	 * is returned (a draft would be a dead link), most shared recipes first,
	 * then A–Z.
	 *
	 * @param int $limit At most this many; 0 = all.
	 * @return array<int, int> Equipment ID => number of shared recipes.
	 */
	public function used_with( int $limit = 0 ): array {

		if ( ! $this->is_valid() ) {
			return array();
		}

		$shared = array();

		foreach ( self::recipe_map() as $ids ) {

			if ( ! in_array( $this->post_id, $ids, true ) ) {
				continue;
			}

			foreach ( $ids as $id ) {
				if ( $id !== $this->post_id ) {
					$shared[ $id ] = ( $shared[ $id ] ?? 0 ) + 1;
				}
			}
		}

		return self::rank( $shared, $limit );
	}

	/**
	 * The equipment most recipes need.
	 *
	 * Same numbers as count_recipes(); pieces no published recipe needs are
	 * left out.
	 *
	 * @param int $limit At most this many; 0 = all.
	 * @return array<int, int> Equipment ID => number of recipes.
	 */
	public static function popular( int $limit = 0 ): array {
		return self::rank( self::usage_counts(), $limit );
	}

	/**
	 * Keeps published equipment with a count above zero, sorted by count
	 * (descending), then title, and cuts to $limit.
	 *
	 * @param array<int,int> $counts Equipment ID => count.
	 * @param int            $limit  0 = all.
	 * @return array<int,int>
	 */
	private static function rank( array $counts, int $limit ): array {

		$rows = array();

		foreach ( $counts as $id => $count ) {
			if ( $count > 0 && 'publish' === get_post_status( (int) $id ) && self::exists_by_id( (int) $id ) ) {
				$rows[] = array( (int) $id, (int) $count, get_the_title( (int) $id ) );
			}
		}

		usort(
			$rows,
			static fn( array $a, array $b ): int => 0 !== ( $b[1] <=> $a[1] ) ? ( $b[1] <=> $a[1] ) : strnatcasecmp( $a[2], $b[2] )
		);

		if ( $limit > 0 ) {
			$rows = array_slice( $rows, 0, $limit );
		}

		$ranked = array();

		foreach ( $rows as $row ) {
			$ranked[ $row[0] ] = $row[1];
		}

		return $ranked;
	}

	/**
	 * Published equipment grouped by its first category, groups A–Z, pieces
	 * without a category last under "Other".
	 *
	 * The one grouping for [mmm_equipment_index] and the jump links of
	 * [mmm_equipment_category_nav], so a link never points at a group the
	 * index does not print. Each group: `name`, `anchor` (an HTML id),
	 * `ids`.
	 *
	 * @param bool  $hide_unused Leave out pieces no published recipe needs.
	 * @param int[] $term_ids    Only these categories; [] = all.
	 * @return array<int, array{name:string, anchor:string, ids:int[]}>
	 */
	public static function index_groups( bool $hide_unused = false, array $term_ids = array() ): array {

		$args = self::index_args();

		if ( ! empty( $term_ids ) ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'mmm_equipment_category',
					'field'    => 'term_id',
					'terms'    => array_map( 'intval', $term_ids ),
				),
			);
		}

		$ids = get_posts(
			array_merge(
				$args,
				array(
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			)
		);

		$usage  = $hide_unused ? self::usage_counts() : array();
		$groups = array();
		$other  = array();

		foreach ( $ids as $id ) {

			$id = (int) $id;

			if ( $hide_unused && empty( $usage[ $id ] ) ) {
				continue;
			}

			$terms = get_the_terms( $id, 'mmm_equipment_category' );

			if ( empty( $terms ) || is_wp_error( $terms ) ) {
				$other[] = $id;
				continue;
			}

			$term = $terms[0];

			if ( ! isset( $groups[ $term->term_id ] ) ) {
				$groups[ $term->term_id ] = array(
					'name'   => $term->name,
					'anchor' => 'mmm-equipment-cat-' . $term->slug,
					'ids'    => array(),
				);
			}

			$groups[ $term->term_id ]['ids'][] = $id;
		}

		usort(
			$groups,
			static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] )
		);

		if ( ! empty( $other ) ) {
			$groups[] = array(
				'name'   => __( 'Other', 'mixmymeals' ),
				'anchor' => 'mmm-equipment-cat-other',
				'ids'    => $other,
			);
		}

		return $groups;
	}

	/**
	 * Resolves a comma list of equipment category IDs or slugs.
	 *
	 * @param string $terms Comma-separated IDs or slugs.
	 * @return int[]|null Term IDs; null when one of them is unknown.
	 */
	public static function resolve_categories( string $terms ): ?array {

		$ids = array();

		foreach ( array_filter( array_map( 'trim', explode( ',', $terms ) ) ) as $item ) {

			$term = ctype_digit( $item )
				? get_term( (int) $item, 'mmm_equipment_category' )
				: get_term_by( 'slug', sanitize_title( $item ), 'mmm_equipment_category' );

			if ( ! $term instanceof WP_Term ) {
				return null;
			}

			$ids[] = (int) $term->term_id;
		}

		return $ids;
	}

	/**
	 * A count setting of the Equipment tab: option
	 * `mixmymeals_equipment_<key>_limit`, empty or 0 = $default, at most
	 * LIMIT_MAX.
	 *
	 * @param string $key      `recipes`, `used_with` or `popular`.
	 * @param int    $fallback Used while nothing usable is stored.
	 * @return int
	 */
	public static function limit_setting( string $key, int $fallback ): int {

		$value = absint( get_option( 'mixmymeals_equipment_' . $key . '_limit', '' ) );

		return $value > 0 ? min( $value, self::LIMIT_MAX ) : $fallback;
	}

	/**
	 * Whether the equipment index prints the number of recipes beside each
	 * piece (option `mixmymeals_equipment_index_counts`, on by default).
	 */
	public static function index_shows_counts(): bool {
		return 'on' === get_option( 'mixmymeals_equipment_index_counts', 'on' );
	}

	/**
	 * Whether the equipment index leaves out pieces no published recipe
	 * needs (option `mixmymeals_equipment_index_hide_unused`, off by default).
	 */
	public static function index_hides_unused(): bool {
		return 'on' === get_option( 'mixmymeals_equipment_index_hide_unused', '' );
	}

	/**
	 * Empties the per-request tallies after a recipe's equipment changed.
	 *
	 * Also deletes the hour-long transients `mmm_eq_recipes_<id>` that
	 * get_recipe_ids() kept until 4.21.0, so none outlives the update.
	 *
	 * @param int[] $ids Equipment IDs.
	 * @return void
	 */
	public static function flush_recipe_cache( array $ids ): void {

		// The per-request tallies read the same recipes.
		self::$usage      = null;
		self::$recipe_map = null;

		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {

			if ( $id > 0 ) {
				delete_transient( 'mmm_eq_recipes_' . $id );
			}
		}
	}

	/**
	 * Affiliate links of this piece of equipment.
	 *
	 * Each row: merchant (button label), url, note (optional, e.g. a price).
	 * Already sanitised — set_affiliate_links() is the only way in.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function get_affiliate_links(): array {

		if ( ! $this->is_valid() ) {
			return array();
		}

		$rows = get_post_meta( $this->post_id, self::META_AFFILIATE_LINKS, true );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$clean = array();

		foreach ( $rows as $row ) {
			if ( empty( $row['url'] ) ) {
				continue;
			}

			$clean[] = array(
				'merchant' => (string) ( $row['merchant'] ?? '' ),
				'url'      => (string) $row['url'],
				'note'     => (string) ( $row['note'] ?? '' ),
			);
		}

		return $clean;
	}

	/**
	 * Replaces the affiliate links.
	 *
	 * Sanitising lives here so that meta box, REST and importer cannot drift
	 * apart. Rows without a usable http(s) URL are dropped; a missing merchant
	 * name falls back to the host, so a button never renders unlabelled.
	 *
	 * @param array $rows Raw rows with merchant, url and note.
	 */
	public function set_affiliate_links( array $rows ): void {

		if ( ! $this->is_valid() ) {
			return;
		}

		$clean = array();

		foreach ( $rows as $row ) {

			if ( ! is_array( $row ) ) {
				continue;
			}

			$url = esc_url_raw( trim( (string) ( $row['url'] ?? '' ) ), array( 'http', 'https' ) );

			if ( '' === $url ) {
				continue;
			}

			$merchant = sanitize_text_field( (string) ( $row['merchant'] ?? '' ) );

			if ( '' === $merchant ) {
				$host     = (string) wp_parse_url( $url, PHP_URL_HOST );
				$merchant = '' !== $host ? preg_replace( '/^www\./', '', $host ) : $url;
			}

			$clean[] = array(
				'merchant' => $merchant,
				'url'      => $url,
				'note'     => sanitize_text_field( (string) ( $row['note'] ?? '' ) ),
			);

			if ( count( $clean ) >= self::MAX_AFFILIATE_LINKS ) {
				break;
			}
		}

		if ( empty( $clean ) ) {
			delete_post_meta( $this->post_id, self::META_AFFILIATE_LINKS );
			return;
		}

		update_post_meta( $this->post_id, self::META_AFFILIATE_LINKS, $clean );
	}

	/**
	 * The words besides the title by which recipe texts name this piece.
	 *
	 * @return string[]
	 */
	public function get_match_terms(): array {

		if ( ! $this->is_valid() ) {
			return array();
		}

		return self::clean_match_terms( get_post_meta( $this->post_id, self::META_MATCH_TERMS, true ) );
	}

	/**
	 * Replaces those words. Takes a list or one string separated by commas
	 * or line breaks (the meta box's textarea); empty deletes the row.
	 *
	 * @param array|string $terms Words.
	 */
	public function set_match_terms( $terms ): void {

		if ( ! $this->is_valid() ) {
			return;
		}

		$clean = self::clean_match_terms( $terms );

		if ( empty( $clean ) ) {
			delete_post_meta( $this->post_id, self::META_MATCH_TERMS );
			return;
		}

		update_post_meta( $this->post_id, self::META_MATCH_TERMS, $clean );
	}

	/**
	 * One rule for read and write: trimmed, sanitised, unique ignoring case,
	 * at least two characters (a single letter matches everywhere), at most
	 * MATCH_TERMS_MAX.
	 *
	 * @param mixed $terms List or separated string.
	 * @return string[]
	 */
	public static function clean_match_terms( $terms ): array {

		if ( is_string( $terms ) ) {
			$terms = preg_split( '/[,\n\r]+/', $terms );
		}

		if ( ! is_array( $terms ) ) {
			return array();
		}

		$clean = array();

		foreach ( $terms as $term ) {

			if ( ! is_scalar( $term ) ) {
				continue;
			}

			$term = trim( sanitize_text_field( (string) $term ) );

			if ( mb_strlen( $term ) < 2 ) {
				continue;
			}

			$clean[ mb_strtolower( $term ) ] ??= $term;

			if ( count( $clean ) >= self::MATCH_TERMS_MAX ) {
				break;
			}
		}

		return array_values( $clean );
	}

	/**
	 * Every published piece with the words recipe texts name it by: its
	 * title first, then its match terms. Built anew on every call — a
	 * caller checking many recipes builds it once and passes it to
	 * unassigned_mentions(), so there is no memo to invalidate.
	 *
	 * @return array<int, array{id:int, title:string, terms:string[]}>
	 */
	public static function mention_patterns(): array {

		$patterns = array();

		foreach ( self::get_all() as $post ) {
			$piece = new self( (int) $post->ID );
			$title = $piece->get_title();

			$patterns[] = array(
				'id'    => (int) $post->ID,
				'title' => $title,
				'terms' => self::clean_match_terms( array_merge( array( $title ), $piece->get_match_terms() ) ),
			);
		}

		return $patterns;
	}

	/**
	 * Equipment a recipe's steps name but the recipe does not list.
	 *
	 * Matched per sentence of the step titles and texts, a term as a whole
	 * word with up to MATCH_SUFFIX_MAX letters of ending, ignoring case. A
	 * sentence offering a choice ("in einer Pfanne oder einem Wok") rules the
	 * piece out for the whole recipe: the dish does not need it, and the
	 * list on the page says what a dish needs. The choice is offered once and
	 * the later steps say "in den Wok geben" for short — judged sentence by
	 * sentence, those kept the recipe in /audit for good.
	 *
	 * @param int        $recipe_id Recipe.
	 * @param array|null $patterns  mention_patterns(), when checking many.
	 * @return array<int, array{id:int, title:string, term:string, text:string}>
	 */
	public static function unassigned_mentions( int $recipe_id, ?array $patterns = null ): array {

		$recipe = new Mixmymeals_Recipe( $recipe_id );

		if ( ! $recipe->is_valid() ) {
			return array();
		}

		$patterns  = $patterns ?? self::mention_patterns();
		$assigned  = array_map( 'intval', $recipe->get_equipment() );
		$sentences = self::recipe_sentences( $recipe );
		$found     = array();

		foreach ( $patterns as $piece ) {

			if ( in_array( (int) $piece['id'], $assigned, true ) ) {
				continue;
			}

			$hit = null;

			foreach ( $piece['terms'] as $term ) {

				$regex = '/(?<!\p{L})' . preg_quote( $term, '/' ) . '\p{L}{0,' . self::MATCH_SUFFIX_MAX . '}(?!\p{L})/iu';

				foreach ( $sentences as $sentence ) {

					if ( ! preg_match( $regex, $sentence ) ) {
						continue;
					}

					// Offered as a choice anywhere: not needed, whatever
					// the other sentences say.
					if ( preg_match( '/(?<!\p{L})oder(?!\p{L})/iu', $sentence ) ) {
						continue 3;
					}

					$hit = $hit ?? array(
						'id'    => (int) $piece['id'],
						'title' => (string) $piece['title'],
						'term'  => $term,
						'text'  => mb_strlen( $sentence ) > 160 ? mb_substr( $sentence, 0, 159 ) . '…' : $sentence,
					);
				}
			}

			if ( $hit ) {
				$found[] = $hit;
			}
		}

		return $found;
	}

	/**
	 * The step titles and texts of a recipe as plain sentences.
	 *
	 * @param Mixmymeals_Recipe $recipe Recipe.
	 * @return string[]
	 */
	private static function recipe_sentences( Mixmymeals_Recipe $recipe ): array {

		$sentences = array();

		foreach ( $recipe->get_steps() as $step ) {

			foreach ( array( 'title', 'description' ) as $key ) {

				// A space before every tag, or two paragraphs run into one word.
				$text = html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', (string) ( $step[ $key ] ?? '' ) ) ), ENT_QUOTES, 'UTF-8' );

				foreach ( preg_split( '/(?<=[.!?;:])\s+|[\r\n]+/u', $text ) as $sentence ) {
					$sentence = trim( preg_replace( '/\s+/u', ' ', $sentence ) );

					if ( '' !== $sentence ) {
						$sentences[] = $sentence;
					}
				}
			}
		}

		return $sentences;
	}
}
