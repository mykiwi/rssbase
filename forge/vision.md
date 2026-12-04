# Vision — RssBase

> Pitch en une phrase : RssBase est un lecteur RSS ouvert à tout compte AT Protocol, qui résout la captivité des abonnements et des favoris en les stockant dans le PDS AT Protocol de l'utilisateur, via un lexicon ouvert.

_Document vivant — enrichi au fil du cycle de vie, refondu lors d'un pivot stratégique. Date de dernière mise à jour : 2026-12-04._

_Glossaire des notions de l'interface : [`glossaire.md`](glossaire.md)._

## Changelog

| Date | Nature | Axe | Motif |
|------|--------|-----|-------|
| 2026-11-20 | Création | — | Vision initiale |
| 2026-11-20 | Éditer | Hypothèses | H4 : état de lecture = date du dernier article vu par flux, pas un marqueur par article |
| 2026-11-21 | Éditer | Métriques | North Star réduite à une condition : abonnements et favoris sont dans le PDS via AT Protocol, l'état de lecture n'y est pas obligatoire. Les conditions d'usage (30 jours) et de second client sont retirées |
| 2026-11-21 | Éditer | Audience | Plus de limite à un utilisateur en V1 : tout titulaire d'un compte AT Protocol peut utiliser RssBase. Seuils et horizons réalignés |
| 2026-11-22 | Éditer | Notes pour les features à venir | Pointeur « Login AT Protocol » annoté de la story qui le porte, sync post-livraison de la story 002-f-connexion-atproto |
| 2026-11-24 | Éditer | Notes pour les features à venir | Pointeur « Login AT Protocol » annoté de la seconde story qui le porte, sync post-livraison de la story 004-f-connexion-guidee |
| 2026-11-22 | Éditer | Notes pour les features à venir | Pointeur « Lexicon des abonnements » annoté de la story qui le porte, sync post-livraison de la story 003-f-abonnement-flux |
| 2026-11-24 | Éditer | Hypothèses critiques | Statut de H2 : aucun lexicon communautaire adopté, relevé au cadrage, sync post-livraison de la story 003-f-abonnement-flux |
| 2026-12-01 | Éditer | Hypothèses critiques | H1 : spaces en bêta publique, vérifiés sur la spec et par sondes anonymes, essai réel à faire. H2 : la copie des abonnements Skyreader est abandonnée, cadrage de la story 007-f-bascule-public-prive |
| 2026-12-01 | Éditer | Principes produit | Principe 3 : le privé se choisit aussi dès l'abonnement, et « privé » veut dire non public, sans chiffrement |
| 2026-12-01 | Éditer | Risques externes, Notes pour les features à venir | Le risque des spaces devient leur maturité et leur présence chez les fournisseurs ; pointeurs de la bascule et de la migration annotés de la story 007-f-bascule-public-prive |
| 2026-12-02 | Éditer | Hypothèses critiques | H1 : essai réel réussi sur Eurosky, Bluesky non essayé, sync post-livraison de la story 007-f-bascule-public-prive |
| 2026-12-02 | Éditer | Notes pour les features à venir | Pointeurs de la bascule et de la migration annotés livrés, sync post-livraison de la story 007-f-bascule-public-prive |
| 2026-12-03 | Éditer | Pitch, Problème, Proposition de valeur, Métriques, Principes produit, Anti-objectifs, Hypothèses critiques, Notes pour les features à venir | L'état de lecture reste chez RssBase, une marque par article, sans export ni migration : exception durable aux principes 1 et 3 et à l'anti-objectif « pas de donnée captive », H4 invalidée, cadrage de la story 008-f-marquer-lu |
| 2026-12-04 | Éditer | Notes pour les features à venir | Pointeur « Import OPML » annoté de la story qui le porte, sync post-livraison de la story 009-f-import-opml |

## Le problème

Les abonnements, l'état lu/non-lu et les favoris d'un lecteur RSS vivent dans la base du lecteur. Changer de lecteur, ou le voir fermer, fait perdre l'historique ; seul l'OPML des abonnements survit, et encore quand l'export existe.

