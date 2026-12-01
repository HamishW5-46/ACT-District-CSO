<?php
/**
 * Catalogue discovery and SEO integration for the site's Jetpack/WooCommerce stack.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Let a dedicated SEO plugin own metadata if one is introduced later. */
function aac_shop_seo_enabled() {
	return apply_filters(
		'aac_shop_seo_enabled',
		! ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SLIM_SEO_VER' ) || function_exists( 'the_seo_framework' ) || apply_filters( 'jetpack_seo_conflicting_plugin', null ) )
	);
}

/** Only public, successful catalogue archives have archive metadata. */
function aac_shop_seo_archive() {
	return aac_is_shop_filter_screen() && ! is_404() && ! is_feed();
}

/** Search/filter/sort combinations are browsing tools, not search landing pages. */
function aac_shop_seo_is_filtered() {
	foreach ( array( 'search', 's', 'aac_categories', 'stock_status', 'min_price', 'max_price', 'orderby', 'filtering' ) as $key ) {
		if ( isset( $_GET[ $key ] ) && '' !== $_GET[ $key ] && array() !== $_GET[ $key ] ) {
			return true;
		}
	}
	foreach ( array_keys( $_GET ) as $key ) {
		if ( str_starts_with( $key, 'filter_' ) || str_starts_with( $key, 'query_type_' ) ) {
			return true;
		}
	}
	return false;
}

function aac_shop_seo_title( $title ) {
	if ( ! aac_shop_seo_enabled() || ! aac_shop_seo_archive() ) {
		return $title;
	}
	$name = is_shop() ? __( 'AA Literature Shop', 'ACT_District_CSO' ) : single_term_title( '', false );
	$page = max( 1, (int) get_query_var( 'paged' ) );
	if ( $page > 1 ) {
		$name .= sprintf( __( ' – Page %d', 'ACT_District_CSO' ), $page );
	}
	return $name . ' – ' . get_bloginfo( 'name' );
}
add_filter( 'pre_get_document_title', 'aac_shop_seo_title', 99 );

/** Use editable shop excerpts/term descriptions before a relevant fallback. */
function aac_shop_seo_description() {
	if ( is_shop() ) {
		$text = get_post_field( 'post_excerpt', wc_get_page_id( 'shop' ) );
		if ( ! $text ) {
			$text = __( 'Browse AA literature, books, pamphlets, cards, banners and service resources from Canberra & District Central Service Office of Alcoholics Anonymous.', 'ACT_District_CSO' );
		}
	} else {
		$term = get_queried_object();
		$text = $term instanceof WP_Term ? $term->description : '';
		if ( ! $text ) {
			$text = sprintf( __( 'Browse %s in the AA literature shop for Canberra and surrounding districts.', 'ACT_District_CSO' ), single_term_title( '', false ) );
		}
	}
	return wp_trim_words( wp_strip_all_tags( strip_shortcodes( $text ) ), 30, '…' );
}

function aac_shop_seo_jetpack_meta( $meta ) {
	if ( aac_shop_seo_enabled() && aac_shop_seo_archive() ) {
		$meta['description'] = aac_shop_seo_description();
	}
	return $meta;
}
add_filter( 'jetpack_seo_meta_tags', 'aac_shop_seo_jetpack_meta', 99 );

function aac_shop_seo_open_graph( $tags ) {
	if ( aac_shop_seo_enabled() && aac_shop_seo_archive() ) {
		$tags['og:title']       = aac_shop_seo_title( '' );
		$tags['og:description'] = aac_shop_seo_description();
	}
	return $tags;
}
add_filter( 'jetpack_open_graph_tags', 'aac_shop_seo_open_graph', 99 );

function aac_shop_seo_robots( $robots ) {
	if ( aac_shop_seo_archive() && aac_shop_seo_is_filtered() ) {
		unset( $robots['index'] );
		$robots['noindex'] = true;
	}
	return $robots;
}
add_filter( 'wp_robots', 'aac_shop_seo_robots', 99 );

/** Clean archives self-canonicalise; different pagination pages stay distinct. */
function aac_shop_seo_canonical_url() {
	global $wp_rewrite;
	$url = is_shop() ? wc_get_page_permalink( 'shop' ) : get_term_link( get_queried_object() );
	if ( is_wp_error( $url ) || ! $url ) {
		return '';
	}
	$page = max( 1, (int) get_query_var( 'paged' ) );
	if ( $page > 1 ) {
		$url = get_option( 'permalink_structure' )
			? trailingslashit( $url ) . user_trailingslashit( $wp_rewrite->pagination_base . '/' . $page, 'paged' )
			: add_query_arg( 'paged', $page, $url );
	}
	return $url;
}

