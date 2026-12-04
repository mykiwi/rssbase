# Importer ses abonnements d'un fichier OPML en choisissant ce qui reste privé

> **But** : figer l'intention métier de l'import OPML : ce que l'utilisateur voit et règle avant que quoi que ce soit parte dans son compte, comment l'import se déroule, et ce que deviennent les flux qui ne répondent pas.
> **Registre** : fonctionnel
> **Story** : `forge/story/009-f-import-opml/`
> **Amont** : aucun

Un utilisateur dépose le fichier OPML de son ancien lecteur. RssBase lui montre les flux nouveaux, rangés par dossier, et il choisit pour chacun public, privé ou ignorer avant que rien ne soit écrit. L'import se déroule ensuite en arrière-plan sur sa propre page, suit même les flux qui ne répondent pas en les signalant, et n'ajoute pas aux non-lus les articles déjà parus.

## Contexte

Depuis le retrait de la reprise Skyreader, un utilisateur qui arrive d'un autre lecteur n'a qu'un moyen de retrouver ses flux : les saisir un par un dans « Abonnements ». Avec cent ou deux cents flux, c'est une soirée de copier-coller, et beaucoup n'iront pas au bout. Tous les lecteurs savent exporter leurs abonnements en OPML : FreshRSS et Miniflux, que la vision vise, le font avec des dossiers.

Un import naïf publierait tout d'un coup. Or un abonnement public se lit par n'importe qui dans le compte de l'utilisateur, et certaines adresses contiennent un secret (une lettre payante, un flux personnel). L'utilisateur doit donc voir la liste et décider de ce qui reste privé avant que rien ne parte dans son compte.

Un fichier exporté d'un vieux lecteur contient aussi des flux morts ou en panne. Les refuser obligerait l'utilisateur à les noter et à les reprendre à la main ; il préfère les garder et les vérifier plus tard.

## Alignement vision

- **Problème adressé** : directement. Reprendre ses abonnements d'un coup, dans son propre compte, est la condition pour quitter FreshRSS ou Miniflux.
- **Audience servie** : l'utilisateur principal qui quitte un autre lecteur, à sa première session (P3).
- **Principes respectés** :
  - Le principe 3 est servi : public ou privé se choisit flux par flux, avant l'écriture, public par défaut.
  - Le principe 1 est tenu : les abonnements importés vivent dans le compte ; sans spaces chez le fournisseur, les privés suivent le repli déjà en place, temporaire et exportable.
  - Le principe 4 n'est pas touché : l'import n'introduit aucun tri des articles.
- **Hypothèse testée** : aucune hypothèse critique. La feature rend mesurable la métrique d'activation (« import complet de l'OPML existant »).
- **Impact North Star** : direct. Chaque flux importé devient un abonnement dans le compte de l'utilisateur, au lieu de rester dans son ancien lecteur.

## Utilisateurs concernés

- **Utilisateur connecté qui arrive d'un autre lecteur** : dépose son export, trie et règle ses flux, les retrouve tous dans RssBase.
- **Utilisateur connecté déjà installé** : peut importer un second fichier ; ses flux déjà suivis ne bougent pas.
- **Utilisateur dont le fournisseur n'a pas les spaces** : ses flux importés en privé sont gardés par RssBase, comme ceux qu'il ajoute à la main.
- **Utilisateur dont le compte n'autorise pas l'écriture** : ne voit pas l'import, comme il ne voit pas le formulaire d'abonnement.
- **Autres lecteurs** : aucun changement perçu ; un import, même long, ne retarde pas les lectures qu'ils attendent.
- **Visiteur non connecté** : aucun changement.

## User Stories

