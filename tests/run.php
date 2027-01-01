<?php
declare(strict_types=1);

/*
 * Test Jisshi senza dipendenze a pagamento.
 * Uso: php tests/run.php
 * Costruisce il pacchetto release e lo serve da un mock GitHub locale:
 * l'app temporanea parte da solo bootstrap index.php.
 * Opzionale: JISSHI_TEST_DB_HOST/PORT/NAME/USER/PASS per usare MySQL/MariaDB esistente.
 * Senza variabili DB, avvia una MariaDB temporanea se i binari sono disponibili.
 */

$root = dirname(__DIR__);
$failures = [];
$checks = 0;
$processes = [];
$tempDirs = [];

function check(bool $condition, string $label): void {
    global $failures, $checks;
    $checks++;
    if ($condition) {
        echo "[OK] $label\n";
    } else {
        echo "[FAIL] $label\n";
        $failures[] = $label;
    }
}
function contains(string $haystack, string $needle): bool { return str_contains($haystack, $needle); }
function run_cmd(array $command): array {
    $cmd = implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1';
    exec($cmd, $out, $code);
    return [$code, implode("\n", $out)];
}
function free_port(): int {
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$socket) throw new RuntimeException('Porta libera non disponibile');
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    return (int)substr($name, strrpos($name, ':') + 1);
}
function wait_tcp(int $port, int $seconds = 30): bool {
    $deadline = time() + $seconds;
    while (time() < $deadline) {
        $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 1);
        if ($fp) { fclose($fp); return true; }
        usleep(200000);
    }
    return false;
}
function start_process(array $command, string $logFile) {
    global $processes;
    $descriptors = [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']];
    $process = proc_open($command, $descriptors, $pipes);
    if (!is_resource($process)) throw new RuntimeException('Impossibile avviare: ' . implode(' ', $command));
    fclose($pipes[0]);
    $processes[] = $process;
    return $process;
}
function cleanup(): void {
    global $processes, $tempDirs;
    foreach (array_reverse($processes) as $process) {
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
    }
    if (getenv('JISSHI_TEST_KEEP')) return;
    foreach ($tempDirs as $dir) {
        if (is_dir($dir)) exec('rm -rf ' . escapeshellarg($dir));
    }
}
register_shutdown_function('cleanup');

function http(string $method, string $url, ?string $cookieJar = null, array $fields = [], array $headers = [], array $files = []): array {
    $args = ['curl', '-sS', '-i', '-X', $method];
    if ($cookieJar) { $args[] = '-b'; $args[] = $cookieJar; $args[] = '-c'; $args[] = $cookieJar; }
    foreach ($headers as $header) { $args[] = '-H'; $args[] = $header; }
    foreach ($fields as $key => $value) {
        foreach ((array)$value as $subKey => $item) {
            $fieldName = is_array($value) ? $key . '[' . $subKey . ']' : $key;
            if ($files) { $args[] = '-F'; $args[] = $fieldName . '=' . $item; }
            else { $args[] = '--data-urlencode'; $args[] = $fieldName . '=' . $item; }
        }
    }
    foreach ($files as $key => $path) { $args[] = '-F'; $args[] = $key . '=@' . $path; }
    $args[] = $url;
    [$code, $raw] = run_cmd($args);
    if ($code !== 0) throw new RuntimeException('curl fallito: ' . $raw);
    $parts = preg_split("/\r\n\r\n|\n\n/", $raw, 2);
    $head = $parts[0] ?? '';
    $body = $parts[1] ?? '';
    preg_match('/HTTP\/[0-9.]+ ([0-9]+)/', $head, $m);
    return ['status' => (int)($m[1] ?? 0), 'headers' => $head, 'body' => $body];
}
function csrf(string $body): string {
    if (!preg_match('/name="_csrf" value="([^"]+)"/', $body, $m)) throw new RuntimeException('CSRF non trovato');
    return $m[1];
}
function login(string $base, string $jar, string $email, string $password): array {
    $page = http('GET', $base, $jar);
    return http('POST', $base, $jar, [
        '_csrf' => csrf($page['body']), 'action' => 'login', 'email' => $email, 'password' => $password,
    ]);
}

// --- Test statici ---
$index = file_get_contents($root . '/index.php');
$application = '';
foreach (glob($root . '/laravel/app/Domain/*.php') ?: [] as $domainFile) $application .= file_get_contents($domainFile);
$application .= file_get_contents($root . '/laravel/resources/views/layouts/app.blade.php');
$phpBinary = getenv('JISSHI_TEST_PHP') ?: PHP_BINARY;
foreach (['index.php', 'laravel/bootstrap/app.php', 'laravel/routes/web.php', 'tools/build-release.php', 'tests/run.php'] as $file) {
    [$code] = run_cmd([$phpBinary, '-l', $root . '/' . $file]);
    check($code === 0, "Sintassi PHP: $file");
}
check(contains($application, 'Content-Security-Policy') && contains($index, 'Content-Security-Policy'), 'CSP presente');
check(contains($application, "style-src 'self'"), 'CSP consente fogli di stile locali');
check(!contains($application, "style-src 'unsafe-inline'"), 'CSP senza stili inline non sicuri');
check(contains($application, 'Strict-Transport-Security'), 'HSTS su HTTPS presente');
check(contains($application, "'cookie_httponly'=>true") && contains($application, "'cookie_samesite'=>'Lax'") && contains($application, "'cookie_secure'=>is_https()"), 'Cookie sessione HttpOnly/SameSite/Secure su HTTPS');
check(contains($application, 'session_regenerate_id(true)'), 'Rigenerazione sessione presente');
check(contains($application, 'login_attempts') && contains($application, 'Retry-After'), 'Rate limiting login presente');
check(contains($application, 'hash_equals($expected,$provided)'), 'Token cron con confronto timing-safe');
check(contains($application, 'backup_columns()'), 'Whitelist colonne restore presente');
check(!preg_match('/\b(eval|unserialize)\s*\(/', $index . $application), 'Nessun eval/unserialize');
check(!contains($index . $application, '$_REQUEST'), 'Nessun uso di $_REQUEST');
check(!contains($application, "h(\$e->getMessage())"), 'Errori DB senza dettaglio tecnico');
check(contains($application, 'demo_enabled'), 'Credenziali demo mostrate solo se demo attiva');
check(contains($application, 'Piattaforma vuota') && contains($application, 'superadmin_name'), 'Installer crea piattaforma vuota con superadmin');
check(!contains($application, 'name="school_name"') && !contains($application, 'name="demo"'), 'Installer senza campi scuola/demo');
check(contains($application, 'require_superadmin') && contains($application, 'platform_roles'), 'Gestione scuole riservata al superadmin');
check(contains($application,'superadmin_tenant_context')&&contains($application,'Stai impersonando')&&contains($application,'impersonation_blocked_action')&&contains($application,'users_management_html'),'Contesto superadmin, impersonificazione e gestione utenti presenti');
check(contains($application, 'empty-state') && contains($application, 'sidebar') && contains($application, 'mobile-nav') && contains($application, 'viewport-fit=cover'), 'Shell professionale responsive presente');
$css = file_get_contents($root . '/public/assets/css/jisshi.css');
$js = file_get_contents($root . '/public/assets/js/jisshi.js');
check(contains($css, '--j-navy') && contains($css, '.attendance-options') && contains($css, 'prefers-reduced-motion') && contains($css, 'prefers-contrast'), 'Design system sobrio e accessibile presente');
check(contains($application, 'skip-link') && contains($application, 'aria-current="page"') && contains($application, 'aria-label="Navigazione mobile"'), 'Navigazione accessibile presente');
check(contains($application, "'parent' => ['classes', 'people', 'admin']") && contains($application, 'Registro elettronico'), 'Navigazione per ruolo e titoli pagina in italiano');
check(contains($application, 'install-shell') && contains($application, 'auth-shell') && contains($application, 'progress-steps'), 'Installer e accesso guidati presenti');
check(contains($index, 'class="shell"') && contains($index, 'class="steps"') && contains($index, 'Bootstrap installer'), 'Bootstrap installer coerente presente');
check(contains($application, 'attendance-options') && contains($application, 'type="radio" name="attendance['), 'Appello con controlli di presenza espliciti');
check(contains($js, 'data-password-toggle') && contains($js, 'mobile-nav a.active'), 'Miglioramenti JavaScript accessibili presenti');
check(!preg_match('/https?:\/\/(cdn|unpkg|jsdelivr)/i', $index . $application), 'Nessun asset CDN');
check(!preg_match('/https?:\/\//i', $css . $js) && !preg_match('/(googleapis|gstatic|gtag|analytics|tracker)/i', $index . $application . $css . $js), 'Nessun tracker, font remoto o analytics');
check(contains($application,'Percorsi presenti nell’istituto')&&contains($application,'Prima sede/plesso')&&contains($application,'tenant_levels')&&contains($application,'is_primary'),'Percorsi multipli e plesso principale strutturati');
check(contains($css,'--j-control-height:48px')&&contains($css,'prefers-color-scheme:dark'),'Controlli UI omologati e tema scuro di sistema');
check(contains($application,'app_update_banner')&&contains($application,'Ricorda più tardi')&&contains($application,'api.github.com/repos/SimoRNX/jisshi/releases/latest'),'Avviso aggiornamento superadmin presente');
check(contains($application,'assessment_periods')&&contains($application,'generate_report_cards')&&contains($application,'Pubblica pagella'),'Scrutini e pagelle presenti');
check(contains($application,'tenant_backup_data')&&contains($application,'RIPRISTINA TENANT')&&contains($application,'aes-256-gcm'),'Backup tenant selettivo con anteprima e cifratura');
check(contains($application, 'Come aggiornare') && contains($application, 'bootstrap_update'), 'Aggiornamento bootstrap in area Sistema');

check(strlen($index) < 60000 && !contains($index, 'function platform_page'), 'Bootstrap index.php non contiene tutta l’applicazione');
check(contains($index, 'api.github.com/repos/') && contains($index, 'jb_install_package'), 'Bootstrap scarica pacchetto da GitHub Releases');
check(contains($index, 'Checksum SHA-256 non corrispondente') && contains($index, 'jisshi-release.json'), 'Bootstrap verifica SHA-256 e manifest');
check(contains($index, 'backup-before-update') && contains($index, 'jb_rollback'), 'Bootstrap staging/backup/rollback presenti');
check(is_file($root . '/public/assets/vendor/bootstrap/css/bootstrap.min.css') && is_file($root . '/public/assets/vendor/bootstrap/js/bootstrap.bundle.min.js'), 'Bootstrap 5 locale nel pacchetto');
check(is_file($root . '/public/assets/vendor/bootstrap-icons/bootstrap-icons.svg') && is_file($root . '/public/assets/css/jisshi.css'), 'Bootstrap Icons e design system Jisshi separati');
check(contains($application, 'public/assets/vendor/bootstrap/css/bootstrap.min.css?v='), 'Layout usa asset Bootstrap locali con versione anti-cache');
check(substr_count($application, '?v={{ $version }}') >= 4, 'Asset CSS/JS/icone versionati dopo aggiornamento');

// --- Database di test ---
$db = [
    'host' => getenv('JISSHI_TEST_DB_HOST') ?: null,
    'port' => (int)(getenv('JISSHI_TEST_DB_PORT') ?: 3306),
    'name' => getenv('JISSHI_TEST_DB_NAME') ?: 'jisshi_test',
    'user' => getenv('JISSHI_TEST_DB_USER') ?: 'jisshi',
    'pass' => getenv('JISSHI_TEST_DB_PASS') ?: '',
];
$prefix = 'jtest_' . bin2hex(random_bytes(3)) . '_';

if (!$db['host']) {
    $mariadbd = trim((string)shell_exec('command -v mariadbd || command -v mysqld'));
    $installDb = trim((string)shell_exec('command -v mariadb-install-db || command -v mysql_install_db'));
    $mysql = trim((string)shell_exec('command -v mariadb || command -v mysql'));
    if (!$mariadbd || !$installDb || !$mysql) {
        echo "[SKIP] MariaDB/MySQL locale non disponibile: eseguiti solo test statici.\n";
        echo $failures ? "FALLITI: " . count($failures) . "/$checks\n" : "Tutti i test statici superati ($checks controlli).\n";
        exit($failures ? 1 : 0);
    }
    $tmp = sys_get_temp_dir() . '/jisshi-test-' . bin2hex(random_bytes(6));
    $tempDirs[] = $tmp;
    mkdir($tmp . '/data', 0770, true);
    mkdir($tmp . '/run', 0770, true);
    [$code, $out] = run_cmd([$installDb, '--datadir=' . $tmp . '/data', '--auth-root-authentication-method=normal', '--skip-test-db']);
    check($code === 0, 'Inizializzazione MariaDB temporanea');
    if ($code !== 0) { echo $out . "\n"; exit(1); }
    $db['host'] = '127.0.0.1';
    $db['port'] = free_port();
    $db['name'] = 'jisshi_test';
    $db['user'] = 'jisshi';
    $db['pass'] = 'JisshiTest2026!';
    $socket = $tmp . '/run/mysql.sock';
    start_process([$mariadbd, '--user=' . (getenv('USER') ?: 'root'), '--datadir=' . $tmp . '/data', '--socket=' . $socket, '--pid-file=' . $tmp . '/run/mysql.pid',
        '--bind-address=127.0.0.1', '--port=' . $db['port'], '--skip-name-resolve'], $tmp . '/mariadb.log');
    check(wait_tcp($db['port']), 'MariaDB temporanea raggiungibile');
    $sql = "CREATE DATABASE {$db['name']} CHARACTER SET utf8mb4; CREATE USER '{$db['user']}'@'127.0.0.1' IDENTIFIED BY '{$db['pass']}'; CREATE USER '{$db['user']}'@'localhost' IDENTIFIED BY '{$db['pass']}'; GRANT ALL ON {$db['name']}.* TO '{$db['user']}'@'127.0.0.1'; GRANT ALL ON {$db['name']}.* TO '{$db['user']}'@'localhost'; FLUSH PRIVILEGES;";
    [$code, $out] = run_cmd([$mysql, '--socket=' . $socket, '-uroot', '-e', $sql]);
    check($code === 0, 'Creazione database/utente di test');
    if ($code !== 0) { echo $out . "\n"; exit(1); }
} else {
    $tmp = sys_get_temp_dir() . '/jisshi-test-' . bin2hex(random_bytes(6));
    $tempDirs[] = $tmp;
    mkdir($tmp, 0770, true);
}

// --- Pacchetto release + mock GitHub + solo bootstrap index.php ---
$packageDir = $tmp . '/release';
mkdir($packageDir, 0770, true);
[$buildCode, $buildOut] = run_cmd([$phpBinary, $root . '/tools/build-release.php', '0.8.0', $packageDir]);
check($buildCode === 0 && is_file($packageDir . '/jisshi-0.8.0.zip') && is_file($packageDir . '/jisshi-0.8.0.zip.sha256'), 'Builder pacchetto ZIP + SHA-256');
$packageSha = hash_file('sha256', $packageDir . '/jisshi-0.8.0.zip');
$mockPort = free_port();
$mockRouter = $tmp . '/mock-github.php';
file_put_contents($mockRouter, '<?php $path=parse_url($_SERVER["REQUEST_URI"],PHP_URL_PATH); $dir=' . var_export($packageDir, true) . ';'
    . ' if($path==="/latest"){header("Content-Type: application/json"); echo json_encode(["tag_name"=>"v0.8.0","assets"=>[['
    . '"name"=>"jisshi-0.8.0.zip","browser_download_url"=>"http://127.0.0.1:' . $mockPort . '/jisshi-0.8.0.zip"],['
    . '"name"=>"jisshi-0.8.0.zip.sha256","browser_download_url"=>"http://127.0.0.1:' . $mockPort . '/jisshi-0.8.0.zip.sha256"]]]); exit;}'
    . ' $file=$dir.$path; if(is_file($file)){header("Content-Type: application/octet-stream"); readfile($file); exit;} http_response_code(404);');
start_process([$phpBinary, '-S', '127.0.0.1:' . $mockPort, $mockRouter], $tmp . '/mock-github.log');
check(wait_tcp($mockPort), 'Mock GitHub Releases raggiungibile');
$mockApi = 'http://127.0.0.1:' . $mockPort . '/latest';

$app = $tmp . '/app';
mkdir($app, 0770, true);
mkdir($tmp . '/sessions', 0770, true);
copy($root . '/index.php', $app . '/index.php');
check(!is_file($app . '/laravel/public/index.php') && !is_dir($app . '/public'), 'Hosting iniziale contiene solo bootstrap index.php');
$webPort = free_port();
start_process(['sh', '-c', 'JISSHI_BOOTSTRAP_TEST_MODE=1 JISSHI_BOOTSTRAP_API_URL=' . escapeshellarg($mockApi)
    . ' exec ' . escapeshellarg($phpBinary) . ' -d upload_max_filesize=64M -d post_max_size=64M -d memory_limit=512M -d session.save_path=' . escapeshellarg($tmp . '/sessions') . ' -S 127.0.0.1:' . $webPort . ' -t ' . escapeshellarg($app)], $tmp . '/php.log');
check(wait_tcp($webPort), 'Server PHP di test raggiungibile');
$base = 'http://127.0.0.1:' . $webPort . '/index.php';
$jar = fn(string $name): string => $tmp . '/' . $name . '.cookies';

$bootstrapPage = http('GET', $base, $jar('installer'));
check($bootstrapPage['status'] === 200 && contains($bootstrapPage['body'], 'Scarica e installa da GitHub'), 'Bootstrap installer raggiungibile');
$bootstrapHeaders = $bootstrapPage['headers'];
$badShaUpload = http('POST', $base, $jar('installer'), ['_csrf'=>csrf($bootstrapPage['body']),'action'=>'bootstrap_upload_install','sha256'=>str_repeat('0',64)], [], ['package'=>$packageDir . '/jisshi-0.8.0.zip']);
check(contains($badShaUpload['body'], 'Checksum SHA-256 non corrispondente') && !is_file($app . '/laravel/public/index.php'), 'Checksum errato rifiutato prima estrazione');
$traversalZip = $tmp . '/traversal.zip';
$zip = new ZipArchive(); $zip->open($traversalZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('../evil.php', '<?php echo 1;'); $zip->close();
$bootstrapPage = http('GET', $base, $jar('installer'));
$traversalUpload = http('POST', $base, $jar('installer'), ['_csrf'=>csrf($bootstrapPage['body']),'action'=>'bootstrap_upload_install','sha256'=>hash_file('sha256',$traversalZip)], [], ['package'=>$traversalZip]);
check(contains($traversalUpload['body'], 'percorso non consentito') && !is_file($tmp . '/evil.php'), 'Path traversal nel ZIP rifiutato');
$bootstrapPage = http('GET', $base, $jar('installer'));
$packageInstalled = http('POST', $base, $jar('installer'), ['_csrf'=>csrf($bootstrapPage['body']),'action'=>'bootstrap_install']);
check(contains($packageInstalled['body'], 'Pacchetto Jisshi 0.8.0 installato'), 'Bootstrap scarica pacchetto da mock GitHub');
check(is_file($app . '/laravel/public/index.php') && is_file($app . '/public/assets/vendor/bootstrap/css/bootstrap.min.css'), 'Pacchetto estratto con Laravel e asset separati');
check(is_file($app . '/jisshi-storage/installed-release.json'), 'Manifest installato registrato in storage');

$installer = http('GET', $base, $jar('installer'));
check($installer['status'] === 200 && contains($installer['body'], 'Configura la piattaforma'), 'Installatore applicativo raggiungibile');
check(contains($installer['headers'], 'Content-Security-Policy:') && contains($installer['headers'], "style-src 'self'"), 'Header CSP in risposta con stili locali consentiti');
check(contains($installer['headers'], 'X-Frame-Options: DENY'), 'Header anti-clickjacking');
check(contains($installer['headers'], 'X-Content-Type-Options: nosniff'), 'Header nosniff');
check(preg_match('/Set-Cookie:.*HttpOnly/i', $bootstrapHeaders) === 1, 'Cookie HttpOnly');
check(preg_match('/Set-Cookie:.*SameSite=Lax/i', $bootstrapHeaders) === 1, 'Cookie SameSite=Lax');

$installFields = [
    'action' => 'install', 'db_host' => $db['host'], 'db_port' => (string)$db['port'], 'db_name' => $db['name'],
    'db_user' => $db['user'], 'db_pass' => $db['pass'], 'db_prefix' => $prefix,
    'cron_mode' => 'none',
    'superadmin_name' => 'Superadmin Test', 'superadmin_email' => 'superadmin@test.local', 'superadmin_password' => 'Superadmin2026!',
];
$noCsrf = http('POST', $base, $jar('installer'), $installFields);
check($noCsrf['status'] === 419, 'Installazione senza CSRF rifiutata');

$weak = $installFields;
$weak['_csrf'] = csrf($installer['body']);
$weak['superadmin_password'] = 'debole';
$weakResult = http('POST', $base, $jar('installer'), $weak);
check(contains($weakResult['body'], 'almeno 12 caratteri'), 'Password debole rifiutata');

$installer = http('GET', $base, $jar('installer'));
$installFields['_csrf'] = csrf($installer['body']);
$installed = http('POST', $base, $jar('installer'), $installFields);
check($installed['status'] === 302 && contains($installed['headers'], 'page=platform'), 'Installazione piattaforma vuota completata');
check(is_file($app . '/jisshi-config.php'), 'Configurazione creata');
check(is_file($app . '/jisshi-storage/.htaccess'), 'Storage protetto creato');
$config = require $app . '/jisshi-config.php';
check(strlen((string)$config['cron_token']) >= 32, 'Token cron lungo generato');

$afterInstall = http('GET', $base, $jar('anon'));
check(contains($afterInstall['body'], '<h1>Accedi</h1>') && !contains($afterInstall['body'], 'Configura la piattaforma'), 'Installatore bloccato dopo installazione');
check(!contains($afterInstall['body'], 'Account demo'), 'Demo assente dopo installazione');

$wrong = login($base, $jar('wrong'), 'admin@jisshi.local', 'password-sbagliata');
check(contains($wrong['body'], 'Email o password non corrette.'), 'Login errato con messaggio generico');

// Piattaforma vuota e superadmin.
$pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$q = fn(string $sql, array $params = []) => (function () use ($pdo, $sql, $params) { $st = $pdo->prepare($sql); $st->execute($params); return $st->fetch(PDO::FETCH_ASSOC); })();
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}tenants`")['c'] === 0, 'Installazione crea 0 scuole');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}identities`")['c'] === 1, 'Installazione crea 1 identità');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}platform_roles` WHERE role='superadmin'")['c'] === 1, 'Installazione crea 1 superadmin');
$platform = http('GET', $base . '?page=platform', $jar('installer'));
check(contains($platform['body'], 'Piattaforma vuota') && contains($platform['body'], 'Installa scuola demo'), 'Superadmin vede piattaforma vuota');
$createSchool = http('POST', $base . '?page=platform', $jar('installer'), [
    '_csrf' => csrf($platform['body']), 'action' => 'create_school', 'name' => 'Scuola Reale Test', 'code' => 'TEST000001',
    'type' => 'statale', 'level_codes' => ['primaria','secondaria_1'], 'primary_campus_name' => 'Sede centrale', 'primary_campus_code' => 'SEDE', 'primary_campus_city' => 'Roma',
    'admin_name' => 'Admin Scuola', 'admin_email' => 'admin-scuola@test.local',
]);
$platformAfterSchool = http('GET', $base . '?page=platform', $jar('installer'));
check(contains($platformAfterSchool['body'], 'Scuola creata') && contains($platformAfterSchool['body'], 'Scuola Reale Test'), 'Superadmin crea scuola reale e admin scolastico');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}tenants` WHERE is_demo=0")['c'] === 1, 'Scuola reale registrata come non demo');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}tenant_levels`")['c']===2,'Percorsi multipli salvati in relazione');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}campuses` WHERE is_primary=1")['c']===1,'Prima sede collegata e principale');
check(contains($platformAfterSchool['body'],'value="tenant:')&&contains($platformAfterSchool['body'],'Scuola Reale Test · Scuola · Attiva'),'Selettore superadmin mostra scuola reale senza membership');
check(contains($platformAfterSchool['body'], 'Link di invito monouso'), 'Creazione scuola genera invito amministratore');
preg_match('/token=([A-Za-z0-9_-]+)/', html_entity_decode($platformAfterSchool['body']), $inviteMatch);
$schoolAdminInvite = $inviteMatch[1] ?? '';
$activation = http('GET', $base . '?page=activate&token=' . urlencode($schoolAdminInvite), $jar('schooladmin'));
check(contains($activation['body'], 'Attiva il tuo accesso') && contains($activation['body'], 'Scuola Reale Test'), 'Pagina attivazione invito amministratore');
http('POST', $base . '?page=activate&token=' . urlencode($schoolAdminInvite), $jar('schooladmin'), [
    '_csrf' => csrf($activation['body']), 'action' => 'activate_invite', 'token' => $schoolAdminInvite,
    'name' => 'Admin Scuola', 'password' => 'AdminScuola2026!', 'password_confirm' => 'AdminScuola2026!',
]);
$activationReuse = http('GET', $base . '?page=activate&token=' . urlencode($schoolAdminInvite), $jar('schooladmin-reuse'));
check(contains($activationReuse['body'], 'già utilizzato'), 'Invito monouso non riutilizzabile');
$schoolAdminLogin = login($base, $jar('schooladmin'), 'admin-scuola@test.local', 'AdminScuola2026!');
check($schoolAdminLogin['status'] === 302 && contains($schoolAdminLogin['headers'], 'page=dashboard'), 'Login amministratore scuola');
$schoolAdminPlatform = http('GET', $base . '?page=platform', $jar('schooladmin'));
check($schoolAdminPlatform['status'] === 403 && contains($schoolAdminPlatform['body'], 'Area riservata al superadmin'), 'Admin scuola non vede area piattaforma');
$schoolAdminDashboard = http('GET', $base . '?page=dashboard', $jar('schooladmin'));
$forbiddenCreate = http('POST', $base . '?page=platform', $jar('schooladmin'), [
    '_csrf' => csrf($schoolAdminDashboard['body']), 'action' => 'create_school', 'name' => 'Scuola Vietata', 'code' => 'VIETATA001',
    'type' => 'privata', 'level_codes' => ['primaria'], 'primary_campus_name' => 'Sede', 'admin_name' => 'X', 'admin_email' => 'x@test.local',
]);
check($forbiddenCreate['status'] === 403, 'Admin scuola non crea scuole');
$realTenant = $q("SELECT id FROM `{$prefix}tenants` WHERE code='TEST000001'");
$platform = http('GET', $base . '?page=platform', $jar('installer'));
http('POST', $base . '?page=platform', $jar('installer'), [
    '_csrf' => csrf($platform['body']), 'action' => 'update_school', 'tenant_id' => (string)$realTenant['id'],
    'name' => 'Scuola Reale Test', 'type' => 'statale', 'level_codes' => ['primaria','secondaria_1'], 'status_action' => 'suspend',
]);
$suspended = http('GET', $base . '?page=dashboard', $jar('schooladmin'));
check(contains($suspended['body'], 'Scuola non attiva'), 'Scuola sospesa blocca contesto tenant');
$platform = http('GET', $base . '?page=platform', $jar('installer'));
http('POST', $base . '?page=platform', $jar('installer'), [
    '_csrf' => csrf($platform['body']), 'action' => 'update_school', 'tenant_id' => (string)$realTenant['id'],
    'name' => 'Scuola Reale Test', 'type' => 'statale', 'level_codes' => ['primaria','secondaria_1'], 'status_action' => 'activate',
]);
$reactivated = http('GET', $base . '?page=dashboard', $jar('schooladmin'));
check(contains($reactivated['body'], 'Scuola Reale Test'), 'Superadmin riattiva scuola');
// Demo solo su azione esplicita e idempotente.
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}tenants` WHERE is_demo=1")['c'] === 0, 'Demo assente prima dell’azione esplicita');
$platform = http('GET', $base . '?page=platform', $jar('installer'));
http('POST', $base . '?page=platform', $jar('installer'), ['_csrf' => csrf($platform['body']), 'action' => 'install_demo']);
$platformAfterDemo = http('GET', $base . '?page=platform', $jar('installer'));
check(contains($platformAfterDemo['body'], 'Scuola demo installata') && (int)$q("SELECT COUNT(*) c FROM `{$prefix}tenants` WHERE is_demo=1")['c'] === 2, 'Demo presente dopo azione superadmin');
http('POST', $base . '?page=platform', $jar('installer'), ['_csrf' => csrf($platformAfterDemo['body']), 'action' => 'install_demo']);
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}tenants` WHERE is_demo=1")['c'] === 2, 'Installazione demo idempotente');
check(contains($platformAfterDemo['body'],'Scuole')&&contains($platformAfterDemo['body'],'Demo'),'Selettore distingue scuole reali demo e ruoli');
$realTenantId=(int)$q("SELECT id FROM `{$prefix}tenants` WHERE code='TEST000001'")['id'];
$switchTenant=http('POST',$base.'?page=platform',$jar('installer'),['_csrf'=>csrf($platformAfterDemo['body']),'action'=>'switch_context','context'=>'tenant:'.$realTenantId]);
check($switchTenant['status']===302&&contains($switchTenant['headers'],'#school-'.$realTenantId),'Superadmin seleziona scuola reale in gestione piattaforma');
$platformTenant=http('GET',$base.'?page=platform',$jar('installer'));
check(contains($platformTenant['body'],'Superadmin · gestione piattaforma'),'Contesto scuola reale distinto dai dati didattici');
$pdo->prepare("INSERT INTO `{$prefix}settings` (k,v) VALUES ('app_update_status',?) ON DUPLICATE KEY UPDATE v=VALUES(v)")->execute([json_encode(['checked_at'=>date('Y-m-d H:i:s'),'available'=>true,'available_version'=>'9.9.9','name'=>'Jisshi v9.9.9','published_at'=>date('c'),'notes'=>'Novità sintetiche'])]);
$platformUpdate=http('GET',$base.'?page=platform',$jar('installer'));
check(contains($platformUpdate['body'],'Aggiornamento disponibile')&&contains($platformUpdate['body'],'Aggiorna ora')&&contains($platformUpdate['body'],'Novità sintetiche'),'Banner aggiornamento con note e azioni');
http('POST',$base.'?page=platform',$jar('installer'),['_csrf'=>csrf($platformUpdate['body']),'action'=>'snooze_app_update']);
$platformSnoozed=http('GET',$base.'?page=platform',$jar('installer'));
check(!contains($platformSnoozed['body'],'Aggiornamento disponibile'),'Ricorda più tardi nasconde avviso aggiornamento');
$loginWithDemo = http('GET', $base, $jar('anon2'));
check(contains($loginWithDemo['body'], 'Account demo'), 'Account demo visibili solo dopo installazione demo');

