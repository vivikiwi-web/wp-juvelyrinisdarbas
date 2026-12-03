<?php
/** Editable service overview cards for WPBakery. */
function jd_register_service_directory() {
    if ( ! function_exists( 'vc_map' ) ) {
        return;
    }
    vc_map( array(
        'name' => esc_html__( 'Paslaugų sąrašas', 'savoy-child' ),
        'base' => 'jd_service_directory',
        'category' => esc_html__( 'Juvelyrinis darbas', 'savoy-child' ),
        'description' => esc_html__( 'Paslaugų nuotraukos, aprašymai ir nuorodos.', 'savoy-child' ),
        'params' => array( array(
            'type' => 'param_group',
            'heading' => esc_html__( 'Paslaugos', 'savoy-child' ),
            'param_name' => 'items',
            'params' => array(
                array( 'type' => 'attach_image', 'heading' => esc_html__( 'Nuotrauka', 'savoy-child' ), 'param_name' => 'image' ),
                array( 'type' => 'textfield', 'heading' => esc_html__( 'Pavadinimas', 'savoy-child' ), 'param_name' => 'title', 'admin_label' => true ),
                array( 'type' => 'textarea', 'heading' => esc_html__( 'Aprašymas', 'savoy-child' ), 'param_name' => 'text' ),
                array( 'type' => 'vc_link', 'heading' => esc_html__( 'Paslaugos nuoroda', 'savoy-child' ), 'param_name' => 'link' ),
            ),
        ) ),
    ) );
}
add_action( 'vc_before_init', 'jd_register_service_directory' );

function jd_shortcode_service_directory( $atts ) {
    $atts = shortcode_atts( array( 'items' => '' ), $atts, 'jd_service_directory' );
    $items = jd_parse_param_group( $atts['items'] );
    $html = '';
    foreach ( $items as $item ) {
        $title = sanitize_text_field( $item['title'] ?? '' );
        $text = sanitize_textarea_field( $item['text'] ?? '' );
        $link = jd_parse_vc_link( $item['link'] ?? '' );
        $url = esc_url( $link['url'] );
        if ( $title === '' || $url === '' ) {
            continue;
        }
        $image_id = absint( $item['image'] ?? 0 );
        // The card title supplies its accessible name; the image is decorative here.
        $image = $image_id ? wp_get_attachment_image( $image_id, 'large', false, array( 'alt' => '', 'loading' => 'lazy' ) ) : '';
        $target = $link['target'] === '_blank' ? ' target="_blank" rel="noopener noreferrer"' : '';
        $html .= '<article class="jd-service-card"><a class="jd-service-card__anchor" href="' . $url . '"' . $target . '>';
        if ( $image ) {
            $html .= '<div class="jd-service-card__image">' . $image . '</div>';
        }
        $html .= '<h2>' . esc_html( $title ) . '</h2>';
        if ( $text !== '' ) {
            $html .= '<p>' . esc_html( $text ) . '</p>';
        }
        $html .= '<span class="jd-service-card__link">' . esc_html__( 'Plačiau', 'savoy-child' ) . ' <span aria-hidden="true">→</span></span>';
        $html .= '</a></article>';
    }
    return $html === '' ? '' : '<div class="jd-service-directory">' . $html . '</div>';
}
add_shortcode( 'jd_service_directory', 'jd_shortcode_service_directory' );
