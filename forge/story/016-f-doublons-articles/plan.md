# Plan technique — Un article qui arrive par plusieurs flux ne s'affiche qu'une fois

> **But** : figer le comment technique du regroupement des copies d'un article : la clé d'adresse de chaque article, l'état de lecture et les étagères gardés par adresse au lieu de l'être par article, la copie montrée et sa tenue à jour, la conversion des données existantes, et l'ordre de livraison.
> **Registre** : technique
> **Story** : `forge/story/016-f-doublons-articles/`
> **Amont** : `pitch.md`

## Approche retenue

Chaque article porte, calculées à la lecture de son flux, deux clés d'adresse et un drapeau. La clé de l'adresse de l'entrée est le condensat de cette adresse rangée comme l'adresse d'un flux (`FeedAddress` : sans schéma, hôte en minuscules, sans port par défaut, sans fragment, sans barres finales), après le retrait des paramètres `utm_*`. Une entrée sans adresse, ou dont l'adresse ne se range pas, prend pour clé son propre identifiant : elle n'est le même article qu'aucune autre. La clé de la cible est celle de `target_url` (story 015), null sans cible. Le drapeau dit si l'adresse de l'entrée quitte le site de son flux (`LinkedSite::of`). Pour un compte, la clé d'une copie est celle de sa cible quand le compte range le flux suivi dans « aggregator » et que la cible existe, sinon celle de son adresse. La copie est un original quand elle ne prend pas sa cible et que son adresse reste sur le site de son flux, un relais sinon (règle 6 du pitch).

L'état d'un compte ne se garde plus par article mais par adresse, dans une seule table `account_article` : une ligne par compte et par clé, qui remplace `unread_article`, `read_article` et `shelved_article`. Elle porte l'état (non lu, date de lecture, dates de « Favoris » et de « À lire plus tard ») et la copie montrée : l'article, son flux, sa date, et le nombre des autres copies. Les listes paginent sur la copie montrée par des index partiels, une ligne par adresse : « Articles », « Historique », « Favoris », « À lire plus tard », et la liste d'une catégorie, qui garde les adresses dont une copie est dans la catégorie et montre la même ligne que « Articles ». La page d'un flux continue de parcourir ses articles et lit l'état de chacun par sa clé. Les actions du lecteur (ouvrir, marquer la page lue, marquer non lu, annuler, l'étoile et l'horloge) agissent sur l'adresse, donc sur toutes les copies d'un coup.

La copie montrée suit la règle 7 du pitch parmi les copies des flux que le compte suit, anciennes adresses comprises (`followedFeed()`) : l'original apporté le premier, sinon le relais le plus récent. Un seul calcul la tient à jour, appelé à chaque événement qui change les copies d'une adresse pour un compte : un article qui arrive, une entrée dont l'adresse ou la cible change, un flux qui entre dans l'index du compte ou qui en sort, un flux qui entre dans « aggregator » ou qui en sort, un changement d'adresse de flux, l'effacement d'un flux oublié. Quand la clé d'une copie change pour un compte, son état passe à la nouvelle clé et s'y réunit : lu l'emporte sur non lu, la date de lecture et celles des étagères gardent la plus ancienne. Un flux qui sort de « aggregator » rend ainsi à ses entrées l'état qu'avait l'article (règle 24). La migration calcule les clés de tous les articles, convertit l'état existant par la même règle de réunion, et supprime les trois anciennes tables.

### Mécanismes mobilisés

