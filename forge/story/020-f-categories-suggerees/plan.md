# Plan technique — Le champ des catégories suggère où ranger un flux, d'après ses articles et les catégories du lecteur

> **But** : décider comment le champ des catégories montre une liste maison à tous les lecteurs, et comment le worker y apporte les suggestions du modèle de langue aux administrateurs, en 30 secondes au plus et sans exposer les catégories privées.
> **Story** : `forge/story/020-f-categories-suggerees/`
> **Amont** : `pitch.md`

## Approche retenue

La story a deux parties, livrées dans cet ordre. La première vaut seule.

**La liste, pour tous les lecteurs (règles 23 à 28).** Un contrôleur Stimulus remplace le `<datalist>` du champ par une liste au motif combobox de l'ARIA, celui du champ de connexion (`handle_combobox_controller.js`) : le focus reste dans le champ, les flèches passent par `aria-activedescendant`, et `mousedown` choisit sans faire perdre le focus. Le serveur rend toutes les options une fois, avec le nombre de flux compté sur les abonnements qu'`EditForm` a déjà lus. Le filtre, « Créer » et la limite de 10 se jouent dans le navigateur. Sans JavaScript, le `<datalist>` reste : c'est le contrôleur qui retire l'attribut `list`. L'ajout d'une pastille reste dans `categories_field_controller.js`, qui reçoit un nom au lieu de ne lire que le champ.

**Les suggestions, pour les administrateurs.** Le premier bloc de la liste est un Live Component. Il ne contient ni le champ ni les catégories du lecteur : son nouveau rendu ne peut donc toucher ni au texte tapé, ni aux cases cochées (règle 7). Le déroulé suit celui de « Récupérer l'article complet » :

1. À la première entrée dans le champ, le contrôleur de la liste appelle l'action de recherche du composant, une fois par affichage de l'écran.
2. L'action rend aussitôt un résultat de moins de 30 jours. Sinon, elle prend la recherche par un `UPDATE` conditionnel, envoie le message `SuggestCategories` et rend la barre avec `account-listener`. Une recherche déjà en cours n'en lance pas une seconde.
3. Le worker des analyses lit l'index, appelle le modèle, garde les noms valides et l'annonce par `AccountHub`. Un échec s'annonce aussi, pour ne pas attendre la fin du délai.
4. Le composant se rend à l'annonce, ou à l'échéance. Celle-ci est fixée à 28 s, car `account-listener` rend une seconde après : le message d'échec s'affiche ainsi en 30 s au plus.

L'état se lit sans colonne dédiée : résultat récent → suggestions ; recherche prise depuis moins de 28 s → barre ; recherche lancée par cet affichage et plus rien en cours → « indisponibles ». Une réponse qui arrive trop tard est gardée, et sert à la prochaine ouverture.

**La priorité.** Un transport `suggestions` passe avant `analyses` dans la commande du même worker : `messenger:consume suggestions analyses`. Une recherche double donc les analyses en attente, et un seul processus appelle le modèle. Mesures de production sur 12 jours, du 10 au 22 décembre 2026, soit 792 messages d'analyse :

| Attente | Durée |
|---|---|
| Analyse en cours au moment du clic | 10,7 s au p95, 19,5 s au p99 (attente du quota comprise) |
| Limiteur `language_models` | 8 s au plus |
| Appel au modèle | 1,2 à 3 s sur les appels relevés |
| **Total pendant une rafale** | **environ 22 s au p95, 30 s au p99** |

Le délai tient donc sauf pour un clic qui tombe sur l'une des analyses les plus lentes. C'est rare : le worker n'analyse que 7 minutes par jour environ, et hors de ces rafales il ne reste que l'appel. Depuis le 9 décembre, 14 tentatives sont restées sans réponse, pour 1 079 analyses réussies (1,3 %).

**Le client du modèle** sort de `App\Article\Analysis` vers un espace partagé, `App\LanguageModel`, qui reçoit les messages, le schéma et le lecteur de la réponse. L'analyse garde son prompt, sa réponse et son journal. Le limiteur, la clé et l'interrupteur sont communs : `ARTICLE_ANALYSIS=0` coupe aussi les suggestions (règle 4).

**Ce qui part (règles 17 à 19).** La requête est faite de :

