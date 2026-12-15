<?php
/** Finalize only the Russian objects owned by the guarded import journal. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
$backup_folder = $args[0] ?? '';
$args = array( 'verify', $backup_folder );
require __DIR__ . '/apply-ru-content.php';
do_action( 'wpml_switch_language', 'ru' );
foreach ( $jd_ru_source['menus'] as $menu ) {
    $sid = $menu['id'];
    $mid = $jd_ru_state['menus'][$sid] ?? 0;
    if ( ! $mid ) {
        $existing = jd_ru_id( $sid, 'nav_menu' );
        if ( $existing ) { WP_CLI::error( 'Unowned Russian menu exists: ' . $sid ); }
        $mid = wp_create_nav_menu( $menu['name'] . ' RU' );
        if ( is_wp_error( $mid ) ) { WP_CLI::error( $mid->get_error_message() ); }
        $jd_ru_state['menus'][$sid] = $mid; jd_ru_journal();
        $original = get_term( $sid, 'nav_menu' ); $translated = get_term( $mid, 'nav_menu' );
        do_action( 'wpml_set_element_language_details', array( 'element_id'=>$translated->term_taxonomy_id, 'element_type'=>'tax_nav_menu', 'trid'=>apply_filters('wpml_element_trid',null,$original->term_taxonomy_id,'tax_nav_menu'), 'language_code'=>'ru','source_language_code'=>'lt' ) );
    }
    foreach ( $menu['items'] as $item ) {
        $object_id = jd_ru_id( (int)$item['object_id'], $item['object'] );
        if ( ! $object_id ) { WP_CLI::error( 'Missing translated menu target: ' . $item['ID'] ); }
        $id = wp_update_nav_menu_item( $mid, $jd_ru_state['menu_items'][$item['ID']] ?? 0, array(
            'menu-item-object-id'=>$object_id, 'menu-item-object'=>$item['object'], 'menu-item-type'=>$item['type'],
            'menu-item-title'=>jd_t($item['title']), 'menu-item-status'=>'publish', 'menu-item-position'=>$item['menu_order'],
            'menu-item-parent-id'=>$jd_ru_state['menu_items'][$item['menu_item_parent']] ?? 0,
            'menu-item-classes'=>implode(' ', $item['classes']), 'menu-item-target'=>$item['target'], 'menu-item-xfn'=>$item['xfn'],
        ) );
        if ( is_wp_error($id) ) { WP_CLI::error($id->get_error_message()); }
        $jd_ru_state['menu_items'][$item['ID']] = $id; jd_ru_journal();
        do_action( 'wpml_set_element_language_details', array( 'element_id'=>$id,'element_type'=>'post_nav_menu_item','trid'=>apply_filters('wpml_element_trid',null,$item['ID'],'post_nav_menu_item'),'language_code'=>'ru','source_language_code'=>'lt' ) );
    }
}
$string_languages=array();
foreach ( jd_ru_catalog()->entries as $entry ) { $string_languages[$entry->singular]=$entry->context; }
foreach ( jd_ru_dictionary() as $original => $translation ) {
    $lang = $string_languages[$original] ?? 'lt';
    $string_id = icl_register_string( 'Juvelyrinis darbas', $original, $original, false, $lang );
    if ( ! $string_id || ! icl_add_string_translation( $string_id,'ru',$translation,ICL_TM_COMPLETE ) ) { WP_CLI::error('String translation failed: '.$original); }
    $jd_ru_state['strings'][$original] = $string_id;
}
jd_ru_journal();
foreach ( $jd_ru_state['posts'] as $sid=>$id ) {
    update_post_meta($id, \WPML\Core\SharedKernel\Component\Post\Domain\TranslationEditorPreference::POST_META_KEY_INDEPENDENT, 'yes');
    if ( get_post_meta($sid,'_jd_editorial_image',true) ) { update_post_meta($id,'_jd_editorial_image',(int)get_post_thumbnail_id($id)); }
}
// All URLs are collected in the explicit language of the source and target.
$links=array();
foreach ( $jd_ru_state['posts'] as $sid=>$id ) {
    if ( get_post_type($sid)==='wpcf7_contact_form' ) { continue; }
    do_action('wpml_switch_language','lt'); $from=wp_make_link_relative(get_permalink($sid));
    do_action('wpml_switch_language','ru'); $to=wp_make_link_relative(get_permalink($id));
    if ($from && $to) { $links[$from]=$to; }
}
foreach ( $plan['terms'] as $term ) {
    do_action('wpml_switch_language','lt'); $from=get_term_link((int)$term['source_id'],$term['taxonomy']);
    do_action('wpml_switch_language','ru'); $to=get_term_link($jd_ru_state['terms'][$term['source_id']],$term['taxonomy']);
    if (!is_wp_error($from)&&!is_wp_error($to)) {$links[wp_make_link_relative($from)]=wp_make_link_relative($to);}
}
unset($links['/']); uksort($links,fn($a,$b)=>strlen($b)<=>strlen($a));
$rewrite_link = function($v) use($links) {
    $v=preg_replace_callback('/url:([^|"\s]+)/',function($m)use($links){
        $url=rawurldecode($m[1]); $path=wp_make_link_relative($url);
        return isset($links[$path]) ? 'url:'.rawurlencode($links[$path]) : $m[0];
    },$v);
    foreach ($links as $from=>$to) {
        // Exact link tokens avoid doubling the /ru/ prefix on repeated runs.
        $v=str_replace(array('href="'.$from.'"','shop_link="'.$from.'"','url:'.rawurlencode($from).'|'),array('href="'.$to.'"','shop_link="'.$to.'"','url:'.rawurlencode($to).'|'),$v);
    }
    return $v;
};
foreach ($jd_ru_state['posts'] as $sid=>$id) {
    $post=get_post($id); $content=$post->post_content;
    // Translate static WPBakery banner/gallery image records; share original files.
    $content=preg_replace_callback('/\b(image_id|alt_image_id|image|icon)="(\d+)"/', function($m)use($post){
        if (!wp_attachment_is_image((int)$m[2]) || apply_filters('wpml_element_language_code',null,array('element_id'=>(int)$m[2],'element_type'=>'post_attachment'))==='ru')return $m[0];
        $source_alt=get_post_meta((int)$m[2],'_wp_attachment_image_alt',true);
        $image_id=jd_ru_media((int)$m[2],$post->post_title,$source_alt ? $post->post_title : '');
        return $m[1].'="'.$image_id.'"';
    },$content);
    $content=preg_replace_callback('/items="([^"]*)"/',function($m)use($rewrite_link,$links){
        $items=json_decode(rawurldecode($m[1]),true); if(!is_array($items))return $m[0];
        array_walk_recursive($items,function(&$v,$key)use($rewrite_link,$links){
            if(!is_string($v))return;
            if(in_array($key,array('image','image_id','icon'),true)&&ctype_digit($v)&&wp_attachment_is_image((int)$v)&&apply_filters('wpml_element_language_code',null,array('element_id'=>(int)$v,'element_type'=>'post_attachment'))!=='ru') {
                $alt=get_post_meta((int)$v,'_wp_attachment_image_alt',true);$v=(string)jd_ru_media((int)$v,'Ювелирные изделия и услуги',$alt ? 'Ювелирные изделия и услуги в Вильнюсе' : '');return;
            }
            foreach($links as $from=>$to) { $v=str_replace('url:'.rawurlencode($from).'|','url:'.rawurlencode($to).'|',$v); }
            $v=$rewrite_link($v);
        });
        return 'items="'.rawurlencode(wp_json_encode($items,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).'"';
    },$content);
    $content=$rewrite_link($content);
    if ($content!==$post->post_content) { wp_update_post(wp_slash(array('ID'=>$id,'post_content'=>$content))); }
}
jd_ru_originals_unchanged(); jd_ru_journal();
WP_CLI::success('Russian menus, strings, editorial images and static media finalized.');
