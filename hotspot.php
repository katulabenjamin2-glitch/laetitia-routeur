<?php
require dirname(__DIR__).'/app/bootstrap.php'; require_login(); verify_csrf();
header('Content-Type: application/json; charset=utf-8');
$client=null;
try {
    $rid=(int)($_POST['router_id']??0); $action=$_POST['action']??'list';
    $st=$pdo->prepare('SELECT * FROM routers WHERE id=?'); $st->execute([$rid]); $router=$st->fetch();
    if(!$router) throw new Exception('Routeur introuvable.');
    $key=hash('sha256',$config['app']['name'].'|'.ROOT,true);
    $raw=base64_decode($router['password_enc'],true);
    if(!$raw || strlen($raw)<17) throw new Exception('Mot de passe API enregistré illisible. Reconnecte le routeur.');
    $pass=openssl_decrypt(substr($raw,16),'AES-256-CBC',$key,OPENSSL_RAW_DATA,substr($raw,0,16));
    if($pass===false) throw new Exception('Déchiffrement impossible. Reconnecte le routeur.');
    $client=new RouterOSClient($router['ip_address'],(int)$router['api_port'],8,(bool)$router['use_tls']);
    $client->login($router['username'],$pass);
    if($action==='list') {
        $profiles=$client->command('/ip/hotspot/user/profile/print');
        $serverProfiles=$client->command('/ip/hotspot/profile/print');
        $servers=$client->command('/ip/hotspot/print');
        echo json_encode(['ok'=>true,'profiles'=>$profiles,'server_profiles'=>$serverProfiles,'servers'=>$servers]);
    } elseif($action==='add_profile') {
        $name=trim($_POST['name']??'');
        $shared=max(1,min(100,(int)($_POST['shared']??1)));
        $rate=trim($_POST['rate_limit']??'');
        if(!preg_match('/^[a-zA-Z0-9_.-]{1,80}$/',$name)) throw new Exception('Nom de profil invalide.');
        if($rate!=='' && !preg_match('/^[0-9]+[kKmMgG]?\/[0-9]+[kKmMgG]?$/',$rate)) throw new Exception('Débit invalide. Exemple : 2M/2M.');
        $attrs=['=name='.$name,'=shared-users='.$shared];
        if($rate!=='') $attrs[]='=rate-limit='.$rate;
        $client->command('/ip/hotspot/user/profile/add',$attrs);
        $pdo->prepare('INSERT INTO hotspot_profiles(router_id,name,validity,rate_limit,shared_users) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE rate_limit=VALUES(rate_limit),shared_users=VALUES(shared_users)')->execute([$rid,$name,'1d',$rate?:null,$shared]);
        echo json_encode(['ok'=>true,'message'=>'Profil utilisateur créé sur le MikroTik.']);
    } else throw new Exception('Action inconnue.');
} catch(Throwable $e) { http_response_code(400); echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
finally { if($client) $client->close(); }
