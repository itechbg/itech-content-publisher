<?php
/** Native, administrator-only connection provisioning. */
defined( 'ABSPATH' ) || exit;

final class ITech_CP_Setup {
	const LOGIN = 'itech-content-agent';
	const APP_NAME = 'iTech Content Publisher';

	public static function eligible( $user ) {
		return $user instanceof WP_User && array( ITech_CP_Publisher::ROLE ) === array_values( $user->roles )
			&& user_can( $user, ITech_CP_Publisher::CAP ) && user_can( $user, 'edit_posts' )
			&& ! user_can( $user, 'publish_posts' ) && ! user_can( $user, 'edit_others_posts' )
			&& ! user_can( $user, 'manage_options' ) && ! user_can( $user, 'unfiltered_html' )
			&& ! user_can( $user, 'edit_users' ) && ! user_can( $user, 'install_plugins' )
			&& ! is_super_admin( $user->ID );
	}
	private static function authorized() {
		return current_user_can( 'manage_options' ) && current_user_can( 'create_users' ) && current_user_can( 'edit_users' );
	}
	private static function error( $message ) {
		return new WP_Error( 'itech_cp_setup', $message );
	}
	public static function provision( $user_id = 0, $email_secrets = false ) {
		if ( ! self::authorized() ) {
			return self::error( __( 'Administrator privileges are required.', 'itech-content-publisher' ) );
		}
		if ( ! wp_is_application_passwords_supported() || ! wp_is_application_passwords_available() || ! get_role( ITech_CP_Publisher::ROLE ) ) {
			return self::error( __( 'Application Passwords or the dedicated role are unavailable. Check HTTPS and security configuration.', 'itech-content-publisher' ) );
		}
		$admin_email = sanitize_email( get_option( 'admin_email' ) );
		if ( ! is_email( $admin_email ) ) {
			return self::error( __( 'Set a valid site Administration Email Address first.', 'itech-content-publisher' ) );
		}
		$login_password = '';
		if ( $user_id ) {
			$user = get_userdata( $user_id );
		} else {
			if ( username_exists( self::LOGIN ) ) {
				return self::error( __( 'The standard agent username already exists. Select that dedicated account below; no password will be reset.', 'itech-content-publisher' ) );
			}
			$login_password = wp_generate_password( 40, true, true );
			// A service account needs no inbox. The administrator receives the setup notice.
			$user_id = wp_insert_user( array( 'user_login' => self::LOGIN, 'user_pass' => $login_password,
				'user_email' => '', 'display_name' => 'iTech Content Agent', 'role' => ITech_CP_Publisher::ROLE ) );
			if ( is_wp_error( $user_id ) ) { return $user_id; }
			$user = get_userdata( $user_id );
		}
		if ( ! self::eligible( $user ) || ! current_user_can( 'edit_user', $user->ID ) || ! wp_is_application_passwords_available_for_user( $user ) ) {
			return self::error( __( 'This account is not an eligible dedicated author or Application Passwords are disabled for it. No credential was issued. If a new account was created, inspect it in Users.', 'itech-content-publisher' ) );
		}
		$result = WP_Application_Passwords::create_new_application_password( $user->ID, array(
			'name' => self::APP_NAME . ' ' . gmdate( 'Y-m-d H:i:s' ) . ' ' . wp_generate_password( 5, false, false ),
			'app_id' => wp_generate_uuid4(),
		) );
		if ( is_wp_error( $result ) ) { return $result; }
		list( $password, $item ) = $result;
		$stored = WP_Application_Passwords::get_user_application_password( $user->ID, $item['uuid'] );
		if ( ! $stored || ! WP_Application_Passwords::check_password( $password, $stored['password'] ) ) {
			WP_Application_Passwords::delete_application_password( $user->ID, $item['uuid'] );
			return self::error( __( 'Credential verification failed. No usable password was returned.', 'itech-content-publisher' ) );
		}
		$endpoint = rest_url( 'mcp/mcp-adapter-default-server' );
		$studio = admin_url( 'tools.php?page=itech-cp-studio' );
		$details = array(
			'site' => home_url(), 'username' => $user->user_login, 'user_id' => $user->ID,
			'login_password' => $login_password, 'application_password' => WP_Application_Passwords::chunk_password( $password ),
			'credential_name' => $item['name'], 'mcp_url' => $endpoint, 'rest_url' => rest_url( 'itech-content/v1/' ),
			'studio_url' => $studio, 'email' => $admin_email,
		);
		$message = "iTech Content Publisher\n\n"
			. 'Site: ' . $details['site'] . "\nUsername: " . $details['username'] . "\nCredential: " . $details['credential_name']
			. "\nMCP URL: " . $endpoint . "\nREST URL: " . $details['rest_url'] . "\nManage / revoke access: " . $studio
			. "\nManual: https://github.com/itechbg/itech-content-publisher/blob/HEAD/docs/SETUP.md\n\n";
		if ( $email_secrets ) {
			$message .= "WARNING: This email contains credentials. Delete it after saving them in your password manager.\nApplication Password: " . $details['application_password'] . "\n";
			if ( $login_password ) { $message .= 'WordPress login password: ' . $login_password . "\n"; }
		} else {
			$message .= "Passwords were displayed once in the administrator setup screen. They are not included in this email. Generate a replacement in Content Studio if needed.\n";
		}
		$details['mail_sent'] = wp_mail( $admin_email, 'iTech Content Publisher — connection setup', $message );
		ITech_CP_Studio::audit( array( 'time' => gmdate( 'c' ), 'user' => get_current_user_id(), 'tool' => 'connection-provision', 'status' => 'ok' ) );
		return $details;
	}
	public static function revoke( $user_id, $uuid ) {
		if ( ! self::authorized() || ! self::eligible( get_userdata( $user_id ) ) || ! current_user_can( 'edit_user', $user_id ) || ! wp_is_uuid( $uuid ) ) {
			return self::error( __( 'This credential cannot be managed here.', 'itech-content-publisher' ) );
		}
		return WP_Application_Passwords::delete_application_password( $user_id, $uuid );
	}
	public static function panel( $users ) {
		if ( ! self::authorized() ) { return; }
		$users = array_filter( $users, array( __CLASS__, 'eligible' ) );
		echo '<h2>' . esc_html__( 'Connection Manager', 'itech-content-publisher' ) . '</h2><p>' . esc_html__( 'Create a dedicated user and Application Password in one step, or issue a new credential for your existing dedicated user. Existing login passwords and permissions are never reset.', 'itech-content-publisher' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="itech_cp_provision">';
		wp_nonce_field( 'itech_cp_provision' );
		echo '<p><label for="itech-cp-agent">' . esc_html__( 'Account', 'itech-content-publisher' ) . '</label> <select id="itech-cp-agent" name="agent_id">';
		foreach ( $users as $user ) {
			if ( current_user_can( 'edit_user', $user->ID ) ) {
				echo '<option value="' . esc_attr( $user->ID ) . '">' . esc_html( $user->user_login ) . '</option>';
			}
		}
		if ( ! username_exists( self::LOGIN ) ) {
			echo '<option value="0">' . esc_html__( 'Create new dedicated account', 'itech-content-publisher' ) . '</option>';
		}
		echo '</select></p><p>' . esc_html__( 'Setup details are sent to the WordPress Administration Email Address:', 'itech-content-publisher' ) . ' <strong>' . esc_html( get_option( 'admin_email' ) ) . '</strong></p>';
		echo '<p><label><input type="checkbox" name="email_secrets" value="1"> ' . esc_html__( 'Also include new passwords in email (not recommended: mail systems and logs may retain them).', 'itech-content-publisher' ) . '</label></p>';
		submit_button( __( 'Create secure connection', 'itech-content-publisher' ), 'primary', 'submit', false );
		echo '</form><h3>' . esc_html__( 'Active Application Passwords', 'itech-content-publisher' ) . '</h3>';
		foreach ( $users as $user ) {
			if ( ! current_user_can( 'edit_user', $user->ID ) ) { continue; }
			foreach ( WP_Application_Passwords::get_user_application_passwords( $user->ID ) as $item ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="itech_cp_revoke"><input type="hidden" name="agent_id" value="' . esc_attr( $user->ID ) . '"><input type="hidden" name="uuid" value="' . esc_attr( $item['uuid'] ) . '">';
				wp_nonce_field( 'itech_cp_revoke' );
				echo '<p><strong>' . esc_html( $user->user_login . ' — ' . $item['name'] ) . '</strong> — ' . esc_html( wp_date( 'Y-m-d H:i', $item['created'] ) ) . ' ';
				submit_button( __( 'Revoke', 'itech-content-publisher' ), 'secondary small', 'submit', false );
				echo '</p></form>';
			}
		}
	}
	private static function guard( $action ) {
		if ( ! self::authorized() || ! isset( $_POST['_wpnonce'] ) || ! is_string( $_POST['_wpnonce'] ) ) {
			wp_die( esc_html__( 'Not permitted.', 'itech-content-publisher' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
	}
	private static function posted_id() {
		return isset( $_POST['agent_id'] ) && is_string( $_POST['agent_id'] ) ? absint( $_POST['agent_id'] ) : 0;
	}
	public static function handle_provision() {
		self::guard( 'itech_cp_provision' );
		if ( ! isset( $_POST['agent_id'] ) || ! is_string( $_POST['agent_id'] ) || ! ctype_digit( sanitize_text_field( wp_unslash( $_POST['agent_id'] ) ) ) ) {
			wp_die( esc_html__( 'Select a dedicated account.', 'itech-content-publisher' ), '', array( 'response' => 400 ) );
		}
		$email_secrets = isset( $_POST['email_secrets'] ) && is_string( $_POST['email_secrets'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['email_secrets'] ) );
		$result = self::provision( self::posted_id(), $email_secrets );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$message = '<h1>' . esc_html__( 'Connection created — credential verified locally', 'itech-content-publisher' ) . '</h1><p>' . esc_html__( 'Copy the credentials now. They cannot be recovered later. Reloading the previous form may issue another credential.', 'itech-content-publisher' ) . '</p>';
		foreach ( array( 'username' => 'Username', 'login_password' => 'New WordPress login password (not needed for MCP)', 'application_password' => 'Application Password', 'mcp_url' => 'MCP URL', 'rest_url' => 'REST URL' ) as $key => $label ) {
			if ( '' !== $result[ $key ] ) {
				$message .= '<p><strong>' . esc_html( $label ) . '</strong><br><code>' . esc_html( $result[ $key ] ) . '</code></p>';
			}
		}
		$message .= '<p>' . esc_html( $result['mail_sent'] ? __( 'Setup email accepted by WordPress mail transport.', 'itech-content-publisher' ) : __( 'Email sending failed. Copy these details before leaving; check your SMTP configuration.', 'itech-content-publisher' ) ) . '</p>';
		$message .= '<p>' . esc_html__( 'Local password verification passed. Live MCP connectivity still needs to be tested in your client.', 'itech-content-publisher' ) . '</p>';
		$message .= '<p><a href="' . esc_url( $result['studio_url'] ) . '">' . esc_html__( 'Return to Content Studio and choose permissions', 'itech-content-publisher' ) . '</a></p>';
		wp_die( wp_kses_post( $message ), esc_html__( 'iTech Connection Manager', 'itech-content-publisher' ), array( 'response' => 200 ) );
	}
	public static function handle_revoke() {
		self::guard( 'itech_cp_revoke' );
		$uuid = isset( $_POST['uuid'] ) && is_string( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : '';
		$result = self::revoke( self::posted_id(), $uuid );
		if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) ); }
		wp_safe_redirect( admin_url( 'tools.php?page=itech-cp-studio' ) );
		exit;
	}
}
