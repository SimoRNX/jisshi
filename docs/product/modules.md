# Gestioni scolastiche

L'area **Gestioni** raccoglie moduli tenant con workflow, stati, visibilità, ricerca, scadenze, importi, riferimenti, audit ed export controllati.

Aree disponibili: segreteria e fascicoli; scrutini, esami e certificazioni; inclusione PEI/PDP/GLO; comunicazioni avanzate; didattica digitale; PCTO e orientamento; servizi scolastici; pagamenti e rette; protocollo e documenti; organi collegiali; personale; contabilità e inventario; libri/biblioteca/comodato; report e API.

## Controlli comuni

- Isolamento tenant e autorizzazioni lato server per ruolo e modulo.
- Stati specifici per area e pubblicazione controllata verso studente/famiglia.
- Aree sensibili limitate ai ruoli autorizzati; minimizzazione dei dati e divieto operativo di inserire dati non necessari.
- Creazione sempre in bozza e transizioni di stato sequenziali controllate; annullamento/archiviazione e riapertura da archiviato sono espliciti.
- Collegamenti strutturati a studente, classe, plesso e materia, validati nel tenant attivo; campi specifici per area salvati come metadati strutturati.
- Elementi verticali strutturati per area con tipo, stato, soggetto, periodo, scadenza, importo/quantità, riferimento e dettagli; riepilogo completati e controlli di coerenza per pagamenti parziali e ore PCTO.
- Dettaglio record con partecipanti, presa visione, firma elettronica semplice, documenti protetti con checksum/classificazione/retention e storico workflow.
- Allegati conservati in storage non pubblico, massimo 10 MB, formati consentiti verificati dal contenuto e download solo dopo controllo permessi.
- Inclusione forzata a visibilità riservata; record pubblicati visibili a famiglia/studente solo se collegati allo studente o alla classe autorizzata.
- Audit di creazione, transizioni, partecipanti, firme, allegati, download ed export senza contenuti sensibili.
- Report aggregati ed endpoint API v1 sola lettura con OpenAPI, paginazione/filtri, token hashati, scope, scadenza, revoca, rate limit e tenant vincolato.
- Webhook HTTPS firmati HMAC SHA-256, accodati con retry, payload minimi senza titoli/dettagli sensibili e protezione da indirizzi interni.
- Ricerca globale e scadenze dashboard limitate a tenant, ruolo e visibilità del record.
- Integrazioni esterne predisposte ma non attive senza accreditamenti, contratti e verifiche completati.

## Matrice normativa

La matrice completa con fonti datate, ID requisito, stati, responsabilità e test è in [Matrice normativa e requisiti verificabili](../compliance/normative-matrix.md). La tabella seguente è un riepilogo operativo.

| Area | Requisiti verificabili |
| --- | --- |
| Segreteria/fascicoli | identità e ruoli verificati, storico, scadenze, documenti ed evidenze |
| Scrutini/esami | periodi, proposte, approvazione collegiale, verbali, pubblicazione controllata |
| Inclusione | accesso ristretto, finalità, minimizzazione, condivisione autorizzata, retention |
| Comunicazioni | destinatari, presa visione, scadenze, audit, accessibilità |
| Didattica | classe/materia, materiali, consegne, valutazione e pubblicazione |
| PCTO | convenzione, tutor, ore, sicurezza, valutazione e attestazione |
| Servizi | iscrizione, presenza, quote, comunicazioni e rimborsi |
| Pagamenti | avvisi, riconciliazione, ricevute, solleciti, Pago in Rete/pagoPA dopo adesione |
| Protocollo/documenti | numerazione, classificazione, PEC/firma/conservazione dopo attivazione fornitori |
| Organi collegiali | convocazione, presenze, delibere, verbali, elezioni e pubblicazione |
| Personale | ruoli ristretti, assenze/supplenze, graduatorie, compensi e sicurezza |
| Contabilità | separazione compiti, bilancio, fatture SdI dopo attivazione, inventario |
| Libri/biblioteca | adozioni, ISBN, elenchi classe, prestiti/comodato, copie, scadenze e restituzioni |
| Report/API | aggregazione, minimizzazione, token hashati, scope, audit ed export controllati |

La matrice descrive requisiti di prodotto e controlli verificabili; non costituisce dichiarazione di conformità normativa, accreditamento o certificazione.


Controlli verticali: numerazione protocollo e ricevute, coerenza ore PCTO, autorizzazioni uscite, quorum/delibere, esiti esami, condivisione inclusione, programmazione comunicazioni, riferimenti contabili, sovrapposizioni personale e separazione dei compiti in approvazione sono verificati lato server prima delle transizioni di stato.


## Checklist operative e modelli

Ogni record Gestioni mostra percentuale di completezza ed elementi obbligatori mancanti. Il pulsante **Applica modello checklist** crea gli elementi pianificati dell'area senza duplicarli. Le transizioni finali sono bloccate lato server finché gli elementi obbligatori non sono completati; per PCTO e servizi l'attivazione operativa resta possibile, mentre il completamento richiede evidenze complete.

Sono inclusi snapshot destinatari di classe per le comunicazioni, generazione piano rate con ripartizione esatta dei centesimi, export CSV degli elementi del record, controllo quorum numerico, capacità servizi, feedback almeno pari alle consegne, mandati non superiori a impegni/fatture e divieto di modificare un protocollo registrato salvo eventi PEC, firma, conservazione, pubblicazione o accesso.

Integrazioni, firma qualificata, conservazione a norma, pagamenti esterni e flussi ministeriali restano attivi solo dopo accreditamenti, contratti, credenziali e verifiche esterne.

Documenti con lo stesso nome nello stesso record sono versionati progressivamente e conservano checksum per versione. Le comunicazioni pubblicate accodano una notifica generica senza contenuti sensibili; consegna push/email effettiva richiede provider e configurazioni esterni verificati. Il whistleblowing è gestito come procedimento riservato con segnalazione e istruttoria, senza sostituire canali o adempimenti esterni applicabili.
