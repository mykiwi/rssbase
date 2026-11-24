# S'abonner à des flux depuis RssBase et garder ses abonnements dans son compte AT Protocol

> **But** : figer l'intention métier des abonnements : comment un utilisateur suit un flux, où vit son abonnement, ce que la liste lui montre, et comment il s'en défait.
> **Registre** : fonctionnel
> **Story** : `forge/story/003-f-abonnement-flux/`
> **Amont** : aucun

Un utilisateur connecté s'abonne à un flux en saisissant l'adresse du flux ou celle du site, retrouve ses abonnements dans « Mes flux » et s'en désabonne. Ses abonnements sont écrits dans son compte AT Protocol, et à sa première connexion, ceux qu'il a déjà dans Skyreader y sont copiés.

## Contexte

La connexion est livrée : un utilisateur entre dans RssBase avec son compte AT Protocol, et son fournisseur autorise RssBase à écrire dans ce compte. Mais « Mes flux » reste une page vide, et rien ne permet d'y ajouter un flux. RssBase n'a donc aucun usage tant qu'on ne peut pas s'abonner, et la lecture des articles, prochaine feature du lancement, n'a rien à lire.

C'est aussi la première fois que RssBase écrit dans le compte de l'utilisateur. La promesse du produit se joue ici : un abonnement doit vivre chez l'utilisateur, dans un format qu'un autre lecteur sait relire, et non dans la base de RssBase. Au cadrage, deux lecteurs publiaient déjà leur format d'abonnement, Skyreader et Glean, mais il n'existait pas de format commun adopté. Un utilisateur de Skyreader a donc déjà des abonnements dans son compte. S'il ne les retrouve pas dans RssBase, changer de lecteur lui coûte autant qu'aujourd'hui.

## Alignement vision

- **Problème adressé** : directement. Les abonnements sont la première donnée de lecture qui quitte la base du lecteur pour le compte de l'utilisateur. Celui qui arrive de Skyreader retrouve les siens dès sa première connexion, sans rien faire.
- **Audience servie** : l'utilisateur principal, au premier usage (P5) et quand il change de lecteur depuis Skyreader.
- **Principes respectés** :
  - Le principe 1 est tenu : RssBase ne garde rien chez lui. Il ne retient même pas qu'un import a eu lieu : c'est l'absence d'abonnement au format de RssBase dans le compte qui déclenche l'import.
  - Le principe 3 est tenu : les abonnements naissent publics, importés compris. La bascule en privé viendra avec `bascule-public-prive`.
  - Le principe 4 est tenu : la liste suit la date d'abonnement, un ordre que l'utilisateur sait expliquer. Un flux importé garde sa date de Skyreader.
  - Le principe 2 est sous tension : un format publié ne change plus de nom sans devenir un nouveau format. Ce nom dépend d'une adresse que RssBase possède (voir Questions ouvertes).
- **Hypothèse testée** : H2, en partie levée au cadrage. Aucun format communautaire n'est adopté, mais Skyreader et Glean publient chacun le leur. La vision recommandait de s'aligner sur l'existant. Le choix fait ici s'en écarte en partie : RssBase publie son propre format, pour garder la maîtrise d'un contrat qu'il versionne, et il copie dans ce format les abonnements de Skyreader à l'entrée, pour que l'utilisateur qui en vient ne perde rien.
- **Impact North Star** : direct pour la moitié qui concerne les abonnements, écrits par RssBase dans le compte de l'utilisateur, importés compris. Partiel pour l'interopérabilité visée à un an : RssBase reprend les abonnements d'un autre lecteur, et la réciproque attend qu'un autre lecteur implémente le format de RssBase.

## Utilisateurs concernés

- **Utilisateur connecté dont le fournisseur accorde l'écriture** : s'abonne à un flux, voit la liste de ses abonnements, s'en désabonne.
- **Utilisateur connecté sans droit d'écriture** : voit ses abonnements existants sans pouvoir les modifier, n'importe rien de Skyreader, et peut réapprouver RssBase chez son fournisseur.
- **Utilisateur qui arrive de Skyreader** : à sa première connexion, retrouve dans « Mes flux » les flux qu'il suivait dans Skyreader, copiés dans son compte au format de RssBase.
- **Utilisateur qui garde Skyreader** : après l'import, ses deux listes vivent séparément ; RssBase ne modifie jamais celle de Skyreader.
- **Autres lecteurs AT Protocol** : peuvent lire les abonnements écrits par RssBase, importés compris, qui sont publics.
- **Visiteur non connecté** et **exploitant** : aucun changement.

