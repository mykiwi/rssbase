# Product Backlog — RssBase

> Carte des capacités fonctionnelles et backlog priorisé dérivé de `forge/vision.md`.

_Document vivant — enrichi/édité au fil du cycle de vie, refondu lors d'un pivot. Date de dernière mise à jour : 2026-12-14._

_Glossaire des notions de l'interface : [`glossaire.md`](glossaire.md)._

## Changelog

Historique des évolutions structurantes (création, enrichissements, éditions ciblées, pivots). Lecture chronologique. Détails fins dans `git log`.

| Date | Nature | Éléments | Motif |
|------|--------|----------|-------|
| 2026-11-21 | Création | — | Backlog initial dérivé de la vision |
| 2026-11-21 | Éditer | Justifications vision, notes | North Star de la vision reformulée : abonnements et favoris dans le PDS via AT Protocol, état de lecture non obligatoire ; audience ouverte à tout compte AT Protocol |
| 2026-11-22 | Éditer | `connexion-atproto`, note `creation-compte-fournisseur` | La ligne couvre aussi le choix d'un fournisseur pour qui n'a pas de compte (C1.4, P2), livré avec la connexion ; liste des fournisseurs et fournisseur mis en avant tranchés au cadrage, sync post-livraison de la story 002-f-connexion-atproto |
| 2026-11-24 | Enrichir | C2.6, `abonnement-flux`, P3 | Copie des abonnements Skyreader à la première connexion d'un compte sans abonnement RssBase, cadrée et livrée par la story, sync post-livraison de la story 003-f-abonnement-flux |
| 2026-12-01 | Enrichir | C2.7, `bascule-public-prive`, P5 | Repli chez RssBase quand le fournisseur n'a pas les spaces, avec export et déplacement vers le compte, cadrage de la story 007-f-bascule-public-prive |
| 2026-12-01 | Éditer | C2.5, C2.6, P3, workflows, notes | Le privé se choisit aussi dès l'abonnement ; retrait décidé de la reprise Skyreader, qui remettrait en public des flux rendus privés. C2.6 reste en service jusqu'à la livraison de la story 007-f-bascule-public-prive |
| 2026-12-02 | Éditer | notes | H1 levée par l'essai réel d'un espace personnel sur Eurosky, sync post-livraison de la story 007-f-bascule-public-prive |
| 2026-12-02 | Éditer | C2.6 | Reprise Skyreader retirée à la livraison, sync post-livraison de la story 007-f-bascule-public-prive |
| 2026-12-03 | Éditer | C3.4, C3.5, `curseur-lecture`, `favoris`, P4, règles transverses, notes | L'état de lecture devient une marque par article gardée chez RssBase, sans curseur ni écriture dans le compte, après l'édition de la vision ; cadrage de la story 008-f-marquer-lu |
| 2026-12-03 | Enrichir | C3.6, C3.7, `recherche-articles` | Historique des articles lus porté par `curseur-lecture` ; recherche à la Miniflux sortie de la story 008-f-marquer-lu en ligne V2 propre |
| 2026-12-07 | Enrichir | C2.8, C2.9, `modifier-abonnement-categories`, P3, P4, P5 | Modifier un abonnement (titre, adresse, visibilité) et ranger ses flux par catégories, cadrés et livrés hors du backlog par la story, sync post-livraison de la story 010-f-modifier-abonnement-categories |
| 2026-12-07 | Enrichir | C2.10, `statistiques-flux`, P5 | Rythme de publication et rubriques d'un flux sur sa page, cadrés et livrés hors du backlog par la story, sync post-livraison de la story 011-f-statistiques-flux |
| 2026-12-07 | Enrichir | C3.8, `historique-lectures`, P5 | Échecs de lecture d'un flux sur sa page et flux en échec dans l'administration, cadrés et livrés hors du backlog par la story, sync post-livraison de la story 012-f-historique-lectures |
| 2026-12-12 | Enrichir | C3.9, `doublons-articles` | Une ligne par article reçu par plusieurs flux, avec ses autres sources et un état pour toutes ses copies, cadrée et livrée hors du backlog par la story, sync post-livraison de la story 016-f-doublons-articles |
| 2026-12-14 | Enrichir | C2.11, `nouvelle-adresse-flux`, P5 | Nouvelle adresse proposée pour un flux en panne, fusion de deux abonnements et pastille « En échec », cadrées et livrées hors du backlog par la story, sync post-livraison de la story 017-f-nouvelle-adresse-flux |
| 2026-12-14 | Enrichir | C2.12, `vue-ensemble-abonnements`, P5 | Ligne de totaux, « Vue d'ensemble » des flux qui apportent le plus et pastille « Silencieux » sur « Abonnements », cadrées et livrées hors du backlog par la story, sync post-livraison de la story 018-f-vue-ensemble-abonnements |

