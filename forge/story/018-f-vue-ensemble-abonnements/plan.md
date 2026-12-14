# Plan technique — « Abonnements » montre d'un coup d'œil ce que les flux apportent et lesquels se taisent

> **But** : figer le comment de la ligne de totaux, du graphique de « Vue d'ensemble », des flux silencieux et de la mesure de leur coût sur une base représentative.
> **Registre** : technique
> **Story** : `forge/story/018-f-vue-ensemble-abonnements/`
> **Amont** : `pitch.md`

## Approche retenue

La vue d'ensemble vit hors de `FeedList`, qui se rend de nouveau à chaque action (se désabonner, visibilité, message Mercure). Un composant Twig `SubscriptionTotals`, placé dans `templates/subscriptions/index.html.twig` au-dessus de `<twig:FeedList>`, rend la ligne de totaux avec la page. Il compte :
- les flux de l'index du compte par place (`account_feed.place`), sans lire le PDS ;
- les flux en échec et silencieux ;
- les non-lus, par le compte du menu (`UnreadArticleRepository::countOf`, plafond de `UnreadCount::CAP`) ;
- les articles reçus en 30 jours, une fois par article.

Le graphique est un Live Component `FeedsOverview`, rendu en `loading="lazy"` dans le `<details>` replié de « Vue d'ensemble », que porte le template de `SubscriptionTotals`. La requête par flux ne tourne donc qu'à l'ouverture du bloc. La page rend `FeedList` d'abord, capturée dans un `{% set %}`, puis la ligne au-dessus : la liste reconstruit l'index que les totaux comptent. Sans flux, le composant ne rend rien. Les flux de la ligne se comptent dans les places que la session lit (`Subscriptions::readablePlaces()`) ; les non-lus et les reçus, dans tout l'index, comme « Articles ».

Un article reçu est une ligne de `account_article` non lue (`unread = 1`) ou lue (`read_at IS NOT NULL`), sans `before_subscription`, dont `published_at` tombe dans les 30 derniers jours, et dont le flux suivi existe dans `account_feed` par `ArticleCopy::followedFeed` (anciennes adresses comprises). Les lignes d'étagère seule ne comptent pas. Un article d'avant l'abonnement que le lecteur ouvre ou met de côté reçoit une ligne marquée `before_subscription`, que l'arrivée d'une copie retire.

Les lignes se lisent par l'index partiel de chaque état, en `UNION ALL`, et se comptent par flux avant la jointure à `account_feed` : une jointure par ligne coûtait 231 ms sur la base de mesure.

Par flux, la requête suit `UnreadArticleRepository::countByFeed` : la copie montrée par `feed_id` et les mémos, plus les autres copies par `json_each(copy_feeds)`. Elle compte les reçus et les lus, et garde les 10 premiers par reçus, puis par titre.

Les flux silencieux se lisent par une classe de requêtes `SilentFeeds` (`FeedRepository` dépassait la limite de méthodes de Mago), qui sert la pastille « Silencieux (N) », la mention « Aucun article depuis le … » et le compte de la ligne :
- `failure IS NULL` et `last_succeeded_at` connu ;
- `MAX(feed_day.day)` depuis 1991 plus vieux que 3 mois, ou, sans article, le premier jour de `feed_reading_day` où une lecture a réussi, plus vieux que 3 mois ; 3 mois se comptent au même jour, borné au dernier jour du mois.

La mesure a fait entrer l'index partiel `idx_account_article_read_published (account_id, published_at, feed_id, read_at) WHERE read_at IS NOT NULL AND before_subscription = 0`, couvrant : sans lui, les reçus prenaient 29 à 50 ms à chaud et 106 ms à froid, en balayant tout l'historique lu. La mesure se fait sur une base générée par une commande de dev commitée, que les stories suivantes réutiliseront.

### Mécanismes mobilisés

