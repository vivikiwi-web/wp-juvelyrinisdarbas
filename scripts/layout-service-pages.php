<?php
/**
 * Match service pages to Apie mus and create their published parent directory.
 * wp eval-file scripts/layout-service-pages.php dry-run|backup|pilot|restore-pilot|apply|verify /external/backup/directory
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    exit( 1 );
}
$mode = $args[0] ?? 'dry-run';
$folder = rtrim( $args[1] ?? '', '/' );
$root = dirname( __DIR__ );
$report_path = $root . '/project-files/seo/services-layout-report-2026-12-03.json';
$config = array(
    array( 'id' => 1610, 'image_key' => 'S4', 'text' => 'Vestuvinių ir sužadėtuvių žiedų, auskarų bei pakabukų gamybos galimybės pagal Jūsų idėją.' ),
    array( 'id' => 1607, 'image_key' => 'S1', 'text' => 'Papuošalo pažeidimo įvertinimas ir konkretaus dirbinio taisymo galimybių aptarimas.' ),
    array( 'id' => 1608, 'image_key' => 'S2', 'text' => 'Žiedo mažinimo ir didinimo galimybės, atsižvelgiant į jo konstrukciją ir medžiagą.' ),
    array( 'id' => 1609, 'image_key' => 'S3', 'text' => 'Metalinių, įskaitant titaninius, akinių rėmelių pažeidimų taisymo galimybių įvertinimas.' ),
    array( 'id' => 1611, 'image_key' => 'S5', 'text' => 'Mikroplazminio suvirinimo tinkamumo konkrečiam dirbinio pažeidimui įvertinimas.' ),
);
$images = json_decode( file_get_contents( $root . '/project-files/seo/images-import-report-2026-12-03.json' ), true, 512, JSON_THROW_ON_ERROR );
if ( home_url() !== 'http://juvelyrinisdarbas.local' || ! in_array( $mode, array( 'dry-run', 'backup', 'pilot', 'restore-pilot', 'apply', 'verify' ), true ) || ! shortcode_exists( 'jd_service_directory' ) ) {
    WP_CLI::error( 'Unexpected site, mode or missing service component.' );
}
if ( class_exists( 'WPBMap' ) ) {
    WPBMap::addAllMappedShortcodes();
}

function jd_service_snapshot( $id ) {
    $p = get_post( $id );
    return array( 'id' => $id, 'title' => $p->post_title, 'slug' => $p->post_name, 'status' => $p->post_status, 'parent' => $p->post_parent, 'content' => $p->post_content, 'image_id' => get_post_thumbnail_id( $id ), 'layout_marker' => get_post_meta( $id, '_jd_service_layout_version', false ), 'seo' => array( 'title' => WPSEO_Meta::get_value( 'title', $id ), 'metadesc' => WPSEO_Meta::get_value( 'metadesc', $id ), 'focuskw' => WPSEO_Meta::get_value( 'focuskw', $id ) ) );
}
function jd_service_save( $path, $data ) {
    if ( file_put_contents( $path, wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" ) === false ) {
        WP_CLI::error( 'Cannot save service layout report.' );
    }
}
function jd_service_cta() {
    return '[vc_row type="full-nopad" el_class="jd-cta-row"][vc_column][vc_empty_space height="60px"][jd_cta link="url:%2Fkontaktai%2F|title:|target:|rel:" eyebrow="PASLAUGOS VILNIUJE" title="Aptarkime Jūsų užklausą." text="Aprašykite savo idėją arba dirbinio pažeidimą. Susisiekite ir aptarkite tinkamą tolesnį žingsnį." button_title="Pateikti užklausą"][/vc_column][/vc_row]';
}
function jd_service_top( $title, $image ) {
    // Same 5/6 column, one-column inset and 47/43/47 px spacing as Apie mus.
    return '[vc_row type="boxed"][vc_column width="5/6" offset="vc_col-sm-offset-1"][vc_empty_space height="47px"][vc_column_text]<h1 class="jd-service-heading">' . esc_html( $title ) . '</h1>[/vc_column_text][/vc_column][/vc_row]'
        . '[vc_row type="boxed" el_class="jd-service-banner"][vc_column][vc_empty_space height="43px"][nm_banner center_content="" title_color="#181818" subtitle_color="#888888" image_id="' . (int) $image . '"][vc_empty_space height="47px"][/vc_column][/vc_row]';
}
function jd_service_expected( $old ) {
    if ( preg_match_all( '/\[vc_column_text\](.*?)\[\/vc_column_text\]/s', $old['content'], $matches ) !== 1 ) {
        WP_CLI::error( 'Expected one original text block; refusing to replace an edited layout.' );
    }
    return jd_service_top( $old['title'], $old['image_id'] )
        . '[vc_row type="boxed" el_class="jd-service-copy"][vc_column width="5/6" offset="vc_col-sm-offset-1"][vc_column_text]<p class="jd-service-back"><a href="/paslaugos/">← Visos paslaugos</a></p>'
        . $matches[1][0] . '[/vc_column_text][/vc_column][/vc_row]' . jd_service_cta();
}

foreach ( $config as $c ) {
    $p = get_post( $c['id'] );
    if ( ! $p || $p->post_type !== 'page' || ! in_array( $p->post_status, array( 'draft', 'publish' ), true ) || get_post_thumbnail_id( $p->ID ) !== (int) $images['images'][ $c['image_key'] ]['attachment_id'] ) {
        WP_CLI::error( 'Service identity or image changed.' );
    }
}
$locations = get_nav_menu_locations();
$menu_id = (int) ( $locations['main-menu'] ?? 0 );
$menu = $menu_id ? wp_get_nav_menu_items( $menu_id ) : false;
if ( ! $menu ) {
    WP_CLI::error( 'Expected an existing main navigation menu.' );
}
$parent = get_page_by_path( 'paslaugos' );
if ( $parent && get_post_meta( $parent->ID, '_jd_services_directory', true ) !== '2026-12-03' ) {
    WP_CLI::error( 'Paslaugos already exists outside this task; not replacing it.' );
}
if ( $mode === 'dry-run' ) {
    WP_CLI::line( wp_json_encode( array( 'service_pages' => 5, 'parent_exists' => (bool) $parent, 'reference_page' => 358, 'menu_id' => $menu_id, 'menu_items' => count( $menu ) ) ) );
    return;
}
if ( $folder === '' || $folder[0] !== '/' || strpos( $folder . '/', $root . '/' ) === 0 ) {
    WP_CLI::error( 'External backup directory required.' );
}
$backup_path = $folder . '/before.json';
if ( $mode === 'backup' ) {
    if ( ! is_dir( $folder ) && ! mkdir( $folder, 0700, true ) ) {
        WP_CLI::error( 'Cannot create backup folder.' );
    }
    $backup = array( 'home' => home_url(), 'about_content_sha256' => hash( 'sha256', get_post_field( 'post_content', 358 ) ), 'before' => array(), 'parent_existed' => $parent ? $parent->ID : null, 'menu_id' => $menu_id, 'menu' => array() );
    foreach ( $config as $c ) {
        $backup['before'][ $c['id'] ] = jd_service_snapshot( $c['id'] );
    }
    foreach ( $menu as $item ) {
        $backup['menu'][] = array( 'id' => $item->ID, 'order' => $item->menu_order, 'parent' => $item->menu_item_parent, 'title' => $item->title, 'object_id' => $item->object_id, 'type' => $item->type );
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
        WP_CLI::error( 'Recovery snapshot readback failed.' );
    }
    WP_CLI::success( 'Verified recovery snapshot for five services and navigation.' );
    return;
}
$backup = json_decode( file_get_contents( $backup_path ), true, 512, JSON_THROW_ON_ERROR );
if ( $backup['home'] !== home_url() || $backup['menu_id'] !== $menu_id || $backup['about_content_sha256'] !== hash( 'sha256', get_post_field( 'post_content', 358 ) ) ) {
    WP_CLI::error( 'Site, menu or reference changed after backup.' );
}
$report = is_file( $report_path ) ? json_decode( file_get_contents( $report_path ), true, 512, JSON_THROW_ON_ERROR ) : array( 'date' => '2026-12-03', 'reference' => 'Apie mus', 'services' => array() );
$selected = in_array( $mode, array( 'pilot', 'restore-pilot' ), true ) ? array( array( 'id' => 1607 ) ) : $config;
foreach ( $selected as $c ) {
    $old = $backup['before'][ $c['id'] ];
    $current = jd_service_snapshot( $c['id'] );
    if ( $current['title'] !== $old['title'] || $current['slug'] !== $old['slug'] || $current['image_id'] !== $old['image_id'] || $current['seo'] !== $old['seo'] || ! in_array( $current['content'], array( $old['content'], jd_service_expected( $old ) ), true ) ) {
        WP_CLI::error( 'Service content or metadata changed outside this task.' );
    }
}
if ( $mode === 'restore-pilot' ) {
    $old = $backup['before'][1607];
    wp_update_post( wp_slash( array( 'ID' => 1607, 'post_content' => $old['content'], 'post_status' => $old['status'], 'post_parent' => $old['parent'] ) ) );
    delete_post_meta( 1607, '_jd_service_layout_version' );
    foreach ( $old['layout_marker'] as $value ) {
        add_post_meta( 1607, '_jd_service_layout_version', $value );
    }
    if ( jd_service_snapshot( 1607 ) !== $old ) {
        WP_CLI::error( 'Pilot recovery mismatch.' );
    }
    $report['pilot_restore_verified'] = true;
    jd_service_save( $report_path, $report );
    WP_CLI::success( 'Original pilot layout restored and verified.' );
    return;
}

if ( $mode === 'apply' ) {
    $items = array();
    foreach ( $config as $c ) {
        $old = $backup['before'][ $c['id'] ];
        $items[] = array( 'title' => $old['title'], 'text' => $c['text'], 'image' => (string) $old['image_id'], 'link' => 'url:' . rawurlencode( '/paslaugos/' . $old['slug'] . '/' ) );
    }
    $parent_content = jd_service_top( 'Juvelyro paslaugos Vilniuje', $backup['before'][1607]['image_id'] )
        . '[vc_row type="boxed"][vc_column width="5/6" offset="vc_col-sm-offset-1"][vc_column_text]<p>Juvelyrinių dirbinių gamyba ir taisymas Vilniuje. Pasirinkite paslaugą, sužinokite, ką verta aptarti su juvelyru, ir susisiekite dėl savo idėjos arba dirbinio pažeidimo.</p>[/vc_column_text][vc_empty_space height="17px"][jd_service_directory items="' . rawurlencode( wp_json_encode( $items, JSON_UNESCAPED_UNICODE ) ) . '"][/vc_column][/vc_row]' . jd_service_cta();
    if ( ! $parent ) {
        $parent_id = wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Paslaugos', 'post_name' => 'paslaugos', 'post_content' => $parent_content, 'post_author' => (int) get_post_field( 'post_author', 358 ), 'comment_status' => 'closed', 'ping_status' => 'closed', 'meta_input' => array( '_jd_services_directory' => '2026-12-03', '_wpb_vc_js_status' => 'true' ) ) ), true );
        if ( is_wp_error( $parent_id ) ) {
            WP_CLI::error( $parent_id->get_error_message() );
        }
        $parent = get_post( $parent_id );
        $report['parent_id'] = $parent_id;
        jd_service_save( $report_path, $report );
    }
    elseif ( $parent->post_content !== $parent_content ) {
        WP_CLI::error( 'Existing service directory differs; refusing to overwrite.' );
    }
    foreach ( array( 'title' => 'Juvelyro paslaugos Vilniuje | Juvelyrinis darbas', 'metadesc' => 'Juvelyrinių dirbinių gamyba, papuošalų taisymas, žiedų dydžio keitimas ir metalinių akinių rėmelių remontas Vilniuje. Pasirinkite paslaugą.', 'focuskw' => 'juvelyro paslaugos Vilniuje' ) as $key => $value ) {
        WPSEO_Meta::set_value( $key, $value, $parent->ID );
    }
    set_post_thumbnail( $parent->ID, $backup['before'][1607]['image_id'] );
}
$changed = 0;
foreach ( $selected as $c ) {
    $old = $backup['before'][ $c['id'] ];
    $expected = jd_service_expected( $old );
    $desired_status = $mode === 'pilot' ? $old['status'] : 'publish';
    $desired_parent = $mode === 'pilot' ? $old['parent'] : (int) ( $parent->ID ?? 0 );
    if ( $mode !== 'verify' && ( get_post_field( 'post_content', $c['id'] ) !== $expected || get_post_status( $c['id'] ) !== $desired_status || (int) wp_get_post_parent_id( $c['id'] ) !== $desired_parent ) ) {
        $result = wp_update_post( wp_slash( array( 'ID' => $c['id'], 'post_content' => $expected, 'post_status' => $desired_status, 'post_parent' => $desired_parent, 'comment_status' => 'closed', 'ping_status' => 'closed' ) ), true );
        if ( is_wp_error( $result ) ) {
            WP_CLI::error( $result->get_error_message() );
        }
        update_post_meta( $c['id'], '_jd_service_layout_version', '2026-12-03' );
        ++$changed;
    }
    if ( get_post_field( 'post_content', $c['id'] ) !== $expected || get_post_status( $c['id'] ) !== $desired_status || (int) wp_get_post_parent_id( $c['id'] ) !== $desired_parent ) {
        WP_CLI::error( 'Service layout readback mismatch.' );
    }
    $report['services'][ $c['id'] ] = array( 'title' => $old['title'], 'url' => get_permalink( $c['id'] ), 'status' => get_post_status( $c['id'] ), 'image_id' => get_post_thumbnail_id( $c['id'] ) );
}
if ( $mode === 'apply' ) {
    if ( get_post_status( $parent->ID ) !== 'publish' ) {
        wp_update_post( array( 'ID' => $parent->ID, 'post_status' => 'publish' ) );
    }
    $report['parent_id'] = $parent->ID;
    $report['parent_url'] = get_permalink( $parent->ID );
    $menu_item_id = (int) ( $report['menu_item_id'] ?? 0 );
    if ( ! $menu_item_id ) {
        foreach ( wp_get_nav_menu_items( $menu_id ) as $item ) {
            if ( $item->object === 'page' && (int) $item->object_id === $parent->ID ) {
                $menu_item_id = $item->ID;
            }
        }
    }
    if ( ! $menu_item_id ) {
        $menu_item_id = wp_update_nav_menu_item( $menu_id, 0, array( 'menu-item-object-id' => $parent->ID, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-title' => 'Paslaugos', 'menu-item-status' => 'publish', 'menu-item-position' => 2 ) );
        if ( is_wp_error( $menu_item_id ) ) {
            WP_CLI::error( $menu_item_id->get_error_message() );
        }
    }
    $report['menu_item_id'] = $menu_item_id;
    // Keep existing menu items and submenus, adding the new page after Katalogas.
    $order = 1;
    foreach ( $backup['menu'] as $index => $item ) {
        if ( $index === 1 ) {
            wp_update_post( array( 'ID' => $menu_item_id, 'menu_order' => $order++ ) );
        }
        wp_update_post( array( 'ID' => $item['id'], 'menu_order' => $order++ ) );
    }
}
if ( $mode === 'verify' && ( ! $parent || get_post_status( $parent->ID ) !== 'publish' || ! ( $report['menu_item_id'] ?? 0 ) ) ) {
    WP_CLI::error( 'Directory or navigation missing.' );
}
$report['last_check'] = array( 'mode' => $mode, 'service_pages' => count( $selected ), 'changed_services' => $changed, 'reference_unchanged' => $backup['about_content_sha256'] === hash( 'sha256', get_post_field( 'post_content', 358 ) ) );
jd_service_save( $report_path, $report );
WP_CLI::line( wp_json_encode( $report['last_check'] ) );
