# Plan technique — Vérifier depuis l'administration que les erreurs de production arrivent dans Sentry, avec leur version

> **But** : figer le comment technique de la page `/admin/sentry`, de la version jointe aux événements, de l'envoi des erreurs journalisées et des tests qui vérifient les événements sans réseau.
> **Registre** : technique
> **Story** : `forge/story/006-f-test-integration-sentry/`
> **Amont** : `pitch.md`

## Approche retenue

Le bundle Sentry est chargé dans tous les environnements, et seul le DSN change. En prod, le DSN vient du coffre. En dev, il est vide : le client n'a pas de DSN, il n'envoie rien, et la page affiche « inactif ». Un `.env.local` peut pointer vers un Sentry local. En test, un DSN fictif est branché par l'option `transport` sur `App\Tests\Fake\FakeSentryTransport`, qui garde les événements en mémoire comme `FakeHub` le fait pour Mercure. Les tests vérifient ainsi le nombre d'événements, leur version et l'absence de données de compte, sans réseau.

Un contrôleur unique, `App\Controller\SentryController`, protégé par `#[IsGranted(AdminVoter::ADMIN)]` au niveau de la classe, sert la page en GET et trois actions en POST. Chaque action vérifie un jeton CSRF. L'action « exception » lève `App\Admin\SentryTestException`, que le listener d'erreurs du bundle capte, puis la page 500 du site s'affiche. L'action « worker » envoie `App\Admin\FailForSentry` sur le transport `async`. Son handler lève la même exception, que le `MessengerListener` du bundle capte dans le worker. L'action « journal » écrit une entrée `error` sur le canal `app`. Les deux dernières actions finissent par une redirection vers `/admin/sentry` avec un message flash : un rechargement ne renvoie rien (règle 5 du pitch).

La version est figée au build de l'application. `flake.nix` passe le commit court (`tag`) à `infra/packages/app.nix`, qui écrit `SENTRY_RELEASE=<commit>` dans `.env.prod.local` avant `composer dump-env prod`. Le bundle lit `release` dans `%env(default::SENTRY_RELEASE)%` par défaut, sans configuration de plus. FrankenPHP et le worker lisent le même `.env.local.php`.

Les erreurs journalisées passent par un handler Monolog `Sentry\Monolog\Handler` de niveau `error`, limité au canal `app`. Les canaux `request`, `messenger` et `console`, où le framework journalise les exceptions que les listeners du bundle captent déjà, restent hors du handler : une exception n'est envoyée qu'une fois. Le handler ne recopie le contexte d'une entrée que si `fillExtraContext` est vrai, et il est faux par défaut : le `did` de `ImportFromSkyreaderHandler.php:119` et toute autre donnée du contexte ne partent pas, sans processeur.

Le client Sentry passe en `data_collection` restrictif : ni utilisateur, ni cookies, ni chaîne de requête, ni corps de requête, ni arguments des frames de la pile. Sans ce réglage, le SDK joignait en mode legacy le `code` de `/oauth/callback`, le corps des formulaires et les arguments des fonctions, que PHP garde puisque `zend.exception_ignore_args` vaut `0`.

### Mécanismes mobilisés