- En tant qu'**utilisateur qui quitte un autre lecteur**, je veux importer le fichier OPML qu'il exporte afin de retrouver tous mes flux sans les ressaisir.
- En tant qu'**utilisateur connecté**, je veux voir la liste des flux du fichier avant que rien ne soit écrit dans mon compte afin de décider ce qui est public.
- En tant qu'**utilisateur connecté**, je veux mettre en privé certains flux, ou un dossier entier, avant l'import afin qu'ils ne soient jamais publiés.
- En tant qu'**utilisateur connecté**, je veux écarter des flux de l'import afin de faire le tri en quittant mon ancien lecteur.
- En tant qu'**utilisateur connecté**, je veux suivre l'avancement d'un long import et en lire le bilan afin de savoir ce qui a été repris.
- En tant qu'**utilisateur connecté**, je veux que les flux qui ne répondent pas soient suivis quand même et signalés afin de les vérifier plus tard au lieu de les perdre.
- En tant qu'**utilisateur qui quitte un autre lecteur**, je ne veux PAS retrouver en non-lus des milliers d'articles que j'ai déjà lus ailleurs.
- En tant qu'**utilisateur connecté**, je ne veux PAS qu'un import modifie un flux que je suis déjà.

## Règles métier

**Déposer un fichier**

1. « Abonnements » propose « Importer un fichier OPML » sous le formulaire d'abonnement, et nulle part ailleurs. Un compte sans droit d'écriture ne le voit pas.
2. Un fichier qui n'est pas un OPML lisible, qui ne contient aucun flux, ou dont tous les flux sont déjà suivis, est refusé avec un message qui dit lequel de ces cas. Rien n'est écrit.
3. Le fichier fait 2 Mio au plus, et compte 10 000 nouveaux flux au plus : une revue plus longue ne reviendrait pas entière. Un fichier au-delà est refusé avec un message qui dit lequel des deux cas.

**Revoir avant d'importer**

4. Avant toute écriture, RssBase affiche la revue : les flux nouveaux du fichier, groupés sous le nom de leur dossier, les flux hors dossier groupés à part. Chaque ligne montre le titre du flux (celui du fichier, à défaut son adresse) et son adresse.
5. Chaque ligne se règle en « Public », « Privé » ou « Ignorer ». « Public » est présélectionné.
6. « Tout en privé » passe toutes les lignes en privé. Chaque dossier propose « Tout en privé » et « Tout ignorer » pour ses lignes. Ces réglages groupés ne font que remplir les lignes, qui restent modifiables une par une.
7. Les flux déjà suivis, sous l'une de leurs adresses et dans l'une ou l'autre visibilité, n'apparaissent pas dans la revue, y compris ceux de la bibliothèque quand la session ne peut pas la lire.
8. Un flux présent plusieurs fois dans le fichier n'apparaît qu'une fois, dans son premier dossier.
9. Quitter la revue sans valider n'écrit rien. Les dossiers ne servent qu'à la revue : RssBase ne les garde pas. Une validation venue d'une revue remplacée depuis (un autre onglet, un nouveau dépôt), ou à laquelle des choix manquent, ne démarre rien : la revue revient avec un message.

**Accord et visibilité**

10. Si la revue contient au moins un flux privé, que le fournisseur a les spaces et que la session n'a pas encore l'accès à la bibliothèque, valider demande d'abord cet accord. Rien n'est écrit avant. Au retour, la revue revient avec tous ses choix, à valider de nouveau.
11. Si l'utilisateur refuse l'accord, rien n'est écrit, un message l'explique, et la revue revient avec ses choix : il peut passer ces lignes en public ou les ignorer.
12. Si le fournisseur n'a pas les spaces, les flux privés sont gardés par RssBase, le bilan les compte à part et dit pourquoi, et ils rejoignent l'export OPML de ces abonnements et leur déplacement futur vers le compte.

**Déroulement de l'import**

13. Une fois la revue validée, l'import se déroule en arrière-plan, sur sa propre page, qui montre l'avancement (« 42 / 150 ») sans recharger. L'utilisateur peut quitter cette page et y revenir. Page fermée, les flux continuent d'être ouverts, mais ne sont écrits dans le compte qu'à son retour sur la page de l'import.
14. Un import ne peut pas être arrêté en cours.
15. Un compte n'a qu'un import à la fois. Déposer un fichier pendant un import mène à la page de l'import en cours.
16. Pendant un import, le lien « Importer un fichier OPML » de « Abonnements » devient « Import en cours » et mène à sa page.
17. Chaque flux est ouvert avant d'être suivi, comme par le formulaire d'abonnement. Les flux ouverts sont écrits par lots, dès que 50 attendent et sinon toutes les 30 secondes : ils apparaissent dans « Abonnements » sans attendre la fin de l'import.
18. Un import, même de plusieurs centaines de flux, ne retarde pas les lectures qu'attendent les autres lecteurs.
19. Un flux qui se révèle à l'ouverture déjà suivi (son adresse mène à un flux déjà suivi) n'est pas touché et compte au bilan comme déjà suivi. Un flux n'est jamais suivi deux fois.

