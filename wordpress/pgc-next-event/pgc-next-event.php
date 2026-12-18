<?php
/**
 * Plugin Name:       PGC Nächste Veranstaltungen
 * Plugin URI:        https://github.com/filon123/itsm-event-calendar
 * Description:       Shortcode [pgc_next_event]: kompakte Kachel mit den nächsten Veranstaltungen aus dem IT- und ITSM-Veranstaltungskalender, z. B. für eine Seitenleiste.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            PAAN-Group Consulting
 * Update URI:        false
 *
 * How it works: the server (not the visitor's browser) downloads the calendar's events.json from GitHub Pages,
 * keeps the upcoming events for 6 hours (plus a last good copy in case GitHub cannot be reached) and renders the
 * next ones as HTML. Visitors never contact GitHub, the tile is in the page from the start, and nothing here can
 * write to WordPress: no settings page, no AJAX/REST endpoint, no stored user input.
 *
 * Usage (Elementor: "Shortcode" widget):
 *   [pgc_next_event]                     the next 3 events of any kind
 *   count="5"                            number of events (1–10)
 *   relevance="core"                     only ITSM/ESM events  (core, related, peripheral; comma-separated)
 *   region="DACH"                        only one region       (DACH, Europe, Online, International; comma-separated)
 *   heading="…"                          other heading         (default: "IT & ITSM Veranstaltungen" / "IT & ITSM Events")
 *   link="/itsm-veranstaltungskalender/" target of "Alle"      (default: calendar page of the Polylang language)
 * Lists events that start today or later. Renders nothing when no event matches, so the panel stays as it was.
 */

defined( 'ABSPATH' ) || exit;

const PGC_NE_SOURCE = 'https://filon123.github.io/itsm-event-calendar/events.json';
const PGC_NE_CACHE  = 'pgc_next_event_data';    // transient: upcoming events, refreshed every 6 hours
const PGC_NE_BACKUP = 'pgc_next_event_backup';  // option: last good copy, used while GitHub cannot be reached

add_shortcode( 'pgc_next_event', 'pgc_ne_shortcode' );
register_deactivation_hook( __FILE__, 'pgc_ne_forget' );
register_uninstall_hook( __FILE__, 'pgc_ne_forget' );

/** Remove the cached data (on deactivation and uninstall). */
function pgc_ne_forget() {
	delete_transient( PGC_NE_CACHE );
	delete_option( PGC_NE_BACKUP );
}

/** Upcoming events, sorted by start date: from the cache, else from GitHub Pages, else the last good copy. */
function pgc_ne_events() {
	$events = get_transient( PGC_NE_CACHE );
	if ( is_array( $events ) ) {
		return $events;
	}
	$events = pgc_ne_fetch();
	if ( null === $events ) {
		$backup = get_option( PGC_NE_BACKUP );
		$events = is_array( $backup ) ? $backup : array();
		set_transient( PGC_NE_CACHE, $events, 30 * MINUTE_IN_SECONDS );   // try GitHub again in half an hour
		return $events;
	}
	update_option( PGC_NE_BACKUP, $events, false );
	set_transient( PGC_NE_CACHE, $events, 6 * HOUR_IN_SECONDS );
	return $events;
}

/** Download events.json and keep only clean, upcoming events. Returns null if the download or the data is unusable. */
function pgc_ne_fetch() {
	$response = wp_safe_remote_get(
		apply_filters( 'pgc_next_event_source', PGC_NE_SOURCE ),
		array(
			'timeout'             => 8,
			'redirection'         => 2,
			'limit_response_size' => 4 * MB_IN_BYTES,
			'headers'             => array( 'Accept' => 'application/json' ),
		)
	);
	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return null;
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) || ! isset( $data['events'] ) || ! is_array( $data['events'] ) ) {
		return null;
	}
	$today  = wp_date( 'Y-m-d' );
	$events = array();
	foreach ( $data['events'] as $raw ) {
		$event = pgc_ne_clean( $raw );
		if ( $event && $event['end'] >= $today ) {
			$events[] = $event;
		}
	}
	usort(
		$events,
		function ( $a, $b ) {
			return array( $a['start'], $a['title'] ) <=> array( $b['start'], $b['title'] );
		}
	);
	return array_slice( $events, 0, 500 );
}