// Genitore: isolamento figli e tenant.
$parentLogin = login($base, $jar('parent'), 'genitore@jisshi.local', 'JisshiDemo2026!');
check($parentLogin['status'] === 302, 'Login genitore');
$people = http('GET', $base . '?page=people', $jar('parent'));
check(contains($people['body'], 'Giulia Rossi'), 'Genitore vede la figlia collegata');
check(!contains($people['body'], 'Luca Bianchi') && !contains($people['body'], 'Sofia Verdi'), 'Genitore non vede altri studenti');
check(!contains($people['body'], 'segreteria@jisshi.local'), 'Genitore non vede email del personale');
$adminAsParent = http('GET', $base . '?page=admin', $jar('parent'));
check(!contains($adminAsParent['body'], 'Audit scuola') && !contains($adminAsParent['body'], 'X-Jisshi-Cron'), 'Genitore non vede audit/token cron');
preg_match_all('/<option value="(membership:[0-9]+)"[^>]*>([^<]+)<\/option>/', $people['body'], $options, PREG_SET_ORDER);
$lumenMembership = null;
foreach ($options as $option) if (contains($option[2], 'Lumen')) $lumenMembership = $option[1];
check($lumenMembership !== null, 'Membership seconda scuola presente');
$switch = http('POST', $base, $jar('parent'), ['_csrf' => csrf($people['body']), 'action' => 'switch_context', 'context' => (string)$lumenMembership]);
check($switch['status'] === 302, 'Cambio scuola/ruolo');
$peopleLumen = http('GET', $base . '?page=people', $jar('parent'));
check(contains($peopleLumen['body'], 'Teo Rossi') && !contains($peopleLumen['body'], 'Giulia Rossi'), 'Isolamento tenant dopo cambio contesto');

