# Plan technique — Marquer lus les articles d'une page et retrouver ses articles lus dans l'historique

> **But** : figer le comment technique de l'état de lecture : où vivent les non-lus et les lus, quand leurs lignes naissent et meurent, et comment les listes, les compteurs et les pages les lisent.
> **Registre** : technique
> **Story** : `forge/story/008-f-marquer-lu/`
> **Amont** : `pitch.md`

## Approche retenue

L'état de lecture est matérialisé par compte, dans la base principale, en deux tables. `unread_article` a une ligne par article non lu et par compte. `read_article` a une ligne par article lu, avec sa date de lecture. Un article sans ligne dans l'une ou l'autre est antérieur à l'abonnement. Les lignes portent aussi le flux et la date de parution de l'article, qui ne changent jamais. La liste des non-lus, l'historique et les compteurs lisent donc leur table par un index du compte, sans parcourir les articles déjà lus, quelle que soit la taille de l'historique. Rien de durable ne vit dans `account_feed`, que chaque visite reconstruit et que 30 jours d'absence vident.

Les lignes non lues naissent à trois moments :
- **À l'arrivée d'un article.** `ArticleRecorder` sait déjà quels articles sont nouveaux. Un `INSERT … SELECT` crée une ligne pour chaque compte dont l'index suit le flux, dans la transaction qui écrit les articles. Un article republié n'est pas nouveau, donc il garde son état (règle 5).
- **À l'abonnement.** Quand `AccountFeedRepository::follow()` ajoute une ligne d'index, les `feed.entry_count` articles les plus récents du flux, sauf ceux déjà lus, deviennent non lus (règle 3). `entry_count` est le nombre d'entrées de la dernière lecture qui a trouvé le document, écrit dans la transaction de ses articles.
- **À la mise en service**, par une migration de données (règle 4). Elle compte aussi les articles connus de chaque flux dans `entry_count`, comme tous démarrent non lus, et vide ses validateurs HTTP, pour que la lecture suivante recompte ses entrées : une réponse 304 garde le compte.

Les déplacements entre les deux tables passent par un service, dans une transaction courte : marquer une page, annuler, ouvrir un article, remettre en non-lu. Quand un compte ne suit plus un flux, ses lignes restent. Les listes et les compteurs ne prennent que les flux de l'index, ce qui couvre le désabonnement, l'absence et le réabonnement (règle 16 précisée). L'effacement d'un flux oublié supprime ses lignes explicitement, car SQLite n'applique pas les clés étrangères ici : le middleware `EnableForeignKeys` de DBAL n'est pas branché.

Côté pages, `ArticleList` sert deux usages, que `App\Article\ArticleLists` départage, et que le trait `ReadsArticleLines` des repositories pagine :
- **« Articles »** lit `unread_article` (`UnreadArticleRepository::findLines`). « Marquer la page comme lue » est une action du trait `MarksPagesRead`, qui reçoit les identifiants des lignes rendues (règle 6), 50 au plus, avec un « Annuler » calqué sur le désabonnement. Ensuite, la liste montre les non-lus plus anciens que la page marquée, et revient à la première page quand rien ne suit.
- **La page d'un flux** lit les articles du flux par son index, sans la fusion des lignes de tête de chaque flux devenue inutile pour un seul flux, avec l'état de chaque ligne.

L'historique a sa route et son composant, avec un curseur `(read_at, published_at, article_id)`. La page d'un article marque lu à l'affichage. « Original » passe par une route de RssBase qui marque puis redirige. Le badge de « Articles » est un petit Live Component prévenu par un événement après chaque marquage ; les badges de « Abonnements » viennent de la fonction Twig `unread_counts()` (`App\Twig\UnreadCounts`).

### Mécanismes mobilisés

