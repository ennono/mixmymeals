<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Mixmymeals_Meal_Plan
 *
 * Handles meal plan data including start and end days,
 * meal counting, servings range, and helper methods.
 */
class Mixmymeals_Meal_Plan {

	/**
	 * Post ID of the meal plan.
	 *
	 * @var int
	 */
	private int $post_id;

	/**
	 * Cache for "random recipe from latest plan" so multiple static calls return the same recipe.
	 *
	 * @var int|null
	 */
	private static $cached_random_recipe_id = null;

	/**
	 * The meal the cached random recipe was drawn from, so a link to it
	 * names the same planning the title and picture describe.
	 *
	 * @var int
	 */
	private static $cached_random_meal_id = 0;

	/**
	 * Constructor.
	 *
	 * Initializes the meal plan object with a given post ID.
	 *
	 * @param int $post_id The post ID of the meal plan.
	 */
	public function __construct( int $post_id ) {
		$this->post_id = $post_id;
	}

	/**
	 * Meals handed in rather than read from the database — see from_meal_rows().
	 * Null for every plan that exists as a post.
	 *
	 * @var array<int, array{recipe_id:int, servings:int|float, day:int|null, type:string}>|null
	 */
	private $rows = null;

	/**
	 * A plan that exists only as a list of meals: what the planner holds
	 * before anybody saves it.
	 *
	 * Every nutrition figure of a plan is computed from the same four facts per
	 * meal — recipe, servings, day, type — and those are all the cart holds. So
	 * rather than a second calculation for the planner, which would sooner or
	 * later disagree with the plan it turns into, the calculation takes its
	 * meals from here when they are given and from the plan's posts when not.
	 * The span is the whole week: days without meals do not count anywhere,
	 * so the plan's eventual start and end change none of the figures.
	 *
	 * The people come along where they are given — the planner's own list,
	 * or the plan's when a plan derives one of rows from itself — and each
	 * row's `eaters` is checked against them (clean_eaters()). Without a
	 * list the plan has its one person, who eats every row.
	 *
	 * @param array      $rows   Each with recipe_id, servings, day (1-7 or empty), type, eaters.
	 * @param array|null $eaters The plan's people (sanitize_eaters()), null for none.
	 * @return self
	 */
	public static function from_meal_rows( array $rows, ?array $eaters = null ): self {

		$plan         = new self( 0 );
		$plan->rows   = array();
		$plan->eaters = self::sanitize_eaters( $eaters ?? array() );
		$ids          = $plan->eater_ids();

		foreach ( $rows as $row ) {

			$recipe_id = (int) ( $row['recipe_id'] ?? 0 );

			if ( $recipe_id <= 0 || 'mmm_recipe' !== get_post_type( $recipe_id ) ) {
				continue;
			}

			$day      = (int) ( $row['day'] ?? 0 );
			$type     = (string) ( $row['type'] ?? '' );
			$eating   = self::clean_eaters( $row['eaters'] ?? array(), $ids );
			$portions = $plan->resolve_portions( (array) ( $row['portions'] ?? array() ), $eating );
			$floor    = self::servings_floor( $portions );

			$plan->rows[] = array(
				// Kept where the row came from a saved meal, so a plan
				// derived from one — with_servings_offset() — can still say
				// which meal each of its rows is.
				'meal_id'      => max( 0, (int) ( $row['meal_id'] ?? 0 ) ),
				'recipe_id'    => $recipe_id,
				// Never fewer than its eaters eat (min_servings()), the floor
				// Mixmymeals_Meal::get_servings() keeps too.
				'servings'     => max( $floor, self::normalise_servings( $row['servings'] ?? 1 ) ?? 1 ),
				'day'          => ( $day >= 1 && $day <= 7 ) ? $day : null,
				'type'         => array_key_exists( $type, Mixmymeals_Meal::get_plaintext_meal_type_map() ) ? $type : '',
				// Resolved, not validated: row_recipe() asks the recipe,
				// which is the one place that knows what it can be cooked as.
				// NONE (the original recipe) is kept, since it settles the dish too.
				'diet'         => self::row_diet( (string) ( $row['diet'] ?? '' ) ),
				// Who eats it; never empty — nobody named means everybody.
				'eaters'       => $eating,
				// How much each of them eats: their own figure for this meal,
				// else their usual one (resolve_portions()).
				'portions'     => $portions,
				'min_servings' => $floor,
			) + ( isset( $row['portion'] ) ? array( 'portion' => (float) $row['portion'] ) : array() );
		}

		return $plan;
	}

	/**
	 * The plan's meals as the four facts its nutrition is computed from.
	 *
	 * The one place the nutrition methods read meals: from the posts for a
	 * saved plan, from the given rows for one built by from_meal_rows().
	 *
	 * `diet` is what the meal cooks its recipe as; read the dish through
	 * row_recipe(), never through `new Mixmymeals_Recipe( $row['recipe_id'] )`.
	 *
	 * `eaters` is who eats it (clean_eaters(): never empty), `portions` how
	 * many portions each of them eats (resolve_portions()). Only the
	 * per-person figures read them — for_eater() — never the shopping list.
	 * A row of for_eater() carries `portion`, that one person's factor,
	 * which calc_nutrition() and get_ingredient_portion_weights() apply.
	 *
	 * @return array<int, array{meal_id:int, recipe_id:int, servings:int|float, day:int|null, type:string, diet:string, eaters:string[], portions:array<string,float>}>
	 */
	public function get_meal_rows(): array {

		if ( null !== $this->rows ) {
			return $this->rows;
		}

		$rows = array();
		$ids  = $this->eater_ids();

		foreach ( $this->get_meals() as $meal_post ) {

			$meal     = new Mixmymeals_Meal( $meal_post->ID );
			$eating   = self::clean_eaters( $meal->get_eaters_raw(), $ids );
			$portions = $this->resolve_portions( $meal->get_eater_portions_raw(), $eating );
			$floor    = self::servings_floor( $portions );

			$rows[] = array(
				'meal_id'      => (int) $meal_post->ID,
				'recipe_id'    => (int) $meal->get_recipe_id(),
				'servings'     => max( $floor, $meal->get_stored_servings() ),
				'day'          => $meal->get_day(),
				'type'         => (string) $meal->get_type(),
				'diet'         => $meal->get_diet(),
				'eaters'       => $eating,
				'portions'     => $portions,
				// The fewest servings that feed its eaters.
				'min_servings' => $floor,
			);
		}

		return $rows;
	}

	/**
	 * A row's diet as given: Mixmymeals_Diet::NONE, a known slug, or ''.
	 *
	 * @param string $diet Raw value.
	 * @return string
	 */
	private static function row_diet( string $diet ): string {

		$diet = sanitize_key( $diet );

		return Mixmymeals_Diet::NONE === $diet ? $diet : Mixmymeals_Diet::resolve( $diet );
	}

	/**
	 * The dish of one meal row, cooked as the row says.
	 *
	 * The one way a plan calculation gets at a recipe: the shopping list, the
	 * nutrition, the product comparison, the costs and the plan's own diet all
	 * read the meal's diet through here, so a meal cooked vegan cannot be
	 * vegan in one figure and mince in the next.
	 *
	 * @param array $row One entry of get_meal_rows().
	 * @return Mixmymeals_Recipe
	 */
	public static function row_recipe( array $row ): Mixmymeals_Recipe {
		// A cart item from before diets were settled says nothing; it is
		// read like a meal that never said — the recipe's first choice.
		if ( ! isset( $row['diet'] ) || '' === $row['diet'] ) {
			$row['diet'] = Mixmymeals_Cart::clean_diet( (int) ( $row['recipe_id'] ?? 0 ), '' );
		}

		return ( new Mixmymeals_Recipe( (int) ( $row['recipe_id'] ?? 0 ) ) )->for_diet( (string) ( $row['diet'] ?? '' ) );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Eaters: who eats which meal
	 * ---------------------------------------------------------------------
	 *
	 * A plan carries an ordered list of people, and each meal says which of
	 * them eat it. Every figure "per day and person" is then asked per
	 * person: for_eater() is the plan as one of them eats it, and the
	 * methods a whole plan is read with read that unchanged. A plan without
	 * a list has one person who eats everything — which is what every plan
	 * was before, so nothing is migrated.
	 *
	 * The servings stay a field of their own: they say how many portions are
	 * cooked, which is also "cook double, freeze half" and the guests nobody
	 * listed, so the shopping list, the costs and Bring! keep reading only
	 * them.
	 *
	 * Saved plans are public pages. Everything public names a person by
	 * position ("Person 2", eater_label()); the name an editor may give one
	 * is read only by get_eater_names(), for wp-admin and for REST clients
	 * that may edit the plan.
	 */

	/** Plan meta holding the list: id, name, profile per person. */
	const EATERS_META = '_mmm_plan_eaters';

	/** The most people one plan lists. */
	const EATERS_MAX = 12;

	/** The id of the one person of a plan without a list. */
	const DEFAULT_EATER = 'p1';

	/** The profile every person has until another one exists. */
	const DEFAULT_PROFILE = 'adult';

	/** Longest name an editor may give a person. */
	const EATER_NAME_MAX = 60;

	/**
	 * The people of a plan built from rows; null for a plan read from its post.
	 *
	 * @var array<int, array{id:string, name:string, profile:string}>|null
	 */
	private $eaters = null;

	/**
	 * The profiles a person can have, slug => label.
	 *
	 * Only `adult` for now, whose reference intake is reference_intake() as
	 * it has always been. A profile added through the filter gets its own
	 * group of reference intakes on the Meal Plans tab
	 * (reference_intake_profile_option()) and its own branch of the
	 * `mixmymeals_reference_intake` filter, which receives the profile.
	 *
	 * @return array<string,string>
	 */
	public static function eater_profiles(): array {

		$profiles = (array) apply_filters(
			'mixmymeals_eater_profiles',
			array(
				/* translators: Profile of a person eating from a meal plan. */
				self::DEFAULT_PROFILE => _x( 'Adult', 'eater profile', 'mixmymeals' ),
			)
		);

		$out = array();

		foreach ( $profiles as $slug => $label ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' !== $slug ) {
				$out[ $slug ] = (string) $label;
			}
		}

		// The default cannot be filtered away: it is what a person without
		// a stated profile is.
		if ( ! isset( $out[ self::DEFAULT_PROFILE ] ) ) {
			$out = array( self::DEFAULT_PROFILE => _x( 'Adult', 'eater profile', 'mixmymeals' ) ) + $out;
		}

		return $out;
	}

	/**
	 * How a person is named in public: by position, "Person 1", "Person 2".
	 *
	 * @param int $position 1-based place in the plan's list.
	 * @return string
	 */
	public static function eater_label( int $position ): string {

		/* translators: %d: position of a person in a meal plan's list of people. */
		return sprintf( __( 'Person %d', 'mixmymeals' ), max( 1, $position ) );
	}

	/**
	 * Whether a string is an eater id: "p" and a number, as eaters_sanitize()
	 * hands them out.
	 *
	 * @param string $id Candidate.
	 * @return bool
	 */
	public static function is_eater_id( string $id ): bool {

		return 1 === preg_match( '/^p[1-9]\d{0,2}$/', $id );
	}

	/**
	 * A list of people as stored: each with a stable id, a name ('' for
	 * none) and a known profile, at most EATERS_MAX, ids unique.
	 *
	 * An entry without a valid id gets the next free one, so a client may
	 * add a person without inventing an id; an id once given is never
	 * reused within the list, so a meal pointing at it keeps pointing at
	 * the same person when another is removed.
	 *
	 * @param mixed $people Raw list.
	 * @return array<int, array{id:string, name:string, profile:string}>
	 */
	public static function sanitize_eaters( $people ): array {

		$people   = is_array( $people ) ? array_values( $people ) : array();
		$profiles = self::eater_profiles();
		$out      = array();
		$taken    = array();
		$pending  = array();

		foreach ( $people as $entry ) {

			// $out already holds a placeholder for every pending person.
			if ( count( $out ) >= self::EATERS_MAX ) {
				break;
			}

			$entry   = is_array( $entry ) ? $entry : array();
			$id      = sanitize_key( (string) ( $entry['id'] ?? '' ) );
			$profile = sanitize_key( (string) ( $entry['profile'] ?? '' ) );
			$name    = mb_substr( trim( sanitize_text_field( (string) ( $entry['name'] ?? '' ) ) ), 0, self::EATER_NAME_MAX );

			$person = array(
				'id'       => '',
				'name'     => $name,
				'profile'  => isset( $profiles[ $profile ] ) ? $profile : self::DEFAULT_PROFILE,
				// How much this person usually eats, in portions of a recipe.
				'portions' => self::normalise_portion( $entry['portions'] ?? null ) ?? self::DEFAULT_PORTION,
			);

			if ( self::is_eater_id( $id ) && ! isset( $taken[ $id ] ) ) {
				$person['id'] = $id;
				$taken[ $id ] = true;
				$out[]        = $person;
			} else {
				// Placed where it stood, id given once every stated id is known.
				$pending[ count( $out ) + count( $pending ) ] = $person;

				$out[] = null;
			}
		}

		$next = 1;

		foreach ( $pending as $position => $person ) {
			while ( isset( $taken[ 'p' . $next ] ) ) {
				++$next;
			}
			$person['id']           = 'p' . $next;
			$taken[ $person['id'] ] = true;
			$out[ $position ]       = $person;
		}

		return array_values( array_filter( $out ) );
	}

	/**
	 * The people as stored, names included. Private on purpose: everything
	 * outside reads get_eaters(), which has no names, or get_eater_names().
	 *
	 * @return array<int, array{id:string, name:string, profile:string}>
	 */
	private function eaters_raw(): array {

		if ( null !== $this->eaters ) {
			$list = $this->eaters;
		} else {
			$list = $this->post_id > 0 ? self::sanitize_eaters( get_post_meta( $this->post_id, self::EATERS_META, true ) ) : array();
		}

		if ( ! $list ) {
			$list = array(
				array(
					'id'       => self::DEFAULT_EATER,
					'name'     => '',
					'profile'  => self::DEFAULT_PROFILE,
					'portions' => self::DEFAULT_PORTION,
				),
			);
		}

		return $list;
	}

	/**
	 * The plan's people, in order, as they may be shown anywhere: id,
	 * position, the neutral label ("Person 2") and the profile. No names —
	 * see get_eater_names().
	 *
	 * A plan without a list has one: DEFAULT_EATER, eating everything.
	 *
	 * `portions` is how much the person usually eats, in portions of a
	 * recipe — what each meal starts from (resolve_portions()).
	 *
	 * @return array<int, array{id:string, position:int, label:string, profile:string, portions:float}>
	 */
	public function get_eaters(): array {

		$out = array();

		foreach ( $this->eaters_raw() as $i => $person ) {
			$out[] = array(
				'id'       => $person['id'],
				'position' => $i + 1,
				'label'    => self::eater_label( $i + 1 ),
				'profile'  => $person['profile'],
				'portions' => (float) ( $person['portions'] ?? self::DEFAULT_PORTION ),
			);
		}

		return $out;
	}

	/**
	 * The names an editor gave the people, id => name ('' for none).
	 *
	 * For wp-admin and for REST clients that may edit the plan only. Never
	 * into public markup, the plan's serialization for guests, the schema,
	 * the mails or a shared planner: a saved plan is a public page.
	 *
	 * @return array<string,string>
	 */
	public function get_eater_names(): array {

		return array_column( $this->eaters_raw(), 'name', 'id' );
	}

	/**
	 * Stores the plan's people. A list of one person without a name is the
	 * same as no list and deletes the row.
	 *
	 * Meals pointing at a person no longer listed lose that person on the
	 * next read (clean_eaters()); a meal left with nobody is eaten by all.
	 *
	 * Every meal's servings follow its floor (follow_floor()): a person
	 * added, removed or eating more or less as a rule moves each meal they
	 * eat by as much, and a planned surplus stays.
	 *
	 * @param array $people Each with id (optional for a new person), name, profile.
	 * @return void
	 */
	public function set_eaters( array $people ): void {

		if ( $this->post_id <= 0 ) {
			$this->eaters = self::sanitize_eaters( $people );
			return;
		}

		$people = self::sanitize_eaters( $people );
		$floors = array();

		foreach ( $this->get_meals() as $meal_post ) {
			$floors[ (int) $meal_post->ID ] = ( new Mixmymeals_Meal( (int) $meal_post->ID ) )->min_servings();
		}

		if ( ! $people || ( 1 === count( $people ) && '' === $people[0]['name'] && self::DEFAULT_PROFILE === $people[0]['profile'] && self::DEFAULT_EATER === $people[0]['id'] && self::DEFAULT_PORTION === $people[0]['portions'] ) ) {
			delete_post_meta( $this->post_id, self::EATERS_META );
		} else {
			update_post_meta( $this->post_id, self::EATERS_META, $people );
		}

		$this->eaters = null;

		foreach ( $floors as $meal_id => $floor ) {
			( new Mixmymeals_Meal( $meal_id ) )->follow_floor( (float) $floor );
		}
	}

	/**
	 * The ids of the plan's people, in order.
	 *
	 * @return string[]
	 */
	public function eater_ids(): array {

		return array_column( $this->eaters_raw(), 'id' );
	}

	/**
	 * Whether the plan lists more than one person — the only case in which
	 * there is anything to choose between, and the only one in which any
	 * markup changes.
	 *
	 * @return bool
	 */
	public function has_eaters(): bool {

		return count( $this->eaters_raw() ) > 1;
	}

	/**
	 * Who eats a meal, validated against the plan's people.
	 *
	 * The one rule for every reader and writer: unknown ids are dropped, the
	 * order is the plan's, and nobody left means everybody — a meal eaten by
	 * no one is not a meal anybody planned.
	 *
	 * @param mixed    $value Raw list of ids (or one id).
	 * @param string[] $ids   The plan's ids, eater_ids().
	 * @return string[]
	 */
	public static function clean_eaters( $value, array $ids ): array {

		$value = is_array( $value ) ? $value : ( '' === (string) $value ? array() : array( $value ) );
		$value = array_map( static fn( $v ) => sanitize_key( (string) $v ), $value );
		$found = array_values( array_intersect( $ids, $value ) );

		return $found ? $found : array_values( $ids );
	}

	/**
	 * The id of a person of this plan, or the first person's for anything
	 * else — a stale link names somebody who is no longer listed.
	 *
	 * @param string $id Candidate.
	 * @return string
	 */
	public function resolve_eater( string $id ): string {

		$ids = $this->eater_ids();

		return in_array( $id, $ids, true ) ? $id : (string) reset( $ids );
	}

	/**
	 * The profile of one person; DEFAULT_PROFILE for anyone unknown.
	 *
	 * @param string $id Eater id.
	 * @return string
	 */
	public function eater_profile( string $id ): string {

		foreach ( $this->eaters_raw() as $person ) {
			if ( $person['id'] === $id ) {
				return $person['profile'];
			}
		}

		return self::DEFAULT_PROFILE;
	}

	/**
	 * The plan as one person eats it: only the meals that person eats, each
	 * at the portions they eat of it (the row's `portion`).
	 *
	 * The one method behind every figure "per day and person" for a plan
	 * with several people. Nothing is computed here — the result is a plan
	 * of rows (from_meal_rows()) that keeps this plan's ID and people, read
	 * with the methods any plan is read with. So the days that count for
	 * calc_nutrition_per_day_person() are the days *this person* has meals,
	 * covers_whole_days() asks whether *they* have breakfast, lunch and
	 * dinner, and the planner and the plan page render one table from one
	 * object.
	 *
	 * A plan without several people is returned as it is: its one person
	 * eats everything, and the figures must not move by a byte.
	 *
	 * @param string $id Eater id; anything unknown is the first person.
	 * @return self
	 */
	public function for_eater( string $id ): self {

		$id   = $this->resolve_eater( $id );
		$rows = array();
		$same = ! $this->has_eaters();

		foreach ( $this->get_meal_rows() as $row ) {
			if ( in_array( $id, (array) ( $row['eaters'] ?? array() ), true ) ) {
				$row['portion'] = (float) ( $row['portions'][ $id ] ?? self::DEFAULT_PORTION );
				$same           = $same && self::DEFAULT_PORTION === $row['portion'];
				$rows[]         = $row;
			}
		}

		/*
		 * A plan whose one person eats one portion of everything is that
		 * person already: handing it back unchanged is what keeps every
		 * figure of a plan without people byte for byte what it was.
		 */
		if ( $same ) {
			return $this;
		}

		$plan          = self::from_meal_rows( $rows, $this->eaters_raw() );
		$plan->post_id = $this->post_id;

		return $plan;
	}

	/**
	 * The query parameter naming whose figures the plan page shows:
	 * ?mmm_eater=p2. A view parameter like ?mmm_persons_to_add — nothing is
	 * stored, the page is noindex while it carries one.
	 *
	 * @var string
	 */
	const EATER_QUERY_VAR = 'mmm_eater';

	/**
	 * The person the current request asks for on this plan — the first
	 * person when it asks for none or for somebody not listed.
	 *
	 * The one place the parameter is read.
	 *
	 * @return string
	 */
	public function requested_eater(): string {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameter, validated by resolve_eater().
		$raw = isset( $_GET[ self::EATER_QUERY_VAR ] ) ? sanitize_key( wp_unslash( (string) $_GET[ self::EATER_QUERY_VAR ] ) ) : '';

		return $this->resolve_eater( $raw );
	}

	/**
	 * Whether the current request carries ?mmm_eater at all.
	 *
	 * @return bool
	 */
	public static function has_eater_param(): bool {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence only.
		return isset( $_GET[ self::EATER_QUERY_VAR ] );
	}

	/**
	 * The servings a new meal of this plan starts with: what its people
	 * usually eat together (two adults and a child at half a portion start
	 * at 2,5). Only a default — servings
	 * stay free, for leftovers and guests, and the shopping list reads
	 * nothing else.
	 *
	 * @param string[]|null $eaters   Who eats the meal; null for everybody.
	 * @param array         $portions What they eat of it where it differs
	 *                                from their usual (resolve_portions()).
	 * @return int|float
	 */
	public function default_servings( ?array $eaters = null, array $portions = array() ): int|float {

		return $this->min_servings( $eaters, $portions );
	}

	/**
	 * The fewest servings a meal may have: what its eaters eat of it
	 * together, in steps of portion_step(). A meal planned for fewer servings than are
	 * eaten is a meal somebody goes hungry at, so every reader and writer
	 * keeps to this — Mixmymeals_Meal::get_servings() / set_servings(), the
	 * rows of get_meal_rows() and from_meal_rows(), the planner's items,
	 * and with_servings_offset(), which takes a reader's "fewer people"
	 * down to it and no further. More is always allowed (leftovers,
	 * guests); servings_surplus() says when there is more.
	 *
	 * One for a plan without people, so nothing changes there.
	 *
	 * @param string[]|null $eaters   Who eats the meal; null for everybody.
	 * @param array         $portions The meal's own figures (resolve_portions()).
	 * @return int|float
	 */
	public function min_servings( ?array $eaters = null, array $portions = array() ): int|float {

		return self::servings_floor( $this->resolve_portions( $portions, self::clean_eaters( $eaters ?? array(), $this->eater_ids() ) ) );
	}

	/**
	 * The floor of servings for resolved portions: their sum, rounded up to
	 * the portion step (a stored figure may predate a coarser step), at
	 * least one step.
	 *
	 * @param array<string,float> $portions From resolve_portions().
	 * @return int|float
	 */
	private static function servings_floor( array $portions ): int|float {

		$step = self::servings_step();
		// A float sum of quarters is exact, but 2.0000000001 must not become 2.25.
		$sum = round( array_sum( $portions ), 3 );

		return self::servings_value( max( $step, ceil( round( $sum / $step, 6 ) ) * $step ) );
	}

	/**
	 * The step servings move in: the portion step (portion_step()), so a
	 * meal can be cooked for exactly what its people eat — 1,75 for one
	 * portion and three quarters. 0,01 where portions are free.
	 *
	 * @return float
	 */
	public static function servings_step(): float {

		$step = self::portion_step();

		return $step > 0 ? $step : 0.01;
	}

