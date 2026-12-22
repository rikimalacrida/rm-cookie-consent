=== Cookie Consent ===
Contributors: rm
Tags: cookie, gdpr, consent, elementor, consent mode
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later

Banner e preferenze cookie con blocco reale degli script, Google Consent Mode v2, WP Consent API e registro dei consensi, compatibile con Elementor.

== Description ==

* Banner alla prima visita (box, barra o finestra centrale) con Accetta, Rifiuta e Personalizza dello stesso peso; la X vale come rifiuto.
* Preferenze per categoria: necessari, preferenze, statistiche, marketing.
* Blocco reale prima del consenso di script, iframe, pixel, fogli di stile e font dei servizi noti (Google Analytics, Tag Manager, Ads, Meta, Clarity, Hotjar, LinkedIn, TikTok, YouTube, Vimeo, Google Maps, Google Fonts, Mailchimp), comunque siano stati inseriti; regole personalizzate e gestore script per il resto.
* Analisi del sito: apre le pagine scelte come visitatore senza consenso e con tutto accettato, elenca servizi, file caricati da altri siti prima del consenso e cookie (noti, di WordPress o sconosciuti).
* Google Consent Mode v2 e WP Consent API.
* Registro dei consensi esportabile in CSV, con IP anonimizzato e fotografia di ciò che il visitatore ha visto.
* Tabella cookie automatica (shortcode `[rm_cookie_table]` o widget Elementor); link alla cookie policy e alla privacy policy nel banner.

Il plugin è lo strumento: classificare correttamente i servizi e scrivere la cookie policy resta compito del titolare del sito.

== Changelog ==

= 0.2.0 =
* Nuovo: Analisi del sito (Cookie Consent › Analisi del sito).
* Nuovo: Google Fonts bloccato fino al consenso alla categoria Preferenze, con suggerimento per caricare i font in locale.
* Nuovo: link alla privacy policy nel banner, accanto alla cookie policy; avviso in bacheca se manca la cookie policy.
* Nuovo: Elementor elencato tra i servizi necessari nella tabella cookie.

= 0.1.1 =
* Prova del sistema di aggiornamento da GitHub; nessuna modifica di funzionamento.

= 0.1.0 =
* Prima versione.
