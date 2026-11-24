# Plan technique — S'abonner à des flux depuis RssBase et garder ses abonnements dans son compte AT Protocol

> **But** : figer comment RssBase écrit et lit les abonnements dans le PDS de l'utilisateur, importe ceux de Skyreader en arrière-plan, ouvre les adresses saisies et publie son lexicon.
> **Registre** : technique
> **Story** : `forge/story/003-f-abonnement-flux/`
> **Amont** : `pitch.md`

## Approche retenue

Aucune donnée d'abonnement ne vit dans la base de RssBase. « Mes flux » relit à chaque rendu une seule collection publique du PDS de
l'utilisateur, `io.rssbase.feed.subscription`, par `com.atproto.repo.listRecords` anonyme, 100 records par page, curseurs suivis jusqu'au
bout. La liste est dédoublonnée par l'adresse normalisée de `feedUrl` et classée par `createdAt` décroissant. Toutes les écritures passent par
`com.atproto.repo.applyWrites` : une création pour s'abonner ou « Annuler », une suppression pour se désabonner, des lots pour l'import et
son annulation. Le client du dépôt signe chaque écriture d'une preuve DPoP liée au jeton d'accès (`ath`), avec le nonce propre au PDS,
distinct de celui du serveur d'autorisation et gardé en session. Il relance une fois sur `use_dpop_nonce`. Après un échec
d'écriture, le record est relu par `com.atproto.repo.getRecord` : un second appareil a pu faire le même changement.

L'identité d'un flux est un contrat du lexicon. L'adresse retenue est celle obtenue après les redirections permanentes (301 et 308) : une redirection temporaire garde l'adresse d'avant
elle. Toute adresse, saisie, découverte ou importée, est sérialisée comme le fait le URL Standard (`Uri\WhatWg\Url` : hôte en ASCII, chemin
et requête encodés, sans segments `..`). Sa forme normalisée ignore le
schéma, met l'hôte en minuscules, retire le port par défaut, le fragment et la barre finale du chemin, et garde la requête telle quelle. La
clé de record (type `any`) est le SHA-256 de cette forme en base32 minuscule sans remplissage, soit 52 caractères. Un doublon concurrent
échoue donc à l'écriture, et « Annuler » recrée le même record avec son `createdAt` d'origine. Les lecteurs n'ont pas à se fier à la clé :
RssBase dédoublonne à la lecture. Une adresse avec identifiants est refusée : le record est public.

L'import de Skyreader est asynchrone. À chaque connexion où le fournisseur accorde l'écriture, un écouteur de `LoginSuccessEvent` envoie un
message Messenger qui porte le DID, le PDS et le `TokenSet` de la session, et marque l'import en attente dans la session. Un worker
`messenger:consume` traite le message :
1. il vérifie que la collection RssBase est vide (`listRecords`, `limit=1`) ;
2. il lit `app.skyreader.feed.subscription` en entier, en anonyme ;
3. il garde les entrées sans `sourceType` ou en `rss`, et les dédoublonne par la clé de `FeedAddress` ;
4. il écrit les abonnements par lots de 200, la limite d'un `applyWrites` dans le PDS de référence. Si un lot échoue, il relit la
   collection : un import complet reste, sinon les records de l'import, reconnus à leur clé et à leur date, sont supprimés, lot sans
   réponse compris ;
5. quel que soit le résultat, il publie « import terminé » sur le hub Mercure de FrankenPHP, en mise à jour privée sur le topic du DID.

Le gestionnaire journalise ses erreurs sans les relancer. Il n'y a ni nouvel essai ni transport d'échec, et le message est supprimé à la
consommation. « Mes flux » pose le cookie d'autorisation Mercure tant que la session marque un import en attente. Un contrôleur Stimulus
s'abonne alors au topic, et le Live Component de la liste se relit à la première ouverture de l'abonnement puis à l'événement. Le
jeton d'abonné expire avec la fenêtre que la connexion ouvre (120 s), quel que soit le rendu qui pose le cookie.

S'abonner suit le modèle de la connexion : un formulaire POST classique avec jeton CSRF, une réponse 422 qui garde la saisie en cas d'échec,
et une page de choix quand un site annonce plusieurs flux. Le flux choisi est rouvert avant d'être enregistré. Les adresses saisies passent
par un client HTTP à part (`feed.client`). Il reprend le montage de `atproto.client` (`BoundedHttpClient` devant
`NoPrivateNetworkHttpClient`), avec des limites propres aux flux : 2 Mio, 5 s d'inactivité et 10 s par requête, http et https.
`FeedLocator` suit lui-même jusqu'à 5 redirections (`Redirection`), chacune repassant par la garde des réseaux privés. Une réponse
plus grosse que 2 Mio a son propre message (`AnswerTooLarge`, puis `FeedTooLarge`), l'adresse ayant répondu. Une recherche entière tient
en 15 s : chaque requête reçoit le temps restant (`App\AtProto\Deadline`). Un compte ouvre au plus 30 adresses par minute
(`feed_lookups`).
La lecture d'un flux se limite à RSS 2.0 et Atom 1.0 par l'extension `dom`, sans bibliothèque : titre, lien du site, et découverte par
`<link rel="alternate">` dans une page HTML. L'import, lui, n'ouvre aucun flux (pitch, règle 14). La liste, « Se désabonner » et « Annuler »
sont un Live Component. Le flux retiré est une LiveProp non modifiable, que la somme de contrôle du composant protège. Le délai
d'« Annuler » attend tant que le pointeur ou le focus est sur le message, et le focus revient à la ligne rétablie.

La permission demandée devient `atproto repo:io.rssbase.feed.subscription`. `Scope::grantsWritesOf()` compare l'accord du fournisseur au
scope demandé. `repo:*` et `transition:generic` le couvrent toujours, ce qui garde l'écriture des comptes connectés avant cette story. Les
quatre fournisseurs proposés n'annoncent que `atproto` et `transition:*` dans `scopes_supported`, et aucune connexion n'a encore été
essayée avec un vrai compte. La première étape le vérifie avant d'écrire le reste.

Le lexicon vit à la racine du dépôt (`lexicons/io/rssbase/feed/`), avec sa documentation. Une tâche castor le publie en records
`com.atproto.lexicon.schema` dans le compte AT Protocol de RssBase, que l'enregistrement `_lexicon.feed.rssbase.io` désigne. Le compte se
crée à la main, et l'enregistrement DNS par flarectl.

### Mécanismes mobilisés

- **Messenger, transport Doctrine sur SQLite** : sort l'import de la requête de connexion. SQLite est la seule base du projet, et la table
  `messenger_messages` se crée par migration, comme le schéma existant. En test, le transport `sync://` fait l'import dans la requête de
  connexion, pour que les tests le vérifient sans worker.
