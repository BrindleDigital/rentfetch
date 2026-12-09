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
 * Prefer an exact published Page over the single-floorplan rewrite rule.
 *
 * @param array $query_vars Parsed request query variables.
 * @return array
 */
function rentfetch_route_floorplan_child_pages( $query_vars ) {
	global $wp;

	if ( empty( $query_vars['floorplans'] ) || empty( $wp->request )
		|| ! empty( $query_vars['feed'] ) || ! empty( $query_vars['embed'] )
		|| ! empty( $query_vars['preview'] ) ) {
		return $query_vars;
	}

	// Resolve the entire path so a Page elsewhere with the same slug cannot win.
	$page = get_page_by_path( $wp->request, OBJECT, 'page' );
	if ( ! $page || 'publish' !== $page->post_status ) {
		return $query_vars;
	}

	unset( $query_vars['floorplans'], $query_vars['post_type'], $query_vars['name'], $query_vars['page'] );
	$query_vars['page_id'] = $page->ID;

	return $query_vars;
}
add_filter( 'request', 'rentfetch_route_floorplan_child_pages' );
