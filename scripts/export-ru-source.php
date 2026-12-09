<?php
/** Read the approved local content into a translation working file; no DB writes. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || home_url() !== 'http://juvelyrinisdarbas.local' ) { exit( 1 ); }
if ( is_file( get_stylesheet_directory() . '/project-files/ru/source.json' ) ) { WP_CLI::error( 'Historical source snapshot already exists; do not overwrite it after import.' ); }
do_action( 'wpml_switch_language', 'lt' );
$result = array( 'source_language' => 'lt', 'target_language' => 'ru', 'posts' => array(), 'terms' => array(), 'menus' => array(), 'settings' => array() );
$posts = get_posts( array( 'post_type' => array( 'page', 'post', 'product', 'wpcf7_contact_form' ), 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'suppress_filters' => false, 'orderby' => 'ID', 'order' => 'ASC' ) );
foreach ( $posts as $p ) {
    $item = array( 'id' => $p->ID, 'type' => $p->post_type, 'status' => $p->post_status, 'title' => $p->post_title, 'slug' => $p->post_name, 'content' => $p->post_content, 'excerpt' => $p->post_excerpt, 'parent' => $p->post_parent, 'seo' => array( 'title' => WPSEO_Meta::get_value( 'title', $p->ID ), 'description' => WPSEO_Meta::get_value( 'metadesc', $p->ID ), 'focus' => WPSEO_Meta::get_value( 'focuskw', $p->ID ) ) );
    if ( $p->post_type === 'product' ) { $product = wc_get_product( $p->ID ); $item['sku'] = $product->get_sku(); $item['attributes'] = $product->get_attributes(); $item['data'] = $product->get_data(); }
    if ( $p->post_type === 'wpcf7_contact_form' ) { $item['form_properties'] = WPCF7_ContactForm::get_instance( $p->ID )->get_properties(); }
    $item['images'] = array();
    $ids = array_filter( array_merge( array( get_post_thumbnail_id( $p->ID ) ), isset( $product ) && $p->post_type === 'product' ? $product->get_gallery_image_ids() : array() ) );
    foreach ( $ids as $id ) { $item['images'][] = array( 'id' => (int) $id, 'title' => get_the_title( $id ), 'alt' => get_post_meta( $id, '_wp_attachment_image_alt', true ) ); }
    $result['posts'][] = $item;
}
$taxonomies = array_merge( array( 'product_cat', 'category', 'post_tag' ), wc_get_attribute_taxonomy_names() );
foreach ( $taxonomies as $tax ) {
    foreach ( get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'lang' => 'lt' ) ) as $term ) {
        $result['terms'][] = array( 'id' => $term->term_id, 'tt_id' => $term->term_taxonomy_id, 'taxonomy' => $tax, 'name' => $term->name, 'slug' => $term->slug, 'description' => $term->description, 'parent' => $term->parent, 'seo' => array( 'title' => WPSEO_Taxonomy_Meta::get_term_meta( $term->term_id, $tax, 'title' ), 'description' => WPSEO_Taxonomy_Meta::get_term_meta( $term->term_id, $tax, 'desc' ), 'focus' => WPSEO_Taxonomy_Meta::get_term_meta( $term->term_id, $tax, 'focuskw' ) ) );
    }
}
foreach ( wp_get_nav_menus() as $menu ) { $result['menus'][] = array( 'id' => $menu->term_id, 'name' => $menu->name, 'items' => wp_get_nav_menu_items( $menu->term_id ) ); }
$settings = get_option( 'icl_sitepress_settings' );
foreach ( array( 'language_negotiation_type', 'hidden_languages', 'custom_posts_sync_option', 'taxonomies_sync_option', 'sync_post_status', 'sync_page_template', 'sync_page_ordering' ) as $key ) { $result['settings'][$key] = $settings[$key] ?? null; }
$result['menu_locations'] = get_nav_menu_locations();
file_put_contents( get_stylesheet_directory() . '/project-files/ru/source.json', wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" );
WP_CLI::success( count( $result['posts'] ) . ' content objects exported; no DB writes.' );
