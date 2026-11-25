# Plan technique — Lire les articles de ses flux par ordre chronologique dans RssBase

> **But** : figer le comment technique de la lecture : récupération des flux par le worker, stockage des articles, pages « Articles », « Abonnements », d'un flux et d'un article, relais d'images et article complet.
> **Registre** : technique
> **Story** : `forge/story/005-f-lecture-chronologique/`
> **Amont** : `pitch.md`

## Approche retenue

Le worker de Messenger devient le lecteur des flux. Un `Schedule` de Symfony Scheduler émet un battement chaque minute ; son handler choisit les flux dus (dernière lecture de plus d'une heure, au moins un lecteur actif depuis 30 jours) et met un message `RefreshFeed` par flux en file. Les relectures demandées par un utilisateur (abonnement, fin d'import, flux trouvé à l'ouverture, « Actualiser », article complet) passent par une file prioritaire et portent le sujet Mercure du compte : le handler y publie après chaque flux, et la page, qui écoute ce sujet pendant une fenêtre gardée en session, relance le rendu de son Live Component. Le worker reste unique et consomme quatre transports dans l'ordre `async`, `feeds_now`, `scheduler_default`, `feeds` : l'import de Skyreader garde son invariant (un worker, dans l'ordre) et passe devant tout.

Le stockage est en deux étages. La base de l'application garde ce que les listes lisent : `feed` (adresse à lire, état de lecture, panne, icône), `article` (titre, date de classement, temps de lecture, état de l'article complet), et `account_feed`, l'index des flux suivis par compte, mis en accord avec le PDS à chaque ouverture d'« Articles » ou d'« Abonnements » et après chaque écriture faite dans RssBase. Les corps d'articles (contenu du flux, article complet) vivent hors de Doctrine, dans un fichier SQLite par flux, nommé par la clé du flux dans le dossier `ARTICLES_DIR` ; le fichier porte sa version de schéma (`PRAGMA user_version`) et se crée ou se met à jour à l'ouverture. Un passage écrit le corps d'abord, la ligne d'`article` ensuite : un arrêt entre les deux laisse au pire un corps orphelin, que le passage suivant réécrit. La ligne garde une empreinte du corps, et le fichier n'est réécrit que si le corps a changé.

Les corps sont stockés bruts et nettoyés à l'affichage, en un seul point de passage (`symfony/html-sanitizer`, après un prétraitement du DOM qui résout les adresses relatives, réécrit les images vers le relais signé et ne garde que les cadres vidéo de YouTube et de Vimeo). Les listes et la page d'un article ne parlent jamais au PDS pour le cloisonnement : `account_feed` répond. Le PDS n'est relu qu'à l'ouverture d'« Articles », de la page d'un flux et d'« Abonnements » ; s'il ne répond pas, la table sert telle quelle, avec un message.

### Mécanismes mobilisés

