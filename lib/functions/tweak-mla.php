<?php
/**
 * Tweak and manage customizations specific to Media Library Assistant plugin
 * 
 * Requires Media Library Assistant plugin to be installed and activated.
 *
 * @package      Core_Functionality
 * @since        1.0.0
 * @link         https://github.com/capwebsolutions/taps-core-functionality
 * @author       Matt Ryan <matt@capwebsolutions.com>
 * @copyright    Copyright (c) 2026, Matt Ryan
 * @license      http://opensource.org/licenses/gpl-2.0.php GNU Public License
 */


// Check if Media Library Assistant is active and exit early if not
if ( ! class_exists( 'MLA' ) ) {
	return;
}

add_filter( 'mb_settings_pages', 'tuckerclub_mla_settings_pages' );
add_filter( 'rwmb_meta_boxes', 'tuckerclub_mla_settings_fields' );

function tuckerclub_mla_settings_pages( $settings_pages ) {
	$settings_pages[] = [
		'menu_title' => __( 'MLA Upload Tags', 'taps-core-functionality' ),
		'page_title' => __( 'MLA Upload Tags', 'taps-core-functionality' ),
		'id'         => 'tuckerclub-mla-settings',
		'parent'     => 'upload.php',
		'capability' => 'manage_options',
		'style'      => 'no-boxes',
		'columns'    => 1,
	];

	return $settings_pages;
}

function tuckerclub_mla_settings_fields( $meta_boxes ) {
	$meta_boxes[] = [
		'title'          => __( 'Media upload tag options', 'taps-core-functionality' ),
		'id'             => 'tuckerclub-mla-upload-tags',
		'settings_pages' => [ 'tuckerclub-mla-settings' ],
		'fields'         => [
			[
				'name' => __( 'Add "primary" tag to all newly uploaded media image files.', 'taps-core-functionality' ),
				'id'   => 'tuckerclub_mla_primary_tag',
				'type' => 'switch',
				'desc' => __( 'Assign the primary tag to images uploaded after this option is enabled.', 'taps-core-functionality' ),
			],
			[
				'name' => __( 'Add "archives" tag to all newly uploaded media image files.', 'taps-core-functionality' ),
				'id'   => 'tuckerclub_mla_archive_tag',
				'type' => 'switch',
				'desc' => __( 'Assign the archives tag to images uploaded after this option is enabled.', 'taps-core-functionality' ),
			],
			[
				'name' => __( 'Add car number "nnnn" to newly uploaded media image files.', 'taps-core-functionality' ),
				'id'   => 'tuckerclub_mla_car_number_tag',
				'type' => 'switch',
				'desc' => __( 'Enable to add car number to images uploaded.', 'taps-core-functionality' ),
			],
			[
				'name' => __( 'Car number "nnnn".', 'taps-core-functionality' ),
				'id'   => 'tuckerclub_mla_car_number_value',
                'std' => '0000',
                'placeholder' => '0000',
				'desc' => __( 'Specify the car number as 4 digits. It will be applied to all images uploaded while this setting is active.', 'taps-core-functionality' ),
			],            
		],
	];

	return $meta_boxes;
}

/**
 * Read one of the MLA Upload Tags settings.
 *
 * Read at upload time (not when this file loads) so the result does not
 * depend on whether Meta Box / MB Settings Page have loaded yet.
 *
 * @param string $field_id Field ID from tuckerclub_mla_settings_fields().
 * @return mixed
 */
function tuckerclub_mla_setting( $field_id ) {
    if ( function_exists( 'rwmb_meta' ) ) {
        return rwmb_meta( $field_id, [ 'object_type' => 'setting' ], 'tuckerclub-mla-settings' );
    }
    $options = get_option( 'tuckerclub-mla-settings', [] );
    return is_array( $options ) && isset( $options[ $field_id ] ) ? $options[ $field_id ] : '';
}

/**
 * Return the car number (1000-1052) found in an attachment's file name, or ''.
 *
 * @param int $post_id Attachment ID.
 * @return string
 */
function tuckerclub_car_number_from_filename( $post_id ) {
    $filename = basename( (string) get_attached_file( $post_id ) );
    if ( preg_match( '/(\d{4})/', $filename, $matches ) &&
         intval( $matches[1] ) >= 1000 &&
         intval( $matches[1] ) <= 1052 ) {
        return $matches[1];
    }
    return '';
}