- **Composant Twig** (`#[AsTwigComponent]`) pour la ligne de totaux : rendu une fois avec la page (règle 14 du pitch), hors du cycle de rendu de `FeedList`.
- **Live Component en `loading="lazy"`** (`DeferLiveComponentSubscriber`, Live Components 3.9) pour le graphique : rendu à l'entrée du bloc dans l'écran, c'est-à-dire à l'ouverture de « Vue d'ensemble ».
- **SQL des repositories, sur le modèle de `countByFeed`** : copie montrée par l'index partiel, mémos par `ArticleCopy::followedFeed`, autres copies par `json_each(copy_feeds)`. Pas de nouveau calcul des copies, pas de compteur tenu à jour.
- **`feed_day` et son index unique `(feed_id, day)`** pour la date du dernier article ; **`feed_reading_day`** pour le premier jour lu d'un flux sans article (choix (b) du pitch).
- **`LiveProp(url: true) $silent`** de `FeedList`, sur le modèle de la pastille `$failing` de la story 017.
- **Commande Symfony `#[When('dev')]` et tâche castor** pour la base de mesure : rien dans le conteneur de production, une commande à relancer pour chaque mesure.
- **Barres en HTML et Tailwind**, selon la méthode du skill dataviz des cartes de `/admin` : sans JavaScript, chaque barre avec son texte « N lus sur M », lisible en clair et en sombre.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Totaux et graphique en `loading="defer"` | La ligne de totaux arriverait un instant après la liste, et la requête par flux tournerait à chaque visite, bloc ouvert ou non. |
| Totaux et graphique dans `FeedList` | Leurs requêtes s'ajouteraient au premier affichage et à chaque rendu de la liste, contre la règle 15 du pitch. |
| Index partiel des lus ajouté d'emblée | Il coûte une écriture de plus à chaque article lu, sans preuve qu'il manque : la mesure décide. |
| Compteurs par flux et par jour tenus à jour à chaque lecture | Une seconde vérité à tenir sur chaque événement de `ArticleCopies` (story 016), pour des nombres qu'on lit à l'ouverture d'un bloc. |
| Colonne `feed.last_article_at` | `MAX(day)` par l'index unique de `feed_day` suffit pour quelques centaines de flux. |
| Script de base de mesure hors du dépôt | Trois stories l'ont déjà reconstruit à la main ; la mesure doit pouvoir se refaire. |

## Modèle de données

