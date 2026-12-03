<?php
/**
 * Close blog comments, then publish only the 16 prepared editorial articles.
 * wp eval-file scripts/publish-seo-articles.php dry-run|backup|comments|publish|verify /external/backup/directory
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    exit( 1 );
}
$mode = $args[0] ?? 'dry-run';
$folder = rtrim( $args[1] ?? '', '/' );
$root = dirname( __DIR__ );
$content = json_decode( file_get_contents( $root . '/project-files/seo/content-import-report-2026-12-02.json' ), true, 512, JSON_THROW_ON_ERROR );
$images = json_decode( file_get_contents( $root . '/project-files/seo/images-import-report-2026-12-03.json' ), true, 512, JSON_THROW_ON_ERROR );
$report_path = $root . '/project-files/seo/publication-report-2026-12-03.json';
if ( home_url() !== 'http://juvelyrinisdarbas.local' || ! in_array( $mode, array( 'dry-run', 'backup', 'comments', 'publish', 'verify' ), true ) ) {
    WP_CLI::error( 'Unexpected site or mode.' );
}
$articles = array();
foreach ( $content['drafts'] as $key => $record ) {
    if ( $record['type'] !== 'post' ) {
        continue;
    }
    $p = get_post( (int) $record['id'] );
    $image = $images['images'][ $key ]['attachment_id'] ?? 0;
    if ( ! $p || ! in_array( $p->post_status, array( 'draft', 'publish' ), true ) || get_post_meta( $p->ID, '_jd_seo_content_key', true ) !== $key || $p->post_title !== $record['title'] || hash( 'sha256', $p->post_content ) !== $record['content_sha256'] || ! $image || get_post_thumbnail_id( $p->ID ) !== (int) $image ) {
        WP_CLI::error( 'Article identity, content or image mismatch: ' . $key );
    }
    $articles[ $key ] = $p->ID;
}
if ( count( $articles ) !== 16 ) {
    WP_CLI::error( 'Expected exactly 16 prepared articles.' );
}
$all_blog = get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'auto-draft' ), 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
if ( $mode === 'dry-run' ) {
    WP_CLI::line( wp_json_encode( array( 'prepared_articles' => count( $articles ), 'all_existing_blog_records_to_close' => count( $all_blog ), 'other_content_will_not_be_published' => true ) ) );
    return;
}
if ( $folder === '' || $folder[0] !== '/' || strpos( $folder . '/', $root . '/' ) === 0 ) {
    WP_CLI::error( 'External backup directory required.' );
}
$backup_path = $folder . '/publication-before.json';
if ( $mode === 'backup' ) {
    if ( ! is_dir( $folder ) && ! mkdir( $folder, 0700, true ) ) {
        WP_CLI::error( 'Cannot create backup folder.' );
    }
    $backup = array( 'home' => home_url(), 'default_comment_status' => get_option( 'default_comment_status' ), 'default_ping_status' => get_option( 'default_ping_status' ), 'posts' => array(), 'prepared_articles' => $articles );
    foreach ( $all_blog as $p ) {
        $backup['posts'][ $p->ID ] = array( 'id' => $p->ID, 'title' => $p->post_title, 'status' => $p->post_status, 'comment_status' => $p->comment_status, 'ping_status' => $p->ping_status, 'post_date' => $p->post_date, 'post_date_gmt' => $p->post_date_gmt, 'content_hash' => hash( 'sha256', $p->post_content ) );
    }
    $handle = fopen( $backup_path, 'x' );
    if ( ! $handle ) {
        WP_CLI::error( 'Backup exists or cannot be created.' );
    }
    chmod( $backup_path, 0600 );
    $bytes = wp_json_encode( $backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    if ( fwrite( $handle, $bytes ) !== strlen( $bytes ) ) {
        WP_CLI::error( 'Incomplete backup write.' );
    }
    fclose( $handle );
    if ( json_decode( file_get_contents( $backup_path ), true ) !== $backup ) {
        WP_CLI::error( 'Backup readback failed.' );
    }
    WP_CLI::success( 'Verified comment and publication recovery snapshot.' );
    return;
}
$backup = json_decode( file_get_contents( $backup_path ), true, 512, JSON_THROW_ON_ERROR );
if ( $backup['home'] !== home_url() || $backup['prepared_articles'] !== $articles ) {
    WP_CLI::error( 'Backup scope mismatch.' );
}
foreach ( $backup['posts'] as $old ) {
    $p = get_post( $old['id'] );
    if ( ! $p || $p->post_title !== $old['title'] || hash( 'sha256', $p->post_content ) !== $old['content_hash'] ) {
        WP_CLI::error( 'Existing blog content changed after backup.' );
    }
}
$report = is_file( $report_path ) ? json_decode( file_get_contents( $report_path ), true, 512, JSON_THROW_ON_ERROR ) : array( 'date' => '2026-12-03', 'site' => home_url(), 'articles' => array(), 'emails_attempted' => 0 );
// Publishing local previews must never trigger actual email delivery.
add_filter( 'pre_wp_mail', static function () use ( &$report ) { ++$report['emails_attempted']; return true; }, PHP_INT_MAX );

if ( $mode === 'comments' ) {
    update_option( 'default_comment_status', 'closed' );
    update_option( 'default_ping_status', 'closed' );
    $changed = 0;
    foreach ( $all_blog as $p ) {
        if ( $p->comment_status !== 'closed' || $p->ping_status !== 'closed' ) {
            $result = wp_update_post( array( 'ID' => $p->ID, 'comment_status' => 'closed', 'ping_status' => 'closed' ), true );
            if ( is_wp_error( $result ) ) {
                WP_CLI::error( $result->get_error_message() );
            }
            ++$changed;
        }
    }
    $report['comments'] = array( 'records_checked' => count( $all_blog ), 'records_changed' => $changed, 'future_comments' => 'closed', 'future_pings' => 'closed' );
}
foreach ( $all_blog as $p ) {
    if ( comments_open( $p->ID ) || pings_open( $p->ID ) ) {
        WP_CLI::error( 'Comments or pings are still open: ' . $p->ID );
    }
}
if ( get_option( 'default_comment_status' ) !== 'closed' || get_option( 'default_ping_status' ) !== 'closed' ) {
    WP_CLI::error( 'Future comment settings are not closed.' );
}
if ( $mode === 'publish' ) {
    $changed = 0;
    foreach ( $articles as $key => $id ) {
        if ( get_post_status( $id ) !== 'publish' ) {
            $result = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
            if ( is_wp_error( $result ) ) {
                WP_CLI::error( $result->get_error_message() );
            }
            ++$changed;
        }
    }
    $report['published_this_run'] = $changed;
}
if ( in_array( $mode, array( 'publish', 'verify' ), true ) ) {
    foreach ( $articles as $key => $id ) {
        if ( get_post_status( $id ) !== 'publish' || comments_open( $id ) || pings_open( $id ) ) {
            WP_CLI::error( 'Published article state mismatch.' );
        }
        $report['articles'][ $key ] = array( 'id' => $id, 'title' => get_the_title( $id ), 'url' => get_permalink( $id ), 'status' => get_post_status( $id ), 'comments' => 'closed', 'pings' => 'closed', 'image_id' => get_post_thumbnail_id( $id ) );
    }
    foreach ( $backup['posts'] as $old ) {
        if ( ! in_array( (int) $old['id'], $articles, true ) && get_post_status( $old['id'] ) !== $old['status'] ) {
            WP_CLI::error( 'Unrelated blog status changed.' );
        }
    }
}
file_put_contents( $report_path, wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" );
WP_CLI::line( wp_json_encode( array( 'mode' => $mode, 'comment_records_checked' => count( $all_blog ), 'published_articles' => count( $report['articles'] ), 'published_this_run' => $mode === 'publish' ? $report['published_this_run'] : 0, 'emails_attempted' => $report['emails_attempted'] ) ) );
