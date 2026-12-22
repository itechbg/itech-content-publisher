<?php
wp_set_current_user( get_user_by( 'login', 'admin' )->ID );
if ( ! ITech_CP_OAuth::configure( get_user_by( 'login', 'icp-agent' )->ID ) ) { throw new RuntimeException( 'Fixture enable failed' ); }
$client = ITech_CP_OAuth::read()['data']['client'];
$verifier = str_repeat( 'z', 43 );
$p = array( 'client_id' => $client, 'resource' => ITech_CP_OAuth::resource(), 'redirect_uri' => ITech_CP_OAuth::REDIRECT, 'response_type' => 'code', 'code_challenge_method' => 'S256', 'code_challenge' => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ), 'state' => 'fixture', 'scope' => 'itech.content offline_access' );
$r = new WP_REST_Request( 'POST' );
$r->set_body_params( array( 'client_id' => $client, 'resource' => $p['resource'], 'redirect_uri' => $p['redirect_uri'], 'grant_type' => 'authorization_code', 'code' => ITech_CP_OAuth::approve( $p ), 'code_verifier' => $verifier ) );
$response = ITech_CP_OAuth::token( $r );
if ( 200 !== $response->get_status() ) { throw new RuntimeException( 'Fixture token failed' ); }
echo $response->get_data()['access_token'];
