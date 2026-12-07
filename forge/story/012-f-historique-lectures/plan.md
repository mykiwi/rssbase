# Plan technique — Voir quand et pourquoi la lecture d'un flux échoue

> **But** : figer le comment technique de l'historique des lectures : comment la cause d'un échec arrive jusqu'au flux, où vit l'historique, comment la page d'un flux et l'administration le montrent, et dans quel ordre les livrer.
> **Registre** : technique
> **Story** : `forge/story/012-f-historique-lectures/`
> **Amont** : `pitch.md`

## Approche retenue

La cause d'un échec suit le chemin que suit déjà son type. Les exceptions de `FeedFetcher` portent une cause d'une liste fermée : le code HTTP de la réponse, ou un mot fixe pour une erreur sans réponse. Une erreur de transport se classe par le début de son message, que curl et le client HTTP écrivent. `FeedReader`, et l'ouverture d'un flux importé, renvoient une valeur d'échec (le type de `FeedFailure` et la cause) à la place de `FeedFailure` seul. `Feed::failed()` garde les deux : le type dans `failure`, comme aujourd'hui, et la cause dans une nouvelle colonne `failure_cause`. Une lecture réussie efface les deux.

Chaque lecture compte dans une ligne par flux et par jour UTC, `feed_reading_day` : le nombre de lectures, et le nombre d'échecs de chaque type. `ReadingResult::apply` l'écrit par un upsert, là où il compte déjà la métrique `feed.reading` pour toutes les lectures (horaires, « Actualiser », abonnement, import). L'écriture reste une requête à part, hors de la transaction qui enregistre le flux : elle compte une tentative qui a eu lieu, pas une donnée dérivée d'une autre table, comme les compteurs de la story 011. L'état d'un jour s'en déduit à l'affichage :

- une ligne sans échec, c'est un jour lu ;
- une ligne avec un échec, c'est un jour en échec ;
- pas de ligne, c'est un jour non lu ;
- les jours d'avant la première ligne du flux sont « avant l'historique » ;
- aujourd'hui sans ligne reste vide.

Le Live Component `FeedStatistics` lit toutes les lignes du flux en une requête (au plus 365 par an). Il calcule l'état des jours sur la grille de `ActivityCalendar`, les pannes et les années, puis rend le bloc « Lectures » avec le même contrôleur Stimulus que le calendrier de publication. La ligne d'état en tête vient du même composant, qui s'affiche aussi pour un flux sans article. L'administration gagne deux actions de `AdminController` : la liste des flux en échec, découpée par numéro de page, et l'historique d'un flux sur les 12 derniers mois, rendu sans Live Component.

**Volumes de production** (suivi d'erreurs, 24 h jusqu'au 2026-12-07) :

| Mesure | Valeur |
|---|---|
| Flux lus (jauge `feed.count`) | 575, dont 97 en échec : 46 introuvables, 27 injoignables, 24 illisibles |
| Lectures (`feed.reading`) | 19 100, dont 2 000 en échec |
| Lignes de `feed_reading_day` attendues | environ 575 par jour, 210 000 par an |
| Écritures | environ 13 upserts par minute |

### Mécanismes mobilisés

