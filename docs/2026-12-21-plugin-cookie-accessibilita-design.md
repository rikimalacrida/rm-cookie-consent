# Due plugin WordPress: Cookie e Accessibilità — documento di progetto

Data: 21 dicembre 2026
Stato: approvato dal committente (22 dicembre 2026)

Legenda: **[deciso]** = scelto dal committente nella conversazione · **[proposta]** = scelta del progettista, da confermare o correggere.

---

## 1. Perché e per chi

Il committente realizza siti WordPress (quasi sempre con Elementor) per i propri clienti. Oggi gestisce il tracciamento in modi diversi da sito a sito: codici inseriti tramite plugin o direttamente in Elementor. Vuole due strumenti propri, uguali su tutti i siti, da installare, personalizzare e aggiornare nel tempo senza reinstallare.

Riferimento visivo e funzionale: il sito ossolawildrun.it, che usa un plugin proprietario con banner cookie e pannello accessibilità (prefisso `pmc-`). Il codice si scrive da zero: del riferimento si riprendono solo le idee.

**[deciso]** Due plugin separati, installabili e aggiornabili in modo indipendente.
**[deciso]** Uso esclusivo sui siti dei clienti del committente: niente vendita, licenze o pubblicazione su WordPress.org.
**[deciso]** Strada A: tutto il codice scritto da noi, nessun motore di consenso di terze parti.

## 2. Obiettivi, non obiettivi, anti-obiettivi

### Obiettivi
- **Plugin Cookie:** il banner compare alla prima visita su qualunque pagina. Il tracciamento resta bloccato finché il visitatore non dà il consenso, comunque sia stato inserito il codice. Il plugin registra la prova del consenso.
- **Plugin Accessibilità:** un pannello di strumenti per il visitatore più correzioni automatiche dei problemi più comuni.
- Entrambi personalizzabili nella grafica e nei testi, compatibili con Elementor e con qualsiasi tema, aggiornabili dalla bacheca di WordPress.

### Non obiettivi (fuori dalla versione 1)
- IAB TCF (serve solo a chi usa circuiti pubblicitari programmatici).
- Scansione automatica dei cookie del sito tramite crawler.
- Generazione di testi legali (privacy policy, cookie policy): il plugin fornisce la tabella cookie, non il resto della policy.
- Configurazione centralizzata per reti multisito. Ogni sito di una rete funziona con impostazioni proprie.
- Gestione di licenze, vendita, pubblicazione su WordPress.org.

### Anti-obiettivi (sarebbe un fallimento anche se "funziona")
- Un banner che spinge ad accettare: pulsanti di peso diverso, rifiuto nascosto, X che equivale ad accettare.
- Qualunque tracciamento che parte prima del consenso.
- Richieste esterne fatte dai plugin stessi (font da Google, CDN): tutto deve essere servito dal sito.
- Testi del plugin Accessibilità che promettono la conformità del sito alle norme (WCAG, European Accessibility Act, Legge Stanca).
- Rallentare in modo percepibile il sito o rompere l'editor di Elementor.
- Problemi con le cache di pagina: un visitatore non deve mai ricevere la scelta di un altro.

## 3. Vincoli

- **[deciso]** WordPress 6.4 o superiore, PHP 7.4 o superiore (testato fino a 8.3).
- Elementor non è obbligatorio: senza Elementor i plugin funzionano, mancano solo i widget. **[deciso]** Elementor 3.20 o superiore e Elementor Pro opzionale. Il riferimento usa Elementor 4.4 con il tema Hello Elementor.
- I siti usano spesso plugin di cache (WP Rocket, LiteSpeed, cache del provider). Ne segue che l'HTML della pagina è identico per tutti i visitatori e che **ogni decisione legata al consenso si prende nel browser**, mai in PHP.
- Normativa italiana ed europea (GDPR, Linee guida cookie del Garante, 10 giugno 2021): banner alla prima visita; chiusura con la X equivale a rifiuto; scelte granulari; nessuna nuova richiesta prima di 6 mesi salvo modifiche sostanziali; prova del consenso.
- I testi visibili ai visitatori sono in italiano di default e devono essere traducibili (siti multilingua con WPML o Polylang).
- Questo ambiente di sviluppo non raggiunge wordpress.org di default. WordPress si può installare da GitHub o Packagist. **[proposta]** Per i test, Elementor (gratuito) si scarica da wordpress.org dopo aver autorizzato l'accesso a quel sito. Elementor Pro è a pagamento e va fornito dal committente come zip; se non c'è, la convivenza con i popup di Elementor Pro non viene provata.

