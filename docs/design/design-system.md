# Design system e interfacce Jisshi

## Direzione visiva

- moderno, calmo e istituzionale, senza sembrare un vecchio gestionale;
- superfici chiare, contrasto elevato e accento blu/viola;
- schede morbide, spazi generosi e gerarchia tipografica evidente;
- icone coerenti e sempre accompagnate da testo nelle azioni importanti;
- tema chiaro e scuro;
- personalizzazione limitata a logo e colore della scuola, senza compromettere accessibilità;
- linguaggio italiano semplice, senza gergo tecnico inutile.

## Principi UX

1. Ogni schermata mostra scuola, plesso, ruolo e studente selezionati.
2. Le attività quotidiane richiedono il minor numero possibile di passaggi.
3. Errori e blocchi spiegano causa, conseguenza e soluzione.
4. Le operazioni lunghe mostrano avanzamento e possono riprendere.
5. Nessuna informazione essenziale è comunicata solo tramite colore.
6. Tastiera, screen reader, zoom e touch sono supportati.
7. Le interfacce funzionano bene su telefoni economici e connessioni lente.
8. JavaScript migliora l'esperienza, ma i percorsi critici restano robusti.

## Installatore `index.php`

Percorso guidato:

1. **Bootstrap:** verifica hosting e download/verifica del pacchetto applicativo.
2. **Database:** credenziali MySQL, test connessione e prefisso tabelle.
3. **Superadmin:** creazione dell'account globale di piattaforma.
4. **Manutenzione:** cron hosting, cron-job.org o nessun cron.
5. **Installazione:** creazione schema, controlli finali e blocco installatore.

Le credenziali non vengono mostrate di nuovo né salvate nel browser.

## Interfacce principali

- selettore scuola/ruolo/figlio;
- dashboard dirigente e DSGA;
- dashboard segreteria;
- registro docente rapido per appello, argomenti, compiti e voti;
- area studente;
- area famiglia multi-scuola;
- scrutini e tabelloni;
- comunicazioni e colloqui;
- iscrizioni, rette e pagamenti;
- protocollo e documenti;
- personale, contabilità e report;
- impostazioni, integrazioni, backup, aggiornamenti e stato manutenzione.

## Componenti

- navigazione laterale su desktop e inferiore su mobile;
- ricerca globale limitata ai permessi;
- tabelle responsive con filtri salvabili ed esportazione;
- calendari, timeline, tabelloni e moduli guidati;
- caricamenti a blocchi con avanzamento;
- notifiche, conferme, avvisi e stati vuoti;
- anteprima documenti e firma;
- selettori accessibili per classi, studenti e destinatari;
- indicatori di salvataggio automatico e conflitti.

## Accessibilità e prestazioni

Obiettivo WCAG 2.2 AA: contrasto, focus visibile, etichette, messaggi di errore associati ai campi, navigazione da tastiera e riduzione delle animazioni.

Asset leggeri e precompilati, immagini ottimizzate, caricamento progressivo e cache controllata. Nessuna build o dipendenza pesante sul server condiviso.

## Interfaccia leggera 0.1.1

Restyling sostanziale ma leggero, con asset separati nel pacchetto: Bootstrap 5.3.8 e sprite Bootstrap Icons locali senza CDN, design system Jisshi sopra Bootstrap, nessuna immagine decorativa pesante:

- sfondo neutro, superfici bianche, accento viola sobrio, tipografia di sistema leggibile;
- topbar chiara con contesto e selettore scuola/ruolo, navigazione principale a pillole;
- card leggere con bordo sottile, spaziatura coerente, gerarchia chiara e densità informativa ridotta;
- installer essenziale: Database → Superadmin → Piattaforma vuota;
- empty state superadmin “Piattaforma vuota” con due scelte evidenti: **Crea scuola** e **Installa scuola demo**;
- pulsanti/stati evidenti, focus visibile, target touch minimi 44–48 px, etichette chiare;
- responsive mobile/tablet/desktop, `viewport-fit=cover`, PWA e `prefers-reduced-motion`;
- coerenza tra piattaforma, scuola, login, registro e famiglia.

Test strutturali verificano viewport, navigazione, empty state, componenti principali e assenza di framework/asset esterni pesanti.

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
