<?php
require dirname(__DIR__).'/app/bootstrap.php'; require_login(); verify_csrf();
header('Content-Type: application/json; charset=utf-8');
$client=null;
try {
    $rid=(int)($_POST['router_id']??0);
    $st=$pdo->prepare('SELECT * FROM routers WHERE id=?'); $st->execute([$rid]); $router=$st->fetch();
    if(!$router) throw new Exception('Routeur introuvable.');
    $key=hash('sha256',$config['app']['name'].'|'.ROOT,true);
    $raw=base64_decode($router['password_enc'],true);
    if(!$raw || strlen($raw)<17) throw new Exception('Identifiants API illisibles. Reconnecte le routeur.');
    $pass=openssl_decrypt(substr($raw,16),'AES-256-CBC',$key,OPENSSL_RAW_DATA,substr($raw,0,16));
    if($pass===false) throw new Exception('Déchiffrement impossible. Reconnecte le routeur.');
    $client=new RouterOSClient($router['ip_address'],(int)$router['api_port'],15,(bool)$router['use_tls']);
    $client->login($router['username'],$pass);
    $identity=$client->command('/system/identity/print')[0]??[];
    $resource=$client->command('/system/resource/print')[0]??[];
    $interfaces=$client->command('/interface/print');
    $bridgePorts=[]; try{$bridgePorts=$client->command('/interface/bridge/port/print');}catch(Throwable $e){}
    $addresses=[]; try{$addresses=$client->command('/ip/address/print');}catch(Throwable $e){}
    $dhcp=[]; try{$dhcp=$client->command('/ip/dhcp-server/print');}catch(Throwable $e){}
    $hotspots=[]; try{$hotspots=$client->command('/ip/hotspot/print');}catch(Throwable $e){}
    $wifiNew=[]; $wifiNewError=''; try{$wifiNew=$client->command('/interface/wifi/print');}catch(Throwable $e){$wifiNewError=$e->getMessage();}
    $wifiOld=[]; $wifiOldError=''; try{$wifiOld=$client->command('/interface/wireless/print');}catch(Throwable $e){$wifiOldError=$e->getMessage();}
    $wifi=[];
    foreach($wifiNew as $w){$wifi[]=['source'=>'wifi','name'=>$w['name']??'wifi','type'=>'WiFi RouterOS','disabled'=>($w['disabled']??'false')==='true','running'=>($w['running']??'false')==='true','ssid'=>$w['configuration.ssid']??$w['ssid']??'','mode'=>$w['configuration.mode']??$w['mode']??''];}
    foreach($wifiOld as $w){$wifi[]=['source'=>'wireless','name'=>$w['name']??'wlan','type'=>'Wireless legacy','disabled'=>($w['disabled']??'false')==='true','running'=>($w['running']??'false')==='true','ssid'=>$w['ssid']??'','mode'=>$w['mode']??''];}
    $ifRows=[];
    foreach($interfaces as $it){$ifRows[]=['name'=>$it['name']??'—','type'=>$it['type']??'—','running'=>($it['running']??'false')==='true','disabled'=>($it['disabled']??'false')==='true','mac'=>$it['mac-address']??''];}
    $bridges=[]; foreach($bridgePorts as $p){$bridges[]=['bridge'=>$p['bridge']??'','interface'=>$p['interface']??'','disabled'=>($p['disabled']??'false')==='true'];}
    $ips=[]; foreach($addresses as $a){$ips[]=['address'=>$a['address']??'','interface'=>$a['interface']??'','network'=>$a['network']??''];}
    $dhcpRows=[]; foreach($dhcp as $d){$dhcpRows[]=['name'=>$d['name']??'','interface'=>$d['interface']??'','disabled'=>($d['disabled']??'false')==='true','running'=>($d['running']??'false')==='true'];}
    $hsRows=[]; foreach($hotspots as $h){$hsRows[]=['name'=>$h['name']??'','interface'=>$h['interface']??'','profile'=>$h['profile']??'','disabled'=>($h['disabled']??'false')==='true'];}
    $capability=count($wifi)>0?'wifi_detected':(stripos($resource['board-name']??'','L009')!==false?'no_wifi_interface_detected':'unknown');
    $warnings=[];
    if(!$wifiNew && !$wifiOld) $warnings[]='Aucune interface Wi-Fi lisible via les menus wifi ou wireless. Le routeur peut ne pas intégrer de radio Wi-Fi ou le compte API peut manquer de droits.';
    if(!$hotspots) $warnings[]='Aucun serveur Hotspot actif/configuré détecté.';
    if(!$dhcpRows) $warnings[]='Aucun serveur DHCP détecté. Vérifie la topologie avant toute configuration.';
    $result=['ok'=>true,'read_only'=>true,'router'=>['name'=>$identity['name']??$router['name'],'ip'=>$router['ip_address'],'model'=>$resource['board-name']??$router['model']??'Inconnu','version'=>$resource['version']??'Inconnue','architecture'=>$resource['architecture-name']??''],'capability'=>$capability,'wifi'=>$wifi,'interfaces'=>$ifRows,'bridges'=>$bridges,'addresses'=>$ips,'dhcp'=>$dhcpRows,'hotspots'=>$hsRows,'summary'=>['interfaces'=>count($ifRows),'wifi'=>count($wifi),'bridges'=>count($bridges),'addresses'=>count($ips),'dhcp'=>count($dhcpRows),'hotspots'=>count($hsRows)],'warnings'=>$warnings,'next_step'=>count($wifi)?'Une radio Wi-Fi est détectée. Vérifier son SSID, sa sécurité et son rattachement au bridge/Hotspot.': 'Identifier le point d’accès Wi-Fi externe ou confirmer que ce routeur ne possède pas de radio intégrée.'];
    $pdo->prepare('INSERT INTO audit_logs(admin_id,action,details) VALUES(?,?,?)')->execute([$_SESSION['admin_id'],'router.auto_scan','Analyse réseau en lecture seule sur '.$router['ip_address']]);
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
} catch(Throwable $e) { http_response_code(400); log_event('Auto Network Scan : '.$e->getMessage()); echo json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE); }
finally { if($client) $client->close(); }