// Docente: niente voti a classi non assegnate.
$teacherLogin = login($base, $jar('teacher'), 'docente@jisshi.local', 'JisshiDemo2026!');
check($teacherLogin['status'] === 302, 'Login docente');
$sofia = $q("SELECT id FROM `{$prefix}students` WHERE first_name='Sofia'");
$math = $q("SELECT s.id FROM `{$prefix}subjects` s JOIN `{$prefix}tenants` t ON t.id=s.tenant_id WHERE s.name='Scienze' AND t.code='RMIC000001'");
$gradesPage = http('GET', $base . '?page=grades', $jar('teacher'));
$badGrade = http('POST', $base . '?page=grades', $jar('teacher'), [
    '_csrf' => csrf($gradesPage['body']), 'action' => 'create_grade', 'student_id' => (string)$sofia['id'],
    'subject_id' => (string)$math['id'], 'grade_date' => date('Y-m-d'), 'value' => '9', 'description' => 'Test', 'published' => '1',
]);
$gradesAfter = http('GET', $base . '?page=grades', $jar('teacher'));
check(contains($gradesAfter['body'], 'Non sei assegnato'), 'Docente non valuta classi non assegnate');

// Segreteria: niente backup/token/admin.
$secretaryLogin = login($base, $jar('secretary'), 'segreteria@jisshi.local', 'JisshiDemo2026!');
check($secretaryLogin['status'] === 302, 'Login segreteria');
$secretaryAdmin = http('GET', $base . '?page=admin', $jar('secretary'));
check(!contains($secretaryAdmin['body'], 'X-Jisshi-Cron') && !contains($secretaryAdmin['body'], 'Scarica backup JSON'), 'Segreteria non vede token/backup');
$secretaryBackup = http('POST', $base . '?route=backup', $jar('secretary'), ['_csrf' => csrf($secretaryAdmin['body'])]);
check($secretaryBackup['status'] === 403, 'Segreteria non scarica backup completo');
$peopleSecretary = http('GET', $base . '?page=people', $jar('secretary'));
$escalation = http('POST', $base . '?page=people', $jar('secretary'), [
    '_csrf' => csrf($peopleSecretary['body']), 'action' => 'create_user', 'name' => 'Escalation', 'email' => 'escalation@test.local',
    'role' => 'admin',
]);
check($escalation['status'] === 403, 'Segreteria non crea amministratori');

// Admin: CSRF, XSS, backup/export/import/restore, tenant.
$adminLogin = login($base, $jar('admin'), 'admin@jisshi.local', 'JisshiDemo2026!');
check($adminLogin['status'] === 302, 'Login amministratore');
$classes = http('GET', $base . '?page=classes', $jar('admin'));
$csrfFail = http('POST', $base . '?page=classes', $jar('admin'), ['action' => 'create_class', 'name' => 'Senza CSRF', 'level' => 'Test']);
check($csrfFail['status'] === 419, 'Azione sensibile senza CSRF rifiutata');
$xss = http('POST', $base . '?page=classes', $jar('admin'), [
    '_csrf' => csrf($classes['body']), 'action' => 'create_class', 'name' => '<script>alert(1)</script>', 'level' => 'Test',
]);
$classesAfter = http('GET', $base . '?page=classes', $jar('admin'));
check(!contains($classesAfter['body'], '<script>alert(1)</script>') && contains($classesAfter['body'], '&lt;script&gt;'), 'Output XSS escapato');

$lumenClass = $q("SELECT c.id FROM `{$prefix}classes` c JOIN `{$prefix}tenants` t ON t.id=c.tenant_id WHERE t.code='RM1A000002' LIMIT 1");
$peopleAdmin = http('GET', $base . '?page=people', $jar('admin'));
http('POST', $base . '?page=people', $jar('admin'), [
    '_csrf' => csrf($peopleAdmin['body']), 'action' => 'create_student', 'first_name' => 'Cross', 'last_name' => 'Tenant', 'class_id' => (string)$lumenClass['id'],
]);
$peopleAfterCross = http('GET', $base . '?page=people', $jar('admin'));
check(contains($peopleAfterCross['body'], 'Classe non trovata'), 'Creazione studente cross-tenant rifiutata');

$configPage = http('GET', $base . '?page=classes&view=config&level_code=primaria', $jar('admin'));
check(contains($configPage['body'], 'Configurazione guidata') && contains($configPage['body'], '5ª B') && contains($configPage['body'], 'Sezioni'), 'Preset primaria con sezioni e anteprima classi');
http('POST', $base . '?page=classes&view=config', $jar('admin'), [
    '_csrf' => csrf($configPage['body']), 'action' => 'apply_school_preset', 'level_code' => 'secondaria_1',
    'school_type' => 'statale', 'sections' => ['A','Z','Z'], 'generate_classes' => '1', 'generate_subjects' => '1',
]);
$configAfter = http('GET', $base . '?page=classes&view=config', $jar('admin'));
check(contains($configAfter['body'], 'Configurazione applicata') && contains($configAfter['body'], 'Secondaria di primo grado'), 'Preset secondaria primo grado applicato');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}classes` WHERE level_code='secondaria_1' AND grade_year BETWEEN 1 AND 3")['c'] >= 6, 'Classi generate anno per sezione');
$platformRefs = http('GET', $base . '?page=platform', $jar('installer'));
check(contains($platformRefs['body'], 'Riferimenti ministeriali')&&contains($platformRefs['body'],'SCUANAGRAFESTAT')&&contains($platformRefs['body'],'Aggiorna') && contains($platformRefs['body'], 'SHA-256'), 'Gestione snapshot ministeriali locali');
$referenceFile = $tmp . '/reference.csv';
file_put_contents($referenceFile, "CODICESCUOLA;DENOMINAZIONESCUOLA;CODICEISTITUTO;DESCRIZIONECOMUNE;PROVINCIA;REGIONE;DESCRIZIONETIPOLOGIAGRADOISTRUZIONESCUOLA\nRMEE000001;Scuola Primaria Sintetica;RMIC000001;Roma;Roma;Lazio;Scuola primaria\n");
http('POST', $base . '?page=platform', $jar('installer'), [
    '_csrf' => csrf($platformRefs['body']), 'action' => 'import_reference', 'source_code' => 'MIM-SCUOLE-TEST',
    'source_name' => 'Anagrafe scuole test', 'version' => '2026/2027', 'data_date' => '2026-09-01',
    'source_url' => 'https://dati.istruzione.it/opendata/opendata/catalogo/elements1?area=Scuole', 'license' => 'IODL 2.0', 'entry_type' => 'school',
], [], ['reference_file' => $referenceFile]);
$platformAfterRef = http('GET', $base . '?page=platform&lookup_code=RMEE000001', $jar('installer'));
check(contains($platformAfterRef['body'], 'Snapshot importato') && contains($platformAfterRef['body'], 'Scuola Primaria Sintetica') && contains($platformAfterRef['body'], 'Roma'), 'Lookup codice meccanografico da snapshot locale');
$platformLookupParent = http('GET', $base . '?page=platform&view=schools&lookup_code=' . urlencode(' rmic-000001 '), $jar('installer'));
check(contains($platformLookupParent['body'],'Scuola Primaria Sintetica')&&contains($platformLookupParent['body'],'name="view" value="schools"'),'Cerca e precompila normalizza codice, trova istituto principale e conserva area Scuole');
$platformLookupMissing = http('GET', $base . '?page=platform&view=schools&lookup_code=ZZZZ000000', $jar('installer'));
check(contains($platformLookupMissing['body'],'non trovato nei riferimenti ministeriali importati')&&contains($platformLookupMissing['body'],'inserimento manuale'),'Cerca e precompila mostra fallback chiaro se codice assente');
$configLookup = http('GET', $base . '?page=classes&view=config&lookup_code=RMEE000001', $jar('admin'));
check(contains($configLookup['body'],'Scuola Primaria Sintetica')&&contains($configLookup['body'],'lookup-form'),'Cerca e precompila configurazione guidata');
check(contains($css,'Light structured interface layer')&&contains($css,'--j-bg:#f5f5f7')&&contains($css,'backdrop-filter')&&contains($css,'prefers-color-scheme:dark'),'Design system light strutturato con dark system');
$referenceJson = $tmp . '/reference.json';
file_put_contents($referenceJson, json_encode(['@graph'=>[['@id'=>'_:b0','miur:CODICESCUOLA'=>'RMEE000002','miur:DENOMINAZIONESCUOLA'=>'Scuola JSON Sintetica','miur:CODICEISTITUTORIFERIMENTO'=>'RMIC000001','miur:DESCRIZIONECOMUNE'=>'Roma','miur:PROVINCIA'=>'Roma','miur:REGIONE'=>'Lazio','miur:DESCRIZIONETIPOLOGIAGRADOISTRUZIONESCUOLA'=>'SCUOLA PRIMARIA']]]));
$platformRefsJson = http('GET', $base . '?page=platform&view=references', $jar('installer'));
check(contains($platformRefsJson['body'],'JSON preferito')&&contains($platformRefsJson['body'],'fallback CSV/XML'),'Interfaccia mostra JSON preferito e fallback');
http('POST', $base . '?page=platform', $jar('installer'), ['_csrf'=>csrf($platformRefsJson['body']),'action'=>'import_reference','source_code'=>'MIM-JSON-TEST','source_name'=>'Anagrafe scuole JSON test','version'=>'2026/2027','data_date'=>'2026-09-01','source_url'=>'https://dati.istruzione.it/opendata/opendata/catalogo/elements1?area=Scuole','license'=>'IODL 2.0','entry_type'=>'school'], [], ['reference_file'=>$referenceJson]);
$platformAfterJson = http('GET', $base . '?page=platform&lookup_code=RMEE000002', $jar('installer'));
check(contains($platformAfterJson['body'],'Scuola JSON Sintetica'),'Import JSON-LD ministeriale con prefissi');
$referenceXml = $tmp . '/reference.xml';
file_put_contents($referenceXml, '<?xml version="1.0" encoding="UTF-8"?><root xmlns:miur="http://www.miur.it/ns/miur#"><scuola><miur:CODICESCUOLA>RMEE000003</miur:CODICESCUOLA><miur:DENOMINAZIONESCUOLA>Scuola XML Sintetica</miur:DENOMINAZIONESCUOLA><miur:DESCRIZIONECOMUNE>Roma</miur:DESCRIZIONECOMUNE><miur:DESCRIZIONETIPOLOGIAGRADOISTRUZIONESCUOLA>SCUOLA PRIMARIA</miur:DESCRIZIONETIPOLOGIAGRADOISTRUZIONESCUOLA></scuola></root>');
$platformRefsXml = http('GET', $base . '?page=platform&view=references', $jar('installer'));
http('POST', $base . '?page=platform', $jar('installer'), ['_csrf'=>csrf($platformRefsXml['body']),'action'=>'import_reference','source_code'=>'MIM-XML-TEST','source_name'=>'Anagrafe scuole XML test','version'=>'2026/2027','data_date'=>'2026-09-01','source_url'=>'https://dati.istruzione.it/opendata/opendata/catalogo/elements1?area=Scuole','license'=>'IODL 2.0','entry_type'=>'school'], [], ['reference_file'=>$referenceXml]);
$platformAfterXml = http('GET', $base . '?page=platform&lookup_code=RMEE000003', $jar('installer'));
check(contains($platformAfterXml['body'],'Scuola XML Sintetica'),'Import XML ministeriale con namespace');
$referenceHtml = $tmp . '/reference.html';
file_put_contents($referenceHtml, '<!DOCTYPE html><html><body>Catalogo</body></html>');
$platformRefsHtml = http('GET', $base . '?page=platform&view=references', $jar('installer'));
http('POST', $base . '?page=platform', $jar('installer'), ['_csrf'=>csrf($platformRefsHtml['body']),'action'=>'import_reference','source_code'=>'MIM-HTML-TEST','source_name'=>'Errore HTML test','version'=>'2026/2027','license'=>'IODL 2.0','entry_type'=>'school'], [], ['reference_file'=>$referenceHtml]);
$platformAfterHtml = http('GET', $base . '?page=platform&view=references', $jar('installer'));
check(contains($platformAfterHtml['body'],'pagina HTML invece del dataset'),'Pagina HTML rifiutata con errore specifico');
check(contains($platformAfterHtml['body'],'Aggiorna tutto') && contains($platformAfterHtml['body'],'Record normalizzati') && contains($platformAfterHtml['body'],'Storico e rollback') && !contains($platformAfterHtml['body'],'Continua elaborazione'),'Riferimenti: Aggiorna tutto, consultazione e nessun click Continua');
$recordsPage = http('GET', $base . '?page=platform&view=references&ref_tab=records&ref_q=RMEE000001', $jar('installer'));
check(contains($recordsPage['body'],'Scuola Primaria Sintetica') && contains($recordsPage['body'],'Export CSV controllato'),'Consultazione record normalizzati con ricerca ed export');
preg_match('/entry_id=(\d+)/', $recordsPage['body'], $entryMatch);
$detailPage = http('GET', $base . '?page=platform&view=references&ref_tab=records&entry_id=' . ($entryMatch[1] ?? 0), $jar('installer'));
check(contains($detailPage['body'],'Provenienza') && contains($detailPage['body'],'Istituto principale') && contains($detailPage['body'],'Versioni del record'),'Dettaglio record con provenienza e relazioni');
$exportRefs = http('POST', $base . '?route=reference_export', $jar('installer'), ['_csrf'=>csrf($recordsPage['body']),'ref_q'=>'RMEE000001']);
check(contains($exportRefs['body'],'RMEE000001') && contains($exportRefs['body'],'codice_meccanografico') === false && contains($exportRefs['body'],'denominazione') && !contains($exportRefs['body'],'@'),'Export riferimenti controllato senza dati personali');
$historyPage = http('GET', $base . '?page=platform&view=references&ref_tab=history', $jar('installer'));
check(contains($historyPage['body'],'Storico importazioni') && contains($historyPage['body'],'MIM-SCUOLE-TEST'),'Storico importazioni e versioni consultabile');
// Elaborazione multi-blocco: un solo polling deve completare oltre un blocco.
$stagingDir = $app . '/jisshi-storage/reference-staging';
if (!is_dir($stagingDir)) mkdir($stagingDir, 0770, true);
$bigEntries = [];
for ($i = 1; $i <= 12000; $i++) $bigEntries[] = ['CODICESCUOLA'=>'RMEE'.str_pad((string)$i,6,'0',STR_PAD_LEFT),'DENOMINAZIONESCUOLA'=>'Scuola Sintetica '.$i,'CODICEISTITUTORIFERIMENTO'=>'RMIC000001','DESCRIZIONECOMUNE'=>'Roma','PROVINCIA'=>'Roma','REGIONE'=>'Lazio','DESCRIZIONETIPOLOGIAGRADOISTRUZIONESCUOLA'=>'SCUOLA PRIMARIA'];
$bigJson = json_encode(['@graph'=>$bigEntries]);
file_put_contents($stagingDir . '/SCUANAGRAFESTAT.source', $bigJson);
@unlink($stagingDir . '/SCUANAGRAFESTAT.entries.ndjson');
file_put_contents($stagingDir . '/SCUANAGRAFESTAT.meta.json', json_encode(['code'=>'SCUANAGRAFESTAT','name'=>'Informazioni anagrafiche scuole statali','version'=>'2099/2100','data_date'=>'2099-09-01','chosen_format'=>'JSON','fallback_reason'=>'JSON ufficiale disponibile e preferito.','checksum'=>hash('sha256',$bigJson),'size'=>strlen($bigJson),'phase'=>'processing','processed_records'=>0,'source_offset'=>0,'parse_seconds'=>0,'license'=>'IODL 2.0','download_url'=>'https://dati.istruzione.it/opendata/opendata/catalogo/elements1?area=Scuole']));
$refsForPoll = http('GET', $base . '?page=platform&view=references', $jar('installer'));
$poll = http('POST', $base . '?route=reference_progress', $jar('installer'), ['_csrf'=>csrf($refsForPoll['body']),'dataset_code'=>'SCUANAGRAFESTAT']);
check(contains($poll['body'],'"phase":"ready"') && contains($poll['body'],'"processed_records":12000'),'Un solo avvio/polling completa elaborazione multi-blocco automaticamente');
// Coda Aggiorna tutto: applica il dataset pronto e chiude con riepilogo.
$pdo->prepare("INSERT INTO `{$prefix}settings` (k,v) VALUES ('reference_update_all',?) ON DUPLICATE KEY UPDATE v=VALUES(v)")->execute([json_encode(['status'=>'running','source'=>'manual','queue'=>['SCUANAGRAFESTAT'],'current'=>null,'results'=>[],'started_at'=>date('Y-m-d H:i:s')])]);
$refsForAll = http('GET', $base . '?page=platform&view=references', $jar('installer'));
$pollAll = http('POST', $base . '?route=reference_progress', $jar('installer'), ['_csrf'=>csrf($refsForAll['body']),'mode'=>'all']);
check(contains($pollAll['body'],'"status":"done"') && contains($pollAll['body'],'"status":"applied"'),'Aggiorna tutto completa coda sequenziale con riepilogo');
// Pulizia dataset sintetico multi-blocco per non alterare le verifiche successive di backup.
$pdo->exec("DELETE e FROM `{$prefix}reference_entries` e JOIN `{$prefix}reference_sources` s ON s.id=e.source_id WHERE s.code='SCUANAGRAFESTAT' AND s.version='2099/2100'");
$pdo->exec("DELETE FROM `{$prefix}reference_sources` WHERE code='SCUANAGRAFESTAT' AND version='2099/2100'");
$pdo->exec("DELETE FROM `{$prefix}settings` WHERE k='reference_update_all'");
$systemAuto = http('GET', $base . '?page=platform&view=system', $jar('installer'));
check(contains($systemAuto['body'],'Automazione notturna') && contains($systemAuto['body'],'Politica aggiornamento Jisshi') && contains($systemAuto['body'],'finestra notturna'),'Politica automazione notturna configurabile');
http('POST', $base . '?page=platform', $jar('installer'), ['_csrf'=>csrf($systemAuto['body']),'action'=>'set_automation','app_update_policy'=>'notify','nightly_start'=>'02:00','nightly_end'=>'05:00','nightly_enabled'=>'1']);
$systemAutoAfter = http('GET', $base . '?page=platform&view=system', $jar('installer'));
check(contains($systemAutoAfter['body'],'Automazione notturna salvata'),'Automazione notturna salvata dal superadmin');



// Anagrafiche 0.8.0: plessi, anni, relazioni, ricerca, duplicati e qualità dati.
$classesRegistry = http('GET', $base . '?page=classes&view=campuses', $jar('admin'));
check(contains($classesRegistry['body'], 'Plessi') && contains($classesRegistry['body'], 'Sede'), 'Gestione plessi disponibile');
$yearsRegistry = http('GET', $base . '?page=classes&view=years', $jar('admin'));
check(contains($yearsRegistry['body'], 'Anni scolastici') && contains($yearsRegistry['body'], 'Corrente'), 'Gestione anni scolastici disponibile');
$peopleSearch = http('GET', $base . '?page=people&view=students&q=rossi', $jar('admin'));
check(contains($peopleSearch['body'], 'Giulia Rossi') && !contains($peopleSearch['body'], 'Luca Bianchi'), 'Ricerca anagrafica filtrata');
$giulia = $q("SELECT s.id,s.class_id FROM `{$prefix}students` s JOIN `{$prefix}tenants` t ON t.id=s.tenant_id WHERE s.first_name='Giulia' AND t.code='RMIC000001'");
$studentSheet = http('GET', $base . '?page=people&view=students&student_id=' . $giulia['id'], $jar('admin'));
check(contains($studentSheet['body'], 'Famiglia, tutori e deleghe') && contains($studentSheet['body'], 'Storico iscrizioni'), 'Scheda studente con relazioni e storico');
http('POST', $base . '?page=people', $jar('admin'), [
    '_csrf' => csrf($studentSheet['body']), 'action' => 'link_guardian', 'student_id' => (string)$giulia['id'],
    'first_name' => 'Delegata', 'last_name' => 'Test', 'email' => '', 'phone' => '3330000000',
    'relation' => 'Delegata al ritiro', 'relation_type' => 'delegate', 'can_pickup' => '1',
]);
$studentAfterDelegate = http('GET', $base . '?page=people&view=students&student_id=' . $giulia['id'], $jar('admin'));
check(contains($studentAfterDelegate['body'], 'Delegata Test') && contains($studentAfterDelegate['body'], 'Ritiro'), 'Delegato senza account collegato allo studente');
$peopleAdmin = http('GET', $base . '?page=people&view=students', $jar('admin'));
http('POST', $base . '?page=people', $jar('admin'), [
    '_csrf' => csrf($peopleAdmin['body']), 'action' => 'create_student', 'first_name' => 'Giulia', 'last_name' => 'Rossi',
    'birth_date' => (string)($q("SELECT birth_date FROM `{$prefix}students` WHERE id=?", [$giulia['id']])['birth_date'] ?? ''),
]);
$peopleAfterDuplicate = http('GET', $base . '?page=people&view=students', $jar('admin'));
check(contains($peopleAfterDuplicate['body'], 'duplicato'), 'Creazione studente duplicato rifiutata');
$quality = http('GET', $base . '?page=admin&view=quality', $jar('admin'));
check(contains($quality['body'], 'Qualità dati') && contains($quality['body'], 'Studenti senza tutore'), 'Report qualità dati disponibile');
$access = http('GET', $base . '?page=people&view=access', $jar('admin'));
check(contains($access['body'], 'Invita utente') && !contains($access['body'], 'Password temporanea'), 'Inviti account senza password temporanee');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}enrollments` WHERE status='active'")['c'] >= 3, 'Iscrizioni attive create da migrazione/demo');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}people`")['c'] >= 5, 'Anagrafiche persone create da migrazione/demo');