- **Écouteur de `LoginSuccessEvent`** (`#[AsEventListener]`) : déclenche l'import après l'authentification sans toucher
  `AtProtoAuthenticator`, déjà à la limite de 5 dépendances de Mago.
- **`#[AsMessageHandler]`** : le gestionnaire de l'import, seul consommateur du message.
- **Mercure** (hub intégré à FrankenPHP, `symfony/mercure-bundle`) : prévient la page de la fin de l'import sans interrogation répétée. La
  mise à jour est privée, et le cookie d'autorisation est posé par le bundle au rendu de « Mes flux ». Le transport `local` du hub n'a pas
  d'historique : la page relit la liste à la première ouverture de l'abonnement, pour ne pas manquer un import plus rapide qu'elle.
- **Live Component** (`#[AsLiveComponent]`, `#[LiveAction]`, `#[LiveProp]`) : retire la ligne et propose « Annuler » sans rechargement, et
  se relit à la fin de l'import. Les routes `/_components` sont déjà localisées par hôte (`config/routes/ux_live_component.yaml`).
- **Contrôleurs Stimulus** : `dismiss` retire le message d'annulation après le délai, sur le modèle de
  `app/assets/controllers/provider_filter_controller.js`. `import-listener` ouvre l'`EventSource` et demande le rendu du composant.
- **Client HTTP scopé + décorateurs** (`NoPrivateNetworkHttpClient`, `BoundedHttpClient`) : le montage de `atproto.client`, réutilisé pour
  `feed.client` avec des limites passées au constructeur au lieu des constantes actuelles.
- **`DpopProofFactory::createProof()`** : son troisième argument (`$accessToken`) produit déjà la claim `ath` qu'exige un serveur de
  ressources.
- **Formulaire POST + CSRF + 422** : le modèle de `app/src/Controller/LoginController.php`, pour l'abonnement et la page de choix.
- **`AuthorizationFlow::start()`** : relancé pour le compte courant par la réapprobation. Le retour passe par la connexion, donc par l'import.
- **`access_control` en refus par défaut** (`app/config/packages/security.yaml`) : les nouvelles routes, `/_components/FeedList` compris,
  sont réservées sans ligne de plus.
- **Coffre des secrets** : `MERCURE_JWT_SECRET` y rejoint `APP_SECRET`. L'entrypoint de l'image le révèle pour Caddy, et
  `SYMFONY_DECRYPTION_SECRET` reste la seule variable secrète de la production.
- **Tâche castor** : la publication du lexicon, à côté de `.castor/qa.php` et `.castor/prod.php`.
- **Limitation de débit** (`symfony/rate-limiter`) : `feed_lookups`, fenêtre glissante de 30 recherches par minute et par DID, sur
  l'abonnement et le choix.
- **Pool de cache** `cache.account_pds` : l'adresse du PDS lue dans le document DID, gardée une heure.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Lire Skyreader à chaque rendu et masquer ses flux par un record `io.rssbase.feed.hidden` | Remplacé au pitch par l'import à la connexion : une collection de moins dans le lexicon et la permission, une lecture par rendu au lieu de trois. |
| Import synchrone dans la requête de connexion | Choix de l'utilisateur : la connexion n'attend pas l'import de centaines de flux. |
| Import après la réponse (`kernel.terminate`) | Aucun isolement de la requête ni de sa session, et le comportement de FrankenPHP avant `terminate()` restait à vérifier. |
| Liste rafraîchie par interrogation, ou à la visite suivante | Requêtes répétées, ou une première vue vide : Mercure prévient la page une fois. |
| Topic Mercure aléatoire et abonnement anonyme | Choix de l'utilisateur : la mise à jour privée, autorisée par JWT, est le montage standard du hub. |
| Worker dans un second service Dokploy | Deux applications à déployer et à configurer : le worker tourne dans le conteneur de l'application. |
| Jetons relus dans le fichier de session par le worker, ou chiffrés dans le message | Le premier lie le worker au format et au verrou des sessions PHP. Le second ne protège pas les fichiers de session, qui portent les mêmes jetons sur le même volume. |
| `createRecord` et `deleteRecord` à côté d'`applyWrites` | Trois requêtes à signer, à traduire en erreurs et à simuler pour le même résultat. |
| Nonce du PDS en mémoire seulement | Choix de l'utilisateur : en session, il épargne un aller-retour à chaque action. |
| Import de plus de 200 flux sans annulation, ou plafonné à 200 | Le premier laisse un import partiel définitif (pitch, règle 15). Le second perd des flux (règle 13). |
| Clé `tid`, comme Skyreader et Glean | Deux appareils pourraient créer le même abonnement, et se désabonner ou annuler demanderait de retrouver le record dans la liste. |
| Permission set `include:io.rssbase.feed.*` | Il doit être résolvable au démarrage de chaque connexion, donc dépendre du compte et du DNS du lexicon. À reconsidérer après la publication. |
| Bibliothèque de flux (SimplePie, laminas-feed) | Trois champs ne justifient pas une dépendance. Le choix revient à `lecture-chronologique`. |

## Modèle de données

Aucune table de l'application. La structure persistante est le lexicon publié, dans le PDS de l'utilisateur. La seule table ajoutée est
celle du transport de Messenger.

### Nouveau record `io.rssbase.feed.subscription`