## 4. Strade considerate

| Strada | Descrizione | Pro | Contro |
|---|---|---|---|
| **A — scelta** | Due plugin indipendenti, scritti interamente da noi. Le parti comuni (pagina impostazioni, aggiornamenti) sono scritte una volta e copiate in entrambi. | Controllo totale su grafica, accessibilità e aggiornamenti. Nessuna dipendenza esterna. Codice leggero. | Tutto il codice è da mantenere; le parti comuni vanno aggiornate in due posti. |
| B | Due plugin più un terzo plugin "base" con le parti comuni. | Niente duplicazioni. | Tre plugin da gestire per sito; se la base manca o è disattivata si fermano gli altri. Troppo complicato per due plugin. |
| C | Plugin nostri con la libreria open source CookieConsent (MIT) per la parte nel browser. | Logica di consenso già collaudata. | Dipendenza da terzi; grafica da adattare alle bozze; il blocco lato server va scritto comunque. |

**[deciso]** Strada A. La parte più impegnativa (blocco lato server, registro, catalogo dei servizi) va scritta in ogni caso; la logica di consenso nel browser è la più piccola.

## 5. Parti comuni ai due plugin

### 5.1 Nomi e identificativi
- **[deciso]** Nomi visibili: "Cookie Consent" e "Accessibility Toolkit".
- **[deciso]** Lo slug e il prefisso del codice contengono le iniziali del committente, per non entrare in conflitto con altri plugin: `rm-cookie-consent` e `rm-accessibility-toolkit` (prefisso del codice `rm_`). Lo slug non si può cambiare dopo l'installazione sui siti senza rompere gli aggiornamenti.
- **[deciso]** Ogni plugin dichiara nell'intestazione `Update URI` con l'indirizzo del proprio repository. Così WordPress non proverà mai ad "aggiornarlo" con un plugin omonimo di WordPress.org.

### 5.2 Aggiornamenti
- **[deciso]** Aggiornamenti dalla bacheca WordPress da una fonte del committente (GitHub).
- **[proposta]** Libreria Plugin Update Checker (YahnisElsts, licenza MIT) inclusa in ciascun plugin. Legge le release di GitHub.
- **[proposta]** Un repository GitHub per plugin. Ogni release ha come allegato lo zip del plugin, generato da una GitHub Action quando si crea un tag di versione.
- Versioni numerate (semantic versioning). Ogni plugin salva la propria versione nel database ed esegue le migrazioni necessarie all'aggiornamento.
- **[deciso]** Repository **pubblici** sull'account GitHub personale del committente: gli aggiornamenti funzionano senza chiavi di accesso sui siti.

### 5.3 Impostazioni
- Pagine di impostazioni classiche di WordPress (Settings API), con schede. Niente React né passaggi di compilazione per l'admin. Il selettore colori è quello di WordPress.
- **[proposta]** Tutte le impostazioni richiedono il permesso `manage_options` (amministratore).
- **[proposta]** Blocco "agenzia": con una costante in `wp-config.php` le schede avanzate (servizi, script, blocco automatico) diventano sola lettura. Così il cliente amministratore può cambiare testi e colori ma non toccare il tracciamento.
- **[proposta]** Importazione ed esportazione di tutte le impostazioni in un file JSON, per replicare rapidamente una configurazione da un sito all'altro.
- **[proposta]** Alla disinstallazione i dati si cancellano solo se è attiva l'opzione "Elimina i dati alla disinstallazione" (disattivata di default).

