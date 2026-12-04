# Plan technique — Importer ses abonnements d'un fichier OPML en choisissant ce qui reste privé

> **But** : figer le comment technique de l'import OPML : la table temporaire qui porte la revue et la file, l'ouverture des flux par le worker, l'écriture dans le compte par la page d'import, et l'ordre d'exécution.
> **Registre** : technique
> **Story** : `forge/story/009-f-import-opml/`
> **Amont** : `pitch.md`

## Approche retenue

Le fichier est lu au dépôt et ses flux vont dans une table temporaire : un import par compte, avec ses lignes. La revue, l'aller-retour de l'accord OAuth et l'import lisent la même table. À la validation, les lignes ignorées sont supprimées et chaque ligne restante part en message sur une nouvelle file `imports`, que l'unique worker consomme après `feeds` : un import ne passe qu'une fois les lectures des lecteurs faites (règle 18 du pitch). Le handler ouvre l'adresse comme le formulaire d'abonnement, crée le flux et lui applique sa première lecture avec le document reçu, puis note dans la ligne l'adresse trouvée, le titre et le site, ou l'échec. Le flux a donc ses articles avant d'entrer dans l'index du compte : ils comptent comme antérieurs à l'abonnement (règle 24).

Le worker n'a pas de session, donc pas de jetons (`SessionPds`) : il n'écrit rien dans le compte. L'écriture revient à la page d'import, seule à écrire. Après chaque ligne, le worker prévient la page par Mercure. La page appelle alors une action de son Live Component, qui écrit au plus 200 lignes prêtes avec les jetons de la session, groupées par emplacement (dépôt, bibliothèque ou RssBase). L'action crée aussi leurs lignes d'index sans non-lus, puis se relance tant qu'il reste des lignes prêtes. Page fermée, l'ouverture continue et l'écriture attend le retour de l'utilisateur, sans limite de durée. À la fin, les lignes sont supprimées. L'import garde ses compteurs et les clés des flux en échec, et le bilan lit leur état dans l'index.

### Mécanismes mobilisés

- **Entités Doctrine et migration générée** : la table temporaire, dans la base principale, à côté de `private_subscription`. Elle n'est ni une donnée de Messenger, ni un historique des workers.
- **Messenger, transport `imports` en dernier dans `messenger:consume`** : un message par ligne, routé sur une file que le worker ne prend que lorsque `async`, `feeds_now`, `scheduler_default` et `feeds` sont vides. Le message porte l'identifiant de la ligne, jamais l'adresse. `DisableMonitoringStamp` le garde hors de l'historique du tableau de bord, comme les lectures horaires.
- **`FeedLocator::locate()`** : il ouvre l'adresse comme le formulaire, suit le flux qu'une page de site annonce seul, et traite plusieurs candidats comme un échec (question ouverte du pitch, option (a)). Il rend aussi le document reçu, pour que la première lecture ne recontacte pas le site.
- **Application d'une lecture partagée avec `RefreshFeedHandler`** : `Feed::succeeded()` ou `Feed::failed()`, puis `ArticleRecorder::record()`. Le handler d'import et la lecture horaire appliquent un résultat de la même façon.
- **Live Component et `#[LiveAction]`** : la page d'import affiche l'avancement et le bilan. L'action `write` écrit et rend en une requête, pour qu'un rendu ne modifie jamais rien.
- **Contrôleur Stimulus `account-listener`, avec une action** : il écoute déjà le sujet Mercure du compte. Une valeur optionnelle lui fait appeler une action du composant au lieu de `render()`.
- **`saveTargetPath()` et `AuthorizationFlow::start()`** : l'accord demandé depuis la revue passe par le flux de `SubscriptionsController::reauthorize()`, avec la revue comme retour.
- **Stores existants** (`Stores`, `SubscriptionStore::add()` par listes, `LibraryAccess::privatePlaceOf()`) : l'import écrit où le formulaire écrirait, repli sur RssBase compris.
- **Battement du Scheduler** (`RefreshDueFeedsHandler`) : il purge les revues non validées depuis 24 h, à côté de `ForgottenFeeds`.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Copier les jetons pour que le worker écrive | Le jeton de rafraîchissement est à usage unique : le worker et la session se le prendraient, et l'un des deux perdrait l'accès. Les jetons seraient aussi au repos en base. |
| Tout ouvrir et écrire dans les requêtes de la page | Un thread de FrankenPHP occupé jusqu'à 15 s par lot, et rien n'avance page fermée. |
| Écrire tous les enregistrements à la validation, puis lire | Contredit la règle 17 du pitch et `feedUrl` « after its permanent redirections » du lexicon, et crée un doublon quand une adresse redirige vers un flux suivi. |
| Revue en session jusqu'à la validation | 1 000 lignes pèsent ~200 Kio, relus et réécrits à chaque requête de la session, Live Components compris. |
| Résoudre l'adresse puis relire par `FeedReader` | Deux requêtes par site au lieu d'une. |
| Un message par import, renvoyé après chaque ligne | Écarté au challenge au profit d'un message par ligne. Contrepartie : deux imports simultanés passent l'un après l'autre (§Risques). |
| Marquer dans l'index un flux importé comme « sans non-lus à la première lecture » | Ajoute une condition dans `addArrivals()`, sur le chemin de chaque lecture. Lire avant d'indexer suffit. |

