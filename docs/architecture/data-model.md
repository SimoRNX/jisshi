# Modello dati iniziale

## Database MySQL dell'installazione

Un'installazione su hosting condiviso usa un solo database MySQL. Le tabelle centrali e quelle dei tenant convivono nello stesso database, con prefisso configurabile per coesistere con altre applicazioni.

### Tabelle centrali

- `identities`: identificativo globale e stato;
- `auth_methods`: metodi di accesso, senza segreti in chiaro;
- `tenants`: istituzione, codice pubblico, stato e configurazione;
- `memberships`: identità, tenant, stato e periodo di validità;
- `devices`: dispositivi per notifiche, con dati minimi;
- `jobs` e `scheduled_tasks`: code e manutenzione con o senza cron;

### Tabelle tenant

Ogni risorsa scolastica contiene `tenant_id` e relazioni composte che includono il tenant:

- istituzione, plessi, anni scolastici, periodi e calendari;
- persone locali, studenti, tutori, docenti e personale;
- classi, sezioni, gruppi, materie, aule e assegnazioni;
- iscrizioni, trasferimenti e fascicoli;
- orari, lezioni, presenze, giustificazioni e note;
- valutazioni, scrutini, documenti di valutazione ed esami;
- comunicazioni, colloqui, autorizzazioni e questionari;
- documenti, protocollo, firme e conservazione;
- servizi, rette, pagamenti e fatture;
- personale, presenze, assenze e incarichi;
- contabilità, inventario e magazzino;
- audit, eventi, importazioni ed esportazioni.

## Regole comuni

- contesto tenant determinato lato server dalla membership;
- nessuna query di dominio senza filtro tenant;
- chiavi univoche e foreign key composte con `tenant_id`;
- identificativi non sequenziali esposti nelle API;
- date e orari con fuso esplicito;
- storico delle modifiche per atti e dati rilevanti;
- migrazioni a blocchi e riprendibili su shared hosting;
- esportazione e backup logico per tenant in formati aperti;
- test automatici di accesso incrociato e relazioni tra tenant.

## Tabelle piattaforma

- `platform_roles(identity_id, role, created_at)`: ruoli globali; attualmente `superadmin`. Separata dalle membership tenant.
- `tenants.status`: `active`, `suspended`, `archived`.
- `tenants.is_demo`: distingue scuole demo rimovibili dalle scuole reali.
- `tenant_levels`: percorsi presenti nell’istituto come relazioni strutturate; `tenants.levels` e `tenants.campuses` restano riepiloghi compatibili generati dalle relazioni.
- `campuses.is_primary`: un solo plesso principale per istituzione, garantito anche da chiave univoca su colonna generata; cambio registrato in storico/audit.
- `identities.is_demo`: account dimostrativi rimovibili solo se senza membership residue e senza ruolo piattaforma.

Backup completo e restore includono `platform_roles` e le nuove colonne, con whitelist tabelle/colonne. Restore di backup con schema precedente: le colonne mancanti usano i default e la migrazione successiva promuove/ricrea il superadmin in modo controllato.
