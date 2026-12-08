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

Quand une lecture trouve de nouveaux articles, `ArticleRecorder::record` (`app/src/Feed/Refresh/ArticleRecorder.php:52-70`) met en file un message `AnalyzeArticle` par nouvel article, si le flux est activé et qu'un fournisseur est configuré. Le transport `analyses` a son propre consumer, un second `messenger:consume analyses` lancé par `castor start` et par l'entrypoint de l'image de production. Un appel au modèle, de 1 à 20 s, ne retarde donc jamais une lecture `feeds_now`.

Le handler prend le titre, l'adresse et le texte que le flux donne. Quand ce texte est un extrait trop court (moins de 150 mots pour commencer), il télécharge l'article complet comme `FetchFullArticleHandler` le fait pour un lecteur, et le garde en `full_content` avec l'état `fetched` : un lecteur qui ouvre l'article n'a pas à le redemander. Il envoie ensuite environ 6 000 caractères du texte au modèle, avec un schéma JSON, et enregistre la réponse validée dans `article_analysis` : le type du contenu, le piège à clics et un titre proposé, la question et une réponse courte, le modèle qui a répondu et la version du prompt.

Le modèle passe par Symfony AI. Une plateforme `failover` essaie Mistral (`ministral-8b-2512`, offre gratuite Experiment), puis OpenRouter (`google/gemma-4-26b-a4b-it:free`). Un rate limiter tient la cadence sous la limite de l'offre gratuite, et les erreurs 429 et 5xx sont réessayées de façon espacée. Une tâche horaire remet en file les articles des flux activés de moins de 48 h qui n'ont pas d'analyse, ou dont l'analyse vient d'une version plus ancienne du prompt.

**Impact sur les clients existants** :

- Aucune signature publique ne change : `ArticleRecorder` ajoute un envoi de message après l'enregistrement des articles.
- `FetchFullArticleHandler` partage son téléchargement de l'article complet avec l'analyse, sans changer de comportement.
- Seul effet visible, assumé au cadrage : sur un flux activé dont les articles sont des extraits courts, la page d'un article montre l'article complet sans clic, car `ArticleReader` affiche `fullContent ?? content` (`app/src/Twig/Components/ArticleReader.php:69`).
- Rien ne change pour un flux non activé, c'est-à-dire pour tous les flux au déploiement.

### Mécanismes mobilisés

