<?php
declare(strict_types=1);
/* Kernel dominio: routing applicativo legacy preservato dietro controller Laravel. */
function jisshi_run(): void {
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
ini_set('session.cookie_httponly','1');
session_start([
    'cookie_httponly'=>true,
    'cookie_samesite'=>'Lax',
    'cookie_secure'=>is_https(),
    'use_strict_mode'=>true,
    'use_only_cookies'=>true,
]);
security_headers();
if(!empty($_SESSION['identity_id'])){
    $nowTs=time();
    if((isset($_SESSION['last_activity']) && $nowTs-(int)$_SESSION['last_activity']>1800)
        || (isset($_SESSION['authenticated_at']) && $nowTs-(int)$_SESSION['authenticated_at']>43200)){
        $_SESSION=[]; session_destroy(); session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','cookie_secure'=>is_https(),'use_strict_mode'=>true,'use_only_cookies'=>true]);
        flash('Sessione scaduta. Accedi di nuovo.','error');
    } else {
        $_SESSION['last_activity']=$nowTs;
        if(empty($_SESSION['authenticated_at']))$_SESSION['authenticated_at']=$nowTs;
    }
}


$route=(string)($_GET['route']??'');
if($route==='manifest'){
    header('Content-Type: application/manifest+json; charset=utf-8');header('Cache-Control: public, max-age=3600');
    echo json_encode(['name'=>'Jisshi','short_name'=>'Jisshi','description'=>'Registro elettronico e servizi scolastici multi-scuola','id'=>'./?page=dashboard','start_url'=>'./?page=dashboard','scope'=>'./','display'=>'standalone','orientation'=>'any','background_color'=>'#f3f5f8','theme_color'=>'#101c2e','lang'=>'it','icons'=>[
      ['src'=>'?route=pwa_icon&size=192','sizes'=>'192x192','type'=>'image/png','purpose'=>'any'],
      ['src'=>'?route=pwa_icon&size=512','sizes'=>'512x512','type'=>'image/png','purpose'=>'any'],
      ['src'=>'?route=pwa_icon&size=512&maskable=1','sizes'=>'512x512','type'=>'image/png','purpose'=>'maskable'],
      ['src'=>'public/assets/icons/icon.svg','sizes'=>'any','type'=>'image/svg+xml','purpose'=>'any'],
    ],'shortcuts'=>[
      ['name'=>'Oggi','url'=>'./?page=dashboard','icons'=>[['src'=>'?route=pwa_icon&size=192','sizes'=>'192x192']]],
      ['name'=>'Gestioni','url'=>'./?page=modules','icons'=>[['src'=>'?route=pwa_icon&size=192','sizes'=>'192x192']]],
      ['name'=>'Sicurezza','url'=>'./?page=security','icons'=>[['src'=>'?route=pwa_icon&size=192','sizes'=>'192x192']]],
    ]],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}
if($route==='pwa_icon'){
    $size=in_array((int)($_GET['size']??192),[180,192,512],true)?(int)$_GET['size']:192;$maskable=!empty($_GET['maskable']);
    header('Content-Type: image/png');header('Cache-Control: public, max-age=604800, immutable');echo pwa_png($size,$maskable);exit;
}
if($route==='offline'){
    header('Content-Type: text/html; charset=utf-8');header('Cache-Control: public, max-age=3600');
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline · Jisshi</title><link href="public/assets/css/jisshi.css?v='.JISSHI_VERSION.'" rel="stylesheet"></head><body><main class="install-wrap" id="contenuto"><section class="card panel"><div class="brand"><span class="mark" aria-hidden="true">J</span><span>Jisshi</span></div><h1>Sei offline</h1><p class="lead">Per proteggere i dati scolastici, Jisshi non memorizza pagine autenticate nella cache. Controlla la connessione e riprova.</p><p><a class="btn primary" href="?page=dashboard">Riprova</a></p></section></main></body></html>';exit;
}
if($route==='sw.js'){
    header('Content-Type: application/javascript; charset=utf-8');header('Cache-Control: no-cache');header('Service-Worker-Allowed: ./');
    $assets=['?route=offline','public/assets/css/jisshi.css?v='.JISSHI_VERSION,'public/assets/js/jisshi.js?v='.JISSHI_VERSION,'public/assets/vendor/bootstrap/css/bootstrap.min.css?v='.JISSHI_VERSION,'public/assets/vendor/bootstrap/js/bootstrap.bundle.min.js?v='.JISSHI_VERSION,'public/assets/vendor/bootstrap-icons/bootstrap-icons.svg?v='.JISSHI_VERSION,'public/assets/icons/icon.svg'];
    echo 'const VERSION='.json_encode(JISSHI_VERSION).';const CACHE="jisshi-static-"+VERSION;const ASSETS='.json_encode($assets).';'
      .'self.addEventListener("install",e=>{e.waitUntil(caches.open(CACHE).then(c=>c.addAll(ASSETS)).then(()=>self.skipWaiting()))});'
      .'self.addEventListener("activate",e=>{e.waitUntil(caches.keys().then(keys=>Promise.all(keys.filter(k=>k.startsWith("jisshi-static-")&&k!==CACHE).map(k=>caches.delete(k)))).then(()=>self.clients.claim()))});'
      .'self.addEventListener("message",e=>{if(e.data&&e.data.type==="SKIP_WAITING")self.skipWaiting()});'
      .'self.addEventListener("fetch",e=>{const req=e.request;if(req.method!=="GET")return;const url=new URL(req.url);if(url.origin!==self.location.origin)return;'
      .'if(req.mode==="navigate"){e.respondWith(fetch(req).catch(()=>caches.match("?route=offline")));return;}'
      .'const isStatic=url.pathname.includes("/public/assets/")||url.searchParams.get("route")==="offline";if(!isStatic)return;'
      .'e.respondWith(caches.match(req).then(hit=>hit||fetch(req).then(res=>{if(res.ok){const copy=res.clone();caches.open(CACHE).then(c=>c.put(req,copy));}return res;})))});'
      .'self.addEventListener("push",e=>{let title="Jisshi";let body="Hai un aggiornamento da verificare.";try{const data=e.data?e.data.json():{};if(data.title)title=String(data.title).slice(0,80);if(data.body)body=String(data.body).slice(0,160);}catch(_){}e.waitUntil(self.registration.showNotification(title,{body,icon:"?route=pwa_icon&size=192",badge:"?route=pwa_icon&size=192",data:{url:"?page=dashboard"}}))});'
      .'self.addEventListener("notificationclick",e=>{e.notification.close();e.waitUntil(clients.matchAll({type:"window",includeUncontrolled:true}).then(list=>{for(const c of list){if("focus" in c)return c.focus();}return clients.openWindow("?page=dashboard");}))});';
    exit;
}

$config=jisshi_config();
if(!$config){
    if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='install') handle_install();
    installer_page(); exit;
}

try{$pdo=db($config);}catch(Throwable $e){
    http_response_code(503);
    layout('Database non raggiungibile','<div class="install-wrap"><section class="card panel"><h2>Database non raggiungibile</h2><p class="lead">Controlla i dati MySQL nel pannello del tuo hosting e riprova.</p></section></div>');
    exit;
}
create_schema($pdo,$config);

if(in_array($route,['webauthn_register_options','webauthn_register_verify','webauthn_login_options','webauthn_login_verify','push_subscribe'],true)){
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');
    try{
        if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')throw new \App\Exceptions\JisshiValidationException('Metodo non consentito.');
        if(!hash_equals(jisshi_csrf_token(),(string)($_SERVER['HTTP_X_CSRF_TOKEN']??''))){http_response_code(419);echo json_encode(['ok'=>false,'error'=>'Sessione scaduta.']);exit;}
        $input=json_decode((string)file_get_contents('php://input'),true);if(!is_array($input))$input=[];
        if(impersonation_state()&&in_array($route,['webauthn_register_options','webauthn_register_verify','push_subscribe'],true))throw new \App\Exceptions\JisshiValidationException('Operazione account bloccata durante l’impersonificazione.');
        if($route==='webauthn_register_options'){
            if(empty($_SESSION['identity_id'])){http_response_code(401);echo json_encode(['ok'=>false,'error'=>'Accesso richiesto.']);exit;}
            $identity=fetch_one($pdo,'SELECT id,email,name,status FROM '.table($config,'identities').' WHERE id=?',[(int)$_SESSION['identity_id']]);if(!$identity)throw new \App\Exceptions\JisshiValidationException('Account non trovato.');
            $existing=fetch_all($pdo,'SELECT credential_id,user_handle FROM '.table($config,'webauthn_credentials').' WHERE identity_id=? AND revoked_at IS NULL',[(int)$identity['id']]);
            $handle=$existing[0]['user_handle']??b64url_encode(random_bytes(32));$_SESSION['webauthn_user_handle']=$handle;
            $challenge=b64url_encode(random_bytes(32));$_SESSION['webauthn_challenge']=$challenge;$_SESSION['webauthn_challenge_at']=time();
            echo json_encode(['ok'=>true,'challenge'=>$challenge,'rp'=>['name'=>'Jisshi','id'=>request_rp_id()],'user'=>['id'=>$handle,'name'=>$identity['email'],'displayName'=>$identity['name']],'pubKeyCredParams'=>[['type'=>'public-key','alg'=>-7],['type'=>'public-key','alg'=>-257]],'timeout'=>120000,'attestation'=>'none','authenticatorSelection'=>['residentKey'=>'preferred','requireResidentKey'=>false,'userVerification'=>'preferred'],'excludeCredentials'=>array_map(fn($r)=>['type'=>'public-key','id'=>$r['credential_id']],$existing)]);exit;
        }
        if($route==='webauthn_register_verify'){
            if(empty($_SESSION['identity_id'])||empty($_SESSION['webauthn_challenge'])||time()-(int)($_SESSION['webauthn_challenge_at']??0)>300)throw new \App\Exceptions\JisshiValidationException('Registrazione passkey scaduta.');
            $clientData=b64url_decode((string)($input['clientDataJSON']??''));webauthn_verify_client_data($clientData,'webauthn.create',(string)$_SESSION['webauthn_challenge']);
            $attestation=cbor_decode(b64url_decode((string)($input['attestationObject']??'')));
            if(!is_array($attestation)||($attestation['fmt']??'')!=='none'||empty($attestation['authData']))throw new \App\Exceptions\JisshiValidationException('Attestazione passkey non supportata.');
            $parsed=webauthn_parse_auth_data((string)$attestation['authData']);if(empty($parsed['credential_id'])||empty($parsed['public_key_pem']))throw new \App\Exceptions\JisshiValidationException('Credenziale passkey incompleta.');
            $credentialId=b64url_encode((string)$parsed['credential_id']);
            execute_sql($pdo,'INSERT INTO '.table($config,'webauthn_credentials').' (identity_id,credential_id,user_handle,public_key_pem,algorithm,sign_count,device_label,created_at) VALUES (?,?,?,?,?,?,?,?)',[(int)$_SESSION['identity_id'],$credentialId,(string)($_SESSION['webauthn_user_handle']??b64url_encode(random_bytes(32))),$parsed['public_key_pem'],$parsed['algorithm'],$parsed['sign_count'],mb_substr(trim((string)($input['label']??'Passkey'))?:'Passkey',0,120),jisshi_now()]);
            unset($_SESSION['webauthn_challenge'],$_SESSION['webauthn_challenge_at'],$_SESSION['webauthn_user_handle']);
            audit($pdo,$config,null,(int)$_SESSION['identity_id'],'passkey_registered','');echo json_encode(['ok'=>true]);exit;
        }
        if($route==='webauthn_login_options'){
            $challenge=b64url_encode(random_bytes(32));$_SESSION['webauthn_challenge']=$challenge;$_SESSION['webauthn_challenge_at']=time();
            echo json_encode(['ok'=>true,'challenge'=>$challenge,'rpId'=>request_rp_id(),'timeout'=>120000,'userVerification'=>'preferred','allowCredentials'=>[]]);exit;
        }
        if($route==='webauthn_login_verify'){
            if(empty($_SESSION['webauthn_challenge'])||time()-(int)($_SESSION['webauthn_challenge_at']??0)>300)throw new \App\Exceptions\JisshiValidationException('Accesso passkey scaduto.');
            $credentialId=(string)($input['credentialId']??'');
            $credential=fetch_one($pdo,'SELECT * FROM '.table($config,'webauthn_credentials').' WHERE credential_id=? AND revoked_at IS NULL',[$credentialId]);
            if(!$credential)throw new \App\Exceptions\JisshiValidationException('Passkey non riconosciuta.');
            $clientData=b64url_decode((string)($input['clientDataJSON']??''));webauthn_verify_client_data($clientData,'webauthn.get',(string)$_SESSION['webauthn_challenge']);
            $authData=b64url_decode((string)($input['authenticatorData']??''));$parsed=webauthn_parse_auth_data($authData);
            $signature=b64url_decode((string)($input['signature']??''));
            if(openssl_verify($authData.hash('sha256',$clientData,true),$signature,(string)$credential['public_key_pem'],OPENSSL_ALGO_SHA256)!==1)throw new \App\Exceptions\JisshiValidationException('Firma passkey non valida.');
            if((int)$parsed['sign_count']>0&&(int)$credential['sign_count']>0&&(int)$parsed['sign_count']<=(int)$credential['sign_count'])throw new \App\Exceptions\JisshiValidationException('Contatore passkey non valido.');
            $identity=fetch_one($pdo,'SELECT * FROM '.table($config,'identities').' WHERE id=? AND status=\'active\'',[(int)$credential['identity_id']]);if(!$identity)throw new \App\Exceptions\JisshiValidationException('Account non attivo.');
            execute_sql($pdo,'UPDATE '.table($config,'webauthn_credentials').' SET sign_count=?,last_used_at=? WHERE id=?',[(int)$parsed['sign_count'],jisshi_now(),(int)$credential['id']]);
            unset($_SESSION['webauthn_challenge'],$_SESSION['webauthn_challenge_at']);
            session_regenerate_id(true);rotate_csrf();$_SESSION['identity_id']=(int)$identity['id'];$_SESSION['authenticated_at']=time();$_SESSION['last_activity']=time();$_SESSION['session_record_id']=identity_session_record($pdo,$config,(int)$identity['id']);
            unset($_SESSION['membership_id'],$_SESSION['platform_tenant_id'],$_SESSION['impersonation'],$_SESSION['superadmin_context']);$isSuper=is_superadmin($pdo,$config,(int)$identity['id']);$_SESSION['context_mode']=$isSuper?'platform':'tenant';
            audit($pdo,$config,null,(int)$identity['id'],'passkey_login','');echo json_encode(['ok'=>true,'redirect'=>$isSuper?'?page=platform':'?page=dashboard']);exit;
        }
        if($route==='push_subscribe'){
            if(empty($_SESSION['identity_id'])){http_response_code(401);echo json_encode(['ok'=>false,'error'=>'Accesso richiesto.']);exit;}
            $endpoint=trim((string)($input['endpoint']??''));$p256dh=trim((string)($input['p256dh']??''));$auth=trim((string)($input['auth']??''));
            if(!str_starts_with($endpoint,'https://')||strlen($endpoint)>2000||$p256dh===''||$auth==='')throw new \App\Exceptions\JisshiValidationException('Sottoscrizione push non valida.');
            execute_sql($pdo,'INSERT INTO '.table($config,'push_subscriptions').' (identity_id,endpoint_hash,endpoint,p256dh,auth,device_label,created_at,last_seen_at) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE identity_id=VALUES(identity_id),p256dh=VALUES(p256dh),auth=VALUES(auth),last_seen_at=VALUES(last_seen_at),revoked_at=NULL',[(int)$_SESSION['identity_id'],hash('sha256',$endpoint),$endpoint,mb_substr($p256dh,0,255),mb_substr($auth,0,255),mb_substr(trim((string)($input['label']??'Dispositivo'))?:'Dispositivo',0,120),jisshi_now(),jisshi_now()]);
            audit($pdo,$config,null,(int)$_SESSION['identity_id'],'push_subscribed','');echo json_encode(['ok'=>true]);exit;
        }
    }catch(\App\Exceptions\JisshiValidationException $e){http_response_code(422);echo json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);exit;}
    catch(Throwable $e){error_log('Jisshi identity route failed: '.get_class($e));http_response_code(500);echo json_encode(['ok'=>false,'error'=>'Operazione non riuscita.']);exit;}
}
if($route==='api_openapi'){
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: public, max-age=3600');
    echo json_encode(['openapi'=>'3.1.0','info'=>['title'=>'Jisshi API','version'=>'1.0.0','description'=>'API sola lettura vincolata al tenant del token.'],'servers'=>[['url'=>'./']],'paths'=>[
      '/?route=api_v1_modules'=>['get'=>['summary'=>'Elenca record gestionali','parameters'=>[['name'=>'route','in'=>'query','required'=>true,'schema'=>['const'=>'api_v1_modules']],['name'=>'module','in'=>'query','schema'=>['type'=>'string']],['name'=>'status','in'=>'query','schema'=>['type'=>'string']],['name'=>'record_type','in'=>'query','schema'=>['type'=>'string']],['name'=>'q','in'=>'query','schema'=>['type'=>'string']],['name'=>'page','in'=>'query','schema'=>['type'=>'integer','minimum'=>1]],['name'=>'per_page','in'=>'query','schema'=>['type'=>'integer','minimum'=>1,'maximum'=>100]]],'security'=>[['bearerAuth'=>['read']]],'responses'=>['200'=>['description'=>'Record e paginazione'],'401'=>['description'=>'Token assente, scaduto o revocato'],'403'=>['description'=>'Scope insufficiente'],'429'=>['description'=>'Limite richieste superato']]]],
      '/?route=api_v1_reports'=>['get'=>['summary'=>'Report aggregati per area e stato','parameters'=>[['name'=>'route','in'=>'query','required'=>true,'schema'=>['const'=>'api_v1_reports']]],'security'=>[['bearerAuth'=>['reports']]],'responses'=>['200'=>['description'=>'Aggregati'],'401'=>['description'=>'Token assente, scaduto o revocato'],'403'=>['description'=>'Scope insufficiente'],'429'=>['description'=>'Limite richieste superato']]]],
    ],'components'=>['securitySchemes'=>['bearerAuth'=>['type'=>'http','scheme'=>'bearer']]]],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);exit;
}
if(in_array($route,['api_modules','api_v1_modules','api_v1_reports'],true)){
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){header('Content-Type: application/json; charset=utf-8');http_response_code(405);header('Allow: GET');echo json_encode(['ok'=>false,'error'=>'method_not_allowed']);exit;}
    $token=api_authenticate($pdo,$config,$route==='api_v1_reports'?'reports':'read');$tenantId=(int)$token['tenant_id'];
    if($route==='api_v1_reports'){
        $rows=array_map(fn($r)=>['module'=>$r['module'],'status'=>$r['status'],'records'=>(int)$r['records'],'amount_cents'=>(int)$r['amount_cents'],'next_due'=>$r['next_due']],report_aggregates($pdo,$config,$tenantId));
        echo json_encode(['ok'=>true,'api_version'=>'v1','tenant_id'=>$tenantId,'aggregates'=>$rows],JSON_UNESCAPED_UNICODE);exit;
    }
    $page=max(1,(int)($_GET['page']??1));$perPage=max(1,min(100,(int)($_GET['per_page']??50)));$offset=($page-1)*$perPage;
    $where='tenant_id=?';$params=[$tenantId];$defs=module_definitions();
    if(isset($defs[(string)($_GET['module']??'')])){$where.=' AND module=?';$params[]=(string)$_GET['module'];}
    if(trim((string)($_GET['status']??''))!==''){$where.=' AND status=?';$params[]=mb_substr(trim((string)$_GET['status']),0,40);}
    if(trim((string)($_GET['record_type']??''))!==''){$where.=' AND record_type=?';$params[]=mb_substr(trim((string)$_GET['record_type']),0,80);}
    if(trim((string)($_GET['q']??''))!==''){$where.=' AND search_name LIKE ?';$params[]='%'.like_escape(normalize_search((string)$_GET['q'])).'%';}
    $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'module_records').' WHERE '.$where,$params)['c']??0);
    $rows=fetch_all($pdo,'SELECT id,module,record_type,title,status,visibility,due_date,amount_cents,quantity,unit,reference_code,created_at,updated_at FROM '.table($config,'module_records').' WHERE '.$where.' ORDER BY created_at DESC,id DESC LIMIT '.$perPage.' OFFSET '.$offset,$params);
    foreach($rows as &$r){$r['id']=(int)$r['id'];$r['amount_cents']=$r['amount_cents']===null?null:(int)$r['amount_cents'];}unset($r);
    echo json_encode(['ok'=>true,'api_version'=>'v1','tenant_id'=>$tenantId,'records'=>$rows,'pagination'=>['page'=>$page,'per_page'=>$perPage,'total'=>$total,'pages'=>max(1,(int)ceil($total/$perPage))]],JSON_UNESCAPED_UNICODE);exit;
}
if($route==='maintenance'){
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');header('Content-Type: application/json');echo json_encode(['ok'=>false,'error'=>'method_not_allowed']);exit;}
    $provided=(string)($_SERVER['HTTP_X_JISSHI_CRON']??'');
    $expected=(string)($config['cron_token']??'');
    if(strlen($expected)<32||!hash_equals($expected,$provided)){http_response_code(403);header('Content-Type: application/json');echo json_encode(['ok'=>false,'error'=>'forbidden']);exit;}
    $result=process_jobs($pdo,$config,50,20,true);
    header('Content-Type: application/json');echo json_encode(['ok'=>true]+$result);exit;
}

