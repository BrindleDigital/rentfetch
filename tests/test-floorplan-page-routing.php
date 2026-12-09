<?php
/**
 * Run: php -d zend.assertions=1 -d assert.exception=1 tests/test-floorplan-page-routing.php
 *
 * @package rentfetch
 */

define( 'ABSPATH', __DIR__ );
define( 'OBJECT', 'OBJECT' );

/** Record the actual hook registration. */
function add_filter( $hook, $callback ) {
	assert( 'request' === $hook );
	$GLOBALS['routing_callback'] = $callback;
}

/** Resolve only complete fixture paths, including their parent Page. */
function get_page_by_path( $path, $output, $post_type ) {
	assert( OBJECT === $output );
	assert( 'page' === $post_type );
	return $GLOBALS['routing_pages'][ trim( $path, '/' ) ] ?? null;
}

require dirname( __DIR__ ) . '/lib/post-type/floorplan-page-routing.php';

$wp = (object) array( 'request' => 'floorplans/studios' );
$GLOBALS['routing_pages'] = array(
	'floorplans/studios' => (object) array( 'ID' => 101, 'post_status' => 'publish' ),
	'about/studios'      => (object) array( 'ID' => 102, 'post_status' => 'publish' ),
);
$floorplan_query = array( 'floorplans' => 'studios', 'post_type' => 'floorplans', 'name' => 'studios', 'page' => '' );

// An exact Page wins even when the request already identifies a single floor plan.
$result = call_user_func( $GLOBALS['routing_callback'], $floorplan_query );
assert( array( 'page_id' => 101 ) === $result );

// Retain unrelated public query variables.
$result = rentfetch_route_floorplan_child_pages( $floorplan_query + array( 'custom_tracking' => 'campaign' ) );
assert( 'campaign' === $result['custom_tracking'] );

// A matching slug under a different parent must not replace a floor plan or its 404.
unset( $GLOBALS['routing_pages']['floorplans/studios'] );
assert( $floorplan_query === rentfetch_route_floorplan_child_pages( $floorplan_query ) );

foreach ( array( 'draft', 'private', 'trash', 'pending', 'future' ) as $status ) {
	$GLOBALS['routing_pages']['floorplans/studios'] = (object) array( 'ID' => 101, 'post_status' => $status );
	assert( $floorplan_query === rentfetch_route_floorplan_child_pages( $floorplan_query ) );
}
$GLOBALS['routing_pages']['floorplans/studios']->post_status = 'publish';

// Existing floor-plan endpoints and previews retain their routing.
foreach ( array( 'feed' => 'rss2', 'embed' => 'true', 'preview' => 'true' ) as $key => $value ) {
	$query = $floorplan_query + array( $key => $value );
	assert( $query === rentfetch_route_floorplan_child_pages( $query ) );
}

// Normal Pages, the base Page, and other post types remain untouched.
foreach ( array( array( 'pagename' => 'floorplans/studios' ), array( 'pagename' => 'floorplans' ), array( 'properties' => 'studios' ) ) as $query ) {
	assert( $query === rentfetch_route_floorplan_child_pages( $query ) );
}
$wp->request = '';
assert( $floorplan_query === rentfetch_route_floorplan_child_pages( $floorplan_query ) );

echo "Floor-plan Page routing checks passed.\n";
