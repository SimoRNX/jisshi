# Changelog

Tutte le modifiche rilevanti di Jisshi saranno documentate qui e nelle release GitHub.

## Non rilasciato — 0.2.0

### Architettura bootstrap e pacchetto applicativo

- `index.php` è ora solo un **bootstrap installer/updater**: non contiene più tutta l'applicazione;
- il bootstrap scarica l'ultima release ufficiale da GitHub (`SimoRNX/jisshi`), verifica SHA-256 dello ZIP e manifest con hash di ogni file, estrae in staging protetto e installa `app/`, `public/` e `docs/` su shared hosting senza shell, Composer, Node o cron obbligatorio;
- aggiornamenti avviati dal superadmin con lock anti-concorrenza, backup dei file precedenti, stato riprendibile, rollback automatico/manuale e preservazione di `jisshi-config.php`, `jisshi-storage/` e database;
- fallback manuale con upload ZIP + SHA-256 se l'hosting blocca HTTPS in uscita; messaggi chiari se manca ZipArchive e procedura di estrazione dal file manager;
- protezione da path traversal, symlink, file eseguibili inattesi, sovrascrittura config/storage, pacchetti troppo grandi e host di download non ufficiali;
- compatibilità con installazioni monofile 0.1.0/0.1.1: configurazione, storage e dati restano, l'amministratore installatore viene promosso a superadmin dalle migrazioni;
- applicazione separata in `app/application.php`, CSS/JS in `public/assets/`, **Bootstrap 5.3.8** e sprite **Bootstrap Icons** locali senza CDN, design system Jisshi leggero/moderno sopra Bootstrap;
- builder release `tools/build-release.php` per ZIP + `.sha256` con manifest verificabile.

## Non rilasciato — 0.1.1

### Corretto

- l'installer non crea più un istituto/scuola né dati demo: crea una **piattaforma vuota** con schema, impostazioni, manutenzione/cron e un account globale **superadmin**;
- le scuole/tenant sono creabili, modificabili, sospendibili, riattivabili e archiviabili **solo dal superadmin**;
- la scuola demo viene creata solo con l'azione esplicita **Installa scuola demo**, è idempotente e rimovibile dal superadmin con conferma forte;
- backup completo, ripristino, token cron e manutenzione globale sono riservati al superadmin; l'amministratore scuola conserva import/export e audit della propria scuola;
- migrazione automatica/idempotente da v0.1.0 senza perdita dati: l'amministratore installatore viene promosso a superadmin e l'eventuale demo esistente viene marcata come demo.

### Interfaccia

- restyling più leggero e moderno: topbar chiara, navigazione a pillole, card leggere, spaziatura ampia, installer essenziale, empty state “Piattaforma vuota”, responsive/PWA e target touch adeguati;
- sezione **Sistema e aggiornamenti** per il superadmin con versione, stato migrazioni e istruzioni sintetiche.

### Documentazione e test

- guida [Come aggiornare Jisshi](docs/operations/updating.md) aggiornata al bootstrap: backup, download GitHub o ZIP manuale, checksum/manifest, staging, conservazione di `jisshi-config.php`, `jisshi-storage/` e database, migrazioni, verifiche e rollback;
- suite automatica aggiornata a **120 controlli**: piattaforma vuota, superadmin, creazione/sospensione scuola, demo esplicita/idempotente/rimovibile, isolamento tenant, backup/restore, migrazione da schema 0.1.0 e controlli strutturali UI.

> La release **v0.1.0** pubblicata aveva il vecchio comportamento dell'installer. Questa correzione richiede la nuova versione/PR e non modifica retroattivamente v0.1.0.

## 0.1.0

### Aggiunto

- installatore guidato in un unico `index.php` per hosting condiviso PHP/MySQL;
- manutenzione con cron hosting, cron-job.org o senza cron;
- identità unica, membership multi-scuola e ruoli separati per tenant;
- classi, materie, studenti, utenti e assegnazioni essenziali;
- registro docente con appello, argomenti, compiti, note e firma lezione;
- valutazioni con pubblicazione controllata;
- area studente e famiglia;
- comunicazioni, presa visione, giustificazioni e colloqui;
- importazione CSV studenti;
- backup JSON, ripristino ed esportazione studenti;
- audit, code MySQL e interfacce responsive/PWA;
- due scuole dimostrative con dati inventati.

### Sicurezza e test

- security headers/CSP, sessioni rafforzate con timeout e rigenerazione, CSRF timing-safe;
- login con rate limiting persistente, messaggi generici, password policy e rehash;
- autorizzazioni più restrittive per tenant, docente, segreteria, backup, export, restore, audit e token cron;
- validazione installer/input, limiti import/restore, whitelist colonne backup e protezione formula injection CSV;
- errori generici senza dettagli tecnici e credenziali demo mostrate solo con demo attiva;
- suite `php tests/run.php` con test statici e integrazione HTTP/MariaDB.

### Documentazione

- perimetro funzionale e mappa dei moduli;
- architettura shared hosting e decisioni ADR;
- ruoli, permessi, threat model, privacy e conformità;
- design system, roadmap e attività pianificate;
- guida di prova della prima versione.
