# Lire les articles de ses flux par ordre chronologique dans RssBase

> **But** : figer l'intention métier de la lecture : comment RssBase récupère les articles des flux suivis, comment l'utilisateur les parcourt, et comment il les lit.
> **Registre** : fonctionnel
> **Story** : `forge/story/005-f-lecture-chronologique/`
> **Amont** : aucun

Un utilisateur connecté ouvre « Articles » et y trouve les articles de tous ses flux, du plus récent au plus ancien, présentés comme dans Miniflux, puis les lit dans RssBase. RssBase relit les flux suivis toutes les heures et à la demande, et la gestion des abonnements passe sur une page « Abonnements ».

## Contexte

La connexion et les abonnements sont livrés : un utilisateur entre dans RssBase avec son compte AT Protocol, s'abonne à des flux, retrouve ceux de Skyreader, et ses abonnements vivent dans son compte. Mais « Mes flux », la page où mène la connexion, ne montre que la liste des abonnements. RssBase ne lit encore aucun flux : pour lire, l'utilisateur garde son ancien lecteur ouvert, ce que la vision désigne justement comme son signal d'arrêt.

La référence est Miniflux, que l'utilisateur principal utilise aujourd'hui : une liste d'articles tous flux confondus, chacun avec son titre, son flux, depuis quand il est paru et son temps de lecture ; une page d'article qui montre son contenu, avec un bouton qui va chercher l'article complet quand le flux n'en publie qu'un résumé ; une page des flux à part, qui signale ceux qui ne répondent plus. C'est la dernière feature du lancement : sans elle, RssBase garde des abonnements qu'on ne lit nulle part.

## Alignement vision

- **Problème adressé** : indirectement. La lecture ne rend aucune donnée portable, mais sans elle RssBase n'a pas d'usage quotidien, et les données portables (les abonnements aujourd'hui, l'état de lecture et les favoris en V2) n'ont pas de raison d'y vivre. Elle est le prérequis de `curseur-lecture` et de `favoris`.
- **Audience servie** : l'utilisateur principal, dans sa lecture quotidienne (P4), et le nouvel arrivant dont les abonnements viennent d'être repris de Skyreader (P3).
- **Principes respectés** :
  - Le principe 1 est tenu : les articles, leurs images, les icônes et les articles complets sont des contenus publics des sites, partagés entre les lecteurs d'un même flux, pas des données de l'utilisateur. RssBase n'écrit rien dans le compte et ne garde aucune donnée propre à un utilisateur. Le seul réglage par utilisateur envisagé, « toujours récupérer l'article complet », sort de cette story parce qu'il serait la première donnée d'utilisateur gardée chez RssBase (voir Hors scope). RssBase sait quels flux relire d'après les abonnements qu'il lit dans les comptes : cette connaissance se reconstruit depuis le compte à chaque visite.
  - Le principe 4 est tenu : les articles suivent leur date de parution, avec une règle explicable pour une date absente ou future, et un article modifié ne remonte pas.
  - Le principe 3 n'est pas touché : les abonnements restent publics. Un utilisateur ne voit que les articles des flux qu'il suit, ce qui prépare les abonnements privés de `bascule-public-prive`.
- **Hypothèse testée** : aucune directement. La date qui classe un article ici sera celle que comparera le curseur de lecture par flux (H4).
- **Impact North Star** : neutre, rien n'est écrit dans le compte. Indirect : c'est la condition de la métrique d'activation (première session de lecture dans RssBase) et de la métrique de rétention (jours consécutifs de lecture).

## Utilisateurs concernés

