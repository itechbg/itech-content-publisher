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
	public static function suggestions( $id ) {
		$data = array();
		foreach ( array( 'seo_title' => 'title', 'seo_description' => 'description' ) as $meta => $field ) {
			// Empty suggestions never erase an existing SEO value.
			$value = sanitize_text_field( get_post_meta( $id, '_itech_cp_' . $meta, true ) );
			if ( '' !== $value ) {
				$data[ $field ] = $value;
			}
		}
		return $data;
	}
	public static function fingerprint( $id ) {
		return hash( 'sha256', wp_json_encode( array( $id, self::providers(), self::suggestions( $id ), get_post_modified_time( 'U', true, $id ), self::current( $id ) ) ) );
	}
	public static function current( $id ) {
		$providers = self::providers();
		if ( count( $providers ) !== 1 || ! self::can_review( $id ) ) { return array(); }
		if ( 'rankmath' === $providers[0] ) {
			return array( 'title' => get_post_meta( $id, 'rank_math_title', true ), 'description' => get_post_meta( $id, 'rank_math_description', true ) );
		}
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $id );
		$request->set_param( 'context', 'edit' );
		$response = rest_do_request( $request );
		if ( $response->is_error() ) { return array(); }
		$data = $response->get_data();
		return 'yoast' === $providers[0] ? array( 'title' => $data['meta']['_yoast_wpseo_title'] ?? '', 'description' => $data['meta']['_yoast_wpseo_metadesc'] ?? '' ) : array( 'title' => $data['aioseo_meta_data']['title'] ?? '', 'description' => $data['aioseo_meta_data']['description'] ?? '' );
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
		if ( 'rankmath' === $provider ) {
			if ( ! is_callable( array( '\RankMath\Helper', 'has_cap' ) ) || ! \RankMath\Helper::has_cap( 'onpage_general' ) ) {
				return self::failure( __( 'Rank Math on-page permission is required.', 'itech-content-publisher' ) );
			}
			$keys = array( 'title' => 'rank_math_title', 'description' => 'rank_math_description' );
			foreach ( $data as $field => $value ) {
				update_post_meta( $id, $keys[ $field ], wp_slash( $value ) );
				if ( get_post_meta( $id, $keys[ $field ], true ) !== $value ) {
					foreach ( $data as $restore => $unused ) { if ( array_key_exists( $restore, $before ) ) { update_post_meta( $id, $keys[ $restore ], wp_slash( $before[ $restore ] ) ); } }
					return self::failure( __( 'Rank Math did not save all values. Previous values were restored where possible; verify the SEO panel.', 'itech-content-publisher' ) );
				}
			}
		} else {
			if ( 'yoast' === $provider ) {
				if ( version_compare( WPSEO_VERSION, '29.0', '<' ) ) {
					return self::failure( __( 'Yoast SEO 29.0 or later is required for REST metadata updates.', 'itech-content-publisher' ) );
				}
				$keys = array( 'title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc' );
				$payload = array( 'meta' => array() );
				foreach ( $data as $field => $value ) {
					$payload['meta'][ $keys[ $field ] ] = $value;
				}
			} else {
				if ( ! current_user_can( 'aioseo_page_general_settings' ) ) {
					return self::failure( __( 'AIOSEO general page permission is required.', 'itech-content-publisher' ) );
				}
				$payload = array( 'aioseo_meta_data' => $data );
			}
			// Use the registered core REST route, not a network request or direct SQL.
			$route = '/wp/v2/posts/' . $id;
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( array_merge( array( 'context' => 'edit' ), $payload ) ) );
			$response = rest_do_request( $request );
			if ( $response->is_error() ) {
				return self::failure( __( 'SEO provider rejected the update. Check its permissions and configuration.', 'itech-content-publisher' ) );
			}
			$read = new WP_REST_Request( 'GET', $route );
			$read->set_param( 'context', 'edit' );
			$verified = rest_do_request( $read );
			$result = $verified->get_data();
			if ( $verified->is_error() ) {
				return self::failure( __( 'Unable to verify saved SEO metadata.', 'itech-content-publisher' ) );
			}
			foreach ( $data as $field => $value ) {
				$stored = 'yoast' === $provider ? ( $result['meta'][ $keys[ $field ] ] ?? null ) : ( $result['aioseo_meta_data'][ $field ] ?? null );
				if ( $stored !== $value ) {
					return self::failure( __( 'SEO metadata could not be verified. Check the provider editor.', 'itech-content-publisher' ) );
				}
			}
		}
		update_post_meta( $id, '_itech_cp_seo_review', array( 'provider' => $provider, 'user_id' => get_current_user_id(), 'time' => gmdate( 'c' ), 'fields' => array_keys( $data ), 'previous' => $before ) );
		ITech_CP_Studio::audit( array( 'user' => get_current_user_id(), 'tool' => 'seo-review', 'status' => 'ok', 'post' => $id ) );
		return true;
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
		$current = self::current( $id );
		foreach ( self::suggestions( $id ) as $field => $value ) {
			if ( isset( $current[ $field ] ) ) { echo '<p>' . esc_html__( 'Current:', 'itech-content-publisher' ) . ' ' . esc_html( $current[ $field ] ) . '</p>'; }
			echo '<p><strong>' . esc_html( $field ) . '</strong>: ' . esc_html( $value ) . '</p>';
		}
		if ( 1 === count( $providers ) && self::suggestions( $id ) ) {
			echo '<p>' . esc_html__( 'Applying replaces the displayed SEO fields only; it does not publish the article. Review existing SEO values in your SEO plugin first.', 'itech-content-publisher' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'itech_cp_apply_seo_' . $id );
			echo '<input type="hidden" name="action" value="itech_cp_apply_seo"><input type="hidden" name="post_id" value="' . esc_attr( $id ) . '"><input type="hidden" name="fingerprint" value="' . esc_attr( self::fingerprint( $id ) ) . '">';
			submit_button( __( 'Apply displayed SEO suggestions', 'itech-content-publisher' ) );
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
		$result = self::apply( $id, $fingerprint );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ) );
		exit;
	}
}