## Domaines fonctionnels

| # | Domaine | Résumé en une ligne |
|---|---------|---------------------|
| D1 | Compte & connexion | Entrer dans l'espace réservé avec son compte AT Protocol, y rester, en sortir |
| D2 | Abonnements | Constituer et entretenir la liste des flux suivis |
| D3 | Lecture | Parcourir les articles des flux suivis et tenir son état de lecture |
| D4 | Favoris | Mettre des articles de côté et les retrouver |
| D5 | Social | Découvrir des flux par les abonnements publics des comptes suivis |

AT Protocol n'est pas un domaine : c'est une règle transverse qui s'applique aux cinq (voir « Règles métier transverses »).

## Capacités

### D1 — Compte & connexion

- **C1.1** — Un visiteur peut se connecter avec son compte AT Protocol en saisissant son handle, sans jamais confier son mot de passe à RssBase.
- **C1.2** — Un visiteur peut retrouver son compte parmi des suggestions (nom, avatar) pendant la saisie du handle.
- **C1.3** — Un visiteur peut confirmer que le compte trouvé est le sien avant de partir chez son fournisseur.
- **C1.4** — Un visiteur sans compte peut choisir un fournisseur d'hébergement, filtré par région, pour créer son compte.
- **C1.5** — Un utilisateur connecté peut accéder à l'espace réservé ; un visiteur non connecté est ramené à la connexion.
- **C1.6** — Un utilisateur peut rester connecté d'une visite à l'autre.
- **C1.7** — Un utilisateur peut voir quel compte est connecté (avatar, handle) et se déconnecter.

### D2 — Abonnements

- **C2.1** — Un utilisateur peut s'abonner à un flux par son adresse.
- **C2.2** — Un utilisateur peut importer ses abonnements depuis un fichier OPML, pour reprendre ceux d'un autre lecteur.
- **C2.3** — Un utilisateur peut consulter la liste de ses abonnements.
- **C2.4** — Un utilisateur peut se désabonner d'un flux.
- **C2.5** — Un utilisateur peut choisir qu'un abonnement soit public ou privé, dès l'ajout ou ensuite.
- **C2.6** — Un utilisateur qui arrive de Skyreader retrouve ses abonnements Skyreader dans RssBase dès sa première connexion, sans rien ressaisir. _Retirée le 2026-12-02 par la livraison de `bascule-public-prive`._
- **C2.7** — Un utilisateur dont le fournisseur n'a pas les spaces peut garder des abonnements privés chez RssBase, les exporter, et les retrouver dans son compte dès que son fournisseur le permet.
- **C2.8** — Un utilisateur peut modifier un abonnement : son titre, et son adresse sans perdre les articles de l'ancienne.
- **C2.9** — Un utilisateur peut ranger ses abonnements dans des catégories, gardées dans son compte, lire ses articles non lus catégorie par catégorie, et renommer ou supprimer une catégorie ; les dossiers d'un fichier OPML importé peuvent en devenir.
- **C2.10** — Un utilisateur peut voir sur la page d'un flux combien d'articles il publie par jour, jour par jour dans un calendrier d'activité, et dans quelles rubriques, tirées des adresses de ses articles.
- **C2.11** — Un utilisateur dont un flux ne répond plus se voit proposer sa nouvelle adresse, trouvée par RssBase sur le site, et l'adopte, ou réunit deux abonnements au même flux, sans perdre les articles de l'ancien ; il retrouve ses flux en panne d'un geste.
- **C2.12** — Un utilisateur voit en haut de ses abonnements combien il suit de flux, publics et privés, combien sont en échec ou silencieux, ses non-lus et les articles reçus en 30 jours, les 10 flux qui lui en ont apporté le plus avec la part qu'il en a lue, et retrouve d'un geste les flux qui ne publient plus depuis 3 mois.

