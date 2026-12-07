# Plan technique — Modifier un abonnement et ranger ses flux par catégories

> **But** : figer le comment technique de la modification d'un abonnement et des catégories : champs du lexicon, réécriture des records, mémo des anciennes adresses, index des catégories, listes par catégorie, proposition des dossiers après l'import.
> **Registre** : technique
> **Story** : `forge/story/010-f-modifier-abonnement-categories/`
> **Amont** : `pitch.md`

## Approche retenue

Le record `io.rssbase.feed.subscription` gagne deux champs optionnels aux noms et aux limites de Skyreader : `customTitle`, le titre choisi par le compte, et `tags`, ses catégories (10 au plus, de 64 graphèmes chacune). `title` garde son sens, le titre du flux à l'abonnement. `Subscription` porte ces deux champs, et aussi les champs qu'il ne connaît pas (`extra`) : toute réécriture rend le record avec ce qu'un autre client y a mis, sauf le passage du privé au public, qui ne les publie pas : la confirmation ne peut pas les montrer. Aujourd'hui, un changement de visibilité les efface. Une modification qui garde la clé et le lieu est une mise à jour en place : `Write::update`, soit `#update` dans `com.atproto.repo.applyWrites` et `com.atproto.space.applyWrites`, et un `UPDATE` dans `private_subscription`. La permission du space demande donc `action=update`. Une modification qui change la clé (nouvelle adresse) ou le lieu (visibilité) écrit la nouvelle copie avant de supprimer l'ancienne, comme `VisibilityChange` aujourd'hui. Un service `SubscriptionEdit` porte la mise à jour en place et délègue le changement de visibilité à `VisibilityChange`, le changement d'adresse à `AddressChange`.

Côté RssBase, deux tables s'ajoutent à l'index. `account_feed_category` porte les catégories de chaque flux suivi. Elle est réécrite par `AccountFeedRepository::follow` comme le titre et le lieu. Les listes par catégorie, leurs compteurs et le filtre de « Abonnements » la joignent. `moved_feed` est le mémo des anciennes adresses : pour un compte, l'ancien flux et le flux qui le continue. Un fragment SQL partagé, « les flux visibles du compte » (les lignes de `account_feed`, plus les anciens flux dont le successeur y est), remplace la jointure sur `account_feed` dans les requêtes qui montrent des articles. Les requêtes qui choisissent les flux à lire (`takeDue`, `takeUnreadSince`, `readingProgress`, `findFailingFor`) restent sur `account_feed` : un ancien flux n'est plus lu pour ce compte. L'écran « Modifier » est une page servie par un contrôleur (`/feeds/{key}/edit`, jeton CSRF), qui reprend la recherche d'un flux et la page de choix de « S'abonner ». La liste d'une catégorie est `ArticleList` avec une catégorie, servie à `/categories/{name}`, et son écran « Modifier » (renommer, supprimer) à `/categories/{name}/edit`. La page d'un flux montre les articles d'une ancienne adresse parus jusqu'au changement (`moved_at`), et cache la copie d'un article que la nouvelle adresse publie de nouveau avec la même identité. Les dossiers d'un fichier OPML sont gardés dès le dépôt dans `opml_import_folder`, et proposés sur `/subscriptions/import` une fois l'import terminé.

### Mécanismes mobilisés