- **`FeedAddress`** : le rangement d'adresse déjà documenté dans le lexicon, réutilisé sans changer la clé des records d'abonnement. Le retrait des `utm_*` se fait avant, hors de `FeedAddress`.
- **`LinkedSite::of()`** : la même notion de « site » que la ligne et la cible (`www.` ignoré), pour le drapeau de l'entrée qui quitte le site de son flux.
- **L'upsert de `ArticleRepository::record`** : les clés et le drapeau entrent dans `EntryRow` comme l'adresse et la cible, et leur changement compte dans la condition de mise à jour. Les arrivées et les changements de clé se traitent dans la même transaction, comme `addArrivals` aujourd'hui.
- **Le rattrapage `ArticleTargets` et `feed.targets_version`** : il recalcule aussi les clés et le drapeau, que le site du flux change ou que la règle change. Sans saut de version : la migration remplit tout.
- **La reconstruction de l'index (`AccountFeedRepository`, `AccountFeedRows::write`)** : le seul passage des abonnements, des désabonnements et des catégories, « aggregator » compris. Elle sait quels flux entrent, sortent ou changent de catégorie, et appelle la tenue à jour pour ces flux.
- **`followedFeed()` de `ReadsArticleLines`** : une copie d'une ancienne adresse compte comme une copie du nouveau flux, comme dans toutes les listes (question 2 du pitch, tranchée (a)).
- **Index partiels de SQLite** : un index par liste sur `account_article`, chacun limité aux lignes de sa liste (`WHERE unread = 1`, `read_at IS NOT NULL`…), pour la pagination par curseur d'aujourd'hui. DBAL n'écrit pas d'index partiel pour SQLite : le mapping les déclare sans `WHERE`, la migration écrit le `WHERE`.
- **Les flux des copies gardés sur la ligne** (`copy_feeds`, liste JSON) : écrits par le même calcul que la copie montrée, ils servent les comptes par flux, ceux de la barre des catégories et le filtre de la liste d'une catégorie, sans rechercher les copies à la lecture (229 ms → 20 ms pour la barre sur la base représentative).
- **Une fonction PHP enregistrée sur la connexion SQLite dans `up()`** (`Pdo\Sqlite::createFunction`) : la migration calcule les clés de tous les articles en un `UPDATE`, avec le code PHP du rangement, avant de construire les index ; la conversion de l'état est une suite d'instructions SQL (`ReadStateConversion`) placée entre la création de `account_article` et la suppression des anciennes tables, et `down()` en fait autant à l'envers. Rien en `postUp` : tout le SQL se lit en `--dry-run`.
- **Des clés ICU avec `{count}`** : « +1 source », « +N sources », et l'intitulé des sources de la page de l'article, dans les deux langues.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| État gardé sur chaque copie, aligné à chaque écriture | Choisi contre au plan : l'état par adresse est celui qu'un enregistrement de favori dans le compte nommera, et un article lu reste lu quand un autre flux le rapporte. |
| État gardé là où le lecteur agit, réuni à la lecture | Quand la copie montrée n'a pas de ligne, la liste des non-lus, paginée sur `unread_article`, ne peut pas la classer à sa date sans refaire toutes les listes. |
| Trois tables gardées, réindexées par adresse | La copie montrée serait à tenir à jour à trois endroits, et lire ou non lu déplacerait des lignes entre tables. |
| Une liste de catégorie qui choisit sa copie parmi les flux de la catégorie | Son ordre ne viendrait d'aucune date gardée : chaque page trierait les non-lus de la catégorie. La règle 17 du pitch a changé au plan. |
| Une table des adresses, avec des identifiants entiers sur `article` | Index plus petits, mais un upsert de plus à chaque lecture, et un nettoyage à l'effacement d'un flux oublié. |
| Clés calculées à la lecture suivante de chaque flux, état converti plus tard par une commande | Deux modèles en service en même temps, et une étape manuelle en production. |
| Adresse rangée gardée en clair au lieu d'un condensat | Jusqu'à 2 048 octets par article dans deux index, pour une égalité qu'un condensat de 16 octets donne. |

## Modèle de données

La migration est générée par `doctrine:migrations:diff` sur le gestionnaire d'entités de l'application, puis complétée par `postUp` pour le calcul des clés et la conversion. Son SQL est relu : les trois colonnes de `article` restent des `ALTER TABLE ... ADD COLUMN`, sans copie de la table.

