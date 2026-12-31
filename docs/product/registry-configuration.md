# Anagrafiche, relazioni e configurazione

## Ambito

La versione 0.2.0 introduce fondamenta strutturate per istituzioni, plessi, anni scolastici, classi, materie, persone, identità, membership, studenti, famiglie, tutori, delegati, personale e assegnazioni.

## Configurazione guidata

Ordine e tipologia guidano valori derivati:

- nido/sezione primavera e infanzia: 3 anni;
- primaria: 5 anni;
- secondaria di primo grado: 3 anni;
- secondaria di secondo grado: 5 anni;
- CPIA, IeFP, AFAM e altri percorsi: preset dedicati modificabili.

Le sezioni sono selezionate con pulsanti lettera. La generazione crea classi anno × sezione e materie del preset senza duplicare classi esistenti. Indirizzo/opzione di studio, capienza e workflow sono ereditati dal profilo configurato; le singole classi restano modificabili come eccezioni.

## Relazioni e validità

- iscrizioni studente-classe con decorrenza, chiusura e storico;
- trasferimenti interni, promozioni e azioni massive con conferma;
- tutori multipli, delegati senza account, responsabilità, ritiro, comunicazioni, valutazioni, emergenza e validità;
- membership per tenant e ambito plesso, con stato e validità;
- assegnazioni docente-classe-materia con plesso, anno, incarico, ore, periodo e controllo conflitti;
- inviti monouso con scadenza e token salvato solo come hash;
- ricerca, filtri, paginazione, schede e report qualità dati;
- import CSV studenti con anteprima, errori, duplicati e conferma;
- export CSV con neutralizzazione delle formule.

## Riferimenti ministeriali locali

Il superadmin può importare snapshot ufficiali JSON, XML o CSV in modo controllato. Ogni snapshot registra codice fonte, nome, URL ufficiale, licenza, versione, data dei dati, SHA-256 del file e numero di voci.

Fonti tecniche di riferimento:

- Portale unico dei dati della scuola, area Scuole: anagrafe scuole statali e paritarie in CSV, JSON, RDF e XML, licenza IODL 2.0;
- dataset territoriali ISTAT/SITUAS per comuni, province e regioni;
- dizionari ministeriali per indirizzi/opzioni, materie e classi di concorso quando pubblicati in formato riutilizzabile.

Gli snapshot sono locali e versionati. La ricerca per codice meccanografico precompila denominazione, ordine/tipologia, comune, provincia, regione e istituto principale quando presenti. Non vengono effettuate chiamate runtime a terzi con dati personali e resta disponibile l’inserimento manuale.

## Compatibilità

Le migrazioni da 0.1.2 sono additive e idempotenti: creano plesso e anno correnti, persone, iscrizioni e relazioni dai dati esistenti. Backup e ripristino includono le nuove tabelle; i backup precedenti vengono completati tramite backfill.
