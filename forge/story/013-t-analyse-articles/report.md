# Report — Analyser le contenu des articles des flux activés avec un modèle de langue

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/013-t-analyse-articles/`

## Synthèse

- **Écarts** : 11, tous réalignés dans `plan.md`.
- **Non livré** : 2 (mise en production et mesure, secours `llama-server`).
- **Dette** : 4 items, dont 1 critique.

Le basculement entre fournisseurs, les réessais et le kill switch ont changé de forme à l'implémentation et à la review, chaque fois sur un comportement de Symfony vérifié dans son code. Le pipeline est livré et dort tant qu'aucun flux n'est activé : toutes les métriques de sortie attendent la production.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| Baseline : p95 de `processed_messages.wait_time` en SQL | Attente moyenne lue dans le tableau de bord de Messenger | Pas d'accès SSH à la prod pour la mesure ; moins sensible aux cas extrêmes | `plan.md` §Métriques (implémentation) |
| Baseline de 71,876 s sur `RefreshFeed` | Baseline à remesurer sur `RefreshFeeds` avant toute activation | `421b670`, arrivé sur `main` pendant l'implémentation, remplace ces messages par des lots de 50 flux (review [PLAN]) | `plan.md` §Métriques, étape 6, §Critères de sortie |
| Plateforme `failover` de Symfony AI | Boucle dans `LanguageModels`, sans `symfony/ai-failover-platform` | `FailoverPlatform` envoie le même modèle à chaque plateforme et ne voit pas les erreurs HTTP, lues à la conversion du résultat (vérifié dans le code du paquet) | `plan.md` §Approche retenue, §Mécanismes mobilisés, §Périmètre |
| Réessais à 1, 4 et 16 min par la stratégie de Messenger | Le handler relance l'article avec un `DelayStamp` ; Messenger sans réessai | Chaque échec réessayé par Messenger fait un événement Sentry (`capture_soft_fails`) | `plan.md` §Approche retenue, §Périmètre |
| Kill switch global : clés vidées dans Dokploy | Interrupteur `ARTICLE_ANALYSIS=0` | Symfony lit le coffre quand une variable réelle est vide (`EnvVarProcessor`) : vider les clés ne coupait rien (review [BUG]) | `plan.md` §Rollback et kill switch, étape 6, §Critères de sortie |
| `turnAnalysis` dans `FeedRepository` | Dans `ArticleAnalysisRepository` | Mago : trop de méthodes dans `FeedRepository` | `plan.md` §Périmètre |
| Faux des fournisseurs branchés dans `FakeAtProtoNetwork` | `FakeLanguageModels`, faux client HTTP dédié | Mago : complexité de `FakeAtProtoNetwork` | `plan.md` §Périmètre, §Questions ouvertes |
| Rattrapage horaire sans heure fixe | Sur la demi-heure (`from: '00:30'`) | Sans heure de départ, la période part du démarrage du worker, qui redémarre chaque heure en prod | `plan.md` §Approche retenue |
| Rattrapage par une jointure simple | `CROSS JOIN` | Avec des paramètres liés et sans statistiques, SQLite lisait toute la table `article` (74 ms sur 400 000 articles, contre 1 ms) ; l'`EXPLAIN` de l'implémentation, en valeurs littérales après `ANALYZE`, ne le montrait pas (review [PERF]) | — (détail de requête) |
| Mistral, offre gratuite Experiment, en premier | OpenRouter gratuit seul au démarrage ; Mistral seulement avec des crédits prépayés | L'offre Experiment n'existe plus : la documentation de Mistral dit que le Free mode ne donne aucun usage de l'API (402) ; décision du 2026-12-08 | `plan.md` §Approche retenue, §Impacts transverses, étape 6, §Questions ouvertes |
| Le texte du flux et l'adresse de l'article envoyés tels quels | `TextToAnalyze` s'arrête si l'article est effacé pendant le téléchargement ; l'adresse part sans sa chaîne de requête | Review [BUG] et [SECU] | `plan.md` §Approche retenue, §Périmètre, §Stratégie de test |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Étape 6 : comptes Mistral et OpenRouter, clés dans le coffre, déploiement, activation de 3 à 5 flux, 7 jours de mesure, kill switch essayé en prod | Dépend de comptes externes (numéro de téléphone) et d'une nouvelle baseline après `421b670` | Dette n°1 |
| Étape 8 : `llama-server` en dernier secours | Conditionnelle, hors des critères de sortie : aucune machine du tailnet ne sert de modèle | Aucune avant la machine |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| `TextToAnalyze`, `AnalysisOrigin`, `Answered`, `ArticleToAnalyze`, `InvalidAnswer` | Complexité du handler (Mago), origine des métriques (review [PLAN]), types des réponses | `plan.md` §Périmètre |
| Bridge de symfony-lsp à 512 Mo dans `castor qa` | Le conteneur ne tient plus dans les 128 Mo par défaut de PHP avec `symfony/ai-bundle` | `plan.md` §Périmètre |
| Attente d'une file vide par le rattrapage | Worker arrêté ou en retard : jusqu'à 500 doublons par heure (review [ROBUSTESSE]) | `plan.md` §Approche retenue, §Stratégie de test |
| Bouton « Analyser ce flux » sur l'écran « Modifier », pour les administrateurs | Demandé après la review : la commande demande un accès au conteneur de prod | `plan.md` §Périmètre, §Hors scope, §Stratégie de test |

## Dette technique identifiée

1. **Mise en production et mesure (étape 6)** — remesurer la baseline sur `RefreshFeeds` une fois `421b670` déployé, créer les comptes (entraînement désactivé chez Mistral), poser les clés dans le coffre, activer 3 à 5 flux, mesurer 7 jours, essayer `ARTICLE_ANALYSIS=0` et `app:feed:analysis off`, reporter les limites réelles dans le limiteur `language_models`. **Critique** avant de juger le pipeline et avant toute feature qui affiche une analyse.
2. - [ ] **[ROBUSTESSE] Un quota épuisé fait boucler le worker des analyses sur un fournisseur qui refuse** — `app/src/Article/Analysis/QueueMissingAnalysesHandler.php` — Jusqu'à 500 articles par heure, 4 tentatives sur 2 fournisseurs chacun, un avertissement par refus. Quelques centaines d'appels par heure avec 3 à 5 flux activés ; à revoir si le nombre de flux grandit, par exemple en sautant le rattrapage après une heure sans succès.
3. **Phrase d'`AGENTS.md` de `421b670`** — « one worker still writes everything » devient fausse à la fusion avec `main` : le worker des analyses écrit le texte complet des articles. À corriger dans le commit de fusion.
4. **Contournement du `TypeError` de Symfony AI** — `LanguageModels::decoded()` attrape le `TypeError` qu'une réponse JSON nue provoque dans `symfony/ai-platform` 1.0.0-BETA1. À retirer quand le paquet lèvera une de ses exceptions ; issue amont à proposer, non publiée.

## Leçons apprises

- **Un `EXPLAIN` SQLite se fait avec des paramètres liés, sans `ANALYZE`** : la production n'a pas de `sqlite_stat1`, et des valeurs littérales donnent au planificateur une information que DBAL ne lui donne pas.
- **Une variable d'environnement vide ne masque pas le coffre de Symfony** : un kill switch a besoin d'une valeur non vide, pas d'une clé vidée.
- **Vérifier dans `vendor/` le comportement d'un composant en bêta avant de le brancher** : `FailoverPlatform` et la sortie structurée de Symfony AI ne faisaient pas ce que leur documentation laissait penser.
- **Une offre gratuite se vérifie sur la documentation du fournisseur, pas sur les comparatifs** : l'offre Experiment de Mistral, citée par plusieurs guides de 2026, n'existait plus au moment d'ouvrir le compte.
