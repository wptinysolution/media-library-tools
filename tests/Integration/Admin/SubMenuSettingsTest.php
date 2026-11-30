<?php
/**
 * The "Settings" sub-item under "Media Tools Settings".
 *
 * @package TinySolutions\mlt
 */

use TinySolutions\mlt\Controllers\Admin\SubMenu;

/**
 * SubMenuSettingsTest
 */
class SubMenuSettingsTest extends WP_UnitTestCase {

	/**
	 * Reset the admin menu globals.
	 */
	public function tear_down() {
		$GLOBALS['submenu'] = [];
		parent::tear_down();
	}

	/**
	 * Register the plugin's submenus as a user with a role.
	 *
	 * @param string $role Role.
	 *
	 * @return array List of submenu entries under Media.
	 */
	private function media_submenus( string $role ): array {
		wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
		$GLOBALS['submenu'] = [];
		SubMenu::instance()->register_sub_menu();
		return array_values( $GLOBALS['submenu']['upload.php'] ?? [] );
	}

	/**
	 * "Settings" comes directly after "Media Tools Settings", links to the
	 * same page, uses the sub-item markup and the same capability.
	 */
	public function test_settings_sub_item() {
		$entries = $this->media_submenus( 'administrator' );
		$slugs   = array_column( $entries, 2 );
		$parent  = array_search( 'media-library-tools', $slugs, true );

		$this->assertNotFalse( $parent );
		$settings = $entries[ $parent + 1 ];
		$this->assertSame( 'Settings', trim( wp_strip_all_tags( $settings[0] ) ) );
		$this->assertSame( 'Settings', $settings[3] );
		$this->assertSame( 'upload.php?page=media-library-tools', $settings[2] );
		$this->assertSame( SubMenu::MENU_CAPABILITY, $settings[1] );
		$this->assertStringContainsString( '<span class="tsmlt-submenu"', $settings[0] );
		$this->assertSame( admin_url( 'upload.php?page=media-library-tools' ), admin_url( $settings[2] ), 'Same address as the parent page.' );
	}

	/**
	 * The link adds no second page: the page callback is hooked once.
	 */
	public function test_page_is_not_registered_twice() {
		$this->media_submenus( 'administrator' );
		$hook = get_plugin_page_hookname( 'media-library-tools', 'upload.php' );

		$this->assertSame( 10, has_action( $hook, [ SubMenu::instance(), 'wp_media_page_callback' ] ) );
		$this->assertSame( '', get_plugin_page_hook( SubMenu::SETTINGS_LINK, 'upload.php' ) ?? '', 'The Settings link has no page hook of its own.' );
	}

	/**
	 * Editors (upload_files) see it too, like the parent page.
	 */
	public function test_visible_to_editors() {
		$slugs = array_column( $this->media_submenus( 'editor' ), 2 );

		$this->assertContains( 'media-library-tools', $slugs );
		$this->assertContains( SubMenu::SETTINGS_LINK, $slugs );
	}
}
