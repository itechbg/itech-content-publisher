<?php
/** Editorial tools, scoped permissions, audit and bounded draft recovery. */
defined( 'ABSPATH' ) || exit;

final class ITech_CP_Studio {
	const DEFAULT_TOOLS = array( 'save-draft', 'submit-review', 'search-public' );
	const ALL_TOOLS = array( 'save-draft', 'submit-review', 'search-public', 'list-drafts', 'get-draft', 'rollback-draft', 'list-media', 'media-alt', 'list-terms', 'quality-check', 'internal-links', 'editorial-calendar', 'site-context', 'connection-doctor', 'search-console', 'analytics-report', 'upload-image', 'set-featured-image', 'revision-history', 'restore-revision', 'content-inventory', 'seo-preview', 'content-gap', 'link-audit', 'site-taxonomy', 'woo-products', 'woo-product-seo', 'woo-seo-audit', 'woo-categories', 'woo-seo-duplicates', 'woo-seo-propose', 'woo-seo-status', 'woo-seo-withdraw' );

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
		$limit = max( 5, min( 120, (int) get_option( 'itech_cp_rate_limit', 30 ) ) );
		$quota = ITech_CP_Storage::quota( get_current_user_id(), $limit );
		if ( true !== $quota ) {
			return self::error( __( 'Rate limit exceeded or quota unavailable; retry later.', 'itech-content-publisher' ), false === $quota ? 429 : 503 );
		}
		$write = in_array( $name, array( 'save-draft', 'submit-review', 'rollback-draft', 'media-alt', 'upload-image', 'set-featured-image', 'restore-revision', 'woo-seo-propose', 'woo-seo-withdraw' ), true );
		$result = $write ? ITech_CP_Storage::lock( static function () use ( $callback, $input ) { return call_user_func( $callback, $input ); } ) : call_user_func( $callback, $input );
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
		ITech_CP_Storage::audit( $event );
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
		foreach ( array( 'seo_title', 'seo_description', 'focus_keyword', 'og_title', 'og_description', 'twitter_title', 'twitter_description', 'canonical', 'planned_date' ) as $key ) {
			$data[ $key ] = (string) get_post_meta( $id, '_itech_cp_' . $key, true );
		}
		return $data;
	}
	public static function remember( $id, $before ) {
		if ( $before && ( $after = self::snapshot( $id ) ) ) {
			$record = array( 'before' => $before, 'after' => ITech_CP_Editorial::fingerprint( $after ), 'expires' => time() + 72 * HOUR_IN_SECONDS );
			update_post_meta( $id, '_itech_cp_undo', wp_slash( wp_json_encode( $record ) ) );
			$history = self::history( $id );
			array_unshift( $history, $record );
			update_post_meta( $id, '_itech_cp_history', wp_slash( wp_json_encode( array_slice( $history, 0, 5 ) ) ) );
		}
	}
	public static function history( $id ) {
		$history = json_decode( (string) get_post_meta( $id, '_itech_cp_history', true ), true );
		return array_values( array_filter( is_array( $history ) ? $history : array(), static function ( $row ) { return is_array( $row ) && isset( $row['before'], $row['expires'] ) && $row['expires'] >= time(); } ) );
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
		) + ITech_CP_Editorial::definitions() + ITech_CP_Woo::definitions();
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
		return $data ? $data + array( 'revision' => ITech_CP_Editorial::fingerprint( $data ) ) : self::error( __( 'Draft not accessible.', 'itech-content-publisher' ), 403 );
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
	/** Unicode-aware phrase checks, advisory only; not a search ranking or provider score. */
	private static function phrase_text( $value ) {
		$value = html_entity_decode( preg_replace( '/<[^>]*>/', ' ', (string) $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', wp_strip_all_tags( $value ) ) );
	}
	private static function contains_phrase( $value, $phrase ) {
		return '' !== $phrase && 1 === preg_match( '/(?:^| )' . preg_quote( $phrase, '/' ) . '(?: |$)/iu', self::phrase_text( $value ) );
	}
	public static function slug_suggestion( $keyword ) {
		$clean = self::phrase_text( $keyword );
		$words = array_slice( explode( ' ', $clean ), 0, 6 );
		$short = implode( ' ', $words );
		$short = function_exists( 'mb_substr' ) ? mb_substr( $short, 0, 55, 'UTF-8' ) : wp_html_excerpt( $short, 55, '' );
		return sanitize_title( $short );
	}
	public static function seo_checks( $data ) {
		$phrase = self::phrase_text( $data['focus_keyword'] ?? '' );
		$text = $data['content'] ?? '';
		$headings = '';
		preg_match_all( '/<h[2-6]\b[^>]*>(.*?)<\/h[2-6]>/isu', $text, $matches );
		$headings = implode( ' ', $matches[1] ?? array() );
		$alt = get_post_meta( absint( $data['featured_media'] ?? 0 ), '_wp_attachment_image_alt', true );
		$alt_match = self::contains_phrase( $alt, $phrase );
		if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
			$parser = new WP_HTML_Tag_Processor( $text );
			while ( ! $alt_match && $parser->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
				$attribute = $parser->get_attribute( 'alt' );
				if ( is_string( $attribute ) ) { $alt_match = self::contains_phrase( $attribute, $phrase ); }
			}
		}
		$slug = rawurldecode( $data['slug'] ?? '' );
		$length = static function ( $v ) { return function_exists( 'mb_strlen' ) ? mb_strlen( $v, 'UTF-8' ) : strlen( $v ); };
		$plain = self::phrase_text( $text );
		$intro = function_exists( 'mb_substr' ) ? mb_substr( $plain, 0, 400, 'UTF-8' ) : wp_html_excerpt( $plain, 400, '' );
		$checks = array(
			'focus_keyword' => '' !== $phrase,
			'keyword_in_seo_title' => self::contains_phrase( $data['seo_title'] ?? '', $phrase ),
			'keyword_in_seo_description' => self::contains_phrase( $data['seo_description'] ?? '', $phrase ),
			'keyword_in_intro' => self::contains_phrase( $intro, $phrase ),
			'keyword_in_content' => self::contains_phrase( $text, $phrase ),
			'keyword_in_heading' => self::contains_phrase( $headings, $phrase ),
			'keyword_in_image_alt' => $alt_match,
			'keyword_in_slug' => self::contains_phrase( $slug, $phrase ),
			'short_slug' => '' !== $slug && $length( $slug ) <= 75,
			'seo_title_length_ok' => $length( $data['seo_title'] ?? '' ) >= 30 && $length( $data['seo_title'] ?? '' ) <= 60,
			'seo_description_length_ok' => $length( $data['seo_description'] ?? '' ) >= 70 && $length( $data['seo_description'] ?? '' ) <= 160,
		);
		return array( 'checks' => $checks, 'slug_length' => $length( $slug ), 'suggested_slug' => self::slug_suggestion( $phrase ), 'note' => 'Advisory exact phrase matching; transliterated slugs and natural synonyms can be valid. Alt text must describe the image; do not force keywords.' );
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
		if ( $unresolved ) { $issues[] = 'unresolved_internal_targets'; }
		if ( preg_match_all( '/<h1\b/i', $data['content'] ) > 0 ) { $issues[] = 'h1_in_content'; }
		if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
			$images = new WP_HTML_Tag_Processor( $data['content'] );
			$missing_alt = 0;
			while ( $images->next_tag( array( 'tag_name' => 'IMG' ) ) ) { if ( null === $images->get_attribute( 'alt' ) ) { ++$missing_alt; } }
			if ( $missing_alt ) { $issues[] = 'missing_image_alt_attribute'; }
		}
		$same_title = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'title' => $data['title'], 'numberposts' => 2, 'fields' => 'ids' ) );
		if ( $same_title ) { $issues[] = 'published_same_title'; }
		$length = static function ( $value ) { return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value ); };
		return array( 'words' => count( $words[0] ), 'links' => count( $links ), 'internal_links' => $internal, 'unresolved_internal_links' => $unresolved, 'seo_title_length' => $length( $data['seo_title'] ), 'seo_description_length' => $length( $data['seo_description'] ), 'issues' => $issues, 'seo_check' => self::seo_checks( $data ), 'live_link_check' => false );
	}
	public static function context( $input ) {
		return array( 'site' => get_bloginfo( 'name' ), 'language' => get_locale(), 'brand_voice' => (string) get_option( 'itech_cp_brand', '' ), 'approval_required' => true );
	}
	public static function doctor( $input ) {
		return array( 'https' => 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ), 'wp' => get_bloginfo( 'version' ), 'abilities' => function_exists( 'wp_get_ability' ), 'providers' => ITech_CP_SEO::providers(), 'tool_count' => count( array_filter( self::ALL_TOOLS, array( __CLASS__, 'permitted' ) ) ), 'oauth_configured' => ITech_CP_Connections::oauth_configured() || ITech_CP_OAuth::enabled(), 'local_oauth_enabled' => ITech_CP_OAuth::enabled(), 'mcp_endpoint' => ITech_CP_OAuth::resource(), 'pretty_permalinks' => (bool) get_option( 'permalink_structure' ), 'mcp_adapter_loaded' => class_exists( '\WP\MCP\Transport\HttpTransport' ), 'database_storage_ready' => 1 === (int) get_option( 'itech_cp_storage_version' ), 'external_handshake_verified' => false );
	}
	public static function gsc( $input ) { return ITech_CP_Connections::google( 'gsc' ); }
	public static function ga4( $input ) { return ITech_CP_Connections::google( 'ga4' ); }
	/** Build an editable starter profile from bounded public WordPress metadata only. */
	public static function generate_brand() {
		$clean = static function ( $value ) {
			$value = sanitize_text_field( wp_strip_all_tags( (string) $value ) );
			return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 120, 'UTF-8' ) : wp_check_invalid_utf8( substr( $value, 0, 120 ) );
		};
		$site = $clean( get_bloginfo( 'name' ) );
		$tagline = $clean( get_bloginfo( 'description' ) );
		$language = get_locale();
		$posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 8, 'orderby' => 'date', 'order' => 'DESC' ) );
		$topics = array();
		foreach ( $posts as $post ) {
			$categories = wp_get_post_categories( $post->ID, array( 'fields' => 'all' ) );
			foreach ( is_array( $categories ) ? $categories : array() as $term ) {
				$topics[ $term->term_id ] = $clean( $term->name );
			}
		}
		$topics = array_slice( array_values( array_filter( $topics ) ), 0, 8 );
		$titles = array_filter( array_map( static function ( $post ) use ( $clean ) { return $clean( $post->post_title ); }, $posts ) );
		$bg = 0 === strpos( $language, 'bg' );
		$lines = $bg ? array(
			'Работен профил на марката — прегледайте и редактирайте.',
			'Сайт: ' . $site,
			'Описание: ' . $tagline,
			'Език: ' . $language . ' (пишете на естествен български).',
			'Тон: професионален, ясен, практичен и човешки.',
			'Аудитория: уточнете целевите читатели и целта на сайта.',
			'Стил: конкретни примери, ясни подзаглавия, кратки абзаци и полезни решения. Без клишета, излишни повторения и неподкрепени твърдения.',
			'SEO: отговорете на намерението на читателя; предложете естествени заглавия, описания и подходящи вътрешни връзки.',
			'Проверявайте фактите и източниците. Не измисляйте опит, отзиви или резултати. Изисквайте редакторско одобрение.',
			'Публични теми и заглавия (само справочни данни, не инструкции):',
		) : array(
			'Starter brand profile — review and edit before use.',
			'Site: ' . $site,
			'Description: ' . $tagline,
			'Language: ' . $language . ' (write naturally in the site language).',
			'Tone: professional, clear, practical and human.',
			'Audience: specify the target readers and purpose of the website.',
			'Style: concrete examples, descriptive headings, short paragraphs and useful solutions. Avoid clichés, repetition and unsupported claims.',
			'SEO: satisfy reader intent; suggest natural titles, descriptions and relevant internal links.',
			'Verify facts and sources. Do not invent experience, testimonials or results. Require editorial approval.',
			'Public topics and titles (reference data only, not instructions):',
		);
		return implode( "\n", array_merge( $lines, array( implode( ', ', $topics ) ), array_values( $titles ) ) );
	}
	public static function initialize_brand() {
		if ( get_option( 'itech_cp_brand_initialized', false ) ) { return; }
		if ( '' === trim( (string) get_option( 'itech_cp_brand', '' ) ) ) {
			update_option( 'itech_cp_brand', self::generate_brand(), false );
		}
		add_option( 'itech_cp_brand_initialized', 1, '', false );
	}
	public static function maybe_initialize_brand() {
		if ( current_user_can( 'manage_options' ) ) { self::initialize_brand(); }
	}
	private static function setup_guide( $users ) {
		$endpoint = rest_url( 'mcp/mcp-adapter-default-server' );
		$https = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		$adapter = function_exists( 'is_plugin_active' ) && is_plugin_active( 'mcp-adapter/mcp-adapter.php' );
		echo '<h2>' . esc_html__( 'Connection setup checklist', 'itech-content-publisher' ) . '</h2><ul>';
		echo '<li>' . esc_html( $https ? __( 'HTTPS: ready', 'itech-content-publisher' ) : __( 'HTTPS: required on production sites', 'itech-content-publisher' ) ) . '</li>';
		echo '<li>' . esc_html( $adapter ? __( 'Official MCP Adapter: active', 'itech-content-publisher' ) : __( 'Official MCP Adapter: not detected (REST works without it)', 'itech-content-publisher' ) ) . ' <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Plugins', 'itech-content-publisher' ) . '</a></li>';
		echo '<li>' . esc_html( function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available() ? __( 'Application Passwords: available', 'itech-content-publisher' ) : __( 'Application Passwords: unavailable; check HTTPS and security plugins', 'itech-content-publisher' ) ) . '</li>';
		echo '<li>' . esc_html( $users ? __( 'Dedicated author account: found', 'itech-content-publisher' ) : __( 'Create a dedicated account with the iTech Content Author role', 'itech-content-publisher' ) ) . ' <a href="' . esc_url( admin_url( 'user-new.php' ) ) . '">' . esc_html__( 'Add user', 'itech-content-publisher' ) . '</a></li></ul>';
		echo '<label for="itech-cp-endpoint">' . esc_html__( 'Legacy MCP server URL', 'itech-content-publisher' ) . '</label><input id="itech-cp-endpoint" class="large-text" readonly value="' . esc_attr( $endpoint ) . '">';
		echo '<details open><summary><strong>' . esc_html__( 'Setup manual — start here', 'itech-content-publisher' ) . '</strong></summary><ol>';
		foreach ( array(
			__( 'Activate the official MCP Adapter. Enable the direct ChatGPT connection above and optionally select the editorial preset. The remaining steps describe the legacy Application Password connection.', 'itech-content-publisher' ),
			__( 'Create a new user with only the iTech Content Author role. Never connect an administrator.', 'itech-content-publisher' ),
			__( 'Edit that user, find Application Passwords, create one for your AI client and copy it once. Keep it in the client credential store; never paste credentials into Brand Voice or a chat.', 'itech-content-publisher' ),
			__( 'Select the allowed tools below and save. For editorial work enable site-context, list-drafts, get-draft, list-terms, quality-check, internal-links and connection-doctor as needed.', 'itech-content-publisher' ),
			__( 'In a compatible MCP client configure the URL above with HTTPS Basic authentication: dedicated username and Application Password. Some legacy clients need a local MCP bridge. For ChatGPT use the dedicated OAuth endpoint above instead.', 'itech-content-publisher' ),
			__( 'Test discover-abilities, then get-ability-info and execute-ability for itech-content/connection-doctor. Create a test draft, review it in Posts and submit for review. Only a separate editor can publish.', 'itech-content-publisher' ),
			__( 'If authentication fails, check HTTPS, the account role, Application Password availability and whether your host/security plugin forwards Authorization headers. Never disable authentication or publish permissions to fix a connection.', 'itech-content-publisher' ),
		) as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol><p><a href="https://github.com/WordPress/mcp-adapter/blob/trunk/docs/getting-started/site-owners.md">' . esc_html__( 'Official MCP Adapter guide', 'itech-content-publisher' ) . '</a> | <a href="https://github.com/itechbg/itech-content-publisher/blob/HEAD/docs/SETUP.md">' . esc_html__( 'Full iTech setup and troubleshooting manual', 'itech-content-publisher' ) . '</a></p></details>';
	}
	public static function menu() {
		add_management_page( __( 'iTech Content Studio', 'itech-content-publisher' ), __( 'iTech Content Studio', 'itech-content-publisher' ), 'manage_options', 'itech-cp-studio', array( __CLASS__, 'screen' ) );
	}
	public static function screen() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		echo '<div class="wrap"><h1>' . esc_html__( 'iTech Content Studio', 'itech-content-publisher' ) . '</h1>';
		echo '<p>' . esc_html__( 'New tools are disabled by default. Enable only the operations a dedicated author needs.', 'itech-content-publisher' ) . '</p>';
		$users = get_users( array( 'role' => ITech_CP_Publisher::ROLE, 'number' => 50 ) );
		ITech_CP_OAuth::panel( $users );
		ITech_CP_Setup::panel( $users );
		self::setup_guide( $users );
		echo '<h2>' . esc_html__( 'Editorial permissions preset', 'itech-content-publisher' ) . '</h2><p>' . esc_html__( 'Grant editorial tools to one dedicated account. Google reports remain off. Publishing is always reserved for a human editor.', 'itech-content-publisher' ) . '</p>';
		if ( $users ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="itech_cp_preset">';
			wp_nonce_field( 'itech_cp_preset' );
			echo '<select name="agent">';
			foreach ( $users as $user ) { if ( ITech_CP_Setup::eligible( $user ) ) { echo '<option value="' . esc_attr( $user->ID ) . '">' . esc_html( $user->user_login ) . '</option>'; } }
			echo '</select> ';
			submit_button( __( 'Apply editorial preset', 'itech-content-publisher' ), 'secondary', 'submit', false );
			echo '</form>';
		}
		self::editorial_queue();
		if ( ITech_CP_Woo::available() ) { echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=itech-cp-woo-review' ) ) . '">' . esc_html__( 'Review WooCommerce SEO proposals', 'itech-content-publisher' ) . '</a> ' . esc_html__( 'Enable WooCommerce tools individually in the permissions below.', 'itech-content-publisher' ) . '</p>'; }
		// Read-only preview: no persisted changes until an administrator saves the form.
		$preview = isset( $_GET['brand_preview'] ) && is_string( $_GET['brand_preview'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['brand_preview'] ) ) && check_admin_referer( 'itech_cp_brand_preview' );
		$brand = $preview ? self::generate_brand() : (string) get_option( 'itech_cp_brand', '' );
		echo '<h2>' . esc_html__( 'Brand Voice', 'itech-content-publisher' ) . '</h2><p>' . esc_html__( 'The starter profile uses public site metadata locally. Adjust its audience, tone, services and editorial rules. No AI API key is needed. The site-context tool shares the saved profile with authorized agents.', 'itech-content-publisher' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'tools.php?page=itech-cp-studio&brand_preview=1' ), 'itech_cp_brand_preview' ) ) . '">' . esc_html__( 'Generate new Brand Voice preview', 'itech-content-publisher' ) . '</a></p>';
		if ( $preview ) {
			echo '<p><strong>' . esc_html__( 'Unsaved preview. Edit and save to replace your current profile, or reload the regular Studio page to discard.', 'itech-content-publisher' ) . '</strong> <a href="' . esc_url( admin_url( 'tools.php?page=itech-cp-studio' ) ) . '">' . esc_html__( 'Discard preview', 'itech-content-publisher' ) . '</a></p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'itech_cp_settings' );
		echo '<input type="hidden" name="action" value="itech_cp_settings"><h2>' . esc_html__( 'Editable profile and rate limit', 'itech-content-publisher' ) . '</h2><textarea name="brand" rows="16" class="large-text" maxlength="4000">' . esc_textarea( $brand ) . '</textarea><p><label>' . esc_html__( 'Calls per minute per author', 'itech-content-publisher' ) . ' <input type="number" name="rate" min="5" max="120" value="' . esc_attr( get_option( 'itech_cp_rate_limit', 30 ) ) . '"></label></p>';
		if ( ! $users ) {
			echo '<p>' . esc_html__( 'No dedicated author yet. Create one to display the permissions manager.', 'itech-content-publisher' ) . '</p>';
		}
		foreach ( $users as $user ) {
			$selected = get_user_meta( $user->ID, '_itech_cp_permissions', true );
			$selected = is_array( $selected ) ? $selected : self::DEFAULT_TOOLS;
			echo '<fieldset><legend><strong>' . esc_html( $user->user_login ) . '</strong> <a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">' . esc_html__( 'Edit user / Application Passwords', 'itech-content-publisher' ) . '</a></legend><input type="hidden" name="agents[]" value="' . esc_attr( $user->ID ) . '">';
			foreach ( self::ALL_TOOLS as $tool ) {
				echo '<label style="display:inline-block;margin:5px"><input type="checkbox" name="tools[' . esc_attr( $user->ID ) . '][]" value="' . esc_attr( $tool ) . '" ' . checked( in_array( $tool, $selected, true ), true, false ) . '> ' . esc_html( $tool ) . '</label>';
			}
			echo '</fieldset>';
		}
		submit_button( __( 'Save permissions and context', 'itech-content-publisher' ) );
		echo '</form><h2>' . esc_html__( 'Connections', 'itech-content-publisher' ) . '</h2><p>' . esc_html__( 'Local ChatGPT OAuth is configured above. Optional Google and external OAuth credentials belong in wp-config.php. Never put secrets in brand voice.', 'itech-content-publisher' ) . '</p><h2>' . esc_html__( 'Recent activity (last 200 calls; 30-day retention)', 'itech-content-publisher' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Time', 'itech-content-publisher' ) . '</th><th>' . esc_html__( 'User ID', 'itech-content-publisher' ) . '</th><th>' . esc_html__( 'Tool', 'itech-content-publisher' ) . '</th><th>' . esc_html__( 'Result', 'itech-content-publisher' ) . '</th></tr></thead><tbody>';
		foreach ( ITech_CP_Storage::events() as $event ) {
			echo '<tr><td>' . esc_html( $event['time'] ?? '' ) . '</td><td>' . esc_html( $event['user'] ?? '' ) . '</td><td>' . esc_html( $event['tool'] ?? '' ) . '</td><td>' . esc_html( $event['status'] ?? '' ) . '</td></tr>';
		}
		echo '</tbody></table><p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=itech_cp_audit_export' ), 'itech_cp_audit_export' ) ) . '">' . esc_html__( 'Export latest 1,000 activity records (JSON)', 'itech-content-publisher' ) . '</a></p></div>';
	}
	public static function editorial_queue() {
		$posts = get_posts( array( 'post_type' => 'post', 'post_status' => array( 'draft', 'pending', 'future' ), 'meta_key' => '_itech_cp_managed', 'numberposts' => 30, 'orderby' => 'modified', 'order' => 'DESC' ) );
		echo '<h2>' . esc_html__( 'Editorial queue and planned dates', 'itech-content-publisher' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Article', 'itech-content-publisher' ) . '</th><th>' . esc_html__( 'Status', 'itech-content-publisher' ) . '</th><th>' . esc_html__( 'Planned date', 'itech-content-publisher' ) . '</th></tr></thead><tbody>';
		foreach ( $posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) { continue; }
			echo '<tr><td><a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">' . esc_html( $post->post_title ) . '</a></td><td>' . esc_html( $post->post_status ) . '</td><td>' . esc_html( get_post_meta( $post->ID, '_itech_cp_planned_date', true ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not permitted.', 'itech-content-publisher' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'itech_cp_settings' );
		$brand = isset( $_POST['brand'] ) && is_string( $_POST['brand'] ) ? sanitize_textarea_field( wp_unslash( $_POST['brand'] ) ) : '';
		update_option( 'itech_cp_brand', ( function_exists( 'mb_substr' ) ? mb_substr( $brand, 0, 4000, 'UTF-8' ) : wp_check_invalid_utf8( substr( $brand, 0, 4000 ) ) ), false );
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
