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
| Supporto Jisshi | accesso solo tramite contesto superadmin esplicito o impersonificazione auditata |

## Regole

- principio del minimo privilegio;
- permessi negati per impostazione predefinita;
- separazione tra chi inserisce, approva e pubblica atti rilevanti;
- accesso a PEI/PDP, salute e documenti riservati solo per assegnazione esplicita;
- ogni lettura o esportazione sensibile può essere registrata in audit;
- revoca immediata di membership, deleghe e dispositivi;
- test automatici per ogni combinazione critica ruolo-risorsa.

## Piattaforma vuota, superadmin e scuole

L'installer crea una piattaforma vuota: schema, impostazioni, manutenzione/cron e un account globale **superadmin**. Non crea istituti, scuole, tenant o demo.

| Ruolo | Ambito | Può | Non può |
|---|---|---|---|
| Superadmin piattaforma | Globale e scuola selezionata | Gestire scuole, utenti, demo, backup/restore, sistema e audit; accedere a tutte le aree/funzioni di una scuola attiva selezionando esplicitamente scuola e ruolo; impersonare utenti non superadmin con motivo, durata limitata e audit | Accedere a dati fuori dalla scuola selezionata, impersonare altri superadmin, modificare password/MFA/passkey durante impersonificazione |
| Amministratore scuola | Solo proprio tenant | Gestire utenti/ruoli, classi, studenti, import/export e audit della propria scuola | Vedere l'area piattaforma, creare/modificare/sospendere scuole, installare demo, scaricare backup completo o usare token cron |
| Segreteria/docente/famiglia/studente | Solo membership e contesto assegnati | Operare secondo ruolo nella scuola selezionata | Gestire tenant o vedere l'area piattaforma |

Il superadmin può avere anche membership scolastiche separate, se assegnate esplicitamente. Il selettore distingue piattaforma, gestione piattaforma di una scuola, contesto superadmin scuola/ruolo e membership personali. Il contesto superadmin non crea membership permanenti, mostra banner persistente, resta vincolato alla scuola selezionata e registra selezione e azioni in audit. Azioni sensibili richiedono conferma esplicita quando applicabile.

L'impersonificazione richiede utente, scuola, ruolo, motivo, durata massima di 60 minuti, conferma e password superadmin. Mostra banner persistente “Stai impersonando”, scade automaticamente, può essere terminata immediatamente e registra inizio, fine e azioni. Altri superadmin non sono impersonabili. Durante l'impersonificazione sono bloccati area piattaforma, cambio contesto, password, MFA, passkey, codici di recupero, sessioni, token API, webhook, importazioni, azioni massive e altre azioni sensibili o distruttive.

La gestione utenti è disponibile globalmente per il superadmin e per la singola scuola per amministrazione/segreteria o contesto superadmin. Include ricerca, filtri, paginazione, dettaglio identità/membership/ruoli/plessi/classi/relazioni, inviti, attivazione/sospensione, reset sicuro monouso con revoca sessioni, stato MFA/passkey/sessioni, azioni massive confermate, import CSV con anteprima, export controllato con formule neutralizzate, qualità duplicati e audit.

La demo è creata solo dall'azione esplicita del superadmin **Installa scuola demo**, è marcata come demo, è idempotente e può essere rimossa solo dal superadmin con conferma forte (`ELIMINA DEMO`), senza toccare le scuole reali.
