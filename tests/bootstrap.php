<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite with this plugin active.
 *
 * @package TinySolutions\mlt
 */

$tsmlt_plugin_dir = dirname( __DIR__ );

require_once $tsmlt_plugin_dir . '/vendor/autoload.php';

// The suite's own config, driven by environment variables (see tests/README.md).
define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );

// Set by the wp-phpunit Composer package; WP_TESTS_DIR overrides it for a core checkout.
$tsmlt_tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : getenv( 'WP_PHPUNIT__DIR' );

if ( ! $tsmlt_tests_dir || ! file_exists( $tsmlt_tests_dir . '/includes/functions.php' ) ) {
	echo 'Could not find the WordPress test library. Run `composer install` first.' . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

require_once $tsmlt_tests_dir . '/includes/functions.php';

/**
 * Run a usage scan batch's transaction as a savepoint inside the test's own
 * transaction. WP_UnitTestCase wraps every test in a transaction that its
 * tear-down rolls back; a real START TRANSACTION would commit it, leaving
 * the test's fixtures behind. Rollback inside the batch still works.
 * UsedWhereBatchTransactionTest removes this filter to use real
 * transactions and a second database connection.
 *
 * @param string $query SQL.
 *
 * @return string
 */
function tsmlt_tests_batch_transaction_as_savepoint( $query ) {
	$savepoints = [
		TinySolutions\mlt\Modules\UsedWhere\BatchTransaction::BEGIN    => 'SAVEPOINT tsmlt_used_where_batch',
		TinySolutions\mlt\Modules\UsedWhere\BatchTransaction::COMMIT   => 'RELEASE SAVEPOINT tsmlt_used_where_batch',
		TinySolutions\mlt\Modules\UsedWhere\BatchTransaction::ROLLBACK => 'ROLLBACK TO SAVEPOINT tsmlt_used_where_batch',
	];
	return $savepoints[ $query ] ?? $query;
}
tests_add_filter( 'query', 'tsmlt_tests_batch_transaction_as_savepoint' );

/**
 * Load the optional WooCommerce plugin (WOOCOMMERCE_DIR), for the tests that
 * scan real HPOS orders.
 *
 * @return void
 */
function tsmlt_tests_load_woocommerce() {
	require rtrim( getenv( 'WOOCOMMERCE_DIR' ), '/\\' ) . '/woocommerce.php';
}

/**
 * Install WooCommerce's tables in the test database and store orders in them
 * (HPOS).
 *
 * @return void
 */
function tsmlt_tests_install_woocommerce() {
	WC_Install::install();
	update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );
	wc_get_container()->get( Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
}

if ( getenv( 'WOOCOMMERCE_DIR' ) && file_exists( rtrim( getenv( 'WOOCOMMERCE_DIR' ), '/\\' ) . '/woocommerce.php' ) ) {
	tests_add_filter( 'muplugins_loaded', 'tsmlt_tests_load_woocommerce', 5 );
	tests_add_filter( 'setup_theme', 'tsmlt_tests_install_woocommerce' );
}

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $tsmlt_plugin_dir ) {
		// Optional: the official MCP Adapter plugin, for the end-to-end MCP tests.
		$mcp_adapter_dir = getenv( 'MCP_ADAPTER_DIR' );
		if ( $mcp_adapter_dir && file_exists( rtrim( $mcp_adapter_dir, '/\\' ) . '/mcp-adapter.php' ) ) {
			require rtrim( $mcp_adapter_dir, '/\\' ) . '/mcp-adapter.php';
		}

		require $tsmlt_plugin_dir . '/media-library-tools.php';
	}
);

require $tsmlt_tests_dir . '/includes/bootstrap.php';