### Modification de `Article`

`app/src/Entity/Article.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `addressKey` | binaire 16 (`address_key`) | oui dans le schéma, rempli pour tout article | 16 premiers octets du SHA-256 de l'adresse rangée sans `utm_*` ; l'identifiant de l'article quand l'adresse manque ou ne se range pas. Nullable pour rester un `ADD COLUMN` ; la migration le remplit, chaque lecture l'écrit. Index `idx_article_address_key`. |
| `targetKey` | binaire 16 (`target_key`) | oui | la même clé pour `target_url` ; null sans cible. Index partiel `WHERE target_key IS NOT NULL`. |
| `leavesSite` | booléen (`leaves_site`) | non | défaut 0 ; 1 quand l'adresse de l'entrée mène hors du site de son flux. Recalculé avec la cible quand le site du flux change. |

### Nouvelle structure `AccountArticle`

`app/src/Entity/AccountArticle.php`, table `account_article`. L'état d'un compte pour une adresse, et la copie qui la montre. Une ligne n'existe que tant qu'elle porte un état : non lue, lue, ou sur une étagère. Aucun état, aucune ligne : c'est l'article « plus ancien que l'abonnement » d'aujourd'hui.

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `id` | entier, auto | non | |
| `account` | ManyToOne (`Account`) | non | `account_id`, `onDelete: CASCADE` |
| `addressKey` | binaire 16 (`address_key`) | non | la clé de l'article pour ce compte (sa cible quand le compte range le flux dans « aggregator ») ; unique avec `account_id` |
| `article` | ManyToOne (`Article`) | non | `article_id` : la copie montrée ; effacée explicitement avec les flux oubliés, les clés étrangères n'étant pas appliquées par SQLite ici (`FeedRepository`) |
| `feedId` | entier (`feed_id`) | non | le flux de la copie montrée, recopié pour les comptes par flux |
| `publishedAt` | date (`published_at`) | non | la date de la copie montrée, recopiée pour l'ordre des listes |
| `otherCopies` | petit entier (`other_copies`) | non | défaut 0 ; les autres copies dans les flux suivis, le N de « +N sources » |
| `copyFeeds` | texte (`copy_feeds`) | oui | liste JSON des flux de l'index qui ont une copie, quand la ligne a d'autres copies ; lue par les comptes et la liste d'une catégorie |
| `unread` | booléen | non | défaut 0 |
| `arrival` | entier | non | le rowid de la copie qui a créé la ligne, gardé quand la copie montrée change : la borne des articles arrivés pendant l'affichage d'une liste (`ArrivedArticles`) |
| `readAt` | date (`read_at`) | oui | la première lecture, l'ordre de l'historique |
| `favoriteAt` | date (`favorite_at`) | oui | l'entrée dans « Favoris » |
| `laterAt` | date (`later_at`) | oui | l'entrée dans « À lire plus tard » |

Contraintes : `unique (account_id, address_key)` ; `unread = 1` et `read_at IS NOT NULL` jamais ensemble. Index partiels : `(account_id, published_at, article_id) WHERE unread = 1` pour « Articles » et les catégories ; `(account_id, read_at, published_at, article_id) WHERE read_at IS NOT NULL` pour l'historique ; `(account_id, published_at, article_id) WHERE favorite_at IS NOT NULL` et `WHERE later_at IS NOT NULL` pour les étagères ; `(account_id, feed_id) WHERE unread = 1` pour les comptes par flux ; `(account_id) WHERE unread = 1 AND other_copies > 0` pour les adresses à plusieurs copies. Index `(article_id)` pour l'effacement et la tenue à jour.

L'état reste l'exception durable de la vision : gardé par RssBase, sans export. Les étagères restent le prototype qu'elles sont, sans export, jusqu'à la ligne `favoris` du backlog.

### Suppression de `UnreadArticle`, `ReadArticle` et `ShelvedArticle`

Leurs tables sont converties puis supprimées par la même migration. `down()` les recrée à partir de `account_article`, en donnant l'état de chaque adresse à chacune de ses copies dans les flux suivis.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Article/ArticleAddress.php` | Le rangement d'une adresse d'article (retrait des `utm_*`, puis `FeedAddress`) et sa clé de 16 octets, l'identifiant de l'article à défaut. |
| `app/src/Entity/AccountArticle.php` | La ligne d'état d'un compte pour une adresse, ses index partiels. |
| `app/src/Repository/AccountArticleRepository.php` | Les actions du lecteur par adresse (ouvrir, lire, non lu, annuler, étagères). |
| `app/src/Repository/ArticleCopy.php` | Le seul fragment SQL de ce qu'est une copie pour un compte : sa clé, son flux suivi, les copies d'une ligne, et l'instruction qui choisit la copie montrée. |
| `app/src/Repository/ArticleSources.php`, `app/src/Article/ArticleSource.php` | Les autres sources d'un article, que sa page nomme. |
| `app/src/Repository/ArticleCopies.php` | La tenue à jour des lignes : copie montrée et nombre de copies selon la règle 7, arrivée, entrée dans l'index, sortie, changement de clé avec réunion de l'état, effacement. |
| `app/src/Article/ReadStateConversion.php` | La conversion des trois anciennes tables en `account_article`, appelée par `postUp` et par son test. |
| `app/src/Migrations/` (nouvelle version) | Colonnes de `article`, table `account_article`, clés calculées, état converti, anciennes tables supprimées ; `down()` qui les recrée. |
| `app/tests/Unit/Article/ArticleAddressTest.php` | Schéma, port, fragment, barres finales, `utm_*` retirés et autres paramètres gardés, hôte international, adresse refusée, entrée sans adresse. |
| `app/tests/Integration/Repository/ArticleCopiesTest.php` | Chaque événement de la tenue à jour, et l'invariant après chacun : une ligne par adresse, la bonne copie montrée, le bon nombre de copies. |
| `app/tests/Integration/Article/ReadStateConversionTest.php` | Des lignes des anciennes tables converties : lu l'emporte, dates les plus anciennes, étagères réunies, copie montrée, puis `down()`. |
| `app/tests/Functional/DuplicatesTest.php` | Les critères d'acceptation, sur des flux de `FakeWeb` : un blog, un flux à la Hacker News, un canal à la Telegram. |
| `app/tests/Integration/Repository/ArticleCopiesIndexTest.php`, `ArticleCopiesKeyTest.php`, `KeepsCopies.php` | Les événements de l'index et des clés, et l'invariant commun aux trois classes de test de la tenue à jour. |
| `app/tests/E2E/DuplicatesBrowserTest.php` | « +1 source » sur la ligne, les sources de la page de l'article, l'article lu partout après son ouverture. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/src/Entity/Article.php` | Ajouter `address_key`, `target_key`, `leaves_site` et leurs index. |
| `app/src/Feed/Refresh/EntryRow.php` | Ajouter les deux clés et le drapeau de l'entrée. |
| `app/src/Feed/FeedAddress.php` | Donner le condensat de l'adresse rangée (`digest()`), sans changer la clé des records. |
| `app/src/Repository/ArticleRepository.php` | `findKnown` renvoie les clés ; `record` les écrit, compte leur changement, puis appelle la tenue à jour pour les arrivées et les clés changées ; `findLines` (page d'un flux) et `findReadable` lisent l'état par la clé de la copie. |
| `app/src/Feed/Refresh/ArticleTargets.php`, `app/src/Repository/ArticleTargetRows.php` | Le rattrapage écrit aussi les clés et le drapeau, puis appelle la tenue à jour pour les copies dont la clé a changé. |
| `app/src/Repository/ReadsArticleLines.php` | Le fragment de la clé d'une copie pour le compte ; `STATE` et `SHELVES` par clé ; la pagination sur `account_article` ; `line()` reçoit le nombre des autres copies. |
| `app/src/Repository/UnreadArticleRepository.php` | Lire `account_article` : lignes non lues, filtre de catégorie sur la copie montrée ou, pour une adresse à plusieurs copies, sur l'une d'elles ; total plafonné ; comptes par flux par `feed_id`, plus les adresses à plusieurs copies dépliées. `addArrivals`, `addRead` et `addRecentOf` passent à `ArticleCopies`. |
| `app/src/Repository/ReadArticleRepository.php` | Lire l'historique dans `account_article`. |
| `app/src/Repository/ShelvedArticleRepository.php` | Lire les étagères dans `account_article` ; l'ajout et le retrait passent à `AccountArticleRepository`. |
| `app/src/Repository/AccountFeedCategoryRepository.php` | `countUnread` compte une fois chaque adresse non lue dont une copie est dans la catégorie. |
| `app/src/Repository/AccountFeedRepository.php`, `app/src/Repository/AccountFeedRows.php` | Après l'écriture de l'index : tenue à jour des flux entrés (non-lus récents), sortis, et de ceux qui entrent dans « aggregator » ou en sortent (changement de clé). |
| `app/src/Repository/FeedRepository.php` | L'effacement d'un flux oublié refait la copie montrée des lignes qui la prenaient dans ce flux, et supprime celles qui n'ont plus de copie, au lieu de vider les trois anciennes tables. |
| `app/src/Repository/ArrivedArticles.php` | La borne porte sur `account_article.arrival`. |
| `app/src/Article/ReadState.php` | Agir par adresse, par `AccountArticleRepository`. |
| `app/src/Twig/Components/ShelvesArticles.php` | L'étoile et l'horloge par `AccountArticleRepository`. |
| `app/src/Article/ArticleLine.php` | Ajouter le nombre des autres copies, 0 sur la page d'un flux. |
| `app/src/Controller/ArticleController.php` | Donner à la page de l'article la liste des autres sources. |
| `app/templates/article/_line.html.twig` | « +N sources » quand la ligne en a. |
| `app/templates/article/show.html.twig` | Les autres sources : le nom de leur flux, vers sa page, et « Voir sur … » vers leur entrée quand elle a une autre adresse que l'article. |
| `app/translations/messages+intl-icu.fr.yaml`, `app/translations/messages+intl-icu.en.yaml` | « +{count} source(s) » au pluriel ICU, l'intitulé des sources de la page de l'article. |
| Tests existants : `app/tests/Integration/Article/ReadStateTest.php`, `Repository/UnreadArticleRepositoryTest.php`, `Repository/MovedFeedTest.php`, `Feed/ForgottenFeedsTest.php`, `Feed/RefreshFeedsHandlerTest.php`, `ResetsTheReading.php`, `app/tests/Functional/ImportTest.php`, `ImportWritingTest.php`, `UnreadCountTest.php` | Passer des trois anciennes tables à `account_article`, sans changer ce qu'ils vérifient. |
| `AGENTS.md` | Règles du domaine : l'état et les étagères gardés par adresse, les clés d'adresse calculées à la lecture, la copie montrée et sa tenue à jour. |
| `forge/glossaire.md` | « Articles », « Page d'un article » et « Catégorie » décrivent le regroupement, par `/forge:sync`. |
| `forge/stack.md` | Les tables de l'état de lecture, par `/forge:sync`. |

### Fichiers à supprimer

| Fichier | Raison |
|---|---|
| `app/src/Entity/UnreadArticle.php`, `app/src/Entity/ReadArticle.php`, `app/src/Entity/ShelvedArticle.php` | Remplacées par `AccountArticle`. |

## Hors scope

- **Regroupement sur la page d'un flux** : elle garde ses entrées, l'état de chacune lu par sa clé ; le regroupement par identité des anciennes adresses (`MovedFeedRepository::withOldAddresses`) reste tel quel.
- **Commande de réparation des lignes** : la tenue à jour est testée événement par événement. Une commande ne viendrait qu'avec un écart constaté.
- **Saut de `ArticleTarget::VERSION`** : la migration remplit les clés, le rattrapage ne fait que les garder à jour.
- **Favoris dans le compte** : la clé d'adresse prépare un enregistrement qui nomme l'article par son adresse, mais rien n'est écrit dans le compte ici.
- **Autres paramètres de suivi que `utm_*`** et rangement plus poussé des requêtes (ordre des paramètres) : hors du pitch.

## Impacts transverses

- **Cloisonnement des données** : chaque ligne appartient à un compte, et toutes les requêtes partent du compte de la session. La clé d'une copie dépend des catégories du seul compte. Les autres sources d'un article ne sont que les flux que le compte suit ; le nom d'un flux privé ne s'affiche qu'à lui. Aucune adresse de site n'entre dans les logs (`RedactSiteAddress`), et les clés sont des condensats.
- **Déclinaisons / thèmes** : « +N sources » et les sources de la page de l'article, sur les deux sites, dans le thème sombre, sur écran large et à 390 points, avec la cible tactile des liens de l'en-tête (`pointer-coarse:min-h-11`).
- **Traduction / i18n** : deux clés ICU, en français et en anglais, avec le pluriel de `{count}`.
- **API / exposition externe** : non. Le lexicon ne change pas, rien n'est écrit dans le compte.
- **Droits d'accès** : inchangés. La page d'un article passe toujours par `findReadable` pour le compte ; la liste des sources se lit pour le compte de la session.
- **Emails / notifications** : non.
- **Migration de données** : oui. Trois colonnes ajoutées à `article` et remplies, état des trois anciennes tables converti dans `account_article`, puis ces tables supprimées. Réversible par `down()`, qui donne l'état d'une adresse à toutes ses copies.
- **Comportement par défaut** : actif pour tous. Un compte dont les flux ne se recoupent pas garde ses listes, ses comptes et ses pages à l'identique : une adresse, une copie.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/Article/ArticleAddress.php` | unit | http et https, port par défaut, fragment, barres finales : une clé ; `utm_source=rss` et `utm_medium` retirés, `?id=3` gardé, `?` vide retiré ; hôte international ; adresse refusée par `FeedAddress` et entrée sans adresse : la clé de l'identifiant. |
| `app/src/Repository/ArticleCopies.php` | intégration | Arrivée d'un relais puis de l'original : la ligne passe à l'original, état gardé ; relais arrivé après la lecture : lu ; deux originaux : le premier ; deux relais : le plus récent ; republication dans le même flux : une ligne, une autre copie ; entrée et sortie de l'index ; « aggregator » ajouté (réunion, lu l'emporte) puis retiré (le post garde l'état) ; adresse ou cible d'une entrée qui change ; mémo d'ancienne adresse ; effacement d'un flux oublié ; un autre compte non touché. Après chaque cas, l'invariant de la table. |
| `app/src/Article/ReadStateConversion.php` | intégration | Lignes des anciennes tables pour deux copies d'une adresse : lue et non lue donnent lue à la première date ; deux étoiles donnent une étoile à la première date ; copie montrée selon la règle 7 ; compte qui range le flux dans « aggregator » ou non ; `down()` redonne les anciennes tables. |
| `ReadState`, `AccountArticleRepository` | intégration | Ouvrir, marquer la page lue, cocher, annuler, marquer non lu, étoile et horloge, sur une adresse à deux copies : chaque action vaut pour les deux, « Annuler » remet l'état d'avant. |
| `/`, `/categories/{name}`, `/feeds/{key}`, `/history`, `/favorites`, `/later`, `/articles/{id}`, `/articles/{id}/original`, `/subscriptions` | functional | Les critères d'acceptation du pitch, un par un, sur des flux `FakeWeb` : lignes, « +N sources », sources de la page, comptes de « Articles », de la barre des catégories et de chaque flux, page d'un flux sans « +N sources », listes d'un autre compte inchangées. |
| `DuplicatesBrowserTest` | e2e | Dans un navigateur, la ligne « +1 source », la page de l'article et ses sources, puis l'article lu sur la page de chaque flux après l'avoir ouvert. |
| Requêtes des listes, des comptes, des pages et de la tenue à jour | intégration (EXPLAIN) | Sur une base représentative construite comme aux stories 011 et 015 (environ 250 000 articles), avec un compte de 20 000 non-lus dont quelques milliers d'adresses à plusieurs copies et une catégorie « aggregator » : plans avant et après, index partiels utilisés, pas de tri temporaire pour les listes, durées consignées. |