- **Live Components, actions et `#[LiveArg]`** : `markPage(ids)`, `restore`, `forget` sur `ArticleList`, `markUnread(id)` sur l'historique et la page d'un article. Ce sont les mêmes briques que `FeedList` (`unsubscribe`, `restore`, `forget`). Les identifiants viennent de `data-live-ids-param`, rendu avec les lignes : l'action ne marque que ce que la page montrait, même après un rendu Mercure.
- **`LiveProp` signé pour « Annuler »** : la page marquée (identifiants et curseur) vit dans un prop que le client ne peut pas modifier, comme `RemovedFeed`. Le délai de 8 secondes reprend `dismiss_controller.js`.
- **`emit` et `#[LiveListener]`** (`ComponentToolsTrait`) : après un marquage, un « Annuler » ou un « Marquer comme non lu », le composant émet un événement que le badge écoute. Le reste de la page ne se recalcule pas.
- **Requêtes DBAL dans les repositories**, comme `ArticleRepository` et `AccountFeedRepository` : `INSERT … SELECT … ON CONFLICT DO NOTHING` pour la création des lignes non lues, pagination par clé pour les listes. `EXPLAIN QUERY PLAN` est exigé par `AGENTS.md` sur chacune.
- **Entités Doctrine et `doctrine:migrations:diff`** pour le schéma, comme à la story 007, car MakerBundle est absent. Le remplissage initial est une seconde migration, générée vide puis remplie d'un `INSERT … SELECT`.
- **Redirection depuis un contrôleur** pour « Original » : l'adresse est lue en base pour un article que le compte peut lire, jamais dans la requête, donc la route ne peut pas servir à rediriger vers une adresse arbitraire.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Marques de lecture seules, avec une date de début des non-lus par abonnement | La liste et les compteurs deviennent une anti-jointure qui parcourt les articles lus de chaque flux : le coût grandit avec l'historique, sur chaque page. La date de début ne peut pas vivre dans `account_feed`, que l'absence vide. |
| Curseur par flux (H4 de la vision) | Marquer une page du plus récent au plus ancien marquerait lus des articles plus anciens jamais vus. La vision a invalidé H4. |
| Date de dernier passage sur chaque article pour « encore publiés » | Exacte, mais chaque lecture réécrirait toutes ses entrées, alors qu'aujourd'hui une ligne inchangée n'est pas écrite. |
| Effacer les lignes non lues au désabonnement | Un compte absent 30 jours perdrait ses non-lus : l'index est vidé sans distinguer l'absence du désabonnement. |
| Envoi en arrière-plan au clic sur « Original » (`sendBeacon`) | Rate le clic du milieu sans gestion de `auxclick`, ne marche pas sans JavaScript, et ne se teste que dans le navigateur. |
| Redirection après chaque marquage pour mettre à jour le badge | Le message « Annuler » devrait survivre au rechargement par la session ou l'adresse. |
| Compteurs en direct sur Mercure | Un composant de plus à l'écoute du hub, pour un chiffre que le pitch accepte juste à l'affichage. |

## Modèle de données

Schéma par `doctrine:migrations:diff`, base principale. Les clés suivent `.claude/rules/doctrine.md` : une clé auto-incrémentée nommée d'après la table, comme `unread_article_id`, et des jointures qui nomment les deux colonnes. Les index sont à confirmer par `EXPLAIN QUERY PLAN` (étape 9).

### Nouvelle structure `UnreadArticle`

`app/src/Entity/UnreadArticle.php`, table `unread_article` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `id` (`unread_article_id`) | entier, auto | non | |
| `account` (`account_id`) | ManyToOne (`Account`) | non | `onDelete: CASCADE`, déclaratif seulement |
| `article` (`article_id`) | ManyToOne (`Article`), uuid | non | supprimé explicitement avec l'article |
| `feedId` (`feed_id`) | entier | non | copie de `article.feed_id`, jamais modifiée |
| `publishedAt` (`published_at`) | date et heure | non | copie de `article.published_at`, jamais modifiée |