## Modèle de données

### Nouvelle structure `OpmlImport`

`app/src/Entity/OpmlImport.php`, table `opml_import` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `import_id` | entier, auto | non | |
| `account_id` | ManyToOne (`Account`) | non | unique : un import par compte. Supprimé explicitement avec ses lignes, SQLite n'appliquant pas les clés étrangères ici |
| `state` | enum `review` / `running` / `done` | non | |
| `created_at` | datetime immuable | non | index `(state, created_at)` pour la purge des revues |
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
| `line_id` | entier, auto | non | |
| `import_id` | ManyToOne (`OpmlImport`) | non | index `(import_id, state, position)` : revue, lot à écrire, compteurs |
| `position` | entier | non | ordre du fichier, et `createdAt` = validation moins `position` millisecondes |
| `folder` | chaîne | oui | dossier le plus proche dans le fichier, null hors dossier |
| `title` | chaîne | oui | titre du fichier |
| `address` | chaîne (2048) | non | adresse du fichier, valide (`FeedAddress::tryFrom()`) |
| `choice` | enum `public` / `private` / `ignore` | non | `public` au dépôt ; plus de `ignore` après la validation |
| `state` | enum `review` / `pending` / `opened` / `failed` | non | `failed` = suivi quand même (règle 20 du pitch) |
| `requested_at` | datetime immuable | oui | envoi du message, pour renvoyer une ligne restée `pending` plus de 10 minutes |
| `feed_key` | chaîne | oui | clé du flux trouvé, ou de l'adresse du fichier en échec ; index partiel `WHERE feed_key IS NOT NULL` pour `eraseForgotten()` |
| `feed_address` | chaîne (2048) | oui | adresse après les redirections permanentes |
| `feed_title` | chaîne | oui | titre du flux, à défaut celui du fichier |
| `site_url` | chaîne (2048) | oui | |
| `failure` | enum `FeedFailure` | oui | raison de l'échec à l'ouverture |

