<?php
/** Public WooCommerce SEO discovery and human-approved metadata proposals. */
defined( 'ABSPATH' ) || exit;

final class ITech_CP_Woo {
	const TOOLS = array( 'woo-products', 'woo-product-seo', 'woo-seo-audit', 'woo-categories', 'woo-seo-duplicates', 'woo-seo-propose', 'woo-seo-status', 'woo-seo-withdraw' );
	const META = '_itech_cp_woo_proposal';
	const PENDING = '_itech_cp_woo_pending';

	public static function available() { return function_exists( 'wc_get_product' ) && post_type_exists( 'product' ); }
	private static function spec( $label, $description, $method, $properties, $required = array() ) {
		return array( 'label' => $label, 'description' => $description, 'input_schema' => array( 'type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false ), 'execute_callback' => array( __CLASS__, $method ) );
	}
	public static function definitions() {
		$id = array( 'id' => array( 'type' => 'integer', 'minimum' => 1 ) );
		$query = array( 'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100 ), 'query' => array( 'type' => 'string', 'maxLength' => 150 ), 'category' => array( 'type' => 'integer', 'minimum' => 1 ) );
		$fields = array();
		foreach ( ITech_CP_SEO_Fields::LIMITS as $field => $limit ) { $fields[ $field ] = array( 'type' => 'string', 'minLength' => 1, 'maxLength' => $limit ); }
		return array(
			'woo-products' => self::spec( __( 'Find public WooCommerce products', 'itech-content-publisher' ), __( 'Page through public, non-hidden products. No prices, stock, orders or customer data.', 'itech-content-publisher' ), 'products', $query ),
			'woo-product-seo' => self::spec( __( 'Product SEO details', 'itech-content-publisher' ), __( 'Public product description, explicit SEO fields, category, image alt and revision fingerprint.', 'itech-content-publisher' ), 'detail', $id, array( 'id' ) ),
			'woo-seo-audit' => self::spec( __( 'Product SEO audit', 'itech-content-publisher' ), __( 'Bounded page of product SEO heuristics, not rendered metadata or actual rankings.', 'itech-content-publisher' ), 'audit', $query ),
			'woo-categories' => self::spec( __( 'Product category audit', 'itech-content-publisher' ), __( 'Public product categories, descriptions and basic SEO signals; read-only.', 'itech-content-publisher' ), 'categories', array( 'page' => $query['page'] ) ),
			'woo-seo-duplicates' => self::spec( __( 'Duplicate product SEO fields', 'itech-content-publisher' ), __( 'Exact duplicate explicit titles/descriptions within one bounded product page; not full catalog coverage.', 'itech-content-publisher' ), 'duplicates', $query ),
			'woo-seo-propose' => self::spec( __( 'Propose product SEO changes', 'itech-content-publisher' ), __( 'Queue nonempty SEO text for a human shop editor. Never writes live SEO directly.', 'itech-content-publisher' ), 'propose', $id + array( 'expected_revision' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ) ) + $fields, array( 'id', 'expected_revision' ) ),
			'woo-seo-status' => self::spec( __( 'My product SEO proposal', 'itech-content-publisher' ), __( 'Read your proposal status for a public product.', 'itech-content-publisher' ), 'status', $id, array( 'id' ) ),
			'woo-seo-withdraw' => self::spec( __( 'Withdraw my product SEO proposal', 'itech-content-publisher' ), __( 'Remove your pending proposal, without editing the product.', 'itech-content-publisher' ), 'withdraw', $id, array( 'id' ) ),
		);
	}
	private static function unavailable() { return ITech_CP_Studio::error( __( 'WooCommerce product tools are unavailable.', 'itech-content-publisher' ), 503 ); }
	private static function public_product( $id ) {
		if ( ! self::available() ) { return false; }
		$post = get_post( $id );
		if ( ! $post || 'product' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) { return false; }
		$product = wc_get_product( $id );
		return $product && in_array( $product->get_catalog_visibility(), array( 'visible', 'catalog', 'search' ), true ) ? $product : false;
	}
	private static function provider() {
		$providers = ITech_CP_SEO::providers();
		return 1 === count( $providers ) ? $providers[0] : '';
	}
	private static function text( $value, $limit = 5000 ) {
		$text = wp_strip_all_tags( strip_shortcodes( (string) $value ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $limit, 'UTF-8' ) : wp_check_invalid_utf8( substr( $text, 0, $limit ) );
	}
	private static function query( $input ) {
		$args = array( 'post_type' => 'product', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 20, 'paged' => max( 1, min( 100, absint( $input['page'] ?? 1 ) ) ), 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids', 'no_found_rows' => true );
		if ( ! empty( $input['query'] ) ) { $args['s'] = sanitize_text_field( $input['query'] ); }
		$visibility = wc_get_product_visibility_term_ids();
		if ( ! empty( $visibility['exclude-from-catalog'] ) && ! empty( $visibility['exclude-from-search'] ) ) {
			// WooCommerce hidden means BOTH exclusion terms. The final per-product check is authoritative.
			$args['tax_query'] = array( 'relation' => 'OR', array( 'taxonomy' => 'product_visibility', 'field' => 'term_taxonomy_id', 'terms' => array( $visibility['exclude-from-catalog'] ), 'operator' => 'NOT IN' ), array( 'taxonomy' => 'product_visibility', 'field' => 'term_taxonomy_id', 'terms' => array( $visibility['exclude-from-search'] ), 'operator' => 'NOT IN' ) );
		}
		if ( ! empty( $input['category'] ) ) {
			$category = array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array( absint( $input['category'] ) ) );
			$args['tax_query'] = empty( $args['tax_query'] ) ? array( $category ) : array( 'relation' => 'AND', $args['tax_query'], $category );
		}
		$query = new WP_Query( $args );
		return $query->posts;
	}
	private static function snapshot( $product ) {
		$id = $product->get_id();
		$provider = self::provider();
		return array( 'id' => $id, 'name' => $product->get_name(), 'url' => get_permalink( $id ), 'type' => $product->get_type(), 'category_ids' => $product->get_category_ids(), 'provider' => $provider, 'seo' => ITech_CP_SEO_Fields::read( $id, $provider ) );
	}
	private static function revision( $product ) {
		$id = $product->get_id();
		$post = get_post( $id );
		return ITech_CP_Editorial::fingerprint( array( self::snapshot( $product ), $post->post_content, $post->post_excerpt, $post->post_modified_gmt, $product->get_catalog_visibility(), ITech_CP_SEO::providers() ) );
	}
	private static function report( $product ) {
		$entry = self::snapshot( $product );
		$seo = $entry['seo'];
		$long = self::text( $product->get_description() );
		$short = self::text( $product->get_short_description() );
		$alt = $product->get_image_id() ? (string) get_post_meta( $product->get_image_id(), '_wp_attachment_image_alt', true ) : '';
		$issues = array();
		if ( ! $seo ) { $issues[] = 'unsupported_or_ambiguous_provider'; }
		if ( $seo && empty( $seo['title'] ) ) { $issues[] = 'no_explicit_seo_title'; }
		if ( $seo && empty( $seo['description'] ) ) { $issues[] = 'no_explicit_meta_description'; }
		if ( $seo && empty( $seo['focus_keyword'] ) ) { $issues[] = 'no_explicit_focus_keyword'; }
		if ( ! $long ) { $issues[] = 'missing_product_description'; }
		if ( ! $short ) { $issues[] = 'missing_short_description'; }
		if ( ! $product->get_image_id() ) { $issues[] = 'missing_featured_image'; } elseif ( '' === trim( $alt ) ) { $issues[] = 'missing_featured_image_alt'; }
		if ( ! $entry['category_ids'] ) { $issues[] = 'missing_category'; }
		foreach ( array( 'title' => 60, 'description' => 160 ) as $key => $limit ) {
			$value = $seo[ $key ] ?? '';
			if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value ) ) > $limit ) { $issues[] = $key . '_above_recommended_length'; }
		}
		return $entry + array( 'issues' => $issues, 'featured_image_alt' => self::text( $alt, 300 ), 'description' => $long, 'short_description' => $short, 'revision' => self::revision( $product ), 'explicit_fields_only' => true );
	}
	public static function products( $input ) {
		if ( ! self::available() ) { return self::unavailable(); }
		$rows = array();
		foreach ( self::query( $input ) as $id ) { $p = self::public_product( $id ); if ( $p ) { $rows[] = self::snapshot( $p ); } }
		return array( 'items' => $rows, 'page_size' => 20, 'page' => absint( $input['page'] ?? 1 ) );
	}
	public static function detail( $input ) {
		$p = self::public_product( absint( $input['id'] ) );
		return $p ? self::report( $p ) : ITech_CP_Studio::error( __( 'Public product not accessible.', 'itech-content-publisher' ), 404 );
	}
	public static function audit( $input ) {
		if ( ! self::available() ) { return self::unavailable(); }
		$rows = array();
		foreach ( self::query( $input ) as $id ) {
			$p = self::public_product( $id );
			if ( ! $p ) { continue; }
			$r = self::report( $p ); unset( $r['description'], $r['short_description'] ); $rows[] = $r;
		}
		return array( 'items' => $rows, 'scanned' => count( $rows ), 'scope' => 'page_only', 'rendered_metadata_checked' => false );
	}
	public static function categories( $input ) {
		if ( ! self::available() ) { return self::unavailable(); }
		$page = max( 1, min( 100, absint( $input['page'] ?? 1 ) ) );
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 25, 'offset' => ( $page - 1 ) * 25 ) );
		if ( is_wp_error( $terms ) ) { return $terms; }
		$rows = array();
		foreach ( $terms as $term ) {
			$url = get_term_link( $term );
			if ( is_wp_error( $url ) ) { continue; }
			$description = self::text( $term->description, 2000 );
			$rows[] = array( 'id' => $term->term_id, 'name' => $term->name, 'url' => $url, 'description' => $description, 'issue' => $description ? '' : 'missing_category_description' );
		}
		return array( 'items' => $rows, 'page' => $page );
	}
	public static function duplicates( $input ) {
		$list = self::products( $input );
		if ( is_wp_error( $list ) ) { return $list; }
		$groups = array();
		foreach ( $list['items'] as $row ) {
			foreach ( array( 'title', 'description' ) as $field ) {
				$value = trim( $row['seo'][ $field ] ?? '' );
				if ( '' === $value ) { continue; }
				$normalized = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
				$groups[ $field ][ hash( 'sha256', $normalized ) ][] = array( 'id' => $row['id'], 'value' => $value );
			}
		}
		foreach ( $groups as $field => $rows ) { $groups[ $field ] = array_values( array_filter( $rows, static function ( $group ) { return count( $group ) > 1; } ) ); }
		return array( 'groups' => $groups, 'scanned' => count( $list['items'] ), 'scope' => 'page_only' );
	}
	public static function propose( $input ) {
		$id = absint( $input['id'] );
		$p = self::public_product( $id );
		$provider = self::provider();
		$data = ITech_CP_SEO_Fields::clean( $input );
		if ( is_wp_error( $data ) ) { return $data; }
		if ( ! $p || ! $data || ! ITech_CP_SEO_Fields::supported( $provider ) || ! hash_equals( self::revision( $p ), $input['expected_revision'] ?? '' ) ) { return ITech_CP_Studio::error( __( 'Product or provider unavailable, or product data changed. Read the product again.', 'itech-content-publisher' ), 409 ); }
		$existing = get_post_meta( $id, self::META, true );
		if ( is_array( $existing ) && 'pending' === ( $existing['status'] ?? '' ) && get_current_user_id() !== (int) $existing['author'] ) { return ITech_CP_Studio::error( __( 'Another editor has a pending proposal.', 'itech-content-publisher' ), 409 ); }
		$proposal = array( 'author' => get_current_user_id(), 'provider' => $provider, 'revision' => $input['expected_revision'], 'fields' => $data, 'status' => 'pending', 'created' => gmdate( 'c' ), 'key' => wp_generate_uuid4() );
		update_post_meta( $id, self::META, wp_slash( $proposal ) );
		if ( get_post_meta( $id, self::META, true ) !== $proposal ) { return ITech_CP_Studio::error( __( 'Proposal could not be stored.', 'itech-content-publisher' ), 503 ); }
		update_post_meta( $id, self::PENDING, 1 );
		if ( '1' !== (string) get_post_meta( $id, self::PENDING, true ) ) { return ITech_CP_Studio::error( __( 'Proposal saved but queue indexing failed; contact an administrator.', 'itech-content-publisher' ), 503 ); }
		return array( 'id' => $id, 'status' => 'pending', 'review_required' => true );
	}
	public static function status( $input ) {
		$id = absint( $input['id'] );
		$row = self::public_product( $id ) ? get_post_meta( $id, self::META, true ) : false;
		return is_array( $row ) && get_current_user_id() === (int) $row['author'] ? array( 'id' => $id, 'status' => $row['status'], 'fields' => $row['fields'] ) : ITech_CP_Studio::error( __( 'Proposal not accessible.', 'itech-content-publisher' ), 404 );
	}
	public static function withdraw( $input ) {
		$row = self::status( $input );
		if ( is_wp_error( $row ) || 'pending' !== $row['status'] ) { return ITech_CP_Studio::error( __( 'No pending proposal to withdraw.', 'itech-content-publisher' ), 409 ); }
		return self::finish( $row['id'], 'withdrawn' );
	}
	private static function finish( $id, $status ) {
		$row = get_post_meta( $id, self::META, true );
		if ( ! is_array( $row ) ) { return ITech_CP_Studio::error( __( 'Proposal unavailable.', 'itech-content-publisher' ), 409 ); }
		$row['status'] = $status;
		$row['reviewed_by'] = get_current_user_id();
		$row['reviewed_at'] = gmdate( 'c' );
		update_post_meta( $id, self::META, wp_slash( $row ) );
		if ( get_post_meta( $id, self::META, true ) !== $row ) { return ITech_CP_Studio::error( __( 'Unable to record proposal status.', 'itech-content-publisher' ), 503 ); }
		delete_post_meta( $id, self::PENDING );
		return array( 'id' => $id, 'status' => $status );
	}
	private static function can_review( $id ) {
		return self::public_product( $id ) && current_user_can( 'edit_post', $id ) && current_user_can( 'publish_products' ) && ! current_user_can( ITech_CP_Publisher::CAP );
	}
	public static function review( $id, $key, $decision ) {
		return ITech_CP_Storage::lock( static function () use ( $id, $key, $decision ) {
			$row = get_post_meta( $id, self::META, true );
			if ( ! self::can_review( $id ) || ! is_array( $row ) || 'pending' !== $row['status'] || ! hash_equals( $row['key'], $key ) || ! in_array( $decision, array( 'approve', 'reject' ), true ) ) { return ITech_CP_Studio::error( __( 'Proposal not available for review.', 'itech-content-publisher' ), 403 ); }
			if ( 'approve' === $decision ) {
				$p = self::public_product( $id );
				if ( ! hash_equals( $row['revision'], self::revision( $p ) ) || self::provider() !== $row['provider'] ) { return ITech_CP_Studio::error( __( 'Product or SEO data changed. Reject this proposal and request a new one.', 'itech-content-publisher' ), 409 ); }
				$result = ITech_CP_SEO_Fields::apply( $id, $row['provider'], $row['fields'] );
				if ( is_wp_error( $result ) ) { return $result; }
			}
			$result = self::finish( $id, 'approve' === $decision ? 'approved' : 'rejected' );
			ITech_CP_Studio::audit( array( 'user' => get_current_user_id(), 'tool' => 'woo-seo-review', 'status' => is_wp_error( $result ) ? 'error' : $result['status'], 'post' => $id ) );
			return $result;
		} );
	}
	public static function menu() {
		if ( self::available() ) { add_submenu_page( 'woocommerce', __( 'iTech Product SEO', 'itech-content-publisher' ), __( 'iTech Product SEO', 'itech-content-publisher' ), 'publish_products', 'itech-cp-woo-review', array( __CLASS__, 'screen' ) ); }
	}
	public static function screen() {
		if ( ! current_user_can( 'publish_products' ) || current_user_can( ITech_CP_Publisher::CAP ) ) { return; }
		echo '<div class="wrap"><h1>' . esc_html__( 'iTech Product SEO review', 'itech-content-publisher' ) . '</h1><p>' . esc_html__( 'Pending proposals never change product data until you approve. Compare explicit provider fields; rendered SEO may differ.', 'itech-content-publisher' ) . '</p>';
		$page = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, min( 100, absint( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$query = new WP_Query( array( 'post_type' => 'product', 'post_status' => 'publish', 'has_password' => false, 'meta_key' => self::PENDING, 'meta_value' => '1', 'posts_per_page' => 20, 'paged' => $page, 'orderby' => 'ID', 'order' => 'DESC', 'fields' => 'ids' ) );
		foreach ( $query->posts as $id ) {
			if ( ! self::can_review( $id ) ) { continue; }
			$row = get_post_meta( $id, self::META, true );
			if ( ! is_array( $row ) || 'pending' !== $row['status'] ) { continue; }
			$current = ITech_CP_SEO_Fields::read( $id, $row['provider'] );
			echo '<hr><h2><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></h2><p>' . esc_html( $row['provider'] ) . '</p><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Field', 'itech-content-publisher' ) . '</th><th>' . esc_html__( 'Current', 'itech-content-publisher' ) . '</th><th>' . esc_html__( 'Proposed', 'itech-content-publisher' ) . '</th></tr></thead><tbody>';
			foreach ( $row['fields'] as $field => $value ) { echo '<tr><td>' . esc_html( $field ) . '</td><td>' . esc_html( $current[ $field ] ?? '' ) . '</td><td>' . esc_html( $value ) . '</td></tr>'; }
			echo '</tbody></table><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="itech_cp_woo_review"><input type="hidden" name="id" value="' . esc_attr( $id ) . '"><input type="hidden" name="key" value="' . esc_attr( $row['key'] ) . '">';
			wp_nonce_field( 'itech_cp_woo_review_' . $id );
			echo '<p><button class="button button-primary" name="decision" value="approve">' . esc_html__( 'Approve SEO changes', 'itech-content-publisher' ) . '</button> <button class="button" name="decision" value="reject">' . esc_html__( 'Reject', 'itech-content-publisher' ) . '</button></p></form>';
		}
		if ( $page > 1 ) { echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page - 1 ) ) . '">' . esc_html__( 'Previous', 'itech-content-publisher' ) . '</a> '; }
		if ( $page < $query->max_num_pages ) { echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page + 1 ) ) . '">' . esc_html__( 'Next', 'itech-content-publisher' ) . '</a>'; }
		echo '</div>';
	}
	public static function handle() {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) { wp_die( esc_html__( 'POST required.', 'itech-content-publisher' ), '', array( 'response' => 405 ) ); }
		$id = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		check_admin_referer( 'itech_cp_woo_review_' . $id );
		$key = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$decision = isset( $_POST['decision'] ) && is_string( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$result = self::review( $id, $key, $decision );
		if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) ); }
		wp_safe_redirect( admin_url( 'admin.php?page=itech-cp-woo-review' ) );
		exit;
	}
}
