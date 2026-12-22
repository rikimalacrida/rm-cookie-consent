# rm-cookie-consent — Piano di implementazione

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Plugin WordPress "Cookie Consent" che mostra il banner alla prima visita, blocca il tracciamento fino al consenso (gestore script, blocco automatico, Consent Mode v2, WP Consent API), registra la prova del consenso e si aggiorna da GitHub.

**Architecture:** PHP senza dipendenze a runtime, tranne Plugin Update Checker. La logica pura (catalogo, riscrittura HTML, IP, CSV) vive in classi indipendenti da WordPress, testate con PHPUnit puro. Le classi collegate a WordPress (opzioni, tabelle, REST, admin) sono testate con la suite di integrazione wp-phpunit su MariaDB in Docker. Ogni decisione legata al consenso si prende nel browser (`assets/js/consent.js`, vanilla JS), così l'HTML resta identico per tutti i visitatori e compatibile con le cache.

**Tech Stack:** PHP 7.4–8.3, WordPress ≥ 6.4, PHPUnit 9 + yoast/phpunit-polyfills + wp-phpunit, WPCS 3 (phpcs), Node 22 (`node --test` + jsdom) per i test JS, Playwright (libreria preinstallata) + axe-core per l'E2E, Docker Compose (mariadb:11, wordpress:php8.3-apache, wordpress:cli), GitHub Actions, Plugin Update Checker 5.x (pacchetto Composer `yahnis-elsts/plugin-update-checker`).

**Spec:** `docs/2026-12-21-plugin-cookie-accessibilita-design.md` (sezioni 3, 5, 6, 8). Bozze grafiche: https://claude.ai/artifact/5YsMeYwcRA1b1io7Sg8FVT

## Global Constraints

- Slug e text domain `rm-cookie-consent`; namespace PHP `RM\CookieConsent`; prefisso funzioni, opzioni, hook e tabelle `rm_cc_`; prefisso CSS `rm-cc-`; oggetto JS `window.rmConsent`.
- Nome visibile del plugin: "Cookie Consent". Intestazione con `Update URI: https://github.com/{GITHUB_OWNER}/rm-cookie-consent`, dove `{GITHUB_OWNER}` è l'account GitHub personale del committente, fissato nel Task 0.
- Requisiti dichiarati: `Requires at least: 6.4`, `Requires PHP: 7.4`, `Tested up to: 6.7`. Elementor è facoltativo (≥ 3.20). Senza Elementor nessun errore.
- Cookie del consenso: `rm_consent`, prima parte, `SameSite=Lax`, `Secure` su HTTPS, `path=/`. Durata predefinita 180 giorni, massimo 365.
- Categorie, in quest'ordine: `necessary`, `preferences`, `statistics`, `marketing`. Tutte, tranne `necessary`, partono disattivate.
- Attributi del blocco: `type="text/plain"`, `data-rm-category`, `data-rm-service`, `data-rm-src`, `data-rm-type`; esclusione con `data-rm-ignore`.
- Riapertura: link `#preferenze-cookie` e classe `rm-open-cookie-preferences`.
- La X e la chiusura equivalgono a rifiuto. Accetta e Rifiuta hanno classi e stili identici.
- Nessuna richiesta verso domini esterni generata dal plugin. Nessun jQuery.
- Peso degli asset per il visitatore (`consent.js` + `consent.css`, minificati e compressi gzip): meno di 15 KB.
- Le stringhe nel codice sono in inglese e passano per `__()`/`esc_html__()` con il text domain. La traduzione `it_IT` è inclusa.
- Testi per il visitatore predefiniti (traduzione it_IT): titolo "Rispettiamo la tua privacy"; pulsanti "Accetta", "Rifiuta", "Personalizza", "Accetta tutti", "Rifiuta tutti", "Salva le scelte", "Ho capito"; titolo preferenze "Preferenze cookie"; segnaposto "Questo contenuto è fornito da %s, che potrebbe usare cookie. Per vederlo serve il tuo consenso." con il pulsante "Accetta e carica".
- Banner e blocco automatico inattivi in admin, REST, AJAX, cron, feed, sitemap, nell'editor e nell'anteprima di Elementor.
- Registro: IPv4 con l'ultimo ottetto azzerato, IPv6 con gli ultimi 80 bit azzerati. Conservazione predefinita 12 mesi.
- Il codice degli script personalizzati si salva solo con la capability `unfiltered_html`. Tutte le impostazioni richiedono `manage_options`.
- Costante del blocco agenzia: `RM_CC_LOCK_ADVANCED`.
- Elementor Pro è una licenza del committente: lo zip resta in `/tmp/claude-0/s/393465983725/scratchpad/vendor-elementor-pro/` e non va mai committato né incluso in una release.

## Review Focus

1. **Pixel nel `<noscript>`** (Meta, LinkedIn, TikTok): un'immagine di tracciamento dentro `<noscript>` parte anche senza JavaScript. I `<noscript>` il cui contenuto corrisponde a una regola vanno rimossi, sia dal blocco automatico sia dagli script personalizzati. → test nel Task 3.
2. **Cache di pagina:** l'HTML di una pagina deve essere identico con o senza il cookie `rm_consent`, così una cache non serve mai lo stato di un visitatore a un altro. → test nel Task 6 ed E2E nel Task 13.
3. **Cookie `rm_consent` malformato, vecchio o manomesso** (JSON non valido, revisione precedente, categorie sconosciute, valori non booleani): va trattato come "nessun consenso", il banner compare e non si verifica nessun errore JS. → test nel Task 7.
4. **Attivazione degli script:** dopo il consenso gli script vanno riattivati nell'ordine del documento, conservando `async`, `defer`, `type="module"`, `id`, `nonce` e gli attributi `data-*`; uno script inline dopo uno esterno deve aspettarlo. → test nel Task 7.
5. **Revoca del consenso:** se il visitatore toglie una categoria già concessa, il plugin cancella i cookie di prima parte noti di quella categoria (per esempio `_ga`, `_ga_*`, `_fbp`) e ricarica la pagina. Dopo il ricaricamento gli script di quella categoria restano bloccati. → test nel Task 7.

---

## Struttura dei file

```
rm-cookie-consent/
  rm-cookie-consent.php          intestazione, costanti, autoload, avvio
  uninstall.php                  cancellazione dati se l'opzione è attiva
  composer.json  package.json  phpcs.xml.dist  phpunit-unit.xml.dist  phpunit-integration.xml.dist
  .distignore  .gitignore  docker-compose.yml  bin/test-env.sh
  .github/workflows/ci.yml  .github/workflows/release.yml
  wpml-config.xml
  data/services.php              catalogo dei servizi (array)
  includes/
    Plugin.php                   collega gli hook di tutte le classi
    Settings.php                 schema, valori predefiniti, lettura, sanificazione
    Catalog.php                  carica il catalogo, compila le regole
    HtmlBlocker.php              puro: riscrive script/iframe/noscript
    Services.php                 servizi attivi, rilevati, impronta, revisione
    Snapshots.php                tabella istantanee
    ConsentLog.php               tabella registro, inserimento, ricerca, pulizia
    Ip.php  UserAgent.php  Csv.php   puri
    Rest.php                     endpoint del registro, limite richieste
    Frontend.php                 head bootstrap, markup banner/preferenze, script personalizzati, asset
    OutputBuffer.php             buffer delle pagine pubbliche, rilevamento
    Context.php                  "siamo su una pagina pubblica normale?" (editor Elementor incluso)
    CookieTable.php  Shortcodes.php
    WpConsentApi.php             integrazione lato PHP
    Updater.php                  Plugin Update Checker
    Elementor/Integration.php  Elementor/PreferencesButtonWidget.php  Elementor/CookieTableWidget.php
    Admin/Admin.php  Admin/SettingsPage.php  Admin/Fields.php  Admin/LogPage.php  Admin/LogTable.php
  assets/js/head.js              bootstrap inline (stampato nell'head)
  assets/js/consent.js           runtime per il visitatore
  assets/css/consent.css
  assets/admin/admin.css  assets/admin/admin.js
  languages/rm-cookie-consent.pot  languages/rm-cookie-consent-it_IT.po/.mo
  tests/php/unit/…  tests/php/integration/…  tests/js/…  tests/e2e/…
```

