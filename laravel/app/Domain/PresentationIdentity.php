<?php
declare(strict_types=1);
/* Modulo dominio Jisshi eseguito dal runtime Laravel. */
function icon(string $name): string {
    $allowed = ['house','building','people','journal-text','gear','download','upload','shield-check','arrow-repeat','check-circle','exclamation-triangle','box-arrow-right'];
    if (!in_array($name, $allowed, true)) $name = 'house';
    return '<svg class="jisshi-icon" aria-hidden="true" focusable="false"><use href="public/assets/vendor/bootstrap-icons/bootstrap-icons.svg?v='.JISSHI_VERSION.'#bi-'.$name.'"></use></svg>';
}

function layout(string $title, string $body, ?array $user = null, ?array $memberships = null, ?array $context = null, bool $platform = false, bool $superadmin = false, array $platformTenants = []): void {
    $shell = '';
    $bodyClass = $user ? 'app-page' : 'public-page';
    if ($user) {
        $page = (string)($_GET['page'] ?? ($platform ? 'platform' : 'dashboard'));
        $links = $platform
            ? [
                'platform' => ['Panoramica', 'house', '?page=platform'],
                'platform-schools' => ['Scuole', 'building', '?page=platform&view=schools'],
                'platform-users' => ['Utenti', 'people', '?page=platform&view=users'],
                'platform-references' => ['Riferimenti', 'journal-text', '?page=platform&view=references'],
                'platform-integrations' => ['Integrazioni', 'shield-check', '?page=platform&view=integrations'],
                'platform-demo' => ['Demo', 'people', '?page=platform&view=demo'],
                'platform-system' => ['Sistema', 'gear', '?page=platform&view=system'],
            ]
            : [
                'dashboard' => ['Oggi', 'house', '?page=dashboard'],
                'search' => ['Cerca', 'search', '?page=search'],
                'lessons' => ['Registro', 'journal-text', '?page=lessons'],
                'classes' => ['Classi e plessi', 'building', '?page=classes'],
                'people' => ['Anagrafiche', 'people', '?page=people'],
                'grades' => ['Valutazioni', 'check-circle', '?page=grades'],
                'communications' => ['Avvisi', 'journal-text', '?page=communications'],
                'colloqui' => ['Colloqui', 'people', '?page=colloqui'],
                'modules' => ['Gestioni', 'journal-text', '?page=modules'],
                'security' => ['Sicurezza', 'shield-check', '?page=security'],
                'admin' => ['Gestione', 'gear', '?page=admin'],
            ];
        if (!$platform) {
            // Navigazione coerente con il ruolo nel contesto selezionato.
            $role = (string)($context['role'] ?? '');
            $hiddenByRole = [
                'parent' => ['classes', 'people', 'admin'],
                'student' => ['classes', 'people', 'admin'],
                'teacher' => ['admin'],
            ];
            if(empty($context['superadmin_context'])) foreach ($hiddenByRole[$role] ?? [] as $hiddenKey) unset($links[$hiddenKey]);
        }
        $navLinks = '';
        foreach ($links as $key => [$label, $icon, $href]) {
            $platformView=(string)($_GET['view']??'overview'); $active = ($platform && (($key==='platform'&&$platformView==='overview') || $key==='platform-'.$platformView)) || (!$platform && $page === $key);
            $navLinks .= '<a'.($active ? ' class="active" aria-current="page"' : '').' href="'.h($href).'">'.icon($icon).'<span>'.h($label).'</span></a>';
        }
        $options = '';
        $membershipTenantIds = [];
        if ($superadmin) {
            $options .= '<optgroup label="Piattaforma"><option value="platform"'.($platform && empty($_SESSION['platform_tenant_id']) ? ' selected' : '').'>Piattaforma · Superadmin</option></optgroup>';
            $real=''; $demo='';
            foreach ($platformTenants as $t) {
                $disabled = ($t['status'] ?? 'active') !== 'active';
                $selected = $platform && (int)($_SESSION['platform_tenant_id'] ?? 0) === (int)$t['id'] ? ' selected' : '';
                $label = $t['name'].' · '.((int)($t['is_demo'] ?? 0) ? 'Demo' : 'Scuola').' · '.tenant_status_label((string)$t['status']);
                $opt = '<option value="tenant:'.(int)$t['id'].'"'.$selected.($disabled ? ' disabled' : '').'>'.h($label).' · Gestione piattaforma</option>';
                foreach(['admin','secretary','teacher','parent','student'] as $ctxRole){$ctxSelected=!$platform&&!empty($context['superadmin_context'])&&(int)$context['tenant_id']===(int)$t['id']&&($context['role']??'')===$ctxRole?' selected':'';$opt.='<option value="superadmin:'.(int)$t['id'].':'.$ctxRole.'"'.$ctxSelected.($disabled?' disabled':'').'>'.h($t['name'].' · '.role_label($ctxRole).' · Superadmin').'</option>';}
                if ((int)($t['is_demo'] ?? 0)) $demo .= $opt; else $real .= $opt;
            }
            if ($real !== '') $options .= '<optgroup label="Scuole">'.$real.'</optgroup>';
            if ($demo !== '') $options .= '<optgroup label="Demo">'.$demo.'</optgroup>';
        }
        $membershipOptions='';
        foreach ($memberships ?? [] as $m) {
            if (($m['tenant_status'] ?? 'active') !== 'active' || (($m['status'] ?? 'active') !== 'active')) continue;
            $selected = !$platform && $context && (int)$context['id'] === (int)$m['id'] ? ' selected' : '';
            $membershipOptions .= '<option value="membership:'.(int)$m['id'].'"'.$selected.'>'.h($m['tenant_name'].' · '.role_label($m['role']).(((int)($m['tenant_is_demo'] ?? 0)) ? ' · Demo' : '')).'</option>';
        }
        if ($membershipOptions !== '') $options .= $superadmin ? '<optgroup label="I miei ruoli nelle scuole">'.$membershipOptions.'</optgroup>' : $membershipOptions;
        $platformTenant=null; foreach($platformTenants as $t) if((int)$t['id']===(int)($_SESSION['platform_tenant_id']??0)) $platformTenant=$t; $contextName = $platform ? ($platformTenant['name'] ?? 'Piattaforma Jisshi') : ($context['tenant_name'] ?? 'Scuola');
        $contextRole = $platform ? ($platformTenant ? 'Superadmin · gestione piattaforma' : 'Gestione scuole e sistema') : (!empty($context['superadmin_context']) ? 'Superadmin · '.role_label($context['role'] ?? '') : role_label($context['role'] ?? '')) . (!empty($context['campus_name']) ? ' · ' . $context['campus_name'] : ' · Tutta la scuola') . (!empty($context['academic_year_label']) ? ' · ' . $context['academic_year_label'] : '');
        $contextInitial = mb_strtoupper(mb_substr(trim((string)$contextName), 0, 1) ?: 'J');
        $sectionLabel = $platform ? 'Piattaforma' : 'Scuola';
        $logout = '<form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="logout"><button class="btn ghost" type="submit">'.icon('box-arrow-right').'<span>Esci</span></button></form>';
        $contextBanner='';
        if(!empty($_SESSION['impersonation']) && is_array($_SESSION['impersonation'])){$imp=$_SESSION['impersonation'];$contextBanner='<div class="context-banner impersonation-banner" role="alert"><div><strong>Stai impersonando '.h($imp['target_name']??$user['name']).'</strong><span>'.h(($context['tenant_name']??'').' · '.role_label((string)($imp['role']??'')).' · scade alle '.date('H:i',(int)($imp['expires_at']??time())).' · Motivo: '.($imp['reason']??'')).'</span></div><form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="stop_impersonation"><button class="btn primary" type="submit">Termina impersonificazione</button></form></div>';}
        elseif(!empty($context['superadmin_context'])){$contextBanner='<div class="context-banner" role="status"><div><strong>Contesto superadmin</strong><span>'.h(($context['tenant_name']??'').' · '.role_label((string)($context['role']??'')).' · Tutta la scuola'.(!empty($context['academic_year_label'])?' · '.$context['academic_year_label']:'').' · azioni auditate').'</span></div><form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="switch_context"><input type="hidden" name="context" value="platform"><button class="btn secondary" type="submit">Torna alla piattaforma</button></form></div>';}
        $shell = '<div class="app-shell">'
            . '<aside class="sidebar"><a class="brand" href="'.($platform ? '?page=platform' : '?page=dashboard').'"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></a>'
            . '<div class="sidebar-section">'.h($sectionLabel).'</div>'
            . '<nav class="main-nav" aria-label="Navigazione principale">'.$navLinks.'</nav>'
            . '<div class="sidebar-account"><strong>'.h($user['name']).'</strong><span>'.h($contextRole).'</span>'.$logout.'</div></aside>'
            . '<div class="app-main"><header class="topbar-app">'
            . '<div class="mobile-brand"><a class="brand" href="'.($platform ? '?page=platform' : '?page=dashboard').'"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></a></div>'
            . '<div class="context-summary"><span class="context-avatar" aria-hidden="true">'.h($contextInitial).'</span><div><strong>'.h($contextName).'</strong><span>'.h($contextRole).'</span></div></div>'
            . '<form method="post" class="context-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="switch_context"><label class="sr-only" for="context-select">Scuola e ruolo</label><select id="context-select" name="context" data-autosubmit aria-label="Scuola e ruolo">'.$options.'</select></form>'
            . '<div class="mobile-logout">'.$logout.'</div></header>'
            . '<main class="content" id="contenuto" tabindex="-1">'.$contextBanner.$body.'</main></div>'
            . '<nav class="mobile-nav" aria-label="Navigazione mobile">'.$navLinks.'</nav></div>';
    }
    echo view('layouts.app', [
        'title' => $title,
        'body' => $body,
        'shell' => $shell,
        'user' => $user,
        'bodyClass' => $bodyClass,
        'version' => JISSHI_VERSION,
    ])->render();
}