- `feed.title`, jamais le titre choisi par le lecteur, qui est une donnée à lui ;
- l'adresse du site, sans sa partie `?…#…` ;
- les 20 derniers titres, coupés à 200 caractères ;
- les 100 catégories les plus portées parmi celles des abonnements de place `repository` et de l'abonnement modifié ;
- la langue du site, pour nommer une catégorie quand le lecteur n'en a aucune.

Elle reste ainsi sous les 2 000 tokens que le limiteur suppose par requête.

**Ce qui revient.** Le modèle répond par deux listes, `existing` et `new`, sous un schéma JSON. RssBase ne garde que des noms valides (`CategoryName`), sans doublon à la casse près, 6 au plus. Les règles 10 à 14 s'appliquent à chaque affichage, par une fonction pure qui compare ces noms aux catégories actuelles du lecteur, privées comprises : une catégorie créée depuis perd sa mention « Nouvelle », et une catégorie posée depuis disparaît.

**Ce qui se journalise.** Rien dans `language_model_call` (règle 22). Sentry reçoit `category.suggestion` par `result` (`suggested`, `none`, `failed`), `category.suggestion.delay` et `category.suggestion.tokens`. Le log d'un échec porte la classe de l'erreur et le statut HTTP, jamais la requête ni la réponse.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Appeler le modèle dans la requête de la page | Un thread de FrankenPHP resterait pris jusqu'à 30 s, et deux processus se disputeraient le quota. |
| Un troisième worker pour les suggestions | Un processus PHP de plus en permanence pour quelques recherches par jour, alors que la priorité du transport tient le délai. |
| Le transport `feeds_now` du worker des flux | Un appel de plusieurs secondes retarderait les lectures que les lecteurs attendent. |
| Une table à part, ou un pool de cache | L'effacement au désabonnement, au changement d'adresse, à la perte de la bibliothèque et après 30 jours d'absence serait à recoder à chaque endroit ; la ligne d'`account_feed` le fait déjà. |
| Garder le `<datalist>` et afficher l'IA à côté | Il n'accepte ni barre, ni groupe, ni mention « Nouvelle », et chaque navigateur l'ouvre à sa façon. |
| Symfony UX Autocomplete (Tom Select) | Une dépendance et ses styles pour un motif que le champ de connexion a déjà, sans place pour la barre. |
| Tout le champ dans le Live Component | Chaque rendu pourrait réécrire la saisie et les cases cochées (règle 7). |
| Une ligne de journal aux catégories masquées | Les noms sont aussi dans la réponse : une fois masquée, elle ne dit presque rien, pour une table à migrer. |
| Relancer quand les catégories du lecteur changent | Pendant un rangement, chaque catégorie créée relancerait un envoi à Google par flux ouvert. |

## Modèle de données

Trois colonnes sur `account_feed`, l'index des abonnements, où `skips_backlog` est déjà un état propre à RssBase :

| Colonne | Type | Rôle |
|---|---|---|
| `category_search_at` | datetime, nullable | Début de la recherche en cours ; vidée par la réponse et par l'échec |
| `suggested_categories` | JSON, nullable | Noms valides rendus par le modèle, dans l'ordre ; `[]` quand rien ne convient |
| `categories_suggested_at` | datetime, nullable | Date du résultat, valable 30 jours |

- **Durée de vie** : la ligne disparaît au désabonnement, au changement d'adresse, à la perte de la bibliothèque et après 30 jours d'absence. `AccountFeedRows::write` ne met à jour que `title` et `place` : une visite ou un changement de visibilité garde les suggestions.
- **Fusion** : l'abonnement qui reste garde les siennes, celles de l'autre partent avec sa ligne.
- **Effacement à 30 jours** : au battement de chaque minute, avec `removeAbsentSince`. Il parcourt `account_feed` en 0,4 ms pour 2 650 lignes, sans index à ajouter.
- **Migration** : trois `ALTER TABLE … ADD COLUMN`, sans reprise de données, et un `down()` par `DROP COLUMN`.
- **Principe 1 de la vision** : une donnée dérivée, temporaire, qu'une nouvelle recherche retrouve. Ni export ni migration vers le PDS.

Plans du SQL final, mesurés sur `data_bench.db` reconstruite avec 64 noms de catégories (médiane de 30 exécutions, sur un portable) :

