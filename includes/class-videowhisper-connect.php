<?php
/**
 * Built-in VideoWhisper CRM contact and Bonus Pro workflow.
 * Generated from wordpress/tools/connect, revision 83bcff55ca7c.
 * Source tooling and update instructions are in tools/connect.
 *
 * @package VideoWhisper
 */
namespace VideoWhisper\Connect\TutorVideo;

use RuntimeException;
use Throwable;
use VW_Updater_Entitlements;
use VW_Updater_Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** Shared CRM transport and native WordPress Connect controls. */
trait ConnectCore {
    private static function provider(): string {
        return 'https://consult.videowhisper.com';
    }

    /** The adapter supplies only its fixed CRM routes. Credentials stay server-side. */
    private static function provider_json( string $route, ?array $payload, int $timeout, array $headers = array() ): array {
        $url = self::provider() . '/wp-json/video-live-support/v1/' . $route;
        $arguments = array(
            'timeout' => $timeout,
            'redirection' => 0,
            'limit_response_size' => 262144,
            'headers' => array( 'Content-Type' => 'application/json' ) + $headers,
        );
        if ( null === $payload ) {
            $response = wp_safe_remote_get( $url, $arguments );
        } else {
            $arguments['body'] = wp_json_encode( $payload );
            if ( ! is_string( $arguments['body'] ) ) throw new \RuntimeException( 'provider' );
            $response = wp_safe_remote_post( $url, $arguments );
        }
        if ( is_wp_error( $response ) ) throw new \RuntimeException( 'network' );

        return array( wp_remote_retrieve_response_code( $response ), json_decode( wp_remote_retrieve_body( $response ), true ) );
    }

    private static function connect_post( string $nonce ): array {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You cannot manage this connection.', 'videowhisper-video-for-tutor-lms' ), '', array( 'response' => 403 ) );
        $method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
        if ( 'post' !== $method ) wp_die( esc_html__( 'POST is required.', 'videowhisper-video-for-tutor-lms' ), '', array( 'response' => 405 ) );
        check_admin_referer( $nonce );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Workflow handlers validate their fields before use.
        return wp_unslash( $_POST );
    }

    /** Native admin-post form. The contact adapter has a shared legacy action selector. */
    private static function form_start( string $action, string $operation, string $nonce, string $product = '' ): string {
        $plugin = $product ? '<input type="hidden" name="plugin" value="' . esc_attr( $product ) . '">' : '';
        return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">' . $plugin . '<input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">' . wp_nonce_field( $nonce, '_wpnonce', true, false );
    }