- **Option `transport` de sentry-symfony** : remplace l'envoi HTTP en test. Le client, les intégrations et les listeners restent ceux de la prod, seul le dernier maillon change.
- **`release` par défaut du bundle** (`%env(default::SENTRY_RELEASE)%`, `vendor/sentry/sentry-symfony/src/DependencyInjection/Configuration.php:126`) : il suffit de fournir la variable.
- **`composer dump-env prod`** (déjà dans `app.nix`) : il compile `.env`, `.env.prod` et `.env.prod.local` en `.env.local.php`. C'est le point où le build fige la version. Une vraie variable d'environnement gagne toujours.
- **`#[IsGranted(AdminVoter::ADMIN)]`** : le même contrôle que `MessengerMonitorController`.
- **`isCsrfTokenValid()` et `csrf_token()`**, sur le modèle de `SubscriptionsController::reauthorize` et `_reauthorize.html.twig`.
- **Messages flash de la session** (`addFlash()`, `app.flashes`) : c'est leur premier usage dans l'application, et la page les affiche elle-même.
- **Messenger** : `FailForSentry` est routé vers `async` (consommé en premier, `max_retries: 0`, sans transport d'échec). Le message échoue une fois et donne un seul événement. Il apparaît aussi dans l'historique de `/admin/messenger`.
- **Handler Monolog de type `service`** sur `Sentry\Monolog\Handler`. Son niveau est passé au constructeur, puisque `type: service` ignore `level`. Son `fillExtraContext`, faux par défaut, garde le contexte hors de l'événement.
- **`data_collection` du SDK** (`user_info`, `cookies`, `url_query_params`, `http_bodies`, `stack_frame_variables`) : la politique de collecte du client, qui remplace le mode legacy.
- **`register_error_handler: false` en test** : les gestionnaires d'erreurs PHP que le SDK installe restent après un test, et PHPUnit le signale comme risqué.
- **`ignore_exceptions`** du SDK, comparé par `is_a()` (`vendor/sentry/sentry/src/Client.php:405`) : il écarte `HttpExceptionInterface` et les exceptions de sécurité `AccessDeniedException` et `AuthenticationException`. Le listener d'erreurs du bundle capte chaque `kernel.exception` sans filtre (`ErrorListener::handleExceptionEvent`), donc chaque 404 et chaque 403 de la prod arrive aujourd'hui dans Sentry. Toutes les exceptions HTTP levées par `src/` sont des 4xx.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Bundle en prod seulement | La page n'aurait aucun client à interroger en dev, et aucun test ne pourrait vérifier les événements. |
| `SENTRY_RELEASE` dans le bloc `Env` de `docker-image-prod.nix` | Choix de l'utilisateur : la version suit l'application construite, pas seulement l'image. |
| Handler Monolog sur tous les canaux | Il enverrait deux fois chaque exception, par le log du framework et par le listener du bundle, ou bien il faudrait couper les listeners. |
| `LogToSentryIssueHandler` | Il ignore les entrées qui portent une exception, justement l'unique `error` de l'application (import partiel). |
| Contexte Monolog envoyé tel quel | Il enverrait le `did` de l'import partiel, contraire à la règle 10 du pitch. |
| Page rendue en réponse au POST | Un rechargement renverrait le formulaire et déclencherait un nouvel événement. |
| Consommer le message de test par `sync://` en test | L'exception du handler remonterait dans la requête et donnerait une 500 au lieu d'un retour sur la page. |

## Modèle de données

Aucun impact modèle.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Controller/SentryController.php` | Page `/admin/sentry` (GET) et actions `exception`, `worker`, `log` (POST, CSRF), réservées aux administrateurs. |
| `app/src/Admin/SentryTestException.php` | Exception des tests, au message explicite (« test of the Sentry integration from /admin/sentry »). |
| `app/src/Admin/FailForSentry.php` | Message Messenger du test en arrière-plan, sans donnée. |
| `app/src/Admin/FailForSentryHandler.php` | Handler qui lève `SentryTestException`. |
| `app/src/Admin/SentryTest.php` | Enum des trois tests (`exception`, `worker`, `log`) et de leur message. |
| `app/templates/admin/sentry.html.twig` | État (actif ou non), version (ou « non versionné »), messages flash, trois formulaires. |
| `app/tests/Fake/FakeSentryTransport.php` | Transport Sentry des tests : garde les événements, se vide entre deux tests. |
| `app/tests/Functional/SentryPageTest.php` | Accès (Bob, Alice, visiteur), état et version, GET sans événement, POST sans jeton refusé, 404 et 403 sans événement. |
| `app/tests/Functional/SentryTriggersTest.php` | Les trois déclenchements : un événement chacun, la release de test, sans utilisateur ni arguments de frames. |
| `app/tests/Integration/SentryLogsTest.php` | Handler Monolog : `error` sur `app` envoyé sans contexte, `warning` non envoyé, entrée d'un autre canal non envoyée. |
| `app/tests/Integration/SentryDataCollectionTest.php` | Politique de collecte du client : ni utilisateur, ni chaîne de requête, ni corps. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/config/bundles.php` | `SentryBundle` passe de `['prod' => true]` à `['all' => true]`. |
| `app/config/packages/sentry.yaml` | La config sort de `when@prod` (DSN, traçage coupé) et ajoute `ignore_exceptions` et `data_collection`. `when@test` branche `options.transport` sur `FakeSentryTransport` et coupe `register_error_handler`. |
| `app/config/packages/csrf_protection.yaml` | Jeton `admin_sentry` dans les `stateless_token_ids`, comme les autres formulaires. |
| `app/tests/Fake/FakeAtProtoNetwork.php` | `reset()` vide aussi `FakeSentryTransport`. |
| `app/config/packages/monolog.yaml` | Handler `sentry` (`type: service`, `channels: [app]`) dans tous les environnements. |
| `app/config/services.yaml` | Définition de `Sentry\Monolog\Handler` avec le hub et le niveau `error`, faute d'attribut possible sur une classe du vendor. |
| `app/config/packages/messenger.yaml` | Routage de `FailForSentry` vers `async`. `when@test` : transport `in-memory://` dédié et routage de `FailForSentry` vers lui. |
| `app/.env.test` | `SENTRY_DSN` fictif et `SENTRY_RELEASE` de test. |
| `app/translations/messages+intl-icu.en.yaml`, `app/translations/messages+intl-icu.fr.yaml` | Clés `admin.sentry.*` : titre, état, version, boutons, messages flash. |
| `infra/packages/app.nix` | Argument `version`. Le build écrit `SENTRY_RELEASE=${version}` dans `.env.prod.local` avant `composer dump-env prod`. |
| `flake.nix` | `tag` sort dans le `let` et est passé à `app` (`version = tag`) comme à `docker-image-prod`. |
| `AGENTS.md` | La page `/admin/sentry`, la version figée au build et le filtrage des erreurs 4xx, dans la ligne sur Sentry. |

## Hors scope

- **Envoi des avertissements** : le handler reste au niveau `error` (pitch, règle 9).
- **Logs de Sentry (`LogsHandler`) et breadcrumbs Monolog** : la story ne touche qu'aux issues.
- **Réglage de `send_default_pii` ou `data_collection`** : les valeurs par défaut ne joignent ni utilisateur ni IP, et les tests le vérifient.
- **Version hors build Nix** (`castor start`, `castor docker:up`) : pas de version, et la page le dit.

## Impacts transverses

- **Cloisonnement des données** : non, la page ne lit aucune donnée de compte.
- **Déclinaisons / thèmes** : non. La page étend `site.html.twig` comme les autres.
- **Traduction / i18n** : clés `admin.sentry.*` en anglais et en français, ICU, une clé par ligne (`.claude/rules/translations.md`).
- **API / exposition externe** : Sentry reçoit en plus les erreurs journalisées du canal `app` (sans contexte) et la version. Il ne reçoit plus les exceptions 4xx.
- **Droits d'accès** : `AdminVoter` existant, sans nouveau voter.
- **Emails / notifications** : non.
- **Migration de données** : aucune.
- **Comportement par défaut** : sans DSN (dev, CI), le client n'envoie rien, et le bundle chargé en dev ajoute seulement ses listeners.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `SentryController` (GET) | functional | Bob voit la page, l'état actif et la version de `.env.test`. Alice reçoit 403 et un visiteur est redirigé vers `/login`, sur la page et sur les trois POST. GET n'ajoute aucun événement. |
| `SentryController::exception` | functional | Avec le jeton : 500 et exactement un événement, qui porte `SentryTestException`, la release de test, sans utilisateur ni arguments de frames. Sans jeton : 403 et aucun événement. |
| `SentryController::worker`, `FailForSentryHandler` | functional | Redirection vers `/admin/sentry` avec le flash, aucun événement avant consommation. `messenger:consume <transport de test> --limit=1` produit exactement un événement `SentryTestException`. |
| `SentryController::log` | functional | Redirection avec le flash et un événement de niveau `error` au message de test, sans `monolog.context` ni donnée de compte. |
| `ignore_exceptions` | functional | Une 404 (adresse inconnue) et la 403 d'Alice n'ajoutent aucun événement. |
| Handler `sentry` | integration | `error` sur `app` avec `did` et `exception` en contexte : un événement avec l'exception et sans `did`. `warning` sur `app` : aucun événement. `error` sur `request` : aucun événement par le handler. |
| `data_collection` | integration | La politique du client ne collecte ni l'utilisateur, ni la chaîne de requête (`code` de `/oauth/callback`), ni le corps. La requête elle-même n'est pas observable en test : le SDK lie son intégration au noyau du premier test du processus. |
| `app.nix` (version) | manuel | `castor prod:build`, puis `bin/console sentry:test` dans le conteneur : l'événement reçu porte le commit court du tag de l'image. |

**Hors scope tests** :

- L'état « inactif » de la page n'est pas automatisé, puisque le DSN de test est toujours posé. Il se vérifie en dev par `castor start`, sans DSN.
- Aucun scénario e2e : la page est un formulaire sans JavaScript, et les tests fonctionnels couvrent ses parcours.
- La réception réelle par le Sentry de production se vérifie à la main après déploiement, avec les trois boutons.

## Ordre d'exécution

1. [x] **Bundle dans tous les environnements et transport des tests**
   - Objectif : client Sentry présent partout, événements capturés en test, 4xx ignorées.
   - Fichiers : `bundles.php`, `sentry.yaml`, `.env.test`, `tests/Fake/FakeSentryTransport.php`.
   - Vérification : `castor qa:phpunit` vert. Une 404 en test ne produit aucun événement, une exception en produit un.
   - Commitable seule : oui.

2. [x] **Erreurs journalisées vers Sentry, sans contexte**
   - Objectif : handler `sentry` sur `app` au niveau `error`, sans contexte.
   - Fichiers : `monolog.yaml`, `services.yaml`, `tests/Integration/SentryLogsTest.php`.
   - Vérification : `SentryLogsTest` vert.
   - Commitable seule : oui.

3. [x] **Page `/admin/sentry` et ses trois déclenchements**
   - Objectif : page d'état, actions POST avec CSRF, message de test sur `async`, flash et redirection.
   - Fichiers : `SentryController.php`, `src/Admin/*`, `templates/admin/sentry.html.twig`, traductions, `messenger.yaml`, `tests/Functional/SentryPageTest.php`.
   - Vérification : `SentryPageTest` vert. En dev, `castor start` puis `/admin/sentry` avec un DID de `ADMIN_DIDS` : « inactif », sans version.
   - Commitable seule : oui.

4. [x] **Version figée au build**
   - Objectif : `SENTRY_RELEASE` = commit court dans l'application construite par Nix.
   - Fichiers : `flake.nix`, `infra/packages/app.nix`, `AGENTS.md`.
   - Vérification : `castor prod:build`, puis `docker run` de l'image et `php bin/console debug:dotenv` ou `sentry:test` : la release est le tag de l'image.
   - Commitable seule : oui.

5. [x] **QA finale**
   - Objectif : `castor qa` vert (Mago, symfony-lsp, `lint:*`, traductions, suites `default` et `e2e`).
   - Fichiers : aucun.
   - Vérification : `nix develop -c castor qa`.
   - Commitable seule : non.

## Critères de sortie

- [x] En test, chaque exception non attrapée produit exactement un événement, et chaque 4xx aucun.
- [x] Une entrée `error` du canal `app` produit un événement sans les clés de contexte autres que `exception`, et une entrée `warning` n'en produit aucun.
- [x] Les événements de test portent la release de `.env.test`, sans utilisateur ni IP.
- [ ] L'image construite par `castor prod:build` porte `SENTRY_RELEASE` égal à son tag.
- [x] `nix develop -c castor qa` vert, sans nouvelle régression.
- [x] Mago et symfony-lsp sans nouveau diagnostic.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Le bundle chargé en test ralentit ou perturbe les 457 tests existants (listeners sur chaque requête) | faible | `FakeSentryTransport` n'envoie rien. La durée de `castor qa:phpunit` se compare avant et après l'étape 1. |
| `composer dump-env prod` ignore `.env.prod.local` dans le build Nix | faible | L'étape 4 le vérifie dans l'image. En repli, la ligne s'ajoute à `.env.prod` dans le bac à sable du build. |
| La dérivation `app` est reconstruite à chaque commit, même ceux qui ne touchent que `forge/` | certaine | C'est le choix assumé de l'utilisateur. L'image se reconstruisait déjà à chaque commit à cause de son tag. |
| Un `ignore_exceptions` trop large masque une vraie panne | faible | `src/` ne lève que des 4xx. Une 5xx levée plus tard comme `HttpException` serait ignorée : `AGENTS.md` le signale. |
| Un réglage de `fillExtraContext` ou du mode de collecte renvoie le contexte, l'URL complète ou les arguments des frames | faible | `SentryLogsTest`, `SentryTriggersTest` et `SentryDataCollectionTest` échouent dans ces trois cas. |

## Questions ouvertes

_(aucune)_
