# Review — Lire les articles de ses flux par ordre chronologique dans RssBase

> **But** : juger le diff au regard de l'intention — dire si on commite, et ce qui bloque.
> **Registre** : technique
> **Story** : `forge/story/005-f-lecture-chronologique/`
> **Amont** : `plan.md` + `pitch.md`
> **Diff examiné** : branche `feat/lecture-chronologique` contre `main`, 17 commits, 155 fichiers (~9 500 lignes, dont `composer.lock`, `reference.php` et `schema.json` générés)

## Synthèse

- **Bloquants restants** : 0 / 2
- **Importants restants** : 2 / 3 (arbitrés)
- **Mineurs restants** : 3 / 8
- **Statut** : **PRÊT À COMMITER SOUS RÉSERVE** — deux importants arbitrés par l'utilisateur et laissés en dette : l'analyse HTML des entrées inchangées à chaque relecture, et le parallélisme du relais d'images (sa durée seule est bornée, à 4 s).

`/forge:sync`, puis `/forge:commit`.

## Bloquants

- [x] **[BUG] « Articles » reste sur « Actualisation… » jusqu'au rechargement après la plupart des connexions** — `app/src/Subscription/FollowedFeeds.php:93-104`, `app/src/Twig/Components/ArticleList.php:79-89` — `waitsForReadings` compte tout flux lu avant l'ouverture de la fenêtre moins 5 minutes, même si aucune lecture n'a été demandée pour lui. La connexion ouvre la fenêtre (import), `of()` ne met en file que les flux en retard de 2 h : un flux lu par le battement il y a 30 minutes est « attendu » sans qu'aucune annonce ne vienne. Le jeton expire, le flux Mercure se ferme, la liste ne se rend plus. Les tests en `sync://` le masquent. Action : ne compter que les lectures réellement demandées (horodatage de demande sur le flux), et rendre la liste une dernière fois à la fin de la fenêtre. Corrigé : `feed.requested_at` (migration `Version20261125084635`), la page n'attend que les lectures demandées et se rend une dernière fois en fin de fenêtre ; `ListeningTest` échoue sur le code d'avant.
- [x] **[BUG] Les flux importés de Skyreader n'apparaissent pas dans « Articles » sans rechargement** — `app/src/Twig/Components/ArticleList.php:79-89` — à la première connexion, l'index est vide quand la page s'affiche, `waitsForReadings` répond non, la page n'écoute pas : l'import et les lectures du worker s'annoncent à une page qui n'est pas abonnée. Critère d'acceptation du pitch non tenu. Action : écouter tant que la fenêtre est ouverte et que le compte n'a encore aucun flux dans l'index. Corrigé : la page écoute tant que la fenêtre est ouverte et que l'index du compte est vide ; prouvé par `ListeningTest`.

## Importants