$demoEnabled=false;
try{
    $demoEnabled=setting($pdo,$config,'demo_enabled')==='1'
        && (int)$pdo->query('SELECT COUNT(*) FROM '.table($config,'tenants')." WHERE is_demo=1 AND status='active'")->fetchColumn()>0;
}catch(Throwable){}
if((string)($_GET['page']??'')==='reset'){
    if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='reset_password')handle_reset_password($pdo,$config);
    reset_password_page($pdo,$config);exit;
}
if((string)($_GET['page']??'')==='activate'){
    if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='activate_invite')handle_activation($pdo,$config);
    activation_page($pdo,$config);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='login'){
    require_csrf();
    $email=strtolower(trim((string)($_POST['email']??'')));
    $password=(string)($_POST['password']??'');
    $identifierHash=hash('sha256',$email);
    $ipHash=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'));
    $since=date('Y-m-d H:i:s',time()-900);
    $byId=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'login_attempts').' WHERE identifier_hash=? AND success=0 AND attempted_at>=?',[$identifierHash,$since])['c']??0);
    $byIp=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'login_attempts').' WHERE ip_hash=? AND success=0 AND attempted_at>=?',[$ipHash,$since])['c']??0);
    if($byId>=8||$byIp>=30){
        http_response_code(429); header('Retry-After: 900');
        login_page('Troppi tentativi. Riprova tra 15 minuti.',$demoEnabled); exit;
    }
    $identity=filter_var($email,FILTER_VALIDATE_EMAIL) ? fetch_one($pdo,'SELECT * FROM '.table($config,'identities').' WHERE email=?',[$email]) : null;
    $hash=$identity ? (string)$identity['password_hash'] : '$2y$10$0j2TUCvQO3HOb9v/ELkt/esZHPRjlyoyfezPq2K8oii6IV9BngUim';
    $ok=$identity && (($identity['status']??'active')==='active') && strlen($password)<=200 && password_verify($password,$hash);
    if($ok){
        $mfa=mfa_secret($pdo,$config,(int)$identity['id']);
        if($mfa&&$mfa['enabled']){
            $counter=totp_verify_counter($mfa['secret'],(string)($_POST['mfa_code']??''));
            $totpOk=$counter!==null&&($mfa['last_counter']===null||$counter>$mfa['last_counter']);
            if($totpOk)execute_sql($pdo,'UPDATE '.table($config,'identity_mfa').' SET last_counter=?,updated_at=? WHERE identity_id=?',[$counter,jisshi_now(),(int)$identity['id']]);
            elseif(!recovery_code_consume($pdo,$config,(int)$identity['id'],(string)($_POST['mfa_code']??''))){
                execute_sql($pdo,'INSERT INTO '.table($config,'login_attempts').' (identifier_hash,ip_hash,success,attempted_at) VALUES (?,?,0,?)',[$identifierHash,$ipHash,jisshi_now()]);
                audit($pdo,$config,null,(int)$identity['id'],'login_mfa_failed','');
                login_page('Codice MFA mancante o non valido.',$demoEnabled);exit;
            }
        }
    }
    execute_sql($pdo,'INSERT INTO '.table($config,'login_attempts').' (identifier_hash,ip_hash,success,attempted_at) VALUES (?,?,?,?)',[$identifierHash,$ipHash,$ok?1:0,jisshi_now()]);
    execute_sql($pdo,'DELETE FROM '.table($config,'login_attempts').' WHERE attempted_at<?',[date('Y-m-d H:i:s',time()-86400)]);
    if($ok){
        if(password_needs_rehash((string)$identity['password_hash'],PASSWORD_DEFAULT)){
            execute_sql($pdo,'UPDATE '.table($config,'identities').' SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),(int)$identity['id']]);
        }
        session_regenerate_id(true); rotate_csrf();
        $_SESSION['identity_id']=(int)$identity['id'];
        $_SESSION['authenticated_at']=time(); $_SESSION['last_activity']=time(); $_SESSION['session_record_id']=identity_session_record($pdo,$config,(int)$identity['id']);
        unset($_SESSION['membership_id'],$_SESSION['platform_tenant_id'],$_SESSION['impersonation'],$_SESSION['superadmin_context']);
        $superadmin=is_superadmin($pdo,$config,(int)$identity['id']);
        $_SESSION['context_mode']=$superadmin?'platform':'tenant';
        audit($pdo,$config,null,(int)$identity['id'],'login','');
        jisshi_redirect($superadmin?'?page=platform':'?page=dashboard');
    }
    audit($pdo,$config,null,null,'login_failed','');
    login_page('Email o password non corrette.',$demoEnabled);exit;
}