function jisshi_csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = token(24);
    return $_SESSION['csrf'];
}
function jisshi_csrf_field(): string { return '<input type="hidden" name="_csrf" value="'.h(jisshi_csrf_token()).'">'; }
function require_csrf(): void {
    if (!hash_equals(jisshi_csrf_token(), (string)($_POST['_csrf'] ?? ''))) {
        http_response_code(419); exit('Sessione scaduta. Torna indietro e riprova.');
    }
}
function flash(string $message, string $type = 'success'): void { $_SESSION['flash'] = [$type, $message]; }
function flash_html(): string {
    if (empty($_SESSION['flash'])) return '';
    [$type,$message] = $_SESSION['flash']; unset($_SESSION['flash']);
    return '<div class="alert '.h($type).'" role="'.($type === 'error' ? 'alert' : 'status').'">'.h($message).'</div>';
}
function role_label(string $role): string {
    return ['superadmin'=>'Superadmin','admin'=>'Amministratore scuola','secretary'=>'Segreteria','teacher'=>'Docente','parent'=>'Genitore/tutore','student'=>'Studente'][$role] ?? $role;
}

function installer_page(string $error = ''): void {
    $checks = [
        ['PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.4.0', '>='), 'PHP 8.4+'],
        ['PDO MySQL', extension_loaded('pdo_mysql'), 'Database'],
        ['OpenSSL', extension_loaded('openssl'), 'Sicurezza'],
        ['Cartella scrivibile', is_writable(JISSHI_ROOT), 'Configurazione'],
        ['HTTPS', is_https(), 'Consigliato'],
        ['Cron', false, 'Facoltativo'],
    ];
    $checkHtml = '';
    foreach ($checks as [$name,$ok,$desc]) {
        $badge = $ok ? '<span class="badge">OK</span>' : (in_array($name,['Cron','HTTPS'],true) ? '<span class="badge warn">Facoltativo</span>' : '<span class="badge bad">Manca</span>');
        $checkHtml .= '<div class="check"><div><strong>'.h($name).'</strong><br><span>'.h($desc).'</span></div>'.$badge.'</div>';
    }
    $body = '<div class="install-shell">'
        . '<aside class="install-aside"><div class="brand"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></div>'
        . '<div class="aside-copy"><div class="eyebrow">Installazione guidata</div><h2>La piattaforma, pronta senza complessità.</h2>'
        . '<p>Requisiti, database e account superadmin in un percorso breve e verificabile. Nessuna scuola viene creata durante l’installazione.</p></div>'
        . '<ul class="aside-points"><li>'.icon('shield-check').'<span>Pacchetto verificato con checksum e manifest</span></li>'
        . '<li>'.icon('building').'<span>Hosting condiviso PHP/MySQL</span></li>'
        . '<li>'.icon('arrow-repeat').'<span>Manutenzione anche senza cron</span></li></ul></aside>'
        . '<section class="install-main"><div class="install-panel">'
        . '<div class="install-top"><span class="pill">Versione '.JISSHI_VERSION.'</span><span class="muted">Piattaforma inizialmente vuota</span></div>'
        . '<div class="eyebrow">Configurazione</div><h1>Configura la piattaforma</h1>'
        . '<p class="lead">Inserisci i dati del database e crea l’account che gestirà scuole, demo e aggiornamenti.</p>'
        . '<ol class="progress-steps" aria-label="Avanzamento installazione"><li class="is-complete">1 · Requisiti</li><li class="is-current" aria-current="step">2 · Database</li><li>3 · Superadmin</li></ol>'
        . ($error ? '<div class="alert error" role="alert">'.h($error).'</div>' : '')
        . '<section class="card"><div class="form-section"><h2>Requisiti hosting</h2><p>Controlli disponibili prima della creazione della piattaforma.</p><div class="checks">'.$checkHtml.'</div></div>'
        . '<form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="install">'
        . '<div class="form-section"><h2>Database</h2><p>Usa i dati MySQL forniti dall’hosting. Le credenziali non vengono mostrate di nuovo.</p><div class="form">'
        . '<label>Host MySQL<input name="db_host" value="localhost" required autocomplete="off"></label>'
        . '<label>Porta MySQL<input name="db_port" type="number" value="3306" required inputmode="numeric"></label>'
        . '<label>Nome database<input name="db_name" required autocomplete="off"></label>'
        . '<label>Utente database<input name="db_user" required autocomplete="off"></label>'
        . '<label>Password database<input name="db_pass" type="password" autocomplete="new-password"></label>'
        . '<label>Prefisso tabelle<input name="db_prefix" value="jisshi_" pattern="[A-Za-z0-9_]+" required autocomplete="off"></label>'
        . '<label class="full">Manutenzione<select name="cron_mode"><option value="none">Senza cron — automatica</option><option value="cronjob">cron-job.org ogni 5 minuti</option><option value="hosting">Cron dell’hosting</option></select><span class="field-help">La piattaforma resta utilizzabile anche senza cron configurato sul server.</span></label>'
        . '</div></div>'
        . '<div class="form-section"><h2>Superadmin</h2><p>Questo account gestisce scuole, utenti, demo, backup e aggiornamenti. L’accesso alle funzioni di una scuola richiede selezione esplicita di scuola e ruolo ed è auditato.</p><div class="form">'
        . '<label>Nome superadmin<input name="superadmin_name" required autocomplete="name"></label>'
        . '<label>Email superadmin<input name="superadmin_email" type="email" required autocomplete="email"></label>'
        . '<label class="full">Password superadmin<input name="superadmin_password" type="password" minlength="12" required autocomplete="new-password"><span class="field-help">Almeno 12 caratteri, con maiuscola, minuscola, numero e simbolo.</span></label>'
        . '</div><div class="alert info">Nessuna scuola e nessuna demo verranno create ora.</div></div>'
        . '<div class="actions"><span class="muted">Al termine l’installatore verrà bloccato.</span><button class="btn primary" type="submit">Crea piattaforma vuota</button></div></form></section>'
        . '</div></section></div>';
    layout('Installazione', $body);
}

function handle_install(): void {
    require_csrf();
    try {
        if (is_file(CONFIG_FILE)) throw new \App\Exceptions\JisshiValidationException('Jisshi risulta già installato.');
        $dbHost = clean_text($_POST['db_host'] ?? 'localhost', 190, 'Host MySQL');
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $dbHost)) throw new \App\Exceptions\JisshiValidationException('Host MySQL non valido.');
        $dbPort = filter_var($_POST['db_port'] ?? 3306, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>65535]]);
        if ($dbPort === false) throw new \App\Exceptions\JisshiValidationException('Porta MySQL non valida.');
        $dbName = clean_text($_POST['db_name'] ?? '', 64, 'Nome database');
        $dbUser = clean_text($_POST['db_user'] ?? '', 64, 'Utente database');
        $prefix = (string)($_POST['db_prefix'] ?? 'jisshi_');
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,19}$/', $prefix)) throw new \App\Exceptions\JisshiValidationException('Prefisso tabelle non valido.');
        $cronMode = (string)($_POST['cron_mode'] ?? 'none');
        if (!in_array($cronMode, ['none','cronjob','hosting'], true)) throw new \App\Exceptions\JisshiValidationException('Modalità manutenzione non valida.');
        $superadminName = clean_text($_POST['superadmin_name'] ?? '', 190, 'Nome superadmin');
        $superadminEmail = valid_email((string)($_POST['superadmin_email'] ?? ''));
        $superadminPassword = (string)($_POST['superadmin_password'] ?? '');
        validate_password($superadminPassword);
        $config = [
            'db_host' => $dbHost, 'db_port' => $dbPort, 'db_name' => $dbName, 'db_user' => $dbUser,
            'db_pass' => (string)($_POST['db_pass'] ?? ''), 'db_prefix' => $prefix,
            'app_key' => token(32), 'cron_token' => token(32), 'cron_mode' => $cronMode,
            'installed_at' => jisshi_now(), 'version' => JISSHI_VERSION,
        ];
        if (!extension_loaded('pdo_mysql')) throw new \App\Exceptions\JisshiValidationException('Estensione PDO MySQL non disponibile.');
        if (!is_writable(JISSHI_ROOT)) throw new \App\Exceptions\JisshiValidationException('La cartella non è scrivibile dal server web.');
        $pdo = db($config);
        create_schema($pdo, $config);
        $existingTenants=(int)$pdo->query('SELECT COUNT(*) FROM '.table($config,'tenants'))->fetchColumn();
        $existingIdentities=(int)$pdo->query('SELECT COUNT(*) FROM '.table($config,'identities'))->fetchColumn();
        if ($existingTenants > 0 || $existingIdentities > 0) {
            throw new \App\Exceptions\JisshiValidationException('Il database contiene già dati Jisshi. Usa un database vuoto o un prefisso tabelle diverso.');
        }
        $superadminId = create_identity($pdo, $config, $superadminEmail, $superadminPassword, $superadminName);
        $stmt=$pdo->prepare('INSERT INTO '.table($config,'platform_roles').' (identity_id,role,created_at) VALUES (?,?,?)');
        $stmt->execute([$superadminId,'superadmin',jisshi_now()]);
        setting($pdo, $config, 'cron_mode', $cronMode);
        setting($pdo, $config, 'last_maintenance', jisshi_now());
        setting($pdo, $config, 'demo_enabled', '0');
        setting($pdo, $config, 'platform_created_at', jisshi_now());
        $storage = JISSHI_ROOT . '/jisshi-storage';
        if (!is_dir($storage) && !mkdir($storage, 0750, true) && !is_dir($storage)) throw new RuntimeException('storage');
        @chmod($storage, 0750);
        file_put_contents($storage . '/.htaccess', "Require all denied\nDeny from all\n");
        file_put_contents($storage . '/web.config', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n");
        file_put_contents($storage . '/index.html', '');
        $written = file_put_contents(CONFIG_FILE, "<?php\nreturn " . var_export($config, true) . ";\n", LOCK_EX);
        if ($written === false) throw new RuntimeException('config');
        @chmod(CONFIG_FILE, 0640);
        audit($pdo, $config, null, $superadminId, 'installed', 'Piattaforma vuota Jisshi ' . JISSHI_VERSION);
        session_regenerate_id(true); rotate_csrf();
        $_SESSION['identity_id'] = $superadminId;
        $_SESSION['context_mode'] = 'platform';
        unset($_SESSION['membership_id']);
        $_SESSION['authenticated_at'] = time(); $_SESSION['last_activity'] = time();
        flash('Piattaforma creata. Ora puoi aggiungere la prima scuola o installare la demo.');
        jisshi_redirect('?page=platform');
    } catch (\App\Exceptions\JisshiValidationException $e) {
        installer_page($e->getMessage()); exit;
    } catch (Throwable $e) {
        error_log('Jisshi install failed: ' . get_class($e));
        installer_page('Installazione non riuscita. Verifica dati MySQL e permessi della cartella, poi riprova.'); exit;
    }
}