Une ligne écrite est supprimée aussitôt. Une ligne présente au-delà de la revue attend donc toujours son écriture. Ces deux tables sont un stockage temporaire au sens du principe 1. Une revue abandonnée part après 24 h, et un import validé jamais écrit reste indéfiniment, par choix du challenge (§Risques).

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Entity/OpmlImport.php` | L'import d'un compte : état, compteurs, clés des flux en échec. |
| `app/src/Entity/OpmlImportLine.php` | Une ligne du fichier, de la revue à l'écriture. |
| `app/src/Repository/OpmlImportRepository.php` | Import du compte, remplacement d'une revue ou d'un import fini, purge des revues de plus de 24 h, compteurs. |
| `app/src/Repository/OpmlImportLineRepository.php` | Lignes d'une revue par dossier, choix en lot, lot de 200 lignes prêtes, lignes perdues à renvoyer, avancement. |
| `app/src/Subscription/Import/OpmlFile.php` | Lit un OPML avec DOM (`LIBXML_NONET`, sans substitution d'entités) : flux, dossier le plus proche, lignes invalides, doublons par clé. |
| `app/src/Subscription/Import/ImportChoice.php` | Enum public, privé, ignorer. |
| `app/src/Subscription/Import/ImportLineState.php` | Enum des états d'une ligne. |
| `app/src/Subscription/Import/Imports.php` | Dépôt (lecture du fichier, masquage des flux déjà suivis), validation (choix, accord nécessaire, messages) et bilan. |
| `app/src/Subscription/Import/OpenImportLine.php` | Message : l'identifiant d'une ligne et le DID de l'import. |
| `app/src/Subscription/Import/OpenImportLineHandler.php` | Ouvre la ligne, crée le flux (marqué privé si choisi), applique la lecture si le flux n'a pas été lu récemment, note le résultat, prévient le compte. |
| `app/src/Subscription/Import/ImportWriter.php` | Écrit un lot de lignes prêtes dans leurs emplacements, écarte les flux déjà suivis, indexe sans non-lus, met les compteurs à jour, finit l'import. |
| `app/src/Feed/Refresh/ReadingResult.php` | Application d'une lecture ou d'un échec à un flux, extraite de `RefreshFeedHandler` et partagée avec l'import. |
| `app/src/Controller/ImportController.php` | `POST /subscriptions/import` (dépôt), `GET /subscriptions/import` (revue ou page d'import selon l'état), `POST /subscriptions/import/start` (validation, accord). |
| `app/src/Twig/Components/ImportProgress.php` | Live Component de la page d'import : avancement, action `write`, bilan, erreurs d'écriture. |
| `app/templates/subscriptions/import/review.html.twig` | Revue groupée par dossier, choix par ligne, réglages groupés. |
| `app/templates/subscriptions/import/progress.html.twig` | Page d'import qui monte le composant. |
| `app/templates/components/ImportProgress.html.twig` | Avancement, bilan, liste des flux qui ne répondent pas. |
| `app/assets/controllers/import_review_controller.js` | « Tout en privé » global et par dossier, « Tout ignorer » par dossier : remplit les lignes, sans appel au serveur. |
| `app/src/Migrations/Version<date>.php` | Les deux tables et leurs index, générés par `doctrine:migrations:diff`. |
| `app/tests/Fixtures/opml/freshrss.opml` | Export au format de l'exporteur de FreshRSS, avec dossiers, adresse de site, doublon, flux mort. |
| `app/tests/Fixtures/opml/miniflux.opml` | Export au format de l'exporteur de Miniflux. |
| `app/tests/Unit/Subscription/Import/OpmlFileTest.php` | Dossiers imbriqués, lignes sans `xmlUrl` ou invalides, doublons, entités refusées, fichier non OPML ou vide. |
| `app/tests/Functional/ImportReviewTest.php` | Dépôt, refus (fichier, vide, tout suivi, taille), flux suivis masqués, choix, validation qui n'écrit rien avant, accord demandé puis revue rendue, refus d'accord. |
| `app/tests/Functional/ImportTest.php` | Import de bout en bout sur les deux exports : emplacements, repli sans spaces, flux en échec suivis et marqués, déjà suivis, non-lus et Historique inchangés, bilan, un import à la fois, lien « Import en cours ». |
| `app/tests/Integration/Subscription/ImportPurgeTest.php` | Purge des revues de plus de 24 h ; `eraseForgotten()` épargne un flux privé d'une ligne en attente et l'efface une fois la ligne partie. |
| `app/tests/E2E/ImportBrowserTest.php` | Réglages groupés dans la revue, avancement sans rechargement par Mercure, bilan. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/src/Feed/FeedLocator.php` | `locate()` rend aussi le `FetchedDocument` du flux trouvé (via `LocatedFeeds`). |
| `app/src/Feed/LocatedFeeds.php` | Porter le document du flux trouvé. |
| `app/src/Feed/Refresh/RefreshFeedHandler.php` | Appliquer le résultat par `ReadingResult` au lieu de sa méthode privée. |
| `app/src/Repository/FeedRepository.php` | `eraseForgotten()` épargne un flux dont la clé figure dans une ligne d'import ; marquer privés des flux à leur création par l'import. |
| `app/src/Repository/AccountFeedRepository.php` | Indexer des abonnements importés sans `addRecentOf()`, en réutilisant l'écriture des lignes d'index et la marque `was_private`. |
| `app/src/Feed/Refresh/RefreshDueFeedsHandler.php` | Purger les revues non validées depuis 24 h à chaque battement. |
| `app/config/packages/messenger.yaml` | Transport `imports` (sans nouvel essai), routage de `OpenImportLine`, `sync://` en test, commentaire d'ordre mis à jour. |
| `castor.php` | `messenger:consume async feeds_now scheduler_default feeds imports`. |
| `infra/packages/docker-image-prod.nix` | Même ordre dans l'entrypoint. |
| `infra/frankenphp/Caddyfile` | `max_input_vars` relevé (12 000) par `php_ini` : une revue de plus de 1 000 lignes serait tronquée en silence. |
| `app/templates/subscriptions/index.html.twig` | Formulaire de dépôt sous le formulaire d'abonnement, remplacé par le lien « Import en cours » pendant un import. |
| `app/src/Controller/SubscriptionsPage.php` | Donner au template l'état de l'import du compte. |
| `app/assets/controllers/account_listener_controller.js` | Valeur optionnelle `action` : appeler cette action du composant au lieu de `render()`. |
| `app/translations/messages+intl-icu.fr.yaml` | Libellés de dépôt, revue, réglages groupés, page d'import, bilan, refus et erreurs. |
| `app/translations/messages+intl-icu.en.yaml` | Les mêmes en anglais. |
| `AGENTS.md` | Ordre du worker, règle de domaine de l'import (table temporaire, écriture par la page, articles antérieurs). |

