<?php
/**
 * Template Context Service
 *
 * Tracks WordPress theme and template context with child spans for template parts.
 * Monitors template loading performance including headers, footers, and sidebars.
 *
 * @package OPA\Services
 * @since 1.0.0
 */

namespace OPA\Services;

use OPA\VendorPrefixed\OpenTelemetry\API\Trace\SpanKind;

/**
 * Template Context Service Class
 *
 * Tracks template and theme context with child spans for template parts.
 */
class TemplateContextService {

	/**
	 * Span manager.
	 *
	 * @var SpanManager
	 */
	private $span_manager;

	/**
	 * Config.
	 *
	 * @var \OPA\Config
	 */
	private $config;

	/**
	 * Active template spans.
	 *
	 * @var array
	 */
	private $active_spans = array();

	/**
	 * Constructor
	 *
	 * @param SpanManager $span_manager Span manager instance.
	 * @param \OPA\Config $config       Configuration instance.
	 */
	public function __construct( SpanManager $span_manager, \OPA\Config $config ) {
		$this->span_manager = $span_manager;
		$this->config       = $config;

		// Hook to capture theme early
		add_action( 'init', [ $this, 'set_theme_context' ], 20 );

		// Hook to capture template file
		add_filter( 'template_include', [ $this, 'set_template_context' ], 9999 );

		// Hook into template part loading
		add_action( 'get_header', [ $this, 'start_header_span' ], 1 );
		add_action( 'wp_head', [ $this, 'end_header_span' ], PHP_INT_MAX );

		add_action( 'get_footer', [ $this, 'start_footer_span' ], 1 );
		add_action( 'wp_footer', [ $this, 'end_footer_span' ], PHP_INT_MAX );

		add_action( 'get_sidebar', [ $this, 'start_sidebar_span' ], 1 );
		add_action( 'dynamic_sidebar_before', [ $this, 'end_sidebar_span' ], PHP_INT_MAX );

		// Hook into template part loading
		add_action( 'get_template_part', [ $this, 'start_template_part_span' ], 1, 3 );
		add_action( 'get_template_part', [ $this, 'end_template_part_span' ], PHP_INT_MAX, 3 );
	}

	/**
	 * Get the configured attribute prefix
	 *
	 * @return string Attribute prefix (e.g., 'opa.')
	 */
	private function get_prefix() {
		return $this->config->get_attribute_prefix();
	}

	/**
	 * Start header template span
	 *
	 * @param string|null $name Name of the specific header file, if any.
	 */
	public function start_header_span( $name = null ) {
		$this->start_template_span( 'header', $name ? "header-{$name}.php" : 'header.php' );
	}

	/**
	 * End header template span
	 */
	public function end_header_span() {
		$this->end_template_span( 'header' );
	}

	/**
	 * Start footer template span
	 *
	 * @param string|null $name Name of the specific footer file, if any.
	 */
	public function start_footer_span( $name = null ) {
		$this->start_template_span( 'footer', $name ? "footer-{$name}.php" : 'footer.php' );
	}

	/**
	 * End footer template span
	 */
	public function end_footer_span() {
		$this->end_template_span( 'footer' );
	}

	/**
	 * Start sidebar template span
	 *
	 * @param string|null $name Name of the specific sidebar file, if any.
	 */
	public function start_sidebar_span( $name = null ) {
		$this->start_template_span( 'sidebar', $name ? "sidebar-{$name}.php" : 'sidebar.php' );
	}

	/**
	 * End sidebar template span
	 */
	public function end_sidebar_span() {
		$this->end_template_span( 'sidebar' );
	}

	/**
	 * Start template part span
	 *
	 * @param string      $slug The slug name for the generic template.
	 * @param string|null $name The name of the specialized template, if any.
	 * @param array       $args Additional arguments passed to the template.
	 */
	public function start_template_part_span( $slug, $name = null, $args = array() ) {
		$template_name = $name ? "{$slug}-{$name}.php" : "{$slug}.php";
		$this->start_template_span( 'template_part', $template_name );
	}

	/**
	 * End template part span
	 *
	 * @param string      $slug The slug name for the generic template.
	 * @param string|null $name The name of the specialized template, if any.
	 * @param array       $args Additional arguments passed to the template.
	 */
	public function end_template_part_span( $slug, $name = null, $args = array() ) {
		$this->end_template_span( 'template_part' );
	}

	/**
	 * Start a generic template span
	 *
	 * @param string $key Unique key for this span
	 * @param string $template_name Template filename
	 */
	private function start_template_span( $key, $template_name ) {
		if ( ! $this->span_manager->is_active() ) {
			return;
		}

		// Don't create duplicate spans
		if ( isset( $this->active_spans[ $key ] ) ) {
			return;
		}

		if ( ! function_exists( 'wp_otel_get_tracer' ) ) {
			return;
		}

		$tracer = wp_otel_get_tracer( 'wordpress-templates' );
		if ( ! $tracer ) {
			return;
		}

		try {
			$prefix = $this->get_prefix();

			$span = $tracer->spanBuilder( "load_template: {$template_name}" )
				->setSpanKind( SpanKind::KIND_INTERNAL )
				->startSpan();

			$span->setAttributes(
				[
					$prefix . 'code.function'    => 'load_template',
					$prefix . 'wp.template.name' => $template_name,
					$prefix . 'wp.template.type' => $key,
				]
			);

			// Store span and its scope
			$this->active_spans[ $key ] = [
				'span'  => $span,
				'scope' => $span->activate(),
				'start' => microtime( true ),
			];

		} catch ( \Exception $e ) {
			// Tracing must never break template rendering.
		}
	}