Unicité `(account_id, article_id)`, cible des `ON CONFLICT DO NOTHING`. Index `(account_id, published_at, article_id)` pour la liste, index `(account_id, feed_id)` pour les compteurs par flux et la jointure avec l'index, index `(feed_id)` pour l'effacement.

### Nouvelle structure `ReadArticle`

`app/src/Entity/ReadArticle.php`, table `read_article` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `id` (`read_article_id`) | entier, auto | non | |
| `account` (`account_id`) | ManyToOne (`Account`) | non | `onDelete: CASCADE`, déclaratif seulement |
| `article` (`article_id`) | ManyToOne (`Article`), uuid | non | supprimé explicitement avec l'article |
| `feedId` (`feed_id`) | entier | non | copie de `article.feed_id` |
| `publishedAt` (`published_at`) | date et heure | non | copie de `article.published_at` |
| `readAt` (`read_at`) | date et heure | non | une seule valeur pour toute une page marquée ; inchangée quand l'article est rouvert |

Unicité `(account_id, article_id)`. Index `(account_id, read_at, published_at, article_id)` pour l'historique, index `(feed_id)` pour l'effacement.

### Modification de `Feed`

`app/src/Entity/Feed.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `entryCount` (`entry_count`) | petit entier | oui | nombre d'entrées de la dernière lecture qui a trouvé le document, écrit en SQL seulement, par `ArticleRepository::record` dans la transaction des articles ; inchangé sur un 304 ; à la mise en service, le nombre d'articles connus du flux ; nul pour un flux jamais lu |

Pas de cloisonnement à ajouter : chaque requête part du DID de la session, comme les listes actuelles.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Entity/UnreadArticle.php` | Ligne d'un article non lu pour un compte. |
| `app/src/Entity/ReadArticle.php` | Ligne d'un article lu pour un compte, avec sa date de lecture. |
| `app/src/Repository/UnreadArticleRepository.php` | Page des non-lus, création des lignes à l'arrivée et à l'abonnement, déplacements, compteurs total et par flux. |
| `app/src/Repository/ReadsArticleLines.php` | Trait des repositories : pagination par clé d'une liste et lecture d'une ligne. |
| `app/src/Repository/ReadArticleRepository.php` | Pages de l'historique, place d'un article dans l'ordre de lecture, déplacements. |
| `app/src/Article/ReadState.php` | Les déplacements en une transaction : marquer des identifiants non lus, annuler, marquer à l'ouverture (non lu ou antérieur vers lu), remettre en non-lu. |
| `app/src/Article/ReadingState.php` | Enum `Unread`, `Read`, `Earlier`, portée par chaque ligne de la page d'un flux. |
| `app/src/Article/MarkedPage.php` | Prop d'« Annuler » : identifiants marqués et curseur de la page. |
| `app/src/Article/HistoryCursor.php` | Place dans l'historique : date de lecture, date de parution, id. |
| `app/src/Article/HistoryPage.php` | Page de l'historique et ses voisines, comme `ArticlePage`. |
| `app/src/Article/ReadLine.php` | Ligne de l'historique : la ligne d'article et sa place. |
| `app/src/Article/ArticleLists.php` | Départage les non-lus, la page d'un flux et l'historique, voisins compris. |
| `app/src/Twig/Components/MarksPagesRead.php` | Trait d'`ArticleList` : curseurs de la page, « Marquer la page comme lue », « Annuler ». |
| `app/src/Twig/UnreadCounts.php` | Fonction Twig `unread_counts()` : non-lus de chaque flux pour « Abonnements ». |
| `app/src/Twig/Components/HistoryList.php` | Live Component de l'historique, avec « Marquer comme non lu » par ligne. |
| `app/templates/components/HistoryList.html.twig` | Son rendu, avec la ligne partagée. |
| `app/src/Twig/Components/UnreadCount.php` | Badge de « Articles », recalculé sur l'événement de marquage. |
| `app/templates/components/UnreadCount.html.twig` | Son rendu : rien à zéro, « 999+ » au-delà. |
| `app/src/Twig/Components/MarkUnread.php` | Bouton « Marquer comme non lu » de la page d'un article. |
| `app/templates/components/MarkUnread.html.twig` | Son rendu. |
| `app/src/Controller/HistoryController.php` | Route `history` (`/history`). |
| `app/templates/history/index.html.twig` | Page « Historique ». |
| `app/templates/article/_line.html.twig` | Ligne d'article partagée par « Articles », la page d'un flux et l'historique. |
| `app/src/Migrations/Version20261202235052.php` | Tables, index, `feed.entry_count`, générée. |
| `app/src/Migrations/Version20261202235117.php` | Mise en service, générée vide : une ligne non lue pour chaque couple de l'index et article, rejouable ; `entry_count` compté et validateurs vidés. |
| `app/tests/Integration/Article/ReadStateTest.php` | Marquer, annuler, ouvrir, remettre en non-lu, idempotence, comptes séparés. |
| `app/tests/Integration/Repository/UnreadArticleRepositoryTest.php` | Lignes à l'arrivée et à l'abonnement, flux non suivis exclus, compteurs. |
| `app/tests/Functional/HistoryTest.php` | Ordre de lecture, pages de 50, antérieurs absents, flux non suivis absents, « Marquer comme non lu ». |
| `app/tests/Functional/MarkPageTest.php` | Page marquée, suite après une page atteinte par « Plus récents », onglet périmé, 50 au plus, article non affiché, « Annuler ». |
| `app/tests/Functional/UnreadCountTest.php` | Badges de « Articles » et de « Abonnements », rien à zéro, « 999+ », événement après marquage. |
| `app/tests/E2E/ReadStateBrowserTest.php` | Page marquée, « Annuler » dans le délai, badge mis à jour, nom accessible de « Articles », historique. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/src/Entity/Feed.php` | Ajouter `entryCount`, que seul le SQL écrit. |
| `app/src/Repository/ArticleRepository.php` | `findLines` ne sert plus qu'à la page d'un flux, sans fusion, avec l'état de chaque ligne. `findReadable` renvoie l'état. `hasArticles` distingue « tout est lu ». `record` reçoit les identifiants nouveaux, crée leurs lignes non lues et écrit `entry_count` dans sa transaction. |
| `app/src/Article/ArticleLine.php` | Porter un `ReadingState`, sixième colonne d'une ligne. |
| `app/src/Feed/Refresh/ArticleRecorder.php` | Passer les identifiants des articles nouveaux à `record`. |
| `app/src/Repository/AccountFeedRepository.php` | `follow()` crée les lignes non lues des flux qui entrent dans l'index (règle 3). |
| `app/src/Repository/FeedRepository.php` | `eraseForgotten()` supprime d'abord les lignes des deux tables pour les flux effacés, par leur index `feed_id`. |
| `app/src/Twig/Components/ArticleList.php` | Liste par `ArticleLists`, « tout est lu ». Le trait `MarksPagesRead` porte les curseurs, suivis dans l'adresse, et les actions `markPage`, `restore`, `forget`, avec l'émission de l'événement. |
| `app/templates/components/ArticleList.html.twig` | Bouton « Marquer la page comme lue » avec les identifiants rendus, message « Annuler », lignes atténuées, état « tout est lu » menant à l'historique. |
| `app/src/Controller/ArticleController.php` | Marquer lu à l'affichage. Voisins des non-lus, du flux ou de l'historique (`from=history`) par `ArticleLists`. Route `article_original` qui marque puis redirige. |
| `app/templates/article/show.html.twig` | « Lire l'original » vers `article_original`, `MarkUnread` sur sa ligne, retour vers l'historique. |
| `app/templates/components/Reader/Header.html.twig` | Rubrique « Historique », `UnreadCount` dans « Articles ». Sur téléphone, les rubriques passent sur une seconde ligne, où elles tiennent toutes. |
| `app/templates/components/FeedList.html.twig` | Badge par abonnement par `unread_counts()`, rien à zéro. |
| `app/translations/messages+intl-icu.fr.yaml` | Libellés de la story. |
| `app/translations/messages+intl-icu.en.yaml` | Les mêmes en anglais. |
| `app/tests/Integration/Feed/ForgottenFeedsTest.php` | Les lignes de lecture d'un flux effacé disparaissent, celles d'un flux public restent. |
| `app/tests/Integration/Feed/RefreshFeedHandlerTest.php` | `entry_count` écrit avec les articles. Un article nouveau devient non lu pour chaque abonné ; un republié non. |
| `app/tests/Integration/Feed/FeedStateTest.php` | `entry_count` inchangé sur un 304. |
| `app/tests/Integration/Repository/ArticleRepositoryTest.php` | Pages des non-lus par `UnreadArticleRepository`. |
| `app/tests/Integration/AddsArticles.php` | Les articles ajoutés deviennent non lus et comptés, comme après une lecture. |
| `app/tests/Integration/ResetsTheReading.php` | Vider aussi les deux tables. |
| `app/tests/Functional/ArticlesTest.php` | Seuls les non-lus ; un article ouvert quitte la liste ; « tout est lu » ; lien « Original » vers RssBase. |
| `app/tests/Functional/FullArticleTest.php` | La durée de lecture se relit sur la page du flux, l'article ouvert étant lu. |
| `app/tests/Functional/FallbackTest.php` | Comparer à la date de l'abonnement gardé, non à une date écrite en dur. |
| `app/tests/Functional/ArticleTest.php` | « Original » marque et redirige, introuvable pour un flux non suivi. |
| `app/tests/Functional/FeedPageTest.php` | Tous les articles, états des lignes, marquage limité aux non-lus affichés. |
| `AGENTS.md` | Réécrire l'introduction et les règles de domaine sur l'état de lecture : une marque par article chez RssBase, plus de curseur ni de space. |

## Hors scope

- **Purge des lignes non lues de flux qu'on ne suit plus** : volume faible. À reprendre si une mesure le justifie.
- **Activation des clés étrangères SQLite** (`EnableForeignKeys`) : changerait le comportement de tout le schéma. Les suppressions explicites suffisent ici.
- **Rendu Mercure des compteurs** : décision du pitch (questions ouvertes tranchées).
- **Recherche** : ligne `recherche-articles`.
- **Glossaire** : mis à jour après livraison par `/forge:glossary`.

## Impacts transverses

- **Cloisonnement des données** : chaque requête part du DID de la session, et les deux tables sont indexées par compte. Les identifiants envoyés par `markPage` ne touchent que les lignes non lues du compte : un identifiant d'un autre compte ne déplace rien.
- **Déclinaisons / thèmes** : non.
- **Traduction / i18n** : `articles.mark_page`, le message et « Annuler », `articles.all_read`, `nav.history`, `history.*`, `article.mark_unread`, le badge, en fr et en en (`messages+intl-icu`).
- **API / exposition externe** : non. Rien n'est écrit dans le compte AT Protocol, et le lexicon ne change pas.
- **Droits d'accès** : pare-feu existant. `history` et `article_original` sont réservés aux comptes connectés comme les autres pages du lecteur. `article_original` est introuvable pour un article d'un flux non suivi.
- **Emails / notifications** : non.
- **Migration de données** : deux tables, une colonne et un remplissage initial de `unread_article` depuis `account_feed` × `article`. Un compte sans index à la mise en service (absent depuis plus de 30 jours) suit la règle 3 à son retour (règle 4 précisée). La mise en service compte les articles connus de chaque flux dans `entry_count` et vide ses validateurs : chaque flux est relu en entier une fois, et sa lecture suivante recompte ses entrées.
- **Comportement par défaut** : « Articles » ne montre plus que les non-lus pour tous les comptes. Ouvrir un article le retire de la liste.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/Article/ReadState.php` | integration | Marquer des identifiants : seuls les non-lus du compte bougent, avec une même date. Annuler : retour exact. Ouverture : non lu et antérieur deviennent lus, un lu garde sa date. Remettre en non-lu. Deux comptes ne se voient pas. Répéter une action ne change rien. |
| `app/src/Repository/UnreadArticleRepository.php` | integration | Lignes à l'arrivée pour chaque compte de l'index, aucune pour un republié. Lignes à l'abonnement selon `entry_count`, en excluant les lus. Lignes gardées hors index mais exclues des compteurs. Compteurs total et par flux. |
| `app/src/Repository/FeedRepository.php` (`eraseForgotten`) | integration | Lignes des flux effacés supprimées, autres intactes. |
| `app/src/Repository/ArticleRepository.php` (`record`) | integration | `entry_count` écrit avec les articles, inchangé sur un 304. |
| `app/src/Controller/ArticleController.php` | functional | Marquage à l'ouverture, `article_original` (302 vers l'adresse en base, 404 sinon), voisins selon `from`. |
| `app/src/Twig/Components/ArticleList.php` | functional | Non-lus seuls, `markPage` limité aux identifiants reçus et non lus, 50 au plus, suite après « Plus récents », onglet périmé, `restore`, « tout est lu », lignes atténuées sur la page d'un flux. |
| `app/src/Twig/Components/HistoryList.php` | functional | Ordre `(read_at, published_at)`, pages de 50, antérieurs et flux non suivis absents, `markUnread`. |
| `app/src/Twig/UnreadCounts.php` | functional | Badge par flux, rien à zéro. |
| `app/src/Twig/Components/UnreadCount.php` | functional | Total, rien à zéro, « 999+ ». |
| `app/tests/E2E/ReadStateBrowserTest.php` | E2E | Page marquée puis « Annuler » dans les 8 secondes, badge mis à jour sans rechargement, article ouvert absent au retour, « Marquer comme non lu » depuis l'historique. |