`lexicons/io/rssbase/feed/subscription.json`, clé `any` (empreinte de l'adresse normalisée, voir §Approche retenue) :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `feedUrl` | `string`, format `uri` | non | adresse du flux après redirections permanentes, sérialisée par le URL Standard, 2048 caractères au plus |
| `siteUrl` | `string`, format `uri` | oui | lien du site annoncé par le flux ou par Skyreader, absent quand le flux n'en annonce pas, 2048 au plus |
| `title` | `string` | oui | titre annoncé à l'abonnement, ou titre Skyreader à l'import, 512 graphèmes et 5 120 octets au plus, coupé entre deux graphèmes |
| `createdAt` | `string`, format `datetime` | non | date d'abonnement, gardée par « Annuler » et reprise de Skyreader à l'import |

Les noms des champs sont ceux de Skyreader, pour qu'un lecteur qui lit l'un lise l'autre. Le record est public, comme tout record du dépôt,
jusqu'à `bascule-public-prive`. Un changement cassant donne une nouvelle NSID (principe 2). L'ajout d'un champ optionnel n'en est pas un.

À l'import, une entrée Skyreader sans `feedUrl` utilisable est ignorée. Un `createdAt` illisible, que Skyreader exige pourtant, prend la date
de l'import. Le titre est `customTitle`, puis `title`, puis `feedUrl`, coupé à 512 graphèmes.

### Nouvelle table `messenger_messages`

Créée par une migration générée (`make:migration`), au schéma du transport Doctrine de Messenger. Elle porte les messages d'import le temps
de leur consommation, `TokenSet` compris. Sans nouvel essai ni transport d'échec, un message traité est supprimé, réussi ou non. Ses requêtes
sont celles du transport : `EXPLAIN QUERY PLAN` de sa lecture (`queue_name`, `available_at`, `delivered_at`) avec des lignes représentatives,
conformément à l'`AGENTS.md`. Relevé sur SQLite avec le SQL du transport et 20 000 messages : la lecture fait `SEARCH m USING INDEX
IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name=? AND available_at<?)`, sans tri ; la remise et la suppression à
l'acquittement passent par la clé primaire, le comptage par l'index, couvrant.

### Modification de l'utilisateur en session (`AtProtoUser`)

Aucune : un sixième paramètre du constructeur dépasse le seuil de Mago. L'adresse du PDS est lue dans le document DID par
`App\Subscription\AccountPds` pour toutes les sessions, et gardée une heure dans le pool `cache.account_pds`. Une session ouverte avant
cette story se relit donc sans changement.

### Nouvelles clés de session

- **Nonce DPoP du PDS** : gardé par une classe à part, `AuthorizationFlow` étant à la limite de 10 méthodes de Mago. Absent d'une session
  ancienne : la première écriture le demande.
- **Import en attente** : posé par l'écouteur de connexion. Il commande le cookie Mercure et l'abonnement de la page.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `lexicons/io/rssbase/feed/subscription.json` | Schéma du record d'abonnement. |
| `lexicons/README.md` | Documentation publique du format : record, identité d'un flux, clé, compatibilité avec Skyreader, versionnage. |
| `.castor/lexicon.php` | Tâche `lexicon:publish` : publie le schéma dans le compte de RssBase, avec un mot de passe d'application lu dans l'environnement. |
| `app/src/AtProto/OAuth/RepoPermission.php` | Une permission `repo` d'un scope : collections, actions, encodage, accord découpé (livré, `26ccc34`). |
| `app/src/Security/GrantedAccess.php` | L'identité et le droit d'écriture que rend `AuthorizationFlow::complete()` (livré, `26ccc34`). |
| `app/src/Security/PdsNonce.php` | Le nonce DPoP du PDS, gardé en session. |
| `app/src/AtProto/Repo/RepoClient.php` | `listRecords` anonyme et paginé en 20 s au plus, `getRecord`, `applyWrites` authentifié (DPoP avec `ath`, nonce passé et rendu, relance sur `use_dpop_nonce`). |
| `app/src/AtProto/Repo/WriteAnswer.php` | La réponse du PDS à une écriture : statut, nonce, demande de nonce, refus. |
| `app/src/AtProto/Repo/RecordDatetime.php` | Lecture stricte et écriture des dates RFC 3339 des records. |
| `app/src/AtProto/Deadline.php` | L'échéance d'une opération de plusieurs requêtes : le temps restant de chacune. |
| `app/src/AtProto/Repo/Record.php` | Un record lu : clé, valeur (`JsonObject`). |
| `app/src/AtProto/Repo/Write.php` | Une opération d'`applyWrites` : création (collection, clé, valeur) ou suppression (collection, clé). |
| `app/src/AtProto/Repo/Exception/WriteRefused.php` | Le PDS refuse l'écriture (401 hors nonce, 403) : le compte est traité comme sans droit d'écriture. |
| `app/src/Feed/FeedAddress.php` | Objet valeur : adresse d'un flux, forme normalisée, clé de record. |
| `app/src/Feed/Base32.php` | Base32 minuscule sans remplissage, pour la clé. |
| `app/src/Feed/Feed.php` | Un flux lu : adresse après redirections, titre, site. |
| `app/src/Feed/FeedCandidate.php` | Un flux qu'une page annonce, avec son titre. |
| `app/src/Feed/FeedPage.php` | La découverte par `<link rel="alternate">` dans une page HTML. |
| `app/src/Feed/FeedTitle.php` | Le titre tel que le lexicon le garde : une ligne, 512 graphèmes et 5 120 octets. |
| `app/src/Feed/Redirection.php` | Une réponse qui renvoie ailleurs, permanente (301, 308) ou temporaire. |
| `app/src/Feed/WebAddress.php` | Les liens d'un document résolus contre son adresse, comme un navigateur. |
| `app/src/Feed/FeedDocument.php` | Lit un flux RSS 2.0 ou Atom 1.0 : titre, lien du site. Refuse un document illisible. |
| `app/src/Feed/FeedLocator.php` | Ouvre une adresse saisie : flux direct, page à un flux, page à plusieurs flux, page sans flux, injoignable. |
| `app/src/Feed/LocatedFeeds.php` | Résultat de la découverte : un flux prêt, ou des candidats avec leur titre. |
| `app/src/Feed/Exception/FeedUnreachable.php` | Adresse injoignable, réseau privé compris. |
| `app/src/Feed/Exception/NoFeedFound.php` | Page sans flux, ou flux illisible. |
| `app/src/Feed/Exception/FeedTooLarge.php` | Adresse qui répond avec un document plus gros que ce que le lecteur lit. |
| `app/src/AtProto/Exception/AnswerTooLarge.php` | Réponse plus grosse que la limite de `BoundedHttpClient`, reconnue derrière la `TransportException` de HttpClient. |
| `app/src/Subscription/Subscription.php` | Une ligne de « Mes flux » : flux, titre, site, date. |
| `app/src/Subscription/SubscriptionList.php` | Les records lus : dédoublonnage par adresse normalisée, ordre par date décroissante. |
| `app/src/Subscription/RemovedFeed.php` | Le flux retiré, en LiveProp signée, que « Annuler » réécrit. |
| `app/src/Subscription/Subscriptions.php` | Lire la liste, s'abonner, se désabonner, annuler. |
| `app/src/Subscription/AccountPds.php` | L'adresse du PDS de l'utilisateur : celle de la session, ou celle du DID pour une session plus ancienne, en cache. |
| `app/src/Subscription/Import/SkyreaderSelection.php` | Des records Skyreader aux abonnements à écrire : filtre `sourceType`, dédoublonnage par clé, titre, site, date. |
| `app/src/Subscription/Import/ImportFromSkyreader.php` | Le message : DID, PDS, `TokenSet`. |
| `app/src/Subscription/Import/ImportFromSkyreaderHandler.php` | Vérifie le compte vide, lit Skyreader, écrit par lots de 200, relit la collection après un lot en échec pour garder un import complet ou reprendre un partiel, publie la fin de l'import. Journalise ses erreurs. |
| `app/src/Subscription/Import/PendingImport.php` | L'import en attente dans la session, et le topic Mercure du DID. |
| `app/src/EventListener/ImportOnLoginListener.php` | Sur `LoginSuccessEvent`, avec `canWrite` : envoie le message et marque l'import en attente. |
| `app/src/Controller/SubscribeController.php` | POST d'abonnement et POST de choix, limités par `feed_lookups`. |
| `app/src/Controller/FeedsPage.php` | Le rendu de « Mes flux », repris par les formulaires en échec. |
| `app/src/Twig/Components/FeedList.php` | Live Component : liste, « Se désabonner », « Annuler », relecture à la fin de l'import, réapprobation après un refus d'écriture. |
| `app/templates/components/FeedList.html.twig` | Rendu de la liste, du message d'annulation et de l'état vide. |
| `app/templates/feeds/choose.html.twig` | Choix entre plusieurs flux d'un site. |
| `app/templates/feeds/_reauthorize.html.twig` | Le formulaire « Approuver de nouveau », de la page et de la liste. |
| `app/assets/controllers/dismiss_controller.js` | Retire le message d'annulation après le délai. |
| `app/assets/controllers/import_listener_controller.js` | S'abonne au topic de l'import, demande le rendu du composant à l'ouverture et à l'événement, puis se désabonne. |
| `app/config/packages/messenger.yaml` | Transport `async` (Doctrine) sans nouvel essai ni transport d'échec, `sync://` en test, routage du message. |
| `app/config/packages/mercure.yaml` | Hub, URL publique, secret JWT (recette du bundle, ajustée). |
| `app/src/Migrations/Version20261124173530.php` | Table `messenger_messages`, générée. |
| `app/config/routes/fake_mercure_hub.yaml` | En test, `/.well-known/mercure` servi par `FakeMercureStream`. |
| `app/tests/Fake/FakeRepository.php` | Dépôts du faux PDS : `listRecords` paginé, `applyWrites` atomique (refus d'une clé existante), DPoP vérifiée avec `ath` et nonce, écriture en échec, réponse perdue, écriture d'un autre client. |
| `app/tests/Fake/FakeRepositoryReads.php`, `FakeRepositoryWrites.php`, `FakeResourceAccess.php`, `FakeOutages.php`, `FakeField.php`, `FakeTokens.php`, `FakeSkyreader.php` | Le faux PDS découpé pour les seuils de Mago : lectures, contrôles d'écriture, jeton et preuve, pannes et demande de nonce sans corps, champs, jetons d'Alice, records Skyreader. |
| `app/tests/Fake/FakeHub.php` | Le hub Mercure des tests, qui garde les mises à jour. |
| `app/tests/Fake/FakeMercureStream.php` | Le flux du hub dans les tests navigateur : cookie et sujet exigés, rien de rejoué. |
| `app/tests/Fake/FakeWeb.php` | Faux sites et faux flux : RSS, Atom, page à un ou plusieurs flux, page sans flux, redirections. |
| `app/tests/Unit/AtProto/OAuth/ScopeTest.php` | Accord couvrant ou non le scope demandé (livré, `26ccc34`, à adapter à une collection). |
| `app/tests/Unit/Feed/FeedAddressTest.php`, `FeedAddressFormTest.php` | Normalisation et clé ; forme du URL Standard, à part pour le seuil de méthodes de Mago. |
| `app/tests/Unit/Feed/FeedDocumentTest.php` | RSS, Atom, sans titre, illisible, entités externes refusées. |
| `app/tests/Unit/Feed/FeedLocatorTest.php`, `FeedLocatorRedirectionTest.php`, `FeedLocatorDeadlineTest.php` | Les cinq issues de la découverte, liens relatifs ; redirections, réseau privé ; durée d'une recherche. |
| `app/tests/Unit/Subscription/SubscriptionListTest.php` | Dédoublonnage, ordre. |
| `app/tests/Unit/Subscription/Import/SkyreaderSelectionTest.php` | Filtre, dédoublonnage, titre, site, date, entrées inutilisables. |
| `app/tests/Unit/AtProto/Repo/RepoClientReadTest.php`, `RepoClientWriteTest.php` | Pagination, durée d'une liste, lecture d'un record ; `ath`, relance sur `use_dpop_nonce`, nonce rendu, 401 et 403 en `WriteRefused`, 5xx injoignable. |
| `app/tests/Integration/Subscription/ImportFromSkyreaderHandlerTest.php`, `ImportTakeBackTest.php`, `RunsTheImport.php` | Lots de 200, compte non vide, jeton refusé, publication dans tous les cas ; reprise après un lot en échec ou sans réponse, import complet gardé, abonnement à la main gardé. |
| `app/tests/Functional/WritePermissionTest.php` | Droit d'écriture accordé ou non à la connexion (livré, `26ccc34`, à adapter à une collection). |
| `app/tests/Functional/SubscribeTest.php`, `SubscribeFailureTest.php`, `SubscribeLimitTest.php`, `SubscribesThroughTheForm.php` | Abonnement par le formulaire et la page de choix ; échecs, doublon, compte sans écriture, PDS injoignable, refus d'écriture ; limite de débit. |
| `app/tests/Functional/ReauthorizeTest.php` | Réapprobation : départ chez le fournisseur, retour sur « Mes flux » avec l'écriture, import fait. |
| `app/tests/Functional/ImportOnLoginTest.php` | Connexion qui importe, compte non nouveau, sans écriture, échec puis import à la connexion suivante, cookie Mercure. |
| `app/tests/Functional/ImportListeningTest.php` | Fenêtre d'écoute : expiration du jeton fixée par la connexion, fin de l'écoute. |
| `app/tests/E2E/FeedsBrowserTest.php`, `UnsubscribeBrowserTest.php`, `BrowsesMyFeeds.php` | Abonnement, désabonnement et « Annuler » dans un vrai navigateur, liste remplie après une connexion qui importe, une relecture par ouverture du flux ; délai d'« Annuler » au clavier, second désabonnement, réapprobation dans la liste. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/composer.json`, `app/composer.lock`, `app/symfony.lock` | `symfony/messenger`, `symfony/doctrine-messenger`, `symfony/mercure-bundle`, et leurs recettes ; `twig/html-extra` 3.31.1 pour les avis de sécurité du jour. |
| `app/config/bundles.php`, `app/config/reference.php`, `app/config/schema.json` | Bundle Mercure enregistré, références régénérées. |
| `app/.env` | `MESSENGER_TRANSPORT_DSN`, `MERCURE_URL`, `MERCURE_JWT_SECRET` vide (`castor start` le tire à chaque démarrage). |
| `app/.env.test` | `MERCURE_JWT_SECRET` des tests. |
| `app/.env.dev` | `MERCURE_JWT_SECRET` de développement, pour `docker:up`, dont le hub n'a pas de clé. Pas dans `app/.env` : une valeur non vide y masquerait le coffre de production. |
| `app/config/packages/cache.yaml` | Pool `cache.account_pds` d'une heure, en mémoire dans les tests. |
| `app/config/packages/csrf_protection.yaml` | Jetons sans état `subscribe` et `reauthorize`. |
| `app/config/packages/rate_limiter.yaml` | Limiteur `feed_lookups`. |
| `app/config/secrets/prod/` | `MERCURE_JWT_SECRET` dans le coffre de production. |
| `app/config/services.yaml` | `app.atproto.scope` à `atproto repo:io.rssbase.feed.subscription` (deux collections dans `26ccc34`). Services `feed.client` et `feed.public_network_client`. `BoundedHttpClient` reçoit ses limites en arguments. En test, `feed.public_network_client` pointe sur le faux réseau. |
| `app/config/packages/http_client.yaml` | Client scopé `feed.http_client` (`^https?://`), et sa réponse simulée en test. |
| `app/src/AtProto/BoundedHttpClient.php` | Limites passées au constructeur, avec les valeurs actuelles par défaut. |
| `app/src/AtProto/OAuth/Scope.php` | `grantsWritesOf()` compare l'accord au scope demandé (livré, `26ccc34`). |
| `app/src/AtProto/OAuth/DpopKey.php` | Preuve avec jeton d'accès (`ath`), et nonce passé par l'appelant pour un serveur de ressources. |
| `app/src/Security/AuthorizationFlow.php` | `complete()` rend un `GrantedAccess` (livré, `26ccc34`). |
| `app/src/Security/AtProtoUser.php` | Commentaire de `canWrite` : l'écriture de tout ce que RssBase demande. |
| `app/src/Security/AtProtoAuthenticator.php` | Lit `GrantedAccess` (livré, `26ccc34`). |
| `app/src/Controller/FeedsController.php` | Page « Mes flux » par `FeedsPage`, POST de réapprobation. |
| `app/templates/feeds/index.html.twig` | Formulaire en tête, message du compte sans écriture et bouton de réapprobation, message de liste indisponible, composant, abonnement à l'import. |
| `app/translations/messages+intl-icu.fr.yaml` | Libellés `feeds.*` : formulaire, choix, échecs, doublon, désabonnement, annulation, sans écriture, indisponible, état vide. |
| `app/translations/messages+intl-icu.en.yaml` | Les mêmes en anglais. |
| `app/tests/Fake/FakeAtProtoNetwork.php` | Délègue les requêtes du dépôt à `FakeRepository` et celles du web à `FakeWeb`, remet les deux à zéro. |
| `app/tests/Fake/FakeAuthorizationServer.php`, `FakeOAuthStore.php`, `FakeTokenGrants.php`, `FakeOAuthEndpoints.php`, `FakeDpopVerifier.php`, `FakeJwt.php` | Jetons d'accès gardés pour le faux PDS, preuve DPoP avec `ath` et nonce propre à chaque serveur, expiration d'un JWT. |
| `app/tests/Functional/ClientMetadataTest.php` | Scope attendu restreint (livré à deux collections, à réduire). |
| `app/tests/Unit/AtProto/OAuth/OAuthClientTest.php` | Vérifie le scope accordé plutôt que `grantsWrite()` (livré, `26ccc34`). |
| `infra/frankenphp/Caddyfile` | Hub Mercure avec JWT publieur et abonné, importé en développement (avec `anonymous` pour le rechargement à chaud) et en production. |
| `infra/packages/docker-image-prod.nix` | L'entrypoint révèle `MERCURE_JWT_SECRET` pour Caddy et lance une boucle `messenger:consume` en arrière-plan avant FrankenPHP. `MERCURE_URL` vise le hub local. |
| `infra/packages/app.nix` | `vendorHash` réécrit par `castor prod:build` après le changement de `composer.lock`. |
| `castor.php` | `start` lance `messenger:consume` à côté du watcher Tailwind, arrêté avec lui. |
| `AGENTS.md` | Le lexicon (`lexicons/`) et sa publication, le worker de Messenger, le hub Mercure et son secret, le nonce DPoP du PDS en session. |
| `.env.dist` | `RSSBASE_LEXICON_HANDLE` et `RSSBASE_LEXICON_APP_PASSWORD` de `castor lexicon:publish`. |
| `forge/stack.md` | Messenger, Mercure, records écrits dans le PDS, client des flux. Passe de `/forge:sync`, pas de l'implémentation. |

## Hors scope

- **Permission set** : reporté après la publication du lexicon (voir §Alternatives écartées).
- **Lecture des articles d'un flux** (dates, contenus, encodages) : `lecture-chronologique`, avec le choix éventuel d'une bibliothèque.
- **Cache de la liste** : relue à chaque rendu. Une mesure à quelques centaines de flux décidera si `import-opml` en a besoin.
- **Validation des records par le PDS** (`validate: true`) : le PDS ne connaît pas un lexicon tant qu'il n'est pas publié, et la validation
  reste côté RssBase.
- **Supervision du worker** : la boucle de l'entrypoint le relance, sans surveillance ni métrique. À revoir avec le monitoring de la
  production, aujourd'hui non renseigné (`forge/stack.md`).
- **Autres messages asynchrones** : seul l'import passe par Messenger.
- **Création du compte AT Protocol de RssBase** : manuelle, hors du dépôt.
- **Révocation des anciennes approbations `repo:*`** : elles restent valables jusqu'à la prochaine connexion (pitch, question ouverte
  tranchée).

