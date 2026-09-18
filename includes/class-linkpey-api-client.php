<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LinkPey_Api_Client {

	private $api_base;
	private $token;

	public function __construct() {
		$this->api_base = LinkPey::get_api_base_url();
		$this->token    = LinkPey::get_api_token();
	}

	public function has_token() {
		return '' !== $this->token;
	}

	public function test_connection() {
		return $this->get_channels( true );
	}

	public function get_channels( $force_refresh = false ) {
		if ( ! $this->has_token() ) {
			return new WP_Error( 'linkpey_no_token', __( 'API Token تنظیم نشده است.', 'linkpey' ) );
		}

		$cache_key = 'linkpey_channels_v2_' . md5( $this->token );
		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached && is_array( $cached ) ) {
				return $cached;
			}
		}

		$response = $this->request( 'GET', 'channels/' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$channels = LinkPey_Platform::normalize_channels( $response );
		set_transient( $cache_key, $channels, 10 * MINUTE_IN_SECONDS );
		return $channels;
	}

	public function send_to_channel( $platform, $chat_id, $message, $media_files = array() ) {
		if ( ! $this->has_token() ) {
			return new WP_Error( 'linkpey_no_token', __( 'API Token تنظیم نشده است.', 'linkpey' ) );
		}

		$body = array(
			'platform' => LinkPey_Platform::normalize( sanitize_text_field( $platform ) ),
			'chat_id'  => sanitize_text_field( $chat_id ),
			'message'  => $message,
		);

		if ( ! empty( $media_files ) ) {
			$body['media_files'] = array_values( $media_files );
		}

		return $this->request(
			'POST',
			'send_to_channel/',
			$body,
			! empty( $media_files ) ? 120 : 30
		);
	}

	private function request( $method, $endpoint, $body = null, $timeout = 30 ) {
		$url = $this->api_base . ltrim( $endpoint, '/' );

		$args = array(
			'method'    => $method,
			'timeout'   => (int) $timeout,
			'sslverify' => true,
			'headers'   => array(
				'API-Token'    => $this->token,
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
		);

		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'linkpey_http_error',
				__( 'ارتباط با سرور لینک‌پی برقرار نشد.', 'linkpey' )
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$raw_body    = wp_remote_retrieve_body( $response );
		$data        = json_decode( $raw_body, true );

		if ( $status_code >= 400 ) {
			$error_message = isset( $data['error'] ) ? $data['error'] : __( 'خطای ناشناخته از API.', 'linkpey' );
			return new WP_Error( 'linkpey_api_error', sanitize_text_field( $error_message ) );
		}

		return is_array( $data ) ? $data : array();
	}

	public static function map_error_message( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return __( 'خطای نامشخص.', 'linkpey' );
		}

		$messages = array(
			'linkpey_no_token'   => __( 'API Token تنظیم نشده است.', 'linkpey' ),
			'linkpey_http_error' => __( 'ارتباط با سرور لینک‌پی برقرار نشد.', 'linkpey' ),
		);

		$code = $error->get_error_code();
		if ( isset( $messages[ $code ] ) ) {
			return $messages[ $code ];
		}

		return $error->get_error_message();
	}
}
