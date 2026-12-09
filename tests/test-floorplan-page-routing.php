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

$wp                       = (object) array( 'request' => 'floorplans/studios' );
$wp_rewrite               = new class() {
	public $structure = '/floorplans/%floorplans%';
	public function get_extra_permastruct( $name ) {
		assert( 'floorplans' === $name );
		return $this->structure;
	}
};
$GLOBALS['routing_pages'] = array(
	'floorplans/studios' => (object) array(
		'ID'          => 101,
		'post_status' => 'publish',
	),
	'about/studios'      => (object) array(
		'ID'          => 102,
		'post_status' => 'publish',
	),
);
$floorplan_query          = array(
	'floorplans' => 'studios',
	'post_type'  => 'floorplans',
	'name'       => 'studios',
	'page'       => '',
);

// An exact Page wins even when the request already identifies a single floor plan.
$result = call_user_func( $GLOBALS['routing_callback'], $floorplan_query );
assert(
	array(
		'page'    => '',
		'page_id' => 101,
	) === $result
);

// Retain unrelated public query variables.
$result = rentfetch_route_floorplan_child_pages( $floorplan_query + array( 'custom_tracking' => 'campaign' ) );
assert( 'campaign' === $result['custom_tracking'] );

// A matching slug under a different parent must not replace a floor plan or its 404.
unset( $GLOBALS['routing_pages']['floorplans/studios'] );
assert( $floorplan_query === rentfetch_route_floorplan_child_pages( $floorplan_query ) );

foreach ( array( 'draft', 'private', 'trash', 'pending', 'future' ) as $status ) {
	$GLOBALS['routing_pages']['floorplans/studios'] = (object) array(
		'ID'          => 101,
		'post_status' => $status,
	);
	assert( $floorplan_query === rentfetch_route_floorplan_child_pages( $floorplan_query ) );
}
$GLOBALS['routing_pages']['floorplans/studios']->post_status = 'publish';

// Existing floor-plan endpoints and previews retain their routing.
foreach ( array(
	'feed'    => 'rss2',
	'embed'   => 'true',
	'preview' => 'true',
) as $key => $value ) {
	$query = $floorplan_query + array( $key => $value );
	assert( $query === rentfetch_route_floorplan_child_pages( $query ) );
}

// Pages and other content outside the floor-plan URL base remain untouched.
$wp->request = 'about/studios';
foreach ( array( array( 'pagename' => 'floorplans/studios' ), array( 'pagename' => 'floorplans' ), array( 'properties' => 'studios' ) ) as $query ) {
	assert( $query === rentfetch_route_floorplan_child_pages( $query ) );
}
// Exact nested Pages beat attachment rules, clearing their conflicting variables.
$wp->request                              = 'floorplans/studios/details';
$GLOBALS['routing_pages'][ $wp->request ] = (object) array(
	'ID'          => 103,
	'post_status' => 'publish',
);
assert(
	array( 'page_id' => 103 ) === rentfetch_route_floorplan_child_pages(
		array(
			'attachment' => 'details',
			'error'      => '404',
		)
	)
);

// Native Page Break pagination keeps its page number and resolves the parent Page.
$wp->request = 'floorplans/studios/2';
$query       = array_replace( $floorplan_query, array( 'page' => '2' ) );
assert(
	array(
		'page'    => '2',
		'page_id' => 101,
	) === rentfetch_route_floorplan_child_pages( $query )
);

// An exact numeric child Page takes priority over interpreting its slug as pagination.
$GLOBALS['routing_pages'][ $wp->request ] = (object) array(
	'ID'          => 104,
	'post_status' => 'publish',
);
assert( array( 'page_id' => 104 ) === rentfetch_route_floorplan_child_pages( $query ) );
$GLOBALS['routing_pages'][ $wp->request ]->post_status = 'private';
assert( $query === rentfetch_route_floorplan_child_pages( $query ) );

// Explicit pagination query strings also keep their page number.
$wp->request = 'floorplans/studios';
assert(
	array(
		'page'    => '2',
		'page_id' => 101,
	) === rentfetch_route_floorplan_child_pages( $query )
);

// Respect a front prefix or a customized post-type base, and disabled rewrites.
$wp_rewrite->structure = '/blog/plans/%floorplans%';
assert( $floorplan_query === rentfetch_route_floorplan_child_pages( $floorplan_query ) );
$wp->request                              = 'blog/plans/studios';
$GLOBALS['routing_pages'][ $wp->request ] = (object) array(
	'ID'          => 105,
	'post_status' => 'publish',
);
assert(
	array(
		'page'    => '',
		'page_id' => 105,
	) === rentfetch_route_floorplan_child_pages( $floorplan_query )
);
$wp_rewrite->structure = false;
assert( $floorplan_query === rentfetch_route_floorplan_child_pages( $floorplan_query ) );
$wp_rewrite->structure = '/floorplans/%floorplans%';
$wp->request           = 'floorplans';
assert( $floorplan_query === rentfetch_route_floorplan_child_pages( $floorplan_query ) );
$wp->request = '';
assert( $floorplan_query === rentfetch_route_floorplan_child_pages( $floorplan_query ) );

echo "Floor-plan Page routing checks passed.\n";
