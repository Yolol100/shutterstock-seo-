<?php
namespace Company\SeoShutterstockAssistant\Logs;

use Company\SeoShutterstockAssistant\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Logger {
	public const OPTION = 'ssia_logs';

	public function error( string $action, array $context = array() ): void {
		$this->write( 'error', $action, $context );
	}

	public function info( string $action, array $context = array() ): void {
		$this->write( 'info', $action, $context );
	}

	public static function latest( int $limit = 20 ): array {
		$logs = get_option( self::OPTION, array() );
		$logs = is_array( $logs ) ? $logs : array();
		$logs = array_values( array_filter( $logs, 'is_array' ) );
		return array_reverse( array_slice( $logs, - absint( $limit ) ) );
	}

	public static function count_level( string $level ): int {
		$logs = get_option( self::OPTION, array() );
		if ( ! is_array( $logs ) ) {
			return 0;
		}
		$count = 0;
		foreach ( $logs as $item ) {
			if ( is_array( $item ) && ( $item['level'] ?? '' ) === $level ) {
				++$count;
			}
		}
		return $count;
	}

	private function write( string $level, string $action, array $context ): void {
		$context = $this->redact( $context );
		$logs    = get_option( self::OPTION, array() );
		$logs    = is_array( $logs ) ? $logs : array();
		$logs[]  = array(
			'level'   => sanitize_key( $level ),
			'action'  => sanitize_key( $action ),
			'context' => $this->sanitize_context( $context ),
			'user_id' => get_current_user_id(),
			'time'    => current_time( 'mysql' ),
		);
		$settings  = Settings::get();
		$retention = max( 50, min( 5000, absint( $settings['log_retention'] ?? 500 ) ) );
		update_option( self::OPTION, array_slice( $logs, -$retention ), false );
	}

	private function redact( array $context ): array {
		$sensitive_keys = array_fill_keys( array( 'apikey', 'apisecret', 'accesstoken', 'refreshtoken', 'oauthclientsecret', 'clientsecret', 'authorization', 'token', 'password' ), true );
		foreach ( $context as $key => $value ) {
			$normalized_key = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $key ) );
			if ( isset( $sensitive_keys[ $normalized_key ] ) ) {
				$context[ $key ] = '[redacted]';
			} elseif ( is_array( $value ) ) {
				$context[ $key ] = $this->redact( $value );
			}
		}
		return $context;
	}

	private function sanitize_context( array $context ): array {
		$clean = array();
		foreach ( $context as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$clean[ $key ] = array_slice( $this->sanitize_context( $value ), 0, 20, true );
			} elseif ( is_scalar( $value ) || null === $value ) {
				$clean[ $key ] = sanitize_text_field( wp_trim_words( (string) $value, 40, '' ) );
			}
		}
		return $clean;
	}
}
