# Marquer lus les articles d'une page et retrouver ses articles lus dans l'historique

> **But** : figer l'intention métier de l'état de lecture : ce qui rend un article lu, ce que « Articles » cache, et où l'utilisateur retrouve ce qu'il a lu.
> **Registre** : fonctionnel
> **Story** : `forge/story/008-f-marquer-lu/`
> **Amont** : aucun

« Articles » ne montre plus que les articles non lus. L'utilisateur marque lue la page qu'il vient de parcourir, ou un article en l'ouvrant, voit combien il lui en reste, et retrouve ses articles lus, le dernier en tête, dans une nouvelle rubrique « Historique ». L'état de lecture est une marque par article, gardée par RssBase.

## Contexte

« Articles » montre tous les articles des flux suivis, du plus récent au plus ancien, par pages de 50, sans distinguer ceux déjà lus : le pitch de `005-f-lecture-chronologique` reportait ici l'état lu, les compteurs et « marquer comme lu ». Chaque jour, les articles déjà parcourus repassent devant ceux qui restent à lire, et l'utilisateur doit se souvenir de l'endroit où il s'était arrêté. Miniflux, que l'utilisateur principal quitte pour RssBase, montre les non-lus, marque une page lue d'un geste et garde un historique des articles lus. Sans ce geste, RssBase ne le remplace pas au quotidien, et le signal d'arrêt de la vision, l'ancien lecteur rouvert, reste allumé.

La vision prévoyait un curseur par flux : la date du dernier article vu (H4). Avec des listes du plus récent au plus ancien, marquer une page comme lue en avançant ce curseur marquerait lus des articles plus anciens jamais vus. L'état de lecture devient donc une marque par article, gardée par RssBase et non dans le compte AT Protocol. La vision a été éditée le 2026-12-03 pour en faire une exception durable.

## Alignement vision

- **Problème adressé** : indirectement. La feature sert la lecture quotidienne, pas la portabilité : l'état de lecture reste chez RssBase et ne suit pas l'utilisateur dans un autre lecteur.
- **Audience servie** : l'utilisateur principal, dans sa lecture quotidienne (P4).
- **Principes respectés** :
  - Le principe 1 et l'anti-objectif « pas de donnée captive » sont tenus par l'exception que la vision leur donne depuis le 2026-12-03 : l'état de lecture est la seule donnée d'utilisateur gardée durablement chez RssBase, sans export ni migration.
  - Le principe 3 est tenu : l'état de lecture est privé, visible du seul compte.
  - Le principe 4 est tenu : « Articles » et la page d'un flux gardent l'ordre de parution. « Historique » suit la date de lecture, un ordre que l'utilisateur explique.
  - Le principe 2 n'est pas touché : le lexicon ne change pas.
- **Hypothèse testée** : aucune. H4 est invalidée par décision, au cadrage de cette story.
- **Impact North Star** : neutre. Elle ne porte plus que sur les abonnements et les favoris.

## Utilisateurs concernés

- **Utilisateur connecté** : ne voit plus dans « Articles » que ce qu'il n'a pas lu, marque une page ou un article lu, voit combien d'articles restent à lire, retrouve ses lectures dans « Historique ».
- **Utilisateur qui s'abonne à un flux déjà suivi dans RssBase** : ne reçoit en non-lus que les articles que le flux publie encore ; les plus anciens restent sur la page du flux.
- **Utilisateur présent à la mise en service** : retrouve tous ses articles en non-lus.
- **Visiteur non connecté** : aucun changement.

## User Stories

- En tant qu'**utilisateur connecté**, je veux marquer comme lue la page d'articles que je viens de parcourir afin de voir ensuite ceux qui restent.
- En tant qu'**utilisateur connecté**, je veux qu'un article que j'ouvre soit marqué lu afin de ne pas le retrouver dans « Articles ».
- En tant qu'**utilisateur connecté**, je veux annuler le marquage d'une page afin de rattraper un clic de trop.
- En tant qu'**utilisateur connecté**, je veux remettre un article en non-lu afin d'y revenir plus tard.
- En tant qu'**utilisateur connecté**, je veux retrouver les articles que j'ai lus, le dernier en tête, afin de rouvrir un article lu la veille.
- En tant qu'**utilisateur connecté**, je veux voir combien d'articles restent à lire, en tout et flux par flux, afin de savoir où j'en suis.
- En tant qu'**utilisateur connecté**, je veux voir sur la page d'un flux quels articles j'ai déjà lus afin de rattraper un site en particulier.
- En tant qu'**utilisateur qui s'abonne à un flux suivi depuis longtemps dans RssBase**, je ne veux PAS recevoir des centaines d'articles anciens en non-lus.
- En tant qu'**utilisateur connecté**, je ne veux PAS que « Marquer la page comme lue » marque un article que je n'ai pas vu.

## Règles métier

**Ce qui est non lu**

