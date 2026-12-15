<?php
/** Language-aware adapters for the site's own components. Stored facts/option keys stay unchanged. */
defined( 'ABSPATH' ) || exit;
function jd_language() { return (string) apply_filters( 'wpml_current_language', 'lt' ); }
/** Bundled runtime translations: independent of development/import files. */
function jd_ru_catalog() {
    static $catalog;
    if ( ! isset( $catalog ) ) {
        require_once ABSPATH . WPINC . '/pomo/mo.php';
        $catalog = new MO();
        $path = get_stylesheet_directory() . '/languages/jd-interface-ru_RU.mo';
        if ( is_readable( $path ) ) { $catalog->import_from_file( $path ); }
    }
    return $catalog;
}
function jd_ru_dictionary() {
    static $map;
    if ( ! isset( $map ) ) {
        $map = array();
        foreach ( jd_ru_catalog()->entries as $entry ) {
            if ( $entry->singular !== '' && ! empty( $entry->translations[0] ) ) {
                $map[$entry->singular] = $entry->translations[0];
            }
        }
    }
    return $map;
}
function jd_t( $text ) {
    if ( jd_language() !== 'ru' || ! is_string( $text ) ) { return $text; }
    $map = jd_ru_dictionary();
    if ( isset( $map[$text] ) ) { return apply_filters( 'wpml_translate_single_string', $map[$text], 'Juvelyrinis darbas', $text, 'ru' ); }
    return strtr( $text, array_diff_key( $map, array_flip( array( 'By', 'on' ) ) ) );
}
function jd_translated_dictionary() {
    $keys = array_keys( jd_ru_dictionary() );
    return array_combine( $keys, array_map( 'jd_t', $keys ) );
}
function jd_language_id( $id, $type = 'page' ) { return (int) apply_filters( 'wpml_object_id', (int) $id, $type, true, jd_language() ); }
add_filter( 'gettext', function( $translated, $original, $domain ) {
    if ( jd_language() !== 'ru' || ( is_admin() && ! wp_doing_ajax() ) ) { return $translated; }
    return jd_t( isset( jd_ru_dictionary()[$original] ) ? $original : $translated );
}, 30, 3 );
add_filter( 'woocommerce_attribute_label', function( $label ) { return jd_t( $label ); }, 20 );
add_filter( 'do_shortcode_tag', function( $html, $tag ) {
    return in_array( $tag, array( 'jd_cta', 'jd_services', 'jd_service_directory', 'jd_home_reviews' ), true ) ? jd_t( $html ) : $html;
}, 20, 2 );
// Server validation messages keep the same error codes and data in both languages.
add_action( 'wp_error_added', function( $code, $message, $data, $error ) {
    if ( jd_language() === 'ru' && isset( $error->errors[$code] ) ) { $error->errors[$code] = array_map( 'jd_t', $error->errors[$code] ); }
}, 20, 4 );
add_filter( 'wp_get_attachment_image_attributes', function( $attrs, $attachment ) {
    if ( jd_language() !== 'ru' ) { return $attrs; }
    $id = jd_language_id( $attachment->ID, 'attachment' );
    if ( $id !== $attachment->ID ) { $attrs['alt'] = get_post_meta( $id, '_wp_attachment_image_alt', true ); }
    return $attrs;
}, 20, 2 );

/** Translate presentation settings without changing their Lithuanian stored values. */
function jd_translate_setting( $value ) {
    if ( jd_language() !== 'ru' || ( is_admin() && ! wp_doing_ajax() ) ) { return $value; }
    if ( is_array( $value ) ) { return array_map( 'jd_translate_setting', $value ); }
    if ( ! is_string( $value ) ) { return $value; }
    if ( strlen( $value ) < 4 ) { return $value; }
    if ( isset( jd_ru_dictionary()[$value] ) ) { return jd_t( $value ); }
    // Never translate identifiers, cookie names, URLs or JavaScript option values.
    if ( strpos( $value, '<' ) !== false ) { return preg_replace_callback( '/(?<=>)[^<>]+(?=<)/u', fn( $m ) => jd_t( $m[0] ), $value ); }
    return $value;
}
add_filter( 'option_nm_theme_options', 'jd_translate_setting', 30 );
add_filter( 'wpconsent_get_option', 'jd_translate_setting', 30 );
add_filter( 'woocommerce_display_product_attributes', function( $attributes ) {
    if ( jd_language() === 'ru' ) {
        foreach ( $attributes as &$attribute ) {
            $attribute['label'] = jd_t( $attribute['label'] );
            $attribute['value'] = jd_t( $attribute['value'] );
        }
        unset( $attribute );
    }
    return $attributes;
}, 30 );
// WPConsent stores category/service/cookie descriptions outside its gettext catalog.
foreach ( array( 'wpconsent_get_categories', 'wpconsent_get_cookies_from_cache', 'wpconsent_cookie_data', 'wpconsent_service_data', 'wpconsent_category_data' ) as $jd_cookie_filter ) {
    add_filter( $jd_cookie_filter, 'jd_translate_setting', 30 );
}
add_filter( 'wpconsent_preference_cookies_cache_key', function( $key ) { return $key . '_' . jd_language(); } );

add_filter( 'widget_title', 'jd_t', 30 );
// The catalog is the static front page in both languages. Its canonical URLs are
// already listed in page-sitemap.xml; Woo's extra archive aliases are redundant.
add_filter( 'wpseo_sitemap_post_type_first_links', function( $links, $post_type ) {
    if ( $post_type === 'product' && (int) get_option( 'page_on_front' ) === (int) get_option( 'woocommerce_shop_page_id' ) ) { return array(); }
    return $links;
}, 100, 2 );

/** A compact link to the other available translation, before Savoy's action icons. */
add_filter( 'nm_header_default_links', function( $links ) {
    $languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 1 ) );
    $target = jd_language() === 'ru' ? 'lt' : 'ru';
    if ( empty( $languages[$target]['url'] ) ) { return $links; }
    $label = $target === 'ru' ? 'Perjungti į rusų kalbą' : 'Перейти на литовский язык';
    $switch = sprintf(
        '<li class="jd-menu-language menu-item-default"><a href="%s" lang="%s" hreflang="%s" rel="alternate" aria-label="%s">%s</a></li>',
        esc_url( $languages[$target]['url'] ), esc_attr( $target ), esc_attr( $target ), esc_attr( $label ), esc_html( strtoupper( $target ) )
    );
    return array( 'jd_language' => $switch ) + $links;
} );
