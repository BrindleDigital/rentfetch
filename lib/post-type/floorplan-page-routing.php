<?php
/**
 * Allow authored Pages to share the floor-plan URL base.
 *
 * @package rentfetch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prefer published Pages over conflicting floor-plan rewrite rules.
 *
 * @param array $query_vars Parsed request query variables.
 * @return array
 */
function rentfetch_route_floorplan_child_pages( $query_vars ) {
	global $wp, $wp_rewrite;

	if ( empty( $wp->request )
		|| ! empty( $query_vars['feed'] ) || ! empty( $query_vars['embed'] )
		|| ! empty( $query_vars['preview'] ) ) {
		return $query_vars;
	}

	$structure = $wp_rewrite->get_extra_permastruct( 'floorplans' );
	$base      = strstr( (string) $structure, '%floorplans%', true );
	$base      = trim( (string) $base, '/' ) . '/';
	$path      = trim( $wp->request, '/' );
	if ( '/' === $base || 0 !== strpos( $path, $base ) ) {
		return $query_vars;
	}

	// Resolve the entire path so a Page elsewhere with the same slug cannot win.
	$page          = get_page_by_path( $path, OBJECT, 'page' );
	$numeric_child = $page && ! empty( $query_vars['page'] ) && preg_match( '#/[0-9]+$#', $path );
	if ( ! $page && ! empty( $query_vars['page'] ) && preg_match( '#/[0-9]+$#', $path ) ) {
		$page = get_page_by_path( dirname( $path ), OBJECT, 'page' );
	}

	if ( ! $page || 'publish' !== $page->post_status ) {
		return $query_vars;
	}

	// A numeric child slug can look like pagination to the floor-plan rule.
	if ( $numeric_child ) {
		unset( $query_vars['page'] );
	}

	unset( $query_vars['floorplans'], $query_vars['post_type'], $query_vars['name'], $query_vars['pagename'], $query_vars['attachment'], $query_vars['attachment_id'], $query_vars['error'] );
	$query_vars['page_id'] = $page->ID;

	return $query_vars;
}
add_filter( 'request', 'rentfetch_route_floorplan_child_pages' );