- **Pattern** : file asynchrone avec un consumer dédié, réessais espacés et rattrapage périodique ; basculement entre fournisseurs ; sortie structurée par un schéma JSON, validée avant l'écriture.
- **Lib / composant** : nouvelles dépendances Composer `symfony/ai-bundle`, `symfony/ai-mistral-platform`, `symfony/ai-open-router-platform` et `symfony/ai-failover-platform` (`v1.0.0-BETA1`). `symfony/ai-platform` requiert l'extension PHP `fileinfo`, ajoutée dans `infra/packages/php.nix`. Le reste vient de l'existant : Messenger, Scheduler (`FeedSchedule`), RateLimiter, Validator, HttpClient.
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
| `app/config/packages/ai.yaml` | Plateformes Mistral et OpenRouter, plateforme `failover` qui les enchaîne, clés lues dans l'environnement. |
| `app/src/Article/Analysis/AnalyzeArticle.php` | Message : l'identifiant d'un article à analyser. |
| `app/src/Article/Analysis/AnalyzeArticleHandler.php` | Lit l'article et son texte, télécharge l'article complet si l'extrait est court, appelle le modèle, valide et enregistre la réponse, compte les métriques. |
| `app/src/Article/Analysis/AnalysisAnswer.php` | La réponse attendue du modèle et ses contraintes de validation ; son schéma est celui envoyé au modèle. |
| `app/src/Article/Analysis/ArticleKind.php` | Les types de contenu : `editorial`, `promotion`, `affiliate`, `sponsored`. |
| `app/src/Article/Analysis/AnalysisPrompt.php` | Le prompt et sa version : une nouvelle version fait relancer les analyses des articles récents. |
| `app/src/Article/Analysis/ArticleAnalyses.php` | Dit si l'analyse est active (au moins une clé de fournisseur) et met en file les nouveaux articles d'un flux activé. |
| `app/src/Article/Analysis/QueueMissingAnalyses.php` | Message horaire du rattrapage. |
| `app/src/Article/Analysis/QueueMissingAnalysesHandler.php` | Remet en file les articles des flux activés de moins de 48 h sans analyse à jour. |
| `app/src/Article/Full/FullTextFetcher.php` | Le téléchargement et l'enregistrement de l'article complet, tirés de `FetchFullArticleHandler` pour servir aussi à l'analyse. |
| `app/src/Entity/ArticleAnalysis.php` | Entité de la table `article_analysis`. |
| `app/src/Repository/ArticleAnalysisRepository.php` | Écrit une analyse, liste les articles à rattraper. |
| `app/src/Command/FeedAnalysisCommand.php` | `app:feed:analysis on\|off <adresse du flux>` : active ou coupe l'analyse d'un flux. |
| `app/src/Migrations/` (nouvelle migration) | Table `article_analysis` et colonne `feed.analysis_enabled`, générées par `make:migration`. |
| `app/tests/Fake/FakeLanguageModels.php` | Réponses simulées de Mistral et d'OpenRouter (succès, 429, 5xx, réponse hors schéma). |
| `app/tests/Integration/Article/AnalyzeArticleTest.php` | Mise en file, handler et basculement (voir Stratégie de test). |
| `app/tests/Integration/Article/QueueMissingAnalysesTest.php` | Rattrapage des analyses manquantes. |
| `app/tests/Functional/FeedAnalysisCommandTest.php` | Activation et coupure d'un flux par la commande. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/src/Feed/Refresh/ArticleRecorder.php` | Met en file l'analyse des nouveaux articles d'un flux activé. |
| `app/src/Article/Full/FetchFullArticleHandler.php` | Passe par `FullTextFetcher`, sans changement de comportement. |
| `app/src/Article/ArticleText.php` | Rend accessibles le texte brut d'un contenu et son nombre de mots. |
| `app/src/Entity/Feed.php` | Ajoute `analysisEnabled`. |
| `app/src/Repository/FeedRepository.php` | `eraseForgotten` efface aussi `article_analysis` ; lecture et écriture du drapeau d'un flux. |
| `app/src/Feed/Refresh/FeedSchedule.php` | Ajoute le message horaire `QueueMissingAnalyses`. |
| `app/config/packages/messenger.yaml` | Transport `analyses` (réessais à 1, 4 et 16 min), routage de `AnalyzeArticle`, `sync://` en test. |
| `app/config/packages/rate_limiter.yaml` | Limiteur `article_analyses`, à la cadence de l'offre gratuite de Mistral. |
| `app/config/bundles.php` | `AiBundle`, ajouté par la recette. |
| `app/.env` | `MISTRAL_API_KEY=` et `OPENROUTER_API_KEY=` vides : sans clé, rien n'est mis en file. |
| `app/config/secrets/prod/` | `MISTRAL_API_KEY` et `OPENROUTER_API_KEY` chiffrés dans le coffre de production. |
| `app/composer.json`, `app/composer.lock` | Les quatre paquets de Symfony AI. |
| `infra/packages/php.nix` | Extension `fileinfo`. |
| `infra/packages/app.nix` | `vendorHash` réécrit par `castor prod:build`. |
| `castor.php` | `castor start` lance un second consumer, `messenger:consume analyses`, dans sa propre boucle. |
| `infra/packages/docker-image-prod.nix` | L'entrypoint lance le second consumer en boucle, à côté du premier. |
| `AGENTS.md` | Le consumer des analyses, la commande `app:feed:analysis`, les secrets des fournisseurs, les nouvelles métriques. |

## Hors scope

- **Le réglage par abonnement** : feature suivante (`/feature-pitch`). Elle choisira son stockage (lexicon ou library) et étendra l'éligibilité à « au moins un lecteur l'a demandé », lu dans l'index `account_feed`.
- **Tout affichage d'une analyse** : titre proposé, réponse courte, type de contenu. Chacun sera une feature, avec son nom dans le glossaire : le type n'est pas une « catégorie », mot qui désigne déjà le tag d'un abonnement.
- **Le secours `llama-server`** : branché en dernier lien du `failover` quand une machine du tailnet le servira (étape 8, Questions ouvertes). La clôture de la story ne l'exige pas.
- **Un critère de qualité des réponses** : écarté au cadrage. Les features jugeront la qualité de ce qu'elles affichent.
- **L'analyse des articles parus avant l'activation d'un flux**, au-delà des 48 h du rattrapage.
- **Un écran d'administration** pour activer un flux : la commande suffit jusqu'à la feature.

## Impacts transverses

