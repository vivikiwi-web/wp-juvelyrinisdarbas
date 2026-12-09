<?php
/** Private local design mockup. Replace sample copy before a separate live rollout. */
defined( 'ABSPATH' ) || exit;

function jd_reviews_is_local_mockup() {
    // Check configured home URL, not the untrusted request Host header.
    return 'juvelyrinisdarbas.local' === wp_parse_url( home_url(), PHP_URL_HOST );
}

add_filter( 'body_class', function ( $classes ) {
    if ( jd_reviews_is_local_mockup() && is_front_page() && ! is_paged() && 'publish' === get_post_status( (int) get_option( 'jd_home_reviews_page_id' ) ) ) {
        $classes[] = 'jd-home-review-layout';
    }
    return $classes;
} );

add_action( 'vc_before_init', function () {
    if ( ! function_exists( 'vc_map' ) ) {
        return;
    }
    vc_map( array(
        'name' => 'Atsiliepimų slankiklis',
        'base' => 'jd_home_reviews',
        'category' => 'Juvelyrinis darbas',
        'description' => 'Vietinis maketas. Laikinus tekstus pakeiskite tikrais klientų atsiliepimais.',
        'params' => array(
            array( 'type' => 'textfield', 'heading' => 'Antraštė', 'param_name' => 'title', 'value' => 'Klientų atsiliepimai' ),
            array( 'type' => 'param_group', 'heading' => 'Atsiliepimai', 'param_name' => 'items', 'params' => array(
                array( 'type' => 'textarea', 'heading' => 'Tekstas', 'param_name' => 'text', 'admin_label' => true ),
            ) ),
        ),
    ) );
} );

add_shortcode( 'jd_home_reviews', function ( $atts ) {
    if ( ! jd_reviews_is_local_mockup() ) {
        return '';
    }
    $atts = shortcode_atts( array( 'title' => 'Klientų atsiliepimai', 'items' => '' ), $atts, 'jd_home_reviews' );
    $items = array_values( array_filter( jd_parse_param_group( $atts['items'] ), function ( $item ) {
        return is_array( $item ) && '' !== trim( (string) ( $item['text'] ?? '' ) );
    } ) );
    if ( ! $items ) {
        return '';
    }
    $id = wp_unique_id( 'jd-reviews-' );
    ob_start();
    ?>
    <section class="jd-reviews" aria-labelledby="<?php echo esc_attr( $id ); ?>-title" data-jd-reviews>
        <h2 id="<?php echo esc_attr( $id ); ?>-title"><?php echo esc_html( $atts['title'] ); ?></h2>
        <div class="jd-reviews__track" id="<?php echo esc_attr( $id ); ?>-track" tabindex="0" aria-label="Atsiliepimų kortelės">
            <?php foreach ( $items as $index => $item ) : ?>
                <blockquote class="jd-reviews__card" aria-label="<?php echo esc_attr( sprintf( 'Atsiliepimas %d iš %d', $index + 1, count( $items ) ) ); ?>">
                    <span class="jd-reviews__quote" aria-hidden="true">“</span>
                    <p><?php echo nl2br( esc_html( $item['text'] ) ); ?></p>
                </blockquote>
            <?php endforeach; ?>
        </div>
        <div class="jd-reviews__controls" hidden>
            <button type="button" class="jd-reviews__arrow" data-reviews-prev aria-label="Ankstesni atsiliepimai" aria-controls="<?php echo esc_attr( $id ); ?>-track">←</button>
            <div class="jd-reviews__dots" aria-label="Atsiliepimų puslapiai"></div>
            <button type="button" class="jd-reviews__arrow" data-reviews-next aria-label="Kiti atsiliepimai" aria-controls="<?php echo esc_attr( $id ); ?>-track">→</button>
            <span class="screen-reader-text" aria-live="polite" data-reviews-status></span>
        </div>
    </section>
    <?php
    return ob_get_clean();
} );

add_action( 'nm_after_shop', function () {
    if ( ! jd_reviews_is_local_mockup() || ! is_front_page() || is_paged() ) {
        return;
    }
    $page = get_post( jd_language_id( (int) get_option( 'jd_home_reviews_page_id' ) ) );
    if ( $page && 'publish' === $page->post_status && 'page' === $page->post_type && get_post_meta( $page->ID, '_jd_reviews_local_mockup', true ) ) {
        echo do_shortcode( $page->post_content ); // Escaped by the shortcode renderer.
    }
} );

add_action( 'wp_enqueue_scripts', function () {
    if ( jd_reviews_is_local_mockup() && ( is_front_page() || is_page( (int) get_option( 'jd_home_reviews_page_id' ) ) ) ) {
        $file = '/assets/js/home-reviews.js';
        wp_enqueue_script( 'jd-home-reviews', get_stylesheet_directory_uri() . $file, array(), (string) filemtime( get_stylesheet_directory() . $file ), true );
    }
} );

add_action( 'admin_bar_menu', function ( $bar ) {
    $page_id = jd_language_id( (int) get_option( 'jd_home_reviews_page_id' ) );
    if ( jd_reviews_is_local_mockup() && is_front_page() && $page_id && current_user_can( 'edit_post', $page_id ) ) {
        $bar->add_node( array( 'id' => 'jd-edit-home-reviews', 'title' => jd_t( 'Redaguoti atsiliepimus' ), 'href' => get_edit_post_link( $page_id ) ) );
    }
}, 90 );

add_action( 'admin_notices', function () {
    $screen = get_current_screen();
    if ( $screen && 'post' === $screen->base && in_array( (int) ( $_GET['post'] ?? 0 ), array( (int) get_option( 'jd_home_reviews_page_id' ), (int) apply_filters( 'wpml_object_id', (int) get_option( 'jd_home_reviews_page_id' ), 'page', false, 'ru' ) ), true ) ) {
        echo '<div class="notice notice-info"><p>Vietinis dizaino maketas: šeši tekstai yra išgalvoti. Prieš viešinimą pakeiskite juos tikrais klientų atsiliepimais. Šis blokas rodomas tik juvelyrinisdarbas.local; pagrindiniame domene jis automatiškai nerodomas.</p></div>';
    }
} );
