<?php
/** Rename only JD-0086 and its existing image; local WP-CLI operation. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
$folder = rtrim( $args[0] ?? '', '/' );
$p = wc_get_product( 1691 );
$old_name = 'Auskarai „Trys apskritimai“';
$new_name = 'Auskarai „Rinkutės“';
$old_slug = 'auskarai-trys-apskritimai-jd-0086';
$new_slug = 'auskarai-rinkutes-jd-0086';
if ( home_url() !== 'http://juvelyrinisdarbas.local' || ! $p || $p->get_sku() !== 'JD-0086' || $p->get_status() !== 'publish' || ! in_array( $p->get_name(), array( $old_name, $new_name ), true ) || (int) $p->get_image_id() !== 1690 || ! is_dir( $folder ) || $folder[0] !== '/' || strpos( realpath( $folder ) . '/', realpath( ABSPATH ) . '/' ) === 0 ) { WP_CLI::error( 'Unexpected site, product or recovery directory.' ); }
$collision = get_page_by_path( $new_slug, OBJECT, 'product' );
if ( $collision && $collision->ID !== 1691 ) { WP_CLI::error( 'New slug already in use.' ); }
$file = $folder . '/before.json';
if ( ! is_file( $file ) ) {
    if ( $p->get_name() !== $old_name || $p->get_slug() !== $old_slug ) { WP_CLI::error( 'Expected original identity before snapshot.' ); }
    $snapshot = array( 'home' => home_url(), 'post' => get_post( 1691, ARRAY_A ), 'meta' => get_post_meta( 1691 ), 'data' => $p->get_data(), 'image' => get_post( 1690, ARRAY_A ), 'image_meta' => get_post_meta( 1690 ), 'image_sha256' => hash_file( 'sha256', get_attached_file( 1690 ) ), 'old_url' => get_permalink( 1691 ) );
    $json = wp_json_encode( $snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    $handle = fopen( $file, 'x' ); if ( ! $handle ) { WP_CLI::error( 'Cannot save immutable snapshot.' ); }
    chmod( $file, 0600 ); fwrite( $handle, $json ); fclose( $handle );
    if ( json_decode( file_get_contents( $file ), true ) !== json_decode( $json, true ) ) { WP_CLI::error( 'Snapshot readback failed.' ); }
}
$before = json_decode( file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
if ( $before['home'] !== home_url() || (int) $before['post']['ID'] !== 1691 ) { WP_CLI::error( 'Wrong snapshot.' ); }
$description = str_replace( $old_name, $new_name, $before['data']['description'] );
$short = 'Auskarai „Rinkutės“ – skirtingo dydžio ploni apskriti auskarai. Dėl dydžio ir individualaus užsakymo kviečiame pateikti užklausą.';
$seo = array( 'title' => 'Auskarai „Rinkutės“ | Juvelyrinis darbas', 'metadesc' => 'Auskarai „Rinkutės“ – ploni apskriti auskarai, nuotraukoje pateikti trijų dydžių pavyzdžiai. Aptarkite norimą dydį ir individualų užsakymą Vilniuje.', 'focuskw' => 'auskarai rinkutės' );
// Refuse unrelated/concurrent content edits instead of restoring old text over them.
if ( ! in_array( $p->get_description(), array( $before['data']['description'], $description ), true ) || ! in_array( $p->get_short_description(), array( $before['data']['short_description'], $short ), true ) || ! in_array( $p->get_slug(), array( $old_slug, $new_slug ), true ) ) { WP_CLI::error( 'Concurrent content edit; preserving it.' ); }
foreach ( $seo as $key => $value ) {
    $current = WPSEO_Meta::get_value( $key, 1691 );
    $original = $before['meta']['_yoast_wpseo_' . $key][0] ?? '';
    if ( $current !== $original && $current !== $value ) { WP_CLI::error( 'Concurrent SEO edit.' ); }
}
$p->set_name( $new_name ); $p->set_slug( $new_slug ); $p->set_description( $description ); $p->set_short_description( $short );
if ( $p->get_changes() ) { $p->save(); }
foreach ( $seo as $key => $value ) { WPSEO_Meta::set_value( $key, $value, 1691 ); }
$alt = str_replace( $old_name, $new_name, $before['image_meta']['_wp_attachment_image_alt'][0] );
update_post_meta( 1690, '_wp_attachment_image_alt', $alt );
$image_update = array( 'ID' => 1690 );
foreach ( array( 'post_title', 'post_excerpt', 'post_content' ) as $key ) { $image_update[$key] = str_replace( $old_name, $new_name, $before['image'][$key] ); }
$result = wp_update_post( wp_slash( $image_update ), true );
if ( is_wp_error( $result ) ) { WP_CLI::error( $result->get_error_message() ); }
YoastSEO()->classes->get( \Yoast\WP\SEO\Integrations\Watchers\Indexable_Post_Watcher::class )->build_indexable( 1691 );
$p = wc_get_product( 1691 );
if ( $p->get_name() !== $new_name || $p->get_slug() !== $new_slug || $p->get_description() !== $description || $p->get_short_description() !== $short || get_post_meta( 1690, '_wp_attachment_image_alt', true ) !== $alt || hash_file( 'sha256', get_attached_file( 1690 ) ) !== $before['image_sha256'] ) { WP_CLI::error( 'Rename verification failed.' ); }
foreach ( $seo as $key => $value ) { if ( WPSEO_Meta::get_value( $key, 1691 ) !== $value ) { WP_CLI::error( 'SEO mismatch.' ); } }
foreach ( array( 'sku', 'status', 'regular_price', 'sale_price', 'price', 'stock_status', 'manage_stock', 'category_ids', 'image_id', 'gallery_image_ids', 'attributes' ) as $key ) {
    $current = $p->get_data()[$key]; $original = $before['data'][$key];
    // Taxonomy membership is a set; WooCommerce may reorder category IDs on save.
    if ( $key === 'category_ids' ) { sort( $current ); sort( $original ); }
    if ( wp_json_encode( $current ) !== wp_json_encode( $original ) ) { WP_CLI::error( 'Unrelated product data changed: ' . $key ); }
}
if ( get_post_meta( 1691, '_jd_import_fingerprint', true ) !== $before['meta']['_jd_import_fingerprint'][0] ) { WP_CLI::error( 'Import fingerprint changed.' ); }
$report = array( 'id' => 1691, 'sku' => 'JD-0086', 'name' => $new_name, 'description' => $description, 'short_description' => $short, 'old_url' => $before['old_url'], 'new_url' => get_permalink( 1691 ), 'slug' => $new_slug, 'seo' => $seo, 'image_id' => 1690, 'alt' => $alt, 'image_bytes_unchanged' => true, 'import_fingerprint_preserved' => true );
file_put_contents( $folder . '/report.json', wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" );
WP_CLI::success( 'JD-0086 renamed: name, descriptions, slug, Yoast fields, image title/caption/description and alt. Product facts and image file unchanged.' );
