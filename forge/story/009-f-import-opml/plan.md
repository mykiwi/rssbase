# Plan technique — Importer ses abonnements d'un fichier OPML en choisissant ce qui reste privé

> **But** : figer le comment technique de l'import OPML : la table temporaire qui porte la revue et la file, l'ouverture des flux par le worker, l'écriture dans le compte par la page d'import, et l'ordre d'exécution.
> **Registre** : technique
> **Story** : `forge/story/009-f-import-opml/`
> **Amont** : `pitch.md`

## Approche retenue

Le fichier est lu au dépôt et ses flux vont dans une table temporaire : un import par compte, avec ses lignes. Un fichier de plus de 10 000 nouveaux flux est refusé, car sa revue ne reviendrait pas entière (`max_input_vars`). La revue, l'aller-retour de l'accord OAuth et l'import lisent la même table, et la validation ne démarre que la revue affichée (identifiant de l'import envoyé par le formulaire), avec un choix pour chacune de ses lignes. À la validation, les lignes ignorées sont supprimées et les 10 premières lignes partent en message sur une nouvelle file `imports`, que l'unique worker consomme après `feeds` : un import ne passe qu'une fois les lectures des lecteurs faites (règle 18 du pitch). Chaque ligne traitée envoie la suivante de son import : les imports de plusieurs comptes avancent à tour de rôle. Le handler ouvre l'adresse comme le formulaire d'abonnement, crée le flux et lui applique sa première lecture avec le document reçu, puis note dans la ligne l'adresse trouvée, le titre et le site, ou l'échec. Une erreur inattendue marque la ligne en échec avant d'être relancée, pour que l'import se termine. Le flux a donc ses articles avant d'entrer dans l'index du compte : ils comptent comme antérieurs à l'abonnement (règle 24). Un flux en échec, sans lecture réussie, entre dans l'index avec la marque `skips_backlog`, qui écarte les arrivées de sa première lecture réussie pour ce compte.