function current_user(PDO $pdo, array $config): ?array {
    if (empty($_SESSION['identity_id'])) return null;
    if(!empty($_SESSION['session_record_id'])){
        $sess=fetch_one($pdo,'SELECT revoked_at,last_seen_at FROM '.table($config,'identity_sessions').' WHERE id=? AND identity_id=?',[(int)$_SESSION['session_record_id'],(int)$_SESSION['identity_id']]);
        if(!$sess||!empty($sess['revoked_at'])){unset($_SESSION['identity_id'],$_SESSION['session_record_id']);return null;}
        if(strtotime((string)$sess['last_seen_at'])<time()-300)execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET last_seen_at=? WHERE id=?',[jisshi_now(),(int)$_SESSION['session_record_id']]);
    }
    $stmt = $pdo->prepare('SELECT id,email,name,status FROM ' . table($config, 'identities') . ' WHERE id=?');
    $stmt->execute([(int)$_SESSION['identity_id']]);
    $row=$stmt->fetch() ?: null; if($row && ($row['status']??'active')!=='active'){unset($_SESSION['identity_id'],$_SESSION['session_record_id'],$_SESSION['impersonation'],$_SESSION['superadmin_context']);return null;} return $row;
}

function memberships(PDO $pdo, array $config, int $identityId): array {
    $stmt = $pdo->prepare('SELECT m.*, t.name AS tenant_name, t.code AS tenant_code, t.type AS tenant_type, t.status AS tenant_status, t.is_demo AS tenant_is_demo, cp.name AS campus_name, (SELECT y.label FROM ' . table($config, 'academic_years') . ' y WHERE y.tenant_id=m.tenant_id ORDER BY y.starts_on DESC LIMIT 1) AS academic_year_label FROM ' . table($config, 'memberships') . ' m JOIN ' . table($config, 'tenants') . ' t ON t.id=m.tenant_id LEFT JOIN ' . table($config, 'campuses') . ' cp ON cp.id=m.campus_id AND cp.tenant_id=m.tenant_id WHERE m.identity_id=? ORDER BY t.name, m.role');
    $stmt->execute([$identityId]);
    return $stmt->fetchAll();
}

