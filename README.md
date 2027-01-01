# Jisshi

Piattaforma scolastica open source per scuole statali, paritarie e private, per tutti gli ordini di scuola.

Jisshi unisce registro elettronico, segreteria didattica e digitale, valutazione, comunicazioni scuola-famiglia, servizi, pagamenti, personale e amministrazione in un'unica piattaforma multitenant. Una sola identità consente a famiglie, studenti e personale di operare in più scuole e con ruoli diversi, tramite web e un'unica app iOS/Android.

## Stato

Versione **0.8.0**: runtime Laravel 13 su PHP 8.4, MySQL 8/MariaDB 10.6+ e Bootstrap 5.3 locale. un piccolo `index.php` **bootstrap** scarica da GitHub Releases il pacchetto applicativo separato, lo verifica con SHA-256/manifest e lo estrae su shared hosting. L'applicazione crea una **piattaforma vuota con superadmin**, scuole gestite solo dal superadmin, demo solo su richiesta esplicita, interfaccia Bootstrap 5 + design system Jisshi con asset locali, registro, anagrafiche e relazioni strutturate, configurazione guidata per percorsi multipli, plesso principale collegato, sezioni A–Z e indirizzi, riferimenti ministeriali ufficiali aggiornabili in modo controllato con JSON preferito, download/parsing streaming ed elaborazione a blocchi, area famiglia/studente, scrutini e pagelle, comunicazioni, colloqui, import con anteprima, backup completo e selettivo per scuola, avviso aggiornamenti e manutenzione con o senza cron.

Per provarla su hosting condiviso PHP 8.4/MySQL carica **solo il bootstrap `index.php`** nella cartella pubblica e apri l'indirizzo nel browser: scaricherà il pacchetto ufficiale, poi l'installer creerà solo la piattaforma vuota e il superadmin, nessuna scuola e nessuna demo. Se il download HTTPS è bloccato, carica manualmente lo ZIP ufficiale con SHA-256. Guida: [Come aggiornare Jisshi](docs/operations/updating.md).

## Caratteristiche

- software libero con licenza AGPL;
- isolamento rigoroso tra istituzioni;
- privacy e sicurezza progettate fin dall'inizio;
- esportazione completa dei dati in formati aperti;
- accessibilità, semplicità e documentazione in italiano;
- funzioni e flussi documentati con ruoli, scadenze, evidenze, conservazione, privacy, sicurezza e accessibilità applicabili;
- installazione su hosting condiviso PHP 8.4/MySQL caricando manualmente solo il bootstrap `index.php`; codice, template, Bootstrap, icone e asset arrivano nel pacchetto release separato, anche senza cron job.

## Documentazione

- [Indice della documentazione](docs/README.md)
- [Changelog](CHANGELOG.md)
- [Visione e perimetro](docs/product/vision.md)
- [Mappa dei moduli](docs/product/module-map.md)
- [Architettura](docs/architecture/overview.md)
- [Installazione su hosting condiviso](docs/architecture/shared-hosting.md)
- [Decisioni architetturali](docs/architecture/decisions.md)
- [Modello dati iniziale](docs/architecture/data-model.md)
- [Ruoli e permessi](docs/product/roles-permissions.md)
- [Anagrafiche, relazioni e configurazione](docs/product/registry-configuration.md)
- [Sicurezza](docs/security/threat-model.md)
- [Privacy e conformità](docs/compliance/privacy-compliance.md)
- [Roadmap](docs/product/roadmap.md)
- [Attività pianificate](docs/product/backlog.md)
- [Design system e interfacce](docs/design/design-system.md)
- [Prima versione utilizzabile](docs/product/first-usable-release.md)
- [Come aggiornare Jisshi](docs/operations/updating.md)

## Licenza e marchio

Il codice è distribuito con licenza GNU Affero General Public License. Nome, logo e identità Jisshi sono separati dal codice; vedi [TRADEMARK.md](TRADEMARK.md).
