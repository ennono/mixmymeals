<?php
/**
 * Remote MCP server (Mixmymeals_Mcp): tools as abilities, the endpoint, and
 * the OAuth server behind it. Sections 4 and 5 talk to the site over HTTP
 * (home_url()), because the OAuth endpoints answer and exit.
 */

$fails = 0;
$ok    = function ( $label, $cond ) use ( &$fails ) {
	if ( ! $cond ) {
		++$fails;
	}
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . PHP_EOL;
};

global $wpdb;
$tokens_table  = Mixmymeals_Mcp::table( Mixmymeals_Mcp::TOKENS_TABLE );
$clients_table = Mixmymeals_Mcp::table( Mixmymeals_Mcp::CLIENTS_TABLE );

$clear_rate_limit = static function () use ( $wpdb ) {
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_mmm\\_oauth\\_reg\\_%' OR option_name LIKE '\\_transient\\_timeout\\_mmm\\_oauth\\_reg\\_%'" );
	wp_cache_flush();
};
$clear_rate_limit();

// One message to the endpoint, in-process.
$mcp = static function ( $message, int $user = 1 ) {
	wp_set_current_user( $user );
	$request = new WP_REST_Request( 'POST', '/mixmymeals/v1/mcp' );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $message ) );
	$response = rest_get_server()->dispatch( $request );
	$response = apply_filters( 'rest_post_dispatch', $response, rest_get_server(), $request );
	wp_set_current_user( 1 );
	return $response;
};

wp_set_current_user( 1 );
Mixmymeals_Mcp::maybe_install_tables();

$recipe = wp_insert_post(
	array(
		'post_type'   => 'mmm_recipe',
		'post_title'  => 'T MCP Rezept',
		'post_status' => 'draft',
	)
);

echo '-- 1. Tools and abilities' . PHP_EOL;
$definitions = Mixmymeals_Mcp::definitions();
$ok( 'the tools are defined', count( $definitions ) > 50 );
$ok( 'Social’s tools are not the plugin’s', ! array_filter( array_keys( $definitions ), static fn( $n ) => (bool) preg_match( '/instagram|pinterest/', $n ) ) );

$missing_ability = array();
$bad_placeholder = array();
foreach ( $definitions as $name => $definition ) {
	if ( ! wp_get_ability( Mixmymeals_Mcp::ability_name( $name ) ) ) {
		$missing_ability[] = $name;
	}
	preg_match_all( '/\{(\w+)\}/', $definition['route']['path'], $m );
	foreach ( $m[1] as $placeholder ) {
		if ( ! isset( $definition['inputSchema']['properties'][ $placeholder ] ) ) {
			$bad_placeholder[] = "$name:$placeholder";
		}
	}
}
$ok( 'every tool is an ability', ! $missing_ability );
$ok( 'every placeholder of a route is an argument', ! $bad_placeholder );
$ok( 'mmm_upload_image takes no local path', ! isset( $definitions['mmm_upload_image']['inputSchema']['properties']['file'] ) );

$ability = wp_get_ability( 'mixmymeals/get-recipe' );
$ok( 'reading tools are marked read-only', true === $ability->get_meta()['annotations']['readonly'] );
$ok( 'deleting tools are marked destructive', true === wp_get_ability( 'mixmymeals/delete-product' )->get_meta()['annotations']['destructive'] );

echo '-- 2. Running a tool' . PHP_EOL;
$result = $ability->execute( array( 'id' => $recipe ) );
$ok( 'an ability answers with the route’s data', is_array( $result ) && (int) ( $result['id'] ?? 0 ) === $recipe );

$result = wp_get_ability( 'mixmymeals/update-recipe' )->execute(
	array(
		'id'    => $recipe,
		'title' => 'T MCP Rezept neu',
	)
);
$ok( 'a writing tool writes', ! is_wp_error( $result ) && 'T MCP Rezept neu' === get_the_title( $recipe ) );

