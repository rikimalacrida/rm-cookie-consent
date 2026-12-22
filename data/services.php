<?php
/**
 * Catalog of known services. Patterns are PCRE bodies without delimiters,
 * matched case-insensitively. Order matters: the first matching entry wins,
 * so google_ads precedes ga4 (a gtag snippet with an AW- or DC- id is advertising; any
 * other gtag.js tag id, such as G- or the GT- ids Site Kit uses, counts as statistics).
 *
 * @package RM\CookieConsent
 */

defined( 'ABSPATH' ) || exit;

$rm_cc_google_privacy = 'https://policies.google.com/privacy';

return array(
	'google_ads'   => array(
		'name'        => 'Google Ads',
		'provider'    => 'Google Ireland Ltd',
		'category'    => 'marketing',
		'privacy_url' => $rm_cc_google_privacy,
		'match'       => array(
			'script_src' => array( 'googletagmanager\.com/gtag/js\?(?:[^"\'\s]*&)?id=(?:AW|DC)-', 'googleadservices\.com/pagead/conversion', 'doubleclick\.net/' ),
			'inline'     => array( 'gtag\(\s*[\'"]config[\'"]\s*,\s*[\'"](?:AW|DC)-', 'googletagmanager\.com/gtag/js\?[^\'"]*id=(?:AW|DC)-' ),
			'iframe_src' => array( '[/.]doubleclick\.net/' ),
			'img_src'    => array( 'googleadservices\.com/pagead/conversion', '[/.]doubleclick\.net/' ),
		),
		'cookies'     => array(
			array( '_gcl_au', __( '3 months', 'rm-cookie-consent' ), __( 'Measures ad conversions.', 'rm-cookie-consent' ) ),
			array( 'IDE', __( '13 months', 'rm-cookie-consent' ), __( 'Shows and measures personalised ads (doubleclick.net).', 'rm-cookie-consent' ) ),
		),
	),
	'ga4'          => array(
		'name'        => 'Google Analytics 4',
		'provider'    => 'Google Ireland Ltd',
		'category'    => 'statistics',
		'privacy_url' => $rm_cc_google_privacy,
		'match'       => array(
			'script_src' => array( 'googletagmanager\.com/gtag/js', 'google-analytics\.com/(?:analytics|ga)\.js' ),
			'inline'     => array( 'gtag\(\s*[\'"]config[\'"]', 'googletagmanager\.com/gtag/js', 'google-analytics\.com/(?:analytics|ga)\.js' ),
		),
		'cookies'     => array(
			array( '_ga', __( '2 years', 'rm-cookie-consent' ), __( 'Distinguishes visitors for statistics.', 'rm-cookie-consent' ) ),
			array( '_ga_*', __( '2 years', 'rm-cookie-consent' ), __( 'Keeps the state of the statistics session.', 'rm-cookie-consent' ) ),
		),
	),
	'gtm'          => array(
		'name'        => 'Google Tag Manager',
		'provider'    => 'Google Ireland Ltd',
		'category'    => 'statistics',
		'privacy_url' => $rm_cc_google_privacy,
		'match'       => array(
			'script_src' => array( 'googletagmanager\.com/gtm\.js' ),
			'inline'     => array( 'googletagmanager\.com/gtm\.js' ),
			'iframe_src' => array( 'googletagmanager\.com/ns\.html' ),
		),
		'cookies'     => array(
			array( '_dc_gtm_*', __( '1 minute', 'rm-cookie-consent' ), __( 'Limits the rate of requests from tags.', 'rm-cookie-consent' ) ),
		),
	),
	'meta_pixel'   => array(
		'name'        => 'Meta Pixel',
		'provider'    => 'Meta Platforms Ireland Ltd',
		'category'    => 'marketing',
		'privacy_url' => 'https://www.facebook.com/privacy/policy/',
		'match'       => array(
			'script_src' => array( 'connect\.facebook\.net/[^/]+/fbevents\.js' ),
			'inline'     => array( 'fbq\(\s*[\'"]init[\'"]', 'connect\.facebook\.net/[^\'"]*fbevents\.js' ),
			'img_src'    => array( 'facebook\.com/tr[/?]' ),
		),
		'cookies'     => array(
			array( '_fbp', __( '3 months', 'rm-cookie-consent' ), __( 'Identifies the browser to show and measure ads.', 'rm-cookie-consent' ) ),
			array( 'fr', __( '3 months', 'rm-cookie-consent' ), __( 'Shows and measures ads (facebook.com).', 'rm-cookie-consent' ) ),
		),
	),
	'clarity'      => array(
		'name'        => 'Microsoft Clarity',
		'provider'    => 'Microsoft Ireland Operations Ltd',
		'category'    => 'statistics',
		'privacy_url' => 'https://privacy.microsoft.com/privacystatement',
		'match'       => array(
			'script_src' => array( '[/.]clarity\.ms/tag/' ),
			'inline'     => array( '[/.]clarity\.ms/tag/' ),
		),
		'cookies'     => array(
			array( '_clck', __( '1 year', 'rm-cookie-consent' ), __( 'Keeps the visitor identifier for session recordings.', 'rm-cookie-consent' ) ),
			array( '_clsk', __( '1 day', 'rm-cookie-consent' ), __( 'Groups page views into one session recording.', 'rm-cookie-consent' ) ),
		),
	),
	'hotjar'       => array(
		'name'        => 'Hotjar',
		'provider'    => 'Hotjar Ltd',
		'category'    => 'statistics',
		'privacy_url' => 'https://www.hotjar.com/legal/policies/privacy/',
		'match'       => array(
			'script_src' => array( 'static\.hotjar\.com/' ),
			'inline'     => array( 'static\.hotjar\.com/', '_hjSettings' ),
		),
		'cookies'     => array(
			array( '_hjSessionUser_*', __( '1 year', 'rm-cookie-consent' ), __( 'Identifies the visitor across sessions.', 'rm-cookie-consent' ) ),
			array( '_hjSession_*', __( '30 minutes', 'rm-cookie-consent' ), __( 'Keeps data of the current session.', 'rm-cookie-consent' ) ),
		),
	),
	'linkedin'     => array(
		'name'        => 'LinkedIn Insight Tag',
		'provider'    => 'LinkedIn Ireland Unlimited Company',
		'category'    => 'marketing',
		'privacy_url' => 'https://www.linkedin.com/legal/privacy-policy',
		'match'       => array(
			'script_src' => array( 'snap\.licdn\.com/li\.lms-analytics/' ),
			'inline'     => array( '_linkedin_partner_id', 'snap\.licdn\.com/li\.lms-analytics/' ),
			'img_src'    => array( 'px\.ads\.linkedin\.com/collect' ),
		),
		'cookies'     => array(
			array( 'li_fat_id', __( '30 days', 'rm-cookie-consent' ), __( 'Measures conversions from LinkedIn ads.', 'rm-cookie-consent' ) ),
			array( 'bcookie', __( '1 year', 'rm-cookie-consent' ), __( 'Identifies the browser (linkedin.com).', 'rm-cookie-consent' ) ),
		),
	),
	'tiktok'       => array(
		'name'        => 'TikTok Pixel',
		'provider'    => 'TikTok Technology Ltd',
		'category'    => 'marketing',
		'privacy_url' => 'https://www.tiktok.com/legal/page/eea/privacy-policy/en',
		'match'       => array(
			'script_src' => array( 'analytics\.tiktok\.com/' ),
			'inline'     => array( 'analytics\.tiktok\.com/', 'TiktokAnalyticsObject' ),
			'img_src'    => array( 'analytics\.tiktok\.com/' ),
		),
		'cookies'     => array(
			array( '_ttp', __( '13 months', 'rm-cookie-consent' ), __( 'Measures and improves TikTok ads.', 'rm-cookie-consent' ) ),
		),
	),
	'google_fonts' => array(
		'name'        => 'Google Fonts',
		'provider'    => 'Google Ireland Ltd',
		'category'    => 'preferences',
		'privacy_url' => $rm_cc_google_privacy,
		'note'        => __( 'No cookies, but each visit sends the visitor\'s IP address to Google. Better: load the fonts from your own site (Elementor: Settings › Performance › Load Google Fonts locally).', 'rm-cookie-consent' ),
		'table_note'  => __( 'Loads the fonts from Google servers: no cookies, but the visitor\'s IP address reaches Google.', 'rm-cookie-consent' ),
		'match'       => array(
			'link_href'  => array( '//fonts\.(?:googleapis|gstatic)\.com(?:[/?#:]|$)' ),
			'style'      => array( '//fonts\.(?:googleapis|gstatic)\.com/' ),
			'script_src' => array( 'ajax\.googleapis\.com/ajax/libs/webfont/', '//fonts\.googleapis\.com/' ),
		),
	),
	'elementor'    => array(
		'name'        => 'Elementor',
		'provider'    => '',
		'category'    => 'necessary',
		'privacy_url' => '',
		'auto'        => true,
		'match'       => array(),
		'cookies'     => array(
			array( 'elementor', __( 'Until deleted (browser storage)', 'rm-cookie-consent' ), __( 'Remembers which popups were shown and how often (local and session storage, not a cookie).', 'rm-cookie-consent' ) ),
		),
	),
	'youtube'      => array(
		'name'        => 'YouTube',
		'provider'    => 'Google Ireland Ltd',
		'category'    => 'marketing',
		'privacy_url' => $rm_cc_google_privacy,
		'match'       => array(
			'iframe_src' => array( '//(?:www\.)?youtube(?:-nocookie)?\.com/(?:embed|v)/', '//youtu\.be/' ),
			'script_src' => array( 'youtube\.com/(?:iframe|player)_api' ),
		),
		'cookies'     => array(
			array( 'YSC', __( 'Session', 'rm-cookie-consent' ), __( 'Counts video views.', 'rm-cookie-consent' ) ),
			array( 'VISITOR_INFO1_LIVE', __( '6 months', 'rm-cookie-consent' ), __( 'Estimates bandwidth and personalises recommendations.', 'rm-cookie-consent' ) ),
		),
	),
	'vimeo'        => array(
		'name'        => 'Vimeo',
		'provider'    => 'Vimeo.com Inc.',
		'category'    => 'statistics',
		'privacy_url' => 'https://vimeo.com/privacy',
		'match'       => array(
			'iframe_src' => array( '//player\.vimeo\.com/video/' ),
			'script_src' => array( 'player\.vimeo\.com/api/player\.js' ),
		),
		'cookies'     => array(
			array( 'vuid', __( '2 years', 'rm-cookie-consent' ), __( 'Collects statistics on video views.', 'rm-cookie-consent' ) ),
		),
	),
	'google_maps'  => array(
		'name'        => 'Google Maps',
		'provider'    => 'Google Ireland Ltd',
		'category'    => 'preferences',
		'privacy_url' => $rm_cc_google_privacy,
		'match'       => array(
			'iframe_src' => array( '//(?:www\.)?google\.[a-z.]{2,6}/maps/embed', '//maps\.google\.[a-z.]{2,6}/maps\?[^"\']*output=embed', '//(?:www\.)?google\.[a-z.]{2,6}/maps\?[^"\']*output=embed' ),
			'script_src' => array( 'maps\.googleapis\.com/maps/api/js' ),
		),
		'cookies'     => array(
			array( 'NID', __( '6 months', 'rm-cookie-consent' ), __( 'Remembers map preferences (google.com).', 'rm-cookie-consent' ) ),
		),
	),
	'recaptcha'    => array(
		'name'        => 'Google reCAPTCHA',
		'provider'    => 'Google Ireland Ltd',
		'category'    => 'necessary',
		'privacy_url' => $rm_cc_google_privacy,
		'note'        => __( 'Protects forms from spam. Treated as necessary: check this with whoever handles the legal side of the site.', 'rm-cookie-consent' ),
		'match'       => array(
			'script_src' => array( '(?:google\.com|gstatic\.com|recaptcha\.net)/recaptcha/' ),
			'iframe_src' => array( '(?:google\.com|recaptcha\.net)/recaptcha/' ),
		),
		'cookies'     => array(
			array( '_GRECAPTCHA', __( '6 months', 'rm-cookie-consent' ), __( 'Distinguishes people from bots.', 'rm-cookie-consent' ) ),
		),
	),
	'mailchimp'    => array(
		'name'        => 'Mailchimp',
		'provider'    => 'The Rocket Science Group LLC',
		'category'    => 'marketing',
		'privacy_url' => 'https://www.intuit.com/privacy/statement/',
		'match'       => array(
			'script_src' => array( 'chimpstatic\.com/mcjs-connected/', '[/.]list-manage\.com/' ),
			'iframe_src' => array( '[/.]list-manage\.com/' ),
		),
		'cookies'     => array(
			array( '_mcid', __( '1 year', 'rm-cookie-consent' ), __( 'Recognises the visitor in Mailchimp forms.', 'rm-cookie-consent' ) ),
		),
	),
);
