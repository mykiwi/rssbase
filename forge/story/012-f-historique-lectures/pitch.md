# Voir quand et pourquoi la lecture d'un flux échoue

> **But** : figer l'intention métier de l'historique des lectures d'un flux : ce que sa page dit de ses échecs, de ses pannes et des jours où RssBase ne le lisait pas, et ce que l'administrateur voit des flux qui échouent.
> **Registre** : fonctionnel
> **Story** : `forge/story/012-f-historique-lectures/`
> **Amont** : aucun (suite de `forge/story/011-f-statistiques-flux/`, dont la question « Jours où le flux n'était pas lu » a été tranchée faute de données)

La page d'un flux dit en tête qu'il ne répond plus, depuis quand et pourquoi. Ses statistiques gagnent un bloc « Lectures » : jour par jour, si RssBase l'a lu sans échec, a échoué au moins une fois, ou ne l'a pas lu, puis ses dernières pannes. L'administrateur voit la liste des flux qui échouent, les plus suivis d'abord, avec la cause précise de leur dernier échec, et l'historique des lectures de n'importe quel flux.

## Contexte

Aujourd'hui, seule la page « Abonnements » signale un flux en échec : « Ne répond plus depuis le 3 déc. 2026 · injoignable ». La page du flux, elle, n'en dit rien. Un lecteur qui y voit trois semaines sans article ne sait pas si le site s'est tu, si RssBase n'arrivait plus à le lire, ou si RssBase ne le lisait pas, faute de lecteur revenu dans les 30 jours. Le calendrier de publication de la story 011 confond ces trois cas : aucune donnée ne disait quand RssBase lisait le flux, et son texte se contente de le rappeler.

Côté administration, `/admin` compte les flux selon le résultat de leur dernière lecture, et le suivi d'erreurs compte les lectures de tous les flux par résultat. Rien ne dit quels flux échouent, ni pourquoi. Les trois types d'échec (injoignable, illisible, introuvable) mêlent un refus d'accès, une erreur du serveur et un délai dépassé : un pare-feu qui bloque RssBase sur un site suivi par dix comptes passe pour une panne du site. Les journaux masquent l'adresse des sites, et ne suffisent donc pas non plus à trouver le flux.

## Alignement vision

- **Problème adressé** : indirectement. La portabilité n'en dépend pas, mais RssBase doit remplacer FreshRSS ou Miniflux au quotidien (horizon 3-6 mois), et tous deux signalent les flux en erreur. Un lecteur qui ne sait pas pourquoi un flux s'est tu risque de rouvrir l'ancien lecteur pour vérifier (signal d'arrêt).
- **Audience servie** : l'utilisateur principal, dans l'entretien de ses abonnements (P5) : juger si un flux est fiable, ou mort. Et l'administrateur de RssBase, qui fait fonctionner la lecture des flux pour tous.
- **Principes respectés** :
  - Principe 1 : rien de l'utilisateur n'est stocké. L'historique porte sur les flux, contenu public partagé entre leurs lecteurs.
  - Principe 3 : rien n'est publié. L'historique d'un flux est le même pour tous ses lecteurs, et l'administrateur ne voit jamais qui suit un flux.
  - Principe 4 : les pannes sont rangées de la plus récente à la plus ancienne. La liste admin suit un ordre affiché : le nombre de lecteurs, puis l'ancienneté de la panne.
- **Hypothèse testée** : aucune.
- **Impact North Star** : neutre. Aucune donnée n'entre dans le compte, et le lexicon ne change pas.

## Utilisateurs concernés

- **Utilisateur connecté qui suit le flux** : voit en tête de la page du flux qu'il ne répond plus, et, dans « Statistiques », l'historique de ses lectures et ses dernières pannes.
- **Autres lecteurs du même flux** : voient le même historique. Il ne dépend ni de leur date d'abonnement ni de leurs visites.
- **Utilisateur qui ne suit pas le flux** : aucun changement. La page d'un flux qu'on ne suit pas reste introuvable.
- **Administrateur** (un compte que la configuration de RssBase désigne comme tel) : voit la liste des flux qui échouent, la cause précise de leur dernier échec, et l'historique des lectures de tout flux, suivi ou non.
- **Autre application de l'Atmosphere** : aucun changement. Rien n'est écrit dans le compte.

## User Stories

