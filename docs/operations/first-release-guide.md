# Jisshi 0.1.0 — Guida di prova

## Installazione su hosting condiviso

1. Crea un database MySQL dal pannello del tuo hosting.
2. Carica solo il bootstrap `index.php` nella cartella pubblica, aprilo e premi “Scarica e installa da GitHub” (oppure carica ZIP ufficiale + SHA-256).
3. Apri l'indirizzo nel browser.
4. Inserisci dati MySQL e dati del primo superadmin piattaforma.
5. Scegli manutenzione senza cron, cron-job.org o cron dell'hosting.
6. Al termine accedi come superadmin: la piattaforma è vuota. Crea una scuola reale oppure scegli **Installa scuola demo** per provare i ruoli con dati inventati.

Al termine vengono creati automaticamente `jisshi-config.php` e `jisshi-storage/`. Non modificare o condividere il file di configurazione: contiene credenziali database e token di manutenzione.

## Account demo

Gli account seguenti esistono solo dopo l'installazione esplicita della scuola demo da parte del superadmin.

Password per tutti: `JisshiDemo2026!`

- `admin@jisshi.local` — amministratore di due scuole;
- `segreteria@jisshi.local` — segreteria;
- `docente@jisshi.local` — docente in una scuola e genitore nell'altra;
- `genitore@jisshi.local` — genitore con figli in due scuole;
- `studente@jisshi.local` — studente.

## Percorso da provare

1. Accedi come docente e apri **Registro**.
2. Salva appello, argomento e compiti.
3. Registra una valutazione pubblicata.
4. Esci e accedi come genitore.
5. Verifica presenze, compiti, valutazione e comunicazioni.
6. Cambia scuola dal selettore in alto a sinistra.
7. Invia una giustificazione e prenota un colloquio.
8. Accedi come amministratore scolastico e prova import CSV; backup completo e manutenzione globale sono riservati al superadmin.

## Cron

- **Senza cron:** manutenzione automatica durante le visite.
- **cron-job.org:** nell'area piattaforma del superadmin sono disponibili URL e header da configurare ogni 5 minuti.
- **Cron hosting:** usa lo stesso URL e header tramite `curl`, oppure richiama l'endpoint dal pannello hosting se supporta richieste HTTP.

## Avvertenza

La 0.1.0 è una prima versione utilizzabile per prova e sperimentazione controllata. Prima dell'uso esteso con dati reali di minori servono verifiche aggiuntive di sicurezza, privacy, backup e responsabilità operative.

## Piattaforma vuota e aggiornamento

L'installer crea solo piattaforma vuota e superadmin: nessuna scuola e nessuna demo automatica. Dopo il login, il superadmin sceglie **Crea scuola** oppure **Installa scuola demo**.

Per installazioni precedenti con applicazione in un unico file, seguire [Come installare e aggiornare Jisshi](updating.md), conservando `jisshi-config.php`, `jisshi-storage/` e database.
