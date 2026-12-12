# Un article qui arrive par plusieurs flux ne s'affiche qu'une fois

> **But** : figer l'intention métier du regroupement des copies d'un article : quand un lecteur reçoit le même article par plusieurs de ses flux, laquelle s'affiche, ce que deviennent les autres, et ce qui ne change pas.
> **Registre** : fonctionnel
> **Story** : `forge/story/016-f-doublons-articles/`
> **Amont** : aucun

Quand plusieurs flux d'un lecteur mènent au même article, ses listes ne le montrent qu'une fois : la copie du flux du site de l'article s'il le suit, sinon celle du relais le plus récent. La ligne dit combien d'autres sources ont l'article, et sa page les nomme. Lu, « Favoris » et « À lire plus tard » valent pour toutes les copies.

## Contexte

Un article appartient aujourd'hui à son flux : deux flux qui mènent au même article en font deux articles. Un lecteur qui suit le flux d'un blog et celui de Hacker News, qui relaie un de ses billets, voit le billet deux fois dans « Articles », compté deux fois dans ses non-lus. Lire une ligne laisse l'autre non lue. Depuis la catégorie « aggregator » (story 015), un canal Telegram ou un flux Reddit qui relaie le même billet mène lui aussi à son adresse : trois lignes pour un article. Un agrégateur qui republie le lien en ajoute une quatrième, et un site dont le lecteur suit le flux principal et celui d'une rubrique donne deux fois le même billet.

Le lecteur trie à la main ce que RssBase peut savoir être le même article. « Marquer la page comme lue » n'atteint pas les copies d'une autre page, qui restent non lues. Plus le lecteur suit d'agrégateurs, plus sa liste se remplit de doublons : c'est le lecteur qui suit le plus de sources qui lit le moins bien dans RssBase.

## Alignement vision