**Flux qui ne répondent pas**

20. Un flux injoignable, illisible ou introuvable à l'ouverture est suivi quand même, avec l'adresse et le titre du fichier et la visibilité choisie dans la revue.
21. Il est marqué « Ne répond pas » dans « Abonnements », avec sa raison, comme tout flux en échec. RssBase continue de le lire comme les autres ; la marque disparaît dès qu'il répond.

**Bilan**

22. À la fin, la page de l'import affiche le bilan : le nombre de flux suivis en public et en privé, ceux gardés par RssBase, ceux déjà suivis, et la liste des flux qui ne répondent pas, avec leur raison.
23. Le bilan reste sur la page de l'import jusqu'au suivant.

**État de lecture**

24. Les articles déjà parus d'un flux importé ne sont ni non lus ni dans l'Historique : ils comptent comme antérieurs à l'abonnement. Seuls les articles publiés ensuite arrivent non lus. Un flux qui ne répondait pas pendant l'import fait de même à sa première lecture réussie.
25. L'import ne touche ni la visibilité ni l'état de lecture d'un flux déjà suivi.

**Confidentialité**

26. RssBase ne garde pas le fichier après l'import. Pendant la revue et l'attente d'un accord, les choix de l'utilisateur ne passent jamais dans une adresse de page.
27. L'adresse d'un flux importé en privé n'apparaît ni dans les journaux de RssBase, ni dans le suivi des erreurs, ni dans l'administration.

## Critères d'acceptation

- [ ] Importer un vrai export de FreshRSS, avec des dossiers, suit chaque flux non ignoré avec la visibilité choisie.
- [x] Importer un vrai export de Miniflux suit chaque flux non ignoré avec la visibilité choisie.
- [x] Tant que la revue n'est pas validée, rien n'est écrit : ni dans la partie publique du compte, ni dans son space, ni chez RssBase.
- [x] Dans la revue, toutes les lignes sont en « Public » ; « Tout en privé » les passe toutes en privé, et chaque ligne reste modifiable ensuite.
- [x] « Tout en privé » et « Tout ignorer » d'un dossier ne changent que les lignes de ce dossier.
- [x] Un flux réglé sur « Ignorer » n'est pas suivi.
- [x] Un flux déjà suivi n'apparaît pas dans la revue, et sa visibilité et ses non-lus sont inchangés après l'import.
- [x] Un flux présent dans deux dossiers du fichier n'apparaît qu'une fois dans la revue et n'est suivi qu'une fois.
- [x] Un flux importé en privé est dans le space de l'utilisateur et absent de la partie publique de son compte.
- [x] Avec un fournisseur sans spaces, un flux importé en privé est gardé par RssBase, le message du repli s'affiche, et le flux figure dans l'export OPML de ces abonnements.
- [x] Avec une session sans accès à la bibliothèque, valider une revue qui contient du privé demande l'accord avant toute écriture, et la revue revient avec ses choix.
- [x] Refuser l'accord n'écrit rien et ramène la revue avec ses choix.
- [x] Un flux qui ne répond pas pendant l'import est suivi avec la visibilité choisie, marqué « Ne répond pas » dans « Abonnements », et listé au bilan avec sa raison.
- [x] La page de l'import montre l'avancement sans recharger, et le retrouve quand l'utilisateur la quitte puis y revient.
- [x] Pendant un import, « Abonnements » affiche « Import en cours », et déposer un autre fichier mène à la page de l'import en cours.
- [x] Le bilan donne les nombres de flux suivis en public, en privé, gardés par RssBase et déjà suivis, et reste affiché jusqu'à l'import suivant.
- [x] Après l'import, le compteur de non-lus n'a pas bougé et l'Historique ne contient aucun article des flux importés ; un article publié ensuite arrive non lu.
- [ ] Pendant l'import de plusieurs centaines de flux, un autre compte qui s'abonne par le formulaire voit ses articles dans le même délai que sans import.
- [x] Un fichier qui n'est pas un OPML, un fichier sans flux, un fichier dont tous les flux sont déjà suivis, et un fichier trop gros sont refusés avec leur message, sans rien écrire.
- [x] Un compte sans droit d'écriture ne voit pas « Importer un fichier OPML ».
- [x] L'adresse d'un flux importé en privé n'apparaît ni dans les journaux, ni dans le suivi des erreurs, ni dans l'administration, même quand son ouverture échoue.
- [x] Tous les écrans et messages de cette feature existent en français et en anglais.