| Requête | Plan | Durée |
|---|---|---|
| État des suggestions d'un flux | `uniq_account_did`, `uniq_feed_record_key`, `uniq_account_feed`, deux sous-requêtes sur index couvrants | 0,19 ms |
| Prise de la recherche | `uniq_account_feed` | 0,11 ms |
| Écriture du résultat, abandon | `uniq_account_feed` | 0,06 ms |
| Lecture pour le modèle (flux, 20 titres, catégories à envoyer) | `idx_article_feed_published`, `idx_account_feed_category_account_folded`, tri temporaire des 64 catégories | 2,15 ms |
| Catégories du lecteur | `idx_account_feed_category_account_folded` | 0,76 ms |
| Effacement à 30 jours | parcours d'`account_feed`, 2 650 lignes | 0,37 ms |

## Périmètre

- `app/src/LanguageModel/` (nouveau) — client partagé, appel et ses erreurs, sortis de `app/src/Article/Analysis/`, qui garde le prompt, la réponse et le journal des analyses.
- `app/src/Subscription/Suggestion/` (nouveau) — message, handler, prompt, lecture de la réponse, règles d'affichage.
- `app/src/Entity/AccountFeed.php`, `app/src/Migrations/`, `app/src/Repository/` — les trois colonnes, la prise de la recherche, l'écriture du résultat, l'effacement.
- `app/src/Twig/Components/` et son gabarit (nouveau composant) — le bloc de l'IA, sous `#[IsGranted(AdminVoter::ADMIN)]`.
- `app/src/Controller/EditForm.php`, `app/templates/feeds/edit.html.twig` — la liste, le nombre de flux, la phrase sur l'envoi à Google.
- `app/assets/controllers/` — le contrôleur de la liste (nouveau), `categories_field_controller.js` (ajout par nom).
- `app/config/packages/messenger.yaml`, `castor.php`, `infra/packages/docker-image-prod.nix` — le transport et l'ordre `suggestions analyses` du worker, en développement et en production.
- `app/config/packages/{ai,rate_limiter,http_client}.yaml`, `app/.env` — les commentaires qui ne parlent que des analyses.
- `app/src/Command/BenchDatabaseCommand.php` — des catégories plus variées pour mesurer.
- `app/translations/` — les textes, en français et en anglais.
- `AGENTS.md` — la commande du worker, les compteurs de Sentry, la règle métier et la portée d'`ARTICLE_ANALYSIS`.

## Hors scope

- **Renommer `ARTICLE_ANALYSIS`** : la variable coupe désormais les deux usages. La renommer demanderait de changer la production pour un gain de lecture.
- **Limite de recherches par compte** : utile à l'ouverture à tous les lecteurs, pas pour les seuls administrateurs.
- **Combobox commun avec la connexion** : le motif est repris, pas le code. Le champ de connexion remplit la saisie avec une suggestion, celui-ci ajoute une pastille et garde la liste ouverte.
- **Réessai d'une recherche sans réponse** : le lecteur attend, un réessai dépasserait les 30 s. Rouvrir l'écran en relance une.
- **Versions du prompt** : un prompt changé ne relance pas les suggestions gardées, qui expirent en 30 jours.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/tests/Integration/Article/` (existants) | integration | Filet de l'extraction du client : verts sans changer une assertion, seuls les espaces de noms bougent |
| Lecture de la réponse du modèle | unit | Noms vides, trop longs, en double, au-delà de 6, réponse qui n'est pas un objet |
| Règles d'affichage (10 à 14) | unit | Déjà posée, existante avant nouvelle, nom privé proposé, écriture du lecteur, « aggregator » avec et sans usage, 3 au plus, aucune |
| Handler de `SuggestCategories` | integration | Contenu exact de la requête reçue par `FakeLanguageModels` : ni DID, ni handle, ni titre choisi, ni catégorie portée seulement par d'autres abonnements privés ; résultat gardé ; échec HTTP et réponse invalide qui libèrent la recherche ; désabonnement pendant l'appel ; aucune ligne dans `language_model_call` |
| Colonnes d'`account_feed` | integration | Gardées après une visite et un changement de visibilité, perdues au désabonnement et au changement d'adresse, effacées à 30 jours |
| Le composant | functional | Refus d'Alice (403) ; résultat servi sans second appel ; nouvelle recherche après 30 jours ; barre pendant 28 s puis « indisponibles » (`mockTime`) ; recherche en cours non doublée ; rien avec 10 catégories, sans article ou modèle arrêté |
| L'écran « Modifier » | functional | Liste et nombre de flux pour Alice, sans phrase ni bloc de l'IA ; `<datalist>` toujours présent dans le HTML |
| `EditSubscriptionBrowserTest` (existant) | E2E | Reste vert tel quel : ajout au clavier et par « Ajouter » |
| La liste | E2E | Filtre sans accents, « Créer », deux ajouts de suite, flèches, Entrée, Échap, limite de 10 |
| Les suggestions, avec Bob | E2E | Visibles à l'entrée dans le champ sans rien taper ; texte tapé intact et lignes de « Vos catégories » immobiles à l'arrivée du résultat ; choix d'une suggestion puis « Enregistrer » |

**Hors scope tests** :

- La qualité des suggestions — elle dépend du modèle, et se juge en production par les administrateurs.
- L'ordre des transports et le délai réel — le worker n'existe pas dans les tests (`sync://`) ; ils se vérifient à l'étape 5, puis dans Sentry.

