# Un flux qui ne répond plus propose sa nouvelle adresse, sans jamais la changer seul

> **But** : figer l'intention métier de la recherche d'une nouvelle adresse pour un flux en échec : quand RssBase cherche, ce qu'il accepte de proposer, ce que le lecteur en fait, et la fusion de deux abonnements qu'elle rend nécessaire.
> **Registre** : fonctionnel
> **Story** : `forge/story/017-f-nouvelle-adresse-flux/`
> **Amont** : aucun

Quand un flux ne répond plus depuis 3 jours, RssBase cherche lui-même sa nouvelle adresse sur le site, et la ligne du flux propose « Nouvelle adresse trouvée : … Utiliser ». Rien ne change avant que le lecteur enregistre. Une pastille « En échec (N) » réunit les flux en panne dans « Abonnements », et une adresse qui mène à un flux déjà suivi fusionne les deux abonnements au lieu d'être refusée.

## Contexte

Un flux qui déménage avec une redirection permanente est déjà suivi à sa nouvelle adresse sans que le lecteur le voie. Les autres restent en rouge dans « Abonnements », avec « Ne répond plus depuis le… » et la raison : introuvable quand le site a retiré l'ancienne adresse, illisible quand elle mène désormais à une page du site, injoignable quand le nom de domaine du flux est mort alors que le site vit ailleurs. Le lecteur doit alors ouvrir le site, y chercher le flux, copier son adresse et la coller dans « Modifier ». Sur une longue liste, il ne trouve pas les lignes rouges sans la parcourir toute, et un vieil OPML importé en apporte souvent plusieurs d'un coup.

Quand le lecteur s'est déjà abonné à la main à la nouvelle adresse, « Modifier » refuse de déplacer l'ancien abonnement (« Vous suivez déjà ce flux »). Il ne reste qu'à se désabonner de l'ancien, et son historique, ses « Favoris » et ses « À lire plus tard » ne rejoignent pas le nouveau. Sans rien faire, la panne dure en silence : le lecteur ne reçoit plus rien d'un site qu'il croit suivre.

## Alignement vision

- **Problème adressé** : indirectement. RssBase doit remplacer FreshRSS ou Miniflux au quotidien (horizon 3-6 mois). Un flux mort sans solution simple pousse à entretenir sa liste ailleurs.
- **Audience servie** : l'utilisateur principal, dans l'entretien de ses abonnements (P5), surtout après un import OPML (P3).
- **Principes respectés** :
  - Principe 1 : rien de nouveau n'est gardé chez RssBase pour un lecteur. La nouvelle adresse trouvée est un fait du site, partagé par les lecteurs du flux comme ses articles. « Ignorer » reste dans le navigateur du lecteur.
  - Principe 3 : une fusion ne rend rien public. Le plus privé des deux abonnements l'emporte, et rendre public passe par la confirmation habituelle.
  - Principe 4 : non concerné.
- **Hypothèse testée** : aucune.
- **Impact North Star** : neutre. La fusion écrit dans le compte comme « Modifier » le fait déjà, le lexicon ne change pas.

## Utilisateurs concernés

- **Lecteur dont un flux ne répond plus** : voit la nouvelle adresse sur la ligne du flux et sur sa page, l'adopte en deux gestes, ou apprend que RssBase n'a rien trouvé.
- **Lecteur qui suit déjà la nouvelle adresse** : fusionne les deux abonnements sans perdre l'historique de l'ancien.
- **Lecteur qui entretient une longue liste** : retrouve ses flux en panne d'un geste avec « En échec (N) ».
- **Autres lecteurs du même flux** : voient la même suggestion et décident chacun pour soi. Le choix d'un lecteur ne change rien pour eux.
- **Administrateur** : aucun changement.
- **Autre application de l'Atmosphere** : voit le résultat d'une fusion dans le compte, comme toute modification d'un abonnement.

## User Stories

