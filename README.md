# Ina Zaoui

Site portfolio de la photographe Ina Zaoui. Le site présente les photos d'Ina, classées par album,
et celles des photographes qu'elle invite. Un espace d'administration permet de gérer les médias,
les albums et les invités.

Technologies : PHP 8.5, Symfony 8.2, Doctrine ORM 3, PostgreSQL 19, Twig, Bootstrap 5. Le tout tourne
dans Docker avec [symfony-docker](https://github.com/dunglas/symfony-docker) (serveur FrankenPHP).

**Utiliser le projet**

- [Installation](#installation)
- [Connexion](#connexion)
- [Commandes utiles](#commandes-utiles)
- [Tests](#tests)
- [Importer la sauvegarde](#importer-la-sauvegarde)
- [Production](#production)
- [Dépannage](#dépannage)

**Comprendre le code**

- [Architecture](#architecture)
- [Modèle de données](#modèle-de-données)
- [Pages et droits d'accès](#pages-et-droits-daccès)
- [Choix d'implémentation](#choix-dimplémentation)
- [Ajouter une fonctionnalité](#ajouter-une-fonctionnalité)
- [Intégration continue](#intégration-continue)
- [Limites connues](#limites-connues)

Les règles de contribution (branches, commits, relecture) sont dans [CONTRIBUTING.md](CONTRIBUTING.md).

## Installation

### Prérequis

- [Docker Compose](https://docs.docker.com/compose/install/) v2.10 ou plus récent
- Git
- `make` (optionnel : raccourcis des commandes courantes)

PHP, Composer et PostgreSQL sont dans les conteneurs. Il n'est pas nécessaire de les installer.

### Étapes

1. Récupérer le projet :

   ```bash
   git clone https://github.com/loicpiller/loicpiller-oc-p15-inazaoui.git
   cd loicpiller-oc-p15-inazaoui
   git switch develop
   ```

2. Construire et démarrer les conteneurs :

   ```bash
   make start            # ou : docker compose build --pull && docker compose up --detach --wait
   ```

   Au premier démarrage, le conteneur PHP installe les dépendances Composer, attend la base de
   données et applique les migrations.

3. Charger les données de développement :

   ```bash
   make fixtures         # ou : docker compose exec php bin/console doctrine:fixtures:load
   ```

   Cette commande vide la base avant de la remplir.

4. Ouvrir <https://localhost> et accepter le certificat auto-signé.

Aucun fichier de configuration n'est à créer : les valeurs par défaut suffisent en développement.

## Connexion

La page de connexion est <https://localhost/login>. L'administration est sur
<https://localhost/admin/media>. Les utilisateurs se connectent avec leur email.

| Compte | Email | Mot de passe | Présent dans |
|---|---|---|---|
| Ina (administratrice) | `ina@zaoui.com` | `password` | Fixtures et sauvegarde |
| Invités | `invite+1@example.com` à `invite+4@example.com` | `password` | Fixtures |

Les invités importés depuis la sauvegarde n'ont pas de mot de passe : ils ne peuvent pas se connecter.

## Commandes utiles

| Commande | Rôle |
|---|---|
| `make help` | Liste toutes les commandes |
| `make up` / `make down` | Démarre / arrête les conteneurs |
| `make logs` | Affiche les logs en continu |
| `make sh` | Ouvre un shell dans le conteneur PHP |
| `make sf c=about` | Lance une commande `bin/console` |
| `make composer c='req vendor/package'` | Lance une commande Composer |
| `make fixtures` | Recharge la base avec les fixtures |
| `make test` | Lance PHPUnit |
| `make coverage` | Lance PHPUnit et génère le rapport de couverture |
| `make cs` / `make cs-fix` | Vérifie / corrige le style du code (PHP-CS-Fixer) |
| `make phpstan` | Lance l'analyse statique (PHPStan) |
| `make check` | Lance toutes les vérifications : style, lint, analyse statique, mapping Doctrine, tests |

## Tests

Les conteneurs doivent être démarrés.

```bash
make test                                 # tous les tests
make test c="--filter FrontTest"          # une classe ou une méthode
make test c="tests/Unit"                  # un dossier
make coverage                             # tests et couverture
```

`make test` prépare une base dédiée (`app_test`), y charge le jeu de données de
`tests/Fixtures/TestFixtures.php`, puis lance PHPUnit. La base de développement n'est pas modifiée.

Sans `make` :

```bash
docker compose exec php bin/console --env=test doctrine:database:create --if-not-exists
docker compose exec php bin/console --env=test doctrine:migrations:migrate --no-interaction
docker compose exec php bin/console --env=test doctrine:fixtures:load --group=test --no-interaction
docker compose exec -e APP_ENV=test php bin/phpunit
```

| Dossier | Contenu |
|---|---|
| `tests/Unit` | Classes testées sans base de données |
| `tests/Integration` | Repositories et commandes, avec la base de test |
| `tests/Functional` | Pages du site, avec des requêtes HTTP |

`make coverage` affiche le taux de couverture et écrit le rapport détaillé dans
`coverage/index.html`. Le taux de lignes couvertes doit rester supérieur à 70 %.

## Importer la sauvegarde

Le fichier `backup.zip` contient un export SQL anonymisé de l'ancien site et ses images (plus de
1 Go). Il est trop gros pour le dépôt Git et se transmet séparément.

L'import demande une base vide. Pour vider la base, **ce qui supprime toutes ses données** :

```bash
docker compose exec php bin/console doctrine:database:drop --force
docker compose exec php bin/console doctrine:database:create
```

Lancer ensuite l'import. L'archive est extraite hors du dépôt, pour ne pas la versionner par erreur :

```bash
unzip backup.zip -x '__MACOSX/*' -d ../backup
docker compose cp ../backup php:/tmp/backup
docker compose exec php bin/console app:legacy:import /tmp/backup
```

La commande importe 101 utilisateurs, 5 albums et 5 050 médias. Elle affiche la liste des images
absentes de la sauvegarde, s'il y en a.

## Production

`compose.prod.yaml` construit une image sans outils de développement et conserve les images envoyées
dans un volume Docker. Variables à définir :

| Variable | Rôle |
|---|---|
| `SERVER_NAME` | Nom de domaine du site |
| `APP_SECRET` | Secret de Symfony |
| `POSTGRES_PASSWORD` | Mot de passe de la base. La valeur par défaut est publique |
| `CADDY_MERCURE_JWT_SECRET` | Clé du hub Mercure intégré au serveur |

```bash
docker compose -f compose.yaml -f compose.prod.yaml build --pull
docker compose -f compose.yaml -f compose.prod.yaml up --detach --wait
```

Ne jamais réutiliser l'`APP_SECRET` de `.env.dev` : cette valeur est versionnée, donc publique. Voir
aussi la
[documentation de symfony-docker](https://github.com/dunglas/symfony-docker/blob/main/docs/production.md).

**Après l'import de la sauvegarde, changer le mot de passe d'Ina.** Le mot de passe importé est
`password`. L'administration ne permet pas encore de le modifier. Ajouter à ces commandes les mêmes
options `-f` que ci-dessus :

```bash
docker compose exec php bin/console security:hash-password   # demande le mot de passe, affiche le hash
docker compose exec database psql -U app app
```

Puis, dans `psql` :

```sql
UPDATE "user" SET password = 'le hash affiché' WHERE email = 'ina@zaoui.com';
```

## Dépannage

| Problème | Solution |
|---|---|
| Le port 80 ou 443 est déjà utilisé | Choisir d'autres ports : `HTTP_PORT=8080 HTTPS_PORT=8443 HTTP3_PORT=8443 make up` |
| Une page affiche une erreur | Lire `make logs`, ou ouvrir le Profiler sur <https://localhost/_profiler> |
| Une table ou une colonne n'existe pas | Appliquer les migrations : `make sf c=doctrine:migrations:migrate` |
| Les images des fixtures ont disparu | Relancer `make fixtures`, qui recopie les fichiers |

---

## Architecture

Le projet est une application Symfony classique : les contrôleurs reçoivent la requête, les
repositories lisent la base et Twig produit le HTML.

```mermaid
flowchart LR
    N[Navigateur] --> F[FrankenPHP]
    F -->|"fichier de public/"| N
    F -->|autres adresses| S["Pare-feu Symfony<br/>(session, droits)"]
    S --> C[Contrôleur]
    C --> R[Repository Doctrine]
    R --> D[(PostgreSQL)]
    C --> U["public/uploads"]
    C --> T[Template Twig]
    T --> N
```

| Chemin | Contenu |
|---|---|
| `src/Controller/HomeController.php` | Pages publiques |
| `src/Controller/Admin/` | Connexion et gestion des médias, des albums et des invités |
| `src/Entity/` | Entités Doctrine et contraintes de validation |
| `src/Repository/` | Requêtes sur la base |
| `src/Form/` | Formulaires de l'administration |
| `src/Security/` | Refus des invités bloqués et droits sur les médias |
| `src/Command/` | Import de la sauvegarde |
| `src/DataFixtures/` | Données de développement |
| `src/Migrations/` | Migrations de la base |
| `templates/front/`, `templates/admin/` | Pages publiques et pages d'administration |
| `public/uploads/` | Images envoyées (non versionnées) |
| `fixtures/images/` | Images sources des fixtures |
| `frankenphp/`, `Dockerfile`, `compose*.yaml` | Serveur et conteneurs |

Les templates ont trois niveaux : `base.html.twig` charge Bootstrap, `front.html.twig` et
`admin.html.twig` ajoutent le menu de chaque partie, puis chaque page remplit son bloc.

## Modèle de données

```mermaid
erDiagram
    USER |o--o{ MEDIA : "possède"
    ALBUM |o--o{ MEDIA : "contient"
    USER {
        int id
        string email "unique, identifiant de connexion"
        string password "hash, null si import"
        string name
        text description
        bool admin "vrai pour Ina"
        bool blocked "accès révoqué"
    }
    MEDIA {
        int id
        int user_id "facultatif"
        int album_id "facultatif"
        string title
        string path "uploads/fichier"
    }
    ALBUM {
        int id
        string name
    }
```

- Ina et les invités sont dans la même table `user`. Le champ `admin` les distingue.
- Supprimer un utilisateur supprime ses médias (`ON DELETE CASCADE`).
- Supprimer un album conserve ses médias, qui n'ont alors plus d'album (`ON DELETE SET NULL`).

## Pages et droits d'accès

| Adresse | Accès | Contenu |
|---|---|---|
| `/` | Public | Accueil |
| `/guests` | Public | Invités non bloqués, avec leur nombre de médias |
| `/guest/{id}` | Public | Médias d'un invité. 404 si l'invité est bloqué ou inconnu |
| `/portfolio` | Public | Tous les médias d'Ina |
| `/portfolio/{id}` | Public | Médias d'un album, sans ceux des invités bloqués |
| `/about` | Public | Présentation d'Ina |
| `/login`, `/logout` | Public | Connexion et déconnexion |
| `/admin/media` | Connecté | Ina gère tous les médias, un invité gère seulement les siens |
| `/admin/album` | Ina | Gestion des albums |
| `/admin/guest` | Ina | Ajout, blocage, déblocage et suppression des invités |

`make sf c=debug:router` affiche la liste complète des routes.

Les droits sont contrôlés à trois endroits, du plus général au plus précis :

1. `config/packages/security.yaml` demande une connexion pour toutes les adresses en `/admin`.
2. `#[IsGranted('ROLE_ADMIN')]` réserve à Ina les contrôleurs des albums et des invités.
3. `MediaVoter` vérifie qu'un invité supprime un média qui lui appartient.

## Choix d'implémentation

### Utilisateurs en base de données

Les comptes sont chargés depuis la table `user`, avec l'email comme identifiant. Ina peut donc ajouter
un invité sans modifier la configuration. Le rôle est calculé à partir du champ `admin`, car il n'existe
que deux profils :

```php
public function getRoles(): array
{
    return $this->admin ? ['ROLE_ADMIN'] : ['ROLE_USER'];
}
```

Les mots de passe sont hachés avec l'algorithme `auto` de Symfony. `UserRepository::upgradePassword()`
met le hash à jour à la connexion si l'algorithme recommandé change. La session ne contient pas le hash
du mot de passe, seulement une empreinte courte : voir `User::__serialize()`.

### Blocage d'un invité

Bloquer un invité est réversible, contrairement à sa suppression. Le champ `blocked` a deux effets :

- **Connexion** : `UserChecker` refuse l'invité bloqué. Le contrôle se fait après la vérification du mot
  de passe, pour ne pas révéler qu'un compte existe. L'option `user_checker_on_refresh` relance le
  contrôle à chaque requête : un invité déjà connecté est déconnecté à la requête suivante.
- **Site public** : les repositories et `HomeController` écartent l'invité et ses médias.

### Droits sur les médias

Le droit de supprimer un média dépend de son propriétaire. Un rôle ne suffit donc pas, et la règle est
dans un voter, testé séparément du contrôleur :

```php
#[Route('/admin/media/delete/{id}', name: 'admin_media_delete', methods: ['POST'])]
#[IsCsrfTokenValid('media-delete')]
#[IsGranted(MediaVoter::MANAGE, subject: 'media')]
public function delete(Media $media): Response
```

La liste des médias est filtrée directement dans la requête. Dans le formulaire d'ajout, seule Ina voit
les champs « Utilisateur » et « Album ». Pour un invité, le contrôleur définit lui-même le propriétaire.

### Protection CSRF

Les suppressions, les blocages et les déblocages utilisent la méthode POST avec un jeton CSRF. Un simple
lien ne peut donc pas déclencher ces actions. Les formulaires Symfony, la connexion et la déconnexion
utilisent la protection sans état de Symfony (`stateless_token_ids`), qui vérifie l'origine de la requête.

### Envoi des images

- `Media` accepte les fichiers JPEG, PNG et WebP de 2 Mo au maximum. Le contrôle porte sur le contenu du
  fichier, pas sur son extension.
- Le fichier reçoit un nom généré. Le nom d'origine n'est pas conservé, pour éviter les doublons et les
  noms dangereux.
- Les fichiers sont dans `public/uploads` et la base contient seulement leur chemin. FrankenPHP les sert
  sans exécuter PHP.
- À la suppression, le fichier est effacé après la mise à jour de la base. Si cette mise à jour échoue, le
  média garde son fichier.

Pour augmenter la taille maximale, modifier la contrainte de `Media` et ajouter `upload_max_filesize` et
`post_max_size` dans `frankenphp/conf.d/10-app.ini`.

### Requêtes et performances

La page « Invités » compte les médias dans la requête SQL qui liste les invités
(`UserRepository::findGuestsWithMediaCount()`). Compter dans le template avec `guest.medias|length`
lançait une requête par invité : 101 requêtes pour 100 invités, contre une seule aujourd'hui. Les mesures
sont dans le [rapport de performance](docs/rapport-performance.md).

La liste des médias de l'administration est paginée par 25.

### Migrations et import de la sauvegarde

La première migration (`Version20261219210058`) reproduit le schéma de l'ancien site. La commande
`app:legacy:import` s'appuie sur elle :

```mermaid
flowchart LR
    A[Base vide] --> B[Première migration :<br/>ancien schéma]
    B --> C[Insertion des données]
    C --> D[Copie des images]
    D --> E[Migrations suivantes :<br/>schéma actuel]
```

L'export SQL correspond toujours à l'ancien schéma. Il reste donc importable quand le schéma évolue, et
les données passent par les mêmes migrations qu'une base existante.

La commande accepte seulement les instructions `INSERT` attendues et vérifie les chemins des images.
L'insertion se fait dans une transaction : une ligne invalide annule toute l'insertion.

### Deux jeux de données

| Jeu | Fichier | Usage |
|---|---|---|
| Développement | `src/DataFixtures/AppFixtures.php` | Naviguer sur le site en local |
| Tests | `tests/Fixtures/TestFixtures.php` | Données de référence des tests, avec les cas particuliers (invité bloqué, album vide, invité sans média) |

Ils sont séparés pour que les données de développement puissent changer sans casser les tests. Chaque
média a son propre fichier, car supprimer un média supprime aussi son image.

### Docker et FrankenPHP

Le modèle symfony-docker donne le même environnement à tous les développeurs et sert aussi à construire
l'image de production. FrankenPHP remplace le couple serveur web et PHP-FPM par un seul conteneur.

Il fonctionne en mode *worker* : l'application reste en mémoire entre deux requêtes. Un service ne doit
donc pas garder de données propres à une requête dans ses propriétés. S'il doit le faire, il implémente
`Symfony\Contracts\Service\ResetInterface`.

### Interface

Bootstrap est chargé depuis un CDN et le style du site est dans `public/style.css`. Le projet n'a pas
d'étape de compilation JavaScript ou CSS, car il ne contient pas de JavaScript qui le justifie.

## Ajouter une fonctionnalité

Exemple : ajouter une date de prise de vue aux médias.

1. Ajouter la propriété et ses contraintes dans `src/Entity/Media.php`.
2. Générer la migration avec `make sf c='doctrine:migrations:diff'`, la relire, puis l'appliquer avec
   `make sf c='doctrine:migrations:migrate'`. La colonne doit accepter les médias existants, qui n'ont
   pas de date.
3. Ajouter le champ dans `src/Form/MediaType.php` et dans `templates/admin/media/add.html.twig`.
4. Afficher la date dans les templates concernés.
5. Compléter les fixtures et ajouter un test dans `tests/Functional/MediaManagementTest.php`.
6. Lancer `make check`, puis suivre la [procédure de contribution](CONTRIBUTING.md#procédure-de-contribution).

## Intégration continue

GitHub Actions (`.github/workflows/ci.yaml`) s'exécute à chaque push sur `main` ou `develop` et sur
chaque pull request :

- `Code quality` : fichiers Composer, PHP-CS-Fixer, PHPStan, lint du conteneur, des fichiers YAML et Twig ;
- `Tests` : mapping Doctrine, PHPUnit, et échec si le taux de lignes couvertes ne dépasse pas 70 %.

## Limites connues

- **Images d'un invité bloqué** : les pages ne les affichent plus, mais les fichiers restent accessibles
  par leur adresse directe dans `/uploads`.
- **Administration sur mobile** : le menu est masqué sur les écrans de moins de 768 px, sans bouton pour
  l'ouvrir.
- **Comptes** : l'administration ne permet pas de modifier un invité ni de changer un mot de passe.
- **Poids des images** : les images sont servies en taille d'origine, sans miniature. Les recommandations
  sont dans le [rapport de performance](docs/rapport-performance.md#recommandations).
- **Composants non utilisés** : Messenger, Mailer, Notifier et HttpClient sont installés, mais le code du
  site ne les utilise pas.
