# Ruoli e permessi

I permessi sono assegnati per tenant, plesso, classe, materia, periodo e funzione. Un ruolo in una scuola non concede alcun diritto in un'altra.

| Ruolo | Ambito tipico |
|---|---|
| Dirigente | supervisione istituzione, atti, configurazioni e report |
| DSGA | amministrazione, personale, contabilità e patrimonio |
| Segreteria didattica | studenti, classi, iscrizioni, certificati e comunicazioni |
| Segreteria amministrativa | protocollo, personale, pagamenti e documenti |
| Docente | classi e materie assegnate, registro, valutazioni e colloqui |
| Coordinatore | classe o area assegnata, scrutini e monitoraggio |
| Docente di sostegno | studenti e piani assegnati, con accesso riservato |
| Personale ATA | funzioni operative assegnate |
| Studente | propri dati, compiti, valutazioni pubblicate e servizi |
| Genitore/tutore | figli collegati e funzioni autorizzate dalla scuola |
| Delegato | solo azioni e periodo esplicitamente delegati |
| Amministratore gruppo | dati aggregati o tenant espressamente autorizzati |
| Supporto Jisshi | nessun accesso ordinario ai dati didattici |

## Regole

- principio del minimo privilegio;
- permessi negati per impostazione predefinita;
- separazione tra chi inserisce, approva e pubblica atti rilevanti;
- accesso a PEI/PDP, salute e documenti riservati solo per assegnazione esplicita;
- ogni lettura o esportazione sensibile può essere registrata in audit;
- revoca immediata di membership, deleghe e dispositivi;
- test automatici per ogni combinazione critica ruolo-risorsa.

## Piattaforma vuota, superadmin e scuole (0.1.1)

L'installer crea una piattaforma vuota: schema, impostazioni, manutenzione/cron e un account globale **superadmin**. Non crea istituti, scuole, tenant o demo.

| Ruolo | Ambito | Può | Non può |
|---|---|---|---|
| Superadmin piattaforma | Globale | Creare/modificare/sospendere/riattivare/archiviare scuole; installare/rimuovere demo; backup completo/restore; token cron; manutenzione globale; audit piattaforma | Entrare automaticamente nei dati didattici/sensibili delle scuole o leggere ordinariamente voti, note e documenti |
| Amministratore scuola | Solo proprio tenant | Gestire utenti/ruoli, classi, studenti, import/export e audit della propria scuola | Vedere l'area piattaforma, creare/modificare/sospendere scuole, installare demo, scaricare backup completo o usare token cron |
| Segreteria/docente/famiglia/studente | Solo membership e contesto assegnati | Operare secondo ruolo nella scuola selezionata | Gestire tenant o vedere l'area piattaforma |

Il superadmin può avere anche membership scolastiche separate, se assegnate esplicitamente. Contesto piattaforma e contesto scuola restano distinti nel selettore: il ruolo piattaforma non concede membership scolastiche automatiche.

La demo è creata solo dall'azione esplicita del superadmin **Installa scuola demo**, è marcata come demo, è idempotente e può essere rimossa solo dal superadmin con conferma forte (`ELIMINA DEMO`), senza toccare le scuole reali.