**Hors scope tests** :
- Pas de test automatisé de la migration de mise en service : elle est vérifiée à l'étape 9, sur une copie de la base de dev, par le nombre de lignes attendu et `EXPLAIN`, puis à la revue par un retour arrière d'une version et une remontée. Les tests partent d'un schéma migré vide.
- Pas de test de charge : les plans d'`EXPLAIN QUERY PLAN` sur données représentatives tiennent lieu de preuve, comme l'exige `AGENTS.md`.
- Pas d'E2E dédié à la page d'un flux : les tests fonctionnels vérifient le rendu et l'action, et le parcours navigateur passe par « Articles ».
- Pas de preuve d'échec avant correction : c'est une feature, pas un bogue.

## Ordre d'exécution

Tout se fait sur une branche, car un push sur `main` déploie. `castor qa` après chaque étape.

1. [x] **Schéma et mise en service**
   - Objectif : tables, index, `feed.entry_count`, remplissage initial.
   - Fichiers : `UnreadArticle`, `ReadArticle`, `Feed`, deux migrations.
   - Vérification : `doctrine:schema:validate` ; migrations jouées et annulées sur une copie de la base de dev, avec le nombre de lignes attendu.
   - Commitable seule : oui.

2. [x] **Naissance et mort des lignes**
   - Objectif : non-lus à l'arrivée et à l'abonnement, `entry_count`, effacement avec les flux oubliés.
   - Fichiers : `ArticleRepository::record`, `ArticleRecorder`, `AccountFeedRepository::follow`, `FeedRepository::eraseForgotten`, `UnreadArticleRepository`, tests d'intégration.
   - Vérification : `RefreshDueFeedsTest`, `FollowedFeedsTest`, `ForgottenFeedsTest`, `UnreadArticleRepositoryTest`.
   - Commitable seule : oui. Rien ne se voit encore.