**Hors scope tests** :

- Pas de test qui inspecte le SQL de la migration : son effet se vérifie par `ReadStateConversionTest`, et le SQL se relit.
- L'apparence, en clair, en sombre et sur téléphone, se vérifie par des captures à la main.
- Pas de test de charge de la migration : sa durée se mesure une fois sur la base représentative et se consigne.

## Ordre d'exécution

1. [x] **Clés d'adresse des articles**
   - Objectif : chaque lecture et chaque rattrapage écrivent les deux clés et le drapeau.
   - Fichiers : `ArticleAddress`, `Article`, `EntryRow`, `ArticleRecorder`, `ArticleRepository::findKnown` et `::record` (colonnes seules), `ArticleTargets`, `ArticleTargetRows`, migration (colonnes, et clés de tous les articles dans `postUp`), `ArticleAddressTest`.
   - Vérification : tests unitaires et d'intégration ; migration en `up`, `down` et `--dry-run` ; trois `ADD COLUMN` sans copie de table ; durée du calcul des clés sur la base représentative.
   - Commitable seule : oui.

2. [x] **État par adresse**
   - Objectif : `account_article` remplace les trois tables, l'état existant est converti, et chaque lecture et chaque action passent par elle. Sans copie multiple, rien ne change à l'écran.
   - Fichiers : `AccountArticle`, `AccountArticleRepository`, `ReadStateConversion`, la même migration (table, conversion, suppression, `down()`), `ReadsArticleLines`, les trois repositories de listes, `AccountFeedCategoryRepository`, `ArrivedArticles`, `ReadState`, `MarkedPage`, `ShelvesArticles`, `FeedRepository`, tests existants adaptés, `ReadStateConversionTest`.
   - Vérification : suites `default` et `e2e` vertes sans changer ce qu'elles vérifient ; EXPLAIN de chaque liste et de chaque compte avant et après.
   - Commitable seule : oui.

