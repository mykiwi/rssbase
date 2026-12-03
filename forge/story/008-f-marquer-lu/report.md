# Report — Marquer lus les articles d'une page et retrouver ses articles lus dans l'historique

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/008-f-marquer-lu/`
> **Amont** : `pitch.md` · `plan.md` · `review.md`

## Synthèse

- **Écarts** : 12 — 12 réalignés dans `plan.md`, 0 laissé tel quel.
- **Critères** : 16 / 16 atteints, cochés dans `pitch.md` ; 7 / 7 critères de sortie cochés dans `plan.md`.
- **Non livré** : aucun.
- **Dette** : 3 items, dont 1 critique.

Les limites de Mago ont redessiné le découpage (un service, deux traits, une fonction Twig), deux requêtes ont changé de forme après mesure, et la revue a déplacé l'écriture de `entry_count` dans la transaction des articles et dans la migration de mise en service. Reste à mesurer la mise en service sur le volume de production.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| Étapes 3 et 4 commitées séparément | Un seul commit | `ReadState` sans appelant était retiré du conteneur de test (implem) | — |
| La page des non-lus dans `ArticleRepository` | `UnreadArticleRepository::findLines`, pagination commune dans le trait `ReadsArticleLines` | Limites de Mago sur le nombre de méthodes (implem) | `plan.md` §Approche retenue, §Périmètre |
| Actions de marquage dans `ArticleList` | Trait `MarksPagesRead`, qui porte aussi les curseurs ; service `ArticleLists` pour départager les listes et leurs voisins | Limites de Mago sur les méthodes et les paramètres (implem) | `plan.md` §Approche retenue, §Périmètre |
| Badges par flux dans `FeedList` | Fonction Twig `unread_counts()` (`App\Twig\UnreadCounts`) | Limite de méthodes de `FeedList` (implem) | `plan.md` §Approche retenue, §Périmètre |
| Page d'un flux : la requête existante, enrichie de l'état | Requête d'un seul flux, sans fusion des lignes de tête | Mesure : 0,4 ms contre 1,4 ms (implem, étape 9) | `plan.md` §Approche retenue, §Périmètre |
| Badges par flux par un `GROUP BY` | Un compte par flux suivi sur l'index | Mesure : 4 ms contre 160 ms pour 100 000 non-lus (étape 9) | `plan.md` §Ordre d'exécution (résultat de l'étape 9) |
| `entry_count` écrit par `Feed::succeeded()` | Écrit en SQL par `ArticleRepository::record`, dans la transaction des articles | Review [ROBUSTESSE] `entry_count` écrit après la transaction des articles | `plan.md` §Approche retenue, §Modèle de données |
| Mise en service : les lignes non lues seules ; `entry_count` nul au plus une heure | La migration compte aussi les articles connus de chaque flux, vide ses validateurs, et peut être rejouée | Review [BUG] `entry_count` nul après la mise en service pour un flux qui répond 304 ; [MIGRATION] migration non rejouable | `plan.md` §Approche retenue, §Modèle de données, §Impacts transverses |
| `markPage` garde le curseur de la page sur « Articles » | Après une page atteinte par « Plus récents », la liste repart de sa plus ancienne ligne ; première page quand rien ne suit ; 50 identifiants au plus | Review [UX] marquage depuis « Plus récents » et onglet périmé ; [ROBUSTESSE] identifiants sans limite | `plan.md` §Approche retenue |
| Rubriques de l'en-tête sur une ligne | Sur téléphone, seconde ligne sous le nom et le compte | « Historique » ne tenait pas à 390 points (implem, captures) | `plan.md` §Périmètre |
| `eraseForgotten` ne fait rien quand aucun flux n'est à effacer | Les suppressions passent par l'index `feed_id`, sans test préalable | Mesure : 0,2 ms (étape 9) ; raison de l'abandon du test préalable non tracée | `plan.md` §Périmètre, §Stratégie de test |
| Tests dans `ArticlesTest`, `RefreshDueFeedsTest`, `FollowedFeedsTest`, ajustement d'`ArticlesBrowserTest` | `MarkPageTest`, `UnreadCountTest`, `RefreshFeedHandlerTest`, `FeedStateTest`, `UnreadArticleRepositoryTest` ; `ArticlesBrowserTest` inchangé | Limite de méthodes de `ArticlesTest` (implem) ; le parcours navigateur existant passait sans retouche | `plan.md` §Périmètre, §Stratégie de test |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Aucun | — | — |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| `AddsArticles` rend les articles non lus et compte `entry_count`, comme une lecture | Les tests qui ajoutent des articles en SQL n'auraient plus rien eu dans « Articles » (implem) | `plan.md` §Périmètre |
| Lien « Voir l'historique » dans l'état « Tout est lu » | Règle 15 du pitch, « mène à Historique » | `plan.md` §Périmètre (déjà prévu au template) |
| Correction de `FallbackTest`, comparé à une date écrite en dur | Le test échouait depuis le 2026-12-03, sans rapport avec la story (implem) | `plan.md` §Périmètre |

## Dette technique identifiée

1. **Durée de la migration de mise en service** — `app/src/Migrations/Version20261202235117.php` — relever avant le déploiement le nombre d'abonnements × articles par flux de la production (`review.md` §Hors review) ; 540 000 lignes ont pris 12,7 s sur la copie de mesure, au démarrage du conteneur. **Critique** au déploiement si le volume dépasse largement la mesure.
2. **Première lecture après la mise en service** — sans validateurs, chaque flux est relu en entier une fois ; à surveiller dans Ember ou les journaux du worker pendant l'heure qui suit (`review.md` §Hors review).
3. **Index que Doctrine ajoute aux clés étrangères** — `IDX_…(account_id)` et `IDX_…(article_id)` sur `unread_article` et `read_article`, qu'aucune requête n'utilise et que chaque écriture tient à jour (plan, étape 9). Les retirer demande de remplacer les relations par des colonnes simples.

## Leçons apprises

- **Les limites de Mago dessinent les composants** : au-delà d'une dizaine de méthodes ou de cinq paramètres, un composant Live se découpe en traits avec des méthodes abstraites, comme `ChangesVisibility` et `MarksPagesRead`. Un plan qui ajoute des actions à un composant existant devrait le prévoir.
- **Un compte dérivé d'une lecture HTTP conditionnelle ne se remplit pas tout seul** : une colonne que seule une réponse 200 écrit reste vide tant que le site répond 304. Une migration qui l'ajoute doit la calculer ou vider les validateurs.
- **Les aides de test qui écrivent en SQL masquent l'état de production** : `AddsArticles` remplissait `entry_count`, si bien qu'aucun test ne voyait le cas d'un flux jamais compté. Un test du cas « colonne encore nulle » doit partir de l'état que laisse la migration.
