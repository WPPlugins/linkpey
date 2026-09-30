<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LinkPey_Api_Client {

	private $api_base;
	private $token;

	public function __construct( $token_override = null ) {
		$this->api_base = LinkPey::get_api_base_url();
		if ( null !== $token_override && is_string( $token_override ) ) {
			$this->token = trim( $token_override );
		} else {
			$this->token = LinkPey::get_api_token();
		}
	}

	public function has_token() {
		return '' !== $this->token;
	}

	public function test_connection() {
		return $this->get_channels( true );
	}

	public function get_api_base_url() {
		return $this->api_base;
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
			return self::map_transport_error( $response, $url );
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$raw_body    = wp_remote_retrieve_body( $response );
		$data        = json_decode( $raw_body, true );

		if ( $status_code >= 400 ) {
			$error_message = isset( $data['error'] ) ? $data['error'] : __( 'خطای ناشناخته از API.', 'linkpey' );
			return new WP_Error(
				'linkpey_api_error',
				sanitize_text_field( $error_message ),
				array(
					'status_code' => $status_code,
					'url'         => $url,
				)
			);
		}

		return is_array( $data ) ? $data : array();
	}

	private static function map_transport_error( WP_Error $error, $url ) {
		$host       = wp_parse_url( $url, PHP_URL_HOST );
		$host_label = $host ? $host : __( 'سرور لینک‌پی', 'linkpey' );
		$raw        = strtolower( $error->get_error_message() );
		$code       = $error->get_error_code();

		$hint = '';
		$user_message = '';

		if (
			false !== strpos( $raw, 'could not resolve' )
			|| false !== strpos( $raw, 'getaddrinfo' )
			|| false !== strpos( $raw, 'name or service not known' )
		) {
			$user_message = sprintf(
				/* translators: %s: API hostname */
				__( 'نام دامنه %s از روی سرور وردپرس شما resolve نمی‌شود (مشکل DNS).', 'linkpey' ),
				$host_label
			);
			$hint = __( 'DNS سرور یا هاست را بررسی کنید، یا موقتاً از DNS عمومی (مثل 1.1.1.1) استفاده کنید.', 'linkpey' );
		} elseif (
			false !== strpos( $raw, 'timed out' )
			|| false !== strpos( $raw, 'timeout' )
			|| 'http_request_timeout' === $code
		) {
			$user_message = sprintf(
				/* translators: %s: API hostname */
				__( 'درخواست به %s در زمان مجاز پاسخ نگرفت.', 'linkpey' ),
				$host_label
			);
			$hint = __( 'ممکن است فایروال، محدودیت خروجی (egress) یا فیلترینگ شبکه، اتصال را قطع کرده باشد.', 'linkpey' );
		} elseif (
			false !== strpos( $raw, 'failed to connect' )
			|| false !== strpos( $raw, 'connection refused' )
			|| false !== strpos( $raw, 'curl error 7' )
			|| false !== strpos( $raw, 'curl error 28' )
		) {
			$user_message = sprintf(
				/* translators: %s: API hostname */
				__( 'سرور وردپرس شما اصلاً نتوانست به %s وصل شود؛ درخواست به لینک‌پی ارسال نشد.', 'linkpey' ),
				$host_label
			);
			$hint = __( 'احتمالاً هاست یا سرور، درخواست‌های خروجی به APIهای خارجی را مسدود کرده (فایروال، security plugin، یا سیاست hosting). از پشتیبانی هاست بخواهید دسترسی HTTPS خروجی به linkpey.com را باز کند.', 'linkpey' );
		} elseif (
			false !== strpos( $raw, 'ssl' )
			|| false !== strpos( $raw, 'certificate' )
		) {
			$user_message = __( 'خطای SSL هنگام اتصال به لینک‌پی.', 'linkpey' );
			$hint = __( 'تاریخ/ساعت سرور، گواهی CA، یا پروکسی SSL را بررسی کنید.', 'linkpey' );
		} elseif ( false !== strpos( $raw, 'blocked' ) || false !== strpos( $raw, 'forbidden' ) ) {
			$user_message = __( 'درخواست خروجی از سرور شما مسدود شده است.', 'linkpey' );
			$hint = __( 'افزونه امنیتی، WAF، یا تنظیمات سرور ممکن است wp_remote_request را محدود کرده باشد.', 'linkpey' );
		} else {
			$user_message = sprintf(
				/* translators: %s: API hostname */
				__( 'ارتباط با %s برقرار نشد و درخواست به API لینک‌پی نرسید.', 'linkpey' ),
				$host_label
			);
			$hint = __( 'لاگ PHP/وب‌سرور را بررسی کنید یا از پشتیبانی هاست بپرسید آیا outbound HTTPS مجاز است.', 'linkpey' );
		}

		return new WP_Error(
			'linkpey_http_error',
			$user_message,
			array(
				'hint'       => $hint,
				'technical'  => $error->get_error_message(),
				'url'        => $url,
				'error_code' => $code,
			)
		);
	}

	public static function format_error_for_admin( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return array(
				'message' => __( 'خطای نامشخص.', 'linkpey' ),
				'hint'    => '',
			);
		}

		$data = $error->get_error_data();
		$hint = is_array( $data ) && ! empty( $data['hint'] ) ? $data['hint'] : '';

		if ( 'linkpey_api_error' === $error->get_error_code() ) {
			$hint = $hint ? $hint : __( 'توکن API یا آدرس API را در تنظیمات بررسی کنید.', 'linkpey' );
		}

		return array(
			'message'   => $error->get_error_message(),
			'hint'      => $hint,
			'technical' => is_array( $data ) && ! empty( $data['technical'] ) ? $data['technical'] : '',
		);
	}

	public static function map_error_message( $error ) {
		$formatted = self::format_error_for_admin( $error );
		return $formatted['message'];
	}
}
