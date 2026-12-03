<?php
/**
 * Creates new SEO content as DRAFTS only. Never replaces existing posts.
 * wp eval-file scripts/create-seo-content-drafts.php dry-run|backup|create|verify /absolute/backup/directory
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}
$mode = $args[0] ?? 'dry-run';
$folder = rtrim( $args[1] ?? '', '/' );
$root = dirname( __DIR__ );
$source_path = $root . '/project-files/seo/content-drafts-2026-12-02.json';
$report_path = $root . '/project-files/seo/content-import-report-2026-12-02.json';
$data = json_decode( file_get_contents( $source_path ), true, 512, JSON_THROW_ON_ERROR );
$rows = array_merge( $data['services'], $data['articles'] );
// WPBakery normally registers its lazy shortcodes on `template_redirect`, absent in CLI.
if ( class_exists( 'WPBMap' ) ) {
	WPBMap::addAllMappedShortcodes();
}
if ( home_url() !== 'http://juvelyrinisdarbas.local' || count( $rows ) !== 21 || ! class_exists( 'WPSEO_Meta' ) || ! shortcode_exists( 'vc_column_text' ) ) {
	WP_CLI::error( 'Unexpected site, content scope or missing dependencies.' );
}
if ( ! in_array( $mode, array( 'dry-run', 'backup', 'create', 'create-pilot', 'restore-pilot', 'verify' ), true ) ) {
	WP_CLI::error( 'Unknown mode.' );
}

$groups = array(
	'remontas' => 'Papuošalų remontas',
	'vestuviniai-ziedai' => 'Vestuviniai žiedai',
	'suzadetuviu-ziedai' => 'Sužadėtuvių žiedai',
	'ziedai' => 'Žiedai',
	'auskarai' => 'Auskarai',
	'pakabukai' => 'Pakabukai',
);
$group_for_prefix = array( 'R' => 'remontas', 'W' => 'vestuviniai-ziedai', 'E' => 'suzadetuviu-ziedai', 'Z' => 'ziedai', 'A' => 'auskarai', 'P' => 'pakabukai' );
function jd_seo_draft_content( $row ) {
	return $row['type'] === 'page' ? '[vc_row][vc_column][vc_column_text]' . $row['html'] . '[/vc_column_text][/vc_column][/vc_row]' : $row['html'];
}
function jd_seo_find_draft( $row ) {
	$ids = get_posts( array( 'post_type' => $row['type'], 'post_status' => array( 'draft', 'pending', 'publish', 'private', 'future', 'trash' ), 'numberposts' => 2, 'fields' => 'ids', 'meta_key' => '_jd_seo_content_key', 'meta_value' => $row['key'] ) );
	if ( count( $ids ) > 1 ) {
		WP_CLI::error( 'Duplicate content marker: ' . $row['key'] );
	}
	return $ids ? (int) $ids[0] : 0;
}
function jd_seo_check_draft( $id, $row ) {
	$p = get_post( $id );
	if ( ! $p || $p->post_status !== 'draft' || $p->post_title !== $row['title'] || $p->post_name !== $row['slug'] || $p->post_content !== jd_seo_draft_content( $row ) || $p->post_excerpt !== $row['excerpt'] ) {
		WP_CLI::error( 'Draft was changed or published; refusing to overwrite: ' . $id );
	}
	foreach ( array( 'title' => 'seo_title', 'metadesc' => 'seo_description', 'focuskw' => 'focus' ) as $meta => $field ) {
		if ( WPSEO_Meta::get_value( $meta, $id ) !== $row[ $field ] ) {
			WP_CLI::error( 'Draft SEO mismatch: ' . $id );
		}
	}
}

$existing = array();
foreach ( $rows as $row ) {
	$id = jd_seo_find_draft( $row );
	if ( $id ) {
		jd_seo_check_draft( $id, $row );
	}
	else {
		$collision = get_page_by_path( $row['slug'], OBJECT, $row['type'] );
		if ( $collision ) {
			WP_CLI::error( 'Existing content has the requested slug; not replacing: ' . $row['slug'] );
		}
	}
	$existing[ $row['key'] ] = $id;
}

if ( $mode === 'dry-run' ) {
	WP_CLI::line( wp_json_encode( array( 'services' => count( $data['services'] ), 'articles' => count( $data['articles'] ), 'new_drafts' => count( array_filter( $existing, static fn( $id ) => ! $id ) ), 'existing_drafts' => count( array_filter( $existing ) ), 'publications' => 0 ) ) );
	return;
}
if ( $folder === '' || ! is_dir( $folder ) || strpos( $folder . '/', $root . '/' ) === 0 ) {
	WP_CLI::error( 'Existing external backup directory required.' );
}
$backup_path = $folder . '/content-before.json';
if ( $mode === 'backup' ) {
	$terms = array();
	foreach ( $groups as $slug => $name ) {
		$term = get_term_by( 'slug', $slug, 'category' );
		$terms[ $slug ] = $term ? array( 'id' => $term->term_id, 'name' => $term->name ) : null;
	}
	$backup = array( 'home' => home_url(), 'source_sha256' => hash_file( 'sha256', $source_path ), 'existing_ids' => $existing, 'existing_categories' => $terms, 'created_utc' => gmdate( 'c' ), 'recovery' => 'No existing posts will be modified. New IDs and categories are recorded after each creation in content-import-report-2026-12-02.json; revert only those newly created drafts after checking their markers and unchanged content.' );
	$bytes = wp_json_encode( $backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	$handle = fopen( $backup_path, 'x' );
	if ( ! $handle ) {
		WP_CLI::error( 'Backup already exists or cannot be created.' );
	}
	chmod( $backup_path, 0600 );
	if ( fwrite( $handle, $bytes ) !== strlen( $bytes ) ) {
		WP_CLI::error( 'Incomplete backup write.' );
	}
	fclose( $handle );
	if ( json_decode( file_get_contents( $backup_path ), true ) !== $backup ) {
		WP_CLI::error( 'Backup verification failed.' );
	}
	WP_CLI::success( 'Verified content baseline outside Git.' );
	return;
}
if ( ! is_file( $backup_path ) ) {
	WP_CLI::error( 'Missing content baseline.' );
}
$backup = json_decode( file_get_contents( $backup_path ), true, 512, JSON_THROW_ON_ERROR );
if ( $backup['home'] !== home_url() || $backup['source_sha256'] !== hash_file( 'sha256', $source_path ) ) {
	WP_CLI::error( 'Content baseline mismatch.' );
}
$report = is_file( $report_path ) ? json_decode( file_get_contents( $report_path ), true, 512, JSON_THROW_ON_ERROR ) : array( 'date' => '2026-12-02', 'status' => 'drafts only', 'source_sha256' => hash_file( 'sha256', $source_path ), 'new_category_ids' => array(), 'drafts' => array(), 'publications' => 0 );
if ( $report['source_sha256'] !== hash_file( 'sha256', $source_path ) ) {
	WP_CLI::error( 'Report source mismatch.' );
}
$save_report = static function () use ( &$report, $report_path ) {
	if ( file_put_contents( $report_path, wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" ) === false ) {
		WP_CLI::error( 'Cannot save recovery report.' );
	}
};
$pilot = in_array( $mode, array( 'create-pilot', 'restore-pilot' ), true );
$work_rows = $pilot ? array_slice( $rows, 0, 1 ) : $rows;
if ( $mode === 'restore-pilot' ) {
	$row = $work_rows[0];
	$id = jd_seo_find_draft( $row );
	if ( ! $id || $backup['existing_ids'][ $row['key'] ] || ( $report['drafts'][ $row['key'] ]['id'] ?? 0 ) !== $id ) {
		WP_CLI::error( 'Pilot recovery may only remove the draft newly created by this import.' );
	}
	jd_seo_check_draft( $id, $row );
	if ( ! wp_delete_post( $id, true ) || jd_seo_find_draft( $row ) ) {
		WP_CLI::error( 'Pilot recovery failed.' );
	}
	unset( $report['drafts'][ $row['key'] ] );
	$report['pilot_restore_verified'] = true;
	$save_report();
	WP_CLI::success( 'Pilot draft removed; existing content untouched.' );
	return;
}
$category_ids = array();
foreach ( $pilot ? array() : $groups as $slug => $name ) {
	$term = get_term_by( 'slug', $slug, 'category' );
	if ( ! $term && $mode === 'create' ) {
		$new = wp_insert_term( $name, 'category', array( 'slug' => $slug ) );
		if ( is_wp_error( $new ) ) {
			WP_CLI::error( $new->get_error_message() );
		}
		$report['new_category_ids'][ $slug ] = (int) $new['term_id'];
		$save_report();
		$term = get_term( (int) $new['term_id'], 'category' );
	}
	if ( ! $term ) {
		WP_CLI::error( 'Missing content category: ' . $slug );
	}
	$category_ids[ $slug ] = (int) $term->term_id;
}
$created = 0;
foreach ( $work_rows as $row ) {
	$id = $existing[ $row['key'] ];
	if ( ! $id && in_array( $mode, array( 'create', 'create-pilot' ), true ) ) {
		$post = array( 'post_type' => $row['type'], 'post_status' => 'draft', 'post_author' => (int) get_post_field( 'post_author', 10 ), 'post_title' => $row['title'], 'post_name' => $row['slug'], 'post_content' => jd_seo_draft_content( $row ), 'post_excerpt' => $row['excerpt'], 'meta_input' => array( '_jd_seo_content_key' => $row['key'], '_jd_seo_proposed_path' => $row['proposed_path'], '_yoast_wpseo_title' => $row['seo_title'], '_yoast_wpseo_metadesc' => $row['seo_description'], '_yoast_wpseo_focuskw' => $row['focus'] ) );
		if ( $row['type'] === 'page' ) {
			$post['meta_input']['_wpb_vc_js_status'] = 'true';
		}
		else {
			$post['post_category'] = array( $category_ids[ $group_for_prefix[ $row['key'][0] ] ] );
		}
		$id = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		$report['drafts'][ $row['key'] ] = array( 'id' => $id, 'type' => $row['type'], 'title' => $row['title'], 'status' => 'draft', 'edit_url' => admin_url( 'post.php?post=' . $id . '&action=edit' ), 'proposed_path' => $row['proposed_path'], 'content_sha256' => hash( 'sha256', jd_seo_draft_content( $row ) ) );
		$save_report();
		++$created;
	}
	if ( ! $id ) {
		WP_CLI::error( 'Missing draft: ' . $row['key'] );
	}
	jd_seo_check_draft( $id, $row );
	if ( $row['type'] === 'post' && wp_get_post_categories( $id ) !== array( $category_ids[ $group_for_prefix[ $row['key'][0] ] ] ) ) {
		WP_CLI::error( 'Draft category mismatch.' );
	}
	if ( $row['type'] === 'page' && strpos( do_shortcode( get_post_field( 'post_content', $id ) ), '[vc_' ) !== false ) {
		WP_CLI::error( 'Unrendered WPBakery shortcode.' );
	}
}
$report['verified_drafts'] = count( $work_rows );
$report['verified_categories'] = count( $category_ids );
$report['images'] = 'Not added. No generated image is presented as an actual repair or workshop photograph.';
$report['url_note'] = 'Proposed paths are stored for the publication stage. Existing public URLs, Blog title/slug and permalink settings are unchanged.';
$save_report();
WP_CLI::line( wp_json_encode( array( 'mode' => $mode, 'created_drafts' => $created, 'verified_drafts' => count( $work_rows ), 'categories' => count( $category_ids ), 'publications' => 0 ) ) );
