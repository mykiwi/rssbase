# Review — Vérifier depuis l'administration que les erreurs de production arrivent dans Sentry, avec leur version

> **But** : juger le diff au regard de l'intention — dire si on commite, et ce qui bloque.
> **Registre** : technique
> **Story** : `forge/story/006-f-test-integration-sentry/`
> **Amont** : `plan.md` · `pitch.md`
> **Diff examiné** : branche `feat/test-integration-sentry` contre `main`, 5 commits, 28 fichiers, ~930 lignes ajoutées

## Synthèse

- **Bloquants restants** : 0 / 0
- **Importants restants** : 0 / 2
- **Mineurs restants** : 0 / 1
- **Statut** : **PRÊT À COMMITER**

Les trois findings sont corrigés sur la branche (`e561b0d`, `251646c`) : `/forge:sync`, puis le merge.

## Bloquants

_(aucun)_

## Importants

- [x] **[SECU] Les événements de production portent les arguments des fonctions, l'URL complète et le corps des formulaires** — `app/config/packages/sentry.yaml:5` — Sans `data_collection`, le SDK reste en mode legacy. Il joint l'URL avec sa chaîne de requête (le `code` d'autorisation de `/oauth/callback`, que `App\Log\RedactAuthorizationCode` retire pourtant des journaux) et le corps des POST (handle de connexion, adresse d'un flux). La prod garde aussi `zend.exception_ignore_args` à `0` (`infra/packages/docker-image-prod.nix`, `phpIni`), donc chaque frame porte ses arguments : DID, handles, codes et jetons non marqués `#[\SensitiveParameter]`. C'est contraire à l'alignement vision et à la règle 10 du pitch (« ni compte ni adresse IP »). Le problème vient de `bcf340b`, mais c'est le périmètre de la story. Action : activer `data_collection` avec `user_info: false`, `stack_frame_variables: false`, `url_query_params` coupé, `http_bodies: []` et `cookies` coupés, puis tester que les frames d'un événement n'ont plus de `vars`. Corrigé dans `e561b0d` : `data_collection` restrictif dans `sentry.yaml`. Le test de l'exception échoue sur les `vars` des frames et `SentryDataCollectionTest` échoue sur la chaîne de requête sans le réglage.
- [x] **[TEST] Les assertions « sans IP » et « sans DID » sur la requête ne prouvent rien** — `app/tests/Functional/SentryTriggersTest.php:45` — `RequestIntegration::setupOnce()` installe un processeur global une fois par processus PHP, lié au `RequestStack` du premier noyau. En test, chaque test crée un nouveau noyau : `$event->getRequest()` vaut toujours `[]`, et les deux assertions passent quel que soit le réglage. Action : remplacer ces assertions par une vérification qui échoue réellement quand la donnée part, par exemple les `vars` des frames et la politique de collecte du client, ou les retirer en le disant. Corrigé dans `e561b0d` : assertions remplacées par les `vars` des frames, et la politique du client est vérifiée par `tests/Integration/SentryDataCollectionTest.php`, dont le docblock dit pourquoi la requête n'est pas observable.

## Mineurs

- [x] **[STYLE] La boucle des trois formulaires branche sur chaque cas** — `app/templates/admin/sentry.html.twig:28` — Le `for` suivi d'un `if`/`elseif` par cas n'apporte rien sur trois formulaires écrits en dur, et le nom de route calculé (`'admin_sentry_' ~ test`) échappe à la vérification des routes de symfony-lsp. Écrire les trois `<li>` explicitement. Corrigé dans `251646c`.

## Points positifs

- **Fail-first réel sur le bug des 4xx** : les trois tests de `SentryPageTest` échouent sans `ignore_exceptions` et passent avec. Le bug de prod est prouvé, pas supposé.
- **Contre-essais qui ont changé la conception** : le test du DID a révélé que le processeur prévu était inutile (`fillExtraContext` faux par défaut), et le processeur a été retiré au lieu d'être gardé « au cas où ».
- **Un seul événement par panne** : les canaux du framework restent hors du handler Monolog, et les tests comptent exactement un événement pour l'exception, le worker et le journal.
- **Le worker testé de bout en bout** : `messenger:consume` sur le transport en mémoire passe par le `MessengerListener` réel, pas par un appel direct au handler.

## Hors review (à vérifier en environnement réel)

- Après déploiement, les trois boutons de `/admin/sentry` en prod : un événement chacun, avec le commit court en release et sans chaîne de requête, corps ni arguments de frames.
- La page en dev sans DSN (`castor start`) : « Inactif » et « Non versionné ».
