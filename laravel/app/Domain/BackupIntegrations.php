<?php
declare(strict_types=1);
/* Modulo dominio Jisshi eseguito dal runtime Laravel. */
function backup_tables(): array {
    return ['settings','identities','platform_roles','tenants','tenant_levels','campuses','academic_years','people','memberships','classes','subjects','students','guardians','assignments','enrollments','invitations','entity_history','school_profiles','reference_sources','reference_entries','lessons','attendance','grades','assessment_periods','report_cards','report_card_items','communications','communication_reads','justifications','colloqui_slots','colloqui_bookings','module_records','module_items','module_events','module_participants','module_attachments','jobs','audit'];
}
function backup_columns(): array {
    return [
        'settings'=>['k','v'], 'identities'=>['id','email','password_hash','name','status','is_demo','created_at','updated_at'], 'platform_roles'=>['identity_id','role','created_at'],
        'tenants'=>['id','name','code','type','status','is_demo','levels','campuses','created_at','updated_at'],
        'tenant_levels'=>['tenant_id','level_code','source','status','created_at','updated_at'],
        'campuses'=>['id','tenant_id','code','name','address','city','postal_code','phone','email','reference_code','municipality_code','province','region','is_primary','status','created_at','updated_at'],
        'academic_years'=>['id','tenant_id','label','starts_on','ends_on','status','is_current','created_at','updated_at'],
        'people'=>['id','tenant_id','identity_id','first_name','last_name','birth_date','birth_place','fiscal_code_hash','email','phone','address','city','postal_code','person_type','status','search_name','created_at','updated_at'],
        'memberships'=>['id','identity_id','tenant_id','campus_id','role','label','status','valid_from','valid_to','created_at','updated_at'],
        'classes'=>['id','tenant_id','campus_id','academic_year_id','code','name','level','section','group_type','level_code','grade_year','study_track_code','study_track_name','status','capacity','coordinator_person_id','search_name','created_at','updated_at'],
        'subjects'=>['id','tenant_id','code','name','level_code','competition_class','reference_code','status','created_at','updated_at'],
        'students'=>['id','tenant_id','person_id','class_id','identity_id','code','first_name','last_name','birth_date','status','search_name','created_at','updated_at'],
        'guardians'=>['id','tenant_id','person_id','identity_id','student_id','relation','relation_type','is_primary','parental_responsibility','can_pickup','can_view_grades','can_receive_communications','emergency_priority','status','valid_from','valid_to','created_at','updated_at'],
        'assignments'=>['id','tenant_id','identity_id','person_id','campus_id','academic_year_id','class_id','subject_id','assignment_role','status','valid_from','valid_to','weekly_hours','created_at','updated_at'],
        'enrollments'=>['id','tenant_id','student_id','class_id','campus_id','academic_year_id','status','enrollment_type','valid_from','valid_to','previous_class_id','source','created_by','created_at','updated_at'],
        'invitations'=>['id','tenant_id','identity_id','person_id','student_id','email','role','campus_id','relation_type','token_hash','status','expires_at','accepted_at','created_by','created_at','updated_at'],
        'entity_history'=>['id','tenant_id','entity_type','entity_id','event','valid_from','valid_to','actor_id','details','created_at'],
        'school_profiles'=>['id','tenant_id','campus_id','level_code','school_type','years_count','sections','study_track_code','study_track_name','default_capacity','workflow','source_reference_code','inherited_from','overrides','status','created_at','updated_at'],
        'reference_sources'=>['id','code','name','source_url','license','version','data_date','checksum','status','format','etag','last_modified','record_count','imported_by','created_at'],
        'reference_entries'=>['id','source_id','entry_type','code','name','parent_code','level_code','school_type','municipality','municipality_code','province','region','address','postal_code','study_track','is_primary_site','entry_hash','metadata','search_name','status'],
        'lessons'=>['id','tenant_id','class_id','subject_id','teacher_id','lesson_date','starts_at','ends_at','topic','homework','notes','signed_at'],
        'attendance'=>['id','tenant_id','lesson_id','student_id','status','note'],
        'grades'=>['id','tenant_id','student_id','subject_id','teacher_id','grade_date','value','description','published'],
        'assessment_periods'=>['id','tenant_id','academic_year_id','name','period_type','starts_on','ends_on','status','created_at','updated_at'],
        'report_cards'=>['id','tenant_id','period_id','class_id','student_id','status','outcome','general_judgment','behavior','absences','published_at','approved_by','created_at','updated_at'],
        'report_card_items'=>['id','tenant_id','report_card_id','subject_id','proposed_value','final_value','competency','notes','created_at','updated_at'],
        'communications'=>['id','tenant_id','class_id','author_id','title','body','created_at'],
        'communication_reads'=>['communication_id','identity_id','read_at'],
        'justifications'=>['id','tenant_id','student_id','guardian_id','date_from','date_to','reason','status','created_at'],
        'colloqui_slots'=>['id','tenant_id','teacher_id','starts_at','location'],
        'colloqui_bookings'=>['id','tenant_id','slot_id','guardian_id','student_id'],'communication_reads'=>['communication_id','identity_id','read_at'],
        'module_records'=>['id','tenant_id','module','record_type','title','status','visibility','student_id','class_id','campus_id','subject_id','person_id','owner_id','starts_at','ends_at','due_date','amount_cents','quantity','unit','reference_code','details','metadata','retention_until','search_name','created_by','created_at','updated_at'],
        'module_items'=>['id','tenant_id','record_id','item_type','title','status','student_id','person_id','starts_at','ends_at','due_date','amount_cents','quantity','unit','reference_code','details','created_by','created_at','updated_at'],
        'module_events'=>['id','tenant_id','record_id','event_type','status_from','status_to','actor_id','note','metadata','created_at'],
        'module_participants'=>['id','tenant_id','record_id','identity_id','person_id','student_id','participant_role','can_view','acknowledged_at','signed_at','signature_method','created_by','created_at'],
        'module_attachments'=>['id','tenant_id','record_id','original_name','stored_name','mime_type','size_bytes','sha256','classification','version_no','retention_until','created_by','created_at'],
        'jobs'=>['id','type','payload','run_at','status','attempts','locked_until','last_error','created_at'],
        'audit'=>['id','tenant_id','identity_id','action','details','created_at'],
    ];
}
function tenant_backup_tables(): array { return ['tenants','tenant_levels','campuses','academic_years','people','memberships','classes','subjects','students','guardians','assignments','enrollments','invitations','entity_history','school_profiles','lessons','attendance','grades','assessment_periods','report_cards','report_card_items','communications','communication_reads','justifications','colloqui_slots','colloqui_bookings','module_records','module_items','module_events','module_participants','module_attachments','audit']; }

