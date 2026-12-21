# CarteRose

CarteRose est une application Laravel de gestion des véhicules, propriétaires,
plaques d’immatriculation, cartes roses et stocks par poste de travail.
L’interface actuellement utilisée est le frontend Blade (`resources/views`),
avec une API JSON sécurisée par JWT disponible séparément.

## Fonctionnalités

- Gestion des véhicules, des propriétaires, des cartes roses et des plaques.
- Historique du propriétaire initial dès l’enregistrement du véhicule et transferts
  vers un propriétaire existant ou nouvellement créé, conservés dans
  `historique_proprietaires_vehicules` (ancien/nouveau propriétaire, date et utilisateur).
- Gestion des postes de travail, des produits, des stocks et des approvisionnements.
- Archivage logique des postes, véhicules, plaques, cartes roses et
  approvisionnements.
- Restauration ou suppression définitive des véhicules archivés, avec
  réajustement des stocks de plaques et de cartes roses.
- Rapports d’activité par poste, filtrés par période, avec graphiques
  journaliers ou mensuels et export PDF.
- Gestion des utilisateurs, des rôles et des permissions.
- Génération des cartes roses PDF avec QR code : impression dans le navigateur
  ou téléchargement explicite.
- API JSON avec permissions et sélection du poste de travail.
- Documentation interactive de l’API avec Swagger UI et OpenAPI.

## Installation et lancement

Prérequis : PHP 8.3+, Composer, Node.js/npm et une base de données configurée.

```bash
composer install
cp .env.example .env
php artisan key:generate
# Configurez DB_* dans .env, puis :
php artisan migrate --seed
npm install
composer run dev
```

Pour exécuter uniquement le serveur Laravel :

```bash
php artisan serve
```

## Interface web

L’interface active est rendue côté serveur avec Blade. Les vues des véhicules,
approvisionnements, postes, rapports et collaborateurs se trouvent dans
`resources/views/`. L’authentification web utilise les sessions Laravel.
`frontend-vue/` est conservé dans le dépôt comme frontend distinct, mais n’est
pas l’interface utilisée pour ces opérations.

## API et authentification

Les endpoints API sont préfixés par `/api`. Commencez par obtenir un jeton :

```http
POST /api/login
Content-Type: application/json

{
  "identifiant": "admin@example.com",
  "password": "votre-mot-de-passe"
}
```

Envoyez ensuite le jeton retourné aux endpoints protégés :

```http
Authorization: Bearer <token>
Accept: application/json
```

L’inscription publique utilise `GET /api/register/options` pour récupérer les
postes actifs et les rôles non-administrateur, puis `POST /api/register` avec le
nom, l’email, le téléphone, le poste, le rôle, le mot de passe et sa confirmation.
L’inscription est limitée en fréquence, fermée selon la même règle que le web,
et ne permet jamais de créer un administrateur. Après création, l’utilisateur
se connecte via `POST /api/login`.

Les autres routes d’authentification sont `POST /api/login`, `POST /api/logout`,
`POST /api/refresh` et `GET /api/me`. L’API métier couvre notamment les
véhicules, propriétaires, plaques, cartes roses, postes de travail, produits,
stocks, approvisionnements, utilisateurs, rôles et le tableau de bord.

Pour les opérations liées à un poste, le middleware sélectionne par défaut le
poste de travail par défaut de l’utilisateur. Pour cibler un autre poste
accessible à l’utilisateur, ajoutez :

```http
X-Post-Travail-Id: 12
```

Les administrateurs autorisés peuvent demander la vue globale avec :

```http
X-Post-Travail-Global: true
```

La sélection explicite d’un poste et la vue globale sont des contextes par
requête ; l’API ne dépend pas d’une session web. Les permissions et rôles sont
également vérifiés sur les endpoints API.

## Swagger, OpenAPI et OpenAI

- **Swagger UI** est l’interface web interactive pour parcourir et essayer les
  endpoints documentés : `/api/documentation`.
- **OpenAPI** est le format normalisé de la spécification qui décrit les routes,
  méthodes HTTP, paramètres, réponses et sécurité JWT. Cette spécification est
  générée depuis `app/OpenApi/ApiDocumentation.php` et servie au format JSON par
  `/docs?api-docs.json`.
- **OpenAI n’est pas utilisé** dans ce projet. OpenAPI n’est pas un modèle
  d’intelligence artificielle : c’est uniquement le format de description de
  l’API.

Après avoir modifié les annotations OpenAPI, régénérez le document avec :

```bash
php artisan l5-swagger:generate
```

Les routes Swagger et le document sont publics par défaut ; ne les exposez pas
si votre déploiement exige une documentation privée.

## Architecture

- `routes/web.php` : interface web et routes avec authentification par session.
- `routes/api.php` : endpoints JSON et authentification API JWT.
- `app/Http/Controllers/Api/` : contrôleurs API fins qui réutilisent les services.
- `app/Services/` : logique métier commune au web et à l’API.
- `app/OpenApi/ApiDocumentation.php` : définition de la documentation OpenAPI.
- `app/Support/CurrentPostTravail.php` : contexte de poste pour les requêtes.

## Règles de stock et archivage

- Associer pour la première fois un produit à un poste avec une quantité
  positive crée un approvisionnement initial déjà confirmé. Une quantité nulle
  ne crée pas d’approvisionnement.
- La suppression d’un approvisionnement confirmé déduit du stock disponible,
  sans le faire passer sous zéro. Si le stock ne couvre pas toute la quantité,
  le reliquat est conservé sur l’approvisionnement et un message d’échec est
  affiché ; l’approvisionnement n’est pas archivé.
- Lors de l’archivage d’un véhicule, sa plaque et ses cartes roses sont aussi
  archivées. Une plaque est retournée au stock ; la carte rose ne l’est que si
  l’utilisateur indique qu’elle est récupérable.
- La corbeille des véhicules permet de restaurer le dossier (avec déduction des
  stocks retournés à l’archivage) ou de le supprimer définitivement.
- L’année de mise en circulation ne peut pas précéder l’année de fabrication.
  Si l’année de circulation est renseignée, l’année de fabrication est requise.

Après récupération des changements, appliquez les migrations :

```bash
php artisan migrate
php artisan db:seed --class=ReportDownloadPermissionSeeder
```

Ce seeder ajoute la permission de téléchargement PDF des rapports aux rôles
qui possèdent déjà la permission de consultation des postes. Les seeders
existants ne sont pas modifiés.

Le détail du domaine et les consignes de développement sont dans
[`DOCUMENTATION_DEV.txt`](DOCUMENTATION_DEV.txt).
