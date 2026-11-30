<?php
/**
 * Integration checks against a disposable WordPress installation with this theme
 * active, WooCommerce active, pretty permalinks, and a populated Books category.
 * Optional Jetpack SEO/sitemaps modules exercise the production integration.
 * Usage: WP_ROOT=/path/to/wordpress php tests/shop-seo.php
 * Only run on local/test installs. Does not create or edit catalogue content.
 */
if ( PHP_SAPI !== 'cli' || ! getenv( 'WP_ROOT' ) ) {
	fwrite( STDERR, "Run in CLI with WP_ROOT pointing to an isolated WordPress installation.\n" );
	exit( 1 );
}
define( 'WP_DISABLE_FATAL_ERROR_HANDLER', true );
$_SERVER['SERVER_NAME'] = 'localhost';
require rtrim( getenv( 'WP_ROOT' ), '/\\' ) . '/wp-load.php';
if ( ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) || ! function_exists( 'aac_shop_seo_head' ) ) {
	fwrite( STDERR, "An isolated local/development installation with this theme is required.\n" );
	exit( 1 );
}

$checks = 0;
function check_seo( $condition, $message ) {
	global $checks;
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
	++$checks;
}

function visit_seo( $url ) {
	global $wp, $wp_query, $wp_the_query;
	$parts                  = wp_parse_url( $url );
	$_SERVER['REQUEST_URI']  = $parts['path'] . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	$_SERVER['PHP_SELF']     = '/index.php';
	$_SERVER['HTTP_HOST']    = wp_parse_url( home_url(), PHP_URL_HOST );
	$_GET                   = array();
	parse_str( $parts['query'] ?? '', $_GET );
	$wp_query               = new WP_Query();
	$wp_the_query           = $wp_query;
	$wp->main();
	ob_start();
	do_action( 'wp_head' );
	return ob_get_clean();
}

function meta_seo( $html, $name ) {
	$doc = new DOMDocument();
	@$doc->loadHTML( '<?xml encoding="UTF-8">' . $html );
	$xpath = new DOMXPath( $doc );
	return $xpath->query( '//meta[@name="' . $name . '"]' );
}

$shop  = wc_get_page_permalink( 'shop' );
$books = get_term_by( 'slug', 'books', 'product_cat' );
check_seo( $books instanceof WP_Term && $books->count > 0, 'A populated Books category fixture is required.' );
$category = get_term_link( $books );
$head     = visit_seo( $shop );
check_seo( is_shop(), 'Shop route resolves.' );
check_seo( meta_seo( $head, 'description' )->length === 1, 'Exactly one shop description.' );
check_seo( str_contains( meta_seo( $head, 'description' )->item( 0 )->getAttribute( 'content' ), 'literature' ), 'Shop description describes literature.' );
check_seo( substr_count( $head, 'rel="canonical"' ) === 1, 'Exactly one archive canonical.' );
check_seo( str_contains( $head, esc_url( $shop ) ), 'Shop canonical points to shop.' );
check_seo( ! str_contains( meta_seo( $head, 'robots' )->item( 0 )->getAttribute( 'content' ), 'noindex' ), 'Clean shop remains indexable.' );

$head = visit_seo( trailingslashit( $shop ) . 'page/2/' );
check_seo( ! is_404() && get_query_var( 'paged' ) == 2, 'Fixture has enough products for page 2.' );
check_seo( str_contains( $head, 'Page 2' ), 'Pagination has a distinct title.' );
check_seo( str_contains( $head, 'rel="canonical" href="' . esc_url( trailingslashit( $shop ) . 'page/2/' ) ), 'Page 2 self-canonicalises.' );
add_filter( 'pre_option_permalink_structure', '__return_empty_string' );
$plain_shop_link = static function () { return home_url( '/?page_id=' . wc_get_page_id( 'shop' ) ); };
add_filter( 'woocommerce_get_shop_page_permalink', $plain_shop_link );
$plain_url = aac_shop_seo_canonical_url();
parse_str( wp_parse_url( $plain_url, PHP_URL_QUERY ), $plain_args );
check_seo( isset( $plain_args['page_id'], $plain_args['paged'] ) && (int) $plain_args['paged'] === 2, 'Plain permalink pagination keeps page identity.' );
remove_filter( 'pre_option_permalink_structure', '__return_empty_string' );
remove_filter( 'woocommerce_get_shop_page_permalink', $plain_shop_link );

