<?php
require dirname(__DIR__).'/app/bootstrap.php'; require_login(); verify_csrf();
header('Content-Type: application/json; charset=utf-8');
$client=null;
function safeRows($client, $path, &$errors) {
    try { return $client->command($path); }
    catch(Throwable $e) { $errors[$path]=$e->getMessage(); return []; }
}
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

    $errors=[];
    $wifi=safeRows($client,'/interface/wifi/print',$errors);
    if(!$wifi) $wifi=safeRows($client,'/interface/wireless/print',$errors);
    $wifiProfiles=safeRows($client,'/interface/wifi/configuration/print',$errors);
    $bridges=safeRows($client,'/interface/bridge/print',$errors);
    $bridgePorts=safeRows($client,'/interface/bridge/port/print',$errors);
    $addresses=safeRows($client,'/ip/address/print',$errors);
    $dhcp=safeRows($client,'/ip/dhcp-server/print',$errors);
    $dhcpNetworks=safeRows($client,'/ip/dhcp-server/network/print',$errors);
    $pools=safeRows($client,'/ip/pool/print',$errors);
    $hotspots=safeRows($client,'/ip/hotspot/print',$errors);
    $resource=safeRows($client,'/system/resource/print',$errors);
    $identity=safeRows($client,'/system/identity/print',$errors);

    $wifiOut=[];
    foreach($wifi as $w) {
        $wifiOut[]=[
            'name'=>$w['name']??'wifi',
            'ssid'=>$w['configuration.ssid']??$w['ssid']??'',
            'mode'=>$w['configuration.mode']??$w['mode']??'',
            'disabled'=>($w['disabled']??'false')==='true',
            'running'=>($w['running']??'false')==='true',
            'configuration'=>$w['configuration']??'',
            'security_profile'=>$w['configuration.security']??$w['security']??'',
            'channel'=>$w['channel']??$w['configuration.channel']??''
        ];
    }
    $profilesOut=[];
    foreach($wifiProfiles as $p) {
        $profilesOut[]=[
            'name'=>$p['name']??'',
            'ssid'=>$p['ssid']??'',
            'mode'=>$p['mode']??'',
            'country'=>$p['country']??'',
            'security_profile'=>$p['security']??''
        ];
    }
    $bridgeOut=[];
    foreach($bridges as $b) $bridgeOut[]=[
        'name'=>$b['name']??'',
        'disabled'=>($b['disabled']??'false')==='true',
        'running'=>($b['running']??'false')==='true',
        'vlan_filtering'=>$b['vlan-filtering']??'',
        'protocol_mode'=>$b['protocol-mode']??''
    ];
    $portsOut=[];
    foreach($bridgePorts as $p) $portsOut[]=[
        'bridge'=>$p['bridge']??'',
        'interface'=>$p['interface']??'',
        'disabled'=>($p['disabled']??'false')==='true',
        'pvid'=>$p['pvid']??''
    ];
    $addrOut=[];
    foreach($addresses as $a) $addrOut[]=[
        'address'=>$a['address']??'',
        'interface'=>$a['interface']??'',
        'network'=>$a['network']??''
    ];
    $dhcpOut=[];
    foreach($dhcp as $d) $dhcpOut[]=[
        'name'=>$d['name']??'',
        'interface'=>$d['interface']??'',
        'disabled'=>($d['disabled']??'false')==='true',
        'running'=>($d['running']??'false')==='true',
        'address_pool'=>$d['address-pool']??''
    ];
    $networkOut=[];
    foreach($dhcpNetworks as $n) $networkOut[]=[
        'address'=>$n['address']??'',
        'gateway'=>$n['gateway']??'',
        'dns_server'=>$n['dns-server']??''
    ];
    $poolOut=[];
    foreach($pools as $p) $poolOut[]=['name'=>$p['name']??'','ranges'=>$p['ranges']??''];

    $plan=[];
    foreach($wifiOut as $w) {
        if(!$w['disabled'] && !$w['running']) $plan[]=['level'=>'warning','title'=>'Radio Wi-Fi inactive : '.$w['name'],'detail'=>'Interface activée mais non opérationnelle. Examiner le profil de configuration, le canal, le pays/réglementation et le profil de sécurité. Aucun paramètre ne sera modifié automatiquement.'];
        if($w['disabled']) $plan[]=['level'=>'warning','title'=>'Radio Wi-Fi désactivée : '.$w['name'],'detail'=>'Une activation ne sera proposée qu’après vérification du réseau de gestion et validation explicite.'];
    }
    foreach($dhcpOut as $d) {
        if($d['disabled']) $plan[]=['level'=>'warning','title'=>'DHCP désactivé : '.$d['name'],'detail'=>'Vérifier le pool, le réseau DHCP, la passerelle et l’interface avant toute activation.'];
        elseif(!$d['running']) $plan[]=['level'=>'warning','title'=>'DHCP non opérationnel : '.$d['name'],'detail'=>'Vérifier l’interface, le pool et le réseau DHCP avant toute modification.'];
    }
    if(!$hotspots) $plan[]=['level'=>'info','title'=>'Aucun serveur Hotspot','detail'=>'Créer le Hotspot seulement après validation du réseau clients, du DHCP et de la passerelle.'];
    if(!$wifiOut) $plan[]=['level'=>'error','title'=>'Aucune radio Wi-Fi lisible','detail'=>'Vérifier les droits API et le paquet Wi-Fi installé.'];
    if(!$plan) $plan[]=['level'=>'success','title'=>'Aucune anomalie évidente détectée','detail'=>'Effectuer tout de même un test client avant de considérer le réseau prêt.'];

    $pdo->prepare('INSERT INTO audit_logs(admin_id,action,details) VALUES(?,?,?)')->execute([$_SESSION['admin_id'],'router.wifi_inspection','Inspection Wi-Fi et réseau en lecture seule sur '.$router['ip_address']]);
    echo json_encode([
        'ok'=>true,'read_only'=>true,
        'router'=>['name'=>$identity[0]['name']??$router['name'],'ip'=>$router['ip_address'],'model'=>$resource[0]['board-name']??$router['model']??'Inconnu','version'=>$resource[0]['version']??''],
        'wifi'=>$wifiOut,'wifi_profiles'=>$profilesOut,'bridges'=>$bridgeOut,'bridge_ports'=>$portsOut,
        'addresses'=>$addrOut,'dhcp'=>$dhcpOut,'dhcp_networks'=>$networkOut,'pools'=>$poolOut,
        'hotspots'=>$hotspots,'plan'=>$plan,'read_errors'=>$errors,
        'security_note'=>'Les clés Wi-Fi, mots de passe et secrets ne sont ni retournés ni affichés. Aucun changement RouterOS n’a été effectué.'
    ],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
} catch(Throwable $e) {
    http_response_code(400); log_event('Inspection Wi-Fi : '.$e->getMessage());
    echo json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);
} finally { if($client) $client->close(); }