- [x] **[PERF] Une lecture en attente est remise en file à chaque rendu, en boucle avec les annonces** — `app/src/Subscription/FollowedFeeds.php:53-56`, `app/src/Feed/Refresh/Readings.php:36-39`, `app/src/Feed/Refresh/RefreshFeedHandler.php:39-40` — rien ne marque un flux déjà demandé : chaque rendu de `FeedList` (relancé par chaque annonce Mercure) remet les mêmes flux en file, ~N²/2 messages après un import de N flux, et un compte de milliers d'abonnements lents affame `feeds_now` pour tous. « Actualiser » n'a ni limite ni déduplication. Action : réserver les flux demandés (même horodatage que le bloquant 1, réservation atomique comme `takeDue`), et ignorer « Actualiser » tant qu'une attente est en cours. Corrigé : réservation atomique (`UPDATE … RETURNING`) dans `AccountFeedRepository::takeUnreadSince`, effacée par `FeedRepository::endReading` ; « Actualiser » ne fait rien pendant une attente.
- [ ] **[PERF] Chaque relecture analyse le HTML des 200 entrées, même inchangées** (arbitré : laissé en dette) — `app/src/Feed/Refresh/EntryRow.php:36-38`, `app/src/Repository/ArticleRepository.php` — le temps de lecture et le titre de repli parsent jusqu'à 1 Mio par entrée à chaque relecture non 304, puis 200 upserts sans effet. Action : ne calculer le texte que pour les entrées nouvelles ou dont l'empreinte change.
- [ ] **[SECU] Le relais d'images peut occuper tous les workers de FrankenPHP** (arbitré : durée bornée à 4 s, parallélisme non borné) — `app/src/Controller/ImageController.php:80-96` — un flux piégé de centaines d'images servies lentement (un octet toutes les 4 s, sous le délai d'inactivité de 5 s) tient chaque requête jusqu'à 10 s ; la limite de 600 par minute et par DID laisse ~100 requêtes simultanées, et un PDS auto-hébergé fabrique autant de DID que voulu. Même forme, plus petite, que `feed_lookups` et les avatars existants. Action : borner la durée (3 à 5 s) et le nombre de relais simultanés, ou arbitrer le risque.

## Mineurs

- [x] **[ROBUSTESSE] Un second lecteur qui demande un article complet déjà en cours attend sans fin** — `app/src/Article/Full/FullArticles.php:40-44` — l'annonce ne va qu'au premier demandeur. Résolu par le rendu de fin de fenêtre du bloquant 1. Corrigé par le rendu de fin de fenêtre.
- [x] **[BUG] `connect()` du contrôleur d'écoute peut ouvrir un EventSource après `disconnect()`** — `app/assets/controllers/account_listener_controller.js:13-25` — `getComponent` est asynchrone ; un élément retiré entre-temps laisse un flux ouvert. Revérifier l'état après l'`await`. Corrigé.
- [x] **[A11Y] Le titre d'un article dans la liste est une cible de ~32 px** — `app/templates/components/ArticleList.html.twig:45` — passer à `min-h-11`. Corrigé.
- [x] **[I18N] Pluriel aux deux variantes identiques** — `app/translations/messages+intl-icu.*.yaml` (`articles.reading_time`) — `'{minutes, number} min read'` suffit. Corrigé.
- [x] **[PERF] Chaque ouverture de page écrit l'index même sans changement** — `app/src/Repository/AccountFeedRepository.php:follow`, `FeedRepository::addMissing` — ~2N instructions d'écriture et le verrou d'écriture SQLite à chaque visite ; écrire seulement la différence. Corrigé : l'index est lu d'abord, seules les différences sont écrites.
- [ ] **[SECU] Le premier abonné fixe le schéma http d'un flux pour tous** — `app/src/Repository/FeedRepository.php:41` — la clé ignore le schéma ; passer l'adresse en https quand un abonné la donne en https.
- [ ] **[TEST] Critères à second compte non prouvés** — `app/tests/Integration/Repository/ArticleRepositoryTest.php`, `app/tests/Functional/FullArticleTest.php:39` — « un abonné tardif voit les articles déjà récupérés » et « un second lecteur voit l'article complet » sont testés avec un seul compte ; ajouter un second DID.
- [ ] **[STYLE] Getters d'entités sans appelant** — `app/src/Entity/Article.php`, `AccountFeed.php`, `Feed.php` — les lignes sont lues et écrites en SQL ; Mago signale une propriété écrite jamais lue si on les retire, à arbitrer.

## Points positifs

- **Un seul passage du contenu au HTML** : `ArticleContent` résout les adresses, relaie les images, ne garde que YouTube et Vimeo en cadre sandboxé ; la relecture sécurité n'y trouve ni XSS ni contournement.
- **Relais signé** : `UriSigner` trie et décode les paramètres, tout paramètre ajouté casse la signature, et `NoPrivateNetworkHttpClient` revérifie chaque redirection.
- **Requête de liste mesurée** : « 51 premiers par flux puis fusion » choisie sur `EXPLAIN` et chronométrage (8 ms pour 400 000 articles et 100 flux par compte, selon la relecture), sans index de plus.
- **Cloisonnement** : toutes les lectures d'articles passent par `account_feed` et le DID de la session ; aucune `LiveProp` n'est modifiable par le navigateur.
- **Migration et configuration** : migration générée et réversible, chaque option posée diffère de sa valeur par défaut, traductions complètes en deux langues.

## Hors review (à vérifier en environnement réel)

- Le worker de `castor start` et de l'image consomme bien `async feeds_now scheduler_default feeds` ; les annonces Mercure arrivent à une page ouverte (les tests tournent en `sync://`).
- `ARTICLES_DIR` sous `/data` après le premier déploiement, et ouverture en lecture seule des fichiers WAL par le serveur web (utilisateur 1000).
- `castor stop` attend sans fin tant qu'un onglet garde ses flux Mercure ou de rechargement à chaud ouverts (pas de `grace_period` dans le `Caddyfile`) : défaut antérieur à la story.
