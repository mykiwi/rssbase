# Voir à quel rythme un flux publie et dans quelles rubriques

> **But** : figer l'intention métier des statistiques d'un flux : ce que la page d'un flux dit de son rythme de publication et de ses rubriques, et ce qu'est une rubrique, pour préparer le filtre qui suivra.
> **Registre** : fonctionnel
> **Story** : `forge/story/011-f-statistiques-flux/`
> **Amont** : aucun (découpée au cadrage de `forge/story/010-f-modifier-abonnement-categories/`)

La page d'un flux dit combien d'articles il publie par jour, depuis quand RssBase le lit, et le montre jour par jour dans un calendrier d'activité. Elle détaille aussi les rubriques de ses articles, tirées de leurs adresses (`/sport/`, `/sport/tennis-de-table/`), avec la part et le débit de chacune. On sait ainsi ce qu'un flux apporte à sa lecture, et quelles rubriques garder quand le filtre par rubrique arrivera.

## Contexte

Aujourd'hui, la page d'un flux montre ses articles, l'adresse de son site, « Modifier » et « Actualiser ». Rien ne dit si le flux publie deux articles par mois ou cent par jour, ni de quoi il parle. Un quotidien suivi par un seul flux mélange le sport, la politique et la culture. Pour savoir si une rubrique domine, il faut parcourir des pages d'articles et regarder leurs adresses une à une.

Au cadrage de la story 010, la demande comprenait des statistiques par flux : le nombre d'articles par jour, et la part des adresses de ses articles par rubrique. Elles ont été découpées en story à part, et le filtre par rubrique (ne garder que `/sport/tennis-de-table/`) en une troisième. Sans ces statistiques, le filtre demanderait de deviner les rubriques d'un flux, sans savoir ce que chacune pèse.

## Alignement vision

- **Problème adressé** : indirectement. La portabilité n'en dépend pas, mais RssBase doit remplacer FreshRSS ou Miniflux au quotidien (horizon 3-6 mois). FreshRSS montre déjà la répartition des articles d'un flux, et le filtre que ces statistiques préparent évitera de rouvrir l'ancien lecteur pour trier un flux trop bavard (signal d'arrêt).
- **Audience servie** : l'utilisateur principal, dans l'entretien de ses abonnements (P5) : juger un flux, et plus tard le filtrer.
- **Principes respectés** :
  - Principe 1 : rien de l'utilisateur n'est stocké. Les statistiques se calculent sur les articles des sites, partagés entre leurs lecteurs.
  - Principe 3 : rien n'est publié. Les statistiques d'un flux sont les mêmes pour tous ses lecteurs et ne disent rien de l'un d'eux.
  - Principe 4 : la liste des articles ne change pas d'ordre. Les rubriques sont rangées par nombre d'articles, un ordre que l'utilisateur lit à côté de chacune.
- **Hypothèse testée** : aucune.
- **Impact North Star** : neutre. Aucune donnée n'entre dans le compte, et le lexicon ne change pas.

## Utilisateurs concernés

- **Utilisateur connecté qui suit le flux** : voit le rythme et les rubriques du flux sur sa page.
- **Autres lecteurs du même flux** : voient les mêmes statistiques. Elles ne dépendent ni de leur date d'abonnement ni de ce qu'ils ont lu.
- **Utilisateur qui ne suit pas le flux** : aucun changement. La page d'un flux qu'on ne suit pas reste introuvable.
- **Autre application de l'Atmosphere** : aucun changement. Rien n'est écrit dans le compte.
- **Administrateur** : aucun changement.

## User Stories

- En tant qu'**utilisateur connecté**, je veux savoir combien d'articles un flux publie par jour afin de juger la place qu'il prend dans ma lecture.
- En tant qu'**utilisateur connecté**, je veux voir jour par jour quand un flux publie afin de repérer ses rythmes, ses pics et ses silences.
- En tant qu'**utilisateur connecté**, je veux retrouver l'activité des années précédentes d'un flux ancien afin de voir comment il a évolué.
- En tant qu'**utilisateur connecté**, je veux voir les rubriques d'un flux, avec la part et le débit de chacune, afin de savoir lesquelles garder quand le filtre par rubrique arrivera.
- En tant qu'**utilisateur connecté**, je veux voir de quels sites viennent les articles d'un flux qui en mêle plusieurs afin de comprendre ce qu'il agrège.
- En tant qu'**utilisateur connecté**, je ne veux PAS que les statistiques repoussent les articles que je viens lire.
- En tant qu'**utilisateur connecté**, je ne veux PAS voir une date, un identifiant ou le titre d'un article passer pour une rubrique.

