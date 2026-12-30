# Rapport de performance du Front Office

Mesures du 29 décembre 2026, avant et après la correction de la page « Invités ».

## Résumé

- **La lenteur de la page « Invités » est corrigée.** Avec 100 invités, le serveur répond en 2 ms au lieu de 39 ms. Avec 1 000 invités, il répond en 15 ms au lieu de 449 ms.
- **La cause était un problème de requêtes N+1.** La page exécutait une requête SQL par invité et chargeait tous les médias du site pour en afficher le nombre. Elle exécute maintenant une seule requête.
- **Les autres pages n'ont pas changé.** Leur serveur répond en 1 ms environ.
- **Le poids des images est maintenant le principal problème.** Une page d'invité pèse 11,5 Mio et se charge en 9,4 s à 10 Mbit/s. Ce point n'est pas corrigé : voir les [recommandations](#recommandations).

## Méthode

### Outils

| Outil | Ce qu'il mesure | Raison du choix |
|---|---|---|
| Web Profiler de Symfony | Requêtes SQL et entités Doctrine chargées | Il montre la cause d'une lenteur |
| k6 | Temps de réponse du serveur et débit | Il répète les requêtes et donne des percentiles |
| Lighthouse | Affichage de la page dans Chrome | Il mesure ce que voit le visiteur |

New Relic n'a pas été retenu : cet outil sert à surveiller un site en production, alors que la comparaison demande des mesures répétables sur deux versions du code.

### Indicateurs

| Indicateur | Signification |
|---|---|
| Requêtes SQL | Nombre de requêtes exécutées pour produire la page |
| Temps de réponse, médiane et p95 | Attente avant le premier octet. 95 % des requêtes sont plus rapides que le p95 |
| Débit | Requêtes traitées par seconde avec 10 clients simultanés |
| FCP (*First Contentful Paint*) | Affichage du premier contenu |
| LCP (*Largest Contentful Paint*) | Affichage du plus grand élément visible. Google recommande 2,5 s au maximum |
| Chargement complet | Toutes les ressources de la page sont chargées, images comprises |
| Poids | Données téléchargées |

### Conditions

- Données : la sauvegarde du site, soit 100 invités avec 50 médias chacun, 50 médias d'Ina et 5 albums.
- Serveur : image Docker de production (`APP_ENV=prod`, FrankenPHP en mode worker), PostgreSQL 19, Docker sur Apple M2 avec 4 CPU.
- k6 : 200 requêtes par page avec un client, puis 12 s avec 10 clients. Le serveur est préchauffé par 100 requêtes. k6 tourne sur le même réseau Docker que le serveur.
- Lighthouse 13.9 : profil ordinateur, réseau limité à 10 Mbit/s avec 40 ms de latence, cache du navigateur vide, médiane de 5 passages.
- Profiler : environnement de développement. Ses temps sont plus longs qu'en production. Seuls les nombres de requêtes et d'entités sont repris ici.

La page « Invité » testée est `/guest/2` et la page d'album est `/portfolio/1`.

## Page « Invités » : origine et correction

### Origine

Le Profiler affiche 101 requêtes SQL sur `/guests` :

- 1 requête pour la liste des invités ;
- 100 requêtes identiques, une par invité, pour charger ses médias.

Ces 100 requêtes venaient du template, qui affichait le nombre de médias avec `guest.medias|length`. Pour compter les médias d'un invité, Doctrine chargeait tous les médias de cet invité et créait un objet pour chacun. Le coût augmentait donc avec le nombre d'invités et avec le nombre de médias.

### Correction

La base de données compte les médias, dans la requête qui liste les invités (`COUNT` et `GROUP BY`). La page utilise `UserRepository::findGuestsWithMediaCount()`, la méthode qui servait déjà à la liste des invités de l'administration, sans les invités bloqués.

Le contenu de la page est identique : mêmes invités, mêmes nombres, mêmes liens. La liste est maintenant triée par nom, alors que son ordre n'était pas défini auparavant.

### Résultat

| Indicateur (100 invités) | Avant | Après |
|---|---:|---:|
| Requêtes SQL | 101 | 1 |
| Entités Doctrine chargées | 5 100 | 100 |
| Temps de réponse, médiane | 39,4 ms | 2,0 ms |
| Temps de réponse, p95 | 43,1 ms | 2,5 ms |
| Temps de réponse, médiane, 10 clients | 102,1 ms | 5,0 ms |
| Débit, 10 clients | 96 req/s | 1 689 req/s |

### Évolution avec le nombre d'invités

Temps de réponse médian, avec 50 médias par invité. Les invités au-delà de 100 sont des données générées pour ce test.

| Invités | Avant | Après |
|---:|---:|---:|
| 10 | 4,1 ms | 0,8 ms |
| 100 | 38,9 ms | 1,8 ms |
| 500 | 216,9 ms | 7,2 ms |
| 1 000 | 448,8 ms | 15,1 ms |

Le temps augmente encore avec le nombre d'invités, car la page les affiche tous. Il est environ 30 fois plus court qu'avant avec 1 000 invités.

## Toutes les pages du Front Office

### Serveur

| Page | SQL avant | SQL après | Médiane avant | Médiane après | p95 avant | p95 après |
|---|---:|---:|---:|---:|---:|---:|
| Accueil `/` | 0 | 0 | 0,3 ms | 0,2 ms | 0,3 ms | 0,3 ms |
| **Invités `/guests`** | **101** | **1** | **39,4 ms** | **2,0 ms** | **43,1 ms** | **2,5 ms** |
| Invité `/guest/2` | 2 | 2 | 0,9 ms | 0,9 ms | 1,7 ms | 2,0 ms |
| Portfolio `/portfolio` | 3 | 3 | 1,0 ms | 1,1 ms | 2,0 ms | 2,2 ms |
| Album `/portfolio/1` | 3 | 3 | 0,8 ms | 0,8 ms | 1,7 ms | 1,6 ms |
| Qui suis-je ? `/about` | 0 | 0 | 0,3 ms | 0,3 ms | 0,9 ms | 1,0 ms |

Le code des autres pages n'a pas été modifié : leurs écarts sont des variations de mesure.

### Navigateur

| Page | FCP avant | FCP après | LCP avant | LCP après | Chargement avant | Chargement après | Poids | Requêtes HTTP |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| Accueil | 0,31 s | 0,29 s | 5,24 s | 5,26 s | 5,07 s | 5,08 s | 6,1 Mio | 10 |
| **Invités** | 0,25 s | 0,25 s | 0,25 s | 0,25 s | 0,28 s | 0,28 s | 0,1 Mio | 8 |
| Invité | 0,30 s | 0,31 s | 0,31 s | 0,33 s | 9,36 s | 9,35 s | 11,5 Mio | 58 |
| Portfolio | 0,30 s | 0,31 s | 2,71 s | 2,94 s | 8,39 s | 8,41 s | 10,3 Mio | 58 |
| Album | 0,30 s | 0,31 s | 0,39 s | 0,38 s | 1,95 s | 1,95 s | 2,3 Mio | 18 |
| Qui suis-je ? | 0,26 s | 0,27 s | 0,32 s | 0,33 s | 0,31 s | 0,32 s | 0,3 Mio | 9 |

Lecture des résultats :

- **Invités** : avec 100 invités et un seul visiteur, le gain du serveur (environ 40 ms) ne se voit pas dans le navigateur. L'affichage dépend surtout du chargement des feuilles de style. Le gain devient visible quand le nombre d'invités ou de visiteurs simultanés augmente.
- **Accueil** : le LCP est deux fois plus long que la limite recommandée. L'image `home.jpeg` pèse 6 Mio et mesure 4096 × 2803 pixels, alors qu'elle occupe la moitié de la largeur de la page.
- **Invité et Portfolio** : les 50 images sont téléchargées dès l'ouverture, en taille d'origine, même celles qui sont plus bas dans la page. Le LCP du portfolio dépasse aussi 2,5 s.

## Recommandations

Ces points ne font pas partie de la correction. Ils sont classés par priorité.

1. **Réduire `home.jpeg`** : redimensionner l'image à sa taille d'affichage et la convertir en WebP. C'est la cause du LCP de l'accueil.
2. **Charger les images à la demande** : ajouter `loading="lazy"` et des dimensions aux images des pages « Invité » et « Portfolio ». Le navigateur ne télécharge alors que les images proches de la zone visible.
3. **Créer des miniatures** : générer une version réduite de chaque média à l'envoi, et l'utiliser dans les grilles.
4. **Mettre les images en cache** : le serveur n'envoie pas d'en-tête `Cache-Control` pour les images. Le navigateur peut donc les redemander au serveur lors des visites suivantes.
5. **Paginer la page « Invités »** si le site atteint plusieurs centaines d'invités, car la taille de la page augmente avec leur nombre.

## Limites

- Le serveur, la base de données et les outils tournent sur la même machine. Les temps en production seront différents. Les écarts entre avant et après restent comparables, car les conditions sont identiques.
- Bootstrap et les polices viennent de serveurs externes. Leur temps de réponse influence le FCP.
- Les mesures du navigateur concernent un écran d'ordinateur, pas un mobile.
