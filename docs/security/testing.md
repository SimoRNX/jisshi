# Sicurezza e test automatici

Questo documento descrive i controlli tecnici correnti di Jisshi e come verificarli. I controlli aiutano la preparazione ad audit e valutazioni privacy/sicurezza, ma **non garantiscono conformità GDPR né certificazione ISO/IEC 27001**. Servono anche contratti, DPIA, procedure, formazione, gestione incidenti e verifiche indipendenti.

## Controlli applicativi

- Security headers: CSP con nonce per gli script, anti-clickjacking, `nosniff`, referrer policy restrittiva, permissions policy, COOP/CORP e HSTS quando la richiesta è HTTPS.
- Sessioni con cookie `HttpOnly`, `SameSite=Lax`, `Secure` su HTTPS, strict mode, solo cookie, rigenerazione dopo installazione/login/cambio scuola, rotazione CSRF e timeout di inattività/assoluto.
- Login con messaggio generico, verifica password anche per utenti inesistenti, rehash automatico e rate limiting persistente per identificativo e IP. Gli identificativi nei tentativi sono salvati come hash SHA-256.
- Password nuove con almeno 12 caratteri, maiuscola, minuscola, numero e simbolo; hash con `password_hash`.
- CSRF timing-safe sulle azioni POST, inclusi backup ed export.
- Autorizzazioni lato server per tenant, ruolo, classe/materia assegnata e studente collegato.
- Backup completo, export studenti, restore, token cron e audit riservati agli amministratori. La segreteria non può creare amministratori o altri account segreteria.
- Installer con validazione server-side, blocco dopo configurazione, errori generici, storage con protezioni Apache/IIS e credenziali demo mostrate solo se la demo è stata attivata.
- Token cron lungo, accettato solo via POST e header `X-Jisshi-Cron`, confrontato con `hash_equals`.
- Import CSV limitato a 2 MB/5000 studenti, transazionale e validato; export CSV protetto da formula injection.
- Restore con whitelist di tabelle/colonne, valori scalari, checksum, allegati verificati e limiti dimensionali; colonne o allegati malevoli vengono rifiutati prima della sostituzione dei dati.
- Errori utente generici; nei log tecnici viene registrato solo il tipo di errore, senza password, token o dettagli SQL.
- Audit per login, assegnazione ruoli, registro, import, backup, export e restore, senza registrare password o token.

## Test automatici

Comando unico:

```bash
php tests/run.php
```

La suite esegue:

- sintassi PHP e controlli statici di sicurezza;
- installazione reale da solo bootstrap `index.php` con pacchetto locale/mock GitHub su MariaDB temporanea; checksum errato, traversal, aggiornamento preservando config/storage/db, rollback/fallback e permessi superadmin;
- header, cookie, CSRF e password policy;
- login, rate limiting e messaggi generici;
- isolamento genitore/studente, cambio scuola e tenant;
- autorizzazioni docente e segreteria;
- XSS, cross-tenant, backup/export/import/restore;
- restore malevolo rifiutato senza perdita dati;
- manutenzione cron via POST/header e token errato.

Se MariaDB/MySQL è già disponibile, ad esempio in CI, si possono usare:

```bash
JISSHI_TEST_DB_HOST=127.0.0.1 \
JISSHI_TEST_DB_PORT=3306 \
JISSHI_TEST_DB_NAME=jisshi_test \
JISSHI_TEST_DB_USER=jisshi \
JISSHI_TEST_DB_PASS='password-di-test' \
php tests/run.php
```

La suite usa un prefisso tabelle casuale e dati inventati. Non usare mai un database di produzione.

## CI

La suite viene eseguita in GitHub Actions con un servizio MySQL di test. Configurazione equivalente:

```yaml
- name: Test sicurezza e integrazione
  env:
    JISSHI_TEST_DB_HOST: 127.0.0.1
    JISSHI_TEST_DB_PORT: 3306
    JISSHI_TEST_DB_NAME: jisshi_test
    JISSHI_TEST_DB_USER: jisshi
    JISSHI_TEST_DB_PASS: password-di-test-da-allineare-al-servizio-mysql
  run: php tests/run.php
```

La password è solo per il database di test e non deve essere riutilizzata in produzione.

## Rischi residui prima di dati reali

- MFA TOTP, passkey, codici recupero e sessioni revocabili sono implementati; restano da verificare su dispositivi/browser reali e con tecnologie assistive.
- Backup JSON può essere cifrato AES-256-GCM con passphrase; copie separate, custodia chiavi e prove operative restano responsabilità organizzativa.
- Servono penetration test indipendente, test su hosting reali, backup/ripristino operativi, monitoraggio e procedure di incidente.
- SPID/CIE, conservazione documentale, protocollo e integrazioni ministeriali richiedono fasi dedicate.
- Su shared hosting senza HTTPS o con storage nella document root, la protezione dipende anche dalla configurazione del provider.

