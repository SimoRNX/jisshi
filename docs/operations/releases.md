# Operazioni, installazione e rilasci

## Installazione

L'utente carica manualmente solo il bootstrap `index.php`. Il file verifica i requisiti, scarica o riceve il pacchetto ZIP ufficiale, verifica SHA-256/manifest, estrae `app/`/`public/`/`docs/` in staging e installa; poi l'applicazione crea piattaforma vuota e superadmin.

Non sono richiesti shell, Composer, Node.js, Docker, Redis, worker permanenti o cron.

## Manutenzione con o senza cron

Code e attività programmate sono salvate in MySQL. L'installatore propone cron dell'hosting se disponibile, configurazione guidata di cron-job.org ogni 5 minuti oppure funzionamento senza cron. In ogni caso manutenzione opportunistica durante le richieste e pulsante manuale restano attivi come fallback.

## Ambienti

- sviluppo locale con dati sintetici;
- anteprima per pull request;
- staging con dati sintetici;
- produzione su infrastruttura dedicata o shared hosting.

## Rilasci e aggiornamenti

- pacchetto completo con dipendenze e asset precompilati;
- SHA-256 e manifest verificati dal bootstrap `index.php` (firma crittografica futura);
- backup prima dell'aggiornamento;
- migrazioni MySQL a blocchi e riprendibili dopo timeout;
- manutenzione e rollback;
- versioni semantiche e note in italiano;
- aggiornamenti di sicurezza prioritari.

## Continuità

- backup cifrati e copie separate;
- ripristino per tenant provato periodicamente;
- monitoraggio disponibilità, code, errori e capacità;
- runbook per incidenti, integrazioni e manutenzione;
- limiti di shared hosting dichiarati e gestiti con lavori a blocchi.

## Aggiornamento installazioni esistenti

Ogni release deve includere il bootstrap `index.php`, `jisshi-<versione>.zip`, `jisshi-<versione>.zip.sha256` e documentare migrazioni/compatibilità/rollback. Per la release corrente gli asset sono `index.php`, `jisshi-0.8.0.zip` e `jisshi-0.8.0.zip.sha256`. Lo ZIP si costruisce con `php tools/build-release.php <versione>` e contiene bootstrap, `laravel/` con vendor production precompilato e SBOM, `public/`, `docs/` e manifest. Aggiornamento standard: backup completo, superadmin avvia bootstrap, download GitHub o ZIP manuale verificato, staging/backup file/rollback, conservazione config/storage/database, migrazioni idempotenti e verifiche. Guida: [Come aggiornare Jisshi](updating.md).
