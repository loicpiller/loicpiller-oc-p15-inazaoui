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

## Commandes utiles

| Commande | Rôle |
|---|---|
| `make help` | Liste toutes les commandes |
| `make up` / `make down` | Démarre / arrête les conteneurs |
| `make sh` | Shell dans le conteneur PHP |
| `make sf c=about` | Lance une commande `bin/console` |
| `make composer c='req vendor/package'` | Lance une commande Composer |
| `make test` | Lance PHPUnit |
| `make check` | Vérifications (lint, mapping Doctrine, tests) |

## Connexion

Pour se connecter avec le compte de Ina, il faut utiliser les identifiants suivants :
- identifiant : `ina`
- mot de passe : `password`

## Données

Vous trouverez dans le fichier `backup.zip` un dump SQL anonymisé de la base de données et toutes les images qui se trouvaient dans le dossier `public/uploads`.
Faudrait peut être trouver une meilleure solution car le fichier est très gros, il fait plus de 1Go.

## Production

`compose.prod.yaml` attend les variables `APP_SECRET` et `CADDY_MERCURE_JWT_SECRET`.
La valeur d'`APP_SECRET` présente dans `.env` est publique (versionnée) : ne jamais
l'utiliser en production. Voir la
[documentation symfony-docker](https://github.com/dunglas/symfony-docker/blob/main/docs/production.md).
