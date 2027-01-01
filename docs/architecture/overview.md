# Architettura generale

## Requisito di installazione

Jisshi deve funzionare su **hosting condiviso PHP/MySQL**, senza shell, Composer, Node.js, Docker, Redis, worker permanenti o cron job configurabili. L'utente carica manualmente solo il bootstrap `index.php`, che scarica/verifica/estrae il pacchetto applicativo GitHub e gestisce aggiornamenti/rollback; applicazione e asset sono file separati.

Il dettaglio è in [Installazione su hosting condiviso](shared-hosting.md).

## Struttura applicativa

Jisshi è un **monolite modulare Laravel 13** in PHP 8.4, distribuito come pacchetto completo con asset già inclusi. I moduli hanno confini, permessi e test propri.

## Stack

- PHP 8.4 o superiore;
- MySQL 8.0 o MariaDB 10.6 o superiore tramite PDO;
- applicazione PHP con Bootstrap 5 e asset locali;
- interfaccia web con asset precompilati, senza build sul server;
- API versionate per web, PWA, app e integrazioni;
- OpenAPI come contratto delle API;
- file locali protetti su shared hosting, object storage opzionale in installazioni dedicate;
- code, cache, sessioni e schedulazione su MySQL o file;
- GitHub Actions per test e controlli di sicurezza.


## Multitenancy

- un tenant per istituzione scolastica;
- un solo database MySQL nell'installazione condivisa;
- `tenant_id`, vincoli composti e policy su tutte le risorse;
- file, chiavi, code, log, audit, backup ed esportazioni separati logicamente per tenant;
- in installazioni dedicate, possibilità di database separato per istituzione o gruppo;
- test automatici di accesso incrociato tra tenant.

Il codice meccanografico identifica l'istituzione o il plesso, ma non autorizza l'accesso. L'abilitazione richiede invito, codice monouso, QR code o approvazione della scuola.

## Identità unica

Tre concetti restano separati:

1. **Identità globale:** persona autenticata;
2. **Membership:** relazione verificata con un'istituzione;
3. **Ruolo:** permessi validi solo in quel tenant e contesto.

La stessa persona può essere docente in una scuola, genitore in un'altra e genitore di più figli in istituzioni diverse. L'interfaccia deve mostrare sempre scuola, plesso, ruolo e studente selezionati.

Un servizio di identità/directory opzionale può collegare installazioni diverse senza ricevere dati didattici. Ogni installazione può funzionare anche con identità locali.

## Manutenzione con o senza cron

Code e attività programmate sono persistite in MySQL. Possono essere attivate da cron dell'hosting, da cron-job.org tramite endpoint HTTPS, dal pulsante amministrativo o opportunisticamente durante le richieste. Nessuna modalità è indispensabile e la manutenzione opportunistica resta sempre come fallback.

## Integrazioni

Ogni integrazione esterna passa da un adattatore dedicato con credenziali per tenant, idempotenza, ritentativi, registro trasmissioni, errori visibili e disattivazione senza bloccare il registro.

## Piattaforma, tenant e superadmin

L'installazione parte da una **piattaforma vuota**: un solo database MySQL, schema/settings/manutenzione e un superadmin globale in `platform_roles`. I tenant/scuole nascono dopo, solo per azione del superadmin, con stato `active`, `suspended` o `archived` e flag `is_demo`.

Il contesto tenant continua a essere determinato lato server dalla membership attiva. Scuole sospese/archiviate non sono selezionabili dagli utenti tenant. Il superadmin gestisce tenant e sistema senza membership automatica nelle scuole.

Migrazione da schema precedente: `create_schema()` applica migrazioni idempotenti, aggiunge `platform_roles` e colonne tenant/identità mancanti, marca l'eventuale demo esistente e promuove a superadmin l'identità dell'audit `installed` (in alternativa il primo amministratore scuola) senza duplicazioni o perdita dati.

## Requisiti funzionali e normativi

Le specifiche dei moduli descrivono le funzioni realizzate o pianificate e i requisiti applicabili a ciascuna funzione:

- fonte normativa o istituzionale e ambito di applicazione;
- soggetti, ruoli, responsabilità e separazione dei compiti;
- scadenze, stati del procedimento, eccezioni e casi limite;
- documenti ed evidenze prodotti, firme, presa visione, protocollo e notifiche;
- conservazione, archiviazione, esportazione e cancellazione;
- privacy/GDPR, minimizzazione, sicurezza, audit trail e accessibilità;
- integrazioni ministeriali o esterne;
- differenze per scuole statali, paritarie e private e per ordine di scuola;
- criteri di accettazione e test per adempimenti, eccezioni, audit ed evidenze documentali.

Lo stato di ogni funzione è indicato come disponibile, in anteprima, in sviluppo, pianificata o fornita tramite integrazione.
