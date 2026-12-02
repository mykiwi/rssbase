# Plan technique — Suivre un flux en privé et choisir la visibilité de chaque abonnement

> **But** : figer comment RssBase lit et écrit un space personnel, garde un repli local, change la visibilité d'un abonnement sans le perdre, et efface ce qui a été privé.
> **Registre** : technique
> **Story** : `forge/story/007-f-bascule-public-prive/`
> **Amont** : `pitch.md`

## Approche retenue

Un abonnement vit à un emplacement parmi trois : le dépôt public (`Repository`), le space personnel (`Space`) ou la base de RssBase (`Local`). Trois stockages ont le même contrat, et `Subscriptions` les assemble : il lit les emplacements accessibles, fusionne par flux (le privé gagne), choisit où écrire, et déplace. Le space est `at:space/<did>/io.rssbase.feed.library/self`, de politique `com.atproto.personalspace.policy`, lu et écrit sur le PDS du compte avec les jetons de la session. Comme RssBase n'y lit que son propre utilisateur, ni credential de space, ni MAC, ni LtHash ne sont nécessaires.

L'accès au space appartient au compte. La session sait s'il est accordé (`TokenSet::$scope`). L'index `account_feed` reste par compte et retient l'emplacement de chaque ligne : une visite ne retire que les lignes des emplacements qu'elle a pu lire, donc un ancien appareil sans l'accès n'efface rien. Une connexion qui demande l'accès et ne l'obtient pas retire les lignes `Space`. Sans accès accordé, une requête sans jeton vers le PDS du compte dit s'il a les spaces : absent, l'abonnement privé va en local ; présent ou inconnu, rien n'est gardé.

Aucun verrou. Un déplacement écrit la nouvelle copie avant de supprimer l'ancienne, et chaque suppression est suivie d'une lecture de l'autre copie, réécrite si elle manque. Quel que soit l'entrelacement de deux appareils, la dernière suppression voit l'absence : l'abonnement ne se perd pas.

### Mécanismes mobilisés

- **Interface et service d'assemblage** : `SubscriptionStore`, trois implémentations, `Subscriptions` garde son API. Les écritures passent par `com.atproto.repo.applyWrites` ou `com.atproto.space.applyWrites`.
- **DPoP et `PdsNonce`** : réutilisés pour les lectures du space, aujourd'hui anonymes. La preuve est signée pour `GET`, sans la query.
- **Création à la demande** : un `SpaceNotFound` à l'écriture crée l'espace puis rejoue. `SpaceAlreadyExists` vaut un succès. Un espace absent à la lecture vaut une liste vide.
- **Scope à collections nommées** : `space:io.rssbase.feed.library?collection=io.rssbase.feed.subscription&action=read_self&action=create&action=update&action=delete&manage=create`. Le serveur de référence n'a alors pas besoin de résoudre le type pour connecter. → livré sans `action=update` : RssBase crée ou supprime un abonnement, il ne le modifie jamais (moindre privilège). L'ajouter plus tard redemandera l'accord de chaque compte.
- **Second essai sans le space** : sur `invalid_scope` à la demande d'autorisation, RssBase redemande le scope actuel. Couvre un fournisseur qui refuse un scope inconnu et un document de client en cache.
- **`LoginSuccessEvent`** : déplacement du repli vers le space quand l'accès est accordé, retrait des lignes `Space` quand il est refusé. Une panne est journalisée sans adresse et n'empêche pas la connexion.
- **Live Component** `FeedList` : bascule, confirmation en ligne, retour « Annuler » qui garde l'emplacement. → livré avec ses actions dans le trait `ChangesVisibility` et les bandeaux dans `LibraryNotices` (limites de Mago), après un premier composant par ligne retiré en review.
- **Session** : la saisie en attente d'approbation. Jamais dans une URL.
- **Processeur Monolog** sur le canal `http_client`, sur le modèle de `RedactAuthorizationCode`.
- **Battement `RefreshDueFeeds`** : la purge, dans le worker, seul à écrire les contenus.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Filtrer chaque liste selon l'accès de la session | Environ huit requêtes à modifier et à repasser à `EXPLAIN`, pour un accès qui appartient au compte. |
| Déconnecter les sessions ouvertes avant la mise en service | Contredit la règle 11 du pitch. |
| Scope sans collections, qui suit la déclaration du type | Éviterait une approbation pour les curseurs et favoris, mais fait dépendre chaque connexion du DNS de RssBase. |
| Interroger le support avec le jeton | D'après le code actuel du serveur de référence, un jeton sans le scope reçoit 403 dans les deux cas ; seul le texte change. |
| `symfony/lock` pour la bascule | Une dépendance, et sans effet sur les autres applications. La vérification après suppression suffit. |
| Déplacement du repli par le worker | Remettrait des jetons dans la file, que le retrait de l'import vient d'en sortir. |
| Purger tous les flux sans abonné | Changerait l'historique des flux publics (règles 10 et 16 de la story 005). |
| Exclure le canal `http_client` de Sentry et des journaux | Plus simple, mais perd la trace des appels AT Protocol, utile en production. |

