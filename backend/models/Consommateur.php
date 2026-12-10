<?php
declare(strict_types=1);

final class Consommateur
{
    public function __construct(private PDO $pdo) {}

    public function getIdForUser(int $userId): int
    {
        $q=$this->pdo->prepare('INSERT INTO consommateurs (utilisateur_id) VALUES (?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $q->execute([$userId]);
        return (int)($this->pdo->lastInsertId() ?: $this->pdo->query('SELECT id FROM consommateurs WHERE utilisateur_id='.(int)$userId)->fetchColumn());
    }
}
