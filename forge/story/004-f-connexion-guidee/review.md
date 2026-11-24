# Review — Retrouver son compte par suggestions et le confirmer avant de partir chez son fournisseur

> **But** : juger le diff au regard de l'intention, dire si on commite, et ce qui bloque.
> **Registre** : technique
> **Story** : `forge/story/004-f-connexion-guidee/`
> **Amont** : `plan.md` · `pitch.md`
> **Diff examiné** : branche `feat/connexion-guidee` contre `main`, 13 commits, 50 fichiers, +2886 / −146 lignes (dont `composer.lock`, `reference.php` et `schema.json` régénérés)

## Synthèse

- **Bloquants restants** : 0 / 0
- **Importants restants** : 0 / 3
- **Mineurs restants** : 0 / 3
- **Statut** : **PRÊT À COMMITER**

Tout est corrigé dans la passe (commits `e371d37` à `13e5445`, `castor qa` vert : 163 tests, 7 E2E). Le fichier reste pour la section « Hors review ». Prochaine étape : `/forge:sync`, puis `/forge:commit`.

## Bloquants

_(aucun)_

## Importants

- [x] **[SECU] La carte se rejoue sans limite de temps : un ancien hébergeur peut connecter un compte qu'il n'héberge plus** — `app/src/Security/GuidedLogin.php:60` — Live signe les props sans expiration ni lien avec la session, et `start()` part chez l'issuer enregistré quand la carte a été produite. Au retour, `AuthorizationFlow::confirmedIdentity()` (`app/src/Security/AuthorizationFlow.php:117`) ne compare que le DID. Avant cette story, résolution et départ se faisaient dans la même requête. Scénario : l'opérateur de pds.evil garde les props de la carte d'un compte qu'il héberge, le compte déménage, l'opérateur poste plus tard `confirm` avec ces props, son serveur d'autorisation répond `sub` = ce DID, et RssBase ouvre une session à ce nom. Corrigé (`e371d37`) : `start()` résout à nouveau le DID et refuse quand son PDS nomme un autre issuer que la carte ; test `testACardWhoseAccountHasMovedSinceDoesNotLeave`, en échec avant le correctif (302).
- [x] **[SECU] La limite par adresse se contourne en IPv6 et rien ne plafonne le total vers Bluesky** — `app/src/Security/LoginSuggestions.php:36`, `app/src/Controller/AvatarController.php:73` — la clé est l'adresse complète, et un client IPv6 dispose d'un /64 entier. Un seul client peut donc encore faire limiter l'adresse de RssBase chez Bluesky, ce que la limite devait empêcher (plan, §Mécanismes mobilisés). Corrigé (`2aecf91`) : `VisitorAddress` compte une adresse IPv6 par son /64, et `login_suggestions_total` plafonne les recherches de tous les visiteurs à 500 par minute, faute de quota publié par Bluesky ; test paramétré `testPastALimitTheFieldHasNoListAndAsksNothing`, en échec avant le correctif pour les deux nouveaux cas.
- [x] **[TEST] Le critère « fournisseur hors de la liste : domaine seul » n'est vérifié par aucun test** — `app/tests/Functional/LoginConfirmationComponentTest.php:36` — en test, tous les fournisseurs du catalogue mènent au faux serveur d'autorisation, donc seule la forme « Eurosky (auth.fake.test) » est couverte. Corrigé (`e371d37`) : `testAProviderOutsideTheCatalogIsNamedByItsDomain`.

## Mineurs

- [x] **[ROBUSTESSE] Le relais des avatars garde les limites de temps de 5 s et 10 s** — `app/src/Controller/AvatarController.php:78` — 300 requêtes par minute et par adresse sur un CDN lent peuvent occuper les workers. Corrigé (`7d72dcd`) : 3 secondes au plus.
- [x] **[ROBUSTESSE] Une carte sans compte valide affiche « fournisseur injoignable »** — `app/src/Twig/Components/LoginForm.php:114` — `AccountNotFound` y prend le message d'un fournisseur injoignable. Corrigé (`e371d37`) : `LoginFailure::failed()` pour une carte invalide ou un compte parti.
- [x] **[A11Y] Sans scripts, le champ s'annonce comme une combobox dont la liste ne s'ouvre jamais** — `app/templates/components/LoginForm.html.twig:32` — `role="combobox"`, `aria-autocomplete` et `aria-controls` sont écrits dans le HTML. Corrigé (`13e5445`) : le contrôleur les pose quand le champ se connecte ; `LoginTest` vérifie leur absence sans scripts.

## Points positifs

- **Relais fermés** : l'annuaire et le CDN sont des hôtes fixes de la configuration. DID et CID sont validés par la route et par `Did`/`Cid`, aucun ne laisse passer `/`. `BoundedHttpClient` refuse les redirections derrière `NoPrivateNetworkHttpClient`, et seuls jpeg, png et webp sont relayés.
- **Requêtes Live** : Live 3.8 ignore une requête sans `X-Requested-With`, ce qui impose un preflight CORS que rien ne satisfait. Toutes les requêtes du composant sont en POST, donc les lettres tapées restent hors des journaux d'accès.
- **XSS** : les seuls `|raw` portent sur un SVG statique et sur des messages dont le seul paramètre est le composant `AtmosphereLink`. Noms affichés, handles et terme recherché sont échappés, et le JavaScript n'écrit que par `textContent` et `setAttribute`.
- **Dégradation** : annuaire absent, lent ou au-delà de la limite, la liste disparaît sans message, et le chemin sans scripts n'a pas bougé (tests existants de `POST /login` verts sans modification).
- **Couverture** : faux annuaire réaliste (`FakeDirectory`, lenteur, panne, compte masqué), test de bout en bout qui vérifie qu'aucune requête du navigateur ne part vers Bluesky, et le test qui a fait apparaître puis corriger la perte du français dans les rendus du composant.

## Hors review (à vérifier en environnement réel)

- `ATPROTO_CLIENT_PRIVATE_JWK` absent de la production : la carte s'affichera, mais le retour du fournisseur vers `127.0.0.1` échouera tant que la clé n'est pas posée dans Dokploy.
- Si l'enregistrement Cloudflare de rssbase.io est en mode proxy, `getClientIp()` rend l'adresse du point de présence Cloudflare, publique, que `private_ranges` ne couvre pas : tous les visiteurs d'un même point partageraient 60 recherches par minute. Vérifier avec `flarectl dns list --zone rssbase.io`, et faire confiance aux plages de Cloudflare au besoin.
- Le préréglage `avatar_thumbnail` du CDN et la forme de la réponse de `searchActorsTypeahead` ont été relevés le 2026-11-24 sur une requête neutre : les revoir sur un compte d'un autre fournisseur (Eurosky) en production.
- `continue` et `confirm` résolvent un handle sans limite de débit, comme `POST /login` avant cette story (plan, §Hors scope).