$actorUser=current_user($pdo,$config);
if(!$actorUser){login_page('',$demoEnabled);exit;}
$actorSuperadmin=is_superadmin($pdo,$config,(int)$actorUser['id']);
if(impersonation_state()&&impersonation_expired()){end_impersonation($pdo,$config,'expired');flash('Impersonificazione scaduta e terminata automaticamente.','error');jisshi_redirect('?page=platform&view=users');}
if(impersonation_state()){
    $imp=impersonation_state();
    if(!$actorSuperadmin||(int)$imp['actor_id']!==(int)$actorUser['id']){unset($_SESSION['impersonation']);flash('Sessione di impersonificazione non valida.','error');jisshi_redirect('?page=platform');}
    $targetUser=fetch_one($pdo,'SELECT id,email,name,status FROM '.table($config,'identities').' WHERE id=? AND status=\'active\'',[(int)$imp['target_id']]);
    if(!$targetUser){end_impersonation($pdo,$config,'target_unavailable');flash('Utente impersonato non più disponibile.','error');jisshi_redirect('?page=platform&view=users');}
    $user=$targetUser;
} else $user=$actorUser;
$superadmin=$actorSuperadmin;
$memberships=memberships($pdo,$config,(int)$user['id']);
$context=null;
if(impersonation_state()){foreach($memberships as $m)if((int)$m['id']===(int)impersonation_state()['membership_id'])$context=$m; if(!$context){end_impersonation($pdo,$config,'membership_unavailable');flash('Membership impersonata non più disponibile.','error');jisshi_redirect('?page=platform&view=users');}}
elseif($actorSuperadmin&&($_SESSION['context_mode']??'')==='superadmin_tenant')$context=superadmin_tenant_context($pdo,$config,$actorUser,true);
if(!$context&&!impersonation_state())$context=current_context($memberships);
$page=(string)($_GET['page']??(($actorSuperadmin&&!impersonation_state())?'platform':'dashboard'));
$platformMode=$actorSuperadmin && !impersonation_state() && (($_SESSION['context_mode']??'')==='platform' || $page==='platform' || !$context);
if($page==='platform' && (!$actorSuperadmin || impersonation_state())){
    http_response_code(403);
    layout('Permesso negato','<div class="install-wrap"><section class="card panel"><h2>Area riservata al superadmin</h2><p class="lead">Solo il superadmin può gestire scuole, demo e piattaforma. Durante l’impersonificazione l’area piattaforma è bloccata.</p></section></div>',$user,$memberships,$context,false,false);
    exit;
}
if($platformMode && ($_SESSION['context_mode']??'')!=='superadmin_tenant') $_SESSION['context_mode']='platform';