$result = wp_get_ability( 'mixmymeals/set-author' )->execute(
	array(
		'type' => 'recipe',
		'id'   => $recipe,
		'name' => 'ZZ Autorin',
	)
);
$ok( 'type picks the route (recipe → recipes)', ! is_wp_error( $result ) && 'ZZ Autorin' === Mixmymeals_Post_Meta::get_author_data( $recipe )['name'] );
$result = wp_get_ability( 'mixmymeals/set-author' )->execute(
	array(
		'type'  => 'recipe',
		'id'    => $recipe,
		'clear' => true,
	)
);
$ok( 'clear turns the call into a DELETE', ! is_wp_error( $result ) && '' === (string) Mixmymeals_Post_Meta::get_author_data( $recipe )['name'] );

$result = wp_get_ability( 'mixmymeals/get-recipe' )->execute( array( 'id' => 999999999 ) );
$ok( 'a route’s error comes back as an error with its status', is_wp_error( $result ) && false !== strpos( $result->get_error_message(), 'HTTP 404' ) );

$result = wp_get_ability( 'mixmymeals/get-recipe' )->execute( array( 'id' => 'abc' ) );
$ok( 'the input schema is checked first', is_wp_error( $result ) );

wp_set_current_user( 0 );
$result = wp_get_ability( 'mixmymeals/get-recipe' )->execute( array( 'id' => $recipe ) );
$ok( 'a visitor may not use a tool', is_wp_error( $result ) );
wp_set_current_user( 1 );

$category = wp_insert_term( 'T MCP Kategorie', 'mmm_recipe_category' );
$cat_id   = is_wp_error( $category ) ? 0 : (int) $category['term_id'];
$tax      = get_taxonomy( 'mmm_recipe_category' );
$result   = wp_get_ability( 'mixmymeals/wp-set-post-terms' )->execute(
	array(
		'id'        => $recipe,
		'post_type' => 'mmm_recipe',
		'taxonomy'  => $tax->rest_base ? $tax->rest_base : 'mmm_recipe_category',
		'term_ids'  => array( $cat_id ),
	)
);
$ok( 'wp_set_post_terms sends term_ids under the taxonomy’s name', ! is_wp_error( $result ) && has_term( $cat_id, 'mmm_recipe_category', $recipe ) );

$result = wp_get_ability( 'mixmymeals/wp-create-post' )->execute(
	array(
		'post_type' => 'users',
		'title'     => 'zz',
	)
);
$ok( 'the generic tools cannot reach users', is_wp_error( $result ) && 'mmm_mcp_not_allowed' === $result->get_error_code() );
$result = wp_get_ability( 'mixmymeals/wp-get-terms' )->execute( array( 'taxonomy' => 'settings' ) );
$ok( '…nor anything else outside the site’s content', is_wp_error( $result ) && 'mmm_mcp_not_allowed' === $result->get_error_code() );
$result = wp_get_ability( 'mixmymeals/wp-get-posts' )->execute( array() );
$ok( 'posts (the default) are allowed', ! is_wp_error( $result ) );

echo '-- 3. The endpoint' . PHP_EOL;
$response = $mcp(
	array(
		'jsonrpc' => '2.0',
		'id'      => 1,
		'method'  => 'initialize',
		'params'  => array( 'protocolVersion' => '2025-06-18' ),
	)
);
$data     = $response->get_data();
$ok( 'initialize answers in the client’s version', 200 === $response->get_status() && '2025-06-18' === ( $data['result']['protocolVersion'] ?? '' ) );

$data = $mcp(
	array(
		'jsonrpc' => '2.0',
		'id'      => 2,
		'method'  => 'initialize',
		'params'  => array( 'protocolVersion' => '1999-01-01' ),
	)
)->get_data();
$ok( '…and in its own newest for an unknown one', Mixmymeals_Mcp::PROTOCOL_VERSIONS[0] === ( $data['result']['protocolVersion'] ?? '' ) );