1. Pour un compte, un article d'un flux suivi est non lu, lu, ou antérieur à l'abonnement. « Articles » ne montre que les non-lus, du plus récent au plus ancien, par pages de 50.
2. Un article qui arrive dans un flux suivi est non lu.
3. Quand l'utilisateur s'abonne à un flux, les articles que ce flux publie encore à ce moment sont non lus. Les plus anciens, gardés par RssBase pour d'autres lecteurs, sont antérieurs : ni dans « Articles », ni dans « Historique ».
4. À la mise en service, tous les articles déjà dans RssBase, pour les flux que chaque compte suit, sont non lus. Un compte absent depuis plus de 30 jours, dont RssBase ne connaît alors plus les flux, suit la règle 3 à son retour.
5. Un article modifié par son site, ou republié par son flux, garde son état.

**Marquer lu**

6. « Marquer la page comme lue » marque lus les articles non lus affichés au moment du clic, y compris ceux arrivés en direct pendant la lecture. Un article qui n'était pas affiché n'est jamais marqué. Aucun bouton ne marque tout.
7. Après ce marquage, la liste montre les non-lus qui suivaient la page marquée. Un message propose « Annuler » pendant 8 secondes, comme après un désabonnement : « Annuler » remet ces articles en non-lus et ramène la page marquée.
8. Ouvrir un article le marque lu, que ce soit sa page dans RssBase ou son original par « Original » ou « Lire l'original ». Cela vaut aussi pour un article antérieur ouvert depuis la page de son flux.
9. Sur la page d'un article, « Précédent » et « Suivant » suivent la liste d'où l'on vient, même si l'article qu'on quitte vient d'être marqué lu.
10. La page d'un article lu, et chaque article de « Historique », proposent « Marquer comme non lu ». L'article revient dans « Articles » et quitte « Historique ».

**Page d'un flux**

11. La page d'un flux montre tous ses articles, du plus récent au plus ancien, les lus et les antérieurs atténués. Son « Marquer la page comme lue » ne marque que les non-lus affichés, puis montre la page qui suit, avec le même « Annuler ».

**Historique**

12. Une troisième rubrique, « Historique » sur fr.rssbase.io et « History » sur rssbase.io, suit « Articles » et « Abonnements ». Elle liste les articles que l'utilisateur a lus, le dernier lu en tête, par pages de 50, avec la même présentation que « Articles ». Les articles d'une page marquée lue d'un coup y gardent entre eux leur ordre de parution.
13. « Historique » ne montre que les articles des flux suivis.

**Compteurs**

14. La rubrique « Articles » porte le nombre de non-lus du compte, et « Abonnements » celui de chaque flux. Rien ne s'affiche à zéro.
15. Quand tout est lu, « Articles » le dit et mène à « Historique ». Les états actuels, sans abonnement et articles en route, restent.

**Désabonnement et effacement**

16. Au désabonnement, l'état de chaque article du flux est gardé, lu comme non lu. Ses articles quittent « Articles », « Historique » et les compteurs tant que le flux n'est plus suivi, et y reviennent au réabonnement. Les articles que l'utilisateur n'a jamais eus, ni lus ni non lus, suivent alors la règle 3. Il en va de même au retour d'un compte absent depuis plus de 30 jours.
17. Quand RssBase efface les articles d'un flux que plus personne ne suit, leurs marques disparaissent avec eux.

**Confidentialité**

18. L'état de lecture n'est visible que du compte. Il est gardé par RssBase, n'est jamais écrit dans le compte AT Protocol, ne s'exporte pas, et reste le même d'un appareil à l'autre.
19. Quand le compte de l'utilisateur ne répond pas, marquer lu, « Marquer comme non lu » et « Historique » fonctionnent pour les flux connus à sa dernière visite.

## Critères d'acceptation

- [x] « Articles » ne montre que les articles non lus, du plus récent au plus ancien, par pages de 50.
- [x] « Marquer la page comme lue » retire de « Articles » les articles affichés, et la liste montre les non-lus qui suivaient.
- [x] Un article arrivé en direct sur la page est marqué avec elle ; un article qui n'était pas affiché ne l'est pas.
- [x] « Annuler », dans les 8 secondes, remet les articles de la page en non-lus et ramène la page marquée.
- [x] Ouvrir la page d'un article, ou cliquer « Original » ou « Lire l'original », le marque lu.
- [x] Depuis un article ouvert à partir de « Articles », « Suivant » mène à l'article suivant de cette liste.
- [x] « Marquer comme non lu », sur la page d'un article ou dans « Historique », ramène l'article dans « Articles » et le retire de « Historique ».
- [x] « Historique » liste les articles lus, le dernier lu en tête, par pages de 50, sans les articles antérieurs à l'abonnement.
- [x] La page d'un flux montre tous ses articles, les lus et les antérieurs atténués, et son « Marquer la page comme lue » ne marque que ses non-lus affichés.
- [x] S'abonner à un flux déjà suivi dans RssBase ne rend non lus que les articles que le flux publie encore.
- [x] Le nombre de non-lus s'affiche sur « Articles » et pour chaque flux sur « Abonnements », et disparaît à zéro.
- [x] Quand tout est lu, « Articles » le dit et mène à « Historique ».
- [x] Après un désabonnement puis un réabonnement, les articles lus avant le sont toujours et reviennent dans « Historique ».
- [x] Un compte ne voit jamais l'état de lecture d'un autre compte.
- [x] À la mise en service, tous les articles déjà présents dans les flux suivis sont non lus.
- [x] Les nouveaux libellés existent en français et en anglais.