## Ordre d'exécution

1. [x] **Sortir le client du modèle de l'analyse** — `App\LanguageModel` reçoit le client et l'appel, l'analyse passe par lui, sans changement de comportement ; commit `♻️ refactor` à part. Vérification : les tests des analyses et d'`AdminAiTest` passent sans changer une assertion.
2. [x] **Remplacer la liste du navigateur** — la liste, son filtre, « Créer », la limite et le nombre de flux, pour tous les lecteurs. Vérification : tests fonctionnels et E2E de la liste verts, `EditSubscriptionBrowserTest` vert tel quel, champ utilisable sans JavaScript.
3. [x] **Garder les suggestions** — colonnes, migration, prise de la recherche, écriture, effacement à 30 jours. Vérification : migration montée puis descendue, tests des colonnes verts, `EXPLAIN` et durées relevés sur une `data_bench.db` aux catégories plus variées.
4. [x] **Interroger le modèle et lire sa réponse** — prompt, schéma, contrôle des noms, règles 10 à 14. Vérification : tests unitaires verts, requête d'un flux aux titres longs et à 100 catégories sous 2 000 tokens, estimés à 4 caractères par token.
5. [x] **Faire chercher par le worker** — message, handler, transport `suggestions` avant `analyses` dans `castor.php` et l'image de production, compteurs de Sentry. Vérification : tests du handler verts ; avec `castor start`, un message `suggestions` envoyé après plusieurs `analyses` est traité avant elles.
6. [x] **Montrer les suggestions dans la liste** — le composant, la recherche à l'entrée dans le champ, la barre (`animate-reading`, comme dans « Articles »), les messages et la phrase sur l'envoi. La hauteur du bloc est réservée dès l'ouverture. La barre est masquée aux lecteurs d'écran, et une région d'état hors de la liste annonce la recherche, puis son résultat. Sur la proposition de réunir deux abonnements, le composant suit celui qui reste. Vérification : tests du composant verts, et E2E de Bob.
7. [x] **Vérifier le rendu** — captures de la liste sur téléphone et écran large, en clair et en sombre, pour Alice, puis pour Bob pendant la recherche, avec 3 suggestions dont une « Nouvelle », sans suggestion et en échec. Vérification : captures montrées à l'utilisateur, champ et liste visibles sur un écran de 390 × 844 réduit par le clavier.
8. [x] **Documenter** — `AGENTS.md` et les commentaires de configuration ; le glossaire passe par son skill. Vérification : `castor qa` verte sur l'arbre propre.

## Critères de sortie

