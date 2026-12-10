<?php
declare(strict_types=1);

// Outil local uniquement : exécuter avec php.exe en ligne de commande.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/models/Database.php';
$password=$argv[1]??'';
if(strlen($password)<8){fwrite(STDERR,"Usage: php reset-admin-password.php <mot-de-passe-de-8-caracteres-minimum>\n");exit(1);}
$pdo=Database::connection();
$hash=password_hash($password,PASSWORD_DEFAULT);
$q=$pdo->prepare("INSERT INTO utilisateur(nom,prenom,email,password,role) VALUES('Admin','Admin','admin@ferme.tn',?,'admin') ON DUPLICATE KEY UPDATE password=VALUES(password),role='admin'");
$q->execute([$hash]);
echo "Compte prêt : admin@ferme.tn\n";