Deux migrations écrites à la main, car DBAL n'écrit pas d'index partiel pour SQLite et sa diff reconstruisait `account_article` sans les `WHERE` des autres index (`App\Entity\AccountArticle`) :
- `Version20261214171706` : l'index partiel `idx_account_article_read_published` sur `account_article (account_id, published_at, feed_id, read_at) WHERE read_at IS NOT NULL` ; `read_at` y est parce que SQLite lit la ligne pour une colonne du `WHERE` d'un index partiel qui n'est pas égale à une constante.
- `Version20261214183409` : la colonne `account_article.before_subscription` (booléen, 0 par défaut) et l'index recréé avec `AND before_subscription = 0`. Les lignes antérieures comptent comme reçues.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Twig/Components/SubscriptionTotals.php` | Les nombres de la ligne de totaux. |
| `app/templates/components/SubscriptionTotals.html.twig` | La ligne de totaux, ses pluriels, et les liens vers les pastilles. |
| `app/src/Twig/Components/FeedsOverview.php` | Les 10 flux qui ont apporté le plus d'articles en 30 jours, avec leurs lus. |
| `app/templates/components/FeedsOverview.html.twig` | Le graphique en barres, le message d'un bloc sans article reçu, le gabarit d'attente du chargement. |
| `app/src/Repository/ReceivedArticles.php` | Le total des reçus en 30 jours et les reçus et lus par flux (classe `readonly` de requêtes, comme `ArticleSources`). |
| `app/src/Command/BenchDatabaseCommand.php` | `app:bench:database` (`#[When('dev')]`) : la base représentative. |
| `app/src/Command/Bench/{Bench,BenchFeeds,BenchReaders,FeedKind}.php` | Les parties de la base de mesure, découpées pour la complexité de Mago. |
| `app/src/Repository/SilentFeeds.php` | Les flux silencieux d'un compte, dans des places données. |
| `app/src/Repository/FollowedFeedCounts.php` | Les flux de l'index par visibilité et en échec, dans des places données. |
| `app/src/Subscription/ReceivedFeed.php`, `app/src/Feed/SilentFeed.php` | Un flux avec ses reçus et ses lus ; un flux silencieux et le seuil des 3 mois. |
| `app/src/Migrations/Version20261214171706.php`, `Version20261214183409.php` | L'index partiel des lus, puis `before_subscription`. |
| `app/tests/Integration/Repository/ReceivedFeedsOrderTest.php` | Classement par reçus puis par titre, 10 au plus. |
| `app/tests/Unit/Feed/SilentFeedTest.php` | Le seuil des 3 mois en fin de mois. |
| `app/tests/Functional/FeedsOverviewComponentTest.php`, `FollowsPublishingFeeds.php` | Le graphique par sa route Live ; le trait commun aux tests de la vue d'ensemble. |
| `app/tests/Integration/Repository/ReceivedArticlesTest.php` | Comptes des reçus et des lus. |
| `app/tests/Integration/Repository/SilentFeedsTest.php` | Règles 10 et 11 du pitch. |
| `app/tests/Functional/SubscriptionsOverviewTest.php` | Ligne de totaux, pastille « Silencieux (N) », « Aucun article depuis le … », graphique rendu par sa route Live. |
| `app/tests/E2E/SubscriptionsOverviewBrowserTest.php` | Le graphique se charge à l'ouverture de « Vue d'ensemble », pas avant. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/templates/subscriptions/index.html.twig` | `FeedList` rendue d'abord dans un `{% set %}`, puis `<twig:SubscriptionTotals />` au-dessus ; le `<details>` de « Vue d'ensemble » vit dans le template de `SubscriptionTotals`. |
| `app/src/Entity/AccountArticle.php` | L'index partiel des lus et `before_subscription`. |
| `app/src/Repository/AccountArticleRepository.php`, `ArticleCopies.php` | `before_subscription` posé par `open()` et `shelve()` sur une ligne neuve, retiré par une arrivée, fusionné par un changement de clé. |
| `app/src/Subscription/Subscriptions.php` | `readablePlaces()`, les places que la session lit. |
| `app/src/Feed/Statistics/FeedStatistics.php` | `FIRST_DAY` public, pour le silence. |
| `app/assets/styles/app.css` | Les couleurs des lus et des non-lus du graphique. |
| `app/src/Twig/Components/FeedList.php` | `LiveProp(url: true) $silent` et les flux silencieux du compte. |
| `app/templates/components/FeedList.html.twig` | La pastille « Silencieux (N) » après « En échec (N) », le filtre, « Aucun article depuis le … » sur la ligne. |
| `app/translations/messages+intl-icu.fr.yaml` | Ligne de totaux, « Vue d'ensemble », « {read} lus sur {received} », bloc vide, « Silencieux ({count}) », « Aucun article depuis le … », « Aucun article ». |
| `app/translations/messages+intl-icu.en.yaml` | Les mêmes clés en anglais. |
| `.castor/bench.php` | Tâche `bench:database`, qui lance la commande avec `DATABASE_URL` vers `app/var/data_bench.db`. |
| `AGENTS.md` | Commands : `castor bench:database` ; Domain rules : la vue d'ensemble, ce que comptent ses nombres, les flux silencieux. |

## Hors scope

- **Pastille « En échec (N) »** : story 017, dont ce plan reprend le mécanisme.
- **Rafraîchir la ligne de totaux après une action de `FeedList`** : les nombres valent à l'ouverture de la page (règle 14 du pitch).
- **Statistiques de l'administration** : `/admin` garde les siennes.
- **Glossaire et `forge/stack.md`** : laissés à `/forge:sync`.

## Impacts transverses

- **Cloisonnement des données** : chaque requête part de `account.did` du compte de la session et joint `account_feed`. Les silences viennent de `feed_day` et `feed_reading_day`, partagés, mais ne sont lus que pour les flux de l'index du compte. Le composant Live ne prend aucun paramètre de compte : il lit l'utilisateur de la session.
- **Déclinaisons / thèmes** : non, hormis les couleurs des barres en clair et en sombre.
- **Traduction / i18n** : les clés listées au périmètre, avec des pluriels ICU, contrôlées par `castor qa`.
- **API / exposition externe** : non. La route Live du composant est réservée aux comptes connectés, comme les autres composants de lecture.
- **Droits d'accès** : mécanismes existants (pages réservées, `AtProtoUser` de la session).
- **Emails / notifications** : non.
- **Migration de données** : aucune, ou un index partiel si la mesure l'exige.
- **Comportement par défaut** : visible pour tous.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/Repository/ReceivedArticles.php` | integration | Non lus et lus comptés, étagère seule non comptée ; article de 31 jours non compté ; article reçu par deux flux compté une fois au total et dans chaque flux ; anciennes adresses sous le flux qui les remplace ; flux quitté non compté ; « Marquer la page comme lue » compté lu ; classement par reçus puis par titre, 10 au plus. |
| `app/src/Repository/FeedRepository.php` (silencieux) | integration | Dernier article à 4 mois silencieux, à 2 mois non ; flux en échec jamais silencieux ; flux sans article silencieux 3 mois après son premier jour lu ; date d'avant 1991 ignorée (`feed_day` ne la compte pas). |
| `app/src/Twig/Components/SubscriptionTotals.php` | functional | Publics et privés, non-lus égaux au menu, reçus en 30 jours, liens vers les pastilles, nombres nuls des flux en échec et silencieux absents. |
| `app/templates/components/FeedList.html.twig` | functional | Pastille « Silencieux (N) » sans catégorie, absente à zéro, filtre, « Aucun article depuis le … » et « Aucun article ». |
| `app/src/Twig/Components/FeedsOverview.php` | functional | Rendu par sa route Live : « N lus sur M » par flux, bloc vide sans article reçu. |
| `app/templates/subscriptions/index.html.twig` | e2e (Playwright) | Aucune requête du graphique avant l'ouverture de « Vue d'ensemble », graphique affiché après. |
| Requêtes des totaux, du graphique et des silences | EXPLAIN sur `data_bench.db` | Plans et durées avant et après ; index partiels utilisés ; pas de balayage complet de `account_article` du compte ; ordre de jointure forcé si le planificateur se trompe (leçon de la 016). |

