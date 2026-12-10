<?php
declare(strict_types=1);

require_once __DIR__.'/../models/Database.php';
require_once __DIR__.'/../models/Campagne.php';
require_once __DIR__.'/../models/Consommateur.php';
require_once __DIR__.'/../models/Participation.php';
require_once __DIR__.'/../models/Utilisateur.php';
require_once __DIR__.'/../views/JsonView.php';

final class ApiController
{
    private PDO $pdo;
    private Campagne $campaigns;
    private Consommateur $consumers;
    private Participation $participations;
    private Utilisateur $users;

    public function __construct()
    {
        $this->pdo=Database::connection();$this->campaigns=new Campagne($this->pdo);
        $this->consumers=new Consommateur($this->pdo);$this->participations=new Participation($this->pdo);
        $this->users=new Utilisateur($this->pdo);
    }

    private function answer(array $data,int $status=200): never { JsonView::render($data,$status); }
    private function body(): array { $v=json_decode(file_get_contents('php://input'),true);return is_array($v)?$v:$_POST; }
    private function userId(): int
    {
        $id=$_SESSION['utilisateur_id']??$_SESSION['user_id']??$_SESSION['id_utilisateur']??null;
        if(!$id)$this->answer(['erreur'=>'Connexion requise.'],401);return (int)$id;
    }
    private function admin(): void
    {
        $this->userId();if(($_SESSION['role']??'')!=='admin')$this->answer(['erreur'=>'Accès réservé à l’administrateur.'],403);
    }
    private function campaign(int $id): array
    {
        $c=$this->campaigns->find($id);if(!$c)$this->answer(['erreur'=>'Campagne introuvable.'],404);return $c;
    }
    private function campaignData(array $v): array
    {
        foreach(['titre','produit','ferme','unite','point_relais','date_limite','date_recolte'] as $k)
            if(trim((string)($v[$k]??''))==='')$this->answer(['erreur'=>"Champ requis : $k"],422);
        $qty=(float)($v['quantite_totale']??0);$price=(float)($v['prix_unitaire']??0);
        if($qty<=0||$price<=0||$v['date_recolte']<=$v['date_limite'])$this->answer(['erreur'=>'Quantité, prix ou dates invalides.'],422);
        return [$v['titre'],$v['produit'],$v['ferme'],$qty,$v['unite'],$price,$v['point_relais'],$v['date_limite'],$v['date_recolte']];
    }

    public function handle(string $method,array $parts): never
    {
        if($parts===['auth','login']&&$method==='POST'){
            $v=$this->body();$email=trim((string)($v['email']??''));$password=(string)($v['password']??'');
            $user=$email!==''?$this->users->findByEmail($email):false;
            if(!$user||!password_verify($password,$user['password']))$this->answer(['erreur'=>'Email ou mot de passe incorrect.'],401);
            session_regenerate_id(true);$_SESSION['utilisateur_id']=(int)$user['id'];$_SESSION['role']=$user['role'];
            $this->answer(['ok'=>true,'role'=>$user['role'],'nom'=>$user['prenom'].' '.$user['nom']]);
        }
        if($parts===['auth','register']&&$method==='POST'){
            $v=$this->body();$nom=trim((string)($v['nom']??''));$prenom=trim((string)($v['prenom']??''));$email=strtolower(trim((string)($v['email']??'')));$password=(string)($v['password']??'');
            if($nom===''||$prenom===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<8)$this->answer(['erreur'=>'Nom, prénom, email valide et mot de passe de 8 caractères minimum requis.'],422);
            if($this->users->findByEmail($email))$this->answer(['erreur'=>'Cette adresse email est déjà utilisée.'],409);
            $id=$this->users->createConsumer($nom,$prenom,$email,$password);session_regenerate_id(true);$_SESSION['utilisateur_id']=$id;$_SESSION['role']='user';
            $this->answer(['ok'=>true,'role'=>'user','nom'=>$prenom.' '.$nom],201);
        }
        if($parts===['auth','me']&&$method==='GET'){
            $user=$this->users->findById($this->userId());if(!$user)$this->answer(['erreur'=>'Compte introuvable.'],404);unset($user['password']);$this->answer($user);
        }
        if($parts===['auth','logout']&&$method==='POST'){
            $_SESSION=[];if(ini_get('session.use_cookies')){$params=session_get_cookie_params();setcookie(session_name(),'',time()-42000,$params['path'],$params['domain'],$params['secure'],$params['httponly']);}
            session_destroy();$this->answer(['ok'=>true]);
        }
        if($parts===['campagnes']&&$method==='GET'){$this->participations->expireWaiting();$this->answer($this->campaigns->allOpen());}
        if(in_array($parts[0]??'', ['mes-participations','mes-notifications'], true))$this->myParticipations($method,$parts);
        if(($parts[0]??'')==='admin')$this->adminRoutes($method,$parts);
        $this->answer(['erreur'=>'Route introuvable.'],404);
    }

