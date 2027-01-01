<?php
declare(strict_types=1);
/* Costruisce pacchetto Laravel precompilato per shared hosting. */
$root = dirname(__DIR__);
$version = $argv[1] ?? '0.8.0';
$outputDir = $argv[2] ?? ($root . '/dist');
if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) { fwrite(STDERR, "Versione non valida: $version\n"); exit(1); }
if (!class_exists('ZipArchive')) { fwrite(STDERR, "ZipArchive non disponibile.\n"); exit(1); }
foreach (['laravel/composer.json','laravel/composer.lock','laravel/vendor/autoload.php','laravel/bootstrap/app.php'] as $required) {
    if (!is_file($root.'/'.$required)) { fwrite(STDERR, "File richiesto mancante: $required. Eseguire composer install --no-dev in laravel/.\n"); exit(1); }
}
$installed=json_decode((string)@file_get_contents($root.'/laravel/vendor/composer/installed.json'),true);
if (!empty($installed['dev']) || !empty($installed['dev-package-names'])) { fwrite(STDERR, "Vendor contiene dipendenze dev: eseguire composer install --no-dev --optimize-autoloader in laravel/.\n"); exit(1); }
$lock = json_decode((string)file_get_contents($root.'/laravel/composer.lock'), true);
$packages = [];
foreach (array_merge($lock['packages'] ?? [], []) as $package) {
    $packages[] = [
        'name'=>$package['name'] ?? '', 'version'=>$package['version'] ?? '',
        'license'=>$package['license'] ?? [], 'source'=>$package['source']['url'] ?? '',
        'reference'=>$package['source']['reference'] ?? '', 'dist_sha1'=>$package['dist']['shasum'] ?? '',
    ];
}
usort($packages, fn($a,$b)=>strcmp($a['name'],$b['name']));
$sbom = ['format'=>'jisshi-sbom-v1','version'=>$version,'php_requirement'=>'^8.4','packages'=>$packages];
$sbomJson = json_encode($sbom, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
$files = [];
foreach (['index.php','LICENSE','README.md','CHANGELOG.md'] as $file) if (is_file($root.'/'.$file)) $files[]=$file;
foreach (['laravel','public','docs'] as $dir) {
    $base=$root.'/'.$dir;
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $item) {
        if (!$item->isFile() || $item->isLink()) continue;
        $relative=$dir.'/'.str_replace('\\','/',substr($item->getPathname(),strlen($base)+1));
        if (str_starts_with($relative,'laravel/tests/')) continue;
        if (str_starts_with($relative,'laravel/storage/') && basename($relative)!=='.gitignore') continue;
        if (preg_match('#^laravel/bootstrap/cache/(?!\\.gitignore$)#',$relative)) continue;
        if (in_array(basename($relative),['.env','.phpunit.result.cache'],true)) continue;
        if (str_contains($relative,'/vendor/bin/')) continue;
        if (preg_match('#^laravel/vendor/.*/(tests?|Tests?)/#',$relative)) continue;
        if (in_array(strtolower(pathinfo($relative,PATHINFO_EXTENSION)),['exe','dll','so','sh','phar','cgi','pl','py'],true)) continue;
        $files[]=$relative;
    }
}
sort($files); $files=array_values(array_unique($files));
$manifestFiles=[];
foreach ($files as $relative) $manifestFiles[$relative]=hash_file('sha256',$root.'/'.$relative);
$manifestFiles['laravel/SBOM.json']=hash('sha256',$sbomJson);
ksort($manifestFiles);
$frameworkVersion='';
foreach ($packages as $package) if ($package['name']==='laravel/framework') $frameworkVersion=$package['version'];
$manifest=['app'=>'jisshi','version'=>$version,'runtime'=>'laravel','framework_version'=>$frameworkVersion,'php_requirement'=>'^8.4','bootstrap'=>'index.php','repository'=>'SimoRNX/jisshi','created_at'=>date('c'),'files'=>$manifestFiles];
if (!is_dir($outputDir) && !mkdir($outputDir,0770,true)) { fwrite(STDERR,"Impossibile creare $outputDir\n"); exit(1); }
$zipPath=rtrim($outputDir,'/').'/jisshi-'.$version.'.zip'; @unlink($zipPath);
$zip=new ZipArchive(); if($zip->open($zipPath,ZipArchive::CREATE)!==true){fwrite(STDERR,"Impossibile creare $zipPath\n");exit(1);}
foreach($files as $relative){$zip->addFile($root.'/'.$relative,$relative); if(method_exists($zip,'setMtimeName'))$zip->setMtimeName($relative,0);}
$zip->addFromString('laravel/SBOM.json',$sbomJson);
$zip->addFromString('jisshi-release.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n");
$zip->close();
$sha=hash_file('sha256',$zipPath);
file_put_contents($zipPath.'.sha256',$sha.'  '.basename($zipPath)."\n");
echo $zipPath."\n".$sha.'  '.basename($zipPath)."\n".(count($files)+2)." file nel pacchetto\n";
