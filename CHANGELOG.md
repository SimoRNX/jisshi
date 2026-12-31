# Changelog

Tutte le modifiche rilevanti di Jisshi sono documentate qui e nelle release GitHub.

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