### 5.4 Aspetto grafico
- Lo stile è guidato da variabili CSS (colore primario, testo, sfondo, pulsanti, bordo, focus, font, dimensione testo, arrotondamento, ombra, larghezza, livello z).
- **[deciso]** Opzione "Usa i colori e i font globali di Elementor": le variabili del plugin puntano a quelle del Kit Elementor (`--e-global-color-primary` e simili), con valori di riserva. I nomi delle variabili vanno verificati su Elementor 3.x e 4.x, che potrebbero differire; dove non si trovano, valgono i colori impostati nel plugin.
- Il font di default è quello del tema (`inherit`).
- Le bozze approvate sono il riferimento: https://claude.ai/artifact/5YsMeYwcRA1b1io7Sg8FVT

### 5.5 Qualità del codice
- PHP secondo gli standard di WordPress (WPCS, controllato con phpcs). Testi traducibili, output sempre "escaped", input sanificati, nonce e controllo dei permessi nell'admin, query preparate.
- JavaScript senza dipendenze, niente jQuery. **[deciso]** Obiettivo: meno di 15 KB compressi per plugin.
- Nessuna risorsa caricata da domini esterni. I font del plugin Accessibilità sono inclusi nel plugin.
- **[deciso]** Le stringhe nel codice sono in inglese, come da prassi WordPress, e la traduzione italiana è inclusa. I testi del banner e del pannello si possono comunque riscrivere dalle impostazioni.
- I testi modificabili dall'admin sono registrati per WPML e Polylang (`wpml-config.xml` e `pll_register_string`).
- I plugin non caricano nulla nell'editor di Elementor e nell'anteprima dell'editor, salvo i widget.

## 6. Plugin Cookie

### 6.1 Cosa vede il visitatore
- **Banner alla prima visita** in tre impaginazioni, da scegliere per sito **[deciso]**:
  - A — box nell'angolo (predefinito; angolo a scelta);
  - B — barra in basso;
  - C — finestra centrale con sfondo scurito.
- Pulsanti **Accetta** e **Rifiuta** con lo stesso aspetto; **Personalizza** apre le preferenze. La **X** chiude e vale come rifiuto. Link alla cookie policy (pagina scelta nelle impostazioni).
- **Preferenze:** finestra con le categorie Necessari (sempre attivi), Preferenze, Statistiche, Marketing. Ogni categoria ha un interruttore, una descrizione e l'elenco dei servizi attivi. Pulsanti: Rifiuta tutti, Salva le scelte, Accetta tutti.
- **Riapertura delle preferenze** da: qualunque link con `#preferenze-cookie` (funziona nei pulsanti Elementor), elementi con una classe CSS dedicata, uno shortcode, un widget Elementor. **[deciso]** Icona flottante opzionale, disattivata di default.
- **Segnaposto** per i contenuti incorporati bloccati (YouTube, Vimeo, Google Maps…): riquadro con "Questo contenuto è fornito da {servizio}, che potrebbe usare cookie" e il pulsante "Accetta e carica". Il consenso dato dal segnaposto vale per la categoria del servizio.
- **Se il sito usa solo cookie tecnici** (nessun servizio attivo nelle categorie non necessarie), il banner mostra solo un'informativa con il pulsante "Ho capito", come sul sito di riferimento.
- **Accessibilità del banner:** navigabile da tastiera; focus visibile; la finestra delle preferenze trattiene il focus e si chiude con Esc; ruoli ARIA corretti; contrasto almeno 4.5:1 con i colori di default.