function current_context(array $memberships): ?array {
    $today=date('Y-m-d'); $active=array_values(array_filter($memberships,fn($m)=>(($m['tenant_status'] ?? 'active')==='active') && (($m['status'] ?? 'active')==='active') && (empty($m['valid_from']) || $m['valid_from']<=$today) && (empty($m['valid_to']) || $m['valid_to']>=$today)));
    if (!$active) return null;
    $selected = (int)($_SESSION['membership_id'] ?? 0);
    foreach ($active as $m) if ((int)$m['id'] === $selected) return $m;
    $_SESSION['membership_id'] = (int)$active[0]['id'];
    return $active[0];
}
function platform_tenants(PDO $pdo, array $config): array { return fetch_all($pdo,'SELECT id,name,code,type,status,is_demo FROM '.table($config,'tenants').' ORDER BY is_demo ASC,name ASC'); }
function switch_context_value(PDO $pdo, array $config, array $user, bool $superadmin): bool {
    if(!empty($_SESSION['impersonation'])) return false;
    $value=(string)($_POST['context'] ?? $_POST['membership_id'] ?? '');
    if ($value==='platform' || $value==='0') { if(!$superadmin) return false; $_SESSION['context_mode']='platform'; unset($_SESSION['membership_id'],$_SESSION['platform_tenant_id'],$_SESSION['superadmin_context']); audit($pdo,$config,null,(int)$user['id'],'superadmin_context_selected','platform'); return true; }
    if (str_starts_with($value,'superadmin:')) {
        if(!$superadmin) return false; $parts=explode(':',$value); $tenantId=(int)($parts[1]??0); $role=(string)($parts[2]??'admin');
        if(!in_array($role,['admin','secretary','teacher','parent','student'],true)) return false;
        $tenant=fetch_one($pdo,'SELECT id,status FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]);
        if(!$tenant || $tenant['status']!=='active') return false;
        $_SESSION['context_mode']='superadmin_tenant'; $_SESSION['superadmin_context']=['tenant_id'=>$tenantId,'role'=>$role,'started_at'=>time()]; $_SESSION['platform_tenant_id']=$tenantId; unset($_SESSION['membership_id']);
        audit($pdo,$config,$tenantId,(int)$user['id'],'superadmin_context_selected','role='.$role); return true;
    }
    if (str_starts_with($value,'tenant:')) {
        if(!$superadmin) return false; $tenantId=(int)substr($value,7);
        $tenant=fetch_one($pdo,'SELECT id,status FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]);
        if(!$tenant || $tenant['status']!=='active') return false;
        $_SESSION['context_mode']='platform'; $_SESSION['platform_tenant_id']=$tenantId; unset($_SESSION['membership_id'],$_SESSION['superadmin_context']);
        audit($pdo,$config,$tenantId,(int)$user['id'],'superadmin_context_selected','platform_tenant'); return true;
    }
    $id=str_starts_with($value,'membership:') ? (int)substr($value,11) : (int)$value;
    foreach(memberships($pdo,$config,(int)$user['id']) as $m) if((int)$m['id']===$id && ($m['tenant_status']??'active')==='active' && ($m['status']??'active')==='active'){$_SESSION['membership_id']=$id;$_SESSION['context_mode']='tenant';unset($_SESSION['platform_tenant_id'],$_SESSION['superadmin_context']);return true;}
    return false;
}
function superadmin_tenant_context(PDO $pdo,array $config,array $user,bool $superadmin): ?array {
    if(!$superadmin || empty($_SESSION['superadmin_context']) || !is_array($_SESSION['superadmin_context'])) return null;
    $tenantId=(int)($_SESSION['superadmin_context']['tenant_id']??0); $role=(string)($_SESSION['superadmin_context']['role']??'admin');
    if(!in_array($role,['admin','secretary','teacher','parent','student'],true)) return null;
    $t=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE id=? AND status=\'active\'',[$tenantId]); if(!$t) return null;
    $year=fetch_one($pdo,'SELECT label FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY starts_on DESC LIMIT 1',[$tenantId]);
    return ['id'=>0,'identity_id'=>(int)$user['id'],'tenant_id'=>$tenantId,'tenant_name'=>$t['name'],'tenant_code'=>$t['code'],'tenant_type'=>$t['type'],'tenant_status'=>$t['status'],'tenant_is_demo'=>$t['is_demo'],'campus_id'=>0,'campus_name'=>null,'role'=>$role,'status'=>'active','valid_from'=>null,'valid_to'=>null,'academic_year_label'=>$year['label']??null,'superadmin_context'=>true];
}
function impersonation_state(): ?array { return !empty($_SESSION['impersonation']) && is_array($_SESSION['impersonation']) ? $_SESSION['impersonation'] : null; }
function impersonation_expired(): bool { $imp=impersonation_state(); return $imp && (int)($imp['expires_at']??0)<=time(); }
function end_impersonation(PDO $pdo,array $config,string $reason='manual'): ?array {
    $imp=impersonation_state(); if(!$imp) return null;
    audit($pdo,$config,(int)$imp['tenant_id'],(int)$imp['actor_id'],'impersonation_ended','target='.(int)$imp['target_id'].' role='.$imp['role'].' reason='.$reason);
    unset($_SESSION['impersonation']); $_SESSION['context_mode']='platform'; unset($_SESSION['membership_id'],$_SESSION['superadmin_context']); $_SESSION['platform_tenant_id']=(int)$imp['tenant_id'];
    if(session_status()===PHP_SESSION_ACTIVE){session_regenerate_id(true);rotate_csrf();}
    return $imp;
}
function impersonation_blocked_action(string $action): bool {
    return in_array($action,['setup_mfa','enable_mfa','disable_mfa','generate_recovery_codes','revoke_session','revoke_other_sessions','revoke_passkey','create_api_token','revoke_api_token','create_webhook','revoke_webhook','bulk_students','bulk_users','bulk_memberships','import_commit','import_users_commit','remove_demo','restore_backup','confirm_platform_backup','confirm_platform_tenant_restore','confirm_tenant_backup','delete_school','archive_school','update_membership_status','user_identity_status','user_reset_link','user_revoke_sessions','user_disable_mfa','user_revoke_passkey','start_impersonation','switch_context','create_user','resend_invite','revoke_invite','promote_students','close_academic_year'],true);
}
function audit_context_action(PDO $pdo,array $config,array $user,?array $context,string $action): void {
    $imp=impersonation_state();
    if($imp) audit($pdo,$config,(int)$imp['tenant_id'],(int)$imp['actor_id'],'impersonation_action','target='.(int)$imp['target_id'].' role='.$imp['role'].' action='.$action);
    elseif($context && !empty($context['superadmin_context'])) audit($pdo,$config,(int)$context['tenant_id'],(int)$user['id'],'superadmin_context_action','role='.$context['role'].' action='.$action);
}
function tenant_status_label(string $status): string {
    return ['active'=>'Attiva','suspended'=>'Sospesa','archived'=>'Archiviata'][$status] ?? $status;
}

function login_page(string $error = '', bool $demoEnabled = false): void {
    $body = '<div class="auth-shell">'
        . '<aside class="auth-aside"><div class="brand"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></div>'
        . '<div class="aside-copy"><div class="eyebrow">Accesso unico</div><h2>Scuole e ruoli, in un unico posto.</h2>'
        . '<p>Accedi una volta e passa da una scuola all’altra mantenendo separati permessi e contesto.</p></div>'
        . '<ul class="aside-points"><li>'.icon('shield-check').'<span>Contesto scuola e ruolo sempre visibile</span></li>'
        . '<li>'.icon('people').'<span>Un account per più istituzioni</span></li>'
        . '<li>'.icon('journal-text').'<span>Registro e comunicazioni essenziali</span></li></ul></aside>'
        . '<section class="auth-main"><div class="auth-panel"><div class="eyebrow">Jisshi</div><h1>Accedi</h1>'
        . '<p class="lead">Usa l’account collegato alla piattaforma o alla tua scuola.</p>'
        . '<section class="card" aria-label="Modulo di accesso">'
        . ($error ? '<div class="alert error" role="alert">'.h($error).'</div>' : '') . flash_html()
        . '<form method="post" class="auth-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="login">'
        . '<label>Email<input name="email" type="email" required autocomplete="email" inputmode="email"></label>'
        .  '<label>Password<input id="login-password" name="password" type="password" required autocomplete="current-password"></label><label>Codice MFA o recupero se attivo<input name="mfa_code" autocomplete="one-time-code"></label>'
        . '<button class="btn secondary" type="button" data-password-toggle="login-password" aria-pressed="false">Mostra</button>'
        . '<button class="btn primary" type="submit">Accedi</button></form><button class="btn secondary mt-3" type="button" data-passkey-login data-csrf="'.h(jisshi_csrf_token()).'">Accedi con passkey</button><p class="muted" data-passkey-status role="status" aria-live="polite"></p>'
        . ($demoEnabled ? '<div class="demo mt-4"><strong>Account demo — solo dati inventati</strong><br>admin@jisshi.local · docente@jisshi.local<br>genitore@jisshi.local · studente@jisshi.local<br>Password: <code>JisshiDemo2026!</code></div>' : '')
        . '</section></div></section></div>';
    layout('Accedi', $body);
}

function app_update_status(PDO $pdo,array $config): array { $d=json_decode((string)(setting($pdo,$config,'app_update_status')??''),true); return is_array($d)?$d:[]; }
function app_update_check(PDO $pdo,array $config,?int $actorId=null): array {
    $status=['checked_at'=>jisshi_now(),'current_version'=>JISSHI_VERSION,'available'=>false,'error'=>null];
    try{
        $url='https://api.github.com/repos/SimoRNX/jisshi/releases/latest';
        $body=reference_http_get($url,1048576,8,['api.github.com']);
        $release=json_decode($body,true); if(!is_array($release)||empty($release['tag_name']))throw new RuntimeException('Risposta release non valida.');
        $version=ltrim((string)$release['tag_name'],'vV');
        $status+=['available_version'=>$version,'available'=>version_compare($version,JISSHI_VERSION,'>'),'name'=>(string)($release['name']??('Jisshi v'.$version)),'published_at'=>(string)($release['published_at']??''),'notes'=>mb_substr((string)($release['body']??''),0,12000),'url'=>(string)($release['html_url']??'')];
    }catch(Throwable $e){$status['error']=$e->getMessage();}
    $old=app_update_status($pdo,$config); if(!empty($old['snoozed_until']))$status['snoozed_until']=$old['snoozed_until'];
    setting($pdo,$config,'app_update_status',json_encode($status,JSON_UNESCAPED_UNICODE));
    audit($pdo,$config,null,$actorId,'app_update_checked',!empty($status['available'])?'available':'current');
    return $status;
}
function app_update_schedule(PDO $pdo,array $config): void {
    if(automation_settings($pdo,$config)['app_update_policy']==='off')return;
    $st=app_update_status($pdo,$config); $last=strtotime((string)($st['checked_at']??''))?:0;
    if($last>time()-86400)return;
    $exists=fetch_one($pdo,'SELECT id FROM '.table($config,'jobs').' WHERE type=? AND status IN ("pending","failed")',['app_update_check']);
    if(!$exists)execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['app_update_check',null,jisshi_now(),'pending',jisshi_now()]);
}
function app_update_banner(PDO $pdo,array $config): string {
    if(automation_settings($pdo,$config)['app_update_policy']==='off')return '';
    $st=app_update_status($pdo,$config);
    if(empty($st['available'])||(!empty($st['snoozed_until'])&&strtotime((string)$st['snoozed_until'])>time()))return '';
    $date=!empty($st['published_at'])?date('d/m/Y',strtotime((string)$st['published_at'])):'—';
    return '<section class="update-banner" aria-label="Aggiornamento disponibile"><div class="eyebrow">Aggiornamento disponibile</div><h2>'.h($st['name']??'Nuova versione Jisshi').'</h2>'
      .'<p><strong>Versione attuale:</strong> '.h(JISSHI_VERSION).' · <strong>Disponibile:</strong> '.h($st['available_version']??'').' · <strong>Data:</strong> '.h($date).' · <strong>Ultimo controllo:</strong> '.h($st['checked_at']??'—').'</p>'
      .'<p>Prima dell’aggiornamento viene creato un backup dei file; configurazione, storage e database sono preservati. È disponibile rollback. Scarica anche il backup completo dalla sezione Sistema.</p>'
      .(!empty($st['notes'])?'<details><summary>Note di rilascio</summary><div class="update-notes">'.h($st['notes']).'</div></details>':'')
      .'<div class="action-row"><form method="post" action="index.php">'.jisshi_csrf_field().'<input type="hidden" name="action" value="bootstrap_update"><button class="btn primary" type="submit">Aggiorna ora</button></form>'
      .'<form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="snooze_app_update"><button class="btn secondary" type="submit">Ricorda più tardi</button></form></div></section>';
}


