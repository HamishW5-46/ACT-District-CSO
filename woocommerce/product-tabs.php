<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce already labels the visible product tab. Suppress the repeated
 * panel heading so single product descriptions do not show "Description" twice.
 */
function aac_woocommerce_product_description_heading() {
	return '';
}
add_filter( 'woocommerce_product_description_heading', 'aac_woocommerce_product_description_heading' );

/** A readable destination for the selected variation, outside the purchase form. */
function aac_selected_variation_description_panel() {
	global $product;
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
		return;
	}
	$heading_id = 'aac-selected-variation-' . $product->get_id();
	echo '<section class="aac-selected-variation" aria-labelledby="' . esc_attr( $heading_id ) . '" hidden>';
	echo '<h2 id="' . esc_attr( $heading_id ) . '" class="aac-selected-variation__title"></h2>';
	echo '<div class="aac-selected-variation__content"></div></section>';
}
add_action( 'woocommerce_after_single_product_summary', 'aac_selected_variation_description_panel', 5 );

function aac_enqueue_product_details() {
	if ( ! is_product() ) {
		return;
	}
	$product = wc_get_product( get_queried_object_id() );
	if ( ! $product || ! $product->is_type( 'variable' ) ) {
		return;
	}
	wp_enqueue_script(
		'aac-product-details',
		get_stylesheet_directory_uri() . '/assets/js/product-details.js',
		array( 'jquery', 'wc-add-to-cart-variation' ),
		(string) filemtime( get_stylesheet_directory() . '/assets/js/product-details.js' ),
		true
	);
}
add_action( 'wp_enqueue_scripts', 'aac_enqueue_product_details' );

