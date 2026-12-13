<?php
require dirname(__DIR__).'/app/bootstrap.php'; require_login(); verify_csrf();
header('Content-Type: application/json; charset=utf-8');
$client=null;
try {
    $ip=trim($_POST['ip']??''); $port=(int)($_POST['port']??8728); $user=trim($_POST['username']??''); $pass=(string)($_POST['password']??''); $tls=$port===8729;
    if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)) throw new Exception('Adresse IPv4 invalide.');
    if (!in_array($port,[8728,8729],true)) throw new Exception('Port API non autorisé.');
    if ($user==='' || $pass==='') throw new Exception('Identifiants obligatoires.');
    $client=new RouterOSClient($ip,$port,5,$tls); $client->login($user,$pass);
    $res=$client->command('/system/resource/print')[0]??[];
    $board=$client->command('/system/routerboard/print')[0]??[];
    $ident=$client->command('/system/identity/print')[0]??[];
    $interfaces=$client->command('/interface/print');
    $name=$ident['name']??$ip; $model=$board['model']??($res['board-name']??'Inconnu');
    $key=hash('sha256',$config['app']['name'].'|'.ROOT,true);
    $iv=random_bytes(16); $enc=base64_encode($iv.openssl_encrypt($pass,'AES-256-CBC',$key,OPENSSL_RAW_DATA,$iv));
    $sql="INSERT INTO routers(name,ip_address,api_port,use_tls,username,password_enc,model,ros_version,serial_number,architecture,identity_name,last_seen)
      VALUES(?,?,?,?,?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name),username=VALUES(username),password_enc=VALUES(password_enc),model=VALUES(model),ros_version=VALUES(ros_version),serial_number=VALUES(serial_number),architecture=VALUES(architecture),identity_name=VALUES(identity_name),last_seen=NOW()";
    $st=$pdo->prepare($sql); $st->execute([$name,$ip,$port,$tls?1:0,$user,$enc,$model,$res['version']??null,$board['serial-number']??null,$res['architecture-name']??null,$name]);
    $q=$pdo->prepare('SELECT id FROM routers WHERE ip_address=? AND api_port=?'); $q->execute([$ip,$port]); $rid=(int)$q->fetchColumn();
    $pdo->prepare('DELETE FROM router_interfaces WHERE router_id=?')->execute([$rid]);
    $ins=$pdo->prepare('INSERT INTO router_interfaces(router_id,interface_name,interface_type,mac_address,running) VALUES(?,?,?,?,?)');
    foreach($interfaces as $it) $ins->execute([$rid,$it['name']??'unknown',$it['type']??null,$it['mac-address']??null,($it['running']??'')==='true'?1:0]);
    $snap=$pdo->prepare('INSERT INTO router_snapshots(router_id,cpu_load,free_memory,total_memory,uptime) VALUES(?,?,?,?,?)');
    $snap->execute([$rid,(int)($res['cpu-load']??0),(int)($res['free-memory']??0),(int)($res['total-memory']??0),$res['uptime']??null]);
    $pdo->prepare('INSERT INTO audit_logs(admin_id,action,details) VALUES(?,?,?)')->execute([$_SESSION['admin_id'],'router.connected',"Connexion lecture $ip"]);
    echo json_encode(['ok'=>true,'router'=>['id'=>$rid,'name'=>$name,'ip'=>$ip,'model'=>$model,'version'=>$res['version']??'—','cpu'=>$res['cpu-load']??'—','interfaces'=>count($interfaces),'uptime'=>$res['uptime']??'—']]);
} catch(Throwable $e) { log_event('Connexion routeur : '.$e->getMessage()); http_response_code(400); echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
finally { if($client) $client->close(); }