opportunistic_maintenance($pdo,$config);

if($route==='reference_progress'){
    require_superadmin($pdo,$config,$user);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf();
    $datasetCode=strtoupper(trim((string)($_POST['dataset_code']??'')));
    $mode=(string)($_POST['mode']??'');
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');
    try{
        $updateAll=reference_update_all_state($pdo,$config);
        if($mode==='all'||($updateAll['status']??'')==='running'){
            $state=reference_update_all_loop($pdo,$config,(int)$user['id'],12);
            $payload=reference_update_all_payload($state);
            $currentMeta=!empty($state['current'])?reference_meta((string)$state['current']):null;
            echo json_encode(['ok'=>true,'update_all'=>$payload,'current'=>($currentMeta?reference_progress_payload($currentMeta):null)],JSON_UNESCAPED_UNICODE);exit;
        }
        if(!isset(reference_catalog_definitions()[$datasetCode]))throw new \App\Exceptions\JisshiValidationException('Dataset non riconosciuto.');
        $meta=reference_process_loop($pdo,$config,$datasetCode,(int)$user['id'],12);
        if(($meta['phase']??'')==='ready'&&reference_update_mode($pdo,$config)==='auto')reference_apply_staged($pdo,$config,$datasetCode,(int)$user['id']);
        echo json_encode(reference_progress_payload($meta),JSON_UNESCAPED_UNICODE);exit;
    }catch(Throwable $e){http_response_code(422);echo json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);exit;}
}
if($route==='reference_export'){
    require_superadmin($pdo,$config,$user);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf();
    [$where,$params,$filters]=reference_record_filters($_POST);
    $rows=fetch_all($pdo,'SELECT e.code,e.name,e.parent_code,e.entry_type,e.level_code,e.school_type,e.municipality,e.municipality_code,e.province,e.region,e.address,e.postal_code,e.study_track,e.is_primary_site,s.code source_code,s.version source_version,s.license,s.checksum FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE '.implode(' AND ',$where).' ORDER BY e.code LIMIT 5000',$params);
    audit($pdo,$config,null,(int)$user['id'],'reference_exported',(string)count($rows));
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-riferimenti-ministeriali.csv"');
    $out=fopen('php://output','w');
    fputcsv($out,['codice','denominazione','codice_istituto_principale','tipo_record','ordine','tipologia','comune','codice_comune','provincia','regione','indirizzo','cap','indirizzo_opzione','sede_principale','fonte','versione_fonte','licenza','checksum_fonte'],';');
    foreach($rows as $r)fputcsv($out,array_map('csv_safe',[$r['code'],$r['name'],$r['parent_code'],$r['entry_type'],$r['level_code'],$r['school_type'],$r['municipality'],$r['municipality_code'],$r['province'],$r['region'],$r['address'],$r['postal_code'],$r['study_track'],$r['is_primary_site'],$r['source_code'],$r['source_version'],$r['license'],$r['checksum']]),';');
    fclose($out);exit;
}
if($route==='tenant_backup_export'){
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf();$tenantId=(int)($_POST['tenant_id']??0);
    $allowed=$superadmin||($context&&(int)$context['tenant_id']===$tenantId&&$context['role']==='admin');
    if(!$allowed){http_response_code(403);exit('Backup tenant non autorizzato.');}
    $payload=tenant_backup_data($pdo,$config,$tenantId);$pass=(string)($_POST['passphrase']??'');
    if($pass!=='')$payload=tenant_backup_encrypt($payload,$pass);
    backup_run_record($pdo,$config,$tenantId,'tenant','export',tenant_backup_decrypt($payload,$pass),(int)$user['id'],$pass!=='');audit($pdo,$config,$tenantId,(int)$user['id'],'tenant_backup_exported',$pass!==''?'encrypted':'plain');
    header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-tenant-'.$tenantId.'-backup-'.date('Ymd-His').'.json"');
    echo json_encode($payload,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);exit;
}
if($route==='backup'){
    require_superadmin($pdo,$config,$user);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf();$payload=platform_backup_data($pdo,$config);$pass=(string)($_POST['passphrase']??'');if($pass!=='')$payload=tenant_backup_encrypt($payload,$pass);
    backup_run_record($pdo,$config,null,'platform','export',tenant_backup_decrypt($payload,$pass),(int)$user['id'],$pass!=='');audit($pdo,$config,null,(int)$user['id'],'platform_backup_downloaded',$pass!==''?'encrypted':'plain');
    header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-platform-backup-'.date('Ymd-His').'.json"');
    echo json_encode($payload,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);exit;
}

