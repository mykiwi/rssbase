# « Abonnements » montre d'un coup d'œil ce que les flux apportent et lesquels se taisent

> **But** : figer l'intention métier de la vue d'ensemble des abonnements : les totaux, les flux qui remplissent la liste sans être lus, les flux silencieux, et ce que chaque nombre compte.
> **Registre** : fonctionnel
> **Story** : `forge/story/018-f-vue-ensemble-abonnements/`
> **Amont** : aucun

En haut de « Abonnements », une ligne de totaux dit combien le lecteur suit de flux, publics et privés, combien sont en échec ou silencieux, combien d'articles l'attendent et combien il en a reçu en 30 jours. « Vue d'ensemble », replié, montre les 10 flux qui lui ont apporté le plus d'articles en 30 jours, avec la part qu'il en a lue. Une pastille « Silencieux (N) » réunit les flux qui répondent mais ne publient plus.

## Contexte

« Abonnements » liste les flux un par un, avec le nombre de non-lus de chacun. Sur une liste de plusieurs centaines de flux, rien ne dit lesquels remplissent la liste de lecture, ni si le lecteur les lit, ni lesquels ne publient plus rien depuis des mois tout en répondant normalement. La page d'un flux donne son rythme de publication (story 011), mais il faut l'ouvrir flux par flux. Un flux silencieux ne se voit pas : sa ligne n'est pas rouge, ses non-lus sont à zéro, comme ceux d'un flux bien lu.

Pour faire le tri, le lecteur n'a que son impression. Il garde des flux qu'il ne lit plus et qui noient les autres, et des flux morts qui ne le préviennent de rien. FreshRSS donne ces repères dans ses statistiques, flux inactifs compris. Sans eux, l'entretien de la liste (P5) se fait à l'aveugle.

La story 017 ajoute au filtre de « Abonnements » la pastille « En échec (N) ». Celle-ci s'appuie dessus et se livre après elle.

## Alignement vision

- **Problème adressé** : indirectement. RssBase doit remplacer FreshRSS ou Miniflux au quotidien (horizon 3-6 mois), et le lecteur qui les quitte perd sa vue de l'activité de ses flux.
- **Audience servie** : l'utilisateur principal, dans l'entretien de ses abonnements (P5).
- **Principes respectés** :
  - Principe 1 : rien de nouveau n'est gardé pour le lecteur. Les nombres se tirent de son état de lecture, l'exception admise, et des articles des flux, contenu public.
  - Principe 3 : la part lue de chaque flux est privée, visible du seul lecteur.
  - Principe 4 : le classement des 10 flux est une statistique expliquée par son titre. La liste de lecture reste chronologique et la liste des abonnements garde son ordre.
- **Hypothèse testée** : aucune.
- **Impact North Star** : neutre. Rien n'est écrit dans le compte.

## Utilisateurs concernés

- **Lecteur qui entretient ses abonnements** : voit ses totaux, les flux qui lui apportent le plus et la part qu'il en lit, et ses flux silencieux.
- **Lecteur qui suit peu de flux** : les mêmes repères, à son échelle.
- **Autres lecteurs des mêmes flux** : aucun changement. Les nombres d'un lecteur ne dépendent que de ses abonnements et de ses lectures.
- **Administrateur** : aucun changement.
- **Autre application de l'Atmosphere** : aucun changement.

## User Stories

- En tant que **lecteur**, je veux voir en haut de « Abonnements » combien je suis de flux, publics et privés, et combien d'articles j'ai reçus en 30 jours afin de mesurer ce que je m'impose de lire.
- En tant que **lecteur**, je veux voir les flux qui m'ont apporté le plus d'articles en 30 jours, avec la part que j'en ai lue, afin de repérer ceux qui remplissent ma liste sans que je les lise.
- En tant que **lecteur**, je veux retrouver d'un geste les flux qui ne publient plus depuis 3 mois afin de m'en désabonner ou de chercher leur nouvelle adresse.
- En tant que **lecteur**, je veux que la liste de mes abonnements s'affiche aussi vite qu'avant afin que la vue d'ensemble ne me fasse pas attendre.
- En tant que **lecteur**, je ne veux PAS que les articles parus avant mon abonnement comptent comme reçus.

## Règles métier

**Ce que compte un nombre**

1. Un article reçu est un article d'un flux que le lecteur suit aujourd'hui, entré dans ses non-lus depuis son abonnement, lu depuis ou non, paru dans les 30 derniers jours. Les articles parus avant l'abonnement, gris sur la page du flux, ne comptent pas, même quand le lecteur les ouvre ou les met de côté ; une copie arrivée après l'abonnement dans un de ses flux les fait compter.
2. Un article est lu quand le lecteur l'a ouvert ou marqué lu, « Marquer la page comme lue » compris. RssBase ne distingue pas les deux.
3. Les articles d'une ancienne adresse comptent sous le flux qui l'a remplacée, comme dans les listes.
4. Un article reçu par plusieurs flux compte une fois dans les totaux, comme dans « Articles », et une fois dans chaque flux qui en a une copie, comme les non-lus de chaque ligne : la somme des flux peut dépasser le total.