check(contains($configAfter['body'],'value="Z"')||(int)$q("SELECT COUNT(*) c FROM `{$prefix}classes` WHERE section='Z'")['c']>=3,'Sezioni A-Z selezionabili oltre H con duplicati rimossi');
// Scrutini/pagelle demo Aurora
$adminGrades=http('GET',$base.'?page=grades',$jar('admin'));
http('POST',$base.'?page=grades',$jar('admin'),['_csrf'=>csrf($adminGrades['body']),'action'=>'create_assessment_period','name'=>'Primo quadrimestre test','period_type'=>'quadrimestre','starts_on'=>date('Y-m-d',strtotime('-120 days')),'ends_on'=>date('Y-m-d')]);
$period=$q("SELECT id FROM `{$prefix}assessment_periods` WHERE name='Primo quadrimestre test'");
$giuliaClass=(int)$q("SELECT class_id FROM `{$prefix}students` WHERE first_name='Giulia'")['class_id'];
$adminGrades=http('GET',$base.'?page=grades',$jar('admin'));
http('POST',$base.'?page=grades',$jar('admin'),['_csrf'=>csrf($adminGrades['body']),'action'=>'generate_report_cards','period_id'=>(string)$period['id'],'class_id'=>(string)$giuliaClass]);
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}report_cards` WHERE period_id=?",[$period['id']])['c']>=1,'Bozze pagelle generate per classe');
$card=$q("SELECT rc.id FROM `{$prefix}report_cards` rc JOIN `{$prefix}students` s ON s.id=rc.student_id WHERE s.first_name='Giulia'");
$item=$q("SELECT id FROM `{$prefix}report_card_items` WHERE report_card_id=? LIMIT 1",[$card['id']]);
$adminGrades=http('GET',$base.'?page=grades',$jar('admin'));
http('POST',$base.'?page=grades',$jar('admin'),['_csrf'=>csrf($adminGrades['body']),'action'=>'save_report_card','report_card_id'=>(string)$card['id'],'report_action'=>'published','outcome'=>'Ammessa','behavior'=>'Corretto','absences'=>'0','general_judgment'=>'Percorso positivo.','final_value'=>[(string)$item['id']=>'9'],'competency'=>[(string)$item['id']=>'Competenze consolidate']]);
$parentPeople=http('GET',$base.'?page=people',$jar('parent'));preg_match_all('/<option value="(membership:[0-9]+)"[^>]*>([^<]+)<\/option>/',$parentPeople['body'],$popts,PREG_SET_ORDER);foreach($popts as $o)if(contains($o[2],'Aurora'))http('POST',$base,$jar('parent'),['_csrf'=>csrf($parentPeople['body']),'action'=>'switch_context','context'=>$o[1]]);
$parentGrades=http('GET',$base.'?page=grades',$jar('parent'));
check(contains($parentGrades['body'],'Pagella')||contains($parentGrades['body'],'Percorso positivo'),'Famiglia vede pagella pubblicata');
// Backup tenant selettivo e isolamento
$auroraId=(int)$q("SELECT id FROM `{$prefix}tenants` WHERE code='RMIC000001'")['id'];
$lumenId=(int)$q("SELECT id FROM `{$prefix}tenants` WHERE code='RM1A000002'")['id'];
$platform=http('GET',$base.'?page=platform',$jar('installer'));
$tenantBackup=http('POST',$base.'?route=tenant_backup_export',$jar('installer'),['_csrf'=>csrf($platform['body']),'tenant_id'=>(string)$auroraId,'passphrase'=>'PassphraseTest2026!']);
$tenantBackupData=json_decode($tenantBackup['body'],true);
check($tenantBackup['status']===200&&($tenantBackupData['scope']??'')==='tenant'&&!empty($tenantBackupData['encrypted']),'Backup tenant cifrato con manifest');
$tenantBackupFile=$tmp.'/tenant-backup.json';file_put_contents($tenantBackupFile,$tenantBackup['body']);
$lumenBefore=(int)$q("SELECT COUNT(*) c FROM `{$prefix}students` WHERE tenant_id=?",[$lumenId])['c'];
$platform=http('GET',$base.'?page=platform',$jar('installer'));
http('POST',$base.'?page=platform',$jar('installer'),['_csrf'=>csrf($platform['body']),'action'=>'preview_tenant_backup','tenant_id'=>(string)$auroraId,'passphrase'=>'PassphraseTest2026!'],[],['backup'=>$tenantBackupFile]);
$platformPreview=http('GET',$base.'?page=platform',$jar('installer'));
check(contains($platformPreview['body'],'Anteprima ripristino tenant')&&contains($platformPreview['body'],'Checksum'),'Anteprima backup tenant con checksum');
http('POST',$base.'?page=platform',$jar('installer'),['_csrf'=>csrf($platformPreview['body']),'action'=>'confirm_tenant_backup','confirm_text'=>'RIPRISTINA TENANT']);
$platformRestored=http('GET',$base.'?page=platform',$jar('installer'));
check(contains($platformRestored['body'],'Backup tenant ripristinato in isolamento'),'Ripristino tenant confermato');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}students` WHERE tenant_id=?",[$lumenId])['c']===$lumenBefore,'Ripristino tenant non tocca altri tenant');
$adminPage = http('GET', $base . '?page=admin', $jar('admin'));
check(!contains($adminPage['body'], 'X-Jisshi-Cron') && !contains($adminPage['body'], 'Scarica backup completo'), 'Admin scuola non vede token/backup completo');
$schoolAdminBackup = http('POST', $base . '?route=backup', $jar('admin'), ['_csrf' => csrf($adminPage['body'])]);
check($schoolAdminBackup['status'] === 403, 'Admin scuola non scarica backup completo');
$platform = http('GET', $base . '?page=platform', $jar('installer'));
check(contains($platform['body'], 'X-Jisshi-Cron') && contains($platform['body'], 'Come aggiornare'), 'Superadmin vede cron e guida aggiornamento');
$backupGet = http('GET', $base . '?route=backup', $jar('installer'));
check($backupGet['status'] === 405, 'Backup via GET rifiutato');
$backup = http('POST', $base . '?route=backup', $jar('installer'), ['_csrf' => csrf($platform['body'])]);
$backupData = json_decode($backup['body'], true);
check($backup['status'] === 200 && ($backupData['app'] ?? '') === 'jisshi' && ($backupData['scope'] ?? '') === 'platform' && count($backupData['tenants'] ?? []) >= 2 && !empty($backupData['checksum']), 'Archivio unico piattaforma con manifest tenant e checksum');
$platformBackupFile=$tmp.'/platform-backup.json';file_put_contents($platformBackupFile,$backup['body']);
$lumenBeforePlatform=(int)$q("SELECT COUNT(*) c FROM `{$prefix}students` WHERE tenant_id=?",[$lumenId])['c'];
$platform=http('GET',$base.'?page=platform&view=system',$jar('installer'));
http('POST',$base.'?page=platform',$jar('installer'),['_csrf'=>csrf($platform['body']),'action'=>'preview_platform_backup'],[],['backup'=>$platformBackupFile]);
$platformPreview=http('GET',$base.'?page=platform&view=system',$jar('installer'));
check(contains($platformPreview['body'],'Anteprima archivio unico')&&contains($platformPreview['body'],'RMIC000001')&&contains($platformPreview['body'],'RM1A000002'),'Anteprima archivio unico elenca tenant per codice meccanografico');
http('POST',$base.'?page=platform',$jar('installer'),['_csrf'=>csrf($platformPreview['body']),'action'=>'confirm_platform_tenant_restore','mechanographic_code'=>'RMIC000001','confirm_text'=>'RIPRISTINA RMIC000001']);
$platformRestored=http('GET',$base.'?page=platform',$jar('installer'));
check(contains($platformRestored['body'],'altri tenant preservati'),'Ripristino selettivo da archivio unico per codice meccanografico');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}students` WHERE tenant_id=?",[$lumenId])['c']===$lumenBeforePlatform,'Ripristino da archivio unico non tocca altri tenant');
$integrations=http('GET',$base.'?page=platform&view=integrations',$jar('installer'));
check(contains($integrations['body'],'SIDI / Anagrafe Nazionale Studenti')&&contains($integrations['body'],'Gateway Identità SPID')&&contains($integrations['body'],'Pago in Rete')&&contains($integrations['body'],'ANPR / PDND')&&contains($integrations['body'],'Moodle')&&contains($integrations['body'],'Nessuna integrazione è dichiarata conforme'),'Adapter integrazioni e checklist accreditamento visibili');
http('POST',$base.'?page=platform',$jar('installer'),['_csrf'=>csrf($integrations['body']),'action'=>'save_integration','integration'=>'moodle','environment'=>'mock','school_types'=>'statale,paritaria,privata','field_endpoint'=>'https://moodle.example','field_token'=>'SegretoTest123']);
$integrations=http('GET',$base.'?page=platform&view=integrations',$jar('installer'));
check(!contains($integrations['body'],'SegretoTest123')&&contains($integrations['body'],'Configurato (mascherato)'),'Credenziali integrazione cifrate e mascherate');
http('POST',$base.'?page=platform',$jar('installer'),['_csrf'=>csrf($integrations['body']),'action'=>'test_integration','integration'=>'moodle','payload'=>'{"course_ref":"CORSO-001","user_ref":"USER-001","role":"student"}']);
$integrations=http('GET',$base.'?page=platform&view=integrations',$jar('installer'));
check(contains($integrations['body'],'Tracciato valido e lavoro mock accodato'),'Validazione tracciato e mock integrazione accodati');
$backupFile = $tmp . '/backup.json';
file_put_contents($backupFile, $backup['body']);

// Moduli gestionali 0.8.0, API e MFA
$modules=http('GET',$base.'?page=modules&module=segreteria',$jar('admin'));
check(contains($modules['body'],'Segreteria e fascicoli')&&contains($modules['body'],'Inclusione PEI/PDP/GLO')&&contains($modules['body'],'Protocollo e documenti')&&contains($modules['body'],'Libri, biblioteca e comodato'),'Area Gestioni con moduli prioritari e libri');
http('POST',$base.'?page=modules&module=pagamenti',$jar('admin'),['_csrf'=>csrf($modules['body']),'action'=>'create_module_record','module'=>'pagamenti','record_type'=>'retta','title'=>'Retta test pubblicata','visibility'=>'published','amount'=>'120.50','reference_code'=>'RET-001','meta_payment_channel'=>'pagopa','meta_instalment'=>'1']);
$modules=http('GET',$base.'?page=modules&module=pagamenti',$jar('admin'));
preg_match('/record_id=([0-9]+)[^>]*><strong>Retta test pubblicata/',$modules['body'],$rm);$paymentRecordId=(int)($rm[1]??0);
check($paymentRecordId>0&&contains($modules['body'],'Retta test pubblicata')&&contains($modules['body'],'120,50'),'Record pagamenti creato in bozza con importo e dati strutturati');
$detail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'));
check(contains($detail['body'],'Dati strutturati')&&contains($detail['body'],'Storico workflow')&&contains($detail['body'],'Documenti ed evidenze'),'Dettaglio record con workflow e documenti');
http('POST',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'),['_csrf'=>csrf($detail['body']),'action'=>'add_module_item','record_id'=>(string)$paymentRecordId,'item_type'=>'pagamento','item_title'=>'Acconto test','item_status'=>'completed','item_amount'=>'50']);
$detail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'));
check(contains($detail['body'],'Elementi verticali')&&contains($detail['body'],'Acconto test')&&contains($detail['body'],'1 completati su 1'),'Elemento verticale pagamento parziale registrato');
http('POST',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'),['_csrf'=>csrf($detail['body']),'action'=>'add_module_item','record_id'=>(string)$paymentRecordId,'item_type'=>'pagamento','item_title'=>'Sovrapagamento test','item_status'=>'completed','item_amount'=>'100']);
$detail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'));
check(contains($detail['body'],'Pagamenti completati superiori'),'Sovrapagamento verticale rifiutato');
$pctoItems=http('GET',$base.'?page=modules&module=pcto',$jar('admin'));
http('POST',$base.'?page=modules&module=pcto',$jar('admin'),['_csrf'=>csrf($pctoItems['body']),'action'=>'create_module_record','module'=>'pcto','record_type'=>'percorso','title'=>'PCTO elementi test','visibility'=>'staff','quantity'=>'10','unit'=>'ore','meta_planned_hours'=>'10','meta_completed_hours'=>'0','meta_safety_training'=>'completata']);
$pctoItems=http('GET',$base.'?page=modules&module=pcto',$jar('admin'));preg_match('/record_id=([0-9]+)[^>]*><strong>PCTO elementi test/',$pctoItems['body'],$pim);$pctoItemRecordId=(int)($pim[1]??0);
$pctoDetail=http('GET',$base.'?page=modules&module=pcto&record_id='.$pctoItemRecordId,$jar('admin'));
http('POST',$base.'?page=modules&module=pcto&record_id='.$pctoItemRecordId,$jar('admin'),['_csrf'=>csrf($pctoDetail['body']),'action'=>'add_module_item','record_id'=>(string)$pctoItemRecordId,'item_type'=>'ore','item_title'=>'Ore verificate','item_status'=>'completed','item_quantity'=>'8','item_unit'=>'ore']);
$pctoDetail=http('GET',$base.'?page=modules&module=pcto&record_id='.$pctoItemRecordId,$jar('admin'));
check($pctoItemRecordId>0&&contains($pctoDetail['body'],'Ore verificate'),'Elemento verticale ore PCTO registrato');
http('POST',$base.'?page=modules&module=pcto&record_id='.$pctoItemRecordId,$jar('admin'),['_csrf'=>csrf($pctoDetail['body']),'action'=>'add_module_item','record_id'=>(string)$pctoItemRecordId,'item_type'=>'ore','item_title'=>'Ore eccedenti','item_status'=>'completed','item_quantity'=>'3','item_unit'=>'ore']);
$pctoDetail=http('GET',$base.'?page=modules&module=pcto&record_id='.$pctoItemRecordId,$jar('admin'));
check(contains($pctoDetail['body'],'Ore completate superiori'),'Ore PCTO verticali eccedenti rifiutate');
http('POST',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'),['_csrf'=>csrf($detail['body']),'action'=>'update_module_status','module'=>'pagamenti','record_id'=>(string)$paymentRecordId,'status'=>'paid','note'=>'salto non consentito']);
$detail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'));
check(contains($detail['body'],'Transizione di stato non consentita'),'Transizione workflow non sequenziale rifiutata');
http('POST',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'),['_csrf'=>csrf($detail['body']),'action'=>'update_module_status','module'=>'pagamenti','record_id'=>(string)$paymentRecordId,'status'=>'issued','note'=>'Avviso emesso']);
$detail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'));
check(contains($detail['body'],'Avviso emesso')&&contains($detail['body'],'Emesso'),'Transizione workflow registrata nello storico');
$attachmentFile=$tmp.'/evidenza.txt';file_put_contents($attachmentFile,'Evidenza sintetica');
http('POST',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'),['_csrf'=>csrf($detail['body']),'action'=>'upload_module_attachment','record_id'=>(string)$paymentRecordId,'classification'=>'restricted'],[],['attachment'=>$attachmentFile]);
$detail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'));
preg_match('/route=module_attachment&id=([0-9]+)/',$detail['body'],$am);$attachmentId=(int)($am[1]??0);
$download=http('GET',$base.'?route=module_attachment&id='.$attachmentId,$jar('admin'));
check($attachmentId>0&&contains($download['body'],'Evidenza sintetica'),'Allegato protetto scaricabile da ruolo autorizzato');
$exportModules=http('POST',$base.'?route=export_modules',$jar('admin'),['_csrf'=>csrf($detail['body']),'module'=>'pagamenti']);
check($exportModules['status']===200&&contains($exportModules['body'],'Retta test pubblicata'),'Export CSV gestioni controllato');
$parentPeople=http('GET',$base.'?page=people',$jar('parent'));preg_match_all('/<option value="(membership:[0-9]+)"[^>]*>([^<]+)<\/option>/',$parentPeople['body'],$popts,PREG_SET_ORDER);foreach($popts as $o)if(contains($o[2],'Aurora'))http('POST',$base,$jar('parent'),['_csrf'=>csrf($parentPeople['body']),'action'=>'switch_context','context'=>$o[1]]);
$parentModules=http('GET',$base.'?page=modules&module=pagamenti',$jar('parent'));
check(contains($parentModules['body'],'Retta test pubblicata'),'Famiglia vede record pubblicato');
$parentInclusion=http('GET',$base.'?page=modules&module=inclusione',$jar('parent'));
check(!contains($parentInclusion['body'],'Crea record'),'Famiglia non gestisce inclusione riservata');
$parentDownload=http('GET',$base.'?route=module_attachment&id='.$attachmentId,$jar('parent'));
check($parentDownload['status']===403,'Famiglia non scarica allegato riservato');
$report=http('GET',$base.'?page=modules&module=report',$jar('admin'));
http('POST',$base.'?page=modules&module=report',$jar('admin'),['_csrf'=>csrf($report['body']),'action'=>'create_api_token','name'=>'Test']);
$report=http('GET',$base.'?page=modules&module=report',$jar('admin'));
preg_match('/mostrato di nuovo: ([a-f0-9]{64})/',$report['body'],$tm);
$api=http('GET',$base.'?route=api_modules',null,[],['Authorization: Bearer '.($tm[1]??'')]);
check($api['status']===200&&contains($api['body'],'Retta test pubblicata'),'API sola lettura con token tenant');
$openapi=http('GET',$base.'?route=api_openapi');
check($openapi['status']===200&&contains($openapi['body'],'api_v1_modules')&&contains($openapi['body'],'api_v1_reports'),'OpenAPI API v1 disponibile');
$apiV1=http('GET',$base.'?route=api_v1_modules&module=pagamenti&q=Retta&per_page=1&page=1',null,[],['Authorization: Bearer '.($tm[1]??'')]);
$apiV1Data=json_decode($apiV1['body'],true);
check($apiV1['status']===200&&($apiV1Data['pagination']['per_page']??0)===1&&contains($apiV1['body'],'Retta test pubblicata'),'API v1 paginazione e filtri tenant');
$apiReportsForbidden=http('GET',$base.'?route=api_v1_reports',null,[],['Authorization: Bearer '.($tm[1]??'')]);
check($apiReportsForbidden['status']===403,'API report richiede scope reports');
$report=http('GET',$base.'?page=modules&module=report',$jar('admin'));
check(contains($report['body'],'Report aggregati')&&contains($report['body'],'Webhook firmati')&&contains($report['body'],'api_openapi'),'Report aggregati, API e webhook in interfaccia');
http('POST',$base.'?page=modules&module=report',$jar('admin'),['_csrf'=>csrf($report['body']),'action'=>'create_api_token','name'=>'ReportTest','scopes'=>'read,reports','expires_days'=>'1','rate_limit'=>'2']);
$report=http('GET',$base.'?page=modules&module=report',$jar('admin'));
preg_match('/mostrato di nuovo: ([a-f0-9]{64})/',$report['body'],$rtm);$reportToken=$rtm[1]??'';
$apiReports=http('GET',$base.'?route=api_v1_reports',null,[],['Authorization: Bearer '.$reportToken]);
check($apiReports['status']===200&&contains($apiReports['body'],'aggregates')&&contains($apiReports['body'],'pagamenti'),'API report aggregati con scope dedicato');
http('GET',$base.'?route=api_v1_reports',null,[],['Authorization: Bearer '.$reportToken]);
$apiRate=http('GET',$base.'?route=api_v1_reports',null,[],['Authorization: Bearer '.$reportToken]);
check($apiRate['status']===429,'API rate limit per token');
preg_match('/name="token_id" value="([0-9]+)"/',$report['body'],$revokeToken);
http('POST',$base.'?page=modules&module=report',$jar('admin'),['_csrf'=>csrf($report['body']),'action'=>'revoke_api_token','token_id'=>$revokeToken[1]??'0']);
$apiRevoked=http('GET',$base.'?route=api_v1_reports',null,[],['Authorization: Bearer '.$reportToken]);
check($apiRevoked['status']===401,'Token API revocato rifiutato');
$report=http('GET',$base.'?page=modules&module=report',$jar('admin'));
http('POST',$base.'?page=modules&module=report',$jar('admin'),['_csrf'=>csrf($report['body']),'action'=>'create_webhook','name'=>'Test webhook','url'=>'http://127.0.0.1/hook']);
$report=http('GET',$base.'?page=modules&module=report',$jar('admin'));
check(contains($report['body'],'URL webhook non valido'),'Webhook interno/non HTTPS rifiutato');
http('POST',$base.'?page=modules&module=report',$jar('admin'),['_csrf'=>csrf($report['body']),'action'=>'create_webhook','name'=>'Test webhook','url'=>'https://example.org/jisshi']);
$report=http('GET',$base.'?page=modules&module=report',$jar('admin'));
check(contains($report['body'],'segreto di firma')&&contains($report['body'],'example.org/jisshi'),'Webhook HTTPS creato con segreto mostrato una volta');
$detail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'));
check(contains($detail['body'],'Checklist operativa: 33%')&&contains($detail['body'],'Applica modello checklist'),'Checklist Gestioni con percentuale ed elementi mancanti');
http('POST',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'),['_csrf'=>csrf($detail['body']),'action'=>'apply_module_template','record_id'=>(string)$paymentRecordId]);
$detail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'));
check(contains($detail['body'],'2 elementi creati')&&contains($detail['body'],'Rata')&&contains($detail['body'],'Ricevuta'),'Modello checklist pagamenti applicato senza duplicare pagamento');
foreach(['rata','ricevuta'] as $requiredType){$item=$q("SELECT id FROM `{$prefix}module_items` WHERE record_id=? AND item_type=?",[$paymentRecordId,$requiredType]);http('POST',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'),['_csrf'=>csrf($detail['body']),'action'=>'update_module_item_status','record_id'=>(string)$paymentRecordId,'item_id'=>(string)$item['id'],'item_status'=>'completed']);$detail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'));}
check(contains($detail['body'],'Checklist operativa: 100%'),'Checklist pagamenti completata');
$recordExport=http('GET',$base.'?route=export_module_record&record_id='.$paymentRecordId,$jar('admin'));
check($recordExport['status']===200&&contains($recordExport['body'],'tipo_elemento')&&contains($recordExport['body'],'Acconto test'),'Export CSV elementi record Gestioni');
http('POST',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'),['_csrf'=>csrf($detail['body']),'action'=>'update_module_status','module'=>'pagamenti','record_id'=>(string)$paymentRecordId,'status'=>'paid','note'=>'Pagamento registrato']);
$webhookJob=$q("SELECT payload FROM `{$prefix}jobs` WHERE type='webhook_delivery' ORDER BY id DESC LIMIT 1");
check($webhookJob&&contains((string)$webhookJob['payload'],'module.status_changed')&&!contains((string)$webhookJob['payload'],'Retta test'),'Evento webhook accodato con payload minimo');
$search=http('GET',$base.'?page=search&q=Retta',$jar('admin'));
check(contains($search['body'],'Ricerca')&&contains($search['body'],'Gestioni')&&contains($search['body'],'Retta test pubblicata'),'Ricerca globale tenant con risultati gestioni');
$parentSearch=http('GET',$base.'?page=search&q=Retta',$jar('parent'));
check(contains($parentSearch['body'],'Retta test pubblicata'),'Ricerca famiglia limitata a record visibili');
$dashboard=http('GET',$base.'?page=dashboard',$jar('admin'));
check(contains($dashboard['body'],'Scadenze e attività')&&contains($dashboard['body'],'aria-label="Percorso"'),'Dashboard scadenze e breadcrumb');
$platform=http('GET',$base.'?page=platform&view=system',$jar('installer'));
check(contains($platform['body'],'Postura di sicurezza e hosting')&&contains($platform['body'],'Backup, verifica e disaster recovery')&&contains($platform['body'],'RPO obiettivo'),'Postura sicurezza e politica backup/DR');
http('POST',$base.'?page=platform',$jar('installer'),['_csrf'=>csrf($platform['body']),'action'=>'set_backup_policy','retention_days'=>'45','rpo_hours'=>'12','rto_hours'=>'4','verify_frequency_days'=>'15']);
$platform=http('GET',$base.'?page=platform&view=system',$jar('installer'));
check(contains($platform['body'],'Politica backup/DR salvata')&&contains($platform['body'],'Retention 45 giorni'),'Politica retention/RPO/RTO salvata');
$backupWithAttachment=http('POST',$base.'?route=backup',$jar('installer'),['_csrf'=>csrf($platform['body'])]);
$backupWithAttachmentData=json_decode($backupWithAttachment['body'],true);
$attachmentContents='';foreach($backupWithAttachmentData['attachments_files']??[] as $f)$attachmentContents.=base64_decode((string)($f['content_base64']??''));
check($backupWithAttachment['status']===200&&count($backupWithAttachmentData['attachments_files']??[])>=1&&contains($attachmentContents,'Evidenza sintetica'),'Archivio unico include contenuto allegati verificato');
$backupVerifyFile=$tmp.'/platform-backup-verify.json';file_put_contents($backupVerifyFile,$backupWithAttachment['body']);
$platform=http('GET',$base.'?page=platform&view=system',$jar('installer'));
http('POST',$base.'?page=platform',$jar('installer'),['_csrf'=>csrf($platform['body']),'action'=>'verify_backup'],[],['backup'=>$backupVerifyFile]);
$platform=http('GET',$base.'?page=platform&view=system',$jar('installer'));
check(contains($platform['body'],'Archivio verificato')&&contains($platform['body'],'Operazioni backup e ripristino'),'Verifica archivio senza ripristino e registro operazioni');

$security=http('GET',$base.'?page=security',$jar('admin'));
http('POST',$base.'?page=security',$jar('admin'),['_csrf'=>csrf($security['body']),'action'=>'setup_mfa','current_password'=>'JisshiDemo2026!']);
$security=http('GET',$base.'?page=security',$jar('admin'));
preg_match('/Segreto TOTP[^<]*<code>([A-Z2-7]{32})<\/code>/',$security['body'],$sm);
$secret=$sm[1]??'';$key='';$buffer=0;$bits=0;foreach(str_split($secret) as $c){$buffer=($buffer<<5)|strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',$c);$bits+=5;if($bits>=8){$bits-=8;$key.=chr(($buffer>>$bits)&255);}}
$hash=hash_hmac('sha1',pack('J',intdiv(time(),30)),$key,true);$off=ord($hash[19])&15;$code=str_pad((string)((((ord($hash[$off])&127)<<24)|((ord($hash[$off+1])&255)<<16)|((ord($hash[$off+2])&255)<<8)|(ord($hash[$off+3])&255))%1000000),6,'0',STR_PAD_LEFT);
http('POST',$base.'?page=security',$jar('admin'),['_csrf'=>csrf($security['body']),'action'=>'enable_mfa','current_password'=>'JisshiDemo2026!','mfa_code'=>$code]);
$security=http('GET',$base.'?page=security',$jar('admin'));
check(contains($security['body'],'MFA attiva'),'MFA TOTP attivata con segreto cifrato');
$loginPage=http('GET',$base.'?page=login',$jar('mfa-replay'));
$mfaReplay=http('POST',$base,$jar('mfa-replay'),['_csrf'=>csrf($loginPage['body']),'action'=>'login','email'=>'admin@jisshi.local','password'=>'JisshiDemo2026!','mfa_code'=>$code]);
check(contains($mfaReplay['body'],'Codice MFA mancante o non valido'),'Codice TOTP già utilizzato rifiutato anti-replay');
$books=http('GET',$base.'?page=modules&module=libri',$jar('admin'));
http('POST',$base.'?page=modules&module=libri',$jar('admin'),['_csrf'=>csrf($books['body']),'action'=>'create_module_record','module'=>'libri','record_type'=>'prestito','title'=>'Prestito copia test','visibility'=>'staff','meta_isbn'=>'9780132350885','meta_copy_code'=>'COPIA-001']);
$books=http('GET',$base.'?page=modules&module=libri',$jar('admin'));
check(contains($books['body'],'ISBN non valido'),'ISBN libri validato con checksum');
http('POST',$base.'?page=modules&module=libri',$jar('admin'),['_csrf'=>csrf($books['body']),'action'=>'create_module_record','module'=>'libri','record_type'=>'prestito','title'=>'Prestito copia test','visibility'=>'staff','meta_isbn'=>'9780132350884','meta_copy_code'=>'COPIA-001']);
$books=http('GET',$base.'?page=modules&module=libri',$jar('admin'));
check(contains($books['body'],'Prestito copia test'),'Prestito libri con ISBN valido creato');
http('POST',$base.'?page=modules&module=libri',$jar('admin'),['_csrf'=>csrf($books['body']),'action'=>'create_module_record','module'=>'libri','record_type'=>'comodato','title'=>'Doppio prestito copia','visibility'=>'staff','meta_copy_code'=>'COPIA-001']);
$books=http('GET',$base.'?page=modules&module=libri',$jar('admin'));
check(contains($books['body'],'Copia già in prestito/comodato attivo'),'Doppio prestito stessa copia impedito');
$proto=http('GET',$base.'?page=modules&module=protocollo',$jar('admin'));
http('POST',$base.'?page=modules&module=protocollo',$jar('admin'),['_csrf'=>csrf($proto['body']),'action'=>'create_module_record','module'=>'protocollo','record_type'=>'protocollo','title'=>'Protocollo test','visibility'=>'staff','meta_direction'=>'entrata','meta_classification'=>'I.1']);
$proto=http('GET',$base.'?page=modules&module=protocollo',$jar('admin'));
preg_match('/record_id=([0-9]+)[^>]*><strong>Protocollo test/',$proto['body'],$pm);$protoId=(int)($pm[1]??0);
$protoDetail=http('GET',$base.'?page=modules&module=protocollo&record_id='.$protoId,$jar('admin'));
http('POST',$base.'?page=modules&module=protocollo&record_id='.$protoId,$jar('admin'),['_csrf'=>csrf($protoDetail['body']),'action'=>'update_module_status','module'=>'protocollo','record_id'=>(string)$protoId,'status'=>'registered']);
$protoDetail=http('GET',$base.'?page=modules&module=protocollo&record_id='.$protoId,$jar('admin'));
check(contains($protoDetail['body'],'Checklist incompleta'),'Registrazione protocollo bloccata senza documento completato');
http('POST',$base.'?page=modules&module=protocollo&record_id='.$protoId,$jar('admin'),['_csrf'=>csrf($protoDetail['body']),'action'=>'add_module_item','record_id'=>(string)$protoId,'item_type'=>'documento','item_title'=>'Documento protocollato','item_status'=>'completed']);
$protoDetail=http('GET',$base.'?page=modules&module=protocollo&record_id='.$protoId,$jar('admin'));
http('POST',$base.'?page=modules&module=protocollo&record_id='.$protoId,$jar('admin'),['_csrf'=>csrf($protoDetail['body']),'action'=>'update_module_status','module'=>'protocollo','record_id'=>(string)$protoId,'status'=>'registered']);
$protoDetail=http('GET',$base.'?page=modules&module=protocollo&record_id='.$protoId,$jar('admin'));
http('POST',$base.'?page=modules&module=protocollo&record_id='.$protoId,$jar('admin'),['_csrf'=>csrf($protoDetail['body']),'action'=>'add_module_item','record_id'=>(string)$protoId,'item_type'=>'documento','item_title'=>'Modifica tardiva','item_status'=>'completed']);
$protoDetail=http('GET',$base.'?page=modules&module=protocollo&record_id='.$protoId,$jar('admin'));
check(contains($protoDetail['body'],'Record di protocollo registrato'),'Protocollo registrato non modificabile con nuovi documenti');
$proto=http('GET',$base.'?page=modules&module=protocollo',$jar('admin'));
check($protoId>0&&preg_match('/PROT-\d{4}-E-\d{6}/',$proto['body'])===1,'Numerazione protocollo sequenziale assegnata alla registrazione');
$pcto=http('GET',$base.'?page=modules&module=pcto',$jar('admin'));
http('POST',$base.'?page=modules&module=pcto',$jar('admin'),['_csrf'=>csrf($pcto['body']),'action'=>'create_module_record','module'=>'pcto','record_type'=>'percorso','title'=>'PCTO ore incoerenti','visibility'=>'staff','meta_planned_hours'=>'10','meta_completed_hours'=>'20']);
$pcto=http('GET',$base.'?page=modules&module=pcto',$jar('admin'));
check(contains($pcto['body'],'ore svolte PCTO non possono superare'),'Ore PCTO incoerenti rifiutate');
$dashCtx=http('GET',$base.'?page=dashboard',$jar('admin'));
check(contains($dashCtx['body'],'Tutta la scuola')||contains($dashCtx['body'],'Sede'),'Contesto scuola ruolo plesso anno visibile in topbar');

// Checklist, modelli e controlli verticali finali
$plan=http('GET',$base.'?page=modules&module=pagamenti',$jar('admin'));
http('POST',$base.'?page=modules&module=pagamenti',$jar('admin'),['_csrf'=>csrf($plan['body']),'action'=>'create_module_record','module'=>'pagamenti','record_type'=>'quota','title'=>'Piano rate test','visibility'=>'staff','amount'=>'100.00','due_date'=>'2027-01-15','meta_payment_channel'=>'bonifico']);
$plan=http('GET',$base.'?page=modules&module=pagamenti',$jar('admin'));preg_match('/record_id=([0-9]+)[^>]*><strong>Piano rate test/',$plan['body'],$planm);$planId=(int)($planm[1]??0);
$planDetail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$planId,$jar('admin'));
http('POST',$base.'?page=modules&module=pagamenti&record_id='.$planId,$jar('admin'),['_csrf'=>csrf($planDetail['body']),'action'=>'generate_module_instalments','record_id'=>(string)$planId,'instalments'=>'3']);
$planSum=$q("SELECT COUNT(*) c,COALESCE(SUM(amount_cents),0) s FROM `{$prefix}module_items` WHERE record_id=? AND item_type='rata'",[$planId]);
check($planId>0&&(int)$planSum['c']===3&&(int)$planSum['s']===10000,'Piano rate generato con ripartizione esatta centesimi');
$comm=http('GET',$base.'?page=modules&module=comunicazioni',$jar('admin'));
$classRow=$q("SELECT class_id FROM `{$prefix}students` WHERE tenant_id=? AND class_id IS NOT NULL ORDER BY id LIMIT 1",[$auroraId]);
http('POST',$base.'?page=modules&module=comunicazioni',$jar('admin'),['_csrf'=>csrf($comm['body']),'action'=>'create_module_record','module'=>'comunicazioni','record_type'=>'circolare','title'=>'Circolare snapshot test','visibility'=>'staff','class_id'=>(string)($classRow['class_id']??0),'meta_audience'=>'Classe','meta_channel'=>'bacheca']);
$comm=http('GET',$base.'?page=modules&module=comunicazioni',$jar('admin'));preg_match('/record_id=([0-9]+)[^>]*><strong>Circolare snapshot test/',$comm['body'],$commm);$commId=(int)($commm[1]??0);
$commDetail=http('GET',$base.'?page=modules&module=comunicazioni&record_id='.$commId,$jar('admin'));
http('POST',$base.'?page=modules&module=comunicazioni&record_id='.$commId,$jar('admin'),['_csrf'=>csrf($commDetail['body']),'action'=>'snapshot_module_recipients','record_id'=>(string)$commId]);
$recipientCount=(int)$q("SELECT COUNT(*) c FROM `{$prefix}module_items` WHERE record_id=? AND item_type='destinatario'",[$commId])['c'];
check($commId>0&&$recipientCount>0,'Snapshot destinatari comunicazione da classe registrato');
$org=http('GET',$base.'?page=modules&module=organi',$jar('admin'));
http('POST',$base.'?page=modules&module=organi',$jar('admin'),['_csrf'=>csrf($org['body']),'action'=>'create_module_record','module'=>'organi','record_type'=>'delibera','title'=>'Delibera quorum test','visibility'=>'staff','meta_body'=>'Consiglio','meta_quorum'=>'2 su 5','meta_eligible_voters'=>'5','meta_present_voters'=>'2','meta_decision'=>'Decisione test']);
$org=http('GET',$base.'?page=modules&module=organi',$jar('admin'));preg_match('/record_id=([0-9]+)[^>]*><strong>Delibera quorum test/',$org['body'],$orgm);$orgId=(int)($orgm[1]??0);
$orgDetail=http('GET',$base.'?page=modules&module=organi&record_id='.$orgId,$jar('admin'));
http('POST',$base.'?page=modules&module=organi&record_id='.$orgId,$jar('admin'),['_csrf'=>csrf($orgDetail['body']),'action'=>'apply_module_template','record_id'=>(string)$orgId]);
foreach(['convocazione','presenza','delibera','verbale'] as $requiredType){$item=$q("SELECT id FROM `{$prefix}module_items` WHERE record_id=? AND item_type=?",[$orgId,$requiredType]);$orgDetail=http('GET',$base.'?page=modules&module=organi&record_id='.$orgId,$jar('admin'));http('POST',$base.'?page=modules&module=organi&record_id='.$orgId,$jar('admin'),['_csrf'=>csrf($orgDetail['body']),'action'=>'update_module_item_status','record_id'=>(string)$orgId,'item_id'=>(string)$item['id'],'item_status'=>'completed']);}
$orgDetail=http('GET',$base.'?page=modules&module=organi&record_id='.$orgId,$jar('admin'));
http('POST',$base.'?page=modules&module=organi&record_id='.$orgId,$jar('admin'),['_csrf'=>csrf($orgDetail['body']),'action'=>'update_module_status','module'=>'organi','record_id'=>(string)$orgId,'status'=>'scheduled']);
$orgDetail=http('GET',$base.'?page=modules&module=organi&record_id='.$orgId,$jar('admin'));
http('POST',$base.'?page=modules&module=organi&record_id='.$orgId,$jar('admin'),['_csrf'=>csrf($orgDetail['body']),'action'=>'update_module_status','module'=>'organi','record_id'=>(string)$orgId,'status'=>'approved']);
$orgDetail=http('GET',$base.'?page=modules&module=organi&record_id='.$orgId,$jar('admin'));
check(contains($orgDetail['body'],'Quorum non raggiunto')||contains($orgDetail['body'],'Separazione dei compiti'),'Approvazione collegiale bloccata da quorum o separazione compiti');

$wb=http('GET',$base.'?page=modules&module=protocollo',$jar('admin'));
check(contains($wb['body'],'Whistleblowing'),'Whistleblowing riservato disponibile in Protocollo e documenti');
$detail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'));
http('POST',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'),['_csrf'=>csrf($detail['body']),'action'=>'upload_module_attachment','record_id'=>(string)$paymentRecordId,'classification'=>'restricted'],[],['attachment'=>$attachmentFile]);
$detail=http('GET',$base.'?page=modules&module=pagamenti&record_id='.$paymentRecordId,$jar('admin'));
check(contains($detail['body'],'versione 2'),'Documento con stesso nome versionato progressivamente');
$diagnostics=http('GET',$base.'?route=diagnostics',$jar('installer'));
$diagnosticsData=json_decode($diagnostics['body'],true);
check($diagnostics['status']===200&&($diagnosticsData['version']??'')!==''&&!contains($diagnostics['body'],'cron_token')&&contains($diagnostics['body'],'external_evidence_required'),'Diagnostica hosting superadmin senza segreti e limiti esterni');
$diagnosticsForbidden=http('GET',$base.'?route=diagnostics',$jar('admin'));
check($diagnosticsForbidden['status']===403,'Diagnostica hosting riservata al superadmin');

// Superadmin: contesto scuola/ruolo, utenti globali/scuola e impersonificazione.
$platformUsers=http('GET',$base.'?page=platform&view=users&q=docente@jisshi.local',$jar('installer'));
check(contains($platformUsers['body'],'Utenti piattaforma')&&contains($platformUsers['body'],'docente@jisshi.local')&&contains($platformUsers['body'],'Qualità dati e duplicati'),'Gestione utenti globale con ricerca e qualità duplicati');
$teacherIdentity=$q("SELECT id FROM `{$prefix}identities` WHERE email='docente@jisshi.local'");
$teacherDetail=http('GET',$base.'?page=platform&view=users&user_id='.$teacherIdentity['id'],$jar('installer'));
check(contains($teacherDetail['body'],'Membership, ruoli e plessi')&&contains($teacherDetail['body'],'Classi e assegnazioni')&&contains($teacherDetail['body'],'Impersonificazione sicura'),'Dettaglio utente globale con membership, classi e impersonificazione');
$tenantUsers=http('GET',$base.'?page=people&view=users&role=teacher',$jar('admin'));
check(contains($tenantUsers['body'],'Utenti della scuola')&&contains($tenantUsers['body'],'docente@jisshi.local'),'Gestione utenti per scuola con filtro ruolo');
$exportUsers=http('POST',$base.'?route=export_users',$jar('installer'),['_csrf'=>csrf($platformUsers['body']),'tenant_id'=>(string)$auroraId,'role'=>'teacher']);
check($exportUsers['status']===200&&contains($exportUsers['body'],'docente@jisshi.local')&&contains($exportUsers['body'],'RMIC000001:teacher'),'Export utenti controllato per scuola e ruolo');
$usersCsv=$tmp.'/users-import.csv';file_put_contents($usersCsv,"nome;cognome;email;ruolo;codice_scuola;codice_plesso\nImportato;Utente;importato-utente@test.local;docente;RMIC000001;\n");
$platformUsers=http('GET',$base.'?page=platform&view=users',$jar('installer'));
http('POST',$base.'?page=platform&view=users',$jar('installer'),['_csrf'=>csrf($platformUsers['body']),'action'=>'import_users_preview'],[],['csv'=>$usersCsv]);
$platformUsers=http('GET',$base.'?page=platform&view=users',$jar('installer'));
check(contains($platformUsers['body'],'Anteprima importazione utenti')&&contains($platformUsers['body'],'importato-utente@test.local'),'Import utenti globale con anteprima');
http('POST',$base.'?page=platform&view=users',$jar('installer'),['_csrf'=>csrf($platformUsers['body']),'action'=>'import_users_commit','confirm'=>'1']);
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}invitations` WHERE email='importato-utente@test.local' AND tenant_id=? AND role='teacher'",[$auroraId])['c']>=1,'Import utenti crea invito nella scuola indicata');
$secretaryIdentity=$q("SELECT id FROM `{$prefix}identities` WHERE email='segreteria@jisshi.local'");
$platformUsers=http('GET',$base.'?page=platform&view=users&user_id='.$secretaryIdentity['id'],$jar('installer'));
http('POST',$base.'?page=platform&view=users',$jar('installer'),['_csrf'=>csrf($platformUsers['body']),'action'=>'bulk_users','bulk_action'=>'suspend','confirm'=>'1','identity_ids'=>[(string)$secretaryIdentity['id']]]);
check(($q("SELECT status FROM `{$prefix}identities` WHERE id=?",[$secretaryIdentity['id']])['status']??'')==='suspended','Azione massiva sospende account utente');
$platformUsers=http('GET',$base.'?page=platform&view=users&user_id='.$secretaryIdentity['id'],$jar('installer'));
http('POST',$base.'?page=platform&view=users',$jar('installer'),['_csrf'=>csrf($platformUsers['body']),'action'=>'bulk_users','bulk_action'=>'activate','confirm'=>'1','identity_ids'=>[(string)$secretaryIdentity['id']]]);
check(($q("SELECT status FROM `{$prefix}identities` WHERE id=?",[$secretaryIdentity['id']])['status']??'')==='active','Azione massiva riattiva account utente');
$platformUsers=http('GET',$base.'?page=platform&view=users&user_id='.$secretaryIdentity['id'],$jar('installer'));
http('POST',$base.'?page=platform&view=users',$jar('installer'),['_csrf'=>csrf($platformUsers['body']),'action'=>'user_reset_link','identity_id'=>(string)$secretaryIdentity['id'],'confirm'=>'1']);
$platformUsers=http('GET',$base.'?page=platform&view=users&user_id='.$secretaryIdentity['id'],$jar('installer'));
preg_match('/page=reset&(?:amp;)?token=([A-Za-z0-9_-]+)/',html_entity_decode($platformUsers['body']),$resetMatch);
check(!empty($resetMatch[1])&&contains($platformUsers['body'],'Link di reset sicuro'),'Reset sicuro utente genera link monouso');
$resetPage=http('GET',$base.'?page=reset&token='.urlencode($resetMatch[1]??''),$jar('resetuser'));
http('POST',$base.'?page=reset&token='.urlencode($resetMatch[1]??''),$jar('resetuser'),['_csrf'=>csrf($resetPage['body']),'action'=>'reset_password','token'=>$resetMatch[1]??'','password'=>'NuovaPassword2026!','password_confirm'=>'NuovaPassword2026!']);
$resetLogin=login($base,$jar('resetuser2'),'segreteria@jisshi.local','NuovaPassword2026!');
check($resetLogin['status']===302,'Reset sicuro consente accesso con nuova password');

