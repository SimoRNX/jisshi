# Runtime Laravel

Applicazione Laravel 13 su PHP 8.4. Il bootstrap nella radice del repository è l'unico file da caricare manualmente su hosting condiviso; il pacchetto release contiene `vendor/` production precompilato, `composer.lock`, SBOM e manifest SHA-256.

Struttura principale:

- `app/Domain/`: moduli di dominio e kernel applicativo;
- `app/Http/Controllers/`: controller HTTP e API;
- `app/Models/`: modelli Eloquent sulle tabelle esistenti, con scope tenant;
- `database/migrations/`: baseline idempotente che adotta lo schema esistente;
- `resources/views/`: layout Blade;
- `routes/`: rotte web, API e scheduler/manutezione.

Configurazione e storage restano fuori dal pacchetto in `jisshi-config.php` e `jisshi-storage/`. Nessun requisito di shell, Composer, Node.js, Redis, worker permanenti o cron sul server.