## Modèle de données

Migrations générées par `make:migration`, base principale.

### Modification de `AccountFeed`

`app/src/Entity/AccountFeed.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `place` | chaîne (16), enum `Place` | non | défaut `repository` ; l'emplacement de l'abonnement |

### Modification de `Feed`

`app/src/Entity/Feed.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `wasPrivate` (`was_private`) | booléen | non | défaut faux ; mis à vrai par l'index, jamais remis à faux |

Index partiel sur `feed_id` là où `was_private` est vrai, si `EXPLAIN` le confirme utile sur la purge.

### Nouvelle structure `PrivateSubscription`

`app/src/Entity/PrivateSubscription.php`, table `private_subscription`, le repli :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `id` (`private_subscription_id`) | entier auto | non | jamais exposé |
| `account` (`account_id`) | ManyToOne `Account` | non | suppression en cascade |
| `recordKey` (`record_key`) | chaîne (52) | non | unique avec `account_id` |
| `feedUrl` (`feed_url`) | chaîne (2048) | non | peut contenir un secret |
| `siteUrl` (`site_url`) | chaîne (2048) | oui | |
| `title` | chaîne (512) | oui | |
| `createdAt` (`created_at`) | chaîne (40) | non | RFC 3339, comme dans le record : le déplacement garde la date exacte |

