# Plan technique — Voir à quel rythme un flux publie et dans quelles rubriques

> **But** : figer le comment technique des statistiques d'un flux : où vivent les compteurs, comment ils restent justes, comment la page d'un flux les montre, et dans quel ordre les livrer.
> **Registre** : technique
> **Story** : `forge/story/011-f-statistiques-flux/`
> **Amont** : `pitch.md`

## Approche retenue

Les statistiques se lisent dans deux tables de compteurs dérivés des articles : `feed_day` compte les articles d'un flux par jour UTC, et `feed_section` compte les articles d'un flux par site et par préfixe de chemin, avec la date du premier. Elles sont tenues dans la transaction qui écrit les articles (`ArticleRepository::record`). Une arrivée incrémente le jour de l'article et chacun des préfixes de son adresse, et une adresse d'article qui change déplace ses préfixes. La migration qui crée les tables les remplit pour les articles déjà gardés, avec la même fonction de découpage. Recalculer l'arbre à l'affichage coûte 0,4 s par an de quotidien (mesure ci-dessous) et grandit sans fin, puisque les articles ne sont jamais effacés. Les compteurs coûtent à l'écriture le nombre d'arrivées, et à la lecture le nombre de jours et de rubriques du flux.

L'affichage est un Live Component, `FeedStatistics`, que la liste d'un flux rend sous l'adresse du site seulement sur `/feeds/{key}`, sans `before` ni `after`, comme `CategoryBar` n'est rendu que pour « Articles » et une catégorie. Il lit les compteurs en deux requêtes, et calcule en PHP le résumé, les seuils de couleur, les années disponibles et l'arbre (rubriques d'un seul article retirées, « Sans rubrique », niveau du site). Enfant de `ArticleList`, il n'est pas re-rendu par les actions de la liste (étoile, « Actualiser », « Marquer la page comme lue ») : « Statistiques » reste ouvert. Le choix d'une année est une action du composant, sans recharger la page. Le calendrier est une grille ARIA rendue par le serveur, qu'un petit contrôleur Stimulus parcourt au clavier, et dont une ligne de légende donne le jour survolé, touché ou sélectionné.

**Mesure** (`/tmp/rssbase-bench/bench.php`, SQLite et PHP du dev shell, un flux de 55 000 articles parmi 255 000) :

| Calcul à l'affichage | Temps | Plan de requête |
|---|---|---|
| Articles par jour sur un an (365 jours) | 46 ms | `SEARCH article USING COVERING INDEX idx_article_feed_published (feed_id=?)`, `USE TEMP B-TREE FOR GROUP BY` |
| Lecture des 55 000 adresses | 106 ms | `SEARCH article USING INDEX idx_article_feed_published (feed_id=?)` |
| Découpage en rubriques (`Uri\WhatWg\Url`) | 287 ms | arbre de 22 rubriques, 1,6 Ko |

### Mécanismes mobilisés