- **Symfony Scheduler** (`#[AsSchedule]`, `RecurringMessage::every('1 minute', …)`) : le battement de la relecture horaire. L'état vit dans `feed.next_fetch_at`, pas dans le Schedule : un worker relancé (`--time-limit=3600`) ne perd rien.
- **Messenger, transports par priorité** : `feeds_now` et `feeds` sur le même DSN que `async` (`MESSENGER_TRANSPORT_DSN`, option `queue_name`), sans nouvel essai. `RefreshFeed` est routé vers `feeds` et envoyé vers `feeds_now` par un `TransportNamesStamp` quand un utilisateur attend. Les relectures horaires portent le `DisableMonitoringStamp` de zenstruck/messenger-monitor-bundle, pour ne pas remplir `processed_messages` de 24 lignes par flux et par jour.
- **Mercure, sujet du compte** : `App\Subscription\Import\PendingImport` devient `App\Mercure\AccountListening` (sujet `urn:rssbase:account:<did>`, fenêtre d'écoute de 120 s en session, jeton d'abonné qui expire avec elle), lue à chaque rendu par `AccountListener`. Le contrôleur Stimulus `import-listener` devient `account-listener` : rendus regroupés à une seconde, dernier rendu à la fin de la fenêtre. La fin de l'écoute est un rendu sans le contrôleur : la page n'écoute que tant qu'une lecture demandée n'a pas fini (`feed.requested_at`) ou que le compte ne suit encore aucun flux (import en cours).
- **Live Components** : `ArticleList` (liste, pagination par l'URL, action `refresh`) et le corps de la page d'un article quand un article complet est demandé. `FeedList` reste le composant d'« Abonnements ».
- **Upsert SQLite daté par la base** (`INSERT … ON CONFLICT … DO UPDATE`), sur le modèle d'`AccountRepository::recordLogin()` : `first_seen_at` et le repli de `published_at` viennent de `CURRENT_TIMESTAMP`. Les échéances (`next_fetch_at`, espacement des pannes, règle des 5 minutes) viennent du `ClockInterface`, que les tests simulent.
- **Pagination par clé** sur `(published_at, article_id)`, en valeurs de ligne SQLite, avec 51 lignes lues pour 50 affichées. La liste de tous les flux prend les 51 premiers articles de chaque flux par l'index `(feed_id, published_at, article_id)` puis les fusionne (option (c), tranchée sur mesures) ; les voisins d'un article réutilisent la même requête avec une ligne.
- **Réservation des lectures demandées** : `feed.requested_at`, posé atomiquement (`UPDATE … RETURNING`) quand un lecteur demande une lecture, effacé en SQL à sa fin ; un flux déjà demandé n'est pas remis en file avant 120 s.
- **UUIDv7** (`symfony/uid`, type Doctrine `uuid`) pour `article_id`, qui sort dans l'URL (`.claude/rules/doctrine.md`). Les entrées d'un passage sont insérées dans l'ordre inverse du document : à date égale, l'ordre du flux est gardé.
- **`UriSigner`** pour les adresses du relais d'images : aucune adresse non signée par RssBase n'est récupérée.
- **`symfony/html-sanitizer`** : `allowSafeElements`, `allowRelativeMedias`, `allowMediaHosts` limité aux deux hôtes vidéo, `forceAttribute` sur les liens (`target`, `rel`), et `withMaxInputLength` relevé à la borne d'un corps (la valeur par défaut, 20 000 caractères, tronquerait les articles).
- **`fivefilters/readability.php`** pour l'extraction de l'article complet, derrière une classe du projet.
- **`RateLimiter`** : `full_articles` (30 par minute, clé : le DID) et `images` (600 par minute, clé : le DID), sur le modèle de `feed_lookups`. Une image relayée abandonne après 4 s.
- **Clients HTTP** : `feed.client` pour les flux, les pages d'article et la page du site (icône) ; un `image.client` de même montage, borné à 10 Mio.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Aucune table par compte : date « à relire jusqu'au » sur le flux et ensemble des flux en cache | Recommandée au cadrage, écartée par l'utilisateur : la table donne l'arrêt de la relecture dès le désabonnement, les listes par jointure et la lecture quand le PDS ne répond pas. |
| Corps d'articles dans une table de la base de l'application | Recommandée au cadrage, écartée par l'utilisateur : le volume reste hors de la base de l'application, et un flux se supprime en supprimant un fichier. |
| Une troisième base SQLite pour tous les corps, comme celle des workers | Même coût de configuration qu'une base de plus, sans l'isolement par flux. |
| Images téléchargées et stockées à la relecture | Volume sans borne (toutes les images de tous les articles, lus ou non) et purge à inventer. La règle 30 du pitch est assouplie à la place. |
| Second worker dédié aux flux | Un processus de plus dans `castor start` et dans l'image, deux écrivains sur les bases SQLite, et l'invariant de l'import à reprouver. |
| Article complet récupéré dans la requête du clic | Écartée par l'utilisateur : aucune requête ne doit attendre un site 15 secondes. |
| Nettoyage du HTML à l'écriture | Une correction du nettoyage ne toucherait pas les articles déjà stockés. |
| Lecture des flux à l'ouverture de la page, sans worker | La page attendrait le site le plus lent, et un flux non consulté n'accumulerait rien (règle 10). |

## Modèle de données

### Nouvelle structure `Feed`

`app/src/Entity/Feed.php`, table `feed` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `id` (`feed_id`) | entier auto | non | clé primaire |
| `recordKey` (`record_key`) | chaîne (52) | non | unique ; la clé de `FeedAddress::recordKey()`, qui relie le flux aux abonnements et sert d'adresse de sa page |
| `url` | chaîne (2048) | non | l'adresse à lire, remplacée après une redirection permanente (règle 18) |
| `title` | chaîne (512) | oui | le titre annoncé à la dernière lecture, repli quand le compte n'en donne pas |
| `siteUrl` (`site_url`) | chaîne (2048) | oui | |
| `iconUrl` (`icon_url`) | chaîne (2048) | oui | |
| `iconCheckedAt` (`icon_checked_at`) | date-heure | oui | |
| `etag` | chaîne (255) | oui | pour la lecture conditionnelle |
| `lastModified` (`last_modified`) | chaîne (255) | oui | idem |
| `lastFetchedAt` (`last_fetched_at`) | date-heure | oui | dernier essai ; porte la règle des 5 minutes |
| `lastSucceededAt` (`last_succeeded_at`) | date-heure | oui | date de la marque « Ne répond plus depuis le » |
| `nextFetchAt` (`next_fetch_at`) | date-heure | non | index ; l'échéance que lit le battement |
| `requestedAt` (`requested_at`) | date-heure | oui | lecture demandée par un lecteur et pas encore finie ; écrit en SQL seulement |
| `failure` | chaîne (16) | oui | `unreachable`, `unreadable` ou `not_found` ; vide quand le flux répond |
| `failures` | petit entier | non | échecs consécutifs, défaut 0 ; porte l'espacement (1 h × 2^n, 24 h au plus) |

### Nouvelle structure `Article`

`app/src/Entity/Article.php`, table `article` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `id` (`article_id`) | UUIDv7 | non | clé primaire, visible dans l'URL |
| `feed` (`feed_id`) | N-1 (`Feed`) | non | `JoinColumn` nommant les deux colonnes |
| `identity` | binaire (32) | non | unique avec `feed_id` ; SHA-256 du `guid` ou de l'`id`, à défaut du lien, à défaut du titre et du corps (règle 11) |
| `url` | chaîne (2048) | oui | l'original |
| `title` | chaîne (512) | non | le titre, à défaut les 80 premiers caractères du texte coupés entre deux mots, à défaut l'adresse |
| `author` | chaîne (255) | oui | |
| `publishedAt` (`published_at`) | date-heure | non | la date de classement (règles 12 et 13) : jamais modifiée par un upsert |
| `firstSeenAt` (`first_seen_at`) | date-heure | non | `CURRENT_TIMESTAMP` à l'insertion |
| `readingMinutes` (`reading_minutes`) | petit entier | oui | vide sans texte ; recalculé quand l'article complet arrive |
| `bodyHash` (`body_hash`) | binaire (16) | oui | empreinte du corps écrit dans le fichier du flux |
| `fullState` (`full_state`) | chaîne (10) | oui | `requested`, `fetched` ou `failed` ; vide tant que personne n'a demandé l'article complet |
| `fullRequestedAt` (`full_requested_at`) | date-heure | oui | une demande de plus de 2 minutes sans réponse vaut un échec |

Index : unique `(feed_id, identity)` ; index de liste `(feed_id, published_at, article_id)`, à confirmer ou à remplacer sur `EXPLAIN` (étape 8).

### Nouvelle structure `AccountFeed`

`app/src/Entity/AccountFeed.php`, table `account_feed` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `id` (`account_feed_id`) | entier auto | non | clé primaire |
| `account` (`account_id`) | N-1 (`Account`) | non | unique avec `feed_id` ; suppression en cascade |
| `feed` (`feed_id`) | N-1 (`Feed`) | non | index |
| `title` | chaîne (512) | oui | le titre de l'abonnement dans le compte, que les listes affichent |

Index dérivé du PDS, jamais source de vérité : toute ligne se reconstruit depuis le compte. Les lignes d'un compte non revenu depuis 30 jours sont purgées par le battement.

### Modification de `Account`

`app/src/Entity/Account.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `lastSeenAt` (`last_seen_at`) | date-heure | oui | dernière ouverture d'« Articles », d'un flux ou d'« Abonnements », écrite au plus une fois par heure ; vide pour les comptes d'avant la story, dont les flux ne sont lus qu'à leur première visite |

### Fichiers des corps d'articles

Hors Doctrine, un fichier `$ARTICLES_DIR/{record_key}.db` par flux, version de schéma 1 :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `article_id` | BLOB (16) | non | clé primaire ; l'UUID de la ligne d'`article` |
| `content` | TEXT | oui | le contenu publié par le flux, brut, 1 Mio au plus |
| `full_content` | TEXT | oui | le texte extrait du site, brut |

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Entity/Feed.php` | Un flux connu de RssBase et son état de lecture. |
| `app/src/Entity/Article.php` | La ligne de liste d'un article. |
| `app/src/Entity/AccountFeed.php` | L'index d'un flux suivi par un compte. |
| `app/src/Repository/FeedRepository.php` | Flux dus, réservation d'une échéance, résultat d'un passage, pannes par clé. |
| `app/src/Repository/ArticleRepository.php` | Upsert d'un passage, pages de liste par clé, voisins d'un article, états de l'article complet. |
| `app/src/Repository/AccountFeedRepository.php` | Mise en accord avec les abonnements, appartenance d'un flux à un compte, purge des comptes absents. |
| `app/src/Migrations/Version*.php` | Migrations générées : `feed`, `article`, `account_feed`, `account.last_seen_at`, puis `feed.requested_at` (correctif de review). |
| `app/src/Feed/FeedEntry.php` | Une entrée lue dans un flux : identité, lien, titre, date, auteur, contenu. |
| `app/src/Feed/EntryDate.php` | Lecture des dates RFC 822 et RFC 3339 des flux ; vide quand la date est illisible. |
| `app/src/Feed/FeedFetcher.php` | La récupération extraite de `FeedLocator` : redirections gardées, échéance, lecture conditionnelle (304), statut du refus. |
| `app/src/Feed/Exception/FeedNotFound.php` | Le flux n'existe plus (404, 410). |
| `app/src/Feed/Refresh/RefreshFeed.php` | Message : relire un flux, et l'annoncer au sujet d'un compte quand un utilisateur attend. |
| `app/src/Feed/Refresh/RefreshFeedHandler.php` | Un passage sur un flux : lecture, corps, lignes, état, annonce. |
| `app/src/Feed/Refresh/RefreshDueFeeds.php` | Message du battement. |
| `app/src/Feed/Refresh/RefreshDueFeedsHandler.php` | Réserve et met en file les flux dus, purge l'index des comptes absents. |
| `app/src/Feed/Refresh/FeedSchedule.php` | Le `Schedule` : un battement par minute. |
| `app/src/Feed/Icon/FindFeedIcon.php` | Message : chercher l'icône d'un flux. |
| `app/src/Feed/Icon/FindFeedIconHandler.php` | Lit la page du site, retient `link[rel~=icon]`, à défaut `/favicon.ico`. |
| `app/src/Article/ArticleBodies.php` | Les fichiers SQLite par flux : ouverture, schéma par `user_version`, lecture et écriture d'un corps. |
| `app/src/Article/ArticleContent.php` | Le seul passage du corps brut au HTML affiché : adresses relatives, images vers le relais, vidéos, nettoyage. |
| `app/src/Article/ArticleText.php` | Texte d'un corps : titre de repli, temps de lecture (265 mots par minute). |
| `app/src/Article/ImageAddress.php` | Signe l'adresse d'une image ou d'une icône pour le relais. |
| `app/src/Article/Full/FetchFullArticle.php` | Message : récupérer l'article complet. |
| `app/src/Article/Full/FetchFullArticleHandler.php` | Récupère la page, extrait le texte, écrit le corps et l'état, annonce au compte. |
| `app/src/Article/Full/ArticleExtractor.php` | Readability derrière une classe du projet. |
| `app/src/Subscription/FollowedFeeds.php` | Met `account_feed` en accord avec les abonnements, note la visite, demande la lecture immédiate des flux jamais lus ou en retard. |
| `app/src/Controller/SubscriptionsController.php` | La page « Abonnements » et la réapprobation, reprises de `FeedsController`. |
| `app/src/Controller/SubscriptionsPage.php` | Le rendu d'« Abonnements », repris de `FeedsPage`. |
| `app/src/Controller/ArticleController.php` | La page d'un article et la demande de l'article complet. |
| `app/src/Controller/ImageController.php` | Le relais d'images et d'icônes, sur le modèle d'`AvatarController`. |
| `app/src/Twig/Components/ArticleList.php` | Live Component des listes : page par clé, états vides, PDS muet, action `refresh`, écoute du compte. |
| `app/src/Twig/Components/ArticleReader.php` | Live Component du corps d'un article : contenu, état de l'article complet, écoute du compte. |
| `app/templates/components/ArticleList.html.twig` | Lignes façon Miniflux, pagination, « Actualiser ». |
| `app/templates/components/ArticleReader.html.twig` | Corps nettoyé, bouton et messages de l'article complet. |
| `app/templates/subscriptions/index.html.twig` | « Abonnements », repris de `feeds/index.html.twig`. |
| `app/templates/article/show.html.twig` | En-tête d'un article, « Précédent », « Suivant », « Lire l'original ». |
| `app/templates/image/neutral_icon.svg.twig` | L'icône neutre d'un flux. |
| `app/assets/controllers/relative_date_controller.js` | Date relative par `Intl.RelativeTimeFormat`, date exacte dans le fuseau du navigateur en `title`. |
| `app/config/packages/html_sanitizer.yaml` | Le nettoyeur `article`. |
| `app/config/packages/scheduler.yaml` | Ajouté par la recette, si elle en pose un. |
| `app/tests/Unit/Feed/FeedEntriesTest.php` | Entrées RSS et Atom, dates, identité, contenus. |
| `app/tests/Unit/Feed/FeedFetcherTest.php` | 304, 404, redirection permanente et temporaire, échéance. |
| `app/tests/Integration/Article/ArticleContentTest.php` | Scripts et formulaires retirés, liens, images relayées, vidéos gardées ou remplacées (intégration : le nettoyeur est configuré en YAML). |
| `app/tests/Unit/Article/ArticleTextTest.php` | Titre de repli, temps de lecture. |
| `app/tests/Integration/Article/ArticleBodiesTest.php` | Création du fichier, version de schéma, réécriture, fichier absent. |
| `app/tests/Integration/Feed/RefreshFeedHandlerTest.php` | Passage nominal, article republié ou modifié, dates absentes et futures, pannes et espacement, règle des 5 minutes, redirection. |
| `app/tests/Integration/Feed/RefreshDueFeedsTest.php` | Flux dus, règle des 30 jours, purge de l'index. |
| `app/tests/Integration/Subscription/FollowedFeedsTest.php` | Mise en accord avec le PDS, lecture immédiate, visite notée. |
| `app/tests/Integration/Repository/ArticleRepositoryTest.php` | Pages par clé, voisins, cloisonnement par compte. |
| `app/tests/Functional/ArticlesTest.php` | « Articles », page d'un flux, pagination, états vides, PDS muet, 404 d'un flux non suivi. |
| `app/tests/Functional/ArticleTest.php` | Page d'un article, « Précédent » et « Suivant », 404 hors abonnement, article complet et sa limite. |
| `app/tests/Functional/ImageRelayTest.php` | Signature exigée, types refusés, image neutre, limite. |
| `app/tests/Functional/SubscriptionsTest.php` | Marque de panne, lien vers la page du flux. |
| `app/tests/E2E/ArticlesBrowserTest.php` | Lecture de bout en bout, « Actualiser », aucun hôte tiers contacté, téléphone. |
| `app/src/Feed/RssItem.php`, `AtomEntry.php`, `EntryNode.php`, `FetchedDocument.php`, `Validators.php`, `FeedFailure.php`, `FailingFeed.php` | Lecture des entrées, réponse d'une récupération et ses validateurs, raisons de panne (découpage imposé par les seuils de Mago). |
| `app/src/Feed/Refresh/FeedReader.php`, `ArticleRecorder.php`, `EntryRow.php`, `Reading.php`, `Readings.php` | Une lecture découpée (lecture, enregistrement, ligne d'un article) et l'envoi des lectures en file. |
| `app/src/Feed/Icon/SiteIcon.php` | L'icône annoncée par la page du site, à défaut `/favicon.ico`. |
| `app/src/Article/ArticleBody.php`, `ArticleLine.php`, `FeedOfLine.php`, `ArticlePage.php`, `ListCursor.php`, `ReadableArticle.php`, `Content/ContentDom.php`, `Content/VideoPlayers.php` | Modèle des listes et de la page d'un article, préparation du contenu avant le nettoyeur. |
| `app/src/Article/Full/FullState.php`, `FullArticle.php`, `FullArticles.php` | État de l'article complet et demande (limite, file, écoute). |
| `app/src/Mercure/AccountHub.php`, `AccountListening.php`, `AccountListener.php`, `Listening.php` | Annonce sur le sujet du compte et fenêtre d'écoute, à la place de `PendingImport`. |
| `app/src/Subscription/FollowedFeed.php` | Le flux suivi qu'affiche la page d'un flux. |
| `app/src/Twig/Components/FeedIcon.php`, `app/templates/components/FeedIcon.html.twig` | L'icône d'un flux, relayée, ou neutre. |
| `app/templates/feeds/show.html.twig` | La page d'un flux. |
| `app/tests/Unit/Feed/EntryDateTest.php`, `app/tests/Integration/Feed/FeedStateTest.php`, `app/tests/Functional/FeedPageTest.php`, `FullArticleTest.php`, `RefreshTest.php`, `ListeningTest.php` | Tests découpés pour la limite de méthodes de Mago, article complet, « Actualiser », écoute. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/composer.json`, `app/composer.lock`, `app/symfony.lock` | Ajouter `symfony/scheduler`, `symfony/uid`, `symfony/html-sanitizer`, `fivefilters/readability.php`. |
| `infra/packages/app.nix` | `vendorHash` réécrit par le script `nix-hashes` de Composer. |
| `app/config/packages/messenger.yaml` | Transports `feeds_now` et `feeds`, routage des nouveaux messages, `sync://` en test. |
| `app/config/packages/rate_limiter.yaml` | Limites `full_articles` et `images`. |
| `app/config/services.yaml` | `image.client`. Les hôtes vidéo vivent dans `html_sanitizer.yaml`, `ARTICLES_DIR` est lié par `#[Autowire(env:)]`. |
| `app/.env` | `ARTICLES_DIR`, qui nomme l'environnement : `.env.test` n'a rien à ajouter. |
| `castor.php` | Le worker de `castor start` consomme `async feeds_now scheduler_default feeds`, relancé après un plantage ou une modification de `src/` ou `config/`. |
| `.castor/qa.php` | Dossier d'articles propre à la suite e2e ; le dossier se crée à la première écriture, `app/Makefile` n'a pas de cible. |
| `infra/packages/docker-image-prod.nix` | Même commande du worker, `ARTICLES_DIR` sous `/data`. |
| `app/src/Entity/Account.php`, `app/src/Repository/AccountRepository.php` | `lastSeenAt` et son écriture au plus une fois par heure. |
| `app/src/Feed/Feed.php`, `app/src/Feed/FeedDocument.php` | Les entrées d'un flux, en plus du titre et du site. |
| `app/src/Feed/FeedLocator.php` | Déléguer la récupération à `FeedFetcher`, comportement inchangé. |
| `app/src/Controller/FeedsController.php` | `/feeds` devient « Articles » ; ajouter `/feeds/{key}` ; retirer la réapprobation. |
| `app/src/Controller/FeedsPage.php` | Supprimé, remplacé par `SubscriptionsPage`. |
| `app/src/Controller/SubscribeController.php` | Routes sous `/subscriptions`, retour sur « Abonnements », lecture immédiate du flux suivi. |
| `app/src/Twig/Components/FeedList.php`, `app/templates/components/FeedList.html.twig` | Marque de panne, titre en lien vers la page du flux, mise en accord de l'index après désabonnement et « Annuler ». |
| `app/src/Subscription/Import/ImportFromSkyreaderHandler.php` | Après un import, mettre l'index en accord et demander la lecture des flux importés. |
| `app/src/Subscription/Import/PendingImport.php` | Devient la fenêtre d'écoute du compte, ouverte aussi par une lecture immédiate, « Actualiser » et l'article complet. |
| `app/assets/controllers/import_listener_controller.js` | Renommé en écoute du compte : rendus regroupés, signal de fin. |
| `app/templates/feeds/index.html.twig` | « Articles » : titre, accès à « Abonnements », `ArticleList`. |
| `app/templates/feeds/choose.html.twig`, `app/templates/feeds/_reauthorize.html.twig` | Déplacés sous `subscriptions/`, routes renommées. |
| `app/templates/site.html.twig` | Largeur de la colonne réglable par page. |
| `app/translations/messages+intl-icu.en.yaml`, `app/translations/messages+intl-icu.fr.yaml` | Clés `articles.*`, `article.*`, `subscriptions.*` ; clés `feeds.*` déplacées ; messages qui citent « Mes flux ». |
| `app/tests/Fake/FakeWeb.php` | Flux avec entrées datées, pages d'article, images, icônes. |
| `app/tests/E2E/BrowsesMyFeeds.php`, tests fonctionnels de l'abonnement | Adresses et libellés d'« Abonnements ». |
| `AGENTS.md` | Worker et ses files, `ARTICLES_DIR`, règles du domaine de la lecture. |
| `forge/story/005-f-lecture-chronologique/pitch.md` | Règles 23, 25 à 28 et 30, critères liés, questions ouvertes tranchées. |

## Hors scope

- **Lectures HTTP concurrentes** : les flux sont lus un par un. À reprendre si un passage horaire approche l'heure.
- **Cache disque des images** : le relais ne garde rien, le navigateur met en cache.
- **Purge des articles et des fichiers de flux sans lecteur** : rien n'est effacé (règle 10).
- **Fusion de deux flux de même contenu** : après une redirection permanente, un compte abonné à la nouvelle adresse crée un second flux, lu à part.
- **Annonce des relectures horaires aux pages ouvertes** : seules les relectures demandées par un utilisateur publient sur Mercure.
- **Réécriture de `forge/stack.md`** : laissée à `/forge:sync`.

## Impacts transverses

- **Cloisonnement des données** : `account_feed` filtre toute requête d'articles par compte. La page d'un flux et d'un article répond 404 hors de cet index. Le relais d'images exige une session et une adresse signée.
- **Déclinaisons / thèmes** : non. Une largeur de colonne par page dans `site.html.twig`.
- **Traduction / i18n** : clés ICU dans les deux fichiers `messages+intl-icu.*.yaml`. Les dates relatives viennent de l'`Intl` du navigateur, dans la langue du document. Le lien « Voir la vidéo » est traduit au nettoyage.
- **API / exposition externe** : non. Nouveau trafic sortant vers les sites (flux, pages d'article, page du site pour l'icône, images), toujours par des clients qui refusent le réseau privé.
- **Droits d'accès** : `access_control` réserve déjà toute nouvelle route. Lire ne demande pas `canWrite`.
- **Emails / notifications** : non.
- **Migration de données** : création de trois tables et d'une colonne vide, sans reprise. Les fichiers des corps se créent à l'usage.
- **Comportement par défaut** : un compte sans abonnement voit l'état vide d'« Articles ». Sans worker (`castor docker:up`), aucun flux n'est lu.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/Feed/FeedDocument.php`, `FeedEntry.php`, `EntryDate.php` | unit | Entrées RSS 2.0 et Atom 1.0, `content:encoded` et `summary`, identité par `guid`, lien ou contenu, dates RFC 822 et RFC 3339, date illisible. |
| `app/src/Feed/FeedFetcher.php` | unit | 200, 304, 404 et 410, autre refus, redirection permanente (adresse gardée) et temporaire, échéance, réponse trop grande. `FeedLocator*Test` reste vert sans changement. |
| `app/src/Article/ArticleContent.php` | unit | Script, formulaire et gestionnaire d'événement retirés ; liens en nouvel onglet ; image réécrite vers une adresse signée ; `srcset` retiré ; cadre YouTube réécrit vers le domaine sans cookie, cadre Vimeo gardé, autre cadre et balise vidéo remplacés par un lien ; corps de 1 Mio non tronqué. |
| `app/src/Article/ArticleText.php` | unit | Titre de repli coupé entre deux mots, temps de lecture, corps sans texte. |
| `app/src/Article/ArticleBodies.php` | integration | Fichier créé à la première écriture, `user_version`, corps réécrit, lecture d'un fichier absent. |
| `app/src/Feed/Refresh/RefreshFeedHandler.php` | integration | Articles créés ; republication sans doublon ; modification sans changement de place ; date absente ou future ; trois raisons de panne, espacement, retour à la normale ; flux lu il y a moins de 5 minutes non relu ; redirection permanente ; annonce sur `FakeHub`. |
| `app/src/Feed/Refresh/RefreshDueFeedsHandler.php` | integration | Seuls les flux dus avec un lecteur actif sont mis en file ; un flux réservé n'est pas remis en file ; purge de l'index après 30 jours. |
| `app/src/Subscription/FollowedFeeds.php` | integration | Lignes ajoutées et retirées selon le PDS, titre du compte, visite notée au plus une fois par heure, lecture immédiate d'un flux jamais lu ou en retard. |
| `app/src/Repository/ArticleRepository.php` | integration | Pages de 50 sans trou ni doublon quand un article arrive, « Plus récents », voisins dans la liste de tous les flux et d'un flux, aucun article d'un flux non suivi. |
| `app/src/Controller/FeedsController.php`, `ArticleList` | functional | « Articles » après la connexion, page d'un flux, 404 d'un flux non suivi, états vides, PDS muet, compte sans droit d'écriture, « Actualiser ». |
| `app/src/Controller/ArticleController.php`, `ArticleReader` | functional | Contenu nettoyé, « Précédent » et « Suivant » selon la liste d'origine, 404 hors abonnement et après désabonnement, article complet demandé, récupéré, échoué, vu par un second compte, limite de 30 par minute. |
| `app/src/Controller/ImageController.php` | functional | Adresse non signée refusée, type non image refusé, icône neutre en repli, limite, en-têtes. |
| `app/src/Controller/SubscriptionsController.php`, `SubscribeController.php`, `FeedList` | functional | Tests existants de l'abonnement sur les nouvelles routes, articles lus après un abonnement, marque de panne, lien vers la page du flux. |
| `app/src/Subscription/Import/ImportFromSkyreaderHandler.php` | integration | Après un import, les flux importés sont lus et annoncés. |
| Parcours complet | E2E | Connexion, « Articles », abonnement depuis « Abonnements », article, « Suivant », « Actualiser » avec `FakeMercureStream`, aucun hôte tiers contacté par le navigateur, fenêtre de téléphone. |

**Hors scope tests** :

- Pas de test du Schedule lui-même : `RefreshDueFeeds` est testé par son handler, et le battement est une ligne de configuration du composant.
- Pas de test de l'ordre des transports du worker : vérifié à la main avec `castor start`, comme le mode worker aujourd'hui (`forge/stack.md`).
- Pas de test de la qualité d'extraction de Readability : seul le contrat de `ArticleExtractor` est testé, sur une page d'article simple et une page sans texte.
- Pas de test de charge : les plans `EXPLAIN` de l'étape 8 en tiennent lieu.

## Ordre d'exécution

1. [x] **Dépendances, files et battement**
   - Objectif : les quatre paquets installés ; transports `feeds_now` et `feeds` ; Schedule vide de logique ; le worker de `castor start` et de l'image consomme les quatre transports.
   - Fichiers : `app/composer.*`, `app/symfony.lock`, `infra/packages/app.nix`, `app/config/packages/messenger.yaml`, `app/config/packages/scheduler.yaml`, `app/src/Feed/Refresh/FeedSchedule.php`, `RefreshDueFeeds.php`, `castor.php`, `infra/packages/docker-image-prod.nix`.
   - Vérification : `nix develop -c castor qa` ; `bin/console debug:scheduler` liste le battement ; `castor start` consomme sans erreur.
   - Commitable seule : oui.

2. [x] **Lecture des entrées et récupération conditionnelle**
   - Objectif : `FeedDocument` rend les entrées ; `FeedFetcher` extrait de `FeedLocator`, avec 304 et 404.
   - Fichiers : `app/src/Feed/Feed.php`, `FeedDocument.php`, `FeedEntry.php`, `EntryDate.php`, `FeedFetcher.php`, `Exception/FeedNotFound.php`, `FeedLocator.php`, tests unitaires.
   - Vérification : `castor qa:phpunit`, `FeedLocator*Test` inchangés et verts.
   - Commitable seule : oui.

3. [x] **Modèle et migration**
   - Objectif : `Feed`, `Article`, `AccountFeed`, `Account::lastSeenAt`, leurs repositories, la migration générée par `doctrine:migrations:diff` et relue.
   - Fichiers : `app/src/Entity/*`, `app/src/Repository/*`, `app/src/Migrations/Version*.php`.
   - Vérification : `bin/console doctrine:schema:validate`, migration montante et descendante sur une base jetable, `castor qa`.
   - Commitable seule : oui.

4. [x] **Corps d'articles par flux**
   - Objectif : `ArticleBodies` et `ARTICLES_DIR` dans chaque environnement.
   - Fichiers : `app/src/Article/ArticleBodies.php`, `app/.env`, `app/.env.test`, `app/config/services.yaml`, `.castor/qa.php`, `app/Makefile`, `infra/packages/docker-image-prod.nix`, test d'intégration.
   - Vérification : `castor qa`, les deux suites en parallèle sans dossier partagé.
   - Commitable seule : oui.

5. [x] **Relecture d'un flux**
   - Objectif : `RefreshFeedHandler` écrit corps et lignes, tient l'état du flux (réussite, panne, espacement, redirection), annonce au compte.
   - Fichiers : `app/src/Feed/Refresh/RefreshFeed*.php`, `app/src/Article/ArticleText.php`, `FeedRepository`, `ArticleRepository`, `FakeWeb`, tests d'intégration.
   - Vérification : `castor qa` ; `EXPLAIN QUERY PLAN` de l'upsert consigné dans le message du commit.
   - Commitable seule : oui.

6. [x] **Flux suivis, relecture horaire, lecture immédiate**
   - Objectif : `FollowedFeeds` ; `RefreshDueFeedsHandler` (flux dus, 30 jours, purge) ; lecture immédiate après un abonnement, un import et à l'ouverture.
   - Fichiers : `app/src/Subscription/FollowedFeeds.php`, `RefreshDueFeedsHandler.php`, `AccountFeedRepository`, `AccountRepository`, `SubscribeController.php`, `ImportFromSkyreaderHandler.php`, `FeedList.php`, tests.
   - Vérification : `castor qa` ; `EXPLAIN QUERY PLAN` de la requête des flux dus sur des données représentatives, consigné.
   - Commitable seule : oui.

7. [x] **Page « Abonnements »**
   - Objectif : l'existant de « Mes flux » sous `/subscriptions`, marque de panne, titre en lien. `/feeds` rend provisoirement une page « Articles » vide qui mène à « Abonnements ».
   - Fichiers : `SubscriptionsController.php`, `SubscriptionsPage.php`, `SubscribeController.php`, `FeedsController.php`, templates `subscriptions/`, `FeedList.*`, traductions, tests fonctionnels et e2e existants.
   - Vérification : `castor qa`, parcours à la main sur `http://rssbase.localhost:8000` et `http://fr.rssbase.localhost:8000`.
   - Commitable seule : oui.

8. [x] **« Articles » et page d'un flux**
   - Objectif : `ArticleList`, pagination par clé, états vides, PDS muet, dates relatives, largeur de page.
   - Fichiers : `ArticleList.php`, `ArticleList.html.twig`, `feeds/index.html.twig`, `FeedsController.php`, `ArticleRepository`, `relative_date_controller.js`, `site.html.twig`, traductions, tests.
   - Vérification : `castor qa` ; plans `EXPLAIN QUERY PLAN` des requêtes de liste (tous les flux, un flux, page suivante) sur 300 flux de 2 000 articles et plusieurs comptes, avant et après le choix d'index, consignés ; rendu vérifié en fenêtres de téléphone et de bureau.
   - Commitable seule : oui.

9. [x] **Mise à jour d'elle-même et « Actualiser »**
   - Objectif : fenêtre d'écoute du compte, écoute Stimulus regroupée, action `refresh`, bouton en cours puis remis.
   - Fichiers : `PendingImport.php`, `import_listener_controller.js`, `ArticleList.*`, `FeedList.*`, tests fonctionnels et e2e.
   - Vérification : `castor qa` ; à la main avec `castor start`, un article publié apparaît après « Actualiser » sans rechargement.
   - Commitable seule : oui.

10. [x] **Page d'un article**
    - Objectif : `ArticleContent`, nettoyeur `article`, vidéos, `ArticleController::show`, `ArticleReader`, « Précédent », « Suivant », « Lire l'original », 404 hors abonnement.
    - Fichiers : `ArticleContent.php`, `html_sanitizer.yaml`, `ArticleController.php`, `ArticleReader.*`, `article/show.html.twig`, traductions, tests.
    - Vérification : `castor qa` ; plans `EXPLAIN QUERY PLAN` des voisins consignés.
    - Commitable seule : non, les images restent cassées jusqu'à l'étape 11.

11. [x] **Relais d'images et icônes**
    - Objectif : `ImageController`, `ImageAddress`, `image.client`, limite `images`, `FindFeedIcon`, icône neutre.
    - Fichiers : `ImageController.php`, `ImageAddress.php`, `Feed/Icon/*`, `services.yaml`, `rate_limiter.yaml`, `image/neutral_icon.svg.twig`, tests.
    - Vérification : `castor qa` ; dans le navigateur, aucun hôte tiers hors YouTube et Vimeo.
    - Commitable seule : oui, avec l'étape 10.

12. [x] **Article complet**
    - Objectif : demande, `FetchFullArticleHandler`, `ArticleExtractor`, états, limite `full_articles`, annonce.
    - Fichiers : `Article/Full/*`, `ArticleController.php`, `ArticleReader.*`, `messenger.yaml`, `rate_limiter.yaml`, traductions, tests.
    - Vérification : `castor qa` ; à la main sur un flux à résumés.
    - Commitable seule : oui.

13. [x] **Parcours de bout en bout, QA et documentation**
    - Objectif : `ArticlesBrowserTest`, `AGENTS.md`, nettoyage.
    - Fichiers : `app/tests/E2E/ArticlesBrowserTest.php`, `AGENTS.md`.
    - Vérification : `CI=1 nix develop -c castor qa`.
    - Commitable seule : oui.

## Critères de sortie

- [x] `CI=1 nix develop -c castor qa` est vert : format, lint et analyse de Mago, symfony-lsp, `lint:*`, traductions, suites `default` et `e2e`, `composer audit`.
- [x] `bin/console doctrine:schema:validate` est vert, et la migration descend sans erreur.
- [x] Aucune requête d'articles ne sort d'un repository, et aucune ne lit un article sans passer par `account_feed`.
- [x] Les plans `EXPLAIN QUERY PLAN` des requêtes de liste, des voisins et des flux dus, sur des données représentatives, sont consignés et sans parcours complet de `article`.
- [x] Le corps d'un article n'atteint un template que par `ArticleContent`.
- [x] Le relais refuse toute adresse non signée et toute réponse qui n'est pas une image.
- [x] `castor start` et l'image de production consomment `async feeds_now scheduler_default feeds` avec un seul worker.
- [x] Les tests de l'abonnement et de l'import d'avant la story passent sur les nouvelles routes.
- [x] `nix build .#docker-image-prod` aboutit avec le `vendorHash` à jour.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Un passage horaire dure plus d'une heure (flux lus un par un, 15 s au plus chacun) | faible | Lecture conditionnelle (304), échéance par flux, espacement des pannes ; au-delà, lectures concurrentes (hors scope) |
| Un import attend derrière un flux lent | faible | Priorité des transports : 15 s d'attente au plus ; la fenêtre d'écoute de l'import est de 120 s |
| XSS par le contenu d'un site | moyenne | Un seul point de passage (`ArticleContent`), nettoyeur de Symfony, `allowMediaHosts`, tests des charges classiques |
| Le relais sert à atteindre le réseau interne ou une adresse arbitraire | faible | Adresse signée, session exigée, `NoPrivateNetworkHttpClient`, types et taille bornés, limite par compte |
| Ligne d'`article` sans corps, ou corps sans ligne, après un arrêt du worker | faible | Corps écrit d'abord ; une ligne sans corps affiche l'article sans contenu, avec « Lire l'original » ; le passage suivant répare |
| La requête de liste trie trop de lignes quand un compte suit des centaines de flux | moyenne | `EXPLAIN` à l'étape 8 sur 300 flux ; repli sur un « top 51 par flux » puis fusion |
| `processed_messages` grossit avec les relectures | moyenne | `DisableMonitoringStamp` sur les relectures horaires |
| `account_feed` gardera des abonnements privés en V2 | moyenne | Index reconstructible et purgé après 30 jours d'absence ; à revoir au cadrage de `bascule-public-prive` |
| Readability ou un paquet 8.2 en bêta casse sous PHP 8.6 | faible | Installés et essayés à l'étape 1 ; l'article complet est la dernière étape fonctionnelle, détachable |
| La limite de 15 minutes de Spindle après le changement de `composer.lock` | faible | Aucune extension de PHP ajoutée, donc pas de recompilation ; `castor nix:cache` avant de pousser épargne le téléchargement |
| Le dossier des corps n'est pas sur le volume en production | faible | `ARTICLES_DIR` sous `/data` dans l'image, vérifié après le premier déploiement |

## Questions ouvertes

- **Index et forme de la requête de liste** : (a) index `(feed_id, published_at, article_id)` et jointure sur `account_feed`, (b) index global `(published_at, article_id)` filtré par flux, (c) « top 51 par flux » puis fusion. Recommandé : partir de (a), trancher sur `EXPLAIN` à l'étape 8 avec 300 flux de 2 000 articles. → tranché : (c), 2,4 ms contre 47 ms pour (a) sur 100 flux de 2 000 articles, sans index de plus.
- **Largeur des pages** : la colonne de `site.html.twig` est à `max-w-xl`. Options : (a) liste et article plus larges (`max-w-3xl` et `max-w-2xl`), (b) colonne actuelle gardée. Recommandé : (a), à prototyper dans le navigateur à l'étape 8, HIG d'Apple à l'appui. → tranché : (a), `max-w-3xl` pour les listes et `max-w-2xl` pour l'article.
- **Bornes chiffrées** : 200 entrées par passage, 1 Mio par corps, 10 Mio par image, 600 images par minute et par compte, flux « en retard » après 2 heures sans lecture. Recommandé : ces valeurs au lancement, en constantes nommées, à ajuster à l'usage. → tranché : ces valeurs.
- **Flux jamais lu avec succès** : la marque de panne n'a pas de date de dernière réussite. Options : (a) un libellé sans date, « Ne répond pas », (b) la date du premier essai. Recommandé : (a). Dimension métier : à reporter dans le pitch si (b) est retenu. → tranché : (a), « Ne répond pas ».
- **Échec de l'article complet vu par un autre lecteur** : l'état est partagé, un lecteur qui n'a rien demandé voit donc le message d'échec. Options : (a) l'assumer, (b) ne montrer le message qu'au compte qui a demandé, par la session. Recommandé : (a), le bouton reste disponible pour tous. → tranché : (a).
