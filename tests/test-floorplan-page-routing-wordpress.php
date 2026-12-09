<?php
/**
 * Run with WP-CLI eval-file on a test-prefixed disposable site with Rent Fetch active.
 * Creates temporary records, blocks provider HTTP requests, and removes its records.
 *
 * @package rentfetch
 */
if ( strpos( wp_parse_url( home_url(), PHP_URL_HOST ), 'test-' ) !== 0 ) {
	throw new RuntimeException( 'Disposable site required.' );
}
if ( ! get_option( 'permalink_structure' ) || ! function_exists( 'rentfetch_route_floorplan_child_pages' ) ) {
	throw new RuntimeException( 'Enable Rent Fetch and pretty permalinks before running this suite.' );
}
add_filter(
	'pre_http_request',
	static function () {
		return new WP_Error( 'test_no_network', 'No provider requests during tests.' );
	},
	PHP_INT_MAX
);
$admins      = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
$ids         = array();
$results     = array();
$prefix      = 'test-route-' . strtolower( wp_generate_password( 6, false, false ) );
$make        = static function ( $type, $slug, $status = 'publish', $parent = 0, $extra = array() ) use ( &$ids ) {
	$id = wp_insert_post(
		array_merge(
			array(
				'post_type'    => $type,
				'post_name'    => $slug,
				'post_title'   => $slug,
				'post_status'  => $status,
				'post_parent'  => $parent,
				'post_content' => 'First segment<!--nextpage-->Second segment',
			),
			$extra
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	$ids[] = $id;
	if ( get_post_field( 'post_name', $id ) !== sanitize_title( $slug ) ) {
		throw new RuntimeException( 'Fixture slug collision: ' . $slug );
	}
	return $id;
};
$wp_template = clone $GLOBALS['wp'];
$route       = static function ( $path, $user = 0 ) use ( $wp_template ) {
	wp_set_current_user( $user );
	$_GET = array();
	parse_str( (string) wp_parse_url( $path, PHP_URL_QUERY ), $_GET );
	$_POST                   = array();
	$_SERVER['REQUEST_URI']  = $path;
	$_SERVER['PATH_INFO']    = '';
	$_SERVER['PHP_SELF']     = '/index.php';
	$GLOBALS['wp']           = clone $wp_template;
	$GLOBALS['wp_query']     = new WP_Query();
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	unset( $GLOBALS['post'] );
	$GLOBALS['wp']->parse_request();
	$GLOBALS['wp']->query_posts();
	$GLOBALS['wp']->handle_404();
	$q = $GLOBALS['wp_query'];
	return array(
		'id'          => $q->get_queried_object_id(),
		'404'         => $q->is_404(),
		'page'        => $q->is_page(),
		'single'      => $q->is_single(),
		'feed'        => $q->is_feed(),
		'embed'       => $q->is_embed(),
		'page_number' => $q->get( 'page' ),
		'matched' => $GLOBALS['wp']->matched_query,
		'parsed' => $GLOBALS['wp']->query_vars,
		'type'        => isset( $q->post ) ? $q->post->post_type : null,
	);
};
$check       = static function ( $label, $ok, $details = array() ) use ( &$results ) {
	$results[] = array(
		'test'    => $label,
		'passed'  => (bool) $ok,
		'details' => $details,
	);
};
try {
	wp_set_current_user( $admins[0] );
	$parent    = $make( 'page', 'floorplans' );
	$page      = $make( 'page', $prefix . '-published', 'publish', $parent );
	$plan      = $make( 'floorplans', $prefix . '-published' );
	$only      = $make( 'floorplans', $prefix . '-floorplan' );
	$normal    = $make( 'page', $prefix . '-ordinary' );
	$property  = $make( 'properties', $prefix . '-property' );
	$unit      = $make( 'units', $prefix . '-unit' );
	$post      = $make( 'post', $prefix . '-post' );
	$nested    = $make( 'page', 'child', 'publish', $page );
	$protected = $make( 'page', $prefix . '-protected', 'publish', $parent, array( 'post_password' => 'test-routing-password' ) );
	$other     = $make( 'page', $prefix . '-elsewhere' );
	$make( 'page', $prefix . '-floorplan', 'publish', $other );
	foreach ( array( 0, (int) $admins[0] ) as $user ) {
		$label = $user ? 'admin' : 'anonymous';
		$r     = $route( '/floorplans/' . $prefix . '-published/', $user );
		$check( $label . ' exact published Page wins', $r['page'] && $page === $r['id'] && ! $r['404'], $r );
		$r = $route( '/floorplans/' . $prefix . '-published/?utm_source=test', $user );
		$check( $label . ' tracking query preserves Page', $page === $r['id'] && ! $r['404'], $r );
		$r = $route( '/floorplans/' . $prefix . '-published/child/', $user );
		$check( $label . ' nested child resolves normally', $nested === $r['id'] && ! $r['404'], $r );
		$r = $route( '/floorplans/' . $prefix . '-protected/', $user );
		$check( $label . ' password-protected published Page routes to Page', $protected === $r['id'] && ! $r['404'], $r );
		$r = $route( '/floorplans/' . $prefix . '-published/2/', $user );
		$check( $label . ' multi-page Page uses second segment', $page === $r['id'] && $r['page'] && ! $r['404'] && 2 === $r['page_number'], $r );
		$r = $route( '/floorplans/' . $prefix . '-published/?page=2', $user );
		$check( $label . ' explicit Page pagination', $page === $r['id'] && ! $r['404'] && 2 === $r['page_number'], $r );
		$r = $route( '/floorplans/' . $prefix . '-published/3/', $user );
		$check( $label . ' pagination beyond Page content returns 404', $r['404'], $r );
		$r = $route( '/floorplans/' . $prefix . '-floorplan/', $user );
		$check( $label . ' same slug under different parent cannot override floor plan', $only === $r['id'] && ! $r['404'], $r );
		foreach ( array( 'draft', 'private', 'pending', 'future', 'trash' ) as $status ) {
			wp_set_current_user( $admins[0] );
			$slug     = $prefix . '-' . $status . '-' . ( $user ? 'admin' : 'anon' );
			$testpage = $make(
				'page',
				$slug,
				'trash' === $status ? 'publish' : $status,
				$parent,
				'future' === $status ? array(
					'post_date'     => '2030-01-01 12:00:00',
					'post_date_gmt' => '2030-01-01 12:00:00',
				) : array()
			);
			if ( 'trash' === $status ) {
				wp_trash_post( $testpage );
			}
			$r = $route( '/floorplans/' . $slug . '/', $user );
			$check( $label . ' ' . $status . ' Page alone does not override', $r['404'], $r );
			wp_set_current_user( $admins[0] );
			$testplan = $make( 'floorplans', $slug );
			$r        = $route( '/floorplans/' . $slug . '/', $user );
			$check( $label . ' ' . $status . ' Page leaves floor plan accessible', $testplan === $r['id'] && ! $r['404'] && ! $r['page'], $r );
		}
	}
	wp_set_current_user( 0 );
	$rest = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/pages/' . $page ) );
	$check( 'Published Page remains available through the REST API', 200 === $rest->get_status() && $page === $rest->get_data()['id'] );
	// Compare unchanged routes with this feature enabled and disabled.
	foreach ( array( '/', '/' . $prefix . '-ordinary/', '/' . $prefix . '-post/', '/properties/' . $prefix . '-property/', '/units/' . $prefix . '-unit/', '/floorplans/' . $prefix . '-floorplan/', '/floorplans/' . $prefix . '-floorplan/feed/', '/floorplans/' . $prefix . '-floorplan/embed/', '/floorplans/' . $prefix . '-floorplan/2/', '/floorplans/' . $prefix . '-missing/', '/?s=' . $prefix, '/?p=' . $plan, '/?page_id=' . $page . '&preview=true', '/floorplans/' . $prefix . '-published/?preview=true' ) as $path ) {
		remove_filter( 'request', 'rentfetch_route_floorplan_child_pages' );
		$baseline = $route( $path, (int) $admins[0] );
		add_filter( 'request', 'rentfetch_route_floorplan_child_pages' );
		$actual = $route( $path, (int) $admins[0] );
		$check(
			'Unchanged route ' . $path,
			$baseline === $actual,
			array(
				'before' => $baseline,
				'after'  => $actual,
			)
		);
	}
	// Exercise WordPress's real rule generator with a front prefix, without saving settings.
	wp_set_current_user( $admins[0] );
	$blog          = $make( 'page', 'blog' );
	$prefixed_base = $make( 'page', 'floorplans', 'publish', $blog );
	$prefixed_page = $make( 'page', $prefix . '-prefixed', 'publish', $prefixed_base );
	$make( 'floorplans', $prefix . '-prefixed' );
	$saved_rewrite = clone $GLOBALS['wp_rewrite'];
	$GLOBALS['wp_rewrite']->extra_permastructs['floorplans']['struct'] = '/blog/floorplans/%floorplans%';
	$GLOBALS['wp_rewrite']->matches = 'matches';
	$prefixed_rules = $GLOBALS['wp_rewrite']->rewrite_rules();
	$rule_override  = static function () use ( $prefixed_rules ) {
		return $prefixed_rules;
	};
	add_filter( 'option_rewrite_rules', $rule_override );
	try {
		$r = $route( '/blog/floorplans/' . $prefix . '-prefixed/' );
		$check( 'Published Page wins with a permalink front prefix', $prefixed_page === $r['id'] && ! $r['404'], $r );
		$r = $route( '/blog/floorplans/' . $prefix . '-prefixed/2/' );
		$check( 'Page Break pagination works with a permalink front prefix', $prefixed_page === $r['id'] && ! $r['404'] && 2 === $r['page_number'], $r );
	} finally {
		remove_filter( 'option_rewrite_rules', $rule_override );
		$GLOBALS['wp_rewrite'] = $saved_rewrite;
	}
	// An actual status transition must be effective immediately without a rewrite flush.
	foreach ( array( 'private', 'publish', 'draft', 'publish', 'trash', 'publish' ) as $status ) {
		wp_set_current_user( $admins[0] );
		if ( 'trash' === get_post_status( $page ) ) {
			wp_untrash_post( $page );
		}
		if ( 'trash' === $status ) {
			wp_trash_post( $page );
		} else {
			wp_update_post(
				array(
					'ID'          => $page,
					'post_status' => $status,
				)
			);
		}
		$r        = $route( '/floorplans/' . $prefix . '-published/' );
		$expected = 'publish' === $status ? $page : $plan;
		$check( 'Status transition to ' . $status, $expected === $r['id'] && ! $r['404'], $r );
	}
} finally {
	wp_set_current_user( $admins[0] );
	$_POST = array();
	foreach ( array_reverse( $ids ) as $id ) {
		wp_delete_post( $id, true );
	}
}
if ( ! empty( $args[0] ) ) {
	file_put_contents( $args[0], json_encode( $results, JSON_PRETTY_PRINT ) );
}
foreach ( $results as $result ) {
	if ( ! $result['passed'] ) {
		echo 'FAIL ' . $result['test'] . ' ' . json_encode( $result['details'] ) . "\n";
	}
}
echo count( $results ) . ' checks; ' . count(
	array_filter(
		$results,
		static function ( $r ) {
			return ! $r['passed'];
		}
	)
) . " failures.\n";

if ( array_filter(
	$results,
	static function ( $result ) {
		return ! $result['passed'];
	}
) ) {
	throw new RuntimeException( 'WordPress Page routing regression failed.' );
}
