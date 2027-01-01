<?php
declare(strict_types=1);
/*
 * Jisshi bootstrap — unico file da caricare manualmente su shared hosting.
 * Non contiene l'applicazione: scarica/verifica/estrae il pacchetto ufficiale
 * da GitHub Releases, poi delega al front controller Laravel. Gestisce anche
 * aggiornamenti superadmin, staging, backup file e rollback.
 */
const JISSHI_BOOTSTRAP_VERSION = '0.8.0';
const JISSHI_GITHUB_REPO = 'SimoRNX/jisshi';
const JISSHI_ROOT = __DIR__;
const JISSHI_APP_FILE = __DIR__ . '/laravel/public/index.php';
const JISSHI_CONFIG_FILE = __DIR__ . '/jisshi-config.php';
const JISSHI_STORAGE_DIR = __DIR__ . '/jisshi-storage';
const JISSHI_MAX_PACKAGE_BYTES = 67108864;
const JISSHI_MAX_EXTRACTED_BYTES = 268435456;
const JISSHI_MAX_PACKAGE_FILES = 15000;

function jb_h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function jb_is_https(): bool { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'); }
function jb_test_mode(): bool { return getenv('JISSHI_BOOTSTRAP_TEST_MODE') === '1'; }
function jb_headers(): void {
    if (headers_sent()) return;
    header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; script-src 'none'; img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer'); header('Cache-Control: no-store, private');
    if (jb_is_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
function jb_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1'); ini_set('session.cookie_httponly', '1');
    session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','cookie_secure'=>jb_is_https(),'use_strict_mode'=>true,'use_only_cookies'=>true]);
}
function jb_csrf(): string { jb_session(); if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24)); return (string)$_SESSION['csrf']; }
function jb_require_csrf(): void {
    jb_session();
    if (!hash_equals(jb_csrf(), (string)($_POST['_csrf'] ?? ''))) { http_response_code(419); jb_page('Sessione scaduta', '<p>Torna indietro, ricarica la pagina e riprova.</p>'); exit; }
}
function jb_page(string $title, string $body, int $status = 200): void {
    http_response_code($status); jb_headers();
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
        . '<title>' . jb_h($title) . ' · Jisshi</title><meta name="theme-color" content="#101c2e"><style>'
        . ':root{--bg:#f3f5f8;--surface:#fff;--soft:#f8fafc;--text:#172033;--muted:#5f6b7d;--line:#d9dee8;--line-strong:#c3ccd9;--brand:#2451c6;--brand-dark:#1d43a8;--brand-soft:#e8eefc;--navy:#101c2e;--danger:#b42318;--danger-bg:#feecea;--ok:#137547;--ok-bg:#e5f4ec;--warn:#955f00;--warn-bg:#fff3d6}'
        . '*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;line-height:1.55;-webkit-font-smoothing:antialiased}'
        . '.shell{min-height:100vh;display:grid;grid-template-columns:minmax(320px,40%) 1fr}.aside{display:flex;flex-direction:column;padding:clamp(28px,5vw,56px);background:var(--navy);color:#fff}.brand{display:flex;align-items:center;gap:11px;font-weight:800;font-size:20px;letter-spacing:-.025em}.mark{width:36px;height:36px;border-radius:10px;display:grid;place-items:center;background:var(--brand);color:#fff}.aside-copy{max-width:500px;margin:auto 0;padding:64px 0}.aside-copy .eyebrow{color:#9fb6e8}.aside-copy h2{font-size:clamp(34px,4.5vw,52px);line-height:1.08;letter-spacing:-.04em;margin:0}.aside-copy p{color:#c8d3e4;font-size:17px;margin:18px 0 0}.points{display:grid;gap:14px;margin:0;padding:0;list-style:none;color:#dbe4f2}.points li{display:flex;gap:11px}.points span:first-child{color:#9fb6e8;font-weight:800}'
        . 'main{min-width:0;padding:clamp(28px,5vw,64px)}.panel{width:min(820px,100%);margin:0 auto}.top{display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:28px}.pill{display:inline-flex;align-items:center;min-height:28px;padding:3px 10px;border-radius:999px;background:var(--brand-soft);color:var(--brand-dark);font-size:12.5px;font-weight:750}'
        . 'h1{font-size:clamp(32px,4vw,44px);line-height:1.12;letter-spacing:-.035em;margin:0}.lead{color:var(--muted);font-size:16px;max-width:720px;margin:12px 0 26px}.card{background:var(--surface);border:1px solid var(--line);border-radius:14px;padding:clamp(22px,4vw,36px);margin-top:18px;box-shadow:0 1px 2px rgba(16,28,46,.04),0 8px 24px rgba(16,28,46,.04)}.card h2{font-size:21px;letter-spacing:-.02em;margin:0 0 8px}'
        . '.eyebrow{color:var(--brand);font-weight:800;letter-spacing:.11em;text-transform:uppercase;font-size:12px;margin-bottom:8px}label{display:block;font-weight:700;font-size:14px;margin:18px 0}input{width:100%;min-height:46px;margin-top:7px;padding:10px 12px;border:1px solid var(--line-strong);border-radius:9px;background:#fff;color:var(--text);font:inherit}input:focus{border-color:var(--brand);outline:3px solid rgba(36,81,198,.18);outline-offset:0}'
        . 'button,.button{min-height:44px;display:inline-flex;align-items:center;justify-content:center;border:1px solid var(--brand);border-radius:9px;padding:9px 16px;background:var(--brand);color:#fff;font-weight:750;text-decoration:none;cursor:pointer}button.secondary,.button.secondary{background:#fff;color:var(--text);border-color:var(--line-strong)}button.danger{background:var(--danger-bg);color:var(--danger);border-color:#f3c4c0}button:hover,.button:hover{background:var(--brand-dark);color:#fff}button.secondary:hover,.button.secondary:hover{background:var(--soft);color:var(--text)}:focus-visible{outline:3px solid rgba(36,81,198,.38);outline-offset:2px}'
        . '.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}.alert{border:1px solid transparent;border-radius:11px;padding:14px 16px;margin:18px 0}.error{background:var(--danger-bg);border-color:#f3c4c0;color:#7a271a}.success{background:var(--ok-bg);border-color:#bfe3cf;color:#0d5c36}'
        . '.steps{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:28px 0;padding:0;list-style:none}.steps li{padding-top:10px;border-top:4px solid var(--line);color:var(--muted);font-size:13px;font-weight:750}.steps li.done{border-color:var(--ok);color:var(--text)}.steps li.current{border-color:var(--brand);color:var(--text)}'
        . '.checks{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:22px 0}.check{display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--soft);border:1px solid var(--line);border-radius:10px;padding:13px 14px}.check small{display:block;color:var(--muted);font-weight:500}.badge{display:inline-flex;align-items:center;min-height:28px;padding:3px 9px;border-radius:999px;background:var(--ok-bg);color:var(--ok);font-size:12.5px;font-weight:750;white-space:nowrap}.badge.warn{background:var(--warn-bg);color:var(--warn)}.badge.bad{background:var(--danger-bg);color:var(--danger)}.muted{color:var(--muted)}code{overflow-wrap:anywhere}'
        . '@media(max-width:860px){.shell{display:block}.aside{padding:20px}.aside-copy,.points{display:none}main{padding:28px 16px 48px}.checks{grid-template-columns:1fr}.steps{gap:8px}.steps li{font-size:12px}.actions button,.actions .button{width:100%}}'
        . '@media(prefers-reduced-motion:reduce){*{transition-duration:.01ms!important;animation-duration:.01ms!important}}</style></head><body>'
        . '<div class="shell"><aside class="aside"><div class="brand"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></div>'
        . '<div class="aside-copy"><div class="eyebrow">Installazione guidata</div><h2>La piattaforma, pronta senza complessità.</h2><p>Pacchetto verificato, database e superadmin in un percorso breve. Nessuna scuola viene creata durante l’installazione.</p></div>'
        . '<ul class="points"><li><span aria-hidden="true">✓</span><span>Checksum e manifest verificati</span></li><li><span aria-hidden="true">✓</span><span>Hosting condiviso PHP/MySQL</span></li><li><span aria-hidden="true">✓</span><span>Aggiornamenti e rollback dal superadmin</span></li></ul></aside>'
        . '<main id="contenuto"><div class="panel"><div class="top"><span class="pill">Versione ' . JISSHI_BOOTSTRAP_VERSION . '</span><span class="muted">Bootstrap installer</span></div>' . $body . '</div></main></div></body></html>';
}

