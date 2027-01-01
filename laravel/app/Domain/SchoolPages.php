<?php
declare(strict_types=1);
/* Modulo dominio Jisshi eseguito dal runtime Laravel. */
function dashboard_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant = (int)$context['tenant_id'];
    $visibleStudents = visible_student_ids($pdo,$config,$user,$context);
    $visibleClassesForCounts = visible_class_ids($pdo,$config,$user,$context);
    $counts = [
        'Studenti' => $visibleStudents === null ? (int)(fetch_one($pdo, 'SELECT COUNT(*) c FROM '.table($config,'students').' WHERE tenant_id=?', [$tenant])['c'] ?? 0) : count($visibleStudents),
        'Classi' => $visibleClassesForCounts === null ? (int)(fetch_one($pdo, 'SELECT COUNT(*) c FROM '.table($config,'classes').' WHERE tenant_id=?', [$tenant])['c'] ?? 0) : count($visibleClassesForCounts),
        'Lezioni oggi' => (int)(fetch_one($pdo, 'SELECT COUNT(*) c FROM '.table($config,'lessons').' WHERE tenant_id=? AND lesson_date=?', [$tenant, date('Y-m-d')])['c'] ?? 0),
    ];
    $body = page_header($context, 'Buongiorno, ' . explode(' ', $user['name'])[0], 'Centro attività · '.role_label($context['role'])).'<section class="section" data-area="overview"><h2>Oggi e prossimi passi</h2><p class="muted">Lezioni, comunicazioni e attività da completare per il contesto selezionato.</p></section>';
    $body .= '<div class="grid" data-area="overview">';
    foreach ($counts as $label=>$value) $body .= '<article class="tile"><small>'.h($label).'</small><strong>'.$value.'</strong><p>Aggiornato in tempo reale.</p></article>';
    $lessons = fetch_all($pdo,
        'SELECT l.*, c.name class_name, s.name subject_name, i.name teacher_name FROM '.table($config,'lessons').' l '
        .'JOIN '.table($config,'classes').' c ON c.id=l.class_id AND c.tenant_id=l.tenant_id '
        .'JOIN '.table($config,'subjects').' s ON s.id=l.subject_id AND s.tenant_id=l.tenant_id '
        .'JOIN '.table($config,'identities').' i ON i.id=l.teacher_id '
        .'WHERE l.tenant_id=? AND l.lesson_date>=? ORDER BY l.lesson_date,l.starts_at LIMIT 6',
        [$tenant, date('Y-m-d')]);
    $visibleClasses=visible_class_ids($pdo,$config,$user,$context);
    if($visibleClasses!==null)$lessons=array_values(array_filter($lessons,fn($l)=>in_array((int)$l['class_id'],$visibleClasses,true)));
    $body .= '<article class="tile wide"><small>Prossime lezioni</small>';
    if (!$lessons) $body .= empty_state('Nessuna lezione programmata', 'Le prossime lezioni compariranno qui.');
    foreach ($lessons as $lesson) {
        $body .= '<div class="row"><div><strong>'.h(substr($lesson['starts_at'],0,5).' · '.$lesson['subject_name']).'</strong><br><span class="muted">'
            .h($lesson['class_name'].' · '.$lesson['teacher_name'].' · '.date('d/m/Y', strtotime($lesson['lesson_date']))).'</span></div>'
            .'<a class="btn secondary" href="?page=lessons&lesson='.(int)$lesson['id'].'">Apri</a></div>';
    }
    $last = setting($pdo, $config, 'last_maintenance') ?: 'mai';
    $mode = setting($pdo, $config, 'cron_mode') ?: ($config['cron_mode'] ?? 'none');
    $modeLabel = ['none'=>'Automatica senza cron','cronjob'=>'cron-job.org','hosting'=>'Cron hosting'][$mode] ?? $mode;
    $body .= '</article>';
    if (!in_array($context['role'], ['parent', 'student'], true)) {
        $body .= '<article class="tile"><small>Manutenzione</small><strong class="text-value">'.h($modeLabel).'</strong><p>Ultima esecuzione: '.h($last).'</p></article>';
    }
    $body .= '</div>';
    if(can_manage($context)){$qc=registry_counts($pdo,$config,$tenant);$body.='<section class="section"><div class="section-heading"><div><h2>Da completare</h2><p>Controlli anagrafici prioritari per la segreteria.</p></div><a class="btn secondary" href="?page=admin&view=quality">Qualità dati</a></div><div class="quality-grid"><a class="quality-card" href="?page=people&view=students&quality=without_class"><strong>'.$qc['students_without_class'].'</strong><span>Studenti senza classe</span></a><a class="quality-card" href="?page=people&view=students&quality=without_guardian"><strong>'.$qc['students_without_guardian'].'</strong><span>Studenti senza tutore</span></a><a class="quality-card" href="?page=people&view=access"><strong>'.$qc['pending_invites'].'</strong><span>Inviti in attesa</span></a><a class="quality-card" href="?page=admin&view=quality"><strong>'.$qc['possible_duplicates'].'</strong><span>Possibili duplicati</span></a></div></section>';}
    $deadlines=fetch_all($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND due_date IS NOT NULL AND due_date<=DATE_ADD(CURDATE(),INTERVAL 30 DAY) AND status NOT IN ("completed","archived","cancelled","paid","closed") ORDER BY due_date,module LIMIT 100',[$tenant]);
    $deadlines=array_values(array_filter($deadlines,fn($r)=>module_can_view($pdo,$config,$user,$context,$r)));
    $body.='<section class="section"><h2>Scadenze e attività</h2>';
    if(!$deadlines)$body.=empty_state('Nessuna scadenza imminente','Le attività con scadenza entro 30 giorni compariranno qui.');
    foreach(array_slice($deadlines,0,10) as $r)$body.='<div class="row"><div><strong>'.h($r['title']).'</strong><br><span class="muted">'.h((module_definitions()[$r['module']]['name']??$r['module']).' · '.module_status_label((string)$r['status']).' · scadenza '.date('d/m/Y',strtotime((string)$r['due_date']))).'</span></div><a class="btn secondary" href="?page=modules&module='.h($r['module']).'&record_id='.(int)$r['id'].'">Apri</a></div>';
    $body.='</section>';
    $comms = fetch_all($pdo, 'SELECT * FROM '.table($config,'communications').' WHERE tenant_id=? ORDER BY created_at DESC LIMIT 20', [$tenant]);
    if($visibleClasses!==null)$comms=array_slice(array_values(array_filter($comms,fn($c)=>empty($c['class_id'])||in_array((int)$c['class_id'],$visibleClasses,true))),0,3);
    $body .= '<section class="section"><h2>Ultime comunicazioni</h2>';
    if (!$comms) $body .= empty_state('Nessuna comunicazione', 'Le comunicazioni della scuola compariranno qui.');
    foreach ($comms as $comm) $body .= '<div class="row"><div><strong>'.h($comm['title']).'</strong><br><span class="muted">'.h(mb_strimwidth($comm['body'],0,140,'…')).'</span></div><span class="pill">'.h(date('d/m/Y', strtotime($comm['created_at']))).'</span></div>';
    return $body . '</section>';
}

