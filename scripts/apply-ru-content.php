<?php
/** Guarded local WPML import. Modes: pilot, all, verify. Journals live outside WordPress. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
global $jd_ru_source, $jd_ru_terms, $jd_ru_state, $jd_ru_journal_file;
$mode = $args[0] ?? 'verify'; $folder = rtrim( $args[1] ?? '', '/' );
$root = get_stylesheet_directory();
$plan = json_decode( file_get_contents( $root . '/project-files/ru/plan.json' ), true, 512, JSON_THROW_ON_ERROR );
$jd_ru_source = json_decode( file_get_contents( $root . '/project-files/ru/source.json' ), true, 512, JSON_THROW_ON_ERROR );
if ( home_url() !== 'http://juvelyrinisdarbas.local' || ! defined( 'ICL_SITEPRESS_VERSION' ) || apply_filters( 'wpml_default_language', null ) !== 'lt' || ! in_array( $mode, array( 'pilot', 'all', 'verify' ), true ) || ! is_file( $folder . '/before.sql' ) || strpos( realpath( $folder ) . '/', realpath( ABSPATH ) . '/' ) === 0 || hash_file( 'sha256', $root . '/project-files/ru/source.json' ) !== $plan['source_sha256'] ) { WP_CLI::error( 'Unexpected site, plan, mode or recovery directory.' ); }
$jd_ru_journal_file = $folder . '/translations.json';
$jd_ru_state = is_file( $jd_ru_journal_file ) ? json_decode( file_get_contents( $jd_ru_journal_file ), true, 512, JSON_THROW_ON_ERROR ) : array( 'posts' => array(), 'terms' => array(), 'media' => array(), 'menus' => array(), 'menu_items' => array() );
$by_source = array_column( $jd_ru_source['posts'], null, 'id' );
$jd_ru_terms = array_column( $plan['terms'], null, 'source_id' );
function jd_ru_journal() {
    global $jd_ru_state, $jd_ru_journal_file;
    file_put_contents( $jd_ru_journal_file, wp_json_encode( $jd_ru_state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" ); chmod( $jd_ru_journal_file, 0600 );
}
function jd_ru_id( $id, $type ) { return (int) apply_filters( 'wpml_object_id', $id, $type, false, 'ru' ); }
function jd_ru_term( $id ) {
    global $jd_ru_state, $jd_ru_terms;
    if ( isset( $jd_ru_state['terms'][$id] ) ) { return $jd_ru_state['terms'][$id]; }
    $t = $jd_ru_terms[$id];
    $existing = jd_ru_id( $id, $t['taxonomy'] );
    $parent = $t['parent'] ? jd_ru_term( $t['parent'] ) : 0;
    do_action( 'wpml_switch_language', 'ru' );
    $values = array( 'slug' => $t['slug'] . ( is_numeric( $t['slug'] ) ? '-ru' : '' ), 'description' => $t['description'], 'parent' => $parent );
    if ( $existing ) {
        // WPML setup creates two empty default categories. Translate those in place.
        $previous = get_term( $existing, $t['taxonomy'] );
        if ( ! in_array( $existing, array( 74,75 ), true ) || $previous->name !== 'Без рубрики' || $previous->count ) { WP_CLI::error( 'Existing edited Russian term: ' . $id ); }
        $jd_ru_state['existing_terms_before'][$existing] = (array) $previous; jd_ru_journal();
        $created = wp_update_term( $existing, $t['taxonomy'], array_merge( $values, array( 'name' => $t['name'] ) ) );
    } else { $created = wp_insert_term( $t['name'], $t['taxonomy'], $values ); }
    if ( is_wp_error( $created ) ) { WP_CLI::error( $created->get_error_message() ); }
    $type = 'tax_' . $t['taxonomy'];
    $trid = apply_filters( 'wpml_element_trid', null, $t['source_tt_id'], $type );
    do_action( 'wpml_set_element_language_details', array( 'element_id' => (int) $created['term_taxonomy_id'], 'element_type' => $type, 'trid' => $trid, 'language_code' => 'ru', 'source_language_code' => 'lt' ) );
    $jd_ru_state['terms'][$id] = (int) $created['term_id']; jd_ru_journal();
    if ( $t['taxonomy'] === 'product_cat' || $t['taxonomy'] === 'category' ) {
        WPSEO_Taxonomy_Meta::set_values( (int) $created['term_id'], $t['taxonomy'], array( 'wpseo_title' => $t['seo']['title'], 'wpseo_desc' => $t['seo']['description'], 'wpseo_focuskw' => $t['seo']['focus'] ) );
    }
    return (int) $created['term_id'];
}
function jd_ru_media( $id, $title, $alt ) {
    global $jd_ru_state;
    if ( isset( $jd_ru_state['media'][$id] ) ) { return $jd_ru_state['media'][$id]; }
    $translated = jd_ru_id( $id, 'attachment' );
    if ( ! $translated ) { $translated = apply_filters( 'wpml_copy_post_to_language', (int) $id, 'ru', false ); }
    if ( ! is_numeric( $translated ) || (int) $translated === (int) $id ) { WP_CLI::error( 'Could not translate attachment: ' . $id ); }
    $translated = (int) $translated;
    $jd_ru_state['media'][$id] = $translated; jd_ru_journal();
    wp_update_post( wp_slash( array( 'ID' => $translated, 'post_title' => $title, 'post_excerpt' => '', 'post_content' => '' ) ) );
    update_post_meta( $translated, '_wp_attachment_image_alt', $alt );
    return $translated;
}
function jd_ru_originals_unchanged() {
    global $jd_ru_source;
    do_action( 'wpml_switch_language', 'lt' );
    foreach ( $jd_ru_source['posts'] as $s ) {
        $p = get_post( $s['id'] );
        foreach ( array( 'post_title' => 'title', 'post_name' => 'slug', 'post_content' => 'content', 'post_excerpt' => 'excerpt', 'post_status' => 'status' ) as $field => $key ) { if ( $p->$field !== $s[$key] ) { WP_CLI::error( 'Lithuanian source changed: ' . $s['id'] . ' ' . $field ); } }
        if ( $s['type'] === 'product' ) {
            $p = wc_get_product( $s['id'] );
            foreach ( array( 'sku','regular_price','sale_price','stock_status','manage_stock','image_id','gallery_image_ids','category_ids' ) as $key ) {
                $current = $p->get_data()[$key]; $old = $s['data'][$key];
                if ( $key === 'category_ids' ) {
                    // WCML caches language-filtered terms within a bulk copy request.
                    // Verify the stored relationship set, not that presentation cache.
                    global $wpdb;
                    $current = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT tt.term_id FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=r.term_taxonomy_id WHERE r.object_id=%d AND tt.taxonomy='product_cat'", $s['id'] ) ) );
                    sort( $current ); sort( $old );
                }
                if ( wp_json_encode( $current ) !== wp_json_encode( $old ) ) { WP_CLI::error( 'Lithuanian product facts changed: ' . $s['id'] . ' ' . $key ); }
            }
        }
        foreach ( array( 'title'=>'title', 'metadesc'=>'description', 'focuskw'=>'focus' ) as $meta=>$key ) { if ( WPSEO_Meta::get_value( $meta, $s['id'] ) !== $s['seo'][$key] ) { WP_CLI::error( 'Lithuanian SEO changed: ' . $s['id'] ); } }
        foreach ( $s['images'] as $im ) { if ( get_post_meta( $im['id'], '_wp_attachment_image_alt', true ) !== $im['alt'] ) { WP_CLI::error( 'Lithuanian image alt changed.' ); } }
    }
}
jd_ru_originals_unchanged();
$selected = $mode === 'pilot' ? array_values( array_filter( $plan['posts'], fn( $p ) => in_array( $p['source_id'], array( 544, 1691 ), true ) ) ) : $plan['posts'];
if ( $mode !== 'verify' ) {
    foreach ( $plan['terms'] as $term ) { jd_ru_term( $term['source_id'] ); }
    foreach ( $selected as $p ) {
        $sid = $p['source_id'];
        if ( ! empty( $jd_ru_state['completed'][$sid] ) ) { continue; }
        $id = $jd_ru_state['posts'][$sid] ?? 0;
        if ( ! $id ) {
            if ( jd_ru_id( $sid, $p['type'] ) ) { WP_CLI::error( 'Existing unowned Russian post: ' . $sid ); }
            do_action( 'wpml_switch_language', 'lt' );
            $id = apply_filters( 'wpml_copy_post_to_language', $sid, 'ru', false );
            if ( ! is_numeric( $id ) || (int) $id === $sid ) { WP_CLI::error( 'WPML copy failed: ' . $sid ); }
            $id = (int) $id; $jd_ru_state['posts'][$sid] = $id; jd_ru_journal();
        }
        do_action( 'wpml_switch_language', 'ru' );
        $result = wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $p['title'], 'post_name' => $p['slug'], 'post_content' => $p['content'], 'post_excerpt' => $p['excerpt'], 'post_status' => 'draft' ) ), true );
        if ( is_wp_error( $result ) ) { WP_CLI::error( $result->get_error_message() ); }
        foreach ( array( '_jd_catalog_id','_jd_import_fingerprint','_jd_custom_request','_jd_is_ring','_jd_is_pair','_jd_preference_fields','_jd_reviews_local_mockup' ) as $key ) { if ( metadata_exists( 'post', $sid, $key ) ) { update_post_meta( $id, $key, get_post_meta( $sid, $key, true ) ); } }
        foreach ( array( 'title' => 'title','metadesc' => 'description','focuskw' => 'focus' ) as $key => $value ) { WPSEO_Meta::set_value( $key, $p['seo'][$value], $id ); }
        foreach ( array( 'product_cat','category','post_tag' ) as $tax ) {
            if ( ! is_object_in_taxonomy( $p['type'], $tax ) ) { continue; }
            do_action( 'wpml_switch_language', 'lt' );
            $ids = wp_get_object_terms( $sid, $tax, array( 'fields' => 'ids' ) );
            $translated_terms = array_map( fn( $t ) => jd_ru_term( $t ), $ids );
            do_action( 'wpml_switch_language', 'ru' );
            wp_set_object_terms( $id, $translated_terms, $tax );
        }
        $images = array(); foreach ( $p['images'] as $image ) { $images[] = jd_ru_media( $image['source_id'], $image['title'], $image['alt'] ); }
        if ( $images ) { update_post_meta( $id, '_thumbnail_id', $images[0] ); if ( get_post_meta( $sid, '_jd_editorial_image', true ) ) { update_post_meta( $id, '_jd_editorial_image', $images[0] ); } if ( $p['type'] === 'product' ) { update_post_meta( $id, '_product_image_gallery', implode( ',', array_slice( $images, 1 ) ) ); } }
        if ( $p['type'] === 'wpcf7_contact_form' ) { $form = WPCF7_ContactForm::get_instance( $id ); $form->set_properties( $p['form_properties'] ); $form->save(); update_post_meta( $id, '_locale', 'ru_RU' ); }
        $jd_ru_state['completed'][$sid] = true; jd_ru_journal();
        WP_CLI::log( $sid . ' → ' . $id . ' ' . $p['title'] );
    }
    // Publish before resolving permalinks; draft URLs use query IDs instead of final paths.
    foreach ( $selected as $p ) { wp_update_post( array( 'ID' => $jd_ru_state['posts'][$p['source_id']], 'post_status' => $p['status'] ) ); }
    // Rewrite links after all translated target IDs are known, including encoded WPBakery groups.
    $links = array( '/'=>'/ru/' );
    foreach ( $jd_ru_state['posts'] as $sid => $id ) { $links[wp_make_link_relative( get_permalink( $sid ) )] = wp_make_link_relative( get_permalink( $id ) ); }
    foreach ( $plan['terms'] as $term ) { $from=get_term_link( (int)$term['source_id'], $term['taxonomy'] ); $to=get_term_link( $jd_ru_state['terms'][$term['source_id']], $term['taxonomy'] ); if ( ! is_wp_error($from) && ! is_wp_error($to) ) { $links[wp_make_link_relative($from)] = wp_make_link_relative($to); } }
    uksort( $links, fn($a,$b)=>strlen($b)<=>strlen($a) );
    $rewrite = function( $content ) use ($links) {
        $content=preg_replace_callback('/items="([^"]*)"/',function($m)use($links){ $items=json_decode(rawurldecode($m[1]),true); if(!is_array($items))return $m[0]; array_walk_recursive($items,function(&$v)use($links){if(is_string($v)){foreach($links as $from=>$to){if($from==='/')continue;$v=str_replace(rawurlencode($from),rawurlencode($to),$v);$v=str_replace($from,$to,$v);}}}); return 'items="'.rawurlencode(wp_json_encode($items,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).'"'; },$content);
        foreach($links as $from=>$to){if($from==='/')continue; $content=str_replace(array('href="'.$from.'"','shop_link="'.$from.'"','url:'.rawurlencode($from).'|'),array('href="'.$to.'"','shop_link="'.$to.'"','url:'.rawurlencode($to).'|'),$content);}
        return $content;
    };
    foreach ( $selected as $p ) {
        $id = $jd_ru_state['posts'][$p['source_id']];
        $parent = $by_source[$p['source_id']]['parent'];
        wp_update_post( wp_slash( array( 'ID'=>$id, 'post_parent'=>$parent ? ( $jd_ru_state['posts'][$parent] ?? $parent ) : 0, 'post_content'=>$rewrite($p['content']), 'post_status'=>$p['status'] ) ) );
        YoastSEO()->classes->get( \Yoast\WP\SEO\Integrations\Watchers\Indexable_Post_Watcher::class )->build_indexable( $id );
    }
}
jd_ru_originals_unchanged();
foreach ( $selected as $p ) {
    $id=jd_ru_id($p['source_id'],$p['type']); $post=get_post($id);
    if(!$id || !$post || $post->post_title!==$p['title'] || $post->post_status!==$p['status'] || get_post_meta($id,'_icl_lang_duplicate_of',true)){WP_CLI::error('Russian translation verification failed: '.$p['source_id']);}
}
jd_ru_journal();
WP_CLI::success( $mode . ': ' . count($selected) . ' translations linked to originals; Lithuanian content/facts unchanged.' );
