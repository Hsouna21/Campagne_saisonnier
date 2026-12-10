# Backend MVC des campagnes

Structure simple :

- `index.php` : point d’entrée et routage de l’API.
- `controllers/ApiController.php` : contrôle les routes, sessions et règles métier.
- `models/` : accès PDO aux campagnes, consommateurs et participations.
- `views/JsonView.php` : réponses JSON.
- `config.php` : paramètres de connexion MySQL.

## Lancer avec XAMPP

1. Copiez le dossier du projet dans `C:\xampp\htdocs\Compagne_saisonnier` (ou créez un raccourci/jonction vers ce dossier dans `htdocs`).
2. Ouvrez XAMPP Control Panel et démarrez **Apache** et **MySQL**.
3. Allez sur `http://localhost/phpmyadmin`, créez une base `gestion_projet`, puis sélectionnez-la et importez le fichier `database.sql` du projet.
4. Vérifiez `config.php` : avec l’installation XAMPP par défaut, `DB_HOST='127.0.0.1'`, `DB_NAME='gestion_projet'`, `DB_USER='root'` et `DB_PASS=''` conviennent.
5. Vérifiez que PHP active l’extension PDO MySQL (`pdo_mysql`) dans XAMPP.
6. Ouvrez l’API, par exemple `http://localhost/Compagne_saisonnier/backend/index.php?route=campagnes`.
7. Les pages sont disponibles via `http://localhost/Compagne_saisonnier/frontend/front-campagnes.html` et `http://localhost/Compagne_saisonnier/frontend/back-campagnes.html`.

Les routes utilisent `index.php?route=...`.

La connexion existante doit renseigner `utilisateur_id` (ou `user_id` / `id_utilisateur`) dans `$_SESSION`. Pour l’administration, elle doit aussi renseigner `role = 'admin'`. Le modèle suppose que `utilisateur` possède une clé primaire `id`.

L’API accepte maintenant `POST auth/login` avec `{ "email": "...", "password": "..." }`, et le back-office affiche un formulaire si aucune session administrateur n’est active. Pour initialiser/réinitialiser le compte de démonstration, dans PowerShell exécutez `C:\xampp\php\php.exe C:\xampp\htdocs\Compagne_saisonnier\backend\reset-admin-password.php Admin123!`, puis connectez-vous avec `admin@ferme.tn` / `Admin123!`. Le script est limité à la ligne de commande.

Le front office permet de se connecter ou de créer un compte consommateur. Pour réinitialiser le compte consommateur de test, exécutez `C:\xampp\php\php.exe C:\xampp\htdocs\Compagne_saisonnier\backend\reset-test-consumer.php Test1234!`. Connexion : `consommateur@ferme.tn` / `Test1234!`.

## Routes

- `GET campagnes` : campagnes ouvertes avec stock disponible.
- `GET mes-participations` : participations de l’utilisateur connecté.
- `POST mes-participations` : `{ "campagne": 1, "quantite": 2 }`.
- `PUT mes-participations/{id}` : `{ "quantite": 3 }`.
- `DELETE mes-participations/{id}` : annuler sa participation.
- `GET admin/campagnes`, `POST admin/campagnes`, `PUT admin/campagnes/{id}`, `DELETE admin/campagnes/{id}` : gestion des campagnes; DELETE annule la campagne.
- `GET admin/participations` ou `GET admin/participations/{campagneId}` : liste des participants.
- `POST admin/participations` : `{ "campagne": 1, "consommateur": 7, "quantite": 2, "statut": "En attente" }`, où `consommateur` est l’identifiant utilisateur.
- `PUT admin/participations/{id}` : modifier quantité et statut.
- `DELETE admin/participations/{id}` : supprimer une participation.

Les opérations d’écriture et leurs réponses utilisent JSON. Les pages `frontend/front-campagnes.html` et `frontend/back-campagnes.html` appellent maintenant cette API avec les cookies de session du même site. Le back-office et les actions de participation nécessitent une session créée par le système de connexion; celle-ci doit renseigner les clés de session indiquées plus haut.

Pour mettre à jour une base existante avec la file d’attente, exécutez une fois `database_migration_waitlist.sql` dans phpMyAdmin. Les demandes en attente ne diminuent pas le stock. Les promotions et expirations produisent des notifications visibles dans le front office; les expirations sont traitées lors des appels à l’API.
