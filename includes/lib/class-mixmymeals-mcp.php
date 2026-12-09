<?php
/**
 * Remote MCP server: the plugin's tools for AI assistants, over HTTP.
 *
 * Three parts, one subject — letting an assistant such as Claude work on the
 * site from anywhere (claude.ai, the phone app, Claude Code):
 *
 * - Every tool is a WordPress ability (`mixmymeals/…`, core's Abilities API)
 *   whose callback dispatches the plugin's own REST route internally, so the
 *   tools add no logic of their own: rights, validation and answers are the
 *   routes'. Definitions live in `mcp-tools.json` beside this file.
 * - `/wp-json/mixmymeals/v1/mcp` speaks MCP's Streamable HTTP transport,
 *   stateless and without streams: one JSON-RPC message in, one JSON answer
 *   out. It lists and calls those abilities.
 * - An OAuth 2.1 authorization server (discovery under `/.well-known/`,
 *   dynamic client registration, consent after the WordPress login, rotating
 *   refresh tokens) issues bearer tokens that are honoured on that one route
 *   only. Application passwords keep working there too.
 *
 * Nothing here depends on another plugin.
 *
 * @package MixMyMeals
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP endpoint, abilities and the OAuth server behind them.
 */
class Mixmymeals_Mcp {

	/**
	 * REST namespace and route of the MCP endpoint.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'mixmymeals/v1';

	/**
	 * Route below the namespace.
	 *
	 * @var string
	 */
	const REST_ROUTE = '/mcp';

	/**
	 * Protocol versions this server speaks, newest first.
	 *
	 * @var string[]
	 */
	const PROTOCOL_VERSIONS = array( '2025-11-25', '2025-06-18', '2025-03-26' );

	/**
	 * What an account needs to connect and to call a tool — the REST API's
	 * own base capability.
	 *
	 * @var string
	 */
	const CAPABILITY = 'edit_others_posts';

	/**
	 * Ability namespace and category slug.
	 *
	 * @var string
	 */
	const ABILITY_PREFIX = 'mixmymeals';

	/**
	 * First path segment of the OAuth endpoints below the home URL.
	 *
	 * @var string
	 */
	const OAUTH_PATH = 'mmm-oauth';

	/**
	 * The one scope there is.
	 *
	 * @var string
	 */
	const SCOPE = 'mcp';

	/**
	 * Lifetimes in seconds.
	 *
	 * @var int
	 */
	const CODE_TTL    = 600;
	const ACCESS_TTL  = HOUR_IN_SECONDS;
	const REFRESH_TTL = 30 * DAY_IN_SECONDS;

	/**
	 * Client registrations per address and hour.
	 *
	 * @var int
	 */
	const REGISTER_PER_HOUR = 20;

	/**
	 * Tables without the site prefix.
	 *
	 * @var string
	 */
	const CLIENTS_TABLE = 'mmm_oauth_clients';
	const TOKENS_TABLE  = 'mmm_oauth_tokens';

	/**
	 * Schema version of both tables and the option holding the installed one.
	 *
	 * @var int|string
	 */
	const DB_VERSION = 1;
	const DB_OPTION  = 'mixmymeals_oauth_db_version';

	/**
	 * Option holding the secret token hashes are keyed with — its own, not
	 * wp_hash(), so rotated salts do not disconnect everybody.
	 *
	 * @var string
	 */
	const SECRET_OPTION = 'mixmymeals_oauth_secret';

	/**
	 * Daily event that drops expired tokens and unused clients.
	 *
	 * @var string
	 */
	const CRON_HOOK = 'mixmymeals_oauth_prune';

	/**
	 * Tool definitions, decoded once: `assoc` for the abilities, `raw`
	 * (objects kept) for tools/list, where `{}` must not become `[]`.
	 *
	 * @var array{assoc: array, raw: array}|null
	 */
	private static $definitions = null;

	/**
	 * Whether this request presented a bearer token that was not accepted.
	 *
	 * @var bool
	 */
	private static $bearer_rejected = false;

	/**
	 * The account a bearer logged in this request (0 = none).
	 *
	 * @var int
	 */
	private static $bearer_user = 0;

	/**
	 * Whether the MCP answer of this request has no body (202).
	 *
	 * @var bool
	 */
	private static $empty_answer = false;