function enqueue_job(PDO $pdo,array $config,string $type,array $payload,int $delaySeconds=0): int {
    execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',[$type,json_encode($payload,JSON_UNESCAPED_UNICODE),date('Y-m-d H:i:s',time()+max(0,$delaySeconds)),'pending',jisshi_now()]);
    return (int)$pdo->lastInsertId();
}
function secret_encrypt(array $config,string $plain): string {
    $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($plain,'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,$iv,$tag);
    if($cipher===false)throw new \App\Exceptions\JisshiValidationException('Cifratura segreto non riuscita.');
    return json_encode(['iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)]);
}
function secret_decrypt(array $config,string $encoded): ?string {
    $data=json_decode($encoded,true);if(!is_array($data)||empty($data['ciphertext']))return null;
    $plain=openssl_decrypt(base64_decode((string)$data['ciphertext']),'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,base64_decode((string)($data['iv']??'')),base64_decode((string)($data['tag']??'')));
    return $plain===false?null:$plain;
}
function api_authenticate(PDO $pdo,array $config,string $requiredScope): array {
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: private, no-store');
    $auth=(string)($_SERVER['HTTP_AUTHORIZATION']??'');$raw=str_starts_with($auth,'Bearer ')?trim(substr($auth,7)):'';
    $token=$raw!==''?fetch_one($pdo,'SELECT * FROM '.table($config,'api_tokens').' WHERE token_hash=? AND status="active"',[hash('sha256',$raw)]):null;
    if(!$token){http_response_code(401);echo json_encode(['ok'=>false,'error'=>'unauthorized']);exit;}
    if(!empty($token['expires_at'])&&strtotime((string)$token['expires_at'])<time()){http_response_code(401);echo json_encode(['ok'=>false,'error'=>'token_expired']);exit;}
    $scopes=array_filter(array_map('trim',explode(',',(string)$token['scopes'])));
    if(!in_array($requiredScope,$scopes,true)){http_response_code(403);echo json_encode(['ok'=>false,'error'=>'insufficient_scope','required_scope'=>$requiredScope]);exit;}
    $limit=max(1,min(1000,(int)($token['rate_limit_per_minute']??120)));$window=$token['window_started_at']??null;$count=(int)($token['request_count']??0);
    if(!$window||strtotime((string)$window)<time()-60){$window=jisshi_now();$count=1;}else $count++;
    if($count>$limit){header('Retry-After: 60');http_response_code(429);echo json_encode(['ok'=>false,'error'=>'rate_limited']);exit;}
    execute_sql($pdo,'UPDATE '.table($config,'api_tokens').' SET last_used_at=?,request_count=?,window_started_at=? WHERE id=?',[jisshi_now(),$count,$window,(int)$token['id']]);
    header('X-RateLimit-Limit: '.$limit);header('X-RateLimit-Remaining: '.max(0,$limit-$count));
    return $token;
}
function validate_webhook_url(string $url,bool $resolve=false): string {
    $url=trim($url);$parts=parse_url($url);
    if(!$parts||($parts['scheme']??'')!=='https'||empty($parts['host'])||isset($parts['user'])||isset($parts['pass']))throw new \App\Exceptions\JisshiValidationException('URL webhook non valido: usare HTTPS senza credenziali.');
    $host=strtolower((string)$parts['host']);
    if(in_array($host,['localhost','localhost.localdomain'],true)||str_ends_with($host,'.local')||str_ends_with($host,'.internal'))throw new \App\Exceptions\JisshiValidationException('URL webhook verso rete interna non consentito.');
    $ips=[];
    if(filter_var($host,FILTER_VALIDATE_IP))$ips=[$host];
    elseif($resolve){$ips=gethostbynamel($host)?:[];foreach((dns_get_record($host,DNS_AAAA)?:[]) as $r)if(!empty($r['ipv6']))$ips[]=$r['ipv6'];if(!$ips)throw new \App\Exceptions\JisshiValidationException('Host webhook non risolvibile.');}
    foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))throw new \App\Exceptions\JisshiValidationException('URL webhook verso indirizzo privato o riservato non consentito.');
    if(strlen($url)>1000)throw new \App\Exceptions\JisshiValidationException('URL webhook troppo lungo.');
    return $url;
}
function webhook_queue_event(PDO $pdo,array $config,int $tenantId,string $event,array $data): int {
    $queued=0;
    try{$subs=fetch_all($pdo,'SELECT * FROM '.table($config,'webhook_subscriptions').' WHERE tenant_id=? AND status="active"',[$tenantId]);}catch(Throwable){return 0;}
    foreach($subs as $sub){
        $events=array_filter(array_map('trim',explode(',',(string)$sub['events'])));
        if(!in_array($event,$events,true)&&!in_array('*',$events,true))continue;
        $payload=['subscription_id'=>(int)$sub['id'],'tenant_id'=>$tenantId,'event'=>$event,'delivery_id'=>bin2hex(random_bytes(16)),'occurred_at'=>jisshi_now(),'data'=>$data];
        enqueue_job($pdo,$config,'webhook_delivery',$payload);$queued++;
    }
    return $queued;
}
function webhook_process_delivery(PDO $pdo,array $config,array $payload): void {
    $sub=fetch_one($pdo,'SELECT * FROM '.table($config,'webhook_subscriptions').' WHERE id=? AND tenant_id=? AND status="active"',[(int)($payload['subscription_id']??0),(int)($payload['tenant_id']??0)]);
    if(!$sub)throw new \App\Exceptions\JisshiValidationException('Sottoscrizione webhook non attiva.');
    $url=validate_webhook_url((string)$sub['url'],true);$secret=secret_decrypt($config,(string)$sub['secret_encrypted']);
    if(!$secret)throw new \App\Exceptions\JisshiValidationException('Segreto webhook non disponibile.');
    $body=json_encode(['event'=>$payload['event']??'','delivery_id'=>$payload['delivery_id']??'','occurred_at'=>$payload['occurred_at']??jisshi_now(),'tenant_id'=>(int)$sub['tenant_id'],'data'=>$payload['data']??[]],JSON_UNESCAPED_UNICODE);
    $headers=['Content-Type: application/json','X-Jisshi-Event: '.($payload['event']??''),'X-Jisshi-Delivery: '.($payload['delivery_id']??''),'X-Jisshi-Signature: sha256='.hash_hmac('sha256',$body,$secret)];
    $status=0;
    if(function_exists('curl_init')){
        $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
        curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$error=curl_error($ch);curl_close($ch);
        if($status<200||$status>=300)throw new \App\Exceptions\JisshiValidationException('Webhook HTTP '.($status?:0).($error?' '.$error:''));
    }else{
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>$body,'timeout'=>10,'ignore_errors'=>true,'follow_location'=>0],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $result=@file_get_contents($url,false,$context);$line=$http_response_header[0]??'';if(preg_match('/\s(\d{3})\s/',$line,$m))$status=(int)$m[1];
        if($result===false||$status<200||$status>=300)throw new \App\Exceptions\JisshiValidationException('Webhook HTTP '.($status?:0));
    }
    execute_sql($pdo,'UPDATE '.table($config,'webhook_subscriptions').' SET last_delivered_at=?,last_error=NULL WHERE id=?',[jisshi_now(),(int)$sub['id']]);
    audit($pdo,$config,(int)$sub['tenant_id'],null,'webhook_delivered',(string)($payload['event']??''));
}
function backup_run_record(PDO $pdo,array $config,?int $tenantId,string $scope,string $action,array $payload,?int $actorId,bool $encrypted=false,string $status='completed'): void {
    try{execute_sql($pdo,'INSERT INTO '.table($config,'backup_runs').' (tenant_id,scope,action,status,checksum,counts_json,encrypted,actor_id,created_at) VALUES (?,?,?,?,?,?,?,?,?)',[$tenantId,$scope,$action,$status,$payload['checksum']??null,json_encode($payload['counts']??[],JSON_UNESCAPED_UNICODE),$encrypted?1:0,$actorId,jisshi_now()]);}catch(Throwable){}
}
function backup_policy(PDO $pdo,array $config): array {
    return ['retention_days'=>max(1,min(3650,(int)(setting($pdo,$config,'backup_retention_days')?:30))),'rpo_hours'=>max(1,min(720,(int)(setting($pdo,$config,'backup_rpo_hours')?:24))),'rto_hours'=>max(1,min(720,(int)(setting($pdo,$config,'backup_rto_hours')?:8))),'verify_frequency_days'=>max(1,min(365,(int)(setting($pdo,$config,'backup_verify_frequency_days')?:30)))];
}
function report_aggregates(PDO $pdo,array $config,int $tenantId): array {
    return fetch_all($pdo,'SELECT module,status,COUNT(*) records,COALESCE(SUM(amount_cents),0) amount_cents,MIN(due_date) next_due FROM '.table($config,'module_records').' WHERE tenant_id=? GROUP BY module,status ORDER BY module,status',[$tenantId]);
}
function like_escape(string $value): string { return str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$value); }
function search_page(PDO $pdo,array $config,array $user,array $context): string {
    $tenant=(int)$context['tenant_id'];$q=trim((string)($_GET['q']??''));$body=page_header($context,'Ricerca','Solo risultati visibili nella scuola e con il ruolo attivo');
    $body.='<section class="section"><form method="get" class="toolbar" role="search"><input type="hidden" name="page" value="search"><label class="toolbar-search">Cerca studenti, classi, persone, gestioni e comunicazioni<input name="q" value="'.h($q).'" minlength="2" required autofocus></label><button class="btn primary">Cerca</button></form>';
    if(mb_strlen($q)<2)return $body.'<p class="muted">Inserisci almeno due caratteri.</p></section>';
    $like='%'.like_escape(normalize_search($q)).'%';$visibleStudents=visible_student_ids($pdo,$config,$user,$context);$visibleClasses=visible_class_ids($pdo,$config,$user,$context);
    $groups=[];
    $students=fetch_all($pdo,'SELECT id,first_name,last_name,class_id,status FROM '.table($config,'students').' WHERE tenant_id=? AND search_name LIKE ? ORDER BY last_name,first_name LIMIT 50',[$tenant,$like]);
    if($visibleStudents!==null)$students=array_values(array_filter($students,fn($r)=>in_array((int)$r['id'],$visibleStudents,true)));
    foreach($students as $r)$groups['Studenti'][]=['label'=>$r['last_name'].' '.$r['first_name'],'meta'=>status_label((string)$r['status']),'href'=>'?page=people&view=students&q='.urlencode($q)];
    $classes=fetch_all($pdo,'SELECT id,name,level,status FROM '.table($config,'classes').' WHERE tenant_id=? AND search_name LIKE ? ORDER BY name LIMIT 50',[$tenant,$like]);
    if($visibleClasses!==null)$classes=array_values(array_filter($classes,fn($r)=>in_array((int)$r['id'],$visibleClasses,true)));
    foreach($classes as $r)$groups['Classi'][]=['label'=>$r['name'],'meta'=>trim((string)$r['level'].' · '.status_label((string)$r['status'])),'href'=>'?page=classes&q='.urlencode($q)];
    if(can_manage($context)||is_teacher($context)){
        $people=fetch_all($pdo,'SELECT id,first_name,last_name,person_type,status FROM '.table($config,'people').' WHERE tenant_id=? AND search_name LIKE ? ORDER BY last_name,first_name LIMIT 50',[$tenant,$like]);
        foreach($people as $r)$groups['Persone'][]=['label'=>$r['last_name'].' '.$r['first_name'],'meta'=>trim((string)$r['person_type'].' · '.status_label((string)$r['status'])),'href'=>'?page=people&q='.urlencode($q)];
    }
    $records=fetch_all($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND search_name LIKE ? ORDER BY updated_at DESC,created_at DESC LIMIT 100',[$tenant,$like]);
    foreach($records as $r)if(module_can_view($pdo,$config,$user,$context,$r))$groups['Gestioni'][]=['label'=>$r['title'],'meta'=>(module_definitions()[$r['module']]['name']??$r['module']).' · '.module_status_label((string)$r['status']),'href'=>'?page=modules&module='.urlencode((string)$r['module']).'&record_id='.(int)$r['id']];
    $comms=fetch_all($pdo,'SELECT * FROM '.table($config,'communications').' WHERE tenant_id=? AND (LOWER(title) LIKE ? OR LOWER(body) LIKE ?) ORDER BY created_at DESC LIMIT 50',[$tenant,'%'.like_escape(mb_strtolower($q)).'%','%'.like_escape(mb_strtolower($q)).'%']);
    if($visibleClasses!==null)$comms=array_values(array_filter($comms,fn($c)=>empty($c['class_id'])||in_array((int)$c['class_id'],$visibleClasses,true)));
    foreach($comms as $r)$groups['Comunicazioni'][]=['label'=>$r['title'],'meta'=>date('d/m/Y',strtotime((string)$r['created_at'])),'href'=>'?page=communications'];
    if(!$groups)$body.='<p class="muted">Nessun risultato visibile per questa ricerca.</p>';
    foreach($groups as $label=>$items){$body.='<h2>'.h($label).'</h2><div class="list">';foreach(array_slice($items,0,25) as $item)$body.='<div class="row"><div><strong>'.h($item['label']).'</strong><br><span class="muted">'.h($item['meta']).'</span></div><a class="btn secondary" href="'.h($item['href']).'">Apri</a></div>';$body.='</div>';}
    return $body.'</section>';
}
function security_posture_html(PDO $pdo,array $config): string {
    $extensions=['pdo_mysql','mbstring','openssl','json','fileinfo','zip','curl'];$ext=[];foreach($extensions as $e)$ext[]=$e.': '.(extension_loaded($e)?'presente':'assente');
    $storage=JISSHI_ROOT.'/jisshi-storage';$lastRun=null;try{$lastRun=fetch_one($pdo,'SELECT * FROM '.table($config,'backup_runs').' ORDER BY created_at DESC,id DESC LIMIT 1');}catch(Throwable){}
    $mfa=0;$passkeys=0;try{$mfa=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'identity_mfa').' WHERE enabled=1')['c']??0);$passkeys=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'webauthn_credentials').' WHERE revoked_at IS NULL')['c']??0);}catch(Throwable){}
    $policy=backup_policy($pdo,$config);
    return '<h3>Postura di sicurezza e hosting</h3><p class="muted">Controlli tecnici osservabili dall’applicazione. Penetration test indipendente, prove su hosting reali, qualificazione cloud e certificazioni organizzative richiedono evidenze esterne e non sono dichiarate da questa schermata.</p><dl class="detail-grid">'
      .'<div><dt>PHP</dt><dd>'.h(PHP_VERSION).'</dd></div><div><dt>HTTPS richiesta corrente</dt><dd>'.(is_https()?'Sì':'No — usare HTTPS per dati reali').'</dd></div>'
      .'<div><dt>Estensioni</dt><dd>'.h(implode(' · ',$ext)).'</dd></div><div><dt>Storage protetto</dt><dd>'.(is_dir($storage)&&is_writable($storage)?'Presente e scrivibile':'Da verificare').'</dd></div>'
      .'<div><dt>Manutenzione</dt><dd>'.h((setting($pdo,$config,'cron_mode')?:($config['cron_mode']??'none')).' · ultima ' .(setting($pdo,$config,'last_maintenance')?:'mai')).'</dd></div>'
      .'<div><dt>Identità rafforzata</dt><dd>MFA TOTP: '.$mfa.' · Passkey attive: '.$passkeys.'</dd></div>'
      .'<div><dt>Librerie locali</dt><dd>Bootstrap 5.3.9 · Bootstrap Icons 1.13.2 · nessuna CDN</dd></div>'
      .'<div><dt>Backup / DR</dt><dd>Retention '.$policy['retention_days'].' giorni · RPO obiettivo '.$policy['rpo_hours'].' h · RTO obiettivo '.$policy['rto_hours'].' h · verifica ogni '.$policy['verify_frequency_days'].' giorni<br>Ultima operazione: '.h($lastRun?($lastRun['scope'].' '.$lastRun['action'].' · '.$lastRun['created_at']):'nessuna registrata').'</dd></div></dl>';
}

