<?php
/** Optional, fail-closed external OAuth resource server and read-only Google reports. */
defined( 'ABSPATH' ) || exit;

final class ITech_CP_Connections {
	private static function constant( $name ) {
		return defined( $name ) ? constant( $name ) : '';
	}
	public static function oauth_configured() {
		foreach ( array( 'ITECH_CP_OAUTH_ISSUER', 'ITECH_CP_OAUTH_INTROSPECTION', 'ITECH_CP_OAUTH_CLIENT_ID', 'ITECH_CP_OAUTH_CLIENT_SECRET', 'ITECH_CP_OAUTH_SUBJECT', 'ITECH_CP_OAUTH_USER_ID', 'ITECH_CP_OAUTH_AUDIENCE' ) as $key ) {
			if ( ! self::constant( $key ) ) { return false; }
		}
		return true;
	}
	public static function validate_claims( $claims, $issuer, $audience, $subject, $now ) {
		return is_array( $claims ) && true === ( $claims['active'] ?? false )
			&& is_string( $claims['iss'] ?? null ) && hash_equals( $issuer, $claims['iss'] )
			&& is_string( $claims['sub'] ?? null ) && hash_equals( $subject, $claims['sub'] )
			&& in_array( $audience, (array) ( $claims['aud'] ?? array() ), true )
			&& is_int( $claims['exp'] ?? null ) && $claims['exp'] > $now
			&& ( ! isset( $claims['nbf'] ) || ( is_int( $claims['nbf'] ) && $claims['nbf'] <= $now ) )
			&& is_string( $claims['scope'] ?? null ) && in_array( 'itech.content', explode( ' ', $claims['scope'] ), true );
	}
	private static function header() {
		// OAuth credentials are used only for authentication, never persisted or logged.
		return isset( $_SERVER['HTTP_AUTHORIZATION'] ) && is_string( $_SERVER['HTTP_AUTHORIZATION'] ) ? wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate exact bearer grammar below; sanitizing secrets could change them.
	}
	private static function scoped_request() {
		// Resolve the route as WordPress sees it, not by substring-matching arbitrary URLs.
		global $wp;
		$route = isset( $wp->query_vars['rest_route'] ) && is_string( $wp->query_vars['rest_route'] ) ? $wp->query_vars['rest_route'] : '';
		return 0 === strpos( $route, '/itech-content/v1/' ) || '/mcp/mcp-adapter-default-server' === rtrim( $route, '/' );
	}
	public static function authenticate( $result ) {
		$header = self::header();
		if ( ! self::oauth_configured() || ! self::scoped_request() || 0 !== stripos( $header, 'Bearer ' ) ) {
			return $result;
		}
		$denied = new WP_Error( 'itech_cp_oauth_denied', __( 'OAuth access denied.', 'itech-content-publisher' ), array( 'status' => 401 ) );
		if ( is_wp_error( $result ) || ! is_ssl() || ! preg_match( '/^Bearer ([A-Za-z0-9._~+\/-]{1,4096}=*)$/iD', $header, $match ) ) { return $denied; }
		$url = self::constant( 'ITECH_CP_OAUTH_INTROSPECTION' );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || 'https' !== wp_parse_url( self::constant( 'ITECH_CP_OAUTH_ISSUER' ), PHP_URL_SCHEME ) ) { return $denied; }
		// No redirects. Trusted external AS configured by the operator in wp-config.php.
		$response = wp_safe_remote_post( $url, array( 'timeout' => 5, 'redirection' => 0, 'limit_response_size' => 16384, 'sslverify' => true,
			'headers' => array( 'Authorization' => 'Basic ' . base64_encode( urlencode( self::constant( 'ITECH_CP_OAUTH_CLIENT_ID' ) ) . ':' . urlencode( self::constant( 'ITECH_CP_OAUTH_CLIENT_SECRET' ) ) ) ),
			'body' => array( 'token' => $match[1], 'token_type_hint' => 'access_token' ) ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { return $denied; }
		$claims = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! self::validate_claims( $claims, self::constant( 'ITECH_CP_OAUTH_ISSUER' ), self::constant( 'ITECH_CP_OAUTH_AUDIENCE' ), self::constant( 'ITECH_CP_OAUTH_SUBJECT' ), time() ) ) { return $denied; }
		$user = get_userdata( absint( self::constant( 'ITECH_CP_OAUTH_USER_ID' ) ) );
		if ( ! $user || array( ITech_CP_Publisher::ROLE ) !== array_values( $user->roles ) ) { return $denied; }
		wp_set_current_user( $user->ID );
		return ITech_CP_Publisher::allowed() ? true : $denied;
	}
	public static function metadata_route() {
		register_rest_route( 'itech-content/v1', '/oauth-resource', array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => static function () {
			if ( ! self::oauth_configured() ) { return ITech_CP_Studio::error( __( 'OAuth is not configured.', 'itech-content-publisher' ), 404 ); }
			return array( 'resource' => self::constant( 'ITECH_CP_OAUTH_AUDIENCE' ), 'authorization_servers' => array( self::constant( 'ITECH_CP_OAUTH_ISSUER' ) ), 'scopes_supported' => array( 'itech.content' ), 'bearer_methods_supported' => array( 'header' ) );
		} ) );
	}
	public static function challenge( $response, $server, $request ) {
		if ( self::oauth_configured() && $response instanceof WP_REST_Response && 401 === $response->get_status() && ( 0 === strpos( $request->get_route(), '/itech-content/v1/' ) || '/mcp/mcp-adapter-default-server' === rtrim( $request->get_route(), '/' ) ) ) {
			$response->header( 'WWW-Authenticate', 'Bearer resource_metadata="' . esc_url_raw( rest_url( 'itech-content/v1/oauth-resource' ) ) . '"' );
		}
		return $response;
	}
	private static function google_token( $kind ) {
		$token = self::constant( 'ITECH_CP_GOOGLE_ACCESS_TOKEN' );
		if ( $token ) { return $token; }
		$prefix = 'gsc' === $kind ? 'ITECH_CP_GSC_' : 'ITECH_CP_GA4_';
		$refresh = self::constant( $prefix . 'REFRESH_TOKEN' );
		$client = self::constant( 'ITECH_CP_GOOGLE_CLIENT_ID' );
		$secret = self::constant( 'ITECH_CP_GOOGLE_CLIENT_SECRET' );
		if ( ! is_string( $refresh ) || ! $refresh || ! is_string( $client ) || ! $client || ! is_string( $secret ) || ! $secret ) { return ''; }
		$scope = 'gsc' === $kind ? 'https://www.googleapis.com/auth/webmasters.readonly' : 'https://www.googleapis.com/auth/analytics.readonly';
		// Fixed Google endpoint. No secret caching or logging, no redirects.
		$response = wp_safe_remote_post( 'https://oauth2.googleapis.com/token', array( 'timeout' => 10, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 16384, 'body' => array( 'client_id' => $client, 'client_secret' => $secret, 'refresh_token' => $refresh, 'grant_type' => 'refresh_token' ) ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { return ''; }
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		// Require exactly the intended read-only scope when Google reports scopes.
		if ( ! is_array( $data ) || 'bearer' !== strtolower( $data['token_type'] ?? '' ) || ( isset( $data['scope'] ) && $scope !== trim( $data['scope'] ) ) ) { return ''; }
		return $data['access_token'] ?? '';
	}
	public static function google( $kind ) {
		$token = self::google_token( $kind );
		$property = self::constant( 'gsc' === $kind ? 'ITECH_CP_GSC_PROPERTY' : 'ITECH_CP_GA4_PROPERTY' );
		if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9._~+\/-]{1,4096}=*$/D', $token ) || ! is_string( $property ) || ! $property ) {
			return ITech_CP_Studio::error( __( 'Google read-only access is not configured.', 'itech-content-publisher' ), 503 );
		}
		if ( 'gsc' === $kind ) {
			$url = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $property ) . '/searchAnalytics/query';
			$body = array( 'startDate' => gmdate( 'Y-m-d', time() - 31 * DAY_IN_SECONDS ), 'endDate' => gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ), 'dimensions' => array( 'query', 'page' ), 'rowLimit' => 25 );
		} elseif ( 'ga4' === $kind && preg_match( '/^[0-9]{1,20}$/D', $property ) ) {
			$url = 'https://analyticsdata.googleapis.com/v1beta/properties/' . $property . ':runReport';
			$body = array( 'dateRanges' => array( array( 'startDate' => '30daysAgo', 'endDate' => 'yesterday' ) ), 'dimensions' => array( array( 'name' => 'pagePath' ) ), 'metrics' => array( array( 'name' => 'screenPageViews' ), array( 'name' => 'activeUsers' ) ), 'limit' => 25 );
		} else { return ITech_CP_Studio::error( __( 'Invalid Google property.', 'itech-content-publisher' ) ); }
		$response = wp_safe_remote_post( $url, array( 'timeout' => 10, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 131072, 'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $body ) ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { return ITech_CP_Studio::error( __( 'Google report unavailable; verify token, scopes and property.', 'itech-content-publisher' ), 502 ); }
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ( isset( $data['rows'] ) && ! is_array( $data['rows'] ) ) ) { return ITech_CP_Studio::error( __( 'Invalid report response.', 'itech-content-publisher' ), 502 ); }
		return array( 'source' => $kind, 'rows' => array_slice( $data['rows'] ?? array(), 0, 25 ) );
	}
}