function classes_page(PDO $pdo, array $config, array $context): string {
    if(!can_manage($context) && !is_teacher($context)) return page_header($context,'Classi e plessi').'<section class="section">'.empty_state('Area non disponibile','Le classi collegate al tuo account sono visibili da registro e comunicazioni.').'</section>';
    $tenant=(int)$context['tenant_id'];
    $view=(string)($_GET['view']??'classes');
    if(!in_array($view,['classes','config','campuses','years','subjects','assignments'],true))$view='classes';
    $body=page_header($context,'Classi e plessi','Organizzazione, anni scolastici e assegnazioni').invite_flash_html();
    $body.=tabs_html('classes',$view,['classes'=>'Classi e gruppi','config'=>'Configurazione guidata','campuses'=>'Plessi','years'=>'Anni scolastici','subjects'=>'Materie','assignments'=>'Assegnazioni']);
    $campuses=fetch_all($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE tenant_id=? ORDER BY is_primary DESC,status,name',[$tenant]);
    foreach($campuses as &$campusOption)$campusOption['display_name']=$campusOption['name'].(!empty($campusOption['is_primary'])?' · principale':''); unset($campusOption);
    $primaryCampus=primary_campus($pdo,$config,$tenant);
    $years=fetch_all($pdo,'SELECT * FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY starts_on DESC',[$tenant]);
    $subjects=fetch_all($pdo,'SELECT * FROM '.table($config,'subjects').' WHERE tenant_id=? ORDER BY status,name',[$tenant]);
    $people=fetch_all($pdo,'SELECT p.*,i.email FROM '.table($config,'people').' p LEFT JOIN '.table($config,'identities').' i ON i.id=p.identity_id WHERE p.tenant_id=? AND p.status=\'active\' ORDER BY p.last_name,p.first_name LIMIT 500',[$tenant]);
    foreach($people as &$person)$person['full_name']=$person['last_name'].' '.$person['first_name'];
    unset($person);
    $q=normalize_search((string)($_GET['q']??''));
    [$page,$perPage,$offset]=pagination_params();
    if($view==='config'){
        $profiles=fetch_all($pdo,'SELECT sp.*,cp.name campus_name FROM '.table($config,'school_profiles').' sp LEFT JOIN '.table($config,'campuses').' cp ON cp.id=sp.campus_id AND cp.tenant_id=sp.tenant_id WHERE sp.tenant_id=? ORDER BY sp.level_code,cp.name',[$tenant]);
        $lookupCode=normalize_reference_code((string)($_GET['lookup_code']??''));
        $lookup=$lookupCode?reference_lookup($pdo,$config,$lookupCode):null;
        $level=(string)($_GET['level_code']??level_from_reference($lookup,'primaria'));
        if(!isset(school_presets()[$level]))$level='primaria';
        $preset=school_presets()[$level];
        $selectedSections=isset($_GET['sections'])?(array)$_GET['sections']:$preset['sections'];
        $previewClasses=[];
        for($grade=1;$grade<=$preset['years'];$grade++)foreach($selectedSections as $section)$previewClasses[]=$grade.'ª '.strtoupper((string)$section);
        $body.='<section class="section detail-card"><h2>Configurazione guidata</h2><p class="muted">Percorso, tipologia, sezioni A–Z e indirizzo vengono dichiarati una sola volta. Anni, classi e materie derivano dal preset e restano modificabili come eccezioni.</p>'
            .'<form method="get" class="toolbar lookup-form"><input type="hidden" name="page" value="classes"><input type="hidden" name="view" value="config"><label class="toolbar-search">Codice meccanografico / riferimento<input name="lookup_code" value="'.h($lookupCode).'" placeholder="Es. RMIC000001"></label><button class="btn secondary">Cerca e precompila</button></form>';
        if($lookupCode)$body.=$lookup?'<div class="alert success"><strong>'.h($lookup['name']).'</strong> · '.h(trim(($lookup['municipality']??'').' '.($lookup['province']??'').' '.($lookup['region']??''))).'<br><span class="muted">Fonte: '.h($lookup['source_name'].' '.$lookup['source_version'].' · '.($lookup['license']??'')).'</span></div>':'<div class="alert info" role="status">'.h(reference_lookup_message($pdo,$config,$lookupCode,$lookup)).'</div>';
        if(!$campuses)$body.='<div class="alert info"><strong>Nessun plesso collegato.</strong> Crea prima la sede principale, poi applica la configurazione. <a href="?page=classes&view=campuses">Crea il plesso principale</a></div>';
        $body.='<form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="apply_school_preset"><input type="hidden" name="source_reference_code" value="'.h($lookupCode).'">'
            .'<label>Ordine / percorso<select name="level_code">';
        $tenantLevels=tenant_level_codes($pdo,$config,$tenant); foreach(school_presets() as $code=>$item){if($tenantLevels && !in_array($code,$tenantLevels,true) && $code!==$level)continue;$body.='<option value="'.h($code).'"'.($code===$level?' selected':'').'>'.h($item['label'].' · '.$item['years'].' anni').'</option>';}
        $body.='</select></label><label>Tipologia<select name="school_type"><option value="statale"'.(($lookup['school_type']??'')==='statale'?' selected':'').'>Statale</option><option value="paritaria"'.(($lookup['school_type']??'')==='paritaria'?' selected':'').'>Paritaria</option><option value="privata"'.(($lookup['school_type']??'')==='privata'?' selected':'').'>Privata</option></select></label>'
            .'<label>Plesso collegato<select name="campus_id">'.select_options($campuses,'id','display_name',$primaryCampus['id']??null,'Seleziona').'</select><span class="field-help">Il plesso principale è preselezionato.</span></label>'
            .'<label>Anno scolastico<select name="academic_year_id">'.select_options($years,'id','label',null,'Seleziona').'</select></label>'
            .section_toggles($selectedSections)
            .'<label>Indirizzo / opzione di studio<select name="study_track_code">'.track_options().'</select></label>'
            .'<label>Capienza predefinita<input name="capacity" type="number" min="1" max="200" placeholder="Ereditata dalle classi generate"></label>'
            .'<label class="checkbox"><input type="checkbox" name="generate_classes" value="1" checked> Genera classi anno × sezione</label>'
            .'<label class="checkbox"><input type="checkbox" name="generate_subjects" value="1" checked> Crea materie del preset</label></div>'
            .'<div class="alert info"><strong>Anteprima:</strong> '.h(implode(', ',$previewClasses)).'<br>Materie: '.h(implode(', ',$preset['subjects'])).'</div>'
            .'<div class="actions"><span class="muted">Le classi esistenti non vengono duplicate.</span><button class="btn primary">Applica configurazione</button></div></form></section>';
        $body.='<section class="section"><h2>Profili configurati</h2><div class="table-wrap"><table><thead><tr><th scope="col">Ordine</th><th scope="col">Plesso</th><th scope="col">Anni</th><th scope="col">Sezioni</th><th scope="col">Indirizzo</th><th scope="col">Origine</th></tr></thead><tbody>';
        foreach($profiles as $profile)$body.='<tr><td><strong>'.h(school_presets()[$profile['level_code']]['label']??$profile['level_code']).'</strong></td><td>'.h($profile['campus_name']?:'Istituzione').'</td><td>'.(int)$profile['years_count'].'</td><td>'.h($profile['sections']).'</td><td>'.h($profile['study_track_name']?:'—').'</td><td>'.h($profile['source_reference_code']?:$profile['inherited_from']).'</td></tr>';
        return $body.'</tbody></table></div></section>';
    }
    if($view==='campuses'){
        if(!$campuses)$body.='<section class="section empty-state"><span class="pill">Primo passaggio</span><h2>Crea il plesso principale</h2><p>Questa istituzione non ha ancora sedi collegate. Definisci la prima sede: verrà marcata automaticamente come principale e potrà essere affiancata da altri plessi.</p></section>';
        if(can_manage($context))$body.='<section class="section"><h2>'.($campuses?'Nuovo plesso collegato':'Prima sede/plesso').'</h2><p class="muted">'.($campuses?'Aggiungi una sede collegata all’istituzione. Solo un plesso può essere principale.':'La prima sede creata sarà il plesso principale dell’istituzione.').'</p><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_campus"><label>Codice interno<input name="code" placeholder="SEDE"></label><label>Nome plesso<input name="name" required placeholder="Sede centrale"></label><label>Codice meccanografico / riferimento<input name="reference_code" placeholder="Es. RMEE000001"></label><label>Indirizzo<input name="address"></label><label>Comune<input name="city"></label><label>CAP<input name="postal_code" inputmode="numeric"></label><label>Provincia<input name="province"></label><label>Regione<input name="region"></label><label>Telefono<input name="phone" type="tel"></label><label>Email<input name="email" type="email"></label>'
            .($campuses?'<label class="checkbox full"><input type="checkbox" name="is_primary" value="1"> Imposta come plesso principale</label>':'<input type="hidden" name="is_primary" value="1"><p class="muted full"><strong>Plesso principale:</strong> sì, prima sede dell’istituzione.</p>')
            .'</div><div class="actions"><span></span><button class="btn primary">'.($campuses?'Aggiungi plesso':'Crea plesso principale').'</button></div></form></section>';
        $body.='<section class="section"><h2>Plessi collegati</h2>';
        if(!$campuses)$body.='<p class="muted">Nessun plesso collegato.</p>';
        else{
            $body.='<div class="table-wrap"><table><thead><tr><th scope="col">Plesso</th><th scope="col">Codici</th><th scope="col">Contatti</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
            foreach($campuses as $c){
                $body.='<tr><td><strong>'.h($c['name']).'</strong>'.(!empty($c['is_primary'])?' <span class="badge">Principale</span>':'').'<br><span class="muted">'.h(trim(($c['address']??'').' '.($c['city']??'').' '.($c['province']??''))).'</span></td><td>'.h($c['code']).(!empty($c['reference_code'])?'<br><span class="muted">'.h($c['reference_code']).'</span>':'').'</td><td>'.h(trim(($c['email']??'').' '.($c['phone']??''))?:'—').'</td><td>'.status_badge($c['status']).'</td><td>';
                if(can_manage($context)){
                    if(empty($c['is_primary']) && $context['role']==='admin')$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="set_primary_campus"><input type="hidden" name="campus_id" value="'.(int)$c['id'].'"><button class="btn secondary">Rendi principale</button></form>';
                    $body.='<details><summary>Modifica</summary><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_campus"><input type="hidden" name="campus_id" value="'.(int)$c['id'].'"><label>Codice interno<input name="code" value="'.h($c['code']).'" required></label><label>Nome plesso<input name="name" value="'.h($c['name']).'" required></label><label>Codice meccanografico / riferimento<input name="reference_code" value="'.h($c['reference_code']??'').'"></label><label>Indirizzo<input name="address" value="'.h($c['address']).'"></label><label>Comune<input name="city" value="'.h($c['city']).'"></label><label>CAP<input name="postal_code" value="'.h($c['postal_code']??'').'"></label><label>Provincia<input name="province" value="'.h($c['province']??'').'"></label><label>Regione<input name="region" value="'.h($c['region']??'').'"></label><label>Telefono<input name="phone" type="tel" value="'.h($c['phone']??'').'"></label><label>Email<input name="email" type="email" value="'.h($c['email']??'').'"></label><label>Stato<select name="status"><option value="active"'.($c['status']==='active'?' selected':'').'>Attivo</option><option value="suspended"'.($c['status']==='suspended'?' selected':'').'>Sospeso</option><option value="archived"'.($c['status']==='archived'?' selected':'').'>Archiviato</option></select></label>'
                        .'<label class="checkbox"><input type="checkbox" name="is_primary" value="1"'.(!empty($c['is_primary'])?' checked':'').'> Plesso principale</label></div><div class="actions"><span class="muted">Il cambio principale è registrato.</span><button class="btn secondary">Salva</button></div></form></details>';
                }
                $body.='</td></tr>';
            }
            $body.='</tbody></table></div>';
        }
        return $body.'</section>';
    }
    if($view==='years'){
        if(can_manage($context))$body.='<section class="section"><h2>Nuovo anno scolastico</h2><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_year"><label>Etichetta<input name="label" required placeholder="2027/2028"></label><label>Stato<select name="status"><option value="planned">Pianificato</option><option value="active">Attivo</option><option value="archived">Archiviato</option></select></label><label>Inizio<input name="starts_on" type="date" required></label><label>Fine<input name="ends_on" type="date" required></label><label class="checkbox full"><input type="checkbox" name="is_current" value="1"> Anno corrente</label></div><div class="actions"><span></span><button class="btn primary">Aggiungi anno</button></div></form></section>';
        $body.='<section class="section"><h2>Anni scolastici</h2><div class="table-wrap"><table><thead><tr><th scope="col">Anno</th><th scope="col">Periodo</th><th scope="col">Corrente</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
        foreach($years as $y){
            $body.='<tr><td><strong>'.h($y['label']).'</strong></td><td>'.h(date('d/m/Y',strtotime($y['starts_on'])).' – '.date('d/m/Y',strtotime($y['ends_on']))).'</td><td>'.((int)$y['is_current']?'<span class="badge">Corrente</span>':'—').'</td><td>'.status_badge($y['status']==='planned'?'pending':$y['status']).'</td><td>';
            if(can_manage($context))$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_year"><input type="hidden" name="year_id" value="'.(int)$y['id'].'"><label>Stato<select name="status"><option value="planned"'.($y['status']==='planned'?' selected':'').'>Pianificato</option><option value="active"'.($y['status']==='active'?' selected':'').'>Attivo</option><option value="archived"'.($y['status']==='archived'?' selected':'').'>Archiviato</option></select></label><label class="checkbox"><input type="checkbox" name="is_current" value="1"'.((int)$y['is_current']?' checked':'').'> Corrente</label><button class="btn secondary">Salva</button></form>';
            $body.='</td></tr>';
        }
        return $body.'</tbody></table></div></section>';
    }
    if($view==='subjects'){
        if(can_manage($context))$body.='<section class="section"><h2>Nuova materia</h2><form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_subject"><label>Codice<input name="code" placeholder="MAT"></label><label>Materia<input name="name" placeholder="Matematica" required></label><button class="btn primary">Aggiungi materia</button></form></section>';
        $body.='<section class="section"><h2>Materie</h2><div class="table-wrap"><table><thead><tr><th scope="col">Materia</th><th scope="col">Codice</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
        foreach($subjects as $sub){
            $body.='<tr><td><strong>'.h($sub['name']).'</strong></td><td>'.h($sub['code']?:'—').'</td><td>'.status_badge($sub['status']).'</td><td>';
            if(can_manage($context))$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_subject"><input type="hidden" name="subject_id" value="'.(int)$sub['id'].'"><label>Codice<input name="code" value="'.h($sub['code']).'"></label><label>Nome<input name="name" value="'.h($sub['name']).'" required></label><label>Stato<select name="status"><option value="active"'.($sub['status']==='active'?' selected':'').'>Attiva</option><option value="archived"'.($sub['status']==='archived'?' selected':'').'>Archiviata</option></select></label><button class="btn secondary">Salva</button></form>';
            $body.='</td></tr>';
        }
        return $body.'</tbody></table></div></section>';
    }
    $classesAll=fetch_all($pdo,'SELECT c.*,cp.name campus_name,y.label year_label,COUNT(DISTINCT s.id) students,COUNT(DISTINCT a.id) assignments FROM '.table($config,'classes').' c LEFT JOIN '.table($config,'campuses').' cp ON cp.id=c.campus_id AND cp.tenant_id=c.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=c.academic_year_id AND y.tenant_id=c.tenant_id LEFT JOIN '.table($config,'students').' s ON s.class_id=c.id AND s.tenant_id=c.tenant_id AND s.status=\'active\' LEFT JOIN '.table($config,'assignments').' a ON a.class_id=c.id AND a.tenant_id=c.tenant_id AND a.status=\'active\' WHERE c.tenant_id=? GROUP BY c.id ORDER BY y.starts_on DESC,cp.name,c.name',[$tenant]);
    if($view==='assignments'){
        $teachers=fetch_all($pdo,'SELECT i.id,i.name,i.email,p.id person_id FROM '.table($config,'memberships').' m JOIN '.table($config,'identities').' i ON i.id=m.identity_id LEFT JOIN '.table($config,'people').' p ON p.tenant_id=m.tenant_id AND p.identity_id=i.id WHERE m.tenant_id=? AND m.role=\'teacher\' AND m.status=\'active\' ORDER BY i.name',[$tenant]);
        if(can_manage($context)){
            $body.='<section class="section"><h2>Nuova assegnazione</h2><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_assignment">'
                .'<label>Docente/personale<select name="identity_id" required>'.select_options($teachers,'id','name',null,'Seleziona').'</select></label>'
                .'<label>Classe/gruppo<select name="class_id" required>'.select_options($classesAll,'id','name',null,'Seleziona').'</select></label>'
                .'<label>Materia<select name="subject_id" required>'.select_options($subjects,'id','name',null,'Seleziona').'</select></label>'
                .'<label>Plesso<select name="campus_id">'.select_options($campuses,'id','name',null,'Come classe').'</select></label>'
                .'<label>Anno scolastico<select name="academic_year_id">'.select_options($years,'id','label',null,'Come classe').'</select></label>'
                .'<label>Incarico<select name="assignment_role"><option value="teacher">Docente</option><option value="coordinator">Coordinatore</option><option value="support">Sostegno</option><option value="tutor">Tutor</option><option value="referent">Referente</option></select></label>'
                .'<label>Dal<input name="valid_from" type="date"></label><label>Al<input name="valid_to" type="date"></label><label>Ore settimanali<input name="weekly_hours" type="number" min="0" max="60" step="0.5"></label></div><div class="actions"><span class="muted">I conflitti temporali identici vengono rifiutati.</span><button class="btn primary">Assegna</button></div></form></section>';
        }
        $where='a.tenant_id=?';$params=[$tenant];
        if($q!==''){$where.=' AND (LOWER(i.name) LIKE ? OR LOWER(c.name) LIKE ? OR LOWER(s.name) LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like,$like);}
        $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'assignments').' a JOIN '.table($config,'identities').' i ON i.id=a.identity_id JOIN '.table($config,'classes').' c ON c.id=a.class_id AND c.tenant_id=a.tenant_id JOIN '.table($config,'subjects').' s ON s.id=a.subject_id AND s.tenant_id=a.tenant_id WHERE '.$where,$params)['c']??0);
        $rows=fetch_all($pdo,'SELECT a.*,i.name teacher_name,c.name class_name,s.name subject_name,cp.name campus_name,y.label year_label FROM '.table($config,'assignments').' a JOIN '.table($config,'identities').' i ON i.id=a.identity_id JOIN '.table($config,'classes').' c ON c.id=a.class_id AND c.tenant_id=a.tenant_id JOIN '.table($config,'subjects').' s ON s.id=a.subject_id AND s.tenant_id=a.tenant_id LEFT JOIN '.table($config,'campuses').' cp ON cp.id=a.campus_id AND cp.tenant_id=a.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=a.academic_year_id AND y.tenant_id=a.tenant_id WHERE '.$where.' ORDER BY i.name,c.name,s.name LIMIT '.$perPage.' OFFSET '.$offset,$params);
        $body.='<section class="section"><h2>Assegnazioni</h2>'.filter_toolbar('classes','Cerca docente, classe o materia',['view'=>'assignments']).'<button class="btn secondary">Cerca</button><a class="btn ghost" href="?page=classes&view=assignments">Azzera</a></form><div class="table-wrap"><table><thead><tr><th scope="col">Docente</th><th scope="col">Classe</th><th scope="col">Materia</th><th scope="col">Plesso/anno</th><th scope="col">Periodo</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
        foreach($rows as $a){
            $body.='<tr><td><strong>'.h($a['teacher_name']).'</strong><br><span class="muted">'.h($a['assignment_role']).'</span></td><td>'.h($a['class_name']).'</td><td>'.h($a['subject_name']).'</td><td>'.h(trim(($a['campus_name']??'').' · '.($a['year_label']??''))).'</td><td>'.h(trim(($a['valid_from']??'').' – '.($a['valid_to']??''))?:'—').'</td><td>'.status_badge($a['status']).'</td><td>';
            if(can_manage($context))$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_assignment_status"><input type="hidden" name="assignment_id" value="'.(int)$a['id'].'"><label>Stato<select name="status"><option value="active"'.($a['status']==='active'?' selected':'').'>Attiva</option><option value="suspended"'.($a['status']==='suspended'?' selected':'').'>Sospesa</option><option value="archived"'.($a['status']==='archived'?' selected':'').'>Archiviata</option></select></label><button class="btn secondary">Salva</button></form>';
            $body.='</td></tr>';
        }
        return $body.'</tbody></table></div>'.pagination_html('classes',$total,$page,$perPage,['view'=>'assignments','q'=>(string)($_GET['q']??'')]).'</section>';
    }
    $campusFilter=(int)($_GET['campus_id']??0);$yearFilter=(int)($_GET['year_id']??0);$statusFilter=(string)($_GET['status']??'active');
    $classes=array_values(array_filter($classesAll,function($c)use($q,$campusFilter,$yearFilter,$statusFilter){
        if($campusFilter && (int)$c['campus_id']!==$campusFilter)return false;
        if($yearFilter && (int)$c['academic_year_id']!==$yearFilter)return false;
        if($statusFilter!=='' && $c['status']!==$statusFilter)return false;
        if($q!=='' && !str_contains(normalize_search($c['name'].' '.$c['level'].' '.$c['campus_name'].' '.$c['year_label']),$q))return false;
        return true;
    }));
    $total=count($classes);$classes=array_slice($classes,$offset,$perPage);
    if(can_manage($context)){
        $body.='<section class="section"><h2>Nuova classe o gruppo</h2><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_class">'
            .'<label>Nome<input name="name" placeholder="2ª B" required></label><label>Codice<input name="code" placeholder="2B"></label>'
            .'<label>Ordine / livello<input name="level" placeholder="Secondaria I grado"></label><label>Sezione<input name="section" placeholder="B"></label>'
            .'<label>Plesso<select name="campus_id">'.select_options($campuses,'id','name',null,'Seleziona').'</select></label>'
            .'<label>Anno scolastico<select name="academic_year_id">'.select_options($years,'id','label',null,'Seleziona').'</select></label>'
            .'<label>Tipo<select name="group_type"><option value="class">Classe</option><option value="group">Gruppo</option><option value="course">Corso</option><option value="lab">Laboratorio</option></select></label>'
            .'<label>Capienza<input name="capacity" type="number" min="1" max="200"></label>'
            .'<label class="full">Coordinatore/referente<select name="coordinator_person_id">'.select_options($people,'id','full_name',null,'Nessuno').'</select></label></div>'
            .'<div class="actions"><span></span><button class="btn primary">Aggiungi classe</button></div></form></section>';
    }
    $body.='<section class="section"><h2>Classi e gruppi</h2>'.filter_toolbar('classes','Cerca classe, livello, plesso o anno')
        .'<label>Plesso<select name="campus_id">'.select_options($campuses,'id','name',$campusFilter?:null).'</select></label>'
        .'<label>Anno<select name="year_id">'.select_options($years,'id','label',$yearFilter?:null).'</select></label>'
        .'<label>Stato<select name="status"><option value="">Tutti</option><option value="active"'.($statusFilter==='active'?' selected':'').'>Attive</option><option value="archived"'.($statusFilter==='archived'?' selected':'').'>Archiviate</option></select></label>'
        .'<button class="btn secondary">Filtra</button><a class="btn ghost" href="?page=classes">Azzera</a></form>';
    $selectedClassId=(int)($_GET['class_id']??0);
    $body.='<div class="table-wrap"><table><thead><tr><th scope="col">Classe</th><th scope="col">Plesso</th><th scope="col">Anno</th><th scope="col">Studenti</th><th scope="col">Assegnazioni</th><th scope="col">Stato</th><th scope="col">Scheda</th></tr></thead><tbody>';
    foreach($classes as $c){
        $capacity=$c['capacity']?' / '.(int)$c['capacity']:'';
        $body.='<tr><td><strong>'.h($c['name']).'</strong><br><span class="muted">'.h(trim(($c['level']??'').' · '.($c['group_type']??''))).'</span></td><td>'.h($c['campus_name']?:'—').'</td><td>'.h($c['year_label']?:'—').'</td><td>'.(int)$c['students'].$capacity.'</td><td>'.(int)$c['assignments'].'</td><td>'.status_badge($c['status']).'</td><td><a class="btn secondary" href="?page=classes&class_id='.(int)$c['id'].'">Apri</a></td></tr>';
    }
    $body.='</tbody></table></div>'.pagination_html('classes',$total,$page,$perPage,['q'=>(string)($_GET['q']??''),'campus_id'=>$campusFilter,'year_id'=>$yearFilter,'status'=>$statusFilter]).'</section>';
    if($selectedClassId){
        $class=fetch_one($pdo,'SELECT c.*,cp.name campus_name,y.label year_label FROM '.table($config,'classes').' c LEFT JOIN '.table($config,'campuses').' cp ON cp.id=c.campus_id AND cp.tenant_id=c.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=c.academic_year_id AND y.tenant_id=c.tenant_id WHERE c.id=? AND c.tenant_id=?',[$selectedClassId,$tenant]);
        if($class){
            $students=fetch_all($pdo,'SELECT s.* FROM '.table($config,'students').' s WHERE s.tenant_id=? AND s.class_id=? ORDER BY s.status,s.last_name,s.first_name',[$tenant,$selectedClassId]);
            $assignments=fetch_all($pdo,'SELECT a.*,i.name teacher_name,s.name subject_name FROM '.table($config,'assignments').' a JOIN '.table($config,'identities').' i ON i.id=a.identity_id JOIN '.table($config,'subjects').' s ON s.id=a.subject_id AND s.tenant_id=a.tenant_id WHERE a.tenant_id=? AND a.class_id=? ORDER BY a.status,i.name,s.name',[$tenant,$selectedClassId]);
            $body.='<section class="section detail-card"><div class="section-heading"><div><h2>Scheda '.h($class['name']).'</h2><p>'.h(trim(($class['campus_name']??'').' · '.($class['year_label']??'').' · '.($class['level']??''))).'</p></div>'.status_badge($class['status']).'</div>';
            if(can_manage($context)){
                $body.='<form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_class"><input type="hidden" name="class_id" value="'.(int)$class['id'].'">'
                    .'<label>Nome<input name="name" value="'.h($class['name']).'" required></label><label>Codice<input name="code" value="'.h($class['code']).'"></label><label>Livello<input name="level" value="'.h($class['level']).'"></label><label>Sezione<input name="section" value="'.h($class['section']).'"></label>'
                    .'<label>Plesso<select name="campus_id">'.select_options($campuses,'id','name',(int)$class['campus_id'],'Seleziona').'</select></label><label>Anno<select name="academic_year_id">'.select_options($years,'id','label',(int)$class['academic_year_id'],'Seleziona').'</select></label>'
                    .'<label>Capienza<input name="capacity" type="number" min="1" max="200" value="'.h($class['capacity']).'"></label><label>Stato<select name="status"><option value="active"'.($class['status']==='active'?' selected':'').'>Attiva</option><option value="suspended"'.($class['status']==='suspended'?' selected':'').'>Sospesa</option><option value="archived"'.($class['status']==='archived'?' selected':'').'>Archiviata</option></select></label>'
                    .'<label class="full">Coordinatore/referente<select name="coordinator_person_id">'.select_options($people,'id','full_name',$class['coordinator_person_id'],'Nessuno').'</select></label></div><div class="actions"><span></span><button class="btn primary">Salva scheda</button></div></form>';
                $body.='<h3>Promozione / trasferimento classe</h3><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="promote_class"><input type="hidden" name="source_class_id" value="'.(int)$class['id'].'"><label>Classe di destinazione<select name="target_class_id" required>'.select_options($classesAll,'id','name',null,'Seleziona').'</select></label><label>Data decorrenza<input name="valid_from" type="date" value="'.date('Y-m-d').'" required></label><label class="checkbox full"><input type="checkbox" name="confirm" value="1" required> Confermo lo spostamento degli studenti attivi e la chiusura delle iscrizioni precedenti</label></div><div class="actions"><span class="muted">Lo storico resta consultabile.</span><button class="btn secondary">Promuovi / trasferisci</button></div></form>';
            }
            $body.='<h3>Studenti</h3><div class="table-wrap"><table><thead><tr><th scope="col">Studente</th><th scope="col">Codice</th><th scope="col">Stato</th><th scope="col">Scheda</th></tr></thead><tbody>';
            foreach($students as $st)$body.='<tr><td><strong>'.h($st['first_name'].' '.$st['last_name']).'</strong></td><td>'.h($st['code']?:'—').'</td><td>'.status_badge($st['status']).'</td><td><a class="btn secondary" href="?page=people&view=students&student_id='.(int)$st['id'].'">Apri</a></td></tr>';
            $body.='</tbody></table></div><h3>Docenti e materie</h3><div class="table-wrap"><table><thead><tr><th scope="col">Docente</th><th scope="col">Materia</th><th scope="col">Incarico</th><th scope="col">Stato</th></tr></thead><tbody>';
            foreach($assignments as $a)$body.='<tr><td>'.h($a['teacher_name']).'</td><td>'.h($a['subject_name']).'</td><td>'.h($a['assignment_role']).'</td><td>'.status_badge($a['status']).'</td></tr>';
            $body.='</tbody></table></div></section>';
        }
    }
    return $body;
}

