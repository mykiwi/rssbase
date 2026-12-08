# Review — Analyser le contenu des articles des flux activés avec un modèle de langue

> **But** : juger le diff au regard de l'intention : dire si on commite, et ce qui bloque.
> **Registre** : technique
> **Story** : `forge/story/013-t-analyse-articles/`
> **Amont** : `plan.md`
> **Diff examiné** : branche `013-t-analyse-articles` contre `main` (`git diff main...HEAD`), 7 commits, 52 fichiers dont 3 générés (`composer.lock`, `reference.php`, `schema.json`), environ 1 900 lignes hors fichiers générés ; une relecture indépendante en plus, dont chaque constat repris ici a été vérifié dans le code

## Synthèse

- **Bloquants restants** : 0 / 0
- **Importants restants** : 0 / 4
- **Mineurs restants** : 1 / 10
- **Statut** : **PRÊT À COMMITER**

Tout est corrigé, sauf le mineur du quota épuisé, laissé en dette. Correctifs dans 8 commits (07:18 à 07:25), `castor qa` vert (910 tests `default`, 25 `e2e`), fusion avec `main` vérifiée de nouveau. Prochaine étape : `/forge:sync`, puis `/forge:commit`.

## Bloquants

_(aucun)_

## Importants

- [x] **[BUG] Vider les clés dans Dokploy ne coupe pas l'analyse** — `app/src/Article/Analysis/LanguageModels.php:44-48` — Une variable réelle vide (`MISTRAL_API_KEY=`) ne masque pas le coffre : `EnvVarProcessor` (`vendor/symfony/dependency-injection/EnvVarProcessor.php:177-196`) retombe sur ses loaders, dont le vault, quand la valeur est `''`. Une fois les clés dans le coffre de production, le kill switch global du plan laisse les analyses partir. Le test sans clés passe seulement parce que l'environnement de test n'a pas de coffre. Action : un interrupteur non secret, `ARTICLE_ANALYSIS`, que `isConfigured()` lit en plus des clés, et corriger le plan.
- [x] **[ROBUSTESSE] Une réponse JSON scalaire fait échouer le message au lieu de passer au modèle suivant** — `app/src/Article/Analysis/LanguageModels.php:78` — Pour `"editorial"`, `42` ou `null`, la sortie structurée de Symfony AI construit un `ObjectResult` (`object|array`) avec un scalaire : `\TypeError`, que rien n'attrape. OpenRouter n'est pas essayé, le message est perdu, Sentry reçoit un événement, et le rattrapage recommence chaque heure. Le texte d'un article peut y pousser un modèle, Gemma surtout, sans schéma strict. Action : test qui échoue d'abord, puis attraper ce `\TypeError` autour de `asObject()`, avec le lien du problème amont.
- [x] **[PLAN] La métrique de non-régression ne se mesure plus après `421b670`** — `forge/story/013-t-analyse-articles/plan.md` (§Métriques, critère de sortie) — La baseline (71,876 s) est l'attente moyenne des messages `RefreshFeed`. `421b670`, arrivé sur `main` pendant l'implémentation, les remplace par des lots `RefreshFeeds` de 50 flux, dont l'attente n'est pas comparable. Action : remesurer la baseline sur `RefreshFeeds` une fois `421b670` en production, avant d'activer un flux.
- [x] **[DOC] Les commentaires d'`ArticleBodies` disent encore qu'un seul worker écrit les fichiers** — `app/src/Article/ArticleBodies.php:12`, `:66` — Le worker des analyses écrit le texte complet d'un article (`AnalyzeArticleHandler::text`) en même temps que le worker des flux : « The worker, which alone writes them » est faux, et c'est l'invariant que `forget()` invoque.

## Mineurs

