<?php
/** Add the owner-approved comfort-fit paragraph to service page 1610. WP-CLI only. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
$folder = rtrim( $args[0] ?? '', '/' );
$post = get_post( 1610 );
$paragraph = '<p>Gaminame 2,5–6,5 mm pločio vestuvinius žiedus su komforto zona viduje. Tokie žiedai pasižymi ypatingu švelnumu juos nešiojant.</p>';
$anchor = '<h2>Nuo ko pradėti?</h2>';
if ( home_url() !== 'http://juvelyrinisdarbas.local' || ! $post || $post->post_type !== 'page' || $post->post_name !== 'individuali-gamyba' || $post->post_status !== 'publish' || ! is_dir( $folder ) || $folder[0] !== '/' || strpos( realpath( $folder ) . '/', realpath( ABSPATH ) . '/' ) === 0 ) { WP_CLI::error( 'Unexpected site, page or recovery directory.' ); }
$file = $folder . '/before.json';
if ( ! is_file( $file ) ) {
    if ( substr_count( $post->post_content, $anchor ) !== 1 || strpos( $post->post_content, $paragraph ) !== false ) { WP_CLI::error( 'Unexpected insertion point or existing paragraph.' ); }
    $snapshot = array( 'home' => home_url(), 'post' => get_post( 1610, ARRAY_A ), 'meta' => get_post_meta( 1610 ), 'created_utc' => gmdate( 'c' ) );
    $json = wp_json_encode( $snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    $handle = fopen( $file, 'x' ); if ( ! $handle ) { WP_CLI::error( 'Cannot save immutable snapshot.' ); }
    chmod( $file, 0600 ); fwrite( $handle, $json ); fclose( $handle );
    if ( json_decode( file_get_contents( $file ), true ) !== json_decode( $json, true ) ) { WP_CLI::error( 'Snapshot readback failed.' ); }
}
$before = json_decode( file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
if ( $before['home'] !== home_url() || (int) $before['post']['ID'] !== 1610 ) { WP_CLI::error( 'Wrong recovery snapshot.' ); }
$expected = str_replace( $anchor, $paragraph . "\n" . $anchor, $before['post']['post_content'] );
if ( $post->post_content !== $expected ) {
    if ( $post->post_content !== $before['post']['post_content'] ) { WP_CLI::error( 'Concurrent edit; preserving it.' ); }
    $result = wp_update_post( wp_slash( array( 'ID' => 1610, 'post_content' => $expected ) ), true );
    if ( is_wp_error( $result ) ) { WP_CLI::error( $result->get_error_message() ); }
}
$after = get_post( 1610, ARRAY_A );
if ( $after['post_content'] !== $expected || substr_count( $after['post_content'], $paragraph ) !== 1 ) { WP_CLI::error( 'Paragraph verification failed.' ); }
foreach ( array( 'post_title', 'post_name', 'post_excerpt', 'post_status', 'post_parent', 'post_type' ) as $key ) { if ( $after[$key] !== $before['post'][$key] ) { WP_CLI::error( 'Unrelated page field changed.' ); } }
if ( get_post_meta( 1610 ) !== $before['meta'] ) { WP_CLI::error( 'Page metadata changed.' ); }
WP_CLI::success( 'Page 1610: one paragraph added after the introduction; remaining content, WPBakery layout and metadata preserved.' );
