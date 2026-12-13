<?php
if (is_file(dirname(__DIR__).'/config/config.php')) { header('Location: ../login.php'); exit; }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        $host=trim($_POST['host']??'127.0.0.1'); $db='laetitia_mikrotik_manager';
        $user=trim($_POST['dbuser']??'root'); $pass=(string)($_POST['dbpass']??'');
        $admin=trim($_POST['admin']??'admin'); $full=trim($_POST['fullname']??'Administrateur');
        $pw=(string)($_POST['password']??'');
        if ($admin==='' || strlen($pw)<8) throw new Exception('Choisis un identifiant et un mot de passe administrateur de 8 caractères minimum.');
        $pdo=new PDO("mysql:host=$host;charset=utf8mb4",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $sql=file_get_contents(dirname(__DIR__).'/sql/install.sql');
        // Exécute chaque instruction séparément pour rester compatible avec PDO MySQL/MariaDB.
        $statements=preg_split('/;\s*(?:\r?\n|$)/', $sql);
        foreach($statements as $statement) {
            $statement=trim($statement);
            if($statement!=='') $pdo->exec($statement);
        }
        $pdo->exec("USE `$db`");
        // Migration non destructive pour une installation V0.2 déjà présente.
        $columns = $pdo->query("SHOW COLUMNS FROM tickets")->fetchAll(PDO::FETCH_COLUMN);
        foreach ([
            'router_user_id' => "ALTER TABLE tickets ADD COLUMN router_user_id VARCHAR(32) NULL",
            'provisioned_at' => "ALTER TABLE tickets ADD COLUMN provisioned_at DATETIME NULL",
            'disabled_at' => "ALTER TABLE tickets ADD COLUMN disabled_at DATETIME NULL"
        ] as $column => $ddl) {
            if (!in_array($column, $columns, true)) { $pdo->exec($ddl); $columns[] = $column; }
        }
        $st=$pdo->prepare('INSERT INTO administrators(username,password_hash,full_name) VALUES(?,?,?) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash),full_name=VALUES(full_name)');
        $st->execute([$admin,password_hash($pw,PASSWORD_DEFAULT),$full]);
        $cfg="<?php\nreturn ".var_export([
          'db'=>['host'=>$host,'name'=>$db,'user'=>$user,'pass'=>$pass,'charset'=>'utf8mb4'],
          'app'=>['name'=>'LAETITIA MIKROTIK MANAGER','session_name'=>'LAETITIA_MIKROTIK_SESSID','timezone'=>'Africa/Kinshasa']
        ],true).";\n";
        if (!is_dir(dirname(__DIR__).'/config')) mkdir(dirname(__DIR__).'/config',0755,true);
        file_put_contents(dirname(__DIR__).'/config/config.php',$cfg,LOCK_EX);
        header('Location: ../login.php?installed=1'); exit;
    } catch(Throwable $e) { $error=$e->getMessage(); }
}
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Installation LAETITIA</title><link rel="stylesheet" href="../public/assets/app.css"></head><body class="install"><main class="install-card"><div class="brand-mark">LM</div><h1>Installation LAETITIA</h1><p>Création de la base <b>laetitia_mikrotik_manager</b>. Les autres bases ne sont pas supprimées.</p><?php if($error):?><div class="notice error"><?=htmlspecialchars($error,ENT_QUOTES,'UTF-8')?></div><?php endif;?><form method="post"><label>Hôte MySQL<input name="host" value="127.0.0.1" required></label><label>Utilisateur MySQL<input name="dbuser" value="root" required></label><label>Mot de passe MySQL<input type="password" name="dbpass"></label><hr><label>Nom administrateur<input name="admin" value="admin" required></label><label>Nom complet<input name="fullname" value="Administrateur"></label><label>Mot de passe administrateur (8 caractères minimum)<input type="password" name="password" required minlength="8"></label><button class="btn primary">Installer l'application</button></form></main></body></html>
