<?php
/**
 * Dashboard iframe chrome strings (static UI).
 * AI advice language is separate (Settings advice language).
 * Source keys: _dev/scripts/dash_i18n_keys.json (regenerate with _dev/scripts/gen_dash_i18n_php.py).
 */
defined( 'ABSPATH' ) || exit;

class SHAMGRCO_Dashboard_I18n {
	/** @return array<string,string> key => translated string */
	public static function strings() {
		return array(
			/* translators: Dashboard UI. themeBtn title (standalone) */
			'themeSwitchTitle' => __( 'Switch light / dark theme', 'shambix-growth-console' ),
			/* translators: Dashboard UI. themeBtn aria-label */
			'themeSwitchAria' => __( 'Switch theme', 'shambix-growth-console' ),
			/* translators: Dashboard UI. themeBtn title when dark */
			'themeToLight' => __( 'Switch to light theme', 'shambix-growth-console' ),
			/* translators: Dashboard UI. themeBtn title when light */
			'themeToDark' => __( 'Switch to dark theme', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {range}. standalone header meta; {range} = date range */
			'metaCoverage' => __( 'Coverage {range}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {when}. standalone header meta */
			'metaDataPulled' => __( 'Data pulled {when}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {when}. standalone header meta */
			'metaDashboardBuilt' => __( 'Dashboard built {when}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {site}. standalone header meta; GSC = Search Console property */
			'metaGscSite' => __( 'GSC {site}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {property}. standalone header meta */
			'metaGa4' => __( 'GA4 {property}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. default delta() label */
			'deltaVsPrior' => __( 'vs prior', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. CIP cell arrow tooltip (prior equal window) */
			'cipPriorWas' => __( 'Prior period: {n}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Since baseline KPI delta label */
			'deltaVsBaseline' => __( 'vs baseline', 'shambix-growth-console' ),
			/* translators: Dashboard UI. delta when prior is 0 and current > 0 */
			'deltaNew' => __( 'new', 'shambix-growth-console' ),
			/* translators: Dashboard UI. delta when no comparable prior */
			'deltaNoPrior' => __( 'no prior', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {label}, {prior}. delta flat; {label} usually vs prior */
			'deltaUnchanged' => __( 'unchanged {label} ({prior})', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {signedPct}, {label}, {prior}. delta up/down line */
			'deltaPct' => __( '{signedPct}% {label} ({prior})', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI spark canvas aria-label */
			'aria16WeekTrend' => __( '16-week trend', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Overview outcome KPI footnote when adj = 1; {n} = count */
			'kpiTestsExcludedOne' => __( '{n} test excluded', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Overview outcome KPI footnote when adj > 1; {n} = count */
			'kpiTestsExcluded' => __( '{n} tests excluded', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Tracking minus modal title */
			'kpiExclModalTitle' => __( 'Exclude test outcomes', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Tracking minus modal subtitle */
			'kpiExclModalSub' => __( 'Counts on this table stay raw. Overview and the WordPress widget subtract matching exclusions after save.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion modal kind label */
			'kpiExclLabelKind' => __( 'Type', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion modal from date */
			'kpiExclLabelFrom' => __( 'From', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion modal to date */
			'kpiExclLabelTo' => __( 'To', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion modal count */
			'kpiExclLabelCount' => __( 'Count', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion modal events CSV */
			'kpiExclLabelEvents' => __( 'Events', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion modal page paths */
			'kpiExclLabelPages' => __( 'Pages', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion pages input placeholder */
			'kpiExclPagesPlaceholder' => __( 'optional, comma-separated paths', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion modal reason */
			'kpiExclLabelReason' => __( 'Reason', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion events input placeholder */
			'kpiExclEventsPlaceholder' => __( 'optional, comma-separated', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion reason placeholder */
			'kpiExclReasonPlaceholder' => __( 'e.g. Own test form submits', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion kind option */
			'kpiAdjKindLeads' => __( 'Leads', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion kind option */
			'kpiAdjKindPurchases' => __( 'Purchases', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion modal primary button */
			'kpiExclSave' => __( 'Save exclusion', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion save error modal title */
			'kpiExclSaveFailTitle' => __( 'Could not save', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI exclusion save error body */
			'kpiExclSaveFail' => __( 'Save failed. Try again or edit exclusions under Profiles.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Tracking minus button title */
			'kpiExclMinusTitle' => __( 'Exclude this path count as a test outcome', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Tracking minus button aria-label */
			'kpiExclMinusAria' => __( 'Exclude test outcomes for this row', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Chip when event name is in a kpi_adjustments events list */
			'kpiExclAnnotated' => __( 'Excluded', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Excluded chip title */
			'kpiExclAnnotatedTitle' => __( 'This row matches a KPI test exclusion (event, page, and date range)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Lead/Purchase events card help, minus row label */
			'helpKeyTestExclusions' => __( 'Test exclusions (−)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Unified GA4 events card help modal sub */
			'helpTrackingOutEventsSub' => __( 'GA4 events for the last 90 days. Outcome events (leads or purchases) show page and day; other events are sitewide totals.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Unified events card help, what it shows (service) */
			'helpTrackingLeadOutEventsWhat' => __( 'Lead-related rows break down by event name, page path, and calendar day. Other GA4 events appear below without page or day. GA4 does not expose a per-fire event ID in standard reports.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Unified events card help, what it shows (shop) */
			'helpTrackingPurchaseOutEventsWhat' => __( 'Purchase-related rows break down by event name, page path, and calendar day. Other GA4 events appear below without page or day.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Unified events card help, minus button (service) */
			'helpTrackingOutEventsMinusService' => __( 'Click − on an outcome row to exclude tests for that event, page, and day. Count shows raw (−excluded) · net. − is disabled when net is 0. Overview updates after save.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Unified events card help, minus button (shop) */
			'helpTrackingOutEventsMinusShop' => __( 'Click − on a purchase outcome row to exclude tests for that event, page, and day. Count shows raw (−excluded) · net. − is disabled when net is 0.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Unified events card help, Custom chip */
			'helpTrackingCustomChipBody' => __( 'Custom marks event names that are not GA4 automatic, enhanced measurement, or recommended events (for example mailto_click or submit_lead_form).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Title on (−n) in count column */
			'kpiExclCountTitle' => __( 'Excluded from Overview KPIs (table still shows raw GA4)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Disabled minus button title when net count is 0 */
			'kpiExclMinusDisabledTitle' => __( 'Already fully excluded for this row', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Pill on GA4 events for non-allowlisted names */
			'ga4CustomEvent' => __( 'Custom', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Custom pill title */
			'ga4CustomEventTitle' => __( 'Not a standard GA4 automatic, enhanced measurement, or recommended event name', 'shambix-growth-console' ),
			/* translators: Dashboard UI. SEVL + impact section / plan impact */
			'sevCritical' => __( 'Critical', 'shambix-growth-console' ),
			/* translators: Dashboard UI. SEVL pill for warn */
			'sevWatch' => __( 'Watch', 'shambix-growth-console' ),
			/* translators: Dashboard UI. SEVL pill for good; also keywords Opportunity column header */
			'sevOpportunity' => __( 'Opportunity', 'shambix-growth-console' ),
			/* translators: Dashboard UI. SEVL pill for info; fallback verdict pill */
			'sevNote' => __( 'Note', 'shambix-growth-console' ),
			/* translators: Dashboard UI. impact label / IMPACT_SECTIONS key display */
			'sevHigh' => __( 'High', 'shambix-growth-console' ),
			/* translators: Dashboard UI. impact label / default impactOf; also sources Medium column */
			'sevMedium' => __( 'Medium', 'shambix-growth-console' ),
			/* translators: Dashboard UI. impact label */
			'sevLow' => __( 'Low', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL title */
			'kindChangeTitle' => __( 'Change title', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL meta */
			'kindChangeMeta' => __( 'Change meta description', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL copy */
			'kindEditCopy' => __( 'Edit copy', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL heading */
			'kindAddEditHeading' => __( 'Add / edit heading', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL faq */
			'kindAddFaq' => __( 'Add FAQ', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL new-post */
			'kindWritePost' => __( 'Write a post', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL new-landing */
			'kindNewLanding' => __( 'New landing page', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL internal-link */
			'kindInternalLink' => __( 'Add internal link', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL technical; also plan area */
			'kindTechnical' => __( 'Technical', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL conversion; also plan area */
			'kindConversion' => __( 'Conversion', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL tracking; plan area; Tracking status pill on lead/purchase panel */
			'kindTracking' => __( 'Tracking', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL offpage */
			'kindOffpage' => __( 'Off-page', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL local */
			'kindLocalSeo' => __( 'Local SEO', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KINDL measure */
			'kindMeasure' => __( 'Measure', 'shambix-growth-console' ),
			/* translators: Dashboard UI. TABS label */
			'tabOverview' => __( 'Overview', 'shambix-growth-console' ),
			/* translators: Dashboard UI. TABS label */
			'tabSearchQueries' => __( 'Search queries', 'shambix-growth-console' ),
			/* translators: Dashboard UI. TABS hubs for services (shop and content have their own labels) */
			'tabServicePages' => __( 'Service pages', 'shambix-growth-console' ),
			/* translators: Dashboard UI. TABS hubs when shop */
			'tabProductPages' => __( 'Product pages', 'shambix-growth-console' ),
			/* translators: Dashboard UI. TABS + keywords h2 */
			'tabKeywordOpportunities' => __( 'Keyword opportunities', 'shambix-growth-console' ),
			/* translators: Dashboard UI. TABS pages; also plan AREA_ENUM category */
			'tabContent' => __( 'Content', 'shambix-growth-console' ),
			/* translators: Dashboard UI. TABS + funnels h2 */
			'tabFunnels' => __( 'Funnels', 'shambix-growth-console' ),
			/* translators: Dashboard UI. TABS + geo h2 (GEO v1 referrals) */
			'tabAiTraffic' => __( 'AI traffic', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Tab label: where visits come from (channels, sources, countries, devices, AI tools); internal id rem */
			'tabAudience' => __( 'Sources', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge: Search Console */
			'sourceBadgeGsc' => __( 'GSC', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge: Google Analytics */
			'sourceBadgeGa' => __( 'GA', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge: GSC + GA */
			'sourceBadgeBoth' => __( 'GSC + GA', 'shambix-growth-console' ),
			/* translators: Dashboard UI. TABS + tracking h2 */
			'tabTrackingHealth' => __( 'Tracking health', 'shambix-growth-console' ),
			/* translators: Dashboard UI. TABS + plan h2 */
			'tabActionPlan' => __( 'Action plan', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sitewide funnel on Funnels tab */
			'funnelSiteTitle' => __( 'Organic search to outcomes (28 days)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sitewide funnel step */
			'funnelStepImpressions' => __( 'Impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sitewide funnel step */
			'funnelStepClicks' => __( 'Clicks', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sitewide funnel outcomes (services) */
			'funnelStepOutcomes' => __( 'Organic outcomes', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sitewide funnel outcomes (shop) */
			'funnelStepPurchases' => __( 'Organic purchases', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sitewide funnel note */
			'funnelNoContactsSite' => __( 'Organic search visits arrived, but no organic tracked contacts yet in this window.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sitewide funnel note */
			'funnelNoPurchasesSite' => __( 'Organic search visits arrived, but no organic tracked purchases yet in this window.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels tab lede */
			'funnelsLede' => __( 'Organic search stage funnel (impressions → clicks → visits → outcomes), monthly Search Console trend, then on-site page journeys from all channels.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels tab lede services */
			'funnelsLedeService' => __( 'Organic search toward a contact or enquiry, monthly Search Console trend, plus on-site page journeys from all channels (not only search).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels tab lede catalog */
			'funnelsLedeCatalog' => __( 'Organic search toward a category page and enquiry, monthly Search Console trend, plus on-site page journeys from all channels (not only search).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels tab lede shop */
			'funnelsLedeShop' => __( 'Organic search toward a purchase, monthly Search Console trend, plus on-site page journeys from all channels (not only search).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels empty */
			'funnelsEmptyFunnel' => __( 'No funnel numbers yet. Run Refresh after Search Console and GA4 are connected.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Empty path_graph */
			'funnelsPathsPlaceholder' => __( 'Entry pages and next steps (all channels) will appear here after the next Refresh.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. path_edges_l28_error */
			'funnelsPathsError' => __( 'Path data could not be loaded this Refresh. Other funnel numbers may still be fine.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Path flow chart title */
			'funnelsPathFlowTitle' => __( 'Path flow (all channels)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Paths subhead */
			'funnelsEntriesTitle' => __( 'Entry pages', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Empty next hops */
			'funnelsNoNextHops' => __( 'No strong next-page hops from the top entry in this window.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. High in, weak out */
			'funnelsAbandonTitle' => __( 'Likely abandon pages (all channels)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels proximity panel */
			'funnelsProximityTitle' => __( 'Closest to conversion (all channels)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Empty proximity */
			'funnelsProximityPlaceholder' => __( 'Pages that send traffic toward your money or contact pages will appear after Refresh.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. proximity_mode paths */
			'funnelsProximityPathsNote' => __( 'On-site journeys (all channels): pages that send the most sessions toward your money or contact pages.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. proximity_mode events */
			'funnelsProximityEventsNote' => __( 'Pages where tracked outcomes fired (all channels; path hops were not available).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {pct}. Share lost between two funnel steps */
			'funnelsDropoffLabel' => __( '{pct} dropoff', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {x}. Funnel chart scale-break note */
			'funnelsScaleBreak' => __( 'Impressions bar not to scale: impressions are {x}× clicks. Blue bars after that share one scale; % labels are the real step rates.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Path flow bucket of smaller pages */
			'funnelsOtherPages' => __( '{n} other pages', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Path flow column header */
			'funnelsStepAfter' => __( '1 step after', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Path flow column header */
			'funnelsStepsAfter' => __( '{n} steps after', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Path flow column total */
			'funnelsSessionsN' => __( '{n} sessions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Path flow chart note */
			'funnelsPathwaysLede' => __( 'On-site journeys from all channels (not organic-only). Estimated from GA4 page-to-page transitions (28 days). Steps after the entry page are modelled, not exact per-session paths.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Column header */
			'funnelsExitRate' => __( 'Exit rate', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Likely abandon pages note */
			'funnelsAbandonNote' => __( 'All channels: pages that receive visits but pass few of them on. Exit rate = share of incoming sessions that did not move to another page.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart legend */
			'funnelsLegendKept' => __( 'People who reached this step', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart legend */
			'funnelsLegendLost' => __( 'Dropped off since the previous step', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart, shown when the AI analysis has no funnel reading yet */
			'funnelsAiPending' => __( 'A reading of each step for this site (what is healthy, what to fix first) appears here after the next AI analysis.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart */
			'funnelsRateCtr' => __( 'Click-through rate', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart */
			'funnelsRateLanding' => __( 'Clicks recorded as visits', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart */
			'funnelsRateConvLeads' => __( 'Organic visits that became contacts', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart */
			'funnelsRateConvPurchases' => __( 'Organic visits that became purchases', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart (content / goals) */
			'funnelsRateConvGoals' => __( 'Organic visits that became goals', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {pct}. Funnels stage chart */
			'funnelsWasPrior' => __( 'was {pct} in the previous 28 days', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Funnels stage chart */
			'funnelsLostCtr' => __( '{n} impressions without a click', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Funnels stage chart */
			'funnelsLostLanding' => __( '{n} clicks not seen in GA4', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Funnels stage chart */
			'funnelsLostConvLeads' => __( '{n} visits without a contact', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Funnels stage chart */
			'funnelsLostConvPurchases' => __( '{n} visits without a purchase', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Funnels stage chart; {n}=count (content / goals) */
			'funnelsLostConvGoals' => __( '{n} visits without a goal', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart */
			'funnelsStatusGood' => __( 'OK', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart */
			'funnelsStatusWatch' => __( 'Watch', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart */
			'funnelsStatusFix' => __( 'Fix first', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Funnels stage chart */
			'funnelsStatusEarly' => __( 'Too early', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.funnels */
			'helpFunnelsTitle' => __( 'Funnels', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.funnels */
			'helpFunnelsSub' => __( 'Organic search stage funnel and monthly Search Console trend, plus on-site page journeys from all channels.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.funnels */
			'helpFunnelsWhatBody' => __( 'Stage chart: Search Console impressions/clicks, then GA4 Organic Search visits and organic outcomes (not the same as Overview Tracked leads, which count all channels). Monthly search is Search Console. Blue bars are absolute volume (impressions may use a scale break). Path panels below are separate: on-site journeys from all channels.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.funnels services */
			'helpFunnelsWhatBodyService' => __( 'Stage chart: Search Console impressions/clicks, then GA4 Organic Search visits and organic contacts (Overview Tracked leads counts all channels). Monthly search is Search Console. Path panels are on-site journeys from all channels.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.funnels catalog */
			'helpFunnelsWhatBodyCatalog' => __( 'Stage chart: Search Console impressions/clicks, then GA4 Organic Search visits and organic enquiries (Overview Tracked leads counts all channels). Missing purchases are expected on a catalog site. Monthly search is Search Console. Path panels are on-site journeys from all channels.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.funnels shop */
			'helpFunnelsWhatBodyShop' => __( 'Stage chart: Search Console impressions/clicks, then GA4 Organic Search visits and organic purchases (Overview Tracked purchases counts all channels). Monthly search is Search Console. Path panels are on-site journeys from all channels.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.funnels */
			'helpFunnelsPathsBody' => __( 'On-site journeys from all channels (not organic-only). Path flow starts from top entry pages and follows where visits go next, up to three steps, estimated from GA4 page-to-page transitions. Likely abandon pages receive visits but pass few on; Closest to conversion lists pages that feed your money or contact pages. Dead GA paths stay on Tracking health.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP row key */
			'helpKeyPaths' => __( 'Paths', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sources panel: AI-tool referrals lede */
			'aiTrafficLede' => __( 'Sessions that arrived from AI chat tools. This is referral traffic, not whether those tools quoted your site.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sources tab lede */
			'audienceLede' => __( 'Where your visitors come from: channels, sources, countries, devices and AI tools. Use it to see who you reach; Tracking health covers whether the numbers can be trusted.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sources tab panel title */
			'aiTrafficPanelTitle' => __( 'Visits from AI tools', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.geo title (Sources tab) */
			'helpAudienceTitle' => __( 'Sources', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.geo subtitle (Sources tab); monthly search moved to Funnels */
			'helpAudienceSub' => __( 'Who reaches the site and from where. GA4 sessions (90 days) plus Search Console countries and devices.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sources panel: AI-tool referrals empty */
			'aiTrafficEmpty' => __( 'No AI-tool referrals in this window yet. After Refresh, sources like chatgpt.com or perplexity.ai show here when present.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.geo */
			'helpAiTrafficWhatBody' => __( 'Session sources we recognise as AI tools (ChatGPT, Perplexity, Gemini, Claude, Copilot, DeepSeek, Grok, and similar), including GA4 medium ai-assistant.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.geo */
			'helpAiTrafficNotCitationsBody' => __( 'Being cited inside an AI answer is different and is not measured here.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP row key */
			'helpKeyNotCitations' => __( 'Not citations', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help modal primary close */
			'btnGotIt' => __( 'Got it', 'shambix-growth-console' ),
			/* translators: Dashboard UI. ignore-task modal */
			'btnCancel' => __( 'Cancel', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan / recommended / ignore modal primary */
			'btnIgnore' => __( 'Ignore', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan / recommended; also Done filter & done pill */
			'btnDone' => __( 'Done', 'shambix-growth-console' ),
			/* translators: Dashboard UI. undo Done or Ignore */
			'btnUndo' => __( 'Undo', 'shambix-growth-console' ),
			/* translators: Dashboard UI. recommended plan goto Action plan */
			'btnViewArrow' => __( 'View →', 'shambix-growth-console' ),
			/* translators: Dashboard UI. recommended panel header + empty link text */
			'btnOpenActionPlan' => __( 'Open Action plan →', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords + plan export buttons */
			'btnExportCsv' => __( 'Export CSV', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords copy + before/after copybtn */
			'btnCopy' => __( 'Copy', 'shambix-growth-console' ),
			/* translators: Dashboard UI. copybtn success flash */
			'btnCopied' => __( 'Copied', 'shambix-growth-console' ),
			/* translators: Dashboard UI. clipboard failure */
			'btnCopyBlocked' => __( 'Copy blocked', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. keywords Copy success with count */
			'btnCopiedN' => __( 'Copied {n}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. CSV export success flash */
			'btnExportedN' => __( 'Exported {n}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubs weekly chart export */
			'btnExportJpg' => __( 'Export JPG', 'shambix-growth-console' ),
			/* translators: Dashboard UI. JPG export success flash (no count) */
			'btnExported' => __( 'Exported', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubs Export JPG title */
			'btnTitleExportJpgChart' => __( 'Download this chart as a JPEG image', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Action plan print */
			'btnPrintPdf' => __( 'Print / PDF', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords Export CSV title */
			'btnTitleExportCsvRows' => __( 'Download the filtered rows as CSV (separator set in Settings)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan Export CSV title */
			'btnTitleExportCsvTasks' => __( 'Download the filtered tasks as CSV (separator set in Settings)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords Copy title */
			'btnTitleCopyClipboard' => __( 'Copy the filtered rows to the clipboard', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan Print title */
			'btnTitlePrintPdf' => __( 'Print or save as PDF (browser dialog)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. page chip icon title + aria-label */
			'ariaViewPage' => __( 'View page', 'shambix-growth-console' ),
			/* translators: Dashboard UI. page chip icon title + aria-label */
			'ariaEditInWordpress' => __( 'Edit in WordPress', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {plugin}. SEO reminder on Action plan chips. */
			'planSeoReminder' => __( 'Remember to update the title and meta description for this URL in the {plugin} fields too (posts, pages, and terms).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help-i button title */
			'helpBtnTitle' => __( 'How to read this', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help-i aria-label */
			'helpBtnAria' => __( 'How to read this data', 'shambix-growth-console' ),
			/* translators: Dashboard UI. table() empty tbody */
			'emptyNothingMatches' => __( 'Nothing matches these filters.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {lim}, {n}. table footer when truncated */
			'tableShowingOf' => __( 'Showing {lim} of {n} rows.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. table footer when not truncated */
			'tableRowsCount' => __( '{n} rows.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. appended after row count in table() */
			'tableClickToSort' => __( 'Click a column header to sort.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. keyword already-ranking chip */
			'chipYouPos' => __( 'you: pos {n}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. you:pos chip title */
			'chipYouPosTitle' => __( 'You already appear in Google at this position', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages table hobby tag */
			'chipHobby' => __( 'hobby', 'shambix-growth-console' ),
			/* translators: Dashboard UI. sources table spam tag */
			'chipSpam' => __( 'spam', 'shambix-growth-console' ),
			/* translators: Dashboard UI. striking hub cell when no hub; also page type blog */
			'noteBlog' => __( 'blog', 'shambix-growth-console' ),
			/* translators: Dashboard UI. page type / empty hub for category or blog archives */
			'noteArchive' => __( 'archive', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. hub non-brand query impressions cell */
			'imprPrefix' => __( 'impr. {n}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. hub non-brand query position cell */
			'posPrefix' => __( 'pos {n}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tabnote badge */
			'labelAi' => __( 'AI', 'shambix-growth-console' ),
			/* translators: Dashboard UI. host fallback when SGC.host missing */
			'fallbackTheSite' => __( 'the site', 'shambix-growth-console' ),
			/* translators: Dashboard UI. askIgnore modal h3 */
			'modalIgnoreTitle' => __( 'Ignore this task?', 'shambix-growth-console' ),
			/* translators: Dashboard UI. askIgnore note */
			'modalIgnoreBody' => __( 'AI will treat this as won\'t-do and avoid suggesting it again. Reason is optional.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. ignore textarea placeholder */
			'modalIgnorePlaceholder' => __( 'Optional reason (e.g. out of scope, already covered elsewhere)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. askDone modal h3 */
			'modalDoneTitle' => __( 'Mark this task done?', 'shambix-growth-console' ),
			/* translators: Dashboard UI. askDone note */
			'modalDoneBody' => __( 'Optional note for yourself and for the next AI analysis (what you changed, what to watch).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Done note textarea placeholder */
			'modalDonePlaceholder' => __( 'Optional note (e.g. shipped on homepage, waiting on client copy)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Done note label on a task */
			'planDoneNote' => __( 'Note', 'shambix-growth-console' ),
			/* translators: Dashboard UI. donext panel h3 */
			'planRecommendedTitle' => __( 'Recommended Action Plan', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Plan panel title on topic tabs */
			'planForThisTabTitle' => __( 'Next actions for this area', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Link under a plan panel */
			'planMoreOpen' => __( '+{n} more open in the Action plan', 'shambix-growth-console' ),
			/* translators: Dashboard UI. recommended empty when no plan */
			'emptyNoActionPlan' => __( 'No Action plan yet. Regenerate AI advice to get one.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. recommended empty for tab filter; link follows */
			'emptyNoTasksTheme' => __( 'No tasks for this theme yet.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. recommended footer when openCount=0 */
			'planAllDoneFooter' => __( 'All of these are Done. Open the Action plan for the full list, or regenerate AI advice for new work.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. before/after current label */
			'planLabelNow' => __( 'Now', 'shambix-growth-console' ),
			/* translators: Dashboard UI. before/after suggested label */
			'planLabelChangeTo' => __( 'Change to', 'shambix-growth-console' ),
			/* translators: Dashboard UI. new-post/new-landing suggested label */
			'planLabelDraft' => __( 'Draft', 'shambix-growth-console' ),
			/* translators: Dashboard UI. non-new suggested-only label */
			'planLabelSuggested' => __( 'Suggested', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {evidence}. detailHTML evidence line; evidence is dynamic */
			'planWhyPrefix' => __( 'Why: {evidence}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. details.task-more summary; also help tip row key across tabs */
			'planWhatToDoSummary' => __( 'What to do', 'shambix-growth-console' ),
			/* translators: Dashboard UI. overview glance h2 */
			'overviewAtAGlance' => __( 'At a glance', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {from}, {to}, {pFrom}, {pTo}. embedded glance when both ranges present */
			'overviewGlanceEmbeddedRange' => __( 'Last 28 days ({from} → {to}) vs the 28 before ({pFrom} → {pTo}) · Search Console + GA4 · GSC ends ~3 days behind today', 'shambix-growth-console' ),
			/* translators: Dashboard UI. embedded glance without full range dates */
			'overviewGlanceEmbedded' => __( 'Last 28 days vs the 28 before · Search Console + GA4 · GSC ends ~3 days behind today', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {day}. standalone glance note */
			'overviewGlanceStandalone' => __( 'Last 28 days vs the 28 before · Search Console + GA4 (referral spam removed) · data through {day}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. baseline panel h3 */
			'overviewSinceBaseline' => __( 'Since baseline', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {rangeNote}. baseline panel note; rangeNote optional parenthetical */
			'overviewBaselineNote' => __( 'This past 28 days vs the 28 days before install{rangeNote}.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. situation panel h3 */
			'overviewWhereThingsStand' => __( 'Where things stand', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {when}. situation source when AI present; model may append */
			'overviewSitSrcAi' => __( 'AI · {when}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. situation source fallback */
			'overviewSitSrcRules' => __( 'Rule-based checks on this data pull', 'shambix-growth-console' ),
			/* translators: Dashboard UI. cloud gate strong */
			'cloudNotConnectedStrong' => __( 'Growth Cloud not connected.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. cloud gate before Settings link */
			'cloudNotConnectedBody' => __( 'AI profiling and analysis need a site API key.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. cloud gate link */
			'cloudOpenSettings' => __( 'Open Settings', 'shambix-growth-console' ),
			/* translators: Dashboard UI. cloud gate portal link */
			'cloudOpenPortal' => __( 'Open portal', 'shambix-growth-console' ),
			/* translators: Dashboard UI. after Settings/portal links */
			'cloudCreateKeySuffix' => __( 'to create a key and buy credits.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. zero-credits gate strong */
			'cloudNoCreditsStrong' => __( 'No credits left', 'shambix-growth-console' ),
			/* translators: Dashboard UI. zero-credits link */
			'cloudBuyCredits' => __( 'Buy credits in the portal', 'shambix-growth-console' ),
			/* translators: Dashboard UI. after buy-credits link */
			'cloudBeforeAiAgain' => __( 'before running AI again.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. incomplete banner strong */
			'cloudIncompleteStrong' => __( 'AI analysis incomplete.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {parts}. incomplete banner; reason may follow */
			'cloudIncompleteBody' => __( 'Overview advice from this run was kept; missing or unfinished: {parts}.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. incomplete banner end */
			'cloudIncompleteRegenerate' => __( 'Click <b>Regenerate AI advice</b> for a full new analysis (Overview + Action plan); it does not resume the failed run.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. situation footer when hasKey */
			'overviewAutoChecksNote' => __( 'These are automatic checks. Click <b>Regenerate AI advice</b> above for a plain-language read and a concrete, prioritized plan.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. situation footer when no key */
			'overviewAddKeyNote' => __( 'Add a Growth Cloud API key in <b>Settings</b>, then click <b>Regenerate AI advice</b> for a plain-language read and a concrete plan.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. overview chart panel */
			'overviewWeeklyImpressions' => __( 'Weekly impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {host}. impressions chart note */
			'overviewWeeklyImprNote' => __( 'How often Google showed {host}. Numbered markers = site changes (listed below the charts). * = partial week.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. overview chart panel */
			'overviewWeeklyClicks' => __( 'Weekly clicks', 'shambix-growth-console' ),
			/* translators: Dashboard UI. clicks chart note */
			'overviewWeeklyClicksNote' => __( 'Visits from Google search.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. cImpr canvas */
			'ariaWeeklyImprChart' => __( 'Weekly impressions line chart', 'shambix-growth-console' ),
			/* translators: Dashboard UI. cClk canvas */
			'ariaWeeklyClicksChart' => __( 'Weekly clicks line chart', 'shambix-growth-console' ),
			/* translators: Dashboard UI. query mix panel h3 */
			'overviewWhoSearches' => __( 'Who searches you (90 days, impressions)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. mix note non-shop */
			'overviewQueryMixNoteService' => __( 'Query intent mix. Buyer = hire / service / cost / near-me terms.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. mix note Woo catalog */
			'overviewQueryMixNoteCatalog' => __( 'Query intent mix. Buyer = quote / project / inquiry / catalog-download terms.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. mix note shop */
			'overviewQueryMixNoteShop' => __( 'Query intent mix. Buyer = buy / purchase / cart / shipping terms.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. split bar role=img */
			'ariaQueryMix' => __( 'Query mix', 'shambix-growth-console' ),
			/* translators: Dashboard UI. MIX legend + title */
			'mixBuyerIntent' => __( 'Buyer intent', 'shambix-growth-console' ),
			/* translators: Dashboard UI. MIX legend */
			'mixOtherUnclassified' => __( 'Other / unclassified', 'shambix-growth-console' ),
			/* translators: Dashboard UI. MIX legend */
			'mixHobbyistTutorials' => __( 'Hobbyist / tutorials', 'shambix-growth-console' ),
			/* translators: Dashboard UI. MIX legend */
			'mixBrand' => __( 'Brand', 'shambix-growth-console' ),
			/* translators: Dashboard UI. mix legend (N clicks) */
			'legendClicks' => __( 'clicks', 'shambix-growth-console' ),
			/* translators: Dashboard UI. change panel h3 */
			'overviewDidChangeRegister' => __( 'Did the last change register?', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {date}. change panel note non-shop */
			'overviewChangeNoteService' => __( 'Service-page impressions per day, 28 days before vs after {date}.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {date}. change panel note shop */
			'overviewChangeNoteShop' => __( 'Product-page impressions per day, 28 days before vs after {date}.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. change stat-inline */
			'overviewPerDayBefore' => __( 'per day before', 'shambix-growth-console' ),
			/* translators: Dashboard UI. change stat-inline */
			'overviewPerDayAfter' => __( 'per day after', 'shambix-growth-console' ),
			/* translators: Dashboard UI. change stat-inline */
			'overviewDaysOfData' => __( 'days of data', 'shambix-growth-console' ),
			/* translators: Dashboard UI. changelog heading; also plan status pill */
			'overviewShipped' => __( 'Shipped', 'shambix-growth-console' ),
			/* translators: Dashboard UI. after Shipped */
			'overviewShippedFrom' => __( '(from Recommended Action Plan / Action plan Done marks)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Collapsed shipped list */
			'overviewShippedMore' => __( 'Show {n} earlier changes', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. Legend for numbered chart markers */
			'overviewChartMarkersTitle' => __( 'Changes marked on the charts ({n})', 'shambix-growth-console' ),
			/* translators: Dashboard UI. empty changelog */
			'emptyNothingMarkedDone' => __( 'Nothing marked Done yet. Mark tasks on Recommended Action Plan panels or the Action plan tab.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {day}. change panel footer non-shop */
			'overviewCrawlHintService' => __( 'Check Service pages → last crawl to confirm Google recrawled the changed pages. Ranking moves after a structural change usually show in 4–8 weeks, so judge it then, not in the first days. Search Console data lags ~3 days (last day: {day}).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {day}. change panel footer shop */
			'overviewCrawlHintShop' => __( 'Check Product pages → last crawl to confirm Google recrawled the changed pages. Ranking moves after a structural change usually show in 4–8 weeks, so judge it then, not in the first days. Search Console data lags ~3 days (last day: {day}).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. queries h2 */
			'queriesTitle' => __( 'Queries you almost rank for', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {host}. queries lede */
			'queriesLede' => __( 'Buyer-intent searches where {host} already appears between positions 4 and 30. Moving these onto page 1 is faster than chasing new terms: tune the page that already ranks.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. striking panel h3 */
			'queriesStrikingTitle' => __( 'Striking distance · 90 days', 'shambix-growth-console' ),
			/* translators: Dashboard UI. #qS placeholder */
			'filterQueriesPlaceholder' => __( 'Filter queries…', 'shambix-growth-console' ),
			/* translators: Dashboard UI. #qS aria-label */
			'ariaFilterQueries' => __( 'Filter queries', 'shambix-growth-console' ),
			/* translators: Dashboard UI. queries page-type seg */
			'filterAllPages' => __( 'All pages', 'shambix-growth-console' ),
			/* translators: Dashboard UI. queries/pages filter; hub col non-shop */
			'filterService' => __( 'Service', 'shambix-growth-console' ),
			/* translators: Dashboard UI. queries/pages filter; hub col shop */
			'filterProduct' => __( 'Product', 'shambix-growth-console' ),
			/* translators: Dashboard UI. queries/pages filter */
			'filterBlog' => __( 'Blog', 'shambix-growth-console' ),
			/* translators: Dashboard UI. under striking filters */
			'queriesStrikingNote' => __( 'Buyer searches where you already appear in Google at positions 4–30, improve the ranking page to push them onto page 1 (faster than chasing brand-new keywords).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. conversational panel */
			'queriesConversationalTitle' => __( 'Questions typed like a brief (AI-style queries)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. conversational note */
			'queriesConversationalNote' => __( 'Long, problem-shaped searches from Google AI Mode / assistants. Answer them head-on in an FAQ or H2 on the matching hub.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. movers panel */
			'queriesMoversTitle' => __( 'Movers · last 28 vs previous 28 days', 'shambix-growth-console' ),
			/* translators: Dashboard UI. table header / help row key */
			'colQuery' => __( 'Query', 'shambix-growth-console' ),
			/* translators: Dashboard UI. table header / help */
			'colImpr' => __( 'Impr.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. table header / help / hub stat */
			'colClicks' => __( 'Clicks', 'shambix-growth-console' ),
			/* translators: Dashboard UI. table header / help */
			'colPos' => __( 'Pos.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. striking table */
			'colRankingPage' => __( 'Ranking page', 'shambix-growth-console' ),
			/* translators: Dashboard UI. striking / keywords (generic) header */
			'colHub' => __( 'Hub', 'shambix-growth-console' ),
			/* translators: Dashboard UI. conversational + pages table */
			'colPage' => __( 'Page', 'shambix-growth-console' ),
			/* translators: Dashboard UI. lead events table / dated rows */
			'colDate' => __( 'Date', 'shambix-growth-console' ),
			/* translators: Dashboard UI. movers table */
			'colImpr28d' => __( 'Impr. 28d', 'shambix-growth-console' ),
			/* translators: Dashboard UI. movers table */
			'colPrev' => __( 'Prev', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubs lede */
			'hubsLede' => __( 'Each hub for the languages on this site. Index status and last Googlebot crawl come from the URL Inspection API; impressions are 90 days and include the old URLs that now redirect.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubs chart h3 + help title */
			'hubsWeeklyTitle' => __( 'Weekly impressions by hub', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubs chart note */
			'hubsWeeklyNote' => __( 'All hub URLs (language variants + legacy redirects). Brand queries included: see each card for the non-brand share.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubC canvas */
			'ariaHubsChart' => __( 'Stacked weekly impressions by hub', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub card stat label / help key */
			'hubsStatImpr90d' => __( 'impr. 90d', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub card stat / help key */
			'hubsStatNonBrand' => __( 'non-brand', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}, {date}. URL row note when clicks are 0; date or ? */
			'hubsImprCrawl' => __( '{n} impr · crawl {date}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}, {c}, {date}. URL row note when clicks > 0 */
			'hubsImprClicksCrawl' => __( '{n} impr · {c} clicks · crawl {date}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {start}, {end}. Hub weekly chart axis/bar tip (Mon–Sun ISO dates) */
			'weekDateRange' => __( '{start} – {end}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. under hub card */
			'hubsTopQueriesLabel' => __( 'Top non-brand queries (90d)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub card empty */
			'emptyNoNonBrandQueries' => __( 'No non-brand queries yet.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords lede */
			'keywordsLede' => __( 'Search phrases worth chasing for your hubs, ranked by opportunity.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords panel h3 */
			'keywordsListTitle' => __( 'Keyword list', 'shambix-growth-console' ),
			/* translators: Dashboard UI. under Keyword list */
			'keywordsListNote' => __( '<b>you: pos N</b> = already ranking (fastest wins). No tag = not yet on your site.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. #kL */
			'ariaLanguage' => __( 'Language', 'shambix-growth-console' ),
			/* translators: Dashboard UI. lang/rank/pages seg all */
			'filterAll' => __( 'All', 'shambix-growth-console' ),
			/* translators: Dashboard UI. #kR */
			'ariaRankingStatus' => __( 'Ranking status', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. rank filter button */
			'filterAlreadyRanking' => __( 'Already ranking · {n}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. rank filter + help row key */
			'filterNotYetRanking' => __( 'Not yet ranking', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub select non-shop */
			'filterAllServices' => __( 'All services', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub select shop */
			'filterAllProducts' => __( 'All products', 'shambix-growth-console' ),
			/* translators: Dashboard UI. #kH non-shop */
			'ariaServiceHub' => __( 'Service hub', 'shambix-growth-console' ),
			/* translators: Dashboard UI. #kH shop */
			'ariaProductHub' => __( 'Product hub', 'shambix-growth-console' ),
			/* translators: Dashboard UI. #kI select aria-label; also Intent column header / help key */
			'ariaIntent' => __( 'Intent', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent select */
			'filterAllIntents' => __( 'All intents', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent option non-shop */
			'filterTxHire' => __( 'Transactional (hire / agency)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent option catalog */
			'filterTxInquire' => __( 'Transactional (quote / project / inquire)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent option shop */
			'filterTxBuy' => __( 'Transactional (buy / purchase)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent option non-shop */
			'filterCommService' => __( 'Commercial (cost / best / for business)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent option catalog */
			'filterCommCatalog' => __( 'Commercial (quote / best / for project)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent option shop */
			'filterCommShop' => __( 'Commercial (price / best / compare)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent option non-shop */
			'filterProbService' => __( 'Problem (broken / slow / migrate)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent option catalog */
			'filterProbCatalog' => __( 'Problem (broken / stock / lead time)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent option shop */
			'filterProbShop' => __( 'Problem (broken / shipping / return)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent option */
			'filterGeneric' => __( 'Generic', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent option */
			'filterInformational' => __( 'Informational', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Keywords geo checkbox; matches Profiles regex_geo */
			'filterLocalGeo' => __( 'Local / geo only', 'shambix-growth-console' ),
			/* translators: Dashboard UI. #kS */
			'placeholderSearchKeywords' => __( 'Search keywords…', 'shambix-growth-console' ),
			/* translators: Dashboard UI. #kS */
			'ariaSearchKeywords' => __( 'Search keywords', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords table / help */
			'colKeyword' => __( 'Keyword', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords table / help */
			'colLang' => __( 'Lang', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords table / help */
			'colAutocomplete' => __( 'Autocomplete', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords table when trends shown */
			'colTrendIdx' => __( 'Trend idx', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords table / help */
			'colTargetPage' => __( 'Target page', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent pill display value */
			'intentTransactional' => __( 'transactional', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent pill display value */
			'intentCommercial' => __( 'commercial', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent pill display value */
			'intentProblem' => __( 'problem', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent pill display value */
			'intentGeneric' => __( 'generic', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent pill display value */
			'intentInformational' => __( 'informational', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub summary count label non-shop */
			'keywordsSumHireIntent' => __( 'hire-intent', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub summary count label catalog */
			'keywordsSumInquireIntent' => __( 'inquire-intent', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub summary count label shop */
			'keywordsSumBuyIntent' => __( 'buy-intent', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}, {tx}, {intentLabel}. per-hub summary under Keyword opportunities */
			'keywordsSumLine' => __( '{n} keywords · {tx} {intentLabel}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages h2 */
			'pagesTitle' => __( 'Content performance', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages lede start */
			'pagesLedePrefix' => __( 'Every page with search impressions in the last 90 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. optional mid lede */
			'pagesLedeBlogTraffic' => __( 'Editorial / blog traffic is {n} impressions;', 'shambix-growth-console' ),
			/* translators: Dashboard UI. lede end non-shop */
			'pagesLedeRouteService' => __( 'Route attention to the service pages and publish posts that attract buyers, not just tinkerers.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. lede end catalog */
			'pagesLedeRouteCatalog' => __( 'Route attention to the product category pages and publish posts that attract enquiries, not just tinkerers.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. lede end shop */
			'pagesLedeRouteShop' => __( 'Route attention to the product pages and publish posts that attract buyers, not just tinkerers.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. stat-inline */
			'pagesStatBlogImpr' => __( 'blog impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. stat-inline */
			'pagesStatHobbyistShare' => __( 'of it hobbyist topics', 'shambix-growth-console' ),
			/* translators: Dashboard UI. stat-inline non-shop */
			'pagesStatServiceImpr' => __( 'service-page impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. stat-inline shop */
			'pagesStatProductImpr' => __( 'product-page impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. stat-inline */
			'pagesStatSeenByGoogle' => __( 'pages seen by Google', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages table panel h3 */
			'pagesAllTitle' => __( 'All pages · 90 days', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages filter */
			'filterHobbyist' => __( 'Hobbyist', 'shambix-growth-console' ),
			/* translators: Dashboard UI. #pS */
			'placeholderFilterUrls' => __( 'Filter URLs…', 'shambix-growth-console' ),
			/* translators: Dashboard UI. #pS */
			'ariaFilterUrls' => __( 'Filter URLs', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages table / help */
			'colType' => __( 'Type', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages table */
			'colPrev90d' => __( 'Prev 90d', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages table / help */
			'colTopNonBrandQuery' => __( 'Top non-brand query', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages Type chip non-shop */
			'typeService' => __( 'service', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages Type chip shop */
			'typeProduct' => __( 'product', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking lede non-shop */
			'trackingLedeService' => __( 'You can\'t grow what you can\'t count. This tab checks whether GA4 is measuring real visitors and real leads.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking lede catalog */
			'trackingLedeCatalog' => __( 'You can\'t grow what you can\'t count. This tab checks whether GA4 is measuring real visitors and real enquiry / lead events (catalog sites do not need purchase tracking).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking lede shop */
			'trackingLedeShop' => __( 'You can\'t grow what you can\'t count. This tab checks whether GA4 is measuring real visitors and real purchases.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. leads/purchases pill crit */
			'statusNotTracking' => __( 'Not tracking', 'shambix-growth-console' ),
			/* translators: Dashboard UI. empty lead events */
			'trackingEmptyLeads' => __( 'No lead outcome event (names in Settings → GA4 lead events, discovered on Refresh) fired in the last 90 days. Either nobody used the form or tracking is broken: send one test submission and check GA4 Realtime, then treat it as a traffic-quality problem.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. empty purchase events */
			'trackingEmptyPurchases' => __( 'No purchase outcome event (names in Settings → GA4 purchase events, e.g. purchase or add_to_cart) fired in the last 90 days. Either nobody bought or ecommerce tracking is broken: send one test purchase (or add-to-cart) and check GA4 Realtime, then treat it as a traffic-quality problem.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. before joined error list */
			'trackingGa4ErrorsPrefix' => __( 'GA4 errors:', 'shambix-growth-console' ),
			/* translators: Dashboard UI. panel h3 / help key */
			'trackingDeadPathsTitle' => __( 'Dead paths in GA', 'shambix-growth-console' ),
			'trackingDeadPathsLede' => __( 'These URLs got visits in GA4 but are not live WordPress posts (404s, old slugs, or probe hits). Advice will say which deserve a redirect and which to ignore. They stay off the Funnels path charts.', 'shambix-growth-console' ),
			'trackingDeadPathsEmpty' => __( 'No dead GA paths in the latest path data. Run Refresh with GA4 connected if this should update.', 'shambix-growth-console' ),
			'trackingDeadPathsCsv' => __( 'Export dead paths CSV', 'shambix-growth-console' ),
			'helpTrackingDeadPathsBody' => __( 'GA path edges that do not resolve to a live WP post. Ranked by sessions. Use Advice for redirects vs blocking probes; do not send scanner junk to money pages.', 'shambix-growth-console' ),
			'trackingReferralSpamTitle' => __( 'Referral spam', 'shambix-growth-console' ),
			/* translators: Dashboard UI. spam pill when acknowledged */
			'statusHandled' => __( 'Handled', 'shambix-growth-console' ),
			/* translators: Dashboard UI. spam pill when spam rows */
			'statusPolluted' => __( 'Polluted', 'shambix-growth-console' ),
			/* translators: Dashboard UI. spam pill when no spam */
			'statusClean' => __( 'Clean', 'shambix-growth-console' ),
			/* translators: Dashboard UI. spam panel when acknowledged */
			'trackingSpamHandledBody' => __( 'You already marked the referral-spam Action plan item Done or Ignored. Historical GA rows can still exist (they cannot be deleted), but Growth Console hides them from these numbers and from AI advice. Future hits should stay out if the unwanted-referrals filter is in place.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {spam}, {tot}, {domains}. spam panel when polluted */
			'trackingSpamPollutedBody' => __( '{spam} of {tot} sessions (90d) came from {domains}: almost certainly bot traffic. It inflates "Referral" and hides the real trend. Add it to GA4\'s unwanted referrals. Mark that Action plan task Done when the filter is set (old sessions will remain in GA; we will stop flagging them).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. spam panel clean */
			'trackingNoSpam' => __( 'No dominant spam referrer.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. channels panel */
			'trackingChannelsTitle' => __( 'Channels · 90 days', 'shambix-growth-console' ),
			/* translators: Dashboard UI. sources panel */
			'trackingTopSourcesTitle' => __( 'Top sources · 90 days', 'shambix-growth-console' ),
			/* translators: Dashboard UI. countries panel */
			'trackingWhereSearchers' => __( 'Where searchers are · 90 days', 'shambix-growth-console' ),
			/* translators: Dashboard UI. events panel */
			'trackingGa4EventsTitle' => __( 'Events · 90 days', 'shambix-growth-console' ),
			/* translators: Dashboard UI. channels table */
			'colChannel' => __( 'Channel', 'shambix-growth-console' ),
			/* translators: Dashboard UI. channels/sources tables */
			'colSessions' => __( 'Sessions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. channels table */
			'colOfWhichSpam' => __( 'of which spam', 'shambix-growth-console' ),
			/* translators: Dashboard UI. channels/sources */
			'colEngaged' => __( 'Engaged', 'shambix-growth-console' ),
			/* translators: Dashboard UI. channels + GA events */
			'colKeyEvents' => __( 'Key events', 'shambix-growth-console' ),
			/* translators: Dashboard UI. sources table */
			'colSource' => __( 'Source', 'shambix-growth-console' ),
			/* translators: Dashboard UI. GSC countries */
			'colCountry' => __( 'Country', 'shambix-growth-console' ),
			/* translators: Dashboard UI. GA events */
			'colEvent' => __( 'Event', 'shambix-growth-console' ),
			/* translators: Dashboard UI. GA events */
			'colCount' => __( 'Count', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan lede start */
			'planLedeGrouped' => __( 'Grouped by priority (Do this first → Nice to have). Filter by status or category.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {when}. when DATA.ai */
			'planLedeUpdatedAi' => __( 'Updated by AI on {when}; your Done and Ignore marks are kept across regenerations.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. when no DATA.ai */
			'planLedeRegenerate' => __( 'Regenerate the AI advice to have it rewritten from fresh data.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. strong when ai.incomplete */
			'planLedeIncomplete' => __( 'This analysis is incomplete', 'shambix-growth-console' ),
			/* translators: Dashboard UI. when incomplete_parts includes plan */
			'planLedeIncompletePlan' => __( '(Action plan not refreshed this run)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. after incomplete */
			'planLedeIncompleteRegen' => __( 'Regenerate AI advice runs a full new analysis (not a resume).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {where}. {where} = on the site | in this browser only */
			'planLedeMarkDone' => __( 'Mark <b>Done</b> as you ship (here or on Recommended Action Plan panels); Overview → <b>Shipped</b> updates automatically. Use <b>Ignore</b> for won\'t-do (optional reason; saved {where}).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan lede where clause WP */
			'planSavedOnSite' => __( 'on the site', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan lede where clause standalone */
			'planSavedInBrowser' => __( 'in this browser only', 'shambix-growth-console' ),
			/* translators: Dashboard UI. IMPACT_SECTIONS Critical title */
			'planImpactDoThisFirst' => __( 'Do this first', 'shambix-growth-console' ),
			/* translators: Dashboard UI. IMPACT_SECTIONS High title */
			'planImpactHighValue' => __( 'High value', 'shambix-growth-console' ),
			/* translators: Dashboard UI. IMPACT_SECTIONS Medium title */
			'planImpactWorthDoing' => __( 'Worth doing', 'shambix-growth-console' ),
			/* translators: Dashboard UI. IMPACT_SECTIONS Low title */
			'planImpactNiceToHave' => __( 'Nice to have', 'shambix-growth-console' ),
			/* translators: Dashboard UI. AREA_ENUM */
			'areaOffSite' => __( 'Off-site', 'shambix-growth-console' ),
			/* translators: Dashboard UI. AREA_ENUM */
			'areaLocal' => __( 'Local', 'shambix-growth-console' ),
			/* translators: Dashboard UI. AREA_ENUM / chip fallback */
			'areaOther' => __( 'Other', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan category seg */
			'ariaFilterByCategory' => __( 'Filter by category', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan category all */
			'filterAllCategories' => __( 'All categories', 'shambix-growth-console' ),
			/* translators: Dashboard UI. ignored task pill */
			'statusWontDo' => __( 'Won\'t do', 'shambix-growth-console' ),
			/* translators: Dashboard UI. partial status pill */
			'statusInProgress' => __( 'In progress', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {reason}. under ignored task */
			'planIgnoredReason' => __( 'Ignored: {reason}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan empty sections prefix when followed by colon clause */
			'emptyNothingHere' => __( 'Nothing here', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan empty when filters leave no rows (period form) */
			'emptyNothingHereFull' => __( 'Nothing here.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. appended to Nothing here when view=todo and all areas */
			'emptyEveryDoneOrIgnored' => __( ': every task is done or ignored.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}, {total}. progress panel h3 */
			'planProgressTitle' => __( '{n} of {total} done', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {n}. progress note after % */
			'planIgnoredCount' => __( '{n} ignored', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan status seg */
			'ariaFilterTasks' => __( 'Filter tasks', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan status filter */
			'filterToDo' => __( 'To do', 'shambix-growth-console' ),
			/* translators: Dashboard UI. plan status filter */
			'filterIgnored' => __( 'Ignored', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {label}, {n}. status/category button pattern */
			'filterStatusWithCount' => __( '{label} · {n}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords_do help row key (without count) */
			'helpAlreadyRanking' => __( 'Already ranking', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeySources' => __( 'Sources', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyVolumes' => __( 'Volumes', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyScore' => __( 'Score', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key when DataForSEO configured */
			'helpKeyTrends' => __( 'Trends', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyFilters' => __( 'Filters', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeySync' => __( 'Sync', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyWhatThisTableIs' => __( 'What this table is', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyWhyItMatters' => __( 'Why it matters', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyWhatItShows' => __( 'What it shows', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyHowToUseIt' => __( 'How to use it', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyBrandIncluded' => __( 'Brand included', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeySorting' => __( 'Sorting', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyHobbyTag' => __( 'Hobby tag', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyIndexPill' => __( 'Index pill', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help title + row key */
			'helpKeyTopNonBrandQueries' => __( 'Top non-brand queries', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyRankingPageHub' => __( 'Ranking page / Hub', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyImprPrev90d' => __( 'Impr. / Prev 90d', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyClicksPos' => __( 'Clicks / Pos.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyImprPos' => __( 'Impr. / Pos.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyEmptyList' => __( 'Empty list', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyCrawlDate' => __( 'Crawl date', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyNonBrandPct' => __( 'non-brand %', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyChannelsSources' => __( 'Channels / Sources', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key */
			'helpKeyWhereSearchersAre' => __( 'Where searchers are', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key non-shop */
			'helpKeyLeadEvents' => __( 'Lead events', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help row key shop */
			'helpKeyPurchaseEvents' => __( 'Purchase events', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords title */
			'helpKeywordsTitle' => __( 'Where these keywords come from', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords sub */
			'helpKeywordsSub' => __( 'A short list of search phrases scored for your site.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords Sources */
			'helpKeywordsSourcesBody' => __( 'Google + Bing autocomplete, expanded with your buyer modifiers, then matched to your Search Console positions.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords Trends when configured */
			'helpKeywordsTrendsBody' => __( 'Google Trends 12-month interest via your DataForSEO account in Settings (rising terms score a bit higher).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords Volumes */
			'helpKeywordsVolumesBody' => __( 'Autocomplete is not exact search volume. Check the best terms in Google Keyword Planner before writing a big page.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords Score */
			'helpKeywordsScoreBody' => __( 'Opportunity (0–100) blends demand signals, buying intent, and fit with your hubs. Work top-down.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_table title */
			'helpKeywordsTableTitle' => __( 'How to read the keyword table', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_table sub */
			'helpKeywordsTableSub' => __( 'Filter first, then act on the top rows.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_table Keyword */
			'helpKeywordsKeywordBody' => __( 'The phrase people search. <b>you: pos N</b> = you already appear in Google at position N (fastest wins: improve that page). No tag = not yet ranking, needs new or expanded content.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_table Opportunity */
			'helpKeywordsOppBody' => __( '0–100 score. Higher = more worth chasing for this site.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_table Lang */
			'helpKeywordsLangBody' => __( 'Language of the search (IT or EN). Match the page language.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_table Hub/Service/Product */
			'helpKeywordsHubBody' => __( 'Which hub / money page the term belongs to.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_table Intent */
			'helpKeywordsIntentBody' => __( '<b>Transactional</b> = ready to buy or hire. <b>Commercial</b> = comparing or pricing. <b>Problem</b> = something is broken. <b>Informational / Generic</b> = early research.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_table Autocomplete */
			'helpKeywordsAutocompleteBody' => __( 'How strongly Google/Bing suggested the phrase (demand proxy, not volume).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Trend idx when trends_configured */
			'helpKeywordsTrendIdxBodyLive' => __( 'Google Trends interest via DataForSEO (▲ rising / ▼ falling). Rising + high intent = prioritise.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {settingsLink}, {helpLink}. Trend idx when show_trends but not configured; {settingsLink}/{helpLink} may be */
			'helpKeywordsTrendIdxBodyStatic' => __( 'Trend interest when present in the keyword data (▲ rising / ▼ falling). Setup: {settingsLink} · {helpLink}.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Dashboard help link label */
			'linkSettingsGoogleTrends' => __( 'Settings → Google Trends & SERP', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Dashboard help link label */
			'linkHelpGoogleTrends' => __( 'Help → Google Trends & SERP', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_table Target page */
			'helpKeywordsTargetPageBody' => __( 'Where this keyword should live. Empty or missing page = new-content task.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_do title */
			'helpKeywordsDoTitle' => __( 'Recommended Action Plan (keywords)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_do sub */
			'helpKeywordsDoSub' => __( 'Action plan tasks tied to this tab. Done and Ignore stay in sync everywhere.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords_do Already ranking */
			'helpKeywordsDoAlreadyBody' => __( 'For <b>you: pos N</b> terms, prefer an H2, FAQ, or body copy edit on that page (retitle only if the title is clearly wrong). Do not create a duplicate page.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords_do Not yet ranking */
			'helpKeywordsDoNotYetBody' => __( 'Create or expand the target page (or a post) around the highest-opportunity buyer terms.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords_do Filters */
			'helpKeywordsDoFiltersBody' => __( 'Start with <b>Transactional</b> or <b>Already ranking</b>. Export CSV if you hand the list to a writer.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords_do Sync */
			'helpKeywordsDoSyncBody' => __( 'Mark Done or Ignore on this panel or the Action plan tab. Overview → Shipped updates from the same marks.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_hub title */
			'helpKeywordsHubSumTitle' => __( 'Hub keyword card', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_hub sub */
			'helpKeywordsHubSumSub' => __( 'A quick snapshot for this money hub from the keyword list (respects the filters below).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_hub row key */
			'helpKeyKeywordCount' => __( 'Keyword count', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_hub Keyword count */
			'helpKeywordsHubSumCountBody' => __( 'How many phrases in the current list belong to this hub.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {intentLabel}. HELP.keywords_hub hire/buy-intent count */
			'helpKeywordsHubSumIntentBody' => __( 'How many of those are <b>{intentLabel}</b> (transactional: ready to hire or buy). Those are usually the best ones to chase first.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_hub row key */
			'helpKeyTopPhrases' => __( 'Top 3 phrases', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_hub Top 3 */
			'helpKeywordsHubSumTopBody' => __( 'The three highest-scoring phrases for this hub right now (after filters).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_hub row key */
			'helpKeyLangScore' => __( 'Language + score', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.keywords_hub Language + score */
			'helpKeywordsHubSumScoreBody' => __( 'Language of the phrase, then <b>opportunity</b> (0–100). Higher means more worth chasing on this site (demand + buying intent + fit with the hub).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.queries title */
			'helpQueriesTitle' => __( 'Queries you almost rank for, how to use this', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.queries sub */
			'helpQueriesSub' => __( 'Real Google searches where you sit in positions 4–30. Nudging these onto page 1 is the cheapest traffic you can buy.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.queries Query */
			'helpQueriesQueryBody' => __( 'The exact phrase someone searched on Google.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.queries Impr. */
			'helpQueriesImprBody' => __( 'How many times you appeared in results for it (90 days). Higher = more latent traffic waiting.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.queries Clicks */
			'helpQueriesClicksBody' => __( 'How many actually clicked through. Low clicks with high impressions = your title/description isn\'t compelling.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.queries Pos. */
			'helpQueriesPosBody' => __( 'Your average ranking. <b>4–10</b> = one good edit from page-1 gains; <b>11–20</b> = needs a stronger section or link.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.queries Ranking page */
			'helpQueriesRankingPageBody' => __( 'The page Google currently shows for this query, the one to improve (don\'t build a new page).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.queries What to do */
			'helpQueriesWhatToDoBody' => __( 'Pick high-impression rows at positions 5–15, open the ranking page, and add the query to an H2, an FAQ answer, or body copy (retitle only if the title is clearly wrong). Add one internal link from a related post.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking title */
			'helpStrikingTitle' => __( 'Striking distance, how to read this table', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking sub */
			'helpStrikingSub' => __( '“Striking distance” means you’re already visible for a search, just not on page 1 yet. These are usually faster wins than inventing brand-new keywords.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking What this table is */
			'helpStrikingWhatTableBody' => __( 'Buyer-intent Google searches (90 days) where your site already ranks between <b>positions 4 and 30</b>. You’re close enough that improving the ranking page can move you onto page 1 and unlock clicks you’re already almost getting.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking Why it matters */
			'helpStrikingWhyBody' => __( 'New keywords need new content and months of wait. Striking-distance terms already have a page Google trusts, one H2, FAQ, body edit or internal link often beats writing a new post from scratch (reserve title edits for clear mismatches).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking Query non-shop */
			'helpStrikingQueryService' => __( 'The exact words people typed. Prefer rows with clear hire/buy language (agency, freelance, cost, near me) over pure how-to hobby terms.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking Query catalog */
			'helpStrikingQueryCatalog' => __( 'The exact words people typed. Prefer rows with clear inquiry / project / quote language over pure how-to hobby terms.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking Query shop */
			'helpStrikingQueryShop' => __( 'The exact words people typed. Prefer rows with clear buy/purchase language (buy, price, shipping, in stock) over pure how-to hobby terms.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking Impr. */
			'helpStrikingImprBody' => __( 'How often you showed in results (green/red arrows compare to the previous 90 days). High impressions + mid ranking = traffic waiting if you climb a few spots.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking Clicks */
			'helpStrikingClicksBody' => __( 'Visits you already got. Few clicks with lots of impressions often means the title/snippet isn’t persuasive yet.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking Pos. */
			'helpStrikingPosBody' => __( '<b>4–10</b> = near page 1 (highest priority). <b>11–20</b> = page 2 (needs a stronger section or link). <b>21–30</b> = longer shot but still warmer than starting from zero.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking Ranking page/Hub non-shop */
			'helpStrikingPageHubService' => __( 'The URL Google currently shows, edit <b>that</b> page, don’t create a duplicate. Hub names the service area when it maps to one.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking Ranking page/Hub shop */
			'helpStrikingPageHubShop' => __( 'The URL Google currently shows, edit <b>that</b> page, don’t create a duplicate. Hub names the product or category area when it maps to one.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking Filters */
			'helpStrikingFiltersBody' => __( 'Use the money-page filter (Service or Product by site kind) to focus hubs, <b>Blog</b> for posts. Search the box to find a phrase you’re working on.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.striking What to do */
			'helpStrikingWhatToDoBody' => __( '1) Sort by impressions. 2) Open the ranking page for a pos 5–15 row. 3) Put the query (or a close variant) in an H2, FAQ, or body copy (retitle only if the title is clearly wrong). 4) Add one internal link from a related post. Then use <b>Recommended Action Plan</b> above and the Action plan tab for the strongest pages.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages title */
			'helpPagesTitle' => __( 'Content performance, how to use this', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages sub */
			'helpPagesSub' => __( 'Every page Google showed in the last 90 days, split by whether it attracts buyers or hobbyists.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages Page */
			'helpPagesPageBody' => __( 'The URL. A <b>hobby</b> tag means it pulls tutorial/enthusiast readers, not buyers.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {service}, {blog}. HELP.pages Type non-shop; {service}/{blog} = live filter labels */
			'helpPagesTypeService' => __( '<b>{service}</b> = a money page; <b>{blog}</b> = a post. The goal is to route blog attention to service pages.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {product}, {blog}. HELP.pages Type shop; {product}/{blog} = live filter labels */
			'helpPagesTypeShop' => __( '<b>{product}</b> = a money page; <b>{blog}</b> = a post. The goal is to route blog attention to product pages.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages Impr./Prev non-shop */
			'helpPagesImprPrevService' => __( 'Times shown now vs the previous 90 days, the trend. A big drop on a service page is worth investigating.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages Impr./Prev shop */
			'helpPagesImprPrevShop' => __( 'Times shown now vs the previous 90 days, the trend. A big drop on a product page is worth investigating.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages Clicks/Pos. */
			'helpPagesClicksPosBody' => __( 'Visits from search and average ranking for the page\'s top query. Arrows compare clicks and position to the previous 90 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages Top non-brand query */
			'helpPagesTopQueryBody' => __( 'The strongest search (excluding your brand name) that this page ranks for, what Google thinks the page is about.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages What to do non-shop */
			'helpPagesWhatToDoService' => __( 'On high-traffic blog posts, add a clear call-to-action and an internal link to the matching service page. Strengthen service pages that rank only for your brand name.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages What to do catalog */
			'helpPagesWhatToDoCatalog' => __( 'On high-traffic blog posts, add a clear inquiry CTA and an internal link to the matching product category page. Strengthen category pages that rank only for your brand name.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages What to do shop */
			'helpPagesWhatToDoShop' => __( 'On high-traffic blog posts, add a clear call-to-action and an internal link to the matching product category page. Strengthen product pages that rank only for your brand name.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages_table title */
			'helpPagesTableTitle' => __( 'All pages table', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.pages_table sub */
			'helpPagesTableSub' => __( 'Filter and sort the full 90-day page list.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {filters}. pages_table Filters; {filters} = live translated All / Service|Product / Blog /  */
			'helpPagesTableFiltersBody' => __( '<b>{filters}</b> narrow the rows. Use the search box for a URL fragment.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages_table Sorting */
			'helpPagesTableSortingBody' => __( 'Click a column header to sort (impressions by default). High-impression blog posts are the best places to add CTAs toward money pages.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages_table Hobby tag non-shop */
			'helpPagesHobbyTagService' => __( 'Tutorial / enthusiast topics: useful traffic, usually weak for leads unless you route readers to a service page.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages_table Hobby tag catalog */
			'helpPagesHobbyTagCatalog' => __( 'Tutorial / enthusiast topics: useful traffic, usually weak for enquiries unless you route readers to a product category page.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages_table Hobby tag shop */
			'helpPagesHobbyTagShop' => __( 'Tutorial / enthusiast topics: useful traffic, usually weak for purchases unless you route readers to a product or category page.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.hubs title non-shop */
			'helpHubsTitleService' => __( 'Service pages, how to use this', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.hubs title shop */
			'helpHubsTitleShop' => __( 'Product pages, how to use this', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.hubs sub non-shop (runtime override) */
			'helpHubsSubService' => __( 'Each service hub (languages in use), its index status, and how much of its traffic is real demand vs your brand name.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.hubs sub shop */
			'helpHubsSubShop' => __( 'Each product / category hub (languages in use), its index status, and how much traffic is real demand vs your brand name.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. initial HELP.hubs sub before override */
			'helpHubsSubInitial' => __( 'Each service hub (for the languages in use), its index status, and how much of its traffic is real demand vs your brand name.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.hubs impr. 90d */
			'helpHubsImpr90dBody' => __( 'Total times the hub\'s URLs appeared in Google (includes old URLs that now redirect).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.hubs non-brand */
			'helpHubsNonBrandBody' => __( 'Share of impressions from searches that are NOT your brand name. <b>Low non-brand = the page only shows to people already looking for you</b>, it needs demand-led titles and content.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.hubs Index pill */
			'helpHubsIndexPillBody' => __( 'Whether Google has the page indexed (green) or has a problem (red). A red pill on a money page is urgent.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.hubs Top non-brand queries */
			'helpHubsTopQueriesBody' => __( 'The real-demand searches this hub ranks for (across its URLs). Expand the matching pages around these phrases.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.hubs What to do non-shop */
			'helpHubsWhatToDoService' => __( 'Fix any red index pills first. Then raise the non-brand share by adding sections that answer the demand keywords for that service.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.hubs What to do shop */
			'helpHubsWhatToDoShop' => __( 'Fix any red index pills first. Then raise the non-brand share by strengthening product or category pages around demand keywords.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. initial HELP.hubs_chart sub */
			'helpHubsChartSubInitial' => __( 'Stacked search impressions for each money hub over recent weeks.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. runtime hubs_chart non-shop */
			'helpHubsChartSubService' => __( 'Stacked search impressions for each service hub over recent weeks.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. runtime hubs_chart shop */
			'helpHubsChartSubShop' => __( 'Stacked search impressions for each product / category hub over recent weeks.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. initial hubs_chart What it shows */
			'helpHubsChartWhatShowsInitial' => __( 'How often Google showed each hub\'s pages (all languages in use, plus legacy redirects), week by week.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. runtime hubs_chart What it shows */
			'helpHubsChartWhatShowsRuntime' => __( 'How often Google showed each hub\'s pages (all language + legacy redirects), week by week.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubs_chart Brand included */
			'helpHubsChartBrandBody' => __( 'This chart includes brand searches. Use the <b>non-brand %</b> on each card to see real demand.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. initial hubs_chart How to use it */
			'helpHubsChartHowInitial' => __( 'A rising stack means more visibility for that offer. A flat or falling hub with healthy site traffic may need stronger titles, content, or internal links.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. runtime hubs_chart How to use it */
			'helpHubsChartHowRuntime' => __( 'A rising stack means more visibility for that offer. A flat or falling hub while site traffic holds may need stronger titles, content, or internal links.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. initial HELP.hub_card title */
			'helpHubCardTitle' => __( 'Hub card', 'shambix-growth-console' ),
			/* translators: Dashboard UI. runtime hub_card non-shop */
			'helpHubCardTitleService' => __( 'Service hub card', 'shambix-growth-console' ),
			/* translators: Dashboard UI. runtime hub_card shop */
			'helpHubCardTitleShop' => __( 'Product hub card', 'shambix-growth-console' ),
			/* translators: Dashboard UI. initial hub_card sub */
			'helpHubCardSubInitial' => __( 'One money page group: languages, crawl health, and demand quality.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. runtime hub_card sub */
			'helpHubCardSubRuntime' => __( 'One money-page group: languages, crawl health, and demand quality.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub_card impr. 90d */
			'helpHubCardImprBody' => __( 'Search appearances for this hub\'s URLs over 90 days (legacy redirects counted too).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub_card clicks */
			'helpHubCardClicksBody' => __( 'Visits from Google to those URLs in the same window.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub_card non-brand % */
			'helpHubCardNonBrandPctBody' => __( 'Share of impressions from non-brand queries. Under ~30% usually means Google mostly shows this page to people who already know you.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub_card Index pill */
			'helpHubCardPillsBody' => __( 'Green = indexed. Red = coverage problem (hover for detail). Fix red money URLs first.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. initial hub_card Crawl date */
			'helpHubCardCrawlInitial' => __( 'Last time Googlebot crawled that URL (from URL Inspection). Stale crawls after a big edit are worth a check.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. runtime hub_card Crawl date */
			'helpHubCardCrawlRuntime' => __( 'Last time Googlebot crawled that URL (from URL Inspection). After a big edit, a stale crawl date is a nudge to request indexing.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.hub_queries sub */
			'helpHubQueriesSub' => __( 'Real-demand searches this hub already ranks for (brand name excluded).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. initial hub_queries Query */
			'helpHubQueriesQueryService' => __( 'What people typed (not your brand). Across this hub\'s URLs; the path under each query is the page that earned those impressions. Use the phrases in H2s, FAQs, and body copy on that page.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. runtime hub_queries Query non-shop */
			'helpHubQueriesQueryServicePage' => __( 'What people typed (not your brand). Across this hub\'s URLs; the path under each query is the service page that earned those impressions. Use the phrases in H2s, FAQs, and body copy on that page.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. runtime hub_queries Query shop */
			'helpHubQueriesQueryProductPage' => __( 'What people typed (not your brand). Across this hub\'s URLs; the path under each query is the product or category page that earned those impressions. Use the phrases in H2s, FAQs, and body copy on that page.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub_queries Impr./Pos. */
			'helpHubQueriesImprPosBody' => __( 'How often you appeared and your average position for that query. Arrows compare to the previous 90 days on the same page.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub_queries Empty list */
			'helpHubQueriesEmptyBody' => __( 'No non-brand queries yet: people who find these pages mostly search your brand name (or close variants). To attract new buyers, add clear service/product sections and FAQs that match hire/buy searches, and link to this hub from related blog posts.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub_queries Empty list services */
			'helpHubQueriesEmptyService' => __( 'No non-brand queries yet: people who find these pages mostly search your brand name (or close variants). To attract new buyers, add clear service sections and FAQs that match hire searches, and link to this hub from related blog posts.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub_queries Empty list catalog */
			'helpHubQueriesEmptyCatalog' => __( 'No non-brand queries yet: people who find these pages mostly search your brand name (or close variants). To attract new enquiries, add clear category sections and FAQs that match quote / project searches, and link to this hub from related blog posts.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub_queries Empty list shop */
			'helpHubQueriesEmptyShop' => __( 'No non-brand queries yet: people who find these pages mostly search your brand name (or close variants). To attract new buyers, add clear product sections and FAQs that match buy searches, and link to this hub from related blog posts.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.tracking title */
			'helpTrackingTitle' => __( 'Tracking health, how to use this', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking help sub non-shop */
			'helpTrackingSubService' => __( 'Whether your analytics is actually measuring visitors and leads. If this is broken, every other number is unreliable.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking help sub catalog */
			'helpTrackingSubCatalog' => __( 'Whether your analytics is actually measuring visitors and enquiry / lead events. Purchase tracking is optional on catalog sites.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking help sub shop */
			'helpTrackingSubShop' => __( 'Whether your analytics is actually measuring visitors and purchases. If this is broken, every other number is unreliable.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking Lead events */
			'helpTrackingLeadEventsBody' => __( 'Whether your Settings GA4 lead (or purchase) outcome events are firing with page and date detail. <b>Not tracking = you can\'t see which marketing brings enquiries.</b> Fix first.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking Lead events services/catalog */
			'helpTrackingLeadEventsBodyLeadsOnly' => __( 'Whether your Settings GA4 lead outcome events are firing with page and date detail. <b>Not tracking = you can\'t see which marketing brings enquiries.</b> Fix first.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking Purchase events */
			'helpTrackingPurchaseEventsBody' => __( 'Whether purchase / add_to_cart events are being recorded in GA4. <b>Not tracking = you can\'t see which traffic brings sales.</b> Fix first.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking Referral spam */
			'helpTrackingSpamBody' => __( 'Bot traffic faking visits from junk domains. It inflates sessions and hides your real trend, add the listed domains to GA4\'s unwanted-referrals list.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking Channels/Sources */
			'helpTrackingChannelsBody' => __( 'Where visits come from (search, direct, referral…). Use it to see which channels actually engage.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking Where searchers are */
			'helpTrackingWhereBody' => __( 'Countries seeing you in Google, sanity-check you\'re visible in your target market. Arrows compare to the previous 90 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking What to do non-shop */
			'helpTrackingWhatToDoService' => __( 'Send one test enquiry and confirm it shows in GA4 Realtime. Filter out any spam domains. Only then trust the traffic numbers.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking What to do catalog */
			'helpTrackingWhatToDoCatalog' => __( 'Send one test enquiry and confirm it shows in GA4 Realtime. Missing purchases are expected on a catalog site. Filter out any spam domains. Only then trust the traffic numbers.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking What to do shop */
			'helpTrackingWhatToDoShop' => __( 'Send one test purchase (or add-to-cart) and confirm it shows in GA4 Realtime. Filter out any spam domains. Only then trust the traffic numbers.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_clicks title */
			'helpKpiClicksTitle' => __( 'Organic clicks', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_clicks sub */
			'helpKpiClicksSub' => __( 'Visits from Google Search in the last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_clicks What it shows */
			'helpKpiClicksShows' => __( 'How many people clicked your site in Google results this period, vs the 28 days before.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_clicks Why it matters */
			'helpKpiClicksWhy' => __( 'This is real search traffic. Rising clicks with flat impressions usually means better titles or rankings.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_impr title */
			'helpKpiImprTitle' => __( 'Impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_impr sub */
			'helpKpiImprSub' => __( 'How often Google showed your site in search results (last 28 days).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_impr What it shows */
			'helpKpiImprShows' => __( 'Times your pages appeared in Google, whether anyone clicked or not, vs the prior 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_impr Why it matters */
			'helpKpiImprWhy' => __( 'Impressions rising but clicks flat often means more visibility with weak titles or snippets.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_buyer + kpi_buyer_shop title */
			'helpKpiBuyerTitle' => __( 'Buyer-intent impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_buyer sub */
			'helpKpiBuyerSubService' => __( 'Search appearances for queries that sound like hire / cost / near-me intent.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_buyer_catalog sub */
			'helpKpiBuyerSubCatalog' => __( 'Search appearances for queries that sound like quote / project / inquiry intent.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_buyer_shop sub */
			'helpKpiBuyerSubShop' => __( 'Search appearances for queries that sound like buy / purchase / cart / shipping intent.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_buyer / shop What it shows */
			'helpKpiBuyerShows' => __( 'Impressions from buyer-style searches (matched by your profile), last 28 days vs prior.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_buyer Why */
			'helpKpiBuyerWhyService' => __( 'These searches are closer to enquiries than hobby or brand-only traffic. Grow this share over time.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_buyer_catalog Why */
			'helpKpiBuyerWhyCatalog' => __( 'These searches are closer to project enquiries than hobby or brand-only traffic. Grow this share over time.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_buyer_shop Why */
			'helpKpiBuyerWhyShop' => __( 'These searches are closer to purchases than hobby or brand-only traffic. Grow this share over time.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_svc title */
			'helpKpiSvcTitle' => __( 'Service page impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_svc sub */
			'helpKpiSvcSub' => __( 'Search appearances on your money pages (service hubs), not the homepage.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_svc What it shows */
			'helpKpiSvcShows' => __( 'Impressions on non-home hub URLs (language sides in the profile, plus legacy redirects), last 28 days vs prior.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_svc Why */
			'helpKpiSvcWhy' => __( 'Homepage visibility is not the same as service demand. This tracks whether Google is showing your offer pages.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_svc_shop title */
			'helpKpiSvcShopTitle' => __( 'Product page impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_svc_shop sub */
			'helpKpiSvcShopSub' => __( 'Search appearances on your product / category hubs, not the homepage.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_svc_shop What it shows */
			'helpKpiSvcShopShows' => __( 'Impressions on non-home hub URLs (product or category pages, plus legacy redirects), last 28 days vs prior.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_svc_shop Why */
			'helpKpiSvcShopWhy' => __( 'Homepage traffic is not shop demand. This tracks whether Google is showing the pages that sell.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_svc_catalog Why */
			'helpKpiSvcCatalogWhy' => __( 'Homepage traffic is not catalog demand. This tracks whether Google is showing the category pages that drive enquiries.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_leads title */
			'helpKpiLeadsTitle' => __( 'Tracked leads', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_leads sub */
			'helpKpiLeadsSub' => __( 'Enquiries GA4 recorded as lead events in the last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_leads What it shows */
			'helpKpiLeadsShows' => __( 'Counts exact GA4 lead outcome events from Settings (discovered on Refresh), vs the prior 28 days. Blank means tracking is missing.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_leads Why */
			'helpKpiLeadsWhy' => __( 'Traffic without leads is vanity. If this is zero, send a test enquiry and check Tracking health first.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_leads_shop title */
			'helpKpiLeadsShopTitle' => __( 'Purchases', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_leads_shop sub */
			'helpKpiLeadsShopSub' => __( 'GA4 purchase and add_to_cart events in the last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_leads_shop What it shows */
			'helpKpiLeadsShopShows' => __( 'Counts exact GA4 purchase outcome events from Settings (e.g. purchase, add_to_cart), vs the prior 28 days. Blank means ecommerce tracking is missing.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_leads_shop Why */
			'helpKpiLeadsShopWhy' => __( 'Search traffic only matters if it converts. If this is zero, fire a test purchase (or add-to-cart) and confirm it in GA4.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_sessions title */
			'helpKpiSessionsTitle' => __( 'Search visits', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_sessions sub */
			'helpKpiSessionsSub' => __( 'GA4 sessions from organic search in the last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_sessions What it shows */
			'helpKpiSessionsShows' => __( 'People who arrived from Google (organic), vs the prior 28 days. Differs from Organic clicks when Search Console and Analytics disagree or sessions bounce differently.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_sessions Why */
			'helpKpiSessionsWhy' => __( 'Clicks are Search Console; visits are Analytics. A big gap can mean tracking issues or people leaving before a full session.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub mini-funnel title (sessions + outcomes only) */
			'funnelHubTitle' => __( 'From search (28 days)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub funnel step */
			'funnelStepSessions' => __( 'Search visits', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub mini-funnel outcomes (page-attributed, services) */
			'funnelStepContactsOnPage' => __( 'Contacts on page', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub mini-funnel outcomes (page-attributed, shop) */
			'funnelStepPurchasesOnPage' => __( 'Purchases on page', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Overview shipped chip when Done impact is too_early */
			'doneImpactTooEarly' => __( 'Too early to judge (wait for the next Refresh).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Overview shipped chip when Done impact improved */
			'doneImpactImproved' => __( 'Improved', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Overview shipped chip when Done impact worse */
			'doneImpactWorse' => __( 'Worse', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Overview shipped chip when Done impact flat */
			'doneImpactFlat' => __( 'Flat', 'shambix-growth-console' ),
			/* translators: Dashboard UI. sitemaps table */
			'colErrors' => __( 'Errors', 'shambix-growth-console' ),
			/* translators: Dashboard UI. sitemaps table */
			'colWarnings' => __( 'Warnings', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub funnel note when outcomes=0 (services) */
			'funnelNoContacts' => __( 'Search visits arrived, but no tracked contacts on these pages yet.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub funnel note when outcomes=0 (shop) */
			'funnelNoPurchases' => __( 'Search visits arrived, but no tracked purchases on these pages yet.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. movers segment */
			'moversSegGainers' => __( 'Gainers', 'shambix-growth-console' ),
			/* translators: Dashboard UI. movers segment */
			'moversSegLosers' => __( 'Losers', 'shambix-growth-console' ),
			/* translators: Dashboard UI. movers segment */
			'moversSegNew' => __( 'New', 'shambix-growth-console' ),
			/* translators: Dashboard UI. movers segment */
			'moversSegLost' => __( 'Lost', 'shambix-growth-console' ),
			/* translators: Dashboard UI. replaces gainers-only movers note */
			'queriesMoversNoteFull' => __( 'Queries gaining or losing clicks vs the previous 28 days, plus new and lost queries.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. CTR gaps panel */
			'ctrGapsTitle' => __( 'Ranking well, clicked rarely', 'shambix-growth-console' ),
			/* translators: Dashboard UI. CTR gaps lede */
			'ctrGapsNote' => __( 'Queries in the top 10 with a much lower click rate than similar positions on this site.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Overview/Tracking devices */
			'devicesTitle' => __( 'Devices', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Tracking sitemaps panel */
			'sitemapsTitle' => __( 'Sitemaps', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Tracking tab */
			'trackingChecklistTitle' => __( 'Tracking checklist', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.tracking_checklist sub */
			'helpTrackingChecklistSub' => __( 'Quick health checks from Search Console and GA4. Fix the warnings so Refresh and outcomes stay trustworthy.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP row when fix string missing */
			'helpTrackingChecklistFallback' => __( 'Open Tracking health and follow the note next to this check.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks code */
			'check_landing_truncated_title' => __( 'Landing report hit the row limit', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix */
			'check_landing_truncated_fix' => __( 'Organic landing pages were capped. Top pages are still useful; deep URLs may be missing until the next Refresh.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks code */
			'check_click_session_ratio_title' => __( 'Search clicks and site visits disagree', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix */
			'check_click_session_ratio_fix' => __( 'Compare Search Console clicks with GA4 organic sessions. Fix tracking, filters, or property mismatch if the gap stays large.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks code */
			'check_click_session_ok_title' => __( 'Search clicks and site visits line up', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix */
			'check_click_session_ok_fix' => __( 'Organic clicks and sessions are in a healthy range.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks code */
			'check_not_set_landing_title' => __( 'Many landings show as (not set)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix */
			'check_not_set_landing_fix' => __( 'Check tag placement and consent so landing pages are recorded. High (not set) hides which pages start visits.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks code */
			'check_direct_heavy_title' => __( 'Direct traffic looks unusually high', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix */
			'check_direct_heavy_fix' => __( 'Confirm campaign and referral tagging. Over-labelled Direct often means UTM or referrer data is missing.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks code */
			'check_zero_outcomes_title' => __( 'No lead or purchase events yet', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix */
			'check_zero_outcomes_fix' => __( 'Confirm outcome event names in Settings and that forms or checkout fire those events in GA4.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks zero outcomes services */
			'check_zero_outcomes_title_service' => __( 'No lead events yet', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix services */
			'check_zero_outcomes_fix_service' => __( 'Confirm lead event names in Settings and that forms fire those events in GA4.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks zero outcomes catalog */
			'check_zero_outcomes_title_catalog' => __( 'No enquiry / lead events yet', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix catalog */
			'check_zero_outcomes_fix_catalog' => __( 'Confirm lead event names in Settings and that inquiry forms fire those events in GA4. Missing purchase events are expected on a catalog site.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks zero outcomes shop */
			'check_zero_outcomes_title_shop' => __( 'No purchase events yet', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix shop */
			'check_zero_outcomes_fix_shop' => __( 'Confirm purchase event names in Settings and that checkout (or add_to_cart) fires those events in GA4.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks code */
			'check_outcomes_ok_title' => __( 'Outcome events are firing', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix */
			'check_outcomes_ok_fix' => __( 'Tracked lead or purchase events are present for this window.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks code */
			'check_referral_spam_title' => __( 'Referral spam hosts detected', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix */
			'check_referral_spam_fix' => __( 'Review the spam list below. Mark the Action plan spam task Done or Ignored after you filter those hosts in GA4.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Content tab */
			'decayingTitle' => __( 'Decaying pages', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Content cannibalisation */
			'cannibalTitle' => __( 'Pages competing with each other', 'shambix-growth-console' ),
			/* translators: Dashboard UI. CTR gaps column */
			'colMissedClicks' => __( 'Missed clicks', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Content filter */
			'filterDecaying' => __( 'Decaying', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Content filter */
			'filterRising' => __( 'Rising', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Overview peer card */
			'peersTitle' => __( 'Sites like yours', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Overview peer lede */
			'peersLede' => __( 'Owner-confirmed peers for context. No ranks.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. SERP panel under striking */
			'serpTitle' => __( 'Who Google showed', 'shambix-growth-console' ),
			/* translators: Dashboard UI. SERP lede */
			'serpLede' => __( 'Other domains Google showed for a few of your close searches (DataForSEO).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. SERP column */
			'serpYourPos' => __( 'Your position', 'shambix-growth-console' ),
			/* translators: Dashboard UI. SERP column */
			'serpOtherDomains' => __( 'Other domains', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help */
			'helpPeersTitle' => __( 'Sites like yours', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help */
			'helpPeersBody' => __( 'A short list you confirmed in Profiles. Used as Advice context only. Empty is fine when nothing fits.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help */
			'helpSerpTitle' => __( 'Who Google showed', 'shambix-growth-console' ),
			/* translators: Dashboard UI. help */
			'helpSerpBody' => __( 'Live SERP domains for a few of this site\'s searches when DataForSEO is configured. Refreshed about weekly. Not a competitor score.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Tracking monthly GSC table */
			'monthlyTitle' => __( 'Monthly search', 'shambix-growth-console' ),
			/* translators: Dashboard UI. monthly panel lede */
			'monthlyLede' => __( 'Impressions and clicks by calendar month (Search Console).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. monthly table */
			'colMonth' => __( 'Month', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI title, blog / editorial */
			'helpKpiBuyerContentTitle' => __( 'Discovery impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI help sub, content */
			'helpKpiBuyerSubContent' => __( 'Search impressions from non-brand queries that fit your topics', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI help body, content */
			'helpKpiBuyerContentShows' => __( 'How often your site appeared in Google for queries that are not your brand name and fit your editorial topics, over the last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI help why, content */
			'helpKpiBuyerWhyContent' => __( 'These are people finding your topics without searching for your name. Growing this is how a blog earns reach.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI title, blog / editorial */
			'helpKpiSvcContentTitle' => __( 'Topic page impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI help sub, content */
			'helpKpiSvcContentSub' => __( 'Impressions on your topic pages and the posts filed under them', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI help body, content */
			'helpKpiSvcContentShows' => __( 'How often your topic archives and the posts filed under them appeared in Google over the last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI help why, content */
			'helpKpiSvcContentWhy' => __( 'Topics are the unit of reach you can show to publishers and sponsors. A drop means a topic is losing visibility.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI title, blog / editorial */
			'helpKpiLeadsContentTitle' => __( 'Signups & goals', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI help sub, content */
			'helpKpiLeadsContentSub' => __( 'Newsletter signups and other goal events', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI help body, content */
			'helpKpiLeadsContentShows' => __( 'Goal events GA4 recorded in the last 28 days (event names are set in Settings).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. KPI help why, content */
			'helpKpiLeadsContentWhy' => __( 'A sign of audience loyalty. Zero is fine if you do not track signups yet.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tab label, blog / editorial */
			'tabTopics' => __( 'Topics', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent mix legend, content */
			'mixDiscoveryContent' => __( 'On-topic discovery', 'shambix-growth-console' ),
			/* translators: Dashboard UI. intent mix legend, content */
			'mixOffTopicContent' => __( 'Off-topic', 'shambix-growth-console' ),
			/* translators: Dashboard UI. mix note, content */
			'overviewQueryMixNoteContent' => __( 'Query mix. Discovery = non-brand queries that fit your topics. Off-topic = queries outside your editorial focus.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubs help title, content */
			'helpHubsTitleContent' => __( 'Topics', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubs help sub, content */
			'helpHubsSubContent' => __( 'Each topic is a category or tag archive plus the posts filed under it, with its reach in Google week by week.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubs lede, content */
			'hubsLedeContent' => __( 'Your topics: how much reach each one earns in Google, week by week, and which queries drive it.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub queries help, content */
			'helpHubQueriesQueryContent' => __( 'The words people typed before landing on this topic\'s archive or one of its posts.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub queries empty help, content */
			'helpHubQueriesEmptyContent' => __( 'Topics need category or tag archives as hubs, with posts filed under them. If a topic shows no queries, run AI Recheck and then Refresh.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub funnel outcome label, content */
			'funnelStepGoalsOnPage' => __( 'Goals on these pages', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages filter, content */
			'filterServiceContent' => __( 'Topic pages', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages type label, content */
			'typeServiceContent' => __( 'Topic page', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages stat, content */
			'pagesStatServiceImprContent' => __( 'topic page impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages filter, content */
			'filterBlogContent' => __( 'Other content', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages filter, content */
			'filterHobbyistContent' => __( 'Off-topic', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages chip, content */
			'chipHobbyContent' => __( 'off-topic', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages stat, content */
			'pagesStatBlogImprContent' => __( 'Other content impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages stat, content */
			'pagesStatHobbyistShareContent' => __( 'off-topic share', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {service}, {blog}. pages type help, content */
			'helpPagesTypeServiceContent' => __( '<b>{service}</b> = a topic archive or a post filed under a topic; <b>{blog}</b> = everything else (unfiled posts, archives, other pages).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages what to do, content */
			'helpPagesWhatToDoServiceContent' => __( 'Use Decaying and Rising to spot posts losing or gaining reach, fix posts that compete for the same query, and deepen posts that rank in positions 4 to 30.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages off-topic tag help, content */
			'helpPagesHobbyTagServiceContent' => __( 'Off-topic marks pages and queries outside your editorial focus. They bring visits that rarely turn into loyal readers.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages lede, content */
			'pagesLedeRouteServiceContent' => __( 'Open Decaying for posts losing reach, Rising for posts gaining it, and the Cannibalisation panel where two posts compete for one query.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. striking help, content */
			'helpStrikingQueryServiceContent' => __( 'The exact words people typed. Prefer on-topic queries where a stronger post could move you from page 2 to page 1.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. funnels lede, content */
			'funnelsLedeServiceContent' => __( 'Organic search toward visits on your posts (and goals if you track them), monthly Search Console trend, plus on-site page journeys from all channels.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. funnels help body, content */
			'helpFunnelsWhatBodyServiceContent' => __( 'Stage chart: Search Console impressions/clicks, then GA4 Organic Search visits and organic goals (Overview Tracked leads counts all channels). Monthly search is Search Console. Path panels are on-site journeys from all channels.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. funnel step label, content */
			'funnelStepOutcomesContent' => __( 'Organic goals', 'shambix-growth-console' ),
			/* translators: Dashboard UI. funnel empty note, content */
			'funnelNoContactsSiteContent' => __( 'Organic search visits arrived, but no organic goal events are tracked yet. Add newsletter or lead event names in Settings if you want them here.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking help sub, content */
			'helpTrackingSubServiceContent' => __( 'Whether your analytics is measuring real visitors and, if you track them, signups. If this is broken, every other number is unreliable.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking what to do, content */
			'helpTrackingWhatToDoServiceContent' => __( 'Fix anything marked red first. Having no goal events is fine if you do not track signups; add the event names in Settings when you do.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking lede, content */
			'trackingLedeServiceContent' => __( 'You can\'t grow what you can\'t count. This tab checks whether GA4 is measuring real visitors and, if you track them, signups and other goals.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking check title, content */
			'check_zero_outcomes_title_serviceContent' => __( 'No goal events yet', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking check fix, content */
			'check_zero_outcomes_fix_serviceContent' => __( 'If you track newsletter signups or leads, add the event names in Settings. Otherwise you can ignore this.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords intent filter, content */
			'filterTxHireContent' => __( 'Transactional (buy / sign up)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords intent filter, content */
			'filterCommServiceContent' => __( 'Commercial (best / compare / review)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords intent filter, content */
			'filterProbServiceContent' => __( 'Problem (fix / error / how to solve)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. keywords hub summary, content */
			'keywordsSumHireIntentContent' => __( 'transactional intent', 'shambix-growth-console' ),
			/* translators: Dashboard UI. topics tab reach summary title */
			'reachSummaryTitle' => __( 'Reach summary', 'shambix-growth-console' ),
			/* translators: Dashboard UI. topics tab reach summary note */
			'reachSummaryNote' => __( 'Organic Google reach by topic: Search Console impressions and clicks over 90 days, GA4 search visits and goals over the last 28 days with change vs the prior 28. Export or print it to share with publishers or sponsors.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. topics tab reach summary truncation hint */
			'reachTruncatedNote' => __( 'Some topics have more posts, or Search Console returned more rows, than the report can hold, so the lowest-traffic posts are left out and totals may be slightly low.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. table column */
			'colTopic' => __( 'Topic', 'shambix-growth-console' ),
			/* translators: Dashboard UI. reach summary table column */
			'reachColImpr' => __( 'Impr. (90d)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. reach summary table column */
			'reachColClicks' => __( 'Clicks (90d)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. reach summary table column */
			'reachColSessions' => __( 'Sessions (28d)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. reach summary table column */
			'reachColGoals' => __( 'Goals (28d)', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {date}. overview change note, content */
			'overviewChangeNoteServiceContent' => __( 'Topic-page impressions per day, 28 days before vs after {date}.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {day}. overview crawl hint, content */
			'overviewCrawlHintServiceContent' => __( 'Check Topics → last crawl to confirm Google recrawled the changed pages. Ranking moves after a structural change usually show in 4 to 8 weeks, so judge it then, not in the first days. Search Console data lags ~3 days (last day: {day}).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hub card help title, content */
			'helpHubCardTitleServiceContent' => __( 'Topic card', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubs chart help sub, content */
			'helpHubsChartSubServiceContent' => __( 'Stacked search impressions for each topic over recent weeks.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. hubs what to do, content */
			'helpHubsWhatToDoServiceContent' => __( 'Fix any red index pills first. Then raise the non-brand share by deepening posts that answer the demand keywords for that topic.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. pages impr prev help, content */
			'helpPagesImprPrevServiceContent' => __( 'Times shown now vs the previous 90 days, the trend. A big drop on a topic page or post is worth investigating.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. striking page/hub help, content */
			'helpStrikingPageHubServiceContent' => __( 'The URL Google currently shows, edit <b>that</b> page, don’t create a duplicate. Hub names the topic when it maps to one.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. aria label, content */
			'ariaServiceHubContent' => __( 'Topic hub', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepClicksBody' => __( 'Clicks from those Google results to your site. Paired with impressions for click-through rate.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepClicksSub' => __( 'Search Console, last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepClicksTitle' => __( 'Clicks', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepImpressionsBody' => __( 'How often your pages appeared in Google results, whether anyone clicked or not.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepImpressionsSub' => __( 'Search Console, last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepImpressionsTitle' => __( 'Impressions', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepOutcomesBody' => __( 'Organic search visits that ended in a tracked contact or enquiry. Overview Tracked leads counts all channels (Direct, Referral, etc.); this column is organic-only.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepOutcomesBodyContent' => __( 'Organic search visits that ended in a tracked goal such as a signup. Overview Tracked leads counts all channels; this column is organic-only.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepOutcomesBodyShop' => __( 'Organic search visits that ended in a tracked purchase. Overview Tracked purchases counts all channels; this column is organic-only.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepOutcomesSub' => __( 'GA4 Organic Search lead / enquiry events from Settings, last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepOutcomesSubContent' => __( 'GA4 Organic Search goal events from Settings, last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepOutcomesSubShop' => __( 'GA4 Organic Search purchase events from Settings, last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepOutcomesTitle' => __( 'Organic outcomes', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepOutcomesTitleContent' => __( 'Organic goals', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepOutcomesTitleShop' => __( 'Organic purchases', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepSessionsBody' => __( 'Google search visits Analytics recorded. Often lower than Search Console clicks (consent, blockers, tagging).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepSessionsSub' => __( 'GA4 organic search sessions, last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'helpFunnelStepSessionsTitle' => __( 'Search visits', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Panel source badge / synced from PHP */
			'planSaving' => __( 'Saving…', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Purchase-site Sales tab label */
			'tabSales' => __( 'Sales', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales tab lede */
			'salesLede' => __( 'Store sales from WooCommerce for the last 28 days, with a light GA4 revenue check.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales tab gate empty */
			'salesEmptyNotPurchase' => __( 'Sales is only available on active selling shops (not catalog mode).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales empty before first Refresh */
			'salesEmptyRefresh' => __( 'No sales data yet. Run Refresh after WooCommerce is active on a selling shop.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales empty_import / error */
			'salesEmptyImport' => __( 'WooCommerce Analytics has little or no sales history. Import historical orders in WooCommerce, then Refresh.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales KPI panel */
			'salesOverviewTitle' => __( 'Last 28 days', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales KPI */
			'salesNetRevenue' => __( 'Net revenue', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales KPI / country table */
			'salesOrders' => __( 'Orders', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales KPI */
			'salesAov' => __( 'Avg order value', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales spark aria-label */
			'salesRevenueTrend' => __( 'Daily net revenue trend', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales panel */
			'salesTopProducts' => __( 'Top products', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales panel */
			'salesLowProducts' => __( 'Low sellers', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales panel */
			'salesTopCategories' => __( 'Top categories', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales countries panel + HELP */
			'salesCountriesTitle' => __( 'Shipping countries', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales countries sub / HELP */
			'salesCountriesSub' => __( 'Where orders shipped (WooCommerce), not where searchers are.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales table */
			'colProduct' => __( 'Product', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales table */
			'colCategory' => __( 'Category', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales table */
			'colQty' => __( 'Qty', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales table */
			'colNet' => __( 'Net', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_revenue + kpiLabel */
			'helpKpiRevenueTitle' => __( 'Revenue', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_revenue sub */
			'helpKpiRevenueSub' => __( 'Store net revenue (Woo) or GA4 purchase revenue, last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_revenue What it shows */
			'helpKpiRevenueShows' => __( 'Prefers WooCommerce net sales when available; otherwise GA4 purchase revenue for the same window.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_revenue Why */
			'helpKpiRevenueWhy' => __( 'Search and traffic only matter if they turn into money. Compare with the prior 28 days after each Refresh.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.kpi_aov + kpiLabel */
			'helpKpiAovTitle' => __( 'Avg order value', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_aov sub */
			'helpKpiAovSub' => __( 'Net revenue divided by orders in the last 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_aov What it shows */
			'helpKpiAovShows' => __( 'Average WooCommerce order value (net / orders) vs the prior 28 days.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. kpi_aov Why */
			'helpKpiAovWhy' => __( 'Rising visits with a falling average order value can mean discounting or a mix shift toward cheaper products.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.sales title */
			'helpSalesTitle' => __( 'Sales', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.sales sub */
			'helpSalesSub' => __( 'WooCommerce store sales for selling shops, refreshed with your dashboard data.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.sales What it shows */
			'helpSalesShows' => __( 'Net revenue, orders, average order value, top and low products, categories, and shipping countries from WooCommerce (plus a light GA4 revenue check).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.sales / sales_countries row key */
			'helpSalesShipping' => __( 'Shipping vs search', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.sales shipping body */
			'helpSalesShippingBody' => __( 'Countries here are order shipping destinations from WooCommerce. Sources → countries still show where Google searchers are (Search Console).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. HELP.sales what to do */
			'helpSalesWhatToDo' => __( 'Use top and low sellers with Sources and Funnels to decide what to promote, fix, or retire. Ask AI on this tab for merchandising ideas grounded in your data.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks code */
			'check_woo_ga4_orders_mismatch_title' => __( 'Woo orders and GA4 purchases disagree', 'shambix-growth-console' ),
			/* translators: Dashboard UI. tracking_checks fix */
			'check_woo_ga4_orders_mismatch_fix' => __( 'Last-28 WooCommerce order count and GA4 purchase events differ by about 25% or more. Confirm checkout fires the purchase event names in Settings, and that refunded or excluded test orders are not skewing one side.', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales Ask suggestion panel */
			'salesAskTitle' => __( 'Ask about sales', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales Ask panel note */
			'salesAskLede' => __( 'Opens Ask AI with a grounded question from your store data (uses credits).', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {cat}. Sales Ask button; {cat} = category or hub name */
			'salesAskCatLabel' => __( 'Boost {cat}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {cat}. Sales Ask prefill; {cat} */
			'salesAskCatQ' => __( 'Looking at Sales and Product pages for “{cat}”, what should I promote or fix first to grow purchases?', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {country}. Sales Ask button; {country} = ISO shipping code */
			'salesAskCountryLabel' => __( 'Ship to {country}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {country}. Sales Ask prefill; Woo shipping destination */
			'salesAskCountryQ' => __( 'Orders ship to {country}. What trust, shipping, or merchandising changes would help grow sales there without inventing new markets?', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {country}. Sales Ask button when only GSC searcher countries exist */
			'salesAskSearchCountryLabel' => __( 'Searchers in {country}', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Placeholders: {country}. Sales Ask prefill; Search Console country, not order shipping */
			'salesAskSearchCountryQ' => __( 'Searchers in {country} (Search Console, not order shipping). What merchandising or trust changes would help convert that demand without inventing new markets?', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales Ask button */
			'salesAskCompetitorLabel' => __( 'Competitor check', 'shambix-growth-console' ),
			/* translators: Dashboard UI. Sales Ask prefill; honest no-web caveat */
			'salesAskCompetitorQ' => __( 'Based only on my digest and live pages (you cannot browse the web), what merchandising gaps vs typical shops in my categories should I watch?', 'shambix-growth-console' ),
		);
	}
}