## Impacts transverses

- **Cloisonnement des données** : toutes les lectures et écritures visent le dépôt du DID de la session, ou du message pour l'import. Aucun
  paramètre de requête ne désigne un compte. Le topic Mercure est celui du DID, et seul le cookie posé pour ce DID permet de s'y abonner. La
  LiveProp du flux retiré est non modifiable et contrôlée par la somme de contrôle du composant.
- **Déclinaisons / thèmes** : non.
- **Traduction / i18n** : libellés `feeds.*` en français et en anglais, ICU pour le titre dans « Désabonné de {title} ». L'import n'ajoute
  aucun libellé. Les titres des flux ne sont pas traduits.
- **API / exposition externe** : le lexicon publié est le contrat public, et le record est lisible par tout client. Les adresses saisies
  reçoivent une requête de RssBase, avec l'en-tête `User-Agent: RssBase`. Le hub Mercure est exposé sur `/.well-known/mercure` de chaque
  hôte, réservé aux détenteurs d'un JWT.
- **Droits d'accès** : routes `/feeds*` et `/_components/FeedList` réservées par le refus par défaut. Le formulaire et les actions du
  composant vérifient `canWrite`, et une écriture refusée par le PDS retombe sur le message du compte sans écriture. L'import n'est envoyé
  que pour une connexion avec `canWrite`.
