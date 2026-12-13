<?php
require dirname(__DIR__).'/app/bootstrap.php'; require_login(); verify_csrf();
header('Content-Type: application/json; charset=utf-8');
try { $cidr=trim($_POST['cidr']??''); $results=Discovery::scan($cidr); echo json_encode(['ok'=>true,'results'=>$results,'message'=>count($results).' équipement(s) avec port API accessible.']); }
catch(Throwable $e){ http_response_code(400); echo json_encode(['ok'=>false,'error'=>$e->getMessage()]); }
