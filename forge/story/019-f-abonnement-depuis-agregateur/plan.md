# Plan technique — Les lignes d'un agrégateur proposent de s'abonner au site qu'elles relaient

> **But** : figer le comment du bouton « S'abonner » des lignes d'agrégateur : où se cherchent et se gardent les flux annoncés, à quelle priorité, comment la ligne décide d'afficher le bouton, ce que font le clic et « Annuler », et dans quel ordre le livrer.
> **Story** : `forge/story/019-f-abonnement-depuis-agregateur/`
> **Amont** : `pitch.md`

## Approche retenue

Les flux annoncés sont un fait public de l'article, le même pour tous ses lecteurs. Le worker les cherche après la lecture du flux, et ils sont gardés dans une colonne JSON de `article`, `announced_feeds`. La colonne vaut null tant que l'article n'a pas été cherché, et `[]` quand rien n'a été trouvé. Sinon, elle tient la liste des flux, adresse et titre, dans l'ordre de la page, 20 au plus. La page cherchée est l'adresse que montre la ligne à un lecteur qui range le flux dans « aggregator » : la cible (`target_url`), sinon l'adresse de l'entrée. On ne la cherche que si elle sort du site du flux (`leaves_site = 1` ou une cible). `FeedPage::candidates` lit les flux annoncés de la page, que `FeedFetcher::fetchEach` lit par le client borné des flux, 6 à la fois, 15 secondes chacune. Quand la page n'annonce aucun flux, ou ne répond pas, la colonne reçoit les flux de la page d'accueil du site, résolus au moment de la recherche. La page d'accueil se lit une fois pour son icône et pour ses flux : `FindSiteIconHandler` garde les deux dans le pool `cache.site_icons`, 30 jours. Un site dont le cache n'a que l'icône, d'avant la livraison, est relu au premier article qui a besoin de ses flux. Deux copies d'un même article, chez Hacker News et chez un canal qui le relaie, reprennent le résultat l'une de l'autre par la clé de l'adresse cherchée (`address_key` ou `target_key`, indexées), sans lire la page deux fois.

La recherche passe par un message par flux, `SearchAnnouncedFeeds`, sur un nouveau transport `pages`, que le worker prend en dernier, après `imports`. Une recherche ne retarde ainsi jamais une lecture, même pendant le rattrapage de la livraison. `ReadingResult::catchUp`, appelé après chaque lecture, réussie ou non, envoie le message quand le flux est rangé dans « aggregator » par au moins un compte (`AccountFeedCategoryRepository::hasFeedIn`) et qu'il a un article des 30 derniers jours à chercher. Le même mécanisme couvre les nouveaux articles, le rattrapage à la livraison et le flux qui entre dans la catégorie (règle 8). Le handler relit les articles à chercher au moment où il tourne, 60 au plus, du plus récent au plus ancien. Il écrit leurs colonnes, puis renvoie le message s'il en reste. Un message en double ne trouve rien à faire.

La ligne reçoit `announced_feeds` par un fragment de `ReadsArticleLines`, comme `target()` : la colonne n'est renvoyée que si le compte range le flux suivi de la ligne dans « aggregator ». Les cinq requêtes des lignes le sélectionnent. Un service appliqué à chaque page de lignes, dans `ArticleList` et `HistoryList`, garde la proposition d'une ligne seulement si :

