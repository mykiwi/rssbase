# Modifier un abonnement et ranger ses flux par catégories

> **But** : figer l'intention métier de la modification d'un abonnement (titre, adresse, visibilité) et des catégories : ce que l'utilisateur change, ce qui devient public, et ce que gardent ses articles quand l'adresse d'un flux change.
> **Registre** : fonctionnel
> **Story** : `forge/story/010-f-modifier-abonnement-categories/`
> **Amont** : aucun

Chaque abonnement a un écran « Modifier ». On peut y renommer le flux, changer son adresse sans perdre ses articles, choisir sa visibilité, se désabonner et lui donner des catégories. Les catégories sont enregistrées dans le compte, servent à lire un flux de catégorie en catégorie et se renomment d'un coup. Elles sont publiques sur un abonnement public, et l'interface le dit. Après un import OPML, RssBase propose de transformer les dossiers du fichier en catégories.

## Contexte

Aujourd'hui, un abonnement ne se modifie pas. Son titre est celui que le flux annonçait le jour de l'abonnement. Quand un flux déménage sans redirection, il faut se désabonner de l'ancienne adresse puis s'abonner à la nouvelle. On perd alors l'historique, les favoris et « À lire plus tard » de ce flux, et ses derniers articles reviennent en non lus. La visibilité se change seulement depuis « Abonnements ».

RssBase n'a pas de catégories. Avec quelques dizaines de flux, « Articles » mélange tout. On ne peut pas lire d'abord le sport, puis le travail. FreshRSS et Miniflux, les lecteurs que la vision veut remplacer, rangent leurs flux en catégories, et leurs exports OPML les gardent sous forme de dossiers. L'import OPML de RssBase lit ces dossiers pour la revue, puis les oublie. Un utilisateur qui arrive avec 200 flux bien rangés repart donc d'une liste plate.

Au cadrage, la demande comprenait aussi des statistiques par flux : le nombre d'articles par jour, et la part des adresses de ses articles par rubrique (`/sport/`, `/sport/tennis-de-table/`). Elles serviront à préparer un filtre par rubrique. Elles sont découpées en story à part, et le filtre en une troisième. Aucune ligne du backlog ne porte encore ces trois sujets.

## Alignement vision

- **Problème adressé** : directement. Les catégories sont une donnée que les autres lecteurs gardent chez eux. Ici elles vivent dans le compte, avec l'abonnement, et une autre application peut les relire. Garder les dossiers à l'import rend la reprise depuis FreshRSS ou Miniflux complète.
- **Audience servie** : l'utilisateur principal, dans l'entretien de ses abonnements (P5), sa lecture quotidienne (P4) et sa reprise depuis un autre lecteur (P3).
- **Principes respectés** :
  - Principe 1 : le titre et les catégories sont écrits dans le compte. Le lien entre l'ancienne et la nouvelle adresse d'un flux reste chez RssBase. Il ne sert qu'à afficher l'historique et les articles déjà vus, c'est-à-dire l'état de lecture, qui est l'exception assumée du principe.
  - Principe 2 : le lexicon gagne deux champs optionnels, le titre choisi et les catégories, aux noms de ceux de Skyreader. Aucun champ existant ne change de sens, aucun changement n'est cassant, et les deux champs sont documentés.
  - Principe 3 : les catégories suivent la visibilité de leur abonnement. Elles sont publiques s'il est public, privées s'il est privé. L'écran le dit, et rendre un abonnement public montre ce qui sera publié.
  - Principe 4 : la liste d'une catégorie est chronologique, comme « Articles ».
- **Hypothèse testée** : aucune directement. Les catégories publiques enrichiront plus tard la découverte des abonnements d'autres comptes (H3).
- **Impact North Star** : direct. Une nouvelle donnée de l'utilisateur, ses catégories, vit dans son compte et nulle part ailleurs.

## Utilisateurs concernés

- **Utilisateur connecté** : modifie le titre, l'adresse, la visibilité et les catégories de chaque abonnement, lit ses articles catégorie par catégorie, renomme et supprime ses catégories.
- **Utilisateur qui importe un fichier OPML avec des dossiers** : après l'import, choisit les dossiers à garder comme catégories.
- **Utilisateur dont le fournisseur n'a pas les spaces** : ses abonnements privés gardés chez RssBase ont aussi des catégories, et l'export OPML les range dans des dossiers.
- **Autre application ou visiteur de l'Atmosphere** : lit le titre et les catégories des abonnements publics d'un compte, comme il lit déjà leur adresse.
- **Autres lecteurs d'un même flux** : aucun changement. Le titre, l'adresse et les catégories qu'un compte choisit ne valent que pour lui.
- **Administrateur** : aucun changement.