Autoload: PSR-4 `RM\CookieConsent\` → `includes/` tramite un autoloader minimo in `rm-cookie-consent.php`, senza dipendere dal `vendor/autoload.php` di Composer a runtime. Il vendor serve solo a Plugin Update Checker.

---

### Task 0: Repository, scheletro del plugin e ambiente di test

**Files:**
- Create: tutti i file di radice della struttura sopra, `includes/Plugin.php`, `tests/php/unit/SmokeTest.php`, `tests/php/integration/ActivationTest.php`, `tests/js/smoke.test.js`
- Test: le tre suite

**Interfaces:**
- Produces: `RM\CookieConsent\Plugin::instance(): Plugin`, `Plugin::boot(): void` (chiamato su `plugins_loaded`); costanti `RM_CC_VERSION` (`'0.1.0'`), `RM_CC_FILE`, `RM_CC_DIR`, `RM_CC_URL`, `RM_CC_REPO_URL`; hook di attivazione e disattivazione `RM\CookieConsent\Plugin::activate(): void` (crea le tabelle, vedi i Task 4 e 5) e `Plugin::deactivate(): void` (cancella gli eventi pianificati); script npm `test:js`, `test:e2e`; script composer `test:unit`, `test:integration`, `lint`; `bin/test-env.sh up|down|reset` (avvia o ferma Docker con WordPress su http://localhost:8889, admin `admin`/`password`, e il database dei test d'integrazione su localhost:3307).

- [ ] **Step 1: Repository.** Chiama `offer_new_repository` con nome `rm-cookie-consent`, poi chiedi al committente di crearlo **pubblico**. Clona il repository in `/home/user/rm-cookie-consent` e annota in Global Constraints il valore di `{GITHUB_OWNER}`.
- [ ] **Step 2: Test di fumo.** Scrivi `SmokeTest::test_version_constant_matches_header()`: legge l'intestazione di `rm-cookie-consent.php` e verifica `Version: 0.1.0` uguale a `RM_CC_VERSION`. Scrivi `ActivationTest::test_plugin_is_active_and_booted()`: `is_plugin_active('rm-cookie-consent/rm-cookie-consent.php')` è vero e `did_action('rm_cc_booted') === 1`. Scrivi `smoke.test.js`, che importa jsdom e verifica che `document` esista.
- [ ] **Step 3: Esegui i test e verificane il fallimento.** Comando: `composer test:unit`. Atteso: FAIL, file non trovato.
- [ ] **Step 4: Implementa lo scheletro.**
  - Intestazione: Plugin Name "Cookie Consent", Version 0.1.0, Text Domain `rm-cookie-consent`, Domain Path `/languages`, Requires at least 6.4, Requires PHP 7.4, Update URI, License GPL-2.0-or-later.
  - `Plugin::boot()` emette `do_action('rm_cc_booted')`.
  - `composer.json`: require `yahnis-elsts/plugin-update-checker:^5.5`; require-dev `phpunit/phpunit:^9.6`, `yoast/phpunit-polyfills:^2`, `wp-phpunit/wp-phpunit:^6.7`, `johnpbloch/wordpress-core:^6.7`, `wp-coding-standards/wpcs:^3`, `dealerdirect/phpcodesniffer-composer-installer`. Quest'ultimo è un plugin Composer, che qui è disattivato: in questo ambiente lancia `composer install --no-plugins` e configura `installed_paths` di phpcs a mano in `phpcs.xml.dist`.
  - `docker-compose.yml`: servizi `db` (mariadb:11, con i database `wordpress` e `wordpress_test`), `wordpress` (wordpress:php8.3-apache, porta 8889, plugin montato in `wp-content/plugins/rm-cookie-consent`) e `cli` (wordpress:cli).
  - `bin/test-env.sh up`: avvia i servizi e lancia `wp core install` e `wp plugin activate rm-cookie-consent`.
  - `ci.yml`: phpcs, suite unit su PHP 7.4 e 8.3, suite d'integrazione con un servizio MariaDB, `npm run test:js`.
- [ ] **Step 5: Esegui tutte le suite e verificane il successo.** Comandi: `bin/test-env.sh up && composer test:unit && composer test:integration && npm run test:js && composer lint`. Atteso: tutto PASS, phpcs senza errori.
- [ ] **Step 6: Commit e push.** Messaggio: `chore: scaffold plugin, test env and CI`. Il push va sul branch principale del nuovo repository.

---

### Task 1: Impostazioni (schema, valori predefiniti, sanificazione)

**Files:**
- Create: `includes/Settings.php`
- Test: `tests/php/integration/SettingsTest.php`

**Interfaces:**
- Produces:
  - `Settings::OPTION = 'rm_cc_settings'`
  - `Settings::CATEGORIES = ['necessary','preferences','statistics','marketing']`
  - `Settings::defaults(): array`
  - `Settings::all(): array`, cioè i valori predefiniti uniti in profondità al valore salvato
  - `Settings::get(string $dotted_key, $fallback = null)`, per esempio `get('design.primary')`
  - `Settings::sanitize(array $input, array $current): array`: unisce una scheda parziale ai valori attuali e ignora le chiavi bloccate
  - `Settings::is_locked(string $top_key): bool`
  - `Settings::LOCKABLE = ['blocking','consent']`
- Schema, cioè le chiavi di primo livello con i valori predefiniti:
  - `layout`: `'box'` (anche `'bar'` e `'modal'`); `position`: `'bottom-left'` (anche `'bottom-right'`); `show_close`: true; `floating_icon`: false; `policy_page_id`: 0.
  - `texts`: `banner_title`, `banner_text`, `accept`, `reject`, `customize`, `info_text`, `info_ok`, `prefs_title`, `prefs_text`, `accept_all`, `reject_all`, `save`, `placeholder_text`, `placeholder_button`, `cat_{categoria}_title`, `cat_{categoria}_desc` per ogni categoria.
  - `design`: `primary` `#1F4E79`, `on_primary` `#FFFFFF`, `background` `#FFFFFF`, `text` `#1B2430`, `border` `#D5DAE1`, `radius` 8, `font_family` `inherit`, `font_size` 14, `banner_width` 440, `z_index` 99990, `use_elementor_globals` false.
  - `consent`: `days` 180, `consent_mode` true, `ads_data_redaction` false, `url_passthrough` false, `gtm_mode` `'after_consent'` (anche `'consent_mode'`), `gpc` true.
  - `blocking`: `auto_block` true, `enabled_services` [], `service_categories` {}, `custom_rules` [] (elementi `{label, pattern, category}`), `custom_services` [] (elementi `{id, name, category, head, body, cookies:[{name, provider, purpose, duration}]}`), `extra_cookies` [].
  - `log`: `retention_months` 12. `delete_data_on_uninstall`: false.