Donnée de l'utilisateur sous le principe 1 : exportable, déplacée à la connexion, et **jamais** touchée par `removeAbsentSince()`.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `lexicons/io/rssbase/feed/library.json` | Déclaration du type de space, clé `literal:self`, titre anglais et français, collection des abonnements |
| `app/src/AtProto/OAuth/ScopeParameters.php` | Lecture des paramètres d'un scope, extraite de `RepoPermission` |
| `app/src/AtProto/OAuth/SpacePermission.php` | Permission `space:` et sa couverture : `self` ou DID, `*`, `read` qui vaut `read_self` |
| `app/src/AtProto/Space/SpaceClient.php` | Lire, écrire en lot, créer l'espace, avec jetons et nonce |
| `app/src/AtProto/Space/SpaceProbe.php` | Requête sans jeton au PDS, gardée une heure |
| `app/src/AtProto/Space/SpaceSupport.php` | Enum : présent, absent, inconnu |
| `app/src/AtProto/Space/Exception/SpaceRefused.php` | Le PDS refuse l'accès au space |
| `app/src/Security/SpaceAccess.php` | Accès de la session, d'après ses jetons |
| `app/src/Subscription/Place.php` | Enum des emplacements, et lesquels sont privés |
| `app/src/Subscription/StoredRecord.php` | Emplacement et clé d'une copie |
| `app/src/Subscription/Store/SubscriptionStore.php` | Contrat : lister, écrire, supprimer, vérifier |
| `app/src/Subscription/Store/RepositorySubscriptions.php` | Dépôt public |
| `app/src/Subscription/Store/SpaceSubscriptions.php` | Space |
| `app/src/Subscription/Store/LocalSubscriptions.php` | Repli |
| `app/src/Subscription/VisibilityChange.php` | Déplacer, réparer une double copie, vérifier après suppression |
| `app/src/Subscription/SubscriptionDraft.php` | Saisie gardée en session pendant l'approbation |
| `app/src/Subscription/SubscriptionsOpml.php` | Export du repli, avec `XMLWriter` |
| `app/src/EventListener/SpaceAccessOnLoginListener.php` | Déplacement du repli, ou retrait des lignes `Space` |
| `app/src/Entity/PrivateSubscription.php`, `app/src/Repository/PrivateSubscriptionRepository.php` | Table du repli |
| `app/src/Feed/Refresh/ForgottenFeeds.php` | Purge d'un lot de flux privés sans abonné |
| `app/src/Log/RedactSiteAddress.php` | Adresses des sites hors du canal `http_client` |
| `app/src/Migrations/Version*.php` | Colonnes et table, générées |
| `app/tests/Fake/FakeSpaces.php` | API `com.atproto.space.*` du faux PDS, avec scopes, pannes, support présent ou absent |
| `app/tests/Unit/AtProto/OAuth/SpacePermissionTest.php` | Couverture du scope |
| `app/tests/Unit/Subscription/SubscriptionMergeTest.php` | Le privé gagne, copies conservées |
| `app/tests/Integration/AtProto/SpaceClientTest.php`, `SpaceProbeTest.php` | Nonce, création, pagination, refus, panne |
| `app/tests/Integration/Subscription/VisibilityChangeTest.php` | Interruptions et entrelacements |
| `app/tests/Integration/Subscription/LocalSubscriptionsTest.php` | Repli, absence de 30 jours |
| `app/tests/Integration/Feed/ForgottenFeedsTest.php` | Lignes, articles et fichiers effacés |
| `app/tests/Integration/RedactSiteAddressTest.php` | Adresse absente, appel AT Protocol conservé |
| `app/tests/Functional/PrivateSubscribeTest.php`, `VisibilityTest.php`, `SpaceAccessTest.php`, `FallbackTest.php` | Parcours du pitch |
| `app/tests/E2E/VisibilityBrowserTest.php` | Abonnement privé, bascule, confirmation au clavier |
| *Ajoutés à la livraison* : `app/src/AtProto/OAuth/SpaceSelection.php`, `app/src/AtProto/Space/{SpaceRef,SpaceAnswer}.php`, `app/src/AtProto/Xrpc/{AuthorizedXrpc,XrpcCall,PdsAccess}.php`, `app/src/AtProto/Repo/RecordPages.php` | Appel autorisé commun au dépôt et au space, pages d'une liste (review) |
| *Ajoutés* : `app/src/Subscription/{Copies,Visibility,ReadSubscriptions,Library,LibraryAccess,LibraryState,PrivateNotice}.php`, `Exception/PrivateUnavailable.php`, `Store/{SessionPds,Stores}.php`, `app/src/Security/SpacesRefusal.php` | Découpage imposé par Mago ; état de la bibliothèque et refus du scope par le fournisseur (review) |
| *Ajoutés* : `app/src/Controller/{FollowFeed,ExportController,SpacesController}.php`, `app/src/Admin/{SpaceTrial,SpaceTrialStep}.php`, `app/templates/admin/spaces.html.twig` | Essai réel en production (étape 1), export, découpage du contrôleur |
| *Ajoutés* : `app/src/Twig/Components/{ChangesVisibility,LibraryNotices}.php`, `app/templates/components/LibraryNotices.html.twig`, `app/templates/subscriptions/_notices.html.twig`, `app/assets/controllers/confirm_controller.js` | Visibilité dans `FeedList`, bandeaux de la bibliothèque, messages sur « Articles » |
| *Tests livrés sous d'autres noms* : `ScopeTest` et `SpaceScopeFallbackTest` (au lieu de `SpacePermissionTest`), `CopiesTest` (au lieu de `SubscriptionMergeTest`), `SpaceClientTest` et `SpaceProbeTest` en unit, `KeptSubscriptionsTest`, `NothingKeptWithoutAccessTest`, `PermissionRefusedByProviderTest`, `PrivateUndoTest`, `OneSubscriptionPerFeedTest`, `PrivateArticlesTest`, `PrivateSubscriptionsListTest`, `SpacesPageTest`, `AccountFeedPlacesTest` (au lieu de `LocalSubscriptionsTest` et `SpaceAccessTest`) | Mêmes cas, regroupés par parcours |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/config/services.yaml` | Scope étendu, scope de repli de la connexion |
| `app/config/packages/cache.yaml` | Pool d'une heure pour la sonde, en mémoire dans les tests |
| `app/config/packages/messenger.yaml` | Retirer le routage de l'import ; garder `async` pour `FailForSentry` |
| `app/src/AtProto/OAuth/{RepoPermission,Scope,OAuthClient,ClientIdentity,PendingAuthorization}.php` | Paramètres extraits, `grantsSpace()`, second essai, retenir si l'accès a été demandé → livré : `PushedAuthorization` porte le refus du fournisseur, `PendingAuthorization` et `ClientIdentity` inchangés |
| `app/src/Security/{AuthorizationFlow,GrantedAccess,AtProtoAuthenticator}.php` | Accès refusé ou accordé, transmis à la connexion → livré : `AuthorizationFlow` range le refus dans la session (`SpacesRefusal`), `GrantedAccess` et `AtProtoAuthenticator` inchangés |
| `app/src/Subscription/{Subscription,SubscriptionList,Subscriptions,RemovedFeed,FollowedFeeds}.php` | Copies par emplacement, assemblage, emplacements lisibles |
| `app/src/Repository/AccountFeedRepository.php` | `follow()` limité aux emplacements lus, `place`, `was_private`, retrait des lignes `Space` |
| `app/src/Repository/{FeedRepository,ArticleRepository}.php` | Sélection et suppression de la purge → livré dans `FeedRepository::eraseForgotten()` seul, sans index (mesuré) |
| `app/src/Article/ArticleBodies.php` | Suppression des fichiers d'un flux, `-wal` et `-shm` compris |
| `app/src/Feed/Refresh/RefreshDueFeedsHandler.php` | Appel de la purge après `removeAbsentSince()` |
| `app/src/Controller/{SubscribeController,SubscriptionsController,SubscriptionsPage}.php` | Choix privé, brouillon, retour sur « Abonnements » après approbation, export |
| `app/src/Twig/Components/{FeedList,ArticleList}.php` | Bascule et confirmation ; commentaires de l'import retirés |
| `app/src/AtProto/Repo/{RepoClient,Record,Write}.php`, `app/src/AtProto/Repo/WriteAnswer.php` → `app/src/AtProto/Xrpc/PdsAnswer.php` | Écritures par `AuthorizedXrpc`, lecture d'un record du space, opération nommée par sa méthode |
| `app/templates/feeds/index.html.twig`, `app/src/Controller/FeedsController.php`, `app/src/Mercure/AccountListening.php` | Bandeau de la bibliothèque sur « Articles », import retiré |
| `app/templates/subscriptions/{index,choose}.html.twig`, `app/templates/components/FeedList.html.twig` | Case, marque, boutons, messages, export |
| `app/translations/messages+intl-icu.{en,fr}.yaml` | Libellés |
| `app/tests/Fake/*` | Nouveau scope, refus, `invalid_scope` |
| `app/src/Worker/ProcessedMessage.php`, `lexicons/README.md`, `AGENTS.md` | Import retiré, space, repli et purge documentés |
| `app/src/Subscription/Import/`, `app/src/EventListener/ImportOnLoginListener.php`, `app/tests/Fake/FakeSkyreader.php` et les tests de l'import | **Supprimés** ; `ReauthorizeTest`, `FeedsBrowserTest` et `UnsubscribeBrowserTest` adaptés |