$head = visit_seo( $category );
check_seo( is_product_category(), 'Category route resolves.' );
check_seo( str_contains( $head, '<title>Books' ), 'Category has a relevant title.' );
check_seo( str_contains( $head, 'rel="canonical" href="' . esc_url( $category ) ), 'Category self-canonicalises.' );
check_seo( ! str_contains( meta_seo( $head, 'description' )->item( 0 )->getAttribute( 'content' ), 'written by' ), 'Category does not use blog metadata.' );

foreach ( array( '?orderby=price', '?aac_categories%5B%5D=books', '?min_price=0', '?stock_status%5B%5D=instock', '?search=nonexistent-qa-title', '?filter_format=paperback', '?orderby%5B%5D=price' ) as $query ) {
	$head = visit_seo( $shop . $query );
	check_seo( str_contains( meta_seo( $head, 'robots' )->item( 0 )->getAttribute( 'content' ), 'noindex' ), $query . ' is noindex.' );
	check_seo( ! str_contains( $head, 'rel="canonical"' ), $query . ' does not canonicalise a subset to the whole shop.' );
	ob_start();
	aac_shop_category_navigation();
	$navigation = ob_get_clean();
	check_seo( str_contains( $navigation, esc_url( $category ) ), 'Category links remain available, including empty results.' );
}

$head = visit_seo( add_query_arg( 'utm_source', 'qa', $shop ) );
check_seo( str_contains( $head, 'rel="canonical" href="' . esc_url( $shop ) ), 'Tracking URLs canonicalise to the clean shop.' );

$skip = apply_filters( 'jetpack_sitemap_skip_post', false, get_post( wc_get_page_id( 'cart' ) ) );
check_seo( $skip, 'Cart excluded from Jetpack sitemap.' );
foreach ( array( 'checkout', 'myaccount' ) as $page ) {
	check_seo( apply_filters( 'jetpack_sitemap_skip_post', false, get_post( wc_get_page_id( $page ) ) ), $page . ' excluded from Jetpack sitemap.' );
}
check_seo( ! apply_filters( 'jetpack_sitemap_skip_post', false, get_post( wc_get_page_id( 'shop' ) ) ), 'Shop retained in sitemap.' );
check_seo( apply_filters( 'jetpack_sitemap_skip_post', true, get_post( wc_get_page_id( 'shop' ) ) ), 'Existing exclusion is preserved.' );
$urls = apply_filters( 'jetpack_page_sitemap_other_urls', array() );
check_seo( in_array( $category, array_column( $urls, 'loc' ), true ), 'Category included in Jetpack sitemap data.' );

$schema = aac_shop_schema_seller( array( 'offers' => array( array( 'seller' => array( 'name' => 'old' ), 'price' => '12.00' ) ) ) );
check_seo( $schema['offers'][0]['seller']['name'] === html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'Seller is decoded.' );
check_seo( $schema['offers'][0]['price'] === '12.00', 'Schema price is preserved.' );

visit_seo( $shop );
add_filter( 'aac_shop_seo_enabled', '__return_false' );
check_seo( aac_shop_seo_title( 'Plugin title' ) === 'Plugin title', 'Metadata ownership can be delegated.' );
ob_start();
aac_shop_seo_head();
check_seo( ob_get_clean() === '', 'Delegated ownership emits no extra metadata.' );
remove_filter( 'aac_shop_seo_enabled', '__return_false' );

visit_seo( home_url( '/this-qa-page-does-not-exist/' ) );
check_seo( is_404() && ! aac_shop_seo_archive(), '404s receive no catalogue metadata.' );
echo "Passed {$checks} integration checks.\n";
