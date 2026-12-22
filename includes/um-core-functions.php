<?php
/**
 * Ultimate Member Core Functions
 *
 * General core functions are available on both the front-end and admin.
 *
 * @version 2.8.3
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks whether a predefined page slug is registered in Ultimate Member.
 *
 * Predefined pages are the core Ultimate Member pages (e.g. 'user', 'login', 'register',
 * 'members', 'logout', 'account', 'password-reset') plus any added via the `um_predefined_pages` filter.
 *
 * @since 2.8.3
 *
 * @param string $slug Predefined page slug.
 *
 * @return bool True if the slug is registered as a predefined page, false otherwise.
 */
function um_predefined_page_slug_exists( $slug ) {
	$predefined_pages = UM()->config()->get( 'predefined_pages' );
	return array_key_exists( $slug, $predefined_pages );
}

/**
 * Checks whether a post is any of the Ultimate Member predefined pages.
 *
 * Loops through all registered predefined page slugs and checks if the given post
 * is assigned to one of them.
 *
 * @since 2.10.6
 *
 * @param int $post_id Post ID.
 *
 * @return bool True if the post is one of the predefined pages, false otherwise.
 */
function um_post_is_predefined_page( $post_id ) {
	$predefined_pages = UM()->config()->get( 'predefined_pages' );
	$predefined_pages = array_keys( $predefined_pages );
	if ( empty( $predefined_pages ) ) {
		return false;
	}

	foreach ( $predefined_pages as $slug ) {
		if ( um_is_predefined_page( $slug, $post_id ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Gets the page ID assigned to a predefined page.
 *
 * The page ID is taken from the Ultimate Member settings (Settings > General > Pages).
 *
 * @since 2.8.3
 *
 * @param string $slug Predefined page slug.
 *
 * @return false|int Page ID, or false if the slug is not registered or no page is assigned.
 */
function um_get_predefined_page_id( $slug ) {
	if ( ! um_predefined_page_slug_exists( $slug ) ) {
		return false;
	}

	$option_key = UM()->options()->get_predefined_page_option_key( $slug );

	$option_val = UM()->options()->get( $option_key );
	$page_id    = empty( $option_val ) ? false : absint( $option_val );

	/**
	 * Filters the page ID of an Ultimate Member predefined page.
	 *
	 * @since 2.8.3
	 * @hook um_get_predefined_page_id
	 *
	 * @param {false|int} $page_id Predefined page ID. False if the page isn't set.
	 * @param {string}    $slug    Predefined page slug.
	 *
	 * @return {false|int} Predefined page ID.
	 *
	 * @example <caption>Use a translated page ID for the predefined page (e.g. with a multilingual plugin).</caption>
	 * function my_um_get_predefined_page_id( $page_id, $slug ) {
	 *     if ( 'account' === $slug && ! empty( $page_id ) ) {
	 *         $page_id = absint( apply_filters( 'wpml_object_id', $page_id, 'page', true ) );
	 *     }
	 *     return $page_id;
	 * }
	 * add_filter( 'um_get_predefined_page_id', 'my_um_get_predefined_page_id', 10, 2 );
	 */
	return apply_filters( 'um_get_predefined_page_id', $page_id, $slug );
}

/**
 * Checks whether a post is the given Ultimate Member predefined page.
 *
 * If `$post` is not passed, the global `$post` is used.
 *
 * @since 2.8.3
 *
 * @param string           $slug Predefined page slug.
 * @param null|int|WP_Post $post Optional. Post ID or the WP_Post object. Defaults to the global `$post`.
 *
 * @return bool True if the post is the predefined page, false otherwise.
 */
function um_is_predefined_page( $slug, $post = null ) {
	// It handles $post inside, just we need make $post as WP_Post. Otherwise, something is wrong and return false
	if ( ! $post ) {
		global $post;

		if ( empty( $post ) ) {
			return false;
		}
	} elseif ( is_numeric( $post ) ) {
		$post = get_post( $post );

		if ( empty( $post ) ) {
			return false;
		}
	}

	if ( empty( $post->ID ) ) {
		return false;
	}

	$predefined_page_id = um_get_predefined_page_id( $slug );
	if ( empty( $predefined_page_id ) ) {
		return false;
	}

	return (int) $predefined_page_id === (int) $post->ID;
}

/**
 * Gets the permalink of a predefined page.
 *
 * @since 2.8.3
 *
 * @param string $slug Predefined page slug.
 *
 * @return false|string Page permalink, or false if the page isn't set or the permalink can't be retrieved.
 */
function um_get_predefined_page_url( $slug ) {
	$url = false;

	$page_id = um_get_predefined_page_id( $slug );
	if ( ! empty( $page_id ) ) {
		$url = get_permalink( $page_id );
	}

	return $url;
}
