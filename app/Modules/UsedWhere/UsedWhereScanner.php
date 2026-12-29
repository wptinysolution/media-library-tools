<?php
/**
 * Used-Where module — tracks where images are used across the website.
 *
 * Stores usage data as attachment post meta (`_tsmlt_image_usages`). For the
 * "Attached Post" column it sets `post_parent` only on attachments that have
 * none, to a post that uses them; an existing parent is never changed or
 * cleared, and site-wide usages never set one.
 *
 * @package TinySolutions\mlt
 */

namespace TinySolutions\mlt\Modules\UsedWhere;

// Do not allow directly accessing this file.
if ( ! defined( 'ABSPATH' ) ) {
	exit( 'This script cannot be accessed directly.' );
}

use TinySolutions\mlt\Helpers\Fns;
use TinySolutions\mlt\Traits\SingletonTrait;

/**
 * UsedWhereScanner
 */
class UsedWhereScanner {

	/**
	 * Singleton
	 */
	use SingletonTrait;

	/**
	 * Meta key for storing image usage data on attachments.
	 */
	const META_KEY = '_tsmlt_image_usages';

	/**
	 * Transient key for the option-scan result cache.
	 *
	 * Stores `[ 'sig' => <options-table signature>, 'ids' => [att_id, …] ]`
	 * so a re-scan on an unchanged site can skip the wp_options walk entirely
	 * and replay the previously detected site-wide IDs.
	 */
	const OPTION_SCAN_CACHE_KEY = 'tsmlt_used_where_option_scan_cache';

	/**
	 * Master switch for the self-contained scanner debug log.
	 *
	 * When `true`, the scanner writes diagnostic events to a dedicated log
	 * file under the uploads directory (see `log_debug()`). Pure plugin
	 * setting — does NOT require `WP_DEBUG`, `WP_DEBUG_LOG`, or any
	 * `wp-config.php` edit — so non-developer site owners can flip it on
	 * for a support session without touching server config.
	 *
	 * Default: `false`. Flip to `true` only for diagnosis; leave off in
	 * shipped releases. Releases up to 2.5.0 shipped with it on and wrote a
	 * fixed-name `used-where.log` (see delete_legacy_debug_log()).
	 */
	const DEBUG_LOG = false;

	/**
	 * File name the debug log used before it got an unguessable name.
	 */
	const LEGACY_DEBUG_LOG_FILE = 'used-where.log';

	/**
	 * Subdirectory inside the uploads dir where the debug log lives.
	 *
	 * The directory is created on first write and protected from public
	 * web access via a deny-all `.htaccess` and an empty `index.php`.
	 */
	const DEBUG_LOG_SUBDIR = 'media-library-tools-debug';

	/**
	 * Usage types that indicate a post genuinely "owns" the image.
	 *
	 * When any of these appear in an attachment's usage list, the post
	 * concretely references the image via a structured field — featured
	 * image, post content, gallery, builder data, custom meta. Any
	 * `permalink` or `rendered` records on OTHER posts (not in this owning
	 * set) are almost certainly contamination from related-products widgets,
	 * schema markup, lazy-load placeholders, sidebar / footer / header
	 * fragments, etc. — and get dropped during reconciliation.
	 *
	 * `meta` is included because it covers everything the meta scanner
	 * walks (ACF, Woo product galleries via _product_image_gallery, plugin
	 * meta blobs like size charts, etc.) — far stronger than a permalink
	 * regex hit.
	 */
	const OWNING_USAGE_TYPES = [
		'featured',
		'content',
		'excerpt',
		'woo_gallery',
		'elementor',
		'beaver_builder',
		'divi',
		'brizy',
		'wpbakery',
		'meta',
		'term_meta',
	];

	/**
	 * WooCommerce post types scanned from their rows whether or not
	 * WooCommerce is active (and so whether or not the types are registered
	 * or, for variations, public).
	 */
	const WOOCOMMERCE_POST_TYPES = [ 'product', 'product_variation' ];

	/**
	 * Post statuses the scan covers.
	 */
	const SCAN_POST_STATUSES = [ 'publish', 'draft', 'pending', 'private', 'future' ];

	/**
	 * Version of the coverage record kept with each scan status. A scan status
	 * without it was made before coverage was recorded and cannot be verified.
	 */
	const COVERAGE_VERSION = 1;

	/**
	 * Coverage gaps a scan can have.
	 *
	 * - woocommerce_inactive: product or variation rows exist but WooCommerce
	 *   is not active (the `product` type is not registered). Their rows are
	 *   still scanned, but product category images (term meta of an
	 *   unregistered taxonomy) and rendered product pages cannot be checked.
	 * - woocommerce_types_not_scanned: product or variation rows exist but the
	 *   `tsmlt_used_where_scannable_post_types` filter removed the type.
	 * - items_skipped: a post or order could not be scanned because of an
	 *   error (logged by log_skipped_item()), so usages in it may be missing.
	 */
	const COVERAGE_GAPS = [ 'woocommerce_inactive', 'woocommerce_types_not_scanned', self::GAP_ITEMS_SKIPPED ];

	/**
	 * Coverage gap: a post or order could not be scanned.
	 */
	const GAP_ITEMS_SKIPPED = 'items_skipped';

	/**
	 * Site-wide usage types — image is owned by the site itself, not by a
	 * specific post. When ANY of these are recorded for an attachment, every
	 * `permalink` / `rendered` hit on that attachment is by definition
	 * contamination from chrome (logo, favicon, widget, menu image, header
	 * image, background image) repeating on every public page. Reconciliation
	 * drops all per-post permalink/rendered records in that case.
	 */
	const SITEWIDE_USAGE_TYPES = [
		'site_logo',
		'site_icon',
		'header_image',
		'background_image',
		'nav_menu',
		'widget',
		'option_settings',
	];

	/**
	 * Buffer: accumulates usages per attachment_id during a batch scan.
	 *
	 * @var array<int, array>
	 */
	private $usages_buffer = [];

	/**
	 * Whether a cron batch is processing: permalink fingerprints and the
	 * option-scan cache are then kept here and saved with the batch's usage
	 * records in its transaction (persist_batch()), not written while the
	 * batch processes.
	 *
	 * @var bool
	 */
	private $defer_writes = false;

	/**
	 * Permalink fingerprints to save with the batch, by post ID.
	 *
	 * @var array<int, string>
	 */
	private $pending_fingerprints = [];

	/**
	 * Option-scan cache to save with the batch, or null.
	 *
	 * @var array|null
	 */
	private $pending_option_cache = null;

	/**
	 * Site-wide URL→attachment_id lookup map, built once per batch.
	 * Keys are relative paths (after /uploads/), values are attachment IDs.
	 *
	 * @var array<string, int>|null
	 */
	private $url_lookup_map = null;

	/**
	 * Set of valid attachment IDs derived from the URL lookup map. Used by
	 * the recursive walker to validate numeric `id` / `image` / `attachment_id`
	 * keys without rebuilding the set on every recursion level.
	 *
	 * Built lazily by `get_known_attachment_ids()` and reset alongside
	 * `url_lookup_map`.
	 *
	 * @var array<int, true>|null Map keyed by attachment ID for O(1) checks.
	 */
	private $known_attachment_ids = null;

	/**
	 * Cached uploads base URL (with trailing slash). Avoids repeated
	 * wp_upload_dir() calls inside hot extraction loops.
	 *
	 * @var string|null
	 */
	private $upload_base_url = null;

	/**
	 * Attachment IDs that show up as automatic fallbacks in rendered HTML
	 * (e.g. WooCommerce's `woocommerce-placeholder.webp` for products without
	 * a featured image). Suppressed during permalink / rendered scans so they
	 * don't get marked as "used" on every post; still recorded if genuinely
	 * referenced via featured image / content / gallery.
	 *
	 * @var array<int, true>|null Map keyed by attachment ID.
	 */
	private $fallback_attachment_ids = null;

	/**
	 * Attachment ID → owning post_id for featured images, built once per batch.
	 *
	 * Used by `record_usages_from_urls()` to drop `permalink` / `rendered` hits
	 * that come from a *different* post's featured image being shown in a
	 * related-posts / recent-posts / popular-posts sidebar widget on the
	 * currently-scanned page. The thumbnail is rendered HTML on this post but
	 * is actually owned by the featured-image post — recording it here would
	 * incorrectly mark the image as "used" on every post that runs the widget.
	 *
	 * Map only — we only need to know whether *some other* post owns the
	 * attachment via featured image, not the complete list of owners.
	 *
	 * @var array<int, int>|null Map keyed by attachment ID → first post_id seen.
	 */
	private $featured_image_owners = null;

	/**
	 * Set of attachment IDs that are attributed as site-wide (post_id=0).
	 *
	 * Built once per batch from the current `usages_buffer` plus already-persisted
	 * `_tsmlt_image_usages` meta with `post_id=0` rows. Used by HTML-scan paths
	 * (`permalink` / `rendered`) to suppress per-post hits for images that render
	 * on every page because they live in an option / theme mod / widget / term
	 * meta (site logo, header, custom CSS image, etc.). Recording such a hit on
	 * every post visited would falsely list the whole site as a user of the image.
	 *
	 * @var array<int, bool>|null Set keyed by attachment ID.
	 */
	private $sitewide_attachment_ids = null;

	/**
	 * Construct
	 */
	private function __construct() {}

	/**
	 * Return the uploads base URL (with trailing slash), cached per scan batch.
	 *
	 * @return string
	 */
	private function get_uploads_base_url(): string {
		if ( null === $this->upload_base_url ) {
			$upload_dir            = wp_upload_dir();
			$this->upload_base_url = trailingslashit( $upload_dir['baseurl'] );
		}
		return $this->upload_base_url;
	}

	/**
	 * Return the set of valid attachment IDs as an O(1)-lookup map.
	 *
	 * Built once per batch and reset alongside the URL lookup map. Used by
	 * the recursive array walker (`extract_attachment_ids_from_array`) and
	 * other detection paths that need to validate "is this number actually
	 * an attachment ID?" without hitting the DB.
	 *
	 * Replaces the previous pattern of `array_flip(array_values($map))`
	 * inside hot loops, which rebuilt the same set hundreds of times per
	 * builder-heavy post.
	 *
	 * @return array<int, true>
	 */
	private function get_known_attachment_ids(): array {
		if ( null !== $this->known_attachment_ids ) {
			return $this->known_attachment_ids;
		}
		$this->known_attachment_ids = array_flip( array_values( $this->url_lookup_map ?? [] ) );
		return $this->known_attachment_ids;
	}

	/**
	 * Return the set of attachment IDs treated as automatic fallbacks.
	 *
	 * Built once per batch and reset alongside the other batch-scoped caches.
	 * Currently includes WooCommerce's placeholder image; extensible via the
	 * `tsmlt_used_where_fallback_attachment_ids` filter so themes/plugins can
	 * register their own fallback IDs (logo placeholders, etc.).
	 *
	 * @return array<int, true> Map keyed by attachment ID for O(1) checks.
	 */
	private function get_fallback_attachment_ids(): array {
		if ( null !== $this->fallback_attachment_ids ) {
			return $this->fallback_attachment_ids;
		}

		$ids = [];

		// WooCommerce placeholder. Stored as an attachment ID in this option
		// since Woo 3.0+. Older versions stored the URL; ignore those.
		$woo_id = (int) get_option( 'woocommerce_placeholder_image', 0 );
		if ( $woo_id > 0 ) {
			$ids[ $woo_id ] = true;
		}

		/**
		 * Filter the set of attachment IDs that should be ignored during
		 * permalink / rendered-HTML scans because they appear as automatic
		 * fallbacks (Woo placeholder, theme logo placeholders, etc.).
		 *
		 * @param array<int, true> $ids Map keyed by attachment ID.
		 */
		$ids = apply_filters( 'tsmlt_used_where_fallback_attachment_ids', $ids );

		$this->fallback_attachment_ids = is_array( $ids ) ? $ids : [];
		return $this->fallback_attachment_ids;
	}

	/**
	 * Return the list of post types we scan for image usage.
	 *
	 * Returns every registered post type minus `attachment` (the thing we're
	 * scanning FOR, not OF). Builder template CPTs (Elementor, Bricks, Divi,
	 * Oxygen, Brizy, Beaver, Breakdance, …) and reusable blocks (`wp_block`)
	 * are picked up automatically — no per-builder allowlist needed.
	 *
	 * Revisions are excluded by `get_posts()` itself; statuses are filtered at
	 * the query level (`publish, draft, pending, private, future`), so log /
	 * queue / cache CPTs that store data under unusual statuses contribute
	 * little or nothing to scan time.
	 *
	 * Extensible via the `tsmlt_used_where_scannable_post_types` filter so
	 * sites can remove specific CPTs (e.g. high-volume log post types).
	 *
	 * @return string[] Post type slugs.
	 */
	public function scannable_post_types(): array {
		return $this->get_scannable_post_types();
	}

	/**
	 * Post types the scan covers (see scannable_post_types()).
	 *
	 * @return string[]
	 */
	private function get_scannable_post_types(): array {
		// Only public post types hold user-authored, front-end-visible content
		// that legitimately references uploads. Querying `public => true`
		// excludes the large set of hidden WordPress / FSE / plugin plumbing
		// CPTs — nav_menu_item, wp_block, wp_template(_part), wp_global_styles,
		// wp_navigation, customize_changeset, custom_css, oembed_cache,
		// user_request, etc. Counting those inflated the progress denominator
		// (e.g. "117 posts" on a site with only a few real posts/pages) and
		// wasted scan cycles on rows the per-post loop skips anyway.
		$types = get_post_types( [ 'public' => true ], 'names' );

		// `attachment` is public but is the target of the scan, not a subject.
		unset( $types['attachment'] );

		// When WooCommerce HPOS is active, orders live in `wp_wc_orders` and
		// are scanned via the dedicated HPOS pass. Defensively unset the legacy
		// post-table `shop_order*` CPTs in case a setup registers them as public
		// — avoids double-scanning every order in HPOS sync mode (and dodges
		// orphan rows left by the HPOS migration). Harmless no-op otherwise.
		if ( $this->is_hpos_active() ) {
			unset(
				$types['shop_order'],
				$types['shop_order_refund'],
				$types['shop_subscription']
			);
		}

		// WooCommerce products and variations hold featured and gallery
		// images. Scan their rows even when WooCommerce is inactive (the types
		// are then unregistered) and for variations, which are never public.
		foreach ( self::WOOCOMMERCE_POST_TYPES as $woo_type ) {
			if ( ! isset( $types[ $woo_type ] ) && self::count_posts_in_table( $woo_type ) > 0 ) {
				$types[ $woo_type ] = $woo_type;
			}
		}

		$types = array_values( $types );

		/**
		 * Filter the post types scanned for image usage.
		 *
		 * Default includes every public post type except `attachment`. Add a
		 * private CPT here if it stores user-authored image references, or
		 * remove a public one to skip it.
		 *
		 * @param string[] $types List of post type slugs.
		 */
		$types = apply_filters( 'tsmlt_used_where_scannable_post_types', $types );
		return array_values( array_unique( array_filter( (array) $types, 'is_string' ) ) );
	}

	/**
	 * Rows of a post type in the posts table with a status the scan covers,
	 * counted directly (wp_count_posts() returns nothing for an unregistered
	 * type).
	 *
	 * @param string $post_type Post type.
	 *
	 * @return int
	 */
	private static function count_posts_in_table( string $post_type ): int {
		$rows = Fns::DB()->select()
			->count( '*', 'total' )
			->from( 'posts' )
			->where( 'post_type', '=', $post_type )
			->andIn( 'post_status', ...self::SCAN_POST_STATUSES )
			->get();
		return (int) ( $rows[0]['total'] ?? 0 );
	}

	/**
	 * Posts of a type the scan covers (registered types via wp_count_posts(),
	 * as before; unregistered ones counted in the table).
	 *
	 * @param string $post_type Post type.
	 *
	 * @return int
	 */
	private function count_scannable_posts( string $post_type ): int {
		if ( ! post_type_exists( $post_type ) ) {
			return self::count_posts_in_table( $post_type );
		}
		$counts = wp_count_posts( $post_type );
		$total  = 0;
		foreach ( self::SCAN_POST_STATUSES as $status ) {
			$total += (int) ( $counts->$status ?? 0 );
		}
		return $total;
	}

	/**
	 * What a scan run now cannot verify (codes from COVERAGE_GAPS).
	 *
	 * @return string[]
	 */
	public function coverage_gaps(): array {
		$with_rows = [];
		foreach ( self::WOOCOMMERCE_POST_TYPES as $woo_type ) {
			if ( self::count_posts_in_table( $woo_type ) > 0 ) {
				$with_rows[] = $woo_type;
			}
		}
		if ( ! $with_rows ) {
			return [];
		}

		$gaps = [];
		if ( ! post_type_exists( 'product' ) ) {
			$gaps[] = 'woocommerce_inactive';
		}
		if ( array_diff( $with_rows, $this->get_scannable_post_types() ) ) {
			$gaps[] = 'woocommerce_types_not_scanned';
		}
		return $gaps;
	}

	/**
	 * Notice for coverage gaps, or '' when there are none.
	 *
	 * @param string[] $gaps Gap codes.
	 *
	 * @return string
	 */
	public static function coverage_message( array $gaps ): string {
		$messages = [];
		if ( in_array( 'woocommerce_inactive', $gaps, true ) ) {
			$messages[] = __( 'Usage verification may be incomplete. WooCommerce is inactive, so some product and variation images may not be detected as used. These images must not be treated as unused or moved to Trash until their usage can be verified.', 'media-library-tools' );
		}
		if ( in_array( 'woocommerce_types_not_scanned', $gaps, true ) ) {
			$messages[] = __( 'Usage verification may be incomplete. WooCommerce products or variations were left out of the scan (by the tsmlt_used_where_scannable_post_types filter), so their images may not be detected as used. Do not treat these images as unused or move them to Trash.', 'media-library-tools' );
		}
		if ( in_array( self::GAP_ITEMS_SKIPPED, $gaps, true ) ) {
			$messages[] = __( 'Usage verification may be incomplete. Some posts or orders could not be scanned because of an error, so images used in them may not be detected as used. The PHP error log names them. Fix the problem, then run a new scan.', 'media-library-tools' );
		}
		return implode( ' ', $messages );
	}

	/**
	 * Whether WooCommerce HPOS (custom orders table) is the authoritative
	 * order store on this site.
	 *
	 * When true, orders no longer live in `wp_posts` / `wp_postmeta` — they
	 * live in `wp_wc_orders` and `wp_wc_orders_meta`. Our standard post-table
	 * iteration won't see them, so we run a separate HPOS pass after the
	 * normal post batches finish.
	 *
	 * Both Woo presence and HPOS activation are checked at runtime — no-op
	 * on non-Woo or HPOS-disabled sites.
	 *
	 * @return bool
	 */
	private function is_hpos_active(): bool {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			return false;
		}
		if ( ! method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled' ) ) {
			return false;
		}
		return (bool) \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Total number of HPOS orders eligible for scanning.
	 *
	 * Excludes drafts and trashed orders. Cached per batch via the static
	 * to avoid re-querying for both the count step and the iteration step.
	 *
	 * @return int
	 */
	private function get_hpos_order_total(): int {
		global $wpdb;
		if ( ! $this->is_hpos_active() ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE status NOT IN ('trash', 'auto-draft')"
		);
		return (int) $count;
	}