- **Emails / notifications** : non. La mise à jour Mercure est un signal technique, sans contenu.
- **Migration de données** : la table `messenger_messages`, par migration. Aucune reprise. Les sessions ouvertes avant cette story
  retrouvent leur PDS par le DID et n'importent qu'à leur prochaine connexion.
- **Comportement par défaut** : un compte sans abonnement voit le formulaire et l'état vide, sauf s'il a des abonnements Skyreader, importés
  à sa connexion. Un compte connecté avant cette story garde l'écriture.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/AtProto/OAuth/Scope.php` | unit | Écriture accordée pour la collection demandée, `repo:*`, `repo?collection=*` et `transition:generic`. Refusée pour l'identité seule, une autre collection, des actions retirées ou une permission invalide. |
| `app/src/Feed/FeedAddress.php` | unit | `http`/`https`, casse de l'hôte, port par défaut, fragment, barre finale, requête gardée, clé stable de 52 caractères dans le jeu autorisé, forme du URL Standard (hôte accentué, segments `..`, caractères encodés) et clé partagée entre ses formes. |
| `app/src/Feed/FeedDocument.php` | unit | Titre et lien en RSS 2.0 et Atom 1.0, flux sans titre, flux sans lien de site, titre coupé aux graphèmes et aux octets, XML illisible, document qui n'est pas un flux, entité externe ignorée. |
| `app/src/Feed/FeedLocator.php` | unit | Flux direct, page à un flux, page à plusieurs flux avec titres, page sans flux, injoignable, lien relatif résolu, adresse finale après redirection permanente, adresse d'avant une redirection temporaire, espaces invisibles autour de la saisie, réponse trop grosse, `127.0.0.1` refusé par le vrai `NoPrivateNetworkHttpClient`, redirections arrêtées au bout des 15 s d'une recherche, temps restant passé au flux qu'une page annonce. |
| `app/src/Subscription/SubscriptionList.php` | unit | Deux records d'un même flux en une ligne, ordre décroissant, titre absent remplacé par l'adresse. |
| `app/src/Subscription/Import/SkyreaderSelection.php` | unit | Entrées non RSS écartées, doublons d'adresse en un abonnement, titre `customTitle` puis `title` puis adresse, `createdAt` gardé ou remplacé par la date de l'import, entrée sans `feedUrl` ignorée. |
| `app/src/AtProto/Repo/RepoClient.php` | unit | Claim `ath`, relance unique sur `use_dpop_nonce`, demande de nonce sans corps, nonce rendu à l'appelant, pagination jusqu'au dernier curseur, liste arrêtée au bout de 20 s, 401 et 403 en `WriteRefused`, 5xx et délai en injoignable. |
| `app/src/Subscription/Import/ImportFromSkyreaderHandler.php` | integration | 201 flux en deux lots, échec du second lot qui supprime le premier, lot écrit sans réponse repris avec les autres, import complet gardé quand la dernière réponse se perd, abonnement fait à la main gardé, compte non vide qui n'écrit rien, jeton refusé, publication sur le hub de test dans chaque cas. |
| `app/src/EventListener/ImportOnLoginListener.php` | functional | En `sync://` : connexion qui importe dans le faux dépôt et liste les flux, compte non nouveau, compte sans écriture, échec puis import à la connexion suivante, cookie Mercure posé par « Mes flux » après une connexion. |
| `app/src/Controller/SubscribeController.php` | functional | Abonnement RSS, Atom, par site, page de choix, saisie sans schéma et avec espaces, injoignable, sans flux, flux trop gros, doublon, doublon en `http`, compte sans écriture (pas de formulaire ni de désabonnement, 403 sur le POST), écriture refusée (bloc de réapprobation), PDS injoignable, record écrit lu dans le faux dépôt, 429 sans requête au site au-delà de la limite, choix compté dans la limite. Le réseau privé se vérifie en unit sur `FeedLocator`. |
| `app/src/Controller/FeedsController.php` (réapprobation) | functional | POST avec CSRF, départ chez le faux fournisseur avec le handle, retour sur « Mes flux » avec l'écriture accordée et l'import fait. |
| `app/src/Twig/Components/FeedList.php` | functional + E2E | Désabonnement (record supprimé, record de Skyreader gardé pour un flux importé), « Annuler » qui rétablit la ligne à sa place et rend le focus à sa ligne, délai suspendu sous le focus puis message retiré, au clavier seul, second désabonnement avec son propre message, réapprobation après un désabonnement refusé, liste remplie après une connexion qui importe, une seule relecture quand le flux se rouvre, jeton qui expire avec la fenêtre de la connexion et fin de l'écoute (functional). |
| `app/src/Subscription/AccountPds.php` | functional | Le PDS lu dans le document DID, par toutes les requêtes qui lisent ou écrivent le dépôt (aucun test propre : la session ne change pas de forme). |

