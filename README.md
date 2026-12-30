# Ina Zaoui

Site portfolio de la photographe Ina Zaoui (Symfony, PostgreSQL), conteneurisé avec
[symfony-docker](https://github.com/dunglas/symfony-docker) (FrankenPHP).

## Prérequis

- [Docker Compose](https://docs.docker.com/compose/install/) v2.10 ou plus récent
- `make` (optionnel, raccourcis des commandes courantes)

## Installation

```bash
make start            # ou : docker compose build --pull && docker compose up --wait
```

Le site est ensuite disponible sur <https://localhost> (accepter le certificat auto-signé).
Les migrations sont appliquées au démarrage ; pour charger les données de développement :

```bash
make fixtures         # ou : docker compose exec php bin/console doctrine:fixtures:load
```

## Commandes utiles

| Commande | Rôle |
|---|---|
| `make help` | Liste toutes les commandes |
| `make up` / `make down` | Démarre / arrête les conteneurs |
| `make sh` | Shell dans le conteneur PHP |
| `make sf c=about` | Lance une commande `bin/console` |
| `make composer c='req vendor/package'` | Lance une commande Composer |
| `make fixtures` | Recharge la base avec les fixtures |
| `make test` | Lance PHPUnit |
| `make coverage` | Lance PHPUnit et génère le rapport de couverture |
| `make cs` / `make cs-fix` | Vérifie / corrige le style du code (PHP-CS-Fixer) |
| `make phpstan` | Lance l'analyse statique (PHPStan) |
| `make check` | Vérifications (style, lint, analyse statique, mapping Doctrine, tests) |

## Connexion

Les utilisateurs se connectent avec leur email. Pour se connecter avec le compte de Ina, il faut utiliser les identifiants suivants :
- email : `ina@zaoui.com`
- mot de passe : `password`

Avec les fixtures, les invités (`invite+1@example.com` à `invite+4@example.com`) ont aussi le mot de passe `password`.
Les invités importés depuis la sauvegarde n'ont pas de mot de passe : ils ne peuvent pas se connecter.

## Données

Vous trouverez dans le fichier `backup.zip` un dump SQL anonymisé de la base de données et toutes les images qui se trouvaient dans le dossier `public/uploads`.
Faudrait peut être trouver une meilleure solution car le fichier est très gros, il fait plus de 1Go.

Pour l'importer dans une base vide (schéma de la sauvegarde, données, images, puis migrations suivantes) :

```bash
unzip backup.zip -x '__MACOSX/*' -d backup
docker compose cp backup php:/tmp/backup
docker compose exec php bin/console app:legacy:import /tmp/backup
```

Pour repartir d'une base vide :

```bash
docker compose exec php bin/console doctrine:database:drop --force
docker compose exec php bin/console doctrine:database:create
```

## Tests

`make test` prépare une base dédiée (`app_test`), y charge le jeu de données de
`tests/Fixtures/TestFixtures.php`, puis lance PHPUnit :

- `tests/Unit` : classes testées sans base de données ;
- `tests/Integration` : repositories et commandes, avec la base de test ;
- `tests/Functional` : pages du site, avec des requêtes HTTP.

`make coverage` affiche aussi le taux de couverture et écrit le rapport détaillé dans
`coverage/index.html`. Le taux de lignes couvertes doit rester supérieur à 70 %.

## Intégration continue

GitHub Actions (`.github/workflows/ci.yaml`) s'exécute à chaque push sur `main` ou `develop`
et sur chaque pull request :

- `Code quality` : PHP-CS-Fixer, PHPStan, lint du conteneur, des fichiers YAML et Twig ;
- `Tests` : mapping Doctrine, PHPUnit, et échec si le taux de lignes couvertes ne dépasse pas 70 %.

## Production

`compose.prod.yaml` attend les variables `APP_SECRET` et `CADDY_MERCURE_JWT_SECRET`.
La valeur d'`APP_SECRET` présente dans `.env` est publique (versionnée) : ne jamais
l'utiliser en production. Voir la
[documentation symfony-docker](https://github.com/dunglas/symfony-docker/blob/main/docs/production.md).