$platform=http('GET',$base.'?page=platform',$jar('installer'));
http('POST',$base.'?page=platform',$jar('installer'),['_csrf'=>csrf($platform['body']),'action'=>'switch_context','context'=>'superadmin:'.$auroraId.':parent']);
$superParent=http('GET',$base.'?page=people&view=students',$jar('installer'));
check(contains($superParent['body'],'Contesto superadmin')&&contains($superParent['body'],'Giulia Rossi')&&!contains($superParent['body'],'Teo Rossi'),'Contesto superadmin genitore limitato alla scuola selezionata');
$superAdminArea=http('GET',$base.'?page=admin',$jar('installer'));
check(contains($superAdminArea['body'],'Gestione scuola')&&contains($superAdminArea['body'],'Contesto superadmin'),'Contesto superadmin accede anche a gestione scuola');
$crossClass=$q("SELECT c.id FROM `{$prefix}classes` c WHERE c.tenant_id=? LIMIT 1",[$lumenId]);
http('POST',$base.'?page=people',$jar('installer'),['_csrf'=>csrf($superParent['body']),'action'=>'create_student','first_name'=>'Cross','last_name'=>'Superadmin','class_id'=>(string)$crossClass['id'],'status'=>'active']);
$superAfterCross=http('GET',$base.'?page=people&view=students',$jar('installer'));
check(contains($superAfterCross['body'],'Classe non trovata')&&(int)$q("SELECT COUNT(*) c FROM `{$prefix}students` WHERE first_name='Cross' AND last_name='Superadmin'")['c']===0,'Contesto superadmin non aggira isolamento cross-tenant');
$adminDash=http('GET',$base.'?page=dashboard',$jar('admin'));
http('POST',$base,$jar('admin'),['_csrf'=>csrf($adminDash['body']),'action'=>'switch_context','context'=>'superadmin:'.$lumenId.':admin']);
$adminAfterSwitch=http('GET',$base.'?page=dashboard',$jar('admin'));
check(!contains($adminAfterSwitch['body'],'Contesto superadmin'),'Non-superadmin non può usare contesto superadmin');
$superDash=http('GET',$base.'?page=dashboard',$jar('installer'));
http('POST',$base,$jar('installer'),['_csrf'=>csrf($superDash['body']),'action'=>'switch_context','context'=>'platform']);
$parentIdentity=$q("SELECT id FROM `{$prefix}identities` WHERE email='genitore@jisshi.local'");
$parentMembership=$q("SELECT id FROM `{$prefix}memberships` WHERE identity_id=? AND tenant_id=? AND role='parent'",[$parentIdentity['id'],$auroraId]);
$platformUsers=http('GET',$base.'?page=platform&view=users&user_id='.$parentIdentity['id'],$jar('installer'));
http('POST',$base.'?page=platform&view=users',$jar('installer'),['_csrf'=>csrf($platformUsers['body']),'action'=>'start_impersonation','membership_id'=>(string)$parentMembership['id'],'duration_minutes'=>'15','reason'=>'Verifica segnalazione accesso famiglia','current_password'=>'Superadmin2026!','confirm'=>'1']);
$impPeople=http('GET',$base.'?page=people&view=students',$jar('installer'));
check(contains($impPeople['body'],'Stai impersonando')&&contains($impPeople['body'],'Giulia Rossi')&&!contains($impPeople['body'],'Teo Rossi'),'Impersonificazione genitore con banner e isolamento tenant');
$impPlatform=http('GET',$base.'?page=platform',$jar('installer'));
check($impPlatform['status']===403&&contains($impPlatform['body'],'impersonificazione'),'Area piattaforma bloccata durante impersonificazione');
$impSecurity=http('GET',$base.'?page=security',$jar('installer'));
http('POST',$base.'?page=security',$jar('installer'),['_csrf'=>csrf($impSecurity['body']),'action'=>'setup_mfa','current_password'=>'JisshiDemo2026!']);
$impAfterMfa=http('GET',$base.'?page=dashboard',$jar('installer'));
check(contains($impAfterMfa['body'],'non consentita durante l’impersonificazione'),'MFA bloccata durante impersonificazione');
http('POST',$base.'?page=dashboard',$jar('installer'),['_csrf'=>csrf($impAfterMfa['body']),'action'=>'stop_impersonation']);
$platformAfterImp=http('GET',$base.'?page=platform&view=users&user_id='.$parentIdentity['id'],$jar('installer'));
check(contains($platformAfterImp['body'],'Impersonificazione terminata')&&contains($platformAfterImp['body'],'Utenti piattaforma'),'Uscita immediata impersonificazione ripristina superadmin');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}audit` WHERE action IN ('impersonation_started','impersonation_action','impersonation_ended','superadmin_context_selected','superadmin_context_action')")['c']>=5,'Audit contesto superadmin e impersonificazione completo');
$superIdentity=$q("SELECT identity_id FROM `{$prefix}platform_roles` WHERE role='superadmin' LIMIT 1");
$platformUsers=http('GET',$base.'?page=platform&view=users&user_id='.$superIdentity['identity_id'],$jar('installer'));
check(!contains($platformUsers['body'],'Avvia impersonificazione'),'Altro superadmin non impersonabile da interfaccia');
check(contains($dashCtx['body'],'skip-link')&&contains($dashCtx['body'],'aria-label="Navigazione principale"')&&contains($dashCtx['body'],'aria-current="page"'),'Regressione accessibilità skip link e navigazione etichettata');



$manifest=http('GET',$base.'?route=manifest');
$manifestData=json_decode($manifest['body'],true);
check(($manifestData['display']??'')==='standalone'&&count($manifestData['icons']??[])>=3&&count($manifestData['shortcuts']??[])===3,'Manifest PWA installabile con icone e scorciatoie');
$icon=http('GET',$base.'?route=pwa_icon&size=192');
check($icon['status']===200&&str_starts_with($icon['body'],"\x89PNG"),'Icona PWA PNG generata localmente');
$sw=http('GET',$base.'?route=sw.js');
check(contains($sw['body'],'jisshi-static-')&&contains($sw['body'],'?route=offline')&&contains($sw['body'],'req.method!=="GET"'),'Service worker versionato con offline sicuro');
$offline=http('GET',$base.'?route=offline');
check(contains($offline['body'],'non memorizza pagine autenticate'),'Pagina offline senza dati autenticati');
$security=http('GET',$base.'?page=security',$jar('admin'));
check(contains($security['body'],'Passkey / WebAuthn')&&contains($security['body'],'Codici di recupero')&&contains($security['body'],'Sessioni e dispositivi')&&contains($security['body'],'App installabile e notifiche')&&contains($security['body'],'Accessibilità e tema'),'Sicurezza con passkey, recupero, sessioni, PWA e tema');
$passkeyOptions=http('POST',$base.'?route=webauthn_register_options',$jar('admin'),[],['X-CSRF-Token: '.csrf($security['body']),'Content-Type: application/json']);
check($passkeyOptions['status']===200&&contains($passkeyOptions['body'],'pubKeyCredParams')&&contains($passkeyOptions['body'],'"attestation":"none"'),'Opzioni registrazione passkey WebAuthn');
http('POST',$base.'?page=security',$jar('admin'),['_csrf'=>csrf($security['body']),'action'=>'generate_recovery_codes','current_password'=>'JisshiDemo2026!']);
$security=http('GET',$base.'?page=security',$jar('admin'));
preg_match_all('/\b[A-F0-9]{5}-[A-F0-9]{5}\b/',$security['body'],$rcodes);
check(count($rcodes[0]??[])>=10,'Codici di recupero monouso generati');
$pushPayload=json_encode(['endpoint'=>'https://push.example.test/subscription/1','p256dh'=>'test-p256dh','auth'=>'test-auth','label'=>'Test']);
[$pushCode,$pushOut]=run_cmd(['curl','-sS','-b',$jar('admin'),'-c',$jar('admin'),'-H','Content-Type: application/json','-H','X-CSRF-Token: '.csrf($security['body']),'--data',$pushPayload,$base.'?route=push_subscribe']);
check(contains($pushOut,'"ok":true'),'Sottoscrizione push predisposta senza dati sensibili');
login($base,$jar('admin2'),'admin@jisshi.local','JisshiDemo2026!');
$admin2Page=http('GET',$base.'?page=dashboard',$jar('admin2'));
check(contains($admin2Page['body'],'Oggi')||contains($admin2Page['body'],'codice MFA')||contains($admin2Page['body'],'Codice MFA'),'Seconda sessione admin gestita');
$security=http('GET',$base.'?page=security',$jar('admin'));
http('POST',$base.'?page=security',$jar('admin'),['_csrf'=>csrf($security['body']),'action'=>'revoke_other_sessions']);
$admin2After=http('GET',$base.'?page=dashboard',$jar('admin2'));
check(contains($admin2After['body'],'Accedi'),'Revoca altre sessioni efficace');


$csvFile = $tmp . '/students.csv';
file_put_contents($csvFile, "nome;cognome;classe\n=Formula;Test;2ª B\nImportato;Studente;2ª B\n");
$adminPage = http('GET', $base . '?page=admin&view=imports', $jar('admin'));
$importPreview = http('POST', $base . '?page=admin&view=imports', $jar('admin'), ['_csrf' => csrf($adminPage['body']), 'action' => 'import_preview'], [], ['csv' => $csvFile]);
$adminPreview = http('GET', $base . '?page=admin&view=imports', $jar('admin'));
check(contains($adminPreview['body'], 'Anteprima importazione') && contains($adminPreview['body'], '2ª B'), 'Import CSV con anteprima e validazione');
http('POST', $base . '?page=admin&view=imports', $jar('admin'), ['_csrf' => csrf($adminPreview['body']), 'action' => 'import_commit', 'confirm' => '1', 'create_classes' => '1', 'duplicate_mode' => 'skip']);
$adminAfterImport = http('GET', $base . '?page=admin&view=imports', $jar('admin'));
check(contains($adminAfterImport['body'], 'Importati 2 studenti'), 'Import CSV studenti dopo conferma');
$export = http('POST', $base . '?route=export_students', $jar('admin'), ['_csrf' => csrf($adminAfterImport['body'])]);
check($export['status'] === 200 && contains($export['body'], "'=Formula"), 'Export CSV neutralizza formule');

$evil = $backupData;
$evil['tables']['students'][0]['id`; DROP TABLE students; --'] = 1;
$evilFile = $tmp . '/evil-backup.json';
file_put_contents($evilFile, json_encode($evil));
$platform = http('GET', $base . '?page=platform', $jar('installer'));
http('POST', $base . '?page=platform', $jar('installer'), ['_csrf' => csrf($platform['body']), 'action' => 'restore_backup', 'confirm_text' => 'RIPRISTINA PIATTAFORMA'], [], ['backup' => $evilFile]);
$adminAfterEvil = http('GET', $base . '?page=platform', $jar('installer'));
$peopleAfterEvil = http('GET', $base . '?page=people', $jar('admin'));
check(contains($adminAfterEvil['body'], 'non valido') && contains($peopleAfterEvil['body'], 'Giulia Rossi'), 'Restore con colonna malevola rifiutato senza perdita dati');

