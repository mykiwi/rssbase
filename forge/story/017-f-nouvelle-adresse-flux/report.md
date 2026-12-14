# Report — Un flux qui ne répond plus propose sa nouvelle adresse, sans jamais la changer seul

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/017-f-nouvelle-adresse-flux/`
> **Amont** : `pitch.md` · `plan.md` · `review.md`

## Synthèse

- **Écarts** : 14 — 11 réalignés dans `plan.md`/`pitch.md`, 3 laissés tels quels.
- **Critères** : 20 / 20 atteints, cochés dans `pitch.md` ; 7 / 7 critères de sortie cochés dans `plan.md`.
- **Non livré** : 1 test prévu, couvert autrement.
- **Dette** : 3 items, dont 0 critique.

La règle des candidats a dérivé le plus : une relecture indépendante y a trouvé trois défauts (adresse d'abonnement reproposée, flux des commentaires pour un flux jamais lu, pas de contrôle du site), corrigés avant la livraison. Le reste suit les seuils de Mago et la mesure des requêtes. Restent la reprise sur une copie de la production et la surveillance des premières recherches.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| Un candidat sur le même site (`LinkedSite::nameOf`) ou annoncé | Annoncé, ou sur le site du flux ou là où ses pages redirigent ; jamais une adresse du flux en échec, celle de ses abonnements comprise (`Candidates`) | Relecture indépendante : l'adresse d'origine d'un abonnement, laissée par une redirection permanente, revenait comme suggestion, et un `/feed` redirigé vers un autre hôte passait sans contrôle (commit `24b0b2f`) | `plan.md` §Approche retenue, `pitch.md` §Règles métier (7) |
| Recoupement sur toutes les entrées | Une entrée dont l'adresse a un fragment (`#comment-12`) ne compte pas | Sinon le flux des commentaires partageait les articles (implémentation) | `plan.md` §Approche retenue, `pitch.md` §Règles métier (7.1) |
| Flux jamais lu : le seul flux annoncé, hors flux en échec | Le flux en échec compte parmi les annoncés | Relecture indépendante : une page qui annonce l'ancien flux et celui des commentaires proposait les commentaires | `plan.md` §Approche retenue, `pitch.md` §Règles métier (9) |
| Recoupement dans `ArticleRepository` | `App\Repository\SharedArticles`, avec `+feed_id` lié en entier | `ArticleRepository` dépassait la limite de méthodes de Mago ; sans statistiques, SQLite prenait l'index du flux (33 ms contre 5 ms sur 20 000 articles) | `plan.md` §Périmètre, §Stratégie de test |
| `AddressSearch` seul | `AddressSearch`, `SiteAddresses`, `Candidates`, `Kinship` | Seuils de complexité de Mago | `plan.md` §Périmètre |
| « Utiliser » par `feeds_edit?suggestion=1` | Route `feeds_edit_suggestion` | Mago refuse le paramètre booléen ; aucune donnée de la requête n'entre dans le formulaire | `plan.md` §Approche retenue, §Périmètre |
| `SubscriptionEdit` passe la fusion à `SubscriptionMerge` | Le contrôleur choisit ; `SubscriptionEdit::save` public, `AddressChange::merged` fait l'index, le mémo et la suppression | Éviter une dépendance circulaire entre `SubscriptionEdit` et `SubscriptionMerge` (implémentation) | `plan.md` §Approche retenue, §Périmètre |
| Champ caché `merge` booléen | `merge` porte la clé du flux proposé ; la proposition ne s'affiche que si l'adresse postée le nomme | Relecture indépendante (fusion dans un autre flux après un changement d'adresse) et review **[UX]** proposition affichée après un changement d'adresse | `plan.md` §Approche retenue, §Périmètre |
| Compteur `feed.address_suggestion.used` dans `SubscriptionEdit` | `App\Subscription\SuggestionUse`, appelé pour un changement d'adresse comme pour une fusion | Les deux chemins passent par `AddressChange` (implémentation) | `plan.md` §Mécanismes mobilisés, §Périmètre |
| « Ignorer » : option (a), une balise `<style>` | Une feuille construite et adoptée par le document | Variante de l'option (a), hors du DOM que Live réécrit (implémentation) | `plan.md` §Questions ouvertes, §Approche retenue |
| « Actualiser » ne relance pas la recherche | « Actualiser » l'envoie quand elle est due, comme toute lecture, sans l'avancer | Review **[DOC]** « Refresh adds no search » ambigu | `pitch.md` §Règles métier (4) |
| 15 s par document, 30 s au plus | Concurrence 8, pour qu'une vague parte d'un coup | Tenir la borne de 30 s avec 7 documents en première vague (implémentation) | — |
| « Utiliser » sur la page du flux | Seulement pour une session qui peut écrire, comme sur la ligne | Relecture indépendante (commit `83548e0`) | — |
| Libellé « Filtrer par catégorie » | « Filtrer les abonnements », la barre portant aussi « En échec (N) » | Implémentation | — |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Test « aucune recherche pour un flux qu'aucun compte n'a lu en 30 jours » (`SearchFeedAddressTest`) | Abandonné : la recherche ne part que d'une lecture, et `RefreshDueFeedsTest` prouve que ces flux ne sont pas lus | Aucune |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| `Feed::isAt()` | Reconnaître le flux sous ses deux adresses (correctif de la relecture) | `plan.md` §Périmètre |
| `Categories::union()` | Les catégories des deux abonnements, au-delà de 10, que la proposition montre | `plan.md` §Périmètre |
| `FeedStatistics::canWrite()` | « Utiliser » réservé à qui peut écrire | `plan.md` §Périmètre |
| `AddressSearchBoundsTest`, `SearchesTheSite`, `FailingFeedsFilterTest`, `MergeSubscriptionsTest` | Classes de test découpées sous la limite de méthodes de Mago | `plan.md` §Périmètre |

## Dette technique identifiée

1. **Reprise de `failing_since` non jouée sur une copie de la production** — `app/src/Migrations/Version20261214110829.php` — avant le déploiement, migrer une copie de `data.db` puis `SELECT failure, COUNT(*), MIN(failing_since) FROM feed WHERE failure IS NOT NULL GROUP BY failure` (point « Hors review »).
2. **Premières recherches non observées** — après le déploiement, lire `feed.address_search` dans Sentry et la durée des messages du transport `feeds` dans `/admin/messenger`, pour voir si une recherche de 30 s fait attendre les lectures `feeds_now` (point « Hors review »).
3. **[TEST] Aucun test à deux lecteurs du même flux en panne** — `app/tests/Functional/FailingFeedSuggestionTest.php` — le critère est coché sur la lecture du code (la suggestion vit sur le flux, un changement d'adresse ne touche que le compte de la session) ; un test le fixerait.

## Leçons apprises

- **Les adresses d'un flux sont deux** : `feed.url` suit les redirections permanentes, la clé des abonnements reste celle de l'adresse d'origine. Toute règle qui exclut « le flux lui-même » doit exclure les deux (`Feed::isAt`).
- **SQLite sans `ANALYZE` choisit l'index le plus étroit en colonnes, pas en lignes** : `+feed_id` force l'index des clés, et la colonne sans affinité exige un paramètre lié en entier, sinon la comparaison échoue en silence.
- **Les seuils de Mago dessinent les classes** : méthodes par classe, complexité, paramètre booléen d'une action. Un plan qui met une logique de recherche ou de classement dans une seule classe la verra découpée ; autant le prévoir.
- **Un import Twig ne se voit pas dans le contenu d'un composant** (`<twig:ui:Item:Group>`) : l'importer à l'intérieur.
- **Une relecture indépendante de la règle métier la plus fine a payé** : trois défauts de la règle des candidats, invisibles aux tests écrits par l'auteur.