## Hors scope

- **Credentials de space, notifications, `jetstream-spaces`** : utiles pour lire les dépôts d'autrui.
- **Lectures du dépôt et du space en parallèle** : séquentielles d'abord, à mesurer.
- **Chiffrement de `private_subscription` et de `feed.url`** : le worker doit lire l'adresse.
- **Export OPML général** : seul le repli s'exporte.
- **Adresses d'images et d'articles dans les journaux** : la règle 21 porte sur l'adresse du flux ; le processeur couvre de fait tous les sites que RssBase appelle.
- **`forge/stack.md`** : mis à jour par `/forge:stack`.

## Impacts transverses

- **Cloisonnement des données** : `account_feed` reste le filtre de toutes les listes ; `private_subscription` est lue par `account_id` seulement.
- **Déclinaisons / thèmes** : non.
- **Traduction / i18n** : clés `subscriptions.*` en anglais et en français ; titre du space dans la déclaration.
- **API / exposition externe** : nouveau type `io.rssbase.feed.library`, nouveau scope dans le document du client, route d'export protégée, `Cache-Control: no-store`.
- **Droits d'accès** : pas de voter. `canWrite` inchangé, `SpaceAccess` à côté.
- **Emails / notifications** : non.
- **Migration de données** : deux colonnes à valeur par défaut, une table. Aucune reprise.
- **Comportement par défaut** : une autorisation de plus à la connexion, une requête authentifiée de plus par lecture des abonnements quand l'accès est accordé.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `SpacePermission`, `Scope` | unit | `self` et DID, collections nommées et `*`, `transition:generic` insuffisant, action manquante |
| `Subscription`, `SubscriptionList` | unit | fusion entre emplacements, date la plus ancienne, une ligne par flux |
| `SpaceClient` | integration | nonce demandé, espace créé une fois, `SpaceAlreadyExists`, 403, panne, plusieurs pages |
| `SpaceProbe` | integration | 400, 401, 404, 501, 5xx, hôte muet ; résultat gardé |
| `VisibilityChange` | integration | coupure avant et après chaque écriture, suppression concurrente des deux copies, réparation |
| `AccountFeedRepository::follow()` | integration | emplacement non lu intact, lu retiré, `was_private` posé, visite sans changement qui n'écrit rien |
| `LocalSubscriptions`, déplacement | integration | écriture confirmée avant effacement, reprise après échec, doublon déjà dans le space, 30 jours d'absence |
| `ForgottenFeeds` | integration | dernier abonné parti, abonné public restant, flux public jamais effacé, reprise après coupure |
| `RedactSiteAddress` | integration | requête, réponse et erreur réelles du client sans adresse |
| Contrôleurs et `FeedList` | functional | critères du pitch, saisie conservée, refus, ancien appareil, `invalid_scope` |
| Parcours privé | E2E | case, bascule, confirmation, clavier, cibles de 44 px |

