# Plan technique — Analyser le contenu des articles des flux activés avec un modèle de langue

> **But** : figer le comment du pipeline qui analyse chaque nouvel article d'un flux activé (type de contenu, piège à clics, titre en forme de question) : fournisseurs, déclenchement, stockage, échecs, mesures et retour arrière.
> **Registre** : technique
> **Story** : `forge/story/013-t-analyse-articles/`
> **Amont** : aucun

## Motivation

Trois features attendues ont besoin d'une lecture du contenu de chaque article : proposer un meilleur titre à la place d'un titre piège à clics, donner une réponse courte à un titre en forme de question, et ranger à part un contenu de publicité ou d'affiliation. Aujourd'hui, rien dans RssBase ne lit le contenu d'un article au-delà de son nettoyage (`ArticleContent`) et de son temps de lecture (`ArticleText`).

Volume : 530 à 810 nouveaux articles par jour du 5 au 7 décembre 2026 (compteur `article.arrival`, Rustrak). Le VPS de production a 2 vCPU et 4 Go de RAM, dont 1,8 Go utilisés (Dokploy, 2026-12-08) : un modèle de 8B n'y tient pas, et un modèle de 3B y prendrait plusieurs dizaines de secondes par article. Le modèle tourne donc ailleurs, chez des fournisseurs gratuits, puis sur une machine du tailnet.

L'analyse n'est jamais active par défaut : un flux est analysé seulement quand il est activé. Dans cette story, l'activation passe par une commande d'exploitation. Le réglage par abonnement, choisi par chaque lecteur, est la feature qui suivra.

**Pourquoi maintenant** : les trois features en dépendent, et leurs pitchs ont besoin d'un contrat d'analyse déjà mesuré (couverture, délai, échecs) pour se cadrer. Symfony AI est en `v1.0.0-BETA1`, la même bêta que `symfony/ai-mate`, que le projet accepte déjà (`minimum-stability: beta`).

## Approche retenue

Quand une lecture trouve de nouveaux articles, `ArticleRecorder::record` (`app/src/Feed/Refresh/ArticleRecorder.php:52-70`) met en file un message `AnalyzeArticle` par nouvel article, si le flux est activé, que l'interrupteur `ARTICLE_ANALYSIS` est à 1 et qu'un fournisseur a sa clé. Le transport `analyses` a son propre consumer, un second `messenger:consume analyses` lancé par `castor start` et par l'entrypoint de l'image de production. Un appel au modèle, de 1 à 20 s, ne retarde donc jamais une lecture `feeds_now`.

Le handler prend le titre, l'adresse sans sa chaîne de requête et le texte que le flux donne (`TextToAnalyze`). Quand ce texte est un extrait trop court (moins de 150 mots pour commencer), il télécharge l'article complet comme `FetchFullArticleHandler` le fait pour un lecteur, et le garde en `full_content` avec l'état `fetched` : un lecteur qui ouvre l'article n'a pas à le redemander. Il envoie ensuite environ 6 000 caractères du texte au modèle, avec un schéma JSON, et enregistre la réponse validée dans `article_analysis` : le type du contenu, le piège à clics et un titre proposé, la question et une réponse courte, le modèle qui a répondu et la version du prompt.

Le modèle passe par Symfony AI. `LanguageModels` essaie Mistral (`ministral-8b-2512`, au million de tokens, seulement quand sa clé est posée), puis OpenRouter (`google/gemma-4-26b-a4b-it:free`, gratuit) quand Mistral refuse, ne répond pas ou répond hors du schéma : une boucle maison, car le `FailoverPlatform` de Symfony AI envoie le même modèle à chaque plateforme et ne voit pas les erreurs HTTP, qui arrivent à la lecture du résultat. Un rate limiter (`language_models`) tient la cadence sous la limite de l'offre gratuite. Quand aucun modèle ne répond, le handler remet l'article en file 1, 4 puis 16 minutes plus tard (`DelayStamp`), sans échouer le message : un refus d'une offre gratuite ne fait pas d'événement Sentry. Une tâche horaire, sur la demi-heure, remet en file les articles des flux activés de moins de 48 h qui n'ont pas d'analyse, ou dont l'analyse vient d'une version plus ancienne du prompt, sauf quand la file des analyses attend encore des messages.

**Impact sur les clients existants** :

