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
	$r = new WP_REST_Request( 'POST', '/itech-content/v1/' . $name );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_body( wp_json_encode( array( 'input' => $input ) ) );
	return rest_do_request( $r );
}
icp_expect( is_plugin_active( 'itech-content-publisher/itech-content-publisher.php' ), 'plugin activation' );
icp_expect( (bool) wp_get_ability( 'itech-content/save-draft' ), 'ability registration' );
icp_expect( false !== strpos( get_option( 'itech_cp_brand', '' ), 'Tests' ), 'activation generates brand profile' );
$public_brand = wp_insert_post( array( 'post_title' => 'Public brand sample', 'post_status' => 'publish', 'post_content' => 'Public sample' ) );
$private_brand = wp_insert_post( array( 'post_title' => 'Private brand secret', 'post_status' => 'private', 'post_content' => 'Private sample' ) );
$protected_brand = wp_insert_post( array( 'post_title' => 'Protected brand secret', 'post_status' => 'publish', 'post_password' => 'test-only', 'post_content' => 'Protected sample' ) );
$original_brand = get_option( 'itech_cp_brand' );
$preview_brand = ITech_CP_Studio::generate_brand();
icp_expect( false !== strpos( $preview_brand, 'Public brand sample' ) && false === strpos( $preview_brand, 'Private brand secret' ) && false === strpos( $preview_brand, 'Protected brand secret' ), 'brand preview only uses public titles' );
icp_expect( $original_brand === get_option( 'itech_cp_brand' ), 'preview does not overwrite saved brand' );
update_option( 'itech_cp_brand', 'Manually edited profile' );
ITech_CP_Studio::initialize_brand();
icp_expect( 'Manually edited profile' === get_option( 'itech_cp_brand' ), 'upgrade preserves edited brand' );
update_option( 'itech_cp_brand', '' );
ITech_CP_Studio::initialize_brand();
icp_expect( '' === get_option( 'itech_cp_brand' ), 'intentionally cleared profile remains empty' );
delete_option( 'itech_cp_brand_initialized' );
ITech_CP_Studio::initialize_brand();
icp_expect( '' !== get_option( 'itech_cp_brand' ), 'existing blank legacy profile migrates once' );
foreach ( array( $public_brand, $private_brand, $protected_brand ) as $brand_post ) { wp_delete_post( $brand_post, true ); }

