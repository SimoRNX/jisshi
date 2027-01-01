<?php
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
Artisan::command('jisshi:maintenance', function (): void {
    $config = jisshi_config();
    if (!$config) { $this->info('Piattaforma non installata.'); return; }
    $pdo = db($config); create_schema($pdo, $config); migrate_schema($pdo, $config);
    $result = process_jobs($pdo, $config, 20, 20, true);
    $this->info('Manutenzione completata: '.json_encode($result));
})->purpose('Elabora code e manutenzione Jisshi senza worker permanente');
Schedule::command('jisshi:maintenance')->everyFiveMinutes()->withoutOverlapping();
