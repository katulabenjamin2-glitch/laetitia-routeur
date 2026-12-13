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
    if(!$raw || strlen($raw)<17) throw new Exception('Mot de passe API enregistré illisible. Reconnecte le routeur.');
    $pass=openssl_decrypt(substr($raw,16),'AES-256-CBC',$key,OPENSSL_RAW_DATA,substr($raw,0,16));
    if($pass===false) throw new Exception('Déchiffrement impossible. Reconnecte le routeur.');
    $client=new RouterOSClient($router['ip_address'],(int)$router['api_port'],12,(bool)$router['use_tls']);
    $client->login($router['username'],$pass);
    $resource=$client->command('/system/resource/print')[0]??[];
    $identity=$client->command('/system/identity/print')[0]??[];
    $checks=[];
    $checks[]=['name'=>'Connexion API RouterOS','status'=>'ok','detail'=>'Authentification réussie sur '.$router['ip_address'].':'.$router['api_port'].'.'];
    $checks[]=['name'=>'Identité et version','status'=>'ok','detail'=>($identity['name']??$router['name']).' · RouterOS '.($resource['version']??'inconnue').' · '.($resource['board-name']??$router['model']??'modèle non communiqué')];
    try {
        $mode=$client->command('/system/device-mode/print')[0]??[];
        $modeText=[];
        foreach($mode as $k=>$v) if($k!=='.id') $modeText[]=$k.'='.$v;
        $modeName=strtolower((string)($mode['mode']??''));
        $hotspotValue=strtolower((string)($mode['hotspot']??''));
        $flaggedValue=strtolower((string)($mode['flagged']??''));
        $hotspotBlocked=in_array($hotspotValue,['no','false','0'],true) || in_array($modeName,['home','basic'],true) || in_array($flaggedValue,['yes','true','1'],true);
        $checks[]=['name'=>'Device Mode','status'=>$hotspotBlocked?'warning':'ok','detail'=>($modeText?implode(' · ',$modeText):'Lecture autorisée.').($hotspotBlocked?' — Hotspot bloqué par Device Mode ou état flagged. Action physique requise pour confirmer une modification.':'')];
    } catch(Throwable $e) {
        $checks[]=['name'=>'Device Mode','status'=>'warning','detail'=>'Lecture non disponible via ce compte/API : '.$e->getMessage()];
    }
    try {
        $files=$client->command('/file/print');
        $flash=false; foreach($files as $f) if(($f['name']??'')==='flash') $flash=true;
        $checks[]=['name'=>'Gestion des fichiers par API','status'=>'ok','detail'=>'Lecture de '.count($files).' entrée(s) réussie. '.($flash?'Stockage flash détecté.':'Pas de dossier flash détecté.')];
    } catch(Throwable $e) {
        $checks[]=['name'=>'Gestion des fichiers par API','status'=>'error','detail'=>$e->getMessage()];
    }
    try {
        $servers=$client->command('/ip/hotspot/print');
        $profiles=$client->command('/ip/hotspot/profile/print');
        $hsBlocked=isset($hotspotBlocked) && $hotspotBlocked;
        $checks[]=['name'=>'Hotspot','status'=>count($servers)>0?'ok':'warning','detail'=>count($servers).' serveur(s) Hotspot et '.count($profiles).' profil(s) serveur.'.($hsBlocked?' Device Mode indique que la fonction Hotspot est bloquée ; le serveur peut rester inactif même s’il est créé.':'')];
    } catch(Throwable $e) { $checks[]=['name'=>'Hotspot','status'=>'error','detail'=>$e->getMessage()]; }
    try {
        $groups=$client->command('/user/group/print');
        $groupName=''; $policy='';
        foreach($groups as $g) if(($g['name']??'')==='full') {$groupName='full';$policy=$g['policy']??'';}
        $checks[]=['name'=>'Droits du compte API','status'=>'ok','detail'=>$groupName==='full'?'Compte appartenant au groupe full. Vérifie toutefois le principe du moindre privilège.':'Groupes consultés. Assure-toi que le compte possède read, write et api.'];
    } catch(Throwable $e) { $checks[]=['name'=>'Droits du compte API','status'=>'warning','detail'=>'Impossible de lire les groupes : '.$e->getMessage()]; }
    $pdo->prepare('INSERT INTO audit_logs(admin_id,action,details) VALUES(?,?,?)')->execute([$_SESSION['admin_id'],'router.diagnostics','Diagnostic V0.4 exécuté sur '.$router['ip_address']]);
    echo json_encode(['ok'=>true,'router'=>['id'=>$rid,'ip'=>$router['ip_address'],'name'=>$identity['name']??$router['name']],'checks'=>$checks,'transfer'=>'Le déploiement V0.4 utilise l’API RouterOS pour créer les fichiers; Fetch n’est plus requis pour cette opération.']);
} catch(Throwable $e) { http_response_code(400); log_event('Diagnostic V0.4 : '.$e->getMessage()); echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
finally { if($client) $client->close(); }
