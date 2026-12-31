# Jisshi 0.1.0 — Prima versione utilizzabile

## Obiettivo

La prima fase di sviluppo deve produrre una versione realmente utilizzabile, non solo documenti o schermate statiche. Deve poter essere installata su hosting condiviso PHP/MySQL tramite bootstrap `index.php` che scarica il pacchetto applicativo separato e completare il percorso quotidiano segreteria → docente → studente/famiglia con dati inventati o in una sperimentazione controllata.

Le funzioni non incluse sono elencate nella sezione “Non incluso nella 0.1.0”.

## Incluso

### Installazione e piattaforma

- bootstrap installer/updater `index.php` + installer applicativo guidato nel pacchetto;
- verifica PHP, MySQL, estensioni, permessi e HTTPS;
- creazione database, tabelle, cartelle protette e superadmin piattaforma;
- piattaforma inizialmente vuota, senza scuole o dati demo automatici;
- creazione, modifica, sospensione, riattivazione e archiviazione delle scuole riservate al superadmin;
- scuola demo creata solo tramite azione esplicita del superadmin;
- scelta cron hosting, cron-job.org o nessun cron;
- aggiornamento e recupero predisposti;
- login sicuro, ruoli e permessi;
- uno o più tenant con isolamento verificato;
- selettore scuola/ruolo;
- audit, backup, export e ripristino;
- interfaccia responsive e PWA installabile.

### Segreteria

- istituzione, plessi, anno scolastico e periodi;
- classi, materie, aule e calendario;
- docenti, studenti, genitori/tutori e deleghe;
- assegnazione docenti a classi e materie;
- importazione CSV guidata;
- inviti e attivazione account;
- dashboard e report essenziali.

### Docente

- orario personale e lezioni del giorno;
- firma lezione;
- appello, assenze, ritardi e uscite;
- argomenti svolti e compiti;
- note e annotazioni;
- valutazioni con pubblicazione controllata;
- comunicazioni alla classe;
- colloqui.

### Studente e famiglia

- area personale multi-scuola;
- orario, compiti e argomenti;
- presenze e giustificazioni;
- valutazioni pubblicate;
- comunicazioni e presa visione;
- prenotazione colloqui;
- notifiche web/PWA.

## Criteri di accettazione

La versione è utilizzabile solo se:

1. si installa caricando manualmente solo il bootstrap `index.php` su hosting condiviso PHP/MySQL; il pacchetto applicativo viene scaricato/verificato da GitHub;
2. funziona senza cron e con cron-job.org;
3. il superadmin crea la scuola e l'amministratore scolastico configura classi, docenti, studenti e famiglie;
4. un docente completa appello, lezione, compito e valutazione;
5. famiglia e studente vedono solo i dati autorizzati;
6. un genitore con figli in due scuole usa un unico accesso;
7. nessun utente accede ai dati di un altro tenant;
8. import, export, backup e ripristino sono provati;
9. interfacce principali sono utilizzabili da telefono e desktop;
10. test automatici coprono permessi, isolamento e percorsi critici.

## Non incluso nella 0.1.0

Scrutini completi, pagelle, PEI/PDP, protocollo, conservazione, rette/PagoPA, mensa, trasporto, personale, contabilità, integrazioni SIDI/SPID-CIE complete e app native sugli store. Sono elencati nella roadmap come funzioni pianificate.

## Uso con dati reali

La 0.1.0 sarà prima provata con dati inventati. L'uso con dati reali di minori richiederà verifiche di sicurezza, privacy, backup, contratti e responsabilità operative adeguate al contesto della scuola.

## Piattaforma e scuole

L'installer crea una piattaforma vuota con superadmin. Scuole e demo sono create successivamente solo dal superadmin; l'amministratore scolastico opera esclusivamente nel tenant assegnato. Installazione e aggiornamento: [Come installare e aggiornare Jisshi](../operations/updating.md).