Le worker n'a pas de session, donc pas de jetons (`SessionPds`) : il n'écrit rien dans le compte. L'écriture revient à la page d'import, seule à écrire. Après chaque ligne, le worker prévient la page par Mercure ; la page appelle alors l'action `writeEnough` de son Live Component, qui écrit dès que 50 lignes sont prêtes ou qu'aucune ne reste à ouvrir, et la page appelle `write` toutes les 30 secondes (chaque seconde tant qu'assez de lignes attendent), qui écrit tout ce qui est prêt. Chaque écriture relit les abonnements du compte et son index, écarte les flux déjà suivis (bibliothèque comprise), écrit au plus 200 lignes avec les jetons de la session, groupées par emplacement (dépôt, bibliothèque ou RssBase), crée leurs lignes d'index sans non-lus, puis compte. Après une écriture dont la réponse se perd, l'emplacement est relu et les lignes qu'il contient comptent comme écrites. L'action `write` renvoie aussi les lignes perdues, seulement quand la file `imports` est vide et que rien n'est parti depuis une minute. Page fermée, l'ouverture continue et l'écriture attend le retour de l'utilisateur, sans limite de durée. À la fin, les lignes sont supprimées. L'import garde ses compteurs et les clés des flux en échec, et le bilan lit leur état dans l'index.

### Mécanismes mobilisés

- **Entités Doctrine et migrations générées** : la table temporaire, dans la base principale, à côté de `private_subscription`, et la colonne `account_feed.skips_backlog`.
- **Messenger, transport `imports` en dernier dans `messenger:consume`** : un message par ligne, 10 en vol par import, routé sur une file que le worker ne prend que lorsque `async`, `feeds_now`, `scheduler_default` et `feeds` sont vides. Le message porte l'identifiant de la ligne et le DID, jamais l'adresse. `DisableMonitoringStamp` le garde hors de l'historique du tableau de bord ; `DispatchAfterCurrentBusStamp` envoie la ligne suivante après le message courant, ce qui évite qu'un bus synchrone (les tests) traite toute la chaîne en récursion.
- **`MessageCountAwareInterface` du transport `imports`** : une ligne n'est renvoyée comme perdue que lorsque la file ne contient plus de message.
- **`FeedLocator::locate()`** : il ouvre l'adresse comme le formulaire, suit le flux qu'une page de site annonce seul, et traite plusieurs candidats comme un échec. Il rend aussi le document reçu (`OpenedFeed`), pour que la première lecture ne recontacte pas le site.
- **Application d'une lecture partagée avec `RefreshFeedHandler`** (`ReadingResult`) : `Feed::succeeded()` ou `Feed::failed()`, puis `ArticleRecorder::record()`.
- **Live Component, `#[LiveAction]` et `data-poll`** : la page d'import affiche l'avancement et le bilan. Les actions `write` et `writeEnough` écrivent et rendent en une requête, pour qu'un rendu ne modifie jamais rien.
- **Contrôleur Stimulus `account-listener`, avec une action** : il écoute déjà le sujet Mercure du compte. Une valeur optionnelle lui fait appeler une action du composant au lieu de `render()`.
- **`saveTargetPath()` et `AuthorizationFlow::start()`** : l'accord demandé depuis la revue passe par le flux de `SubscriptionsController::reauthorize()`, avec la revue comme retour.
- **Stores existants** (`Stores`, `SubscriptionStore::add()` par listes, `LibraryAccess::privatePlaceOf()`) : l'import écrit où le formulaire écrirait, repli sur RssBase compris.
- **Jetons CSRF sans état** `import` et `import_start`, comme les autres formulaires.
- **Battement du Scheduler** : `ForgottenFeeds`, qu'il appelle, purge aussi les revues non validées depuis 24 h.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Copier les jetons pour que le worker écrive | Le jeton de rafraîchissement est à usage unique : le worker et la session se le prendraient, et l'un des deux perdrait l'accès. Les jetons seraient aussi au repos en base. |
| Tout ouvrir et écrire dans les requêtes de la page | Un thread de FrankenPHP occupé jusqu'à 15 s par lot, et rien n'avance page fermée. |
| Écrire tous les enregistrements à la validation, puis lire | Contredit la règle 17 du pitch et `feedUrl` « after its permanent redirections » du lexicon, et crée un doublon quand une adresse redirige vers un flux suivi. |
| Revue en session jusqu'à la validation | 1 000 lignes pèsent ~200 Kio, relus et réécrits à chaque requête de la session, Live Components compris. |
| Résoudre l'adresse puis relire par `FeedReader` | Deux requêtes par site au lieu d'une. |
| Toutes les lignes en file à la validation | Un gros import passait devant les imports de tous les autres comptes (review [ROBUSTESSE]) : 10 lignes en vol par import à la place. |
| Écrire à chaque annonce du worker | Chaque écriture relit tous les abonnements du compte : des centaines de lectures du PDS pour un gros import. |
| Lire avant d'indexer, sans marque dans l'index | Suffit pour un flux qui a répondu, pas pour un flux en échec, dont la première lecture réussie rendait tout non lu (review [BUG]) : marque `skips_backlog` en plus. |
| Relever `max_input_vars` à la taille du pire fichier | Une revue de dizaines de milliers de lignes reste inutilisable dans un navigateur : plafond de 10 000 nouveaux flux au dépôt. |

## Modèle de données

### Nouvelle structure `OpmlImport`

`app/src/Entity/OpmlImport.php`, table `opml_import` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `opml_import_id` | entier, auto | non | |
| `account_id` | ManyToOne (`Account`) | non | unique : un import par compte. Supprimé explicitement avec ses lignes, SQLite n'appliquant pas les clés étrangères ici |
| `state` | enum `ImportState` : `review` / `running` / `done` | non | |
| `created_at` | datetime immuable | non | dépôt, puis validation ; index `(state, created_at)` pour la purge des revues |
| `finished_at` | datetime immuable | oui | posé quand la dernière ligne est écrite |
| `invalid_lines` | entier | non | lignes du fichier sans adresse valide, écartées au dépôt |
| `followed_public` | entier | non | compteurs du bilan, écrits par lot |
| `followed_private` | entier | non | |
| `kept_locally` | entier | non | flux privés gardés par RssBase (fournisseur sans spaces) |
| `already_followed` | entier | non | flux révélés déjà suivis à l'écriture |
| `failing_keys` | JSON, liste de clés de flux | non | clés des flux en échec, sans adresse : le bilan lit leur titre et leur raison dans l'index |

### Nouvelle structure `OpmlImportLine`

`app/src/Entity/OpmlImportLine.php`, table `opml_import_line` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `opml_import_line_id` | entier, auto | non | |
| `opml_import_id` | ManyToOne (`OpmlImport`) | non | index `(opml_import_id, state, position)` : revue, lot à écrire, lignes suivantes, compteurs |
| `position` | entier | non | ordre du fichier, et `createdAt` = validation moins `position` millisecondes |
| `folder` | chaîne | oui | dossier le plus proche dans le fichier, null hors dossier |
| `title` | chaîne | oui | titre du fichier |
| `address` | chaîne (2048) | non | adresse du fichier, valide (`FeedAddress::tryFrom()`) |
| `choice` | enum `public` / `private` / `ignore` | non | `public` au dépôt ; plus de `ignore` après la validation |
| `state` | enum `review` / `pending` / `opened` / `failed` | non | `failed` = suivi quand même (règle 20 du pitch) |
| `requested_at` | datetime immuable | oui | envoi du message ; null tant que la ligne attend son tour parmi les 10 en vol |
| `feed_key` | chaîne | oui | clé du flux trouvé, ou de l'adresse du fichier en échec ; index simple (le diff de Doctrine pour SQLite n'écrit pas de `WHERE`), pour `eraseForgotten()` |
| `feed_address` | chaîne (2048) | oui | adresse après les redirections permanentes |
| `feed_title` | chaîne | oui | titre du flux, à défaut celui du fichier |
| `site_url` | chaîne (2048) | oui | |
| `failure` | enum `FeedFailure` | oui | raison de l'échec à l'ouverture |