## Suite corrente

`php tests/run.php` avvia MariaDB e server PHP temporanei e verifica, tra l'altro:

- installer senza campi scuola/demo; installazione con 0 scuole, 1 identità, 1 superadmin e nessuna demo;
- superadmin vede “Piattaforma vuota”, crea scuola reale e amministratore scolastico, sospende/riattiva la scuola;
- amministratore scuola non vede l'area piattaforma, non crea scuole e non scarica backup completo;
- demo assente prima dell'azione esplicita, presente dopo, idempotente e rimovibile solo con conferma forte preservando la scuola reale;
- isolamento genitore/docente/tenant, cambio scuola/ruolo, XSS, CSRF, rate limiting, import/export, backup/restore superadmin e restore malevolo rifiutato;
- migrazione da schema precedente con dati preservati, promozione a superadmin e idempotenza;
- controlli strutturali UI leggera/responsive e assenza asset esterni pesanti.

Esito locale aggiornato a ogni release con conteggio riportato nella pull request.

- percorsi multipli strutturati, plesso principale univoco, sezioni A–Z, migrazione campi testuali, aggiornamento riferimenti ministeriali JSON preferito con fallback CSV/XML, download/parsing streaming, elaborazione a blocchi, tabelle normalizzate, delta, allowlist/staging/checksum/anteprima/rollback e rifiuto esplicito di pagine HTML al posto del dataset.

- avanzamento automatico elaborazione fonti dopo un solo avvio, polling, pausa/annullamento/riprova, coda Aggiorna tutto con errori isolati, consultazione/export record normalizzati senza dati personali, automazione notturna e politica aggiornamento applicativo.


## Identità e PWA

- Passkey WebAuthn con attestazione `none`, algoritmi ES256/RS256, verifica challenge/origine/RP ID/firma/contatore e revoca credenziali.
- Codici di recupero monouso hashati, sessioni registrate e revocabili, MFA TOTP cifrata.
- Manifest installabile, icone generate localmente, service worker versionato con cache limitata ad asset statici e pagina offline; pagine autenticate e API non vengono memorizzate.
- Sottoscrizioni push predisposte con chiavi VAPID generate localmente e payload generici senza dati sensibili.


## API, webhook, backup e ricerca

- API v1 sola lettura: OpenAPI, scope `read`/`reports`, scadenza e revoca token, rate limit per token, paginazione e filtri tenant.
- Webhook HTTPS firmati HMAC SHA-256, segreto cifrato e mostrato una sola volta, coda con retry, payload minimi e rifiuto di host interni/indirizzi privati alla consegna.
- Archivio unico con contenuto allegati gestionali entro 20 MB, checksum su tabelle e allegati, verifica senza ripristino, registro operazioni e politica retention/RPO/RTO.
- Ripristino tenant con nuovi nomi storage per gli allegati e revoca token/webhook del tenant; ripristino completo con revoca token, webhook, sessioni, recovery e push preesistenti.
- Ricerca globale e scadenze dashboard filtrate per tenant, ruolo, studente/classe visibili e visibilità record.
- Postura sicurezza superadmin con PHP, HTTPS, estensioni, storage, manutenzione, MFA/passkey, librerie locali e ultimo backup; penetration test, hosting reali, ACN e ISO restano evidenze esterne.

- Tentativi MFA errati conteggiati nel rate limit login, codici TOTP anti-replay e re-autenticazione password per modifiche MFA.
- Staging backup, snapshot rollback e snapshot pre-ripristino piattaforma cifrati a riposo; ripristino completo con conferma forte.


## Diagnostica e limiti esterni

Il superadmin può scaricare una diagnostica hosting JSON senza segreti o dati personali: versione, PHP, HTTPS, estensioni, storage, cron, librerie locali e limiti. Penetration test indipendente, prove su hosting reali, scuola pilota, accreditamenti e certificazioni richiedono evidenze esterne e non sono dichiarati dalla diagnostica.

- contesto superadmin scuola/ruolo con accesso a tutte le funzioni della sola scuola selezionata, banner, audit e test cross-tenant;
- impersonificazione con motivo, durata, banner, uscita/scadenza, audit, divieto altri superadmin e blocco password/MFA/passkey/azioni sensibili;
- gestione utenti globale/scuola con filtri, dettaglio, inviti, stato, reset sicuro, sessioni, azioni massive, import/export e duplicati.
