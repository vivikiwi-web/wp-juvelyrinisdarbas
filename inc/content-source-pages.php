<?php
/** Keep editable home-page content sources out of public navigation and search. */
defined( 'ABSPATH' ) || exit;

function jd_content_source_page_ids() {
    $options = get_option( 'nm_theme_options', array() );
    $ids = array( (int) ( $options['shop_page_id'] ?? 0 ), (int) get_option( 'jd_home_reviews_page_id' ) );
    foreach ( $ids as $id ) {
        foreach ( array( 'lt', 'ru' ) as $lang ) { $ids[] = (int) apply_filters( 'wpml_object_id', $id, 'page', false, $lang ); }
    }
    $public = array( (int) get_option( 'page_on_front' ), (int) get_option( 'woocommerce_shop_page_id' ) );
    return array_values( array_filter( array_unique( $ids ), function ( $id ) use ( $public ) {
        return $id > 0 && ! in_array( $id, $public, true ) && 'page' === get_post_type( $id );
    } ) );
}

function jd_is_content_source_page() {
    $ids = jd_content_source_page_ids();
    return ! empty( $ids ) && is_page( $ids );
}

add_action( 'template_redirect', function () {
    if ( jd_is_content_source_page() && ! is_preview() ) {
        wp_safe_redirect( home_url( '/' ), 301 );
        exit;
    }
}, 1 );

add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', function ( $ids ) {
    return array_values( array_unique( array_merge( $ids, jd_content_source_page_ids() ) ) );
} );

add_filter( 'wp_robots', function ( $robots ) {
    if ( jd_is_content_source_page() ) {
        $robots['noindex'] = true;
        unset( $robots['index'] );
    }
    return $robots;
} );

add_filter( 'wpseo_robots', function ( $robots ) {
    return jd_is_content_source_page() ? 'noindex, follow' : $robots;
} );

add_action( 'pre_get_posts', function ( $query ) {
    if ( ! is_admin() && $query->is_main_query() && $query->is_search() ) {
        $query->set( 'post__not_in', array_values( array_unique( array_merge( (array) $query->get( 'post__not_in' ), jd_content_source_page_ids() ) ) ) );
    }
} );