Une ligne écrite est supprimée aussitôt. Une ligne présente au-delà de la revue attend donc toujours son écriture. Ces deux tables sont un stockage temporaire au sens du principe 1. Une revue abandonnée part après 24 h, et un import validé jamais écrit reste indéfiniment, par choix du challenge (§Risques).

### Modification de `AccountFeed`

`app/src/Entity/AccountFeed.php`, table `account_feed` (migration `Version20261204115705`) :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `skips_backlog` | booléen | non | défaut `false` ; posé par un import sur un flux sans lecture réussie, levé par la lecture qui enregistre ses articles ; `addArrivals()` écarte les lignes qui le portent |

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Entity/OpmlImport.php` | L'import d'un compte : état, compteurs, clés des flux en échec. |
| `app/src/Entity/OpmlImportLine.php` | Une ligne du fichier, de la revue à l'écriture. |
| `app/src/Repository/OpmlImportRepository.php` | État de l'import du compte, revue (remplacement), démarrage des 10 premières lignes, purge des revues. |
| `app/src/Repository/OpmlReviewRepository.php` | Lignes de la revue : ajout, lecture, choix, couverture, présence d'un flux privé. |
| `app/src/Repository/OpmlImportLineRepository.php` | Lignes de l'import en cours : ligne à ouvrir, résultat, lot prêt, ligne suivante, lignes perdues, suppression. |
| `app/src/Repository/OpmlImportSummaryRepository.php` | Compteurs, fin de l'import, bilan et flux en échec. |
| `app/src/Repository/AccountFeedRows.php` | Écriture des lignes d'index (sortie d'`AccountFeedRepository`), clés de l'index, index des abonnements importés. |
| `app/src/Subscription/Import/OpmlFile.php`, `OpmlFeed.php` | Lecture d'un OPML avec DOM : flux, dossier le plus proche, lignes invalides, doublons. |
| `app/src/Subscription/Import/ImportChoice.php`, `ImportLineState.php`, `ImportState.php`, `Deposit.php`, `WriteOutcome.php` | Enums du choix, de l'état d'une ligne, de l'état d'un import, de l'issue d'un dépôt et d'une écriture. |
| `app/src/Subscription/Import/Imports.php` | Dépôt (flux suivis masqués, plafond), revue, choix, démarrage. |
| `app/src/Subscription/Import/FollowedKeys.php` | Flux suivis du compte : abonnements lus et index, bibliothèque comprise. |
| `app/src/Subscription/Import/ImportReview.php`, `ReviewFolder.php`, `ReviewLine.php` | La revue par dossier, telle que la page l'affiche. |
| `app/src/Subscription/Import/ImportApproval.php`, `UploadedOpml.php` | Accord demandé depuis la revue (session) ; contenu du fichier envoyé. |
| `app/src/Subscription/Import/OpenImportLine.php`, `OpenImportLineHandler.php`, `PendingLine.php` | Message et handler du worker : ouverture, première lecture, ligne suivante. |
| `app/src/Subscription/Import/FirstReading.php` | Flux créé, marqué privé si besoin, première lecture appliquée. |
| `app/src/Subscription/Import/ImportQueue.php` | Envoi des lignes : 10 premières, suivante, lignes perdues quand la file est vide. |
| `app/src/Subscription/Import/ImportWriter.php`, `ImportedSubscriptions.php`, `ReadyLine.php` | Écriture d'un lot dans les emplacements, réponse perdue, index sans non-lus, compteurs. |
| `app/src/Subscription/Import/ImportSummary.php`, `ImportCounts.php` | Avancement et bilan. |
| `app/src/Feed/OpenedFeed.php` | Le flux ouvert et le document reçu. |
| `app/src/Feed/Refresh/ReadingResult.php` | Application d'une lecture ou d'un échec, partagée avec `RefreshFeedHandler`. |
| `app/src/Controller/ImportController.php` | `POST /subscriptions/import` (dépôt), `GET /subscriptions/import` (revue ou page d'import). |
| `app/src/Controller/StartImportController.php` | `POST /subscriptions/import/start` (validation, accord). |
| `app/src/Controller/ImportReviewPage.php`, `ImportsAsTheUser.php` | Rendu de la revue avec un message ; compte et jeton CSRF de l'utilisateur. |
| `app/src/Twig/Components/ImportProgress.php` | Live Component de la page d'import : avancement, actions `write` et `writeEnough`, bilan, erreurs d'écriture. |
| `app/templates/subscriptions/import/review.html.twig` | Revue groupée par dossier, choix par ligne, réglages groupés, identifiant de l'import. |
| `app/templates/subscriptions/import/progress.html.twig` | Page d'import qui monte le composant. |
| `app/templates/components/ImportProgress.html.twig` | Avancement, bilan, liste des flux qui ne répondent pas. |
| `app/assets/controllers/import_review_controller.js` | « Tout en privé » global et par dossier, « Tout ignorer » par dossier. |
| `app/src/Migrations/Version20261204095507.php` | Les deux tables et leurs index. |
| `app/src/Migrations/Version20261204115705.php` | `account_feed.skips_backlog`. |
| `app/tests/Fixtures/opml/freshrss.opml`, `miniflux.opml` | Exports au format des exporteurs de FreshRSS et de Miniflux. |
| `app/tests/Unit/Subscription/Import/OpmlFileTest.php`, `OpmlFileRefusalTest.php` | Lecture des exports, dossiers, titres, doublons ; adresses invalides, fichiers refusés, entités. |
| `app/tests/Functional/ImportsAFile.php`, `WritesTheImport.php` | Dépôt, validation et écriture comme un navigateur sans JavaScript. |
| `app/tests/Functional/ImportReviewTest.php` | Revue groupée, flux suivis masqués, refus du fichier. |
| `app/tests/Functional/StartImportTest.php` | Validation sans écriture, import en cours, accord demandé puis revue rendue, refus, compte sans écriture. |
| `app/tests/Functional/ImportSafetyTest.php` | Revue remplacée, choix manquants, plafond de 10 000 flux, requête vidée par `post_max_size`. |
| `app/tests/Functional/ImportLibraryTest.php` | Flux de la bibliothèque ni réoffert ni écrit en public. |
| `app/tests/Functional/ImportOpeningTest.php` | Ouverture et première lecture, une requête par site, page de site, marque privée, lecture récente. |
| `app/tests/Functional/ImportTest.php` | Emplacements, bilan, ordre du fichier, non-lus (flux ouvert et flux en échec), repli sans spaces. |
| `app/tests/Functional/ImportWritingTest.php` | Flux suivi entre-temps, PDS injoignable, réponse perdue, lots de 200, accès refusé. |
| `app/tests/Functional/ImportFailureTest.php` | Ligne qui lève une exception, adresse privée absente des journaux et de Sentry. |
| `app/tests/Integration/Subscription/ImportPurgeTest.php` | Purge des revues de 24 h ; `eraseForgotten()` épargne les lignes en attente. |
| `app/tests/Integration/Subscription/ImportQueueTest.php` | 10 lignes en vol, ligne suivante, renvoi seulement file vide. |
| `app/tests/E2E/ImportBrowserTest.php` | Réglages groupés, écriture sur l'annonce Mercure, bilan sans rechargement. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/src/Feed/FeedLocator.php`, `app/src/Feed/LocatedFeeds.php` | `locate()` rend aussi le `FetchedDocument` du flux trouvé. |
| `app/src/Feed/Refresh/RefreshFeedHandler.php` | Appliquer le résultat par `ReadingResult`. |
| `app/src/Feed/Refresh/ForgottenFeeds.php` | Purger aussi les revues non validées depuis 24 h. |
| `app/src/Repository/FeedRepository.php` | `eraseForgotten()` épargne un flux dont la clé figure dans une ligne d'import ; `markPrivate()`. |
| `app/src/Repository/AccountFeedRepository.php` | L'écriture des lignes d'index passe par `AccountFeedRows`, et la marque privée par `FeedRepository::markPrivate()`. |
| `app/src/Repository/ArticleRepository.php`, `app/src/Repository/UnreadArticleRepository.php` | Les arrivées écartent les lignes d'index `skips_backlog`, et la lecture qui enregistre des articles lève la marque. |
| `app/src/Entity/AccountFeed.php` | Colonne `skips_backlog`. |
| `app/src/Controller/SubscriptionsPage.php` | Message d'un fichier refusé, état de l'import du compte. |
| `app/config/packages/messenger.yaml` | Transport `imports` (sans nouvel essai), routage de `OpenImportLine`, `sync://` en test, commentaire d'ordre. |
| `app/config/packages/csrf_protection.yaml` | Jetons sans état `import` et `import_start`. |
| `castor.php`, `infra/packages/docker-image-prod.nix` | `messenger:consume async feeds_now scheduler_default feeds imports`. |
| `infra/frankenphp/Caddyfile` | `php_ini max_input_vars 12000`. |
| `app/templates/subscriptions/index.html.twig` | Formulaire de dépôt sous le formulaire d'abonnement, remplacé par le lien « Import en cours » pendant un import. |
| `app/assets/controllers/account_listener_controller.js` | Valeur optionnelle `action` : appeler cette action du composant au lieu de `render()`. |
| `app/translations/messages+intl-icu.fr.yaml`, `app/translations/messages+intl-icu.en.yaml` | Libellés de dépôt, revue, page d'import, bilan, refus et erreurs. |
| `app/tests/Integration/ResetsTheReading.php` | Vider aussi les tables de l'import. |
| `AGENTS.md` | Ordre du worker, règle de domaine de l'import. |

