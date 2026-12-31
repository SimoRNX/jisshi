# Gestioni scolastiche

L'area **Gestioni** raccoglie moduli tenant con workflow, stati, visibilità, ricerca, scadenze, importi, riferimenti, audit ed export controllati.

Aree disponibili: segreteria e fascicoli; scrutini, esami e certificazioni; inclusione PEI/PDP/GLO; comunicazioni avanzate; didattica digitale; PCTO e orientamento; servizi scolastici; pagamenti e rette; protocollo e documenti; organi collegiali; personale; contabilità e inventario; report e API.

## Controlli comuni

- Isolamento tenant e autorizzazioni lato server per ruolo e modulo.
- Stati specifici per area e pubblicazione controllata verso studente/famiglia.
- Aree sensibili limitate ai ruoli autorizzati; minimizzazione dei dati e divieto operativo di inserire dati non necessari.
- Audit di creazione e cambio stato senza contenuti sensibili.
- Report aggregati ed endpoint API sola lettura con token hashati, scope e tenant vincolato.
- Integrazioni esterne predisposte ma non attive senza accreditamenti, contratti e verifiche completati.

## Matrice normativa operativa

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
| Report/API | aggregazione, minimizzazione, token hashati, scope, audit ed export controllati |

La matrice descrive requisiti di prodotto e controlli verificabili; non costituisce dichiarazione di conformità normativa, accreditamento o certificazione.
