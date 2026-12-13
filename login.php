<?php
require __DIR__.'/app/bootstrap.php';
if (!empty($_SESSION['admin_id'])) { header('Location: index.php'); exit; }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $u=trim($_POST['username']??''); $p=(string)($_POST['password']??'');
    $st=$pdo->prepare('SELECT * FROM administrators WHERE username=?'); $st->execute([$u]); $a=$st->fetch();
    if ($a && password_verify($p,$a['password_hash'])) {
        session_regenerate_id(true); $_SESSION['admin_id']=$a['id']; $_SESSION['admin_name']=$a['full_name'];
        header('Location: index.php'); exit;
    }
    $error='Identifiant ou mot de passe incorrect.';
}
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Connexion — LAETITIA</title><link rel="stylesheet" href="public/assets/app.css"></head><body class="install"><main class="install-card"><div class="brand-mark">LM</div><h1>LAETITIA MIKROTIK MANAGER</h1><p>Connecte-toi à ton espace d'administration.</p><?php if($error):?><div class="notice error"><?=e($error)?></div><?php endif;?><form method="post"><label>Identifiant<input name="username" required autofocus></label><label>Mot de passe<input type="password" name="password" required></label><button class="btn primary">Se connecter</button></form></main></body></html>