**Comment c'est résolu aujourd'hui** : FreshRSS ou Miniflux en self-hosted, ou un service hébergé (Feedly, Inoreader).
**Pourquoi c'est insuffisant** : même en self-hosted, la donnée reste prisonnière du schéma d'une application. Aucun autre client ne peut relire les favoris, ni les abonnements quand l'export manque, sans passer par l'API propriétaire de ce lecteur.
**Ampleur** : lecture quotidienne ; le coût se paie d'un coup, à chaque changement de lecteur.

## L'audience

### Utilisateur principal

- **Persona** : toute personne qui a un compte AT Protocol (Bluesky ou un autre fournisseur) et lit des flux RSS tous les jours, aujourd'hui dans FreshRSS, Miniflux ou un service hébergé. L'auteur du projet est le premier d'entre eux.
- **Volume cible** : non défini. Aucune limite au nombre d'utilisateurs.
- **Ce qui la bloque aujourd'hui** : ses données de lecture ne sont pas portables.

### Utilisateurs secondaires

Les personnes sans compte AT Protocol : elles en créent un chez un fournisseur avant d'entrer.

### Hors cible explicite

Qui veut se connecter autrement que par AT Protocol : RssBase n'a pas de compte maison.

## La proposition de valeur

### Bénéfice utilisateur

Changer de lecteur sans perdre ses abonnements ni ses favoris : ils restent dans le PDS de l'utilisateur, relisibles par n'importe quel client qui implémente le lexicon. L'état de lecture reste chez RssBase et ne suit pas.

### Pourquoi nous, plutôt qu'eux

FreshRSS, Miniflux et Feedly stockent la donnée chez eux. RssBase stocke chez l'utilisateur les abonnements et les favoris.

### Unfair advantage

Un lexicon AT Protocol ouvert et documenté pour les données d'un lecteur RSS. Un concurrent ne peut pas copier cette portabilité sans changer son modèle de stockage.

## Métriques de succès

### North Star

Les abonnements et les favoris de l'utilisateur sont dans son PDS, écrits par RssBase via AT Protocol. Aucun ne vit seulement dans la base de RssBase. L'état de lecture n'y est pas : il reste dans la base de RssBase (principe 1).

### Métriques secondaires

- **Acquisition** : nombre de comptes AT Protocol qui se sont connectés au moins une fois.
- **Activation** : import complet de l'OPML existant et première session de lecture dans RssBase.
- **Rétention** : nombre de jours consécutifs de lecture dans RssBase.
- **Monétisation** : sans objet.

### Seuils

- À 6 mois : North Star atteinte pour les abonnements et les favoris.
- À 1 an : preuve d'interop par un second client.
- À 3 ans : non défini.

### Signal d'arrêt

L'ancien lecteur est rouvert pour lire au quotidien.

## Principes produit

1. **La donnée appartient au PDS** — une feature qui stocke de la donnée utilisateur ailleurs que dans le PDS ou un space doit avoir un export et une migration prévue, sinon elle ne passe pas. Seule exception, durable : l'état de lecture, une marque par article gardée dans la base de RssBase, sans export ni migration, car l'écrire dans le compte coûterait une écriture par article lu.
2. **Le lexicon est un contrat public** — il est documenté et versionné. Un changement cassant demande une nouvelle version, jamais une modification silencieuse.
3. **Public ou privé se choisit donnée par donnée** — les abonnements sont publics par défaut, l'utilisateur peut choisir le privé à l'abonnement ou basculer chacun ensuite ; les favoris sont privés, dans les spaces AT Protocol. L'état de lecture est privé lui aussi, gardé par RssBase et visible du seul compte. « Privé » veut dire non public : l'accès est contrôlé, le contenu n'est pas chiffré.
4. **Chronologique, pas de tri caché** — aucun ordre d'affichage que l'utilisateur ne peut pas expliquer.

## Anti-objectifs

- **Pas d'algorithme de tri** — pas de feed « recommandé pour toi » opaque ; l'ordre est chronologique.
- **Pas de donnée captive** — aucune donnée utilisateur ne peut rester bloquée dans la base de l'app. La base locale n'est tolérée que comme stockage temporaire, exportable, avec une migration vers le PDS ou les spaces prévue. Exception assumée : l'état de lecture (principe 1).

