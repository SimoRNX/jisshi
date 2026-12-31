# Anagrafiche, relazioni e configurazione

## Ambito

La versione 0.3.1 consolida fondamenta strutturate per istituzioni, plessi, anni scolastici, classi, materie, persone, identità, membership, studenti, famiglie, tutori, delegati, personale e assegnazioni.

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

Gli snapshot sono locali e versionati. I dataset ufficiali di scuole statali, paritarie e province autonome sono precompilati: il superadmin seleziona Aggiorna e visualizza nome, origine, scopo, versione/data attuale e disponibile, formato/dimensione, licenza ed esito verifica. Modalità solo avviso, automatica controllata o disattivata; controllo settimanale tramite cron hosting, cron-job.org, manutenzione manuale o visite. JSON ufficiale è il formato preferito; CSV/XML sono fallback se JSON è assente o non valido e l’interfaccia mostra formato scelto e motivo. Download solo HTTPS da host ufficiali allowlist con compressione HTTP, ETag/Last-Modified, ripresa quando supportata, parsing streaming ed elaborazione a blocchi riprendibile tramite manutenzione con o senza cron. I dati sono importati in tabelle normalizzate versionate con provenienza, licenza, data, checksum, chiavi naturali ministeriali, relazioni istituzione-plesso-ordine-indirizzo e indici di lookup. Lo snapshot locale è costituito dalle tabelle normalizzate compatte; gli archivi grezzi restano solo in staging temporaneo e vengono rimossi dopo applicazione. Sono previsti delta, anteprima aggregata, applicazione atomica, rollback, audit e pulizia staging. Nessun dato personale viene inviato; importazione manuale resta disponibile nelle opzioni avanzate. La ricerca per codice meccanografico precompila denominazione, percorso/tipologia, comune, provincia, regione e istituto principale quando presenti.

## Compatibilità

Le migrazioni da 0.1.2 e 0.2.0 sono additive e idempotenti: percorsi testuali diventano relazioni, plessi testuali diventano sedi collegate con principale univoco, persone/iscrizioni/relazioni vengono completate dai dati esistenti. Backup e ripristino includono percorsi e flag principale; i backup precedenti vengono completati tramite backfill.


## Scrutini, pagelle e backup per scuola

I periodi di valutazione generano bozze di pagella per classe dalle valutazioni pubblicate e dalle assenze registrate. Proposte per materia, competenze, esito, comportamento e giudizio globale restano in bozza fino ad approvazione; la pubblicazione a studente e famiglia è un'azione separata e registrata in audit.

Il backup principale è sempre un unico archivio piattaforma con manifest tenant, conteggi, checksum e cifratura opzionale. Il superadmin può ripristinare l'intera piattaforma oppure un solo tenant indicando il codice meccanografico dopo anteprima e conferma forte; vengono salvati snapshot pre-ripristino e rimappate identità e relazioni senza modificare gli altri tenant. I backup selettivi esistenti restano leggibili in compatibilità.

Il pannello piattaforma controlla periodicamente la release ufficiale Jisshi e segnala al superadmin versione disponibile, data, note, impatto, backup e rollback, con azioni di aggiornamento o rinvio.


## Avanzamento automatico, consultazione e automazione

Dopo l'avvio manuale di un singolo dataset o di **Aggiorna tutto**, l'elaborazione a blocchi prosegue automaticamente entro budget temporali sicuri per hosting condiviso. L'interfaccia mostra percentuale, record elaborati e tempo trascorso tramite polling; in assenza di JavaScript la pagina si aggiorna automaticamente. La ripresa è possibile tramite cron hosting, cron-job.org, manutenzione opportunistica o sessione superadmin. Sono disponibili solo avvio, pausa, annullamento e riprova dopo errore. **Aggiorna tutto** elabora i dataset in sequenza, salta quelli invariati secondo metadati/ETag, isola gli errori e mostra riepilogo finale con delta e rollback.

Il superadmin può consultare dataset, versioni, stato, provenienza, licenza, checksum, record, delta ed errori, cercare e filtrare i record normalizzati con paginazione, aprire il dettaglio con relazioni istituto principale/plessi e versioni, consultare lo storico importazioni e scaricare un export CSV controllato privo di dati personali.

Con cron attivo è disponibile una finestra notturna configurabile per controllo e aggiornamento automatico delle fonti. Per le nuove versioni applicative il superadmin sceglie solo avviso, automatico o disattivato; l'aggiornamento automatico richiede cron attivo ed esplicita abilitazione e usa backup pre-update, verifica SHA-256/manifest, rollback e audit. Senza cron restano avviso e avvio manuale o automatico in sessione.

Cerca e precompila normalizza il codice meccanografico, cerca sede e istituto principale nelle tabelle riferimento attive, conserva l’area interfaccia corrente e precompila denominazione, tipologia, percorso, sede, indirizzo, comune, CAP, provincia e regione. Se i riferimenti non sono importati o il codice non è presente, l’interfaccia mostra il motivo e consente inserimento manuale.