function people_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $view=(string)($_GET['view']??'students');
    if(!in_array($view,['students','guardians','staff','access','users'],true))$view='students';
    $body=page_header($context,'Anagrafiche','Persone, relazioni, accessi e qualità dei dati').invite_flash_html();
    if(can_manage($context)){
        $counts=registry_counts($pdo,$config,$tenant);
        $body.='<div class="quality-grid">'
            .'<a class="quality-card" href="?page=people&view=students&quality=without_class"><strong>'.$counts['students_without_class'].'</strong><span>Studenti senza classe</span></a>'
            .'<a class="quality-card" href="?page=people&view=students&quality=without_guardian"><strong>'.$counts['students_without_guardian'].'</strong><span>Studenti senza tutore</span></a>'
            .'<a class="quality-card" href="?page=people&view=access"><strong>'.$counts['pending_invites'].'</strong><span>Inviti in attesa</span></a>'
            .'<a class="quality-card" href="?page=admin&view=quality"><strong>'.$counts['possible_duplicates'].'</strong><span>Possibili duplicati</span></a></div>';
        $body.=tabs_html('people',$view,['students'=>'Studenti','guardians'=>'Famiglie e tutori','staff'=>'Docenti e personale','users'=>'Utenti','access'=>'Accessi e inviti']);
        if($view==='users') return $body.users_management_html($pdo,$config,$user,$context);
    }
    $classes=fetch_all($pdo,'SELECT c.*,cp.name campus_name,y.label year_label FROM '.table($config,'classes').' c LEFT JOIN '.table($config,'campuses').' cp ON cp.id=c.campus_id AND cp.tenant_id=c.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=c.academic_year_id AND y.tenant_id=c.tenant_id WHERE c.tenant_id=? ORDER BY c.status,y.starts_on DESC,c.name',[$tenant]);
    foreach($classes as &$c)$c['label']=$c['name'].' · '.($c['year_label']?:'').' · '.($c['campus_name']?:'');
    unset($c);
    $campuses=fetch_all($pdo,'SELECT * FROM '.table($config,'campuses').' WHERE tenant_id=? ORDER BY is_primary DESC,name',[$tenant]);
    $q=normalize_search((string)($_GET['q']??''));
    [$page,$perPage,$offset]=pagination_params();
    if($view==='students' || !can_manage($context)){
        if(can_manage($context)){
            $body.='<section class="section"><h2>Nuovo studente</h2><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_student">'
                .'<label>Nome<input name="first_name" required></label><label>Cognome<input name="last_name" required></label>'
                .'<label>Data di nascita<input name="birth_date" type="date"></label><label>Luogo di nascita<input name="birth_place"></label>'
                .'<label>Codice studente<input name="code" placeholder="Facoltativo"></label><label>Codice fiscale<input name="fiscal_code" autocomplete="off" placeholder="Salvato solo come hash"></label>'
                .'<label>Classe<select name="class_id">'.select_options($classes,'id','label',null,'Nessuna classe').'</select></label>'
                .'<label>Decorrenza iscrizione<input name="valid_from" type="date" value="'.date('Y-m-d').'"></label>'
                .'<label>Email studente per invito<input name="email" type="email" placeholder="Facoltativa"></label>'
                .'<label>Stato<select name="status"><option value="active">Attivo</option><option value="suspended">Sospeso</option><option value="transferred">Trasferito</option><option value="withdrawn">Ritirato</option><option value="archived">Archiviato</option></select></label></div>'
                .'<div class="actions"><span class="muted">Se inserisci email, viene creato un invito monouso.</span><button class="btn primary">Aggiungi studente</button></div></form></section>';
        }
        $where='s.tenant_id=?';$params=[$tenant];
        $visible=visible_student_ids($pdo,$config,$user,$context);
        if($visible!==null){if(!$visible)$visible=[0];$where.=' AND s.id IN ('.implode(',',array_fill(0,count($visible),'?')).')';$params=array_merge($params,$visible);}
        $status=(string)($_GET['status']??'active');$classFilter=(int)($_GET['class_id']??0);$quality=(string)($_GET['quality']??'');
        if(can_manage($context) && (int)($context['campus_id']??0)>0){$where.=' AND EXISTS(SELECT 1 FROM '.table($config,'classes').' cx WHERE cx.id=s.class_id AND cx.tenant_id=s.tenant_id AND cx.campus_id=?)';$params[]=(int)$context['campus_id'];}
        if(can_manage($context)){
            if($status!==''){$where.=' AND s.status=?';$params[]=$status;}
            if($classFilter){$where.=' AND s.class_id=?';$params[]=$classFilter;}
            if($quality==='without_class')$where.=' AND s.class_id IS NULL';
            if($quality==='without_guardian')$where.=' AND NOT EXISTS(SELECT 1 FROM '.table($config,'guardians').' g WHERE g.tenant_id=s.tenant_id AND g.student_id=s.id AND g.status=\'active\')';
            if($q!==''){$where.=' AND (s.search_name LIKE ? OR LOWER(s.code) LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like);}
        }
        $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'students').' s WHERE '.$where,$params)['c']??0);
        $students=fetch_all($pdo,'SELECT s.*,c.name class_name,cp.name campus_name,(SELECT COUNT(*) FROM '.table($config,'guardians').' g WHERE g.tenant_id=s.tenant_id AND g.student_id=s.id AND g.status=\'active\') guardians FROM '.table($config,'students').' s LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id LEFT JOIN '.table($config,'campuses').' cp ON cp.id=c.campus_id AND cp.tenant_id=c.tenant_id WHERE '.$where.' ORDER BY s.last_name,s.first_name LIMIT '.$perPage.' OFFSET '.$offset,$params);
        $body.='<section class="section"><h2>Studenti</h2>';
        if(can_manage($context))$body.=filter_toolbar('people','Cerca cognome, nome o codice',['view'=>'students'])
            .'<label>Classe<select name="class_id">'.select_options($classes,'id','label',$classFilter?:null).'</select></label>'
            .'<label>Stato<select name="status"><option value="">Tutti</option><option value="active"'.($status==='active'?' selected':'').'>Attivi</option><option value="suspended"'.($status==='suspended'?' selected':'').'>Sospesi</option><option value="transferred"'.($status==='transferred'?' selected':'').'>Trasferiti</option><option value="withdrawn"'.($status==='withdrawn'?' selected':'').'>Ritirati</option><option value="archived"'.($status==='archived'?' selected':'').'>Archiviati</option></select></label>'
            .'<button class="btn secondary">Filtra</button><a class="btn ghost" href="?page=people&view=students">Azzera</a></form>';
        if(can_manage($context))$body.='<form method="post" id="bulk-students">'.jisshi_csrf_field().'<input type="hidden" name="action" value="bulk_students">';
        $body.='<div class="table-wrap"><table><thead><tr>'.(can_manage($context)?'<th scope="col">Seleziona</th>':'').'<th scope="col">Studente</th><th scope="col">Classe</th><th scope="col">Tutori</th><th scope="col">Account</th><th scope="col">Stato</th><th scope="col">Scheda</th></tr></thead><tbody>';
        foreach($students as $st){
            $body.='<tr>'.(can_manage($context)?'<td><label class="sr-only" for="student-'.(int)$st['id'].'">Seleziona '.h($st['first_name'].' '.$st['last_name']).'</label><input id="student-'.(int)$st['id'].'" type="checkbox" name="student_ids[]" value="'.(int)$st['id'].'"></td>':'')
                .'<td><strong>'.h($st['first_name'].' '.$st['last_name']).'</strong><br><span class="muted">'.h($st['code']?:'').'</span></td><td>'.h(trim(($st['class_name']??'—').' · '.($st['campus_name']??''))).'</td><td>'.(int)$st['guardians'].'</td><td>'.(!empty($st['identity_id'])?'<span class="badge">Collegato</span>':'<span class="pill">Non collegato</span>').'</td><td>'.status_badge($st['status']).'</td><td><a class="btn secondary" href="?page=people&view=students&student_id='.(int)$st['id'].'">Apri</a></td></tr>';
        }
        if(!$students)$body.='<tr><td colspan="7">'.empty_state('Nessuno studente trovato','Modifica ricerca o filtri, oppure aggiungi un nuovo studente.').'</td></tr>';
        $body.='</tbody></table></div>';
        if(can_manage($context))$body.='<div class="bulk-bar"><strong>Azioni sui selezionati</strong><label>Azione<select name="bulk_action"><option value="transfer">Trasferisci in classe</option><option value="activate">Riattiva</option><option value="suspend">Sospendi</option><option value="archive">Archivia</option></select></label><label>Classe destinazione<select name="target_class_id">'.select_options($classes,'id','label',null,'Seleziona').'</select></label><label>Decorrenza<input name="valid_from" type="date" value="'.date('Y-m-d').'"></label><label class="checkbox"><input type="checkbox" name="confirm" value="1" required> Confermo</label><button class="btn secondary">Applica</button></div></form>';
        $body.=pagination_html('people',$total,$page,$perPage,['view'=>'students','q'=>(string)($_GET['q']??''),'status'=>$status,'class_id'=>$classFilter,'quality'=>$quality]).'</section>';
        $studentId=(int)($_GET['student_id']??0);
        if($studentId){
            $visibleCheck=visible_student_ids($pdo,$config,$user,$context);
            if($visibleCheck===null || in_array($studentId,$visibleCheck,true)){
                $student=fetch_one($pdo,'SELECT s.*,p.birth_place,p.email person_email,p.phone,c.name class_name FROM '.table($config,'students').' s LEFT JOIN '.table($config,'people').' p ON p.id=s.person_id AND p.tenant_id=s.tenant_id LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE s.id=? AND s.tenant_id=?',[$studentId,$tenant]);
                if($student){
                    $guardians=fetch_all($pdo,'SELECT g.*,p.first_name,p.last_name,p.email,p.phone,i.email identity_email FROM '.table($config,'guardians').' g LEFT JOIN '.table($config,'people').' p ON p.id=g.person_id AND p.tenant_id=g.tenant_id LEFT JOIN '.table($config,'identities').' i ON i.id=g.identity_id WHERE g.tenant_id=? AND g.student_id=? ORDER BY g.status,g.is_primary DESC,p.last_name,p.first_name',[$tenant,$studentId]);
                    $enrollments=fetch_all($pdo,'SELECT e.*,c.name class_name,y.label year_label FROM '.table($config,'enrollments').' e LEFT JOIN '.table($config,'classes').' c ON c.id=e.class_id AND c.tenant_id=e.tenant_id LEFT JOIN '.table($config,'academic_years').' y ON y.id=e.academic_year_id AND y.tenant_id=e.tenant_id WHERE e.tenant_id=? AND e.student_id=? ORDER BY e.valid_from DESC,e.id DESC',[$tenant,$studentId]);
                    $history=fetch_all($pdo,'SELECT h.*,i.name actor_name FROM '.table($config,'entity_history').' h LEFT JOIN '.table($config,'identities').' i ON i.id=h.actor_id WHERE h.tenant_id=? AND h.entity_type=\'student\' AND h.entity_id=? ORDER BY h.created_at DESC LIMIT 30',[$tenant,$studentId]);
                    $body.='<section class="section detail-card"><div class="section-heading"><div><h2>Scheda '.h($student['first_name'].' '.$student['last_name']).'</h2><p>'.h(trim(($student['class_name']??'Senza classe').' · '.($student['code']??''))).'</p></div>'.status_badge($student['status']).'</div>';
                    if(can_manage($context)){
                        $body.='<form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_student"><input type="hidden" name="student_id" value="'.(int)$student['id'].'">'
                            .'<label>Nome<input name="first_name" value="'.h($student['first_name']).'" required></label><label>Cognome<input name="last_name" value="'.h($student['last_name']).'" required></label>'
                            .'<label>Data di nascita<input name="birth_date" type="date" value="'.h($student['birth_date']).'"></label><label>Luogo di nascita<input name="birth_place" value="'.h($student['birth_place']).'"></label>'
                            .'<label>Codice studente<input name="code" value="'.h($student['code']).'"></label><label>Stato<select name="status"><option value="active"'.($student['status']==='active'?' selected':'').'>Attivo</option><option value="suspended"'.($student['status']==='suspended'?' selected':'').'>Sospeso</option><option value="transferred"'.($student['status']==='transferred'?' selected':'').'>Trasferito</option><option value="withdrawn"'.($student['status']==='withdrawn'?' selected':'').'>Ritirato</option><option value="archived"'.($student['status']==='archived'?' selected':'').'>Archiviato</option></select></label></div>'
                            .'<div class="actions"><span></span><button class="btn primary">Salva scheda</button></div></form>';
                        $body.='<h3>Trasferimento / nuova iscrizione</h3><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="transfer_student"><input type="hidden" name="student_id" value="'.(int)$student['id'].'"><label>Nuova classe<select name="class_id" required>'.select_options($classes,'id','label',null,'Seleziona').'</select></label><label>Decorrenza<input name="valid_from" type="date" value="'.date('Y-m-d').'" required></label><label>Tipo<select name="enrollment_type"><option value="transfer">Trasferimento interno</option><option value="ordinary">Iscrizione ordinaria</option><option value="promotion">Promozione</option><option value="return">Rientro</option></select></label></div><div class="actions"><span class="muted">La precedente iscrizione viene chiusa, non cancellata.</span><button class="btn secondary">Registra trasferimento</button></div></form>';
                    }
                    $body.='<h3>Famiglia, tutori e deleghe</h3><div class="table-wrap"><table><thead><tr><th scope="col">Persona</th><th scope="col">Relazione</th><th scope="col">Permessi</th><th scope="col">Validità</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
                    foreach($guardians as $g){
                        $perms=[];if($g['parental_responsibility'])$perms[]='Responsabilità';if($g['can_pickup'])$perms[]='Ritiro';if($g['can_view_grades'])$perms[]='Valutazioni';if($g['can_receive_communications'])$perms[]='Comunicazioni';
                        $body.='<tr><td><strong>'.h(trim(($g['first_name']??'').' '.($g['last_name']??''))?:'Delegato').'</strong><br><span class="muted">'.h($g['email']?:($g['identity_email']??'')).'</span></td><td>'.h($g['relation']).'</td><td>'.h(implode(', ',$perms)?:'—').'</td><td>'.h(trim(($g['valid_from']??'').' – '.($g['valid_to']??''))?:'—').'</td><td>'.status_badge($g['status']).'</td><td>';
                        if(can_manage($context))$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_guardian_status"><input type="hidden" name="guardian_id" value="'.(int)$g['id'].'"><input type="hidden" name="student_id" value="'.(int)$student['id'].'"><label>Stato<select name="status"><option value="active"'.($g['status']==='active'?' selected':'').'>Attiva</option><option value="suspended"'.($g['status']==='suspended'?' selected':'').'>Sospesa</option><option value="archived"'.($g['status']==='archived'?' selected':'').'>Archiviata</option></select></label><button class="btn secondary">Salva</button></form>';
                        $body.='</td></tr>';
                    }
                    $body.='</tbody></table></div>';
                    if(can_manage($context)){
                        $body.='<h3>Collega genitore, tutore o delegato</h3><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="link_guardian"><input type="hidden" name="student_id" value="'.(int)$student['id'].'">'
                            .'<label>Nome<input name="first_name" required></label><label>Cognome<input name="last_name" required></label><label>Email per invito<input name="email" type="email" placeholder="Facoltativa per delegato senza account"></label><label>Telefono<input name="phone" type="tel"></label>'
                            .'<label>Relazione<input name="relation" value="Genitore" required></label><label>Tipo<select name="relation_type"><option value="parent">Genitore</option><option value="guardian">Tutore</option><option value="delegate">Delegato</option><option value="emergency">Contatto emergenza</option><option value="other">Altro</option></select></label>'
                            .'<label>Dal<input name="valid_from" type="date"></label><label>Al<input name="valid_to" type="date"></label>'
                            .'<label class="checkbox"><input type="checkbox" name="is_primary" value="1"> Referente principale</label><label class="checkbox"><input type="checkbox" name="parental_responsibility" value="1" checked> Responsabilità genitoriale</label>'
                            .'<label class="checkbox"><input type="checkbox" name="can_pickup" value="1"> Può ritirare</label><label class="checkbox"><input type="checkbox" name="can_view_grades" value="1" checked> Vede valutazioni</label>'
                            .'<label class="checkbox"><input type="checkbox" name="can_receive_communications" value="1" checked> Riceve comunicazioni</label><label>Priorità emergenza<input name="emergency_priority" type="number" min="1" max="20"></label></div>'
                            .'<div class="actions"><span class="muted">Con email viene creato un invito; senza email resta solo anagrafica/delega.</span><button class="btn primary">Collega relazione</button></div></form>';
                    }
                    $body.='<h3>Storico iscrizioni</h3><div class="table-wrap"><table><thead><tr><th scope="col">Classe</th><th scope="col">Anno</th><th scope="col">Tipo</th><th scope="col">Periodo</th><th scope="col">Stato</th></tr></thead><tbody>';
                    foreach($enrollments as $e)$body.='<tr><td>'.h($e['class_name']?:'—').'</td><td>'.h($e['year_label']?:'—').'</td><td>'.h($e['enrollment_type']).'</td><td>'.h($e['valid_from'].' – '.($e['valid_to']?:'in corso')).'</td><td>'.status_badge($e['status']).'</td></tr>';
                    $body.='</tbody></table></div><h3>Attività</h3>';
                    if(!$history)$body.='<p class="muted">Nessuna attività registrata.</p>';
                    foreach($history as $h)$body.='<div class="row"><div><strong>'.h($h['event']).'</strong><br><span class="muted">'.h($h['created_at'].' · '.($h['actor_name']?:'Sistema')).'</span></div><span class="pill">'.h($h['details']?:'').'</span></div>';
                    $body.='</section>';
                }
            }
        }
        return $body;
    }
    if($view==='guardians'){
        $where='p.tenant_id=? AND p.person_type IN (\'guardian\',\'other\')';$params=[$tenant];
        if($q!==''){$where.=' AND (p.search_name LIKE ? OR LOWER(p.email) LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like);}
        $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'people').' p WHERE '.$where,$params)['c']??0);
        $rows=fetch_all($pdo,'SELECT p.*,COUNT(DISTINCT g.student_id) children FROM '.table($config,'people').' p LEFT JOIN '.table($config,'guardians').' g ON g.person_id=p.id AND g.tenant_id=p.tenant_id AND g.status=\'active\' WHERE '.$where.' GROUP BY p.id ORDER BY p.last_name,p.first_name LIMIT '.$perPage.' OFFSET '.$offset,$params);
        $body.='<section class="section"><h2>Famiglie e tutori</h2>'.filter_toolbar('people','Cerca cognome, nome o email',['view'=>'guardians']).'<button class="btn secondary">Cerca</button><a class="btn ghost" href="?page=people&view=guardians">Azzera</a></form><div class="table-wrap"><table><thead><tr><th scope="col">Persona</th><th scope="col">Contatti</th><th scope="col">Studenti collegati</th><th scope="col">Account</th><th scope="col">Stato</th><th scope="col">Scheda</th></tr></thead><tbody>';
        foreach($rows as $r)$body.='<tr><td><strong>'.h($r['first_name'].' '.$r['last_name']).'</strong></td><td>'.h(trim(($r['email']??'').' '.($r['phone']??''))?:'—').'</td><td>'.(int)$r['children'].'</td><td>'.(!empty($r['identity_id'])?'<span class="badge">Collegato</span>':'<span class="pill">Solo anagrafica</span>').'</td><td>'.status_badge($r['status']).'</td><td><a class="btn secondary" href="?page=people&view=guardians&person_id='.(int)$r['id'].'">Apri</a></td></tr>';
        $body.='</tbody></table></div>'.pagination_html('people',$total,$page,$perPage,['view'=>'guardians','q'=>(string)($_GET['q']??'')]).'</section>';
    } elseif($view==='staff'){
        $where='m.tenant_id=? AND m.role IN (\'admin\',\'secretary\',\'teacher\')';$params=[$tenant];
        $role=(string)($_GET['role']??'');if($role!==''){$where.=' AND m.role=?';$params[]=$role;}
        if($q!==''){$where.=' AND (LOWER(i.name) LIKE ? OR LOWER(i.email) LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like);}
        $total=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'memberships').' m JOIN '.table($config,'identities').' i ON i.id=m.identity_id WHERE '.$where,$params)['c']??0);
        $rows=fetch_all($pdo,'SELECT m.*,i.name,i.email,i.status identity_status,cp.name campus_name,p.id person_id FROM '.table($config,'memberships').' m JOIN '.table($config,'identities').' i ON i.id=m.identity_id LEFT JOIN '.table($config,'campuses').' cp ON cp.id=m.campus_id AND cp.tenant_id=m.tenant_id LEFT JOIN '.table($config,'people').' p ON p.tenant_id=m.tenant_id AND p.identity_id=i.id WHERE '.$where.' ORDER BY i.name,m.role LIMIT '.$perPage.' OFFSET '.$offset,$params);
        $body.='<section class="section"><h2>Docenti e personale</h2>'.filter_toolbar('people','Cerca nome o email',['view'=>'staff']).'<label>Ruolo<select name="role"><option value="">Tutti</option><option value="admin"'.($role==='admin'?' selected':'').'>Amministratore</option><option value="secretary"'.($role==='secretary'?' selected':'').'>Segreteria</option><option value="teacher"'.($role==='teacher'?' selected':'').'>Docente</option></select></label><button class="btn secondary">Filtra</button></form><div class="table-wrap"><table><thead><tr><th scope="col">Persona</th><th scope="col">Ruolo</th><th scope="col">Ambito</th><th scope="col">Validità</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
        foreach($rows as $r){
            $body.='<tr><td><strong>'.h($r['name']).'</strong><br><span class="muted">'.h($r['email']).'</span></td><td><span class="pill">'.h(role_label($r['role'])).'</span></td><td>'.h($r['campus_name']?:'Tutta la scuola').'</td><td>'.h(trim(($r['valid_from']??'').' – '.($r['valid_to']??''))?:'—').'</td><td>'.status_badge($r['status']).'</td><td>';
            if(can_manage($context))$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_membership_status"><input type="hidden" name="confirm_sensitive" value="1"><input type="hidden" name="membership_id" value="'.(int)$r['id'].'"><label>Stato<select name="status"><option value="active"'.($r['status']==='active'?' selected':'').'>Attivo</option><option value="suspended"'.($r['status']==='suspended'?' selected':'').'>Sospeso</option><option value="archived"'.($r['status']==='archived'?' selected':'').'>Archiviato</option></select></label><button class="btn secondary">Salva</button></form>';
            $body.='</td></tr>';
        }
        $body.='</tbody></table></div>'.pagination_html('people',$total,$page,$perPage,['view'=>'staff','q'=>(string)($_GET['q']??''),'role'=>$role]).'</section>';
    } else {
        if(can_manage($context)){
            $body.='<section class="section"><h2>Invita utente</h2><p class="muted">La persona sceglie la propria password dal link monouso. La segreteria non conosce né imposta password temporanee.</p><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_user">'
                .'<label>Nome<input name="first_name" required></label><label>Cognome<input name="last_name" required></label><label>Email<input name="email" type="email" required></label>'
                .'<label>Ruolo<select name="role"><option value="teacher">Docente</option><option value="secretary">Segreteria</option><option value="parent">Genitore/tutore</option><option value="student">Studente</option><option value="admin">Amministratore</option></select></label>'
                .'<label>Ambito plesso<select name="campus_id">'.select_options($campuses,'id','name',null,'Tutta la scuola').'</select></label>'
                .'<label>Dal<input name="valid_from" type="date"></label><label>Al<input name="valid_to" type="date"></label></div>'
                .'<div class="actions"><span></span><button class="btn primary">Crea invito</button></div></form></section>';
        }
        $invites=fetch_all($pdo,'SELECT inv.*,cp.name campus_name FROM '.table($config,'invitations').' inv LEFT JOIN '.table($config,'campuses').' cp ON cp.id=inv.campus_id AND cp.tenant_id=inv.tenant_id WHERE inv.tenant_id=? ORDER BY inv.created_at DESC LIMIT 100',[$tenant]);
        $body.='<section class="section"><h2>Inviti</h2><div class="table-wrap"><table><thead><tr><th scope="col">Email</th><th scope="col">Ruolo</th><th scope="col">Ambito</th><th scope="col">Scadenza</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';
        foreach($invites as $inv){
            $expired=$inv['status']==='pending' && strtotime($inv['expires_at'])<time();
            $body.='<tr><td>'.h($inv['email']).'</td><td>'.h(role_label($inv['role'])).'</td><td>'.h($inv['campus_name']?:'Tutta la scuola').'</td><td>'.h(date('d/m/Y H:i',strtotime($inv['expires_at']))).'</td><td>'.status_badge($expired?'expired':$inv['status']).'</td><td>';
            if(can_manage($context)&&$inv['status']==='pending')$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="invitation_id" value="'.(int)$inv['id'].'"><button class="btn secondary" name="action" value="resend_invite">Nuovo link</button><button class="btn danger" name="action" value="revoke_invite">Revoca</button></form>';
            $body.='</td></tr>';
        }
        $body.='</tbody></table></div></section>';
    }
    $personId=(int)($_GET['person_id']??0);
    if($personId && can_manage($context)){
        $person=fetch_one($pdo,'SELECT p.*,i.email identity_email FROM '.table($config,'people').' p LEFT JOIN '.table($config,'identities').' i ON i.id=p.identity_id WHERE p.id=? AND p.tenant_id=?',[$personId,$tenant]);
        if($person){
            $children=fetch_all($pdo,'SELECT g.*,s.first_name,s.last_name,s.id student_id,c.name class_name FROM '.table($config,'guardians').' g JOIN '.table($config,'students').' s ON s.id=g.student_id AND s.tenant_id=g.tenant_id LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE g.tenant_id=? AND g.person_id=? ORDER BY g.status,s.last_name,s.first_name',[$tenant,$personId]);
            $membershipsPerson=!empty($person['identity_id'])?fetch_all($pdo,'SELECT m.*,cp.name campus_name FROM '.table($config,'memberships').' m LEFT JOIN '.table($config,'campuses').' cp ON cp.id=m.campus_id AND cp.tenant_id=m.tenant_id WHERE m.tenant_id=? AND m.identity_id=? ORDER BY m.role',[$tenant,(int)$person['identity_id']]):[];
            $body.='<section class="section detail-card"><div class="section-heading"><div><h2>Scheda '.h($person['first_name'].' '.$person['last_name']).'</h2><p>'.h(trim(($person['email']??'').' '.($person['phone']??''))).'</p></div>'.status_badge($person['status']).'</div>'
                .'<form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_person"><input type="hidden" name="person_id" value="'.(int)$person['id'].'">'
                .'<label>Nome<input name="first_name" value="'.h($person['first_name']).'" required></label><label>Cognome<input name="last_name" value="'.h($person['last_name']).'" required></label>'
                .'<label>Email<input name="email" type="email" value="'.h($person['email']).'"></label><label>Telefono<input name="phone" type="tel" value="'.h($person['phone']).'"></label>'
                .'<label>Data di nascita<input name="birth_date" type="date" value="'.h($person['birth_date']).'"></label><label>Luogo di nascita<input name="birth_place" value="'.h($person['birth_place']).'"></label>'
                .'<label>Indirizzo<input name="address" value="'.h($person['address']).'"></label><label>Città<input name="city" value="'.h($person['city']).'"></label><label>CAP<input name="postal_code" value="'.h($person['postal_code']).'"></label>'
                .'<label>Stato<select name="status"><option value="active"'.($person['status']==='active'?' selected':'').'>Attiva</option><option value="suspended"'.($person['status']==='suspended'?' selected':'').'>Sospesa</option><option value="archived"'.($person['status']==='archived'?' selected':'').'>Archiviata</option></select></label></div>'
                .'<div class="actions"><span></span><button class="btn primary">Salva scheda</button></div></form>';
            $body.='<h3>Studenti collegati in questa scuola</h3>';
            if(!$children)$body.='<p class="muted">Nessuna relazione attiva o storica.</p>';
            foreach($children as $child)$body.='<div class="row"><div><strong>'.h($child['first_name'].' '.$child['last_name']).'</strong><br><span class="muted">'.h(trim(($child['relation']??'').' · '.($child['class_name']??''))).'</span></div><a class="btn secondary" href="?page=people&view=students&student_id='.(int)$child['student_id'].'">Scheda studente</a></div>';
            $body.='<h3>Ruoli in questa scuola</h3>';
            if(!$membershipsPerson)$body.='<p class="muted">Nessun account/ruolo collegato.</p>';
            foreach($membershipsPerson as $m)$body.='<div class="row"><div><strong>'.h(role_label($m['role'])).'</strong><br><span class="muted">'.h($m['campus_name']?:'Tutta la scuola').'</span></div>'.status_badge($m['status']).'</div>';
            $body.='</section>';
        }
    }
    return $body;
}