- **Compteurs dans la transaction de `ArticleRepository::record`** : toutes les écritures d'articles y passent déjà, et `published_at` ne change jamais, donc les compteurs par jour ne dérivent pas. La même transaction rend les compteurs cohérents avec les articles, y compris après l'arrêt d'un worker.
- **Upsert SQLite (`INSERT … ON CONFLICT … DO UPDATE`)** : c'est le motif de `record()`. Il incrémente un compteur sans le lire d'abord, sur des clés uniques `(feed_id, day)` et `(feed_id, site, path)`.
- **`postUp()` d'une migration générée** : les `addSql()` s'exécutent après `up()`. Le remplissage doit donc lire les articles une fois les tables créées. Il appelle une classe statique qui prend la `Connection`, que les tests d'intégration appellent aussi.
- **Live Component enfant** : c'est le précédent de `CategoryBar` dans `ArticleList`. Un enfant dont les props ne changent pas n'est pas re-rendu avec son parent. L'année est une `LiveProp` non modifiable par le client, posée par une `LiveAction` qui la valide.
- **`Uri\WhatWg\Url`** : comme `App\Article\LinkedSite`, dont le découpage reprend la règle du site sans « www. ».
- **Intl (`IntlCalendar`, `IntlDateFormatter`, messages ICU)** : le premier jour de la semaine, les noms des mois et les nombres (« 8,4 », « 8.4 ») suivent la langue du site.
- **Contrôleur Stimulus** : roving tabindex dans la grille (flèches, Début, Fin) et ligne de légende, sans dépendance. `<details>` ouvre et ferme sans JavaScript, comme le menu (`disclosure_controller.js`).

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Recalculer l'arbre à chaque affichage | 0,4 s par an de quotidien, coût qui grandit avec l'historique, payé à chaque ouverture de la page. |
| Cache partagé vidé par la lecture qui apporte des articles (comme `cache.site_icons`) | Un quotidien lu chaque heure fait payer le recalcul complet au premier lecteur de chaque heure, 1 s après deux ou trois ans d'historique. |
| Recalcul complet par le worker après chaque lecture | Le worker unique relit chaque heure l'historique de chaque flux actif, au détriment des lectures. |
| Jours dans le fuseau du navigateur | Impossible avec des compteurs par jour tenus d'avance, et SQLite ne connaît pas les changements d'heure. L'UTC est dit dans la légende. |
| Composant Twig avec des liens `?year=` | Chaque action de la liste le re-rendrait et refermerait le `<details>` ouvert, et changer d'année rechargerait la page. |
| Infobulle flottante, ou cases de 44 pt au toucher | L'infobulle déborde du conteneur qui défile et cache les cases voisines. Des cases de 44 pt font 2 300 pt de large pour une année. |
| Remplissage par une commande ou par le worker | L'étape serait manuelle en production, ou le bloc faux jusqu'au passage du worker. |

## Modèle de données

Les deux tables sont des données dérivées des articles, recalculables : elles ne portent aucune donnée d'un compte, aucun cloisonnement ne s'y applique, et leurs lignes sont les mêmes pour tous les lecteurs du flux. Comme pour `unread_article` et `read_article`, SQLite n'applique pas ici les clés étrangères : `FeedRepository::eraseForgotten` les efface explicitement avec les articles d'un flux oublié.

### Nouvelle structure `FeedDay`

`app/src/Entity/FeedDay.php`, table `feed_day` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `id` | entier, auto (`feed_day_id`) | non | |
| `feedId` | entier (`feed_id`), sans relation | non | effacé avec le flux par `eraseForgotten` ; une relation ajouterait un index que `uniq_feed_day` couvre |
| `day` | date (`day`) | non | jour UTC de `article.published_at` |
| `articleCount` | entier (`article_count`) | non | > 0, la ligne s'efface à 0 |

Unicité `uniq_feed_day (feed_id, day)`, la cible de l'upsert, qui sert aussi la lecture de tous les jours d'un flux dans l'ordre.

### Nouvelle structure `FeedSection`

`app/src/Entity/FeedSection.php`, table `feed_section` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `id` | entier, auto (`feed_section_id`) | non | |
| `feedId` | entier (`feed_id`), sans relation | non | effacé avec le flux par `eraseForgotten` ; une relation ajouterait un index que `uniq_feed_section` couvre |
| `site` | chaîne 253 (`site`) | non | hôte en Unicode sans « www. », `''` pour un article sans adresse web |
| `path` | chaîne 2048 (`path`) | non | préfixe décodé, `/sport/tennis-de-table/`. `''` compte tous les articles du site |
| `articleCount` | entier (`article_count`) | non | > 0, la ligne s'efface à 0 |
| `firstPublishedAt` | datetime immuable (`first_published_at`) | non | le plus ancien `published_at` compté, qui ne recule jamais |