### 6.2 Memorizzazione del consenso
- Cookie tecnico di prima parte (**[deciso]** nome `rm_consent`) con: identificativo casuale del consenso, categorie accettate, revisione, data. Durata 6 mesi (modificabile, massimo 12).
- **Revisione:** quando cambia qualcosa di sostanziale (un servizio aggiunto o spostato di categoria) la revisione aumenta e il banner viene riproposto. In più c'è un pulsante "Richiedi di nuovo il consenso a tutti".
- **GPC:** se il browser invia il segnale Global Privacy Control, la categoria Marketing parte rifiutata e l'interruttore lo mostra. Il banner compare comunque.
- Tutte le opzioni di scelta devono essere disattivate all'apertura, tranne Necessari.

### 6.3 Blocco del tracciamento (il cuore del plugin)
Quattro livelli che lavorano insieme:

1. **Gestore script.** Nelle impostazioni si aggiungono servizi personalizzati: nome, categoria, codice da inserire nell'head e/o nel body, cookie che installa. Il plugin stampa il codice come `<script type="text/plain" data-rm-category="statistics">`; dopo il consenso il browser lo attiva. È il metodo consigliato.
2. **Blocco automatico dei servizi noti.** Sulle pagine pubbliche il plugin rilegge l'HTML finale prima di inviarlo (output buffering) e disattiva gli script e gli iframe che appartengono a servizi del catalogo (6.4), da chiunque siano stati inseriti: Elementor, widget HTML, altri plugin, tema. Gli script diventano `type="text/plain"` con la categoria; gli iframe perdono `src` e ricevono il segnaposto. È escluso da admin, editor e anteprima Elementor, REST, AJAX, feed e sitemap. Si può disattivare, ed è possibile escludere singoli script tramite un attributo.
   - **[deciso]** Il blocco vale per **ogni** servizio del catalogo, anche se l'admin non l'ha attivato: dimenticarne uno non deve mai far partire il tracciamento. Quando il blocco trova un servizio non attivato, lo registra come "rilevato" e da quel momento lo tratta come attivo con la sua categoria predefinita: compare nelle preferenze e nella tabella cookie, aumenta la revisione e l'admin riceve un avviso in bacheca ("Rilevato YouTube: controlla la categoria"). In questo modo il visitatore può sempre dare il consenso e il banner "solo informativo" non resta mai attivo per errore.
   - **[deciso]** **Regole personalizzate:** per i tracciatori fuori catalogo l'admin aggiunge regole (dominio o frammento di codice, più la categoria) che il blocco automatico applica come quelle del catalogo.
   - **[deciso]** Fuori dalla versione 1: l'intercettazione nel browser di script creati dopo il caricamento della pagina da altri script non bloccati. Gli script creati da uno script bloccato non partono comunque, e GTM rispetta Consent Mode.
3. **Google Consent Mode v2.** Uno script in cima all'head imposta lo stato di default (tutto negato tranne `security_storage`) e lo aggiorna alla scelta del visitatore, secondo la mappatura: Preferenze → `functionality_storage`, `personalization_storage`; Statistiche → `analytics_storage`; Marketing → `ad_storage`, `ad_user_data`, `ad_personalization`. Attivo di default; disattivabile. Opzioni: `ads_data_redaction`, `url_passthrough`.
4. **WP Consent API.** Se il plugin WP Consent API è attivo, il nostro plugin si registra e comunica il consenso per categoria (necessari → `functional`, preferenze → `preferences`, statistiche → `statistics` e `statistics-anonymous`, marketing → `marketing`). Così plugin come Site Kit e WooCommerce rispettano la scelta.

Il plugin espone inoltre nel browser un piccolo set di funzioni ed eventi (consenso cambiato, riapri preferenze, verifica categoria) per integrazioni manuali.