### D3 — Lecture

- **C3.1** — Le système peut récupérer les nouveaux articles des flux suivis.
- **C3.2** — Un utilisateur peut parcourir les articles par ordre chronologique, tous flux confondus ou flux par flux.
- **C3.3** — Un utilisateur peut lire un article.
- **C3.4** — Un utilisateur peut distinguer les articles qu'il n'a pas lus et voir combien il en reste, en tout et flux par flux.
- **C3.5** — Un utilisateur peut marquer lue une page d'articles d'un coup, ou un article en l'ouvrant, et remettre un article en non-lu.
- **C3.6** — Un utilisateur peut retrouver les articles qu'il a lus, le dernier lu en tête.
- **C3.7** — Un utilisateur peut chercher un article parmi ceux de ses flux.
- **C3.8** — Un utilisateur peut voir sur la page d'un flux qu'il ne répond plus, et jour par jour quand RssBase l'a lu, a échoué ou ne l'a pas lu, avec ses dernières pannes ; un administrateur voit les flux en échec et la cause précise de leur dernier échec.
- **C3.9** — Un utilisateur voit une seule fois un article que plusieurs de ses flux publient ou relaient, avec le nombre et le nom des autres sources, et un seul état de lecture pour toutes ses copies.

### D4 — Favoris

- **C4.1** — Un utilisateur peut mettre un article en favori.
- **C4.2** — Un utilisateur peut consulter ses favoris.
- **C4.3** — Un utilisateur peut retirer un favori.

### D5 — Social

- **C5.1** — Un utilisateur peut parcourir les abonnements publics d'un compte qu'il suit.
- **C5.2** — Un utilisateur peut s'abonner à un flux découvert chez un autre compte.

## Parcours utilisateurs principaux

### P1 — Connexion avec un compte existant

- **Acteur** : visiteur qui a déjà un compte AT Protocol.
- **Déclencheur** : arrivée sur RssBase sans être connecté.
- **Étapes** : C1.1 → C1.2 → C1.3 → C1.5.
- **État final** : le visiteur est connecté et se trouve dans l'espace réservé.
- **Fréquence** : à chaque nouvel appareil ou fin de session.

### P2 — Création de compte

- **Acteur** : visiteur sans compte AT Protocol.
- **Déclencheur** : le visiteur veut utiliser RssBase et n'a pas de compte.
- **Étapes** : C1.4 → création du compte chez le fournisseur choisi → C1.5.
- **État final** : le visiteur a un compte chez un fournisseur et est connecté à RssBase.
- **Fréquence** : une fois par nouvel utilisateur.

### P3 — Reprise depuis un autre lecteur

