<?php
/**
 * Add the generated images to 21 existing drafts. Does not publish anything.
 * wp eval-file scripts/attach-seo-images.php dry-run|backup|apply|verify|restore /external/backup/directory all|pilot
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    exit( 1 );
}
$mode = $args[0] ?? 'dry-run';
$folder = rtrim( $args[1] ?? '', '/' );
$scope = $args[2] ?? 'all';
$root = dirname( __DIR__ );
$manifest_path = $root . '/project-files/seo/images-2026-12-03.json';
$manifest = json_decode( file_get_contents( $manifest_path ), true, 512, JSON_THROW_ON_ERROR );
$jobs = $manifest['jobs'];
$report_path = $root . '/project-files/seo/images-import-report-2026-12-03.json';
if ( home_url() !== 'http://juvelyrinisdarbas.local' || count( $jobs ) !== 21 || ! in_array( $mode, array( 'dry-run', 'backup', 'apply', 'verify', 'restore' ), true ) || ! in_array( $scope, array( 'all', 'pilot' ), true ) ) {
    WP_CLI::error( 'Unexpected site, mode or scope.' );
}
if ( class_exists( 'WPBMap' ) ) {
    WPBMap::addAllMappedShortcodes();
}
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

function jd_image_snapshot( $id ) {
    $post = get_post( $id );
    $meta = get_post_meta( $id );
    unset( $meta['_thumbnail_id'], $meta['_jd_editorial_image'] );
    ksort( $meta );
    return array( 'id' => $id, 'title' => $post->post_title, 'type' => $post->post_type, 'status' => $post->post_status, 'slug' => $post->post_name, 'content' => $post->post_content, 'excerpt' => $post->post_excerpt, 'thumbnail_meta' => get_post_meta( $id, '_thumbnail_id', false ), 'marker_meta' => get_post_meta( $id, '_jd_editorial_image', false ), 'other_meta_hash' => hash( 'sha256', serialize( $meta ) ) );
}
function jd_image_content( $before, $image_id ) {
    if ( $before['type'] !== 'page' ) {
        return $before['content'];
    }
    $count = substr_count( $before['content'], '[vc_column_text]' );
    if ( $count !== 1 || strpos( $before['content'], 'jd-service-hero' ) !== false ) {
        WP_CLI::error( 'Page structure changed; refusing a blind hero insertion.' );
    }
    return str_replace( '[vc_column_text]', '[vc_single_image image="' . (int) $image_id . '" img_size="full" alignment="center" el_class="jd-service-hero"][vc_column_text]', $before['content'] );
}
function jd_image_save_report( $path, $report ) {
    if ( file_put_contents( $path, wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" ) === false ) {
        WP_CLI::error( 'Cannot save image recovery report.' );
    }
}

foreach ( $jobs as $job ) {
    $post = get_post( (int) $job['post_id'] );
    $file = $root . '/' . $job['asset_path'];
    if ( ! $post || $post->post_status !== 'draft' || ! get_post_meta( $post->ID, '_jd_seo_content_key', true ) || ! is_file( $file ) || hash_file( 'sha256', $file ) !== $job['sha256'] ) {
        WP_CLI::error( 'Draft identity or image file mismatch: ' . $job['key'] );
    }
}
if ( $mode === 'dry-run' ) {
    WP_CLI::line( wp_json_encode( array( 'images' => count( $jobs ), 'service_heroes' => 5, 'post_featured_images' => 16, 'publications' => 0 ) ) );
    return;
}
if ( $folder === '' || $folder[0] !== '/' || strpos( $folder . '/', $root . '/' ) === 0 ) {
    WP_CLI::error( 'Backup folder must be outside the repository.' );
}
$backup_path = $folder . '/images-before.json';
if ( $mode === 'backup' ) {
    if ( ! is_dir( $folder ) && ! mkdir( $folder, 0700, true ) ) {
        WP_CLI::error( 'Cannot create external backup folder.' );
    }
    $backup = array( 'home' => home_url(), 'manifest_sha256' => hash_file( 'sha256', $manifest_path ), 'before' => array() );
    foreach ( $jobs as $job ) {
        $backup['before'][ $job['post_id'] ] = jd_image_snapshot( (int) $job['post_id'] );
    }
    $handle = fopen( $backup_path, 'x' );
    if ( ! $handle ) {
        WP_CLI::error( 'Backup already exists or cannot be created.' );
    }
    chmod( $backup_path, 0600 );
    $bytes = wp_json_encode( $backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    if ( fwrite( $handle, $bytes ) !== strlen( $bytes ) ) {
        WP_CLI::error( 'Incomplete backup write.' );
    }
    fclose( $handle );
    if ( json_decode( file_get_contents( $backup_path ), true ) !== $backup ) {
        WP_CLI::error( 'Backup roundtrip mismatch.' );
    }
    WP_CLI::success( 'Verified recovery snapshot for 21 drafts.' );
    return;
}
$backup = json_decode( file_get_contents( $backup_path ), true, 512, JSON_THROW_ON_ERROR );
if ( $backup['home'] !== home_url() || $backup['manifest_sha256'] !== hash_file( 'sha256', $manifest_path ) ) {
    WP_CLI::error( 'Backup manifest mismatch.' );
}
$report = is_file( $report_path ) ? json_decode( file_get_contents( $report_path ), true, 512, JSON_THROW_ON_ERROR ) : array( 'date' => '2026-12-03', 'method' => 'built-in image_gen', 'images' => array(), 'publications' => 0 );
$selected = $scope === 'pilot' ? array_values( array_filter( $jobs, static fn( $j ) => in_array( $j['key'], array( 'S1', 'R1' ), true ) ) ) : $jobs;

// Preflight all selected objects before any mutation.
foreach ( $selected as $job ) {
    $id = (int) $job['post_id'];
    $before = $backup['before'][ $id ];
    $current = jd_image_snapshot( $id );
    foreach ( array( 'title', 'type', 'status', 'slug', 'excerpt', 'other_meta_hash' ) as $field ) {
        if ( $current[ $field ] !== $before[ $field ] ) {
            WP_CLI::error( 'Unrelated draft data changed: ' . $id );
        }
    }
    $attachment = (int) ( $report['images'][ $job['key'] ]['attachment_id'] ?? 0 );
    if ( $current['content'] !== $before['content'] && ( ! $attachment || $current['content'] !== jd_image_content( $before, $attachment ) ) ) {
        WP_CLI::error( 'Draft content changed outside this import: ' . $id );
    }
    if ( $current['thumbnail_meta'] !== $before['thumbnail_meta'] && get_post_thumbnail_id( $id ) !== $attachment ) {
        WP_CLI::error( 'Featured image was changed by another editor: ' . $id );
    }
}
$changed = 0;
foreach ( $selected as $job ) {
    $id = (int) $job['post_id'];
    $before = $backup['before'][ $id ];
    $attachment = (int) ( $report['images'][ $job['key'] ]['attachment_id'] ?? 0 );
    if ( $mode === 'apply' ) {
        if ( ! $attachment ) {
            $existing = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 2, 'fields' => 'ids', 'meta_key' => '_jd_editorial_asset_key', 'meta_value' => '2026-12-03:' . $job['key'] ) );
            if ( count( $existing ) > 1 ) {
                WP_CLI::error( 'Duplicate generated asset marker.' );
            }
            if ( $existing ) {
                $attachment = (int) $existing[0];
            }
            else {
                $temp = wp_tempnam( $job['slug'] . '.webp' );
                if ( ! copy( $root . '/' . $job['asset_path'], $temp ) ) {
                    WP_CLI::error( 'Cannot stage generated image.' );
                }
                $attachment = media_handle_sideload( array( 'name' => $job['slug'] . '.webp', 'tmp_name' => $temp ), $id, $job['alt'], array( 'post_excerpt' => 'Dirbtiniu intelektu sukurta teminė iliustracija.' ) );
                if ( is_wp_error( $attachment ) ) {
                    WP_CLI::error( $attachment->get_error_message() );
                }
                update_post_meta( $attachment, '_jd_editorial_asset_key', '2026-12-03:' . $job['key'] );
                update_post_meta( $attachment, '_jd_editorial_asset_sha256', $job['sha256'] );
                update_post_meta( $attachment, '_wp_attachment_image_alt', $job['alt'] );
            }
            if ( get_post_meta( $attachment, '_jd_editorial_asset_sha256', true ) !== $job['sha256'] ) {
                WP_CLI::error( 'Existing generated asset differs.' );
            }
            $report['images'][ $job['key'] ] = array( 'post_id' => $id, 'attachment_id' => $attachment, 'asset_path' => $job['asset_path'], 'alt' => $job['alt'], 'url' => wp_get_attachment_url( $attachment ) );
            jd_image_save_report( $report_path, $report );
        }
        $expected = jd_image_content( $before, $attachment );
        if ( get_post_thumbnail_id( $id ) !== $attachment || get_post_field( 'post_content', $id ) !== $expected || (int) get_post_meta( $id, '_jd_editorial_image', true ) !== $attachment ) {
            set_post_thumbnail( $id, $attachment );
            update_post_meta( $id, '_jd_editorial_image', $attachment );
            if ( get_post_field( 'post_content', $id ) !== $expected ) {
                $result = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $expected ) ), true );
                if ( is_wp_error( $result ) ) {
                    WP_CLI::error( $result->get_error_message() );
                }
            }
            ++$changed;
        }
    }
    elseif ( $mode === 'restore' ) {
        wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $before['content'] ) ) );
        foreach ( array( '_thumbnail_id' => 'thumbnail_meta', '_jd_editorial_image' => 'marker_meta' ) as $meta_key => $field ) {
            delete_post_meta( $id, $meta_key );
            foreach ( $before[ $field ] as $value ) {
                add_post_meta( $id, $meta_key, $value );
            }
        }
        if ( jd_image_snapshot( $id ) !== $before ) {
            WP_CLI::error( 'Image recovery mismatch: ' . $id );
        }
        ++$changed;
        continue;
    }
    if ( ! $attachment || get_post_thumbnail_id( $id ) !== $attachment || get_post_field( 'post_content', $id ) !== jd_image_content( $before, $attachment ) || get_post_meta( $attachment, '_wp_attachment_image_alt', true ) !== $job['alt'] ) {
        WP_CLI::error( 'Image verification mismatch: ' . $job['key'] );
    }
    $meta = wp_get_attachment_metadata( $attachment );
    if ( ! is_array( $meta ) || (int) $meta['width'] !== (int) $job['width'] || (int) $meta['height'] !== (int) $job['height'] || ! is_file( get_attached_file( $attachment ) ) ) {
        WP_CLI::error( 'Media dimensions or file mismatch.' );
    }
}
$report['last_check'] = array( 'mode' => $mode, 'scope' => $scope, 'objects' => count( $selected ), 'changed_objects' => $changed, 'verified' => true );
jd_image_save_report( $report_path, $report );
WP_CLI::line( wp_json_encode( $report['last_check'] ) );
