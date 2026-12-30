# Contribuer au projet

Ce document fixe les règles de contribution. L'installation, l'architecture et les choix
d'implémentation sont décrits dans le [README](README.md).

- [En bref](#en-bref)
- [Branches](#branches)
- [Commits](#commits)
- [Procédure de contribution](#procédure-de-contribution)
- [Validation d'une contribution](#validation-dune-contribution)
- [Bonnes pratiques](#bonnes-pratiques)
- [Signaler un bug](#signaler-un-bug)

## En bref

1. Créer une branche depuis `develop`.
2. Écrire le code et ses tests.
3. Lancer `make check`.
4. Ouvrir une pull request vers `develop`.
5. Fusionner quand la CI est verte et que la relecture est approuvée.

## Branches

| Branche | Rôle |
|---|---|
| `main` | Version stable. Elle reçoit uniquement des pull requests venant de `develop` |
| `develop` | Branche d'intégration. Toutes les contributions partent d'elle et y reviennent |
| `<type>/<description>` | Branche de travail, pour un seul sujet |

Ne pas pousser de commit directement sur `main` ou `develop`.

La description d'une branche de travail est en anglais, en minuscules, avec des tirets :

| Type | Usage | Exemple |
|---|---|---|
| `feat` | Nouvelle fonctionnalité | `feat/guest-management` |
| `fix` | Correction de bug | `fix/media-upload-validation` |
| `perf` | Amélioration des performances | `perf/guests-page` |
| `refactor` | Réorganisation du code sans changement de comportement | `refactor/cleanup` |
| `test` | Ajout ou correction de tests | `test/front-office` |
| `docs` | Documentation | `docs/contributing` |
| `ci` | Intégration continue | `ci/github-actions` |
| `chore` | Outils et maintenance | `chore/docker` |
| `upgrade` | Montée de version majeure ou mineure | `upgrade/symfony-8.2` |

## Commits

Les messages suivent [Conventional Commits](https://www.conventionalcommits.org/fr/v1.0.0/),
en anglais, sur une seule ligne :

```text
<type>(<scope>): <description>
```

- **type** : `feat`, `fix`, `perf`, `refactor`, `test`, `docs`, `style`, `build`, `ci` ou `chore` ;
- **scope** : la partie du projet concernée, par exemple `media`, `album`, `guest`, `security`,
  `front`, `docker`, `deps` ou `readme` ;
- **description** : à l'impératif, sans majuscule au début ni point à la fin.

Exemples tirés de l'historique :

```text
feat(security): reject blocked guests at login
fix(media): validate type and size of uploaded images
perf(front): count guest media in a single query
test(album): reproduce known album management bugs
build(deps): upgrade symfony to 8.2
```

À éviter :

```text
update                     # ne dit pas ce qui change
fix bug                    # ni type, ni scope, ni description utile
feat(media): add upload validation and fix album deletion   # deux sujets : deux commits
```

Un commit contient un seul changement. Le reformatage du code va dans un commit `style` séparé.
Le contexte et les raisons du changement vont dans la description de la pull request.

## Procédure de contribution

### 1. Préparer la branche

[Installer le projet](README.md#installation), puis partir de `develop` à jour :

```bash
git switch develop
git pull
git switch -c feat/ma-fonctionnalite
```

### 2. Développer

- Écrire les tests avec le code (voir [Tests](#tests)).
- Pour un bug, écrire d'abord un test qui le reproduit et vérifier que ce test échoue.
  Corriger ensuite le code jusqu'à ce que le test passe.
- Mettre à jour le README si une commande, une règle métier ou un choix technique change.

### 3. Vérifier

```bash
make cs-fix     # corrige le style du code
make check      # style, conteneur, PHPStan, YAML, Twig, mapping Doctrine, tests
make coverage   # taux de couverture
```

### 4. Ouvrir la pull request

```bash
git push -u origin feat/ma-fonctionnalite
```

Ouvrir la pull request vers `develop`. Sa description indique :

- ce qui change pour l'utilisateur ou pour les développeurs ;
- la raison du changement, avec un lien vers l'issue si elle existe ;
- la manière de tester ;
- les actions à prévoir au déploiement : migration, variable d'environnement, commande ;
- une capture d'écran si l'affichage change.

Une pull request traite un seul sujet. Une petite pull request est relue plus vite et mieux.

### 5. Suivre la relecture

Répondre à chaque commentaire, par une correction ou une explication. Si `develop` a avancé et
crée des conflits, mettre la branche à jour et relancer `make check`.

## Validation d'une contribution

Une pull request est fusionnée quand toutes ces conditions sont remplies :

- [ ] les deux jobs de la CI, `Code quality` et `Tests`, sont verts ;
- [ ] le taux de lignes couvertes reste supérieur à 70 % (la CI échoue sinon) ;
- [ ] le changement est couvert par des tests ;
- [ ] au moins une personne autre que l'auteur a approuvé la pull request ;
- [ ] tous les commentaires de relecture sont traités ;
- [ ] la documentation est à jour.

Si le projet n'a qu'un seul développeur, il relit lui-même le diff complet sur GitHub avant de
fusionner. Les autres conditions ne changent pas.

La personne qui relit vérifie en particulier :

- **le comportement** : le code répond au besoin, y compris dans les cas d'erreur ;
- **la sécurité** : droits d'accès, jeton CSRF, validation des données reçues ;
- **les données** : la migration conserve les données existantes ;
- **les performances** : le nombre de requêtes SQL n'augmente pas avec le nombre de lignes affichées ;
- **la lisibilité** : le code se comprend sans explication orale.

La fusion se fait avec un commit de fusion (« Create a merge commit »), qui conserve les commits
de la branche. Supprimer ensuite la branche de travail.

Pour publier une version stable, ouvrir une pull request de `develop` vers `main`. Les mêmes
conditions s'appliquent.

## Bonnes pratiques

### Outils d'analyse

| Outil | Commande | Règle |
|---|---|---|
| PHP-CS-Fixer | `make cs`, `make cs-fix` | Standard `@Symfony` (`.php-cs-fixer.dist.php`) |
| PHPStan | `make phpstan` | Niveau 5, avec les extensions Symfony et Doctrine (`phpstan.dist.neon`) |
| Linters Symfony | `make check` | Conteneur de services, fichiers YAML et Twig |
| Doctrine | `make check` | Le mapping correspond au schéma de la base |

- Corriger la cause d'une erreur PHPStan. Ne pas l'ignorer avec `@phpstan-ignore`, et ne pas
  baisser le niveau. Si une exception est nécessaire, expliquer pourquoi dans un commentaire.
- Ne pas désactiver une vérification de la CI pour faire passer une pull request.

### Tests

Choisir le type de test selon le code à vérifier :

| Dossier | À utiliser pour | Classe de base |
|---|---|---|
| `tests/Unit` | Une classe sans base de données | `TestCase` |
| `tests/Integration` | Un repository ou une commande | `KernelTestCase` |
| `tests/Functional` | Une page, un formulaire, un droit d'accès | `WebTestCase` |

- Tester aussi les cas refusés : utilisateur anonyme, invité sur une page d'Ina, saisie invalide,
  jeton CSRF absent, identifiant inconnu.
- Utiliser `$client->loginUser($user)` pour connecter un utilisateur, sauf pour tester la connexion.
- Garder les tests indépendants. Les données de `tests/Fixtures/TestFixtures.php` sont chargées une
  seule fois, avant tous les tests : un test qui modifie des données crée les siennes, puis les supprime.
- Donner au test un nom qui décrit le comportement, par exemple `testUploadRejectsFileThatIsNotAnImage`.
- Ne pas supprimer ni désactiver un test qui échoue sans en avoir compris la raison.

Pour lancer une partie des tests :

```bash
make test c="--filter FrontTest"
make test c="tests/Unit"
```

### Code

- Utiliser d'abord un composant Symfony ou une fonction existante du projet avant d'ajouter une
  dépendance.
- Préférer les attributs PHP (`#[Route]`, `#[IsGranted]`, `#[AsCommand]`) aux fichiers YAML.
- Écrire le code et les commentaires en anglais, et les textes affichés en français.
- Commenter seulement ce que le code ne peut pas dire : une raison ou une contrainte.
- Limiter le diff au sujet : pas de renommage ni de reformatage sans rapport.
- Placer les requêtes Doctrine dans les repositories, pas dans les contrôleurs ni les templates.

### Sécurité

- Protéger chaque nouvelle page d'administration : `#[IsGranted('ROLE_ADMIN')]`, ou un voter si le
  droit dépend de l'objet. La règle `^/admin` demande seulement d'être connecté.
- Utiliser la méthode POST et un jeton CSRF pour toute action qui modifie des données.
- Valider les données côté serveur avec des contraintes `Assert`. La validation du navigateur peut
  être contournée.
- Ne jamais versionner de secret ni de données personnelles : pas de mot de passe réel, pas de
  fichier `.env.local`, pas de sauvegarde de la base.

### Base de données

Après une modification d'entité, générer la migration, la relire, puis l'appliquer :

```bash
make sf c='doctrine:migrations:diff'
make sf c='doctrine:migrations:migrate'
```

- Ne pas modifier une migration déjà fusionnée : en créer une nouvelle.
- Écrire une migration qui fonctionne avec une base remplie. Une colonne obligatoire a besoin d'une
  valeur par défaut pour les lignes existantes.
- Garder l'import de la sauvegarde fonctionnel. `app:legacy:import` crée le schéma d'origine, insère
  les données, puis applique les migrations suivantes : chacune doit accepter ces données.
- Mettre à jour les deux jeux de données si besoin : `src/DataFixtures/AppFixtures.php` pour le
  développement et `tests/Fixtures/TestFixtures.php` pour les tests.

### Performances

- Contrôler le nombre de requêtes SQL dans la barre du Profiler de Symfony.
- Compter ou agréger en SQL. Une relation parcourue dans une boucle Twig peut lancer une requête par
  ligne (problème N+1).
- Mesurer avant et après une optimisation, et donner les chiffres dans la pull request.

### Dépendances

- Passer par Composer dans le conteneur : `make composer c='require vendor/package'`.
- Versionner `composer.json`, `composer.lock` et `symfony.lock` ensemble.
- Mettre les montées de version dans une branche séparée des fonctionnalités.

## Signaler un bug

Pour un bug, ouvrir une issue avec les étapes pour le reproduire, le résultat attendu et le résultat
obtenu. Ajouter le message d'erreur s'il existe (`make logs`, ou le Profiler sur `/_profiler`).