- [ ] **Step 1: Scrivi i test che falliscono.** In `SettingsTest`:
  - `test_defaults_returned_when_option_missing`: `get('layout') === 'box'` e `get('consent.days') === 180`.
  - `test_days_clamped_to_1_365`: un input con `days` 999 diventa 365, uno con 0 diventa 1.
  - `test_invalid_enum_falls_back`: `layout` `'popup'` diventa `'box'`.
  - `test_colors_sanitized`: `primary` `'red;}'` mantiene il valore attuale.
  - `test_partial_tab_merges`: salvando solo `texts` resta invariato `design`.
  - `test_custom_service_code_requires_unfiltered_html`: un utente senza la capability salva `head` vuoto, mantenendo il valore attuale.
  - `test_locked_keys_ignored_when_constant_defined`: con `define('RM_CC_LOCK_ADVANCED', true)` in un processo separato (`@runInSeparateProcess`), le modifiche a `blocking` vengono ignorate.
  - `test_unknown_category_rejected`: in `service_categories` una categoria sconosciuta viene scartata.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comando: `composer test:integration -- --filter SettingsTest`. Atteso: FAIL, classe non trovata.
- [ ] **Step 3: Implementa `Settings`.**
  - Colori con `sanitize_hex_color`, testi con `sanitize_text_field`, testi lunghi (`banner_text`, `prefs_text`, `info_text`, `cat_*_desc`) con `wp_kses` (solo `a[href|target|rel]`, `strong`, `em`, `br`).
  - Numeri limitati entro intervalli: `radius` 0–32, `font_size` 12–20, `banner_width` 280–720, `z_index` 1–2147483647, `retention_months` 1–60.
  - I valori predefiniti dei testi passano per `__()`, così la traduzione it_IT dà i testi della Global Constraints.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: settings schema and sanitization`.

---

### Task 2: Catalogo dei servizi

**Files:**
- Create: `data/services.php`, `includes/Catalog.php`
- Test: `tests/php/unit/CatalogTest.php`

**Interfaces:**
- Produces:
  - Voce del catalogo: `array{key:string, name:string, provider:string, category:string, privacy_url:string, note?:string, match:array{script_src?:string[], inline?:string[], iframe_src?:string[], img_src?:string[]}, cookies:array<array{name:string, duration:string, purpose:string}>}`. Le regole sono espressioni regolari PCRE senza delimitatori, confrontate senza distinzione tra maiuscole e minuscole.
  - `Catalog::all(): array<string, array>`, indicizzato per chiave.
  - `Catalog::find(string $key): ?array`.
  - `Catalog::match_script(?string $src, string $inline): ?string`, `Catalog::match_iframe(string $src): ?string` e `Catalog::match_img(string $src): ?string`, che restituiscono la chiave del servizio o null.
  - `Catalog::with_custom_rules(array $rules): Catalog` (copia immutabile; una regola personalizzata produce la chiave `custom:{indice}`).
- Chiavi della versione 1: `ga4`, `gtm`, `google_ads`, `meta_pixel`, `clarity`, `hotjar`, `linkedin`, `tiktok`, `youtube`, `vimeo`, `google_maps`, `recaptcha` (categoria `necessary`, con `note`), `mailchimp`.
- Le regole precise sono scelte dall'esecutore (spec 9), ma devono superare i test seguenti.

- [ ] **Step 1: Scrivi i test che falliscono.** In `CatalogTest`, con un data provider:
  - `https://www.googletagmanager.com/gtag/js?id=G-ABC123` dà `ga4`; `…/gtag/js?id=AW-123` dà `google_ads`; `https://www.googletagmanager.com/gtm.js?id=GTM-XXXX` dà `gtm`.
  - L'inline `!function(f,b,e,v,n,t,s){…fbq('init','123')` dà `meta_pixel`; `https://connect.facebook.net/en_US/fbevents.js` dà `meta_pixel`.
  - `https://www.clarity.ms/tag/abc` dà `clarity`; l'inline con `static.hotjar.com` dà `hotjar`; `snap.licdn.com/li.lms-analytics/insight.min.js` dà `linkedin`; l'inline con `analytics.tiktok.com` dà `tiktok`.
  - Gli iframe `https://www.youtube.com/embed/x`, `https://www.youtube-nocookie.com/embed/x` e `https://youtu.be/x` danno `youtube`; `https://player.vimeo.com/video/1` dà `vimeo`; `https://www.google.com/maps/embed?pb=…` e `https://maps.google.com/maps?q=…&output=embed` danno `google_maps`.
  - `https://www.google.com/recaptcha/api.js` dà `recaptcha`; `https://chimpstatic.com/mcjs-connected/js/users/x.js` dà `mailchimp`.
  - L'immagine `https://www.facebook.com/tr?id=1&ev=PageView&noscript=1` dà `meta_pixel`.
  - `test_no_false_positives`, ognuno dei quali dà null:
    - uno script inline che contiene solo il testo `"google analytics"` in un commento JS di documentazione, cioè senza `gtag(` o `googletagmanager`;
    - `https://example.com/youtube-logo.svg`;
    - l'iframe `https://www.google.com/search?q=maps`;
    - lo script `/wp-content/plugins/foo/js/gtag-helper.js`;
    - lo script JSON-LD che menziona `"youtube.com"` (filtrato più a monte dal tipo, ma qui va comunque passato come testo inline senza `gtag`, `fbq` o simili).
  - `test_every_entry_is_complete`: ogni voce ha tutte le chiavi, una categoria valida, almeno un cookie (tranne `recaptcha`, `google_maps`, `vimeo`, che possono averne zero) e regole che compilano con `preg_match`.
  - `test_custom_rule_matches_with_custom_key`: una regola `{pattern: 'tracker\\.example\\.org', category: 'marketing'}` dà `custom:0` per lo script src corrispondente.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comando: `composer test:unit -- --filter CatalogTest`. Atteso: FAIL.
- [ ] **Step 3: Implementa.** `Catalog` precompila le regole in un'unica lista ordinata. Quando ci sono più corrispondenze vince la prima voce del catalogo: in `data/services.php` metti `google_ads` prima di `ga4`, con regole su `id=AW-`, e `ga4` su `id=G-`. Le regole personalizzate sono stringhe letterali, protette con `preg_quote` salvo che inizino con `re:`.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: services catalog with matching rules`.

---

### Task 3: Riscrittura HTML (blocco)

**Files:**
- Create: `includes/HtmlBlocker.php`
- Test: `tests/php/unit/HtmlBlockerTest.php`

**Interfaces:**
- Consumes: `Catalog::match_*` (Task 2).
- Produces:
  - `HtmlBlocker::__construct(Catalog $catalog, callable $category_for)`: `$category_for(string $key): string` restituisce la categoria effettiva del servizio.
  - `HtmlBlocker::rewrite(string $html): BlockResult`.
  - `BlockResult` (classe immutabile nello stesso file): `->html(): string`, `->found(): string[]`, cioè le chiavi uniche nell'ordine in cui compaiono.
  - `HtmlBlocker::block_all(string $html, string $category, string $service_key): string`, che blocca ogni script e iframe di un frammento (usato dagli script personalizzati) e rimuove ogni `<noscript>`.
- Regole di riscrittura:
  - **Script corrispondente**, solo se di tipo JS: tipo assente, `text/javascript`, `module`, `application/javascript`. Il tipo diventa `type="text/plain"`. Si aggiungono `data-rm-category` e `data-rm-service`; `src` diventa `data-rm-src`; il tipo originale non vuoto viene salvato in `data-rm-type`.
  - **Iframe corrispondente:** `src` diventa `data-rm-src`; si aggiungono `data-rm-category`, `data-rm-service` e `loading="lazy"`.
  - **`<noscript>`:** viene rimosso per intero se contiene un img, iframe o script corrispondente.
  - **Esclusioni:** non si toccano i tag con `data-rm-ignore`, quelli con `id` che inizia con `rm-cc-`, quelli con tipo non JS (`application/ld+json`, `text/template`…) e quelli già riscritti (con `data-rm-category`).
  - I servizi di categoria `necessary` sono riconosciuti (finiscono in `found()`) ma non bloccati.
  - Se `gtm_mode` vale `consent_mode`, `gtm` è trattato come `necessary` dal chiamante attraverso `$category_for`. `HtmlBlocker` non conosce le impostazioni.