**Hors scope tests** :

- Pas de test du générateur : c'est un outil de mesure. Sa sortie se vérifie par les comptes qu'il affiche (flux, articles, lignes par état) et par les EXPLAIN.
- Pas de test de rendu des couleurs : les captures en clair et en sombre suffisent.

## Ordre d'exécution

1. [x] **Base de mesure**
   - Objectif : `app:bench:database` et `castor bench:database`. La base contient 650 flux, environ 250 000 articles avec `feed_day` et `feed_reading_day`, et un compte qui suit les 650 flux. Elle porte 30 jours de lus et de non-lus (environ 20 000 lignes), des copies et `copy_feeds`, des mémos, une catégorie « aggregator » et des flux silencieux. Les clés binaires sont liées en `PARAM_LOB`.
   - Fichiers : `BenchDatabaseCommand.php`, tâche castor, `AGENTS.md`.
   - Vérification : la commande affiche ses comptes ; EXPLAIN de `countByFeed` et `countOf` actuels consignés comme référence.
   - Commitable seule : oui.

2. [x] **Requêtes et mesure**
   - Objectif : `ReceivedArticles`, les flux silencieux, les flux par place ; l'index partiel des lus seulement au-delà de 50 ms.
   - Fichiers : `ReceivedArticles.php`, `FeedRepository.php`, `AccountFeedRepository.php`, tests d'intégration, migration éventuelle.
   - Vérification : tests d'intégration ; EXPLAIN et durées sur `data_bench.db`.
   - Commitable seule : oui.