    private function myParticipations(string $method,array $parts): never
    {
        $consumer=$this->consumers->getIdForUser($this->userId());
        if($method==='GET'&&$parts===['mes-notifications']){$this->participations->expireWaiting();$this->answer($this->participations->notificationsForConsumer($consumer));}
        if($method==='GET'&&count($parts)===1){$this->participations->expireWaiting();$this->answer($this->participations->forConsumer($consumer));}
        if($method==='POST'&&count($parts)===1){
            $v=$this->body();$c=$this->campaign((int)($v['campagne']??0));$qty=(float)($v['quantite']??0);
            if($qty<=0)$this->answer(['erreur'=>'La quantité doit être supérieure à zéro.'],422);
            try{$result=$this->participations->join((int)$c['id'],$consumer,$qty);$this->answer($result,201);}
            catch(DomainException $e){$this->answer(['erreur'=>$e->getMessage()],422);}
        }
        if(in_array($method,['PUT','DELETE'],true)&&isset($parts[1])){
            $id=(int)$parts[1];$p=$this->participations->findForConsumer($id,$consumer);
            if(!$p)$this->answer(['erreur'=>'Participation introuvable.'],404);
            if($p['date_limite']<date('Y-m-d')||$p['statut']==='Retirée')$this->answer(['erreur'=>'Cette participation est clôturée.'],422);
            if($method==='DELETE'){try{$this->participations->cancelForConsumer($id,$consumer);$this->answer(['ok'=>true]);}catch(DomainException $e){$this->answer(['erreur'=>$e->getMessage()],422);}}
            $qty=(float)($this->body()['quantite']??0);if($qty<=0)$this->answer(['erreur'=>'Quantité invalide.'],422);
            try{$status=$this->participations->updateForConsumer($id,$consumer,$qty);$this->answer(['ok'=>true,'statut'=>$status]);}catch(DomainException $e){$this->answer(['erreur'=>$e->getMessage()],422);}
        }
        $this->answer(['erreur'=>'Route introuvable.'],404);
    }

    private function adminRoutes(string $method,array $parts): never
    {
        $this->admin();
        if(($parts[1]??'')==='campagnes'){
            if($method==='GET'&&count($parts)===2){$this->participations->expireWaiting();$this->answer($this->campaigns->all());}
            if($method==='POST'&&count($parts)===2)$this->answer(['id'=>$this->campaigns->create($this->campaignData($this->body()))],201);
            if(isset($parts[2])){$id=(int)$parts[2];$this->campaign($id);
                if($method==='PUT'){
                    $v=$this->campaignData($this->body());$this->pdo->beginTransaction();
                    try{$lock=$this->pdo->prepare('SELECT id FROM campagnes WHERE id=? FOR UPDATE');$lock->execute([$id]);
                        $sum=$this->pdo->prepare("SELECT COALESCE(SUM(quantite),0) FROM participations WHERE campagne=? AND statut IN ('En attente','Confirmée','Retirée')");$sum->execute([$id]);
                        if($v[3]<(float)$sum->fetchColumn())throw new DomainException('La quantité totale ne peut pas être inférieure aux réservations confirmées.');
                        $this->campaigns->update($id,$v);$this->pdo->commit();$this->participations->promoteForCampaign($id);$this->answer(['ok'=>true]);
                    }catch(DomainException $e){if($this->pdo->inTransaction())$this->pdo->rollBack();$this->answer(['erreur'=>$e->getMessage()],422);}
                }
                if($method==='DELETE'){$this->participations->cancelCampaign($id);$this->answer(['ok'=>true]);}
            }
        }
        if(($parts[1]??'')==='participations'){
            if($method==='GET'){$this->participations->expireWaiting();$this->answer($this->participations->forAdmin(isset($parts[2])?(int)$parts[2]:null));}
            if($method==='POST'){
                $v=$this->body();$c=$this->campaign((int)($v['campagne']??0));$uid=(int)($v['consommateur']??0);$qty=(float)($v['quantite']??0);$status=(string)($v['statut']??'En attente');
                if(!$uid||$qty<=0||!in_array($status,['En attente','Confirmée','Retirée','Annulée',"En liste d'attente"],true))$this->answer(['erreur'=>'Données de participation invalides.'],422);
                $consumer=$this->consumers->getIdForUser($uid);$id=$this->participations->create((int)$c['id'],$consumer,$qty,(float)$c['prix_unitaire'],$status);$this->answer(['id'=>$id],201);
            }
            if(isset($parts[2])&&$method==='PUT'){
                $v=$this->body();$qty=(float)($v['quantite']??0);$status=(string)($v['statut']??'En attente');
                if($qty<=0||!in_array($status,['En attente','Confirmée','Retirée','Annulée',"En liste d'attente"],true))$this->answer(['erreur'=>'Données invalides.'],422);
                $c=$this->pdo->prepare('SELECT c.prix_unitaire FROM participations p JOIN campagnes c ON c.id=p.campagne WHERE p.id=?');$c->execute([(int)$parts[2]]);$price=$c->fetchColumn();
                if($price===false)$this->answer(['erreur'=>'Participation introuvable.'],404);
                try{$this->participations->updateAdmin((int)$parts[2],$qty,$status);$this->answer(['ok'=>true]);}catch(DomainException $e){$this->answer(['erreur'=>$e->getMessage()],422);}
            }
            if(isset($parts[2])&&$method==='DELETE'){try{$this->participations->deleteAdmin((int)$parts[2]);$this->answer(['ok'=>true]);}catch(DomainException $e){$this->answer(['erreur'=>$e->getMessage()],422);}}
        }
        $this->answer(['erreur'=>'Route introuvable.'],404);
    }
}
