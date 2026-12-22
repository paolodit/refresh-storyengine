<?php
/**
 * Lightweight PSR-4 autoloader.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( __NAMESPACE__ . '\\Autoloader', false ) ) {
	return;
}

class Autoloader {
	/**
	 * Namespace prefix.
	 *
	 * @var string
	 */
	private $prefix;

	/**
	 * Base directory for the namespace.
	 *
	 * @var string
	 */
	private $base_dir;

	public function __construct( $prefix, $base_dir ) {
		$this->prefix   = trim( $prefix, '\\' ) . '\\';
		$this->base_dir = rtrim( $base_dir, '/\\' ) . DIRECTORY_SEPARATOR;
	}

	public function register() {
		spl_autoload_register( array( $this, 'load' ) );
	}

	public function load( $class ) {
		$prefix_length = strlen( $this->prefix );

		if ( 0 !== strncmp( $this->prefix, $class, $prefix_length ) ) {
			return;
		}

		$relative = substr( $class, $prefix_length );
		$file     = $this->base_dir . str_replace( '\\', DIRECTORY_SEPARATOR, $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require $file;
		}
	}
}