- [ ] **Step 1: Scrivi i test che falliscono.** In `HtmlBlockerTest`:
  - `test_external_script_blocked`: l'output contiene `type="text/plain"`, `data-rm-src="https://www.googletagmanager.com/gtag/js?id=G-1"`, `data-rm-category="statistics"`, `data-rm-service="ga4"` e nessun ` src=`; `found() === ['ga4']`.
  - `test_inline_script_blocked_and_content_untouched`: il corpo di `fbq('init','1')` resta identico byte per byte.
  - `test_module_type_preserved`: `type="module"` diventa `data-rm-type="module"`.
  - `test_iframe_blocked`: per YouTube, `data-rm-src` e nessun ` src=`.
  - `test_noscript_pixel_removed`: un `<noscript><img src="https://www.facebook.com/tr?id=1&ev=PageView&noscript=1"></noscript>` sparisce. *(Review Focus 1)*
  - `test_unrelated_noscript_kept`.
  - `test_ignored_and_own_scripts_untouched`: per `data-rm-ignore`, `id="rm-cc-head"` e `application/ld+json`.
  - `test_necessary_service_found_not_blocked`: per `recaptcha`.
  - `test_idempotent`: `rewrite(rewrite(x)->html())->html() === rewrite(x)->html()`.
  - `test_attribute_quoting_variants`: attributi tra apici singoli, senza apici, maiuscoli (`<SCRIPT SRC=…>`) e su più righe.
  - `test_script_containing_closing_iframe_string`: uno script inline con la stringa `'</iframe>'` non manda in confusione il parser.
  - `test_block_all_marks_every_script_and_strips_noscript`.
  - `test_large_page_performance`: un HTML da 1 MB con 200 script viene riscritto in meno di 150 ms (misura con `hrtime`, segnato `@group perf`).
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comando: `composer test:unit -- --filter HtmlBlockerTest`. Atteso: FAIL.
- [ ] **Step 3: Implementa.** Usa un tokenizer basato su `preg_replace_callback`, nell'ordine: prima `<noscript\b…</noscript>`, poi `<script\b[^>]*>…</script>` (non avido, flag `s`), poi `<iframe\b[^>]*>`. Il parsing degli attributi passa per una piccola funzione privata `parse_attrs(string $tag): array` e per `build_tag(string $name, array $attrs): string`, che rigenera il tag con valori tra virgolette doppie e `htmlspecialchars` con `ENT_QUOTES`. Non va usato `DOMDocument`: altererebbe l'HTML del tema.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: HTML blocker for scripts, iframes and noscript pixels`.

---

### Task 4: Servizi attivi, rilevamento, revisione e istantanee

**Files:**
- Create: `includes/Services.php`, `includes/Snapshots.php`
- Modify: `includes/Plugin.php` (in `activate()`: `Snapshots::install_table()`)
- Test: `tests/php/integration/ServicesTest.php`, `tests/php/integration/SnapshotsTest.php`

**Interfaces:**
- Consumes: `Settings` (Task 1), `Catalog` (Task 2).
- Produces:
  - `Services::active(): array`. Restituisce le voci da mostrare al visitatore: i servizi del catalogo attivati, quelli rilevati e quelli personalizzati. Ogni elemento è `array{key, name, provider, category, cookies, source:'catalog'|'detected'|'custom'}` e la categoria effettiva tiene conto di `service_categories`.
  - `Services::category_for(string $key): string`: tiene conto di `gtm_mode`, delle sostituzioni salvate, della categoria predefinita e delle regole `custom:N`.
  - `Services::has_optional(): bool`: vero se almeno un servizio attivo non è `necessary`.
  - `Services::record_detected(array $keys, string $url): bool`: aggiunge solo le chiavi del catalogo non già attivate né già rilevate e restituisce true se ha aggiunto qualcosa.
  - `Services::detected(): array<string, array{first_seen:int, url:string}>`, salvato nell'opzione `rm_cc_detected`.
  - `Services::confirm_detected(string $key): void`: sposta la chiave in `enabled_services`.
  - `Services::fingerprint(): string`: sha1 delle coppie `chiave→categoria` ordinate.
  - `Services::revision(): int`, salvato nell'opzione `rm_cc_revision` con predefinito 1.
  - `Services::sync(): void`: confronta l'impronta con l'opzione `rm_cc_fingerprint`. Se è cambiata aumenta la revisione e crea un'istantanea con `reconsent=1`; se sono cambiati solo i testi o la policy crea un'istantanea con `reconsent=0`. Va chiamato su `update_option_rm_cc_settings` e dopo `record_detected`.
  - `Services::force_reconsent(): void`: aumenta la revisione e crea un'istantanea.
  - `Snapshots::table(): string`: `{prefix}rm_cc_snapshots`, con colonne `id` bigint ai, `revision` int, `reconsent` tinyint, `created_at` datetime (UTC), `data` longtext JSON con `{services, categories, texts, policy_url}`.
  - `Snapshots::create(int $revision, bool $reconsent): int`; `Snapshots::current_id(): int`, cioè l'id più alto, creandone uno se la tabella è vuota; `Snapshots::get(int $id): ?array`.

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `test_detected_service_becomes_active_with_default_category`.
  - `test_record_detected_ignores_enabled_and_known`.
  - `test_detection_bumps_revision_and_creates_snapshot`.
  - `test_category_override_applies`.
  - `test_gtm_consent_mode_makes_gtm_necessary`.
  - `test_has_optional_false_with_only_recaptcha`.
  - `test_text_change_creates_snapshot_without_revision_bump`.
  - `test_service_change_bumps_revision`.
  - `test_force_reconsent_bumps_revision`.
  - `test_snapshot_contains_services_texts_policy_url`.
  - `test_confirm_detected_moves_to_enabled_without_revision_bump`.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comando: `composer test:integration -- --filter 'ServicesTest|SnapshotsTest'`. Atteso: FAIL.
- [ ] **Step 3: Implementa.** La tabella si crea con `dbDelta`, la sua versione si salva nell'opzione `rm_cc_db_version` e c'è un controllo su `plugins_loaded` per le migrazioni.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: active services, detection, revisions and snapshots`.

---

### Task 5: Registro dei consensi (tabella, endpoint REST, pulizia)

**Files:**
- Create: `includes/Ip.php`, `includes/UserAgent.php`, `includes/Csv.php`, `includes/ConsentLog.php`, `includes/Rest.php`
- Modify: `includes/Plugin.php` (in `activate()`: `ConsentLog::install_table()` e la pianificazione di `rm_cc_purge_log` ogni giorno; in `deactivate()`: la cancellazione della pianificazione)
- Test: `tests/php/unit/IpTest.php`, `tests/php/unit/UserAgentTest.php`, `tests/php/unit/CsvTest.php`, `tests/php/integration/RestConsentTest.php`, `tests/php/integration/ConsentLogTest.php`