- En tant que **lecteur dont un flux a déménagé sans redirection**, je veux que RssBase me propose sa nouvelle adresse afin de ne pas la chercher moi-même sur le site.
- En tant que **lecteur**, je veux confirmer chaque changement d'adresse dans « Modifier » afin que RssBase ne remplace jamais un flux par un autre sans moi.
- En tant que **lecteur**, je veux savoir que RssBase a cherché sans rien trouver afin de chercher ailleurs ou de me désabonner.
- En tant que **lecteur**, je veux écarter une suggestion que je juge fausse afin qu'elle ne revienne pas à chaque visite.
- En tant que **lecteur qui s'est déjà abonné à la nouvelle adresse**, je veux réunir les deux abonnements afin de garder l'historique, les « Favoris » et les « À lire plus tard » de l'ancien.
- En tant que **lecteur d'une longue liste**, je veux voir d'un geste tous mes flux en panne afin de les réparer à la suite.
- En tant que **lecteur**, je ne veux PAS qu'un flux de commentaires ou d'une rubrique du site me soit proposé à la place du flux que je suivais.

## Règles métier

**Quand RssBase cherche**

1. RssBase cherche la nouvelle adresse d'un flux quand ses lectures échouent depuis 3 jours : 3 jours après sa dernière lecture réussie, ou après sa première lecture pour un flux qui n'a jamais répondu.
2. Tous les échecs lancent la recherche (injoignable, illisible, introuvable, quelle que soit leur cause), sauf une adresse privée refusée : RssBase n'interroge jamais un réseau privé.
3. Tant que la panne dure, RssBase cherche de nouveau une fois par semaine, qu'il ait trouvé quelque chose ou non.
4. RssBase ne cherche que pour les flux qu'il lit encore, c'est-à-dire tant qu'un de leurs lecteurs est revenu dans les 30 derniers jours. « Actualiser » relit le flux comme toute lecture : il n'envoie la recherche que quand elle est due, sans l'avancer.

**Où RssBase cherche**

5. RssBase regarde la page du site du flux, la page d'accueil de son nom de domaine, les flux que ces deux pages annoncent, et les adresses courantes `/feed`, `/rss.xml`, `/atom.xml` et `/index.xml` de ce site. Il suit les redirections de ces pages : un site qui a changé de nom de domaine en redirigeant son ancien nom est cherché à sa nouvelle place.
6. Quand le nom de domaine du flux et celui du site sont le même et ne répondent plus, il n'y a rien à trouver : la recherche aboutit à « aucune autre adresse trouvée ».

**Ce que RssBase accepte de proposer**

7. Un flux trouvé n'est proposé que s'il se lit (RSS ou Atom), s'il n'est pas l'ancien flux sous une autre de ses adresses, s'il est sur le site de l'ancien flux ou là où les pages de ce site redirigent, un « www. » devant le nom ne comptant pas, ou annoncé par la page de ce site, et s'il porte au moins un signe de parenté :
   1. au moins un article à la même adresse qu'un article déjà reçu de l'ancien flux ; une entrée qui pointe dans une page, comme un commentaire (`#comment-12`), ne compte pas ;
   2. ou le même titre que l'ancien flux, sans compter la casse ni les espaces.
8. Entre plusieurs flux qui passent la règle 7, RssBase propose celui qui partage le plus d'articles avec l'ancien, puis celui qui porte le même titre, puis le premier que la page du site annonce.
9. Un flux qui n'a jamais répondu n'a ni titre, ni article, ni site connu. RssBase cherche alors sur le nom de domaine du flux, et propose le flux que la page du site annonce quand elle en annonce un seul, l'ancien flux compté. Si elle en annonce plusieurs, il ne propose rien.
10. La suggestion vaut pour tous les lecteurs du flux : la même adresse s'affiche chez chacun, et chacun décide pour soi.

**Ce que voit le lecteur**

11. Sur la ligne du flux dans « Abonnements » et sous le titre de la page du flux, après « Ne répond plus depuis le… », s'affiche « Nouvelle adresse trouvée : <adresse> » avec « Utiliser » et « Ignorer ».
12. Quand la dernière recherche n'a rien trouvé, la ligne et la page ajoutent « aucune autre adresse trouvée » après la raison de l'échec.
13. La suggestion disparaît quand l'ancien flux répond de nouveau, ou quand la recherche de la semaine suivante ne la retrouve plus.