- En tant qu'**utilisateur connecté**, je veux voir sur la page d'un flux qu'il ne répond plus, depuis quand et pourquoi, afin de comprendre pourquoi aucun article n'arrive.
- En tant qu'**utilisateur connecté**, je veux voir jour par jour si RssBase a lu un flux, a échoué, ou ne l'a pas lu, afin de distinguer un site qui se tait d'un flux que RssBase n'arrivait pas à lire.
- En tant qu'**utilisateur connecté**, je veux voir les dernières pannes d'un flux, avec leurs dates et leur type, afin de juger s'il est fiable ou s'il vaut mieux m'en désabonner.
- En tant qu'**utilisateur connecté**, je ne veux PAS qu'un jour où RssBase ne lisait pas le flux passe pour un jour où le flux n'a rien publié.
- En tant qu'**administrateur**, je veux la liste des flux qui échouent, les plus suivis d'abord, avec la cause précise de leur dernier échec, afin de traiter d'abord ce qui touche le plus de lecteurs, par exemple un site qui refuse RssBase.
- En tant qu'**administrateur**, je veux ouvrir l'historique des lectures d'un flux que je ne suis pas afin de savoir depuis quand et à quel rythme il échoue.
- En tant que **lecteur qui suit un flux en privé**, je ne veux PAS que l'administrateur voie que je le suis.

## Règles métier

**L'état du flux**

1. Quand la dernière lecture d'un flux a échoué, sa première page le dit sous l'adresse de son site, avec les mots de « Abonnements » : « Ne répond plus depuis le 3 déc. 2026 · injoignable », ou « Ne répond pas · injoignable » quand aucune lecture n'a jamais réussi. Un flux dont la dernière lecture a réussi n'ajoute rien.
2. Cette ligne vaut même pour un flux sans article, qui n'a pas de ligne de résumé (règle 5 de la story 011). La page vide d'un flux ne promet alors pas d'article « dans un instant » : « Aucun article pour l'instant. Les articles de ce flux s'afficheront ici dès que RssBase les aura lus. »

**Le bloc « Lectures »**

3. Une lecture est chaque tentative de RssBase : la lecture horaire, « Actualiser », un nouvel abonnement, l'ouverture d'un flux importé. Une réponse qui dit que rien n'a changé est une lecture réussie.
4. Dans « Statistiques », un bloc « Lectures » suit le calendrier de publication, avant les rubriques. Un flux sans article mais déjà lu a « Statistiques », avec le seul bloc « Lectures ».
5. Le bloc montre une grille sur le modèle du calendrier de publication : une case par jour en UTC, une colonne par semaine, les noms des mois au-dessus, sur les 12 derniers mois. Le choix d'une année précédente vaut pour les deux grilles et pour la liste des pannes.
6. Un jour a l'un de quatre états :
   - **lu** : au moins une lecture, et aucune en échec ;
   - **échec** : au moins une lecture en échec ce jour-là, même suivie d'une lecture réussie ;
   - **non lu** : aucune lecture, parce qu'aucun lecteur du flux n'était revenu depuis 30 jours ou que RssBase ne lisait pas ;
   - **avant l'historique** : un jour d'avant la première lecture que RssBase a gardée pour ce flux.

   Aujourd'hui reste vide jusqu'à sa première lecture : un flux lu chaque heure n'en a pas entre minuit et 1 h UTC.
7. La grille se lit comme le calendrier de publication : un jour lu sans échec est une case vide, un jour en échec est d'un rouge d'autant plus intense qu'il compte de lectures en échec, sur les jours du flux lui-même ; un jour non lu est un point, un jour avant l'historique un contour. Une légende les nomme.
8. Au survol, au toucher ou au clavier, un jour donne sa date et son état, et pour un jour en échec, le nombre de lectures en échec et leurs types (« 7 déc. 2026 : 3 échecs de lecture, injoignable »). Un lecteur d'écran annonce la même chose.
9. L'historique commence à la livraison : RssBase n'a rien gardé des lectures passées. Les jours d'avant sont « avant l'historique », jamais « non lu ».
10. Une panne est une suite de jours en échec qui se touchent. Un jour lu ou non lu la termine. Elle a ses dates et le ou les types de ses échecs : « Du 3 au 12 mars 2026 · injoignable », « Le 7 déc. 2026 · illisible ». Une panne qui dure encore, parce que la dernière lecture du flux a échoué, s'écrit « Depuis le 3 déc. 2026 ».
11. Sous la grille, la liste montre les 5 pannes les plus récentes qui ont au moins un jour dans la période affichée, la plus récente en tête. Sans panne, elle dit « Aucune panne sur cette période ».
12. Le texte du calendrier de publication, qui dit qu'un jour sans article peut être un jour où RssBase ne lisait pas le flux, renvoie au bloc « Lectures » quand le flux en a un.
13. L'historique est le même pour tous les lecteurs du flux. Après un changement d'adresse (story 010), il ne montre que les lectures de l'adresse actuelle.
14. Pendant « Actualiser », le bloc ne change pas en direct : la lecture compte à l'affichage suivant de la page.
15. L'historique d'un flux vit aussi longtemps que le flux, et s'efface avec lui quand RssBase l'oublie.