$response = $mcp(
	array(
		'jsonrpc' => '2.0',
		'method'  => 'notifications/initialized',
	)
);
$ok( 'a notification gets 202', 202 === $response->get_status() );
$flag = new ReflectionProperty( 'Mixmymeals_Mcp', 'empty_answer' );
$flag->setAccessible( true );
$flag->setValue( null, false );

$data = $mcp(
	array(
		'jsonrpc' => '2.0',
		'id'      => 3,
		'method'  => 'tools/list',
	)
)->get_data();
$json = wp_json_encode( $data );
$ok( 'tools/list lists every tool', count( $data['result']['tools'] ?? array() ) === count( $definitions ) );
$ok( 'an empty schema stays an object', false !== strpos( $json, '"name":"mmm_get_ingredients"' ) && false === strpos( $json, '"properties":[]' ) );

$data = $mcp(
	array(
		'jsonrpc' => '2.0',
		'id'      => 4,
		'method'  => 'tools/call',
		'params'  => array(
			'name'      => 'mmm_get_recipe',
			'arguments' => array( 'id' => $recipe ),
		),
	)
)->get_data();
$text = (string) ( $data['result']['content'][0]['text'] ?? '' );
$ok( 'tools/call answers with the data as text', false === ( $data['result']['isError'] ?? true ) && $recipe === (int) ( json_decode( $text, true )['id'] ?? 0 ) );

$data = $mcp(
	array(
		'jsonrpc' => '2.0',
		'id'      => 5,
		'method'  => 'tools/call',
		'params'  => array(
			'name'      => 'mmm_get_recipe',
			'arguments' => array( 'id' => 999999999 ),
		),
	)
)->get_data();
$ok( 'a failing tool is a result with isError', true === ( $data['result']['isError'] ?? false ) );

$data = $mcp(
	array(
		'jsonrpc' => '2.0',
		'id'      => 6,
		'method'  => 'tools/call',
		'params'  => array( 'name' => 'mmm_instagram_status' ),
	)
)->get_data();
$ok( 'an unknown tool is a protocol error', -32602 === ( $data['error']['code'] ?? 0 ) );

$data = $mcp(
	array(
		'jsonrpc' => '2.0',
		'id'      => 7,
		'method'  => 'resources/list',
	)
)->get_data();
$ok( 'an unknown method is -32601', -32601 === ( $data['error']['code'] ?? 0 ) );

$data = $mcp(
	array(
		array(
			'jsonrpc' => '2.0',
			'id'      => 8,
			'method'  => 'ping',
		),
		array(
			'jsonrpc' => '2.0',
			'method'  => 'notifications/cancelled',
		),
	)
)->get_data();
$ok( 'a batch answers its requests only', is_array( $data ) && 1 === count( $data ) && 8 === ( $data[0]['id'] ?? 0 ) );

$response = $mcp(
	array(
		'jsonrpc' => '2.0',
		'id'      => 9,
		'method'  => 'ping',
	),
	0
);
$headers  = $response->get_headers();
$ok( 'without login: 401 and where to authorise', 401 === $response->get_status() && false !== strpos( (string) ( $headers['WWW-Authenticate'] ?? '' ), Mixmymeals_Mcp::resource_metadata_url() ) );

$subscriber = wp_insert_user(
	array(
		'user_login' => 'zz_mcp_' . wp_generate_password( 6, false ),
		'user_pass'  => wp_generate_password(),
		'role'       => 'subscriber',
	)
);
$response   = $mcp(
	array(
		'jsonrpc' => '2.0',
		'id'      => 10,
		'method'  => 'ping',
	),
	$subscriber
);
$ok( 'an account without editing rights: 403', 403 === $response->get_status() );

echo '-- 4. Discovery and OAuth (HTTP)' . PHP_EOL;
$http = static function ( string $method, string $url, $body = null, array $headers = array() ) {
	$response = wp_remote_request(
		$url,
		array(
			'method'      => $method,
			'body'        => $body,
			'headers'     => $headers,
			'redirection' => 0,
			'timeout'     => 20,
			'sslverify'   => false,
		)
	);
	return array(
		'status'   => (int) wp_remote_retrieve_response_code( $response ),
		'json'     => json_decode( (string) wp_remote_retrieve_body( $response ), true ),
		'body'     => (string) wp_remote_retrieve_body( $response ),
		'location' => (string) wp_remote_retrieve_header( $response, 'location' ),
		'auth'     => (string) wp_remote_retrieve_header( $response, 'www-authenticate' ),
	);
};

