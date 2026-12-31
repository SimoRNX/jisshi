# Migrazione a Laravel

## Stato

Il runtime rilasciato è un monolite modulare PHP senza framework applicativo. Laravel non è ancora adottato: nessuna parte della release corrente deve essere descritta come applicazione Laravel finché il front controller, le rotte e i moduli non sono eseguiti dal framework e verificati dai test di equivalenza.

La migrazione è approvata come direzione architetturale, con adozione incrementale e reversibile. Non è un riscrittura in un unico rilascio.

## Obiettivo e vincoli non negoziabili

- Laravel 13 su PHP 8.4 o superiore, MySQL 8.0 o MariaDB 10.6 o superiore, Bootstrap 5.3 con asset locali.
- Installazione su hosting condiviso caricando manualmente solo il bootstrap `index.php`.
- Nessun requisito di shell, Composer, Node.js, Docker, Redis, worker permanenti o cron sul server.
- Pacchetto di rilascio precompilato: `vendor/`, asset e cache applicative generate in CI, con `composer.lock`, licenze, checksum e manifest.
- Preservazione di dati, configurazione, storage, URL, API v1, interfaccia, PWA, backup e procedure di aggiornamento/rollback.
- Piattaforma inizialmente vuota, superadmin globale, tenant logici con `tenant_id`, isolamento e autorizzazioni lato server.
- Nessun dato personale in log, test, screenshot o pacchetti; asset esclusivamente locali.

Laravel 13 richiede PHP 8.3 o superiore e le estensioni Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, PDO, Session, Tokenizer e XML. Il requisito di progetto è PHP 8.4 o superiore, sopra il minimo del framework, per allineare runtime e supporto di sicurezza. Il passaggio alza quindi il requisito minimo corrente PHP 8.2: il bootstrap deve bloccare l'aggiornamento con messaggio chiaro e mantenere disponibile l'ultima release compatibile finché l'hosting non offre PHP 8.4.

## Librerie

Solo librerie indispensabili, aggiornate a versioni stabili supportate e compatibili, con licenza, checksum, provenienza e scansione vulnerabilità verificate a ogni release. Nessun pacchetto aggiuntivo è introdotto per comodità se Laravel, PHP o il codice esistente coprono il requisito. Dipendenze inutilizzate sono rimosse; asset Bootstrap 5.3 e icone restano locali, senza CDN, tracker, font remoti o analytics.

## Modello di distribuzione su hosting condiviso

Il bootstrap resta l'unico file caricato manualmente e l'unico ingresso pubblico. Offre wizard di installazione e updater guidato senza terminale: verifica requisiti, scarica o riceve lo ZIP ufficiale, verifica SHA-256 e manifest, crea backup, estrae in staging, esegue migrazioni a blocchi, verifica integrità e installa in modo atomico con rollback automatico o manuale.

Struttura target:

```text
public_html/
  index.php              bootstrap installer/updater + front controller
  public/assets/         asset locali pubblici
  jisshi-app/            applicazione Laravel e vendor, accesso web negato
  jisshi-storage/        storage, cache, log e backup, accesso web negato
  jisshi-config.php      configurazione protetta esistente
```

Se l'hosting consente una cartella fuori dal document root, `jisshi-app/` e `jisshi-storage/` devono essere collocati lì. In caso contrario il bootstrap crea regole di negazione per Apache e IIS e verifica via HTTP che configurazione, vendor, storage e file `.env` non siano leggibili. Senza `mod_rewrite`, le rotte devono funzionare anche con URL basati su `index.php`.

Il pacchetto è costruito in CI:

1. `composer install --no-dev --optimize-autoloader` da `composer.lock` verificato;
2. build asset senza CDN, tracker, font remoti o analytics;
3. generazione cache di configurazione, rotte, eventi e viste quando compatibili con i percorsi di installazione, altrimenti generazione in-process dal bootstrap senza shell;
4. rimozione di test, documentazione non necessaria e file di sviluppo da `vendor/` solo se supportata dai pacchetti;
5. inventario licenze, scansione vulnerabilità, SBOM e manifest SHA-256 di ogni file;
6. limiti verificati di dimensione ZIP, numero file, memoria e tempo di estrazione su hosting condiviso.

La configurazione esistente in `jisshi-config.php` resta la fonte protetta. Il bootstrap genera o aggiorna l'ambiente Laravel in storage protetto, preservando credenziali database, prefisso tabelle, chiavi e token. `APP_KEY` è generata una sola volta, mai ruotata automaticamente durante un aggiornamento e mai inclusa nel pacchetto o nei backup esportati senza cifratura.

