<?php
declare(strict_types=1);
/* Modulo dominio Jisshi eseguito dal runtime Laravel. */
function module_definitions(): array { return [
 'segreteria'=>['name'=>'Segreteria e fascicoli','types'=>['iscrizione','trasferimento','fascicolo','certificato','nulla_osta'],'statuses'=>['draft','in_review','approved','published','archived'],'roles'=>['admin','secretary'],'note'=>'Workflow con evidenze, scadenze, audit e pubblicazione controllata.'],
 'esami'=>['name'=>'Scrutini, esami e certificazioni','types'=>['scrutinio','esame','certificazione','verbale','diploma'],'statuses'=>['draft','in_review','approved','published','archived'],'roles'=>['admin','secretary','teacher'],'note'=>'Verbali, esiti e certificazioni con approvazione collegiale e pubblicazione controllata.'],
 'inclusione'=>['name'=>'Inclusione PEI/PDP/GLO','types'=>['pei','pdp','glo','sostegno','osservazione'],'statuses'=>['draft','in_review','approved','archived'],'roles'=>['admin','teacher'],'note'=>'Accesso ristretto, minimizzazione e condivisione solo con soggetti autorizzati.'],
 'comunicazioni'=>['name'=>'Comunicazioni avanzate','types'=>['circolare','bacheca','questionario','avviso','presa_visione'],'statuses'=>['draft','scheduled','published','archived'],'roles'=>['admin','secretary','teacher'],'note'=>'Destinatari, presa visione, scadenze e audit.'],
 'didattica'=>['name'=>'Didattica digitale','types'=>['materiale','consegna','programmazione','curricolo','quiz'],'statuses'=>['draft','published','closed','archived'],'roles'=>['admin','teacher'],'note'=>'Materiali, consegne e programmazione collegati a classe e materia.'],
 'pcto'=>['name'=>'PCTO e orientamento','types'=>['percorso','convenzione','tutor','valutazione','orientamento'],'statuses'=>['draft','active','completed','archived'],'roles'=>['admin','secretary','teacher'],'note'=>'Ore, tutor, convenzioni, sicurezza e valutazione finale.'],
 'servizi'=>['name'=>'Servizi scolastici','types'=>['mensa','trasporto','pre_post_scuola','uscita','convitto','borsellino'],'statuses'=>['draft','active','completed','cancelled','archived'],'roles'=>['admin','secretary'],'note'=>'Prenotazioni, presenze, quote e comunicazioni alle famiglie.'],
 'pagamenti'=>['name'=>'Pagamenti e rette','types'=>['retta','quota','avviso','ricevuta','rimborso','sollecito'],'statuses'=>['draft','issued','paid','overdue','cancelled','archived'],'roles'=>['admin','secretary'],'note'=>'Pago in Rete/pagoPA predisposto; attivazione solo dopo adesione e verifiche.'],
 'protocollo'=>['name'=>'Protocollo e documenti','types'=>['protocollo','pec','firma','conservazione','albo','trasparenza','accesso_civico','whistleblowing'],'statuses'=>['draft','registered','sent','archived'],'roles'=>['admin','secretary'],'note'=>'Numerazione, classificazione, retention, firma e conservazione predisposte.'],
 'organi'=>['name'=>'Organi collegiali','types'=>['seduta','delibera','verbale','elezione','votazione','ptof'],'statuses'=>['draft','scheduled','approved','published','archived'],'roles'=>['admin','secretary','teacher'],'note'=>'Convocazioni, presenze, delibere, verbali e pubblicazione controllata.'],
 'personale'=>['name'=>'Personale','types'=>['presenza','assenza','supplenza','interpello','graduatoria','compenso','sicurezza'],'statuses'=>['draft','in_review','approved','completed','archived'],'roles'=>['admin','secretary'],'note'=>'Dati personali minimizzati, ruoli ristretti e audit.'],
 'contabilita'=>['name'=>'Contabilità e inventario','types'=>['bilancio','fattura','acquisto','inventario','magazzino','mandato'],'statuses'=>['draft','in_review','approved','paid','archived'],'roles'=>['admin','secretary'],'note'=>'SdI e conservazione predisposti; controlli contabili e separazione compiti.'],
 'libri'=>['name'=>'Libri, biblioteca e comodato','types'=>['adozione','elenco_classe','prestito','comodato','restituzione','inventario'],'statuses'=>['draft','in_review','approved','published','completed','archived'],'roles'=>['admin','secretary','teacher'],'note'=>'Adozioni, elenchi, prestiti e comodato con scadenze, responsabilità e restituzioni tracciate.'],
 'report'=>['name'=>'Report e API','types'=>['report','statistica','export','api_token','webhook'],'statuses'=>['draft','active','published','archived'],'roles'=>['admin','secretary'],'note'=>'Report aggregati, export controllati e API con token hashati e scope.'],
];}
function can_manage_module(array $context,string $module): bool { $def=module_definitions()[$module]??null;return $def&&(!empty($context['superadmin_context'])||in_array($context['role'],$def['roles'],true)); }
function module_groups(): array { return [
 'Didattica e studenti'=>['esami','inclusione','comunicazioni','didattica','pcto','libri'],
 'Servizi e famiglie'=>['servizi','pagamenti'],
 'Amministrazione'=>['segreteria','protocollo','organi','personale','contabilita','report'],
];}
function module_field_definitions(string $module): array {
 $f=[
  'segreteria'=>[['outcome','Esito','text'],['channel','Canale','select',['sportello','online','pec','telefono']],['document_ref','Riferimento fascicolo','text']],
  'esami'=>[['session','Sessione','text'],['outcome','Esito','select',['ammesso','non_ammesso','promosso','sospeso','diplomato','certificato']],['commission','Commissione/consiglio','text'],['credits','Crediti o punteggio','text']],
  'inclusione'=>[['school_year','Anno scolastico','text'],['review_date','Data revisione','date'],['measures','Misure e obiettivi concordati','textarea'],['sharing_basis','Soggetti autorizzati alla condivisione','text']],
  'comunicazioni'=>[['audience','Destinatari','text'],['channel','Canale','select',['bacheca','email','push','pec','cartaceo']],['acknowledgement_required','Presa visione richiesta','select',['no','si']]],
  'didattica'=>[['learning_objective','Obiettivo di apprendimento','textarea'],['delivery_mode','Modalità','select',['presenza','online','mista','asincrona']],['feedback_due','Scadenza feedback','date']],
  'pcto'=>[['host_organization','Soggetto ospitante','text'],['tutor','Tutor','text'],['planned_hours','Ore previste','number'],['completed_hours','Ore svolte','number'],['safety_training','Formazione sicurezza','select',['da_completare','completata','non_applicabile']]],
  'servizi'=>[['service_point','Punto servizio/linea','text'],['diet_profile','Profilo dieta codificato','text'],['capacity','Capacità massima','number'],['authorization','Autorizzazione/delega','select',['da_richiedere','richiesta','concessa','negata']]],
  'pagamenti'=>[['payer_ref','Riferimento pagatore','text'],['instalment','Rata','text'],['payment_channel','Canale','select',['pago_in_rete','pagopa','carta','bonifico','contanti']],['reconciliation_ref','Riferimento riconciliazione','text']],
  'protocollo'=>[['direction','Direzione','select',['entrata','uscita','interno']],['classification','Classificazione/titolario','text'],['counterparty','Mittente/destinatario','text'],['pec_receipt','Ricevuta PEC','select',['non_applicabile','accettazione','consegna','mancata_consegna']],['conservation_class','Classe conservazione','text']],
  'organi'=>[['body','Organo','text'],['meeting_place','Luogo/modalità','text'],['quorum','Quorum/presenze','text'],['eligible_voters','Aventi diritto','number'],['present_voters','Presenti/votanti','number'],['decision','Delibera/decisione','textarea']],
  'personale'=>[['contract_type','Tipologia rapporto','text'],['absence_code','Codice assenza/permesso','text'],['score','Punteggio graduatoria','number'],['replacement','Supplente/interpello','text'],['safety_course','Formazione sicurezza','select',['da_completare','completata','scaduta']]],
  'contabilita'=>[['budget_chapter','Capitolo/aggregato','text'],['supplier_ref','Fornitore','text'],['cig','CIG/CUP','text'],['invoice_ref','Fattura/documento','text'],['inventory_code','Codice inventario','text']],
  'libri'=>[['isbn','ISBN','text'],['publisher','Editore','text'],['adoption_year','Anno adozione','text'],['copy_code','Codice copia','text'],['condition','Stato copia','select',['nuovo','buono','usurato','danneggiato','smarrito']]],
  'report'=>[['period','Periodo','text'],['aggregation','Aggregazione','select',['scuola','plesso','classe','materia','servizio']],['format','Formato','select',['csv','json','pdf','api']]],
 ];
 return $f[$module]??[];
}
function module_item_definitions(string $module): array { return [
 'segreteria'=>['documento'=>'Documento fascicolo','verifica'=>'Verifica','scadenza'=>'Scadenza','certificato'=>'Certificato emesso'],
 'esami'=>['prova'=>'Prova','esito'=>'Esito','ammissione'=>'Ammissione','debito'=>'Debito/recupero','verbale'=>'Voce verbale','certificazione'=>'Certificazione'],
 'inclusione'=>['obiettivo'=>'Obiettivo','misura'=>'Misura/strumento','incontro'=>'Incontro GLO','verifica'=>'Verifica','firma'=>'Firma/presa visione'],
 'comunicazioni'=>['destinatario'=>'Destinatario','invio'=>'Invio','sollecito'=>'Sollecito','risposta'=>'Risposta/questionario'],
 'didattica'=>['materiale'=>'Materiale','consegna'=>'Consegna studente','feedback'=>'Feedback','quiz'=>'Quiz/verifica','programmazione'=>'Unità programmazione'],
 'pcto'=>['ore'=>'Ore svolte','formazione_sicurezza'=>'Formazione sicurezza','convenzione'=>'Convenzione','valutazione'=>'Valutazione','orientamento'=>'Attività orientamento'],
 'servizi'=>['iscrizione'=>'Iscrizione','presenza'=>'Presenza','autorizzazione'=>'Autorizzazione/delega','elenco'=>'Voce elenco','rendicontazione'=>'Rendicontazione'],
 'pagamenti'=>['rata'=>'Rata','pagamento'=>'Pagamento','ricevuta'=>'Ricevuta','sollecito'=>'Sollecito','rimborso'=>'Rimborso'],
 'protocollo'=>['documento'=>'Documento','pec'=>'Evento PEC','firma'=>'Firma','conservazione'=>'Versamento conservazione','pubblicazione'=>'Pubblicazione albo/trasparenza','accesso'=>'Accesso civico','segnalazione'=>'Segnalazione riservata','istruttoria'=>'Istruttoria riservata'],
 'organi'=>['convocazione'=>'Convocazione','presenza'=>'Presenza','delibera'=>'Delibera','votazione'=>'Votazione','verbale'=>'Voce verbale'],
 'personale'=>['presenza'=>'Presenza','assenza'=>'Assenza/permesso','supplenza'=>'Supplenza','graduatoria'=>'Posizione graduatoria','compenso'=>'Compenso','sicurezza'=>'Formazione sicurezza'],
 'contabilita'=>['impegno'=>'Impegno','fattura'=>'Fattura','mandato'=>'Mandato','acquisto'=>'Acquisto','inventario'=>'Bene inventario','riconciliazione'=>'Riconciliazione'],
 'libri'=>['copia'=>'Copia','adozione'=>'Adozione','prestito'=>'Prestito','restituzione'=>'Restituzione'],
 'report'=>['estrazione'=>'Estrazione','controllo'=>'Controllo qualità','integrazione'=>'Flusso integrazione'],
][$module]??['elemento'=>'Elemento']; }
function module_item_status_label(string $status): string { return ['planned'=>'Pianificato','active'=>'In corso','completed'=>'Completato','cancelled'=>'Annullato'][$status]??ucfirst($status); }
function module_items_summary(PDO $pdo,array $config,int $tenant,int $recordId): array { return fetch_one($pdo,'SELECT COUNT(*) total,SUM(status="completed") completed,COALESCE(SUM(CASE WHEN status="completed" THEN amount_cents ELSE 0 END),0) amount_cents,COALESCE(SUM(CASE WHEN status="completed" THEN quantity ELSE 0 END),0) quantity FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=?',[$tenant,$recordId])?:[]; }

