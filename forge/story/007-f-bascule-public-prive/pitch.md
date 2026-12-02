# Suivre un flux en privé et choisir la visibilité de chaque abonnement

> **But** : figer l'intention métier des abonnements privés : comment un utilisateur suit un flux sans que personne d'autre le voie, où vit cet abonnement, et ce qui se passe quand son fournisseur ne le permet pas encore.
> **Registre** : fonctionnel
> **Story** : `forge/story/007-f-bascule-public-prive/`
> **Amont** : aucun

Un utilisateur choisit, à l'abonnement ou plus tard, qu'un flux soit privé. L'abonnement vit alors dans son space AT Protocol au lieu de la partie publique de son compte. Quand son fournisseur n'a pas encore les spaces, RssBase le garde chez lui, le dit, permet de l'exporter, et le déplace dans le compte dès que c'est possible. La reprise des abonnements Skyreader est retirée.

## Contexte

Tous les abonnements de RssBase sont publics : n'importe qui peut lire dans le compte d'un utilisateur la liste des flux qu'il suit, avec leur adresse. Deux usages sont donc impossibles. Suivre un flux sans le faire savoir, et suivre un flux dont l'adresse contient un secret (une lettre payante, un flux personnel) : s'y abonner publierait ce secret.

La vision promettait ce choix donnée par donnée, mais il attendait les spaces d'AT Protocol, sa brique pour les données non publiques. Leur bêta publique a ouvert le 2026-12-01. Tous les fournisseurs ne les ont pas encore.

La reprise des abonnements Skyreader devient un obstacle : elle a lieu quand un compte n'a aucun abonnement public, donc elle remettrait en public des flux que l'utilisateur vient de rendre privés.

## Alignement vision

- **Problème adressé** : directement. Un abonnement privé reste une donnée de l'utilisateur, dans son compte, relisible par une autre application qu'il autorise.
- **Audience servie** : l'utilisateur principal, dans l'entretien de ses abonnements (P5).
- **Principes respectés** :
  - Le principe 3 est servi : public ou privé se choisit abonnement par abonnement, public par défaut.
  - Le principe 2 est tenu : un abonnement privé a le même format qu'un abonnement public. Ce qui s'ajoute au contrat est publié et documenté.
  - Le principe 1 est sous tension, et c'est assumé : le repli garde des abonnements dans la base de RssBase. Il est temporaire, exportable, et son déplacement vers le compte est livré avec lui.
- **Hypothèse testée** : H1, les spaces sont utilisables par RssBase.
- **Impact North Star** : direct quand le fournisseur a les spaces. Le repli y déroge tant qu'il dure : un abonnement n'y vit que chez RssBase.

## Utilisateurs concernés

- **Utilisateur connecté dont le fournisseur a les spaces** : suit des flux en privé, change la visibilité de chacun, les retrouve d'un appareil à l'autre.
- **Utilisateur connecté dont le fournisseur n'a pas les spaces** : suit des flux en privé, gardés par RssBase, peut les exporter, et les voit passer dans son compte plus tard.
- **Utilisateur qui refuse l'accès à son space** : garde ses abonnements publics, n'a pas d'abonnement privé.
- **Utilisateur qui arrive de Skyreader** : n'y retrouve plus ses flux automatiquement. Celui dont les flux ont déjà été repris les garde.
- **Exploitant** : ne voit plus l'adresse d'un flux privé dans ses journaux ni dans ses outils.
- **Visiteur non connecté** : aucun changement.

## User Stories

- En tant qu'**utilisateur connecté**, je veux m'abonner à un flux en privé dès l'ajout afin qu'il ne soit jamais publié.
- En tant qu'**utilisateur connecté**, je veux suivre un flux dont l'adresse contient un secret afin de lire ce que j'ai payé sans le divulguer.
- En tant qu'**utilisateur connecté**, je veux rendre privé un abonnement public, ou l'inverse, afin de changer d'avis.
- En tant qu'**utilisateur connecté**, je veux voir quels abonnements sont privés afin de savoir ce que les autres voient.
- En tant qu'**utilisateur connecté**, je veux confirmer avant de publier un abonnement privé afin de ne pas divulguer un secret par erreur.
- En tant qu'**utilisateur dont le fournisseur n'a pas les spaces**, je veux savoir où mon abonnement privé est gardé afin de décider en connaissance de cause.
- En tant qu'**utilisateur dont le fournisseur n'a pas les spaces**, je veux exporter ces abonnements afin de ne pas dépendre de RssBase.
- En tant qu'**utilisateur dont le fournisseur vient d'ouvrir les spaces**, je veux que mes abonnements privés rejoignent mon compte sans rien faire.
- En tant qu'**utilisateur connecté**, je ne veux PAS suivre deux fois le même flux, en public et en privé.
- En tant qu'**utilisateur connecté**, je ne veux PAS qu'un flux rendu privé redevienne public sans mon action.

