<?php
/** Enable Savoy's native featured image only for the illustrated editorial posts. */
function jd_enable_editorial_featured_image() {
    if ( ! is_singular( 'post' ) ) {
        return;
    }

    $post_id = get_queried_object_id();
    $image_id = (int) get_post_meta( $post_id, '_jd_editorial_image', true );
    if ( ! $image_id || $image_id !== (int) get_post_thumbnail_id( $post_id ) ) {
        return;
    }

    global $nm_theme_options;
    if ( is_array( $nm_theme_options ) ) {
        $nm_theme_options['single_post_display_featured_image'] = true;
    }
}
add_action( 'wp', 'jd_enable_editorial_featured_image', 20 );
