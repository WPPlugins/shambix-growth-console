<?php
/**
 * Factory defaults for a fresh install (generic, site-agnostic).
 * Author seed model lives in includes/profiles/shambix/ (Import only; zip-excluded).
 * Site model: Profiles. Connections: Settings.
 */
defined( 'ABSPATH' ) || exit;

/** Empty hub map — Profiles / Claude Build fill this in. */
function shamgrco_default_hubs() {
	return array(
		'home' => array(
			'label'  => __( 'Home & Contact', 'shambix-growth-console' ),
			'en'     => array( '/' ),
			'it'     => array(),
			'legacy' => array(),
		),
	);
}

/** Neutral stubs (schema ≥2 Profiles usually start empty; Claude Build fills site-specific modifiers). */
function shamgrco_default_modifiers() {
	return array(
		'en' => array( '' ),
		'it' => array( '' ),
	);
}

/**
 * Soft buyer-intent PCRE body by site kind (factory / AI fallback only).
 * Claude Build must infer site-specific tokens; use these only when inference fails.
 *
 * @param string $site_kind    services|shop.
 * @param bool   $catalog_mode Woo catalog-only (leads, not cart).
 * @return string
 */
function shamgrco_default_regex_buyer_for_kind( $site_kind = 'services', $catalog_mode = false ) {
	if ( $catalog_mode ) {
		return '\b(quote|project|inquiry|catalogue|catalog|download|request|rfq|preventivo|progetto|catalogo)\b';
	}
	if ( 'shop' === $site_kind ) {
		return '\b(buy|purchase|price|order|shipping|cart|checkout|acquista|prezzo|spedizione|ordine)\b';
	}
	return '\b(hire|agency|cost|quote|service|consult|near me|agenzia|costo|preventivo|consulenza)\b';
}

/** Query classification regexes (PCRE body, no delimiters, case-insensitive). Soft factory only. */
function shamgrco_default_regex() {
	$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$host  = preg_replace( '/^www\./', '', $host );
	$brand = $host ? preg_quote( preg_replace( '/\.[a-z]{2,}$/i', '', $host ), '~' ) : '';
	return array(
		'brand' => $brand,
		'hobby' => '',
		// Services-shaped soft default; AI profiling must replace with site_kind-matched tokens.
		'buyer' => shamgrco_default_regex_buyer_for_kind( 'services', false ),
		'geo'   => '',
	);
}

/**
 * Initial action plan for a fresh profile (Claude rewrites on each AI regeneration).
 * Keep this generic — never site-specific factory pollution.
 */
function shamgrco_default_plan() {
	$rows = array(
		array(
			'g1',
			__( 'This week', 'shambix-growth-console' ),
			__( 'Other', 'shambix-growth-console' ),
			__( 'Add a Growth Cloud API key in Settings, open Profiles, and run Build with AI until the profile is ready.', 'shambix-growth-console' ),
			__( 'Critical', 'shambix-growth-console' ),
			'todo',
		),
		array(
			'g2',
			__( 'This week', 'shambix-growth-console' ),
			__( 'Other', 'shambix-growth-console' ),
			__( 'Connect Google Search Console + GA4 in Settings, then run Refresh data (only after the profile is ready).', 'shambix-growth-console' ),
			__( 'Critical', 'shambix-growth-console' ),
			'todo',
		),
		array(
			'g3',
			__( 'This week', 'shambix-growth-console' ),
			__( 'Other', 'shambix-growth-console' ),
			__( 'Review hubs, brand/buyer regexes and audit pages on Profiles (Recheck with AI after structural edits).', 'shambix-growth-console' ),
			__( 'High', 'shambix-growth-console' ),
			'todo',
		),
		array(
			'g4',
			__( 'Weeks 2-4', 'shambix-growth-console' ),
			__( 'Content', 'shambix-growth-console' ),
			__( 'Pick 3–5 buyer-intent keyword opportunities and improve titles/meta or publish a focused page.', 'shambix-growth-console' ),
			__( 'High', 'shambix-growth-console' ),
			'todo',
		),
		array(
			'g5',
			__( 'Weeks 2-4', 'shambix-growth-console' ),
			__( 'Tracking', 'shambix-growth-console' ),
			__( 'After changes, mark matching Action plan tasks Done (Overview → Shipped updates automatically) and compare Overview before/after.', 'shambix-growth-console' ),
			__( 'Medium', 'shambix-growth-console' ),
			'todo',
		),
	);
	$out = array();
	foreach ( $rows as $r ) {
		$out[] = array_combine( array( 'id', 'phase', 'area', 'task', 'impact', 'status' ), $r );
	}
	return $out;
}