/** One event from events.json, reduced to the fields the tile needs and sanitized; null if unusable. */
function pgc_ne_clean( $raw ) {
	if ( ! is_array( $raw ) ) {
		return null;
	}
	$raw_text = function ( $key ) use ( $raw ) {
		return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
	};
	$text     = function ( $key ) use ( $raw_text ) {
		return sanitize_text_field( $raw_text( $key ) );
	};
	$start = $text( 'start' );
	$end   = $text( 'end' ) ? $text( 'end' ) : $start;
	$title = $text( 'title' );
	if ( '' === $title || ! pgc_ne_is_date( $start ) || ! pgc_ne_is_date( $end ) || $end < $start ) {
		return null;
	}
	return array(
		'title'     => $title,
		'start'     => $start,
		'end'       => $end,
		'url'       => esc_url_raw( $raw_text( 'url' ), array( 'http', 'https' ) ),   // not sanitize_text_field: it drops %20 etc.
		'relevance' => strtolower( $text( 'relevance' ) ),
		'region'    => $text( 'region' ),
		'tentative' => 'tentative' === $text( 'status' ),
	);
}

function pgc_ne_is_date( $value ) {
	return (bool) preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
}

/** Page language: Polylang if active, else the site language. Only German and English are supported. */
function pgc_ne_lang() {
	$lang = function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : '';
	if ( ! $lang ) {
		$lang = substr( determine_locale(), 0, 2 );
	}
	return 'de' === $lang ? 'de' : 'en';
}

/** "06 Jan 2027" (shown in capitals by CSS: "06 JAN 2027"); German month names on German pages ("06 Mär 2027"). */
function pgc_ne_date( $date, $lang ) {
	$months = 'de' === $lang
		? array( 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez' )
		: array( 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' );
	return substr( $date, 8, 2 ) . ' ' . $months[ (int) substr( $date, 5, 2 ) - 1 ] . ' ' . substr( $date, 0, 4 );
}

/** Comma-separated shortcode attribute → lower-case list. */
function pgc_ne_list( $value ) {
	return array_values( array_filter( array_map( 'trim', explode( ',', strtolower( (string) $value ) ) ) ) );
}

/** [pgc_next_event] */
function pgc_ne_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'count'     => 3,
			'relevance' => '',
			'region'    => '',
			'heading'   => '',
			'link'      => '',
		),
		$atts,
		'pgc_next_event'
	);
	$lang      = pgc_ne_lang();
	$count     = max( 1, min( 10, (int) $atts['count'] ) );
	$relevance = pgc_ne_list( $atts['relevance'] );
	$region    = pgc_ne_list( $atts['region'] );
	$today     = wp_date( 'Y-m-d' );

	$picked = array();
	foreach ( pgc_ne_events() as $event ) {
		if ( $event['start'] < $today
			|| ( $relevance && ! in_array( $event['relevance'], $relevance, true ) )
			|| ( $region && ! in_array( strtolower( $event['region'] ), $region, true ) ) ) {
			continue;
		}
		$picked[] = $event;
		if ( count( $picked ) >= $count ) {
			break;
		}
	}
	if ( ! $picked ) {
		return '';
	}

	$t = 'de' === $lang
		? array( 'heading' => 'IT & ITSM Veranstaltungen', 'all' => 'Alle', 'all_sr' => ' Veranstaltungen im Kalender', 'new_tab' => '(öffnet in neuem Tab)' )
		: array( 'heading' => 'IT & ITSM Events', 'all' => 'All', 'all_sr' => ' events in the calendar', 'new_tab' => '(opens in a new tab)' );
	$default  = 'de' === $lang ? home_url( '/itsm-veranstaltungskalender/' ) : home_url( '/en/itsm-events-calendar/' );
	$calendar = esc_url( apply_filters( 'pgc_next_event_calendar_url', $atts['link'] ? $atts['link'] : $default, $lang ) );
	$calendar = $calendar ? $calendar : esc_url( $default );   // an unusable link="…" falls back to the calendar page
	$heading  = '' !== trim( $atts['heading'] ) ? sanitize_text_field( $atts['heading'] ) : $t['heading'];

	$html  = pgc_ne_style();
	$html .= '<div class="pgc-ne"><div class="pgc-ne-head">';
	$html .= '<h3 class="pgc-ne-heading">' . esc_html( $heading ) . '</h3>';
	$html .= '<a class="pgc-ne-all" href="' . $calendar . '">' . esc_html( $t['all'] )
		. '<span class="screen-reader-text">' . esc_html( $t['all_sr'] ) . '</span>'
		. '<svg aria-hidden="true" viewBox="0 0 10 16" width="7" height="11"><path d="M2 2l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a>';
	$html .= '</div><ul class="pgc-ne-list">';
	foreach ( $picked as $event ) {
		$title = esc_html( $event['title'] . ( $event['tentative'] ? ' (TBC)' : '' ) );
		$html .= '<li><time class="pgc-ne-date" datetime="' . esc_attr( $event['start'] ) . '">' . esc_html( pgc_ne_date( $event['start'], $lang ) ) . '</time>';
		$html .= $event['url']
			? '<a class="pgc-ne-event" href="' . esc_url( $event['url'] ) . '" target="_blank" rel="noopener noreferrer">' . $title
				. '<span class="screen-reader-text"> ' . esc_html( $t['new_tab'] ) . '</span></a>'
			: '<span class="pgc-ne-event">' . $title . '</span>';
		$html .= '</li>';
	}
	$html .= '</ul></div>';
	return $html;
}