$platform = http('GET', $base . '?page=platform', $jar('installer'));
http('POST', $base . '?page=platform', $jar('installer'), ['_csrf' => csrf($platform['body']), 'action' => 'restore_backup', 'confirm_text' => 'RIPRISTINA PIATTAFORMA'], [], ['backup' => $backupFile]);
$adminAfterRestore = http('GET', $base . '?page=platform', $jar('installer'));
check(contains($adminAfterRestore['body'], 'Backup completo ripristinato'), 'Restore backup valido');
// Rimozione demo: solo superadmin, conferma forte, scuola reale preservata.
$platform = http('GET', $base . '?page=platform', $jar('installer'));
http('POST', $base . '?page=platform', $jar('installer'), ['_csrf' => csrf($platform['body']), 'action' => 'remove_demo', 'confirm' => 'sbagliato']);
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}tenants` WHERE is_demo=1")['c'] === 2, 'Rimozione demo senza conferma forte rifiutata');
$platform = http('GET', $base . '?page=platform', $jar('installer'));
http('POST', $base . '?page=platform', $jar('installer'), ['_csrf' => csrf($platform['body']), 'action' => 'remove_demo', 'confirm' => 'ELIMINA DEMO']);
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}tenants` WHERE is_demo=1")['c'] === 0, 'Superadmin rimuove demo');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}tenants` WHERE code='TEST000001' AND is_demo=0")['c'] === 1, 'Rimozione demo preserva scuola reale');