function visible_student_ids(PDO $pdo, array $config, array $user, array $context): ?array {
    $tenant=(int)$context['tenant_id'];
    if (can_manage($context)) return null;
    if (is_teacher($context)) {
        $rows=fetch_all($pdo,'SELECT DISTINCT s.id FROM '.table($config,'students').' s JOIN '.table($config,'assignments').' a ON a.tenant_id=s.tenant_id AND a.class_id=s.class_id WHERE s.tenant_id=? AND s.status=\'active\' AND a.identity_id=? AND a.status=\'active\' AND (a.valid_from IS NULL OR a.valid_from<=CURDATE()) AND (a.valid_to IS NULL OR a.valid_to>=CURDATE())',[$tenant,(int)$user['id']]);
        return array_map(fn($r)=>(int)$r['id'],$rows);
    }
    if (is_parent($context)) {
        $rows=fetch_all($pdo,'SELECT student_id FROM '.table($config,'guardians').' WHERE tenant_id=? AND identity_id=? AND status=\'active\' AND (valid_from IS NULL OR valid_from<=CURDATE()) AND (valid_to IS NULL OR valid_to>=CURDATE())',[$tenant,(int)$user['id']]);
        return array_map(fn($r)=>(int)$r['student_id'],$rows);
    }
    if (is_student($context)) {
        $rows=fetch_all($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND identity_id=? AND status=\'active\'',[$tenant,(int)$user['id']]);
        return array_map(fn($r)=>(int)$r['id'],$rows);
    }
    return [];
}

