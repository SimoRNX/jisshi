<?php
declare(strict_types=1);
/*
 * Costruisce il pacchetto applicativo Jisshi scaricato dal bootstrap.
 * Uso: php tools/build-release.php [versione] [cartella-output]
 * Produce jisshi-<versione>.zip e jisshi-<versione>.zip.sha256.
 * Lo ZIP contiene index.php bootstrap, app/, public/, docs/ e manifest con
 * SHA-256 di ogni file. Non contiene config, storage, test o workflow.
 */
$root = dirname(__DIR__);
$version = $argv[1] ?? '0.4.1';
$outputDir = $argv[2] ?? ($root . '/dist');
if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
    fwrite(STDERR, "Versione non valida: $version\n");
    exit(1);
}
if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "ZipArchive non disponibile.\n");
    exit(1);
}
$files = [];
foreach (['index.php', 'LICENSE', 'README.md', 'CHANGELOG.md'] as $file) {
    if (is_file($root . '/' . $file)) $files[] = $file;
}
foreach (['app', 'public', 'docs'] as $dir) {
    $base = $root . '/' . $dir;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $item) {
        if ($item->isFile() && !$item->isLink()) {
            $files[] = $dir . '/' . str_replace('\\', '/', substr($item->getPathname(), strlen($base) + 1));
        }
    }
}
sort($files);
$files = array_values(array_unique($files));
$manifestFiles = [];
foreach ($files as $relative) {
    $manifestFiles[$relative] = hash_file('sha256', $root . '/' . $relative);
}
$manifest = [
    'app' => 'jisshi',
    'version' => $version,
    'bootstrap' => 'index.php',
    'repository' => 'SimoRNX/jisshi',
    'created_at' => date('c'),
    'files' => $manifestFiles,
];
if (!is_dir($outputDir) && !mkdir($outputDir, 0770, true)) {
    fwrite(STDERR, "Impossibile creare $outputDir\n");
    exit(1);
}
$zipPath = rtrim($outputDir, '/') . '/jisshi-' . $version . '.zip';
@unlink($zipPath);
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "Impossibile creare $zipPath\n");
    exit(1);
}
foreach ($files as $relative) {
    $zip->addFile($root . '/' . $relative, $relative);
}
$zip->addFromString('jisshi-release.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
$zip->close();
$sha = hash_file('sha256', $zipPath);
file_put_contents($zipPath . '.sha256', $sha . '  ' . basename($zipPath) . "\n");
echo $zipPath . "\n";
echo $sha . '  ' . basename($zipPath) . "\n";
echo count($files) + 1 . " file nel pacchetto\n";