## User Stories

- En tant qu'**utilisateur connecté**, je veux renommer un flux afin de le reconnaître sous le nom que je choisis.
- En tant qu'**utilisateur connecté**, je veux changer l'adresse d'un flux qui a déménagé afin de continuer à le suivre sans perdre son historique, mes favoris et ce que je gardais pour plus tard.
- En tant qu'**utilisateur connecté**, je veux tout régler d'un abonnement au même endroit (titre, adresse, catégories, visibilité, désabonnement) afin de ne pas chercher chaque action dans une page différente.
- En tant qu'**utilisateur connecté**, je veux donner une ou plusieurs catégories à un flux afin de ranger mes abonnements.
- En tant qu'**utilisateur connecté**, je veux lire les articles non lus d'une seule catégorie afin de lire un sujet à la fois.
- En tant qu'**utilisateur connecté**, je veux renommer ou supprimer une catégorie en une fois afin de corriger mon rangement sans reprendre chaque flux.
- En tant qu'**utilisateur connecté**, je veux savoir, avant d'enregistrer, que les catégories d'un abonnement public seront lisibles par tout le monde afin de ne rien publier par mégarde.
- En tant qu'**utilisateur qui importe un fichier OPML**, je veux transformer les dossiers de mon ancien lecteur en catégories, en choisissant lesquels, afin de retrouver mon rangement sans publier un nom de dossier que je préfère garder pour moi.
- En tant qu'**utilisateur connecté**, je ne veux PAS que l'adresse ou le titre que je choisis change le flux pour ses autres lecteurs.
- En tant qu'**utilisateur connecté**, je ne veux PAS voir revenir en non lus des articles déjà lus quand je change l'adresse d'un flux.

## Règles métier

**L'écran « Modifier »**

1. Chaque abonnement a un écran « Modifier ». On l'ouvre depuis la page du flux, parmi les actions à droite de son titre, et depuis la ligne du flux dans « Abonnements ».
2. L'écran réunit le titre, l'adresse, les catégories et la visibilité, ainsi que « Se désabonner ». Rien n'est écrit avant « Enregistrer ». Quitter l'écran sans enregistrer ne change rien.
3. « Se désabonner » se comporte comme aujourd'hui (message et « Annuler » pendant 8 secondes) et ramène à « Abonnements ».
4. Si l'enregistrement rend l'abonnement public, la confirmation de « Rendre public » s'affiche avant toute écriture. Elle montre l'adresse, le titre choisi **et les catégories** qui seront publiés. Les champs qu'une autre application a mis dans l'abonnement privé ne sont pas publiés : l'écran ne peut pas les montrer.

**Le titre**

5. Le titre tient sur une ligne, 512 caractères au plus.
6. Vider le champ redonne le titre que le flux annonçait le jour de l'abonnement.
7. Le titre choisi s'affiche partout où ce compte voit le flux : listes, page du flux, page d'un article, étagères.

**L'adresse**

8. La nouvelle adresse suit les règles et les messages de « S'abonner ». L'adresse d'un site suffit. S'il propose plusieurs flux, on en choisit un. Une adresse qui n'est pas un flux est refusée avec le même message qu'à l'abonnement.
9. Une adresse qui désigne un autre flux déjà suivi affiche « Vous suivez déjà ce flux » et ne change rien. Une adresse qui désigne le flux actuel, sous une autre forme, ne change rien non plus.
10. Après le changement, l'abonnement garde sa visibilité, ses catégories, sa date d'abonnement (donc sa place dans la liste) et son titre s'il a été choisi. Sinon, il prend celui qu'annonce le nouveau flux.
11. Les articles déjà parus à la nouvelle adresse ne deviennent pas non lus. Seuls ceux qui paraissent ensuite arrivent en non lus.
12. Les articles de l'ancienne adresse restent tels qu'ils étaient. Les non lus restent dans « Articles ». La page du flux montre les articles des deux adresses : ceux de l'ancienne parus jusqu'au changement, et une seule fois un article que la nouvelle adresse publie de nouveau. L'Historique, « Favoris » et « À lire plus tard » gardent les leurs. RssBase ne lit plus l'ancienne adresse pour ce compte.
13. Plusieurs changements successifs gardent les articles de toutes les adresses précédentes.
14. Le lien entre les anciennes adresses et la nouvelle reste chez RssBase, comme l'état de lecture : une autre application ne voit que la nouvelle adresse. Se désabonner oublie ce lien un jour plus tard (« Annuler » le retrouve d'ici là), et suivre de nouveau l'ancienne adresse l'oublie aussitôt. Une adresse changée par une autre application compte comme un désabonnement suivi d'un nouvel abonnement.
15. Sur un abonnement privé, la nouvelle adresse reste privée et n'est jamais publiée.

