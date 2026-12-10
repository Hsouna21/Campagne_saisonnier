<?php
declare(strict_types=1);

final class Utilisateur
{
    public function __construct(private PDO $pdo) {}

    public function findByEmail(string $email): array|false
    {
        $q=$this->pdo->prepare('SELECT id,nom,prenom,email,password,role FROM utilisateur WHERE email=? LIMIT 1');
        $q->execute([$email]);return $q->fetch();
    }

    public function findById(int $id): array|false
    {
        $q=$this->pdo->prepare('SELECT id,nom,prenom,email,role FROM utilisateur WHERE id=? LIMIT 1');
        $q->execute([$id]);return $q->fetch();
    }

    public function createConsumer(string $nom,string $prenom,string $email,string $password): int
    {
        $q=$this->pdo->prepare("INSERT INTO utilisateur(nom,prenom,email,password,role) VALUES(?,?,?,?,'user')");
        $q->execute([$nom,$prenom,$email,password_hash($password,PASSWORD_DEFAULT)]);
        return (int)$this->pdo->lastInsertId();
    }
}
