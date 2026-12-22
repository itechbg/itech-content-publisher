<?php
if ( ! defined( 'ABSPATH' ) ) { require '/wordpress/wp-load.php'; }
require_once ABSPATH . 'wp-admin/includes/plugin.php';
function icp_expect( $condition, $label ) {
	if ( ! $condition ) {
		throw new RuntimeException( 'FAIL: ' . $label );
	}
	echo "PASS: $label\n";
}
function icp_run( $name, $input ) {
	return wp_get_ability( 'itech-content/' . $name )->execute( $input );
}
function icp_rest( $name, $input ) {
	$r = new WP_REST_Request( 'POST', '/wp-abilities/v1/itech-content/' . $name . '/run' );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_body( wp_json_encode( array( 'input' => $input ) ) );
	return rest_do_request( $r );
}
icp_expect( is_plugin_active( 'itech-content-publisher/itech-content-publisher.php' ), 'plugin activation' );
icp_expect( (bool) wp_get_ability( 'itech-content/save-draft' ), 'ability registration' );
$a = wp_insert_user( array( 'user_login' => 'icp-agent', 'user_pass' => wp_generate_password(), 'role' => 'itech_cp_author' ) );
$b = wp_insert_user( array( 'user_login' => 'icp-other', 'user_pass' => wp_generate_password(), 'role' => 'itech_cp_author' ) );
$c = wp_insert_user( array( 'user_login' => 'icp-reader', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
icp_expect( is_int( $a ) && is_int( $b ) && is_int( $c ), 'test users' );
$input = array( 'title' => 'Техническо ръководство', 'slug' => 'icp-test', 'content' => '<p>Тест <strong>WordPress</strong></p><script>alert(1)</script>', 'seo_title' => 'SEO заглавие', 'seo_description' => 'Описание' );
wp_set_current_user( 0 );
icp_expect( is_wp_error( icp_run( 'save-draft', $input ) ), 'anonymous ability denied' );
icp_expect( icp_rest( 'save-draft', $input )->get_status() >= 400, 'anonymous REST denied' );
wp_set_current_user( $c );
icp_expect( is_wp_error( icp_run( 'save-draft', $input ) ), 'subscriber denied' );
wp_set_current_user( $a );
icp_expect( current_user_can( 'edit_posts' ) && ! current_user_can( 'publish_posts' ) && ! current_user_can( 'edit_others_posts' ) && ! current_user_can( 'manage_options' ), 'least privilege role' );
$created = icp_rest( 'save-draft', $input );
icp_expect( 200 === $created->get_status(), 'REST create draft: ' . wp_json_encode( $created->get_data() ) );
$id = $created->get_data()['id'];
icp_expect( 'draft' === get_post_status( $id ) && (int) get_post( $id )->post_author === $a, 'draft status and author' );
icp_expect( false === strpos( get_post( $id )->post_content, '<script' ) && false !== strpos( get_post( $id )->post_content, '<strong>' ), 'HTML filtering and formatting' );
icp_expect( 'SEO заглавие' === get_post_meta( $id, '_itech_cp_seo_title', true ), 'Bulgarian SEO suggestion' );
icp_expect( is_wp_error( icp_run( 'save-draft', $input ) ), 'duplicate slug rejected' );
$input['id'] = $id;
$input['content'] = '<p>Обновена статия</p>';
icp_expect( ! is_wp_error( icp_run( 'save-draft', $input ) ) && '<p>Обновена статия</p>' === get_post( $id )->post_content, 'own draft update' );
wp_set_current_user( $b );
icp_expect( is_wp_error( icp_run( 'save-draft', $input ) ), 'foreign draft edit denied' );
icp_expect( is_wp_error( icp_run( 'submit-review', array( 'id' => $id ) ) ), 'foreign draft submission denied' );
wp_set_current_user( $a );
$bad = $input;
$bad['status'] = 'publish';
icp_expect( is_wp_error( icp_run( 'save-draft', $bad ) ), 'unknown publish parameter rejected' );
$core = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
$core->set_param( 'status', 'publish' );
icp_expect( rest_do_request( $core )->get_status() >= 400 && 'draft' === get_post_status( $id ), 'native REST publishing denied' );
$review = icp_rest( 'submit-review', array( 'id' => $id ) );
icp_expect( 200 === $review->get_status() && 'pending' === get_post_status( $id ), 'submit for review' );
icp_expect( is_wp_error( icp_run( 'save-draft', $input ) ), 'pending draft edit through custom ability denied' );
icp_expect( ! current_user_can( 'edit_post', $id ), 'pending draft locked through WordPress permissions' );
icp_expect( is_wp_error( ITech_CP_SEO::apply( $id, ITech_CP_SEO::fingerprint( $id ) ) ), 'agent cannot apply SEO' );
wp_set_current_user( 1 );
icp_expect( ITech_CP_SEO::can_review( $id ), 'editor may review SEO' );
$providers = ITech_CP_SEO::providers();
if ( $providers ) {
	icp_expect( is_wp_error( ITech_CP_SEO::apply( $id, str_repeat( '0', 64 ) ) ), 'stale review rejected' );
	$applied = ITech_CP_SEO::apply( $id, ITech_CP_SEO::fingerprint( $id ) );
	icp_expect( true === $applied, 'SEO provider application: ' . ( is_wp_error( $applied ) ? $applied->get_error_message() : '' ) );
	icp_expect( get_post_meta( $id, '_itech_cp_seo_review', true )['provider'] === $providers[0], 'SEO provider audited' );
} else {
	icp_expect( is_wp_error( ITech_CP_SEO::apply( $id, ITech_CP_SEO::fingerprint( $id ) ) ), 'no provider fails safely' );
}
icp_expect( ! is_wp_error( wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true ) ) && 'publish' === get_post_status( $id ), 'editor approval publishes' );
wp_set_current_user( $a );
icp_expect( is_wp_error( icp_run( 'save-draft', $input ) ), 'published article edit denied' );
$found = icp_run( 'search-public', array( 'query' => 'Техническо' ) );
icp_expect( is_array( $found ) && in_array( $id, array_column( $found, 'id' ), true ), 'public article search' );
echo 'ALL SCENARIOS PASSED on WP ' . get_bloginfo( 'version' ) . ' PHP ' . PHP_VERSION . "\n";
if ( is_dir( '/testresults' ) ) { file_put_contents( '/testresults/success.txt', 'PASS' ); }
