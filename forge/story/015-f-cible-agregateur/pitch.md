# Les flux de la catégorie « aggregator » mènent aux articles qu'ils relaient

> **But** : figer l'intention métier de la catégorie « aggregator » : quand un flux donne à ses articles l'adresse de sa propre page, ce que le lecteur qui l'a rangé dans cette catégorie voit à la place, et ce qui ne change pas.
> **Registre** : fonctionnel
> **Story** : `forge/story/015-f-cible-agregateur/`
> **Amont** : aucun

Un lecteur range dans sa catégorie « aggregator » un flux qui relaie les articles d'autres sites. Quand l'adresse d'un article de ce flux reste sur le site du flux, RssBase prend à la place le premier lien du contenu qui mène vers un autre site. La ligne de l'article nomme ce site, avec son icône, et « Original » ouvre l'article relayé.

## Contexte

Un article a aujourd'hui une seule adresse : celle que lui donne son flux. Quand elle mène hors du site du flux, comme chez Hacker News, sa ligne nomme ce site, avec son icône, et « Original » l'ouvre. Certains agrégateurs donnent au contraire à chaque article l'adresse de leur propre page, et l'article relayé n'est que dans le contenu. Par exemple, le canal Telegram « Important Dev News », lu par `https://tg.i-c-a.su/rss/important_stories_alert_hacknews`, relaie les articles de Hacker News qui passent 600 points. Chacune de ses entrées a pour adresse le post Telegram (`t.me/important_stories_alert_hacknews/5759`), et son contenu cite l'article (`https://blog.cloudflare.com/1111-withdrawal-from-belgium/`), avec un aperçu. Un flux Reddit fait de même avec ses fils.

La ligne montre alors l'icône du canal et le chemin du post, la même pour tous les articles. Le lecteur trie sa liste sans savoir de quel site vient chaque article. « Original » ouvre le post Telegram, qui répète le contenu déjà lu dans RssBase. Pour lire l'article relayé, il faut ouvrir la page de l'article dans RssBase, puis le lien de son contenu. Ces flux se lisent ainsi moins bien dans RssBase que dans un lecteur qui suit le lien.

## Alignement vision

