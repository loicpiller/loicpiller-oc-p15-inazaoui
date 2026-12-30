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
- [Intégration continue](#intégration-continue)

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

## Intégration continue

GitHub Actions (`.github/workflows/ci.yaml`) s'exécute à chaque push sur `main` ou `develop` et sur
chaque pull request :

- `Code quality` : fichiers Composer, PHP-CS-Fixer, PHPStan, lint du conteneur, des fichiers YAML et Twig ;
- `Tests` : mapping Doctrine, PHPUnit, et échec si le taux de lignes couvertes ne dépasse pas 70 %.