- **Exceptions de `FeedFetcher`** : elles portent déjà la raison d'un échec jusqu'à `FeedReader` et `FeedLocator`. Une propriété de cause évite un second canal. `FeedLocator::fetch()`, qui change un 404 en `FeedUnreachable` pour une adresse tapée, garde la cause de l'exception d'origine.
- **Enum PHP adossée à une chaîne** : la liste fermée des causes se traduit, se compare et ne contient jamais l'adresse du site, que les messages de curl contiennent (`RedactSiteAddress`).
- **Upsert SQLite (`INSERT … ON CONFLICT (feed_id, day) DO UPDATE`)** : le motif de `FeedStatisticsRepository`. Il incrémente sans lire d'abord, sur la clé unique `(feed_id, day)`.
- **`ActivityCalendar::of()`** : il prend une fonction qui donne chaque jour. La grille des lectures reprend ses semaines, ses mois et son premier jour de la semaine selon la langue.
- **Live Component `FeedStatistics`** : la prop `year` et l'action `showYear()` valent pour les deux grilles et la liste des pannes. L'action valide l'année contre les années qui ont des articles ou des lectures.
- **Contrôleur Stimulus `activity_grid`** : il ne cherche que dans son élément. Une seconde instance sur la section « Lectures » parcourt sa grille sans toucher la première. Les `id` de la table et de la ligne du jour dépendent du bloc et de la période (leçon de la 011 sur `ExternalMutationTracker`).
- **`AdminController` et `#[IsGranted(AdminVoter::ADMIN)]`** : les deux pages héritent du contrôle de la classe. Le menu des outils est `templates/admin/_tools.html.twig`.
- **Cases stylées par `app.css`** : un attribut `data-reading` par case, comme `data-level` (leçon de la 011 sur le poids du bloc). Un jour lu sans échec reste vide, comme un jour sans article ; un jour en échec prend une rampe rouge d'une seule teinte selon son nombre d'échecs (`ActivityLevels`), validée par le script de la skill `dataviz` sur la carte (demande de l'utilisateur à l'implémentation, à la place d'un bleu et d'un rose).

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Une ligne par période continue (flux, état, du, au) | Un échec dans une journée déjà lue oblige à couper une période, et les types d'échec ne se gardent que par période, pas par jour (règle 8 du pitch). |
| Un journal de chaque lecture | 19 000 lignes par jour, 7 millions par an, pour une heure que le pitch écarte. |
| L'historique du tableau de bord des workers (zenstruck) | Les lectures horaires en sont exclues (`DisableMonitoringStamp`, `Readings.php:67`), dans une autre base avec sa propre rétention. |
| Un attribut du flux sur la métrique `feed.reading` | La métrique est globale. L'adresse ou la clé du flux y ferait sortir des données de lecture vers le suivi d'erreurs et multiplierait ses séries. |
| Le message brut de l'erreur comme cause | Il contient l'adresse du site et ne se traduit pas. |
| Le code HTTP seul comme cause | Un délai dépassé, un serveur introuvable et un certificat refusé resteraient tous « injoignable ». |
| L'upsert dans la transaction qui enregistre le flux | Il faudrait envelopper les deux appelants, `RefreshFeedHandler` et `FirstReading`, pour une cohérence qu'aucune lecture ne demande : l'historique compte des tentatives. |
| Un Live Component à part pour les lectures | L'année choisie vaut pour les deux grilles : deux composants devraient se la transmettre. |
| Une pagination à curseur pour la liste admin | Environ 100 flux en échec, triés par un nombre calculé (les lecteurs). Deux pages à numéro suffisent. |

## Modèle de données

`feed_reading_day` compte des lectures de flux, contenu public partagé : elle ne porte aucune donnée d'un compte, et ses lignes sont les mêmes pour tous les lecteurs. Comme pour `feed_day`, SQLite n'applique pas de clé étrangère ici : `FeedRepository::eraseForgotten` l'efface explicitement avec le flux. L'historique commence à la migration, sans reprise : aucune donnée ne garde les lectures passées.

### Nouvelle structure `FeedReadingDay`

`app/src/Entity/FeedReadingDay.php`, table `feed_reading_day` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `id` | entier, auto (`feed_reading_day_id`) | non | |
| `feedId` | entier (`feed_id`), sans relation | non | effacé avec le flux par `eraseForgotten` ; une relation ajouterait un index que `uniq_feed_reading_day` couvre |
| `day` | date (`day`) | non | jour UTC de la lecture |
| `readingCount` | entier (`reading_count`) | non | ≥ 1 |
| `unreachableCount` | entier (`unreachable_count`) | non | défaut 0 |
| `unreadableCount` | entier (`unreadable_count`) | non | défaut 0 |
| `notFoundCount` | entier (`not_found_count`) | non | défaut 0 |