**Hors scope tests** :

- Le hub de FrankenPHP : la suite `e2e` passe par le noyau de test, qui sert un faux flux (`FakeMercureStream`, cookie et sujet exigés,
  rien de rejoué). L'événement de fin d'import n'y arrive jamais, faute de concurrence dans le noyau : le hub réel se vérifie à la main à
  l'étape 9 sur `castor start`.
- La boucle du worker dans l'image : vérifiée à la main à l'étape 6, en lançant l'image construite.
- La publication du lexicon (`.castor/lexicon.php`) : elle écrit dans un vrai compte, et se vérifie à la main en résolvant le schéma publié.
- L'accord de la permission restreinte par un vrai fournisseur : vérifié à la main à l'étape 1, aucun faux ne prouve le comportement d'un
  PDS réel.
- La durée d'un import sur un vrai PDS : mesurée à la main à l'étape 7, pas en test automatique.
- Les variantes exotiques de flux (RSS 0.9x, RDF, JSON Feed) : hors du périmètre du pitch.

## Ordre d'exécution

1. [x] **Permission restreinte et essai réel**
   - Objectif : savoir si un vrai fournisseur accorde `repo:io.rssbase.feed.subscription` avant de construire le reste.
   - Fichiers : `app/config/services.yaml`, `app/src/AtProto/OAuth/Scope.php`, `app/src/AtProto/OAuth/RepoPermission.php`,
     `app/src/Security/GrantedAccess.php`, `app/src/Security/AuthorizationFlow.php`, `app/src/Security/AtProtoAuthenticator.php`,
     `app/tests/Unit/AtProto/OAuth/ScopeTest.php`, `app/tests/Functional/WritePermissionTest.php`,
     `app/tests/Functional/ClientMetadataTest.php`. Le code est livré par `26ccc34` pour deux collections : réduire le scope et ses tests à
     une seule.
   - Vérification : `castor qa` vert. Puis connexion avec un vrai compte sur `castor start`, et scope accordé lu dans le profiler
     (`castor mate`). L'utilisateur se connecte avec son compte. Si la permission est refusée, la question ouverte se tranche avant
     l'étape 2.
   - Commitable seule : oui.