function process_jobs(PDO $pdo, array $config, int $limit = 20, int $budgetSeconds = 20, bool $viaCron = false): array {
    try{nightly_automation($pdo,$config,$viaCron);}catch(Throwable){}
    try{reference_schedule_check($pdo,$config);app_update_schedule($pdo,$config);}catch(Throwable){}
    $started = microtime(true);
    $processed = 0;
    $stmt = $pdo->prepare('SELECT * FROM ' . table($config, 'jobs') . ' WHERE status IN ("pending","failed") AND run_at<=? AND (locked_until IS NULL OR locked_until<?) ORDER BY run_at,id LIMIT ' . max(1, $limit));
    $stmt->execute([jisshi_now(), jisshi_now()]);
    foreach ($stmt->fetchAll() as $job) {
        if (microtime(true) - $started > $budgetSeconds) break;
        $lock = $pdo->prepare('UPDATE ' . table($config, 'jobs') . ' SET locked_until=?, attempts=attempts+1 WHERE id=? AND (locked_until IS NULL OR locked_until<?)');
        $lock->execute([date('Y-m-d H:i:s', time() + 120), $job['id'], jisshi_now()]);
        if ($lock->rowCount() === 0) continue;
        try {
            if(($job['type']??'')==='reference_check')reference_check_updates($pdo,$config,null,false); if(($job['type']??'')==='reference_process'){$payload=json_decode((string)($job['payload']??'{}'),true);$meta=reference_process_loop($pdo,$config,(string)($payload['code']??''),null,12);if(($meta['phase']??'')==='ready'&&reference_update_mode($pdo,$config)==='auto')reference_apply_staged($pdo,$config,(string)$payload['code'],null);} if(($job['type']??'')==='reference_update_all')reference_update_all_loop($pdo,$config,null,12); if(($job['type']??'')==='app_update_check'){if(automation_settings($pdo,$config)['app_update_policy']!=='off')app_update_check($pdo,$config,null);} if(($job['type']??'')==='webhook_delivery'){ $payload=json_decode((string)($job['payload']??'{}'),true); webhook_process_delivery($pdo,$config,is_array($payload)?$payload:[]); } if(($job['type']??'')==='notification_delivery'){$payload=json_decode((string)($job['payload']??'{}'),true);audit($pdo,$config,isset($payload['tenant_id'])?(int)$payload['tenant_id']:null,null,'notification_queued_generic','push,email');} if(($job['type']??'')==='integration_delivery'){ $payload=json_decode((string)($job['payload']??'{}'),true); integration_process_delivery($pdo,$config,is_array($payload)?$payload:[]); }
            $done = $pdo->prepare('UPDATE ' . table($config, 'jobs') . ' SET status="done", locked_until=NULL, last_error=NULL WHERE id=?');
            $done->execute([$job['id']]);
            $processed++;
        } catch (Throwable $e) {
            $fail = $pdo->prepare('UPDATE ' . table($config, 'jobs') . ' SET status="failed", locked_until=NULL, last_error=?, run_at=? WHERE id=?');
            $fail->execute([$e->getMessage(), date('Y-m-d H:i:s', time() + 300), $job['id']]);
        }
    }
    setting($pdo, $config, 'last_maintenance', jisshi_now());
    return ['processed'=>$processed, 'at'=>jisshi_now()];
}