## Hors scope

- **Historique des échecs par flux** : story à part (pitch, §Hors scope).
- **Déduplication par redirection avant la revue** : la revue masque les flux suivis par la clé de l'adresse du fichier. Une adresse qui redirige vers un flux suivi n'est reconnue qu'à l'ouverture (règle 19 du pitch).
- **Mise à jour de l'enregistrement quand un flux revient sous une autre adresse** : la relecture horaire met à jour `feed.url`, jamais l'enregistrement, pour tous les flux et pas seulement les importés. Le sujet est à traiter à part s'il se présente.
- **Limite de débit propre aux imports** : l'unique worker, à la plus basse priorité et 10 lignes en vol par import, borne déjà le débit. `feed_lookups` reste la limite du formulaire.
- **Écriture depuis les autres pages du lecteur** : seule la page d'import écrit (challenge).

## Impacts transverses

- **Cloisonnement des données** : tout passe par l'import du compte de la session (`account_id`). Le contrôleur et le composant ne prennent aucun identifiant d'import dans la requête. Le message porte le DID qui reçoit l'annonce Mercure.
- **Déclinaisons / thèmes** : non.
- **Traduction / i18n** : libellés FR et EN dans `messages+intl-icu`, contrôlés par `castor qa`.
- **API / exposition externe** : non. Aucun nouvel enregistrement ni changement du lexicon : un abonnement importé est un `io.rssbase.feed.subscription` ordinaire.
- **Droits d'accès** : même garde que `SubscribeController::mayLookUp()` (utilisateur `AtProtoUser`, `canWrite`, jeton CSRF sans état), plus la vérification de l'accès à la bibliothèque à la validation (`LibraryAccess::privatePlaceOf()`).
- **Emails / notifications** : non. Mercure annonce l'avancement sur le sujet privé du compte.
- **Migration de données** : création de deux tables, et colonne `account_feed.skips_backlog` à `false` pour l'existant ; aucune reprise.
- **Comportement par défaut** : un formulaire de plus dans « Abonnements ». Le worker consomme une file de plus, vide tant que personne n'importe.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/Subscription/Import/OpmlFile.php` | unit | Exports FreshRSS et Miniflux lus avec leurs dossiers ; dossier le plus proche ; titre puis texte ; doublon gardé une fois ; adresses invalides comptées ; document type refusé ; fichier non XML, sans `body` ou sans flux. |
| `app/src/Controller/ImportController.php`, `StartImportController.php` | functional | Revue sans les flux suivis ; refus (non OPML, vide, tout suivi, trop gros, plus de 10 000 flux, requête vidée) ; validation sans écriture avant l'ouverture ; accord demandé puis revue rendue ; refus d'accord ; revue remplacée ou choix manquants refusés ; second dépôt ; compte sans écriture (`ImportReviewTest`, `StartImportTest`, `ImportSafetyTest`). |
| `app/src/Subscription/Import/FollowedKeys.php` | functional | Flux de la bibliothèque, session sans accès : ni réoffert, ni écrit en public (`ImportLibraryTest`). |
| `app/src/Subscription/Import/OpenImportLineHandler.php` | functional | Adresse après redirections, titre, articles, une requête par site ; page de site à un flux ; plusieurs candidats ou injoignable en échec ; flux lu récemment ; marque privée ; exception → ligne en échec et import terminé (`ImportOpeningTest`, `ImportFailureTest`). |
| `app/src/Subscription/Import/ImportWriter.php` | functional | Emplacements ; repli sans spaces ; flux suivi entre-temps ; 210 lignes en deux lots ; PDS injoignable ; réponse perdue ; accès refusé ; non-lus inchangés pour un flux ouvert et pour un flux en échec, article suivant non lu ; ordre du fichier ; bilan (`ImportTest`, `ImportWritingTest`). |
| `app/src/Subscription/Import/ImportQueue.php` | integration | 10 lignes en vol, ligne suivante, renvoi seulement file vide (`ImportQueueTest`). |
| `app/src/Repository/FeedRepository.php` (`eraseForgotten`), `OpmlImportRepository.php` | integration | Flux privé d'une ligne en attente épargné, puis effacé ; revue de 24 h purgée, import en cours gardé (`ImportPurgeTest`). |
| Revue et page d'import | E2E | Réglages d'un dossier, écriture appelée par l'annonce Mercure (`writeEnough`), bilan sans rechargement. |
| Journaux | functional | Adresse d'un flux privé en échec, ou dont la lecture lève une exception, absente du journal et de `FakeSentryTransport` (`ImportFailureTest`). |