## Règles métier

**Le bloc**

1. La première page d'un flux, celle de ses articles les plus récents, même quand « Plus récents » y ramène, montre, sous l'adresse de son site, une ligne de résumé : la moyenne d'articles par jour depuis le premier article du flux, sa date, et le nombre d'articles (« 8,4 articles par jour depuis le 3 nov. 2026 · 1 284 articles »). Les pages suivantes (« Articles plus anciens ») ne la montrent pas.
2. Sous la ligne, « Statistiques » est replié à l'ouverture de la page. Le déplier montre le calendrier d'activité puis les rubriques. Les articles restent en haut de l'écran, sur téléphone comme sur écran large.
3. Les statistiques portent sur tous les articles que RssBase garde du flux, depuis sa première lecture. Elles sont les mêmes pour tous les lecteurs du flux.
4. La date d'un article est celle qui ordonne les listes : la date de publication qu'annonce le flux, ou à défaut le moment où RssBase l'a vu. Les jours se comptent en UTC, ce que dit le texte du calendrier. Les jours d'avant le 1er janvier 1991 (la date nulle de Hugo, l'epoch Unix) ne comptent ni dans la moyenne, ni dans le calendrier, ni dans les années ; le nombre d'articles les compte.
5. Un flux qui n'a encore aucun article n'a pas de bloc. Un flux qui ne répond plus garde le sien, calculé sur les articles déjà gardés.
6. Après un changement d'adresse (story 010), les statistiques ne comptent que les articles de l'adresse actuelle, même si la page montre aussi ceux de l'ancienne.
7. Pendant « Actualiser », les statistiques ne changent pas en direct. Elles comptent les nouveaux articles à l'affichage suivant de la page.
8. Les statistiques comptent les articles que RssBase a lus. Un flux n'est lu que tant qu'un de ses lecteurs revient dans les 30 jours : les articles parus pendant une absence plus longue, et ceux qu'un flux retire avant la lecture suivante, n'y sont pas.

**Le calendrier d'activité**

9. Le calendrier suit le modèle de celui de GitHub : une case par jour, une colonne par semaine, et une couleur d'autant plus intense que le jour compte d'articles. Une légende « Moins … Plus » l'accompagne, et les noms des mois le surmontent.
10. Il montre les 12 derniers mois. Quand le flux est plus ancien, on choisit l'une de ses années précédentes.
11. L'intensité se cale sur les jours du flux lui-même, en quatre niveaux au-dessus de zéro : un blog à deux articles par jour et un quotidien à cent montrent chacun leurs creux et leurs pics.
12. Les jours d'avant le premier article du flux ne se confondent pas avec des jours sans article.
13. Au survol, au toucher ou au clavier, un jour donne sa date et son nombre d'articles (« 12 articles le 7 déc. 2026 »). Un lecteur d'écran annonce la même chose.
14. Sur téléphone, le calendrier défile à l'horizontale et s'ouvre sur les semaines les plus récentes. La page, elle, ne défile pas à l'horizontale.

**Les rubriques**

15. Une rubrique est un début de chemin commun aux adresses des articles du flux : `/sport/`, puis `/sport/tennis-de-table/`. Les rubriques forment un arbre sur tous les niveaux. Une rubrique qui en contient d'autres se déplie.
16. Le dernier segment d'une adresse est l'article lui-même, jamais une rubrique. La requête (`?…`) et l'ancre (`#…`) ne comptent pas.
17. Une rubrique s'arrête au premier segment fait de chiffres, seuls ou avec des tirets, points ou soulignés : une année, une date (`2026-12-07`), un identifiant. `lemonde.fr/sport/article/2026/12/07/titre.html` donne `/sport/` puis `/sport/article/`, et `unblog.fr/2026/12/titre` ne donne aucune rubrique.
18. Une rubrique qui ne regroupe qu'un article, sur tout l'historique du flux, n'est pas une rubrique : son article compte dans la rubrique qui la contient. `lequipe.fr/Tennis-de-table/Actualites/titre/123456` donne `/Tennis-de-table/` puis `/Tennis-de-table/Actualites/`.
19. Une rubrique s'affiche avec la graphie de l'adresse, ses caractères décodés (`é`, et non `%C3%A9`). Deux graphies différentes sont deux rubriques.
20. Chaque rubrique montre sa part des articles du flux, son nombre d'articles, et ses articles par jour depuis son premier article (« /sport/ · 24 % · 312 articles · 2,1 par jour »). La part se rapporte toujours à tous les articles du flux, à tous les niveaux de l'arbre.
21. À chaque niveau, les rubriques sont rangées de la plus fournie à la moins fournie, puis par ordre alphabétique à égalité.
22. Les articles sans adresse, ou à la racine de leur site, forment une ligne « Sans rubrique », en dernier.
23. Quand les articles d'un flux viennent de plusieurs sites (un agrégateur, des sous-domaines, un relais), le premier niveau de l'arbre est le site, sans « www. », puis ses rubriques. Avec un seul site, ce niveau ne s'affiche pas. Un site sans rubrique ne se déplie pas.

## Critères d'acceptation

- [x] La première page d'un flux suivi affiche, sous l'adresse du site, sa moyenne d'articles par jour, la date de son premier article et son nombre d'articles. « Articles plus anciens » ne l'affiche pas.
- [x] « Statistiques » est replié à l'ouverture de la page, et le déplier montre le calendrier et les rubriques.
- [ ] Le calendrier montre les 12 derniers mois, une case par jour. Un jour donne sa date et son nombre d'articles au survol, au toucher, au clavier et au lecteur d'écran.
- [x] Un flux plus ancien que 12 mois propose ses années précédentes, et en choisir une montre son calendrier.
- [x] Sur un écran de 390 points de large, le calendrier défile seul à l'horizontale, ouvert sur les semaines récentes.
- [x] Les articles de `/sport/tennis-de-table/titre` donnent la rubrique `/sport/` et, dessous, `/sport/tennis-de-table/`.
- [x] Les articles de `/sport/article/2026/12/07/titre.html` donnent `/sport/` puis `/sport/article/`, sans rubrique de date, et ceux de `/2026/12/titre` vont dans « Sans rubrique ».
- [x] Une rubrique qui ne regroupe qu'un article n'apparaît pas, et son article compte dans la rubrique qui la contient.
- [x] Chaque rubrique montre sa part de tous les articles du flux, son nombre d'articles et ses articles par jour depuis son premier article, de la plus fournie à la moins fournie.
- [x] Un flux dont les articles viennent de deux sites montre d'abord ces deux sites. Un flux d'un seul site montre directement ses rubriques.
- [x] Un flux sans article n'a pas de bloc. Un flux qui ne répond plus garde le sien.
- [x] Après un changement d'adresse, les statistiques ne comptent que les articles de la nouvelle adresse.
- [x] Deux comptes qui suivent le même flux voient les mêmes statistiques.
- [x] Les libellés du bloc existent en français et en anglais, et les nombres s'écrivent selon la langue du site (« 8,4 » et « 8.4 »).

## Hors scope

- **Filtre d'un flux par rubrique** (ne garder que `/sport/tennis-de-table/`) : la story suivante, que celle-ci prépare.
- **Voir les articles d'une rubrique ou d'un jour** : cliquer une rubrique ou une case du calendrier n'ouvre rien.
- **Calendrier d'une rubrique** : le calendrier est celui du flux entier.
- **Statistiques dans « Abonnements »** : le débit de chaque flux dans la liste des abonnements n'est pas affiché.
- **Statistiques de lecture** (ce que le compte a lu d'un flux) : les statistiques décrivent ce que le flux publie, pas ce qu'on en lit.
- **Statistiques d'un flux pas encore suivi** : la page d'un flux qu'on ne suit pas reste introuvable, et « Choisissez un flux » ne montre pas de débit.
- **Statistiques des anciennes adresses** : après un changement d'adresse, seule l'adresse actuelle compte.
- **Période au choix** (7, 30 ou 90 jours) : la moyenne et les rubriques portent sur tout l'historique, et le calendrier sur une année.

## Impacts transverses

- **Traduction / langues** : oui. La ligne de résumé, « Statistiques », la légende du calendrier, l'annonce de chaque jour, les rubriques et « Sans rubrique » sont à traduire en français et en anglais, avec les nombres et les dates au format de chaque langue. Le glossaire gagne « Statistiques d'un flux » et « Rubrique ».
- **Droits d'accès** : inchangés. Seul un compte qui suit le flux voit sa page, donc ses statistiques.
- **Cloisonnement des données** : les statistiques sont celles du flux, identiques pour tous ses lecteurs, et ne révèlent rien de l'un d'eux. Celles d'un flux suivi en privé ne se voient que de ses lecteurs.
- **Apparence / déclinaisons** : le bloc s'affiche sur les deux sites, sur écran large comme sur téléphone, dans le thème sombre du site. Les couleurs du calendrier doivent rester distinctes sur ce fond.
- **Exposition à des tiers** : non. Rien n'est écrit dans le compte et le lexicon ne change pas.
- **Emails / notifications** : non.
- **Données existantes** : les articles déjà gardés comptent dès la livraison, sans reprise. Un flux que RssBase lit depuis peu n'a que les articles de sa première lecture et des suivantes.
- **Comportement par défaut** : chaque lecteur voit la ligne de résumé sur la première page d'un flux. Le reste attend qu'il déplie « Statistiques ».

## Questions ouvertes

- **Jours où le flux n'était pas lu** : pendant une absence de plus de 30 jours de tous ses lecteurs, le flux n'est pas lu, et le calendrier montre ces jours comme des jours sans article. Options : (a) l'accepter, et le dire dans le texte du calendrier, (b) distinguer ces jours, si RssBase peut savoir quand il lisait le flux. Recommandé : (b) si la donnée existe, sinon (a). Délégué au plan. **Tranché : (a)**, aucune donnée ne dit quand RssBase lisait le flux.
- **Débit d'un flux rare** : un blog de 10 articles en 3 ans publie 0,009 article par jour. Options : (a) toujours par jour, à une décimale, et « moins de 0,1 par jour » en dessous, (b) par semaine sous un article par jour, par mois sous un par semaine. Recommandé : (a), une seule unité se compare d'une rubrique à l'autre et suit la demande. **Tranché : (a)**.

---

## Annexe — Pistes pour le plan

- Le résumé et le calendrier comptent les articles d'un flux par jour de `article.published_at` : l'index `idx_article_feed_published (feed_id, published_at, article_id)` sert déjà ce découpage. EXPLAIN à faire sur un flux de plusieurs dizaines de milliers d'articles (règles de `AGENTS.md`).
- L'arbre des rubriques lit `article.url` (nullable) de tous les articles du flux. Pour un gros flux, à calculer une fois par flux et pour tous ses lecteurs, et à recalculer après une lecture qui apporte des articles (`ArticleRecorder`), plutôt qu'à chaque affichage.
- Dates aberrantes : un flux peut annoncer une date future, ou 1970. La période (« depuis le … ») et le calendrier doivent les borner.
- Jours non lus : `Feed` ne garde que `lastFetchedAt` et `lastSucceededAt`. L'historique de Messenger vit dans la base des workers, avec sa propre rétention. Distinguer les jours non lus demanderait sans doute un journal des lectures.
- Ancienne adresse : compter par `feed_id` seul, sans suivre `moved_feed`.
- Comparer les sites sans « www. ». Un relais (FeedBurner) laisse l'adresse du relais dans `article.url` : il apparaît alors comme un site de l'arbre.
- Le bloc se place sous le lien `feed-site` de `templates/components/ArticleList.html.twig`, seulement sans curseur (`before`, `after`). Le dépliant peut être un `<details>`, sans JavaScript.
- Calendrier : rendu côté serveur (SVG ou grille CSS), sans bibliothèque de graphiques dans l'importmap. Couleurs à valider sur le thème sombre (skill `dataviz`), cases et sélecteur d'année à 44 points sur écran tactile. Le premier jour de la semaine suit la langue du site.