**Utiliser et Ignorer**

14. « Utiliser » ouvre « Modifier l'abonnement » avec la nouvelle adresse dans « Adresse du flux ». Rien n'est enregistré avant « Enregistrer », et le changement suit les règles d'un changement d'adresse : les articles déjà parus de l'ancienne adresse restent, ceux de la nouvelle parus avant le changement ne deviennent pas non lus.
15. RssBase ne change jamais l'adresse d'un abonnement sans que le lecteur enregistre.
16. « Ignorer » masque la suggestion pour ce lecteur, dans ce navigateur. Le message propose « Annuler » pendant 8 secondes, comme « Se désabonner ». Une autre adresse trouvée plus tard s'affiche de nouveau. Sur un autre appareil ou un autre navigateur, la suggestion reste visible.

**Fusionner deux abonnements**

17. Dans « Modifier », une adresse qui mène à un autre flux que le lecteur suit déjà propose de fusionner les deux abonnements, au lieu de « Vous suivez déjà ce flux ». Cela vaut pour une adresse tapée comme pour une adresse suggérée, que l'ancien flux soit en panne ou non. Une autre forme de l'adresse du flux actuel ne change toujours rien.
18. Quand la nouvelle adresse trouvée est un flux que le lecteur suit déjà, la ligne de l'ancien flux le dit (« vous la suivez déjà ») et « Utiliser » mène à cette fusion.
19. Avant « Enregistrer », l'écran montre l'abonnement qui restera, à la nouvelle adresse :
   1. le titre choisi de l'ancien abonnement, que le lecteur peut changer ;
   2. les catégories des deux abonnements, réunies ;
   3. la visibilité la plus privée des deux : privé si l'un des deux l'est. Le lecteur peut la changer, et rendre public passe par la confirmation habituelle, qui montre l'adresse, le titre et les catégories publiés ;
   4. la date d'abonnement la plus ancienne des deux.
20. Après la fusion, il ne reste qu'un abonnement. Les articles de l'ancien flux restent sous lui, comme après un changement d'adresse : non lus, « Historique », « Favoris », « À lire plus tard » et page du flux. Les articles que les deux flux ont en commun font une ligne (story 016).
21. Une interruption pendant la fusion laisse deux abonnements, jamais aucun.

**La pastille « En échec »**

22. Le filtre de « Abonnements » gagne une pastille « En échec (N) », à la fin de la barre. N compte les flux du lecteur dont la dernière lecture a échoué, ceux que la liste montre en rouge.
23. La pastille n'apparaît que si N est supérieur à zéro. Elle apparaît même quand le lecteur n'a aucune catégorie : la barre montre alors « Tous » et « En échec (N) ».
24. Choisie, elle ne montre que les flux en échec, avec leurs suggestions.

## Critères d'acceptation