**Hors scope tests** :

- La règle 18 du pitch (un import ne retarde pas les autres lecteurs) repose sur l'ordre des transports de `messenger:consume`. `AGENTS.md` interdit un test qui ne lirait que cette configuration, et le noyau de test traite les messages en `sync://`. La vérification se fait à la main avec `castor start` : un import de plusieurs centaines de flux et un abonnement par le formulaire d'un second compte.
- `max_input_vars` ne s'applique pas au noyau de test, qui ne parse pas de corps HTTP réel. Il se vérifie à la main avec `castor start` et une revue proche de 10 000 lignes.
- Le dépôt par le navigateur : Chromium ne transmet pas aux requêtes interceptées le contenu d'un fichier ; le test e2e prépare la revue en base, et les tests fonctionnels couvrent le formulaire.
- L'import de bout en bout de l'export FreshRSS : seule sa revue est testée, l'écriture l'est sur l'export Miniflux.
- Les vrais exports viennent du format des exporteurs de FreshRSS et de Miniflux, reproduit en fixtures, et pas d'instances réelles.

## Ordre d'exécution

1. [x] **Lecture d'un fichier OPML**
   - Objectif : `OpmlFile` lit les deux exports, avec dossiers, doublons et lignes invalides, et refuse les entités.
   - Fichiers : `OpmlFile.php`, fixtures, `OpmlFileTest.php`.
   - Vérification : `castor qa:phpunit` sur le test unitaire.
   - Commitable seule : oui.