## Hors scope

- **Recherche dans les articles** : story à part, à ajouter au backlog ; elle ne dépend pas de l'état lu.
- **« Tout marquer comme lu »** : on marque page par page.
- **Marquer un article depuis sa ligne, sans l'ouvrir** : seuls la page et l'ouverture marquent.
- **Favoris** : ligne `favoris` du backlog.
- **Raccourcis clavier** : non livrés.
- **Export de l'état de lecture, écriture dans le compte AT Protocol, lexicon de l'état de lecture** : exclus par la vision (principe 1, exception).
- **Réglages de lecture** : ne pas marquer lu à l'ouverture, ordre du plus ancien au plus récent, purge des articles lus.

## Impacts transverses

- **Traduction / langues** : oui. « Marquer la page comme lue », « Marquer comme non lu », « Historique » / « History », compteurs, message de marquage et « Annuler », état « tout est lu ».
- **Droits d'accès** : inchangés. Aucune nouvelle autorisation demandée au fournisseur.
- **Cloisonnement des données** : l'état de lecture d'un compte n'est visible que de lui.
- **Apparence / déclinaisons** : non. Mêmes écrans sur les deux sites.
- **Exposition à des tiers** : non. Rien n'est écrit dans le compte : ni le fournisseur ni une autre application ne voient l'état de lecture.
- **Emails / notifications** : non.
- **Données existantes** : aucune marque n'existe. Tous les articles déjà présents dans les flux suivis sont non lus à la mise en service (règle 4).
- **Comportement par défaut** : qui ne marque jamais de page voit quand même les articles qu'il ouvre quitter « Articles ».

## Questions ouvertes

- **Compteurs et articles arrivés en direct** : quand un article arrive pendant que la page est ouverte, il s'ajoute à la liste ; le compteur de « Articles » doit-il suivre ? Options : (a) le compteur est juste à l'affichage de chaque page et après un marquage, (b) il suit aussi les arrivées en direct. Recommandé : (a), la liste montre déjà les arrivées, et la mise à jour en direct reste possible plus tard. → tranché : (a), au plan.
- **Total très grand** : à la mise en service, un compte peut avoir des milliers de non-lus. Options : (a) afficher le nombre exact, (b) plafonner l'affichage (« 999+ »). Recommandé : (b), le badge garde sa taille dans la navigation, à prototyper. → tranché : (b), au plan.

---

## Annexe — Pistes pour le plan

- **Marques** : une table locale (compte, article, date de lecture), effacée avec l'article. L'historique se lit par compte et date de lecture, à indexer ; la liste des non-lus exclut les marques du compte. `EXPLAIN` exigé par `AGENTS.md` sur ces requêtes et sur les compteurs, calculés à chaque page qui affiche la navigation.
- **Antérieurs** : une borne par abonnement, la date à partir de laquelle ses articles sont non lus. `account_feed` est reconstruit à chaque ouverture et vidé pour les comptes absents par `AccountFeedRepository::removeAbsentSince()` : une borne qui y vivrait serait perdue au retour d'un compte inactif, qui verrait ses non-lus devenir antérieurs. La règle 4 demande une borne nulle pour les abonnements existants à la mise en service, et la règle 16 une borne posée au réabonnement.
- **« Encore publiés »** : `article` ne garde que `first_seen_at`. Savoir ce que le flux publie au moment de l'abonnement demande une date de dernier passage par article, ou de prendre pour borne le plus ancien article de la dernière lecture du flux.
- **« Marquer la page comme lue »** : la requête porte les identifiants des articles affichés, ceux ajoutés par Mercure compris, jamais une plage de dates. « Annuler » peut reprendre `dismiss_controller.js` et le message du désabonnement.
- **« Lire l'original »** : le lien ouvre le site dans un nouvel onglet ; le marquer lu demande un passage par RssBase, à restreindre à l'adresse de l'article, ou un envoi en arrière-plan au clic.
- **Précédent / Suivant** : `ListCursor` et `ArticlePage` voisinent dans une liste de non-lus dont l'article ouvert vient de sortir.
- **À réaligner** : les règles de domaine d'`AGENTS.md` (« Read state is one cursor per feed », « Read state and favorites are private, stored in spaces », la phrase d'introduction), la règle transverse et C3.4 / C3.5 de `forge/product-backlog.md` par `/forge:product-backlog`, le glossaire après livraison.