## User Stories

- En tant qu'**utilisateur connecté**, je veux m'abonner en collant l'adresse d'un site afin de ne pas avoir à chercher son adresse RSS.
- En tant qu'**utilisateur connecté**, je veux choisir quel flux suivre quand un site en propose plusieurs afin de ne pas suivre les commentaires à la place des articles.
- En tant qu'**utilisateur connecté**, je veux comprendre pourquoi une adresse est refusée et retrouver ce que j'avais saisi afin de corriger sans tout retaper.
- En tant qu'**utilisateur connecté**, je veux que mes abonnements soient enregistrés dans mon compte AT Protocol afin de les garder si je quitte RssBase.
- En tant qu'**utilisateur qui arrive de Skyreader**, je veux retrouver mes abonnements Skyreader dans « Mes flux » dès ma première connexion afin de changer de lecteur sans rien ressaisir.
- En tant qu'**utilisateur qui arrive de Skyreader**, je veux ne retrouver chaque flux qu'une fois, même si Skyreader l'a enregistré deux fois.
- En tant qu'**utilisateur qui a déjà des flux dans RssBase**, je ne veux PAS qu'une connexion y ajoute ceux de Skyreader.
- En tant qu'**utilisateur connecté**, je veux voir mes flux du plus récent au plus ancien afin de retrouver tout de suite celui que je viens d'ajouter.
- En tant qu'**utilisateur connecté**, je veux me désabonner d'un flux en un geste et pouvoir annuler aussitôt afin de corriger un clic de travers.
- En tant qu'**utilisateur qui garde Skyreader**, je ne veux PAS qu'un désabonnement dans RssBase retire le flux de Skyreader.
- En tant qu'**utilisateur sans droit d'écriture**, je veux comprendre pourquoi je ne peux pas m'abonner et réparer cela seul afin de ne pas rester bloqué.

## Règles métier

**S'abonner**

1. Le formulaire d'abonnement est en haut de « Mes flux ». Il a un seul champ, qui accepte l'adresse d'un flux ou celle d'un site.
2. La saisie ignore les espaces autour de l'adresse, et ajoute `https://` quand il manque.
3. RssBase ouvre l'adresse saisie :
   - si c'est un flux RSS ou Atom, l'abonnement porte sur ce flux ;
   - si c'est une page qui annonce un seul flux, l'abonnement porte sur ce flux, sans étape de plus ;
   - si elle en annonce plusieurs, RssBase les liste avec leur titre et l'utilisateur choisit celui qu'il suit.
4. Une adresse injoignable donne un message qui le dit, et une adresse du réseau privé est refusée comme injoignable. Une page joignable mais sans flux, ou un flux illisible, donne un autre message, et un flux trop volumineux pour être lu un troisième. Dans tous les cas, la saisie reste dans le champ.
5. Un flux déjà dans « Mes flux » n'est pas ajouté une seconde fois : un message dit qu'il y est déjà.
6. Le titre retenu est celui que le flux annonce au moment de l'abonnement, et à défaut son adresse.
7. Deux adresses qui mènent au même flux désignent le même flux : avec ou sans `https`, avec ou sans barre finale, avec un nom de domaine écrit en caractères accentués ou dans sa forme ASCII, ou par une redirection permanente. Une redirection temporaire ne change pas l'adresse retenue.

**Où vivent les abonnements**

8. Chaque abonnement de RssBase est écrit dans le compte AT Protocol de l'utilisateur, au format de RssBase. RssBase n'en garde aucune copie chez lui.
9. Les abonnements sont publics : tout lecteur AT Protocol peut les lire.
10. Le format de RssBase est publié et documenté, pour qu'un autre lecteur puisse le relire et l'écrire. Un changement cassant en fait un nouveau format.
11. RssBase n'écrit jamais dans les abonnements de Skyreader.

