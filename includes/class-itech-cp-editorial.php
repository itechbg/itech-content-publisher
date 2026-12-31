<?php
/** Bounded editorial analysis and administrative safeguards. */
defined( 'ABSPATH' ) || exit;

final class ITech_CP_Editorial {
	const PRESET = array( 'save-draft', 'submit-review', 'search-public', 'list-drafts', 'get-draft', 'rollback-draft', 'list-media', 'media-alt', 'list-terms', 'quality-check', 'internal-links', 'editorial-calendar', 'site-context', 'connection-doctor', 'upload-image', 'set-featured-image', 'revision-history', 'restore-revision', 'content-inventory', 'seo-preview', 'content-gap', 'link-audit', 'site-taxonomy' );
	const EXTRA = array( 'upload-image', 'set-featured-image', 'revision-history', 'restore-revision', 'content-inventory', 'seo-preview', 'content-gap', 'link-audit', 'site-taxonomy' );
	public static function fingerprint( $data ) { return hash( 'sha256', wp_json_encode( $data ) ); }
	public static function restrict_rest( $result, $server, $request ) {
		if ( ! in_array( ITech_CP_Publisher::ROLE, wp_get_current_user()->roles, true ) ) { return $result; }
		$route = rtrim( $request->get_route(), '/' );
		if ( 0 === strpos( $route, '/itech-content/v1/' ) || in_array( $route, array( ITech_CP_OAuth::ROUTE, '/mcp/mcp-adapter-default-server' ), true ) || preg_match( '#^/wp-abilities/v1/abilities/itech-content/[a-z-]+(?:/run)?$#D', $route ) ) { return $result; }
		return ITech_CP_Studio::error( __( 'Dedicated content agents must use the restricted editorial tools.', 'itech-content-publisher' ), 403 );
	}
	public static function restrict_xmlrpc( $enabled ) {
		return $enabled && ! in_array( ITech_CP_Publisher::ROLE, wp_get_current_user()->roles, true );
	}
	public static function xmlrpc_user( $user ) {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && $user instanceof WP_User && in_array( ITech_CP_Publisher::ROLE, $user->roles, true ) ) {
			return ITech_CP_Studio::error( __( 'XML-RPC is disabled for dedicated agents.', 'itech-content-publisher' ), 403 );
		}
		return $user;
	}
	public static function xmlrpc_app_password( $errors, $user ) {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && $user instanceof WP_User && in_array( ITech_CP_Publisher::ROLE, $user->roles, true ) ) { $errors->add( 'itech_cp_xmlrpc_denied', __( 'XML-RPC is disabled for dedicated agents.', 'itech-content-publisher' ) ); }
	}
	private static function spec( $label, $description, $method, $properties, $required = array() ) {
		return array( 'label' => $label, 'description' => $description, 'input_schema' => array( 'type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false ), 'execute_callback' => array( __CLASS__, $method ) );
	}
	public static function definitions() {
		$id = array( 'id' => array( 'type' => 'integer', 'minimum' => 1 ) );
		$page = array( 'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100 ) );
		$query = array( 'query' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ) );
		return array(
			'upload-image' => self::spec( __( 'Upload image', 'itech-content-publisher' ), __( 'Upload a JPEG, PNG or WebP image from bounded base64 data. No remote URLs.', 'itech-content-publisher' ), 'upload', array( 'filename' => array( 'type' => 'string', 'maxLength' => 150 ), 'data' => array( 'type' => 'string', 'maxLength' => 5592408 ), 'alt' => array( 'type' => 'string', 'maxLength' => 300 ) ), array( 'filename', 'data' ) ),
			'set-featured-image' => self::spec( __( 'Set draft featured image', 'itech-content-publisher' ), __( 'Use an owned image on an unchanged managed draft; zero removes it.', 'itech-content-publisher' ), 'featured', $id + array( 'media' => array( 'type' => 'integer', 'minimum' => 0 ), 'expected_revision' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ) ), array( 'id', 'media', 'expected_revision' ) ),
			'revision-history' => self::spec( __( 'Draft revision history', 'itech-content-publisher' ), __( 'List recoverable revisions without exposing other authors’ drafts.', 'itech-content-publisher' ), 'history', $id, array( 'id' ) ),
			'restore-revision' => self::spec( __( 'Restore draft revision', 'itech-content-publisher' ), __( 'Restore a retained revision only if current draft fingerprint matches.', 'itech-content-publisher' ), 'restore', $id + array( 'revision' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ), 'expected_revision' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ) ), array( 'id', 'revision', 'expected_revision' ) ),
			'content-inventory' => self::spec( __( 'Public content inventory', 'itech-content-publisher' ), __( 'List public posts and pages with modification date and URL.', 'itech-content-publisher' ), 'inventory', $page ),
			'seo-preview' => self::spec( __( 'Draft SEO preview', 'itech-content-publisher' ), __( 'Inspect SEO suggestions and active provider support. Does not write SEO metadata.', 'itech-content-publisher' ), 'seo', $id, array( 'id' ) ),
			'content-gap' => self::spec( __( 'Topic coverage discovery', 'itech-content-publisher' ), __( 'Find published content matching a topic. Not a keyword volume or ranking report.', 'itech-content-publisher' ), 'gap', $query, array( 'query' ) ),
			'link-audit' => self::spec( __( 'Draft link audit', 'itech-content-publisher' ), __( 'Inspect links in an owned draft without fetching remote pages.', 'itech-content-publisher' ), 'links', $id, array( 'id' ) ),
			'site-taxonomy' => self::spec( __( 'Public category context', 'itech-content-publisher' ), __( 'List public categories and their article counts for editorial planning.', 'itech-content-publisher' ), 'taxonomy', $page ),
		);
	}
	public static function upload( $input ) {
		if ( ! current_user_can( 'upload_files' ) || strlen( $input['data'] ) > 5592408 ) { return ITech_CP_Studio::error( __( 'Image upload is not permitted.', 'itech-content-publisher' ), 403 ); }
		$bytes = base64_decode( $input['data'], true );
		$name = sanitize_file_name( $input['filename'] );
		if ( ! $bytes || strlen( $bytes ) > min( 4 * MB_IN_BYTES, wp_max_upload_size() ) || ! preg_match( '/\.(jpg|jpeg|png|webp)$/iD', $name ) ) { return ITech_CP_Studio::error( __( 'Invalid image or size.', 'itech-content-publisher' ) ); }
		$size = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Untrusted image may be invalid.
		$allowed = array( 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
		if ( ! $size || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 16000000 || ( $size['mime'] ?? '' ) !== $allowed[ strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ] ) { return ITech_CP_Studio::error( __( 'Image content, extension or dimensions rejected.', 'itech-content-publisher' ) ); }
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$tmp = wp_tempnam( $name );
		if ( ! $tmp ) { return ITech_CP_Studio::error( __( 'Temporary image storage unavailable.', 'itech-content-publisher' ), 503 ); }
		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temporary binary file for WP media sideload API.
			if ( strlen( $bytes ) !== file_put_contents( $tmp, $bytes ) ) { return ITech_CP_Studio::error( __( 'Image write failed.', 'itech-content-publisher' ), 503 ); }
			// Decode and re-encode before making the file public, stripping metadata and trailing payloads.
			$editor = wp_get_image_editor( $tmp, array( 'mime_type' => $size['mime'] ) );
			if ( is_wp_error( $editor ) ) { return ITech_CP_Studio::error( __( 'Image decoder unavailable.', 'itech-content-publisher' ) ); }
			$destination = $tmp . '.' . strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			$clean = $editor->save( $destination, $size['mime'] );
			if ( is_wp_error( $clean ) || $clean['path'] !== $destination ) {
				if ( ! is_wp_error( $clean ) && ! empty( $clean['path'] ) ) { wp_delete_file( $clean['path'] ); }
				return ITech_CP_Studio::error( __( 'Image encoding failed.', 'itech-content-publisher' ) );
			}
			$id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $destination ), 0 );
			if ( is_wp_error( $id ) ) { return $id; }
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $input['alt'] ?? '' ) ) );
			return array( 'id' => $id, 'url' => wp_get_attachment_url( $id ) );
		} finally { if ( file_exists( $tmp ) ) { wp_delete_file( $tmp ); } if ( isset( $destination ) && file_exists( $destination ) ) { wp_delete_file( $destination ); } }
	}
	public static function featured( $input ) {
		$before = ITech_CP_Studio::snapshot( $input['id'] );
		if ( ! $before ) { return ITech_CP_Studio::error( __( 'Draft not accessible.', 'itech-content-publisher' ), 403 ); }
		$before['id'] = $input['id'];
		$before['featured_media'] = $input['media'];
		$before['expected_revision'] = $input['expected_revision'];
		return ITech_CP_Publisher::save( $before );
	}
	public static function history( $input ) {
		if ( ! ITech_CP_Studio::owned( $input['id'] ) ) { return ITech_CP_Studio::error( __( 'Draft not accessible.', 'itech-content-publisher' ), 403 ); }
		return array_map( static function ( $row ) { return array( 'revision' => self::fingerprint( $row['before'] ), 'title' => $row['before']['title'], 'expires' => gmdate( 'c', $row['expires'] ) ); }, ITech_CP_Studio::history( $input['id'] ) );
	}
	public static function restore( $input ) {
		if ( ! ITech_CP_Studio::owned( $input['id'] ) ) { return ITech_CP_Studio::error( __( 'Draft not accessible.', 'itech-content-publisher' ), 403 ); }
		foreach ( ITech_CP_Studio::history( $input['id'] ) as $row ) {
			if ( hash_equals( self::fingerprint( $row['before'] ), $input['revision'] ) ) {
				return ITech_CP_Publisher::save( $row['before'] + array( 'id' => $input['id'], 'expected_revision' => $input['expected_revision'] ) );
			}
		}
		return ITech_CP_Studio::error( __( 'Revision no longer available.', 'itech-content-publisher' ), 409 );
	}
	public static function inventory( $input ) {
		$posts = get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 20, 'offset' => 20 * ( max( 1, absint( $input['page'] ?? 1 ) ) - 1 ), 'orderby' => 'modified', 'order' => 'DESC' ) );
		return array_map( static function ( $p ) { return array( 'id' => $p->ID, 'type' => $p->post_type, 'title' => get_the_title( $p ), 'url' => get_permalink( $p ), 'modified' => $p->post_modified_gmt ); }, $posts );
	}
	public static function seo( $input ) {
		$data = ITech_CP_Studio::snapshot( $input['id'] );
		if ( ! $data ) { return ITech_CP_Studio::error( __( 'Draft not accessible.', 'itech-content-publisher' ), 403 ); }
		return array( 'providers' => ITech_CP_SEO::providers(), 'suggestions' => array_intersect_key( $data, array_flip( array( 'seo_title', 'seo_description', 'focus_keyword', 'og_title', 'og_description', 'twitter_title', 'twitter_description', 'canonical' ) ) ), 'automatic_fields' => count( ITech_CP_SEO::providers() ) === 1 && ITech_CP_SEO_Fields::supported( ITech_CP_SEO::providers()[0] ) ? array( 'seo_title', 'seo_description', 'focus_keyword', 'og_title', 'og_description', 'twitter_title', 'twitter_description' ) : ( array( 'aioseo' ) === ITech_CP_SEO::providers() ? array( 'seo_title', 'seo_description' ) : array() ), 'seo_check' => ITech_CP_Studio::seo_checks( $data ), 'aioseo_fields_conditional' => in_array( 'aioseo', ITech_CP_SEO::providers(), true ), 'requires_editor' => true );
	}
	public static function gap( $input ) {
		$matches = ITech_CP_Publisher::search( $input );
		return is_wp_error( $matches ) ? $matches : array( 'matches' => $matches, 'coverage_signal' => $matches ? 'existing_content' : 'no_keyword_matches', 'method' => 'bounded_wordpress_search' );
	}
	public static function links( $input ) {
		return ITech_CP_Studio::quality( $input );
	}
	public static function taxonomy( $input ) {
		$terms = get_terms( array( 'taxonomy' => 'category', 'hide_empty' => true, 'number' => 30, 'offset' => 30 * ( max( 1, absint( $input['page'] ?? 1 ) ) - 1 ) ) );
		return is_wp_error( $terms ) ? $terms : array_map( static function ( $t ) { return array( 'id' => $t->term_id, 'name' => $t->name, 'count' => (int) $t->count ); }, $terms );
	}
	public static function save_preset() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_users' ) ) { wp_die( esc_html__( 'Not permitted.', 'itech-content-publisher' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'itech_cp_preset' );
		$id = isset( $_POST['agent'] ) && is_scalar( $_POST['agent'] ) ? absint( $_POST['agent'] ) : 0;
		if ( ! ITech_CP_Setup::eligible( get_userdata( $id ) ) || ! current_user_can( 'edit_user', $id ) ) { wp_die( esc_html__( 'Invalid dedicated user.', 'itech-content-publisher' ) ); }
		// Preset excludes Google data and never grants WordPress publishing capabilities.
		update_user_meta( $id, '_itech_cp_permissions', self::PRESET );
		ITech_CP_Studio::audit( array( 'user' => get_current_user_id(), 'tool' => 'permission-preset', 'status' => 'ok' ) );
		wp_safe_redirect( admin_url( 'tools.php?page=itech-cp-studio' ) );
		exit;
	}
	public static function export_audit() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not permitted.', 'itech-content-publisher' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'itech_cp_audit_export' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="itech-content-audit.json"' );
		echo wp_json_encode( ITech_CP_Storage::events( 0, 1000 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, not HTML.
		exit;
	}
}
