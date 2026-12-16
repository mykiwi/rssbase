# Review — « S'abonner » au site d'un article relayé

> **But** : juger le diff au regard de l'intention et dire si on commite.
> **Story** : `forge/story/019-f-abonnement-depuis-agregateur/`
> **Amont** : `plan.md` + `pitch.md`

## Synthèse

- **Diff examiné** : branche, `0c5a5d0^..b7c08af` (9 commits sur `main` local), 56 fichiers, ~2 700 lignes ; corrections dans le working tree
- **Statut** : PRÊT À COMMITER

Deux mineurs restent ouverts par choix (lien raccourci, fenêtre de 30 jours), avec trois points à vérifier en environnement réel.

## Bloquants

- [x] **[BUG] `announced_feeds` reste celui de l'ancienne page quand la page de l'article change** — `app/src/Repository/ArticleRepository.php:106` — l'upsert d'une entrée modifiée et `ArticleTargetRows::write` (`app/src/Repository/ArticleTargetRows.php:61`) réécrivaient la page sans remettre `announced_feeds` à null : « S'abonner à B » abonnait au flux de A. Corrigé : les deux écritures remettent la colonne à null quand `COALESCE(target_url, url)` change, et l'article attend une nouvelle recherche. Tests `testAnEntryThatLeadsToAnotherPageIsSearchedAgain` et `testATargetThatTheNextRuleOrANewSiteOfTheFeedChangesIsSearchedAgain`, rouges avant la correction pour la bonne raison (liste de `elsewhere.fake.test` gardée), verts après. Plans inchangés sur `data_bench.db` : clé primaire pour l'UPDATE, index unique pour l'upsert. QA complète verte après les corrections : PHPUnit 1 099, E2E 30, Mago, Igor, symfony-lsp, traductions.

## Importants

- [x] **[PLAN] La règle 15 n'est pas tenue sur le chemin « Choisissez un flux »** — `app/src/Controller/FollowFeed.php:82` — la liste revenait sans message ni « Annuler », et sans spaces le flash `KEPT_LOCALLY` attendait une autre page. Corrigé : le formulaire porte l'article (`article`), `ListPaths::returnTo` donne un `ListReturn`, `FollowFeed` garde l'abonnement en session (`App\Subscription\FollowedFromChoice`) au lieu du flash, et `ArticleList` et `HistoryList` le reprennent au montage (`SubscribesToSites::showTheFeedFollowedFromChoice`) : même message, « Annuler » pendant 8 s, focus rendu au bouton. Tests : `ChooseASiteFeedTest` (message au retour, une seule fois ; sans spaces, rien sur « Abonnements » ensuite) et l'E2E de « Choisissez un flux » jusqu'à « Annuler ».
- [x] **[TEST] Critère « un autre lecteur du flux sans la catégorie non plus » sans test** — `app/tests/Functional/SubscribeButtonTest.php:93` — corrigé : Alice voit le bouton, puis plus sans la catégorie, puis Bob, qui suit « Links » sans la catégorie, voit la ligne sans bouton. Le retrait du `CASE WHEN {$aggregator}` de `ReadsArticleLines::relayed()` fait échouer le test.
- [x] **[TEST] Critère « articles reçus avant que le flux entre dans aggregator » sans test** — `app/tests/Integration/Feed/AnnouncedFeedsTest.php:82` — corrigé : `testAFeedIsSearchedOnceAnAccountPutsItInTheCategoryForTheArticlesItReceivedBefore` lit le flux hors catégorie, puis le range et vérifie la recherche de l'article déjà reçu.
- [x] **[PERF] Un message `pages` peut tenir le worker unique environ 5 minutes** — `app/src/Feed/Announced/SearchAnnouncedFeedsHandler.php:28` — corrigé, borne choisie par l'utilisateur : `BATCH = 12`, deux vagues de pages et deux de pages d'accueil au plus, 60 s au pire ; `AGENTS.md` dit 12. Le plan dit encore 60 : à réaligner par `/forge:sync`.

## Mineurs

- [x] **[TEST] Règle 3 : « Favoris » non couvert** — `app/tests/Functional/SubscribeButtonTest.php:48` — corrigé : la ligne est vérifiée sur chaque étagère (`Shelf::cases()`).
- [x] **[TEST] Règle 2 : abonnement privé à l'agrégateur non testé** — `app/tests/Functional/SubscribeButtonTest.php:79` — corrigé : `testAPrivateSubscriptionToTheAggregatorProposesTheSiteToo`, « Links » dans la bibliothèque.
- [x] **[TEST] Règle 16 : « n'est pas un flux » au clic non testé** — `app/tests/Functional/SubscribeFromLineTest.php:112` — corrigé : le flux annoncé devient une page HTML, le message `no_feed` s'affiche et rien n'est écrit.
- [x] **[ROBUSTESSE] Un `site_url` qui n'est pas une adresse web garde le chemin du flux** — `app/src/Subscription/FollowedSites.php:38` — corrigé : chemin vide dès que `site_url` ne donne pas d'adresse ; cas `/blog` et `mailto:` ajoutés à `FollowedSitesTest`, rouges avant, verts après.
- [ ] **[ROBUSTESSE] Un lien raccourci propose le flux de la destination sous le nom du raccourcisseur** — `app/src/Feed/Announced/PageFeeds.php:55` — les flux viennent de la page après redirections (`$page->location`), la ligne nomme `bit.ly` ou `t.co`, et la règle 10 teste l'hôte du raccourci. Pas de correctif rapide : nommer le site d'arrivée demande de garder l'adresse finale.
- [ ] **[PLAN] La fenêtre de 30 jours lit la date de publication, pas l'arrivée** — `app/src/Repository/AnnouncedFeedRows.php:21` — la règle 8 parle de nouveaux articles et d'articles reçus ; un agrégateur qui relaie avec la date d'origine de l'article n'est jamais cherché. Choix du plan (index `idx_article_feed_published`) ; passer à `first_seen_at` demande un EXPLAIN sur `data_bench.db`.

## Hors review

- Le worker de `castor start` consomme `pages` — lancer `castor start`, ranger un flux dans « aggregator », et voir `SearchAnnouncedFeeds` traité dans le log du worker.
- Rendu B sur un vrai téléphone tactile — cible de 44 px et pastille au bord du texte ; les captures ont émulé `pointer: coarse` dans la feuille de style.
- Parcours principal avec un vrai compte AT Protocol (« S'abonner », « Annuler », « Choisissez un flux ») — non fait par sous-agent navigateur : le serveur de dev demande une vraie connexion.
