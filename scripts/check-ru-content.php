<?php
/** Read-only verification and URL inventory for the local Russian rollout. */
if (!defined('WP_CLI')||!WP_CLI)exit(1);
$args=array('verify',$args[0]??''); require __DIR__.'/apply-ru-content.php';
$report=array('counts'=>array(),'urls'=>array(),'issues'=>array(),'menus'=>$jd_ru_state['menus']);
foreach($plan['posts'] as $entry) {
 $id=$jd_ru_state['posts'][$entry['source_id']];$post=get_post($id);$type=$post->post_type;
 $report['counts'][$type]=($report['counts'][$type]??0)+1;
 if ($type==='wpcf7_contact_form')continue;
 do_action('wpml_switch_language','ru');$url=get_permalink($id);
 $report['urls'][]=array('source_id'=>$entry['source_id'],'id'=>$id,'type'=>$type,'url'=>$url,'title'=>$post->post_title,'source_page'=>in_array($entry['source_id'],array(757,1684),true));
 if(!in_array($entry['source_id'],array(21,757,1684),true)&&(!WPSEO_Meta::get_value('title',$id)||!WPSEO_Meta::get_value('metadesc',$id)))$report['issues'][]='Missing SEO: '.$id;
 if($type==='product') {
  $wc=wc_get_product($id);if($wc->get_sku()!==$by_source[$entry['source_id']]['data']['sku'])$report['issues'][]='SKU mismatch: '.$id;
  if(count($wc->get_category_ids())!==count($by_source[$entry['source_id']]['data']['category_ids']))$report['issues'][]='Category count mismatch: '.$id;
 }
 if($type==='post'&&(int)get_post_meta($id,'_jd_editorial_image',true)!==(int)get_post_thumbnail_id($id))$report['issues'][]='Missing article image flag: '.$id;
 if(get_post_meta($id,'_icl_lang_duplicate_of',true))$report['issues'][]='Dependent duplicate: '.$id;
}
foreach($plan['terms'] as $entry) {
 do_action('wpml_switch_language','ru');$id=$jd_ru_state['terms'][$entry['source_id']];$term=get_term($id,$entry['taxonomy']);
 if($term->name!==$entry['name'])$report['issues'][]='Term name mismatch: '.$id;
 if(in_array($entry['taxonomy'],array('product_cat','category'),true))$report['urls'][]=array('type'=>$entry['taxonomy'],'id'=>$id,'url'=>get_term_link($term),'title'=>$term->name,'source_page'=>false);
}
do_action('wpml_switch_language','ru');
if(jd_inquiry_form_id()!==$jd_ru_state['posts'][1292])$report['issues'][]='Incorrect RU CF7';
if(jd_validate_inquiry_items(array())->get_error_message()!=='Добавьте от одного до десяти изделий.')$report['issues'][]='RU validation not translated';
$report['generated_at']=gmdate('c');
file_put_contents(get_stylesheet_directory().'/project-files/ru/db-check.json',wp_json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n");
if($report['issues'])WP_CLI::error(wp_json_encode($report['issues'],JSON_UNESCAPED_UNICODE));
WP_CLI::success(wp_json_encode($report['counts']).'; taxonomy, SEO, independent translations and source integrity checked.');