function module_required_items(string $module,string $type): array {
 $map=[
  'segreteria'=>['documento','verifica'],
  'esami'=>['prova','esito','verbale'],
  'inclusione'=>['obiettivo','misura','incontro','firma'],
  'comunicazioni'=>['destinatario','invio'],
  'didattica'=>['materiale','consegna','feedback'],
  'pcto'=>['formazione_sicurezza','convenzione','ore','valutazione'],
  'servizi'=>['iscrizione','autorizzazione','elenco'],
  'pagamenti'=>['rata','pagamento','ricevuta'],
  'protocollo'=>['documento'],
  'organi'=>['convocazione','presenza','delibera','verbale'],
  'personale'=>['presenza'],
  'contabilita'=>['impegno','fattura','mandato','riconciliazione'],
  'libri'=>['copia'],
  'report'=>['estrazione','controllo'],
 ];
 if($module==='personale')return ['assenza'=>['assenza','supplenza'],'supplenza'=>['supplenza'],'graduatoria'=>['graduatoria'],'compenso'=>['compenso'],'sicurezza'=>['sicurezza'],'interpello'=>['supplenza']][$type]??$map[$module];
 if($module==='protocollo')return ['pec'=>['documento','pec'],'firma'=>['documento','firma'],'conservazione'=>['documento','conservazione'],'albo'=>['documento','pubblicazione'],'trasparenza'=>['documento','pubblicazione'],'accesso_civico'=>['documento','accesso'],'whistleblowing'=>['segnalazione','istruttoria']][$type]??$map[$module];
 if($module==='organi'&&in_array($type,['elezione','votazione'],true))return ['convocazione','presenza','votazione','verbale'];
 if($module==='esami'&&$type==='certificazione')return ['esito','certificazione'];
 if($module==='pagamenti'&&$type==='rimborso')return ['pagamento','rimborso','ricevuta'];
 return $map[$module]??[];
}
function module_completion(PDO $pdo,array $config,array $record): array {
 $required=module_required_items((string)$record['module'],(string)$record['record_type']);
 $rows=fetch_all($pdo,'SELECT item_type,COUNT(*) total,SUM(status="completed") completed FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? GROUP BY item_type',[(int)$record['tenant_id'],(int)$record['id']]);
 $by=[];foreach($rows as $r)$by[$r['item_type']]=$r;
 $done=0;$missing=[];$planned=[];
 foreach($required as $type){if((int)($by[$type]['completed']??0)>0)$done++;else{$missing[]=$type;if((int)($by[$type]['total']??0)>0)$planned[]=$type;}}
 return ['required'=>$required,'done'=>$done,'total'=>count($required),'percent'=>count($required)?(int)round($done*100/count($required)):100,'missing'=>$missing,'planned'=>$planned];
}
function module_completion_guard(PDO $pdo,array $config,array $record,string $status): void {
 $final=['approved','published','completed','paid','registered','sent','closed','active'];
 if(!in_array($status,$final,true)||$status===(string)$record['status'])return;
 // Active is an operational start for PCTO/services; final evidence is required at completion.
 if($status==='active'&&in_array((string)$record['module'],['pcto','servizi','report'],true))return;
 $c=module_completion($pdo,$config,$record);
 if($c['missing']){$defs=module_item_definitions((string)$record['module']);$labels=array_map(fn($t)=>$defs[$t]??$t,$c['missing']);throw new \App\Exceptions\JisshiValidationException('Checklist incompleta ('.$c['percent'].'%): completare '.implode(', ',$labels).'.');}
}
function module_apply_template(PDO $pdo,array $config,array $record,int $actorId): int {
 $defs=module_item_definitions((string)$record['module']);$created=0;
 foreach(module_required_items((string)$record['module'],(string)$record['record_type']) as $type){
  if(fetch_one($pdo,'SELECT id FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type=?',[(int)$record['tenant_id'],(int)$record['id'],$type]))continue;
  execute_sql($pdo,'INSERT INTO '.table($config,'module_items').' (tenant_id,record_id,item_type,title,status,student_id,person_id,due_date,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[(int)$record['tenant_id'],(int)$record['id'],$type,$defs[$type]??$type,'planned',$record['student_id']?:null,$record['person_id']?:null,$record['due_date']?:null,$actorId,jisshi_now(),jisshi_now()]);$created++;
 }
 if($created)module_event($pdo,$config,(int)$record['tenant_id'],(int)$record['id'],'template_applied',(string)$record['status'],(string)$record['status'],$actorId,$created.' elementi checklist creati');
 return $created;
}
function module_snapshot_recipients(PDO $pdo,array $config,array $record,int $actorId): int {
 if((string)$record['module']!=='comunicazioni')throw new \App\Exceptions\JisshiValidationException('Snapshot destinatari disponibile solo per le comunicazioni.');
 $tenant=(int)$record['tenant_id'];$students=[];
 if(!empty($record['student_id']))$students=fetch_all($pdo,'SELECT id,first_name,last_name FROM '.table($config,'students').' WHERE tenant_id=? AND id=?',[$tenant,(int)$record['student_id']]);
 elseif(!empty($record['class_id']))$students=fetch_all($pdo,'SELECT id,first_name,last_name FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? ORDER BY last_name,first_name LIMIT 1000',[$tenant,(int)$record['class_id']]);
 $created=0;
 foreach($students as $st){
  if(fetch_one($pdo,'SELECT id FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="destinatario" AND student_id=?',[$tenant,(int)$record['id'],(int)$st['id']]))continue;
  execute_sql($pdo,'INSERT INTO '.table($config,'module_items').' (tenant_id,record_id,item_type,title,status,student_id,due_date,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)',[$tenant,(int)$record['id'],'destinatario','Destinatario: '.$st['first_name'].' '.$st['last_name'],'planned',(int)$st['id'],$record['due_date']?:null,$actorId,jisshi_now(),jisshi_now()]);$created++;
 }
 if($created)module_event($pdo,$config,$tenant,(int)$record['id'],'recipients_snapshot',(string)$record['status'],(string)$record['status'],$actorId,$created.' destinatari registrati');
 return $created;
}
function module_generate_instalments(PDO $pdo,array $config,array $record,int $actorId,int $count): int {
 if((string)$record['module']!=='pagamenti'||$record['amount_cents']===null)throw new \App\Exceptions\JisshiValidationException('Piano rate disponibile solo per pagamenti con importo.');
 if($count<1||$count>24)throw new \App\Exceptions\JisshiValidationException('Numero rate tra 1 e 24.');
 if(fetch_one($pdo,'SELECT id FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="rata"',[(int)$record['tenant_id'],(int)$record['id']]))throw new \App\Exceptions\JisshiValidationException('Piano rate già presente.');
 $total=(int)$record['amount_cents'];$base=intdiv($total,$count);$rest=$total-($base*$count);$start=$record['due_date']?strtotime((string)$record['due_date']):time();
 for($i=1;$i<=$count;$i++)execute_sql($pdo,'INSERT INTO '.table($config,'module_items').' (tenant_id,record_id,item_type,title,status,student_id,person_id,due_date,amount_cents,reference_code,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',[(int)$record['tenant_id'],(int)$record['id'],'rata','Rata '.$i.' di '.$count,'planned',$record['student_id']?:null,$record['person_id']?:null,date('Y-m-d',strtotime('+'.($i-1).' months',$start)),$base+($i===$count?$rest:0),'RATA-'.$i,$actorId,jisshi_now(),jisshi_now()]);
 module_event($pdo,$config,(int)$record['tenant_id'],(int)$record['id'],'instalments_generated',(string)$record['status'],(string)$record['status'],$actorId,$count.' rate generate');
 return $count;
}
function module_status_label(string $status): string { return ['draft'=>'Bozza','in_review'=>'In revisione','approved'=>'Approvato','published'=>'Pubblicato','archived'=>'Archiviato','scheduled'=>'Programmato','closed'=>'Chiuso','active'=>'Attivo','completed'=>'Completato','cancelled'=>'Annullato','issued'=>'Emesso','paid'=>'Pagato','overdue'=>'Scaduto','registered'=>'Registrato','sent'=>'Inviato'][$status]??ucfirst(str_replace('_',' ',$status)); }
function module_allowed_transitions(array $def,string $current): array {
 $statuses=$def['statuses'];$idx=array_search($current,$statuses,true);$allowed=[$current];
 if($idx!==false&&isset($statuses[$idx+1]))$allowed[]=$statuses[$idx+1];
 if(in_array('archived',$statuses,true)&&$current!=='archived')$allowed[]='archived';
 if(in_array('cancelled',$statuses,true)&&!in_array($current,['completed','cancelled','archived'],true))$allowed[]='cancelled';
 if($current==='archived'&&in_array('draft',$statuses,true))$allowed[]='draft';
 return array_values(array_unique($allowed));
}
function module_metadata_from_post(string $module): array {
 $meta=[];foreach(module_field_definitions($module) as $field){[$key,$label,$type]=$field;$value=trim((string)($_POST['meta_'.$key]??''));if($value==='')continue;
  if($type==='select'&&!in_array($value,$field[3]??[],true))throw new \App\Exceptions\JisshiValidationException('Valore non valido per '.$label.'.');
  if($type==='date')$value=valid_date($value,$label);
  if($type==='number'&&!is_numeric(str_replace(',','.',$value)))throw new \App\Exceptions\JisshiValidationException('Valore numerico non valido per '.$label.'.');
  $meta[$key]=mb_substr($value,0,$type==='textarea'?3000:255);}
 return $meta;
}
function module_validate_link(PDO $pdo,array $config,int $tenant,string $tableName,mixed $value,string $label): ?int {
 $id=(int)$value;if($id<=0)return null;
 if(!fetch_one($pdo,'SELECT id FROM '.table($config,$tableName).' WHERE id=? AND tenant_id=?',[$id,$tenant]))throw new \App\Exceptions\JisshiValidationException($label.' non appartenente alla scuola attiva.');
 return $id;
}
function module_event(PDO $pdo,array $config,int $tenant,int $recordId,string $type,?string $from,?string $to,int $actorId,string $note=''): void {
 execute_sql($pdo,'INSERT INTO '.table($config,'module_events').' (tenant_id,record_id,event_type,status_from,status_to,actor_id,note,created_at) VALUES (?,?,?,?,?,?,?,?)',[$tenant,$recordId,$type,$from,$to,$actorId,mb_substr(trim($note),0,2000)?:null,jisshi_now()]);
}
function module_create_guard(string $module,string $type,array $meta,?int $cents,?string $starts,?string $ends,?string $due): void {
 if($module==='pcto'&&isset($meta['planned_hours'],$meta['completed_hours'])&&(float)str_replace(',','.',$meta['completed_hours'])>(float)str_replace(',','.',$meta['planned_hours']))throw new \App\Exceptions\JisshiValidationException('Le ore svolte PCTO non possono superare le ore previste.');
 if($module==='pagamenti'&&in_array($type,['retta','quota','avviso'],true)&&($cents===null||$cents<=0))throw new \App\Exceptions\JisshiValidationException('Importo obbligatorio per rette, quote e avvisi di pagamento.');
 if($module==='protocollo'&&$type==='protocollo'&&(empty($meta['direction'])||empty($meta['classification'])))throw new \App\Exceptions\JisshiValidationException('Direzione e classificazione obbligatorie per la registrazione di protocollo.');
 if($module==='inclusione'&&in_array($type,['pei','pdp','glo'],true)&&empty($meta['review_date']))throw new \App\Exceptions\JisshiValidationException('Data di revisione obbligatoria per PEI, PDP e GLO.');
 if($module==='didattica'&&$type==='consegna'&&!$due)throw new \App\Exceptions\JisshiValidationException('Scadenza obbligatoria per le consegne didattiche.');
 if($module==='comunicazioni'&&empty($meta['audience']))throw new \App\Exceptions\JisshiValidationException('Destinatari obbligatori per le comunicazioni.');
 if($module==='contabilita'&&!empty($meta['cig'])&&!preg_match('/^[A-Za-z0-9]{10}$|^\d{15}$/',trim((string)$meta['cig'])))throw new \App\Exceptions\JisshiValidationException('CIG/CUP non valido: usare CIG di 10 caratteri o CUP di 15 cifre.');
}
function module_transition_guard(PDO $pdo,array $config,int $tenant,array $record,string $status,int $actorId): array {
 module_completion_guard($pdo,$config,$record,$status);
 $module=(string)$record['module'];$type=(string)$record['record_type'];$meta=json_decode((string)($record['metadata']??''),true);if(!is_array($meta))$meta=[];
 if(in_array($module,['contabilita','organi','esami'],true)&&$status==='approved'&&(int)($record['created_by']??0)===$actorId)throw new \App\Exceptions\JisshiValidationException('Separazione dei compiti: chi ha creato il record non può approvarlo.');

 if($module==='organi'&&in_array($status,['approved','published'],true)&&isset($meta['eligible_voters'],$meta['present_voters'])){
  $eligible=(int)$meta['eligible_voters'];$present=(int)$meta['present_voters'];
  if($eligible<=0||$present<0||$present>$eligible)throw new \App\Exceptions\JisshiValidationException('Aventi diritto e presenti/votanti non coerenti.');
  if($present*2<=$eligible)throw new \App\Exceptions\JisshiValidationException('Quorum non raggiunto: presenti/votanti non superiori alla metà degli aventi diritto.');
 }
 if($module==='contabilita'&&$status==='paid'){
  $sum=(int)(fetch_one($pdo,'SELECT COALESCE(SUM(amount_cents),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="mandato" AND status="completed"',[$tenant,(int)$record['id']])['s']??0);
  $cap=(int)(fetch_one($pdo,'SELECT COALESCE(SUM(amount_cents),0) s FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type IN ("impegno","fattura") AND status="completed"',[$tenant,(int)$record['id']])['s']??0);
  if($cap>0&&$sum>$cap)throw new \App\Exceptions\JisshiValidationException('Mandati completati superiori a impegni/fatture completati.');
 }
 if($module==='servizi'&&$status==='completed'&&!empty($meta['capacity'])){
  $enrolled=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="iscrizione" AND status="completed"',[$tenant,(int)$record['id']])['c']??0);
  if($enrolled>(int)$meta['capacity'])throw new \App\Exceptions\JisshiValidationException('Iscrizioni completate superiori alla capacità massima.');
 }
 if($module==='didattica'&&$status==='closed'){
  $sub=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="consegna" AND status="completed"',[$tenant,(int)$record['id']])['c']??0);
  $fb=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'module_items').' WHERE tenant_id=? AND record_id=? AND item_type="feedback" AND status="completed"',[$tenant,(int)$record['id']])['c']??0);
  if($fb<$sub)throw new \App\Exceptions\JisshiValidationException('Feedback completati inferiori alle consegne completate.');
 }
 if($module==='pcto'&&$status==='active'&&($meta['safety_training']??'')==='da_completare')throw new \App\Exceptions\JisshiValidationException('Formazione sicurezza PCTO da completare prima dell’attivazione.');
 if($module==='pcto'&&$status==='completed'&&isset($meta['planned_hours'],$meta['completed_hours'])&&(float)str_replace(',','.',$meta['completed_hours'])<(float)str_replace(',','.',$meta['planned_hours']))throw new \App\Exceptions\JisshiValidationException('Percorso PCTO non completabile: ore svolte inferiori alle ore previste.');
 if($module==='servizi'&&$type==='uscita'&&$status==='active'&&($meta['authorization']??'')!=='concessa')throw new \App\Exceptions\JisshiValidationException('Autorizzazione/delega concessa obbligatoria prima di attivare un’uscita.');
 if($module==='organi'&&$status==='approved'&&(empty($meta['quorum'])||empty($meta['decision'])))throw new \App\Exceptions\JisshiValidationException('Quorum/presenze e delibera obbligatori per l’approvazione collegiale.');
 if($module==='esami'&&$status==='published'&&empty($meta['outcome'])&&$type!=='verbale')throw new \App\Exceptions\JisshiValidationException('Esito obbligatorio prima della pubblicazione di scrutini, esami e certificazioni.');
 if($module==='inclusione'&&$status==='approved'&&empty($meta['sharing_basis']))throw new \App\Exceptions\JisshiValidationException('Soggetti autorizzati alla condivisione obbligatori prima dell’approvazione inclusione.');
 if($module==='comunicazioni'&&$status==='scheduled'&&empty($record['starts_at']))throw new \App\Exceptions\JisshiValidationException('Data di inizio obbligatoria per programmare una comunicazione.');
 if($module==='contabilita'&&$status==='paid'&&empty($meta['invoice_ref']))throw new \App\Exceptions\JisshiValidationException('Riferimento fattura/documento obbligatorio prima del pagamento contabile.');
 if($module==='pagamenti'&&$status==='paid'&&empty($meta['reconciliation_ref'])&&empty($meta['payment_channel']))throw new \App\Exceptions\JisshiValidationException('Canale o riferimento di riconciliazione obbligatorio per registrare il pagamento.');
 if($module==='protocollo'&&$status==='registered'&&empty($record['reference_code'])){
   $year=date('Y');$dir=strtoupper(substr((string)($meta['direction']??'interno'),0,1));
   $count=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'module_records').' WHERE tenant_id=? AND module="protocollo" AND reference_code LIKE ?',[$tenant,'PROT-'.$year.'-'.$dir.'-%'])['c']??0);
   $record['reference_code']='PROT-'.$year.'-'.$dir.'-'.str_pad((string)($count+1),6,'0',STR_PAD_LEFT);
 }
 if($module==='pagamenti'&&$status==='paid'&&empty($meta['receipt_number'])){
   $year=date('Y');$count=0;
   foreach(fetch_all($pdo,'SELECT metadata FROM '.table($config,'module_records').' WHERE tenant_id=? AND module="pagamenti" AND status IN ("paid","archived")',[$tenant]) as $row){$m=json_decode((string)$row['metadata'],true);if(is_array($m)&&str_starts_with((string)($m['receipt_number']??''),'RIC-'.$year.'-'))$count++;}
   $meta['receipt_number']='RIC-'.$year.'-'.str_pad((string)($count+1),6,'0',STR_PAD_LEFT);$record['metadata']=json_encode($meta,JSON_UNESCAPED_UNICODE);
 }
 return $record;
}
function module_can_view(PDO $pdo,array $config,array $user,array $context,array $record): bool {
 if((int)$record['tenant_id']!==(int)$context['tenant_id'])return false;
 if(can_manage_module($context,(string)$record['module']))return true;
 $participant=fetch_one($pdo,'SELECT id FROM '.table($config,'module_participants').' WHERE tenant_id=? AND record_id=? AND identity_id=? AND can_view=1',[(int)$context['tenant_id'],(int)$record['id'],(int)$user['id']]);
 if($participant)return true;
 if($record['visibility']!=='published')return false;
 if(!in_array($record['status'],['published','active','approved','completed','issued','paid','registered','sent'],true))return false;
 if(empty($record['student_id'])&&empty($record['class_id']))return in_array($context['role'],['parent','student','teacher','secretary','admin'],true);
 $visible=visible_student_ids($pdo,$config,$user,$context);
 if(!empty($record['student_id']))return $visible===null||in_array((int)$record['student_id'],$visible,true);
 if(!empty($record['class_id'])){
   if($context['role']==='teacher')return (bool)fetch_one($pdo,'SELECT id FROM '.table($config,'assignments').' WHERE tenant_id=? AND class_id=? AND identity_id=? AND status=\'active\'',[(int)$context['tenant_id'],(int)$record['class_id'],(int)$user['id']]);
   if($visible===null)return true;
   if(!$visible)return false;
   $marks=implode(',',array_fill(0,count($visible),'?'));
   return (bool)fetch_one($pdo,'SELECT id FROM '.table($config,'students').' WHERE tenant_id=? AND class_id=? AND id IN ('.$marks.')',array_merge([(int)$context['tenant_id'],(int)$record['class_id']],$visible));
 }
 return false;
}
function module_record_for_user(PDO $pdo,array $config,array $user,array $context,int $recordId): ?array {
 $record=fetch_one($pdo,'SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND id=?',[(int)$context['tenant_id'],$recordId]);
 return $record&&module_can_view($pdo,$config,$user,$context,$record)?$record:null;
}
function module_attachment_dir(): string { $dir=JISSHI_ROOT.'/jisshi-storage/module-attachments';if(!is_dir($dir))mkdir($dir,0770,true);@file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");@file_put_contents($dir.'/index.html','');return $dir; }
function module_select_options(PDO $pdo,array $config,string $tableName,int $tenant,string $labelSql,string $empty): string {
 $rows=fetch_all($pdo,'SELECT id,'.$labelSql.' label FROM '.table($config,$tableName).' WHERE tenant_id=? ORDER BY label LIMIT 500',[$tenant]);
 $html='<option value="">'.h($empty).'</option>';foreach($rows as $r)$html.='<option value="'.(int)$r['id'].'">'.h($r['label']).'</option>';return $html;
}
function modules_page(PDO $pdo,array $config,array $user,array $context): string {
 $defs=module_definitions();$module=(string)($_GET['module']??'segreteria');if(!isset($defs[$module]))$module='segreteria';$def=$defs[$module];$tenant=(int)$context['tenant_id'];$can=can_manage_module($context,$module);
 $groupTabs='';foreach(module_groups() as $group=>$keys){$groupTabs.='<div class="module-group"><strong>'.h($group).'</strong><nav class="tabs" aria-label="'.h($group).'">';foreach($keys as $k)$groupTabs.='<a href="?page=modules&module='.h($k).'"'.($k===$module?' class="active" aria-current="page"':'').'>'.h($defs[$k]['name']).'</a>';$groupTabs.='</nav></div>';}
 $body=page_header($context,'Gestioni scolastiche','Area: '.$def['name'].' · '.$context['tenant_name']).$groupTabs;
 $recordId=(int)($_GET['record_id']??0);
 if($recordId>0){
  $r=module_record_for_user($pdo,$config,$user,$context,$recordId);
  if(!$r)return $body.'<section class="section"><h2>Record non disponibile</h2><p>Il record non esiste o non è visibile con il ruolo attivo.</p><a class="btn secondary" href="?page=modules&module='.h($module).'">Torna all’elenco</a></section>';
  $module=(string)$r['module'];$def=$defs[$module];$can=can_manage_module($context,$module);$meta=json_decode((string)($r['metadata']??''),true);if(!is_array($meta))$meta=[];
  $links=[];foreach([['students','student_id',"CONCAT(first_name,' ',last_name)"],['classes','class_id','name'],['campuses','campus_id','name'],['subjects','subject_id','name'],['people','person_id',"CONCAT(first_name,' ',last_name)"]] as [$tn,$col,$expr])if(!empty($r[$col])){$row=fetch_one($pdo,'SELECT '.$expr.' label FROM '.table($config,$tn).' WHERE tenant_id=? AND id=?',[$tenant,(int)$r[$col]]);if($row)$links[]=$row['label'];}
  $body.='<section class="section print-area"><p><a href="?page=modules&module='.h($module).'">← '.h($def['name']).'</a></p><h2>'.h($r['title']).'</h2><p><span class="pill">'.h(module_status_label((string)$r['status'])).'</span> '.h(ucfirst(str_replace('_',' ',(string)$r['record_type']))).($links?' · '.h(implode(' · ',$links)):'').'</p>';
  if(!empty($r['details']))$body.='<p>'.nl2br(h($r['details'])).'</p>';
  $body.='<dl class="detail-grid"><div><dt>Periodo</dt><dd>'.h(trim((string)($r['starts_at']??'').' '.(string)($r['ends_at']??''))?:'—').'</dd></div><div><dt>Scadenza</dt><dd>'.h($r['due_date']??'—').'</dd></div><div><dt>Importo</dt><dd>'.($r['amount_cents']!==null?number_format(((int)$r['amount_cents'])/100,2,',','.') . ' €':'—').'</dd></div><div><dt>Quantità</dt><dd>'.h(trim((string)($r['quantity']??'').' '.(string)($r['unit']??''))?:'—').'</dd></div><div><dt>Riferimento</dt><dd>'.h($r['reference_code']??'—').'</dd></div><div><dt>Conservazione fino a</dt><dd>'.h($r['retention_until']??'—').'</dd></div></dl>';
  if($meta){$body.='<h3>Dati strutturati</h3><dl class="detail-grid">';foreach(module_field_definitions($module) as $field)if(isset($meta[$field[0]]))$body.='<div><dt>'.h($field[1]).'</dt><dd>'.nl2br(h($meta[$field[0]])).'</dd></div>';$body.='</dl>';}
  $completion=module_completion($pdo,$config,$r);$itemLabels=module_item_definitions($module);
  $body.='<section class="completion-panel" aria-label="Completezza checklist"><h3>Checklist operativa: '.$completion['percent'].'%</h3><div class="progress-track" role="progressbar" aria-label="Completezza checklist" aria-valuemin="0" aria-valuemax="100" aria-valuenow="'.$completion['percent'].'"><span style="width:'.$completion['percent'].'%"></span></div><p class="muted">'.$completion['done'].' elementi obbligatori completati su '.$completion['total'].($completion['missing']?' · Mancano: '.h(implode(', ',array_map(fn($t)=>$itemLabels[$t]??$t,$completion['missing']))):' · Checklist completa').'</p></section>';
  $body.='<div class="actions"><button class="btn secondary" type="button" data-print>Stampa / salva PDF</button> <a class="btn secondary" href="?route=export_module_record&record_id='.(int)$r['id'].'">Export CSV elementi</a></div>';
  if($can)$body.='<div class="actions"><form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="apply_module_template"><input type="hidden" name="record_id" value="'.(int)$r['id'].'"><button class="btn secondary">Applica modello checklist</button></form>'.($module==='comunicazioni'&&!empty($r['class_id'])?'<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="snapshot_module_recipients"><input type="hidden" name="record_id" value="'.(int)$r['id'].'"><button class="btn secondary">Registra destinatari classe</button></form>':'').($module==='pagamenti'&&$r['amount_cents']!==null?'<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="generate_module_instalments"><input type="hidden" name="record_id" value="'.(int)$r['id'].'"><label>Rate<input type="number" name="instalments" min="1" max="24" value="3"></label><button class="btn secondary">Genera piano rate</button></form>':'').'</div>';
  if($can){$opts='';foreach(module_allowed_transitions($def,(string)$r['status']) as $st)$opts.='<option value="'.h($st).'"'.($r['status']===$st?' selected':'').'>'.h(module_status_label($st)).'</option>';
   $body.='<form method="post" class="inline-form mt-4">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_module_status"><input type="hidden" name="module" value="'.h($module).'"><input type="hidden" name="record_id" value="'.(int)$r['id'].'"><label>Nuovo stato<select name="status">'.$opts.'</select></label><label>Nota workflow<input name="note" maxlength="500"></label><button class="btn primary">Aggiorna stato</button></form>';}
  $items=fetch_all($pdo,'SELECT i.*,s.first_name,s.last_name,p.first_name person_first,p.last_name person_last FROM '.table($config,'module_items').' i LEFT JOIN '.table($config,'students').' s ON s.id=i.student_id AND s.tenant_id=i.tenant_id LEFT JOIN '.table($config,'people').' p ON p.id=i.person_id AND p.tenant_id=i.tenant_id WHERE i.tenant_id=? AND i.record_id=? ORDER BY CASE WHEN i.item_type="graduatoria" THEN i.quantity END DESC,COALESCE(i.due_date,"9999-12-31"),i.id',[$tenant,$recordId]);
  $summary=module_items_summary($pdo,$config,$tenant,$recordId);$itemDefs=module_item_definitions($module);
  $body.='<h3 class="mt-4">Elementi verticali</h3><p class="muted">'.(int)($summary['completed']??0).' completati su '.(int)($summary['total']??0).' · importo completato '.number_format(((int)($summary['amount_cents']??0))/100,2,',','.').' € · quantità completata '.h(rtrim(rtrim(number_format((float)($summary['quantity']??0),2,',','.'),'0'),',')).'</p><div class="table-wrap"><table><thead><tr><th scope="col">Tipo</th><th scope="col">Elemento</th><th scope="col">Soggetto</th><th scope="col">Stato</th><th scope="col">Scadenza</th><th scope="col">Importo/quantità</th><th scope="col">Azione</th></tr></thead><tbody>';
  foreach($items as $it){$subject=trim((string)($it['first_name']??'').' '.(string)($it['last_name']??''))?:trim((string)($it['person_first']??'').' '.(string)($it['person_last']??''));
   $body.='<tr><td>'.h($itemDefs[$it['item_type']]??$it['item_type']).'</td><td><strong>'.h($it['title']).'</strong>'.($it['details']?'<div class="meta">'.h(mb_substr((string)$it['details'],0,180)).'</div>':'').($it['reference_code']?'<div class="meta">Rif. '.h($it['reference_code']).'</div>':'').'</td><td>'.h($subject?:'—').'</td><td><span class="pill">'.h(module_item_status_label((string)$it['status'])).'</span></td><td>'.h($it['due_date']??'—').'</td><td>'.($it['amount_cents']!==null?number_format(((int)$it['amount_cents'])/100,2,',','.').' €':h(trim((string)($it['quantity']??'').' '.(string)($it['unit']??''))?:'—')).'</td><td>'.($can&&$it['status']!=='completed'&&$it['status']!=='cancelled'?'<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="update_module_item_status"><input type="hidden" name="record_id" value="'.$recordId.'"><input type="hidden" name="item_id" value="'.(int)$it['id'].'"><input type="hidden" name="item_status" value="completed"><button class="btn secondary">Completa</button></form>':'—').'</td></tr>';}
  if(!$items)$body.='<tr><td colspan="7">Nessun elemento verticale registrato.</td></tr>';
  $body.='</tbody></table></div>';
  if($can){$typeOpts='';foreach($itemDefs as $k=>$label)$typeOpts.='<option value="'.h($k).'">'.h($label).'</option>';
   $body.='<details class="mt-3"><summary><strong>Aggiungi elemento verticale</strong></summary><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="add_module_item"><input type="hidden" name="record_id" value="'.$recordId.'"><label>Tipo elemento<select name="item_type">'.$typeOpts.'</select></label><label>Titolo<input name="item_title" required maxlength="220"></label><label>Stato<select name="item_status"><option value="planned">Pianificato</option><option value="active">In corso</option><option value="completed">Completato</option></select></label><label>Studente<select name="item_student_id">'.module_select_options($pdo,$config,'students',$tenant,"CONCAT(last_name,' ',first_name)",'Nessuno').'</select></label><label>Persona<select name="item_person_id">'.module_select_options($pdo,$config,'people',$tenant,"CONCAT(last_name,' ',first_name)",'Nessuna').'</select></label><label>Inizio<input type="datetime-local" name="item_starts_at"></label><label>Fine<input type="datetime-local" name="item_ends_at"></label><label>Scadenza<input type="date" name="item_due_date"></label><label>Importo euro<input type="number" step="0.01" min="0" name="item_amount"></label><label>Quantità<input type="number" step="0.01" min="0" name="item_quantity"></label><label>Unità<input name="item_unit" maxlength="40" placeholder="ore, voti, presenze"></label><label>Riferimento<input name="item_reference" maxlength="120"></label><label>Dettagli<textarea name="item_details" rows="3"></textarea></label></div><div class="actions"><span class="muted">Solo dati necessari; elementi riservati restano visibili secondo record e ruolo.</span><button class="btn primary">Aggiungi elemento</button></div></form></details>';}
  $participants=fetch_all($pdo,'SELECT p.*,i.name identity_name,s.first_name,s.last_name FROM '.table($config,'module_participants').' p LEFT JOIN '.table($config,'identities').' i ON i.id=p.identity_id LEFT JOIN '.table($config,'students').' s ON s.id=p.student_id AND s.tenant_id=p.tenant_id WHERE p.tenant_id=? AND p.record_id=? ORDER BY p.id',[$tenant,$recordId]);
  $body.='<h3 class="mt-4">Partecipanti, presa visione e firme</h3><div class="table-wrap"><table><thead><tr><th>Soggetto</th><th>Ruolo</th><th>Presa visione</th><th>Firma</th><th>Azione</th></tr></thead><tbody>';
  foreach($participants as $pt){$name=$pt['identity_name']?:trim((string)$pt['first_name'].' '.(string)$pt['last_name']);$mine=(int)($pt['identity_id']??0)===(int)$user['id'];
   $body.='<tr><td>'.h($name?:'—').'</td><td>'.h($pt['participant_role']).'</td><td>'.h($pt['acknowledged_at']??'—').'</td><td>'.h(trim((string)($pt['signed_at']??'').' '.(string)($pt['signature_method']??''))?:'—').'</td><td>'.($mine?'<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="acknowledge_module"><input type="hidden" name="record_id" value="'.$recordId.'"><button class="btn secondary">Presa visione</button></form> <form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="sign_module"><input type="hidden" name="record_id" value="'.$recordId.'"><button class="btn secondary">Firma elettronica semplice</button></form>':'').'</td></tr>';}
  if(!$participants)$body.='<tr><td colspan="5">Nessun partecipante collegato.</td></tr>';
  $body.='</tbody></table></div>';
  if($can){$identities=fetch_all($pdo,'SELECT DISTINCT i.id,i.name,i.email FROM '.table($config,'identities').' i JOIN '.table($config,'memberships').' m ON m.identity_id=i.id AND m.tenant_id=? AND m.status=\'active\' ORDER BY i.name LIMIT 500',[$tenant]);$opts='<option value="">Seleziona utente</option>';foreach($identities as $i)$opts.='<option value="'.(int)$i['id'].'">'.h($i['name'].' · '.$i['email']).'</option>';
   $body.='<form method="post" class="inline-form mt-3">'.jisshi_csrf_field().'<input type="hidden" name="action" value="add_module_participant"><input type="hidden" name="record_id" value="'.$recordId.'"><label>Utente<select name="identity_id" required>'.$opts.'</select></label><label>Ruolo nel procedimento<input name="participant_role" value="partecipante" maxlength="60" required></label><button class="btn secondary">Aggiungi partecipante</button></form>';}
  $attachments=fetch_all($pdo,'SELECT * FROM '.table($config,'module_attachments').' WHERE tenant_id=? AND record_id=? ORDER BY created_at DESC',[$tenant,$recordId]);
  $body.='<h3 class="mt-4">Documenti ed evidenze</h3><ul class="clean-list">';
  foreach($attachments as $a)$body.='<li><a href="?route=module_attachment&id='.(int)$a['id'].'">'.h($a['original_name']).'</a> <span class="muted">'.h($a['classification']).' · versione '.(int)($a['version_no']??1).' · '.number_format(((int)$a['size_bytes'])/1024,1,',','.').' KB · SHA-256 '.h(substr((string)$a['sha256'],0,12)).'…</span></li>';
  if(!$attachments)$body.='<li class="muted">Nessun documento allegato.</li>';
  $body.='</ul>';
  if($can)$body.='<form method="post" enctype="multipart/form-data" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="upload_module_attachment"><input type="hidden" name="record_id" value="'.$recordId.'"><label>Documento<input type="file" name="attachment" required accept=".pdf,.png,.jpg,.jpeg,.txt,.csv,.docx,.xlsx,.odt,.ods"></label><label>Classificazione<select name="classification"><option value="internal">Interno</option><option value="restricted">Riservato</option><option value="published">Pubblicabile</option></select></label><label>Conservazione fino a<input type="date" name="retention_until"></label><button class="btn secondary">Carica documento</button></form><p class="muted">Massimo 10 MB. I file sono conservati fuori dall’area pubblica e scaricabili solo dopo controllo permessi.</p>';
  $events=fetch_all($pdo,'SELECT e.*,i.name actor_name FROM '.table($config,'module_events').' e LEFT JOIN '.table($config,'identities').' i ON i.id=e.actor_id WHERE e.tenant_id=? AND e.record_id=? ORDER BY e.created_at DESC,e.id DESC LIMIT 100',[$tenant,$recordId]);
  $body.='<h3 class="mt-4">Storico workflow</h3><ol class="timeline">';
  foreach($events as $e)$body.='<li><strong>'.h($e['event_type']).'</strong> <span class="muted">'.h($e['created_at']).' · '.h($e['actor_name']??'Sistema').'</span>'.($e['status_from']||$e['status_to']?'<br>'.h(module_status_label((string)$e['status_from'])).' → '.h(module_status_label((string)$e['status_to'])):'').($e['note']?'<br>'.h($e['note']):'').'</li>';
  if(!$events)$body.='<li class="muted">Nessun evento registrato.</li>';
  return $body.'</ol></section>';
 }
 $body.='<section class="section"><h2>'.h($def['name']).'</h2><p class="muted">'.h($def['note']).' Record isolati per tenant, collegabili a studente/classe/plesso/materia, con workflow, partecipanti, documenti, storico ed export controllato.</p>';
 if($can){$types='';foreach($def['types'] as $t)$types.='<option value="'.h($t).'">'.h(ucfirst(str_replace('_',' ',$t))).'</option>';
  $body.='<details><summary><strong>Nuovo record</strong></summary><form method="post"><div class="form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_module_record"><input type="hidden" name="module" value="'.h($module).'"><label>Tipo<select name="record_type">'.$types.'</select></label><label>Titolo<input name="title" required maxlength="220"></label><label>Visibilità<select name="visibility"><option value="staff">Personale autorizzato</option><option value="published">Pubblicato a destinatari</option><option value="restricted"'.($module==='inclusione'?' selected':'').'>Riservato</option></select></label><label>Studente<select name="student_id">'.module_select_options($pdo,$config,'students',$tenant,"CONCAT(last_name,' ',first_name)",'Nessuno').'</select></label><label>Classe<select name="class_id">'.module_select_options($pdo,$config,'classes',$tenant,'name','Nessuna').'</select></label><label>Plesso<select name="campus_id">'.module_select_options($pdo,$config,'campuses',$tenant,'name','Nessuno').'</select></label><label>Materia<select name="subject_id">'.module_select_options($pdo,$config,'subjects',$tenant,'name','Nessuna').'</select></label><label>Persona<select name="person_id">'.module_select_options($pdo,$config,'people',$tenant,"CONCAT(last_name,' ',first_name)",'Nessuna').'</select></label><label>Inizio<input type="datetime-local" name="starts_at"></label><label>Fine<input type="datetime-local" name="ends_at"></label><label>Scadenza<input type="date" name="due_date"></label><label>Importo euro<input type="number" step="0.01" min="0" name="amount"></label><label>Quantità<input type="number" step="0.01" min="0" name="quantity"></label><label>Unità<input name="unit" maxlength="40" placeholder="ore, copie, pasti"></label><label>Riferimento<input name="reference_code" maxlength="120"></label><label>Conservazione fino a<input type="date" name="retention_until"></label>';
  foreach(module_field_definitions($module) as $field){[$key,$label,$type]=$field;if($type==='select'){$opts='';foreach($field[3] as $o)$opts.='<option value="'.h($o).'">'.h(ucfirst(str_replace('_',' ',$o))).'</option>';$body.='<label>'.h($label).'<select name="meta_'.h($key).'"><option value="">—</option>'.$opts.'</select></label>';}elseif($type==='textarea')$body.='<label>'.h($label).'<textarea name="meta_'.h($key).'" rows="3"></textarea></label>';else $body.='<label>'.h($label).'<input type="'.h($type).'" name="meta_'.h($key).'"></label>';}
  $body.='<label>Dettagli<textarea name="details" rows="3"></textarea></label></div><div class="actions"><span class="muted">Inserire solo dati necessari; per inclusione e salute usare codici e misure, non diagnosi non necessarie.</span><button class="btn primary">Crea record in bozza</button></div></form></details>';}
 if($module==='report'&&$can){
  $aggregates=report_aggregates($pdo,$config,$tenant);$body.='<h3>Report aggregati</h3>';
  if(!$aggregates)$body.='<p class="muted">Nessun record gestionale da aggregare.</p>';
  else{$body.='<div class="table-wrap"><table><thead><tr><th scope="col">Area</th><th scope="col">Stato</th><th scope="col">Record</th><th scope="col">Importo</th><th scope="col">Scadenza più vicina</th></tr></thead><tbody>';foreach($aggregates as $a)$body.='<tr><td>'.h($defs[$a['module']]['name']??$a['module']).'</td><td>'.h(module_status_label((string)$a['status'])).'</td><td>'.(int)$a['records'].'</td><td>'.number_format(((int)$a['amount_cents'])/100,2,',','.').' €</td><td>'.h($a['next_due']?:'—').'</td></tr>';$body.='</tbody></table></div>';}
  $body.='<h3>API sola lettura</h3><p class="muted">Contratto OpenAPI: <code>?route=api_openapi</code> · Gestioni: <code>?route=api_v1_modules</code> · Report: <code>?route=api_v1_reports</code> · Compatibilità: <code>?route=api_modules</code>. Autenticazione Bearer, scope, scadenza e limite richieste per token.</p>'
   .'<form method="post" class="inline-form mt-4">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_api_token"><label class="checkbox"><input type="checkbox" name="confirm_sensitive" value="1" required> Confermo azione sensibile</label><label>Nome token API<input name="name" value="Reportistica"></label><label>Scope<select name="scopes"><option value="read">Lettura gestioni</option><option value="read,reports">Lettura e report aggregati</option><option value="reports">Solo report aggregati</option></select></label><label>Scadenza giorni<input name="expires_days" type="number" min="1" max="365" value="90"></label><label>Richieste/minuto<input name="rate_limit" type="number" min="1" max="1000" value="120"></label><button class="btn secondary">Crea token API sola lettura</button></form>';
  $tokens=fetch_all($pdo,'SELECT * FROM '.table($config,'api_tokens').' WHERE tenant_id=? ORDER BY created_at DESC,id DESC LIMIT 50',[$tenant]);
  if($tokens){$body.='<div class="table-wrap"><table><thead><tr><th scope="col">Token</th><th scope="col">Scope</th><th scope="col">Scadenza</th><th scope="col">Ultimo uso</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';foreach($tokens as $t)$body.='<tr><td><strong>'.h($t['name']).'</strong><br><span class="muted">'.(int)($t['rate_limit_per_minute']??120).' richieste/minuto</span></td><td>'.h($t['scopes']).'</td><td>'.h($t['expires_at']?:'—').'</td><td>'.h($t['last_used_at']?:'mai').'</td><td>'.status_badge((string)$t['status']).'</td><td>'.($t['status']==='active'?'<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="revoke_api_token"><input type="hidden" name="token_id" value="'.(int)$t['id'].'"><button class="btn secondary">Revoca</button></form>':'—').'</td></tr>';$body.='</tbody></table></div>';}
  $body.='<h3>Webhook firmati</h3><p class="muted">Eventi minimi senza titoli o dettagli sensibili. Consegna HTTPS in coda con retry, firma HMAC SHA-256 in <code>X-Jisshi-Signature</code> e protezione da indirizzi interni.</p>'
   .'<form method="post" class="inline-form mt-4">'.jisshi_csrf_field().'<input type="hidden" name="action" value="create_webhook"><label class="checkbox"><input type="checkbox" name="confirm_sensitive" value="1" required> Confermo azione sensibile</label><label>Nome webhook<input name="name" value="Integrazione"></label><label>URL HTTPS<input name="url" type="url" required placeholder="https://example.org/jisshi"></label><button class="btn secondary">Crea webhook</button></form>';
  $hooks=fetch_all($pdo,'SELECT * FROM '.table($config,'webhook_subscriptions').' WHERE tenant_id=? ORDER BY created_at DESC,id DESC LIMIT 50',[$tenant]);
  if($hooks){$body.='<div class="table-wrap"><table><thead><tr><th scope="col">Webhook</th><th scope="col">Eventi</th><th scope="col">Ultima consegna</th><th scope="col">Stato</th><th scope="col">Azioni</th></tr></thead><tbody>';foreach($hooks as $w)$body.='<tr><td><strong>'.h($w['name']).'</strong><br><span class="muted">'.h($w['url']).'</span></td><td>'.h($w['events']).'</td><td>'.h($w['last_delivered_at']?:'mai').($w['last_error']?'<br><span class="muted">'.h($w['last_error']).'</span>':'').'</td><td>'.status_badge((string)$w['status']).'</td><td>'.($w['status']==='active'?'<form method="post" class="inline-form">'.jisshi_csrf_field().'<input type="hidden" name="action" value="revoke_webhook"><input type="hidden" name="webhook_id" value="'.(int)$w['id'].'"><button class="btn secondary">Revoca</button></form>':'—').'</td></tr>';$body.='</tbody></table></div>';}
 }
 $q=trim((string)($_GET['q']??''));$status=(string)($_GET['status']??'');$type=(string)($_GET['record_type']??'');
 $sql='SELECT * FROM '.table($config,'module_records').' WHERE tenant_id=? AND module=?';$params=[$tenant,$module];
 if(in_array($status,$def['statuses'],true)){$sql.=' AND status=?';$params[]=$status;}
 if(in_array($type,$def['types'],true)){$sql.=' AND record_type=?';$params[]=$type;}
 if($q!==''){$sql.=' AND search_name LIKE ?';$params[]='%'.normalize_search($q).'%';}
 $all=fetch_all($pdo,$sql.' ORDER BY COALESCE(due_date,"9999-12-31"),created_at DESC LIMIT 500',$params);
 $rows=array_values(array_filter($all,fn($r)=>module_can_view($pdo,$config,$user,$context,$r)));
 [$page,$perPage,$offset]=pagination_params();$total=count($rows);$rows=array_slice($rows,$offset,$perPage);
 $statusOpts='<option value="">Tutti gli stati</option>';foreach($def['statuses'] as $st)$statusOpts.='<option value="'.h($st).'"'.($status===$st?' selected':'').'>'.h(module_status_label($st)).'</option>';
 $typeOpts='<option value="">Tutti i tipi</option>';foreach($def['types'] as $t)$typeOpts.='<option value="'.h($t).'"'.($type===$t?' selected':'').'>'.h(ucfirst(str_replace('_',' ',$t))).'</option>';
 $body.='<form method="get" class="toolbar mt-4" role="search"><input type="hidden" name="page" value="modules"><input type="hidden" name="module" value="'.h($module).'"><label>Cerca<input name="q" value="'.h($q).'"></label><label>Stato<select name="status">'.$statusOpts.'</select></label><label>Tipo<select name="record_type">'.$typeOpts.'</select></label><button class="btn secondary">Filtra</button></form>'.pagination_html('modules',$total,$page,$perPage,['module'=>$module,'q'=>$q,'status'=>$status,'record_type'=>$type]);
 $body.='<div class="table-wrap mt-3"><table><thead><tr><th>Tipo</th><th>Titolo</th><th>Stato</th><th>Scadenza</th><th>Importo/quantità</th><th>Riferimento</th></tr></thead><tbody>';
 foreach($rows as $r)$body.='<tr><td>'.h(ucfirst(str_replace('_',' ',(string)$r['record_type']))).'</td><td><a href="?page=modules&module='.h($module).'&record_id='.(int)$r['id'].'"><strong>'.h($r['title']).'</strong></a><div class="meta">'.h(mb_substr((string)$r['details'],0,160)).'</div></td><td><span class="pill">'.h(module_status_label((string)$r['status'])).'</span></td><td>'.h($r['due_date']??'').'</td><td>'.($r['amount_cents']!==null?number_format(((int)$r['amount_cents'])/100,2,',','.') . ' €':h(trim((string)($r['quantity']??'').' '.(string)($r['unit']??'')))).'</td><td>'.h($r['reference_code']??'').'</td></tr>';
 if(!$rows)$body.='<tr><td colspan="6">Nessun record visibile in questa area.</td></tr>';
 return $body.'</tbody></table></div></section>';
}