**Interfaces:**
- Produces:
  - `Ip::anonymize(string $ip): string`, che restituisce `''` se l'IP non è valido. `Ip::client(): string`: usa solo `REMOTE_ADDR` di default; il filtro `rm_cc_trust_proxy_headers` (predefinito false) abilita `X-Forwarded-For`.
  - `UserAgent::summarize(string $ua): string`, per esempio `"Chrome 131 / Windows"`, `"Safari 18 / iOS"`, `"Firefox 133 / Linux"`, oppure `"Altro"`; al massimo 40 caratteri.
  - `Csv::row(array $cells): string`: RFC 4180, con le celle che iniziano con `=`, `+`, `-` o `@` prefissate da `'`.
  - `ConsentLog::table()`: `{prefix}rm_cc_log`, con colonne `id` bigint ai, `consent_id` char(36), `created_at` datetime UTC, `revision` int, `snapshot_id` bigint, `method` varchar(12), `accepted` varchar(64) (CSV delle categorie), `url` varchar(2048), `ip` varchar(45), `browser` varchar(40) e indici su `created_at` e `consent_id`.
  - `ConsentLog::insert(array $row): int`.
  - `ConsentLog::query(array{from?:string, to?:string, consent_id?:string, per_page?:int, page?:int}): array{items:array, total:int}`.
  - `ConsentLog::purge(int $months): int`.
  - `ConsentLog::export_rows(array $filters): \Generator`.
  - `Rest`: route `POST /rm-cc/v1/consent`. Il corpo JSON è `{consent_id: uuid v4, categories: {preferences:bool, statistics:bool, marketing:bool}, revision:int, snapshot:int, method:'banner'|'preferences'|'placeholder'|'close'|'info', url:string}`. Risponde `201 {ok:true}`, `400` per dati non validi e `429` oltre il limite.

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `IpTest`: `'203.0.113.57'` dà `'203.0.113.0'`; `'2001:db8:85a3:1234:5678:8a2e:370:7334'` dà `'2001:db8:85a3::'` (i primi 48 bit conservati, il resto azzerato); `'::ffff:203.0.113.57'` dà `'::ffff:203.0.113.0'`; `'garbage'` dà `''`.
  - `UserAgentTest`: un data provider con 6 user agent reali (Chrome Windows, Safari iOS, Firefox Linux, Edge, Samsung Internet, un bot), compreso il risultato `Altro`.
  - `CsvTest`: `['=1+1','a,b','c"d']` dà `"'=1+1","a,b","c""d"` più un ritorno a capo.
  - `RestConsentTest`:
    - `test_valid_post_is_logged_with_anonymized_ip`;
    - `test_invalid_uuid_400`;
    - `test_unknown_category_400`;
    - `test_foreign_url_400`, cioè un URL con host diverso da `home_url`;
    - `test_body_over_4kb_400`;
    - `test_rate_limit_429_after_20_requests_per_minute_per_ip`;
    - `test_no_auth_required_and_no_nonce`.
  - `ConsentLogTest`: `test_purge_removes_older_than_retention`, `test_query_filters_by_date_and_consent_id`, `test_export_rows_streams_all`.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comandi: `composer test:unit -- --filter 'IpTest|UserAgentTest|CsvTest'` e `composer test:integration -- --filter 'RestConsentTest|ConsentLogTest'`. Atteso: FAIL.
