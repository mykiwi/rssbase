# Report — Lire les articles de ses flux par ordre chronologique dans RssBase

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/005-f-lecture-chronologique/`
> **Amont** : `pitch.md` · `plan.md` · `review.md`

## Synthèse

- **Écarts** : 12 — 9 réalignés dans `plan.md`, 3 laissés tels quels.
- **Critères** : 31 / 35 atteints, cochés dans `pitch.md` ; 9 / 9 critères de sortie cochés dans `plan.md`.
- **Non livré** : aucun élément ; 4 critères livrés mais non prouvés par un test.
- **Dette** : 9 items, dont 0 critique.

Les écarts viennent surtout des seuils de Mago, qui ont découpé les classes prévues, et de la review, qui a ajouté `feed.requested_at` pour que la page n'attende que les lectures demandées. Restent ouverts deux importants arbitrés (analyse HTML à chaque relecture, parallélisme du relais d'images) et des tests à second compte.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| Schedule et `RefreshDueFeeds` à l'étape 1 | Livrés à l'étape 6, avec leur handler | Un message planifié sans handler échoue chaque minute (implem) | — |
| Requête de liste (a), index `(feed_id, published_at, article_id)` et jointure | Option (c) : 51 premiers par flux puis fusion, sans index de plus | Mesurée à 2,4 ms contre 47 ms pour (a) ; (b) parcourt toute la table pour un petit compte et ajoute un index (implem) | `plan.md` §Mécanismes mobilisés, §Questions ouvertes |
| Généralisation de `PendingImport` | `App\Mercure\AccountListening` lu en session à chaque rendu, contrôleur `account-listener`, fin d'écoute par un rendu sans le contrôleur et dernier rendu en fin de fenêtre | Implem, puis review [BUG] « Articles » restait en attente après la connexion | `plan.md` §Mécanismes mobilisés |
| Attente des lectures dérivée des dates de lecture | `feed.requested_at`, posé atomiquement à la demande, effacé en SQL à la fin | Review [BUG] attente sans fin, [PERF] lectures remises en file à chaque rendu ; l'entité chargée par une lecture peut porter une valeur périmée | `plan.md` §Modèle de données, §Mécanismes mobilisés, §Périmètre |
| Liaison d'`ARTICLES_DIR` dans `services.yaml`, entrée dans `.env.test`, cible du `Makefile` | `#[Autowire(env:)]`, une valeur dans `.env` qui nomme l'environnement, dossier créé à la première écriture | Plus simple, rien à ajouter ailleurs (implem) | `plan.md` §Périmètre |
| `ArticleContentTest` unitaire | Test d'intégration | Le nettoyeur est configuré en YAML (implem) | `plan.md` §Périmètre |
| Relais signé sur l'adresse complète | Chemin relatif signé, expiration de 5 semaines arrondie à la semaine | Le nettoyeur refuse une image absolue de RssBase ; `UriSigner` 8.2 exige une expiration, l'adresse stable une semaine garde le cache du navigateur (implem) | — |
| Relais d'images borné à 10 s | 4 s | Review [SECU] le relais peut occuper tous les workers (arbitré : durée seule) | `plan.md` §Mécanismes mobilisés |
| Étape 10 non commitable seule | Commitée seule, images retirées du contenu jusqu'au relais | Aucun site tiers contacté entre les deux commits (implem) | — |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Critère « un article qui a disparu du flux reste dans la liste » | Livré (aucune suppression d'article), non prouvé par un test | Dette n°6 |
| Critère « un abonné tardif voit les articles déjà récupérés » | Livré (articles partagés par flux), testé avec un seul compte | Dette n°5 |
| Critère « un second lecteur voit l'article complet » | Livré (état partagé), testé avec un seul compte | Dette n°5 |
| Critère « le navigateur ne contacte aucun autre site que RssBase » | Tenu par le code de la story ; `site.html.twig` charge encore la police depuis `fonts.bunny.net`, antérieur à la story | Dette n°7 |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| Classes découpées : `RssItem`, `AtomEntry`, `EntryNode`, `FeedReader`, `ArticleRecorder`, `EntryRow`, `Content\ContentDom`, `Content\VideoPlayers`, `FullArticles`, `AccountHub`… | Seuils de complexité, de paramètres et de méthodes de Mago (implem) | `plan.md` §Périmètre |
| `SiteIcon`, `FeedIcon` (composant), `feeds/show.html.twig` | Icône annoncée par le site, page d'un flux | `plan.md` §Périmètre |
| Relance du worker dans `castor start` après un plantage ou une modification de `src/`/`config/` | Un worker mort laissait les lectures et les articles complets en file sans qu'on le voie (session de test) | `plan.md` §Périmètre |
| `memory_limit` des tests à 512 Mio | La suite `default` dépassait 128 Mio (implem) | — |
| Remise à zéro de la lecture en début de test e2e | Un article laissé par un autre test faisait dépenser deux fois un jeton de rafraîchissement à usage unique (implem) | — |