Unicité `uniq_feed_reading_day (feed_id, day)` : la cible de l'upsert, qui sert aussi la lecture de toutes les lignes d'un flux dans l'ordre. Une colonne par cas de `FeedFailure` : un nouveau type d'échec demandera une colonne.

### Modification de `Feed`

`app/src/Entity/Feed.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `failureCause` | chaîne courte (`failure_cause`, 16) | oui | le code HTTP (« 403 ») ou un mot de la liste fermée ; null quand le flux répond, et pour un échec d'avant la livraison (« cause inconnue ») |

La liste fermée : code HTTP de la réponse, sinon `timeout` (délai dépassé), `dns` (serveur introuvable), `refused` (connexion refusée), `reset` (connexion coupée), `tls` (certificat refusé), `blocked` (adresse privée refusée), `redirects` (trop de redirections), `too_large` (réponse trop grosse), `not_a_feed` (ni RSS ni Atom), `invalid_address` (adresse invalide), `network` (autre erreur réseau, pour un message inconnu).

La migration est générée par `doctrine:migrations:diff` : création de `feed_reading_day` et ajout de `failure_cause`. Sur SQLite, l'ajout d'une colonne peut recopier la table `feed`, ce qui reste négligeable (quelques milliers de lignes). Le SQL généré est relu.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Feed/FailureCause.php` | La liste fermée des causes, et le classement d'une erreur de transport par le début de son message. |
| `app/src/Feed/ReadingFailure.php` | Un échec de lecture : son type (`FeedFailure`) et sa cause, que `Feed::failed()` reçoit. |
| `app/src/Feed/Statistics/CalendarCell.php` | Un jour d'une grille, d'articles ou de lectures, et s'il vient avant le premier jour du flux. |
| `app/src/Feed/Statistics/ReadingState.php` | Les quatre états d'un jour des lectures. |
| `app/templates/feeds/_periods.html.twig` | Le choix de l'année, une fois au-dessus de la première grille. |
| `app/templates/admin/_failure_cause.html.twig` | Le libellé de la cause précise d'un échec. |
| `app/src/Entity/FeedReadingDay.php` | Les lectures d'un flux pour un jour UTC, et ses échecs par type. |
| `app/src/Repository/FeedReadingRepository.php` | L'upsert d'une lecture, les lignes d'un flux par sa clé, dans l'ordre, et l'échec de sa dernière lecture (`findFailing`). |
| `app/src/Feed/Statistics/ReadingHistory.php` | Les lectures d'un flux : l'état de chaque jour sur la grille, les pannes de la période, les années, le premier jour. |
| `app/src/Feed/Statistics/ReadingDay.php` | Un jour de la grille des lectures : sa date, son état, les types de ses échecs. |
| `app/src/Feed/Statistics/Outage.php` | Une panne : son premier et son dernier jour, ses types, si elle dure encore (la dernière lecture du flux a échoué), et le calcul des pannes à partir des jours (`Outage::all`). |
| `app/src/Admin/FailingFeedList.php` | Les flux en échec parmi les flux lus, le plus suivi d'abord, une page à la fois, avec leur nombre de lecteurs. |
| `app/src/Migrations/Version<date>.php` | Générée : `feed_reading_day` et `feed.failure_cause`. |
| `app/templates/feeds/_readings.html.twig` | Le bloc « Lectures » : la grille, sa légende, la ligne du jour et les pannes. |
| `app/templates/admin/feeds.html.twig` | La page « Flux en échec ». |
| `app/templates/admin/feed.html.twig` | L'historique des lectures d'un flux pour l'administrateur, et la cause précise de son dernier échec. |
| `app/tests/Unit/Feed/FailureCauseTest.php` | Le classement des messages de curl et du client HTTP, et un message inconnu. |
| `app/tests/Unit/Feed/ReadingHistoryTest.php`, `OutageTest.php`, `BuildsReadingHistories.php` | Les états des jours, leur intensité, les années, aujourd'hui ; les pannes et leur fin. |
| `app/tests/Unit/Feed/FeedReaderTest.php` | Les causes `invalid_address`, `too_large`, `404` d'une adresse tapée. |
| `app/tests/Integration/Repository/FeedReadingRepositoryTest.php` | L'upsert par résultat, la limite des jours UTC, l'effacement avec le flux oublié, un flux qui a changé d'adresse. |
| `app/tests/Functional/FeedReadingsTest.php`, `FeedReadingsComponentTest.php`, `CountsReadings.php` | La ligne d'état, le bloc « Lectures » et ses pannes sur la page d'un flux ; l'année, un flux non suivi, la langue. |
| `app/tests/Functional/AdminFeedsTest.php` | La liste « Flux en échec », l'historique d'un flux non suivi, le refus aux autres comptes. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/src/Feed/Exception/FeedUnreachable.php`, `FeedNotFound.php`, `FeedTooLarge.php` | Portent la cause de l'échec. |
| `app/src/Feed/FeedFetcher.php` | Donne la cause à chaque exception : le code HTTP, `redirects`, `timeout`, `too_large`, et le classement d'une erreur de transport. |
| `app/src/Feed/FeedLocator.php` | Garde la cause quand il change une exception en `FeedUnreachable`. |
| `app/src/Feed/Refresh/FeedReader.php` | Renvoie `Reading\|ReadingFailure` : `invalid_address`, `not_a_feed`, et la cause des exceptions. |
| `app/src/Feed/Refresh/ReadingResult.php` | Prend `ReadingFailure`, passe la cause à `Feed::failed()`, et compte la lecture dans `feed_reading_day` à côté de la métrique. |
| `app/src/Subscription/Import/FirstReading.php`, `OpenImportLineHandler.php` | Passent `ReadingFailure` ; la ligne d'import garde le type seul (`markFailed`). |
| `app/src/Entity/Feed.php` | `failureCause` ; `failed()` reçoit la cause, `succeeded()` l'efface. |
| `app/src/Repository/FeedRepository.php` | `eraseForgotten` efface `feed_reading_day`. |
| `app/src/Feed/Statistics/ActivityCalendar.php`, `CalendarDay.php`, `FeedStatistics.php`, `ActivityLevels.php` | Le calendrier devient générique (`CalendarCell`, `ofYear`, `lastTwelveMonths`) pour les deux grilles ; les niveaux servent aussi aux échecs. |
| `app/templates/components/ArticleList.html.twig` | La page vide d'un flux ne promet plus d'article « dans un instant ». |
| `app/src/Twig/Components/FeedStatistics.php` | L'historique des lectures et l'état d'échec du flux ; les années, celles qui ont des articles ou des lectures. |
| `app/templates/components/FeedStatistics.html.twig` | La ligne d'état, « Statistiques » quand le flux a des articles ou des lectures, le bloc « Lectures » après le calendrier de publication. |
| `app/assets/styles/app.css` | Les jours des lectures : vide sans échec, rampe rouge `--failures-1..4` selon les échecs, point pour un jour non lu ; le contour « avant » en ombre intérieure, pour garder l'anneau du focus. |
| `app/src/Controller/AdminController.php` | Les actions de « Flux en échec » et de l'historique d'un flux. |
| `app/templates/admin/_tools.html.twig` | L'entrée « Flux en échec » du menu. |
| `app/translations/messages+intl-icu.fr.yaml`, `messages+intl-icu.en.yaml` | `statistics.readings.*`, le nouveau `statistics.calendar.note`, `admin.nav.feeds`, `admin.feeds.*` et les causes précises. |
| `app/tests/Integration/ResetsTheReading.php` | Vide `feed_reading_day`. |
| `app/tests/Unit/Feed/FeedFetcherTest.php`, `FeedLocatorTest.php` | La cause portée par chaque exception. |
| `app/tests/Integration/Feed/FeedStateTest.php` | La cause gardée par un échec, effacée par une réussite. |
| `app/tests/E2E/FeedStatisticsBrowserTest.php` | Le clavier dans la grille des lectures, à côté de celle de publication. |
| `AGENTS.md` | La règle de domaine de l'historique des lectures, à côté de celle des statistiques. |

## Hors scope

- **Relecture des flux en échec à l'ouverture d'une page** : `AccountFeedRepository::takeUnreadSince` relit tout flux qui n'a pas été lu depuis 2 heures, sans regarder `next_fetch_at`. Les flux en échec sont donc relus environ 21 fois par jour au lieu d'une (962 lectures en 24 h pour 46 flux introuvables). Correctif à part.
- **Plafond du délai entre deux lectures d'un flux en échec** : il reste à 24 h (`Feed::MAX_SPACING`), malgré le jour sauté possible (voir les risques).
- **Lien des nombres de `/admin` vers la liste** : la liste s'ouvre depuis le menu.
- **Reprise des lectures passées** : aucune donnée ne les garde.

## Impacts transverses

- **Cloisonnement des données** : `feed_reading_day` et `failure_cause` portent sur le flux, pas sur un compte. La page d'un flux reste derrière `FollowedFeeds::find`. La liste admin compte les lecteurs par `account_feed` sans jamais en lire l'identité, comme `findSitesByKey` pour « Plus gros contenus ».
- **Déclinaisons / thèmes** : non. Le thème sombre seul ; les deux sites, écran large et téléphone.
- **Traduction / i18n** : les clés `statistics.readings.*` (titre, légende, annonce d'un jour avec la date hors du `plural`, pannes, « Aucune panne sur cette période »), `statistics.calendar.note` réécrite, `admin.nav.feeds`, `admin.feeds.*` et une clé par cause, en français et en anglais. Les dates restent au premier niveau des messages ICU (leçon de la 011 sur le fuseau de `TZ`).
- **API / exposition externe** : non. Rien n'est écrit dans le compte, le lexicon ne change pas.
- **Droits d'accès** : la page d'un flux ne change pas de contrôle. Les deux pages admin héritent de `#[IsGranted(AdminVoter::ADMIN)]` sur `AdminController`.
- **Emails / notifications** : non.
- **Migration de données** : création de `feed_reading_day`, ajout de `feed.failure_cause` nullable, sans reprise.
- **Comportement par défaut** : un flux qui répond garde la tête de sa page. Le bloc « Lectures » est dans « Statistiques », replié.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `FailureCause` | unit | Chaque début de message connu (curl : « Could not resolve host », « Failed to connect », « SSL », « Operation timed out », « Connection reset », « Empty reply » ; le client : « Idle timeout reached », « Max duration was reached », « Host … is blocked ») donne sa cause ; un message inconnu donne `network` ; une cause ne contient jamais l'adresse. Messages relevés dans `vendor/symfony/http-client` à l'implémentation. |
| `FeedFetcher`, `FeedLocator`, `FeedReader` | unit | 403 → `403` ; 404 et 410 → leur code et le type introuvable ; trop de redirections ; délai épuisé ; réponse trop grosse ; ni RSS ni Atom ; adresse invalide ; un 404 changé en `FeedUnreachable` par le localisateur garde `404`. |
| `ReadingHistory` | unit | Lu ; échec même suivi d'une réussite le même jour ; non lu ; avant la première ligne ; aujourd'hui vide avant sa première lecture ; types d'un jour ; une panne finie par un jour lu ou non lu ; une panne en cours ; les 5 plus récentes qui touchent la période, dont une à cheval sur son début ; années avec des lectures sans article. |
| `FeedReadingRepository` | integration | Un upsert par lecture, par résultat ; 23 h 59 et 0 h 01 UTC sur deux jours ; lignes dans l'ordre ; effacement par `eraseForgotten` ; un flux qui a changé d'adresse commence son propre historique. |
| `Feed` (`FeedStateTest`) | integration | `failed()` garde le type et la cause ; `succeeded()` efface les deux. |
| `RefreshFeedHandler`, `FirstReading` (par `FeedReadingsTest`) | functional | Chaque lecture compte une fois ; une lecture sautée parce que récente ne compte pas. |
| Page d'un flux (`FeedReadingsTest`) | functional | Avec `mockTime` et `FakeAtProtoNetwork::makeUnreachable` / `refuseRequestsTo` : « Ne répond plus depuis le … · injoignable » ; « Ne répond pas » et le bloc pour un flux sans article ; les états de la grille sur plusieurs jours ; les pannes ; une année choisie pour les deux grilles ; deux comptes, même historique ; le texte du calendrier de publication ; les libellés en anglais. |
| `/admin/feeds`, `/admin/feeds/{key}` (`AdminFeedsTest`) | functional | Ordre par lecteurs puis panne la plus ancienne ; colonnes ; cause « 403 » ; autant de flux que les nombres de `/admin` ; aucun handle ni DID dans la page ; 51 flux sur deux pages ; l'historique d'un flux non suivi ; refus à un compte qui n'est pas admin ; clé inconnue en 404. |
| Grille des lectures (`FeedStatisticsBrowserTest`) | e2e | Tab entre dans la grille des lectures sur son dernier jour lu, les flèches s'y déplacent sans toucher la grille de publication, la ligne du jour donne l'état. |

