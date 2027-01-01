<?php
declare(strict_types=1);
/* Modulo dominio Jisshi eseguito dal runtime Laravel. */
function totp_code(string $secret,int $time): string { $key='';$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$buffer=0;$bits=0;foreach(str_split(strtoupper($secret)) as $c){$pos=strpos($alphabet,$c);if($pos===false)continue;$buffer=($buffer<<5)|$pos;$bits+=5;if($bits>=8){$bits-=8;$key.=chr(($buffer>>$bits)&255);}}$counter=pack('J',intdiv($time,30));$hash=hash_hmac('sha1',$counter,$key,true);$offset=ord($hash[19])&15;$code=((ord($hash[$offset])&127)<<24)|((ord($hash[$offset+1])&255)<<16)|((ord($hash[$offset+2])&255)<<8)|(ord($hash[$offset+3])&255);return str_pad((string)($code%1000000),6,'0',STR_PAD_LEFT); }
function totp_verify_counter(string $secret,string $code): ?int { $code=trim($code);foreach([-30,0,30] as $d){$t=time()+$d;if(hash_equals(totp_code($secret,$t),$code))return intdiv($t,30);}return null; }
function totp_verify(string $secret,string $code): bool { return totp_verify_counter($secret,$code)!==null; }
function require_current_password(PDO $pdo,array $config,int $identityId): void {
    $identity=fetch_one($pdo,'SELECT password_hash FROM '.table($config,'identities').' WHERE id=?',[$identityId]);
    if(!$identity||!password_verify((string)($_POST['current_password']??''),(string)$identity['password_hash']))throw new \App\Exceptions\JisshiValidationException('Password attuale non corretta.');
}
function mfa_secret(PDO $pdo,array $config,int $identityId): ?array { $row=fetch_one($pdo,'SELECT * FROM '.table($config,'identity_mfa').' WHERE identity_id=?',[$identityId]);if(!$row)return null;$data=json_decode((string)$row['secret_encrypted'],true);$plain=is_array($data)?openssl_decrypt(base64_decode((string)$data['ciphertext']),'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,base64_decode((string)$data['iv']),base64_decode((string)$data['tag'])):false;return ['secret'=>$plain===false?'':$plain,'enabled'=>(int)$row['enabled'],'last_counter'=>isset($row['last_counter'])&&$row['last_counter']!==null?(int)$row['last_counter']:null]; }
function b64url_encode(string $bin): string { return rtrim(strtr(base64_encode($bin),'+/','-_'),'='); }
function b64url_decode(string $value): string { $value=strtr($value,'-_','+/');$pad=strlen($value)%4;if($pad)$value.=str_repeat('=',4-$pad);$out=base64_decode($value,true);if($out===false)throw new \App\Exceptions\JisshiValidationException('Codifica non valida.');return $out; }
function request_origin(): string { $host=(string)($_SERVER['HTTP_HOST']??'localhost');return (is_https()?'https':'http').'://'.$host; }
function request_rp_id(): string { return preg_replace('/:\d+$/','',(string)($_SERVER['HTTP_HOST']??'localhost')); }
function cbor_decode(string $bin,int &$offset=0): mixed {
 if($offset>=strlen($bin))throw new \App\Exceptions\JisshiValidationException('CBOR non valido.');
 $first=ord($bin[$offset++]);$major=$first>>5;$minor=$first&31;
 $read=function(int $n)use($bin,&$offset): int { if($offset+$n>strlen($bin))throw new \App\Exceptions\JisshiValidationException('CBOR non valido.');$v=0;for($i=0;$i<$n;$i++)$v=($v<<8)|ord($bin[$offset++]);return $v; };
 $length=match(true){$minor<24=>$minor,$minor===24=>$read(1),$minor===25=>$read(2),$minor===26=>$read(4),$minor===27=>$read(8),default=>throw new \App\Exceptions\JisshiValidationException('CBOR non supportato.')};
 if($major===0)return $length;
 if($major===1)return -1-$length;
 if($major===2||$major===3){if($offset+$length>strlen($bin))throw new \App\Exceptions\JisshiValidationException('CBOR non valido.');$v=substr($bin,$offset,$length);$offset+=$length;return $v;}
 if($major===4){$a=[];for($i=0;$i<$length;$i++)$a[]=cbor_decode($bin,$offset);return $a;}
 if($major===5){$a=[];for($i=0;$i<$length;$i++){$k=cbor_decode($bin,$offset);$a[$k]=cbor_decode($bin,$offset);}return $a;}
 if($major===7){if($minor===20)return false;if($minor===21)return true;if($minor===22)return null;return $length;}
 throw new \App\Exceptions\JisshiValidationException('CBOR non supportato.');
}
function der_length(int $len): string { if($len<128)return chr($len);$b='';while($len>0){$b=chr($len&255).$b;$len>>=8;}return chr(128|strlen($b)).$b; }
function der_tlv(int $tag,string $value): string { return chr($tag).der_length(strlen($value)).$value; }
function der_integer(string $bin): string { $bin=ltrim($bin,"\0");if($bin===''||(ord($bin[0])&128))$bin="\0".$bin;return der_tlv(2,$bin); }
function cose_key_to_pem(array $key): string {
 $kty=(int)($key[1]??0);$alg=(int)($key[3]??0);
 if($kty===2&&$alg===-7){$x=(string)($key[-2]??'');$y=(string)($key[-3]??'');if(strlen($x)!==32||strlen($y)!==32)throw new \App\Exceptions\JisshiValidationException('Chiave passkey EC non valida.');
  $algId=der_tlv(0x30,der_tlv(6,"\x2a\x86\x48\xce\x3d\x02\x01").der_tlv(6,"\x2a\x86\x48\xce\x3d\x03\x01\x07"));
  $spki=der_tlv(0x30,$algId.der_tlv(3,"\0\x04".$x.$y));}
 elseif($kty===3&&$alg===-257){$n=(string)($key[-1]??'');$e=(string)($key[-2]??'');if($n===''||$e==='')throw new \App\Exceptions\JisshiValidationException('Chiave passkey RSA non valida.');
  $algId=der_tlv(0x30,der_tlv(6,"\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01").der_tlv(5,''));
  $rsa=der_tlv(0x30,der_integer($n).der_integer($e));$spki=der_tlv(0x30,$algId.der_tlv(3,"\0".$rsa));}
 else throw new \App\Exceptions\JisshiValidationException('Algoritmo passkey non supportato: usare ES256 o RS256.');
 return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki),64,"\n")."-----END PUBLIC KEY-----\n";
}
function webauthn_parse_auth_data(string $authData): array {
 if(strlen($authData)<37)throw new \App\Exceptions\JisshiValidationException('Dati autenticatore non validi.');
 $rpHash=substr($authData,0,32);$flags=ord($authData[32]);$signCount=unpack('N',substr($authData,33,4))[1];
 if(!hash_equals(hash('sha256',request_rp_id(),true),$rpHash))throw new \App\Exceptions\JisshiValidationException('Passkey non valida per questo dominio.');
 if(!($flags&1))throw new \App\Exceptions\JisshiValidationException('Presenza utente passkey non verificata.');
 $result=['flags'=>$flags,'sign_count'=>$signCount,'credential_id'=>null,'public_key_pem'=>null,'algorithm'=>null];
 if($flags&64){if(strlen($authData)<55)throw new \App\Exceptions\JisshiValidationException('Dati registrazione passkey non validi.');$credLen=unpack('n',substr($authData,53,2))[1];$offset=55;
  if($offset+$credLen>strlen($authData))throw new \App\Exceptions\JisshiValidationException('Credenziale passkey non valida.');
  $result['credential_id']=substr($authData,$offset,$credLen);$offset+=$credLen;$key=cbor_decode($authData,$offset);
  if(!is_array($key))throw new \App\Exceptions\JisshiValidationException('Chiave passkey non valida.');
  $result['public_key_pem']=cose_key_to_pem($key);$result['algorithm']=(int)($key[3]??0);}
 return $result;
}
function webauthn_verify_client_data(string $json,string $type,string $challenge): void {
 $data=json_decode($json,true);if(!is_array($data)||($data['type']??'')!==$type)throw new \App\Exceptions\JisshiValidationException('Risposta passkey non valida.');
 if(!hash_equals($challenge,(string)($data['challenge']??'')))throw new \App\Exceptions\JisshiValidationException('Sfida passkey scaduta o non valida.');
 if(($data['origin']??'')!==request_origin())throw new \App\Exceptions\JisshiValidationException('Origine passkey non valida.');
}
function identity_session_record(PDO $pdo,array $config,int $identityId): int {
 $ua=(string)($_SERVER['HTTP_USER_AGENT']??'');$label=preg_match('/iPhone|iPad/',$ua)?'Dispositivo Apple':(preg_match('/Android/',$ua)?'Dispositivo Android':(preg_match('/Windows/',$ua)?'Computer Windows':(preg_match('/Macintosh/',$ua)?'Computer Mac':'Browser')));
 execute_sql($pdo,'INSERT INTO '.table($config,'identity_sessions').' (identity_id,session_hash,device_label,ip_hash,user_agent_hash,created_at,last_seen_at) VALUES (?,?,?,?,?,?,?)',[$identityId,hash('sha256',session_id()),$label,hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'')),hash('sha256',$ua),jisshi_now(),jisshi_now()]);
 return (int)$pdo->lastInsertId();
}
function recovery_code_consume(PDO $pdo,array $config,int $identityId,string $code): bool {
 $normalized=strtoupper(preg_replace('/[^A-Z0-9]/','',$code));if(strlen($normalized)<10)return false;
 $row=fetch_one($pdo,'SELECT id FROM '.table($config,'identity_recovery_codes').' WHERE identity_id=? AND code_hash=? AND used_at IS NULL',[$identityId,hash('sha256',$normalized)]);
 if(!$row)return false;execute_sql($pdo,'UPDATE '.table($config,'identity_recovery_codes').' SET used_at=? WHERE id=?',[jisshi_now(),(int)$row['id']]);return true;
}
function vapid_public_key(PDO $pdo,array $config): string {
 $public=setting($pdo,$config,'vapid_public_key');if($public)return $public;
 $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);if(!$key)return '';
 $details=openssl_pkey_get_details($key);$x=str_pad($details['ec']['x'],32,"\0",STR_PAD_LEFT);$y=str_pad($details['ec']['y'],32,"\0",STR_PAD_LEFT);$public=b64url_encode("\x04".$x.$y);
 openssl_pkey_export($key,$private);$iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($private,'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,$iv,$tag);
 setting($pdo,$config,'vapid_public_key',$public);setting($pdo,$config,'vapid_private_key_encrypted',json_encode(['iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)]));
 return $public;
}
function security_page(PDO $pdo,array $config,array $user,array $context): string {
 $mfa=mfa_secret($pdo,$config,(int)$user['id']);$pending=(string)($_SESSION['mfa_pending_secret']??'');
 $body=page_header($context,'Sicurezza account','Identità, dispositivi e accessibilità · '.$context['tenant_name']);
 if(impersonation_state())$body.='<div class="alert error" role="alert"><strong>Impersonificazione attiva.</strong> Cambio password, MFA, passkey, codici di recupero e revoca sessioni sono bloccati.</div>';
 $body.='<nav class="subnav" aria-label="Sezioni sicurezza"><a href="#mfa">MFA</a><a href="#passkey">Passkey</a><a href="#recupero">Recupero</a><a href="#sessioni">Sessioni</a><a href="#notifiche">Notifiche</a><a href="#accessibilita">Accessibilità</a></nav>';
 $body.='<section class="section" id="mfa"><h2>Autenticazione a più fattori</h2><p>Stato: <strong>'.($mfa&&$mfa['enabled']?'MFA TOTP attiva':'MFA TOTP non attiva').'</strong>. Il segreto è cifrato e il codice è richiesto al login.</p>';
 if($pending)$body.='<div class="alert info">Segreto TOTP da inserire nell’app autenticatore: <code>'.h($pending).'</code><form method="post" class="inline-form mt-3">'.jisshi_csrf_field().'<input type="hidden" name="action" value="enable_mfa"><label>Password attuale<input type="password" name="current_password" required autocomplete="current-password"></label><label>Codice a 6 cifre<input name="mfa_code" required pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code"></label><button class="btn primary">Attiva MFA</button></form></div>';
 $body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="setup_mfa"><label>Password attuale<input type="password" name="current_password" required autocomplete="current-password"></label><button class="btn secondary">Genera segreto MFA</button></form>';
 if($mfa&&$mfa['enabled'])$body.=' <form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="disable_mfa"><label>Password attuale<input type="password" name="current_password" required autocomplete="current-password"></label><label>Codice MFA<input name="mfa_code" required pattern="[0-9]{6}" autocomplete="one-time-code"></label><button class="btn danger">Disattiva MFA</button></form>';
 $body.='</section>';
 $passkeys=fetch_all($pdo,'SELECT * FROM '.table($config,'webauthn_credentials').' WHERE identity_id=? AND revoked_at IS NULL ORDER BY created_at DESC',[(int)$user['id']]);
 $body.='<section class="section" id="passkey"><h2>Passkey / WebAuthn</h2><p>Accesso con biometria o PIN del dispositivo, senza password. Richiede browser compatibile e contesto sicuro HTTPS, salvo ambiente locale di test. La chiave privata resta sul dispositivo.</p><div class="table-wrap"><table><thead><tr><th>Dispositivo</th><th>Creata</th><th>Ultimo uso</th><th>Azione</th></tr></thead><tbody>';
 foreach($passkeys as $pk)$body.='<tr><td>'.h($pk['device_label']).'</td><td>'.h($pk['created_at']).'</td><td>'.h($pk['last_used_at']??'—').'</td><td><form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="revoke_passkey"><input type="hidden" name="credential_id" value="'.(int)$pk['id'].'"><button class="btn danger">Revoca</button></form></td></tr>';
 if(!$passkeys)$body.='<tr><td colspan="4">Nessuna passkey registrata.</td></tr>';
 $body.='</tbody></table></div><div class="inline-form mt-3"><label>Nome dispositivo<input id="passkey-label" value="Dispositivo personale" maxlength="120"></label><button class="btn primary" type="button" data-passkey-register data-csrf="'.h(jisshi_csrf_token()).'">Registra passkey</button></div><p class="muted" data-passkey-status role="status" aria-live="polite"></p></section>';
 $recoveryCount=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'identity_recovery_codes').' WHERE identity_id=? AND used_at IS NULL',[(int)$user['id']])['c']??0);
 $body.='<section class="section" id="recupero"><h2>Codici di recupero</h2><p>Codici monouso disponibili: <strong>'.$recoveryCount.'</strong>. Conserva i codici fuori dal dispositivo. Generarne di nuovi invalida i precedenti.</p>';
 if(!empty($_SESSION['recovery_codes_once'])){$body.='<div class="alert info"><strong>Codici da conservare ora:</strong><br><code>'.h(implode(' · ',$_SESSION['recovery_codes_once'])).'</code></div>';unset($_SESSION['recovery_codes_once']);}
 $body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="generate_recovery_codes"><label>Password attuale<input type="password" name="current_password" required autocomplete="current-password"></label><button class="btn secondary">Genera 10 codici</button></form><p class="muted">Al login, se MFA è attiva, un codice di recupero può sostituire il codice TOTP una sola volta. Per password dimenticata senza codici, la segreteria può emettere un nuovo invito monouso dopo verifica identità.</p></section>';
 $sessions=fetch_all($pdo,'SELECT * FROM '.table($config,'identity_sessions').' WHERE identity_id=? AND revoked_at IS NULL ORDER BY last_seen_at DESC LIMIT 20',[(int)$user['id']]);
 $body.='<section class="section" id="sessioni"><h2>Sessioni e dispositivi</h2><div class="table-wrap"><table><thead><tr><th>Dispositivo</th><th>Accesso</th><th>Ultima attività</th><th>Azione</th></tr></thead><tbody>';
 foreach($sessions as $sess){$current=hash_equals((string)$sess['session_hash'],hash('sha256',session_id()));$body.='<tr><td>'.h($sess['device_label']).($current?' <span class="pill">Questa sessione</span>':'').'</td><td>'.h($sess['created_at']).'</td><td>'.h($sess['last_seen_at']).'</td><td>'.($current?'':'<form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="revoke_session"><input type="hidden" name="session_id" value="'.(int)$sess['id'].'"><button class="btn danger">Revoca</button></form>').'</td></tr>';}
 if(!$sessions)$body.='<tr><td colspan="4">Nessuna sessione registrata.</td></tr>';
 $body.='</tbody></table></div><form method="post" class="mt-3">'.jisshi_csrf_field().'<input type="hidden" name="action" value="revoke_other_sessions"><button class="btn secondary">Revoca tutte le altre sessioni</button></form></section>';
 $pushCount=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'push_subscriptions').' WHERE identity_id=? AND revoked_at IS NULL',[(int)$user['id']])['c']??0);
 $body.='<section class="section" id="notifiche"><h2>App installabile e notifiche</h2><p>Installa Jisshi dal browser per accesso rapido multi-scuola. Offline sono disponibili solo interfaccia e risorse locali: dati scolastici autenticati non vengono memorizzati nella cache. Notifiche predisposte su '.$pushCount.' dispositivo/i, con testi generici senza voti, note o dati sanitari in schermata di blocco.</p><div class="action-row"><button class="btn secondary" type="button" data-install-app hidden>Installa app</button><button class="btn secondary" type="button" data-push-subscribe data-csrf="'.h(jisshi_csrf_token()).'" data-vapid="'.h(vapid_public_key($pdo,$config)).'">Attiva notifiche su questo dispositivo</button><button class="btn secondary" type="button" data-push-test>Prova notifica locale</button></div><p class="muted" data-pwa-status role="status" aria-live="polite"></p></section>';
 $body.='<section class="section" id="accessibilita"><h2>Accessibilità e tema</h2><p>Interfaccia progettata per tastiera, focus visibile, contrasto, riduzione movimento e target touch adeguati. La verifica con tecnologie assistive resta parte del processo di validazione.</p><div class="inline-form"><label>Tema<select data-theme-select><option value="auto">Sistema</option><option value="light">Chiaro</option><option value="dark">Scuro</option></select></label></div></section>';
 return $body;
}