Sessioni, cache e code usano MySQL o file protetti. La coda usa il driver database con elaborazione a blocchi da endpoint di manutenzione, cron hosting, cron-job.org, pulsante amministrativo o richieste web opportunistiche. Lo scheduler Laravel è invocato dallo stesso meccanismo; nessun worker permanente è richiesto.

## Strategia incrementale

### Fase 0 — Baseline di equivalenza

- Congelare schema, URL, API v1/OpenAPI, formati backup/export e comportamenti critici.
- Estendere la suite corrente con test HTTP caratterizzanti, snapshot sintetici di database e confronti di stato dopo operazioni rappresentative.
- Registrare budget di prestazioni, dimensione pacchetto e tempi su hosting condiviso simulato.

### Fase 1 — Scheletro e distribuzione

- Introdurre scheletro Laravel 13, Composer e struttura moduli senza sostituire il runtime corrente.
- Verificare bootstrap, pacchetto precompilato, installazione vuota, aggiornamento, rollback e funzionamento senza shell/Composer/cron/controllo document root.
- Mantenere il runtime corrente come percorso di rollback.

### Fase 2 — Dati e identità

- Modelli Eloquent e query builder sulle tabelle e colonne esistenti, senza rinomine iniziali.
- Migrazioni Laravel idempotenti che adottano lo schema esistente e registrano la baseline senza ricreare o perdere dati.
- Global scope tenant, policy, transazioni e vincoli composti verificati con test di accesso incrociato.
- Autenticazione, sessioni, CSRF, MFA, passkey, recupero account, contesto superadmin e impersonificazione con equivalenza funzionale e audit.

### Fase 3 — Interfaccia e API

- Rotte, controller e viste Blade preservando URL, testi, aree tematiche, controlli, tema, accessibilità e PWA.
- API v1 con contratto OpenAPI e test di compatibilità richiesta/risposta, autenticazione, scope, rate limit e webhook.
- Service worker e cache limitati ad asset statici locali, senza dati autenticati offline.

### Fase 4 — Moduli di dominio

- Migrazione modulo per modulo, prima letture poi scritture, con feature flag e confronto shadow su dati sintetici.
- Ordine: anagrafiche/relazioni, registro/valutazioni, comunicazioni/colloqui, Gestioni, riferimenti ministeriali, integrazioni, backup/ripristino.
- Ogni modulo è completo solo con autorizzazioni, audit, import/export, backup e test tenant equivalenti.

### Fase 5 — Cutover e rimozione legacy

- Aggiornamento da ultima release custom a prima release Laravel su copie sintetiche e installazioni di prova.
- Verifica backup pre-aggiornamento, migrazioni a blocchi riprendibili, integrità dati e rollback file/database.
- Periodo di equivalenza con runtime legacy ancora recuperabile; rimozione del codice custom solo dopo esito positivo e release successiva.

## Criteri di accettazione

La migrazione può essere dichiarata completa solo quando:

- installazione e aggiornamento riescono senza shell, Composer, Node.js, cron o controllo document root;
- piattaforma vuota, superadmin, scuole, demo esplicita e selettore contesto sono equivalenti;
- dati esistenti, password hash, MFA/passkey, sessioni revocabili, impersonificazione e audit sono preservati o migrati con procedura verificata;
- isolamento tenant e autorizzazioni superano test negativi di accesso incrociato;
- URL, API v1, PWA, backup/ripristino e aggiornamento/rollback superano test di equivalenza;
- pacchetto, vendor e dipendenze hanno licenze compatibili, checksum, provenienza e scansione vulnerabilità;
- prestazioni e limiti di estrazione sono accettabili su hosting condiviso simulato;
- documentazione e note di rilascio dichiarano requisito PHP 8.4 e percorso di rollback.

## Rischi principali

- Dimensione e numero file di `vendor/` possono superare limiti di estrazione o inode dell'hosting.
- Esposizione di `.env`, vendor o storage se il document root non è controllabile e le regole di negazione non sono efficaci.
- Cache di configurazione/rotte/viste con percorsi assoluti non portabili tra staging e installazione.
- Code e scheduler senza worker/cron richiedono budget rigorosi, idempotenza e ripresa.
- Aggiornamenti annuali major di Laravel e supporto PHP richiedono manutenzione programmata delle dipendenze.
- Differenze di sessione, CSRF, hashing, serializzazione o timezone possono rompere compatibilità se non coperte da test caratterizzanti.