**Hors scope tests** :

- Pas de vraie erreur de curl : le réseau des tests est simulé. Le classement se vérifie sur les messages relevés dans les sources du client.
- Pas de test des couleurs : le script de la skill `dataviz` les valide, et des captures servent à l'œil.
- Pas de test du jour sauté par un délai de 24 h : il est accepté (voir les risques).

## Ordre d'exécution

1. [x] **Cause précise du dernier échec**
   - Objectif : chaque échec de lecture garde sa cause sur le flux, une réussite l'efface.
   - Fichiers : `FailureCause`, `ReadingFailure`, exceptions de `App\Feed\Exception`, `FeedFetcher`, `FeedLocator`, `FeedReader`, `ReadingResult`, `FirstReading`, `OpenImportLineHandler`, `Feed`, migration de `failure_cause`, tests unitaires et `FeedStateTest`.
   - Vérification : `castor qa:phpunit` sur les tests du flux et de l'import, Mago, migration `up` puis `down`.
   - Commitable seule : oui.

2. [x] **Historique des lectures**
   - Objectif : chaque lecture compte dans `feed_reading_day`, effacée avec le flux oublié.
   - Fichiers : `FeedReadingDay`, `FeedReadingRepository`, migration de la table, `ReadingResult`, `FeedRepository::eraseForgotten`, `ResetsTheReading`, `FeedReadingRepositoryTest`.
   - Vérification : tests d'intégration ; EXPLAIN de l'upsert et de la lecture des lignes d'un flux sur la base de mesure de la 011, avec un historique simulé de 575 flux sur 365 jours ; `doctrine:migrations:migrate --dry-run`.
   - Commitable seule : oui.