- **Acteur** : utilisateur qui quitte FreshRSS, Miniflux ou Skyreader.
- **Déclencheur** : première session après la connexion.
- **Étapes** : C2.2 (ou C2.6, jusqu'à son retrait) → C2.9 (dossiers du fichier) → C2.3 → C3.1 → C3.2.
- **État final** : les abonnements sont repris et leurs articles s'affichent.
- **Fréquence** : une fois.

### P4 — Lecture quotidienne

- **Acteur** : utilisateur connecté.
- **Déclencheur** : ouverture de RssBase pour lire.
- **Étapes** : C1.6 → C3.4 → C3.2 (ou une catégorie, C2.9) → C3.3 → C3.5 → C3.6 → C4.1.
- **État final** : les articles lus sont marqués, les articles à garder sont en favoris.
- **Fréquence** : tous les jours.

### P5 — Entretien des abonnements

- **Acteur** : utilisateur connecté.
- **Déclencheur** : découverte d'un flux, ou flux devenu sans intérêt.
- **Étapes** : C2.1 → C2.5 (C2.7 si le fournisseur n’a pas les spaces) → C2.8 → C2.9 → C2.10 → C3.8 → C2.11 → C2.12 → C2.4.
- **État final** : la liste d'abonnements est à jour, chaque flux avec la visibilité voulue.
- **Fréquence** : quelques fois par mois.

### P6 — Découverte par les comptes suivis

- **Acteur** : utilisateur connecté.
- **Déclencheur** : curiosité pour ce que lit un compte suivi.
- **Étapes** : C5.1 → C5.2.
- **État final** : de nouveaux abonnements issus d'un autre compte.
- **Fréquence** : occasionnelle (horizon 3 ans).

## Règles métier transverses

### Permissions et rôles

- Tout compte AT Protocol peut se connecter et utiliser RssBase. Aucun rôle : un seul type d'utilisateur.
- Sans connexion, seules la page d'accueil et la page de connexion sont visibles. Tout le reste est réservé aux utilisateurs connectés.
- Un utilisateur ne voit et ne modifie que ses propres données.
- RssBase ne reçoit jamais le mot de passe : l'utilisateur approuve RssBase chez son fournisseur, et c'est là qu'il révoque l'accès.

### Workflows et états

- Un abonnement naît public, sauf si l'utilisateur choisit le privé à l'ajout, et change de visibilité un par un. Un flux n'est suivi qu'une fois, toutes visibilités confondues.
- L'état de lecture est une marque par article, gardée par RssBase, jamais écrite dans le compte AT Protocol.
- L'état de lecture et les favoris sont privés.

### Contraintes de gestion

- Toute donnée utilisateur (abonnements, favoris) vit dans le compte AT Protocol de l'utilisateur. Un stockage dans RssBase n'est toléré que temporaire, exportable, avec une migration prévue. Seule exception : l'état de lecture, gardé durablement par RssBase (vision, principe 1).
- Le lexicon est un contrat public, documenté et versionné : un changement cassant demande une nouvelle version.
- Toute donnée écrite reste relisible par un autre client sans passer par RssBase.
- Les articles s'affichent par ordre chronologique. Aucun tri que l'utilisateur ne peut pas expliquer.

### Exigences réglementaires

- Aucune identifiée à ce stade.

### Conventions transverses

- Deux sites, français et anglais.
- Un utilisateur est désigné par son handle.

## Backlog priorisé

> Les cases sont **dérivées** de `forge/story/*/metadata.json` (champ `backlog` + `delivery`) — ne les coche pas à la main, la prochaine passe les recalculerait. Une case est cochée quand la story est **livrée** (`delivery` présent) ; les états intermédiaires se lisent sur la ligne « Story ».

### MVP — Lancement initial · `3/3 livrées`

- [x] `connexion-atproto` — Permettre à un visiteur de se connecter par son handle, ou de créer son compte chez un fournisseur proposé, de rester connecté et de se déconnecter, pour accéder à l'espace réservé sans confier son mot de passe à RssBase.
  - Story `002-f-connexion-atproto` · **livrée**
  - C1.1, C1.4, C1.5, C1.6, C1.7 · P1, P2, P4 · dép. — · Vision : North Star (sans connexion AT Protocol, aucune écriture dans le PDS) / note « Login AT Protocol »
- [x] `abonnement-flux` — Permettre à un utilisateur de s'abonner à un flux, de lister ses abonnements et de se désabonner, et retrouver ceux de Skyreader à sa première connexion, pour constituer sa liste de lecture dans son propre compte.
  - Story `003-f-abonnement-flux` · **livrée**
  - C2.1, C2.3, C2.4, C2.6 · P3, P5 · dép. `connexion-atproto` · Vision : North Star (abonnements dans le PDS) / problème central / principe 1
- [x] `lecture-chronologique` — Permettre à un utilisateur de parcourir et de lire les articles de ses flux par ordre chronologique, pour lire au quotidien dans RssBase.
  - Story `005-f-lecture-chronologique` · **livrée**
  - C3.1, C3.2, C3.3 · P3, P4 · dép. `abonnement-flux` · Vision : bénéfice utilisateur (lire au quotidien dans RssBase) / principe 4

### V2 — Court terme post-lancement · `9/13 livrées`

- [x] `curseur-lecture` — Permettre à un utilisateur de ne voir que ses articles non lus, de marquer lue une page ou un article, et de retrouver ses lectures dans un historique, pour reprendre là où il s'est arrêté.
  - Story `008-f-marquer-lu` · **livrée**
  - C3.4, C3.5, C3.6 · P4 · dép. `lecture-chronologique` · Vision : signal d'arrêt (ancien lecteur rouvert) / horizon 3-6 mois / principe 1 (exception de l'état de lecture)