**Import depuis Skyreader**

12. À chaque connexion, si le compte n'a aucun abonnement au format de RssBase, RssBase y copie, dans son format, les abonnements que Skyreader a écrits dans le compte. Un compte qui a au moins un abonnement RssBase n'importe rien.
13. Seuls les flux RSS et Atom sont importés : les autres entrées de Skyreader sont ignorées. Un flux que Skyreader a enregistré plusieurs fois n'est importé qu'une fois (règle 7).
14. Un flux importé garde le titre que Skyreader lui donne (celui que l'utilisateur a choisi, à défaut celui du flux, à défaut son adresse) et sa date d'abonnement dans Skyreader. L'import n'ouvre pas les flux : un flux qui ne répond plus est importé comme les autres.
15. L'import est complet ou n'a pas lieu. S'il échoue, la connexion réussit quand même, sans message, et l'import est retenté à la connexion suivante, puisque le compte n'a toujours aucun abonnement RssBase.
16. L'import se fait en arrière-plan et n'est pas annoncé : « Mes flux » s'ouvre aussitôt, et la liste se remplit d'elle-même à la fin de l'import, sans message ni rechargement.
17. Après l'import, les deux listes vivent séparément : un flux ajouté ou retiré dans Skyreader ne change rien dans RssBase, et inversement.
18. Un utilisateur qui retire tous ses flux de RssBase retrouve ceux de Skyreader à sa connexion suivante, son compte n'ayant plus aucun abonnement RssBase. C'est assumé.
19. Un compte sans droit d'écriture n'importe rien (règle 29). Sa réapprobation passe par une connexion, qui fait l'import.

**« Mes flux »**

20. La liste montre une ligne par flux.
21. Les flux sont classés du plus récemment ajouté au plus ancien, selon leur date d'abonnement : pour un flux importé, celle de Skyreader.
22. Chaque ligne affiche le titre du flux et l'adresse de son site en lien sortant, à défaut l'adresse du flux.
23. La liste est relue à chaque ouverture de « Mes flux » : un abonnement ajouté depuis un autre lecteur qui écrit le format de RssBase apparaît à la visite suivante.
24. La liste est complète, sans pagination.
25. Sans aucun flux, la page garde son état vide, qui invite désormais à s'abonner.

**Se désabonner**

26. « Se désabonner » agit tout de suite, sans confirmation. Le flux quitte la liste, et un message « Désabonné de », suivi du titre du flux, propose « Annuler » pendant quelques secondes.
27. L'abonnement est supprimé du compte de l'utilisateur. Un flux suivi aussi dans Skyreader y reste (règle 11).
28. « Annuler » rétablit le flux à sa place dans la liste, avec sa date d'abonnement d'origine. Passé le délai, ou après avoir quitté la page, le désabonnement est définitif.

**Droit d'écriture**

29. À la connexion, RssBase ne demande plus l'écriture sur tout le compte, seulement sur ses propres abonnements. C'est ce que le fournisseur présente à l'utilisateur au moment d'approuver.
30. Un compte sans droit d'écriture voit ses abonnements RssBase existants, sans formulaire d'abonnement ni désabonnement, et rien n'est importé de Skyreader. Un message explique que RssBase ne peut pas enregistrer ses abonnements, avec un bouton qui le renvoie chez son fournisseur pour approuver à nouveau. Il revient ensuite sur « Mes flux ».

## Critères d'acceptation

- [x] Saisir l'adresse d'un flux RSS ajoute ce flux en tête de « Mes flux », avec son titre.
- [x] Saisir l'adresse d'un flux Atom l'ajoute de la même façon.
- [x] Saisir l'adresse d'un site qui annonce un seul flux abonne à ce flux, sans étape de plus.
- [x] Saisir l'adresse d'un site qui annonce plusieurs flux les liste avec leur titre, et seul le flux choisi est ajouté.
- [x] Une adresse saisie sans `https://` et entourée d'espaces abonne au même flux que l'adresse complète.
- [x] Une adresse injoignable ramène au formulaire avec la saisie conservée et un message qui dit que l'adresse est injoignable.
- [x] Une page sans flux ramène au formulaire avec la saisie conservée et un message distinct de celui de l'adresse injoignable.
- [x] Une adresse du réseau privé est refusée avec le message de l'adresse injoignable.
- [x] S'abonner à un flux déjà suivi affiche un message qui le dit, et la liste reste inchangée.
- [x] S'abonner à l'adresse en `http` d'un flux déjà suivi en `https` affiche le message du flux déjà suivi.
- [ ] Un abonnement créé dans RssBase se lit dans le compte AT Protocol de l'utilisateur avec un outil tiers, sans passer par RssBase.
- [ ] Un abonnement créé dans RssBase apparaît sur un second appareil connecté au même compte, et après une déconnexion puis une reconnexion.
- [ ] À la connexion d'un compte sans abonnement RssBase, ses abonnements Skyreader à des flux RSS ou Atom apparaissent dans « Mes flux » sans recharger la page, avec leur titre Skyreader et dans l'ordre de leurs dates d'abonnement Skyreader ; une entrée Skyreader qui n'est pas un flux RSS ou Atom n'apparaît pas.
- [x] Après l'import, les flux importés se lisent dans le compte de l'utilisateur au format de RssBase, et ses abonnements Skyreader y sont toujours, inchangés.
- [x] Un flux enregistré deux fois dans Skyreader n'apparaît qu'une fois après l'import.
- [x] La connexion d'un compte qui a déjà au moins un abonnement RssBase n'ajoute aucun flux de Skyreader.
- [x] Quand l'import échoue, la connexion aboutit quand même sur « Mes flux », et l'import a lieu à la connexion suivante.
- [x] Un compte sans droit d'écriture n'importe rien de Skyreader ; après sa réapprobation, ses flux Skyreader apparaissent dans « Mes flux ».
- [x] Les flux sont classés du plus récemment ajouté au plus ancien.
- [x] Le lien d'une ligne ouvre le site du flux.
- [x] Se désabonner d'un flux le retire de la liste et du compte de l'utilisateur ; il n'y est plus à la visite suivante.
- [x] Se désabonner d'un flux importé laisse son abonnement Skyreader dans le compte.
- [x] « Annuler » après un désabonnement rétablit le flux à la même place dans la liste.
- [x] Sans aucun flux, « Mes flux » affiche un état vide qui invite à s'abonner.
- [x] À la connexion, le fournisseur demande l'approbation de l'écriture des seuls abonnements RssBase, et non de tout le compte.
- [x] Un compte sans droit d'écriture voit sa liste sans formulaire ni désabonnement, avec un message et un bouton qui le renvoie chez son fournisseur, puis sur « Mes flux ».
- [x] Le format des abonnements de RssBase est documenté publiquement.
- [x] Tous les écrans et messages de cette feature existent en français et en anglais.

## Hors scope

- **Abonnement privé et bascule public/privé** : reste dans `bascule-public-prive` (V2).
- **Import OPML** : reste dans `import-opml` (V2).
- **Lecture des articles, récupération régulière des flux, page d'un flux, flux devenu injoignable après l'abonnement** : appartiennent à `lecture-chronologique`.
- **Synchronisation avec Skyreader après l'import** : l'import est une copie unique, pas un miroir. Un flux ajouté ensuite dans Skyreader n'arrive pas dans RssBase.
- **Réimport à la demande** : aucun bouton ne relance l'import depuis Skyreader.
- **Annonce de l'import** : aucun message ne dit combien de flux ont été importés, ni qu'un import a échoué.
- **Dossiers et étiquettes de Skyreader** : ni importés ni affichés. Seuls l'adresse, le titre, le site et la date d'abonnement sont repris.
- **Abonnements d'autres lecteurs que Skyreader** (Glean et les suivants) : non importés.
- **Sources Skyreader qui ne sont pas des flux** (publications et contenus AT Protocol) : ignorées.
- **JSON Feed** : seuls RSS et Atom sont acceptés.
- **Écrire dans les abonnements Skyreader**, y compris pour s'y désabonner : RssBase ne touche jamais aux données d'un autre lecteur.
- **Recherche, filtre et pagination de la liste** : la liste est complète et classée par date.
- **Export OPML** : absent du backlog. Les abonnements sont déjà dans le compte de l'utilisateur, lisibles par tout lecteur.

## Impacts transverses

- **Traduction / langues** : oui. Formulaire, choix entre plusieurs flux, messages d'échec et de doublon, liste, désabonnement et « Annuler », message et bouton du compte sans droit d'écriture. L'import n'ajoute aucun libellé. Les titres des flux restent dans leur langue.
- **Droits d'accès** : « Mes flux » reste réservée aux utilisateurs connectés. Nouvelle distinction entre un compte qui accorde l'écriture et un compte qui ne l'accorde pas.
- **Cloisonnement des données** : chaque utilisateur ne voit et n'importe que les abonnements de son propre compte.
- **Apparence / déclinaisons** : non. Mêmes écrans sur les deux sites, seule la langue change.
- **Exposition à des tiers** : oui. Les abonnements sont publics dans le compte de l'utilisateur, importés compris, lisibles par tout lecteur AT Protocol. Après l'import, le compte porte deux copies des mêmes abonnements, l'une au format de Skyreader, l'autre au format de RssBase. Le site dont l'adresse est saisie reçoit une visite de RssBase ; un import n'en provoque aucune. Le fournisseur présente à l'utilisateur les données RssBase qu'il l'autorise à écrire.
- **Emails / notifications** : non.
- **Données existantes** : oui. Les abonnements Skyreader déjà présents dans le compte sont copiés à la première connexion d'un compte sans abonnement RssBase. Les comptes connectés avant cette feature ont accordé l'écriture sur tout leur compte, qui couvre leurs abonnements RssBase. Une session ouverte avant la mise en service de l'import ne repasse pas par la connexion : sa liste reste vide jusqu'à la prochaine connexion, ce qui est assumé tant que seuls des comptes d'essai existent.
- **Comportement par défaut** : un utilisateur qui ne s'abonne à rien voit l'état vide et le formulaire, sauf s'il a des abonnements Skyreader, importés à sa connexion.

## Questions ouvertes

- **Nom du format de RssBase** : un format publié porte un nom tiré d'une adresse que RssBase possède, et ce nom ne change plus sans devenir un nouveau format (règle 10). Options : (a) choisir et réserver l'adresse définitive avant de publier le format, (b) publier sous une adresse provisoire, puis passer à un nouveau format quand l'adresse définitive existera. → tranché : (a), au plan, sur l'adresse définitive de RssBase.
- **Comptes connectés avant cette feature** : leur approbation couvre l'écriture sur tout le compte. Options : (a) la garder jusqu'à leur prochaine connexion, qui demandera l'écriture limitée, (b) leur demander d'approuver à nouveau dès leur prochaine visite. → tranché : (a), au plan.
- **Fournisseur qui ne sait pas accorder une écriture limitée** : la règle 29 suppose que le fournisseur sait limiter l'écriture aux abonnements RssBase. Options : (a) le compte est traité comme un compte sans droit d'écriture (règle 30), (b) RssBase demande à ce fournisseur l'écriture sur tout le compte. Recommandé : (a) au lancement. Le plan le vérifie avec un vrai compte avant le reste, et la question revient seulement si un des fournisseurs proposés est concerné.
- **Même flux, deux adresses** : deux adresses peuvent désigner le même flux (`http` et `https`, barre finale, redirection). Options : (a) deux adresses qui mènent au même flux sont le même flux, (b) seule l'adresse exacte compte. → tranché : (a), au plan ; c'est la règle 7.

---

## Annexe — Pistes pour le plan

- Révision du 2026-11-24 : l'import à la connexion remplace la lecture de Skyreader à chaque rendu et les masques (`io.rssbase.feed.hidden`), que le plan prévoyait. Le plan est à reprendre : lexicon à un seul record, permission à une seule collection, liste relue dans une seule collection, plus de fusion ni de dédoublonnage au rendu.
- Permission : `repo:io.rssbase.feed.subscription` suffit. Le commit `26ccc34` (étape 1 du plan, scope restreint et `Scope::grantsWritesOf()`) demande encore `io.rssbase.feed.hidden` : à reprendre.
- Déclenchement : au retour du fournisseur, dans `AtProtoAuthenticator`, quand `GrantedAccess::$canWrite` est vrai. « Aucun abonnement RssBase » se lit par un `com.atproto.repo.listRecords` sur `io.rssbase.feed.subscription` avec `limit=1`. Une erreur de l'import est journalisée et n'interrompt pas la connexion (règle 15). La connexion attend l'import : mesurer sur un vrai PDS avec quelques centaines de flux Skyreader.
- Écriture : `com.atproto.repo.applyWrites` est atomique, ce qui donne le « tout ou rien » de la règle 15. Le PDS de référence limite un appel à 200 écritures : au-delà, le plan choisit entre plusieurs appels (un import partiel ferait alors croire le compte non nouveau) et une autre stratégie.
- Concurrence : deux connexions simultanées voient toutes deux un compte vide. La clé de record dérivée de l'adresse normalisée fait échouer en doublon le second import, sans dommage.
- Schémas relevés le 2026-11-22, résolus par leur enregistrement DNS `_lexicon` puis lus dans le dépôt de leur auteur (`com.atproto.lexicon.schema`) :
  - `app.skyreader.feed.subscription` (`_lexicon.feed.skyreader.app` → `did:plc:ra4jsemddo2ii4pn5jaf6x4v`). Clé `tid`, seul `createdAt` est requis. Champs : `feedUrl`, `siteUrl`, `title`, `customTitle`, `category`, `tags`, `source` (`opml`, `manual`, `leaflet`), `sourceType` (absent = RSS ; `atproto.shares`, `atproto.documents`, `atproto.collection`), `subjectDid`, `externalRef`, `customIconUrl`, `collectionNsid`, `updatedAt`. Morgenblau l'utiliserait aussi, d'après l'auteur de Skyreader (non vérifié).
  - `at.glean.subscription` (`_lexicon.glean.at` → `did:plc:7fx3svzgnlvzighbczz3mmsd`). Clé `tid`, `feedUrl` requis, `title`, `category`, `createdAt`.
  - Proposition de format commun : <https://discourse.atmosphere.community/t/proposal-a-community-lexicon-for-rss-subscriptions/1143> (août 2026), non adoptée.
- Lecture Skyreader à l'import : records publics, `com.atproto.repo.listRecords` paginé sur le PDS de l'utilisateur. Ne garder que `sourceType` absent ou `rss`. Titre : `customTitle`, puis `title`, puis `feedUrl`. Date : `createdAt` de Skyreader. Site : `siteUrl`.
- Ouverture des adresses saisies : réutiliser `NoPrivateNetworkHttpClient` et `BoundedHttpClient` (`app/src/AtProto/`) pour la règle 4 et les limites de taille et de temps. Découverte par `<link rel="alternate" type="application/rss+xml|application/atom+xml">`. L'import n'ouvre aucun flux (règle 14).
- « Mes flux » : `app/templates/feeds/index.html.twig` et `app/src/Controller/FeedsController.php`, libellés `feeds.*` dans `app/translations/`. Une seule lecture par visite.
- « Annuler » sans rechargement de page : Live Component, comme décidé au plan. Les HIG d'Apple sont imposées par `AGENTS.md`.
- Réapprobation (règle 30) : relancer le parcours de connexion (`app/src/Security/AuthorizationFlow.php`) avec le compte courant, retour sur « Mes flux » ; l'import s'y fait comme à toute connexion.
- Tests sans réseau : `app/tests/Fake/FakeAtProtoNetwork.php` doit répondre à `listRecords` (RssBase et Skyreader), `applyWrites`, `createRecord`, `deleteRecord`, et servir de faux sites et de faux flux.
- Aucune table locale prévue : pas d'`EXPLAIN` à produire, sauf si le plan en ajoute une.
- Décision candidate à un ADR : format propre à RssBase, et copie des abonnements Skyreader à la première connexion plutôt qu'une lecture de Skyreader à chaque visite (hypothèse H2).