### 6.4 Catalogo dei servizi
- Elenco interno di servizi noti, ognuno con: nome, fornitore, categoria predefinita, regole di riconoscimento (domini e frammenti di codice), cookie installati (nome, durata, finalità), link alla privacy del fornitore.
- **[deciso]** Servizi della versione 1: Google Analytics 4, Google Tag Manager, Google Ads, Meta Pixel, Microsoft Clarity, Hotjar, LinkedIn Insight, TikTok Pixel, YouTube, Vimeo, Google Maps, Google reCAPTCHA (necessario, segnalato con nota), Mailchimp (moduli incorporati).
- Nell'admin si attivano i servizi effettivamente usati dal sito e se ne può cambiare la categoria. Il catalogo si aggiorna con gli aggiornamenti del plugin. L'indicazione dei servizi rilevati deve essere suggerita e affidabile.
- **Google Tag Manager:** se GTM è nel sito, viene caricato solo dopo il consenso, oppure (opzione) caricato subito facendo affidamento su Consent Mode. La scelta è un'impostazione esplicita con una spiegazione.

### 6.5 Registro dei consensi
- Voce di menu "Registro consensi". **[deciso]** Tabella dedicata nel database.
- Ogni scelta salva: data e ora, identificativo del consenso, categorie accettate e rifiutate, revisione, metodo (banner, preferenze, segnaposto), pagina, IP anonimizzato (IPv4: ultimo ottetto azzerato; IPv6: ultimi 80 bit azzerati), browser in forma ridotta.
- Le scelte arrivano tramite un endpoint REST pubblico. **[deciso]** Niente nonce (scadrebbe nelle pagine in cache); al loro posto validazione rigorosa dei dati e un limite di richieste per IP.
- Elenco filtrabile per data, ricerca per identificativo del consenso, esportazione CSV.
- Cancellazione automatica dei dati più vecchi del periodo scelto (**[deciso]** default 12 mesi), con un'attività pianificata giornaliera.
- Il visitatore vede il proprio identificativo nella finestra delle preferenze, così può citarlo in una richiesta.
- **[deciso] Cosa è stato mostrato.** A ogni modifica della configurazione il plugin salva un'istantanea (servizi e categorie, testi del banner e delle preferenze, link alla cookie policy) con un numero progressivo. Ogni consenso registrato punta all'istantanea in vigore, quindi si può ricostruire esattamente cosa ha visto il visitatore. L'istantanea si apre e si esporta dal registro.
- **[deciso] Quando si richiede di nuovo il consenso.** Le modifiche a servizi e categorie aumentano la revisione e ripropongono il banner. Le modifiche ai soli testi o al link della policy creano una nuova istantanea ma non ripropongono il banner: per farlo c'è il pulsante "Richiedi di nuovo il consenso a tutti". Va confermato con chi segue la parte legale del cliente.

### 6.6 Tabella cookie
- Generata dai servizi attivi più i cookie aggiunti a mano: nome, fornitore, finalità, durata, categoria; raggruppata per categoria.
- Si inserisce con uno shortcode o con il widget Elementor "Tabella cookie". Si aggiorna da sola.

### 6.7 Elementor
- Widget: "Pulsante preferenze cookie" e "Tabella cookie".
- Link `#preferenze-cookie` utilizzabili in qualunque pulsante o link.
- Banner e blocco automatico disattivati nell'editor e nell'anteprima, per non interferire con la modifica.
- I widget video e mappa di Elementor producono iframe che il blocco automatico gestisce con i segnaposto.
- Livello z del banner configurabile, per non finire sotto i popup di Elementor Pro.

## 7. Plugin Accessibilità

### 7.1 Il pannello
- Si apre da un pulsante flottante (**[deciso]** attivo di default, posizione e dimensione a scelta) e/o da link con `#accessibilita`, una classe CSS, uno shortcode o il widget Elementor "Pulsante accessibilità".
- Strumenti, ciascuno attivabile o no nelle impostazioni:
  - Testo: dimensione (da 100% a 150% a passi di 10), spaziatura, interlinea, font leggibile (Atkinson Hyperlegible), font per dislessia (OpenDyslexic). Entrambi i font hanno licenza SIL OFL e sono inclusi nel plugin.
  - Colori: contrasto elevato, inversione, scala di grigi, saturazione ridotta.
  - Navigazione: sottolinea i link, cursore grande, guida di lettura (fascia che segue il puntatore).
  - Distrazioni: ferma le animazioni (anche video e GIF dove possibile), nascondi le immagini.