- **`com.atproto.repo.applyWrites` et `com.atproto.space.applyWrites` avec `#update`** : une modification qui garde la clé ne passe pas par une suppression. Aucune copie ne manque entre deux appels, et la clé dérivée de l'adresse reste la même. Les deux lexicons définissent `#update`. La permission `repo:io.rssbase.feed.subscription` n'a pas de liste d'actions et l'accorde déjà.
- **Écriture avant suppression** (`VisibilityChange::move`) : reprise pour l'adresse et la visibilité, avec la relecture par `has()` quand une réponse se perd.
- **`AccountFeedRows::addImported`** : un flux qui entre dans l'index par un changement d'adresse n'apporte aucun non-lu (règle 11 du pitch), comme un flux importé. `skips_backlog` couvre le flux qui n'a encore jamais été lu, ou dont la dernière lecture réussie a plus de deux intervalles de lecture.
- **Index reconstruit à chaque visite** (`AccountFeedRepository::follow`) : la comparaison des flux qui changent inclut les catégories, qui sont réécrites dans la même transaction que le titre et le lieu.
- **Contrôleur et jeton CSRF**, comme `SubscribeController` : la recherche d'une adresse prend jusqu'à 15 s et passe par le limiteur `feed_lookups`. La page de choix entre plusieurs flux existe déjà.
- **Contrôleur Stimulus** pour les pastilles de catégories : ajout, retrait et suggestions d'un `<datalist>` des catégories du compte. Les catégories partent en champs cachés `categories[]`.
- **Live Component pour la barre des catégories** (`CategoryBar`) : il se réaffiche sur `readStateChanged`, comme `UnreadCount`, pour garder les compteurs à jour.
- **Tâche de chaque minute** (`RefreshDueFeedsHandler`) : `AccountFeedRepository::removeAbsentSince` purge les mémos sans successeur suivi depuis un jour, avec l'horloge de la base, et garde ceux d'un compte absent depuis 30 jours ; `ForgottenFeeds` épargne de l'effacement un flux qu'un mémo cite. Un mémo dont l'ancien flux entre de nouveau dans l'index est effacé aussitôt (`MovedFeedRepository::forgetFrom`).
- **Pliage de casse Unicode** (`mb_convert_case(..., MB_CASE_FOLD)` après une normalisation NFC par `intl`) : il donne la clé d'égalité de deux catégories (règle 17), stockée et indexée dans `account_feed_category.folded`.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Redéfinir `title` comme « titre choisi » et ajouter un champ `categories` propre à RssBase | Changer le sens d'un champ publié contredit le principe 2. `customTitle` et `tags` existent chez Skyreader, dont le lexicon reprend déjà les noms. |
| Réécrire dans le space par suppression puis création de la même clé, sans `update` | Le lexicon ne garantit pas qu'un lot s'applique d'un bloc. Une perte de la réponse entre les deux laisserait l'abonnement privé sans copie. |
| `update` demandé seulement au moment de modifier un abonnement privé | Il faudrait deux niveaux de permission sur le space dans `Scope` et `LibraryAccess`. Demander `update` à tous coûte une réapprobation, une seule fois, et l'écran « Approuver de nouveau » existe déjà. |
| Garder la ligne `account_feed` de l'ancien flux, marquée « déménagé » | La reconstruction de l'index, la lecture planifiée, « Actualiser », les échecs et les compteurs devraient tous l'exclure : plus d'endroits à filtrer que les listes. |
| Rattacher au nouveau flux les lignes lu, non lu et étagère de l'ancien | `findReadable` et la page du flux joignent par `article.feed_id` : les anciens articles ne seraient plus ouverts ni montrés. |
| Catégories en colonne JSON sur `account_feed` | Aucun index pour filtrer ou compter par catégorie, et un `json_each` à chaque requête. |
| Écran « Modifier » en Live Component | La recherche d'une adresse, sa limite de requêtes et le choix entre plusieurs flux seraient à refaire dans un composant. |

## Modèle de données

### Lexicon `io.rssbase.feed.subscription`

`lexicons/io/rssbase/feed/subscription.json` gagne deux champs optionnels, sans changement cassant :

| Champ | Type | Contrainte |
|---|---|---|
| `customTitle` | string | `maxGraphemes` 512, `maxLength` 5120, une ligne. Le titre que le compte a choisi. Ordre d'affichage : `customTitle`, `title`, puis `feedUrl`. |
| `tags` | array de string | `maxLength` 10 éléments. Chaque élément : `maxGraphemes` 64, `maxLength` 640, une ligne, sans blanc au début ni à la fin. Deux éléments égaux après pliage de casse sont la même catégorie. |

`lexicons/README.md` documente ces deux champs et la règle suivante : un client qui réécrit un record garde les champs qu'il ne connaît pas.

### Modification de `Subscription`

`app/src/Subscription/Subscription.php` gagne :

| Champ | Type | Contrainte |
|---|---|---|
| `customTitle` | `?string` | passé par `FeedTitle::of` |
| `categories` | `Categories` (nouvel objet valeur) | 10 au plus, dédoublonnées par pliage de casse, triées par leur forme pliée |
| `extra` | `array<string, mixed>` | les champs du record que RssBase ne connaît pas, réécrits tels quels |

`displayTitle()` devient `customTitle ?? title ?? feed`. `merged()` garde `customTitle`, les catégories et `extra` de la copie qu'il garde déjà pour le titre.

### Nouvelle structure `account_feed_category`

`app/src/Entity/AccountFeedCategory.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `account_feed_category_id` | identifiant, auto | non | |
| `account_id` | ManyToOne `Account` | non | `onDelete: CASCADE`, comme `account_feed` |
| `feed_id` | ManyToOne `Feed` | non | |
| `name` | string(640) | non | la graphie écrite dans le record |
| `folded` | string(640) | non | la forme pliée, clé d'égalité |

Unicité `(account_id, feed_id, folded)`. Index `(account_id, folded, feed_id)` pour les listes et les compteurs. Les lignes d'un flux qui quitte l'index sont supprimées explicitement par `follow`, `forgetLibrary` et `removeAbsentSince` : SQLite n'applique pas les clés étrangères (`FeedRepository.php:222`).

### Nouvelle structure `moved_feed`

`app/src/Entity/MovedFeed.php` : le mémo des anciennes adresses, du côté de l'état de lecture.

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `moved_feed_id` | identifiant, auto | non | |
| `account_id` | ManyToOne `Account` | non | `onDelete: CASCADE` |
| `from_feed_id` | ManyToOne `Feed` | non | l'ancien flux |
| `to_feed_id` | ManyToOne `Feed` | non | le flux qui le continue |
| `moved_at` | datetime_immutable | non | |
| `orphaned_at` | datetime_immutable | oui | posé par la purge quand le compte ne suit plus `to_feed_id`, remis à null s'il le suit de nouveau |

Unicité `(account_id, from_feed_id)`. Index `(account_id, to_feed_id)`. Un nouveau déménagement de B vers C fait passer à C les mémos qui menaient à B, puis ajoute B vers C : une chaîne A, B, C donne deux lignes vers C.

### Modification de `private_subscription`

`app/src/Entity/PrivateSubscription.php` gagne `custom_title` (string 512, nullable) et `tags` (json, nullable). `LocalSubscriptions` les lit et les écrit. Le déplacement vers le space à la connexion les emporte.

### Nouvelle structure `opml_import_folder`

`app/src/Entity/OpmlImportFolder.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `opml_import_folder_id` | identifiant, auto | non | |
| `opml_import_id` | ManyToOne `OpmlImport` | non | supprimée explicitement avec l'import qu'un nouveau dépôt remplace |
| `folder` | string(512) | non | le nom du dossier le plus proche, tel que le fichier l'écrit |
| `feed_key` | string(52) | non | la clé de l'adresse du fichier, remplacée par celle du flux que l'import ouvre |