3. [x] **Flux silencieux dans la liste**
   - Objectif : la pastille, le filtre, la mention sur la ligne.
   - Fichiers : `FeedList.php`, `FeedList.html.twig`, traductions, `SubscriptionsOverviewTest`.
   - Vérification : tests fonctionnels ; capture de la barre et d'une ligne.
   - Commitable seule : oui (après la 017).

4. [x] **Ligne de totaux**
   - Objectif : `SubscriptionTotals` et sa place dans la page.
   - Fichiers : `SubscriptionTotals.php` et son template, `subscriptions/index.html.twig`, traductions, `SubscriptionsOverviewTest`.
   - Vérification : tests fonctionnels ; durée de la page sur `data_bench.db` avant et après, au profileur.
   - Commitable seule : oui.

5. [x] **Vue d'ensemble**
   - Objectif : `FeedsOverview` en `loading="lazy"` dans le `<details>`.
   - Fichiers : `FeedsOverview.php` et son template, `subscriptions/index.html.twig`, traductions, tests fonctionnel et e2e.
   - Vérification : `castor qa:e2e` ; captures sur les deux sites, en clair et en sombre, sur écran large et à 390 points.
   - Commitable seule : oui.

6. [x] **Documentation et QA finale**
   - Objectif : `AGENTS.md` à jour, QA complète.
   - Fichiers : `AGENTS.md`.
   - Vérification : `nix develop -c castor qa` sur un arbre propre.
   - Commitable seule : oui.

## Critères de sortie

- [x] `nix develop -c castor qa` passe : Mago, symfony-lsp, `lint:*`, Igor, traductions, suites `default` et `e2e`.
- [ ] Sur `data_bench.db`, les requêtes de la ligne de totaux et des flux silencieux ajoutent 30 ms au plus au premier affichage de « Abonnements ». Durées et EXPLAIN consignés avant et après.
- [x] Sur `data_bench.db`, la requête du graphique prend 200 ms au plus, et l'index partiel des lus n'existe que si la requête des reçus dépassait 50 ms sans lui.
- [x] Le rendu de `FeedList` après un désabonnement ne lance ni la requête des totaux ni celle du graphique (profileur).
- [x] Le graphique ne se charge pas tant que « Vue d'ensemble » reste replié (e2e).
- [x] `castor bench:database` produit la base sur un arbre propre, et `AGENTS.md` le documente.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Le planificateur de SQLite choisit mal ses jointures sur `account_article` (leçon de la 016) | élevée | EXPLAIN sur la base générée, ordre forcé (`CROSS JOIN`, `+colonne`) quand il le faut, durées consignées. |
| Les lignes lues des 30 jours se lisent par un balayage de tout l'historique du compte | moyenne | Mesure ; index partiel des lus au-delà de 50 ms. |
| `json_each(copy_feeds)` sur beaucoup d'articles à plusieurs copies | moyenne | Seules les lignes `other_copies > 0` se déplient, comme dans `countByFeed`. Mesuré avec des copies dans la base générée. |
| `loading="lazy"` ne se déclenche pas à l'ouverture d'un `<details>` | moyenne | Test e2e ; repli sur `defer` dans le bloc ouvert, ou rendu au clic (question ouverte). |
| Le générateur diverge du schéma au fil des migrations | moyenne | Il écrit par les colonnes des tables migrées, sans DDL à lui ; une migration qui le casse se voit à la mesure suivante. |
| Clés binaires liées en texte dans le générateur, mesures fausses sans erreur | moyenne | `PARAM_LOB` et une vérification des comptes de copies à la fin de la commande. |

## Questions ouvertes

- **Chargement du graphique à l'ouverture du bloc** → tranché à l'implémentation : (a), l'e2e ne voit aucune requête avant l'ouverture et une après. `loading="lazy"` s'appuie sur l'entrée du gabarit d'attente dans l'écran, que le `<details>` replié cache. Options : (a) `loading="lazy"` tel quel, si l'e2e montre qu'il part à l'ouverture ; (b) un contrôleur Stimulus qui rend le composant au premier `toggle` du `<details>` ; (c) `loading="defer"`, qui charge à chaque visite. Recommandé : (a), puis (b) si l'e2e échoue. À trancher à l'implémentation.