**L'administration**

16. Le menu de `/admin` mène à « Flux en échec », réservé aux administrateurs. La page liste les flux dont la dernière lecture a échoué, parmi ceux que RssBase lit encore, ceux d'un compte venu dans les 30 jours. Ce sont les flux que comptent « Injoignables », « Illisibles » et « Introuvables » sur `/admin`.
17. La liste range les flux du plus suivi au moins suivi, puis de la panne la plus ancienne à la plus récente. Un flux qui n'a jamais réussi passe avant les autres à égalité de lecteurs. 50 flux par page.
18. Chaque ligne montre :
    - le titre du flux, ou à défaut son adresse, et son site ;
    - son nombre de lecteurs, sans jamais dire lesquels ;
    - le type d'échec et la cause précise du dernier échec ;
    - la date de la dernière lecture réussie, ou « jamais ».
19. La cause précise est le code de la réponse du serveur (403, 500, 503…) ou la nature de l'erreur : délai dépassé, serveur introuvable, connexion refusée, certificat refusé, trop de redirections, réponse trop grosse, ni RSS ni Atom. Seul l'administrateur la voit, et seulement pour le dernier échec.
20. Un flux qui échouait déjà avant la livraison montre « cause inconnue » jusqu'à son prochain échec, au plus un jour plus tard.
21. Chaque ligne ouvre l'historique des lectures du flux sur les 12 derniers mois, sans choix d'année, sa grille et ses pannes, avec la cause précise du dernier échec, même quand l'administrateur ne suit pas le flux. Cette page ne montre pas les articles du flux.

## Critères d'acceptation

- [x] La première page d'un flux dont la dernière lecture a échoué affiche « Ne répond plus depuis le … · injoignable », même sans article ; celle d'un flux qui répond n'affiche rien de plus.
- [x] « Statistiques » déplié montre, après le calendrier de publication, une grille des lectures des 12 derniers mois où un jour lu sans échec est vide, un jour en échec rouge selon son nombre d'échecs, un jour non lu un point et un jour d'avant l'historique un contour.
- [ ] Un jour donne sa date, son état et, en échec, le nombre et le type de ses échecs, au survol, au toucher, au clavier et au lecteur d'écran.
- [x] Un jour où une lecture a échoué à 3 h puis réussi à 4 h est en échec.
- [x] Un jour où aucun lecteur du flux n'était revenu depuis 30 jours est non lu, distinct d'un jour lu sans nouvel article.
- [x] Les jours d'avant la livraison sont « avant l'historique ».
- [x] Choisir une année précédente montre la grille des lectures et les pannes de cette année, avec le calendrier de publication de la même année.
- [x] Sous la grille, les 5 dernières pannes de la période s'affichent, la plus récente en tête, avec leurs dates et leurs types ; une panne en cours s'écrit « Depuis le … ».
- [x] Un flux qui n'a jamais répondu, sans article, affiche « Ne répond pas » et un bloc « Lectures ».
- [x] Deux comptes qui suivent le même flux voient le même historique.
- [x] Le texte du calendrier de publication renvoie au bloc « Lectures » pour les jours non lus, quand le flux en a un.
- [x] Un administrateur voit la liste des flux qui échouent, le plus suivi d'abord, avec leur nombre de lecteurs, le type et la cause précise du dernier échec (« 403 »), et la date de la dernière réussite, sans aucun nom de compte. Elle compte autant de flux que « Injoignables », « Illisibles » et « Introuvables » sur `/admin`.
- [x] Un administrateur ouvre l'historique des lectures d'un flux qu'il ne suit pas ; un compte qui n'est pas administrateur reçoit un refus.
- [x] Les libellés existent en français et en anglais, avec les dates au format de chaque langue.

## Hors scope

- **Alertes** : ni e-mail ni notification quand un flux tombe en panne, au lecteur comme à l'administrateur.
- **Proposer de se désabonner d'un flux mort** : la page le montre en panne, le lecteur décide.
- **Historique dans « Abonnements »** : la liste garde sa ligne « Ne répond plus depuis le … », sans grille ni pannes.
- **Cause précise au lecteur** : il voit les trois types (injoignable, illisible, introuvable).
- **Cause précise de chaque échec passé** : seule celle du dernier échec est gardée.
- **Nombre de lectures par jour, heure d'une panne** : l'historique compte en jours.
- **Flux instables rétablis dans la liste admin** : elle ne montre que les flux qui échouent encore ; leur historique reste lisible depuis la page d'un flux.
- **Courbe des échecs de tous les flux dans le temps** : le suivi d'erreurs du projet la montre déjà.
- **Relire un flux depuis l'administration** : « Actualiser » reste sur la page du flux, pour ses lecteurs.
- **Reprise des lectures passées** : aucune donnée ne les garde.
- **Historique des anciennes adresses** : après un changement d'adresse, seule l'adresse actuelle compte.

