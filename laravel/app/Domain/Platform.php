<?php
declare(strict_types=1);
/* Modulo dominio Jisshi eseguito dal runtime Laravel. */
function platform_page(PDO $pdo, array $config, array $user): string {
    require_superadmin($pdo,$config,$user);
    $platformView=(string)($_GET['view']??'overview'); if(!in_array($platformView,['overview','schools','users','references','demo','integrations','system'],true))$platformView='overview';
    $tenants=fetch_all($pdo,'SELECT t.*, COUNT(DISTINCT m.identity_id) users, COUNT(DISTINCT s.id) students FROM '.table($config,'tenants').' t LEFT JOIN '.table($config,'memberships').' m ON m.tenant_id=t.id LEFT JOIN '.table($config,'students').' s ON s.tenant_id=t.id GROUP BY t.id ORDER BY t.is_demo ASC,t.name');
    $demo=array_values(array_filter($tenants,fn($t)=>(int)$t['is_demo']===1));
    $tenantLevels=[];foreach(fetch_all($pdo,'SELECT tenant_id,level_code FROM '.table($config,'tenant_levels').' WHERE status=\'active\' ORDER BY tenant_id,level_code') as $row)$tenantLevels[(int)$row['tenant_id']][]=$row['level_code'];
    $tenantCampuses=[];foreach(fetch_all($pdo,'SELECT * FROM '.table($config,'campuses').' ORDER BY tenant_id,is_primary DESC,name') as $row)$tenantCampuses[(int)$row['tenant_id']][]=$row;
    $mode=setting($pdo,$config,'cron_mode')?:($config['cron_mode']??'none');
    $last=setting($pdo,$config,'last_maintenance')?:'mai';
    $body=flash_html().invite_flash_html().'<header class="page-heading"><div class="eyebrow">Area piattaforma</div><h1>Piattaforma</h1><p class="lead">Gestisci scuole, utenti, demo e sistema. L’accesso alle funzioni di una scuola richiede selezione esplicita di scuola e ruolo ed è auditato.</p><p class="context-line">Piattaforma · Superadmin · Area: '.h(['overview'=>'Panoramica','schools'=>'Scuole','users'=>'Utenti','references'=>'Riferimenti ministeriali','demo'=>'Demo','integrations'=>'Integrazioni','system'=>'Sistema e backup'][$platformView]).'</p></header>'.app_update_banner($pdo,$config).tabs_html('platform',$platformView,['overview'=>'Panoramica','schools'=>'Scuole','users'=>'Utenti','references'=>'Riferimenti','demo'=>'Demo','integrations'=>'Integrazioni','system'=>'Sistema e backup']);
    if (!$tenants) {
        $body.='<section class="empty-state" data-area="overview"><span class="pill">Primo avvio</span><h2 class="mt-3">Piattaforma vuota, pronta per la prima scuola.</h2><p>Nessun dato didattico è presente. Crea la prima istituzione oppure installa una demo separata con dati inventati.</p>'
            .'<div class="choice-grid"><article class="choice"><h3>Crea una scuola</h3><p>Configura istituzione, codice, tipologia, plessi e amministratore scolastico.</p><a class="btn primary" href="#schools">Crea scuola</a></article>'
            .'<article class="choice"><h3>Installa la demo</h3><p>Due scuole sintetiche collegate per provare ruoli, registro, famiglia e cambio contesto.</p><form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="install_demo"><button class="btn secondary" type="submit">Installa scuola demo</button></form></article></div></section>';
    } else {
        $active=count(array_filter($tenants,fn($t)=>$t['status']==='active'));
        $body.='<div class="grid" data-area="overview"><article class="tile"><small>Scuole</small><strong>'.count($tenants).'</strong><p>'.$active.' attive</p></article>'
            .'<article class="tile"><small>Demo</small><strong class="text-value">'.($demo?'Installata':'Non installata').'</strong><p>Solo dati inventati.</p></article>'
            .'<article class="tile"><small>Manutenzione</small><strong class="text-value">'.h(['none'=>'Senza cron','cronjob'=>'cron-job.org','hosting'=>'Cron hosting'][$mode]??$mode).'</strong><p>Ultima: '.h($last).'</p></article></div>';
    }
    $body.='<section class="section" data-area="overview"><h2>Stato scuole e prossimi passi</h2><p class="muted">Checklist di avvio per ogni istituzione: percorsi, plesso principale, amministratore, classi e studenti.</p>';
    if(!$tenants)$body.=empty_state('Nessuna scuola','Crea la prima scuola dall’area Scuole oppure installa la demo separata.');
    foreach($tenants as $t){$tid=(int)$t['id'];$checks=['Percorsi'=>count(tenant_level_codes($pdo,$config,$tid))>0,'Plesso principale'=>primary_campus($pdo,$config,$tid)!==null,'Amministratore'=>(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'memberships').' WHERE tenant_id=? AND role="admin" AND status="active"',[$tid])['c']??0)>0,'Classi'=>(int)$t['students']>=0&&(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'classes').' WHERE tenant_id=?',[$tid])['c']??0)>0,'Studenti'=>(int)$t['students']>0];
      $body.='<div class="row"><div><strong>'.h($t['name']).'</strong><br><span class="muted">'.h(((int)$t['is_demo']?'Demo':'Scuola').' · '.tenant_status_label($t['status'])).'</span><div class="meta">';
      foreach($checks as $label=>$ok)$body.='<span class="'.($ok?'badge':'badge warn').'">'.($ok?'✓ ':'○ ').h($label).'</span>';
      $body.='</div></div><a class="btn secondary" href="?page=platform&view=schools#school-'.$tid.'">Apri scuola</a></div>';}
    $body.='</section>';
    $body.='<section class="section" id="schools" data-area="schools"><h2>Scuole</h2>';
    if (!$tenants) $body.='<p class="muted">Nessuna scuola presente.</p>';
    foreach ($tenants as $t) {
        $statusBadge=$t['status']==='active'?'badge':($t['status']==='suspended'?'badge warn':'badge bad');
        $body.='<article class="school-card" id="school-'.(int)$t['id'].'"><div class="school-head"><div><h3>'.h($t['name']).'</h3><span class="muted">'.h($t['code']).'</span></div><div class="action-row"><span class="'.$statusBadge.'">'.h(tenant_status_label($t['status'])).'</span>'.((int)$t['is_demo']?'<span class="pill">Demo</span>':'').'</div></div>'
            .'<div class="meta"><span class="pill">'.h(ucfirst($t['type'])).'</span><span class="pill">'.(int)$t['users'].' utenti</span><span class="pill">'.(int)$t['students'].' studenti</span></div>'
            .'<form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_school"><input type="hidden" name="tenant_id" value="'.(int)$t['id'].'">'
            .'<label>Nome scuola<input name="name" value="'.h($t['name']).'" required></label>'
            .'<label>Tipologia<select name="type">'
            .'<option value="statale"'.($t['type']==='statale'?' selected':'').'>Statale</option><option value="paritaria"'.($t['type']==='paritaria'?' selected':'').'>Paritaria</option><option value="privata"'.($t['type']==='privata'?' selected':'').'>Privata</option></select></label>'
            .level_multiselect($tenantLevels[(int)$t['id']]??level_codes_from_text((string)($t['levels']??''))).'</div>'
            .'<div class="actions"><div class="action-row">';
        if ($t['status']==='active') $body.='<button class="btn secondary" name="status_action" value="suspend" type="submit">Sospendi</button>';
        if ($t['status']!=='active') $body.='<button class="btn secondary" name="status_action" value="activate" type="submit">Riattiva</button>';
        if ($t['status']!=='archived') $body.='<button class="btn danger" name="status_action" value="archive" type="submit">Archivia</button>';
        $body.='</div><button class="btn primary" type="submit">Salva modifiche</button></div></form>';
        $linkedCampuses=$tenantCampuses[(int)$t['id']]??[];
        $body.='<div class="linked-campuses"><h4>Plessi collegati</h4>';
        if(!$linkedCampuses){
            $body.='<div class="alert info"><strong>Nessun plesso collegato.</strong> Crea ora la prima sede: sarà marcata come principale.</div>'
                .'<form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_tenant_campus"><input type="hidden" name="tenant_id" value="'.(int)$t['id'].'"><input type="hidden" name="is_primary" value="1"><label>Nome prima sede/plesso<input name="name" required value="Sede centrale"></label><label>Codice interno<input name="code" value="SEDE"></label><label>Codice meccanografico / riferimento<input name="reference_code" value="'.h($t['code']).'"></label><label>Indirizzo<input name="address"></label><label>Comune<input name="city"></label><label>CAP<input name="postal_code"></label></div><div class="actions"><span></span><button class="btn primary">Crea plesso principale</button></div></form>';
        }else{
            $body.='<div class="campus-list">';
            foreach($linkedCampuses as $campus){
                $body.='<div class="row"><div><strong>'.h($campus['name']).'</strong>'.(!empty($campus['is_primary'])?' <span class="badge">Principale</span>':'').'<br><span class="muted">'.h(trim(($campus['reference_code']?:$campus['code']).' · '.($campus['address']??'').' '.($campus['city']??''))).'</span></div>';
                if(empty($campus['is_primary']))$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="set_tenant_primary_campus"><input type="hidden" name="tenant_id" value="'.(int)$t['id'].'"><input type="hidden" name="campus_id" value="'.(int)$campus['id'].'"><button class="btn secondary">Rendi principale</button></form>';
                $body.='</div>';
            }
            $body.='</div><details><summary>Aggiungi plesso collegato</summary><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_tenant_campus"><input type="hidden" name="tenant_id" value="'.(int)$t['id'].'"><label>Nome plesso<input name="name" required placeholder="Plesso Nord"></label><label>Codice interno<input name="code" placeholder="NORD"></label><label>Codice meccanografico / riferimento<input name="reference_code"></label><label>Indirizzo<input name="address"></label><label>Comune<input name="city"></label><label>CAP<input name="postal_code"></label><label class="checkbox full"><input type="checkbox" name="is_primary" value="1"> Imposta come plesso principale</label></div><div class="actions"><span></span><button class="btn secondary">Aggiungi plesso</button></div></form></details>';
        }
        $body.='</div></article>';
    }
    $lookupCode=normalize_reference_code((string)($_GET['lookup_code']??''));
    $lookup=$lookupCode?reference_lookup($pdo,$config,$lookupCode):null;
    $lookupLevel=level_from_reference($lookup,'primaria');
    $body.='<h3>Crea una nuova scuola</h3><form method="get" class="toolbar lookup-form"><input type="hidden" name="page" value="platform"><input type="hidden" name="view" value="schools"><label class="toolbar-search">Codice meccanografico<input name="lookup_code" autocomplete="off" autocapitalize="characters" spellcheck="false" value="'.h($lookupCode).'" placeholder="Cerca nello snapshot ministeriale locale"></label><button class="btn secondary">Cerca e precompila</button></form>';
    if($lookupCode)$body.=$lookup?'<div class="alert success"><strong>'.h($lookup['name']).'</strong> · '.h(trim(($lookup['municipality']??'').' '.($lookup['province']??'').' '.($lookup['region']??''))).'<br><span class="muted">Fonte locale: '.h($lookup['source_name'].' '.$lookup['source_version']).'</span></div>':'<div class="alert info" role="status">'.h(reference_lookup_message($pdo,$config,$lookupCode,$lookup)).'</div>';
    $body.='<form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_school">'
        .'<label>Nome scuola<input name="name" required value="'.h($lookup['name']??'').'" placeholder="Istituto Comprensivo…"></label>'
        .'<label>Codice meccanografico / codice pubblico<input name="code" required value="'.h($lookupCode).'" placeholder="RMIC000001"></label>'
        .'<label>Tipologia<select name="type"><option value="statale"'.(($lookup['school_type']??'')==='statale'?' selected':'').'>Statale</option><option value="paritaria"'.(($lookup['school_type']??'')==='paritaria'?' selected':'').'>Paritaria</option><option value="privata"'.(($lookup['school_type']??'')==='privata'?' selected':'').'>Privata</option></select></label>'
        .level_multiselect([$lookupLevel])
        .'<fieldset class="full campus-fieldset"><legend>Prima sede/plesso</legend><p class="muted">La sede creata con la scuola viene collegata all’istituzione e marcata come <strong>plesso principale</strong>. Altri plessi possono essere aggiunti subito dopo.</p><div class="form">'
        .'<label>Nome prima sede/plesso<input name="primary_campus_name" required value="'.h($lookup['name']??'Sede centrale').'" placeholder="Sede centrale"></label>'
        .'<label>Codice interno plesso<input name="primary_campus_code" value="SEDE"></label>'
        .'<label>Codice meccanografico / riferimento plesso<input name="primary_campus_reference_code" value="'.h($lookupCode).'" placeholder="Codice della sede, se diverso"></label>'
        .'<label>Indirizzo<input name="primary_campus_address" value="'.h($lookup['address']??(!empty($lookup['metadata']) ? (json_decode((string)$lookup['metadata'],true)['indirizzoscuola']??json_decode((string)$lookup['metadata'],true)['indirizzo']??'') : '')).'"></label>'
        .'<label>Comune<input name="primary_campus_city" value="'.h($lookup['municipality']??'').'"></label>'
        .'<label>CAP<input name="primary_campus_postal_code" value="'.h($lookup['postal_code']??(!empty($lookup['metadata']) ? (json_decode((string)$lookup['metadata'],true)['capscuola']??json_decode((string)$lookup['metadata'],true)['cap']??'') : '')).'"></label>'
        .'<label>Provincia<input name="primary_campus_province" value="'.h($lookup['province']??'').'"></label>'
        .'<label>Regione<input name="primary_campus_region" value="'.h($lookup['region']??'').'"></label>'
        .'</div></fieldset>'
        .section_toggles(school_presets()[$lookupLevel]['sections'])
        .'<label>Indirizzo / opzione<select name="study_track_code">'.track_options().'</select></label>'
        .'<label class="checkbox"><input type="checkbox" name="generate_preset" value="1" checked> Genera classi e materie dai preset dei percorsi selezionati</label>'
        .'<label>Nome amministratore scuola<input name="admin_name" required></label>'
        .'<label>Email amministratore scuola<input name="admin_email" type="email" required></label>'
        .'<p class="muted full">L’amministratore riceve un link di invito monouso e sceglie personalmente la password.</p>'
        .'</div><div class="actions"><span class="muted">Il superadmin accede alle funzioni della scuola solo con contesto esplicito scuola/ruolo e audit; non viene creata una membership permanente.</span><button class="btn primary" type="submit">Crea scuola</button></div></form></section>';

    $referenceSources=fetch_all($pdo,'SELECT s.*,COUNT(e.id) entries FROM '.table($config,'reference_sources').' s LEFT JOIN '.table($config,'reference_entries').' e ON e.source_id=s.id GROUP BY s.id ORDER BY s.created_at DESC LIMIT 20');
    $referenceMode=reference_update_mode($pdo,$config);$referenceStatus=reference_update_status($pdo,$config);$referenceLastCheck=setting($pdo,$config,'reference_last_check');
    $body.='<section class="section" id="references" data-area="references"><h2>Riferimenti ministeriali</h2><p class="muted">Dataset ufficiali già precompilati dal Portale unico dei dati della scuola. Con <strong>Aggiorna</strong> o <strong>Aggiorna tutto</strong> l’elaborazione a blocchi prosegue automaticamente fino a completamento, pausa, annullamento o errore: nessun click di continuazione è necessario. Origine, licenza, formato, schema e checksum vengono verificati prima dell’applicazione. Nessun dato personale viene inviato.</p>';
    $body.=reference_browser_html($pdo,$config);
    $updateAll=reference_update_all_state($pdo,$config);$updateAllPayload=reference_update_all_payload($updateAll);
    if(in_array($updateAll['status']??'',['running','paused'],true)||!empty($updateAll['results'])){
        $body.='<div class="alert info" data-reference-update-all data-csrf="'.h(jisshi_csrf_token()).'"><strong>Aggiornamento completo fonti</strong> · stato: <span data-update-all-status>'.h($updateAll['status']??'').'</span>'
            .'<div class="progress-track" role="progressbar" aria-label="Avanzamento aggiornamento completo" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.h((string)$updateAllPayload['progress_percent']).'"><span data-update-all-bar style="width:'.h((string)$updateAllPayload['progress_percent']).'%"></span></div>'
            .'<span data-update-all-text>'.h($updateAllPayload['done'].'/'.$updateAllPayload['total'].' dataset · '.$updateAllPayload['progress_percent'].'%'.($updateAllPayload['current']?' · in corso: '.$updateAllPayload['current']:'' )).'</span>';
        foreach((array)($updateAll['results']??[]) as $rc=>$rr){
            $body.='<br><span class="muted">'.h($rc).': '.h($rr['status']).(!empty($rr['version'])?' '.h($rr['version']):'').(isset($rr['entries'])?' · '.(int)$rr['entries'].' record · +'.(int)($rr['new']??0).' nuovi · '.(int)($rr['changed']??0).' modificati · '.(int)($rr['removed']??0).' rimossi':'').(!empty($rr['note'])?' · '.h($rr['note']):'').(!empty($rr['error'])?' · '.h($rr['error']):'').'</span>';
            if(($rr['status']??'')==='applied')$body.=' <form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="rollback_reference"><input type="hidden" name="dataset_code" value="'.h($rc).'"><button class="btn ghost">Rollback</button></form>';
        }
        $body.='<div class="action-row mt-3">';
        if(($updateAll['status']??'')==='running')$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="pause_all_references"><button class="btn secondary">Pausa globale</button></form><form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="cancel_all_references"><button class="btn danger">Annulla globale</button></form>';
        if(($updateAll['status']??'')==='paused')$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_all_references"><button class="btn primary">Riprendi aggiornamento completo</button></form><form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="cancel_all_references"><button class="btn danger">Annulla globale</button></form>';
        $body.='</div></div>';
        if(($updateAll['status']??'')==='running')$body.='<noscript><meta http-equiv="refresh" content="5"></noscript>';
    }
    $availableReferences=array_filter($referenceStatus,fn($row)=>($row['state']??'')==='available');
    if($availableReferences)$body.='<div class="alert info"><strong>Aggiornamento disponibile</strong> per '.count($availableReferences).' dataset ministeriali. Controlla versioni ed esiti nella tabella, poi seleziona Aggiorna.</div>';
    $body.='<form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="set_reference_update_mode"><label>Aggiornamento periodico<select name="reference_update_mode"><option value="notify"'.($referenceMode==='notify'?' selected':'').'>Solo avviso</option><option value="auto"'.($referenceMode==='auto'?' selected':'').'>Automatico controllato</option><option value="off"'.($referenceMode==='off'?' selected':'').'>Disattivato</option></select><span class="field-help">Controllo settimanale tramite cron hosting, cron-job.org, manutenzione manuale o visite alla piattaforma.</span></label>'
        .'<div><strong>Ultimo controllo</strong><br>'.h($referenceLastCheck?:'Mai eseguito').'<br><span class="muted">Modalità: '.h(['notify'=>'solo avviso','auto'=>'automatico','off'=>'disattivato'][$referenceMode]).'</span></div></div><div class="actions"><button class="btn secondary" name="action" value="check_reference_updates">Controlla ora</button><button class="btn secondary" name="action" value="update_all_references">Aggiorna tutto</button><button class="btn primary">Salva modalità</button></div></form>';
    $body.='<div class="table-wrap"><table><thead><tr><th scope="col">Elemento da aggiornare</th><th scope="col">Origine e scopo</th><th scope="col">Versione attuale</th><th scope="col">Versione disponibile</th><th scope="col">Verifica</th><th scope="col">Azione</th></tr></thead><tbody>';
    foreach(reference_catalog_definitions() as $code=>$definition){
        $installed=reference_installed_source($pdo,$config,$code);$state=$referenceStatus[$code]??[];
        $stateLabel=['available'=>'Aggiornamento disponibile','staged'=>'Preparato: anteprima pronta','processing'=>'Elaborazione automatica in corso','paused'=>'Elaborazione in pausa','cancelled'=>'Elaborazione annullata','current'=>'Aggiornato','rolled_back'=>'Rollback applicato','error'=>'Errore elaborazione'][$state['state']??'']??($installed?'Installato':'Non installato');
        $diff=$state['diff']??null;
        $body.='<tr><td><strong>'.h($definition['name']).'</strong><br><span class="muted">'.h($code).' · JSON preferito · fallback CSV/XML · IODL 2.0</span></td>'
            .'<td>Portale unico dei dati della scuola<br><span class="muted">'.h($definition['purpose']).'</span><br><a href="'.h($definition['catalog_url']).'" rel="noopener noreferrer">Catalogo ufficiale</a></td>'
            .'<td>'.h($installed?($installed['version'].' · '.($installed['data_date']?:'data non indicata').' · '.(int)$installed['entries'].' voci'):'Non installato').'</td>'
            .'<td>'.h(!empty($state['version'])?($state['version'].' · '.($state['data_date']??'').(!empty($state['size'])?' · '.number_format(((int)$state['size'])/1048576,1,',','.').' MB':'')):'Da verificare').'<br><span class="badge '.(($state['state']??'')==='available'||($state['state']??'')==='staged'?'warn':'').'">'.h($stateLabel).'</span></td>'
            .'<td>'.h($state['verification']??'JSON ufficiale preferito; fallback CSV/XML solo se JSON assente o non valido. Origine HTTPS, licenza, schema e SHA-256 verificati durante Aggiorna')
            .($diff?'<br><span class="muted">Anteprima: '.(int)$diff['entries'].' voci · '.(int)$diff['new'].' nuove · '.(int)$diff['changed'].' modificate · '.(int)$diff['removed'].' rimosse</span>':'')
            .(!empty($state['checksum'])?'<br><code>SHA-256 '.h(substr($state['checksum'],0,16)).'…</code>':'').(!empty($state['chosen_format'])?'<br><span class="muted">Formato scelto: '.h($state['chosen_format']).' · '.h($state['fallback_reason']??'').(!empty($state['processed_records'])?' · '.(int)$state['processed_records'].' record elaborati':'').(!empty($state['download_seconds'])?' · download '.h((string)$state['download_seconds']).' s':'').(!empty($state['parse_seconds'])?' · parsing '.h((string)$state['parse_seconds']).' s':'').'</span>':'')
            .(!empty($state['error'])?'<br><span class="muted">'.h($state['error']).'</span>':'');
        if(in_array($state['state']??'',['processing','paused','error'],true)){
            $pct=$state['progress_percent']??null;
            $body.='<div data-reference-progress="'.h($code).'" data-csrf="'.h(jisshi_csrf_token()).'"><div class="progress-track" role="progressbar" aria-label="Avanzamento '.h($code).'" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.h($pct===null?'0':(string)$pct).'"><span data-progress-bar style="width:'.h($pct===null?'5':(string)$pct).'%"></span></div>'
                .'<span class="muted" data-progress-text>'.h(($pct===null?'Avanzamento in corso':number_format((float)$pct,1,',','.').'%').' · '.(int)($state['processed_records']??0).' record · '.number_format((float)($state['parse_seconds']??0),1,',','.').' s'.(($state['state']??'')==='processing'?' · automatico, nessun click necessario':'')).'</span></div>';
            if(($state['state']??'')==='processing')$body.='<noscript><meta http-equiv="refresh" content="5"></noscript>';
        }
        $body.='</td><td><div class="action-row">';
        if(!in_array($state['state']??'',['processing','paused'],true))$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn primary">Aggiorna</button></form>';
        if(($state['state']??'')==='processing')$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="pause_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn secondary">Pausa</button></form><form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="cancel_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn danger">Annulla</button></form>';
        if(($state['state']??'')==='paused')$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="retry_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn primary">Riprendi</button></form><form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="cancel_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn danger">Annulla</button></form>';
        if(($state['state']??'')==='error')$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="retry_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn primary">Riprova</button></form><form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="cancel_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn danger">Annulla</button></form>';
        if(($state['state']??'')==='staged')$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="apply_reference_update"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn secondary">Applica anteprima</button></form>';
        $previous=fetch_one($pdo,'SELECT id FROM '.table($config,'reference_sources').' WHERE code=? AND status=\'archived\' LIMIT 1',[$code]);
        if($previous)$body.='<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="rollback_reference"><input type="hidden" name="dataset_code" value="'.h($code).'"><button class="btn ghost">Rollback</button></form>';
        $body.='</div></td></tr>';
    }
    $body.='</tbody></table></div>';
    $body.='<details><summary>Opzioni avanzate: importazione manuale di eccezione</summary><p class="muted">Usare solo se il download ufficiale non è raggiungibile dall’hosting o per dizionari ufficiali aggiuntivi. Il flusso ordinario non richiede URL o schema manuali.</p>'
        .'<form method="post" enctype="multipart/form-data"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="import_reference">'
        .'<label>Codice fonte<input name="source_code" required placeholder="MIM-SCUOLE-STATALI"></label><label>Nome fonte<input name="source_name" required placeholder="Anagrafe scuole statali"></label>'
        .'<label>Versione / anno<input name="version" required placeholder="2026/2027"></label><label>Data dati<input name="data_date" type="date"></label>'
        .'<label>URL ufficiale<input name="source_url" type="url" placeholder="https://dati.istruzione.it/..."></label><label>Licenza<input name="license" value="IODL 2.0"></label>'
        .'<label>Tipo voci<select name="entry_type"><option value="school">Istituzioni/plessi</option><option value="study_track">Indirizzi/opzioni</option><option value="subject">Materie</option><option value="competition_class">Classi di concorso</option><option value="municipality">Comuni</option><option value="province">Province</option><option value="region">Regioni</option></select></label>'
        .'<label>File JSON/XML/CSV<input type="file" name="reference_file" accept=".json,.xml,.csv,application/json,text/xml,text/csv" required></label></div>'
        .'<div class="actions"><span class="muted">Massimo 90 MB. JSON è il formato preferito; CSV/XML sono fallback. Il checksum viene calcolato e registrato.</span><button class="btn secondary">Importa snapshot manuale</button></div></form></details>';
    if($referenceSources){
        $body.='<h3>Snapshot installati</h3><div class="table-wrap"><table><thead><tr><th scope="col">Fonte</th><th scope="col">Versione</th><th scope="col">Voci</th><th scope="col">Licenza</th><th scope="col">SHA-256</th></tr></thead><tbody>';
        foreach($referenceSources as $source)$body.='<tr><td><strong>'.h($source['name']).'</strong><br><span class="muted">'.h($source['code'].' · '.$source['status']).'</span></td><td>'.h($source['version']).'</td><td>'.(int)$source['entries'].'</td><td>'.h($source['license']?:'—').'</td><td><code>'.h(substr($source['checksum'],0,16)).'…</code></td></tr>';
        $body.='</tbody></table></div>';
    }
    $body.='</section>';
    $body.='<section class="section" id="demo" data-area="demo"><h2>Scuola demo</h2>';
    if ($demo) {
        $body.='<p>Demo installata: <strong>'.h(implode(', ',array_map(fn($t)=>$t['name'],$demo))).'</strong>. Contiene solo dati inventati.</p>'
            .'<div class="demo"><strong>Account demo</strong><br>admin@jisshi.local · segreteria@jisshi.local · docente@jisshi.local<br>genitore@jisshi.local · studente@jisshi.local<br>Password: <code>JisshiDemo2026!</code></div>'
            .'<form method="post" class="mt-4"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="remove_demo"><label class="full">Per rimuovere la demo scrivi ELIMINA DEMO<input name="confirm" required autocomplete="off"></label></div><div class="actions"><span class="muted">Verranno rimossi solo tenant e account marcati demo.</span><button class="btn danger" type="submit">Rimuovi demo</button></div></form>';
    } else {
        $body.='<p class="muted">Nessuna demo installata. Puoi crearla ora con due scuole dimostrative collegate e dati inventati.</p><form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="install_demo"><button class="btn primary" type="submit">Installa scuola demo</button></form>';
    }
    $body.='</section>';

    $host=(string)($_SERVER['HTTP_HOST']??'localhost');
    if(!preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/',$host))$host='localhost';
    $base=(is_https()?'https':'http').'://'.$host.($_SERVER['SCRIPT_NAME']??'/index.php');
    $installedManifest=is_file(JISSHI_ROOT.'/jisshi-storage/installed-release.json') ? json_decode((string)file_get_contents(JISSHI_ROOT.'/jisshi-storage/installed-release.json'),true) : null;
    $installedVersion=is_array($installedManifest) ? (string)($installedManifest['version']??JISSHI_VERSION) : JISSHI_VERSION;
    if($platformView==='integrations'){
        $body.='<section class="section" data-area="integrations"><h2>Integrazioni esterne</h2><p>Adapter predisposti con configurazione guidata, ambienti mock/sandbox, validazione tracciati, code, retry e audit. Nessuna integrazione è dichiarata conforme o accreditata: le funzioni restano non attive finché accreditamenti, contratti, credenziali e verifiche esterne non sono completati.</p><div class="alert info">Le credenziali sono cifrate in storage protetto e non vengono mostrate in chiaro né registrate in audit. In assenza dei requisiti esterni sono disponibili solo mock, validazione e fallback manuali/export.</div>';
        foreach(integration_definitions() as $code=>$def){
            $cfg=integration_config($pdo,$config,$code);$status=integration_status($cfg,$def);
            $body.='<article class="card panel mt-3"><h3>'.h($def['name']).'</h3><p>'.h($def['purpose']).'</p><p><span class="pill">'.h($status).'</span> <span class="pill">Tipologie: '.h(implode(', ',$def['school_types'])).'</span> <span class="pill">Fallback: '.h($def['fallback']).'</span></p><details><summary>Checklist accreditamento e documenti richiesti</summary><ul>';
            foreach($def['checklist'] as $i=>$item)$body.='<li><label class="checkbox"><input type="checkbox" disabled'.(!empty($cfg['checklist'][$i])?' checked':'').'> '.h($item).'</label></li>';
            $body.='</ul></details><form method="post" class="mt-3">'.jisshi_csrf_field().'<input type="hidden" name="action" value="save_integration"><input type="hidden" name="integration" value="'.h($code).'"><div class="form"><label>Ambiente<select name="environment"><option value="mock"'.(($cfg['environment']??'mock')==='mock'?' selected':'').'>Mock locale</option><option value="sandbox"'.(($cfg['environment']??'')==='sandbox'?' selected':'').'>Sandbox/test esterno</option><option value="production"'.(($cfg['environment']??'')==='production'?' selected':'').'>Produzione (solo dopo accreditamento)</option></select></label><label>Feature flag tipologie scuola<input name="school_types" value="'.h(implode(',',(array)($cfg['school_types']??$def['school_types']))).'" placeholder="statale,paritaria,privata"></label>';
            foreach($def['fields'] as $field=>$label)$body.='<label>'.h($label).'<input name="field_'.h($field).'" type="'.(str_contains($field,'secret')||str_contains($field,'password')||str_contains($field,'key')?'password':'text').'" autocomplete="off" placeholder="'.(!empty($cfg['fields'][$field])?'Configurato (mascherato)':'Non configurato').'"></label>';
            $body.='</div><fieldset><legend>Checklist completata</legend>';
            foreach($def['checklist'] as $i=>$item)$body.='<label class="checkbox"><input type="checkbox" name="checklist[]" value="'.$i.'"'.(!empty($cfg['checklist'][$i])?' checked':'').'> '.h($item).'</label>';
            $body.='</fieldset><div class="actions"><span class="muted">Lascia vuoti i segreti per mantenerli invariati.</span><button class="btn secondary">Salva configurazione cifrata</button></div></form><form method="post" class="mt-3">'.jisshi_csrf_field().'<input type="hidden" name="action" value="test_integration"><input type="hidden" name="integration" value="'.h($code).'"><label>Tracciato di prova JSON<textarea name="payload" rows="3">'.h(json_encode($def['sample'],JSON_UNESCAPED_UNICODE)).'</textarea></label><div class="actions"><span class="muted">Validazione locale e accodamento mock; nessun invio esterno senza requisiti completati.</span><button class="btn secondary">Valida e accoda mock</button></div></form></article>';
        }
        $body.='</section>';
    }
    $tenantOptions='';foreach($tenants as $t)$tenantOptions.='<option value="'.(int)$t['id'].'">'.h($t['name'].' · '.((int)$t['is_demo']?'Demo':'Scuola').' · '.tenant_status_label($t['status'])).'</option>';
    $platformBackupPreview='';$ppreview=$_SESSION['platform_backup_preview']??null;
    if($ppreview){$m=$ppreview['manifest'];$opts='';$rows='';foreach((array)($m['tenants']??[]) as $t){$opts.='<option value="'.h($t['code']??'').'">'.h(($t['code']??'').' · '.($t['name']??'')).'</option>';$rows.='<li><strong>'.h($t['code']??'').'</strong> · '.h($t['name']??'').' · '.h($t['type']??'').' · '.h($t['status']??'').'</li>';}
      $platformBackupPreview='<div class="alert info"><strong>Anteprima archivio unico</strong><br>Versione: '.h($m['version']??'').' · Creato: '.h($m['created_at']??'').' · Checksum: <code>'.h(substr((string)($m['checksum']??''),0,24)).'…</code><ul>'.$rows.'</ul><p>Indica il codice meccanografico del solo tenant da ripristinare. Gli altri tenant restano invariati; prima viene salvato uno snapshot pre-ripristino per rollback.</p><form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="confirm_platform_tenant_restore"><div class="form"><label>Codice meccanografico tenant<select name="mechanographic_code" required>'.$opts.'</select></label><label>Conferma forte<input name="confirm_text" placeholder="RIPRISTINA CODICE" required autocomplete="off"></label></div><div class="actions"><span class="muted">Esempio: RIPRISTINA RMIC000001</span><button class="btn danger">Ripristina solo questo tenant</button></div></form></div>';}
    $tenantBackupPreview='';$preview=$_SESSION['tenant_backup_preview']??null;
    if($preview){$m=$preview['manifest'];$counts='';foreach((array)($m['counts']??[]) as $k=>$v)if($v)$counts.='<span class="pill">'.h($k).': '.(int)$v.'</span> ';
      $tenantBackupPreview='<div class="alert info"><strong>Anteprima ripristino tenant</strong><br>Origine: '.h(($m['tenant']['name']??'').' ('.($m['tenant']['code']??'').')').' · Versione: '.h($m['version']??'').' · Creato: '.h($m['created_at']??'').'<br>Checksum: <code>'.h(substr((string)($m['checksum']??''),0,24)).'…</code><div class="meta">'.$counts.'</div><p>Sarà sostituita solo la scuola di destinazione selezionata. Prima viene salvato uno snapshot pre-ripristino per rollback.</p><form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="confirm_tenant_backup"><label>Conferma forte<input name="confirm_text" placeholder="RIPRISTINA TENANT" required autocomplete="off"></label><button class="btn danger">Ripristina solo questa scuola</button></form></div>';}
    $body.='<section class="section" id="system" data-area="system"><h2>Sistema e aggiornamenti</h2><p><strong>Versione pacchetto:</strong> '.h($installedVersion).' · <strong>Migrazioni:</strong> applicate automaticamente e in modo idempotente all’avvio.</p>'
        .'<div class="alert info"><strong>Come aggiornare:</strong> scarica prima il backup completo. Poi usa il pulsante qui sotto: il bootstrap <code>index.php</code> scarica l’ultima release ufficiale da GitHub, verifica SHA-256 e manifest, crea staging e backup dei file, preserva <code>jisshi-config.php</code>, <code>jisshi-storage/</code> e database, sostituisce i file applicativi e consente rollback. Se l’hosting blocca il download HTTPS, carica manualmente lo ZIP ufficiale e il suo SHA-256.</div>'
        .'<div class="action-row"><form method="post" action="index.php">'.jisshi_csrf_field().'<input type="hidden" name="action" value="bootstrap_update"><button class="btn primary" type="submit">Scarica e installa aggiornamento da GitHub</button></form><form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="check_app_update"><button class="btn secondary" type="submit">Controlla aggiornamenti</button></form></div><p class="muted">Controllo automatico giornaliero tramite manutenzione/cron; ultimo controllo: '.h(app_update_status($pdo,$config)['checked_at']??'mai').'. Nessun dato personale viene inviato.</p>'
        .'<form method="post" action="index.php" enctype="multipart/form-data" class="mt-4"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="bootstrap_upload_update">'
        .'<label>ZIP release ufficiale<input type="file" name="package" accept=".zip,application/zip" required></label>'
        .'<label>SHA-256 atteso<input name="sha256" pattern="[A-Fa-f0-9]{64}" required autocomplete="off" placeholder="64 caratteri esadecimali"></label></div>'
        .'<div class="actions"><span class="muted">Fallback manuale: il pacchetto viene comunque verificato prima dell’estrazione.</span><button class="btn secondary" type="submit">Verifica e installa ZIP</button></div></form>'
        .'<p class="muted mt-3">Backup completo, ripristino, token cron e manutenzione globale sono riservati al superadmin. Guida: <code>docs/operations/updating.md</code>.</p>'
        .'<p><strong>URL manutenzione</strong><br><code>'.h($base.'?route=maintenance').'</code></p><p><strong>Header cron</strong><br><code>X-Jisshi-Cron: '.h($config['cron_token']).'</code></p>'
        .'<div class="action-row"><form method="post">'.jisshi_csrf_field().'<input type="hidden" name="action" value="run_maintenance"><button class="btn primary">Esegui manutenzione ora</button></form>'
        .'<form method="post" action="?route=backup">'.jisshi_csrf_field().'<button class="btn secondary">Scarica backup completo</button></form></div>'
        .'<form method="post" class="mt-4"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="set_cron_mode"><label>Modalità manutenzione<select name="cron_mode"><option value="none"'.($mode==='none'?' selected':'').'>Senza cron</option><option value="cronjob"'.($mode==='cronjob'?' selected':'').'>cron-job.org</option><option value="hosting"'.($mode==='hosting'?' selected':'').'>Cron hosting</option></select></label></div><div class="actions"><span></span><button class="btn secondary">Salva modalità</button></div></form>'
        .'<h3>Automazione notturna</h3><p class="muted">Con cron hosting o cron-job.org attivo, nella finestra configurata Jisshi controlla le nuove versioni e aggiorna automaticamente le fonti ministeriali in coda sequenziale, con riepilogo, errori isolati e rollback. Senza cron restano avviso e avvio manuale o automatico in sessione. L’aggiornamento applicativo automatico avviene solo con politica <strong>Automatico</strong> esplicitamente selezionata, con backup pre-update, verifica SHA-256/manifest, rollback e audit.</p>'
        .'<form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="set_automation">'
        .'<label>Politica aggiornamento Jisshi<select name="app_update_policy"><option value="notify"'.(automation_settings($pdo,$config)['app_update_policy']==='notify'?' selected':'').'>Solo avviso</option><option value="auto"'.(automation_settings($pdo,$config)['app_update_policy']==='auto'?' selected':'').'>Automatico notturno con cron</option><option value="off"'.(automation_settings($pdo,$config)['app_update_policy']==='off'?' selected':'').'>Disattivato</option></select></label>'
        .'<label>Inizio finestra notturna<input type="time" name="nightly_start" value="'.h(automation_settings($pdo,$config)['nightly_start']).'"></label>'
        .'<label>Fine finestra notturna<input type="time" name="nightly_end" value="'.h(automation_settings($pdo,$config)['nightly_end']).'"></label>'
        .'<label class="checkbox"><input type="checkbox" name="nightly_enabled" value="1"'.(automation_settings($pdo,$config)['nightly_enabled']?' checked':'').'> Aggiorna fonti ministeriali di notte se cron attivo</label>'
        .'</div><div class="actions"><span class="muted">Modalità cron attuale: '.h($mode).' · Ultima manutenzione: '.h($last).'</span><button class="btn primary">Salva automazione</button></div></form>'
        .security_posture_html($pdo,$config)
        .'<h3>Backup, verifica e disaster recovery</h3><p class="muted">Obiettivi operativi configurabili; non sostituiscono copie separate, prove di ripristino e procedure organizzative. L’archivio unico include metadati e contenuto degli allegati gestionali entro il limite di sicurezza di 20 MB.</p>'
        .'<form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="set_backup_policy"><label>Retention giorni<input name="retention_days" type="number" min="1" max="3650" value="'.backup_policy($pdo,$config)['retention_days'].'"></label><label>RPO obiettivo ore<input name="rpo_hours" type="number" min="1" max="720" value="'.backup_policy($pdo,$config)['rpo_hours'].'"></label><label>RTO obiettivo ore<input name="rto_hours" type="number" min="1" max="720" value="'.backup_policy($pdo,$config)['rto_hours'].'"></label><label>Verifica archivio ogni giorni<input name="verify_frequency_days" type="number" min="1" max="365" value="'.backup_policy($pdo,$config)['verify_frequency_days'].'"></label></div><div class="actions"><span></span><button class="btn secondary">Salva politica backup/DR</button></div></form>'
        .'<form method="post" enctype="multipart/form-data" class="mt-4"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="verify_backup"><label>Archivio da verificare senza ripristino<input type="file" name="backup" accept="application/json,.json" required></label><label>Passphrase se cifrato<input type="password" name="passphrase" autocomplete="current-password"></label></div><div class="actions"><span class="muted">Verifica struttura, checksum, conteggi e allegati; nessun dato sostituito.</span><button class="btn secondary">Verifica archivio</button></div></form>'
        .'<h3>Archivio unico piattaforma</h3><p>Il backup è sempre un unico archivio piattaforma con manifest tenant, conteggi e checksum. Dal medesimo archivio è possibile ripristinare l’intera piattaforma oppure un solo tenant indicando il codice meccanografico.</p>'
        .'<form method="post" action="?route=backup"><div class="form">'.jisshi_csrf_field().'<label>Passphrase cifratura facoltativa<input type="password" name="passphrase" autocomplete="new-password" placeholder="Almeno 12 caratteri"></label></div><div class="actions"><span class="muted">Archivio unico; passphrase facoltativa AES-256-GCM.</span><button class="btn secondary">Scarica archivio unico piattaforma</button></div></form>'
        .'<form method="post" enctype="multipart/form-data" class="mt-4"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="preview_platform_backup"><label>Archivio unico piattaforma<input type="file" name="backup" accept="application/json,.json" required></label><label>Passphrase se cifrato<input type="password" name="passphrase" autocomplete="current-password"></label></div><div class="actions"><span class="muted">Anteprima tenant contenuti; nessun dato sostituito in questa fase.</span><button class="btn secondary">Anteprima archivio unico</button></div></form>'
        .$platformBackupPreview
        .'<details class="mt-4"><summary>Compatibilità: backup selettivi esistenti</summary><p>I backup tenant creati in precedenza restano leggibili per ripristino selettivo. Il flusso principale è archivio unico con ripristino per codice meccanografico.</p><form method="post" enctype="multipart/form-data"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="preview_tenant_backup"><label>Scuola di destinazione<select name="tenant_id">'.$tenantOptions.'</select></label><label>File backup tenant esistente<input type="file" name="backup" accept="application/json,.json" required></label><label>Passphrase se cifrato<input type="password" name="passphrase" autocomplete="current-password"></label></div><div class="actions"><span></span><button class="btn secondary">Anteprima backup selettivo esistente</button></div></form>'.$tenantBackupPreview.'</details>'
        .'<h3>Ripristino completo dall’archivio unico</h3><form method="post" enctype="multipart/form-data">'.jisshi_csrf_field().'<input type="hidden" name="action" value="restore_backup"><label>Archivio unico JSON<input type="file" name="backup" accept="application/json,.json" required></label><label>Passphrase se cifrato<input type="password" name="passphrase" autocomplete="current-password"></label><label>Conferma forte<input name="confirm_text" placeholder="RIPRISTINA PIATTAFORMA" required autocomplete="off"></label><p class="muted">Prima del ripristino viene salvato uno snapshot piattaforma cifrato a riposo per rollback operativo.</p><div class="actions"><span></span><button class="btn danger">Ripristina intera piattaforma</button></div></form></section>';

    $backupRuns=[];try{$backupRuns=fetch_all($pdo,'SELECT * FROM '.table($config,'backup_runs').' ORDER BY created_at DESC,id DESC LIMIT 20');}catch(Throwable){}
    $body.='<section class="section" data-area="system"><h2>Operazioni backup e ripristino</h2>';
    if(!$backupRuns)$body.='<p class="muted">Nessuna operazione registrata.</p>';
    else{$body.='<div class="table-wrap"><table><thead><tr><th scope="col">Quando</th><th scope="col">Ambito</th><th scope="col">Operazione</th><th scope="col">Cifrato</th><th scope="col">Checksum</th></tr></thead><tbody>';foreach($backupRuns as $r)$body.='<tr><td>'.h($r['created_at']).'</td><td>'.h($r['scope']).'</td><td>'.h($r['action']).'</td><td>'.((int)$r['encrypted']?'Sì':'No').'</td><td><code>'.h(substr((string)($r['checksum']??''),0,16)).'…</code></td></tr>';$body.='</tbody></table></div>';}
    $body.='</section>';
    $audit=fetch_all($pdo,'SELECT a.*,i.name identity_name,t.name tenant_name FROM '.table($config,'audit').' a LEFT JOIN '.table($config,'identities').' i ON i.id=a.identity_id LEFT JOIN '.table($config,'tenants').' t ON t.id=a.tenant_id ORDER BY a.created_at DESC LIMIT 30');
    $body.='<section class="section" data-area="system"><h2>Audit piattaforma</h2><div class="table-wrap"><table><thead><tr><th scope="col">Quando</th><th scope="col">Utente</th><th scope="col">Scuola</th><th scope="col">Azione</th><th scope="col">Dettagli</th></tr></thead><tbody>';
    foreach($audit as $a)$body.='<tr><td>'.h($a['created_at']).'</td><td>'.h($a['identity_name']?:'Sistema').'</td><td>'.h($a['tenant_name']?:'Piattaforma').'</td><td>'.h($a['action']).'</td><td>'.h($a['details']).'</td></tr>';
    if($platformView==='users') $body.=users_management_html($pdo,$config,$user,null);
    return '<div class="area-view area-'.$platformView.'">'.$body.'</tbody></table></div></section></div>';
}