**Hors scope tests** :

- Vrais fournisseurs : couverts par l'essai de l'étape 1 et la recette, la suite n'atteint jamais le réseau.
- Écran de consentement : il appartient au fournisseur.

## Ordre d'exécution

Tout se fait sur une branche : un push sur `main` déploie. `castor qa` après chaque étape.

1. [x] **Essai réel, bloquant**
   - Objectif : prouver consentement, création, écriture, lecture et refus sur un compte Eurosky ou NPMX **et** un compte Bluesky ; voir ce que `bsky.social` accorde.
   - Fichiers : page `/admin/spaces` (étape ajoutée après la 6, en production) ; résultat noté dans ce plan.
   - Vérification : scope reçu, record relu par un autre client. Un échec arrête et rouvre le plan.
   - Commitable seule : non.
   - Résultat du 2026-12-02, compte Eurosky : scope accordé, avec `authority` réécrit en DID ; sonde « servis » ; espace créé à la première écriture ; liste, écriture, relecture et suppression réussies. Compte Bluesky : pas essayé, sur décision de l'utilisateur (l'essai Eurosky suffit).
2. [x] **Retrait de l'import Skyreader**
   - Objectif : plus aucune lecture de Skyreader ; les lectures de flux annoncent toujours sur Mercure.
   - Fichiers : import, listener, fakes, tests, documentation.
   - Vérification : une connexion n'ajoute aucun flux ; les abonnements présents restent.
   - Commitable seule : oui.