Unicité `uniq_feed_section (feed_id, site, path)`. Chaque article compte dans la ligne `path = ''` de son site, puis dans chacun de ses préfixes. Les règles de lecture en découlent : un préfixe compté 1 n'est pas une rubrique (règle 18 du pitch) et son article compte déjà dans le préfixe parent ; « Sans rubrique » vaut le compte du site moins la somme de ses rubriques de premier niveau affichées ; le niveau du site s'affiche quand le flux a plus d'une ligne `path = ''`.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Feed/Statistics/ArticleSections.php` | Découpe une adresse d'article en site et en préfixes, selon les règles 15 à 19 du pitch : dernier segment retiré, barre finale, requête et ancre ignorées, arrêt au premier segment fait de chiffres, segments décodés quand le résultat est de l'UTF-8 valide. |
| `app/src/Feed/Statistics/SectionCounts.php` | Additionne les sites et préfixes d'articles, avec la date du plus ancien : partagé par le remplissage et l'écriture. |
| `app/src/Feed/Statistics/StatisticsRebuild.php` | Recalcule les compteurs d'un flux, ou de tous, depuis les articles, avec une `Connection` : appelée par le `postUp()` de la migration et par les tests. |
| `app/src/Entity/FeedDay.php` | Compteur d'articles d'un flux par jour UTC (mapping seul). |
| `app/src/Entity/FeedSection.php` | Compteur d'articles d'un flux par site et préfixe, avec le premier article (mapping seul). |
| `app/src/Repository/FeedStatisticsRepository.php` | Incrémente et décrémente les compteurs dans la transaction de `record()`, et lit les jours et les rubriques d'un flux. |
| `app/src/Feed/Statistics/FeedStatistics.php` | Le résultat lu : résumé (total, premier jour, moyenne), seuils des quatre niveaux (quartiles des jours non vides de tout l'historique), années disponibles. |
| `app/src/Feed/Statistics/ActivityLevels.php` | Les quatre niveaux d'un jour, par les quartiles des jours du flux. |
| `app/src/Feed/Statistics/CalendarDay.php` | Un jour du calendrier. |
| `app/src/Feed/Statistics/Section.php` | Une ligne de l'arbre des rubriques. |
| `app/src/Feed/Statistics/ActivityCalendar.php` | Les semaines d'une période (12 derniers mois ou une année), chaque case avec son jour, son nombre, son niveau, ou hors période (avant le premier article, après aujourd'hui), et les mois à leurs colonnes. |
| `app/src/Feed/Statistics/SectionTree.php` | L'arbre des rubriques à partir des lignes de `feed_section` : rubriques d'un seul article retirées, part du flux, débit depuis le premier article (une décimale, « moins de 0,1 » en dessous), tri par nombre puis par nom, « Sans rubrique », niveau du site. |
| `app/src/Twig/Components/FeedStatistics.php` | Live Component : vérifie que le compte suit le flux, lit ses statistiques, `LiveAction` du choix de l'année. |
| `app/templates/components/FeedStatistics.html.twig` | Ligne de résumé et `<details>` « Statistiques ». |
| `app/templates/feeds/_activity_calendar.html.twig` | Sélecteur d'années, grille `role="grid"`, ligne du jour, légende « Moins … Plus », texte « Jours en UTC ». |
| `app/templates/feeds/_sections.html.twig`, `_section.html.twig` | Arbre des rubriques en listes imbriquées. |
| `app/assets/controllers/activity_grid_controller.js` | Roving tabindex dans la grille (flèches, Début, Fin), et ligne du jour au survol, au toucher et au focus. |
| `app/src/Migrations/VersionYYYYMMDDHHMMSS.php` | Générée par `make:migration` pour les deux tables, avec un `postUp()` qui appelle `StatisticsRebuild`. |
| `app/tests/Unit/Feed/ArticleSectionsTest.php` | Les adresses du pitch (Ouest-France, Le Monde, L'Équipe, blog daté), racine, barre finale, requête, ancre, segments encodés, UTF-8 invalide, adresse non web, « www. ». |
| `app/tests/Unit/Feed/SectionTreeTest.php` | Rubriques d'un seul article, « Sans rubrique », un et deux sites, part, débit depuis le premier article, débit sous 0,1, ordre à égalité. |
| `app/tests/Unit/Feed/FeedStatisticsTest.php` | Résumé, niveaux, années, jours d'avant 1991. |
| `app/tests/Unit/Feed/ActivityCalendarTest.php` | 12 derniers mois et année passée, premier jour de la semaine selon la langue, cases avant le premier article et après aujourd'hui, seuils des niveaux, jours tous égaux. |
| `app/tests/Integration/Repository/FeedStatisticsRepositoryTest.php` | Compteurs après une lecture qui apporte des articles, une relecture sans arrivée, une adresse changée, un flux oublié effacé, et `StatisticsRebuild` égal aux compteurs tenus. |
| `app/tests/Functional/FeedStatisticsTest.php` | Bloc sur `/feeds/{key}`, absent avec `?before`, sur « Articles », sur une catégorie et pour un flux sans article. Flux qui ne répond plus. Ancienne adresse non comptée. Choix d'une année. Flux non suivi refusé par le composant. Libellés en anglais. |
| `app/tests/Functional/FeedStatisticsComponentTest.php` | Choix d'une année, flux non suivi, part sous 1 %, deux comptes, nombres selon la langue. |
| `app/tests/E2E/FeedStatisticsBrowserTest.php` | « Statistiques » reste ouvert après une étoile, flèches dans la grille et ligne du jour, défilement du seul calendrier à 390 pt ouvert sur les semaines récentes. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/src/Repository/ArticleRepository.php` | `findKnown()` renvoie aussi `url`. `record()` reçoit les adresses changées et appelle `FeedStatisticsRepository` dans sa transaction, pour les arrivées et pour les adresses changées. |
| `app/src/Feed/Refresh/ArticleRecorder.php` | Passe à `record()` les articles connus tels que `findKnown()` les donne ; `FeedStatisticsRepository::moveAddresses` y relève les adresses changées. |
| `app/src/Repository/FeedRepository.php` | `eraseForgotten()` efface aussi `feed_day` et `feed_section` des flux oubliés, avant le flux. |
| `app/src/Article/LinkedSite.php` | La règle du site sans « www. » devient partagée avec `ArticleSections`, pour un seul endroit qui la dit. |
| `app/templates/components/ArticleList.html.twig` | Sous le lien `feed-site`, rend `<twig:FeedStatistics :feed="feed" />` sur la page des articles les plus récents d'un flux (`page.newer` nul). |
| `app/assets/styles/app.css` | Couleurs des niveaux (`--activity-0` à `4`) et style des cases par `data-level`. |
| `app/translations/messages+intl-icu.fr.yaml` | Résumé, « Statistiques », « 12 derniers mois », légende, jour d'une case, rubrique, « Sans rubrique », débits. |
| `app/translations/messages+intl-icu.en.yaml` | Les mêmes en anglais. |
| `app/tests/Integration/AddsArticles.php` | Après l'insertion directe d'articles, appelle `StatisticsRebuild` pour leur flux, pour que les tests qui l'utilisent voient des compteurs justes. |
| `forge/glossaire.md` | Ajoute « Statistiques d'un flux » et « Rubrique ». Corrige « Date d'un article » : avec JavaScript, la date exacte est écrite dans le fuseau du navigateur, pas en UTC (`relative_date_controller.js`). |
| `AGENTS.md` | Règles du domaine : les compteurs `feed_day` et `feed_section`, tenus par `record()`, remplis par la migration, effacés avec les flux oubliés. |

## Hors scope

- **Journal des lectures d'un flux** : il distinguerait les jours où RssBase ne lisait pas le flux. Aucune donnée ne le permet aujourd'hui (les lectures horaires portent `DisableMonitoringStamp`, `Readings.php:67`), et le pitch accepte l'option (a).
- **Jours dans le fuseau du lecteur** : écarté, voir les alternatives.
- **Cache applicatif des statistiques** : les compteurs suffisent, sans pool à vider.
- **Chargement du calendrier au dépliage** : réservé au cas où le poids mesuré l'exige (questions ouvertes).
- **Mise à jour de `forge/stack.md`** : ses entités et migrations se réalignent par `/forge:stack`, pas à la main.
- **Commande de reconstruction en production** : `StatisticsRebuild` n'est appelée que par la migration et les tests. Une commande viendra si une dérive est constatée.

## Impacts transverses

- **Cloisonnement des données** : aucune donnée d'un compte. Les compteurs sont ceux du flux. Le composant vérifie par `FollowedFeeds::find()` que le compte suit le flux, comme `FeedsController::show`, car sa prop `feed` revient du navigateur. Un flux suivi en privé ne montre ses rubriques et ses sites qu'à ses lecteurs.
- **Déclinaisons / thèmes** : le seul thème est sombre (`app/assets/styles/app.css:68`). Les quatre niveaux et la case vide sont choisis sur ce fond et vérifiés avec le validateur de la skill `dataviz`. La couleur n'est jamais seule : chaque case porte son nombre dans son libellé.
- **Traduction / i18n** : messages ICU fr et en, nombres avec une décimale (`::.0`), dates `medium`, pluriels. Noms des mois par `IntlDateFormatter`, premier jour de la semaine par `IntlCalendar`, selon la langue du site.
- **API / exposition externe** : non. Le lexicon ne change pas.
- **Droits d'accès** : inchangés. La page reste en 404 pour un flux non suivi, et le composant ne rend rien pour un flux que le compte ne suit pas.
- **Emails / notifications** : non.
- **Migration de données** : création de deux tables, puis remplissage depuis tous les articles dans `postUp()`, dans la transaction `--all-or-nothing` du démarrage de l'image de production (`infra/packages/docker-image-prod.nix:50`). Estimation : environ 2 s pour 300 000 articles.
- **Comportement par défaut** : la ligne de résumé s'affiche pour tout flux qui a un article, et « Statistiques » est replié. Les autres pages ne changent pas.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `ArticleSections` | unit | Les exemples du pitch donnent les préfixes attendus. Racine, barre finale, requête, ancre, segment fait de chiffres, segment encodé, UTF-8 invalide, adresse `mailto:` ou absente, « www. ». |
| `SectionTree` | unit | Une rubrique d'un seul article disparaît dans son parent, « Sans rubrique » vient en dernier, niveau du site à deux sites seulement, part de tout le flux à tous les niveaux, débit depuis le premier article de la rubrique (au moins un jour), « moins de 0,1 », ordre à égalité. |
| `ActivityCalendar`, `FeedStatistics` | unit | 53 semaines finissant aujourd'hui, année civile, lundi en fr et dimanche en en, cases hors période, quartiles des jours non vides, flux dont tous les jours sont égaux, moyenne depuis le premier jour. |
| `FeedStatisticsRepository`, `ArticleRepository::record` | intégration | Une lecture qui apporte des articles incrémente jour et préfixes, une relecture ne compte rien deux fois, une adresse changée déplace ses préfixes et efface les lignes à zéro, `eraseForgotten` efface les compteurs, `StatisticsRebuild` retrouve exactement les compteurs tenus. |
| Requêtes de `FeedStatisticsRepository` | intégration (EXPLAIN) | Sur un flux de 55 000 articles parmi 250 000 : lecture des jours et des rubriques par `uniq_feed_day` et `uniq_feed_section`, sans parcours de table, upserts par la clé unique. |
| `FeedStatistics` (composant), `/feeds/{key}` | functional | Bloc présent et replié, absent avec `?before`, sur « Articles », sur une catégorie, sans article. Présent pour un flux qui ne répond plus. Ancienne adresse non comptée. `showYear` rend l'année et ouvre le bloc. Flux non suivi : rien. Libellés et nombres en anglais. |
| Page d'un flux dans Chromium | e2e | Bloc ouvert, étoile mise sur un article : le bloc reste ouvert. Tabulation dans la grille, flèches, ligne du jour. À 390 pt, le calendrier défile seul et s'ouvre sur les semaines récentes. |

**Hors scope tests** :

- Pas de test qui exécute la migration : son `postUp()` n'appelle que `StatisticsRebuild`, testée directement.
- Pas de test visuel des couleurs : elles sont vérifiées par le validateur de `dataviz` et sur captures à l'implémentation.
- Pas de test du mode worker de FrankenPHP : le composant ne garde aucun état entre deux requêtes, ce que l'audit d'Igor vérifie.

## Ordre d'exécution

1. [x] **Découpage d'une adresse**
   - Objectif : `ArticleSections` donne le site et les préfixes d'une adresse selon les règles 15 à 19 du pitch, et `LinkedSite` partage la règle du « www. ».
   - Fichiers : `ArticleSections.php`, `LinkedSite.php`, `ArticleSectionsTest.php`.
   - Vérification : `castor qa:phpunit` sur les tests unitaires, Mago.
   - Commitable seule : oui.

2. [x] **Tables, migration et remplissage**
   - Objectif : `feed_day` et `feed_section` existent et sont remplies depuis les articles déjà gardés.
   - Fichiers : `FeedDay.php`, `FeedSection.php`, `StatisticsRebuild.php`, la migration générée par `make:migration` puis complétée d'un `postUp()`.
   - Vérification : `doctrine:migrations:migrate` sur la base de dev, `doctrine:schema:validate`, comptes égaux à ceux d'un `GROUP BY` sur `article`.
   - Commitable seule : oui.

3. [x] **Compteurs tenus à l'écriture**
   - Objectif : chaque lecture tient les compteurs dans sa transaction, l'adresse changée comprise, et l'effacement d'un flux oublié les efface.
   - Fichiers : `FeedStatisticsRepository.php` (écriture), `ArticleRepository.php`, `ArticleRecorder.php`, `FeedRepository.php`, `AddsArticles.php`, `FeedStatisticsRepositoryTest.php`.
   - Vérification : tests d'intégration, dont l'égalité avec `StatisticsRebuild`, et la suite `default` entière (`AddsArticles` est partagé).
   - Commitable seule : oui.

4. [x] **Lecture et modèles de vue**
   - Objectif : résumé, seuils, années, calendrier et arbre construits à partir des compteurs.
   - Fichiers : `FeedStatisticsRepository.php` (lecture), `FeedStatistics.php`, `ActivityCalendar.php`, `SectionTree.php`, leurs tests unitaires.
   - Vérification : tests unitaires, EXPLAIN des deux lectures sur des données représentatives.
   - Commitable seule : oui.

5. [x] **Composant et page d'un flux**
   - Objectif : le bloc s'affiche sur `/feeds/{key}` seulement, replié, avec l'année au choix, en français et en anglais.
   - Fichiers : `Twig/Components/FeedStatistics.php`, `FeedStatistics.html.twig`, `ArticleList.html.twig`, les deux catalogues, `FeedStatisticsTest.php`.
   - Vérification : tests fonctionnels, `lint:twig`, contrôle des traductions de `castor qa`, captures d'écran large et téléphone (mémoire du projet : montrer les changements visuels).
   - Commitable seule : oui.

6. [x] **Grille au clavier et ligne du jour**
   - Objectif : une tabulation entre dans la grille, les flèches vont de jour en jour, et la ligne du jour suit le survol, le toucher et le focus.
   - Fichiers : `activity_grid_controller.js`, `FeedStatistics.html.twig`, `FeedStatisticsBrowserTest.php`.
   - Vérification : `castor qa:e2e`, essai au lecteur d'écran sur la grille.
   - Commitable seule : oui.

7. [x] **Documentation et QA finale**
   - Objectif : glossaire et `AGENTS.md` à jour, QA complète verte, mesures consignées.
   - Fichiers : `forge/glossaire.md`, `AGENTS.md`.
   - Vérification : `nix develop -c castor qa`, `castor qa:igor`, `castor qa --coverage-since=main`, EXPLAIN et poids HTML du bloc consignés dans le changelog de la story.
   - Commitable seule : oui.

## Critères de sortie

- [ ] Après une lecture, `feed_day` et `feed_section` d'un flux sont égaux à ce que `StatisticsRebuild` recalcule depuis ses articles, y compris après un changement d'adresse d'article.
- [x] La migration crée les deux tables et les remplit pour tous les articles existants, et `doctrine:schema:validate` passe.
- [x] L'affichage du bloc ne lit que `feed_day` et `feed_section` du flux, en deux requêtes par leurs index uniques (EXPLAIN consigné, sur un flux de 55 000 articles).
- [x] Le composant ne rend rien pour un flux que le compte ne suit pas.
- [x] Les actions de `ArticleList` ne re-rendent pas `FeedStatistics`.
- [x] `castor qa` vert (Mago, symfony-lsp, `lint:*`, traductions, suites `default` et `e2e`), sans nouvelle régression.
- [x] Audit d'Igor sans nouveau finding.
- [x] Glossaire et `AGENTS.md` décrivent les statistiques comme le code les livre.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Un écrivain d'articles hors de `record()` fait dériver les compteurs | faible | `record()` est le seul écrivain en production. `AddsArticles` reconstruit les compteurs. Un test d'égalité avec `StatisticsRebuild` couvre la lecture, la relecture et l'adresse changée. |
| `first_published_at` d'une rubrique ne recule jamais : un premier article dont l'adresse change laisse une date trop ancienne | faible | Assumé : le débit de la rubrique est alors un peu sous-estimé. La migration et `StatisticsRebuild` repartent des articles. |
| Durée de la migration en production (`--all-or-nothing` au démarrage) | faible | Lecture des articles en flux (`iterateAssociative`), agrégation en mémoire par flux, insertions groupées. Mesure sur une base de taille réelle avant le déploiement. |
| Poids du calendrier (371 cases) dans chaque première page d'un flux | moyenne | Mesuré à l'étape 5. Au-delà de 10 Ko compressés, chargement au dépliage (questions ouvertes). |
| Prop `feed` altérée par le navigateur pour lire les rubriques d'un flux privé d'un autre | faible | Prop non modifiable (somme de contrôle des Live Components), et vérification par `FollowedFeeds::find()`. Test fonctionnel. |
| Contraste des niveaux sur le thème sombre | moyenne | Validateur de `dataviz`, libellé de chaque case, légende « Moins … Plus ». |
| Adresses d'agrégateurs ou de relais qui gonflent le niveau du site | faible | Comportement voulu par la règle 23 du pitch. Le relais apparaît comme un site. |

## Questions ouvertes

- **Poids du calendrier** : 371 cases font environ 55 Ko de HTML, soit environ 6 Ko compressés, dans un `<details>` replié de chaque première page d'un flux. Options : (a) rendu immédiat, (b) chargement au dépliage par un composant enfant en `loading="lazy"`. Recommandé : (a), mesuré à l'étape 5. Passer à (b) au-delà de 10 Ko compressés. **Tranché : (a)**, 65 Ko et 4,9 Ko compressés mesurés.
- **Réalignement du pitch** : la règle 4 dit « en UTC, comme les dates exactes du site », mais la date exacte suit le fuseau du navigateur. L'UTC est retenu pour une autre raison : les compteurs par jour sont tenus d'avance, et la légende le dit. À réaligner par `/forge:sync`.
