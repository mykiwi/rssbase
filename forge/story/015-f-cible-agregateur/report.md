# Report — Les flux de la catégorie « aggregator » mènent aux articles qu'ils relaient

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/015-f-cible-agregateur/`
> **Amont** : `pitch.md` · `plan.md` · `review.md`

## Synthèse

- **Écarts** : 7. Tous sont réalignés dans `plan.md` et `pitch.md`.
- **Critères** : 12 / 12 critères d'acceptation, cochés dans `pitch.md`, et 8 / 8 critères de sortie, cochés dans `plan.md`.
- **Non livré** : aucun.
- **Dette** : 2 items, aucun critique.

Un écart vient de la relecture indépendante du diff : le rattrapage tourne après la boucle des lectures, et non pendant. Les autres viennent des seuils de Mago, qui ont découpé le code autrement que prévu. Reste un test du rattrapage sous lectures concurrentes, et un coût antérieur de la liste d'une catégorie.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| Rattrapage dans `ReadingResult::apply`, avant l'écriture des articles | `ReadingResult::catchUp`, appelé par `RefreshFeedsHandler` après la boucle des lectures, et par `FirstReading` après son unique lecture | Relecture indépendante du diff : `apply` tourne pendant que jusqu'à 5 autres transferts du lot sont en cours, et un long rattrapage les ferait expirer (faux échecs `timeout` sur des flux sains). | `plan.md` §Approche retenue, §Mécanismes mobilisés, §Périmètre, §Ordre d'exécution, §Risques |
| Requêtes du rattrapage dans `ArticleRepository` | Classe `ArticleTargetRows`, adresses lues en flux | Seuil `too-many-methods` de Mago sur `ArticleRepository`. La lecture en flux borne la mémoire du rattrapage. | `plan.md` §Périmètre |
| Icônes des cibles dans `ArticleRecorder` | Classe `LinkedSiteIcons`, qui remplace `SiteIcons` dans le constructeur | Seuils `excessive-parameter-list` et `cyclomatic-complexity` de Mago sur `ArticleRecorder`. | `plan.md` §Périmètre |
| Index absent sur `account_feed_category.feed_id`, à ajouter si l'EXPLAIN le demande | Index existant `IDX_B9BFB2D551A5BC03`, utilisé d'après l'EXPLAIN ; aucun index ajouté | Le plan avait mal lu le schéma. | `plan.md` §Risques |
| Captures « en clair et en sombre » | Captures dans le thème sombre seulement | Le site de lecture n'a que le thème sombre (`class="dark"` dans `base.html.twig`). | `plan.md` §Critères de sortie |
| Règle 4 : seul un article dont l'adresse reste sur le site du flux cherche sa cible | Un article sans adresse la cherche aussi, sans « Voir sur » | Décision prise au plan, à la question « Sans adresse ». | `pitch.md` §Règles métier (4, 11) |
| Question ouverte du pitch, l'ancienne adresse | Tranchée en (a) | La cible se calcule à la lecture de l'ancien flux, contre son site. | `pitch.md` §Questions ouvertes |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Aucun | | |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| `ArticleBodies::forget()` filtre les fichiers existants au lieu de boucler, à comportement identique | Laisser à `contentsOf()` la place que le seuil de complexité de Mago refusait à la classe | `plan.md` §Périmètre |
| `LinkedSite::nameOf()` | Le nom du site de l'entrée pour « Voir sur », sorti d'`ArticleLine` sous le seuil de complexité de Mago | `plan.md` §Périmètre |
| Le rattrapage saute les articles sans contenu | Un article sans contenu n'a pas de ligne dans le fichier, et sa cible est déjà nulle | `plan.md` §Approche retenue |

## Dette technique identifiée

1. **[TEST] Aucun test ne vérifie que le rattrapage d'un lot attend la fin de ses transferts** — `app/src/Feed/Refresh/RefreshFeedsHandler.php:44` — le scénario dépend de la durée réelle des transferts, que le faux réseau ne reproduit pas. Un test pourrait compter les lectures d'un lot de deux flux et vérifier que la cible du premier n'est écrite qu'après la fin du second.
2. **La liste d'une catégorie prend 14 à 40 ms** sur la base de mesure (30 000 non-lus, 5 flux dans la catégorie), avec ou sans la cible. Son filtre `EXISTS` parcourt les non-lus du compte dans l'ordre des dates jusqu'à trouver une page. Le coût est antérieur à la story ; à mesurer en production avant d'y toucher.

## Leçons apprises

- **Les seuils de Mago dessinent le code** : `ArticleBodies`, `ArticleRecorder`, `ArticleRepository` et `ArticleLine` étaient à leur limite de complexité, de paramètres ou de méthodes. Un plan qui ajoute une méthode à une classe de ce domaine doit vérifier sa marge avec `mago lint`, ou prévoir la classe à part.
- **Tout travail dans `ReadingResult::apply` retient les transferts en cours du lot** : les lectures attendues vont par 50, 6 à la fois, et un transfert n'avance que pendant `stream()`. Un travail long et proportionnel à la taille d'un flux passe après la boucle de `RefreshFeedsHandler`.
