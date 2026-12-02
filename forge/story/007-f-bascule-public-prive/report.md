# Report — Suivre un flux en privé et choisir la visibilité de chaque abonnement

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/007-f-bascule-public-prive/`
> **Amont** : `pitch.md` · `plan.md` · `review.md`

## Synthèse

- **Écarts** : 14 — 12 réalignés dans `plan.md`/`pitch.md`, 2 laissés tels quels.
- **Critères** : 24 / 26 atteints, cochés dans `pitch.md` ; 10 / 11 critères de sortie cochés dans `plan.md`.
- **Non livré** : 3 éléments non prouvés ou non mesurés, aucun abandon.
- **Dette** : 4 items, dont 0 critique.

Le livré suit le plan, avec un essai réel en production au lieu d'un script, un découpage plus fin imposé par Mago, et une revue qui a ajouté le repli quand le fournisseur refuse l'autorisation et un client XRPC commun. Restent un compte Bluesky et une lecture par un outil tiers.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| Essai réel par un script jetable, Eurosky **et** Bluesky | Page `/admin/spaces` en production, Eurosky seulement | Un essai en production avec la vraie session ; Bluesky écarté par l'utilisateur | `plan.md` §Ordre d'exécution, étape 1 (déjà consigné) |
| Scope avec `action=update` | Scope sans `action=update` | RssBase ne modifie jamais un abonnement : moindre privilège (review [PLAN]) | `plan.md` §Mécanismes mobilisés |
| Un refus du scope traité comme un refus de l'utilisateur | Un fournisseur qui répond `invalid_scope` vaut un fournisseur sans spaces | Arbitrage de l'utilisateur en review ([PLAN], `e8933a9`) | `pitch.md` règle 16 |
| Retenir l'accès demandé dans `PendingAuthorization`, `GrantedAccess`, `AtProtoAuthenticator` | `PushedAuthorization` et `SpacesRefusal` en session | Ne pas changer un objet sérialisé en session au déploiement, et les seuils de Mago | `plan.md` §Fichiers à modifier |
| Bascule dans `FeedList` | D'abord un composant par ligne, puis `FeedList` avec le trait `ChangesVisibility` | Review [PERF] ; le trait tient `FeedList` sous les seuils de Mago | `plan.md` §Mécanismes mobilisés |
| Purge dans `FeedRepository` et `ArticleRepository`, avec index | `FeedRepository::eraseForgotten()` seul, sans index | Mesuré : 9 ms pour 50 000 flux par minute, un index aurait reconstruit la table | `plan.md` §Fichiers à modifier |
| `make:migration` | `doctrine:migrations:diff` | MakerBundle absent du projet | — |
| `WriteAnswer` | `PdsAnswer`, puis dans `App\AtProto\Xrpc` | Sert aussi au space ; client commun (review [ARCHI]) | `plan.md` §Fichiers à modifier |
| Tests nommés par classe | Tests nommés par parcours, `SpaceClientTest` et `SpaceProbeTest` en unit | Mêmes cas, regroupés ; non tracé au-delà | `plan.md` §Fichiers à créer |
| « Approuver de nouveau » revient à la page d'origine | Revient sur « Abonnements », saisie remplie | Règle 11 du pitch | — |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Critère « un abonnement privé se lit avec un outil tiers autorisé » | Non prouvé : aucun client tiers n'a lu la bibliothèque ; le lexicon est publié | Dette n°1 |
| Critère « après un refus, les abonnements privés reviennent après l'accord » | Non prouvé de bout en bout : le retrait et le bandeau sont testés, le retour par l'index aussi, pas l'enchaînement | Dette n°2 |
| Critère de sortie « `EXPLAIN` avant et après » | L'avant n'est mesuré que pour la purge | Aucune : les plans d'après passent tous par un index |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| Page `/admin/spaces` et `SpaceTrial` | Essai réel en production (étape 1) | `plan.md` §Fichiers à créer |
| `LibraryAccess` et `LibraryState`, `SpacesRefusal` | Un seul état de la bibliothèque, refus du fournisseur (review) | `plan.md` §Fichiers à créer |
| `App\AtProto\Xrpc`, `RecordPages` | Client commun au dépôt et au space (review [ARCHI]) | `plan.md` §Fichiers à créer |
| `LibraryNotices` et le bandeau sur « Articles » | Règle 13 visible là où mène la connexion (review [UX]) | `plan.md` §Fichiers à créer et à modifier |
| Classes `Copies`, `Stores`, `FollowFeed`, `SpaceAnswer`, `PrivateNotice`… | Seuils de Mago et contrat des messages (review [CONV]) | `plan.md` §Fichiers à créer |

## Dette technique identifiée

1. **Lecture de la bibliothèque par un client tiers** — faire lire `io.rssbase.feed.library` par un autre client AT Protocol autorisé, puis cocher le critère du pitch.
2. **Retour des abonnements privés après un nouvel accord** — test fonctionnel : refus, puis approbation, puis les flux privés et leurs articles reviennent.
3. **Compte Bluesky** — essayer `/admin/spaces` avec un compte `bsky.social` : autorisation accordée, ou `invalid_scope` et repli chez RssBase.
4. **Essai en production des correctifs de review** — connexion, abonnement privé, bascule avec Échap, « Annuler », `/admin/spaces` sur Eurosky, les écritures du dépôt passant désormais par `AuthorizedXrpc` (`review.md` §Hors review).

## Leçons apprises

- **Les seuils de Mago dessinent le découpage** : un plan qui ajoute des actions à un composant Live ou des paramètres à un objet doit prévoir où elles iront (trait, composant à part), sinon l'implémentation découvre le découpage en route.
- **Un objet sérialisé en session est un contrat** : ajouter une propriété à `PendingAuthorization` aurait cassé les connexions en cours au déploiement ; un drapeau de session à part l'évite.
- **Un relecteur qui n'a pas écrit le code trouve d'autres choses** : la seconde relecture a trouvé un défaut de conception (refus du fournisseur) que la première, centrée sur la sécurité, n'avait pas vu.
