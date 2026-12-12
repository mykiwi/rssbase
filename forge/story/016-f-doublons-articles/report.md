# Report — Un article qui arrive par plusieurs flux ne s'affiche qu'une fois

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/016-f-doublons-articles/`
> **Amont** : `pitch.md` · `plan.md` · `review.md`

## Synthèse

- **Écarts** : 15 — 8 réalignés dans `plan.md`, 7 laissés tels quels.
- **Critères** : 20 / 20 atteints, cochés dans `pitch.md` ; 8 / 9 critères de sortie cochés dans `plan.md`.
- **Non livré** : 1 vérification (`--dry-run` de la seconde migration).
- **Dette** : 3 items, dont 1 critique.

Le modèle a gagné une colonne dénormalisée (`copy_feeds`) pour tenir les comptes sous 50 ms, et les migrations ont quitté `postUp` pour se lire en entier. La review a trouvé deux défauts de tenue à jour, corrigés avec leurs tests. Reste à vérifier la seconde migration en `--dry-run` et à sauvegarder `/data` avant le déploiement.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| Comptes par flux et barre des catégories qui déplient les copies à la lecture | Colonne `copy_feeds` (liste JSON des flux qui ont une copie), écrite par le calcul de la copie montrée | Choix de l'utilisateur à l'implémentation : 229 ms → 20 ms pour la barre, 78 ms → 12 ms par flux, sur 4 038 lignes à plusieurs copies | `plan.md` §Mécanismes mobilisés, §Modèle de données |
| Clés et conversion calculées en `postUp` | Fonctions SQLite enregistrées dans `up()`, conversion en instructions SQL ordonnées dans `up()` et `down()` | Index construits après le calcul : 19 → 10 s pour les clés, 11,5 → 5,4 s pour la conversion ; tout le SQL se lit en `--dry-run` | `plan.md` §Mécanismes mobilisés |
| Index partiels déclarés dans le mapping | Mapping sans `WHERE`, `WHERE` écrit par la migration | DBAL n'écrit pas d'index partiel pour SQLite, et son comparateur verrait un écart à chaque diff | `plan.md` §Mécanismes mobilisés |
| Un seul fragment SQL dans `ArticleCopies` | Fragment dans `ArticleCopy`, écritures dans `ArticleCopies` | Limite de méthodes de Mago ; une seule définition de la copie | `plan.md` §Périmètre |
| Autres sources dans `AccountArticleRepository` | `ArticleSources` et `ArticleSource` | Limite de méthodes de Mago | `plan.md` §Périmètre |
| Tenue à jour des mémos dans `MovedFeedRepository` | `MovedFeedRepository` inchangé | Un mémo ne naît que par `AccountFeedRows::moved()`, qui rafraîchit déjà l'ancienne et la nouvelle adresse | `plan.md` §Périmètre |
| `MarkedPage` gardé par adresse | `MarkedPage` garde les ids, « Annuler » résout les clés au moment de l'annulation | Même effet, sans changer le prop signé du composant | `plan.md` §Périmètre |
| Glossaire et `stack.md` par `/forge:glossary` et `/forge:stack` | Par `/forge:sync` | Ces skills n'étaient pas disponibles dans la session d'implémentation | `plan.md` §Périmètre |
| `ArticleCopies` à l'étape 3 | Créé dès l'étape 2, avec les arrivées et l'entrée dans l'index | La conversion de l'étape 2 a besoin de la règle 7 | — |
| Lecteurs de listes en dépôts d'entité | Classes `readonly` sur la `Connection`, le trait passe par `connection()` | Les entités `UnreadArticle`, `ReadArticle`, `ShelvedArticle` disparaissent | — |
| `findKnown` renvoie les clés dès l'étape 1 | À l'étape 3, où `record` s'en sert (`EntryRow::$formerKeys`) | Non utilisé avant | — |
| Rattrapage des cibles sur les articles qui ont un contenu | Sur tous les articles du flux, n'écrit que ce qui change | `leaves_site` dépend du site du flux pour tous les articles | — |
| Adresses des articles de test `…/feed.xml#N` | `…/feed.xml/{id}` | Le fragment ne compte plus : toutes les entrées d'un flux de test seraient un seul article | — |
| « Voir sur … » à côté du flux | Entre parenthèses après le flux | Captures sur téléphone : le lien se lisait comme une source à part | — |
| Plan muet sur les comptes existants | Ordres de jointure des comptes par flux et par catégorie forcés | Lenteur antérieure à la story : 8,3 s et 1 s sur la base représentative, sans doublon | — |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Critère de sortie « La migration passe en `up`, `down` et `--dry-run` » | `up` et `down` vérifiés pour les deux migrations ; `--dry-run` lancé pour la première seulement (oublié pour la seconde) | Dette n° 2 |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| `FeedAddress::digest()` | La clé d'un article réutilise le rangement d'une adresse de flux sans changer la clé des records | `plan.md` §Périmètre |
| Re-clé des lignes dont la copie revient sous une autre clé (`ArticleCopies::refreshFeeds()`) | Review [BUG] Une ligne garde une clé qui ne correspond plus à sa copie quand un flux revient dans l'index avec d'autres catégories | — |
| Rafraîchissement des lignes des comptes qui sautent l'arriéré ou suivent une ancienne adresse (`ArticleCopies::addArrivals()`) | Review [BUG] Une arrivée ne rafraîchit pas les lignes existantes des comptes qui sautent l'arriéré du flux, ni des comptes qui le suivent par un mémo d'ancienne adresse | — |
| `KeepsCopies`, `ArticleCopiesIndexTest`, `ArticleCopiesKeyTest` | Limite de méthodes des classes de test ; invariant commun | `plan.md` §Périmètre |

## Dette technique identifiée

1. **Migrations au déploiement** — vérifier `Version20261211231026` en `--dry-run`, sauvegarder `/data` avant le déploiement (la migration supprime `unread_article`, `read_article` et `shelved_article`, que `down()` recrée), et surveiller les 22 s de migrations mesurées sur la base représentative au démarrage du conteneur. **Critique** au prochain déploiement.
2. **[ARCHI] `ReadArticleRepository::connection()` n'existe que pour satisfaire le trait** — `app/src/Repository/ReadArticleRepository.php:126` — l'historique ne pagine pas par `pageOf()`, seul consommateur de `connection()`. Sortir `pageOf()` et sa dépendance du trait commun, ou l'accepter tel quel.
3. **Copies d'une ancienne adresse** — `ArticleCopy::of()` compte comme copies tous les articles d'une ancienne adresse, quand la page du flux ne montre que ceux vus avant le changement d'adresse (`MovedFeedRepository::withOldAddresses`). Décider si les copies suivent la même borne.

## Leçons apprises

- **Le planificateur de SQLite, sans statistiques, choisit mal ses jointures sur `account_article`** : trois requêtes ont demandé un ordre forcé (`CROSS JOIN`, `+colonne`), dont une passée de 600 ms à 20 ms et une de plusieurs minutes à 20 ms. Mesurer sur une base représentative avec des doublons, pas sur la base de test.
- **PDO lie une chaîne en TEXT** : un script de banc qui écrit des clés binaires sans `PARAM_LOB` crée des clés qu'aucune comparaison BLOB ne trouve, et fausse les mesures sans erreur.
- **Un invariant « la table égale un calcul à partir de zéro »** a rendu chaque défaut de tenue à jour démontrable en quelques lignes : la review indépendante en a trouvé deux avec lui.
- **Les limites de Mago dessinent les classes** (méthodes par classe, paramètres) : prévoir au plan la séparation du fragment SQL, des écritures et des lectures.
