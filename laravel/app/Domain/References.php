<?php
declare(strict_types=1);
/* Modulo dominio Jisshi eseguito dal runtime Laravel. */
function reference_catalog_definitions(): array {
    return [
        'SCUANAGRAFESTAT'=>['code'=>'SCUANAGRAFESTAT','name'=>'Informazioni anagrafiche scuole statali','purpose'=>'Codici meccanografici, istituti, plessi, percorsi, indirizzi e comuni per precompilazione e configurazione guidata','entry_type'=>'school','school_type'=>'statale','catalog_url'=>'https://dati.istruzione.it/opendata/opendata/catalog/SCUANAGRAFESTAT','license'=>'IODL 2.0','format'=>'JSON','fallback_formats'=>['CSV','XML']],
        'SCUANAGRAFEPAR'=>['code'=>'SCUANAGRAFEPAR','name'=>'Informazioni anagrafiche scuole paritarie','purpose'=>'Codici meccanografici, plessi, percorsi, indirizzi e comuni delle scuole paritarie','entry_type'=>'school','school_type'=>'paritaria','catalog_url'=>'https://dati.istruzione.it/opendata/opendata/catalog/SCUANAGRAFEPAR','license'=>'IODL 2.0','format'=>'JSON','fallback_formats'=>['CSV','XML']],
        'SCUANAAUTSTAT'=>['code'=>'SCUANAAUTSTAT','name'=>'Anagrafica scuole province autonome equiparate a statali','purpose'=>'Istituzioni e plessi di Aosta, Trento e Bolzano equiparati a scuole statali','entry_type'=>'school','school_type'=>'statale','catalog_url'=>'https://dati.istruzione.it/opendata/opendata/catalog/SCUANAAUTSTAT','license'=>'IODL 2.0','format'=>'JSON','fallback_formats'=>['CSV','XML']],
        'SCUANAAUTPAR'=>['code'=>'SCUANAAUTPAR','name'=>'Anagrafica scuole paritarie province autonome','purpose'=>'Scuole paritarie di Aosta, Trento e Bolzano','entry_type'=>'school','school_type'=>'paritaria','catalog_url'=>'https://dati.istruzione.it/opendata/opendata/catalog/SCUANAAUTPAR','license'=>'IODL 2.0','format'=>'JSON','fallback_formats'=>['CSV','XML']],
    ];
}
function reference_update_mode(PDO $pdo,array $config): string {
    $mode=(string)(setting($pdo,$config,'reference_update_mode')??'notify');
    return in_array($mode,['off','notify','auto'],true)?$mode:'notify';
}
function reference_update_status(PDO $pdo,array $config): array {
    $decoded=json_decode((string)(setting($pdo,$config,'reference_update_status')??'{}'),true);
    return is_array($decoded)?$decoded:[];
}
function save_reference_update_status(PDO $pdo,array $config,array $status): void {
    setting($pdo,$config,'reference_update_status',json_encode($status,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
function reference_installed_source(PDO $pdo,array $config,string $code): ?array {
    return fetch_one($pdo,'SELECT s.*,COUNT(e.id) entries FROM '.table($config,'reference_sources').' s LEFT JOIN '.table($config,'reference_entries').' e ON e.source_id=s.id WHERE s.code=? AND s.status=\'active\' GROUP BY s.id ORDER BY s.created_at DESC LIMIT 1',[$code]);
}
function reference_http_get(string $url,int $maxBytes,int $timeoutSeconds,array $allowedHosts=['dati.istruzione.it']): string {
    for($redirect=0;$redirect<=3;$redirect++){
        $parts=parse_url($url);
        if(($parts['scheme']??'')!=='https' || !in_array(strtolower((string)($parts['host']??'')),$allowedHosts,true))throw new \App\Exceptions\JisshiValidationException('Origine di riferimento non consentita: è ammesso solo il catalogo ufficiale HTTPS.');
        $context=stream_context_create(['http'=>['method'=>'GET','timeout'=>$timeoutSeconds,'follow_location'=>0,'ignore_errors'=>true,'header'=>"Accept: application/json, text/csv, application/xml, text/html;q=0.5\r\nUser-Agent: Jisshi/".JISSHI_VERSION." reference updater\r\n"],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $stream=@fopen($url,'rb',false,$context);
        if(!$stream)throw new \App\Exceptions\JisshiValidationException('Download riferimento non riuscito: origine ufficiale non raggiungibile. Riprova più tardi o usa l’importazione manuale di eccezione.');
        $meta=stream_get_meta_data($stream);$headers=$meta['wrapper_data']??[];$status=0;$location=null;$contentLength=null;
        foreach((array)$headers as $header){
            if(preg_match('#^HTTP/\S+\s+(\d+)#',(string)$header,$m))$status=(int)$m[1];
            if(stripos((string)$header,'Location:')===0)$location=trim(substr((string)$header,9));
            if(stripos((string)$header,'Content-Length:')===0)$contentLength=(int)trim(substr((string)$header,15));
        }
        if($status>=300 && $status<400 && $location){fclose($stream);$url=str_starts_with($location,'https://')?$location:'https://'.($parts['host']??'dati.istruzione.it').'/'.ltrim($location,'/');continue;}
        if($status!==200){fclose($stream);throw new \App\Exceptions\JisshiValidationException('Download riferimento non riuscito (HTTP '.$status.'). '.($status===403?'L’origine ufficiale ha rifiutato la richiesta automatica; riprova più tardi o usa l’importazione manuale.':'Riprova più tardi.'));}
        if($contentLength!==null && $contentLength>$maxBytes){fclose($stream);throw new \App\Exceptions\JisshiValidationException('File di riferimento troppo grande: massimo '.round($maxBytes/1048576).' MB per questo formato.');}
        $data='';while(!feof($stream)){$chunk=fread($stream,65536);if($chunk===false)break;$data.=$chunk;if(strlen($data)>$maxBytes){fclose($stream);throw new \App\Exceptions\JisshiValidationException('File di riferimento troppo grande: massimo '.round($maxBytes/1048576).' MB per questo formato.');}}
        fclose($stream);return $data;
    }
    throw new \App\Exceptions\JisshiValidationException('Troppi reindirizzamenti dal catalogo ufficiale.');
}
function reference_discover_candidates(array $definition): array {
    $html=reference_http_get($definition['catalog_url'],2*1024*1024,15);
    if(!preg_match('/IODL\s*2\.0/i',$html))throw new \App\Exceptions\JisshiValidationException('Licenza IODL 2.0 non verificata nel catalogo ufficiale.');
    if(!preg_match_all('/href=["\']([^"\']*'.preg_quote($definition['code'],'/').'(\d{6})(\d{8})\.(json|csv|xml))["\']/i',$html,$matches,PREG_SET_ORDER))throw new \App\Exceptions\JisshiValidationException('Distribuzioni JSON/CSV/XML non trovate nel catalogo ufficiale.');
    $byFormat=[];
    foreach($matches as $match){
        $format=strtoupper($match[4]);$key=$match[2].$match[3];
        if(!isset($byFormat[$format])||strcmp($key,$byFormat[$format]['key'])>0)$byFormat[$format]=['key'=>$key,'school_year'=>$match[2],'date'=>$match[3],'filename'=>basename(html_entity_decode($match[1],ENT_QUOTES,'UTF-8'))];
    }
    $candidates=[];
    foreach(['JSON','CSV','XML'] as $format){
        if(!isset($byFormat[$format]))continue;
        $item=$byFormat[$format];$schoolYear=$item['school_year'];
        $candidates[]=['version'=>substr($schoolYear,0,4).'/'.substr($schoolYear,4,2),'data_date'=>substr($item['date'],0,4).'-'.substr($item['date'],4,2).'-'.substr($item['date'],6,2),'download_url'=>'https://dati.istruzione.it/opendata/opendata/catalogo/elements1/'.$item['filename'],'format'=>$format,'license'=>'IODL 2.0'];
    }
    if(!$candidates)throw new \App\Exceptions\JisshiValidationException('Nessuna distribuzione utilizzabile nel catalogo ufficiale.');
    return $candidates;
}
function reference_discover_latest(array $definition): array {
    $candidates=reference_discover_candidates($definition);
    $latest=$candidates[0];
    $latest['preferred_format']='JSON';
    $latest['fallback_reason']=$latest['format']==='JSON'?'JSON ufficiale disponibile e preferito.':'JSON ufficiale non disponibile: fallback '.$latest['format'].'.';
    return $latest;
}
function reference_normalize_encoding(string $raw): string {
    if(str_starts_with($raw,"\xFF\xFE"))$raw=mb_convert_encoding(substr($raw,2),'UTF-8','UTF-16LE');
    elseif(str_starts_with($raw,"\xFE\xFF"))$raw=mb_convert_encoding(substr($raw,2),'UTF-8','UTF-16BE');
    if(str_starts_with($raw,"\xEF\xBB\xBF"))$raw=substr($raw,3);
    if(!mb_check_encoding($raw,'UTF-8'))$raw=mb_convert_encoding($raw,'UTF-8','Windows-1252');
    return $raw;
}
function reference_key(string $key): string {
    $key=strtolower(trim($key));
    if(str_contains($key,':'))$key=substr($key,strrpos($key,':')+1);
    if(str_contains($key,'#'))$key=substr($key,strrpos($key,'#')+1);
    return preg_replace('/[^a-z0-9]/','',$key)??$key;
}
function reference_flatten_row(array $row): array {
    $flat=[];
    foreach($row as $key=>$value){
        if(is_array($value)){
            if(array_is_list($value)&&$value&&is_scalar($value[0]))$flat[reference_key((string)$key)]=trim((string)$value[0]);
            else foreach(reference_flatten_row($value) as $childKey=>$childValue)if(!isset($flat[$childKey]))$flat[$childKey]=$childValue;
        }elseif(is_scalar($value)||$value===null)$flat[reference_key((string)$key)]=trim((string)$value);
    }
    return $flat;
}
function reference_row_is_entry(array $row): bool {
    $flat=reference_flatten_row($row);
    return (($flat['codicescuola']??$flat['codice']??$flat['code']??'')!=='')&&(($flat['denominazionescuola']??$flat['denominazione']??$flat['name']??'')!=='');
}
function reference_find_json_rows(mixed $node,array &$rows,int $depth=0): void {
    if($depth>12||count($rows)>100000)return;
    if(is_array($node)){
        if(!array_is_list($node)&&reference_row_is_entry($node)){$rows[]=$node;return;}
        foreach($node as $child)reference_find_json_rows($child,$rows,$depth+1);
    }
}
function reference_parse_json_rows(string $raw): array {
    $rows=[];
    $graphPos=strpos($raw,'"@graph"');
    if($graphPos!==false){
        $pos=strpos($raw,'[',$graphPos);
        if($pos!==false){
            $length=strlen($raw);$i=$pos+1;
            while($i<$length&&count($rows)<=100000){
                while($i<$length&&str_contains(" \t\r\n,",$raw[$i]))$i++;
                if($i>=$length||$raw[$i]===']')break;
                if($raw[$i]!=='{')break;
                $start=$i;$depth=0;$inString=false;$escaped=false;
                for(;$i<$length;$i++){
                    $char=$raw[$i];
                    if($inString){if($escaped)$escaped=false;elseif($char==='\\')$escaped=true;elseif($char==='"')$inString=false;continue;}
                    if($char==='"')$inString=true;
                    elseif($char==='{')$depth++;
                    elseif($char==='}'){ $depth--;if($depth===0){$i++;break;} }
                }
                $decoded=json_decode(substr($raw,$start,$i-$start),true);
                if(is_array($decoded)&&reference_row_is_entry($decoded))$rows[]=$decoded;
            }
            if($rows)return $rows;
        }
    }
    $decoded=json_decode($raw,true);
    if(!is_array($decoded))throw new \App\Exceptions\JisshiValidationException('JSON di riferimento non valido: '.json_last_error_msg().'. Verifica che il file sia la distribuzione JSON ufficiale completa.');
    reference_find_json_rows($decoded,$rows);
    if(!$rows)throw new \App\Exceptions\JisshiValidationException('Schema JSON non valido: nessuna voce con codice e denominazione riconosciuta.');
    return $rows;
}
function reference_parse_xml_rows(string $raw): array {
    if(preg_match('/<!DOCTYPE[^>]*<!ENTITY/i',$raw))throw new \App\Exceptions\JisshiValidationException('XML di riferimento rifiutato: entità esterne o personalizzate non consentite.');
    $previous=libxml_use_internal_errors(true);libxml_clear_errors();
    $reader=new XMLReader();
    if(!$reader->XML($raw,null,LIBXML_NONET|LIBXML_COMPACT)){$errors=libxml_get_errors();libxml_use_internal_errors($previous);throw new \App\Exceptions\JisshiValidationException('XML di riferimento non valido'.($errors?' alla riga '.$errors[0]->line.': '.trim($errors[0]->message):'').'. Verifica che il file sia la distribuzione XML ufficiale completa.');}
    $rows=[];$stack=[];
    while($reader->read()){
        if($reader->nodeType===XMLReader::ELEMENT){
            $frame=['name'=>reference_key($reader->localName),'children'=>[],'text'=>''];
            if($reader->hasAttributes){while($reader->moveToNextAttribute())$frame['children'][reference_key($reader->localName)]=trim($reader->value);$reader->moveToElement();}
            if($reader->isEmptyElement){
                if($stack)$stack[count($stack)-1]['children'][$frame['name']]='';
            }else $stack[]=$frame;
        }elseif($reader->nodeType===XMLReader::TEXT||$reader->nodeType===XMLReader::CDATA){
            if($stack)$stack[count($stack)-1]['text'].=$reader->value;
        }elseif($reader->nodeType===XMLReader::END_ELEMENT){
            $frame=array_pop($stack);if(!$frame)continue;
            $row=$frame['children'];
            if(reference_row_is_entry($row))$rows[]=$row;
            if(count($rows)>100000){$reader->close();libxml_use_internal_errors($previous);throw new \App\Exceptions\JisshiValidationException('Snapshot troppo grande: massimo 100.000 voci.');}
            if($stack)$stack[count($stack)-1]['children'][$frame['name']]=trim($frame['text']);
        }
    }
    $errors=libxml_get_errors();$reader->close();libxml_use_internal_errors($previous);
    if($errors&&!$rows)throw new \App\Exceptions\JisshiValidationException('XML di riferimento non valido alla riga '.$errors[0]->line.': '.trim($errors[0]->message).'. Verifica che il file sia la distribuzione XML ufficiale completa.');
    if(!$rows)throw new \App\Exceptions\JisshiValidationException('Schema XML non valido: nessuna voce con codice e denominazione riconosciuta. Verifica dataset e formato selezionati.');
    return $rows;
}
function reference_parse_csv_rows(string $raw): array {
    $stream=fopen('php://temp','r+');fwrite($stream,$raw);rewind($stream);
    $firstLine=fgets($stream);if($firstLine===false)throw new \App\Exceptions\JisshiValidationException('CSV di riferimento vuoto.');
    $delimiter=substr_count($firstLine,';')>substr_count($firstLine,',')?';':',';
    rewind($stream);$headers=null;$rows=[];
    while(($cells=fgetcsv($stream,0,$delimiter,'"','\\'))!==false){
        if($cells===[null]||implode('',array_map(fn($v)=>(string)$v,$cells))==='')continue;
        if($headers===null){$headers=array_map(fn($v)=>reference_key((string)$v),$cells);continue;}
        $row=[];foreach($headers as $i=>$header)if($header!=='')$row[$header]=trim((string)($cells[$i]??''));
        if(reference_row_is_entry($row))$rows[]=$row;
        if(count($rows)>100000){fclose($stream);throw new \App\Exceptions\JisshiValidationException('Snapshot troppo grande: massimo 100.000 voci.');}
    }
    fclose($stream);
    foreach(['codicescuola','denominazionescuola'] as $field)if(!in_array($field,$headers??[],true))throw new \App\Exceptions\JisshiValidationException('Schema CSV non valido: campo '.$field.' assente. Verifica dataset e formato selezionati.');
    if(!$rows)throw new \App\Exceptions\JisshiValidationException('Schema CSV non valido: nessuna voce con codice e denominazione riconosciuta.');
    return $rows;
}
function reference_parse_rows(string $raw): array {
    $raw=reference_normalize_encoding($raw);$trimmed=ltrim($raw);
    if($trimmed==='')throw new \App\Exceptions\JisshiValidationException('File di riferimento vuoto: riprova l’aggiornamento o usa l’importazione manuale.');
    if(preg_match('/^(<!DOCTYPE\s+html|<html\b)/i',$trimmed))throw new \App\Exceptions\JisshiValidationException('L’origine ha restituito una pagina HTML invece del dataset atteso. Nessun dato è stato applicato: riprova più tardi o usa l’importazione manuale del file ufficiale.');
    if(str_starts_with($trimmed,'{')||str_starts_with($trimmed,'['))return reference_parse_json_rows($raw);
    if(str_starts_with($trimmed,'<'))return reference_parse_xml_rows($raw);
    return reference_parse_csv_rows($raw);
}
function reference_entries_from_rows(array $rows,array $definition): array {
    $entries=[];$seen=[];
    foreach($rows as $row){
        if(!is_array($row))continue;$n=reference_flatten_row($row);
        $code=strtoupper($n['codicescuola']??$n['codicescuola']??$n['code']??$n['codice']??'');
        $name=$n['denominazionescuola']??$n['denominazione']??$n['name']??'';
        if($code===''||$name===''||isset($seen[$code]))continue;$seen[$code]=true;
        $levelText=normalize_search(($n['descrizionetipologiagradoistruzionescuola']??'').' '.($n['tipologia']??'').' '.$name);
        $level=str_contains($levelText,'infanzia')?'infanzia':(str_contains($levelText,'primaria')?'primaria':(str_contains($levelText,'primo grado')?'secondaria_1':(str_contains($levelText,'secondo grado')||str_contains($levelText,'liceo')||str_contains($levelText,'tecnico')||str_contains($levelText,'professionale')?'secondaria_2':(str_contains($levelText,'cpia')?'cpia':null))));
        $entries[]=['code'=>substr($code,0,80),'name'=>substr($name,0,255),'parent_code'=>strtoupper($n['codiceistitutoriferimento']??$n['codiceistituto']??$n['parentcode']??'')?:null,'level_code'=>$level,'school_type'=>$definition['school_type']??null,'municipality'=>$n['descrizionecomune']??$n['comune']??$n['municipality']??null,'province'=>$n['provincia']??$n['province']??null,'region'=>$n['regione']??$n['region']??null,'address'=>$n['indirizzoscuola']??$n['indirizzo']??null,'postal_code'=>$n['capscuola']??$n['cap']??null,'municipality_code'=>$n['codicecomunescuola']??$n['codicecomune']??null,'study_track'=>$n['descrizionetipologiagradoistruzionescuola']??$n['indirizzoopzione']??null,'is_primary_site'=>in_array(strtoupper((string)($n['indicazionesededirettivo']??'')),['SI','SÌ','1','TRUE'],true)?1:0,'metadata'=>array_intersect_key($n,array_flip(['annoscolastico','areageografica','descrizionecaratteristicascuola','descrizionetipologiagradoistruzionescuola','indicazionesededirettivo','indicazionesedeomnicomprensivo','sedescolastica']))];
    }
    if(count($entries)<1)throw new \App\Exceptions\JisshiValidationException('Nessuna voce valida nello snapshot: verifica dataset, formato e schema.');
    return $entries;
}
function reference_parse_snapshot(string $raw,array $definition): array {
    if(strlen($raw)>90*1024*1024)throw new \App\Exceptions\JisshiValidationException('Snapshot troppo grande: massimo 90 MB. Usa il formato JSON precompilato o l’importazione manuale di un dataset ridotto.');
    return reference_entries_from_rows(reference_parse_rows($raw),$definition);
}
function reference_diff(PDO $pdo,array $config,array $definition,array $entries): array {
    $installed=reference_installed_source($pdo,$config,$definition['code']);
    $current=[];
    if($installed)foreach(fetch_all($pdo,'SELECT code,name,parent_code,level_code,municipality,province,region FROM '.table($config,'reference_entries').' WHERE source_id=?',[(int)$installed['id']]) as $row)$current[$row['code']]=hash('sha256',json_encode($row));
    $new=0;$changed=0;$seen=[];
    foreach($entries as $entry){$seen[$entry['code']]=true;$hash=hash('sha256',json_encode(['code'=>$entry['code'],'name'=>$entry['name'],'parent_code'=>$entry['parent_code'],'level_code'=>$entry['level_code'],'municipality'=>$entry['municipality'],'province'=>$entry['province'],'region'=>$entry['region']]));
        if(!isset($current[$entry['code']]))$new++;elseif($current[$entry['code']]!==$hash)$changed++;}
    $removed=count(array_diff_key($current,$seen));
    return ['installed_version'=>$installed['version']??null,'entries'=>count($entries),'new'=>$new,'changed'=>$changed,'removed'=>$removed];
}
function reference_staging_dir(): string {
    $dir=JISSHI_ROOT.'/jisshi-storage/reference-staging';
    if(!is_dir($dir))mkdir($dir,0770,true);
    if(!is_file($dir.'/.htaccess'))file_put_contents($dir.'/.htaccess',"Require all denied\nDeny from all\n");
    return $dir;
}
function reference_entry_hash(array $entry): string {
    return hash('sha256',json_encode([$entry['code']??'',$entry['name']??'',$entry['parent_code']??null,$entry['level_code']??null,$entry['school_type']??null,$entry['municipality']??null,$entry['municipality_code']??null,$entry['province']??null,$entry['region']??null,$entry['address']??null,$entry['postal_code']??null,$entry['study_track']??null,(int)($entry['is_primary_site']??0)],JSON_UNESCAPED_UNICODE));
}
function reference_download_to_file(string $url,string $path,int $maxBytes,?string $etag=null,?string $lastModified=null): array {
    $part=$path.'.part';$existing=is_file($part)?filesize($part):0;$started=microtime(true);
    for($redirect=0;$redirect<=3;$redirect++){
        $parts=parse_url($url);
        if(($parts['scheme']??'')!=='https'||strtolower((string)($parts['host']??''))!=='dati.istruzione.it')throw new \App\Exceptions\JisshiValidationException('Origine di riferimento non consentita.');
        $headers="Accept: application/json, text/csv, application/xml\r\nAccept-Encoding: gzip\r\nUser-Agent: Jisshi/".JISSHI_VERSION." reference updater\r\n";
        if($etag)$headers.='If-None-Match: '.$etag."\r\n";
        if($lastModified)$headers.='If-Modified-Since: '.$lastModified."\r\n";
        if($existing>0&&!$etag)$headers.='Range: bytes='.$existing."-\r\n";
        $context=stream_context_create(['http'=>['method'=>'GET','timeout'=>60,'follow_location'=>0,'ignore_errors'=>true,'header'=>$headers],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $stream=@fopen($url,'rb',false,$context);
        if(!$stream)throw new \App\Exceptions\JisshiValidationException('Download riferimento non riuscito: origine ufficiale non raggiungibile. La ripresa sarà tentata al prossimo aggiornamento.');
        $meta=stream_get_meta_data($stream);$status=0;$location=null;$responseHeaders=[];
        foreach((array)($meta['wrapper_data']??[]) as $header){
            if(preg_match('#^HTTP/\S+\s+(\d+)#',(string)$header,$m))$status=(int)$m[1];
            elseif(str_contains((string)$header,':')){$pair=explode(':',(string)$header,2);$responseHeaders[strtolower(trim($pair[0]))]=trim($pair[1]);}
        }
        if($status>=300&&$status<400&&!empty($responseHeaders['location'])){fclose($stream);$location=$responseHeaders['location'];$url=str_starts_with($location,'https://')?$location:'https://dati.istruzione.it/'.ltrim($location,'/');continue;}
        if($status===304){fclose($stream);return ['not_modified'=>true,'etag'=>$etag,'last_modified'=>$lastModified,'size'=>0,'transfer_size'=>0,'seconds'=>round(microtime(true)-$started,3)];}
        if($status!==200&&$status!==206){fclose($stream);throw new \App\Exceptions\JisshiValidationException('Download riferimento non riuscito (HTTP '.$status.'). Nessun dato è stato applicato; riprova più tardi.');}
        $append=$status===206&&$existing>0;
        $out=fopen($part,$append?'ab':'wb');$size=$append?$existing:0;$transfer=0;$hash=hash_init('sha256');
        if($append){$old=fopen($part,'rb');while(!feof($old))hash_update($hash,(string)fread($old,65536));fclose($old);}
        $gzip=str_contains(strtolower($responseHeaders['content-encoding']??''),'gzip');
        if($gzip&&function_exists('stream_filter_append'))stream_filter_append($stream,'zlib.inflate',STREAM_FILTER_READ);
        $first=true;
        while(!feof($stream)){
            $chunk=fread($stream,65536);if($chunk===false)break;if($chunk==='')continue;
            if($first&&preg_match('/^(<!DOCTYPE\s+html|<html\b)/i',ltrim($chunk))){fclose($stream);fclose($out);@unlink($part);throw new \App\Exceptions\JisshiValidationException('L’origine ha restituito una pagina HTML invece del dataset atteso. Nessun dato è stato applicato.');}
            $first=false;$transfer+=strlen($chunk);$size+=strlen($chunk);
            if($size>$maxBytes){fclose($stream);fclose($out);@unlink($part);throw new \App\Exceptions\JisshiValidationException('File di riferimento troppo grande: massimo '.round($maxBytes/1048576).' MB per questo formato.');}
            hash_update($hash,$chunk);fwrite($out,$chunk);
        }
        fclose($stream);fclose($out);rename($part,$path);
        return ['not_modified'=>false,'etag'=>$responseHeaders['etag']??null,'last_modified'=>$responseHeaders['last-modified']??null,'size'=>$size,'transfer_size'=>$transfer,'compressed'=>$gzip,'resumed'=>$append,'checksum'=>hash_final($hash),'seconds'=>round(microtime(true)-$started,3)];
    }
    throw new \App\Exceptions\JisshiValidationException('Troppi reindirizzamenti dal catalogo ufficiale.');
}
function reference_iterate_file(string $path,string $format,array $definition,int $offset=0): Generator {
    if($format==='JSON'){
        $handle=fopen($path,'rb');$buffer='';$pos=$offset;
        if($offset===0){
            $head=(string)fread($handle,1048576);$graph=strpos($head,'"@graph"');$bracket=$graph===false?strpos($head,'['):strpos($head,'[',$graph);
            if($bracket===false){fclose($handle);foreach(reference_parse_json_rows((string)file_get_contents($path)) as $row){$entries=reference_entries_from_rows([$row],$definition);if($entries)yield [$entries[0],0];}return;}
            $pos=$bracket+1;
        }
        fseek($handle,$pos);$buffer=(string)fread($handle,262144);$bufferStart=$pos;$eof=feof($handle);
        while(true){
            $i=0;$length=strlen($buffer);
            while($i<$length&&str_contains(" \t\r\n,",$buffer[$i]))$i++;
            if($i>=$length){if($eof)break;$buffer='';$bufferStart=ftell($handle);$buffer=(string)fread($handle,262144);$eof=feof($handle);continue;}
            if($buffer[$i]===']')break;
            if($buffer[$i]!=='{')throw new \App\Exceptions\JisshiValidationException('Schema JSON non valido: atteso elenco di voci ufficiali.');
            $depth=0;$inString=false;$escaped=false;$end=null;
            for($j=$i;$j<$length;$j++){$char=$buffer[$j];if($inString){if($escaped)$escaped=false;elseif($char==='\\')$escaped=true;elseif($char==='"')$inString=false;continue;}if($char==='"')$inString=true;elseif($char==='{')$depth++;elseif($char==='}'){ $depth--;if($depth===0){$end=$j;break;} }}
            if($end===null){
                if($eof)throw new \App\Exceptions\JisshiValidationException('JSON di riferimento troncato o non valido.');
                $buffer=substr($buffer,$i);$bufferStart+=$i;$more=(string)fread($handle,262144);$eof=feof($handle);$buffer.=$more;continue;
            }
            $decoded=json_decode(substr($buffer,$i,$end-$i+1),true);
            $nextOffset=$bufferStart+$end+1;$buffer=substr($buffer,$end+1);$bufferStart=$nextOffset;
            if(is_array($decoded)&&reference_row_is_entry($decoded)){$entries=reference_entries_from_rows([$decoded],$definition);if($entries)yield [$entries[0],$nextOffset];}
            if(strlen($buffer)<65536&&!$eof){$more=(string)fread($handle,262144);$eof=feof($handle);$buffer.=$more;}
        }
        fclose($handle);return;
    }
    if($format==='CSV'){
        $handle=fopen($path,'rb');$first=(string)fgets($handle);$delimiter=substr_count($first,';')>substr_count($first,',')?';':',';
        rewind($handle);$headers=array_map(fn($v)=>reference_key((string)$v),fgetcsv($handle,0,$delimiter,'"','\\')?:[]);
        foreach(['codicescuola','denominazionescuola'] as $field)if(!in_array($field,$headers,true)){fclose($handle);throw new \App\Exceptions\JisshiValidationException('Schema CSV non valido: campo '.$field.' assente.');}
        if($offset>0)fseek($handle,$offset);
        while(($cells=fgetcsv($handle,0,$delimiter,'"','\\'))!==false){
            $nextOffset=ftell($handle);if($cells===[null]||implode('',array_map(fn($v)=>(string)$v,$cells))==='')continue;
            $row=[];foreach($headers as $i=>$header)if($header!=='')$row[$header]=trim((string)($cells[$i]??''));
            if(reference_row_is_entry($row)){$entries=reference_entries_from_rows([$row],$definition);if($entries)yield [$entries[0],$nextOffset];}
        }
        fclose($handle);return;
    }
    $raw=(string)file_get_contents($path);
    foreach(reference_parse_xml_rows($raw) as $row){$entries=reference_entries_from_rows([$row],$definition);if($entries)yield [$entries[0],0];}
}
function reference_cleanup_staging(): void {
    $dir=reference_staging_dir();
    foreach(glob($dir.'/*')?:[] as $file)if(is_file($file)&&filemtime($file)<time()-7*86400)@unlink($file);
}
function reference_meta(string $code): ?array {
    $metaFile=reference_staging_dir().'/'.$code.'.meta.json';
    if(!is_file($metaFile))return null;
    $meta=json_decode((string)file_get_contents($metaFile),true);
    return is_array($meta)?$meta:null;
}
function reference_save_meta(PDO $pdo,array $config,array $meta,string $state): void {
    $meta['updated_at']=jisshi_now();
    file_put_contents(reference_staging_dir().'/'.$meta['code'].'.meta.json',json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);
    $status=reference_update_status($pdo,$config);
    $status[$meta['code']]=array_merge($status[$meta['code']]??[],$meta,['state'=>$state,'last_checked_at'=>jisshi_now()]);
    save_reference_update_status($pdo,$config,$status);
}
function reference_enqueue_process(PDO $pdo,array $config,string $code): void {
    $payload=json_encode(['code'=>$code]);
    $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'jobs').' WHERE type=\'reference_process\' AND payload=? AND status IN (\'pending\',\'failed\') LIMIT 1',[$payload]);
    if(!$existing)execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['reference_process',$payload,jisshi_now(),'pending',jisshi_now()]);
}
function reference_progress_payload(array $meta): array {
    $phase=(string)($meta['phase']??'');
    $percent=$meta['progress_percent']??null;
    return ['ok'=>true,'code'=>$meta['code']??null,'state'=>$phase==='ready'?'staged':$phase,'phase'=>$phase,
        'processed_records'=>(int)($meta['processed_records']??0),'progress_percent'=>$percent===null?null:(float)$percent,
        'elapsed_seconds'=>round((float)($meta['parse_seconds']??0),1),'updated_at'=>$meta['updated_at']??null,
        'error'=>$meta['error']??null,'locked'=>!empty($meta['locked']),
        'message'=>match($phase){'processing'=>'Elaborazione automatica in corso: nessun ulteriore click necessario.','paused'=>'Elaborazione in pausa.','error'=>'Elaborazione interrotta da un errore: è possibile riprovare.','ready'=>'Anteprima pronta.','cancelled'=>'Elaborazione annullata.',default=>'Stato aggiornamento disponibile.'}];
}
function reference_process_staging_chunk(PDO $pdo,array $config,string $code,?int $actorId=null,int $maxRecords=10000,float $budgetSeconds=8): array {
    $meta=reference_meta($code);
    if($meta&&in_array($meta['phase']??'',['ready','paused','error','cancelled'],true))return $meta;
    $lockHandle=fopen(reference_staging_dir().'/'.$code.'.lock','c');
    if($lockHandle===false||!flock($lockHandle,LOCK_EX|LOCK_NB)){
        if($lockHandle!==false)fclose($lockHandle);
        if($meta){$meta['locked']=true;return $meta;}
        throw new \App\Exceptions\JisshiValidationException('Elaborazione già in corso in un altro processo.');
    }
    try{return reference_process_staging_chunk_locked($pdo,$config,$code,$actorId,$maxRecords,$budgetSeconds);}
    finally{flock($lockHandle,LOCK_UN);fclose($lockHandle);}
}
function reference_process_loop(PDO $pdo,array $config,string $code,?int $actorId=null,float $budgetSeconds=18): array {
    $budgetSeconds=max(1.0,min(25.0,$budgetSeconds));$deadline=microtime(true)+$budgetSeconds;$meta=reference_meta($code);
    if(!$meta)throw new \App\Exceptions\JisshiValidationException('Nessun aggiornamento in elaborazione. Seleziona Aggiorna.');
    while(($meta['phase']??'')==='processing'){
        $remaining=$deadline-microtime(true);
        if($remaining<=0.5)break;
        $before=(int)($meta['processed_records']??0);
        try{$meta=reference_process_staging_chunk($pdo,$config,$code,$actorId,10000,min(6.0,$remaining));}
        catch(Throwable $e){
            $meta=reference_meta($code)??$meta;$meta['phase']='error';$meta['error']=$e->getMessage();
            reference_save_meta($pdo,$config,$meta,'error');
            audit($pdo,$config,null,$actorId,'reference_update_error',$code);
            return $meta;
        }
        if(!empty($meta['locked']))break;
        if(($meta['phase']??'')==='processing'&&(int)($meta['processed_records']??0)<=$before&&(float)($meta['progress_percent']??0)<=0)break;
    }
    if(($meta['phase']??'')==='processing')reference_enqueue_process($pdo,$config,$code);
    return $meta;
}
function reference_pause(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $meta=reference_meta($code);if(!$meta)throw new \App\Exceptions\JisshiValidationException('Nessun aggiornamento in elaborazione.');
    if(($meta['phase']??'')==='processing'){$meta['phase']='paused';reference_save_meta($pdo,$config,$meta,'paused');audit($pdo,$config,null,$actorId,'reference_update_paused',$code);}
    return $meta;
}
function reference_cancel(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $meta=reference_meta($code);if(!$meta)throw new \App\Exceptions\JisshiValidationException('Nessun aggiornamento da annullare.');
    $dir=reference_staging_dir();$lockHandle=fopen($dir.'/'.$code.'.lock','c');
    if($lockHandle!==false&&flock($lockHandle,LOCK_EX|LOCK_NB)){
        foreach(['.source','.source.part','.entries.ndjson','.meta.json'] as $suffix)@unlink($dir.'/'.$code.$suffix);
        flock($lockHandle,LOCK_UN);fclose($lockHandle);
    }else{
        if($lockHandle!==false)fclose($lockHandle);
        $meta['cancel_requested']=true;reference_save_meta($pdo,$config,$meta,'processing');
        return $meta+['cancel_pending'=>true];
    }
    $status=reference_update_status($pdo,$config);
    $status[$code]=array_merge($status[$code]??[],['state'=>'cancelled','phase'=>'cancelled','error'=>null,'last_checked_at'=>jisshi_now()]);
    save_reference_update_status($pdo,$config,$status);
    audit($pdo,$config,null,$actorId,'reference_update_cancelled',$code);
    return ['code'=>$code,'phase'=>'cancelled'];
}
function reference_retry(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $meta=reference_meta($code);
    if(!$meta||!is_file(reference_staging_dir().'/'.$code.'.source'))return reference_stage_update($pdo,$config,$code,$actorId);
    if(in_array($meta['phase']??'',['error','paused'],true)){$meta['phase']='processing';unset($meta['error'],$meta['cancel_requested']);reference_save_meta($pdo,$config,$meta,'processing');}
    return reference_process_loop($pdo,$config,$code,$actorId,18);
}

function reference_update_all_state(PDO $pdo,array $config): array {
    $d=json_decode((string)(setting($pdo,$config,'reference_update_all')??''),true);
    return is_array($d)?$d:[];
}
function reference_update_all_save(PDO $pdo,array $config,array $state): array {
    $state['updated_at']=jisshi_now();
    setting($pdo,$config,'reference_update_all',json_encode($state,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    return $state;
}
function reference_update_all_enqueue(PDO $pdo,array $config): void {
    $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'jobs').' WHERE type=\'reference_update_all\' AND status IN (\'pending\',\'failed\') LIMIT 1');
    if(!$existing)execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['reference_update_all',null,jisshi_now(),'pending',jisshi_now()]);
}
function reference_update_all_start(PDO $pdo,array $config,?int $actorId=null,string $source='manual'): array {
    $state=reference_update_all_state($pdo,$config);
    if(($state['status']??'')==='running')return $state;
    if(($state['status']??'')==='paused'&&!empty($state['queue'])){
        $state['status']='running';$state=reference_update_all_save($pdo,$config,$state);
        if(!empty($state['current'])){ $meta=reference_meta((string)$state['current']); if($meta&&in_array($meta['phase']??'',['paused','error'],true))reference_retry($pdo,$config,(string)$state['current'],$actorId); }
        reference_update_all_enqueue($pdo,$config);
        return reference_update_all_loop($pdo,$config,$actorId,18);
    }
    $state=['status'=>'running','source'=>$source,'queue'=>array_keys(reference_catalog_definitions()),'current'=>null,'results'=>[],'started_at'=>jisshi_now(),'finished_at'=>null];
    $state=reference_update_all_save($pdo,$config,$state);
    audit($pdo,$config,null,$actorId,'reference_update_all_started',$source);
    reference_update_all_enqueue($pdo,$config);
    return reference_update_all_loop($pdo,$config,$actorId,18);
}
function reference_update_all_loop(PDO $pdo,array $config,?int $actorId=null,float $budgetSeconds=18): array {
    $state=reference_update_all_state($pdo,$config);
    if(($state['status']??'')!=='running')return $state;
    $deadline=microtime(true)+max(1.0,min(25.0,$budgetSeconds));
    while(($state['status']??'')==='running'){
        if(empty($state['current'])){
            $next=null;
            foreach((array)($state['queue']??[]) as $code)if(!isset($state['results'][$code])){$next=$code;break;}
            if($next===null){
                $state['status']='done';$state['finished_at']=jisshi_now();
                $state=reference_update_all_save($pdo,$config,$state);
                audit($pdo,$config,null,$actorId,'reference_update_all_done',json_encode(array_count_values(array_column((array)$state['results'],'status'))));
                return $state;
            }
            $state['current']=$next;$state=reference_update_all_save($pdo,$config,$state);
        }
        $code=(string)$state['current'];$remaining=$deadline-microtime(true);
        if($remaining<=0.5)break;
        try{
            $meta=reference_meta($code);
            if($meta&&in_array($meta['phase']??'',['paused','error'],true))$meta=reference_retry($pdo,$config,$code,$actorId);
            elseif($meta&&($meta['phase']??'')==='processing')$meta=reference_process_loop($pdo,$config,$code,$actorId,$remaining);
            elseif($meta&&($meta['phase']??'')==='ready')$meta=$meta;
            else $meta=reference_stage_update($pdo,$config,$code,$actorId);
            if(($meta['phase']??'')==='processing'){ if(microtime(true)>=$deadline-0.5)break; else continue; }
            if(($meta['phase']??'')==='paused'){$state['status']='paused';$state=reference_update_all_save($pdo,$config,$state);return $state;}
            if(($meta['phase']??'')==='error')throw new \App\Exceptions\JisshiValidationException((string)($meta['error']??'Errore elaborazione.'));
            if(($meta['phase']??'')==='ready'){
                $diff=$meta['diff']??[];
                $applied=reference_apply_staged($pdo,$config,$code,$actorId);
                $state['results'][$code]=['status'=>'applied','version'=>$applied['version']??($meta['version']??null),'entries'=>(int)($diff['entries']??$applied['entries']??0),'new'=>(int)($diff['new']??0),'changed'=>(int)($diff['changed']??0),'removed'=>(int)($diff['removed']??0),'at'=>jisshi_now()];
            }else{
                $state['results'][$code]=['status'=>'error','error'=>'Stato non atteso: '.($meta['phase']??''),'at'=>jisshi_now()];
            }
        }catch(Throwable $e){
            $msg=$e->getMessage();
            $state['results'][$code]=str_contains($msg,'già aggiornato')
                ?['status'=>'skipped','error'=>null,'note'=>'Invariato secondo metadati/ETag ufficiali','at'=>jisshi_now()]
                :['status'=>'error','error'=>$msg,'at'=>jisshi_now()];
        }
        $state['current']=null;$state=reference_update_all_save($pdo,$config,$state);
        if(microtime(true)>=$deadline-0.5)break;
    }
    if(($state['status']??'')==='running')reference_update_all_enqueue($pdo,$config);
    return $state;
}
function reference_update_all_pause(PDO $pdo,array $config,?int $actorId=null): array {
    $state=reference_update_all_state($pdo,$config);
    if(($state['status']??'')==='running'){
        if(!empty($state['current']))try{reference_pause($pdo,$config,(string)$state['current'],$actorId);}catch(Throwable){}
        $state['status']='paused';$state=reference_update_all_save($pdo,$config,$state);
        audit($pdo,$config,null,$actorId,'reference_update_all_paused','');
    }
    return $state;
}
function reference_update_all_cancel(PDO $pdo,array $config,?int $actorId=null): array {
    $state=reference_update_all_state($pdo,$config);
    if(in_array($state['status']??'',['running','paused'],true)){
        if(!empty($state['current']))try{reference_cancel($pdo,$config,(string)$state['current'],$actorId);}catch(Throwable){}
        $state['status']='cancelled';$state['current']=null;$state['finished_at']=jisshi_now();
        $state=reference_update_all_save($pdo,$config,$state);
        audit($pdo,$config,null,$actorId,'reference_update_all_cancelled','');
    }
    return $state;
}
function reference_update_all_payload(array $state): array {
    $total=max(1,count((array)($state['queue']??[])));$done=count((array)($state['results']??[]));
    $current=null;$currentFraction=0.0;
    if(!empty($state['current'])){
        $current=(string)$state['current'];
        $meta=reference_meta($current);
        if($meta&&isset($meta['progress_percent'])&&$meta['progress_percent']!==null)$currentFraction=max(0.0,min(1.0,(float)$meta['progress_percent']/100));
    }
    $percent=round(min(100,(($done+$currentFraction)/$total)*100),1);
    if(($state['status']??'')==='done')$percent=100.0;
    return ['status'=>$state['status']??'idle','source'=>$state['source']??null,'current'=>$current,'done'=>$done,'total'=>$total,
        'progress_percent'=>$percent,'results'=>$state['results']??[],'started_at'=>$state['started_at']??null,'finished_at'=>$state['finished_at']??null,'updated_at'=>$state['updated_at']??null];
}
function automation_settings(PDO $pdo,array $config): array {
    return [
        'nightly_enabled'=>setting($pdo,$config,'nightly_enabled')!=='0',
        'nightly_start'=>preg_match('/^\d{2}:\d{2}$/',(string)setting($pdo,$config,'nightly_start'))?setting($pdo,$config,'nightly_start'):'02:00',
        'nightly_end'=>preg_match('/^\d{2}:\d{2}$/',(string)setting($pdo,$config,'nightly_end'))?setting($pdo,$config,'nightly_end'):'05:00',
        'app_update_policy'=>in_array(setting($pdo,$config,'app_update_policy'),['notify','auto','off'],true)?setting($pdo,$config,'app_update_policy'):'notify',
        'cron_mode'=>setting($pdo,$config,'cron_mode')?:($config['cron_mode']??'none'),
    ];
}
function in_nightly_window(array $auto,?int $ts=null): bool {
    $now=date('H:i',$ts??time());$start=$auto['nightly_start'];$end=$auto['nightly_end'];
    if($start===$end)return true;
    return $start<$end?($now>=$start&&$now<$end):($now>=$start||$now<$end);
}
function nightly_automation(PDO $pdo,array $config,bool $viaCron): void {
    $auto=automation_settings($pdo,$config);
    if(!$viaCron||$auto['cron_mode']==='none'||!in_nightly_window($auto))return;
    $today=date('Y-m-d');
    if($auto['app_update_policy']!=='off'&&setting($pdo,$config,'nightly_app_check_date')!==$today){
        setting($pdo,$config,'nightly_app_check_date',$today);
        $exists=fetch_one($pdo,'SELECT id FROM '.table($config,'jobs').' WHERE type=\'app_update_check\' AND status IN (\'pending\',\'failed\') LIMIT 1');
        if(!$exists)execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['app_update_check',null,jisshi_now(),'pending',jisshi_now()]);
    }
    if($auto['nightly_enabled']&&setting($pdo,$config,'nightly_reference_date')!==$today){
        setting($pdo,$config,'nightly_reference_date',$today);
        reference_update_all_start($pdo,$config,null,'nightly');
    }
}
function reference_process_staging_chunk_locked(PDO $pdo,array $config,string $code,?int $actorId=null,int $maxRecords=10000,float $budgetSeconds=8): array {
    $definitions=reference_catalog_definitions();$definition=$definitions[$code]??null;if(!$definition)throw new \App\Exceptions\JisshiValidationException('Dataset di riferimento non riconosciuto.');
    $dir=reference_staging_dir();$metaFile=$dir.'/'.$code.'.meta.json';
    if(!is_file($metaFile))throw new \App\Exceptions\JisshiValidationException('Nessun aggiornamento in elaborazione. Seleziona Aggiorna.');
    $meta=json_decode((string)file_get_contents($metaFile),true);if(!is_array($meta))throw new \App\Exceptions\JisshiValidationException('Stato aggiornamento non valido. Seleziona Aggiorna per ripartire.');
    if(in_array($meta['phase']??'',['ready','paused','error','cancelled'],true))return $meta;
    $sourceFile=$dir.'/'.$code.'.source';$entriesFile=$dir.'/'.$code.'.entries.ndjson';
    if(!is_file($sourceFile))throw new \App\Exceptions\JisshiValidationException('Archivio temporaneo non disponibile. Seleziona Aggiorna per scaricarlo di nuovo.');
    $started=microtime(true);$count=(int)($meta['processed_records']??0);$offset=(int)($meta['source_offset']??0);$seen=[];
    if(is_file($entriesFile)){$existing=fopen($entriesFile,'rb');while(($line=fgets($existing))!==false){$entry=json_decode($line,true);if(!empty($entry['code']))$seen[$entry['code']]=true;}fclose($existing);}
    $out=fopen($entriesFile,'ab');$processedNow=0;$complete=true;
    foreach(reference_iterate_file($sourceFile,(string)$meta['chosen_format'],$definition,$offset) as [$entry,$nextOffset]){
        $offset=$nextOffset;
        if(!isset($seen[$entry['code']])){$seen[$entry['code']]=true;$entry['entry_hash']=reference_entry_hash($entry);fwrite($out,json_encode($entry,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n");$count++;}
        $processedNow++;
        if($processedNow>=$maxRecords||microtime(true)-$started>$budgetSeconds){$complete=false;break;}
        if($count>100000){fclose($out);throw new \App\Exceptions\JisshiValidationException('Snapshot troppo grande: massimo 100.000 voci.');}
    }
    fclose($out);
    $meta['processed_records']=$count;$meta['source_offset']=$offset;$meta['parse_seconds']=round((float)($meta['parse_seconds']??0)+microtime(true)-$started,3);
    $meta['started_at']=$meta['started_at']??jisshi_now();$meta['updated_at']=jisshi_now();
    $meta['progress_percent']=!empty($meta['size'])&&$offset>0?min(99.0,round($offset/(int)$meta['size']*100,1)):null;
    $current=reference_meta($code);
    if(!empty($current['cancel_requested'])){
        foreach(['.source','.source.part','.entries.ndjson','.meta.json'] as $suffix)@unlink($dir.'/'.$code.$suffix);
        $status=reference_update_status($pdo,$config);$status[$code]=array_merge($status[$code]??[],['state'=>'cancelled','phase'=>'cancelled','error'=>null,'last_checked_at'=>jisshi_now()]);save_reference_update_status($pdo,$config,$status);
        return ['code'=>$code,'phase'=>'cancelled','processed_records'=>$count];
    }
    if(!$complete){
        $meta['phase']=(($current['phase']??'')==='paused')?'paused':'processing';
        reference_save_meta($pdo,$config,$meta,$meta['phase']);
        return $meta;
    }
    $meta['progress_percent']=100.0;
    if($count<1)throw new \App\Exceptions\JisshiValidationException('Nessuna voce valida nello snapshot: verifica dataset, formato e schema.');
    $installed=reference_installed_source($pdo,$config,$code);$current=[];
    if($installed)foreach(fetch_all($pdo,'SELECT code,entry_hash,name,parent_code,level_code,school_type,municipality,municipality_code,province,region,address,postal_code,study_track,is_primary_site FROM '.table($config,'reference_entries').' WHERE source_id=?',[(int)$installed['id']]) as $row)$current[$row['code']]=$row['entry_hash']?:reference_entry_hash($row);
    $new=0;$changed=0;$unchanged=0;$handle=fopen($entriesFile,'rb');
    while(($line=fgets($handle))!==false){$entry=json_decode($line,true);if(!isset($current[$entry['code']]))$new++;elseif($current[$entry['code']]!==$entry['entry_hash'])$changed++;else $unchanged++;}
    fclose($handle);
    $meta['phase']='ready';$meta['diff']=['installed_version'=>$installed['version']??null,'entries'=>$count,'new'=>$new,'changed'=>$changed,'unchanged'=>$unchanged,'removed'=>count(array_diff_key($current,$seen))];
    $meta['compact_size']=filesize($entriesFile);$meta['staged_at']=jisshi_now();
    $meta['verification']='Formato '.$meta['chosen_format'].' scelto; download streaming'.(!empty($meta['compressed'])?' compresso':'').', origine HTTPS, licenza IODL 2.0, schema e checksum verificati. '.$meta['fallback_reason'];
    reference_save_meta($pdo,$config,$meta,'staged');
    audit($pdo,$config,null,$actorId,'reference_update_staged',$code.':'.$meta['version'].':'.$meta['chosen_format'].':'.$count);
    return $meta;
}
function reference_stage_update(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $definitions=reference_catalog_definitions();if(!isset($definitions[$code]))throw new \App\Exceptions\JisshiValidationException('Dataset di riferimento non riconosciuto.');
    $definition=$definitions[$code];reference_cleanup_staging();
    $dir=reference_staging_dir();$metaFile=$dir.'/'.$code.'.meta.json';
    if(is_file($metaFile)){
        $existing=json_decode((string)file_get_contents($metaFile),true);
        if(is_array($existing)&&($existing['phase']??'')==='processing')return reference_process_loop($pdo,$config,$code,$actorId,18);
        if(is_array($existing)&&in_array($existing['phase']??'',['ready','paused','error'],true))return $existing;
    }
    $candidates=reference_discover_candidates($definition);$errors=[];$status=reference_update_status($pdo,$config);$previous=$status[$code]??[];
    foreach($candidates as $candidate){
        try{
            $limit=$candidate['format']==='JSON'?90*1024*1024:($candidate['format']==='XML'?130*1024*1024:30*1024*1024);
            $sameVersion=($previous['version']??null)===$candidate['version']&&($previous['chosen_format']??$previous['format']??null)===$candidate['format'];
            $download=reference_download_to_file($candidate['download_url'],$dir.'/'.$code.'.source',$limit,$sameVersion?($previous['etag']??null):null,$sameVersion?($previous['last_modified']??null):null);
            if(!empty($download['not_modified']))throw new \App\Exceptions\JisshiValidationException('Dataset già aggiornato secondo ETag/Last-Modified ufficiali.');
            $fallbackReason=$candidate['format']==='JSON'?'JSON ufficiale disponibile e preferito.':'Fallback '.$candidate['format'].' perché JSON non disponibile o non valido'.($errors?' ('.implode(' ',$errors).')':'.');
            $meta=array_merge($candidate,['code'=>$code,'name'=>$definition['name'],'purpose'=>$definition['purpose'],'catalog_url'=>$definition['catalog_url'],'preferred_format'=>'JSON','chosen_format'=>$candidate['format'],'fallback_reason'=>$fallbackReason,'checksum'=>$download['checksum'],'etag'=>$download['etag'],'last_modified'=>$download['last_modified'],'size'=>$download['size'],'transfer_size'=>$download['transfer_size'],'compressed'=>$download['compressed'],'resumed'=>$download['resumed'],'download_seconds'=>$download['seconds'],'phase'=>'processing','processed_records'=>0,'source_offset'=>0,'parse_seconds'=>0]);
            @unlink($dir.'/'.$code.'.entries.ndjson');
            $meta['started_at']=jisshi_now();$meta['updated_at']=jisshi_now();$meta['progress_percent']=0.0;
            file_put_contents($metaFile,json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);
            $first=reference_process_staging_chunk($pdo,$config,$code,$actorId);
            return ($first['phase']??'')==='processing'?reference_process_loop($pdo,$config,$code,$actorId,18):$first;
        }catch(Throwable $e){$errors[]=$candidate['format'].': '.$e->getMessage();@unlink($dir.'/'.$code.'.source');@unlink($metaFile);}
    }
    throw new \App\Exceptions\JisshiValidationException('Aggiornamento '.$definition['name'].' non riuscito. '.implode(' ',$errors).' Nessun dato è stato applicato.');
}
function reference_apply_staged(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $definitions=reference_catalog_definitions();if(!isset($definitions[$code]))throw new \App\Exceptions\JisshiValidationException('Dataset di riferimento non riconosciuto.');
    $definition=$definitions[$code];$dir=reference_staging_dir();$metaFile=$dir.'/'.$code.'.meta.json';$entriesFile=$dir.'/'.$code.'.entries.ndjson';
    if(!is_file($metaFile)||!is_file($entriesFile))throw new \App\Exceptions\JisshiValidationException('Nessun aggiornamento preparato. Seleziona Aggiorna.');
    $meta=json_decode((string)file_get_contents($metaFile),true);
    if(!is_array($meta)||($meta['phase']??'')!=='ready')throw new \App\Exceptions\JisshiValidationException('Elaborazione non completata: attendi il completamento automatico oppure usa Pausa, Annulla o Riprova.');
    $installed=reference_installed_source($pdo,$config,$code);$current=[];
    if($installed)foreach(fetch_all($pdo,'SELECT code,entry_hash FROM '.table($config,'reference_entries').' WHERE source_id=?',[(int)$installed['id']]) as $row)$current[$row['code']]=$row['entry_hash'];
    $pdo->beginTransaction();
    try{
        execute_sql($pdo,'INSERT INTO '.table($config,'reference_sources').' (code,name,source_url,license,version,data_date,checksum,status,format,etag,last_modified,record_count,imported_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),source_url=VALUES(source_url),license=VALUES(license),data_date=VALUES(data_date),checksum=VALUES(checksum),status=\'staging\',format=VALUES(format),etag=VALUES(etag),last_modified=VALUES(last_modified),record_count=VALUES(record_count),imported_by=VALUES(imported_by)',
            [$code,$definition['name'],$meta['download_url'],$meta['license'],$meta['version'],$meta['data_date'],$meta['checksum'],'staging',$meta['chosen_format'],$meta['etag']??null,$meta['last_modified']??null,(int)$meta['diff']['entries'],$actorId,jisshi_now()]);
        $source=fetch_one($pdo,'SELECT id FROM '.table($config,'reference_sources').' WHERE code=? AND version=?',[$code,$meta['version']]);$sourceId=(int)$source['id'];
        if($installed&&(int)$installed['id']!==$sourceId){
            execute_sql($pdo,'DELETE FROM '.table($config,'reference_entries').' WHERE source_id=?',[$sourceId]);
            execute_sql($pdo,'INSERT INTO '.table($config,'reference_entries').' (source_id,entry_type,code,name,parent_code,level_code,school_type,municipality,municipality_code,province,region,address,postal_code,study_track,is_primary_site,entry_hash,metadata,search_name,status) SELECT ?,entry_type,code,name,parent_code,level_code,school_type,municipality,municipality_code,province,region,address,postal_code,study_track,is_primary_site,entry_hash,metadata,search_name,status FROM '.table($config,'reference_entries').' WHERE source_id=?',[$sourceId,(int)$installed['id']]);
        }
        $stmt=$pdo->prepare('INSERT INTO '.table($config,'reference_entries').' (source_id,entry_type,code,name,parent_code,level_code,school_type,municipality,municipality_code,province,region,address,postal_code,study_track,is_primary_site,entry_hash,metadata,search_name,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),parent_code=VALUES(parent_code),level_code=VALUES(level_code),school_type=VALUES(school_type),municipality=VALUES(municipality),municipality_code=VALUES(municipality_code),province=VALUES(province),region=VALUES(region),address=VALUES(address),postal_code=VALUES(postal_code),study_track=VALUES(study_track),is_primary_site=VALUES(is_primary_site),entry_hash=VALUES(entry_hash),metadata=VALUES(metadata),search_name=VALUES(search_name),status=\'active\'');
        $seen=[];$handle=fopen($entriesFile,'rb');$applied=0;
        while(($line=fgets($handle))!==false){
            $entry=json_decode($line,true);if(!is_array($entry))continue;$seen[$entry['code']]=true;
            if(isset($current[$entry['code']])&&$current[$entry['code']]===$entry['entry_hash']&&$installed&&(int)$installed['id']!==$sourceId)continue;
            $stmt->execute([$sourceId,$definition['entry_type'],$entry['code'],$entry['name'],$entry['parent_code'],$entry['level_code'],$entry['school_type'],$entry['municipality'],$entry['municipality_code']??null,$entry['province'],$entry['region'],$entry['address']??null,$entry['postal_code']??null,$entry['study_track']??null,(int)($entry['is_primary_site']??0),$entry['entry_hash'],json_encode($entry['metadata'],JSON_UNESCAPED_UNICODE),normalize_search($entry['code'].' '.$entry['name'].' '.$entry['municipality'].' '.$entry['province'].' '.$entry['region']),'active']);$applied++;
        }
        fclose($handle);
        $removed=array_diff_key($current,$seen);
        foreach(array_chunk(array_keys($removed),500) as $chunk){$placeholders=implode(',',array_fill(0,count($chunk),'?'));execute_sql($pdo,'DELETE FROM '.table($config,'reference_entries').' WHERE source_id=? AND code IN ('.$placeholders.')',array_merge([$sourceId],$chunk));}
        execute_sql($pdo,'UPDATE '.table($config,'reference_sources').' SET status=\'archived\' WHERE code=? AND status=\'active\' AND id<>?',[$code,$sourceId]);
        execute_sql($pdo,'UPDATE '.table($config,'reference_sources').' SET status=\'active\' WHERE id=?',[$sourceId]);
        audit($pdo,$config,null,$actorId,'reference_update_applied',$code.':'.$meta['version'].':'.$meta['diff']['entries'].':delta'.$applied);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    @unlink($dir.'/'.$code.'.source');@unlink($entriesFile);@unlink($metaFile);
    $status=reference_update_status($pdo,$config);$status[$code]=array_merge($status[$code]??[],$meta,['state'=>'current','installed_version'=>$meta['version'],'installed_at'=>jisshi_now(),'last_checked_at'=>jisshi_now()]);save_reference_update_status($pdo,$config,$status);
    return $meta+['entries'=>(int)$meta['diff']['entries']];
}
function reference_rollback(PDO $pdo,array $config,string $code,?int $actorId=null): array {
    $previous=fetch_one($pdo,'SELECT * FROM '.table($config,'reference_sources').' WHERE code=? AND status=\'archived\' ORDER BY created_at DESC,id DESC LIMIT 1',[$code]);
    if(!$previous)throw new \App\Exceptions\JisshiValidationException('Nessuna versione precedente disponibile per il rollback.');
    $pdo->beginTransaction();
    execute_sql($pdo,'UPDATE '.table($config,'reference_sources').' SET status=\'archived\' WHERE code=? AND status=\'active\'',[$code]);
    execute_sql($pdo,'UPDATE '.table($config,'reference_sources').' SET status=\'active\' WHERE id=?',[(int)$previous['id']]);
    audit($pdo,$config,null,$actorId,'reference_update_rollback',$code.':'.$previous['version']);$pdo->commit();
    $status=reference_update_status($pdo,$config);$status[$code]=array_merge($status[$code]??[],['state'=>'rolled_back','installed_version'=>$previous['version'],'installed_at'=>jisshi_now()]);save_reference_update_status($pdo,$config,$status);
    return $previous;
}
function reference_check_updates(PDO $pdo,array $config,?int $actorId=null,bool $applyAuto=false): array {
    $mode=reference_update_mode($pdo,$config);if($mode==='off')return ['checked'=>0,'available'=>0,'applied'=>0,'errors'=>[]];
    $status=reference_update_status($pdo,$config);$available=0;$applied=0;$errors=[];
    foreach(reference_catalog_definitions() as $code=>$definition){
        try{
            $latest=reference_discover_latest($definition);$installed=reference_installed_source($pdo,$config,$code);
            $isAvailable=!$installed||version_compare((string)$latest['version'],(string)$installed['version'],'>')||($latest['data_date']??'')>($installed['data_date']??'');
            $status[$code]=array_merge($status[$code]??[],$latest,['name'=>$definition['name'],'purpose'=>$definition['purpose'],'catalog_url'=>$definition['catalog_url'],'installed_version'=>$installed['version']??null,'installed_data_date'=>$installed['data_date']??null,'state'=>$isAvailable?'available':'current','last_checked_at'=>jisshi_now(),'verification'=>'Catalogo ufficiale e licenza IODL 2.0 verificati; JSON preferito, fallback CSV/XML se JSON assente o non valido']);
            if($isAvailable)$available++;
            save_reference_update_status($pdo,$config,$status);
            if($isAvailable && ($mode==='auto'||$applyAuto)){$meta=reference_stage_update($pdo,$config,$code,$actorId);if(($meta['phase']??'')==='ready'){reference_apply_staged($pdo,$config,$code,$actorId);$applied++;}else reference_enqueue_process($pdo,$config,$code);$status=reference_update_status($pdo,$config);}
        }catch(Throwable $e){$errors[$code]=$e->getMessage();$status[$code]=array_merge($status[$code]??[],['state'=>'error','error'=>$e->getMessage(),'last_checked_at'=>jisshi_now()]);save_reference_update_status($pdo,$config,$status);}
    }
    setting($pdo,$config,'reference_last_check',jisshi_now());
    audit($pdo,$config,null,$actorId,'reference_updates_checked',$available.'/'.$applied);
    return ['checked'=>count(reference_catalog_definitions()),'available'=>$available,'applied'=>$applied,'errors'=>$errors];
}
function reference_schedule_check(PDO $pdo,array $config): void {
    if(reference_update_mode($pdo,$config)==='off')return;
    $last=setting($pdo,$config,'reference_last_check');
    if($last && strtotime($last)>time()-7*86400)return;
    $existing=fetch_one($pdo,'SELECT id FROM '.table($config,'jobs').' WHERE type=\'reference_check\' AND status IN (\'pending\',\'failed\') AND run_at<=? LIMIT 1',[jisshi_now()]);
    if(!$existing)execute_sql($pdo,'INSERT INTO '.table($config,'jobs').' (type,payload,run_at,status,created_at) VALUES (?,?,?,?,?)',['reference_check',json_encode(['source'=>'maintenance']),jisshi_now(),'pending',jisshi_now()]);
}

function school_presets(): array {
    return [
        'nido'=>['label'=>'Nido / sezione primavera','years'=>3,'sections'=>['A'],'subjects'=>['Attività educative'],'workflow'=>'early_childhood'],
        'infanzia'=>['label'=>'Scuola dell’infanzia','years'=>3,'sections'=>['A'],'subjects'=>['Campi di esperienza'],'workflow'=>'early_childhood'],
        'primaria'=>['label'=>'Scuola primaria','years'=>5,'sections'=>['A','B'],'subjects'=>['Italiano','Matematica','Inglese','Storia','Geografia','Scienze','Tecnologia','Arte e immagine','Musica','Educazione fisica','Educazione civica'],'workflow'=>'primary'],
        'secondaria_1'=>['label'=>'Secondaria di primo grado','years'=>3,'sections'=>['A','B'],'subjects'=>['Italiano','Matematica','Inglese','Seconda lingua','Storia','Geografia','Scienze','Tecnologia','Arte e immagine','Musica','Educazione fisica','Educazione civica'],'workflow'=>'lower_secondary'],
        'secondaria_2'=>['label'=>'Secondaria di secondo grado','years'=>5,'sections'=>['A','B'],'subjects'=>['Italiano','Matematica','Inglese','Storia','Scienze','Educazione civica'],'workflow'=>'upper_secondary'],
        'cpia'=>['label'=>'CPIA / educazione adulti','years'=>3,'sections'=>['A'],'subjects'=>['Italiano','Matematica','Inglese','Cittadinanza'],'workflow'=>'adult'],
        'iefp'=>['label'=>'IeFP','years'=>4,'sections'=>['A'],'subjects'=>['Italiano','Matematica','Inglese','Competenze professionali'],'workflow'=>'vocational'],
        'afam'=>['label'=>'AFAM','years'=>3,'sections'=>['A'],'subjects'=>['Discipline artistiche'],'workflow'=>'higher'],
        'altro'=>['label'=>'Altro percorso','years'=>5,'sections'=>['A'],'subjects'=>[],'workflow'=>'standard'],
    ];
}
function study_tracks(): array {
    return [
        ['code'=>'LI01','name'=>'Liceo classico','level_code'=>'secondaria_2'],['code'=>'LI02','name'=>'Liceo scientifico','level_code'=>'secondaria_2'],
        ['code'=>'LI03','name'=>'Liceo linguistico','level_code'=>'secondaria_2'],['code'=>'LI04','name'=>'Liceo delle scienze umane','level_code'=>'secondaria_2'],
        ['code'=>'LI05','name'=>'Liceo artistico','level_code'=>'secondaria_2'],['code'=>'LI06','name'=>'Liceo musicale e coreutico','level_code'=>'secondaria_2'],
        ['code'=>'IT01','name'=>'Istituto tecnico economico','level_code'=>'secondaria_2'],['code'=>'IT02','name'=>'Istituto tecnico tecnologico','level_code'=>'secondaria_2'],
        ['code'=>'IP01','name'=>'Istituto professionale','level_code'=>'secondaria_2'],['code'=>'IEFP','name'=>'Istruzione e formazione professionale','level_code'=>'iefp'],
        ['code'=>'CPIA1','name'=>'CPIA primo livello','level_code'=>'cpia'],['code'=>'CPIA2','name'=>'CPIA secondo livello','level_code'=>'cpia'],
    ];
}
function normalize_reference_code(string $code): string { return preg_replace('/[^A-Z0-9]/','',strtoupper(trim($code))); }
function reference_lookup(PDO $pdo,array $config,string $code,string $type='school'): ?array {
    $code=normalize_reference_code($code);if($code==='')return null;
    return fetch_one($pdo,'SELECT e.*,s.name source_name,s.version source_version,s.data_date,s.license,s.checksum FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE e.entry_type=? AND (e.code=? OR e.parent_code=?) AND e.status=\'active\' AND s.status=\'active\' ORDER BY (e.code=?) DESC,e.is_primary_site DESC,s.created_at DESC LIMIT 1',[$type,$code,$code,$code]);
}
function reference_lookup_message(PDO $pdo,array $config,string $code,?array $lookup): string {
    if($lookup)return '';
    $active=(int)(fetch_one($pdo,'SELECT COUNT(*) c FROM '.table($config,'reference_entries').' e JOIN '.table($config,'reference_sources').' s ON s.id=e.source_id WHERE e.entry_type=\'school\' AND e.status=\'active\' AND s.status=\'active\'')['c']??0);
    return $active===0?'Riferimenti ministeriali non ancora importati: aggiorna le fonti da Piattaforma → Riferimenti oppure prosegui con inserimento manuale.':'Codice '.normalize_reference_code($code).' non trovato nei riferimenti ministeriali importati: verifica il codice oppure prosegui con inserimento manuale.';
}
function level_from_reference(?array $entry,string $fallback='primaria'): string {
    if(!$entry)return $fallback;
    if(!empty($entry['level_code']) && isset(school_presets()[$entry['level_code']]))return $entry['level_code'];
    $text=normalize_search(($entry['name']??'').' '.($entry['metadata']??''));
    if(str_contains($text,'infanzia'))return 'infanzia';
    if(str_contains($text,'primaria'))return 'primaria';
    if(str_contains($text,'primo grado')||str_contains($text,'media'))return 'secondaria_1';
    if(str_contains($text,'secondo grado')||str_contains($text,'liceo')||str_contains($text,'tecnico')||str_contains($text,'professionale'))return 'secondaria_2';
    if(str_contains($text,'cpia'))return 'cpia';
    return $fallback;
}
function apply_school_preset(PDO $pdo,array $config,int $tenantId,int $campusId,int $yearId,string $levelCode,string $schoolType,array $sections,?string $trackCode,?string $trackName,?int $capacity,bool $generateClasses,bool $generateSubjects,?string $sourceCode=null): array {
    $presets=school_presets();if(!isset($presets[$levelCode]))throw new \App\Exceptions\JisshiValidationException('Ordine di scuola non valido.');
    $preset=$presets[$levelCode];
    $sections=array_values(array_unique(array_filter(array_map(fn($v)=>strtoupper(trim((string)$v)),$sections),fn($v)=>preg_match('/^[A-Z]$/',$v))));
    if(!$sections)$sections=$preset['sections'];
    execute_sql($pdo,'INSERT INTO '.table($config,'school_profiles').' (tenant_id,campus_id,level_code,school_type,years_count,sections,study_track_code,study_track_name,default_capacity,workflow,source_reference_code,inherited_from,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE school_type=VALUES(school_type),years_count=VALUES(years_count),sections=VALUES(sections),study_track_name=VALUES(study_track_name),default_capacity=VALUES(default_capacity),workflow=VALUES(workflow),source_reference_code=VALUES(source_reference_code),status=\'active\',updated_at=VALUES(updated_at)',
        [$tenantId,$campusId,$levelCode,$schoolType,$preset['years'],implode(',',$sections),$trackCode,$trackName,$capacity,$preset['workflow'],$sourceCode,'preset','active',jisshi_now(),jisshi_now()]);
    $createdClasses=0;$existingClasses=0;$createdSubjects=0;
    if($generateSubjects){
        foreach($preset['subjects'] as $subject){
            $code=strtoupper(substr(normalize_search($subject),0,12));
            if(!fetch_one($pdo,'SELECT id FROM '.table($config,'subjects').' WHERE tenant_id=? AND name=?',[$tenantId,$subject])){
                execute_sql($pdo,'INSERT INTO '.table($config,'subjects').' (tenant_id,code,name,level_code,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',[$tenantId,$code,$subject,$levelCode,'active',jisshi_now(),jisshi_now()]);$createdSubjects++;
            }
        }
    }
    if($generateClasses){
        for($grade=1;$grade<=$preset['years'];$grade++){
            foreach($sections as $section){
                $name=$grade.'ª '.$section;
                $existingClass=fetch_one($pdo,'SELECT id FROM '.table($config,'classes').' WHERE tenant_id=? AND name=? AND (academic_year_id=? OR academic_year_id IS NULL) AND (campus_id=? OR campus_id IS NULL) ORDER BY id LIMIT 1',[$tenantId,$name,$yearId,$campusId]);
                if($existingClass){execute_sql($pdo,'UPDATE '.table($config,'classes').' SET campus_id=?,academic_year_id=?,level=?,section=?,level_code=?,grade_year=?,study_track_code=?,study_track_name=?,capacity=COALESCE(capacity,?),search_name=?,updated_at=? WHERE tenant_id=? AND id=?',[$campusId,$yearId,$preset['label'],$section,$levelCode,$grade,$trackCode,$trackName,$capacity,normalize_search($name.' '.$preset['label'].' '.($trackName??'')),jisshi_now(),$tenantId,(int)$existingClass['id']]);$existingClasses++;continue;}
                execute_sql($pdo,'INSERT INTO '.table($config,'classes').' (tenant_id,campus_id,academic_year_id,code,name,level,section,group_type,level_code,grade_year,study_track_code,study_track_name,status,capacity,search_name,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$tenantId,$campusId,$yearId,$grade.$section,$name,$preset['label'],$section,'class',$levelCode,$grade,$trackCode,$trackName,'active',$capacity,normalize_search($name.' '.$preset['label'].' '.($trackName??'')),jisshi_now(),jisshi_now()]);$createdClasses++;
            }
        }
    }
    return ['classes_created'=>$createdClasses,'classes_existing'=>$existingClasses,'subjects_created'=>$createdSubjects,'years'=>$preset['years'],'sections'=>$sections];
}
function section_toggles(array $selected=[]): string {
    $html='<fieldset class="full"><legend>Sezioni</legend><div class="section-toggles">';
    foreach(range('A','Z') as $letter)$html.='<label class="toggle-chip"><input type="checkbox" name="sections[]" value="'.$letter.'"'.(in_array($letter,$selected,true)?' checked':'').'><span>'.$letter.'</span></label>';
    return $html.'</div><span class="field-help">Seleziona una o più sezioni A–Z: le classi vengono generate per ogni anno del percorso, senza duplicati. Sezioni speciali o numeriche restano gestibili come eccezione dalla scheda classe.</span></fieldset>';
}
function track_options(string $selected=''): string {
    $html='<option value="">Nessun indirizzo specifico</option>';
    foreach(study_tracks() as $track)$html.='<option value="'.h($track['code']).'" data-level="'.h($track['level_code']).'"'.($track['code']===$selected?' selected':'').'>'.h($track['code'].' · '.$track['name']).'</option>';
    return $html;
}

