# Cookie Consent

Plugin WordPress per il consenso ai cookie: banner alla prima visita, preferenze per categoria, blocco reale degli script di tracciamento prima del consenso, Google Consent Mode v2, WP Consent API, registro dei consensi esportabile e tabella cookie automatica, compatibile con Elementor.

> Il plugin è lo strumento: classificare correttamente i servizi e scrivere la cookie policy resta compito del titolare del sito, possibilmente con un legale.

## Installazione

Scarica `rm-cookie-consent.zip` dall'ultima [release](https://github.com/rikimalacrida/rm-cookie-consent/releases/latest) e caricalo da **Plugin › Aggiungi nuovo › Carica plugin**. Gli aggiornamenti successivi arrivano dalla bacheca di WordPress.

## Uso

- Impostazioni e **Registro consensi** in **Cookie Consent** nel menu della bacheca.
- Le preferenze si riaprono da un link `#preferenze-cookie`, dallo shortcode `[rm_cookie_preferences]` o dal widget Elementor.
- La tabella dei cookie per la cookie policy: shortcode `[rm_cookie_table]` o widget Elementor.
- I codici di tracciamento vanno inseriti preferibilmente nel gestore script del plugin; i servizi più comuni inseriti altrove vengono comunque bloccati e segnalati.

## Nuova versione

1. Aggiorna `Version:` e `RM_CC_VERSION` in `rm-cookie-consent.php` e `Stable tag` in `readme.txt` (con una riga nel changelog).
2. Pubblica su `main`.
3. GitHub Actions vede la versione nuova, esegue i test, costruisce lo zip e crea la release con lo zip allegato; i siti la vedono tra gli aggiornamenti.

## Sviluppo

```bash
composer install && npm ci
vendor/bin/phpunit -c phpunit-unit.xml.dist
npm run test:js
```

I test di integrazione e nel browser richiedono un WordPress di prova (vedi `bin/`).