## Dette technique identifiée

1. **[PERF] Chaque relecture analyse le HTML des 200 entrées, même inchangées** — `app/src/Feed/Refresh/EntryRow.php:36-38`, `app/src/Repository/ArticleRepository.php` — le temps de lecture et le titre de repli parsent jusqu'à 1 Mio par entrée à chaque relecture non 304, puis 200 upserts sans effet. Action : ne calculer le texte que pour les entrées nouvelles ou dont l'empreinte change. (Réserve arbitrée de la review.)
2. **[SECU] Le relais d'images peut occuper tous les workers de FrankenPHP** — `app/src/Controller/ImageController.php:80-96` — durée bornée à 4 s, nombre de relais simultanés non borné ; même forme, plus petite, que `feed_lookups` et les avatars. Action : borner le parallélisme. (Réserve arbitrée de la review.)
3. **[SECU] Le premier abonné fixe le schéma http d'un flux pour tous** — `app/src/Repository/FeedRepository.php:41` — la clé ignore le schéma ; passer l'adresse en https quand un abonné la donne en https.
4. **[STYLE] Getters d'entités sans appelant** — `app/src/Entity/Article.php`, `AccountFeed.php`, `Feed.php` — les lignes sont lues et écrites en SQL ; Mago signale une propriété écrite jamais lue si on les retire, à arbitrer.
5. **[TEST] Critères à second compte non prouvés** — `app/tests/Integration/Repository/ArticleRepositoryTest.php`, `app/tests/Functional/FullArticleTest.php:39` — « un abonné tardif voit les articles déjà récupérés » et « un second lecteur voit l'article complet » sont testés avec un seul compte ; ajouter un second DID.
6. **Test de l'article disparu du flux** — `app/tests/Integration/Feed/RefreshFeedHandlerTest.php` — prouver qu'une relecture sans un article le laisse dans la liste.
7. **Police chargée depuis `fonts.bunny.net`** — `app/templates/site.html.twig` — antérieure à la story ; la servir par AssetMapper pour tenir le critère « aucun autre site ». `ArticlesBrowserTest` l'excepte en attendant.
8. **`castor stop` attend sans fin les connexions des onglets** — `infra/frankenphp/Caddyfile` — antérieur à la story ; ajouter un `grace_period`.
9. **Une nouvelle migration n'atteint pas les bases de test ni de dev par `make`** — `app/Makefile` — antérieur à la story : chaque écriture rajeunit le fichier de base, qui paraît plus récent que la migration. Migrer à la main (`castor migrate`) en attendant.

## Leçons apprises

- **Les transports `sync://` cachent les états d'attente** : les tests lisent et annoncent avant que la page ne s'affiche, si bien que les deux bloquants de la review (attente sans fin, import invisible) passaient au vert. Un test d'attente doit poser l'état « demandé, pas fini » sans consommer le message.
- **Un état partagé entre le worker et les pages ne passe pas par l'entité** : la carte d'identité de Doctrine garde une valeur périmée et le flush n'écrit pas un champ qui « ne change pas » ; `feed.requested_at` est écrit en SQL des deux côtés.
- **Les seuils de Mago dessinent les classes** : 5 paramètres, 10 méthodes, 10 propriétés et la complexité de classe imposent le découpage dès le plan ; un plan qui liste une classe par rôle sous-estime le nombre de fichiers.
- **Un worker de dev garde son code** : modifier `src/` sous un `castor start` en marche a tué le worker sans trace ; la relance automatique est désormais dans `castor.php`.