// Cron: solo POST + header token.
$cronGet = http('GET', $base . '?route=maintenance', null, [], ['X-Jisshi-Cron: ' . $config['cron_token']]);
check($cronGet['status'] === 405, 'Manutenzione cron via GET rifiutata');
$cronWrong = http('POST', $base . '?route=maintenance', null, [], ['X-Jisshi-Cron: sbagliato']);
check($cronWrong['status'] === 403, 'Token cron errato rifiutato');
$cronOk = http('POST', $base . '?route=maintenance', null, [], ['X-Jisshi-Cron: ' . $config['cron_token']]);
check($cronOk['status'] === 200 && contains($cronOk['body'], '"ok":true'), 'Token cron corretto avvia manutenzione');


// Aggiornamento bootstrap superadmin: preserva config/storage/db, rollback/resume.
file_put_contents($app . '/jisshi-storage/sentinel.txt', 'preservami');
$configBefore = file_get_contents($app . '/jisshi-config.php');
$asset = http('GET', 'http://127.0.0.1:' . $webPort . '/public/assets/css/jisshi.css');
check($asset['status'] === 200 && contains($asset['body'], 'Bootstrap 5'), 'Asset UI locali serviti separatamente');
$platform = http('GET', $base . '?page=platform', $jar('installer'));
$update = http('POST', $base, $jar('installer'), ['_csrf'=>csrf($platform['body']),'action'=>'bootstrap_upload_update','sha256'=>$packageSha], [], ['package'=>$packageDir . '/jisshi-0.8.0.zip']);
check(contains($update['body'], 'Pacchetto Jisshi 0.8.0 installato'), 'Superadmin aggiorna con ZIP manuale verificato');
check(is_file($app . '/public/assets/css/jisshi.css') && is_file($app . '/public/assets/vendor/bootstrap/css/bootstrap.min.css') && is_file($app . '/public/assets/vendor/bootstrap-icons/bootstrap-icons.svg'), 'Asset interfaccia presenti dopo aggiornamento');
$cssAfterUpdate = http('GET', preg_replace('#/index\.php$#', '', $base) . '/public/assets/css/jisshi.css?v=0.8.0', $jar('installer'));
check($cssAfterUpdate['status'] === 200 && contains($cssAfterUpdate['headers'], 'text/css'), 'CSS locale servito dopo aggiornamento');
check(file_get_contents($app . '/jisshi-config.php') === $configBefore && file_get_contents($app . '/jisshi-storage/sentinel.txt') === 'preservami', 'Aggiornamento preserva config e storage');
check((int)$q("SELECT COUNT(*) c FROM `{$prefix}tenants` WHERE code='TEST000001'")['c'] === 1, 'Aggiornamento preserva database/scuole');
$schoolAdminDashboard = http('GET', $base . '?page=dashboard', $jar('schooladmin'));
$forbiddenUpdate = http('POST', $base, $jar('schooladmin'), ['_csrf'=>csrf($schoolAdminDashboard['body']),'action'=>'bootstrap_update']);
check($forbiddenUpdate['status'] === 403 && contains($forbiddenUpdate['body'], 'riservata al superadmin'), 'Non-superadmin non aggiorna pacchetto');
$platform = http('GET', $base . '?page=platform', $jar('installer'));
$rollback = http('POST', $base, $jar('installer'), ['_csrf'=>csrf($platform['body']),'action'=>'bootstrap_rollback']);
check(contains($rollback['body'], 'installato') && is_file($app . '/laravel/public/index.php') && file_get_contents($app . '/jisshi-storage/sentinel.txt') === 'preservami', 'Rollback file superadmin preserva storage');
$platform = http('GET', $base . '?page=platform', $jar('installer'));
$resume = http('POST', $base, $jar('installer'), ['_csrf'=>csrf($platform['body']),'action'=>'bootstrap_resume']);
check(contains($resume['body'], 'Pacchetto Jisshi 0.8.0 installato'), 'Aggiornamento riprendibile da staging');