## Règles métier

**Choisir la visibilité**

1. Le formulaire d'abonnement propose « Privé », non coché : un abonnement naît public sauf choix contraire. Le choix est conservé quand l'utilisateur doit choisir entre plusieurs flux, et quand une erreur le ramène au formulaire.
2. Sur « Abonnements », un abonnement privé est marqué « Privé ». Chaque abonnement peut changer de visibilité.
3. Passer de public à privé agit tout de suite, sans avertissement.
4. Passer de privé à public demande une confirmation, qui affiche l'adresse publiée.
5. Changer de visibilité garde le titre, la date d'abonnement et la place dans la liste. « Annuler » après un désabonnement rétablit l'abonnement avec sa visibilité.
6. Un flux n'est suivi qu'une fois, toutes visibilités confondues. S'abonner à un flux déjà suivi, dans l'une ou l'autre, affiche le message du flux déjà suivi et ne change rien.
7. Si un changement de visibilité s'interrompt et laisse deux copies, RssBase n'affiche qu'un abonnement, privé, et supprime la copie publique à la visite suivante. Cela vaut aussi pour une copie publique écrite par une autre application.
8. Une adresse qui contient un secret dans son chemin ou ses paramètres est acceptée. Une adresse avec un nom d'utilisateur et un mot de passe reste refusée.

**Où vit un abonnement privé**

9. Un abonnement privé est écrit dans le space personnel de l'utilisateur, au format des abonnements publics. Une autre application que l'utilisateur autorise peut le relire.
10. « Privé » veut dire non public. Le fournisseur, RssBase et les applications autorisées peuvent le lire : l'accès est contrôlé, le contenu n'est pas chiffré.
11. RssBase demande l'accès au space à chaque nouvelle connexion. Une session déjà ouverte le demande au premier usage du privé, et l'utilisateur revient sur « Abonnements » avec sa saisie.
12. Si l'utilisateur refuse l'accès, l'abonnement privé n'est pas enregistré, et un message l'explique.
13. Si l'utilisateur a des abonnements privés et refuse ensuite l'accès, ils disparaissent de RssBase avec leurs articles. Un message le dit et propose « Approuver de nouveau ». Rien n'est supprimé du compte. RssBase ne retient pas qui a des abonnements privés : ce message s'affiche à tout compte sans accès dont le fournisseur a les spaces. Une session ouverte avant la mise en service, qui n'a rien refusé, montre encore dans « Articles » les flux privés connus du compte.
14. Un compte qui ne répond pas n'est pas un refus : les listes d'articles montrent les flux connus à la dernière visite, privés compris.
15. Un compte sans droit d'écriture sur ses abonnements garde les règles actuelles : ni formulaire, ni changement de visibilité.

**Fournisseur sans spaces**

16. Quand le fournisseur n'a pas les spaces, ou refuse à la connexion l'autorisation du space (`invalid_scope`), l'abonnement privé est gardé par RssBase, avec ce message : « Votre fournisseur ne prend pas encore en charge les abonnements privés. Celui-ci sera gardé chez RssBase, pas dans votre compte. »
17. Ce repli ne sert jamais à contourner un refus (règle 12).
18. Les abonnements gardés par RssBase s'exportent en OPML depuis « Abonnements ». L'export n'est proposé que s'il y en a.
19. À la première connexion où l'accès au space est accordé, ils sont déplacés dans le compte, puis effacés de RssBase une fois leur écriture confirmée. Un message court l'annonce. Un déplacement qui échoue est retenté à la connexion suivante, sans rien perdre.
20. Une absence de 30 jours ne supprime pas un abonnement gardé par RssBase.

**Confidentialité**

21. L'adresse d'un flux privé n'apparaît ni dans les journaux de RssBase, ni dans le suivi des erreurs, ni dans l'administration.
22. Un flux suivi en privé que plus personne ne suit est effacé de RssBase avec ses articles, après un désabonnement ou 30 jours d'absence. L'abonnement, lui, n'est pas touché par l'absence.
23. La lecture d'un flux reste partagée entre ceux qui suivent la même adresse : il faut connaître l'adresse pour en profiter. Un nouvel abonné peut voir des articles antérieurs et en déduire que quelqu'un suivait ce flux, jamais qui. C'est assumé.
24. RssBase garde l'adresse des flux privés pour les lire en arrière-plan, comme celle des flux publics.

**Retrait de la reprise Skyreader**

