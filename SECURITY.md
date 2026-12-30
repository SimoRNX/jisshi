# Sicurezza

Non pubblicare vulnerabilità, credenziali o dati personali nelle issue pubbliche.

Prima del lancio pubblico sarà indicato un canale privato per le segnalazioni di sicurezza, con tempi di presa in carico e regole di divulgazione coordinata.

In sviluppo e demo sono ammessi solo dati sintetici.

## Controlli e test

I controlli tecnici e la suite automatica sono documentati in [Sicurezza e test automatici](docs/security/testing.md). Eseguire `php tests/run.php` prima di proporre modifiche che toccano autenticazione, ruoli, tenant, import/export, backup o manutenzione.

Questi controlli supportano la preparazione ad audit, ma non garantiscono conformità GDPR o certificazione ISO/IEC 27001.