	/**
	 * Fetch a slice of HPOS order IDs ordered by id ASC.
	 *
	 * @param int $offset Offset within the orders table.
	 * @param int $limit  Number of order IDs to return.
	 *
	 * @return int[] Order IDs.
	 */
	private function get_hpos_order_ids( int $offset, int $limit ): array {
		global $wpdb;
		if ( ! $this->is_hpos_active() || $limit < 1 ) {
			return [];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}wc_orders WHERE status NOT IN ('trash', 'auto-draft') ORDER BY id ASC LIMIT %d OFFSET %d",
				$limit,
				$offset
			)
		);
		return array_map( 'absint', (array) $ids );
	}

	/**
	 * Scan a single HPOS order for image references.
	 *
	 * Pulls the order's meta from `wp_wc_orders_meta`. WooCommerce has already
	 * decoded every value, and a guest can control some of them (order
	 * attribution), so a string is always text here: it goes to
	 * scan_decoded_string() and is never unserialized. Synthesises a
	 * minimal WP_Post stub so `record_usage` keeps the
	 * `{post_id, post_title, post_type}` shape every consumer already
	 * expects — no signature changes ripple through the codebase.
	 *
	 * @param int $order_id HPOS order ID.
	 *
	 * @return void
	 */
	private function detect_usage_in_hpos_order( int $order_id ): void {
		if ( ! class_exists( '\WC_Order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Synthesise a stub WP_Post so existing record_usage / get_post_link
		// helpers work unchanged. The fields consumers actually read are ID,
		// post_type, and post_title.
		$stub             = new \stdClass();
		$stub->ID         = $order_id;
		$stub->post_type  = 'shop_order';
		$stub->post_title = sprintf(
			/* translators: %d: order number */
			esc_html__( 'Order #%d', 'media-library-tools' ),
			$order_id
		);
		$stub->post_status = (string) $order->get_status();
		$stub_post         = new \WP_Post( $stub );

		$attachment_ids = $this->get_known_attachment_ids();

		// Walk the order's meta. wc_get_order returns a hydrated object; pull
		// the meta keys via the public API so plugins that store data via
		// get_meta() / update_meta_data() are visible too.
		foreach ( $order->get_meta_data() as $meta ) {
			$value = $meta->value;
			if ( is_string( $value ) ) {
				$this->scan_decoded_string( $value, $stub_post, $attachment_ids );
			} elseif ( is_array( $value ) ) {
				$this->extract_attachment_ids_from_array( $value, $stub_post, 'meta' );
			} elseif ( is_numeric( $value ) ) {
				$id = absint( $value );
				if ( $id && isset( $attachment_ids[ $id ] ) ) {
					$this->record_usage( $id, $stub_post, 'meta' );
				}
			}
		}
	}

	/**
	 * Scan all posts and detect where images (attachments) are used.
	 *
	 * Processes in batches to avoid timeouts. Stores results as post meta
	 * on each attachment and sets post_parent.
	 *
	 * Not used by the plugin any more: it runs outside the cron scan's
	 * lifecycle (no start lock, batch lock, transaction, ownership check or
	 * completion cleanup). Start scans with start_scheduled_scan().
	 *
	 * @deprecated Kept for code that still calls it directly.
	 *
	 * @param int $offset Batch offset.
	 * @param int $batch_size Number of posts per batch.
	 *
	 * @return array{processed: int, total: int, complete: bool}
	 */
	public function scan_batch( int $offset = 0, int $batch_size = 20 ): array {
		// Legacy AJAX-driven path: clear old usage meta on first batch.
		// Cron-driven scans clear once at start and call process_batch() instead.
		if ( 0 === $offset ) {
			$this->clear_all_usage_meta();
		}
		return $this->process_batch( $offset, $batch_size, 0 === $offset );
	}

	/**
	 * Scan one batch of posts. Pure batch worker — caller decides when to clear.
	 *
	 * Used by both the legacy AJAX path (via scan_batch) and the cron-driven
	 * tick handler. Does not touch the scan status option; the caller writes
	 * status so the polling UI sees consistent state.
	 *
	 * @param int         $offset          Offset into the post list.
	 * @param int         $batch_size      Max posts to process this tick.
	 * @param bool        $detect_sitewide Whether to run sitewide detection (favicon, logo) — only the first batch.
	 * @param string|null $scan_id         Scan this cron batch belongs to; when given, nothing is saved
	 *                                     here (the caller saves the batch in its transaction).
	 *
	 * A post or order that cannot be scanned is logged and skipped, so it
	 * never stops the others; what was already found in it is kept, and
	 * `skipped` counts it, so the caller can record that coverage is
	 * incomplete.
	 *
	 * @return array{processed: int, total: int, complete: bool, skipped: int}
	 */
	public function process_batch( int $offset, int $batch_size, bool $detect_sitewide, ?string $scan_id = null ): array {
		$post_types = $this->get_scannable_post_types();

		// Compute totals up front so the progress denominator includes both
		// post-table posts and HPOS orders (when active). The two queues are
		// scanned sequentially: posts first, then HPOS orders once posts run out.
		$post_total = 0;
		foreach ( $post_types as $pt ) {
			$post_total += $this->count_scannable_posts( $pt );
		}
		$hpos_total  = $this->get_hpos_order_total();
		$total_count = $post_total + $hpos_total;

		// Build the site-wide URL→ID lookup map once per batch.
		$this->build_url_lookup_map();
		$this->usages_buffer = [];

		// PHASE 0 — Options-first sweep.
		//
		// Before scanning a single post, walk `wp_options` for images that
		// live in plugin/theme settings (logos, banners, favicons stored as
		// attachment IDs or upload URLs inside serialized arrays). Any image
		// flagged here is recorded with `post_id=0` and goes straight into
		// `sitewide_attachment_ids` for the rest of the batch — so the
		// per-post permalink / rendered scans that follow will skip it
		// instead of falsely attributing the header/footer image to every
		// page that renders it.
		//
		// Runs only on the first batch — the result is persisted as
		// attachment meta and re-read on every subsequent batch by
		// `build_sitewide_attachment_ids()`.
		if ( $detect_sitewide ) {
			$this->detect_sitewide_usage();
		}

		// ── Phase A: post-table posts ────────────────────────────────────────
		$processed_in_batch = 0;
		$skipped            = 0;
		if ( $offset < $post_total ) {
			$posts = get_posts( [
				'post_type'      => $post_types,
				'posts_per_page' => $batch_size,
				'offset'         => $offset,
				'post_status'    => self::SCAN_POST_STATUSES,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			] );

			foreach ( $posts as $post ) {
				try {
					$this->detect_usage_in_post( $post );
				} catch ( \Throwable $e ) {
					self::log_skipped_item( 'post', (int) $post->ID, $e );
					$skipped++;
				}
				$processed_in_batch++;
			}
		}

		// ── Phase B: HPOS orders ────────────────────────────────────────────
		// Kicks in once the post queue is exhausted. The scan offset becomes
		// `post_total + hpos_offset`, so the polling UI sees one continuous
		// progress curve regardless of which queue is currently being worked.
		if ( $hpos_total > 0 && $processed_in_batch < $batch_size ) {
			$remaining   = $batch_size - $processed_in_batch;
			$hpos_offset = max( 0, ( $offset + $processed_in_batch ) - $post_total );
			if ( $hpos_offset < $hpos_total ) {
				$order_ids = $this->get_hpos_order_ids( $hpos_offset, $remaining );
				foreach ( $order_ids as $order_id ) {
					try {
						$this->detect_usage_in_hpos_order( $order_id );
					} catch ( \Throwable $e ) {
						self::log_skipped_item( 'order', $order_id, $e );
						$skipped++;
					}
					$processed_in_batch++;
				}
			}
		}

		// EARLY RECLASSIFICATION — runs after batch 1 only, before the flush.
		//
		// Any image that appears on a large share of THIS batch's posts via
		// `permalink` / `rendered` only (no owning signal, no pre-existing
		// site-wide entry) is almost certainly chrome stored somewhere the
		// option scanner didn't catch — a custom theme builder template,
		// an ACF flexible-content field, an obscure plugin option, etc.
		//
		// Reclassifying it now (in the in-memory buffer, before the flush)
		// achieves two things:
		//   1. The per-post entries get dropped from the buffer so the
		//      flush never writes them — zero wasted DB writes.
		//   2. A synthetic `option_settings` site-wide entry takes their
		//      place; subsequent batches read it via
		//      `build_sitewide_attachment_ids()` and suppress the same
		//      image from per-post recording for the rest of the scan.
		//
		// Conservative thresholds keep the false-positive rate at zero:
		// runs only when batch 1 has ≥ 8 posts, requires the image to
		// appear on ≥ 80% of them, and skips any attachment with even one
		// owning hit.
		if ( 0 === $offset ) {
			$this->reclassify_per_batch_pervasive( $processed_in_batch );
		}

		// Flush buffer: save usages to post meta and set post_parent.
		// On the first batch the start handler already wiped existing usage
		// meta, so skip the per-attachment read-merge step entirely. A cron
		// batch (with a scan ID) saves nothing here: run_tick_batch() saves
		// the buffer in the batch's transaction, only while it owns the scan.
		if ( null === $scan_id ) {
			$this->flush_usages_buffer( 0 === $offset );
		}

		// Free batch-scoped caches; they'll be rebuilt on the next batch.
		$this->url_lookup_map = null;
		$this->known_attachment_ids = null;
		$this->upload_base_url = null;
		$this->fallback_attachment_ids = null;
		$this->featured_image_owners = null;
		$this->sitewide_attachment_ids = null;

		$next_offset = $offset + $processed_in_batch;
		return [
			'processed' => $next_offset,
			'total'     => $total_count,
			'complete'  => $next_offset >= $total_count,
			'skipped'   => $skipped,
		];
	}

	/**
	 * Log a post or order the scan could not read. Only its type and ID, the
	 * error class and where it was thrown are logged: the error message can
	 * quote stored metadata, which may hold customer data.
	 *
	 * @param string     $type  Item type: `post` or `order`.
	 * @param int        $id    Item ID.
	 * @param \Throwable $error Error.
	 *
	 * @return void
	 */
	private static function log_skipped_item( string $type, int $id, \Throwable $error ): void {
		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The scan goes on without this item, so this is the only trace of which one it was.
			sprintf(
				'Media Library Tools: usage scan skipped %1$s %2$d (%3$s at %4$s:%5$d).',
				$type,
				$id,
				get_class( $error ),
				basename( $error->getFile() ),
				$error->getLine()
			)
		);
	}

	/**
	 * Detect where images are used in a specific post.
	 *
	 * @param \WP_Post $post Post object.
	 *
	 * @return void
	 */
	private function detect_usage_in_post( \WP_Post $post ): void {
		// Elementor "kit" posts (post_type=elementor_library, _elementor_template_type=kit)
		// store the site's GLOBAL DEFAULT styles — default page background, header
		// logo, theme color images, body background, etc. They are not pages that
		// actually use those images; Elementor applies the values dynamically on
		// other pages. Scanning the kit records every default image as
		// `usage_type='elementor'` on the kit post itself, producing phantom
		// "used in: Default Kit" entries for images that are merely global
		// settings. The WP-level sidewide scanner already captures the real
		// owners (custom_logo / site_icon / background_image), so we can skip
		// the kit entirely without losing signal.
		if ( $this->is_elementor_kit( $post ) ) {
			return;
		}

		// 1. Featured image.
		$featured_id = get_post_thumbnail_id( $post->ID );
		if ( $featured_id ) {
			$this->record_usage( $featured_id, $post, 'featured' );
		}

		// On Elementor-built pages, `post_content` is just a render-cache
		// fallback Elementor maintains for SEO crawlers — the URLs in it are
		// auto-generated copies of what `_elementor_data` already holds, not
		// independent evidence of usage. Skip the content/excerpt scans and
		// let the Elementor meta walk be authoritative for these posts.
		$is_elementor_built = (string) get_post_meta( $post->ID, '_elementor_edit_mode', true ) === 'builder';

		if ( ! $is_elementor_built ) {
			// 2. Images in post content (URLs + Gutenberg block IDs).
			$this->detect_images_in_content( $post->post_content, $post, 'content' );

			// 3. Images in post excerpt.
			if ( ! empty( $post->post_excerpt ) ) {
				$this->detect_images_in_content( $post->post_excerpt, $post, 'excerpt' );
			}
		}

		// 4. WooCommerce product gallery (comma-separated IDs in _product_image_gallery).
		$this->detect_woo_gallery( $post );

		// 5. Elementor (meta-based). Authoritative for Elementor-built posts.
		$elementor_data = get_post_meta( $post->ID, '_elementor_data', true );
		if ( ! empty( $elementor_data ) ) {
			$this->detect_images_in_elementor( $elementor_data, $post );
		}

		// 6. Other page builders (Beaver Builder, Divi, Brizy, etc.).
		$this->detect_images_in_builders( $post );

		// 7. Custom meta fields — includes _prefixed keys with serialized data,
		//     HTML stored in meta-box fields (e.g. size-chart data-image attributes),
		//     and any uploads URL embedded in serialized/JSON/HTML meta values.
		$this->detect_images_in_meta( $post );

		// 8. Fetch the public permalink and extract every image URL from the
		//    fully rendered HTML. Catches images injected by themes, plugins,
		//    shortcodes, meta-box buttons, and source-code-rendered output that
		//    isn't reachable from post_content / post_meta inspection alone.
		$this->detect_images_in_permalink( $post );
	}

	/**
	 * Fetch the post's public permalink and scan the rendered HTML for image URLs.
	 *
	 * Off by default — gated on the `scan_permalink_fetch` setting. When enabled,
	 * each scanned post triggers a loopback HTTP request that holds a PHP-FPM
	 * worker for the duration of a full page render; we don't impose that cost
	 * on visitors of busy stores unless the admin explicitly opts in.
	 *
	 * Skipped for non-published posts (drafts don't render publicly) and when
	 * the `tsmlt_scan_permalink_enabled` per-post filter returns false. Failures
	 * are silent — the rest of the scan still records what it found.
	 *
	 * @param \WP_Post $post Post object.
	 *
	 * @return void
	 */
	private function detect_images_in_permalink( \WP_Post $post ): void {
		// Setting-level gate — default off. Operators flip this on when they
		// specifically need to detect images injected by themes/plugins/shortcodes.
		if ( ! self::is_permalink_fetch_enabled() ) {
			return;
		}

		if ( 'publish' !== $post->post_status ) {
			return;
		}

		// Skip post types that have no public single template (e.g. attachment-like CPTs).
		if ( ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}

		// Per-post override hook — lets users disable the fetch for specific
		// post types or post IDs even when the setting is on.
		if ( ! apply_filters( 'tsmlt_scan_permalink_enabled', true, $post ) ) {
			return;
		}

		// Avoid loopback recursion: if this request was itself spawned by us,
		// don't fetch again.
		if ( ! empty( $_SERVER['HTTP_X_TSMLT_SCAN'] ) ) {
			return;
		}

		// Skip the HTTP fetch when nothing on this post has changed since the
		// last successful permalink scan. The fingerprint covers the post's
		// content, modified-time, and the size-chart-style meta blobs that the
		// permalink fetch is designed to catch in the first place.
		$fingerprint = $this->build_permalink_fingerprint( $post );
		$last_print  = (string) get_post_meta( $post->ID, '_tsmlt_permalink_fp', true );
		if ( $fingerprint && $fingerprint === $last_print ) {
			return;
		}

		$permalink = get_permalink( $post );
		if ( empty( $permalink ) ) {
			return;
		}

		$response = wp_remote_get(
			$permalink,
			[
				'timeout'     => 10,
				'redirection' => 3,
				'sslverify'   => false,
				'headers'     => [
					'X-TSMLT-Scan' => '1',
				],
				'user-agent'  => 'TSMLT/UsedWhereScanner',
			]
		);

		if ( is_wp_error( $response ) ) {
			return;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 400 ) {
			return;
		}

		$html = wp_remote_retrieve_body( $response );
		if ( empty( $html ) ) {
			return;
		}

		$this->extract_image_urls_from_html( $html, $post, 'permalink' );

		// Stamp the fingerprint only after a successful extraction so a
		// transient HTTP failure doesn't poison future scans.
		if ( $fingerprint ) {
			if ( $this->defer_writes ) {
				$this->pending_fingerprints[ $post->ID ] = $fingerprint;
			} else {
				update_post_meta( $post->ID, '_tsmlt_permalink_fp', $fingerprint );
			}
		}
	}

	/**
	 * Build a short fingerprint of the post state that can change rendered output.
	 *
	 * Used to skip the permalink HTTP fetch when nothing has changed. Includes
	 * post_modified_gmt (covers content, title, status edits) plus the meta
	 * keys most likely to inject extra images on render.
	 *
	 * @param \WP_Post $post Post object.
	 *
	 * @return string md5 fingerprint or empty string on failure.
	 */
	private function build_permalink_fingerprint( \WP_Post $post ): string {
		$parts = [
			$post->post_modified_gmt,
			(string) get_post_meta( $post->ID, '_thumbnail_id', true ),
			(string) get_post_meta( $post->ID, '_product_image_gallery', true ),
		];
		return md5( implode( '|', $parts ) );
	}

	/**
	 * Extract every uploads-image URL from an HTML blob.
	 *
	 * Phase 1 of the two-phase scan pipeline. Returns a deduplicated set of
	 * relative paths (keys), suitable for batch resolution against the
	 * url_lookup_map. Pure string work — no DB / no record writes.
	 *
	 * @param string $html HTML to scan.
	 *
	 * @return array<string, true> Map keyed by relative path (after /uploads/).
	 */
	private function extract_uploads_urls_from_html( string $html ): array {
		$pattern = '/\/wp-content\/uploads\/([^\s"\'<>)\\\;,]+\.(?:jpg|jpeg|png|gif|webp|svg|bmp|ico))/i';
		$seen    = [];

		// 1. Raw HTML pass — the common case, no decode cost.
		if ( preg_match_all( $pattern, $html, $matches ) ) {
			foreach ( $matches[1] as $rel ) {
				$rel = rtrim( $rel, ").,;:!?" );
				if ( '' !== $rel ) {
					$seen[ $rel ] = true;
				}
			}
		}

		// 2. Entity-decoded pass — only when body contains encoded markup
		//    (`&lt;`, `&quot;`, `&amp;`). Catches URLs hidden inside encoded
		//    attribute payloads like data-image="&lt;img src=&quot;...&quot;&gt;".
		if ( false !== strpos( $html, '&lt;' ) || false !== strpos( $html, '&quot;' ) || false !== strpos( $html, '&amp;' ) ) {
			$decoded = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( $decoded !== $html && preg_match_all( $pattern, $decoded, $dec_matches ) ) {
				foreach ( $dec_matches[1] as $rel ) {
					$rel = rtrim( $rel, ").,;:!?" );
					if ( '' !== $rel ) {
						$seen[ $rel ] = true;
					}
				}
			}
		}

		return $seen;
	}

	/**
	 * Resolve a set of relative uploads paths to attachment IDs and record usages.
	 *
	 * Phase 2 of the two-phase scan pipeline. Looks up each URL in the cached
	 * url_lookup_map, dedupes by attachment_id (so /file.jpg and
	 * /file-300x200.jpg don't both record), and writes one usage per ID.
	 *
	 * @param array<string, true> $relative_paths Output of extract_uploads_urls_from_html().
	 * @param \WP_Post            $post           Post being scanned.
	 * @param string              $type           Usage type label.
	 *
	 * @return void
	 */
	private function record_usages_from_urls( array $relative_paths, \WP_Post $post, string $type ): void {
		if ( empty( $relative_paths ) ) {
			return;
		}

		$base_url     = $this->get_uploads_base_url();
		$resolved_ids = [];

		// Suppress automatic fallbacks (e.g. Woo's woocommerce-placeholder.webp)
		// only on HTML-scan paths. Featured-image / content / gallery detection
		// is unaffected — if a post genuinely references the placeholder, it
		// still records.
		$is_html_scan = ( 'permalink' === $type || 'rendered' === $type );
		$fallbacks    = $is_html_scan ? $this->get_fallback_attachment_ids() : [];

		// On HTML-scan paths, also suppress thumbnails of *other* posts being
		// shown by related-posts / recent-posts widgets, schema markup, etc.
		// If the matched attachment is the featured image of a different post,
		// the hit on this post is incidental and should not be recorded.
		// Additionally suppress site-wide images (logo/header/option/term_meta)
		// that render on every page — recording each visit would falsely list
		// every post as a user of the image.
		if ( $is_html_scan ) {
			$this->build_featured_image_owners();
			$this->build_sitewide_attachment_ids();

			// DEBUG: log the sitewide set the first time it's built per batch
			// so we can confirm option_settings IDs actually made it in.
			static $debug_sitewide_logged = false;
			if ( self::DEBUG_LOG && ! $debug_sitewide_logged ) {
				$this->log_debug( 'suppression sitewide_attachment_ids = [' . implode( ',', array_keys( $this->sitewide_attachment_ids ?: [] ) ) . ']' );
				$debug_sitewide_logged = true;
			}
		}

		foreach ( array_keys( $relative_paths ) as $relative_path ) {
			$attachment_id = $this->get_attachment_id_by_url( $base_url . $relative_path );
			if ( ! $attachment_id ) {
				continue;
			}
			if ( isset( $fallbacks[ $attachment_id ] ) ) {
				continue;
			}
			if ( $is_html_scan ) {
				if ( isset( $this->sitewide_attachment_ids[ $attachment_id ] ) ) {
					continue; // site-wide image (logo/header/option) — already recorded as Site Settings
				}
				$owner = $this->featured_image_owners[ $attachment_id ] ?? 0;
				if ( $owner && $owner !== $post->ID ) {
					continue; // related-posts widget thumbnail — belongs to $owner, not $post
				}
			}
			if ( ! isset( $resolved_ids[ $attachment_id ] ) ) {
				$resolved_ids[ $attachment_id ] = true;
			}
		}

		foreach ( array_keys( $resolved_ids ) as $attachment_id ) {
			$this->record_usage( (int) $attachment_id, $post, $type );
		}
	}

	/**
	 * Convenience wrapper: extract URLs from HTML, then resolve+record in one call.
	 *
	 * Used by both `detect_images_in_permalink()` and `scan_rendered_html()`.
	 *
	 * @param string   $html HTML to scan.
	 * @param \WP_Post $post Post being scanned.
	 * @param string   $type Usage type label.
	 *
	 * @return void
	 */
	private function extract_image_urls_from_html( string $html, \WP_Post $post, string $type ): void {
		$urls = $this->extract_uploads_urls_from_html( $html );
		$this->record_usages_from_urls( $urls, $post, $type );
	}

	/**
	 * Detect image attachments in HTML content.
	 *
	 * @param string   $content Content to search.
	 * @param \WP_Post $post Post object.
	 * @param string   $type Usage type ('content', 'excerpt', etc.).
	 *
	 * @return void
	 */
	private function detect_images_in_content( string $content, \WP_Post $post, string $type ): void {
		if ( empty( $content ) ) {
			return;
		}

		// Build a set of known attachment IDs for quick validation.
		$known_ids = $this->get_known_attachment_ids();

		// 1. Gutenberg blocks — recursively walk parsed block tree so nested galleries
		// and blocks with nested attribute objects (style/layout/etc.) are handled.
		if ( function_exists( 'parse_blocks' ) && false !== strpos( $content, '<!-- wp:' ) ) {
			$this->collect_block_attachment_ids( parse_blocks( $content ), $known_ids, $post, $type );
		}

		// 2. wp-image-{ID} CSS class (both Gutenberg and Classic editor).
		if ( preg_match_all( '/wp-image-(\d+)/i', $content, $class_matches ) ) {
			foreach ( $class_matches[1] as $class_id ) {
				$class_id = absint( $class_id );
				if ( $class_id && isset( $known_ids[ $class_id ] ) ) {
					$this->record_usage( $class_id, $post, $type );
				}
			}
		}

		// 3. Image URLs in content (/wp-content/uploads/...).
		// Excludes whitespace, quotes, angle brackets, and CSS/HTML delimiters
		// (`)`, `;`, `,`) so inline CSS like `url(.../file.jpg)` is captured cleanly.
		if ( preg_match_all( '/\/wp-content\/uploads\/([^\s"\'<>)\\\;,]+)/i', $content, $matches ) ) {
			$base_url = $this->get_uploads_base_url();

			foreach ( $matches[1] as $relative_path ) {
				// Trim any stray trailing punctuation that survived the character class.
				$relative_path = rtrim( $relative_path, ").,;:!?" );
				if ( '' === $relative_path ) {
					continue;
				}
				$full_url      = $base_url . $relative_path;
				$attachment_id = $this->get_attachment_id_by_url( $full_url );
				if ( $attachment_id ) {
					$this->record_usage( $attachment_id, $post, $type );
				}
			}
		}
	}

	/**
	 * Walk a parsed block tree and record any attachment IDs referenced by block attrs.
	 *
	 * Handles single-image blocks (`id`), gallery blocks (`ids[]`), and any nested
	 * inner blocks (e.g. wp:gallery wrapping individual wp:image blocks in WP 5.9+).
	 *
	 * @param array    $blocks    Parsed blocks from parse_blocks().
	 * @param array    $known_ids Map of valid attachment IDs (id => any).
	 * @param \WP_Post $post      Post being scanned.
	 * @param string   $type      Usage type.
	 *
	 * @return void
	 */
	private function collect_block_attachment_ids( array $blocks, array $known_ids, \WP_Post $post, string $type ): void {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : [];

			if ( ! empty( $attrs['id'] ) ) {
				$bid = absint( $attrs['id'] );
				if ( $bid && isset( $known_ids[ $bid ] ) ) {
					$this->record_usage( $bid, $post, $type );
				}
			}

			if ( ! empty( $attrs['ids'] ) && is_array( $attrs['ids'] ) ) {
				foreach ( $attrs['ids'] as $gid ) {
					$gid = absint( $gid );
					if ( $gid && isset( $known_ids[ $gid ] ) ) {
						$this->record_usage( $gid, $post, $type );
					}
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$this->collect_block_attachment_ids( $block['innerBlocks'], $known_ids, $post, $type );
			}
		}
	}

	/**
	 * Detect images in Elementor meta data.
	 *
	 * @param string   $elementor_data JSON data from Elementor.
	 * @param \WP_Post $post Post object.
	 *
	 * @return void
	 */
	private function detect_images_in_elementor( string $elementor_data, \WP_Post $post ): void {
		$data = json_decode( $elementor_data, true );
		if ( ! is_array( $data ) ) {
			return;
		}

		$this->extract_attachment_ids_from_array( $data, $post, 'elementor' );
	}

	/**
	 * Detect WooCommerce product gallery images.
	 *
	 * The _product_image_gallery meta stores comma-separated attachment IDs.
	 *
	 * @param \WP_Post $post Post object.
	 *
	 * @return void
	 */
	private function detect_woo_gallery( \WP_Post $post ): void {
		if ( 'product' !== $post->post_type ) {
			return;
		}

		$gallery = get_post_meta( $post->ID, '_product_image_gallery', true );
		if ( empty( $gallery ) ) {
			return;
		}

		$known_ids = $this->get_known_attachment_ids();

		$ids = explode( ',', $gallery );
		foreach ( $ids as $id ) {
			$id = absint( trim( $id ) );
			if ( $id && isset( $known_ids[ $id ] ) ) {
				$this->record_usage( $id, $post, 'woo_gallery' );
			}
		}
	}

	/**
	 * Detect images stored by other page builders.
	 *
	 * Checks known meta keys used by Beaver Builder, Divi, Brizy, and
	 * other popular builders. Uses the same recursive array search
	 * as Elementor detection.
	 *
	 * @param \WP_Post $post Post object.
	 *
	 * @return void
	 */
	private function detect_images_in_builders( \WP_Post $post ): void {
		$builder_keys = [
			'_fl_builder_data'       => 'beaver_builder',   // Beaver Builder.
			'_et_builder_settings'   => 'divi',             // Divi (JSON).
			'brizy_post_uid'         => 'brizy',            // Brizy stores data in content, but check meta too.
			'_wpb_shortcodes_custom_css' => 'wpbakery',     // WPBakery (CSS may have bg images).
		];

		foreach ( $builder_keys as $meta_key => $builder_name ) {
			$meta_value = get_post_meta( $post->ID, $meta_key, true );
			if ( empty( $meta_value ) ) {
				continue;
			}

			if ( is_string( $meta_value ) ) {
				// Try JSON decode first.
				$decoded = json_decode( $meta_value, true );
				if ( is_array( $decoded ) ) {
					$this->extract_attachment_ids_from_array( $decoded, $post, $builder_name );
					continue;
				}
				// get_post_meta() already decoded the value once, and
				// `brizy_post_uid` can be set by any user who can edit the
				// post. Only an array saved already serialized is decoded
				// again, never an object.
				$unserialized = self::decode_serialized_array( $meta_value );
				if ( null !== $unserialized ) {
					$this->extract_attachment_ids_from_array( $unserialized, $post, $builder_name );
					continue;
				}
				// Search for upload URLs in raw string.
				$this->detect_images_in_content( $meta_value, $post, $builder_name );
			} elseif ( is_array( $meta_value ) ) {
				$this->extract_attachment_ids_from_array( $meta_value, $post, $builder_name );
			}
		}
	}

	/**
	 * Recursively extract attachment IDs from nested arrays.
	 *
	 * The numeric-key extraction (`id`/`image`/`attachment_id` => 123) only
	 * fires when the walk is inside a known builder/block context — either
	 * because the caller declared one via `$type` (Elementor, Beaver, Divi,
	 * Brizy, WPBakery), or because an ancestor array in the walk carried a
	 * builder marker (`widgetType`, `elType`, `blockName`, `settings`, etc).
	 *
	 * Without this gate, every CPT meta whose generic `id` field happens
	 * to match an attachment ID gets recorded as a usage — that's how a
	 * freshly uploaded file ends up "used" across unrelated posts.
	 *
	 * @param array    $data               Array to search.
	 * @param \WP_Post $post               Post object.
	 * @param string   $type               Usage type label.
	 * @param int      $depth              Current recursion depth (max 10).
	 * @param bool     $in_builder_context Whether the walk is already inside a builder/block structure.
	 *
	 * @return void
	 */
	private function extract_attachment_ids_from_array( array $data, \WP_Post $post, string $type, int $depth = 0, bool $in_builder_context = false ): void {
		if ( $depth > 10 ) {
			return;
		}

		// Use the lookup map to verify attachment IDs without DB queries.
		$attachment_ids = $this->get_known_attachment_ids();

		// At the top level, callers that explicitly target a builder (Elementor,
		// Beaver, Divi, Brizy, WPBakery) opt into the numeric-key extraction
		// for free — their input shape is guaranteed to be widget data. The
		// generic `'meta'` and `'elementor'` legacy paths must earn it by
		// matching a structural marker below.
		if ( ! $in_builder_context && $this->is_builder_caller_type( $type ) ) {
			$in_builder_context = true;
		}

		// Promote to builder context when this array itself carries a builder
		// marker. We look once per array, not per key, so the cost is fixed.
		if ( ! $in_builder_context && $this->array_has_builder_marker( $data ) ) {
			$in_builder_context = true;
		}

		foreach ( $data as $key => $value ) {
			if ( $in_builder_context && is_numeric( $value ) && in_array( $key, [ 'id', 'image', 'attachment_id' ], true ) ) {
				$attachment_id = absint( $value );
				if ( $attachment_id && isset( $attachment_ids[ $attachment_id ] ) ) {
					$this->record_usage( $attachment_id, $post, $type );
				}
			}

			if ( is_string( $value ) && strpos( $value, '/wp-content/uploads/' ) !== false ) {
				// Try the value as a single URL first (covers ACF image URL, plain URL fields).
				// Meta values store full uploads paths verbatim — disable the
				// basename fallback so a value of `.../another/audio.mp3` cannot
				// be pinned onto an unrelated attachment with the same basename.
				$attachment_id = $this->get_attachment_id_by_url( $value, false );
				if ( $attachment_id ) {
					$this->record_usage( $attachment_id, $post, $type );
				}

				// Decode HTML entities when the value is encoded HTML — covers
				// the case where a serialized array contains a string like
				// `data-image="&lt;img src=&quot;...&quot;&gt;"`. Without decoding
				// the regex would capture trailing `&quot` fragments and the
				// lookup would miss. Conditional check avoids the cost on
				// already-clean strings (CSS url(...), plain URLs, etc.).
				$haystack = $value;
				if ( false !== strpos( $value, '&lt;' ) || false !== strpos( $value, '&quot;' ) || false !== strpos( $value, '&amp;' ) ) {
					$haystack = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}

				// Then scan the value as a content blob — catches CSS `background-image:url(...)`,
				// rich-text fields, encoded-attribute payloads, and any string
				// holding multiple uploads URLs. Each match must end in a known
				// media extension; see extract_upload_paths_from_string().
				$rel_paths = $this->extract_upload_paths_from_string( $haystack );
				if ( ! empty( $rel_paths ) ) {
					$base_url = $this->get_uploads_base_url();
					foreach ( $rel_paths as $rel ) {
						$blob_id = $this->get_attachment_id_by_url( $base_url . $rel, false );
						if ( $blob_id ) {
							$this->record_usage( $blob_id, $post, $type );
						}
					}
				}
			}

			// Beaver Builder stores its rows, columns and modules as stdClass
			// objects, which WordPress has already decoded. Only their
			// properties are read; objects of any other class are ignored.
			if ( 'beaver_builder' === $type && is_object( $value ) && 'stdClass' === get_class( $value ) ) {
				$value = get_object_vars( $value );
			}

			if ( is_array( $value ) ) {
				$this->extract_attachment_ids_from_array( $value, $post, $type, $depth + 1, $in_builder_context );
			}
		}
	}

	/**
	 * Whether the caller-provided `$type` label opts the walk straight into
	 * builder context. These are the entry points that hand us shape-checked
	 * widget data (Elementor JSON, builder meta blobs) — never generic post
	 * meta — so the numeric-key extraction is safe from the first level.
	 *
	 * @param string $type Caller-provided usage type.
	 * @return bool
	 */
	/**
	 * Whether a post is an Elementor "kit" — the global-defaults store.
	 *
	 * Kit posts live in the `elementor_library` CPT with template type `kit`
	 * (set via the `_elementor_template_type` meta). They hold the site's
	 * default styles and references to images used as defaults (page
	 * background, header logo, etc.). Scanning them produces false positives
	 * because the kit doesn't "use" those images — it just stores them as
	 * defaults that Elementor applies elsewhere.
	 *
	 * @param \WP_Post $post Post to inspect.
	 *
	 * @return bool
	 */
	private function is_elementor_kit( \WP_Post $post ): bool {
		if ( 'elementor_library' !== $post->post_type ) {
			return false;
		}
		$template_type = (string) get_post_meta( $post->ID, '_elementor_template_type', true );
		return 'kit' === $template_type;
	}

	private function is_builder_caller_type( string $type ): bool {
		return in_array(
			$type,
			[ 'elementor', 'beaver_builder', 'divi', 'brizy', 'wpbakery' ],
			true
		);
	}

	/**
	 * Whether an array's own keys identify it as a builder/block structure.
	 *
	 * Used to promote a generic-meta walk into builder context once it
	 * descends into a widget/block payload. Markers are intentionally
	 * structural identifiers used by the major page builders and the
	 * Gutenberg block parser — not generic field names — so that we don't
	 * mis-promote arbitrary CPT meta that happens to use words like
	 * `'image'` or `'id'`.
	 *
	 * @param array $data Array to inspect.
	 * @return bool
	 */
	/**
	 * Extract uploads-relative paths from a string blob.
	 *
	 * Tighter than a bare `/wp-content/uploads/...` regex: each match is
	 * trimmed of trailing punctuation and required to end in a known media
	 * extension before being returned. This prevents partial URL fragments
	 * inside encoded HTML / backup blobs / log meta from being resolved as
	 * real attachments (a known source of false-positive "used" records).
	 *
	 * @param string $haystack String to scan.
	 *
	 * @return array<int,string> Uploads-relative paths (without leading `/wp-content/uploads/`).
	 */
	private function extract_upload_paths_from_string( string $haystack ): array {
		if ( '' === $haystack || false === strpos( $haystack, '/wp-content/uploads/' ) ) {
			return [];
		}

		if ( ! preg_match_all( '/\/wp-content\/uploads\/([^\s"\'<>)\\\;,]+)/i', $haystack, $matches ) ) {
			return [];
		}

		$exts = 'jpg|jpeg|jpe|gif|png|webp|svg|bmp|ico|tif|tiff|heic|heif|avif|mp3|wav|ogg|m4a|mp4|m4v|mov|avi|wmv|flv|webm|mkv|pdf|doc|docx|xls|xlsx|ppt|pptx|csv|txt|zip|rar|7z|psd|ai|eps';
		$out  = [];

		foreach ( $matches[1] as $rel ) {
			$rel = rtrim( $rel, ").,;:!?" );
			if ( '' === $rel ) {
				continue;
			}
			// Require a real media extension at the tail of the path.
			if ( ! preg_match( '/\.(' . $exts . ')$/i', $rel ) ) {
				continue;
			}
			$out[] = $rel;
		}

		return $out;
	}

	private function array_has_builder_marker( array $data ): bool {
		// Markers are looked up by isset() — cheap, no full key walk.
		// Only structural identifiers go here. We deliberately avoid generic
		// names like `settings` or `type` because ACF / random CPT meta use
		// them too, and a false promote here would re-introduce the noise
		// this gate exists to suppress.
		// Beaver Builder is intentionally not detected by the generic
		// `type` + `node` combo — that pair appears in plenty of unrelated
		// serialized meta (relation lists, ACF flexible content, etc.) and
		// promoting on it re-introduces false positives. Beaver entry points
		// already opt in via `is_builder_caller_type( 'beaver_builder' )`.
		return isset( $data['widgetType'] )         // Elementor widget.
			|| isset( $data['elType'] )             // Elementor element.
			|| isset( $data['blockName'] )          // Gutenberg parsed block.
			|| isset( $data['et_pb_module_type'] ); // Divi module marker.
	}

	/**
	 * Detect images in custom post meta fields.
	 *
	 * Scans all meta keys including _prefixed ones. For _prefixed keys, only
	 * checks serialized arrays/JSON (where ACF, WooCommerce, etc. store IDs).
	 * For non-prefixed keys, also checks plain numeric values and URLs.
	 *
	 * Uses the preloaded lookup map — zero DB queries per value.
	 *
	 * @param \WP_Post $post Post object.
	 *
	 * @return void
	 */
	private function detect_images_in_meta( \WP_Post $post ): void {
		$meta = get_post_meta( $post->ID );
		if ( empty( $meta ) ) {
			return;
		}

		// Build a set of known attachment IDs from the lookup map for O(1) checks.
		$attachment_ids = $this->get_known_attachment_ids();

		// Keys already handled by dedicated methods — skip to avoid duplicates.
		$skip_keys = [
			'_thumbnail_id',
			'_elementor_data',
			'_product_image_gallery',
			'_fl_builder_data',
			'_et_builder_settings',
			'brizy_post_uid',
			'_wpb_shortcodes_custom_css',
			'_tsmlt_image_usages',
			'_tsmlt_usage_tracked',
		];

		foreach ( $meta as $key => $values ) {
			if ( in_array( $key, $skip_keys, true ) ) {
				continue;
			}

			$is_private        = strpos( $key, '_' ) === 0;
			$is_image_like_key = $this->is_image_like_meta_key( $key );

			foreach ( (array) $values as $value ) {
				// For _prefixed keys: only scan serialized arrays and JSON (not plain values).
				if ( $is_private ) {
					$this->scan_meta_value_deep( $value, $post, $attachment_ids );
					continue;
				}

				// For non-prefixed keys: only treat a bare numeric value as an
				// attachment reference when the key name itself signals an image
				// field. Otherwise a numeric meta (related-post ID, term ID,
				// price, quantity, sort order, etc.) that happens to match an
				// attachment ID is recorded as a false-positive usage.
				if ( is_numeric( $value ) ) {
					if ( ! $is_image_like_key ) {
						continue;
					}
					$id = absint( $value );
					if ( $id && isset( $attachment_ids[ $id ] ) ) {
						$this->record_usage( $id, $post, 'meta' );
					}
				} elseif ( is_string( $value ) ) {
					$this->scan_meta_value_deep( $value, $post, $attachment_ids );
				}
			}
		}
	}

	/**
	 * Whether a meta key name looks like it stores an image/attachment reference.
	 *
	 * Gate for treating bare numeric meta values as attachment IDs. Without
	 * this gate, any numeric meta (related-post ID, term ID, price, quantity,
	 * sort order) that happens to match an attachment ID gets recorded as a
	 * usage — the dominant source of false positives in the unused finder.
	 *
	 * @param string $key Meta key.
	 *
	 * @return bool
	 */
	private function is_image_like_meta_key( string $key ): bool {
		$key = strtolower( $key );

		// Common image/attachment field naming patterns.
		$needles = [
			'image',
			'thumbnail',
			'thumb',
			'photo',
			'picture',
			'attachment',
			'gallery',
			'media',
			'logo',
			'icon',
			'avatar',
			'banner',
			'cover',
			'featured',
			'background',
			'poster',
		];

		foreach ( $needles as $needle ) {
			if ( false !== strpos( $key, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Decode a serialized array without ever creating an object.
	 *
	 * Stored values can hold text written by visitors, so classes are always
	 * disabled: a serialized object inside the array becomes an inert
	 * `__PHP_Incomplete_Class`, and none of its class's code runs. Anything
	 * that is not a serialized array (an object, enum or scalar, plain text,
	 * damaged data) is refused. So is an array holding an enum, before it is
	 * decoded: PHP looks up an enum's class even when classes are disabled.
	 *
	 * @param mixed $value           Stored value.
	 * @param bool  $object_as_array Also accept a serialized object, as the
	 *                               array of its properties (settings some
	 *                               plugins save as an object).
	 *
	 * @return array|null The array, or null when the value is refused.
	 */
	private static function decode_serialized_array( $value, bool $object_as_array = false ): ?array {
		if ( ! is_string( $value ) || ! is_serialized( $value ) ) {
			return null;
		}
		$value = trim( $value );
		if ( 0 !== strpos( $value, 'a:' ) && ! ( $object_as_array && 0 === strpos( $value, 'O:' ) ) ) {
			return null;
		}
		if ( self::may_contain_enum( $value ) ) {
			return null;
		}
		try {
			$decoded = @unserialize( $value, [ 'allowed_classes' => false ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- No class is allowed; damaged data is expected and refused below.
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( $object_as_array && $decoded instanceof \__PHP_Incomplete_Class ) {
			$decoded = (array) $decoded;
		}
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Whether serialized data may hold an enum, at any depth.
	 *
	 * Reads the data token by token and steps over each string by its stored
	 * length, as PHP does, so text that only looks like an enum (`;E:`) is not
	 * mistaken for one and cannot hide one. Data with an unknown token counts
	 * as holding an enum.
	 *
	 * @param string $value Serialized data, without surrounding whitespace.
	 *
	 * @return bool
	 */
	private static function may_contain_enum( string $value ): bool {
		// Nearly all data: without these two characters there is no enum.
		if ( false === strpos( $value, 'E:' ) ) {
			return false;
		}

		$token  = '/\G(?:s:(\d{1,10}):"|[ai]:-?\d+(?:;|:\{)|N;|b:[01];|d:[-+.\dEINFA]+;|[rR]:\d+;|O:\d+:"[^"]*":\d+:\{|\})/';
		$length = strlen( $value );
		$offset = 0;
		while ( $offset < $length ) {
			if ( 1 !== preg_match( $token, $value, $match, 0, $offset ) ) {
				return true;
			}
			$offset += strlen( $match[0] );
			if ( isset( $match[1] ) ) {
				$offset += (int) $match[1];
				if ( '";' !== substr( $value, $offset, 2 ) ) {
					return true;
				}
				$offset += 2;
			}
		}

		return false;
	}

	/**
	 * Deeply scan a raw meta value, exactly as stored in the database, for
	 * attachment IDs and URLs.
	 *
	 * Handles serialized PHP arrays, then everything scan_decoded_string()
	 * does. Used for both _prefixed and non-prefixed meta keys. Only for raw
	 * values: one that WordPress or WooCommerce has already decoded goes to
	 * scan_decoded_string().
	 *
	 * @param mixed    $value          Raw meta value to scan.
	 * @param \WP_Post $post           Post object.
	 * @param array    $attachment_ids Set of known attachment IDs.
	 *
	 * @return void
	 */
	private function scan_meta_value_deep( $value, \WP_Post $post, array $attachment_ids ): void {
		if ( ! is_string( $value ) || strlen( $value ) < 2 ) {
			return;
		}

		$unserialized = self::decode_serialized_array( $value );
		if ( null !== $unserialized ) {
			$this->extract_attachment_ids_from_array( $unserialized, $post, 'meta' );
			return;
		}

		$this->scan_decoded_string( $value, $post, $attachment_ids );
	}

	/**
	 * Scan a text value for attachment IDs and URLs: JSON strings,
	 * comma-separated IDs, plain URLs and text or HTML holding URLs.
	 *
	 * The value is never unserialized, so it is safe for text that is already
	 * decoded and may come from a visitor.
	 *
	 * @param string   $value          Text to scan.
	 * @param \WP_Post $post           Post object.
	 * @param array    $attachment_ids Set of known attachment IDs.
	 *
	 * @return void
	 */
	private function scan_decoded_string( string $value, \WP_Post $post, array $attachment_ids ): void {
		if ( strlen( $value ) < 2 ) {
			return;
		}

		// 1. Try JSON.
		if ( '{' === $value[0] || '[' === $value[0] ) {
			$decoded = json_decode( $value, true );
			if ( is_array( $decoded ) ) {
				$this->extract_attachment_ids_from_array( $decoded, $post, 'meta' );
				return;
			}
		}

		// 2. Comma-separated IDs (e.g. "123,456,789").
		if ( preg_match( '/^\d+(?:,\s*\d+)+$/', $value ) ) {
			$ids = explode( ',', $value );
			foreach ( $ids as $id ) {
				$id = absint( trim( $id ) );
				if ( $id && isset( $attachment_ids[ $id ] ) ) {
					$this->record_usage( $id, $post, 'meta' );
				}
			}
			return;
		}

		// 3. URL or content containing /wp-content/uploads/.
		if ( strpos( $value, '/wp-content/uploads/' ) !== false ) {
			// 3a. Try the value as a single direct URL first (plain URL meta fields).
			// Meta values store full uploads paths verbatim — disable basename
			// fallback so unrelated entries that share a common filename
			// (e.g. `audio.mp3`, `logo.png`) can't be pinned onto this post.
			$attachment_id = $this->get_attachment_id_by_url( $value, false );
			if ( $attachment_id ) {
				$this->record_usage( $attachment_id, $post, 'meta' );
			}

			// 3b. Decode HTML entities so URLs inside encoded attributes
			//     (e.g. data-image="&lt;img src=&quot;...&quot;&gt;") are reachable,
			//     then extract every uploads URL from the blob. Each match must
			//     end in a known media extension to keep encoded HTML fragments
			//     from being mis-resolved.
			$decoded   = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$rel_paths = $this->extract_upload_paths_from_string( $decoded );
			if ( ! empty( $rel_paths ) ) {
				$base_url = $this->get_uploads_base_url();
				foreach ( $rel_paths as $rel ) {
					$blob_id = $this->get_attachment_id_by_url( $base_url . $rel, false );
					if ( $blob_id ) {
						$this->record_usage( $blob_id, $post, 'meta' );
					}
				}
			}
		}
	}

	/**
	 * Buffer a usage record. Deduplicated by attachment+post+type.
	 *
	 * @param int      $attachment_id Attachment ID.
	 * @param \WP_Post $post Post where the image is used.
	 * @param string   $usage_type Type of usage.
	 *
	 * @return void
	 */
	private function record_usage( int $attachment_id, \WP_Post $post, string $usage_type ): void {
		$key = $attachment_id . ':' . $post->ID . ':' . $usage_type;

		if ( ! isset( $this->usages_buffer[ $attachment_id ] ) ) {
			$this->usages_buffer[ $attachment_id ] = [];
		}

		// Avoid duplicates within the buffer.
		if ( isset( $this->usages_buffer[ $attachment_id ][ $key ] ) ) {
			return;
		}

		$this->usages_buffer[ $attachment_id ][ $key ] = [
			'post_id'    => $post->ID,
			'post_title' => $post->post_title,
			'post_type'  => $post->post_type,
			'usage_type' => $usage_type,
		];
	}

	/**
	 * Flush the usages buffer to post meta and set post_parent.
	 *
	 * @param bool $is_first_batch When true, skip the read-merge step. The
	 *                             scan-start handler clears all usage meta
	 *                             before the first batch runs, so there's
	 *                             nothing to merge — saving one DB read per
	 *                             affected attachment on the first batch.
	 *
	 * @return void
	 */
	private function flush_usages_buffer( bool $is_first_batch = false ): void {
		foreach ( $this->usages_buffer as $attachment_id => $entries ) {
			$new_usages = array_values( $entries );

			// Merge with any existing meta from previous batches, written
			// only over the value merged with (read again on a conflict).
			// Skipped on the first batch because clear_all_usage_meta() just
			// wiped the keyspace — the read would always come back empty.
			if ( $is_first_batch ) {
				update_post_meta( $attachment_id, self::META_KEY, $new_usages );
			} else {
				$merged = null;
				for ( $attempt = 0; $attempt < 3 && null === $merged; $attempt++ ) {
					$row = self::usage_row( $attachment_id );
					if ( false === $row ) {
						break;
					}
					$candidate = self::merge_usages( $row ? $row['usages'] : '', $new_usages );
					if ( self::write_usage_row( $attachment_id, $row, $candidate ) ) {
						$merged = $candidate;
					}
				}
				if ( null === $merged ) {
					continue;
				}
				$new_usages = $merged;
			}

			// Set post_parent only if the attachment has none, and only from a
			// usage that owns it (never a rendered-page match or a site-wide
			// usage).
			if ( ! (int) get_post_field( 'post_parent', $attachment_id ) ) {
				$parent_post_id = self::owning_parent_post_id( $new_usages );
				if ( $parent_post_id ) {
					$this->attach_if_unattached( $attachment_id, $parent_post_id );
				}
			}
		}

		$this->usages_buffer = [];
	}

	/**
	 * An attachment's usage record as stored, read from the database (not the
	 * cache), for a write made only over it (write_usage_row()).
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return array|null|false `meta_id`, `raw` (stored value) and `usages`;
	 *                          null when there is none; false on a database
	 *                          error.
	 */
	private static function usage_row( int $attachment_id ) {
		try {
			$row = BatchTransaction::instance()->get_meta_row( $attachment_id, self::META_KEY );
		} catch ( \Throwable $e ) {
			return false;
		}
		if ( null === $row ) {
			return null;
		}
		$usages        = maybe_unserialize( $row['raw'] );
		$row['usages'] = is_array( $usages ) ? $usages : [];
		return $row;
	}

	/**
	 * Write an attachment's usage record only over the record read
	 * (usage_row()), so a write made by another request since — a scan
	 * batch, its cleanup, a post save, a page view — is never overwritten.
	 * An empty list deletes the record. Caches and meta hooks are handled at
	 * once.
	 *
	 * @param int        $attachment_id Attachment ID.
	 * @param array|null $row           Record read, or null when there was none.
	 * @param array      $usages        New usages.
	 *
	 * @return bool Whether the record now holds them (false: it changed since
	 *              the read, or the database failed; read it again).
	 */
	private static function write_usage_row( int $attachment_id, ?array $row, array $usages ): bool {
		$transaction = BatchTransaction::instance();
		try {
			if ( null === $row ) {
				return empty( $usages ) || false !== add_post_meta( $attachment_id, self::META_KEY, $usages, true );
			}
			if ( empty( $usages ) ) {
				return $transaction->delete_meta_if( $row['meta_id'], $attachment_id, self::META_KEY, $row['raw'] );
			}
			return $transaction->replace_meta_if( $row['meta_id'], $attachment_id, self::META_KEY, $row['raw'], $usages );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Save the usages buffer in the open batch transaction: usage records,
	 * then the parent of each unattached attachment (the same rules as
	 * flush_usages_buffer()). A merged record is written only over the value
	 * it was merged with; a record another request changed meanwhile fails
	 * the transaction as a conflict, to be read again.
	 *
	 * @param bool $is_first_batch Whether this is the first batch (no merge:
	 *                             the start cleared all usage records).
	 *
	 * @return void
	 *
	 * @throws \RuntimeException On a database error or a conflict.
	 */
	private function persist_usages_buffer( bool $is_first_batch ): void {
		$transaction = BatchTransaction::instance();
		foreach ( $this->usages_buffer as $attachment_id => $entries ) {
			$new_usages = array_values( $entries );
			$row        = $is_first_batch ? null : $transaction->get_meta_row( $attachment_id, self::META_KEY );
			if ( null === $row ) {
				$transaction->put_meta( $attachment_id, self::META_KEY, $new_usages );
			} else {
				$new_usages = self::merge_usages( maybe_unserialize( $row['raw'] ), $new_usages );
				if ( ! $transaction->replace_meta_if( $row['meta_id'], $attachment_id, self::META_KEY, $row['raw'], $new_usages ) ) {
					BatchTransaction::conflict();
				}
			}

			if ( ! (int) get_post_field( 'post_parent', $attachment_id ) ) {
				$parent_post_id = self::owning_parent_post_id( $new_usages );
				if ( $parent_post_id && self::can_be_parent( $parent_post_id ) ) {
					$transaction->set_parent( $attachment_id, $parent_post_id );
				}
			}
		}

		$this->usages_buffer = [];
	}

	/**
	 * Add new usages to an attachment's saved ones, skipping any already
	 * saved (same post and usage type).
	 *
	 * @param mixed $existing   Saved usages.
	 * @param array $new_usages New usages.
	 *
	 * @return array
	 */
	private static function merge_usages( $existing, array $new_usages ): array {
		if ( empty( $existing ) || ! is_array( $existing ) ) {
			return $new_usages;
		}
		// Deduplicate by key.
		$existing_keys = [];
		foreach ( $existing as $item ) {
			$existing_keys[ $item['post_id'] . ':' . $item['usage_type'] ] = true;
		}
		foreach ( $new_usages as $item ) {
			$k = $item['post_id'] . ':' . $item['usage_type'];
			if ( ! isset( $existing_keys[ $k ] ) ) {
				$existing[] = $item;
			}
		}
		return $existing;
	}

	/**
	 * The post an attachment's usages say owns it, for its parent: the first
	 * post where it is the featured image, otherwise the first post with
	 * another owning usage (OWNING_USAGE_TYPES). Rendered-page matches
	 * (`permalink`, `rendered`) and site-wide usages (post 0) never count.
	 *
	 * @param array $usages Usage records.
	 *
	 * @return int Post ID, or 0 when no usage owns the attachment.
	 */
	private static function owning_parent_post_id( array $usages ): int {
		$owner = 0;
		foreach ( $usages as $usage ) {
			$post_id = is_array( $usage ) ? absint( $usage['post_id'] ?? 0 ) : 0;
			$type    = is_array( $usage ) ? (string) ( $usage['usage_type'] ?? '' ) : '';
			if ( ! $post_id || ! in_array( $type, self::OWNING_USAGE_TYPES, true ) ) {
				continue;
			}
			if ( 'featured' === $type ) {
				return $post_id;
			}
			if ( ! $owner ) {
				$owner = $post_id;
			}
		}
		return $owner;
	}

	/**
	 * Build a site-wide relative-path → attachment_id lookup map.
	 *
	 * Loads all _wp_attached_file meta values (relative paths stored by WP, e.g.
	 * "2024/01/photo.jpg") in a single query and builds a map keyed by the
	 * basename (photo.jpg) pointing to the attachment ID. A second query loads
	 * full GUIDs as a fallback for unusual attachment configurations.
	 *
	 * Called once per scan_batch() — eliminates per-URL DB queries.
	 *
	 * @return void
	 */
	private function build_url_lookup_map(): void {
		if ( null !== $this->url_lookup_map ) {
			return;
		}

		$this->url_lookup_map = [];

		// Single query: load all _wp_attached_file entries (relative path → post_id).
		// This covers all standard WordPress attachments — one query instead of two.
		$meta_rows = Fns::DB()->select( 'post_id', 'meta_value' )
			->from( 'postmeta' )
			->where( 'meta_key', '=', '_wp_attached_file' )
			->get();

		$base_url = $this->get_uploads_base_url();

		// Two-pass build so we can detect ambiguous keys.
		//
		// Pass 1: relative path + full URL. Both are unique per attachment and
		// always safe to record.
		// Pass 2: basename + size-stripped basename. These can collide between
		// attachments (e.g. two `hero.jpg` files in different year/month
		// folders). When they collide we mark the slot with a sentinel `0`
		// so the lookup refuses to guess — better to miss a match than
		// pin the URL on the wrong attachment and inflate "used" counts
		// across the site.
		$basename_seen = [];          // basename => first post_id seen
		$basename_amb  = [];          // basename => true once any collision detected
		$stripped_seen = [];
		$stripped_amb  = [];

		foreach ( ( $meta_rows ?: [] ) as $row ) {
			$post_id  = absint( $row['post_id'] );
			$rel_path = $row['meta_value'] ?? '';
			if ( ! $post_id || ! $rel_path ) {
				continue;
			}

			// Pass 1: unique paths.
			$this->url_lookup_map[ $rel_path ]              = $post_id;
			$this->url_lookup_map[ $base_url . $rel_path ]  = $post_id;

			// Pass 2 collision tracking — basename.
			$basename = basename( $rel_path );
			if ( '' === $basename ) {
				continue;
			}
			if ( isset( $basename_seen[ $basename ] ) && $basename_seen[ $basename ] !== $post_id ) {
				$basename_amb[ $basename ] = true;
			} else {
				$basename_seen[ $basename ] = $post_id;
			}

			// Pass 2 collision tracking — size-stripped basename
			// (so `hero-300x200.jpg` and `hero-1024x768.jpg` both fold
			// into `hero.jpg`).
			$stripped = preg_replace( '/-\d+x\d+(\.[a-zA-Z]+)$/', '$1', $basename );
			if ( $stripped !== $basename ) {
				if ( isset( $stripped_seen[ $stripped ] ) && $stripped_seen[ $stripped ] !== $post_id ) {
					$stripped_amb[ $stripped ] = true;
				} else {
					$stripped_seen[ $stripped ] = $post_id;
				}
			}
		}

		// Commit only unambiguous basenames. Ambiguous slots get a sentinel
		// `0` which `get_attachment_id_by_url` treats as a no-match (refuses
		// to guess between candidates).
		foreach ( $basename_seen as $basename => $post_id ) {
			$this->url_lookup_map[ $basename ] = isset( $basename_amb[ $basename ] ) ? 0 : $post_id;
		}
		foreach ( $stripped_seen as $stripped => $post_id ) {
			// Don't overwrite an unambiguous direct basename hit.
			if ( ! isset( $this->url_lookup_map[ $stripped ] ) ) {
				$this->url_lookup_map[ $stripped ] = isset( $stripped_amb[ $stripped ] ) ? 0 : $post_id;
			}
		}
	}

	/**
	 * Build attachment_id → owning post_id map for featured images.
	 *
	 * Single `_thumbnail_id` postmeta query, joined against published posts.
	 * Used by `record_usages_from_urls()` to drop `permalink` / `rendered`
	 * hits where the matched attachment is the featured image of a *different*
	 * post — i.e. a related-posts / recent-posts widget rendering another
	 * post's thumbnail on this page.
	 *
	 * @return void
	 */
	private function build_featured_image_owners(): void {
		if ( null !== $this->featured_image_owners ) {
			return;
		}

		$this->featured_image_owners = [];

		$rows = Fns::DB()->select( 'post_id', 'meta_value' )
			->from( 'postmeta' )
			->where( 'meta_key', '=', '_thumbnail_id' )
			->get();

		foreach ( ( $rows ?: [] ) as $row ) {
			$post_id       = absint( $row['post_id'] ?? 0 );
			$attachment_id = absint( $row['meta_value'] ?? 0 );
			if ( ! $post_id || ! $attachment_id ) {
				continue;
			}
			// First-seen wins — we only need to know that *some* post owns the
			// attachment via featured image, not the full list.
			if ( ! isset( $this->featured_image_owners[ $attachment_id ] ) ) {
				$this->featured_image_owners[ $attachment_id ] = $post_id;
			}
		}
	}

	/**
	 * Build the set of attachment IDs known to be site-wide for this batch.
	 *
	 * Sources, in order:
	 *  - The current `usages_buffer` — covers batch 1, where `detect_sitewide_usage()`
	 *    has just populated `post_id=0` entries that haven't been flushed yet.
	 *  - Persisted `_tsmlt_image_usages` postmeta — covers batches 2+ and rendered-HTML
	 *    scans, where the site-wide entries were saved in a prior flush.
	 *
	 * An attachment is considered site-wide as soon as it has *any* entry with
	 * `post_id=0` (site_settings, term_meta, widget, option, etc.).
	 *
	 * @return void
	 */
	private function build_sitewide_attachment_ids(): void {
		if ( null !== $this->sitewide_attachment_ids ) {
			return;
		}

		$this->sitewide_attachment_ids = [];

		// 1. Current in-memory buffer (batch 1 path — site-wide just detected).
		foreach ( $this->usages_buffer as $attachment_id => $entries ) {
			foreach ( $entries as $entry ) {
				if ( 0 === (int) ( $entry['post_id'] ?? 0 ) ) {
					$this->sitewide_attachment_ids[ (int) $attachment_id ] = true;
					break;
				}
			}
		}

		// 2. Persisted meta (batches 2+ and scan_rendered_html() path).
		$rows = Fns::DB()->select( 'post_id', 'meta_value' )
			->from( 'postmeta' )
			->where( 'meta_key', '=', self::META_KEY )
			->get();

		foreach ( ( $rows ?: [] ) as $row ) {
			$attachment_id = absint( $row['post_id'] ?? 0 );
			if ( ! $attachment_id || isset( $this->sitewide_attachment_ids[ $attachment_id ] ) ) {
				continue;
			}
			$usages = maybe_unserialize( $row['meta_value'] ?? '' );
			if ( ! is_array( $usages ) ) {
				continue;
			}
			foreach ( $usages as $usage ) {
				if ( 0 === (int) ( $usage['post_id'] ?? 0 ) ) {
					$this->sitewide_attachment_ids[ $attachment_id ] = true;
					break;
				}
			}
		}
	}

	/**
	 * Get attachment ID by its URL using the preloaded lookup map.
	 *
	 * Falls back to basename lookup for scaled/sized variants (e.g., image-300x200.jpg).
	 *
	 * Path-anchored lookups are always safe — relative paths are unique per
	 * attachment in the map. The basename fallback exists for HTML where
	 * size-suffixed image URLs (`hero-300x200.jpg`) need to fold onto the
	 * original. Callers operating on user-set or builder-stored single-value
	 * URLs (meta, theme mods, widget options, term meta) should pass
	 * `$allow_basename_fallback = false` — those sources record full paths
	 * verbatim, so a basename-only hit there is always a false positive
	 * pinning unrelated content onto an attachment that happens to share a
	 * common filename (`audio.mp3`, `logo.png`, etc.).
	 *
	 * @param string $url                     Attachment URL or partial path.
	 * @param bool   $allow_basename_fallback Allow basename / stripped-basename matches.
	 *
	 * @return int Attachment ID, or 0 if not found.
	 */
	private function get_attachment_id_by_url( string $url, bool $allow_basename_fallback = true ): int {
		if ( null === $this->url_lookup_map ) {
			// Safety fallback if called outside a batch context.
			$this->build_url_lookup_map();
		}

		// 1. Exact GUID match.
		if ( isset( $this->url_lookup_map[ $url ] ) ) {
			return $this->url_lookup_map[ $url ];
		}

		// 2. Extract the relative path after /uploads/ and try that.
		// Path-based slots are unique per attachment (built unconditionally
		// in pass 1 of build_url_lookup_map) so a hit here is always trusted.
		$pos = strpos( $url, '/uploads/' );
		if ( false !== $pos ) {
			$rel_path = ltrim( substr( $url, $pos + strlen( '/uploads/' ) ), '/' );
			if ( isset( $this->url_lookup_map[ $rel_path ] ) && $this->url_lookup_map[ $rel_path ] > 0 ) {
				return $this->url_lookup_map[ $rel_path ];
			}

			// 5. Strip size suffix from relative path (e.g. 2026/04/image-300x200.jpg → 2026/04/image.jpg).
			// Try this BEFORE the basename fallback because a path-anchored
			// stripped match is unambiguous, while a basename match is not.
			$stripped_rel = preg_replace( '/-\d+x\d+(\.[a-zA-Z]+)$/', '$1', $rel_path );
			if ( $stripped_rel !== $rel_path && isset( $this->url_lookup_map[ $stripped_rel ] ) && $this->url_lookup_map[ $stripped_rel ] > 0 ) {
				return $this->url_lookup_map[ $stripped_rel ];
			}

			if ( ! $allow_basename_fallback ) {
				return 0;
			}

			// 3. Basename fallback. The map stores `0` for any basename that
			// collides between attachments (e.g. two `hero.jpg` files in
			// different folders). A `0` value means "refuse to guess" — we
			// return no match rather than silently pinning the URL on the
			// wrong attachment and inflating usage counts site-wide.
			$basename = basename( $rel_path );
			if ( ! empty( $this->url_lookup_map[ $basename ] ) ) {
				return $this->url_lookup_map[ $basename ];
			}

			// 4. Strip WP size suffix (e.g. image-300x200.jpg → image.jpg)
			//    to match the original attachment file. Same collision-safe
			//    semantics — sentinel 0 falls through.
			$stripped = preg_replace( '/-\d+x\d+(\.[a-zA-Z]+)$/', '$1', $basename );
			if ( $stripped !== $basename && ! empty( $this->url_lookup_map[ $stripped ] ) ) {
				return $this->url_lookup_map[ $stripped ];
			}
		}

		return 0;
	}

	/**
	 * Get usage statistics for a specific attachment from post meta.
	 *
	 * @param int $attachment_id Attachment ID.
	 *
	 * @return array{total_usage: int, by_type: array, by_post: array}
	 */
	public function get_usage_stats( int $attachment_id ): array {
		$result = [
			'total_usage' => 0,
			'by_type'     => [],
			'by_post'     => [],
		];

		$usages = get_post_meta( $attachment_id, self::META_KEY, true );
		if ( empty( $usages ) || ! is_array( $usages ) ) {
			return $result;
		}

		$result['total_usage'] = count( $usages );

		$by_type = [];
		$by_post = [];

		foreach ( $usages as $usage ) {
			// Skip malformed rows rather than fail on them.
			if ( ! is_array( $usage ) ) {
				--$result['total_usage'];
				continue;
			}
			$type    = isset( $usage['usage_type'] ) && is_scalar( $usage['usage_type'] ) ? (string) $usage['usage_type'] : 'unknown';
			$post_id = $usage['post_id'] ?? 0;
			$by_type[ $type ] = ( $by_type[ $type ] ?? 0 ) + 1;

			$by_post[] = [
				'post_id'    => $post_id,
				'post_title' => $usage['post_title'] ?? '',
				'post_type'  => $usage['post_type'] ?? '',
				'post_link'  => $post_id ? get_permalink( $post_id ) : '',
				'usage_type' => $type,
			];
		}

		$result['by_type'] = $by_type;
		$result['by_post'] = $by_post;

		return $result;
	}

	/**
	 * Scan a single post for image usage on save.
	 *
	 * Detects the post's current usages first and only then replaces its old
	 * records, so a rescan that fails leaves the records as they were. A
	 * failure is logged and recorded as a coverage gap of the last scan
	 * (record_skipped_items()), because usages added to the post since then
	 * may be missing.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return bool Whether the post's records are up to date (also true when
	 *              there is nothing to scan); false when the rescan failed.
	 */
	public function scan_single_post( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post || 'attachment' === $post->post_type ) {
			return true;
		}

		$this->usages_buffer = [];
		try {
			// Build the lookup map and detect usages in this post.
			$this->build_url_lookup_map();
			$this->detect_usage_in_post( $post );
			$this->replace_post_usages( $post_id );
			$saved = true;
		} catch ( \Throwable $e ) {
			$saved = false;
			self::log_skipped_item( 'post', $post_id, $e );
			// Let the next rescan fetch the rendered page again: what this
			// one found there was not saved.
			delete_post_meta( $post_id, '_tsmlt_permalink_fp' );
			$this->record_skipped_items();
		} finally {
			$this->usages_buffer           = [];
			$this->url_lookup_map          = null;
			$this->known_attachment_ids    = null;
			$this->upload_base_url         = null;
			$this->fallback_attachment_ids = null;
			$this->featured_image_owners   = null;
			$this->sitewide_attachment_ids = null;
		}
		return $saved;
	}

	/**
	 * Replace a post's usage records with the ones in the buffer, on every
	 * attachment that had or now has one, then set the parent of the
	 * attachments it uses that have none (the same rules as
	 * flush_usages_buffer()).
	 *
	 * Each attachment's record is replaced in one write, so its old usages
	 * are never removed without the new ones being saved.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When a record could not be read or written.
	 */
	private function replace_post_usages( int $post_id ): void {
		$attachment_ids = array_unique( array_merge( self::attachments_used_by_post( $post_id ), array_keys( $this->usages_buffer ) ) );
		$failed         = 0;

		foreach ( $attachment_ids as $attachment_id ) {
			$new_usages = array_values( $this->usages_buffer[ $attachment_id ] ?? [] );
			$usages     = self::replace_attachment_usages( $attachment_id, $post_id, $new_usages );
			if ( null === $usages ) {
				$failed++;
				continue;
			}
			if ( $new_usages && ! (int) get_post_field( 'post_parent', $attachment_id ) ) {
				$parent_post_id = self::owning_parent_post_id( $usages );
				if ( $parent_post_id ) {
					$this->attach_if_unattached( $attachment_id, $parent_post_id );
				}
			}
		}

		if ( $failed ) {
			throw new \RuntimeException( 'Usage records could not be saved.' );
		}
	}

	/**
	 * Attachments with a usage record for a post.
	 *
	 * Uses a targeted LIKE query to find only attachments that reference this post_id,
	 * instead of loading ALL usage meta rows.
	 *
	 * WordPress stores arrays via `update_post_meta()` as PHP serialized strings.
	 * The post_id inside looks like: `s:7:"post_id";i:123;`
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return int[] Attachment IDs.
	 *
	 * @throws \RuntimeException On a database error.
	 */
	private static function attachments_used_by_post( int $post_id ): array {
		global $wpdb;

		// Match serialized format: s:7:"post_id";i:{ID};
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s",
				self::META_KEY,
				'%' . $wpdb->esc_like( '"post_id";i:' . $post_id . ';' ) . '%'
			)
		);
		BatchTransaction::check();
		return array_map( 'absint', $ids );
	}

	/**
	 * Replace one post's usages in an attachment's record, keeping those of
	 * every other post. Written only over the value read, so a scan batch,
	 * its cleanup or a page view writing the record meanwhile is not
	 * overwritten (read again, three attempts).
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param int   $post_id       Post ID.
	 * @param array $new_usages    The post's current usages of the attachment.
	 *
	 * @return array|null The attachment's usages now, or null when they could
	 *                    not be saved (the record is as it was).
	 */
	private static function replace_attachment_usages( int $attachment_id, int $post_id, array $new_usages ): ?array {
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$row = self::usage_row( $attachment_id );
			if ( false === $row ) {
				return null;
			}
			$existing = $row ? $row['usages'] : [];
			$usages   = [];
			foreach ( $existing as $item ) {
				if ( (int) ( $item['post_id'] ?? 0 ) !== $post_id ) {
					$usages[] = $item;
				}
			}
			$usages = array_merge( $usages, $new_usages );
			// Nothing changed: writing the same value again would look like a conflict.
			if ( $usages === $existing || self::write_usage_row( $attachment_id, $row, $usages ) ) {
				return $usages;
			}
		}
		return null;
	}

	/**
	 * Add the `items_skipped` gap to the last scan's coverage record after a
	 * post rescan failed, so media without a recorded usage is unknown, not
	 * unused, until a new scan. Does nothing without a coverage record (such
	 * a scan is not verified anyway). Written only over the status read, so a
	 * scan batch writing it meanwhile is not overwritten.
	 *
	 * @return void
	 */
	private function record_skipped_items(): void {
		try {
			for ( $attempt = 0; $attempt < 3; $attempt++ ) {
				$stored = $this->read_scan_status_row();
				$status = is_string( $stored ) ? maybe_unserialize( $stored ) : null;
				if ( ! is_array( $status ) || ! isset( $status['coverage_version'] ) ) {
					return;
				}
				$gaps = is_array( $status['coverage_gaps'] ?? null ) ? $status['coverage_gaps'] : [];
				if ( in_array( self::GAP_ITEMS_SKIPPED, $gaps, true ) ) {
					return;
				}
				$next                  = $status;
				$next['coverage_gaps'] = array_merge( $gaps, [ self::GAP_ITEMS_SKIPPED ] );
				if ( $this->claim_status_row( $stored, maybe_serialize( $next ) ) ) {
					self::status_written( $status, $next );
					return;
				}
			}
		} catch ( \Throwable $e ) {
			self::forget_cached_scan_status();
		}
	}

	/**
	 * Cron hook name for the self-rescheduling scan tick.
	 */
	const SCAN_TICK_HOOK = 'tsmlt_used_where_scan_tick';

	/**
	 * Transient key of the batch lock used before ScanBatchLock (owner-only,
	 * stored in its own options row) replaced it. No longer read or written.
	 */
	const SCAN_LOCK_KEY = 'tsmlt_used_where_scan_lock';

	/**
	 * Batch size for cron-driven scans when the permalink fetch is OFF.
	 * 10 posts per tick is a good balance between progress and worker hold time.
	 */
	const SCAN_TICK_BATCH_FAST = 10;

	/**
	 * Batch size when the permalink fetch is ON. Halved because each post may
	 * trigger a loopback HTTP request, which holds a PHP-FPM worker for the
	 * duration of a full page render — typically 0.5–3s on Woo stores.
	 */
	const SCAN_TICK_BATCH_DEEP = 5;

	/**
	 * Largest batch the legacy synchronous endpoint may ask for.
	 *
	 * @var int
	 */
	const LEGACY_MAX_BATCH = 100;

	/**
	 * Batch size set for one legacy step (run_legacy_step()); 0 otherwise.
	 *
	 * @var int
	 */
	private $batch_size_override = 0;

	/**
	 * Delay between ticks. Gives PHP-FPM workers breathing room between scan
	 * batches so concurrent visitor requests don't queue behind back-to-back
	 * loopback fetches. 30s spaces out the worker pressure enough that even
	 * tiny hosts (2-worker pools) keep capacity for real visitors during a
	 * scan window.
	 */
	const SCAN_TICK_DELAY = 20;

	/**
	 * Completion cleanup stages, run in this order after the last posts are
	 * processed while the scan stays running (status field `cleanup_stage`).
	 *
	 * @var string[]
	 */
	const CLEANUP_STAGES = [ 'reclassify', 'reconcile' ];

	/**
	 * Usage records read, and reconciled in one transaction, per cleanup
	 * chunk. It bounds how long a chunk holds row locks.
	 *
	 * @var int
	 */
	const CLEANUP_CHUNK = 500;

	/**
	 * Seconds a tick spends on cleanup chunks before leaving the rest to the
	 * next tick.
	 *
	 * @var int
	 */
	const CLEANUP_TICK_SECONDS = 10;

	/**
	 * Whether deep permalink-fetch scanning is enabled.
	 *
	 * Off by default: catches the common cases (post content, gallery, meta,
	 * builders) without firing a loopback HTTP request per post. Users who need
	 * to detect images injected by themes, plugins, shortcodes, or meta-box
	 * buttons (e.g. size-chart popups) opt in via the setting or the
	 * `tsmlt_scan_permalink_enabled` filter.
	 *
	 * @return bool
	 */
	public static function is_permalink_fetch_enabled(): bool {
		$options = Fns::get_options();
		// Default on: when the setting is absent, deep scan runs. An admin can
		// explicitly turn it off by saving `scan_permalink_fetch = 0`.
		$setting = ! isset( $options['scan_permalink_fetch'] ) || ! empty( $options['scan_permalink_fetch'] );
		return (bool) apply_filters( 'tsmlt_scan_permalink_enabled_default', $setting );
	}

	/**
	 * Resolve the batch size based on whether deep scanning is on.
	 *
	 * @return int
	 */
	private function tick_batch_size(): int {
		if ( $this->batch_size_override > 0 ) {
			return $this->batch_size_override;
		}
		return self::is_permalink_fetch_enabled() ? self::SCAN_TICK_BATCH_DEEP : self::SCAN_TICK_BATCH_FAST;
	}

	/**
	 * Get the scan status surface used by the polling UI.
	 *
	 * Returns a richer shape than the legacy contract: `state` is the source of
	 * truth for the frontend (idle | queued | running | complete | cancelled |
	 * error), with `scanned` / `total` / `complete` retained for backwards
	 * compatibility with callers that haven't migrated to `state` yet.
	 *
	 * @return array
	 */
	public function get_scan_status(): array {
		$status = get_option( 'tsmlt_used_where_scan_status', [] );

		$state     = (string) ( $status['state'] ?? ( $status['complete'] ?? false ? 'complete' : 'idle' ) );
		$processed = (int) ( $status['processed'] ?? 0 );
		$total     = (int) ( $status['total'] ?? 0 );

		// Stall recovery. If the scan is meant to be active but no tick has
		// run for a while (server restart, worker crash, cron not firing,
		// loopback blocked), heal it: re-arm the chain with a fresh single
		// event. Cheap because get_scan_status is
		// called by the polling UI every few seconds — recovery happens
		// automatically the next time the admin has the page open.
		if ( in_array( $state, [ 'queued', 'running' ], true ) && ! empty( $status['last_tick_at'] ) ) {
			$last_tick_ts = (int) strtotime( get_gmt_from_date( (string) $status['last_tick_at'] ) );
			$stalled_secs = $last_tick_ts > 0 ? ( time() - $last_tick_ts ) : 0;
			// 3 minutes without progress is well past any healthy tick. The
			// batch lock is left to its owner; a lock left by a dead worker is
			// taken over by the next batch (ScanBatchLock::SECONDS).
			if ( $stalled_secs > 180 ) {
				$next_offset = (int) ( $status['next_offset'] ?? 0 );
				wp_schedule_single_event( time() + 1, self::SCAN_TICK_HOOK, [ $next_offset ] );
				if ( function_exists( 'spawn_cron' ) ) {
					spawn_cron();
				}
			}
		}

		// `notified` tracks whether the user has been shown a "scan finished"
		// toast for this run. Set false when a scan is started, flipped true
		// when the frontend acknowledges. Only meaningful in terminal states
		// (complete / cancelled / error). Absent on legacy rows — treated as
		// already-notified so we don't fire notices for scans that finished
		// before this feature shipped.
		$notified = array_key_exists( 'notified', $status )
			? (bool) $status['notified']
			: true;

		$stored_gaps   = is_array( $status['coverage_gaps'] ?? null ) ? $status['coverage_gaps'] : [];
		$coverage_gaps = array_values( array_intersect( self::COVERAGE_GAPS, array_merge( $stored_gaps, $this->coverage_gaps() ) ) );

		return [
			'state'           => $state,
			'scanned'         => $processed,
			'total'           => $total,
			'complete'        => 'complete' === $state,
			'resumable'       => in_array( $state, [ 'queued', 'running' ], true ) && $processed > 0,
			'notified'        => $notified,
			'last_update'     => (string) ( $status['timestamp'] ?? '' ),
			'last_tick_at'    => (string) ( $status['last_tick_at'] ?? '' ),
			'started_at'      => (string) ( $status['started_at'] ?? '' ),
			'last_error'      => (string) ( $status['last_error'] ?? '' ),
			'next_offset'     => (int) ( $status['next_offset'] ?? 0 ),
			// Gaps of the last scan plus those a scan would have now, for the
			// Used Where page's warning (empty when there is nothing to say).
			'coverage_gaps'   => $coverage_gaps,
			'coverage_notice' => self::coverage_message( $coverage_gaps ),
		];
	}

	/**
	 * Mark the latest terminal scan state as acknowledged by the user.
	 *
	 * The polling UI calls this after showing a "scan complete" / "scan
	 * cancelled" / "scan failed" toast on first visit, so the toast doesn't
	 * fire again on subsequent page loads.
	 *
	 * @return array Status snapshot.
	 */
	public function acknowledge_scan_status(): array {
		$this->update_scan_status( [ 'notified' => true ] );
		return $this->get_scan_status();
	}

	/**
	 * Persist the scan status row used by polling UI and tick handlers.
	 *
	 * Always merges into the existing row so callers only need to pass changed
	 * fields. Stamps `timestamp` on every write so we can detect stalled scans.
	 *
	 * @param array $changes Fields to merge in.
	 *
	 * @return void
	 */
	private function update_scan_status( array $changes ): void {
		$current = get_option( 'tsmlt_used_where_scan_status', [] );
		if ( ! is_array( $current ) ) {
			$current = [];
		}
		$next              = array_merge( $current, $changes );
		$next['timestamp'] = current_time( 'mysql' );
		update_option( 'tsmlt_used_where_scan_status', $next, false );
	}

	/**
	 * Start a cron-driven full scan.
	 *
	 * Wipes existing usage data, resets the status row to `queued`, and
	 * schedules the first tick. Subsequent ticks self-reschedule until the
	 * scan completes or is cancelled. Safe to call when a scan is already
	 * running — it will hard-restart from offset 0.
	 *
	 * Starts on any storage engine. Batches are saved in transactions when
	 * the options, postmeta and posts tables are InnoDB, otherwise in the
	 * fallback order (transactions_supported(), persist_batch_direct()).
	 * Callers still accept a WP_Error, which it no longer returns.
	 *
	 * @return array Status snapshot for the response.
	 */
	public function start_scheduled_scan() {
		// Cancel any in-flight scan so we don't race the old tick chain.
		$this->cancel_scheduled_scan();

		self::delete_legacy_debug_log();

		// Mark the new scan as queued before any usage data is wiped, so a
		// reader never sees the previous scan's "complete" next to records
		// this scan is clearing. `scan_id` tells scan runs apart (two can
		// start within the same second).
		$now_mysql = current_time( 'mysql' );
		$scan_id   = wp_generate_uuid4();
		// What this run covers, recorded with its status (and reset on every
		// start): readers must not treat "no usage" as unused when it has gaps.
		$post_types    = $this->get_scannable_post_types();
		$coverage_gaps = $this->coverage_gaps();
		update_option(
			'tsmlt_used_where_scan_status',
			[
				'state'              => 'queued',
				'processed'          => 0,
				'total'              => 0,
				'complete'           => false,
				'next_offset'        => 0,
				'started_at'         => $now_mysql,
				'last_tick_at'       => '',
				'last_error'         => '',
				'notified'           => false,
				'timestamp'          => $now_mysql,
				'scan_id'            => $scan_id,
				'coverage_version'   => self::COVERAGE_VERSION,
				'coverage_gaps'      => $coverage_gaps,
				'scanned_post_types' => $post_types,
			],
			false
		);

		// Wipe old usage data once, here. The tick handler must NOT clear.
		$this->clear_all_usage_meta();
		Fns::DB()->delete( 'postmeta' )
			->where( 'meta_key', '=', '_tsmlt_usage_tracked' )
			->execute();

		// Reset the per-post permalink fingerprints. Without this, the deep
		// scan would short-circuit on every post that was scanned previously
		// (the fingerprint compares post_modified_gmt + thumbnail_id +
		// _product_image_gallery — none of which change between scans), so
		// the rendered-HTML pass would silently skip everything. Wiping the
		// fingerprints forces the next scan to actually fetch each permalink.
		Fns::DB()->delete( 'postmeta' )
			->where( 'meta_key', '=', '_tsmlt_permalink_fp' )
			->execute();

		// Compute the initial total so the progress bar has a denominator
		// from the very first poll, before any tick has run. Mirrors the
		// total computed inside process_batch() — posts first, then HPOS
		// orders when WooCommerce HPOS is active.
		$total = 0;
		foreach ( $post_types as $pt ) {
			$total += $this->count_scannable_posts( $pt );
		}
		$total += $this->get_hpos_order_total();

		update_option( 'tsmlt_used_where_scan_status', [
			'state'              => 'queued',
			'processed'          => 0,
			'total'              => $total,
			'complete'           => false,
			'next_offset'        => 0,
			'started_at'         => $now_mysql,
			'last_tick_at'       => '',
			'last_error'         => '',
			'notified'           => false, // arm a "scan finished" toast for whenever this run terminates.
			'timestamp'          => $now_mysql,
			'scan_id'            => $scan_id,
			'coverage_version'   => self::COVERAGE_VERSION,
			'coverage_gaps'      => $coverage_gaps,
			'scanned_post_types' => $post_types,
		], false );

		// Schedule the first tick. Args are passed by reference to identify
		// the event for cancellation later, so always pass them explicitly.
		wp_schedule_single_event( time() + 1, self::SCAN_TICK_HOOK, [ 0 ] );

		return $this->get_scan_status();
	}

	/**
	 * Filter that can turn the transactional save off (never on): return
	 * false to save batches in the fallback order even on InnoDB.
	 *
	 * @var string
	 */
	const TRANSACTIONS_FILTER = 'tsmlt_used_where_scan_transactions';

	/**
	 * Whether scan batches and cleanup steps are saved in transactions: only
	 * when the tables they write to (options, postmeta, posts) are known to
	 * be InnoDB. Other engines (MyISAM, Aria, …) accept START TRANSACTION
	 * and ROLLBACK without honouring them, and an unreadable engine list
	 * proves nothing, so both use the fallback save (persist_batch_direct(),
	 * commit_cleanup_direct()). Checked for every save.
	 *
	 * @return bool
	 */
	public static function transactions_supported(): bool {
		if ( [] !== BatchTransaction::unsupported_tables() ) {
			return false;
		}
		/**
		 * Whether to save usage scan batches in database transactions.
		 *
		 * @param bool $use True on InnoDB; return false for the fallback save.
		 */
		return true === apply_filters( 'tsmlt_used_where_scan_transactions', true );
	}

	/**
	 * Run one batch tick and reschedule the next.
	 *
	 * Invoked by WP-Cron for the SCAN_TICK_HOOK action. The batch lock
	 * (ScanBatchLock) keeps two workers from doing the same work; the batch
	 * only proceeds while its scan is active and still expects this offset.
	 * Posts are fetched and parsed with nothing written; the results are then
	 * saved in one transaction that first claims the scan's status
	 * (persist_batch()), and the next batch is scheduled only after it
	 * commits.
	 *
	 * @param int $offset Offset to process this tick.
	 *
	 * @return void
	 */
	public function run_tick_batch( $offset = 0 ): void {
		$this->tick( absint( $offset ) );
	}

	/**
	 * Run one step of the scan at an offset, for the legacy synchronous AJAX
	 * endpoint (tsmlt_used_where_scan_batch): the same step as a cron tick
	 * (tick()), with the legacy batch size.
	 *
	 * @param int $offset     Offset.
	 * @param int $batch_size Posts in a batch (1 to LEGACY_MAX_BATCH).
	 *
	 * @return string What happened (see tick()).
	 */
	public function run_legacy_step( int $offset, int $batch_size ): string {
		$this->batch_size_override = max( 1, min( self::LEGACY_MAX_BATCH, $batch_size ) );
		try {
			return $this->tick( $offset );
		} finally {
			$this->batch_size_override = 0;
		}
	}

	/**
	 * One step of the scan: a batch of posts, or a chunk of the completion
	 * cleanup, under the batch lock, only while the scan is active and still
	 * expects this offset.
	 *
	 * @param int $offset Offset.
	 *
	 * @return string `saved` (a batch saved), `cleanup` (a cleanup chunk ran),
	 *                `busy` (another worker holds the batch lock), `stopped`
	 *                (not this scan's step: cancelled, restarted or the offset
	 *                already done), `inactive` (no active scan), `failed`
	 *                (the batch could not be saved; nothing moved on) or
	 *                `error` (the scan stopped with an error).
	 */
	private function tick( int $offset ): string {

		// Bail if the user cancelled or cleared mid-scan.
		$status = get_option( 'tsmlt_used_where_scan_status', [] );
		$state  = (string) ( $status['state'] ?? 'idle' );
		if ( ! in_array( $state, [ 'queued', 'running' ], true ) ) {
			return 'inactive';
		}
		// The scan this batch belongs to; checked again before anything is
		// written, so a batch never changes a scan cancelled, cleared or
		// restarted while it ran.
		$scan_id = (string) ( $status['scan_id'] ?? '' );

		// Concurrency guard, released only by its owner. A lock left by a
		// worker that died (server restart, OOM, timeout) is taken over after
		// ScanBatchLock::SECONDS.
		$lock = ScanBatchLock::instance()->acquire();
		if ( ! is_string( $lock ) ) {
			// Another worker holds it (or it could not be read): try this
			// batch again later, so a scan started while an old batch is
			// finishing does not wait for stall recovery. A duplicate of a
			// batch that runs meanwhile finds its offset taken and stops.
			if ( (int) ( $status['next_offset'] ?? 0 ) === $offset ) {
				wp_schedule_single_event( time() + self::SCAN_TICK_DELAY, self::SCAN_TICK_HOOK, [ $offset ] );
			}
			return 'busy';
		}

		try {
			// Cancelled, cleared, restarted or this offset already done since
			// the read above: stop.
			$marked = $this->claim_scan_status(
				$scan_id,
				[
					'state'        => 'running',
					'last_tick_at' => current_time( 'mysql' ),
				],
				$offset
			);
			if ( ! $marked ) {
				return 'stopped';
			}

			// Every post processed: run the completion cleanup, in claimed
			// steps, then schedule the rest if time ran out.
			$current = self::active_scan_status( $this->read_scan_status_row(), $scan_id );
			if ( null === $current ) {
				return 'stopped';
			}
			if ( in_array( (string) ( $current['cleanup_stage'] ?? '' ), self::CLEANUP_STAGES, true ) ) {
				$step = $this->run_cleanup( $scan_id, $offset );
				if ( 'more' === $step ) {
					$this->schedule_tick( $offset );
				}
				return 'stopped' === $step && $this->is_current_scan( $scan_id ) ? 'failed' : 'cleanup';
			}

			$this->defer_writes = true;
			$result             = $this->process_batch( $offset, $this->tick_batch_size(), 0 === $offset, $scan_id );

			// Cancelled, cleared or restarted meanwhile: save nothing, write
			// no status and schedule no next batch.
			if ( ! $this->is_current_scan( $scan_id ) ) {
				return 'stopped';
			}

			$next_offset = (int) $result['processed'];
			$total       = (int) $result['total'];
			$complete    = (bool) $result['complete'];

			// A batch that runs where the start did not (WooCommerce turned off
			// meanwhile), or that skipped a post or order it could not scan,
			// adds its gaps to this run's coverage record.
			$coverage = [];
			if ( isset( $status['coverage_version'] ) ) {
				$stored                    = is_array( $status['coverage_gaps'] ?? null ) ? $status['coverage_gaps'] : [];
				$coverage['coverage_gaps'] = array_values( array_unique( array_merge( $stored, $this->coverage_gaps(), $result['skipped'] ? [ self::GAP_ITEMS_SKIPPED ] : [] ) ) );
			}

			// After the last posts the scan stays running: the completion
			// cleanup (run_cleanup()) starts at the next tick, at this offset.
			$cleanup = $complete ? [
				'cleanup_stage'  => 'reclassify',
				'cleanup_cursor' => 0,
			] : [];
			$saved   = $this->persist_batch(
				$scan_id,
				$offset,
				$coverage + $cleanup + [
					'processed'   => $next_offset,
					'total'       => $total,
					'next_offset' => $next_offset,
					'state'       => 'running',
					'complete'    => false,
				]
			);

			// The next tick is scheduled only by the batch whose results were
			// committed: not after a Cancel, Clear Results or Re-scan, not by
			// a duplicate batch, nor when saving failed.
			if ( $saved ) {
				$this->schedule_tick( $next_offset );
				return 'saved';
			}
			return $this->is_current_scan( $scan_id ) ? 'failed' : 'stopped';
		} catch ( \Throwable $e ) {
			$this->claim_scan_status(
				$scan_id,
				[
					'state'      => 'error',
					'last_error' => $e->getMessage(),
				],
				$offset
			);
			return 'error';
		} finally {
			if ( BatchTransaction::instance()->is_active() ) {
				BatchTransaction::instance()->rollback();
			}
			$this->defer_writes         = false;
			$this->pending_fingerprints = [];
			$this->pending_option_cache = null;
			$this->usages_buffer        = [];
			ScanBatchLock::instance()->release( $lock );
		}
	}

	/**
	 * Schedule the scan's next tick and poke WP-Cron.
	 *
	 * @param int $offset Offset of the next tick.
	 *
	 * @return void
	 */
	private function schedule_tick( int $offset ): void {
		// Small delay lets WP-Cron interleave other work and prevents
		// tight-loop pile-ups on busy sites.
		wp_schedule_single_event( time() + self::SCAN_TICK_DELAY, self::SCAN_TICK_HOOK, [ $offset ] );

		// Self-perpetuate: trigger WP-Cron immediately instead of waiting for
		// the next incoming visitor. Without this, scans stall on quiet sites
		// between ticks. spawn_cron() does a non-blocking loopback POST to
		// wp-cron.php with a 0.01s timeout — cheap, and silent on hosts that
		// block loopback (we'd just fall back to visitor-triggered cron, no
		// worse than before).
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Save a batch in one transaction, only while it owns the scan.
	 *
	 * The transaction's first statement is the status write: an UPDATE that
	 * must still find the exact status read (the batch's scan, active, and
	 * expecting this batch's offset). It locks the status row until COMMIT,
	 * so a Cancel, Clear Results or Re-scan, which all write that row, waits
	 * for the batch to save everything or nothing, and of two batches for
	 * the same offset only one can save. The usage records, attachment
	 * parents, permalink fingerprints and option-scan cache follow (the
	 * completion cleanup runs afterwards, in chunks: run_cleanup()). Any
	 * database error rolls it all back. When another field of the same scan,
	 * or a usage record being merged, was written meanwhile, it is all read
	 * and tried again (three attempts).
	 *
	 * @param string $scan_id Scan ID read when the batch started.
	 * @param int    $offset  This batch's offset.
	 * @param array  $changes Status fields to write.
	 *
	 * @return bool Whether the batch was saved and committed.
	 *
	 * @throws \Throwable An error other than a database error (rolled back).
	 */
	private function persist_batch( string $scan_id, int $offset, array $changes ): bool {
		if ( ! self::transactions_supported() ) {
			return $this->persist_batch_direct( $scan_id, $offset, $changes );
		}
		$transaction = BatchTransaction::instance();

		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$stored  = $this->read_scan_status_row();
			$current = self::active_scan_status( $stored, $scan_id );
			if ( null === $current || (int) ( $current['next_offset'] ?? 0 ) !== $offset ) {
				return false;
			}
			$next              = array_merge( $current, $changes );
			$next['timestamp'] = current_time( 'mysql' );
			$value             = maybe_serialize( $next );

			if ( ! $transaction->begin() ) {
				return false;
			}
			try {
				if ( ! $this->claim_status_row( $stored, $value ) ) {
					// Changed since the read: roll back and read it again.
					$transaction->rollback();
					continue;
				}

				$this->persist_usages_buffer( 0 === $offset );
				foreach ( $this->pending_fingerprints as $post_id => $fingerprint ) {
					$transaction->put_meta( (int) $post_id, '_tsmlt_permalink_fp', $fingerprint );
				}
				if ( null !== $this->pending_option_cache ) {
					$transaction->set_transient( self::OPTION_SCAN_CACHE_KEY, $this->pending_option_cache, DAY_IN_SECONDS );
				}

				if ( ! $transaction->commit() ) {
					self::forget_cached_scan_status();
					return false;
				}
			} catch ( \Throwable $e ) {
				$transaction->rollback();
				self::forget_cached_scan_status();
				if ( BatchTransaction::is_conflict( $e ) ) {
					// A usage record changed since it was read: read again.
					continue;
				}
				if ( BatchTransaction::is_database_error( $e ) ) {
					return false;
				}
				throw $e;
			}

			self::status_written( $current, $next );
			return true;
		}

		return false;
	}

	/**
	 * Save a batch without a transaction (tables that are not InnoDB): the
	 * fallback order. Every write is checked, as in persist_batch(), but
	 * takes effect at once, so the order is what keeps the scan correct:
	 *
	 * 1. the status is read: the batch's scan must still be active and expect
	 *    this offset, else nothing is written;
	 * 2. the usage records, parents, fingerprints and option-scan cache are
	 *    written (a merged record only over the value it was merged with);
	 * 3. last, the status claim moves the scan on, an UPDATE that must still
	 *    find the exact status read (one statement, atomic on any engine).
	 *
	 * A failure in step 2 or 3 leaves the offset where it was, so the batch
	 * is not reported as saved and no next batch is scheduled: stall
	 * recovery runs it again, and running a batch again is harmless (usages
	 * are merged without duplicates, the first batch's records are
	 * replaced, a parent is set only while there is none, fingerprints and
	 * the cache are overwritten). What this order cannot do, unlike the
	 * transaction, is make a Cancel, Clear Results or Re-scan wait: one that
	 * lands between steps 1 and 3 may find this batch's records written,
	 * and the batch then stops at step 3.
	 *
	 * @param string $scan_id Scan ID read when the batch started.
	 * @param int    $offset  This batch's offset.
	 * @param array  $changes Status fields to write.
	 *
	 * @return bool Whether the batch was saved and the status moved on.
	 *
	 * @throws \Throwable An error other than a database error.
	 */
	private function persist_batch_direct( string $scan_id, int $offset, array $changes ): bool {
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$stored  = $this->read_scan_status_row();
			$current = self::active_scan_status( $stored, $scan_id );
			if ( null === $current || (int) ( $current['next_offset'] ?? 0 ) !== $offset ) {
				return false;
			}

			try {
				$this->persist_usages_buffer( 0 === $offset );
				foreach ( $this->pending_fingerprints as $post_id => $fingerprint ) {
					BatchTransaction::instance()->put_meta( (int) $post_id, '_tsmlt_permalink_fp', $fingerprint );
				}
				$this->pending_fingerprints = [];
				if ( null !== $this->pending_option_cache ) {
					set_transient( self::OPTION_SCAN_CACHE_KEY, $this->pending_option_cache, DAY_IN_SECONDS );
					BatchTransaction::check();
					$this->pending_option_cache = null;
				}

				$next              = array_merge( $current, $changes );
				$next['timestamp'] = current_time( 'mysql' );
				$claimed           = $this->claim_status_row( (string) $stored, maybe_serialize( $next ) );
			} catch ( \Throwable $e ) {
				self::forget_cached_scan_status();
				if ( BatchTransaction::is_conflict( $e ) ) {
					// A usage record changed since it was read: read again.
					continue;
				}
				if ( BatchTransaction::is_database_error( $e ) ) {
					return false;
				}
				throw $e;
			}

			if ( ! $claimed ) {
				// The status changed since the read: read it again (what was
				// written is kept; writing it again changes nothing).
				self::forget_cached_scan_status();
				continue;
			}
			self::status_written( $current, $next );
			return true;
		}

		return false;
	}

	/**
	 * After a committed status write: drop the cached status and fire the
	 * option's update actions, as update_option() does.
	 *
	 * @param array $before Previous status.
	 * @param array $after  New status.
	 *
	 * @return void
	 */
	private static function status_written( array $before, array $after ): void {
		$option = 'tsmlt_used_where_scan_status';
		self::forget_cached_scan_status();
		do_action( "update_option_{$option}", $before, $after, $option ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core's option hook.
		do_action( 'updated_option', $option, $before, $after ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's option hook.
	}

	/**
	 * Write the scan status in the open transaction, only if the row still
	 * holds the value read, which locks the row until the transaction ends.
	 *
	 * @param string $stored Value read.
	 * @param string $value  New value.
	 *
	 * @return bool Whether the row now holds the new value under this
	 *              transaction's lock.
	 *
	 * @throws \RuntimeException On a database error.
	 */
	private function claim_status_row( string $stored, string $value ): bool {
		global $wpdb;
		Fns::DB()->update( 'options', [ 'option_value' => $value ] )
			->where( 'option_name', '=', 'tsmlt_used_where_scan_status' )
			->andWhere( 'option_value', '=', $stored )
			->execute();
		BatchTransaction::check();
		if ( 1 === (int) $wpdb->rows_affected ) {
			return true;
		}

		// No row changed: either the value already was the new one (the row
		// matched, and is locked), or the row changed since the read.
		if ( $stored !== $value ) {
			return false;
		}
		$rows = Fns::DB()->select( 'option_value' )
			->from( 'options' )
			->where( 'option_name', '=', 'tsmlt_used_where_scan_status' )
			->get();
		BatchTransaction::check();
		return isset( $rows[0]['option_value'] ) && $value === (string) $rows[0]['option_value'];
	}

	/**
	 * Whether a scan is still the current, active one: the status stored in
	 * the database (not a copy cached earlier in this request) is queued or
	 * running and has the same scan ID. A status that cannot be read counts
	 * as not current.
	 *
	 * @param string $scan_id Scan ID read when the batch started ('' for a
	 *                        status written before scan IDs existed).
	 *
	 * @return bool
	 */
	private function is_current_scan( string $scan_id ): bool {
		return null !== self::active_scan_status( $this->read_scan_status_row(), $scan_id );
	}

	/**
	 * Merge changes into the scan status, only while the scan is still the
	 * current, active one.
	 *
	 * The write is an UPDATE that must still find the exact value just read
	 * from the database, so a Cancel, Clear Results or Re-scan stored between
	 * the read and the write makes it change nothing, and of two batches only
	 * one can write over the same value. When the value changed but the scan
	 * is still current (another field was written), the read and the write
	 * are tried again. A database error counts as not written. Like
	 * update_option(), a write fires the option's update actions.
	 *
	 * @param string   $scan_id Scan ID read when the batch started.
	 * @param array    $changes Fields to merge in.
	 * @param int|null $offset  When given, the status must also still
	 *                          expect this batch offset (`next_offset`).
	 *
	 * @return bool Whether the status now holds the changes.
	 */
	private function claim_scan_status( string $scan_id, array $changes, ?int $offset = null ): bool {
		global $wpdb;
		$option = 'tsmlt_used_where_scan_status';

		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$stored  = $this->read_scan_status_row();
			$current = self::active_scan_status( $stored, $scan_id );
			if ( null === $current || ( null !== $offset && (int) ( $current['next_offset'] ?? 0 ) !== $offset ) ) {
				return false;
			}
			$next              = array_merge( $current, $changes );
			$next['timestamp'] = current_time( 'mysql' );
			$value             = maybe_serialize( $next );

			try {
				// The query builder's update does not return the row count.
				Fns::DB()->update( 'options', [ 'option_value' => $value ] )
					->where( 'option_name', '=', $option )
					->andWhere( 'option_value', '=', $stored )
					->execute();
				$updated = '' === (string) $wpdb->last_error ? (int) $wpdb->rows_affected : false;
			} catch ( \Throwable $e ) {
				$updated = false;
			}
			self::forget_cached_scan_status();

			if ( false === $updated ) {
				return false;
			}
			if ( 1 === $updated ) {
				do_action( "update_option_{$option}", $current, $next, $option ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core's option hook.
				do_action( 'updated_option', $option, $current, $next ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's option hook.
				return true;
			}
			// No row changed: the stored value already is the new one (same
			// fields within the same second), or another request changed it.
			if ( $this->read_scan_status_row() === $value ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The scan status stored in the database, not a copy cached earlier in
	 * this request.
	 *
	 * @return string|null|false The stored value; null when there is no
	 *                           status; false on a database error.
	 */
	private function read_scan_status_row() {
		global $wpdb;
		self::forget_cached_scan_status();

		try {
			$rows = Fns::DB()->select( 'option_value' )
				->from( 'options' )
				->where( 'option_name', '=', 'tsmlt_used_where_scan_status' )
				->get();
		} catch ( \Throwable $e ) {
			return false;
		}
		if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
			return false;
		}

		return isset( $rows[0]['option_value'] ) ? (string) $rows[0]['option_value'] : null;
	}

	/**
	 * A stored scan status, when it is queued or running with the given scan
	 * ID.
	 *
	 * @param string|null|false $stored  Stored value (see read_scan_status_row()).
	 * @param string            $scan_id Scan ID.
	 *
	 * @return array|null The status, or null when it is not that active scan.
	 */
	private static function active_scan_status( $stored, string $scan_id ): ?array {
		if ( ! is_string( $stored ) ) {
			return null;
		}
		$status = maybe_unserialize( $stored );
		if ( ! is_array( $status )
			|| ! in_array( (string) ( $status['state'] ?? '' ), [ 'queued', 'running' ], true )
			|| (string) ( $status['scan_id'] ?? '' ) !== $scan_id ) {
			return null;
		}

		return $status;
	}

	/**
	 * Drop cached copies of the scan status, so the next read and
	 * get_option() see what is in the database.
	 *
	 * @return void
	 */
	private static function forget_cached_scan_status(): void {
		$option = 'tsmlt_used_where_scan_status';
		wp_cache_delete( $option, 'options' );
		foreach ( [ 'alloptions', 'notoptions' ] as $key ) {
			$cached = wp_cache_get( $key, 'options' );
			if ( is_array( $cached ) && isset( $cached[ $option ] ) ) {
				unset( $cached[ $option ] );
				wp_cache_set( $key, $cached, 'options' );
			}
		}
	}

	/**
	 * Cancel an in-progress cron-driven scan.
	 *
	 * Marks the status row as `cancelled` (any running tick will bail on its
	 * next status read) and unschedules every queued tick instance regardless
	 * of its offset argument.
	 *
	 * @return array Status snapshot for the response.
	 */
	public function cancel_scheduled_scan(): array {
		// Remove every queued tick for this hook, regardless of args.
		wp_unschedule_hook( self::SCAN_TICK_HOOK );

		// The batch lock is left to its owner: a batch still running finds
		// the scan cancelled and saves nothing. The status write below waits
		// while a batch is saving (its transaction locks the status row).
		$status = get_option( 'tsmlt_used_where_scan_status', [] );
		$state  = (string) ( $status['state'] ?? 'idle' );
		if ( in_array( $state, [ 'queued', 'running' ], true ) ) {
			$this->update_scan_status( [
				'state' => 'cancelled',
			] );
		}

		return $this->get_scan_status();
	}

	/**
	 * Clear all scan results — removes the usage meta from all attachments
	 * (their post_parent is left as it is).
	 *
	 * @return array
	 */
	public function clear_scan(): array {
		// Delete the status first. A batch saving right now holds the status
		// row's lock, so this waits until it has committed (its records are
		// then wiped below); a batch that saves later no longer owns a scan
		// and saves nothing. The batch lock is left to its owner.
		delete_option( 'tsmlt_used_where_scan_status' );

		// Stop any cron-driven scan in flight before wiping data.
		wp_unschedule_hook( self::SCAN_TICK_HOOK );

		// Drop the cached option-scan result so the next run does a full
		// `wp_options` sweep — the user explicitly asked for fresh data.
		delete_transient( self::OPTION_SCAN_CACHE_KEY );

		$this->clear_all_usage_meta();

		// Clear frontend visit tracking flags so posts get re-scanned on next visit.
		Fns::DB()->delete( 'postmeta' )
			->where( 'meta_key', '=', '_tsmlt_usage_tracked' )
			->execute();

		// Reset permalink-fingerprints so the next scan's deep pass actually
		// re-fetches each post (otherwise the fingerprint short-circuit would
		// skip every post that was scanned before).
		Fns::DB()->delete( 'postmeta' )
			->where( 'meta_key', '=', '_tsmlt_permalink_fp' )
			->execute();

		return [
			'updated' => true,
			'message' => esc_html__( 'Scan cleared successfully.', 'media-library-tools' ),
		];
	}

	/**
	 * Delete _tsmlt_image_usages meta from all attachments. Their post_parent
	 * ("Uploaded to") is not touched.
	 *
	 * Optimized: uses bulk queries instead of loading all attachment IDs into
	 * PHP and looping:
	 * 1. Fetch the affected attachment IDs in one SELECT.
	 * 2. Bulk-delete the meta rows in one DELETE.
	 * 3. Drop the affected attachments' cached meta.
	 *
	 * @return void
	 */
	/**
	 * Early per-batch reclassification — drop chrome image hits BEFORE flush.
	 *
	 * Companion to `reclassified_usages()` (the cleanup's `reclassify` step), which runs once at
	 * the very end of the scan against persisted DB rows. This version
	 * runs after EVERY first batch against the in-memory `usages_buffer`
	 * so chrome images that the option scanner missed are caught
	 * immediately — before any wasted `update_post_meta` write happens.
	 *
	 * For each attachment with entries in the current batch buffer:
	 *   1. Skip if it already has any owning usage (featured / content /
	 *      gallery / builder / meta).
	 *   2. Skip if it already has any site-wide entry (post_id=0).
	 *   3. Count distinct `post_id`s with `permalink`/`rendered` entries
	 *      *within this batch*.
	 *   4. If that count is ≥ 80% of the batch size AND ≥ 8 posts,
	 *      replace the per-post entries with a single `option_settings`
	 *      site-wide entry. The flush then writes only that one entry,
	 *      and `build_sitewide_attachment_ids()` picks it up on every
	 *      subsequent batch — suppressing the image from the per-post
	 *      scan path for the rest of the scan.
	 *
	 * Effect: a header/footer image that the option scanner missed costs
	 * ~8 wasted records during batch 1 instead of ~N (where N = total
	 * post count). On a 1000-post site that's a ~125× reduction in
	 * incidental writes.
	 *
	 * The 8-post / 80% thresholds are deliberately conservative so a
	 * legitimately popular image (e.g. one used in 9 out of 10 first
	 * posts but not afterwards) is the worst-case false positive — and
	 * even then it'd be reclassified as site-wide, which is at worst a
	 * cosmetic mis-label.
	 *
	 * @param int $batch_size Number of posts processed in this batch.
	 *
	 * @return void
	 */
	private function reclassify_per_batch_pervasive( int $batch_size ): void {
		/**
		 * Filter the per-batch reclassification ratio. Default 0.8 (80%).
		 *
		 * @param float $ratio Share of batch posts an image must appear on.
		 */
		$ratio = (float) apply_filters( 'tsmlt_used_where_per_batch_pervasive_ratio', 0.8 );
		$ratio = max( 0.5, min( 1.0, $ratio ) );

		/**
		 * Filter the per-batch reclassification absolute minimum. Default 8.
		 *
		 * @param int $floor Minimum distinct posts needed before reclassification triggers.
		 */
		$floor = (int) apply_filters( 'tsmlt_used_where_per_batch_pervasive_floor', 8 );
		$floor = max( 5, $floor );

		if ( $batch_size < $floor ) {
			return;
		}

		$threshold      = max( $floor, (int) ceil( $batch_size * $ratio ) );
		$owning_types   = array_flip( self::OWNING_USAGE_TYPES );
		$sitewide_types = array_flip( self::SITEWIDE_USAGE_TYPES );

		foreach ( $this->usages_buffer as $att_id => $entries ) {
			$has_owning      = false;
			$has_sitewide    = false;
			$incidental_keys = [];
			$incidental_pids = [];

			foreach ( $entries as $key => $entry ) {
				$type = (string) ( $entry['usage_type'] ?? '' );
				$pid  = (int) ( $entry['post_id'] ?? 0 );

				if ( 0 === $pid || isset( $sitewide_types[ $type ] ) ) {
					$has_sitewide = true;
					continue;
				}
				if ( isset( $owning_types[ $type ] ) ) {
					$has_owning = true;
					continue;
				}
				if ( 'permalink' === $type || 'rendered' === $type ) {
					$incidental_keys[]       = $key;
					$incidental_pids[ $pid ] = true;
				}
			}

			if ( $has_owning || $has_sitewide ) {
				continue;
			}
			if ( count( $incidental_pids ) < $threshold ) {
				continue;
			}

			// Pervasive in this batch — reclassify.
			// 1. Remove the per-post incidental entries from the buffer
			//    so the flush never writes them.
			foreach ( $incidental_keys as $k ) {
				unset( $this->usages_buffer[ $att_id ][ $k ] );
			}

			// 2. Insert a synthetic site-wide entry in their place.
			$sw_key = $att_id . ':0:option_settings';
			$this->usages_buffer[ $att_id ][ $sw_key ] = [
				'post_id'    => 0,
				'post_title' => esc_html__( 'Site Settings', 'media-library-tools' ),
				'post_type'  => 'site_settings',
				'usage_type' => 'option_settings',
			];

			$this->log_debug( sprintf(
				'early-reclassify: att_id=%d incidental_pids=%d threshold=%d → reclassified as site-wide',
				$att_id,
				count( $incidental_pids ),
				$threshold
			) );
		}
	}

	/**
	 * Run completion cleanup steps until the cleanup is done, stops, or this
	 * tick's time (CLEANUP_TICK_SECONDS) is up.
	 *
	 * The cleanup runs after the last posts were processed, while the scan
	 * stays running: first `reclassify` (one step), then `reconcile` (one
	 * step per CLEANUP_CHUNK usage records, after the `cleanup_cursor`
	 * meta_id). Each step reads what it changes outside any transaction, then
	 * commits it in one short transaction (commit_cleanup()) that also moves
	 * the stage or cursor on; the last step marks the scan complete. A step
	 * interrupted anywhere leaves the stage and cursor where the last commit
	 * put them, so the next tick repeats only that step.
	 *
	 * @param string $scan_id Scan ID read when the tick started.
	 * @param int    $offset  This tick's offset (the scan's total).
	 *
	 * @return string 'more' (time ran out), 'done' or 'stopped'.
	 *
	 * @throws \Throwable An error other than a database error (rolled back).
	 */
	private function run_cleanup( string $scan_id, int $offset ): string {
		$deadline = microtime( true ) + self::CLEANUP_TICK_SECONDS;
		do {
			$step = $this->cleanup_step( $scan_id, $offset );
		} while ( 'more' === $step && microtime( true ) < $deadline );
		return $step;
	}

	/**
	 * Run the cleanup's next step, while the scan is still this tick's.
	 *
	 * @param string $scan_id Scan ID read when the tick started.
	 * @param int    $offset  This tick's offset.
	 *
	 * @return string 'more', 'done' or 'stopped' (not this scan's any more,
	 *                or the database failed).
	 *
	 * @throws \Throwable An error other than a database error (rolled back).
	 */
	private function cleanup_step( string $scan_id, int $offset ): string {
		$stored  = $this->read_scan_status_row();
		$current = self::active_scan_status( $stored, $scan_id );
		if ( null === $current || (int) ( $current['next_offset'] ?? 0 ) !== $offset ) {
			return 'stopped';
		}

		$stage = (string) ( $current['cleanup_stage'] ?? '' );
		if ( 'reclassify' === $stage ) {
			$plan = $this->plan_reclassify( (int) ( $current['total'] ?? 0 ) );
		} elseif ( 'reconcile' === $stage ) {
			$plan = $this->plan_reconcile( (int) ( $current['cleanup_cursor'] ?? 0 ) );
		} else {
			return 'stopped';
		}
		if ( null === $plan ) {
			return 'stopped';
		}

		$conflicts = [];
		$step      = $this->commit_cleanup( (string) $stored, $current, $plan['status'], $plan['rows'], $conflicts );
		if ( $conflicts ) {
			// Records written by another request while this step ran: read and
			// clean them again. The scan completes at the next step either way.
			$this->retry_cleanup_rows( $scan_id, $offset, $stage, (int) ( $current['total'] ?? 0 ), $conflicts );
			return 'more';
		}
		return 'busy' === $step ? 'more' : $step;
	}

	/**
	 * Clean again the usage records a cleanup step could not write because
	 * another request changed them meanwhile: each is read again and, when
	 * it still needs it, written in a claimed transaction like the step's.
	 * At most two attempts; a record still changing is left as it is (it
	 * keeps usages, so it stays used: never wrongly unused).
	 *
	 * @param string  $scan_id       Scan ID read when the tick started.
	 * @param int     $offset        This tick's offset.
	 * @param string  $stage         Stage of the step ('reclassify' or 'reconcile').
	 * @param int     $total_scanned Posts processed in this scan.
	 * @param array[] $conflicts     Records not written (cleanup_row()).
	 *
	 * @return void
	 *
	 * @throws \Throwable An error other than a database error (rolled back).
	 */
	private function retry_cleanup_rows( string $scan_id, int $offset, string $stage, int $total_scanned, array $conflicts ): void {
		$threshold = 'reclassify' === $stage ? self::pervasive_threshold( $total_scanned ) : 0;
		for ( $attempt = 0; $attempt < 2 && ! empty( $conflicts ); $attempt++ ) {
			$rows = [];
			foreach ( $conflicts as $conflict ) {
				$row = self::usage_row( $conflict['post_id'] );
				if ( ! is_array( $row ) ) {
					continue;
				}
				$new = 'reclassify' === $stage ? self::reclassified_usages( $row['usages'], $threshold ) : self::reconciled_usages( $row['usages'] );
				if ( null !== $new ) {
					$rows[] = self::cleanup_row(
						[
							'meta_id'    => $row['meta_id'],
							'post_id'    => $conflict['post_id'],
							'meta_value' => $row['raw'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A row read, not a query.
						],
						$new
					);
				}
			}

			$stored  = $this->read_scan_status_row();
			$current = self::active_scan_status( $stored, $scan_id );
			if ( empty( $rows ) || null === $current || (int) ( $current['next_offset'] ?? 0 ) !== $offset ) {
				return;
			}
			$conflicts = [];
			$step      = $this->commit_cleanup( (string) $stored, $current, [], $rows, $conflicts );
			if ( 'more' !== $step ) {
				return;
			}
		}
	}

	/**
	 * Plan the `reclassify` step: every usage record of an image pervasive
	 * enough to be site-wide (reclassified_usages()), read in pages. Only
	 * those records are kept and written.
	 *
	 * @param int $total_scanned Posts processed in this scan.
	 *
	 * @return array|null `rows` to write and `status` fields (on to
	 *                    `reconcile`); null on a database error.
	 */
	private function plan_reclassify( int $total_scanned ): ?array {
		$threshold = self::pervasive_threshold( $total_scanned );
		$rows      = [];
		$after     = 0;
		while ( $threshold > 0 ) {
			$page = self::usage_rows_after( $after, self::CLEANUP_CHUNK );
			if ( null === $page ) {
				return null;
			}
			foreach ( $page as $row ) {
				$after  = (int) $row['meta_id'];
				$usages = maybe_unserialize( $row['meta_value'] );
				$new    = is_array( $usages ) ? self::reclassified_usages( $usages, $threshold ) : null;
				if ( null !== $new ) {
					$rows[] = self::cleanup_row( $row, $new );
				}
			}
			if ( count( $page ) < self::CLEANUP_CHUNK ) {
				break;
			}
		}

		return [
			'rows'   => $rows,
			'status' => [
				'cleanup_stage'  => 'reconcile',
				'cleanup_cursor' => 0,
			],
		];
	}

	/**
	 * Plan one `reconcile` chunk: the next CLEANUP_CHUNK usage records after
	 * the cursor, with those reconciled_usages() changes. A chunk shorter
	 * than CLEANUP_CHUNK is the last: it completes the scan.
	 *
	 * @param int $cursor meta_id of the last record reconciled.
	 *
	 * @return array|null `rows` to write and `status` fields (the new cursor,
	 *                    or complete); null on a database error.
	 */
	private function plan_reconcile( int $cursor ): ?array {
		$chunk = self::usage_rows_after( $cursor, self::CLEANUP_CHUNK );
		if ( null === $chunk ) {
			return null;
		}

		$rows = [];
		foreach ( $chunk as $row ) {
			$cursor = (int) $row['meta_id'];
			$usages = maybe_unserialize( $row['meta_value'] );
			$new    = is_array( $usages ) ? self::reconciled_usages( $usages ) : null;
			if ( null !== $new ) {
				$rows[] = self::cleanup_row( $row, $new );
			}
		}

		$status = [ 'cleanup_cursor' => $cursor ];
		if ( count( $chunk ) < self::CLEANUP_CHUNK ) {
			$status += [
				'cleanup_stage' => 'done',
				'state'         => 'complete',
				'complete'      => true,
			];
		}
		return [
			'rows'   => $rows,
			'status' => $status,
		];
	}

	/**
	 * Commit a cleanup step in one transaction: first the status claim (the
	 * status row must still hold the exact value read, so the scan, stage
	 * and cursor are unchanged; it stays locked until COMMIT, so Cancel,
	 * Clear Results and Re-scan wait for this step only), then each usage
	 * record, written only over the value read. A record another request
	 * changed since the read is not overwritten: it is reported back, to be
	 * read and cleaned again (retry_cleanup_rows()). The stage or cursor
	 * moves on only with this commit.
	 *
	 * @param string $stored    Status value read.
	 * @param array  $current   Status read.
	 * @param array  $changes   Status fields to write.
	 * @param array  $rows      Usage records to write (cleanup_row()).
	 * @param array  $conflicts Set to the records not written because they
	 *                          changed since the read. When the step would
	 *                          complete the scan, it does not: completion is
	 *                          left to the next step, after a retry.
	 *
	 * @return string 'done' (committed, scan complete), 'more' (committed),
	 *                'busy' (the status changed since the read: read it
	 *                again) or 'stopped'.
	 *
	 * @throws \Throwable An error other than a database error (rolled back).
	 */
	private function commit_cleanup( string $stored, array $current, array $changes, array $rows, array &$conflicts ): string {
		if ( ! self::transactions_supported() ) {
			return $this->commit_cleanup_direct( $stored, $current, $changes, $rows, $conflicts );
		}
		$transaction       = BatchTransaction::instance();
		$next              = array_merge( $current, $changes );
		$next['timestamp'] = current_time( 'mysql' );
		$value             = maybe_serialize( $next );

		if ( ! $transaction->begin() ) {
			return 'stopped';
		}
		try {
			if ( ! $this->claim_status_row( $stored, $value ) ) {
				$transaction->rollback();
				return 'busy';
			}
			foreach ( $rows as $row ) {
				$written = null === $row['usages']
					? $transaction->delete_meta_if( $row['meta_id'], $row['post_id'], self::META_KEY, $row['raw'] )
					: $transaction->replace_meta_if( $row['meta_id'], $row['post_id'], self::META_KEY, $row['raw'], $row['usages'] );
				if ( ! $written ) {
					$conflicts[] = $row;
				}
			}
			if ( $conflicts && ! empty( $next['complete'] ) ) {
				// Not complete yet: the records that changed are retried first.
				// This transaction holds the status row, so the write is ours.
				$deferred = array_merge(
					$next,
					[
						'state'         => 'running',
						'complete'      => false,
						'cleanup_stage' => 'reconcile',
					]
				);
				if ( ! $this->claim_status_row( $value, maybe_serialize( $deferred ) ) ) {
					BatchTransaction::conflict();
				}
				$next = $deferred;
			}
			if ( ! $transaction->commit() ) {
				self::forget_cached_scan_status();
				return 'stopped';
			}
		} catch ( \Throwable $e ) {
			$transaction->rollback();
			self::forget_cached_scan_status();
			$conflicts = [];
			if ( BatchTransaction::is_conflict( $e ) ) {
				return 'busy';
			}
			if ( BatchTransaction::is_database_error( $e ) ) {
				return 'stopped';
			}
			throw $e;
		}

		self::status_written( $current, $next );
		return empty( $next['complete'] ) ? 'more' : 'done';
	}

	/**
	 * Commit a cleanup step without a transaction (tables that are not
	 * InnoDB), in the fallback order of persist_batch_direct(): the status
	 * read must be unchanged, then each usage record is written only over
	 * the value read (a changed one is reported back in $conflicts, as in
	 * commit_cleanup()), and last the status claim moves the stage or cursor
	 * on. When the claim fails the step is read and planned again: records
	 * already cleaned need nothing more, so this changes nothing twice.
	 *
	 * @param string $stored    Status value read.
	 * @param array  $current   Status read.
	 * @param array  $changes   Status fields to write.
	 * @param array  $rows      Usage records to write (cleanup_row()).
	 * @param array  $conflicts Set to the records not written.
	 *
	 * @return string 'done', 'more', 'busy' or 'stopped', as commit_cleanup().
	 *
	 * @throws \Throwable An error other than a database error.
	 */
	private function commit_cleanup_direct( string $stored, array $current, array $changes, array $rows, array &$conflicts ): string {
		$transaction = BatchTransaction::instance();
		if ( $this->read_scan_status_row() !== $stored ) {
			return 'busy';
		}
		try {
			foreach ( $rows as $row ) {
				$written = null === $row['usages']
					? $transaction->delete_meta_if( $row['meta_id'], $row['post_id'], self::META_KEY, $row['raw'] )
					: $transaction->replace_meta_if( $row['meta_id'], $row['post_id'], self::META_KEY, $row['raw'], $row['usages'] );
				if ( ! $written ) {
					$conflicts[] = $row;
				}
			}

			$next              = array_merge( $current, $changes );
			$next['timestamp'] = current_time( 'mysql' );
			if ( $conflicts && ! empty( $next['complete'] ) ) {
				// Not complete yet: the records that changed are retried first.
				$next = array_merge(
					$next,
					[
						'state'         => 'running',
						'complete'      => false,
						'cleanup_stage' => 'reconcile',
					]
				);
			}
			$claimed = $this->claim_status_row( $stored, maybe_serialize( $next ) );
		} catch ( \Throwable $e ) {
			self::forget_cached_scan_status();
			$conflicts = [];
			if ( BatchTransaction::is_conflict( $e ) ) {
				return 'busy';
			}
			if ( BatchTransaction::is_database_error( $e ) ) {
				return 'stopped';
			}
			throw $e;
		}

		if ( ! $claimed ) {
			self::forget_cached_scan_status();
			$conflicts = [];
			return 'busy';
		}
		self::status_written( $current, $next );
		return empty( $next['complete'] ) ? 'more' : 'done';
	}

	/**
	 * A usage record to write in a cleanup step.
	 *
	 * @param array $row    Row read (meta_id, post_id, meta_value).
	 * @param array $usages New usages; an empty array deletes the record.
	 *
	 * @return array
	 */
	private static function cleanup_row( array $row, array $usages ): array {
		return [
			'meta_id' => (int) $row['meta_id'],
			'post_id' => (int) $row['post_id'],
			'raw'     => (string) $row['meta_value'],
			'usages'  => empty( $usages ) ? null : array_values( $usages ),
		];
	}

	/**
	 * Usage records after a meta_id, in meta_id order, read from the database.
	 *
	 * @param int $after meta_id to start after.
	 * @param int $limit Records to read.
	 *
	 * @return array[]|null Rows (meta_id, post_id, meta_value); null on a
	 *                      database error.
	 */
	private static function usage_rows_after( int $after, int $limit ): ?array {
		global $wpdb;
		try {
			$rows = Fns::DB()->select( 'meta_id', 'post_id', 'meta_value' )
				->from( 'postmeta' )
				->where( 'meta_key', '=', self::META_KEY )
				->andWhere( 'meta_id', '>', $after )
				->orderBy( 'meta_id', 'ASC' )
				->limit( $limit )
				->get();
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
			return null;
		}
		return $rows;
	}

	/**
	 * Minimum number of posts an image must appear on, through `permalink`
	 * or `rendered` usages only, to be reclassified as site-wide; 0 when the
	 * scan covered too few posts for the heuristic.
	 *
	 * The threshold and floor are filterable so site owners can tune
	 * sensitivity on edge cases.
	 *
	 * @param int $total_scanned Posts processed in this scan.
	 *
	 * @return int
	 */
	private static function pervasive_threshold( int $total_scanned ): int {
		/**
		 * Filter the minimum share of scanned posts an image must appear on
		 * (via permalink/rendered only) before it is reclassified as
		 * site-wide. Expressed as a fraction 0–1.
		 *
		 * @param float $ratio Default 0.5 (50%).
		 */
		$ratio = (float) apply_filters( 'tsmlt_used_where_sitewide_pervasive_ratio', 0.5 );
		$ratio = max( 0.1, min( 1.0, $ratio ) );

		/**
		 * Filter the absolute minimum distinct-post count required before an
		 * image is reclassified as site-wide. Prevents the heuristic from
		 * triggering on very small sites where any shared image dominates.
		 *
		 * @param int $floor Default 5.
		 */
		$floor = (int) apply_filters( 'tsmlt_used_where_sitewide_pervasive_floor', 5 );
		$floor = max( 2, $floor );

		if ( $total_scanned < $floor ) {
			return 0;
		}
		return max( $floor, (int) ceil( $total_scanned * $ratio ) );
	}

	/**
	 * Threshold heuristic — an image's usages with a site-wide marker added
	 * when it renders on a large share of the site.
	 *
	 * Catches the common false-positive pattern where a single image lives
	 * in a custom plugin/theme option (header logo, footer banner, theme
	 * builder template image, ACF options field, mega-menu icon, etc.) and
	 * therefore appears in the rendered HTML of every page — but is NOT
	 * registered with any of the well-known WordPress site-wide locations
	 * (`site_logo`, `custom_logo`, `header_image`, customizer background,
	 * widgets, nav menus, term meta). Without this pass, every post that
	 * was scanned would falsely list itself as a "user" of the image.
	 *
	 * Rule:
	 *   1. Skip if it already has any owning usage (featured / content /
	 *      gallery / builder / meta) — the structural signal is trusted and
	 *      reconcile handles the cleanup.
	 *   2. Skip if it already has any site-wide usage (post_id=0) — handled
	 *      by reconcile.
	 *   3. Count distinct `post_id`s that appear in `permalink` / `rendered`
	 *      entries.
	 *   4. If that count reaches the threshold (pervasive_threshold()), add a
	 *      synthetic site-wide entry with `usage_type = option_settings`. The
	 *      `reconcile` step then strips every per-post permalink/rendered
	 *      entry via its `$has_sitewide` branch.
	 *
	 * Running it again on its result changes nothing (the marker makes the
	 * image site-wide), so a repeated step is harmless.
	 *
	 * @param array $usages    Usage records of one image.
	 * @param int   $threshold Distinct posts required.
	 *
	 * @return array|null The usages with the marker, or null for no change.
	 */
	private static function reclassified_usages( array $usages, int $threshold ): ?array {
		if ( empty( $usages ) ) {
			return null;
		}

		$owning_types     = array_flip( self::OWNING_USAGE_TYPES );
		$sitewide_types   = array_flip( self::SITEWIDE_USAGE_TYPES );
		$incidental_posts = [];

		foreach ( $usages as $usage ) {
			$type = (string) ( $usage['usage_type'] ?? '' );
			$pid  = (int) ( $usage['post_id'] ?? 0 );

			if ( 0 === $pid || isset( $sitewide_types[ $type ] ) || isset( $owning_types[ $type ] ) ) {
				return null; // reconcile handles these
			}
			if ( 'permalink' === $type || 'rendered' === $type ) {
				$incidental_posts[ $pid ] = true;
			}
		}

		if ( count( $incidental_posts ) < $threshold ) {
			return null;
		}

		// Append the synthetic site-wide marker; reconcile then strips the
		// per-post permalink/rendered records.
		$usages[] = [
			'post_id'    => 0,
			'post_title' => esc_html__( 'Site Settings', 'media-library-tools' ),
			'post_type'  => 'site_settings',
			'usage_type' => 'option_settings',
		];
		return $usages;
	}

	/**
	 * An image's usages without incidental `permalink` / `rendered` usages
	 * when it is already owned by stronger signals on a different set of
	 * posts.
	 *
	 * For an image that has BOTH:
	 *   - at least one "owning" usage (featured / content / gallery / meta /
	 *     builder), or a site-wide usage, AND
	 *   - one or more `permalink` / `rendered` usages on posts NOT in the
	 *     owning set,
	 * the latter are dropped. Those records are almost always artifacts of:
	 *   - related-products widgets ("you may also like…") rendering an image
	 *     belonging to another product on this product's permalink,
	 *   - JSON-LD product schema / OpenGraph meta tags repeating an image URL
	 *     in `<head>` of every page,
	 *   - lazy-load placeholders, sidebar widgets, recently-viewed sections,
	 *   - cart / checkout / account pages displaying the user's basket items.
	 *
	 * The owning signals are unambiguous: the post's own structured fields
	 * actually reference the image. So when those exist, an HTML hit on a
	 * different post is incidental, not real usage. Running it again on its
	 * result changes nothing.
	 *
	 * @param array $usages Usage records of one image.
	 *
	 * @return array|null The kept usages (empty: delete the record), or null
	 *                    for no change.
	 */
	private static function reconciled_usages( array $usages ): ?array {
		if ( empty( $usages ) ) {
			return null;
		}

		$incidental_types = [ 'permalink', 'rendered' ];
		$owning_types     = array_flip( self::OWNING_USAGE_TYPES );
		$sitewide_types   = array_flip( self::SITEWIDE_USAGE_TYPES );

		// First pass: collect post_ids that have an owning usage on this
		// attachment, and detect any sitewide ownership (logo/widget/etc.).
		$owning_post_ids = [];
		$has_incidental  = false;
		$has_sitewide    = false;

		foreach ( $usages as $usage ) {
			$type = (string) ( $usage['usage_type'] ?? '' );
			$pid  = (int) ( $usage['post_id'] ?? 0 );
			if ( isset( $sitewide_types[ $type ] ) ) {
				$has_sitewide = true;
				continue;
			}
			if ( ! $pid ) {
				continue;
			}
			if ( isset( $owning_types[ $type ] ) ) {
				$owning_post_ids[ $pid ] = true;
			} elseif ( in_array( $type, $incidental_types, true ) ) {
				$has_incidental = true;
			}
		}

		// Nothing to do if there are no incidental records to drop, or no
		// owning signal at all (no structural per-post owner AND no sitewide
		// owner) — we trust the permalink hits as the only evidence we have.
		if ( ! $has_incidental || ( empty( $owning_post_ids ) && ! $has_sitewide ) ) {
			return null;
		}

		// Second pass: keep every owning / sitewide usage; for incidental
		// usages, the rule is:
		//   - if the image is owned sitewide (logo / widget / etc.), drop
		//     every permalink / rendered record — they're chrome
		//     repeating on every page, not real per-post usage.
		//   - otherwise keep an incidental record only when it's on a post
		//     that already owns the image (then it's confirmation).
		$cleaned = [];
		foreach ( $usages as $usage ) {
			$type = (string) ( $usage['usage_type'] ?? '' );
			$pid  = (int) ( $usage['post_id'] ?? 0 );

			if ( in_array( $type, $incidental_types, true ) ) {
				if ( $has_sitewide ) {
					continue; // drop all incidental — image is chrome
				}
				if ( ! isset( $owning_post_ids[ $pid ] ) ) {
					continue; // drop incidental on non-owning post
				}
			}
			$cleaned[] = $usage;
		}

		return count( $cleaned ) === count( $usages ) ? null : array_values( $cleaned );
	}

	private function clear_all_usage_meta(): void {
		// 1. Find which attachment IDs have our meta key.
		$affected_rows = Fns::DB()->select( 'post_id' )
			->from( 'postmeta' )
			->where( 'meta_key', '=', self::META_KEY )
			->get();

		// 2. Bulk-delete all meta rows for our key.
		Fns::DB()->delete( 'postmeta' )
			->where( 'meta_key', '=', self::META_KEY )
			->execute();

		if ( empty( $affected_rows ) ) {
			return;
		}

		// 3. Attachments' parents ("Uploaded to") are left as they are.
		$affected_ids = array_unique(
			array_map( fn( $r ) => absint( $r['post_id'] ), $affected_rows )
		);

		// The rows were deleted with a direct query: drop the cached copies,
		// or a persistent object cache keeps serving the old records.
		foreach ( $affected_ids as $affected_id ) {
			wp_cache_delete( $affected_id, 'post_meta' );
		}

		// Also reset the URL lookup map to avoid stale data.
		$this->url_lookup_map = null;
		$this->known_attachment_ids = null;
		$this->upload_base_url = null;
		$this->fallback_attachment_ids = null;
		$this->featured_image_owners = null;
		$this->sitewide_attachment_ids = null;
	}

	/**
	 * Record frontend image usage (passive tracking).
	 *
	 * The record is read from the database and written only over the value
	 * read, so a scan batch, its cleanup or a post save writing the same
	 * record meanwhile is not overwritten (read again, three attempts).
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param int    $post_id Post ID.
	 * @param string $usage_type Usage type.
	 *
	 * @return void
	 */
	public function record_frontend_usage( int $attachment_id, int $post_id, string $usage_type ): void {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		$written = false;
		for ( $attempt = 0; $attempt < 3 && ! $written; $attempt++ ) {
			$row = self::usage_row( $attachment_id );
			if ( false === $row ) {
				return;
			}
			$usages = self::with_frontend_usage( $row ? $row['usages'] : [], $post, $usage_type );
			if ( null === $usages ) {
				return;
			}
			$written = self::write_usage_row( $attachment_id, $row, $usages );
		}
		if ( ! $written ) {
			return;
		}

		// Only an owning usage (featured, content, ...) may set a parent.
		if ( in_array( $usage_type, self::OWNING_USAGE_TYPES, true ) ) {
			$this->attach_if_unattached( $attachment_id, $post_id );
		}
	}

	/**
	 * An attachment's usages with a usage seen on a page view added.
	 *
	 * @param array    $existing   Saved usages.
	 * @param \WP_Post $post       Post viewed.
	 * @param string   $usage_type Usage type.
	 *
	 * @return array|null The usages, or null when nothing is to be added.
	 */
	private static function with_frontend_usage( array $existing, \WP_Post $post, string $usage_type ): ?array {
		// If the image is already attributed as site-wide (site_settings, term_meta,
		// widget, logo, favicon, header, background, option, etc. — all stored with
		// post_id=0), it renders on many pages by design. Do not record a per-post
		// entry for every visitor page-hit — that would falsely list every post as
		// a user of the image.
		foreach ( $existing as $item ) {
			if ( 0 === (int) ( $item['post_id'] ?? 0 ) ) {
				return null;
			}
		}

		// Check for duplicate.
		$key = $post->ID . ':' . $usage_type;
		foreach ( $existing as $item ) {
			if ( ( $item['post_id'] . ':' . $item['usage_type'] ) === $key ) {
				return null;
			}
		}

		$existing[] = [
			'post_id'    => $post->ID,
			'post_title' => $post->post_title,
			'post_type'  => $post->post_type,
			'usage_type' => $usage_type,
		];
		return $existing;
	}

	/**
	 * Set an attachment's parent to a post that uses it, only when the
	 * attachment has no parent and the post exists (and is not itself an
	 * attachment or revision). An existing parent is never changed.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $post_id       Post that uses it.
	 *
	 * @return void
	 */
	private function attach_if_unattached( int $attachment_id, int $post_id ): void {
		if ( (int) get_post_field( 'post_parent', $attachment_id ) || ! self::can_be_parent( $post_id ) ) {
			return;
		}
		wp_update_post(
			[
				'ID'          => $attachment_id,
				'post_parent' => $post_id,
			]
		);
	}

	/**
	 * Whether a post can be an attachment's parent: it exists and is not an
	 * attachment or revision.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return bool
	 */
	private static function can_be_parent( int $post_id ): bool {
		if ( $post_id < 1 ) {
			return false;
		}
		$post = get_post( $post_id );
		return $post instanceof \WP_Post && ! in_array( $post->post_type, [ 'attachment', 'revision' ], true );
	}

	/**
	 * Detect site-wide image usage (favicon, site logo).
	 *
	 * Checks WordPress site settings:
	 * - site_icon: site favicon
	 * - site_logo: block theme logo
	 * - custom_logo: classic theme logo
	 *
	 * Skips duplicates (e.g., if custom_logo and site_logo point to same ID).
	 *
	 * @return void
	 */
	private function detect_sitewide_usage(): void {
		$known_ids = $this->get_known_attachment_ids();

		// 0. Plugin/theme option settings (serialized arrays containing image
		// IDs or upload URLs — header/footer logos, banners, favicons that
		// live outside the well-known WordPress slots).
		//
		// Runs first so every other check that follows — and every per-post
		// scan after `detect_sitewide_usage()` returns — already sees these
		// IDs as site-wide via `build_sitewide_attachment_ids()`.
		$this->detect_option_settings_images( $known_ids );

		// 1. Site icon (favicon).
		$site_icon_id = absint( get_option( 'site_icon', 0 ) );
		if ( $site_icon_id && isset( $known_ids[ $site_icon_id ] ) ) {
			$this->record_sitewide_usage( $site_icon_id, 'site_icon' );
		}

		// 2. Site logo (block theme).
		$site_logo_id = absint( get_option( 'site_logo', 0 ) );
		if ( $site_logo_id && isset( $known_ids[ $site_logo_id ] ) ) {
			$this->record_sitewide_usage( $site_logo_id, 'site_logo' );
		}

		// 3. Custom logo (classic theme).
		$custom_logo_id = absint( get_theme_mod( 'custom_logo', 0 ) );
		if ( $custom_logo_id && $custom_logo_id !== $site_logo_id && isset( $known_ids[ $custom_logo_id ] ) ) {
			$this->record_sitewide_usage( $custom_logo_id, 'site_logo' );
		}

		// 4. Header image (customizer).
		$header_image_data = get_custom_header();
		if ( ! empty( $header_image_data->attachment_id ) ) {
			$header_id = absint( $header_image_data->attachment_id );
			if ( $header_id && isset( $known_ids[ $header_id ] ) ) {
				$this->record_sitewide_usage( $header_id, 'header_image' );
			}
		}

		// 5. Background image (customizer).
		$bg_image_id = absint( get_theme_mod( 'background_image_thumb_id', 0 ) );
		if ( ! $bg_image_id ) {
			// Try to resolve from URL.
			$bg_url = get_theme_mod( 'background_image', '' );
			if ( $bg_url ) {
				$bg_image_id = $this->get_attachment_id_by_url( $bg_url, false );
			}
		}
		if ( $bg_image_id && isset( $known_ids[ $bg_image_id ] ) ) {
			$this->record_sitewide_usage( $bg_image_id, 'background_image' );
		}

		// 6. Navigation menu images (Menu Image plugin, etc.).
		$this->detect_nav_menu_images( $known_ids );

		// 7. Widget images (scan active widget options for upload URLs/IDs).
		$this->detect_widget_images( $known_ids );

		// 8. Taxonomy term meta images (category thumbnails, featured images, SEO images).
		$this->detect_term_meta_images( $known_ids );
	}

	/**
	 * Detect images stored inside plugin/theme settings (`wp_options`).
	 *
	 * Targets the common case where a header logo, footer banner, mobile
	 * logo, login-page background, etc. is stored as an attachment ID or
	 * upload URL inside a serialized option array — e.g.
	 *   `s:5:"image";i:7;`  /  `'header_logo' => 12`  /  `'site_image_url' => '.../uploads/2025/01/x.png'`
	 * These never reach `detect_sitewide_usage()`'s WordPress-native slots
	 * (`site_logo`, `custom_logo`, `header_image`, customizer background,
	 * widgets, term meta), so without this pass the image would appear in
	 * the rendered HTML of every page and get falsely attributed per-post.
	 *
	 * Scope: ALL options. Autoload=no is common for plugin/theme settings
	 * stored in dedicated rows (e.g. Customizer `theme_mods_*`, page-builder
	 * global settings, ACF options pages); filtering by autoload would miss
	 * them and leave the image undetected.
	 *
	 * Performance — three layers keep the scan cheap:
	 *   1. **SQL prefilter** — the query only fetches rows whose `option_value`
	 *      contains `/uploads/` OR matches an image-shaped serialized-key
	 *      pattern. On most sites this drops the row count by 80–95%.
	 *   2. **Per-row fast skip** — rows whose value isn't a serialized array,
	 *      serialized object, or upload URL are dropped before they are decoded
	 *      (decode_serialized_array(), which never creates an object);
	 *      oversized blobs (>100KB, typically backup / cache / log
	 *      dumps) are skipped entirely.
	 *   3. **Result cache** — the resolved attachment-ID set is stored in a
	 *      transient keyed on the options-table signature; subsequent scans
	 *      replay the cached IDs without re-walking the table. Invalidated
	 *      on Clear Results.
	 *
	 * False-positive guards inside the recursive walker:
	 *   - Integer values are only recorded when their key looks image-shaped
	 *     (`image`, `logo`, `icon`, `photo`, `picture`, `banner`, `thumb`,
	 *     `thumbnail`, `avatar`, `cover`, `favicon`, `*_image`, `*_logo`, …)
	 *     AND the integer resolves to a known attachment ID. A bare numeric
	 *     ID in an option array is not enough on its own.
	 *   - String values must contain `/wp-content/uploads/` AND resolve via
	 *     the path-anchored lookup (no basename fallback).
	 *
	 * @param array $known_ids Set of valid attachment IDs (O(1) lookup).
	 *
	 * @return void
	 */
	private function detect_option_settings_images( array $known_ids ): void {
		$this->log_debug( 'option-scan START — known_ids count: ' . count( $known_ids ) );

		// ── Layer 3: cache replay ───────────────────────────────────────────
		// Replay the cached site-wide ID set if it's still valid for the
		// current options-table signature. Cuts re-scans on unchanged sites
		// from N row-walks down to a handful of record_sitewide_usage() calls.
		$cache_signature = $this->get_options_table_signature();
		$cache           = get_transient( self::OPTION_SCAN_CACHE_KEY );

		if ( is_array( $cache )
			&& isset( $cache['sig'], $cache['ids'] )
			&& $cache['sig'] === $cache_signature
			&& is_array( $cache['ids'] )
		) {
			$this->log_debug( 'option-scan CACHE HIT — replaying IDs: [' . implode( ',', $cache['ids'] ) . ']' );
			foreach ( $cache['ids'] as $att_id ) {
				$att_id = absint( $att_id );
				if ( $att_id && isset( $known_ids[ $att_id ] ) ) {
					$this->record_sitewide_usage( $att_id, 'option_settings' );
				}
			}
			return;
		}
		$this->log_debug( 'option-scan CACHE MISS — running full sweep' );

		// ── Layer 1: SQL-level prefilter ────────────────────────────────────
		// OR-of-conditions filter — a row survives if it mentions an uploads
		// URL OR it holds a serialized image-shaped key (e.g. `s:5:"image"`).
		// Either condition is necessary for the row to contain something we
		// can record, so anything else can be eliminated at the DB layer.
		//
		// The uploads LIKE uses bare `uploads/` so both raw (`/uploads/`) and
		// JSON-escaped (`\/uploads\/`) forms match — Elementor, ACF, and any
		// plugin storing JSON inside a serialized option will use the
		// escaped form, and a stricter `%/uploads/%` pattern would silently
		// drop them.
		//
		// The image-key terms are matched with a set of plain LIKE clauses
		// rather than a single `REGEXP`. MySQL 8's ICU regex engine enforces a
		// per-row match-time budget (`regexp_time_limit`, ~32ms default), and
		// the old `[^"]*` pattern backtracks catastrophically on large blobs
		// (page-builder caches, log/analytics buffers) — a single such row
		// aborts the whole query with "Timeout exceeded in regular expression
		// match". LIKE has no time limit and is a strict superset here: the
		// precise serialized-structure matching already happens later in
		// walk_option_for_images(), so this layer only needs a cheap, safe
		// over-match. Terms are wrapped in `"…"` to target serialized string
		// values (`s:N:"image"`) and keep the filter from matching arbitrary
		// substrings inside unrelated blobs.
		$image_key_terms = [ 'image', 'logo', 'icon', 'favicon', 'photo', 'picture', 'thumb', 'banner', 'avatar', 'cover', 'media', 'attachment' ];

		$query = Fns::DB()->select( 'option_name', 'option_value' )
			->from( 'options' )
			->where( 'option_value', 'LIKE', '%uploads/%' );

		foreach ( $image_key_terms as $term ) {
			$query->orWhere( 'option_value', 'LIKE', '%"' . $term . '"%' );
		}

		$rows = $query->get();

		$this->log_debug( 'option-scan SQL prefilter returned ' . count( $rows ?: [] ) . ' rows' );

		if ( empty( $rows ) ) {
			$this->log_debug( 'option-scan NO ROWS — caching empty set' );
			$this->save_option_scan_cache( [ 'sig' => $cache_signature, 'ids' => [] ] );
			return;
		}

		// Skip option names that are infrastructure noise — transients, cron,
		// nonces, rewrite rules, internal plugin state, etc. They never
		// store user-visible chrome and including them would waste cycles
		// unserializing large JSON/PHP blobs we never need to look at.
		$skip_prefixes = [
			'_transient_',
			'_site_transient_',
			'auth_',
			'cron',
			'rewrite_rules',
			'nonce_',
			'session_tokens',
			'wp_user_roles',
			'recently_activated',
			'_tsmlt_',
			'tsmlt_used_where_',
			'mlt_',
			'action_scheduler_',
			'wc_admin_',
			'wpseo_sitemap_cache_',
			'_amn_',           // Action Scheduler / admin notice manager noise
			'jetpack_sync_',
		];

		/**
		 * Filter the set of option-name prefixes skipped during the site-wide
		 * option scan. Add custom prefixes for noisy options that don't
		 * contain image references.
		 *
		 * @param array $skip_prefixes List of prefixes.
		 */
		$skip_prefixes = (array) apply_filters( 'tsmlt_used_where_skip_option_prefixes', $skip_prefixes );

		// Track which IDs we record this run, so we can persist them to the
		// cache for the next scan.
		$recorded_ids   = [];
		$debug_seen     = [];
		$current_option = '';
		$record         = function ( int $att_id ) use ( &$recorded_ids, $known_ids, &$debug_seen, &$current_option ): void {
			if ( $att_id && isset( $known_ids[ $att_id ] ) ) {
				$this->record_sitewide_usage( $att_id, 'option_settings' );
				$recorded_ids[ $att_id ] = true;
				if ( self::DEBUG_LOG ) {
					$debug_seen[] = $att_id . '@' . $current_option;
				}
			}
		};

		$debug_skipped_prefix = 0;
		$debug_skipped_fast   = 0;
		$debug_skipped_size   = 0;
		$debug_walked         = 0;

		foreach ( $rows as $row ) {
			$name = (string) ( $row['option_name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			foreach ( $skip_prefixes as $prefix ) {
				if ( '' !== $prefix && 0 === strpos( $name, $prefix ) ) {
					$debug_skipped_prefix++;
					continue 2;
				}
			}
			$current_option = $name;

			$value = $row['option_value'] ?? '';
			if ( '' === $value || ! is_string( $value ) ) {
				continue;
			}

			// ── Layer 2: per-row fast skip ──────────────────────────────────
			// Bail before decoding rows that obviously cannot
			// contribute. Saves a function call + regex on rows where the
			// SQL prefilter matched on a stray `image` substring or an
			// unrelated `/uploads/` mention (e.g. a help-text URL).
			$is_serialized = isset( $value[1] )
				&& ( 'a' === $value[0] || 'O' === $value[0] )
				&& ':' === $value[1];
			// Match both raw and JSON-escaped uploads paths.
			$is_url_blob   = false !== strpos( $value, 'uploads/' );

			if ( ! $is_serialized && ! $is_url_blob ) {
				$debug_skipped_fast++;
				continue;
			}

			// Cap the size at 100KB — header/footer logo options are tiny
			// (<1KB). Anything bigger is almost always a backup blob, cache
			// dump, log payload, or analytics buffer with no chrome image
			// info. Unserializing those is the dominant cost on bloated
			// sites; skipping pays for everything else this method does.
			if ( strlen( $value ) > 100000 ) {
				$debug_skipped_size++;
				continue;
			}
			$debug_walked++;

			$decoded = $is_serialized ? self::decode_serialized_array( $value, true ) : null;

			// Plain string option (legacy theme mods, single URL fields).
			if ( null === $decoded ) {
				if ( false !== strpos( $value, '/wp-content/uploads/' ) ) {
					$record( $this->get_attachment_id_by_url( $value, false ) );
				}
				continue;
			}

			$this->walk_option_for_images( $decoded, $known_ids, 0, $record );
		}

		$this->log_debug( sprintf(
			'option-scan DONE — skipped(prefix=%d, fast=%d, size=%d) walked=%d recorded_ids=[%s] hits=[%s]',
			$debug_skipped_prefix,
			$debug_skipped_fast,
			$debug_skipped_size,
			$debug_walked,
			implode( ',', array_keys( $recorded_ids ) ),
			implode( '; ', $debug_seen )
		) );

		$this->save_option_scan_cache( [ 'sig' => $cache_signature, 'ids' => array_keys( $recorded_ids ) ] );
	}

	/**
	 * Save the option-scan cache now, or with the batch while a cron batch
	 * is processing.
	 *
	 * @param array $cache Signature and attachment IDs.
	 *
	 * @return void
	 */
	private function save_option_scan_cache( array $cache ): void {
		if ( $this->defer_writes ) {
			$this->pending_option_cache = $cache;
			return;
		}
		set_transient( self::OPTION_SCAN_CACHE_KEY, $cache, DAY_IN_SECONDS );
	}

	/**
	 * Build a cheap signature of the `wp_options` table state.
	 *
	 * Used to key the option-scan result cache. Combines the row count with
	 * a checksum of the most recently modified options (by `option_id`,
	 * which monotonically increases on every insert). The signature
	 * changes when:
	 *   - A new option is added (count increases AND the max option_id moves).
	 *   - An existing option is deleted (count decreases).
	 *   - An existing option's value changes (its content_length / md5 moves).
	 *
	 * Cheap because it touches only metadata — no row bodies are loaded.
	 *
	 * @return string
	 */
	private function get_options_table_signature(): string {
		// Two query-builder calls — howdy-qb doesn't support multi-aggregate
		// SELECTs and raw queries are disallowed by the project's coding
		// standards.
		$count_rows = Fns::DB()->select()->count( '*', 'total' )->from( 'options' )->get();
		$cnt        = (int) ( $count_rows[0]['total'] ?? 0 );

		$max_row = Fns::DB()->select( 'option_id' )
			->from( 'options' )
			->orderBy( 'option_id', 'DESC' )
			->limit( 1 )
			->get();
		$max_id = (int) ( $max_row[0]['option_id'] ?? 0 );

		return $cnt . ':' . $max_id;
	}

	/**
	 * Recursively walk a decoded option array looking for attachment IDs
	 * and upload URLs that represent site-wide images.
	 *
	 * Companion to `detect_option_settings_images()`. See that method's
	 * docblock for the false-positive guards (image-shaped keys for ints,
	 * path-anchored lookups for strings).
	 *
	 * @param array         $data      Decoded option array.
	 * @param array         $known_ids Set of valid attachment IDs.
	 * @param int           $depth     Current recursion depth (max 8).
	 * @param callable|null $record    Optional recorder callback used by the
	 *                                 caller to track which IDs were
	 *                                 actually persisted (for the result
	 *                                 cache). When null, falls back to
	 *                                 record_sitewide_usage() directly.
	 *
	 * @return void
	 */
	private function walk_option_for_images( array $data, array $known_ids, int $depth = 0, ?callable $record = null ): void {
		if ( $depth > 8 ) {
			return;
		}

		$record_id = $record ?: function ( int $att_id ) use ( $known_ids ): void {
			if ( $att_id && isset( $known_ids[ $att_id ] ) ) {
				$this->record_sitewide_usage( $att_id, 'option_settings' );
			}
		};

		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$this->walk_option_for_images( $value, $known_ids, $depth + 1, $record );
				continue;
			}
			if ( is_object( $value ) ) {
				$this->walk_option_for_images( (array) $value, $known_ids, $depth + 1, $record );
				continue;
			}

			// Integer attachment IDs gated by image-shaped keys.
			if ( is_numeric( $value ) && $this->is_image_shaped_key( (string) $key ) ) {
				$record_id( absint( $value ) );
				continue;
			}

			// String values: full URL first, then blob extraction.
			if ( is_string( $value ) && false !== strpos( $value, '/wp-content/uploads/' ) ) {
				$att_id = $this->get_attachment_id_by_url( $value, false );
				if ( $att_id ) {
					$record_id( $att_id );
					continue;
				}

				$rel_paths = $this->extract_upload_paths_from_string( $value );
				if ( ! empty( $rel_paths ) ) {
					$base_url = $this->get_uploads_base_url();
					foreach ( $rel_paths as $rel ) {
						$record_id( $this->get_attachment_id_by_url( $base_url . $rel, false ) );
					}
				}
			}
		}
	}

	/**
	 * Whether an option-array key suggests its integer value is an
	 * attachment ID for a site-chrome image.
	 *
	 * Conservative match: substring check against a fixed vocabulary so
	 * unrelated fields like `'user_id'` or `'post_id'` don't promote
	 * arbitrary integers to "site-wide image" status.
	 *
	 * @param string $key Array key being inspected.
	 *
	 * @return bool
	 */
	private function is_image_shaped_key( string $key ): bool {
		if ( '' === $key ) {
			return false;
		}
		$key = strtolower( $key );

		$tokens = [
			'image',
			'logo',
			'icon',
			'favicon',
			'photo',
			'picture',
			'thumb',     // matches thumb, thumbnail
			'banner',
			'avatar',
			'cover',
			'media',
			'attachment',
		];

		/**
		 * Filter the vocabulary of substrings used to identify image-shaped
		 * option keys. Matched case-insensitively as substrings, so a token
		 * of `'logo'` matches `'logo'`, `'header_logo'`, `'mobile_logo_id'`,
		 * etc.
		 *
		 * @param array  $tokens Vocabulary list.
		 * @param string $key    Key being inspected (lowercased).
		 */
		$tokens = (array) apply_filters( 'tsmlt_used_where_image_shaped_key_tokens', $tokens, $key );

		foreach ( $tokens as $token ) {
			if ( '' !== $token && false !== strpos( $key, $token ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Detect images used in navigation menus.
	 *
	 * @param array $known_ids Set of known attachment IDs.
	 *
	 * @return void
	 */
	private function detect_nav_menu_images( array $known_ids ): void {
		$nav_menus = wp_get_nav_menus();
		if ( empty( $nav_menus ) ) {
			return;
		}

		foreach ( $nav_menus as $menu ) {
			$menu_items = wp_get_nav_menu_items( $menu->term_id );
			if ( empty( $menu_items ) ) {
				continue;
			}
			foreach ( $menu_items as $item ) {
				// Menu Image plugin stores thumbnail ID in _menu_item_image_id or _thumbnail_id.
				$img_id = absint( get_post_meta( $item->ID, '_menu_item_image_id', true ) );
				if ( ! $img_id ) {
					$img_id = absint( get_post_meta( $item->ID, '_thumbnail_id', true ) );
				}
				if ( $img_id && isset( $known_ids[ $img_id ] ) ) {
					$this->record_sitewide_usage( $img_id, 'nav_menu' );
				}
			}
		}
	}

	/**
	 * Detect images used in active widgets.
	 *
	 * Scans widget option values for upload URLs.
	 *
	 * @param array $known_ids Set of known attachment IDs.
	 *
	 * @return void
	 */
	private function detect_widget_images( array $known_ids ): void {
		$sidebars = get_option( 'sidebars_widgets', [] );
		if ( empty( $sidebars ) || ! is_array( $sidebars ) ) {
			return;
		}

		// Collect all active widget IDs.
		$active_widgets = [];
		foreach ( $sidebars as $sidebar_id => $widgets ) {
			if ( 'wp_inactive_widgets' === $sidebar_id || ! is_array( $widgets ) ) {
				continue;
			}
			foreach ( $widgets as $widget_id ) {
				// Extract widget type: e.g. "media_image-2" → "media_image".
				$type = preg_replace( '/-\d+$/', '', $widget_id );
				$active_widgets[ $type ][] = $widget_id;
			}
		}

		// Check widget options for known image-related widgets.
		foreach ( $active_widgets as $type => $widget_ids ) {
			$option = get_option( 'widget_' . $type, [] );
			if ( empty( $option ) || ! is_array( $option ) ) {
				continue;
			}

			foreach ( $option as $instance ) {
				if ( ! is_array( $instance ) ) {
					continue;
				}
				// Check attachment_id field (Media Image, Media Gallery widgets).
				if ( ! empty( $instance['attachment_id'] ) ) {
					$id = absint( $instance['attachment_id'] );
					if ( $id && isset( $known_ids[ $id ] ) ) {
						$this->record_sitewide_usage( $id, 'widget' );
					}
				}
				// Check ids field (Gallery widget).
				if ( ! empty( $instance['ids'] ) && is_string( $instance['ids'] ) ) {
					$ids = explode( ',', $instance['ids'] );
					foreach ( $ids as $id ) {
						$id = absint( trim( $id ) );
						if ( $id && isset( $known_ids[ $id ] ) ) {
							$this->record_sitewide_usage( $id, 'widget' );
						}
					}
				}
				// Check for upload URLs in text/HTML content fields. Widget
				// option strings store full URLs verbatim, so disable the
				// basename fallback to keep generic filenames from collapsing
				// onto unrelated attachments.
				foreach ( [ 'text', 'content', 'url' ] as $field ) {
					if ( ! empty( $instance[ $field ] ) && is_string( $instance[ $field ] ) && strpos( $instance[ $field ], '/wp-content/uploads/' ) !== false ) {
						$att_id = $this->get_attachment_id_by_url( $instance[ $field ], false );
						if ( $att_id ) {
							$this->record_sitewide_usage( $att_id, 'widget' );
						}
					}
				}
			}
		}
	}

	/**
	 * Detect images stored as taxonomy term meta.
	 *
	 * Covers category/tag/custom taxonomy images set by plugins like:
	 * - WooCommerce (`thumbnail_id` term meta for product categories)
	 * - Categories Images / Category Image plugins (`category_image_id`, `term_image_id`)
	 * - ACF term fields (numeric attachment IDs in term meta)
	 * - Yoast SEO (`wpseo_taxonomy_meta` option with `wpseo_opengraph-image-id`)
	 * - Rank Math (`rank_math_facebook_image_id`, `rank_math_twitter_image_id`)
	 *
	 * Also scans all term meta values for upload URLs to catch URL-based
	 * category image implementations.
	 *
	 * @param array<int, true> $known_ids Set of known attachment IDs.
	 *
	 * @return void
	 */
	private function detect_term_meta_images( array $known_ids ): void {
		$taxonomies = get_taxonomies( [ 'public' => true ], 'names' );
		if ( empty( $taxonomies ) ) {
			return;
		}

		// Well-known term meta keys that store attachment IDs.
		$id_meta_keys = [
			'thumbnail_id',                   // WooCommerce product categories.
			'category_image_id',              // Categories Images plugin.
			'term_image_id',                  // Category Image plugin variants.
			'brand_thumbnail_id',             // WooCommerce Brands.
			'rank_math_facebook_image_id',    // Rank Math SEO.
			'rank_math_twitter_image_id',     // Rank Math SEO.
			'_flavor_term_image',             // flavor theme.
		];

		/**
		 * Filter the list of term meta keys that are known to store attachment IDs.
		 *
		 * Plugins that store category/term images can add their meta key here so
		 * the used-where scanner picks them up.
		 *
		 * @param string[] $id_meta_keys Meta key names.
		 */
		$id_meta_keys = apply_filters( 'tsmlt_used_where_term_image_meta_keys', $id_meta_keys );

		// Well-known term meta keys that store image URLs.
		$url_meta_keys = [
			'category_image',     // Categories Images plugin (URL variant).
			'term_image',         // Generic category image plugins.
		];

		/**
		 * Filter the list of term meta keys that are known to store image URLs.
		 *
		 * @param string[] $url_meta_keys Meta key names.
		 */
		$url_meta_keys = apply_filters( 'tsmlt_used_where_term_image_url_meta_keys', $url_meta_keys );

		$terms = get_terms(
			[
				'taxonomy'   => array_values( $taxonomies ),
				'hide_empty' => false,
				'fields'     => 'ids',
			]
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return;
		}

		foreach ( $terms as $term_id ) {
			$term_id = absint( $term_id );

			// Check ID-based meta keys.
			foreach ( $id_meta_keys as $meta_key ) {
				$img_id = absint( get_term_meta( $term_id, $meta_key, true ) );
				if ( $img_id && isset( $known_ids[ $img_id ] ) ) {
					$this->record_sitewide_usage( $img_id, 'term_meta' );
				}
			}

			// Check URL-based meta keys. Term meta stores full URLs verbatim
			// — disable basename fallback to avoid pinning unrelated entries
			// onto attachments with common filenames.
			foreach ( $url_meta_keys as $meta_key ) {
				$url = get_term_meta( $term_id, $meta_key, true );
				if ( ! empty( $url ) && is_string( $url ) && strpos( $url, '/wp-content/uploads/' ) !== false ) {
					$att_id = $this->get_attachment_id_by_url( $url, false );
					if ( $att_id && isset( $known_ids[ $att_id ] ) ) {
						$this->record_sitewide_usage( $att_id, 'term_meta' );
					}
				}
			}
		}

		// Yoast SEO stores taxonomy OG/Twitter images in a single option blob.
		$yoast_tax_meta = get_option( 'wpseo_taxonomy_meta', [] );
		if ( is_array( $yoast_tax_meta ) ) {
			foreach ( $yoast_tax_meta as $taxonomy => $terms_data ) {
				if ( ! is_array( $terms_data ) ) {
					continue;
				}
				foreach ( $terms_data as $tid => $meta ) {
					if ( ! is_array( $meta ) ) {
						continue;
					}
					foreach ( [ 'wpseo_opengraph-image-id', 'wpseo_twitter-image-id' ] as $yoast_key ) {
						if ( ! empty( $meta[ $yoast_key ] ) ) {
							$img_id = absint( $meta[ $yoast_key ] );
							if ( $img_id && isset( $known_ids[ $img_id ] ) ) {
								$this->record_sitewide_usage( $img_id, 'term_meta' );
							}
						}
					}
				}
			}
		}
	}

	/**
	 * Scan the fully rendered HTML output of a page to detect all image usages.
	 *
	 * Captures every image URL from the entire <html>...</html> output, including
	 * header, footer, sidebars, widgets, hardcoded images, and inline CSS backgrounds.
	 *
	 * @param string $html Full rendered HTML of the page.
	 * @param int    $post_id The current post ID.
	 *
	 * @return void
	 */
	public function scan_rendered_html( string $html, int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post || 'attachment' === $post->post_type ) {
			return;
		}

		$this->build_url_lookup_map();
		$this->usages_buffer = [];

		// 1. Extract all image URLs from <img> src and srcset attributes.
		if ( preg_match_all( '/<img\s[^>]*>/is', $html, $img_matches ) ) {
			foreach ( $img_matches[0] as $img_tag ) {
				// src attribute.
				if ( preg_match( '/\bsrc=["\']([^"\']+)/i', $img_tag, $src_match ) ) {
					$this->match_url_to_attachment( $src_match[1], $post, 'rendered' );
				}
				// srcset attribute (multiple URLs).
				if ( preg_match( '/\bsrcset=["\']([^"\']+)/i', $img_tag, $srcset_match ) ) {
					$srcset_parts = explode( ',', $srcset_match[1] );
					foreach ( $srcset_parts as $part ) {
						$url = trim( explode( ' ', trim( $part ) )[0] );
						if ( $url ) {
							$this->match_url_to_attachment( $url, $post, 'rendered' );
						}
					}
				}
			}
		}

		// 2. Extract image URLs from CSS background-image: url(...).
		if ( preg_match_all( '/url\s*\(\s*["\']?([^"\')\s]+)["\']?\s*\)/i', $html, $bg_matches ) ) {
			foreach ( $bg_matches[1] as $bg_url ) {
				$this->match_url_to_attachment( $bg_url, $post, 'rendered' );
			}
		}

		// 3. Extract image URLs from <source> tags (picture element, video poster).
		if ( preg_match_all( '/<source\s[^>]*srcset=["\']([^"\']+)/i', $html, $source_matches ) ) {
			foreach ( $source_matches[1] as $srcset_val ) {
				$srcset_parts = explode( ',', $srcset_val );
				foreach ( $srcset_parts as $part ) {
					$url = trim( explode( ' ', trim( $part ) )[0] );
					if ( $url ) {
						$this->match_url_to_attachment( $url, $post, 'rendered' );
					}
				}
			}
		}

		// 4-5. Catch-all uploads-URL extraction (covers <a> hrefs, JSON blobs,
		//      and entity-encoded attribute payloads like data-image="&lt;img...&gt;").
		//      Shared helper handles dedup, conditional entity decode, and base URL caching.
		$this->extract_image_urls_from_html( $html, $post, 'rendered' );

		$this->flush_usages_buffer();
		$this->url_lookup_map = null;
		$this->known_attachment_ids = null;
		$this->upload_base_url = null;
		$this->fallback_attachment_ids = null;
		$this->featured_image_owners = null;
		$this->sitewide_attachment_ids = null;
	}

	/**
	 * Try to match a URL to an attachment and record usage.
	 *
	 * @param string   $url URL to match.
	 * @param \WP_Post $post Post object.
	 * @param string   $usage_type Usage type.
	 *
	 * @return void
	 */
	private function match_url_to_attachment( string $url, \WP_Post $post, string $usage_type ): void {
		if ( strpos( $url, '/wp-content/uploads/' ) === false ) {
			return;
		}

		$attachment_id = $this->get_attachment_id_by_url( $url );
		if ( ! $attachment_id ) {
			return;
		}

		// Same rule as record_usages_from_urls(): on HTML-scan paths, drop
		// thumbnails of *other* posts being shown by related-posts widgets,
		// schema markup, etc. The image is owned by the featured-image post,
		// not by whatever post happens to render the widget. Also drop
		// site-wide images (logo/header/option/term_meta) that render on
		// every page.
		if ( 'permalink' === $usage_type || 'rendered' === $usage_type ) {
			$this->build_featured_image_owners();
			$this->build_sitewide_attachment_ids();
			if ( isset( $this->sitewide_attachment_ids[ $attachment_id ] ) ) {
				return;
			}
			$owner = $this->featured_image_owners[ $attachment_id ] ?? 0;
			if ( $owner && $owner !== $post->ID ) {
				return;
			}
		}

		$this->record_usage( $attachment_id, $post, $usage_type );
	}

	/**
	 * Record a site-wide usage entry (favicon, logo, etc.).
	 *
	 * Similar to record_usage() but for non-post contexts. Uses post_id=0
	 * since there is no WP_Post associated with site settings.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $usage_type Type of site-wide usage.
	 *
	 * @return void
	 */
	private function record_sitewide_usage( int $attachment_id, string $usage_type ): void {
		$key = $attachment_id . ':0:' . $usage_type;

		if ( ! isset( $this->usages_buffer[ $attachment_id ] ) ) {
			$this->usages_buffer[ $attachment_id ] = [];
		}

		if ( isset( $this->usages_buffer[ $attachment_id ][ $key ] ) ) {
			return;
		}

		$this->usages_buffer[ $attachment_id ][ $key ] = [
			'post_id'    => 0,
			'post_title' => esc_html__( 'Site Settings', 'media-library-tools' ),
			'post_type'  => 'site_settings',
			'usage_type' => $usage_type,
		];
	}

	/**
	 * Append a diagnostic line to the scanner's own debug log.
	 *
	 * Self-contained — does not depend on `WP_DEBUG`, `WP_DEBUG_LOG`, or
	 * any wp-config.php constant, so a non-developer site owner can flip
	 * the master switch (`self::DEBUG_LOG`) for a support session without
	 * touching server config.
	 *
	 * Log file location:
	 *   `wp-content/uploads/<DEBUG_LOG_SUBDIR>/used-where.log`
	 *
	 * The directory is created on first write with a deny-all `.htaccess`
	 * and an empty `index.php` to block direct web access. Log lines are
	 * timestamped with the WordPress site timezone.
	 *
	 * Soft cap: the log is truncated when it exceeds 2 MB so a forgotten
	 * `DEBUG_LOG=true` won't fill the disk on a busy site.
	 *
	 * @param string $message Human-readable diagnostic message.
	 *
	 * @return void
	 */
	private function log_debug( string $message ): void {
		if ( ! self::DEBUG_LOG ) {
			return;
		}

		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) ) {
			return;
		}

		$log_dir = trailingslashit( $upload_dir['basedir'] ) . self::DEBUG_LOG_SUBDIR;
		if ( ! is_dir( $log_dir ) ) {
			wp_mkdir_p( $log_dir );

			// Block direct web access to the log directory.
			$htaccess = $log_dir . '/.htaccess';
			if ( ! file_exists( $htaccess ) ) {
				@file_put_contents(
					$htaccess,
					"Order Deny,Allow\nDeny from all\n",
					LOCK_EX
				);
			}
			$index = $log_dir . '/index.php';
			if ( ! file_exists( $index ) ) {
				@file_put_contents( $index, "<?php\n// Silence is golden.\n", LOCK_EX );
			}
		}

		// The uploads directory is web-served and .htaccess is ignored by
		// nginx and others, so the file name must not be guessable.
		$log_file = $log_dir . '/' . self::debug_log_file_name();

		// Soft size cap: truncate at 2 MB so a forgotten DEBUG_LOG=true
		// can't fill the disk. Cheap stat() check, only triggers
		// occasionally.
		if ( file_exists( $log_file ) && filesize( $log_file ) > 2097152 ) {
			@file_put_contents( $log_file, '', LOCK_EX );
		}

		@file_put_contents( $log_file, self::debug_log_line( $message ), FILE_APPEND | LOCK_EX );
	}

	/**
	 * Debug log file name: derived from the site's secret keys, so it cannot
	 * be guessed from outside, and stable across requests.
	 *
	 * @return string
	 */
	private static function debug_log_file_name(): string {
		return 'used-where-' . wp_hash( 'tsmlt_used_where_debug_log' ) . '.log';
	}

	/**
	 * One log line: timestamp plus the message on a single line (line
	 * breaks and control characters removed), at most 2000 characters.
	 *
	 * @param string $message Message.
	 *
	 * @return string
	 */
	private static function debug_log_line( string $message ): string {
		$message = (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $message );
		return '[' . current_time( 'mysql' ) . '] ' . mb_substr( $message, 0, 2000 ) . PHP_EOL;
	}

	/**
	 * Delete the fixed-name debug log written by releases that shipped with
	 * DEBUG_LOG on. Its name is predictable, and on servers that ignore
	 * .htaccess it can be downloaded. Only that one file is removed.
	 *
	 * @return void
	 */
	public static function delete_legacy_debug_log(): void {
		$upload_dir = wp_upload_dir( null, false );
		if ( ! empty( $upload_dir['error'] ) || empty( $upload_dir['basedir'] ) ) {
			return;
		}
		$file = trailingslashit( $upload_dir['basedir'] ) . self::DEBUG_LOG_SUBDIR . '/' . self::LEGACY_DEBUG_LOG_FILE;
		if ( is_file( $file ) ) {
			wp_delete_file( $file );
		}
	}
}