25. RssBase ne lit plus les abonnements Skyreader et n'en reprend plus aucun. Les règles 12 à 19 de la story 003 sont abrogées.
26. Les abonnements déjà repris restent. Le retrait ne supprime rien.

## Critères d'acceptation

- [x] S'abonner avec « Privé » ajoute le flux, marqué « Privé », et aucun outil tiers ne le lit sans accès dans la partie publique du compte.
- [ ] Un abonnement privé se lit dans le space de l'utilisateur avec un outil tiers qu'il autorise.
- [x] Un abonnement privé apparaît sur un second appareil connecté au même compte, et après une déconnexion puis une reconnexion.
- [x] S'abonner sans cocher « Privé » crée un abonnement public, comme avant.
- [x] Le choix « Privé » est conservé à travers le choix entre plusieurs flux et après une erreur de saisie.
- [x] Passer un abonnement en privé le retire de la partie publique du compte, et il garde son titre, sa date et sa place.
- [x] Passer un abonnement en public demande une confirmation qui montre l'adresse ; y renoncer ne change rien.
- [x] S'abonner à un flux déjà suivi dans l'autre visibilité affiche le message du flux déjà suivi.
- [x] Un flux présent en double dans le compte n'apparaît qu'une fois, privé, et sa copie publique a disparu après la visite suivante.
- [x] Les articles d'un flux privé se lisent dans « Articles » et sur la page du flux, et sont introuvables pour un compte qui ne le suit pas.
- [x] « Annuler » après le désabonnement d'un flux privé le rétablit en privé.
- [x] À la connexion, le fournisseur demande l'accès au space de RssBase avec les autorisations actuelles.
- [x] Une session ouverte avant la mise en service demande l'accès au premier usage du privé, et la saisie est conservée au retour.
- [x] Refuser l'accès n'enregistre rien, ni dans le compte ni chez RssBase, et affiche un message.
- [ ] Après un refus, les abonnements privés existants et leurs articles ne s'affichent plus, un message propose « Approuver de nouveau », et ils reviennent après l'accord.
- [x] Avec un fournisseur sans spaces, s'abonner en privé affiche le message de la règle 16 et le flux se lit normalement.
- [x] L'export OPML contient les abonnements gardés par RssBase, et n'est pas proposé quand il n'y en a aucun.
- [x] Quand le fournisseur a les spaces, les abonnements gardés par RssBase passent dans le compte à la connexion, un message l'annonce, et RssBase ne les garde plus.
- [x] Un déplacement qui échoue laisse les abonnements utilisables et réussit à une connexion suivante.
- [x] Un abonnement gardé par RssBase est toujours là après plus de 30 jours d'absence.
- [x] Provoquer une erreur pendant la lecture d'un flux privé ne laisse son adresse ni dans les journaux, ni dans le suivi des erreurs, ni dans l'administration.
- [x] Après le désabonnement du dernier abonné d'un flux privé, ses articles ont disparu de RssBase.
- [x] La connexion d'un compte qui a des abonnements Skyreader et aucun abonnement RssBase n'ajoute aucun flux.
- [x] Les abonnements repris de Skyreader avant le retrait sont toujours là.
- [x] Le format et le space des abonnements privés sont documentés publiquement.
- [x] Tous les écrans et messages de cette feature existent en français et en anglais.

## Hors scope

- **État de lecture et favoris privés** : restent dans `curseur-lecture` et `favoris`, qui réutiliseront le space.
- **Partager un abonnement privé avec d'autres** : le space est personnel.
- **Chiffrement** : voir règle 10.
- **Adresses avec nom d'utilisateur et mot de passe** : refusées comme aujourd'hui.
- **Effacer les copies d'un abonnement qui a été public** : ce qui a été publié peut rester ailleurs.
- **Abonnements publics restés chez Skyreader** : un flux suivi aussi dans Skyreader y reste public.
- **Import OPML** : reste dans `import-opml`. Jusqu'à sa livraison, un nouvel utilisateur n'a aucun moyen de reprendre ses flux d'un coup.
- **Export OPML des abonnements du compte** : ils sont déjà chez l'utilisateur.
- **Lecture séparée par abonné** : la lecture partagée est gardée (règle 23).
- **Choix global « tout en privé »** : la visibilité se choisit abonnement par abonnement.

## Impacts transverses