$a = wp_insert_user( array( 'user_login' => 'icp-agent', 'user_pass' => wp_generate_password(), 'role' => 'itech_cp_author' ) );
$b = wp_insert_user( array( 'user_login' => 'icp-other', 'user_pass' => wp_generate_password(), 'role' => 'itech_cp_author' ) );
$c = wp_insert_user( array( 'user_login' => 'icp-reader', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
icp_expect( is_int( $a ) && is_int( $b ) && is_int( $c ), 'test users' );
// Connection provisioning: mocked mail delivery, real WordPress account and hashes.
$admin_id = get_user_by( 'login', 'admin' )->ID;
wp_set_current_user( $c );
icp_expect( is_wp_error( ITech_CP_Setup::provision() ), 'subscriber cannot provision' );
wp_set_current_user( $admin_id );
add_filter( 'wp_is_application_passwords_available', '__return_true' );
$setup_mail = array();
$mail_capture = static function ( $pre, $mail ) use ( &$setup_mail ) { $setup_mail[] = $mail; return true; };
add_filter( 'pre_wp_mail', $mail_capture, 10, 2 );
icp_expect( is_wp_error( ITech_CP_Setup::provision( $admin_id ) ), 'administrator cannot become connected author' );
$connection = ITech_CP_Setup::provision();
icp_expect( ! is_wp_error( $connection ) && $connection['mail_sent'], 'one-click user and credential' );
$agent_id = $connection['user_id'];
$agent = get_userdata( $agent_id );
icp_expect( ITech_CP_Setup::eligible( $agent ) && ! user_can( $agent, 'publish_posts' ) && wp_check_password( $connection['login_password'], $agent->user_pass ), 'random login password and limited role' );
$items = WP_Application_Passwords::get_user_application_passwords( $agent_id );
icp_expect( 1 === count( $items ) && WP_Application_Passwords::check_password( str_replace( ' ', '', $connection['application_password'] ), $items[0]['password'] ), 'native hashed application password' );
icp_expect( get_option( 'admin_email' ) === $setup_mail[0]['to'] && false !== strpos( $setup_mail[0]['message'], $connection['mcp_url'] ) && false === strpos( $setup_mail[0]['message'], $connection['application_password'] ) && false === strpos( $setup_mail[0]['message'], $connection['login_password'] ), 'safe admin email default' );
icp_expect( is_wp_error( ITech_CP_Setup::provision() ), 'duplicate account refused' );
$second = ITech_CP_Setup::provision( $agent_id, true );
icp_expect( ! is_wp_error( $second ) && '' === $second['login_password'] && false === strpos( $setup_mail[1]['message'], $second['application_password'] ) && $agent->user_pass === get_userdata( $agent_id )->user_pass, 'secrets never mailed even with legacy opt-in; login unchanged' );
$https_home = static function () { return 'https://example.com'; };
$https_rest = static function () { return 'https://example.com/wp-json/mcp/mcp-adapter-default-server'; };
$probe_seen = false;
$probe_mock = static function ( $pre, $args, $url ) use ( &$probe_seen, $second ) {
	$probe_seen = 'https://example.com/wp-json/mcp/mcp-adapter-default-server' === $url
		&& 0 === $args['redirection'] && true === $args['sslverify']
		&& 'Basic ' . base64_encode( $second['username'] . ':' . $second['application_password'] ) === $args['headers']['Authorization'];
	return array( 'headers' => array(), 'body' => '{"jsonrpc":"2.0","id":1,"result":{"protocolVersion":"2025-11-25"}}', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
};
add_filter( 'home_url', $https_home );
add_filter( 'rest_url', $https_rest );
add_filter( 'pre_http_request', $probe_mock, 10, 3 );
icp_expect( false !== strpos( ITech_CP_Setup::test_connection( $second['username'], $second['application_password'] ), 'succeeded' ) && $probe_seen, 'same-origin MCP probe verified with mocked response' );
$foreign_rest = static function () { return 'https://other.example.com/wp-json/mcp/mcp-adapter-default-server'; };
add_filter( 'rest_url', $foreign_rest, 20 );
$probe_seen = false;
icp_expect( false !== strpos( ITech_CP_Setup::test_connection( $second['username'], $second['application_password'] ), 'skipped' ) && ! $probe_seen, 'cross-origin probe blocked' );
remove_filter( 'rest_url', $foreign_rest, 20 );
remove_filter( 'pre_http_request', $probe_mock, 10 );
remove_filter( 'rest_url', $https_rest );
remove_filter( 'home_url', $https_home );
wp_set_current_user( $c );
icp_expect( is_wp_error( ITech_CP_Setup::revoke( $agent_id, $items[0]['uuid'] ) ), 'subscriber cannot revoke' );
wp_set_current_user( $admin_id );
icp_expect( true === ITech_CP_Setup::revoke( $agent_id, $items[0]['uuid'] ) && 1 === count( WP_Application_Passwords::get_user_application_passwords( $agent_id ) ), 'revoke only selected credential' );
remove_filter( 'pre_wp_mail', $mail_capture, 10 );
remove_filter( 'wp_is_application_passwords_available', '__return_true' );
$input = array( 'title' => 'Техническо ръководство', 'slug' => 'icp-test', 'content' => '<p>Тест <strong>WordPress</strong></p><script>alert(1)</script>', 'seo_title' => 'SEO заглавие', 'seo_description' => 'Описание', 'focus_keyword' => 'WordPress', 'og_title' => 'Editorial sharing title', 'og_description' => 'Editorial sharing description', 'twitter_title' => 'Editorial X title', 'twitter_description' => 'Editorial X description' );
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
icp_expect( is_wp_error( ITech_CP_SEO::approve_and_publish( $id, ITech_CP_SEO::fingerprint( $id ) ) ) && 'pending' === get_post_status( $id ), 'agent cannot approve and publish' );
wp_set_current_user( 1 );
icp_expect( ITech_CP_SEO::can_review( $id ), 'editor may review SEO' );
$providers = ITech_CP_SEO::providers();
// Disposable CI only: providers may register capabilities on an admin-page
// lifecycle rather than WP-CLI. Verify rejection first, then explicitly grant
// the test editor the provider capability required by the production adapter.
if ( array( 'yoast' ) === $providers && ! current_user_can( 'wpseo_edit_advanced_metadata' ) ) {
	icp_expect( is_wp_error( ITech_CP_SEO::apply( $id, ITech_CP_SEO::fingerprint( $id ) ) ), 'Yoast missing capability fails closed' );
	wp_get_current_user()->add_cap( 'wpseo_edit_advanced_metadata' );
}
if ( array( 'aioseo' ) === $providers ) {
	foreach ( array( 'aioseo_page_general_settings', 'aioseo_page_social_settings' ) as $cap ) {
		if ( ! current_user_can( $cap ) ) { wp_get_current_user()->add_cap( $cap ); }
	}
}
if ( $providers ) {
	icp_expect( is_wp_error( ITech_CP_SEO::approve_and_publish( $id, str_repeat( '0', 64 ) ) ) && 'pending' === get_post_status( $id ), 'stale combined approval rejected' );
	icp_expect( is_wp_error( ITech_CP_SEO::apply( $id, str_repeat( '0', 64 ) ) ), 'stale review rejected' );
	$applied = ITech_CP_SEO::apply( $id, ITech_CP_SEO::fingerprint( $id ) );
	icp_expect( true === $applied, 'SEO provider application: ' . ( is_wp_error( $applied ) ? $applied->get_error_message() : '' ) );
	icp_expect( get_post_meta( $id, '_itech_cp_seo_review', true )['provider'] === $providers[0], 'SEO provider audited' );
	if ( ITech_CP_SEO_Fields::supported( $providers[0] ) ) {
		$meta = ITech_CP_SEO_Fields::read( $id, $providers[0] );
		icp_expect( 'WordPress' === $meta['focus_keyword'] && 'Editorial sharing title' === $meta['og_title'] && 'Editorial X description' === $meta['twitter_description'], 'article advanced provider metadata saved' );
	}
} else {
	icp_expect( is_wp_error( ITech_CP_SEO::apply( $id, ITech_CP_SEO::fingerprint( $id ) ) ), 'no provider fails safely' );
}
if ( $providers ) {
	if ( ITech_CP_SEO::unsupported( $id ) ) {
		icp_expect( is_wp_error( ITech_CP_SEO::approve_and_publish( $id, ITech_CP_SEO::fingerprint( $id ) ) ) && 'pending' === get_post_status( $id ), 'unsupported fields prevent combined publication' );
		// In this disposable fixture only, remove unsupported proposals to exercise supported ones.
		foreach ( ITech_CP_SEO::INPUT_FIELDS as $meta => $field ) {
			if ( isset( ITech_CP_SEO::unsupported( $id )[ $field ] ) ) { delete_post_meta( $id, '_itech_cp_' . $meta ); }
		}
	}
	$expected_metadata = ITech_CP_SEO::suggestions( $id );
	icp_expect( isset( $expected_metadata['title'], $expected_metadata['description'] ), 'provider exposes core SEO fields' );
	$combined = ITech_CP_SEO::approve_and_publish( $id, ITech_CP_SEO::fingerprint( $id ) );
	icp_expect( true === $combined && 'publish' === get_post_status( $id ), 'verified SEO and editor publication: ' . ( is_wp_error( $combined ) ? $combined->get_error_message() : '' ) );
	if ( ITech_CP_SEO_Fields::supported( $providers[0] ) ) {
		$after_publish = ITech_CP_SEO_Fields::read( $id, $providers[0] );
		foreach ( $expected_metadata as $field => $value ) { icp_expect( $value === $after_publish[ $field ], 'published provider retained ' . $field ); }
	}
	update_option( 'itech_cp_article_test_post', $id, false );
} else {
	icp_expect( is_wp_error( ITech_CP_SEO::approve_and_publish( $id, ITech_CP_SEO::fingerprint( $id ) ) ) && 'pending' === get_post_status( $id ), 'no provider blocks combined publication' );
	icp_expect( ! is_wp_error( wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true ) ) && 'publish' === get_post_status( $id ), 'manual editor approval publishes' );
}
icp_expect( is_wp_error( ITech_CP_SEO::approve_and_publish( $id, ITech_CP_SEO::fingerprint( $id ) ) ), 'combined approval replay refused' );
$checks = ITech_CP_Studio::seo_checks( array( 'focus_keyword' => 'Техническо ръководство', 'seo_title' => 'Техническо ръководство за WordPress', 'seo_description' => 'Техническо ръководство за WordPress.', 'slug' => 'техническо-ръководство', 'content' => '<h2>ТЕХНИЧЕСКО РЪКОВОДСТВО</h2><p>Техническо ръководство</p><img alt="Техническо ръководство за WordPress" src="https://example.test/a.png">' ) );
foreach ( array( 'keyword_in_seo_title', 'keyword_in_seo_description', 'keyword_in_intro', 'keyword_in_content', 'keyword_in_heading', 'keyword_in_image_alt', 'keyword_in_slug', 'short_slug' ) as $check ) { icp_expect( $checks['checks'][ $check ], 'Unicode SEO readiness ' . $check ); }
wp_set_current_user( $a );
icp_expect( is_wp_error( icp_run( 'save-draft', $input ) ), 'published article edit denied' );
$found = icp_run( 'search-public', array( 'query' => 'Техническо' ) );
icp_expect( is_array( $found ) && in_array( $id, array_column( $found, 'id' ), true ), 'public article search' );
// New features are explicitly opt-in per agent.
icp_expect( is_wp_error( icp_run( 'list-drafts', array( 'page' => 1 ) ) ), 'new tool denied by default' );
update_user_meta( $a, '_itech_cp_permissions', ITech_CP_Studio::ALL_TOOLS );
update_option( 'itech_cp_rate_limit', 120, false );
$draft = icp_run( 'save-draft', array( 'title' => 'Studio test', 'slug' => 'studio-test', 'content' => '<h2>First</h2><p>First version</p>', 'focus_keyword' => 'studio', 'planned_date' => '2027-01-05' ) );
icp_expect( is_array( $draft ) && ! empty( $draft['id'] ), 'studio draft created' );
$draft_id = $draft['id'];
$details = icp_run( 'get-draft', array( 'id' => $draft_id ) );
icp_expect( 'studio' === $details['focus_keyword'] && '2027-01-05' === $details['planned_date'], 'advanced SEO suggestions and planned date' );
icp_expect( ! is_wp_error( icp_run( 'save-draft', array( 'id' => $draft_id, 'title' => 'Studio test', 'slug' => 'studio-test', 'content' => '<p>Second version</p>' ) ) ), 'snapshot created on edit' );
icp_expect( ! is_wp_error( icp_run( 'rollback-draft', array( 'id' => $draft_id ) ) ) && false !== strpos( get_post( $draft_id )->post_content, 'First version' ), 'restore prior draft' );
icp_expect( is_wp_error( icp_run( 'rollback-draft', array( 'id' => $draft_id ) ) ), 'undo replay denied' );
icp_expect( ! is_wp_error( icp_run( 'save-draft', array( 'id' => $draft_id, 'title' => 'Studio test', 'slug' => 'studio-test', 'content' => '<p>Third version</p>' ) ) ), 'new undo snapshot' );
wp_update_post( array( 'ID' => $draft_id, 'post_content' => '<p>Manual change</p>' ) );
icp_expect( is_wp_error( icp_run( 'rollback-draft', array( 'id' => $draft_id ) ) ), 'rollback rejects changed content' );
$read = icp_run( 'get-draft', array( 'id' => $draft_id ) );
icp_expect( isset( $read['revision'] ) && strlen( $read['revision'] ) === 64, 'revision fingerprint returned' );
$stale = icp_run( 'save-draft', array( 'id' => $draft_id, 'title' => 'Studio test', 'content' => 'Stale content', 'expected_revision' => str_repeat( '0', 64 ) ) );
icp_expect( is_wp_error( $stale ) && '<p>Manual change</p>' === get_post( $draft_id )->post_content, 'stale revision refused' );
$history = icp_run( 'revision-history', array( 'id' => $draft_id ) );
icp_expect( is_array( $history ) && count( $history ) >= 2, 'bounded revision history' );
icp_expect( is_wp_error( icp_run( 'restore-revision', array( 'id' => $draft_id, 'revision' => $history[0]['revision'], 'expected_revision' => str_repeat( '0', 64 ) ) ) ), 'stale revision restore refused' );
icp_expect( is_array( icp_run( 'restore-revision', array( 'id' => $draft_id, 'revision' => $history[0]['revision'], 'expected_revision' => $read['revision'] ) ) ), 'explicit revision restored' );
icp_expect( is_wp_error( icp_run( 'upload-image', array( 'filename' => 'bad.php', 'data' => base64_encode( '<?php echo 1;' ) ) ) ), 'unsafe upload rejected' );
$img = imagecreatetruecolor( 16, 16 );
ob_start();
imagepng( $img );
$png = ob_get_clean();
imagedestroy( $img );
$image = icp_run( 'upload-image', array( 'filename' => 'test-editorial.png', 'data' => base64_encode( $png ), 'alt' => 'Editorial test image' ) );
icp_expect( is_array( $image ) && wp_attachment_is_image( $image['id'] ) && (int) get_post( $image['id'] )->post_author === $a, 'valid image uploaded and owned' );
$current = icp_run( 'get-draft', array( 'id' => $draft_id ) );
icp_expect( is_array( icp_run( 'set-featured-image', array( 'id' => $draft_id, 'media' => $image['id'], 'expected_revision' => $current['revision'] ) ) ) && $image['id'] === (int) get_post_thumbnail_id( $draft_id ), 'owned featured image set' );

icp_expect( is_array( icp_run( 'seo-preview', array( 'id' => $draft_id ) ) ) && is_array( icp_run( 'content-inventory', array( 'page' => 1 ) ) ), 'extra read tools' );
$native = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $draft_id );
$native->set_param( 'title', 'Unauthorized bypass' );
icp_expect( rest_do_request( $native )->get_status() === 403, 'native REST draft bypass refused' );
$quality = icp_run( 'quality-check', array( 'id' => $draft_id ) );
icp_expect( is_array( $quality ) && isset( $quality['issues'] ), 'quality check' );
icp_expect( is_array( icp_run( 'list-media', array( 'page' => 1 ) ) ) && is_array( icp_run( 'list-terms', array( 'page' => 1 ) ) ), 'media and taxonomy discovery' );
icp_expect( is_array( icp_run( 'internal-links', array( 'query' => 'Техническо' ) ) ), 'internal links' );
icp_expect( is_array( icp_run( 'editorial-calendar', array( 'page' => 1 ) ) ), 'editorial calendar' );
update_option( 'itech_cp_brand', 'Professional Bulgarian', false );
icp_expect( 'Professional Bulgarian' === icp_run( 'site-context', array( 'page' => 1 ) )['brand_voice'], 'brand rules' );
icp_expect( is_array( icp_run( 'connection-doctor', array( 'page' => 1 ) ) ), 'safe connection diagnostics' );
icp_expect( is_wp_error( icp_run( 'search-console', array( 'page' => 1 ) ) ), 'Google unavailable without explicit credentials' );
icp_expect( count( ITech_CP_Storage::events() ) > 0, 'activity log records calls' );
wp_set_current_user( $b );
update_user_meta( $b, '_itech_cp_permissions', ITech_CP_Studio::ALL_TOOLS );
icp_expect( is_wp_error( icp_run( 'get-draft', array( 'id' => $draft_id ) ) ), 'foreign draft read denied' );
wp_set_current_user( $a );
$claims = array( 'active' => true, 'iss' => 'https://auth.example.test', 'aud' => array( 'https://site.example.test/mcp' ), 'sub' => 'agent', 'exp' => time() + 60, 'scope' => 'itech.content' );
icp_expect( ITech_CP_Connections::validate_claims( $claims, 'https://auth.example.test', 'https://site.example.test/mcp', 'agent', time() ), 'OAuth valid claims' );
icp_expect( ! ITech_CP_Connections::validate_claims( $claims, 'https://auth.example.test', 'https://wrong.example.test/mcp', 'agent', time() ), 'OAuth wrong audience denied' );
$claims['exp'] = time() - 1;
icp_expect( ! ITech_CP_Connections::validate_claims( $claims, 'https://auth.example.test', 'https://site.example.test/mcp', 'agent', time() ), 'OAuth expired token denied' );
// Simulated upstream, no real Google or OAuth credentials are used by CI.
define( 'ITECH_CP_GOOGLE_ACCESS_TOKEN', 'ci-mock-token' );
define( 'ITECH_CP_GSC_PROPERTY', 'sc-domain:example.test' );
define( 'ITECH_CP_GA4_PROPERTY', '123456' );
$google_mock = static function ( $pre, $args, $url ) {
	if ( false !== strpos( $url, 'https://www.googleapis.com/webmasters/v3/sites/' ) || false !== strpos( $url, 'https://analyticsdata.googleapis.com/v1beta/properties/123456:runReport' ) ) {
		icp_expect( 0 === $args['redirection'] && true === $args['sslverify'], 'Google TLS and no redirects' );
		return array( 'headers' => array(), 'body' => '{"rows":[{"test":"mock"}]}', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	}
	return $pre;
};
add_filter( 'pre_http_request', $google_mock, 10, 3 );
icp_expect( 'mock' === icp_run( 'search-console', array( 'page' => 1 ) )['rows'][0]['test'], 'Search Console request and response' );
icp_expect( 'mock' === icp_run( 'analytics-report', array( 'page' => 1 ) )['rows'][0]['test'], 'GA4 request and response' );
remove_filter( 'pre_http_request', $google_mock, 10 );
update_option( 'itech_cp_rate_limit', 5, false );
for ( $i = 0; $i < 5; ++$i ) { ITech_CP_Storage::quota( $a, 5 ); }
$limited = icp_run( 'connection-doctor', array( 'page' => 1 ) );
icp_expect( is_wp_error( $limited ) && 429 === $limited->get_error_data()['status'], 'rate limit' );

update_option( 'itech_cp_rate_limit', 120, false );
echo 'ALL SCENARIOS PASSED on WP ' . get_bloginfo( 'version' ) . ' PHP ' . PHP_VERSION . "\n";
if ( is_dir( '/testresults' ) ) { file_put_contents( '/testresults/success.txt', 'PASS' ); }