function backup_checksum(array $tables,?array $files=null): string {
    return hash('sha256',json_encode($files===null?$tables:['tables'=>$tables,'attachments_files'=>$files],JSON_UNESCAPED_UNICODE));
}
function collect_attachment_files(array $rows): array {
    $files=[];$total=0;$dir=module_attachment_dir();
    foreach($rows as $row){
        $stored=basename((string)($row['stored_name']??''));$path=$dir.'/'.$stored;
        if(!preg_match('/^[a-f0-9]{32}\.bin$/',$stored)||!is_file($path))throw new \App\Exceptions\JisshiValidationException('Allegato gestionale mancante: backup non creato per evitare archivi incompleti.');
        $content=(string)file_get_contents($path);$size=strlen($content);$total+=$size;
        if($total>20*1024*1024)throw new \App\Exceptions\JisshiValidationException('Allegati gestionali oltre 20 MB: archivio unico non creato; ridurre o archiviare gli allegati prima del backup.');
        $sha=hash('sha256',$content);
        if(!hash_equals((string)($row['sha256']??''),$sha)||(int)($row['size_bytes']??-1)!==$size)throw new \App\Exceptions\JisshiValidationException('Checksum allegato gestionale non coerente: backup non creato.');
        $files[]=['stored_name'=>$stored,'sha256'=>$sha,'size_bytes'=>$size,'content_base64'=>base64_encode($content)];
    }
    return $files;
}
function validate_attachment_files(mixed $files,?array $rows=null): array {
    if($files===null)return [];
    if(!is_array($files)||count($files)>10000)throw new \App\Exceptions\JisshiValidationException('Allegati backup non validi.');
    $total=0;$seen=[];$out=[];
    foreach($files as $file){
        if(!is_array($file))throw new \App\Exceptions\JisshiValidationException('Allegati backup non validi.');
        foreach(array_keys($file) as $k)if(!in_array($k,['stored_name','sha256','size_bytes','content_base64'],true))throw new \App\Exceptions\JisshiValidationException('Allegati backup non validi.');
        $stored=(string)($file['stored_name']??'');
        if(!preg_match('/^[a-f0-9]{32}\.bin$/',$stored)||isset($seen[$stored]))throw new \App\Exceptions\JisshiValidationException('Allegati backup non validi.');
        $content=base64_decode((string)($file['content_base64']??''),true);
        if($content===false)throw new \App\Exceptions\JisshiValidationException('Allegati backup non validi.');
        $total+=strlen($content);if($total>20*1024*1024)throw new \App\Exceptions\JisshiValidationException('Allegati backup troppo grandi.');
        if((int)($file['size_bytes']??-1)!==strlen($content)||!hash_equals((string)($file['sha256']??''),hash('sha256',$content)))throw new \App\Exceptions\JisshiValidationException('Checksum allegato backup non valido.');
        $seen[$stored]=true;$out[]=['stored_name'=>$stored,'sha256'=>(string)$file['sha256'],'size_bytes'=>strlen($content),'content_base64'=>(string)$file['content_base64']];
    }
    if($rows!==null&&$out){
        $byStored=[];foreach($out as $f)$byStored[$f['stored_name']]=$f;
        foreach($rows as $row){
            $stored=(string)($row['stored_name']??'');if(!isset($byStored[$stored]))throw new \App\Exceptions\JisshiValidationException('Archivio allegati incompleto.');
            if(!hash_equals((string)($row['sha256']??''),$byStored[$stored]['sha256'])||(int)($row['size_bytes']??-1)!==$byStored[$stored]['size_bytes'])throw new \App\Exceptions\JisshiValidationException('Metadati allegato backup non coerenti.');
        }
        if(count($out)!==count($rows))throw new \App\Exceptions\JisshiValidationException('Archivio allegati non coerente.');
    }
    return $out;
}
function write_attachment_file(string $stored,string $content): void {
    if(!preg_match('/^[a-f0-9]{32}\.bin$/',$stored))throw new \App\Exceptions\JisshiValidationException('Nome allegato non valido.');
    $path=module_attachment_dir().'/'.$stored;
    if(file_put_contents($path,$content,LOCK_EX)===false)throw new \App\Exceptions\JisshiValidationException('Scrittura allegato ripristinato non riuscita.');
    @chmod($path,0600);
}