- **Utilisateur connecté** (avec ou sans droit d'écriture) : lit les articles de ses flux dans « Articles » et dans la page de chaque flux, les ouvre dans RssBase, actualise, récupère un article complet. Lire n'écrit rien dans son compte : un compte sans droit d'écriture lit comme les autres.
- **Utilisateur qui vient de s'abonner ou d'arriver de Skyreader** : voit les articles de ses flux sans attendre la relecture suivante.
- **Utilisateur qui gère ses abonnements** : retrouve le formulaire, la liste, le désabonnement et « Annuler » sur la page « Abonnements », qui signale aussi les flux en panne.
- **Sites des flux suivis** : reçoivent une visite de RssBase environ toutes les heures par flux, une seule quel que soit le nombre de lecteurs, plus les images, les icônes et les articles complets demandés. Ils ne voient jamais les lecteurs.
- **Visiteur non connecté** et **exploitant** : aucun changement.

## User Stories

- En tant qu'**utilisateur connecté**, je veux voir les derniers articles de tous mes flux sur une seule page, du plus récent au plus ancien, afin de lire au quotidien dans RssBase plutôt que dans mon ancien lecteur.
- En tant qu'**utilisateur connecté**, je veux voir pour chaque article son titre, son flux, depuis quand il est paru et son temps de lecture afin de choisir quoi lire sans l'ouvrir.
- En tant qu'**utilisateur connecté**, je veux voir les articles d'un seul flux afin de rattraper un site en particulier.
- En tant qu'**utilisateur connecté**, je veux lire un article dans RssBase et passer au suivant afin d'enchaîner ma lecture sans revenir à la liste.
- En tant qu'**utilisateur connecté**, je veux récupérer l'article complet quand le flux n'en publie qu'un résumé afin de le lire sans quitter RssBase.
- En tant qu'**utilisateur connecté**, je veux ouvrir l'original afin de voir l'article dans la mise en page de son site.
- En tant qu'**utilisateur connecté**, je veux actualiser afin de voir tout de suite un article que je sais paru.
- En tant qu'**utilisateur connecté**, je veux retrouver un article qui a disparu du flux afin de lire celui de la semaine dernière d'un site très actif.
- En tant qu'**utilisateur qui vient de s'abonner ou d'arriver de Skyreader**, je veux voir les articles de mes flux aussitôt afin de commencer à lire dès ma première visite.
- En tant qu'**utilisateur connecté**, je veux savoir qu'un flux ne répond plus afin de ne pas croire que son site s'est tu.
- En tant qu'**utilisateur connecté**, je ne veux PAS qu'un article modifié par son site remonte en tête de la liste.
- En tant qu'**utilisateur connecté**, je ne veux PAS que l'arrivée de nouveaux articles décale la page que je parcours.
- En tant qu'**utilisateur connecté**, je ne veux PAS que les sites sachent qui lit leurs articles dans RssBase.
- En tant qu'**utilisateur connecté**, je ne veux PAS voir les articles d'un flux que je ne suis pas.

## Règles métier

**Pages**

1. « Mes flux », la page où mène la connexion, devient « Articles ».
2. Le formulaire d'abonnement, la liste des abonnements, le désabonnement avec « Annuler », le choix entre plusieurs flux et le message du compte sans droit d'écriture passent sur une nouvelle page « Abonnements ». Leurs règles (story 003) ne changent pas.
3. « Articles » porte en tête un accès à « Abonnements » et le bouton « Actualiser ». « Abonnements » porte un retour vers « Articles ».
4. Après un abonnement, l'utilisateur reste sur « Abonnements », avec le flux en tête de la liste.
5. Sur « Abonnements », le titre de chaque flux ouvre la page de ce flux.

**Listes d'articles**

6. « Articles » montre les articles de tous les flux suivis, mêlés, du plus récent au plus ancien. La page d'un flux montre ceux de ce flux seul, dans le même ordre et la même présentation, sous le titre du flux et un lien vers son site.
7. Chaque ligne affiche : le titre de l'article, qui ouvre l'article dans RssBase ; l'icône et le nom du flux, qui ouvrent la page du flux ; la date de l'article sous forme relative (« il y a 2 h »), avec la date exacte au survol ; le temps de lecture estimé ; un lien vers l'original, qui s'ouvre dans un nouvel onglet. Sans les actions lu et favori, qui arrivent en V2.
8. Un flux sans icône est affiché avec une icône neutre. Un article sans texte n'affiche pas de temps de lecture. Un article que son flux publie sans titre est affiché sous les premiers mots de son texte, à défaut sous son adresse.
9. Les listes vont par pages de 50 articles, avec « Articles plus anciens » et « Plus récents ». Une page ouverte n'est pas décalée par l'arrivée de nouveaux articles, et le retour du navigateur ramène à la même page.
10. Un article reste dans la liste même après avoir disparu du flux. La liste d'un flux remonte jusqu'au premier passage de RssBase sur ce flux, y compris quand ce passage a eu lieu pour un autre compte : un utilisateur qui s'abonne à un flux déjà suivi dans RssBase voit aussi ses articles plus anciens.
11. Un article n'apparaît qu'une fois par flux, même si le flux le republie. Quand son site le modifie, son contenu est mis à jour sans changer sa place.

**Date et ordre**

12. Un article est daté de sa parution, telle que le flux l'annonce. Si le flux n'annonce pas de date, ou une date dans le futur, l'article est daté du moment où RssBase l'a vu pour la première fois.
13. Une mise à jour de l'article ne change pas sa date.

**Récupération des articles**

14. Chaque flux suivi est relu environ toutes les heures, en arrière-plan, une seule fois pour tous ses lecteurs.
15. Un flux qui vient d'être ajouté, importé de Skyreader ou trouvé dans le compte à l'ouverture de RssBase (ajouté par un autre lecteur) est lu tout de suite. Ses articles apparaissent sans attendre la relecture suivante, et la liste se remplit d'elle-même, sans rechargement.
16. Un flux n'est relu que tant qu'au moins un compte qui le suit a ouvert RssBase dans les 30 derniers jours. Quand l'un d'eux revient, le flux est lu tout de suite et sa relecture reprend. Les articles que le flux a publiés puis retirés pendant l'absence manquent : c'est assumé.
17. « Actualiser » relit tout de suite les flux de l'utilisateur qui n'ont pas été lus depuis plus de 5 minutes. Le bouton indique que l'actualisation est en cours. Les nouveaux articles apparaissent d'eux-mêmes à la fin, en tête de la première page, sans recharger.
18. Après une redirection permanente, RssBase lit le flux à sa nouvelle adresse, sans modifier l'abonnement dans le compte.
19. Les limites de l'abonnement valent pour la relecture : une adresse du réseau privé n'est pas lue, un flux trop volumineux non plus.

**Flux en panne**

20. Un flux qui ne répond plus, devient illisible ou introuvable porte sur « Abonnements » la marque « Ne répond plus depuis le », suivie de la date de sa dernière lecture réussie, et la raison en clair : injoignable, illisible ou introuvable. La marque disparaît à la première lecture réussie.
21. Les articles déjà récupérés d'un flux en panne restent dans les listes. RssBase continue d'essayer de le lire, à intervalles plus espacés.

**Page d'un article**

22. La page montre le titre, le flux, la date, l'auteur quand le flux l'annonce, le temps de lecture, le contenu tel que le flux le publie (texte complet ou résumé, selon le site), et « Lire l'original », qui ouvre l'article sur son site dans un nouvel onglet.
23. Les scripts, les formulaires et les éléments interactifs du contenu sont retirés. Ses liens s'ouvrent dans un nouvel onglet. Les vidéos de YouTube et de Vimeo restent lisibles dans l'article ; toute autre vidéo intégrée est remplacée par un lien « Voir la vidéo », qui s'ouvre dans un nouvel onglet.
24. « Précédent » et « Suivant » mènent aux articles voisins dans l'ordre de la liste d'où l'utilisateur vient : tous les flux depuis « Articles », ce seul flux depuis la page d'un flux.

**Article complet**

25. La page d'un article propose « Récupérer l'article complet ». RssBase va chercher l'article sur son site, en arrière-plan, et en extrait le texte. Pendant ce temps, la page dit que la récupération est en cours ; le texte remplace ensuite le contenu du flux, de lui-même, sans rechargement.
26. Le texte récupéré est gardé et partagé : tout lecteur du flux le voit ensuite, sans nouvelle récupération, et le bouton ne sert qu'une fois par article. L'état de la récupération (en cours, échouée) est lui aussi commun aux lecteurs du flux.
27. RssBase récupère ce qu'un visiteur anonyme voit : un article réservé aux abonnés du site ne donne que ce que le site montre sans abonnement.
28. Quand la récupération échoue (site injoignable, texte introuvable, aucune réponse après 2 minutes), un message le dit, le contenu du flux reste, et le bouton redevient disponible.
29. Un compte récupère au plus 30 articles complets par minute. Au-delà, un message lui demande d'attendre.

**Images et vie privée**

30. Les images des articles et les icônes des flux sont servies par RssBase, qui va les chercher quand un lecteur les affiche. En lisant dans RssBase, le navigateur du lecteur ne contacte jamais le site d'origine : seul « Lire l'original » l'y mène. Le site voit passer RssBase, jamais le lecteur. Seule exception : un article qui intègre une vidéo de YouTube ou de Vimeo fait contacter cette plateforme par le navigateur (règle 23).

**Cloisonnement et accès**

31. Un utilisateur ne voit que les articles des flux qu'il suit. La page d'un flux qu'il ne suit pas, ou d'un article d'un tel flux, est introuvable, même avec son adresse, et l'est aussi après un désabonnement.
32. « Articles », la page d'un flux et la page d'un article sont réservées aux utilisateurs connectés, avec ou sans droit d'écriture.

**États vides**

33. Sans aucun abonnement, « Articles » invite à s'abonner et mène à « Abonnements ».
34. Avec des abonnements mais aucun article encore récupéré, « Articles » dit que les articles arrivent, et la liste se remplit d'elle-même.
35. Quand le compte de l'utilisateur ne répond pas, « Articles » et les pages d'un flux et d'un article montrent les articles des flux connus à sa dernière visite, avec un message discret qui le dit. « Abonnements » garde son message actuel.

## Critères d'acceptation

- [x] Après la connexion, « Articles » montre les articles de tous les flux suivis, du plus récent au plus ancien.
- [x] Chaque ligne affiche le titre, l'icône et le nom du flux, la date relative avec la date exacte au survol, le temps de lecture, et un lien vers l'original qui s'ouvre dans un nouvel onglet.
- [x] Un flux sans icône s'affiche avec l'icône neutre.
- [x] Un article que son flux publie sans titre s'affiche sous les premiers mots de son texte.
- [x] Quand le compte ne répond pas, « Articles » montre les articles des flux connus à la dernière visite, avec un message qui le dit.
- [x] Le nom d'un flux dans la liste ouvre la page de ce flux, qui ne montre que ses articles, dans le même ordre.
- [x] Le titre d'un flux sur « Abonnements » ouvre la page de ce flux.
- [x] Sur « Abonnements », s'abonner, choisir entre plusieurs flux, se désabonner, « Annuler » et le message du compte sans droit d'écriture se comportent comme sur l'ancienne page « Mes flux ».
- [x] Après un abonnement, les articles du nouveau flux apparaissent dans « Articles » sans attendre la relecture horaire.
- [x] Après l'import des abonnements Skyreader, les articles des flux importés apparaissent dans « Articles » sans recharger la page.
- [x] Un article publié par un site après la dernière lecture de son flux apparaît dans la liste à la relecture suivante, sans action de l'utilisateur.
- [x] « Actualiser » fait apparaître en tête de la liste, sans recharger, un article paru depuis la dernière lecture de son flux.
- [x] « Actualiser » ne relit pas un flux lu il y a moins de 5 minutes.
- [ ] Un article qui a disparu du flux reste dans la liste.
- [ ] Un utilisateur qui s'abonne à un flux déjà suivi par un autre compte voit aussi les articles récupérés avant son abonnement.
- [x] Un article republié par son flux n'apparaît qu'une fois ; un article modifié garde sa place et montre son contenu modifié.
- [x] Un article sans date de parution, ou daté du futur, est placé à la date où RssBase l'a vu pour la première fois.
- [x] Les listes vont par pages de 50 avec « Articles plus anciens » et « Plus récents », et l'arrivée d'un article ne décale pas une page ouverte.
- [x] La page d'un article montre le titre, le flux, la date, l'auteur quand le flux l'annonce, le temps de lecture, le contenu et « Lire l'original ».
- [x] Un script ou un formulaire présent dans le contenu d'un article ne s'exécute pas et ne s'affiche pas, et les liens du contenu s'ouvrent dans un nouvel onglet.
- [x] Une vidéo de YouTube ou de Vimeo intégrée à un article se lit dans l'article ; une vidéo d'une autre plateforme est remplacée par un lien « Voir la vidéo ».
- [x] « Précédent » et « Suivant » suivent l'ordre de la liste d'origine : tous les flux depuis « Articles », un seul flux depuis la page d'un flux.
- [x] « Récupérer l'article complet » affiche que la récupération est en cours, puis remplace sans rechargement le résumé publié par le flux par le texte de l'article sur son site.
- [ ] Un second lecteur du même flux voit l'article complet sans nouvelle récupération.
- [x] Un échec de la récupération affiche un message, laisse le contenu du flux et rend le bouton de nouveau disponible.
- [x] Au-delà de 30 récupérations d'articles complets en une minute, un message demande d'attendre.
- [ ] En parcourant les listes et en lisant un article sans vidéo de YouTube ou de Vimeo, le navigateur ne contacte aucun autre site que RssBase.
- [x] Un flux injoignable porte sur « Abonnements » la marque « Ne répond plus depuis le » avec sa date et sa raison ; ses articles déjà récupérés restent dans la liste ; la marque disparaît à la lecture réussie suivante.
- [x] Un flux dont aucun lecteur n'a ouvert RssBase depuis plus de 30 jours n'est plus relu, et il est relu dès que l'un d'eux revient.
- [x] Après une redirection permanente, les nouveaux articles du flux arrivent, et l'abonnement dans le compte garde son adresse.
- [x] La page d'un flux que l'utilisateur ne suit pas, ou d'un article d'un tel flux, est introuvable.
- [x] Sans abonnement, « Articles » invite à s'abonner et mène à « Abonnements » ; avec des abonnements sans article encore, elle dit que les articles arrivent.
- [x] Un compte sans droit d'écriture lit les articles comme les autres.
- [x] « Articles », la page d'un flux et la page d'un article sont lisibles et utilisables sur un téléphone comme sur un grand écran.
- [x] Tous les écrans et messages de cette feature existent en français et en anglais, dates relatives et temps de lecture compris.

## Hors scope

- **État lu ou non lu, compteurs de non-lus, « marquer comme lu »** : appartiennent à `curseur-lecture` (V2). « Articles » montre tous les articles.
- **Favoris** : appartiennent à `favoris` (V2).
- **Réglage par flux « toujours récupérer l'article complet »** : choisi au cadrage, mais privé, donc gardé chez RssBase en attendant les spaces. Ce serait la première donnée d'utilisateur stockée hors du compte, avec l'export et la migration que le principe 1 exige : il devient une story à part, dont la ligne de backlog reste à ajouter.
- **Récupération automatique de l'article complet** : seul le bouton existe dans cette story.
- **Articles réservés aux abonnés d'un site** : RssBase ne se connecte jamais à un site au nom de l'utilisateur.
- **Dédoublonnage entre flux** : un article publié par deux flux suivis apparaît sous chacun d'eux.
- **Ordre du plus ancien au plus récent, autre tri** : l'ordre est chronologique, le plus récent en tête.
- **Recherche, filtres, dossiers et étiquettes** : non livrés.
- **Fréquence de relecture réglable, relecture plus fréquente que l'heure** : non livrées ; « Actualiser » couvre le besoin ponctuel.
- **Raccourcis clavier, partage, envoi vers des services tiers, lien vers les commentaires** : présents dans Miniflux, non livrés.
- **Lecture des pièces jointes** (épisodes de podcast, vidéos jointes) : non lues dans RssBase.
- **Notifications de nouveaux articles, lecture hors ligne** : non livrées.
- **Flux JSON Feed** : seuls RSS et Atom sont lus, comme à l'abonnement.

## Impacts transverses

- **Traduction / langues** : oui. Titres des pages « Articles » et « Abonnements », bouton « Actualiser » et son état, dates relatives et exactes, temps de lecture, pagination, « Précédent » et « Suivant », « Lire l'original », « Récupérer l'article complet » et ses messages, marque des flux en panne et ses raisons, états vides. Les titres et contenus des articles restent dans leur langue.
- **Droits d'accès** : les nouvelles pages sont réservées aux utilisateurs connectés. Lire ne demande pas le droit d'écriture.
- **Cloisonnement des données** : chaque utilisateur ne voit que les articles des flux qu'il suit. Les articles d'un flux sont les mêmes pour tous ses lecteurs, articles complets récupérés compris.
- **Apparence / déclinaisons** : mêmes écrans sur les deux sites, seule la langue change. Les listes doivent rester lisibles sur téléphone comme sur grand écran.
- **Exposition à des tiers** : oui. Les sites reçoivent une visite de RssBase environ toutes les heures par flux, quel que soit le nombre de lecteurs, plus les images, les icônes et les articles complets demandés. Ils ne voient jamais les lecteurs, sauf YouTube et Vimeo quand un article intègre une de leurs vidéos. Rien n'est écrit dans le compte AT Protocol.
- **Emails / notifications** : non.
- **Données existantes** : oui. Les abonnements déjà présents dans les comptes, créés dans RssBase ou importés de Skyreader, sont lus à la première visite de chaque compte après la mise en service, et leurs articles arrivent alors. Aucun historique ne précède la mise en service : les listes commencent avec ce que les flux publient à ce moment. Ce qui menait à « Mes flux » (connexion, réapprobation) mène à « Articles ».
- **Comportement par défaut** : un utilisateur sans abonnement voit l'état vide d'« Articles », qui le mène à « Abonnements ».

## Questions ouvertes

- **Durée de conservation des articles** : la règle 10 garde tout ce que RssBase a vu. Options : (a) aucune durée au lancement, (b) une durée fixe, par exemple six mois après la parution. Recommandé : (a), le plan mesure le volume, et une durée s'ajoute si le volume l'impose. → tranché : (a), au plan.
- **Article sans titre** : les flux de microblogs (Mastodon, Bluesky) publient des articles sans titre. Options : (a) les premiers mots du texte, (b) un titre générique « Sans titre », (c) l'adresse de l'article. Recommandé : (a), la ligne reste lisible et distincte de ses voisines. → tranché : (a), au plan ; c'est la règle 8.
- **Vidéos intégrées au contenu** : la règle 23 retire les éléments interactifs. Options : (a) retirées et remplacées par un lien vers la vidéo, (b) gardées, et la plateforme vidéo voit alors le lecteur, (c) gardées pour une liste de plateformes. Recommandé : (a), cohérent avec la règle 30. → tranché : (c), au plan, pour YouTube et Vimeo ; ce sont les règles 23 et 30.
- **Compte qui ne répond pas à l'ouverture d'« Articles »** : RssBase ne peut alors pas relire la liste des abonnements. Options : (a) montrer les articles des flux connus à la dernière visite, avec un message discret, (b) un message seul, comme « Mes flux » aujourd'hui. Recommandé : (a), la lecture ne dépend plus du compte une fois les flux connus, et la règle 31 reste tenue. → tranché : (a), au plan ; c'est la règle 35.

---

## Annexe — Pistes pour le plan

- Stockage des articles : première table d'application à volume (SQLite, Doctrine), contenu public partagé par flux. `EXPLAIN` obligatoire (`AGENTS.md`) ; index sur la date et un identifiant stable pour l'ordre chronologique, pagination par clé (keyset) pour la règle 9 (« une page ouverte n'est pas décalée »).
- Flux à relire : index local flux ↔ compte, reconstruit à chaque visite depuis les abonnements lus dans le PDS (`App\Subscription\Subscriptions`, `FeedList`), avec la date de la dernière ouverture de RssBase par compte pour la règle 16. `account.last_login_at` ne suffit pas : une session dure 90 jours sans nouvelle connexion. Index reconstructible, donc pas une donnée captive au sens du principe 1 : à confirmer.
- Relecture horaire : Symfony Scheduler et Messenger, sur le worker existant (`messenger:consume async` tourne déjà dans l'image et dans `castor start`). En-têtes conditionnels (`ETag`, `Last-Modified`) pour ménager les sites ; espacement progressif des flux en panne (règle 21).
- Lecture immédiate (règle 15) et « Actualiser » (règle 17) : messages Messenger, fin publiée sur le hub Mercure comme celle de l'import (`App\Subscription\Import\PendingImport`, contrôleur Stimulus `import-listener`). Limite de 5 minutes par flux côté serveur.
- Lecture des entrées : étendre `App\Feed\FeedDocument` (RSS 2.0, Atom 1.0) aux items : `guid`/`id`, `link`, `title`, dates (`pubDate`, `published`, `updated`, `dc:date`), auteur, `content:encoded`, `content`, `summary`, `description`. Identité d'un article (règle 11) : `guid`/`id`, à défaut le lien.
- Client HTTP : `feed.client` (2 Mio, `NoPrivateNetworkHttpClient`, `BoundedHttpClient`) couvre la règle 19 ; 2 Mio peut être court pour un flux à contenu complet, à mesurer.
- Nettoyage du HTML (règle 23) : `symfony/html-sanitizer`, nouvelle dépendance à faire autoriser (`AGENTS.md`) ; réécriture des `src` d'images vers le relais ; `target="_blank" rel="noopener noreferrer"` sur les liens.
- Relais d'images et d'icônes (règle 30) : sur le modèle d'`AvatarController` (CSP `sandbox`, `nosniff`, types d'image limités, durée maximale, limite de débit). Adresse signée, pour qu'aucun visiteur ne fasse récupérer une adresse arbitraire à RssBase, comme le garantit déjà le relais des avatars.
- Icône d'un flux : `<link rel="icon">` du site, à défaut `/favicon.ico`, à défaut l'icône neutre (règle 8).
- Article complet (règles 25 à 29) : extraction de type Readability (par exemple `fivefilters/readability.php`, nouvelle dépendance à faire autoriser) ; limite `rate_limiter` sur le modèle de `feed_lookups` (30 par minute, clé : le DID).
- Temps de lecture : nombre de mots du texte divisé par une vitesse de lecture (Miniflux retient 265 mots par minute), à confirmer.
- Dates : `ext-intl` est présent ; date exacte dans `<time datetime>` avec un `title`. La suite e2e tourne au fuseau `Pacific/Pago_Pago` (`forge/stack.md`), attention aux dates relatives dans les tests.
- Pages : nouvelle route « Abonnements » ; y déplacer le formulaire, `FeedList`, `feeds/choose.html.twig` et les retours de `SubscribeController` et de `feeds_reauthorize`. Clés `feeds.*` à réorganiser ; les messages qui citent « Mes flux » (`feeds.error.already_followed`, `feeds.choose.back`) changent. `AtProtoAuthenticator` redirige vers la route `feeds` : elle devient « Articles ».
- Largeur : `site.html.twig` limite `main` à `max-w-xl` ; une liste à la Miniflux demandera sans doute plus large sur grand écran. HIG d'Apple imposées par `AGENTS.md` (cibles de 44 px, `min-h-11` déjà utilisé).
- Tests sans réseau : `FakeWeb` et `FakeAtProtoNetwork` doivent publier des flux avec des entrées (sans date, datées du futur, republiées, modifiées), des pages d'article pour l'extraction, des images et des icônes ; horloge simulée pour la relecture horaire et la règle des 30 jours.
- Décision candidate à un ADR : articles stockés chez RssBase et partagés entre les lecteurs d'un flux, comme contenu public hors du principe 1, et index des flux à relire reconstruit depuis les comptes.
