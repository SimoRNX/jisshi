# Attività pianificate

## Fondamenta tecniche

1. Prototipo PHP/MySQL su hosting condiviso con due tenant sintetici.
2. Bootstrap `index.php`: requisiti, download pacchetto GitHub verificato SHA-256/manifest, database, superadmin e blocco installazione.
3. Identità, membership e selezione scuola.
4. Autorizzazione per ruolo, plesso, classe e materia.
5. Audit, eventi outbox, code e schedulazione MySQL con cron hosting, cron-job.org o fallback senza cron.
6. File privati con download autorizzati e scansione allegati.
7. Import/export e backup/ripristino per tenant.
8. Aggiornamento e recupero tramite bootstrap `index.php`, staging, backup file e rollback.
9. CI: test, analisi statica, dipendenze, segreti e pacchetto ZIP con SHA-256/manifest verificati dal bootstrap.
10. Design system accessibile per installatore, web, PWA e app.
11. Demo con dati inventati.

## Primo percorso completo

11. Configurazione istituzione, plessi, anni e periodi.
12. Classi, materie, docenti, studenti e tutori.
13. Orario e assegnazioni.
14. Appello, assenze, ritardi, uscite e giustificazioni.
15. Argomenti, compiti, note e materiali.
16. Valutazioni e pubblicazione controllata.
17. Comunicazioni e presa visione.
18. Colloqui.
19. Area famiglia multi-scuola.
20. Report segreteria e dirigente.

## Criteri trasversali

- nessun accesso incrociato tra tenant;
- ogni funzione ha permessi e audit;
- interfaccia utilizzabile da tastiera e tecnologie assistive;
- testi in italiano chiaro;
- test automatici dei percorsi critici;
- documentazione aggiornata nella stessa pull request.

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