function visible_class_ids(PDO $pdo, array $config, array $user, array $context): ?array {
    if (can_manage($context)) return null;
    $tenant=(int)$context['tenant_id'];
    if (is_teacher($context)) {
        $rows=fetch_all($pdo,'SELECT DISTINCT class_id FROM '.table($config,'assignments').' WHERE tenant_id=? AND identity_id=? AND status=\'active\' AND (valid_from IS NULL OR valid_from<=CURDATE()) AND (valid_to IS NULL OR valid_to>=CURDATE())',[$tenant,(int)$user['id']]);
        return array_map(fn($r)=>(int)$r['class_id'],$rows);
    }
    $ids=visible_student_ids($pdo,$config,$user,$context) ?? [];
    if (!$ids) return [];
    $rows=fetch_all($pdo,'SELECT DISTINCT class_id FROM '.table($config,'students').' WHERE tenant_id=? AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')',array_merge([$tenant],$ids));
    return array_values(array_filter(array_map(fn($r)=>(int)$r['class_id'],$rows)));
}

function lessons_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $classes=fetch_all($pdo,'SELECT * FROM '.table($config,'classes').' WHERE tenant_id=? ORDER BY name',[$tenant]);
    $subjects=fetch_all($pdo,'SELECT * FROM '.table($config,'subjects').' WHERE tenant_id=? ORDER BY name',[$tenant]);
    $teachers=fetch_all($pdo,'SELECT i.id,i.name FROM '.table($config,'memberships').' m JOIN '.table($config,'identities').' i ON i.id=m.identity_id WHERE m.tenant_id=? AND m.role="teacher" ORDER BY i.name',[$tenant]);
    $lessons=fetch_all($pdo,'SELECT l.*,c.name class_name,s.name subject_name,i.name teacher_name FROM '.table($config,'lessons').' l JOIN '.table($config,'classes').' c ON c.id=l.class_id AND c.tenant_id=l.tenant_id JOIN '.table($config,'subjects').' s ON s.id=l.subject_id AND s.tenant_id=l.tenant_id JOIN '.table($config,'identities').' i ON i.id=l.teacher_id WHERE l.tenant_id=? ORDER BY l.lesson_date DESC,l.starts_at DESC LIMIT 50',[$tenant]);
    $visibleClasses=visible_class_ids($pdo,$config,$user,$context);
    if($visibleClasses!==null)$lessons=array_values(array_filter($lessons,fn($l)=>in_array((int)$l['class_id'],$visibleClasses,true)));
    $body=page_header($context,'Registro elettronico');
    if (can_manage($context) || is_teacher($context)) {
        $co='';foreach($classes as $c)$co.='<option value="'.(int)$c['id'].'">'.h($c['name']).'</option>';
        $so='';foreach($subjects as $s)$so.='<option value="'.(int)$s['id'].'">'.h($s['name']).'</option>';
        $to='';foreach($teachers as $t)$to.='<option value="'.(int)$t['id'].'"'.((int)$t['id']===(int)$user['id']?' selected':'').'>'.h($t['name']).'</option>';
        $body.='<section class="section"><h2>Nuova lezione</h2><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_lesson">'
            .'<label>Classe<select name="class_id">'.$co.'</select></label><label>Materia<select name="subject_id">'.$so.'</select></label>'
            .'<label>Docente<select name="teacher_id">'.$to.'</select></label><label>Data<input name="lesson_date" type="date" value="'.date('Y-m-d').'" required></label>'
            .'<label>Inizio<input name="starts_at" type="time" value="09:00" required></label><label>Fine<input name="ends_at" type="time" value="10:00" required></label>'
            .'<label class="full">Argomento<input name="topic"></label><label class="full">Compiti<textarea name="homework"></textarea></label></div>'
            .'<div class="actions"><span></span><button class="btn primary">Crea lezione</button></div></form></section>';
    }
    $selectedId=(int)($_GET['lesson'] ?? ($lessons[0]['id'] ?? 0));
    $body.='<section class="section"><div class="section-heading"><div><h2>Lezioni</h2><p>Seleziona una lezione per aprire appello e firma.</p></div></div><div class="lesson-list">';
    foreach($lessons as $l){
        $body.='<article class="lesson-row'.((int)$l['id']===$selectedId?' is-selected':'').'"><div><strong>'.h(date('d/m/Y',strtotime($l['lesson_date'])).' · '.substr($l['starts_at'],0,5).' · '.$l['subject_name']).'</strong><br><span class="muted">'
            .h($l['class_name'].' · '.$l['teacher_name']).($l['topic']?' · '.h($l['topic']):'').'</span>'
            .($l['homework']?'<br>Compiti: '.h($l['homework']):'').'</div><a class="btn secondary" href="?page=lessons&lesson='.(int)$l['id'].'">Apri registro</a></article>';
    }
    if(!$lessons)$body.=empty_state('Nessuna lezione', 'Crea la prima lezione per iniziare il registro.');
    $body.='</div></section>';
    $lesson=null;foreach($lessons as $l)if((int)$l['id']===$selectedId)$lesson=$l;
    if($lesson){
        $students=fetch_all($pdo,'SELECT s.*,a.status,a.note FROM '.table($config,'students').' s LEFT JOIN '.table($config,'attendance').' a ON a.student_id=s.id AND a.lesson_id=? AND a.tenant_id=s.tenant_id WHERE s.tenant_id=? AND s.class_id=? ORDER BY s.last_name,s.first_name',[(int)$lesson['id'],$tenant,(int)$lesson['class_id']]);
        $visible=visible_student_ids($pdo,$config,$user,$context);
        if($visible!==null)$students=array_values(array_filter($students,fn($s)=>in_array((int)$s['id'],$visible,true)));
        $body.='<section class="section"><h2>Appello · '.h($lesson['class_name'].' · '.$lesson['subject_name']).'</h2>';
        if(can_manage($context)||is_teacher($context)){
            $body.='<form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="save_register"><input type="hidden" name="lesson_id" value="'.(int)$lesson['id'].'">'
                .'<div class="form"><label class="full">Argomento svolto<input name="topic" value="'.h($lesson['topic']).'"></label><label class="full">Compiti<textarea name="homework">'.h($lesson['homework']).'</textarea></label><label class="full">Note<textarea name="notes">'.h($lesson['notes']).'</textarea></label></div>'
                .'<div class="table-wrap"><table class="attendance-table"><thead><tr><th scope="col">Studente</th><th scope="col">Presenza</th><th scope="col">Nota</th></tr></thead><tbody>';
            foreach($students as $s){
                $status=$s['status']?:'present';
                $options='';
                foreach(['present'=>'Presente','absent'=>'Assente','late'=>'Ritardo','early_exit'=>'Uscita'] as $value=>$label){
                    $options.='<label><input type="radio" name="attendance['.(int)$s['id'].']" value="'.$value.'"'.($status===$value?' checked':'').'><span>'.h($label).'</span></label>';
                }
                $body.='<tr data-attendance="'.h($status).'"><td><strong>'.h($s['first_name'].' '.$s['last_name']).'</strong></td>'
                    .'<td><div class="attendance-options" role="radiogroup" aria-label="Presenza di '.h($s['first_name'].' '.$s['last_name']).'">'.$options.'</div></td>'
                    .'<td><label class="sr-only" for="attendance-note-'.(int)$s['id'].'">Nota per '.h($s['first_name'].' '.$s['last_name']).'</label><input id="attendance-note-'.(int)$s['id'].'" name="attendance_note['.(int)$s['id'].']" value="'.h($s['note']).'"></td></tr>';
            }
            $body.='</tbody>';
            $body.='</tbody></table></div><div class="actions"><span class="muted">Il salvataggio firma la lezione e aggiorna l’audit.</span><button class="btn primary">Salva registro</button></div></form>';
        } else {
            $body.='<div class="table-wrap"><table><thead><tr><th scope="col">Studente</th><th scope="col">Presenza</th><th scope="col">Nota</th></tr></thead><tbody>';
            foreach($students as $s)$body.='<tr><td>'.h($s['first_name'].' '.$s['last_name']).'</td><td>'.h($s['status']?:'Non registrato').'</td><td>'.h($s['note']).'</td></tr>';
            $body.='</tbody></table></div>';
        }
        $body.='</section>';
    }
    return $body;
}

