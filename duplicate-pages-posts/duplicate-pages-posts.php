<?php

namespace DuplicatePagesPosts;

/*
* Plugin Name:       Duplicate Pages, Posts & CPT
* Plugin URI:        https://wp-ninjas.de/plugins/duplicate-pages-posts/
* Description:       Duplicate pages, posts and custom post types with all their settings and contents with a single click.
* Version:           1.5.1
* Requires at least: 4.0
* Requires PHP:      7.0
* Author:            WP Ninjas - Jonas Tietgen, Ferry Abt
* Author URI:        https://wp-ninjas.de/
* License:           GPL v3
* License URI:       https://www.gnu.org/licenses/gpl-3.0.html
* Text Domain:       duplicate-pages-posts
*/

defined( 'ABSPATH' ) || exit;

const ACTION = 'duplicate_pages_posts_wp_ninjas';

add_filter( 'post_row_actions', __NAMESPACE__ . '\\post_list_link', 10, 2 );
add_filter( 'page_row_actions', __NAMESPACE__ . '\\post_list_link', 10, 2 );
add_action( 'admin_action_' . ACTION, __NAMESPACE__ . '\\duplicate' );
add_action( 'admin_bar_menu', __NAMESPACE__ . '\\admin_bar_link', 100 );
add_action( 'init', function () {
    load_plugin_textdomain( 'duplicate-pages-posts', false, basename( __DIR__ ) . '/languages/' );
} );

function can_duplicate( $post ) {
    if ( ! $post instanceof \WP_Post || in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
        return false;
    }
    $type = get_post_type_object( $post->post_type );
    return $type && $type->show_ui && 'attachment' !== $type->name
        && current_user_can( 'edit_post', $post->ID )
        && current_user_can( $type->cap->create_posts );
}

function duplicate_url( $id ) {
    return add_query_arg( array(
        'action' => ACTION,
        'post'   => $id,
        'nonce'  => wp_create_nonce( ACTION . '_' . $id ),
    ), admin_url() );
}

function post_list_link( array $actions, \WP_Post $post ): array {
    if ( can_duplicate( $post ) ) {
        $actions['ninja_dup'] = sprintf(
            '<a href="%s">%s</a>',
            esc_url( duplicate_url( $post->ID ) ),
            esc_html_x( 'Duplicate', 'list link', 'duplicate-pages-posts' )
        );
    }
    return $actions;
}

function admin_bar_link( \WP_Admin_Bar $bar ) {
    if ( is_admin() ) {
        $screen = get_current_screen();
        if ( ! $screen || 'post' !== $screen->base || 'add' === $screen->action ) {
            return;
        }
        $post = get_post();
    } else {
        if ( ! is_singular() || is_attachment() || is_feed() || is_preview()
            || ( function_exists( 'is_privacy_policy' ) && is_privacy_policy() ) ) {
            return;
        }
        $post = get_queried_object();
    }
    if ( ! can_duplicate( $post ) ) {
        return;
    }
    $bar->add_node( array(
        'id'    => 'ninja-cloner',
        'title' => sprintf(
            '<img src="%s" width="21" height="21" alt="" style="width:21px;height:21px;vertical-align:middle;margin-right:6px" />%s',
            esc_url( plugins_url( 'admin/icon.png', __FILE__ ) ),
            esc_html_x( 'Duplicate', 'admin bar', 'duplicate-pages-posts' )
        ),
        'href'  => esc_url( duplicate_url( $post->ID ) ),
    ) );
}

/** Read the terms before creating a draft. Use IDs to retain the exact hierarchy. */
function source_terms( $post ) {
    $terms = array();
    foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $tax ) {
        $ids = wp_get_object_terms( $post->ID, $tax->name, array( 'fields' => 'ids' ) );
        $can_assign = current_user_can( $tax->cap->assign_terms );
        if ( is_wp_error( $ids ) || ( $ids && ! $can_assign ) ) {
            return new \WP_Error( 'terms', __( 'Could not copy the taxonomy terms.', 'duplicate-pages-posts' ) );
        }
        if ( $can_assign ) {
            $terms[ $tax->name ] = array_map( 'intval', $ids );
        }
    }
    return $terms;
}

/**
 * Preserve scalar types and builder objects even on older WordPress versions.
 * Work on a copy so metadata filters can safely return shared objects.
 */
function slash_field( $value ) {
    if ( is_array( $value ) ) {
        return array_map( __NAMESPACE__ . '\\slash_field', $value );
    }
    if ( $value instanceof \stdClass ) {
        $value = clone $value;
        foreach ( $value as $key => $item ) {
            $value->$key = slash_field( $item );
        }
    }
    return is_string( $value ) ? wp_slash( $value ) : $value;
}