3. [x] **Déplacements**
   - Objectif : `ReadState`, `ReadArticleRepository`.
   - Fichiers : ces deux classes, `ReadStateTest`.
   - Vérification : `ReadStateTest`.
   - Commitable seule : oui.

4. [x] **« Articles » non lus et marquage à l'ouverture**
   - Objectif : liste des non-lus, état « tout est lu », ouverture et « Original » qui marquent, voisins.
   - Fichiers : `ArticleRepository`, `ArticleList`, `ArticleController`, `article/show.html.twig`, ligne partagée, traductions, `ArticlesTest`, `ArticleTest`, `ArticlesBrowserTest`.
   - Vérification : tests fonctionnels et E2E existants adaptés et verts.
   - Commitable seule : oui. À partir d'ici, le comportement change pour l'utilisateur.

5. [x] **« Marquer la page comme lue » et « Annuler »**
   - Objectif : règles 6 et 7.
   - Fichiers : `ArticleList` (actions, `MarkedPage`), son template, traductions, `ArticlesTest`.
   - Vérification : identifiant non affiché jamais marqué, « Annuler » exact.
   - Commitable seule : oui.

6. [x] **Page d'un flux**
   - Objectif : tous les articles, lus et antérieurs atténués, marquage des non-lus affichés, page suivante dans l'adresse.
   - Fichiers : `ArticleRepository::findLines`, `ArticleLine`, `ReadingState`, `ArticleList`, `FeedPageTest`.
   - Vérification : `FeedPageTest`.
   - Commitable seule : oui.