- [x] `import-opml` — Permettre à un utilisateur d'importer un fichier OPML, pour reprendre d'un coup les abonnements de son ancien lecteur.
  - Story `009-f-import-opml` · **livrée**
  - C2.2 · P3 · dép. `abonnement-flux` · Vision : métrique d'activation
- [x] `connexion-guidee` — Permettre à un visiteur de retrouver son compte par suggestions et de le confirmer avant de partir chez son fournisseur, pour se connecter sans erreur de handle.
  - Story `004-f-connexion-guidee` · **livrée**
  - C1.2, C1.3 · P1 · dép. `connexion-atproto` · Vision : note « Login AT Protocol »
- [ ] `creation-compte-fournisseur` — Permettre à un visiteur sans compte de choisir un fournisseur d'hébergement et d'y créer son compte, pour entrer dans RssBase sans connaître AT Protocol.
  - Pas encore cadrée
  - C1.4 · P2 · dép. `connexion-atproto` · Vision : utilisateurs secondaires (personnes sans compte AT Protocol)
- [x] `bascule-public-prive` — Permettre à un utilisateur de suivre un flux en privé et de changer la visibilité d'un abonnement, pour choisir ce que les autres voient de ses lectures.
  - Story `007-f-bascule-public-prive` · **livrée**
  - C2.5, C2.7 · P5 · dép. `abonnement-flux` · Vision : principe 3 / principe 1 (repli exportable et migré) / hypothèse 1
- [ ] `favoris` — Permettre à un utilisateur de mettre un article de côté, de retrouver ses favoris et d'en retirer, pour garder les articles à relire.
  - Pas encore cadrée
  - C4.1, C4.2, C4.3 · P4 · dép. `lecture-chronologique` · Vision : North Star (favoris dans le PDS) / problème central
- [ ] `recherche-articles` — Permettre à un utilisateur de chercher un article parmi ceux de ses flux, lus ou non, pour retrouver ce qu'il a lu ou laissé passer.
  - Pas encore cadrée
  - C3.7 · P4 · dép. `lecture-chronologique` · Vision : horizon 3-6 mois (remplacer Miniflux au quotidien) / principe 4 (résultats chronologiques)
- [x] `modifier-abonnement-categories` — Permettre à un utilisateur de modifier le titre, l'adresse et la visibilité d'un abonnement, et de ranger ses flux par catégories gardées dans son compte, pour entretenir et lire une longue liste de flux.
  - Story `010-f-modifier-abonnement-categories` · **livrée**
  - C2.8, C2.9 · P3, P4, P5 · dép. `bascule-public-prive`, `import-opml` · Vision : North Star (catégories dans le PDS) / principe 2 (champs Skyreader) / principe 3
- [x] `statistiques-flux` — Permettre à un utilisateur de voir à quel rythme un flux publie et dans quelles rubriques, pour juger la place qu'il prend dans sa lecture et préparer le filtre par rubrique.
  - Story `011-f-statistiques-flux` · **livrée**
  - C2.10 · P5 · dép. `lecture-chronologique` · Vision : horizon 3-6 mois (remplacer FreshRSS au quotidien) / principe 4
