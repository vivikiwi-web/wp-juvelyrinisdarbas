<?php
/** Local integration verification. One temporary request, no mail; own fixture removed. */
if(!defined('WP_CLI')||!WP_CLI||home_url()!=='http://juvelyrinisdarbas.local'||!current_user_can('manage_woocommerce'))WP_CLI::error('Local administrator required.');
$assert=function($ok,$message){if(!$ok)throw new RuntimeException($message);};
$previous=jd_language();$order=null;
$no_mail=function(){throw new RuntimeException('Unexpected mail attempt blocked.');};
add_filter('pre_wp_mail',$no_mail);
try {
 foreach(array('lt','ru') as $lang) {
  do_action('wpml_switch_language',$lang);
  $args=array('post_type'=>'product','post_status'=>'publish','wc_query'=>'product_query','orderby'=>'menu_order title','order'=>'ASC','posts_per_page'=>-1,'fields'=>'ids');
  $full=new WP_Query($args);$assert(count($full->posts)===95,'Expected 95 products in '.$lang);
  $paginated=array();for($page=1;$page<=6;$page++){$part=new WP_Query(array_merge($args,array('posts_per_page'=>16,'paged'=>$page)));$paginated=array_merge($paginated,$part->posts);}
  $assert($paginated===$full->posts&&count(array_unique($paginated))===95,'Unstable pagination in '.$lang);
  $first=wc_get_product($full->posts[0]);$terms=wp_get_object_terms($first->get_id(),'product_cat',array('fields'=>'slugs'));
  $assert(in_array(jd_catalog_category_priority()[0],$terms,true),'Category ordering broken in '.$lang);
 }
 do_action('wpml_switch_language','ru');
 $id=jd_language_id(1691,'product');$product=wc_get_product($id);$fields=jd_preference_fields($product);
 $assert($fields['material']['options']['gold']==='Золото','RU option label missing');
 $stock=array($product->get_stock_status(),$product->get_stock_quantity(),$product->get_manage_stock());
 $items=array(array('product_id'=>$id,'mode'=>'custom','preferences'=>array('material'=>'gold')));
 $assert(!is_wp_error(jd_validate_inquiry_items($items)),'Translated values rejected');
 $bad=$items;$bad[0]['preferences']['material']='forged';$assert(is_wp_error(jd_validate_inquiry_items($bad)),'Forged choice accepted');
 $token=wp_generate_uuid4();$contact=array('name'=>'Локальная проверка RU','phone'=>'+37060000000','email'=>'ru-test@example.invalid');
 $order=jd_create_inquiry_order($items,$contact,$token);$assert($order instanceof WC_Order,'Request creation failed');
 $assert($order->get_meta('wpml_language')==='ru','Wrong request language');
 $repeat=jd_create_inquiry_order($items,$contact,$token);$assert($repeat instanceof WC_Order&&$repeat->get_id()===$order->get_id(),'Request duplicated');
 $line=current($order->get_items());$assert($line->get_name()==='Серьги «Кольца»'&&$line->get_meta('Желаемый материал')==='Золото','Russian request details missing');
 $assert(!$order->needs_payment()&&false===apply_filters('woocommerce_can_reduce_order_stock',true,$order),'Request allows payment/stock reduction');
 $fresh=wc_get_product($id);$assert($stock===array($fresh->get_stock_status(),$fresh->get_stock_quantity(),$fresh->get_manage_stock()),'Stock changed');
 do_action('wpml_switch_language','lt');$assert(jd_t('Pateikti užklausą')==='Pateikti užklausą','LT text changed');
 WP_CLI::success('95 products per language; ordering/pagination, RU options/validation, one idempotent RU request, no payment/stock changes/mail; LT preserved.');
} finally {
 if($order instanceof WC_Order&&$order->get_created_via()==='jd-inquiry'&&$order->get_billing_email()==='ru-test@example.invalid')$order->delete(true);
 remove_filter('pre_wp_mail',$no_mail);do_action('wpml_switch_language',$previous);
}