- [ ] **Step 3: Implementa.** Il limite di richieste usa un transient `rm_cc_rl_{md5(ip anonimizzato)}` con un contatore e scadenza di 60 secondi. `permission_callback` vale `__return_true`. `accepted` contiene solo le categorie con valore vero, più `necessary`.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: consent log table, REST endpoint and purge`.

---

### Task 6: Output per il visitatore (head, markup, script personalizzati, buffer)

**Files:**
- Create: `includes/Context.php`, `includes/Frontend.php`, `includes/OutputBuffer.php`, `includes/WpConsentApi.php`, `assets/js/head.js`
- Test: `tests/php/integration/FrontendTest.php`, `tests/php/integration/OutputBufferTest.php`, `tests/php/integration/ContextTest.php`

**Interfaces:**
- Consumes: `Settings`, `Services`, `Snapshots`, `HtmlBlocker`, `Catalog`.
- Produces:
  - `Context::is_public_page(): bool`: falso per `is_admin()`, `wp_doing_ajax()`, `wp_doing_cron()`, REST (`REST_REQUEST`), `is_feed()`, le sitemap (`get_query_var('sitemap')`), `is_customize_preview()`, `Context::is_elementor_editing()` e le richieste diverse da GET o HEAD.
  - `Context::is_elementor_editing(): bool`: vero con `$_GET['elementor-preview']` o `action=elementor` in `$_GET`, oppure se `\Elementor\Plugin::$instance` esiste e `->preview->is_preview_mode()` o `->editor->is_edit_mode()` è vero.
  - `Frontend::config(): array`, che diventa `window.rmConsentConfig`:
    ```
    {cookie:'rm_consent', days, revision, snapshot, layout, position, showClose,
     categories:['necessary','preferences','statistics','marketing'],
     services:[{key,name,category}], infoOnly:bool, consentMode:bool, gpc:bool,
     logUrl: rest_url('rm-cc/v1/consent'), floatingIcon:bool,
     texts:{placeholder, placeholderButton},
     cookiesByCategory:{statistics:['_ga','_ga_*',…], marketing:['_fbp',…], preferences:[…]}}
    ```
  - Su `wp_head` con priorità 1 vengono stampati `<script id="rm-cc-config">` (config JSON con `wp_json_encode` e `JSON_HEX_TAG|JSON_HEX_AMP`) e `<script id="rm-cc-head">` con il contenuto di `head.js`. Se `consentMode` è attivo, `head.js` definisce `window.dataLayer` e `gtag`, poi chiama `gtag('consent','default',{ad_storage:'denied', ad_user_data:'denied', ad_personalization:'denied', analytics_storage:'denied', functionality_storage:'denied', personalization_storage:'denied', security_storage:'granted', wait_for_update:500})`, più `ads_data_redaction` e `url_passthrough` se attivi. Se esiste già un consenso valido nel cookie, chiama subito `gtag('consent','update',…)` con la stessa mappatura della spec 6.3.3.
  - Su `wp_footer` con priorità 5 viene stampato il markup: `<div id="rm-cc" class="rm-cc rm-cc--{layout} rm-cc--{position}" data-rm-ignore hidden>`, che contiene la sezione del banner (normale e "solo informativo") e il `role="dialog" aria-modal="true"` delle preferenze, con una categoria per ogni elemento di `Settings::CATEGORIES`, un interruttore `button[role=switch]` e l'elenco dei servizi attivi della categoria, più un `<p class="rm-cc-id">` vuoto per l'identificativo del consenso. Se `floating_icon` è attivo, aggiunge `<button class="rm-cc-launcher" aria-label="Preferenze cookie">` con un'icona SVG inline, che apre le preferenze. Struttura e testi seguono le bozze. I pulsanti hanno `data-rm-action="accept|reject|customize|accept-all|reject-all|save|close|ok"`.
  - Script personalizzati: su `wp_head` (priorità 20) il campo `head` e su `wp_footer` (priorità 20) il campo `body` di ogni servizio personalizzato, passati per `HtmlBlocker::block_all($code, category, 'custom-'.$id)`.
  - Asset: `consent.css` e `consent.js` (con `defer`) solo se `is_public_page()`. Variabili CSS inline in `<style id="rm-cc-tokens">` da `design.*`; con `use_elementor_globals` vengono emesse come `var(--e-global-color-primary, #valore)`.
  - `OutputBuffer::start()` su `template_redirect` (priorità 0) solo se `is_public_page()` e `auto_block`. In chiusura chiama `HtmlBlocker::rewrite()` e, se `found()` contiene chiavi nuove, `Services::record_detected($found, home_url(add_query_arg(null, null)))`. Se l'output non è HTML (Content-Type diverso) lo restituisce invariato.
  - `WpConsentApi::boot()`: se esiste `wp_set_consent` aggiunge i filtri `wp_consent_api_registered_{plugin_basename}` → true e `wp_get_consent_type` → `'optin'`.

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `ContextTest`: `test_false_in_admin_rest_ajax_feed`, `test_false_with_elementor_preview_query_var`, `test_true_on_front_page`.
  - `FrontendTest`:
    - `test_head_prints_config_before_any_other_script`, cioè `rm-cc-config` viene prima del primo `<script` di un altro handle accodato;
    - `test_consent_mode_default_denied_printed`;
    - `test_consent_mode_absent_when_disabled`;
    - `test_info_only_true_when_no_optional_services`;
    - `test_footer_markup_has_equal_accept_reject_classes`, cioè la stessa stringa `class`;
    - `test_custom_service_head_code_is_blocked_with_category`;
    - `test_custom_noscript_removed`;
    - `test_nothing_printed_in_elementor_preview`;
    - `test_tokens_use_elementor_globals_when_enabled`.
  - `OutputBufferTest`:
    - `test_page_with_youtube_iframe_is_rewritten_and_detected`;
    - `test_json_response_untouched`;
    - `test_html_identical_with_and_without_consent_cookie`: effettua una GET della home due volte con `$_COOKIE['rm_consent']` impostato e non impostato e confronta l'output intero. *(Review Focus 2)*
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comando: `composer test:integration -- --filter 'ContextTest|FrontendTest|OutputBufferTest'`. Atteso: FAIL.
- [ ] **Step 3: Implementa** secondo le interfacce. Nessun ramo PHP dipende da `$_COOKIE['rm_consent']`.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: frontend bootstrap, banner markup, custom scripts and output buffer`.

---

### Task 7: Runtime JavaScript del consenso

**Files:**
- Create: `assets/js/consent.js`
- Test: `tests/js/consent.test.js` (node:test + jsdom; il test carica `head.js` e `consent.js` in una finestra jsdom con `runScripts:'dangerously'`)

**Interfaces:**
- Consumes: `window.rmConsentConfig` e il markup del Task 6.
- Produces:
  - Il cookie `rm_consent` contiene, codificato con `encodeURIComponent`, il JSON `{v:1, id:uuid, rev:int, snap:int, cats:{preferences:0|1, statistics:0|1, marketing:0|1}, ts:secondi epoch}`.
  - `window.rmConsent`:
    - `get(): object|null`, cioè lo stato valido o null;
    - `has(category: string): boolean` (`necessary` sempre vero);
    - `acceptAll(): void`, `rejectAll(): void`, `save(cats: object): void`;
    - `open(): void`, che apre le preferenze;
    - `on(event: 'change', cb: (detail)=>void): void`.
  - Evento DOM `rm:consent` su `document`, con `detail = {categories, method, first:boolean}`.

- [ ] **Step 1: Scrivi i test che falliscono** (ognuno parte da un DOM con il markup del Task 6 copiato in `tests/js/fixtures/page.html`):
  - `shows banner when no cookie` e `hides banner when valid cookie with same revision`.
  - `shows banner again when cookie revision is older`.
  - `malformed cookie treated as no consent`, con i valori `%7Bnot json`, `{"v":1,"rev":"x"}` e `{"v":1,"rev":1,"cats":{"marketing":"yes"}}`: il banner è visibile, la console non registra errori e `get()` restituisce null. *(Review Focus 3)*
  - `accept sets all categories and logs with method banner`: viene effettuato un `fetch` simulato verso `logUrl` con il corpo atteso e `keepalive:true`.
  - `reject keeps only necessary`; `close button equals reject with method close`.
  - `info-only banner ok button stores consent with method info and no optional categories`.
  - `preferences: all switches off on open except necessary`, letti da `aria-checked`.
  - `save from preferences stores selected categories`.
  - `scripts activated in document order preserving attributes`: con tre script bloccati, esterno → inline → `type=module`, gli elementi creati hanno `async=false` per l'esterno, l'inline viene inserito solo dopo l'evento `load` dell'esterno e il modulo mantiene `type="module"`, `id`, `nonce` e `data-*`. *(Review Focus 4)*
  - `iframe placeholder shown and accept-and-load grants category`: il segnaposto contiene il nome del servizio nel testo; il clic su "Accetta e carica" ripristina `src` e il metodo registrato è `placeholder`.
  - `consent mode update called with mapping`: la spia su `gtag` riceve `('consent','update',{analytics_storage:'granted',…})` dopo l'accettazione delle statistiche.
  - `wp consent api called when present`, con la spia `window.wp_set_consent('statistics','allow')`.
  - `gpc forces marketing off by default`: con `navigator.globalPrivacyControl = true`, all'apertura delle preferenze marketing è disattivato e `acceptAll()` non concede marketing; il banner compare comunque.
  - `revoking a granted category deletes known cookies and reloads`: `document.cookie` contiene `_ga=1; _ga_ABC=1`; dopo la revoca delle statistiche quei cookie hanno scadenza nel passato, cancellati anche sul dominio padre, e `location.reload` è stato chiamato. *(Review Focus 5)*
  - `hash #preferenze-cookie and .rm-open-cookie-preferences open preferences`.
  - `dialog traps focus and Escape closes returning focus to opener`.
  - `consent id shown in preferences after choice`.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comando: `npm run test:js`. Atteso: FAIL.
- [ ] **Step 3: Implementa `consent.js`**, un IIFE senza dipendenze.
  - L'uuid si genera con `crypto.randomUUID`, con ripiego su `crypto.getRandomValues`.
  - Attivazione degli script: si scorre `script[type="text/plain"][data-rm-category]` nell'ordine del documento, in una coda sequenziale. Per ogni elemento se ne crea uno nuovo copiando tutti gli attributi tranne `type`, `data-rm-*` e `src`; si ripristinano `data-rm-type` (se c'è) e `src`; si copia `textContent`; si imposta `async = el.hasAttribute('async')`; con `replaceWith` si sostituisce l'originale. Uno script esterno senza `async` blocca la coda fino a `load` o `error`.
  - Il registro si invia con `fetch(…, {method:'POST', keepalive:true, headers:{'Content-Type':'application/json'}})`, ignorando gli errori.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: consent runtime (banner, preferences, activation, placeholders)`.

---

### Task 8: CSS e grafica secondo le bozze

**Files:**
- Create: `assets/css/consent.css`, `tests/e2e/visual.spec.js`, `tests/js/budget.test.js`
- Test: le due suite indicate

**Interfaces:**
- Consumes: il markup del Task 6 e le classi del Task 7 (`rm-cc--box`, `rm-cc--bar`, `rm-cc--modal`, `rm-cc-banner`, `rm-cc-prefs`, `rm-cc-btn`, `rm-cc-btn--secondary`, `rm-cc-link`, `rm-cc-switch`, `rm-cc-placeholder`, `rm-cc-launcher`).
- Produces: le variabili CSS `--rm-cc-primary`, `--rm-cc-on-primary`, `--rm-cc-bg`, `--rm-cc-text`, `--rm-cc-border`, `--rm-cc-radius`, `--rm-cc-font`, `--rm-cc-font-size`, `--rm-cc-width` e `--rm-cc-z`.

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `budget.test.js`: dopo la minificazione (esbuild in devDependencies, usato solo per misurare e per la build di release) `gzip(consent.js) + gzip(consent.css)` deve stare sotto 15360 byte.
  - `visual.spec.js` (Playwright sull'ambiente Docker), uno per layout:
    - `box layout bottom-left within viewport at 1280x800 and 390x844`;
    - `bar spans full width`;
    - `modal centers and dims page`;
    - `accept and reject have identical computed styles` (background, color, font-weight, padding, border);
    - `axe: no violations in banner and preferences` (axe-core iniettato, regole wcag2a, wcag2aa, wcag22aa);
    - `focus visible on all buttons`;
    - `prefers-reduced-motion disables transitions`.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comandi: `npm run test:js -- tests/js/budget.test.js` e `npm run test:e2e -- tests/e2e/visual.spec.js`. Atteso: FAIL.
- [ ] **Step 3: Implementa il CSS.**
  - Misure dalle bozze: box largo `var(--rm-cc-width)` (440 px predefinito, 100% − 32 px su telefono), padding 20 px, gap 12 px, titolo 16 px/700, testo 13–14 px/1.5, pulsanti con padding 10×14 px e peso 600, area cliccabile di almeno 44 px.
  - Barra a tutta larghezza; finestra centrale larga 340 px con sfondo `rgba(20,26,36,.55)`; preferenze larghe 580 px con interruttori 46×26 px.
  - Il CSS è racchiuso in `.rm-cc`, con `all: revert` sui pulsanti per resistere agli stili del tema.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS. Salva uno screenshot per layout in `tests/e2e/__screenshots__/` da allegare al resoconto per il committente.
- [ ] **Step 5: Commit.** Messaggio: `feat: banner and preferences styles per approved mockups`.

---

### Task 9: Pagine di amministrazione

**Files:**
- Create: `includes/Admin/Admin.php`, `includes/Admin/Fields.php`, `includes/Admin/SettingsPage.php`, `assets/admin/admin.css`, `assets/admin/admin.js`
- Test: `tests/php/integration/AdminTest.php`, `tests/e2e/admin.spec.js`

**Interfaces:**
- Consumes: `Settings`, `Services`, `Catalog`.
- Produces:
  - Menu principale "Cookie Consent" (slug `rm-cc`, capability `manage_options`, icona `dashicons-shield`) con le sottopagine "Settings" (`rm-cc`) e "Consent log" (`rm-cc-log`, Task 10).
  - Schede tramite `?tab=`:
    - `banner` (layout, posizione, X, testi, policy);
    - `design`;
    - `services`: tabella del catalogo con colonne Attivo, Servizio, Categoria (select), Stato ("Rilevato il {data} su {url}" con il pulsante "Conferma"); più le regole personalizzate;
    - `scripts`: ripetitore dei servizi personalizzati con nome, categoria, head, body e cookie;
    - `advanced`: consenso, Consent Mode, GTM, GPC, durata, conservazione del registro, blocco automatico, eliminazione alla disinstallazione, "Richiedi di nuovo il consenso a tutti";
    - `tools`: esporta e importa JSON.
  - `Fields`, aiuti di rendering: `Fields::text()`, `textarea()`, `color()`, `select()`, `checkbox()`, `number()`, `page_select()`, con nomi `rm_cc_settings[gruppo][chiave]`.
  - Avviso in bacheca (solo con `manage_options`): "Cookie Consent: rilevato {Servizio}. Controlla la categoria.", con un link alla scheda `services`, chiudibile per servizio.
  - Azioni admin-post con nonce: `rm_cc_confirm_detected`, `rm_cc_force_reconsent`, `rm_cc_export_settings` (download `rm-cookie-consent-settings-{data}.json`, senza registro né istantanee) e `rm_cc_import_settings` (valida con `Settings::sanitize`, poi `Services::sync()`).
  - Con `RM_CC_LOCK_ADVANCED` le schede `services`, `scripts` e `advanced` sono in sola lettura (campi `disabled` e un avviso), e l'import ignora le chiavi bloccate.

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `AdminTest`: `test_menu_requires_manage_options`, `test_confirm_detected_requires_nonce`, `test_import_rejects_invalid_json_and_keeps_settings`, `test_import_respects_lock`, `test_export_excludes_log`, `test_detected_notice_shown_once_per_service_until_dismissed`.
  - `admin.spec.js`: `change layout to bar and see it on front`, `enable YouTube and see placeholder`, `add custom service and see blocked script on front`, `force reconsent shows banner again for returning visitor`.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comandi: `composer test:integration -- --filter AdminTest` e `npm run test:e2e -- tests/e2e/admin.spec.js`. Atteso: FAIL.
- [ ] **Step 3: Implementa.** Settings API con un solo `register_setting('rm_cc', Settings::OPTION, ['sanitize_callback' => …])`; il form di ogni scheda invia solo il proprio gruppo. Il ripetitore usa un `<template>` e poco JS in `admin.js`. Il selettore colore è `wp-color-picker`.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: admin settings pages, detected notices, import/export, agency lock`.

