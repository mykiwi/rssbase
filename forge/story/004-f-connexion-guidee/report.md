# Report — Retrouver son compte par suggestions et le confirmer avant de partir chez son fournisseur

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/004-f-connexion-guidee/`
> **Amont** : `pitch.md` · `plan.md` · `review.md`

## Synthèse

- **Écarts** : 17 — 15 réalignés dans `plan.md` ou `pitch.md`, 2 laissés tels quels (détails d'implémentation).
- **Critères** : 21 / 22 atteints, cochés dans `pitch.md` ; 7 / 7 critères de sortie cochés dans `plan.md`.
- **Non livré** : aucun élément ; un critère d'acceptation reste sans preuve.
- **Dette** : 5 items, dont 1 critique avant la mise en production.

Le découpage du composant a changé pour tenir les seuils de Mago, la review a ajouté la vérification de la carte au départ et une limite par /64 avec un plafond global, et l'enregistrement de la démo a trouvé la perte du français dans les rendus du composant. Reste à vérifier en production la clé du client OAuth, Cloudflare devant l'adresse des visiteurs, et le CDN pour un autre fournisseur.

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

## Dette technique identifiée

1. **`ATPROTO_CLIENT_PRIVATE_JWK` absente de la production** — Dokploy — la carte s'affiche, mais le retour du fournisseur vers `127.0.0.1` échoue : poser la clé générée par `bin/console app:atproto:generate-client-key`. **Critique** avant toute mise en production de la connexion.
2. **Adresse des visiteurs derrière Cloudflare** — `app/src/Security/VisitorAddress.php` — si l'enregistrement de rssbase.io est en mode proxy, `getClientIp()` rend l'adresse du point de présence et un point entier partage une limite : vérifier avec `flarectl dns list --zone rssbase.io`, faire confiance aux plages de Cloudflare au besoin.
3. **Plafond de 500 recherches par minute sans quota connu** — `app/config/packages/rate_limiter.yaml` — à baisser si l'annuaire répond 429.
4. **`continue` et `confirm` sans limite de débit** — `app/src/Twig/Components/LoginForm.php` — chaque action résout un handle ou un DID vers des hôtes choisis par le visiteur, comme `POST /login` avant cette story (plan, §Hors scope).
5. **Critère « rien n'est prérempli après déconnexion » sans test** — `app/tests/E2E/` — un parcours connexion, déconnexion, retour sur `/login`.

## Leçons apprises

- **La langue d'une requête vient de sa route, pas du domaine** : `LocaleDomainListener` ne fixe que le domaine ; toute route ajoutée par un bundle (Live Components ici) doit reprendre les hôtes par langue de `config/routes.yaml`, sinon elle répond en anglais sur le site français.
- **Live signe ses props sans les dater** : une LiveProp non modifiable reste rejouable indéfiniment ; ce qu'elle affirme sur le monde extérieur (ici, l'hébergement d'un compte) se revérifie au moment de s'en servir.
- **`component.set()` de Live ne se résout qu'à la requête suivante** : l'attendre avant `action()` bloque l'action pour toujours quand le rendu n'est pas demandé.
- **Le pare-feu rend toute réponse privée** dès qu'il regarde la session, même sans la démarrer : une réponse publique et cachable doit le dire avec `AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER`.
