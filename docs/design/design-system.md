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

## Interfaccia

Il design system è professionale, semplice e maturo. Bootstrap 5.3.9 e lo sprite Bootstrap Icons 1.13.2 (sottoinsieme delle icone utilizzate) sono ospitati localmente, senza CDN o immagini decorative pesanti.

- palette istituzionale blu/navy su sfondo grigio chiaro, superfici bianche e bordi sobri;
- navigazione laterale navy su desktop, barra superiore con scuola e ruolo sempre visibili;
- navigazione inferiore su mobile, con contesto e uscita accessibili nella barra superiore;
- installer, bootstrap e accesso con pannello istituzionale e percorso guidato;
- gerarchia tipografica contenuta, spaziatura coerente e densità informativa controllata;
- sezioni, tabelle, moduli, avvisi e stati vuoti con componenti uniformi;
- registro con lezioni selezionabili e controlli di presenza espliciti;
- empty state superadmin “Piattaforma vuota” con due scelte evidenti: **Crea scuola** e **Installa scuola demo**;
- focus visibile, collegamento di salto al contenuto, `aria-current`, etichette associate e target touch minimi di 44 px;
- responsive mobile/tablet/desktop, `viewport-fit=cover`, PWA, riduzione delle animazioni e contrasto rafforzato quando richiesto dal sistema;
- coerenza tra piattaforma, scuola, login, registro e famiglia.

Le verifiche strutturali controllano shell, navigazione, installer, accesso, registro, componenti principali e assenza di asset esterni.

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

## Dipendenze interfaccia

| Componente | Versione | Licenza | Distribuzione |
| --- | --- | --- | --- |
| Bootstrap | 5.3.9 | MIT | CSS/JS locali nel pacchetto |
| Bootstrap Icons | 1.13.2 | MIT | Sprite SVG locale limitato alle icone utilizzate |

Non sono utilizzate librerie PHP o JavaScript aggiuntive a runtime, font remoti, CDN, tracker o analytics. A ogni release vengono verificati aggiornamenti stabili compatibili, licenze, checksum degli asset e regressioni CSP/accessibilità.

Interfaccia light strutturata: superfici chiare, tipografia di sistema, gerarchia pulita, spazi generosi, bordi sottili, raggi morbidi, ombre minime, controlli coerenti e navigazione prevedibile per aree tematiche. Mobile/PWA, tema scuro di sistema e accessibilità WCAG 2.2 AA restano requisiti verificabili.
