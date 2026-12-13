<?php
require dirname(__DIR__).'/app/bootstrap.php'; require_login(); verify_csrf();
header('Content-Type: application/json; charset=utf-8');
$client=null;
function wizard_client($pdo,$config,$rid,&$router){
    $st=$pdo->prepare('SELECT * FROM routers WHERE id=?'); $st->execute([$rid]); $router=$st->fetch();
    if(!$router) throw new Exception('Routeur introuvable.');
    $key=hash('sha256',$config['app']['name'].'|'.ROOT,true);
    $raw=base64_decode($router['password_enc'],true);
    if(!$raw || strlen($raw)<17) throw new Exception('Identifiants API illisibles. Reconnecte le routeur.');
    $pass=openssl_decrypt(substr($raw,16),'AES-256-CBC',$key,OPENSSL_RAW_DATA,substr($raw,0,16));
    if($pass===false) throw new Exception('Déchiffrement impossible. Reconnecte le routeur.');
    $c=new RouterOSClient($router['ip_address'],(int)$router['api_port'],15,(bool)$router['use_tls']);
    $c->login($router['username'],$pass); return $c;
}
try {
    $rid=(int)($_POST['router_id']??0); $action=(string)($_POST['action']??'analyze');
    $router=null; $client=wizard_client($pdo,$config,$rid,$router);
    if($action==='backup') {
        $identity=$client->command('/system/identity/print');
        $identityRow=(isset($identity[0]) && is_array($identity[0]))?$identity[0]:[];
        $safe=preg_replace('/[^A-Za-z0-9_-]/','-',($identityRow['name']??'mikrotik'));
        $filename='laetitia-before-config-'.strtolower($safe).'-'.date('Ymd-His');
        $client->command('/system/backup/save',['=name='.$filename]);
        $files=$client->command('/file/print'); $found=false;
        foreach($files as $f) if(($f['name']??'')===$filename.'.backup') {$found=true;break;}
        if(!$found) throw new Exception('La commande de sauvegarde a été envoyée, mais le fichier .backup n’a pas été retrouvé. Aucune configuration réseau n’a été modifiée.');
        $pdo->prepare('INSERT INTO audit_logs(admin_id,action,details) VALUES(?,?,?)')->execute([$_SESSION['admin_id'],'network.wizard.backup','Sauvegarde vérifiée : '.$filename.'.backup sur '.$router['ip_address']]);
        echo json_encode(['ok'=>true,'backup'=>['name'=>$filename.'.backup','verified'=>true],'message'=>'Sauvegarde créée et vérifiée sur le MikroTik.']);
    } elseif($action==='analyze') {
        $read=function($path) use($client){ try{return $client->command($path);}catch(Throwable $e){return ['__error'=>$e->getMessage()];} };
        $identity=$read('/system/identity/print'); $resource=$read('/system/resource/print');
        $identityRow=(isset($identity[0]) && is_array($identity[0]))?$identity[0]:[];
        $resourceRow=(isset($resource[0]) && is_array($resource[0]))?$resource[0]:[];
        $interfaces=$read('/interface/print'); $deviceMode=$read('/system/device-mode/print'); $wifi=$read('/interface/wifi/print');
        if(isset($wifi['__error'])) $wifi=$read('/interface/wireless/print');
        $bridges=$read('/interface/bridge/print'); $ports=$read('/interface/bridge/port/print');
        $addresses=$read('/ip/address/print'); $routes=$read('/ip/route/print');
        $dhcp=$read('/ip/dhcp-server/print'); $pools=$read('/ip/pool/print');
        $hotspots=$read('/ip/hotspot/print'); $nat=$read('/ip/firewall/nat/print'); $filters=$read('/ip/firewall/filter/print');
        $warnings=[]; $errors=[];
        foreach(['interfaces'=>$interfaces,'device_mode'=>$deviceMode,'wifi'=>$wifi,'bridges'=>$bridges,'bridge_ports'=>$ports,'addresses'=>$addresses,'routes'=>$routes,'dhcp'=>$dhcp,'pools'=>$pools,'hotspots'=>$hotspots,'nat'=>$nat,'firewall'=>$filters] as $k=>$v) if(isset($v['__error'])) {$errors[$k]=$v['__error'];}
        $activeRoutes=[]; foreach((array)$routes as $r) if(!isset($r['__error']) && (($r['dst-address']??'')==='0.0.0.0/0') && (($r['disabled']??'false')!=='true') && (($r['active']??'false')==='true')) $activeRoutes[]=$r;
        $wan=[]; foreach((array)$interfaces as $i) if(!isset($i['__error']) && (($i['name']??'')==='ether1')) $wan[]=$i;
        $activeDhcp=[]; foreach((array)$dhcp as $d) {
            if(isset($d['__error']) || (($d['disabled']??'false')==='true') || (($d['invalid']??'false')==='true')) continue;
            if(isset($d['running']) && !in_array(strtolower((string)$d['running']),['true','yes','1'],true)) continue;
            $activeDhcp[]=$d;
        }
        $deviceModeRow=(isset($deviceMode[0]) && is_array($deviceMode[0]))?$deviceMode[0]:[];
        $dmMode=strtolower((string)($deviceModeRow['mode']??''));
        $hotspotValue=strtolower((string)($deviceModeRow['hotspot']??''));
        $flaggedValue=strtolower((string)($deviceModeRow['flagged']??''));
        $dmKnown=($dmMode!=='' || $hotspotValue!=='');
        $hotspotExplicitlyOff=in_array($hotspotValue,['no','false','0'],true) || in_array($dmMode,['home','basic'],true);
        $hotspotFlagged=in_array($flaggedValue,['yes','true','1'],true);
        $hotspotAllowed=$dmKnown && !$hotspotExplicitlyOff && !$hotspotFlagged;
        if(!$activeRoutes) $warnings[]='Aucune route par défaut active n’a été confirmée : ne pas activer Internet/Hotspot avant vérification de la passerelle.';
        if(!$activeDhcp) $warnings[]='Aucun serveur DHCP opérationnel confirmé : vérifier son état running/invalid, son interface, le pool et le réseau DHCP avant activation.';
        if(!$hotspotAllowed) $warnings[]='Device Mode bloque le Hotspot (hotspot=no ou routeur flagged). Une validation physique sur le routeur sera nécessaire ; l’application ne peut pas confirmer ce changement à distance.';
        if(!$hotspots || isset($hotspots['__error'])) $warnings[]='La présence du Hotspot n’est pas confirmée.';
        if(!$nat || isset($nat['__error'])) $warnings[]='La règle NAT n’est pas confirmée : vérifier le partage Internet avant d’activer le Hotspot.';
        if(!$wifi || isset($wifi['__error'])) $warnings[]='La configuration Wi-Fi n’a pas pu être lue.';
        $pdo->prepare('INSERT INTO audit_logs(admin_id,action,details) VALUES(?,?,?)')->execute([$_SESSION['admin_id'],'network.wizard.analysis','Analyse séquentielle en lecture seule sur '.$router['ip_address']]);
        echo json_encode(['ok'=>true,'router'=>['id'=>$rid,'name'=>$identityRow['name']??$router['name'],'ip'=>$router['ip_address'],'model'=>$resourceRow['board-name']??$router['model'],'version'=>$resourceRow['version']??$router['ros_version']],
          'counts'=>['interfaces'=>isset($interfaces['__error'])?0:count($interfaces),'wifi'=>isset($wifi['__error'])?0:count($wifi),'bridges'=>isset($bridges['__error'])?0:count($bridges),'bridge_ports'=>isset($ports['__error'])?0:count($ports),'addresses'=>isset($addresses['__error'])?0:count($addresses),'routes'=>count($activeRoutes),'dhcp'=>count($activeDhcp),'hotspots'=>isset($hotspots['__error'])?0:count($hotspots),'nat'=>isset($nat['__error'])?0:count($nat)],
          'device_mode'=>['mode'=>$deviceModeRow['mode']??'inconnu','hotspot_allowed'=>$hotspotAllowed,'flagged'=>$hotspotFlagged,'hotspot_value'=>$deviceModeRow['hotspot']??'non communiqué'],'readiness'=>['wan_interface_detected'=>count($wan)>0,'default_route'=>count($activeRoutes)>0,'dhcp_active'=>count($activeDhcp)>0,'hotspot_allowed'=>$hotspotAllowed,'backup_required'=>true,'configuration_allowed'=>false],
          'warnings'=>$warnings,'read_errors'=>$errors,'message'=>'Analyse terminée en lecture seule. Aucune configuration réseau n’a été modifiée.']);
    } else throw new Exception('Action non autorisée.');
} catch(Throwable $e) { http_response_code(400); log_event('Assistant configuration automatique : '.$e->getMessage()); echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
finally { if($client) $client->close(); }