3. [x] **Copie montrée tenue à jour**
   - Objectif : les copies d'une adresse forment une ligne, quel que soit l'ordre des événements.
   - Fichiers : `ArticleCopies`, `ArticleRepository::record`, `ArticleTargets`, `AccountFeedRepository`, `AccountFeedRows`, `MovedFeedRepository`, `FeedRepository`, `ArticleCopiesTest`.
   - Vérification : tests d'intégration ; EXPLAIN et durée de la tenue à jour pour une lecture de 100 articles suivis par 50 comptes, et pour un flux de 8 000 articles qui entre dans « aggregator ».
   - Commitable seule : oui.

4. [x] **« +N sources » et sources de la page de l'article**
   - Objectif : le lecteur voit combien d'autres sources a un article, et lesquelles sur sa page.
   - Fichiers : `ArticleLine`, `ArticleController`, `AccountArticleRepository` (sources), `_line.html.twig`, `show.html.twig`, traductions, `DuplicatesTest`.
   - Vérification : tests fonctionnels ; captures des deux sites, sur écran large et à 390 points.
   - Commitable seule : oui.

5. [x] **Parcours dans le navigateur, documentation et QA finale**
   - Objectif : le parcours complet vérifié, les règles du domaine et le glossaire à jour.
   - Fichiers : `DuplicatesBrowserTest`, `AGENTS.md`, `forge/glossaire.md` par `/forge:glossary`, `forge/stack.md` par `/forge:stack`, `app/igor-baseline.json` si Igor relève un état gardé justifié.
   - Vérification : `nix develop -c castor qa`, puis `castor qa --coverage-since=main`.
   - Commitable seule : oui.