	/**
	 * End a generic template span
	 *
	 * @param string $key Unique key for this span
	 */
	private function end_template_span( $key ) {
		if ( ! isset( $this->active_spans[ $key ] ) ) {
			return;
		}

		try {
			$prefix    = $this->get_prefix();
			$span_data = $this->active_spans[ $key ];
			$duration  = microtime( true ) - $span_data['start'];

			// Add duration attribute
			$span_data['span']->setAttribute( $prefix . 'template.duration_ms', round( $duration * 1000, 2 ) );

			// Deactivate and end span
			if ( isset( $span_data['scope'] ) ) {
				$span_data['scope']->detach();
			}

			$span_data['span']->end();

			unset( $this->active_spans[ $key ] );

		} catch ( \Exception $e ) {
			// Tracing must never break template rendering.
		}
	}

	/**
	 * Set theme context attributes
	 */
	public function set_theme_context() {
		if ( ! $this->span_manager->is_active() ) {
			return;
		}

		$theme = wp_get_theme();

		if ( ! $theme ) {
			return;
		}

		$prefix = $this->get_prefix();

		$attributes = [
			$prefix . 'code.namespace' => $theme->get( 'Name' ),
			$prefix . 'wp.theme.slug'  => $theme->get_stylesheet(),
		];

		// Add theme version if available
		$version = $theme->get( 'Version' );
		if ( $version ) {
			$attributes[ $prefix . 'wp.theme.version' ] = $version;
		}

		// Add parent theme if child theme is active
		if ( is_child_theme() ) {
			$parent = $theme->parent();
			if ( $parent ) {
				$attributes[ $prefix . 'wp.theme.parent' ] = $parent->get( 'Name' );
			}
		}

		/**
		 * Filter theme context attributes
		 *
		 * @param array $attributes Theme attributes
		 * @param \WP_Theme $theme Theme object
		 */
		$attributes = apply_filters( 'wp_otel_theme_attributes', $attributes, $theme );

		$this->span_manager->add_span_attributes( $attributes );
	}

	/**
	 * Set template context when template is loaded
	 *
	 * @param string $template Template file path
	 * @return string Template file path (unchanged)
	 */
	public function set_template_context( $template ) {
		if ( ! $this->span_manager->is_active() ) {
			return $template;
		}

		$prefix = $this->get_prefix();

		// Check if template is a string (other plugins might modify it)
		if ( ! is_string( $template ) ) {
			$this->span_manager->add_span_attribute(
				$prefix . 'wp.template.warning',
				sprintf( 'Template converted from string to %s by another plugin', gettype( $template ) )
			);
			return $template;
		}

		// Get relative template path
		$relative_template = $this->get_relative_template_path( $template );

		$attributes = [
			'http.route'                 => $relative_template, // Standard OTel semantic convention - keep unprefixed
			$prefix . 'wp.template.file' => $relative_template,
		];

		// Add template type/hierarchy
		$template_type = $this->get_template_type();
		if ( $template_type ) {
			$attributes[ $prefix . 'wp.template.type' ] = $template_type;
		}

		/**
		 * Filter template context attributes
		 *
		 * @param array $attributes Template attributes
		 * @param string $template Template file path
		 */
		$attributes = apply_filters( 'wp_otel_template_attributes', $attributes, $template );

		$this->span_manager->add_span_attributes( $attributes );

		return $template;
	}

	/**
	 * Get relative template path (remove absolute paths for cleaner traces)
	 *
	 * @param string $template Full template path
	 * @return string Relative path
	 */
	private function get_relative_template_path( $template ) {
		// Try to make it relative to theme directory
		$theme_dir      = get_template_directory();
		$stylesheet_dir = get_stylesheet_directory();

		if ( strpos( $template, $stylesheet_dir ) === 0 ) {
			return str_replace( $stylesheet_dir . '/', '', $template );
		}

		if ( strpos( $template, $theme_dir ) === 0 ) {
			return str_replace( $theme_dir . '/', '', $template );
		}

		// Try to make it relative to WordPress root
		$abspath = untrailingslashit( ABSPATH );
		if ( strpos( $template, $abspath ) === 0 ) {
			return str_replace( $abspath . '/', '', $template );
		}

		// Return basename if nothing else works
		return basename( $template );
	}

	/**
	 * Determine template type based on WordPress template hierarchy
	 *
	 * @return string
	 */
	private function get_template_type() {
		if ( is_embed() ) {
			return 'embed';
		}

		if ( is_404() ) {
			return '404';
		}

		if ( is_search() ) {
			return 'search';
		}

		if ( is_front_page() ) {
			return 'front-page';
		}

		if ( is_home() ) {
			return 'home';
		}

		if ( is_post_type_archive() ) {
			return 'archive';
		}

		if ( is_tax() ) {
			return 'taxonomy';
		}

		if ( is_attachment() ) {
			return 'attachment';
		}

		if ( is_single() ) {
			return 'single';
		}

		if ( is_page() ) {
			return 'page';
		}

		if ( is_singular() ) {
			return 'singular';
		}

		if ( is_category() ) {
			return 'category';
		}

		if ( is_tag() ) {
			return 'tag';
		}

		if ( is_author() ) {
			return 'author';
		}

		if ( is_date() ) {
			return 'date';
		}

		if ( is_archive() ) {
			return 'archive';
		}

		return 'index';
	}
}
