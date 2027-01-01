# Cutover Laravel

Stato 0.8.0: runtime Laravel 13 attivo tramite bootstrap `index.php` e front controller `laravel/public/index.php`. Il pacchetto release include vendor production precompilato, composer.lock, SBOM, manifest SHA-256 e asset locali. Configurazione, storage e database esistenti sono preservati; aggiornamento con staging, backup file, ripresa e rollback.

Equivalenza verificata da suite HTTP/MySQL su installazione da solo bootstrap, piattaforma vuota, ruoli/tenant, riferimenti, Gestioni, API/webhook, MFA/passkey, PWA, backup/ripristino, aggiornamento e rollback, oltre a test Laravel per routing, Blade, Eloquent e scope tenant.