7. [x] **Historique et « Marquer comme non lu »**
   - Objectif : règles 10, 12 et 13, voisins depuis l'historique.
   - Fichiers : `HistoryController`, `HistoryList`, `HistoryCursor`, `MarkUnread`, templates, `Header`, traductions, `HistoryTest`, `ArticleTest`.
   - Vérification : `HistoryTest`.
   - Commitable seule : oui.

8. [x] **Compteurs**
   - Objectif : badge de « Articles » prévenu par l'événement, badge par flux sur « Abonnements ».
   - Fichiers : `UnreadCount`, `FeedList`, `Header`, émissions dans `ArticleList`, `HistoryList` et `MarkUnread`.
   - Vérification : tests fonctionnels des deux badges.
   - Commitable seule : oui.

9. [x] **Preuves de requêtes**
   - Objectif : `EXPLAIN QUERY PLAN`, avec un compte de 200 flux, 400 000 articles, 50 000 lus et 3 000 non lus, sur la page des non-lus, l'historique, les deux compteurs, la création à l'arrivée et à l'abonnement, l'effacement et la migration de mise en service. Mesurer le temps des requêtes de page. Ajuster les index si un plan parcourt la table.
   - Fichiers : index des entités et migration si besoin ; résultats résumés dans ce plan.
   - Vérification : aucun `SCAN` sur `unread_article` ni `read_article` hors de la migration.
   - Commitable seule : oui, avec la migration d'index si elle change.
   - Résultat du 2026-12-03, SQLite 3 sans `ANALYZE`, comme la production : une copie de la base de dev migrée, 3 comptes, 200 flux, 400 000 articles. Le compte mesuré suit les 200 flux, avec 3 000 non-lus et 50 000 lus ; un autre suit 50 flux avec 100 000 non-lus, un troisième en suit 20.
     - Page des non-lus, première page et après un curseur : `idx_unread_article_account_published` pour l'ordre, puis une recherche par clé pour l'index, l'article et le flux ; 0,7 à 1,5 ms.
     - Page d'un flux avec l'état : `idx_article_feed_published` avec le curseur, deux sous-requêtes sur les clés uniques `(compte, article)` ; 0,4 ms. Avant la story, la même page fusionnait les lignes de tête du flux et triait dans un B-tree temporaire : 1,4 ms. La requête n'a plus de fusion, puisqu'elle ne sert plus qu'à un flux.
     - Historique : `idx_read_article_account_read` avec le curseur à trois colonnes ; 0,5 à 0,8 ms.
     - Badge de « Articles », plafonné à 1 000 : `idx_unread_article_account_feed`, 1 ms, que le compte ait 3 000 ou 100 000 non-lus.
     - Badges de « Abonnements » : un `GROUP BY` des lignes prenait 160 ms pour 100 000 non-lus, avec un B-tree temporaire. Remplacé par un compte par flux suivi, sur la plage de `idx_unread_article_account_feed` : 4 ms.
     - Écritures : arrivée de 20 articles par `idx_account_feed_feed`, 1 ms ; abonnement à un flux de 2 000 articles, fenêtre sur `idx_article_feed_published`, 9 ms ; marquage et ouverture par les clés uniques, moins de 0,3 ms ; effacement des flux oubliés par `idx_*_feed`, 0,2 ms. Le `SCAN feed` de la sélection des flux oubliés existait avant la story.
     - Mise en service : 540 000 lignes non lues (270 abonnements × 2 000 articles) en 12,7 s, le parcours de `account_feed` suivi d'un index de `article`. Six index à tenir sur `unread_article`, dont les deux que Doctrine ajoute pour les clés étrangères, `IDX_…(account_id)` et `IDX_…(article_id)`, qu'aucune requête n'utilise.
     - Aucun `SCAN` sur `unread_article` ni `read_article`.

