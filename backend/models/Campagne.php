<?php
declare(strict_types=1);

final class Campagne
{
    public function __construct(private PDO $pdo) {}

    public function allOpen(): array
    {
        return $this->pdo->query("SELECT c.*,
            COALESCE((SELECT SUM(p.quantite) FROM participations p WHERE p.campagne=c.id AND p.statut IN ('En attente','Confirmée','Retirée')),0) AS reserve,
            GREATEST(0,c.quantite_totale-COALESCE((SELECT SUM(p.quantite) FROM participations p WHERE p.campagne=c.id AND p.statut IN ('En attente','Confirmée','Retirée')),0)) AS disponible,
            (SELECT COUNT(*) FROM participations p WHERE p.campagne=c.id AND p.statut='En liste d''attente') AS waitlist_count,
            COALESCE((SELECT SUM(p.quantite) FROM participations p WHERE p.campagne=c.id AND p.statut='En liste d''attente'),0) AS waitlist_quantity
            FROM campagnes c WHERE c.statut='Ouverte' ORDER BY c.date_limite")->fetchAll();
    }

    public function all(): array
    {
        return $this->pdo->query("SELECT c.*,
            COALESCE((SELECT SUM(p.quantite) FROM participations p WHERE p.campagne=c.id AND p.statut IN ('En attente','Confirmée','Retirée')),0) AS reserve,
            (SELECT COUNT(*) FROM participations p WHERE p.campagne=c.id AND p.statut='En liste d''attente') AS waitlist_count,
            COALESCE((SELECT SUM(p.quantite) FROM participations p WHERE p.campagne=c.id AND p.statut='En liste d''attente'),0) AS waitlist_quantity
            FROM campagnes c ORDER BY c.id DESC")->fetchAll();
    }

    public function find(int $id): array|false
    {
        $q=$this->pdo->prepare('SELECT * FROM campagnes WHERE id=?'); $q->execute([$id]);
        return $q->fetch();
    }

    public function create(array $v): int
    {
        $q=$this->pdo->prepare('INSERT INTO campagnes(titre,produit,ferme,quantite_totale,unite,prix_unitaire,point_relais,date_limite,date_recolte) VALUES(?,?,?,?,?,?,?,?,?)');
        $q->execute($v); return (int)$this->pdo->lastInsertId();
    }

    public function update(int $id,array $v): void
    {
        $q=$this->pdo->prepare('UPDATE campagnes SET titre=?,produit=?,ferme=?,quantite_totale=?,unite=?,prix_unitaire=?,point_relais=?,date_limite=?,date_recolte=? WHERE id=?');
        $q->execute([...$v,$id]);
    }

    public function cancel(int $id): void
    {
        $this->pdo->prepare("UPDATE campagnes SET statut='Annulée' WHERE id=?")->execute([$id]);
        $this->pdo->prepare("UPDATE participations SET statut='Annulée' WHERE campagne=? AND statut<>'Retirée'")->execute([$id]);
    }
}