$answer = $http( 'GET', Mixmymeals_Mcp::resource_metadata_url() );
$ok( 'the resource metadata names the endpoint and the issuer', 200 === $answer['status'] && Mixmymeals_Mcp::endpoint_url() === ( $answer['json']['resource'] ?? '' ) && array( Mixmymeals_Mcp::issuer() ) === ( $answer['json']['authorization_servers'] ?? null ) );
$answer = $http( 'GET', Mixmymeals_Mcp::issuer() . '/.well-known/oauth-authorization-server' );
$ok( 'the server metadata promises PKCE S256 and registration', 200 === $answer['status'] && array( 'S256' ) === ( $answer['json']['code_challenge_methods_supported'] ?? null ) && Mixmymeals_Mcp::oauth_url( 'register' ) === ( $answer['json']['registration_endpoint'] ?? '' ) );

$answer = $http( 'POST', Mixmymeals_Mcp::endpoint_url(), '{"jsonrpc":"2.0","id":1,"method":"ping"}', array( 'Content-Type' => 'application/json' ) );
$ok( 'over HTTP the 401 carries the challenge', 401 === $answer['status'] && false !== strpos( $answer['auth'], 'resource_metadata=' ) );

$register = static function ( array $meta ) use ( $http ) {
	return $http( 'POST', Mixmymeals_Mcp::oauth_url( 'register' ), wp_json_encode( $meta ), array( 'Content-Type' => 'application/json' ) );
};
$answer   = $register(
	array(
		'client_name'   => 'T MCP Böse',
		'redirect_uris' => array( 'http://example.com/cb' ),
	)
);
$ok( 'plain http elsewhere is refused', 400 === $answer['status'] && 'invalid_redirect_uri' === ( $answer['json']['error'] ?? '' ) );
$answer = $register(
	array(
		'client_name'   => 'T MCP Phisher',
		'redirect_uris' => array( 'https://evil.example/cb' ),
	)
);
$ok( 'https to a host other than Claude is refused', 400 === $answer['status'] && 'invalid_redirect_uri' === ( $answer['json']['error'] ?? '' ) );
$answer = $register(
	array(
		'client_name'   => 'T MCP Lokal',
		'redirect_uris' => array( 'http://localhost:33418/callback' ),
	)
);
$ok( 'http to localhost is accepted', 201 === $answer['status'] );
$answer        = $register(
	array(
		'client_name'                => 'T MCP Geheim',
		'redirect_uris'              => array( 'https://claude.ai/api/mcp/auth_callback' ),
		'token_endpoint_auth_method' => 'client_secret_post',
	)
);
$secret_client = $answer['json'] ?? array();
$ok( 'a confidential client gets a secret', 201 === $answer['status'] && 0 === strpos( (string) ( $secret_client['client_secret'] ?? '' ), 'mmm_cs_' ) );

$answer    = $register(
	array(
		'client_name'   => 'T MCP Claude',
		'redirect_uris' => array( 'https://claude.ai/api/mcp/auth_callback' ),
	)
);
$client_id = (string) ( $answer['json']['client_id'] ?? '' );
$ok( 'a public client is registered', 201 === $answer['status'] && '' !== $client_id && ! isset( $answer['json']['client_secret'] ) );

$verifier  = rtrim( strtr( base64_encode( random_bytes( 48 ) ), '+/', '-_' ), '=' );
$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
$params    = array(
	'response_type'         => 'code',
	'client_id'             => $client_id,
	'redirect_uri'          => 'https://claude.ai/api/mcp/auth_callback',
	'code_challenge'        => $challenge,
	'code_challenge_method' => 'S256',
	'state'                 => 'zz-state',
	'resource'              => Mixmymeals_Mcp::endpoint_url(),
);
$authorize = add_query_arg( array_map( 'rawurlencode', $params ), Mixmymeals_Mcp::oauth_url( 'authorize' ) );