if($route==='export_students'){
    require_manage($context);
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf(); audit($pdo,$config,(int)$context['tenant_id'],(int)$user['id'],'students_exported',''); audit_context_action($pdo,$config,$user,$context,'export_students');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="jisshi-studenti.csv"');
    $out=fopen('php://output','w');fputcsv($out,['nome','cognome','classe','plesso','anno_scolastico','codice','data_nascita','stato'],';');
    foreach(fetch_all($pdo,'SELECT s.first_name,s.last_name,c.name class_name,cp.name campus_name,y.label year_label,s.code,s.birth_date,s.status FROM '.table($config,'students').' s LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id LEFT JOIN '.table($config,'campuses').' cp ON cp.id=c.campus_id AND cp.tenant_id=c.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=c.academic_year_id AND y.tenant_id=c.tenant_id WHERE s.tenant_id=? ORDER BY s.last_name,s.first_name',[(int)$context['tenant_id']]) as $row)
        fputcsv($out,array_map('csv_safe',[$row['first_name'],$row['last_name'],$row['class_name'],$row['campus_name'],$row['year_label'],$row['code'],$row['birth_date'],$row['status']]),';');
    fclose($out);exit;
}

if($route==='export_users'){
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf(); if(impersonation_state()){http_response_code(403);exit('Export utenti bloccato durante l’impersonificazione.');}
    $global=$platformMode&&$actorSuperadmin; $tenantFilter=$global?(int)($_POST['tenant_id']??0):(int)($context['tenant_id']??0);
    if(!$global){if(!$context) {http_response_code(403);exit('Export non autorizzato.');} require_manage($context);}
    $role=(string)($_POST['role']??'');$where='1=1';$params=[];
    if($tenantFilter){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'memberships').' mf WHERE mf.identity_id=i.id AND mf.tenant_id=?)';$params[]=$tenantFilter;}
    if(in_array($role,['admin','secretary','teacher','parent','student'],true)){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'memberships').' mf WHERE mf.identity_id=i.id AND mf.role=?'.($tenantFilter?' AND mf.tenant_id=?':'').')';$params[]=$role;if($tenantFilter)$params[]=$tenantFilter;}
    $rows=fetch_all($pdo,'SELECT i.name,i.email,i.status,(SELECT GROUP_CONCAT(DISTINCT CONCAT(t.code,\':\',m.role) ORDER BY t.code,m.role SEPARATOR \'; \') FROM '.table($config,'memberships').' m JOIN '.table($config,'tenants').' t ON t.id=m.tenant_id WHERE m.identity_id=i.id'.($tenantFilter?' AND m.tenant_id='.(int)$tenantFilter:'').') memberships FROM '.table($config,'identities').' i WHERE '.$where.' ORDER BY i.name,i.email LIMIT 5000',$params);
    audit($pdo,$config,$tenantFilter?:null,(int)$actorUser['id'],'users_exported',(string)count($rows)); audit_context_action($pdo,$config,$actorUser,$context,'export_users');
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-utenti.csv"');header('Cache-Control: private, no-store');
    $out=fopen('php://output','w');fputcsv($out,['nome','email','stato_account','scuole_ruoli'],';');
    foreach($rows as $r)fputcsv($out,array_map('csv_safe',[$r['name'],$r['email'],$r['status'],$r['memberships']]),';');
    fclose($out);exit;
}

