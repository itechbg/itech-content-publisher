<?php
/**
 * Plugin Name: iTech Content Publisher
 * Description: Create and review WordPress article drafts with restricted REST and MCP abilities.
 * Version: 1.1.2
 * Requires at least: 6.9
 * Requires PHP: 7.4
 * Author: iTech BG
 * Author URI: https://itech.bg/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: itech-content-publisher
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/includes/class-itech-cp-storage.php';
require_once __DIR__ . '/includes/class-itech-cp-editorial.php';
require_once __DIR__ . '/includes/class-itech-cp-seo.php';
require_once __DIR__ . '/includes/class-itech-cp-seo-fields.php';
require_once __DIR__ . '/includes/class-itech-cp-woo.php';
require_once __DIR__ . '/includes/class-itech-cp-studio.php';
require_once __DIR__ . '/includes/class-itech-cp-connections.php';
require_once __DIR__ . '/includes/class-itech-cp-setup.php';
require_once __DIR__ . '/includes/class-itech-cp-oauth.php';

final class ITech_CP_Publisher {
	const ROLE = 'itech_cp_author';
	const CAP = 'itech_cp_use';
	const MARKER = '_itech_cp_managed';

	public static function activate() {
		ITech_CP_Studio::initialize_brand();
		ITech_CP_Storage::install();
		add_role( self::ROLE, __( 'iTech Content Author', 'itech-content-publisher' ), array(
			'read' => true, 'edit_posts' => true, 'upload_files' => true, self::CAP => true,
		) );
	}
	public static function allowed() {
		$user = wp_get_current_user();
		return is_user_logged_in() && array( self::ROLE ) === array_values( $user->roles )
			&& current_user_can( self::CAP ) && current_user_can( 'edit_posts' )
			&& ! current_user_can( 'publish_posts' ) && ! current_user_can( 'edit_others_posts' )
			&& ! current_user_can( 'manage_options' );
	}
	public static function protect_review( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'edit_post', 'delete_post' ), true ) || empty( $args[0] ) ) {
			return $caps;
		}
		$user = get_userdata( $user_id );
		$post = get_post( (int) $args[0] );
		if ( $user && in_array( self::ROLE, $user->roles, true ) && $post
			&& 'post' === $post->post_type && get_post_meta( $post->ID, self::MARKER, true )
			&& 'draft' !== $post->post_status ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}
	private static function denied() {
		return new WP_Error( 'itech_cp_denied', __( 'This action is not permitted.', 'itech-content-publisher' ), array( 'status' => 403 ) );
	}
	private static function invalid() {
		return new WP_Error( 'itech_cp_invalid', __( 'Invalid article data.', 'itech-content-publisher' ), array( 'status' => 400 ) );
	}
	private static function managed_draft( $id ) {
		$post = get_post( $id );
		if ( ! $post || 'post' !== $post->post_type || 'draft' !== $post->post_status ||
			(int) $post->post_author !== get_current_user_id() || ! get_post_meta( $id, self::MARKER, true ) ||
			! current_user_can( 'edit_post', $id ) ) {
			return false;
		}
		return $post;
	}
	public static function rest_routes() {
		foreach ( ITech_CP_Studio::ALL_TOOLS as $name ) {
			register_rest_route( 'itech-content/v1', '/' . $name, array(
				'methods' => 'search-public' === $name ? WP_REST_Server::READABLE : WP_REST_Server::CREATABLE,
				'permission_callback' => static function () use ( $name ) { return ITech_CP_Studio::permitted( $name ); },
				'callback' => static function ( $request ) use ( $name ) {
					$ability = wp_get_ability( 'itech-content/' . $name );
					if ( ! $ability ) {
						return new WP_Error( 'itech_cp_unavailable', __( 'Ability unavailable.', 'itech-content-publisher' ), array( 'status' => 503 ) );
					}
					$input = 'search-public' === $name ? array( 'query' => $request->get_param( 'query' ) ) : $request->get_json_params();
					if ( 'search-public' !== $name && is_array( $input ) && array_key_exists( 'input', $input ) ) {
						$input = $input['input'];
					}
					$result = $ability->execute( $input );
					return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
				},
			) );
		}
	}
	public static function category() {
		wp_register_ability_category( 'itech-content', array(
			'label' => __( 'Article publishing', 'itech-content-publisher' ),
			'description' => __( 'Prepare articles for editorial review.', 'itech-content-publisher' ),
		) );
	}
	public static function abilities() {
		$meta = array( 'show_in_rest' => true, 'public' => true, 'mcp' => array( 'public' => true, 'type' => 'tool' ) );
		$fields = array(
			'id' => array( 'type' => 'integer', 'minimum' => 1 ),
			'expected_revision' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$' ),
			'title' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ),
			'content' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 150000 ),
			'excerpt' => array( 'type' => 'string', 'maxLength' => 1000 ),
			'slug' => array( 'type' => 'string', 'maxLength' => 200 ),
			'categories' => array( 'type' => 'array', 'maxItems' => 20, 'items' => array( 'type' => 'integer', 'minimum' => 1 ) ),
			'tags' => array( 'type' => 'array', 'maxItems' => 20, 'items' => array( 'type' => 'integer', 'minimum' => 1 ) ),
			'featured_media' => array( 'type' => 'integer', 'minimum' => 0 ),
			'seo_title' => array( 'type' => 'string', 'maxLength' => 200 ),
			'seo_description' => array( 'type' => 'string', 'maxLength' => 500 ),
			'focus_keyword' => array( 'type' => 'string', 'maxLength' => 150 ),
			'og_title' => array( 'type' => 'string', 'maxLength' => 200 ),
			'og_description' => array( 'type' => 'string', 'maxLength' => 500 ),
			'twitter_title' => array( 'type' => 'string', 'maxLength' => 200 ),
			'twitter_description' => array( 'type' => 'string', 'maxLength' => 500 ),
			'canonical' => array( 'type' => 'string', 'maxLength' => 500 ),
			'planned_date' => array( 'type' => 'string', 'maxLength' => 10 ),
		);
		$defs = array(
			'save-draft' => array(
				'label' => __( 'Save article draft', 'itech-content-publisher' ),
				'description' => __( 'Create or replace your own managed draft. Never publishes. SEO suggestions are stored for review.', 'itech-content-publisher' ),
				'input_schema' => array( 'type' => 'object', 'properties' => $fields, 'required' => array( 'title', 'content' ), 'additionalProperties' => false ),
				'execute_callback' => array( __CLASS__, 'save' ),
			),
			'submit-review' => array(
				'label' => __( 'Submit article for review', 'itech-content-publisher' ),
				'description' => __( 'Move your own managed draft to pending review.', 'itech-content-publisher' ),
				'input_schema' => array( 'type' => 'object', 'properties' => array( 'id' => $fields['id'] ), 'required' => array( 'id' ), 'additionalProperties' => false ),
				'execute_callback' => array( __CLASS__, 'submit' ),
			),
			'search-public' => array(
				'label' => __( 'Search published articles', 'itech-content-publisher' ),
				'description' => __( 'Find public articles for internal links and duplicate checks.', 'itech-content-publisher' ),
				'input_schema' => array( 'type' => 'object', 'properties' => array( 'query' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ) ), 'required' => array( 'query' ), 'additionalProperties' => false ),
				'execute_callback' => array( __CLASS__, 'search' ),
			),
		);
		$defs += ITech_CP_Studio::definitions();
		foreach ( $defs as $name => $definition ) {
			$definition['category'] = 'itech-content';
			$definition['permission_callback'] = static function () use ( $name ) { return ITech_CP_Studio::permitted( $name ); };
			$callback = $definition['execute_callback'];
			$definition['execute_callback'] = static function ( $input ) use ( $name, $callback ) { return ITech_CP_Studio::execute( $name, $callback, $input ); };
			$definition['meta'] = $meta;
			$definition['meta']['annotations'] = array( 'readonly' => ! in_array( $name, array( 'save-draft', 'submit-review', 'rollback-draft', 'media-alt', 'upload-image', 'set-featured-image', 'restore-revision', 'woo-seo-propose', 'woo-seo-withdraw' ), true ) );
			wp_register_ability( 'itech-content/' . $name, $definition );
		}
	}
	public static function save( $input ) {
		if ( ! self::allowed() ) {
			return self::denied();
		}
		$title = sanitize_text_field( $input['title'] ?? '' );
		$content = wp_kses_post( $input['content'] ?? '' );
		if ( '' === $title || '' === trim( $content ) ) {
			return self::invalid();
		}
		$id = isset( $input['id'] ) ? absint( $input['id'] ) : 0;
		if ( $id && ! self::managed_draft( $id ) ) {
			return self::denied();
		}
		$before = $id ? ITech_CP_Studio::snapshot( $id ) : false;
		if ( isset( $input['expected_revision'] ) && ( ! $before || ! hash_equals( ITech_CP_Editorial::fingerprint( $before ), $input['expected_revision'] ) ) ) { return ITech_CP_Studio::error( __( 'Draft changed; read it again before editing.', 'itech-content-publisher' ), 409 ); }
		if ( ! empty( $input['canonical'] ) && ( 'https' !== wp_parse_url( $input['canonical'], PHP_URL_SCHEME ) || wp_parse_url( $input['canonical'], PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) ) { return self::invalid(); }
		if ( ! empty( $input['planned_date'] ) && ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $input['planned_date'] ) || ! checkdate( (int) substr( $input['planned_date'], 5, 2 ), (int) substr( $input['planned_date'], 8, 2 ), (int) substr( $input['planned_date'], 0, 4 ) ) ) ) { return self::invalid(); }
		$auto_slug = ! $id && ! empty( $input['focus_keyword'] ) ? ITech_CP_Studio::slug_suggestion( $input['focus_keyword'] ) : '';
		$slug = sanitize_title( $input['slug'] ?? ( $id ? $before['slug'] : ( $auto_slug ?: $title ) ) );
		if ( '' === $slug ) {
			return self::invalid();
		}
		// All managed write tools are serialized by the Studio database lock.
		$existing = get_posts( array( 'name' => $slug, 'post_type' => 'post',
			'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'fields' => 'ids', 'numberposts' => 2 ) );
		if ( array_diff( $existing, array( $id ) ) ) {
			return new WP_Error( 'itech_cp_duplicate', __( 'An article already uses this slug.', 'itech-content-publisher' ), array( 'status' => 409 ) );
		}
		$post = array(
			'post_type' => 'post', 'post_status' => 'draft', 'post_author' => get_current_user_id(),
			'post_title' => $title, 'post_content' => $content, 'post_name' => $slug,
		);
		if ( $id ) {
			$post['ID'] = $id;
		}
		if ( isset( $input['excerpt'] ) ) {
			$post['post_excerpt'] = sanitize_textarea_field( $input['excerpt'] );
		}
		foreach ( array( 'categories' => 'category', 'tags' => 'post_tag' ) as $key => $taxonomy ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}
			$terms = array_map( 'absint', $input[ $key ] );
			$tax = get_taxonomy( $taxonomy );
			if ( ! $tax || ! current_user_can( $tax->cap->assign_terms ) ) {
				return self::denied();
			}
			foreach ( $terms as $term ) {
				if ( ! term_exists( $term, $taxonomy ) ) {
					return self::invalid();
				}
			}
			if ( 'category' === $taxonomy ) {
				$post['post_category'] = $terms;
			} else {
				$post['tax_input']['post_tag'] = $terms;
			}
		}
		if ( ! empty( $input['featured_media'] ) ) {
			$media = absint( $input['featured_media'] );
			$attachment = get_post( $media );
			if ( ! $attachment || (int) $attachment->post_author !== get_current_user_id() ||
				! wp_attachment_is_image( $media ) || ! current_user_can( 'edit_post', $media ) ) {
				return self::denied();
			}
		}
		$result = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		update_post_meta( $result, self::MARKER, 1 );
		foreach ( array( 'seo_title', 'seo_description', 'focus_keyword', 'og_title', 'og_description', 'twitter_title', 'twitter_description', 'canonical', 'planned_date' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				update_post_meta( $result, '_itech_cp_' . $key, wp_slash( sanitize_text_field( $input[ $key ] ) ) );
			}
		}
		if ( isset( $input['featured_media'] ) ) {
			if ( $input['featured_media'] ) {
				set_post_thumbnail( $result, absint( $input['featured_media'] ) );
			} else {
				delete_post_thumbnail( $result );
			}
		}
		ITech_CP_Studio::remember( $result, $before );
		return array( 'id' => $result, 'status' => get_post_status( $result ), 'revision' => ITech_CP_Editorial::fingerprint( ITech_CP_Studio::snapshot( $result ) ) );
	}
	public static function submit( $input ) {
		if ( ! self::allowed() || ! self::managed_draft( absint( $input['id'] ?? 0 ) ) ) {
			return self::denied();
		}
		$id = absint( $input['id'] );
		$result = wp_update_post( array( 'ID' => $id, 'post_status' => 'pending' ), true );
		return is_wp_error( $result ) ? $result : array( 'id' => $id, 'status' => get_post_status( $id ) );
	}
	public static function search( $input ) {
		if ( ! self::allowed() ) {
			return self::denied();
		}
		$items = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish',
			'has_password' => false, 'numberposts' => 20, 's' => sanitize_text_field( $input['query'] ?? '' ) ) );
		$output = array();
		foreach ( $items as $post ) {
			$output[] = array( 'id' => $post->ID, 'title' => get_the_title( $post ), 'url' => get_permalink( $post ) );
		}
		return $output;
	}
	public static function boxes( $post ) {
		if ( get_post_meta( $post->ID, self::MARKER, true ) ) {
			add_meta_box( 'itech-cp-review', __( 'iTech editorial review', 'itech-content-publisher' ), array( __CLASS__, 'review_box' ), 'post', 'normal' );
		}
	}
	public static function review_box( $post ) {
		echo '<p>' . esc_html__( 'Confirm SEO suggestions before publishing. Only a separate editor can apply them to the active SEO plugin.', 'itech-content-publisher' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'SEO title', 'itech-content-publisher' ) . '</strong><br>' . esc_html( get_post_meta( $post->ID, '_itech_cp_seo_title', true ) ) . '</p>';
		echo '<p><strong>' . esc_html__( 'SEO description', 'itech-content-publisher' ) . '</strong><br>' . esc_html( get_post_meta( $post->ID, '_itech_cp_seo_description', true ) ) . '</p>';
		foreach ( array( 'focus_keyword', 'og_title', 'og_description', 'twitter_title', 'twitter_description', 'canonical', 'planned_date' ) as $field ) {
			$value = get_post_meta( $post->ID, '_itech_cp_' . $field, true );
			if ( $value ) { echo '<p><strong>' . esc_html( $field ) . '</strong>: ' . esc_html( $value ) . '</p>'; }
		}
		if ( ITech_CP_SEO::can_review( $post->ID ) ) {
			echo '<p><a class="button" href="' . esc_url( ITech_CP_SEO::review_url( $post->ID ) ) . '">' . esc_html__( 'Review and apply SEO suggestions', 'itech-content-publisher' ) . '</a></p>';
		}
	}
}
register_activation_hook( __FILE__, array( 'ITech_CP_Publisher', 'activate' ) );
add_action( 'wp_abilities_api_categories_init', array( 'ITech_CP_Publisher', 'category' ) );
add_action( 'wp_abilities_api_init', array( 'ITech_CP_Publisher', 'abilities' ) );
add_action( 'add_meta_boxes_post', array( 'ITech_CP_Publisher', 'boxes' ) );

add_filter( 'map_meta_cap', array( 'ITech_CP_Publisher', 'protect_review' ), 10, 4 );
add_action( 'admin_menu', array( 'ITech_CP_SEO', 'menu' ) );
add_action( 'admin_post_itech_cp_apply_seo', array( 'ITech_CP_SEO', 'handle' ) );

add_action( 'rest_api_init', array( 'ITech_CP_Publisher', 'rest_routes' ) );

add_action( 'admin_menu', array( 'ITech_CP_Studio', 'menu' ) );
add_action( 'admin_post_itech_cp_settings', array( 'ITech_CP_Studio', 'save_settings' ) );
add_action( 'rest_api_init', array( 'ITech_CP_Connections', 'metadata_route' ) );
add_filter( 'rest_authentication_errors', array( 'ITech_CP_Connections', 'authenticate' ), 90 );
add_filter( 'rest_post_dispatch', array( 'ITech_CP_Connections', 'challenge' ), 10, 3 );

add_action( 'admin_init', array( 'ITech_CP_Studio', 'maybe_initialize_brand' ) );

add_action( 'admin_post_itech_cp_provision', array( 'ITech_CP_Setup', 'handle_provision' ) );
add_action( 'admin_post_itech_cp_revoke', array( 'ITech_CP_Setup', 'handle_revoke' ) );

add_action( 'mcp_adapter_init', array( 'ITech_CP_OAuth', 'server' ) );
add_action( 'parse_request', array( 'ITech_CP_OAuth', 'discovery' ), 0 );
add_action( 'rest_api_init', array( 'ITech_CP_OAuth', 'routes' ) );
add_filter( 'rest_authentication_errors', array( 'ITech_CP_OAuth', 'authenticate' ), 99 );
add_filter( 'rest_post_dispatch', array( 'ITech_CP_OAuth', 'challenge' ), 20, 3 );
add_action( 'admin_post_itech_cp_oauth_authorize', array( 'ITech_CP_OAuth', 'authorize' ) );
add_action( 'admin_post_nopriv_itech_cp_oauth_authorize', array( 'ITech_CP_OAuth', 'authorize' ) );
add_action( 'admin_post_itech_cp_oauth_configure', array( 'ITech_CP_OAuth', 'handle_configure' ) );

add_action( 'init', array( 'ITech_CP_Storage', 'install' ), 5 );
add_action( 'itech_cp_cleanup', array( 'ITech_CP_Storage', 'cleanup' ) );
register_deactivation_hook( __FILE__, array( 'ITech_CP_Storage', 'deactivate' ) );
add_filter( 'rest_pre_dispatch', array( 'ITech_CP_Editorial', 'restrict_rest' ), 10, 3 );
add_filter( 'xmlrpc_enabled', array( 'ITech_CP_Editorial', 'restrict_xmlrpc' ) );
add_action( 'admin_post_itech_cp_audit_export', array( 'ITech_CP_Editorial', 'export_audit' ) );
add_action( 'admin_post_itech_cp_preset', array( 'ITech_CP_Editorial', 'save_preset' ) );
add_filter( 'wp_authenticate_user', array( 'ITech_CP_Editorial', 'xmlrpc_user' ) );
add_action( 'wp_authenticate_application_password_errors', array( 'ITech_CP_Editorial', 'xmlrpc_app_password' ), 10, 2 );

add_action( 'admin_menu', array( 'ITech_CP_Woo', 'menu' ) );
add_action( 'admin_post_itech_cp_woo_review', array( 'ITech_CP_Woo', 'handle' ) );
