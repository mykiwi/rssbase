# Review — Voir à quel rythme un flux publie et dans quelles rubriques

> **But** : juger le diff au regard de l'intention — dire si on commite, et ce qui bloque.
> **Registre** : technique
> **Story** : `forge/story/011-f-statistiques-flux/`
> **Amont** : `plan.md` + `pitch.md`
> **Diff examiné** : `665104b..HEAD`, 10 commits, 43 fichiers, ~3 000 lignes ajoutées

## Synthèse

- **Bloquants restants** : 0 / 2
- **Importants restants** : 1 / 3
- **Mineurs restants** : 0 / 6
- **Statut** : **PRÊT À COMMITER SOUS RÉSERVE** : l'arbre d'un agrégateur garde une ligne par site, laissé en l'état par décision de l'utilisateur (dette).

Les corrections sont commitées de 07:44 à 07:52, QA complète verte (817 tests, 23 e2e, Igor 0). Prochaine étape : `/forge:sync`, qui reprend la réserve en dette et réaligne les règles 4 et 17 du pitch.

## Bloquants

- [x] **[BUG] Une date aberrante du passé fausse le résumé et le choix des années** — `app/src/Feed/Statistics/FeedStatistics.php:32` — `EntryRow` ne borne que les dates futures. La date nulle de Hugo (`Mon, 01 Jan 0001`), courante dans les flux `index.xml`, donne « Moins de 0,1 article par jour depuis le 3 janv. 1 », un bouton « 1 » qui montre l'année 2001 (`day('1-01-01')`), et l'an 0 donne un second bouton « 12 derniers mois ». L'annexe du pitch demande de borner ces dates. Action : ignorer les jours d'avant un plancher dans le résumé, les années, les niveaux et le débit des rubriques. Corrigé : les jours d'avant le 1er janvier 1991 (choix de l'utilisateur) ne comptent ni dans le débit, ni dans le calendrier, ni dans les années ; le total garde tous les articles ; le débit d'une rubrique part au plus tôt du premier jour compté.
- [x] **[A11Y] Après le choix d'une année, la grille garde les arrêts de tabulation de l'ancienne période** — `app/assets/controllers/activity_grid_controller.js:34` — `ExternalMutationTracker` des Live Components réapplique au morph les `tabindex` posés par le contrôleur (`live_controller.js:1077-1080`), case par case : deux arrêts de tabulation, dont une case vide sans libellé, jusqu'au rechargement. Action : un `id` de la table et de la ligne du jour qui dépend de la période, pour que le morph les remplace ; test e2e d'un changement d'année au clavier. Corrigé : `id` de la grille et de la ligne du jour selon la période ; test e2e d'un changement d'année au clavier, en échec avant.

## Importants

- [ ] **[PERF] L'arbre d'un agrégateur rend une ligne par site, des milliers en un an** — `app/src/Feed/Statistics/SectionTree.php:55` — `ln.ht` (suivi par le compte du projet) lie 18 sites différents en 20 entrées et 31 heures : quelques milliers de lignes, environ 600 octets chacune, dans chaque première page du flux. Arbitrage de l'utilisateur : laissé en l'état, en dette.
- [x] **[BUG] Un segment daté autrement qu'en chiffres seuls devient une rubrique** — `app/src/Feed/Statistics/ArticleSections.php:41` — `/news/2026-12-07/titre` donne la rubrique `/news/2026-12-07/` dès que deux articles partagent le jour, contre la user story « pas de date pour une rubrique ». Action : arrêter aussi au segment fait de chiffres et de séparateurs (`2026-12-07`, `2026_12`). Corrigé : arrêt au segment fait de chiffres, seuls ou avec tirets, points ou soulignés ; la règle 17 du pitch est à réaligner.
- [x] **[BUG] « Plus récents » jusqu'à la première page n'affiche pas le bloc** — `app/templates/components/ArticleList.html.twig:97` — la page atteinte par `?after=` sans article plus récent est la première page (`page.newer` nul), mais `not after` cache le résumé (règle 1). Corrigé : `feed and page.newer is null`.

## Mineurs

- [x] **[BUG] Une part de 0,5 % s'écrit « 0 % »** — `app/templates/feeds/_section.html.twig:14` — ICU arrondit à l'entier pair, `share < 0.005` laisse passer 0,005. Action : arrondir le pourcentage en Twig avant ICU, « moins de 1 % » sous 1. Corrigé : pourcentage arrondi en Twig ; 0,5 % s'écrit « 1 % », 0,2 % « moins de 1 % ».
- [x] **[BUG] Le 29 février, les 12 derniers mois perdent un jour** — `app/src/Feed/Statistics/FeedStatistics.php:130` — `modify('-1 year +1 day')` sur le 2028-02-29 donne le 2027-03-02. Action : `+1 day` puis `-1 year`. Corrigé.
- [x] **[DOC] Le docblock promet des compteurs égaux au recalcul, la date du premier article d'une rubrique dérive** — `app/src/Feed/Statistics/StatisticsRebuild.php:11` — risque accepté par le plan, mais le texte est faux. Action : dire l'exception. Corrigé.
- [x] **[DOC] Un changement des règles de découpage laisserait les compteurs sur les anciennes** — `app/src/Feed/Statistics/ArticleSections.php:9` — rien ne dit qu'un changement de ces règles demande une migration qui rappelle `StatisticsRebuild`. Action : le dire dans le docblock. Corrigé.
- [x] **[MIGRATION] `postUp()` s'exécute aussi en `--dry-run`** — `app/src/Migrations/Version20261207141609.php:37` — Doctrine l'appelle sans avoir créé les tables, et le recalcul échoue. Action : ne rien faire quand la table manque. Corrigé : rien quand `feed_section` manque ; vérifié par un `--dry-run` réel, en échec avant.
- [x] **[TEST] Le critère « deux comptes voient les mêmes statistiques » n'a pas de test** — `app/tests/Functional/FeedStatisticsComponentTest.php` — les requêtes ne dépendent pas du compte, mais aucun test ne le montre. Corrigé : `testTwoAccountsThatFollowAFeedSeeTheSameStatistics`.

## Points positifs

- **Compteurs lus depuis la base** : `addArrivals` relit les lignes écrites, donc les articles datés par `CURRENT_TIMESTAMP`, republiés ou en double restent justes ; la relecture indépendante n'a trouvé aucune dérive des nombres.
- **Égalité avec le recalcul testée** : `FeedStatisticsRepositoryTest` compare les compteurs tenus à `StatisticsRebuild` après lecture, relecture et double changement d'adresse.
- **Mesures consignées** : EXPLAIN des lectures et des écritures sur 255 000 articles, 1,2 ms pour les deux lectures, 3,6 s pour la migration, 4,9 Ko compressés pour le bloc.
- **Contrôle d'accès** : prop non modifiable, `FollowedFeeds::find` à chaque lecture, année vérifiée contre `years()`, test d'un flux non suivi.
- **Piège de PHP intl repéré et contourné** : une date dans un `plural` ICU suit le fuseau de `TZ`, la date est sortie du `plural`.

## Hors review (à vérifier en environnement réel)

- Durée de la migration au démarrage de l'image de production, sur la vraie base (`--all-or-nothing`).
- Essai au lecteur d'écran de la grille (VoiceOver, NVDA), non fait.