if($route==='module_attachment'){
    if(!$context){http_response_code(403);exit('Documento non autorizzato.');}
    $a=fetch_one($pdo,'SELECT * FROM '.table($config,'module_attachments').' WHERE tenant_id=? AND id=?',[(int)$context['tenant_id'],(int)($_GET['id']??0)]);
    if(!$a){http_response_code(404);exit('Documento non trovato.');}
    $record=module_record_for_user($pdo,$config,$user,$context,(int)$a['record_id']);
    if(!$record||($a['classification']==='restricted'&&!can_manage_module($context,(string)$record['module']))){http_response_code(403);exit('Documento non autorizzato.');}
    $path=module_attachment_dir().'/'.basename((string)$a['stored_name']);
    if(!is_file($path)||!hash_equals((string)$a['sha256'],hash_file('sha256',$path))){http_response_code(410);exit('Documento non disponibile o checksum non valido.');}
    audit($pdo,$config,(int)$context['tenant_id'],(int)$user['id'],'module_attachment_downloaded',(string)$record['module']);
    header('Content-Type: '.$a['mime_type']);header('Content-Length: '.filesize($path));header('Content-Disposition: attachment; filename="'.str_replace('"','',basename((string)$a['original_name'])).'"');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');readfile($path);exit;
}

if($route==='export_module_record'){
    if(!$context){http_response_code(403);exit('Export non autorizzato.');}
    $record=module_record_for_user($pdo,$config,$user,$context,(int)($_GET['record_id']??0));
    if(!$record){http_response_code(404);exit('Record non disponibile.');}
    $rows=fetch_all($pdo,'SELECT * FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? ORDER BY COALESCE(due_date,"9999-12-31"),id',[(int)$context['tenant_id'],(int)$record['id']]);
    audit($pdo,$config,(int)$context['tenant_id'],(int)$user['id'],'module_record_exported',(string)$record['module'].':'.count($rows));
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-gestione-'.(int)$record['id'].'-elementi.csv"');header('Cache-Control: private, no-store');
    $out=fopen('php://output','w');fputcsv($out,['modulo','tipo_record','titolo_record','stato_record','tipo_elemento','titolo_elemento','stato_elemento','inizio','fine','scadenza','importo_euro','quantita','unita','riferimento'],';');
    foreach($rows as $r)fputcsv($out,array_map('csv_safe',[$record['module'],$record['record_type'],$record['title'],$record['status'],$r['item_type'],$r['title'],$r['status'],$r['starts_at'],$r['ends_at'],$r['due_date'],$r['amount_cents']!==null?number_format(((int)$r['amount_cents'])/100,2,'.',''):'',$r['quantity'],$r['unit'],$r['reference_code']]),';');
    fclose($out);exit;
}
if($route==='diagnostics'){
    require_superadmin($pdo,$config,$user);
    $extensions=[];foreach(['pdo_mysql','mbstring','openssl','json','fileinfo','zip','curl'] as $e)$extensions[$e]=extension_loaded($e);
    $storage=JISSHI_ROOT.'/jisshi-storage';
    $data=['generated_at'=>jisshi_now(),'version'=>JISSHI_VERSION,'php_version'=>PHP_VERSION,'https'=>is_https(),'extensions'=>$extensions,'storage_writable'=>is_dir($storage)&&is_writable($storage),'cron_mode'=>setting($pdo,$config,'cron_mode')?:($config['cron_mode']??'none'),'last_maintenance'=>setting($pdo,$config,'last_maintenance'),'libraries'=>['bootstrap'=>'5.3.9','bootstrap_icons'=>'1.13.2','external_assets'=>false],'limits'=>['penetration_test'=>'external_evidence_required','real_hosting'=>'external_evidence_required','accreditations'=>'external_evidence_required']];
    audit($pdo,$config,null,(int)$user['id'],'diagnostics_exported',JISSHI_VERSION);
    header('Content-Type: application/json; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-diagnostica.json"');header('Cache-Control: private, no-store');
    echo json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);exit;
}
if($route==='export_modules'){
    if(!$context||!in_array($context['role'],['admin','secretary','teacher'],true)){http_response_code(403);exit('Export non autorizzato.');}
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit('Metodo non consentito.');}
    require_csrf();$module=(string)($_POST['module']??'');$defs=module_definitions();
    $rows=fetch_all($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=?'.(isset($defs[$module])?' AND module=?':'').' ORDER BY module,created_at DESC LIMIT 5000',isset($defs[$module])?[(int)$context['tenant_id'],$module]:[(int)$context['tenant_id']]);
    $rows=array_values(array_filter($rows,fn($r)=>can_manage_module($context,(string)$r['module'])));
    audit($pdo,$config,(int)$context['tenant_id'],(int)$user['id'],'modules_exported',(string)count($rows));
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="jisshi-gestioni.csv"');
    $out=fopen('php://output','w');fputcsv($out,['modulo','tipo','titolo','stato','visibilita','inizio','fine','scadenza','importo_euro','quantita','unita','riferimento','conservazione_fino_a','creato'],';');
    foreach($rows as $r)fputcsv($out,array_map('csv_safe',[$r['module'],$r['record_type'],$r['title'],$r['status'],$r['visibility'],$r['starts_at'],$r['ends_at'],$r['due_date'],$r['amount_cents']!==null?number_format(((int)$r['amount_cents'])/100,2,'.',''):'',$r['quantity'],$r['unit'],$r['reference_code'],$r['retention_until'],$r['created_at']]),';');
    fclose($out);exit;
}