2. [x] **Tables de l'import**
   - Objectif : entités, enums, repositories et migration générée.
   - Fichiers : `OpmlImport.php`, `OpmlImportLine.php`, `ImportChoice.php`, `ImportLineState.php`, les deux repositories, migration.
   - Vérification : `doctrine:migrations:migrate` puis `doctrine:schema:validate` ; `EXPLAIN QUERY PLAN` des requêtes des repositories sur une revue de 1 000 lignes.
   - Commitable seule : oui.

3. [x] **Dépôt et revue**
   - Objectif : formulaire de dépôt dans « Abonnements », lecture du fichier, flux suivis masqués, page de revue groupée, contrôleur Stimulus, `max_input_vars`, et la validation (choix, accord, passage en cours), avancée ici pour que le commit fonctionne seul.
   - Fichiers : `ImportController.php` (dépôt, revue), `Imports.php`, `review.html.twig`, `import_review_controller.js`, `subscriptions/index.html.twig`, `SubscriptionsPage.php`, `Caddyfile`, traductions, `ImportReviewTest.php` (partie dépôt et revue).
   - Vérification : tests fonctionnels du dépôt et de la revue ; revue de 1 500 lignes validée à la main sous `castor start`.
   - Commitable seule : oui.

4. [x] **Document du flux rendu par le locator, lecture partagée**
   - Objectif : `locate()` rend le document reçu ; `ReadingResult` applique une lecture pour `RefreshFeedHandler` et l'import.
   - Fichiers : `FeedLocator.php`, `LocatedFeeds.php`, `ReadingResult.php`, `RefreshFeedHandler.php`.
   - Vérification : suites existantes de lecture et d'abonnement vertes, sans changement de comportement.
   - Commitable seule : oui.

