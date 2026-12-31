<?php
/** Local, opt-in OAuth authorization server for a single dedicated ChatGPT connection. */
defined( 'ABSPATH' ) || exit;

final class ITech_CP_OAuth {
	const ROUTE = '/mcp/itech-content-server';
	const REDIRECT = 'https://chatgpt.com/connector_platform_oauth_redirect';
	const SCOPE = 'itech.content';
	const TABLE = 'itech_cp_oauth';
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}
	private static function admin() {
		return current_user_can( 'manage_options' ) && current_user_can( 'edit_users' ) && current_user_can( 'create_users' );
	}
	private static function transport() {
		return is_ssl() || ( 'local' === wp_get_environment_type() && in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) );
	}
	public static function issuer() { return untrailingslashit( home_url( '/itech-oauth' ) ); }
	public static function resource() { return rest_url( ltrim( self::ROUTE, '/' ) ); }
	public static function resource_metadata_url() { return home_url( '/.well-known/oauth-protected-resource' . self::resource_path() ); }
	private static function resource_path() { return (string) wp_parse_url( self::resource(), PHP_URL_PATH ); }
	private static function endpoint( $name ) { return rest_url( 'itech-oauth/v1/' . $name ); }
	private static function random() { return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); }
	private static function hash( $value ) { return hash( 'sha256', $value ); }
	private static function safe_token( $value ) { return is_string( $value ) && preg_match( '/^[A-Za-z0-9_-]{43}$/D', $value ); }
	private static function error( $code, $status = 400 ) {
		$response = new WP_REST_Response( array( 'error' => $code ), $status );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}
	// A single database row is the authoritative state; compare-and-swap prevents
	// concurrent code redemption and refresh rotation, even with object caches.
	public static function read() {
		if ( ! get_option( 'itech_cp_oauth_installed' ) ) { return false; }
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned fixed table, security state must not be cached.
		$row = $wpdb->get_row( "SELECT revision, payload FROM {$table} WHERE id = 1", ARRAY_A );
		if ( ! $row ) { return false; }
		$data = json_decode( $row['payload'], true );
		return is_array( $data ) ? array( 'revision' => (int) $row['revision'], 'data' => $data ) : false;
	}
	private static function write( $row, $data ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic conditional replacement of security state, never cached.
		return 1 === $wpdb->update( self::table(), array( 'revision' => $row['revision'] + 1, 'payload' => wp_json_encode( $data ) ), array( 'id' => 1, 'revision' => $row['revision'] ), array( '%d', '%s' ), array( '%d', '%d' ) );
	}
	private static function install() {
		if ( get_option( 'itech_cp_oauth_installed' ) ) { return true; }
		global $wpdb;
		$table = self::table();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE {$table} (
id tinyint unsigned NOT NULL,
revision bigint unsigned NOT NULL,
payload longtext NOT NULL,
PRIMARY KEY  (id)
) {$charset};" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Initial single row, duplicate insert fails closed.
		$wpdb->insert( $table, array( 'id' => 1, 'revision' => 1, 'payload' => '{}' ), array( '%d', '%d', '%s' ) );
		update_option( 'itech_cp_oauth_installed', 1, false );
		return (bool) self::read();
	}
	private static function active( $row ) {
		return $row && ! empty( $row['data']['agent'] ) && ! empty( $row['data']['client'] )
			&& ( $row['data']['resource'] ?? '' ) === self::resource() && ( $row['data']['issuer'] ?? '' ) === self::issuer()
			&& ITech_CP_Setup::eligible( get_userdata( $row['data']['agent'] ) );
	}
	public static function enabled() { return self::active( self::read() ); }
	public static function configure( $agent ) {
		if ( ! self::admin() || ! self::transport() || ! get_option( 'permalink_structure' ) || '/' !== trailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) ) || ! self::install() ) { return false; }
		if ( ! $agent ) {
			// New installs can configure OAuth without generating an Application Password.
			if ( username_exists( ITech_CP_Setup::LOGIN ) ) { return false; }
			$agent = wp_insert_user( array( 'user_login' => ITech_CP_Setup::LOGIN, 'user_pass' => wp_generate_password( 40, true, true ),
				'user_email' => '', 'display_name' => 'iTech Content Agent', 'role' => ITech_CP_Publisher::ROLE ) );
			if ( is_wp_error( $agent ) ) { return false; }
		}
		if ( ! ITech_CP_Setup::eligible( get_userdata( $agent ) ) || ! current_user_can( 'edit_user', $agent ) ) { return false; }
		$row = self::read();
		if ( ! $row ) { return false; }
		$data = array( 'agent' => (int) $agent, 'client' => self::random(), 'issuer' => self::issuer(), 'resource' => self::resource() );
		return self::write( $row, $data );
	}
	public static function disable() {
		if ( ! self::admin() ) { return false; }
		$row = self::read();
		return $row && self::write( $row, array() );
	}
	public static function server( $adapter ) {
		// A separate server exposes only this plugin's abilities, not third-party tools.
		$tools = array_map( static function ( $name ) { return 'itech-content/' . $name; }, ITech_CP_Studio::ALL_TOOLS );
		$adapter->create_server( 'itech-content-server', 'mcp', 'itech-content-server', 'iTech Content Publisher', 'Restricted editorial tools', '1.0.0',
			array( \WP\MCP\Transport\HttpTransport::class ), \WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class, null, $tools, array(), array() );
	}
	public static function metadata( $kind ) {
		if ( 'resource' === $kind ) {
			return array( 'resource' => self::resource(), 'authorization_servers' => array( self::issuer() ), 'scopes_supported' => array( self::SCOPE, 'offline_access' ), 'bearer_methods_supported' => array( 'header' ) );
		}
		return array( 'issuer' => self::issuer(), 'authorization_endpoint' => admin_url( 'admin-post.php?action=itech_cp_oauth_authorize' ),
			'token_endpoint' => self::endpoint( 'token' ), 'registration_endpoint' => self::endpoint( 'register' ), 'revocation_endpoint' => self::endpoint( 'revoke' ),
			'response_types_supported' => array( 'code' ), 'grant_types_supported' => array( 'authorization_code', 'refresh_token' ),
			'token_endpoint_auth_methods_supported' => array( 'none' ), 'revocation_endpoint_auth_methods_supported' => array( 'none' ),
			'code_challenge_methods_supported' => array( 'S256' ), 'scopes_supported' => array( self::SCOPE, 'offline_access' ),
			'authorization_response_iss_parameter_supported' => true );
	}
	public static function discovery( $wp ) {
		$path = trim( $wp->request, '/' );
		$resource = trim( wp_parse_url( self::resource_metadata_url(), PHP_URL_PATH ), '/' );
		$home_path = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		// WordPress installations in subdirectories strip the home path before dispatch.
		if ( $home_path && 0 === strpos( $resource, $home_path . '/' ) ) { $resource = substr( $resource, strlen( $home_path ) + 1 ); }
		if ( ! in_array( $path, array( '.well-known/oauth-authorization-server/itech-oauth', $resource ), true ) ) { return; }
		nocache_headers();
		if ( ! self::transport() || ! self::enabled() ) { wp_send_json( array( 'error' => 'not_found' ), 404 ); }
		wp_send_json( self::metadata( $path === $resource ? 'resource' : 'issuer' ) );
	}
	public static function routes() {
		foreach ( array( 'register', 'token', 'revoke' ) as $method ) {
			register_rest_route( 'itech-oauth/v1', '/' . $method, array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => array( __CLASS__, $method ) ) );
		}
	}
	public static function register( $request ) {
		$row = self::read();
		if ( ! self::transport() || ! self::active( $row ) ) { return self::error( 'temporarily_unavailable', 503 ); }
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || array( self::REDIRECT ) !== ( $body['redirect_uris'] ?? null ) ) { return self::error( 'invalid_redirect_uri' ); }
		if ( 'none' !== ( $body['token_endpoint_auth_method'] ?? 'none' ) || ( isset( $body['grant_types'] ) && ( ! is_array( $body['grant_types'] ) || array_filter( $body['grant_types'], 'is_string' ) !== $body['grant_types'] || array_diff( $body['grant_types'], array( 'authorization_code', 'refresh_token' ) ) ) ) || array( 'code' ) !== ( $body['response_types'] ?? array( 'code' ) ) ) { return self::error( 'invalid_client_metadata' ); }
		// One pre-registered public client; registration is idempotent and allocates no storage.
		return new WP_REST_Response( array( 'client_id' => $row['data']['client'], 'client_name' => 'ChatGPT', 'redirect_uris' => array( self::REDIRECT ),
			'token_endpoint_auth_method' => 'none', 'grant_types' => array( 'authorization_code', 'refresh_token' ), 'response_types' => array( 'code' ), 'scope' => self::SCOPE . ' offline_access' ), 201, array( 'Cache-Control' => 'no-store' ) );
	}
	private static function scope( $scope ) {
		if ( ! is_string( $scope ) || strlen( $scope ) > 100 ) { return false; }
		$parts = explode( ' ', $scope );
		return in_array( self::SCOPE, $parts, true ) && ! array_diff( $parts, array( self::SCOPE, 'offline_access' ) ) ? implode( ' ', array_unique( $parts ) ) : false;
	}
	public static function valid_authorization( $row, $p ) {
		return self::active( $row ) && is_array( $p ) && ( $p['client_id'] ?? '' ) === $row['data']['client']
			&& ( $p['redirect_uri'] ?? '' ) === self::REDIRECT && ( $p['resource'] ?? '' ) === self::resource()
			&& ( $p['response_type'] ?? '' ) === 'code' && ( $p['code_challenge_method'] ?? '' ) === 'S256'
			&& self::safe_token( $p['code_challenge'] ?? '' ) && self::scope( $p['scope'] ?? '' )
			&& is_string( $p['state'] ?? null ) && preg_match( '/^[\x21-\x7e]{1,1024}$/D', $p['state'] );
	}
	private static function parameters( $source ) {
		$out = array();
		foreach ( array( 'client_id', 'redirect_uri', 'resource', 'response_type', 'code_challenge_method', 'code_challenge', 'scope', 'state' ) as $key ) {
			if ( isset( $source[ $key ] ) && is_string( $source[ $key ] ) && strlen( $source[ $key ] ) <= 2048 ) { $out[ $key ] = wp_unslash( $source[ $key ] ); }
		}
		$out['scope'] = $out['scope'] ?? self::SCOPE . ' offline_access';
		return $out;
	}
	public static function approve( $p ) {
		$row = self::read();
		if ( ! self::admin() || ! self::transport() || ! self::valid_authorization( $row, $p ) || ! current_user_can( 'edit_user', $row['data']['agent'] ) ) { return false; }
		$code = self::random();
		$data = $row['data'];
		$data['code'] = array( 'hash' => self::hash( $code ), 'challenge' => $p['code_challenge'], 'scope' => self::scope( $p['scope'] ), 'expires' => time() + 180 );
		return self::write( $row, $data ) ? $code : false;
	}
	public static function authorize() {
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( "X-Frame-Options: DENY" );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- OAuth request is validated exactly; consent POST separately verifies nonce bound to params.
		$p = self::parameters( isset( $_POST['consent'] ) ? $_POST : $_GET );
		$row = self::read();
		if ( ! self::transport() || ! self::valid_authorization( $row, $p ) ) { wp_die( esc_html__( 'Invalid OAuth request.', 'itech-content-publisher' ), '', array( 'response' => 400 ) ); }
		$action = admin_url( 'admin-post.php?action=itech_cp_oauth_authorize' );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( add_query_arg( array_map( 'rawurlencode', $p ), $action ) ) );
			exit;
		}
		if ( ! self::admin() || ! current_user_can( 'edit_user', $row['data']['agent'] ) ) { wp_die( esc_html__( 'Only a site administrator can approve this connection.', 'itech-content-publisher' ), '', array( 'response' => 403 ) ); }
		$nonce = 'itech_oauth_consent_' . self::hash( wp_json_encode( $p ) );
		if ( isset( $_POST['consent'] ) ) {
			if ( ! isset( $_POST['_wpnonce'] ) || ! is_string( $_POST['_wpnonce'] ) ) { wp_die( esc_html__( 'Consent requires a nonce.', 'itech-content-publisher' ), '', array( 'response' => 403 ) ); }
			check_admin_referer( $nonce );
			$approve = is_string( $_POST['consent'] ) && 'approve' === sanitize_key( wp_unslash( $_POST['consent'] ) );
			$code = $approve ? self::approve( $p ) : false;
			$args = $code ? array( 'code' => $code ) : array( 'error' => $approve ? 'temporarily_unavailable' : 'access_denied' );
			$args += array( 'state' => $p['state'], 'iss' => self::issuer() );
			// Exact fixed callback, never a user-controlled redirect target.
			wp_redirect( add_query_arg( array_map( 'rawurlencode', $args ), self::REDIRECT ), 303 );
			exit;
		}
		$agent = get_userdata( $row['data']['agent'] );
		echo '<!doctype html><html><head><meta charset="utf-8"><title>iTech OAuth</title></head><body><main><h1>' . esc_html__( 'Connect ChatGPT to this WordPress site', 'itech-content-publisher' ) . '</h1><p>' . esc_html( $agent->user_login ) . ' — ' . esc_html__( 'only tools permitted for this dedicated author; no publishing or administrator access. Approving replaces the previous ChatGPT grant when exchanged.', 'itech-content-publisher' ) . '</p><p>' . esc_html( $p['scope'] ) . '</p><form method="post" action="' . esc_url( $action ) . '">';
		wp_nonce_field( $nonce );
		foreach ( $p as $key => $value ) { echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">'; }
		echo '<button name="consent" value="approve">' . esc_html__( 'Approve connection', 'itech-content-publisher' ) . '</button> <button name="consent" value="deny">' . esc_html__( 'Deny', 'itech-content-publisher' ) . '</button></form></main></body></html>';
		exit;
	}
	private static function client( $row, $p ) {
		return self::active( $row ) && is_array( $p ) && ( $p['client_id'] ?? '' ) === $row['data']['client'];
	}
	public static function token( $request ) {
		$row = self::read();
		$p = $request->get_body_params();
		if ( ! self::transport() || ! self::client( $row, $p ) ) { return self::error( 'invalid_client', 401 ); }
		if ( ( $p['resource'] ?? ( 'refresh_token' === ( $p['grant_type'] ?? '' ) ? self::resource() : '' ) ) !== self::resource() ) { return self::error( 'invalid_target' ); }
		$data = $row['data'];
		$grant = $p['grant_type'] ?? '';
		$refresh_hash = '';
		if ( 'authorization_code' === $grant ) {
			$c = $data['code'] ?? array();
			$verifier = $p['code_verifier'] ?? '';
			if ( ! self::safe_token( $p['code'] ?? '' ) || ! is_string( $verifier ) || ! preg_match( '/^[A-Za-z0-9._~-]{43,128}$/D', $verifier )
				|| self::REDIRECT !== ( $p['redirect_uri'] ?? '' ) || ( $c['expires'] ?? 0 ) <= time()
				|| ! hash_equals( $c['hash'] ?? '', self::hash( $p['code'] ) ) || ! hash_equals( $c['challenge'] ?? '', rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ) ) ) { return self::error( 'invalid_grant' ); }
			unset( $data['code'] );
			$g = array( 'scope' => $c['scope'], 'expires' => time() + 30 * DAY_IN_SECONDS, 'spent' => array() );
		} elseif ( 'refresh_token' === $grant ) {
			$g = $data['grant'] ?? array();
			if ( ! self::safe_token( $p['refresh_token'] ?? '' ) || ( $g['expires'] ?? 0 ) <= time() || empty( $g['refresh'] ) ) { return self::error( 'invalid_grant' ); }
			$hash = self::hash( $p['refresh_token'] );
			$refresh_hash = $hash;
			if ( in_array( $hash, $g['spent'] ?? array(), true ) ) {
				self::revoke_replay( $hash );
				return self::error( 'invalid_grant' );
			}
			if ( ! hash_equals( $g['refresh'], $hash ) || ( isset( $p['scope'] ) && $p['scope'] !== $g['scope'] ) || count( $g['spent'] ) >= 1024 ) { return self::error( 'invalid_grant' ); }
			$g['spent'][] = $hash;
		} else { return self::error( 'unsupported_grant_type' ); }
		$access = self::random();
		$g['access'] = self::hash( $access );
		$g['access_expires'] = min( $g['expires'], time() + 900 );
		$payload = array( 'access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => $g['access_expires'] - time(), 'scope' => $g['scope'] );
		if ( in_array( 'offline_access', explode( ' ', $g['scope'] ), true ) ) {
			$refresh = self::random();
			$g['refresh'] = self::hash( $refresh );
			$payload['refresh_token'] = $refresh;
		}
		$data['grant'] = $g;
		if ( ! self::write( $row, $data ) ) {
			if ( $refresh_hash ) { self::revoke_replay( $refresh_hash ); }
			return self::error( 'invalid_grant' );
		}
		return new WP_REST_Response( $payload, 200, array( 'Cache-Control' => 'no-store', 'Pragma' => 'no-cache' ) );
	}
	private static function revoke_replay( $hash ) {
		for ( $i = 0; $i < 3; $i++ ) {
			$row = self::read();
			$data = $row['data'] ?? array();
			if ( ! in_array( $hash, $data['grant']['spent'] ?? array(), true ) ) { return; }
			unset( $data['grant'] );
			if ( self::write( $row, $data ) ) { return; }
		}
	}
	public static function revoke( $request ) {
		$row = self::read();
		$p = $request->get_body_params();
		if ( ! self::transport() || ! self::client( $row, $p ) ) { return self::error( 'invalid_client', 401 ); }
		$data = $row['data'];
		$g = $data['grant'] ?? array();
		if ( self::safe_token( $p['token'] ?? '' ) && in_array( self::hash( $p['token'] ), array( $g['access'] ?? '', $g['refresh'] ?? '' ), true ) ) {
			unset( $data['grant'] );
			if ( ! self::write( $row, $data ) ) { return self::error( 'temporarily_unavailable', 503 ); }
		}
		return new WP_REST_Response( null, 200, array( 'Cache-Control' => 'no-store' ) );
	}
	public static function resolve( $token ) {
		$row = self::read();
		$g = $row['data']['grant'] ?? array();
		return self::transport() && self::active( $row ) && self::safe_token( $token ) && ( $g['access_expires'] ?? 0 ) > time()
			&& hash_equals( $g['access'] ?? '', self::hash( $token ) ) && self::scope( $g['scope'] ?? '' ) ? (int) $row['data']['agent'] : 0;
	}
	public static function authenticate( $result ) {
		global $wp;
		$route = $wp->query_vars['rest_route'] ?? '';
		if ( self::ROUTE !== rtrim( $route, '/' ) ) { return $result; }
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate exact bearer grammar, do not transform a credential.
		$header = isset( $_SERVER['HTTP_AUTHORIZATION'] ) && is_string( $_SERVER['HTTP_AUTHORIZATION'] ) ? wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) : '';
		$id = preg_match( '/^Bearer ([A-Za-z0-9_-]{43})$/iD', $header, $m ) ? self::resolve( $m[1] ) : 0;
		if ( ! $id ) {
			if ( self::enabled() && ! headers_sent() ) {
				header( 'WWW-Authenticate: Bearer resource_metadata="' . esc_url_raw( self::resource_metadata_url() ) . '", scope="' . self::SCOPE . '"' );
				nocache_headers();
			}
			return new WP_Error( 'itech_oauth_required', __( 'OAuth access required.', 'itech-content-publisher' ), array( 'status' => 401 ) ); }
		if ( is_wp_error( $result ) ) { return $result; }
		wp_set_current_user( $id );
		return ITech_CP_Publisher::allowed() ? true : new WP_Error( 'itech_oauth_denied', __( 'OAuth access denied.', 'itech-content-publisher' ), array( 'status' => 403 ) );
	}
	public static function challenge( $response, $server, $request ) {
		if ( self::ROUTE === rtrim( $request->get_route(), '/' ) && 401 === $response->get_status() && self::enabled() ) {
			$response->header( 'WWW-Authenticate', 'Bearer resource_metadata="' . esc_url_raw( self::resource_metadata_url() ) . '", scope="' . self::SCOPE . '"' );
			$response->header( 'Cache-Control', 'no-store' );
		}
		return $response;
	}
	public static function panel( $users ) {
		if ( ! self::admin() ) { return; }
		echo '<h2>' . esc_html__( 'Direct ChatGPT connection (OAuth 2.1 profile)', 'itech-content-publisher' ) . '</h2><p>' . esc_html__( 'Local authorization server. Enable once, then add this MCP address in ChatGPT and approve the connection as a site administrator. No external OAuth provider.', 'itech-content-publisher' ) . '</p>';
		$row = self::read();
		$grant = $row['data']['grant'] ?? array();
		if ( self::enabled() ) { echo '<p>' . esc_html( ( $grant['access_expires'] ?? 0 ) > time() ? __( 'Access token active (local status)', 'itech-content-publisher' ) : __( 'Awaiting authorization or access token expired', 'itech-content-publisher' ) ) . '</p>'; }
		echo '<p><strong>' . esc_html( self::enabled() ? __( 'OAuth enabled', 'itech-content-publisher' ) : __( 'OAuth disabled', 'itech-content-publisher' ) ) . '</strong></p><p><code>' . esc_html( self::resource() ) . '</code></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="itech_cp_oauth_configure">';
		wp_nonce_field( 'itech_cp_oauth_configure' );
		echo '<label>' . esc_html__( 'Dedicated author', 'itech-content-publisher' ) . ' <select name="agent">';
		foreach ( $users as $user ) { if ( ITech_CP_Setup::eligible( $user ) ) { echo '<option value="' . esc_attr( $user->ID ) . '">' . esc_html( $user->user_login ) . '</option>'; } }
		if ( ! username_exists( ITech_CP_Setup::LOGIN ) ) { echo '<option value="0">' . esc_html__( 'Create new dedicated author', 'itech-content-publisher' ) . '</option>'; }
		echo '</select></label> ';
		echo '<label><input type="checkbox" name="editorial_preset" value="1"> ' . esc_html__( 'Also apply editorial permissions preset (replaces existing tool grants)', 'itech-content-publisher' ) . '</label> ';
		submit_button( __( 'Enable / reset ChatGPT connection', 'itech-content-publisher' ), 'primary', 'enable', false );
		submit_button( __( 'Disable and revoke', 'itech-content-publisher' ), 'secondary', 'disable', false );
		echo '</form><p>' . esc_html__( 'Reset invalidates all existing local OAuth credentials. Choose an existing author or create one automatically. Root site URL, pretty permalinks and HTTPS are required.', 'itech-content-publisher' ) . '</p>';
	}
	public static function handle_configure() {
		if ( ! self::admin() || ! isset( $_POST['_wpnonce'] ) ) { wp_die( esc_html__( 'Not permitted.', 'itech-content-publisher' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'itech_cp_oauth_configure' );
		$agent = isset( $_POST['agent'] ) && is_scalar( $_POST['agent'] ) ? absint( $_POST['agent'] ) : 0;
		$ok = isset( $_POST['disable'] ) ? self::disable() : self::configure( $agent );
		if ( $ok && ! isset( $_POST['disable'] ) && isset( $_POST['editorial_preset'] ) ) {
			$row = self::read();
			if ( self::active( $row ) ) { update_user_meta( $row['data']['agent'], '_itech_cp_permissions', ITech_CP_Editorial::PRESET ); }
		}
		if ( $ok ) { ITech_CP_Studio::audit( array( 'user' => get_current_user_id(), 'tool' => 'oauth-configure', 'status' => isset( $_POST['disable'] ) ? 'revoked' : 'ok' ) ); }
		if ( ! $ok ) { wp_die( esc_html__( 'Configuration failed. Verify HTTPS, pretty permalinks, account role and database permissions.', 'itech-content-publisher' ), '', array( 'response' => 400, 'back_link' => true ) ); }
		wp_safe_redirect( admin_url( 'tools.php?page=itech-cp-studio' ) );
		exit;
	}
}