function grades_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $students=fetch_all($pdo,'SELECT s.*,c.name class_name FROM '.table($config,'students').' s LEFT JOIN '.table($config,'classes').' c ON c.id=s.class_id AND c.tenant_id=s.tenant_id WHERE s.tenant_id=? ORDER BY s.last_name,s.first_name',[$tenant]);
    $visible=visible_student_ids($pdo,$config,$user,$context);
    if($visible!==null)$students=array_values(array_filter($students,fn($s)=>in_array((int)$s['id'],$visible,true)));
    $subjects=fetch_all($pdo,'SELECT * FROM '.table($config,'subjects').' WHERE tenant_id=? ORDER BY name',[$tenant]);
    $gradesView=(string)($_GET['view']??'valutazioni');if(!in_array($gradesView,['valutazioni','scrutini'],true))$gradesView='valutazioni';$body=page_header($context,'Valutazioni e scrutini','Area: '.($gradesView==='scrutini'?'Scrutini e pagelle':'Valutazioni')).tabs_html('grades',$gradesView,['valutazioni'=>'Valutazioni','scrutini'=>'Scrutini e pagelle']);
    if(can_manage($context)||is_teacher($context)){
        $so='';foreach($students as $s)$so.='<option value="'.(int)$s['id'].'">'.h($s['first_name'].' '.$s['last_name'].' · '.$s['class_name']).'</option>';
        $sub='';foreach($subjects as $s)$sub.='<option value="'.(int)$s['id'].'">'.h($s['name']).'</option>';
        $body.='<section class="section" data-area="valutazioni"><h2>Nuova valutazione</h2><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_grade">'
            .'<label>Studente<select name="student_id">'.$so.'</select></label><label>Materia<select name="subject_id">'.$sub.'</select></label>'
            .'<label>Data<input name="grade_date" type="date" value="'.date('Y-m-d').'"></label><label>Voto / giudizio<input name="value" placeholder="8 oppure Ottimo" required></label>'
            .'<label class="full">Descrizione<input name="description"></label><label class="checkbox full"><input type="checkbox" name="published" value="1" checked> Pubblica subito a studente e famiglia</label></div>'
            .'<div class="actions"><span></span><button class="btn primary">Registra valutazione</button></div></form></section>';
    }
    $sql='SELECT g.*,s.first_name,s.last_name,sub.name subject_name FROM '.table($config,'grades').' g JOIN '.table($config,'students').' s ON s.id=g.student_id AND s.tenant_id=g.tenant_id JOIN '.table($config,'subjects').' sub ON sub.id=g.subject_id AND sub.tenant_id=g.tenant_id WHERE g.tenant_id=?';
    $params=[$tenant];
    if($visible!==null){ if(!$visible)$visible=[0]; $sql.=' AND g.student_id IN ('.implode(',',array_fill(0,count($visible),'?')).')'; if(is_parent($context)||is_student($context))$sql.=' AND g.published=1'; $params=array_merge($params,$visible); }
    $sql.=' ORDER BY g.grade_date DESC,g.id DESC LIMIT 100';
    $grades=fetch_all($pdo,$sql,$params);
    $body.='<section class="section" data-area="valutazioni"><h2>Valutazioni registrate</h2><div class="table-wrap"><table><thead><tr><th scope="col">Data</th><th scope="col">Studente</th><th scope="col">Materia</th><th scope="col">Valutazione</th><th scope="col">Descrizione</th></tr></thead><tbody>';
    foreach($grades as $g)$body.='<tr><td>'.h(date('d/m/Y',strtotime($g['grade_date']))).'</td><td><strong>'.h($g['first_name'].' '.$g['last_name']).'</strong></td><td>'.h($g['subject_name']).'</td><td><span class="pill">'.h($g['value']).'</span></td><td>'.h($g['description']).'</td></tr>';
    $body.='</tbody></table></div></section>';
    // Scrutini e pagelle
    $periods=fetch_all($pdo,'SELECT * FROM '.table($config,'assessment_periods').' WHERE tenant_id=? ORDER BY ends_on DESC',[$tenant]);
    $classes=fetch_all($pdo,'SELECT * FROM '.table($config,'classes').' WHERE tenant_id=? AND status="active" ORDER BY name',[$tenant]);
    $body.='<section class="section" id="scrutini" data-area="scrutini"><h2>Scrutini e pagelle</h2><p class="muted">Periodi di valutazione, proposte dalle valutazioni pubblicate, revisione collegiale, approvazione e pubblicazione controllata a studente e famiglia.</p>';
    if(can_manage($context)){
        $body.='<form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_assessment_period"><label>Nome periodo<input name="name" placeholder="Primo quadrimestre" required></label><label>Tipo<select name="period_type"><option value="quadrimestre">Quadrimestre</option><option value="trimestre">Trimestre</option><option value="finale">Finale</option><option value="intermedio">Intermedio</option></select></label><label>Dal<input type="date" name="starts_on" required></label><label>Al<input type="date" name="ends_on" required></label></div><div class="actions"><span></span><button class="btn secondary">Crea periodo</button></div></form>';
        if($periods&&$classes){$po='';foreach($periods as $x)$po.='<option value="'.(int)$x['id'].'">'.h($x['name'].' · '.$x['status']).'</option>';$co='';foreach($classes as $x)$co.='<option value="'.(int)$x['id'].'">'.h($x['name']).'</option>';
        $body.='<form method="post" class="inline-form mt-3">'.jisshi_csrf_field().'<input type="hidden" name="action" value="generate_report_cards"><label>Periodo<select name="period_id">'.$po.'</select></label><label>Classe<select name="class_id">'.$co.'</select></label><button class="btn primary">Genera bozze pagelle</button></form>';}
    }
    $cards=fetch_all($pdo,'SELECT rc.*,p.name period_name,s.first_name,s.last_name,c.name class_name FROM '.table($config,'report_cards').' rc JOIN '.table($config,'assessment_periods').' p ON p.id=rc.period_id AND p.tenant_id=rc.tenant_id JOIN '.table($config,'students').' s ON s.id=rc.student_id AND s.tenant_id=rc.tenant_id LEFT JOIN '.table($config,'classes').' c ON c.id=rc.class_id AND c.tenant_id=rc.tenant_id WHERE rc.tenant_id=? ORDER BY p.ends_on DESC,s.last_name,s.first_name',[$tenant]);
    if($visible!==null)$cards=array_values(array_filter($cards,fn($x)=>in_array((int)$x['student_id'],$visible,true)&&(can_manage($context)||is_teacher($context)||$x['status']==='published')));
    if(!$cards)$body.=empty_state('Nessuna pagella','Crea un periodo e genera le bozze per una classe.');
    foreach($cards as $card){
        $items=fetch_all($pdo,'SELECT i.*,sub.name subject_name FROM '.table($config,'report_card_items').' i JOIN '.table($config,'subjects').' sub ON sub.id=i.subject_id AND sub.tenant_id=i.tenant_id WHERE i.tenant_id=? AND i.report_card_id=? ORDER BY sub.name',[$tenant,(int)$card['id']]);
        $body.='<article class="school-card"><div class="school-head"><div><h3>'.h($card['first_name'].' '.$card['last_name']).'</h3><span class="muted">'.h($card['period_name'].' · '.($card['class_name']??'')).'</span></div><span class="pill">'.h(['draft'=>'Bozza','approved'=>'Approvata','published'=>'Pubblicata'][$card['status']]??$card['status']).'</span></div>';
        if(can_manage($context)||is_teacher($context)){
            $body.='<form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="save_report_card"><input type="hidden" name="report_card_id" value="'.(int)$card['id'].'"><div class="table-wrap"><table><thead><tr><th>Materia</th><th>Proposta</th><th>Valutazione finale</th><th>Competenze / note</th></tr></thead><tbody>';
            foreach($items as $it)$body.='<tr><td>'.h($it['subject_name']).'</td><td>'.h($it['proposed_value']?:'—').'</td><td><input name="final_value['.(int)$it['id'].']" value="'.h($it['final_value']?:$it['proposed_value']).'" aria-label="Valutazione finale '.h($it['subject_name']).'"></td><td><input name="competency['.(int)$it['id'].']" value="'.h($it['competency']).'" aria-label="Competenze '.h($it['subject_name']).'"></td></tr>';
            $body.='</tbody></table></div><div class="form mt-3"><label>Esito<input name="outcome" value="'.h($card['outcome']).'" placeholder="Ammesso / Non ammesso / Sospensione giudizio"></label><label>Comportamento<input name="behavior" value="'.h($card['behavior']).'"></label><label>Assenze<input type="number" min="0" name="absences" value="'.(int)$card['absences'].'"></label><label class="full">Giudizio globale<textarea name="general_judgment" rows="2">'.h($card['general_judgment']).'</textarea></label></div><div class="actions"><span class="muted">Pubblicazione solo dopo approvazione.</span><span class="action-row"><button class="btn secondary" name="report_action" value="draft">Salva bozza</button><button class="btn secondary" name="report_action" value="approved">Approva</button><button class="btn primary" name="report_action" value="published">Pubblica pagella</button></span></div></form>';
        }else{
            $body.='<div class="table-wrap"><table><thead><tr><th>Materia</th><th>Valutazione</th><th>Competenze</th></tr></thead><tbody>';
            foreach($items as $it)$body.='<tr><td>'.h($it['subject_name']).'</td><td><strong>'.h($it['final_value']?:$it['proposed_value']).'</strong></td><td>'.h($it['competency']).'</td></tr>';
            $body.='</tbody></table></div><p><strong>Esito:</strong> '.h($card['outcome']?:'—').' · <strong>Comportamento:</strong> '.h($card['behavior']?:'—').' · <strong>Assenze:</strong> '.(int)$card['absences'].'</p>'.($card['general_judgment']?'<p>'.nl2br(h($card['general_judgment'])).'</p>':'');
        }
        $body.='</article>';
    }
    return '<div class="area-view area-'.$gradesView.'">'.$body.'</section></div>';
}

