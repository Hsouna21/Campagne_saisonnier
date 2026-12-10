<?php
declare(strict_types=1);

final class Participation
{
    private const WAITING = "En liste d'attente";
    private const CANCELLED = 'Annulée';

    public function __construct(private PDO $pdo) {}

    public function forConsumer(int $consumerId): array
    {
        $sql="SELECT p.*,c.titre,c.unite,c.prix_unitaire,
          CASE WHEN p.statut='En liste d''attente' THEN (SELECT COUNT(*) FROM participations q
            WHERE q.campagne=p.campagne AND q.statut='En liste d''attente'
            AND (q.date<p.date OR (q.date=p.date AND q.id<=p.id))) ELSE NULL END AS queue_position
          FROM participations p JOIN campagnes c ON c.id=p.campagne WHERE p.consommateur=? ORDER BY p.date DESC,p.id DESC";
        $q=$this->pdo->prepare($sql);$q->execute([$consumerId]);return $q->fetchAll();
    }

    public function forAdmin(?int $campaignId=null): array
    {
        $sql="SELECT p.*,c.titre,c.unite,u.id AS user_id,u.nom,u.prenom,u.email,
          CASE WHEN p.statut='En liste d''attente' THEN (SELECT COUNT(*) FROM participations q
            WHERE q.campagne=p.campagne AND q.statut='En liste d''attente'
            AND (q.date<p.date OR (q.date=p.date AND q.id<=p.id))) ELSE NULL END AS queue_position
          FROM participations p JOIN campagnes c ON c.id=p.campagne JOIN consommateurs co ON co.id=p.consommateur JOIN utilisateur u ON u.id=co.utilisateur_id";
        $args=[];if($campaignId!==null){$sql.=' WHERE p.campagne=?';$args[]=$campaignId;}$sql.=' ORDER BY p.date DESC,p.id DESC';
        $q=$this->pdo->prepare($sql);$q->execute($args);return $q->fetchAll();
    }

    public function findForConsumer(int $id,int $consumerId): array|false
    {
        $q=$this->pdo->prepare('SELECT p.*,c.date_limite,c.prix_unitaire FROM participations p JOIN campagnes c ON c.id=p.campagne WHERE p.id=? AND p.consommateur=?');
        $q->execute([$id,$consumerId]);return $q->fetch();
    }

    public function create(int $campaign,int $consumer,float $quantity,float $price,string $status='En attente'): int
    {
        $q=$this->pdo->prepare('INSERT INTO participations(campagne,consommateur,quantite,montant,date,statut,confirmed_at) VALUES(?,?,?,?,NOW(),?,?)');
        $q->execute([$campaign,$consumer,$quantity,$quantity*$price,$status,$status==='Confirmée'?date('Y-m-d H:i:s'):null]);return (int)$this->pdo->lastInsertId();
    }

    public function update(int $id,float $quantity,float $price,?string $status=null): void
    {
        if($status===null){$q=$this->pdo->prepare('UPDATE participations SET quantite=?,montant=? WHERE id=?');$q->execute([$quantity,$quantity*$price,$id]);return;}
        $q=$this->pdo->prepare('UPDATE participations SET quantite=?,montant=?,statut=? WHERE id=?');$q->execute([$quantity,$quantity*$price,$status,$id]);
    }

