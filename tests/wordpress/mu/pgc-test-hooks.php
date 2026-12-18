<?php
// TEST ONLY (Playground): stand-in for Polylang's language function and a switchable fake for the GitHub download.
function pll_current_language( $field = 'slug' ) {
	return $GLOBALS['pgc_test_lang'] ?? ( $_GET['pgc_lang'] ?? 'de' );
}
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	if ( empty( $GLOBALS['pgc_test_http'] ) || false === strpos( $url, 'events.json' ) ) {
		return $pre;                                            // no fake set: real network
	}
	$GLOBALS['pgc_test_calls'] = ( $GLOBALS['pgc_test_calls'] ?? 0 ) + 1;
	$GLOBALS['pgc_test_last_args'] = $args;
	$mode = $GLOBALS['pgc_test_http'];
	if ( 'error' === $mode ) {
		return new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
	}
	$code = 'notfound' === $mode ? 404 : 200;
	return array( 'headers' => array(), 'body' => $GLOBALS['pgc_test_body'] ?? '', 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
}, 10, 3 );