	/**
	 * Servings as written: a positive number, decimal comma accepted,
	 * snapped to servings_step() (at least one step). null for anything
	 * else. No cap — callers that limit a visitor apply their own
	 * (Mixmymeals_Cart::clean_servings()).
	 *
	 * @param mixed $raw Raw value.
	 * @return int|float|null
	 */
	public static function normalise_servings( $raw ): int|float|null {

		if ( null === $raw || is_array( $raw ) || is_bool( $raw ) ) {
			return null;
		}

		$raw = str_replace( ',', '.', trim( (string) $raw ) );

		if ( '' === $raw || ! is_numeric( $raw ) || (float) $raw <= 0 ) {
			return null;
		}

		$step = self::servings_step();

		return self::servings_value( max( $step, round( (float) $raw / $step ) * $step ) );
	}

	/**
	 * A number of servings as stored and serialised: an int where it is
	 * whole, so "4" stays 4 in every row, cart item and JSON answer, and
	 * only a fraction is a float.
	 *
	 * @param float $servings Servings.
	 * @return int|float
	 */
	public static function servings_value( float $servings ): int|float {

		$servings = round( $servings, 3 );

		return abs( $servings - round( $servings ) ) < 0.0001 ? (int) round( $servings ) : $servings;
	}

	/**
	 * The servings of a meal after its floor moved — its people changed, or
	 * what they eat.
	 *
	 * Down: by as much as the floor, so a meal at the floor follows it and a
	 * surplus somebody planned stays what it was (site owner's decision,
	 * December 2026). Up: only as far as the floor, as always — servings
	 * above it already feed the newcomer (a plan whose servings were its
	 * people before it listed any must not gain a serving per meal).
	 * Servings stored below the old floor count as the floor, as every read
	 * takes them.
	 *
	 * @param float $servings  Servings as stored.
	 * @param float $old_floor Floor before the change.
	 * @param float $new_floor Floor after it.
	 * @return int|float
	 */
	public static function follow_floor( float $servings, float $old_floor, float $new_floor ): int|float {

		if ( $new_floor >= $old_floor ) {
			return self::servings_value( max( $servings, $new_floor ) );
		}

		return self::servings_value( max( $new_floor, max( $servings, $old_floor ) + $new_floor - $old_floor ) );
	}

	/**
	 * How many servings a meal plans beyond what its eaters eat — 0 where
	 * it plans no more than the floor (rounding a figure up to the step is
	 * not a surplus anybody planned), and 0 on a plan without several people,
	 * where the servings have always simply been the people.
	 *
	 * @param float               $servings The meal's servings.
	 * @param array<string,float> $portions Its resolved portions (a row's `portions`).
	 * @return float
	 */
	public function servings_surplus( float $servings, array $portions ): float {

		if ( ! $this->has_eaters() || $servings <= self::servings_floor( $portions ) + 0.0001 ) {
			return 0.0;
		}

		return round( $servings - array_sum( $portions ), 3 );
	}

