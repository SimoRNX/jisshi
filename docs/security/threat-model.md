# Modello delle minacce iniziale

## Beni da proteggere

- dati di minori, famiglie e personale;
- valutazioni, presenze, note e documenti ufficiali;
- PEI/PDP, dati sanitari e documenti riservati;
- credenziali, chiavi, backup e configurazioni;
- pagamenti, contabilità e atti amministrativi;
- disponibilità del servizio durante lezioni, scrutini ed esami.

## Minacce principali

- accesso incrociato tra tenant;
- escalation di ruolo o delega non revocata;
- furto di credenziali e sessioni;
- allegati malevoli o documenti esposti tramite URL indovinabili;
- esportazioni massive non autorizzate;
- errori di migrazione o associazione studente-famiglia;
- integrazioni esterne compromesse;
- ransomware, cancellazione o backup non ripristinabili;
- vulnerabilità nelle dipendenze;
- accesso tecnico interno eccessivo;
- notifiche con dati sensibili su schermata di blocco.

## Controlli fondativi

- isolamento tenant in MySQL, file, chiavi, code, log e backup;
- autorizzazione lato server per ogni risorsa;
- MFA/passkey per personale e amministratori;
- cifratura in transito e a riposo;
- gestione segreti fuori dal repository;
- scansione allegati e download firmati a scadenza;
- rate limiting, protezioni anti-abuso e monitoraggio;
- audit immutabile o protetto da manomissione;
- backup cifrati, copie separate e prove di ripristino;
- aggiornamenti, analisi dipendenze e test di sicurezza in CI;
- procedure di incidente, revoca e comunicazione;
- penetration test indipendente prima dell'uso esteso con dati reali.