function reference_record_filters(array $src): array {
    $f=[
        'q'=>trim((string)($src['ref_q']??'')),'source_id'=>(int)($src['ref_source_id']??0),
        'entry_type'=>in_array($src['ref_entry_type']??'',['school','study_track','subject','competition_class','municipality','province','region'],true)?$src['ref_entry_type']:'',
        'level_code'=>in_array($src['ref_level_code']??'',['infanzia','primaria','secondaria_1','secondaria_2','cpia','iefp','afam'],true)?$src['ref_level_code']:'',
        'school_type'=>in_array($src['ref_school_type']??'',['statale','paritaria','privata'],true)?$src['ref_school_type']:'',
        'region'=>trim((string)($src['ref_region']??'')),'province'=>trim((string)($src['ref_province']??'')),
        'study_track'=>trim((string)($src['ref_study_track']??'')),'primary'=>!empty($src['ref_primary'])?1:0,
        'page'=>max(1,(int)($src['ref_page']??1)),
    ];
    $where=['e.status=\'active\''];$params=[];
    if($f['source_id']>0){$where[]='e.source_id=?';$params[]=$f['source_id'];}
    else $where[]='s.status=\'active\'';
    if($f['entry_type']!==''){$where[]='e.entry_type=?';$params[]=$f['entry_type'];}
    if($f['level_code']!==''){$where[]='e.level_code=?';$params[]=$f['level_code'];}
    if($f['school_type']!==''){$where[]='e.school_type=?';$params[]=$f['school_type'];}
    if($f['region']!==''){$where[]='e.region LIKE ?';$params[]='%'.$f['region'].'%';}
    if($f['province']!==''){$where[]='e.province LIKE ?';$params[]='%'.$f['province'].'%';}
    if($f['study_track']!==''){$where[]='e.study_track LIKE ?';$params[]='%'.$f['study_track'].'%';}
    if($f['primary'])$where[]='e.is_primary_site=1';
    if($f['q']!==''){$where[]='(e.code LIKE ? OR e.search_name LIKE ?)';$params[]='%'.strtoupper($f['q']).'%';$params[]='%'.normalize_search($f['q']).'%';}
    return [$where,$params,$f];
}
function reference_browser_html(PDO $pdo,array $config): string {
    $tab=(string)($_GET['ref_tab']??'datasets');if(!in_array($tab,['datasets','records','history'],true))$tab='datasets';
    $html='<nav class="subnav" aria-label="Consultazione riferimenti">'
        .'<a href="?page=platform&view=references&ref_tab=datasets"'.($tab==='datasets'?' class="active" aria-current="page"':'').'>Dataset e importazioni</a>'
        .'<a href="?page=platform&view=references&ref_tab=records"'.($tab==='records'?' class="active" aria-current="page"':'').'>Record normalizzati</a>'
        .'<a href="?page=platform&view=references&ref_tab=history"'.($tab==='history'?' class="active" aria-current="page"':'').'>Storico e rollback</a></nav>';
    if($tab==='records'){
        [$where,$params,$f]=reference_record_filters($_GET);
        $from=' FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE '.implode(' AND ',$where);
        $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c'.$from,$params)['c']??0);
        $perPage=25;$pages=max(1,(int)ceil($total/$perPage));$page=min($f['page'],$pages);$offset=($page-1)*$perPage;
        $rows=fetch_all($pdo,'SELECT e.*,s.code source_code,s.version source_version,s.status source_status'.$from.' ORDER BY e.code,e.name LIMIT '.$perPage.' OFFSET '.$offset,$params);
        $sources=fetch_all($pdo,'SELECT id,code,version,status FROM '.table($config,'reference_sources').' ORDER BY created_at DESC LIMIT 100');
        $sourceOptions='<option value="0">Fonti attive</option>';
        foreach($sources as $src)$sourceOptions.='<option value="'.(int)$src['id'].'"'.($f['source_id']===(int)$src['id']?' selected':'').'>'.h($src['code'].' '.$src['version'].' · '.$src['status']).'</option>';
        $levelOptions='<option value="">Tutti gli ordini</option>';
        foreach(['infanzia'=>'Infanzia','primaria'=>'Primaria','secondaria_1'=>'Secondaria I grado','secondaria_2'=>'Secondaria II grado','cpia'=>'CPIA','iefp'=>'IeFP','afam'=>'AFAM'] as $k=>$v)$levelOptions.='<option value="'.$k.'"'.($f['level_code']===$k?' selected':'').'>'.$v.'</option>';
        $typeOptions='<option value="">Tutte le tipologie</option>';
        foreach(['statale'=>'Statale','paritaria'=>'Paritaria','privata'=>'Privata'] as $k=>$v)$typeOptions.='<option value="'.$k.'"'.($f['school_type']===$k?' selected':'').'>'.$v.'</option>';
        $entryOptions='<option value="">Tutti i record</option>';
        foreach(['school'=>'Istituzioni/plessi','study_track'=>'Indirizzi/opzioni','subject'=>'Materie','competition_class'=>'Classi di concorso','municipality'=>'Comuni','province'=>'Province','region'=>'Regioni'] as $k=>$v)$entryOptions.='<option value="'.$k.'"'.($f['entry_type']===$k?' selected':'').'>'.$v.'</option>';
        $html.='<h3>Record normalizzati</h3><p class="muted">Consultazione in sola lettura delle tabelle di riferimento. Nessun dato personale è presente in questi record.</p>'
            .'<form method="get"><input type="hidden" name="page" value="platform"><input type="hidden" name="view" value="references"><input type="hidden" name="ref_tab" value="records"><div class="form">'
            .'<label>Cerca codice meccanografico o denominazione<input name="ref_q" value="'.h($f['q']).'"></label>'
            .'<label>Fonte / versione<select name="ref_source_id">'.$sourceOptions.'</select></label>'
            .'<label>Tipo record<select name="ref_entry_type">'.$entryOptions.'</select></label>'
            .'<label>Ordine<select name="ref_level_code">'.$levelOptions.'</select></label>'
            .'<label>Tipologia scuola<select name="ref_school_type">'.$typeOptions.'</select></label>'
            .'<label>Regione<input name="ref_region" value="'.h($f['region']).'"></label>'
            .'<label>Provincia<input name="ref_province" value="'.h($f['province']).'"></label>'
            .'<label>Indirizzo / opzione<input name="ref_study_track" value="'.h($f['study_track']).'"></label>'
            .'<label class="checkbox"><input type="checkbox" name="ref_primary" value="1"'.($f['primary']?' checked':'').'> Solo sedi principali</label>'
            .'</div><div class="actions"><a class="btn ghost" href="?page=platform&view=references&ref_tab=records">Azzera filtri</a><button class="btn primary">Cerca</button></div></form>';
        $exportFields='';
        foreach(['ref_q','ref_source_id','ref_entry_type','ref_level_code','ref_school_type','ref_region','ref_province','ref_study_track','ref_primary'] as $k)$exportFields.='<input type="hidden" name="'.$k.'" value="'.h((string)($_GET[$k]??'')).'">';
        $html.='<form method="post" action="?route=reference_export" class="inline-form mt-3">'.jisshi_csrf_field().$exportFields.'<button class="btn secondary">Export CSV controllato (max 5.000 record, senza dati personali)</button></form>'
            .'<p class="muted mt-3">'.$total.' record · pagina '.$page.' di '.$pages.'</p>'
            .'<div class="table-wrap"><table><thead><tr><th>Codice</th><th>Denominazione</th><th>Ordine / indirizzo</th><th>Comune</th><th>Istituto principale</th><th>Fonte</th><th>Dettaglio</th></tr></thead><tbody>';
        foreach($rows as $r){
            $html.='<tr><td><code>'.h($r['code']).'</code>'.((int)$r['is_primary_site']?' <span class="badge">Sede principale</span>':'').'</td><td><strong>'.h($r['name']).'</strong><br><span class="muted">'.h(trim(($r['entry_type']??'').' · '.($r['school_type']??''))).'</span></td>'
                .'<td>'.h(trim(($r['level_code']??'').' · '.($r['study_track']??''),' ·')).'</td><td>'.h(trim(($r['municipality']??'').' '.($r['province']??'').' '.($r['region']??''))).'</td>'
                .'<td>'.h($r['parent_code']?:'—').'</td><td>'.h($r['source_code'].' '.$r['source_version']).'</td>'
                .'<td><a class="btn secondary" href="?page=platform&view=references&ref_tab=records&entry_id='.(int)$r['id'].'">Apri</a></td></tr>';
        }
        if(!$rows)$html.='<tr><td colspan="7">Nessun record corrisponde ai filtri.</td></tr>';
        $html.='</tbody></table></div>';
        $query=$_GET;unset($query['entry_id']);
        $html.='<nav class="pagination" aria-label="Pagine record">';
        if($page>1){$query['ref_page']=$page-1;$html.='<a class="btn secondary" href="?'.h(http_build_query($query)).'">Precedente</a>';}
        if($page<$pages){$query['ref_page']=$page+1;$html.='<a class="btn secondary" href="?'.h(http_build_query($query)).'">Successiva</a>';}
        $html.='</nav>';
        $entryId=(int)($_GET['entry_id']??0);
        if($entryId>0){
            $entry=fetch_one($pdo,'SELECT e.*,s.code source_code,s.name source_name,s.version source_version,s.data_date,s.license,s.checksum,s.source_url,s.format,s.status source_status FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE e.id=?',[$entryId]);
            if($entry){
                $parent=!empty($entry['parent_code'])?fetch_one($pdo,'SELECT id,code,name FROM '.table($config,'reference_entries').' WHERE source_id=? AND code=? LIMIT 1',[(int)$entry['source_id'],$entry['parent_code']]):null;
                $children=fetch_all($pdo,'SELECT id,code,name,level_code,municipality FROM '.table($config,'reference_entries').' WHERE source_id=? AND parent_code=? ORDER BY code LIMIT 100',[(int)$entry['source_id'],$entry['code']]);
                $versions=fetch_all($pdo,'SELECT e.id,s.code source_code,s.version,s.status,s.created_at FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE e.entry_type=? AND e.code=? ORDER BY s.created_at DESC LIMIT 20',[$entry['entry_type'],$entry['code']]);
                $meta=json_decode((string)($entry['metadata']??''),true);$metaHtml='';
                if(is_array($meta))foreach(array_intersect_key($meta,array_flip(['annoscolastico','areageografica','descrizionecaratteristicascuola','descrizionetipologiagradoistruzionescuola','indicazionesededirettivo','indicazionesedeomnicomprensivo','sedescolastica'])) as $k=>$v)$metaHtml.='<li><strong>'.h($k).':</strong> '.h((string)$v).'</li>';
                $html.='<article class="card panel mt-4"><h3>'.h($entry['name']).'</h3><p><code>'.h($entry['code']).'</code> · '.h($entry['entry_type']).' · '.h($entry['school_type']?:'tipologia non indicata').'</p><dl class="detail-list">'
                    .'<dt>Ordine / indirizzo</dt><dd>'.h(trim(($entry['level_code']??'').' · '.($entry['study_track']??''),' ·')?:'—').'</dd>'
                    .'<dt>Sede</dt><dd>'.h(trim(($entry['address']??'').' '.($entry['postal_code']??'').' '.($entry['municipality']??'').' '.($entry['province']??'').' '.($entry['region']??''))?:'—').'</dd>'
                    .'<dt>Codice comune</dt><dd>'.h($entry['municipality_code']?:'—').'</dd>'
                    .'<dt>Sede principale</dt><dd>'.((int)$entry['is_primary_site']?'Sì':'No').'</dd>'
                    .'<dt>Istituto principale</dt><dd>'.($parent?'<a href="?page=platform&view=references&ref_tab=records&entry_id='.(int)$parent['id'].'">'.h($parent['code'].' · '.$parent['name']).'</a>':h($entry['parent_code']?:'—')).'</dd>'
                    .'<dt>Provenienza</dt><dd>'.h($entry['source_name'].' · '.$entry['source_code'].' '.$entry['source_version'].' · '.($entry['data_date']?:'data non indicata').' · formato '.($entry['format']?:'non indicato')).'</dd>'
                    .'<dt>Licenza / checksum</dt><dd>'.h($entry['license']?:'—').' · <code>'.h($entry['checksum']).'</code></dd>'
                    .'<dt>Hash record</dt><dd><code>'.h($entry['entry_hash']?:'—').'</code></dd></dl>'
                    .($metaHtml?'<h4>Metadati ufficiali</h4><ul>'.$metaHtml.'</ul>':'');
                if($children){$html.='<h4>Plessi / record collegati ('.count($children).')</h4><ul>';foreach($children as $c)$html.='<li><a href="?page=platform&view=references&ref_tab=records&entry_id='.(int)$c['id'].'"><code>'.h($c['code']).'</code> '.h($c['name']).'</a> <span class="muted">'.h(trim(($c['level_code']??'').' · '.($c['municipality']??''),' ·')).'</span></li>';$html.='</ul>';}
                if($versions){$html.='<h4>Versioni del record</h4><ul>';foreach($versions as $v)$html.='<li><a href="?page=platform&view=references&ref_tab=records&entry_id='.(int)$v['id'].'">'.h($v['source_code'].' '.$v['version'].' · '.$v['status'].' · '.$v['created_at']).'</a></li>';$html.='</ul>';}
                $html.='</article>';
            }
        }
    }
    if($tab==='history'){
        $sources=fetch_all($pdo,'SELECT s.*,COUNT(e.id) entries FROM '.table($config,'reference_sources').' s LEFT JOIN '.table($config,'reference_entries').' e ON e.source_id=s.id GROUP BY s.id ORDER BY s.created_at DESC LIMIT 100');
        $html.='<h3>Storico importazioni e versioni</h3><div class="table-wrap"><table><thead><tr><th>Dataset</th><th>Versione / data</th><th>Stato</th><th>Record</th><th>Provenienza e licenza</th><th>Checksum</th><th>Importata</th><th>Azione</th></tr></thead><tbody>';
        foreach($sources as $src){
            $html.='<tr><td><strong>'.h($src['name']).'</strong><br><span class="muted">'.h($src['code']).'</span></td><td>'.h($src['version'].' · '.($src['data_date']?:'data non indicata')).'</td><td><span class="badge">'.h($src['status']).'</span></td><td>'.(int)$src['entries'].'</td>'
                .'<td>'.h(($src['format']?:'formato non indicato').' · '.($src['license']?:'licenza non indicata')).($src['source_url']?'<br><a href="'.h($src['source_url']).'" rel="noopener noreferrer">Origine ufficiale</a>':'').'</td>'
                .'<td><code title="'.h($src['checksum']).'">'.h(substr($src['checksum'],0,16)).'…</code></td><td>'.h($src['created_at']).'</td><td>'
                .'<a class="btn secondary" href="?page=platform&view=references&ref_tab=records&ref_source_id='.(int)$src['id'].'">Record</a>';
            if($src['status']==='archived')$html.=' <form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="rollback_reference"><input type="hidden" name="dataset_code" value="'.h($src['code']).'"><button class="btn ghost">Rollback a questa linea</button></form>';
            $html.='</td></tr>';
        }
        if(!$sources)$html.='<tr><td colspan="8">Nessuna importazione registrata.</td></tr>';
        $html.='</tbody></table></div>';
        $events=fetch_all($pdo,'SELECT action,details,created_at FROM '.table($config,'audit').' WHERE action LIKE \'reference_%\' ORDER BY created_at DESC LIMIT 50');
        $html.='<h3>Eventi importazione</h3><div class="table-wrap"><table><thead><tr><th>Quando</th><th>Evento</th><th>Dettagli</th></tr></thead><tbody>';
        foreach($events as $e)$html.='<tr><td>'.h($e['created_at']).'</td><td>'.h($e['action']).'</td><td>'.h($e['details']).'</td></tr>';
        if(!$events)$html.='<tr><td colspan="3">Nessun evento registrato.</td></tr>';
        $html.='</tbody></table></div>';
    }
    return $html;
}

