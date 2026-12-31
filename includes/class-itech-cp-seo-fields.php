<?php
/** Allowlisted editorial metadata for Yoast and Rank Math. */
defined( 'ABSPATH' ) || exit;

final class ITech_CP_SEO_Fields {
	const LIMITS = array( 'title' => 200, 'description' => 500, 'focus_keyword' => 150, 'og_title' => 200, 'og_description' => 500, 'twitter_title' => 200, 'twitter_description' => 500 );

	public static function keys( $provider ) {
		if ( 'yoast' === $provider ) {
			return array( 'title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc', 'focus_keyword' => '_yoast_wpseo_focuskw', 'og_title' => '_yoast_wpseo_opengraph-title', 'og_description' => '_yoast_wpseo_opengraph-description', 'twitter_title' => '_yoast_wpseo_twitter-title', 'twitter_description' => '_yoast_wpseo_twitter-description' );
		}
		if ( 'rankmath' === $provider ) {
			return array( 'title' => 'rank_math_title', 'description' => 'rank_math_description', 'focus_keyword' => 'rank_math_focus_keyword', 'og_title' => 'rank_math_facebook_title', 'og_description' => 'rank_math_facebook_description', 'twitter_title' => 'rank_math_twitter_title', 'twitter_description' => 'rank_math_twitter_description' );
		}
		return array();
	}
	public static function clean( $input ) {
		$data = array();
		foreach ( self::LIMITS as $field => $limit ) {
			if ( ! isset( $input[ $field ] ) ) { continue; }
			if ( ! is_string( $input[ $field ] ) ) { return ITech_CP_Studio::error( __( 'Invalid SEO field.', 'itech-content-publisher' ) ); }
			// SEO text may contain legitimate ampersands and apostrophes; no HTML/URL directives.
			$value = sanitize_text_field( $input[ $field ] );
			$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
			if ( $length > $limit || '' === $value ) { return ITech_CP_Studio::error( __( 'SEO fields must be nonempty and within the limit.', 'itech-content-publisher' ) ); }
			$data[ $field ] = $value;
		}
		return $data;
	}
	public static function read( $id, $provider ) {
		$result = array();
		foreach ( self::keys( $provider ) as $field => $key ) {
			$value = get_post_meta( $id, $key, true );
			$result[ $field ] = is_string( $value ) ? $value : '';
		}
		return $result;
	}
	public static function supported( $provider ) {
		return 'rankmath' === $provider ? is_callable( array( '\RankMath\Helper', 'has_cap' ) ) : ( 'yoast' === $provider && is_callable( array( 'WPSEO_Meta', 'set_value' ) ) );
	}
	private static function permitted( $id, $provider, $data ) {
		if ( ! current_user_can( 'edit_post', $id ) || current_user_can( ITech_CP_Publisher::CAP ) || ! self::supported( $provider ) ) { return false; }
		if ( 'yoast' === $provider ) { return current_user_can( 'wpseo_edit_advanced_metadata' ); }
		if ( ! \RankMath\Helper::has_cap( 'onpage_general' ) ) { return false; }
		return ! array_intersect( array_keys( $data ), array( 'og_title', 'og_description', 'twitter_title', 'twitter_description' ) ) || \RankMath\Helper::has_cap( 'onpage_social' );
	}
	private static function write( $id, $provider, $key, $value ) {
		if ( 'yoast' === $provider ) {
			WPSEO_Meta::set_value( substr( $key, strlen( '_yoast_wpseo_' ) ), wp_slash( $value ), $id );
		} else {
			update_post_meta( $id, $key, wp_slash( $value ) );
		}
		return get_post_meta( $id, $key, true ) === $value;
	}
	/** Called by explicit human review only. Never accepts arbitrary provider keys. */
	public static function apply( $id, $provider, $input ) {
		$data = self::clean( $input );
		if ( is_wp_error( $data ) ) { return $data; }
		$post = get_post( $id );
		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'product' ), true ) || array( $provider ) !== ITech_CP_SEO::providers() || ! $data || ! self::permitted( $id, $provider, $data ) ) {
			return ITech_CP_Studio::error( __( 'SEO provider permissions or configuration do not allow this update.', 'itech-content-publisher' ), 403 );
		}
		$keys = self::keys( $provider );
		$before = array();
		foreach ( $data as $field => $value ) {
			$key = $keys[ $field ];
			$before[ $key ] = array( 'exists' => metadata_exists( 'post', $id, $key ), 'value' => get_post_meta( $id, $key, true ) );
			if ( $before[ $key ]['exists'] && ! is_string( $before[ $key ]['value'] ) ) { return ITech_CP_Studio::error( __( 'Unexpected provider metadata format. Review manually.', 'itech-content-publisher' ), 409 ); }
		}
		$ok = true;
		foreach ( $data as $field => $value ) { if ( ! self::write( $id, $provider, $keys[ $field ], $value ) ) { $ok = false; break; } }
		// Yoast builds indexables on a normal WordPress post update. No content/status fields are supplied.
		// This may update modified time and run normal site/plugin save hooks.
		if ( $ok && 'yoast' === $provider ) { $ok = ! is_wp_error( wp_update_post( array( 'ID' => $id ), true ) ); }
		if ( $ok ) {
			foreach ( $data as $field => $value ) { if ( get_post_meta( $id, $keys[ $field ], true ) !== $value ) { $ok = false; break; } }
		}
		if ( ! $ok ) {
			foreach ( $before as $key => $old ) {
				if ( $old['exists'] ) { self::write( $id, $provider, $key, $old['value'] ); } else { delete_post_meta( $id, $key ); }
			}
			if ( 'yoast' === $provider ) { wp_update_post( array( 'ID' => $id ), true ); }
			return ITech_CP_Studio::error( __( 'Metadata could not be verified; restoration attempted. Check the provider editor.', 'itech-content-publisher' ), 409 );
		}
		return true;
	}
}
