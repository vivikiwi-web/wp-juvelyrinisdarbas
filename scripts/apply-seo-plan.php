<?php
/**
 * One-off, guarded Yoast import. Run only through `wp eval-file`.
 * Arguments: dry-run|backup|apply|verify|restore|verify-restored, backup directory, all|pilot.
 * Backups must be outside the theme/repository. No content or product writes.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

$mode   = $args[0] ?? 'dry-run';
$folder = rtrim( $args[1] ?? '', '/' );
$scope  = $args[2] ?? 'all';
$root   = dirname( __DIR__ );
$plan_path = $root . '/project-files/seo/seo-plan-2026-12-02.json';
$plan = json_decode( file_get_contents( $plan_path ), true, 512, JSON_THROW_ON_ERROR );

if ( ! in_array( $mode, array( 'dry-run', 'backup', 'apply', 'verify', 'restore', 'verify-restored' ), true ) || ! in_array( $scope, array( 'all', 'pilot' ), true ) ) {
	WP_CLI::error( 'Unknown mode or scope.' );
}
if ( home_url() !== 'http://juvelyrinisdarbas.local' || ! class_exists( 'WPSEO_Meta' ) || ! class_exists( 'WPSEO_Taxonomy_Meta' ) ) {
	WP_CLI::error( 'Expected local site and active Yoast SEO.' );
}

// Metadata only: 85 products, four editorial pages, six categories and two utility pages.
$targets = array();
foreach ( $plan['products'] as $p ) {
	$post = get_post( (int) $p['id'] );
	if ( ! $post || $post->post_type !== 'product' || $post->post_status !== 'publish' || get_post_meta( $post->ID, '_sku', true ) !== $p['sku'] || $post->post_title !== $p['name'] ) {
		WP_CLI::error( 'Product identity changed: ' . $p['sku'] );
	}
	$targets[ 'post:' . $post->ID ] = array( 'kind' => 'post', 'id' => $post->ID, 'label' => $p['sku'], 'values' => array( 'title' => $p['title'], 'metadesc' => $p['description'], 'focuskw' => $p['focus'] ) );
}
foreach ( $plan['pages'] as $p ) {
	if ( $p['type'] === 'Категория' ) {
		$term = get_term( (int) $p['id'], 'product_cat' );
		if ( ! $term || is_wp_error( $term ) || $term->name !== $p['name'] ) {
			WP_CLI::error( 'Category identity changed.' );
		}
		$targets[ 'term:' . $term->term_id ] = array( 'kind' => 'term', 'id' => $term->term_id, 'label' => $p['name'], 'values' => array( 'wpseo_title' => $p['title'], 'wpseo_desc' => $p['description'], 'wpseo_focuskw' => $p['focus'] ) );
	}
	elseif ( in_array( $p['type'], array( 'Страница', 'Раздел статей' ), true ) ) {
		$post = get_post( (int) $p['id'] );
		if ( ! $post || $post->post_type !== 'page' || $post->post_status !== 'publish' ) {
			WP_CLI::error( 'Page identity changed.' );
		}
		$targets[ 'post:' . $post->ID ] = array( 'kind' => 'post', 'id' => $post->ID, 'label' => $p['name'], 'values' => array( 'title' => $p['title'], 'metadesc' => $p['description'], 'focuskw' => $p['focus'] ) );
	}
	elseif ( $p['type'] === 'Служебная' && in_array( (int) $p['id'], array( 11, 21 ), true ) ) {
		$post = get_post( (int) $p['id'] );
		if ( ! $post || $post->post_type !== 'page' || ! in_array( $post->post_name, array( 'cart', 'wishlist' ), true ) ) {
			WP_CLI::error( 'Utility page identity changed.' );
		}
		$targets[ 'post:' . $post->ID ] = array( 'kind' => 'post', 'id' => $post->ID, 'label' => $p['name'], 'values' => array( 'title' => $p['title'], 'meta-robots-noindex' => '1' ) );
	}
}
if ( count( $targets ) !== 97 || count( $plan['products'] ) !== 85 ) {
	WP_CLI::error( 'Unexpected scope; expected 97 unique objects.' );
}

function jd_seo_hash( $value ) {
	return hash( 'sha256', serialize( $value ) );
}
function jd_seo_snapshot( $t ) {
	if ( $t['kind'] === 'term' ) {
		$option = get_option( 'wpseo_taxonomy_meta', array() );
		return array( 'raw' => $option['product_cat'][ $t['id'] ] ?? null, 'core_hash' => jd_seo_hash( get_term( $t['id'], 'product_cat' )->to_array() ) );
	}
	$raw = array();
	foreach ( $t['values'] as $key => $_ ) {
		$raw[ $key ] = get_post_meta( $t['id'], '_yoast_wpseo_' . $key, false );
	}
	$other = get_post_meta( $t['id'] );
	foreach ( array_keys( $other ) as $key ) {
		if ( strpos( $key, '_yoast_wpseo_' ) === 0 ) {
			unset( $other[ $key ] );
		}
	}
	ksort( $other );
	return array( 'raw' => $raw, 'core_hash' => jd_seo_hash( get_post( $t['id'], ARRAY_A ) ), 'non_seo_meta_hash' => jd_seo_hash( $other ) );
}
function jd_seo_values( $t ) {
	$values = array();
	foreach ( $t['values'] as $key => $_ ) {
		$values[ $key ] = $t['kind'] === 'term' ? WPSEO_Taxonomy_Meta::get_term_meta( (int) $t['id'], 'product_cat', substr( $key, 6 ) ) : WPSEO_Meta::get_value( $key, $t['id'] );
	}
	return $values;
}
function jd_seo_rebuild_term( $id ) {
	$watcher = YoastSEO()->classes->get( \Yoast\WP\SEO\Integrations\Watchers\Indexable_Term_Watcher::class );
	$watcher->build_indexable( $id );
}
function jd_seo_save( $file, $data ) {
	$handle = fopen( $file, 'x' );
	if ( ! $handle ) {
		WP_CLI::error( 'Cannot create immutable backup: ' . $file );
	}
	chmod( $file, 0600 );
	$bytes = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	if ( fwrite( $handle, $bytes . "\n" ) !== strlen( $bytes ) + 1 ) {
		WP_CLI::error( 'Incomplete backup write.' );
	}
	fclose( $handle );
	if ( json_decode( file_get_contents( $file ), true ) !== $data ) {
		WP_CLI::error( 'Backup verification failed.' );
	}
}

if ( $mode === 'dry-run' ) {
	$changes = 0;
	foreach ( $targets as $t ) {
		$current = jd_seo_values( $t );
		foreach ( $t['values'] as $key => $value ) {
			if ( $current[ $key ] !== $value ) {
				++$changes;
			}
		}
	}
	WP_CLI::line( wp_json_encode( array( 'mode' => $mode, 'objects' => count( $targets ), 'fields_to_change' => $changes ), JSON_UNESCAPED_UNICODE ) );
	return;
}

if ( $folder === '' || $folder[0] !== '/' || strpos( $folder . '/', $root . '/' ) === 0 ) {
	WP_CLI::error( 'An absolute backup directory outside the repository is required.' );
}
$backup_path = $folder . '/before.json';
if ( $mode === 'backup' ) {
	if ( ! is_dir( $folder ) && ! mkdir( $folder, 0700, true ) ) {
		WP_CLI::error( 'Cannot create backup directory.' );
	}
	$before = array();
	foreach ( $targets as $key => $t ) {
		$before[ $key ] = jd_seo_snapshot( $t );
	}
	$backup = array( 'schema' => 1, 'created_utc' => gmdate( 'c' ), 'home' => home_url(), 'plan_sha256' => hash_file( 'sha256', $plan_path ), 'targets' => $targets, 'before' => $before );
	jd_seo_save( $backup_path, $backup );
	WP_CLI::success( 'Verified recovery snapshot for ' . count( $targets ) . ' objects: ' . $backup_path );
	return;
}
if ( ! is_file( $backup_path ) ) {
	WP_CLI::error( 'Missing backup.' );
}
$backup = json_decode( file_get_contents( $backup_path ), true, 512, JSON_THROW_ON_ERROR );
if ( $backup['home'] !== home_url() || $backup['plan_sha256'] !== hash_file( 'sha256', $plan_path ) || $backup['targets'] !== $targets ) {
	WP_CLI::error( 'Backup site or plan mismatch.' );
}
$selected = $scope === 'pilot' ? array_intersect_key( $targets, array_flip( array( 'post:1294', 'post:10', 'post:11', 'term:20' ) ) ) : $targets;

// Validate the full scope before any mutation; preserve concurrent edits.
foreach ( $selected as $key => $t ) {
	$snapshot = jd_seo_snapshot( $t );
	$old = $backup['before'][ $key ];
	foreach ( array( 'core_hash', 'non_seo_meta_hash' ) as $hash_key ) {
		if ( isset( $old[ $hash_key ] ) && $snapshot[ $hash_key ] !== $old[ $hash_key ] ) {
			WP_CLI::error( 'Non-SEO data changed: ' . $key );
		}
	}
	if ( in_array( $mode, array( 'apply', 'restore' ), true ) && $snapshot['raw'] !== $old['raw'] && jd_seo_values( $t ) !== $t['values'] ) {
		WP_CLI::error( 'SEO changed outside this import: ' . $key );
	}
}

$changed = 0;
foreach ( $selected as $key => $t ) {
	if ( $mode === 'apply' ) {
		if ( jd_seo_values( $t ) === $t['values'] ) {
			continue;
		}
		if ( $t['kind'] === 'term' ) {
			$current = WPSEO_Taxonomy_Meta::get_term_meta( (int) $t['id'], 'product_cat' );
			// Supplying all existing fields prevents Yoast's validator resetting unrelated fields.
			WPSEO_Taxonomy_Meta::set_values( $t['id'], 'product_cat', array_replace( $current, $t['values'] ) );
			jd_seo_rebuild_term( $t['id'] );
		}
		else {
			foreach ( $t['values'] as $meta_key => $value ) {
				WPSEO_Meta::set_value( $meta_key, $value, $t['id'] );
			}
			clean_post_cache( $t['id'] );
		}
		++$changed;
	}
	elseif ( $mode === 'restore' ) {
		$old = $backup['before'][ $key ]['raw'];
		if ( $t['kind'] === 'term' ) {
			$current = get_option( 'wpseo_taxonomy_meta', array() );
			if ( $old === null ) {
				unset( $current['product_cat'][ $t['id'] ] );
			}
			else {
				$current['product_cat'][ $t['id'] ] = $old;
			}
			// WordPress API, never SQL or a serialized search/replace.
			$current['wpseo_already_validated'] = true;
			update_option( 'wpseo_taxonomy_meta', $current );
			jd_seo_rebuild_term( $t['id'] );
		}
		else {
			foreach ( $old as $meta_key => $values ) {
				WPSEO_Meta::delete( $meta_key, $t['id'] );
				foreach ( $values as $value ) {
					add_post_meta( $t['id'], '_yoast_wpseo_' . $meta_key, wp_slash( $value ) );
				}
			}
			clean_post_cache( $t['id'] );
		}
		++$changed;
	}
}

// Verify immediately, then allow Yoast's normal shutdown watcher to refresh post indexables.
foreach ( $selected as $key => $t ) {
	if ( in_array( $mode, array( 'apply', 'verify' ), true ) && jd_seo_values( $t ) !== $t['values'] ) {
		WP_CLI::error( 'Written metadata mismatch: ' . $key );
	}
	if ( in_array( $mode, array( 'restore', 'verify-restored' ), true ) && jd_seo_snapshot( $t ) !== $backup['before'][ $key ] ) {
		WP_CLI::error( 'Restoration mismatch: ' . $key );
	}
}
WP_CLI::line( wp_json_encode( array( 'mode' => $mode, 'scope' => $scope, 'objects' => count( $selected ), 'changed_objects' => $changed, 'verified' => true ), JSON_UNESCAPED_UNICODE ) );