function communications_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $classes=fetch_all($pdo,'SELECT * FROM '.table($config,'classes').' WHERE tenant_id=? ORDER BY name',[$tenant]);
    $body=page_header($context,'Comunicazioni');
    if(can_manage($context)||is_teacher($context)){
        $options='<option value="">Tutta la scuola</option>';foreach($classes as $c)$options.='<option value="'.(int)$c['id'].'">'.h($c['name']).'</option>';
        $body.='<section class="section"><h2>Nuova comunicazione</h2><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_communication">'
            .'<label>Destinatari<select name="class_id">'.$options.'</select></label><label>Titolo<input name="title" required></label><label class="full">Messaggio<textarea name="body" required></textarea></label></div>'
            .'<div class="actions"><span></span><button class="btn primary">Pubblica</button></div></form></section>';
    }
    $comms=fetch_all($pdo,'SELECT c.*,i.name author_name,cl.name class_name,EXISTS(SELECT 1 FROM '.table($config,'communication_reads').' r WHERE r.communication_id=c.id AND r.identity_id=?) is_read FROM '.table($config,'communications').' c JOIN '.table($config,'identities').' i ON i.id=c.author_id LEFT JOIN '.table($config,'classes').' cl ON cl.id=c.class_id AND cl.tenant_id=c.tenant_id WHERE c.tenant_id=? ORDER BY c.created_at DESC LIMIT 50',[(int)$user['id'],$tenant]);
    $visibleClasses=visible_class_ids($pdo,$config,$user,$context);
    if($visibleClasses!==null)$comms=array_values(array_filter($comms,fn($c)=>empty($c['class_id'])||in_array((int)$c['class_id'],$visibleClasses,true)));
    $body.='<section class="section"><h2>Bacheca</h2>';
    foreach($comms as $c){
        $body.='<article class="row"><div><strong>'.h($c['title']).'</strong><br><span class="muted">'.h($c['author_name'].' · '.($c['class_name']?:'Tutta la scuola').' · '.date('d/m/Y H:i',strtotime($c['created_at']))).'</span><p>'.nl2br(h($c['body'])).'</p></div>';
        if($c['is_read'])$body.='<span class="badge">Letta</span>';
        else $body.='<form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="read_communication"><input type="hidden" name="communication_id" value="'.(int)$c['id'].'"><button class="btn secondary">Segna come letta</button></form>';
        $body.='</article>';
    }
    // Justifications for families and secretary.
    $visible=visible_student_ids($pdo,$config,$user,$context);
    $students=fetch_all($pdo,'SELECT * FROM '.table($config,'students').' WHERE tenant_id=? ORDER BY last_name,first_name',[$tenant]);
    if($visible!==null)$students=array_values(array_filter($students,fn($s)=>in_array((int)$s['id'],$visible,true)));
    if(is_parent($context)){
        $options='';foreach($students as $s)$options.='<option value="'.(int)$s['id'].'">'.h($s['first_name'].' '.$s['last_name']).'</option>';
        $body.='</section><section class="section"><h2>Giustifica un’assenza</h2><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_justification">'
            .'<label>Studente<select name="student_id">'.$options.'</select></label><label>Dal<input name="date_from" type="date" required></label><label>Al<input name="date_to" type="date" required></label><label>Motivo<input name="reason" required></label></div>'
            .'<div class="actions"><span></span><button class="btn primary">Invia giustificazione</button></div></form>';
    }
    $just=fetch_all($pdo,'SELECT j.*,s.first_name,s.last_name FROM '.table($config,'justifications').' j JOIN '.table($config,'students').' s ON s.id=j.student_id AND s.tenant_id=j.tenant_id WHERE j.tenant_id=? ORDER BY j.created_at DESC LIMIT 30',[$tenant]);
    if($visible!==null)$just=array_values(array_filter($just,fn($j)=>in_array((int)$j['student_id'],$visible,true)));
    $body.='<h2 class="mt-5">Giustificazioni</h2>';
    if(!$just)$body.='<p class="muted">Nessuna giustificazione.</p>';
    foreach($just as $j)$body.='<div class="row"><div><strong>'.h($j['first_name'].' '.$j['last_name']).'</strong><br><span class="muted">'.h($j['date_from'].' → '.$j['date_to'].' · '.$j['reason']).'</span></div><span class="pill">'.h($j['status']).'</span></div>';
    return $body.'</section>';
}

