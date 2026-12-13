<?php
require dirname(__DIR__).'/app/bootstrap.php'; require_login(); verify_csrf();
header('Content-Type: application/json; charset=utf-8');
$client=null;
try {
    $rid=(int)($_POST['router_id']??0);
    $profileId=trim($_POST['hotspot_profile_id']??'');
    $base=trim($_POST['source_base_url']??'');
    if($rid<1 || $profileId==='') throw new Exception('Choisis le routeur et le profil du serveur Hotspot.');
    $u=parse_url($base);
    if(!$u || !in_array(strtolower($u['scheme']??''),['http','https'],true) || empty($u['host']) || isset($u['user']) || isset($u['pass']) || isset($u['query']) || isset($u['fragment'])) throw new Exception('URL source invalide. Exemple : http://192.168.88.2/routeur/portal');
    $hostIp=$u['host'];
    $ipLong=filter_var($hostIp,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)!==false ? ip2long($hostIp) : false;
    $in10=($ipLong!==false && ($ipLong & 0xff000000)===0x0a000000);
    $in172=($ipLong!==false && ($ipLong & 0xfff00000)===0xac100000);
    $in192=($ipLong!==false && ($ipLong & 0xffff0000)===0xc0a80000);
    if(!$in10 && !$in172 && !$in192) throw new Exception('L’adresse source doit être une IPv4 privée du réseau local, par exemple 192.168.88.2.');
    $base=rtrim($base,'/');
    $st=$pdo->prepare('SELECT * FROM routers WHERE id=?'); $st->execute([$rid]); $router=$st->fetch();
    if(!$router) throw new Exception('Routeur introuvable.');
    $key=hash('sha256',$config['app']['name'].'|'.ROOT,true);
    $raw=base64_decode($router['password_enc'],true);
    if(!$raw || strlen($raw)<17) throw new Exception('Mot de passe API enregistré illisible. Reconnecte le routeur.');
    $pass=openssl_decrypt(substr($raw,16),'AES-256-CBC',$key,OPENSSL_RAW_DATA,substr($raw,0,16));
    if($pass===false) throw new Exception('Déchiffrement impossible. Reconnecte le routeur.');
    $client=new RouterOSClient($router['ip_address'],(int)$router['api_port'],15,(bool)$router['use_tls']);
    $client->login($router['username'],$pass);
    $serverProfiles=$client->command('/ip/hotspot/profile/print');
    $selected=null;
    foreach($serverProfiles as $p) if(($p['.id']??'')===$profileId) {$selected=$p;break;}
    if(!$selected) throw new Exception('Profil serveur Hotspot introuvable. Recharge la liste.');
    $files=$client->command('/file/print');
    $hasFlash=false;
    foreach($files as $f) if(($f['name']??'')==='flash') $hasFlash=true;
    $suffix=date('Ymd-His');
    $dir=($hasFlash?'flash/':'').'laetitia-hotspot-v04-'.$suffix;
    // Création du dossier par l'API RouterOS (ne dépend pas de /tool/fetch).
    $client->command('/file/add',['=name='.$dir,'=type=directory']);
    $portalRoot=ROOT.'/portal';
    $names=['login.html','login.css','md5.js','status.html','logout.html','alogin.html','error.html'];
    $uploadedByApi=[];
    foreach($names as $name) {
        $local=$portalRoot.'/'.$name;
        if(!is_file($local)) throw new Exception('Fichier portail absent sur le PC : '.$name);
        $contents=file_get_contents($local);
        if($contents===false || strlen($contents)>60000) throw new Exception('Fichier non lisible ou trop volumineux pour le transfert API : '.$name);
        $remote=$dir.'/'.$name;
        $created=$client->command('/file/add',['=name='.$remote,'=type=file']);
        $fileId=$created[0]['.id']??null;
        if(!$fileId) {
            $afterAdd=$client->command('/file/print');
            foreach($afterAdd as $row) if(($row['name']??'')===$remote) {$fileId=$row['.id']??null;break;}
        }
        if(!$fileId) throw new Exception('RouterOS n’a pas retourné l’identifiant du fichier '.$name.'. Vérifie les droits API write.');
        $client->command('/file/set',['=.id='.$fileId,'=contents='.$contents]);
        $uploadedByApi[]=$remote;
    }
    $uploaded=$client->command('/file/print');
    $uploadedMap=[];
    foreach($uploaded as $f) $uploadedMap[$f['name']??'']=$f;
    foreach($names as $name) {
        $remote=$dir.'/'.$name;
        if(!isset($uploadedMap[$remote]) || (int)($uploadedMap[$remote]['size']??0)<=0) throw new Exception('Fichier non confirmé sur le MikroTik : '.$name.'. Le transfert API a échoué ou les droits file/write sont insuffisants.');
    }
    $loginBy=$selected['login-by']??'http-chap,cookie';
    $methods=array_filter(array_map('trim',explode(',',$loginBy)));
    if(!in_array('http-chap',$methods,true)) $methods[]='http-chap';
    $client->command('/ip/hotspot/profile/set',['=numbers='.$profileId,'=html-directory-override='.$dir,'=login-by='.implode(',',$methods)]);
    $pdo->prepare('INSERT INTO audit_logs(admin_id,action,details) VALUES(?,?,?)')->execute([$_SESSION['admin_id'],'portal.deployed','Portail LAETITIA V0.4 transféré par API dans '.$dir.' sur '.$router['ip_address']]);
    echo json_encode(['ok'=>true,'directory'=>$dir,'message'=>'Portail LAETITIA transféré directement par l’API RouterOS (sans dépendre de Fetch) et associé au profil sélectionné. Méthode http-chap activée sans retirer les méthodes existantes.']);
} catch(Throwable $e) {
    http_response_code(400); log_event('Déploiement portail : '.$e->getMessage());
    echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
} finally { if($client) $client->close(); }