5. [x] **Validation, accord et ouverture par le worker**
   - Objectif : envoi des lignes au worker à la validation ; handler qui ouvre, crée le flux, applique la lecture, prévient le compte ; transport `imports` et ordre du worker.
   - Fichiers : `ImportController.php` (validation), `Imports.php`, `OpenImportLine.php`, `OpenImportLineHandler.php`, `FeedRepository.php` (marque privée à la création), `messenger.yaml`, `castor.php`, `docker-image-prod.nix`, `ImportReviewTest.php` (partie validation et accord).
   - Vérification : tests fonctionnels de la validation et du handler ; `castor start` consomme `imports` en dernier.
   - Commitable seule : oui.

6. [x] **Écriture par la page d'import et bilan**
   - Objectif : Live Component avec l'action `write`, écriture par lots, index sans non-lus, compteurs, fin de l'import, lien « Import en cours », renvoi des lignes perdues, erreurs d'écriture.
   - Fichiers : `ImportWriter.php`, `ImportProgress.php` et son template, `progress.html.twig`, `account_listener_controller.js`, `AccountFeedRepository.php`, `ImportTest.php`.
   - Vérification : `ImportTest.php` sur les deux exports ; `EXPLAIN QUERY PLAN` de l'indexation et du bilan.
   - Commitable seule : oui.

7. [x] **Purges**
   - Objectif : revues de plus de 24 h purgées par le battement ; `eraseForgotten()` épargne les flux des lignes en attente.
   - Fichiers : `ForgottenFeeds.php`, `FeedRepository.php`, `OpmlImportRepository.php`, `ImportPurgeTest.php`.
   - Vérification : test d'intégration ; `EXPLAIN QUERY PLAN` de `eraseForgotten()` avant et après.
   - Commitable seule : oui.

8. [x] **Parcours navigateur, documentation et QA finale**
   - Objectif : test e2e, `AGENTS.md`, contrôle des traductions, vérifications manuelles de la règle 18 et de `max_input_vars`.
   - Fichiers : `ImportBrowserTest.php`, `AGENTS.md`.
   - Vérification : `CI=1 nix develop -c castor qa` vert ; essai manuel sous `castor start` avec deux comptes.
   - Commitable seule : oui.

## Critères de sortie