	/**
	 * Attaches the hooks once per request.
	 *
	 * @return void
	 */
	public static function register(): void {

		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		add_action( 'init', array( __CLASS__, 'maybe_install_tables' ), 5 );
		add_action( 'init', array( __CLASS__, 'maybe_schedule_prune' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'prune' ) );

		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_ability_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );

		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		// After application passwords (20): a Basic login wins, a bearer is next.
		add_filter( 'determine_current_user', array( __CLASS__, 'authenticate_bearer' ), 30 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest_guard' ), 0, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'add_authenticate_header' ), 10, 3 );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serve_empty_answer' ), 10, 4 );
		add_filter( 'rest_allowed_cors_headers', array( __CLASS__, 'allowed_cors_headers' ) );
		add_filter( 'rest_exposed_cors_headers', array( __CLASS__, 'exposed_cors_headers' ) );

		// Discovery documents and the OAuth endpoints are plain front-end
		// addresses: the consent page needs the login cookie, which the REST
		// API ignores without a nonce.
		add_action( 'parse_request', array( __CLASS__, 'handle_public_paths' ), 0 );

		add_action( 'show_user_profile', array( __CLASS__, 'render_profile_section' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'render_profile_section' ) );
		add_action( 'admin_post_mmm_oauth_revoke', array( __CLASS__, 'handle_revoke_link' ) );
		add_action( 'admin_notices', array( __CLASS__, 'revoke_notice' ) );
		add_action( 'deleted_user', array( __CLASS__, 'delete_user_tokens' ) );
	}

	/*
	-------------------------------------------------------------------------
	 * Addresses
	 * ---------------------------------------------------------------------- */

	/**
	 * The MCP endpoint — what one enters as the connector's address.
	 *
	 * @return string
	 */
	public static function endpoint_url(): string {
		return self::on_request_host( rest_url( self::REST_NAMESPACE . self::REST_ROUTE ) );
	}

	/**
	 * The home host and its twin with or without "www.".
	 *
	 * @return string[]
	 */
	private static function own_hosts(): array {

		$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$twin = 0 === strpos( $home, 'www.' ) ? substr( $home, 4 ) : 'www.' . $home;

		return array( $home, $twin );
	}

	/**
	 * The host this request came in on, when it is one of the site's own;
	 * else the home host.
	 *
	 * A connector entered as speisengeplant.de must be told it is talking to
	 * speisengeplant.de, not www.speisengeplant.de: MCP clients check that
	 * the resource the server names is the address they were given, and
	 * stop when it is not.
	 *
	 * @return string
	 */
	private static function request_host(): string {

		$host  = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) preg_replace( '/:\d+$/', '', sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) ) : '';
		$hosts = self::own_hosts();

		return in_array( $host, $hosts, true ) ? $host : $hosts[0];
	}

	/**
	 * A URL of the site, moved onto the request's host.
	 *
	 * @param string $url URL on the home host.
	 * @return string
	 */
	private static function on_request_host( string $url ): string {

		$home = self::own_hosts()[0];
		$host = self::request_host();

		return $host === $home ? $url : (string) preg_replace( '#^(https?://)' . preg_quote( $home, '#' ) . '(?=[:/]|$)#i', '$1' . $host, $url );
	}

	/**
	 * Whether a URL names the MCP endpoint on one of the site's hosts.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_own_endpoint( string $url ): bool {

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! in_array( $host, self::own_hosts(), true ) ) {
			return false;
		}

		$home_url = (string) preg_replace( '#^(https?://)[^/:]+#i', '$1' . self::own_hosts()[0], $url );

		return untrailingslashit( $home_url ) === untrailingslashit( rest_url( self::REST_NAMESPACE . self::REST_ROUTE ) );
	}

	/**
	 * The authorization server's identifier: the site's home URL.
	 *
	 * @return string
	 */
	public static function issuer(): string {
		return untrailingslashit( self::on_request_host( home_url() ) );
	}

	/**
	 * Address of an OAuth endpoint.
	 *
	 * @param string $name authorize, token, register or revoke.
	 * @return string
	 */
	public static function oauth_url( string $name ): string {
		return home_url( '/' . self::OAUTH_PATH . '/' . $name );
	}

	/**
	 * Where a well-known document for a URL lives (RFC 8414 / RFC 9728): the
	 * suffix goes between host and path.
	 *
	 * @param string $suffix e.g. oauth-protected-resource.
	 * @param string $url    The identifier the document describes.
	 * @return string
	 */
	private static function well_known_url( string $suffix, string $url ): string {

		$parts = wp_parse_url( $url );
		$path  = untrailingslashit( $parts['path'] ?? '' );
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';

		return $parts['scheme'] . '://' . $parts['host'] . $port . '/.well-known/' . $suffix . $path;
	}

	/**
	 * The protected-resource metadata of the endpoint.
	 *
	 * @return string
	 */
	public static function resource_metadata_url(): string {
		return self::well_known_url( 'oauth-protected-resource', self::endpoint_url() );
	}

	/**
	 * Path of the current request, without query and trailing slash.
	 *
	 * @return string
	 */
	private static function request_path(): string {

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared, never printed.

		return untrailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
	}

	/**
	 * Whether this request is addressed to the MCP endpoint.
	 *
	 * Decided from the address alone, because determine_current_user runs
	 * long before the REST API knows its route.
	 *
	 * @return bool
	 */
	public static function is_endpoint_request(): bool {

		if ( wp_doing_ajax() || wp_doing_cron() || is_admin() ) {
			return false;
		}

		$route = '/' . self::REST_NAMESPACE . self::REST_ROUTE;
		$path  = self::request_path();

		// WordPress lets a rest_route parameter win over the address, so
		// one naming another route (…/mcp?rest_route=/wp/v2/users) is no
		// request to this endpoint. rest_guard() checks the route again.
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- routing, compared only.
		foreach ( array( $_GET, $_POST ) as $source ) {
			if ( isset( $source['rest_route'] ) ) {
				$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
				return is_string( $source['rest_route'] ) && untrailingslashit( wp_unslash( $source['rest_route'] ) ) === $route
					&& in_array( $path, array( $home, $home . '/index.php' ), true );
			}
		}
		// phpcs:enable

		// Built by hand, not with rest_url(): this runs inside
		// determine_current_user, which other plugins may reach before
		// $wp_rewrite exists (rest_url() then dies with a fatal error).
		$home = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );

		return '' !== $path && $home . '/' . rest_get_url_prefix() . $route === $path;
	}

	/*
	-------------------------------------------------------------------------
	 * Tool definitions and abilities
	 * ---------------------------------------------------------------------- */

	/**
	 * The tool definitions.
	 *
	 * @param bool $raw Objects kept as objects (for JSON output).
	 * @return array
	 */
	public static function definitions( bool $raw = false ): array {

		if ( null === self::$definitions ) {
			$json = (string) file_get_contents( __DIR__ . '/mcp-tools.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the plugin.

			$assoc = array();
			foreach ( (array) json_decode( $json, true ) as $tool ) {
				$assoc[ $tool['name'] ] = $tool;
			}

			$objects = array();
			foreach ( (array) json_decode( $json ) as $tool ) {
				$objects[ $tool->name ] = $tool;
			}

			self::$definitions = array(
				'assoc' => $assoc,
				'raw'   => $objects,
			);
		}

		return self::$definitions[ $raw ? 'raw' : 'assoc' ];
	}

	/**
	 * The ability name of a tool: mmm_get_recipe → mixmymeals/get-recipe.
	 *
	 * @param string $tool Tool name.
	 * @return string
	 */
	public static function ability_name( string $tool ): string {
		return self::ABILITY_PREFIX . '/' . str_replace( '_', '-', (string) preg_replace( '/^mmm_/', '', $tool ) );
	}

	/**
	 * Whether a tool only reads.
	 *
	 * @param array $definition Tool definition.
	 * @return bool
	 */
	private static function is_read_only( array $definition ): bool {
		return 'GET' === $definition['route']['method'];
	}

	/**
	 * Whether a tool may delete or overwrite beyond the item it names.
	 *
	 * @param array $definition Tool definition.
	 * @return bool
	 */
	private static function is_destructive( array $definition ): bool {
		return 'DELETE' === $definition['route']['method']
			|| ! empty( $definition['route']['destructive'] )
			|| ! empty( $definition['route']['delete_if'] );
	}

	/**
	 * A short label from the description's first sentence.
	 *
	 * @param array $definition Tool definition.
	 * @return string
	 */
	private static function label( array $definition ): string {

		$first = preg_split( '/(?<=[.!?])\s|\s\(/u', (string) $definition['description'], 2 );
		$label = rtrim( trim( (string) ( $first[0] ?? '' ) ), '.' );

		return '' !== $label ? wp_html_excerpt( $label, 80, '…' ) : $definition['name'];
	}

	/**
	 * Registers the ability category.
	 *
	 * @return void
	 */
	public static function register_ability_category(): void {

		wp_register_ability_category(
			self::ABILITY_PREFIX,
			array(
				'label'       => 'MixMyMeals',
				'description' => __( 'Recipes, ingredients, products and meal plans of MixMyMeals.', 'mixmymeals' ),
			)
		);
	}

	/**
	 * Registers one ability per tool.
	 *
	 * @return void
	 */
	public static function register_abilities(): void {

		foreach ( self::definitions() as $name => $definition ) {

			$read_only = self::is_read_only( $definition );

			wp_register_ability(
				self::ability_name( $name ),
				array(
					'label'               => self::label( $definition ),
					'description'         => $definition['description'],
					'category'            => self::ABILITY_PREFIX,
					'input_schema'        => $definition['inputSchema'],
					'execute_callback'    => static function ( $input = null ) use ( $name ) {
						return Mixmymeals_Mcp::run_tool( $name, is_array( $input ) ? $input : array() );
					},
					'permission_callback' => array( __CLASS__, 'may_use_tools' ),
					'meta'                => array(
						'show_in_rest' => true,
						'mcp_tool'     => $name,
						'annotations'  => array(
							'readonly'    => $read_only,
							'destructive' => ! $read_only && self::is_destructive( $definition ),
							'idempotent'  => $read_only,
						),
					),
				)
			);
		}
	}

	/**
	 * Whether the current account may use the tools at all. Each route still
	 * checks its own rights.
	 *
	 * @return bool
	 */
	public static function may_use_tools(): bool {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * Runs a tool: builds the REST request its definition describes and
	 * dispatches it internally.
	 *
	 * @param string $name Tool name.
	 * @param array  $args Arguments as the client sent them.
	 * @return mixed|WP_Error The route's answer.
	 */
	public static function run_tool( string $name, array $args ) {

		$definitions = self::definitions();
		if ( ! isset( $definitions[ $name ] ) ) {
			return new WP_Error( 'mmm_mcp_unknown_tool', sprintf( 'Unknown tool: %s', $name ) );
		}

		$route = $definitions[ $name ]['route'];

		// The generic tools address a REST collection by name; only the
		// site's content may be named, never users, settings or plugins.
		foreach ( array(
			'post_type' => self::allowed_post_type_bases(),
			'taxonomy'  => self::allowed_taxonomy_bases(),
		) as $key => $allowed ) {
			if ( false !== strpos( $route['path'], '{' . $key . '}' ) || array_key_exists( $key, (array) ( $route['defaults'] ?? array() ) ) || in_array( $key, (array) ( $route['consume'] ?? array() ), true ) ) {
				$value = (string) ( $args[ $key ] ?? ( $route['defaults'][ $key ] ?? '' ) );
				if ( ! in_array( $value, $allowed, true ) ) {
					return new WP_Error(
						'mmm_mcp_not_allowed',
						sprintf( '%s "%s" is not available. Allowed: %s', $key, $value, implode( ', ', $allowed ) )
					);
				}
			}
		}
		$method = $route['method'];

		foreach ( (array) ( $route['defaults'] ?? array() ) as $key => $value ) {
			if ( ! array_key_exists( $key, $args ) ) {
				$args[ $key ] = $value;
			}
		}

		// A switch that turns the call into a DELETE (mmm_set_author clear).
		if ( ! empty( $route['delete_if'] ) ) {
			if ( ! empty( $args[ $route['delete_if'] ] ) ) {
				$method = 'DELETE';
			}
			unset( $args[ $route['delete_if'] ] );
		}

		foreach ( (array) ( $route['map'] ?? array() ) as $key => $table ) {
			if ( isset( $args[ $key ] ) ) {
				if ( ! isset( $table[ $args[ $key ] ] ) ) {
					return new WP_Error( 'mmm_mcp_invalid_argument', sprintf( 'Invalid value for %s.', $key ) );
				}
				$args[ $key ] = $table[ $args[ $key ] ];
			}
		}

		// Renames read the arguments as sent; a target in braces names the
		// argument whose value becomes the key (wp_set_post_terms).
		$original = $args;
		foreach ( (array) ( $route['rename'] ?? array() ) as $from => $to ) {
			if ( ! array_key_exists( $from, $args ) ) {
				continue;
			}
			if ( preg_match( '/^\{(\w+)\}$/', $to, $found ) ) {
				$to = (string) ( $original[ $found[1] ] ?? '' );
				if ( '' === $to ) {
					return new WP_Error( 'mmm_mcp_missing_argument', sprintf( 'Missing argument: %s', $found[1] ) );
				}
			}
			$args[ $to ] = $args[ $from ];
			unset( $args[ $from ] );
		}

		$missing = '';
		$path    = preg_replace_callback(
			'/\{(\w+)\}/',
			static function ( $found ) use ( &$args, &$missing ) {
				if ( ! isset( $args[ $found[1] ] ) || '' === (string) $args[ $found[1] ] ) {
					$missing = $found[1];
					return '';
				}
				$value = (string) $args[ $found[1] ];
				unset( $args[ $found[1] ] );
				return rawurlencode( $value );
			},
			$route['path']
		);

		if ( '' !== $missing ) {
			return new WP_Error( 'mmm_mcp_missing_argument', sprintf( 'Missing argument: %s', $missing ) );
		}

		foreach ( (array) ( $route['consume'] ?? array() ) as $key ) {
			unset( $args[ $key ] );
		}

		$request = new WP_REST_Request( $method, $path );

		if ( ! empty( $route['fields'] ) ) {
			$args['_fields'] = $route['fields'];
		}

		if ( 'GET' === $method || 'DELETE' === $method || empty( $route['body'] ) ) {
			$request->set_query_params( $args );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( (object) $args ) );
		}

		$server   = rest_get_server();
		$response = rest_do_request( $request );

		if ( ! empty( $route['fields'] ) ) {
			$response = rest_filter_response_fields( $response, $server, $request );
		}

		if ( $response->is_error() ) {
			$error   = $response->as_error();
			$data    = $error->get_error_data();
			$details = '';

			if ( is_array( $data ) ) {
				unset( $data['status'] );
				if ( $data ) {
					$details = ' ' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				}
			}

			return new WP_Error(
				$error->get_error_code(),
				sprintf( 'HTTP %d %s: %s%s', $response->get_status(), $error->get_error_code(), $error->get_error_message(), $details )
			);
		}

		return $server->response_to_data( $response, false );
	}

	/**
	 * Content types the generic tools may address, by REST base: posts,
	 * pages and the plugin's own types.
	 *
	 * @return string[]
	 */
	public static function allowed_post_type_bases(): array {

		$bases = array();
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
			if ( in_array( $type->name, array( 'post', 'page' ), true ) || 0 === strpos( $type->name, 'mmm_' ) ) {
				$bases[] = $type->rest_base ? (string) $type->rest_base : $type->name;
			}
		}

		return $bases;
	}

	/**
	 * Taxonomies the generic tools may address, by REST base: those of the
	 * allowed content types.
	 *
	 * @return string[]
	 */
	public static function allowed_taxonomy_bases(): array {

		$types = array();
		foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $name ) {
			if ( in_array( $name, array( 'post', 'page' ), true ) || 0 === strpos( $name, 'mmm_' ) ) {
				$types[] = $name;
			}
		}

		$bases = array();
		foreach ( get_taxonomies( array( 'show_in_rest' => true ), 'objects' ) as $taxonomy ) {
			if ( array_intersect( (array) $taxonomy->object_type, $types ) ) {
				$bases[] = $taxonomy->rest_base ? (string) $taxonomy->rest_base : $taxonomy->name;
			}
		}

		return $bases;
	}

	/*
	-------------------------------------------------------------------------
	 * MCP endpoint
	 * ---------------------------------------------------------------------- */

	/**
	 * Registers the endpoint.
	 *
	 * @return void
	 */
	public static function register_route(): void {

		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'handle_endpoint' ),
					'permission_callback' => array( __CLASS__, 'endpoint_permission' ),
				),
				array(
					// No server-sent stream and no session to end.
					'methods'             => 'GET, DELETE',
					'callback'            => static function () {
						$response = new WP_REST_Response( array( 'message' => 'Method not allowed.' ), 405 );
						$response->header( 'Allow', 'POST' );
						return $response;
					},
					'permission_callback' => array( __CLASS__, 'endpoint_permission' ),
				),
			)
		);
	}

	/**
	 * Who may talk to the endpoint. Anonymous callers get 401, which sends an
	 * OAuth client to the discovery documents.
	 *
	 * @return true|WP_Error
	 */
	public static function endpoint_permission() {

		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'mmm_mcp_unauthorized', 'Authentication required.', array( 'status' => 401 ) );
		}

		if ( ! self::may_use_tools() ) {
			return new WP_Error( 'mmm_mcp_forbidden', 'This account may not use the tools.', array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Adds the challenge that tells an MCP client where to authorise.
	 *
	 * @param WP_HTTP_Response $response Response.
	 * @param WP_REST_Server   $server   Server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_HTTP_Response
	 */
	public static function add_authenticate_header( $response, $server, $request ) {

		if ( '/' . self::REST_NAMESPACE . self::REST_ROUTE !== $request->get_route() || 401 !== $response->get_status() ) {
			return $response;
		}

		$challenge = 'Bearer resource_metadata="' . self::resource_metadata_url() . '", scope="' . self::SCOPE . '"';
		if ( self::$bearer_rejected ) {
			$challenge .= ', error="invalid_token"';
		}

		$response->header( 'WWW-Authenticate', $challenge );

		return $response;
	}

	/**
	 * Answers a notification with 202 and no body at all.
	 *
	 * @param bool $served Whether the request has been served.
	 * @return bool
	 */
	public static function serve_empty_answer( $served ) {

		if ( self::$empty_answer ) {
			status_header( 202 );
			return true;
		}

		return $served;
	}

	/**
	 * Lets browser-based MCP clients send and read the protocol's headers.
	 *
	 * @param string[] $headers Allowed request headers.
	 * @return string[]
	 */
	public static function allowed_cors_headers( $headers ) {
		return array_merge( (array) $headers, array( 'Mcp-Protocol-Version', 'Mcp-Session-Id' ) );
	}

	/**
	 * Exposes the challenge to browser-based clients.
	 *
	 * @param string[] $headers Exposed headers.
	 * @return string[]
	 */
	public static function exposed_cors_headers( $headers ) {
		return array_merge( (array) $headers, array( 'WWW-Authenticate' ) );
	}

	/**
	 * Handles one JSON-RPC message (or a batch).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_endpoint( WP_REST_Request $request ): WP_REST_Response {

		$payload = $request->get_json_params();

		if ( ! is_array( $payload ) || ! $payload ) {
			return new WP_REST_Response( self::rpc_error( null, -32700, 'Parse error' ), 400 );
		}

		$batch    = array_keys( $payload ) === range( 0, count( $payload ) - 1 );
		$messages = $batch ? $payload : array( $payload );
		$answers  = array();

		foreach ( $messages as $message ) {
			$answer = self::handle_message( is_array( $message ) ? $message : array() );
			if ( null !== $answer ) {
				$answers[] = $answer;
			}
		}

		if ( ! $answers ) {
			self::$empty_answer = true;
			return new WP_REST_Response( null, 202 );
		}

		return new WP_REST_Response( $batch ? $answers : $answers[0], 200 );
	}

	/**
	 * A JSON-RPC error object.
	 *
	 * @param mixed  $id      Request id.
	 * @param int    $code    Error code.
	 * @param string $message Message.
	 * @return array
	 */
	private static function rpc_error( $id, int $code, string $message ): array {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}

	/**
	 * Answers one message; null for a notification or a response.
	 *
	 * @param array $message Decoded message.
	 * @return array|null
	 */
	private static function handle_message( array $message ): ?array {

		$method = isset( $message['method'] ) && is_string( $message['method'] ) ? $message['method'] : '';

		if ( ! array_key_exists( 'id', $message ) ) {
			// Notifications (and responses to requests we never send).
			return null;
		}

		$id     = $message['id'];
		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();

		switch ( $method ) {

			case 'initialize':
				$result = self::initialize_result( $params );
				break;

			case 'ping':
				$result = new stdClass();
				break;

			case 'tools/list':
				$result = array( 'tools' => self::tool_list() );
				break;

			case 'tools/call':
				$name = isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '';
				if ( ! isset( self::definitions()[ $name ] ) ) {
					return self::rpc_error( $id, -32602, sprintf( 'Unknown tool: %s', $name ) );
				}
				$result = self::call_tool( $name, isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array() );
				break;

			default:
				return self::rpc_error( $id, -32601, sprintf( 'Method not found: %s', $method ) );
		}

		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * The answer to initialize.
	 *
	 * @param array $params Client's parameters.
	 * @return array
	 */
	private static function initialize_result( array $params ): array {

		$asked   = isset( $params['protocolVersion'] ) ? (string) $params['protocolVersion'] : '';
		$version = in_array( $asked, self::PROTOCOL_VERSIONS, true ) ? $asked : self::PROTOCOL_VERSIONS[0];

		return array(
			'protocolVersion' => $version,
			'capabilities'    => array(
				'tools' => array( 'listChanged' => false ),
			),
			'serverInfo'      => array(
				'name'    => 'mixmymeals',
				'title'   => 'MixMyMeals · ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'version' => self::plugin_version(),
			),
			'instructions'    => sprintf(
				/* translators: %s: site address. */
				__( 'Recipes, ingredients, products, units and meal plans of %s. Every writing tool changes the live website at once; drafts are created where a tool offers a status.', 'mixmymeals' ),
				self::issuer()
			),
		);
	}

	/**
	 * The plugin's version.
	 *
	 * @return string
	 */
	private static function plugin_version(): string {
		return function_exists( 'mixmymeals' ) && isset( mixmymeals()->_version ) ? (string) mixmymeals()->_version : '';
	}

	/**
	 * The tools as MCP lists them.
	 *
	 * @return array
	 */
	private static function tool_list(): array {

		$tools = array();

		foreach ( self::definitions( true ) as $name => $tool ) {
			$definition = self::definitions()[ $name ];
			$read_only  = self::is_read_only( $definition );

			$tools[] = array(
				'name'        => $name,
				'title'       => self::label( $definition ),
				'description' => $tool->description,
				'inputSchema' => $tool->inputSchema, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- MCP's key.
				'annotations' => array(
					'readOnlyHint'    => $read_only,
					'destructiveHint' => ! $read_only && self::is_destructive( $definition ),
					'idempotentHint'  => $read_only,
					'openWorldHint'   => false,
				),
			);
		}

		return $tools;
	}

	/**
	 * Calls a tool through its ability (or directly where the Abilities API
	 * is missing) and wraps the answer for MCP.
	 *
	 * @param string $name      Tool name.
	 * @param array  $arguments Arguments.
	 * @return array
	 */
	private static function call_tool( string $name, array $arguments ): array {

		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( self::ability_name( $name ) ) : null;
		$result  = $ability ? $ability->execute( $arguments ) : ( self::may_use_tools() ? self::run_tool( $name, $arguments ) : new WP_Error( 'forbidden', 'Not allowed.' ) );

		if ( is_wp_error( $result ) ) {
			return array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => 'Fehler: ' . $result->get_error_message(),
					),
				),
				'isError' => true,
			);
		}

		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode( $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				),
			),
			'isError' => false,
		);
	}

	/*
	-------------------------------------------------------------------------
	 * Storage
	 * ---------------------------------------------------------------------- */

	/**
	 * Full table name.
	 *
	 * @param string $table CLIENTS_TABLE or TOKENS_TABLE.
	 * @return string
	 */
	public static function table( string $table ): string {
		global $wpdb;

		return $wpdb->prefix . $table;
	}

	/**
	 * Creates or updates the tables when the schema version moved. On init,
	 * because a deploy copies files and activates nothing.
	 *
	 * @return void
	 */
	public static function maybe_install_tables(): void {

		if ( (int) get_option( self::DB_OPTION, 0 ) >= self::DB_VERSION ) {
			return;
		}

		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$clients = self::table( self::CLIENTS_TABLE );
		$tokens  = self::table( self::TOKENS_TABLE );
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$clients} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
client_id varchar(64) NOT NULL,
secret_hash varchar(64) NOT NULL DEFAULT '',
name varchar(200) NOT NULL DEFAULT '',
redirect_uris text NOT NULL,
created datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY client_id (client_id)
) {$charset};
CREATE TABLE {$tokens} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
token_hash char(64) NOT NULL,
kind varchar(10) NOT NULL,
client_id varchar(64) NOT NULL,
user_id bigint(20) unsigned NOT NULL,
grant_id char(32) NOT NULL,
data text NOT NULL,
created datetime NOT NULL,
expires datetime NOT NULL,
revoked datetime DEFAULT NULL,
last_used datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY token_hash (token_hash),
KEY grant_id (grant_id),
KEY user_id (user_id),
KEY expires (expires)
) {$charset};"
		);

		update_option( self::DB_OPTION, self::DB_VERSION );
	}

	/**
	 * Schedules the daily prune once.
	 *
	 * @return void
	 */
	public static function maybe_schedule_prune(): void {

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * The secret token hashes are keyed with, created on first use.
	 *
	 * @return string
	 */
	private static function secret(): string {

		$secret = (string) get_option( self::SECRET_OPTION, '' );

		if ( strlen( $secret ) < 32 ) {
			$secret = wp_generate_password( 64, true, true );
			add_option( self::SECRET_OPTION, $secret, '', false );
			$secret = (string) get_option( self::SECRET_OPTION, $secret );
		}

		return $secret;
	}

	/**
	 * The stored form of a token or secret.
	 *
	 * @param string $plain Plain value.
	 * @return string
	 */
	private static function hash( string $plain ): string {
		return hash_hmac( 'sha256', $plain, self::secret() );
	}

	/**
	 * A random value, URL-safe.
	 *
	 * @param string $prefix Readable prefix.
	 * @return string
	 */
	private static function random_token( string $prefix ): string {
		return $prefix . rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encoding random bytes.
	}

	/**
	 * A time in the tables' format (UTC).
	 *
	 * @param int $timestamp Unix time; 0 = now.
	 * @return string
	 */
	private static function utc( int $timestamp = 0 ): string {
		return gmdate( 'Y-m-d H:i:s', $timestamp ? $timestamp : time() );
	}

	/**
	 * A registered client.
	 *
	 * @param string $client_id Client id.
	 * @return object|null
	 */
	public static function get_client( string $client_id ): ?object {
		global $wpdb;

		if ( '' === $client_id ) {
			return null;
		}

		$table = self::table( self::CLIENTS_TABLE );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE client_id = %s", $client_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table.

		if ( ! $row ) {
			return null;
		}

		$row->redirect_uris = (array) json_decode( (string) $row->redirect_uris, true );

		return $row;
	}

	/**
	 * Stores a token, code or refresh token.
	 *
	 * @param string $kind      code, access or refresh.
	 * @param string $client_id Client.
	 * @param int    $user_id   Account.
	 * @param string $grant_id  Connection the token belongs to.
	 * @param int    $ttl       Lifetime in seconds.
	 * @param array  $data      Extra facts (code: challenge, redirect URI).
	 * @return string The plain token.
	 */
	private static function issue( string $kind, string $client_id, int $user_id, string $grant_id, int $ttl, array $data = array() ): string {
		global $wpdb;

		$prefixes = array(
			'code'    => 'mmm_c_',
			'access'  => 'mmm_at_',
			'refresh' => 'mmm_rt_',
		);
		$token    = self::random_token( $prefixes[ $kind ] );

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table.
			self::table( self::TOKENS_TABLE ),
			array(
				'token_hash' => self::hash( $token ),
				'kind'       => $kind,
				'client_id'  => $client_id,
				'user_id'    => $user_id,
				'grant_id'   => $grant_id,
				'data'       => (string) wp_json_encode( $data ),
				'created'    => self::utc(),
				'expires'    => self::utc( time() + $ttl ),
			)
		);

		return $token;
	}

	/**
	 * A stored token of a kind, whatever its state.
	 *
	 * @param string $token Plain token.
	 * @param string $kind  Kind.
	 * @return object|null
	 */
	private static function find_token( string $token, string $kind ): ?object {
		global $wpdb;

		if ( '' === $token ) {
			return null;
		}

		$table = self::table( self::TOKENS_TABLE );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token_hash = %s AND kind = %s", self::hash( $token ), $kind ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table.

		if ( $row ) {
			$row->data = (array) json_decode( (string) $row->data, true );
		}

		return $row ? $row : null;
	}

	/**
	 * Whether a stored token may still be used.
	 *
	 * @param object $row Token row.
	 * @return bool
	 */
	private static function is_live( object $row ): bool {
		return null === $row->revoked && strtotime( $row->expires . ' UTC' ) > time();
	}

	/**
	 * Marks a token used up; false when another request already did.
	 *
	 * @param object $row Token row.
	 * @return bool
	 */
	private static function spend( object $row ): bool {
		global $wpdb;

		$table = self::table( self::TOKENS_TABLE );

		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET revoked = %s WHERE id = %d AND revoked IS NULL", self::utc(), $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table.
	}

	/**
	 * Ends a connection: every token of the grant.
	 *
	 * @param string $grant_id Grant.
	 * @param int    $user_id  Only if it belongs to this account (0 = any).
	 * @return int Tokens revoked.
	 */
	public static function revoke_grant( string $grant_id, int $user_id = 0 ): int {
		global $wpdb;

		$table = self::table( self::TOKENS_TABLE );
		$sql   = $wpdb->prepare( "UPDATE {$table} SET revoked = %s WHERE grant_id = %s AND revoked IS NULL", self::utc(), $grant_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table.

		if ( $user_id ) {
			$sql .= $wpdb->prepare( ' AND user_id = %d', $user_id );
		}

		return (int) $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
	}

	/**
	 * Deletes every token of a deleted account.
	 *
	 * @param int $user_id Account.
	 * @return void
	 */
	public static function delete_user_tokens( $user_id ): void {
		global $wpdb;

		$wpdb->delete( self::table( self::TOKENS_TABLE ), array( 'user_id' => (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
	}

	/**
	 * The live connections of an account (or of everybody).
	 *
	 * @param int $user_id Account; 0 = all.
	 * @return array<int,array{grant_id:string,user_id:int,client:string,redirect_host:string,created:string,last_used:string}>
	 */
	public static function connections( int $user_id = 0 ): array {
		global $wpdb;

		if ( (int) get_option( self::DB_OPTION, 0 ) < self::DB_VERSION ) {
			return array();
		}

		$tokens  = self::table( self::TOKENS_TABLE );
		$clients = self::table( self::CLIENTS_TABLE );
		$where   = $user_id ? $wpdb->prepare( ' AND t.user_id = %d', $user_id ) : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own tables; $where is prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.grant_id, t.user_id, c.name, c.redirect_uris, MIN(t.created) AS created, MAX(t.last_used) AS last_used
				FROM {$tokens} t LEFT JOIN {$clients} c ON c.client_id = t.client_id
				WHERE t.kind IN ('access','refresh') AND t.revoked IS NULL AND t.expires > %s{$where}
				GROUP BY t.grant_id, t.user_id, c.name, c.redirect_uris
				ORDER BY created DESC",
				self::utc()
			)
		);
		// phpcs:enable

		$list = array();
		foreach ( (array) $rows as $row ) {
			$uris   = (array) json_decode( (string) $row->redirect_uris, true );
			$list[] = array(
				'grant_id'      => (string) $row->grant_id,
				'user_id'       => (int) $row->user_id,
				'client'        => (string) $row->name,
				'redirect_host' => $uris ? (string) wp_parse_url( (string) $uris[0], PHP_URL_HOST ) : '',
				'created'       => (string) $row->created,
				'last_used'     => (string) $row->last_used,
			);
		}

		return $list;
	}

	/**
	 * Whether anybody has a connection (for the privacy text).
	 *
	 * @return bool
	 */
	public static function in_use(): bool {
		return (bool) self::connections();
	}

	/**
	 * Drops what can no longer be used: tokens expired or revoked a day ago,
	 * and clients a day old without a single token.
	 *
	 * @return int Rows deleted.
	 */
	public static function prune(): int {
		global $wpdb;

		if ( (int) get_option( self::DB_OPTION, 0 ) < self::DB_VERSION ) {
			return 0;
		}

		$tokens  = self::table( self::TOKENS_TABLE );
		$clients = self::table( self::CLIENTS_TABLE );
		$cutoff  = self::utc( time() - DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own tables.
		$deleted  = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$tokens} WHERE expires < %s OR revoked < %s", $cutoff, $cutoff ) );
		$deleted += (int) $wpdb->query( $wpdb->prepare( "DELETE c FROM {$clients} c LEFT JOIN {$tokens} t ON t.client_id = c.client_id WHERE t.id IS NULL AND c.created < %s", $cutoff ) );
		// phpcs:enable

		if ( $deleted && class_exists( 'Mixmymeals_Cleanup' ) ) {
			Mixmymeals_Cleanup::record( 'oauth_tokens', $deleted );
		}

		return $deleted;
	}

	/*
	-------------------------------------------------------------------------
	 * Bearer authentication
	 * ---------------------------------------------------------------------- */

	/**
	 * The bearer token of this request, '' when there is none.
	 *
	 * @return string
	 */
	private static function bearer_token(): string {

		$header = '';
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$header = trim( (string) wp_unslash( $_SERVER[ $key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a credential, compared as a hash.
				break;
			}
		}

		return preg_match( '/^Bearer\s+(\S+)$/i', $header, $found ) ? $found[1] : '';
	}

	/**
	 * Logs a bearer in — on the MCP endpoint only, so a token cannot be
	 * spent on the rest of the site.
	 *
	 * @param int|false $user_id User found so far.
	 * @return int|false
	 */
	public static function authenticate_bearer( $user_id ) {

		if ( $user_id || ! self::is_endpoint_request() ) {
			return $user_id;
		}

		$token = self::bearer_token();
		if ( '' === $token ) {
			// Not a fault (every client asks without one first), but it tells
			// whether a client that should have a key ever sends it.
			if ( 'POST' === self::request_method() ) {
				self::note_rejection( 'no_token' );
			}
			return $user_id;
		}

		$installed = (int) get_option( self::DB_OPTION, 0 ) >= self::DB_VERSION;
		$row       = $installed ? self::find_token( $token, 'access' ) : null;
		$reason    = '';

		if ( ! $installed ) {
			$reason = 'no_tables';
		} elseif ( ! $row ) {
			$reason = self::find_token( $token, 'refresh' ) || self::find_token( $token, 'code' ) ? 'wrong_kind' : 'unknown';
		} elseif ( null !== $row->revoked ) {
			$reason = 'revoked';
		} elseif ( ! self::is_live( $row ) ) {
			$reason = 'expired';
		} elseif ( ! get_userdata( (int) $row->user_id ) ) {
			$reason = 'no_user';
		}

		if ( '' !== $reason ) {
			self::$bearer_rejected = true;
			self::note_rejection( $reason );
			return $user_id;
		}

		// Last use, at most once a minute.
		if ( ! $row->last_used || strtotime( $row->last_used . ' UTC' ) < time() - MINUTE_IN_SECONDS ) {
			global $wpdb;
			$wpdb->update( self::table( self::TOKENS_TABLE ), array( 'last_used' => self::utc() ), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table.
		}

		self::$bearer_user = (int) $row->user_id;

		return (int) $row->user_id;
	}

	/**
	 * The authoritative check: a request logged in by a bearer may run the
	 * MCP route and nothing else. The first dispatch of a request is the one
	 * the client asked for; the tools' own internal requests come after it.
	 *
	 * @param mixed           $result  Response so far (null to go on).
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function rest_guard( $result, $server, $request ) {

		static $outer_seen = false;

		if ( $outer_seen ) {
			return $result;
		}
		$outer_seen = true;

		if ( self::$bearer_user && '/' . self::REST_NAMESPACE . self::REST_ROUTE !== $request->get_route() ) {
			wp_set_current_user( 0 );
			return new WP_Error( 'mmm_mcp_token_scope', 'This key is valid for the MCP endpoint only.', array( 'status' => 403 ) );
		}

		return $result;
	}

	/**
	 * Transient keeping the last rejected bearers (time, reason, host; no
	 * token), so an administrator can tell why a connection does not work.
	 *
	 * @var string
	 */
	const REJECTIONS_TRANSIENT = 'mmm_mcp_rejections';

	/**
	 * Notes why a bearer was turned away; the last ten, for a day.
	 *
	 * @param string $reason Reason key (see rejection_label()).
	 * @return void
	 */
	private static function note_rejection( string $reason ): void {

		$log = get_transient( self::REJECTIONS_TRANSIENT );
		$log = is_array( $log ) ? $log : array();

		array_unshift(
			$log,
			array(
				'time'   => time(),
				'reason' => $reason,
				'host'   => self::request_host(),
			)
		);

		set_transient( self::REJECTIONS_TRANSIENT, array_slice( $log, 0, 10 ), DAY_IN_SECONDS );
	}

	/**
	 * The wording of a rejection reason.
	 *
	 * @param string $reason Reason key.
	 * @return string
	 */
	private static function rejection_label( string $reason ): string {

		$labels = array(
			'no_token'   => __( 'request without a key', 'mixmymeals' ),
			'no_tables'  => __( 'the connection tables are missing', 'mixmymeals' ),
			'unknown'    => __( 'unknown key', 'mixmymeals' ),
			'wrong_kind' => __( 'a renewal key or code sent instead of an access key', 'mixmymeals' ),
			'revoked'    => __( 'key revoked', 'mixmymeals' ),
			'expired'    => __( 'key expired', 'mixmymeals' ),
			'no_user'    => __( 'the account no longer exists', 'mixmymeals' ),
		);

		return $labels[ $reason ] ?? $reason;
	}

	/*
	-------------------------------------------------------------------------
	 * Public paths: discovery and OAuth endpoints
	 * ---------------------------------------------------------------------- */

	/**
	 * Answers the discovery documents and the OAuth endpoints.
	 *
	 * @return void
	 */
	public static function handle_public_paths(): void {

		$path = self::request_path();

		if ( '' === $path ) {
			return;
		}

		$resource_path = (string) wp_parse_url( self::resource_metadata_url(), PHP_URL_PATH );
		$as_path       = (string) wp_parse_url( self::well_known_url( 'oauth-authorization-server', self::issuer() ), PHP_URL_PATH );

		if ( in_array( $path, array( $resource_path, '/.well-known/oauth-protected-resource' ), true ) ) {
			self::send_json( self::resource_metadata(), 200, true );
		}

		if ( $as_path === $path ) {
			self::send_json( self::server_metadata(), 200, true );
		}

		$base = untrailingslashit( (string) wp_parse_url( home_url( '/' . self::OAUTH_PATH ), PHP_URL_PATH ) );
		if ( 0 !== strpos( $path, $base . '/' ) ) {
			return;
		}

		switch ( substr( $path, strlen( $base ) + 1 ) ) {
			case 'authorize':
				self::authorize();
				break;
			case 'token':
				self::token();
				break;
			case 'register':
				self::register_client();
				break;
			case 'revoke':
				self::revoke();
				break;
		}
	}

	/**
	 * The protected-resource metadata (RFC 9728).
	 *
	 * @return array
	 */
	public static function resource_metadata(): array {
		return array(
			'resource'                 => self::endpoint_url(),
			'authorization_servers'    => array( self::issuer() ),
			'scopes_supported'         => array( self::SCOPE ),
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => 'MixMyMeals · ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * The authorization-server metadata (RFC 8414).
	 *
	 * @return array
	 */
	public static function server_metadata(): array {
		return array(
			'issuer'                                     => self::issuer(),
			'authorization_endpoint'                     => self::on_request_host( self::oauth_url( 'authorize' ) ),
			'token_endpoint'                             => self::oauth_url( 'token' ),
			'registration_endpoint'                      => self::oauth_url( 'register' ),
			'revocation_endpoint'                        => self::oauth_url( 'revoke' ),
			'scopes_supported'                           => array( self::SCOPE ),
			'response_types_supported'                   => array( 'code' ),
			'response_modes_supported'                   => array( 'query' ),
			'grant_types_supported'                      => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'           => array( 'S256' ),
			'token_endpoint_auth_methods_supported'      => array( 'none', 'client_secret_post', 'client_secret_basic' ),
			'revocation_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post', 'client_secret_basic' ),
			'authorization_response_iss_parameter_supported' => true,
		);
	}

	/**
	 * Sends JSON and ends the request.
	 *
	 * @param mixed $data   Body.
	 * @param int   $status HTTP status.
	 * @param bool  $cacheable Discovery document: cacheable, CORS open.
	 * @return void
	 */
	private static function send_json( $data, int $status = 200, bool $cacheable = false ): void {

		status_header( $status );
		header( 'Content-Type: application/json; charset=utf-8' );

		if ( $cacheable ) {
			header( 'Access-Control-Allow-Origin: *' );
			header( 'Cache-Control: public, max-age=3600' );
		} else {
			header( 'Cache-Control: no-store' );
			header( 'Pragma: no-cache' );
		}

		echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON.
		exit;
	}

	/**
	 * Sends an OAuth error.
	 *
	 * @param string $error       Error code.
	 * @param string $description Description.
	 * @param int    $status      HTTP status.
	 * @return void
	 */
	private static function oauth_error( string $error, string $description, int $status = 400 ): void {
		self::send_json(
			array(
				'error'             => $error,
				'error_description' => $description,
			),
			$status
		);
	}

	/**
	 * Hashed address of the caller.
	 *
	 * @return string
	 */
	private static function caller_key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- hashed at once.

		return substr( wp_hash( 'mmm_oauth|' . $ip ), 0, 32 );
	}

	/**
	 * Dynamic client registration (RFC 7591).
	 *
	 * @return void
	 */
	private static function register_client(): void {

		if ( 'POST' !== self::request_method() ) {
			self::oauth_error( 'invalid_request', 'POST only.', 405 );
		}

		$counter = 'mmm_oauth_reg_' . self::caller_key();
		$count   = (int) get_transient( $counter );
		if ( $count >= self::REGISTER_PER_HOUR ) {
			self::oauth_error( 'too_many_requests', 'Too many registrations from this address.', 429 );
		}
		set_transient( $counter, $count + 1, HOUR_IN_SECONDS );

		$meta = json_decode( (string) file_get_contents( 'php://input' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the request body.
		if ( ! is_array( $meta ) ) {
			self::oauth_error( 'invalid_client_metadata', 'The body must be a JSON object.' );
		}

		$uris = isset( $meta['redirect_uris'] ) && is_array( $meta['redirect_uris'] ) ? array_values( $meta['redirect_uris'] ) : array();
		if ( ! $uris || count( $uris ) > 10 ) {
			self::oauth_error( 'invalid_redirect_uri', 'redirect_uris must list one to ten addresses.' );
		}
		foreach ( $uris as $uri ) {
			if ( ! is_string( $uri ) || ! self::is_acceptable_redirect( $uri ) ) {
				self::oauth_error( 'invalid_redirect_uri', 'Only Claude (claude.ai, claude.com) or a program on this computer (localhost) may be returned to.' );
			}
		}

		foreach ( (array) ( $meta['grant_types'] ?? array( 'authorization_code' ) ) as $grant ) {
			if ( ! in_array( $grant, array( 'authorization_code', 'refresh_token' ), true ) ) {
				self::oauth_error( 'invalid_client_metadata', 'Unsupported grant type.' );
			}
		}
		foreach ( (array) ( $meta['response_types'] ?? array( 'code' ) ) as $type ) {
			if ( 'code' !== $type ) {
				self::oauth_error( 'invalid_client_metadata', 'Unsupported response type.' );
			}
		}

		$method = isset( $meta['token_endpoint_auth_method'] ) ? (string) $meta['token_endpoint_auth_method'] : 'none';
		if ( ! in_array( $method, array( 'none', 'client_secret_post', 'client_secret_basic' ), true ) ) {
			self::oauth_error( 'invalid_client_metadata', 'Unsupported token_endpoint_auth_method.' );
		}

		$name      = isset( $meta['client_name'] ) ? wp_html_excerpt( sanitize_text_field( (string) $meta['client_name'] ), 100 ) : '';
		$client_id = 'mmm_' . bin2hex( random_bytes( 16 ) );
		$secret    = 'none' === $method ? '' : self::random_token( 'mmm_cs_' );

		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table.
			self::table( self::CLIENTS_TABLE ),
			array(
				'client_id'     => $client_id,
				'secret_hash'   => '' === $secret ? '' : self::hash( $secret ),
				'name'          => $name,
				'redirect_uris' => (string) wp_json_encode( $uris ),
				'created'       => self::utc(),
			)
		);

		$answer = array(
			'client_id'                  => $client_id,
			'client_id_issued_at'        => time(),
			'client_name'                => $name,
			'redirect_uris'              => $uris,
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => $method,
			'scope'                      => self::SCOPE,
		);

		if ( '' !== $secret ) {
			$answer['client_secret']            = $secret;
			$answer['client_secret_expires_at'] = 0;
		}

		self::send_json( $answer, 201 );
	}

	/**
	 * Whether a redirect address may be registered: https, or http back to
	 * the user's own computer (Claude Code and other local clients).
	 *
	 * @param string $uri Address.
	 * @return bool
	 */
	private static function is_acceptable_redirect( string $uri ): bool {

		$parts = wp_parse_url( $uri );

		if ( ! $parts || empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['fragment'] ) ) {
			return false;
		}

		$scheme = strtolower( $parts['scheme'] );
		$host   = strtolower( $parts['host'] );

		// Programs on the user's own computer (Claude Code, Desktop).
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
			return in_array( $scheme, array( 'http', 'https' ), true );
		}

		return 'https' === $scheme && in_array( $host, self::redirect_hosts(), true );
	}

	/**
	 * The hosts a program may send the browser back to, besides the user's
	 * own computer. Registration is open, so without this list anybody could
	 * register a program named "Claude", send an editor the consent link and
	 * collect a key at an address of their own.
	 *
	 * @return string[]
	 */
	public static function redirect_hosts(): array {

		/**
		 * Filters the hosts registered programs may return to.
		 *
		 * @param string[] $hosts Host names, lowercase, exact.
		 */
		$hosts = apply_filters( 'mixmymeals_mcp_redirect_hosts', array( 'claude.ai', 'claude.com' ) );

		return array_values( array_map( 'strtolower', array_filter( (array) $hosts, 'is_string' ) ) );
	}

	/**
	 * The request's method.
	 *
	 * @return string
	 */
	private static function request_method(): string {
		return isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	}

	/**
	 * A parameter of the authorization request (query, or the consent form).
	 *
	 * @param string $key Name.
	 * @return string
	 */
	private static function param( string $key ): string {
		// OAuth parameters must reach the comparisons unchanged (a return
		// address, a PKCE challenge); each is validated or escaped where used.
		// The consent POST is checked by authorize().
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( isset( $_POST[ $key ] ) ) {
			$value = wp_unslash( $_POST[ $key ] );
		} elseif ( isset( $_GET[ $key ] ) ) {
			$value = wp_unslash( $_GET[ $key ] );
		} else {
			$value = '';
		}
		// phpcs:enable

		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * The authorization endpoint: login, consent, code.
	 *
	 * @return void
	 */
	private static function authorize(): void {

		nocache_headers();
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		header( 'Referrer-Policy: no-referrer' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		// Reached on the twin host (the issuer the program discovered): on to
		// the home host, where the login cookie is, carrying that issuer so
		// the answer can name it as `iss`.
		$home_host = self::own_hosts()[0];
		if ( self::request_host() !== $home_host ) {
			wp_redirect( add_query_arg( array_map( 'rawurlencode', array_merge( self::authorization_params(), array( 'mmm_iss' => self::request_host() ) ) ), self::oauth_url( 'authorize' ) ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the site's own home host.
			exit;
		}

		$client = self::get_client( self::param( 'client_id' ) );
		if ( ! $client ) {
			self::render_page( __( 'This program is not registered here. Please connect it again from the start.', 'mixmymeals' ), 400 );
		}

		$redirect = self::param( 'redirect_uri' );
		if ( '' === $redirect && 1 === count( $client->redirect_uris ) ) {
			$redirect = (string) $client->redirect_uris[0];
		}
		// Checked again here: a client registered before the list narrowed.
		if ( ! in_array( $redirect, $client->redirect_uris, true ) || ! self::is_acceptable_redirect( $redirect ) ) {
			self::render_page( __( 'The return address does not belong to this program.', 'mixmymeals' ), 400 );
		}

		// From here on, errors go back to the program.
		$state = self::param( 'state' );

		if ( 'code' !== self::param( 'response_type' ) ) {
			self::redirect_back( $redirect, $state, array( 'error' => 'unsupported_response_type' ) );
		}

		$challenge = self::param( 'code_challenge' );
		if ( 'S256' !== self::param( 'code_challenge_method' ) || ! preg_match( '/^[A-Za-z0-9_-]{43,128}$/', $challenge ) ) {
			self::redirect_back(
				$redirect,
				$state,
				array(
					'error'             => 'invalid_request',
					'error_description' => 'PKCE with S256 is required.',
				)
			);
		}

		$resource = self::param( 'resource' );
		if ( '' !== $resource && ! self::is_own_endpoint( $resource ) ) {
			self::redirect_back( $redirect, $state, array( 'error' => 'invalid_target' ) );
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( add_query_arg( self::authorization_params(), self::oauth_url( 'authorize' ) ) ) );
			exit;
		}

		if ( ! self::may_use_tools() ) {
			self::render_page( __( 'Your account may not connect programs to this website. An editor’s or administrator’s account is needed.', 'mixmymeals' ), 403 );
		}

		if ( 'POST' !== self::request_method() ) {
			self::render_consent( $client, $redirect );
		}

		check_admin_referer( 'mmm_oauth_authorize_' . $client->client_id );

		if ( empty( $_POST['mmm_oauth_allow'] ) ) {
			self::redirect_back( $redirect, $state, array( 'error' => 'access_denied' ) );
		}

		$code = self::issue(
			'code',
			$client->client_id,
			get_current_user_id(),
			bin2hex( random_bytes( 16 ) ),
			self::CODE_TTL,
			array(
				'challenge'    => $challenge,
				'redirect_uri' => $redirect,
			)
		);

		self::redirect_back( $redirect, $state, array( 'code' => $code ) );
	}

	/**
	 * The authorization request's own parameters, for the way back from the
	 * login and for the consent form.
	 *
	 * @return array<string,string>
	 */
	private static function authorization_params(): array {

		$params = array();
		foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource', 'mmm_iss' ) as $key ) {
			$value = self::param( $key );
			if ( '' !== $value ) {
				$params[ $key ] = $value;
			}
		}

		return $params;
	}

	/**
	 * The issuer the program discovered — this page itself always runs on
	 * the home host. Named by the twin host's redirect (mmm_iss), else by the
	 * resource asked for, else the home URL.
	 *
	 * @return string
	 */
	private static function authorization_issuer(): string {

		$scheme = (string) wp_parse_url( home_url(), PHP_URL_SCHEME );
		$host   = strtolower( self::param( 'mmm_iss' ) );

		if ( in_array( $host, self::own_hosts(), true ) ) {
			return $scheme . '://' . $host;
		}

		$resource = self::param( 'resource' );
		if ( '' !== $resource && self::is_own_endpoint( $resource ) ) {
			return (string) preg_replace( '#^(https?://[^/]+).*$#', '$1', $resource );
		}

		return untrailingslashit( home_url() );
	}

	/**
	 * Sends the browser back to the program.
	 *
	 * @param string $redirect Registered return address.
	 * @param string $state    Client's state.
	 * @param array  $args     Answer.
	 * @return void
	 */
	private static function redirect_back( string $redirect, string $state, array $args ): void {

		if ( '' !== $state ) {
			$args['state'] = $state;
		}
		$args['iss'] = self::authorization_issuer();

		// The address is one the program registered, so not a "safe" (own)
		// one by WordPress's measure; it was compared exactly above.
		wp_redirect( add_query_arg( array_map( 'rawurlencode', $args ), $redirect ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- registered redirect URI.
		exit;
	}

	/**
	 * The consent page.
	 *
	 * @param object $client   Client.
	 * @param string $redirect Return address.
	 * @return void
	 */
	private static function render_consent( object $client, string $redirect ): void {

		$user = wp_get_current_user();
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$name = '' !== $client->name ? $client->name : __( 'An unnamed program', 'mixmymeals' );
		$host = (string) wp_parse_url( $redirect, PHP_URL_HOST );

		ob_start();
		?>
		<h1>
		<?php
		/* translators: 1: program name, 2: site name. */
		echo esc_html( sprintf( __( '%1$s wants to access %2$s', 'mixmymeals' ), $name, $site ) );
		?>
		</h1>
		<p>
		<?php
		/* translators: %s: display name of the logged-in account. */
		echo esc_html( sprintf( __( 'Signed in as %s.', 'mixmymeals' ), $user->display_name ) );
		?>
		</p>
		<p><?php esc_html_e( 'With your rights, the program can read and change recipes, ingredients, products, units and meal plans — until you disconnect it in your profile.', 'mixmymeals' ); ?></p>
		<p class="mmm-oauth__host">
		<?php
		/* translators: %s: host name the browser returns to. */
		echo esc_html( sprintf( __( 'After this you return to: %s', 'mixmymeals' ), $host ) );
		?>
		</p>
		<form method="post" action="<?php echo esc_url( self::oauth_url( 'authorize' ) ); ?>">
			<?php
			wp_nonce_field( 'mmm_oauth_authorize_' . $client->client_id );
			foreach ( self::authorization_params() as $key => $value ) {
				printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $key ), esc_attr( $value ) );
			}
			?>
			<p class="mmm-oauth__actions">
				<button type="submit" name="mmm_oauth_allow" value="1" class="mmm-oauth__allow"><?php esc_html_e( 'Allow', 'mixmymeals' ); ?></button>
				<button type="submit" name="mmm_oauth_deny" value="1"><?php esc_html_e( 'Deny', 'mixmymeals' ); ?></button>
			</p>
		</form>
		<?php
		self::render_page( (string) ob_get_clean(), 200, true );
	}

	/**
	 * A bare page outside the theme, then the end of the request.
	 *
	 * @param string $content Message (text) or finished markup.
	 * @param int    $status  HTTP status.
	 * @param bool   $is_html Whether $content is markup.
	 * @return void
	 */
	private static function render_page( string $content, int $status, bool $is_html = false ): void {

		status_header( $status );
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></title>
<style>
body { margin: 0; font: 16px/1.5 system-ui, -apple-system, sans-serif; background: Canvas; color: CanvasText; }
main { max-width: 32rem; margin: 10vh auto; padding: 0 1.25rem; }
h1 { font-size: 1.4rem; line-height: 1.3; }
.mmm-oauth__host { font-weight: 600; }
.mmm-oauth__actions { display: flex; gap: .75rem; margin-top: 1.5rem; }
button { font: inherit; padding: .6rem 1.2rem; border-radius: .4rem; border: 1px solid currentColor; background: transparent; color: inherit; cursor: pointer; }
.mmm-oauth__allow { background: CanvasText; color: Canvas; }
</style>
</head>
<body>
<main>
		<?php
		if ( $is_html ) {
			echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in render_consent().
		} else {
			echo '<p>' . esc_html( $content ) . '</p>';
		}
		?>
</main>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * The client credentials of a token or revocation request.
	 *
	 * @return array{0:string,1:string} Client id and secret.
	 */
	private static function client_credentials(): array {

		$header = '';
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$header = trim( (string) wp_unslash( $_SERVER[ $key ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a credential, compared as a hash.
				break;
			}
		}

		if ( preg_match( '/^Basic\s+(\S+)$/i', $header, $found ) ) {
			$pair = explode( ':', (string) base64_decode( $found[1] ), 2 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- HTTP Basic.
			if ( 2 === count( $pair ) ) {
				return array( rawurldecode( $pair[0] ), rawurldecode( $pair[1] ) );
			}
		}

		return array( self::param( 'client_id' ), self::param( 'client_secret' ) );
	}

	/**
	 * The client of a token request, authenticated where it has a secret.
	 *
	 * @return object
	 */
	private static function authenticated_client(): object {

		list( $client_id, $secret ) = self::client_credentials();

		$client = self::get_client( $client_id );

		if ( ! $client || ( '' !== $client->secret_hash && ! hash_equals( $client->secret_hash, self::hash( $secret ) ) ) ) {
			self::oauth_error( 'invalid_client', 'Unknown client or wrong secret.', 401 );
		}

		return $client;
	}

	/**
	 * The token endpoint.
	 *
	 * @return void
	 */
	private static function token(): void {

		if ( 'POST' !== self::request_method() ) {
			self::oauth_error( 'invalid_request', 'POST only.', 405 );
		}

		$client = self::authenticated_client();

		switch ( self::param( 'grant_type' ) ) {

			case 'authorization_code':
				$row = self::find_token( self::param( 'code' ), 'code' );

				if ( ! $row || $row->client_id !== $client->client_id ) {
					self::oauth_error( 'invalid_grant', 'Unknown code.' );
				}

				if ( ! self::is_live( $row ) ) {
					// A code used twice: whoever holds the first answer may
					// not be who we think, so the connection ends.
					if ( null !== $row->revoked ) {
						self::revoke_grant( $row->grant_id );
					}
					self::oauth_error( 'invalid_grant', 'The code has expired or was already used.' );
				}

				$redirect = self::param( 'redirect_uri' );
				if ( '' !== $redirect && ( $row->data['redirect_uri'] ?? '' ) !== $redirect ) {
					self::oauth_error( 'invalid_grant', 'redirect_uri does not match.' );
				}

				// Checked before the code is spent: a stolen code without its
				// verifier must not cost the rightful client its login.
				$verifier = self::param( 'code_verifier' );
				$computed = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE.
				if ( ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/', $verifier ) || ! hash_equals( (string) ( $row->data['challenge'] ?? '' ), $computed ) ) {
					self::oauth_error( 'invalid_grant', 'code_verifier does not match.' );
				}

				if ( ! self::spend( $row ) ) {
					self::oauth_error( 'invalid_grant', 'The code was already used.' );
				}

				self::issue_pair( $client, (int) $row->user_id, $row->grant_id );
				break;

			case 'refresh_token':
				$row = self::find_token( self::param( 'refresh_token' ), 'refresh' );

				if ( ! $row || $row->client_id !== $client->client_id || ! self::is_live( $row ) || ! self::spend( $row ) ) {
					self::oauth_error( 'invalid_grant', 'Unknown, expired or used refresh token.' );
				}

				self::issue_pair( $client, (int) $row->user_id, $row->grant_id );
				break;

			default:
				self::oauth_error( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
		}
	}

	/**
	 * Issues an access and a refresh token and sends them.
	 *
	 * @param object $client   Client.
	 * @param int    $user_id  Account.
	 * @param string $grant_id Connection.
	 * @return void
	 */
	private static function issue_pair( object $client, int $user_id, string $grant_id ): void {

		$user = get_userdata( $user_id );
		if ( ! $user || ! $user->has_cap( self::CAPABILITY ) ) {
			self::revoke_grant( $grant_id );
			self::oauth_error( 'invalid_grant', 'The account may no longer use the tools.' );
		}

		$access  = self::issue( 'access', $client->client_id, $user_id, $grant_id, self::ACCESS_TTL );
		$refresh = self::issue( 'refresh', $client->client_id, $user_id, $grant_id, self::REFRESH_TTL );

		self::send_json(
			array(
				'access_token'  => $access,
				'token_type'    => 'Bearer',
				'expires_in'    => self::ACCESS_TTL,
				'refresh_token' => $refresh,
				'scope'         => self::SCOPE,
			)
		);
	}

	/**
	 * Token revocation (RFC 7009). Revoking a refresh token ends the whole
	 * connection. Always 200, whether the token was known or not.
	 *
	 * @return void
	 */
	private static function revoke(): void {

		if ( 'POST' !== self::request_method() ) {
			self::oauth_error( 'invalid_request', 'POST only.', 405 );
		}

		$client = self::authenticated_client();
		$token  = self::param( 'token' );

		foreach ( array( 'refresh', 'access' ) as $kind ) {
			$row = self::find_token( $token, $kind );
			if ( $row && $row->client_id === $client->client_id ) {
				if ( 'refresh' === $kind ) {
					self::revoke_grant( $row->grant_id );
				} else {
					self::spend( $row );
				}
				break;
			}
		}

		status_header( 200 );
		header( 'Cache-Control: no-store' );
		exit;
	}

	/*
	-------------------------------------------------------------------------
	 * Profile: address and connections
	 * ---------------------------------------------------------------------- */

	/**
	 * The section on the profile screen.
	 *
	 * @param WP_User $user Account shown.
	 * @return void
	 */
	public static function render_profile_section( $user ): void {

		if ( ! $user instanceof WP_User || ! $user->has_cap( self::CAPABILITY ) ) {
			return;
		}

		$connections = self::connections( $user->ID );
		$format      = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<h2 id="mmm-mcp"><?php esc_html_e( 'AI assistants (MCP)', 'mixmymeals' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="mmm-mcp-url"><?php esc_html_e( 'Server address', 'mixmymeals' ); ?></label></th>
				<td>
					<input type="text" id="mmm-mcp-url" class="regular-text code" readonly value="<?php echo esc_attr( self::endpoint_url() ); ?>" onfocus="this.select()">
					<p class="description"><?php esc_html_e( 'Enter this address as a custom connector in Claude (claude.ai, the app) or another MCP client. You will be asked to sign in here and to allow the connection.', 'mixmymeals' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Connections', 'mixmymeals' ); ?></th>
				<td>
					<?php if ( ! $connections ) : ?>
						<p><?php esc_html_e( 'No program is connected.', 'mixmymeals' ); ?></p>
					<?php else : ?>
						<table class="widefat striped mmm-mcp-connections">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Program', 'mixmymeals' ); ?></th>
									<th><?php esc_html_e( 'Connected', 'mixmymeals' ); ?></th>
									<th><?php esc_html_e( 'Last used', 'mixmymeals' ); ?></th>
									<th></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $connections as $connection ) : ?>
									<?php
									$revoke_url = wp_nonce_url(
										add_query_arg(
											array(
												'action'  => 'mmm_oauth_revoke',
												'grant'   => $connection['grant_id'],
												'user_id' => $user->ID,
											),
											admin_url( 'admin-post.php' )
										),
										'mmm_oauth_revoke_' . $connection['grant_id']
									);
									$program    = '' !== $connection['client'] ? $connection['client'] : __( 'Unnamed program', 'mixmymeals' );
									?>
									<tr>
										<td><?php echo esc_html( $program ); ?><?php echo '' !== $connection['redirect_host'] ? ' <span class="description">(' . esc_html( $connection['redirect_host'] ) . ')</span>' : ''; ?></td>
										<td><?php echo esc_html( get_date_from_gmt( $connection['created'], $format ) ); ?></td>
										<td><?php echo '' !== $connection['last_used'] ? esc_html( get_date_from_gmt( $connection['last_used'], $format ) ) : '—'; ?></td>
										<td><a class="button" href="<?php echo esc_url( $revoke_url ); ?>"><?php esc_html_e( 'Disconnect', 'mixmymeals' ); ?></a></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</td>
			</tr>
			<?php
			$rejections = current_user_can( 'manage_options' ) ? get_transient( self::REJECTIONS_TRANSIENT ) : array();
			if ( is_array( $rejections ) && $rejections ) :
				?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Rejected keys (last 24 hours)', 'mixmymeals' ); ?></th>
					<td>
						<ul class="mmm-mcp-rejections">
							<?php foreach ( $rejections as $rejection ) : ?>
								<li><?php echo esc_html( wp_date( $format, (int) $rejection['time'] ) . ' · ' . $rejection['host'] . ' · ' . self::rejection_label( (string) $rejection['reason'] ) ); ?></li>
							<?php endforeach; ?>
						</ul>
					</td>
				</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	/**
	 * Ends a connection from the profile screen.
	 *
	 * @return void
	 */
	public static function handle_revoke_link(): void {

		$grant   = isset( $_GET['grant'] ) ? sanitize_key( wp_unslash( $_GET['grant'] ) ) : '';
		$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0;

		check_admin_referer( 'mmm_oauth_revoke_' . $grant );

		if ( ! $user_id || ! current_user_can( 'edit_user', $user_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'mixmymeals' ), 403 );
		}

		self::revoke_grant( $grant, $user_id );

		$back = get_current_user_id() === $user_id ? admin_url( 'profile.php' ) : add_query_arg( 'user_id', $user_id, admin_url( 'user-edit.php' ) );

		wp_safe_redirect( add_query_arg( 'mmm_mcp_revoked', 1, $back ) . '#mmm-mcp' );
		exit;
	}

	/**
	 * Confirms a disconnection.
	 *
	 * @return void
	 */
	public static function revoke_notice(): void {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( empty( $_GET['mmm_mcp_revoked'] ) ) {
			return;
		}

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The connection has been ended.', 'mixmymeals' ) . '</p></div>';
	}
}
