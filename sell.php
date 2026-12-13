<?php
require dirname(__DIR__).'/app/bootstrap.php'; require_login(); verify_csrf();
header('Content-Type: application/json; charset=utf-8');
try {
    $id=(int)($_POST['ticket_id']??0);
    $customer=trim($_POST['customer_name']??'');
    $st=$pdo->prepare("SELECT id,price,currency,status FROM tickets WHERE id=?");
    $st->execute([$id]); $ticket=$st->fetch();
    if(!$ticket) throw new Exception('Ticket introuvable.');
    if($ticket['status']!=='created') throw new Exception('Ce ticket n’est plus disponible à la vente.');
    $pdo->beginTransaction();
    $up=$pdo->prepare("UPDATE tickets SET status='sold',sold_at=NOW() WHERE id=? AND status='created'");
    $up->execute([$id]);
    if($up->rowCount()!==1) throw new Exception('Le ticket a déjà été vendu ou modifié.');
    $pdo->prepare('INSERT INTO sales(ticket_id,customer_name,amount,currency,sold_by) VALUES(?,?,?,?,?)')->execute([$id,$customer?:null,$ticket['price'],$ticket['currency'],$_SESSION['admin_id']]);
    $pdo->prepare('INSERT INTO audit_logs(admin_id,action,details) VALUES(?,?,?)')->execute([$_SESSION['admin_id'],'ticket.sold','Ticket #'.$id.' vendu']);
    $pdo->commit();
    echo json_encode(['ok'=>true,'message'=>'Vente enregistrée.']);
} catch(Throwable $e) {
    if($pdo->inTransaction())$pdo->rollBack();
    http_response_code(400); echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
}