function jb_error_page(string $message, int $status = 400): void {
    jb_page('Operazione non riuscita', '<div class="eyebrow">Bootstrap</div><h1>Non è stato possibile continuare.</h1>'
        . '<div class="alert error">' . jb_h($message) . '</div>'
        . '<p class="lead">Nessuna configurazione, nessuno storage e nessun dato nel database sono stati cancellati. Puoi riprovare dal download GitHub oppure caricare manualmente lo ZIP ufficiale con il suo SHA-256.</p>'
        . '<div class="actions"><a class="button secondary" href="index.php">Torna al bootstrap</a></div>', $status);
}
function jb_ensure_dir(string $dir): void { if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) throw new RuntimeException('Impossibile creare la cartella di lavoro. Controlla i permessi dell’hosting.'); }
function jb_storage(): string {
    jb_ensure_dir(JISSHI_STORAGE_DIR);
    if (!is_file(JISSHI_STORAGE_DIR . '/.htaccess')) @file_put_contents(JISSHI_STORAGE_DIR . '/.htaccess', "Require all denied\nDeny from all\n", LOCK_EX);
    if (!is_file(JISSHI_STORAGE_DIR . '/web.config')) @file_put_contents(JISSHI_STORAGE_DIR . '/web.config', '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' . "\n", LOCK_EX);
    return JISSHI_STORAGE_DIR;
}
function jb_state_path(): string { return jb_storage() . '/bootstrap-state.json'; }
function jb_read_state(): array { $p = JISSHI_STORAGE_DIR . '/bootstrap-state.json'; if (!is_file($p)) return []; $s = json_decode((string)file_get_contents($p), true); return is_array($s) ? $s : []; }
function jb_write_state(array $state): void { $state['updated_at'] = date('c'); $tmp = jb_state_path() . '.tmp-' . bin2hex(random_bytes(4)); file_put_contents($tmp, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n", LOCK_EX); rename($tmp, jb_state_path()); }
function jb_lock() { $h = fopen(jb_storage() . '/bootstrap.lock', 'c+'); if (!$h || !flock($h, LOCK_EX | LOCK_NB)) throw new RuntimeException('Un’altra installazione o aggiornamento è già in corso. Attendi e riprova.'); return $h; }
function jb_config(): ?array { if (!is_file(JISSHI_CONFIG_FILE)) return null; $c = require JISSHI_CONFIG_FILE; return is_array($c) ? $c : null; }
function jb_table(array $config, string $name): string { $p = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($config['db_prefix'] ?? 'jisshi_')); return '`' . $p . $name . '`'; }
function jb_require_superadmin(): array {
    jb_session(); $config = jb_config(); $identityId = (int)($_SESSION['identity_id'] ?? 0);
    if (!$config || $identityId <= 0) {
        if ($config && !is_file(JISSHI_APP_FILE)) { jb_legacy_login_page(); exit; }
        jb_page('Accesso riservato', '<div class="eyebrow">Superadmin</div><h1>Operazione riservata al superadmin.</h1><p class="lead">Accedi prima come superadmin: solo il superadmin della piattaforma può installare o aggiornare il pacchetto Jisshi.</p><div class="actions"><a class="button" href="index.php?page=platform">Vai a Jisshi</a></div>', 403); exit;
    }
    $pdo = null; $allowed = false;
    try {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', (string)$config['db_host'], (int)($config['db_port'] ?? 3306), (string)$config['db_name']),
            (string)$config['db_user'], (string)$config['db_pass'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($config['db_prefix'] ?? 'jisshi_'));
        $exists = function (string $table) use ($pdo, $prefix): bool { $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?'); $s->execute([$prefix . $table]); return (int)$s->fetchColumn() > 0; };
        if ($exists('identity_sessions') && !empty($_SESSION['session_record_id'])) {
            $s = $pdo->prepare('SELECT COUNT(*) FROM ' . jb_table($config, 'identity_sessions') . ' WHERE id=? AND identity_id=? AND revoked_at IS NULL');
            $s->execute([(int)$_SESSION['session_record_id'], $identityId]);
            if ((int)$s->fetchColumn() === 0) { $_SESSION = []; $identityId = 0; }
        }
        if ($identityId > 0 && $exists('platform_roles')) {
            $s = $pdo->prepare('SELECT COUNT(*) FROM ' . jb_table($config, 'platform_roles') . " WHERE identity_id=? AND role='superadmin'"); $s->execute([$identityId]); $allowed = (int)$s->fetchColumn() > 0;
        } elseif ($exists('audit')) {
            // Compatibilità con installazioni precedenti in un unico file: chi ha installato diventa superadmin alla migrazione.
            $s = $pdo->prepare('SELECT COUNT(*) FROM ' . jb_table($config, 'audit') . " WHERE identity_id=? AND action='installed'"); $s->execute([$identityId]); $allowed = (int)$s->fetchColumn() > 0;
            if (!$allowed && $exists('memberships')) { $s = $pdo->prepare('SELECT COUNT(*) FROM ' . jb_table($config, 'memberships') . " WHERE identity_id=? AND role='admin'"); $s->execute([$identityId]); $allowed = (int)$s->fetchColumn() > 0; }
        }
    } catch (Throwable) { $allowed = false; }
    if (!$allowed || !$pdo instanceof PDO) {
        jb_page('Accesso riservato', '<div class="eyebrow">Superadmin</div><h1>Operazione riservata al superadmin.</h1><p class="lead">Amministratori di scuola, segreteria, docenti, famiglie e studenti non possono aggiornare la piattaforma.</p><div class="actions"><a class="button secondary" href="index.php">Torna a Jisshi</a></div>', 403); exit;
    }
    return [$pdo, $config, $identityId];
}

function jb_legacy_login_page(string $error = ''): void {
    jb_page('Accedi per aggiornare', '<div class="eyebrow">Migrazione pacchetto</div><h1>Accedi come amministratore installatore.</h1>'
        . '<p class="lead">Questa installazione precedente non ha ancora il pacchetto applicativo separato. Accedi con l’account che aveva installato Jisshi: configurazione, storage e database verranno preservati e diventerai superadmin alla migrazione.</p>'
        . ($error ? '<div class="alert error">' . jb_h($error) . '</div>' : '')
        . '<section class="card"><form method="post"><input type="hidden" name="_csrf" value="' . jb_h(jb_csrf()) . '">'
        . '<input type="hidden" name="action" value="bootstrap_legacy_login">'
        . '<label>Email<input name="email" type="email" required autocomplete="username"></label>'
        . '<label>Password<input name="password" type="password" required autocomplete="current-password"></label>'
        . '<div class="actions"><button type="submit">Accedi e continua aggiornamento</button></div></form></section>', $error ? 403 : 200);
}
function jb_handle_legacy_login(): void {
    jb_require_csrf(); jb_session();
    $attempts = (int)($_SESSION['bootstrap_login_attempts'] ?? 0);
    if ($attempts >= 8) { jb_legacy_login_page('Troppi tentativi. Riprova più tardi.'); exit; }
    $config = jb_config(); $email = strtolower(trim((string)($_POST['email'] ?? ''))); $password = (string)($_POST['password'] ?? '');
    $identity = null; $allowed = false;
    try {
        if (!$config) throw new RuntimeException('config');
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', (string)$config['db_host'], (int)($config['db_port'] ?? 3306), (string)$config['db_name']),
            (string)$config['db_user'], (string)$config['db_pass'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        $stmt = $pdo->prepare('SELECT * FROM ' . jb_table($config, 'identities') . ' WHERE email=?'); $stmt->execute([$email]); $identity = $stmt->fetch() ?: null;
        $hash = $identity ? (string)$identity['password_hash'] : '$2y$10$0j2TUCvQO3HOb9v/ELkt/esZHPRjlyoyfezPq2K8oii6IV9BngUim';
        if ($identity && strlen($password) <= 200 && password_verify($password, $hash)) {
            $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($config['db_prefix'] ?? 'jisshi_'));
            $exists = function (string $table) use ($pdo, $prefix): bool { $q = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?'); $q->execute([$prefix . $table]); return (int)$q->fetchColumn() > 0; };
            if ($exists('platform_roles')) { $q = $pdo->prepare('SELECT COUNT(*) FROM ' . jb_table($config, 'platform_roles') . " WHERE identity_id=? AND role='superadmin'"); $q->execute([(int)$identity['id']]); $allowed = (int)$q->fetchColumn() > 0; }
            if (!$allowed && $exists('audit')) { $q = $pdo->prepare('SELECT COUNT(*) FROM ' . jb_table($config, 'audit') . " WHERE identity_id=? AND action='installed'"); $q->execute([(int)$identity['id']]); $allowed = (int)$q->fetchColumn() > 0; }
            if (!$allowed && $exists('memberships')) { $q = $pdo->prepare('SELECT COUNT(*) FROM ' . jb_table($config, 'memberships') . " WHERE identity_id=? AND role='admin'"); $q->execute([(int)$identity['id']]); $allowed = (int)$q->fetchColumn() > 0; }
        }
    } catch (Throwable) { $allowed = false; }
    if (!$allowed || !$identity) {
        $_SESSION['bootstrap_login_attempts'] = $attempts + 1;
        jb_legacy_login_page('Email, password o permessi non corretti.'); exit;
    }
    session_regenerate_id(true); $_SESSION['csrf'] = bin2hex(random_bytes(24));
    $_SESSION['identity_id'] = (int)$identity['id']; $_SESSION['authenticated_at'] = time(); $_SESSION['last_activity'] = time();
    $_SESSION['context_mode'] = 'platform'; unset($_SESSION['bootstrap_login_attempts']);
    header('Location: index.php?bootstrap=1'); exit;
}
function jb_audit(?PDO $pdo, ?array $config, ?int $identityId, string $action, string $details): void {
    if (!$pdo || !$config) return;
    try {
        $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($config['db_prefix'] ?? 'jisshi_'));
        $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?'); $s->execute([$prefix . 'audit']);
        if ((int)$s->fetchColumn() === 0) return;
        $s = $pdo->prepare('INSERT INTO ' . jb_table($config, 'audit') . ' (tenant_id,identity_id,action,details,created_at) VALUES (NULL,?,?,?,?)');
        $s->execute([$identityId, $action, mb_substr($details, 0, 500), date('Y-m-d H:i:s')]);
    } catch (Throwable) {}
}

function jb_allowed_download_host(string $host): bool {
    if (jb_test_mode() && in_array($host, ['127.0.0.1', 'localhost'], true)) return true;
    return in_array($host, ['api.github.com','github.com','objects.githubusercontent.com','release-assets.githubusercontent.com'], true);
}
function jb_http_get(string $url, int $maxBytes): string {
    for ($redirect = 0; $redirect <= 5; $redirect++) {
        $parts = parse_url($url); $scheme = strtolower((string)($parts['scheme'] ?? '')); $host = strtolower((string)($parts['host'] ?? ''));
        if (!jb_allowed_download_host($host) || ($scheme !== 'https' && !(jb_test_mode() && $scheme === 'http')))
            throw new RuntimeException('Download rifiutato: è consentita solo la release ufficiale HTTPS di GitHub.');
        $headers = []; $body = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>15,CURLOPT_TIMEOUT=>90,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_USERAGENT=>'Jisshi-Bootstrap/' . JISSHI_BOOTSTRAP_VERSION,
                CURLOPT_HTTPHEADER=>['Accept: application/vnd.github+json'],
                CURLOPT_HEADERFUNCTION=>function ($ch, string $line) use (&$headers): int { $headers[] = trim($line); return strlen($line); },
                CURLOPT_WRITEFUNCTION=>function ($ch, string $chunk) use (&$body, $maxBytes): int { if (strlen($body) + strlen($chunk) > $maxBytes) return 0; $body .= $chunk; return strlen($chunk); }]);
            $ok = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $error = curl_error($ch); curl_close($ch);
            if ($ok === false) throw new RuntimeException('Download da GitHub non riuscito. L’hosting potrebbe bloccare le connessioni HTTPS in uscita; usa il caricamento manuale dello ZIP. Dettaglio: ' . ($error ?: 'errore di rete'));
        } else {
            $context = stream_context_create(['http'=>['method'=>'GET','timeout'=>90,'follow_location'=>0,'ignore_errors'=>true,
                'header'=>"User-Agent: Jisshi-Bootstrap/" . JISSHI_BOOTSTRAP_VERSION . "\r\nAccept: application/vnd.github+json\r\n"],
                'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
            $stream = @fopen($url, 'rb', false, $context);
            if (!$stream) throw new RuntimeException('Download da GitHub non riuscito. L’hosting potrebbe bloccare le connessioni HTTPS in uscita; usa il caricamento manuale dello ZIP.');
            $meta = stream_get_meta_data($stream); $headers = $meta['wrapper_data'] ?? [];
            $body = stream_get_contents($stream, $maxBytes + 1); fclose($stream); $status = 0;
            foreach ($headers as $header) if (preg_match('#^HTTP/\S+\s+(\d+)#', (string)$header, $m)) $status = (int)$m[1];
            if ($body === false) throw new RuntimeException('Download da GitHub non riuscito; usa il caricamento manuale dello ZIP.');
        }
        if (strlen($body) > $maxBytes) throw new RuntimeException('Il file scaricato supera il limite di sicurezza.');
        if (in_array($status, [301,302,303,307,308], true)) {
            $location = '';
            foreach ($headers as $header) if (stripos((string)$header, 'Location:') === 0) $location = trim(substr((string)$header, 9));
            if ($location === '') throw new RuntimeException('GitHub ha restituito un reindirizzamento non valido.');
            $url = $location; continue;
        }
        if ($status < 200 || $status >= 300) throw new RuntimeException('GitHub non ha restituito la release richiesta (HTTP ' . $status . '). Riprova o usa lo ZIP manuale.');
        return $body;
    }
    throw new RuntimeException('Troppi reindirizzamenti durante il download da GitHub.');
}
function jb_latest_release_package(): array {
    $apiUrl = jb_test_mode() && getenv('JISSHI_BOOTSTRAP_API_URL') ? (string)getenv('JISSHI_BOOTSTRAP_API_URL')
        : 'https://api.github.com/repos/' . JISSHI_GITHUB_REPO . '/releases/latest';
    $release = json_decode(jb_http_get($apiUrl, 2097152), true);
    if (!is_array($release) || empty($release['assets']) || !is_array($release['assets'])) throw new RuntimeException('Nessuna release Jisshi valida trovata su GitHub.');
    $zip = null; $sha = null;
    foreach ($release['assets'] as $asset) {
        $name = (string)($asset['name'] ?? '');
        if (preg_match('/^jisshi-(\d+\.\d+\.\d+)\.zip$/', $name, $m)) $zip = ['name'=>$name,'version'=>$m[1],'url'=>(string)($asset['browser_download_url'] ?? '')];
        if (preg_match('/^jisshi-\d+\.\d+\.\d+\.zip\.sha256$/', $name)) $sha = ['name'=>$name,'url'=>(string)($asset['browser_download_url'] ?? '')];
    }
    if (!$zip || !$sha || $zip['url'] === '' || $sha['url'] === '') throw new RuntimeException('La release GitHub non contiene pacchetto ZIP e checksum SHA-256 Jisshi.');
    if (!preg_match('/\b([a-fA-F0-9]{64})\b/', jb_http_get($sha['url'], 4096), $m)) throw new RuntimeException('Checksum SHA-256 della release non valido.');
    return [jb_http_get($zip['url'], JISSHI_MAX_PACKAGE_BYTES), strtolower($m[1]), $zip['version'], $zip['name']];
}

function jb_setting(PDO $pdo, array $config, string $key, ?string $value = null): ?string {
    if ($value !== null) {
        $stmt = $pdo->prepare('INSERT INTO ' . jb_table($config, 'settings') . ' (k,v) VALUES (?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)');
        $stmt->execute([$key, $value]); return $value;
    }
    $stmt = $pdo->prepare('SELECT v FROM ' . jb_table($config, 'settings') . ' WHERE k=?');
    $stmt->execute([$key]); $row = $stmt->fetch();
    return $row ? (string)$row['v'] : null;
}
function jb_nightly_auto_update(): void {
    if ((($_GET['route'] ?? '') !== 'maintenance') || (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST')) return;
    $config = jb_config(); if (!$config || !is_file(JISSHI_APP_FILE)) return;
    $expected = (string)($config['cron_token'] ?? ''); $provided = (string)($_SERVER['HTTP_X_JISSHI_CRON'] ?? '');
    if (strlen($expected) < 32 || !hash_equals($expected, $provided)) return;
    $pdo = null; $flag = JISSHI_STORAGE_DIR . '/maintenance.flag';
    try {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', (string)$config['db_host'], (int)($config['db_port'] ?? 3306), (string)$config['db_name']),
            (string)$config['db_user'], (string)$config['db_pass'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        if (jb_setting($pdo, $config, 'app_update_policy') !== 'auto') return;
        $cronMode = jb_setting($pdo, $config, 'cron_mode') ?: (string)($config['cron_mode'] ?? 'none');
        if ($cronMode === 'none') return;
        $start = jb_setting($pdo, $config, 'nightly_start') ?: '02:00';
        $end = jb_setting($pdo, $config, 'nightly_end') ?: '05:00';
        if (!preg_match('/^\d{2}:\d{2}$/', $start)) $start = '02:00';
        if (!preg_match('/^\d{2}:\d{2}$/', $end)) $end = '05:00';
        $now = date('H:i');
        $inWindow = $start === $end || ($start < $end ? ($now >= $start && $now < $end) : ($now >= $start || $now < $end));
        if (!$inWindow) return;
        $today = date('Y-m-d');
        if (jb_setting($pdo, $config, 'nightly_app_update_date') === $today) return;
        jb_setting($pdo, $config, 'nightly_app_update_date', $today);
        [$zipBody, $sha, $version, $assetName] = jb_latest_release_package();
        $installed = json_decode((string)@file_get_contents(JISSHI_STORAGE_DIR . '/installed-release.json'), true);
        $current = is_array($installed) ? (string)($installed['version'] ?? JISSHI_BOOTSTRAP_VERSION) : JISSHI_BOOTSTRAP_VERSION;
        if (!version_compare($version, $current, '>')) { jb_audit($pdo, $config, null, 'app_nightly_update_current', $current); return; }
        jb_ensure_dir(JISSHI_STORAGE_DIR);
        file_put_contents($flag, json_encode(['started_at'=>date('c'),'from'=>$current,'to'=>$version]) . "\n", LOCK_EX);
        try {
            // jb_install_package verifica SHA-256/manifest, crea backup file e rollback automatico in caso di errore.
            $manifest = jb_install_package($zipBody, $sha, 'GitHub Releases ' . $assetName . ' (automatico notturno)', $pdo, $config, null);
            jb_audit($pdo, $config, null, 'app_nightly_update_applied', $current . ' -> ' . $manifest['version']);
            jb_setting($pdo, $config, 'nightly_app_update_result', json_encode(['status'=>'applied','from'=>$current,'to'=>$manifest['version'],'at'=>date('Y-m-d H:i:s')]));
        } finally { @unlink($flag); }
    } catch (Throwable $e) {
        @unlink($flag);
        if ($pdo instanceof PDO && $config) {
            jb_audit($pdo, $config, null, 'app_nightly_update_error', $e->getMessage());
            try { jb_setting($pdo, $config, 'nightly_app_update_result', json_encode(['status'=>'error','error'=>mb_substr($e->getMessage(),0,500),'at'=>date('Y-m-d H:i:s')])); } catch (Throwable) {}
        }
    }
}

function jb_validate_relative_path(string $path): bool {
    if ($path === '' || str_contains($path, '\\') || str_contains($path, "\0")) return false;
    if ($path[0] === '/' || preg_match('/^[A-Za-z]:/', $path)) return false;
    foreach (explode('/', $path) as $part) if ($part === '' || $part === '.' || $part === '..') return false;
    if (str_starts_with($path, 'jisshi-storage/') || $path === 'jisshi-config.php' || str_starts_with($path, '.env')) return false;
    $allowed = in_array($path, ['index.php','jisshi-release.json','LICENSE','README.md','CHANGELOG.md'], true)
        || str_starts_with($path, 'app/') || str_starts_with($path, 'laravel/') || str_starts_with($path, 'public/') || str_starts_with($path, 'docs/');
    if (!$allowed) return false;
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($extension === 'php' && $path !== 'index.php' && !str_starts_with($path, 'app/') && !str_starts_with($path, 'laravel/')) return false;
    if (in_array($extension, ['phar','cgi','pl','py','sh','exe','dll','so'], true)) return false;
    if (basename($path) === '.htaccess' && !in_array($path, ['app/.htaccess','laravel/.htaccess','laravel/app/.htaccess','laravel/bootstrap/.htaccess','laravel/config/.htaccess','laravel/database/.htaccess','laravel/resources/.htaccess','laravel/routes/.htaccess','laravel/storage/.htaccess','laravel/vendor/.htaccess','laravel/tests/.htaccess','laravel/public/.htaccess'], true)) return false;
    return true;
}
function jb_extract_package(string $zipPath, string $staging): array {
    if (!class_exists('ZipArchive')) throw new RuntimeException('ZipArchive non è disponibile su questo hosting. Abilita l’estensione PHP zip oppure estrai lo ZIP dal file manager dell’hosting e carica le cartelle laravel/ e public/ accanto a index.php.');
    jb_ensure_dir($staging); $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) throw new RuntimeException('Pacchetto ZIP non leggibile.');
    if ($zip->numFiles === 0 || $zip->numFiles > JISSHI_MAX_PACKAGE_FILES) { $zip->close(); throw new RuntimeException('Pacchetto ZIP con numero di file non consentito.'); }
    $entries = []; $total = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i); $name = (string)($stat['name'] ?? ''); $isDir = str_ends_with($name, '/'); $relative = rtrim($name, '/');
        if (!$isDir && !jb_validate_relative_path($relative)) { $zip->close(); throw new RuntimeException('Pacchetto rifiutato: percorso non consentito “' . $name . '”.'); }
        if ($isDir && $relative !== '' && !preg_match('#^(app|laravel|public|docs)(/.*)?$#', $relative)) { $zip->close(); throw new RuntimeException('Pacchetto rifiutato: cartella non consentita “' . $name . '”.'); }
        $opsys = 0; $attributes = 0;
        if (method_exists($zip, 'getExternalAttributesIndex')) {
            $zip->getExternalAttributesIndex($i, $opsys, $attributes); $mode = ($attributes >> 16) & 0xFFFF;
            if (($mode & 0xF000) === 0xA000) { $zip->close(); throw new RuntimeException('Pacchetto rifiutato: contiene un collegamento simbolico.'); }
        }
        $size = (int)($stat['size'] ?? 0); $total += $size;
        if ($size > 33554432 || $total > JISSHI_MAX_EXTRACTED_BYTES) { $zip->close(); throw new RuntimeException('Pacchetto rifiutato: dimensione estratta oltre il limite di sicurezza.'); }
        if (!$isDir) $entries[] = $relative;
    }
    if (count($entries) !== count(array_unique($entries))) { $zip->close(); throw new RuntimeException('Pacchetto rifiutato: contiene file duplicati.'); }
    foreach (['index.php','laravel/public/index.php','laravel/vendor/autoload.php','laravel/composer.json','laravel/composer.lock','jisshi-release.json','public/assets/vendor/bootstrap/css/bootstrap.min.css','public/assets/vendor/bootstrap/js/bootstrap.bundle.min.js','public/assets/css/jisshi.css'] as $required) {
        if (!in_array($required, $entries, true)) { $zip->close(); throw new RuntimeException('Pacchetto Jisshi incompleto: manca ' . $required . '.'); }
    }
    if (!$zip->extractTo($staging)) { $zip->close(); throw new RuntimeException('Estrazione del pacchetto non riuscita. Controlla permessi e spazio disponibile.'); }
    $zip->close();
    $manifest = json_decode((string)file_get_contents($staging . '/jisshi-release.json'), true);
    if (!is_array($manifest) || ($manifest['app'] ?? '') !== 'jisshi' || !preg_match('/^\d+\.\d+\.\d+$/', (string)($manifest['version'] ?? '')) || empty($manifest['files']) || !is_array($manifest['files']))
        throw new RuntimeException('Manifest del pacchetto Jisshi non valido.');
    $manifestFiles = array_keys($manifest['files']); sort($manifestFiles);
    $expected = array_values(array_diff($entries, ['jisshi-release.json'])); sort($expected);
    if ($manifestFiles !== $expected) throw new RuntimeException('Manifest del pacchetto non corrisponde ai file contenuti nello ZIP.');
    foreach ($manifest['files'] as $relative => $hash) {
        if (!jb_validate_relative_path((string)$relative) || !preg_match('/^[a-f0-9]{64}$/', (string)$hash)) throw new RuntimeException('Manifest del pacchetto non valido.');
        $file = $staging . '/' . $relative;
        if (!is_file($file) || is_link($file) || !hash_equals((string)$hash, hash_file('sha256', $file))) throw new RuntimeException('Verifica integrità fallita per ' . $relative . '.');
    }
    return $manifest;
}

function jb_copy_file(string $from, string $to): void {
    jb_ensure_dir(dirname($to)); $tmp = $to . '.jisshi-tmp-' . bin2hex(random_bytes(4));
    if (!copy($from, $tmp)) throw new RuntimeException('Copia file non riuscita: ' . basename($to));
    @chmod($tmp, 0644);
    if (!rename($tmp, $to)) { @unlink($tmp); throw new RuntimeException('Sostituzione file non riuscita: ' . basename($to)); }
}
function jb_list_managed_files(): array {
    $files = [];
    foreach (['index.php','jisshi-release.json','LICENSE','README.md','CHANGELOG.md'] as $file) if (is_file(JISSHI_ROOT . '/' . $file)) $files[] = $file;
    foreach (['app','laravel','public','docs'] as $dir) {
        $base = JISSHI_ROOT . '/' . $dir; if (!is_dir($base)) continue;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) if ($item->isFile() && !$item->isLink()) $files[] = $dir . '/' . str_replace('\\', '/', substr($item->getPathname(), strlen($base) + 1));
    }
    sort($files); return array_values(array_unique($files));
}
function jb_remove_tree(string $dir): void {
    if (!is_dir($dir)) return;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { if ($item->isDir() && !$item->isLink()) @rmdir($item->getPathname()); else @unlink($item->getPathname()); }
    @rmdir($dir);
}
function jb_backup_current(string $backupDir): array {
    jb_remove_tree($backupDir); jb_ensure_dir($backupDir); $files = jb_list_managed_files();
    foreach ($files as $relative) jb_copy_file(JISSHI_ROOT . '/' . $relative, $backupDir . '/' . $relative);
    file_put_contents($backupDir . '/backup-manifest.json', json_encode(['created_at'=>date('c'),'files'=>$files], JSON_PRETTY_PRINT) . "\n", LOCK_EX);
    return $files;
}
function jb_apply_staging(string $staging, array $manifest, array $previousFiles): void {
    $newFiles = array_keys($manifest['files']); $newFiles[] = 'jisshi-release.json'; sort($newFiles);
    $ordered = array_values(array_filter($newFiles, fn($f) => $f !== 'index.php')); $ordered[] = 'index.php';
    foreach ($ordered as $relative) jb_copy_file($staging . '/' . $relative, JISSHI_ROOT . '/' . $relative);
    foreach (array_diff($previousFiles, $newFiles) as $obsolete) if (jb_validate_relative_path($obsolete) && $obsolete !== 'index.php') @unlink(JISSHI_ROOT . '/' . $obsolete);
    foreach ($manifest['files'] as $relative => $hash) {
        $file = JISSHI_ROOT . '/' . $relative;
        if (!is_file($file) || !hash_equals((string)$hash, hash_file('sha256', $file))) throw new RuntimeException('Verifica post-installazione fallita per ' . $relative . '.');
    }
    $tmp = jb_storage() . '/installed-release.json.tmp-' . bin2hex(random_bytes(4));
    file_put_contents($tmp, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n", LOCK_EX);
    rename($tmp, jb_storage() . '/installed-release.json');
}
function jb_rollback(string $backupDir): void {
    $backupManifest = json_decode((string)@file_get_contents($backupDir . '/backup-manifest.json'), true);
    $backupFiles = is_array($backupManifest['files'] ?? null) ? $backupManifest['files'] : [];
    foreach (array_diff(jb_list_managed_files(), $backupFiles) as $extra) if (jb_validate_relative_path($extra) && $extra !== 'index.php') @unlink(JISSHI_ROOT . '/' . $extra);
    $ordered = array_values(array_filter($backupFiles, fn($f) => $f !== 'index.php'));
    if (in_array('index.php', $backupFiles, true)) $ordered[] = 'index.php';
    foreach ($ordered as $relative) { $from = $backupDir . '/' . $relative; if (is_file($from)) jb_copy_file($from, JISSHI_ROOT . '/' . $relative); }
}
function jb_install_package(string $zipBody, string $expectedSha, string $source, ?PDO $pdo, ?array $config, ?int $identityId): array {
    if (!preg_match('/^[a-f0-9]{64}$/', $expectedSha)) throw new RuntimeException('SHA-256 atteso mancante o non valido.');
    if (strlen($zipBody) > JISSHI_MAX_PACKAGE_BYTES) throw new RuntimeException('Pacchetto oltre il limite di sicurezza di 64 MiB.');
    if (!hash_equals($expectedSha, hash('sha256', $zipBody))) throw new RuntimeException('Checksum SHA-256 non corrispondente: pacchetto rifiutato prima dell’estrazione.');
    $lock = jb_lock(); $work = jb_storage() . '/bootstrap'; $staging = $work . '/staging'; $backup = $work . '/backup-before-update'; $zipPath = $work . '/package.zip';
    try {
        jb_ensure_dir($work); jb_remove_tree($staging); jb_ensure_dir($staging);
        file_put_contents($zipPath, $zipBody, LOCK_EX);
        jb_write_state(['phase'=>'downloaded','source'=>$source,'sha256'=>$expectedSha]);
        $manifest = jb_extract_package($zipPath, $staging);
        jb_write_state(['phase'=>'staged','source'=>$source,'version'=>$manifest['version'],'sha256'=>$expectedSha]);
        $previousFiles = jb_backup_current($backup);
        jb_write_state(['phase'=>'applying','source'=>$source,'version'=>$manifest['version'],'sha256'=>$expectedSha]);
        try { jb_apply_staging($staging, $manifest, $previousFiles); }
        catch (Throwable $applyError) {
            try { jb_rollback($backup); jb_write_state(['phase'=>'rolled_back','version'=>$manifest['version'],'error'=>$applyError->getMessage()]); }
            catch (Throwable $rollbackError) {
                jb_write_state(['phase'=>'rollback_failed','version'=>$manifest['version'],'error'=>$applyError->getMessage(),'rollback_error'=>$rollbackError->getMessage()]);
                throw new RuntimeException('Aggiornamento e rollback automatico non riusciti. Conserva jisshi-storage/bootstrap/backup-before-update e ripristina i file da lì o dal backup completo.');
            }
            throw new RuntimeException('Aggiornamento non riuscito; rollback automatico completato. Dettaglio: ' . $applyError->getMessage());
        }
        jb_write_state(['phase'=>'complete','source'=>$source,'version'=>$manifest['version'],'sha256'=>$expectedSha]);
        @unlink($zipPath);
        jb_audit($pdo, $config, $identityId, 'bootstrap_package_installed', 'Versione ' . $manifest['version'] . ' da ' . $source . '; SHA-256 verificato.');
        return $manifest;
    } catch (Throwable $e) {
        $state = jb_read_state();
        if (!in_array((string)($state['phase'] ?? ''), ['rolled_back','rollback_failed'], true)) jb_write_state(['phase'=>'failed','source'=>$source,'error'=>$e->getMessage()]);
        jb_audit($pdo, $config, $identityId, 'bootstrap_package_failed', $e->getMessage());
        throw $e;
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}
function jb_resume_or_rollback(string $mode, ?PDO $pdo, ?array $config, ?int $identityId): array {
    $lock = jb_lock(); $work = jb_storage() . '/bootstrap'; $staging = $work . '/staging'; $backup = $work . '/backup-before-update';
    try {
        if ($mode === 'rollback') {
            if (!is_dir($backup)) throw new RuntimeException('Backup file precedente non trovato.');
            jb_rollback($backup); jb_write_state(['phase'=>'rolled_back']);
            jb_audit($pdo, $config, $identityId, 'bootstrap_rollback', 'Rollback manuale dal bootstrap.');
            return ['version'=>'precedente'];
        }
        $manifest = json_decode((string)@file_get_contents($staging . '/jisshi-release.json'), true);
        if (!is_array($manifest) || empty($manifest['files'])) throw new RuntimeException('Staging aggiornamento non trovato o non valido.');
        $backupManifest = json_decode((string)@file_get_contents($backup . '/backup-manifest.json'), true);
        $previousFiles = is_array($backupManifest['files'] ?? null) ? $backupManifest['files'] : jb_list_managed_files();
        jb_write_state(['phase'=>'applying','version'=>$manifest['version'],'resumed'=>true]);
        jb_apply_staging($staging, $manifest, $previousFiles);
        jb_write_state(['phase'=>'complete','version'=>$manifest['version'],'resumed'=>true]);
        jb_audit($pdo, $config, $identityId, 'bootstrap_package_installed', 'Aggiornamento ripreso e completato: versione ' . $manifest['version'] . '.');
        return $manifest;
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}
function jb_installer_page(): void {
    $hasConfig = is_file(JISSHI_CONFIG_FILE); $hasApp = is_file(JISSHI_APP_FILE); $state = jb_read_state();
    $checks = [['PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.4.0', '>=')],['PDO MySQL', extension_loaded('pdo_mysql')],
        ['ZipArchive', class_exists('ZipArchive')],['Download HTTPS', function_exists('curl_init') || (bool)ini_get('allow_url_fopen')],
        ['Cartella scrivibile', is_writable(JISSHI_ROOT)],['Cron', true]];
    $checkHtml = '';
    foreach ($checks as [$name, $ok]) {
        $badge = $name === 'Cron' ? '<span class="badge warn">Facoltativo</span>' : ($ok ? '<span class="badge">Pronto</span>' : '<span class="badge bad">Da verificare</span>');
        $checkHtml .= '<div class="check"><div><strong>' . jb_h($name) . '</strong><small>' . ($name === 'Cron' ? 'Non indispensabile' : 'Requisito di installazione') . '</small></div>' . $badge . '</div>';
    }
    $title = $hasConfig && !$hasApp ? 'Aggiorna il pacchetto Jisshi.' : 'Installa Jisshi.';
    $lead = $hasConfig && !$hasApp
        ? 'È presente una configurazione precedente. Il bootstrap scaricherà il pacchetto applicativo separato preservando configurazione, storage e database.'
        : 'Questo piccolo file non contiene tutta l’applicazione: scarica da GitHub Releases il pacchetto Jisshi verificato, lo estrae e poi avvia l’installer della piattaforma vuota con superadmin.';
    $body = '<div class="eyebrow">Configurazione</div><h1>' . jb_h($title) . '</h1><p class="lead">' . jb_h($lead) . '</p>'
        . '<ol class="steps" aria-label="Avanzamento installazione"><li class="done">1 · Requisiti</li><li class="current" aria-current="step">2 · Pacchetto</li><li>3 · Superadmin</li></ol>'
        . '<section class="card"><h2>Verifica hosting</h2><p class="muted">Controlli disponibili prima del download e dell’estrazione.</p><div class="checks">' . $checkHtml . '</div>'
        . '<p class="muted">Repository ufficiale: <code>github.com/' . JISSHI_GITHUB_REPO . '</code>. Il pacchetto viene accettato solo con SHA-256 e manifest validi.</p>'
        . '<form method="post"><input type="hidden" name="_csrf" value="' . jb_h(jb_csrf()) . '"><input type="hidden" name="action" value="bootstrap_install">'
        . '<div class="actions"><button type="submit">Scarica e installa da GitHub</button></div></form></section>'
        . '<section class="card"><h2>Fallback manuale</h2><p class="muted">Se l’hosting blocca il download HTTPS in uscita, scarica lo ZIP e il file <code>.sha256</code> dalla release ufficiale, poi caricali qui.</p>'
        . '<form method="post" enctype="multipart/form-data"><input type="hidden" name="_csrf" value="' . jb_h(jb_csrf()) . '"><input type="hidden" name="action" value="bootstrap_upload_install">'
        . '<label>ZIP release ufficiale<input type="file" name="package" accept=".zip,application/zip" required></label>'
        . '<label>SHA-256 atteso<input name="sha256" pattern="[A-Fa-f0-9]{64}" required autocomplete="off" placeholder="64 caratteri esadecimali"></label>'
        . '<div class="actions"><button class="secondary" type="submit">Verifica e installa ZIP</button></div></form>'
        . '<p class="muted">Se ZipArchive non è disponibile, estrai lo ZIP dal file manager dell’hosting e carica <code>laravel/</code> e <code>public/</code> accanto a <code>index.php</code>, senza cancellare <code>jisshi-config.php</code> o <code>jisshi-storage/</code>.</p></section>';
    if (in_array((string)($state['phase'] ?? ''), ['applying','staged'], true)) {
        $body .= '<section class="card"><h2>Aggiornamento interrotto</h2><p>È presente uno staging verificato. Puoi riprenderlo oppure tornare ai file precedenti.</p><div class="actions">'
            . '<form method="post"><input type="hidden" name="_csrf" value="' . jb_h(jb_csrf()) . '"><input type="hidden" name="action" value="bootstrap_resume"><button type="submit">Riprendi aggiornamento</button></form>'
            . '<form method="post"><input type="hidden" name="_csrf" value="' . jb_h(jb_csrf()) . '"><input type="hidden" name="action" value="bootstrap_rollback"><button class="danger" type="submit">Rollback file</button></form></div></section>';
    }
    jb_page('Installa Jisshi', $body);
}
function jb_success_page(array $manifest): void {
    $hasConfig = is_file(JISSHI_CONFIG_FILE);
    jb_page('Pacchetto installato', '<div class="eyebrow">Bootstrap</div><h1>Pacchetto Jisshi ' . jb_h($manifest['version']) . ' installato.</h1>'
        . '<div class="alert success">Checksum, manifest e file applicativi verificati. Configurazione, storage e database sono stati preservati.</div>'
        . '<p class="lead">' . ($hasConfig ? 'Accedi come superadmin: le migrazioni compatibili verranno applicate automaticamente.'
            : 'Ora crea la piattaforma vuota e il primo superadmin. Nessuna scuola e nessuna demo verranno create automaticamente.') . '</p>'
        . '<div class="actions"><a class="button" href="index.php' . ($hasConfig ? '?page=platform' : '') . '">' . ($hasConfig ? 'Vai alla piattaforma' : 'Continua installazione') . '</a></div>');
}
function jb_uploaded_package(): array {
    $file = $_FILES['package'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name']))
        throw new RuntimeException('Caricamento ZIP non riuscito. Controlla dimensione massima upload dell’hosting e riprova.');
    if ((int)($file['size'] ?? 0) > JISSHI_MAX_PACKAGE_BYTES) throw new RuntimeException('ZIP oltre il limite di sicurezza di 64 MiB.');
    $body = file_get_contents((string)$file['tmp_name']);
    if ($body === false) throw new RuntimeException('ZIP caricato non leggibile.');
    return [$body, strtolower(trim((string)($_POST['sha256'] ?? '')))];
}

$jbAction = (string)($_POST['action'] ?? '');
$jbBootstrapActions = ['bootstrap_install','bootstrap_upload_install','bootstrap_update','bootstrap_upload_update','bootstrap_resume','bootstrap_rollback'];
$jbNeedsBootstrap = !is_file(JISSHI_APP_FILE) || in_array($jbAction, $jbBootstrapActions, true) || (($_GET['bootstrap'] ?? '') === '1');
if ($jbNeedsBootstrap) {
    jb_session(); $jbHasConfig = is_file(JISSHI_CONFIG_FILE); $jbPdo = null; $jbConfig = null; $jbIdentityId = null;
    if ($jbHasConfig && $jbAction === 'bootstrap_legacy_login' && !is_file(JISSHI_APP_FILE)) jb_handle_legacy_login();
    if ($jbHasConfig) [$jbPdo, $jbConfig, $jbIdentityId] = jb_require_superadmin();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && in_array($jbAction, $jbBootstrapActions, true)) {
        jb_require_csrf();
        try {
            if ($jbAction === 'bootstrap_install' || $jbAction === 'bootstrap_update') {
                [$zipBody, $sha, $version, $assetName] = jb_latest_release_package();
                $manifest = jb_install_package($zipBody, $sha, 'GitHub Releases ' . $assetName, $jbPdo, $jbConfig, $jbIdentityId);
            } elseif ($jbAction === 'bootstrap_upload_install' || $jbAction === 'bootstrap_upload_update') {
                [$zipBody, $sha] = jb_uploaded_package();
                $manifest = jb_install_package($zipBody, $sha, 'ZIP manuale verificato', $jbPdo, $jbConfig, $jbIdentityId);
            } elseif ($jbAction === 'bootstrap_resume') $manifest = jb_resume_or_rollback('resume', $jbPdo, $jbConfig, $jbIdentityId);
            else $manifest = jb_resume_or_rollback('rollback', $jbPdo, $jbConfig, $jbIdentityId);
            jb_success_page($manifest);
        } catch (Throwable $e) { jb_error_page($e->getMessage()); }
        exit;
    }
    if (!is_file(JISSHI_APP_FILE) || (($_GET['bootstrap'] ?? '') === '1')) { jb_installer_page(); exit; }
}
jb_nightly_auto_update();
require JISSHI_APP_FILE; // Front controller Laravel 13
