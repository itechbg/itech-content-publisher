<?php
/** Disposable WooCommerce integration checks. */
function icp_woo_expect( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( 'FAIL: ' . $message ); }
	echo "PASS: $message\n";
}
function icp_woo_run( $tool, $input ) {
	return wp_get_ability( 'itech-content/' . $tool )->execute( $input );
}
icp_woo_expect( ITech_CP_Woo::available(), 'WooCommerce detected' );
$admin = get_user_by( 'login', 'admin' )->ID;
$agent = get_user_by( 'login', 'icp-agent' )->ID;
$other = get_user_by( 'login', 'icp-other' )->ID;
wp_set_current_user( $admin );
$cat = wp_insert_term( 'ICP SEO category', 'product_cat', array( 'description' => 'A public category for integration tests.' ) );
icp_woo_expect( ! is_wp_error( $cat ), 'category fixture' );
$make = static function ( $name, $status = 'publish', $visibility = 'visible' ) use ( $cat ) {
	$p = new WC_Product_Simple();
	$p->set_name( $name );
	$p->set_status( $status );
	$p->set_catalog_visibility( $visibility );
	$p->set_regular_price( '42.50' );
	$p->set_manage_stock( true );
	$p->set_stock_quantity( 17 );
	$p->set_description( 'An original public product description.' );
	$p->set_short_description( 'Short original description.' );
	$p->set_category_ids( array( $cat['term_id'] ) );
	return $p->save();
};
$id = $make( 'ICP SEO visible product' );
$second = $make( 'ICP SEO visible second' );
$hidden = $make( 'ICP SEO hidden product', 'publish', 'hidden' );
$private = $make( 'ICP SEO private product', 'private' );
$protected = $make( 'ICP SEO protected product' );
wp_update_post( array( 'ID' => $protected, 'post_password' => 'test-only' ) );
$provider = ITech_CP_SEO::providers()[0] ?? '';
if ( ITech_CP_SEO_Fields::supported( $provider ) ) {
	$map = ITech_CP_SEO_Fields::keys( $provider );
	update_post_meta( $id, $map['title'], 'Same title' );
	update_post_meta( $second, $map['title'], 'Same title' );
}
update_option( 'itech_cp_rate_limit', 120, false );
wp_set_current_user( $agent );
update_user_meta( $agent, '_itech_cp_permissions', ITech_CP_Studio::DEFAULT_TOOLS );
icp_woo_expect( is_wp_error( icp_woo_run( 'woo-products', array( 'page' => 1 ) ) ), 'Woo tools opt in' );
update_user_meta( $agent, '_itech_cp_permissions', ITech_CP_Studio::ALL_TOOLS );
update_user_meta( $other, '_itech_cp_permissions', ITech_CP_Studio::ALL_TOOLS );
$list = icp_woo_run( 'woo-products', array( 'query' => 'ICP SEO', 'category' => $cat['term_id'], 'page' => 1 ) );
icp_woo_expect( is_array( $list ) && isset( $list['items'] ), 'product search' );
$ids = array_column( $list['items'], 'id' );
icp_woo_expect( in_array( $id, $ids, true ) && in_array( $second, $ids, true ) && ! array_intersect( array( $hidden, $private, $protected ), $ids ), 'private hidden and password products excluded' );
foreach ( array( $hidden, $private, $protected ) as $blocked ) { icp_woo_expect( is_wp_error( icp_woo_run( 'woo-product-seo', array( 'id' => $blocked ) ) ), 'direct inaccessible product refused' ); }
$detail = icp_woo_run( 'woo-product-seo', array( 'id' => $id ) );
icp_woo_expect( is_array( $detail ) && in_array( 'missing_featured_image', $detail['issues'], true ) && isset( $detail['revision'] ), 'SEO inspection' );
icp_woo_expect( is_array( icp_woo_run( 'woo-seo-audit', array( 'page' => 1 ) ) ), 'product audit' );
icp_woo_expect( is_array( icp_woo_run( 'woo-categories', array( 'page' => 1 ) ) ), 'category audit' );
$proposal = array( 'id' => $id, 'expected_revision' => $detail['revision'], 'title' => 'ICP SEO approved title', 'description' => 'ICP SEO approved description for the visible product.', 'focus_keyword' => 'ICP product', 'og_title' => 'ICP social title', 'og_description' => 'ICP social description', 'twitter_title' => 'ICP Twitter title', 'twitter_description' => 'ICP Twitter description' );
if ( ! ITech_CP_SEO_Fields::supported( $provider ) ) {
	icp_woo_expect( is_wp_error( icp_woo_run( 'woo-seo-propose', $proposal ) ), 'unsupported provider cannot write' );
	return;
}
$duplicates = icp_woo_run( 'woo-seo-duplicates', array( 'query' => 'ICP SEO', 'page' => 1 ) );
icp_woo_expect( ! empty( $duplicates['groups']['title'] ), 'duplicate explicit SEO title audit' );
icp_woo_expect( is_wp_error( icp_woo_run( 'woo-seo-propose', array_replace( $proposal, array( 'expected_revision' => str_repeat( '0', 64 ) ) ) ) ), 'stale product proposal refused' );
$queued = icp_woo_run( 'woo-seo-propose', $proposal );
icp_woo_expect( is_array( $queued ) && 'pending' === $queued['status'], 'proposal queued' );
icp_woo_expect( 'Same title' === get_post_meta( $id, $map['title'], true ), 'proposal does not modify live metadata' );
$row = get_post_meta( $id, ITech_CP_Woo::META, true );
icp_woo_expect( is_wp_error( ITech_CP_Woo::review( $id, $row['key'], 'approve' ) ), 'agent cannot approve' );
wp_set_current_user( $other );
icp_woo_expect( is_wp_error( icp_woo_run( 'woo-seo-status', array( 'id' => $id ) ) ) && is_wp_error( icp_woo_run( 'woo-seo-propose', $proposal ) ), 'other agent cannot read or overwrite pending proposal' );
wp_set_current_user( $admin );
update_post_meta( $id, $map['title'], 'Manual change' );
icp_woo_expect( is_wp_error( ITech_CP_Woo::review( $id, $row['key'], 'approve' ) ), 'human changed SEO causes conflict' );
icp_woo_expect( 'rejected' === ITech_CP_Woo::review( $id, $row['key'], 'reject' )['status'], 'human rejection' );
wp_set_current_user( $agent );
$detail = icp_woo_run( 'woo-product-seo', array( 'id' => $id ) );
$proposal['expected_revision'] = $detail['revision'];
icp_woo_expect( 'pending' === icp_woo_run( 'woo-seo-propose', $proposal )['status'], 'fresh proposal' );
icp_woo_expect( 'withdrawn' === icp_woo_run( 'woo-seo-withdraw', array( 'id' => $id ) )['status'], 'withdraw own proposal' );
icp_woo_expect( 'pending' === icp_woo_run( 'woo-seo-propose', $proposal )['status'], 'submit for review again' );
$row = get_post_meta( $id, ITech_CP_Woo::META, true );
wp_set_current_user( $admin );
$approved = ITech_CP_Woo::review( $id, $row['key'], 'approve' );
icp_woo_expect( is_array( $approved ) && 'approved' === $approved['status'], 'human approves: ' . ( is_wp_error( $approved ) ? $approved->get_error_message() : '' ) );
foreach ( ITech_CP_SEO_Fields::LIMITS as $field => $limit ) { icp_woo_expect( $proposal[ $field ] === get_post_meta( $id, $map[ $field ], true ), 'saved ' . $field ); }
$product = wc_get_product( $id );
icp_woo_expect( 42.5 === (float) $product->get_regular_price() && 17 === (int) $product->get_stock_quantity() && 'publish' === $product->get_status() && 'An original public product description.' === $product->get_description(), 'commercial fields and content untouched' );
icp_woo_expect( is_wp_error( ITech_CP_Woo::review( $id, $row['key'], 'approve' ) ), 'approval replay denied' );
update_option( 'itech_cp_woo_test_product', $id, false );
