# Report — Retrouver son compte par suggestions et le confirmer avant de partir chez son fournisseur

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/004-f-connexion-guidee/`
> **Amont** : `pitch.md` · `plan.md` · `review.md`

## Synthèse

- **Écarts** : 21 — 19 réalignés dans `plan.md` ou `pitch.md`, 2 laissés tels quels (détails d'implémentation).
- **Critères** : 24 / 25 atteints, cochés dans `pitch.md` ; 7 / 7 critères de sortie cochés dans `plan.md`.
- **Non livré** : aucun élément ; un critère d'acceptation reste sans preuve.
- **Dette** : 9 items, dont 1 critique avant la mise en production.

Le découpage du composant a changé pour tenir les seuils de Mago, la review a ajouté la vérification de la carte au départ et une limite par /64 avec un plafond global, et l'enregistrement de la démo a trouvé la perte du français dans les rendus du composant. Reste à vérifier en production la clé du client OAuth, Cloudflare devant l'adresse des visiteurs, et le CDN pour un autre fournisseur.

Après la première clôture, l'utilisateur a demandé une suite de retouches : lien et date courte des posts, explications masquées pour un compte déjà connecté, et une refonte de l'en-tête connecté (avatar seul, menu du compte avec le sous-menu des langues). Elles ont fait lire la table `account` à la carte et poser un cookie sans compte, deux choses que le plan excluait. La seconde review a ensuite donné sa propre base à la suite `e2e`, coupé les textes lus sur le PDS et daté les posts au fuseau du navigateur.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| Compte confirmé en six LiveProps scalaires du composant | Une LiveProp `AccountToConfirm`, logique dans `GuidedLogin` et `LoginSuggestions` | Seuils de complexité et de nombre de paramètres de Mago (implémentation) | `plan.md` §Approche retenue, §Périmètre |
| « Oui, continuer » part chez l'issuer enregistré sur la carte | `GuidedLogin::start()` résout à nouveau le DID et refuse si l'issuer a changé | Review [SECU] : Live signe les props sans expiration, une carte gardée se rejoue après un déménagement du compte | `plan.md` §Approche retenue, §Mécanismes mobilisés |
| Limite par `Request::getClientIp()` | Limite par `VisitorAddress` (IPv6 par /64) et plafond `login_suggestions_total` de 500 par minute | Review [SECU] : un client IPv6 dispose d'un /64 ; le plafond est une estimation, aucun quota de l'annuaire n'a été trouvé | `plan.md` §Mécanismes mobilisés, §Périmètre |
| Rendus Live traduits par `LocaleDomainListener` | Routes `/_components` localisées par hôte | Le listener ne fixe que le domaine ; trouvé en enregistrant la démo, test en échec avant le correctif | `plan.md` §Mécanismes mobilisés, §Impacts transverses |
| Annuaire en échec : liste vide | `AccountDirectory::search()` rend `null`, la page n'affiche rien | Une liste vide affichait « Aucun compte trouvé », contraire à la règle 9 (implémentation) | `plan.md` §Périmètre |
| Rôle combobox écrit dans le HTML | Posé par le contrôleur Stimulus | Review [A11Y] : sans scripts, aucune liste ne s'ouvre | `plan.md` §Approche retenue |
| Relais des avatars aux limites de 5 et 10 s | 3 s au plus | Review [ROBUSTESSE] | — (détail d'implémentation) |
| Avatar de l'en-tête lu sur le PDS (hors scope du plan) | L'en-tête affiche la miniature relayée par `/avatars`, comme la liste et la carte ; l'utilisateur en session garde le CID, et `__unserialize()` reprend les sessions qui portent encore `avatarUrl` | Demande de l'utilisateur après la livraison : l'avatar de « Mes flux » différait de celui de la liste. L'en-tête dépend désormais du CDN de Bluesky, ce que la story 002 évitait | `plan.md` §Périmètre, §Hors scope |
| `LoginController::show()` modifié | Inchangé | `show()` passait déjà saisie et erreur (implémentation) | `plan.md` §Périmètre |
| `LoginFormComponentTest.php` | `LoginSuggestionsComponentTest.php` et `LoginConfirmationComponentTest.php` | Seuil du nombre de méthodes de Mago (implémentation) | `plan.md` §Périmètre, §Stratégie de test |
| `symfony.lock` modifié | Inchangé ; `reference.php` et `schema.json` régénérés | Aucune recette pour `symfony/rate-limiter` (non tracée) | `plan.md` §Périmètre |
| Règle 10 : rien n'est retenu sur l'appareil | Le cookie `signed_in_before`, sans compte, retient qu'une connexion a réussi sur le navigateur ; la ligne du mot de passe en dépend | Demande de l'utilisateur : ne plus montrer les explications à qui s'est déjà connecté ; aucun compte n'est connu avant la saisie | `pitch.md` §Règles métier (règles 10, 22) ; `plan.md` §Modèle de données, §Périmètre |
| Carte identique pour tout visiteur | La carte d'un compte présent dans la table `account` n'a ni introduction, ni posts, ni ligne du fournisseur | Demande de l'utilisateur, « si cette personne s'est déjà connectée » ; le cookie, d'abord retenu pour ne rien révéler, a cédé la place à la table. La carte dit donc si un compte a utilisé RssBase | `pitch.md` §Règles métier (règle 21) ; `plan.md` §Approche retenue, §Impacts transverses |
| Aucune requête SQL ajoutée | `AccountRepository::hasSignedIn()`, par l'index unique `uniq_account_did` (`EXPLAIN QUERY PLAN` sur 20 000 comptes) | Conséquence de la règle 21 | `plan.md` §Critères de sortie, §Modèle de données |
| `GuidedLogin::start()` lance l'autorisation | `ConfirmedDeparture::start()` | `GuidedLogin` lit la table `account` : une sixième dépendance dépassait le seuil de Mago, et le départ n'en partage aucune avec la carte | `plan.md` §Approche retenue, §Périmètre |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Critère « après une connexion puis une déconnexion, la page ne propose ni ne préremplit aucun compte » | Livré par construction (rien n'est stocké dans le navigateur), mais aucun test ne le vérifie | Dette n° 5 |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| `Cid`, `Handle::normalizeInput()` et `tryFromInput()` | Validation et normalisation partagées par l'annuaire, la route des avatars et le profil (implémentation) | `plan.md` §Périmètre |
| `FakeDirectory`, trait `ResetsRateLimiters`, `templates/avatar/neutral.svg.twig` | Seuils de Mago sur le faux réseau ; compteurs du limiteur gardés d'un test à l'autre ; image de repli de la route | `plan.md` §Périmètre |
| `NO_AUTO_CACHE_CONTROL_HEADER` sur `/avatars` | Le pare-feu rend toute réponse privée, y compris celles qui ne dépendent pas du visiteur (implémentation) | — |
| Trois derniers posts sur la carte, lus sur le PDS (`ProfileReader::latestPosts()`), absents pour un compte au label `!no-unauthenticated` ; introduction qui nomme le domaine du fournisseur ; « autoriser » en français | Demande de l'utilisateur après la review, pour reconnaître son compte d'un coup d'œil | `pitch.md` §Règles métier (règle 14), §Critères d'acceptation ; `plan.md` §Périmètre |
| Introduction « compte Atmosphere » et composant `Site:AtmosphereLink` | Demande de l'utilisateur pendant la story, aligné sur l'accueil | `plan.md` §Périmètre |
| Espaces insécables du français et contrôle dans `castor qa:translations` | Demande de l'utilisateur : « mot de passe » suivi d'un « : » renvoyé à la ligne | `plan.md` §Périmètre ; `.claude/rules/translations.md` |
| Date des posts en chiffres (« 23/11/26 »), lien vers le post sur bsky.app | Demande de l'utilisateur ; la clé vient de l'URI de l'enregistrement, refusé s'il appartient à un autre compte | `pitch.md` §Règles métier (règle 14) ; `plan.md` §Périmètre, §Stratégie de test |
| En-tête connecté : avatar seul, nom et handle au survol, le compte ouvre un menu (sous-menu « Langue », « Se déconnecter ») ; liens changelog, code source et Bluesky retirés ; nom affiché gardé en session ; contrôleur `disclosure` | Demande de l'utilisateur, hors pitch ; un `<details>` pour que la déconnexion marche sans scripts | `plan.md` §Périmètre, §Stratégie de test |
| Base `var/data_e2e.db` de la suite `e2e`, textes du PDS coupés aux limites du lexique, contrôleur `local-date` et fuseau `TZ` du navigateur des tests | Seconde review : [TEST] suites en concurrence sur une même base, [ROBUSTESSE] textes non bornés dans les props et la session, [UX] dates des posts en UTC | `pitch.md` §Règles métier (règle 14) ; `plan.md` §Périmètre, §Stratégie de test |

## Dette technique identifiée

1. **`SYMFONY_DECRYPTION_SECRET` à poser en production** — Dokploy — la clé du client OAuth est maintenant dans le coffre (`app/config/secrets/prod/`), que l'image ne déchiffre qu'avec cette variable : sans elle, l'image refuse de démarrer. **Critique** avant toute mise en production.
2. **Adresse des visiteurs derrière Cloudflare** — `app/src/Security/VisitorAddress.php` — si l'enregistrement de rssbase.io est en mode proxy, `getClientIp()` rend l'adresse du point de présence et un point entier partage une limite : vérifier avec `flarectl dns list --zone rssbase.io`, faire confiance aux plages de Cloudflare au besoin.
3. **Plafond de 500 recherches par minute sans quota connu** — `app/config/packages/rate_limiter.yaml` — à baisser si l'annuaire répond 429.
4. **`continue` et `confirm` sans limite de débit** — `app/src/Twig/Components/LoginForm.php` — chaque action résout un handle ou un DID vers des hôtes choisis par le visiteur, comme `POST /login` avant cette story (plan, §Hors scope).
5. **Critère « rien n'est prérempli après déconnexion » sans test** — `app/tests/E2E/` — un parcours connexion, déconnexion, retour sur `/login`. `ReturningVisitorTest` fait ce parcours mais ne vérifie que la ligne du mot de passe.
6. **Sessions ouvertes avant le nom affiché** — `app/src/Security/AtProtoUser.php` — l'en-tête n'y montre que le handle jusqu'à la prochaine connexion, jusqu'à 90 jours : relire le profil au rafraîchissement du jeton rafraîchirait aussi un nom ou un avatar changé.
7. **Cookie `signed_in_before` posé sans consentement** — `app/src/Security/ReturningVisitor.php` — il n'est pas strictement nécessaire au service : vérifier s'il relève de l'exemption de consentement des traceurs.
8. [ ] **[A11Y] Connecté, la navigation de l'en-tête s'annonce « Ailleurs » mais ne contient que le compte** — `app/templates/components/Site/Header.html.twig:41` — le libellé décrivait les liens vers le changelog, le code source et Bluesky, retirés pour un utilisateur connecté. Un lecteur d'écran annonce « Ailleurs, navigation » devant le menu du compte. Donner un autre libellé quand l'utilisateur est connecté, ou sortir le compte de cette navigation.
9. [ ] **[SECU] La carte dit si un compte a utilisé RssBase, et `continue` n'a pas de limite de débit** — `app/src/Twig/Components/LoginForm.php:90` — la révélation est voulue (règle 21, arbitrage de l'utilisateur), mais sans limite n'importe qui peut tester une liste de handles à la chaîne. La dette n° 4 du `report.md` couvre désormais ce cas : une limite par visiteur sur `continue`, comme `login_suggestions`, le bornerait.

## Leçons apprises

- **La langue d'une requête vient de sa route, pas du domaine** : `LocaleDomainListener` ne fixe que le domaine ; toute route ajoutée par un bundle (Live Components ici) doit reprendre les hôtes par langue de `config/routes.yaml`, sinon elle répond en anglais sur le site français.
- **Live signe ses props sans les dater** : une LiveProp non modifiable reste rejouable indéfiniment ; ce qu'elle affirme sur le monde extérieur (ici, l'hébergement d'un compte) se revérifie au moment de s'en servir.
- **`component.set()` de Live ne se résout qu'à la requête suivante** : l'attendre avant `action()` bloque l'action pour toujours quand le rendu n'est pas demandé.
- **La base de test garde ses lignes d'un test à l'autre** : d'autres tests connectent Alice, et la table `account` la garde ; un test qui dépend de cette table la vide d'abord, sinon son résultat dépend de l'ordre des tests. Et `castor qa` lance les suites `default` et `e2e` en même temps : un état qu'elles partagent rend leurs tests aléatoires, d'où la base propre à la suite `e2e`.
- **`phpunit` lancé seul ne reconstruit pas la feuille de style** : seule la cible `make stylesheet` (que `castor qa` appelle) la reconstruit ; une classe Tailwind nouvelle manque alors aux tests E2E et aux captures.
- **Le pare-feu rend toute réponse privée** dès qu'il regarde la session, même sans la démarrer : une réponse publique et cachable doit le dire avec `AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER`.