## Hors scope

- **Historique des échecs par flux** : story à part (pitch, §Hors scope).
- **Déduplication par redirection avant la revue** : la revue masque les flux suivis par la clé de l'adresse du fichier. Une adresse qui redirige vers un flux suivi n'est reconnue qu'à l'ouverture (règle 19 du pitch).
- **Mise à jour de l'enregistrement quand un flux revient sous une autre adresse** : la relecture horaire met à jour `feed.url`, jamais l'enregistrement, pour tous les flux et pas seulement les importés. Le sujet est à traiter à part s'il se présente.
- **Limite de débit propre aux imports** : l'unique worker, à la plus basse priorité, borne déjà le débit. `feed_lookups` reste la limite du formulaire.
- **Écriture depuis les autres pages du lecteur** : seule la page d'import écrit (challenge).

## Impacts transverses

- **Cloisonnement des données** : tout passe par l'import du compte de la session (`account_id`). Le contrôleur et le composant ne prennent aucun identifiant d'import dans la requête. Le message porte le DID qui reçoit l'annonce Mercure.
- **Déclinaisons / thèmes** : non.
- **Traduction / i18n** : libellés FR et EN dans `messages+intl-icu`, contrôlés par `castor qa`.
- **API / exposition externe** : non. Aucun nouvel enregistrement ni changement du lexicon : un abonnement importé est un `io.rssbase.feed.subscription` ordinaire.
- **Droits d'accès** : même garde que `SubscribeController::mayLookUp()` (utilisateur `AtProtoUser`, `canWrite`, jeton CSRF), plus la vérification de l'accès à la bibliothèque à la validation (`SessionPds::grantsLibraryOf()`, `SpaceProbe`).
- **Emails / notifications** : non. Mercure annonce l'avancement sur le sujet privé du compte.
- **Migration de données** : création de deux tables, sans reprise de l'existant.
- **Comportement par défaut** : un formulaire de plus dans « Abonnements ». Le worker consomme une file de plus, vide tant que personne n'importe.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/Subscription/Import/OpmlFile.php` | unit | Exports FreshRSS et Miniflux lus avec leurs dossiers ; dossier le plus proche ; `outline` sans `xmlUrl` ignoré ; adresse invalide comptée ; doublon gardé une fois, dans le premier dossier ; DTD avec entités refusée ; fichier non XML, sans `body` ou sans flux refusé. |
| `app/src/Controller/ImportController.php` | functional | Dépôt d'un fichier trop gros, non OPML, vide ou entièrement suivi : refus et rien en base. Revue groupée sans les flux suivis. Validation sans privé : lignes en file, rien d'écrit avant l'ouverture. Validation avec privé sans accès : rien d'écrit, départ vers le fournisseur, retour sur la revue avec les choix ; refus : message et revue. Second dépôt pendant un import : redirection vers sa page. Compte sans `canWrite` : pas de formulaire, 403 au dépôt. |
| `app/src/Subscription/Import/OpenImportLineHandler.php` | functional | Flux ouvert : adresse après redirections, titre, articles enregistrés, une seule requête au site (`FakeWeb`). Page de site à un flux : flux suivi. Plusieurs candidats, injoignable ou trop gros : ligne `failed`, flux en échec avec l'adresse du fichier. Flux lu récemment par un autre compte : pas de nouvelle lecture. |
| `app/src/Subscription/Import/ImportWriter.php` | functional | Lignes publiques dans le dépôt, privées dans le space, privées chez RssBase sans spaces ; 250 lignes en deux lots (≤ 200) ; flux devenu déjà suivi compté sans écriture ; non-lus et Historique inchangés, puis un article publié après l'import arrive non lu ; flux en échec marqué « Ne répond pas » ; PDS injoignable : lignes gardées et message ; accès refusé : « Approuver de nouveau » ; fin : lignes supprimées, compteurs et clés gardés, bilan affiché. |
| `app/src/Repository/FeedRepository.php` (`eraseForgotten`) | integration | Un flux privé d'une ligne en attente survit au battement et part une fois la ligne écrite puis désabonnée. |
| `app/src/Repository/OpmlImportRepository.php` | integration | Revue de plus de 24 h purgée ; import validé jamais purgé. |
| Revue et page d'import | E2E | « Tout en privé » d'un dossier ne change que ses lignes et reste modifiable ; l'avancement se met à jour sans rechargement (`FakeMercureStream`) ; le bilan liste un flux qui ne répond pas. |
| Journaux | functional | Ouverture en échec d'un flux importé en privé : son adresse n'est ni dans les journaux ni dans `FakeSentryTransport` (règle 27 du pitch). |