/** Tile styles, printed once per page right before the first tile (so it never shows unstyled). Same frame, font
 *  and colors as the side panel's post cards; colors and fonts come from the Elementor site settings where they
 *  exist. Selectors carry the .pgc-ne prefix so the theme's general a/h3/ul rules cannot override them. */
function pgc_ne_style() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	$font = 'var(--e-global-typography-text-font-family, "Maven Pro"), sans-serif';
	$navy = 'var(--e-global-color-primary, #0A3658)';
	return '<style id="pgc-next-event-css">'
		. '.pgc-ne{border:1px solid #D9D9D9;border-radius:20px;background:#fff;padding:20px 22px 22px}'
		. '.pgc-ne .pgc-ne-head{display:flex;align-items:baseline;justify-content:space-between;gap:12px;margin:0 0 14px}'
		. '.pgc-ne h3.pgc-ne-heading{margin:0;padding:0;font-family:' . $font . ';font-size:1.125rem;font-weight:700;line-height:1.2;color:' . $navy . '}'
		. '.pgc-ne a.pgc-ne-all{flex:none;display:inline-flex;align-items:center;gap:6px;font-family:' . $font . ';font-size:.875rem;font-weight:700;line-height:1.2;letter-spacing:.12em;text-transform:uppercase;text-decoration:none;color:' . $navy . '}'
		. '.pgc-ne ul.pgc-ne-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:10px}'
		. '.pgc-ne ul.pgc-ne-list li{display:grid;grid-template-columns:6rem 1fr;column-gap:12px;align-items:baseline;margin:0;padding:0;list-style:none}'
		. '.pgc-ne .pgc-ne-date{font-family:' . $font . ';font-size:.875rem;font-weight:400;line-height:1.3;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap;font-variant-numeric:tabular-nums;color:#0A3658B0}'
		. '.pgc-ne .pgc-ne-event{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;font-family:' . $font . ';font-size:1rem;font-weight:700;line-height:1.3;text-decoration:none;color:' . $navy . '}'
		. '.pgc-ne a.pgc-ne-all:hover,.pgc-ne a.pgc-ne-all:focus-visible,.pgc-ne a.pgc-ne-event:hover,.pgc-ne a.pgc-ne-event:focus-visible{color:var(--e-global-color-accent, #1AB7EA)}'
		. '.pgc-ne .screen-reader-text{position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}'
		. '</style>';
}
