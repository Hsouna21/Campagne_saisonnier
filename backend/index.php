<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__.'/controllers/ApiController.php';

$route=trim((string)($_GET['route']??''),'/');
$parts=$route===''?[]:explode('/',$route);
try {
    (new ApiController())->handle($_SERVER['REQUEST_METHOD'],$parts);
} catch(Throwable $e) {
    if(isset($pdo)&&$pdo instanceof PDO&&$pdo->inTransaction())$pdo->rollBack();
    error_log((string)$e);
    http_response_code(500);
    echo json_encode(['erreur'=>'Erreur serveur. Vérifiez la configuration et le schéma de la base.'],JSON_UNESCAPED_UNICODE);
}