## Critères de sortie

- [x] Chaque article a une `address_key` après la migration et après chaque lecture ; `target_key` suit `target_url`.
- [x] Les tables `unread_article`, `read_article` et `shelved_article` n'existent plus, et `account_article` tient l'état converti (`ReadStateConversionTest`).
- [x] Pour tout compte et toute adresse, une ligne au plus, dont la copie montrée suit la règle 7 et dont `other_copies` compte les autres copies des flux suivis, après chaque événement de la tenue à jour (`ArticleCopiesTest`).
- [x] Les suites existantes restent vertes sans changer ce qu'elles vérifient : un compte sans copie multiple voit ses listes et ses comptes à l'identique.
- [x] EXPLAIN avant et après consignés pour les quatre listes, la page d'un flux, la page d'un article, les trois comptes et la tenue à jour, sur la base représentative : les listes et le total ne sont pas plus lents qu'aujourd'hui, la durée des comptes par flux à 20 000 non-lus est consignée et revue au-delà de 50 ms.
- [x] Durée de la migration consignée sur la base représentative, et revue avant le déploiement au-delà de 30 s.
- [ ] La migration passe en `up`, `down` et `--dry-run`.
- [x] `nix develop -c castor qa` vert : Mago, symfony-lsp, `lint:*`, traductions, Igor, suites `default` et `e2e`.
- [x] Captures d'une ligne « +N sources » et de la page d'un article à plusieurs sources, sur les deux sites, dans le thème sombre, sur écran large et sur téléphone.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Un chemin qui change les copies d'une adresse oublie la tenue à jour, et une ligne montre une copie fausse ou disparaît | moyenne | Un seul calcul de la copie montrée, appelé par chaque chemin ; un test d'intégration par événement, qui vérifie l'invariant de toute la table après coup. |
| La migration bloque le démarrage du conteneur (migrations `--all-or-nothing` au démarrage) | moyenne | Clés en un `UPDATE` par une fonction PHP enregistrée, conversion en SQL ensembliste ; durée mesurée sur la base représentative, revue au-delà de 30 s. |
| La conversion perd ou fausse un état | faible | Règle de réunion testée par `ReadStateConversionTest` ; `down()` qui recrée les anciennes tables ; sauvegarde de `/data` avant le déploiement, comme pour toute migration. |
| Les comptes par flux ralentissent, car une adresse à plusieurs copies se compte dans chacun de ses flux | moyenne | Comptage par `feed_id` de la copie montrée pour les adresses à une copie, par l'index partiel ; seules les adresses à plusieurs copies se déplient. Durée mesurée. |
| La copie montrée change pendant qu'une liste est affichée, et sa ligne sort de la page tenue | moyenne | La borne des arrivées porte sur `arrival`, gardé quand la copie montrée change, et non sur la copie elle-même. |
| L'entrée d'un gros flux dans « aggregator » réécrit beaucoup de lignes d'un coup | faible | Seules les lignes de ce compte pour les clés de ce flux changent, dans la transaction de la reconstruction de l'index ; durée mesurée sur un flux de 8 000 articles. |
| Une collision de condensat réunit deux articles | très faible | 16 octets de SHA-256 : la probabilité reste négligeable pour des milliards d'adresses. |

## Questions ouvertes

_(aucune)_