$answer = $http( 'GET', $authorize );
$ok( 'without login the browser goes to the login', 302 === $answer['status'] && false !== strpos( $answer['location'], 'redirect_to=' ) );

$answer = $http( 'GET', add_query_arg( 'redirect_uri', rawurlencode( 'https://evil.example/cb' ), $authorize ) );
$ok( 'a foreign return address is never redirected to', 400 === $answer['status'] && '' === $answer['location'] );

$answer = $http( 'GET', add_query_arg( 'code_challenge_method', 'plain', $authorize ) );
$ok( 'without S256 the program gets invalid_request', false !== strpos( $answer['location'], 'error=invalid_request' ) && false !== strpos( $answer['location'], 'state=zz-state' ) );

$cookie = array( 'Cookie' => LOGGED_IN_COOKIE . '=' . rawurlencode( wp_generate_auth_cookie( 1, time() + HOUR_IN_SECONDS, 'logged_in' ) ) );
$answer = $http( 'GET', $authorize, null, $cookie );
$ok( 'logged in, the consent page asks', 200 === $answer['status'] && false !== strpos( $answer['body'], 'T MCP Claude' ) && false !== strpos( $answer['body'], 'claude.ai' ) );
preg_match( '/name="_wpnonce" value="([^"]+)"/', $answer['body'], $nonce );
$form = array_merge( $params, array( '_wpnonce' => $nonce[1] ?? '' ) );

$answer = $http( 'POST', Mixmymeals_Mcp::oauth_url( 'authorize' ), array_merge( $form, array( 'mmm_oauth_deny' => 1 ) ), $cookie );
$ok( 'deny sends access_denied back', 0 === strpos( $answer['location'], 'https://claude.ai/api/mcp/auth_callback?' ) && false !== strpos( $answer['location'], 'error=access_denied' ) );

$answer = $http( 'POST', Mixmymeals_Mcp::oauth_url( 'authorize' ), array_merge( $form, array( 'mmm_oauth_allow' => 1 ) ), $cookie );
parse_str( (string) wp_parse_url( $answer['location'], PHP_URL_QUERY ), $back );
$code = (string) ( $back['code'] ?? '' );
$ok( 'allow sends a code, the state and the issuer back', '' !== $code && 'zz-state' === ( $back['state'] ?? '' ) && Mixmymeals_Mcp::issuer() === ( $back['iss'] ?? '' ) );

