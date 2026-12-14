# Report — « Abonnements » montre d'un coup d'œil ce que les flux apportent et lesquels se taisent

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/018-f-vue-ensemble-abonnements/`
> **Amont** : `pitch.md` · `plan.md` · `review.md`

## Synthèse

- **Écarts** : 11 — 9 réalignés dans `plan.md`/`pitch.md`, 2 laissés tels quels.
- **Critères** : 12 / 13 atteints, cochés dans `pitch.md` ; 5 / 6 critères de sortie cochés dans `plan.md`.
- **Non livré** : 1 — la durée de la page entière sur un compte de 650 flux n'est pas mesurée.
- **Dette** : 3 items, dont 0 critique.

L'index partiel des lus, prévu sous condition, est entré, couvrant ; la review a ajouté un marqueur des articles d'avant l'abonnement et compté les flux dans les places que la session lit. Reste à mesurer la page en production.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| Index partiel `(account_id, published_at) WHERE read_at IS NOT NULL`, seulement au-delà de 50 ms | Index couvrant `(account_id, published_at, feed_id, read_at) WHERE read_at IS NOT NULL AND before_subscription = 0` | Reçus en 231 ms par une jointure par ligne ; comptés par flux, 29 à 50 ms à chaud et 106 ms à froid sans l'index, 13 à 28 ms avec ; `read_at` rend l'index couvrant (implem) | `plan.md` §Approche retenue, §Modèle de données |
| Migration générée | Deux migrations écrites à la main | La diff de DBAL reconstruisait `account_article` sans les `WHERE` des index partiels (implem) | `plan.md` §Modèle de données |
| Requête par ligne sur le modèle de `countByFeed` | Lignes lues par l'index de chaque état en `UNION ALL`, comptées par flux avant la jointure | Mesure (implem) | `plan.md` §Approche retenue |
| Les articles d'avant l'abonnement n'ont pas d'état | Colonne `before_subscription` posée par `open()` et `shelve()`, retirée par une arrivée | [BUG] Un article d'avant l'abonnement que le lecteur ouvre compte comme reçu et lu (review) | `plan.md` §Approche retenue, §Modèle de données ; `pitch.md` §Règles métier (règle 1) |
| Flux comptés dans tout l'index | Flux de la ligne comptés dans `Subscriptions::readablePlaces()` | [ROBUSTESSE] Les totaux comptent tout l'index, la liste et ses pastilles les seuls abonnements que la session lit (review) | `plan.md` §Approche retenue ; `pitch.md` §Règles métier (règle 6) |
| Ligne et bloc toujours affichés | Rien sans flux ; le `<details>` passe dans le template de `SubscriptionTotals` | [UX] Un compte sans flux voit une ligne de zéros et « Vue d'ensemble » au-dessus de l'invitation à s'abonner (review) | `plan.md` §Approche retenue, §Périmètre ; `pitch.md` §Règles métier (règle 6) |
| Silence par `FeedRepository`, nombres par place dans `AccountFeedRepository` | Classes de requêtes `SilentFeeds` et `FollowedFeedCounts` | Les deux repositories dépassaient la limite de méthodes de Mago (implem) | `plan.md` §Approche retenue, §Périmètre |
| Premier jour lu d'un flux sans article | Premier jour où une lecture a réussi ; 3 mois au même jour, borné au dernier jour du mois | Règle 10 du pitch ; [BUG] Le seuil des 3 mois du silence glisse de 1 à 3 jours en fin de mois (review) | `plan.md` §Approche retenue |
| `FeedList` placée sous les totaux | `FeedList` rendue d'abord dans un `{% set %}`, la ligne affichée au-dessus | La liste reconstruit l'index que les totaux comptent (implem) | `plan.md` §Approche retenue, §Périmètre |
| Clés binaires liées en `PARAM_LOB` dans le générateur | Base écrite tout en SQL (CTE récursifs, `unhex`, `randomblob`), sans `ANALYZE` | Aucune clé ne passe par PHP ; la production n'a pas de statistiques SQLite (implem) | — |
| Captures en clair et en sombre | Captures en sombre seulement | Le site n'a qu'un thème (implem) | — |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Critère « sur un compte de 650 flux, la liste s'affiche aussi vite qu'avant » et critère de sortie « 30 ms au plus au premier affichage » | Reporté : la base de mesure n'a pas de PDS, la page entière n'a pas été chronométrée ; les requêtes ajoutées prennent ~22 ms à chaud et davantage sous charge sur la machine de mesure | Dette n°1 |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| `Subscriptions::readablePlaces()` | Correctif de review [ROBUSTESSE] | `plan.md` §Périmètre |
| `FeedsOverviewComponentTest` et le trait `FollowsPublishingFeeds` | `SubscriptionsOverviewTest` dépassait la limite de méthodes de Mago (review) | `plan.md` §Périmètre |
| `ReceivedFeedsOrderTest`, `SilentFeedTest` | Classement des 10 flux ; seuil de fin de mois (review [TEST], [BUG]) | `plan.md` §Périmètre |

## Dette technique identifiée

1. **Mesurer la page « Abonnements » en production** — comparer la transaction `/subscriptions` dans Sentry avant et après le déploiement, sur le compte de 650 flux ; vérifier aussi la durée de la migration `Version20261214183409` (point « Hors review »).
2. **[ROBUSTESSE] À la visite qui change l'index, le compteur « Articles » du menu diffère des non-lus de la ligne** — `app/templates/subscriptions/index.html.twig:94` — le menu est rendu avant la liste (préexistant, toutes les pages qui reconstruisent l'index) ; les deux s'accordent dès la visite suivante. Laissé en dette : le corriger touche le rendu du menu, hors de la story.
3. **Lignes d'avant la migration** — les articles d'avant l'abonnement ouverts avant `Version20261214183409` comptent comme reçus pendant 30 jours ; rien à faire, ils sortent de la période d'eux-mêmes.

## Leçons apprises

- **Le planificateur de SQLite sans statistiques joint ligne à ligne** : compter par flux avant de joindre `account_feed` a ramené 231 ms à quelques dizaines, comme les comptes de la 016 ; à essayer avant tout index.
- **Un index partiel n'est couvrant que si les colonnes de son `WHERE` y sont, sauf celles égales à une constante** : `read_at IS NOT NULL` oblige à mettre `read_at` dans l'index, `before_subscription = 0` non.
- **« Sans ligne » ne veut pas dire « sans état » dans `account_article`** : `open()` et `shelve()` créent des lignes pour des articles d'avant l'abonnement ; une requête qui suppose le contraire compte trop.
- **Les mesures sur ce portable varient d'un facteur 3** : comparer dans le même processus et consigner des fourchettes, pas une médiane isolée.
