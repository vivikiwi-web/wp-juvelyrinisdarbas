<?php
/** Update only the approved opening-hours line on Kontaktai; WP-CLI only. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
$mode = $args[0] ?? 'dry-run';
$folder = rtrim( $args[1] ?? '', '/' );
$post = get_post( 544 );
$old = '<li>I–IV: 09:00–18:00</li>';
$new = "<li>I: 11:00–17:00</li>\r\n \t<li>II–IV: 09:00–18:00</li>";
if ( home_url() !== 'http://juvelyrinisdarbas.local' || ! $post || $post->post_type !== 'page' || $post->post_name !== 'kontaktai' || ! in_array( $mode, array( 'dry-run', 'apply', 'verify' ), true ) ) { WP_CLI::error( 'Unexpected site, page or mode.' ); }
if ( $mode === 'dry-run' ) {
    WP_CLI::line( 'Page 544: split I–IV into I 11:00–17:00 and II–IV 09:00–18:00. Friday/Saturday unchanged; no Sunday hours added.' );
    if ( substr_count( $post->post_content, $old ) !== 1 && strpos( $post->post_content, $new ) === false ) { WP_CLI::error( 'Hours block changed; review first.' ); }
    return;
}
if ( ! is_dir( $folder ) || $folder[0] !== '/' || strpos( realpath( $folder ) . '/', realpath( ABSPATH ) . '/' ) === 0 ) { WP_CLI::error( 'Recovery directory outside WordPress required.' ); }
$file = $folder . '/before.json';
if ( ! is_file( $file ) ) {
    if ( $mode !== 'apply' ) { WP_CLI::error( 'Missing snapshot.' ); }
    $snapshot = array( 'home' => home_url(), 'post' => get_post( 544, ARRAY_A ), 'meta' => get_post_meta( 544 ), 'created_utc' => gmdate( 'c' ) );
    $json = wp_json_encode( $snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    $handle = fopen( $file, 'x' );
    if ( ! $handle ) { WP_CLI::error( 'Cannot create immutable snapshot.' ); }
    chmod( $file, 0600 ); fwrite( $handle, $json ); fclose( $handle );
    if ( json_decode( file_get_contents( $file ), true ) !== json_decode( $json, true ) ) { WP_CLI::error( 'Snapshot readback failed.' ); }
}
$before = json_decode( file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
if ( $before['home'] !== home_url() || (int) $before['post']['ID'] !== 544 || substr_count( $before['post']['post_content'], $old ) !== 1 ) { WP_CLI::error( 'Invalid recovery snapshot.' ); }
$expected = str_replace( $old, $new, $before['post']['post_content'] );
if ( $mode === 'apply' && $post->post_content !== $expected ) {
    if ( $post->post_content !== $before['post']['post_content'] ) { WP_CLI::error( 'Concurrent page edit; preserving it.' ); }
    $result = wp_update_post( wp_slash( array( 'ID' => 544, 'post_content' => $expected ) ), true );
    if ( is_wp_error( $result ) ) { WP_CLI::error( $result->get_error_message() ); }
}
$after = get_post( 544, ARRAY_A );
if ( $after['post_content'] !== $expected ) { WP_CLI::error( 'Unexpected content after update.' ); }
foreach ( array( 'post_title', 'post_name', 'post_excerpt', 'post_status', 'post_parent', 'post_type' ) as $key ) {
    if ( $after[$key] !== $before['post'][$key] ) { WP_CLI::error( 'Unrelated page field changed.' ); }
}
if ( get_post_meta( 544 ) !== $before['meta'] ) { WP_CLI::error( 'Page metadata changed; inspect separately.' ); }
WP_CLI::success( 'Page 544 verified: only the opening-hours line changed; WPBakery layout and metadata preserved.' );