$token    = static function ( array $fields ) use ( $http ) {
	return $http( 'POST', Mixmymeals_Mcp::oauth_url( 'token' ), $fields );
};
$exchange = array(
	'grant_type'    => 'authorization_code',
	'code'          => $code,
	'client_id'     => $client_id,
	'redirect_uri'  => 'https://claude.ai/api/mcp/auth_callback',
	'code_verifier' => $verifier,
);
$answer   = $token( array_merge( $exchange, array( 'code_verifier' => str_repeat( 'A', 43 ) ) ) );
$ok( 'a wrong verifier is refused…', 'invalid_grant' === ( $answer['json']['error'] ?? '' ) );
$answer = $token( $exchange );
$pair   = $answer['json'] ?? array();
$ok( '…without spending the code', 200 === $answer['status'] && 0 === strpos( (string) ( $pair['access_token'] ?? '' ), 'mmm_at_' ) && 'Bearer' === ( $pair['token_type'] ?? '' ) );
$ok( 'only hashes are stored', ! (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$tokens_table} WHERE token_hash = %s", (string) ( $pair['access_token'] ?? '' ) ) ) );

$bearer = array(
	'Authorization' => 'Bearer ' . ( $pair['access_token'] ?? '' ),
	'Content-Type'  => 'application/json',
);
$answer = $http(
	'POST',
	Mixmymeals_Mcp::endpoint_url(),
	wp_json_encode(
		array(
			'jsonrpc' => '2.0',
			'id'      => 1,
			'method'  => 'tools/call',
			'params'  => array(
				'name'      => 'mmm_get_recipe',
				'arguments' => array( 'id' => $recipe ),
			),
		)
	),
	$bearer
);
$ok( 'the token opens the endpoint', 200 === $answer['status'] && false === ( $answer['json']['result']['isError'] ?? true ) );
$answer = $http( 'GET', rest_url( 'wp/v2/users/me' ), null, $bearer );
$ok( 'and nothing else', 401 === $answer['status'] );
$answer = $http( 'GET', add_query_arg( 'rest_route', '/wp/v2/users/me', Mixmymeals_Mcp::endpoint_url() ), null, $bearer );
$ok( 'not even through ?rest_route= on the endpoint’s address', ! in_array( $answer['status'], array( 200, 201 ), true ) && empty( $answer['json']['id'] ) );
$answer = $http( 'POST', add_query_arg( array( 'rest_route' => '/wp/v2/users', '_method' => 'GET', 'context' => 'edit' ), Mixmymeals_Mcp::endpoint_url() ), '{}', $bearer );
$ok( '…nor with another method', ! in_array( $answer['status'], array( 200, 201 ), true ) );
$answer = $http( 'POST', rest_url( 'batch/v1' ), wp_json_encode( array( 'requests' => array( array( 'method' => 'GET', 'path' => '/wp/v2/users/me' ) ) ) ), $bearer );
$ok( '…nor through the batch route', 200 !== $answer['status'] || false === strpos( $answer['body'], '"id":1' ) );

$ok( 'the connection is listed', 1 === count( array_filter( Mixmymeals_Mcp::connections( 1 ), static fn( $c ) => 'T MCP Claude' === $c['client'] ) ) );
$ok( 'the privacy text names it', false !== strpos( wp_strip_all_tags( Mixmymeals_Privacy::policy_section_html() ), 'Model Context Protocol' ) );

$answer  = $token(
	array(
		'grant_type'    => 'refresh_token',
		'refresh_token' => $pair['refresh_token'] ?? '',
		'client_id'     => $client_id,
	)
);
$renewed = $answer['json'] ?? array();
$ok( 'a refresh token gives a new pair', 200 === $answer['status'] && ( $renewed['refresh_token'] ?? '' ) !== ( $pair['refresh_token'] ?? '' ) );
$answer = $token(
	array(
		'grant_type'    => 'refresh_token',
		'refresh_token' => $pair['refresh_token'] ?? '',
		'client_id'     => $client_id,
	)
);
$ok( 'and is used up by it', 'invalid_grant' === ( $answer['json']['error'] ?? '' ) );

$answer = $token(
	array(
		'grant_type'    => 'refresh_token',
		'refresh_token' => $renewed['refresh_token'] ?? '',
		'client_id'     => $secret_client['client_id'] ?? '',
		'client_secret' => 'falsch',
	)
);
$ok( 'a wrong client secret is invalid_client', 401 === $answer['status'] && 'invalid_client' === ( $answer['json']['error'] ?? '' ) );

$answer = $token( $exchange );
$ok( 'a code used twice is refused…', 'invalid_grant' === ( $answer['json']['error'] ?? '' ) );
$bearer['Authorization'] = 'Bearer ' . ( $renewed['access_token'] ?? '' );
$answer                  = $http( 'POST', Mixmymeals_Mcp::endpoint_url(), '{"jsonrpc":"2.0","id":1,"method":"ping"}', $bearer );
$ok( '…and ends the connection it opened', 401 === $answer['status'] && false !== strpos( $answer['auth'], 'invalid_token' ) );

echo '-- 5. Revoking and pruning' . PHP_EOL;
$answer = $http( 'POST', Mixmymeals_Mcp::oauth_url( 'authorize' ), array_merge( $form, array( 'mmm_oauth_allow' => 1 ) ), $cookie );
parse_str( (string) wp_parse_url( $answer['location'], PHP_URL_QUERY ), $back );
$second = $token( array_merge( $exchange, array( 'code' => (string) ( $back['code'] ?? '' ) ) ) )['json'] ?? array();
$ok( 'a second login works', isset( $second['refresh_token'] ) );
$http(
	'POST',
	Mixmymeals_Mcp::oauth_url( 'revoke' ),
	array(
		'token'     => $second['refresh_token'] ?? '',
		'client_id' => $client_id,
	)
);
$bearer['Authorization'] = 'Bearer ' . ( $second['access_token'] ?? '' );
$answer                  = $http( 'POST', Mixmymeals_Mcp::endpoint_url(), '{"jsonrpc":"2.0","id":1,"method":"ping"}', $bearer );
$ok( 'revoking the refresh token ends the connection', 401 === $answer['status'] );

$wpdb->query( $wpdb->prepare( "UPDATE {$tokens_table} t JOIN {$clients_table} c ON c.client_id = t.client_id SET t.revoked = %s WHERE c.name LIKE %s", gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ), 'T MCP%' ) );
$wpdb->query( $wpdb->prepare( "UPDATE {$clients_table} SET created = %s WHERE name LIKE %s", gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ), 'T MCP%' ) );
$pruned = Mixmymeals_Mcp::prune();
$ok( 'the prune drops old tokens and unused clients', $pruned > 0 && 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$clients_table} WHERE name LIKE %s", 'T MCP%' ) ) );

