# Changelog

Tutte le modifiche rilevanti di Jisshi sono documentate qui e nelle release GitHub.

## 0.8.0

- runtime Laravel 13 su PHP 8.4 e MySQL 8/MariaDB 10.6+, con routing/controller, Blade, Eloquent sulle tabelle esistenti, migrazione baseline idempotente, global scope tenant, coda/scheduler database e manutenzione senza worker permanente;
- moduli dominio separati per fondamenta, presentazione/identità, riferimenti ministeriali, pagine scuola, Gestioni, sicurezza account, piattaforma, azioni, backup/integrazioni e kernel applicativo, preservando URL, API v1, interfaccia, PWA, sessioni, MFA/passkey, impersonificazione e backup;
- pacchetto shared hosting precompilato con `composer.lock`, vendor production, SBOM/licenze, manifest SHA-256, bootstrap `index.php` unico file manuale, staging, backup file, aggiornamento riprendibile e rollback verso file precedenti;
- requisito PHP aggiornato a 8.4; configurazione, storage e database esistenti preservati durante aggiornamento.

## 0.7.0

- decisione architetturale e piano incrementale di migrazione a Laravel 13 su PHP 8.4, MySQL 8 e Bootstrap 5.3, con pacchetto precompilato per hosting condiviso, preservazione di dati/API/interfaccia/PWA e test di equivalenza; il runtime di questa release resta il monolite PHP corrente;

- accesso superadmin a tutte le aree e funzioni di ogni scuola attiva tramite selettore esplicito scuola/ruolo/contesto, banner persistente, autorizzazioni lato server, isolamento tenant, conferme per azioni sensibili e audit completo;
- impersonificazione sicura con selezione utente/scuola/ruolo, motivo obbligatorio, durata limitata, banner persistente, uscita immediata, scadenza automatica, audit inizio/fine/azioni, divieto per altri superadmin e blocco di password/MFA/passkey e azioni sensibili o distruttive;
- backend gestione utenti globale e per scuola: ricerca, filtri, paginazione, dettaglio identità/membership/ruoli/plessi/classi/relazioni, inviti, attivazione/sospensione, reset sicuro, MFA/passkey/sessioni, azioni massive, import/export controllato, qualità duplicati e audit in aree tematiche light.

## 0.6.0

- checklist operative obbligatorie per area Gestioni con percentuale, elementi mancanti, modelli applicabili, snapshot destinatari comunicazioni, piano rate pagamenti, export CSV elementi e controlli quorum, capacità servizi, feedback didattica, mandati contabili e immutabilità protocollo registrato;
- whistleblowing riservato con checklist segnalazione/istruttoria, versionamento documenti per nome con checksum, coda notifiche generiche push/email predisposta e ordinamento graduatorie per punteggio;
- diagnostica hosting superadmin esportabile senza segreti, con limiti esterni dichiarati per penetration test, hosting reali e accreditamenti;

- correzione Cerca e precompila: conservazione area Scuole, normalizzazione codice, ricerca sede/istituto principale, precompilazione indirizzo/CAP da tabelle normalizzate e messaggi distinti per riferimenti assenti/codice non trovato con fallback manuale;
- interfaccia light strutturata: superfici chiare, tipografia di sistema, gerarchia pulita, spazi generosi, bordi sottili, raggi morbidi, ombre minime, controlli coerenti, navigazione aree tematiche, mobile/PWA e tema scuro di sistema;
- elementi verticali Gestioni per area: prove/esiti, obiettivi/misure, destinatari, consegne/feedback, ore PCTO, presenze/autorizzazioni, rate/pagamenti parziali, eventi PEC/conservazione, presenze/delibere/votazioni, assenze/supplenze, impegni/mandati/riconciliazioni; riepiloghi completati, validazioni importi/ore, audit e backup tenant/piattaforma;
- controlli verticali Gestioni: numerazione protocollo sequenziale alla registrazione, ricevuta pagamenti numerata, ore/formazione sicurezza PCTO, autorizzazione uscite, quorum/delibera organi, esito prima pubblicazione esami, soggetti autorizzati inclusione, programmazione comunicazioni, fattura prima pagamento contabile, validazione CIG/CUP, collegamento persona e prevenzione sovrapposizioni personale, separazione dei compiti in approvazione;
- contesto interfaccia con scuola, ruolo, plesso o ambito intera scuola e anno scolastico visibili in topbar.