function aac_shop_seo_head() {
	if ( ! aac_shop_seo_enabled() || ! aac_shop_seo_archive() ) {
		return;
	}
	// Reuse Jetpack's description output; emit a fallback only if it did not run.
	if ( ! did_filter( 'jetpack_seo_meta_tags' ) ) {
		echo '<meta name="description" content="' . esc_attr( aac_shop_seo_description() ) . '" />' . "\n";
	}
	// Do not claim filtered subsets are equivalent to an unfiltered archive.
	if ( ! aac_shop_seo_is_filtered() ) {
		$url = aac_shop_seo_canonical_url();
		if ( $url ) {
			echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n";
		}
	}
}
add_action( 'wp_head', 'aac_shop_seo_head', 99 );

/** Nonempty, named categories for navigation and the Jetpack sitemap. */
function aac_shop_discovery_categories() {
	$terms = get_terms( array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => true,
		'exclude'    => array( (int) get_option( 'default_product_cat' ), aac_shop_popularity_term_id() ),
		'orderby'    => 'name',
	) );
	return is_wp_error( $terms ) ? array() : $terms;
}

/** Ordinary links complement the existing multi-category filter form. */
function aac_shop_category_navigation() {
	if ( ! aac_shop_seo_archive() ) {
		return;
	}
	$terms = aac_shop_discovery_categories();
	echo '<nav class="aac-shop-categories" aria-label="' . esc_attr__( 'Browse literature categories', 'ACT_District_CSO' ) . '">';
	echo '<details><summary>' . esc_html__( 'Browse categories', 'ACT_District_CSO' ) . '</summary><ul>';
	$is_popular = is_shop() && isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) && 'popularity' === sanitize_key( wp_unslash( $_GET['orderby'] ) );
	echo '<li><a href="' . esc_url( aac_shop_popularity_url() ) . '"' . ( $is_popular ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'Most Popular', 'ACT_District_CSO' ) . '</a></li>';
	foreach ( $terms as $term ) {
		$url = get_term_link( $term );
		if ( ! is_wp_error( $url ) ) {
			echo '<li><a href="' . esc_url( $url ) . '"' . ( is_product_category( $term->term_id ) ? ' aria-current="page"' : '' ) . '>' . esc_html( $term->name ) . '</a></li>';
		}
	}
	echo '</ul></details></nav>';
}
// This runs even for archives with no products matching their current filters.
add_action( 'woocommerce_before_main_content', 'aac_shop_category_navigation', 25 );

function aac_shop_sitemap_skip_page( $skip, $post ) {
	$ids = array_map( 'wc_get_page_id', array( 'cart', 'checkout', 'myaccount' ) );
	return $skip || ( isset( $post->ID ) && in_array( (int) $post->ID, $ids, true ) );
}
add_filter( 'jetpack_sitemap_skip_post', 'aac_shop_sitemap_skip_page', 10, 2 );
add_filter( 'jetpack_sitemap_image_skip_post', 'aac_shop_sitemap_skip_page', 10, 2 );

function aac_shop_sitemap_categories( $urls ) {
	foreach ( aac_shop_discovery_categories() as $term ) {
		$url = get_term_link( $term );
		if ( ! is_wp_error( $url ) ) {
			$urls[] = array( 'loc' => $url );
		}
	}
	return $urls;
}
add_filter( 'jetpack_page_sitemap_other_urls', 'aac_shop_sitemap_categories' );

/** Fix the seller's encoding at the WooCommerce data source, not JSON output. */
function aac_shop_schema_seller( $markup ) {
	if ( isset( $markup['offers'] ) ) {
		foreach ( $markup['offers'] as &$offer ) {
			if ( isset( $offer['seller']['name'] ) ) {
				$offer['seller']['name'] = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		unset( $offer );
	}
	return $markup;
}
add_filter( 'woocommerce_structured_data_product', 'aac_shop_schema_seller' );

/** Reuse WooCommerce's native all-time units-sold ordering. */
function aac_shop_popularity_url() {
	return add_query_arg( 'orderby', 'popularity', wc_get_page_permalink( 'shop' ) );
}

/** Preserve existing links without pretending a ranked view is a product taxonomy. */
function aac_redirect_popularity_category() {
	if ( is_product_category( 'most-popular' ) && ! is_feed() ) {
		wp_safe_redirect( aac_shop_popularity_url(), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'aac_redirect_popularity_category' );
