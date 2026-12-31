# Installazione su hosting condiviso PHP/MySQL

## Requisito di installazione

Jisshi deve poter essere installato su un normale **web hosting condiviso PHP/MySQL**, anche quando l'hosting non offre:

- accesso shell;
- Composer o Node.js;
- cron job configurabili;
- Redis, code esterne o worker permanenti;
- Docker;
- più database MySQL;
- controllo completo del document root o delle regole del web server.

L'utente carica manualmente **solo il bootstrap `index.php`** nella cartella pubblica. Quel file avvia installazione/aggiornamenti, scarica e verifica il pacchetto applicativo da GitHub Releases e poi delega all'applicazione separata.

## Significato di “unico file”

`index.php` è l'unico file che l'utente deve posizionare manualmente e l'unico punto di ingresso pubblico. Codice applicativo e asset sono contenuti nel pacchetto separato.

Durante l'installazione, `index.php`:

1. verifica versione PHP, estensioni, permessi e limiti dell'hosting;
2. scarica il pacchetto di rilascio dal repository ufficiale GitHub `SimoRNX/jisshi`;
3. se il download in uscita è bloccato, consente il caricamento manuale dello stesso pacchetto ZIP;
4. verifica SHA-256 e manifest con hash di ogni file (firma crittografica: rafforzamento futuro);
5. estrae in staging protetto e installa `app/`, `public/` e `docs/` con asset già pronti;
6. chiede i dati MySQL e li verifica;
7. crea tutte le tabelle e i dati di riferimento di tutti i moduli;
8. l'applicazione pacchettizzata crea piattaforma vuota e superadmin, senza scuola/demo automatiche;
9. genera chiavi e token casuali;
10. crea cartelle protette per file, cache, log, backup e aggiornamenti;
11. blocca definitivamente l'installatore;
12. avvia Jisshi dallo stesso `index.php`.

Non servono Composer, npm, shell o comandi manuali sul server.

## Requisiti minimi

- PHP 8.2 o superiore;
- MySQL 8.0 o MariaDB 10.6 o superiore;
- PDO MySQL, mbstring, OpenSSL, JSON, ctype, tokenizer, XML e fileinfo;
- permessi di scrittura nella cartella di installazione;
- HTTPS fortemente raccomandato e obbligatorio per dati reali;
- ZipArchive e cURL consigliati, ma con alternative quando assenti;
- GD o Imagick consigliati per immagini, non indispensabili per il registro.

L'installatore deve spiegare in italiano semplice ogni requisito mancante e distinguere blocchi reali da funzioni ridotte.

## Struttura generata

```text
public_html/
  index.php              bootstrap installer/updater + ingresso pubblico
  app/                   codice applicativo, accesso web negato
  public/assets/         Bootstrap, icone, CSS/JS Jisshi locali
  docs/                  documentazione del pacchetto
  jisshi-release.json    manifest versione/hash file
  jisshi-storage/        staging, backup file, dati protetti, accesso negato
  jisshi-config.php      configurazione protetta, mai sovrascritta dal bootstrap
```

Se l'hosting consente una cartella fuori dal document root, codice, configurazione e storage devono essere collocati lì. Se non lo consente, l'installatore crea regole di negazione per Apache e nomi non prevedibili; i file degli utenti vengono comunque scaricati solo tramite PHP dopo controllo dei permessi.

Se `mod_rewrite` non è disponibile, Jisshi deve funzionare anche con URL basati su `index.php` e parametri di percorso.

## Database e multitenancy su shared hosting

L'installazione condivisa usa **un solo database MySQL**. Le tabelle contengono `tenant_id` e vincoli composti che impediscono relazioni tra istituzioni diverse.

Controlli obbligatori:

- contesto tenant risolto lato server dalla membership, mai fidandosi di un parametro inviato dal browser;
- query di dominio sempre limitate al tenant;
- chiavi univoche e relazioni composte con `tenant_id`;
- policy di autorizzazione per ruolo, plesso, classe e materia;
- test automatici di accesso incrociato tra tenant;
- esportazione, backup logico e cancellazione filtrati per tenant;
- file separati per tenant e download autorizzati.

In installazioni dedicate la stessa applicazione può usare un database per istituzione o gruppo quando l'infrastruttura lo consente, senza cambiare regole di dominio e API.

## Manutenzione con o senza cron

Jisshi deve funzionare in tre modalità, tutte supportate dalla prima installazione:

1. **Cron dell'hosting**, se disponibile: richiama lo stesso endpoint di manutenzione o il comando PHP fornito dall'installatore.
2. **cron-job.org**, se l'hosting non offre cron: l'installatore fornisce URL HTTPS, metodo, header di autorizzazione a basso privilegio e istruzioni guidate. Frequenza consigliata: ogni 5 minuti; ogni minuto solo se necessario.
3. **Nessun cron**: manutenzione opportunistica durante le richieste web/API e pulsante manuale amministrativo.

Le modalità possono coesistere. Se cron o cron-job.org smettono di funzionare, la manutenzione opportunistica resta attiva come rete di sicurezza e l'amministrazione riceve un avviso.

Tabelle MySQL dedicate gestiscono:

- attività programmate;
- code di notifiche, importazioni, esportazioni e integrazioni;
- tentativi, errori, scadenze e chiavi di idempotenza;
- blocchi temporanei per evitare esecuzioni duplicate.

A ogni richiesta web o API, Jisshi controlla in modo economico se esistono attività scadute. Se necessario:

1. acquisisce un blocco MySQL con scadenza;
2. elabora un piccolo lotto entro un budget di tempo rigoroso;
3. salva avanzamento e risultati;
4. rilascia il blocco;
5. continua nelle richieste successive.

Quando disponibile, l'elaborazione avviene dopo l'invio della risposta all'utente. In caso contrario viene limitata per non rallentare le pagine.

Devono esistere anche:

- pulsante amministrativo “Esegui manutenzione ora”;
- indicatore dell'ultima esecuzione e della modalità attiva;
- endpoint HTTPS di manutenzione per cron hosting o cron-job.org;
- token rotabile a basso privilegio, trasmesso in header e non nell'URL;
- risposta minima senza dati scolastici;
- esecuzione massima prudenziale di circa 20 secondi per chiamata esterna;
- attività recuperabili e idempotenti;
- lavori lunghi divisi in blocchi riprendibili;
- avvisi chiari se cron non viene più ricevuto.

Senza traffico, cron hosting o cron-job.org non è possibile garantire l'orario esatto di promemoria o invii differiti: verranno eseguiti alla prima richiesta utile. Con cron-job.org ogni 5 minuti la puntualità è normalmente adeguata per promemoria, code e manutenzione.

## Contenuto del pacchetto

Il pacchetto contiene tutti i moduli rilasciati. L'installatore crea fin da subito:

- identità, tenant, ruoli e permessi;
- anagrafiche, classi, materie e calendario;
- registro, presenze, valutazioni e comunicazioni;
- tabelle e impostazioni degli altri moduli disponibili;
- dati di riferimento per ordini e tipologie di scuola;
- audit, code, attività programmate, import/export e backup;
- preset per statali, paritarie e private;
- dati dimostrativi solo se richiesti esplicitamente.

Le funzioni non pertinenti possono essere nascoste dal preset della scuola.

## Aggiornamenti e recupero

Lo stesso `index.php` gestisce aggiornamento e recupero:

1. scarica l'ultima release ufficiale e verifica SHA-256/manifest;
2. controlla requisiti e spazio;
3. crea backup dei file applicativi precedenti in storage protetto (backup completo/database resta responsabilità superadmin/hosting);
4. attiva manutenzione;
5. sostituisce il codice in modo controllato;
6. esegue migrazioni MySQL a blocchi;
7. verifica integrità e percorsi critici;
8. riapre il servizio o ripristina la versione precedente.

L'aggiornamento deve poter riprendere dopo timeout dell'hosting senza corrompere dati o lasciare l'installatore aperto.

## Limiti da dichiarare

Un hosting condiviso economico può limitare memoria, tempo di esecuzione, upload, email, connessioni in uscita e dimensione database. Jisshi deve adattarsi con importazioni a blocchi, caricamenti suddivisi, code MySQL e asset leggeri.


## Installer piattaforma vuota e aggiornamento

Su shared hosting l'utente carica manualmente solo il bootstrap `index.php`, che installa il pacchetto separato. L'installer applicativo verifica requisiti, configura MySQL, crea schema/impostazioni/storage protetto e il superadmin globale; non chiede nome scuola, codice meccanografico o demo e non crea tenant.

Per aggiornare, il superadmin avvia il bootstrap da **Sistema e aggiornamenti**: download GitHub o ZIP manuale verificato, staging, backup file, sostituzione pacchetto e rollback, conservando `jisshi-config.php`, `jisshi-storage/` e database. Le installazioni precedenti con applicazione in un unico file sostituiscono prima il vecchio `index.php` con il bootstrap. Procedura completa: [Come aggiornare Jisshi](../operations/updating.md).