**Hors scope tests** :

- La règle 18 du pitch (un import ne retarde pas les autres lecteurs) repose sur l'ordre des transports de `messenger:consume`. `AGENTS.md` interdit un test qui ne lirait que cette configuration, et le noyau de test traite les messages en `sync://`. La vérification se fait à la main avec `castor start` : un import de plusieurs centaines de flux et un abonnement par le formulaire d'un second compte.
- `max_input_vars` ne s'applique pas au noyau de test, qui ne parse pas de corps HTTP réel. Il se vérifie à la main avec `castor start` et une revue de plus de 1 000 lignes.
- Les vrais exports viennent du format des exporteurs de FreshRSS et de Miniflux, reproduit en fixtures, et pas d'instances réelles.

## Ordre d'exécution

1. [ ] **Lecture d'un fichier OPML**
   - Objectif : `OpmlFile` lit les deux exports, avec dossiers, doublons et lignes invalides, et refuse les entités.
   - Fichiers : `OpmlFile.php`, fixtures, `OpmlFileTest.php`.
   - Vérification : `castor qa:phpunit` sur le test unitaire.
   - Commitable seule : oui.

2. [ ] **Tables de l'import**
   - Objectif : entités, enums, repositories et migration générée.
   - Fichiers : `OpmlImport.php`, `OpmlImportLine.php`, `ImportChoice.php`, `ImportLineState.php`, les deux repositories, migration.
   - Vérification : `doctrine:migrations:migrate` puis `doctrine:schema:validate` ; `EXPLAIN QUERY PLAN` des requêtes des repositories sur une revue de 1 000 lignes.
   - Commitable seule : oui.