---

### Task 10: Pagina del registro consensi

**Files:**
- Create: `includes/Admin/LogPage.php`, `includes/Admin/LogTable.php`
- Test: `tests/php/integration/LogPageTest.php`

**Interfaces:**
- Consumes: `ConsentLog::query`, `ConsentLog::export_rows`, `Csv::row`, `Snapshots::get` (Task 4 e 5).
- Produces:
  - `LogTable extends WP_List_Table`, con le colonne Data (fuso orario del sito), ID consenso, Metodo, Accettati, Rifiutati, Revisione, Istantanea (link), Pagina, IP, Browser.
  - Filtri da/a (`input type=date`) e ricerca per ID; 50 righe per pagina.
  - `admin-post.php?action=rm_cc_export_log` (con nonce e `manage_options`): CSV in streaming con BOM UTF-8 e intestazioni in italiano, nome file `registro-consensi-{da}-{a}.csv`.
  - `admin-post.php?action=rm_cc_view_snapshot&id=` mostra l'istantanea; con `&download=1` la scarica in JSON.
  - Riepilogo in alto: totale del periodo e percentuali di accetta tutto, rifiuta tutto e scelta personalizzata.

- [ ] **Step 1: Scrivi i test che falliscono.** `test_export_requires_capability_and_nonce`, `test_export_contains_header_and_filtered_rows`, `test_csv_formula_injection_escaped`, `test_snapshot_view_returns_json`, `test_rejected_column_is_complement_of_accepted`.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comando: `composer test:integration -- --filter LogPageTest`. Atteso: FAIL.
- [ ] **Step 3: Implementa** secondo le interfacce.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: consent log admin page with CSV export and snapshots`.

---

### Task 11: Tabella cookie, shortcode ed Elementor

**Files:**
- Create: `includes/CookieTable.php`, `includes/Shortcodes.php`, `includes/Elementor/Integration.php`, `includes/Elementor/PreferencesButtonWidget.php`, `includes/Elementor/CookieTableWidget.php`
- Test: `tests/php/integration/CookieTableTest.php`, `tests/php/integration/ShortcodesTest.php`, `tests/e2e/elementor.spec.js`

**Interfaces:**
- Consumes: `Services::active()`, `Settings`, `Context::is_elementor_editing()`.
- Produces:
  - `CookieTable::render(): string`: una sezione per categoria che ha cookie, con `<h3>` (titolo della categoria), descrizione e `<table>` con le colonne Nome, Fornitore, Finalità, Durata (`<th scope="col">`). Le righe vengono dai cookie dei servizi attivi più `extra_cookies`. Se non ci sono cookie non necessari compare la frase "Questo sito usa solo cookie tecnici."
  - Shortcode `[rm_cookie_table]` e `[rm_cookie_preferences text="Preferenze cookie" class=""]`, che stampa `<a href="#preferenze-cookie" class="rm-open-cookie-preferences {class}">`.
  - Elementor: `Integration::boot()` su `elementor/widgets/register`, solo se `did_action('elementor/loaded')`.
    - Il widget `rm-cookie-preferences-button` ("Pulsante preferenze cookie") ha i controlli testo, allineamento, tipografia (`Group_Control_Typography`), colori normale e hover, padding e bordo, e stampa lo stesso `<a>` dello shortcode.
    - Il widget `rm-cookie-table` ("Tabella cookie") ha i controlli tipografia e colori di intestazione e righe.
  - Nell'editor il widget pulsante mostra un'anteprima senza azione e la tabella mostra i dati reali.

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `CookieTableTest`: `test_groups_by_category_in_order`, `test_includes_extra_cookies`, `test_only_technical_message`, `test_escapes_cookie_fields`.
  - `ShortcodesTest`: `test_preferences_shortcode_markup`.
  - `elementor.spec.js`, con Elementor gratuito ed Elementor Pro installati:
    - `editor loads without banner and without console errors`;
    - `widgets available in panel`;
    - `button widget opens preferences on front`;
    - `elementor video widget shows placeholder before consent`;
    - `banner above Elementor Pro popup` (z-index calcolato del banner maggiore di quello del popup);
    - `global colors option picks kit primary color`.
- [ ] **Step 2: Prepara Elementor nell'ambiente di test.**
  - Chiama `get_environment`, poi `update_environment` con `add_allowed_hosts: ["downloads.wordpress.org"]` e il motivo "Scaricare Elementor gratuito per i test". Nel messaggio prima della chiamata spiega in una frase cosa e perché.
  - Installa con `wp plugin install elementor --activate` nel container `cli`. Elementor Pro va copiato da `/tmp/claude-0/s/393465983725/scratchpad/vendor-elementor-pro/elementor-pro-4.4.4.zip` dentro il container, installato con `wp plugin install /tmp/elementor-pro-4.4.4.zip --activate` e mai copiato nel repository. Attiva il tema Hello Elementor con `wp theme install hello-elementor --activate`.
- [ ] **Step 3: Esegui i test e verificane il fallimento.** Comandi: `composer test:integration -- --filter 'CookieTableTest|ShortcodesTest'` e `npm run test:e2e -- tests/e2e/elementor.spec.js`. Atteso: FAIL.
- [ ] **Step 4: Implementa.** Verifica sui file sorgente di Elementor 4.4 installati i nomi delle variabili CSS dei colori globali (spec 5.4). Se differiscono da `--e-global-color-*`, emetti entrambe le forme come catena di `var()` con valore di riserva.
- [ ] **Step 5: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 6: Commit.** Messaggio: `feat: cookie table, shortcodes and Elementor widgets`.

---

### Task 12: Traduzioni, WPML/Polylang, disinstallazione, aggiornamenti e release

**Files:**
- Create: `languages/rm-cookie-consent.pot`, `languages/rm-cookie-consent-it_IT.po`, `languages/rm-cookie-consent-it_IT.mo`, `wpml-config.xml`, `uninstall.php`, `includes/Updater.php`, `.distignore`, `.github/workflows/release.yml`, `bin/build-zip.sh`
- Modify: `includes/Plugin.php` (carica `Updater::boot()` e la registrazione delle stringhe Polylang)
- Test: `tests/php/integration/I18nTest.php`, `tests/php/integration/UninstallTest.php`, `tests/php/integration/UpdaterTest.php`, `tests/js/zip.test.js`

**Interfaces:**
- Produces:
  - `Updater::boot(): void`, che chiama `PucFactory::buildUpdateChecker(RM_CC_REPO_URL, RM_CC_FILE, 'rm-cookie-consent')` e poi `->getVcsApi()->enableReleaseAssets('/rm-cookie-consent\.zip$/')`.
  - Polylang: su `init`, se esiste `pll_register_string`, registra ogni chiave di `texts` (gruppo "Cookie Consent"); al momento dell'output i testi passano per `pll__()` se esiste.
  - `wpml-config.xml` dichiara `admin-texts` per `rm_cc_settings` → `texts` (tutte le chiavi).
  - `uninstall.php`: solo se `delete_data_on_uninstall` è attivo, cancella le opzioni `rm_cc_*`, le tabelle `rm_cc_log` e `rm_cc_snapshots`, i transient `rm_cc_rl_*` e l'evento pianificato.
  - `bin/build-zip.sh`: lancia `composer install --no-dev --optimize-autoloader --no-plugins`, minifica `consent.js` e `consent.css` con esbuild in `assets/dist/`, poi crea uno zip con la cartella radice `rm-cookie-consent/` escludendo quanto elencato in `.distignore` (tests, bin, node_modules, file di configurazione dev, `.github`). Il plugin accoda i file di `assets/dist/` se esistono, altrimenti i sorgenti.
  - `release.yml`: al push di un tag `v*.*.*` verifica che il tag coincida con `Version:` e `RM_CC_VERSION`, esegue le suite unit e JS, lancia `bin/build-zip.sh` e allega `rm-cookie-consent.zip` alla release con `gh release create`.

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `I18nTest`: con locale `it_IT` il pulsante predefinito `accept` vale "Accetta", `banner_title` vale "Rispettiamo la tua privacy" e `placeholder_text` è identico alla Global Constraints.
  - `test_pot_contains_all_strings`: il numero di msgid del .pot è uguale a quello estratto da `wp i18n make-pot --dry-run`.
  - `UninstallTest`: `test_keeps_data_by_default`, `test_removes_all_when_enabled`.
  - `UpdaterTest`: `test_update_checker_registered_for_slug`, che verifica che il filtro `puc_request_info_result-rm-cookie-consent` esista dopo `boot()`.
  - `zip.test.js`: lo zip contiene `rm-cookie-consent/rm-cookie-consent.php`, `vendor/yahnis-elsts/plugin-update-checker` e `assets/dist/consent.js`; non contiene `tests/`, `node_modules/`, `.github/`, `composer.json` né file `elementor-pro*`.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Atteso: FAIL.
- [ ] **Step 3: Implementa.** Il .pot si genera con `docker compose run --rm cli wp i18n make-pot`; il .mo con `wp i18n make-mo`. Le traduzioni italiane si scrivono a mano, con il registro dei testi della spec (tu informale per il visitatore).
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: translations, multilingual, uninstall, updater and release build`.