## Hors scope

- **Historique des échecs par flux** : chaque lecture ratée d'un flux, sa date et sa raison, pour tous les flux et pas seulement les importés. Story à part, ligne de backlog à ajouter par `/forge:product-backlog`. L'import s'appuie sur la marque « Ne répond pas » déjà en place.
- **Garder les dossiers** : RssBase n'a pas de dossiers ; ceux du fichier ne servent qu'à la revue.
- **Arrêter un import en cours** : voir règle 14 ; l'utilisateur se désabonne ensuite de ce qu'il ne voulait pas.
- **Changer par l'import la visibilité de flux déjà suivis** : la bascule existe flux par flux dans « Abonnements ».
- **Reprendre l'état de lecture ou les favoris de l'ancien lecteur** : un fichier OPML ne les contient pas.
- **Importer depuis l'adresse d'un fichier ou l'API d'un autre lecteur** : seul le dépôt d'un fichier est livré.
- **Export OPML des abonnements du compte** : ils sont déjà chez l'utilisateur, comme décidé dans `007-f-bascule-public-prive`.
- **Reprise Skyreader** : retirée par `007-f-bascule-public-prive`, pas réintroduite.

## Impacts transverses

- **Traduction / langues** : oui. Lien d'import, revue, réglages groupés, page de l'import, avancement, bilan, messages de refus du fichier, de l'accord et du repli.
- **Droits d'accès** : inchangés. L'import demande le même droit d'écriture que le formulaire d'abonnement, et l'accès à la bibliothèque comme tout abonnement privé.
- **Cloisonnement des données** : la revue, la page de l'import et son bilan ne sont visibles que du compte qui a déposé le fichier.
- **Apparence / déclinaisons** : non. Mêmes écrans sur les deux sites.
- **Exposition à des tiers** : les sites des flux importés reçoivent la visite de RssBase à l'ouverture. Les flux publics sont publiés dans le compte comme un abonnement ajouté à la main.
- **Emails / notifications** : non.
- **Données existantes** : aucune reprise. Les flux déjà suivis ne sont pas touchés.
- **Comportement par défaut** : qui n'importe rien voit un lien de plus dans « Abonnements ».

## Questions ouvertes

