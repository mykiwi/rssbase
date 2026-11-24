# Review — Retrouver son compte par suggestions et le confirmer avant de partir chez son fournisseur

> **But** : juger le diff au regard de l'intention, dire si on commite, et ce qui bloque.
> **Registre** : technique
> **Story** : `forge/story/004-f-connexion-guidee/`
> **Amont** : `plan.md` · `pitch.md`
> **Diff examiné** : seconde passe, `6b35277..2c108ec` sur `feat/connexion-guidee` (après la première review et la première clôture) : 22 commits, 45 fichiers hors `forge/`, +1092 / −245 lignes. Inclut six commits hors story portés par la branche : coffre des secrets, extension sodium, domaine de `DEFAULT_URI`, `symfony/ux-live-component` 3.8.1, `autocomplete=off`.

## Synthèse

- **Bloquants restants** : 0 / 0
- **Importants restants** : 0 / 1
- **Mineurs restants** : 2 / 4
- **Statut** : **PRÊT À COMMITER**

L'important et deux mineurs sont corrigés dans la passe (commits `2b14180` à `0862195`, `castor qa` vert : 174 tests, 7 E2E). Le libellé de la navigation connectée et la limite de `continue` restent ouverts ; le fichier les garde, avec la section « Hors review ». Prochaine étape : `/forge:sync`, puis `/forge:commit`.

## Bloquants

_(aucun)_

## Importants

- [x] **[TEST] Les tests de la carte supposent Alice inconnue pendant que la suite `e2e` la connecte, en parallèle, dans la même base** — `app/tests/Functional/LoginConfirmationComponentTest.php:33` — `castor qa` lance les suites `default` et `e2e` en parallèle (`.castor/qa.php:37-45`), toutes deux en `APP_ENV=test`, donc sur `var/data_test.db`. `LoginBrowserTest` et `LoginSuggestionsBrowserTest` enregistrent la connexion d'Alice (`AccountRepository::recordLogin()`) à tout moment de leur exécution. Si l'une tombe entre le `DELETE FROM account` du `setUp()` et l'action `continue`, la carte d'Alice perd son introduction, ses posts et la ligne du fournisseur (règle 21), et les quatre tests qui les vérifient échouent. Corrigé (`2b14180`), au choix de l'utilisateur : la suite `e2e` a sa base, `var/data_e2e.db`, migrée par `app/Makefile` et passée par `castor qa:e2e`. Une exécution de la suite `e2e` laisse vide la table `account` de `var/data_test.db` ; Alice y était enregistrée avant le correctif. La concurrence elle-même n'a pas de test qui la reproduise à coup sûr.

## Mineurs

- [x] **[ROBUSTESSE] Les textes lus sur le PDS ne sont pas bornés** — `app/src/AtProto/Profile/Post.php:30`, `app/src/AtProto/Profile/Profile.php:30` — un PDS peut rendre un texte de post ou un nom affiché jusqu'à la limite de réponse de `BoundedHttpClient` (256 Ko). Les posts voyagent dans la LiveProp signée `account` à chaque requête du composant, et le nom reste dans la session de l'utilisateur. Corrigé (`2682d5f`) : texte d'un post coupé à 300 graphèmes, nom affiché à 64, les limites du lexique de Bluesky ; test `testTextsLongerThanTheLexiconAllowsAreCutToItsLimits`, en échec avant le correctif.
- [x] **[UX] La date des posts suit le fuseau du serveur, UTC en production** — `app/translations/messages+intl-icu.fr.yaml:33` — `date.timezone = UTC` (`infra/packages/docker-image-prod.nix:24`) : un post publié à Paris entre minuit et 1 h (2 h l'été) s'affiche à la veille. Corrigé (`0862195`) : le contrôleur Stimulus `local-date` écrit la date et le libellé du lien au fuseau du navigateur, la carte n'existant qu'avec JavaScript ; le navigateur de la suite `e2e` tourne à UTC−11, et `LoginSuggestionsBrowserTest` attend « 11/22/26 » pour un post du 23 à 9 h UTC, en échec avant le correctif.
- [ ] **[A11Y] Connecté, la navigation de l'en-tête s'annonce « Ailleurs » mais ne contient que le compte** — `app/templates/components/Site/Header.html.twig:41` — le libellé décrivait les liens vers le changelog, le code source et Bluesky, retirés pour un utilisateur connecté. Un lecteur d'écran annonce « Ailleurs, navigation » devant le menu du compte. Donner un autre libellé quand l'utilisateur est connecté, ou sortir le compte de cette navigation.
- [ ] **[SECU] La carte dit si un compte a utilisé RssBase, et `continue` n'a pas de limite de débit** — `app/src/Twig/Components/LoginForm.php:90` — la révélation est voulue (règle 21, arbitrage de l'utilisateur), mais sans limite n'importe qui peut tester une liste de handles à la chaîne. La dette n° 4 du `report.md` couvre désormais ce cas : une limite par visiteur sur `continue`, comme `login_suggestions`, le bornerait.

## Points positifs

- **Clés de post contrôlées** : `Post::rkeyOf()` n'accepte qu'un enregistrement de l'account de la carte, dans la syntaxe des clés d'enregistrement ; le lien vers bsky.app se construit sur le DID, pas sur le handle, et un URI d'un autre compte ou `../evil` est écarté (test unitaire).
- **Aucune lecture inutile** : la carte d'un compte déjà connecté ne demande pas ses posts au PDS, et le test le vérifie sur les requêtes du faux réseau.
- **Sessions existantes préservées** : `AtProtoUser::__unserialize()` reprend les sessions qui portent encore `avatarUrl` et n'ont pas de nom, sans passer outre le constructeur ; test sur une chaîne sérialisée de l'ancien format.
- **Menu du compte sans JavaScript** : un `<details>` ouvre le menu, le sous-menu des langues et « Se déconnecter » sans scripts ; le contrôleur `disclosure` n'ajoute que Échap et l'appui en dehors, et Échap ferme le sous-menu avant le menu.
- **Requête mesurée** : `hasSignedIn()` est un `SELECT 1 … LIMIT 1` sur l'index unique `uniq_account_did`, avec son `EXPLAIN QUERY PLAN` sur 20 000 comptes.
- **Coffre des secrets** : seule la clé publique de chiffrement est commitée ; `prod.decrypt.private.php` reste hors de Git.

## Hors review (à vérifier en environnement réel)

- Production : `SYMFONY_DECRYPTION_SECRET` doit être posé dans Dokploy avant le déploiement, sinon l'image refuse de démarrer ; la clé du client OAuth est maintenant dans le coffre.
- Les utilisateurs connectés avant le déploiement voient leur handle sans leur nom jusqu'à leur prochaine connexion (dette n° 6 du `report.md`).
- Si l'enregistrement Cloudflare de rssbase.io est en mode proxy, `getClientIp()` rend l'adresse du point de présence Cloudflare, publique, que `private_ranges` ne couvre pas : tous les visiteurs d'un même point partageraient 60 recherches par minute. Vérifier avec `flarectl dns list --zone rssbase.io`, et faire confiance aux plages de Cloudflare au besoin.
- Le préréglage `avatar_thumbnail` du CDN et la forme de la réponse de `searchActorsTypeahead` ont été relevés le 2026-11-24 sur une requête neutre : les revoir sur un compte d'un autre fournisseur (Eurosky) en production.
