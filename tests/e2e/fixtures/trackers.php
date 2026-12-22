<?php
/**
 * Plugin Name: RM e2e trackers
 * Description: Test-only mu-plugin. Adds trackers the way real sites do (theme/plugin code, an HTML widget, an embed).
 *
 * @package RM\CookieConsent\Tests
 */

add_action(
	'wp_head',
	static function () {
		?>
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST123"></script>
<script>
	window.dataLayer = window.dataLayer || [];
	function gtag(){dataLayer.push(arguments);}
	gtag('js', new Date());
	gtag('config', 'G-TEST123');
	window.rmE2E = (window.rmE2E || []).concat('ga4');
</script>
<!-- Meta Pixel Code -->
<script>
!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
fbq('init', '123456789');
fbq('track', 'PageView');
window.rmE2E = (window.rmE2E || []).concat('meta');
</script>
<noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=123456789&ev=PageView&noscript=1"/></noscript>
<!-- End Meta Pixel Code -->
		<?php
	},
	20
);

add_filter(
	'the_content',
	static function ( $content ) {
		if ( ! is_singular() || ! in_the_loop() ) {
			return $content;
		}
		return $content . '<iframe id="e2e-yt" width="560" height="315" src="https://www.youtube.com/embed/aqz-KE-bpKQ" title="Video"></iframe>';
	}
);

add_action(
	'wp_footer',
	static function () {
		?>
<div class="elementor-widget-html e2e-html-widget">
<!-- Hotjar Tracking Code -->
<script>
(function(h,o,t,j,a,r){h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};h._hjSettings={hjid:1234567,hjsv:6};a=o.getElementsByTagName('head')[0];r=o.createElement('script');r.async=1;r.src=t+h._hjSettings.hjid+j+h._hjSettings.hjsv;a.appendChild(r);})(window,document,'https://static.hotjar.com/c/hotjar-','.js?sv=');
window.rmE2E = (window.rmE2E || []).concat('hotjar');
</script>
</div>
<p class="e2e-footer"><a href="#preferenze-cookie">Preferenze cookie</a></p>
		<?php
	},
	50
);