function user_security_summary(PDO $pdo,array $config,int $identityId): array {
    $mfa=fetch_one($pdo,'SELECT enabled FROM '.table($config,'identity_mfa').' WHERE identity_id=?',[$identityId]);
    $passkeys=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'webauthn_credentials').' WHERE identity_id=? AND revoked_at IS NULL',[$identityId])['c']??0);
    $sessions=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'identity_sessions').' WHERE identity_id=? AND revoked_at IS NULL',[$identityId])['c']??0);
    return ['mfa'=>!empty($mfa['enabled']),'passkeys'=>$passkeys,'sessions'=>$sessions];
}
function create_reset_link(PDO $pdo,array $config,int $identityId,int $createdBy,?int $tenantId=null): string {
    $raw=token(32);
    execute_sql($pdo,'UPDATE '.table($config,'identity_reset_tokens').' SET used_at=? WHERE identity_id=? AND used_at IS NULL',[jisshi_now(),$identityId]);
    execute_sql($pdo,'INSERT INTO '.table($config,'identity_reset_tokens').' (identity_id,token_hash,created_by,expires_at,created_at) VALUES (?,?,?,?,?)',[$identityId,hash('sha256',$raw),$createdBy,date('Y-m-d H:i:s',time()+86400),jisshi_now()]);
    execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[jisshi_now(),$identityId]);
    audit($pdo,$config,$tenantId,$createdBy,'user_reset_link_created','target='.$identityId);
    $host=(string)($_SERVER['HTTP_HOST']??'localhost'); if(!preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/',$host))$host='localhost';
    return (is_https()?'https':'http').'://'.$host.($_SERVER['SCRIPT_NAME']??'/index.php').'?page=reset&token='.urlencode($raw);
}
function reset_flash_html(): string {
    if(empty($_SESSION['reset_link']))return ''; $link=(string)$_SESSION['reset_link']; unset($_SESSION['reset_link']);
    return '<div class="alert info"><strong>Link di reset sicuro monouso, valido 24 ore.</strong><br><code>'.h($link).'</code><br>Le sessioni esistenti sono state revocate. Consegnalo solo alla persona interessata; non verrà mostrato di nuovo.</div>';
}
function user_import_preview_from_upload(bool $global): array {
    if(empty($_FILES['csv']['tmp_name'])||!is_uploaded_file($_FILES['csv']['tmp_name']))throw new \App\Exceptions\JisshiValidationException('Seleziona un file CSV.');
    if((int)($_FILES['csv']['size']??0)>2*1024*1024)throw new \App\Exceptions\JisshiValidationException('File CSV troppo grande: massimo 2 MB.');
    $content=file_get_contents($_FILES['csv']['tmp_name']); if($content===false)throw new \App\Exceptions\JisshiValidationException('File CSV non leggibile.');
    $lines=preg_split('/\r\n|\r|\n/',trim($content))?:[]; if(count($lines)<2||count($lines)>1001)throw new \App\Exceptions\JisshiValidationException('CSV deve contenere intestazione e da 1 a 1.000 righe.');
    $delimiter=str_contains($lines[0],';')?';':','; $headers=array_map(fn($h)=>normalize_search(trim((string)$h)),str_getcsv($lines[0],$delimiter));
    $map=[]; foreach($headers as $i=>$h)$map[$h]=$i;
    foreach(['nome','cognome','email','ruolo'] as $required)if(!isset($map[$required]))throw new \App\Exceptions\JisshiValidationException('Intestazione CSV mancante: '.$required.'.');
    if($global&&!isset($map['codice_scuola']))throw new \App\Exceptions\JisshiValidationException('Intestazione CSV mancante: codice_scuola.');
    $rows=[];$seen=[];
    foreach(array_slice($lines,1) as $idx=>$line){if(trim($line)==='')continue;$cols=str_getcsv($line,$delimiter);$get=fn($k)=>trim((string)($cols[$map[$k]??-1]??''));
        $email=strtolower($get('email'));$role=strtolower($get('ruolo'));$role=['amministratore'=>'admin','segreteria'=>'secretary','docente'=>'teacher','genitore'=>'parent','tutore'=>'parent','studente'=>'student'][$role]??$role;
        $errors=[]; if(!filter_var($email,FILTER_VALIDATE_EMAIL))$errors[]='email non valida'; if(!in_array($role,['admin','secretary','teacher','parent','student'],true))$errors[]='ruolo non valido';
        $key=$email.'|'.$role.'|'.strtoupper($get('codice_scuola')); $duplicate=isset($seen[$key]); $seen[$key]=true;
        $rows[]=['line'=>$idx+2,'first_name'=>$get('nome'),'last_name'=>$get('cognome'),'email'=>$email,'role'=>$role,'tenant_code'=>strtoupper($get('codice_scuola')),'campus_code'=>strtoupper($get('codice_plesso')),'errors'=>$errors,'duplicate'=>$duplicate];
    }
    return $rows;
}
function users_management_html(PDO $pdo,array $config,array $user,?array $context=null): string {
    $global=$context===null; $tenant=$global?0:(int)$context['tenant_id'];
    $q=normalize_search((string)($_GET['q']??'')); $role=(string)($_GET['role']??''); $status=(string)($_GET['status']??''); $tenantFilter=$global?(int)($_GET['tenant_id']??0):$tenant; $campusFilter=(int)($_GET['campus_id']??0); $security=(string)($_GET['security']??'');
    [$page,$perPage,$offset]=pagination_params();
    $where='1=1';$params=[];
    if($tenantFilter){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'memberships').' mf WHERE mf.identity_id=i.id AND mf.tenant_id=?)';$params[]=$tenantFilter;}
    if($role!==''){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'memberships').' mf WHERE mf.identity_id=i.id AND mf.role=?'.($tenantFilter?' AND mf.tenant_id=?':'').')';$params[]=$role;if($tenantFilter)$params[]=$tenantFilter;}
    if($campusFilter){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'memberships').' mf WHERE mf.identity_id=i.id AND mf.campus_id=?'.($tenantFilter?' AND mf.tenant_id=?':'').')';$params[]=$campusFilter;if($tenantFilter)$params[]=$tenantFilter;}
    if($status!==''){$where.=' AND i.status=?';$params[]=$status;}
    if($q!==''){$where.=' AND (LOWER(i.name) LIKE ? OR LOWER(i.email) LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like);}
    if($security==='mfa')$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'identity_mfa').' mf WHERE mf.identity_id=i.id AND mf.enabled=1)';
    if($security==='no_mfa')$where.=' AND NOT EXISTS(SELECT 1 FROM '.table($config,'identity_mfa').' mf WHERE mf.identity_id=i.id AND mf.enabled=1)';
    if($security==='passkey')$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'webauthn_credentials').' w WHERE w.identity_id=i.id AND w.revoked_at IS NULL)';
    $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'identities').' i WHERE '.$where,$params)['c']??0);
    $rows=fetch_all($pdo,'SELECT i.*,(SELECT COUNT(*) FROM '.table($config,'memberships').' m WHERE m.identity_id=i.id'.($tenantFilter?' AND m.tenant_id='.(int)$tenantFilter:'').') memberships,(SELECT GROUP_CONCAT(DISTINCT m.role ORDER BY m.role SEPARATOR \', \') FROM '.table($config,'memberships').' m WHERE m.identity_id=i.id'.($tenantFilter?' AND m.tenant_id='.(int)$tenantFilter:'').') roles,(SELECT COUNT(*) FROM '.table($config,'platform_roles').' pr WHERE pr.identity_id=i.id AND pr.role=\'superadmin\') is_superadmin FROM '.table($config,'identities').' i WHERE '.$where.' ORDER BY i.name,i.email LIMIT '.$perPage.' OFFSET '.$offset,$params);
    $tenants=platform_tenants($pdo,$config);
    $campuses=$tenant?fetch_all($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE tenant_id=? ORDER BY is_primary DESC,name',[$tenant]):[];
    $basePage=$global?'platform':'people'; $baseView=$global?'users':'users';
    $body=reset_flash_html().invite_flash_html();
    $body.='<section class="section"><div class="section-heading"><div><h2>'.($global?'Utenti piattaforma':'Utenti della scuola').'</h2><p>Identità unica, membership, ruoli, plessi, sicurezza e qualità dati.</p></div><span class="pill">'.$total.' utenti</span></div>';
    $body.=filter_toolbar($basePage,'Cerca nome o email',['view'=>$baseView]);
    if($global)$body.='<label>Scuola<select name="tenant_id">'.select_options($tenants,'id','name',$tenantFilter?:null).'</select></label>';
    $body.='<label>Ruolo<select name="role"><option value="">Tutti</option>';foreach(['admin','secretary','teacher','parent','student'] as $r)$body.='<option value="'.$r.'"'.($role===$r?' selected':'').'>'.h(role_label($r)).'</option>';$body.='</select></label>';
    if(!$global)$body.='<label>Plesso<select name="campus_id">'.select_options($campuses,'id','name',$campusFilter?:null).'</select></label>';
    $body.='<label>Stato account<select name="status"><option value="">Tutti</option><option value="active"'.($status==='active'?' selected':'').'>Attivi</option><option value="suspended"'.($status==='suspended'?' selected':'').'>Sospesi</option></select></label>'
        .'<label>Sicurezza<select name="security"><option value="">Tutte</option><option value="mfa"'.($security==='mfa'?' selected':'').'>MFA attiva</option><option value="no_mfa"'.($security==='no_mfa'?' selected':'').'>Senza MFA</option><option value="passkey"'.($security==='passkey'?' selected':'').'>Con passkey</option></select></label>'
        .'<label>Per pagina<select name="per_page">';foreach([25,50,100] as $n)$body.='<option value="'.$n.'"'.($perPage===$n?' selected':'').'>'.$n.'</option>';$body.='</select></label><button class="btn secondary">Filtra</button><a class="btn ghost" href="?page='.$basePage.'&view=users">Azzera</a></form>';
    $bulkAction=$global?'bulk_users':'bulk_memberships';
    $body.='<form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="'.$bulkAction.'"><div class="table-wrap"><table><thead><tr><th scope="col">Seleziona</th><th scope="col">Utente</th><th scope="col">Ruoli</th><th scope="col">Membership</th><th scope="col">Sicurezza</th><th scope="col">Stato</th><th scope="col">Dettaglio</th></tr></thead><tbody>';
    foreach($rows as $r){$sec=user_security_summary($pdo,$config,(int)$r['id']);$roles=array_filter(array_map('trim',explode(',',(string)($r['roles']??''))));
        $body.='<tr><td><label class="sr-only" for="user-'.(int)$r['id'].'">Seleziona '.h($r['name']).'</label><input id="user-'.(int)$r['id'].'" type="checkbox" name="identity_ids[]" value="'.(int)$r['id'].'"></td><td><strong>'.h($r['name']).'</strong><br><span class="muted">'.h($r['email']).'</span>'.(!empty($r['is_superadmin'])?' <span class="badge warn">Superadmin</span>':'').'</td><td>'.h(implode(', ',array_map(fn($x)=>role_label($x),$roles))?:'—').'</td><td>'.(int)$r['memberships'].'</td><td>'.($sec['mfa']?'<span class="badge">MFA</span> ':'<span class="pill">No MFA</span> ').'<span class="pill">'.$sec['passkeys'].' passkey</span> <span class="pill">'.$sec['sessions'].' sessioni</span></td><td>'.status_badge((string)($r['status']??'active')).'</td><td><a class="btn secondary" href="?page='.$basePage.'&view=users&user_id='.(int)$r['id'].'">Apri</a></td></tr>';}
    if(!$rows)$body.='<tr><td colspan="7">'.empty_state('Nessun utente trovato','Modifica ricerca o filtri.').'</td></tr>';
    $body.='</tbody></table></div><div class="bulk-bar"><strong>Azioni sui selezionati</strong><label>Azione<select name="bulk_action">';
    if($global)$body.='<option value="activate">Attiva account</option><option value="suspend">Sospendi account</option><option value="revoke_sessions">Revoca sessioni</option>';
    else $body.='<option value="activate">Attiva ruoli in questa scuola</option><option value="suspend">Sospendi ruoli in questa scuola</option><option value="archive">Archivia ruoli in questa scuola</option><option value="revoke_sessions">Revoca sessioni</option>';
    $body.='</select></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn secondary">Applica</button></div></form>';
    $body.=pagination_html($basePage,$total,$page,$perPage,['view'=>'users','q'=>(string)($_GET['q']??''),'tenant_id'=>$tenantFilter,'role'=>$role,'status'=>$status,'campus_id'=>$campusFilter,'security'=>$security]).'</section>';
    // Invite + import/export + quality
    $body.='<section class="section"><h2>Invita utente</h2><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="'.($global?'platform_invite_user':'create_user').'">';
    if($global)$body.='<label>Scuola<select name="tenant_id" required>'.select_options(array_values(array_filter($tenants,fn($t)=>$t['status']==='active')),'id','name',null,'Seleziona scuola').'</select></label>';
    $body.='<label>Nome<input name="first_name" required></label><label>Cognome<input name="last_name" required></label><label>Email<input name="email" type="email" required></label><label>Ruolo<select name="role">';foreach(['admin','secretary','teacher','parent','student'] as $r)$body.='<option value="'.$r.'">'.h(role_label($r)).'</option>';$body.='</select></label>';
    if(!$global)$body.='<label>Ambito plesso<select name="campus_id">'.select_options($campuses,'id','name',null,'Tutta la scuola').'</select></label><label>Dal<input name="valid_from" type="date"></label><label>Al<input name="valid_to" type="date"></label>';
    $body.='</div><div class="actions"><span class="muted">Link monouso: la persona sceglie la propria password.</span><button class="btn primary">Crea invito</button></div></form></section>';
    $preview=$_SESSION[$global?'user_import_preview_global':'user_import_preview_tenant']??null;
    $body.='<section class="section"><h2>Importazione ed esportazione controllata</h2><p class="muted">CSV utenti con intestazioni <code>nome;cognome;email;ruolo'.($global?';codice_scuola':'').';codice_plesso</code>. Anteprima obbligatoria, massimo 1.000 righe e 2 MB. Export con formule neutralizzate e audit.</p>'
        .'<form method="post" enctype="multipart/form-data">'.jisshi_csrf_field().'<input type="hidden" name="action" value="import_users_preview"><label>File CSV<input type="file" name="csv" accept=".csv,text/csv" required></label><div class="actions"><span></span><button class="btn secondary">Verifica importazione</button></div></form>'
        .'<form method="post" action="?route=export_users">'.jisshi_csrf_field().($global?'<input type="hidden" name="tenant_id" value="'.$tenantFilter.'">':'').'<input type="hidden" name="role" value="'.h($role).'"><button class="btn secondary">Esporta utenti CSV</button></form>';
    if(is_array($preview)&&($global||(int)($preview['tenant_id']??0)===$tenant)){$prows=$preview['rows']??[];$errors=array_filter($prows,fn($r)=>!empty($r['errors']));$dups=array_filter($prows,fn($r)=>!empty($r['duplicate']));
        $body.='<h3>Anteprima importazione utenti</h3><p>'.count($prows).' righe · '.count($errors).' con errori · '.count($dups).' duplicati nel file.</p><div class="table-wrap"><table><thead><tr><th scope="col">Riga</th><th scope="col">Utente</th><th scope="col">Ruolo</th><th scope="col">Scuola</th><th scope="col">Esito</th></tr></thead><tbody>';
        foreach(array_slice($prows,0,100) as $r)$body.='<tr><td>'.(int)$r['line'].'</td><td>'.h(trim($r['first_name'].' '.$r['last_name']).' · '.$r['email']).'</td><td>'.h(role_label($r['role'])).'</td><td>'.h($r['tenant_code']?:($context['tenant_code']??'')).'</td><td>'.($r['errors']?'<span class="badge bad">'.h(implode('; ',$r['errors'])).'</span>':(!empty($r['duplicate'])?'<span class="badge warn">Duplicato nel file</span>':'<span class="badge">Valida</span>')).'</td></tr>';
        $body.='</tbody></table></div><form method="post"><div class="form">'.jisshi_csrf_field().'<label class="checkbox full"><input type="checkbox" name="confirm" value="1" required> Confermo l’importazione delle righe valide come inviti</label></div><div class="actions"><button class="btn ghost" name="action" value="import_users_cancel">Annulla anteprima</button><button class="btn primary" name="action" value="import_users_commit">Conferma importazione</button></div></form>';}
    $body.='</section>';
    // Quality duplicates
    $dupWhere=$global?'1=1':'tenant_id='.(int)$tenant;
    $dupPeople=fetch_all($pdo,'SELECT search_name,birth_date,COUNT(*) c,COUNT(DISTINCT tenant_id) tenants FROM '.table($config,'people').' WHERE '.$dupWhere.' AND status=\'active\' GROUP BY search_name,birth_date HAVING COUNT(*)>1 ORDER BY c DESC LIMIT 30');
    $dupIdentities=fetch_all($pdo,'SELECT LOWER(name) normalized_name,COUNT(*) c FROM '.table($config,'identities').' GROUP BY LOWER(name) HAVING COUNT(*)>1 ORDER BY c DESC LIMIT 30');
    $noMembership=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'identities').' i WHERE NOT EXISTS(SELECT 1 FROM '.table($config,'memberships').' m WHERE m.identity_id=i.id) AND NOT EXISTS(SELECT 1 FROM '.table($config,'platform_roles').' pr WHERE pr.identity_id=i.id)')['c']??0);
    $body.='<section class="section"><h2>Qualità dati e duplicati</h2><div class="quality-grid"><div class="quality-card"><strong>'.count($dupPeople).'</strong><span>Gruppi anagrafiche simili</span></div><div class="quality-card"><strong>'.count($dupIdentities).'</strong><span>Nomi identità ripetuti</span></div><div class="quality-card"><strong>'.$noMembership.'</strong><span>Identità senza membership</span></div></div>';
    if(!$dupPeople&&!$dupIdentities)$body.='<p class="muted">Nessun possibile duplicato rilevato con i controlli automatici.</p>';
    foreach($dupPeople as $d)$body.='<div class="row"><div><strong>'.h($d['search_name']).'</strong><br><span class="muted">Data nascita: '.h($d['birth_date']?:'non indicata').' · '.(int)$d['tenants'].' scuole</span></div><span class="badge warn">'.(int)$d['c'].' schede</span></div>';
    foreach($dupIdentities as $d)$body.='<div class="row"><div><strong>'.h($d['normalized_name']).'</strong><br><span class="muted">Verifica email e membership prima di eventuali unioni manuali.</span></div><span class="badge warn">'.(int)$d['c'].' identità</span></div>';
    $body.='</section>';
    $userId=(int)($_GET['user_id']??0);
    if($userId)$body.=user_detail_html($pdo,$config,$user,$context,$userId);
    return $body;
}
function user_detail_html(PDO $pdo,array $config,array $actor,?array $context,int $identityId): string {
    $global=$context===null;$tenant=$global?0:(int)$context['tenant_id'];
    $identity=fetch_one($pdo,'SELECT i.*,(SELECT COUNT(*) FROM '.table($config,'platform_roles').' pr WHERE pr.identity_id=i.id AND pr.role=\'superadmin\') is_superadmin FROM '.table($config,'identities').' i WHERE i.id=?',[$identityId]);
    if(!$identity)return '<section class="section">'.empty_state('Utente non trovato','Controlla filtri o identificativo.').'</section>';
    if(!$global&&!fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=?',[$tenant,$identityId]))return '<section class="section">'.empty_state('Utente non presente in questa scuola','Il dettaglio è limitato alla scuola selezionata.').'</section>';
    $memberships=fetch_all($pdo,'SELECT m.*,t.name tenant_name,t.code tenant_code,t.status tenant_status,cp.name campus_name FROM '.table($config,'memberships').' m JOIN '.table($config,'tenants').' t ON t.id=m.tenant_id LEFT JOIN '.table($config,'campuses').' cp ON cp.id=m.campus_id AND cp.tenant_id=m.tenant_id WHERE m.identity_id=?'.($global?'':' AND m.tenant_id='.(int)$tenant).' ORDER BY t.name,m.role',[$identityId]);
    $people=fetch_all($pdo,'SELECT p.*,t.name tenant_name FROM '.table($config,'people').' p JOIN '.table($config,'tenants').' t ON t.id=p.tenant_id WHERE p.identity_id=?'.($global?'':' AND p.tenant_id='.(int)$tenant).' ORDER BY t.name',[$identityId]);
    $classes=fetch_all($pdo,'SELECT DISTINCT c.name class_name,t.name tenant_name,a.assignment_role,s.name subject_name FROM '.table($config,'assignments').' a JOIN '.table($config,'classes').' c ON c.id=a.class_id AND c.tenant_id=a.tenant_id JOIN '.table($config,'tenants').' t ON t.id=a.tenant_id LEFT JOIN '.table($config,'subjects').' s ON s.id=a.subject_id AND s.tenant_id=a.tenant_id WHERE a.identity_id=?'.($global?'':' AND a.tenant_id='.(int)$tenant).' ORDER BY t.name,c.name',[$identityId]);
    $relations=fetch_all($pdo,'SELECT g.relation,g.status,s.first_name,s.last_name,c.name class_name,t.name tenant_name FROM '.table($config,'guardians').' g JOIN '.table($config,'students').' s ON s.id=g.student_id AND s.tenant_id=g.tenant_id JOIN '.table($config,'tenants').' t ON t.id=g.tenant_id LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE g.identity_id=?'.($global?'':' AND g.tenant_id='.(int)$tenant).' ORDER BY t.name,s.last_name,s.first_name',[$identityId]);
    $studentLinks=fetch_all($pdo,'SELECT s.first_name,s.last_name,c.name class_name,t.name tenant_name FROM '.table($config,'students').' s JOIN '.table($config,'tenants').' t ON t.id=s.tenant_id LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE s.identity_id=?'.($global?'':' AND s.tenant_id='.(int)$tenant),[$identityId]);
    $invites=fetch_all($pdo,'SELECT inv.*,t.name tenant_name FROM '.table($config,'invitations').' inv JOIN '.table($config,'tenants').' t ON t.id=inv.tenant_id WHERE (inv.identity_id=? OR inv.email=?)'.($global?'':' AND inv.tenant_id='.(int)$tenant).' ORDER BY inv.created_at DESC LIMIT 30',[$identityId,$identity['email']]);
    $sec=user_security_summary($pdo,$config,$identityId);
    $passkeys=fetch_all($pdo,'SELECT id,device_label,created_at,last_used_at FROM '.table($config,'webauthn_credentials').' WHERE identity_id=? AND revoked_at IS NULL ORDER BY created_at DESC',[$identityId]);
    $sessions=fetch_all($pdo,'SELECT id,device_label,created_at,last_seen_at FROM '.table($config,'identity_sessions').' WHERE identity_id=? AND revoked_at IS NULL ORDER BY last_seen_at DESC LIMIT 30',[$identityId]);
    $auditRows=fetch_all($pdo,'SELECT a.*,t.name tenant_name FROM '.table($config,'audit').' a LEFT JOIN '.table($config,'tenants').' t ON t.id=a.tenant_id WHERE a.identity_id=?'.($global?'':' AND a.tenant_id='.(int)$tenant).' ORDER BY a.created_at DESC LIMIT 50',[$identityId]);
    $body='<section class="section detail-card"><div class="section-heading"><div><h2>'.h($identity['name']).'</h2><p>'.h($identity['email']).(!empty($identity['is_superadmin'])?' · Superadmin':'').'</p></div>'.status_badge((string)($identity['status']??'active')).'</div>'
        .'<div class="quality-grid"><div class="quality-card"><strong>'.count($memberships).'</strong><span>Membership</span></div><div class="quality-card"><strong>'.($sec['mfa']?'Attiva':'No').'</strong><span>MFA</span></div><div class="quality-card"><strong>'.$sec['passkeys'].'</strong><span>Passkey</span></div><div class="quality-card"><strong>'.$sec['sessions'].'</strong><span>Sessioni attive</span></div></div>';
    // Actions
    $body.='<h3>Azioni account</h3><div class="action-row">';
    if($global&&empty($identity['is_superadmin'])&&(int)$identity['id']!==(int)$actor['id']){
        $next=($identity['status']??'active')==='active'?'suspended':'active';
        $body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="user_identity_status"><input type="hidden" name="identity_id" value="'.$identityId.'"><input type="hidden" name="status" value="'.$next.'"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn secondary">'.($next==='active'?'Attiva account':'Sospendi account').'</button></form>';
    }
    $body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="user_reset_link"><input type="hidden" name="identity_id" value="'.$identityId.'"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo reset e revoca sessioni</label><button class="btn secondary">Genera reset sicuro</button></form>'
        .'<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="user_revoke_sessions"><input type="hidden" name="identity_id" value="'.$identityId.'"><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn secondary">Revoca sessioni</button></form>';
    if($global&&$sec['mfa'])$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="user_disable_mfa"><input type="hidden" name="identity_id" value="'.$identityId.'"><label>Password superadmin<input type="password" name="current_password" required autocomplete="current-password"></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo disattivazione MFA</label><button class="btn danger">Disattiva MFA</button></form>';
    $body.='</div>';
    // Impersonation only superadmin global or superadmin context, never target superadmin/self
    $canImpersonate=($global||!empty($context['superadmin_context']))&&empty($identity['is_superadmin'])&&(int)$identity['id']!==(int)$actor['id'];
    if($canImpersonate){
        $activeMemberships=array_values(array_filter($memberships,fn($m)=>$m['status']==='active'&&$m['tenant_status']==='active'));
        if($activeMemberships){$body.='<h3>Impersonificazione sicura</h3><p class="muted">Durata limitata, banner persistente, audit completo. Password, MFA, passkey e azioni sensibili/distruttive restano bloccate.</p><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="start_impersonation"><label>Scuola e ruolo<select name="membership_id" required>';foreach($activeMemberships as $m)$body.='<option value="'.(int)$m['id'].'">'.h($m['tenant_name'].' · '.role_label($m['role']).' · '.($m['campus_name']?:'Tutta la scuola')).'</option>';$body.='</select></label><label>Durata<select name="duration_minutes"><option value="5">5 minuti</option><option value="15" selected>15 minuti</option><option value="30">30 minuti</option><option value="60">60 minuti</option></select></label><label class="full">Motivo obbligatorio<textarea name="reason" required minlength="10" maxlength="300" placeholder="Es. Verifica segnalazione su registro classe"></textarea></label><label>Password superadmin<input type="password" name="current_password" required autocomplete="current-password"></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo avvio impersonificazione auditata</label></div><div class="actions"><span></span><button class="btn primary">Avvia impersonificazione</button></div></form>';}
    }
    $body.='<h3>Membership, ruoli e plessi</h3><div class="table-wrap"><table><thead><tr><th scope="col">Scuola</th><th scope="col">Ruolo</th><th scope="col">Plesso</th><th scope="col">Validità</th><th scope="col">Stato</th><th scope="col">Azione</th></tr></thead><tbody>';
    foreach($memberships as $m){$body.='<tr><td><strong>'.h($m['tenant_name']).'</strong><br><span class="muted">'.h($m['tenant_code']).'</span></td><td>'.h(role_label($m['role'])).'</td><td>'.h($m['campus_name']?:'Tutta la scuola').'</td><td>'.h(trim(($m['valid_from']??'').' – '.($m['valid_to']??''))?:'—').'</td><td>'.status_badge($m['status']).'</td><td>';
        if($global)$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="platform_membership_status"><input type="hidden" name="membership_id" value="'.(int)$m['id'].'"><input type="hidden" name="identity_id" value="'.$identityId.'"><label>Stato<select name="status"><option value="active"'.($m['status']==='active'?' selected':'').'>Attivo</option><option value="suspended"'.($m['status']==='suspended'?' selected':'').'>Sospeso</option><option value="archived"'.($m['status']==='archived'?' selected':'').'>Archiviato</option></select></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn secondary">Salva</button></form>';
        else $body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_membership_status"><input type="hidden" name="membership_id" value="'.(int)$m['id'].'"><input type="hidden" name="confirm_sensitive" value="1"><label>Stato<select name="status"><option value="active"'.($m['status']==='active'?' selected':'').'>Attivo</option><option value="suspended"'.($m['status']==='suspended'?' selected':'').'>Sospeso</option><option value="archived"'.($m['status']==='archived'?' selected':'').'>Archiviato</option></select></label><button class="btn secondary">Salva</button></form>';
        $body.='</td></tr>';}
    $body.='</tbody></table></div>';
    $body.='<h3>Anagrafiche collegate</h3>'; if(!$people)$body.='<p class="muted">Nessuna anagrafica collegata.</p>'; foreach($people as $person)$body.='<div class="row"><div><strong>'.h($person['first_name'].' '.$person['last_name']).'</strong><br><span class="muted">'.h($person['tenant_name'].' · '.$person['person_type']).'</span></div>'.status_badge($person['status']).'</div>';
    $body.='<h3>Classi e assegnazioni</h3>'; if(!$classes)$body.='<p class="muted">Nessuna assegnazione classe.</p>'; foreach($classes as $c)$body.='<div class="row"><div><strong>'.h($c['class_name']).'</strong><br><span class="muted">'.h(trim($c['tenant_name'].' · '.($c['subject_name']??'').' · '.($c['assignment_role']??''))).'</span></div></div>';
    $body.='<h3>Relazioni famiglia/studente</h3>'; if(!$relations&&!$studentLinks)$body.='<p class="muted">Nessuna relazione collegata.</p>';
    foreach($relations as $r)$body.='<div class="row"><div><strong>'.h($r['first_name'].' '.$r['last_name']).'</strong><br><span class="muted">'.h(trim($r['tenant_name'].' · '.$r['relation'].' · '.($r['class_name']??''))).'</span></div>'.status_badge($r['status']).'</div>';
    foreach($studentLinks as $r)$body.='<div class="row"><div><strong>'.h($r['first_name'].' '.$r['last_name']).'</strong><br><span class="muted">'.h(trim($r['tenant_name'].' · Studente · '.($r['class_name']??''))).'</span></div></div>';
    $body.='<h3>Inviti</h3>'; if(!$invites)$body.='<p class="muted">Nessun invito registrato.</p>'; foreach($invites as $inv)$body.='<div class="row"><div><strong>'.h($inv['tenant_name'].' · '.role_label($inv['role'])).'</strong><br><span class="muted">Scadenza '.h($inv['expires_at']).'</span></div>'.status_badge($inv['status']).'</div>';
    $body.='<h3>Passkey e sessioni</h3>'; if(!$passkeys)$body.='<p class="muted">Nessuna passkey attiva.</p>';
    foreach($passkeys as $pk){$body.='<div class="row"><div><strong>'.h($pk['device_label']).'</strong><br><span class="muted">Creata '.h($pk['created_at']).' · Ultimo uso '.h($pk['last_used_at']?:'mai').'</span></div>';
        if($global)$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="user_revoke_passkey"><input type="hidden" name="identity_id" value="'.$identityId.'"><input type="hidden" name="credential_id" value="'.(int)$pk['id'].'"><label>Password superadmin<input type="password" name="current_password" required></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn danger">Revoca passkey</button></form>';
        $body.='</div>';}
    if(!$sessions)$body.='<p class="muted">Nessuna sessione attiva registrata.</p>'; foreach($sessions as $sess)$body.='<div class="row"><div><strong>'.h($sess['device_label']).'</strong><br><span class="muted">Creata '.h($sess['created_at']).' · Ultima attività '.h($sess['last_seen_at']).'</span></div></div>';
    $body.='<h3>Audit recente</h3><div class="table-wrap"><table><thead><tr><th scope="col">Quando</th><th scope="col">Scuola</th><th scope="col">Azione</th><th scope="col">Dettagli</th></tr></thead><tbody>';
    foreach($auditRows as $a)$body.='<tr><td>'.h($a['created_at']).'</td><td>'.h($a['tenant_name']?:'Piattaforma').'</td><td>'.h($a['action']).'</td><td>'.h($a['details']).'</td></tr>';
    if(!$auditRows)$body.='<tr><td colspan="4">Nessuna attività registrata.</td></tr>';
    return $body.'</tbody></table></div></section>';
}
function reset_password_page(PDO $pdo,array $config,string $error=''): void {
    $token=(string)($_GET['token']??($_POST['token']??''));
    $row=$token?fetch_one($pdo,'SELECT r.*,i.email,i.name FROM '.table($config,'identity_reset_tokens').' r JOIN '.table($config,'identities').' i ON i.id=r.identity_id WHERE r.token_hash=?',[hash('sha256',$token)]):null;
    $valid=$row&&empty($row['used_at'])&&strtotime($row['expires_at'])>=time();
    $body='<div class="auth-shell"><aside class="auth-aside"><a class="brand" href="?page=login"><span class="mark">J</span><span>Jisshi</span></a><div class="aside-copy"><p class="eyebrow">Reset sicuro</p><h2>Scegli una nuova password.</h2><p>Il link è monouso e scade dopo 24 ore.</p></div></aside><main class="auth-main"><section class="auth-panel"><div class="card"><p class="eyebrow">Account</p><h1>Reimposta password</h1>';
    if($error)$body.='<div class="alert error" role="alert">'.h($error).'</div>';
    if(!$valid)$body.='<div class="alert error">Link non valido, scaduto o già utilizzato.</div><a class="btn secondary" href="?page=login">Torna all’accesso</a>';
    else $body.='<p>Account: <strong>'.h($row['email']).'</strong></p><form method="post" class="auth-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="reset_password"><input type="hidden" name="token" value="'.h($token).'"><label>Nuova password<input name="password" type="password" minlength="12" required autocomplete="new-password"><span class="field-help">Almeno 12 caratteri, con maiuscola, minuscola, numero e simbolo.</span></label><label>Conferma password<input name="password_confirm" type="password" minlength="12" required autocomplete="new-password"></label><button class="btn primary">Salva nuova password</button></form>';
    layout('Reset password',$body.'</div></section></main></div>');
}
function handle_reset_password(PDO $pdo,array $config): void {
    require_csrf(); $token=(string)($_POST['token']??'');
    $row=fetch_one($pdo,'SELECT * FROM '.table($config,'identity_reset_tokens').' WHERE token_hash=?',[hash('sha256',$token)]);
    if(!$row||!empty($row['used_at'])||strtotime($row['expires_at'])<time()){reset_password_page($pdo,$config,'Link non valido, scaduto o già utilizzato.');exit;}
    try{$password=(string)($_POST['password']??''); if(!hash_equals($password,(string)($_POST['password_confirm']??'')))throw new \App\Exceptions\JisshiValidationException('Le password non coincidono.'); validate_password($password);
        $pdo->beginTransaction();
        execute_sql($pdo,'UPDATE '.table($config,'identities').' SET password_hash=?,status=\'active\',updated_at=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),jisshi_now(),(int)$row['identity_id']]);
        execute_sql($pdo,'UPDATE '.table($config,'identity_reset_tokens').' SET used_at=? WHERE id=?',[jisshi_now(),(int)$row['id']]);
        execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[jisshi_now(),(int)$row['identity_id']]);
        audit($pdo,$config,null,(int)$row['identity_id'],'password_reset_completed',''); $pdo->commit();
        flash('Password aggiornata. Accedi con la nuova password.'); jisshi_redirect('?page=login');
    }catch(\App\Exceptions\JisshiValidationException $e){if($pdo->inTransaction())$pdo->rollBack();reset_password_page($pdo,$config,$e->getMessage());exit;}
}