3. [ ] **Dépôt et revue**
   - Objectif : formulaire de dépôt dans « Abonnements », lecture du fichier, flux suivis masqués, page de revue groupée, contrôleur Stimulus, `max_input_vars`.
   - Fichiers : `ImportController.php` (dépôt, revue), `Imports.php`, `review.html.twig`, `import_review_controller.js`, `subscriptions/index.html.twig`, `SubscriptionsPage.php`, `Caddyfile`, traductions, `ImportReviewTest.php` (partie dépôt et revue).
   - Vérification : tests fonctionnels du dépôt et de la revue ; revue de 1 500 lignes validée à la main sous `castor start`.
   - Commitable seule : oui.

4. [ ] **Document du flux rendu par le locator, lecture partagée**
   - Objectif : `locate()` rend le document reçu ; `ReadingResult` applique une lecture pour `RefreshFeedHandler` et l'import.
   - Fichiers : `FeedLocator.php`, `LocatedFeeds.php`, `ReadingResult.php`, `RefreshFeedHandler.php`.
   - Vérification : suites existantes de lecture et d'abonnement vertes, sans changement de comportement.
   - Commitable seule : oui.

5. [ ] **Validation, accord et ouverture par le worker**
   - Objectif : validation qui enregistre les choix, demande l'accord si besoin, met les lignes en file ; handler qui ouvre, crée le flux, applique la lecture, prévient le compte ; transport `imports` et ordre du worker.
   - Fichiers : `ImportController.php` (validation), `Imports.php`, `OpenImportLine.php`, `OpenImportLineHandler.php`, `FeedRepository.php` (marque privée à la création), `messenger.yaml`, `castor.php`, `docker-image-prod.nix`, `ImportReviewTest.php` (partie validation et accord).
   - Vérification : tests fonctionnels de la validation et du handler ; `castor start` consomme `imports` en dernier.
   - Commitable seule : oui.

6. [ ] **Écriture par la page d'import et bilan**
   - Objectif : Live Component avec l'action `write`, écriture par lots, index sans non-lus, compteurs, fin de l'import, lien « Import en cours », renvoi des lignes perdues, erreurs d'écriture.
   - Fichiers : `ImportWriter.php`, `ImportProgress.php` et son template, `progress.html.twig`, `account_listener_controller.js`, `AccountFeedRepository.php`, `ImportTest.php`.
   - Vérification : `ImportTest.php` sur les deux exports ; `EXPLAIN QUERY PLAN` de l'indexation et du bilan.
   - Commitable seule : oui.

7. [ ] **Purges**
   - Objectif : revues de plus de 24 h purgées par le battement ; `eraseForgotten()` épargne les flux des lignes en attente.
   - Fichiers : `RefreshDueFeedsHandler.php`, `FeedRepository.php`, `OpmlImportRepository.php`, `ImportPurgeTest.php`.
   - Vérification : test d'intégration ; `EXPLAIN QUERY PLAN` de `eraseForgotten()` avant et après.
   - Commitable seule : oui.

8. [ ] **Parcours navigateur, documentation et QA finale**
   - Objectif : test e2e, `AGENTS.md`, contrôle des traductions, vérifications manuelles de la règle 18 et de `max_input_vars`.
   - Fichiers : `ImportBrowserTest.php`, `AGENTS.md`.
   - Vérification : `CI=1 nix develop -c castor qa` vert ; essai manuel sous `castor start` avec deux comptes.
   - Commitable seule : oui.

## Critères de sortie

