<?php
/**
 * Editor-approved SEO provider integration.
 */
defined( 'ABSPATH' ) || exit;

final class ITech_CP_SEO {
	public static function providers() {
		$providers = array();
		if ( defined( 'WPSEO_VERSION' ) ) {
			$providers[] = 'yoast';
		}
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$providers[] = 'rankmath';
		}
		if ( function_exists( 'aioseo' ) ) {
			$providers[] = 'aioseo';
		}
		return $providers;
	}
	public static function can_review( $id ) {
		$post = get_post( $id );
		return $post && 'post' === $post->post_type && 'pending' === $post->post_status
			&& get_post_meta( $id, '_itech_cp_managed', true )
			&& current_user_can( 'publish_posts' ) && current_user_can( 'edit_post', $id )
			&& ! current_user_can( 'itech_cp_use' );
	}
	/** Article fields only. AIOSEO is mapped through its documented REST interface. */
	const INPUT_FIELDS = array( 'seo_title' => 'title', 'seo_description' => 'description', 'focus_keyword' => 'focus_keyword', 'og_title' => 'og_title', 'og_description' => 'og_description', 'twitter_title' => 'twitter_title', 'twitter_description' => 'twitter_description' );
	private static function aioseo_read( $id ) {
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $id );
		$request->set_param( 'context', 'edit' );
		$response = rest_do_request( $request );
		$data = $response->get_data();
		return ! $response->is_error() && is_array( $data['aioseo_meta_data'] ?? null ) ? $data['aioseo_meta_data'] : false;
	}
	private static function requested( $id ) {
		$data = array();
		foreach ( self::INPUT_FIELDS as $meta => $field ) {
			$value = sanitize_text_field( get_post_meta( $id, '_itech_cp_' . $meta, true ) );
			if ( '' !== $value ) { $data[ $field ] = $value; }
		}
		return $data;
	}
	public static function suggestions( $id ) {
		$providers = self::providers();
		$data = self::requested( $id );
		if ( 1 !== count( $providers ) ) { return array(); }
		if ( ITech_CP_SEO_Fields::supported( $providers[0] ) ) { return $data; }
		if ( 'aioseo' !== $providers[0] || ! self::can_review( $id ) ) { return array(); }
		$raw = self::aioseo_read( $id );
		if ( ! is_array( $raw ) ) { return array(); }
		// Newer AIOSEO exposes scalar focus_keyword. Older versions may only offer
		// a structured keyphrases object: never overwrite it or additional keywords.
		$allowed = array_filter( $raw, static function ( $v ) { return is_string( $v ) || null === $v; } );
		// On a new article AIOSEO can return an empty object until the first write.
		// Its published REST contract always supports title/description. Current
		// versions also expose their own scalar field type map; never infer a
		// structured field or mutate the model directly.
		$allowed += array( 'title' => '', 'description' => '' );
		$class = '\AIOSEO\Plugin\Common\Models\Post';
		if ( is_callable( array( $class, 'getFieldTypes' ) ) ) {
			$types = $class::getFieldTypes();
			if ( is_array( $types ) ) {
				foreach ( $types as $field => $type ) {
					if ( 'string' === $type && ! array_key_exists( $field, $raw ) ) { $allowed[ $field ] = ''; }
				}
			}
		}
		return array_intersect_key( $data, $allowed );
	}
	public static function unsupported( $id ) {
		return array_diff_key( self::requested( $id ), self::suggestions( $id ) );
	}
	private static function article_fingerprint( $id ) {
		$post = get_post( $id );
		if ( ! $post ) { return ''; }
		$media = get_post_thumbnail_id( $id );
		return hash( 'sha256', wp_json_encode( array( $post->post_title, $post->post_content, $post->post_excerpt, $post->post_name, $post->post_status, $post->post_password, $post->post_author, $media, get_post_meta( $media, '_wp_attachment_image_alt', true ), wp_get_post_categories( $id ), wp_get_post_tags( $id, array( 'fields' => 'ids' ) ) ) ) );
	}
	public static function fingerprint( $id ) {
		return hash( 'sha256', wp_json_encode( array( $id, self::providers(), self::requested( $id ), self::suggestions( $id ), self::article_fingerprint( $id ), get_post_modified_time( 'U', true, $id ), self::current( $id ) ) ) );
	}
	public static function current( $id ) {
		$providers = self::providers();
		if ( count( $providers ) !== 1 || ! self::can_review( $id ) ) { return array(); }
		if ( ITech_CP_SEO_Fields::supported( $providers[0] ) ) { return ITech_CP_SEO_Fields::read( $id, $providers[0] ); }
		if ( 'aioseo' !== $providers[0] ) { return array(); }
		$data = self::aioseo_read( $id );
		return is_array( $data ) ? array_intersect_key( $data, array_flip( self::INPUT_FIELDS ) ) : array();
	}
	private static function failure( $message ) {
		return new WP_Error( 'itech_cp_seo_error', $message );
	}
	public static function apply( $id, $fingerprint ) {
		if ( ! self::can_review( $id ) ) {
			return self::failure( __( 'You are not allowed to apply SEO suggestions.', 'itech-content-publisher' ) );
		}
		$providers = self::providers();
		$data = self::suggestions( $id );
		if ( count( $providers ) !== 1 || ! $data || ! hash_equals( self::fingerprint( $id ), $fingerprint ) ) {
			return self::failure( __( 'Activate exactly one supported SEO plugin, provide suggestions, and reload the review page.', 'itech-content-publisher' ) );
		}
		$provider = $providers[0];
		$before = self::current( $id );
		if ( ITech_CP_SEO_Fields::supported( $provider ) ) {
			$result = ITech_CP_SEO_Fields::apply( $id, $provider, $data );
			if ( is_wp_error( $result ) ) { return $result; }
		} elseif ( 'aioseo' === $provider ) {
			if ( ! current_user_can( 'aioseo_page_general_settings' ) ) { return self::failure( __( 'AIOSEO general page permission is required.', 'itech-content-publisher' ) ); }
			if ( array_intersect( array_keys( $data ), array( 'og_title', 'og_description', 'twitter_title', 'twitter_description' ) ) && ! current_user_can( 'aioseo_page_social_settings' ) ) { return self::failure( __( 'AIOSEO social page permission is required.', 'itech-content-publisher' ) ); }
			$clean = ITech_CP_SEO_Fields::clean( $data );
			if ( is_wp_error( $clean ) ) { return $clean; }
			$write = static function ( $values ) use ( $id ) {
				$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
				$request->set_header( 'Content-Type', 'application/json' );
				$request->set_body( wp_json_encode( array( 'context' => 'edit', 'aioseo_meta_data' => $values ) ) );
				return rest_do_request( $request );
			};
			$response = $write( $clean );
			$raw = self::aioseo_read( $id );
			$ok = ! $response->is_error() && is_array( $raw );
			foreach ( $clean as $field => $value ) { if ( ! $ok || ( $raw[ $field ] ?? null ) !== $value ) { $ok = false; break; } }
			if ( ! $ok ) {
				// Restore only fields we attempted, never structured keywords or settings.
				$restore = array_intersect_key( $before, $clean );
				if ( $restore && self::can_review( $id ) ) { $write( $restore ); }
				return self::failure( __( 'AIOSEO update could not be verified; restoration attempted. Check the provider editor.', 'itech-content-publisher' ) );
			}
		} else { return self::failure( __( 'SEO provider API is unavailable.', 'itech-content-publisher' ) ); }
		update_post_meta( $id, '_itech_cp_seo_review', array( 'provider' => $provider, 'user_id' => get_current_user_id(), 'time' => gmdate( 'c' ), 'fields' => array_keys( $data ), 'previous' => $before ) );
		ITech_CP_Studio::audit( array( 'user' => get_current_user_id(), 'tool' => 'seo-review', 'status' => 'ok', 'post' => $id ) );
		return true;
	}
	/** Explicit editor-only action, not an MCP ability. No publish on SEO failure. */
	public static function approve_and_publish( $id, $fingerprint ) {
		return ITech_CP_Storage::lock( static function () use ( $id, $fingerprint ) {
			if ( ! self::can_review( $id ) || '' !== get_post( $id )->post_password || self::unsupported( $id ) ) { return self::failure( __( 'Review is unavailable or some requested SEO fields require manual application. The article remains pending.', 'itech-content-publisher' ) ); }
			$article = self::article_fingerprint( $id );
			$result = self::apply( $id, $fingerprint );
			if ( is_wp_error( $result ) ) { return $result; }
			if ( ! self::can_review( $id ) || ! hash_equals( $article, self::article_fingerprint( $id ) ) ) { return self::failure( __( 'The article changed during SEO approval. Review it again before publishing.', 'itech-content-publisher' ) ); }
			$expected = self::suggestions( $id );
			$verified = self::current( $id );
			foreach ( $expected as $field => $value ) {
				if ( ( $verified[ $field ] ?? null ) !== $value ) { return self::failure( __( 'SEO values changed before publishing; review again.', 'itech-content-publisher' ) ); }
			}
			$result = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish', 'post_date' => current_time( 'mysql' ), 'post_date_gmt' => current_time( 'mysql', true ) ), true );
			$published = ! is_wp_error( $result ) && 'publish' === get_post_status( $id );
			$provider = ITech_CP_SEO::providers()[0] ?? '';
			$after = ITech_CP_SEO_Fields::supported( $provider ) ? ITech_CP_SEO_Fields::read( $id, $provider ) : ( 'aioseo' === $provider ? self::aioseo_read( $id ) : array() );
			$matches = is_array( $after );
			foreach ( $expected as $field => $value ) { if ( ! $matches || ( $after[ $field ] ?? null ) !== $value ) { $matches = false; break; } }
			ITech_CP_Studio::audit( array( 'user' => get_current_user_id(), 'tool' => 'seo-publish', 'status' => ! $published ? 'error' : ( $matches ? 'ok' : 'seo-changed' ), 'post' => $id ) );
			if ( ! $published ) { return self::failure( __( 'SEO was saved but publishing could not be confirmed. Check the article status.', 'itech-content-publisher' ) ); }
			if ( ! $matches ) { return self::failure( __( 'The article is published, but a publication hook changed SEO data. Check the SEO editor before making further changes.', 'itech-content-publisher' ) ); }
			return true;
		} );
	}
	public static function review_url( $id ) {
		return add_query_arg( array( 'page' => 'itech-cp-seo-review', 'post_id' => $id ), admin_url( 'tools.php' ) );
	}
	public static function menu() {
		add_management_page( __( 'iTech SEO review', 'itech-content-publisher' ), __( 'iTech SEO review', 'itech-content-publisher' ), 'publish_posts', 'itech-cp-seo-review', array( __CLASS__, 'screen' ) );
	}
	public static function screen() {
		// This is read-only. The write action below has a post-specific nonce.
		$id = isset( $_GET['post_id'] ) && is_scalar( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection.
		echo '<div class="wrap"><h1>' . esc_html__( 'iTech SEO review', 'itech-content-publisher' ) . '</h1>';
		if ( ! self::can_review( $id ) ) {
			echo '<p>' . esc_html__( 'Open a managed article pending review and follow its SEO review link.', 'itech-content-publisher' ) . '</p></div>';
			return;
		}
		$providers = self::providers();
		echo '<p>' . esc_html( get_the_title( $id ) ) . '</p>';
		echo '<p>' . esc_html__( 'Active SEO providers:', 'itech-content-publisher' ) . ' ' . esc_html( implode( ', ', $providers ) ) . '</p>';
		$post = get_post( $id );
		$quality = ITech_CP_Studio::seo_checks( array( 'content' => $post->post_content, 'slug' => $post->post_name, 'featured_media' => get_post_thumbnail_id( $id ), 'focus_keyword' => get_post_meta( $id, '_itech_cp_focus_keyword', true ), 'seo_title' => get_post_meta( $id, '_itech_cp_seo_title', true ), 'seo_description' => get_post_meta( $id, '_itech_cp_seo_description', true ) ) );
		echo '<h2>' . esc_html__( 'SEO readiness (advisory)', 'itech-content-publisher' ) . '</h2><ul>';
		foreach ( $quality['checks'] as $name => $pass ) { echo '<li>' . esc_html( str_replace( '_', ' ', $name ) ) . ': ' . esc_html( $pass ? __( 'OK', 'itech-content-publisher' ) : __( 'Review', 'itech-content-publisher' ) ) . '</li>'; }
		echo '</ul><p>' . esc_html__( 'Phrase matching is advisory. Natural writing, meaningful image descriptions and short transliterated URLs are valid; no keyword stuffing is required.', 'itech-content-publisher' ) . '</p>';
		$current = self::current( $id );
		foreach ( self::suggestions( $id ) as $field => $value ) {
			if ( isset( $current[ $field ] ) ) { echo '<p>' . esc_html__( 'Current:', 'itech-content-publisher' ) . ' ' . esc_html( $current[ $field ] ) . '</p>'; }
			echo '<p><strong>' . esc_html( $field ) . '</strong>: ' . esc_html( $value ) . '</p>';
		}
		$unsupported = self::unsupported( $id );
		foreach ( $unsupported as $field => $value ) { echo '<p><strong>' . esc_html__( 'Manual SEO field:', 'itech-content-publisher' ) . ' ' . esc_html( $field ) . '</strong>: ' . esc_html( $value ) . '</p>'; }
		if ( 1 === count( $providers ) && self::suggestions( $id ) ) {
			echo '<p>' . esc_html__( 'Applying replaces the displayed SEO fields only; it does not publish the article. Review existing SEO values in your SEO plugin first.', 'itech-content-publisher' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'itech_cp_apply_seo_' . $id );
			echo '<input type="hidden" name="action" value="itech_cp_apply_seo"><input type="hidden" name="post_id" value="' . esc_attr( $id ) . '"><input type="hidden" name="fingerprint" value="' . esc_attr( self::fingerprint( $id ) ) . '">';
			submit_button( __( 'Apply displayed SEO suggestions', 'itech-content-publisher' ), 'secondary', 'apply_only', false );
			if ( ! $unsupported && '' === get_post( $id )->post_password ) {
				echo ' ';
				submit_button( __( 'Approve SEO & Publish', 'itech-content-publisher' ), 'primary', 'publish_now', false );
				echo '<p>' . esc_html__( 'Approve SEO & Publish immediately publishes the article only after SEO verification. Review the content first.', 'itech-content-publisher' ) . '</p>';
			}
			echo '</form>';
		} else {
			echo '<p>' . esc_html__( 'Exactly one supported SEO plugin and nonempty suggestions are required.', 'itech-content-publisher' ) . '</p>';
		}
		echo '</div>';
	}
	public static function handle() {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'POST required.', 'itech-content-publisher' ), '', array( 'response' => 405 ) );
		}
		$id = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		check_admin_referer( 'itech_cp_apply_seo_' . $id );
		$fingerprint = isset( $_POST['fingerprint'] ) && is_string( $_POST['fingerprint'] ) ? sanitize_text_field( wp_unslash( $_POST['fingerprint'] ) ) : '';
		$result = isset( $_POST['publish_now'] ) ? self::approve_and_publish( $id, $fingerprint ) : ITech_CP_Storage::lock( static function () use ( $id, $fingerprint ) { return self::apply( $id, $fingerprint ); } );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ) );
		exit;
	}
}
