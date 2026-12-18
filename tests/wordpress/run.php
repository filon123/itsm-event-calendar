<?php
// TEST ONLY: exercises [pgc_next_event] inside a real WordPress (WordPress Playground, PHP in WebAssembly) and
// prints PASS/FAIL lines. Never install this file or tests/wordpress/mu/ on the real site. From the repository root:
//   npx @wp-playground/cli@3.1.71 server --php 8.3 --port 9411 --define-bool WP_DEBUG true \
//     --mount "$PWD/wordpress/pgc-next-event:/wordpress/wp-content/plugins/pgc-next-event" \
//     --mount "$PWD/tests/wordpress/mu:/wordpress/wp-content/mu-plugins" \
//     --mount "$PWD/tests/wordpress:/wordpress/pgc-tests"
//   then open http://127.0.0.1:9411/pgc-tests/run.php   (also try --php 7.4 and the newest version)
require dirname( __DIR__ ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
header( 'Content-Type: text/plain; charset=utf-8' );

$warnings = array();
set_error_handler( function ( $no, $msg, $file, $line ) use ( &$warnings ) {
	if ( false !== strpos( $file, 'pgc-next-event' ) ) { $warnings[] = "$msg ($file:$line)"; }
	return false;
} );
$fails = 0;
function check( $ok, $label ) { global $fails; echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $label . "\n"; if ( ! $ok ) { $fails++; } }

update_option( 'timezone_string', 'Europe/Berlin' );
$r = activate_plugin( 'pgc-next-event/pgc-next-event.php' );
check( null === $r && function_exists( 'pgc_ne_shortcode' ) && shortcode_exists( 'pgc_next_event' ), 'plugin activates and registers [pgc_next_event] (PHP ' . PHP_VERSION . ', WP ' . get_bloginfo( 'version' ) . ')' );

$today = new DateTimeImmutable( wp_date( 'Y-m-d' ) );
$d = function ( $days ) use ( $today ) { return $today->modify( ( $days >= 0 ? '+' : '' ) . $days . ' days' )->format( 'Y-m-d' ); };
$ev = function ( $title, $start, $end, $extra = array() ) {
	return array_merge( array( 'id' => md5( json_encode( $title ) ), 'title' => $title, 'start' => $start, 'end' => $end, 'location' => 'Berlin',
		'country' => 'DE', 'region' => 'DACH', 'url' => 'https://example.org/' . rawurlencode( is_string( $title ) ? $title : 'x' ),
		'categories' => array( 'ITSM' ), 'relevance' => 'related', 'status' => 'confirmed', 'format' => 'conference' ), $extra );
};
$events = array(
	$ev( 'Vergangene Messe', $d( -10 ), $d( -5 ) ),
	$ev( 'Laufende Konferenz', $d( -1 ), $d( 1 ) ),
	$ev( 'Heute startet', $d( 0 ), $d( 2 ) ),
	$ev( 'ITSM Online Forum', $d( 5 ), $d( 5 ), array( 'relevance' => 'core', 'region' => 'Online', 'location' => '', 'status' => 'tentative' ) ),
	$ev( '<script>alert(1)</script>Böse <b>Konferenz</b>', $d( 6 ), $d( 6 ), array( 'relevance' => 'peripheral', 'region' => 'Europe',
		'url' => 'javascript:alert(1)', 'location' => '<img src=x onerror=alert(1)>Wien' ) ),
	$ev( array( 'kein', 'Text' ), $d( 7 ), $d( 7 ) ),
	$ev( 'Ungültiges Datum', '2027-02-30', '2027-02-30' ),
	$ev( 'Ende vor Start', $d( 9 ), $d( 8 ) ),
	$ev( '', $d( 9 ), $d( 9 ) ),
	$ev( 'DACH ITSM Tage', $d( 20 ), $d( 21 ), array( 'relevance' => 'core' ) ),
	$ev( 'Prozent-Link', $d( 25 ), $d( 25 ), array( 'url' => 'https://example.org/a%20b?x=1&y=2' ) ),
	$ev( 'Ohne Website', $d( 40 ), $d( 40 ), array( 'url' => '' ) ),
	$ev( 'Märzkonferenz', '2027-03-15', '2027-03-15', array( 'region' => 'International', 'relevance' => 'peripheral' ) ),
	$ev( 'Jahreswechsel-Summit', '2027-12-30', '2028-01-02', array( 'region' => 'International', 'relevance' => 'peripheral' ) ),
);
$GLOBALS['pgc_test_body'] = wp_json_encode( array( 'generated' => '2026-12-01T00:00:00+00:00', 'events' => $events ) );
$GLOBALS['pgc_test_http'] = 'ok';
$GLOBALS['pgc_test_calls'] = 0;
pgc_ne_forget();
$titles = function ( $html ) { preg_match_all( '/class="pgc-ne-event"[^>]*>(.*?)(<span class="screen-reader-text">|<\/span>$|<\/a>|<\/span><\/li>)/', $html, $m ); return $m[1]; };
$de_month = array( 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez' );
$de_date = function ( $ymd ) use ( $de_month ) { return substr( $ymd, 8, 2 ) . ' ' . $de_month[ (int) substr( $ymd, 5, 2 ) - 1 ] . ' ' . substr( $ymd, 0, 4 ); };

// 1. default tile (German): the next 3 events that start today or later
$html = do_shortcode( '[pgc_next_event]' );
check( array( 'Heute startet', 'ITSM Online Forum (TBC)', 'Böse Konferenz' ) === $titles( $html ), 'next 3 events in date order, tentative marked (TBC): ' . implode( ' / ', $titles( $html ) ) );
check( false === strpos( $html, 'Laufende Konferenz' ) && false === strpos( $html, 'Vergangene Messe' ), 'events that already started or ended are left out' );
check( false !== strpos( $html, '<time class="pgc-ne-date" datetime="' . $d( 0 ) . '">' . $de_date( $d( 0 ) ) . '</time>' ), 'German date in the date column (' . $de_date( $d( 0 ) ) . ')' );
check( false !== strpos( $html, '<h3 class="pgc-ne-heading">IT &amp; ITSM Veranstaltungen</h3>' ), 'German heading' );
check( false !== strpos( $html, '<a class="pgc-ne-all" href="' . esc_url( home_url( '/itsm-veranstaltungskalender/' ) ) . '">Alle<span class="screen-reader-text"> Veranstaltungen im Kalender</span>' ), '"Alle" links to the German calendar page, with a full name for screen readers' );
check( false !== strpos( $html, 'href="https://example.org/Heute%20startet" target="_blank" rel="noopener noreferrer">Heute startet<span class="screen-reader-text"> (öffnet in neuem Tab)</span>' ), 'event title links to its website in a new tab (noopener)' );
check( 1 === substr_count( $html, '<style id="pgc-next-event-css">' ) && false === strpos( do_shortcode( '[pgc_next_event]' ), '<style' ), 'styles printed once per page' );
check( 9 === count( pgc_ne_events() ), 'keeps 9 valid events not yet ended; drops past, non-text title, impossible date, end before start, empty title' );
$timeout = (int) get_option( '_transient_timeout_' . PGC_NE_CACHE );
check( is_array( get_transient( PGC_NE_CACHE ) ) && abs( $timeout - time() - 6 * HOUR_IN_SECONDS ) < 60, 'cached for 6 hours' );
$autoload = $GLOBALS['wpdb']->get_var( "SELECT autoload FROM {$GLOBALS['wpdb']->options} WHERE option_name='" . PGC_NE_BACKUP . "'" );
check( is_array( get_option( PGC_NE_BACKUP ) ) && in_array( $autoload, array( 'no', 'off' ), true ), 'last good copy stored, not autoloaded' );
$a = $GLOBALS['pgc_test_last_args'];
check( 8 === $a['timeout'] && 4 * MB_IN_BYTES === $a['limit_response_size'] && ! empty( $a['reject_unsafe_urls'] ), 'download: 8 s timeout, 4 MB limit, unsafe URLs rejected (wp_safe_remote_get)' );

// 2. count and filters
check( 8 === count( $titles( do_shortcode( '[pgc_next_event count="10"]' ) ) ), 'count="10": all 8 events that start today or later' );
check( 1 === count( $titles( do_shortcode( '[pgc_next_event count="0"]' ) ) ) && 1 === count( $titles( do_shortcode( '[pgc_next_event count="abc"]' ) ) ), 'count below 1 or not a number: 1 event' );
check( array( 'ITSM Online Forum (TBC)', 'DACH ITSM Tage' ) === $titles( do_shortcode( '[pgc_next_event relevance="core"]' ) ), 'relevance="core": only ITSM events' );
check( array( 'Heute startet', 'DACH ITSM Tage', 'Prozent-Link', 'Ohne Website' ) === $titles( do_shortcode( '[pgc_next_event region="dach" count="10"]' ) ), 'region filter, case-insensitive' );
check( array( 'Märzkonferenz', 'Jahreswechsel-Summit' ) === $titles( do_shortcode( '[pgc_next_event relevance="peripheral" region="International, Online"]' ) ), 'combined filters with comma lists' );
check( '' === do_shortcode( '[pgc_next_event region="Mars"]' ), 'no matching event: renders nothing' );
$intl = do_shortcode( '[pgc_next_event region="International"]' );
check( false !== strpos( $intl, '>15 Mär 2027</time>' ) && false !== strpos( $intl, '>30 Dez 2027</time>' ), 'German month names (15 Mär 2027, 30 Dez 2027; capitals via CSS)' );
$plain = do_shortcode( '[pgc_next_event region="DACH" count="10"]' );
check( false !== strpos( $plain, '<span class="pgc-ne-event">Ohne Website</span>' ), 'event without website: title without link' );
check( false !== strpos( $plain, 'href="https://example.org/a%20b?x=1&#038;y=2"' ), 'event link keeps %20 and the query string' );

// 3. hostile data and attributes
$bad = do_shortcode( '[pgc_next_event relevance="peripheral" region="Europe"]' );
check( false !== strpos( $bad, '<span class="pgc-ne-event">Böse Konferenz</span>' ), 'HTML in the title is stripped, and no link for a javascript: URL' );
check( false === stripos( $bad, '<script' ) && false === stripos( $bad, 'onerror' ) && false === stripos( $bad, 'javascript:' ) && false === stripos( $bad, '<img' ), 'no script, event handler, javascript: or injected image in the output' );
$atk = do_shortcode( '[pgc_next_event link="javascript:alert(1)" heading="<script>alert(2)</script>Termine <b>bald</b>"]' );
check( false === stripos( $atk, 'javascript:' ) && false === stripos( $atk, '<script' ) && false !== strpos( $atk, '<h3 class="pgc-ne-heading">Termine bald</h3>' ) && false !== strpos( $atk, 'href="' . esc_url( home_url( '/itsm-veranstaltungskalender/' ) ) . '"' ), 'javascript: link and HTML in heading: ignored, "Alle" falls back to the calendar page' );
check( false !== strpos( do_shortcode( '[pgc_next_event link="/kalender/" heading="Nächste Termine"]' ), 'href="/kalender/">Alle' ), 'link and heading attributes' );
$q = do_shortcode( '[pgc_next_event link="x\" onmouseover=\"alert(1)"]' );
check( false === strpos( $q, '" onmouseover' ), 'quotes in link attribute cannot break out of href' );

// 4. English
$GLOBALS['pgc_test_lang'] = 'en';
$en = do_shortcode( '[pgc_next_event region="International"]' );
check( false !== strpos( $en, '<h3 class="pgc-ne-heading">IT &amp; ITSM Events</h3>' ) && false !== strpos( $en, '>All<span class="screen-reader-text"> events in the calendar</span>' ) && false !== strpos( $en, esc_url( home_url( '/en/itsm-events-calendar/' ) ) ), 'English heading, "All" and calendar link' );
check( false !== strpos( $en, '>15 Mar 2027</time>' ) && false !== strpos( $en, '>30 Dec 2027</time>' ) && false !== strpos( $en, '(opens in a new tab)' ), 'English month names and new-tab note' );
$GLOBALS['pgc_test_lang'] = 'de';

// 5. caching and failures
check( 1 === $GLOBALS['pgc_test_calls'], 'one download for all tiles above (cache used)' );
$GLOBALS['pgc_test_body'] = wp_json_encode( array( 'events' => array( $ev( 'Neue Daten', $d( 2 ), $d( 2 ) ) ) ) );
check( false !== strpos( do_shortcode( '[pgc_next_event]' ), 'Heute startet' ), 'within 6 hours the cached data is used' );
foreach ( array( 'error' => 'network error', 'notfound' => 'HTTP 404' ) as $mode => $label ) {
	delete_transient( PGC_NE_CACHE ); $GLOBALS['pgc_test_http'] = $mode; $before = $GLOBALS['pgc_test_calls'];
	$out = do_shortcode( '[pgc_next_event]' ); $timeout = (int) get_option( '_transient_timeout_' . PGC_NE_CACHE );
	check( false !== strpos( $out, 'Heute startet' ) && $GLOBALS['pgc_test_calls'] === $before + 1 && abs( $timeout - time() - 30 * MINUTE_IN_SECONDS ) < 60, "$label: last good copy shown, retry in 30 minutes" );
}
$GLOBALS['pgc_test_http'] = 'ok';
foreach ( array( 'not json', '{"events":"x"}', '[1,2]', str_repeat( 'x', 100 ) ) as $junk ) {
	delete_transient( PGC_NE_CACHE ); $GLOBALS['pgc_test_body'] = $junk;
	$ok = false !== strpos( do_shortcode( '[pgc_next_event]' ), 'Heute startet' );
	if ( ! $ok ) { break; }
}
check( $ok, 'unusable JSON: last good copy shown' );
pgc_ne_forget(); $GLOBALS['pgc_test_body'] = 'not json';
check( '' === do_shortcode( '[pgc_next_event]' ), 'unusable JSON and no copy yet: renders nothing' );
pgc_ne_forget(); $GLOBALS['pgc_test_body'] = wp_json_encode( array( 'events' => array( $events[0], $events[1] ) ) );
check( '' === do_shortcode( '[pgc_next_event]' ), 'only past and already running events: renders nothing' );
pgc_ne_forget(); $GLOBALS['pgc_test_body'] = wp_json_encode( array( 'events' => array( $ev( 'Neue Daten', $d( 2 ), $d( 2 ) ) ) ) );
check( array( 'Neue Daten' ) === $titles( do_shortcode( '[pgc_next_event]' ) ), 'after the cache expires, new data is shown (fewer than 3 events: shows what there is)' );

// 6. real download from GitHub Pages
pgc_ne_forget(); unset( $GLOBALS['pgc_test_http'] );
$t0 = microtime( true ); $live = do_shortcode( '[pgc_next_event]' ); $ms = round( ( microtime( true ) - $t0 ) * 1000 );
preg_match_all( '/<time[^>]*>(.*?)<\/time>/', $live, $dates );
$rows = array_map( function ( $date, $title ) { return "$date $title"; }, $dates[1], $titles( $live ) );
check( 3 === count( $rows ), 'real download from GitHub Pages (' . $ms . ' ms): ' . implode( ' | ', $rows ) );
echo 'INFO  real data: ' . count( pgc_ne_events() ) . " events not yet ended, cached\n";

// 7. deactivation cleans up (re-activate for the page test afterwards)
deactivate_plugins( 'pgc-next-event/pgc-next-event.php' );
check( false === get_transient( PGC_NE_CACHE ) && false === get_option( PGC_NE_BACKUP ), 'deactivation removes cached data' );
activate_plugin( 'pgc-next-event/pgc-next-event.php' );
check( is_uninstallable_plugin( 'pgc-next-event/pgc-next-event.php' ), 'uninstall hook registered' );

if ( ! get_page_by_path( 'pgc-test-seite' ) ) {
	wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'pgc-test-seite', 'post_title' => 'Testseite',
		'post_content' => '<!-- wp:shortcode -->[pgc_next_event]<!-- /wp:shortcode --><!-- wp:shortcode -->[pgc_next_event relevance="core"]<!-- /wp:shortcode -->' ) );
}
check( empty( $warnings ), 'no PHP warnings or notices from the plugin' . ( $warnings ? ': ' . implode( ' | ', array_unique( $warnings ) ) : '' ) );
echo $fails ? "$fails FAILED\n" : "ALL PLUGIN TESTS PASSED\n";