- **Problème adressé** : indirectement. La portabilité n'en dépend pas, mais RssBase doit remplacer FreshRSS ou Miniflux au quotidien (horizon 3-6 mois). Un agrégateur qui se lit en deux temps pousse à rouvrir l'ancien lecteur (signal d'arrêt).
- **Audience servie** : l'utilisateur principal, dans sa lecture quotidienne (P4), pour les flux qui relaient d'autres sites.
- **Principes respectés** :
  - Principe 1 : rien de nouveau n'est gardé pour le lecteur hors de son compte. Le déclencheur est une catégorie, déjà écrite dans son compte.
  - Principe 3 : rien de nouveau n'est publié. La catégorie d'un abonnement public est déjà lisible par tous, celle d'un abonnement privé reste privée.
  - Principe 4 : l'ordre des articles ne change pas.
- **Hypothèse testée** : aucune.
- **Impact North Star** : neutre. Le lexicon ne change pas, et une autre application n'y voit qu'une catégorie.

## Utilisateurs concernés

- **Lecteur qui range un flux dans « aggregator »** : les lignes des articles de ce flux nomment le site de l'article relayé, et « Original » l'ouvre. La page de l'article garde un lien vers la page de l'agrégateur.
- **Autres lecteurs du même flux** : aucun changement, tant qu'ils ne le rangent pas eux-mêmes dans « aggregator ».
- **Lecteur sans cette catégorie** : aucun changement.
- **Administrateur** : aucun changement.
- **Autre application de l'Atmosphere** : aucun changement. Elle lit la catégorie comme n'importe quelle autre.

## User Stories

- En tant que **lecteur d'un agrégateur**, je veux que la ligne d'un article nomme le site de l'article relayé, avec son icône, afin de choisir quoi lire sans ouvrir chaque article.
- En tant que **lecteur d'un agrégateur**, je veux que « Original » ouvre l'article relayé, et le marque lu, afin de le lire en un clic depuis la liste.
- En tant que **lecteur d'un agrégateur**, je veux garder depuis la page de l'article un lien vers la page de l'agrégateur afin de retrouver la discussion, comme un fil Reddit.
- En tant que **lecteur**, je veux décider moi-même quels flux sont des agrégateurs, en les rangeant dans une catégorie, afin qu'un blog qui cite un lien ne voie jamais son adresse remplacée.
- En tant que **lecteur d'un flux qu'un autre lecteur range dans « aggregator »**, je ne veux PAS que son choix change mes lignes.

## Règles métier

**Le déclencheur**

1. Un flux est un agrégateur pour un lecteur quand ce lecteur l'a rangé dans une catégorie nommée « aggregator ». Comme pour toute catégorie, la casse ne compte pas : « Aggregator » vaut « aggregator ». Aucun autre nom ne compte, ni « aggregators » ni « Agrégateurs ».
2. La règle vaut pour un abonnement public comme pour un abonnement privé.
3. Le choix d'un lecteur ne change rien pour les autres lecteurs du même flux.

**La cible**

4. Seul un article dont l'adresse reste sur le site du flux, ou qui n'a pas d'adresse, cherche sa cible. Un article dont l'adresse mène déjà ailleurs garde son adresse, comme aujourd'hui.
5. La cible est le premier lien du contenu de l'article, dans l'ordre du texte, qui mène vers un autre site que celui du flux par une adresse web (http ou https). Comme pour la ligne aujourd'hui, un « www. » devant le nom ne fait pas un autre site.
6. Un lien vers le site du flux est sauté, y compris un lien relatif, qui mène au site du flux : le lien « 1.1.1.1 » que Telegram tire du texte « Cloudflare's forced withdrawal of 1.1.1.1 » ne compte pas. Un lien qui n'est pas une adresse web est sauté aussi.
7. Sans lien vers un autre site, l'article garde son adresse.
8. La règle est la même pour tous les agrégateurs. Un post texte Reddit qui cite un lien dans son texte mène à ce lien.

**Ce que la cible change, pour ce lecteur**

9. La ligne de l'article nomme le site de la cible, avec son icône, puis le chemin de la cible, comme la ligne d'un article dont l'adresse mène déjà ailleurs. Partout où la ligne s'affiche : « Articles », la liste d'une catégorie, la page du flux, « Historique », « Favoris », « À lire plus tard ».
10. « Original » sur la ligne et « Lire l'original » sur la page de l'article ouvrent la cible dans un nouvel onglet et marquent l'article lu.
11. La page de l'article garde un lien discret vers la page de l'entrée, qui nomme son site : « Voir sur t.me » (View on t.me). Chez Reddit, c'est le fil de discussion. Une entrée sans adresse n'a pas ce lien.
12. Le contenu de l'article ne change pas.
13. « Récupérer l'article complet » et les rubriques des statistiques du flux restent sur l'adresse que le flux donne, pour tous ses lecteurs.

**Quand ça s'applique**

14. Ranger un flux dans « aggregator » change tous ses articles, déjà reçus compris, dès l'affichage suivant. Retirer le flux de la catégorie, ou renommer la catégorie, rend à chaque article l'adresse que le flux lui donne.
15. L'interface ne signale pas ce comportement. Le glossaire le décrit à l'entrée « Catégorie ».

## Critères d'acceptation

- [x] Un flux construit comme celui de l'exemple, rangé dans « aggregator », montre sur ses lignes le site de l'article relayé et son icône (`blog.cloudflare.com`, `hyperknot.com`…) au lieu de `t.me`.
- [x] Sur ces articles, « Original » sur la ligne et « Lire l'original » sur la page ouvrent l'article relayé et marquent l'article lu.
- [x] La page d'un de ces articles montre « Voir sur t.me », qui ouvre le post de l'entrée.
- [x] Dans la première entrée de l'exemple, le lien relatif « 1.1.1.1 » est sauté : la cible est `blog.cloudflare.com`.
- [x] Un article dont le contenu ne mène vers aucun autre site garde son adresse et sa ligne d'aujourd'hui.
- [x] Un article dont l'adresse mène déjà hors du site du flux garde son adresse, même quand son contenu cite un autre site.
- [x] Un autre compte qui suit le même flux sans la catégorie voit ses lignes inchangées.
- [x] Une catégorie « Aggregator » donne le même résultat ; « Agrégateurs » et « aggregators » ne changent rien.
- [x] Les articles reçus avant que le flux entre dans la catégorie changent aussi, et le retirer de la catégorie les remet comme avant.
- [x] Un abonnement privé rangé dans « aggregator » donne le même résultat qu'un abonnement public.
- [x] « Récupérer l'article complet » et les rubriques des statistiques restent sur l'adresse que le flux donne.
- [x] « Voir sur … » existe en français et en anglais, et le glossaire décrit la catégorie « aggregator ».

## Hors scope

- **Détection automatique des agrégateurs** : sans la catégorie, rien ne change.
- **Autres noms de catégorie** : ni pluriel, ni nom français, ni nom au choix du lecteur.
- **Réglage partagé du flux** : le choix reste celui de chaque lecteur.
- **Marqueurs propres à un agrégateur**, comme le `[link]` de Reddit : la règle du premier lien vers un autre site vaut pour tous (règle 8).
- **Article complet, analyse des articles et rubriques sur la cible** : ils sont partagés par tous les lecteurs du flux et gardent l'adresse que le flux donne.
- **Nettoyage des titres** : le préfixe « [Media] » et le « : » final des titres du canal Telegram restent.
- **Discussion d'origine** : le lien vers la discussion de Hacker News, que le canal ne donne pas.
- **Indice dans l'interface** : seul le glossaire décrit la catégorie.

## Impacts transverses

- **Traduction / langues** : oui. « Voir sur {site} » (View on {site}) est à traduire en français et en anglais. Le nom « aggregator » ne se traduit pas : c'est le même sur les deux sites. Le glossaire gagne la description de la catégorie.
- **Droits d'accès** : inchangés.
- **Cloisonnement des données** : la cible ne vaut que pour le lecteur qui a la catégorie. Rien ne montre aux autres lecteurs du flux qu'il l'a.
- **Apparence / déclinaisons** : la ligne reprend l'affichage d'un article dont l'adresse mène ailleurs, sur les deux sites, sur écran large comme sur téléphone, dans le thème sombre. Le lien « Voir sur … » de la page de l'article suit la même règle.
- **Exposition à des tiers** : non. Rien de nouveau n'est écrit dans le compte, et le lexicon ne change pas.
- **Emails / notifications** : non.
- **Données existantes** : aucune reprise côté lecteur. Les articles déjà reçus changent dès que le flux entre dans la catégorie (règle 14).
- **Comportement par défaut** : sans la catégorie, rien ne change.

## Questions ouvertes

- **Articles d'une ancienne adresse** : après un changement d'adresse, les articles de l'ancien flux s'affichent sous le nouveau. Le site du flux de la règle 4 est-il celui de l'ancien flux ou celui du nouveau ? Options : (a) celui de l'ancien flux, (b) celui du nouveau. Recommandé : (a), l'adresse de ces articles vient de l'ancien flux. Délégué au plan. → tranché : (a), la cible se calcule à la lecture de l'ancien flux, contre son site.

---

## Annexe — Pistes pour le plan

- Condition et notion de site : `LinkedSite::of($url, $feedSite)` renvoie déjà `null` quand l'adresse reste sur le site du flux (`www.` ignoré), et `LinkedSite::web()` écarte ce qui n'est pas http ou https. `$feedSite` = `feed.site_url`, à défaut l'adresse du flux.
- La ligne lit `ArticleLine::url` et `ArticleLine::linkedSite()` (`templates/article/_line.html.twig:35-43`), la page de l'article `templates/article/show.html.twig:43`, et `/articles/{id}/original` redirige vers `line->url` (`ArticleController.php:75`). Une cible par lecteur demande que la ligne sache si son compte a la catégorie : `account_feed_category`, que les listes joignent déjà pour la barre des catégories, avec la comparaison sans casse que les catégories font déjà (« Sport » et « sport »).
- Où trouver la cible : (a) à la lecture du flux, une fois pour tous, dans une colonne de `article` remplie pour chaque article dont l'adresse reste sur le site du flux, avec un rattrapage des articles déjà reçus depuis `ArticleBodies` (la règle 14 l'exige) ; la ligne ne l'utilise que pour un compte qui a la catégorie. (b) à l'affichage, en lisant le contenu des 50 lignes dans les fichiers SQLite par flux. Piste : (a), les listes ne lisent aucun contenu aujourd'hui.
- Liens du contenu : `ContentDom` (`App\Article\Content`) pour parcourir les liens du contenu, et la résolution des liens relatifs sur la base de l'entrée (`WebAddress::resolve`).
- Icône du site de la cible : `ArticleRecorder::findLinkedSiteIcons` met en file `FindSiteIcon` pour l'adresse de l'entrée seulement ; la cible en a besoin aussi, et le rattrapage aussi.
- `ArticleSections`, `FullTextFetcher` et l'analyse gardent l'adresse de l'entrée : rien à y toucher.
- EXPLAIN des requêtes des listes avec la jointure sur la catégorie, sur une base représentative.
