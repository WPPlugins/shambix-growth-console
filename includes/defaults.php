<?php
/**
 * Factory defaults for a fresh install (generic, site-agnostic).
 * Shambix-specific model/plan live only in includes/profiles/shambix/ (Import) and _dev backups.
 * Everything here is editable from Profiles (site model) and Settings (connections).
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

function shamgrco_default_modifiers() {
	return array(
		'en' => array( '', ' cost', ' services', ' company', ' agency', ' near me' ),
		'it' => array( '', ' costo', ' prezzi', ' agenzia', ' preventivo' ),
	);
}

function shamgrco_default_audit_pages() {
	return array( '/' );
}

/** Query classification regexes (PCRE body, no delimiters, case-insensitive). Empty until Profiles/Claude. */
function shamgrco_default_regex() {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$host = preg_replace( '/^www\./', '', $host );
	$brand = $host ? preg_quote( preg_replace( '/\.[a-z]{2,}$/i', '', $host ), '~' ) : '';
	return array(
		'brand' => $brand,
		'hobby' => '',
		'buyer' => '\b(hire|agency|compan(y|ies)|service|cost|price|quote|developer|consultant|near me)\b',
		'geo'   => '',
	);
}

function shamgrco_default_context() {
	$name = get_bloginfo( 'name' );
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$who  = $name ? $name : __( 'This site', 'shambix-growth-console' );
	return $who . ( $host ? ' (' . $host . ')' : '' )
		. ".\n" . __( 'Describe who you sell to, your main services or product lines, and what a good lead looks like. AI uses this on every analysis.', 'shambix-growth-console' );
}

/** Milestones drawn on the trend charts: "YYYY-MM-DD | label" per line. */
function shamgrco_default_milestones() {
	return '';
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