Index `(opml_import_id, folder)`. Toutes les lignes sont écrites au dépôt, y compris celles des flux déjà suivis, et un flux peut avoir plusieurs dossiers. Elles sont supprimées une fois la proposition écrite ou refusée, et gardées tant que des flux n'ont pas reçu leurs catégories. Un dossier de plus de 64 caractères n'est pas proposé.

Toutes les migrations sont générées par `bin/console doctrine:migrations:diff` sur la base de l'application, pas sur celle des workers.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Subscription/Categories.php` | Objet valeur des catégories d'un abonnement : normalisation, pliage, dédoublonnage, limite de 10, ajout, renommage, retrait. |
| `app/src/Subscription/SubscriptionEdit.php` | Applique une modification : mise à jour en place, ou écriture puis suppression quand la clé ou le lieu change. Met ensuite l'index et le mémo à jour. |
| `app/src/Subscription/Edit.php` | Ce que l'écran demande : titre choisi, catégories, visibilité, flux de la nouvelle adresse. |
| `app/src/Subscription/CategoryChange.php` | Renomme ou supprime une catégorie dans tous les abonnements du compte, par lieu et par lots de 200, et rend ce qui n'a pas pu être écrit. |
| `app/src/Controller/EditSubscriptionController.php` | `GET`/`POST /feeds/{key}/edit`, `POST /feeds/{key}/edit/choose`. Confirmation avant de rendre public, erreurs de « S'abonner ». |
| `app/src/Controller/CategoriesController.php` | `GET /categories/{name}`. |
| `app/src/Controller/CategoryEditController.php` | `GET /categories/{name}/edit`, `POST /categories/{name}/rename`, `POST /categories/{name}/delete`. |
| `app/src/Controller/EditForm.php`, `EditAddress.php`, `EditsAsTheUser.php`, `UnsubscribeController.php` | L'écran « Modifier » découpé pour les limites de Mago : rendu et choix, recherche de la nouvelle adresse, droits d'écriture, `POST /feeds/{key}/unsubscribe`. |
| `app/src/Subscription/AddressChange.php`, `Exception/OldAddressKept.php` | Le changement d'adresse : écriture, relecture après une réponse perdue, mémo, suppression de l'ancien record, et l'ancien record qui reste. |
| `app/src/Subscription/SubscriptionRecord.php`, `CategoryName.php`, `CategorySpellings.php` | Lecture et écriture d'un record, pliage d'un nom, graphie de chaque catégorie du compte (sortis pour les limites de Mago). |
| `app/src/Twig/CategoryFunctions.php`, `ImportFolders.php` | Fonctions Twig `categories_of` et `import_folders_pending`. |
| `app/templates/categories/edit.html.twig`, `app/templates/feeds/_category_chip.html.twig` | L'écran d'une catégorie, une pastille du champ des catégories. |
| `app/src/Controller/ImportFoldersController.php` | `POST /subscriptions/import/folders` : écrit les catégories des dossiers cochés et efface la proposition. |
| `app/src/Twig/Components/CategoryBar.php` | La barre de pastilles d'« Articles » et des catégories, avec les non-lus de chacune. |
| `app/src/Entity/AccountFeedCategory.php` | Index des catégories (voir Modèle de données). |
| `app/src/Entity/MovedFeed.php` | Mémo des anciennes adresses. |
| `app/src/Entity/OpmlImportFolder.php` | Dossiers d'un import en attente de la proposition. |
| `app/src/Repository/AccountFeedCategoryRepository.php` | Écriture par `follow`, catégories du compte, compteurs groupés. |
| `app/src/Repository/MovedFeedRepository.php` | Ajout d'un déménagement, chaîne, purge des mémos orphelins. |
| `app/src/Repository/OpmlImportFolderRepository.php` | Écriture au dépôt, proposition (nombre de flux suivis, public ou non), effacement. |
| `app/src/Migrations/Version<date>.php` (une par étape qui touche le schéma) | Tables `account_feed_category`, `moved_feed`, `opml_import_folder` ; colonnes de `private_subscription`. |
| `app/templates/feeds/edit.html.twig` | L'écran « Modifier ». |
| `app/templates/feeds/edit_choose.html.twig` | Le choix entre plusieurs flux d'une nouvelle adresse. |
| `app/templates/categories/show.html.twig` | La liste d'une catégorie, avec « Renommer » et « Supprimer ». |
| `app/templates/components/CategoryBar.html.twig` | Les pastilles et leurs compteurs. |
| `app/templates/subscriptions/import/folders.html.twig` | La proposition des dossiers. |
| `app/assets/controllers/categories_field_controller.js` | Les pastilles du champ des catégories et leurs suggestions. |
| `app/tests/Unit/Subscription/CategoriesTest.php` | Pliage (« Sport » et « sport », « École » et « école »), blancs, une ligne, limite de 10, 64 graphèmes, renommage qui fusionne. |
| `app/tests/Unit/Subscription/SubscriptionRecordTest.php` | Lecture et réécriture d'un record : `customTitle`, `tags` et champs inconnus gardés, `tags` invalides écartés. |
| `app/tests/Integration/Subscription/SubscriptionEditTest.php` | Mise à jour en place dans chaque lieu, changement d'adresse et de visibilité ensemble, réponse perdue, ordre écriture puis suppression. |
| `app/tests/Integration/Subscription/CategoryChangeTest.php` | Renommage, fusion, suppression dans les trois lieux, échec partiel puis relance. |
| `app/tests/Integration/Repository/MovedFeedTest.php` | Listes, compteurs et page d'un article avec un ancien flux, chaîne A, B, C, purge, effacement épargné, lignes d'étagère effacées avec un flux oublié. |
| `app/tests/Integration/Repository/AccountFeedCategoryTest.php` | Réécriture par `follow`, compteurs par catégorie, flux à deux catégories. |
| `app/tests/Functional/EditSubscriptionTest.php` | Écran « Modifier » : titre, titre vidé, catégories, adresse, adresse déjà suivie, choix entre plusieurs flux, confirmation publique avec catégories, désabonnement, sortie sans enregistrer. |
| `app/tests/Functional/CategoriesTest.php` | Barre et compteurs, liste d'une catégorie, page marquée lue, Précédent et Suivant, « Actualiser », renommer, supprimer, filtre d'« Abonnements ». |
| `app/tests/Functional/ImportFoldersTest.php` | Proposition après l'import, dossiers cochés, flux déjà suivis, flux dans deux dossiers, mention publique, refus. |
| `app/tests/E2E/EditSubscriptionBrowserTest.php` | Pastilles du champ dans un navigateur, enregistrement, barre des catégories sur « Articles ». |
| `app/tests/Functional/EditAddressTest.php`, `EditAddressLibraryTest.php`, `CategoryEditTest.php` | Changement d'adresse, adresse privée refusée sans la bibliothèque, écran d'une catégorie. |
| `app/tests/Integration/Subscription/AddressChangeTest.php`, `StoresReplaceTest.php`, `SignsInAlice.php` | Réponse perdue et ancien record gardé, `replace` des trois stores. |
| `app/tests/Unit/Subscription/SubscriptionsOpmlTest.php` | Export OPML par catégories. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `lexicons/io/rssbase/feed/subscription.json` | Ajouter `customTitle` et `tags`. |
| `lexicons/README.md` | Documenter les deux champs, l'ordre d'affichage du titre, l'égalité des catégories et la conservation des champs inconnus. |
| `app/config/services.yaml` | `app.atproto.scope` : ajouter `action=update` à la permission du space. |
| `app/src/AtProto/Repo/Write.php` | Ajouter `update()` et l'opération `#update`. |
| `app/src/Subscription/Subscription.php` | `customTitle`, `categories`, `extra` ; `fromRecord`, `record`, `merged`, `in`, `displayTitle`. |
| `app/src/Subscription/Store/SubscriptionStore.php`, `RepositorySubscriptions.php`, `SpaceSubscriptions.php`, `LocalSubscriptions.php` | Ajouter `replace(list<Subscription>)`, la mise à jour en place. |
| `app/src/Repository/PrivateSubscriptionRepository.php` | Lire et écrire `custom_title` et `tags`, `UPDATE` pour `replace`. |
| `app/src/Entity/PrivateSubscription.php` | Colonnes `custom_title` et `tags`. |
| `app/src/Subscription/VisibilityChange.php` | Déléguer l'écriture puis la suppression à `SubscriptionEdit`, avec les champs gardés. |
| `app/src/Subscription/RemovedFeed.php` | Porter la valeur entière du record, pour que « Annuler » rende le titre choisi, les catégories et les champs inconnus. |
| `app/src/Repository/AccountFeedRepository.php`, `AccountFeedRows.php` | `follow` compare et réécrit les catégories. Le titre de l'index devient `customTitle ?? title`. Les catégories d'un flux qui sort sont supprimées. `takeUnreadSince` et `readingProgress` acceptent une liste de clés. |
| `app/src/Repository/ReadsArticleLines.php` | Le fragment des flux visibles du compte (index plus mémos). |
| `app/src/Repository/UnreadArticleRepository.php` | `findLines`, `countOf` et `countByFeed` passent par les flux visibles. `findLines` prend un filtre de catégorie. Ajouter le compte par catégorie. |
| `app/src/Repository/ReadArticleRepository.php` | `findLines` et `addOpened` passent par les flux visibles. |
| `app/src/Repository/ShelvedArticleRepository.php` | `findLines` et `add` passent par les flux visibles. |
| `app/src/Repository/ArticleRepository.php` | `findLines` (page d'un flux : le flux et ses anciens flux), `findReadable` et `hasArticles` passent par les flux visibles. |
| `app/src/Repository/FeedRepository.php` | `eraseForgotten` épargne les flux qu'un mémo cite et supprime les lignes de `shelved_article` des flux effacés (défaut actuel). |
| `app/src/Feed/Refresh/ForgottenFeeds.php` | Purger les mémos orphelins depuis un jour. |
| `app/src/Article/ArticleLists.php` | Ajouter la branche d'une liste de catégorie à `lines`, `page`, `shownUpTo` et `neighbors`. |
| `app/src/Twig/Components/ArticleList.php` et `app/templates/components/ArticleList.html.twig` | Prop `category`, route `categories_show`, « Actualiser » sur les flux de la catégorie, barre des catégories. |
| `app/src/Controller/ArticleController.php` | Accepter `from` pour une catégorie du compte. |
| `app/templates/article/show.html.twig` | Lien de retour vers une liste de catégorie. |
| `app/src/Subscription/FollowedFeeds.php` | `refresh` et `awaitedReadings` pour une liste de clés. |
| `app/src/Twig/Components/FeedList.php` et `app/templates/components/FeedList.html.twig` | Catégories de chaque ligne, filtre par catégorie et « Sans catégorie », lien « Modifier », catégories dans la confirmation de « Rendre public ». |
| `app/templates/feeds/show.html.twig` | Lien « Modifier » parmi les actions du titre. La barre des catégories vit dans `ArticleList`. |
| `app/src/Subscription/Import/OpmlFeed.php`, `OpmlFile.php` | Une liste de dossiers par flux : le dossier le plus proche de chaque occurrence. |
| `app/src/Subscription/Import/Imports.php`, `app/src/Repository/OpmlImportRepository.php` | Écrire les dossiers au dépôt, avant d'écarter les flux suivis. Les effacer avec l'import remplacé. |
| `app/src/Controller/ImportController.php` | En état `Done` avec des dossiers en attente, afficher la proposition au lieu de rediriger. |
| `app/templates/subscriptions/import/_done.html.twig` | Lien vers la proposition quand le fichier avait des dossiers. |
| `app/templates/subscriptions/index.html.twig`, `app/src/Controller/SubscriptionsPage.php`, `app/templates/subscriptions/_notices.html.twig` | Lien durable vers la proposition qui attend, message après un désabonnement depuis l'écran « Modifier ». |
| `app/src/Article/ReadableArticle.php`, `app/src/Twig/Components/ArticleReader.php` | Le contenu d'un article d'une ancienne adresse se lit dans le fichier de son propre flux. |
| `app/src/Repository/OpmlImportLineRepository.php`, `app/src/Subscription/Import/Deposit.php` | La clé des dossiers suit le flux ouvert ; un dépôt dont tous les flux sont suivis propose ses dossiers. |
| `app/config/packages/csrf_protection.yaml`, `app/igor-baseline.json`, `AGENTS.md` | Jetons des nouveaux formulaires, écritures des stores vérifiées, règles du domaine. |
| `app/src/Subscription/SubscriptionsOpml.php` | Ranger chaque flux sous chacune de ses catégories. |
| `app/tests/Fake/FakeRepositoryWrites.php`, `FakeSpaceWrites.php` | Accepter `#update` sur une clé existante, refuser sur une clé absente. |
| `app/translations/messages+intl-icu.en.yaml`, `messages+intl-icu.fr.yaml` | Libellés de l'écran « Modifier », des catégories, de la barre, de « Renommer », de « Supprimer », des mentions publiques et de la proposition. |

## Hors scope

- **Statistiques d'un flux et filtre par rubrique** : stories à part (pitch).
- **Comparer avant d'écrire (`swapRecord`, `swapCommit`)** : deux appareils qui modifient le même abonnement ; la dernière écriture gagne, comme aujourd'hui.
- **Lire `category` et `tags` des records de Skyreader** : RssBase ne lit pas la collection de Skyreader (`lexicons/README.md`).
- **Garder les champs inconnus dans `private_subscription`** : la table ne garde que ce que RssBase écrit. Un record du space n'y revient jamais.
- **Republier le lexicon** : `castor lexicon:publish` est une écriture dans le compte de RssBase, lancée par l'utilisateur après le déploiement.

## Impacts transverses

- **Cloisonnement des données** : toutes les nouvelles requêtes filtrent par `account_id`, comme `account_feed`. Le mémo et les catégories de l'index sont propres à un compte. Le titre choisi et les catégories ne touchent pas la table `feed`, partagée par les lecteurs.
- **Déclinaisons / thèmes** : non. Les deux sites ont les mêmes écrans.
- **Traduction / i18n** : les nouveaux libellés sont en anglais et en français, au format ICU, avec les règles de `translations.md` (espaces insécables du français, `{app_name}`). `castor qa:translations` les vérifie.
- **API / exposition externe** : le lexicon public gagne `customTitle` et `tags`. Les records publics les exposent. Aucune route d'API.
- **Droits d'accès** : les routes nouvelles exigent la connexion, `canWrite` pour écrire, et l'accès à la bibliothèque pour un abonnement privé (`LibraryAccess`). La permission du space gagne `update` : une session accordée avant le déploiement lit son space comme `NotGranted` jusqu'à « Approuver de nouveau ».
- **Emails / notifications** : non.
- **Migration de données** : création de trois tables et de deux colonnes nullables, sans reprise. Les records existants n'ont ni `customTitle` ni `tags`. Les dossiers des imports déjà faits ne sont pas gardés, mais un nouveau dépôt du même fichier les propose (question ouverte 2 du pitch).
- **Comportement par défaut** : sans catégorie ni modification, les listes rendent les mêmes lignes. Seul le passage par les flux visibles change leurs requêtes (EXPLAIN avant et après).

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/Subscription/Categories.php` | unit | Égalité par pliage (casse, accents en majuscule, NFC), blancs retirés, refus d'un saut de ligne, 64 graphèmes, 10 au plus, renommage vers un nom existant qui fusionne, retrait. |
| `app/src/Subscription/Subscription.php` | unit | `fromRecord` puis `record` rend les champs inconnus, `customTitle`, `tags` ; `tags` mal formés ignorés sans perdre le record ; `displayTitle` dans l'ordre `customTitle`, `title`, adresse ; `merged`. |
| `app/src/AtProto/Repo/Write.php` | unit | `#update` pour le dépôt et le space. |
| `app/src/AtProto/OAuth/Scope.php` | unit | Une session sans `update` sur le space ne couvre plus la permission demandée. |
| `app/src/Subscription/SubscriptionEdit.php` | integration | Mise à jour en place dans le dépôt, le space et RssBase ; nouvelle adresse publique et privée ; adresse et visibilité ensemble ; écriture avant suppression ; échec d'écriture qui ne supprime rien ; réponse perdue relue par `has()`. |
| `app/src/Subscription/CategoryChange.php` | integration | Renommage et suppression sur les trois lieux ; plus de 200 abonnements ; panne du space après le dépôt, message, relance qui finit. |
| Requêtes des flux visibles | integration | Ancien flux : non-lus, Historique, étagères, page du flux, page d'un article ; aucun non-lu au nouveau flux pour les articles déjà parus ; l'ancien flux n'est plus lu ; chaîne A, B, C ; mémo inerte sans abonnement, purgé après un jour, retrouvé par « Annuler ». |
| `app/src/Repository/FeedRepository.php::eraseForgotten` | integration | Ancien flux privé cité par un mémo épargné ; lignes de `shelved_article` effacées avec un flux oublié. |
| `app/src/Repository/AccountFeedCategoryRepository.php` | integration | Réécriture par `follow` quand seules les catégories changent ; compteurs par catégorie ; flux à deux catégories. |
| `EditSubscriptionController` | functional | Parcours de l'écran et critères d'acceptation du pitch : titre visible dans les listes et lu dans le record, titre vidé, adresse déjà suivie, choix entre plusieurs flux, confirmation publique qui montre adresse et catégories, mention publique ou privée du champ, sortie sans enregistrer, désabonnement et « Annuler » qui rend catégories et titre. |
| `CategoriesController`, `CategoryBar`, `ArticleList` | functional | Barre triée avec compteurs, liste d'une catégorie, page marquée lue, article lu dans une catégorie et plus non lu dans l'autre, Précédent et Suivant dans la catégorie, « Actualiser », renommer, supprimer, filtre et « Sans catégorie » dans « Abonnements ». |
| `ImportFoldersController`, `OpmlFile` | functional, unit | Dossiers gardés au dépôt, flux déjà suivis inclus, flux dans deux dossiers, mention publique, cases cochées par défaut, refus qui n'écrit rien, proposition remplacée par un nouveau dépôt. |
| `SubscriptionsOpml` | unit | Un flux sous chacune de ses catégories, les flux sans catégorie au premier niveau. |
| `app/tests/E2E/EditSubscriptionBrowserTest.php` | E2E | Pastilles du champ (ajout, suggestion, retrait au clavier), enregistrement, barre sur « Articles ». |

**Hors scope tests** :

- Pas de test réel de `#update` dans un space : le faux PDS le simule. L'essai sur un compte Eurosky est un critère de sortie manuel.
- Pas de test du rendu de la barre sur toutes les tailles d'écran : vérifié à la main sur mobile, avec les captures de la livraison.
- Pas de test de l'ordre d'affichage des titres pour les records écrits par d'autres clients au-delà de `displayTitle` : la règle est la même partout.

## Ordre d'exécution

1. [x] **Lexicon, modèle d'un abonnement et champs gardés**
   - Objectif : `customTitle`, `tags` et les champs inconnus vivent dans `Subscription`. Toute réécriture existante (visibilité, « Annuler », déplacement vers le space) les garde.
   - Fichiers : `subscription.json`, `lexicons/README.md`, `Categories.php`, `Subscription.php`, `RemovedFeed.php`, `SpaceAccessOnLoginListener.php`, `CategoriesTest.php`, `SubscriptionRecordTest.php`.
   - Vérification : `castor qa:phpunit`. Un changement de visibilité d'un record qui porte `tags` les garde.
   - Commitable seule : oui.

2. [x] **Mise à jour en place et permission `update`**
   - Objectif : `Write::update`, `replace` dans les trois stores, colonnes de `private_subscription`, `action=update` dans la permission, faux PDS qui accepte `#update`.
   - Fichiers : `Write.php`, les stores, `PrivateSubscription.php`, `PrivateSubscriptionRepository.php`, `services.yaml`, `FakeRepositoryWrites.php`, `FakeSpaceWrites.php`, migration.
   - Vérification : tests des stores et de `Scope`. Une session accordée sans `update` voit « Approuver de nouveau » (`ReauthorizeTest`).
   - Commitable seule : oui.

3. [x] **Index des catégories**
   - Objectif : `account_feed_category` réécrite par `follow` ; titre de l'index `customTitle ?? title`.
   - Fichiers : `AccountFeedCategory.php`, `AccountFeedCategoryRepository.php`, `AccountFeedRepository.php`, `AccountFeedRows.php`, migration, `AccountFeedCategoryTest.php`.
   - Vérification : tests d'intégration. EXPLAIN de l'écriture et de la lecture des catégories.
   - Commitable seule : oui.

4. [x] **Écran « Modifier » sans changement d'adresse**
   - Objectif : titre, catégories, visibilité et désabonnement depuis la page du flux et « Abonnements » ; confirmation publique avec catégories, aussi dans `FeedList`.
   - Fichiers : `Edit.php`, `SubscriptionEdit.php`, `VisibilityChange.php`, `EditSubscriptionController.php`, `edit.html.twig`, `categories_field_controller.js`, `FeedList.*`, `feeds/show.html.twig`, traductions, `SubscriptionEditTest.php`, `EditSubscriptionTest.php`.
   - Vérification : tests fonctionnels des critères du pitch, sauf l'adresse. `castor start`, captures de l'écran en français et en anglais, sur écran large et mobile.
   - Commitable seule : oui.

5. [x] **Changement d'adresse et mémo des anciennes adresses**
   - Objectif : nouvelle adresse par la recherche et le choix de « S'abonner » ; mémo ; flux visibles dans les listes, les compteurs et la page d'un article ; aucun non-lu au nouveau flux ; effacement et purge.
   - Fichiers : `MovedFeed.php`, `MovedFeedRepository.php`, migration, `ReadsArticleLines.php`, les repositories des listes, `FeedRepository.php`, `ForgottenFeeds.php`, `SubscriptionEdit.php`, `EditSubscriptionController.php`, `edit_choose.html.twig`, `MovedFeedTest.php`.
   - Vérification : tests d'intégration et fonctionnels. EXPLAIN avant et après de chaque requête de liste changée, sur une base de test remplie (200 flux, 50 000 articles, 5 000 non-lus, 20 mémos), avec les plans gardés dans l'entrée de changelog.
   - Commitable seule : oui.

6. [x] **Listes par catégorie et barre**
   - Objectif : `/categories/{name}`, `ArticleList` et `ArticleLists` par catégorie, `from` dans la page d'un article, « Actualiser » sur une liste de clés, `CategoryBar` et ses compteurs, filtre d'« Abonnements ».
   - Fichiers : `CategoriesController.php`, `categories/show.html.twig`, `CategoryBar.*`, `ArticleList.*`, `ArticleLists.php`, `ArticleController.php`, `article/show.html.twig`, `FollowedFeeds.php`, `AccountFeedRepository.php`, `UnreadArticleRepository.php`, `FeedList.*`, `feeds/index.html.twig`, traductions, `CategoriesTest.php`.
   - Vérification : tests fonctionnels. EXPLAIN de la liste d'une catégorie et des compteurs groupés.
   - Commitable seule : oui.

7. [x] **Renommer et supprimer une catégorie**
   - Objectif : `CategoryChange` sur les trois lieux, par lots de 200, avec un message d'échec partiel et une relance.
   - Fichiers : `CategoryChange.php`, `CategoriesController.php`, `categories/show.html.twig`, traductions, `CategoryChangeTest.php`.
   - Vérification : tests d'intégration et fonctionnels.
   - Commitable seule : oui.

8. [x] **Dossiers de l'import proposés en catégories**
   - Objectif : dossiers gardés au dépôt, proposition sur `/subscriptions/import`, écriture des catégories cochées, lien depuis « Import terminé ».
   - Fichiers : `OpmlFeed.php`, `OpmlFile.php`, `OpmlImportFolder.php`, `OpmlImportFolderRepository.php`, migration, `Imports.php`, `OpmlImportRepository.php`, `ImportController.php`, `ImportFoldersController.php`, `folders.html.twig`, `_done.html.twig`, traductions, `ImportFoldersTest.php`, `OpmlFileTest.php`.
   - Vérification : tests fonctionnels avec `Fixtures/opml/freshrss.opml`.
   - Commitable seule : oui.

9. [x] **Export OPML par dossiers**
   - Objectif : les abonnements privés gardés chez RssBase s'exportent rangés par catégorie.
   - Fichiers : `SubscriptionsOpml.php` et son test.
   - Vérification : test unitaire.
   - Commitable seule : oui.

10. [x] **Navigateur et QA finale**
    - Objectif : test E2E de l'écran et de la barre, QA complète, couverture des lignes changées.
    - Fichiers : `EditSubscriptionBrowserTest.php`.
    - Vérification : `nix develop -c castor qa`, `nix develop -c castor qa:coverage --since=main`.
    - Commitable seule : oui.

## Critères de sortie

- [x] `nix develop -c castor qa` est vert : Mago, symfony-lsp, `lint:*`, Igor, traductions, suites `default` et `e2e`.
- [x] `castor qa:coverage --since=main` ne liste aucune ligne changée de `src/` sans test, sauf celles justifiées dans l'entrée de changelog.
- [x] Chaque requête ajoutée ou changée a son EXPLAIN avant et après sur des données représentatives, résumé dans l'entrée de changelog de l'implémentation. Aucune ne parcourt `unread_article` ou `read_article` sans index.
- [x] Un record qui porte des champs inconnus les garde après une modification, un changement de visibilité et « Annuler ».
- [x] Les requêtes qui choisissent les flux à lire (`takeDue`, `takeUnreadSince`, `readingProgress`, `findFailingFor`) n'incluent pas les anciens flux d'un mémo.
- [x] `lexicons/io/rssbase/feed/subscription.json` est un JSON valide et `lexicons/README.md` documente les deux champs.
- [ ] Essai manuel sur un compte Eurosky, après le déploiement : « Approuver de nouveau », puis modification du titre et des catégories d'un abonnement privé, relue dans le space.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Après le déploiement, chaque session qui a un space perd l'accès à la bibliothèque jusqu'à « Approuver de nouveau » | élevée | Le bandeau existe et l'index garde les flux privés (`AccountFeedRepository::follow` ne retire que les lieux lus). Le dire dans la note de livraison. |
| Un fournisseur refuse `#update` dans le space, ou n'applique pas un lot d'un bloc | faible | Une mise à jour en place ne supprime rien : en cas de refus, le message de PDS injoignable s'affiche et l'abonnement reste tel quel. Essai sur Eurosky avant d'annoncer la story. |
| Les requêtes de liste ralentissent avec les flux visibles | moyenne | Le fragment est une union d'`account_feed` et de `moved_feed` filtrée par compte, avec l'index `(account_id, to_feed_id)`. EXPLAIN avant et après à l'étape 5. Si un plan se dégrade, le mémo est dénormalisé dans une colonne de `account_feed`. |
| Un renommage s'arrête entre deux lieux ou deux lots | moyenne | `CategoryChange` rend ce qui reste. Le message propose de relancer, et une relance ignore les records déjà écrits. |
| Deux appareils modifient le même abonnement | faible | La dernière écriture gagne. Chaque action relit les lieux juste avant d'écrire, comme `FeedList::change`. |
| Les limites de Mago (taille des classes, dépendances) découpent les services, comme pour la story 009 | élevée | Découper dès la conception : `SubscriptionEdit`, `CategoryChange`, des repositories séparés pour les catégories et le mémo. |
| Un ancien flux privé reste stocké tant qu'un mémo le cite | faible | Il n'est plus lu. La purge des mémos orphelins le libère pour l'effacement. |

## Questions ouvertes

- **Plus de 10 catégories après une proposition d'import** : un flux qui a déjà des catégories reçoit des dossiers qui dépassent 10. Options : (a) garder les catégories existantes, ajouter les dossiers jusqu'à 10 et compter les autres dans le message, (b) refuser la proposition pour ce flux. Recommandé : (a), le reste de la proposition s'applique. → tranché : (a), sans compter dans le message les catégories laissées de côté.
- **Nom d'une catégorie dans l'adresse** : `/categories/{name}`. Options : (a) la graphie affichée, encodée, (b) la forme pliée. Recommandé : (a), l'adresse reste lisible, et la route retrouve la catégorie par sa forme pliée. → tranché : (a).
- **Graphie affichée quand des records divergent** : deux records écrits par d'autres clients portent « sport » et « Sport ». Options : (a) celle de l'abonnement le plus ancien, (b) la plus fréquente. Recommandé : (a), elle est stable et explicable. → tranché : (a) pour l'écran « Modifier » et le filtre d'« Abonnements » ; la barre et la liste d'une catégorie, qui lisent l'index, prennent la première graphie dans l'ordre des octets.
- **Ordre des `tags` dans le record** : options : (a) triés par forme pliée, (b) dans l'ordre de saisie. Recommandé : (a), une réécriture sans changement ne produit pas de différence. → tranché : (a).
