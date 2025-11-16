<?php
/**
 * User Context Service
 *
 * Handles user context tracking using OpenTelemetry semantic conventions.
 * Tracks authenticated users, roles, and guest sessions.
 *
 * @package OPA\Services
 * @since 1.0.0
 */

namespace OPA\Services;

use OPA\Config;

/**
 * User Context Service Class
 *
 * Tracks user authentication state and roles in OpenTelemetry spans.
 */
class UserContextService {

	/**
	 * Span manager instance.
	 *
	 * @var SpanManager
	 */
	private $span_manager;

	/**
	 * Config instance.
	 *
	 * @var Config
	 */
	private $config;

	/**
	 * Constructor
	 *
	 * @param SpanManager $span_manager Span manager instance.
	 * @param Config      $config       Configuration instance.
	 */
	public function __construct( SpanManager $span_manager, Config $config ) {
		$this->span_manager = $span_manager;
		$this->config       = $config;

		// Hook after WordPress authentication
		add_action( 'init', [ $this, 'set_user_context' ], 20 );
	}

	/**
	 * Set user context attributes on the current span
	 */
	public function set_user_context() {
		if ( ! $this->span_manager->is_active() ) {
			return;
		}

		$attributes = $this->get_user_attributes();

		/**
		 * Filter user context attributes
		 *
		 * @param array $attributes User attributes
		 */
		$attributes = apply_filters( 'wp_otel_user_attributes', $attributes );

		$this->span_manager->add_span_attributes( $attributes );
	}

	/**
	 * Get user attributes based on authentication state
	 *
	 * @return array
	 */
	private function get_user_attributes() {
		$prefix = $this->config->get_attribute_prefix();

		if ( ! is_user_logged_in() ) {
			return [
				$prefix . 'enduser.id'    => 'guest',
				$prefix . 'enduser.scope' => 'guest',
			];
		}

		$user = wp_get_current_user();

		if ( ! $user || ! $user->ID ) {
			return [
				$prefix . 'enduser.id'    => 'guest',
				$prefix . 'enduser.scope' => 'guest',
			];
		}

		$attributes = [
			$prefix . 'enduser.id'    => (string) $user->ID,
			$prefix . 'enduser.scope' => 'authenticated',
		];

		// Add role if available
		if ( ! empty( $user->roles ) && is_array( $user->roles ) ) {
			// Use the first role as primary
			$attributes[ $prefix . 'enduser.role' ] = $user->roles[0];

			// If user has multiple roles, add them all
			if ( count( $user->roles ) > 1 ) {
				$attributes[ $prefix . 'enduser.roles' ] = implode( ',', $user->roles );
			}
		} else {
			$attributes[ $prefix . 'enduser.role' ] = 'no-role';
		}

		// Add username (optional, may contain PII)
		if ( $this->config->is_enabled( 'track_username' ) ) {
			$attributes[ $prefix . 'enduser.name' ] = $user->user_login;
		}

		return $attributes;
	}
}