/**
 * Assign a term to an attachment, creating the term if needed.
 *
 * @param int    $post_id   Attachment ID.
 * @param string $term_name Term name.
 * @param string $taxonomy  Taxonomy slug.
 * @param bool   $append    Keep existing terms in this taxonomy.
 */
function tuckerclub_set_attachment_term( $post_id, $term_name, $taxonomy, $append ) {
    $term = term_exists( $term_name, $taxonomy );
    if ( ! $term ) {
        $term = wp_insert_term( $term_name, $taxonomy );
    }
    if ( ! is_wp_error( $term ) ) {
        wp_set_object_terms( $post_id, intval( $term['term_id'] ), $taxonomy, $append );
    }
}

// Each callback checks its own setting when it runs, so all three are always hooked.
add_filter( 'mla_update_attachment_metadata_postfilter', 'tuckerclub_assign_category_from_filename', 10, 2 );
add_filter( 'mla_update_attachment_metadata_postfilter', 'tuckerclub_assign_primary_tag_from_filename', 10, 2 );
add_filter( 'mla_update_attachment_metadata_postfilter', 'tuckerclub_assign_car_number_category', 10, 2 );

/**
 * Set the Att. Category to the car number found in the file name (e.g. 1027).
 *
 * @param array $metadata Attachment metadata.
 * @param int   $post_id  Attachment ID.
 * @return array Unchanged metadata.
 */
function tuckerclub_assign_category_from_filename( $metadata, $post_id ) {
    $code = tuckerclub_car_number_from_filename( $post_id );
    if ( '' !== $code ) {
        tuckerclub_set_attachment_term( $post_id, $code, 'attachment_category', false );
    }
    return $metadata;
}

/**
 * Add the "primary" and/or "archive" Att. Tag when those switches are on.
 * Only applies to images whose file name contains a car number.
 *
 * @param array $metadata Attachment metadata.
 * @param int   $post_id  Attachment ID.
 * @return array Unchanged metadata.
 */
function tuckerclub_assign_primary_tag_from_filename( $metadata, $post_id ) {
    if ( ! wp_attachment_is_image( $post_id ) || '' === tuckerclub_car_number_from_filename( $post_id ) ) {
        return $metadata;
    }

    if ( tuckerclub_mla_setting( 'tuckerclub_mla_primary_tag' ) ) {
        tuckerclub_set_attachment_term( $post_id, 'primary', 'attachment_tag', true );
    }
    if ( tuckerclub_mla_setting( 'tuckerclub_mla_archive_tag' ) ) {
        tuckerclub_set_attachment_term( $post_id, 'archive', 'attachment_tag', true );
    }

    return $metadata;
}

/**
 * When the car number switch is on, set the Att. Category to the car number
 * entered on the settings page, for uploads whose file name has no car number.
 *
 * @param array $metadata Attachment metadata.
 * @param int   $post_id  Attachment ID.
 * @return array Unchanged metadata.
 */
function tuckerclub_assign_car_number_category( $metadata, $post_id ) {
    if ( ! tuckerclub_mla_setting( 'tuckerclub_mla_car_number_tag' ) ) {
        return $metadata;
    }

    // File name already has a car number: the filename tagger handles it.
    if ( '' !== tuckerclub_car_number_from_filename( $post_id ) ) {
        return $metadata;
    }

    $car_number = trim( (string) tuckerclub_mla_setting( 'tuckerclub_mla_car_number_value' ) );
    if ( ! preg_match( '/^\d{4}$/', $car_number ) || '0000' === $car_number ) {
        return $metadata;
    }

    tuckerclub_set_attachment_term( $post_id, $car_number, 'attachment_category', false );

    return $metadata;
}


// Example concept based on MLA documentation
add_filter('mla_gallery_link_url', 'tucker_mla_cpt_link', 10, 3);
function tucker_mla_cpt_link($link_url, $attachment_id, $gallery_id) {
    // Example: Check if the image has a specific taxonomy term
    $terms = get_the_terms($attachment_id, 'attachment_tag');
    
    if ($terms && !is_wp_error($terms)) {
        // Logic to find the related CPT post
		// Get the post ID of the related Car CPT that is named after the attachment's taxonomy term
		$cpt_post = get_page_by_title($terms[0]->name, OBJECT, 'car');
		$cpt_post_id = $cpt_post ? $cpt_post->ID : 0;
        // Return the CPT permalink instead of the default media file link
        return get_permalink($cpt_post_id); 
    }
    
    return $link_url;
}