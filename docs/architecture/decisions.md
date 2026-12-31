# Architettura e vincoli tecnici

## ADR-001 — Monolite modulare PHP

un'applicazione principale con moduli e confini espliciti.  

## ADR-002 — MySQL e tenant logici

MySQL/MariaDB; un database nell'installazione condivisa, `tenant_id` e vincoli composti su tutte le risorse. In installazioni dedicate è possibile un database per istituzione o gruppo.  

## ADR-003 — Un solo `index.php` da caricare

l'utente carica solo `index.php`. Il bootstrap scarica/verifica/estrae il pacchetto applicativo separato e gestisce aggiornamenti/recupero; l'app crea database/piattaforma vuota/superadmin. Vedi ADR-004.  

## ADR-004 — Cron opzionale, mai indispensabile

code e schedulazione MySQL attivabili da cron hosting, cron-job.org, pulsante manuale o richieste web/API. Lavori a blocchi, blocchi anti-duplicazione e idempotenza.  

## ADR-005 — Identità separata dai dati scolastici

identità e membership sono separate dai dati didattici; un servizio centrale opzionale collega installazioni diverse senza ricevere voti, assenze o documenti.  

## ADR-006 — API-first e OpenAPI

web, PWA e app usano API versionate e documentate.  

## ADR-007 — Eventi interni con outbox

le operazioni importanti registrano eventi nella stessa transazione e li elaborano tramite coda MySQL.  

## ADR-008 — File protetti locali o object storage

su shared hosting file in cartelle protette e download tramite PHP; object storage opzionale in installazioni dedicate.  

## ADR-009 — Nessun accesso ordinario ai dati tenant

gli amministratori della piattaforma non leggono ordinariamente dati didattici. L'accesso tecnico eccezionale richiede approvazione, scadenza, motivo e audit visibile alla scuola.

## ADR-010 — Dati sintetici in sviluppo

sviluppo, demo e test usano solo dati inventati. Dati reali non entrano in repository, ticket, log o ambienti non approvati.

## ADR-011 — Migrazione incrementale a Laravel

Laravel 13 su PHP 8.4, MySQL 8 e Bootstrap 5.3 è la direzione architetturale approvata. L'adozione avviene per fasi con pacchetto precompilato, bootstrap `index.php`, preservazione di dati/API/interfaccia/PWA e test di equivalenza. Il runtime corrente resta PHP senza framework finché il cutover non è verificato. Dettaglio: [Migrazione a Laravel](laravel-migration.md).