- [x] **[PERF] Le rattrapage parcourt toute la table `article`** — `app/src/Repository/ArticleAnalysisRepository.php` (`findMissing`) — Avec des paramètres liés, comme DBAL les envoie, et sans `sqlite_stat1`, que rien ne crée, SQLite choisit `SCAN article` : 74 ms sur 400 000 articles. L'`EXPLAIN` de l'implémentation avait utilisé des valeurs littérales après `ANALYZE`, ce qui cachait le problème. `FROM feed CROSS JOIN article` impose l'index `feed_id` : 0,9 ms.
- [x] **[BUG] Après l'effacement de l'article, l'analyse part quand même et laisse une ligne orpheline** — `app/src/Article/Analysis/AnalyzeArticleHandler.php:112`, `:71` — Quand `exists()` est faux, le handler envoie encore le titre, l'adresse et le texte d'un flux effacé, privé peut-être, puis `save()` insère une ligne que rien n'effacera (clés étrangères non appliquées). Revenir après `forget()`, et écrire par `INSERT … SELECT … FROM article`.
- [x] **[BUG] `forget()` peut effacer le fichier d'un flux suivi de nouveau entre-temps** — `app/src/Article/Analysis/AnalyzeArticleHandler.php:112-113` — Le fichier porte la clé du flux, la même après un nouvel abonnement. Si le flux est effacé puis suivi de nouveau pendant le téléchargement, le handler supprime le fichier neuf, et ses contenus ne sont plus réécrits (même `body_hash`). N'effacer que si aucun flux ne porte cette clé.
- [x] **[ROBUSTESSE] Le rattrapage remet en file des articles qui y attendent déjà** — `app/src/Article/Analysis/QueueMissingAnalysesHandler.php` — Worker des analyses arrêté (kill switch du plan) ou en retard : chaque heure ajoute jusqu'à 500 doublons, pendant 48 h. Ne rien remettre en file tant que la file des analyses n'est pas vide.
- [x] **[PLAN] Le délai mesuré mêle les arrivées et le rattrapage** — `app/src/Article/Analysis/AnalyzeArticleHandler.php:78-82` — `article.analysis.delay` compte depuis `first_seen_at` aussi pour les 48 h rattrapées à l'activation d'un flux, ce qui fausse la cible « 95 % dans l'heure » au moment de la mesure. Porter l'origine dans le message et en attribut des métriques.
- [x] **[TEST] Deux tests ne prouvent pas ce qu'ils disent** — `app/tests/Integration/Article/AnalyzeArticleTest.php:75-104`, `app/tests/Integration/Article/LanguageModelsTest.php:76` — « Rien n'est mis en file » n'est vérifié que par l'absence d'appel au modèle, que le handler empêche de toute façon. Et `events() === []` ne voit pas un handler qui échoue : sous `sync://`, `ArticleAnalyses` attrape l'exception et la journalise. Vérifier le compteur `article.analysis.queued` et l'absence de l'avertissement « did not start ».
- [x] **[STYLE] `ArticleAnalysisRepository::exists()` teste l'existence d'un article, pas d'une analyse** — `app/src/Repository/ArticleAnalysisRepository.php` — Renommer en `articleExists()`.
- [x] **[SECU] L'adresse d'un article part chez le fournisseur avec sa chaîne de requête** — `app/src/Article/Analysis/AnalysisPrompt.php:72` — Un lien d'article de flux privé peut porter un jeton (`?token=`), et le chemin suffit au modèle. Garder le schéma, l'hôte et le chemin.
- [ ] **[ROBUSTESSE] Un quota épuisé fait boucler le worker des analyses sur un fournisseur qui refuse** — `app/src/Article/Analysis/QueueMissingAnalysesHandler.php` — Jusqu'à 500 articles par heure, 4 tentatives sur 2 fournisseurs chacun, un avertissement par refus. Quelques centaines d'appels par heure avec 3 à 5 flux activés ; à revoir si le nombre de flux grandit, par exemple en sautant le rattrapage après une heure sans succès.
- [x] **[DOC] Le commentaire de `FeedSchedule` promet qu'un worker qui redémarre ne manque rien** — `app/src/Feed/Refresh/FeedSchedule.php:14-17` — Vrai pour les lectures, pas pour le rattrapage : un redémarrage à cheval sur la demi-heure saute celle-ci, sans dommage puisque l'heure suivante reprend les 48 h.

## Points positifs

- **Fusion vérifiée** : `main` (avec `421b670`) fusionné dans un worktree jetable, `castor qa` vert : 907 tests `default`, 25 `e2e`, Igor, symfony-lsp.
- **Pas de fuite vers Sentry** : les logs ne portent que la classe de l'erreur, sans le message d'une API qui pourrait citer l'article ; aucun corps de requête ni de réponse n'y part.
- **Migration sûre** : `ADD COLUMN … NOT NULL DEFAULT 0` sur une table pleine, descente et remontée vérifiées, schéma synchronisé.
- **Planification vérifiée** : le rattrapage reste calé sur la demi-heure malgré le redémarrage horaire du worker (`PeriodicalTrigger` exécuté sur trois heures de départ).
- **Écarts au plan tracés avec leur raison**, dont l'abandon de `FailoverPlatform`, vérifié dans le code de Symfony AI.

## Hors review (à vérifier en environnement réel)

- Les réponses de Mistral et d'OpenRouter, Gemma 4 surtout, qui n'a que le mode JSON : aucun appel réel n'a été fait.
- Le second worker dans l'image de production : l'image n'a pas été construite (`castor prod:build`).
- Les limites réelles des offres gratuites, à reporter dans le limiteur `language_models`.
- À la fusion avec `main` : la phrase d'`AGENTS.md` de `421b670` « one worker still writes everything » devient fausse avec le worker des analyses, qui écrit le texte complet des articles.