- [ ] Les exports de FreshRSS et de Miniflux en fixtures s'importent de bout en bout dans les tests fonctionnels, aux trois emplacements.
- [ ] Aucune écriture dans le dépôt, le space ou `private_subscription` avant la validation, ni avant l'accord quand il est nécessaire (tests fonctionnels).
- [ ] Chaque site d'un flux importé reçoit une seule requête à l'ouverture (`FakeWeb`).
- [ ] Un flux importé n'ajoute aucune ligne à `unread_article` ni à `read_article` pour le compte qui l'importe, et l'article suivant de ce flux crée une ligne de `unread_article`.
- [ ] Le message `OpenImportLine` ne contient aucune adresse, et sort de l'historique du tableau de bord des workers.
- [ ] `eraseForgotten()` n'efface pas le flux privé d'une ligne en attente.
- [ ] `EXPLAIN QUERY PLAN` de chaque requête ajoutée ou modifiée passe par un index, avec un volume représentatif (1 000 lignes d'import, 10 000 abonnements), avant et après pour `eraseForgotten()`.
- [ ] Le worker de `castor start` et celui de l'image consomment `async feeds_now scheduler_default feeds imports`.
- [ ] Pendant un import de 500 flux sous `castor start`, un abonnement par le formulaire d'un autre compte affiche ses articles dans le délai habituel (essai manuel consigné).
- [ ] `CI=1 nix develop -c castor qa` vert : Mago, symfony-lsp, `lint:*`, traductions, suites `default` et `e2e`.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Un import validé jamais écrit garde indéfiniment ses lignes, adresses privées comprises, et les flux privés qu'il a ouverts (choix « jamais » du challenge) | moyenne | Les lignes ne portent que ce que le fichier donnait. `eraseForgotten()` efface ces flux dès que les lignes partent. Le dépôt suivant mène à la page d'import, qui écrit. Durée à revoir si la table grossit. |
| Un message perdu (worker arrêté au milieu d'une ligne) laisse une ligne `pending` pour toujours | moyenne | `requested_at` ; la page d'import renvoie les lignes `pending` depuis plus de 10 minutes. |
| Deux imports simultanés : le second attend que le premier ait ouvert toutes ses lignes (un message par ligne, choix du challenge) | faible | Accepté : l'avancement reste visible. À revoir pour un message par import renvoyé si plusieurs gros imports se suivent. |
| Une ligne en cours dans le worker retarde jusqu'à 15 s une lecture que quelqu'un attend | moyenne | Une ligne par message, recherche bornée à 15 s : le retard reste inférieur à une recherche du formulaire. |
| `max_input_vars` (1 000 par défaut) tronque en silence une revue plus longue | élevée sans mitigation | `php_ini max_input_vars 12000` dans le Caddyfile, et vérification manuelle d'une revue de 1 500 lignes. |
| Fichier XML piégé (entités, DTD externe) | faible | DOM avec `LIBXML_NONET`, sans `LIBXML_NOENT`, refus d'un document qui déclare une DTD ; 2 Mio au plus (`upload_max_filesize`). |
| Adresse d'un flux privé dans les journaux ou Sentry pendant l'ouverture | moyenne | Message sans adresse ; `RedactSiteAddress` sur le client des flux ; aucun log du handler avec une adresse ; test fonctionnel dédié. |
| Le PDS refuse un lot (taille, débit) au milieu de l'import | moyenne | Lots de 200 au plus (`MAX_WRITES`), lignes gardées en cas d'échec, message sur la page et nouvel essai au rendu suivant. |
| Accès à la bibliothèque retiré entre la validation et l'écriture | faible | `PrivateUnavailable` et `SpaceRefused` arrêtent l'écriture, lignes gardées, « Approuver de nouveau » sur la page d'import. |

## Questions ouvertes

- **Profondeur des dossiers** : un OPML peut imbriquer des dossiers ; FreshRSS et Miniflux n'en écrivent qu'un niveau. Options : (a) le dossier le plus proche, (b) le chemin complet « A / B ». Recommandé : (a), suffisant pour les deux exports visés.
- **Forme du choix par ligne** : trois boutons radio ou une liste déroulante par ligne. Recommandé : des boutons radio groupés et étiquetés par le titre du flux, que l'implémentation valide au clavier et au lecteur d'écran sur une revue de 1 000 lignes.