## 0.5.0

- include la linea 0.4.1 non pubblicata separatamente: fonti ministeriali con avanzamento automatico, Aggiorna tutto, consultazione superadmin e automazione notturna;

- Gestioni: workflow sequenziali, collegamenti strutturati, campi specifici per area, dettaglio record, partecipanti, presa visione/firma elettronica semplice, allegati protetti con checksum e storico eventi;
- area libri di testo, biblioteca e comodato;
- visibilità pubblicata limitata a studente/classe autorizzati e inclusione riservata;
- export CSV gestioni controllato e audit download documenti;
- passkey/WebAuthn ES256/RS256 con verifica challenge, origine, dominio, firma e contatore; codici recupero monouso e sessioni revocabili;
- PWA installabile con manifest, icone locali, scorciatoie, service worker versionato, cache solo asset statici, offline senza dati autenticati, aggiornamento controllato e notifiche predisposte con testi generici;
- tema chiaro/scuro/sistema e controlli accessibilità rafforzati;
- API v1 sola lettura con OpenAPI, paginazione/filtri, scope, scadenza token, revoca e rate limit; report aggregati e webhook HTTPS firmati HMAC con coda/retry e payload minimi;
- archivio backup unico con contenuto allegati gestionali verificato, verifica archivio senza ripristino, registro operazioni, politica retention/RPO/RTO e postura sicurezza/hosting;
- ricerca globale limitata a tenant/ruolo/visibilità, scadenze in dashboard, breadcrumb e aree tematiche rafforzate;
- matrice normativa con registro fonti datato, ID requisito, stati, responsabilità e criteri di accettazione per area;
- rafforzamento MFA con rate limit sui tentativi codice, anti-replay TOTP e re-autenticazione password per generazione/attivazione/disattivazione;
- staging anteprime, snapshot rollback tenant e snapshot pre-ripristino piattaforma cifrati a riposo; conferma forte uniforme per ripristino completo; PBKDF2 backup a 600.000 iterazioni con lettura archivi precedenti;
- payload integrazioni in coda cifrato, ISBN validato e prevenzione doppio prestito/comodato stessa copia; header inoltrati accettati solo con proxy fidato configurato.

## 0.4.1

- elaborazione fonti ministeriali a blocchi con avanzamento automatico dopo un solo avvio: loop server-side entro budget sicuro, polling interfaccia con percentuale/record/tempo, ripresa tramite cron hosting, cron-job.org, manutenzione opportunistica o sessione, lock anti-duplicazione e stato persistente;
- controlli espliciti Pausa, Annulla e Riprova/Riprendi, senza pulsante di continuazione ripetuta;
- pulsante Aggiorna tutto: coda sequenziale automatica di tutte le fonti precompilate, avanzamento complessivo e per dataset, dataset invariati saltati tramite metadati/ETag, errori isolati, riepilogo finale con delta/errori/rollback, pausa/annullamento globali;
- consultazione superadmin di dataset, versioni, provenienza, licenza, checksum, record, delta ed errori; ricerca, filtri e paginazione record normalizzati, dettaglio con relazioni istituto principale/plessi e versioni, storico importazioni/rollback ed export CSV controllato senza dati personali;
- automazione notturna con cron attivo e finestra configurabile per fonti ministeriali; politica aggiornamento applicativo solo avviso/automatico/disattivato, con aggiornamento automatico solo se esplicitamente abilitato, backup pre-update, verifica SHA-256/manifest, rollback e audit; senza cron restano avviso e avvio manuale o automatico in sessione.

## 0.4.0

- area Gestioni con moduli tenant per segreteria/fascicoli, scrutini/esami/certificazioni, inclusione PEI/PDP/GLO, comunicazioni, didattica, PCTO/orientamento, servizi, pagamenti/rette, protocollo/documenti, organi collegiali, personale, contabilità/inventario, report/API;
- workflow e stati specifici, visibilità controllata, ricerca, scadenze, importi, riferimenti e audit;
- API sola lettura con token hashati e tenant vincolato;
- MFA TOTP con segreto cifrato e verifica al login;
- matrice normativa operativa con requisiti verificabili, senza dichiarazioni di conformità o accreditamento;
- include correzioni fonti ministeriali, archivio backup unico con ripristino selettivo per codice meccanografico e integrazioni predisposte della linea 0.3.1.