3. [x] **Adresses des sites hors des journaux**
   - Objectif : fait avant toute adresse privée.
   - Fichiers : `RedactSiteAddress` et son test.
   - Vérification : test sur le vrai client.
   - Commitable seule : oui.
4. [x] **Déclaration du space**
   - Objectif : type documenté et prêt à publier, nom confirmé.
   - Fichiers : `library.json`, `lexicons/README.md`.
   - Vérification : relecture par un outil de lexicon. Publication et DNS par l'utilisateur.
   - Commitable seule : oui.
5. [x] **Scope, accès et second essai**
   - Objectif : demander l'accès sans jamais bloquer une connexion.
   - Fichiers : `SpacePermission`, `SpaceAccess`, OAuth, sécurité.
   - Vérification : accordé, refusé, `invalid_scope`, session ancienne.
   - Commitable seule : oui.
6. [x] **Client du space et sonde**
   - Objectif : lire et écrire l'espace personnel.
   - Fichiers : `AtProto/Space`, `FakeSpaces`.
   - Vérification : tests d'intégration.
   - Commitable seule : oui.
7. [x] **Modèle, stockages et index**
   - Objectif : trois emplacements, index par emplacement.
   - Fichiers : entités, migrations, stockages, `Subscriptions`, `FollowedFeeds`, dépôts.
   - Vérification : comportement public inchangé ; `EXPLAIN` avant et après de `follow()` et de la lecture du repli.
   - Commitable seule : oui.
8. [x] **Déplacement et réparation**
   - Objectif : changer de visibilité sans perte.
   - Fichiers : `VisibilityChange`.
   - Vérification : tous les entrelacements testés.
   - Commitable seule : oui.
9. [x] **Écrans**
   - Objectif : ajout privé, marque, bascule, confirmation, messages, brouillon.
   - Fichiers : contrôleurs, composant, templates, traductions.
   - Vérification : fonctionnel, E2E, mobile et bureau.
   - Commitable seule : oui.
10. [x] **Repli, export et déplacement à la connexion**
    - Objectif : règles 16 à 20.
    - Fichiers : repli, OPML, listener.
    - Vérification : `FallbackTest`.
    - Commitable seule : oui.
11. [x] **Purge**
    - Objectif : effacer lignes, articles et fichiers.
    - Fichiers : `ForgottenFeeds`, dépôts, `ArticleBodies`, handler.
    - Vérification : `EXPLAIN` sur données représentatives ; suppression des fichiers dans la transaction.
    - Commitable seule : oui.