- **Traduction / langues** : oui. Case, marque, changement de visibilité, confirmation, messages de refus, de repli, de déplacement, et export.
- **Droits d'accès** : nouvelle autorisation demandée à la connexion, pour le space. Aucun nouveau rôle.
- **Cloisonnement des données** : un abonnement privé n'est visible que de son propriétaire dans RssBase.
- **Apparence / déclinaisons** : non. Mêmes écrans sur les deux sites.
- **Exposition à des tiers** : réduite pour les flux privés. Le site du flux reçoit toujours la visite de RssBase. Le fournisseur et les applications autorisées peuvent lire les abonnements privés.
- **Emails / notifications** : non.
- **Données existantes** : les abonnements existants restent publics. Ceux repris de Skyreader restent.
- **Comportement par défaut** : qui ne coche jamais « Privé » voit une autorisation de plus à la connexion, une case et un contrôle de visibilité sur « Abonnements ».

## Questions ouvertes

- **Distinguer un refus d'un fournisseur sans spaces** : dans les deux cas, l'accès n'est pas accordé, mais les règles 12 et 16 les traitent différemment. Options : (a) sans preuve que le fournisseur n'a pas les spaces, traiter comme un refus et ne rien garder, (b) traiter comme un fournisseur sans spaces. Recommandé : (a), ne jamais garder chez RssBase ce qu'un utilisateur a refusé. Un essai avec de vrais comptes doit montrer que la distinction est possible ; sinon le repli est à revoir. → tranché : (a), au plan, par une requête sans jeton au fournisseur du compte ; un doute vaut un refus.
- **Nom du space** : il ne change plus une fois publié. Options : (a) un space commun aux abonnements privés, aux curseurs et aux favoris (piste : `io.rssbase.feed.library`), (b) un space propre aux abonnements. Recommandé : (a), une seule autorisation à demander. → tranché : (a), au plan ; le nom exact est à confirmer avant publication.

---

## Annexe — Pistes pour le plan

- **Essai réel d'abord** : rien n'a été testé avec un compte. Faire consentement, création, écriture et lecture sur un compte de test Eurosky ou NPMX. Sondes anonymes du 2026-12-01 : API présente chez Eurosky, NPMX et un PDS de Bluesky, non détectée sur `blacksky.app` ; les scopes de l'entryway `bsky.social` n'ont pas été testés. `GET com.atproto.space.authorizeSpaceSync` répondait 400 là où l'API existe et 401 sinon, sur quatre hôtes seulement.
- **Bloquant de mise en production** : `_lexicon.feed.rssbase.io` répondait NXDOMAIN. Dans le serveur de référence, un scope `space:` sans collections dont le type ne se résout pas donne `invalid_scope`, donc fait échouer la connexion de tous. Publier le type avant, et nommer les collections dans le scope.
- **Scope candidat** : `space:<type>` avec `read_self`, `create`, `update`, `delete`, `manage=create` et les collections nommées. Politique `com.atproto.personalspace.policy`, clé `literal:self`.
- **Droits** : `Scope::grantsWritesOf()` (`app/src/AtProto/OAuth/Scope.php`) ignore les scopes `space:` et accepte `transition:generic`, que le PDS de référence exclut des spaces. Il faut un droit séparé de `canWrite`.
- **Client** : lectures authentifiées par DPoP (anonymes dans `RepoClient`), réponses de `com.atproto.space.listRecords` sans `uri` (`Record::fromAnswer`), types d'opération de `com.atproto.space.applyWrites` (`Write`), création de l'espace avant la première écriture (`SpaceNotFound`).
- **Bascule** : deux dépôts, pas d'atomicité. Écrire la copie privée avant de supprimer la publique.
- **Jetons** : le worker n'a pas ceux de l'utilisateur, donc il ne lit pas le space. L'index `account_feed` et `feed.url` restent sa source.
- **Effacement** : aucun code ne supprime aujourd'hui `feed`, `article` ni les fichiers de `ARTICLES_DIR`. `removeAbsentSince` vide `account_feed`, ce qui ne doit pas toucher les abonnements du repli.
- **Adresses dans les journaux** : `config/packages/sentry.yaml` dit que les entrées peuvent contenir les adresses des flux, et le handler `main` de production écrit en `debug` après une erreur.
- **Saisie conservée à travers OAuth** : l'adresse peut être un secret, elle ne doit pas passer dans une URL.
- **Retrait Skyreader** : `app/src/Subscription/Import/`, `ImportOnLoginListener`, leurs tests et `FakeSkyreader`, `lexicons/README.md` (Compatibilité) et `AGENTS.md`. Garder l'annonce Mercure dont dépendent les lectures de flux. Commit séparé.
- **Requêtes** : `EXPLAIN` exigé par `AGENTS.md` pour l'effacement et l'index.
- Sources : proposition 0016, guides `spaces`, `spaces-data`, `space-sync` et `moderating-spaces` d'atproto.com, dépôt `bluesky-social/atproto` au commit `675396f`.