**Les catégories**

16. Un abonnement a de zéro à 10 catégories. Une catégorie est un nom d'une ligne, de 64 caractères au plus, dont les blancs de début et de fin sont retirés.
17. Deux noms égaux sans tenir compte de la casse sont la même catégorie. Elle s'affiche sous la graphie que le compte utilisait déjà.
18. Pendant la saisie, le champ propose les catégories qui existent déjà dans le compte.
19. Une catégorie existe tant qu'un abonnement la porte. Les catégories sont rangées par ordre alphabétique.
20. Les catégories d'un abonnement public sont **lisibles par tout le monde**, comme son adresse. Celles d'un abonnement privé restent privées. Dans l'écran « Modifier », le champ des catégories le dit, selon la visibilité choisie, avant l'enregistrement.
21. Une catégorie portée par au moins un abonnement public a un nom public, même si d'autres abonnements privés la portent aussi.
22. Rendre privé un abonnement rend aussi ses catégories privées. L'avertissement actuel s'applique : une fois publiées, d'autres services ont pu les enregistrer.
23. Une catégorie mise par une autre application sur un abonnement s'affiche dans RssBase, avec les mêmes règles.

**Lire par catégorie**

24. Une barre de pastilles, sous le titre d'« Articles » et de la liste d'une catégorie, liste les catégories du compte, chacune avec son nombre d'articles non lus (« 999+ » au-delà de 999). Elle défile sur mobile ; le menu du haut ne change pas.
25. Ouvrir une catégorie montre les articles non lus de ses flux, du plus récent au plus ancien, par pages de 50. On y trouve « Marquer la page comme lue », « Plus récents » et « Articles plus anciens », avec les mêmes règles que dans « Articles ». Sur la page d'un article ouvert depuis une catégorie, « Précédent » et « Suivant » restent dans cette catégorie.
26. Un article dont le flux a deux catégories apparaît dans les deux listes. Le lire le marque lu partout.
27. « Abonnements » montre les catégories de chaque flux et se filtre par catégorie.

**Gérer une catégorie**

28. La liste d'une catégorie mène, par « Modifier », à l'écran de la catégorie, qui propose « Renommer » et « Supprimer ».
29. Renommer change le nom sur tous les abonnements qui la portent. Renommer en un nom qui existe déjà, à la casse près, fusionne les deux catégories. Si la catégorie est portée par un abonnement public, l'écran dit que le nouveau nom sera lisible par tout le monde.
30. Supprimer demande une confirmation, qui donne le nombre de flux concernés. La catégorie est retirée de tous ses flux, et ces flux restent suivis.
31. Si une partie des abonnements n'a pas pu être réécrite, par exemple parce que le fournisseur ne répond pas, un message le dit. L'action peut être relancée, et aucun abonnement n'est perdu. Quand ce sont des abonnements privés que la session ne peut plus modifier, le message propose « Approuver de nouveau ».

**L'import OPML**

32. La revue de l'import ne change pas : on choisit public, privé ou ignorer pour chaque flux.
33. Une fois l'import terminé, si le fichier avait des dossiers, sa page propose de les ajouter comme catégories. Chaque dossier se coche ou non. Il affiche son nombre de flux et dit si la catégorie sera lisible par tout le monde, c'est-à-dire s'il contient au moins un flux importé en public. Rien n'est ajouté sans validation. Un dossier dont le nom dépasse 64 caractères n'est pas proposé. La proposition reste jusqu'au choix ou au prochain import, et « Abonnements » y mène tant qu'elle attend. Redéposer un fichier dont tous les flux sont déjà suivis propose aussi ses dossiers.
34. Une catégorie s'ajoute aux flux importés de son dossier, publics ou privés. Les flux ignorés ne la reçoivent pas. Un flux présent dans deux dossiers du fichier reçoit les deux catégories. Un flux placé dans des dossiers imbriqués reçoit seulement le nom du dossier qui le contient directement, comme aujourd'hui.
35. Les abonnements privés gardés chez RssBase s'exportent en OPML rangés dans des dossiers : un flux apparaît sous chacune de ses catégories.

## Critères d'acceptation

