<?php
require dirname(__DIR__).'/app/bootstrap.php'; require_login(); verify_csrf();
header('Content-Type: application/json; charset=utf-8');
$client=null; $createdNames=[];
try {
    $rid=(int)($_POST['router_id']??0);
    $profile=trim($_POST['profile']??'default');
    $duration=trim($_POST['duration']??'1h');
    $count=max(1,min(100,(int)($_POST['count']??1)));
    $price=max(0,(float)($_POST['price']??0));
    $currency=(($_POST['currency']??'USD')==='CDF')?'CDF':'USD';
    if ($rid<1) throw new Exception('Choisis un routeur.');
    if (!preg_match('/^[a-zA-Z0-9_.-]{1,80}$/',$profile)) throw new Exception('Nom de profil Hotspot invalide.');
    if (!preg_match('/^(?:(?:[0-9]+w)?(?:[0-9]+d)?(?:[0-9]+h)?(?:[0-9]+m)?(?:[0-9]+s)?)$/',$duration) || $duration==='') throw new Exception('Durée invalide. Exemples : 30m, 2h, 1d.');
    $st=$pdo->prepare('SELECT * FROM routers WHERE id=?'); $st->execute([$rid]); $router=$st->fetch();
    if (!$router) throw new Exception('Routeur introuvable.');
    $key=hash('sha256',$config['app']['name'].'|'.ROOT,true);
    $raw=base64_decode($router['password_enc'],true);
    if (!$raw || strlen($raw)<17) throw new Exception('Mot de passe API enregistré illisible. Reconnecte le routeur.');
    $pass=openssl_decrypt(substr($raw,16),'AES-256-CBC',$key,OPENSSL_RAW_DATA,substr($raw,0,16));
    if ($pass===false) throw new Exception('Déchiffrement impossible. Reconnecte le routeur.');
    $client=new RouterOSClient($router['ip_address'],(int)$router['api_port'],8,(bool)$router['use_tls']);
    $client->login($router['username'],$pass);
    $servers=$client->command('/ip/hotspot/print');
    if (!$servers) throw new Exception('Aucun serveur Hotspot actif/configuré sur ce MikroTik. Configure d’abord Hotspot, puis réessaie.');
    $profiles=$client->command('/ip/hotspot/user/profile/print');
    $profileFound=false;
    foreach($profiles as $p) if (($p['name']??'')===$profile) {$profileFound=true;break;}
    if (!$profileFound) throw new Exception('Le profil utilisateur "'.$profile.'" n’existe pas sur le MikroTik. Crée-le dans Gestion Hotspot avant de générer les tickets.');
    $localProfile=$pdo->prepare('SELECT id FROM hotspot_profiles WHERE router_id=? AND name=?');
    $localProfile->execute([$rid,$profile]); $profileId=$localProfile->fetchColumn();
    $ticketIds=[];
    $pdo->beginTransaction();
    $ins=$pdo->prepare("INSERT INTO tickets(router_id,profile_id,code,password,profile_name,duration,price,currency,status,provisioned_at) VALUES(?,?,?,?,?,?,?,?,'created',NOW())");
    for($i=0;$i<$count;$i++) {
        $code=strtoupper(bin2hex(random_bytes(4)));
        $client->command('/ip/hotspot/user/add',[
            '=name='.$code,'=password='.$code,'=profile='.$profile,
            '=limit-uptime='.$duration,'=comment=LAETITIA ticket'
        ]);
        $createdNames[]=$code;
        $ins->execute([$rid,$profileId?:null,$code,$code,$profile,$duration,$price,$currency]);
        $ticketIds[]=(int)$pdo->lastInsertId();
    }
    $pdo->prepare('INSERT INTO audit_logs(admin_id,action,details) VALUES(?,?,?)')->execute([$_SESSION['admin_id'],'tickets.provisioned',count($createdNames).' tickets créés sur '.$router['ip_address']]);
    $pdo->commit();
    $tickets=[];
    foreach($createdNames as $i=>$code) $tickets[]=['id'=>$ticketIds[$i],'code'=>$code,'password'=>$code,'profile'=>$profile,'duration'=>$duration,'price'=>$price,'currency'=>$currency,'router_status'=>'created'];
    echo json_encode(['ok'=>true,'tickets'=>$tickets,'message'=>count($tickets).' ticket(s) créé(s) dans la base ET sur le MikroTik. Durée = temps total de connexion autorisé.']);
} catch(Throwable $e) {
    if ($client && $createdNames) {
        foreach($createdNames as $n) {
            try { $rows=$client->command('/ip/hotspot/user/print',['?name='.$n]); if(!empty($rows[0]['.id'])) $client->command('/ip/hotspot/user/remove',['=numbers='.$rows[0]['.id']]); } catch(Throwable $ignored) {}
        }
    }
    if($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(400); log_event('Création ticket : '.$e->getMessage());
    echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
} finally { if($client) $client->close(); }
