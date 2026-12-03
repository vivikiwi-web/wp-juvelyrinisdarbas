<?php
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! jd_reviews_is_local_mockup() ) { exit( 1 ); }
$ids = jd_content_source_page_ids();
sort( $ids );
if ( $ids !== array( 757, 1684 ) ) { WP_CLI::error( 'Unexpected source pages.' ); }
$folder = '/Users/vitalijvirsulo/Local Sites/juvelyrinisdarbas/backups/content-sources-2026-12-03';
if ( ! is_dir( $folder ) && ! mkdir( $folder, 0700, true ) ) { WP_CLI::error( 'Cannot create recovery directory.' ); }
$file = $folder . '/before.json';
if ( ! file_exists( $file ) ) {
    $before = array();
    foreach ( $ids as $id ) {
        $before[$id] = array( 'meta_noindex' => get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', false ), 'content_sha256' => hash( 'sha256', get_post_field( 'post_content', $id ) ), 'status' => get_post_status( $id ) );
    }
    file_put_contents( $file, wp_json_encode( $before, JSON_PRETTY_PRINT ) );
    chmod( $file, 0600 );
    if ( json_decode( file_get_contents( $file ), true ) !== $before ) { WP_CLI::error( 'Backup readback failed.' ); }
}
$before = json_decode( file_get_contents( $file ), true );
foreach ( $ids as $id ) {
    if ( $before[$id]['content_sha256'] !== hash( 'sha256', get_post_field( 'post_content', $id ) ) ) { WP_CLI::error( 'Content changed after snapshot.' ); }
    WPSEO_Meta::set_value( 'meta-robots-noindex', '1', $id );
    if ( '1' !== get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true ) ) { WP_CLI::error( 'Noindex readback failed.' ); }
}
WP_CLI::success( 'Both content sources set noindex, with unchanged content and status.' );
