# Plan technique — Un flux qui ne répond plus propose sa nouvelle adresse, sans jamais la changer seul

> **But** : figer le comment de la recherche d'une nouvelle adresse, de son affichage, de « Ignorer », de la pastille « En échec » et de la fusion de deux abonnements.
> **Registre** : technique
> **Story** : `forge/story/017-f-nouvelle-adresse-flux/`
> **Amont** : `pitch.md`

## Approche retenue

La recherche part d'une lecture qui échoue. Après `Feed::failed`, `ReadingResult::apply` envoie un message `SearchFeedAddress` sur le transport `feeds` quand le flux la demande (`Feed::needsAddressSearch`) : une panne qui dure depuis 3 jours (`failing_since`), et aucune recherche dans les 7 derniers jours (`address_searched_at`). C'est le modèle de `FindFeedIcon`, que `ArticleRecorder` envoie après une lecture. Seuls les flux d'un compte revenu dans les 30 jours sont relus (`RefreshDueFeedsHandler`), donc seuls ceux-là sont cherchés (règle 4 du pitch). Le handler recharge le flux et vérifie de nouveau que la recherche est due, si bien que deux lectures rapprochées ne lancent qu'une seule recherche.

Le service `AddressSearch` lit en deux vagues par `FeedFetcher::fetchEach`, sur `feed.client`, avec 15 s par document :
1. **Première vague :** la page du site, la racine de son hôte et celle de l'hôte du flux, puis les chemins `/feed`, `/rss.xml`, `/atom.xml` et `/index.xml` sur l'hôte du site, ou du flux à défaut.
2. **Seconde vague :** les flux que ces pages annoncent (`FeedPage::candidates`) et qui n'ont pas encore été lus, 8 au plus. La recherche lit 12 documents au plus en tout.

Un flux lu est candidat s'il se lit (`FeedDocument::read`), s'il est annoncé par une page lue, ou sinon sur le site du flux ou là où les pages du site redirigent (`LinkedSite::nameOf`), et s'il n'est aucune des adresses du flux en échec, celle de ses abonnements comprise (`Candidates`). Il est retenu s'il porte un signe de parenté (`Kinship`) :
- un recoupement d'adresses d'articles, compté par une requête sur `article.address_key` (`App\Repository\SharedArticles`) à partir de `ArticleAddress::keyOf`, sans les entrées dont l'adresse a un fragment, comme les commentaires ;
- ou le même titre, plié.

Un flux qui n'a jamais répondu (`last_succeeded_at` nul) accepte le seul flux que la racine annonce, le flux en échec compté. Les candidats se classent par recoupement, puis par titre, puis par ordre d'annonce. Les adresses de la première vague sont celles de `SiteAddresses`. Le flux garde l'adresse retenue (`suggested_url`) ou rien, et la date de la recherche. `Feed::succeeded` efface les trois colonnes.

`FailingFeed` porte la suggestion et la date de la dernière recherche, que `findFailingFor` et `findFailing` lisent avec l'échec. Un partial commun affiche la suggestion sur la ligne de `FeedList` et sur la page du flux (`FeedStatistics`). « Utiliser » ouvre `feeds_edit_suggestion` (`/feeds/{key}/edit/suggestion`), et le serveur pré-remplit l'adresse depuis le flux, jamais depuis l'URL. « Ignorer » est un contrôleur Stimulus qui garde les refus dans le stockage local du navigateur, par clé du flux et adresse suggérée, et les masque par une feuille de style adoptée par le document. La pastille « En échec (N) » est un `LiveProp(url: true)` de `FeedList`, comme `uncategorized`.

La fusion remplace le refus de `EditAddress::at`. Quand l'adresse mène à un autre flux suivi et lisible dans la session, le formulaire se rend de nouveau en proposition de fusion :
- l'adresse nouvelle ;
- l'union des catégories ;
- la visibilité la plus privée des deux ;
- un champ caché `merge`, qui porte la clé du flux proposé : une adresse changée sur la proposition en reçoit une nouvelle.