function colloqui_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $body=page_header($context,'Colloqui');
    if(can_manage($context)||is_teacher($context)){
        $body.='<section class="section"><h2>Nuova disponibilità</h2><form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_slot">'
            .'<label>Data e ora<input name="starts_at" type="datetime-local" required></label><label>Luogo / link<input name="location" value="Videocall"></label><button class="btn primary">Pubblica disponibilità</button></form></section>';
    }
    $slots=fetch_all($pdo,'SELECT s.*,i.name teacher_name,b.id booking_id FROM '.table($config,'colloqui_slots').' s JOIN '.table($config,'identities').' i ON i.id=s.teacher_id LEFT JOIN '.table($config,'colloqui_bookings').' b ON b.slot_id=s.id AND b.tenant_id=s.tenant_id WHERE s.tenant_id=? ORDER BY s.starts_at',[$tenant]);
    $visible=visible_student_ids($pdo,$config,$user,$context);
    $students=fetch_all($pdo,'SELECT * FROM '.table($config,'students').' WHERE tenant_id=? ORDER BY last_name,first_name',[$tenant]);
    if($visible!==null)$students=array_values(array_filter($students,fn($s)=>in_array((int)$s['id'],$visible,true)));
    $body.='<section class="section"><h2>Disponibilità</h2>';
    foreach($slots as $slot){
        $body.='<div class="row"><div><strong>'.h(date('d/m/Y H:i',strtotime($slot['starts_at'])).' · '.$slot['teacher_name']).'</strong><br><span class="muted">'.h($slot['location']).'</span></div>';
        if($slot['booking_id'])$body.='<span class="badge warn">Prenotato</span>';
        elseif(is_parent($context)){
            $options='';foreach($students as $s)$options.='<option value="'.(int)$s['id'].'">'.h($s['first_name'].' '.$s['last_name']).'</option>';
            $body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="book_slot"><input type="hidden" name="slot_id" value="'.(int)$slot['id'].'"><label>Studente<select name="student_id">'.$options.'</select></label><button class="btn primary">Prenota</button></form>';
        } else $body.='<span class="badge">Libero</span>';
        $body.='</div>';
    }
    return $body.'</section>';
}

