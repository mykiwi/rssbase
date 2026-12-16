# Les lignes d'un agrégateur proposent de s'abonner au site qu'elles relaient

> **But** : figer quand la ligne d'un article relayé propose « S'abonner » au site de cet article, quel flux ce bouton suit, et ce qu'il écrit dans le compte.
> **Story** : `forge/story/019-f-abonnement-depuis-agregateur/`
> **Amont** : aucun

## Contexte

Un lecteur qui range Hacker News, un canal Telegram ou un flux Reddit dans sa catégorie « aggregator » y découvre chaque jour des articles de sites qu'il ne suit pas : la ligne nomme le site de l'article relayé (`aivideowatch.com`, `jaywamsted.substack.com`…), et « Original » l'ouvre. Quand un de ces sites lui plaît, le suivre demande aujourd'hui de copier son adresse, d'aller dans « Abonnements », de la coller dans le formulaire, puis de revenir à sa lecture. Le plus souvent, il ne le fait pas, et le site retombe dans le flot de l'agrégateur.

La ligne sait déjà de quel site vient l'article, et RssBase lit déjà la page d'accueil de ces sites pour leur icône. Il peut donc y repérer le flux du site, et le proposer sur la ligne, en un clic, sans quitter la liste. L'abonnement ainsi créé est privé : un clic dans une liste de lecture ne publie rien dans le compte.

## Règles métier

**Les lignes qui proposent le bouton**

1. Le bouton ne s'affiche que sur les lignes d'un flux que le lecteur range dans sa catégorie « aggregator », la casse ignorée et aucun autre nom, comme pour l'article relayé. Ces lignes doivent nommer un autre site que celui du flux : celui de l'article relayé, ou celui de l'adresse de l'entrée quand elle mène déjà ailleurs, comme chez Hacker News.
2. La règle vaut pour un abonnement à l'agrégateur public comme privé. Le choix d'un lecteur ne change rien pour les autres lecteurs du même flux.
3. Le bouton s'affiche partout où la ligne s'affiche : « Articles », la liste d'une catégorie, la page du flux, « Historique », « Favoris », « À lire plus tard ».
4. Seule une session qui peut enregistrer des abonnements voit le bouton, comme pour le formulaire d'« Abonnements ».

**Le flux du site**

5. RssBase cherche les flux qu'annonce la page de l'article, celle qu'ouvre « Original ». Quand cette page n'en annonce aucun, ou ne répond pas, il cherche ceux qu'annonce la page d'accueil de son site.
6. Un flux annoncé est un flux RSS ou Atom que la page déclare, comme quand on tape l'adresse d'un site dans « Abonnements ». Aucune adresse n'est devinée (`/feed`, `/rss.xml`).
7. Sans flux annoncé, ni par la page de l'article ni par la page d'accueil de son site, la ligne n'a pas de bouton.
8. Les flux trouvés sont un fait public de l'article et de son site, les mêmes pour tous les lecteurs. RssBase les cherche pour les flux qu'au moins un lecteur range dans « aggregator » : pour chaque nouvel article, et pour les articles des 30 derniers jours d'un flux qui entre dans la catégorie. La page d'accueil d'un site est relue au plus tous les 30 jours.
9. Le bouton apparaît quand la recherche est faite : une ligne peut s'afficher d'abord sans lui, puis avec lui à l'affichage suivant.

**Déjà abonné**

10. Le bouton ne s'affiche pas quand le lecteur suit déjà un des flux trouvés. Il ne s'affiche pas non plus quand le lecteur suit un flux dont le site contient l'article : l'adresse de l'article commence par l'adresse du site que donne ce flux, à défaut par l'hôte de l'adresse du flux, « www. » ignoré. Par exemple, `blog.test/` contient `blog.test/un-billet`, mais `youtube.com/channel/abc` ne contient pas une vidéo d'une autre chaîne. Ses abonnements publics comme privés comptent.

**Le bouton**

11. Le bouton « S'abonner » (Subscribe) se place en tête de la ligne du bas, avant le nom du flux. Son nom pour un lecteur d'écran et son infobulle nomment le site : « S'abonner à aivideowatch.com ».

**Le clic**

12. Si un seul flux est trouvé, RssBase l'ouvre, vérifie que c'est un flux, et y abonne le lecteur sans quitter la liste.
13. Si plusieurs flux sont trouvés, le clic mène à la page « Choisissez un flux », qui les liste comme pour le formulaire d'« Abonnements ». « Suivre ce flux » abonne le lecteur au flux coché, puis le ramène à la liste d'où il est parti.
14. L'abonnement créé est toujours privé, avec ce que « privé » fait déjà : rangé dans l'espace privé du compte, ou gardé chez RssBase quand le fournisseur ne prend pas encore en charge les espaces. Il n'a pas de catégorie. « Rendre public » et « Modifier » restent possibles ensuite.
15. Un message confirme l'abonnement et nomme le flux : « Abonné en privé à {titre} ». « Annuler » y désabonne le lecteur de ce flux pendant 8 secondes, comme le message d'un désabonnement dans « Abonnements », et le bouton revient sur les lignes du site.
16. Quand le flux ne répond pas, n'est pas un flux, ou que le compte a cherché trop d'adresses, un message le dit sur la liste, et rien n'est enregistré, comme pour le formulaire d'« Abonnements ».
17. Une fois le lecteur abonné, le bouton disparaît de cette ligne et des autres lignes que la règle 10 couvre désormais. Comme pour tout abonnement, les derniers articles du nouveau flux arrivent non lus. Quand ce flux publie l'article relayé, la ligne de l'agrégateur rejoint celle de l'original, avec « +1 source ».