// Migrazione schema precedente -> pacchetto senza perdita dati.
$oldPrefix = 'old_' . bin2hex(random_bytes(3)) . '_';
$pdo->exec("CREATE TABLE `{$oldPrefix}settings` (k VARCHAR(120) PRIMARY KEY, v TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE `{$oldPrefix}identities` (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE `{$oldPrefix}tenants` (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, code VARCHAR(30) NOT NULL UNIQUE, type VARCHAR(40) NOT NULL DEFAULT 'statale', created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE `{$oldPrefix}memberships` (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identity_id BIGINT UNSIGNED NOT NULL, tenant_id BIGINT UNSIGNED NOT NULL, role VARCHAR(40) NOT NULL, label VARCHAR(190) NULL, UNIQUE KEY uq_membership (identity_id, tenant_id, role)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE `{$oldPrefix}audit` (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NULL, identity_id BIGINT UNSIGNED NULL, action VARCHAR(120) NOT NULL, details TEXT NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$oldHash = password_hash('VecchioAdmin2026!', PASSWORD_DEFAULT);
$pdo->prepare("INSERT INTO `{$oldPrefix}identities` (email,password_hash,name,created_at) VALUES (?,?,?,NOW())")->execute(['vecchio-admin@test.local',$oldHash,'Vecchio Admin']);
$oldIdentityId = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO `{$oldPrefix}tenants` (name,code,type,created_at) VALUES (?,?,?,NOW())")->execute(['Scuola Esistente','OLD0000001','paritaria']);
$oldTenantId = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO `{$oldPrefix}memberships` (identity_id,tenant_id,role,label) VALUES (?,?,?,?)")->execute([$oldIdentityId,$oldTenantId,'admin','Amministratore']);
$pdo->prepare("INSERT INTO `{$oldPrefix}audit` (tenant_id,identity_id,action,details,created_at) VALUES (?,?,?,?,NOW())")->execute([$oldTenantId,$oldIdentityId,'installed','Jisshi schema precedente']);
$pdo->prepare("INSERT INTO `{$oldPrefix}settings` (k,v) VALUES (?,?)")->execute(['demo_enabled','0']);
$oldApp = $tmp . '/old-app';
mkdir($oldApp, 0770, true);
copy($root . '/index.php', $oldApp . '/index.php');
$oldConfig = [
    'db_host'=>$db['host'],'db_port'=>$db['port'],'db_name'=>$db['name'],'db_user'=>$db['user'],'db_pass'=>$db['pass'],
    'db_prefix'=>$oldPrefix,'app_key'=>bin2hex(random_bytes(16)),'cron_token'=>bin2hex(random_bytes(16)),
    'cron_mode'=>'none','installed_at'=>date('Y-m-d H:i:s'),'version'=>'0.0.0',
];
file_put_contents($oldApp . '/jisshi-config.php', "<?php\nreturn " . var_export($oldConfig, true) . ";\n");
$oldPort = free_port();
start_process(['sh', '-c', 'JISSHI_BOOTSTRAP_TEST_MODE=1 JISSHI_BOOTSTRAP_API_URL=' . escapeshellarg($mockApi)
    . ' exec ' . escapeshellarg($phpBinary) . ' -d upload_max_filesize=64M -d post_max_size=64M -d memory_limit=512M -d session.save_path=' . escapeshellarg($tmp . '/sessions') . ' -S 127.0.0.1:' . $oldPort . ' -t ' . escapeshellarg($oldApp)], $tmp . '/php-old.log');
check(wait_tcp($oldPort), 'Server migrazione raggiungibile');
$oldBase = 'http://127.0.0.1:' . $oldPort . '/index.php';
$legacyPage = http('GET', $oldBase, $jar('oldadmin'));
check(contains($legacyPage['body'], 'Accedi come amministratore installatore'), 'Bootstrap legacy chiede login installatore');
$legacyLogin = http('POST', $oldBase, $jar('oldadmin'), ['_csrf'=>csrf($legacyPage['body']),'action'=>'bootstrap_legacy_login','email'=>'vecchio-admin@test.local','password'=>'VecchioAdmin2026!']);
check($legacyLogin['status'] === 302, 'Login legacy bootstrap riuscito');
$legacyBootstrap = http('GET', $oldBase . '?bootstrap=1', $jar('oldadmin'));
$legacyInstall = http('POST', $oldBase, $jar('oldadmin'), ['_csrf'=>csrf($legacyBootstrap['body']),'action'=>'bootstrap_install']);
check(contains($legacyInstall['body'], 'Pacchetto Jisshi 0.8.0 installato') && is_file($oldApp . '/laravel/public/index.php'), 'Bootstrap installa pacchetto su installazione precedente in un unico file');
$oldLogin = login($oldBase, $jar('oldadmin-fresh'), 'vecchio-admin@test.local', 'VecchioAdmin2026!');
check($oldLogin['status'] === 302 && contains($oldLogin['headers'], 'page=platform'), 'Migrazione promuove amministratore schema precedente a superadmin');
$oldPlatform = http('GET', $oldBase . '?page=platform', $jar('oldadmin'));
check(contains($oldPlatform['body'], 'Scuola Esistente'), 'Migrazione preserva scuola esistente');
check((int)$q("SELECT COUNT(*) c FROM `{$oldPrefix}platform_roles` WHERE role='superadmin'")['c'] === 1, 'Migrazione crea un solo superadmin');
$oldPlatformAgain = http('GET', $oldBase . '?page=platform', $jar('oldadmin'));
check((int)$q("SELECT COUNT(*) c FROM `{$oldPrefix}platform_roles` WHERE role='superadmin'")['c'] === 1, 'Migrazione idempotente');


// Rate limiting su identificativo inesistente.
for ($i = 0; $i < 8; $i++) login($base, $jar('ratelimit'), 'nessuno@test.local', 'sbagliata');
$limited = login($base, $jar('ratelimit'), 'nessuno@test.local', 'sbagliata');
check($limited['status'] === 429, 'Rate limiting login dopo tentativi ripetuti');

echo "\n";
if ($failures) {
    echo 'FALLITI ' . count($failures) . "/$checks: " . implode('; ', $failures) . "\n";
    exit(1);
}
echo "Tutti i test superati ($checks controlli).\n";