- [x] Un flux dont l'adresse répond 404 depuis 3 jours, et dont le site annonce un flux qui contient des articles déjà reçus, affiche « Nouvelle adresse trouvée : … » avec « Utiliser » et « Ignorer » sur sa ligne dans « Abonnements » et sous le titre de sa page.
- [x] Le même flux en panne depuis 2 jours n'affiche aucune suggestion.
- [x] « Utiliser » ouvre « Modifier l'abonnement » avec la nouvelle adresse dans « Adresse du flux ». Quitter l'écran ne change rien. « Enregistrer » fait suivre la nouvelle adresse et garde les articles de l'ancienne.
- [x] Un flux hébergé sur un nom de domaine mort, dont le site vit sur un autre nom et annonce son nouveau flux, reçoit une suggestion.
- [x] Un site qui publie son flux à `/feed` sans l'annoncer donne une suggestion.
- [x] Un flux du site qui ne partage aucun article avec l'ancien et porte un autre titre, comme le flux des commentaires, n'est pas proposé.
- [x] Un flux très actif qui ne partage plus aucun article avec l'ancien, mais porte le même titre, est proposé.
- [x] Quand le site annonce son flux principal et celui d'une rubrique, la suggestion est celui qui partage le plus d'articles avec l'ancien.
- [x] Un flux importé qui n'a jamais répondu reçoit une suggestion quand la page de son site annonce un seul flux, et aucune quand elle en annonce plusieurs.
- [x] Quand rien n'est trouvé, la ligne et la page disent « aucune autre adresse trouvée ».
- [x] Un site qui publie son nouveau flux une semaine après la première recherche le voit proposé à la recherche suivante.
- [x] Quand l'ancien flux répond de nouveau, la suggestion disparaît.
- [x] « Ignorer » masque la suggestion dans ce navigateur, « Annuler » la rend. Un autre navigateur la montre toujours. Une autre adresse trouvée plus tard s'affiche de nouveau.
- [x] Deux lecteurs suivent le flux en panne : l'un utilise la suggestion, l'autre la voit toujours et garde l'ancien flux.
- [x] Dans « Modifier », l'adresse d'un autre flux suivi, tapée ou suggérée, propose la fusion. Après « Enregistrer », un seul abonnement reste, avec les catégories des deux, la date d'abonnement la plus ancienne, et les articles de l'ancien flux, leurs états de lecture, « Favoris » et « À lire plus tard » compris.
- [x] La fusion d'un abonnement privé et d'un public propose « Privé ». Choisir « Public » montre la confirmation de publication avec l'adresse, le titre et les catégories.
- [x] Une suggestion qui mène à un flux déjà suivi dit « vous la suivez déjà », et « Utiliser » mène à la fusion.
- [x] Un lecteur sans catégorie, avec deux flux en échec, voit « Tous » et « En échec (2) ». La pastille ne montre que ces deux flux. Elle disparaît quand ils répondent de nouveau.
- [x] Aucune adresse d'abonnement ne change sans « Enregistrer » du lecteur.
- [x] Les libellés existent en français et en anglais.

## Hors scope

- **Changement d'adresse automatique** : RssBase propose, le lecteur enregistre (règle 15), même quand la parenté est certaine.
- **Recherche hors du site** : moteur de recherche, annuaire de flux, nouveau nom de domaine vers lequel l'ancien site ne redirige pas.
- **Redirections permanentes** : déjà suivies à chaque lecture, sans suggestion.
- **Suggestion dans l'administration** : la liste « Flux en échec » ne la montre pas.
- **« Ignorer » d'un appareil à l'autre** : le refus reste dans le navigateur, rien n'est gardé chez RssBase.
- **Flux que RssBase ne lit plus** : aucun lecteur revenu dans les 30 jours, aucune recherche.
- **Notification** : ni email, ni alerte en dehors de « Abonnements » et de la page du flux.
- **Vue d'ensemble des abonnements** (totaux, flux qui remplissent la liste, flux silencieux) : story 018.

## Impacts transverses

- **Traduction / langues** : oui. « Nouvelle adresse trouvée : … », « Utiliser », « Ignorer », « Annuler », « aucune autre adresse trouvée », « vous la suivez déjà », « En échec (N) », et l'écran de fusion de « Modifier », en français et en anglais. Le glossaire gagne la suggestion, la fusion et la pastille aux entrées « Ne répond plus depuis le… », « Modifier » et « Catégorie ».
- **Droits d'accès** : inchangés. Chaque lecteur du flux voit la suggestion.
- **Cloisonnement des données** : la suggestion porte sur le flux, pas sur ses lecteurs. Elle ne dit à personne qui d'autre le suit. L'adresse suggérée pour un flux suivi en privé ne s'affiche qu'à ses lecteurs. « Ignorer » reste dans le navigateur. La fusion ne touche que les abonnements du lecteur.
- **Apparence / déclinaisons** : la suggestion sur la ligne et sur la page du flux, la pastille et l'écran de fusion, sur les deux sites, sur écran large comme sur téléphone, dans le thème sombre.
- **Exposition à des tiers** : oui pour la fusion. Une autre application voit l'abonnement fusionné (titre, catégories, visibilité) et l'ancien disparaître du compte, comme après « Modifier ». Le lexicon ne change pas. Les sites des flux en panne reçoivent quelques requêtes de plus de RssBase, une fois par semaine au plus.
- **Emails / notifications** : non.
- **Données existantes** : oui, perçu par le lecteur. Les flux déjà en panne depuis plus de 3 jours sont cherchés dès la livraison, et leurs suggestions apparaissent sans action du lecteur.
- **Comportement par défaut** : actif pour tous les lecteurs, sans réglage.