3. [x] **Modèle d'affichage**
   - Objectif : l'état de chaque jour, les pannes, les années, à partir des lignes d'un flux.
   - Fichiers : `ReadingHistory`, `ReadingDay`, `Outage`, `ReadingHistoryTest`.
   - Vérification : tests unitaires, Mago.
   - Commitable seule : oui.

4. [x] **Page d'un flux**
   - Objectif : la ligne d'état et le bloc « Lectures » dans « Statistiques », pour un flux avec ou sans article.
   - Fichiers : `FeedStatistics` (composant et gabarit), `_readings.html.twig`, `app.css`, `FeedRepository` (état d'échec par clé), traductions, `FeedReadingsTest`, `FeedStatisticsBrowserTest`.
   - Vérification : tests fonctionnels et e2e ; couleurs validées par le script de `dataviz` ; captures sur écran large et à 390 points ; poids du bloc mesuré comme à la 011.
   - Commitable seule : oui.

5. [x] **Administration**
   - Objectif : « Flux en échec » et l'historique d'un flux pour les administrateurs.
   - Fichiers : `FailingFeedList`, `AdminController`, `admin/feeds.html.twig`, `admin/feed.html.twig`, `_tools.html.twig`, traductions, `AdminFeedsTest`.
   - Vérification : tests fonctionnels ; EXPLAIN de la liste sur la base de mesure, avec une centaine de flux en échec.
   - Commitable seule : oui.

6. [x] **Documentation et QA finale**
   - Objectif : la règle de domaine écrite, la QA complète verte.
   - Fichiers : `AGENTS.md`, `app/igor-baseline.json` si Igor relève un état gardé justifié.
   - Vérification : `nix develop -c castor qa`, puis `castor qa --coverage-since=<commit de départ>`.
   - Commitable seule : oui.

## Critères de sortie

- [x] Chaque lecture de `RefreshFeedHandler` et de `FirstReading` compte une fois dans la ligne de son jour UTC, et une lecture sautée parce que récente ne compte pas.
- [x] Un échec garde sa cause de la liste fermée sur le flux, et aucune cause gardée ne contient l'adresse d'un site.
- [x] EXPLAIN de l'upsert, de la lecture des lignes d'un flux et de la liste admin consignés, sur la base de mesure avec un historique simulé : index `uniq_feed_reading_day` pour les deux premiers.
- [x] La liste admin compte autant de flux que `FeedRepository::countReadByState` en échec.
- [x] La migration passe en `up`, `down` et `--dry-run`.
- [x] `nix develop -c castor qa` vert : Mago, symfony-lsp, `lint:*`, traductions, Igor, suites `default` et `e2e`.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Les messages de curl changent avec sa version, et une erreur connue tombe en « autre erreur réseau » | moyenne | curl est épinglé par Nix ; les tests portent les messages relevés ; un message inconnu donne `network`, jamais une cause fausse. |
| Un flux en échec relu à 24 h d'intervalle glisse après minuit et saute un jour UTC, qui paraît « non lu » et coupe une panne en deux | faible | Accepté : rare tant que les pages relisent les flux en échec toutes les 2 heures. À revoir avec le correctif de cette relecture. |
| Le changement de `Reading\|FeedFailure` en `Reading\|ReadingFailure` casse l'import | moyenne | `ImportOpeningTest`, `ImportFailureTest` et `ImportTest` couvrent l'ouverture d'une ligne ; la ligne d'import garde le type seul. |
| Deux grilles dans le même composant se gênent : `id` en double, arrêts de tabulation gardés au morph | moyenne | `id` préfixés par le bloc et la période ; test e2e au clavier sur la seconde grille, et après un changement d'année. |
| La requête de la liste admin relit l'ensemble des flux lus à chaque page | faible | Même sous-requête que `countReadByState`, déjà mesurée ; EXPLAIN avec une centaine de flux en échec. |
| La table grandit sans fin | faible | Environ 210 000 lignes par an au volume actuel, une ligne par flux et par jour lu ; effacée avec le flux oublié. Taille mesurée sur la base de mesure. |
| Le pitch n'est plus exact sur deux points | certaine | Aujourd'hui reste vide avant sa première lecture (règle 6), et l'historique d'un flux côté admin montre les 12 derniers mois sans choix d'année (règle 21). À réaligner par `/forge:sync`. |

## Questions ouvertes

Aucune : la liste des causes, seule question du pitch, est tranchée au §Modèle de données.