- [ ] Les exports de FreshRSS et de Miniflux en fixtures s'importent de bout en bout dans les tests fonctionnels, aux trois emplacements.
- [x] Aucune écriture dans le dépôt, le space ou `private_subscription` avant la validation, ni avant l'accord quand il est nécessaire (tests fonctionnels).
- [x] Chaque site d'un flux importé reçoit une seule requête à l'ouverture (`FakeWeb`).
- [x] Un flux importé n'ajoute aucune ligne à `unread_article` ni à `read_article` pour le compte qui l'importe, et l'article suivant de ce flux crée une ligne de `unread_article`.
- [x] Le message `OpenImportLine` ne contient aucune adresse, et sort de l'historique du tableau de bord des workers.
- [x] `eraseForgotten()` n'efface pas le flux privé d'une ligne en attente.
- [x] `EXPLAIN QUERY PLAN` de chaque requête ajoutée ou modifiée passe par un index, avec un volume représentatif (1 000 lignes d'import, 10 000 abonnements), avant et après pour `eraseForgotten()`.
- [x] Le worker de `castor start` et celui de l'image consomment `async feeds_now scheduler_default feeds imports`.
- [ ] Pendant un import de 500 flux sous `castor start`, un abonnement par le formulaire d'un autre compte affiche ses articles dans le délai habituel (essai manuel consigné).
- [ ] `CI=1 nix develop -c castor qa` vert : Mago, symfony-lsp, `lint:*`, traductions, suites `default` et `e2e`.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Un import validé jamais écrit garde indéfiniment ses lignes, adresses privées comprises, et les flux privés qu'il a ouverts (choix « jamais » du challenge) | moyenne | Les lignes ne portent que ce que le fichier donnait. `eraseForgotten()` efface ces flux dès que les lignes partent. Le dépôt suivant mène à la page d'import, qui écrit. Durée à revoir si la table grossit. |
| Un message perdu (worker arrêté au milieu d'une ligne, envoi qui échoue) laisse une ligne `pending` | moyenne | `requested_at` ; quand la file `imports` est vide et que rien n'est parti depuis une minute, la page renvoie les lignes en attente. |
| Une ligne qui lève une exception à chaque essai bloquerait l'import, donc le compte | faible | Le handler la marque en échec avant de relancer l'exception ; elle est écrite comme un flux qui ne répond pas. |
| Une ligne en cours dans le worker retarde jusqu'à 15 s une lecture que quelqu'un attend | moyenne | Une ligne par message, recherche bornée à 15 s : le retard reste inférieur à une recherche du formulaire. |
| `max_input_vars` tronque en silence une revue trop longue | faible | `php_ini max_input_vars 12000`, plafond de 10 000 nouveaux flux au dépôt, et refus d'une validation dont les choix ne couvrent pas toutes les lignes. |
| Fichier XML piégé (entités, DTD externe) | faible | DOM avec `LIBXML_NONET`, sans `LIBXML_NOENT`, refus d'un document qui déclare une DTD ; 2 Mio au plus (`upload_max_filesize`). |
| Adresse d'un flux privé dans les journaux ou Sentry pendant l'ouverture | moyenne | Message sans adresse ; `RedactSiteAddress` sur le client des flux ; aucun log du handler avec une adresse ; test fonctionnel dédié. |
| Le PDS refuse un lot ou perd sa réponse au milieu de l'import | moyenne | Lots de 200 au plus (`MAX_WRITES`), lignes gardées en cas d'échec, emplacement relu après une réponse perdue, message sur la page et nouvel essai à l'écriture suivante. |
| Accès à la bibliothèque retiré entre la validation et l'écriture | faible | `PrivateUnavailable` et `SpaceRefused` arrêtent l'écriture, lignes gardées, « Approuver de nouveau » sur la page d'import. |

## Questions ouvertes

- **Profondeur des dossiers** : un OPML peut imbriquer des dossiers ; FreshRSS et Miniflux n'en écrivent qu'un niveau. Options : (a) le dossier le plus proche, (b) le chemin complet « A / B ». Recommandé : (a), suffisant pour les deux exports visés. → tranché : (a), à l'implémentation (`OpmlFile`).
- **Forme du choix par ligne** : trois boutons radio ou une liste déroulante par ligne. Recommandé : des boutons radio groupés et étiquetés par le titre du flux, que l'implémentation valide au clavier et au lecteur d'écran sur une revue de 1 000 lignes. → tranché : boutons radio dans un `fieldset` dont la légende est le titre du flux ; le passage au lecteur d'écran sur 1 000 lignes n'est pas vérifié.