## Questions ouvertes

- **Mesure** : comment savoir que la recherche sert ? Options : (a) compter les recherches par résultat (trouvée, rien trouvé) et les « Utiliser » enregistrés, sans nommer ni flux ni lecteur, à côté des compteurs de lecture des flux ; (b) ne rien mesurer. Recommandé : (a), c'est le seul moyen de savoir si la règle 7 est trop stricte ou trop large. Délégué au plan. → tranché au plan : (a), un compteur des recherches par résultat et un des suggestions utilisées.
- **Début de la panne** : « depuis 3 jours » se compte depuis la dernière lecture réussie, mais RssBase ne garde pas la date de la première lecture d'un flux qui n'a jamais répondu. Options : (a) la garder désormais ; (b) partir du premier jour en échec de l'historique des lectures, qui ne remonte qu'au 7 décembre 2026. Recommandé : (a). Délégué au plan. → tranché au plan : (a), gardée désormais, et reprise pour les pannes en cours depuis la dernière lecture réussie ou l'historique des lectures.

---

## Annexe — Pistes pour le plan

- Le début de la panne : `Feed::lastSucceededAt` pour un flux qui a déjà répondu. `Feed::failures` mesure mal la durée, car l'espacement double à chaque échec jusqu'à 24 h (`Feed::failed`, `MAX_SPACING`) et « Actualiser » ajoute des échecs. Une colonne de début de panne, remise à zéro par `Feed::succeeded`, servirait aussi à la règle 9.
- La recherche dans le worker, sur un transport qui ne passe pas devant les lectures attendues (`feeds_now`) : un message par flux à chercher, déclenché après une lecture en échec quand la panne a 3 jours et que la dernière recherche a une semaine. Briques existantes : `FeedFetcher`, `FeedPage::candidates`, `FeedDocument::read`, et la borne de 15 s de `FeedLocator` (`MAX_DURATION`, `Deadline`). Le client `feed.client` refuse déjà les réseaux privés (règle 2).
- La suggestion et la date de la dernière recherche vivent sur `feed`, partagées comme le contenu public (`suggested_url`, `address_searched_at` par exemple), et `Feed::succeeded` les efface (règle 13).
- Parenté (règle 7) : `article.address_key` (`App\Article\ArticleAddress`, story 016) pour comparer les adresses des entrées du flux trouvé à celles de l'ancien flux ; même site par la comparaison d'hôtes de `LinkedSite` (« www. » ignoré, story 015) ; titre plié comme `CategoryName`.
- « Ignorer » : stockage local du navigateur, clé du flux plus adresse suggérée, lu par un contrôleur Stimulus. `FeedList` est un Live Component qui se rend de nouveau à chaque action et à chaque message Mercure : le contrôleur doit réappliquer le masquage après chaque rendu.
- Fusion : `EditAddress::at` refuse aujourd'hui une clé suivie (repository ou index). `AddressChange::move` écrit le nouveau record avant de supprimer l'ancien ; la fusion met à jour le record existant (catégories réunies, titre, visibilité par `VisibilityChange`), puis `AccountFeedRows::moved` (mémo `moved_feed`) et la suppression de l'ancien. À vérifier : `ArticleCopies` quand deux flux suivis deviennent un, `private_subscription` pour un PDS sans spaces, et le cas des deux records dans deux places différentes.
- Pastille : la barre du filtre n'existe que si `categories is not empty` (`templates/components/FeedList.html.twig`). `FollowedFeeds::failing` donne déjà les flux en échec ; un `LiveProp(url: true)` comme `uncategorized`.
- Journaux : `App\Log\RedactSiteAddress` et `RedactSiteAddressInSpans` doivent couvrir les requêtes de la recherche. Tests : `FakeWeb` publie les sites et les flux déménagés.