- [x] La page d'un flux et sa ligne dans « Abonnements » ouvrent l'écran « Modifier » du flux.
- [x] Renommer un flux affiche le nouveau titre dans « Articles », « Abonnements », la page du flux et la page d'un article, et le même titre se lit dans l'abonnement enregistré dans le compte.
- [x] Vider le titre redonne le titre que le flux annonçait le jour de l'abonnement.
- [x] Quitter l'écran « Modifier » sans enregistrer ne change rien.
- [x] Changer l'adresse d'un flux garde sa visibilité, ses catégories, sa date d'abonnement et son titre choisi.
- [x] Après un changement d'adresse, les articles déjà parus à la nouvelle adresse ne sont pas non lus, et un article paru ensuite arrive en non lu.
- [x] Après un changement d'adresse, l'Historique, « Favoris », « À lire plus tard » et la page du flux montrent toujours les articles de l'ancienne adresse, et les non-lus de l'ancienne adresse restent dans « Articles ».
- [x] Une nouvelle adresse qui désigne un autre flux déjà suivi affiche « Vous suivez déjà ce flux » et ne change rien.
- [x] Changer l'adresse ou le titre d'un flux ne change rien pour un autre compte qui suit le même flux.
- [x] Sur un abonnement public, l'écran « Modifier » dit que ses catégories seront lisibles par tout le monde. Sur un abonnement privé, il dit qu'elles restent privées.
- [x] Rendre public un abonnement, depuis « Abonnements » ou l'écran « Modifier », affiche une confirmation qui montre l'adresse et les catégories publiées.
- [x] Les catégories d'un abonnement public se lisent dans le compte sans connexion. Celles d'un abonnement privé ne s'y lisent pas.
- [x] « Sport » et « sport » saisis sur deux flux forment une seule catégorie.
- [x] La barre des catégories d'« Articles » les liste par ordre alphabétique, chacune avec son nombre de non-lus.
- [x] La liste d'une catégorie ne montre que les non-lus de ses flux, et « Marquer la page comme lue » n'y marque que ceux affichés.
- [x] Un article d'un flux à deux catégories, lu depuis l'une, n'est plus non lu dans l'autre.
- [x] Renommer une catégorie change son nom sur tous ses flux. La renommer en un nom existant fusionne les deux.
- [x] Supprimer une catégorie la retire de tous ses flux, qui restent suivis.
- [x] Après l'import d'un fichier avec des dossiers, la page de l'import propose chaque dossier, avec son nombre de flux et la mention publique quand elle s'applique. Seuls les dossiers cochés deviennent des catégories.
- [x] Un flux présent dans deux dossiers du fichier importé reçoit les deux catégories.
- [x] L'export OPML des abonnements privés gardés chez RssBase range chaque flux sous ses catégories.
- [x] Les libellés de l'écran « Modifier », des catégories et de la proposition d'import existent en français et en anglais.

## Hors scope

- **Statistiques d'un flux** (articles par jour, part des adresses par rubrique) : story à part, découpée au cadrage. Sa ligne de backlog est à ajouter.
- **Filtre d'un flux par rubrique** (ne garder que `/sport/tennis-de-table/`) : story qui suivra les statistiques.
- **Modifier un flux pour tous ses lecteurs** : le titre et l'adresse qu'un compte choisit ne valent que pour lui.
- **Sous-catégories** : une catégorie est un nom simple. Un dossier imbriqué d'un fichier OPML donne seulement le nom du dossier qui contient directement le flux.
- **Couleur, icône ou ordre manuel des catégories** : elles sont rangées par ordre alphabétique.
- **Catégories privées sur un abonnement public** : elles suivent la visibilité de leur abonnement.
- **Ranger plusieurs abonnements d'un coup par une sélection** : on renomme une catégorie d'un coup, mais on l'ajoute flux par flux ou par l'import.
- **Garder les articles de l'ancienne adresse quand une autre application change l'adresse** : RssBase y voit un désabonnement suivi d'un nouvel abonnement.
- **Fusionner deux flux suivis** : une adresse qui désigne un autre flux déjà suivi est refusée.

## Impacts transverses