function handle_platform_action(PDO $pdo, array $config, array $user): void {
    require_csrf();
    $action=(string)($_POST['action']??'');
    try {
        if ($action==='logout') {
            if(impersonation_state())end_impersonation($pdo,$config,'logout'); $_SESSION=[]; if(ini_get('session.use_cookies')){ $cp=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$cp['path'],$cp['domain'],$cp['secure'],$cp['httponly']); } session_destroy(); jisshi_redirect('?page=login');
        }
        if ($action==='switch_context') { $ok=switch_context_value($pdo,$config,$user,true); jisshi_redirect($ok && (($_SESSION['context_mode']??'')==='superadmin_tenant') ? '?page=dashboard' : ($ok && !empty($_SESSION['platform_tenant_id']) ? '?page=platform&view=schools#school-'.(int)$_SESSION['platform_tenant_id'] : ($ok && (($_SESSION['context_mode']??'')==='tenant') ? '?page=dashboard' : '?page=platform'))); }
        require_superadmin($pdo,$config,$user);
        switch($action){
            case 'create_school':
                $name=clean_text($_POST['name']??'',190,'Nome scuola');
                $code=strtoupper(clean_text($_POST['code']??'',30,'Codice scuola'));
                if(!preg_match('/^[A-Z0-9_-]+$/',$code)) throw new \App\Exceptions\JisshiValidationException('Codice scuola non valido.');
                $type=(string)($_POST['type']??'statale');
                if(!in_array($type,['statale','paritaria','privata'],true)) throw new \App\Exceptions\JisshiValidationException('Tipologia scuola non valida.');
                $levelCodes=selected_level_codes($_POST['level_codes']??($_POST['levels']??[]),[level_from_reference(reference_lookup($pdo,$config,$code),'primaria')]);
                if(!$levelCodes)throw new \App\Exceptions\JisshiValidationException('Seleziona almeno un percorso presente nell’istituto.');
                $primaryCampusName=clean_text($_POST['primary_campus_name']??($_POST['campuses']??'Sede centrale'),190,'Nome prima sede/plesso');
                $adminName=clean_text($_POST['admin_name']??'',190,'Nome amministratore scuola');
                $adminEmail=valid_email((string)($_POST['admin_email']??''));
                if(fetch_one($pdo,'SELECT id FROM '.table($config,'tenants').' WHERE code=?',[$code])) throw new \App\Exceptions\JisshiValidationException('Esiste già una scuola con questo codice.');
                $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$adminEmail]);
                $lookup=reference_lookup($pdo,$config,$code);
                $pdo->beginTransaction();
                execute_sql($pdo,'INSERT INTO '.table($config,'tenants').' (name,code,type,status,is_demo,levels,campuses,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',[$name,$code,$type,'active',0,tenant_levels_label($levelCodes),$primaryCampusName,jisshi_now(),jisshi_now()]);
                $tenantId=(int)$pdo->lastInsertId();
                sync_tenant_levels($pdo,$config,$tenantId,$levelCodes,$lookup?'reference':'manual');
                $campusCode=campus_code_candidate($pdo,$config,$tenantId,$primaryCampusName,strtoupper(clean_text($_POST['primary_campus_code']??'SEDE',40,'Codice plesso',false)));
                execute_sql($pdo,'INSERT INTO '.table($config,'campuses').' (tenant_id,code,name,address,city,postal_code,reference_code,province,region,is_primary,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$tenantId,$campusCode,$primaryCampusName,clean_text($_POST['primary_campus_address']??'',255,'Indirizzo plesso',false)?:null,clean_text($_POST['primary_campus_city']??($lookup['municipality']??''),120,'Comune plesso',false)?:null,clean_text($_POST['primary_campus_postal_code']??'',20,'CAP plesso',false)?:null,strtoupper(clean_text($_POST['primary_campus_reference_code']??$code,80,'Codice meccanografico plesso',false))?:null,clean_text($_POST['primary_campus_province']??($lookup['province']??''),160,'Provincia plesso',false)?:null,clean_text($_POST['primary_campus_region']??($lookup['region']??''),160,'Regione plesso',false)?:null,1,'active',jisshi_now(),jisshi_now()]);
                $primaryCampusId=(int)$pdo->lastInsertId();
                record_history($pdo,$config,$tenantId,'campus',$primaryCampusId,'created_primary',(int)$user['id']);
                backfill_registry($pdo,$config);
                if(!empty($_POST['generate_preset'])){
                    $yearRow=fetch_one($pdo,'SELECT id FROM '.table($config,'academic_years').' WHERE tenant_id=? ORDER BY is_current DESC,starts_on DESC LIMIT 1',[$tenantId]);
                    $trackCode=trim((string)($_POST['study_track_code']??''))?:null;$trackName=null;$trackLevel=null;
                    foreach(study_tracks() as $track)if($track['code']===$trackCode){$trackName=$track['name'];$trackLevel=$track['level_code'];}
                    foreach($levelCodes as $levelCode){
                        apply_school_preset($pdo,$config,$tenantId,$primaryCampusId,(int)($yearRow['id']??0),$levelCode,$type,(array)($_POST['sections']??[]),$trackLevel===$levelCode?$trackCode:null,$trackLevel===$levelCode?$trackName:null,null,true,true,$code);
                    }
                }
                [$adminFirst,$adminLast]=split_name($adminName);
                $personId=ensure_person($pdo,$config,$tenantId,$existing?(int)$existing['id']:null,$adminFirst,$adminLast,'staff',$adminEmail);
                if($existing)execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,label,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
                    [(int)$existing['id'],$tenantId,0,'admin','Amministratore scuola','invited',jisshi_now(),jisshi_now()]);
                $rawInvite=create_invitation($pdo,$config,$tenantId,$adminEmail,'admin',(int)$user['id'],$existing?(int)$existing['id']:null,$personId);
                audit($pdo,$config,$tenantId,(int)$user['id'],'school_created',$code);
                $pdo->commit();
                flash_invite($rawInvite);
                flash('Scuola creata: '.$name.' · plesso principale: '.$primaryCampusName.'. Puoi aggiungere altri plessi collegati qui sotto e consegnare il link di invito all’amministratore.'); jisshi_redirect('?page=platform&view=schools#school-'.$tenantId);
            case 'check_app_update': $st=app_update_check($pdo,$config,(int)$user['id']); flash(!empty($st['available'])?'È disponibile Jisshi '.$st['available_version'].'.':'Jisshi è aggiornato. Ultimo controllo registrato.'); jisshi_redirect('?page=platform&view=system');
            case 'snooze_app_update': $st=app_update_status($pdo,$config); $st['snoozed_until']=date('Y-m-d H:i:s',time()+7*86400); setting($pdo,$config,'app_update_status',json_encode($st,JSON_UNESCAPED_UNICODE)); audit($pdo,$config,null,(int)$user['id'],'app_update_snoozed','7_days'); flash('Avviso aggiornamento rimandato di 7 giorni.'); jisshi_redirect('?page=platform');
            case 'set_reference_update_mode':
                $mode=in_array($_POST['reference_update_mode']??'',['off','notify','auto'],true)?$_POST['reference_update_mode']:'notify';
                setting($pdo,$config,'reference_update_mode',$mode);
                audit($pdo,$config,null,(int)$user['id'],'reference_update_mode',$mode);
                flash('Modalità aggiornamento riferimenti ministeriali salvata.');jisshi_redirect('?page=platform&view=references');
            case 'check_reference_updates':
                $result=reference_check_updates($pdo,$config,(int)$user['id'],false);
                flash('Controllo riferimenti completato: '.$result['available'].' aggiornamenti disponibili, '.$result['applied'].' applicati'.($result['errors']?', '.count($result['errors']).' errori':'').'.');
                jisshi_redirect('?page=platform&view=references');
            case 'update_reference':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                $meta=reference_stage_update($pdo,$config,$datasetCode,(int)$user['id']);
                if(reference_update_mode($pdo,$config)==='auto'&&($meta['phase']??'')==='ready'){
                    $applied=reference_apply_staged($pdo,$config,$datasetCode,(int)$user['id']);
                    flash('Riferimento aggiornato: '.$applied['name'].' '.$applied['version'].' · '.$applied['entries'].' voci.');
                }elseif(($meta['phase']??'')==='processing'){
                    flash('Elaborazione automatica in corso: '.$meta['processed_records'].' record normalizzati. Avanza da sola, senza ulteriori click.');
                }elseif(($meta['phase']??'')==='paused'){
                    flash('Elaborazione in pausa: usa Riprendi o Annulla.','error');
                }elseif(($meta['phase']??'')==='error'){
                    flash('Elaborazione interrotta: '.($meta['error']??'errore non specificato').' Usa Riprova o Annulla.','error');
                }else{
                    flash('Anteprima pronta: '.$meta['name'].' '.$meta['version'].' · formato '.$meta['chosen_format'].' · '.$meta['diff']['entries'].' voci, '.$meta['diff']['new'].' nuove, '.$meta['diff']['changed'].' modificate, '.$meta['diff']['removed'].' rimosse. Seleziona Applica anteprima per completare.');
                }
                jisshi_redirect('?page=platform&view=references');
            case 'pause_reference':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                reference_pause($pdo,$config,$datasetCode,(int)$user['id']);
                flash('Elaborazione in pausa.');jisshi_redirect('?page=platform&view=references');
            case 'cancel_reference':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                $cancelled=reference_cancel($pdo,$config,$datasetCode,(int)$user['id']);
                flash(!empty($cancelled['cancel_pending'])?'Annullamento richiesto: sarà completato al termine del blocco corrente.':'Elaborazione annullata. I dati installati non sono stati modificati.');
                jisshi_redirect('?page=platform&view=references');
            case 'retry_reference':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                $meta=reference_retry($pdo,$config,$datasetCode,(int)$user['id']);
                flash(($meta['phase']??'')==='ready'?'Anteprima pronta. Seleziona Applica anteprima per completare.':(($meta['phase']??'')==='error'?'Elaborazione interrotta: '.($meta['error']??'errore non specificato'):'Elaborazione automatica ripresa: avanza da sola, senza ulteriori click.'),($meta['phase']??'')==='error'?'error':'success');
                jisshi_redirect('?page=platform&view=references');
            case 'update_all_references':
                $state=reference_update_all_start($pdo,$config,(int)$user['id'],'manual');
                $payload=reference_update_all_payload($state);
                flash(($state['status']??'')==='done'?'Aggiornamento completo terminato: '.$payload['done'].'/'.$payload['total'].' dataset elaborati. Controlla riepilogo, delta ed errori.':'Aggiornamento completo automatico in corso: '.$payload['done'].'/'.$payload['total'].' dataset. Avanza da solo, senza ulteriori click.');
                jisshi_redirect('?page=platform&view=references');
            case 'pause_all_references':
                reference_update_all_pause($pdo,$config,(int)$user['id']);
                flash('Aggiornamento completo in pausa.');jisshi_redirect('?page=platform&view=references');
            case 'cancel_all_references':
                reference_update_all_cancel($pdo,$config,(int)$user['id']);
                flash('Aggiornamento completo annullato. I dataset già applicati restano disponibili con rollback.');jisshi_redirect('?page=platform&view=references');
            case 'apply_reference_update':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                $applied=reference_apply_staged($pdo,$config,$datasetCode,(int)$user['id']);
                flash('Riferimento aggiornato: '.$applied['name'].' '.$applied['version'].' · '.$applied['entries'].' voci.');jisshi_redirect('?page=platform&view=references');
            case 'rollback_reference':
                $datasetCode=strtoupper(clean_text($_POST['dataset_code']??'',80,'Dataset'));
                $previous=reference_rollback($pdo,$config,$datasetCode,(int)$user['id']);
                flash('Rollback completato: '.$datasetCode.' '.$previous['version'].'.');jisshi_redirect('?page=platform&view=references');
            case 'import_reference':
                if(empty($_FILES['reference_file']['tmp_name'])||!is_uploaded_file($_FILES['reference_file']['tmp_name'])||($_FILES['reference_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new \App\Exceptions\JisshiValidationException('File di riferimento non ricevuto.');
                if((int)($_FILES['reference_file']['size']??0)>90*1024*1024)throw new \App\Exceptions\JisshiValidationException('File di riferimento troppo grande: massimo 90 MB. Per dataset più grandi usa Aggiorna, che seleziona JSON ufficiale o fallback CSV/XML.');
                $raw=(string)file_get_contents($_FILES['reference_file']['tmp_name']);
                $checksum=hash('sha256',$raw);
                $entryType=in_array($_POST['entry_type']??'',['school','study_track','subject','competition_class','municipality','province','region'],true)?$_POST['entry_type']:'school';
                $entries=reference_entries_from_rows(reference_parse_rows($raw),['school_type'=>null]);
                $sourceCode=strtoupper(clean_text($_POST['source_code']??'',80,'Codice fonte'));
                $version=clean_text($_POST['version']??'',80,'Versione fonte');
                $pdo->beginTransaction();
                execute_sql($pdo,'INSERT INTO '.table($config,'reference_sources').' (code,name,source_url,license,version,data_date,checksum,status,imported_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),source_url=VALUES(source_url),license=VALUES(license),data_date=VALUES(data_date),checksum=VALUES(checksum),status=\'active\',imported_by=VALUES(imported_by)',
                    [$sourceCode,clean_text($_POST['source_name']??'',190,'Nome fonte'),clean_text($_POST['source_url']??'',500,'URL fonte',false)?:null,clean_text($_POST['license']??'',120,'Licenza',false)?:null,$version,optional_date($_POST['data_date']??'','Data dati'),$checksum,'active',(int)$user['id'],jisshi_now()]);
                $source=fetch_one($pdo,'SELECT id FROM '.table($config,'reference_sources').' WHERE code=? AND version=?',[$sourceCode,$version]);
                $sourceId=(int)$source['id'];$imported=0;
                foreach($entries as $entry){
                execute_sql($pdo,'INSERT INTO '.table($config,'reference_entries').' (source_id,entry_type,code,name,parent_code,level_code,school_type,municipality,municipality_code,province,region,address,postal_code,study_track,is_primary_site,entry_hash,metadata,search_name,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),parent_code=VALUES(parent_code),level_code=VALUES(level_code),municipality=VALUES(municipality),municipality_code=VALUES(municipality_code),province=VALUES(province),region=VALUES(region),address=VALUES(address),postal_code=VALUES(postal_code),study_track=VALUES(study_track),is_primary_site=VALUES(is_primary_site),entry_hash=VALUES(entry_hash),metadata=VALUES(metadata),search_name=VALUES(search_name),status=\'active\'',
                        [$sourceId,$entryType,$entry['code'],$entry['name'],$entry['parent_code'],$entry['level_code'],null,$entry['municipality'],$entry['municipality_code']??null,$entry['province'],$entry['region'],$entry['address']??null,$entry['postal_code']??null,$entry['study_track']??null,(int)($entry['is_primary_site']??0),reference_entry_hash($entry),json_encode($entry['metadata'],JSON_UNESCAPED_UNICODE),normalize_search($entry['code'].' '.$entry['name'].' '.$entry['municipality'].' '.$entry['province'].' '.$entry['region']),'active']);
                    $imported++;
                }
                if($imported===0)throw new \App\Exceptions\JisshiValidationException('Nessuna voce con codice e denominazione riconosciuta.');
                $pdo->commit();
                audit($pdo,$config,null,(int)$user['id'],'reference_imported',$sourceCode.':'.$version.':'.$imported);
                flash('Snapshot importato: '.$imported.' voci, SHA-256 '.substr($checksum,0,16).'…');
                jisshi_redirect('?page=platform&view=references');
            case 'update_school':
                $tenantId=(int)($_POST['tenant_id']??0);
                $tenant=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]);
                if(!$tenant) throw new \App\Exceptions\JisshiValidationException('Scuola non trovata.');
                $name=clean_text($_POST['name']??'',190,'Nome scuola');
                $type=(string)($_POST['type']??'statale');
                if(!in_array($type,['statale','paritaria','privata'],true)) throw new \App\Exceptions\JisshiValidationException('Tipologia scuola non valida.');
                $levelCodes=selected_level_codes($_POST['level_codes']??($_POST['levels']??[]));
                if(!$levelCodes)throw new \App\Exceptions\JisshiValidationException('Seleziona almeno un percorso presente nell’istituto.');
                $status=(string)$tenant['status'];
                $statusAction=(string)($_POST['status_action']??'');
                if($statusAction==='suspend')$status='suspended';
                elseif($statusAction==='activate')$status='active';
                elseif($statusAction==='archive')$status='archived';
                elseif($statusAction!=='') throw new \App\Exceptions\JisshiValidationException('Azione stato non valida.');
                $pdo->beginTransaction();
                execute_sql($pdo,'UPDATE '.table($config,'tenants').' SET name=?,type=?,status=?,updated_at=? WHERE id=?',[$name,$type,$status,jisshi_now(),$tenantId]);
                sync_tenant_levels($pdo,$config,$tenantId,$levelCodes,'manual');
                audit($pdo,$config,$tenantId,(int)$user['id'],'school_updated',tenant_status_label($status));
                $pdo->commit();
                flash('Scuola aggiornata: '.$name.' · '.tenant_status_label($status).'.'); jisshi_redirect('?page=platform&view=schools#school-'.$tenantId);
            case 'create_tenant_campus':
                $tenantId=(int)($_POST['tenant_id']??0);
                if(!fetch_one($pdo,'SELECT id FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]))throw new \App\Exceptions\JisshiValidationException('Scuola non trovata.');
                $campusName=clean_text($_POST['name']??'',190,'Nome plesso');
                $existingCampuses=fetch_all($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=?',[$tenantId]);
                $makePrimary=!empty($_POST['is_primary'])||!$existingCampuses;
                $campusCode=campus_code_candidate($pdo,$config,$tenantId,$campusName,strtoupper(clean_text($_POST['code']??'',40,'Codice plesso',false)));
                $pdo->beginTransaction();
                execute_sql($pdo,'INSERT INTO '.table($config,'campuses').' (tenant_id,code,name,address,city,postal_code,reference_code,is_primary,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [$tenantId,$campusCode,$campusName,clean_text($_POST['address']??'',255,'Indirizzo',false)?:null,clean_text($_POST['city']??'',120,'Comune',false)?:null,clean_text($_POST['postal_code']??'',20,'CAP',false)?:null,strtoupper(clean_text($_POST['reference_code']??'',80,'Codice meccanografico plesso',false))?:null,0,'active',jisshi_now(),jisshi_now()]);
                $campusId=(int)$pdo->lastInsertId();
                if($makePrimary)set_primary_campus($pdo,$config,$tenantId,$campusId,(int)$user['id']);
                record_history($pdo,$config,$tenantId,'campus',$campusId,$makePrimary?'created_primary':'created',(int)$user['id']);
                audit($pdo,$config,$tenantId,(int)$user['id'],'campus_created',(string)$campusId);
                $pdo->commit();
                flash($makePrimary?'Plesso principale creato e collegato.':'Plesso collegato creato.');jisshi_redirect('?page=platform&view=schools#school-'.$tenantId);
            case 'set_tenant_primary_campus':
                $tenantId=(int)($_POST['tenant_id']??0);$campusId=(int)($_POST['campus_id']??0);
                $pdo->beginTransaction();set_primary_campus($pdo,$config,$tenantId,$campusId,(int)$user['id']);$pdo->commit();
                flash('Plesso principale aggiornato.');jisshi_redirect('?page=platform&view=schools#school-'.$tenantId);
            case 'install_demo':
                $created=seed_demo($pdo,$config);
                audit($pdo,$config,null,(int)$user['id'],'demo_installed',$created?'create':'reactivated');
                flash($created?'Scuola demo installata con dati inventati.':'Scuola demo già presente e riattivata.'); jisshi_redirect('?page=platform&view=demo');
            case 'remove_demo':
                if(trim((string)($_POST['confirm']??''))!=='ELIMINA DEMO') throw new \App\Exceptions\JisshiValidationException('Scrivi ELIMINA DEMO per confermare.');
                $removed=remove_demo($pdo,$config);
                audit($pdo,$config,null,(int)$user['id'],'demo_removed',(string)$removed);
                flash($removed?'Demo rimossa. Le scuole reali non sono state toccate.':'Nessuna demo da rimuovere.'); jisshi_redirect('?page=platform&view=demo');
            case 'run_maintenance':
                $result=process_jobs($pdo,$config,50,20);
                audit($pdo,$config,null,(int)$user['id'],'maintenance_run',(string)$result['processed']);
                flash('Manutenzione completata: '.$result['processed'].' lavori elaborati.'); jisshi_redirect('?page=platform&view=system');
            case 'set_cron_mode':
                $mode=in_array($_POST['cron_mode']??'', ['none','cronjob','hosting'], true)?$_POST['cron_mode']:'none';
                setting($pdo,$config,'cron_mode',$mode);
                audit($pdo,$config,null,(int)$user['id'],'cron_mode_updated',$mode);
                flash('Modalità manutenzione aggiornata.'); jisshi_redirect('?page=platform&view=system');
            case 'set_automation':
                $policy=in_array($_POST['app_update_policy']??'',['notify','auto','off'],true)?$_POST['app_update_policy']:'notify';
                $start=preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',(string)($_POST['nightly_start']??''))?$_POST['nightly_start']:'02:00';
                $end=preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',(string)($_POST['nightly_end']??''))?$_POST['nightly_end']:'05:00';
                setting($pdo,$config,'app_update_policy',$policy);
                setting($pdo,$config,'nightly_enabled',!empty($_POST['nightly_enabled'])?'1':'0');
                setting($pdo,$config,'nightly_start',$start);setting($pdo,$config,'nightly_end',$end);
                audit($pdo,$config,null,(int)$user['id'],'automation_updated',$policy.':'.$start.'-'.$end);
                flash('Automazione notturna salvata. L’aggiornamento applicativo automatico richiede cron attivo e politica Automatico.');jisshi_redirect('?page=platform&view=system');
            case 'save_integration':{
                $code=(string)($_POST['integration']??'');$defs=integration_definitions();if(!isset($defs[$code]))throw new \App\Exceptions\JisshiValidationException('Integrazione non riconosciuta.');
                $cfg=integration_config($pdo,$config,$code);$cfg['environment']=in_array($_POST['environment']??'',['mock','sandbox','production'],true)?$_POST['environment']:'mock';
                $cfg['school_types']=array_values(array_intersect(['statale','paritaria','privata'],array_map('trim',explode(',',(string)($_POST['school_types']??'')))));
                foreach($defs[$code]['fields'] as $field=>$label){$v=trim((string)($_POST['field_'.$field]??''));if($v!=='')$cfg['fields'][$field]=$v;}
                $cfg['checklist']=[];foreach((array)($_POST['checklist']??[]) as $i)$cfg['checklist'][(int)$i]=true;
                integration_save_config($pdo,$config,$code,$cfg);audit($pdo,$config,null,(int)$user['id'],'integration_config_saved',$code.':'.$cfg['environment']);
                flash('Configurazione integrazione salvata cifrata. Stato: '.integration_status($cfg,$defs[$code]));jisshi_redirect('?page=platform&view=integrations');}
            case 'test_integration':{
                $code=(string)($_POST['integration']??'');$payload=json_decode((string)($_POST['payload']??''),true);if(!is_array($payload))throw new \App\Exceptions\JisshiValidationException('Tracciato JSON non valido.');
                $errors=integration_validate_payload($code,$payload);if($errors)throw new \App\Exceptions\JisshiValidationException('Tracciato non valido: '.implode('; ',$errors));
                integration_queue($pdo,$config,$code,null,'mock_validation',$payload);audit($pdo,$config,null,(int)$user['id'],'integration_mock_queued',$code);
                flash('Tracciato valido e lavoro mock accodato. Nessun invio esterno eseguito.');jisshi_redirect('?page=platform&view=integrations');}
            case 'set_backup_policy':{
                setting($pdo,$config,'backup_retention_days',(string)max(1,min(3650,(int)($_POST['retention_days']??30))));
                setting($pdo,$config,'backup_rpo_hours',(string)max(1,min(720,(int)($_POST['rpo_hours']??24))));
                setting($pdo,$config,'backup_rto_hours',(string)max(1,min(720,(int)($_POST['rto_hours']??8))));
                setting($pdo,$config,'backup_verify_frequency_days',(string)max(1,min(365,(int)($_POST['verify_frequency_days']??30))));
                audit($pdo,$config,null,(int)$user['id'],'backup_policy_saved','');flash('Politica backup/DR salvata.');jisshi_redirect('?page=platform&view=system');}
            case 'verify_backup':{
                if(($_FILES['backup']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new \App\Exceptions\JisshiValidationException('Carica un archivio da verificare.');
                if((int)($_FILES['backup']['size']??0)>50*1024*1024)throw new \App\Exceptions\JisshiValidationException('Archivio troppo grande: massimo 50 MB.');
                try{$raw=json_decode((string)file_get_contents($_FILES['backup']['tmp_name']),true,512,JSON_THROW_ON_ERROR);}catch(JsonException){throw new \App\Exceptions\JisshiValidationException('Archivio backup non valido.');}
                $payload=tenant_backup_decrypt($raw,(string)($_POST['passphrase']??''));
                $payload=(($payload['scope']??'')==='tenant')?validate_tenant_backup($payload):validate_platform_backup($payload);
                backup_run_record($pdo,$config,isset($payload['tenant']['id'])?(int)$payload['tenant']['id']:null,(string)($payload['scope']??'platform'),'verify',$payload,(int)$user['id'],!empty($raw['encrypted']));
                audit($pdo,$config,null,(int)$user['id'],'backup_verified',(string)($payload['scope']??'platform'));
                flash('Archivio verificato: struttura, checksum, conteggi e allegati coerenti. Nessun dato ripristinato.');jisshi_redirect('?page=platform&view=system');}
            case 'preview_platform_backup':{
                if(($_FILES['backup']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new \App\Exceptions\JisshiValidationException('Carica l’archivio unico piattaforma.');
                if((int)($_FILES['backup']['size']??0)>50*1024*1024)throw new \App\Exceptions\JisshiValidationException('Archivio troppo grande: massimo 50 MB.');
                try{$raw=json_decode((string)file_get_contents($_FILES['backup']['tmp_name']),true,512,JSON_THROW_ON_ERROR);}catch(JsonException){throw new \App\Exceptions\JisshiValidationException('Archivio backup non valido.');}
                $payload=validate_platform_backup(tenant_backup_decrypt($raw,(string)($_POST['passphrase']??'')));
                $dir=JISSHI_ROOT.'/jisshi-storage/backup-staging';if(!is_dir($dir))mkdir($dir,0770,true);@file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");
                $token=bin2hex(random_bytes(16));backup_staging_write($config,$dir.'/'.$token.'.json',$payload);
                $_SESSION['platform_backup_preview']=['token'=>$token,'manifest'=>['version'=>$payload['version']??'','created_at'=>$payload['created_at']??'','tenants'=>$payload['tenants']??[],'counts'=>$payload['counts']??[],'checksum'=>$payload['checksum']??'']];
                audit($pdo,$config,null,(int)$user['id'],'platform_backup_preview',count($payload['tenants']??[]).' tenant');flash('Anteprima archivio unico pronta: seleziona il codice meccanografico da ripristinare.');jisshi_redirect('?page=platform&view=system');}
            case 'confirm_platform_tenant_restore':{
                $preview=$_SESSION['platform_backup_preview']??null;if(!$preview)throw new \App\Exceptions\JisshiValidationException('Nessuna anteprima archivio unico attiva.');
                $code=strtoupper(trim((string)($_POST['mechanographic_code']??'')));if($code==='')throw new \App\Exceptions\JisshiValidationException('Indica il codice meccanografico del tenant da ripristinare.');
                if(trim((string)($_POST['confirm_text']??''))!=='RIPRISTINA '.$code)throw new \App\Exceptions\JisshiValidationException('Scrivi RIPRISTINA '.$code.' per confermare.');
                $file=JISSHI_ROOT.'/jisshi-storage/backup-staging/'.preg_replace('/[^a-f0-9]/','',(string)$preview['token']).'.json';
                $payload=backup_staging_read($config,$file);if(!is_array($payload))throw new \App\Exceptions\JisshiValidationException('Anteprima archivio non più disponibile.');
                $result=restore_platform_tenant_by_code($pdo,$config,$payload,$code,(int)$user['id']);@unlink($file);unset($_SESSION['platform_backup_preview']);
                flash('Tenant '.$code.' ripristinato dall’archivio unico; altri tenant preservati. Snapshot pre-ripristino: '.$result['rollback']);jisshi_redirect('?page=platform&view=schools#school-'.$result['tenant_id']);}
            case 'preview_tenant_backup':
                $tenantId=(int)($_POST['tenant_id']??0); if(!fetch_one($pdo,'SELECT id FROM '.table($config,'tenants').' WHERE id=?',[$tenantId]))throw new \App\Exceptions\JisshiValidationException('Scuola non trovata.');
                if(($_FILES['backup']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)throw new \App\Exceptions\JisshiValidationException('Carica un file backup tenant.');
                if((int)($_FILES['backup']['size']??0)>25*1024*1024)throw new \App\Exceptions\JisshiValidationException('Backup tenant troppo grande: massimo 25 MB.');
                try{$raw=json_decode((string)file_get_contents($_FILES['backup']['tmp_name']),true,512,JSON_THROW_ON_ERROR);}catch(JsonException){throw new \App\Exceptions\JisshiValidationException('Backup tenant non valido.');}
                $payload=validate_tenant_backup(tenant_backup_decrypt($raw,(string)($_POST['passphrase']??'')));
                $dir=JISSHI_ROOT.'/jisshi-storage/backup-staging';if(!is_dir($dir))mkdir($dir,0770,true);@file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");
                $token=bin2hex(random_bytes(16));backup_staging_write($config,$dir.'/'.$token.'.json',$payload);
                $_SESSION['tenant_backup_preview']=['token'=>$token,'tenant_id'=>$tenantId,'manifest'=>['version'=>$payload['version']??'','created_at'=>$payload['created_at']??'','tenant'=>$payload['tenant']??[],'counts'=>$payload['counts']??[],'checksum'=>$payload['checksum']??'']];
                audit($pdo,$config,$tenantId,(int)$user['id'],'tenant_backup_preview','');flash('Anteprima backup tenant pronta: verifica contenuto e conferma forte.');jisshi_redirect('?page=platform&view=system');
            case 'confirm_tenant_backup':
                $preview=$_SESSION['tenant_backup_preview']??null;if(!$preview)throw new \App\Exceptions\JisshiValidationException('Nessuna anteprima backup tenant attiva.');
                if(trim((string)($_POST['confirm_text']??''))!=='RIPRISTINA TENANT')throw new \App\Exceptions\JisshiValidationException('Scrivi RIPRISTINA TENANT per confermare.');
                $file=JISSHI_ROOT.'/jisshi-storage/backup-staging/'.preg_replace('/[^a-f0-9]/','',(string)$preview['token']).'.json';
                $payload=backup_staging_read($config,$file);if(!is_array($payload))throw new \App\Exceptions\JisshiValidationException('Anteprima backup non più disponibile.');
                $rollback=restore_tenant_backup($pdo,$config,$payload,(int)$preview['tenant_id'],(int)$user['id']);@unlink($file);unset($_SESSION['tenant_backup_preview']);
                flash('Backup tenant ripristinato in isolamento. Snapshot pre-ripristino: '.$rollback);jisshi_redirect('?page=platform&view=schools#school-'.(int)$preview['tenant_id']);
            case 'restore_backup':
                if(trim((string)($_POST['confirm_text']??''))!=='RIPRISTINA PIATTAFORMA') throw new \App\Exceptions\JisshiValidationException('Scrivi RIPRISTINA PIATTAFORMA per confermare.');
                if(empty($_FILES['backup']['tmp_name'])||!is_uploaded_file($_FILES['backup']['tmp_name'])||($_FILES['backup']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new \App\Exceptions\JisshiValidationException('File backup non ricevuto.');
                if((int)($_FILES['backup']['size']??0)>50*1024*1024) throw new \App\Exceptions\JisshiValidationException('Archivio troppo grande: massimo 50 MB.');
                try { $data=json_decode((string)file_get_contents($_FILES['backup']['tmp_name']),true,64,JSON_THROW_ON_ERROR); }
                catch(JsonException) { throw new \App\Exceptions\JisshiValidationException('Backup non valido.'); }
                if(!is_array($data))throw new \App\Exceptions\JisshiValidationException('Archivio non valido.');$data=validate_platform_backup(tenant_backup_decrypt($data,(string)($_POST['passphrase']??'')));
                $rollbackDir=JISSHI_ROOT.'/jisshi-storage/backup-rollback';$rollbackFile=$rollbackDir.'/platform-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.json';
                backup_staging_write($config,$rollbackFile,platform_backup_data($pdo,$config));
                restore_backup($pdo,$config,$data);backup_run_record($pdo,$config,null,'platform','restore',$data,(int)$user['id'],false);
                create_schema($pdo,$config);
                audit($pdo,$config,null,(int)$user['id'],'backup_restored','');
                flash('Backup completo ripristinato. Snapshot pre-ripristino cifrato: '.basename($rollbackFile)); jisshi_redirect('?page=platform&view=system');
            case 'platform_invite_user': {
                $tenantId=(int)($_POST['tenant_id']??0);$tenantRow=fetch_one($pdo,'SELECT * FROM '.table($config,'tenants').' WHERE id=? AND status=\'active\'',[$tenantId]);if(!$tenantRow)throw new \App\Exceptions\JisshiValidationException('Scuola non trovata o non attiva.');
                $role=(string)($_POST['role']??'teacher');if(!in_array($role,['admin','secretary','teacher','parent','student'],true))throw new \App\Exceptions\JisshiValidationException('Ruolo non valido.');
                $first=clean_text($_POST['first_name']??'',100,'Nome');$last=clean_text($_POST['last_name']??'',100,'Cognome');$email=valid_email((string)($_POST['email']??''));
                $identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$email]);
                $type=in_array($role,['admin','secretary','teacher'],true)?'staff':($role==='parent'?'guardian':'student');
                $personId=ensure_person($pdo,$config,$tenantId,$identity?(int)$identity['id']:null,$first,$last,$type,$email);
                if($identity)execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=IF(status=\'active\',status,\'invited\'),updated_at=VALUES(updated_at)',[(int)$identity['id'],$tenantId,0,$role,'invited',jisshi_now(),jisshi_now()]);
                flash_invite(create_invitation($pdo,$config,$tenantId,$email,$role,(int)$user['id'],$identity?(int)$identity['id']:null,$personId));
                audit($pdo,$config,$tenantId,(int)$user['id'],'platform_user_invited',$role);flash('Invito utente creato.');jisshi_redirect('?page=platform&view=users');}
            case 'user_identity_status': {
                if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria.');
                $identityId=(int)($_POST['identity_id']??0);$status=in_array($_POST['status']??'',['active','suspended'],true)?$_POST['status']:'active';
                if($identityId===(int)$user['id'])throw new \App\Exceptions\JisshiValidationException('Non puoi modificare lo stato del tuo account superadmin.');
                if(is_superadmin($pdo,$config,$identityId))throw new \App\Exceptions\JisshiValidationException('Lo stato di un altro superadmin non è modificabile da questa funzione.');
                execute_sql($pdo,'UPDATE '.table($config,'identities').' SET status=?,updated_at=? WHERE id=?',[$status,jisshi_now(),$identityId]);
                if($status!=='active')execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[jisshi_now(),$identityId]);
                audit($pdo,$config,null,(int)$user['id'],'user_identity_status','target='.$identityId.' status='.$status);flash('Stato account aggiornato.');jisshi_redirect('?page=platform&view=users&user_id='.$identityId);}
            case 'platform_membership_status': {
                if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria.');
                $membership=fetch_one($pdo,'SELECT * FROM '.table($config,'memberships').' WHERE id=?',[(int)($_POST['membership_id']??0)]);if(!$membership)throw new \App\Exceptions\JisshiValidationException('Membership non trovata.');
                $status=in_array($_POST['status']??'',['active','suspended','archived'],true)?$_POST['status']:'active';
                if($membership['role']==='admin'&&$status!=='active'){ $admins=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'memberships').' WHERE tenant_id=? AND role=\'admin\' AND status=\'active\'',[(int)$membership['tenant_id']])['c']??0); if($admins<=1)throw new \App\Exceptions\JisshiValidationException('Non è possibile sospendere o archiviare l’ultimo amministratore attivo.');}
                execute_sql($pdo,'UPDATE '.table($config,'memberships').' SET status=?,updated_at=? WHERE id=?',[$status,jisshi_now(),(int)$membership['id']]);
                audit($pdo,$config,(int)$membership['tenant_id'],(int)$user['id'],'platform_membership_status','membership='.(int)$membership['id'].' status='.$status);flash('Membership aggiornata.');jisshi_redirect('?page=platform&view=users&user_id='.(int)$membership['identity_id']);}
            case 'user_reset_link': case 'user_revoke_sessions': case 'user_disable_mfa': case 'user_revoke_passkey': {
                if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria.');
                $identityId=(int)($_POST['identity_id']??0);$identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE id=?',[$identityId]);if(!$identity)throw new \App\Exceptions\JisshiValidationException('Utente non trovato.');
                if($action==='user_reset_link'){if(is_superadmin($pdo,$config,$identityId)&&$identityId!==(int)$user['id'])throw new \App\Exceptions\JisshiValidationException('Reset di un altro superadmin non consentito da questa funzione.');$_SESSION['reset_link']=create_reset_link($pdo,$config,$identityId,(int)$user['id']);flash('Link di reset sicuro generato.');}
                elseif($action==='user_revoke_sessions'){execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[jisshi_now(),$identityId]);audit($pdo,$config,null,(int)$user['id'],'user_sessions_revoked','target='.$identityId);flash('Sessioni utente revocate.');}
                elseif($action==='user_disable_mfa'){require_current_password($pdo,$config,(int)$user['id']);execute_sql($pdo,'UPDATE '.table($config,'identity_mfa').' SET enabled=0,updated_at=? WHERE identity_id=?',[jisshi_now(),$identityId]);audit($pdo,$config,null,(int)$user['id'],'user_mfa_disabled_by_superadmin','target='.$identityId);flash('MFA utente disattivata.');}
                else{require_current_password($pdo,$config,(int)$user['id']);execute_sql($pdo,'UPDATE '.table($config,'webauthn_credentials').' SET revoked_at=? WHERE id=? AND identity_id=?',[jisshi_now(),(int)($_POST['credential_id']??0),$identityId]);audit($pdo,$config,null,(int)$user['id'],'user_passkey_revoked_by_superadmin','target='.$identityId);flash('Passkey utente revocata.');}
                jisshi_redirect('?page=platform&view=users&user_id='.$identityId);}
            case 'bulk_users': {
                if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria per azione multipla.');
                $ids=array_values(array_unique(array_filter(array_map('intval',(array)($_POST['identity_ids']??[])))));if(!$ids||count($ids)>500)throw new \App\Exceptions\JisshiValidationException('Seleziona da 1 a 500 utenti.');
                $bulk=(string)($_POST['bulk_action']??'');$done=0;
                foreach($ids as $identityId){if($identityId===(int)$user['id']||is_superadmin($pdo,$config,$identityId))continue;
                    if($bulk==='activate')execute_sql($pdo,'UPDATE '.table($config,'identities').' SET status=\'active\',updated_at=? WHERE id=?',[jisshi_now(),$identityId]);
                    elseif($bulk==='suspend'){execute_sql($pdo,'UPDATE '.table($config,'identities').' SET status=\'suspended\',updated_at=? WHERE id=?',[jisshi_now(),$identityId]);execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[jisshi_now(),$identityId]);}
                    elseif($bulk==='revoke_sessions')execute_sql($pdo,'UPDATE '.table($config,'identity_sessions').' SET revoked_at=? WHERE identity_id=? AND revoked_at IS NULL',[jisshi_now(),$identityId]);
                    else throw new \App\Exceptions\JisshiValidationException('Azione multipla non valida.');
                    $done++;}
                audit($pdo,$config,null,(int)$user['id'],'users_bulk',$bulk.':'.$done);flash($done.' utenti aggiornati.');jisshi_redirect('?page=platform&view=users');}
            case 'import_users_preview': {
                $_SESSION['user_import_preview_global']=['rows'=>user_import_preview_from_upload(true)];flash('Anteprima importazione utenti pronta.');jisshi_redirect('?page=platform&view=users');}
            case 'import_users_cancel': unset($_SESSION['user_import_preview_global']);flash('Anteprima importazione annullata.');jisshi_redirect('?page=platform&view=users');
            case 'import_users_commit': {
                if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria.');
                $preview=$_SESSION['user_import_preview_global']??null;if(!is_array($preview))throw new \App\Exceptions\JisshiValidationException('Anteprima importazione non disponibile.');
                $created=0;$skipped=0;$pdo->beginTransaction();
                foreach($preview['rows']??[] as $row){if(!empty($row['errors'])||!empty($row['duplicate'])){$skipped++;continue;}
                    $tenantRow=fetch_one($pdo,'SELECT id FROM '.table($config,'tenants').' WHERE code=? AND status=\'active\'',[$row['tenant_code']]);if(!$tenantRow){$skipped++;continue;}
                    $tenantId=(int)$tenantRow['id'];$campusId=0;if(!empty($row['campus_code'])){$campus=fetch_one($pdo,'SELECT id FROM '.table($config,'campuses').' WHERE tenant_id=? AND code=?',[$tenantId,$row['campus_code']]);$campusId=(int)($campus['id']??0);}
                    $identity=fetch_one($pdo,'SELECT id FROM '.table($config,'identities').' WHERE email=?',[$row['email']]);
                    $type=in_array($row['role'],['admin','secretary','teacher'],true)?'staff':($row['role']==='parent'?'guardian':'student');
                    $personId=ensure_person($pdo,$config,$tenantId,$identity?(int)$identity['id']:null,$row['first_name'],$row['last_name'],$type,$row['email']);
                    if($identity)execute_sql($pdo,'INSERT INTO '.table($config,'memberships').' (identity_id,tenant_id,campus_id,role,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=IF(status=\'active\',status,\'invited\'),updated_at=VALUES(updated_at)',[(int)$identity['id'],$tenantId,$campusId,$row['role'],'invited',jisshi_now(),jisshi_now()]);
                    create_invitation($pdo,$config,$tenantId,$row['email'],$row['role'],(int)$user['id'],$identity?(int)$identity['id']:null,$personId,null,$campusId);$created++;}
                $pdo->commit();unset($_SESSION['user_import_preview_global']);audit($pdo,$config,null,(int)$user['id'],'users_imported','created='.$created.' skipped='.$skipped);flash('Importazione utenti completata: '.$created.' inviti creati, '.$skipped.' righe saltate.');jisshi_redirect('?page=platform&view=users');}
            case 'start_impersonation': {
                if(empty($_POST['confirm']))throw new \App\Exceptions\JisshiValidationException('Conferma necessaria.');
                require_current_password($pdo,$config,(int)$user['id']);
                $reason=clean_text($_POST['reason']??'',300,'Motivo impersonificazione');if(mb_strlen($reason)<10)throw new \App\Exceptions\JisshiValidationException('Il motivo deve contenere almeno 10 caratteri.');
                $duration=max(5,min(60,(int)($_POST['duration_minutes']??15)));if(!in_array($duration,[5,15,30,60],true))$duration=15;
                $membership=fetch_one($pdo,'SELECT m.*,t.name tenant_name,t.status tenant_status,i.name target_name,i.email target_email,i.status identity_status FROM '.table($config,'memberships').' m JOIN '.table($config,'tenants').' t ON t.id=m.tenant_id JOIN '.table($config,'identities').' i ON i.id=m.identity_id WHERE m.id=?',[(int)($_POST['membership_id']??0)]);
                if(!$membership||$membership['status']!=='active'||$membership['tenant_status']!=='active'||($membership['identity_status']??'active')!=='active')throw new \App\Exceptions\JisshiValidationException('Utente, scuola o ruolo non disponibili per impersonificazione.');
                if((int)$membership['identity_id']===(int)$user['id'])throw new \App\Exceptions\JisshiValidationException('Non puoi impersonare te stesso.');
                if(is_superadmin($pdo,$config,(int)$membership['identity_id']))throw new \App\Exceptions\JisshiValidationException('Impersonificazione di altri superadmin non consentita.');
                $today=date('Y-m-d');if((!empty($membership['valid_from'])&&$membership['valid_from']>$today)||(!empty($membership['valid_to'])&&$membership['valid_to']<$today))throw new \App\Exceptions\JisshiValidationException('Membership non valida nella data corrente.');
                $_SESSION['impersonation']=['actor_id'=>(int)$user['id'],'actor_name'=>$user['name'],'target_id'=>(int)$membership['identity_id'],'target_name'=>$membership['target_name'],'tenant_id'=>(int)$membership['tenant_id'],'membership_id'=>(int)$membership['id'],'role'=>$membership['role'],'reason'=>$reason,'started_at'=>time(),'expires_at'=>time()+$duration*60];
                $_SESSION['membership_id']=(int)$membership['id'];$_SESSION['context_mode']='tenant';unset($_SESSION['superadmin_context'],$_SESSION['platform_tenant_id']);
                audit($pdo,$config,(int)$membership['tenant_id'],(int)$user['id'],'impersonation_started','target='.(int)$membership['identity_id'].' role='.$membership['role'].' duration='.$duration.' reason='.$reason);
                session_regenerate_id(true);rotate_csrf();flash('Impersonificazione avviata per '.$duration.' minuti.');jisshi_redirect('?page=dashboard');}
            case 'stop_impersonation': {
                $imp=end_impersonation($pdo,$config,'manual');flash($imp?'Impersonificazione terminata.':'Nessuna impersonificazione attiva.');jisshi_redirect('?page=platform&view=users'.($imp?'&user_id='.(int)$imp['target_id']:''));}
            default:
                throw new \App\Exceptions\JisshiValidationException('Azione piattaforma non riconosciuta.');
        }
    } catch(\App\Exceptions\JisshiValidationException $e){
        if($pdo->inTransaction())$pdo->rollBack();
        flash($e->getMessage(),'error'); jisshi_redirect(str_contains($action,'user')||str_contains($action,'impersonation')||str_contains($action,'membership')?'?page=platform&view=users':'?page=platform');
        if($pdo->inTransaction())$pdo->rollBack();
        flash($e->getMessage(),'error'); jisshi_redirect(str_contains($action,'module')?'?page=modules&module='.urlencode((string)($_POST['module']??'segreteria')):'?page=dashboard');
    } catch(Throwable $e){
        if($pdo->inTransaction())$pdo->rollBack();
        error_log('Jisshi platform action failed: '.get_class($e));
        flash('Operazione non riuscita. Riprova o controlla i dati inseriti.','error'); jisshi_redirect('?page=platform');
    }
}

function admin_page(PDO $pdo, array $config, array $user, array $context): string {
    $tenant=(int)$context['tenant_id'];
    $view=(string)($_GET['view']??'overview');
    if(!in_array($view,['overview','imports','quality','audit'],true))$view='overview';
    $body=page_header($context,'Gestione scuola','Importazioni, qualità dati, esportazioni e audit').invite_flash_html();
    $body.='<div class="grid" data-area="overview"><article class="tile"><small>Scuola</small><strong class="text-value">'.h($context['tenant_name']).'</strong><p>'.h($context['tenant_code']).'</p></article>'
        .'<article class="tile"><small>Ruolo</small><strong class="text-value">'.h(role_label($context['role'])).'</strong><p>Permessi limitati a questa scuola.</p></article>'
        .'<article class="tile"><small>Versione</small><strong>'.JISSHI_VERSION.'</strong><p>Backup completo e sistema: solo superadmin.</p></article></div>';
    if(can_manage($context))$body.=tabs_html('admin',$view,['overview'=>'Panoramica','imports'=>'Importazioni','quality'=>'Qualità dati','audit'=>'Registro attività']);
    if(!can_manage($context)) return $body;
    if($view==='overview'&&$context['role']==='admin')$body.='<section class="section"><h2>Backup</h2><p>Il backup è un unico archivio piattaforma gestito dal superadmin. In caso di necessità il superadmin può ripristinare questa sola scuola indicando il suo codice meccanografico, preservando gli altri tenant.</p></section>';
    if($view==='imports'){
        $preview=$_SESSION['import_preview']??null;
        $body.='<section class="section"><h2>Importazione CSV studenti</h2><p class="muted">Intestazioni supportate: <code>nome;cognome;classe;data_nascita;codice;email</code>. Separatore punto e virgola o virgola. Prima della conferma viene mostrata un’anteprima con errori e duplicati; nessuna scrittura avviene durante la verifica.</p>'
            .'<form method="post" enctype="multipart/form-data">'.jisshi_csrf_field().'<input type="hidden" name="action" value="import_preview"><label>File CSV<input type="file" name="csv" accept=".csv,text/csv" required></label><div class="actions"><span class="muted">Massimo 1.000 righe e 2 MB.</span><button class="btn primary">Verifica file</button></div></form></section>';
        if(is_array($preview) && (int)($preview['tenant_id']??0)===$tenant){
            $rows=$preview['rows']??[];$errors=array_filter($rows,fn($r)=>!empty($r['errors']));$dups=array_filter($rows,fn($r)=>!empty($r['duplicate']));
            $body.='<section class="section detail-card"><h2>Anteprima importazione</h2><div class="quality-grid"><div class="quality-card"><strong>'.count($rows).'</strong><span>Righe lette</span></div><div class="quality-card"><strong>'.count($errors).'</strong><span>Righe con errori</span></div><div class="quality-card"><strong>'.count($dups).'</strong><span>Duplicati</span></div><div class="quality-card"><strong>'.count($preview['missing_classes']??[]).'</strong><span>Classi mancanti</span></div></div>';
            if(!empty($preview['missing_classes']))$body.='<p><strong>Classi mancanti:</strong> '.h(implode(', ',$preview['missing_classes'])).'</p>';
            $body.='<div class="table-wrap"><table><thead><tr><th scope="col">Riga</th><th scope="col">Studente</th><th scope="col">Classe</th><th scope="col">Esito verifica</th></tr></thead><tbody>';
            foreach(array_slice($rows,0,100) as $r){
                $issues=array_merge($r['errors']??[],!empty($r['duplicate'])?['Duplicato: '.$r['duplicate']]:[]);
                $body.='<tr><td>'.(int)$r['line'].'</td><td>'.h(trim(($r['first_name']??'').' '.($r['last_name']??''))).'</td><td>'.h($r['class_name']?:'—').'</td><td>'.($issues?'<span class="badge bad">'.h(implode('; ',$issues)).'</span>':'<span class="badge">Valida</span>').'</td></tr>';
            }
            $body.='</tbody></table></div><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="import_commit">'
                .'<label class="checkbox"><input type="checkbox" name="create_classes" value="1"> Crea le classi mancanti elencate</label>'
                .'<label>Duplicati<select name="duplicate_mode"><option value="skip">Salta duplicati</option><option value="update_missing">Aggiorna solo campi mancanti</option></select></label>'
                .'<label class="checkbox full"><input type="checkbox" name="confirm" value="1" required> Confermo l’importazione delle righe valide</label></div>'
                .'<div class="actions"><button class="btn ghost" name="action" value="import_cancel">Annulla anteprima</button><button class="btn primary">Conferma importazione</button></div></form></section>';
        }
        $report=$_SESSION['import_report']??null;
        if(is_array($report))$body.='<section class="section"><h2>Ultimo report importazione</h2><p>Creati: <strong>'.(int)$report['created'].'</strong> · Aggiornati: <strong>'.(int)$report['updated'].'</strong> · Saltati: <strong>'.(int)$report['skipped'].'</strong> · Errori: <strong>'.(int)$report['errors'].'</strong></p></section>';
        return $body;
    }
    if($view==='quality'){
        $counts=registry_counts($pdo,$config,$tenant);
        $labels=['missing_levels'=>'Percorsi istituto non configurati','missing_primary_campus'=>'Plesso principale mancante','students_without_class'=>'Studenti senza classe','students_without_guardian'=>'Studenti senza tutore attivo','pending_invites'=>'Inviti in attesa','expired_invites'=>'Inviti scaduti','possible_duplicates'=>'Gruppi di possibili duplicati','empty_classes'=>'Classi vuote','classes_without_teachers'=>'Classi senza docenti assegnati'];
        $body.='<section class="section"><h2>Qualità dati</h2><div class="table-wrap"><table><thead><tr><th scope="col">Controllo</th><th scope="col">Elementi</th><th scope="col">Azione</th></tr></thead><tbody>';
        foreach($labels as $key=>$label){
            $href=$key==='missing_primary_campus'?'?page=classes&view=campuses':($key==='missing_levels'?'?page=classes&view=config':($key==='students_without_class'?'?page=people&view=students&quality=without_class':($key==='students_without_guardian'?'?page=people&view=students&quality=without_guardian':($key==='empty_classes'||$key==='classes_without_teachers'?'?page=classes':'?page=people&view=access'))));
            $body.='<tr><td>'.h($label).'</td><td><strong>'.$counts[$key].'</strong></td><td><a class="btn secondary" href="'.$href.'">Apri elenco</a></td></tr>';
        }
        $dups=fetch_all($pdo,'SELECT search_name,birth_date,COUNT(*) c FROM '.table($config,'people').' WHERE tenant_id=? AND status=\'active\' GROUP BY search_name,birth_date HAVING COUNT(*)>1 ORDER BY c DESC LIMIT 50',[$tenant]);
        $body.='</tbody></table></div><h3>Possibili duplicati</h3>';
        if(!$dups)$body.='<p class="muted">Nessun possibile duplicato rilevato con nome normalizzato e data di nascita.</p>';
        foreach($dups as $d)$body.='<div class="row"><div><strong>'.h($d['search_name']).'</strong><br><span class="muted">Data nascita: '.h($d['birth_date']?:'non indicata').'</span></div><span class="badge warn">'.(int)$d['c'].' schede</span></div>';
        return $body.'</section>';
    }
    if($view==='audit'){
        if($module==='report'&&$can)$body.='<form method="post" class="inline-form mt-4">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_api_token"><label class="checkbox"><input type="checkbox" name="confirm_sensitive" value="1" required> Confermo azione sensibile</label><label>Nome token API<input name="name" value="Reportistica"></label><button class="btn secondary">Crea token API sola lettura</button></form><p class="muted">Endpoint: <code>?route=api_modules</code> con header Authorization Bearer. Export CSV gestioni: <code>?route=export_modules</code>.</p>';
 $q=trim((string)($_GET['q']??''));
        $where='a.tenant_id=?';$params=[$tenant];
        if($q!==''){$where.=' AND (a.action LIKE ? OR a.details LIKE ?)';$like='%'.$q.'%';array_push($params,$like,$like);}
        $audit=fetch_all($pdo,'SELECT a.*,i.name identity_name FROM '.table($config,'audit').' a LEFT JOIN '.table($config,'identities').' i ON i.id=a.identity_id WHERE '.$where.' ORDER BY a.created_at DESC LIMIT 100',$params);
        $body.='<section class="section"><h2>Registro attività</h2>'.filter_toolbar('admin','Cerca azione o dettaglio tecnico',['view'=>'audit']).'<button class="btn secondary">Cerca</button><a class="btn ghost" href="?page=admin&view=audit">Azzera</a></form><div class="table-wrap"><table><thead><tr><th scope="col">Quando</th><th scope="col">Utente</th><th scope="col">Azione</th><th scope="col">Dettagli</th></tr></thead><tbody>';
        foreach($audit as $a)$body.='<tr><td>'.h($a['created_at']).'</td><td>'.h($a['identity_name']?:'Sistema').'</td><td>'.h($a['action']).'</td><td>'.h($a['details']).'</td></tr>';
        return $body.'</tbody></table></div></section>';
    }
    $body.='<section class="section"><h2>Operazioni frequenti</h2><div class="action-row"><a class="btn primary" href="?page=admin&view=imports">Importa studenti</a><a class="btn secondary" href="?page=people&view=access">Gestisci inviti</a><a class="btn secondary" href="?page=admin&view=quality">Controlla qualità dati</a></div></section>';
    $body.='<section class="section"><h2>Esportazione scuola</h2><p class="muted">Esporta solo gli studenti di questa scuola. Le celle che iniziano con caratteri di formula vengono neutralizzate.</p>'
        .'<form method="post" action="?route=export_students">'.jisshi_csrf_field().'<button class="btn secondary" type="submit">Esporta studenti CSV</button></form></section>';
    return $body;
}

function require_admin(array $context): void { if(empty($context['superadmin_context'])&&$context['role']!=='admin'){http_response_code(403);exit('Permesso negato.');} }
function require_manage(array $context): void { if(!can_manage($context)){http_response_code(403);exit('Permesso negato.');} }
function require_teacher_or_manage(array $context): void { if(empty($context['superadmin_context'])&&!can_manage($context)&&!is_teacher($context)){http_response_code(403);exit('Permesso negato.');} }