**La ligne de totaux**

5. Au-dessus de la liste des flux, une ligne toujours visible donne :
   1. le nombre de flux suivis, dont publics et privés ;
   2. le nombre de flux en échec, qui mène à la pastille « En échec (N) » ;
   3. le nombre de flux silencieux, qui mène à la pastille « Silencieux (N) » ;
   4. le nombre de non-lus, le même que celui de « Articles » dans le menu ;
   5. le nombre d'articles reçus en 30 jours.
6. Un nombre nul s'affiche, sauf ceux des flux en échec et des flux silencieux, qui disparaissent avec leur pastille. Un lecteur qui ne suit aucun flux ne voit ni la ligne ni « Vue d'ensemble ». Les flux se comptent parmi ceux que la liste montre : une session qui ne peut pas lire la bibliothèque du compte ne compte pas ses flux privés. Les non-lus et les articles reçus se comptent comme « Articles ».

**Vue d'ensemble**

7. « Vue d'ensemble », replié à l'ouverture comme « Statistiques » sur la page d'un flux, montre les 10 flux qui ont apporté le plus d'articles reçus en 30 jours, du plus au moins, puis par titre à égalité.
8. La barre de chaque flux se partage entre lus et non lus, avec leurs nombres (« 12 lus sur 40 »). Le nom du flux mène à sa page.
9. Un flux sans article reçu en 30 jours n'y figure pas. Un lecteur qui suit moins de 10 flux actifs en voit moins de 10. Sans aucun article reçu, le bloc le dit au lieu d'un graphique vide.

**Les flux silencieux**

10. Un flux est silencieux quand sa dernière lecture a réussi et que son article le plus récent a paru il y a plus de 3 mois. Un flux qui n'a jamais publié d'article devient silencieux 3 mois après sa première lecture réussie. Un flux en échec n'est jamais silencieux : la pastille « En échec » le montre déjà.
11. La date d'un article est celle que montrent les statistiques du flux, la même pour tous ses lecteurs. Une date d'avant 1991 ne compte pas.
12. Sur la ligne d'un flux silencieux, « Aucun article depuis le <date> » s'affiche, ou « Aucun article » pour un flux qui n'a jamais publié.
13. Le filtre de « Abonnements » gagne une pastille « Silencieux (N) », après « En échec (N) ». Elle n'apparaît que si N est supérieur à zéro, même sans catégorie, et ne montre que les flux silencieux.

**Fraîcheur et attente**

14. Les nombres valent pour le moment de l'ouverture de la page.
15. La vue d'ensemble ne retarde pas l'affichage de la liste des abonnements : la liste s'affiche aussi vite qu'avant, même pour un lecteur qui suit des centaines de flux.

## Critères d'acceptation

- [x] Un lecteur qui suit 12 flux, dont 3 privés, voit « 12 flux (9 publics, 3 privés) » dans la ligne de totaux, avec ses non-lus et ses articles reçus en 30 jours.
- [x] Le nombre de non-lus de la ligne de totaux est celui de « Articles » dans le menu.
- [x] Un article reçu par deux flux suivis compte une fois dans les articles reçus de la ligne de totaux, et une fois dans la barre de chacun des deux flux.
- [x] Les articles parus avant l'abonnement à un flux ne comptent ni dans les totaux ni dans sa barre.
- [x] « Vue d'ensemble » est replié à l'ouverture. Déplié, il montre au plus 10 flux, du plus au moins d'articles reçus en 30 jours, chacun avec « N lus sur M » et une barre partagée entre lus et non lus.
- [x] Marquer une page comme lue augmente la part lue des flux concernés à l'ouverture suivante.
- [x] Un flux dont la dernière lecture a réussi et dont le dernier article a 4 mois compte dans « Silencieux (N) » et sa ligne dit « Aucun article depuis le … ».
- [x] Un flux dont le dernier article a 2 mois n'est pas silencieux. Un flux en échec n'est jamais silencieux.
- [x] Un lecteur sans catégorie, avec un flux silencieux, voit « Tous » et « Silencieux (1) » ; la pastille ne montre que ce flux.
- [x] Les nombres de flux en échec et silencieux de la ligne de totaux mènent à leur pastille.
- [x] Après un changement d'adresse, les articles de l'ancienne adresse comptent sous le nouveau flux.
- [ ] Sur un compte de 650 flux, la liste des abonnements s'affiche aussi vite qu'avant la livraison.
- [x] La ligne de totaux, « Vue d'ensemble » et « Silencieux (N) » existent en français et en anglais, et se lisent sur téléphone et dans le thème sombre.

