<?php
/** Local batch recovery snapshot, validation, Yoast metadata and publication. WP-CLI only. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
$mode = $args[0] ?? 'verify';
$folder = rtrim( $args[1] ?? '', '/' );
$root = get_stylesheet_directory();
$path = $root . '/project-files/catalog-import/batches/batch-2026-12-09.json';
$plan = json_decode( file_get_contents( $path ), true, 512, JSON_THROW_ON_ERROR );
if ( ! in_array( $mode, array( 'snapshot', 'verify-pilot', 'publish', 'verify', 'recovery-plan' ), true ) || home_url() !== 'http://juvelyrinisdarbas.local' || ! class_exists( 'WPSEO_Meta' ) || count( $plan['products'] ) !== 6 ) {
    WP_CLI::error( 'Unexpected mode, site, Yoast or batch.' );
}
if ( ! is_dir( $folder ) || $folder[0] !== '/' || strpos( realpath( $folder ) . '/', realpath( ABSPATH ) . '/' ) === 0 ) {
    WP_CLI::error( 'Existing recovery directory outside WordPress required.' );
}
function jd_batch09_snapshot( $id ) {
    $meta = get_post_meta( $id ); ksort( $meta );
    $terms = wp_get_object_terms( $id, array( 'product_cat', 'product_tag', 'product_type', 'product_visibility' ), array( 'fields' => 'all' ) );
    if ( is_wp_error( $terms ) ) { WP_CLI::error( $terms->get_error_message() ); }
    $term_ids = array_map( fn( $t ) => $t->taxonomy . ':' . $t->term_id, $terms ); sort( $term_ids );
    $data = array( 'post' => get_post( $id, ARRAY_A ), 'meta' => $meta, 'terms' => $term_ids, 'crud' => wc_get_product( $id )->get_data() );
    return array( 'hash' => hash( 'sha256', serialize( $data ) ), 'sku' => wc_get_product( $id )->get_sku(), 'data' => $data );
}
function jd_batch09_write( $file, $data, $exclusive = false ) {
    $json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n";
    $handle = fopen( $file, $exclusive ? 'x' : 'w' );
    if ( ! $handle ) { WP_CLI::error( 'Cannot write recovery/report file.' ); }
    chmod( $file, 0600 );
    if ( fwrite( $handle, $json ) !== strlen( $json ) ) { WP_CLI::error( 'Incomplete write.' ); }
    fclose( $handle );
    if ( json_decode( file_get_contents( $file ), true ) !== json_decode( $json, true ) ) { WP_CLI::error( 'Recovery readback failed.' ); }
}
$before_path = $folder . '/before.json';
if ( $mode === 'snapshot' ) {
    foreach ( $plan['products'] as $record ) {
        if ( wc_get_product_id_by_sku( $record['sku'] ) ) { WP_CLI::error( 'SKU already exists before snapshot.' ); }
    }
    $ids = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish','draft','pending','private','future','trash' ), 'numberposts' => -1, 'fields' => 'ids' ) );
    if ( count( $ids ) !== 142 ) { WP_CLI::error( 'Expected 96 published and 46 trashed products; review scope.' ); }
    $before = array(); foreach ( $ids as $id ) { $before[$id] = jd_batch09_snapshot( $id ); }
    jd_batch09_write( $before_path, array( 'home' => home_url(), 'plan_sha256' => hash_file( 'sha256', $path ), 'created_utc' => gmdate( 'c' ), 'products' => $before ), true );
    WP_CLI::success( 'Readback-verified recovery snapshot: 96 published and 46 trashed products.' ); return;
}
$before = json_decode( file_get_contents( $before_path ), true, 512, JSON_THROW_ON_ERROR );
if ( $before['home'] !== home_url() || $before['plan_sha256'] !== hash_file( 'sha256', $path ) ) { WP_CLI::error( 'Recovery site/plan mismatch.' ); }
foreach ( $before['products'] as $id => $state ) {
    if ( jd_batch09_snapshot( $id )['hash'] !== $state['hash'] ) { WP_CLI::error( 'Existing product changed: ' . $state['sku'] ); }
}
$records = $mode === 'verify-pilot' ? array_slice( $plan['products'], 1, 1 ) : $plan['products'];
$owner_path = $root . '/project-files/catalog-import/batches/batch-2026-12-09-owner-updates.json';
$owner_updates = is_file( $owner_path ) ? json_decode( file_get_contents( $owner_path ), true, 512, JSON_THROW_ON_ERROR ) : array();
// The original import manifest/fingerprint stays immutable. Confirmed later owner edits
// are separate verification expectations; publication never overwrites those edits.
if ( in_array( $mode, array( 'verify', 'recovery-plan' ), true ) ) {
    foreach ( $records as &$record ) {
        if ( isset( $owner_updates[$record['sku']] ) ) { $record = array_replace_recursive( $record, $owner_updates[$record['sku']] ); }
    }
    unset( $record );
}
$products = array(); $report = array();
// Validate the full selected batch before publication or SEO writes.
foreach ( $records as $record ) {
    $ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_jd_catalog_id', 'meta_value' => $record['id'] ) );
    if ( $mode === 'recovery-plan' && ! $ids ) { continue; }
    if ( count( $ids ) !== 1 ) { WP_CLI::error( 'Missing/duplicate model: ' . $record['sku'] ); }
    $p = wc_get_product( $ids[0] );
    if ( $p->get_sku() !== $record['sku'] || ! $p->is_type( 'simple' ) || ! in_array( $p->get_status(), array( 'draft', 'publish' ), true ) || $p->get_name() !== $record['title_lt'] || $p->get_slug() !== $record['slug'] || $p->get_description() !== $record['description_lt'] || $p->get_short_description() !== $record['short_description_lt'] || $p->get_regular_price() !== '' || $p->get_price() !== '' || $p->get_attributes() || $p->get_stock_status() !== 'outofstock' || $p->get_manage_stock() || $p->get_reviews_allowed() || $p->get_meta( '_jd_custom_request' ) !== 'yes' || $p->get_meta( '_jd_is_pair' ) !== ( $record['is_pair'] ? 'yes' : 'no' ) ) {
        WP_CLI::error( 'Unexpected data/manual edit: ' . $record['sku'] );
    }
    $slugs = wp_get_object_terms( $p->get_id(), 'product_cat', array( 'fields' => 'slugs' ) ); sort( $slugs );
    $expected = in_array( $record['category'], array( 'auskarai', 'pakabukai' ), true ) ? array( $record['category'], 'juvelyriniai-dirbiniai' ) : array( $record['category'] ); sort( $expected );
    if ( $slugs !== $expected || count( $p->get_gallery_image_ids() ) !== count( $record['images'] ) - 1 ) { WP_CLI::error( 'Category/gallery mismatch.' ); }
    $attachment = $p->get_image_id();
    $image_ids = array_merge( array( $attachment ), $p->get_gallery_image_ids() );
    foreach ( $record['images'] as $pos => $asset ) {
        $image_id = $image_ids[$pos];
        $file = get_attached_file( $image_id ); $info = wp_get_attachment_metadata( $image_id );
        $matches = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_jd_asset_id', 'meta_value' => $asset['id'] ) );
        if ( count( $matches ) !== 1 || ! is_file( $file ) || hash_file( 'sha256', $file ) !== $asset['webp_sha256'] || get_post_meta( $image_id, '_jd_asset_id', true ) !== $asset['id'] || get_post_meta( $image_id, '_wp_attachment_image_alt', true ) !== $asset['alt_lt'] || $info['width'] !== 1120 || $info['height'] !== 1400 ) { WP_CLI::error( 'Image/gallery mismatch: ' . $record['sku'] ); }
    }
    foreach ( array( 'title' => 'title', 'metadesc' => 'description', 'focuskw' => 'focus' ) as $meta => $key ) {
        $value = WPSEO_Meta::get_value( $meta, $p->get_id() );
        if ( $value !== '' && $value !== $record['seo'][$key] ) { WP_CLI::error( 'SEO edited outside batch.' ); }
        if ( $mode === 'verify' && $value !== $record['seo'][$key] ) { WP_CLI::error( 'Missing SEO field.' ); }
    }
    if ( $mode === 'verify' && $p->get_status() !== 'publish' ) { WP_CLI::error( 'Not published.' ); }
    $products[] = array( $p, $record );
    $report[] = array( 'id' => $p->get_id(), 'sku' => $p->get_sku(), 'title' => $p->get_name(), 'image_id' => $attachment, 'gallery_image_ids' => $p->get_gallery_image_ids(), 'url' => get_permalink( $p->get_id() ) );
}
if ( $mode === 'publish' ) {
    foreach ( $products as list( $p, $record ) ) {
        if ( $p->get_status() !== 'publish' ) { $p->set_status( 'publish' ); $p->save(); }
        foreach ( array( 'title' => 'title', 'metadesc' => 'description', 'focuskw' => 'focus' ) as $meta => $key ) { WPSEO_Meta::set_value( $meta, $record['seo'][$key], $p->get_id() ); }
        YoastSEO()->classes->get( \Yoast\WP\SEO\Integrations\Watchers\Indexable_Post_Watcher::class )->build_indexable( $p->get_id() );
    }
}
if ( $mode === 'verify' && count( wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'return' => 'ids' ) ) ) !== 102 ) { WP_CLI::error( 'Unexpected published catalog count.' ); }
if ( $mode === 'recovery-plan' ) {
    WP_CLI::line( wp_json_encode( array( 'dry_run_only' => true, 'created_products' => array_column( $report, 'id' ), 'created_attachments' => array_merge( array_column( $report, 'image_id' ), ...array_column( $report, 'gallery_image_ids' ) ), 'existing_products_unchanged' => count( $before['products'] ), 'instructions' => 'Delete only listed new batch products via WooCommerce CRUD and unreferenced batch media via wp_delete_attachment, after checking later edits and links. Never automatically restore full SQL.' ), JSON_PRETTY_PRINT ) );
} else {
    jd_batch09_write( $folder . '/' . $mode . '.json', array( 'batch' => $plan['batch'], 'existing_products_unchanged' => count( $before['products'] ), 'items' => $report ) );
}
WP_CLI::success( $mode . ': ' . count( $products ) . ' models; all 142 existing products (including trash) unchanged.' );