- [x] `nix develop -c castor qa` verte, sans nouvelle entrée dans `app/igor-baseline.json`, ou avec sa raison.
- [x] `castor qa:coverage --since=242e95e` (le commit de départ) : aucune ligne modifiée de `src/` sans test, ou l'exception est dite.
- [x] `EXPLAIN` du SQL final relevé sur `data_bench.db` : aucun parcours de `article`, et `account_feed` parcourue par le seul effacement.
- [x] Le journal `/admin/language-model-call` ne montre aucune recherche de suggestions.
- [x] L'image de production lance `messenger:consume suggestions analyses`.
- [ ] En production, sur les 20 premières recherches : `category.suggestion.delay` sous 30 s au p95, et `failed` sous 5 %.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Une catégorie privée part chez Google par une erreur de requête | Faible | Le test du handler compare le contenu exact de la requête, avec un abonnement privé voisin ; la place vient de `account_feed`, pas de la session |
| L'API de Google ne répond pas : le client attend 30 s, et le worker avec lui | Faible (3 messages de 30 s ou plus sur 792) | La page rend la main à 28 s ; la réponse tardive est gardée ; les analyses attendent, comme aujourd'hui |
| Le titre d'un article donne des consignes au modèle | Moyenne | Schéma JSON, noms contrôlés et échappés, rien n'est ajouté sans un choix du lecteur |
| Le modèle confond `existing` et `new` | Moyenne | RssBase ne croit pas ces listes : il compare chaque nom aux catégories du lecteur |
| La nouvelle liste gêne tous les lecteurs sur téléphone | Moyenne | Livrée seule à l'étape 2, vérifiée sur captures, `<datalist>` gardé sans JavaScript |
| Le rendu du composant fait perdre la ligne active du clavier | Moyenne | Les catégories sont hors du composant ; le contrôleur réapplique le filtre et la ligne active après chaque rendu, comme `handle_combobox` |
| Rafales d'analyses plus longues quand plus de flux seront analysés | Faible | La priorité du transport borne l'attente à une analyse en cours, quel que soit leur nombre |

## Questions ouvertes

Aucune.

## Écarts d'implémentation

- Un seul contrôleur Stimulus, `categories_field_controller.js`, porte les pastilles et la liste, au lieu de deux — elles partagent la saisie, les cases cochées et la touche Entrée, et deux contrôleurs auraient dû se synchroniser à chaque ajout.
- L'échéance de 28 s passe par `data-poll` du Live Component, et non par `endsAt` d'`account-listener` — `endsAt` se compare à l'horloge du navigateur, et une horloge décalée aurait laissé la barre affichée ; `data-poll` compte un délai relatif, recalculé à chaque rendu.
- Le message `SuggestCategories` part avec l'heure de la demande et la langue du site — le compteur du délai et la langue d'un lecteur sans catégorie en dépendent.
- La liste des catégories envoyées est aussi bornée à 2 000 caractères, en plus de 100 noms — 100 noms de 64 caractères dépassaient à eux seuls la réserve de 2 000 tokens.
- Quand une catégorie du lecteur qui convient est déjà posée, aucun nom nouveau n'est suggéré — lecture littérale de la règle 11 : l'une des siennes convient.
- Aucune capture ne montre 3 suggestions dont une « Nouvelle » — la règle 11 l'exclut : les suggestions sont toutes existantes, ou toutes nouvelles. Les deux cas ont leur capture.
- Captures en sombre seulement — le site n'a qu'un thème.
- La liste se remet dans l'écran quand la zone visible change de taille — vu sur les captures : le clavier d'un téléphone la recouvrait.
- Le log d'un échec du modèle change de texte et gagne le statut HTTP, pour les analyses aussi — le client est commun, et ne parle plus d'« article ».
- La page d'approbation du faux réseau reconnaît désormais Bob — elle ne connaissait que les handles résolus par DNS, et aucun test E2E ne le connectait.
- L'extraction du client du modèle n'a pas son commit — `/forge:implem` ne commite pas ; à séparer avec `/forge:commit`.
- `castor qa` a tourné sur l'arbre modifié, pas sur un arbre propre — même raison ; la note de QA se pose après le commit.
- Le parcours n'a pas été rejoué par un sous-agent dans un navigateur connecté — il demande une session réelle sur un PDS ; les tests E2E le jouent dans Chromium, sur le faux réseau.
- Le vrai modèle n'a reçu que trois demandes, sur deux flux inventés et une base temporaire : réponses valides en 2,3 s, 7,7 s et 8,2 s, attente du limiteur comprise — trop peu pour un p95 ou un taux d'échec, que le dernier critère de sortie mesure en production.
- Lignes modifiées sans test : la migration, la commande de la base de mesure, les accesseurs d'`AccountFeed` qu'exige l'analyse statique, et trois branches de repli, dont deux déplacées avec le client du modèle.