- [x] `historique-lectures` — Permettre à un utilisateur de voir quand et pourquoi la lecture d'un flux échoue, et à un administrateur de voir les flux en échec avec leur cause, pour distinguer un site qui se tait d'un flux que RssBase n'arrive pas à lire.
  - Story `012-f-historique-lectures` · **livrée**
  - C3.8 · P5 · dép. `statistiques-flux` · Vision : horizon 3-6 mois (remplacer FreshRSS au quotidien)
- [x] `doublons-articles` — Permettre à un utilisateur de voir une seule fois un article qui arrive par plusieurs de ses flux, sous le flux de son site s'il le suit, avec ses autres sources, pour ne plus trier lui-même les doublons des agrégateurs.
  - Story `016-f-doublons-articles` · **livrée**
  - C3.9 · P4 · dép. `curseur-lecture` · Vision : horizon 3-6 mois (remplacer FreshRSS ou Miniflux au quotidien) / signal d'arrêt / principe 4
- [x] `nouvelle-adresse-flux` — Permettre à un utilisateur dont un flux ne répond plus de recevoir sa nouvelle adresse trouvée sur le site, de l'adopter ou de réunir deux abonnements au même flux, et de retrouver ses flux en panne d'un geste, pour ne pas perdre en silence un site qui a déménagé.
  - Story `017-f-nouvelle-adresse-flux` · **livrée**
  - C2.11 · P5 · dép. `historique-lectures`, `modifier-abonnement-categories` · Vision : horizon 3-6 mois (remplacer FreshRSS ou Miniflux au quotidien)
- [ ] `vue-ensemble-abonnements` — Permettre à un utilisateur de voir d'un coup d'œil ce que ses flux lui apportent, la part qu'il en lit et lesquels ne publient plus, pour entretenir une longue liste d'abonnements sans le faire à l'aveugle.
  - Story `018-f-vue-ensemble-abonnements` · **clôture en cours**
  - C2.12 · P5 · dép. `nouvelle-adresse-flux`, `statistiques-flux` · Vision : horizon 3-6 mois (remplacer FreshRSS ou Miniflux au quotidien) / principe 4

### V3 — Long terme · `0/2 livrées`

- [ ] `abonnements-comptes-suivis` — Permettre à un utilisateur de parcourir les abonnements publics des comptes qu'il suit, pour découvrir des flux.
  - Pas encore cadrée
  - C5.1 · P6 · dép. `bascule-public-prive` · Vision : horizon 3 ans / hypothèse 3
- [ ] `abonnement-depuis-compte` — Permettre à un utilisateur de s'abonner à un flux vu chez un autre compte, pour le suivre sans recopier son adresse.
  - Pas encore cadrée
  - C5.2 · P6 · dép. `abonnements-comptes-suivis` · Vision : horizon 3 ans / hypothèse 3

## Couverture

_(dérivé — recalculé à chaque passe, ne pas maintenir à la main)_

### Capacités par horizon

- **MVP** — livrées : C1.1, C1.4, C1.5, C1.6, C1.7, C2.1, C2.3, C2.4, C2.6 (retirée par `bascule-public-prive`), C3.1, C3.2, C3.3 · planifiées : —
- **V2** — livrées : C1.2, C1.3, C2.2, C2.5, C2.7, C2.8, C2.9, C2.10, C2.11, C3.4, C3.5, C3.6, C3.8, C3.9 · planifiées : C1.4, C2.12, C3.7, C4.1, C4.2, C4.3
- **V3** — livrées : — · planifiées : C5.1, C5.2

### Capacités non couvertes (à challenger)

- Aucune.

### Parcours supportés