## Hors scope

- **Nouvelle adresse des flux en échec et pastille « En échec (N) »** : story 017.
- **Lus et reçus sur chaque ligne de la liste** : seuls les 10 flux de « Vue d'ensemble » les montrent.
- **Autres périodes que 30 jours**, et évolution dans le temps : pas de choix de période, pas d'historique des nombres.
- **Lu ouvert et lu marqué** : RssBase ne distingue pas un article ouvert d'un article marqué lu (règle 2).
- **Tri de la liste des abonnements** par nombre d'articles ou par part lue : la liste garde son ordre.
- **Statistiques pour l'administration** : le tableau de bord de l'administration a déjà les siennes.
- **Mise à jour en direct** des nombres pendant « Actualiser » (règle 14).

## Impacts transverses

- **Traduction / langues** : oui. La ligne de totaux et ses pluriels, « Vue d'ensemble », « N lus sur M », le message d'un bloc sans article reçu, « Silencieux (N) », « Aucun article depuis le … » et « Aucun article », en français et en anglais. Le glossaire gagne la vue d'ensemble et les flux silencieux à l'entrée « Abonnement ».
- **Droits d'accès** : inchangés.
- **Cloisonnement des données** : les nombres d'un lecteur ne viennent que de ses abonnements et de ses lectures, et ne se montrent qu'à lui. Le silence d'un flux est un fait du flux, le même pour tous ses lecteurs.
- **Apparence / déclinaisons** : la ligne de totaux, le graphique et la pastille, sur les deux sites, sur écran large comme sur téléphone, dans le thème sombre.
- **Exposition à des tiers** : non. Rien n'est écrit dans le compte.
- **Emails / notifications** : non.
- **Données existantes** : oui. Les nombres se calculent sur les articles et l'état de lecture déjà gardés, dès la livraison.
- **Comportement par défaut** : visible pour tous, sans réglage.

## Questions ouvertes

- **Coût sur une longue liste** : les nombres par flux sur 30 jours lisent l'état de lecture de tous les flux du lecteur à chaque ouverture de « Abonnements ». Options : (a) les calculer à l'ouverture, si la mesure sur une base à l'échelle de la production (~650 flux, des centaines de milliers d'articles) le permet ; (b) afficher la vue d'ensemble après la liste, chargée à part ; (c) des compteurs tenus à jour à chaque lecture. Recommandé : (a) si la mesure le permet, (b) sinon ; (c) seulement si les deux échouent. Délégué au plan, avec la mesure. → tranché au plan : les totaux à l'ouverture, hors de la liste, et le graphique chargé seulement à l'ouverture de « Vue d'ensemble » ; mesure sur une base générée, avec des seuils.
- **Première lecture réussie** : la règle 10 compte 3 mois depuis la première lecture réussie d'un flux sans article, une date que RssBase ne garde pas. Options : (a) la garder désormais ; (b) prendre le premier jour lu de l'historique des lectures, qui ne remonte qu'au 7 décembre 2026. Recommandé : (b), un flux sans article depuis cette date est silencieux en mars 2027 de toute façon. Délégué au plan. → tranché au plan : (b).

---

## Annexe — Pistes pour le plan

- Articles reçus par le lecteur : `account_article` (une ligne par clé d'article et par compte, `unread`, `read_at`, `published_at` de la copie montrée, `copy_feeds` pour les copies par flux, story 016), joint à `account_feed` comme les listes. Les comptes par flux de « Abonnements » lisent déjà `copy_feeds` (règle 4).
- Index existants : partiels (`unread = 1`, `read_at IS NOT NULL`) ; aucun ne couvre « reçus en 30 jours, lus ou non » par compte et date. EXPLAIN avant et après, sur une base générée à l'échelle de la production, comme pour les comptes de la story 016 (8,3 s ramenées à 12 ms par l'ordre des jointures).
- Dernier article d'un flux : `feed_day` (articles par jour en UTC, le même pour tous les lecteurs), `MAX(day)` par flux, ou une colonne sur `feed` tenue par `ArticleRepository::record`. Les dates d'avant 1991 sont déjà écartées par les statistiques.
- `FeedList` est un Live Component rendu de nouveau à chaque action (se désabonner, visibilité) et à chaque message Mercure : la vue d'ensemble ne doit pas se recalculer à chaque rendu. Un composant à part, ou `defer`/`lazy` de Live Components, répond aussi à la règle 15.
- Le graphique suit la méthode du skill dataviz, comme les cartes de `/admin` : barres empilées lus / non lus, couleurs pour les deux thèmes.
- Pastille : même mécanisme que « En échec (N) » de la story 017.