if($_SERVER['REQUEST_METHOD']==='POST'){
    $postedAction=(string)($_POST['action']??'');
    $platformActions=['create_school','update_school','create_tenant_campus','set_tenant_primary_campus','check_app_update','snooze_app_update','set_reference_update_mode','check_reference_updates','update_reference','pause_reference','cancel_reference','retry_reference','update_all_references','pause_all_references','cancel_all_references','apply_reference_update','rollback_reference','install_demo','remove_demo','run_maintenance','set_cron_mode','set_automation','save_integration','test_integration','set_backup_policy','verify_backup','preview_platform_backup','confirm_platform_tenant_restore','preview_tenant_backup','confirm_tenant_backup','restore_backup','import_reference','platform_invite_user','user_identity_status','platform_membership_status','user_disable_mfa','user_revoke_passkey','bulk_users','start_impersonation'];
    if(impersonation_state() && in_array($postedAction,$platformActions,true) && $postedAction!=='stop_impersonation'){http_response_code(403);exit('Azione piattaforma bloccata durante l’impersonificazione.');}
    if(in_array($postedAction,$platformActions,true) || $platformMode){
        handle_platform_action($pdo,$config,$actorUser);
    }
    if(!$context){
        require_csrf();
        if($postedAction==='logout') handle_platform_action($pdo,$config,$actorUser);
        http_response_code(403); exit('Nessuna scuola attiva collegata al tuo account.');
    }
    handle_action($pdo,$config,$user,$context);
}

