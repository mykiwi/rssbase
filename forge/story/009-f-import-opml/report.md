# Report — Importer ses abonnements d'un fichier OPML en choisissant ce qui reste privé

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/009-f-import-opml/`
> **Amont** : `pitch.md` · `plan.md` · `review.md`

## Synthèse

- **Écarts** : 14 — 14 réalignés dans `plan.md`/`pitch.md`, 0 laissés tels quels.
- **Critères** : 20 / 22 atteints, cochés dans `pitch.md` ; 7 / 10 critères de sortie cochés dans `plan.md`.
- **Non livré** : 3 (un test de bout en bout, un essai manuel, une QA en mode CI).
- **Dette** : 7 items, dont 1 critique.

Les écarts viennent des limites de Mago, qui ont découpé les classes prévues, d'une écriture regroupée par lots pour ne pas relire le compte à chaque flux, et de la revue, qui a ajouté la protection des flux de la bibliothèque, la validation de la seule revue affichée avec un plafond de 10 000 flux, la marque `skips_backlog` et 10 lignes en vol par import. Restent des vérifications en environnement réel.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| Validation et accord à l'étape 5 | Dès l'étape 3, l'étape 5 n'ajoutant que le worker | Chaque commit devait fonctionner seul (implem) | `plan.md` §Ordre d'exécution |
| Clés `import_id`, `line_id` ; index partiel sur `feed_key` | `opml_import_id`, `opml_import_line_id` ; index simple | Règle `.claude/rules/doctrine.md` ; le diff de Doctrine pour SQLite n'écrit pas de `WHERE` (implem) | `plan.md` §Modèle de données |
| Écriture à chaque annonce du worker | Dès que 50 lignes attendent ou qu'aucune ne reste à ouvrir, sinon toutes les 30 s | Chaque écriture relit tous les abonnements du compte (implem) | `plan.md` §Approche retenue, `pitch.md` §Règles métier (17) |
| Purge des revues par `RefreshDueFeedsHandler` | Par `ForgottenFeeds`, qu'il appelle | Le gestionnaire du battement avait déjà 5 dépendances, la limite de Mago (implem) | `plan.md` §Mécanismes mobilisés, §Ordre d'exécution |
| `createdAt` = instant de la validation | `opml_import.created_at` reposé à la validation | Pas de colonne de plus (implem) | `plan.md` §Modèle de données |
| Toutes les lignes en file à la validation | 10 lignes en vol par import, la suivante après chaque ligne (`DispatchAfterCurrentBusStamp`) | Review [ROBUSTESSE] un import démesuré retardait ceux de tous les autres | `plan.md` §Approche retenue, §Alternatives écartées |
| Renvoi d'une ligne `pending` depuis 10 min | Seulement quand la file `imports` est vide et que rien n'est parti depuis une minute | Review [PERF] les lignes en file repartaient toutes les 10 minutes | `plan.md` §Approche retenue, §Risques et mitigations |
| Aucune limite du nombre de flux (règle 3) | 10 000 nouveaux flux au plus, validation de la seule revue affichée et de toutes ses lignes | Review [SECU] revue remplacée ou choix tronqués démarrés en public ; plafond choisi par l'utilisateur | `pitch.md` §Règles métier (3, 9), `plan.md` §Approche retenue |
| Lire avant d'indexer suffit (règle 24) | Marque `account_feed.skips_backlog` pour un flux en échec | Review [BUG] la première lecture réussie d'un flux en échec rendait tout non lu | `pitch.md` §Règles métier (24), `plan.md` §Modèle de données |
| Flux suivis = abonnements lus dans le compte | Abonnements lus et index du compte (`FollowedKeys`) | Review [SECU] un flux privé de la bibliothèque pouvait être republié | `pitch.md` §Règles métier (7), `plan.md` §Périmètre |
| Réponse d'écriture perdue = échec | Emplacement relu, lignes présentes comptées écrites | Review [BUG] flux comptés déjà suivis et non indexés | `plan.md` §Approche retenue |
| Message déjà affiché pour un abonnement privé gardé par RssBase (règle 12) | Le bilan compte ces flux à part et dit pourquoi | Non tracée | `pitch.md` §Règles métier (12) |
| Test e2e du dépôt au bilan | Le test e2e prépare la revue en base | Chromium ne transmet pas le contenu d'un fichier aux requêtes interceptées (implem) | `plan.md` §Stratégie de test |
| Erreur inattendue du worker | Ligne marquée en échec puis exception relancée | Review [ROBUSTESSE] l'import ne finissait jamais et bloquait le compte | `plan.md` §Approche retenue, §Risques et mitigations |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Critère « Importer un vrai export de FreshRSS » de bout en bout | Seule la revue de l'export FreshRSS est testée ; l'écriture l'est sur l'export Miniflux | Dette n°4 |
| Critère de la règle 18 (essai manuel sous `castor start` avec deux comptes) | Non fait : il faut deux vrais comptes connectés | Dette n°1 |
| Critère de sortie `CI=1 castor qa` | `castor qa` vert, le mode CI (vérification du formatage, `composer audit`) non lancé | Dette n°6 |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| Services et repositories de plus (`StartImportController`, `ImportReviewPage`, `OpmlReviewRepository`, `OpmlImportSummaryRepository`, `AccountFeedRows`, `ImportQueue`, `FirstReading`, `ImportedSubscriptions`, `OpenedFeed`…) | Limites de Mago : 5 paramètres, nombre de méthodes et de propriétés (implem) | `plan.md` §Périmètre |
| Jetons CSRF sans état `import` et `import_start` | Comme les autres formulaires (implem) | `plan.md` §Périmètre, §Impacts transverses |
| Message de taille pour une requête vidée par `post_max_size` | Review [UX] la page répondait « accès refusé » | `plan.md` §Périmètre |
| Pluriel ICU du compte de l'import | Review [I18N] | — |
| Remise à zéro des tables de l'import entre les tests | Un import d'un test précédent remplaçait le formulaire (implem) | `plan.md` §Périmètre |

## Dette technique identifiée

1. **Règle 18 non vérifiée** — un import de plusieurs centaines de flux sous `castor start` ne doit pas retarder l'abonnement d'un second compte, et deux imports doivent avancer tour à tour (review, « Hors review »).
2. **`max_input_vars` sous FrankenPHP** — une revue proche de 10 000 lignes doit arriver entière ; le noyau de test ne lit pas de vrai corps HTTP (review, « Hors review »).
3. **Migrations au déploiement** — `Version20261204095507` (deux tables) et `Version20261204115705` (colonne sur `account_feed`) s'exécutent au démarrage du conteneur de production. **Critique** au déploiement si l'une échoue sur la base réelle (review, « Hors review »).
4. **Import de bout en bout de l'export FreshRSS** — test fonctionnel qui écrit les flux de `freshrss.opml` (critère non coché).
5. **Import validé jamais écrit** — ses lignes, adresses privées comprises, restent indéfiniment (choix du challenge) ; à revoir si la table grossit (plan, §Risques et mitigations).
6. **`CI=1 castor qa`** — vérification du formatage et `composer audit` à passer, au plus tard par la CI au push.
7. **Revue de 1 000 lignes au lecteur d'écran** — boutons radio dans un `fieldset` légendé, parcours non vérifié (plan, §Questions ouvertes).

## Leçons apprises

- **Les limites de Mago dessinent le code** : 5 paramètres de constructeur et une dizaine de méthodes par classe ont imposé une douzaine de classes que le plan ne prévoyait pas ; un plan sur cette base de code gagne à prévoir les services petits dès le départ.
- **Un bus synchrone et une chaîne de messages font une récursion** : en test, chaque ligne ouvrait la suivante à l'intérieur d'elle-même et PHP s'arrêtait vers 200 lignes ; `DispatchAfterCurrentBusStamp` en fait une boucle.
- **« Déjà suivi » ne se lit pas seulement dans le compte** : une session sans accès à la bibliothèque ne la lit pas, et l'index du compte reste la seule trace de ses flux privés.
- **Chromium ne transmet pas le contenu d'un fichier téléversé** aux requêtes que les tests e2e interceptent : un dépôt de fichier se teste en fonctionnel.
- **L'identity map de Doctrine survit entre deux traitements d'un même test** : une date reculée en SQL ne se voit pas sans vider le gestionnaire d'entités.
