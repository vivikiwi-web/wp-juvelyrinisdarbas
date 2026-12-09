<?php
/** Owner-requested recoverable removal of seven exact local catalog products. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
$mode = $args[0] ?? 'dry-run';
$folder = rtrim( $args[1] ?? '', '/' );
$targets = array(
    1389 => array( 'sku' => 'JD-0032', 'name' => 'Sužadėtuvių žiedas „Viltis“' ),
    1429 => array( 'sku' => 'JD-0056', 'name' => 'Pakabukas „Globa“' ),
    1375 => array( 'sku' => 'JD-0025', 'name' => 'Vestuviniai žiedai „Atžala“' ),
    1345 => array( 'sku' => 'JD-0010', 'name' => 'Vestuviniai žiedai „Ramybė“' ),
    1343 => array( 'sku' => 'JD-0009', 'name' => 'Vestuvinis žiedas „Dvilypis“' ),
    1403 => array( 'sku' => 'JD-0040', 'name' => 'Sužadėtuvių žiedas „Šviesa“' ),
    1431 => array( 'sku' => 'JD-0057', 'name' => 'Auskarai „Tinklelis“' ),
);
if ( home_url() !== 'http://juvelyrinisdarbas.local' || ! in_array( $mode, array( 'dry-run', 'apply', 'verify' ), true ) || ! defined( 'EMPTY_TRASH_DAYS' ) || EMPTY_TRASH_DAYS <= 0 ) { WP_CLI::error( 'Expected local site with recoverable WordPress trash enabled.' ); }
function jd_remove7_state( $id ) {
    $meta = get_post_meta( $id ); ksort( $meta );
    $terms = wp_get_object_terms( $id, array( 'product_cat', 'product_tag', 'product_type', 'product_visibility' ), array( 'fields' => 'tt_ids' ) );
    if ( is_wp_error( $terms ) ) { WP_CLI::error( 'Cannot inspect product terms.' ); }
    sort( $terms );
    $data = array( 'post' => get_post( $id, ARRAY_A ), 'meta' => $meta, 'terms' => $terms );
    return array( 'hash' => hash( 'sha256', serialize( $data ) ), 'data' => $data );
}
foreach ( $targets as $id => $target ) {
    $p = wc_get_product( $id );
    if ( ! $p || $p->get_sku() !== $target['sku'] || $p->get_name() !== $target['name'] || wc_get_product_id_by_sku( $target['sku'] ) !== $id || ! in_array( $p->get_status(), array( 'publish', 'trash' ), true ) ) { WP_CLI::error( 'Identity/status mismatch: ' . $target['sku'] ); }
}
if ( $mode === 'dry-run' ) { WP_CLI::line( wp_json_encode( $targets, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); WP_CLI::success( 'Seven exact products; media will remain in the library.' ); return; }
if ( ! is_dir( $folder ) || $folder[0] !== '/' || strpos( realpath( $folder ) . '/', realpath( ABSPATH ) . '/' ) === 0 ) { WP_CLI::error( 'Recovery directory outside WordPress required.' ); }
$file = $folder . '/before.json';
if ( ! is_file( $file ) ) {
    if ( $mode !== 'apply' ) { WP_CLI::error( 'Missing snapshot.' ); }
    $ids = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ), 'numberposts' => -1, 'fields' => 'ids' ) );
    $states = array(); foreach ( $ids as $id ) { $states[$id] = jd_remove7_state( $id ); }
    $media = array(); $urls = array();
    foreach ( $targets as $id => $target ) {
        $p = wc_get_product( $id );
        if ( $p->get_status() !== 'publish' ) { WP_CLI::error( 'Expected published products before first apply.' ); }
        $urls[$id] = get_permalink( $id );
        foreach ( array_filter( array_merge( array( $p->get_image_id() ), $p->get_gallery_image_ids() ) ) as $image_id ) {
            $path = get_attached_file( $image_id );
            $media[$image_id] = array( 'post' => get_post( $image_id, ARRAY_A ), 'meta' => get_post_meta( $image_id ), 'path' => $path, 'sha256' => hash_file( 'sha256', $path ) );
        }
    }
    $snapshot = array( 'home' => home_url(), 'targets' => $targets, 'products' => $states, 'media' => $media, 'urls' => $urls, 'published_before' => (int) wp_count_posts( 'product' )->publish, 'created_utc' => gmdate( 'c' ) );
    $json = wp_json_encode( $snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    $handle = fopen( $file, 'x' ); if ( ! $handle ) { WP_CLI::error( 'Cannot create immutable snapshot.' ); }
    chmod( $file, 0600 ); fwrite( $handle, $json ); fclose( $handle );
    if ( json_decode( file_get_contents( $file ), true ) !== json_decode( $json, true ) ) { WP_CLI::error( 'Snapshot readback failed.' ); }
}
$before = json_decode( file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
if ( $before['home'] !== home_url() || $before['targets'] != $targets ) { WP_CLI::error( 'Wrong recovery snapshot.' ); }
foreach ( $before['products'] as $id => $state ) {
    if ( ! isset( $targets[$id] ) && jd_remove7_state( $id )['hash'] !== $state['hash'] ) { WP_CLI::error( 'Other product changed: ' . $id ); }
}
if ( $mode === 'apply' ) {
    foreach ( $targets as $id => $target ) {
        if ( get_post_status( $id ) === 'trash' ) { continue; }
        if ( jd_remove7_state( $id )['hash'] !== $before['products'][$id]['hash'] ) { WP_CLI::error( 'Concurrent target edit: ' . $target['sku'] ); }
    }
    foreach ( $targets as $id => $target ) {
        if ( get_post_status( $id ) !== 'trash' && ! wp_trash_post( $id ) ) { WP_CLI::error( 'Could not trash product: ' . $target['sku'] ); }
    }
}
foreach ( $targets as $id => $target ) { if ( get_post_status( $id ) !== 'trash' || get_post_meta( $id, '_wp_trash_meta_status', true ) !== 'publish' ) { WP_CLI::error( 'Product is not recoverably trashed.' ); } }
foreach ( $before['media'] as $id => $state ) {
    if ( get_post( $id, ARRAY_A ) !== $state['post'] || get_post_meta( $id ) !== $state['meta'] || ! is_file( $state['path'] ) || hash_file( 'sha256', $state['path'] ) !== $state['sha256'] ) { WP_CLI::error( 'Media changed.' ); }
}
foreach ( $before['products'] as $id => $state ) { if ( ! isset( $targets[$id] ) && jd_remove7_state( $id )['hash'] !== $state['hash'] ) { WP_CLI::error( 'Other product changed after apply.' ); } }
$published = (int) wp_count_posts( 'product' )->publish;
if ( $published !== $before['published_before'] - 7 ) { WP_CLI::error( 'Unexpected published count.' ); }
$report = array( 'trashed' => $targets, 'previous_urls' => $before['urls'], 'published_before' => $before['published_before'], 'published_after' => $published, 'other_products_unchanged' => count( $before['products'] ) - 7, 'media_preserved' => array_map( 'intval', array_keys( $before['media'] ) ), 'recovery' => 'WooCommerce → Products → Trash → Restore. Images and metadata retained. WordPress may automatically empty old trash according to EMPTY_TRASH_DAYS=' . EMPTY_TRASH_DAYS );
file_put_contents( $folder . '/report.json', wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" );
WP_CLI::success( 'Seven products in Trash; ' . $published . ' published remain; other products and all seven images unchanged.' );
