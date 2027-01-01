<?php
declare(strict_types=1);
/* Modulo dominio Jisshi eseguito dal runtime Laravel. */
function handle_action(PDO $pdo, array $config, array $user, array $context): void {
    require_csrf();
    $action=(string)($_POST['action']??'');
    $tenant=(int)$context['tenant_id'];
    try {
        if(impersonation_state() && $action!=='stop_impersonation' && $action!=='logout' && impersonation_blocked_action($action)) throw new \App\Exceptions\JisshiValidationException('Azione sensibile o distruttiva non consentita durante l’impersonificazione. Termina l’impersonificazione e operala con il tuo account superadmin.');
        if($action!=='logout') audit_context_action($pdo,$config,$user,$context,$action);
        if(!empty($context['superadmin_context']) && in_array($action,['bulk_students','bulk_memberships','import_commit','import_users_commit','create_api_token','create_webhook','update_membership_status'],true) && empty($_POST['confirm']) && empty($_POST['confirm_sensitive'])) {
            // Le azioni massive/import hanno già conferme dedicate; token/webhook/ruoli richiedono conferma esplicita nel contesto superadmin.
            if(in_array($action,['create_api_token','create_webhook','update_membership_status'],true)) throw new \App\Exceptions\JisshiValidationException('Conferma esplicita necessaria per questa azione sensibile nel contesto superadmin.');
        }
        switch($action){
            case 'logout': if(impersonation_state())end_impersonation($pdo,$config,'logout'); $_SESSION=[]; if(ini_get('session.use_cookies')){ $cp=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$cp['path'],$cp['domain'],$cp['secure'],$cp['httponly']); } session_destroy(); jisshi_redirect('?page=login');
            case 'switch_context': $ok=switch_context_value($pdo,$config,$user,is_superadmin($pdo,$config,(int)$user['id'])); if(!$ok) throw new \App\Exceptions\JisshiValidationException('Scuola o ruolo non disponibile per il tuo account.'); session_regenerate_id(true); rotate_csrf(); jisshi_redirect((($_SESSION['context_mode']??'')==='superadmin_tenant')?'?page=dashboard':(!empty($_SESSION['platform_tenant_id'])?'?page=platform&view=schools#school-'.(int)$_SESSION['platform_tenant_id']:((($_SESSION['context_mode']??'')==='platform')?'?page=platform':'?page=dashboard')));
            case 'apply_school_preset':
                require_manage($context);
                $campusId=(int)($_POST['campus_id']??0);$yearId=(int)($_POST['academic_year_id']??0);
                if(!$campusId){$r=fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND status=\'active\' ORDER BY is_primary DESC,id LIMIT 1',[$tenant]);$campusId=(int)($r['id']??0);}
                if(!$yearId){$r=fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY is_current DESC,starts_on DESC LIMIT 1',[$tenant]);$yearId=(int)($r['id']??0);}
                require_campus_scope($context,$campusId);
                $trackCode=trim((string)($_POST['study_track_code']??''))?:null;$trackName=null;
                foreach(study_tracks() as $track)if($track['code']===$trackCode)$trackName=$track['name'];
                $result=apply_school_preset($pdo,$config,$tenant,$campusId,$yearId,(string)($_POST['level_code']??'primaria'),in_array($_POST['school_type']??'',['statale','paritaria','privata'],true)?$_POST['school_type']:'statale',(array)($_POST['sections']??[]),$trackCode,$trackName,trim((string)($_POST['capacity']??''))===''?null:max(1,min(200,(int)$_POST['capacity'])),!empty($_POST['generate_classes']),!empty($_POST['generate_subjects']),trim((string)($_POST['source_reference_code']??''))?:null);
                audit($pdo,$config,$tenant,(int)$user['id'],'school_preset_applied',(string)($_POST['level_code']??''));
                flash('Configurazione applicata: '.$result['classes_created'].' classi create, '.$result['classes_existing'].' già presenti, '.$result['subjects_created'].' materie create.');
                jisshi_redirect('?page=classes&view=config');
            case 'set_primary_campus':
                require_admin($context);
                $campusId=(int)($_POST['campus_id']??0);require_campus_scope($context,$campusId);
                $pdo->beginTransaction();set_primary_campus($pdo,$config,$tenant,$campusId,(int)$user['id']);$pdo->commit();
                flash('Plesso principale aggiornato.');jisshi_redirect('?page=classes&view=campuses');
            case 'create_campus': case 'update_campus':
                require_manage($context);
                $name=clean_text($_POST['name']??'',190,'Nome plesso');
                $existingCampuses=fetch_all($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE tenant_id=? ORDER BY is_primary DESC,id',[$tenant]);
                $currentPrimary=primary_campus($pdo,$config,$tenant);
                $requestedPrimary=!empty($_POST['is_primary']);
                if($action==='create_campus'){
                    $code=campus_code_candidate($pdo,$config,$tenant,$name,strtoupper(clean_text($_POST['code']??'',40,'Codice plesso',false)));
                    $makePrimary=$requestedPrimary||!$existingCampuses;
                    if($makePrimary && $currentPrimary && empty($context['superadmin_context']) && $context['role']!=='admin')throw new \App\Exceptions\JisshiValidationException('Solo l’amministratore scuola può cambiare il plesso principale.');
                    $pdo->beginTransaction();
                    execute_sql($pdo,'INSERT INTO '.table($config,'campuses').' (tenant_id,code,name,address,city,postal_code,phone,email,reference_code,province,region,is_primary,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                        [$tenant,$code,$name,clean_text($_POST['address']??'',255,'Indirizzo',false)?:null,clean_text($_POST['city']??'',120,'Comune',false)?:null,clean_text($_POST['postal_code']??'',20,'CAP',false)?:null,clean_text($_POST['phone']??'',60,'Telefono',false)?:null,trim((string)($_POST['email']??''))?valid_email((string)$_POST['email']):null,strtoupper(clean_text($_POST['reference_code']??'',80,'Codice meccanografico plesso',false))?:null,clean_text($_POST['province']??'',160,'Provincia',false)?:null,clean_text($_POST['region']??'',160,'Regione',false)?:null,0,'active',jisshi_now(),jisshi_now()]);
                    $id=(int)$pdo->lastInsertId();
                    if($makePrimary)set_primary_campus($pdo,$config,$tenant,$id,(int)$user['id']);
                    record_history($pdo,$config,$tenant,'campus',$id,$makePrimary?'created_primary':'created',(int)$user['id']);
                    audit($pdo,$config,$tenant,(int)$user['id'],'campus_saved',(string)$id);$pdo->commit();
                    flash($makePrimary?'Plesso principale creato e collegato.':'Plesso collegato creato.');
                } else {
                    $id=(int)($_POST['campus_id']??0);require_campus_scope($context,$id);
                    $existing=fetch_one($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE id=? AND tenant_id=?',[$id,$tenant]);
                    if(!$existing)throw new \App\Exceptions\JisshiValidationException('Plesso non trovato.');
                    $code=strtoupper(clean_text($_POST['code']??'',40,'Codice plesso'));
                    if(fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND code=? AND id<>?',[$tenant,$code,$id]))throw new \App\Exceptions\JisshiValidationException('Codice plesso già presente.');
                    $status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                    $wasPrimary=!empty($existing['is_primary']);
                    if($requestedPrimary && !$wasPrimary && $context['role']!=='admin')throw new \App\Exceptions\JisshiValidationException('Solo l’amministratore scuola può cambiare il plesso principale.');
                    if(!$requestedPrimary && $wasPrimary && count($existingCampuses)>1 && $status!=='archived')throw new \App\Exceptions\JisshiValidationException('Designa prima un altro plesso come principale.');
                    $pdo->beginTransaction();
                    execute_sql($pdo,'UPDATE '.table($config,'campuses').' SET code=?,name=?,address=?,city=?,postal_code=?,phone=?,email=?,reference_code=?,province=?,region=?,status=?,updated_at=? WHERE id=? AND tenant_id=?',
                        [$code,$name,clean_text($_POST['address']??'',255,'Indirizzo',false)?:null,clean_text($_POST['city']??'',120,'Comune',false)?:null,clean_text($_POST['postal_code']??'',20,'CAP',false)?:null,clean_text($_POST['phone']??'',60,'Telefono',false)?:null,trim((string)($_POST['email']??''))?valid_email((string)$_POST['email']):null,strtoupper(clean_text($_POST['reference_code']??'',80,'Codice meccanografico plesso',false))?:null,clean_text($_POST['province']??'',160,'Provincia',false)?:null,clean_text($_POST['region']??'',160,'Regione',false)?:null,$status,jisshi_now(),$id,$tenant]);
                    if($requestedPrimary)set_primary_campus($pdo,$config,$tenant,$id,(int)$user['id']);
                    elseif($wasPrimary && $status==='archived')ensure_primary_campus($pdo,$config,$tenant);
                    record_history($pdo,$config,$tenant,'campus',$id,'updated',(int)$user['id'],$status);
                    audit($pdo,$config,$tenant,(int)$user['id'],'campus_saved',(string)$id);$pdo->commit();
                    flash('Plesso aggiornato.');
                }
                jisshi_redirect('?page=classes&view=campuses');
            case 'create_year': case 'update_year':
                require_manage($context);
                if($action==='create_year'){
                    $label=clean_text($_POST['label']??'',30,'Etichetta anno');
                    $starts=valid_date((string)($_POST['starts_on']??''),'Inizio anno');$ends=valid_date((string)($_POST['ends_on']??''),'Fine anno');
                    if($ends<=$starts)throw new \App\Exceptions\JisshiValidationException('La fine anno deve seguire l’inizio.');
                    $status=in_array($_POST['status']??'',['planned','active','archived'],true)?$_POST['status']:'planned';
                    if(!empty($_POST['is_current']))execute_sql($pdo,'UPDATE '.table($config,'academic_years').' SET is_current=0 WHERE tenant_id=?',[$tenant]);
                    execute_sql($pdo,'INSERT INTO '.table($config,'academic_years').' (tenant_id,label,starts_on,ends_on,status,is_current,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
                        [$tenant,$label,$starts,$ends,$status,empty($_POST['is_current'])?0:1,jisshi_now(),jisshi_now()]);
                    flash('Anno scolastico creato.');
                } else {
                    $id=(int)($_POST['year_id']??0);$status=in_array($_POST['status']??'',['planned','active','archived'],true)?$_POST['status']:'active';
                    if(!empty($_POST['is_current']))execute_sql($pdo,'UPDATE '.table($config,'academic_years').' SET is_current=0 WHERE tenant_id=?',[$tenant]);
                    execute_sql($pdo,'UPDATE '.table($config,'academic_years').' SET status=?,is_current=?,updated_at=? WHERE id=? AND tenant_id=?',[$status,empty($_POST['is_current'])?0:1,jisshi_now(),$id,$tenant]);
                    flash('Anno scolastico aggiornato.');
                }
                jisshi_redirect('?page=classes&view=years');
            case 'create_class': case 'update_class':
                require_manage($context);
                $name=clean_text($_POST['name']??'',80,'Nome classe');
                $campusId=(int)($_POST['campus_id']??0);$yearId=(int)($_POST['academic_year_id']??0);
                if(!$campusId){$r=fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND status=\'active\' ORDER BY is_primary DESC,id LIMIT 1',[$tenant]);$campusId=(int)($r['id']??0);}
                if(!$yearId){$r=fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY is_current DESC,starts_on DESC LIMIT 1',[$tenant]);$yearId=(int)($r['id']??0);}
                if($campusId && !fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE id=? AND tenant_id=?',[$campusId,$tenant]))throw new \App\Exceptions\JisshiValidationException('Plesso non trovato.');
                if($yearId && !fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE id=? AND tenant_id=?',[$yearId,$tenant]))throw new \App\Exceptions\JisshiValidationException('Anno scolastico non trovato.');
                require_campus_scope($context,$campusId);
                $capacity=trim((string)($_POST['capacity']??''))===''?null:max(1,min(200,(int)$_POST['capacity']));
                $coordinator=empty($_POST['coordinator_person_id'])?null:(int)$_POST['coordinator_person_id'];
                if($coordinator && !fetch_one($pdo,'SELECT id FROM '.table($config,'people').' WHERE id=? AND tenant_id=?',[$coordinator,$tenant]))throw new \App\Exceptions\JisshiValidationException('Coordinatore non trovato.');
                $values=[$campusId,$yearId,clean_text($_POST['code']??'',40,'Codice classe',false)?:null,$name,clean_text($_POST['level']??'',80,'Livello',false)?:null,clean_text($_POST['section']??'',40,'Sezione',false)?:null,
                    in_array($_POST['group_type']??'',['class','group','course','lab'],true)?$_POST['group_type']:'class',$capacity,$coordinator,normalize_search($name.' '.($_POST['level']??''))];
                if($action==='create_class'){
                    if(fetch_one($pdo,'SELECT id FROM '.table($config,'classes').' WHERE tenant_id=? AND academic_year_id=? AND campus_id=? AND name=?',[$tenant,$yearId,$campusId,$name]))throw new \App\Exceptions\JisshiValidationException('Classe già presente per plesso e anno selezionati.');
                    execute_sql($pdo,'INSERT INTO '.table($config,'classes').' (tenant_id,campus_id,academic_year_id,code,name,level,section,group_type,status,capacity,coordinator_person_id,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                        [$tenant,$campusId,$yearId,$values[2],$name,$values[4],$values[5],$values[6],'active',$capacity,$coordinator,$values[9],jisshi_now(),jisshi_now()]);
                    $classId=(int)$pdo->lastInsertId();
                    record_history($pdo,$config,$tenant,'class',$classId,'created',(int)$user['id']);flash('Classe creata.');
                } else {
                    $classId=(int)($_POST['class_id']??0);
                    $status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                    execute_sql($pdo,'UPDATE '.table($config,'classes').' SET campus_id=?,academic_year_id=?,code=?,name=?,level=?,section=?,group_type=?,capacity=?,coordinator_person_id=?,search_name=?,status=?,updated_at=? WHERE id=? AND tenant_id=?',
                        [$campusId,$yearId,$values[2],$name,$values[4],$values[5],$values[6],$capacity,$coordinator,$values[9],$status,jisshi_now(),$classId,$tenant]);
                    record_history($pdo,$config,$tenant,'class',$classId,'updated',(int)$user['id'],$status);flash('Scheda classe aggiornata.');
                }
                audit($pdo,$config,$tenant,(int)$user['id'],'class_saved',(string)$classId);jisshi_redirect('?page=classes&class_id='.$classId);
            case 'promote_class':
                require_manage($context);
                if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria.');
                $sourceId=(int)($_POST['source_class_id']??0);$targetId=(int)($_POST['target_class_id']??0);
                if($sourceId===$targetId)throw new \App\Exceptions\JisshiValidationException('Classe di destinazione uguale alla classe di origine.');
                $source=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$sourceId,$tenant]);
                $target=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$targetId,$tenant]);
                if(!$source||!$target)throw new \App\Exceptions\JisshiValidationException('Classe non trovata.');
                require_campus_scope($context,(int)$source['campus_id']);require_campus_scope($context,(int)$target['campus_id']);
                $from=valid_date((string)($_POST['valid_from']??date('Y-m-d')),'Decorrenza');
                $students=fetch_all($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? AND status=\'active\'',[$tenant,$sourceId]);
                if(!empty($target['capacity'])){
                    $current=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? AND status=\'active\'',[$tenant,$targetId])['c']??0);
                    if($current+count($students)>(int)$target['capacity'])throw new \App\Exceptions\JisshiValidationException('Capienza della classe di destinazione insufficiente.');
                }
                $pdo->beginTransaction();
                foreach($students as $st){
                    execute_sql($pdo,'UPDATE '.table($config,'enrollments').' SET status=\'completed\',valid_to=?,updated_at=? WHERE tenant_id=? AND student_id=? AND status=\'active\'',[date('Y-m-d',strtotime($from.' -1 day')),jisshi_now(),$tenant,(int)$st['id']]);
                    execute_sql($pdo,'INSERT INTO '.table($config,'enrollments').' (tenant_id,student_id,class_id,campus_id,academic_year_id,status,enrollment_type,valid_from,previous_class_id,source,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                        [$tenant,(int)$st['id'],$targetId,(int)$target['campus_id'],(int)$target['academic_year_id'],'active','promotion',$from,$sourceId,'bulk',(int)$user['id'],jisshi_now(),jisshi_now()]);
                    execute_sql($pdo,'UPDATE '.table($config,'students').' SET class_id=?,updated_at=? WHERE id=? AND tenant_id=?',[$targetId,jisshi_now(),(int)$st['id'],$tenant]);
                    record_history($pdo,$config,$tenant,'student',(int)$st['id'],'promoted',(int)$user['id'],'class:'.$sourceId.'->'.$targetId,$from);
                }
                $pdo->commit();audit($pdo,$config,$tenant,(int)$user['id'],'class_promoted',$sourceId.'->'.$targetId.':'.count($students));
                flash(count($students).' studenti promossi/trasferiti.');jisshi_redirect('?page=classes&class_id='.$targetId);
            case 'create_subject': case 'update_subject':
                require_manage($context);
                $name=clean_text($_POST['name']??'',120,'Materia');$code=strtoupper(clean_text($_POST['code']??'',40,'Codice materia',false));
                if($action==='create_subject'){
                    if(fetch_one($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE tenant_id=? AND name=?',[$tenant,$name]))throw new \App\Exceptions\JisshiValidationException('Materia già presente.');
                    execute_sql($pdo,'INSERT INTO '.table($config,'subjects').' (tenant_id,code,name,status,created_at,updated_at) VALUES (?,?,?,?,?,?)',[$tenant,$code?:null,$name,'active',jisshi_now(),jisshi_now()]);
                    flash('Materia creata.');
                } else {
                    $id=(int)($_POST['subject_id']??0);$status=in_array($_POST['status']??'',['active','archived'],true)?$_POST['status']:'active';
                    execute_sql($pdo,'UPDATE '.table($config,'subjects').' SET code=?,name=?,status=?,updated_at=? WHERE id=? AND tenant_id=?',[$code?:null,$name,$status,jisshi_now(),$id,$tenant]);flash('Materia aggiornata.');
                }
                jisshi_redirect('?page=classes&view=subjects');
            case 'create_assignment': case 'update_assignment_status':
                require_manage($context);
                if($action==='update_assignment_status'){
                    $id=(int)($_POST['assignment_id']??0);$status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                    execute_sql($pdo,'UPDATE '.table($config,'assignments').' SET status=?,updated_at=? WHERE id=? AND tenant_id=?',[$status,jisshi_now(),$id,$tenant]);
                    audit($pdo,$config,$tenant,(int)$user['id'],'assignment_status',$id.':'.$status);flash('Assegnazione aggiornata.');jisshi_redirect('?page=classes&view=assignments');
                }
                $identityId=(int)($_POST['identity_id']??0);$classId=(int)($_POST['class_id']??0);$subjectId=(int)($_POST['subject_id']??0);
                $class=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant]);
                if(!$class||!fetch_one($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE id=? AND tenant_id=?',[$subjectId,$tenant]))throw new \App\Exceptions\JisshiValidationException('Classe o materia non trovata.');
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=? AND role=\'teacher\' AND status=\'active\'',[$tenant,$identityId]))throw new \App\Exceptions\JisshiValidationException('Docente non attivo in questa scuola.');
                $campusId=(int)($_POST['campus_id']??0)?:(int)$class['campus_id'];$yearId=(int)($_POST['academic_year_id']??0)?:(int)$class['academic_year_id'];
                require_campus_scope($context,$campusId);
                [$from,$to]=date_range($_POST);
                $role=in_array($_POST['assignment_role']??'',['teacher','coordinator','support','tutor','referent'],true)?$_POST['assignment_role']:'teacher';
                $existing=fetch_all($pdo,'SELECT * FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND class_id=? AND subject_id=? AND assignment_role=? AND status=\'active\'',[$tenant,$identityId,$classId,$subjectId,$role]);
                foreach($existing as $e)if(overlaps($from,$to,$e['valid_from'],$e['valid_to']))throw new \App\Exceptions\JisshiValidationException('Assegnazione già attiva nel periodo selezionato.');
                $person=fetch_one($pdo,'SELECT id FROM '.table($config,'people').' WHERE tenant_id=? AND identity_id=?',[$tenant,$identityId]);
                execute_sql($pdo,'INSERT INTO '.table($config,'assignments').' (tenant_id,identity_id,person_id,campus_id,academic_year_id,class_id,subject_id,assignment_role,status,valid_from,valid_to,weekly_hours,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$tenant,$identityId,$person?(int)$person['id']:null,$campusId,$yearId,$classId,$subjectId,$role,'active',$from,$to,trim((string)($_POST['weekly_hours']??''))===''?null:max(0,min(60,(float)$_POST['weekly_hours'])),jisshi_now(),jisshi_now()]);
                audit($pdo,$config,$tenant,(int)$user['id'],'assignment_created',(string)$pdo->lastInsertId());flash('Assegnazione creata.');jisshi_redirect('?page=classes&view=assignments');
            case 'create_student': case 'update_student':
                require_manage($context);
                $first=clean_text($_POST['first_name']??'',100,'Nome studente');$last=clean_text($_POST['last_name']??'',100,'Cognome studente');
                $birth=optional_date($_POST['birth_date']??'','Data di nascita');
                $status=in_array($_POST['status']??'',['active','suspended','transferred','withdrawn','archived'],true)?$_POST['status']:'active';
                $code=clean_text($_POST['code']??'',60,'Codice studente',false)?:null;
                if($action==='create_student'){
                    $classId=empty($_POST['class_id'])?null:(int)$_POST['class_id'];
                    $class=$classId?fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant]):null;
                    if($classId&&!$class)throw new \App\Exceptions\JisshiValidationException('Classe non trovata.');
                    if($class)require_campus_scope($context,(int)$class['campus_id']);
                    $search=normalize_search($last.' '.$first);
                    $duplicate=fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND search_name=? AND ((birth_date IS NULL AND ? IS NULL) OR birth_date=?) AND status!=\'archived\'',[$tenant,$search,$birth,$birth]);
                    if($duplicate)throw new \App\Exceptions\JisshiValidationException('Possibile studente duplicato già presente. Apri la scheda esistente o verifica i dati.');
                    if($code && fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND code=?',[$tenant,$code]))throw new \App\Exceptions\JisshiValidationException('Codice studente già presente.');
                    $pdo->beginTransaction();
                    $personId=ensure_person($pdo,$config,$tenant,null,$first,$last,'student',trim((string)($_POST['email']??''))?valid_email((string)$_POST['email']):null,$birth);
                    execute_sql($pdo,'UPDATE '.table($config,'people').' SET birth_place=?,fiscal_code_hash=? WHERE id=? AND tenant_id=?',
                        [clean_text($_POST['birth_place']??'',160,'Luogo di nascita',false)?:null,fiscal_hash($config,$tenant,(string)($_POST['fiscal_code']??'')),$personId,$tenant]);
                    execute_sql($pdo,'INSERT INTO '.table($config,'students').' (tenant_id,person_id,class_id,code,first_name,last_name,birth_date,status,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                        [$tenant,$personId,$classId,$code,$first,$last,$birth,$status,$search,jisshi_now(),jisshi_now()]);
                    $studentId=(int)$pdo->lastInsertId();
                    if(!$code)execute_sql($pdo,'UPDATE '.table($config,'students').' SET code=? WHERE id=? AND tenant_id=?',['STU-'.$studentId,$studentId,$tenant]);
                    if($class){
                        $from=optional_date($_POST['valid_from']??'','Decorrenza')?:date('Y-m-d');
                        execute_sql($pdo,'INSERT INTO '.table($config,'enrollments').' (tenant_id,student_id,class_id,campus_id,academic_year_id,status,enrollment_type,valid_from,source,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                            [$tenant,$studentId,$classId,(int)$class['campus_id'],(int)$class['academic_year_id'],'active','ordinary',$from,'manual',(int)$user['id'],jisshi_now(),jisshi_now()]);
                    }
                    record_history($pdo,$config,$tenant,'student',$studentId,'created',(int)$user['id'],$status);
                    $pdo->commit();
                    if(trim((string)($_POST['email']??''))!==''){
                        $email=valid_email((string)$_POST['email']);
                        $identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$email]);
                        flash_invite(create_invitation($pdo,$config,$tenant,$email,'student',(int)$user['id'],$identity?(int)$identity['id']:null,$personId,$studentId,$class?(int)$class['campus_id']:0));
                    }
                    audit($pdo,$config,$tenant,(int)$user['id'],'student_created',(string)$studentId);flash('Studente creato.');jisshi_redirect('?page=people&view=students&student_id='.$studentId);
                }
                $studentId=(int)($_POST['student_id']??0);
                $student=fetch_one($pdo,'SELECT * FROM '.table($config,'students').' WHERE id=? AND tenant_id=?',[$studentId,$tenant]);
                if(!$student)throw new \App\Exceptions\JisshiValidationException('Studente non trovato.');
                if($code && fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND code=? AND id<>?',[$tenant,$code,$studentId]))throw new \App\Exceptions\JisshiValidationException('Codice studente già presente.');
                execute_sql($pdo,'UPDATE '.table($config,'students').' SET first_name=?,last_name=?,birth_date=?,code=?,status=?,search_name=?,updated_at=? WHERE id=? AND tenant_id=?',
                    [$first,$last,$birth,$code,$status,normalize_search($last.' '.$first),jisshi_now(),$studentId,$tenant]);
                if(!empty($student['person_id']))execute_sql($pdo,'UPDATE '.table($config,'people').' SET first_name=?,last_name=?,birth_date=?,birth_place=?,status=?,search_name=?,updated_at=? WHERE id=? AND tenant_id=?',
                    [$first,$last,$birth,clean_text($_POST['birth_place']??'',160,'Luogo di nascita',false)?:null,$status==='archived'?'archived':'active',normalize_search($last.' '.$first),jisshi_now(),(int)$student['person_id'],$tenant]);
                if($status!=='active')execute_sql($pdo,'UPDATE '.table($config,'enrollments').' SET status=?,valid_to=COALESCE(valid_to,CURDATE()),updated_at=? WHERE tenant_id=? AND student_id=? AND status=\'active\'',[$status==='transferred'?'transferred':'completed',jisshi_now(),$tenant,$studentId]);
                record_history($pdo,$config,$tenant,'student',$studentId,'updated',(int)$user['id'],$status);
                audit($pdo,$config,$tenant,(int)$user['id'],'student_updated',(string)$studentId);flash('Scheda studente aggiornata.');jisshi_redirect('?page=people&view=students&student_id='.$studentId);
            case 'transfer_student': case 'bulk_students':
                require_manage($context);
                if($action==='bulk_students' && empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria per azione multipla.');
                $ids=$action==='transfer_student'?[(int)($_POST['student_id']??0)]:array_values(array_unique(array_map('intval',(array)($_POST['student_ids']??[]))));
                if(!$ids||count($ids)>500)throw new \App\Exceptions\JisshiValidationException('Seleziona da 1 a 500 studenti.');
                $bulkAction=$action==='transfer_student'?'transfer':(string)($_POST['bulk_action']??'transfer');
                $targetId=(int)($_POST['target_class_id']??($_POST['class_id']??0));
                $target=$bulkAction==='transfer'?fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$targetId,$tenant]):null;
                if($bulkAction==='transfer'&&!$target)throw new \App\Exceptions\JisshiValidationException('Classe di destinazione non trovata.');
                if($target)require_campus_scope($context,(int)$target['campus_id']);
                $from=optional_date($_POST['valid_from']??'','Decorrenza')?:date('Y-m-d');
                if($target && !empty($target['capacity'])){
                    $current=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? AND status=\'active\' AND id NOT IN ('.implode(',',array_fill(0,count($ids),'?')).')',array_merge([$tenant,$targetId],$ids))['c']??0);
                    if($current+count($ids)>(int)$target['capacity'])throw new \App\Exceptions\JisshiValidationException('Capienza della classe di destinazione insufficiente.');
                }
                $pdo->beginTransaction();$done=0;
                foreach($ids as $studentId){
                    $student=fetch_one($pdo,'SELECT * FROM '.table($config,'students').' WHERE id=? AND tenant_id=?',[$studentId,$tenant]);
                    if(!$student)continue;
                    if($bulkAction==='transfer'){
                        execute_sql($pdo,'UPDATE '.table($config,'enrollments').' SET status=\'completed\',valid_to=?,updated_at=? WHERE tenant_id=? AND student_id=? AND status=\'active\'',[date('Y-m-d',strtotime($from.' -1 day')),jisshi_now(),$tenant,$studentId]);
                        execute_sql($pdo,'INSERT INTO '.table($config,'enrollments').' (tenant_id,student_id,class_id,campus_id,academic_year_id,status,enrollment_type,valid_from,previous_class_id,source,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                            [$tenant,$studentId,$targetId,(int)$target['campus_id'],(int)$target['academic_year_id'],'active',in_array($_POST['enrollment_type']??'',['transfer','ordinary','promotion','return'],true)?$_POST['enrollment_type']:'transfer',$from,$student['class_id'],'manual',(int)$user['id'],jisshi_now(),jisshi_now()]);
                        execute_sql($pdo,'UPDATE '.table($config,'students').' SET class_id=?,status=\'active\',updated_at=? WHERE id=? AND tenant_id=?',[$targetId,jisshi_now(),$studentId,$tenant]);
                        record_history($pdo,$config,$tenant,'student',$studentId,'transferred',(int)$user['id'],'class:'.($student['class_id']??0).'->'.$targetId,$from);
                    } else {
                        $status=['activate'=>'active','suspend'=>'suspended','archive'=>'archived'][$bulkAction]??'active';
                        execute_sql($pdo,'UPDATE '.table($config,'students').' SET status=?,updated_at=? WHERE id=? AND tenant_id=?',[$status,jisshi_now(),$studentId,$tenant]);
                        if($status!=='active')execute_sql($pdo,'UPDATE '.table($config,'enrollments').' SET status=\'completed\',valid_to=COALESCE(valid_to,CURDATE()),updated_at=? WHERE tenant_id=? AND student_id=? AND status=\'active\'',[jisshi_now(),$tenant,$studentId]);
                        record_history($pdo,$config,$tenant,'student',$studentId,'status_changed',(int)$user['id'],$status);
                    }
                    $done++;
                }
                $pdo->commit();audit($pdo,$config,$tenant,(int)$user['id'],'students_bulk',$bulkAction.':'.$done);
                flash($done.' studenti aggiornati.');jisshi_redirect('?page=people&view=students'.($action==='transfer_student'?'&student_id='.$ids[0]:''));
            case 'link_guardian': case 'update_guardian_status':
                require_manage($context);
                if($action==='update_guardian_status'){
                    $id=(int)($_POST['guardian_id']??0);$status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                    execute_sql($pdo,'UPDATE '.table($config,'guardians').' SET status=?,valid_to=CASE WHEN ?=\'active\' THEN valid_to ELSE COALESCE(valid_to,CURDATE()) END,updated_at=? WHERE id=? AND tenant_id=?',[$status,$status,jisshi_now(),$id,$tenant]);
                    audit($pdo,$config,$tenant,(int)$user['id'],'guardian_status',$id.':'.$status);flash('Relazione aggiornata.');jisshi_redirect('?page=people&view=students&student_id='.(int)($_POST['student_id']??0));
                }
                $studentId=(int)($_POST['student_id']??0);
                $student=fetch_one($pdo,'SELECT s.*,c.campus_id FROM '.table($config,'students').' s LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE s.id=? AND s.tenant_id=?',[$studentId,$tenant]);
                if(!$student)throw new \App\Exceptions\JisshiValidationException('Studente non trovato.');
                $first=clean_text($_POST['first_name']??'',100,'Nome');$last=clean_text($_POST['last_name']??'',100,'Cognome');
                $email=trim((string)($_POST['email']??''))?valid_email((string)$_POST['email']):null;
                [$from,$to]=date_range($_POST);
                $identity=$email?fetch_one($pdo,'SELECT id,name FROM '.table($config,'identities').' WHERE email=?',[$email]):null;
                $personId=ensure_person($pdo,$config,$tenant,$identity?(int)$identity['id']:null,$first,$last,'guardian',$email);
                execute_sql($pdo,'UPDATE '.table($config,'people').' SET phone=COALESCE(?,phone),email=COALESCE(?,email),updated_at=? WHERE id=? AND tenant_id=?',
                    [clean_text($_POST['phone']??'',60,'Telefono',false)?:null,$email,jisshi_now(),$personId,$tenant]);
                $relationType=in_array($_POST['relation_type']??'',['parent','guardian','delegate','emergency','other'],true)?$_POST['relation_type']:'parent';
                $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'guardians').' WHERE tenant_id=? AND student_id=? AND person_id=? AND status=\'active\'',[$tenant,$studentId,$personId]);
                if($existing)throw new \App\Exceptions\JisshiValidationException('Relazione già attiva per questa persona e studente.');
                execute_sql($pdo,'INSERT INTO '.table($config,'guardians').' (tenant_id,person_id,identity_id,student_id,relation,relation_type,is_primary,parental_responsibility,can_pickup,can_view_grades,can_receive_communications,emergency_priority,status,valid_from,valid_to,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$tenant,$personId,$identity?(int)$identity['id']:null,$studentId,clean_text($_POST['relation']??'Genitore',80,'Relazione'),$relationType,empty($_POST['is_primary'])?0:1,empty($_POST['parental_responsibility'])?0:1,empty($_POST['can_pickup'])?0:1,empty($_POST['can_view_grades'])?0:1,empty($_POST['can_receive_communications'])?0:1,trim((string)($_POST['emergency_priority']??''))===''?null:max(1,min(20,(int)$_POST['emergency_priority'])),$email?'invited':'active',$from,$to,jisshi_now(),jisshi_now()]);
                $guardianId=(int)$pdo->lastInsertId();
                if($email){
                    if($identity){
                        execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,valid_from,valid_to,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=IF(status=\'active\',status,\'invited\'),updated_at=VALUES(updated_at)',
                            [(int)$identity['id'],$tenant,(int)($student['campus_id']??0),'parent','invited',$from,$to,jisshi_now(),jisshi_now()]);
                    }
                    flash_invite(create_invitation($pdo,$config,$tenant,$email,'parent',(int)$user['id'],$identity?(int)$identity['id']:null,$personId,$studentId,(int)($student['campus_id']??0),$relationType));
                }
                record_history($pdo,$config,$tenant,'student',$studentId,'guardian_linked',(int)$user['id'],'guardian:'.$guardianId,$from,$to);
                audit($pdo,$config,$tenant,(int)$user['id'],'guardian_linked',(string)$guardianId);flash('Relazione collegata.');jisshi_redirect('?page=people&view=students&student_id='.$studentId);
            case 'update_person':
                require_manage($context);
                $personId=(int)($_POST['person_id']??0);
                $first=clean_text($_POST['first_name']??'',100,'Nome');$last=clean_text($_POST['last_name']??'',100,'Cognome');
                $email=trim((string)($_POST['email']??''))?valid_email((string)$_POST['email']):null;
                $status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                execute_sql($pdo,'UPDATE '.table($config,'people').' SET first_name=?,last_name=?,email=?,phone=?,birth_date=?,birth_place=?,address=?,city=?,postal_code=?,status=?,search_name=?,updated_at=? WHERE id=? AND tenant_id=?',
                    [$first,$last,$email,clean_text($_POST['phone']??'',60,'Telefono',false)?:null,optional_date($_POST['birth_date']??'','Data di nascita'),clean_text($_POST['birth_place']??'',160,'Luogo di nascita',false)?:null,clean_text($_POST['address']??'',255,'Indirizzo',false)?:null,clean_text($_POST['city']??'',120,'Città',false)?:null,clean_text($_POST['postal_code']??'',20,'CAP',false)?:null,$status,normalize_search($last.' '.$first.' '.($email??'')),jisshi_now(),$personId,$tenant]);
                audit($pdo,$config,$tenant,(int)$user['id'],'person_updated',(string)$personId);flash('Scheda persona aggiornata.');jisshi_redirect('?page=people&view=guardians&person_id='.$personId);
            case 'create_user':
                require_manage($context);
                $role=(string)($_POST['role']??'teacher');
                if(!in_array($role,['admin','secretary','teacher','parent','student'],true))throw new \App\Exceptions\JisshiValidationException('Ruolo non valido.');
                if(empty($context['superadmin_context'])&&$context['role']!=='admin' && in_array($role,['admin','secretary'],true)){http_response_code(403);exit('Solo l’amministratore può invitare amministratori o segreteria.');}
                $first=clean_text($_POST['first_name']??($_POST['name']??''),100,'Nome');$last=clean_text($_POST['last_name']??'',100,'Cognome',false);
                if($last==='' && str_contains($first,' '))[$first,$last]=split_name($first);
                $email=valid_email((string)($_POST['email']??''));
                $campusId=(int)($_POST['campus_id']??0);require_campus_scope($context,$campusId);
                [$from,$to]=date_range($_POST);
                $identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$email]);
                $type=in_array($role,['admin','secretary','teacher'],true)?'staff':($role==='parent'?'guardian':'student');
                $personId=ensure_person($pdo,$config,$tenant,$identity?(int)$identity['id']:null,$first,$last,$type,$email);
                if($identity){
                    execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,valid_from,valid_to,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=IF(status=\'active\',status,\'invited\'),valid_from=VALUES(valid_from),valid_to=VALUES(valid_to),updated_at=VALUES(updated_at)',
                        [(int)$identity['id'],$tenant,$campusId,$role,'invited',$from,$to,jisshi_now(),jisshi_now()]);
                }
                flash_invite(create_invitation($pdo,$config,$tenant,$email,$role,(int)$user['id'],$identity?(int)$identity['id']:null,$personId,null,$campusId));
                audit($pdo,$config,$tenant,(int)$user['id'],'user_invited',$role);flash('Invito creato.');jisshi_redirect('?page=people&view=access');
            case 'resend_invite': case 'revoke_invite':
                require_manage($context);
                $invite=fetch_one($pdo,'SELECT * FROM '.table($config,'invitations').' WHERE id=? AND tenant_id=?',[(int)($_POST['invitation_id']??0),$tenant]);
                if(!$invite)throw new \App\Exceptions\JisshiValidationException('Invito non trovato.');
                if($action==='revoke_invite'){
                    execute_sql($pdo,'UPDATE '.table($config,'invitations').' SET status=\'revoked\',updated_at=? WHERE id=? AND tenant_id=?',[jisshi_now(),(int)$invite['id'],$tenant]);
                    flash('Invito revocato.');
                } else {
                    flash_invite(create_invitation($pdo,$config,$tenant,$invite['email'],$invite['role'],(int)$user['id'],$invite['identity_id']?(int)$invite['identity_id']:null,$invite['person_id']?(int)$invite['person_id']:null,$invite['student_id']?(int)$invite['student_id']:null,(int)$invite['campus_id'],$invite['relation_type']));
                    flash('Nuovo link di invito creato.');
                }
                jisshi_redirect('?page=people&view=access');
            case 'update_membership_status':
                require_manage($context);
                $membership=fetch_one($pdo,'SELECT * FROM '.table($config,'memberships').' WHERE id=? AND tenant_id=?',[(int)($_POST['membership_id']??0),$tenant]);
                if(!$membership)throw new \App\Exceptions\JisshiValidationException('Ruolo non trovato.');
                if(empty($context['superadmin_context'])&&$context['role']!=='admin' && in_array($membership['role'],['admin','secretary'],true)){http_response_code(403);exit('Permesso negato.');}
                $status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                if($membership['role']==='admin' && $status!=='active'){
                    $admins=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'memberships').' WHERE tenant_id=? AND role=\'admin\' AND status=\'active\'',[$tenant])['c']??0);
                    if($admins<=1)throw new \App\Exceptions\JisshiValidationException('Non è possibile sospendere o archiviare l’ultimo amministratore attivo.');
                }
                if((int)$membership['identity_id']===(int)$user['id'] && $status!=='active')throw new \App\Exceptions\JisshiValidationException('Non puoi sospendere il tuo ruolo corrente.');
                execute_sql($pdo,'UPDATE '.table($config,'memberships').' SET status=?,updated_at=? WHERE id=? AND tenant_id=?',[$status,jisshi_now(),(int)$membership['id'],$tenant]);
                audit($pdo,$config,$tenant,(int)$user['id'],'membership_status',$membership['id'].':'.$status);flash('Ruolo aggiornato.');jisshi_redirect('?page=people&view=staff');
            case 'create_lesson':
                require_teacher_or_manage($context);
                $teacherId=(!empty($context['superadmin_context'])?((int)($_POST['teacher_id']??0)?:(int)$user['id']):(is_teacher($context)?(int)$user['id']:(int)($_POST['teacher_id']??0)));
                $classId=(int)($_POST['class_id']??0); $subjectId=(int)($_POST['subject_id']??0);
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant])) throw new \App\Exceptions\JisshiValidationException('Classe non trovata in questa scuola.');
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE id=? AND tenant_id=?',[$subjectId,$tenant])) throw new \App\Exceptions\JisshiValidationException('Materia non trovata in questa scuola.');
                if(empty($context['superadmin_context'])&&!fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=? AND role="teacher"',[$tenant,$teacherId])) throw new \App\Exceptions\JisshiValidationException('Docente non trovato in questa scuola.');
                if(empty($context['superadmin_context'])&&is_teacher($context) && !fetch_one($pdo,'SELECT id FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND class_id=? AND subject_id=?',[$tenant,$teacherId,$classId,$subjectId])) throw new \App\Exceptions\JisshiValidationException('Non sei assegnato a questa classe e materia.');
                $lessonDate=valid_date((string)($_POST['lesson_date']??''),'Data lezione');
                $starts=(string)($_POST['starts_at']??''); $ends=(string)($_POST['ends_at']??'');
                if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$starts)||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$ends)||$ends<=$starts) throw new \App\Exceptions\JisshiValidationException('Orario lezione non valido.');
                execute_sql($pdo,'INSERT INTO '.table($config,'lessons').' (tenant_id,class_id,subject_id,teacher_id,lesson_date,starts_at,ends_at,topic,homework) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$tenant,$classId,$subjectId,$teacherId,$lessonDate,$starts,$ends,clean_text($_POST['topic']??'',500,'Argomento',false),clean_text($_POST['homework']??'',5000,'Compiti',false)]);
                flash('Lezione creata.'); jisshi_redirect('?page=lessons&lesson='.(int)$pdo->lastInsertId());
            case 'save_register':
                require_teacher_or_manage($context);
                $lessonId=(int)$_POST['lesson_id'];
                $lesson=fetch_one($pdo,'SELECT * FROM '.table($config,'lessons').' WHERE id=? AND tenant_id=?',[$lessonId,$tenant]);
                if(!$lesson) throw new \App\Exceptions\JisshiValidationException('Lezione non trovata in questa scuola.');
                if(empty($context['superadmin_context'])&&is_teacher($context)&&(int)$lesson['teacher_id']!==(int)$user['id']) throw new \App\Exceptions\JisshiValidationException('Puoi compilare solo le tue lezioni.');
                $pdo->beginTransaction();
                execute_sql($pdo,'UPDATE '.table($config,'lessons').' SET topic=?,homework=?,notes=?,signed_at=? WHERE id=? AND tenant_id=?',[clean_text($_POST['topic']??'',500,'Argomento',false),clean_text($_POST['homework']??'',5000,'Compiti',false),clean_text($_POST['notes']??'',5000,'Note',false),jisshi_now(),$lessonId,$tenant]);
                foreach((array)($_POST['attendance']??[]) as $studentId=>$status){
                    $student=fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE id=? AND tenant_id=? AND class_id=?',[(int)$studentId,$tenant,(int)$lesson['class_id']]);
                    if(!$student) continue;
                    if(!in_array($status,['present','absent','late','early_exit'],true)) $status='present';
                    execute_sql($pdo,'INSERT INTO '.table($config,'attendance').' (tenant_id,lesson_id,student_id,status,note) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),note=VALUES(note)',
                        [$tenant,$lessonId,(int)$studentId,$status,clean_text($_POST['attendance_note'][$studentId]??'',255,'Nota presenza',false)]);
                }
                $pdo->commit();
                audit($pdo,$config,$tenant,(int)$user['id'],'register_saved','Lezione '.$lessonId);
                flash('Registro salvato e lezione firmata.'); jisshi_redirect('?page=lessons&lesson='.$lessonId);
            case 'create_grade':
                require_teacher_or_manage($context);
                $student=fetch_one($pdo,'SELECT id,class_id FROM '.table($config,'students').' WHERE id=? AND tenant_id=?',[(int)($_POST['student_id']??0),$tenant]);
                if(!$student) throw new \App\Exceptions\JisshiValidationException('Studente non trovato in questa scuola.');
                $subjectId=(int)($_POST['subject_id']??0);
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE id=? AND tenant_id=?',[$subjectId,$tenant])) throw new \App\Exceptions\JisshiValidationException('Materia non trovata in questa scuola.');
                if(empty($context['superadmin_context'])&&is_teacher($context) && !fetch_one($pdo,'SELECT id FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND class_id=? AND subject_id=?',[$tenant,(int)$user['id'],(int)$student['class_id'],$subjectId])) throw new \App\Exceptions\JisshiValidationException('Non sei assegnato a questo studente e materia.');
                $gradeDate=valid_date((string)($_POST['grade_date']??date('Y-m-d')),'Data valutazione');
                execute_sql($pdo,'INSERT INTO '.table($config,'grades').' (tenant_id,student_id,subject_id,teacher_id,grade_date,value,description,published) VALUES (?,?,?,?,?,?,?,?)',
                    [$tenant,(int)$student['id'],$subjectId,(int)$user['id'],$gradeDate,clean_text($_POST['value']??'',20,'Valutazione'),clean_text($_POST['description']??'',255,'Descrizione',false),empty($_POST['published'])?0:1]);
                flash('Valutazione registrata.'); jisshi_redirect('?page=grades');
            case 'create_assessment_period':
                require_manage($context);
                $starts=valid_date((string)($_POST['starts_on']??''),'Inizio periodo');$ends=valid_date((string)($_POST['ends_on']??''),'Fine periodo');
                if($ends<$starts)throw new \App\Exceptions\JisshiValidationException('La fine del periodo deve seguire l’inizio.');
                $year=fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY is_current DESC,starts_on DESC LIMIT 1',[$tenant]);
                execute_sql($pdo,'INSERT INTO '.table($config,'assessment_periods').' (tenant_id,academic_year_id,name,period_type,starts_on,ends_on,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',[$tenant,(int)($year['id']??0),clean_text($_POST['name']??'',120,'Nome periodo'),in_array($_POST['period_type']??'',['quadrimestre','trimestre','finale','intermedio'],true)?$_POST['period_type']:'quadrimestre',$starts,$ends,'open',jisshi_now(),jisshi_now()]);
                audit($pdo,$config,$tenant,(int)$user['id'],'assessment_period_created',(string)($_POST['name']??''));flash('Periodo di valutazione creato.');jisshi_redirect('?page=grades&view=scrutini');
            case 'generate_report_cards':
                require_manage($context);
                $period=fetch_one($pdo,'SELECT * FROM '.table($config,'assessment_periods').' WHERE id=? AND tenant_id=?',[(int)($_POST['period_id']??0),$tenant]);
                $class=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[(int)($_POST['class_id']??0),$tenant]);
                if(!$period||!$class)throw new \App\Exceptions\JisshiValidationException('Periodo o classe non trovati in questa scuola.');
                $students=fetch_all($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? AND status="active"',[$tenant,(int)$class['id']]);
                $subjects=fetch_all($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE tenant_id=? AND status="active"',[$tenant]);
                $pdo->beginTransaction();try{
                foreach($students as $st){
                    execute_sql($pdo,'INSERT IGNORE INTO '.table($config,'report_cards').' (tenant_id,period_id,class_id,student_id,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$tenant,(int)$period['id'],(int)$class['id'],(int)$st['id'],'draft',jisshi_now(),jisshi_now()]);
                    $card=fetch_one($pdo,'SELECT id FROM '.table($config,'report_cards').' WHERE tenant_id=? AND period_id=? AND student_id=?',[$tenant,(int)$period['id'],(int)$st['id']]);
                    $abs=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'attendance').' a JOIN '.table($config,'lessons').' l ON l.id=a.lesson_id AND l.tenant_id=a.tenant_id WHERE a.tenant_id=? AND a.student_id=? AND a.status="absent" AND l.lesson_date BETWEEN ? AND ?',[$tenant,(int)$st['id'],$period['starts_on'],$period['ends_on']])['c']??0);
                    execute_sql($pdo,'UPDATE '.table($config,'report_cards').' SET absences=?,updated_at=? WHERE id=? AND tenant_id=?',[$abs,jisshi_now(),(int)$card['id'],$tenant]);
                    foreach($subjects as $sub){
                        $vals=array_column(fetch_all($pdo,'SELECT value FROM '.table($config,'grades').' WHERE tenant_id=? AND student_id=? AND subject_id=? AND published=1 AND grade_date BETWEEN ? AND ?',[$tenant,(int)$st['id'],(int)$sub['id'],$period['starts_on'],$period['ends_on']]),'value');
                        $nums=[];foreach($vals as $v){$n=str_replace(',','.',trim((string)$v));if(is_numeric($n))$nums[]=(float)$n;}
                        $proposal=$nums?number_format(array_sum($nums)/count($nums),2,',',''):($vals?end($vals):null);
                        execute_sql($pdo,'INSERT INTO '.table($config,'report_card_items').' (tenant_id,report_card_id,subject_id,proposed_value,created_at,updated_at) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE proposed_value=VALUES(proposed_value),updated_at=VALUES(updated_at)',[$tenant,(int)$card['id'],(int)$sub['id'],$proposal,jisshi_now(),jisshi_now()]);
                    }
                }$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
                audit($pdo,$config,$tenant,(int)$user['id'],'report_cards_generated',(string)$class['name']);flash('Bozze pagelle generate per '.count($students).' studenti.');jisshi_redirect('?page=grades&view=scrutini');
            case 'save_report_card':
                require_teacher_or_manage($context);
                $card=fetch_one($pdo,'SELECT * FROM '.table($config,'report_cards').' WHERE id=? AND tenant_id=?',[(int)($_POST['report_card_id']??0),$tenant]);
                if(!$card)throw new \App\Exceptions\JisshiValidationException('Pagella non trovata in questa scuola.');
                if(is_teacher($context)&&!fetch_one($pdo,'SELECT id FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND class_id=?',[$tenant,(int)$user['id'],(int)$card['class_id']]))throw new \App\Exceptions\JisshiValidationException('Non sei assegnato a questa classe.');
                $status=in_array($_POST['report_action']??'',['draft','approved','published'],true)?$_POST['report_action']:'draft';
                if($status==='published'&&!can_manage($context))throw new \App\Exceptions\JisshiValidationException('La pubblicazione richiede segreteria o amministratore scuola.');
                $pdo->beginTransaction();try{
                foreach((array)($_POST['final_value']??[]) as $itemId=>$value)execute_sql($pdo,'UPDATE '.table($config,'report_card_items').' SET final_value=?,competency=?,updated_at=? WHERE id=? AND tenant_id=? AND report_card_id=?',[clean_text($value,40,'Valutazione finale',false),clean_text($_POST['competency'][$itemId]??'',1000,'Competenze',false),jisshi_now(),(int)$itemId,$tenant,(int)$card['id']]);
                execute_sql($pdo,'UPDATE '.table($config,'report_cards').' SET status=?,outcome=?,behavior=?,absences=?,general_judgment=?,published_at=?,approved_by=?,updated_at=? WHERE id=? AND tenant_id=?',[$status,clean_text($_POST['outcome']??'',60,'Esito',false),clean_text($_POST['behavior']??'',80,'Comportamento',false),max(0,(int)($_POST['absences']??0)),clean_text($_POST['general_judgment']??'',5000,'Giudizio globale',false),$status==='published'?jisshi_now():$card['published_at'],$status!=='draft'?(int)$user['id']:$card['approved_by'],jisshi_now(),(int)$card['id'],$tenant]);
                $pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
                audit($pdo,$config,$tenant,(int)$user['id'],'report_card_'.$status,(string)$card['id']);flash($status==='published'?'Pagella pubblicata a studente e famiglia.':($status==='approved'?'Pagella approvata.':'Bozza pagella salvata.'));jisshi_redirect('?page=grades&view=scrutini');
            case 'create_communication':
                require_teacher_or_manage($context);
                $commClassId=empty($_POST['class_id'])?null:(int)$_POST['class_id'];
                if($commClassId!==null && !fetch_one($pdo,'SELECT id FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$commClassId,$tenant])) throw new \App\Exceptions\JisshiValidationException('Classe non trovata in questa scuola.');
                if(is_teacher($context) && $commClassId!==null && !in_array($commClassId,visible_class_ids($pdo,$config,$user,$context)??[],true)) throw new \App\Exceptions\JisshiValidationException('Non sei assegnato a questa classe.');
                execute_sql($pdo,'INSERT INTO '.table($config,'communications').' (tenant_id,class_id,author_id,title,body,created_at) VALUES (?,?,?,?,?,?)',
                    [$tenant,$commClassId,(int)$user['id'],clean_text($_POST['title']??'',190,'Titolo'),clean_text($_POST['body']??'',10000,'Messaggio'),jisshi_now()]);
                execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['notification',json_encode(['tenant_id'=>$tenant]),jisshi_now(),'pending',jisshi_now()]);
                flash('Comunicazione pubblicata.'); jisshi_redirect('?page=communications');
            case 'read_communication':
                $comm=fetch_one($pdo,'SELECT id,class_id FROM '.table($config,'communications').' WHERE id=? AND tenant_id=?',[(int)($_POST['communication_id']??0),$tenant]);
                if(!$comm) throw new \App\Exceptions\JisshiValidationException('Comunicazione non trovata.');
                $vc=visible_class_ids($pdo,$config,$user,$context);
                if($vc!==null && !empty($comm['class_id']) && !in_array((int)$comm['class_id'],$vc,true)) throw new \App\Exceptions\JisshiValidationException('Comunicazione non disponibile.');
                execute_sql($pdo,'INSERT IGNORE INTO '.table($config,'communication_reads').' (communication_id,identity_id,read_at) VALUES (?,?,?)',[(int)$comm['id'],(int)$user['id'],jisshi_now()]);
                flash('Presa visione registrata.'); jisshi_redirect('?page=communications');
            case 'create_justification':
                if(!is_parent($context)) throw new \App\Exceptions\JisshiValidationException('Solo un genitore/tutore può inviare la giustificazione.');
                $visible=visible_student_ids($pdo,$config,$user,$context);
                if(!in_array((int)$_POST['student_id'],$visible??[],true)) throw new \App\Exceptions\JisshiValidationException('Studente non collegato al tuo account.');
                $from=valid_date((string)($_POST['date_from']??''),'Data iniziale'); $to=valid_date((string)($_POST['date_to']??''),'Data finale');
                if($to<$from || strtotime($to)-strtotime($from)>366*86400) throw new \App\Exceptions\JisshiValidationException('Intervallo giustificazione non valido.');
                execute_sql($pdo,'INSERT INTO '.table($config,'justifications').' (tenant_id,student_id,guardian_id,date_from,date_to,reason,status,created_at) VALUES (?,?,?,?,?,?,?,?)',
                    [$tenant,(int)$_POST['student_id'],(int)$user['id'],$from,$to,clean_text($_POST['reason']??'',2000,'Motivo'),'pending',jisshi_now()]);
                flash('Giustificazione inviata.'); jisshi_redirect('?page=communications');
            case 'create_slot':
                require_teacher_or_manage($context);
                $slotStart=DateTimeImmutable::createFromFormat('Y-m-d\TH:i',(string)($_POST['starts_at']??''));
                if(!$slotStart) throw new \App\Exceptions\JisshiValidationException('Data e ora colloquio non valide.');
                execute_sql($pdo,'INSERT INTO '.table($config,'colloqui_slots').' (tenant_id,teacher_id,starts_at,location) VALUES (?,?,?,?)',
                    [$tenant,(int)$user['id'],$slotStart->format('Y-m-d H:i:s'),clean_text($_POST['location']??'Online',190,'Luogo',false)?:'Online']);
                flash('Disponibilità colloquio pubblicata.'); jisshi_redirect('?page=colloqui');
            case 'book_slot':
                if(!is_parent($context)) throw new \App\Exceptions\JisshiValidationException('Solo un genitore/tutore può prenotare.');
                $visible=visible_student_ids($pdo,$config,$user,$context);
                if(!in_array((int)$_POST['student_id'],$visible??[],true)) throw new \App\Exceptions\JisshiValidationException('Studente non collegato al tuo account.');
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'colloqui_slots').' WHERE id=? AND tenant_id=?',[(int)($_POST['slot_id']??0),$tenant])) throw new \App\Exceptions\JisshiValidationException('Disponibilità non trovata in questa scuola.');
                execute_sql($pdo,'INSERT INTO '.table($config,'colloqui_bookings').' (tenant_id,slot_id,guardian_id,student_id) VALUES (?,?,?,?)',
                    [$tenant,(int)$_POST['slot_id'],(int)$user['id'],(int)$_POST['student_id']]);
                flash('Colloquio prenotato.'); jisshi_redirect('?page=colloqui');
            case 'import_preview': case 'import_cancel': case 'import_commit':
                require_manage($context);
                if($action==='import_cancel'){unset($_SESSION['import_preview']);flash('Anteprima importazione annullata.');jisshi_redirect('?page=admin&view=imports');}
                if($action==='import_preview'){
                    if(empty($_FILES['csv']['tmp_name'])||!is_uploaded_file($_FILES['csv']['tmp_name'])||($_FILES['csv']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new \App\Exceptions\JisshiValidationException('File CSV non ricevuto.');
                    if((int)($_FILES['csv']['size']??0)>2*1024*1024)throw new \App\Exceptions\JisshiValidationException('File CSV troppo grande: massimo 2 MB.');
                    $raw=(string)file_get_contents($_FILES['csv']['tmp_name']);
                    if(str_starts_with($raw,"\xEF\xBB\xBF"))$raw=substr($raw,3);
                    $lines=preg_split('/\r\n|\r|\n/',$raw)?:[];
                    $firstLine='';foreach($lines as $line)if(trim($line)!==''){$firstLine=$line;break;}
                    $delimiter=substr_count($firstLine,';')>=substr_count($firstLine,',')?';':',';
                    $headers=null;$rows=[];$seen=[];$missingClasses=[];
                    $classRows=fetch_all($pdo,'SELECT id,name FROM '.table($config,'classes').' WHERE tenant_id=?',[$tenant]);
                    $classByName=[];foreach($classRows as $c)$classByName[normalize_search($c['name'])]=(int)$c['id'];
                    foreach($lines as $index=>$line){
                        if(trim($line)==='')continue;
                        $cells=str_getcsv($line,$delimiter);
                        $normalized=array_map(fn($v)=>normalize_search((string)$v),$cells);
                        if($headers===null && (in_array('nome',$normalized,true)||in_array('cognome',$normalized,true))){
                            $headers=[];
                            foreach($normalized as $pos=>$header){
                                $map=['nome'=>'first_name','name'=>'first_name','cognome'=>'last_name','classe'=>'class_name','class'=>'class_name','data nascita'=>'birth_date','data_nascita'=>'birth_date','codice'=>'code','email'=>'email'];
                                if(isset($map[$header]))$headers[$map[$header]]=$pos;
                            }
                            continue;
                        }
                        if(count($rows)>=1000)throw new \App\Exceptions\JisshiValidationException('File CSV troppo grande: massimo 1.000 righe.');
                        if($headers){
                            $get=fn($key)=>isset($headers[$key])?trim((string)($cells[$headers[$key]]??'')):'';
                            $row=['line'=>$index+1,'first_name'=>$get('first_name'),'last_name'=>$get('last_name'),'class_name'=>$get('class_name'),'birth_date'=>$get('birth_date'),'code'=>$get('code'),'email'=>$get('email'),'errors'=>[],'duplicate'=>''];
                        } else {
                            $cells=array_pad(array_map('trim',$cells),6,'');
                            $row=['line'=>$index+1,'first_name'=>$cells[0],'last_name'=>$cells[1],'class_name'=>$cells[2],'birth_date'=>$cells[3],'code'=>$cells[4],'email'=>$cells[5],'errors'=>[],'duplicate'=>''];
                        }
                        if($row['first_name']===''||$row['last_name']==='')$row['errors'][]='Nome o cognome mancante';
                        if($row['birth_date']!==''){
                            $d=DateTimeImmutable::createFromFormat('Y-m-d',$row['birth_date'])?:DateTimeImmutable::createFromFormat('d/m/Y',$row['birth_date']);
                            if(!$d)$row['errors'][]='Data di nascita non valida';else $row['birth_date']=$d->format('Y-m-d');
                        }
                        if($row['email']!=='' && !filter_var($row['email'],FILTER_VALIDATE_EMAIL))$row['errors'][]='Email non valida';
                        $key=normalize_search($row['last_name'].' '.$row['first_name']).'|'.$row['birth_date'].'|'.strtolower($row['code']);
                        if(isset($seen[$key]))$row['duplicate']='riga '.$seen[$key].' dello stesso file';else $seen[$key]=$row['line'];
                        if(!$row['duplicate']){
                            $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND (search_name=? AND ((birth_date IS NULL AND ?=\'\') OR birth_date=?) OR (?<>\'\' AND code=?)) LIMIT 1',
                                [$tenant,normalize_search($row['last_name'].' '.$row['first_name']),$row['birth_date'],$row['birth_date'],$row['code'],$row['code']]);
                            if($existing)$row['duplicate']='scheda esistente #'.(int)$existing['id'];
                        }
                        if($row['class_name']!=='' && !isset($classByName[normalize_search($row['class_name'])]))$missingClasses[$row['class_name']]=$row['class_name'];
                        $rows[]=$row;
                    }
                    $_SESSION['import_preview']=['tenant_id'=>$tenant,'created_at'=>time(),'rows'=>$rows,'missing_classes'=>array_values($missingClasses)];
                    flash('Verifica completata: '.count($rows).' righe. Controlla anteprima prima di confermare.');
                    jisshi_redirect('?page=admin&view=imports');
                }
                $preview=$_SESSION['import_preview']??null;
                if(!is_array($preview)||(int)($preview['tenant_id']??0)!==$tenant)throw new \App\Exceptions\JisshiValidationException('Anteprima importazione non disponibile. Carica nuovamente il file.');
                if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria.');
                $createClasses=!empty($_POST['create_classes']);$duplicateMode=(string)($_POST['duplicate_mode']??'skip');
                $campus=fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND status=\'active\' ORDER BY is_primary DESC,id LIMIT 1',[$tenant]);
                $year=fetch_one($pdo,'SELECT id,starts_on FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY is_current DESC,starts_on DESC LIMIT 1',[$tenant]);
                $created=0;$updated=0;$skipped=0;$errors=0;
                $pdo->beginTransaction();
                foreach($preview['rows'] as $row){
                    if(!empty($row['errors'])){$errors++;continue;}
                    $classId=null;
                    if($row['class_name']!==''){
                        $class=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE tenant_id=? AND name=? ORDER BY academic_year_id DESC LIMIT 1',[$tenant,$row['class_name']]);
                        if(!$class && $createClasses){
                            execute_sql($pdo,'INSERT INTO '.table($config,'classes').' (tenant_id,campus_id,academic_year_id,name,status,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
                                [$tenant,(int)($campus['id']??0),(int)($year['id']??0),$row['class_name'],'active',normalize_search($row['class_name']),jisshi_now(),jisshi_now()]);
                            $classId=(int)$pdo->lastInsertId();$class=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant]);
                        } elseif($class)$classId=(int)$class['id'];
                        else{$skipped++;continue;}
                    }
                    $existing=fetch_one($pdo,'SELECT * FROM '.table($config,'students').' WHERE tenant_id=? AND (search_name=? AND ((birth_date IS NULL AND ?=\'\') OR birth_date=?) OR (?<>\'\' AND code=?)) LIMIT 1',
                        [$tenant,normalize_search($row['last_name'].' '.$row['first_name']),$row['birth_date'],$row['birth_date'],$row['code'],$row['code']]);
                    if($existing){
                        if($duplicateMode==='update_missing'){
                            execute_sql($pdo,'UPDATE '.table($config,'students').' SET birth_date=COALESCE(birth_date,?),code=COALESCE(NULLIF(code,\'\'),?),class_id=COALESCE(class_id,?),updated_at=? WHERE id=? AND tenant_id=?',
                                [$row['birth_date']?:null,$row['code']?:null,$classId,jisshi_now(),(int)$existing['id'],$tenant]);$updated++;
                        } else $skipped++;
                        continue;
                    }
                    $personId=ensure_person($pdo,$config,$tenant,null,$row['first_name'],$row['last_name'],'student',$row['email']?:null,$row['birth_date']?:null);
                    execute_sql($pdo,'INSERT INTO '.table($config,'students').' (tenant_id,person_id,class_id,code,first_name,last_name,birth_date,status,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                        [$tenant,$personId,$classId,$row['code']?:null,$row['first_name'],$row['last_name'],$row['birth_date']?:null,'active',normalize_search($row['last_name'].' '.$row['first_name']),jisshi_now(),jisshi_now()]);
                    $studentId=(int)$pdo->lastInsertId();
                    if(!$row['code'])execute_sql($pdo,'UPDATE '.table($config,'students').' SET code=? WHERE id=? AND tenant_id=?',['STU-'.$studentId,$studentId,$tenant]);
                    if($classId){
                        $class=fetch_one($pdo,'SELECT * FROM '.table($config,'classes').' WHERE id=? AND tenant_id=?',[$classId,$tenant]);
                        execute_sql($pdo,'INSERT INTO '.table($config,'enrollments').' (tenant_id,student_id,class_id,campus_id,academic_year_id,status,enrollment_type,valid_from,source,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                            [$tenant,$studentId,$classId,(int)($class['campus_id']??0),(int)($class['academic_year_id']??0),'active','ordinary',$year['starts_on']??date('Y-m-d'),'import',(int)$user['id'],jisshi_now(),jisshi_now()]);
                    }
                    record_history($pdo,$config,$tenant,'student',$studentId,'imported',(int)$user['id']);
                    $created++;
                }
                $pdo->commit();
                unset($_SESSION['import_preview']);
                $_SESSION['import_report']=['created'=>$created,'updated'=>$updated,'skipped'=>$skipped,'errors'=>$errors];
                audit($pdo,$config,$tenant,(int)$user['id'],'students_imported',$created.'/'.$updated.'/'.$skipped.'/'.$errors);
                flash('Importati '.$created.' studenti. Aggiornati '.$updated.', saltati '.$skipped.', errori '.$errors.'.');
                jisshi_redirect('?page=admin&view=imports');
            case 'setup_mfa':{ require_current_password($pdo,$config,(int)$user['id']);$alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$secret='';for($i=0;$i<32;$i++)$secret.=$alphabet[random_int(0,31)];$_SESSION['mfa_pending_secret']=$secret;flash('Segreto MFA generato: inseriscilo nell’app autenticatore e conferma con il codice.');jisshi_redirect('?page=security');}
            case 'enable_mfa':{ require_current_password($pdo,$config,(int)$user['id']);$secret=(string)($_SESSION['mfa_pending_secret']??'');$counter=$secret!==''?totp_verify_counter($secret,(string)($_POST['mfa_code']??'')):null;if($counter===null)throw new \App\Exceptions\JisshiValidationException('Codice MFA non valido.');
                $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($secret,'aes-256-gcm',integration_crypt_key($config),OPENSSL_RAW_DATA,$iv,$tag);
                execute_sql($pdo,'INSERT INTO '.table($config,'identity_mfa').' (identity_id,secret_encrypted,enabled,last_counter,created_at,updated_at) VALUES (?,?,1,?,?,?) ON DUPLICATE KEY UPDATE secret_encrypted=VALUES(secret_encrypted),enabled=1,last_counter=VALUES(last_counter),updated_at=VALUES(updated_at)',[(int)$user['id'],json_encode(['iv'=>base64_encode($iv),'tag'=>base64_encode($tag),'ciphertext'=>base64_encode($cipher)]),$counter,jisshi_now(),jisshi_now()]);
                unset($_SESSION['mfa_pending_secret']);audit($pdo,$config,$tenant,(int)$user['id'],'mfa_enabled','');flash('MFA attiva.');jisshi_redirect('?page=security');}
            case 'disable_mfa':{ require_current_password($pdo,$config,(int)$user['id']);$mfa=mfa_secret($pdo,$config,(int)$user['id']);$counter=$mfa?totp_verify_counter($mfa['secret'],(string)($_POST['mfa_code']??'')):null;if($counter===null||($mfa['last_counter']!==null&&$counter<=$mfa['last_counter']))throw new \App\Exceptions\JisshiValidationException('Codice MFA non valido o già utilizzato.');
                execute_sql($pdo,'UPDATE '.table($config,'identity_mfa').' SET enabled=0,last_counter=?,updated_at=? WHERE identity_id=?',[$counter,jisshi_now(),(int)$user['id']]);audit($pdo,$config,$tenant,(int)$user['id'],'mfa_disabled','');flash('MFA disattivata.');jisshi_redirect('?page=security');}
            case 'generate_recovery_codes':{
                $identity=fetch_one($pdo,'SELECT password_hash FROM '.table($config,'identities').' WHERE id=?',[(int)$user['id']]);
                if(!$identity||!password_verify((string)($_POST['current_password']??''),(string)$identity['password_hash']))throw new \App\Exceptions\JisshiValidationException('Password attuale non corretta.');
                $codes=[];$pdo->beginTransaction();execute_sql($pdo,'DELETE FROM '.table($config,'identity_recovery_codes').' WHERE identity_id=?',[(int)$user['id']]);
                for($i=0;$i<10;$i++){$raw=strtoupper(bin2hex(random_bytes(5)));$code=substr($raw,0,5).'-'.substr($raw,5,5);$codes[]=$code;execute_sql($pdo,'INSERT INTO '.table($config,'identity_recovery_codes').' (identity_id,code_hash,created_at) VALUES (?,?,?)',[(int)$user['id'],hash('sha256',$raw),jisshi_now()]);}
                $pdo->commit();$_SESSION['recovery_codes_once']=$codes;audit($pdo,$config,$tenant,(int)$user['id'],'recovery_codes_generated','');flash('Codici di recupero generati.');jisshi_redirect('?page=security#recupero');}
            case 'revoke_session':{
                execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE id=? AND identity_id=? AND session_hash<>?',[jisshi_now(),(int)($_POST['session_id']??0),(int)$user['id'],hash('sha256',session_id())]);
                audit($pdo,$config,$tenant,(int)$user['id'],'session_revoked','');flash('Sessione revocata.');jisshi_redirect('?page=security#sessioni');}
            case 'revoke_other_sessions':{
                execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL AND session_hash<>?',[jisshi_now(),(int)$user['id'],hash('sha256',session_id())]);
                audit($pdo,$config,$tenant,(int)$user['id'],'other_sessions_revoked','');flash('Altre sessioni revocate.');jisshi_redirect('?page=security#sessioni');}
            case 'revoke_passkey':{
                execute_sql($pdo,'UPDATE '.table($config,'webauthn_credentials').' SET revoked_at=? WHERE id=? AND identity_id=?',[jisshi_now(),(int)($_POST['credential_id']??0),(int)$user['id']]);
                audit($pdo,$config,$tenant,(int)$user['id'],'passkey_revoked','');flash('Passkey revocata.');jisshi_redirect('?page=security#passkey');}
            case 'create_api_token':{ if(empty($context['superadmin_context'])&&!in_array($context['role'],['admin','secretary'],true))throw new \App\Exceptions\JisshiValidationException('Token API riservati ad amministrazione e segreteria.');
                $raw=bin2hex(random_bytes(32));$days=max(1,min(365,(int)($_POST['expires_days']??90)));$rate=max(1,min(1000,(int)($_POST['rate_limit']??120)));
                execute_sql($pdo,'INSERT INTO '.table($config,'api_tokens').' (tenant_id,name,token_hash,scopes,status,expires_at,rate_limit_per_minute,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?)',[$tenant,trim((string)($_POST['name']??'API'))?:'API',hash('sha256',$raw),in_array($_POST['scopes']??'',['read','read,reports','reports'],true)?$_POST['scopes']:'read','active',date('Y-m-d H:i:s',time()+$days*86400),$rate,(int)$user['id'],jisshi_now()]);
                audit($pdo,$config,$tenant,(int)$user['id'],'api_token_created','');flash('Token API creato: copialo ora, non verrà mostrato di nuovo: '.$raw);jisshi_redirect('?page=modules&module=report');}
            case 'revoke_api_token':{ if(empty($context['superadmin_context'])&&!in_array($context['role'],['admin','secretary'],true))throw new \App\Exceptions\JisshiValidationException('Token API riservati ad amministrazione e segreteria.');
                execute_sql($pdo,'UPDATE '.table($config,'api_tokens').' SET status="revoked" WHERE tenant_id=? AND id=?',[$tenant,(int)($_POST['token_id']??0)]);
                audit($pdo,$config,$tenant,(int)$user['id'],'api_token_revoked','');flash('Token API revocato.');jisshi_redirect('?page=modules&module=report');}
            case 'create_webhook':{ if(empty($context['superadmin_context'])&&!in_array($context['role'],['admin','secretary'],true))throw new \App\Exceptions\JisshiValidationException('Webhook riservati ad amministrazione e segreteria.');
                $url=validate_webhook_url((string)($_POST['url']??''));$secret=bin2hex(random_bytes(32));
                execute_sql($pdo,'INSERT INTO '.table($config,'webhook_subscriptions').' (tenant_id,name,url,secret_encrypted,events,status,created_by,created_at) VALUES (?,?,?,?,?,?,?,?)',[$tenant,trim((string)($_POST['name']??'Webhook'))?:'Webhook',$url,secret_encrypt($config,$secret),'module.status_changed','active',(int)$user['id'],jisshi_now()]);
                audit($pdo,$config,$tenant,(int)$user['id'],'webhook_created','');flash('Webhook creato: copia ora il segreto di firma, non verrà mostrato di nuovo: '.$secret);jisshi_redirect('?page=modules&module=report');}
            case 'revoke_webhook':{ if(empty($context['superadmin_context'])&&!in_array($context['role'],['admin','secretary'],true))throw new \App\Exceptions\JisshiValidationException('Webhook riservati ad amministrazione e segreteria.');
                execute_sql($pdo,'UPDATE '.table($config,'webhook_subscriptions').' SET status="revoked" WHERE tenant_id=? AND id=?',[$tenant,(int)($_POST['webhook_id']??0)]);
                audit($pdo,$config,$tenant,(int)$user['id'],'webhook_revoked','');flash('Webhook revocato.');jisshi_redirect('?page=modules&module=report');}
            case 'create_module_record':{
                $module=(string)($_POST['module']??'');$defs=module_definitions();if(!isset($defs[$module])||!can_manage_module($context,$module))throw new \App\Exceptions\JisshiValidationException('Modulo non autorizzato.');
                $type=(string)($_POST['record_type']??'');$title=clean_text($_POST['title']??'',220,'Titolo');
                if(!in_array($type,$defs[$module]['types'],true))throw new \App\Exceptions\JisshiValidationException('Tipo record non valido.');
                $amount=trim((string)($_POST['amount']??''));if($amount!==''&&!is_numeric(str_replace(',','.',$amount)))throw new \App\Exceptions\JisshiValidationException('Importo non valido.');$cents=$amount===''?null:(int)round(((float)str_replace(',','.',$amount))*100);if($cents!==null&&$cents<0)throw new \App\Exceptions\JisshiValidationException('Importo non valido.');
                $quantity=trim((string)($_POST['quantity']??''));if($quantity!==''&&!is_numeric(str_replace(',','.',$quantity)))throw new \App\Exceptions\JisshiValidationException('Quantità non valida.');
                $starts=trim((string)($_POST['starts_at']??''));$ends=trim((string)($_POST['ends_at']??''));
                $starts=$starts?date('Y-m-d H:i:s',strtotime($starts)?:throw new \App\Exceptions\JisshiValidationException('Data inizio non valida.')):null;
                $ends=$ends?date('Y-m-d H:i:s',strtotime($ends)?:throw new \App\Exceptions\JisshiValidationException('Data fine non valida.')):null;
                if($starts&&$ends&&$ends<$starts)throw new \App\Exceptions\JisshiValidationException('La fine precede l’inizio.');
                $visibility=in_array($_POST['visibility']??'',['staff','published','restricted'],true)?$_POST['visibility']:'staff';
                if($module==='inclusione'&&$visibility==='published')$visibility='restricted';
                $meta=module_metadata_from_post($module);module_create_guard($module,$type,$meta,$cents,$starts,$ends,optional_date($_POST['due_date']??'','Scadenza'));$personId=module_validate_link($pdo,$config,$tenant,'people',$_POST['person_id']??0,'Persona');if($module==='personale'&&$personId&&$starts&&$ends){$overlap=fetch_one($pdo,'SELECT id FROM '.table($config,'module_records').' WHERE tenant_id=? AND module="personale" AND person_id=? AND status NOT IN ("completed","archived","cancelled") AND starts_at IS NOT NULL AND ends_at IS NOT NULL AND starts_at<? AND ends_at>?',[$tenant,$personId,$ends,$starts]);if($overlap)throw new \App\Exceptions\JisshiValidationException('Sovrapposizione con un altro record personale attivo per la stessa persona.');}
                if($module==='libri'&&!empty($meta['isbn'])){
                    $isbn=strtoupper(preg_replace('/[^0-9X]/','',(string)$meta['isbn']));$valid=false;
                    if(strlen($isbn)===13&&ctype_digit($isbn)){$sum=0;for($i=0;$i<13;$i++)$sum+=(int)$isbn[$i]*($i%2?3:1);$valid=$sum%10===0;}
                    elseif(strlen($isbn)===10){$sum=0;for($i=0;$i<10;$i++)$sum+=(10-$i)*($isbn[$i]==='X'?10:(int)$isbn[$i]);$valid=$sum%11===0;}
                    if(!$valid)throw new \App\Exceptions\JisshiValidationException('ISBN non valido.');
                    $meta['isbn']=$isbn;
                }
                if($module==='libri'&&in_array($type,['prestito','comodato'],true)&&!empty($meta['copy_code'])){
                    $active=fetch_all($pdo,'SELECT metadata FROM '.table($config,'module_records').' WHERE tenant_id=? AND module="libri" AND record_type IN ("prestito","comodato") AND status NOT IN ("completed","archived","cancelled")',[$tenant]);
                    foreach($active as $row){$m=json_decode((string)$row['metadata'],true);if(is_array($m)&&strcasecmp((string)($m['copy_code']??''),(string)$meta['copy_code'])===0)throw new \App\Exceptions\JisshiValidationException('Copia già in prestito/comodato attivo.');}
                }
                $pdo->beginTransaction();
                execute_sql($pdo,'INSERT INTO '.table($config,'module_records').' (tenant_id,module,record_type,title,status,visibility,student_id,class_id,campus_id,subject_id,person_id,starts_at,ends_at,due_date,amount_cents,quantity,unit,reference_code,details,metadata,retention_until,search_name,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                 [$tenant,$module,$type,$title,'draft',$visibility,module_validate_link($pdo,$config,$tenant,'students',$_POST['student_id']??0,'Studente'),module_validate_link($pdo,$config,$tenant,'classes',$_POST['class_id']??0,'Classe'),module_validate_link($pdo,$config,$tenant,'campuses',$_POST['campus_id']??0,'Plesso'),module_validate_link($pdo,$config,$tenant,'subjects',$_POST['subject_id']??0,'Materia'),$personId,$starts,$ends,optional_date($_POST['due_date']??'','Scadenza'),$cents,$quantity===''?null:(float)str_replace(',','.',$quantity),clean_text($_POST['unit']??'',40,'Unità',false)?:null,clean_text($_POST['reference_code']??'',120,'Riferimento',false)?:null,clean_text($_POST['details']??'',5000,'Dettagli',false)?:null,json_encode($meta,JSON_UNESCAPED_UNICODE),optional_date($_POST['retention_until']??'','Conservazione'),normalize_search($title.' '.$type.' '.($_POST['reference_code']??'')), (int)$user['id'],jisshi_now(),jisshi_now()]);
                $recordId=(int)$pdo->lastInsertId();module_event($pdo,$config,$tenant,$recordId,'created',null,'draft',(int)$user['id']);
                audit($pdo,$config,$tenant,(int)$user['id'],'module_record_created',$module.':'.$type);$pdo->commit();flash('Record creato in bozza in '.$defs[$module]['name'].'.');jisshi_redirect('?page=modules&module='.$module.'&record_id='.$recordId);}
            case 'update_module_status':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new \App\Exceptions\JisshiValidationException('Record non autorizzato.');
                $module=(string)$record['module'];$defs=module_definitions();$status=(string)($_POST['status']??'');
                if(!in_array($status,module_allowed_transitions($defs[$module],(string)$record['status']),true))throw new \App\Exceptions\JisshiValidationException('Transizione di stato non consentita da '.module_status_label((string)$record['status']).'.');
                $record=module_transition_guard($pdo,$config,$tenant,$record,$status,(int)$user['id']);$pdo->beginTransaction();execute_sql($pdo,'UPDATE '.table($config,'module_records').' SET status=?,reference_code=?,metadata=?,updated_at=? WHERE tenant_id=? AND id=?',[$status,$record['reference_code']??null,$record['metadata']??null,jisshi_now(),$tenant,$recordId]);
                module_event($pdo,$config,$tenant,$recordId,'status_changed',(string)$record['status'],$status,(int)$user['id'],(string)($_POST['note']??''));
                audit($pdo,$config,$tenant,(int)$user['id'],'module_record_status',$module.':'.$status);$pdo->commit();webhook_queue_event($pdo,$config,$tenant,'module.status_changed',['module'=>$module,'record_id'=>$recordId,'status_from'=>(string)$record['status'],'status_to'=>$status]);if($module==='comunicazioni'&&$status==='published')enqueue_job($pdo,$config,'notification_delivery',['tenant_id'=>$tenant,'record_id'=>$recordId,'channels'=>['push','email'],'message'=>'Nuova comunicazione disponibile in Jisshi']);flash('Stato record aggiornato.');jisshi_redirect('?page=modules&module='.$module.'&record_id='.$recordId);}
            case 'add_module_item':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new \App\Exceptions\JisshiValidationException('Record non autorizzato.');
                if($record['module']==='protocollo'&&in_array($record['status'],['registered','sent','archived'],true)&&!in_array((string)($_POST['item_type']??''),['pec','firma','conservazione','pubblicazione','accesso'],true))throw new \App\Exceptions\JisshiValidationException('Record di protocollo registrato: sono ammessi solo eventi PEC, firma, conservazione, pubblicazione o accesso.');
                $module=(string)$record['module'];$itemType=(string)($_POST['item_type']??'');if(!isset(module_item_definitions($module)[$itemType]))throw new \App\Exceptions\JisshiValidationException('Tipo elemento non valido per questa area.');
                $itemStatus=in_array($_POST['item_status']??'',['planned','active','completed'],true)?$_POST['item_status']:'planned';
                $amount=trim((string)($_POST['item_amount']??''));if($amount!==''&&!is_numeric(str_replace(',','.',$amount)))throw new \App\Exceptions\JisshiValidationException('Importo elemento non valido.');$cents=$amount===''?null:(int)round(((float)str_replace(',','.',$amount))*100);if($cents!==null&&$cents<0)throw new \App\Exceptions\JisshiValidationException('Importo elemento non valido.');
                $quantity=trim((string)($_POST['item_quantity']??''));if($quantity!==''&&!is_numeric(str_replace(',','.',$quantity)))throw new \App\Exceptions\JisshiValidationException('Quantità elemento non valida.');$qty=$quantity===''?null:(float)str_replace(',','.',$quantity);if($qty!==null&&$qty<0)throw new \App\Exceptions\JisshiValidationException('Quantità elemento non valida.');
                $starts=trim((string)($_POST['item_starts_at']??''));$ends=trim((string)($_POST['item_ends_at']??''));
                $starts=$starts?date('Y-m-d H:i:s',strtotime($starts)?:throw new \App\Exceptions\JisshiValidationException('Data inizio elemento non valida.')):null;
                $ends=$ends?date('Y-m-d H:i:s',strtotime($ends)?:throw new \App\Exceptions\JisshiValidationException('Data fine elemento non valida.')):null;
                if($starts&&$ends&&$ends<$starts)throw new \App\Exceptions\JisshiValidationException('La fine elemento precede l’inizio.');
                if($itemStatus==='completed'&&$module==='pagamenti'&&$itemType==='pagamento'&&$record['amount_cents']!==null){$sum=(int)(fetch_one($pdo,'SELECT COALESCE(SUM(amount_cents),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="pagamento" AND status="completed"',[$tenant,$recordId])['s']??0);if($sum+($cents??0)>(int)$record['amount_cents'])throw new \App\Exceptions\JisshiValidationException('Pagamenti completati superiori all’importo del record.');}
                if($itemStatus==='completed'&&$module==='pcto'&&$itemType==='ore'&&$record['quantity']!==null){$sum=(float)(fetch_one($pdo,'SELECT COALESCE(SUM(quantity),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="ore" AND status="completed"',[$tenant,$recordId])['s']??0);if($sum+($qty??0)>(float)$record['quantity'])throw new \App\Exceptions\JisshiValidationException('Ore completate superiori alle ore previste del percorso.');}
                execute_sql($pdo,'INSERT INTO '.table($config,'module_items').' (tenant_id,record_id,item_type,title,status,student_id,person_id,starts_at,ends_at,due_date,amount_cents,quantity,unit,reference_code,details,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                 [$tenant,$recordId,$itemType,clean_text($_POST['item_title']??'',220,'Titolo elemento'),$itemStatus,module_validate_link($pdo,$config,$tenant,'students',$_POST['item_student_id']??0,'Studente'),module_validate_link($pdo,$config,$tenant,'people',$_POST['item_person_id']??0,'Persona'),$starts,$ends,optional_date($_POST['item_due_date']??'','Scadenza elemento'),$cents,$qty,clean_text($_POST['item_unit']??'',40,'Unità elemento',false)?:null,clean_text($_POST['item_reference']??'',120,'Riferimento elemento',false)?:null,clean_text($_POST['item_details']??'',5000,'Dettagli elemento',false)?:null,(int)$user['id'],jisshi_now(),jisshi_now()]);
                module_event($pdo,$config,$tenant,$recordId,'item_added',(string)$record['status'],(string)$record['status'],(int)$user['id'],$itemType);
                audit($pdo,$config,$tenant,(int)$user['id'],'module_item_added',$module.':'.$itemType);flash('Elemento verticale aggiunto.');jisshi_redirect('?page=modules&module='.$module.'&record_id='.$recordId);}
            case 'update_module_item_status':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new \App\Exceptions\JisshiValidationException('Record non autorizzato.');
                $status=in_array($_POST['item_status']??'',['planned','active','completed','cancelled'],true)?$_POST['item_status']:'completed';
                $item=fetch_one($pdo,'SELECT * FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND id=?',[$tenant,$recordId,(int)($_POST['item_id']??0)]);if(!$item)throw new \App\Exceptions\JisshiValidationException('Elemento non disponibile.');
                if($status==='completed'&&$record['module']==='pagamenti'&&$item['item_type']==='pagamento'&&$record['amount_cents']!==null&&$item['status']!=='completed'){$sum=(int)(fetch_one($pdo,'SELECT COALESCE(SUM(amount_cents),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="pagamento" AND status="completed"',[$tenant,$recordId])['s']??0);if($sum+(int)($item['amount_cents']??0)>(int)$record['amount_cents'])throw new \App\Exceptions\JisshiValidationException('Pagamenti completati superiori all’importo del record.');}
                if($status==='completed'&&$record['module']==='pcto'&&$item['item_type']==='ore'&&$record['quantity']!==null&&$item['status']!=='completed'){$sum=(float)(fetch_one($pdo,'SELECT COALESCE(SUM(quantity),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="ore" AND status="completed"',[$tenant,$recordId])['s']??0);if($sum+(float)($item['quantity']??0)>(float)$record['quantity'])throw new \App\Exceptions\JisshiValidationException('Ore completate superiori alle ore previste del percorso.');}
                execute_sql($pdo,'UPDATE '.table($config,'module_items').' SET status=?,updated_at=? WHERE tenant_id=? AND record_id=? AND id=?',[$status,jisshi_now(),$tenant,$recordId,(int)$item['id']]);
                module_event($pdo,$config,$tenant,$recordId,'item_status_changed',(string)$record['status'],(string)$record['status'],(int)$user['id'],(string)$item['item_type'].':'.$status);
                audit($pdo,$config,$tenant,(int)$user['id'],'module_item_status',(string)$record['module']);flash('Elemento verticale aggiornato.');jisshi_redirect('?page=modules&module='.$record['module'].'&record_id='.$recordId);}
            case 'apply_module_template': case 'snapshot_module_recipients': case 'generate_module_instalments':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new \App\Exceptions\JisshiValidationException('Record non disponibile per il ruolo attivo.');
                $created=$action==='apply_module_template'?module_apply_template($pdo,$config,$record,(int)$user['id']):($action==='snapshot_module_recipients'?module_snapshot_recipients($pdo,$config,$record,(int)$user['id']):module_generate_instalments($pdo,$config,$record,(int)$user['id'],(int)($_POST['instalments']??0)));
                audit($pdo,$config,$tenant,(int)$user['id'],$action,(string)$record['module'].':'.$created);
                flash($created.' elementi creati.');jisshi_redirect('?page=modules&module='.$record['module'].'&record_id='.$recordId);}
            case 'add_module_participant':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new \App\Exceptions\JisshiValidationException('Record non autorizzato.');
                $identityId=(int)($_POST['identity_id']??0);
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=? AND status=\'active\'',[$tenant,$identityId]))throw new \App\Exceptions\JisshiValidationException('Utente non collegato alla scuola attiva.');
                $role=clean_text($_POST['participant_role']??'partecipante',60,'Ruolo partecipante');
                execute_sql($pdo,'INSERT INTO '.table($config,'module_participants').' (tenant_id,record_id,identity_id,participant_role,can_view,created_by,created_at) VALUES (?,?,?,?,1,?,?) ON DUPLICATE KEY UPDATE can_view=1',[$tenant,$recordId,$identityId,$role,(int)$user['id'],jisshi_now()]);
                module_event($pdo,$config,$tenant,$recordId,'participant_added',(string)$record['status'],(string)$record['status'],(int)$user['id'],$role);
                audit($pdo,$config,$tenant,(int)$user['id'],'module_participant_added',(string)$record['module']);flash('Partecipante aggiunto.');jisshi_redirect('?page=modules&module='.$record['module'].'&record_id='.$recordId);}
            case 'acknowledge_module': case 'sign_module':{
                $recordId=(int)($_POST['record_id']??0);$record=module_record_for_user($pdo,$config,$user,$context,$recordId);if(!$record)throw new \App\Exceptions\JisshiValidationException('Record non disponibile.');
                $participant=fetch_one($pdo,'SELECT * FROM '.table($config,'module_participants').' WHERE tenant_id=? AND record_id=? AND identity_id=?',[$tenant,$recordId,(int)$user['id']]);
                if(!$participant)throw new \App\Exceptions\JisshiValidationException('Presa visione/firma riservata ai partecipanti collegati.');
                if($action==='acknowledge_module')execute_sql($pdo,'UPDATE '.table($config,'module_participants').' SET acknowledged_at=COALESCE(acknowledged_at,?) WHERE id=? AND tenant_id=?',[jisshi_now(),(int)$participant['id'],$tenant]);
                else execute_sql($pdo,'UPDATE '.table($config,'module_participants').' SET signed_at=COALESCE(signed_at,?),signature_method=\'firma_elettronica_semplice\' WHERE id=? AND tenant_id=?',[jisshi_now(),(int)$participant['id'],$tenant]);
                module_event($pdo,$config,$tenant,$recordId,$action==='acknowledge_module'?'acknowledged':'signed',(string)$record['status'],(string)$record['status'],(int)$user['id']);
                audit($pdo,$config,$tenant,(int)$user['id'],$action,(string)$record['module']);flash($action==='acknowledge_module'?'Presa visione registrata.':'Firma elettronica semplice registrata.');jisshi_redirect('?page=modules&module='.$record['module'].'&record_id='.$recordId);}
            case 'upload_module_attachment':{
                $recordId=(int)($_POST['record_id']??0);$record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[$tenant,$recordId]);
                if(!$record||!can_manage_module($context,(string)$record['module']))throw new \App\Exceptions\JisshiValidationException('Record non autorizzato.');
                if(empty($_FILES['attachment']['tmp_name'])||!is_uploaded_file($_FILES['attachment']['tmp_name'])||($_FILES['attachment']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new \App\Exceptions\JisshiValidationException('Documento non ricevuto.');
                $size=(int)($_FILES['attachment']['size']??0);if($size<=0||$size>10*1024*1024)throw new \App\Exceptions\JisshiValidationException('Documento troppo grande: massimo 10 MB.');
                $mime=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES['attachment']['tmp_name'])?:'application/octet-stream';
                $allowed=['application/pdf','image/png','image/jpeg','text/plain','text/csv','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/vnd.oasis.opendocument.text','application/vnd.oasis.opendocument.spreadsheet'];
                if(!in_array($mime,$allowed,true))throw new \App\Exceptions\JisshiValidationException('Formato documento non consentito.');
                $original=mb_substr(basename((string)($_FILES['attachment']['name']??'documento')),0,255);$versionNo=1+(int)(fetch_one($pdo,'SELECT COALESCE(MAX(version_no),0) v FROM '.table($config,'module_attachments').' WHERE tenant_id=? AND record_id=? AND original_name=?',[$tenant,$recordId,$original])['v']??0);$stored=bin2hex(random_bytes(16)).'.bin';$dir=module_attachment_dir();
                if(!move_uploaded_file($_FILES['attachment']['tmp_name'],$dir.'/'.$stored))throw new \App\Exceptions\JisshiValidationException('Salvataggio documento non riuscito.');
                @chmod($dir.'/'.$stored,0600);$sha=hash_file('sha256',$dir.'/'.$stored);
                execute_sql($pdo,'INSERT INTO '.table($config,'module_attachments').' (tenant_id,record_id,original_name,stored_name,mime_type,size_bytes,sha256,classification,version_no,retention_until,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',[$tenant,$recordId,$original,$stored,$mime,$size,$sha,in_array($_POST['classification']??'',['internal','restricted','published'],true)?$_POST['classification']:'internal',$versionNo,optional_date($_POST['retention_until']??'','Conservazione'),(int)$user['id'],jisshi_now()]);
                module_event($pdo,$config,$tenant,$recordId,'attachment_added',(string)$record['status'],(string)$record['status'],(int)$user['id'],$original);
                audit($pdo,$config,$tenant,(int)$user['id'],'module_attachment_added',(string)$record['module']);flash('Documento caricato come versione '.$versionNo.' e verificato con checksum.');jisshi_redirect('?page=modules&module='.$record['module'].'&record_id='.$recordId);}
            case 'bulk_memberships': {
                require_manage($context); if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria per azione multipla.');
                $ids=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['identity_ids']??[])))));if(!$ids||count($ids)>500)throw new \App\Exceptions\JisshiValidationException('Seleziona da 1 a 500 utenti.');
                $bulk=(string)($_POST['bulk_action']??'');$done=0;
                foreach($ids as $identityId){
                    if($bulk==='revoke_sessions'){if(fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=?',[$tenant,$identityId])){execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[jisshi_now(),$identityId]);$done++;}continue;}
                    $status=['activate'=>'active','suspend'=>'suspended','archive'=>'archived'][$bulk]??null;if(!$status)throw new \App\Exceptions\JisshiValidationException('Azione multipla non valida.');
                    if($identityId===(int)$user['id']&&$status!=='active')continue; if(empty($context['superadmin_context'])&&$context['role']!=='admin'&&fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=? AND role IN (\'admin\',\'secretary\')',[$tenant,$identityId]))continue;
                    $stmt=$pdo->prepare('UPDATE '.table($config,'memberships').' SET status=?,updated_at=? WHERE tenant_id=? AND identity_id=?');$stmt->execute([$status,jisshi_now(),$tenant,$identityId]);if($stmt->rowCount()>0)$done++;}
                audit($pdo,$config,$tenant,(int)$user['id'],'memberships_bulk',$bulk.':'.$done);flash($done.' utenti aggiornati in questa scuola.');jisshi_redirect('?page=people&view=users');}
            case 'import_users_preview': {
                require_manage($context);$_SESSION['user_import_preview_tenant']=['tenant_id'=>$tenant,'rows'=>user_import_preview_from_upload(false)];flash('Anteprima importazione utenti pronta.');jisshi_redirect('?page=people&view=users');}
            case 'import_users_cancel': require_manage($context);unset($_SESSION['user_import_preview_tenant']);flash('Anteprima importazione annullata.');jisshi_redirect('?page=people&view=users');
            case 'import_users_commit': {
                require_manage($context);if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria.');
                $preview=$_SESSION['user_import_preview_tenant']??null;if(!is_array($preview)||(int)($preview['tenant_id']??0)!==$tenant)throw new \App\Exceptions\JisshiValidationException('Anteprima importazione non disponibile per questa scuola.');
                $created=0;$skipped=0;$pdo->beginTransaction();
                foreach($preview['rows']??[] as $row){if(!empty($row['errors'])||!empty($row['duplicate'])){$skipped++;continue;}
                    if(empty($context['superadmin_context'])&&$context['role']!=='admin'&&in_array($row['role'],['admin','secretary'],true)){$skipped++;continue;}
                    $campusId=0;if(!empty($row['campus_code'])){$campus=fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND code=?',[$tenant,$row['campus_code']]);$campusId=(int)($campus['id']??0);require_campus_scope($context,$campusId);}
                    $identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$row['email']]);
                    $type=in_array($row['role'],['admin','secretary','teacher'],true)?'staff':($row['role']==='parent'?'guardian':'student');
                    $personId=ensure_person($pdo,$config,$tenant,$identity?(int)$identity['id']:null,$row['first_name'],$row['last_name'],$type,$row['email']);
                    if($identity)execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=IF(status=\'active\',status,\'invited\'),updated_at=VALUES(updated_at)',[(int)$identity['id'],$tenant,$campusId,$row['role'],'invited',jisshi_now(),jisshi_now()]);
                    create_invitation($pdo,$config,$tenant,$row['email'],$row['role'],(int)$user['id'],$identity?(int)$identity['id']:null,$personId,null,$campusId);$created++;}
                $pdo->commit();unset($_SESSION['user_import_preview_tenant']);audit($pdo,$config,$tenant,(int)$user['id'],'users_imported','created='.$created.' skipped='.$skipped);flash('Importazione utenti completata: '.$created.' inviti creati, '.$skipped.' righe saltate.');jisshi_redirect('?page=people&view=users');}
            case 'user_reset_link': case 'user_revoke_sessions': {
                require_manage($context);if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria.');
                $identityId=(int)($_POST['identity_id']??0);if(!fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=?',[$tenant,$identityId]))throw new \App\Exceptions\JisshiValidationException('Utente non presente in questa scuola.'); if(empty($context['superadmin_context'])&&$context['role']!=='admin'&&fetch_one($pdo,'SELECT id FROM '.table($config,'memberships').' WHERE tenant_id=? AND identity_id=? AND role IN (\'admin\',\'secretary\')',[$tenant,$identityId]))throw new \App\Exceptions\JisshiValidationException('Solo l’amministratore può reimpostare o revocare sessioni di amministrazione/segreteria.');
                if($action==='user_reset_link'){if(is_superadmin($pdo,$config,$identityId)&&empty($context['superadmin_context']))throw new \App\Exceptions\JisshiValidationException('Reset superadmin non consentito.');$_SESSION['reset_link']=create_reset_link($pdo,$config,$identityId,(int)$user['id'],$tenant);flash('Link di reset sicuro generato.');}
                else{execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[jisshi_now(),$identityId]);audit($pdo,$config,$tenant,(int)$user['id'],'user_sessions_revoked','target='.$identityId);flash('Sessioni utente revocate.');}
                jisshi_redirect('?page=people&view=users&user_id='.$identityId);}
            case 'start_impersonation': {
                if(empty($context['superadmin_context']))throw new \App\Exceptions\JisshiValidationException('Impersonificazione riservata al superadmin.');
                if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria.');
                require_current_password($pdo,$config,(int)$user['id']);
                $reason=clean_text($_POST['reason']??'',300,'Motivo impersonificazione');if(mb_strlen($reason)<10)throw new \App\Exceptions\JisshiValidationException('Il motivo deve contenere almeno 10 caratteri.');
                $duration=max(5,min(60,(int)($_POST['duration_minutes']??15)));if(!in_array($duration,[5,15,30,60],true))$duration=15;
                $membership=fetch_one($pdo,'SELECT m.*,t.status tenant_status,i.name target_name,i.status identity_status FROM '.table($config,'memberships').' m JOIN '.table($config,'tenants').' t ON t.id=m.tenant_id JOIN '.table($config,'identities').' i ON i.id=m.identity_id WHERE m.id=? AND m.tenant_id=?',[(int)($_POST['membership_id']??0),$tenant]);
                if(!$membership||$membership['status']!=='active'||$membership['tenant_status']!=='active'||($membership['identity_status']??'active')!=='active')throw new \App\Exceptions\JisshiValidationException('Utente, scuola o ruolo non disponibili per impersonificazione.');
                if((int)$membership['identity_id']===(int)$user['id']||is_superadmin($pdo,$config,(int)$membership['identity_id']))throw new \App\Exceptions\JisshiValidationException('Impersonificazione non consentita per questo account.');
                $_SESSION['impersonation']=['actor_id'=>(int)$user['id'],'actor_name'=>$user['name'],'target_id'=>(int)$membership['identity_id'],'target_name'=>$membership['target_name'],'tenant_id'=>$tenant,'membership_id'=>(int)$membership['id'],'role'=>$membership['role'],'reason'=>$reason,'started_at'=>time(),'expires_at'=>time()+$duration*60];
                $_SESSION['membership_id']=(int)$membership['id'];$_SESSION['context_mode']='tenant';unset($_SESSION['superadmin_context'],$_SESSION['platform_tenant_id']);
                audit($pdo,$config,$tenant,(int)$user['id'],'impersonation_started','target='.(int)$membership['identity_id'].' role='.$membership['role'].' duration='.$duration.' reason='.$reason);
                session_regenerate_id(true);rotate_csrf();flash('Impersonificazione avviata per '.$duration.' minuti.');jisshi_redirect('?page=dashboard');}
            case 'stop_impersonation': {
                $imp=end_impersonation($pdo,$config,'manual');flash($imp?'Impersonificazione terminata.':'Nessuna impersonificazione attiva.');jisshi_redirect('?page=platform&view=users'.($imp?'&user_id='.(int)$imp['target_id']:''));}
            default:
                throw new \App\Exceptions\JisshiValidationException('Azione non riconosciuta.');
        }
    } catch(\App\Exceptions\JisshiValidationException $e){
        if($pdo->inTransaction())$pdo->rollBack();
        flash($e->getMessage(),'error'); jisshi_redirect(str_contains($action,'module')?'?page=modules&module='.urlencode((string)($_POST['module']??'segreteria')):'?page=dashboard');
        if($pdo->inTransaction())$pdo->rollBack();
        flash($e->getMessage(),'error'); jisshi_redirect('?page=platform');
    } catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('Jisshi tenant action failed: '.get_class($e));
        flash('Operazione non riuscita. Riprova o controlla i dati inseriti.','error'); jisshi_redirect('?page=dashboard');
    }
}

