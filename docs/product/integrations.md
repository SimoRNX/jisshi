# Integrazioni esterne

Jisshi predispone adapter per SIDI/Anagrafe Nazionale Studenti, Gateway Identità SPID/CIE/eIDAS, Pago in Rete/pagoPA, PEC, firma elettronica, conservazione digitale, Sistema di Interscambio, ANPR/PDND, Google Workspace, Microsoft 365 e Moodle.

## Stato e attivazione

- Ogni adapter dichiara scopo, tipologie di scuola abilitabili, campi di configurazione, checklist di accreditamento, documenti richiesti e fallback manuale/export.
- Gli ambienti disponibili sono mock locale, sandbox/test esterno e produzione.
- La produzione resta subordinata ad accreditamenti, contratti, credenziali, verifiche e documenti completati.
- Nessuna integrazione è dichiarata conforme o accreditata senza evidenze esterne verificabili.
- In assenza dei requisiti esterni sono disponibili solo mock, validazione tracciati e fallback manuali/export.

## Configurazione e sicurezza

- Configurazione guidata nell'area piattaforma **Integrazioni**, riservata al superadmin.
- Credenziali e segreti cifrati con AES-256-GCM tramite chiave applicativa, mai mostrati in chiaro e assenti da audit/log.
- Feature flag per tipologia scuola: statale, paritaria, privata.
- Validazione locale dei tracciati prima dell'accodamento.
- Code con retry tramite manutenzione con cron, cron-job.org o senza cron; payload di coda ridotti a riferimenti e hash, senza contenuti personali non necessari.
- Audit delle configurazioni e degli esiti mock/sandbox senza segreti.

## Backup e ripristino

Il backup principale è sempre un unico archivio piattaforma con manifest dei tenant, conteggi e checksum, cifrabile con passphrase AES-256-GCM. Il superadmin può ripristinare l'intera piattaforma oppure un solo tenant indicando il codice meccanografico: l'anteprima elenca i tenant contenuti, la conferma forte richiede `RIPRISTINA <CODICE>`, viene salvato uno snapshot pre-ripristino per rollback, identità e relazioni vengono rimappate e gli altri tenant restano invariati. I backup selettivi creati in precedenza restano leggibili in compatibilità.
