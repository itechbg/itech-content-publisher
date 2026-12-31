<?php
/** Disposable integration tests; do not run on production. */
wp_set_current_user( get_user_by( 'login', 'admin' )->ID );
$agent = get_user_by( 'login', 'icp-agent' )->ID;
$expect = static function ( $ok, $label ) { if ( ! $ok ) { throw new RuntimeException( 'FAIL: ' . $label ); } echo "PASS: $label\n"; };
$req = static function ( $params, $json = false ) {
	$r = new WP_REST_Request( 'POST' );
	if ( $json ) { $r->set_header( 'Content-Type', 'application/json' ); $r->set_body( wp_json_encode( $params ) ); }
	else { $r->set_body_params( $params ); }
	return $r;
};
$created = get_user_by( 'login', ITech_CP_Setup::LOGIN );
if ( $created ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $created->ID ); }
$expect( ITech_CP_OAuth::configure( 0 ), 'one-click fresh dedicated user and OAuth setup' );
$created = get_user_by( 'login', ITech_CP_Setup::LOGIN );
$expect( ITech_CP_Setup::eligible( $created ) && empty( WP_Application_Passwords::get_user_application_passwords( $created->ID ) ), 'OAuth setup creates least privilege user without issuing application password' );
$expect( ITech_CP_OAuth::configure( $agent ), 'enable local OAuth' );
$row = ITech_CP_OAuth::read();
$client = $row['data']['client'];
$resource = ITech_CP_OAuth::resource();
$reg = ITech_CP_OAuth::register( $req( array( 'redirect_uris' => array( ITech_CP_OAuth::REDIRECT ), 'token_endpoint_auth_method' => 'none' ), true ) );
$expect( 201 === $reg->get_status() && $client === $reg->get_data()['client_id'], 'restricted public client registration' );
$expect( 400 === ITech_CP_OAuth::register( $req( array( 'redirect_uris' => array( 'https://evil.example/redirect' ) ), true ) )->get_status(), 'foreign redirect rejected' );
$verifier = str_repeat( 'a', 43 );
$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
$p = array( 'client_id' => $client, 'resource' => $resource, 'redirect_uri' => ITech_CP_OAuth::REDIRECT, 'response_type' => 'code', 'code_challenge_method' => 'S256', 'code_challenge' => $challenge, 'state' => 'test-state', 'scope' => 'itech.content offline_access' );
$expect( ITech_CP_OAuth::valid_authorization( $row, $p ), 'valid consent request' );

// Render the presentation in a real WP context without changing token state.
$agent_user = get_userdata( $agent );
$action = admin_url( 'admin-post.php?action=itech_cp_oauth_authorize' );
$nonce = 'itech_oauth_consent_' . hash( 'sha256', wp_json_encode( $p ) );
$grants = array( 'search-public', 'save-draft' );
$original_agent = $agent;
$agent = $agent_user;
ob_start();
require dirname( __DIR__ ) . '/includes/oauth-consent.php';
$html = ob_get_clean();
$agent = $original_agent;
$doc = new DOMDocument();
$doc->loadHTML( $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET );
$xpath = new DOMXPath( $doc );
$expect( 1 === $xpath->query( '//form[@method="post"]' )->length && $action === $xpath->query( '//form' )->item( 0 )->getAttribute( 'action' ), 'consent renders one local POST form' );
foreach ( $p as $key => $value ) {
    $field = $xpath->query( '//input[@type="hidden"][@name="' . $key . '"]' );
    $expect( 1 === $field->length && $value === $field->item( 0 )->getAttribute( 'value' ), 'consent preserves OAuth parameter ' . $key );
}
$expect( (bool) wp_verify_nonce( $xpath->query( '//input[@name="_wpnonce"]' )->item( 0 )->getAttribute( 'value' ), $nonce ), 'consent nonce bound to original request' );
$expect( 2 === $xpath->query( '//button[@name="consent"]' )->length && 1 === $xpath->query( '//button[@value="approve"]' )->length && 1 === $xpath->query( '//button[@value="deny"]' )->length, 'consent has explicit approve and deny' );
$expect( 0 === $xpath->query( '//script|//iframe|//link|//img' )->length, 'consent has no scripts or remote asset elements' );
$expect( $row === ITech_CP_OAuth::read(), 'rendering consent does not change OAuth storage' );

$expect( ! ITech_CP_OAuth::valid_authorization( $row, array_replace( $p, array( 'code_challenge_method' => 'plain' ) ) ), 'plain PKCE refused' );
$expect( ! ITech_CP_OAuth::valid_authorization( $row, array_replace( $p, array( 'scope' => 'itech.content admin' ) ) ), 'scope escalation refused' );
$expect( ! ITech_CP_OAuth::valid_authorization( $row, array_replace( $p, array( 'resource' => 'https://evil.example' ) ) ), 'wrong audience refused' );
wp_set_current_user( $agent );
$expect( false === ITech_CP_OAuth::approve( $p ), 'agent cannot consent' );
wp_set_current_user( get_user_by( 'login', 'admin' )->ID );
$code = ITech_CP_OAuth::approve( $p );
$expect( is_string( $code ) && strlen( $code ) === 43, 'admin consent issues code' );
$t = array( 'client_id' => $client, 'resource' => $resource, 'redirect_uri' => ITech_CP_OAuth::REDIRECT, 'grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier );
$expect( 400 === ITech_CP_OAuth::token( $req( array_replace( $t, array( 'code_verifier' => str_repeat( 'b', 43 ) ) ) ) )->get_status(), 'wrong verifier refused' );
$r = ITech_CP_OAuth::token( $req( $t ) );
$expect( 200 === $r->get_status(), 'valid token exchange' );
$tokens = $r->get_data();
$expect( $agent === ITech_CP_OAuth::resolve( $tokens['access_token'] ) && 0 === ITech_CP_OAuth::resolve( $tokens['refresh_token'] ), 'token types and role bound' );
$expect( 400 === ITech_CP_OAuth::token( $req( $t ) )->get_status(), 'code cannot be reused' );
$refresh = array( 'client_id' => $client, 'resource' => $resource, 'grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'] );
$r = ITech_CP_OAuth::token( $req( $refresh ) );
$expect( 200 === $r->get_status(), 'refresh rotation' );
$rotated = $r->get_data();
$expect( 0 === ITech_CP_OAuth::resolve( $tokens['access_token'] ) && $agent === ITech_CP_OAuth::resolve( $rotated['access_token'] ), 'old access invalidated' );
$expect( 400 === ITech_CP_OAuth::token( $req( $refresh ) )->get_status() && 0 === ITech_CP_OAuth::resolve( $rotated['access_token'] ), 'refresh replay revokes grant' );
$code = ITech_CP_OAuth::approve( $p );
$t['code'] = $code;
$r = ITech_CP_OAuth::token( $req( $t ) );
$latest = $r->get_data();
$expect( 200 === $r->get_status() && 200 === ITech_CP_OAuth::revoke( $req( array( 'client_id' => $client, 'token' => $latest['refresh_token'] ) ) )->get_status() && 0 === ITech_CP_OAuth::resolve( $latest['access_token'] ), 'revocation endpoint' );
// Save one fresh access token into the shell via a separate fixture for real HTTP testing.
$expect( ITech_CP_OAuth::disable() && ! ITech_CP_OAuth::enabled(), 'administrator disable' );