- Aucune signature publique ne change : `ArticleRecorder` ajoute un envoi de message après l'enregistrement des articles.
- `FetchFullArticleHandler` partage son téléchargement de l'article complet avec l'analyse, sans changer de comportement.
- Seul effet visible, assumé au cadrage : sur un flux activé dont les articles sont des extraits courts, la page d'un article montre l'article complet sans clic, car `ArticleReader` affiche `fullContent ?? content` (`app/src/Twig/Components/ArticleReader.php:69`).
- Rien ne change pour un flux non activé, c'est-à-dire pour tous les flux au déploiement.

### Mécanismes mobilisés

- **Pattern** : file asynchrone avec un consumer dédié, réessais espacés relancés par le handler et rattrapage périodique ; basculement entre fournisseurs ; sortie structurée par un schéma JSON, validée avant l'écriture ; interrupteur global par l'environnement.
- **Lib / composant** : nouvelles dépendances Composer `symfony/ai-bundle`, `symfony/ai-mistral-platform`, `symfony/ai-open-router-platform` (`v1.0.0-BETA1`), qui tire `symfony/ai-generic-platform` ; pas de `symfony/ai-failover-platform`. `symfony/ai-platform` requiert l'extension PHP `fileinfo`, ajoutée dans `infra/packages/php.nix`. Le reste vient de l'existant : Messenger, Scheduler (`FeedSchedule`), RateLimiter, Validator, HttpClient.
- **Mécanisme d'extension** : configuration du bundle (clé `ai:`), un transport et un routage Messenger, un message récurrent dans `FeedSchedule`, une commande console, des handlers `#[AsMessageHandler]`. Aucune modification de dépendance tierce.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Une classe maison sur HttpClient, sans Symfony AI | Le basculement entre fournisseurs, le passage du JSON à un objet et les faux de test seraient à écrire à la main. |
| Un modèle sur le VPS actuel | 4 Go de RAM dont 1,8 Go utilisés et 2 vCPU : le 8B n'y tient pas, et un 3B prendrait plusieurs dizaines de secondes par article. |
| Une API payante (Claude Haiku 5.5, environ 3,5 $ par mois pour tous les articles) | Le projet veut éviter de dépendre d'un service externe payant. |
| L'analyse dans le worker unique, en dernier transport | Un appel de 1 à 20 s ferait attendre une lecture `feeds_now` qu'un lecteur attend. |
| Un classifieur par embeddings, sans génération | Il classe, mais ne propose ni titre ni réponse courte. |
| Une colonne JSON libre, ou seulement des signaux booléens | Le JSON libre n'est ni filtrable en SQL ni vérifié ; les signaux seuls obligeraient à tout relancer pour les textes générés. |
| OpenRouter comme fournisseur principal | Pas de schéma strict pour Gemma 4 (mode JSON seulement) et 50 requêtes par jour sans crédits : il reste en secours. |
| Tous les flux analysés par défaut | L'analyse doit rester un choix explicite, flux par flux. |

## Modèle de données