function backup_staging_write(array $config,string $path,array $payload): void {
    $dir=dirname($path);if(!is_dir($dir))mkdir($dir,0770,true);
    @file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");@file_put_contents($dir.'/index.html','');
    $envelope=['app'=>'jisshi','encrypted_at_rest'=>true,'payload_encrypted'=>secret_encrypt($config,json_encode($payload,JSON_UNESCAPED_UNICODE))];
    if(file_put_contents($path,json_encode($envelope,JSON_UNESCAPED_UNICODE),LOCK_EX)===false)throw new \App\Exceptions\JisshiValidationException('Scrittura staging backup non riuscita.');
    @chmod($path,0600);
}
function backup_staging_read(array $config,string $path): ?array {
    $raw=json_decode((string)@file_get_contents($path),true);if(!is_array($raw))return null;
    if(!empty($raw['encrypted_at_rest'])&&!empty($raw['payload_encrypted'])){
        $plain=secret_decrypt($config,(string)$raw['payload_encrypted']);
        $payload=$plain===null?null:json_decode($plain,true);
        return is_array($payload)?$payload:null;
    }
    return $raw;
}
function tenant_backup_data(PDO $pdo,array $config,int $tenantId): array {
    $tenant=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]); if(!$tenant)throw new \App\Exceptions\JisshiValidationException('Scuola non trovata.');
    $tables=[];$counts=[];
    foreach(tenant_backup_tables() as $name){
        if($name==='tenants')$rows=[$tenant];
        elseif($name==='communication_reads')$rows=fetch_all($pdo,'SELECT r.* FROM '.table($config,'communication_reads').' r JOIN '.table($config,'communications').' c ON c.id=r.communication_id WHERE c.tenant_id=?',[$tenantId]);
        else $rows=fetch_all($pdo,'SELECT * FROM '.table($config,$name).' WHERE tenant_id=?',[$tenantId]);
        $allowed=backup_columns()[$name]??[];$rows=array_map(fn($r)=>array_intersect_key($r,array_flip($allowed)),$rows);
        $tables[$name]=$rows;$counts[$name]=count($rows);
    }
    $identityIds=[];foreach(['memberships','people','students','guardians','assignments','lessons','grades','communications','colloqui_slots'] as $name)foreach($tables[$name]??[] as $r)foreach(['identity_id','teacher_id','author_id'] as $col)if(!empty($r[$col]))$identityIds[(int)$r[$col]]=true;
    $identities=[];foreach(array_keys($identityIds) as $id){$row=fetch_one($pdo,'SELECT id,email,name,status,is_demo,created_at,updated_at FROM '.table($config,'identities').' WHERE id=?',[$id]);if($row)$identities[]=$row;}
    $tables['identities']=$identities;$counts['identities']=count($identities);
    $files=collect_attachment_files($tables['module_attachments']??[]);$counts['attachments_files']=count($files);
    $payload=['app'=>'jisshi','scope'=>'tenant','version'=>JISSHI_VERSION,'created_at'=>jisshi_now(),'tenant'=>['id'=>$tenantId,'name'=>$tenant['name'],'code'=>$tenant['code'],'type'=>$tenant['type'],'status'=>$tenant['status'],'is_demo'=>(int)$tenant['is_demo']],'counts'=>$counts,'tables'=>$tables,'attachments_files'=>$files];
    $payload['checksum']=backup_checksum($tables,$files);
    return $payload;
}
function tenant_backup_encrypt(array $payload,string $passphrase): array {
    if(strlen($passphrase)<12)throw new \App\Exceptions\JisshiValidationException('La passphrase di backup deve avere almeno 12 caratteri.');
    $salt=random_bytes(16);$iv=random_bytes(12);$key=hash_pbkdf2('sha256',$passphrase,$salt,600000,32,true);$tag='';
    $cipher=openssl_encrypt(json_encode($payload,JSON_UNESCAPED_UNICODE),'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag);
    if($cipher===false)throw new \App\Exceptions\JisshiValidationException('Cifratura backup non riuscita.');
    return ['app'=>'jisshi','scope'=>$payload['scope']??'tenant','encrypted'=>true,'version'=>JISSHI_VERSION,'created_at'=>jisshi_now(),'tenant'=>$payload['tenant']??null,'tenants'=>$payload['tenants']??[],'counts'=>$payload['counts'],'checksum'=>$payload['checksum'],'kdf'=>'pbkdf2-sha256-600000','salt'=>base64_encode($salt),'iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)];
}
function tenant_backup_decrypt(array $data,string $passphrase): array {
    if(empty($data['encrypted']))return $data;
    $iterations=preg_match('/-(\d+)$/',(string)($data['kdf']??''),$km)?max(100000,min(2000000,(int)$km[1])):210000;
    $key=hash_pbkdf2('sha256',$passphrase,base64_decode((string)$data['salt']),$iterations,32,true);
    $plain=openssl_decrypt(base64_decode((string)$data['ciphertext']),'aes-256-gcm',$key,OPENSSL_RAW_DATA,base64_decode((string)$data['iv']),base64_decode((string)$data['tag']));
    $payload=$plain===false?null:json_decode($plain,true); if(!is_array($payload))throw new \App\Exceptions\JisshiValidationException('Passphrase errata o backup cifrato non valido.'); return $payload;
}
function validate_tenant_backup(array $data): array {
    if(($data['app']??'')!=='jisshi'||($data['scope']??'')!=='tenant'||empty($data['tables'])||!is_array($data['tables']))throw new \App\Exceptions\JisshiValidationException('Backup tenant non valido.');
    $files=validate_attachment_files($data['attachments_files']??null,$data['tables']['module_attachments']??[]);
    $expected=isset($data['attachments_files'])?backup_checksum($data['tables'],$files):backup_checksum($data['tables']);
    if(!hash_equals((string)($data['checksum']??''),$expected))throw new \App\Exceptions\JisshiValidationException('Checksum backup tenant non valido.');
    $data['attachments_files']=$files;
    $allowed=backup_columns();$total=0;
    foreach($data['tables'] as $name=>$rows){if(!in_array($name,array_merge(tenant_backup_tables(),['identities']),true)||!is_array($rows))throw new \App\Exceptions\JisshiValidationException('Backup tenant non valido.');$total+=count($rows);if($total>100000)throw new \App\Exceptions\JisshiValidationException('Backup tenant troppo grande.');
      foreach($rows as $row){if(!is_array($row))throw new \App\Exceptions\JisshiValidationException('Backup tenant non valido.');foreach($row as $col=>$v)if(!in_array($col,$allowed[$name]??[],true)||!(is_scalar($v)||$v===null))throw new \App\Exceptions\JisshiValidationException('Backup tenant non valido.');}}
    return $data;
}
function restore_tenant_backup(PDO $pdo,array $config,array $data,int $targetTenantId,int $actorId): string {
    $data=validate_tenant_backup($data);$target=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE id=?',[$targetTenantId]);if(!$target)throw new \App\Exceptions\JisshiValidationException('Scuola di destinazione non trovata.');
    $dir=JISSHI_ROOT.'/jisshi-storage/backup-rollback';if(!is_dir($dir))mkdir($dir,0770,true);@file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");
    $rollbackFile=$dir.'/tenant-'.$targetTenantId.'-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
    backup_staging_write($config,$rollbackFile,tenant_backup_data($pdo,$config,$targetTenantId));
    $tables=$data['tables'];$maps=[];$attachmentFiles=[];foreach($data['attachments_files']??[] as $f)$attachmentFiles[$f['stored_name']]=$f;$pendingFiles=[];
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    try{$pdo->beginTransaction();
      // Identità: riuso per email, altrimenti account invitato senza password nota.
      foreach($tables['identities']??[] as $row){$existing=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$row['email']]);
        if($existing)$maps['identities'][(int)$row['id']]=(int)$existing['id'];
        else{execute_sql($pdo,'INSERT INTO '.table($config,'identities').' (email,password_hash,name,status,is_demo,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$row['email'],password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT),$row['name'],'invited',(int)($row['is_demo']??0),jisshi_now(),jisshi_now()]);$maps['identities'][(int)$row['id']]=(int)$pdo->lastInsertId();}}
      execute_sql($pdo,'DELETE FROM '.table($config,'api_tokens').' WHERE tenant_id=?',[$targetTenantId]);
      execute_sql($pdo,'DELETE FROM '.table($config,'webhook_subscriptions').' WHERE tenant_id=?',[$targetTenantId]);
      foreach(array_reverse(tenant_backup_tables()) as $name){
        if($name==='tenants')continue;
        if($name==='communication_reads')execute_sql($pdo,'DELETE r FROM '.table($config,'communication_reads').' r JOIN '.table($config,'communications').' c ON c.id=r.communication_id WHERE c.tenant_id=?',[$targetTenantId]);
        else execute_sql($pdo,'DELETE FROM '.table($config,$name).' WHERE tenant_id=?',[$targetTenantId]);
      }
      $columnTable=['campus_id'=>'campuses','academic_year_id'=>'academic_years','person_id'=>'people','coordinator_person_id'=>'people','class_id'=>'classes','previous_class_id'=>'classes','subject_id'=>'subjects','student_id'=>'students','guardian_id'=>'guardians','lesson_id'=>'lessons','period_id'=>'assessment_periods','report_card_id'=>'report_cards','communication_id'=>'communications','slot_id'=>'colloqui_slots','identity_id'=>'identities','teacher_id'=>'identities','author_id'=>'identities','approved_by'=>'identities','created_by'=>'identities','actor_id'=>'identities','record_id'=>'module_records','campus_id'=>'campuses','subject_id'=>'subjects','person_id'=>'people'];
      foreach(tenant_backup_tables() as $name){
        if($name==='tenants'){ $row=$tables['tenants'][0]??[]; execute_sql($pdo,'UPDATE '.table($config,'tenants').' SET name=?,type=?,status=?,is_demo=?,levels=?,campuses=?,updated_at=? WHERE id=?',[$row['name']??$target['name'],$row['type']??$target['type'],$row['status']??$target['status'],(int)($row['is_demo']??$target['is_demo']),$row['levels']??null,$row['campuses']??null,jisshi_now(),$targetTenantId]); continue; }
        foreach($tables[$name]??[] as $row){
          $oldId=isset($row['id'])?(int)$row['id']:null;
          foreach($row as $col=>$value){if($col==='tenant_id')$row[$col]=$targetTenantId;elseif(isset($columnTable[$col])&&$value!==null&&(int)$value!==0)$row[$col]=$maps[$columnTable[$col]][(int)$value]??$value;}
          if($name==='entity_history'&&!empty($row['entity_id'])){/* entity_id generico: preservato */ }
          if($name==='module_attachments'&&!empty($row['stored_name'])){
            $oldStored=(string)$row['stored_name'];
            if(isset($attachmentFiles[$oldStored])||fetch_one($pdo,'SELECT id FROM '.table($config,'module_attachments').' WHERE stored_name=?',[$oldStored])){
              $newStored=bin2hex(random_bytes(16)).'.bin';$row['stored_name']=$newStored;
              if(isset($attachmentFiles[$oldStored]))$pendingFiles[]=[$newStored,(string)base64_decode($attachmentFiles[$oldStored]['content_base64'],true)];
            }
          }
          if($oldId!==null){$collision=fetch_one($pdo,'SELECT id FROM '.table($config,$name).' WHERE id=?',[$oldId]);if($collision)unset($row['id']);}
          $cols=array_keys($row);execute_sql($pdo,'INSERT INTO '.table($config,$name).' (`'.implode('`,`',$cols).'`) VALUES ('.implode(',',array_fill(0,count($cols),'?')).')',array_values($row));
          if($oldId!==null)$maps[$name][$oldId]=isset($row['id'])?$oldId:(int)$pdo->lastInsertId();
        }
      }
      foreach($pendingFiles as [$stored,$content])write_attachment_file($stored,$content);
      audit($pdo,$config,$targetTenantId,$actorId,'tenant_backup_restored','rollback:'.basename($rollbackFile));
      $pdo->commit();backup_run_record($pdo,$config,$targetTenantId,'tenant','restore',$data,$actorId,false);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();foreach($pendingFiles as [$stored,$content])@unlink(module_attachment_dir().'/'.$stored);throw $e;}finally{$pdo->exec('SET FOREIGN_KEY_CHECKS=1');}
    create_schema($pdo,$config);backfill_registry($pdo,$config);
    return basename($rollbackFile);
}

function integration_definitions(): array {
    $base=['statale','paritaria','privata'];
    return [
      'sidi_ans'=>['name'=>'SIDI / Anagrafe Nazionale Studenti','purpose'=>'Flussi anagrafe studenti, iscrizioni e trasferimenti verso sistemi ministeriali.','school_types'=>['statale','paritaria'],'fields'=>['endpoint'=>'Endpoint','client_id'=>'Client ID','client_secret'=>'Client secret','school_code'=>'Codice meccanografico'],'checklist'=>['Accreditamento/abilitazione ente','Credenziali ambiente test','Validazione tracciati ufficiali','Referente privacy e sicurezza','Procedura fallback manuale'],'fallback'=>'Export CSV/XML e caricamento manuale','sample'=>['school_code'=>'RMIC000001','student_ref'=>'STU-001','operation'=>'enrollment']],
      'identity_gateway'=>['name'=>'Gateway Identità SPID / CIE / eIDAS','purpose'=>'Accesso federato tramite gateway identità e provider accreditati.','school_types'=>$base,'fields'=>['issuer'=>'Issuer','client_id'=>'Client ID','client_secret'=>'Client secret','redirect_uri'=>'Redirect URI'],'checklist'=>['Registrazione servizio','Metadata e certificati','Verifica SPID/CIE/eIDAS','Test attributi minimi','Informativa e registro trattamenti'],'fallback'=>'Account locale con invito monouso','sample'=>['subject_ref'=>'USER-001','assurance'=>'substantial']],
      'pago_in_rete_pagopa'=>['name'=>'Pago in Rete / pagoPA','purpose'=>'Avvisi di pagamento, riconciliazione e ricevute.','school_types'=>$base,'fields'=>['endpoint'=>'Endpoint','creditor_code'=>'Codice ente creditore','api_key'=>'API key','iban'=>'IBAN'],'checklist'=>['Adesione ente creditore','Configurazione tassonomie','Test avvisi e ricevute','Riconciliazione contabile','Procedura rimborsi'],'fallback'=>'Export avvisi e riconciliazione manuale','sample'=>['amount_cents'=>1000,'reason'=>'Quota','payer_ref'=>'STU-001']],
      'pec'=>['name'=>'PEC','purpose'=>'Invio e ricezione posta elettronica certificata con ricevute.','school_types'=>$base,'fields'=>['host'=>'Host PEC','username'=>'Utente PEC','password'=>'Password PEC','address'=>'Indirizzo PEC'],'checklist'=>['Casella PEC attiva','Credenziali e limiti invio','Conservazione ricevute','Protocollo collegato','Procedura emergenza'],'fallback'=>'Export messaggio e invio manuale da casella PEC','sample'=>['to'=>'destinatario@pec.example','subject'=>'Comunicazione','body'=>'Testo']],
      'firma'=>['name'=>'Firma elettronica','purpose'=>'Firma documenti e verbali tramite fornitore qualificato o firma locale.','school_types'=>$base,'fields'=>['endpoint'=>'Endpoint','client_id'=>'Client ID','client_secret'=>'Client secret'],'checklist'=>['Contratto fornitore','Identificazione firmatari','Test firma e verifica','Conservazione evidenze','Procedura revoca'],'fallback'=>'Firma autografa digitalizzata e caricamento documento','sample'=>['document_ref'=>'DOC-001','signer_ref'=>'USER-001']],
      'conservazione'=>['name'=>'Conservazione digitale','purpose'=>'Versamento pacchetti documentali a conservatore accreditato.','school_types'=>$base,'fields'=>['endpoint'=>'Endpoint','client_id'=>'Client ID','client_secret'=>'Client secret'],'checklist'=>['Contratto conservatore','Manuale conservazione','Classi documentali e retention','Test pacchetti versamento','Procedura esibizione'],'fallback'=>'Export pacchetto documentale con manifest e checksum','sample'=>['document_ref'=>'DOC-001','retention_years'=>10]],
      'sdi'=>['name'=>'Sistema di Interscambio (SdI)','purpose'=>'Fatturazione elettronica attiva/passiva e notifiche SdI.','school_types'=>['paritaria','privata'],'fields'=>['endpoint'=>'Endpoint','vat'=>'Partita IVA','api_key'=>'API key','recipient_code'=>'Codice destinatario'],'checklist'=>['Canale accreditato o intermediario','Validazione FatturaPA','Test notifiche','Conservazione fatture','Procedura scarti'],'fallback'=>'Export XML FatturaPA e invio manuale/intermediario','sample'=>['invoice_ref'=>'FT-001','amount_cents'=>10000,'vat'=>'01234567890']],
      'anpr_pdnd'=>['name'=>'ANPR / PDND','purpose'=>'Verifiche anagrafiche e servizi interoperabilità tramite PDND.','school_types'=>['statale','paritaria'],'fields'=>['endpoint'=>'Endpoint PDND','client_id'=>'Client ID','key_id'=>'Key ID','private_key'=>'Chiave privata'],'checklist'=>['Adesione PDND','Finalità e base giuridica','Chiavi e voucher','Test e-service','DPIA e minimizzazione'],'fallback'=>'Verifica documentale manuale','sample'=>['fiscal_code_hash'=>'hash','purpose'=>'enrollment']],
      'google_workspace'=>['name'=>'Google Workspace','purpose'=>'Provisioning account, gruppi e classi.','school_types'=>$base,'fields'=>['domain'=>'Dominio','client_id'=>'Client ID','client_secret'=>'Client secret','admin_email'=>'Admin delegato'],'checklist'=>['Console admin','OAuth e scope minimi','Test provisioning','Policy account minori','Procedura disattivazione'],'fallback'=>'Export CSV utenti/gruppi','sample'=>['email'=>'utente@scuola.example','group'=>'classe-1a']],
      'microsoft_365'=>['name'=>'Microsoft 365','purpose'=>'Provisioning account, gruppi e team classe.','school_types'=>$base,'fields'=>['tenant_id'=>'Tenant ID','client_id'=>'Client ID','client_secret'=>'Client secret'],'checklist'=>['App registration','Consenso admin','Scope minimi','Test provisioning','Procedura disattivazione'],'fallback'=>'Export CSV utenti/gruppi','sample'=>['email'=>'utente@scuola.example','group'=>'classe-1a']],
      'moodle'=>['name'=>'Moodle','purpose'=>'Sincronizzazione corsi, iscrizioni e ruoli didattici.','school_types'=>$base,'fields'=>['endpoint'=>'Endpoint Moodle','token'=>'Token web service'],'checklist'=>['Web service abilitato','Token con capability minime','Test corsi/iscrizioni','Mapping ruoli','Procedura disallineamento'],'fallback'=>'Export CSV corsi e iscrizioni','sample'=>['course_ref'=>'CORSO-001','user_ref'=>'USER-001','role'=>'student']],
    ];
}
function integration_crypt_key(array $config): string { return hash('sha256',(string)($config['app_key']??'jisshi'),true); }
function integration_config(PDO $pdo,array $config,string $code): array {
    $raw=setting($pdo,$config,'integration_config_'.$code);if(!$raw)return ['environment'=>'mock','school_types'=>integration_definitions()[$code]['school_types']??[],'fields'=>[],'checklist'=>[]];
    $data=json_decode($raw,true);if(!is_array($data)||empty($data['ciphertext']))return ['environment'=>'mock','fields'=>[],'checklist'=>[]];
    $plain=openssl_decrypt(base64_decode((string)$data['ciphertext']),'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,base64_decode((string)$data['iv']),base64_decode((string)$data['tag']));
    $cfg=$plain===false?null:json_decode($plain,true);return is_array($cfg)?$cfg:['environment'=>'mock','fields'=>[],'checklist'=>[]];
}
function integration_save_config(PDO $pdo,array $config,string $code,array $cfg): void {
    $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt(json_encode($cfg,JSON_UNESCAPED_UNICODE),'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,$iv,$tag);
    if($cipher===false)throw new \App\Exceptions\JisshiValidationException('Cifratura configurazione integrazione non riuscita.');
    setting($pdo,$config,'integration_config_'.$code,json_encode(['iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)]));
}
function integration_status(array $cfg,array $def): string {
    $complete=count(array_filter((array)($cfg['checklist']??[])))>=count($def['checklist']);
    $configured=true;foreach($def['fields'] as $f=>$l)if(empty($cfg['fields'][$f]))$configured=false;
    if(($cfg['environment']??'mock')==='mock')return 'Mock disponibile · non attivo esternamente';
    if(!$complete)return 'In attesa accreditamento/documenti';
    if(!$configured)return 'Checklist completa · credenziali mancanti';
    if(($cfg['environment']??'')==='sandbox')return 'Sandbox configurata · verifica esterna richiesta';
    return 'Pronto per verifica finale · attivazione subordinata a evidenze esterne';
}
function integration_validate_payload(string $code,array $payload): array {
    $defs=integration_definitions();if(!isset($defs[$code]))return ['integrazione sconosciuta'];$errors=[];
    foreach($defs[$code]['sample'] as $k=>$v)if(!array_key_exists($k,$payload)||$payload[$k]===''||$payload[$k]===null)$errors[]='campo obbligatorio '.$k;
    if(isset($payload['amount_cents'])&&(!is_int($payload['amount_cents'])||$payload['amount_cents']<=0))$errors[]='amount_cents deve essere intero positivo';
    if(isset($payload['email'])&&!filter_var($payload['email'],FILTER_VALIDATE_EMAIL))$errors[]='email non valida';
    return $errors;
}
function integration_queue(PDO $pdo,array $config,string $code,?int $tenantId,string $operation,array $payload): int {
    $errors=integration_validate_payload($code,$payload);if($errors)throw new \App\Exceptions\JisshiValidationException(implode('; ',$errors));
    $safe=['integration'=>$code,'tenant_id'=>$tenantId,'operation'=>$operation,'payload_hash'=>hash('sha256',json_encode($payload,JSON_UNESCAPED_UNICODE)),'payload_encrypted'=>secret_encrypt($config,json_encode($payload,JSON_UNESCAPED_UNICODE)),'mode'=>'mock','attempt'=>0];
    execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['integration_delivery',json_encode($safe),jisshi_now(),'pending',jisshi_now()]);
    return (int)$pdo->lastInsertId();
}
function integration_process_delivery(PDO $pdo,array $config,array $payload): void {
    $code=(string)($payload['integration']??'');$cfg=integration_config($pdo,$config,$code);$def=integration_definitions()[$code]??null;if(!$def)throw new \App\Exceptions\JisshiValidationException('Adapter integrazione sconosciuto.');
    if(!empty($payload['payload_encrypted'])){
        $plain=secret_decrypt($config,(string)$payload['payload_encrypted']);$inner=$plain===null?null:json_decode($plain,true);
        if(!is_array($inner)||integration_validate_payload($code,$inner))throw new \App\Exceptions\JisshiValidationException('Tracciato integrazione in coda non valido.');
    }
    if(($cfg['environment']??'mock')!=='mock'&&str_contains(integration_status($cfg,$def),'attesa'))throw new \App\Exceptions\JisshiValidationException('Integrazione non attiva: requisiti esterni incompleti.');
    audit($pdo,$config,isset($payload['tenant_id'])?(int)$payload['tenant_id']:null,null,'integration_mock_processed',$code.':'.($payload['operation']??''));
}
function platform_backup_data(PDO $pdo,array $config): array {
    $tables=[];$counts=[];foreach(backup_tables() as $name){$rows=fetch_all($pdo,'SELECT * FROM '.table($config,$name));$allowed=backup_columns()[$name]??[];$tables[$name]=array_map(fn($r)=>array_intersect_key($r,array_flip($allowed)),$rows);$counts[$name]=count($rows);}
    $tenants=[];foreach($tables['tenants']??[] as $t)$tenants[]=['id'=>(int)$t['id'],'code'=>$t['code'],'name'=>$t['name'],'type'=>$t['type'],'status'=>$t['status'],'is_demo'=>(int)$t['is_demo']];
    $files=collect_attachment_files($tables['module_attachments']??[]);$counts['attachments_files']=count($files);
    $payload=['app'=>'jisshi','scope'=>'platform','version'=>JISSHI_VERSION,'created_at'=>jisshi_now(),'tenants'=>$tenants,'counts'=>$counts,'tables'=>$tables,'attachments_files'=>$files];
    $payload['checksum']=backup_checksum($tables,$files);return $payload;
}
function validate_platform_backup(array $data): array {
    if(($data['app']??'')!=='jisshi'||empty($data['tables'])||!is_array($data['tables']))throw new \App\Exceptions\JisshiValidationException('Archivio unico non valido.');
    $files=validate_attachment_files($data['attachments_files']??null,$data['tables']['module_attachments']??[]);
    if(isset($data['checksum'])){
        $expected=isset($data['attachments_files'])?backup_checksum($data['tables'],$files):backup_checksum($data['tables']);
        if(!hash_equals((string)$data['checksum'],$expected))throw new \App\Exceptions\JisshiValidationException('Checksum archivio unico non valido.');
    }
    $data['attachments_files']=$files;
    $allowed=backup_columns();$total=0;
    foreach($data['tables'] as $name=>$rows){
        if(!isset($allowed[$name])||!is_array($rows))throw new \App\Exceptions\JisshiValidationException('Archivio unico non valido.');
        $total+=count($rows);if($total>100000)throw new \App\Exceptions\JisshiValidationException('Archivio unico troppo grande.');
        foreach($rows as $row){if(!is_array($row))throw new \App\Exceptions\JisshiValidationException('Archivio unico non valido.');foreach($row as $col=>$v)if(!in_array($col,$allowed[$name],true)||!(is_scalar($v)||$v===null))throw new \App\Exceptions\JisshiValidationException('Archivio unico non valido.');}
    }
    if(empty($data['tenants'])&&!empty($data['tables']['tenants'])){$data['tenants']=array_map(fn($t)=>['id'=>(int)$t['id'],'code'=>$t['code'],'name'=>$t['name'],'type'=>$t['type'],'status'=>$t['status'],'is_demo'=>(int)($t['is_demo']??0)],$data['tables']['tenants']);}
    return $data;
}
function tenant_payload_from_platform(array $platform,string $code): array {
    $platform=validate_platform_backup($platform);$tenant=null;foreach($platform['tables']['tenants']??[] as $t)if(strtoupper((string)$t['code'])===strtoupper($code))$tenant=$t;
    if(!$tenant)throw new \App\Exceptions\JisshiValidationException('Codice meccanografico '.$code.' non presente nell’archivio unico.');
    $sourceId=(int)$tenant['id'];$tables=[];$counts=[];
    foreach(tenant_backup_tables() as $name){
        if($name==='tenants')$rows=[$tenant];
        elseif($name==='communication_reads'){ $ids=array_map(fn($c)=>(int)$c['id'],array_filter($platform['tables']['communications']??[],fn($c)=>(int)($c['tenant_id']??0)===$sourceId));$rows=array_values(array_filter($platform['tables']['communication_reads']??[],fn($r)=>in_array((int)$r['communication_id'],$ids,true))); }
        else $rows=array_values(array_filter($platform['tables'][$name]??[],fn($r)=>(int)($r['tenant_id']??0)===$sourceId));
        $tables[$name]=$rows;$counts[$name]=count($rows);
    }
    $identityIds=[];foreach($tables as $rows)foreach($rows as $r)foreach(['identity_id','teacher_id','author_id','approved_by','created_by','actor_id'] as $col)if(!empty($r[$col]))$identityIds[(int)$r[$col]]=true;
    $tables['identities']=array_values(array_filter($platform['tables']['identities']??[],fn($i)=>isset($identityIds[(int)$i['id']])));foreach($tables['identities'] as &$i)unset($i['password_hash']);unset($i);
    $counts['identities']=count($tables['identities']);
    $storedNames=array_map(fn($r)=>(string)$r['stored_name'],$tables['module_attachments']??[]);
    $files=array_values(array_filter($platform['attachments_files']??[],fn($f)=>in_array((string)($f['stored_name']??''),$storedNames,true)));
    $counts['attachments_files']=count($files);
    $payload=['app'=>'jisshi','scope'=>'tenant','version'=>$platform['version']??JISSHI_VERSION,'created_at'=>$platform['created_at']??jisshi_now(),'tenant'=>['id'=>$sourceId,'name'=>$tenant['name'],'code'=>$tenant['code'],'type'=>$tenant['type'],'status'=>$tenant['status'],'is_demo'=>(int)$tenant['is_demo']],'counts'=>$counts,'tables'=>$tables,'attachments_files'=>$files];
    $payload['checksum']=backup_checksum($tables,$files);return $payload;
}
function restore_platform_tenant_by_code(PDO $pdo,array $config,array $platform,string $code,int $actorId): array {
    $payload=tenant_payload_from_platform($platform,$code);
    $target=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE UPPER(code)=?', [strtoupper($code)]);
    if(!$target){execute_sql($pdo,'INSERT INTO '.table($config,'tenants').' (code,name,type,status,is_demo,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$code,$payload['tenant']['name'],$payload['tenant']['type'],$payload['tenant']['status'],(int)$payload['tenant']['is_demo'],jisshi_now(),jisshi_now()]);$targetId=(int)$pdo->lastInsertId();}
    else $targetId=(int)$target['id'];
    $rollback=restore_tenant_backup($pdo,$config,$payload,$targetId,$actorId);
    audit($pdo,$config,$targetId,$actorId,'platform_tenant_restored_by_code',$code);
    return ['tenant_id'=>$targetId,'rollback'=>$rollback];
}


function restore_backup(PDO $pdo,array $config,array $data): void {
    $files=[];if(isset($data['tables'])&&is_array($data['tables'])){$data=validate_platform_backup($data);$files=$data['attachments_files']??[];$tables=$data['tables'];}else $tables=$data;
    $allowed=backup_columns(); $total=0;
    foreach($tables as $name=>$rows){
        if(!isset($allowed[$name])||!is_array($rows)) throw new \App\Exceptions\JisshiValidationException('Backup non valido.');
        $total+=count($rows); if($total>100000) throw new \App\Exceptions\JisshiValidationException('Backup troppo grande.');
        foreach($rows as $row){
            if(!is_array($row)||!$row) throw new \App\Exceptions\JisshiValidationException('Backup non valido.');
            foreach($row as $col=>$value){
                if(!in_array($col,$allowed[$name],true)||!(is_scalar($value)||$value===null)) throw new \App\Exceptions\JisshiValidationException('Backup non valido.');
            }
        }
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    try{
        $pdo->beginTransaction();
        foreach(['api_tokens','webhook_subscriptions','identity_sessions','identity_recovery_codes','push_subscriptions'] as $extra)try{$pdo->exec('DELETE FROM '.table($config,$extra));}catch(Throwable){}
        foreach(array_reverse(backup_tables()) as $name) $pdo->exec('DELETE FROM '.table($config,$name));
        foreach(backup_tables() as $name){
            foreach((array)($tables[$name]??[]) as $row){
                $cols=array_keys($row);
                $sql='INSERT INTO '.table($config,$name).' (`'.implode('`,`',$cols).'`) VALUES ('.implode(',',array_fill(0,count($cols),'?')).')';
                execute_sql($pdo,$sql,array_values($row));
            }
        }
        $pdo->commit();
    }catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }finally{$pdo->exec('SET FOREIGN_KEY_CHECKS=1');}
    foreach($files as $file)write_attachment_file((string)$file['stored_name'],(string)base64_decode($file['content_base64'],true));
}