	/**
	 * The quiet note beside servings that exceed the eaters: "1 serving
	 * more than eaten", "1,5 servings more than eaten". '' for none.
	 *
	 * @param float $surplus From servings_surplus().
	 * @return string
	 */
	public static function servings_surplus_text( float $surplus ): string {

		if ( $surplus <= 0 ) {
			return '';
		}

		return sprintf(
			/* translators: %s: servings planned beyond what the people eating eat, e.g. "1" or "1,5". */
			_n( '%s serving more than eaten', '%s servings more than eaten', self::servings_plural_n( $surplus ), 'mixmymeals' ),
			self::format_portions( $surplus )
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * Portions per person
	 * ---------------------------------------------------------------------
	 *
	 * How much a person eats is two numbers: what they usually eat
	 * (`portions` on the person) and, where a meal differs, what they eat
	 * of that meal (Mixmymeals_Meal::META_EATER_PORTIONS). Both are portions
	 * of a recipe — one serving as the recipe defines it — so a child at
	 * 0.5 eats half of every figure a serving states.
	 */

	/** The portions a person eats where nobody said otherwise. */
	const DEFAULT_PORTION = 1.0;

	/** The most portions one person can eat of one meal. */
	const PORTIONS_MAX = 10.0;

	/** Option: how finely portions per person are entered. */
	const PORTION_STEP_OPTION = 'mixmymeals_eater_portion_step';

	/** The step a site gets before it sets one. */
	const PORTION_STEP_DEFAULT = '0.25';

	/**
	 * The steps the setting offers, value => label. "any" is any amount.
	 *
	 * @return array<string,string>
	 */
	public static function portion_steps(): array {

		return array(
			'0.25' => __( 'Quarters (0.25, 0.5, 0.75 …)', 'mixmymeals' ),
			'0.5'  => __( 'Halves (0.5, 1, 1.5 …)', 'mixmymeals' ),
			'1'    => __( 'Whole portions only', 'mixmymeals' ),
			'any'  => __( 'Any amount (e.g. 0.7)', 'mixmymeals' ),
		);
	}

	/**
	 * The step in force: 0.25, 0.5 or 1, or 0.0 for any amount.
	 *
	 * @return float
	 */
	public static function portion_step(): float {

		$stored = (string) get_option( self::PORTION_STEP_OPTION, self::PORTION_STEP_DEFAULT );
		$stored = isset( self::portion_steps()[ $stored ] ) ? $stored : self::PORTION_STEP_DEFAULT;

		return 'any' === $stored ? 0.0 : (float) $stored;
	}

	/**
	 * Sanitiser of the step setting.
	 *
	 * @param mixed $input Posted value.
	 * @return string
	 */
	public static function sanitize_portion_step( $input ): string {

		$input = (string) $input;

		return isset( self::portion_steps()[ $input ] ) ? $input : self::PORTION_STEP_DEFAULT;
	}

	/**
	 * A number of portions as entered: a decimal comma is fine, it is
	 * snapped to the step in force (never below one step), and nothing,
	 * zero, a negative or more than PORTIONS_MAX is null — "not stated".
	 * Not eating a meal is said by not ticking it, not by a zero.
	 *
	 * @param mixed $raw  Value.
	 * @param bool  $snap Snap to the step; reads leave stored values alone,
	 *                    so changing the setting rewrites nothing.
	 * @return float|null
	 */
	public static function normalise_portion( $raw, bool $snap = true ): ?float {

		if ( null === $raw || is_array( $raw ) ) {
			return null;
		}

		$raw = str_replace( ',', '.', trim( (string) $raw ) );

		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return null;
		}

		$value = (float) $raw;

		if ( $value <= 0 || $value > self::PORTIONS_MAX ) {
			return null;
		}

		$step = $snap ? self::portion_step() : 0.0;

		if ( $step > 0 ) {
			$value = max( $step, round( $value / $step ) * $step );
		}

		return round( $value, 3 );
	}

	/**
	 * How many portions each eater of a meal eats: their own figure for the
	 * meal where it is a valid one, else what the person usually eats.
	 *
	 * @param array    $given  Raw per-meal figures, id => portions.
	 * @param string[] $eaters Who eats the meal (clean_eaters()).
	 * @return array<string,float>
	 */
	public function resolve_portions( array $given, array $eaters ): array {

		$usual = array_column( $this->eaters_raw(), 'portions', 'id' );
		$out   = array();

		foreach ( $eaters as $id ) {
			$out[ $id ] = self::normalise_portion( $given[ $id ] ?? null, false )
				?? (float) ( $usual[ $id ] ?? self::DEFAULT_PORTION );
		}

		return $out;
	}

	/**
	 * The per-meal figures worth storing: valid, snapped, only for people
	 * who eat the meal, and only where they differ from what that person
	 * usually eats — so changing the person's usual amount reaches every
	 * meal that never said otherwise.
	 *
	 * @param mixed    $given  Raw id => portions (or a JSON object string).
	 * @param string[] $eaters Who eats the meal.
	 * @return array<string,float>
	 */
	public function clean_portion_overrides( $given, array $eaters ): array {

		if ( is_string( $given ) ) {
			$given = json_decode( $given, true );
		}

		$usual = array_column( $this->eaters_raw(), 'portions', 'id' );
		$out   = array();

		foreach ( (array) $given as $id => $raw ) {
			$id    = sanitize_key( (string) $id );
			$value = self::normalise_portion( $raw );

			if ( null !== $value && in_array( $id, $eaters, true ) && abs( $value - (float) ( $usual[ $id ] ?? self::DEFAULT_PORTION ) ) > 0.0001 ) {
				$out[ $id ] = $value;
			}
		}

		return $out;
	}

	/**
	 * A number of portions as printed: "1", "0,5", "1,25".
	 *
	 * @param float $portions Portions.
	 * @return string
	 */
	public static function format_portions( float $portions ): string {

		$decimals = abs( $portions - round( $portions ) ) < 0.0001 ? 0 : ( abs( $portions * 2 - round( $portions * 2 ) ) < 0.0001 ? 1 : 2 );

		return number_format_i18n( $portions, $decimals );
	}

	public function get_id(): int {
		return $this->post_id;
	}

	/**
	 * The plan's public number: its post ID with a leading "#" ("#4812").
	 *
	 * No thousands separator — "#4.812" reads as two numbers, and the
	 * number is what somebody types to find the plan again. It is the post
	 * ID and nothing else, so it shares WordPress's counter with every
	 * other post: plan numbers grow with gaps, never one by one.
	 *
	 * @param int $plan_id Meal plan post ID.
	 * @return string
	 */
	public static function number_label( int $plan_id ): string {
		return '#' . $plan_id;
	}

	/**
	 * Names a plan after its own number ("Essensplan #4812") — the title
	 * of a plan saved from the planner. Only possible once the post exists,
	 * since the number is its ID, so the plan is created first and renamed
	 * here. A published plan gets the matching slug at once; a draft keeps
	 * none, and WordPress derives it from this title when it is published.
	 *
	 * @return void
	 */
	public function apply_number_title(): void {

		/* translators: %s: the plan's number with its leading "#", e.g. "#4812". */
		$title = sprintf( __( 'Meal Plan %s', 'mixmymeals' ), self::number_label( $this->post_id ) );

		$update = array(
			'ID'         => $this->post_id,
			'post_title' => $title,
		);

		if ( 'publish' === get_post_status( $this->post_id ) ) {
			$update['post_name'] = sanitize_title( $title );
		}

		wp_update_post( $update );
	}

	/**
	 * @throws \Exception On post creation failure.
	 */
	public static function create( string $title, string $status = 'draft', string $content = '' ): self {
		$post_id = wp_insert_post(
			array(
				'post_type'    => 'mmm_meal_plan',
				'post_title'   => sanitize_text_field( $title ),
				'post_status'  => $status,
				'post_content' => wp_kses_post( $content ),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			throw new \Exception( esc_html( $post_id->get_error_message() ) );
		}

		return new self( $post_id );
	}

	// ---------------------------
	// New Getter / Setter for Start & End Day (1–7)
	// ---------------------------

	/**
	 * Retrieves all meal plans.
	 *
	 * @return WP_Post[] Array of meal plan posts.
	 */
	/** @return WP_Post[] */
	public static function get_all_meal_plans(): array {
		return get_posts(
			array(
				'post_type'      => 'mmm_meal_plan',
				'posts_per_page' => -1,
				'nopaging'       => true,
				'post_status'    => 'publish',
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
	}

	/**
	 * Returns the meal plan that is active today (based on weekday).
	 *
	 * 1 = Monday, ... 7 = Sunday
	 *
	 * @return int The ID of the current plan or 0 if none is active.
	 */
	public static function get_current_plan_id(): int {

		$today_num = intval( gmdate( 'N' ) ); // 1=Mon … 7=Sun

		$plans = get_posts(
			array(
				'post_type'      => 'mmm_meal_plan',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		foreach ( $plans as $plan_id ) {

			$plan = new self( $plan_id );

			$start = $plan->get_start_day();
			$end   = $plan->get_end_day();

			// Normal case: e.g. 2–5
			if ( $start <= $end ) {
				if ( $today_num >= $start && $today_num <= $end ) {
					return $plan_id;
				}
			}

			// Across midnight: e.g. 6–2 (Sat–Tue)
			if ( $start > $end ) {
				if ( $today_num >= $start || $today_num <= $end ) {
					return $plan_id;
				}
			}
		}

		return 0;
	}

	/**
	 * Returns the start day of the plan.
	 *
	 * 1 = Monday … 7 = Sunday
	 *
	 * @return int The start day.
	 */
	public function get_start_day(): int {

		// A plan derived from a saved one keeps that plan's span.
		if ( null !== $this->rows && $this->post_id <= 0 ) {
			return 1;
		}

		$day = get_post_meta( $this->post_id, 'start_day', true );

		return $day ? absint( $day ) : 1; // Default: Monday
	}

	/**
	 * Returns the end day of the plan.
	 *
	 * 1 = Monday … 7 = Sunday
	 *
	 * @return int The end day.
	 */
	public function get_end_day(): int {

		if ( null !== $this->rows && $this->post_id <= 0 ) {
			return 7;
		}

		$day = get_post_meta( $this->post_id, 'end_day', true );

		return $day ? absint( $day ) : 7; // Default: Sunday
	}

	// ---------------------------
	// Static Helpers
	// ---------------------------

	/**
	 * Sets the start day of the plan.
	 *
	 * @param int $day The start day (1–7).
	 *
	 * @return void
	 */
	public function set_start_day( int $day ): void {
		update_post_meta(
			$this->post_id,
			'start_day',
			max( 1, min( 7, intval( $day ) ) )
		);
	}
	// ---------------------------
	// External author (author box)
	// ---------------------------

	/**
	 * Author box accessors. Thin delegates to Mixmymeals_Post_Meta, which
	 * holds the storage and admin fields shared with recipes; the card itself
	 * is rendered by the author-box shortcodes.
	 *
	 * @return string
	 */
	public function get_author_name(): string {
		return Mixmymeals_Post_Meta::get_author_name( $this->post_id );
	}

	/**
	 * Free-form description shown in the author box (limited HTML allowed).
	 *
	 * @return string
	 */
	public function get_author_text(): string {
		return Mixmymeals_Post_Meta::get_author_text( $this->post_id );
	}

	/**
	 * Link target of the author box, or '' when none is set.
	 *
	 * @return string
	 */
	public function get_author_url(): string {
		return Mixmymeals_Post_Meta::get_author_url( $this->post_id );
	}

	/**
	 * Label for the author link, defaulting to the link's host.
	 *
	 * @return string
	 */
	public function get_author_link_text(): string {
		return Mixmymeals_Post_Meta::get_author_link_text( $this->post_id );
	}

	/**
	 * Whether the author link should carry rel="nofollow".
	 *
	 * @return bool
	 */
	public function get_author_nofollow(): bool {
		return Mixmymeals_Post_Meta::get_author_nofollow( $this->post_id );
	}

	/**
	 * Social/contact addresses of the external author.
	 *
	 * @return string[]
	 */
	public function get_author_social(): array {
		return Mixmymeals_Post_Meta::get_author_social( $this->post_id );
	}

	/**
	 * Attachment ID of the external author's profile picture, 0 when none.
	 *
	 * @return int
	 */
	public function get_author_image_id(): int {
		return Mixmymeals_Post_Meta::get_author_image_id( $this->post_id );
	}

	/**
	 * URL of the external author's profile picture, '' when none.
	 *
	 * @return string
	 */
	public function get_author_image_url(): string {
		return Mixmymeals_Post_Meta::get_author_image_url( $this->post_id );
	}

	/**
	 * All stored author-box fields, raw as saved.
	 *
	 * @return array
	 */
	public function get_author_box(): array {
		return Mixmymeals_Post_Meta::get_author_data( $this->post_id );
	}

	/**
	 * Stores the author box fields.
	 *
	 * @param array $data name, text, url, link_text, nofollow, social.
	 * @return void
	 */
	public function set_author_box( array $data ): void {
		Mixmymeals_Post_Meta::save_author_data( $this->post_id, $data );
	}

	// ---------------------------
	// Meal Handling
	// ---------------------------

	/**
	 * Sets the end day of the plan.
	 *
	 * @param int $day The end day (1–7).
	 *
	 * @return void
	 */
	public function set_end_day( int $day ): void {
		update_post_meta(
			$this->post_id,
			'end_day',
			max( 1, min( 7, intval( $day ) ) )
		);
	}

	/**
	 * Counts the number of meals in the plan.
	 *
	 * @return int The number of meals.
	 */
	public function count_meals(): int {
		$meal_count = get_posts(
			array(
				'post_type'      => 'mmm_meal',
				'post_parent'    => $this->post_id,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
			)
		);

		return is_array( $meal_count ) ? count( $meal_count ) : 0;
	}

	/**
	 * Sets the meal plan status to draft.
	 *
	 * @return int|WP_Error Post ID on success, WP_Error on failure.
	 */
	/** @return int|WP_Error Post ID on success. */
	public function set_to_draft(): int|WP_Error {
		return wp_update_post(
			array(
				'ID'          => $this->post_id,
				'post_status' => 'draft',
			)
		);
	}

	/**
	 * Returns the number of days in the meal plan
	 * based on start day (1–7) and end day (1–7).
	 *
	 * Examples:
	 * start=1, end=5 → 5 days
	 * start=5, end=2 → 5 days (Fri–Tue)
	 *
	 * @return int Number of days in the plan.
	 */
	public function count_days(): int {

		$start = $this->get_start_day();
		$end   = $this->get_end_day();

		// Normal case: e.g. 1–5
		if ( $start <= $end ) {
			return ( $end - $start ) + 1;
		}

		// Overflow case: e.g. 5–2 (Fri → Sat → Sun → Mon → Tue)
		return ( 7 - $start + 1 ) + $end;
	}

	/**
	 * Returns the range of days in the plan.
	 *
	 * @return int[] Array of day numbers (1–7).
	 */
	public function get_day_range(): array {
		$start = absint( $this->get_start_day() );
		$end   = absint( $this->get_end_day() );

		$days = array();

		if ( $start <= $end ) {
			// Example: 3–6 → 3,4,5,6
			for ( $d = $start; $d <= $end; $d++ ) {
				$days[] = $d;
			}
		} else {
			// Example: 5–2 → 5,6,7,1,2
			for ( $d = $start; $d <= 7; $d++ ) {
				$days[] = $d;
			}
			for ( $d = 1; $d <= $end; $d++ ) {
				$days[] = $d;
			}
		}

		return $days;
	}

	/**
	 * Checks if the meal plan contains a specific weekday.
	 *
	 * @param int $weekday The day to check (1–7).
	 *
	 * @return bool True if the plan contains the weekday, false otherwise.
	 */
	public function contains_weekday( int $weekday ): bool {

		$start = absint( $this->get_start_day() );
		$end   = absint( $this->get_end_day() );

		// Prevent invalid input
		if ( $weekday < 1 || $weekday > 7 ) {
			return false;
		}

		// Plan does not cross Sunday
		// Example: Start=2, End=5 → valid: 2,3,4,5
		if ( $start <= $end ) {
			return ( $weekday >= $start && $weekday <= $end );
		}

		// Plan crosses Sunday
		// Example: Start=6, End=2 → valid: 6,7,1,2
		return ( $weekday >= $start || $weekday <= $end );
	}

	/**
	 * Returns true if the plan contains at least one meal of the given type.
	 *
	 * @param string $type One of: breakfast, lunch, dinner, snack, other.
	 * @return bool
	 */
	public function contains_meal_type( string $type ): bool {
		foreach ( $this->get_meals() as $meal_post ) {
			$meal = new Mixmymeals_Meal( $meal_post->ID );
			if ( $meal->get_type() === $type ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns the servings range string for the plan.
	 * Example: "2–4 servings" or "2 servings" (format_servings()).
	 *
	 * @return string The servings range string.
	 */
	public function get_servings_range_string(): string {

		$servings = array();

		// From the rows, so a plan built from rows states what it holds.
		foreach ( $this->get_meal_rows() as $row ) {
			$val = (float) $row['servings'];
			if ( $val > 0 ) {
				$servings[] = $val;
			}
		}

		if ( empty( $servings ) ) {
			return '';
		}

		return self::format_servings( min( $servings ), max( $servings ) );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Servings on the plan page: ?mmm_persons_to_add
	 * ---------------------------------------------------------------------
	 *
	 * Every meal stores its own servings, so a plan can feed three on Monday
	 * and nine on Wednesday. The plan page lets a reader shop for more or
	 * fewer people by adding the same number to every meal — a difference,
	 * not a factor: "one more person" is one more serving at each meal, which
	 * a factor turns into half a serving at breakfast and two at the party
	 * dinner. Nothing is stored; the address carries the choice.
	 */

	/**
	 * The query parameter carrying the reader's choice: how many people to
	 * add to every meal, "1" or "-2". Always a difference, never a count —
	 * the name says so, and a count means nothing on a plan feeding three on
	 * Monday and nine on Wednesday. Prefixed like everything of this plugin
	 * that lives in a shared namespace.
	 *
	 * @var string
	 */
	const SERVINGS_QUERY_VAR = 'mmm_persons_to_add';

	/**
	 * How many people the page may add to every meal.
	 *
	 * @var int
	 */
	const SERVINGS_OFFSET_MAX = 20;

	/**
	 * The most servings an addition takes one meal to. A meal already stored
	 * above it keeps its own number: the cap limits what a reader adds, it
	 * never cuts what the plan says.
	 *
	 * @var int
	 */
	const SERVINGS_MEAL_MAX = 50;

	/**
	 * The plan with the same number added to every meal's servings.
	 *
	 * The one place that difference is applied. The shopping list, the
	 * Bring! view, the meal pages and the planner hand-over all ask this and
	 * then read the result with the methods they would read the saved plan
	 * with — calc_shopping_list() first of all, so packs and unit divisors
	 * are rounded once over the new total, as for any plan.
	 *
	 * Each meal keeps at least one serving, whatever is taken away, and an
	 * addition stops at SERVINGS_MEAL_MAX. The result is a plan of rows
	 * (from_meal_rows()) that keeps this plan's ID, so its title, address and
	 * span stay the plan's. Nothing is written.
	 *
	 * @param int $offset Servings to add to every meal; negative to take away.
	 * @return self
	 */
	public function with_servings_offset( int $offset ): self {

		$rows = array();

		foreach ( $this->get_meal_rows() as $row ) {

			$servings = (float) $row['servings'];
			// Fewer people at the table, never fewer servings than the
			// listed eaters eat (min_servings()).
			$shown = max( (float) ( $row['min_servings'] ?? 1 ), $servings + $offset );

			if ( $offset > 0 ) {
				$shown = min( $shown, max( $servings, (float) self::SERVINGS_MEAL_MAX ) );
			}

			$row['servings'] = self::servings_value( $shown );
			$rows[]          = $row;
		}

		$plan          = self::from_meal_rows( $rows, $this->eaters_raw() );
		$plan->post_id = $this->post_id;

		return $plan;
	}

	/**
	 * The servings every meal of the plan shares, or 0 when they differ (or
	 * there are no meals). Decides whether the field reads "for − 4 +
	 * servings" or "servings: − ±0 + at every meal".
	 *
	 * @return int|float
	 */
	public function servings_base(): int|float {

		$servings = array_unique( array_map( static fn( $s ) => (string) self::servings_value( (float) $s ), array_column( $this->get_meal_rows(), 'servings' ) ) );

		return 1 === count( $servings ) ? self::servings_value( (float) reset( $servings ) ) : 0;
	}

	/**
	 * The differences the page offers: down to the point where every meal is
	 * at one serving — further changes nothing — and up to
	 * SERVINGS_OFFSET_MAX.
	 *
	 * @return array{min:int, max:int}
	 */
	public function servings_offset_bounds(): array {

		$rows = $this->get_meal_rows();
		$room = array();

		// How far each meal can go down before it reaches its floor; the
		// meal with the most room decides where taking away stops changing
		// anything (one serving for a plan without people, as before).
		foreach ( $rows as $row ) {
			$room[] = (float) ( $row['min_servings'] ?? 1 ) - (float) $row['servings'];
		}

		// Whole differences only: −1 still takes a meal of 2,75 with a
		// floor of 2 down to its floor, so the bound rounds away from zero.
		return array(
			'min' => $room ? min( 0, (int) floor( round( min( $room ), 3 ) ) ) : 0,
			'max' => $rows ? self::SERVINGS_OFFSET_MAX : 0,
		);
	}

	/**
	 * The raw ?mmm_persons_to_add value of the current request, '' when
	 * there is none.
	 *
	 * The one place the parameter is read. Untrimmed: a hand-typed "+" in a
	 * query string arrives as a space. parse_servings_value() accepts nothing
	 * but a sign and digits, which is the sanitising.
	 *
	 * @return string
	 */
	public static function requested_servings_raw(): string {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only view parameter, validated by parse_servings_value().
		$raw = isset( $_GET[ self::SERVINGS_QUERY_VAR ] ) ? wp_unslash( $_GET[ self::SERVINGS_QUERY_VAR ] ) : '';

		return is_string( $raw ) ? substr( $raw, 0, 8 ) : '';
	}

	/**
	 * Turns a ?mmm_persons_to_add value into the difference to add to every
	 * meal.
	 *
	 * The one place the value is checked, for the page, the AJAX answer and
	 * the planner hand-over alike. "1", "+1" (the "+" may arrive decoded as a
	 * space), "-2" and "−2" (U+2212) are differences; anything else — text, a
	 * difference outside servings_offset_bounds() — is null, and the page
	 * shows the plan as stored.
	 *
	 * @param string $raw The parameter as sent.
	 * @return int|null
	 */
	public function parse_servings_value( string $raw ): ?int {

		if ( '' === $raw || ! preg_match( '/^([+ \-]|\x{2212})?(\d{1,3})$/u', $raw, $m ) ) {
			return null;
		}

		$sign   = $m[1] ?? '';
		$offset = ( '-' === $sign || "\u{2212}" === $sign ) ? - (int) $m[2] : (int) $m[2];
		$bounds = $this->servings_offset_bounds();

		return ( $offset >= $bounds['min'] && $offset <= $bounds['max'] ) ? $offset : null;
	}

	/**
	 * The difference the current request asks for on this plan; 0 when it
	 * asks for none or for something invalid.
	 *
	 * @return int
	 */
	public function requested_servings_offset(): int {

		return (int) $this->parse_servings_value( self::requested_servings_raw() );
	}

	/**
	 * Whether the current request carries ?mmm_persons_to_add at all —
	 * valid or not.
	 * Such a page is one reader's question and gets noindex.
	 *
	 * @return bool
	 */
	public static function has_servings_param(): bool {

		return '' !== self::requested_servings_raw();
	}

	/**
	 * How a difference is written into an address: "1", "-2"; '' for none.
	 * No "+": in a query string it is read back as a space.
	 *
	 * @param int $offset Difference.
	 * @return string
	 */
	public function servings_query_value( int $offset ): string {

		return 0 === $offset ? '' : (string) $offset;
	}

	/**
	 * Adds ?mmm_persons_to_add for a difference to an address — or removes
	 * it for 0.
	 *
	 * @param string $url    Address.
	 * @param int    $offset Difference.
	 * @return string
	 */
	public function add_servings_arg( string $url, int $offset ): string {

		$value = $this->servings_query_value( $offset );

		if ( '' === $value ) {
			return remove_query_arg( self::SERVINGS_QUERY_VAR, $url );
		}

		return add_query_arg( self::SERVINGS_QUERY_VAR, rawurlencode( $value ), $url );
	}

	/**
	 * The servings per weekday, lowest and highest, in the plan's own order.
	 * Meals without a day are under 0, last.
	 *
	 * @return array<int, array{min:int|float, max:int|float}>
	 */
	public function servings_by_day(): array {

		$found = array();

		foreach ( $this->get_meal_rows() as $row ) {

			$day      = (int) $row['day'];
			$day      = ( $day >= 1 && $day <= 7 ) ? $day : 0;
			$servings = self::servings_value( (float) $row['servings'] );

			$found[ $day ] = isset( $found[ $day ] )
				? array(
					'min' => min( $found[ $day ]['min'], $servings ),
					'max' => max( $found[ $day ]['max'], $servings ),
				)
				: array(
					'min' => $servings,
					'max' => $servings,
				);
		}

		$out = array();

		foreach ( self::order_days( array_keys( $found ), array_map( 'intval', $this->get_day_range() ) ) as $day ) {
			if ( 0 !== $day ) {
				$out[ $day ] = $found[ $day ];
			}
		}

		if ( isset( $found[0] ) ) {
			$out[0] = $found[0];
		}

		return $out;
	}

	/**
	 * What a difference actually does to each meal, each day and the plan:
	 * the servings shown minus the servings stored. Not simply the offset,
	 * because a meal never drops below one — "−5" takes a meal of three to
	 * one, which is −2 for that meal.
	 *
	 * The plan page prints the stored servings and appends this ("3 Portionen
	 * +1"), so a reader sees both what the plan says and what the list is
	 * now for.
	 *
	 * @param int $offset Difference, as from requested_servings_offset().
	 * @return array{meals:array<int,int|float>, days:array<int,array{min:int|float,max:int|float}>, plan:array{min:int|float,max:int|float}}
	 *         Per meal ID; per weekday (0 for meals without one) and for the
	 *         whole plan the lowest and highest change.
	 */
	public function servings_changes( int $offset ): array {

		$out = array(
			'meals' => array(),
			'days'  => array(),
			'plan'  => array(
				'min' => 0,
				'max' => 0,
			),
		);

		$stored = $this->get_meal_rows();
		$shown  = $this->with_servings_offset( $offset )->get_meal_rows();
		$by_id  = array_column( $shown, 'servings', 'meal_id' );
		$first  = true;

		foreach ( $stored as $i => $row ) {

			// Rows a derived plan dropped (a recipe gone) have no change.
			$now = $row['meal_id'] > 0 ? ( $by_id[ $row['meal_id'] ] ?? null ) : ( $shown[ $i ]['servings'] ?? null );
			if ( null === $now ) {
				continue;
			}

			$delta = self::servings_value( (float) $now - (float) $row['servings'] );
			$day   = (int) $row['day'];
			$day   = ( $day >= 1 && $day <= 7 ) ? $day : 0;

			if ( $row['meal_id'] > 0 ) {
				$out['meals'][ (int) $row['meal_id'] ] = $delta;
			}

			$out['days'][ $day ] = isset( $out['days'][ $day ] )
				? array(
					'min' => min( $out['days'][ $day ]['min'], $delta ),
					'max' => max( $out['days'][ $day ]['max'], $delta ),
				)
				: array(
					'min' => $delta,
					'max' => $delta,
				);

			$out['plan'] = $first
				? array(
					'min' => $delta,
					'max' => $delta,
				)
				: array(
					'min' => min( $out['plan']['min'], $delta ),
					'max' => max( $out['plan']['max'], $delta ),
				);
			$first       = false;
		}

		return $out;
	}

	/**
	 * A change as it is appended to a number of servings: "+1", "−2"
	 * (U+2212, the minus a column of figures uses), '' for none. Where the
	 * meals behind one figure changed by different amounts — only the floor
	 * of one serving does that — the range, "−3 … −1".
	 *
	 * @param float $min Lowest change.
	 * @param float $max Highest change.
	 * @return string
	 */
	public static function format_servings_delta( float $min, float $max ): string {

		$one = static function ( float $d ): string {
			if ( abs( $d ) < 0.0001 ) {
				return '±0';
			}
			return ( $d > 0 ? '+' : "\u{2212}" ) . self::format_portions( abs( $d ) );
		};

		if ( abs( $min ) < 0.0001 && abs( $max ) < 0.0001 ) {
			return '';
		}

		return abs( $min - $max ) < 0.0001 ? $one( $min ) : $one( $min ) . ' … ' . $one( $max );
	}

	/**
	 * "4 servings", or "2–4 servings" where meals differ — what is cooked,
	 * for the hero's chip and the day heads alike. Not people: since a plan
	 * can list its eaters, servings and people are two numbers (see
	 * min_servings()), and people are said by format_people().
	 *
	 * @param float $min Lowest servings.
	 * @param float $max Highest servings.
	 * @return string
	 */
	public static function format_servings( float $min, float $max ): string {

		if ( abs( $min - $max ) < 0.0001 ) {
			/* translators: %s: number of servings. */
			return sprintf( _n( '%s serving', '%s servings', self::servings_plural_n( $max ), 'mixmymeals' ), self::format_portions( $max ) );
		}

		/* translators: 1: lowest, 2: highest number of servings. */
		return sprintf( __( '%1$s–%2$s servings', 'mixmymeals' ), self::format_portions( $min ), self::format_portions( $max ) );
	}

	/**
	 * The number _n() chooses the plural form of "servings" by: the count
	 * itself where whole, else one that is plural ("1,5 Portionen",
	 * "0,5 Portionen").
	 *
	 * @param float $servings Servings.
	 * @return int
	 */
	public static function servings_plural_n( float $servings ): int {

		$value = self::servings_value( $servings );

		return is_int( $value ) ? $value : 2;
	}

	/**
	 * "4 people" — the eaters of a plan or planner, never servings
	 * (format_servings()).
	 *
	 * @param int $min Lowest count.
	 * @param int $max Highest count.
	 * @return string
	 */
	public static function format_people( int $min, int $max ): string {

		if ( $min === $max ) {
			/* translators: %s: number of people. */
			return sprintf( _n( '%s person', '%s people', $max, 'mixmymeals' ), number_format_i18n( $max ) );
		}

		/* translators: 1: lowest, 2: highest number of people. */
		return sprintf( __( '%1$s–%2$s people', 'mixmymeals' ), number_format_i18n( $min ), number_format_i18n( $max ) );
	}

	/**
	 * Retrieves all meals belonging to this meal plan.
	 *
	 * @return WP_Post[] Array of meal posts.
	 */
	/** @return WP_Post[] */
	public function get_meals(): array {

		/*
		 * Held for the request. calc_nutrition_by_day() asks once per plan day
		 * and calc_nutrition() reloads the whole list each time, filtering by
		 * day only afterwards — so a seven-day plan ran this unbounded query
		 * seven times for one figure, and the plan page, the PDF, the
		 * subscription mail and the product comparison each ask for that figure
		 * in turn.
		 *
		 * Emptied again whenever a meal is written — see register_meal_cache().
		 * A request that adds meals and then reads the plan is the normal shape
		 * of /meal-plans/build and of the cart, and without that it answered
		 * from the list it had loaded before the meals existed.
		 */
		// A plan made of rows has no posts, and post_parent 0 would match
		// every orphaned meal on the site.
		if ( null !== $this->rows || $this->post_id <= 0 ) {
			return array();
		}

		if ( isset( self::$meals_cache[ $this->post_id ] ) ) {
			return self::$meals_cache[ $this->post_id ];
		}

		self::$meals_cache[ $this->post_id ] = get_posts(
			array(
				'post_type'      => 'mmm_meal',
				'post_parent'    => $this->post_id,
				'post_status'    => 'publish',
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'posts_per_page' => -1,
			)
		);

		return self::$meals_cache[ $this->post_id ];
	}

	/**
	 * The plans whose meal list is already loaded this request.
	 *
	 * @var array<int, WP_Post[]>
	 */
	private static $meals_cache = array();

	/**
	 * Watches every event that can change a plan's meal list.
	 *
	 * Attached once per request from mixmymeals.php, like
	 * Mixmymeals_Recipe::register_cook_count() — meals are created from the
	 * REST builder, the cart and wp-admin alike, so the only place that sees
	 * all of them is the hook.
	 *
	 * @return void
	 */
	public static function register_meal_cache(): void {

		foreach ( array( 'wp_after_insert_post', 'before_delete_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush_meals_cache' ), 10, 1 );
		}
	}

	/**
	 * Drops the memoised meal list of the plan this post belongs to.
	 *
	 * @param int $post_id The post that was written or removed.
	 * @return void
	 */
	public static function flush_meals_cache( $post_id ): void {

		$post = get_post( (int) $post_id );

		if ( ! $post ) {
			return;
		}

		if ( 'mmm_meal' === $post->post_type ) {
			unset( self::$meals_cache[ (int) $post->post_parent ] );
			return;
		}

		if ( 'mmm_meal_plan' === $post->post_type ) {
			unset( self::$meals_cache[ (int) $post->ID ] );
		}
	}

	/**
	 * How the plan's thumbnail strip is filled. Read through thumbs_mode(),
	 * which validates against this list rather than trusting the stored value
	 * — an unknown mode would otherwise decide what a public page shows.
	 *
	 * @var string
	 */
	const THUMBS_MODE_OPTION = 'mixmymeals_plan_thumbs_mode';

	/**
	 * How many thumbnails at most; 0 means every one the mode produces.
	 *
	 * @var string
	 */
	const THUMBS_MAX_OPTION = 'mixmymeals_plan_thumbs_max';

	const THUMBS_MODE_DEFAULT = 'one_per_day';
	const THUMBS_MAX_DEFAULT  = 7;

	/**
	 * The modes and their labels, in the order the setting offers them.
	 *
	 * @return array<string,string>
	 */
	public static function thumbs_modes(): array {

		return array(
			'one_per_day' => __( 'One picture per plan day', 'mixmymeals' ),
			'all'         => __( 'Every recipe of the plan', 'mixmymeals' ),
			'off'         => __( 'No thumbnails', 'mixmymeals' ),
		);
	}

	/**
	 * The configured mode, or the default when nothing valid is stored.
	 *
	 * @return string
	 */
	public static function thumbs_mode(): string {

		$mode = (string) get_option( self::THUMBS_MODE_OPTION, self::THUMBS_MODE_DEFAULT );

		return isset( self::thumbs_modes()[ $mode ] ) ? $mode : self::THUMBS_MODE_DEFAULT;
	}

	/**
	 * The configured maximum. Zero is a real answer here — "show them all" —
	 * and not the absence of one, which is why it is not mapped to a default.
	 *
	 * @return int
	 */
	public static function thumbs_max(): int {
		return absint( get_option( self::THUMBS_MAX_OPTION, self::THUMBS_MAX_DEFAULT ) );
	}

	/**
	 * Whether meals with no weekday get a group of their own in the plan rail.
	 *
	 * @var string
	 */
	const UNDATED_SHOW_OPTION = 'mixmymeals_plan_undated_meals';

	/**
	 * What that group is called.
	 *
	 * @var string
	 */
	const UNDATED_LABEL_OPTION = 'mixmymeals_plan_undated_meals_label';

	/**
	 * Whether the rail shows meals that carry no weekday.
	 *
	 * On by default. A meal without a day is a meal somebody planned, and the
	 * rail used to drop it on the floor: it appeared in no day, in no total on
	 * the page, and nowhere else either — while still counting in the shopping
	 * list and the nutrition figures, which is the combination that makes a
	 * plan look wrong without saying why.
	 *
	 * @return bool
	 */
	public static function undated_meals_shown(): bool {
		return 'on' === (string) get_option( self::UNDATED_SHOW_OPTION, 'on' );
	}

	/**
	 * The heading of that group. Free text, because what it means depends on
	 * the plan: a standing breakfast, something cooked ahead, a spare meal.
	 *
	 * @return string
	 */
	public static function undated_meals_label(): string {

		$label = trim( (string) get_option( self::UNDATED_LABEL_OPTION, '' ) );

		return '' !== $label ? $label : __( 'No fixed day', 'mixmymeals' );
	}

	/**
	 * The recipes whose featured images make up this plan's thumbnail strip,
	 * in the order they are to be shown.
	 *
	 * Only recipes that actually carry a featured image take part. A strip is
	 * pictures, and a recipe without one has nothing to put in it — which is
	 * why there is no fallback to "the best recipe of that day regardless of
	 * image": the one that used to stand here could never reach the page, as
	 * the renderer dropped imageless recipes again a few lines further down.
	 *
	 * Days are walked in the plan's own order rather than by weekday number:
	 * a plan running Fri–Tue starts on Friday, where sorting the day keys put
	 * Monday first.
	 *
	 * A recipe appears at most once. In one_per_day mode a day whose best
	 * recipe is already on the strip moves on to its next one, so a dish
	 * cooked twice does not cost that second day its picture.
	 *
	 * @param string|null $mode 'one_per_day', 'all' or 'off'; the setting when null.
	 * @param int|null    $max  Maximum number of pictures, 0 for all; the setting when null.
	 * @return int[] Recipe post IDs.
	 */
	public function get_thumbnail_recipe_ids( ?string $mode = null, ?int $max = null ): array {

		$mode = null === $mode ? self::thumbs_mode() : $mode;
		$max  = null === $max ? self::thumbs_max() : max( 0, $max );

		if ( 'off' === $mode ) {
			return array();
		}

		$candidates = array();
		$order      = 0;

		foreach ( $this->get_meals() as $meal_post ) {

			$meal      = new Mixmymeals_Meal( $meal_post->ID );
			$recipe_id = (int) $meal->get_recipe_id();

			if ( $recipe_id <= 0 || ! Mixmymeals_Recipe::exists_by_id( $recipe_id ) ) {
				continue;
			}

			if ( ! get_post_thumbnail_id( $recipe_id ) ) {
				continue;
			}

			$recipe = new Mixmymeals_Recipe( $recipe_id );

			$candidates[ (int) $meal->get_day() ][] = array(
				'recipe_id' => $recipe_id,
				'priority'  => $recipe->get_priority(),
				'order'     => $order++,
			);
		}

		if ( ! $candidates ) {
			return array();
		}

		$days = self::order_days( array_keys( $candidates ), $this->get_day_range() );

		foreach ( $days as $day ) {
			// Lowest priority wins, ties go to the meal that comes first in
			// the plan, so the strip does not reshuffle between page loads.
			usort(
				$candidates[ $day ],
				static function ( array $a, array $b ): int {
					return array( $a['priority'], $a['order'] ) <=> array( $b['priority'], $b['order'] );
				}
			);
		}

		$picked = array();

		foreach ( $days as $day ) {
			foreach ( $candidates[ $day ] as $entry ) {

				if ( isset( $picked[ $entry['recipe_id'] ] ) ) {
					continue;
				}

				$picked[ $entry['recipe_id'] ] = true;

				if ( 'all' !== $mode ) {
					break;
				}
			}
		}

		$ids = array_keys( $picked );

		return $max > 0 ? array_slice( $ids, 0, $max ) : $ids;
	}

	/**
	 * Sorts the days meals were found on into the plan's own day sequence.
	 *
	 * A day outside the plan's range — a meal left behind after the range was
	 * narrowed, or one never assigned a day — keeps its place at the end
	 * instead of disappearing.
	 *
	 * @param int[] $present Days that carry meals.
	 * @param int[] $range   The plan's day range, in plan order.
	 * @return int[]
	 */
	private static function order_days( array $present, array $range ): array {

		$present = array_map( 'intval', $present );
		$ordered = array();

		foreach ( $range as $day ) {
			if ( in_array( (int) $day, $present, true ) ) {
				$ordered[] = (int) $day;
			}
		}

		foreach ( $present as $day ) {
			if ( ! in_array( $day, $ordered, true ) ) {
				$ordered[] = $day;
			}
		}

		return $ordered;
	}

	/**
	 * The nutrition keys every calculation in this plugin works with.
	 *
	 * @var string[]
	 */
	const NUTRITION_KEYS = array( 'calories', 'fat', 'saturates', 'carbs', 'protein', 'sugar', 'fiber', 'salt' );

	/**
	 * Reference intakes for an average adult, used to put a figure in context:
	 * "1 850 kcal" says little on its own, "93 % of the reference intake" says
	 * what it means.
	 *
	 * The figures are the customary reference values for an average adult, the
	 * same ones a supermarket label prints, so a recipe and a packet can be
	 * compared directly.
	 *
	 * They describe an average adult on 2 000 kcal, not the person reading
	 * them: actual needs vary with age, sex, weight and activity. Anything
	 * rendering them has to say so — see
	 * Mixmymeals_Meal_Plan::reference_intake_note(). Sites with a specific
	 * audience set their own on the Meal Plans tab (options
	 * mixmymeals_reference_intake_<key>, empty = this default) or via the
	 * filter below, which sees the settings already applied.
	 *
	 * @var array<string,float>
	 */
	const REFERENCE_INTAKE = array(
		'calories'  => 2000.0,
		'fat'       => 70.0,
		'saturates' => 20.0,
		'carbs'     => 260.0,
		'protein'   => 50.0,
		'sugar'     => 90.0,
		'fiber'     => 30.0,
		'salt'      => 6.0,
	);

	/**
	 * Option prefix of the site's own reference intakes, one per key.
	 *
	 * @var string
	 */
	const REFERENCE_INTAKE_OPTION_PREFIX = 'mixmymeals_reference_intake_';

	/**
	 * The reference intakes, filterable so a site aimed at a specific audience
	 * (sports nutrition, children's catering) can set its own.
	 *
	 * @return array<string,float>
	 */
	public static function reference_intake( string $profile = '' ): array {

		$profile = '' !== $profile ? $profile : self::$reference_profile;
		$values  = self::REFERENCE_INTAKE;

		foreach ( self::NUTRITION_KEYS as $key ) {
			$stored = (float) get_option( self::REFERENCE_INTAKE_OPTION_PREFIX . $key, '' );

			if ( $stored > 0 ) {
				$values[ $key ] = $stored;
			}
		}

		/*
		 * Another profile starts from the site's adult figures and replaces
		 * what its own group on the Meal Plans tab states. No such profile
		 * exists yet — the vocabulary is eater_profiles() — so this branch
		 * is the place its figures arrive, not a set of invented ones.
		 */
		if ( self::DEFAULT_PROFILE !== $profile && isset( self::eater_profiles()[ $profile ] ) ) {
			foreach ( self::NUTRITION_KEYS as $key ) {
				$stored = (float) get_option( self::reference_intake_profile_option( $profile, $key ), '' );

				if ( $stored > 0 ) {
					$values[ $key ] = $stored;
				}
			}
		}

		$values = (array) apply_filters( 'mixmymeals_reference_intake', $values, $profile );

		// A filter returning nonsense must not turn into a division by zero
		// wherever a percentage is worked out.
		foreach ( self::NUTRITION_KEYS as $key ) {
			$value = (float) ( $values[ $key ] ?? 0.0 );

			$values[ $key ] = $value > 0 ? $value : self::REFERENCE_INTAKE[ $key ];
		}

		return $values;
	}

	/**
	 * The profile reference_intake() answers for when it is not named —
	 * '' and DEFAULT_PROFILE are the adult. Set only for the length of
	 * with_reference_profile().
	 *
	 * @var string
	 */
	private static $reference_profile = self::DEFAULT_PROFILE;

	/**
	 * Option holding one reference figure of a profile other than the adult:
	 * mixmymeals_reference_intake_profile_<profile>_<key>.
	 *
	 * @param string $profile Profile slug.
	 * @param string $key     Nutrition key.
	 * @return string
	 */
	public static function reference_intake_profile_option( string $profile, string $key ): string {

		return self::REFERENCE_INTAKE_OPTION_PREFIX . 'profile_' . sanitize_key( $profile ) . '_' . $key;
	}

	/**
	 * Runs $callback with a person's profile in force for reference_intake().
	 *
	 * Every percentage, bar, rating and note reads reference_intake()
	 * without arguments, and they are called deep inside the renderers. Rather
	 * than threading a profile through each of them — and missing one — the
	 * renderer of one person's figures runs inside this, and all of them
	 * follow. Restored afterwards, also when the callback throws.
	 *
	 * @param string   $profile  Profile slug, from eater_profile().
	 * @param callable $callback What to run.
	 * @return mixed What the callback returns.
	 */
	public static function with_reference_profile( string $profile, callable $callback ) {

		$before                  = self::$reference_profile;
		self::$reference_profile = isset( self::eater_profiles()[ $profile ] ) ? $profile : self::DEFAULT_PROFILE;

		try {
			return $callback();
		} finally {
			self::$reference_profile = $before;
		}
	}

	/**
	 * Whether the intakes in force are the EU's for an average adult. Only
	 * then may a note call them that: a site that set 2 500 kcal or more
	 * protein compares with its own figures, and "an average adult
	 * (2 000 kcal)" beside them would be untrue.
	 *
	 * @return bool
	 */
	public static function reference_intake_is_default(): bool {

		$values = self::reference_intake();

		foreach ( self::NUTRITION_KEYS as $key ) {
			if ( abs( (float) $values[ $key ] - self::REFERENCE_INTAKE[ $key ] ) > 0.0001 ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Sanitises one reference-intake setting: a positive number, or '' for
	 * the default. A decimal comma is accepted.
	 *
	 * @param mixed $input Posted value.
	 * @return string
	 */
	public static function sanitize_reference_intake( $input ): string {

		$raw = str_replace( ',', '.', trim( (string) $input ) );

		return ( '' !== $raw && is_numeric( $raw ) && (float) $raw > 0 ) ? (string) (float) $raw : '';
	}

	/**
	 * What each reference figure is: a ceiling, a floor, or neither.
	 *
	 * The percentages were all printed the same way until 3.52.0, and that
	 * made two opposite statements look identical: 100 % of the salt figure is
	 * a day's *limit* reached, 100 % of the fibre figure is a day's *target*
	 * met. "Complete" is the natural reading of a percentage, which is exactly
	 * the wrong one for four of the eight.
	 *
	 * Energy and carbohydrate are neither — they describe an average adult's
	 * intake, and whether a given person should sit above or below it is not
	 * something a recipe plugin knows. Fat, saturates, sugars and salt are
	 * upper guides, protein and fibre lower ones; this follows the EU's
	 * reference intakes, which is where the figures themselves come from.
	 *
	 * @var array<string,string> Key => 'limit', 'target' or 'reference'.
	 */
	const NUTRITION_DIRECTIONS = array(
		'calories'  => 'reference',
		'fat'       => 'limit',
		'saturates' => 'limit',
		'carbs'     => 'reference',
		'sugar'     => 'limit',
		'fiber'     => 'target',
		'protein'   => 'target',
		'salt'      => 'limit',
	);

	/**
	 * Whether a figure's reference is a ceiling, a floor or neither.
	 *
	 * Filterable beside the figures themselves: a site that sets its own
	 * reference intakes may well mean something else by them — a sports diet
	 * treating carbohydrate as a target rather than a neutral reference, for
	 * one — and a figure whose direction it could not state would be printed
	 * with the wrong one.
	 *
	 * @param string $key Nutrition key.
	 * @return string 'limit', 'target' or 'reference'; 'reference' for
	 *                anything unknown, which is the claim that says least.
	 */
	public static function nutrition_direction( string $key ): string {

		$directions = (array) apply_filters( 'mixmymeals_nutrition_directions', self::NUTRITION_DIRECTIONS );
		$direction  = (string) ( $directions[ $key ] ?? 'reference' );

		return in_array( $direction, array( 'limit', 'target', 'reference' ), true ) ? $direction : 'reference';
	}

	/**
	 * A share of the reference intake as a cell prints it: the percentage and
	 * what it is a share of, with the direction in it — "23 % von max. 70 g",
	 * "40 % von Ziel 30 g", "20 % von 2.000 kcal".
	 *
	 * The cell says itself which way the figure points, because a percentage
	 * alone reads as "complete" — and 100 % of the salt guide is a limit
	 * reached, not a target met (see NUTRITION_DIRECTIONS). Until 3.59.0 this
	 * was "75 % · max." with a footnote explaining the abbreviation; readers
	 * did not get that far. 3.59.0 to 3.62 said "75 % der Höchstmenge", which
	 * was clear and too long for a tile; naming the reference figure itself
	 * is shorter and says more, and it follows the site's own intakes
	 * (reference_intake()).
	 *
	 * @param string $key     Nutrition key.
	 * @param float  $percent The percentage, as nutrition_percentages() gives it.
	 * @return string
	 */
	public static function format_nutrition_percentage( string $key, float $percent ): string {

		$value     = sprintf( '%d %%', (int) round( $percent ) );
		$reference = self::format_reference_value( $key, self::reference_intake()[ $key ] ?? 0.0 );

		switch ( self::nutrition_direction( $key ) ) {

			case 'limit':
				/* translators: 1: a percentage, e.g. "75 %"; 2: the daily maximum it is a share of, e.g. "70 g". */
				return sprintf( __( '%1$s of max. %2$s', 'mixmymeals' ), $value, $reference );

			case 'target':
				/* translators: 1: a percentage, e.g. "60 %"; 2: the daily target it is a share of, e.g. "30 g". */
				return sprintf( __( '%1$s of target %2$s', 'mixmymeals' ), $value, $reference );

			default:
				/* translators: 1: a percentage, e.g. "93 %"; 2: the daily reference it is a share of, e.g. "2,000 kcal". */
				return sprintf( _x( '%1$s of %2$s', 'share of the reference intake', 'mixmymeals' ), $value, $reference );
		}
	}

	/**
	 * An amount as a reference figure reads: with its unit and without
	 * trailing zeros — "70 g", "2,5 g", "2.000 kcal" — since "70,0 g" next to
	 * a percentage looks like a measurement rather than a guide.
	 *
	 * @param string $key   Nutrition key.
	 * @param float  $value Amount in g, or kcal for energy.
	 * @return string
	 */
	public static function format_reference_value( string $key, float $value ): string {

		$max      = 'calories' === $key ? 0 : self::nutrition_decimals( $key );
		$decimals = 0;

		while ( $decimals < $max && round( $value, $decimals ) !== round( $value, $max ) ) {
			++$decimals;
		}

		$number = number_format_i18n( round( $value, $max ), $decimals );

		return 'calories' === $key
			/* translators: %s: kilocalories. */
			? sprintf( __( '%s kcal', 'mixmymeals' ), $number )
			/* translators: %s: an amount in grams. */
			: sprintf( __( '%s g', 'mixmymeals' ), $number );
	}

	/**
	 * What a bar beside a share of the reference intake draws.
	 *
	 * For a target or a neutral figure, the share itself: more bar is closer
	 * to the reference. For a maximum (fat, saturates, sugars, salt) a bar
	 * filling up reads as progress — 69 % of the day's salt looked like an
	 * achievement — so it draws the room left up to the limit instead, and a
	 * limit that is exceeded gets the whole track, marked over. That way a
	 * long bar means the same thing in every row. The rule the PDF of
	 * MixMyMeals Printer introduced (2.0.1), here so the planner and the plan
	 * page draw the same bar.
	 *
	 * @param string $key     Nutrition key.
	 * @param float  $percent The share, as nutrition_percentages() gives it.
	 * @return array{fill:int, over:bool, room:int|null} `fill` is the width in
	 *               per cent; `room` the share still free below a maximum
	 *               (null for every other figure, and once it is exceeded).
	 */
	public static function nutrition_bar( string $key, float $percent ): array {

		$percent = (int) round( $percent );

		if ( 'limit' !== self::nutrition_direction( $key ) ) {
			return array(
				'fill' => min( 100, max( 0, $percent ) ),
				'over' => false,
				'room' => null,
			);
		}

		$over = $percent > 100;
		$room = max( 0, 100 - $percent );

		return array(
			'fill' => $over ? 100 : $room,
			'over' => $over,
			'room' => $over ? null : $room,
		);
	}

	/**
	 * The room a bar for a maximum draws, in the figure's own unit: "30,0 g
	 * left". The one wording for the planner's tiles and the Printer's PDF,
	 * which used to compute it each on its own.
	 *
	 * @param string $key     Nutrition key.
	 * @param float  $percent The share, as nutrition_percentages() gives it.
	 * @param float  $average The figure the share was taken of.
	 * @return string '' wherever nutrition_bar() has no room (not a maximum,
	 *                or exceeded).
	 */
	public static function nutrition_room_text( string $key, float $percent, float $average ): string {

		if ( null === self::nutrition_bar( $key, $percent )['room'] ) {
			return '';
		}

		$left = max( 0.0, (float) ( self::reference_intake()[ $key ] ?? 0 ) - $average );

		/* translators: %s: amount still unused below a daily maximum, e.g. "53,6 g". */
		return sprintf( __( '%s left', 'mixmymeals' ), self::format_nutrition_value( $key, $left ) );
	}

	/**
	 * The sentence that explains the inverted bars, wherever a maximum has one.
	 *
	 * @return string
	 */
	public static function nutrition_bar_note(): string {

		return __( 'For maximum amounts the bar shows how much is left up to the limit; once the limit is exceeded, the bar is full and highlighted.', 'mixmymeals' );
	}

	/**
	 * The wording that has to accompany any percentage of the reference intake,
	 * so a number never reads as personal dietary advice.
	 *
	 * Only that, since 3.59.0: which way a percentage points is said in the
	 * cell itself (format_nutrition_percentage()), so the note no longer has
	 * to explain an abbreviation.
	 *
	 * @return string
	 */
	public static function reference_intake_note(): string {

		$note = self::reference_intake_is_default()
			? __( 'Percentages refer to the reference intake of an average adult (2 000 kcal). Your own needs may differ.', 'mixmymeals' )
			/* translators: %s: energy of the reference intake per day, e.g. "2.500". */
			: sprintf( __( 'Percentages refer to a reference intake of %s kcal per day. Your own needs may differ.', 'mixmymeals' ), number_format_i18n( self::reference_intake()['calories'] ) );

		return (string) apply_filters( 'mixmymeals_reference_intake_note', $note );
	}

	/**
	 * Expresses nutrition figures as a percentage of the reference intake.
	 * Keys without a figure come back as 0.0, so callers can always index all
	 * seven.
	 *
	 * @param array<string,float> $nutrition Absolute figures (kcal and grams).
	 * @return array<string,float> Percentages, rounded to whole numbers.
	 */
	public static function nutrition_percentages( array $nutrition ): array {

		$reference = self::reference_intake();
		$out       = array();

		foreach ( self::NUTRITION_KEYS as $key ) {
			$value       = (float) ( $nutrition[ $key ] ?? 0.0 );
			$out[ $key ] = round( $value / $reference[ $key ] * 100 );
		}

		return $out;
	}

	/**
	 * Localised labels for the seven nutrition keys, in the order a food label
	 * lists them.
	 *
	 * @return array<string,string>
	 */
	public static function nutrition_labels(): array {

		return array(
			'calories'  => __( 'Energy', 'mixmymeals' ),
			'fat'       => __( 'Fat', 'mixmymeals' ),
			'saturates' => __( 'of which saturates', 'mixmymeals' ),
			'carbs'     => __( 'Carbohydrate', 'mixmymeals' ),
			'sugar'     => __( 'of which sugars', 'mixmymeals' ),
			'fiber'     => __( 'Fibre', 'mixmymeals' ),
			'protein'   => __( 'Protein', 'mixmymeals' ),
			'salt'      => __( 'Salt', 'mixmymeals' ),
		);
	}

	/**
	 * Formats one nutrition value with its unit: kcal for energy, grams for
	 * everything else. Salt gets two decimals because a meaningful salt figure
	 * lives in tenths of a gram, where 0 or 1 would be useless.
	 *
	 * @param string $key   Nutrition key.
	 * @param float  $value Absolute value.
	 * @return string
	 */
	public static function format_nutrition_value( string $key, float $value ): string {

		return self::nutrition_with_unit( $key, self::format_nutrition_number( $key, $value ) );
	}

	/**
	 * Two figures as a span with one unit, "1.800–2.700 kcal" — for what
	 * several people eat on one day. Where both ends print alike it is the
	 * single figure, exactly as format_nutrition_value() prints it.
	 *
	 * @param string $key Nutrition key.
	 * @param float  $min Lower end.
	 * @param float  $max Upper end.
	 * @return string
	 */
	public static function format_nutrition_range( string $key, float $min, float $max ): string {

		$low  = self::format_nutrition_number( $key, min( $min, $max ) );
		$high = self::format_nutrition_number( $key, max( $min, $max ) );

		return self::nutrition_with_unit( $key, $low === $high ? $high : $low . '–' . $high );
	}

	/**
	 * A figure's number as printed, without its unit.
	 *
	 * @param string $key   Nutrition key.
	 * @param float  $value Absolute value.
	 * @return string
	 */
	private static function format_nutrition_number( string $key, float $value ): string {

		return number_format_i18n( self::round_nutrition_value( $key, $value ), self::nutrition_decimals( $key ) );
	}

	/**
	 * A printed number with its unit: kcal for energy, grams otherwise.
	 *
	 * @param string $key    Nutrition key.
	 * @param string $number Number as printed (or a span of two).
	 * @return string
	 */
	private static function nutrition_with_unit( string $key, string $number ): string {

		if ( 'calories' === $key ) {
			/* translators: %s: kilocalories. */
			return sprintf( __( '%s kcal', 'mixmymeals' ), $number );
		}

		/* translators: %s: an amount in grams. */
		return sprintf( __( '%s g', 'mixmymeals' ), $number );
	}

	/**
	 * How many decimals a figure is printed with: none for energy, two for
	 * salt, one for everything else.
	 *
	 * @param string $key Nutrition key.
	 * @return int
	 */
	public static function nutrition_decimals( string $key ): int {

		if ( 'calories' === $key ) {
			return 0;
		}

		return 'salt' === $key ? 2 : 1;
	}

	/**
	 * A figure rounded the way format_nutrition_value() prints it.
	 *
	 * Anything that judges a figure — the traffic light — judges this, not
	 * the raw float: "3,0 g" with a threshold of "up to 3 g" must read low,
	 * and a 3.04 that rounds to it is, as far as any reader can tell, 3.
	 *
	 * @param string $key   Nutrition key.
	 * @param float  $value Figure.
	 * @return float
	 */
	public static function round_nutrition_value( string $key, float $value ): float {

		return round( $value, self::nutrition_decimals( $key ) );
	}

	/**
	 * Aggregates the plan's nutrition, optionally for a single plan weekday.
	 * The counterpart to calc_shopping_list() and deliberately built on the same
	 * per-serving figures the recipe pages and the PDF already use, so all views
	 * agree to the last kcal.
	 *
	 * Two figures are returned because they answer different questions:
	 *  - 'totals'     everything cooked, i.e. per-serving values times the meal's
	 *                 servings — what comes out of the kitchen.
	 *  - 'per_person' one serving of each meal — what a single person eats.
	 *
	 * @param int|null $day When set (1-7), only include meals on that plan
	 *                      weekday; otherwise the whole plan.
	 * `weight_person` is what those per-person figures weigh, in grams, so
	 * they can be brought to 100 g — see calc_nutrition_per_100g().
	 *
	 * @return array{totals:array<string,float>, per_person:array<string,float>, weight_person:float, servings:float, meals:int}
	 */
	public function calc_nutrition( ?int $day = null ): array {

		$result = array(
			'totals'        => array_fill_keys( self::NUTRITION_KEYS, 0.0 ),
			'per_person'    => array_fill_keys( self::NUTRITION_KEYS, 0.0 ),
			'weight_person' => 0.0,
			'servings'      => 0.0,
			'meals'         => 0,
		);

		foreach ( $this->get_meal_rows() as $row ) {

			if ( null !== $day && (int) $row['day'] !== $day ) {
				continue;
			}

			$recipe = self::row_recipe( $row );

			if ( ! $recipe->is_valid() ) {
				continue;
			}

			$per_serving   = $recipe->calculate_nutrition_per_serving();
			$meal_servings = max( 0.01, (float) $row['servings'] );
			// One portion per meal, unless the plan is one person's
			// (for_eater()) and they eat more or less of this one.
			$portion = (float) ( $row['portion'] ?? self::DEFAULT_PORTION );

			$result['servings']      += $meal_servings;
			$result['weight_person'] += (float) ( $per_serving['weight_per_serving'] ?? 0.0 ) * $portion;
			++$result['meals'];

			foreach ( self::NUTRITION_KEYS as $key ) {
				$value = (float) ( $per_serving[ $key ] ?? 0.0 );

				$result['totals'][ $key ]     += $value * $meal_servings;
				$result['per_person'][ $key ] += $value * $portion;
			}
		}

		return $result;
	}

	/**
	 * The plan's nutrition broken down by weekday, keyed by day number (1-7) in
	 * the plan's own order — so a plan running Friday to Tuesday starts at 5 and
	 * wraps around. Days without meals are present with zeroes, which keeps gaps
	 * in a plan visible instead of silently dropping them.
	 *
	 * @return array<int, array{totals:array<string,float>, per_person:array<string,float>, servings:float, meals:int}>
	 */
	public function calc_nutrition_by_day(): array {

		$by_day = array();

		foreach ( $this->get_day_range() as $day ) {
			$by_day[ (int) $day ] = $this->calc_nutrition( (int) $day );
		}

		return $by_day;
	}

	/**
	 * What one person eats on an average day of this plan.
	 *
	 * Averaged over the days that **carry meals**, not over the plan's length:
	 * a plan with two empty days would otherwise look far lighter than anything
	 * anyone eats.
	 *
	 * A day counts by its meals, not by its energy. Counting by energy — which
	 * this did until 3.12.2 — silently excluded days whose recipes carry no
	 * nutrition data yet, and that had two bad consequences. Filling in one
	 * recipe's figures could *lower* the reported daily average, because the
	 * divisor grew by a whole day while the sum grew by a little. And it made
	 * the divisor depend on the very number a product choice changes, so
	 * calc_product_impact() could promise a figure the plan would never reach:
	 * a day at zero kcal that a product lifts above zero joins the divisor, and
	 * the average moves non-linearly.
	 *
	 * The single implementation of that rule. It was written out four times —
	 * the plan's nutrition overview, the subscription mail, the PDF, and (with
	 * the wrong divisor) the product comparison — which is how the last of them
	 * came to print a different daily figure than the table two sections above
	 * it on the same page.
	 *
	 * @return array{average:array<string,float>, sum:array<string,float>, days:int}
	 *         The average per key, the totals it was divided from, and how many
	 *         days carried meals. Callers that need a minimum span before the
	 *         average says anything check `days`; the PDF prints `sum` as its
	 *         total row, which is why it is returned rather than recomputed.
	 */
	public function calc_nutrition_per_day_person(): array {

		$sum  = array_fill_keys( self::NUTRITION_KEYS, 0.0 );
		$days = 0;

		foreach ( $this->calc_nutrition_by_day() as $figures ) {

			if ( empty( $figures['meals'] ) ) {
				continue;
			}

			++$days;

			foreach ( self::NUTRITION_KEYS as $key ) {
				$sum[ $key ] += (float) ( $figures['per_person'][ $key ] ?? 0.0 );
			}
		}

		$average = array_fill_keys( self::NUTRITION_KEYS, 0.0 );

		if ( $days > 0 ) {
			foreach ( self::NUTRITION_KEYS as $key ) {
				$average[ $key ] = $sum[ $key ] / $days;
			}
		}

		return array(
			'average' => $average,
			'sum'     => $sum,
			'days'    => $days,
		);
	}

	/**
	 * The plan's figures per 100 g of what is eaten, for the traffic light.
	 *
	 * The weighted mix of every portion on the plan — one serving per meal,
	 * as calc_nutrition() counts per person — rather than an average of the
	 * recipes' own per-100 g figures, which would let a 30 g dip weigh as much
	 * as a 600 g stew. Null per figure while nothing on the plan weighs
	 * anything, so no light can be drawn from an empty plan.
	 *
	 * @return array<string,float|null>
	 */
	public function calc_nutrition_per_100g(): array {

		$figures = $this->calc_nutrition();
		$weight  = (float) $figures['weight_person'];
		$out     = array();

		foreach ( self::NUTRITION_KEYS as $key ) {
			$out[ $key ] = $weight > 0 ? $figures['per_person'][ $key ] / $weight * 100 : null;
		}

		return $out;
	}

	/**
	 * The meal types that make a whole day. A day planned with these three
	 * says what somebody eats that day; a day with one dinner says what they
	 * eat for dinner, and its protein is not a day's protein.
	 *
	 * @var string[]
	 */
	const WHOLE_DAY_MEAL_TYPES = array( 'breakfast', 'lunch', 'dinner' );

	/**
	 * Whether every day that carries meals carries a whole day's: breakfast,
	 * lunch and dinner. False while no day carries any.
	 *
	 * This is what decides whether "too little" may be said. A plan of
	 * dinners only is short of protein and fibre by construction, and calling
	 * that a shortfall would be a verdict on meals nobody planned.
	 *
	 * @return bool
	 */
	public function covers_whole_days(): bool {

		$types = $this->meal_types_by_day();

		if ( ! $types ) {
			return false;
		}

		foreach ( array_keys( $types ) as $day ) {
			if ( ! $this->is_whole_day( $day ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether one day carries breakfast, lunch and dinner.
	 *
	 * @param int $day Weekday, 1-7.
	 * @return bool
	 */
	public function is_whole_day( int $day ): bool {

		$present = $this->meal_types_by_day()[ $day ] ?? array();

		foreach ( self::WHOLE_DAY_MEAL_TYPES as $type ) {
			if ( empty( $present[ $type ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The meal types planned on each day of the plan's range that carries
	 * meals.
	 *
	 * @return array<int, array<string,bool>> Day => type => true.
	 */
	private function meal_types_by_day(): array {

		$types = array();
		$range = $this->get_day_range();

		foreach ( $this->get_meal_rows() as $row ) {
			if ( ! empty( $row['day'] ) && in_array( (int) $row['day'], $range, true ) ) {
				$types[ (int) $row['day'] ][ $row['type'] ] = true;
			}
		}

		return $types;
	}

	/**
	 * Option prefix of the day rating, one option per figure:
	 * `mixmymeals_day_rating_salt` and so on, holding `over` and/or `under`
	 * in per cent of the reference intake.
	 */
	const DAY_RATING_OPTION_PREFIX = 'mixmymeals_day_rating_';

	/**
	 * Where a day's average starts to be too much or too little, in per cent
	 * of the reference intake, before a site sets its own.
	 *
	 * The upper guides at their own 100 %: that is what the reference intake
	 * of fat, saturates, sugars and salt is. Energy gets ten per cent either
	 * way, because 2 000 kcal is an average adult, not the reader. Protein and
	 * fibre count as too little below 80 %, which leaves room for a day that
	 * is light without being short. Carbohydrate is neither.
	 *
	 * @var array<string, array{over?:float, under?:float}>
	 */
	const DAY_RATING_DEFAULTS = array(
		'calories'  => array(
			'over'  => 110.0,
			'under' => 90.0,
		),
		'fat'       => array( 'over' => 100.0 ),
		'saturates' => array( 'over' => 100.0 ),
		'sugar'     => array( 'over' => 100.0 ),
		'salt'      => array( 'over' => 100.0 ),
		'protein'   => array( 'under' => 80.0 ),
		'fiber'     => array( 'under' => 80.0 ),
	);

	/**
	 * Which ends a figure can be rated at, from its direction — the one
	 * source for which way a figure points: an upper guide can be too much,
	 * a lower guide too little, a neutral reference either.
	 *
	 * @param string $key Nutrition key.
	 * @return string[] Some of `over`, `under`.
	 */
	public static function day_rating_ends( string $key ): array {

		switch ( self::nutrition_direction( $key ) ) {

			case 'limit':
				return array( 'over' );

			case 'target':
				return array( 'under' );

			default:
				return array( 'over', 'under' );
		}
	}

	/**
	 * The day-rating thresholds in force, keyed by nutrition key; a figure or
	 * an end is missing when it is not rated.
	 *
	 * A never-saved option falls back to DAY_RATING_DEFAULTS, one saved empty
	 * is the site switching that end off — told apart by `false`, as the
	 * traffic light's options are.
	 *
	 * @return array<string, array{over?:float, under?:float}>
	 */
	public static function day_rating_thresholds(): array {

		$out = array();

		foreach ( self::NUTRITION_KEYS as $key ) {

			$stored = get_option( self::DAY_RATING_OPTION_PREFIX . $key, false );
			$pair   = false === $stored ? ( self::DAY_RATING_DEFAULTS[ $key ] ?? array() ) : ( is_array( $stored ) ? $stored : array() );

			foreach ( self::day_rating_ends( $key ) as $end ) {

				$value = $pair[ $end ] ?? '';

				if ( is_numeric( $value ) && (float) $value > 0 ) {
					$out[ $key ][ $end ] = (float) $value;
				}
			}
		}

		return (array) apply_filters( 'mixmymeals_day_rating_thresholds', $out );
	}

	/**
	 * Sanitiser for one day-rating option: both ends as strings, empty for
	 * off, so an emptied field survives the save as "off".
	 *
	 * @param mixed $input Posted value.
	 * @return array{over:string, under:string}
	 */
	public static function sanitize_day_rating( $input ): array {

		$input = is_array( $input ) ? $input : array();
		$out   = array();

		foreach ( array( 'over', 'under' ) as $end ) {
			$raw         = str_replace( ',', '.', trim( (string) ( $input[ $end ] ?? '' ) ) );
			$out[ $end ] = ( '' !== $raw && is_numeric( $raw ) && (float) $raw > 0 ) ? (string) (float) $raw : '';
		}

		if ( '' !== $out['over'] && '' !== $out['under'] && (float) $out['over'] <= (float) $out['under'] ) {
			add_settings_error(
				'mixmymeals_day_rating',
				'mixmymeals_day_rating_order',
				__( 'A day-rating limit for "too much" is not above the one for "too little"; a day can now be rated both ways.', 'mixmymeals' )
			);
		}

		return $out;
	}

	/**
	 * Rates a day's figures against the reference intake.
	 *
	 * "Too much" is said whenever a figure goes above its limit: a day of
	 * dinners only that is already over the salt guide is over it, and adding
	 * a breakfast will not bring it down.
	 *
	 * "Too little" only where the plan covers whole days
	 * (covers_whole_days()), and only for a figure the plan has data for
	 * throughout — a missing fibre value lowers the sum silently, and a
	 * shortfall the data invented is not a shortfall.
	 *
	 * Compared on whole per cent, as the reference-intake column prints it.
	 *
	 * @param array<string,float> $per_day    Figures per day and person.
	 * @param bool                $whole_days Whether "too little" may be said.
	 * @param string[]            $unreliable Keys some meal has no data for.
	 * @return array<string,string> Key => `over` or `under`; a figure in range
	 *                              or not rated is absent.
	 */
	public static function rate_day( array $per_day, bool $whole_days, array $unreliable = array() ): array {

		$percentages = self::nutrition_percentages( $per_day );
		$out         = array();

		foreach ( self::day_rating_thresholds() as $key => $ends ) {

			if ( ! isset( $percentages[ $key ] ) ) {
				continue;
			}

			if ( isset( $ends['over'] ) && $percentages[ $key ] > $ends['over'] ) {
				$out[ $key ] = 'over';
			} elseif (
				$whole_days
				&& isset( $ends['under'] )
				&& $percentages[ $key ] < $ends['under']
				&& ! in_array( $key, $unreliable, true )
			) {
				$out[ $key ] = 'under';
			}
		}

		return $out;
	}

	/**
	 * This plan's day rating: rate_day() on calc_nutrition_per_day_person(),
	 * with the plan's own whole-day test and data gaps. Empty while no day
	 * carries meals — there is no day to rate.
	 *
	 * @return array{ratings:array<string,string>, whole_days:bool, days:int}
	 */
	public function calc_day_rating(): array {

		$per_day    = $this->calc_nutrition_per_day_person();
		$whole_days = $this->covers_whole_days();

		if ( $per_day['days'] < 1 ) {
			return array(
				'ratings'    => array(),
				'whole_days' => $whole_days,
				'days'       => 0,
			);
		}

		$recipe_ids = array();

		foreach ( $this->get_meal_rows() as $row ) {
			if ( ! empty( $row['day'] ) ) {
				$recipe_ids[] = self::row_recipe( $row );
			}
		}

		return array(
			'ratings'    => self::rate_day(
				$per_day['average'],
				$whole_days,
				Mixmymeals_Recipe::unreliable_nutrition_keys( $recipe_ids )
			),
			'whole_days' => $whole_days,
			'days'       => (int) $per_day['days'],
		);
	}

	/**
	 * Each day's own figures and rating, for the planner's day columns.
	 *
	 * The same rate_day() as the plan's average, applied to one day: "too
	 * little" only where that day carries breakfast, lunch and dinner, and
	 * not for a figure that day's recipes lack data for. An average hides a
	 * single salty day; this is where it shows.
	 *
	 * @return array<int, array{figures:array<string,float>, ratings:array<string,string>, whole_day:bool}>
	 *         Keyed by weekday; only days that carry meals.
	 */
	public function calc_day_ratings(): array {

		$recipes = array();

		foreach ( $this->get_meal_rows() as $row ) {
			if ( ! empty( $row['day'] ) ) {
				$recipes[ (int) $row['day'] ][] = self::row_recipe( $row );
			}
		}

		$out = array();

		foreach ( $this->calc_nutrition_by_day() as $day => $figures ) {

			if ( empty( $figures['meals'] ) ) {
				continue;
			}

			$whole = $this->is_whole_day( (int) $day );

			$out[ (int) $day ] = array(
				'figures'   => $figures['per_person'],
				'ratings'   => self::rate_day(
					$figures['per_person'],
					$whole,
					Mixmymeals_Recipe::unreliable_nutrition_keys( $recipes[ (int) $day ] ?? array() )
				),
				'whole_day' => $whole,
			);
		}

		return $out;
	}

	/**
	 * The word for a day rating, like the traffic light's: the colour is the
	 * theme's, the statement is this.
	 *
	 * @param string $verdict over or under.
	 * @return string
	 */
	public static function day_rating_label( string $verdict ): string {

		$labels = array(
			/* translators: Day rating: the day's average is above the limit set for this figure. */
			'over'  => _x( 'too much', 'day rating', 'mixmymeals' ),
			/* translators: Day rating: the day's average is below the level set for this figure. */
			'under' => _x( 'too little', 'day rating', 'mixmymeals' ),
		);

		return $labels[ $verdict ] ?? '';
	}

	/**
	 * The footnote under a day rating, built like reference_intake_note():
	 * the limits come from the settings in force, so the sentence cannot
	 * promise one the rating does not use.
	 *
	 * Kept short on purpose. It names one limit per verdict — the one most
	 * figures share — and only the figures that differ from it in brackets,
	 * rather than every figure with its percentage: the first version listed
	 * them all and nobody could read it. It also carries the reference
	 * intake's own caveat, so a table with ratings needs no second note for
	 * that (see Mixmymeals_Nutrition_Table::footnotes()).
	 *
	 * @return string '' when nothing is rated.
	 */
	public static function day_rating_note(): string {

		$thresholds = self::day_rating_thresholds();

		if ( ! $thresholds ) {
			return '';
		}

		$by_end = array(
			'over'  => array(),
			'under' => array(),
		);

		foreach ( $thresholds as $key => $ends ) {
			foreach ( $ends as $end => $percent ) {
				$by_end[ $end ][ (string) $percent ][] = $key;
			}
		}

		/*
		 * "100 % (Energie: 110 %)": the percentage most figures share, then
		 * the exceptions by name.
		 */
		$limit = static function ( array $by_percent ): string {

			uasort(
				$by_percent,
				static function ( array $a, array $b ): int {
					return count( $b ) <=> count( $a );
				}
			);

			$main       = (string) array_key_first( $by_percent );
			$exceptions = array();

			foreach ( $by_percent as $percent => $keys ) {
				if ( (string) $percent === $main ) {
					continue;
				}
				foreach ( $keys as $key ) {
					$exceptions[] = sprintf(
						/* translators: 1: nutrition figure, e.g. "Energy", 2: percentage, e.g. "110 %". */
						_x( '%1$s: %2$s', 'day rating exception', 'mixmymeals' ),
						Mixmymeals_Ingredient::nutrition_label( $key ),
						number_format_i18n( (float) $percent ) . ' %'
					);
				}
			}

			return number_format_i18n( (float) $main ) . ' %'
				. ( $exceptions ? ' (' . implode( ', ', $exceptions ) . ')' : '' );
		};

		$note = self::reference_intake_is_default()
			? __( 'Compared with the daily reference intake of an average adult (2 000 kcal); your own needs may differ.', 'mixmymeals' )
			/* translators: %s: energy of the reference intake per day, e.g. "2.500". */
			: sprintf( __( 'Compared with a daily reference intake of %s kcal; your own needs may differ.', 'mixmymeals' ), number_format_i18n( self::reference_intake()['calories'] ) );

		if ( $by_end['over'] ) {
			/* translators: %s: a percentage with exceptions, e.g. "100 % (Energy: 110 %)". */
			$note .= ' ' . sprintf( __( '"Too much" means more than %s.', 'mixmymeals' ), $limit( $by_end['over'] ) );
		}

		if ( $by_end['under'] ) {
			/* translators: %s: a percentage with exceptions, e.g. "80 % (Energy: 90 %)". */
			$note .= ' ' . sprintf( __( '"Too little" means less than %s and only appears for days with breakfast, lunch and dinner.', 'mixmymeals' ), $limit( $by_end['under'] ) );
		}

		return (string) apply_filters( 'mixmymeals_day_rating_note', $note );
	}

	/**
	 * How much of each ingredient one person eats over the whole plan, in grams.
	 *
	 * Built the way calc_nutrition() builds its per_person figures — one
	 * portion per meal, from get_ingredients_scaled( 1.0 ) divided by the
	 * recipe's servings — and not the way calc_shopping_list() builds its
	 * totals, which are scaled by the meal's servings and rounded up to whole
	 * packs. Both are correct for their own question; mixing them would put a
	 * shopping quantity into a nutrition calculation and count rounding-up as
	 * something somebody ate.
	 *
	 * @return array<int, array{grams_person:float, meals:int}> Keyed by ingredient ID.
	 */
	public function get_ingredient_portion_weights(): array {

		$weights = array();

		foreach ( $this->get_meal_rows() as $row ) {

			$recipe = self::row_recipe( $row );

			if ( ! $recipe->is_valid() ) {
				continue;
			}

			// The portions one person eats of this meal (for_eater()), else one.
			$servings = max( 1.0, (float) $recipe->get_servings() ) / (float) ( $row['portion'] ?? self::DEFAULT_PORTION );

			/*
			 * get_ingredients_scaled() returns one row per step, so an
			 * ingredient used in three steps of one recipe arrives three times.
			 * The grams must all be added — that is how much is in the dish —
			 * but the meal must be counted once, or a recipe that seasons in
			 * two places claims to be three meals.
			 */
			$counted = array();

			foreach ( $recipe->get_ingredients_scaled( 1.0 ) as $ing ) {

				$id = (int) ( $ing['id'] ?? 0 );
				// Eaten grams (Mixmymeals_Recipe::normalise_eaten()): the
				// difference is taken against calc_nutrition(), which counts
				// only those.
				$weight = (float) ( $ing['eaten_g'] ?? $ing['weight_g'] ?? 0 );

				if ( $id <= 0 || $weight <= 0 ) {
					continue;
				}

				if ( ! isset( $weights[ $id ] ) ) {
					$weights[ $id ] = array(
						'grams_person' => 0.0,
						'meals'        => 0,
						'products'     => array(),
						// Grams whose recipe left the choice open. A plan can
						// be half decided — one dish naming a packet, another
						// not — and only the open part is still a question.
						'open'         => 0.0,
					);
				}

				/*
				 * Broken down by the packet each row is made of: two recipes of
				 * one plan may name different ones for the same ingredient, and
				 * the comparison has to know that rather than assume the
				 * ingredient's reference for all of it.
				 */
				Mixmymeals_Product::add_row_weight(
					$weights[ $id ],
					$id,
					(int) ( $ing['product_id'] ?? 0 ),
					$weight / $servings,
					'grams_person',
					array_map( 'intval', (array) ( $ing['excluded_products'] ?? array() ) ),
					! empty( $ing['product_open'] ) ? (string) ( $ing['implemented_for'] ?? '' ) : ''
				);

				if ( ! isset( $counted[ $id ] ) ) {
					++$weights[ $id ]['meals'];
					$counted[ $id ] = true;
				}
			}
		}

		return $weights;
	}

	/**
	 * What choosing a different product would do to the plan's daily nutrition.
	 *
	 * All seven figures, not only energy: two hams can carry the same
	 * kilocalories and twice the salt, and a comparison that only weighed
	 * energy would drop that ingredient from the list entirely — hiding
	 * precisely the choice worth making.
	 *
	 * Only ingredients with more than one product, and only where at least one
	 * figure actually moves far enough to be printed. A page full of ±0 answers
	 * no question.
	 *
	 * Computed as differences rather than by re-running the plan once per
	 * product: nutrition is linear in weight, so a product stating x more per
	 * 100 g moves the plan by x times the grams eaten, divided by the days.
	 * Re-running would mean either a bypass parameter on get_nutrition() — the
	 * hole closed in 3.8.2 — or writing a reference to the database to ask a
	 * hypothetical question. The arithmetic is exact either way.
	 *
	 * @return array<int, array{ingredient_id:int, ingredient:string, meals:int, current:array<string,float>, products:array}>
	 */
	public function calc_product_impact(): array {

		$weights = $this->get_ingredient_portion_weights();

		if ( empty( $weights ) ) {
			return array();
		}

		$per_day = $this->calc_nutrition_per_day_person();

		/*
		 * The same divisor the average used, so a difference lands on the
		 * figure it is a difference to. Days without meals are excluded from
		 * both — dividing a change by the plan's full length while the figure
		 * it modifies was divided by the days that carry meals would put two
		 * disagreeing numbers in one table.
		 */
		$days = max( 1, $per_day['days'] );

		$per_ingredient = array();

		foreach ( $weights as $ingredient_id => $info ) {
			$per_ingredient[ $ingredient_id ] = array(
				'grams'    => $info['grams_person'],
				'meals'    => $info['meals'],
				'products' => $info['products'] ?? array(),
				'open'     => $info['open'] ?? null,
			);
		}

		return Mixmymeals_Product::impact_groups( $per_ingredient, $per_day['average'], (float) $days );
	}

	/**
	 * Whether a figure survives being formatted, i.e. is not rounded away.
	 *
	 * Compared as rendered strings rather than against an epsilon, because the
	 * precision differs per nutrient — salt carries two decimals, energy none —
	 * and the only difference worth calling a difference is one the reader can
	 * actually see.
	 *
	 * @param string $key   Nutrition key.
	 * @param float  $value The figure.
	 * @return bool
	 */
	public static function nutrition_value_is_printable( string $key, float $value ): bool {

		return self::format_nutrition_value( $key, abs( $value ) )
			!== self::format_nutrition_value( $key, 0.0 );
	}

	/**
	 * The localized name of a plan weekday.
	 *
	 * @param int  $day    Day number, 1 = Monday … 7 = Sunday.
	 * @param bool $abbrev Return the abbreviation (e.g. "Mon") instead.
	 * @return string
	 */
	public static function weekday_name( int $day, bool $abbrev = false ): string {

		global $wp_locale;

		if ( ! $wp_locale instanceof WP_Locale || $day < 1 || $day > 7 ) {
			return '';
		}

		$name = (string) $wp_locale->get_weekday( $day % 7 ); // get_weekday: 0 = Sunday.

		return $abbrev ? (string) $wp_locale->get_weekday_abbrev( $name ) : $name;
	}

	/**
	 * The preparation the plan's meals need, each on the day it is due.
	 *
	 * A recipe step marked "2 days before" or "8 hours before" (see
	 * Mixmymeals_Recipe::step_prep()) is counted back from the meal it
	 * belongs to. Days keep the time of day; hours are counted from the
	 * hour the meal's type is assumed to be eaten at
	 * (Mixmymeals_Recipe::meal_type_hours()), so twelve hours before
	 * breakfast lands on the evening before and twelve before dinner on the
	 * same morning.
	 *
	 * `day` is the weekday the work falls on — what the plan page and the
	 * planner show the note under: soaking two days before a Monday meal is
	 * Saturday. Positions count from the plan's first day (0); work due
	 * before it gets a negative position and `before_start`, which the plan
	 * page uses to put a weekday it does not otherwise have ahead of the
	 * week. Meals without a day have nothing to count back from.
	 *
	 * Saved plans and planner rows go through the same rows, so the planner
	 * shows what the saved plan will show.
	 *
	 * @param int|null $start_day The first day of the plan, 1-7. Null: the
	 *                            plan's own; for planner rows the earliest
	 *                            day carrying a meal, as saving does.
	 * @return array<int, array{position:int, day:int, before_start:bool, at:int, meal_id:int, recipe_id:int, meal_day:int, meal_type:string, step_index:int, step_title:string, prep:array}>
	 *         Sorted by when the work is due.
	 */
	public function calc_prep_tasks( ?int $start_day = null ): array {

		$rows = $this->get_meal_rows();

		if ( null === $start_day || $start_day < 1 || $start_day > 7 ) {

			if ( null !== $this->rows ) {
				$used      = array_filter( array_map( 'intval', array_column( $rows, 'day' ) ) );
				$start_day = $used ? min( $used ) : 1;
			} else {
				$start_day = $this->get_start_day();
			}
		}

		$hours   = Mixmymeals_Recipe::meal_type_hours();
		$recipes = array();
		$tasks   = array();

		foreach ( $rows as $order => $row ) {

			$day = (int) ( $row['day'] ?? 0 );

			if ( $day < 1 || $day > 7 ) {
				continue;
			}

			$recipe_id = (int) $row['recipe_id'];

			if ( ! isset( $recipes[ $recipe_id ] ) ) {
				$recipe                = new Mixmymeals_Recipe( $recipe_id );
				$recipes[ $recipe_id ] = $recipe->is_valid() ? $recipe->get_prep_steps() : array();
			}

			if ( ! $recipes[ $recipe_id ] ) {
				continue;
			}

			$type      = (string) ( $row['type'] ?? '' );
			$meal_hour = $hours[ '' !== $type ? $type : 'other' ] ?? 12;
			$meal_at   = ( ( $day - $start_day + 7 ) % 7 ) * 24 + $meal_hour;

			foreach ( $recipes[ $recipe_id ] as $prep_step ) {

				$at       = $meal_at - (int) $prep_step['prep']['hours'];
				$position = (int) floor( $at / 24 );

				$tasks[] = array(
					'position'     => $position,
					'day'          => ( ( ( $start_day - 1 + $position ) % 7 ) + 7 ) % 7 + 1,
					'before_start' => $position < 0,
					'at'           => $at,
					'order'        => $order,
					'meal_id'      => (int) ( $row['meal_id'] ?? 0 ),
					'recipe_id'    => $recipe_id,
					'meal_day'     => $day,
					'meal_type'    => $type,
					'step_index'   => (int) $prep_step['index'],
					'step_title'   => (string) $prep_step['title'],
					'prep'         => $prep_step['prep'],
				);
			}
		}

		usort(
			$tasks,
			static fn( $a, $b ) => array( $a['at'], $a['order'], $a['step_index'] ) <=> array( $b['at'], $b['order'], $b['step_index'] )
		);

		return $tasks;
	}

	/**
	 * calc_prep_tasks() on the days they fall on, in reading order — the one
	 * answer to "what is to be prepared when" for the plan page, the planner
	 * and the PDF.
	 *
	 * Keyed by weekday. A weekday the plan does not have (only work due
	 * before its first day can land there) comes first, earliest first; the
	 * plan's own days follow in the plan's order. Within a day the tasks are
	 * ordered by the hour they are due, so a Saturday note for next Monday
	 * and one for this Sunday sort by time of day. A plan built from planner
	 * rows spans the whole week and therefore never has a day ahead of it.
	 *
	 * @param int|null $start_day See calc_prep_tasks().
	 * @return array<int, array> Weekday (1-7) => tasks, days without tasks left out.
	 */
	public function calc_prep_by_day( ?int $start_day = null ): array {

		$grouped = array();
		$first   = array();

		foreach ( $this->calc_prep_tasks( $start_day ) as $task ) {
			$day               = (int) $task['day'];
			$grouped[ $day ][] = $task;
			$first[ $day ]     = isset( $first[ $day ] ) ? min( $first[ $day ], (int) $task['position'] ) : (int) $task['position'];
		}

		foreach ( $grouped as &$day_tasks ) {
			usort(
				$day_tasks,
				static fn( $a, $b ) => array( ( ( $a['at'] % 24 ) + 24 ) % 24, $a['at'] ) <=> array( ( ( $b['at'] % 24 ) + 24 ) % 24, $b['at'] )
			);
		}
		unset( $day_tasks );

		$range = null !== $this->rows ? range( 1, 7 ) : array_map( 'intval', $this->get_day_range() );
		$extra = array_diff_key( $first, array_flip( $range ) );
		asort( $extra );

		$out = array();

		foreach ( array_keys( $extra ) as $day ) {
			$out[ $day ] = $grouped[ $day ];
		}

		foreach ( $range as $day ) {
			if ( isset( $grouped[ $day ] ) ) {
				$out[ $day ] = $grouped[ $day ];
			}
		}

		return $out;
	}

	/**
	 * What one shopping-list line is bought in — the one resolution of a
	 * package (HG-115), read by calc_shopping_list() and through it by every
	 * list, Bring! and the shopping costs:
	 *
	 * 1. `product`: the line names a product (the whole plan agrees on it:
	 *    pin, else reference — `product_id` of the line) and the product
	 *    states a package weight → its packages, "2× Mutti Tomaten à 400 g".
	 * 2. `unit`: otherwise a unit of the ingredient marked as bought whole
	 *    (Mixmymeals_Ingredient_Amount::is_package()) with a weight — one the
	 *    line uses first, else the ingredient's first.
	 * 3. `none`: grams.
	 *
	 * An open line (a diet leaves several packets) and a line the recipes
	 * disagree on carry no `product_id`, so they never get a product's
	 * package — that would read as a recommendation — only 2 or 3.
	 *
	 * @param array $line A line of calc_shopping_list() (before or after
	 *                    apply_package()).
	 * @return array{kind: string, label: string, weight: float, count: int, product_id: int, unit_id: int}
	 *               `count` is the number of whole packages that cover what
	 *               the line needs; 0 for `none`.
	 */
	public static function resolve_package( array $line ): array {

		$none   = array(
			'kind'       => 'none',
			'label'      => '',
			'weight'     => 0.0,
			'count'      => 0,
			'product_id' => 0,
			'unit_id'    => 0,
		);
		$needed = (float) ( $line['needed_weight'] ?? $line['total_weight'] ?? 0 );

		if ( $needed <= 0 ) {
			return $none;
		}

		$whole = static fn( float $each ): int => max( 1, (int) ceil( $needed / $each - 1e-9 ) );

		$product_id = (int) ( $line['product_id'] ?? 0 );

		if ( $product_id > 0 ) {
			$product = new Mixmymeals_Product( $product_id );
			$weight  = $product->get_package_weight();

			if ( $product->is_valid() && $weight > 0 ) {
				return array(
					'kind'       => 'product',
					'label'      => $product->label(),
					'weight'     => $weight,
					'count'      => $whole( $weight ),
					'product_id' => $product_id,
					'unit_id'    => 0,
				) + $none;
			}
		}

		// A unit bought whole: the line's own first, else the ingredient's.
		$candidates = array();

		foreach ( (array) ( $line['units'] ?? array() ) as $unit_id => $unit ) {
			if ( is_int( $unit_id ) && $unit_id > 0 && ! empty( $unit['is_package'] ) && (float) ( $unit['weight_per_unit'] ?? 0 ) > 0 ) {
				$candidates[] = (int) $unit_id;
			}
		}

		if ( empty( $candidates ) ) {
			$ingredient = new Mixmymeals_Ingredient( (int) ( $line['ingredient_id'] ?? 0 ) );

			foreach ( $ingredient->get_units(
				array(
					'orderby' => 'ID',
					'order'   => 'ASC',
				)
			) as $unit_post ) {
				$unit = new Mixmymeals_Ingredient_Amount( (int) $unit_post->ID );
				if ( $unit->is_package() && $unit->get_weight() > 0 ) {
					$candidates[] = (int) $unit_post->ID;
					break;
				}
			}
		}

		if ( empty( $candidates ) ) {
			return $none;
		}

		$unit   = new Mixmymeals_Ingredient_Amount( $candidates[0] );
		$weight = (float) $unit->get_weight();

		return array(
			'kind'       => 'unit',
			'label'      => $unit->get_title(),
			'weight'     => $weight,
			'count'      => $whole( $weight ),
			'product_id' => 0,
			'unit_id'    => $candidates[0],
		);
	}

	/**
	 * Applies the line's package to its purchase (HG-115) — the shopping
	 * amount itself changes here, once, so every list, mail, PDF and Bring!
	 * follow the same number.
	 *
	 * - A product package always replaces the units: the line is bought in
	 *   whole packets of that product, "2× Mutti Tomaten".
	 * - A unit package does so where the line mixes it with grams (or holds
	 *   no whole number of it) and the site rounds mixed lines up
	 *   (Mixmymeals_Ingredient_Amount::mixed_mode()); listing both stays as
	 *   it always was, with the package marked for its "à … g".
	 *
	 * `total_weight` is then what is bought; `needed_weight` stays what the
	 * recipes need. Nutrition, product comparison and impact, and portion
	 * weights never read this list, so they stay with the need.
	 *
	 * @param array $line A line, units already rounded to their steps.
	 * @return array The line with `package` (resolve_package()) and, where
	 *               rounded, its units replaced by the package.
	 */
	private static function apply_package( array $line ): array {

		$package         = self::resolve_package( $line );
		$line['package'] = $package;

		if ( 'none' === $package['kind'] ) {
			return $line;
		}

		$replace = 'product' === $package['kind'];

		if ( 'unit' === $package['kind'] ) {
			$mixed = false;

			foreach ( $line['units'] as $unit_id => $unit ) {
				if ( (int) $unit_id !== $package['unit_id'] ) {
					$mixed = true;
					break;
				}

				$amount = (float) ( $unit['amount'] ?? 0 );
				if ( abs( $amount - round( $amount ) ) > 0.001 ) {
					$mixed = true;
					break;
				}
			}

			$replace = $mixed && Mixmymeals_Ingredient_Amount::MIXED_ROUND_UP === Mixmymeals_Ingredient_Amount::mixed_mode();

			if ( ! $replace ) {
				if ( isset( $line['units'][ $package['unit_id'] ] ) ) {
					$line['units'][ $package['unit_id'] ]['package'] = 'unit';
				}

				return $line;
			}
		}

		$key = 'product' === $package['kind'] ? 'p' . $package['product_id'] : $package['unit_id'];

		$line['units'] = array(
			$key => array(
				'raw_amount'      => $line['needed_weight'] / $package['weight'],
				'weight_per_unit' => $package['weight'],
				'is_indivisible'  => true,
				'step_divisor'    => 1,
				/*
				 * A product's packets are counted as "Packung": the line names
				 * the product right behind its amount already
				 * (shopping_item_product_text()), so its label here said it
				 * twice (4.18.1). A unit keeps its own title, "Dose".
				 */
				'unit_title'      => 'product' === $package['kind']
					/* translators: what a product is counted in on a shopping list, "1× Packung à 500 g". */
					? __( 'Pack', 'mixmymeals' )
					: $package['label'],
				'is_package'      => true,
				'package'         => $package['kind'],
				'amount'          => (float) $package['count'],
				'weight_g'        => $package['count'] * $package['weight'],
			),
		);

		$line['total_weight'] = $package['count'] * $package['weight'];

		return $line;
	}

	/**
	 * Aggregates the plan's ingredient needs, grouped by category.
	 *
	 * @param bool     $sort_by_category Group the result by ingredient category.
	 * @param int|null $day              When set (1-7), only include meals on that
	 *                                   plan weekday; otherwise the whole plan.
	 * @return array
	 */
	public function calc_shopping_list( bool $sort_by_category = true, ?int $day = null ): array {
		/*
		 * From the rows, like calc_nutrition(): a saved plan's rows are its
		 * meal posts, read the same way they were read here before 3.66.0,
		 * so its list is unchanged to the byte — and a plan made of rows, the
		 * planner's or one under ?mmm_persons_to_add (with_servings_offset()), gets its
		 * list from this one calculation instead of a second one.
		 */
		$rows = $this->get_meal_rows();

		if ( empty( $rows ) ) {
			return array();
		}

		$ingredient_totals = array();

		foreach ( $rows as $row ) {

			if ( null !== $day && (int) $row['day'] !== $day ) {
				continue;
			}

			$recipe_id = (int) $row['recipe_id'];

			if ( ! $recipe_id ) {
				continue;
			}

			// As the meal cooks it — a meal cooked vegan buys the vegan packets.
			$recipe = self::row_recipe( $row );

			$recipe_servings = max( 1.0, floatval( $recipe->get_servings() ) );
			$meal_servings   = max( 0.01, floatval( $row['servings'] ) );
			$scale           = $meal_servings / $recipe_servings;

			// 🔥 ZENTRALE LOGIK
			$ingredients = $recipe->get_ingredients_scaled( $scale );

			foreach ( $ingredients as $ing ) {

				if ( empty( $ing['id'] ) ) {
					continue;
				}

				$ing_id = intval( $ing['id'] );

				$ingredient_obj = new Mixmymeals_Ingredient( $ing_id );
				if ( ! $ingredient_obj->is_valid() ) {
					continue;
				}

				$amount_id       = intval( $ing['amount_id'] ?? 0 );
				$raw_amount      = floatval( $ing['raw_amount'] ?? $ing['amount'] ?? 0 );
				$weight_per_unit = floatval( $ing['weight_per_unit'] ?? 0 );
				$unit            = $ing['unit'] ?? '';

				$row_product = Mixmymeals_Ingredient::effective_product_id(
					$ing_id,
					(int) ( $ing['product_id'] ?? 0 )
				);

				/*
				 * A row whose packet a meal's diet chose is a purchase of its
				 * own: the soy mince for Tuesday's vegan chili is not the beef
				 * for Thursday's, and one line "500 g Hackfleisch" would leave
				 * the shopper to work out which is which. Every other row adds
				 * up under the ingredient as it always has.
				 */
				$implemented = (string) ( $ing['implemented_for'] ?? '' );
				$open        = '' !== $implemented && ! empty( $ing['product_open'] );

				/*
				 * Where several packets hold the diet the purchase is open:
				 * "Joghurt (Vegan)", whichever packet the figures were taken
				 * from. Those rows add up per ingredient and diet, and the
				 * line names no product — the sentinel -2 in `products` is
				 * what keeps it from naming one.
				 */
				if ( $open ) {
					$group       = $ing_id . '|' . $implemented;
					$row_product = -2;
				} else {
					$group = '' === $implemented ? (string) $ing_id : $ing_id . '|' . $row_product;
				}

				if ( ! isset( $ingredient_totals[ $group ] ) ) {
					$ingredient_totals[ $group ] = array(
						'ingredient_id' => $ing_id,
						// The diet this line is bought for; '' for the recipes
						// as written, and where the line serves several diets.
						'diet'          => $implemented,
						'details'       => array(),
						'units'         => array(),
						'total_weight'  => 0,
						// Optional stays true only while every use of this
						// ingredient across the plan is optional; a single
						// required use flips it back to a normal purchase.
						'optional'      => true,
						// Every packet this plan's rows resolve to. One entry
						// means the list can name it; several mean the recipes
						// want different ones and naming either would send the
						// shopper home with the wrong article for one of them.
						'products'      => array(),
						'product_id'    => 0,
						'product'       => '',
						// What the recipes need, before anything is rounded
						// up to units or packages, and what that costs.
						'needed_weight' => 0.0,
						'needed_cost'   => 0.0,
						// A row of this line has no price though its
						// ingredient is not water (has_complete_prices()).
						'price_gap'     => false,
					);
				}

				if ( $ingredient_totals[ $group ]['diet'] !== $implemented ) {
					$ingredient_totals[ $group ]['diet'] = '';
				}

				$ingredient_totals[ $group ]['products'][ $row_product ] = true;

				/*
				 * Whether this row's recipe (or the meal's diet) decided the
				 * packet. The reference is the site's default, not a statement
				 * about the dish: it still decides packages and prices, but the
				 * list names only a packet somebody chose (4.18.2).
				 */
				$ingredient_totals[ $group ]['named'][ $open ? 0 : Mixmymeals_Ingredient::pinned_product_id( $ing_id, (int) ( $ing['product_id'] ?? 0 ) ) ] = true;

				$ingredient_totals[ $group ]['optional'] =
					$ingredient_totals[ $group ]['optional'] && ! empty( $ing['optional'] );

				// Rohbedarf je Einheit sammeln; unteilbare Einheiten werden
				// erst nach der Aggregation über alle Mahlzeiten gerundet.
				if ( ! isset( $ingredient_totals[ $group ]['units'][ $amount_id ] ) ) {
					$ingredient_totals[ $group ]['units'][ $amount_id ] = array(
						'raw_amount'      => 0.0,
						'weight_per_unit' => $weight_per_unit,
						'is_indivisible'  => ! empty( $ing['is_indivisible'] ),
						'step_divisor'    => (int) ( $ing['step_divisor'] ?? 0 ),
						'unit_title'      => $unit,
					);
				}
				$ingredient_totals[ $group ]['units'][ $amount_id ]['raw_amount'] += $raw_amount;

				if ( ! empty( $ing['is_package'] ) ) {
					$ingredient_totals[ $group ]['units'][ $amount_id ]['is_package'] = true;
				}

				$row_weight = $weight_per_unit > 0 ? $raw_amount * $weight_per_unit : $raw_amount;
				$pinned     = (int) ( $ing['product_id'] ?? 0 );

				$ingredient_totals[ $group ]['needed_weight'] += $row_weight;
				$ingredient_totals[ $group ]['needed_cost']   += $ingredient_obj->calculate_cost_for_weight( $row_weight, $pinned );

				if ( $row_weight > 0
					&& $ingredient_obj->get_price_per_100g_pinned( $pinned ) <= 0
					&& $ingredient_obj->has_nutrition( $pinned ) ) {
					$ingredient_totals[ $group ]['price_gap'] = true;
				}

				$ingredient_totals[ $group ]['details'][] = array(
					'amount'      => $raw_amount,
					'unit_title'  => $unit,
					'weight_g'    => $weight_per_unit > 0
						? $raw_amount * $weight_per_unit
						: $raw_amount,
					'recipe_name' => get_the_title( $recipe_id ),
				);
			}
		}

		if ( empty( $ingredient_totals ) ) {
			return array();
		}

		/*
		 * Round up once over the whole requirement, not per meal — buying two
		 * tins for two half-tin recipes when one would do is exactly the error
		 * a shopping list must not make. Rounded up rather than to nearest,
		 * because at the shop too little is worse than too much.
		 *
		 * The step is what the unit can be split into: whole ones when it is
		 * indivisible, halves at a divisor of 2. So half a tin needed becomes
		 * half a tin bought, not a whole one.
		 */
		foreach ( $ingredient_totals as &$data ) {
			$total = 0.0;
			foreach ( $data['units'] as &$unit_data ) {
				$amount  = $unit_data['raw_amount'];
				$divisor = (int) ( $unit_data['step_divisor'] ?? 0 );

				if ( $divisor > 0 ) {
					$amount = max( 1.0, ceil( $amount * $divisor ) ) / $divisor;
				}

				$weight = $unit_data['weight_per_unit'] > 0
					? $amount * $unit_data['weight_per_unit']
					: $amount;

				$unit_data['amount']   = $amount;
				$unit_data['weight_g'] = $weight;

				$total += $weight;
			}
			unset( $unit_data );
			$data['total_weight'] = $total;

			/*
			 * `product_id`: the article the whole plan agrees on — the pin,
			 * else the ingredient's reference. Packages and shopping costs
			 * follow it. Disagreement is 0 rather than one of the two.
			 *
			 * `product`, the name the list prints: only where every row chose
			 * that article — pinned by its recipe or decided by the meal's
			 * diet. A reference nobody chose for the dish is the site's
			 * default and is not named (4.18.2; before, it was).
			 */
			$products           = array_keys( $data['products'] );
			$data['product_id'] = 1 === count( $products ) ? max( 0, (int) $products[0] ) : 0;
			$named              = array_keys( $data['named'] ?? array() );
			$data['product']    = $data['product_id'] > 0 && array( $data['product_id'] ) === array_map( 'intval', $named )
				? ( new Mixmymeals_Product( $data['product_id'] ) )->label()
				: '';

			unset( $data['products'], $data['named'] );

			$data = self::apply_package( $data );
		}
		unset( $data );

		/*
		 * Keyed by ingredient ID wherever an ingredient is one line, as this
		 * list has always been — the renderers, the mails, Bring! and the PDF
		 * read that key. Only an ingredient bought for several diets gets
		 * keys of the form "12|34"; `ingredient_id` is the field to read, and
		 * its lines are moved together so they sit beside each other.
		 */
		$by_ingredient = array();

		foreach ( $ingredient_totals as $group => $data ) {
			$by_ingredient[ $data['ingredient_id'] ][ $group ] = $data;
		}

		$ingredient_totals = array();

		foreach ( $by_ingredient as $ing_id => $groups ) {
			if ( 1 === count( $groups ) ) {
				$ingredient_totals[ $ing_id ] = reset( $groups );
				continue;
			}

			foreach ( $groups as $group => $data ) {
				$ingredient_totals[ $group ] = $data;
			}
		}

		// 👉 Gruppieren nach Kategorie
		$ingredients_by_cat = array();

		if ( $sort_by_category ) {

			foreach ( $ingredient_totals as $key => $data ) {

				$terms = wp_get_post_terms( (int) $data['ingredient_id'], 'mmm_ingredient_category' );
				if ( is_wp_error( $terms ) ) {
					$terms = array();
				}

				$cat_name = ! empty( $terms )
					? $terms[0]->name
					: __( 'Other', 'mixmymeals' );

				$ingredients_by_cat[ $cat_name ][ $key ] = $data;
			}

			ksort( $ingredients_by_cat, SORT_NATURAL | SORT_FLAG_CASE );

		} else {
			$ingredients_by_cat[ __( 'All Ingredients', 'mixmymeals' ) ] = $ingredient_totals;
		}

		return $ingredients_by_cat;
	}

	/**
	 * Returns the deduplicated equipment post IDs required by any meal's
	 * recipe in this plan, sorted alphabetically by title.
	 *
	 * @return int[]
	 */
	public function get_required_equipment(): array {

		$equipment_ids = array();

		foreach ( $this->get_meals() as $meal_post ) {

			$meal      = new Mixmymeals_Meal( $meal_post->ID );
			$recipe_id = $meal->get_recipe_id();

			if ( ! $recipe_id ) {
				continue;
			}

			$recipe = new Mixmymeals_Recipe( $recipe_id );
			if ( ! $recipe->is_valid() ) {
				continue;
			}

			foreach ( $recipe->get_equipment() as $eq_id ) {
				$equipment_ids[ (int) $eq_id ] = (int) $eq_id;
			}
		}

		if ( empty( $equipment_ids ) ) {
			return array();
		}

		$equipment_ids = array_values( $equipment_ids );
		usort( $equipment_ids, fn( $a, $b ) => strnatcasecmp( get_the_title( $a ), get_the_title( $b ) ) );

		return $equipment_ids;
	}

	/**
	 * Internal helper: returns a random recipe ID from the newest meal plan
	 * (cached per request). Prefers recipes with a real featured image so the
	 * image shortcode has something to show; when no recipe of the plan has a
	 * photo, falls back to any valid recipe (the title shortcode still works,
	 * the image shortcode then cleanly renders nothing).
	 *
	 * @return int Recipe ID or 0 if none found.
	 */
	private static function get_random_recipe_id_from_latest_plan_cached(): int {

		if ( null !== self::$cached_random_recipe_id ) {
			return absint( self::$cached_random_recipe_id );
		}

		// 1) Latest plan
		$plans = get_posts(
			array(
				'post_type'      => 'mmm_meal_plan',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);

		if ( empty( $plans ) ) {
			self::$cached_random_recipe_id = 0;
			return 0;
		}

		$latest_plan_id = absint( $plans[0] );

		// 2) Meals in latest plan
		$meal_ids = get_posts(
			array(
				'post_type'      => 'mmm_meal',
				'post_parent'    => $latest_plan_id,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		if ( empty( $meal_ids ) ) {
			self::$cached_random_recipe_id = 0;
			return 0;
		}

		shuffle( $meal_ids );

		$fallback_id      = 0;
		$fallback_meal_id = 0;

		foreach ( $meal_ids as $meal_id ) {
			$meal = new Mixmymeals_Meal( absint( $meal_id ) );

			if ( ! method_exists( $meal, 'get_recipe_id' ) ) {
				continue;
			}

			$recipe_id = absint( $meal->get_recipe_id() );

			if ( $recipe_id <= 0 ) {
				continue;
			}

			if ( ! $fallback_id ) {
				$fallback_id      = $recipe_id;
				$fallback_meal_id = absint( $meal_id );
			}

			// Prefer a recipe with a real featured image.
			if ( ! get_post_thumbnail_id( $recipe_id ) ) {
				continue;
			}

			self::$cached_random_recipe_id = $recipe_id;
			self::$cached_random_meal_id   = absint( $meal_id );
			return $recipe_id;
		}

		self::$cached_random_recipe_id = $fallback_id;
		self::$cached_random_meal_id   = $fallback_meal_id;
		return $fallback_id;
	}

	public static function get_random_recipe_id_from_latest_plan(): int {
		return self::get_random_recipe_id_from_latest_plan_cached();
	}

	/**
	 * Everything a teaser of the newest plan needs: the plan, one of its
	 * dishes drawn at random (the same draw as the title and image methods
	 * above, so the three agree), the meal it was drawn from, their addresses
	 * and the recipe's chip row.
	 *
	 * Data, not markup — the child theme's [mmm_home_masthead] builds the
	 * section around it. It used to run these queries itself and print its
	 * own kcal figure next to the archive's.
	 *
	 * @return array{plan_id:int, plan_url:string, recipe_id:int, recipe_title:string, recipe_url:string, meal_id:int, meal_url:string, meta_html:string}|array{} Empty when there is no plan or no dish.
	 */
	public static function latest_plan_spotlight(): array {

		$recipe_id = self::get_random_recipe_id_from_latest_plan_cached();

		if ( ! $recipe_id ) {
			return array();
		}

		$meal_id = self::$cached_random_meal_id;
		$plan_id = $meal_id ? (int) wp_get_post_parent_id( $meal_id ) : 0;

		// A hidden recipe has no page of its own: its meal stands in.
		$recipe_url = Mixmymeals_Post_Types::recipe_url( $recipe_id );
		if ( '' === $recipe_url && $meal_id ) {
			$recipe_url = (string) get_permalink( $meal_id );
		}
		$title = get_the_title( $recipe_id );

		if ( '' === $recipe_url || ! is_string( $title ) || '' === $title ) {
			return array();
		}

		return array(
			'plan_id'      => $plan_id,
			'plan_url'     => $plan_id ? (string) get_permalink( $plan_id ) : '',
			'recipe_id'    => $recipe_id,
			'recipe_title' => $title,
			'recipe_url'   => $recipe_url,
			'meal_id'      => $meal_id,
			'meal_url'     => $meal_id ? (string) get_permalink( $meal_id ) : '',
			'meta_html'    => Mixmymeals_Shortcodes::spotlight_meta_chips( $recipe_id ),
		);
	}

	/**
	 * What a serving of this plan costs on average, and whether that is the
	 * whole price — the one reading of the plan's price (HG-116).
	 *
	 * From the rows, like every plan calculation: each meal as it is cooked
	 * (row_recipe(), so a meal settled vegan is priced vegan), weighted by
	 * the servings it is cooked for — a meal for six counts six times, one
	 * for one once. A plan made of rows (planner, ?mmm_persons_to_add) is
	 * priced by the same sum.
	 *
	 * A recipe that misses a price (has_complete_prices()) still counts with
	 * what is priced, but makes the result a lower bound: `complete` false,
	 * which the chips print as "ab …". A recipe nobody priced at all counts
	 * as nothing and likewise makes the result incomplete.
	 *
	 * @return array{cost: float, complete: bool} cost 0 when nothing is priced.
	 */
	public function calc_cost_per_serving(): array {

		$total    = 0.0;
		$servings = 0.0;
		$complete = true;

		foreach ( $this->get_meal_rows() as $row ) {

			if ( empty( $row['recipe_id'] ) ) {
				continue;
			}

			$recipe = self::row_recipe( $row );
			if ( ! $recipe->is_valid() ) {
				continue;
			}

			$meal_servings = (float) ( $row['servings'] ?? 0 );
			if ( $meal_servings <= 0 ) {
				continue;
			}

			$total    += $recipe->calculate_cost_per_serving() * $meal_servings;
			$servings += $meal_servings;

			if ( ! $recipe->has_complete_prices() ) {
				$complete = false;
			}
		}

		$cost = $servings > 0 ? $total / $servings : 0.0;

		return array(
			'cost'     => $cost,
			'complete' => $cost > 0 && $complete,
		);
	}

	/**
	 * Option: whether the shopping costs follow what is bought (rounded up to
	 * packages) or what the recipes need.
	 *
	 * @var string
	 */
	const SHOPPING_COST_BASIS_OPTION = 'mixmymeals_shopping_cost_basis';

	/**
	 * The bases the shopping costs can follow.
	 *
	 * @return array<string,string> Basis => label.
	 */
	public static function shopping_cost_bases(): array {

		return array(
			'bought' => __( 'What is bought — whole packages', 'mixmymeals' ),
			'needed' => __( 'What the recipes need', 'mixmymeals' ),
		);
	}

	/**
	 * The basis in force; unknown → bought.
	 *
	 * @return string 'bought' or 'needed'.
	 */
	public static function shopping_cost_basis(): string {

		$basis = (string) get_option( self::SHOPPING_COST_BASIS_OPTION, 'bought' );

		return isset( self::shopping_cost_bases()[ $basis ] ) ? $basis : 'bought';
	}

	/**
	 * Sanitises the shopping-cost basis.
	 *
	 * @param mixed $value Posted value.
	 * @return string
	 */
	public static function sanitize_shopping_cost_basis( $value ): string {

		$value = sanitize_key( (string) $value );

		return isset( self::shopping_cost_bases()[ $value ] ) ? $value : 'bought';
	}

	/**
	 * What the plan's shopping costs — the one method (HG-115), over
	 * calc_shopping_list(), so it follows ?mmm_persons_to_add
	 * (with_servings_offset()) and works for the planner (from_meal_rows()).
	 *
	 * Per line, after shopping_cost_basis():
	 * - `needed`, or a line bought in grams: what the recipes need costs
	 *   (each row priced with its own packet, as the recipe prices it);
	 * - `bought`, a product's packages: count × the product's package price,
	 *   else the bought weight at the line's price per 100 g;
	 * - `bought`, a unit bought whole: the bought weight at the line's price
	 *   per 100 g (calculate_cost_for_weight()).
	 *
	 * A line without a price is a gap unless its ingredient states no
	 * nutrition either (water) — the rule of has_complete_prices(). A gap
	 * makes the sum a lower bound, `complete` false, printed "ab …".
	 *
	 * The price per serving is not this: it stays with the need
	 * (calc_cost_per_serving()).
	 *
	 * @param int|null   $day  Only meals of that plan weekday; null = whole plan.
	 * @param array|null $list This plan's calc_shopping_list() for $day where the
	 *                         caller has it already (grouped or not).
	 * @return array{cost: float, complete: bool, basis: string}
	 */
	public function calc_shopping_cost( ?int $day = null, ?array $list = null ): array {

		$basis    = self::shopping_cost_basis();
		$total    = 0.0;
		$complete = true;

		foreach ( $list ?? $this->calc_shopping_list( false, $day ) as $lines ) {
			foreach ( $lines as $line ) {

				$package = (array) ( $line['package'] ?? array() );
				$kind    = (string) ( $package['kind'] ?? 'none' );
				$cost    = null;

				if ( 'bought' === $basis && 'none' !== $kind ) {
					$bought = (float) ( $line['total_weight'] ?? 0 );

					if ( 'product' === $kind ) {
						$price = ( new Mixmymeals_Product( (int) $package['product_id'] ) )->get_price();

						if ( null !== $price && (int) ( $package['count'] ?? 0 ) > 0 ) {
							$cost = $price * (int) $package['count'];
						}
					}

					if ( null === $cost ) {
						$ingredient = new Mixmymeals_Ingredient( (int) ( $line['ingredient_id'] ?? 0 ) );
						$priced     = $ingredient->calculate_cost_for_weight( $bought, (int) ( $line['product_id'] ?? 0 ) );

						if ( $priced > 0 ) {
							$cost = $priced;
						} elseif ( ! empty( $line['price_gap'] ) ) {
							$complete = false;
						}
					}
				} else {
					$cost = (float) ( $line['needed_cost'] ?? 0 );

					if ( ! empty( $line['price_gap'] ) ) {
						$complete = false;
					}
				}

				$total += (float) $cost;
			}
		}

		return array(
			'cost'     => $total,
			'complete' => $total > 0 && $complete,
			'basis'    => $basis,
		);
	}

	/**
	 * Average cost per serving; the figure of calc_cost_per_serving().
	 *
	 * @return float 0 when nothing is priced.
	 */
	public function calculate_avg_cost_per_serving(): float {

		return $this->calc_cost_per_serving()['cost'];
	}

	/**
	 * Derives the diet type of the meal plan from all its recipes.
	 *
	 * Returns 'vegan' if every recipe is vegan, 'vegetarian' if every recipe
	 * is vegan or vegetarian, and '' otherwise or if the plan has no meals.
	 * A single invalid recipe causes an early '' return.
	 *
	 * The per-recipe diet comes from Mixmymeals_Recipe::get_diet_type(), i.e.
	 * from the ingredients' _mmm_diet_type meta — the same source the recipe
	 * and meal badges use, so a plan can never disagree with its recipes.
	 *
	 * @return string 'vegan', 'vegetarian', or ''.
	 */
	public function get_diet_type(): string {
		return Mixmymeals_Diet::strongest( $this->collect_diets( false ), 'diet' );
	}

	/**
	 * What diet this plan can be cooked for, if every ingredient of every dish
	 * is bought accordingly.
	 *
	 * The counterpart to get_diet_type(), one level up: it asks each recipe
	 * what it is *suitable* for rather than what its reference products make
	 * of it. A dish whose recipe no longer exists leaves the question open for
	 * the whole plan, as it does there.
	 *
	 * @return string 'vegan', 'vegetarian', or ''.
	 */
	public function get_diet_suitability(): string {
		return Mixmymeals_Diet::strongest( $this->collect_diets( true ), 'diet' );
	}

	/**
	 * Every diet the plan holds, across its dishes.
	 *
	 * @param bool $suitability Ask each recipe what it is suitable for rather
	 *                          than what its chosen products make of it.
	 * @return string[] Known diet slugs.
	 */
	public function get_diets( bool $suitability = false ): array {
		return $this->collect_diets( $suitability );
	}

	/**
	 * Reduces the plan's dishes to the diets they share.
	 *
	 * A dish whose recipe no longer exists leaves the question open for the
	 * whole plan — the same answer an unclassified ingredient gives a recipe,
	 * and for the same reason: what is gone might have been anything.
	 *
	 * @param bool $suitability Suitability rather than what is in force.
	 * @return string[]
	 */
	private function collect_diets( bool $suitability ): array {

		$sets = array();

		foreach ( $this->get_meals() as $meal_post ) {

			// As each meal cooks it: a plan of vegan-cooked meals is vegan.
			$recipe = ( new Mixmymeals_Meal( $meal_post->ID ) )->get_recipe();

			if ( ! $recipe->is_valid() ) {
				return array();
			}

			$sets[] = $suitability ? $recipe->get_diet_suitabilities() : $recipe->get_diets();
		}

		return Mixmymeals_Diet::combine( $sets );
	}
	/**
	 * One recipe's share of a shopping-list line, as its breakdown prints it:
	 * "200 g" for an amount in grams, "2× EL" for a unit.
	 *
	 * Worded by Mixmymeals_Ingredient_Amount::format_text(), the one wording
	 * of an amount for people (HG-114).
	 *
	 * @param array $detail  One entry of an ingredient's 'details' from
	 *                        calc_shopping_list().
	 * @param float $density The ingredient's density (g/ml): an amount in
	 *                        grams is then printed as a volume (4.19.0).
	 * @return string
	 */
	public static function detail_amount_string( array $detail, float $density = 0.0 ): string {

		$unit = trim( (string) ( $detail['unit_title'] ?? '' ) );

		if ( $density > 0 && ( '' === $unit || 'g' === strtolower( $unit ) ) ) {
			$grams = (float) ( $detail['weight_g'] ?? 0 );
			$grams = $grams > 0 ? $grams : (float) ( $detail['amount'] ?? 0 );

			return $grams > 0 ? Mixmymeals_Ingredient_Amount::format_quantity( $grams, $density ) : '';
		}

		return Mixmymeals_Ingredient_Amount::format_text(
			(float) ( $detail['amount'] ?? 0 ),
			$unit,
			(float) ( $detail['weight_g'] ?? 0 )
		);
	}

	/**
	 * The needed amount of one shopping-list line: "2× Dose + 100 g (≈ 900 g)",
	 * at the shopping list's level (Mixmymeals_Ingredient_Amount::level()).
	 *
	 * Forwards to Mixmymeals_Ingredient_Amount::format_units(); kept because
	 * the Printer calls it (add-on API).
	 *
	 * @param array $units        Per-unit totals from calc_shopping_list().
	 * @param float $total_weight Total weight in grams.
	 * @return string
	 */
	public static function build_needed_amount_string( array $units, float $total_weight ): string {

		return Mixmymeals_Ingredient_Amount::format_units( $units, $total_weight, Mixmymeals_Ingredient_Amount::level( 'shopping_list' ) );
	}

	/**
	 * Amount for teasers — by default one figure: "4× EL", "1,2 kg"; the
	 * teaser's level where the site chose another.
	 *
	 * Forwards to Mixmymeals_Ingredient_Amount::format_units( …, 'short' );
	 * kept as add-on API.
	 *
	 * @param array $units        Units of one ingredient from calc_shopping_list().
	 * @param float $total_weight Total weight in grams.
	 * @return string
	 */
	public static function build_short_amount_string( array $units, float $total_weight ): string {

		return Mixmymeals_Ingredient_Amount::format_units( $units, $total_weight, Mixmymeals_Ingredient_Amount::level( 'teaser' ) );
	}

	/*
	---------------------------------------------------------------------
	 * Structured data
	 * ------------------------------------------------------------------ */

	/**
	 * An ItemList of the plan's recipes (deduplicated, day order) — what a
	 * search engine reads off a plan page. Printed by
	 * Mixmymeals_Post_Types::output_schema().
	 *
	 * @return array Empty array when the plan holds no published recipe.
	 */
	public function get_schema(): array {

		$seen  = array();
		$items = array();

		foreach ( $this->get_meals() as $meal_post ) {
			$meal      = new Mixmymeals_Meal( $meal_post->ID );
			$recipe_id = (int) $meal->get_recipe_id();

			// A hidden recipe's page answers 404: no list entry pointing there.
			if ( ! $recipe_id || isset( $seen[ $recipe_id ] ) || 'publish' !== get_post_status( $recipe_id )
				|| Mixmymeals_Post_Types::is_hidden_recipe( $recipe_id ) ) {
				continue;
			}
			$seen[ $recipe_id ] = true;

			$items[] = array(
				'@type'    => 'ListItem',
				'position' => count( $items ) + 1,
				'url'      => get_permalink( $recipe_id ),
				'name'     => get_the_title( $recipe_id ),
			);
		}

		if ( ! $items ) {
			return array();
		}

		$plan_id = $this->post_id;

		$schema = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'ItemList',
			'name'            => get_the_title( $plan_id ),
			'url'             => get_permalink( $plan_id ),
			'numberOfItems'   => count( $items ),
			'itemListElement' => $items,
		);

		/**
		 * Filters the finished meal plan ItemList schema before output.
		 *
		 * @param array $schema  Schema.org ItemList structure.
		 * @param int   $plan_id Meal plan post ID.
		 */
		return apply_filters( 'mixmymeals_meal_plan_schema', $schema, $plan_id );
	}

	/*
	---------------------------------------------------------------------
	 * Bring! import view
	 * ------------------------------------------------------------------ */

	/**
	 * Query var that switches a meal plan permalink to the Bring! import view.
	 *
	 * @var string
	 */
	const BRING_QUERY_VAR = 'mmm_bring';

	/**
	 * Registers the Bring! import view. Called once per request from
	 * mixmymeals.php, same pattern as Mixmymeals_Recipe::register_cook_count().
	 *
	 * @return void
	 */
	public static function register_bring(): void {

		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		add_filter( 'query_vars', array( __CLASS__, 'register_bring_query_var' ) );
		add_action( 'template_redirect', array( __CLASS__, 'render_bring_page' ) );
	}

	/**
	 * Registers the Bring! query var so ?mmm_bring=1 survives the parse.
	 *
	 * @param string[] $vars Public query vars.
	 * @return string[]
	 */
	public static function register_bring_query_var( array $vars ): array {

		$vars[] = self::BRING_QUERY_VAR;

		return $vars;
	}

	/**
	 * The Bring! deep link for a meal plan.
	 *
	 * Bring! fetches the passed URL itself and imports the schema.org/Recipe
	 * it finds there, so the link points at the plan's Bring! import view
	 * rather than at the plan page (which is an ItemList, not a Recipe).
	 *
	 * With a servings difference the view's address carries ?mmm_persons_to_add, so
	 * what Bring! imports is the list the reader is looking at.
	 *
	 * @param int $plan_id Meal plan post ID.
	 * @param int $offset  Servings added to every meal, see with_servings_offset().
	 * @return string Empty string when the plan has no permalink.
	 */
	public static function bring_deeplink( int $plan_id, int $offset = 0 ): string {

		$permalink = get_permalink( $plan_id );
		if ( ! $permalink ) {
			return '';
		}

		$view = ( new self( $plan_id ) )->add_servings_arg(
			add_query_arg( self::BRING_QUERY_VAR, '1', $permalink ),
			$offset
		);

		return sprintf(
			'https://api.getbring.com/rest/bringrecipes/deeplink?url=%s&source=web&baseQuantity=1&requestedQuantity=1',
			rawurlencode( $view )
		);
	}

	/**
	 * Renders the stripped-down import page Bring! scrapes and exits.
	 *
	 * Kept out of the theme on purpose: the page carries nothing but the
	 * shopping list as a Recipe, is marked noindex and never becomes part of
	 * the site's own structured data.
	 *
	 * @return void
	 */
	public static function render_bring_page(): void {

		if ( ! is_singular( 'mmm_meal_plan' ) || ! get_query_var( self::BRING_QUERY_VAR ) ) {
			return;
		}

		$plan_id = (int) get_queried_object_id();

		// Bring! fetches this page itself and enters no password: a
		// protected plan answers with its ordinary page, which asks for it.
		// A code on the address is Bring!'s as much as the reader's — it
		// was handed over in the deep link from the opened plan page.
		if ( Mixmymeals_Post_Types::has_password( $plan_id ) && ! self::access_key_unlocks( $plan_id ) ) {
			return;
		}

		$plan = new self( $plan_id );

		// ?mmm_persons_to_add travels along from bring_deeplink(); invalid is ignored.
		$schema = $plan->with_servings_offset( $plan->requested_servings_offset() )->get_bring_recipe_schema();

		// Nothing to import — let the normal plan page render instead.
		if ( empty( $schema['recipeIngredient'] ) ) {
			return;
		}

		$title     = get_the_title( $plan_id );
		$permalink = get_permalink( $plan_id );

		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, follow', true );

		?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="robots" content="noindex, follow">
	<title><?php echo esc_html( $title ); ?></title>
	<link rel="canonical" href="<?php echo esc_url( $permalink ); ?>">
	<script type="application/ld+json"><?php
		echo wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	?></script>
</head>
<body>
	<h1><?php echo esc_html( $title ); ?></h1>
	<ul>
		<?php foreach ( $schema['recipeIngredient'] as $line ) : ?>
			<li><?php echo esc_html( $line ); ?></li>
		<?php endforeach; ?>
	</ul>
	<p><a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a></p>
</body>
</html>
		<?php

		exit;
	}

	/**
	 * Builds a schema.org/Recipe whose ingredients are the plan's shopping
	 * list — the shape Bring! expects from an import URL.
	 *
	 * @return array Empty array when the plan has no ingredients.
	 */
	public function get_bring_recipe_schema(): array {

		$lines = $this->get_bring_shopping_list_lines();
		if ( ! $lines ) {
			return array();
		}

		$plan_id = $this->post_id;

		$schema = array(
			'@context'         => 'https://schema.org',
			'@type'            => 'Recipe',
			'name'             => get_the_title( $plan_id ),
			'url'              => get_permalink( $plan_id ),
			'recipeIngredient' => $lines,
		);

		$description = Mixmymeals_Post_Types::meta_description( $plan_id );
		if ( '' !== $description ) {
			$schema['description'] = $description;
		}

		$images = Mixmymeals_Post_Types::schema_image_urls( $plan_id );
		if ( $images ) {
			$schema['image'] = $images;
		}

		/**
		 * Filters the Recipe schema handed to Bring! for a meal plan.
		 *
		 * @param array $schema  Schema.org Recipe structure.
		 * @param int   $plan_id Meal plan post ID.
		 */
		return apply_filters( 'mixmymeals_bring_recipe_schema', $schema, $plan_id );
	}

	/**
	 * Shopping list as Bring!-parsable lines ("405 g Möhren", "3 Stück Eier").
	 *
	 * Amount first, then unit, then name: that is the order Bring! splits on.
	 * Indivisible units keep their unit, everything else is collapsed into
	 * grams, mirroring what the shopping list shortcode displays.
	 *
	 * @return string[]
	 */
	public function get_bring_shopping_list_lines(): array {

		$lines = array();

		// Grouping by category would only add headings we cannot use here.
		foreach ( $this->calc_shopping_list( false ) as $ingredients ) {
			foreach ( $ingredients as $key => $data ) {

				$ing_id     = (int) ( $data['ingredient_id'] ?? $key );
				$ingredient = new Mixmymeals_Ingredient( $ing_id );
				if ( ! $ingredient->is_valid() ) {
					continue;
				}

				$name = trim( wp_strip_all_tags( get_the_title( $ing_id ) ) );
				if ( '' === $name ) {
					continue;
				}

				$loose_grams = 0.0;
				$added       = false;
				$density     = (float) ( $ingredient->get_density() ?? 0.0 );

				foreach ( (array) ( $data['units'] ?? array() ) as $unit ) {
					/*
					 * A product's packets go over as their weight: the count
					 * would carry the brand into Bring!, which parses the
					 * unit as part of the article. The weight is what was
					 * rounded up to, so Bring! still buys what the list says.
					 */
					if ( 'product' !== ( $unit['package'] ?? '' ) && Mixmymeals_Ingredient_Amount::counts_on_list( $unit ) ) {
						$lines[] = trim(
							sprintf(
								'%s %s %s',
								Mixmymeals_Ingredient::format_amount( (float) ( $unit['amount'] ?? 0 ) ),
								trim( (string) ( $unit['unit_title'] ?? '' ) ),
								$name
							)
						);
						$added   = true;
					} else {
						$loose_grams += (float) ( $unit['weight_g'] ?? 0 );
					}
				}

				/*
				 * An ingredient bought by volume goes over in millilitres
				 * (4.19.0), whole ones: Bring! reads "250 ml Milch". Measures
				 * the site weighs (counts_on_list()) are in this sum too.
				 */
				if ( $loose_grams > 0 && $density > 0 ) {
					$lines[] = Mixmymeals_Ingredient::format_amount( max( 1, round( $loose_grams / $density ) ) ) . ' ml ' . $name;
					$added   = true;
				} elseif ( $loose_grams > 0 ) {
					$lines[] = Mixmymeals_Ingredient::format_amount( round( $loose_grams ) ) . ' g ' . $name;
					$added   = true;
				}

				// Ingredient without any usable unit: hand over the bare name
				// so it still lands on the list.
				if ( ! $added ) {
					$total   = (float) ( $data['total_weight'] ?? 0 );
					$lines[] = $total > 0
						? Mixmymeals_Ingredient::format_amount( round( $total ) ) . ' g ' . $name
						: $name;
				}
			}
		}

		return $lines;
	}

	/*
	 * =========================================================================
	 * Access codes: a sold PDF opens the plan's page
	 * =========================================================================
	 *
	 * A plan for sale is an ordinary plan with a password, so everything that
	 * already honours a password — listings, REST, schema, noindex, every
	 * is_locked() — holds without a second rule. Each buyer gets a code of
	 * their own, and the address carrying it opens the plan: the code stays in
	 * the address, nothing is redeemed or stored on the visitor's side by the
	 * server. One code opens exactly one plan.
	 *
	 * Codes are short enough to type off paper (K7F2-9QXM-3T: ten random
	 * Crockford base-32 characters, 50 bits, plus a check character), and the
	 * reading forgives what people get wrong: case, spaces, dashes, O for 0,
	 * I or L for 1. The check character tells a typo from an unknown code
	 * before the database is asked.
	 */

	/**
	 * Query and form parameter carrying the code.
	 *
	 * @var string
	 */
	const ACCESS_QUERY_VAR = 'mmm_key';

	/**
	 * Table name without the site prefix.
	 *
	 * @var string
	 */
	const ACCESS_TABLE = 'mmm_access_keys';

	/**
	 * Schema version of the table; raising it runs dbDelta() once more.
	 *
	 * @var int
	 */
	const ACCESS_DB_VERSION = 1;

	/**
	 * Option holding the installed schema version.
	 *
	 * @var string
	 */
	const ACCESS_DB_OPTION = 'mixmymeals_access_keys_db_version';

	/**
	 * Option holding the secret the code hashes are keyed with.
	 *
	 * Its own secret, not wp_hash(): security plugins rotate the salts, and
	 * every code ever sold would stop working with them.
	 *
	 * @var string
	 */
	const ACCESS_SECRET_OPTION = 'mixmymeals_access_key_secret';

	/**
	 * Crockford's base 32: digits and letters without I, L, O and U.
	 *
	 * @var string
	 */
	const ACCESS_ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

	/**
	 * Random characters per code; one check character follows.
	 *
	 * @var int
	 */
	const ACCESS_CODE_LENGTH = 10;

	/**
	 * Failed attempts per address and hour before codes are refused for a
	 * while (filter mixmymeals_access_code_attempts_per_hour).
	 *
	 * @var int
	 */
	const ACCESS_ATTEMPTS_PER_HOUR = 20;

	/**
	 * Seconds between two requests that still count as one visit.
	 *
	 * @var int
	 */
	const ACCESS_VISIT_GAP = 1800;

	/**
	 * Days a revoked or expired code is kept before the daily prune drops it.
	 *
	 * @var int
	 */
	const ACCESS_RETENTION_DAYS = 90;

	/**
	 * Daily event that prunes revoked and expired codes.
	 *
	 * @var string
	 */
	const ACCESS_CRON_HOOK = 'mixmymeals_access_keys_prune';

	/**
	 * Checked codes of this request, keyed by the raw value.
	 *
	 * @var array<string,array>
	 */
	private static $access_checks = array();

	/**
	 * Whether a plan has codes, memoised per request (see has_access_keys()).
	 *
	 * @var array<int,bool>
	 */
	private static $access_plans = array();

	/**
	 * Whether this request's visit has been counted.
	 *
	 * @var bool
	 */
	private static $access_use_recorded = false;

	/**
	 * Attaches the access-code hooks once per request.
	 *
	 * @return void
	 */
	public static function register_access(): void {

		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		add_action( 'init', array( __CLASS__, 'maybe_install_access_table' ), 5 );
		add_action( 'init', array( __CLASS__, 'maybe_schedule_access_prune' ) );
		add_action( self::ACCESS_CRON_HOOK, array( __CLASS__, 'prune_access_keys' ) );

		// The one place the lock is lifted: core's own question, which
		// is_locked() and the_content() both ask.
		add_filter( 'post_password_required', array( __CLASS__, 'filter_access_password_required' ), 10, 2 );

		// Every link to the plan and its meals carries the code along.
		add_filter( 'post_type_link', array( __CLASS__, 'filter_access_link' ), 10, 2 );

		// ...except the addresses that are meant for others.
		add_filter( 'get_canonical_url', array( __CLASS__, 'strip_access_arg' ) );
		add_filter( 'wpseo_canonical', array( __CLASS__, 'strip_access_arg' ) );
		add_filter( 'wpseo_opengraph_url', array( __CLASS__, 'strip_access_arg' ) );

		// Before the Bring! view (10) and before any template is chosen.
		add_action( 'template_redirect', array( __CLASS__, 'access_template_redirect' ), 1 );

		add_action( 'before_delete_post', array( __CLASS__, 'delete_access_keys_of_plan' ) );

		// A premium plan keeps its password whatever an editor's save sends.
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_premium_password' ), 99, 2 );
	}

	/**
	 * The table's full name.
	 *
	 * @return string
	 */
	public static function access_table(): string {
		global $wpdb;

		return $wpdb->prefix . self::ACCESS_TABLE;
	}

	/**
	 * Creates or updates the table when the schema version moved.
	 *
	 * Runs on init rather than on activation, because a deploy copies the
	 * files and never activates anything.
	 *
	 * @return void
	 */
	public static function maybe_install_access_table(): void {

		if ( (int) get_option( self::ACCESS_DB_OPTION, 0 ) >= self::ACCESS_DB_VERSION ) {
			return;
		}

		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::access_table();
		$charset = $wpdb->get_charset_collate();

		// dbDelta() is picky: two spaces after PRIMARY KEY, one field per line.
		dbDelta(
			"CREATE TABLE {$table} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
plan_id bigint(20) unsigned NOT NULL,
key_hash char(64) NOT NULL,
hint char(4) NOT NULL DEFAULT '',
order_ref varchar(100) NOT NULL DEFAULT '',
created datetime NOT NULL,
expires datetime DEFAULT NULL,
revoked datetime DEFAULT NULL,
uses int(10) unsigned NOT NULL DEFAULT 0,
last_used datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY key_hash (key_hash),
KEY plan_id (plan_id)
) {$charset};"
		);

		update_option( self::ACCESS_DB_OPTION, self::ACCESS_DB_VERSION );
	}

	/**
	 * Schedules the daily prune once.
	 *
	 * Its own event: the cleanup's cron runs only while that (unrelated,
	 * off-by-default) setting is on, and old codes must go regardless.
	 *
	 * @return void
	 */
	public static function maybe_schedule_access_prune(): void {

		if ( ! wp_next_scheduled( self::ACCESS_CRON_HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::ACCESS_CRON_HOOK );
		}
	}

	/**
	 * The secret the code hashes are keyed with, created on first use.
	 *
	 * @return string
	 */
	private static function access_secret(): string {

		$secret = (string) get_option( self::ACCESS_SECRET_OPTION, '' );

		if ( strlen( $secret ) < 32 ) {
			$secret = wp_generate_password( 64, true, true );
			add_option( self::ACCESS_SECRET_OPTION, $secret, '', false );
			// Another request may have won the race; its secret counts.
			$secret = (string) get_option( self::ACCESS_SECRET_OPTION, $secret );
		}

		return $secret;
	}

	/**
	 * The stored hash of a normalised code (eleven characters, no dashes).
	 *
	 * @param string $plain Normalised code.
	 * @return string
	 */
	private static function access_code_hash( string $plain ): string {
		return hash_hmac( 'sha256', $plain, self::access_secret() );
	}

	/**
	 * The check character for ten code characters: the first five bits of
	 * their SHA-256, so any slip — a wrong character, two swapped — is
	 * caught 31 times out of 32.
	 *
	 * @param string $body Ten normalised characters.
	 * @return string
	 */
	private static function access_check_char( string $body ): string {
		return self::ACCESS_ALPHABET[ ord( hash( 'sha256', $body, true )[0] ) >> 3 ];
	}

	/**
	 * A new random code, normalised (no dashes).
	 *
	 * @return string
	 */
	private static function generate_access_code(): string {

		$body = '';
		for ( $i = 0; $i < self::ACCESS_CODE_LENGTH; $i++ ) {
			$body .= self::ACCESS_ALPHABET[ random_int( 0, 31 ) ];
		}

		return $body . self::access_check_char( $body );
	}

	/**
	 * A code as printed: K7F2-9QXM-3T.
	 *
	 * @param string $plain Normalised code.
	 * @return string
	 */
	public static function format_access_code( string $plain ): string {
		return implode( '-', str_split( $plain, 4 ) );
	}

	/**
	 * Reads what somebody typed or a link carried, forgivingly.
	 *
	 * Case, spaces and dashes do not matter; O reads as 0, I and L as 1 and
	 * U as V (Crockford's rules), because those are what gets misread off
	 * paper.
	 *
	 * @param string $raw Input.
	 * @return array{status:string, code:string} Status `ok` (with the
	 *         normalised code), `empty`, `malformed` (wrong length or a
	 *         character no code has) or `typo` (the check character disagrees).
	 */
	public static function normalise_access_code( string $raw ): array {

		$value = strtoupper( (string) preg_replace( '/[\s\-‐-―_.]+/u', '', $raw ) );

		if ( '' === $value ) {
			return array(
				'status' => 'empty',
				'code'   => '',
			);
		}

		$value = strtr(
			$value,
			array(
				'O' => '0',
				'I' => '1',
				'L' => '1',
				'U' => 'V',
			)
		);

		if ( strlen( $value ) !== self::ACCESS_CODE_LENGTH + 1
			|| strspn( $value, self::ACCESS_ALPHABET ) !== strlen( $value ) ) {
			return array(
				'status' => 'malformed',
				'code'   => '',
			);
		}

		$body = substr( $value, 0, self::ACCESS_CODE_LENGTH );

		if ( self::access_check_char( $body ) !== substr( $value, -1 ) ) {
			return array(
				'status' => 'typo',
				'code'   => '',
			);
		}

		return array(
			'status' => 'ok',
			'code'   => $value,
		);
	}

	/**
	 * Issues a new code for a plan.
	 *
	 * The code itself is returned once and never stored — only its hash and
	 * its first four characters, which tell codes apart in the list.
	 *
	 * @param int      $plan_id   Meal plan post ID.
	 * @param string   $order_ref Order number from the shop, optional.
	 * @param int|null $expires   Unix time the code stops working, or null.
	 * @return array|WP_Error The stored row (see access_key_row()) plus
	 *                        `code` (as printed) and `url`.
	 */
	public static function create_access_key( int $plan_id, string $order_ref = '', ?int $expires = null ) {

		if ( 'mmm_meal_plan' !== get_post_type( $plan_id ) ) {
			return new WP_Error( 'not_a_plan', __( 'Access codes can only be issued for meal plans.', 'mixmymeals' ) );
		}

		self::maybe_install_access_table();

		global $wpdb;

		$order_ref = substr( sanitize_text_field( $order_ref ), 0, 100 );

		// A collision of 50 random bits is all but impossible; the unique
		// index would refuse it, and a second draw settles it.
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {

			$plain = self::generate_access_code();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
			$inserted = $wpdb->insert(
				self::access_table(),
				array(
					'plan_id'   => $plan_id,
					'key_hash'  => self::access_code_hash( $plain ),
					'hint'      => substr( $plain, 0, 4 ),
					'order_ref' => $order_ref,
					'created'   => gmdate( 'Y-m-d H:i:s' ),
					'expires'   => null === $expires ? null : gmdate( 'Y-m-d H:i:s', $expires ),
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s' )
			);

			if ( $inserted ) {
				$row = self::get_access_key( (int) $wpdb->insert_id );

				if ( null === $row ) {
					break;
				}

				unset( self::$access_plans[ $plan_id ] );

				$row['code'] = self::format_access_code( $plain );
				$row['url']  = self::access_url( $plan_id, $plain );

				return $row;
			}
		}

		return new WP_Error( 'not_stored', __( 'The access code could not be stored.', 'mixmymeals' ) );
	}

	/**
	 * The address that opens a plan with a code.
	 *
	 * @param int    $plan_id Meal plan post ID.
	 * @param string $plain   Code, normalised or as printed.
	 * @return string
	 */
	public static function access_url( int $plan_id, string $plain ): string {

		$read = self::normalise_access_code( $plain );
		$base = self::strip_access_arg( (string) get_permalink( $plan_id ) );

		if ( 'ok' !== $read['status'] || '' === $base ) {
			return $base;
		}

		return add_query_arg( self::ACCESS_QUERY_VAR, self::format_access_code( $read['code'] ), $base );
	}

	/**
	 * A stored row in the shape every caller reads.
	 *
	 * @param object|array $row Database row.
	 * @return array{id:int, plan_id:int, hint:string, order_ref:string, created:string, expires:?string, revoked:?string, uses:int, last_used:?string, status:string}
	 *         Times in UTC (Y-m-d H:i:s); status `active`, `revoked` or `expired`.
	 */
	private static function access_key_row( $row ): array {

		$row = (array) $row;

		$key = array(
			'id'        => (int) $row['id'],
			'plan_id'   => (int) $row['plan_id'],
			'hint'      => (string) $row['hint'],
			'order_ref' => (string) $row['order_ref'],
			'created'   => (string) $row['created'],
			'expires'   => empty( $row['expires'] ) ? null : (string) $row['expires'],
			'revoked'   => empty( $row['revoked'] ) ? null : (string) $row['revoked'],
			'uses'      => (int) $row['uses'],
			'last_used' => empty( $row['last_used'] ) ? null : (string) $row['last_used'],
		);

		if ( null !== $key['revoked'] ) {
			$key['status'] = 'revoked';
		} elseif ( null !== $key['expires'] && strtotime( $key['expires'] . ' UTC' ) <= time() ) {
			$key['status'] = 'expired';
		} else {
			$key['status'] = 'active';
		}

		return $key;
	}

	/**
	 * One stored code by its ID.
	 *
	 * @param int $id Row ID.
	 * @return array|null See access_key_row().
	 */
	public static function get_access_key( int $id ): ?array {

		global $wpdb;

		if ( $id <= 0 || ! self::access_table_exists() ) {
			return null;
		}

		$table = self::access_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, name from the prefix.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );

		return $row ? self::access_key_row( $row ) : null;
	}

	/**
	 * The codes issued for a plan, newest first.
	 *
	 * @param int $plan_id Meal plan post ID.
	 * @return array[] See access_key_row().
	 */
	public static function get_access_keys( int $plan_id ): array {

		global $wpdb;

		if ( $plan_id <= 0 || ! self::access_table_exists() ) {
			return array();
		}

		$table = self::access_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, name from the prefix.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE plan_id = %d ORDER BY id DESC", $plan_id ) );

		return array_map( array( __CLASS__, 'access_key_row' ), (array) $rows );
	}

	/**
	 * Whether any code has been issued for a plan (in any state) — what
	 * makes its locked page ask for a code rather than a password.
	 *
	 * @param int $plan_id Meal plan post ID.
	 * @return bool
	 */
	public static function has_access_keys( int $plan_id ): bool {

		if ( ! isset( self::$access_plans[ $plan_id ] ) ) {
			global $wpdb;

			$table = self::access_table();
			$found = false;
			if ( self::access_table_exists() ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, name from the prefix.
				$found = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE plan_id = %d LIMIT 1", $plan_id ) );
			}
			self::$access_plans[ $plan_id ] = $found;
		}

		return self::$access_plans[ $plan_id ];
	}

	/**
	 * Finds the stored code a typed one stands for, without judging it.
	 *
	 * @param string $raw Input.
	 * @return array|null See access_key_row().
	 */
	public static function find_access_key( string $raw ): ?array {

		global $wpdb;

		$read = self::normalise_access_code( $raw );

		if ( 'ok' !== $read['status'] || ! self::access_table_exists() ) {
			return null;
		}

		$table = self::access_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, name from the prefix.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE key_hash = %s", self::access_code_hash( $read['code'] ) ) );

		return $row ? self::access_key_row( $row ) : null;
	}

	/**
	 * Revokes a code or gives it back.
	 *
	 * @param int  $id      Row ID.
	 * @param bool $revoked True to revoke.
	 * @return bool Whether the row exists.
	 */
	public static function set_access_key_revoked( int $id, bool $revoked ): bool {

		global $wpdb;

		if ( null === self::get_access_key( $id ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$wpdb->update(
			self::access_table(),
			array( 'revoked' => $revoked ? gmdate( 'Y-m-d H:i:s' ) : null ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		self::$access_checks = array();

		return true;
	}

	/**
	 * Whether the table is there (before the first init on a fresh deploy,
	 * or during uninstall, it may not be).
	 *
	 * @return bool
	 */
	private static function access_table_exists(): bool {
		return (int) get_option( self::ACCESS_DB_OPTION, 0 ) >= 1;
	}

	/**
	 * Checks a code: is it one, is it ours, may it still be used.
	 *
	 * Memoised per value. Failed attempts are counted per address (hashed)
	 * and hour; past the limit nothing is looked up until the hour is over.
	 *
	 * @param string $raw Input.
	 * @return array{status:string, code:string, key:?array} Status `ok`,
	 *         `empty`, `malformed`, `typo`, `unknown`, `revoked`, `expired`,
	 *         `unavailable` (the plan is not published) or `throttled`.
	 *         `code` is the code as printed where it could be read.
	 */
	public static function check_access_code( string $raw ): array {

		if ( isset( self::$access_checks[ $raw ] ) ) {
			return self::$access_checks[ $raw ];
		}

		$read   = self::normalise_access_code( $raw );
		$result = array(
			'status' => $read['status'],
			'code'   => 'ok' === $read['status'] ? self::format_access_code( $read['code'] ) : '',
			'key'    => null,
		);

		if ( 'empty' !== $read['status'] ) {

			if ( self::access_attempts_exhausted() ) {
				$result['status'] = 'throttled';
			} elseif ( 'ok' === $read['status'] ) {
				$key = self::find_access_key( $read['code'] );

				if ( null === $key ) {
					$result['status'] = 'unknown';
				} elseif ( 'active' !== $key['status'] ) {
					$result['status'] = $key['status'];
					$result['key']    = $key;
				} elseif ( 'publish' !== get_post_status( $key['plan_id'] ) ) {
					$result['status'] = 'unavailable';
					$result['key']    = $key;
				} else {
					$result['key'] = $key;
				}
			}

			if ( in_array( $result['status'], array( 'malformed', 'typo', 'unknown' ), true ) ) {
				self::count_access_attempt();
			}
		}

		self::$access_checks[ $raw ] = $result;

		return $result;
	}

	/**
	 * The transient counting this address's failed attempts.
	 *
	 * @return string
	 */
	private static function access_attempts_key(): string {

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';

		return 'mmm_rl_access_' . wp_hash( $ip ); // Keyed, so the counter cannot be reversed to the IP.
	}

	/**
	 * Whether this address has used up its failed attempts for the hour.
	 *
	 * @return bool
	 */
	private static function access_attempts_exhausted(): bool {

		$limit = (int) apply_filters( 'mixmymeals_access_code_attempts_per_hour', self::ACCESS_ATTEMPTS_PER_HOUR );

		return $limit > 0 && (int) get_transient( self::access_attempts_key() ) >= $limit;
	}

	/**
	 * Counts one failed attempt.
	 *
	 * @return void
	 */
	private static function count_access_attempt(): void {

		$key = self::access_attempts_key();

		set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
	}

	/**
	 * The raw code this request carries: the address on a page, the posted
	 * fields on an AJAX call (frontend.js sends the page's along).
	 *
	 * @return string '' when there is none.
	 */
	public static function requested_access_raw(): string {

		// phpcs:disable WordPress.Security.NonceVerification -- a code is its own credential.
		$raw = '';
		if ( isset( $_GET[ self::ACCESS_QUERY_VAR ] ) && is_string( $_GET[ self::ACCESS_QUERY_VAR ] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_GET[ self::ACCESS_QUERY_VAR ] ) );
		} elseif ( isset( $_POST[ self::ACCESS_QUERY_VAR ] ) && is_string( $_POST[ self::ACCESS_QUERY_VAR ] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_POST[ self::ACCESS_QUERY_VAR ] ) );
		}
		// phpcs:enable

		return substr( $raw, 0, 40 );
	}

	/**
	 * Whether the request carries a code parameter at all, valid or not.
	 *
	 * @return bool
	 */
	public static function has_access_param(): bool {
		return '' !== self::requested_access_raw();
	}

	/**
	 * The check of this request's code (see check_access_code()); a valid one
	 * counts as a visit, at most once per ACCESS_VISIT_GAP.
	 *
	 * @return array{status:string, code:string, key:?array}
	 */
	public static function requested_access(): array {

		$check = self::check_access_code( self::requested_access_raw() );

		if ( 'ok' === $check['status'] && ! self::$access_use_recorded ) {
			self::$access_use_recorded = true;
			self::record_access_use( $check['key'] );
		}

		return $check;
	}

	/**
	 * Counts a visit and notes its time.
	 *
	 * @param array $key See access_key_row().
	 * @return void
	 */
	private static function record_access_use( array $key ): void {

		if ( null !== $key['last_used'] && strtotime( $key['last_used'] . ' UTC' ) > time() - self::ACCESS_VISIT_GAP ) {
			return;
		}

		global $wpdb;

		$table = self::access_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, name from the prefix.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET uses = uses + 1, last_used = %s WHERE id = %d", gmdate( 'Y-m-d H:i:s' ), $key['id'] ) );
	}

	/**
	 * The plan a post belongs to for access: a meal's plan, else itself.
	 *
	 * @param int $post_id Plan or meal ID.
	 * @return int 0 for anything else.
	 */
	private static function access_plan_of( int $post_id ): int {

		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return 0;
		}

		if ( 'mmm_meal_plan' === $post->post_type ) {
			return (int) $post->ID;
		}

		if ( 'mmm_meal' === $post->post_type && 'mmm_meal_plan' === get_post_type( (int) $post->post_parent ) ) {
			return (int) $post->post_parent;
		}

		return 0;
	}

	/**
	 * Whether this request's code opens a plan (or a meal's plan).
	 *
	 * @param int $post_id Plan or meal ID.
	 * @return bool
	 */
	public static function access_key_unlocks( int $post_id ): bool {

		if ( ! self::has_access_param() ) {
			return false;
		}

		$plan_id = self::access_plan_of( $post_id );
		$check   = self::requested_access();

		return $plan_id > 0 && 'ok' === $check['status'] && $check['key']['plan_id'] === $plan_id;
	}

	/**
	 * Lifts the password for the plan the request's code opens.
	 *
	 * @param bool         $required Whether core asks for the password.
	 * @param WP_Post|null $post     The post.
	 * @return bool
	 */
	public static function filter_access_password_required( $required, $post ) {

		if ( ! $required || ! $post instanceof WP_Post || 'mmm_meal_plan' !== $post->post_type ) {
			return $required;
		}

		// Nobody knows a premium plan's password, so whoever may edit it
		// must not need it.
		if ( self::is_premium( (int) $post->ID ) && current_user_can( 'edit_post', (int) $post->ID ) ) {
			return false;
		}

		return self::access_key_unlocks( (int) $post->ID ) ? false : $required;
	}

	/*
	 * -------------------------------------------------------------------------
	 * Premium plans: open with an access code and nothing else
	 * -------------------------------------------------------------------------
	 *
	 * A premium plan is a plan with codes whose password nobody knows: the
	 * switch sets a random one, so every rule that honours a password holds
	 * (listings, REST, schema, noindex, is_locked()), and the page offers the
	 * code field only. Editors pass without a code. Switching it off clears
	 * the password — the plan is public then.
	 */

	/**
	 * Plan meta marking a premium plan ('1'; no row = not premium).
	 *
	 * @var string
	 */
	const META_PREMIUM = '_mmm_premium';

	/**
	 * Whether a plan opens with an access code only.
	 *
	 * @param int $plan_id Meal plan post ID.
	 * @return bool
	 */
	public static function is_premium( int $plan_id ): bool {
		return $plan_id > 0
			&& 'mmm_meal_plan' === get_post_type( $plan_id )
			&& '1' === (string) get_post_meta( $plan_id, self::META_PREMIUM, true );
	}

	/**
	 * Makes a plan premium (random password) or ordinary again (no password).
	 *
	 * The password is written straight to the row: wp_update_post() would run
	 * every save_post hook again, from inside the plan's own save.
	 *
	 * @param int  $plan_id Meal plan post ID.
	 * @param bool $premium On or off.
	 * @return void
	 */
	public static function set_premium( int $plan_id, bool $premium ): void {

		if ( 'mmm_meal_plan' !== get_post_type( $plan_id ) || self::is_premium( $plan_id ) === $premium ) {
			return;
		}

		if ( $premium ) {
			update_post_meta( $plan_id, self::META_PREMIUM, '1' );
		} else {
			delete_post_meta( $plan_id, self::META_PREMIUM );
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- see above; the cache is cleaned right after.
		$wpdb->update(
			$wpdb->posts,
			array( 'post_password' => $premium ? self::premium_password() : '' ),
			array( 'ID' => $plan_id ),
			array( '%s' ),
			array( '%d' )
		);

		clean_post_cache( $plan_id );
	}

	/**
	 * A password nobody is told.
	 *
	 * @return string
	 */
	private static function premium_password(): string {
		return wp_generate_password( 32, false );
	}

	/**
	 * Keeps a premium plan's password through any save: the block editor
	 * and the classic visibility box send "public" for a password they were
	 * never shown. Switching premium off is the way to open the plan.
	 *
	 * @param array $data    Slashed post data about to be written.
	 * @param array $postarr Raw post data.
	 * @return array
	 */
	public static function keep_premium_password( $data, $postarr ) {

		$id = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;

		if ( ! $id || ! is_array( $data ) || 'mmm_meal_plan' !== ( $data['post_type'] ?? '' ) || ! self::is_premium( $id ) ) {
			return $data;
		}

		if ( '' === (string) ( $data['post_password'] ?? '' ) ) {
			$stored                = (string) get_post_field( 'post_password', $id, 'raw' );
			$data['post_password'] = '' !== $stored ? $stored : self::premium_password();
		}

		return $data;
	}

	/**
	 * Carries the code along on every link to the plan it opens and its
	 * meals, so nobody who came in with it is locked out one click later.
	 *
	 * @param string  $link Permalink.
	 * @param WP_Post $post The post.
	 * @return string
	 */
	public static function filter_access_link( $link, $post ) {

		if ( ! $post instanceof WP_Post
			|| ! in_array( $post->post_type, array( 'mmm_meal_plan', 'mmm_meal' ), true )
			|| ( is_admin() && ! wp_doing_ajax() )
			|| ! self::has_access_param() ) {
			return $link;
		}

		$plan_id = self::access_plan_of( (int) $post->ID );

		if ( ! $plan_id || ! self::access_key_unlocks( $plan_id ) || ! Mixmymeals_Post_Types::has_password( $plan_id ) ) {
			return $link;
		}

		return add_query_arg( self::ACCESS_QUERY_VAR, self::requested_access()['code'], $link );
	}

	/**
	 * Takes the code out of an address meant for somebody else: canonical,
	 * social tags, the share and mail actions.
	 *
	 * @param mixed $url Address.
	 * @return mixed
	 */
	public static function strip_access_arg( $url ) {

		if ( ! is_string( $url ) || false === strpos( $url, self::ACCESS_QUERY_VAR . '=' ) ) {
			return $url;
		}

		return remove_query_arg( self::ACCESS_QUERY_VAR, $url );
	}

	/**
	 * A page carrying a code: kept out of caches and referrers, and sent on
	 * to its plan when the code opens a different page's plan — which is how
	 * the code field on a page of its own ([mmm_access_code]) leads anywhere.
	 *
	 * @return void
	 */
	public static function access_template_redirect(): void {

		if ( ! self::has_access_param() ) {
			return;
		}

		// The page differs per code and a revoked code must stop working at
		// once: no page cache, no referrer carrying the code elsewhere.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the page caches' own switch.
		}
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );

		$check = self::requested_access();

		if ( 'ok' !== $check['status'] ) {
			return;
		}

		$plan_id = $check['key']['plan_id'];
		$current = is_singular() ? self::access_plan_of( (int) get_queried_object_id() ) : 0;

		if ( $current === $plan_id ) {
			return;
		}

		wp_safe_redirect( self::access_url( $plan_id, $check['code'] ), 302, 'MixMyMeals' );
		exit;
	}

	/**
	 * What a page says about a code that did not open it.
	 *
	 * @param string $status See check_access_code().
	 * @return string Plain text; '' for `ok` and `empty`.
	 */
	public static function access_status_message( string $status ): string {

		switch ( $status ) {
			case 'malformed':
				return __( 'That does not look like an access code. It has eleven characters, like K7F2-9QXM-3T.', 'mixmymeals' );
			case 'typo':
				return __( 'There seems to be a typo in this code. Please check it again — upper or lower case and O or 0 do not matter.', 'mixmymeals' );
			case 'unknown':
				return __( 'We do not know this code. Please check it again.', 'mixmymeals' );
			case 'revoked':
				return __( 'This code is no longer valid.', 'mixmymeals' );
			case 'expired':
				return __( 'This code has expired.', 'mixmymeals' );
			case 'unavailable':
				return __( 'This meal plan is not available at the moment.', 'mixmymeals' );
			case 'throttled':
				return __( 'Too many attempts. Please try again in an hour.', 'mixmymeals' );
		}

		return '';
	}

	/**
	 * Deletes the codes of a plan that is being deleted.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function delete_access_keys_of_plan( $post_id ): void {

		$post_id = (int) $post_id;

		if ( 'mmm_meal_plan' !== get_post_type( $post_id ) || ! self::access_table_exists() ) {
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$deleted = (int) $wpdb->delete( self::access_table(), array( 'plan_id' => $post_id ), array( '%d' ) );

		unset( self::$access_plans[ $post_id ] );

		if ( $deleted && class_exists( 'Mixmymeals_Cleanup' ) ) {
			Mixmymeals_Cleanup::record( 'access_keys', $deleted );
		}
	}

	/**
	 * Drops codes revoked or expired more than ACCESS_RETENTION_DAYS ago
	 * (filter mixmymeals_access_key_retention_days; 0 keeps them).
	 *
	 * @return int Number of codes deleted.
	 */
	public static function prune_access_keys(): int {

		$days = (int) apply_filters( 'mixmymeals_access_key_retention_days', self::ACCESS_RETENTION_DAYS );

		if ( $days <= 0 || ! self::access_table_exists() ) {
			return 0;
		}

		global $wpdb;

		$table  = self::access_table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, name from the prefix.
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE ( revoked IS NOT NULL AND revoked < %s ) OR ( expires IS NOT NULL AND expires < %s )", $cutoff, $cutoff ) );

		if ( $deleted && class_exists( 'Mixmymeals_Cleanup' ) ) {
			Mixmymeals_Cleanup::record( 'access_keys', $deleted );
		}

		return $deleted;
	}

	/**
	 * Whether any code has been issued on this site — the privacy text
	 * describes bought plans only then.
	 *
	 * @return bool
	 */
	public static function access_codes_in_use(): bool {

		if ( ! self::access_table_exists() ) {
			return false;
		}

		global $wpdb;

		$table = self::access_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, name from the prefix.
		return (bool) $wpdb->get_var( "SELECT 1 FROM {$table} LIMIT 1" );
	}

	/**
	 * Days a revoked or expired code is kept, as the privacy text states it.
	 *
	 * @return int 0 = kept as long as the plan.
	 */
	public static function access_retention_days(): int {
		return max( 0, (int) apply_filters( 'mixmymeals_access_key_retention_days', self::ACCESS_RETENTION_DAYS ) );
	}
}