## 0.3.1

### Fonti ministeriali

- corretta la risoluzione degli URL di download del catalogo ufficiale: una pagina HTML restituita al posto del dataset non viene più interpretata come XML;
- JSON ufficiale formato preferito per le fonti ministeriali, con fallback CSV/XML solo se JSON è assente o non valido; interfaccia mostra formato scelto e motivo del fallback;
- download streaming con compressione HTTP, ETag/Last-Modified, ripresa tramite file parziale quando supportata e controllo metadati prima del download;
- parsing streaming JSON-LD/CSV/XML, elaborazione a blocchi riprendibile tramite manutenzione con o senza cron, limiti di memoria/tempo e pulizia staging;
- importazione in tabelle normalizzate versionate con provenienza, fonte, licenza, data, checksum, chiavi naturali ministeriali, relazioni istituzione-plesso-ordine-indirizzo e indici di lookup;
- snapshot locale compatto nelle tabelle normalizzate, delta per record nuovi/modificati/rimossi, anteprima aggregata, applicazione atomica e rollback; archivi grezzi solo in staging temporaneo e rimossi dopo l’applicazione;
- messaggi di errore specifici per origine, formato, schema, dimensione e download;
- librerie locali Bootstrap 5.3.9 e Bootstrap Icons 1.13.2, versioni stabili supportate verificate.

## 0.3.0

### Percorsi, plessi e riferimenti ministeriali

- percorsi presenti nell’istituto selezionabili in modo multiplo con menu accessibile a checkbox/chips e salvataggio strutturato;
- plessi come entità collegate: prima sede creata con la scuola, flag di plesso principale univoco, cambio controllato con audit/storico e creazione guidata se assente;
- sezioni selezionabili A–Z con anteprima classi anno × sezione e prevenzione duplicati; sezioni speciali/numeriche gestibili come eccezione;
- riferimenti ministeriali precompilati dal Portale unico dei dati della scuola: modalità solo avviso/automatica/disattivata, controllo periodico con o senza cron, download HTTPS da host ufficiali, staging, verifica licenza/schema/checksum, anteprima differenze, applicazione atomica e rollback;
- migrazione idempotente dai campi testuali percorsi/plessi, compatibilità demo, backup/ripristino e import/export;
- selettore contesto superadmin con piattaforma, tutte le scuole reali e demo distinte per stato; selezione scuola reale in gestione piattaforma senza accesso automatico ai dati didattici;
- controlli di modulo omologati per altezza, padding, tipografia, focus, stati disabilitati/errore e target touch; tema scuro di sistema;
- controllo giornaliero nuova versione Jisshi da GitHub ufficiale con banner superadmin, note di rilascio, impatto, backup/rollback, aggiorna ora e ricorda più tardi;
- scrutini e pagelle: periodi di valutazione, generazione bozze per classe da valutazioni pubblicate e assenze, proposte per materia, competenze, esito, comportamento, giudizio globale, approvazione e pubblicazione controllata;
- backup completo piattaforma e backup selettivo per singola scuola con manifest, conteggi, checksum, cifratura opzionale AES-256-GCM, anteprima, conferma forte, mapping relazioni, snapshot pre-ripristino e isolamento degli altri tenant;
- librerie locali mantenute alle versioni stabili supportate Bootstrap 5.3.9 e Bootstrap Icons 1.13.2.

## 0.2.0

### Anagrafiche, relazioni e configurazione