    private static function connect_query( string $key ): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selection of a read-only admin view.
        return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : '';
    }

    private static function connect_styles( string $slug, string $page, string $file ): void {
        add_action( 'admin_enqueue_scripts', static function () use ( $slug, $page, $file ) {
            $query = array();
            wp_parse_str( wp_parse_url( $page, PHP_URL_QUERY ) ?? '', $query );
            if ( current_user_can( 'manage_options' ) && self::connect_query( 'page' ) === ( $query['page'] ?? '' ) ) {
                wp_enqueue_style( $slug . '-connect', plugins_url( $file, __FILE__ ), array(), '83bcff55ca7c' );
            }
        } );
    }

    private static function navigation( string $base, string $key, string $selected, string $title, array $tabs ): void {
        echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr( $title ) . '">';
        foreach ( $tabs as $value => $label ) {
            $active = $value === $selected;
            $url = $value ? add_query_arg( $key, $value, $base ) : $base;
            echo '<a class="nav-tab ' . esc_attr( $active ? 'nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '"';
            if ( $active ) echo ' aria-current="page"';
            echo '>' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
    }

    /** Use a short label only. Email confirmation does not need a second copy of the contact address. */
    private static function contact_hint( $email ): string {
        if ( ! is_string( $email ) || ! is_email( $email ) ) {
            return '';
        }
        list( $local, $domain ) = explode( '@', $email, 2 );
        return substr( $local, 0, 1 ) . '•••@' . $domain;
    }

    private static function email_navigation( string $base ): string {
        $choice = self::connect_query( 'contact' );
        if ( ! in_array( $choice, array( 'new', 'existing' ), true ) ) {
            $choice = 'email' === self::connect_query( 'connect_method' ) ? 'existing' : 'new';
        }
        self::navigation( add_query_arg( 'connect_method', 'email', $base ), 'contact', $choice, __( 'Contact options', 'videowhisper-video-for-tutor-lms' ), array(
            'new' => __( 'New contact', 'videowhisper-video-for-tutor-lms' ), 'existing' => __( 'Existing contact', 'videowhisper-video-for-tutor-lms' ),
        ) );
        return $choice;
    }

    private static function code_navigation( string $base ): string {
        $choice = 'code' === self::connect_query( 'email_action' ) ? 'code' : 'request';
        self::navigation( add_query_arg( array( 'connect_method' => 'email', 'contact' => 'existing' ), $base ), 'email_action', $choice, __( 'Email verification', 'videowhisper-video-for-tutor-lms' ), array(
            'request' => __( 'Get Email Code', 'videowhisper-video-for-tutor-lms' ), 'code' => __( 'Already Have a Code', 'videowhisper-video-for-tutor-lms' ),
        ) );
        return 'code' === $choice ? 'code_login' : 'login';
    }

    private static function existing_link( string $base ): void {
        echo '<p>' . esc_html__( 'Already contacted VideoWhisper about a project or created an account? Use the same email address to find your services.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
        echo '<a class="button" href="' . esc_url( add_query_arg( 'connect_method', 'email', $base ) ) . '">' . esc_html__( 'Use existing contact', 'videowhisper-video-for-tutor-lms' ) . '</a>';
    }

    private static function contact_inputs( string $slug, bool $name = false, bool $code = false ): void {
        $prefix = $slug . ( $code ? '-code-' : '-contact-' );
        echo '<table class="form-table" role="presentation"><tbody>';
        if ( $name ) echo '<tr><th scope="row"><label for="' . esc_attr( $prefix . 'name' ) . '">' . esc_html__( 'Name', 'videowhisper-video-for-tutor-lms' ) . '</label></th><td><input class="regular-text" id="' . esc_attr( $prefix . 'name' ) . '" name="name" minlength="3" maxlength="100" autocomplete="name" required></td></tr>';
        echo '<tr><th scope="row"><label for="' . esc_attr( $prefix . 'email' ) . '">' . esc_html__( 'Email', 'videowhisper-video-for-tutor-lms' ) . '</label></th><td><input class="regular-text" id="' . esc_attr( $prefix . 'email' ) . '" type="email" name="email" autocomplete="email" maxlength="200" required></td></tr>';
        if ( $code ) echo '<tr><th scope="row"><label for="' . esc_attr( $prefix . 'pin' ) . '">' . esc_html__( 'PIN or login code', 'videowhisper-video-for-tutor-lms' ) . '</label></th><td><input id="' . esc_attr( $prefix . 'pin' ) . '" name="pin" type="password" autocomplete="one-time-code" maxlength="128" required></td></tr>';
        echo '</tbody></table>';
    }

    private static function policy_links( string $slug ): void {
        $support = add_query_arg( array( 'Website' => home_url( '/' ), 'Plugin' => $slug ), self::provider() . '/' );
        echo '<footer class="vws-connect-footer"><a href="https://www.videowhisper.com/view.php?p=Terms+of+Use" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Provider terms', 'videowhisper-video-for-tutor-lms' ) . '</a><a href="https://www.videowhisper.com/view.php?p=Privacy+Policy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Provider privacy policy', 'videowhisper-video-for-tutor-lms' ) . '</a><a href="' . esc_url( $support ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Contact support', 'videowhisper-video-for-tutor-lms' ) . '</a></footer>';
    }

    private static function support_fields( string $slug, bool $theme ): void {
        $id = $slug . '-support-message';
        echo '<p>' . esc_html__( 'Review the assigned department, its fields and the details you selected before sending the request in VideoWhisper.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
        echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Message', 'videowhisper-video-for-tutor-lms' ) . '</label></th><td><textarea class="large-text" id="' . esc_attr( $id ) . '" name="message" rows="6" maxlength="10000"></textarea></td></tr>';
        echo '<tr><th scope="row">' . esc_html__( 'Optional site details', 'videowhisper-video-for-tutor-lms' ) . '</th><td><fieldset class="vws-connect-choices"><legend class="screen-reader-text">' . esc_html__( 'Optional site details', 'videowhisper-video-for-tutor-lms' ) . '</legend>';
        echo '<label><input type="checkbox" name="videowhisper_plugins" value="1"> ' . esc_html__( 'VideoWhisper plugins, versions and activation status', 'videowhisper-video-for-tutor-lms' ) . '</label>';
        $all = $theme ? __( 'All installed WordPress plugins and the active theme, including versions and activation status', 'videowhisper-video-for-tutor-lms' ) : __( 'All installed plugins, versions and activation status', 'videowhisper-video-for-tutor-lms' );
        echo '<label><input type="checkbox" name="all_plugins" value="1"> ' . esc_html( $all ) . '</label></fieldset></td></tr></tbody></table>';
        echo '<button type="submit" class="button button-primary">' . esc_html__( 'Review support request on VideoWhisper', 'videowhisper-video-for-tutor-lms' ) . '</button></form>';
    }

    private static function support_payload( array $input, string $slug, bool $include_theme ): array {
        $message = $input['message'] ?? '';
        if ( ! is_string( $message ) || strlen( $message ) > 10000 ) throw new \RuntimeException( 'support_message' );
        $body = array( 'message' => sanitize_textarea_field( $message ) );
        $all = '1' === ( $input['all_plugins'] ?? '' );
        if ( ! $all && '1' !== ( $input['videowhisper_plugins'] ?? '' ) ) return $body;

        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $inventory = array();
        foreach ( get_plugins() as $file => $plugin ) {
            $directory = dirname( $file );
            $vendor = $directory === $slug || str_starts_with( $directory, 'videowhisper-' ) ||
                false !== stripos( wp_strip_all_tags( $plugin['Author'] ?? '' ) . ' ' . ( $plugin['AuthorURI'] ?? '' ), 'videowhisper' );
            if ( ! $all && ! $vendor ) continue;
            $status = is_plugin_active_for_network( $file ) ? 'network-active' : ( is_plugin_active( $file ) ? 'active' : 'inactive' );
            $inventory[] = self::inventory_row( $plugin['Name'], $plugin['Version'], $status );
        }
        if ( count( $inventory ) > 300 ) throw new \RuntimeException( 'support_inventory_limit' );
        if ( $inventory ) $body[ $all ? 'all_plugins' : 'videowhisper_plugins' ] = $inventory;
        if ( $all && $include_theme ) {
            $theme = wp_get_theme();
            $body['theme'] = array( self::inventory_row( $theme->get( 'Name' ), $theme->get( 'Version' ), 'active' ) );
        }
        if ( strlen( wp_json_encode( $body ) ) > 60000 ) throw new \RuntimeException( 'support_inventory_limit' );
        return $body;
    }

    private static function inventory_row( string $name, string $version, string $status ): array {
        return array(
            'name' => wp_check_invalid_utf8( substr( sanitize_text_field( $name ), 0, 180 ), true ),
            'version' => wp_check_invalid_utf8( substr( sanitize_text_field( $version ), 0, 60 ), true ),
            'status' => $status,
        );
    }

    /** A modern draft is restricted to one fixed origin, path, query and fragment. */
    private static function modern_review_url( $url ): string {
        $prefix = self::provider() . '/?vws_support_review=1#vws-draft=';
        if ( ! is_string( $url ) || ! str_starts_with( $url, $prefix ) ||
            ! preg_match( '/\A[a-f0-9]{64}\z/', substr( $url, strlen( $prefix ) ) ) ) {
            throw new \RuntimeException( 'support_link' );
        }
        return $url;
    }

    /** Call only with a destination already validated by the adapter. */
    private static function redirect_review( string $url ): void {
        nocache_headers();
        header( 'Referrer-Policy: no-referrer' );
        $allow = static fn( $hosts ) => array_merge( $hosts, array( wp_parse_url( self::provider(), PHP_URL_HOST ) ) );
        add_filter( 'allowed_redirect_hosts', $allow );
        try {
            wp_safe_redirect( $url, 303 );
        } finally {
            remove_filter( 'allowed_redirect_hosts', $allow );
        }
        exit;
    }
}


final class CRM_Connection {
	use ConnectCore;

	private const PRODUCT = 'videowhisper-video-for-tutor-lms';
	private const PRODUCT_NAME = 'Video for Tutor LMS';
	private const CONNECT_PAGE = 'admin.php?page=videowhisper-tutor-lms&tab=connect';
	private const SCREEN = 'videowhisper-tutor-lms';
	private const ACTION = 'videowhisper_connect_videowhisper_video_for_tutor_lms';
	private const REFRESH = 'videowhisper_connect_refresh_videowhisper_video_for_tutor_lms';
	private const LEGACY_PARENTS = array( 'tutor' );
	private const OPTION = 'vws_crm_client_videowhisper_video_for_tutor_lms';
	private const FIRST_USED = 'videowhisper_connect_first_videowhisper_video_for_tutor_lms';
	private const REMINDER = 'videowhisper_connect_reminder_videowhisper-video-for-tutor-lms';
	public static function boot( ?string $plugin_file = null ): void {
		self::connect_styles( self::PRODUCT, self::CONNECT_PAGE, 'class-videowhisper-connect.css' );
		if ( null === $plugin_file ) {
			add_action( 'after_switch_theme', array( __CLASS__, 'record_first_use' ) );
		} else {
			register_activation_hook( $plugin_file, array( __CLASS__, 'record_first_use' ) );
		}
		add_action( 'admin_init', array( __CLASS__, 'record_first_use' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_schedule_refresh' ) );
		add_action( 'admin_init', array( __CLASS__, 'redirect_legacy_page' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_legacy_routes' ), 30 );
		add_action( 'admin_post_' . self::REMINDER, array( __CLASS__, 'save_reminder' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'post' ) );
		add_action( 'admin_post_vws_crm_client', array( __CLASS__, 'legacy_post' ), 0 );
		add_action( self::REFRESH, array( __CLASS__, 'refresh' ) );

		// Preserve connections from the companion while giving this product one refresh worker.
		add_filter( 'pre_option_' . self::OPTION, static fn( $value ) => doing_action( 'vws_crm_client_refresh_v1' ) ? array() : $value );
		add_filter( 'videowhisper_connect_url_v1', static fn( $url, $product ) => self::PRODUCT === $product ? admin_url( self::CONNECT_PAGE ) : $url, 10, 2 );

		// The public proof endpoint is shared with legacy streaming clients and other native products.
		add_action( 'rest_api_init', array( __CLASS__, 'register_proof' ), 20 );
		add_filter( 'rest_dispatch_request', array( __CLASS__, 'dispatch_proof' ), 10, 3 );
	}

	public static function render_native(): void {
		if ( current_user_can( 'manage_options' ) ) {
			self::render( array( 'slug' => self::PRODUCT, 'labels' => self::labels() ) );
		}
	}

	public static function register_legacy_routes(): void {
		$legacy = 'vws-crm-' . self::PRODUCT;
		foreach ( self::LEGACY_PARENTS as $parent ) {
			remove_submenu_page( $parent, $legacy );
		}

		// WordPress checks route permissions before admin_init. Register the
		// old URLs as hidden routes so bookmarks reach the native Connect tab.
		$routes = array_merge( array( 'admin.php' ), array_filter( self::LEGACY_PARENTS, static fn( $parent ) => str_ends_with( $parent, '.php' ) ) );
		foreach ( $routes as $route ) {
			add_submenu_page( $route, self::PRODUCT_NAME, self::PRODUCT_NAME, 'manage_options', $legacy, array( __CLASS__, 'redirect_to_connect' ) );
			remove_submenu_page( $route, $legacy );
		}
	}

	private static function request_method(): string {
		return isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
	}

	public static function redirect_legacy_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only local redirect, with an exact slug and capability check.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( current_user_can( 'manage_options' ) && 'GET' === self::request_method() && 'vws-crm-' . self::PRODUCT === $page ) {
			self::redirect_to_connect();
		}
	}

	public static function record_first_use(): void {
		if ( current_user_can( 'manage_options' ) && ! get_option( self::FIRST_USED ) ) {
			add_option( self::FIRST_USED, time(), '', false );
		}
	}

	private static function reminder_key(): string {
		return 'videowhisper_connect_notice_' . self::PRODUCT . '_' . get_current_blog_id();
	}


	public static function save_reminder(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== self::request_method() ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::REMINDER );
		$choice = isset( $_POST['period'] ) && is_string( $_POST['period'] ) ? sanitize_key( wp_unslash( $_POST['period'] ) ) : '';
		$periods = array( 'day' => time() + DAY_IN_SECONDS, 'week' => time() + WEEK_IN_SECONDS, 'forever' => -1 );
		if ( isset( $periods[ $choice ] ) ) {
			update_user_meta( get_current_user_id(), self::reminder_key(), $periods[ $choice ] );
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url( self::CONNECT_PAGE ), 303 );
		exit;
	}

	public static function maybe_schedule_refresh(): void {
		$data = self::data();
		if ( current_user_can( 'manage_options' ) && ! empty( $data['consent'] ) && ! empty( $data['connection_token'] ) && ! wp_next_scheduled( self::REFRESH ) ) {
			wp_schedule_single_event( time() + 30, self::REFRESH );
		}
	}

	public static function legacy_post(): void {
		// The delegated handler verifies the method, capability and product nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$product = isset( $_POST['plugin'] ) && is_string( $_POST['plugin'] ) ? sanitize_key( wp_unslash( $_POST['plugin'] ) ) : '';
		if ( self::PRODUCT === $product ) {
			self::post();
		}
	}

	public static function redirect_to_connect( array $query = array() ): void {
		wp_safe_redirect( add_query_arg( $query, admin_url( self::CONNECT_PAGE ) ), 303 );
		exit;
	}

	public static function register_proof(): void {
		$routes = rest_get_server()->get_routes( 'videowhisper-connection/v1' );
		if ( ! isset( $routes['/videowhisper-connection/v1/proof'] ) ) {
			register_rest_route(
				'videowhisper-connection/v1',
				'/proof',
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => array( __CLASS__, 'proof' ),
				)
			);
		}
	}

	public static function dispatch_proof( $result, WP_REST_Request $request, string $route ) {
		if ( null === $result && '/videowhisper-connection/v1/proof' === $route && 'POST' === $request->get_method()
			&& self::PRODUCT === ( $request->get_json_params()['plugin'] ?? '' ) ) {
			return self::proof( $request );
		}
		return $result;
	}
	private static function data(): array {
		return self::validate_saved( get_option( self::OPTION, array() ) );
	}

	private static function validate_saved( $v ): array {
		if ( is_array( $v ) && isset( $v['status'] ) && ! self::valid_status( $v['status'] ) ) {
			unset( $v['status'] ); }
		return is_array( $v ) ? $v : array(); }
	/** Provider responses and stored options are untrusted at the rendering boundary. */
	private static function valid_status( $v ) {
		if ( ! is_array( $v ) || ! is_string( $v['state'] ?? null ) || ! in_array( $v['state'], array( 'legacy', 'plan_changed', 'active', 'warning', 'paused', 'verification_required', 'trial_ended', 'unavailable' ), true ) ) {
			return false; }
		foreach ( array( 'due_at', 'remaining_seconds' ) as $key ) {
			if ( isset( $v[ $key ] ) && ( ! is_int( $v[ $key ] ) || $v[ $key ] < 0 || $v[ $key ] > 253402300799 ) ) {
				return false; }
		}
		foreach ( array( 'account_url', 'upgrade_url', 'renew_url', 'support_url' ) as $key ) {
			if ( isset( $v[ $key ] ) && ( ! is_string( $v[ $key ] ) || strlen( $v[ $key ] ) > 2048 ) ) {
				return false; }
		}
		return true;
	}
	private static function form( array $adapter, string $operation ): string {
		return self::form_start( self::ACTION, $operation, 'vws_crm_client_' . $adapter['slug'], $adapter['slug'] );
	}
	private static function labels(): array {
		return array(
		'disconnect_info'       => __( 'Disconnected locally. The provider could not confirm revocation; its limited site session will expire automatically. Contact support if you need it revoked sooner.', 'videowhisper-video-for-tutor-lms' ),
		'intro'                 => __( 'This plugin works without an account. Connecting for support is free and optional. Get help with recording media for Tutor LMS.', 'videowhisper-video-for-tutor-lms' ),
		'active'                => __( 'Active trial', 'videowhisper-video-for-tutor-lms' ),
		'warning'               => __( 'Trial deadline approaching', 'videowhisper-video-for-tutor-lms' ),
		'trial_ended'           => __( 'Organization trial ended; base plan applies', 'videowhisper-video-for-tutor-lms' ),
		'paused'                => __( 'Account paused', 'videowhisper-video-for-tutor-lms' ),
		'verification_required' => __( 'Verify this website domain', 'videowhisper-video-for-tutor-lms' ),
		'plan_changed'          => __( 'Your plan changed; the previous trial no longer applies', 'videowhisper-video-for-tutor-lms' ),
		'legacy'                => __( 'Existing account; no trial restriction', 'videowhisper-video-for-tutor-lms' ),
		'unavailable'           => __( 'Status needs review', 'videowhisper-video-for-tutor-lms' ),
		/* translators: %s: a localized date or time. */
		'deadline'              => __( 'Next deadline: %s', 'videowhisper-video-for-tutor-lms' ),
		/* translators: %s: a localized date or time. */
		'checked'               => __( 'Status checked: %s', 'videowhisper-video-for-tutor-lms' ),
		'manage'                => __( 'My Accounts', 'videowhisper-video-for-tutor-lms' ),
		'upgrade'               => __( 'Upgrade', 'videowhisper-video-for-tutor-lms' ),
		'renew'                 => __( 'Renew / account details', 'videowhisper-video-for-tutor-lms' ),
		'support'               => __( 'Contact support', 'videowhisper-video-for-tutor-lms' ),
		'name'                  => __( 'Name', 'videowhisper-video-for-tutor-lms' ),
		'email'                 => __( 'Contact email', 'videowhisper-video-for-tutor-lms' ),
		'pin'                   => __( 'Confirmation or login code', 'videowhisper-video-for-tutor-lms' ),
		'register'              => __( 'Register with VideoWhisper', 'videowhisper-video-for-tutor-lms' ),
		'code_login'            => __( 'Connect with this code', 'videowhisper-video-for-tutor-lms' ),
		'login'                 => __( 'Email me a login code', 'videowhisper-video-for-tutor-lms' ),
		'confirm'               => __( 'Confirm connection', 'videowhisper-video-for-tutor-lms' ),
		'consent'               => __( 'I agree to connect to VideoWhisper CRM and send this site URL, plugin identity and my submitted contact details to consult.videowhisper.com. Connecting is optional and does not grant paid services automatically.', 'videowhisper-video-for-tutor-lms' ),
		'refresh'               => __( 'Save consent and refresh status', 'videowhisper-video-for-tutor-lms' ),
		'verify'                => __( 'Verify domain', 'videowhisper-video-for-tutor-lms' ),
		'disconnect'            => __( 'Disconnect this plugin', 'videowhisper-video-for-tutor-lms' ),
		'failure'               => __( 'The connection action could not be completed. Check the connection details, code or provider configuration, then retry. Existing credentials were retained.', 'videowhisper-video-for-tutor-lms' ),
		'benefit'               => __( 'Connection can provide support with site and plugin details already filled in. Eligible website accounts can review a temporary Pro offer when VideoWhisper has configured one for this product. No paid plugin is installed automatically, and this plugin remains usable without connecting.', 'videowhisper-video-for-tutor-lms' ),
		'privacy'               => __( 'Privacy policy', 'videowhisper-video-for-tutor-lms' ),
		'terms'                 => __( 'Terms', 'videowhisper-video-for-tutor-lms' ),
		);
	}

	private static function request( string $route, array $body ) {
		list( $status, $data ) = self::provider_json( $route, $body, 15 );
		if ( 'connection/registration-form' === $route && 404 === $status ) {
			throw new RuntimeException( 'registration_unavailable' );
		}
		if ( 'remote/register' === $route && 'vws_registration_changed' === ( $data['code'] ?? '' ) ) {
			throw new RuntimeException( 'registration_changed' );
		}
		if ( 200 !== $status || ! is_array( $data ) || isset( $data['error'] ) || isset( $data['code'] ) ) {
			throw new RuntimeException( 'provider' ); }
		if ( ( str_ends_with( $route, '/status' ) || str_ends_with( $route, '/verify' ) || 'connection/bonus' === $route ) && ! self::valid_status( $data ) ) {
			throw new RuntimeException( 'provider_shape' ); }
		return $data;
	}
	/** Public endpoint returns only a purpose-bound MAC; it grants neither service nor CRM access. */
	/** @return WP_Error|WP_REST_Response */
	public static function proof( WP_REST_Request $request ) {
		$error = new WP_Error( 'vws_proof', __( 'Connection proof rejected.', 'videowhisper-video-for-tutor-lms' ), array( 'status' => 403 ) );
		$challenge = $request->get_json_params();
		if ( strlen( $request->get_body() ) > 8192 || ! is_array( $challenge ) || self::PRODUCT !== ( $challenge['plugin'] ?? '' ) ||
			1 !== ( $challenge['version'] ?? 0 ) || 0 !== ( $challenge['account_id'] ?? null ) ||
			! is_string( $challenge['nonce'] ?? null ) || ! preg_match( '/\A[a-f0-9]{48}\z/', $challenge['nonce'] ) ||
			! is_int( $challenge['expires'] ?? null ) || $challenge['expires'] < time() || $challenge['expires'] > time() + 120 ||
			self::provider() !== ( $challenge['provider'] ?? '' ) || trailingslashit( home_url() ) !== ( $challenge['site'] ?? '' ) ) {
			return $error;
		}
		$data = self::data();
		$token = $data['connection_token'] ?? '';
		$key = $data['proof_key'] ?? '';
		$binding = $data['proof_binding'] ?? '';
		if ( empty( $data['consent'] ) || ! self::valid_token( $token ) || ! is_string( $key ) ||
			! preg_match( '/\A[a-f0-9]{64}\z/', $key ) || ! is_string( $binding ) || ! hash_equals( $binding, hash( 'sha256', $token ) ) ) {
			return $error;
		}
		$text = implode( "\n", array( 'vws-site-proof-v1', $challenge['nonce'], $challenge['expires'], $challenge['site'], $challenge['provider'], self::PRODUCT, 0 ) );
		return new WP_REST_Response( array( 'proof' => hash_hmac( 'sha256', $text, $key ) ), 200, array( 'Cache-Control' => 'private, no-store' ) );
	}

	private static function valid_token( $token ): bool {
		return is_string( $token ) && 1 === preg_match( '/\Avwc_[a-f0-9]{64}\z/', $token );
	}

	private static function status_html( array $a, array $v ) {
		$labels = $a['labels'];
		$key    = $v['state'] ?? 'unavailable';
		$html   = '<p><strong>' . esc_html( $labels[ $key ] ?? $labels['unavailable'] ) . '</strong></p>';
		if ( ! empty( $v['due_at'] ) ) {
			$html .= '<p>' . esc_html( sprintf( $labels['deadline'], wp_date( get_option( 'date_format' ), (int) $v['due_at'] ) ) ) . '</p>'; }
		if ( isset( $v['remaining_seconds'] ) ) {
			$html .= '<p>' . esc_html( self::days_label( max( 0, (int) ceil( $v['remaining_seconds'] / DAY_IN_SECONDS ) ) ) ) . '</p>'; }
		foreach ( array(
			'account_url' => 'manage',
			'upgrade_url' => 'upgrade',
			'renew_url'   => 'renew',
			'support_url' => 'support',
		) as $key => $label ) {
			// Links are fixed provider destinations; a response cannot inject an arbitrary URL.
			$url = $v[ $key ] ?? '';
			if ( 'support_url' === $key && is_string( $url ) && $url && empty( $v['support_login_url'] ) ) {
				$url = add_query_arg(
					array(
						'Website' => home_url( '/' ),
						'Plugin'  => $a['slug'],
					),
					$url
				); }
			$p = is_string( $url ) ? wp_parse_url( $url ) : array();
			if ( ( $p['scheme'] ?? '' ) === 'https' && in_array( $p['host'] ?? '', array( 'consult.videowhisper.com', 'webrtchost.com' ), true ) && ! isset( $p['user'] ) && ! isset( $p['pass'] ) && ! isset( $p['port'] ) ) {
				$html .= '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( $labels[ $label ] ) . '</a> '; }
		}
		return $html;
	}
	private static function days_label( int $days ): string {
		/* translators: %1$d: days until the next deadline. */
		return sprintf( _n( '%1$d day remains until the next deadline.', '%1$d days remain until the next deadline.', $days, 'videowhisper-video-for-tutor-lms' ), $days );
	}

	/** Read the verified Updater identity without exposing it in HTML or browser requests. */
	private static function updater(): array {
		if ( ! is_callable( array( 'VW_Updater_Entitlements', 'download_credentials' ) ) || ! is_callable( array( 'VW_Updater_Settings', 'get_remote_url' ) ) || untrailingslashit( VW_Updater_Settings::get_remote_url() ) !== self::provider() ) {
			return array();
		}
		$identity = VW_Updater_Entitlements::download_credentials();
		return is_array( $identity ) && ! empty( $identity['pro_account_id'] ) && ! empty( $identity['pro_credential'] ) ? $identity : array();
	}

	private static function updater_binding( array $identity ): string {
		return $identity ? hash( 'sha256', wp_json_encode( $identity ) ) : '';
	}

	private static function inquiry_url( $url ): string {
		$p = is_string( $url ) && strlen( $url ) <= 4096 ? wp_parse_url( $url ) : false;
		$provider = wp_parse_url( self::provider() );
		$path = rtrim( $provider['path'] ?? '', '/' ) . '/wp-admin/admin-post.php';
		if ( ! is_array( $p ) || 'https' !== ( $p['scheme'] ?? '' ) || $provider['host'] !== ( $p['host'] ?? '' ) || $path !== ( $p['path'] ?? '' ) || isset( $p['port'] ) || isset( $p['user'] ) || isset( $p['pass'] ) || isset( $p['fragment'] ) ) {
			throw new RuntimeException( 'support_link' );
		}
		parse_str( $p['query'] ?? '', $query );
		if ( 'vws_connect_support' !== ( $query['action'] ?? '' ) || ! is_string( $query['context'] ?? null ) || 1 !== preg_match( '/\A[A-Za-z0-9_-]+\.[a-f0-9]{64}\z/', $query['context'] ) ) {
			throw new RuntimeException( 'support_link' );
		}
		return add_query_arg( array( 'action' => 'vws_connect_support', 'context' => $query['context'] ), self::provider() . '/wp-admin/admin-post.php' );
	}

	private static function render( array $a ): void {
		$d             = self::data();
		$current_token = $d['connection_token'] ?? '';
		$changed = self::updater_changed( $d, self::updater_binding( self::updater() ) );
		if ( $changed ) {
			unset( $d['status'], $d['connection_token'], $d['pending_email'] );
		}
		if ( isset( $d['fingerprint'] ) && ( ! self::valid_token( $current_token ) || hash( 'sha256', $current_token ) !== $d['fingerprint'] ) ) {
			unset( $d['status'] ); }
		$labels = $a['labels'];
		echo '<section class="vws-connect vws-connect-shell"><h2>' . esc_html__( 'Connect to VideoWhisper', 'videowhisper-video-for-tutor-lms' ) . '</h2>';
		$connected = self::valid_token( $d['connection_token'] ?? '' );
		if ( $changed ) {
			/* translators: %1$s: product name. */
			echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( '%1$s: The Updater account changed. Confirm the current account to reconnect this plugin.', 'videowhisper-video-for-tutor-lms' ), self::PRODUCT_NAME ) ) . '</p></div>';
		}
		if ( ! empty( $d['revocation_pending'] ) ) {
			echo '<p>' . esc_html( $labels['disconnect_info'] ) . '</p>'; }
		if ( ! empty( $d['error'] ) ) {
			$messages = array(
				'provider_version' => __( 'This CRM has not enabled connections for this product. You can still use the support portal.', 'videowhisper-video-for-tutor-lms' ),
				'registration_unavailable' => __( 'The registration form is unavailable. Try again or open VideoWhisper support.', 'videowhisper-video-for-tutor-lms' ),
				'registration_changed' => __( 'The registration form changed. Load the latest version before continuing.', 'videowhisper-video-for-tutor-lms' ),
			);
			$message = $messages[ $d['error_reason'] ?? '' ] ?? $labels['failure'];
			echo '<div class="notice notice-warning"><p>' . esc_html( self::PRODUCT_NAME . ': ' . $message );
			if ( in_array( $d['error_reason'] ?? '', array( 'provider_version', 'registration_unavailable' ), true ) ) {
				echo ' <a href="https://consult.videowhisper.com/contact-login/">' . esc_html__( 'Sign in to support', 'videowhisper-video-for-tutor-lms' ) . '</a>';
			}
			echo '</p></div>';
		}
		if ( ! $connected ) {
			echo '<p>' . esc_html( $labels['intro'] ) . '</p>';
			echo '<details><summary>' . esc_html__( 'What does a free connection include?', 'videowhisper-video-for-tutor-lms' ) . '</summary><p>' . esc_html__( 'Get help with your site and find earlier support requests. Connecting does not unlock plugin features or buy a plan.', 'videowhisper-video-for-tutor-lms' ) . '</p><p>' . esc_html__( 'Where available, you can separately choose a free streaming trial or free relay hosting for managing multiple sites. Check the service limits and duration before signing up. Premium tools for AI-assisted WordPress management, optimization and security are separate products.', 'videowhisper-video-for-tutor-lms' ) . '</p></details>';
			self::methods( $a, $d, self::updater() );
		} else {
			$tabs = array(
				'support'   => __( 'Support', 'videowhisper-video-for-tutor-lms' ),
				'account'   => __( 'Account', 'videowhisper-video-for-tutor-lms' ),
				'bonus'     => __( 'Bonus', 'videowhisper-video-for-tutor-lms' ),
				'downloads' => __( 'Downloads', 'videowhisper-video-for-tutor-lms' ),
			);
			$view = self::connect_query( 'connect_view' );
			if ( ! isset( $tabs[ $view ] ) ) {
				$view = 'support';
			}
			self::navigation( admin_url( self::CONNECT_PAGE ), 'connect_view', $view, __( 'VideoWhisper connection', 'videowhisper-video-for-tutor-lms' ), $tabs );
			$status = $d['status'] ?? array();
			if ( 'support' === $view ) {
				self::render_support_panel( $a, $status );
			} elseif ( 'account' === $view ) {
				echo '<div class="vws-connect-card"><h3>' . esc_html__( 'Connected account', 'videowhisper-video-for-tutor-lms' ) . '</h3>';
				self::identity( $d, self::updater() );
				if ( ! empty( $status['site_account']['due_at'] ) && is_int( $status['site_account']['due_at'] ) && $status['site_account']['due_at'] > 0 && $status['site_account']['due_at'] <= 253402300799 ) {
					/* translators: %s: localized date of the account deadline. */
					echo '<p>' . esc_html( sprintf( __( 'Account deadline: %s', 'videowhisper-video-for-tutor-lms' ), wp_date( get_option( 'date_format' ), $status['site_account']['due_at'] ) ) ) . '</p>';
				}
				if ( $status ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- status_html() validates destinations and escapes values.
					echo self::status_html( $a, $status );
					echo '<p>' . esc_html( sprintf( $labels['checked'], wp_date( 'Y-m-d H:i', (int) ( $d['checked'] ?? 0 ) ) ) ) . '</p>';
				}
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped native form and nonce.
				echo self::form( $a, 'refresh' ) . '<p><label><input type="checkbox" name="consent" value="1" required> ' . esc_html( $labels['consent'] ) . '</label></p><button class="button">' . esc_html( $labels['refresh'] ) . '</button></form>';
				if ( empty( $d['updater_binding'] ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped native form and nonce.
					echo self::form( $a, 'verify' ) . '<p><button class="button">' . esc_html( $labels['verify'] ) . '</button></p></form>';
				}
				echo '<hr><p>' . esc_html__( 'Disconnecting stops this plugin from using the connection. Other plugins and the provider account stay in place.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped native form and nonce.
				echo self::form( $a, 'disconnect' ) . '<p><button class="button">' . esc_html( $labels['disconnect'] ) . '</button></p></form></div>';
			} else {
				echo '<div class="vws-connect-card">';
				if ( 'downloads' === $view ) {
					self::downloads( $status );
				} else {
					self::bonus( $a, $status );
				}
				echo '</div>';
			}
		}
		self::policy_links( self::PRODUCT );
		echo '</section>';
	}

	/** Read only the identity currently attached to this site's verified Updater credential. */
	private static function updater_labels( array $updater ): array {
		$labels = array( 'contact' => '', 'account' => '' );
		if ( ! $updater || ! is_callable( array( 'VW_Updater_Settings', 'get_options' ) ) ) {
			return $labels;
		}
		$options = VW_Updater_Settings::get_options();
		if ( ! is_array( $options ) ) {
			return $labels;
		}
		if ( ! empty( $options['account_id'] ) && (int) $options['account_id'] !== (int) $updater['pro_account_id'] ) {
			return $labels;
		}
		$labels['contact'] = self::contact_hint( $options['contact_email'] ?? '' );
		if ( is_callable( array( 'VW_Updater_Entitlements', 'snapshot' ) ) ) {
			$snapshot = VW_Updater_Entitlements::snapshot();
			if ( isset( $snapshot['account_id'], $snapshot['account_name'] ) && (int) $snapshot['account_id'] === (int) $updater['pro_account_id'] && is_string( $snapshot['account_name'] ) ) {
				$labels['account'] = sanitize_text_field( $snapshot['account_name'] );
			}
		}
		if ( ! $labels['account'] && (int) ( $options['account_id'] ?? 0 ) === (int) $updater['pro_account_id'] && is_string( $options['account_name'] ?? null ) ) {
			$labels['account'] = sanitize_text_field( $options['account_name'] );
		}
		return $labels;
	}

	private static function identity( array $data, array $updater ): void {
		$linked = ! empty( $data['updater_binding'] );
		$identity = $linked ? self::updater_labels( $updater ) : array();
		$contact = $linked ? $identity['contact'] : ( $data['contact_hint'] ?? '' );
		$account = $identity['account'] ?? '';
		$site_plan = $data['status']['site_account']['name'] ?? '';
		$org_plan = $data['status']['organization_plan'] ?? '';
		echo '<dl class="vws-connect-detail">';
		echo '<dt>' . esc_html__( 'Connection method', 'videowhisper-video-for-tutor-lms' ) . '</dt><dd>' . esc_html( $linked ? __( 'VideoWhisper Updater', 'videowhisper-video-for-tutor-lms' ) : __( 'Email', 'videowhisper-video-for-tutor-lms' ) ) . '</dd>';
		echo '<dt>' . esc_html__( 'Contact', 'videowhisper-video-for-tutor-lms' ) . '</dt><dd>' . esc_html( is_string( $contact ) && $contact ? $contact : __( 'Contact details unavailable for this connection.', 'videowhisper-video-for-tutor-lms' ) ) . '</dd>';
		echo '<dt>' . esc_html__( 'Website', 'videowhisper-video-for-tutor-lms' ) . '</dt><dd>' . esc_html( home_url( '/' ) ) . '</dd>';
		echo '<dt>' . esc_html__( 'Website account', 'videowhisper-video-for-tutor-lms' ) . '</dt><dd>' . esc_html( $account ?: __( 'No account name supplied for this site.', 'videowhisper-video-for-tutor-lms' ) ) . '</dd>';
		if ( is_string( $site_plan ) && $site_plan ) {
			echo '<dt>' . esc_html__( 'Website plan', 'videowhisper-video-for-tutor-lms' ) . '</dt><dd>' . esc_html( $site_plan ) . '</dd>';
		}
		if ( is_string( $org_plan ) && $org_plan ) {
			echo '<dt>' . esc_html__( 'Organization plan', 'videowhisper-video-for-tutor-lms' ) . '</dt><dd>' . esc_html( $org_plan ) . '</dd>';
		}
		echo '</dl>';
	}

	private static function methods( array $adapter, array $data, array $updater ): void {
		$method = self::connect_query( 'connect_method' );
		if ( ! in_array( $method, array( 'email', 'updater' ), true ) ) {
			$method = $updater && empty( $data['pending_email'] ) && ! self::connect_query( 'contact' ) && ! self::saved_registration() ? 'updater' : 'email';
		}
		self::navigation( admin_url( self::CONNECT_PAGE ), 'connect_method', $method, __( 'Connection method', 'videowhisper-video-for-tutor-lms' ), array(
			'email' => __( 'Email', 'videowhisper-video-for-tutor-lms' ),
			'updater' => __( 'Updater', 'videowhisper-video-for-tutor-lms' ),
		) );
		if ( 'email' === $method ) {
			self::connection_forms( $adapter, $data );
			return;
		}
		echo '<div class="vws-connect-card">';
		if ( $updater ) {
			echo '<h3>' . esc_html__( 'Use the connected Updater account', 'videowhisper-video-for-tutor-lms' ) . '</h3>';
			self::identity( array( 'updater_binding' => true ), $updater );
			echo '<p>' . esc_html__( 'Use the account already verified for this site without another email code. This replaces any pending email request for this plugin.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form() escapes all fields and adds a nonce.
			echo self::form( $adapter, 'use_updater' );
			wp_nonce_field( self::PRODUCT . self::updater_binding( $updater ), 'updater_choice', false );
			echo '<p><label><input type="checkbox" name="report_plugin" value="1" required> ' . esc_html__( 'I agree to share this website URL and plugin identity with VideoWhisper using the connected Updater account.', 'videowhisper-video-for-tutor-lms' ) . '</label></p>';
			echo '<button class="button button-primary">' . esc_html__( 'Connect with Updater', 'videowhisper-video-for-tutor-lms' ) . '</button></form>';
		} else {
			echo '<h3>' . esc_html__( 'Set up VideoWhisper Updater', 'videowhisper-video-for-tutor-lms' ) . '</h3>';
			echo '<p>' . esc_html__( 'You can connect by email without installing anything else. To reuse an account across plugins, download VideoWhisper Updater, install and activate it under Plugins, then open its Connect tab and verify this website. Return here to choose the account.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
			if ( class_exists( 'VW_Updater_Settings' ) ) {
				echo '<a class="button" href="' . esc_url( admin_url( 'index.php?page=vw-updater&tab=connect' ) ) . '">' . esc_html__( 'Open Updater settings', 'videowhisper-video-for-tutor-lms' ) . '</a>';
			} else {
				echo '<a class="button" href="https://consult.videowhisper.com/downloads/">' . esc_html__( 'Get VideoWhisper Updater', 'videowhisper-video-for-tutor-lms' ) . '</a>';
			}
		}
		echo '</div>';
	}

	/** Show the next step, retaining separate paths for returning and new contacts. */
	private static function connection_forms( array $adapter, array $data ): void {
		$labels = $adapter['labels'];
		if ( ! empty( $data['pending_email'] ) ) {
			echo '<h2>' . esc_html__( 'Check your email', 'videowhisper-video-for-tutor-lms' ) . '</h2><p>' . esc_html__( 'Allow a minute or two for delivery. Check your spam or junk folder and use the latest code.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form() escapes dynamic values and creates a native nonce field.
			echo self::form( $adapter, 'confirm' ) . '<p><label>' . esc_html( $labels['pin'] ) . ' <input name="pin" required autocomplete="one-time-code" maxlength="128"></label></p><button class="button button-primary">' . esc_html( $labels['confirm'] ) . '</button></form>';
			self::resend_form( $data, $adapter );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form() escapes dynamic values and creates a native nonce field.
			echo self::form( $adapter, 'restart' ) . '<p><button class="button-link">' . esc_html__( 'Start again or change email', 'videowhisper-video-for-tutor-lms' ) . '</button></p></form>';
			return;
		}

		$base = admin_url( self::CONNECT_PAGE );
		$selected = self::email_navigation( $base );
		echo '<div class="vws-connect-card">';
		if ( 'existing' === $selected ) {
			$operation = self::code_navigation( $base );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form() escapes all fields and adds a nonce.
			echo self::form( $adapter, $operation );
			self::contact_inputs( self::PRODUCT, false, 'code_login' === $operation );
			self::email_consent_button( $labels, $operation );
		} else {
			$registration = self::saved_registration();
			if ( $registration ) {
				self::render_registration( $adapter, $registration );
				echo '<details><summary>' . esc_html__( 'Refresh registration questions', 'videowhisper-video-for-tutor-lms' ) . '</summary>';
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local shared form renderer escapes its dynamic attributes.
			echo self::form( $adapter, 'load_registration' );
			echo '<p>' . esc_html__( 'Load the registration form from VideoWhisper CRM. This step sends only the product identifier.', 'videowhisper-video-for-tutor-lms' ) . '</p><button type="submit" class="button">' . esc_html( $registration ? __( 'Reload registration form', 'videowhisper-video-for-tutor-lms' ) : __( 'Load registration form', 'videowhisper-video-for-tutor-lms' ) ) . '</button></form>';
			if ( $registration ) echo '</details>';
			self::existing_link( $base );
		}
		echo '</div>';
	}

	private static function email_and_consent( array $labels, string $operation ): void {
		echo '<p><label>' . esc_html( $labels['email'] ) . ' <input name="email" type="email" autocomplete="email" required maxlength="200"></label></p>';
		self::email_consent_button( $labels, $operation );
	}

	private static function email_consent_button( array $labels, string $operation ): void {
		echo '<p><label><input type="checkbox" required name="consent" value="1"> ' . esc_html( $labels['consent'] ) . '</label></p><p><button class="button button-primary">' . esc_html( $labels[ $operation ] ) . '</button></p></form>';
	}

	private static function registration_key(): string {
		return 'vw_connect_form_videowhisper_video_for_tutor_lms_' . get_current_user_id();
	}

	private static function saved_registration(): array {
		$form = get_transient( self::registration_key() );
		return self::valid_registration( $form ) ? $form : array();
	}

	private static function valid_registration( $form ): bool {
		if ( ! is_array( $form ) || ! is_array( $form['fields'] ?? null ) || count( $form['fields'] ) > 60 ||
			! is_string( $form['revision'] ?? null ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $form['revision'] ) ) {
			return false;
		}
		foreach ( array( 'name', 'instructions', 'terms', 'terms_url' ) as $key ) {
			if ( ! is_string( $form[ $key ] ?? null ) || strlen( $form[ $key ] ) > 2048 ) {
				return false;
			}
		}
		foreach ( $form['fields'] as $field ) {
			if ( ! is_array( $field ) || ! in_array( $field['type'] ?? '', array( 'text', 'textarea', 'select', 'multiselect', 'toggle' ), true ) ||
				! is_bool( $field['required'] ?? null ) || ! is_array( $field['options'] ?? null ) || count( $field['options'] ) > 100 ) {
				return false;
			}
			foreach ( array_merge( array( $field['name'] ?? null, $field['instructions'] ?? null, $field['placeholder'] ?? null ), $field['options'] ) as $value ) {
				if ( ! is_string( $value ) || strlen( $value ) > 500 ) {
					return false;
				}
			}
		}
		return array_values( $form['fields'] ) === $form['fields'];
	}

	private static function render_registration( array $adapter, array $form ): void {
		$labels = $adapter['labels'];
		echo '<h2>' . esc_html( $form['name'] ) . '</h2><p>' . esc_html( $form['instructions'] ) . '</p>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Native nonce and escaped HTML from form().
		echo self::form( $adapter, 'register' );
		echo '<input type="hidden" name="registration_revision" value="' . esc_attr( $form['revision'] ) . '">';
		echo '<p><label>' . esc_html( $labels['name'] ) . ' <input name="name" autocomplete="name" required minlength="3" maxlength="100"></label></p>';
		foreach ( $form['fields'] as $index => $field ) {
			self::registration_field( $index, $field );
		}
		if ( $form['terms'] || $form['terms_url'] ) {
			echo '<p>' . esc_html( $form['terms'] ) . '</p>';
			if ( $form['terms_url'] ) {
				echo '<p><a href="' . esc_url( $form['terms_url'], array( 'https' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Read the registration terms', 'videowhisper-video-for-tutor-lms' ) . '</a></p>';
			}
			echo '<p><label><input type="checkbox" name="registration_terms" value="1" required> ' . esc_html__( 'I accept the registration terms.', 'videowhisper-video-for-tutor-lms' ) . '</label></p>';
		}
		self::email_and_consent( $labels, 'register' );
	}

	private static function registration_field( int $index, array $field ): void {
		$name = 'registration_fields[' . $index . ']';
		$required = $field['required'];
		$type = $field['type'];
		if ( 'multiselect' === $type ) {
			echo '<fieldset class="vws-connect-choices"><legend>' . esc_html( $field['name'] ) . '</legend>';
			foreach ( $field['options'] as $choice ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $name . '[]' ) . '" value="' . esc_attr( $choice ) . '"> ' . esc_html( $choice ) . '</label>';
			}
			if ( $required ) echo '<p class="description">' . esc_html__( 'Select at least one option.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
			if ( $field['instructions'] ) echo '<p class="description">' . esc_html( $field['instructions'] ) . '</p>';
			echo '</fieldset>';
			return;
		}
		echo '<p><label>' . esc_html( $field['name'] ) . ' ';
		if ( 'select' === $type ) {
			echo '<select name="' . esc_attr( $name ) . '"' . ( $required ? ' required' : '' ) . '>';
			echo '<option value="">' . esc_html__( 'Select an option', 'videowhisper-video-for-tutor-lms' ) . '</option>';
			foreach ( $field['options'] as $choice ) {
				echo '<option value="' . esc_attr( $choice ) . '">' . esc_html( $choice ) . '</option>';
			}
			echo '</select>';
		} elseif ( 'textarea' === $type ) {
			echo '<textarea name="' . esc_attr( $name ) . '" maxlength="2000" placeholder="' . esc_attr( $field['placeholder'] ) . '"' . ( $required ? ' required' : '' ) . '></textarea>';
		} elseif ( 'toggle' === $type ) {
			echo '<input type="checkbox" value="1" name="' . esc_attr( $name ) . '"' . ( $required ? ' required' : '' ) . '>';
		} else {
			echo '<input type="text" name="' . esc_attr( $name ) . '" maxlength="2000" placeholder="' . esc_attr( $field['placeholder'] ) . '"' . ( $required ? ' required' : '' ) . '>';
		}
		echo '</label>' . ( $field['instructions'] ? '<br><span class="description">' . esc_html( $field['instructions'] ) . '</span>' : '' ) . '</p>';
	}
	/** Verify that registration cannot fall through to a legacy account-creating endpoint. */
	private static function require_contact_only_support( string $product ): void {
		$compatibility = self::request( 'connection/capabilities', array() );
		if ( 'contact_only' !== ( $compatibility['kind'] ?? '' ) || ! is_array( $compatibility['products'] ?? null ) || ! in_array( $product, $compatibility['products'], true ) ) {
			throw new RuntimeException( 'provider_version' );
		}
	}

	private static function connection_body( array $data ): array {
		return array( 'site' => home_url( '/' ), 'plugin' => self::PRODUCT, 'connection_token' => $data['connection_token'] ?? '' );
	}

	private static function bonus_key( $offer ): string {
		if ( ! is_array( $offer ) || ! is_string( $offer['key'] ?? null ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $offer['key'] ) || ! is_int( $offer['days'] ?? null ) || $offer['days'] < 1 || $offer['days'] > 3650 || ! is_string( $offer['name'] ?? null ) || ! is_string( $offer['base_name'] ?? null ) || ! is_int( $offer['account'] ?? null ) ) {
			return '';
		}
		return $offer['key'];
	}

	private static function render_support_panel( array $adapter, array $status ): void {
		echo '<div class="vws-connect-card"><h3>' . esc_html__( 'Support and conversations', 'videowhisper-video-for-tutor-lms' ) . '</h3>';
		$links = array( 'conversations_url' => __( 'View previous conversations', 'videowhisper-video-for-tutor-lms' ) );
		if ( true === ( $status['support_intake'] ?? false ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local shared form renderer escapes its dynamic attributes.
			echo self::form( $adapter, 'support' );
			self::support_fields( self::PRODUCT, true );
		} else {
			$links = array( 'support_login_url' => __( 'Sign in and contact support', 'videowhisper-video-for-tutor-lms' ) ) + $links;
		}
		foreach ( $links as $key => $label ) {
			$url = $status[ $key ] ?? '';
			if ( 'support_login_url' === $key && ! $url ) {
				$url = self::provider() . '/contact-login/';
			}
			$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
			if ( is_array( $parts ) && 'https' === ( $parts['scheme'] ?? '' ) && 'consult.videowhisper.com' === ( $parts['host'] ?? '' ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && ! isset( $parts['port'] ) ) {
				echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
			}
		}
		echo '</div>';
	}

	private static function downloads( array $status ): void {
		$downloads = $status['downloads_login_url'] ?? '';
		$target    = is_string( $downloads ) && strlen( $downloads ) <= 2048 ? wp_parse_url( $downloads ) : false;
		if ( ! is_array( $target ) || 'https' !== ( $target['scheme'] ?? '' ) || 'consult.videowhisper.com' !== ( $target['host'] ?? '' ) || isset( $target['user'] ) || isset( $target['pass'] ) || isset( $target['port'] ) ) {
			$downloads = self::provider() . '/downloads/';
		}
		echo '<h2>' . esc_html__( 'Downloads', 'videowhisper-video-for-tutor-lms' ) . '</h2>';
		echo '<p>' . esc_html__( 'Sign in to VideoWhisper Downloads to review and download VideoWhisper Updater. Install and connect the Updater on this website to access Pro plugins included with your plan or trial.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $downloads ) . '">' . esc_html__( 'Open VideoWhisper Downloads', 'videowhisper-video-for-tutor-lms' ) . '</a></p>';
	}

	/** Accept the legacy single offer or a bounded set with common terms. */
	private static function bonus_choices( $value ): array {
		if ( ! isset( $value['choices'] ) ) {
			$key = self::bonus_key( $value );
			return $key ? array( $key => $value ) : array();
		}
		if ( ! is_array( $value['choices'] ) || count( $value['choices'] ) > 32 ) {
			return array();
		}
		$result = array();
		$accounts = array();
		$terms = null;
		foreach ( $value['choices'] as $choice ) {
			$key = self::bonus_key( $choice );
			if ( ! $key || isset( $result[ $key ] ) || $choice['account'] < 1 || isset( $accounts[ $choice['account'] ] ) || ! is_string( $choice['account_name'] ?? null ) || '' === trim( $choice['account_name'] ) ) {
				return array();
			}
			$current = array( $choice['name'], $choice['days'], $choice['returns_to_free'] ?? null, $choice['included_downloads'] ?? array() );
			if ( null !== $terms && $current !== $terms ) {
				return array();
			}
			$terms = $current;
			$result[ $key ] = $choice;
			$accounts[ $choice['account'] ] = true;
		}
		return $result;
	}

	private static function bonus( array $adapter, array $status ): void {
		$choices = self::bonus_choices( $status['bonus_offer'] ?? null );
		$offer = reset( $choices );
		$multiple = isset( $status['bonus_offer']['choices'] );
		echo '<h2>' . esc_html__( 'Bonus Pro trial', 'videowhisper-video-for-tutor-lms' ) . '</h2>';
		if ( ! $offer ) {
			echo '<p>' . esc_html__( 'No bonus is available for this connection right now. Check the Account tab for site verification and plan status.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
			return;
		}
		/* translators: 1: bonus plan, 2: trial duration in days, 3: current or free registration plan. */
		$review = sprintf( __( '%1$s offers %2$d days of Pro access for this website. The base account plan is %3$s.', 'videowhisper-video-for-tutor-lms' ), $offer['name'], $offer['days'], $offer['base_name'] );
		if ( $multiple ) {
			/* translators: 1: bonus plan, 2: trial duration in days. */
			$review = sprintf( __( '%1$s offers %2$d days of Pro access for one eligible account on this website.', 'videowhisper-video-for-tutor-lms' ), $offer['name'], $offer['days'] );
		} elseif ( is_string( $offer['account_name'] ?? null ) && '' !== $offer['account_name'] ) {
			echo '<p><strong>' . esc_html( $offer['account_name'] ) . '</strong></p>';
		}
		echo '<p>' . esc_html( $review ) . '</p>';
		echo '<p>' . esc_html__( 'The bonus is free and does not convert to a paid subscription.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
		if ( is_array( $offer['included_downloads'] ?? null ) ) {
			$names = array_slice( array_filter( $offer['included_downloads'], 'is_string' ), 0, 20 );
			if ( $names ) {
				/* translators: %1$s: list of plugin names. */
				echo '<p>' . esc_html( sprintf( __( 'Included downloads: %1$s', 'videowhisper-video-for-tutor-lms' ), implode( ', ', $names ) ) ) . '</p>';
			}
		}
		if ( ! $offer['account'] ) {
			echo '<p>' . esc_html__( 'Accepting this offer will create a new free account for this website.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
		}
		echo '<p>' . esc_html( ! empty( $offer['returns_to_free'] ) ? __( 'At the end of the bonus, the account returns to its base plan and any remaining base trial time resumes.', 'videowhisper-video-for-tutor-lms' ) : __( 'At the end of the bonus, the account pauses.', 'videowhisper-video-for-tutor-lms' ) ) . '</p>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The form builder escapes all attributes and generates a native nonce.
		echo self::form( $adapter, 'bonus' );
		if ( $multiple ) {
			echo '<fieldset><legend><strong>' . esc_html__( 'Choose the account to upgrade', 'videowhisper-video-for-tutor-lms' ) . '</strong></legend>';
			foreach ( $choices as $key => $choice ) {
				echo '<p><label><input required type="radio" name="offer" value="' . esc_attr( $key ) . '"> ' . esc_html( $choice['account_name'] ) . ' (' . esc_html( $choice['base_name'] ) . ')</label></p>';
			}
			echo '</fieldset>';
		} else {
			echo '<input type="hidden" name="offer" value="' . esc_attr( $offer['key'] ) . '">';
		}
		echo '<p><label><input type="checkbox" name="approve_bonus" value="1" required> ' . esc_html__( 'I approve applying this bonus plan to the website account.', 'videowhisper-video-for-tutor-lms' ) . '</label></p><button type="submit" class="button button-primary">' . esc_html__( 'Activate bonus trial', 'videowhisper-video-for-tutor-lms' ) . '</button></form>';
	}

	/** Scope the short-lived retry to the consenting admin, site, product and pending request. */
	private static function retry_key(): string {
		return 'vw_code_videowhisper-video-for-tutor-lms_' . get_current_blog_id() . '_' . get_current_user_id();
	}

	private static function remember_request( string $operation, array $body, array &$pending ): void {
		$pending['request_id'] = wp_generate_uuid4();
		set_transient(
			self::retry_key(),
			array(
				'id'     => $pending['request_id'],
				'email'  => $body['email'],
				'route'  => $operation,
				'name'   => 'register' === $operation ? $body['name'] : '',
				'last'   => time(),
				'until'  => time() + 15 * MINUTE_IN_SECONDS,
			),
			15 * MINUTE_IN_SECONDS
		);
	}

	private static function pending_request( array $pending ): array {
		$retry = get_transient( self::retry_key() );
		if ( empty( $pending['consent'] ) || empty( $pending['request_id'] ) || ! is_array( $retry ) ||
			$pending['request_id'] !== ( $retry['id'] ?? '' ) || empty( $retry['email'] ) ||
			$retry['email'] !== ( $pending['pending_email'] ?? '' ) || ! is_email( $retry['email'] ) ||
			! in_array( $retry['route'] ?? '', array( 'register', 'login' ), true ) || ( $retry['until'] ?? 0 ) <= time() ) {
			return array();
		}
		return $retry;
	}

	private static function resend_code( array $pending, array $input ): void {
		$retry = self::pending_request( $pending );
		if ( ! $retry || $retry['id'] !== ( $input['request_id'] ?? '' ) ) {
			return;
		}
		if ( $retry['last'] + MINUTE_IN_SECONDS > time() ) {
			$retry['result'] = 'wait';
		} else {
			$retry['last'] = time();
			$retry['result'] = 'failed';
			if ( ! set_transient( self::retry_key(), $retry, $retry['until'] - time() ) ) {
				return;
			}
			$body = array( 'email' => $retry['email'] );
			if ( 'register' === $retry['route'] ) {
				$body['name'] = $retry['name'];
			}
			try {
				self::require_contact_only_support( self::PRODUCT );
				$body['client_site_url'] = home_url( '/' );
				$body['client_plugin']   = self::PRODUCT;
				$body['connection_only'] = 1;
				self::request( 'remote/' . $retry['route'], $body );
				$retry['result'] = 'sent';
			} catch ( \Throwable $error ) {
				// Leave the code form usable and never display provider errors containing contact details.
				return;
			}
		}
		set_transient( self::retry_key(), $retry, max( 1, $retry['until'] - time() ) );
	}

	private static function resend_form( array $pending, array $adapter = array() ): void {
		$retry = self::pending_request( $pending );
		if ( ! $retry ) {
			echo '<p>' . esc_html__( 'To request a new email, start again with your address.', 'videowhisper-video-for-tutor-lms' ) . '</p>';
			return;
		}
		$messages = array(
			'wait'   => __( 'Please wait a full minute between requests, then try again.', 'videowhisper-video-for-tutor-lms' ),
			'failed' => __( 'We could not confirm delivery. Check your inbox or try again in a minute.', 'videowhisper-video-for-tutor-lms' ),
			'sent'   => __( 'Another email was requested. Use the code from the latest message.', 'videowhisper-video-for-tutor-lms' ),
		);
		if ( isset( $retry['result'] ) ) {
			echo '<p role="status">' . esc_html( $messages[ $retry['result'] ] ) . '</p>';
			unset( $retry['result'] );
			set_transient( self::retry_key(), $retry, max( 1, $retry['until'] - time() ) );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form() escapes fields and adds a nonce.
		echo self::form( $adapter, 'resend' );
		echo '<input type="hidden" name="request_id" value="' . esc_attr( $retry['id'] ) . '">';
		echo '<p><button class="button button-secondary" type="submit">' . esc_html__( 'Resend code', 'videowhisper-video-for-tutor-lms' ) . '</button> ' . esc_html__( 'Available once a minute for 15 minutes.', 'videowhisper-video-for-tutor-lms' ) . '</p></form>';
	}



	public static function post(): void {
		$input = self::connect_post( 'vws_crm_client_' . self::PRODUCT );
		if ( self::PRODUCT !== ( $input['plugin'] ?? '' ) ) wp_die( '', '', array( 'response' => 400 ) );

		$data = self::data();
		$updater = self::updater();
		$binding = self::updater_binding( $updater );
		if ( self::updater_changed( $data, $binding ) ) {
			unset( $data['connection_token'], $data['contact_hint'], $data['status'], $data['pending_email'], $data['updater_binding'], $data['proof_key'], $data['proof_binding'] );
		}
		try {
			self::handle_action( $input, $data, $updater, $binding );
			unset( $data['error'], $data['error_reason'] );
		} catch ( Throwable $e ) {
			$data['error'] = time();
			$reason = $e->getMessage();
			$data['error_reason'] = in_array( $reason, array( 'provider_version', 'registration_unavailable', 'registration_changed' ), true ) ? $reason : '';
		}
		update_option( self::OPTION, $data, false );
		$operation = $input['operation'] ?? '';
		$query = array();
		if ( in_array( $operation, array( 'load_registration', 'register', 'restart' ), true ) ) $query['contact'] = 'new';
		if ( 'code_login' === $operation ) $query['email_action'] = 'code';
		if ( self::valid_token( $data['connection_token'] ?? '' ) ) {
			$query['connect_view'] = in_array( $operation, array( 'support', 'bonus' ), true ) ? $operation : 'account';
		} elseif ( 'use_updater' === $operation ) {
			$query['connect_method'] = 'updater';
		} elseif ( 'disconnect' !== $operation ) {
			$query['connect_method'] = 'email';
		}
		self::redirect_to_connect( $query );
	}

	private static function handle_action( array $input, array &$data, array $updater, string $binding ): void {
		$operation = $input['operation'] ?? '';
		$token = $data['connection_token'] ?? '';
		$connected = self::valid_token( $token );

		if ( 'resend' === $operation && ! $connected ) {
			self::resend_code( $data, $input );
			return;
		}
		if ( 'restart' === $operation && ! $connected ) {
			delete_transient( self::retry_key() );
			unset( $data['request_id'] );
			unset( $data['pending_email'], $data['consent'], $data['status'] );
			return;
		}
		if ( 'load_registration' === $operation && ! $connected && empty( $data['pending_email'] ) ) {
			delete_transient( self::registration_key() );
			$form = self::request( 'connection/registration-form', array( 'client_plugin' => self::PRODUCT ) );
			if ( ! self::valid_registration( $form ) || ! set_transient( self::registration_key(), $form, 15 * MINUTE_IN_SECONDS ) ) {
				throw new RuntimeException( 'registration_unavailable' );
			}
			return;
		}

		if ( in_array( $operation, array( 'snooze', 'hide', 'restore' ), true ) ) {
			// Retain the existing per-user preferences used by older companion screens.
			$key = self::OPTION . '_notice_' . hash( 'sha256', '|' . $token );
			update_user_meta( get_current_user_id(), $key, 'hide' === $operation ? -1 : ( 'snooze' === $operation ? time() + DAY_IN_SECONDS : 0 ) );
			return;
		}

		if ( ! $connected ) {
			self::start_connection( $operation, $input, $data, $updater, $binding );
			return;
		}

		$body = self::connection_body( $data );
		switch ( $operation ) {
			case 'disconnect':
				$disconnected = array( 'revocation_pending' => false, 'connected_before' => true );
				// Stop local requests even if the provider cannot confirm revocation.
				update_option( self::OPTION, $disconnected, false );
				try {
					self::request( 'connection/disconnect', $body );
				} catch ( Throwable $e ) {
					$disconnected['revocation_pending'] = true;
				}
				$data = $disconnected;
				return;

			case 'support':
				if ( empty( $data['consent'] ) || true !== ( $data['status']['support_intake'] ?? false ) ) {
					throw new RuntimeException( 'support_connection' );
				}
				self::redirect_to_support( $body + array( 'main_app' => 1 ) + self::support_payload( $input, self::PRODUCT, true ) );
				return;

			case 'bonus':
				$choices = self::bonus_choices( $data['status']['bonus_offer'] ?? null );
				$key = is_string( $input['offer'] ?? null ) ? ( $choices[ $input['offer'] ]['key'] ?? '' ) : '';
				if ( ! $key || empty( $data['consent'] ) || '1' !== ( $input['approve_bonus'] ?? '' ) ||
					! is_string( $input['offer'] ?? null ) || ! hash_equals( $key, $input['offer'] ) ) {
					throw new RuntimeException( 'approval' );
				}
				$data['status'] = self::request( 'connection/bonus', $body + array( 'offer' => $key ) );
				break;

			case 'verify':
				if ( empty( $data['consent'] ) || ! empty( $data['updater_binding'] ) ) {
					throw new RuntimeException( 'consent' );
				}
				$fingerprint = hash( 'sha256', $token );
				if ( empty( $data['proof_key'] ) || $fingerprint !== ( $data['proof_binding'] ?? '' ) ) {
					$data['proof_key'] = bin2hex( random_bytes( 32 ) );
					$data['proof_binding'] = $fingerprint;
				}
				update_option( self::OPTION, $data, false );
				$data['status'] = self::request( 'connection/verify', $body + array( 'proof_key' => $data['proof_key'] ) );
				break;

			case 'refresh':
				if ( '1' !== ( $input['consent'] ?? '' ) ) {
					throw new RuntimeException( 'consent' );
				}
				$data['consent'] = time();
				$data['status'] = self::request( 'connection/status', $body );
				break;

			default:
				throw new RuntimeException( 'operation' );
		}
		$data['fingerprint'] = hash( 'sha256', $token );
		$data['checked'] = time();
	}

	private static function start_connection( $operation, array $input, array &$data, array $updater, string $binding ): void {
		if ( in_array( $operation, array( 'login', 'register' ), true ) ) {
			if ( '1' !== ( $input['consent'] ?? '' ) || ! is_string( $input['email'] ?? null ) ||
				strlen( $input['email'] ) > 200 || ! is_email( $input['email'] ) ) {
				throw new RuntimeException( 'consent' );
			}
			$email = sanitize_email( $input['email'] );
			$body = array(
				'email'            => $email,
				'name'             => is_string( $input['name'] ?? null ) ? sanitize_text_field( substr( $input['name'], 0, 400 ) ) : '',
				'client_plugin'    => self::PRODUCT,
				'client_site_url'  => home_url( '/' ),
				'connection_only' => 1,
			);
			if ( 'register' === $operation ) {
				$body += self::registration_submission( $input );
			}
			self::require_contact_only_support( self::PRODUCT );
			self::request( 'remote/' . $operation, $body );
			delete_transient( self::registration_key() );
			$data['pending_email'] = $email;
			self::remember_request( $operation, $body, $data );
			$data['consent'] = time();
			unset( $data['revocation_pending'] );
			return;
		}

		if ( in_array( $operation, array( 'confirm', 'code_login' ), true ) ) {
			$email = 'confirm' === $operation ? ( $data['pending_email'] ?? '' ) : ( $input['email'] ?? '' );
			$consent = 'confirm' === $operation ? ! empty( $data['consent'] ) : '1' === ( $input['consent'] ?? '' );
			if ( ! $consent || ! is_string( $email ) || strlen( $email ) > 200 || ! is_email( $email ) ||
				! is_string( $input['pin'] ?? null ) || '' === $input['pin'] || strlen( $input['pin'] ) > 128 ) {
				throw new RuntimeException( 'confirmation' );
			}
			self::require_contact_only_support( self::PRODUCT );
			$result = self::request(
				'remote/confirm',
				array(
					'email'            => sanitize_email( $email ),
					'pin'              => $input['pin'],
					'client_plugin'    => self::PRODUCT,
					'client_site_url'  => home_url( '/' ),
					'connection_only' => 1,
				)
			);
		} elseif ( 'use_updater' === $operation ) {
			if ( '1' !== ( $input['report_plugin'] ?? '' ) || ! $updater ||
				! is_string( $input['updater_choice'] ?? null ) || ! wp_verify_nonce( $input['updater_choice'], self::PRODUCT . $binding ) ||
				true !== ( self::request( 'connection/capabilities', array() )['updater_connection'] ?? false ) ) {
				throw new RuntimeException( 'updater_consent' );
			}
			$result = self::request(
				'connection/updater',
				array(
					'site'          => home_url( '/' ),
					'plugin'        => self::PRODUCT,
					'account_id'    => $updater['pro_account_id'],
					'credential'    => $updater['pro_credential'],
					'report_plugin' => true,
				)
			);
			if ( ! hash_equals( $binding, self::updater_binding( self::updater() ) ) ) {
				throw new RuntimeException( 'updater_identity' );
			}
		} else {
			throw new RuntimeException( 'operation' );
		}

		$token = $result['connection_token'] ?? null;
		if ( ! self::valid_token( $token ) ) {
			throw new RuntimeException( 'scope' );
		}

		delete_transient( self::retry_key() );
		unset( $data['request_id'], $data['pending_email'], $data['status'], $data['proof_key'], $data['proof_binding'], $data['revocation_pending'], $data['attempted'] );
		if ( 'use_updater' === $operation ) {
			unset( $data['contact_hint'] );
			$data['updater_binding'] = $binding;
		} else {
			unset( $data['updater_binding'] );
			$data['contact_hint'] = self::contact_hint( $email );
		}
		$data['consent'] = time();
		$data['connection_token'] = $token;
		$data['connected_before'] = true;
		$data['fingerprint'] = hash( 'sha256', $token );
		$data['status'] = self::request( 'connection/status', self::connection_body( $data ) );
		$data['checked'] = time();
	}

	private static function registration_submission( array $input ): array {
		$form = self::saved_registration();
		if ( ! $form || ( $input['registration_revision'] ?? '' ) !== $form['revision'] ) {
			throw new RuntimeException( 'registration_changed' );
		}
		$terms = $input['registration_terms'] ?? '';
		if ( ( $form['terms'] || $form['terms_url'] ) && '1' !== $terms ) {
			throw new RuntimeException( 'registration_terms' );
		}
		$values = $input['registration_fields'] ?? array();
		if ( ! is_array( $values ) || array_diff_key( $values, $form['fields'] ) ) {
			throw new RuntimeException( 'registration_fields' );
		}
		$fields = array();
		foreach ( $values as $index => $value ) {
			$field = $form['fields'][ $index ];
			if ( 'multiselect' === $field['type'] && is_array( $value ) && count( $value ) <= count( $field['options'] ) ) {
				foreach ( $value as $choice ) {
					if ( ! in_array( $choice, $field['options'], true ) ) {
						throw new RuntimeException( 'registration_fields' );
					}
				}
				$fields[ $field['name'] ] = array_values( $value );
			} elseif ( 'multiselect' !== $field['type'] && is_string( $value ) && strlen( $value ) <= 2000 ) {
				$fields[ $field['name'] ] = sanitize_textarea_field( $value );
			} else {
				throw new RuntimeException( 'registration_fields' );
			}
		}
		return array(
			'registration_revision' => $form['revision'],
			'registration_terms'    => '1' === $terms ? '1' : '',
			'fields'                => $fields,
		);
	}

	private static function redirect_to_support( array $body ): void {
		$result = self::request( 'connection/support', $body );
		$url = isset( $result['review_url'] )
			? self::modern_review_url( $result['review_url'] )
			: self::inquiry_url( $result['inquiry_url'] ?? null );
		self::redirect_review( $url );
	}

	private static function updater_changed( array $data, string $binding ): bool {
		return ! empty( $data['updater_binding'] ) && $binding !== $data['updater_binding'];
	}

	/** Refresh only with the site's existing consent and current product session. */
	public static function refresh(): void {
		$original = get_option( self::OPTION, array() );
		$data = self::validate_saved( $original );
		$token = $data['connection_token'] ?? '';
		if ( empty( $data['consent'] ) || ! self::valid_token( $token ) ||
			(int) ( $data['attempted'] ?? 0 ) > time() - HOUR_IN_SECONDS ||
			self::updater_changed( $data, self::updater_binding( self::updater() ) ) ) {
			return;
		}
		$fingerprint = hash( 'sha256', $token );
		if ( $fingerprint !== ( $data['fingerprint'] ?? '' ) ) {
			unset( $data['status'], $data['checked'] );
		}
		$data['attempted'] = time();
		$data['fingerprint'] = $fingerprint;
		try {
			$data['status'] = self::request( 'connection/status', self::connection_body( $data ) );
			$data['checked'] = time();
			unset( $data['error'] );
		} catch ( Throwable $e ) {
			$data['error'] = time();
		}
		// A completed request must not restore a session changed or disconnected while it ran.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare and update in one statement, then invalidate the option cache.
		$updated = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => maybe_serialize( $data ) ),
			array( 'option_name' => self::OPTION, 'option_value' => maybe_serialize( $original ) ),
			array( '%s' ),
			array( '%s', '%s' )
		);
		if ( 1 === $updated ) {
			wp_cache_delete( self::OPTION, 'options' );
			if ( isset( wp_load_alloptions()[ self::OPTION ] ) ) {
				wp_cache_delete( 'alloptions', 'options' );
			}
		}
	}
}