- Pulsante Ripristina. Link alla dichiarazione di accessibilità (URL nelle impostazioni, facoltativo).
- Le scelte si ricordano tra le pagine tramite `localStorage` (nessun cookie, nessun consenso richiesto). Opzione per non ricordarle.
- Gli effetti si applicano con classi sull'elemento `<html>` e CSS del plugin. Il pannello stesso è escluso dagli effetti che lo renderebbero inutilizzabile (per esempio l'inversione).
- **Dimensione del testo:** molti siti Elementor usano dimensioni in pixel, che non si ingrandiscono cambiando la dimensione di base. Il metodo per ingrandire il testo su questi siti è lasciato al progettista tecnico, con un requisito: deve funzionare su una pagina Elementor tipica, senza rompere l'impaginazione e senza rallentare la pagina.
- **Il pannello è accessibile:** uso completo da tastiera, Esc chiude e riporta il focus al pulsante, `aria-pressed` sugli strumenti, `aria-expanded` sul pulsante di apertura, annunci per i lettori di schermo, rispetto di "riduci movimento" del sistema. Obiettivo WCAG 2.2 AA per il pannello.

### 7.2 Correzioni automatiche
Attivabili una per una, applicate nel browser al caricamento della pagina:
- link "Salta al contenuto" (destinazione configurabile, default `main, #main, #content, [role=main]`);
- attributo `lang` della pagina se mancante;
- etichette per pulsanti e link che contengono solo un'icona (dal `title` o dal testo nascosto, se disponibili);
- titoli per gli iframe che non ne hanno;
- etichette per i campi dei form che ne sono privi (dal placeholder);
- avviso "si apre in una nuova finestra" per i link con `target="_blank"`;
- rimozione dei blocchi dello zoom nel meta viewport;
- rimozione di `tabindex` positivi;
- contorno di focus visibile per chi naviga da tastiera (opzionale, perché alcuni temi hanno già il loro).

### 7.3 Testi
- Avvertenza obbligatoria nell'admin: il plugin aiuta i visitatori ma non rende da solo il sito conforme alle norme di accessibilità.
- Nessun testo rivolto al visitatore afferma che il sito è "accessibile" o "conforme".

### 7.4 Elementor
- Widget "Pulsante accessibilità". Link `#accessibilita` utilizzabili ovunque.
- Pannello e correzioni disattivati nell'editor e nell'anteprima.

## 8. Test e consegna
- Test automatici della logica PHP (catalogo, riconoscimento degli script, anonimizzazione IP, revisione, esportazione CSV) e della logica JavaScript (stato del consenso, Consent Mode, attivazione degli script).
- Test nel browser su un WordPress locale: prima visita, accetta, rifiuta, X, preferenze, riapertura da link, segnaposto, blocco reale delle richieste di rete prima del consenso, cache di pagina simulata. Per l'accessibilità: ogni strumento, tastiera, lettore di schermo di base, scansione automatica (axe) del pannello.
- Prove con Elementor e Hello Elementor quando Elementor è disponibile nell'ambiente di test (vedi vincoli).
- Consegna: due zip installabili più i repository GitHub con le release.

## 9. Lasciato al progettista tecnico
- Struttura interna delle cartelle e delle classi, nomi delle funzioni, formato esatto dei dati salvati.
- Metodo di ingrandimento del testo (7.1), entro i requisiti indicati.
- Regole precise di riconoscimento di ogni servizio del catalogo.
- Limiti numerici dell'endpoint del registro (richieste per minuto).
- Strumenti di build e test, purché il plugin installato non richieda compilazione sul sito.