function opportunistic_maintenance(PDO $pdo, array $config): void {
    $referenceActive=false;
    try{reference_schedule_check($pdo,$config);app_update_schedule($pdo,$config);foreach(glob(reference_staging_dir().'/*.meta.json')?:[] as $metaFile){$meta=json_decode((string)file_get_contents($metaFile),true);if(is_array($meta)&&($meta['phase']??'')==='processing'){$referenceActive=true;reference_enqueue_process($pdo,$config,(string)$meta['code']);}}}catch(Throwable){}
    $last = setting($pdo, $config, 'last_maintenance');
    if (!$last || strtotime($last) < time() - ($referenceActive?15:300)) {
        try { process_jobs($pdo, $config, 10, $referenceActive?5:2); } catch (Throwable) {}
    }
}

function can_manage(array $context): bool { return !empty($context['superadmin_context']) || in_array($context['role'], ['admin','secretary'], true); }
function is_teacher(array $context): bool { return $context['role'] === 'teacher'; }
function is_parent(array $context): bool { return $context['role'] === 'parent'; }
function is_student(array $context): bool { return $context['role'] === 'student'; }

function fetch_all(PDO $pdo, string $sql, array $params = []): array {
    $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
}
function fetch_one(PDO $pdo, string $sql, array $params = []): ?array {
    $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt->fetch() ?: null;
}
function execute_sql(PDO $pdo, string $sql, array $params = []): void {
    $stmt = $pdo->prepare($sql); $stmt->execute($params);
}

function page_header(array $context, string $title, string $subtitle = ''): string {
    return flash_html() . '<header class="page-heading"><nav class="breadcrumb" aria-label="Percorso"><a href="?page=dashboard">Oggi</a> <span aria-hidden="true">/</span> <span aria-current="page">'.h($title).'</span></nav><div class="eyebrow">'.h($context['tenant_name']).'</div><h1>'.h($title).'</h1>'
        . '<p class="context-line">'.h(role_label($context['role'])) . ($subtitle ? ' · '.h($subtitle) : '') . '</p></header>';
}

function empty_state(string $title, string $text): string {
    return '<div class="list-empty"><strong>'.h($title).'</strong><br>'.h($text).'</div>';
}

