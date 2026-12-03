# Review — Marquer lus les articles d'une page et retrouver ses articles lus dans l'historique

> **But** : juger le diff au regard de l'intention — dire si on commite, et ce qui bloque.
> **Registre** : technique
> **Story** : `forge/story/008-f-marquer-lu/`
> **Amont** : `plan.md` · `pitch.md`
> **Diff examiné** : branche `feat/marquer-lu` contre `main`, 62 fichiers, environ 3 300 lignes ajoutées, dont 37 fichiers de `app/src` et `app/templates` ; relu deux fois, dont une par un relecteur indépendant sans les conclusions de l'auteur.

## Synthèse

- **Bloquants restants** : 0 / 0
- **Importants restants** : 0 / 1
- **Mineurs restants** : 0 / 7
- **Statut** : **PRÊT À COMMITER**

Tous les findings sont résolus, un par un, chacun dans un commit avec son test, et `CI=1 castor qa` est vert (575 tests, 16 e2e). Restent les vérifications de déploiement de « Hors review ». Prochaine étape : `/forge:sync`, puis `/forge:commit`.

## Bloquants

_(aucun)_

## Importants

- [x] **[BUG] Après la mise en service, `feed.entry_count` reste nul pour un flux qui répond 304 : un nouvel abonné ou un compte de retour n'y reçoit aucun non-lu** — `app/src/Migrations/Version20261202235117.php:24`, `app/src/Entity/Feed.php:180` — La migration ajoute la colonne à NULL, et seule une lecture avec un document la remplit ; une réponse 304 la garde. Tant qu'un flux stocke `ETag` ou `Last-Modified` et ne publie rien, `UnreadArticleRepository::addRecentOf` compare `position <= NULL` et ne crée rien : les règles 3, 4 et 16 du pitch et le critère « S'abonner à un flux déjà suivi… » échouent. Les tests ne le voient pas, car `AddsArticles` remplit `entry_count`. Corrigé (`c51e526`) : la migration compte les articles de chaque flux, comme tous démarrent non lus, et vide ses validateurs ; la lecture suivante recompte ses entrées. Vérifié sur une copie de la base : `entry_count` rempli, validateurs vides.

## Mineurs

- [x] **[ROBUSTESSE] `entry_count` est écrit après la transaction des articles : un abonnement qui tombe entre les deux ne reçoit aucun non-lu** — `app/src/Feed/Refresh/RefreshFeedHandler.php:35` — `ArticleRecorder::record` valide les articles, puis `FeedRepository::save` écrit `entry_count`. Un compte qui entre dans l'index entre les deux n'a ni arrivée ni article récent. Corrigé (`b259b16`) : `ArticleRepository::record` l'écrit dans sa transaction, et l'entité ne l'écrit plus ; le test échouait avant (`null` au lieu de 3).
- [x] **[UX] « Marquer la page comme lue » sur une page atteinte par « Plus récents » montre la page d'avant, et un second onglet périmé laisse une page vide** — `app/src/Twig/Components/MarksPagesRead.php:51` — Avec `after`, le même curseur montre ensuite les 50 non-lus plus récents, pas ceux qui suivaient (règle 7). Quand rien n'a bougé, le retour anticipé saute le retour à la première page. Corrigé (`7927f94`) : deux tests, qui échouaient avant (« Article 149 » au lieu de « Article 49 », une page vide au lieu de 50 lignes).
- [x] **[ROBUSTESSE] `markPage` accepte une liste d'identifiants sans limite** — `app/src/Twig/Components/MarksPagesRead.php:54` — Au-delà de la limite de variables de SQLite, l'action échoue en erreur 500 ; seul le compte qui l'envoie en pâtit. Corrigé (`7927f94`) : 50 identifiants au plus ; le test échouait avant (60 marqués).
- [x] **[MIGRATION] La migration de mise en service ne peut pas être rejouée** — `app/src/Migrations/Version20261202235117.php:24` — `down()` ne fait rien et `up()` insère sans `ON CONFLICT` : descendre d'une version puis remonter échoue sur `uniq_unread_article_account_article`. Corrigé (`c51e526`) : `ON CONFLICT DO NOTHING`, et le compte des flux ne touche que les `entry_count` nuls. Vérifié en descendant d'une version puis en remontant sur une copie de la base.
- [x] **[TEST] La pagination de l'historique et l'ordre d'une page marquée d'un coup ne sont pas testés** — `app/tests/Functional/HistoryTest.php` — Le plan annonce « pages de 50 » et l'ordre `(read_at, published_at)` (règle 12). Ajouté (`d926aba`) : 60 articles lus d'un coup, pages de 50, ordre des dates, aller et retour.
- [x] **[TEST] Une assertion dépend de l'ordre des lignes de `RETURNING`, que SQLite ne garantit pas** — `app/tests/Integration/Article/ReadStateTest.php:66` — Corrigé (`d926aba`) : `assertEqualsCanonicalizing`.
- [x] **[A11Y] Le nom accessible de « Articles » peut coller le libellé et le compte** — `app/templates/components/UnreadCount.html.twig:7` — Le texte masqué suit « Articles » sans espace ; selon le navigateur, le lecteur d'écran entend « Articles6 articles non lus ». Non reproduit : Chromium calcule « Articles 2 unread articles ». Le template ne change pas ; une assertion sur ce nom garde le comportement (`d385093`).

## Points positifs

- **Le modèle tient les volumes** : toutes les lectures passent par un index, mesurées sur 400 000 articles et consignées dans le plan, et le compte par flux est passé de 160 ms à 4 ms après mesure.
- **Le cloisonnement est structurel** : chaque requête part du DID de la session, et un identifiant envoyé par le navigateur ne déplace que les lignes du compte.
- **Aucun article dans les deux tables** : `addRecentOf` exclut les lus, `open` supprime la ligne non lue, et les arrivées sont des identifiants neufs.
- **Les props de Live qui portent un état sont signées** (`marked`, `feed`, `before`, `after`), et la redirection de « Original » ne lit son adresse qu'en base.
- **Les règles du pitch ont chacune un test**, jusqu'au navigateur pour le badge qui suit le marquage sans rechargement.

## Hors review (à vérifier en environnement réel)

- **Durée de la migration de mise en service** : 540 000 lignes non lues en 12,7 s sur la copie de mesure, au démarrage du conteneur. Relever avant le déploiement le nombre d'abonnements × articles par flux de la production : `bin/console dbal:run-sql 'SELECT COUNT(*) FROM account_feed JOIN article ON article.feed_id = account_feed.feed_id' --env=prod`.
- **Première lecture après la mise en service** : sans validateurs, chaque flux est relu en entier une fois. À surveiller dans Ember ou les journaux du worker pendant l'heure qui suit.
