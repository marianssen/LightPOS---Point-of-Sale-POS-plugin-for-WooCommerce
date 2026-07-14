<?php
/**
 * Template loader.
 *
 * @package Minimal_POS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Locate and render templates.
 */
class Minimal_POS_Template_Loader {

	/**
	 * Locate a template file.
	 *
	 * @param string $template_name Template relative path.
	 * @return string
	 */
	public function locate( string $template_name ): string {
		$paths = (array) apply_filters(
			'minimal_pos_template_paths',
			[
				trailingslashit( get_stylesheet_directory() ) . 'lightpos/' . ltrim( $template_name, '/' ),
				trailingslashit( get_stylesheet_directory() ) . 'minimal-pos/' . ltrim( $template_name, '/' ),
				trailingslashit( MINIMAL_POS_PATH ) . 'templates/' . ltrim( $template_name, '/' ),
			]
		);

		foreach ( $paths as $path ) {
			if ( is_readable( $path ) ) {
				return $path;
			}
		}

		return trailingslashit( MINIMAL_POS_PATH ) . 'templates/' . ltrim( $template_name, '/' );
	}

	/**
	 * Render a template.
	 *
	 * @param string $template_name Template relative path.
	 * @param array  $args Template args.
	 * @return void
	 */
	public function render( string $template_name, array $args = [] ): void {
		$template = $this->locate( $template_name );

		if ( ! is_readable( $template ) ) {
			return;
		}

		$minimal_pos_args = $args;
		include $template;
	}
}