2. [x] **Lexicon et documentation**
   - Objectif : figer le contrat avant de l'écrire dans un compte.
   - Fichiers : `lexicons/io/rssbase/feed/subscription.json`, `lexicons/README.md`, `app/src/Feed/FeedAddress.php`,
     `app/tests/Unit/Feed/FeedAddressTest.php`.
   - Vérification : schéma valide selon la spécification Lexicon (relecture contre `app.skyreader.feed.subscription`), tests de
     `FeedAddress` verts.
   - Commitable seule : oui.

3. [x] **Client du dépôt, nonce et PDS en session**
   - Objectif : lire et écrire des records dans le PDS de l'utilisateur par `listRecords` et `applyWrites`.
   - Fichiers : `app/src/AtProto/Repo/*`, `app/src/AtProto/OAuth/DpopKey.php`, `app/src/Security/PdsNonce.php`,
     `app/src/Security/AtProtoUser.php`, `app/src/Security/AtProtoAuthenticator.php`, `app/src/Subscription/AccountPds.php`,
     `app/tests/Fake/FakeRepository.php`, `app/tests/Fake/FakeAtProtoNetwork.php`, `app/tests/Unit/AtProto/Repo/RepoClientTest.php`.
   - Vérification : tests unitaires verts. Puis, avec un vrai compte, un record d'essai créé puis supprimé par `applyWrites` dans
     `io.rssbase.feed.subscription`. Relever la réponse du PDS à une création sur une clé existante, et la reproduire dans `FakeRepository`.
   - Commitable seule : oui.

4. [x] **Lecture des flux**
   - Objectif : ouvrir une adresse saisie et en tirer un flux ou des candidats.
   - Fichiers : `app/src/AtProto/BoundedHttpClient.php`, `app/config/services.yaml`, `app/config/packages/http_client.yaml`,
     `app/src/Feed/*`, `app/tests/Fake/FakeWeb.php`, `app/tests/Unit/Feed/*`, `app/tests/Unit/AtProto/BoundedHttpClientTest.php`.
   - Vérification : tests unitaires verts, `BoundedHttpClientTest` inchangé dans ses attentes.
   - Commitable seule : oui.

5. [x] **Liste et cas d'usage**
   - Objectif : lire la liste, s'abonner, se désabonner, annuler, sans interface.
   - Fichiers : `app/src/Subscription/Subscription.php`, `SubscriptionList.php`, `Subscriptions.php`,
     `app/tests/Unit/Subscription/SubscriptionListTest.php`.
   - Vérification : tests unitaires verts.
   - Commitable seule : oui.

6. [x] **Messenger et Mercure : dépendances, transport, hub, worker**
   - Objectif : un transport asynchrone consommé en développement et en production, et un hub Mercure à JWT sur les deux.
   - Fichiers : `app/composer.json`, `app/composer.lock`, `app/symfony.lock`, `app/config/bundles.php`,
     `app/config/packages/messenger.yaml`, `app/config/packages/mercure.yaml`, `app/.env`, `app/config/secrets/prod/`,
     `app/src/Migrations/Version*.php` (nom donné par la génération), `infra/frankenphp/Caddyfile`, `infra/packages/docker-image-prod.nix`,
     `infra/packages/app.nix`, `castor.php`.
   - Vérification : `bin/console debug:messenger` et `debug:config mercure`. Migration générée puis relue. `EXPLAIN QUERY PLAN` de la
     lecture du transport sur quelques milliers de lignes. `castor prod:build` construit l'image avec le nouveau `vendorHash`. L'image lancée
     en local fait tourner FrankenPHP et `messenger:consume`, et démarre avec `SYMFONY_DECRYPTION_SECRET`. `castor start` lance le worker.
   - Commitable seule : oui.

7. [x] **Import depuis Skyreader**
   - Objectif : copier les flux Skyreader d'un compte sans abonnement RssBase, en arrière-plan, puis le signaler sur le hub.
   - Fichiers : `app/src/Subscription/Import/*`, `app/src/EventListener/ImportOnLoginListener.php`,
     `app/tests/Unit/Subscription/Import/SkyreaderSelectionTest.php`,
     `app/tests/Integration/Subscription/ImportFromSkyreaderHandlerTest.php`, `app/tests/Functional/ImportOnLoginTest.php`,
     `app/tests/Fake/FakeAtProtoNetwork.php`.
   - Vérification : tests verts. Puis, avec un vrai compte qui a des flux Skyreader, connexion sur `castor start`. Les records importés se
     relisent par `com.atproto.repo.getRecord`, et la durée de l'import est mesurée et notée.
   - Commitable seule : oui.

8. [x] **Page « Mes flux » : abonnement, choix, compte sans écriture, réapprobation**
   - Objectif : parcours d'abonnement complet par formulaires.
   - Fichiers : `app/src/Controller/FeedsController.php`, `app/templates/feeds/index.html.twig`, `app/templates/feeds/choose.html.twig`,
     traductions, `app/tests/Functional/SubscribeTest.php`, `app/tests/Functional/ReauthorizeTest.php`,
     `app/tests/Functional/AccountDisplayTest.php`.
   - Vérification : tests fonctionnels verts, `bin/console lint:twig`, `lint:translations`.
   - Commitable seule : oui.

9. [x] **Live Component, « Annuler » et fin de l'import**
   - Objectif : retirer une ligne et la rétablir sans rechargement, et remplir la liste à la fin de l'import.
   - Fichiers : `app/src/Twig/Components/FeedList.php`, `app/templates/components/FeedList.html.twig`,
     `app/assets/controllers/dismiss_controller.js`, `app/assets/controllers/import_listener_controller.js`, traductions,
     `app/tests/E2E/FeedsBrowserTest.php`.
   - Vérification : suite `e2e` verte. Rendu vérifié par Playwright MCP en clair et en sombre, sur petit et grand écran, au clavier (HIG).
     Sur `castor start`, une connexion qui importe remplit la liste sans rechargement. Temps de rendu de « Mes flux » mesuré sur un vrai PDS.
   - Commitable seule : oui.

