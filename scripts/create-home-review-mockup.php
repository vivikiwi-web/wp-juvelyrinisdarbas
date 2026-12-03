<?php
/** Local-only fictional layout copy, never real customer evidence. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! jd_reviews_is_local_mockup() ) { exit( 1 ); }
$folder = '/Users/vitalijvirsulo/Local Sites/juvelyrinisdarbas/backups/home-reviews-2026-12-03';
$key = 'jd_home_reviews_page_id';
$id = (int) get_option( $key );
if ( $id ) {
    if ( ! get_post_meta( $id, '_jd_reviews_local_mockup', true ) ) { WP_CLI::error( 'Existing configuration is not this mockup.' ); }
    WP_CLI::success( 'Mockup already exists; preserving all edits. Page ' . $id );
    return;
}
if ( ! is_dir( $folder ) && ! mkdir( $folder, 0700, true ) ) { WP_CLI::error( 'Cannot create recovery folder.' ); }
$before = array( 'home' => home_url(), 'option_existed' => false, 'option_value' => null, 'created_page_id' => null );
$file = $folder . '/before.json';
if ( file_exists( $file ) ) { WP_CLI::error( 'Recovery file exists; inspect before retrying.' ); }
file_put_contents( $file, wp_json_encode( $before, JSON_PRETTY_PRINT ) );
chmod( $file, 0600 );
if ( json_decode( file_get_contents( $file ), true ) !== $before ) { WP_CLI::error( 'Recovery readback mismatch.' ); }
// Test restoring only our previously absent setting, before creating any content.
add_option( $key, 0, '', false );
delete_option( $key );
if ( false !== get_option( $key, false ) ) { WP_CLI::error( 'Option recovery check failed.' ); }
$texts = array(
    'Norėjome paprasto, asmeniško papuošalo ir atėjome su keliomis idėjomis. Buvo malonu ramiai aptarti formą, dydį bei smulkias detales. Labiausiai patiko galimybė išsakyti savo pageidavimus ir kartu ieškoti mums tinkamo sprendimo. Dabar šis papuošalas primena svarbią mūsų šeimos progą.',
    'Kreipiausi dėl žiedo dydžio, nes seniai jo nebenešiojau. Pirmiausia aptarėme, ką būtų galima pakeisti, ir išsiaiškinome man rūpėjusius klausimus. Vertinu aiškų bendravimą ir dėmesį pačiam dirbiniui. Smagu vėl prisiminti papuošalą, kuris ilgai gulėjo dėžutėje.',
    'Vestuvinius žiedus rinkomės neskubėdami. Turėjome skirtingų minčių apie jų išvaizdą, todėl pokalbis padėjo susidėlioti, kas mums svarbiausia. Patiko dėmesys kasdieniam patogumui ir mažoms detalėms. Norėjome santūraus, asmeniško pasirinkimo, kurį būtų gera nešioti kiekvieną dieną.',
    'Nutrūkusi grandinėlė man buvo svarbi dėl prisiminimų. Norėjosi pirmiausia suprasti, ar ją įmanoma sutaisyti ir kaip atrodytų sujungimo vieta. Džiaugiuosi, kad galėjau užduoti klausimus ir aptarti savo lūkesčius. Tokiais atvejais man svarbus ramus ir atidus bendravimas.',
    'Dėl pažeistų metalinių akinių rėmelių nežinojau, nuo ko pradėti. Susisiekęs galėjau paaiškinti problemą ir aptarti, ką reikėtų parodyti meistrui. Patiko konkretus pokalbis apie mano atvejį ir galimus tolesnius žingsnius. Vertinu, kai atidžiai įsiklausoma į klausimą.',
    'Ieškojau dovanos, kuri turėtų asmeninę prasmę. Pradėjome nuo nedidelės idėjos ir aptarėme, kaip ją perteikti papuošale. Man patiko galimybė rinktis santūrias detales ir pasikalbėti apie bendrą vaizdą. Pats kūrimo aptarimas tapo gražia pasiruošimo dovanai dalimi.',
);
$items = array_map( fn( $text ) => array( 'text' => $text ), $texts );
$content = '[vc_row type="full-nopad"][vc_column][jd_home_reviews title="Klientų atsiliepimai" items="' . rawurlencode( wp_json_encode( $items, JSON_UNESCAPED_UNICODE ) ) . '"][/vc_column][/vc_row]';
$id = wp_insert_post( wp_slash( array(
    'post_type' => 'page', 'post_status' => 'publish',
    'post_title' => 'Pagrindinis — atsiliepimų maketas', 'post_name' => 'pagrindinio-atsiliepimai',
    'post_content' => $content, 'comment_status' => 'closed', 'ping_status' => 'closed',
    'meta_input' => array( '_jd_reviews_local_mockup' => '1', '_wpb_vc_js_status' => 'true', '_yoast_wpseo_meta-robots-noindex' => '1' ),
) ), true );
if ( is_wp_error( $id ) ) { WP_CLI::error( $id->get_error_message() ); }
$before['created_page_id'] = $id;
file_put_contents( $file, wp_json_encode( $before, JSON_PRETTY_PRINT ) );
update_option( $key, $id, false );
if ( get_post_field( 'post_content', $id ) !== $content || (int) get_option( $key ) !== $id ) { WP_CLI::error( 'Write readback failed.' ); }
WP_CLI::success( 'Created editable local mockup with six cards. Page ' . $id );
