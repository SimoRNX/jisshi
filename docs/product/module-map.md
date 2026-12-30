# Mappa dei moduli

Ogni modulo è un contesto delimitato con dati, permessi, eventi, API, test e documentazione propri. I moduli condividono identità, tenant, anagrafiche essenziali, documenti, notifiche e audit tramite interfacce esplicite.

| Area | Moduli |
|---|---|
| Piattaforma | identità, tenant, ruoli, notifiche, file, audit, import/export, API |
| Scuola | istituzioni, plessi, anni scolastici, classi, materie, calendario, aule |
| Persone | studenti, famiglie, docenti, personale, deleghe, fascicoli |
| Iscrizioni | domande, contratti, liste d'attesa, formazione classi, trasferimenti |
| Didattica | orario, registro, presenze, compiti, materiali, programmazione |
| Valutazione | voti, competenze, scrutini, pagelle, esami, certificazioni |
| Inclusione | PEI, PDP, GLO, sostegno, salute e benessere |
| Comunicazioni | circolari, bacheche, messaggi, colloqui, sportello, questionari |
| Attività | PCTO, orientamento, progetti, corsi, uscite, libri di testo |
| Servizi | mensa, trasporto, pre/post scuola, convitto, negozio |
| Finanza famiglie | rette, quote, PagoPA, carte, fatture, solleciti |
| Documenti | protocollo, PEC, firma, conservazione, albo, trasparenza |
| Governance | organi collegiali, elezioni, votazioni, verbali, PTOF |
| Personale | contratti, presenze, assenze, supplenze, interpelli, compensi, sicurezza |
| Amministrazione | bilancio, contabilità, acquisti, inventario, magazzino |
| Dati | dashboard, report, statistiche, integrazioni, API e webhook |

## Regola di rilascio

Un modulo è disponibile solo con:

1. regole di dominio documentate;
2. permessi e isolamento tenant testati;
3. percorsi principali coperti da test automatici;
4. audit e gestione errori;
5. import/export o migrazione quando pertinenti;
6. documentazione utente e operativa;
7. valutazione privacy e sicurezza.

## Requisiti funzionali e normativi

Le specifiche dei moduli descrivono le funzioni realizzate o pianificate e i requisiti applicabili a ciascuna funzione:

- fonte normativa o istituzionale e ambito di applicazione;
- soggetti, ruoli, responsabilità e separazione dei compiti;
- scadenze, stati del procedimento, eccezioni e casi limite;
- documenti ed evidenze prodotti, firme, presa visione, protocollo e notifiche;
- conservazione, archiviazione, esportazione e cancellazione;
- privacy/GDPR, minimizzazione, sicurezza, audit trail e accessibilità;
- integrazioni ministeriali o esterne;
- differenze per scuole statali, paritarie e private e per ordine di scuola;
- criteri di accettazione e test per adempimenti, eccezioni, audit ed evidenze documentali.

Lo stato di ogni funzione è indicato come disponibile, in anteprima, in sviluppo, pianificata o fornita tramite integrazione.