function copy_fields( $post, $id ) {
    $skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug' );
    if ( 'product' === $post->post_type ) {
        // Product identifiers must be unique. Sales and reviews belong to the original.
        $skip = array_merge( $skip, array( '_sku', '_global_unique_id', 'total_sales', '_wc_average_rating', '_wc_rating_count', '_wc_review_count' ) );
    }
    $skip = (array) apply_filters( 'duplicate_pages_posts_excluded_meta_keys', $skip, $post );
    foreach ( array_keys( get_post_meta( $post->ID ) ) as $key ) {
        $key = (string) $key;
        if ( in_array( $key, $skip, true ) ) {
            continue;
        }
        // Reading one key through core decodes each value exactly once.
        $values = get_post_meta( $post->ID, $key, false );
        $existing = metadata_exists( 'post', $id, $key ) ? get_post_meta( $id, $key, false ) : array();
        if ( $existing === $values ) {
            continue;
        }
        // Some save hooks create defaults. Avoid appending duplicate rows.
        if ( $existing && ! delete_post_meta( $id, wp_slash( $key ) ) ) {
            return false;
        }
        foreach ( $values as $value ) {
            // Include stdClass properties used by page builders.
            $value = slash_field( $value );
            if ( ! add_post_meta( $id, wp_slash( $key ), $value ) ) {
                return false;
            }
        }
    }
    return true;
}

/** @return int|\WP_Error */
function create_draft( $post ) {
    if ( ! can_duplicate( $post ) ) {
        return new \WP_Error( 'denied', __( 'This item cannot be duplicated.', 'duplicate-pages-posts' ) );
    }
    $terms = source_terms( $post );
    if ( is_wp_error( $terms ) ) {
        return $terms;
    }
    $args = array(
        'post_status' => 'draft',
        'post_title'  => $post->post_title . ' - ' . _x( 'Duplicate', 'post title', 'duplicate-pages-posts' ),
    );
    foreach ( array( 'post_content', 'post_excerpt', 'post_type', 'comment_status', 'ping_status', 'post_password', 'to_ping', 'post_parent', 'menu_order', 'post_mime_type' ) as $field ) {
        $args[ $field ] = $post->$field;
    }
    // Leave post_name unset so the original keeps its permalink.
    $id = wp_insert_post( wp_slash( $args ), true );
    if ( ! $id || is_wp_error( $id ) ) {
        return new \WP_Error( 'insert', __( 'Could not create the draft.', 'duplicate-pages-posts' ) );
    }
    if ( ! copy_fields( $post, $id ) ) {
        return new \WP_Error( 'fields', __( 'Could not copy all custom fields.', 'duplicate-pages-posts' ), $id );
    }
    foreach ( $terms as $taxonomy => $ids ) {
        $result = wp_set_object_terms( $id, $ids, $taxonomy );
        if ( is_wp_error( $result ) || ! is_array( $result ) || count( $result ) !== count( $ids ) ) {
            return new \WP_Error( 'terms', __( 'Could not copy the taxonomy terms.', 'duplicate-pages-posts' ), $id );
        }
    }
    return $id;
}

function duplicate() {
    $id = isset( $_GET['post'] ) && is_string( $_GET['post'] ) ? filter_var( $_GET['post'], FILTER_VALIDATE_INT ) : false;
    if ( ! $id || $id < 1 || ! isset( $_GET['nonce'] ) || ! is_string( $_GET['nonce'] )
        || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), ACTION . '_' . $id ) ) {
        wp_die( esc_html__( 'This item cannot be duplicated.', 'duplicate-pages-posts' ), '', array( 'response' => 403 ) );
    }
    $post = get_post( $id );
    $result = create_draft( $post );
    if ( is_wp_error( $result ) ) {
        $message = esc_html( $result->get_error_message() );
        $draft = $result->get_error_data();
        if ( $draft ) {
            $message .= ' ' . esc_html__( 'Check the incomplete draft before publishing.', 'duplicate-pages-posts' );
            $link = get_edit_post_link( $draft );
            if ( $link ) {
                $message .= ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Edit draft', 'duplicate-pages-posts' ) . '</a>';
            }
        }
        wp_die( $message, '', array( 'response' => 'denied' === $result->get_error_code() ? 403 : 500, 'back_link' => true ) );
    }
    wp_safe_redirect( add_query_arg( 'post_type', $post->post_type, admin_url( 'edit.php' ) ) );
    exit;
}