## Critères d'acceptation

- [ ] Dans la liste « aggregator », la ligne d'un article relayé dont la page annonce un flux, d'un site que le lecteur ne suit pas, montre « S'abonner » avant le nom du flux.
- [ ] Un clic sur « S'abonner », quand un seul flux est annoncé, abonne le lecteur à ce flux sans quitter la liste, et un message nomme le flux.
- [ ] « Annuler », dans les 8 secondes, retire cet abonnement, et le bouton revient sur les lignes du site.
- [ ] Le nouvel abonnement apparaît dans « Abonnements » avec le badge « Privé », sans catégorie.
- [ ] Après l'abonnement, les lignes des articles de ce site ne montrent plus le bouton.
- [ ] Quand la page de l'article annonce plusieurs flux, le clic mène à « Choisissez un flux » ; « Suivre ce flux » abonne en privé au flux coché et ramène à la liste de départ.
- [ ] Un article dont la page n'annonce aucun flux propose le flux qu'annonce la page d'accueil de son site.
- [ ] Une ligne dont ni la page de l'article ni la page d'accueil de son site n'annonce de flux n'a pas de bouton.
- [ ] Un lecteur qui suit déjà un flux du site, en public ou en privé, ne voit pas le bouton sur les articles de ce site.
- [ ] Une vidéo d'une chaîne que le lecteur ne suit pas propose le flux de cette chaîne, même quand il suit une autre chaîne de la même plateforme.
- [ ] Le même flux sans la catégorie « aggregator » ne montre aucun bouton, et un autre lecteur du flux sans la catégorie non plus.
- [ ] Un flux annoncé qui ne répond pas au moment du clic donne un message sur la liste, et aucun abonnement n'est enregistré.
- [ ] Les articles reçus dans les 30 jours avant la livraison, ou avant que le flux entre dans « aggregator », proposent aussi le bouton.
- [ ] « S'abonner » et son message existent en français et en anglais, et un lecteur d'écran entend « S'abonner à » suivi du site.

## Impacts transverses

- **Traduction / langues** : « S'abonner » (Subscribe), « S'abonner à {site} » (Subscribe to {site}) et « Abonné en privé à {titre} » (Subscribed privately to {title}), sur les deux sites. Le glossaire gagne le bouton à l'entrée « S'abonner ».
- **Exposition à des tiers** : RssBase lit depuis son serveur la page de chaque article relayé des flux rangés dans « aggregator », et la page d'accueil de son site. Le navigateur du lecteur ne contacte aucun site de plus. Rien n'est publié dans le compte : l'abonnement est privé.
- **Cloisonnement des données** : les flux trouvés sont les mêmes pour tous les lecteurs. Le bouton dépend des abonnements et de la catégorie de chaque lecteur, et rien ne montre aux autres qu'il l'a.
- **Droits d'accès** : seule une session qui peut enregistrer des abonnements voit le bouton.
- **Apparence / déclinaisons** : la ligne sur écran large et sur téléphone, avec les autres actions de la ligne, dans le thème sombre.
- **Données existantes** : les articles des 30 derniers jours des flux déjà rangés dans « aggregator » sont cherchés à la livraison (règle 8).
- **Comportement par défaut** : sans la catégorie « aggregator », rien ne change.

## Hors scope

- **Lignes des flux hors « aggregator »** : même quand elles nomment un autre site, comme Hacker News sans la catégorie.
- **Page de l'article** : le bouton n'est que sur la ligne.
- **Choix de la visibilité ou des catégories au clic** : l'abonnement est privé et sans catégorie ; « Modifier » les change ensuite.
- **Adresses devinées** : seuls les flux qu'une page annonce comptent, contrairement à la recherche de la nouvelle adresse d'un flux en panne.
- **Ne plus proposer un site** : masquer le bouton d'un site que le lecteur ne veut pas suivre.

## Questions ouvertes

- **Annuler après l'abonnement** : → tranché au plan : (b), « Annuler » pendant 8 secondes (règle 15).
- **Rendu sur téléphone** : les autres actions de la ligne n'y montrent que leur icône. Options : (a) une icône seule, nommée pour un lecteur d'écran ; (b) le texte « S'abonner ». À prototyper : l'implémentation fait les deux rendus en captures, et le choix se fait sur image. Sans texte, l'icône seule avant le nom du flux peut se lire comme une action sur l'agrégateur.
- (plan) Ce qui existe : la page d'accueil d'un site relayé est déjà lue pour son icône (`SiteIcon`, `FindSiteIconHandler`, cache `cache.site_icons` de 30 jours), seulement pour les flux rangés dans « aggregator » quand il s'agit d'une cible (`LinkedSiteIcons`, `AccountFeedCategoryRepository::hasFeedIn`). `FeedPage::candidates` lit les flux qu'une page annonce, dans leur ordre. Le clic peut reprendre `FeedLocator::open`, `FollowFeed` avec la visibilité privée, la page `subscriptions/choose.html.twig` et le limiteur `feed_lookups`.
- (plan) Où garder les flux trouvés, par article (page de l'article) et par site (page d'accueil), effacés avec le flux oublié. Comment rattraper les 30 derniers jours, à la manière de `feed.targets_version` et `ArticleTargets`. La lecture d'une page par article relayé passe par le client borné des flux, qui refuse les réseaux privés.
- (plan) La règle 10 compare chaque ligne aux abonnements du lecteur (`account_feed`, adresse du site de chaque flux) : EXPLAIN des listes avec cette condition, sur `data_bench.db`.
- (plan) Retour à la liste de départ après « Choisissez un flux » (paramètre `from` des lignes, ou la page d'origine).