echo '-- 6. The other host (with or without www)' . PHP_EOL;
$home_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
$twin_host = 0 === strpos( $home_host, 'www.' ) ? substr( $home_host, 4 ) : 'www.' . $home_host;
$saved     = $_SERVER['HTTP_HOST'] ?? null;
$_SERVER['HTTP_HOST'] = $twin_host;
$ok( 'on the twin host the resource is the address the client was given', $twin_host === wp_parse_url( Mixmymeals_Mcp::resource_metadata()['resource'], PHP_URL_HOST ) );
$ok( '…and so is the issuer', $twin_host === wp_parse_url( Mixmymeals_Mcp::server_metadata()['issuer'], PHP_URL_HOST ) );
$ok( 'the authorize address it names is on the twin host too (it forwards to the home host, where the login cookie is)', $twin_host === wp_parse_url( Mixmymeals_Mcp::server_metadata()['authorization_endpoint'], PHP_URL_HOST ) );
$_GET['mmm_iss'] = $twin_host;
$issuer          = new ReflectionMethod( 'Mixmymeals_Mcp', 'authorization_issuer' );
$issuer->setAccessible( true );
$ok( 'the answer names the twin host as iss', Mixmymeals_Mcp::server_metadata()['issuer'] === $issuer->invoke( null ) );
$_GET['mmm_iss'] = 'evil.example';
$ok( 'a foreign mmm_iss is ignored', untrailingslashit( home_url() ) === $issuer->invoke( null ) );
unset( $_GET['mmm_iss'] );
$_SERVER['HTTP_HOST'] = 'evil.example';
$ok( 'a foreign host is not echoed', $home_host === wp_parse_url( Mixmymeals_Mcp::resource_metadata()['resource'], PHP_URL_HOST ) );
if ( null === $saved ) {
	unset( $_SERVER['HTTP_HOST'] );
} else {
	$_SERVER['HTTP_HOST'] = $saved;
}

// Clean up.
wp_delete_post( $recipe, true );
if ( $cat_id ) {
	wp_delete_term( $cat_id, 'mmm_recipe_category' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $subscriber );
$wpdb->query( $wpdb->prepare( "DELETE t FROM {$tokens_table} t JOIN {$clients_table} c ON c.client_id = t.client_id WHERE c.name LIKE %s", 'T MCP%' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$clients_table} WHERE name LIKE %s", 'T MCP%' ) );
$clear_rate_limit();

echo PHP_EOL . ( $fails ? "$fails FAILURES" : 'all assertions passed' ) . PHP_EOL;