    public function join(int $campaignId,int $consumerId,float $quantity): array
    {
        $this->pdo->beginTransaction();
        try{
            $c=$this->lockCampaign($campaignId);
            if(!$c||$c['statut']!=='Ouverte'||$c['date_limite']<date('Y-m-d'))throw new DomainException('Cette campagne est clôturée.');
            $dupe=$this->pdo->prepare("SELECT id FROM participations WHERE campagne=? AND consommateur=? AND statut IN ('En attente','Confirmée','En liste d''attente') LIMIT 1");
            $dupe->execute([$campaignId,$consumerId]);if($dupe->fetchColumn())throw new DomainException('Vous avez déjà une demande active pour cette campagne.');
            $available=$this->available($campaignId,(float)$c['quantite_totale']);$status=$quantity<=$available?'En attente':self::WAITING;
            $q=$this->pdo->prepare('INSERT INTO participations(campagne,consommateur,quantite,montant,date,statut) VALUES(?,?,?,?,NOW(),?)');
            $q->execute([$campaignId,$consumerId,$quantity,$quantity*(float)$c['prix_unitaire'],$status]);
            $result=['id'=>(int)$this->pdo->lastInsertId(),'statut'=>$status];$this->pdo->commit();return $result;
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function updateForConsumer(int $id,int $consumerId,float $quantity): string
    {
        $p=$this->findForConsumer($id,$consumerId);if(!$p)throw new DomainException('Participation introuvable.');
        $this->pdo->beginTransaction();
        try{
            $c=$this->lockCampaign((int)$p['campagne']);$q=$this->pdo->prepare('SELECT * FROM participations WHERE id=? FOR UPDATE');$q->execute([$id]);$p=$q->fetch();
            if(!$p||$p['statut']==='Retirée'||$p['date_limite']<date('Y-m-d'))throw new DomainException('Cette demande est clôturée.');
            $free=$this->available((int)$c['id'],(float)$c['quantite_totale'],$id);$status=$p['statut'];
            if($status!==self::WAITING&&$quantity>$free)$status=self::WAITING;
            $dateClause=$status===self::WAITING&&$p['statut']!==self::WAITING?',date=NOW(),confirmed_at=NULL':($status==='Confirmée'&&$p['statut']!=='Confirmée'?',confirmed_at=NOW()':'');
            $this->pdo->prepare("UPDATE participations SET quantite=?,montant=?,statut=?$dateClause WHERE id=?")->execute([$quantity,$quantity*(float)$c['prix_unitaire'],$status,$id]);
            $this->promoteLocked((int)$c['id'],$c);$q=$this->pdo->prepare('SELECT statut FROM participations WHERE id=?');$q->execute([$id]);$status=(string)$q->fetchColumn();
            $this->pdo->commit();return $status;
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function cancelForConsumer(int $id,int $consumerId): void
    {
        $p=$this->findForConsumer($id,$consumerId);if(!$p)throw new DomainException('Participation introuvable.');
        $this->pdo->beginTransaction();
        try{
            $c=$this->lockCampaign((int)$p['campagne']);$q=$this->pdo->prepare('SELECT * FROM participations WHERE id=? FOR UPDATE');$q->execute([$id]);$p=$q->fetch();
            if(!$p||$p['statut']==='Retirée'||$p['date_limite']<date('Y-m-d'))throw new DomainException('Cette demande est clôturée.');
            $reserved=$this->countsAsReserved($p['statut']);$this->pdo->prepare('UPDATE participations SET statut=? WHERE id=?')->execute([self::CANCELLED,$id]);
            if($reserved)$this->promoteLocked((int)$c['id'],$c);$this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function updateAdmin(int $id,float $quantity,string $status): void
    {
        $q=$this->pdo->prepare('SELECT campagne FROM participations WHERE id=?');$q->execute([$id]);$campaignId=(int)$q->fetchColumn();if(!$campaignId)throw new DomainException('Participation introuvable.');
        $this->pdo->beginTransaction();try{$c=$this->lockCampaign($campaignId);$q=$this->pdo->prepare('SELECT * FROM participations WHERE id=? FOR UPDATE');$q->execute([$id]);$p=$q->fetch();if(!$p)throw new DomainException('Participation introuvable.');
            $price=(float)$c['prix_unitaire'];$wasReserved=$this->countsAsReserved($p['statut']);
            $confirmedAt=$status==='Confirmée'?'NOW()':'NULL';$requestDate=$status===self::WAITING&&$p['statut']!==self::WAITING?'NOW()':'date';
            $this->pdo->prepare("UPDATE participations SET quantite=?,montant=?,statut=?,date=$requestDate,confirmed_at=$confirmedAt WHERE id=?")->execute([$quantity,$quantity*$price,$status,$id]);
            if(($wasReserved&&!$this->countsAsReserved($status))||($wasReserved&&$quantity<(float)$p['quantite'])||$status===self::WAITING)$this->promoteLocked($campaignId,$c);
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function deleteAdmin(int $id): void
    {
        $q=$this->pdo->prepare('SELECT campagne FROM participations WHERE id=?');$q->execute([$id]);$campaignId=(int)$q->fetchColumn();if(!$campaignId)throw new DomainException('Participation introuvable.');
        $this->pdo->beginTransaction();try{$c=$this->lockCampaign($campaignId);$q=$this->pdo->prepare('SELECT statut FROM participations WHERE id=? FOR UPDATE');$q->execute([$id]);$status=(string)$q->fetchColumn();$reserved=$this->countsAsReserved($status);$this->pdo->prepare('DELETE FROM participations WHERE id=?')->execute([$id]);if($reserved)$this->promoteLocked($campaignId,$c);$this->pdo->commit();}
        catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function cancelCampaign(int $campaignId): void
    {
        $this->pdo->beginTransaction();try{$c=$this->lockCampaign($campaignId);if(!$c)throw new DomainException('Campagne introuvable.');
            $this->cancelWaitingForCampaign($campaignId,'La campagne a été annulée. Votre demande en liste d’attente est annulée.');
            $this->pdo->prepare("UPDATE campagnes SET statut='Annulée' WHERE id=?")->execute([$campaignId]);
            $this->pdo->prepare("UPDATE participations SET statut=? WHERE campagne=? AND statut<>'Retirée'")->execute([self::CANCELLED,$campaignId]);$this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function promoteForCampaign(int $campaignId): void
    {
        $this->pdo->beginTransaction();
        try{$c=$this->lockCampaign($campaignId);if($c)$this->promoteLocked($campaignId,$c);$this->pdo->commit();}
        catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function expireWaiting(): void
    {
        $q=$this->pdo->query("SELECT DISTINCT p.campagne FROM participations p JOIN campagnes c ON c.id=p.campagne WHERE p.statut='En liste d''attente' AND c.date_limite<CURRENT_DATE");$ids=$q->fetchAll(PDO::FETCH_COLUMN);
        foreach($ids as $id){$this->pdo->beginTransaction();try{$c=$this->lockCampaign((int)$id);if($c&&$c['date_limite']<date('Y-m-d'))$this->cancelWaitingForCampaign((int)$id,'La liste d’attente a expiré à la date limite de la campagne.');$this->pdo->commit();}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}}
    }

    public function notificationsForConsumer(int $consumerId): array
    {
        $q=$this->pdo->prepare('SELECT id,message,created_at FROM notifications WHERE consommateur=? AND read_at IS NULL ORDER BY id');$q->execute([$consumerId]);$rows=$q->fetchAll();
        if($rows){$ids=array_column($rows,'id');$in=implode(',',array_fill(0,count($ids),'?'));$this->pdo->prepare("UPDATE notifications SET read_at=NOW() WHERE id IN ($in)")->execute($ids);}return $rows;
    }

    public function cancelCampaignWaiting(int $campaignId): void { $this->cancelWaitingForCampaign($campaignId,'La campagne a été annulée. Votre demande en liste d’attente est annulée.'); }
    public function cancel(int $id): void { $this->pdo->prepare('UPDATE participations SET statut=? WHERE id=?')->execute([self::CANCELLED,$id]); }
    public function delete(int $id): void { $this->pdo->prepare('DELETE FROM participations WHERE id=?')->execute([$id]); }

    private function lockCampaign(int $id): array|false
    {
        $q=$this->pdo->prepare('SELECT * FROM campagnes WHERE id=? FOR UPDATE');$q->execute([$id]);return $q->fetch();
    }
    private function countsAsReserved(string $status): bool { return in_array($status,['En attente','Confirmée','Retirée'],true); }
    private function available(int $campaignId,float $total,int $excludeId=0): float
    {
        $q=$this->pdo->prepare("SELECT COALESCE(SUM(quantite),0) FROM participations WHERE campagne=? AND statut IN ('En attente','Confirmée','Retirée') AND id<>?");$q->execute([$campaignId,$excludeId]);return max(0,$total-(float)$q->fetchColumn());
    }
    private function notify(int $consumerId,int $participationId,string $message): void
    {
        $this->pdo->prepare('INSERT INTO notifications(consommateur,participation,message,created_at) VALUES(?,?,?,NOW())')->execute([$consumerId,$participationId,$message]);
    }
    private function cancelWaitingForCampaign(int $campaignId,string $message): void
    {
        $q=$this->pdo->prepare("SELECT id,consommateur FROM participations WHERE campagne=? AND statut='En liste d''attente' FOR UPDATE");$q->execute([$campaignId]);$rows=$q->fetchAll();$update=$this->pdo->prepare('UPDATE participations SET statut=?,confirmed_at=NULL WHERE id=?');
        foreach($rows as $row){$update->execute([self::CANCELLED,$row['id']]);$this->notify((int)$row['consommateur'],(int)$row['id'],$message);}
    }
    private function promoteLocked(int $campaignId,array $campaign): void
    {
        if($campaign['statut']!=='Ouverte'){$this->cancelWaitingForCampaign($campaignId,'La campagne a été annulée. Votre demande en liste d’attente est annulée.');return;}
        if($campaign['date_limite']<date('Y-m-d')){$this->cancelWaitingForCampaign($campaignId,'La liste d’attente a expiré à la date limite de la campagne.');return;}
        $free=$this->available($campaignId,(float)$campaign['quantite_totale']);if($free<=0)return;
        $q=$this->pdo->prepare("SELECT id,consommateur,quantite FROM participations WHERE campagne=? AND statut='En liste d''attente' ORDER BY date ASC,id ASC FOR UPDATE");$q->execute([$campaignId]);$update=$this->pdo->prepare('UPDATE participations SET statut=?,confirmed_at=NOW() WHERE id=?');
        foreach($q->fetchAll() as $request){$quantity=(float)$request['quantite'];if($quantity>$free)continue;$update->execute(['Confirmée',$request['id']]);$free-=$quantity;$this->notify((int)$request['consommateur'],(int)$request['id'],'Votre place est confirmée : vous avez été promu(e) depuis la liste d’attente.');if($free<=0)break;}
    }
}
