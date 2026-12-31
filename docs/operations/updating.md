# Come installare e aggiornare Jisshi

Jisshi non vive in un unico file. L'utente carica manualmente solo un piccolo
`index.php` **bootstrap**: quel file avvia installazione e aggiornamenti,
scarica da GitHub Releases il pacchetto applicativo ufficiale, lo verifica e
lo estrae sull'hosting. Codice, template/componenti, CSS/JS, Bootstrap, icone
e asset stanno in file separati (`app/`, `public/`, `docs/`).

## Prima installazione su shared hosting

1. Scarica `index.php` dalla release ufficiale GitHub `SimoRNX/jisshi`.
2. Caricalo nella cartella pubblica del dominio/sottodominio PHP/MySQL.
3. Apri l'indirizzo nel browser e premi **Scarica e installa da GitHub**.
4. Il bootstrap verifica SHA-256 dello ZIP e manifest con hash di ogni file,
   estrae in staging protetto e installa il pacchetto.
5. Continua con l'installer applicativo: dati MySQL e primo **superadmin**.
   Viene creata una **piattaforma vuota**: nessuna scuola e nessuna demo.
6. Dopo il login, il superadmin può creare una scuola reale oppure installare
   esplicitamente la scuola demo.

Non servono shell, Composer, Node.js o cron obbligatorio.

## Aggiornamento dal superadmin

1. Avvisa gli utenti e scegli un momento tranquillo.
2. Accedi come **superadmin**, vai in **Piattaforma → Sistema e aggiornamenti**
   e scarica/verifica il **backup completo**. Se possibile fai anche backup
   database/cartella dall'hosting.
3. Premi **Scarica e installa aggiornamento da GitHub**.
4. Il bootstrap:
   - accetta solo release HTTPS del repository ufficiale;
   - verifica SHA-256 ZIP e manifest file per file;
   - rifiuta path traversal, symlink, eseguibili inattesi e sovrascrittura di
     `jisshi-config.php`/`jisshi-storage/`;
   - usa staging e lock anti-concorrenza;
   - copia i file applicativi precedenti in
     `jisshi-storage/bootstrap/backup-before-update/`;
   - sostituisce `app/`, `public/`, `docs/` e per ultimo `index.php`;
   - preserva configurazione, storage e database;
   - in caso di errore tenta rollback automatico dei file.
5. Riapri Jisshi come superadmin: le migrazioni idempotenti aggiornano lo
   schema. Controlla scuole, utenti, registro, manutenzione/cron e backup.

Solo il superadmin può aggiornare. Amministratori scuola, segreteria, docenti,
famiglie e studenti non hanno accesso al bootstrap di aggiornamento.

## Fallback manuale ZIP

Se l'hosting blocca le connessioni HTTPS in uscita:

1. scarica dalla release ufficiale `jisshi-<versione>.zip` e
   `jisshi-<versione>.zip.sha256`;
2. in **Sistema e aggiornamenti** oppure nella pagina bootstrap carica lo ZIP
   e incolla lo SHA-256;
3. il bootstrap verifica comunque checksum, manifest e percorsi prima di
   estrarre/installare.

Se manca **ZipArchive**, abilita l'estensione PHP `zip` oppure estrai lo ZIP
dal file manager dell'hosting e carica `app/` e `public/` accanto a
`index.php`, senza cancellare `jisshi-config.php` o `jisshi-storage/`.

## Migrazione da installazioni precedenti in un unico file

Le installazioni precedenti alla struttura a pacchetto avevano tutta l'applicazione in `index.php`.
Per aggiornarle:

1. fai backup completo/database/cartella;
2. sostituisci il vecchio `index.php` con il bootstrap
   `index.php`, conservando `jisshi-config.php`, `jisshi-storage/` e database;
3. accedi con l'account che aveva installato la piattaforma;
4. avvia download/installazione pacchetto dal bootstrap;
5. al primo avvio dell'applicazione pacchettizzata, le migrazioni promuovono
   l'amministratore installatore a superadmin senza perdere scuole o dati.

Non rieseguire l'installer applicativo su una piattaforma esistente. Se compare
la richiesta di creare una nuova piattaforma, manca probabilmente
`jisshi-config.php`: fermati e ripristina la configurazione dal backup.

## Rollback e ripresa

- Se l'aggiornamento si interrompe, lo stato in
  `jisshi-storage/bootstrap-state.json` consente al superadmin di riprendere
  dallo staging verificato o fare rollback dei file.
- Il backup file precedente resta in
  `jisshi-storage/bootstrap/backup-before-update/`.
- Il rollback file non sostituisce il backup completo/database: se i dati sono
  stati modificati in modo non recuperabile, ripristina anche backup/database
  precedenti, sapendo che sostituiscono lo stato corrente.

## Sicurezza del pacchetto

La verifica attuale usa HTTPS verso GitHub, allowlist host, SHA-256 pubblicato
nella release e manifest interno con hash di ogni file. Una firma crittografica
con chiave pubblica incorporata nel bootstrap resta un rafforzamento futuro:
finché non è introdotta, scaricare bootstrap e ZIP solo dalla release ufficiale
è essenziale.
