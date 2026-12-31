# Anagrafiche, relazioni e configurazione

## Ambito

La versione 0.3.0 consolida fondamenta strutturate per istituzioni, plessi, anni scolastici, classi, materie, persone, identità, membership, studenti, famiglie, tutori, delegati, personale e assegnazioni.

## Configurazione guidata

Ordine e tipologia guidano valori derivati:

- nido/sezione primavera e infanzia: 3 anni;
- primaria: 5 anni;
- secondaria di primo grado: 3 anni;
- secondaria di secondo grado: 5 anni;
- CPIA, IeFP, AFAM e altri percorsi: preset dedicati modificabili.

I percorsi presenti nell’istituto sono selezionabili in modo multiplo e salvati come relazioni strutturate. I plessi sono entità collegate; la prima sede è marcata come principale e ne esiste una sola per istituzione. Le sezioni sono selezionate con pulsanti lettera A–Z. La generazione crea classi anno × sezione e materie del preset senza duplicare classi esistenti. Indirizzo/opzione di studio, capienza e workflow sono ereditati dal profilo configurato; le singole classi restano modificabili come eccezioni.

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

Gli snapshot sono locali e versionati. I dataset ufficiali di scuole statali, paritarie e province autonome sono precompilati: il superadmin seleziona Aggiorna e visualizza nome, origine, scopo, versione/data attuale e disponibile, formato/dimensione, licenza ed esito verifica. Modalità solo avviso, automatica controllata o disattivata; controllo settimanale tramite cron hosting, cron-job.org, manutenzione manuale o visite. Download solo HTTPS da host ufficiali allowlist, limiti di dimensione/timeout, staging, validazione schema, anteprima differenze, applicazione atomica, rollback e audit. Nessun dato personale viene inviato; importazione manuale resta disponibile nelle opzioni avanzate. La ricerca per codice meccanografico precompila denominazione, percorso/tipologia, comune, provincia, regione e istituto principale quando presenti.

## Compatibilità

Le migrazioni da 0.1.2 e 0.2.0 sono additive e idempotenti: percorsi testuali diventano relazioni, plessi testuali diventano sedi collegate con principale univoco, persone/iscrizioni/relazioni vengono completate dai dati esistenti. Backup e ripristino includono percorsi e flag principale; i backup precedenti vengono completati tramite backfill.


## Scrutini, pagelle e backup per scuola

I periodi di valutazione generano bozze di pagella per classe dalle valutazioni pubblicate e dalle assenze registrate. Proposte per materia, competenze, esito, comportamento e giudizio globale restano in bozza fino ad approvazione; la pubblicazione a studente e famiglia è un'azione separata e registrata in audit.

Oltre al backup completo piattaforma è disponibile il backup selettivo di una singola scuola con manifest, conteggi, checksum e cifratura opzionale. Il ripristino tenant richiede anteprima e conferma forte, salva uno snapshot pre-ripristino, rimappa identità e relazioni e non modifica gli altri tenant. L'amministratore scuola può esportare solo il proprio tenant; il ripristino è riservato al superadmin.

Il pannello piattaforma controlla periodicamente la release ufficiale Jisshi e segnala al superadmin versione disponibile, data, note, impatto, backup e rollback, con azioni di aggiornamento o rinvio.
