<?php

namespace TinySolutions\mlt\Controllers;

use TinySolutions\mlt\Controllers\Admin\McpPage;
use TinySolutions\mlt\Modules\Mcp\McpConnection;
use TinySolutions\mlt\Helpers\Fns;
use TinySolutions\mlt\Traits\SingletonTrait;

// Do not allow directly accessing this file.
if ( ! defined( 'ABSPATH' ) ) {
	exit( 'This script cannot be accessed directly.' );
}

/**
 * AssetsController
 */
class AssetsController {
	/**
	 * Singleton
	 */
	use SingletonTrait;

	/**
	 * Plugin version
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Ajax URL
	 *
	 * @var string
	 */
	private $ajaxurl;

	/**
	 * Class Constructor
	 */
	public function __construct() {
		$this->version = ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? time() : TSMLT_VERSION;
		/**
		 * Admin scripts.
		 */
		add_action( 'admin_enqueue_scripts', [ $this, 'backend_assets' ], 99 );
	}


	/**
	 * Registers Admin scripts.
	 *
	 * @return void
	 */
	public function backend_assets() {
		$scripts = [
			[
				'handle' => 'tsmlt-settings',
				'src'    => tsmlt()->get_assets_uri( 'js/backend/admin-settings.js' ),
				// The build uses WordPress's React (see vite.config.ts).
				'deps'   => [ 'react', 'react-dom' ],
				'footer' => true,
			],
		];
		// Register public scripts.
		foreach ( $scripts as $script ) {
			wp_register_script( $script['handle'], $script['src'], $script['deps'], $this->version, $script['footer'] );
		}
		$styles = [
			[
				'handle' => 'tsmlt-settings-style',
				'src'    => tsmlt()->get_assets_uri( 'css/backend/admin-settings.css' ),
			],
		];
		// Register public styles.
		foreach ( $styles as $style ) {
			wp_register_style( $style['handle'], $style['src'], [], $this->version );
		}
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- No nonce needed for page check.
		$current_page = sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) );
		$plugin_pages = [ 'media-library-tools', 'tsmlt-get-pro', 'tsmlt-pricing-pro', McpPage::PAGE_SLUG ];

		// The MCP page's Documentation tab is plain WordPress markup with its own
		// styles; only its Connection tab runs the React app.
		$react_page = 'media-library-tools' === $current_page || ( McpPage::PAGE_SLUG === $current_page && McpPage::TAB_CONNECTION === McpPage::current_tab() );

		if ( 'upload.php' === $pagenow && in_array( $current_page, $plugin_pages, true ) && ( McpPage::PAGE_SLUG !== $current_page || $react_page ) ) {
			wp_enqueue_style( 'tsmlt-settings-style' );
		}

		if ( 'upload.php' === $pagenow && $react_page ) {
			// Enqueue ThickBox scripts and styles.
			wp_enqueue_script( 'thickbox' );
			wp_enqueue_style( 'thickbox' );
			wp_enqueue_script( 'tsmlt-settings' );

			// WPml Create Issue.
			wp_dequeue_style( 'wpml-tm-styles' );
			wp_dequeue_script( 'wpml-tm-scripts' );

			$upload_dir = wp_upload_dir(); // Get the upload directory path.
			wp_localize_script(
				'tsmlt-settings',
				'tsmltParams',
				[
					'ajaxUrl'       => esc_url( admin_url( 'admin-ajax.php' ) ),
					'adminUrl'      => esc_url( admin_url() ),
					'hasExtended'   => tsmlt()->has_pro(),
					'proVersion'    => defined( 'TSMLTPRO_VERSION' ) ? TSMLTPRO_VERSION : false,
					'proLink'       => tsmlt()->pro_version_link(),
					'includesUrl'   => esc_url( includes_url() ),
					'uploadUrl'     => esc_url( set_url_scheme( $upload_dir['baseurl'] ?? '#' ) ),
					'uploadBasedir' => $upload_dir['basedir'] ?? '',
					'hasWoo'        => function_exists( 'WC' ),
					'restApiUrl'    => esc_url_raw( rest_url() ),
					'rest_nonce'    => wp_create_nonce( 'wp_rest' ),
					'iconUrl'       => esc_url( tsmlt()->get_assets_uri( 'images/media-library-tools-icon-128x128.png' ) ),
					// Only for users who may open the MCP Docs page; the header hides the link otherwise.
					// The MCP Connection page; empty for users who cannot open it.
					'mcpDocsUrl'    => current_user_can( McpPage::CAPABILITY ) ? esc_url_raw( McpPage::tab_url() ) : '',
					// The MCP page's data; only on that page and only for those who may open it.
					'mcp'           => McpPage::PAGE_SLUG === $current_page && current_user_can( McpPage::CAPABILITY ) ? McpConnection::instance()->settings() : null,
					Fns::NONCE_ID   => wp_create_nonce( Fns::NONCE_ID ),
				]
			);
		}
	}
}
