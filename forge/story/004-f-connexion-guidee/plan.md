# Plan technique — Retrouver son compte par suggestions et le confirmer avant de partir chez son fournisseur

> **But** : figer le comment technique de la connexion guidée : composant de saisie, relais vers l'annuaire et le CDN de Bluesky, écran « Est-ce vous ? », limites de débit, ordre d'exécution.
> **Registre** : technique
> **Story** : `forge/story/004-f-connexion-guidee/`
> **Amont** : `pitch.md`

## Approche retenue

La page de connexion passe d'un formulaire Twig à un Live Component qui porte le champ, la liste de suggestions et la carte « Est-ce vous ? ». Le composant a deux états. En saisie, le champ alimente une LiveProp `query` modifiable avec un délai de 200 ms ; chaque rendu serveur demande les suggestions à l'annuaire de Bluesky par le client `atproto.client`, ce qui fait de RssBase le relais exigé par la règle 8. Continuer est une action Live qui confie à `GuidedLogin` la résolution du compte (`IdentityResolver`), de son issuer (`AuthorizationServerLocator::issuerOf`) et de son profil (nom affiché, CID de l'avatar, lus sur le PDS) ; le tout tient dans une LiveProp non modifiable, `AccountToConfirm`, et le composant bascule sur la carte. La carte d'un compte qui s'est déjà connecté, d'après la table `account`, n'a ni introduction, ni posts, ni ligne du fournisseur, et ses posts ne sont pas lus. « Oui, continuer » est une action Live : `ConfirmedDeparture::start()` résout à nouveau le DID, refuse si son PDS nomme un autre issuer que la carte, appelle `AuthorizationFlow::start` et renvoie la redirection vers le fournisseur. « Ce n'est pas moi » revient à la saisie.

La navigation au clavier ne passe pas par le serveur : un contrôleur Stimulus gère la combobox (flèches, Échap, préremplissage du champ, avatar et nom du compte choisi, attributs ARIA, annonce du nombre de suggestions). Le champ est en `data-live-ignore`, pour qu'aucun rendu n'écrase ce que le visiteur ou le contrôleur y a mis ; c'est le contrôleur qui en fait une combobox (rôle et attributs ARIA), car sans scripts aucune liste ne s'ouvre. Sans scripts, le composant rend un formulaire ordinaire dont l'action reste `POST /login` : `LoginController::start` ne change pas et part directement chez le fournisseur (règle 20). Les avatars de la liste et de la carte passent par une route `/avatars/{did}/{cid}` qui construit elle-même l'adresse de la miniature sur le CDN de Bluesky. Les deux relais, rendus du composant et avatars, sont limités par visiteur (une adresse IPv6 comptée par son /64), et les recherches de tous les visiteurs ont un plafond commun.

### Mécanismes mobilisés

- **Live Component** (`symfony/ux-live-component`, déjà installé, aucun composant à ce jour) : rendu serveur de la liste et de la carte, délai `debounce(200)` natif. Les routes `/_components` prennent les hôtes par langue des contrôleurs (`config/routes/ux_live_component.yaml`) : c'est la route, par son hôte, qui donne `_locale`, pas `LocaleDomainListener`. Les LiveProps non modifiables sont signées par Live, sans expiration : le navigateur ne peut pas changer le compte de la carte, mais peut la rejouer, d'où la nouvelle résolution au départ. Les requêtes du composant sont en POST, la valeur par défaut d'`AsLiveComponent`, ce qui garde les lettres tapées hors des journaux d'accès.
- **Action Live qui redirige** : « Oui, continuer » reçoit la `Request` en argument, comme une action de contrôleur, et renvoie la `RedirectResponse` de `AuthorizationFlow::start`, que le client Live suit par une navigation complète. La demande en attente (`AuthorizationFlow::PENDING`) s'écrit dans la session pendant cette requête de composant.
- **Contrôleur Stimulus** : la combobox demande une réponse immédiate à chaque touche, qu'un aller-retour serveur ne donne pas. Il dialogue avec le rendu Live par le DOM (options rendues avec `id`, handle, nom et URL d'avatar en attributs `data-`).
- **Client `atproto.client`** (`BoundedHttpClient` derrière `NoPrivateNetworkHttpClient`) pour l'annuaire et le CDN : mêmes garde-fous que le reste du réseau AT Protocol. `BoundedHttpClient` accepte désormais une limite de temps plus courte que la sienne, jamais une plus longue ; l'annuaire demande 1,5 s au total.
- **`symfony/rate-limiter`** (nouvelle dépendance, autorisée au cadrage) : fenêtres glissantes par `VisitorAddress` (l'adresse de `Request::getClientIp()`, une adresse IPv6 réduite à son /64), correcte en production derrière le proxy (`SYMFONY_TRUSTED_PROXIES=private_ranges`, `infra/packages/docker-image-prod.nix:93`), et un plafond commun `login_suggestions_total`. Stockage dans le pool de cache par défaut du limiteur.
- **Contrôleur et `access_control`** : la route des avatars et celle du composant sont ajoutées à la liste publique de `security.yaml`, qui refuse tout par défaut.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Tout en Live Component, flèches et Échap comprises | Un aller-retour serveur par touche, et le préremplissage du champ entre en conflit avec le rendu du modèle. |
| Contrôleur Stimulus et route qui rend un fragment HTML, sans Live | Réécrit à la main le délai, l'abandon des requêtes dépassées et la mise à jour du DOM que Live fournit. |
| Compte confirmé en session, POST puis redirection vers `/login/confirm` | Le cadrage veut l'écran sur la même page ; les LiveProps signées portent le compte sans état serveur. |
| Formulaire « Oui, continuer » qui re-résout le handle | Une seconde résolution (DNS, document DID, issuer) à chaque connexion ; écarté au profit des LiveProps. |
| Écran « Est-ce vous ? » aussi sans scripts | Demande un second chemin serveur et ses tests pour une minorité de visiteurs (règle 20 du pitch). |
| Avatars lus en `getBlob` sur le PDS de chaque compte | Image pleine taille (jusqu'à 1 Mo, au-delà des 256 Ko de `BoundedHttpClient`) et une résolution DID par avatar, soit jusqu'à 5 par frappe. |
| Avatars chargés directement par le navigateur | Révèle l'adresse IP du visiteur à Bluesky à chaque frappe (règle 8). |
| Pas de limite de débit | Un seul abus fait limiter l'adresse de RssBase chez Bluesky et coupe les suggestions de tous les visiteurs. |

## Modèle de données

Aucun schéma modifié. Rien n'est persisté : ni requête, ni compte choisi. Les compteurs du limiteur vivent dans le cache. La carte lit la table `account` existante (`AccountRepository::hasSignedIn()`, par l'index unique `uniq_account_did`). Le navigateur reçoit à la connexion le cookie `signed_in_before`, qui ne nomme aucun compte, et l'utilisateur en session garde le nom affiché de son profil.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/AtProto/Directory/AccountDirectory.php` | Appelle `app.bsky.actor.searchActorsTypeahead` (`limit=10`, 1,5 s) et garde les 5 premiers comptes ; rend `null` quand l'annuaire ne répond pas, pour que la page n'affiche alors aucun message. |
| `app/src/AtProto/Directory/Suggestion.php` | Un compte suggéré (DID, handle, nom affiché, CID de l'avatar ou rien), construit depuis la réponse de l'annuaire, qui écarte le label `!no-unauthenticated`, les handles et les DID invalides. |
| `app/src/AtProto/Cid.php` | Le CID d'un blob, validé avant d'entrer dans une adresse : partagé par l'annuaire, la route des avatars et le profil. |
| `app/src/AtProto/Profile/Profile.php` | Nom affiché et CID de l'avatar d'un compte, lus sur son PDS ; le nom coupé à 64 graphèmes, la limite du lexique. |
| `app/src/Security/AccountToConfirm.php` | Le compte de la carte, en chaînes simples, seule LiveProp du compte confirmé. |
| `app/src/Security/GuidedLogin.php` | Résout un handle en compte à confirmer (identité, issuer, nom du fournisseur, profil, connexion passée d'après la table `account`) ; ne lit pas les posts d'un compte masqué ou déjà connecté. |
| `app/src/Security/ConfirmedDeparture.php` | Vérifie la carte au départ (le compte est toujours chez le fournisseur qu'elle nomme) et lance l'autorisation ; séparé de `GuidedLogin`, que Mago limite à cinq dépendances. |
| `app/src/Security/LoginSuggestions.php` | Suggestions sous les limites `login_suggestions` et `login_suggestions_total` ; `null` au-delà. |
| `app/src/Security/VisitorAddress.php` | La clé d'un visiteur pour les limites : adresse IPv4 entière, IPv6 réduite à son /64. |
| `app/src/Security/ReturningVisitor.php` | Le cookie `signed_in_before` (valeur `1`, un an, sur le domaine du cookie de session pour les deux langues), posé à chaque connexion réussie et gardé à la déconnexion : seule la ligne du mot de passe en dépend (règle 22). |
| `app/templates/avatar/neutral.svg.twig` | L'image neutre que sert la route des avatars quand elle n'a pas de miniature. |
| `app/templates/components/Site/AtmosphereLink.html.twig` | Le lien vers atmosphereaccount.com avec sa marque, partagé par l'accueil et l'introduction de la connexion. |
| `app/src/Controller/AvatarController.php` | `GET /avatars/{did}/{cid}` : valide DID et CID, demande `cdn.bsky.app/img/avatar_thumbnail/plain/{did}/{cid}`, n'accepte que les types image, répond avec `nosniff`, une CSP `sandbox` et un cache public d'une semaine ; en cas d'échec ou de limite atteinte, sert l'image neutre sans cache long. |
| `app/src/Twig/Components/LoginForm.php` | Live Component : LiveProp `query`, suggestions, actions `continue`, `confirm` et `back`, compte confirmé dans la LiveProp `account`, erreurs de connexion de la story 002. |
| `app/templates/components/LoginForm.html.twig` | Titre et introduction de chaque état, champ, liste, ligne « Continuer avec « … » », carte « Est-ce vous ? », formulaire `POST /login` pour le chemin sans scripts. |
| `app/assets/controllers/handle_combobox_controller.js` | Rôle combobox et attributs ARIA du champ, flèches, Échap, clic, préremplissage, avatar et nom dans le champ, `aria-activedescendant`, envoi de la valeur du champ avec Continuer, focus au retour de « Ce n'est pas moi ». |
| `app/config/packages/rate_limiter.yaml` | Limiteurs `login_suggestions` (60 par minute), `login_suggestions_total` (500 par minute pour tous) et `avatars` (300 par minute), fenêtre glissante. |
| `app/tests/Unit/AtProto/Directory/AccountDirectoryTest.php` | Filtre du label, limite de 5, handle invalide, annuaire lent, injoignable ou en erreur. |
| `app/tests/Functional/AvatarTest.php` | En-têtes, type refusé, DID ou CID invalides, CDN en erreur, limite atteinte. |
| `app/tests/Functional/LoginSuggestionsComponentTest.php` | Rendu sous 2 caractères, liste, ligne « Continuer avec », sans annuaire, limites par visiteur, par /64 et pour tous, rendus en français. |
| `app/src/AtProto/Profile/Post.php` | Un post lu sur le PDS : clé de l'enregistrement, texte coupé à 300 graphèmes (la limite du lexique) et date RFC 3339 ; une réponse, un post sans texte ou l'enregistrement d'un autre compte n'en fait pas un. |
| `app/tests/Functional/LoginConfirmationComponentTest.php` | `continue`, carte, ses trois derniers posts, aucun pour un compte masqué, textes en français, carte sans introduction, posts ni ligne du fournisseur pour un compte déjà connecté, sans lecture de ses posts ; la table `account` vidée avant chaque test. |
| `app/tests/Unit/Security/AtProtoUserTest.php` | L'utilisateur revient de la session tel qu'il y est entré ; une session antérieure garde le CID de son avatar et n'a pas de nom. |
| `app/tests/Functional/ReturningVisitorTest.php` | Après une connexion sur le site français puis une déconnexion, la page anglaise n'a plus la ligne du mot de passe. |
| `app/tests/Functional/LoginDepartureComponentTest.php` | `confirm`, carte d'un compte parti depuis, fournisseur hors liste, `back`, erreurs. |
| `app/tests/Fake/FakeDirectory.php` | L'annuaire et le CDN du faux réseau : comptes avec et sans avatar, compte labellisé, lenteur. |
| `app/tests/ResetsRateLimiters.php` | Vide les compteurs des limiteurs au début d'un test. |
| `app/tests/Unit/AtProto/Profile/ProfileReaderTest.php` | Nom et avatar du profil, CID invalide, PDS injoignable ; remplace `AvatarLocatorTest.php`. |
| `app/tests/E2E/LoginSuggestionsBrowserTest.php` | Parcours au clavier et au clic jusqu'à « Mes flux », aucune requête du navigateur vers Bluesky, ARIA, Échap, « Ce n'est pas moi », date des posts au fuseau du navigateur. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/composer.json`, `app/composer.lock` | Ajouter `symfony/rate-limiter` ; `config/reference.php` et `config/schema.json` régénérés. |
| `infra/packages/app.nix` | Nouveau `vendorHash`, écrit par `make nix-hashes` après le changement du lock. |
| `app/src/AtProto/BoundedHttpClient.php` | Garder la plus courte des deux limites, celle de la requête ou la sienne, pour `timeout` et `max_duration`. |
| `app/src/AtProto/Profile/AvatarLocator.php` → `ProfileReader.php` | Devient le lecteur du profil : rend un `Profile` (nom affiché, CID), dont l'URL `getBlob` de l'en-tête se déduit comme aujourd'hui. |
| `app/src/AtProto/Identity/Handle.php` | `normalizeInput()` (le terme cherché) et `tryFromInput()` (le handle de la ligne « Continuer avec »). |
| `app/src/Security/AtProtoAuthenticator.php` | Garder dans l'utilisateur le CID de l'avatar et le nom affiché, lus à la connexion ; poser le cookie de `ReturningVisitor` sur la redirection qui suit la connexion. |
| `app/src/Repository/AccountRepository.php` | `hasSignedIn()` : le compte a-t-il une trace de connexion (règle 21) ; `SELECT 1 … LIMIT 1` sur l'index unique `uniq_account_did`. |
| `app/src/Controller/LoginController.php` | Passer `signed_in_before` à la page, sur le chemin avec scripts comme sur celui sans scripts. |
| `app/src/Security/AtProtoUser.php` | Le CID de l'avatar remplace son URL sur le PDS, et le nom affiché du profil s'y ajoute ; `__unserialize()` reprend les sessions ouvertes avant, qui portent encore `avatarUrl` et pas de nom. |
| `app/templates/components/Site/Header.html.twig` | L'avatar de l'en-tête passe par `/avatars/{did}/{cid}`, la même miniature que la liste et la carte. Connecté, l'en-tête n'a plus que l'avatar : le survol, le focus clavier ou le menu ouvert montrent le nom et le handle à sa gauche, sur un fond. Le compte entier ouvre le menu (un `<details>`, qui marche sans scripts), qui porte le sous-menu « Langue », qui nomme la langue actuelle et s'ouvre à gauche du menu (sous sa ligne sur un écran étroit), puis « Se déconnecter ». |
| `app/assets/controllers/local_date_controller.js` | Écrit la date des posts de la carte, et le libellé de leur lien, au fuseau horaire du navigateur : le serveur, en UTC, les daterait parfois de la veille ou du lendemain. |
| `app/assets/controllers/disclosure_controller.js` | Ferme un `<details>` sur Échap, en rendant le focus à son résumé, et sur un appui en dehors, comme le menu des langues ; Échap ferme d'abord un sous-menu, et fermer le menu ferme ses sous-menus. |
| `app/src/AtProto/Provider/ProviderCatalog.php` | Ajouter la recherche d'un fournisseur par issuer, pour la ligne « Eurosky (eurosky.social) ». |
| `app/templates/login/index.html.twig` | Remplacer titre, introduction et formulaire par le composant `LoginForm`, qui change de titre sur la carte ; les liens restent ; la ligne du mot de passe disparaît pour un navigateur qui s'est déjà connecté. |
| `app/templates/home/index.html.twig` | Le lien Atmosphere vient du composant `Site:AtmosphereLink`. |
| `app/config/packages/security.yaml` | Ajouter `^/avatars/` et la route du composant `LoginForm` à l'accès public. |
| `app/config/routes/ux_live_component.yaml` | Les routes des composants prennent les hôtes par langue des contrôleurs. |
| `app/config/services.yaml` | Paramètres des adresses de l'annuaire (`https://public.api.bsky.app`) et du CDN (`https://cdn.bsky.app`). |
| `app/translations/messages+intl-icu.en.yaml`, `app/translations/messages+intl-icu.fr.yaml` | Ligne « Continuer avec », message sans résultat, annonce du nombre de suggestions (pluriel ICU), carte « Est-ce vous ? », introduction « compte Atmosphere », date courte des posts (squelette ICU `ddMMyy`), « Options du compte » ; en français, espaces insécables avant la ponctuation haute. |
| `.castor/qa.php`, `.claude/rules/translations.md` | `castor qa:translations` refuse une espace ordinaire avant `; : ! ? » € %` ou après `«` dans les messages français, sauf le `::` qui ouvre un squelette ICU ; la règle l'écrit. |
| `app/phpunit.dist.xml` | Le navigateur de la suite `e2e` tourne au fuseau `Pacific/Pago_Pago` (UTC−11), loin de l'UTC de PHP. |
| `app/Makefile`, `.castor/qa.php` | La suite `e2e` a sa base, `var/data_e2e.db` : `castor qa` la lance en même temps que la suite `default`, et la carte d'Alice dépend des connexions enregistrées (règle 21). |
| `app/tests/Fake/FakeAtProtoNetwork.php`, `app/tests/Fake/FakeProviderRoute.php` | Le faux réseau délègue l'annuaire à `FakeDirectory` ; l'image de l'avatar devient une constante partagée. |
| `app/tests/Functional/AccountDisplayTest.php` | L'en-tête connecté : nom, handle, menu du compte avec le sous-menu des langues et « Se déconnecter », aucun autre lien ; compte sans profil : handle seul. |
| `app/tests/E2E/LoginBrowserTest.php`, `app/tests/Functional/LoginTest.php` | Le parcours du navigateur passe par la carte, puis par le menu du compte pour changer de langue et se déconnecter ; la page sans scripts n'a ni rôle combobox, et son introduction nomme Atmosphere. |
| `forge/story/004-f-connexion-guidee/pitch.md` | Réaligné au plan : règle 12 (label `!no-unauthenticated`), règles 13 et 20, critère sans scripts. |

## Hors scope

- **Cache serveur des recherches** : chaque rendu interroge l'annuaire. À mesurer avant d'en ajouter un.
- **Repli sur le blob du PDS quand le CDN n'a pas la miniature** : l'image neutre suffit (règle 15).
- **Limite de débit sur `POST /login`** et sur la résolution de handle de l'action `continue` : déjà le cas avant cette story, à traiter dans une story technique si besoin.
- **Refonte de `LoginController::start`** : il reste le chemin sans scripts, tel quel.

## Impacts transverses

- **Cloisonnement des données** : seuls des profils et des posts publics sont lus. La carte dit à tout visiteur qui tape un handle si ce compte s'est déjà connecté à RssBase (règle 21, arbitrage de l'utilisateur).
- **Déclinaisons / thèmes** : non.
- **Traduction / i18n** : nouvelles clés `login.*` et `account.menu` dans les deux fichiers ICU ; les rendus Live prennent la langue de l'hôte par leurs routes localisées, comme les contrôleurs.
- **API / exposition externe** : deux routes publiques nouvelles, celle du composant et `/avatars/{did}/{cid}`, sur les deux hôtes de langue. Aucune ne relaie une adresse fournie par le visiteur : l'annuaire et le CDN sont des hôtes fixes de la configuration.
- **Droits d'accès** : `access_control` étendu à ces deux routes ; un utilisateur connecté qui ouvre `/login` reste redirigé (`LoginController::show`).
- **Emails / notifications** : non.
- **Migration de données** : aucune.
- **Comportement par défaut** : sans scripts, `POST /login` comme aujourd'hui. Sans annuaire, liste vide sans message, carte affichée.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/AtProto/Directory/AccountDirectory.php` | unit | 5 comptes au plus ; label `!no-unauthenticated` écarté ; handle `handle.invalid` ou DID invalide écarté ; CID extrait de l'URL d'avatar, absent sans avatar ; réponse lente au-delà de 1,5 s, erreur HTTP ou injoignable : `null`. |
| `app/src/AtProto/BoundedHttpClient.php` | unit | Une limite plus courte demandée par la requête est gardée ; une plus longue est ramenée à celle du client. |
| `app/src/Controller/AvatarController.php` | functional | Miniature servie avec son type, `nosniff`, CSP `sandbox`, cache d'une semaine ; DID ou CID hors syntaxe : 404 sans requête sortante ; type non image ou CDN en erreur : image neutre ; limite `avatars` atteinte : image neutre ; aucune requête vers un autre hôte que le CDN. |
| `app/src/Twig/Components/LoginForm.php` (`LoginSuggestionsComponentTest`) | functional (`InteractsWithLiveComponents`) | Sous 2 caractères, ni liste ni appel à l'annuaire ; liste et ligne « Continuer avec « … » » (complément `.bsky.social`) ; message sans résultat ; annuaire injoignable : ni liste ni message ; limites par visiteur, par /64 en IPv6 et pour tous : ni liste ni appel ; rendus du site français en français. |
| `app/src/Twig/Components/LoginForm.php` (`LoginConfirmationComponentTest`) | functional (`InteractsWithLiveComponents`) | `continue` rend la carte avec nom, avatar et « Eurosky (…) », ou le domaine seul hors du catalogue ; sans profil : handle et image neutre ; handle introuvable et fournisseur injoignable : erreurs de la story 002, saisie gardée ; `confirm` redirige vers le serveur d'autorisation du faux réseau ; carte d'un compte parti depuis chez un autre fournisseur : pas de départ, erreur générique ; `back` rend la saisie. |
| `app/src/Twig/Components/LoginForm.php` (`LoginConfirmationComponentTest`, suite) | functional (`InteractsWithLiveComponents`) | Trois derniers posts, date courte et lien vers bsky.app ; aucun pour un compte masqué ; compte déjà connecté (table `account` vidée avant chaque test) : ni introduction, ni posts, ni ligne du fournisseur, et aucune lecture de posts. |
| `app/src/Security/ReturningVisitor.php` | functional | Connexion sur le site français, déconnexion, puis page anglaise sans la ligne du mot de passe. |
| `app/templates/components/Site/Header.html.twig` | functional + E2E | `AccountDisplayTest` : nom, handle, sous-menu des langues et « Se déconnecter » dans un `<details>`, aucun autre lien ; `LoginBrowserTest` : nom révélé au survol, curseur main, changement de langue et déconnexion par le menu. |
| `app/src/Security/AtProtoUser.php` | unit | Aller-retour par la session avec le nom ; session antérieure sans nom. |
| `app/tests/E2E/LoginSuggestionsBrowserTest.php` | E2E | « ali » propose Alice avec son avatar ; flèche bas préremplit, Entrée affiche la carte, dont le dernier post est daté du 22 au fuseau UTC−11 du navigateur (23 en UTC), « Oui, continuer », approbation, « Mes flux » ; Entrée sans flèche valide la saisie telle quelle ; clic préremplit sans partir ; Échap ferme ; « Ce n'est pas moi » rend la saisie et le focus ; `role="combobox"`, `aria-expanded`, `aria-activedescendant` et l'annonce du nombre ; aucune requête du navigateur vers `*.bsky.app` ; aucune erreur de console. |
| `app/tests/Functional/LoginTest.php`, `LoginFailureTest.php` (existants) | functional | Tests de `POST /login` inchangés : ils couvrent le chemin sans scripts. La page sans scripts n'a pas de rôle combobox et son introduction nomme Atmosphere. |
| `app/src/AtProto/Profile/ProfileReader.php` | unit | Trois derniers posts, réponses, autres comptes et clés hors syntaxe écartés ; texte et nom coupés aux limites du lexique ; nom et CID lus sur le PDS, URL `getBlob` de l'en-tête ; CID invalide ; PDS injoignable. |

**Hors scope tests** :

- Pas de test contre le vrai annuaire de Bluesky : le faux réseau répond, la forme de la réponse a été relevée le 2026-11-24 (`did`, `handle`, `displayName`, `avatar`, `labels`).
- Pas de test du mode worker de FrankenPHP : le composant et le relais ne gardent aucun état entre deux requêtes, la suite `e2e` passe par le noyau de test (`forge/stack.md`).
- Pas de test d'accessibilité outillé (axe ou équivalent) : les attributs ARIA et le parcours clavier sont vérifiés dans le test E2E.

## Ordre d'exécution

1. [x] **Limiteur de débit**
   - Objectif : `symfony/rate-limiter` installé, limiteurs `login_suggestions` et `avatars` déclarés.
   - Fichiers : `app/composer.json`, `app/composer.lock`, `app/symfony.lock`, `app/config/packages/rate_limiter.yaml`, `infra/packages/app.nix`.
   - Vérification : `bin/console debug:config rate_limiter` ; `castor prod:build` met à jour le `vendorHash`.
   - Commitable seule : oui.

2. [x] **Annuaire et limite de temps courte**
   - Objectif : une requête rend au plus 5 suggestions filtrées, ou une liste vide.
   - Fichiers : `AccountDirectory.php`, `Suggestion.php`, `BoundedHttpClient.php`, `services.yaml`, `FakeAtProtoNetwork.php`, tests unitaires.
   - Vérification : `castor qa:phpunit` sur les tests unitaires de l'annuaire et du client borné.
   - Commitable seule : oui.

3. [x] **Relais des avatars**
   - Objectif : `/avatars/{did}/{cid}` sert la miniature ou l'image neutre, sous limite de débit.
   - Fichiers : `AvatarController.php`, `security.yaml`, `FakeAtProtoNetwork.php`, `AvatarTest.php`.
   - Vérification : `AvatarTest` vert ; `bin/console debug:router` montre la route sur les deux hôtes.
   - Commitable seule : oui.

4. [x] **Profil et nom du fournisseur**
   - Objectif : nom affiché et CID d'un compte lus sur son PDS, fournisseur retrouvé par issuer ; l'avatar de l'en-tête passe par le relais.
   - Fichiers : `AvatarLocator.php`, `Profile.php`, `AtProtoAuthenticator.php`, `ProviderCatalog.php`, tests de `AvatarLocatorTest.php` adaptés.
   - Vérification : `AvatarLocatorTest`, `AccountDisplayTest` et `LoginBrowserTest` verts.
   - Commitable seule : oui.

5. [x] **Composant `LoginForm` et carte « Est-ce vous ? »**
   - Objectif : saisie, liste, carte et actions rendues côté serveur ; chemin sans scripts inchangé.
   - Fichiers : `LoginForm.php`, `GuidedLogin.php`, `LoginSuggestions.php`, `AccountToConfirm.php`, `LoginForm.html.twig`, `login/index.html.twig`, `security.yaml`, traductions, `LoginSuggestionsComponentTest.php`, `LoginConfirmationComponentTest.php`.
   - Vérification : les deux tests du composant, `LoginTest` et `LoginFailureTest` verts ; `castor qa` (traductions comprises).
   - Commitable seule : oui.

6. [x] **Combobox au clavier**
   - Objectif : flèches, Échap, clic, préremplissage, avatar dans le champ, ARIA et annonce.
   - Fichiers : `handle_combobox_controller.js`, `LoginForm.html.twig`, traductions.
   - Vérification : parcours à la main sur `http://rssbase.localhost:8000/login` avec `castor start`.
   - Commitable seule : oui.

7. [x] **Test de bout en bout et QA finale**
   - Objectif : les critères d'acceptation du pitch vérifiés dans un navigateur.
   - Fichiers : `LoginSuggestionsBrowserTest.php`, `FakeAtProtoNetwork.php`.
   - Vérification : `nix develop -c castor qa` vert.
   - Commitable seule : oui.

## Critères de sortie

- [x] `nix develop -c castor qa` vert : Mago, symfony-lsp, `lint:*`, contrôle des traductions, suites PHPUnit `default` et `e2e`.
- [x] Le test E2E prouve qu'aucune requête du navigateur ne part vers un hôte de Bluesky pendant la recherche et sur la carte.
- [x] `/avatars/{did}/{cid}` refuse un DID ou un CID hors syntaxe sans requête sortante, et ne demande jamais un autre hôte que le CDN configuré.
- [x] Au-delà de la limite `login_suggestions`, le composant rend une liste vide sans appeler l'annuaire ; au-delà de la limite `avatars`, la route sert l'image neutre.
- [x] Les tests existants de `POST /login` passent sans modification.
- [x] `castor prod:build` construit l'image après la mise à jour du `vendorHash`.
- [x] Une requête SQL ajoutée, `AccountRepository::hasSignedIn()` : `EXPLAIN QUERY PLAN` sur 20 000 comptes, `SEARCH account USING COVERING INDEX uniq_account_did`.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Un rendu Live écrase la saisie ou le préremplissage du champ | moyenne | Champ en `data-live-ignore` ; préremplissage sans événement `input`, donc sans nouvelle recherche ; vérifié dans le test E2E. |
| Le cookie de session écrit pendant l'action Live `confirm` (requête `fetch`) n'est pas gardé avant la navigation vers le fournisseur | moyenne | Parcours complet jusqu'à « Mes flux » dans le test E2E, sur `rssbase.localhost` comme `LoginBrowserTest`. |
| L'annuaire de Bluesky change sa réponse, ses quotas ou ferme l'accès public | moyenne | Toute réponse inattendue rend une liste vide (règle 9) ; la connexion par handle complet ne dépend pas de l'annuaire. |
| Les relais servent de proxy ouvert ou font limiter l'adresse de RssBase chez Bluesky | moyenne | Hôtes fixes, DID et CID validés, limites `login_suggestions` et `avatars` par adresse IP, réponse bornée par `BoundedHttpClient`. |
| Un visiteur modifie les LiveProps du compte confirmé | faible | LiveProps non modifiables, signées par Live ; au retour, `AuthorizationFlow::confirmedIdentity` vérifie que le DID autorisé est celui demandé. |
| Le CDN n'a pas la miniature d'un compte hors de l'index de Bluesky | moyenne | Image neutre (règle 15). |
| Le changement de `composer.lock` casse la construction de l'image de production | faible | `castor prod:build` réécrit le `vendorHash` ; critère de sortie dédié. |

## Questions ouvertes

_(aucune)_
