# Diario di sviluppo

## 30 dicembre 2026 — Fondamenta e avvio 0.1

- Piattaforma scolastica open source AGPL per tutti gli ordini e per scuole statali, paritarie e private.
- Installazione su hosting condiviso PHP/MySQL tramite bootstrap `index.php`.
- Funzionamento con cron hosting, cron-job.org o senza cron.
- Identità unica per più scuole e ruoli, con isolamento tenant.
- Design system e prototipo di installatore/dashboard.
- Versione 0.1: installatore, registro, segreteria essenziale, area famiglia/studente, comunicazioni, colloqui, import/export, backup e manutenzione.

## 30 dicembre 2026 — Sicurezza e test automatici

- Rafforzati restore, autorizzazioni, audit, token cron, backup, login e validazioni tenant/ruolo.
- Aggiunti CSP/security headers, sessioni con timeout, password policy, limiti import/restore e protezione export CSV.
- Creata suite `tests/run.php` con MariaDB temporanea e scenari HTTP.

## 2026-12-31 — Piattaforma vuota, superadmin e interfaccia leggera (0.1.1)

- L'installer crea una piattaforma vuota con superadmin globale, senza istituto o demo automatici.
- Scuole/demo gestibili solo dal superadmin; demo esplicita, idempotente e rimovibile con conferma forte.
- Backup completo, restore, token cron e manutenzione globale nell'area piattaforma superadmin.
- Migrazione idempotente da v0.1.0 senza perdita dati; amministratore installatore promosso a superadmin.
- Interfaccia leggera/moderna per installer, piattaforma, scuola, login, registro e famiglia.
- Guida aggiornamento e sezione Sistema superadmin.

## 2026-12-31 — Bootstrap e pacchetto applicativo (0.2.0)

- `index.php` scarica, verifica ed estrae la release GitHub.
- Applicazione e asset Bootstrap sono file separati nel pacchetto.
- Aggiornamenti superadmin con staging, backup, rollback e fallback ZIP manuale.
- Test locali: `php tests/run.php` — **120 controlli superati**.