- **P1** : supporté en MVP par le seul champ handle ; suggestions et confirmation du compte (C1.2, C1.3) livrées en V2 par `connexion-guidee` — **livré**.
- **P2** : supporté en MVP (C1.4 portée par `connexion-atproto`).
- **P3** : supporté en V2 : import OPML (C2.2) livré par `import-opml`, après le retrait de C2.6 ; les dossiers du fichier en catégories (C2.9) livrés par `modifier-abonnement-categories`.
- **P4** : partiellement supporté : état de lecture et historique (C3.4, C3.5, C3.6) livrés en V2 par `curseur-lecture`, une ligne par article reçu par plusieurs flux (C3.9) par `doublons-articles` ; favoris (C4.1) pas encore.
- **P5** : supporté en V2 : abonnements privés et bascule de visibilité (C2.5, C2.7) livrés par `bascule-public-prive` ; modification et catégories (C2.8, C2.9) livrées par `modifier-abonnement-categories` ; rythme et rubriques d'un flux (C2.10) livrés par `statistiques-flux` ; échecs de lecture d'un flux (C3.8) livrés par `historique-lectures` ; nouvelle adresse d'un flux en panne et fusion (C2.11) livrées par `nouvelle-adresse-flux` ; totaux, vue d'ensemble et flux silencieux (C2.12) en clôture par `vue-ensemble-abonnements`.
- **P6** : non supporté avant la V3.

## Notes pour `/feature-pitch`

- **North Star atteinte par étapes** : `abonnement-flux` (MVP) la couvre pour les abonnements, `favoris` (V2) pour les favoris. L'état de lecture n'en fait pas partie : `curseur-lecture` le garde chez RssBase, exception durable de la vision depuis le 2026-12-03. Si une de ces features passe par un stockage temporaire (plan B de H1), la migration vers les spaces devient une ligne à ajouter par un Enrichir ; pour les abonnements privés, elle est dans `bascule-public-prive` (C2.7). La preuve d'interop par un second client reste à l'horizon 1 an de la vision, sans ligne de backlog.
- **État de lecture hors MVP** : le MVP n'écrit que des abonnements. `curseur-lecture`, première ligne de la V2, apporte l'état de lecture, gardé chez RssBase et non portable (vision éditée le 2026-12-03).
- **Références d'écrans pour D1** (captures fournies le 2026-11-21, parcours d'inscription de Colibri et modale d'une autre application) : saisie du handle avec suggestions de comptes ; écran « Est-ce vous ? » avec avatar, nom et handle ; choix d'un fournisseur avec filtre Tous / UE / US, étiquettes « recommandé » et « le plus populaire », liens « tous les fournisseurs » et « héberger le sien » ; variante compacte à un seul champ. L'écran d'annonce du départ chez le fournisseur (« Taking you to... ») a été écarté.
- **Hypothèses de la vision à lever au cadrage** : H2 (lexicon communautaire existant pour les flux) avant `abonnement-flux` ; H1 (spaces disponibles) avant `favoris` et `bascule-public-prive`, qui écrivent des données privées dans le compte ; `curseur-lecture` n'en dépend plus depuis que l'état de lecture reste chez RssBase. → H1 en partie levée au cadrage de `007-f-bascule-public-prive` (2026-12-01), puis par son essai réel sur Eurosky (2026-12-02).
- **`import-opml`** : après le retrait de la reprise Skyreader, c'est le seul moyen de reprendre ses flux d'un coup.
- **`creation-compte-fournisseur`** : qui choisit la liste des fournisseurs et celui mis en avant reste à décider. → tranché dans `002-f-connexion-atproto` : liste éditoriale de RssBase, Eurosky mis en avant ; la capacité est livrée avec `connexion-atproto`.

## Dette

- [ ] [ROBUSTESSE] Connexion coupée pendant une requête de Live Component : rien n'est rendu, et la barre des suggestions reste affichée ; à traiter pour tous les composants du site (lu dans le code, non reproduit) — story 020-f-categories-suggerees
- [ ] [DOC] `forge/stack.md`, « Modèles de langue », décrit Mistral et OpenRouter au lieu de Gemma sur l'API Gemini, écart antérieur à la story — story 020-f-categories-suggerees