- **Traduction / langues** : oui. Les libellés de l'écran « Modifier », des catégories (menu, liste, renommer, supprimer, mentions de visibilité) et de la proposition de l'import sont à traduire en français et en anglais. Le glossaire gagne « Modifier », « Catégorie », « Renommer » et « Supprimer » une catégorie.
- **Droits d'accès** : inchangés. Chaque compte modifie seulement ses propres abonnements.
- **Cloisonnement des données** : le titre, l'adresse et les catégories qu'un compte choisit ne changent rien pour les autres lecteurs du même flux. Les catégories d'un abonnement public sont lisibles par tout le monde dans le compte. Celles d'un abonnement privé ne le sont pas.
- **Apparence / déclinaisons** : le menu gagne la liste des catégories, sur les deux sites, sur écran large comme sur mobile.
- **Exposition à des tiers** : oui. Toute application de l'Atmosphere lit le titre et les catégories d'un abonnement public. Le lexicon publié documente le nouveau champ et le nouveau sens du titre.
- **Emails / notifications** : non.
- **Données existantes** : aucun abonnement n'a de catégorie au lancement. Les titres actuels, copiés du flux le jour de l'abonnement, restent tels quels et se modifient comme un titre choisi. Les dossiers des imports déjà faits sont perdus (voir les questions ouvertes).
- **Comportement par défaut** : un utilisateur qui ne crée pas de catégorie voit RssBase comme aujourd'hui, avec un écran « Modifier » en plus.

## Questions ouvertes

- **Dossiers cochés par défaut** : dans la proposition qui suit l'import, les dossiers sont-ils cochés au départ ? Options : (a) tous cochés, (b) aucun coché, (c) cochés seulement ceux qui ne contiennent que des flux privés. Recommandé : (a), l'utilisateur est sur cette page pour choisir, et chaque dossier dit s'il sera public. → tranché au plan : (a).
- **Flux déjà suivis du fichier** : la proposition ajoute-t-elle aussi les catégories aux flux du fichier que l'utilisateur suivait déjà ? Options : (a) oui, (b) non, seulement les flux importés. Recommandé : (a), c'est le seul moyen de retrouver les dossiers d'un import fait avant cette story, en réimportant le même fichier. → tranché au plan : (a).
- **Durée de la proposition** : combien de temps la proposition reste-t-elle sur la page de l'import ? Options : (a) jusqu'au choix ou jusqu'au prochain import, (b) un jour, comme une revue laissée en plan. Recommandé : (a), l'import peut finir pendant que l'utilisateur est parti. → tranché au plan : (a).
- **« Actualiser » dans une catégorie** : la liste d'une catégorie propose-t-elle « Actualiser » pour ses seuls flux ? Options : (a) oui, (b) non, seulement dans « Articles » et sur la page d'un flux. Recommandé : (a), par cohérence avec « Articles ». → tranché au plan : (a).
- **Flux sans catégorie** : « Abonnements » propose-t-il un filtre « Sans catégorie » ? Options : (a) oui, (b) non. Recommandé : (a), pour retrouver les flux à ranger après un import. → tranché au plan : (a).
- **Place des catégories dans le menu, sur mobile** : à prototyper. Avec plusieurs dizaines de catégories, le menu doit rester lisible. → tranché au plan : une barre de pastilles sur « Articles » (règle 24).

---

## Annexe — Pistes pour le plan

- Lexicon : un champ optionnel pour les catégories (une liste de chaînes) sur `io.rssbase.feed.subscription`, sans changement cassant. Vérifier le nom et la forme du champ des étiquettes de Skyreader (`app.skyreader.feed.subscription`), dont le lexicon reprend déjà les noms de champs. Redéfinir `title` dans `lexicons/README.md` (« le titre que le compte a choisi »), fixer les limites (nombre de catégories, longueur en graphèmes), puis republier avec `castor lexicon:publish`. → écarté au plan : `customTitle` et `tags`, les champs de Skyreader, et `title` garde son sens.
- Changer l'adresse change la clé du record (le hash de l'adresse normalisée). Il faut écrire le nouveau record avant de supprimer l'ancien, comme `App\Subscription\VisibilityChange`. Le lien entre les adresses vit dans une table de RssBase, du côté de l'état de lecture. Les listes qui joignent `account_feed` (Articles, Historique, étagères via `ShelvedArticleRepository`, page du flux) devront le suivre.
- Les articles déjà parus à la nouvelle adresse : `account_feed.skips_backlog` fait déjà cela pour l'import.
- À surveiller : `App\Feed\Refresh\ForgottenFeeds` efface avec ses articles un flux suivi en privé que plus personne ne suit. Une ancienne adresse privée perdrait donc ses articles, contre la règle 12.
- Renommer une catégorie réécrit plusieurs records, dans le dépôt et dans le space. Il faudra un `applyWrites` groupé par lieu et gérer l'échec partiel (règle 31).
- Import : `OpmlFile::folderOf` et `OpmlFeed` ne gardent qu'un dossier par flux, et un flux en double ne garde que son premier dossier. Les lignes de l'import disparaissent une fois leur flux écrit, donc les dossiers doivent survivre jusqu'au choix de la proposition.
- Compteurs des catégories dans le menu : à indexer dans `account_feed` ou à côté, pour éviter de relire le compte à chaque page.