- **Import sans page ouverte** : l'écriture dans le compte demande les accès de la session de l'utilisateur, que les traitements en arrière-plan de RssBase n'ont pas aujourd'hui. Les règles 13 et 22 supposent que l'import avance sans que l'utilisateur reste sur la page. Options : (a) l'ouverture des flux avance en arrière-plan, et leur écriture se fait dès qu'une page de RssBase est ouverte par l'utilisateur ; le bilan dit ce qui attend son retour ; (b) RssBase garde de quoi écrire dans le compte pendant la durée de l'import ; (c) tout est écrit à la validation avec les adresses du fichier, et l'ouverture suit en arrière-plan. Recommandé : (a), les accès restent dans la session et chaque flux est ouvert avant d'être écrit (règle 17) ; (c) contredirait la règle 17 et (b) demande de garder des accès hors de la session. À trancher au plan. → tranché : (a), au plan ; seule la page de l'import écrit (règle 13).
- **Adresse d'un site au lieu d'un flux** : le fichier donne parfois la page d'un site, qui annonce un ou plusieurs flux. Options : (a) suivre le flux si la page en annonce un seul, et sinon la traiter comme illisible (règle 20) ; (b) toujours la traiter comme illisible ; (c) proposer le choix au bilan. Recommandé : (a), le cas courant se règle seul et le reste est signalé. → tranché : (a), comportement de l'ouverture du formulaire.
- **Formulaire pendant un import** : l'utilisateur peut-il ajouter un flux à la main pendant que son import tourne ? Options : (a) oui, sans attendre l'import ; (b) non, le formulaire attend la fin. Recommandé : (a), un long import ne doit pas bloquer l'usage courant. → tranché : (a), l'import passe par le worker et ne consomme pas la limite du formulaire.
- **Ordre des flux importés dans « Abonnements »** : Options : (a) l'ordre du fichier, (b) l'ordre d'arrivée pendant l'import. Recommandé : (a), l'utilisateur retrouve la liste de son ancien lecteur. → tranché : (a).
- **Taille maximale du fichier** : à fixer au plan sur de vrais exports. Recommandé : une borne large, de l'ordre de quelques Mio, qui ne gêne aucun export réel. → tranché : 2 Mio (`upload_max_filesize`), et 10 000 nouveaux flux à la revue.

---

## Annexe — Pistes pour le plan

- **Lecture du fichier** : le PHP du projet a `dom` et `simplexml`, pas `xmlreader` (`infra/packages/php.nix`). Refuser les entités externes et l'expansion d'entités (fichier fourni par l'utilisateur). L'écriture existe déjà, `App\Subscription\SubscriptionsOpml`.
- **Jetons** : ils vivent dans la session PHP, et le worker de Messenger ne les a pas (`007-f-bascule-public-prive`, annexe). Un jeton de rafraîchissement est à usage unique : le partager entre la session et le worker ferait échouer l'un des deux (`005-f-lecture-chronologique`, report). C'est le fond de la première question ouverte.
- **Écritures par lots** : `SubscriptionStore::add()` prend une liste, et `com.atproto.repo.applyWrites` comme `com.atproto.space.applyWrites` acceptent plusieurs opérations ; la limite par appel du PDS est à confirmer. `Subscriptions::subscribe()` relit tous les emplacements du compte à chaque appel : à ne pas répéter par flux.
- **Débit** : la limite `feed_lookups` (30 adresses par minute et par compte) vise le formulaire. L'ouverture des flux importés passe par le worker, sur une file moins prioritaire que `feeds_now` pour tenir la règle 18, et sans consommer la limite du formulaire si la question « Formulaire pendant un import » est tranchée en (a).
- **Non-lus** : un flux qui entre dans l'index reçoit ses `entry_count` articles récents en non-lus (`UnreadArticleRepository::addRecentOf()`). L'import doit l'éviter (règle 24) sans changer le comportement du formulaire.
- **Accord et revue** : `App\Subscription\SubscriptionDraft` garde en session une saisie à travers l'accord OAuth ; la revue a besoin du même mécanisme pour une liste de choix.
- **Avancement** : Mercure et `App\Mercure\AccountListening` annoncent déjà la fin d'une lecture au compte ; la page de l'import peut s'en servir.
- **Flux sans réponse** : un abonnement à un flux jamais lu prend l'adresse et le titre du fichier. La relecture horaire suit les redirections permanentes et met à jour l'adresse du flux (`Feed::succeeded()`), mais pas l'enregistrement de l'abonnement, dont la clé dérive de l'adresse d'origine : vérifier qu'un flux qui revient sous une autre adresse reste suivi une seule fois.
- **Journaux** : `App\Log\RedactSiteAddress` couvre le client HTTP ; vérifier que la lecture du fichier et le bilan n'écrivent pas d'adresse de flux privé ailleurs.
- **Requêtes** : `EXPLAIN` exigé par `AGENTS.md` pour toute requête ajoutée (index des flux, non-lus).