- **Modules clients impactés** : la lecture des flux (`ArticleRecorder`), l'article complet (`FetchFullArticleHandler`), l'effacement des flux oubliés (`FeedRepository::eraseForgotten`), le Scheduler (`FeedSchedule`).
- **Migration de données** : une migration, sans backfill. La nouvelle table naît vide et la colonne vaut 0 pour tous les flux.
- **Impacts prod / infra** :
  - compte Mistral (offre Experiment, numéro de téléphone vérifié, entraînement désactivé dans la console) et compte OpenRouter (réglages de confidentialité qu'exigent les modèles gratuits à vérifier), clés dans le coffre de production ;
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
| `app/src/Feed/Refresh/ArticleRecorder.php` | integration | La lecture d'un flux activé met en file une analyse par nouvel article ; un flux non activé, ou l'absence de clé, n'en met aucune ; un article déjà connu n'est pas remis en file. |
| `app/src/Article/Analysis/AnalyzeArticleHandler.php` | integration | Réponse de Mistral enregistrée avec ses champs, le modèle et la version du prompt ; extrait court : article complet téléchargé (`FakeWeb`), gardé en `full_content` avec l'état `fetched`, puis envoyé ; contenu complet dans le flux : aucun téléchargement ; Mistral en 429 ou en 5xx : réponse d'OpenRouter enregistrée avec son modèle ; les deux en échec : exception qui déclenche le réessai ; réponse hors schéma : rejetée sans écriture ; flux coupé ou article effacé entre-temps : rien n'est écrit. |
| `app/src/Article/Analysis/QueueMissingAnalysesHandler.php` | integration | Remet en file les articles des flux activés de moins de 48 h sans analyse ou d'une version plus ancienne ; ignore les articles plus anciens, les flux non activés et les analyses à jour. |
| `app/src/Repository/FeedRepository.php` | integration | `eraseForgotten` efface les analyses d'un flux oublié. |
| `app/src/Command/FeedAnalysisCommand.php` | functional | `on` et `off` changent le drapeau ; une adresse inconnue échoue avec un message. |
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
   - Objectif : baseline de `RefreshFeeds` relevée sur 7 jours une fois `421b670` en production, avant toute activation ; comptes Mistral et OpenRouter créés, entraînement désactivé ; clés dans le coffre (`bin/console secrets:set MISTRAL_API_KEY --env=prod`, de même pour `OPENROUTER_API_KEY`) ; déploiement ; 3 à 5 flux activés par la commande ; 7 jours de mesure ; limites réelles des offres relevées et reportées dans le rate limiter.
   - Fichiers : `app/config/secrets/prod/`, `app/config/packages/rate_limiter.yaml`.
   - Vérification : cibles de §Métriques relevées ; kill switch testé (un flux coupé ne reçoit plus d'analyse ; `ARTICLE_ANALYSIS=0` dans Dokploy et conteneur redémarré, plus rien n'est mis en file).
   - Commitable seule : non (dépend des comptes externes).

7. [x] **Documenter**
   - Objectif : `AGENTS.md` décrit le consumer, la commande, les secrets et les métriques ; `forge/stack.md` suit par `/forge:sync`.
   - Fichiers : `AGENTS.md`.
   - Vérification : relecture.
   - Commitable seule : oui.

8. [ ] **Brancher `llama-server` en dernier secours (conditionnelle)**
   - Objectif : quand une machine du tailnet sert le modèle, le bridge `symfony/ai-generic-platform` devient le dernier lien du `failover`.
   - Fichiers : `app/composer.json`, `app/composer.lock`, `app/config/packages/ai.yaml`, `app/.env`.
   - Vérification : Mistral et OpenRouter coupés en local, une analyse vient de `llama-server`.
   - Commitable seule : oui ; hors des critères de sortie.

## Critères de sortie

- [ ] `castor qa` vert : Mago, symfony-lsp, lint, audit Igor, traductions, suites `default` et `e2e`.
- [ ] Au moins 95 % des articles des flux activés analysés dans l'heure, sur 7 jours de production.
- [ ] Attente moyenne des lectures `feeds_now` (`RefreshFeeds`) sur une semaine au plus 10 % au-dessus de la baseline remesurée après `421b670`.
- [ ] Moins de 2 % des articles des flux activés sans analyse après 48 h.
- [ ] Aucune offre payante souscrite, tokens consommés sous les quotas gratuits.
- [ ] Kill switch **testé** en production : un flux coupé par `app:feed:analysis off` ne reçoit plus d'analyse ; `ARTICLE_ANALYSIS=0` dans Dokploy et conteneur redémarré, plus aucun message `AnalyzeArticle` n'est mis en file.
- [ ] Un flux non activé se comporte comme avant : tests existants verts, aucun article complet téléchargé sans clic d'un lecteur.
- [ ] `AGENTS.md` aligné.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Une offre gratuite change ou disparaît | moyenne | Le `failover` passe à l'autre fournisseur ; l'offre payante de Ministral 3 8B coûte 0,15 $ par million de tokens ; `llama-server` en dernier lien (étape 8). |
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
- **Faux des fournisseurs en test** : Options : (a) simulation au niveau HTTP, comme la `mock_response_factory` des clients scopés ; (b) `MockPlatformFactory` de Symfony AI. Recommandé : (a), qui fait tourner les vrais bridges, le schéma et le `failover` ; (b) seulement si le bundle ne permet pas d'injecter le client HTTP.
- **Limites exactes des offres gratuites** : Mistral les affiche seulement dans sa console ; OpenRouter annonce 50 requêtes par jour sans crédits et 1 000 après un achat unique de 10 $. Recommandé : relever les valeurs à l'étape 6 et régler le rate limiter dessus.