12. [x] **QA et recette**
    - Objectif : `CI=1 castor qa`, image de production, relecture indépendante du diff (sécurité, concurrence, migration).
    - Fichiers : `AGENTS.md`.
    - Vérification : critères du pitch sur de vrais comptes.
    - Commitable seule : oui.
    - Résultat du 2026-12-02 : relecture indépendante sans défaut bloquant ; quatre défauts mineurs corrigés (« Annuler » sur un flux privé, règle 6 avant l'accès à la bibliothèque, copies relues après la réparation, adresses gardées dans les journaux). Migration jouée en descente puis en montée sur une copie de la base de dev avec données : rien de perdu, schéma conforme. `CI=1 castor qa` vert. L'image de production est construite et déployée par la CI de `main`.

## Critères de sortie

- [x] L'essai de l'étape 1 est consigné, compte Bluesky compris. → l'utilisateur renonce au compte Bluesky.
- [x] Aucune connexion n'échoue à cause du scope du space, fournisseur sans spaces compris. → `SpaceScopeFallbackTest`, connexion Eurosky en production.
- [x] Aucun jeton ne part dans la file de Messenger. → les messages portent une clé de flux, un article ou un DID.
- [x] Aucun entrelacement testé ne perd un abonnement. → `VisibilityChangeTest`, `VisibilityTest`.
- [x] Une visite sans accès ne retire aucune ligne `Space`. → `AccountFeedPlacesTest`.
- [x] Une visite sans changement n'écrit rien en base. → `AccountFeedPlacesTest`, par `total_changes()`.
- [ ] `EXPLAIN` avant et après consigné pour `follow()`, la purge et le repli. → après seulement, sur 2 000 comptes, 10 000 flux et 60 000 lignes d'index : `follow()` (lecture, écriture, marque), `forgetPlace` et le repli passent tous par un index, sous 0,4 ms. Purge sur 49 000 flux : 8,75 ms sans index, 1,18 ms avec un index partiel, écarté (reconstruction de la table). L'avant n'est mesuré que pour la purge.
- [x] Migrations jouées sur une copie de base, `down()` compris. → comptes, flux, index et articles conservés.
- [x] `_lexicon.feed.rssbase.io` répond et le type est publié avant la fusion. → le 2026-12-02 : `io.rssbase.feed.subscription` et `io.rssbase.feed.library` publiés sur `did:plc:p6uzv4bkipmkgwvq6xzti4iw` (eurosky.social), enregistrement TXT créé avec flarectl.
- [x] `CI=1 castor qa` vert.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Un fournisseur avec spaces n'accorde pas le scope (`bsky.social`) | moyenne | Étape 1. Le message dit « votre fournisseur n'a pas accordé l'accès », sans accuser l'utilisateur. |
| La bêta change | moyenne | Appels isolés dans `AtProto/Space`. |
| La sonde se trompe sur une autre implémentation | moyenne | 8 hôtes sondés le 2026-12-01 ; un doute vaut un refus, donc rien n'est gardé. |
| Une erreur de scope sur la page du fournisseur, après la demande | faible | Collections nommées, DNS avant la fusion. Non rattrapée par le second essai. |
| Purge pendant « Annuler » ou entre un refus et une réapprobation | faible | Seul l'historique est perdu, le flux est relu. |
| Public ajouté alors que le privé est illisible | faible | Une visite avec accès garde le privé et supprime le public (règle 7). |
| Une copie publique d'une autre application supprimée à l'ouverture d'une page | faible | Voulu par la règle 7, seulement avec le droit d'écriture. |
| Page plus lente | moyenne | Lecture seulement si l'accès est accordé ; nonce gardé ; mesurer. |
| Fichier de contenu supprimé, transaction annulée | faible | La purge suivante reprend ; l'article garde son lien. |

## Questions ouvertes

- **Nom du space** : `io.rssbase.feed.library` est retenu pour écrire le code. Options : (a) le confirmer, (b) le changer. Recommandé : (a), à confirmer à l'étape 4, avant la publication qui le fige.
- **Comptes de l'essai** : non précisés. Options : (a) un compte Eurosky ou NPMX et un compte Bluesky, (b) un seul. Recommandé : (a), les deux architectures diffèrent.
- **Index partiel de la purge** : Options : (a) avec, (b) sans. Recommandé : décider sur `EXPLAIN` à l'étape 11.