10. [ ] **Publication du lexicon et documentation du projet**
    - Objectif : rendre le format résolvable par un autre lecteur.
    - Fichiers : `.castor/lexicon.php`, `AGENTS.md`.
    - Vérification : enregistrement TXT `_lexicon.feed.rssbase.io` créé par `flarectl dns create`, avec un jeton Cloudflare limité à la
      zone passé par `CF_API_TOKEN` à la seule commande. Puis `castor lexicon:publish` sur le compte de RssBase, `_lexicon.feed.rssbase.io`
      résolu et le schéma relu par `com.atproto.repo.getRecord`. Demande le compte de RssBase créé à la main.
    - Commitable seule : oui.

11. [x] **QA finale**
    - Objectif : livrer vert.
    - Fichiers : aucun.
    - Vérification : `CI=1 nix develop -c castor qa`.
    - Commitable seule : non.

## Critères de sortie

- [x] Le scope demandé ne nomme que `io.rssbase.feed.subscription`, et un vrai fournisseur l'accorde (ou la question ouverte est tranchée).
- [ ] Un abonnement créé avec un vrai compte, et un flux importé de Skyreader, se relisent par `com.atproto.repo.getRecord` sans passer par
  RssBase.
- [ ] Le schéma de `io.rssbase.feed.subscription` se résout par `_lexicon.feed.rssbase.io`.
- [x] Aucune donnée d'abonnement dans SQLite. La seule table ajoutée est `messenger_messages`, vide une fois les messages consommés, et
  l'`EXPLAIN QUERY PLAN` de sa lecture est consigné.
- [ ] Un import de plus de 200 flux écrit en plusieurs lots, et l'échec d'un lot ne laisse aucun record importé.
- [x] Les tests ne quittent jamais la machine : faux PDS, faux sites et hub de test pour chaque adresse.
- [x] Une session ouverte avant cette story reste connectée et voit « Mes flux ».
- [x] L'image de production démarre FrankenPHP et le worker avec la seule variable `SYMFONY_DECRYPTION_SECRET`.
- [x] Suite de tests du projet verte (`default` et `e2e`), sans nouvelle régression.
- [x] `CI=1 nix develop -c castor qa` vert : Mago, symfony-lsp, `lint:*`, traductions, `composer audit`.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Un vrai fournisseur n'accorde pas `repo:io.rssbase.feed.subscription` | moyenne | Étape 1 avant tout le reste. La question ouverte prépare les deux issues. |
| Worker non supervisé : arrêté sans SIGTERM à l'arrêt du conteneur, ou tombé | moyenne | La boucle de l'entrypoint le relance. Un message interrompu revient après le délai de redélivrance du transport. Son jeton a peut-être expiré : échec silencieux, import à la connexion suivante. Un worker tué entre deux lots laisse les lots déjà écrits : l'import reste partiel. |
| Jetons au repos dans `messenger_messages` | faible | Même volume et même exposition que les fichiers de session. Pas de nouvel essai ni de transport d'échec : le message est supprimé à la consommation. |
| Jeton d'accès expiré avant la consommation | faible | Le worker ne rafraîchit pas (le refresh token est à usage unique et appartient à la session). Échec silencieux, import à la connexion suivante (pitch, règle 15). |
| Événement Mercure perdu, l'import finissant avant l'abonnement (transport `local` sans historique) | moyenne | La page relit la liste à la première ouverture de l'abonnement, puis à l'événement. Un événement publié pendant une réouverture du flux reste perdu. |
| SQLite partagé entre les requêtes web et le worker | faible | Écritures courtes du transport, délai d'attente du verrou de SQLite. À observer à l'étape 6. |
| Échec d'un lot puis échec de l'annulation | faible | L'import partiel reste et le compte n'est plus nouveau. Le cas est journalisé avec le DID. |
| Lot abandonné par le client au bout de 10 s, que le PDS écrit après la relecture | faible | Non couvert : la relecture ne le voit pas, et le lot reste. Deux workers défont aussi l'import l'un de l'autre : un seul consomme la file. |
| Réponse d'une création sur une clé existante inconnue | moyenne | Relevée sur un vrai PDS à l'étape 3 et reproduite dans `FakeRepository`. |
| Limite de débit du PDS sur les écritures (3 points par création dans le PDS de référence) | faible | Un import par compte et par connexion. Un refus du PDS est un échec silencieux comme un autre. |
| Adresse saisie utilisée pour atteindre le réseau interne (SSRF) | moyenne | `NoPrivateNetworkHttpClient` à chaque saut de redirection, testé en unitaire avec le vrai client. Le flux choisi sur la page de choix est rouvert, jamais cru sur parole. L'import n'ouvre aucune adresse. Une recherche tient en 15 s, et un compte ouvre 30 adresses par minute au plus. |
| XML hostile (entités externes, document énorme) | faible | Plafond de 2 Mio, lecture `dom` sans réseau ni entités externes, testée. |
| Nonce DPoP du PDS confondu avec celui du serveur d'autorisation | moyenne | Deux nonces séparés en session, et relance sur `use_dpop_nonce` testée contre le faux PDS, qui exige le sien. |
| Session ancienne sans PDS qui casse à la désérialisation | moyenne | Sans objet : `AtProtoUser` ne change pas de forme, le PDS vient du document DID. |
| Worker de développement qui garde l'ancien code après une modification | faible | Il est relancé avec `castor start`. Le code de l'import se teste en `sync://`. |
| Contrat du lexicon figé trop tôt | faible | Champs alignés sur Skyreader, tous optionnels sauf `feedUrl` et `createdAt`. Un ajout optionnel reste compatible. |

## Questions ouvertes

- **Fournisseur qui n'accorde pas l'écriture limitée** : si l'étape 1 montre qu'un vrai PDS retire `repo:io.rssbase.feed.subscription` et
  ne renvoie que `atproto`. Options : (a) le compte est traité comme sans écriture (pitch, règle 30), (b) demander `transition:generic` à la
  place, ou en plus, pour les serveurs qui ne listent que les scopes de transition. Recommandé : (a) si au moins Bluesky l'accorde, (b) si
  aucun des quatre fournisseurs ne l'accorde. Avec (b), l'écriture redevient l'accès à tout le compte, et la règle 29 du pitch est à
  reprendre. → tranché : (a). Le 2026-11-24, Eurosky a accordé `atproto repo:io.rssbase.feed.subscription` à un vrai compte
  en client de boucle locale. Bluesky, Blacksky et NPMX ne sont pas essayés.