## Hypothèses critiques

| # | Hypothèse | Comment l'invalider | Statut |
|---|-----------|---------------------|--------|
| 1 | Les spaces AT Protocol (données privées) sont disponibles et utilisables depuis PHP dans le délai de la V1 | Vérifier l'état de la spec et des implémentations PDS/SDK avant le premier plan technique. Plan B acté : stockage local temporaire, puis migration | En partie levée le 2026-12-01 : bêta publique ouverte. D'après la spec et le serveur de référence, un espace personnel s'utilise depuis PHP sans nouvelle brique cryptographique. Sondes anonymes : présents chez Eurosky, NPMX et un PDS de Bluesky, non détectés sur `blacksky.app`. Essai réel du 2026-12-02 sur un compte Eurosky (story 007) : autorisation accordée, espace créé à la première écriture, écriture, relecture et suppression réussies depuis PHP. Non essayé sur un compte Bluesky ; un fournisseur qui refuse l'autorisation retombe sur le stockage local |
| 2 | Un lexicon communautaire pour les flux RSS existe et peut être réutilisé | Rechercher les lexicons existants pendant le cadrage technique ; s'aligner dessus plutôt qu'en inventer un | Invalidée au cadrage de la story 003 : aucun format commun adopté, Skyreader et Glean publient chacun le leur. RssBase publie `io.rssbase.feed.subscription`, aux noms de champs de Skyreader, et copie les abonnements Skyreader à la première connexion. Cette copie est abandonnée au cadrage de la story 007, qui porte son retrait |
| 3 | Le « social » du second temps apporte une valeur réelle. Contenu non défini ; recommandation : parcourir et suivre les abonnements publics des comptes suivis | Définir le contenu après la V1, puis le prototyper | À tester |
| 4 | L'état de lecture se réduit à un curseur par flux : la date du dernier article vu, au lieu d'un marqueur par article. Une écriture par flux lu garde le volume d'écritures dans le PDS ou le space négligeable. Contrepartie : impossible de garder un article plus ancien en non-lu, les favoris couvrent ce besoin | Pendant la V1, noter chaque fois qu'un article plus ancien que le curseur aurait dû rester non-lu ; si ça arrive régulièrement, revoir le modèle | Invalidée le 2026-12-03 au cadrage de la story 008 : l'état de lecture devient une marque par article, gardée chez RssBase. Avec des listes du plus récent au plus ancien, marquer une page comme lue en avançant un curseur par flux aurait marqué lus des articles plus anciens jamais vus |

## Risques externes

- **Maturité des spaces AT Protocol** : la bêta publique a ouvert le 2026-12-01, ses détails peuvent encore changer, et tous les fournisseurs ne l'ont pas. Mitigation : stockage local temporaire, exportable, et migration automatique vers le compte (principe 1).
- **Évolution du protocole AT** : changements de spec OAuth ou de format des records. Mitigation : lexicon versionné (principe 2).

## Horizons

### 3-6 mois

V1 ouverte à tout compte AT Protocol, qui remplace FreshRSS ou Miniflux au quotidien. Lexicon publié et abonnements publics dans le PDS.

### 1 an

Preuve d'interop par un second client.

### 3 ans

Couche sociale, au contenu à définir (hypothèse 3).

## Notes pour les features à venir

- Login AT Protocol (OAuth). → stories `002-f-connexion-atproto`, `004-f-connexion-guidee` (suggestions de comptes et confirmation)
- Import OPML depuis FreshRSS ou Miniflux. → story `009-f-import-opml`
- Lexicon des abonnements et des favoris. → story `003-f-abonnement-flux` (abonnements)
- Bascule public/privé par abonnement. → story `007-f-bascule-public-prive` (livrée)
- Migration du stockage local temporaire vers les spaces. → story `007-f-bascule-public-prive` (livrée, pour les abonnements privés)
- Script ou client de preuve d'interop.
- Social : parcourir et suivre les abonnements publics des comptes suivis (à confirmer).