function status_label(string $status): string {
    return ['active'=>'Attivo','invited'=>'Invitato','pending'=>'In attesa','suspended'=>'Sospeso','archived'=>'Archiviato','transferred'=>'Trasferito','withdrawn'=>'Ritirato','completed'=>'Completato','expired'=>'Scaduto','revoked'=>'Revocato','accepted'=>'Accettato'][$status] ?? $status;
}
function status_badge(string $status): string {
    $class=$status==='active'||$status==='accepted'?'badge':(in_array($status,['invited','pending','suspended'],true)?'badge warn':'badge bad');
    return '<span class="'.$class.'">'.h(status_label($status)).'</span>';
}
function optional_date(mixed $value,string $label): ?string {
    $value=trim((string)$value);
    return $value===''?null:valid_date($value,$label);
}
function date_range(array $data,string $fromKey='valid_from',string $toKey='valid_to'): array {
    $from=optional_date($data[$fromKey]??'','Data iniziale');
    $to=optional_date($data[$toKey]??'','Data finale');
    if($from && $to && $to<$from) throw new \App\Exceptions\JisshiValidationException('La data finale precede la data iniziale.');
    return [$from,$to];
}
function overlaps(?string $aFrom,?string $aTo,?string $bFrom,?string $bTo): bool {
    $aFrom=$aFrom?:'0001-01-01'; $aTo=$aTo?:'9999-12-31'; $bFrom=$bFrom?:'0001-01-01'; $bTo=$bTo?:'9999-12-31';
    return $aFrom<=$bTo && $bFrom<=$aTo;
}
function pagination_params(): array {
    $page=max(1,(int)($_GET['p']??1));
    $requestedPerPage=(int)($_GET['per_page']??25);$perPage=in_array($requestedPerPage,[25,50,100],true)?$requestedPerPage:25;
    return [$page,$perPage,($page-1)*$perPage];
}
function pagination_html(string $pageName,int $total,int $page,int $perPage,array $params=[]): string {
    $pages=max(1,(int)ceil($total/$perPage));
    if($pages<=1) return '<p class="muted">'.number_format($total,0,',','.').' risultati</p>';
    $html='<nav class="pagination" aria-label="Paginazione"><span>'.number_format($total,0,',','.').' risultati · Pagina '.$page.' di '.$pages.'</span><span class="action-row">';
    foreach([max(1,$page-1),$page,min($pages,$page+1)] as $n){
        if($n===$page){$html.='<span class="pill" aria-current="page">'.$n.'</span>';continue;}
        $query=array_merge($params,['page'=>$pageName,'p'=>$n,'per_page'=>$perPage]);
        $html.='<a class="btn secondary" href="?'.h(http_build_query($query)).'">'.$n.'</a>';
    }
    return $html.'</span></nav>';
}
function filter_toolbar(string $pageName,string $placeholder,array $hidden=[]): string {
    $q=(string)($_GET['q']??'');
    $html='<form method="get" class="toolbar" role="search"><input type="hidden" name="page" value="'.h($pageName).'">';
    foreach($hidden as $k=>$v)$html.='<input type="hidden" name="'.h($k).'" value="'.h($v).'">';
    $html.='<label class="toolbar-search"><span class="sr-only">Cerca</span><input name="q" value="'.h($q).'" placeholder="'.h($placeholder).'"></label>';
    return $html;
}
function select_options(array $rows,string $valueKey,string $labelKey,mixed $selected=null,string $empty='Tutti'): string {
    $html='<option value="">'.h($empty).'</option>';
    foreach($rows as $row)$html.='<option value="'.h($row[$valueKey]).'"'.((string)$row[$valueKey]===(string)$selected?' selected':'').'>'.h($row[$labelKey]).'</option>';
    return $html;
}
function tabs_html(string $pageName,string $current,array $tabs,string $param='view'): string {
    $html='<nav class="tabs" aria-label="Sezioni">';
    foreach($tabs as $key=>$label)$html.='<a href="?page='.h($pageName).'&'.h($param).'='.h($key).'"'.($key===$current?' class="active" aria-current="page"':'').'>'.h($label).'</a>';
    return $html.'</nav>';
}
function registry_counts(PDO $pdo,array $config,int $tenantId): array {
    $one=fn(string $sql)=> (int)(fetch_one($pdo,$sql,[$tenantId])['c']??0);
    return [
        'students_without_class'=>$one('SELECT COUNT(*) c FROM '.table($config,'students').' WHERE tenant_id=? AND status=\'active\' AND class_id IS NULL'),
        'students_without_guardian'=>$one('SELECT COUNT(*) c FROM '.table($config,'students').' s WHERE s.tenant_id=? AND s.status=\'active\' AND NOT EXISTS(SELECT 1 FROM '.table($config,'guardians').' g WHERE g.tenant_id=s.tenant_id AND g.student_id=s.id AND g.status=\'active\')'),
        'pending_invites'=>$one('SELECT COUNT(*) c FROM '.table($config,'invitations').' WHERE tenant_id=? AND status=\'pending\''),
        'expired_invites'=>$one('SELECT COUNT(*) c FROM '.table($config,'invitations').' WHERE tenant_id=? AND status=\'pending\' AND expires_at<NOW()'),
        'possible_duplicates'=>$one('SELECT COUNT(*) c FROM (SELECT search_name,birth_date FROM '.table($config,'people').' WHERE tenant_id=? AND status=\'active\' GROUP BY search_name,birth_date HAVING COUNT(*)>1) d'),
        'empty_classes'=>$one('SELECT COUNT(*) c FROM '.table($config,'classes').' c WHERE c.tenant_id=? AND c.status=\'active\' AND NOT EXISTS(SELECT 1 FROM '.table($config,'students').' s WHERE s.tenant_id=c.tenant_id AND s.class_id=c.id AND s.status=\'active\')'),
        'missing_levels'=>(tenant_level_codes($pdo,$config,$tenantId)?0:1),'missing_primary_campus'=>(primary_campus($pdo,$config,$tenantId)?0:1),'classes_without_teachers'=>$one('SELECT COUNT(*) c FROM '.table($config,'classes').' c WHERE c.tenant_id=? AND c.status=\'active\' AND NOT EXISTS(SELECT 1 FROM '.table($config,'assignments').' a WHERE a.tenant_id=c.tenant_id AND a.class_id=c.id AND a.status=\'active\')'),
    ];
}
function can_manage_campus(array $context,int $campusId): bool {
    if(!empty($context['superadmin_context'])||$context['role']==='admin') return true;
    $scope=(int)($context['campus_id']??0);
    return $scope===0 || $campusId===0 || $scope===$campusId;
}
function require_campus_scope(array $context,int $campusId): void {
    if(!can_manage_campus($context,$campusId)) throw new \App\Exceptions\JisshiValidationException('Plesso fuori dall’ambito assegnato.');
}
function create_invitation(PDO $pdo,array $config,int $tenantId,string $email,string $role,int $createdBy,?int $identityId=null,?int $personId=null,?int $studentId=null,int $campusId=0,?string $relationType=null): string {
    $raw=token(32);
    execute_sql($pdo,'UPDATE '.table($config,'invitations').' SET status=\'revoked\',updated_at=? WHERE tenant_id=? AND email=? AND role=? AND status=\'pending\'',[jisshi_now(),$tenantId,$email,$role]);
    execute_sql($pdo,'INSERT INTO '.table($config,'invitations').' (tenant_id,identity_id,person_id,student_id,email,role,campus_id,relation_type,token_hash,status,expires_at,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$tenantId,$identityId,$personId,$studentId,$email,$role,$campusId,$relationType,hash('sha256',$raw),'pending',date('Y-m-d H:i:s',time()+7*86400),$createdBy,jisshi_now(),jisshi_now()]);
    audit($pdo,$config,$tenantId,$createdBy,'invitation_created',$role);
    return $raw;
}
function invite_link(string $raw): string {
    $host=(string)($_SERVER['HTTP_HOST']??'localhost');
    if(!preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/',$host))$host='localhost';
    return (is_https()?'https':'http').'://'.$host.($_SERVER['SCRIPT_NAME']??'/index.php').'?page=activate&token='.urlencode($raw);
}
function flash_invite(string $raw): void { $_SESSION['invite_link']=invite_link($raw); }
function invite_flash_html(): string {
    if(empty($_SESSION['invite_link']))return '';
    $link=(string)$_SESSION['invite_link']; unset($_SESSION['invite_link']);
    return '<div class="alert info"><strong>Link di invito monouso, valido 7 giorni.</strong><br><code>'.h($link).'</code><br>Consegnalo solo alla persona interessata. Non verrà mostrato di nuovo.</div>';
}

function activation_page(PDO $pdo,array $config,string $error=''): void {
    $token=(string)($_GET['token']??($_POST['token']??''));
    $invite=$token?fetch_one($pdo,'SELECT inv.*,t.name tenant_name FROM '.table($config,'invitations').' inv JOIN '.table($config,'tenants').' t ON t.id=inv.tenant_id WHERE inv.token_hash=?',[hash('sha256',$token)]):null;
    $valid=$invite && $invite['status']==='pending' && strtotime($invite['expires_at'])>=time();
    $body='<div class="auth-shell"><aside class="auth-aside"><a class="brand" href="?page=login"><span class="mark">J</span><span>Jisshi</span></a><div class="aside-copy"><p class="eyebrow">Attivazione account</p><h2>Un unico accesso per le tue scuole.</h2><p>Il link è monouso e scade dopo 7 giorni.</p></div></aside><main class="auth-main"><section class="auth-panel"><div class="card"><p class="eyebrow">Invito</p><h1>Attiva il tuo accesso</h1>';
    if($error)$body.='<div class="alert error" role="alert">'.h($error).'</div>';
    if(!$valid){
        $body.='<div class="alert error" role="alert">Link non valido, scaduto o già utilizzato. Chiedi alla segreteria un nuovo invito.</div><p><a class="btn secondary" href="?page=login">Vai all’accesso</a></p>';
    } else {
        $existing=fetch_one($pdo,'SELECT id,name FROM '.table($config,'identities').' WHERE email=?',[$invite['email']]);
        $body.='<p class="lead">Sei stato invitato in <strong>'.h($invite['tenant_name']).'</strong> come <strong>'.h(role_label($invite['role'])).'</strong> per l’email <strong>'.h($invite['email']).'</strong>.</p>';
        if($existing && empty($_SESSION['identity_id'])){
            $body.='<div class="alert info">Hai già un account Jisshi. Accedi con la tua password, poi riapri questo link per confermare il collegamento.</div><p><a class="btn primary" href="?page=login">Accedi</a></p>';
        } elseif($existing && (int)($_SESSION['identity_id']??0)!==(int)$existing['id']){
            $body.='<div class="alert error">Sei collegato con un account diverso da quello invitato. Esci e accedi con l’email dell’invito.</div>';
        } else {
            $body.='<form method="post" class="auth-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="activate_invite"><input type="hidden" name="token" value="'.h($token).'">';
            if(!$existing)$body.='<label>Nome e cognome<input name="name" required autocomplete="name"></label><label>Password<input name="password" type="password" minlength="12" required autocomplete="new-password"><span class="field-help">Almeno 12 caratteri, con maiuscola, minuscola, numero e simbolo.</span></label><label>Conferma password<input name="password_confirm" type="password" minlength="12" required autocomplete="new-password"></label>';
            else $body.='<p>Confermando, il nuovo ruolo verrà collegato al tuo account esistente.</p>';
            $body.='<button class="btn primary">'.($existing?'Conferma collegamento':'Crea account e attiva').'</button></form>';
        }
    }
    $body.='</div></section></main></div>';
    layout('Attivazione account',$body);
}
function handle_activation(PDO $pdo,array $config): void {
    require_csrf();
    $token=(string)($_POST['token']??'');
    $invite=fetch_one($pdo,'SELECT * FROM '.table($config,'invitations').' WHERE token_hash=?',[hash('sha256',$token)]);
    if(!$invite||$invite['status']!=='pending'||strtotime($invite['expires_at'])<time()){activation_page($pdo,$config,'Link non valido, scaduto o già utilizzato.');exit;}
    try{
        $existing=fetch_one($pdo,'SELECT * FROM '.table($config,'identities').' WHERE email=?',[$invite['email']]);
        if($existing){
            if((int)($_SESSION['identity_id']??0)!==(int)$existing['id'])throw new \App\Exceptions\JisshiValidationException('Accedi con l’account invitato prima di confermare.');
            $identityId=(int)$existing['id'];
        } else {
            $name=clean_text($_POST['name']??'',190,'Nome e cognome');
            $password=(string)($_POST['password']??'');
            if(!hash_equals($password,(string)($_POST['password_confirm']??'')))throw new \App\Exceptions\JisshiValidationException('Le password non coincidono.');
            validate_password($password);
            $identityId=create_identity($pdo,$config,$invite['email'],$password,$name);
        }
        $tenantId=(int)$invite['tenant_id'];
        $pdo->beginTransaction();
        execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=\'active\',updated_at=VALUES(updated_at)',
            [$identityId,$tenantId,(int)$invite['campus_id'],$invite['role'],'active',jisshi_now(),jisshi_now()]);
        if(!empty($invite['person_id']))execute_sql($pdo,'UPDATE '.table($config,'people').' SET identity_id=?,status=\'active\',updated_at=? WHERE id=? AND tenant_id=?',[$identityId,jisshi_now(),(int)$invite['person_id'],$tenantId]);
        if($invite['role']==='student' && !empty($invite['student_id']))execute_sql($pdo,'UPDATE '.table($config,'students').' SET identity_id=?,updated_at=? WHERE id=? AND tenant_id=?',[$identityId,jisshi_now(),(int)$invite['student_id'],$tenantId]);
        if($invite['role']==='parent' && !empty($invite['student_id']))execute_sql($pdo,'UPDATE '.table($config,'guardians').' SET identity_id=?,status=\'active\',updated_at=? WHERE tenant_id=? AND student_id=? AND person_id=?',[$identityId,jisshi_now(),$tenantId,(int)$invite['student_id'],(int)$invite['person_id']]);
        execute_sql($pdo,'UPDATE '.table($config,'invitations').' SET identity_id=?,status=\'accepted\',accepted_at=?,updated_at=? WHERE id=?',[$identityId,jisshi_now(),jisshi_now(),(int)$invite['id']]);
        audit($pdo,$config,$tenantId,$identityId,'invitation_accepted',$invite['role']);
        $pdo->commit();
        session_regenerate_id(true);rotate_csrf();
        $_SESSION['identity_id']=$identityId;$_SESSION['authenticated_at']=time();$_SESSION['last_activity']=time();$_SESSION['context_mode']='tenant';unset($_SESSION['membership_id']);
        flash('Account attivato. Benvenuto in Jisshi.');
        jisshi_redirect('?page=dashboard');
    }catch(\App\Exceptions\JisshiValidationException $e){
        if($pdo->inTransaction())$pdo->rollBack();
        activation_page($pdo,$config,$e->getMessage());exit;
    }
}


function pwa_png(int $size,bool $maskable): string {
    $raw='';$pad=(int)($size*($maskable?0.2:0.1));
    for($y=0;$y<$size;$y++){$raw.="\0";for($x=0;$x<$size;$x++){
        $inSquare=$x>=$pad&&$x<$size-$pad&&$y>=$pad&&$y<$size-$pad;
        $u=$x/$size;$v=$y/$size;
        $isJ=($u>=0.58&&$u<=0.72&&$v>=0.28&&$v<=0.68)||($u>=0.36&&$u<=0.72&&$v>=0.62&&$v<=0.76)||($u>=0.36&&$u<=0.5&&$v>=0.5&&$v<=0.76);
        $raw.=$isJ?"\xff\xff\xff":($inSquare?"\x25\x63\xeb":"\x10\x1c\x2e");
    }}
    $chunk=function(string $type,string $data): string { return pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data)); };
    return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',$size,$size,8,2,0,0,0)).$chunk('IDAT',gzcompress($raw,9)).$chunk('IEND','');
}