| Entité | Changement | Détail |
|---|---|---|
| `ArticleAnalysis` (table `article_analysis`) | création | `article_id` (clé primaire, l'article analysé) ; `feed_id`, indexé, pour l'effacement d'un flux oublié ; `kind` (`editorial`, `promotion`, `affiliate`, `sponsored`) ; `clickbait` (booléen) ; `suggested_title` (nullable) ; `question` (booléen) ; `short_answer` (nullable : null quand le texte ne contient pas la réponse) ; `model` (le modèle qui a répondu) ; `prompt_version` (entier) ; `analyzed_at`. Une ligne par article, remplacée à chaque nouvelle analyse. |
| `Feed` (table `feed`) | colonne ajoutée | `analysis_enabled`, booléen `NOT NULL DEFAULT 0` : tous les flux existants restent inactifs, sans backfill. |

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/config/packages/ai.yaml` | Plateformes Mistral et OpenRouter, clés lues dans l'environnement, client HTTP `language_model.http_client`. |
| `app/src/Article/Analysis/AnalyzeArticle.php` | Message : l'identifiant d'un article à analyser, son origine et ses tentatives. |
| `app/src/Article/Analysis/AnalyzeArticleHandler.php` | Appelle les modèles, enregistre la réponse, relance l'article plus tard quand aucun ne répond, compte les métriques. |
| `app/src/Article/Analysis/TextToAnalyze.php` | Le texte envoyé au modèle : celui du flux, ou la page de l'article téléchargée et gardée quand le flux ne donne qu'un extrait ; s'arrête si l'article a été effacé entre-temps. |
| `app/src/Article/Analysis/LanguageModels.php` | L'interrupteur, Mistral puis OpenRouter, le limiteur, la lecture de la réponse. |
| `app/src/Article/Analysis/AnalysisAnswer.php` | La réponse décodée, vérifiée champ par champ. |
| `app/src/Article/Analysis/InvalidAnswer.php` | Une réponse hors du schéma. |
| `app/src/Article/Analysis/Answered.php` | La réponse, la plateforme, le modèle et les tokens. |
| `app/src/Article/Analysis/ArticleKind.php` | Les types de contenu : `editorial`, `promotion`, `affiliate`, `sponsored`. |
| `app/src/Article/Analysis/AnalysisOrigin.php` | L'origine d'une analyse, `arrival` ou `catch_up`, pour les métriques. |
| `app/src/Article/Analysis/AnalysisPrompt.php` | Le prompt, le schéma JSON et leur version : une nouvelle version fait relancer les analyses des articles récents. |
| `app/src/Article/Analysis/ArticleToAnalyze.php` | Ce qu'une analyse lit d'un article et de son flux. |
| `app/src/Article/Analysis/ArticleAnalyses.php` | Met en file les articles à analyser, dans une transaction de la base des workers. |
| `app/src/Article/Analysis/QueueMissingAnalyses.php` | Message horaire du rattrapage. |
| `app/src/Article/Analysis/QueueMissingAnalysesHandler.php` | Remet en file les articles des flux activés de moins de 48 h sans analyse à jour, quand la file est vide. |
| `app/src/Article/Full/FullTextFetcher.php` | Le téléchargement et l'enregistrement de l'article complet, tirés de `FetchFullArticleHandler` pour servir aussi à l'analyse. |
| `app/src/Entity/ArticleAnalysis.php` | Entité de la table `article_analysis`. |
| `app/src/Repository/ArticleAnalysisRepository.php` | Le drapeau d'un flux (`turnAnalysis`), l'article à analyser, l'écriture d'une analyse, les articles à rattraper. |
| `app/src/Command/FeedAnalysisCommand.php` | `app:feed:analysis on\|off <adresse du flux>` : active ou coupe l'analyse d'un flux. |
| `app/src/Migrations/Version20261208134036.php` | Table `article_analysis` et colonne `feed.analysis_enabled`, générées par `doctrine:migrations:diff`. |
| `app/tests/Fake/FakeLanguageModels.php` | Faux client HTTP des APIs de Mistral et d'OpenRouter. |
| `app/tests/Unit/Article/AnalysisAnswerTest.php` | Réponses lues ou refusées. |
| `app/tests/Integration/Article/AnalyzesTheFeed.php` | Le flux d'un article, pour les tests suivants. |
| `app/tests/Integration/Article/AnalyzeArticleTest.php` | Analyse, article complet, page qui ne répond pas. |
| `app/tests/Integration/Article/AnalysisSwitchesTest.php` | Flux coupé, interrupteur à 0, pas de clé : rien en file. |
| `app/tests/Integration/Article/LanguageModelsTest.php` | Basculement, réponses hors du schéma, réessais. |
| `app/tests/Integration/Article/ArticleErasedDuringAnalysisTest.php` | Article effacé pendant le téléchargement de sa page. |
| `app/tests/Integration/Article/QueueMissingAnalysesTest.php` | Rattrapage, et attente d'une file vide. |
| `app/tests/Functional/FeedAnalysisCommandTest.php` | Activation et coupure d'un flux par la commande. |
| `app/src/Twig/Components/FeedAnalysisSwitch.php`, `app/templates/components/FeedAnalysisSwitch.html.twig` | Bloc « Analyse des articles » de l'écran « Modifier », pour les administrateurs : l'état et le bouton. |
| `app/src/Controller/FeedAnalysisController.php` | `POST /feeds/{key}/analysis`, pour `ADMIN_DIDS`, avec jeton CSRF : active ou coupe l'analyse et revient à l'écran. |
| `app/tests/Functional/FeedAnalysisSwitchTest.php` | Bob active puis coupe l'analyse ; Alice ne voit pas le bouton et reçoit un 403. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/src/Feed/Refresh/ArticleRecorder.php` | Met en file l'analyse des nouveaux articles d'un flux activé. |
| `app/src/Article/Full/FetchFullArticleHandler.php` | Passe par `FullTextFetcher`, sans changement de comportement. |
| `app/src/Article/ArticleText.php` | Rend accessibles le texte brut d'un contenu et son nombre de mots. |
| `app/src/Article/ArticleBodies.php` | Commentaires : deux workers écrivent les fichiers. |
| `app/templates/feeds/edit.html.twig` | Inclut `FeedAnalysisSwitch` pour les administrateurs. |
| `app/config/packages/csrf_protection.yaml` | Jeton sans état `feed_analysis`. |
| `app/translations/messages+intl-icu.en.yaml`, `app/translations/messages+intl-icu.fr.yaml` | Libellés `edit.analysis.*`. |
| `app/src/Entity/Feed.php` | Ajoute `analysisEnabled`. |
| `app/src/Repository/FeedRepository.php` | `eraseForgotten` efface aussi `article_analysis`. |
| `app/src/Feed/Refresh/FeedSchedule.php` | Ajoute le message horaire `QueueMissingAnalyses`, sur la demi-heure. |
| `app/config/packages/messenger.yaml` | Transport `analyses` sans réessai de Messenger, routage de `AnalyzeArticle`, `sync://` en test. |
| `app/config/packages/rate_limiter.yaml` | Limiteur `language_models`, un appel par seconde et par plateforme, sans limite en test. |
| `app/config/packages/http_client.yaml` | Client `language_model.http_client` (30 s sans réponse, 60 s en tout), `FakeLanguageModels` en test. |
| `app/config/bundles.php`, `app/symfony.lock`, `app/config/reference.php`, `app/config/schema.json` | `AiBundle` et ses recettes. |
| `app/.env` | `ARTICLE_ANALYSIS=1`, `MISTRAL_API_KEY=` et `OPENROUTER_API_KEY=` vides. |
| `app/.env.test` | Clés factices, pour `FakeLanguageModels`. |
| `app/composer.json`, `app/composer.lock` | Les paquets de Symfony AI. |
| `app/tests/Fake/FakeAtProtoNetwork.php` | Remet `FakeLanguageModels` à zéro. |
| `app/tests/Integration/Feed/ForgottenFeedsTest.php`, `app/tests/Integration/ResetsTheReading.php` | Les analyses d'un flux oublié s'effacent ; la table repart vide à chaque test. |
| `infra/packages/php.nix` | Extension `fileinfo`. |
| `infra/packages/app.nix` | `vendorHash`. |
| `castor.php` | `castor start` lance un second consumer, `messenger:consume analyses`, dans sa propre boucle. |
| `.castor/qa.php` | Le bridge de symfony-lsp tourne avec 512 Mo, le conteneur ne tenant plus dans 128 Mo avec `symfony/ai-bundle`. |
| `infra/packages/docker-image-prod.nix` | L'entrypoint lance le second consumer en boucle, à côté du premier. |
| `AGENTS.md` | Le consumer des analyses, la commande, l'interrupteur, les secrets des fournisseurs, les nouvelles métriques. |

Le coffre de production (`app/config/secrets/prod/`) reçoit les clés à l'étape 6.

## Hors scope

- **Le réglage par abonnement** : feature suivante (`/feature-pitch`). Elle choisira son stockage (lexicon ou library) et étendra l'éligibilité à « au moins un lecteur l'a demandé », lu dans l'index `account_feed`.
- **Tout affichage d'une analyse** : titre proposé, réponse courte, type de contenu. Chacun sera une feature, avec son nom dans le glossaire : le type n'est pas une « catégorie », mot qui désigne déjà le tag d'un abonnement.
- **Le secours `llama-server`** : ajouté en dernier dans `LanguageModels` quand une machine du tailnet le servira (étape 8, Questions ouvertes). La clôture de la story ne l'exige pas.
- **Un critère de qualité des réponses** : écarté au cadrage. Les features jugeront la qualité de ce qu'elles affichent.
- **L'analyse des articles parus avant l'activation d'un flux**, au-delà des 48 h du rattrapage.
- **Un réglage pour les lecteurs** : le bouton « Analyser ce flux » de l'écran « Modifier », ajouté après la review à la demande, est réservé aux administrateurs (`ADMIN_DIDS`).

## Impacts transverses

- **Modules clients impactés** : la lecture des flux (`ArticleRecorder`), l'article complet (`FetchFullArticleHandler`), l'effacement des flux oubliés (`FeedRepository::eraseForgotten`), le Scheduler (`FeedSchedule`).
- **Migration de données** : une migration, sans backfill. La nouvelle table naît vide et la colonne vaut 0 pour tous les flux.
- **Impacts prod / infra** :
  - compte OpenRouter (réglages de confidentialité qu'exigent les modèles gratuits à vérifier, clé à crédit nul), clé dans le coffre de production. Mistral n'a plus d'API gratuite : son Free mode répond 402 sans crédits prépayés ; sa clé ne se pose qu'avec du pay-as-you-go ;
  - PHP et FrankenPHP recompilés pour `fileinfo` : `castor nix:cache` avant le push, sinon la CI dépasse ses 15 minutes ;
  - un second processus PHP dans le conteneur de production, de l'ordre de 100 Mo ;
  - des requêtes HTTPS sortantes vers `api.mistral.ai` et `openrouter.ai`, et vers les sites des articles dont l'extrait est court.
- **Droits d'accès** : inchangés pour les lecteurs. La commande est réservée à qui a la console de production.
- **Sécurité** :
  - le contenu des articles des flux activés part chez Mistral et OpenRouter, y compris celui d'un flux suivi seulement en privé : risque accepté au cadrage ;
  - le contenu d'un article est une entrée hostile (injection de prompt) : sortie contrainte par le schéma et validée, aucun outil donné au modèle, textes générés échappés à l'affichage par les features ;
  - le client HTTP de Symfony AI appelle des adresses fixées par la configuration, jamais par un visiteur : il ne passe pas par `NoPrivateNetworkHttpClient`, ce qui permettra d'appeler un `llama-server` du tailnet ;
  - ni le corps des requêtes au modèle ni ses réponses ne vont à Sentry (collecte déjà restreinte) ; le téléchargement de l'article complet garde le client des flux, dont les logs et les spans retirent l'adresse des sites.

## Rollback et kill switch

- **Kill switch** :
  - par flux : `app:feed:analysis off <adresse>`, immédiat ; le handler revérifie le drapeau et ignore les messages déjà en file pour ce flux ;
  - global : `ARTICLE_ANALYSIS=0` dans l'environnement du conteneur (Dokploy), puis redémarrage, sans nouvelle image ; plus rien n'est mis en file, et le handler ignore les messages restants. Vider les clés ne suffirait pas : Symfony lit le coffre pour une variable vide ;
  - le plus rapide : arrêter le consumer `analyses` ; les messages attendent dans la base des workers.
- **Comportement en panne de dépendance** : Mistral refuse ou ne répond pas, OpenRouter prend le relais. Les deux en échec : réessais à 1, 4 et 16 min, puis le rattrapage horaire pendant 48 h ; au-delà, l'article reste sans analyse. La lecture des flux n'attend jamais : la mise en file est une écriture dans la base des workers.
- **Cohabitation ancienne/nouvelle version** : oui. Au déploiement, aucun flux n'est activé : l'application se comporte comme avant tant que la commande n'a pas activé un flux. Une nouvelle version du prompt cohabite avec les analyses plus anciennes, que le rattrapage remplace pour les articles de moins de 48 h.
- **Sessions / cookies** : aucun impact.

## Métriques (baseline → cible)

| Métrique | Baseline | Cible | Méthode de mesure |
|---|---|---|---|
| Part des articles des flux activés analysés dans l'heure qui suit leur arrivée | n/a (aucune analyse) | **≥ 95 %** sur 7 jours | Compteurs Sentry `article.analysis.queued` et `article.analysis` (`result: analyzed`), distribution `article.analysis.delay` (de l'arrivée à l'analyse), tous avec `origin: arrival` pour laisser de côté le rattrapage, lus dans Rustrak |
| Attente moyenne des lectures `feeds_now` (`RefreshFeeds`) | **à remesurer** : 71,876 s pour `RefreshFeed` sur la semaine au 2026-12-08 (33 268 messages, commit `1ea0437`), mais `421b670` a remplacé ces messages par des lots de 50 flux, dont l'attente ne se compare pas ; nouvelle baseline sur 7 jours une fois `421b670` en production, avant d'activer un flux | **≤ baseline + 10 %** | `/admin/messenger/monitor/statistics?period=in-last-week`, ligne `RefreshFeeds`, valeur exacte dans l'infobulle de « Average Wait Time » |
| Part des articles des flux activés sans analyse après 48 h | n/a | **< 2 %** | Requête sur `article` et `article_analysis`, limitée aux flux activés |
| Coût des fournisseurs | n/a | **0 €** | Aucune offre payante souscrite ; tokens par jour (compteur `article.analysis.tokens`, par fournisseur) sous les quotas gratuits |

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/Article/Analysis/AnalyzeArticleHandler.php` | integration | `AnalyzeArticleTest` : réponse de Mistral enregistrée avec ses champs, le modèle et la version du prompt, compteurs par origine, adresse envoyée sans sa requête ; extrait court : article complet téléchargé, gardé en `full_content` avec l'état `fetched`, puis envoyé ; page qui ne répond pas : l'extrait part, l'état reste. |
| `app/src/Article/Analysis/ArticleAnalyses.php`, `LanguageModels.php` | integration | `AnalysisSwitchesTest` : flux coupé, `ARTICLE_ANALYSIS=0` ou pas de clé : rien en file (compteur `article.analysis.queued` à 0), aucun appel ; le worker laisse l'article d'un flux coupé. |
| `app/src/Article/Analysis/LanguageModels.php` | integration | `LanguageModelsTest` : Mistral en 429 : OpenRouter répond ; phrase, valeur JSON nue ou `null` de Mistral : OpenRouter répond, le handler n'échoue pas ; aucun modèle : 3 réessais puis échec, sans échec du handler. |
| `app/src/Article/Analysis/TextToAnalyze.php` | integration | `ArticleErasedDuringAnalysisTest` : flux effacé pendant le téléchargement : ni appel ni analyse, fichier effacé ; flux revenu entre-temps : son fichier reste. |
| `app/src/Article/Analysis/QueueMissingAnalysesHandler.php` | integration | Remet en file les articles des flux activés de moins de 48 h sans analyse ou d'une version plus ancienne ; ignore les autres ; attend quand une vraie file Doctrine tient un message. |
| `app/src/Article/Analysis/AnalysisAnswer.php` | unit | Textes suivant leurs drapeaux et leurs longueurs ; réponses hors du schéma refusées. |
| `app/src/Repository/FeedRepository.php` | integration | `eraseForgotten` efface les analyses d'un flux oublié. |
| `app/src/Command/FeedAnalysisCommand.php` | functional | `on` et `off` changent le drapeau ; une adresse inconnue échoue avec un message. |
| `app/src/Controller/FeedAnalysisController.php`, `FeedAnalysisSwitch` | functional | `FeedAnalysisSwitchTest` : un administrateur voit l'état et bascule l'analyse ; un lecteur ne voit pas le bloc et reçoit un 403 sur la route. |
| `app/src/Article/Full/FetchFullArticleHandler.php` | functional | `FullArticleTest` reste vert : comportement inchangé pour un lecteur. |

**Hors scope tests** :

- La qualité des réponses des vrais modèles et les quotas réels des offres gratuites : observés à l'étape 6.
- Le second consumer dans l'image de production et dans `castor start` : vérifié à la main, car le mode worker et l'entrypoint ne passent pas par les tests.
- L'état gardé par les services de Symfony AI d'un message à l'autre : couvert par l'audit Igor, pas par un test.

## Ordre d'exécution

1. [x] **Mesurer la baseline de l'attente `feeds_now`**
   - Objectif : attente moyenne des lectures `feeds_now` sur les 7 derniers jours de production, lue dans le tableau de bord de Messenger, avec le commit déployé.
   - Fichiers : ce plan (§Métriques).
   - Vérification : la valeur et son commit figurent en §Métriques.
   - Commitable seule : oui.

2. [x] **Ajouter Symfony AI, en sommeil**
   - Objectif : `fileinfo` dans PHP, les quatre paquets, `ai.yaml` avec des clés vides par défaut ; rien n'appelle encore de modèle.
   - Fichiers : `infra/packages/php.nix`, `app/composer.json`, `app/composer.lock`, `app/config/bundles.php`, `app/config/packages/ai.yaml`, `app/.env`, `infra/packages/app.nix`.
   - Vérification : `castor qa` vert, audit Igor sans nouveau signalement ; `castor nix:cache` lancé avant le push.
   - Commitable seule : oui.

3. [x] **Stocker les analyses et activer un flux**
   - Objectif : table `article_analysis`, colonne `feed.analysis_enabled`, effacement avec les flux oubliés, commande `app:feed:analysis`.
   - Fichiers : `ArticleAnalysis.php`, `ArticleAnalysisRepository.php`, migration, `Feed.php`, `FeedRepository.php`, `FeedAnalysisCommand.php`, tests.
   - Vérification : tests de la commande et de l'effacement verts ; `EXPLAIN` de l'effacement par `feed_id` sur une base représentative.
   - Commitable seule : oui.

4. [x] **Analyser les nouveaux articles**
   - Objectif : message, transport `analyses` et ses réessais, rate limiter, handler, téléchargement partagé de l'article complet, mise en file par `ArticleRecorder`, consumer dédié dans `castor start` et dans l'image, métriques.
   - Fichiers : `app/src/Article/Analysis/` (sauf le rattrapage), `FullTextFetcher.php`, `FetchFullArticleHandler.php`, `ArticleText.php`, `ArticleRecorder.php`, `messenger.yaml`, `rate_limiter.yaml`, `castor.php`, `docker-image-prod.nix`, `FakeLanguageModels.php`, tests.
   - Vérification : `castor qa` vert ; en local, avec une clé Mistral et `castor start`, un flux activé reçoit ses analyses pendant qu'une lecture `feeds_now` passe sans attendre.
   - Commitable seule : oui (sans clé en production, rien n'est mis en file).

5. [x] **Rattraper les analyses manquantes**
   - Objectif : message horaire dans `FeedSchedule` et son handler.
   - Fichiers : `QueueMissingAnalyses.php`, `QueueMissingAnalysesHandler.php`, `ArticleAnalysisRepository.php`, `FeedSchedule.php`, tests.
   - Vérification : tests du rattrapage verts ; `EXPLAIN` de la requête de rattrapage sur une base représentative, avec l'index utilisé.
   - Commitable seule : oui.

6. [ ] **Mettre en production et mesurer**
   - Objectif : baseline de `RefreshFeeds` relevée sur 7 jours une fois `421b670` en production, avant toute activation ; compte OpenRouter créé, clé dans le coffre (`bin/console secrets:set OPENROUTER_API_KEY --env=prod`) ; Mistral seulement avec des crédits prépayés ; déploiement ; 3 à 5 flux activés par la commande ; 7 jours de mesure ; limites réelles des offres relevées et reportées dans le rate limiter.
   - Fichiers : `app/config/secrets/prod/`, `app/config/packages/rate_limiter.yaml`.
   - Vérification : cibles de §Métriques relevées ; kill switch testé (un flux coupé ne reçoit plus d'analyse ; `ARTICLE_ANALYSIS=0` dans Dokploy et conteneur redémarré, plus rien n'est mis en file).
   - Commitable seule : non (dépend des comptes externes).

7. [x] **Documenter**
   - Objectif : `AGENTS.md` décrit le consumer, la commande, les secrets et les métriques ; `forge/stack.md` suit par `/forge:sync`.
   - Fichiers : `AGENTS.md`.
   - Vérification : relecture.
   - Commitable seule : oui.

8. [ ] **Brancher `llama-server` en dernier secours (conditionnelle)**
   - Objectif : quand une machine du tailnet sert le modèle, le bridge `symfony/ai-generic-platform` devient la dernière plateforme de `LanguageModels`.
   - Fichiers : `app/composer.json`, `app/composer.lock`, `app/config/packages/ai.yaml`, `app/.env`.
   - Vérification : Mistral et OpenRouter coupés en local, une analyse vient de `llama-server`.
   - Commitable seule : oui ; hors des critères de sortie.

## Critères de sortie

- [x] `castor qa` vert : Mago, symfony-lsp, lint, audit Igor, traductions, suites `default` et `e2e`.
- [ ] Au moins 95 % des articles des flux activés analysés dans l'heure, sur 7 jours de production.
- [ ] Attente moyenne des lectures `feeds_now` (`RefreshFeeds`) sur une semaine au plus 10 % au-dessus de la baseline remesurée après `421b670`.
- [ ] Moins de 2 % des articles des flux activés sans analyse après 48 h.
- [ ] Aucune offre payante souscrite, tokens consommés sous les quotas gratuits.
- [ ] Kill switch **testé** en production : un flux coupé par `app:feed:analysis off` ne reçoit plus d'analyse ; `ARTICLE_ANALYSIS=0` dans Dokploy et conteneur redémarré, plus aucun message `AnalyzeArticle` n'est mis en file.
- [x] Un flux non activé se comporte comme avant : tests existants verts, aucun article complet téléchargé sans clic d'un lecteur.
- [x] `AGENTS.md` aligné.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Une offre gratuite change ou disparaît | élevée, arrivé pour Mistral avant la mise en prod | `LanguageModels` passe à l'autre fournisseur ; l'offre payante de Ministral 3 8B coûte 0,15 $ par million de tokens ; `llama-server` en dernier lien (étape 8). |
| OpenRouter ne respecte pas le schéma (mode JSON seulement pour Gemma 4) | moyenne | Réponse validée avant l'écriture ; une réponse invalide compte comme un échec et repasse au rattrapage. |
| Les fournisseurs gratuits gardent les contenus envoyés ou s'en servent pour l'entraînement | moyenne | Entraînement désactivé chez Mistral, réglages de confidentialité d'OpenRouter vérifiés, seuls les flux activés partent, et leurs articles sont publics. |
| Un flux activé, suivi seulement en privé, est révélé à un fournisseur | moyenne | Risque accepté au cadrage, à rappeler dans le pitch de la feature d'activation par les lecteurs. |
| Injection de prompt dans le contenu d'un article | moyenne | Schéma imposé, validation, aucun outil, textes générés échappés à l'affichage. |
| Le second consumer écrit un fichier de contenus pendant que le worker efface un flux oublié (`ArticleBodies::forget` suppose un seul écrivain) | faible | Le handler écrit l'article complet seulement si l'article existe encore, revérifie après l'écriture, et supprime un fichier recréé pour un flux effacé. |
| Verrous SQLite entre deux workers et FrankenPHP | faible | Une écriture courte par analyse, hors de toute transaction longue. |
| La recompilation de PHP pour `fileinfo` dépasse les 15 minutes de la CI | moyenne | `castor nix:cache` avant le push de l'étape 2. |
| Symfony AI change d'API avant sa version stable | moyenne | Version figée par le lockfile ; usage limité à un appel de plateforme et à sa configuration ; tests sur les vrais bridges. |
| Le modèle classe ou résume mal en français | moyenne | Pas de critère de qualité dans cette story ; le modèle se change par la configuration ; les features jugeront avant d'afficher. |

## Questions ouvertes

- **Machine et modèle du `llama-server`** : quelle machine du tailnet, et quel modèle. Options : (a) Ministral 3 8B, le même que chez Mistral, environ 5 Go en Q4 ; (b) Gemma 4 26B A4B, le même que chez OpenRouter, plus rapide sur CPU avec ses 4B actifs mais plus gourmand en RAM. Recommandé : (a) sur une machine d'au moins 8 Go, branché après la mesure de l'étape 6.
- **Seuil d'extrait** : sous combien de mots le texte du flux est un extrait. Recommandé : 150 mots pour commencer, ajusté sur ce que montrent les premiers flux activés.
- **Faux des fournisseurs en test** : Options : (a) simulation au niveau HTTP, comme la `mock_response_factory` des clients scopés ; (b) `MockPlatformFactory` de Symfony AI. Recommandé : (a), qui fait tourner les vrais bridges, le schéma et le basculement ; (b) seulement si le bundle ne permet pas d'injecter le client HTTP. → tranché : (a), option `http_client` de chaque plateforme du bundle et `FakeLanguageModels`.
- **Limites exactes des offres gratuites** : OpenRouter annonce 50 requêtes par jour sans crédits et 1 000 après un achat unique de 10 $. Recommandé : relever les valeurs à l'étape 6 et régler le rate limiter dessus. → Mistral tranché le 2026-12-08 : plus d'API gratuite, démarrage avec OpenRouter seul.