## Impacts transverses

- **Traduction / langues** : oui. La ligne d'état reprend les libellés de « Abonnements ». Le bloc « Lectures », sa légende, l'annonce de chaque jour, les pannes, « Aucune panne sur cette période », la page « Flux en échec » et les causes précises sont à traduire en français et en anglais, avec les dates au format de chaque langue. Le glossaire gagne « Lectures d'un flux » et « Panne ».
- **Droits d'accès** : inchangés pour les lecteurs, qui ne voient que la page des flux qu'ils suivent. La page « Flux en échec » et l'historique d'un flux non suivi sont réservés aux administrateurs, comme le reste de `/admin`.
- **Cloisonnement des données** : l'historique est celui du flux, le même pour tous ses lecteurs, et ne révèle rien de l'un d'eux. L'administrateur voit les flux, y compris ceux suivis en privé, comme dans « Plus gros contenus » sur `/admin`, mais jamais les comptes qui les suivent.
- **Apparence / déclinaisons** : le bloc s'affiche sur les deux sites, sur écran large comme sur téléphone, dans le thème sombre. Sur téléphone, la grille défile à l'horizontale comme le calendrier de publication.
- **Exposition à des tiers** : non. Rien n'est écrit dans le compte et le lexicon ne change pas.
- **Emails / notifications** : non.
- **Données existantes** : l'historique part de la livraison, sans reprise. L'état courant d'un flux et la date de sa dernière lecture réussie existent déjà : la ligne d'état et la liste admin fonctionnent dès la livraison, avec « cause inconnue » jusqu'au prochain échec.
- **Comportement par défaut** : la tête de la page d'un flux qui répond ne change pas. Le bloc « Lectures » attend qu'on déplie « Statistiques ».

## Questions ouvertes

- **Liste des causes précises** : quelles erreurs distinguer au-delà du code de la réponse. Options : (a) les catégories de la règle 19, (b) le message brut de l'erreur. Recommandé : (a), une liste fermée se traduit et se compare d'un flux à l'autre, et un message brut peut contenir l'adresse du site. Délégué au plan, selon ce que les erreurs de lecture distinguent vraiment. **Tranché : (a)**, liste au §Modèle de données du plan.

---

## Annexe — Pistes pour le plan

- Compteurs par flux, par jour UTC et par résultat (`changed`, `unchanged`, `unreachable`, `unreadable`, `not_found`), tenus dans `ReadingResult::apply`, qui compte déjà la métrique `feed.reading` de Sentry pour toutes les lectures (horaires, import). « Lu », « échec » et « non lu » s'en déduisent ; « avant l'historique » = avant le premier jour gardé du flux. Effacement à ajouter dans `FeedRepository::eraseForgotten`, comme `feed_day` et `feed_section`.
- Cause précise : une colonne sur `feed` à côté de `failure`, écrite par `Feed::failed()`. Le code HTTP n'existe aujourd'hui que dans le message de `FeedUnreachable` (`FeedFetcher.php:108-116`), et les erreurs de transport sont toutes ramenées à `FeedUnreachable` (`FeedFetcher.php:100`). `OpenImportLineHandler` classe aussi ses échecs.
- Bloc « Lectures » : un partiel à côté de `feeds/_activity_calendar.html.twig`, dans le Live Component `FeedStatistics`, avec la même prop `year`. Le contrôleur Stimulus `activity_grid` et les `id` qui dépendent de la période (leçon de la 011) se réutilisent. `FeedStatistics::of()` renvoie null sans article : à revoir pour un flux sans article mais déjà lu.
- Ligne d'état : reprendre `FailingFeed` et les libellés `subscriptions.failure.*` de « Abonnements ».
- Page admin : sur le modèle de `App\Admin\AccountList` (50 par page). Même ensemble de flux que `FeedRepository::countReadByState`, nombre de lecteurs par `account_feed`. Historique d'un flux par sa clé, sans `FollowedFeeds::find`, derrière `AdminVoter`.
- EXPLAIN des nouvelles requêtes (écriture à chaque lecture, lecture de la grille, liste admin) sur une base représentative.
- Encodage des quatre états : skill `dataviz`, une forme ou un motif en plus de la couleur ; les couleurs de statut restent réservées à leur sens.