---

### Task 13: Test end-to-end dei flussi completi e prima release

**Files:**
- Create: `tests/e2e/consent-flows.spec.js`, `tests/e2e/fixtures/trackers.php` (mu-plugin di test che inserisce GA4, Meta Pixel con noscript, un iframe YouTube e un widget HTML con Hotjar, come farebbe un sito reale)
- Test: la suite E2E

**Interfaces:**
- Consumes: tutto il plugin.

- [ ] **Step 1: Scrivi i test E2E.** Ognuno usa il blocco delle richieste di rete di Playwright, `page.route('**/*')`, per registrare i domini richiesti senza contattarli:
  - `no tracker request before consent`: nessuna richiesta verso `googletagmanager.com`, `facebook.net`, `facebook.com/tr`, `hotjar.com` o `youtube.com` al primo caricamento.
  - `accept all loads trackers in order`.
  - `reject loads none and banner does not reappear on next page`.
  - `X button equals reject`.
  - `preferences: only statistics loads GA4 not Meta`.
  - `reopen via footer link #preferenze-cookie`.
  - `youtube placeholder accept-and-load`.
  - `returning visitor after force reconsent sees banner`.
  - `page cache simulation`: si salva l'HTML servito al visitatore A dopo l'accettazione, lo si serve al visitatore B con `route.fulfill`, e B vede il banner e nessun tracciatore. *(Review Focus 2)*
  - `consent logged`: il registro admin mostra una riga con il metodo corretto e l'IP che termina con `.0`.
  - `JS disabled: no tracker requests` (contesto con `javaScriptEnabled:false`).
  - `newly detected service shows admin notice`.
  - `plugin makes no requests to other domains`: con nessun tracciatore configurato e il mu-plugin disattivato, tutte le richieste della pagina vanno all'host del sito.
- [ ] **Step 2: Esegui la suite.** Comando: `npm run test:e2e`. Atteso: tutto PASS. Correggi nel task proprietario del codice ogni difetto trovato, con un test unit o d'integrazione che lo fissi.
- [ ] **Step 3: Revisione e lint finali.** Comandi: `composer lint && composer test:unit && composer test:integration && npm run test:js`. Atteso: PASS.
- [ ] **Step 4: Release 0.1.0.** Fai il push di `main` e del tag `v0.1.0`. Verifica che la release su GitHub abbia `rm-cookie-consent.zip`, installa quello zip in un WordPress pulito del container e controlla che **Bacheca › Aggiornamenti** non segnali errori. Ripeti con un tag `v0.1.1` di prova per vedere comparire l'aggiornamento.
- [ ] **Step 5: Commit e consegna.** Messaggio: `test: end-to-end consent flows`. Invia al committente lo zip e il link della release.
