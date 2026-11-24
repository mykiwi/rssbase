# Report — S'abonner à des flux depuis RssBase et garder ses abonnements dans son compte AT Protocol

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/003-f-abonnement-flux/`
> **Amont** : `pitch.md` · `plan.md` · `review.md`

## Synthèse

- **Écarts** : 22 — 20 réalignés dans `plan.md` et `pitch.md`, 2 laissés tels quels.
- **Critères** : 25 / 28 atteints, cochés dans `pitch.md` ; 7 / 10 critères de sortie cochés dans `plan.md`.
- **Non livré** : 7 éléments, tous des vérifications sur un vrai compte, la publication du lexicon ou des critères sans preuve.
- **Dette** : 9 items, dont aucun critique.

Le livré suit le plan, à des découpages près que les seuils de Mago ont imposés, et à trois corrections de review qui ont changé l'approche : la reprise de l'import, les durées par opération et la fenêtre d'écoute du hub. Les huit mineurs de la review sont corrigés après la livraison, dont deux qui changent le contrat du lexicon avant sa publication : la forme de `feedUrl` et les redirections retenues. Restent les vérifications sur un vrai compte, la publication du lexicon et trois défauts relevés par une relecture interrompue.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| `?Pds $pds` ajouté à `AtProtoUser`, repris par `__unserialize()` | `AtProtoUser` inchangé ; `AccountPds` lit le PDS dans le document DID pour toutes les sessions, gardé une heure | Un sixième paramètre du constructeur dépasse le seuil de Mago (implémentation) | `plan.md` §Modèle de données, §Périmètre, §Stratégie de test, §Risques |
| Liste dédoublonnée par clé de record | Dédoublonnée par l'adresse normalisée de `feedUrl` | Un client qui ne dérive pas la clé écrit un second record du même flux (implémentation) | `plan.md` §Approche retenue, §Périmètre |
| `title` de 512 caractères | 512 graphèmes et 5 120 octets, coupé entre deux graphèmes | Lexicon compte `maxLength` en octets (implémentation), puis [BUG] Un titre peut dépasser la borne en octets du schéma | `plan.md` §Modèle de données, §Périmètre |
| `feed.client` à 5 redirections | `FeedLocator` suit lui-même 5 redirections, chacune repassant par la garde des réseaux privés | `MockHttpClient` ne suit pas les redirections, et chaque adresse doit passer la garde (implémentation) | `plan.md` §Approche retenue |
| Un lot en échec supprime les lots déjà écrits | La collection est relue : un import complet reste, sinon les records de l'import, reconnus à leur clé et à leur date, sont supprimés | [ROBUSTESSE] Un import de plus de 200 flux qui échoue en route peut rester partiel pour toujours | `plan.md` §Approche retenue, §Périmètre, §Stratégie de test, §Risques |
| Bornes de 10 s par requête | Une échéance par opération (15 s par recherche, 20 s par liste) et 30 adresses ouvertes par minute et par compte | [SECU] Une recherche de flux n'a ni durée totale ni limite de débit | `plan.md` §Approche retenue, §Mécanismes mobilisés, §Périmètre, §Stratégie de test, §Risques |
| Relecture de la liste à chaque ouverture de l'abonnement, cookie d'abonné de 120 s à chaque rendu | Relecture à la première ouverture ; jeton qui expire avec la fenêtre de la connexion | [BUG] L'écoute du hub ne s'arrête pas quand l'import finit avant l'abonnement de la page | `plan.md` §Approche retenue, §Mécanismes mobilisés, §Risques |
| Délai d'« Annuler » simple | Délai suspendu au survol et au focus, un message par désabonnement, focus rendu à la ligne rétablie | Implémentation, puis [A11Y] Le délai d'« Annuler » court sous le focus, et le focus se perd | `plan.md` §Approche retenue, §Stratégie de test |
| Bloc de réapprobation pour le seul compte sans écriture | Aussi après une écriture refusée, dans la page et dans la liste, et après l'échec de la réapprobation | [PLAN] Après un refus d'écriture, le message demande d'approuver de nouveau, sans bouton | `plan.md` §Périmètre, §Stratégie de test |
| `FeedsController` porte la page, l'abonnement, le choix et la réapprobation | `SubscribeController` porte l'abonnement et le choix, `FeedsPage` le rendu repris en échec | Seuils de Mago (implémentation) | `plan.md` §Périmètre, §Stratégie de test |
| Tests de `RepoClient`, de `FeedLocator` et de l'import en un fichier chacun | Répartis en plusieurs classes, avec des traits partagés | Seuil de méthodes par classe de Mago (implémentation, review) | `plan.md` §Périmètre |
| `AccountDisplayTest` adapté au formulaire de « Mes flux » vide | Non modifié : `SubscribeTest` vérifie le formulaire et l'invitation | Non tracée | `plan.md` §Périmètre |
| Chemin navigateur de Mercure hors des tests | Faux flux `FakeMercureStream` servi par le noyau de test, cookie et sujet exigés, rien de rejoué | Le noyau de test n'a pas de hub (implémentation), puis les mises à jour rejouées cachaient la boucle d'écoute (review) | `plan.md` §Périmètre, §Stratégie de test |
| `MERCURE_JWT_SECRET` de développement dans `app/.env` | Vide dans `app/.env`, tiré par `castor start` à chaque démarrage, et une valeur de développement dans `app/.env.dev` pour `docker:up` | Implémentation, puis [BUG] Sous `docker:up`, « Mes flux » répond 500 pendant deux minutes après une connexion ; une valeur non vide dans `app/.env` masquerait le coffre de production | `plan.md` §Périmètre |
| `MERCURE_PUBLIC_URL` dans `app/.env` | `public_url` relatif dans `mercure.yaml` : chaque site sert le hub sur son hôte | Le cookie d'abonné reste sur l'hôte du site (implémentation) | `plan.md` §Périmètre |
| `EXPLAIN QUERY PLAN` de la file à relever | Relevé en review et consigné | Exigence de l'`AGENTS.md` | `plan.md` §Modèle de données |
| Session : `?Pds` repris d'une session ancienne, testé | Sans objet, la session de l'utilisateur ne change pas de forme | Suit le premier écart | `plan.md` §Stratégie de test, §Risques |
| Scope accordé lu dans le profiler | Lu dans la session | Le profiler ne garde pas les réponses (implémentation) | — |
| Adresse retenue après toutes les redirections | Après les seules redirections permanentes (301, 308) ; une redirection temporaire garde l'adresse d'avant elle | [ROBUSTESSE] Une redirection temporaire remplace l'adresse du flux | `plan.md` §Approche retenue, §Modèle de données, §Stratégie de test ; `pitch.md` §Règles métier (règle 7) |
| Adresse gardée telle que saisie ou trouvée | Sérialisée par le URL Standard, quelle que soit sa source ; espaces invisibles retirés autour de la saisie | [BUG] L'adresse saisie n'a pas la forme canonique des liens découverts | `plan.md` §Approche retenue, §Modèle de données, §Stratégie de test ; `pitch.md` §Règles métier (règle 7) |
| Deux messages d'échec de la recherche | Un troisième pour un flux trop volumineux | [UX] Un flux de plus de 2 Mio passe pour injoignable | `plan.md` §Approche retenue, §Stratégie de test ; `pitch.md` §Règles métier (règle 4) |
| Rendu vérifié en clair et en sombre | Le site n'a qu'un thème sombre | Implémentation | — |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Publication du lexicon et `_lexicon.feed.rssbase.io` (étape 10, critère de sortie) | Reporté : demande le compte AT Protocol de RssBase et un jeton Cloudflare (implémentation) | Dette n° 6 |
| Vérifications avec un vrai compte : relecture par `getRecord`, réponse à une création sur clé existante, durée de l'import, temps de rendu, Mercure sur `castor start` (étapes 3, 7, 9, critère de sortie) | Reporté (implémentation : « Restent à vérifier ») | Dette n° 5 |
| Critère de sortie : l'échec d'un lot ne laisse aucun record importé | Deux cas restent ouverts : un worker tué entre deux lots, un lot écrit après la relecture | Dettes n° 1 et 4 |
| Critère : un abonnement se lit dans le compte avec un outil tiers | Demande un vrai compte | Dette n° 5 |
| Critère : un abonnement apparaît sur un second appareil et après une reconnexion | Aucun test ne le vérifie ; la liste est relue dans le PDS à chaque rendu | Dette n° 8 |
| Critère : les flux Skyreader apparaissent sans recharger, avec leur titre et leur ordre | Le titre et l'ordre ne sont vérifiés qu'en unitaire, et le hub réel n'est pas essayé | Dettes n° 5 et 8 |
| Vérification HIG du rendu par Playwright MCP (étape 9) | Non tracée à l'implémentation ; Playwright MCP n'a pas démarré pendant la review | Dette n° 7 |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| `Base32`, `WriteAnswer`, `Feed`, `FeedCandidate`, `FeedPage`, `FeedTitle`, `WebAddress`, et le faux PDS découpé en sept classes | Seuils de Mago (implémentation) | `plan.md` §Périmètre |
| `RecordDatetime` | Une lecture stricte des dates de records : un analyseur souple lirait « now » (implémentation) | `plan.md` §Périmètre |
| Pool `cache.account_pds` | Le PDS lu dans le document DID à chaque rendu (implémentation) | `plan.md` §Périmètre, §Mécanismes mobilisés |
| `Deadline`, limiteur `feed_lookups`, gabarit `_reauthorize.html.twig` | Correctifs de review | `plan.md` §Périmètre |
| Adresse avec identifiants refusée | Le record est public (implémentation) | `plan.md` §Approche retenue |
| `twig/html-extra` 3.31.1 | Avis de sécurité du jour (implémentation) | `plan.md` §Périmètre |
| Réglages `RSSBASE_LEXICON_*` dans `.env.dist` | La tâche `lexicon:publish` les lit comme ceux de `prod:deploy` | `plan.md` §Périmètre |
| `Redirection`, `FeedTooLarge`, `AnswerTooLarge`, `FeedAddressFormTest`, `SubscribeController::lookupError`, demande de nonce sans corps dans `FakeOutages` | Correctifs des mineurs de review, découpés pour les seuils de complexité et de méthodes de Mago | `plan.md` §Périmètre (sauf `lookupError` et `FakeOutages`, internes) |
| Message `feeds.error.write_refused` reformulé | « pour suivre ce flux » était faux après un désabonnement refusé (correctif de review) | — |

## Dette technique identifiée

1. **[ROBUSTESSE] Un lot que le client abandonne au bout de 10 s peut être écrit après la relecture** — `app/src/Subscription/Import/ImportFromSkyreaderHandler.php` (`isComplete`) — le PDS poursuit l'écriture quand le client coupe : la relecture qui suit ne voit pas ce lot, les lots précédents sont supprimés, puis le lot en retard arrive, et l'import reste partiel. Le faux PDS écrit toujours avant de perdre la réponse. Action : relire après les suppressions et recommencer, en un nombre de tours borné ; vérifier sur un vrai PDS que ses écritures d'un même dépôt passent l'une après l'autre. Source : relecture indépendante interrompue, analysée en session.
2. **[BUG] La première ouverture seule relit la liste : une fin d'import publiée pendant une réouverture du flux est perdue** — `app/assets/controllers/import_listener_controller.js` (`{ once: true }`) — le hub ferme le flux entre 80 et 100 % de la vie du jeton, le navigateur le rouvre quelques secondes plus tard, et le transport `local` ne garde rien. Rare : un import qui finit entre environ 90 et 120 s après la connexion. Action : retirer `once`, l'expiration fixe du jeton bornant déjà les relectures, et refaire le test navigateur qui en compte deux. Source : relecture indépendante interrompue, analysée en session.
3. **[A11Y] Le délai d'« Annuler » repart quand le pointeur quitte le message alors que le focus y est encore** — `app/assets/controllers/dismiss_controller.js` (`resume`) — `pointerleave` relance le minuteur sans regarder le focus. Action : ne relancer que si ni le pointeur ni le focus ne restent sur le message. Source : relecture indépendante interrompue, analysée en session.
4. **Import interrompu par l'arrêt du worker entre deux lots** — les lots déjà écrits restent, et les connexions suivantes trouvent la collection non vide : l'import reste partiel. Écrit dans le docblock du gestionnaire et le §Risques du plan. Action : un marqueur d'import en cours, ou un arrêt propre du worker (le PHP du projet n'a pas `pcntl`).
5. **Vérifications avec un vrai compte, du plan et de la review (« Hors review »)** — un abonnement et un flux importé relus par `com.atproto.repo.getRecord` sans RssBase ; la réponse d'un vrai PDS à une création sur une clé existante et à une suppression d'un record absent (le faux suppose un 500) ; l'import et la liste remplie par Mercure sur `castor start` ; la durée de l'import et le temps de rendu de « Mes flux » avec quelques centaines de flux ; l'accord du scope par Bluesky ; « Mes flux » sous `docker:up` après une connexion, avec la clé de `app/.env.dev` ; le cookie `__Secure-mercure_access_token` et le flux d'événements derrière le proxy inverse de la production. Action : les faire avant la mise en production, et reporter le relevé du doublon dans `FakeRepository`.
6. **Publication du lexicon** — étape 10 du plan : `castor lexicon:publish` sur le compte AT Protocol de RssBase et l'enregistrement `_lexicon.feed.rssbase.io` par flarectl. Action : créer le compte, publier, relire le schéma par `com.atproto.repo.getRecord`.
7. **Rendu du bloc « Approuver de nouveau » dans la liste et du message d'« Annuler »** — étape 9 du plan : vérification par Playwright MCP en clair et en sombre, sur petit et grand écran, au clavier (HIG). Playwright MCP n'a pas démarré pendant la review. Action : la faire.
8. **Critères d'acceptation sans test** — un abonnement vu sur un second appareil et après une reconnexion ; les flux Skyreader dans « Mes flux » avec leur titre et l'ordre de leurs dates. Action : un test fonctionnel pour chacun.
9. **Clé des records écrits avant la forme du URL Standard** — `app/src/Feed/FeedAddress.php` — un record dont le `feedUrl` a un hôte accentué, un caractère non ASCII dans le chemin ou un segment `..` garde la clé de l'ancienne forme. La liste le montre, dédoublonnée par l'adresse normalisée, mais un nouvel abonnement au même flux écrit un second record sous la nouvelle clé. Action : relever s'il en existe dans les comptes déjà connectés, et sinon rien.

## Leçons apprises

- **Les seuils de Mago dessinent le code** : cinq paramètres, une dizaine de méthodes et une complexité bornée par classe ont découpé dix classes et le faux PDS. Un plan qui ajoute une dépendance à une classe chargée doit prévoir où elle va.
- **Une borne par requête ne borne pas une opération** : six redirections, ou cent pages, multiplient les 10 s du client. Une opération de plusieurs requêtes prend son échéance au plan.
- **Un faux plus généreux que le vrai cache les défauts** : le faux hub rejouait les mises à jour passées et ignorait le cookie, et deux défauts de l'écoute sont passés au vert. Un faux reproduit aussi ce que le service ne fait pas.
- **Le survol suspend le délai d'« Annuler »** : après un clic, le message apparaît sous le pointeur, et un test de focus passe alors sur le code défectueux. Un test de focus se joue au clavier seul, pointeur écarté.
- **Rejouer un test sur l'ancien code demande des copies** : l'autoload de Composer et AssetMapper suivent les liens symboliques de `vendor/` et `assets/vendor/` jusqu'à l'arbre principal, et chargent le nouveau code.
- **Une valeur non vide dans `app/.env` masque le coffre** : Symfony ne lit le coffre que pour une variable vide ou absente de `$_ENV`. Une valeur de développement d'un secret va dans `app/.env.dev`, comme `APP_SECRET`.