- la ligne nomme un autre site (`ArticleLine::linkedSite()`) ;
- elle a des flux trouvés ;
- la session peut écrire (`AtProtoUser::canWrite`) ;
- le compte ne suit ni un des flux trouvés (clé d'enregistrement), ni un flux dont le site contient l'adresse de la ligne (règle 10).

Ce service lit les flux suivis du compte (`record_key`, `site_url`, `url`, par `account_feed`) une seule fois par rendu, et seulement quand une ligne de la page a des flux trouvés. La comparaison des sites se fait en PHP : même hôte, « www. » ignoré, et un chemin de site qui préfixe celui de l'adresse segment par segment (`/blog` contient `/blog/x`, pas `/blog-old/x`).

Le clic est une action Live, dans un trait partagé par `ArticleList` et `HistoryList`, comme `ShelvesArticles`. L'action relit l'article pour le compte, avec le même fragment : l'adresse ne vient jamais de la requête. Elle refait le test de la règle 10 et consomme le limiteur `feed_lookups`. S'il y a un seul flux, `FeedLocator::open` le vérifie, `Subscriptions::subscribe(..., Visibility::Private)` l'écrit, et `FollowedFeeds::of` remet l'index à jour, ce qui lance la première lecture du flux. Le message « Abonné en privé à {titre} » s'affiche ensuite dans la zone `role="status"` de la liste, avec « Annuler » pendant 8 secondes, sur le modèle du message de `marked` (contrôleur `dismiss`, focus rendu au bouton de la ligne). Le flux suivi est gardé dans une LiveProp non écrivable, que Live signe : « Annuler » ne peut désabonner que de ce flux, par `Subscriptions::unsubscribe` et `FollowedFeeds::of`. S'il y a plusieurs flux, l'action redirige vers une page GET de l'article, qui rend `subscriptions/choose.html.twig` avec les flux relus en base, `private` et `from`. `subscriptions_choose` ramène alors à la liste que `from` nomme, par `ArticleLists`, jamais vers une adresse libre. Les erreurs à l'ouverture du flux (`FeedTooLarge`, `FeedUnreachable`, `NoFeedFound`, limiteur) et à l'écriture (`WriteRefused`, `SpaceRefused`, `AccountNotFound`, `ProviderUnreachable`, flux déjà suivi) s'affichent dans la même zone, avec les clés `subscriptions.error.*` du formulaire. Une approbation qui manque (`PrivateUnavailable`, `LibraryState::NotGranted`) garde le brouillon (`SubscriptionDraft::keep`, adresse du flux, privé), et le message porte le bouton « Approuver de nouveau » (`subscriptions_reauthorize`), qui ramène au formulaire d'« Abonnements » rempli.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Une table clé d'adresse → flux, partagée par les copies | Une jointure de plus dans les cinq requêtes des lignes, et une purge à écrire pour les clés qu'aucun article ne tient plus : les adresses d'articles d'un flux privé oublié y resteraient. La colonne meurt avec l'article. |
| Les flux trouvés dans le cache, comme les icônes | Le cache peut être vidé, chaque rendu ferait jusqu'à 50 lectures de cache de plus, et le bouton disparaîtrait des lignes de plus de 30 jours. |
| Recherche sur le transport `feeds`, comme les icônes | Le rattrapage de la livraison, des centaines de pages, passerait entre les lectures horaires et les retarderait. |
| Un message par article, comme `FindSiteIcon` | Des milliers de messages au rattrapage, sans lectures en parallèle. Un message par flux lit 6 pages à la fois. |
| Règle 10 en SQL | Un préfixe d'adresse avec « www. » ignoré et des segments de chemin s'écrit mal en SQLite, et se calculerait pour chaque ligne même sans flux trouvé. |
| Relire la page de l'article au clic (`FeedLocator::locate`) | Une lecture de page de plus pendant l'action, et un résultat qui peut différer de ce que le bouton promettait. Les flux gardés et `FeedLocator::open`, qui vérifie le flux lui-même, suffisent. |
| Un formulaire POST vers un contrôleur qui redirige vers la liste | La liste perdrait sa position de défilement et son curseur de page. Seul le cas de plusieurs flux quitte la liste, par la page « Choisissez un flux » de la règle 13. |
| Recherche à l'affichage | Le premier rendu d'une liste lirait des pages de sites tiers. |

## Modèle de données

### Modification de `Article`

`app/src/Entity/Article.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `announcedFeeds` | JSON (`announced_feeds`) | oui | null : pas encore cherché ; `[]` : cherché, aucun flux annoncé par la page de l'article ni par la page d'accueil de son site ; sinon une liste de `{url, title}`, adresses absolues http ou https, dans l'ordre de la page, 20 au plus. Contenu public du site, le même pour tous les lecteurs. Effacé avec l'article, donc avec le flux privé oublié (`ForgottenFeeds`). |

Aucun index : la sélection des articles à chercher passe par `idx_article_feed_published` (flux, date de publication) sur 30 jours, et la reprise d'une copie par `idx_article_address_key` et `idx_article_target_key`. La migration est écrite à la main, avec un seul `ALTER TABLE article ADD COLUMN`, sans copie de la table : la diff de DBAL reconstruirait `article` sans le `WHERE` de son index partiel `idx_article_target_key`. `down()` retire la colonne. Aucune reprise dans la migration : le rattrapage passe par les lectures suivantes (règle 8).

Le cache `cache.site_icons` garde, par origine, l'icône et les flux annoncés par la page d'accueil. Un élément d'avant la livraison, l'icône seule, est lu comme un site dont les flux ne sont pas connus.

## Périmètre

- `app/src/Entity/Article.php`, `app/src/Migrations/` : la colonne et sa migration écrite à la main.
- `app/config/packages/messenger.yaml` : le transport `pages` (même base des workers, `queue_name: pages`, sans nouvel essai), sa route, le commentaire de tête de l'ordre de consommation, et `sync://` dans `when@test` comme les autres.
- `castor.php`, `infra/packages/docker-image-prod.nix` : `messenger:consume async feeds_now scheduler_default feeds imports pages`.
- `app/src/Feed/Icon/SiteIcons.php`, `FindSiteIconHandler.php`, `SiteIcon.php` : une lecture de la page d'accueil donne l'icône et les flux annoncés, gardés ensemble.
- Nouvel espace pour la recherche (nom laissé à l'implémentation, par exemple `app/src/Feed/Announced/`) : le message `SearchAnnouncedFeeds`, son handler, la résolution page de l'article, puis page d'accueil, puis copie, et l'écriture par lots.
- `app/src/Feed/Refresh/ReadingResult.php` : `catchUp()` envoie le message pour un flux en « aggregator » qui a des articles à chercher.
- `app/src/Repository/` : la sélection des articles à chercher et l'écriture de leurs colonnes, le fragment de `ReadsArticleLines`, les requêtes des lignes qui sélectionnent déjà `target()` (`ArticleRepository` pour la page d'un flux, `UnreadArticleRepository` pour « Articles » et la liste d'une catégorie, `ShelvedArticleRepository`, `ReadArticleRepository`), la relecture d'un article pour l'action, et les flux suivis d'un compte pour la règle 10.
- `app/src/Article/ArticleLine.php` : les flux trouvés et la proposition retenue.
- Un service de la règle 10, appliqué aux pages de lignes de `ArticleList` et `HistoryList`.
- `app/src/Twig/Components/` : un trait des actions « S'abonner » et « Annuler », pour `ArticleList` et `HistoryList`, et la LiveProp du message.
- `app/templates/article/_line.html.twig` : le bouton en tête de la ligne du bas, nommé « S'abonner à {site} » pour un lecteur d'écran et dans son infobulle, avec un id pour le focus après « Annuler ».
- `app/templates/components/ArticleList.html.twig`, `HistoryList.html.twig` : le message, « Annuler » et le bouton « Approuver de nouveau » dans la zone `role="status"`.
- `app/src/Controller/` : la page GET « Choisissez un flux » d'un article, et le retour par `from` de `SubscribeController::choose` et `FollowFeed`.
- `app/translations/messages+intl-icu.{fr,en}.yaml` : `S'abonner à {site}` et `Abonné en privé à {title}` ; « S'abonner » et « Annuler » existent déjà.
- `AGENTS.md` : la règle du domaine (flux annoncés, recherche, bouton) et le transport `pages` dans les deux listes du worker. `forge/glossaire.md` à l'entrée « S'abonner », par `/forge:glossary`.

## Hors scope

- **Compteur dédié aux recherches** : `http.client.request` compte déjà les lectures de pages par client. Un compteur `article.announced_feeds` par résultat viendra si le suivi le demande.
- **Nouvelle recherche d'une page d'article déjà cherchée** : un article garde son résultat. Seule la page d'accueil, par le cache, est relue au plus tous les 30 jours.
- **Index de plus** : seulement si les EXPLAIN de l'étape 4 ou 5 montrent un parcours coûteux sur `data_bench.db`.
- **Page de l'article** : le bouton n'est que sur la ligne (hors scope du pitch).
- **Adresses devinées (`/feed`, `/rss.xml`)** : seuls les flux annoncés comptent, contrairement à `App\Feed\NewAddress\SiteAddresses`.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| Règle 10 (site qui contient l'adresse) | unit | Même hôte, « www. » ignoré des deux côtés ; chemin préfixe segment par segment (`/blog` contient `/blog/x`, pas `/blog-old/x`) ; site à la racine ; http et https du même hôte ; hôte international ; flux sans `site_url` pris par l'hôte de son adresse ; flux trouvé déjà suivi par sa clé. |
| Recherche des flux annoncés | intégration | Sur `FakeWeb::page` : une page d'article qui annonce un flux, puis plusieurs dans l'ordre et 20 au plus ; une page sans flux qui prend ceux de la page d'accueil ; une page qui ne répond pas, puis aussi sa page d'accueil, qui donne `[]` ; une copie qui reprend le résultat sans lecture ; seuls les flux en « aggregator » pour un compte envoient le message ; les articles de plus de 30 jours et ceux qui restent sur le site du flux ne sont pas cherchés ; 60 par message, puis un nouvel envoi ; `FindSiteIconHandler` garde l'icône et les flux ; un élément du cache d'avant la livraison relit la page d'accueil ; la colonne disparaît avec le flux privé oublié (`ForgottenFeedsTest`). |
| Requêtes des lignes, de la sélection, des flux suivis | intégration (EXPLAIN) | Sur `data_bench.db` (`castor bench:database`, son lecteur à 650 flux et sa catégorie « aggregator ») : plans et durées des cinq requêtes des lignes avant et après le fragment, sélection des articles à chercher par `idx_article_feed_published`, reprise d'une copie par les index de clé, flux suivis du compte par `account_feed`. |
| `/`, `/categories/{name}`, `/feeds/{key}`, `/history`, `/favorites`, `/later` | functional | Le bouton paraît sur une ligne en « aggregator » qui nomme un site non suivi avec des flux trouvés. Il manque : sans la catégorie, pour un autre compte, sans flux trouvés, quand un des flux est suivi en public ou en privé, quand un flux suivi a un site qui contient l'adresse, et dans une session qui ne peut pas écrire. La vidéo d'une autre chaîne d'une plateforme garde le bouton. Nom accessible « S'abonner à {site} » en français et en anglais. |
| Actions de `ArticleList` et `HistoryList` | functional (Live) | Un flux : abonnement privé dans la bibliothèque, puis gardé chez RssBase avec un PDS sans spaces ; message ; le bouton quitte les lignes du site ; « Annuler » retire l'abonnement et le bouton revient. Plusieurs flux : redirection vers « Choisissez un flux », `private` et `from` présents, retour à la liste après « Suivre ce flux », un `from` inconnu qui ramène à « Abonnements ». Erreurs : flux injoignable ou qui n'est pas un flux au clic, limiteur, approbation manquante avec brouillon et bouton, PDS injoignable, flux déjà suivi : rien d'écrit, et le message de la clé du formulaire. Un id d'article d'un flux que le compte ne suit pas ne fait rien. |
| Parcours dans le navigateur | E2E | Dans la liste « aggregator » : « S'abonner », le message, le bouton qui disparaît des lignes du site, « Annuler » qui le remet et rend le focus au bouton de la ligne. |

**Hors scope tests** :

- Les vrais sites (YouTube, Substack, WordPress) : `FakeWeb` publie des pages construites comme les leurs, et le réseau reste coupé en test.
- La durée du rattrapage sur une vraie production : mesurée une fois par le temps du handler sur `data_bench.db`, sans test.
- Le rendu sur téléphone, en clair et en sombre et sur les deux sites : captures à l'étape 7.

## Ordre d'exécution

1. [x] **Colonne et migration** — `article.announced_feeds` dans l'entité, et la migration `ADD COLUMN` écrite à la main, avec son `down()`. Vérification : migrations `up` puis `down` puis `up` sur la base de test, `doctrine:schema:validate` sans écart sur la colonne, `castor qa:phpunit` vert.
2. [x] **Transport `pages`** — transport, route, `sync://` en test, ordre `async feeds_now scheduler_default feeds imports pages` dans `castor.php`, `infra/packages/docker-image-prod.nix`, le commentaire de `messenger.yaml` et `AGENTS.md`. Vérification : `bin/console debug:messenger` liste le transport, `lint:container` vert, `castor start` montre le worker qui consomme `pages`.
3. [x] **Flux de la page d'accueil gardés avec l'icône** — une lecture de la page d'accueil donne l'icône et les flux annoncés, gardés ensemble dans `cache.site_icons`, et un élément d'avant la livraison est lu comme des flux inconnus. Tests d'intégration de cette étape. Vérification : tests verts, Mago.
4. [x] **Recherche des flux annoncés** — message, handler (page de l'article, puis page d'accueil, puis reprise d'une copie, lectures par `fetchEach` 6 à la fois, 60 articles par message, nouvel envoi s'il en reste) et envoi par `ReadingResult::catchUp` pour un flux en « aggregator ». Aucune adresse de site dans les logs du handler. Tests d'intégration de la recherche. Vérification : tests verts, EXPLAIN et durée de la sélection et de la reprise sur `data_bench.db` notés dans `## Écarts d'implémentation`, Igor sans nouveau finding.
5. [x] **Lignes et règle 10** — fragment de `ReadsArticleLines` dans les cinq requêtes, flux trouvés sur `ArticleLine`, service de la règle 10 appliqué aux pages de `ArticleList` et `HistoryList`, bouton dans `_line.html.twig`, traductions. Tests unitaires de la règle 10 et fonctionnels de l'affichage. Vérification : tests verts, EXPLAIN avant et après des cinq requêtes et durée de la lecture des flux suivis sur `data_bench.db` notés.
6. [x] **Clic, « Annuler » et « Choisissez un flux »** — trait des actions, message et « Approuver de nouveau » dans les deux gabarits, page GET de l'article, retour par `from` dans `subscriptions_choose`. Tests fonctionnels des actions et test E2E du parcours. Vérification : `castor qa:phpunit` et `castor qa:e2e` verts.
7. [x] **Rendu sur téléphone** — deux rendus du bouton : texte gardé, et icône seule nommée pour un lecteur d'écran, avec une cible tactile de 44 pixels dans les deux cas. Captures sur écran large et sur téléphone, en français et en anglais, connecté, montrées à l'utilisateur. L'étape s'arrête pour son choix, puis ne garde que le rendu choisi. Vérification : captures montrées, choix appliqué et noté dans `## Écarts d'implémentation`.
8. [x] **Documentation et QA complète** — règle du domaine dans `AGENTS.md` (flux annoncés, recherche, bouton, « Annuler »), glossaire par `/forge:glossary`. Vérification : `nix develop -c castor qa` vert.

## Critères de sortie

- [ ] Le worker de `castor start` et celui de l'image consomment `async feeds_now scheduler_default feeds imports pages`.
- [ ] Les EXPLAIN avant et après des cinq requêtes des lignes, de la sélection des articles à chercher, de la reprise d'une copie et des flux suivis, sur `data_bench.db`, sont résumés avec leurs durées.
- [ ] La migration ajoute la colonne sans copier `article`, et `down()` la retire.
- [ ] Les captures des deux rendus sur téléphone ont été montrées, et le rendu choisi est le seul gardé.
- [ ] Aucune adresse de site n'apparaît dans les logs de la recherche.
- [ ] Les critères d'acceptation du pitch sont couverts par les tests fonctionnels et E2E.
- [ ] `nix develop -c castor qa` vert, sans régression (Mago, symfony-lsp, lints, Igor, traductions, suites `default` et `e2e`).

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Le rattrapage de la livraison, des milliers de pages, occupe le worker | moyenne | Transport `pages` pris en dernier, 60 articles par message et 6 lectures à la fois. Les lectures et les imports passent toujours avant. |
| Des sites refusent les lectures (protection anti-robots, 403) | élevée | La page d'accueil est le repli, et sans flux il n'y a pas de bouton (règle 7) : le pire cas est un bouton absent, jamais un bouton faux. |
| La page d'un billet WordPress annonce aussi le flux de ses commentaires | moyenne | Plusieurs flux mènent à « Choisissez un flux », qui les nomme par leur titre (règle 13). |
| L'action tient un worker de FrankenPHP pendant `FeedLocator::open` | faible | Même délai borné que le formulaire d'« Abonnements », et le limiteur `feed_lookups` par compte. |
| La règle 10 alourdit chaque nouveau rendu Live d'une liste | moyenne | Les flux suivis ne sont lus que quand une ligne de la page a des flux trouvés : durée mesurée sur les 650 flux du lecteur de `data_bench.db`. |
| Un id d'article forgé, un `from` forgé ou un « Annuler » forgé | faible | L'article est relu pour le compte, `from` passe par `ArticleLists`, et le flux d'« Annuler » est une LiveProp non écrivable, que Live signe. |
| Un service qui garde un état d'une requête à la suivante dans le worker de FrankenPHP | faible | Services `readonly`, sans mémo dans une propriété : audit d'Igor à chaque étape. |
| La diff de DBAL perd l'index partiel de `article` | moyenne | Migration écrite à la main, son SQL relu. |

## Questions ouvertes

- **Rendu sur téléphone** : texte gardé ou icône seule. Tranché sur captures à l'étape 7 : icône seule (B).

## Écarts d'implémentation

- Le bouton, ses traductions et les tests fonctionnels de l'affichage sont passés de l'étape 5 à l'étape 6 — aucun commit ne montre un bouton sans son action.
- `ForgottenFeedsTest` n'a pas changé — la colonne vit sur la ligne de `article`, que l'effacement d'un flux oublié efface déjà.
- Les aides des tests de la recherche sont dans le trait `SearchesAnnouncedFeeds`, et les tests fonctionnels en trois classes (`SubscribeButtonTest`, `SubscribeFromLineTest`, `ChooseASiteFeedTest`) autour du trait `FollowsAnAggregator` — limite de méthodes par classe de Mago.
- `AggregatorTest` ne compte plus que les requêtes après la lecture — la lecture d'un flux en « aggregator » lit désormais la page relayée.
- L'envoi de la recherche est un service à part, `AnnouncedFeedsSearches` — garder le constructeur de `ReadingResult` court.
- `SiteIcon::homeOf()` est public et statique — les pages d'accueil lues en parallèle par `PageFeeds` donnent leur icône et leurs flux par le même code que `FindSiteIconHandler`.
- Le fragment `ReadsArticleLines::target()` devient `relayed()` et renvoie les deux colonnes — une seule condition « aggregator » pour la cible et les flux trouvés.
- Le test « a-t-on des flux et un site » vit dans `SiteProposals`, pas sur `ArticleLine` — complexité cyclomatique de la classe pour Mago.
- La relecture de l'article pour le clic est `SiteProposals::ofArticle()`, et l'écriture `SiteSubscriber` — constructeur de 5 dépendances au lieu de 7 et complexité de classe sous la limite de Mago.
- Le retour vers la liste passe par `App\Article\ListPaths` (nom de liste vers adresse, `articles` pour « Articles »), dans `subscriptions_choose` sous le champ `back` — un `from` inconnu ramène à « Abonnements », aucune adresse ne vient de la requête.
- La page GET « Choisissez un flux » est `article_subscribe` dans `ArticleController` — elle relit l'article comme `article_original`.
- `ArticleList` porte un `@mago-expect lint:too-many-methods`, comme `FeedList` — les actions du trait `SubscribesToSites` s'ajoutent à celles des pages et des lignes.
- `igor-baseline.json` liste les mutations des props Live de `SubscribesToSites` — comme pour `MarksPagesRead` et `ChangesVisibility`, un composant Live est construit à chaque rendu.
- Un E2E de plus, « Choisissez un flux » dans le navigateur — la redirection depuis une action Live passe par le JavaScript de Live, que les tests fonctionnels ne couvrent pas.
- Rendu sur téléphone : icône seule (B), choisi sur captures. Le bouton est un `<button>` sans le kit, sorti de la ligne de métadonnées : le séparateur `|` de `.meta-line` se dessinait dans le bouton, et la règle tactile du kit (44 px pour tout `[data-slot='button']`) grossissait le cadre visible. Le bouton porte la cible de 44 px, la pastille intérieure de 20 px porte le style ; sous 640 px tactile, la cible déborde dans la marge de la ligne pour garder la pastille au bord du texte. Captures prises en forçant les règles `pointer: coarse` de la feuille de style : Playwright PHP ne crée pas ici de contexte tactile.
- L'entrée « S'abonner » de `forge/glossaire.md` n'est pas écrite — `/forge:glossary` ne se lance que par l'utilisateur, et `forge/` ne s'écrit pas à la main.
- Mesures sur `data_bench.db` (lecteur à 650 flux, 17 flux en « aggregator ») — sélection des articles à chercher (`hasPending`, `pending`) par `idx_article_feed_published`, 0,05 à 0,4 ms ; `hasFeedIn` par l'index de `feed_id`, 0,03 ms ; reprise d'une copie pour 60 clés par `idx_article_target_key` et `idx_article_address_key`, 0,25 ms. Lignes, médianes avant → après : « Articles » 3,0 → 2,6 ms, catégorie « aggregator » 9,6 → 9,7 ms, page d'un flux en « aggregator » 50,5 → 45,9 ms, « À lire plus tard » 1,1 → 1,3 ms, « Historique » 3,2 → 3,7 ms ; les plans ne gagnent qu'une seconde sous-requête corrélée sur l'index couvrant `uniq_account_feed_category`. Flux suivis pour la règle 10 : 1,6 ms en SQL (650 lignes, `uniq_account_feed` puis la clé de `feed`), 2,0 ms avec le PHP.
