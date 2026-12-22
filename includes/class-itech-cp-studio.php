<?php
/** Editorial tools, scoped permissions, audit and bounded draft recovery. */
defined( 'ABSPATH' ) || exit;

final class ITech_CP_Studio {
	const DEFAULT_TOOLS = array( 'save-draft', 'submit-review', 'search-public' );
	const ALL_TOOLS = array( 'save-draft', 'submit-review', 'search-public', 'list-drafts', 'get-draft', 'rollback-draft', 'list-media', 'media-alt', 'list-terms', 'quality-check', 'internal-links', 'editorial-calendar', 'site-context', 'connection-doctor', 'search-console', 'analytics-report' );

	public static function permitted( $name ) {
		if ( ! ITech_CP_Publisher::allowed() || ! in_array( $name, self::ALL_TOOLS, true ) ) {
			return false;
		}
		$selected = get_user_meta( get_current_user_id(), '_itech_cp_permissions', true );
		return in_array( $name, is_array( $selected ) ? $selected : self::DEFAULT_TOOLS, true );
	}
	public static function error( $message, $status = 400 ) {
		return new WP_Error( 'itech_cp_studio', $message, array( 'status' => $status ) );
	}
	public static function execute( $name, $callback, $input ) {
		if ( ! self::permitted( $name ) ) {
			return self::error( __( 'Tool disabled for this agent.', 'itech-content-publisher' ), 403 );
		}
		// Best-effort application-level quota. Infrastructure limits are also recommended.
		$key = 'itech_cp_rate_' . get_current_user_id() . '_' . floor( time() / 60 );
		$count = (int) get_transient( $key );
		$limit = max( 5, min( 120, (int) get_option( 'itech_cp_rate_limit', 30 ) ) );
		if ( $count >= $limit ) {
			return self::error( __( 'Rate limit exceeded; retry next minute.', 'itech-content-publisher' ), 429 );
		}
		set_transient( $key, $count + 1, 120 );
		$result = call_user_func( $callback, $input );
		$event = array( 'time' => gmdate( 'c' ), 'user' => get_current_user_id(), 'tool' => $name, 'status' => is_wp_error( $result ) ? 'error' : 'ok' );
		if ( is_array( $input ) && isset( $input['id'] ) ) {
			$event['post'] = absint( $input['id'] );
		} elseif ( is_array( $result ) && isset( $result['id'] ) ) {
			$event['post'] = absint( $result['id'] );
		}
		self::audit( $event );
		return $result;
	}
	public static function audit( $event ) {
		$events = get_option( 'itech_cp_activity', array() );
		$events = is_array( $events ) ? $events : array();
		$events[] = $event;
		update_option( 'itech_cp_activity', array_slice( $events, -200 ), false );
	}
	public static function owned( $id ) {
		$post = get_post( $id );
		return $post && 'post' === $post->post_type && 'draft' === $post->post_status
			&& (int) $post->post_author === get_current_user_id()
			&& get_post_meta( $id, '_itech_cp_managed', true )
			&& current_user_can( 'edit_post', $id ) ? $post : false;
	}
	public static function snapshot( $id ) {
		$p = self::owned( $id );
		if ( ! $p ) {
			return false;
		}
		$data = array( 'title' => $p->post_title, 'content' => $p->post_content, 'excerpt' => $p->post_excerpt, 'slug' => $p->post_name,
			'categories' => array_map( 'intval', wp_get_post_categories( $id ) ),
			'tags' => array_map( 'intval', wp_get_post_tags( $id, array( 'fields' => 'ids' ) ) ),
			'featured_media' => (int) get_post_thumbnail_id( $id ) );
		foreach ( array( 'seo_title', 'seo_description', 'focus_keyword', 'og_title', 'og_description', 'canonical', 'planned_date' ) as $key ) {
			$data[ $key ] = (string) get_post_meta( $id, '_itech_cp_' . $key, true );
		}
		return $data;
	}
	public static function remember( $id, $before ) {
		if ( $before && ( $after = self::snapshot( $id ) ) ) {
			update_post_meta( $id, '_itech_cp_undo', wp_slash( wp_json_encode( array( 'before' => $before, 'after' => hash( 'sha256', wp_json_encode( $after ) ), 'expires' => time() + 72 * HOUR_IN_SECONDS ) ) ) );
		}
	}
	public static function rollback( $input ) {
		$id = absint( $input['id'] );
		$current = self::snapshot( $id );
		$record = json_decode( (string) get_post_meta( $id, '_itech_cp_undo', true ), true );
		if ( ! $current || ! is_array( $record ) || ( $record['expires'] ?? 0 ) < time() || ! hash_equals( $record['after'] ?? '', hash( 'sha256', wp_json_encode( $current ) ) ) ) {
			return self::error( __( 'No current recoverable snapshot; draft may have changed.', 'itech-content-publisher' ), 409 );
		}
		$input = $record['before'];
		$input['id'] = $id;
		$result = ITech_CP_Publisher::save( $input );
		if ( ! is_wp_error( $result ) ) {
			delete_post_meta( $id, '_itech_cp_undo' );
		}
		return $result;
	}
	private static function spec( $label, $description, $method, $properties = array(), $required = array() ) {
		return array( 'label' => $label, 'description' => $description, 'input_schema' => array( 'type' => 'object', 'properties' => $properties ?: new stdClass(), 'required' => $required, 'additionalProperties' => false ), 'execute_callback' => array( __CLASS__, $method ) );
	}
	public static function definitions() {
		$id = array( 'id' => array( 'type' => 'integer', 'minimum' => 1 ) );
		$query = array( 'query' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200 ) );
		// A harmless optional page argument avoids empty schema serialization differences.
		$page = array( 'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100 ) );
		return array(
			'list-drafts' => self::spec( __( 'List own drafts', 'itech-content-publisher' ), __( 'List managed drafts authored by this agent.', 'itech-content-publisher' ), 'list_drafts', $page ),
			'get-draft' => self::spec( __( 'Get own draft', 'itech-content-publisher' ), __( 'Inspect a managed draft before editing.', 'itech-content-publisher' ), 'get_draft', $id, array( 'id' ) ),
			'rollback-draft' => self::spec( __( 'Undo last draft edit', 'itech-content-publisher' ), __( 'Restore the last snapshot when unchanged and within 72 hours.', 'itech-content-publisher' ), 'rollback', $id, array( 'id' ) ),
			'list-media' => self::spec( __( 'List own media', 'itech-content-publisher' ), __( 'Find the agent’s existing image uploads.', 'itech-content-publisher' ), 'list_media', $page ),
			'media-alt' => self::spec( __( 'Edit image alt text', 'itech-content-publisher' ), __( 'Update alt text for an owned image.', 'itech-content-publisher' ), 'media_alt', $id + array( 'alt' => array( 'type' => 'string', 'maxLength' => 300 ) ), array( 'id', 'alt' ) ),
			'list-terms' => self::spec( __( 'List terms', 'itech-content-publisher' ), __( 'Find category and tag IDs.', 'itech-content-publisher' ), 'terms', $page ),
			'quality-check' => self::spec( __( 'Content quality check', 'itech-content-publisher' ), __( 'Inspect draft headings, SEO lengths, links and repeated titles without network requests.', 'itech-content-publisher' ), 'quality', $id, array( 'id' ) ),
			'internal-links' => self::spec( __( 'Internal link suggestions', 'itech-content-publisher' ), __( 'Find relevant published articles.', 'itech-content-publisher' ), 'links', $query, array( 'query' ) ),
			'editorial-calendar' => self::spec( __( 'Editorial calendar', 'itech-content-publisher' ), __( 'List own managed posts and their statuses or scheduled dates.', 'itech-content-publisher' ), 'calendar', $page ),
			'site-context' => self::spec( __( 'Site context', 'itech-content-publisher' ), __( 'Read approved brand voice and editorial rules.', 'itech-content-publisher' ), 'context', $page ),
			'connection-doctor' => self::spec( __( 'Connection doctor', 'itech-content-publisher' ), __( 'Read safe connection diagnostics without revealing credentials.', 'itech-content-publisher' ), 'doctor', $page ),
			'search-console' => self::spec( __( 'Search Console report', 'itech-content-publisher' ), __( 'Read configured property’s recent top pages and search terms.', 'itech-content-publisher' ), 'gsc', $page ),
			'analytics-report' => self::spec( __( 'GA4 report', 'itech-content-publisher' ), __( 'Read configured property’s recent page traffic.', 'itech-content-publisher' ), 'ga4', $page ),
		);
	}
	public static function list_drafts( $input ) {
		return self::post_list( $input, array( 'draft' ) );
	}
	public static function calendar( $input ) {
		return self::post_list( $input, array( 'draft', 'pending', 'future', 'publish' ) );
	}
	private static function post_list( $input, $statuses ) {
		$posts = get_posts( array( 'post_type' => 'post', 'post_status' => $statuses, 'author' => get_current_user_id(), 'meta_key' => '_itech_cp_managed', 'numberposts' => 20, 'offset' => 20 * ( max( 1, absint( $input['page'] ?? 1 ) ) - 1 ), 'orderby' => 'date', 'order' => 'DESC' ) );
		return array_map( static function ( $p ) { return array( 'id' => $p->ID, 'title' => $p->post_title, 'status' => $p->post_status, 'date' => $p->post_date, 'planned_date' => get_post_meta( $p->ID, '_itech_cp_planned_date', true ) ); }, $posts );
	}
	public static function get_draft( $input ) {
		$data = self::snapshot( absint( $input['id'] ) );
		return $data ?: self::error( __( 'Draft not accessible.', 'itech-content-publisher' ), 403 );
	}
	public static function list_media( $input ) {
		$items = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image', 'author' => get_current_user_id(), 'numberposts' => 20, 'offset' => 20 * ( max( 1, absint( $input['page'] ?? 1 ) ) - 1 ) ) );
		return array_map( static function ( $p ) { return array( 'id' => $p->ID, 'title' => $p->post_title, 'url' => wp_get_attachment_url( $p->ID ), 'alt' => get_post_meta( $p->ID, '_wp_attachment_image_alt', true ) ); }, $items );
	}
	public static function media_alt( $input ) {
		$id = absint( $input['id'] );
		$p = get_post( $id );
		if ( ! $p || (int) $p->post_author !== get_current_user_id() || ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) || ( $p->post_parent && ! self::owned( $p->post_parent ) ) ) {
			return self::error( __( 'Image not accessible.', 'itech-content-publisher' ), 403 );
		}
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $input['alt'] ) ) );
		return array( 'id' => $id, 'alt' => get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	}
	public static function terms( $input ) {
		$terms = get_terms( array( 'taxonomy' => array( 'category', 'post_tag' ), 'hide_empty' => false, 'number' => 50, 'offset' => 50 * ( max( 1, absint( $input['page'] ?? 1 ) ) - 1 ) ) );
		return is_wp_error( $terms ) ? $terms : array_map( static function ( $t ) { return array( 'id' => $t->term_id, 'name' => $t->name, 'taxonomy' => $t->taxonomy ); }, $terms );
	}
	public static function links( $input ) {
		return ITech_CP_Publisher::search( $input );
	}
	public static function quality( $input ) {
		$id = absint( $input['id'] );
		$data = self::snapshot( $id );
		if ( ! $data ) {
			return self::error( __( 'Draft not accessible.', 'itech-content-publisher' ), 403 );
		}
		$text = wp_strip_all_tags( $data['content'] );
		preg_match_all( '/[\p{L}\p{N}]+/u', $text, $words );
		$issues = array();
		if ( count( $words[0] ) < 250 ) { $issues[] = 'short_content'; }
		if ( ! preg_match( '/<h[2-6]\b/i', $data['content'] ) ) { $issues[] = 'missing_subheadings'; }
		if ( ! $data['seo_title'] || ! $data['seo_description'] ) { $issues[] = 'missing_seo'; }
		if ( ! $data['featured_media'] ) { $issues[] = 'missing_featured_image'; }
		$links = array();
		$unresolved = 0;
		$internal = 0;
		if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
			$parser = new WP_HTML_Tag_Processor( $data['content'] );
			while ( $parser->next_tag( array( 'tag_name' => 'A' ) ) && count( $links ) < 100 ) {
				$href = $parser->get_attribute( 'href' );
				if ( ! is_string( $href ) ) { continue; }
				$links[] = $href;
				$host = wp_parse_url( $href, PHP_URL_HOST );
				if ( ( ! $host && '/' === substr( $href, 0, 1 ) ) || $host === wp_parse_url( home_url(), PHP_URL_HOST ) ) { ++$internal; if ( ! url_to_postid( $href ) ) { ++$unresolved; } }
			}
		}
		if ( ! $internal ) { $issues[] = 'no_internal_links_detected'; }
		$same_title = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'title' => $data['title'], 'numberposts' => 2, 'fields' => 'ids' ) );
		if ( $same_title ) { $issues[] = 'published_same_title'; }
		$length = static function ( $value ) { return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value ); };
		return array( 'words' => count( $words[0] ), 'links' => count( $links ), 'internal_links' => $internal, 'unresolved_internal_links' => $unresolved, 'seo_title_length' => $length( $data['seo_title'] ), 'seo_description_length' => $length( $data['seo_description'] ), 'issues' => $issues, 'live_link_check' => false );
	}
	public static function context( $input ) {
		return array( 'site' => get_bloginfo( 'name' ), 'language' => get_locale(), 'brand_voice' => (string) get_option( 'itech_cp_brand', '' ), 'approval_required' => true );
	}
	public static function doctor( $input ) {
		return array( 'https' => 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ), 'wp' => get_bloginfo( 'version' ), 'abilities' => function_exists( 'wp_get_ability' ), 'providers' => ITech_CP_SEO::providers(), 'tool_count' => count( array_filter( self::ALL_TOOLS, array( __CLASS__, 'permitted' ) ) ), 'oauth_configured' => ITech_CP_Connections::oauth_configured() );
	}
	public static function gsc( $input ) { return ITech_CP_Connections::google( 'gsc' ); }
	public static function ga4( $input ) { return ITech_CP_Connections::google( 'ga4' ); }
	public static function menu() {
		add_management_page( __( 'iTech Content Studio', 'itech-content-publisher' ), __( 'iTech Content Studio', 'itech-content-publisher' ), 'manage_options', 'itech-cp-studio', array( __CLASS__, 'screen' ) );
	}
	public static function screen() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		echo '<div class="wrap"><h1>' . esc_html__( 'iTech Content Studio', 'itech-content-publisher' ) . '</h1>';
		echo '<p>' . esc_html__( 'New tools are disabled by default. Enable only the operations a dedicated author needs.', 'itech-content-publisher' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'itech_cp_settings' );
		echo '<input type="hidden" name="action" value="itech_cp_settings"><h2>' . esc_html__( 'Brand voice and rate limit', 'itech-content-publisher' ) . '</h2><textarea name="brand" rows="6" class="large-text" maxlength="4000">' . esc_textarea( get_option( 'itech_cp_brand', '' ) ) . '</textarea><p><label>' . esc_html__( 'Calls per minute per author', 'itech-content-publisher' ) . ' <input type="number" name="rate" min="5" max="120" value="' . esc_attr( get_option( 'itech_cp_rate_limit', 30 ) ) . '"></label></p>';
		$users = get_users( array( 'role' => ITech_CP_Publisher::ROLE, 'number' => 50 ) );
		foreach ( $users as $user ) {
			$selected = get_user_meta( $user->ID, '_itech_cp_permissions', true );
			$selected = is_array( $selected ) ? $selected : self::DEFAULT_TOOLS;
			echo '<fieldset><legend><strong>' . esc_html( $user->user_login ) . '</strong></legend><input type="hidden" name="agents[]" value="' . esc_attr( $user->ID ) . '">';
			foreach ( self::ALL_TOOLS as $tool ) {
				echo '<label style="display:inline-block;margin:5px"><input type="checkbox" name="tools[' . esc_attr( $user->ID ) . '][]" value="' . esc_attr( $tool ) . '" ' . checked( in_array( $tool, $selected, true ), true, false ) . '> ' . esc_html( $tool ) . '</label>';
			}
			echo '</fieldset>';
		}
		submit_button( __( 'Save permissions and context', 'itech-content-publisher' ) );
		echo '</form><h2>' . esc_html__( 'Connections', 'itech-content-publisher' ) . '</h2><p>' . esc_html__( 'OAuth and Google credentials must be configured outside WordPress options. See the setup manual. Never put secrets in brand voice.', 'itech-content-publisher' ) . '</p><h2>' . esc_html__( 'Recent activity (last 200 calls)', 'itech-content-publisher' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time', 'itech-content-publisher' ) . '</th><th>' . esc_html__( 'User ID', 'itech-content-publisher' ) . '</th><th>' . esc_html__( 'Tool', 'itech-content-publisher' ) . '</th><th>' . esc_html__( 'Result', 'itech-content-publisher' ) . '</th></tr></thead><tbody>';
		foreach ( array_reverse( (array) get_option( 'itech_cp_activity', array() ) ) as $event ) {
			echo '<tr><td>' . esc_html( $event['time'] ?? '' ) . '</td><td>' . esc_html( $event['user'] ?? '' ) . '</td><td>' . esc_html( $event['tool'] ?? '' ) . '</td><td>' . esc_html( $event['status'] ?? '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not permitted.', 'itech-content-publisher' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'itech_cp_settings' );
		$brand = isset( $_POST['brand'] ) && is_string( $_POST['brand'] ) ? sanitize_textarea_field( wp_unslash( $_POST['brand'] ) ) : '';
		update_option( 'itech_cp_brand', substr( $brand, 0, 4000 ), false );
		update_option( 'itech_cp_rate_limit', max( 5, min( 120, ( isset( $_POST['rate'] ) && is_scalar( $_POST['rate'] ) ? absint( $_POST['rate'] ) : 30 ) ) ), false );
		$agents = isset( $_POST['agents'] ) && is_array( $_POST['agents'] ) ? array_map( 'absint', array_filter( array_slice( wp_unslash( $_POST['agents'] ), 0, 50 ), 'is_scalar' ) ) : array();
		foreach ( $agents as $id ) {
			$user = get_userdata( $id );
			if ( ! $user || array( ITech_CP_Publisher::ROLE ) !== array_values( $user->roles ) ) { continue; }
			$selected = isset( $_POST['tools'][ $id ] ) && is_array( $_POST['tools'][ $id ] ) ? array_map( 'sanitize_key', array_filter( wp_unslash( $_POST['tools'][ $id ] ), 'is_string' ) ) : array();
			update_user_meta( $id, '_itech_cp_permissions', array_values( array_intersect( self::ALL_TOOLS, $selected ) ) );
		}
		wp_safe_redirect( admin_url( 'tools.php?page=itech-cp-studio' ) );
		exit;
	}
}