- **Problème adressé** : indirectement. La portabilité n'en dépend pas, mais RssBase doit remplacer FreshRSS ou Miniflux au quotidien (horizon 3-6 mois). Une liste pleine de doublons pousse à rouvrir l'ancien lecteur (signal d'arrêt).
- **Audience servie** : l'utilisateur principal, dans sa lecture quotidienne (P4), quand il suit des agrégateurs et les sites qu'ils relaient.
- **Principes respectés** :
  - Principe 1 : rien de nouveau n'est gardé pour le lecteur. L'état de lecture reste l'exception admise, « Favoris » et « À lire plus tard » restent le prototype qu'ils sont.
  - Principe 3 : rien n'est publié. Les autres sources ne sont que des flux du lecteur, montrées à lui seul.
  - Principe 4 : mis sous tension, et assumé. Une ligne tient lieu de plusieurs copies, mais « +N sources » le dit, la page de l'article les nomme, la page de chaque flux garde toutes ses entrées, et la ligne se classe à la date qu'elle affiche.
- **Hypothèse testée** : aucune.
- **Impact North Star** : neutre. Rien n'est écrit dans le compte, le lexicon ne change pas.

## Utilisateurs concernés

- **Lecteur qui reçoit le même article par plusieurs flux** : une ligne au lieu de plusieurs, un seul non-lu, les autres sources sur la page de l'article.
- **Lecteur dont les flux ne se recoupent pas** : aucun changement.
- **Autres lecteurs des mêmes flux** : leurs lignes ne dépendent que de leurs propres abonnements.
- **Administrateur** : aucun changement.
- **Autre application de l'Atmosphere** : aucun changement.

## User Stories

- En tant que **lecteur qui suit un site et des agrégateurs qui le relaient**, je veux voir chaque article une seule fois dans « Articles » afin de ne pas trier moi-même les doublons.
- En tant que **lecteur qui suit le flux du site**, je veux que la ligne vienne de ce flux afin de lire l'article tel que son site le publie.
- En tant que **lecteur qui ne suit que des agrégateurs**, je veux la copie du relais le plus récent afin que la ligne suive la dernière fois qu'on m'a signalé l'article.
- En tant que **lecteur**, je veux voir sur la ligne combien d'autres sources ont l'article, et sur sa page lesquelles, afin de retrouver le post ou le fil de chacune.
- En tant que **lecteur**, je veux que lire l'article une fois le marque lu partout, et qu'un relais arrivé plus tard ne le remette pas en non-lu, afin de ne pas lire deux fois.
- En tant que **lecteur**, je veux que l'étoile ou l'horloge mise sur une copie vaille pour l'article afin de le retrouver dans « Favoris » ou « À lire plus tard » quelle que soit la copie montrée.
- En tant que **lecteur**, je veux que la page d'un flux garde toutes ses entrées afin de voir tout ce qu'un agrégateur a relayé.
- En tant que **lecteur**, je ne veux PAS que deux articles d'adresses différentes soient réunis parce qu'ils ont le même titre.

## Règles métier

**Le même article**

1. Deux copies sont le même article quand elles mènent à la même adresse. L'adresse d'une copie est celle que « Original » ouvre sur sa ligne : l'adresse de l'entrée, ou, pour un flux que le lecteur range dans « aggregator », l'article relayé (story 015).
2. Les adresses se comparent rangées, comme celle d'un flux : le schéma (http ou https), le port par défaut, le fragment et les barres obliques finales ne comptent pas. Les paramètres de suivi `utm_*` ne comptent pas non plus. Tout autre paramètre compte.
3. Le titre ne compte pas : deux articles d'adresses différentes restent deux articles. Une entrée sans adresse n'est le même article qu'aucune autre.
4. Deux entrées du même flux qui mènent à la même adresse sont le même article : un agrégateur qui republie un lien.
5. Seuls comptent les flux que le lecteur suit, en public comme en privé.

**L'original et les relais**

6. Une copie est un original quand l'adresse qu'elle ouvre reste sur le site de son flux. Comme dans la story 015, un « www. » devant le nom ne fait pas un autre site. Les autres copies sont des relais : l'entrée d'un flux rangé dans « aggregator » qui mène à l'article relayé, et l'entrée d'un flux dont l'adresse mène déjà vers un autre site, comme le flux de Hacker News, même hors de la catégorie.
7. La ligne montre :
   1. l'original, quand le lecteur suit un flux qui l'a ;
   2. entre plusieurs originaux, comme le flux principal d'un site et celui d'une rubrique, celui qui l'a apporté le premier ;
   3. sans original, le relais le plus récent par la date de son entrée.
8. La ligne passe à une autre copie quand une copie qui la devance arrive : l'original après un relais, un relais plus récent qu'un autre. Elle y passe aussi quand le lecteur se désabonne du flux de la copie montrée. L'état de l'article ne change pas.
9. La ligne se classe à la date de la copie qu'elle montre, celle qu'elle affiche. Un original non lu d'il y a deux semaines, relayé aujourd'hui, reste à sa date.

**Les autres sources**

10. La ligne d'un article qui a d'autres copies dit combien, sans les nommer : « +1 source », « +2 sources » (+1 source, +2 sources). Sauf sur la page d'un flux, qui ne parle que de ses entrées.
11. La page de l'article nomme le flux de chaque autre copie, avec « Voir sur … » vers son entrée quand l'entrée a une autre adresse que l'article, comme le post Telegram ou le fil Reddit. Elle les montre quelle que soit la copie ouverte, depuis une liste ou depuis la page d'un flux.
12. « Original » ouvre l'article, la même adresse pour toutes les copies.

**Un seul état pour toutes les copies**

13. Lu, non lu, « Favoris » et « À lire plus tard » valent pour l'article, toutes copies comprises. Ouvrir une copie, « Original », « Marquer la page comme lue », « Marquer comme non lu », l'étoile et l'horloge agissent sur toutes.
14. L'article est lu dès qu'une de ses copies l'est : un relais arrivé après la lecture arrive lu.
15. Un article sur une étagère y reste quand la copie montrée change, et la ligne de l'étagère montre la copie que donne la règle 7.

**Où les copies se regroupent**

16. « Articles », la liste d'une catégorie, « Historique », « Favoris » et « À lire plus tard » montrent l'article une fois.
17. La liste d'une catégorie montre chaque article non lu dont une copie est dans un flux de la catégorie, sur la même ligne que « Articles » : la liste « aggregator » montre le billet relayé sur la ligne du blog, avec « +N sources ».
18. La page d'un flux montre toutes ses entrées, comme aujourd'hui, chacune avec l'état de son article et sans « +N sources ».

**Les nombres de non-lus**

19. Le nombre à côté de « Articles » et ceux de la barre des catégories comptent l'article une fois, comme leurs listes.
20. Dans « Abonnements », chaque flux compte sa copie, comme sa page la montre : la somme des flux peut dépasser le total.

**Quand ça s'applique**

21. Toujours, sans réglage.
22. Les articles déjà reçus se regroupent dès l'affichage suivant, avec un état réuni : un article dont une copie était lue est lu, un article dont une copie était sur une étagère y est.
23. Ranger un flux dans « aggregator », ou l'en retirer, change l'adresse de ses copies (story 015), donc leurs regroupements, dès l'affichage suivant.
24. Un flux retiré de « aggregator » rend ses entrées à part, et chacune garde l'état qu'avait l'article : lu, dans « Favoris », dans « À lire plus tard ». Rien ne redevient non lu par un changement de catégorie.

## Critères d'acceptation

- [x] Un lecteur qui suit le flux d'un blog et un flux qui relaie un de ses billets voit le billet une fois dans « Articles », sous le nom du blog, avec « +1 source ».
- [x] Sans le flux du blog, avec deux agrégateurs qui relaient le billet, la ligne vient du relais le plus récent, à sa date.
- [x] Le billet donné par son flux avec `?utm_source=rss`, ou en http, et relayé sans ce paramètre, ou en https, ne fait qu'une ligne.
- [x] Deux articles d'adresses différentes et de même titre restent deux lignes.
- [x] Un agrégateur qui relaie deux fois le même lien donne une ligne, avec « +1 source ».
- [x] Le flux de Hacker News, sans catégorie, compte comme un relais : la ligne garde le blog.
- [x] Un canal Telegram qui relaie le billet se regroupe avec le blog quand il est rangé dans « aggregator », et reste une ligne à part sinon.
- [x] Ouvrir la ligne marque lues toutes les copies : la page de chaque flux les montre lues, le nombre de « Articles » baisse de un, et celui de chaque flux concerné de un.
- [x] Un relais arrivé après la lecture du billet arrive lu.
- [x] « Marquer comme non lu » remet l'article non lu sur la page de chaque flux qui l'a.
- [x] L'étoile mise sur la copie d'un agrégateur reste quand l'original arrive : « Favoris » montre la ligne du blog, étoilée, et la retirer là retire l'article de « Favoris ».
- [x] La page de l'article nomme chaque autre source, avec « Voir sur … » vers son entrée quand elle en a une à elle.
- [x] La liste de la catégorie « aggregator » montre le billet relayé sur la ligne du blog, avec « +N sources », comme « Articles », et la barre des catégories le compte une fois dans chaque catégorie qui a une de ses copies.
- [x] La page d'un agrégateur montre toutes ses entrées, y compris celles regroupées sous le blog, sans « +N sources ».
- [x] Un canal Telegram retiré de « aggregator » montre de nouveau ses posts à part, lus quand le billet l'était.
- [x] Quand l'original arrive après un relais déjà affiché, la ligne passe au blog, à sa date, avec l'état qu'avait l'article.
- [x] Deux flux du même site, le principal et une rubrique, donnent une ligne, sous le flux qui a apporté l'article le premier.
- [x] Les articles reçus avant la livraison se regroupent aussi, lus si une de leurs copies l'était.
- [x] « +N sources » et les libellés des sources de la page de l'article existent en français et en anglais.
- [x] Un autre compte qui ne suit qu'un de ces flux voit ses lignes inchangées.

## Hors scope

- **Même article sous des adresses différentes** : une dépêche reprise par deux journaux, une page AMP, un lien raccourci restent des articles distincts. Le titre ne compte pas (règle 3).
- **Autres paramètres de suivi** que `utm_*` (`fbclid`, `ref`…) : ils comptent dans l'adresse.
- **Regroupement sur la page d'un flux** : elle garde toutes ses entrées (règle 18).
- **Réglage pour couper le regroupement** : il est toujours actif (règle 21).
- **Discussion de Hacker News** : le lien vers le fil, que le flux ne donne pas comme adresse d'entrée, reste hors de portée, comme dans la story 015.
- **Article complet, analyse des articles, statistiques et rubriques** : partagés par les lecteurs d'un flux, ils restent ceux de chaque copie.
- **Favoris dans le compte** : quand la ligne `favoris` du backlog écrira les favoris dans le lexicon, elle devra reprendre la règle 13. Rien ne change dans le compte ici.
- **Recherche d'articles** : pas encore livrée (`recherche-articles`).

## Impacts transverses

- **Traduction / langues** : oui. « +1 source », « +N sources » (+1 source, +N sources) et l'intitulé des sources sur la page de l'article, en français et en anglais. Le glossaire gagne la règle aux entrées « Articles » et « Page d'un article ».
- **Droits d'accès** : inchangés.
- **Cloisonnement des données** : le regroupement d'un lecteur ne dépend que de ses abonnements. Rien ne montre aux autres lecteurs d'un flux quelles autres sources il suit, et le nom d'un flux suivi en privé ne s'affiche qu'à lui.
- **Apparence / déclinaisons** : « +N sources » sur la ligne et les sources de la page de l'article, sur les deux sites, sur écran large comme sur téléphone, dans le thème sombre.
- **Exposition à des tiers** : non. Rien de nouveau n'est écrit dans le compte, le lexicon ne change pas.
- **Emails / notifications** : non.
- **Données existantes** : oui, perçu par le lecteur. Les copies déjà reçues se regroupent dès l'affichage suivant, avec un état réuni (règle 22).
- **Comportement par défaut** : actif pour tous. Un lecteur dont les flux ne se recoupent pas ne voit rien changer.

## Questions ouvertes

- **« +N sources » sur la page d'un flux** : sur la page d'un flux, la ligne d'une entrée qui a d'autres copies dit-elle aussi « +N sources » ? Options : (a) oui, la même ligne partout, (b) non, la page d'un flux ne parle que de ses entrées. Recommandé : (a), sur la page d'un agrégateur le lecteur voit quelles entrées sont aussi ailleurs, et la ligne reste la même partout. → tranché au plan : (b), la page d'un flux reste comme aujourd'hui (règles 10 et 18).
- **Articles d'une ancienne adresse** : après un changement d'adresse, les articles de l'ancien flux s'affichent sous le nouveau. Comptent-ils comme des copies du nouveau flux pour la règle 7 et pour le nombre de « Abonnements » ? Options : (a) oui, (b) non. Recommandé : (a), le lecteur les voit sous le nouveau flux. Délégué au plan. → tranché au plan : (a), les listes rattachent déjà une ancienne adresse au flux suivi.

---

## Annexe — Pistes pour le plan

- Un article est unique par flux (`uniq_article_feed_identity` sur `feed_id, identity`, `app/src/Entity/Article.php:20`). Piste : une clé de l'adresse rangée, calculée à la lecture du flux pour l'adresse de l'entrée et pour la cible, comme `article.target_url` (story 015), avec une version comme `ArticleTarget::VERSION` / `feed.targets_version` pour rattraper les articles déjà reçus (`App\Feed\Refresh\ArticleTargets`).
- Rangement de l'adresse : `FeedAddress` range déjà le schéma, le port par défaut, le fragment et les barres finales (`app/src/Feed/FeedAddress.php:10`) ; reste à retirer `utm_*`. Ne pas confondre avec la clé du record d'abonnement, documentée dans le lexicon.
- Original ou relais : `LinkedSite::of($url, $feedSite)` dit déjà si une adresse quitte le site du flux.
- La clé d'une copie dépend du lecteur : la cible ne vaut que pour un compte qui range le flux dans « aggregator » (`EXISTS` sur `account_feed_category`, story 015). Deux clés candidates par article, choisies à la requête.
- État réuni : `read_article`, `unread_article` et `shelved_article` sont par `article_id`. Pistes : (a) écrire l'état sur toutes les copies du lecteur dans `ReadState` et `Shelf`, ce qui garde les compteurs par flux tels quels ; (b) lire l'état par clé d'adresse. À trancher avec la règle 14 (relais arrivé lu) et la règle 22 (reprise).
- Listes : `ArticleLists` pagine par curseur (`ListCursor`), et « Marquer la page comme lue » s'arrête à ce qui était affiché (`MarkedPage`, `shownUpTo`). Regrouper sans casser la pagination ni l'arrêt ; EXPLAIN sur une base représentative, avec des agrégateurs.
- `moved_feed` : le report de la story 010 (« Un mémo qui remplace un flux par un autre dans les listes touche toutes les lectures par flux ») demande de lister chaque lecture qui prend la clé du flux suivi.
- Ajout en direct : les nouveaux articles s'ajoutent à la liste pendant « Actualiser » (`templates/components/ArticleList.html.twig`). Une copie qui arrive doit remplacer ou laisser la ligne existante, pas en ajouter une seconde.
- Page de l'article : « Voir sur … » de la story 015 (`templates/article/show.html.twig`) pour les entrées des autres sources.