Le second « Enregistrer » passe à `SubscriptionMerge`, que le contrôleur appelle à la place de `SubscriptionEdit`, en trois temps :
1. `SubscriptionEdit::save` sur l'abonnement gardé : titre, catégories, visibilité, date la plus ancienne. `VisibilityChange` écrit la nouvelle copie avant de supprimer l'ancienne.
2. `AddressChange::merged` appelle `AccountFeedRows::merged`, qui pose le mémo `moved_feed` et retire l'ancien flux de l'index, sans `addImported` ni `skips_backlog` sur le flux gardé.
3. `AddressChange::merged` supprime les records de l'ancien abonnement, et lève `OldAddressKept` si la suppression échoue.

Un arrêt laisse ainsi deux abonnements, jamais aucun.

### Mécanismes mobilisés

- **Message et handler de Messenger sur `feeds`** (`SearchFeedAddress`, `#[AsMessageHandler]`) : le même chemin que `FindFeedIcon`. Le transport `feeds` passe après `feeds_now`, si bien qu'une recherche ne retarde jamais une lecture qu'un lecteur attend. Le message porte `DisableMonitoringStamp` comme les icônes.
- **`FeedFetcher::fetchEach` et le client `feed.client`** : parallélisme, délai par document (`Deadline`), taille bornée, réseaux privés refusés (règle 2 du pitch), adresses des sites retirées des journaux par `RedactSiteAddress`. Rien de neuf côté HTTP.
- **`FeedPage::candidates` et `FeedDocument::read`** : la découverte et la lecture qu'utilisent déjà « S'abonner » et « Modifier ».
- **`LinkedSite::nameOf` et `ArticleAddress::keyOf`** : la comparaison de sites sans « www. » (story 015) et la clé d'adresse rangée des articles (story 016), déjà indexée (`idx_article_address_key`).
- **Migration Doctrine générée** (`make:migration`), complétée d'un `UPDATE` de reprise dans `up()` pour `failing_since`.
- **Live Component** : `LiveProp(url: true)` pour la pastille, sur le modèle de `$uncategorized`.
- **Contrôleur Stimulus et `localStorage`** pour « Ignorer », avec un message « Annuler » de 8 s sur le modèle de `dismiss_controller.js`.
- **`SubscriptionEdit::apply`, `VisibilityChange`, `MovedFeedRepository::record`** : la fusion réutilise les écritures et le mémo des stories 007 et 010 au lieu de les réécrire.
- **Métriques Sentry** (`\Sentry\traceMetrics()->count`) : `feed.address_search` par `result` (`found`, `none`), et `feed.address_suggestion.used` (`App\Subscription\SuggestionUse`, pour un changement d'adresse comme pour une fusion) quand l'adresse enregistrée est la suggestion du flux. Ce sont les compteurs de la question « Mesure » du pitch.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Un battement quotidien du Scheduler qui choisit les flux à chercher | Il refait en SQL le filtre des comptes revenus en 30 jours, que la lecture qui échoue porte déjà, et ajoute une requête à mesurer. |
| Début de panne déduit de `feed_reading_day` | Précis au jour près seulement, historique depuis le 2026-12-07, et une requête de plus à chaque lecture qui échoue. |
| Une seule borne de 15 s pour toute la recherche | Un site lent coupe la seconde vague : le flux annoncé n'est jamais ouvert. |
| Les documents lus l'un après l'autre | Jusqu'à 3 minutes de worker bloqué pour un site qui ne répond pas. |
| Étendre `AddressChange::move` à une clé déjà suivie | Il garde le record existant tel quel (le `create` échoue, puis `has()` le fait passer), n'en change pas la place, et `AccountFeedRows::moved` pose `skips_backlog` sur la ligne du flux déjà suivi. |
| Proposition de fusion dès le GET de « Utiliser » | Un second chemin à tenir, alors que le POST la produit déjà pour une adresse tapée comme suggérée. |
| L'adresse suggérée passée dans l'URL de « Utiliser » | Un lien forgé pré-remplirait une adresse arbitraire. Le serveur la relit sur le flux. |
| « Ignorer » gardé en base | Une donnée de plus chez RssBase sans export (principe 1). Choix du pitch : le navigateur. |

## Modèle de données

### Modification de `Feed`

`app/src/Entity/Feed.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `failingSince` (`failing_since`) | `DATETIME_IMMUTABLE` | oui | Posé par `failed()` quand il est nul, effacé par `succeeded()`. |
| `suggestedUrl` (`suggested_url`) | `string(2048)` | oui | Adresse du flux proposé, après redirections. Remplacée à chaque recherche (nulle si rien n'est trouvé), effacée par `succeeded()`. |
| `addressSearchedAt` (`address_searched_at`) | `DATETIME_IMMUTABLE` | oui | Date de la dernière recherche, effacée par `succeeded()`. |

Pas d'index : les trois colonnes se lisent sur la ligne du flux, par sa clé ou par la jointure de `findFailingFor`. Contenu public, partagé par les lecteurs du flux, comme `title` et `site_url`.

Reprise dans `up()` : `failing_since` des flux en échec prend `last_succeeded_at`, sinon le premier jour de `feed_reading_day` avec un échec (`unreachable_count + unreadable_count + not_found_count > 0`), sinon l'heure de la migration. Les pannes de plus de 3 jours sont ainsi cherchées dès leur lecture suivante, comme le veut le pitch (Données existantes). `down()` retire les trois colonnes.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Feed/NewAddress/SearchFeedAddress.php` | Message : la clé du flux à chercher. |
| `app/src/Feed/NewAddress/SearchFeedAddressHandler.php` | Recharge le flux, vérifie de nouveau qu'il est dû, lance la recherche, enregistre le résultat et compte `feed.address_search`. |
| `app/src/Feed/NewAddress/AddressSearch.php` | Les deux vagues et le cas du flux jamais lu. |
| `app/src/Feed/NewAddress/SiteAddresses.php` | Les adresses de la première vague. |
| `app/src/Feed/NewAddress/Candidates.php` | Les flux lus qui peuvent remplacer le flux en échec : annoncés, ou sur le site, jamais le flux lui-même. |
| `app/src/Feed/NewAddress/Kinship.php` | Le signe de parenté et le classement des candidats. |
| `app/src/Repository/SharedArticles.php` | Le nombre d'articles d'un flux parmi une liste de clés d'adresse. |
| `app/src/Subscription/SuggestionUse.php` | Le compteur `feed.address_suggestion.used`. |
| `app/src/Subscription/SubscriptionMerge.php` | La fusion : abonnement gardé réécrit, index et mémo, records de l'ancien supprimés. |
| `app/templates/feeds/_failure.html.twig` | Échec, suggestion, « vous la suivez déjà », « aucune autre adresse trouvée », « Utiliser » et « Ignorer », pour la ligne et la page du flux. |
| `app/assets/controllers/ignore_suggestion_controller.js` | Masque les suggestions refusées dans ce navigateur, message « Annuler » de 8 s, masquage qui survit aux rendus de Live. |
| `app/src/Migrations/Version<date>.php` | Les trois colonnes de `feed` et la reprise de `failing_since` (générée, puis complétée). |
| `app/tests/Integration/Feed/AddressSearchTest.php` | Règles 5 à 9 du pitch sur des sites de `FakeWeb`. |
| `app/tests/Integration/Feed/AddressSearchBoundsTest.php` | Bornes de la recherche, adresses du flux jamais proposées, site d'un candidat non annoncé. |
| `app/tests/Integration/Feed/SearchesTheSite.php` | Le flux lu puis perdu, partagé par les deux tests de la recherche. |
| `app/tests/Integration/Feed/SearchFeedAddressTest.php` | Déclenchement à 3 jours, intervalle d'une semaine, flux non lus en 30 jours, colonnes effacées par une lecture réussie. |
| `app/tests/Integration/Subscription/SubscriptionMergeTest.php` | Réglages fusionnés, index, mémo, état des articles, `skips_backlog` intact, écritures interrompues. |
| `app/tests/Functional/FailingFeedSuggestionTest.php` | Ligne et page du flux, « Utiliser » pré-rempli sans écriture. |
| `app/tests/Functional/FailingFeedsFilterTest.php` | Pastille « En échec (N) ». |
| `app/tests/Functional/MergeSubscriptionsTest.php` | Proposition de fusion, fusion, visibilité, plus de 10 catégories. |
| `app/tests/E2E/FailingFeedsBrowserTest.php` | « Ignorer », « Annuler », un autre navigateur, masquage après un rendu de Live. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/src/Entity/Feed.php` | Les trois champs ; `failed()` pose `failingSince`, `succeeded()` efface les trois ; `needsAddressSearch()`, `addressSearched(?FeedAddress, now)` et `isAt()`. |
| `app/src/Feed/Refresh/ReadingResult.php` | Après `failed()`, envoie `SearchFeedAddress` quand `needsAddressSearch()`. |
| `app/config/packages/messenger.yaml` | Route `SearchFeedAddress` vers `feeds`. |
| `app/src/Feed/FailingFeed.php` | La suggestion (`?FeedAddress`) et la date de la dernière recherche. |
| `app/src/Repository/AccountFeedRepository.php` | `findFailingFor` lit `suggested_url` et `address_searched_at`. |
| `app/src/Repository/FeedReadingRepository.php` | `findFailing` lit les mêmes colonnes. |
| `app/src/Twig/Components/FeedList.php` | `LiveProp(url: true) $failing` pour la pastille. |
| `app/templates/components/FeedList.html.twig` | Le partial `_failure` ; la pastille « En échec (N) » en fin de barre ; une barre affichée quand il y a des catégories ou des flux en échec ; le filtre des flux en échec. |
| `app/src/Twig/Components/FeedStatistics.php` | Dit si le lecteur suit déjà la suggestion (clés de l'index du compte) et s'il peut écrire. |
| `app/templates/components/FeedStatistics.html.twig` | Le partial `_failure` à la place du paragraphe actuel. |
| `app/src/Controller/EditSubscriptionController.php` | La route `feeds_edit_suggestion` ; une fusion passe à `SubscriptionMerge`, le reste à `SubscriptionEdit` ; la confirmation de publication vaut aussi quand l'abonnement gardé est privé. |
| `app/src/Controller/EditForm.php` | Pré-remplissage depuis `Feed::suggestedUrl` ; rendu de la proposition de fusion (message, union des catégories, visibilité la plus privée, champ `merge`), tant que l'adresse postée nomme le flux proposé. |
| `app/src/Controller/EditAddress.php` | `at()` : proposition de fusion pour un flux suivi lisible dans la session, fusion confirmée quand `merge` est posté, refus actuel gardé quand le flux n'est que dans l'index. |
| `app/src/Subscription/Edit.php` | L'abonnement gardé d'une fusion. |
| `app/src/Subscription/SubscriptionEdit.php` | `save()` public, qui compare aussi la date d'abonnement, pour l'abonnement gardé d'une fusion. |
| `app/src/Subscription/AddressChange.php` | `merged()` : index, mémo et suppression des records de l'ancien abonnement après une fusion ; le compteur des suggestions utilisées. |
| `app/src/Subscription/Categories.php` | `union()` : les catégories des deux abonnements, sans limite, pour la proposition. |
| `app/src/Repository/AccountFeedRows.php` | `merged()` : mémo et retrait de l'ancien flux de l'index, sans `addImported` ni `skips_backlog`, dans une transaction. |
| `app/templates/feeds/edit.html.twig` | Le message de la proposition de fusion et le champ caché `merge`. |
| `app/translations/messages+intl-icu.fr.yaml` | Suggestion, « Utiliser », « Ignorer », « Annuler », « aucune autre adresse trouvée », « vous la suivez déjà », « En échec ({count}) », fusion. |
| `app/translations/messages+intl-icu.en.yaml` | Les mêmes clés en anglais. |
| `app/tests/Functional/EditAddressTest.php` | Le test du refus devient celui de la proposition de fusion ; une autre forme de la même adresse ne change toujours rien. |
| `app/tests/Integration/Feed/FeedStateTest.php` | Début de panne et colonnes effacées par une réussite. |
| `app/tests/Integration/Subscription/AddressChangeTest.php` | Compteur des suggestions utilisées. |
| `AGENTS.md` | Domain rules : la recherche d'une nouvelle adresse (déclenchement, sources, vérification, colonnes partagées) et la fusion dans « Modifier ». |

## Hors scope

- **Suggestion dans `/admin/feeds`** : `templates/admin/feed.html.twig` garde son affichage (pitch, Hors scope).
- **Factoriser l'affichage de l'échec de l'administration** dans `_failure` : son contexte (pas de lecteur, pas d'action) diffère.
- **Glossaire et `forge/stack.md`** : laissés à `/forge:sync`.
- **Rendre `AddressChange::move` sûr sur une clé déjà suivie** : `EditAddress::at` ne l'y envoie plus ; la fusion passe par `SubscriptionMerge`.

## Impacts transverses

- **Cloisonnement des données** : `findFailingFor` et `findFailing` ne servent que les flux de l'index du compte (`account_feed`) ou un flux suivi (`isFollowed()`). Une suggestion ne s'affiche donc qu'aux lecteurs du flux. La fusion ne touche que les records et l'index du compte de la session. Les refus « Ignorer » restent dans le navigateur.
- **Déclinaisons / thèmes** : non. Les classes du partial suivent celles de la ligne en échec actuelle, en thème clair et sombre.
- **Traduction / i18n** : les clés listées au périmètre, dans les deux fichiers ICU. `castor qa` vérifie les traductions.
- **API / exposition externe** : la fusion écrit dans le dépôt et la bibliothèque du compte par les stores existants (`applyWrites`), sans nouveau champ du lexicon. La recherche envoie des requêtes vers les sites des flux en échec, une fois par semaine et par flux au plus, par `feed.client`.
- **Droits d'accès** : mécanismes existants. Pages réservées aux comptes connectés, `checkWrite` dans « Modifier », CSRF des formulaires. Le paramètre `suggestion` ne fait que pré-remplir.
- **Emails / notifications** : non.
- **Migration de données** : trois colonnes nullables sur `feed`, et la reprise de `failing_since` pour les flux en échec.
- **Comportement par défaut** : actif pour tous. Un flux qui répond ne voit aucune colonne changer.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/Feed/NewAddress/AddressSearch.php` | integration (`FakeWeb`, `FakeAtProtoNetwork`) | Flux annoncé avec des articles en commun ; flux à `/feed` sans annonce ; nom de domaine du flux mort, site ailleurs ; flux des commentaires écarté (ni article ni titre) ; même titre sans article commun ; classement entre flux principal et rubrique ; flux jamais lu, une seule annonce ou plusieurs ; candidat égal à l'ancienne adresse écarté ; 12 documents au plus ; adresse retenue après redirection. |
| `app/src/Feed/NewAddress/SearchFeedAddressHandler.php` | integration (horloge simulée) | Rien avant 3 jours ; recherche à 3 jours ; pas de nouvelle recherche avant 7 jours ; nouvelle suggestion une semaine plus tard ; suggestion effacée par une lecture réussie ; aucune recherche pour un flux qu'aucun compte n'a lu en 30 jours ; compteur `feed.address_search` (`FakeSentryTransport`). |
| `app/src/Entity/Feed.php` | integration (`FeedStateTest`) | `failing_since` posé à la première lecture qui échoue, gardé ensuite, effacé avec les deux autres colonnes par une réussite. |
| `app/src/Subscription/SubscriptionMerge.php` | integration (`FakeRepository`, `FakeSpaces`) | Un record reste, à la nouvelle adresse, avec le titre de l'ancien, l'union des catégories, la visibilité la plus privée et la date la plus ancienne ; articles de l'ancien sous le gardé ; lu, « Favoris » et « À lire plus tard » réunis ; `skips_backlog` du flux gardé intact ; écriture de l'ancien qui échoue, `OldAddressKept` et deux records ; public vers privé sans copie publique restante. |
| `app/src/Controller/EditSubscriptionController.php` | functional | « Utiliser » pré-remplit l'adresse depuis le flux et n'écrit rien ; adresse d'un flux suivi, puis proposition de fusion, puis fusion ; plus de 10 catégories, erreur existante ; confirmation de publication quand l'un des deux est privé ; flux seulement dans l'index, refus gardé (`EditAddressLibraryTest`). |
| `app/templates/components/FeedList.html.twig`, `FeedStatistics.html.twig` | functional | Suggestion sur la ligne et la page, « vous la suivez déjà », « aucune autre adresse trouvée », pastille « En échec (N) » sans catégorie, absente à zéro, filtre. |
| `app/assets/controllers/ignore_suggestion_controller.js` | e2e (Playwright) | « Ignorer » masque, « Annuler » rend, masquage gardé après un rendu de `FeedList` (se désabonner d'un autre flux), autre contexte de navigateur qui voit la suggestion, autre adresse qui réapparaît. |
| `app/src/Repository/SharedArticles.php` | EXPLAIN | Le recoupement passe par `idx_article_address_key` sans balayer les articles du flux (`+feed_id`). |

**Hors scope tests** :

- La migration n'a pas de test dédié. La reprise se vérifie par EXPLAIN et par une exécution sur une copie de la base de production avant le déploiement.
- Le libellé anglais n'a pas de parcours e2e à lui : `castor qa` contrôle les traductions, et les tests fonctionnels tournent sur le site français.
- Aucun appel réseau réel : `FakeAtProtoNetwork` publie les sites, comme pour toute la suite.

## Ordre d'exécution

1. [x] **Début de panne et colonnes de la suggestion**
   - Objectif : `failing_since`, `suggested_url` et `address_searched_at` sur `feed`, tenues par `failed()` et `succeeded()`, avec la reprise.
   - Fichiers : `Feed.php`, migration, `FeedStateTest`.
   - Vérification : `castor qa:phpunit` ; migration jouée sur une copie de `data_dev.db` ; EXPLAIN de l'`UPDATE` de reprise.
   - Commitable seule : oui.

2. [x] **Recherche dans le worker**
   - Objectif : `AddressSearch`, le message, son handler, son envoi depuis `ReadingResult`, la route et la métrique.
   - Fichiers : `app/src/Feed/NewAddress/*`, `ReadingResult.php`, `messenger.yaml`, `ArticleRepository.php`, `AddressSearchTest`, `SearchFeedAddressTest`.
   - Vérification : tests d'intégration ; EXPLAIN du recoupement ; `castor qa:igor` (services `readonly`, aucun état d'un message au suivant).
   - Commitable seule : oui (rien ne s'affiche encore).

3. [x] **Suggestion affichée et « Utiliser »**
   - Objectif : `FailingFeed`, les deux lectures, le partial `_failure`, « vous la suivez déjà », « aucune autre adresse trouvée », `feeds_edit?suggestion=1`, les traductions.
   - Fichiers : `FailingFeed.php`, `AccountFeedRepository.php`, `FeedReadingRepository.php`, `_failure.html.twig`, `FeedList.html.twig`, `FeedStatistics.php`, `FeedStatistics.html.twig`, `EditSubscriptionController.php`, `EditForm.php`, traductions, `FailingFeedSuggestionTest`.
   - Vérification : tests fonctionnels ; EXPLAIN de `findFailingFor` avant et après ; captures de la ligne et de la page, clair et sombre, écran large et téléphone.
   - Commitable seule : oui.

4. [x] **Pastille « En échec (N) »**
   - Objectif : le `LiveProp`, la barre visible sans catégorie, le filtre.
   - Fichiers : `FeedList.php`, `FeedList.html.twig`, traductions, `FailingFeedSuggestionTest`.
   - Vérification : tests fonctionnels ; capture de la barre.
   - Commitable seule : oui.

5. [x] **« Ignorer » dans le navigateur**
   - Objectif : le contrôleur Stimulus, le message « Annuler », le masquage qui survit aux rendus.
   - Fichiers : `ignore_suggestion_controller.js`, `_failure.html.twig`, traductions, `FailingFeedsBrowserTest`.
   - Vérification : `castor qa:e2e`.
   - Commitable seule : oui.

6. [x] **Fusion de deux abonnements**
   - Objectif : la proposition dans « Modifier », `SubscriptionMerge`, `AccountFeedRows::merged`, la suppression partagée, la confirmation de publication, le compteur des suggestions utilisées.
   - Fichiers : `EditAddress.php`, `EditForm.php`, `EditSubscriptionController.php`, `Edit.php`, `SubscriptionEdit.php`, `SubscriptionMerge.php`, `AddressChange.php`, `AccountFeedRows.php`, `edit.html.twig`, traductions, `SubscriptionMergeTest`, `EditAddressTest`.
   - Vérification : tests d'intégration et fonctionnels, interruptions comprises (`FakeRepository::failWrite`, `loseAnswerOf`).
   - Commitable seule : oui.

7. [x] **Documentation et QA finale**
   - Objectif : `AGENTS.md` à jour, QA complète.
   - Fichiers : `AGENTS.md`.
   - Vérification : `nix develop -c castor qa` sur un arbre propre.
   - Commitable seule : oui.

## Critères de sortie

- [x] `nix develop -c castor qa` passe : Mago, symfony-lsp, `lint:*`, Igor, traductions, suites `default` et `e2e`.
- [x] EXPLAIN sur SQLite, avant et après, du recoupement d'articles, de `findFailingFor`, de `findFailing` et de l'`UPDATE` de reprise, sur une base de taille représentative. Les plans sont gardés pour le rapport.
- [x] Une recherche lit 12 documents au plus et se termine en 30 s au plus face à un site qui ne répond pas (test avec un hôte injoignable et l'horloge du délai).
- [x] Aucune écriture d'abonnement sans le POST « Enregistrer » du lecteur : le GET de « Utiliser » et la proposition de fusion n'écrivent rien (tests).
- [x] Une fusion laisse `skips_backlog` du flux gardé tel qu'il était, et une fusion interrompue laisse deux abonnements (tests).
- [x] Une lecture réussie efface `failing_since`, `suggested_url` et `address_searched_at` (test).
- [x] Les compteurs `feed.address_search` et `feed.address_suggestion.used` arrivent dans `FakeSentryTransport`.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Suggestion fausse (flux des commentaires, d'une rubrique, d'un autre site) | moyenne | Même site ou annoncé, plus un signe de parenté, classement par recoupement, et le lecteur confirme toujours dans « Modifier ». |
| Worker bloqué par un site lent | moyenne | Deux vagues en parallèle, 15 s par document, 30 s au plus, transport `feeds` après `feeds_now`, une recherche par semaine et par flux en panne. |
| Une fusion pose `skips_backlog` sur le flux déjà suivi et coupe ses arrivées | élevée sans garde | `AccountFeedRows::merged` n'appelle ni `addImported` ni la mise à jour de `skips_backlog`. Un test le vérifie. |
| Fusion interrompue entre deux écritures | faible | Ordre : abonnement gardé écrit, puis index et mémo, puis suppression de l'ancien ; `OldAddressKept` et son message existant ; test d'interruption. |
| Copie publique restante quand la fusion rend privé un abonnement public | moyenne | `SubscriptionEdit::apply` passe par `VisibilityChange`, qui écrit la copie privée avant de supprimer la publique ; `repairAll` répare aussi à la visite suivante. |
| Le morphing de Live retire le masquage de « Ignorer » | élevée | Masquage tenu hors des attributs que Live réécrit (question ouverte), test e2e après un rendu. |
| Adresse arbitraire pré-remplie par un lien forgé | faible | `suggestion=1` seulement, adresse relue sur le flux côté serveur. |
| Requête vers un réseau privé, ou fuite d'adresse dans les journaux | faible | `feed.client` refuse les réseaux privés, `RedactSiteAddress` couvre le canal `http_client`, et les métriques ne portent ni flux ni adresse. |
| Recoupement lent sur un flux de milliers d'articles | faible | Requête par `address_key IN (…)` sur l'index existant, 200 clés au plus, EXPLAIN au critère de sortie. |

## Questions ouvertes

- **Masquage de « Ignorer » face aux rendus de Live** : `FeedList` et `FeedStatistics` sont des Live Components, dont le morphing réécrit les attributs que le serveur rend. Options : (a) le contrôleur écrit une règle CSS dans une balise `<style>` hors du composant, une par suggestion refusée ; (b) il réapplique `hidden` après chaque rendu, par le hook de rendu du composant ; (c) `data-live-ignore` sur le bloc de la suggestion. Recommandé : (a), car elle ne dépend d'aucun cycle de rendu et le test e2e la vérifie après un rendu. À trancher à l'implémentation. → tranché à l'implémentation : (a), par une feuille construite et adoptée par le document plutôt qu'une balise `<style>`.