if($platformMode){
    layout('Piattaforma',platform_page($pdo,$config,$actorUser),$actorUser,memberships($pdo,$config,(int)$actorUser['id']),null,true,true,platform_tenants($pdo,$config));
    exit;
}
if(!$context){
    $hasMemberships=count($memberships)>0;
    $title=$hasMemberships?'Scuola non attiva':'Nessuna scuola collegata';
    $text=$hasMemberships?'La scuola collegata al tuo account è sospesa o archiviata. Contatta l’amministratore della scuola.':'Chiedi alla segreteria di collegare il tuo account.';
    layout($title,'<div class="install-wrap"><section class="card panel"><h2>'.h($title).'</h2><p class="lead">'.h($text).'</p><form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="logout"><button class="btn secondary">Esci</button></form></section></div>',$user,$memberships,null,false,$superadmin);
    exit;
}

if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&(impersonation_state()||!empty($context['superadmin_context'])))audit_context_action($pdo,$config,$actorUser,$context,'view:'.$page);
$body=match($page){
    'classes'=>classes_page($pdo,$config,$context),
    'people'=>people_page($pdo,$config,$user,$context),
    'lessons'=>lessons_page($pdo,$config,$user,$context),
    'grades'=>grades_page($pdo,$config,$user,$context),
    'communications'=>communications_page($pdo,$config,$user,$context),
    'colloqui'=>colloqui_page($pdo,$config,$user,$context),
    'modules'=>modules_page($pdo,$config,$user,$context),
    'search'=>search_page($pdo,$config,$user,$context),
    'security'=>security_page($pdo,$config,$user,$context),
    'admin'=>admin_page($pdo,$config,$user,$context),
    default=>dashboard_page($pdo,$config,$user,$context),
};
$pageTitles=['dashboard'=>'Oggi','classes'=>'Classi e plessi','people'=>'Anagrafiche','lessons'=>'Registro elettronico','grades'=>'Valutazioni','communications'=>'Comunicazioni','colloqui'=>'Colloqui','modules'=>'Gestioni scolastiche','search'=>'Ricerca','security'=>'Sicurezza account','admin'=>'Gestione scuola'];
layout($pageTitles[$page]??'Oggi',$body,$user,$memberships,$context,false,$superadmin&&!impersonation_state(),($superadmin&&!impersonation_state())?platform_tenants($pdo,$config):[]);


}