10. [x] **Navigateur et documentation**
    - Objectif : parcours complet et règles du projet à jour.
    - Fichiers : `ReadStateBrowserTest`, `AGENTS.md`.
    - Vérification : `CI=1 castor qa` vert.
    - Commitable seule : oui.

## Critères de sortie

- [x] `doctrine:schema:validate` vert, et les deux migrations jouées puis annulées sur une copie de la base de dev.
- [x] Les plans d'`EXPLAIN QUERY PLAN` de l'étape 9 utilisent un index pour chaque lecture de `unread_article` et de `read_article`. Ils sont résumés dans ce plan.
- [x] Aucune requête de liste ni de compteur ne parcourt les articles déjà lus d'un flux.
- [x] `markPage` ne déplace que des lignes non lues du compte, parmi les identifiants reçus.
- [x] L'effacement d'un flux oublié ne laisse aucune ligne dans les deux tables.
- [x] `AGENTS.md` ne parle plus de curseur par flux ni d'état de lecture dans les spaces.
- [x] `CI=1 castor qa` vert : Mago, symfony-lsp, `lint:*`, traductions, suites `default` et `e2e`.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Remplissage initial volumineux, joué au démarrage du conteneur | moyenne | Un seul `INSERT … SELECT`, mesuré à l'étape 9 : 540 000 lignes en 12,7 s. Le nombre de lignes de production (index × articles) est inconnu du dépôt : le relever avant le déploiement. |
| Création des lignes à l'arrivée pour un flux très suivi | faible | Un `INSERT … SELECT` par lecture, dans la transaction existante, indexé par `idx_account_feed_feed`. |
| Les pages marquent lu sur un `GET` (page d'un article, « Original ») : un préchargement marquerait à tort | faible | Pages réservées aux comptes connectés, aucun préchargement de liens dans le projet. À revoir si des règles de spéculation arrivent. |
| Retour du navigateur sur une liste en cache montrant encore l'article ouvert | moyenne | Accepté, comme Miniflux. La liste se recalcule au prochain rendu. |
| Lignes non lues de flux qu'on ne suit plus, en tête de l'index d'un compte | faible | La jointure avec `account_feed` les écarte. Volume borné par les non-lus au moment du départ. |
| `entry_count` approximatif pour un flux qui ne classe pas ses entrées par date | faible | La fenêtre prend les plus récents par date de parution. Au pire, quelques anciens articles non lus ou un récent antérieur, visible sur la page du flux. |
| Clés étrangères non appliquées par SQLite | élevée | Suppressions explicites dans `eraseForgotten`, couvertes par `ForgottenFeedsTest`. |

## Questions ouvertes

_(aucune)_