- plessi, anni scolastici, persone, iscrizioni e storico relazioni strutturati;
- classi/gruppi con plesso, anno, sezione, capienza, coordinatore e stato;
- configurazione guidata per ordine e tipologia, sezioni con pulsanti lettera, generazione classi anno × sezione, materie e indirizzi/opzioni ereditati;
- studenti, famiglie, tutori multipli, delegati, personale e assegnazioni con validità temporale e permessi;
- ricerca, filtri, paginazione, schede, azioni massive, trasferimenti, promozioni e report qualità dati;
- inviti account monouso senza password temporanee conosciute dalla segreteria;
- import CSV con anteprima, validazione, duplicati, errori e conferma; export ampliato e protetto da formule;
- snapshot ministeriali locali JSON/XML/CSV con fonte, licenza, versione, data e SHA-256; lookup codice meccanografico e precompilazione verificabile;
- migrazioni additive/idempotenti da 0.1.2, backup/restore aggiornati e isolamento tenant/plesso rafforzato;
- Bootstrap aggiornato a 5.3.9 e Bootstrap Icons a 1.13.2, asset locali con licenze MIT incluse.

## 0.1.2

### Correzione interfaccia

- corretta la Content Security Policy applicativa: i fogli di stile locali Bootstrap e Jisshi sono ora consentiti con `style-src 'self'`;
- rimossa l'autorizzazione agli stili inline nella CSP applicativa;
- URL di CSS, JavaScript e sprite icone versionati con la versione applicativa, per evitare cache obsolete dopo l'aggiornamento;
- aggiunti controlli automatici di regressione sulla direttiva degli stili, sull'header CSP in risposta e sugli asset presenti e serviti dopo l'aggiornamento.

## 0.1.1

### Interfaccia

- design system professionale, semplice e maturo basato su Bootstrap 5.3.8 e Bootstrap Icons locali;
- shell con navigazione laterale desktop, barra contestuale e navigazione mobile inferiore;
- installer, bootstrap e accesso con layout guidato coerente;
- dashboard, piattaforma, registro, tabelle, moduli e stati vuoti riorganizzati per gerarchia e leggibilità;
- appello con controlli di presenza espliciti e accessibili;
- focus visibile, collegamento di salto al contenuto, etichette ARIA e target touch adeguati.

## 0.1.0

### Installazione e piattaforma

- bootstrap `index.php` per installazione e aggiornamento su hosting condiviso PHP/MySQL;
- download del pacchetto applicativo ufficiale da GitHub Releases, verifica SHA-256 e manifest con hash di ogni file, estrazione in staging protetto e installazione di `app/`, `public/` e `docs/`;
- fallback manuale con ZIP e SHA-256 quando l'hosting blocca le connessioni HTTPS in uscita;
- aggiornamenti avviati dal superadmin con lock anti-concorrenza, backup dei file precedenti, stato riprendibile, rollback e preservazione di configurazione, storage e database;
- piattaforma inizialmente vuota con superadmin globale, senza scuole o dati demo automatici;
- creazione, modifica, sospensione, riattivazione e archiviazione delle scuole riservate al superadmin;
- scuola demo creata solo tramite azione esplicita, con rimozione controllata;
- manutenzione con cron dell'hosting, cron-job.org o senza cron.

### Funzioni

- identità unica, membership multi-scuola e ruoli separati per tenant;
- classi, materie, studenti, utenti e assegnazioni essenziali;
- registro docente con appello, argomenti, compiti, note e firma lezione;
- valutazioni con pubblicazione controllata;
- area studente e famiglia;
- comunicazioni, presa visione, giustificazioni e colloqui;
- importazione ed esportazione CSV studenti;
- backup JSON, ripristino, audit e code MySQL;
- interfacce responsive e PWA con Bootstrap e asset locali.

### Sicurezza e test

- security headers e Content Security Policy con nonce;
- sessioni con cookie protetti, timeout, rigenerazione e protezione CSRF;
- login con rate limiting persistente, messaggi generici e policy per le password;
- autorizzazioni per piattaforma, tenant, ruolo, classe e materia;
- validazione di installer e input, limiti per importazione e ripristino, whitelist per backup e protezione dall'iniezione di formule CSV;
- protezione da path traversal, symlink, file eseguibili inattesi, sovrascrittura di configurazione/storage e host di download non ufficiali;
- suite automatica `php tests/run.php` con **120 controlli** statici e di integrazione HTTP/MySQL.

### Documentazione

- architettura, modello dati, ruoli e permessi;
- installazione e aggiornamento su hosting condiviso;
- sicurezza, privacy, accessibilità e criteri di verifica;
- perimetro funzionale, roadmap e attività pianificate.
