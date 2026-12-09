# Plan technique — Sauter la QA de la CI pour un arbre déjà validé en local

> **But** : figer le comment d'une attestation locale de la QA, une note git posée sur l'arbre d'un commit, que la CI lit pour ne pas refaire la QA avant de déployer, et de `castor push`, qui la produit et la pousse.
> **Registre** : technique
> **Story** : `forge/story/014-t-qa-locale-attestee/`
> **Amont** : aucun

## Motivation

Chaque push sur `main` lance dans Spindle `castor qa` en entier, puis le déploiement (`.tangled/workflows/ci.yml`). La QA a pourtant déjà tourné en local, avec le même flake, sur le même contenu : la CI refait le même travail, sur un exécuteur partagé (2 vCPU, jusqu'à 16 travaux par hôte, `forge/stack.md`) où les tests e2e doivent être relancés quand la machine est chargée (`.castor/qa.php:335-346`).

Sur les 18 derniers pipelines réussis de `main` (de `d0570964` à `48e4b327`, page des pipelines de tangled.org, 2026-12-08), la durée médiane est de **4 min 24 s**, de 2 min 30 à 10 min 7. Spindle n'affiche que la durée totale : la part de l'étape QA n'est pas connue. `forge/stack.md` donne un repère : 50 s pour la QA seule sans contention, 3 min quand deux pipelines tournent en même temps. Le dépôt compte 66 pipelines depuis la mise en place de la CI, le 2026-11-24.

Le push lui-même est fragile : il se fait à la main vers deux remotes, `origin` (GitHub) et `tangled`, et seul `tangled` déclenche la CI et le déploiement. Le 2026-12-05, quatre commits poussés vers `origin` seul ne sont jamais partis en production.

**Pourquoi maintenant** : chaque commit attend la QA de la CI avant d'arriver en production, plusieurs fois par jour, et cette attente grandit dès que l'exécuteur partagé est chargé. Après un changement du flake, la compilation de PHP et de FrankenPHP (environ 9 min) s'ajoute à la QA et rapproche le pipeline de la limite de 15 min de Spindle.

## Approche retenue

`castor qa` (alias `castor ci`) pose une note git dans la ref `refs/notes/qa`, attachée à l'**arbre** du commit (`HEAD^{tree}`), quand la QA a tourné sur un checkout propre et a réussi. L'arbre est le hash du contenu : tout changement d'un fichier donne un autre arbre, donc pas de note, alors qu'un changement de message, de date ou un rebase sans changement de contenu garde le même arbre, donc la note. Une note posée sur le commit serait perdue à chaque réécriture, et git ne recopie pas une note lors d'un amend (`notes.rewriteRef` n'est pas réglé). `flake.lock` fait partie de l'arbre : la clé couvre aussi les versions des outils.

`castor qa` prend trois comportements selon l'état du checkout au lancement :

| État au lancement | Comportement |
|---|---|
| Propre (`git status --porcelain` vide, fichiers non suivis compris), sans note pour `HEAD^{tree}` | La QA tourne comme en CI : le format vérifie sans réécrire, `composer audit` tourne. Si tout passe, que le checkout est toujours propre et que `HEAD^{tree}` n'a pas changé, la note est posée. Sinon, pas de note, avec la raison affichée. |
| Propre, note présente | Rien ne tourne, sauf avec `--force`. `--coverage-since` désactive le saut, son rapport ayant besoin des suites. |
| Modifié | Comme aujourd'hui : le format corrige, la QA tourne, aucune note. |

La note n'est jamais posée quand `app/.env.test.local` existe : ce fichier ignoré par git change l'environnement des tests sans changer l'arbre. Son contenu est informatif (le commit testé, la date, la durée de la QA) : c'est l'objet auquel elle est attachée qui fait foi.

`castor push`, une nouvelle tâche, remplace les deux `git push` faits à la main :

1. Il récupère la branche sur tangled et refuse si l'historique a divergé, avant de lancer une QA qui finirait sur un push refusé.
2. Sans note pour `HEAD^{tree}`, il lance `castor qa`. Si la QA échoue, rien n'est poussé.
3. Il demande à Cachix si le shell de dev et les téléchargements de `infra/packages/app.nix` y sont (`nix path-info --store`, cache public). S'il en manque, il lance `castor nix:cache`. S'il en manque et que `CACHIX_AUTH_TOKEN` n'est pas réglé, il s'arrête avant de pousser : sinon l'étape Deploy compilerait PHP et FrankenPHP sans rien remplir.
4. Il pousse la note et la branche en un seul push vers tangled (`git push --atomic`, la note en force), puis la branche vers GitHub. Les remotes sont repérés par leur URL, pas par leur nom local.

Côté CI, l'étape QA d'un push sur `main` récupère `refs/notes/qa` depuis `TANGLED_REPO_URL`, comme elle récupère déjà la branche cible d'une PR. En CI, le clone est neuf : seule la note compte, l'état du checkout n'est pas vérifié. `castor qa` trouve la note, ne lance pas les suites, et lance seulement `composer audit --locked` : une faille publiée après le run local doit encore bloquer le déploiement. Une PR ou un lancement manuel ne récupère pas les notes et garde la QA complète.

**Impact sur les clients existants** :

- `castor qa` sur un checkout modifié ne change pas. Sur un checkout propre, il vérifie le format sans le corriger et lance `composer audit`, ce qui demande le réseau.
- Un `git push` à la main reste possible : sans note poussée, la CI fait toute la QA, comme aujourd'hui.
- L'étape Deploy ne change pas.

### Mécanismes mobilisés

- **Pattern** : attestation par adressage de contenu (la note est attachée au hash du contenu testé), cache de résultat consulté avant le travail, repli sur le comportement actuel à chaque échec.
- **Lib / composant** : l'existant seulement : `git notes`, castor, Cachix, Spindle. Aucune nouvelle dépendance.
- **Mécanisme d'extension** : une tâche castor (`#[AsTask]`), une option de `qa:all`, une ligne de récupération dans une étape du workflow Spindle.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Note posée sur le commit, avec ou sans hash de l'arbre dans son contenu | Perdue à chaque reformulation, changement de date ou rebase sans changement, alors que le contenu testé est le même ; le hash dans le contenu n'ajoute rien, git ne recopiant pas les notes lors d'un amend. |
| Dagger | Le saut de la QA n'existe qu'avec un cache partagé (Dagger Cloud ou un engine commun) ; l'engine demande un runtime de conteneurs avec privilèges, que les étapes de Spindle n'ont pas ; il doublerait l'environnement Nix, contre ADR-0001. |
| Une dérivation `checks.qa` du flake, dont le résultat est mis en cache dans Cachix | Isolation plus forte (le sandbox ne voit que les fichiers suivis), mais toute la QA à faire tourner dans le sandbox Nix, sans l'incrémental du Makefile, et `composer audit` dehors faute de réseau. |
| QA dans un worktree détaché du commit | Indépendant des sessions qui modifient le checkout partagé, mais un second checkout à installer et une QA de plus en local. À reprendre si le checkout est trop rarement propre (§Risques et mitigations). |
| Refspec de la note dans la config git du remote, posé par une cible Make | `git push tangled main`, avec un argument, ignore le refspec configuré : la note ne partirait pas sans changer l'habitude de push. |
| Signature de la note | La note ne donne pas plus de pouvoir qu'un accès en push à `main`, qui permet déjà de changer `ci.yml`. |

## Modèle de données

Aucun impact modèle. La seule donnée nouvelle est la ref git `refs/notes/qa` du dépôt.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `.castor/push.php` | La tâche `castor push` : vérification de l'historique, QA si l'arbre n'a pas de note, remplissage de Cachix si besoin, push de la note et de la branche vers tangled puis de la branche vers GitHub. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `.castor/qa.php` | `qa:all` : les trois comportements selon le checkout, la pose et la lecture de la note, `--force`, le refus avec `app/.env.test.local`, le saut en CI avec `composer audit --locked`. |
| `.castor/nix.php` | Une fonction qui dit si le shell de dev et les téléchargements sont dans Cachix, que `castor push` appelle avant `nix:cache`. |
| `.tangled/workflows/ci.yml` | La durée de chaque étape à la fin de son log (sans `exec`, qui remplacerait le shell avant l'affichage) ; la récupération de `refs/notes/qa` pour un push sur `main`. |
| `AGENTS.md` | `castor push`, la note de `castor qa` et son saut en CI dans §Commands, le kill switch. |

## Hors scope

- **Image de production pré-construite dans Cachix** : accélérerait l'étape Deploy ; à rouvrir une fois sa durée mesurée (étape 1).
- **QA dans un worktree quand le checkout est modifié** : alternative de repli, voir §Questions ouvertes.
- **Pull requests** : leur QA reste complète, avec le rapport de couverture des lignes changées.
- **Notes écrites depuis plusieurs machines** : la note est poussée en force ; une note écrasée coûte seulement une QA complète en CI.
- **Étape Deploy** : inchangée.

## Impacts transverses

- **Modules clients impactés** : l'étape QA du workflow, le remplissage de Cachix après un changement du flake (déplacé de la CI de `main` vers `castor push`).
- **Migration de données** : aucune.
- **Impacts prod / infra** : une nouvelle ref publique, `refs/notes/qa`, sur le dépôt de tangled. Le knot doit l'accepter, et son push ne doit pas lancer de pipeline (`when` filtre sur la branche `main`) : vérifié à la bascule. Rien côté Dokploy ni tailnet.
- **Droits d'accès** : inchangés. Seul un compte qui peut pousser sur tangled peut poser une note ; la CI ne lit les notes que pour un push sur `main`, jamais pour la PR d'un fork.
- **Sécurité** : pas de nouveau vecteur : un accès en push à `main` permet déjà de retirer la QA de `ci.yml`. La note est publique et ne contient que le commit, la date et la durée.

## Rollback et kill switch

- **Kill switch** : `git push tangled :refs/notes/qa` supprime les notes du dépôt, sans commit : les pipelines suivants font toute la QA, jusqu'au prochain `castor push`. Pour un seul commit : un `git push` à la main ne pousse pas de note, et un lancement manuel du pipeline ignore toujours les notes. Pour couper durablement : retirer la ligne qui récupère les notes dans `ci.yml`.
- **Comportement en panne de dépendance** : la récupération des notes échoue en CI → toute la QA, comme aujourd'hui. Cachix ne répond pas → `castor push` s'arrête avant de pousser, et un `git push` à la main reste possible. Tangled refuse la ref de notes → le push atomique échoue entièrement, et le message le dit.
- **Cohabitation ancienne/nouvelle version** : oui. Un push sans note suit le chemin actuel, sans condition.
- **Sessions / cookies** : sans objet.

## Métriques (baseline → cible)

| Métrique | Baseline | Cible | Méthode de mesure |
|---|---|---|---|
| Durée de l'étape QA d'un push de `main` avec note | à mesurer à l'étape 1 (repère `forge/stack.md` : 50 s sans contention, 3 min avec) | **< 20 s** | durée affichée à la fin du log de l'étape |
| Durée médiane d'un pipeline de `main` | 4 min 24 s (18 runs réussis, de `d0570964` à `48e4b327`) | **≤ 3 min** sur 10 pushes avec note | page des pipelines de tangled.org |
| Commits déployés sans QA passée | 0 | **0** | pour chaque déploiement `rssbase:<commit>` de Dokploy : une note sur son arbre, ou une étape QA verte dans son pipeline |

## Stratégie de test

Le dépôt n'a pas de tests automatisés pour les tâches castor, et le comportement à prouver est celui de git, de castor et de Spindle réunis : les vérifications passent par de vrais lancements.

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `.castor/qa.php` | E2E (lancement local) | Checkout propre : QA, puis note lisible par `git notes --ref=qa show HEAD^{tree}` ; second lancement : rien ne tourne ; `--force` : tout tourne ; fichier modifié pendant la QA : pas de note ; fichier non suivi : pas de note ; format à corriger sur un checkout propre : échec sans réécriture ; `app/.env.test.local` présent : pas de note ; reformulation du commit : note toujours trouvée ; amend qui change un fichier : plus de note. |
| `.castor/push.php` | E2E (lancement local) | Historique divergé : refus avant la QA ; QA en échec : rien n'est poussé ; arbre déjà noté : pas de QA ; shell présent dans Cachix : pas de `nix:cache` ; shell absent sans `CACHIX_AUTH_TOKEN` : arrêt avant le push. |

**Hors scope tests** :

- Le comportement de Spindle et du knot ne se vérifie que sur le vrai dépôt (§Ordre d'exécution, étape 5) : push de `main` avec note → QA sautée et `composer audit` lancé ; `git push` à la main → QA complète ; lancement manuel → QA complète ; push de la seule note → aucun pipeline ; notes supprimées → QA complète.

## Ordre d'exécution

1. [ ] **Mesurer la part de l'étape QA**
   - Objectif : chaque étape du workflow affiche sa durée à la fin de son log, pour séparer QA et Deploy dans la médiane de 4 min 24 s.
   - Fichiers : `.tangled/workflows/ci.yml`.
   - Vérification : durées de QA et de Deploy relevées sur 5 pipelines de `main`, reportées en baseline dans §Métriques.
   - Commitable seule : oui.

2. [ ] **`castor qa` pose et lit la note**
   - Objectif : les trois comportements selon le checkout, `--force`, le refus avec `app/.env.test.local`. La note reste locale.
   - Fichiers : `.castor/qa.php`.
   - Vérification : les cas de `.castor/qa.php` dans §Stratégie de test ; `castor qa` vert.
   - Commitable seule : oui.

3. [ ] **La CI saute la QA d'un arbre noté**
   - Objectif : récupération de `refs/notes/qa` pour un push sur `main`, saut en CI avec `composer audit --locked`. Sans note poussée, rien ne change.
   - Fichiers : `.tangled/workflows/ci.yml`, `.castor/qa.php`.
   - Vérification : un push de `main` sans note fait toute la QA, comme avant.
   - Commitable seule : oui.

4. [ ] **`castor push`**
   - Objectif : la tâche complète, avec la vérification de Cachix.
   - Fichiers : `.castor/push.php`, `.castor/nix.php`.
   - Vérification : les cas de `.castor/push.php` dans §Stratégie de test, sur un remote de test local pour les refus.
   - Commitable seule : oui.

5. [ ] **Bascule sur tangled**
   - Objectif : premier `castor push` réel ; pré-requis : le knot accepte `refs/notes/qa`.
   - Fichiers : aucun.
   - Vérification : le push de la note ne lance pas de pipeline ; le pipeline de `main` saute la QA, lance `composer audit` et déploie ; un `git push` à la main et un lancement manuel font toute la QA ; après `git push tangled :refs/notes/qa`, le pipeline suivant fait toute la QA.
   - Commitable seule : non, dépend de tangled.

6. [ ] **Mesure après**
   - Objectif : relever les métriques sur 10 pushes de `main` faits par `castor push`, et la part des pushes partis avec une note.
   - Fichiers : `forge/story/014-t-qa-locale-attestee/plan.md` (§Métriques).
   - Vérification : cibles de §Métriques atteintes, ou écart expliqué.
   - Commitable seule : oui.

7. [ ] **Documentation**
   - Objectif : `castor push`, la note et son saut, le kill switch dans `AGENTS.md` ; les commentaires de `ci.yml` à jour. `forge/stack.md` passe par `/forge:sync`.
   - Fichiers : `AGENTS.md`, `.tangled/workflows/ci.yml`.
   - Vérification : relecture.
   - Commitable seule : oui.

## Critères de sortie

- [ ] `castor qa` vert.
- [ ] Étape QA d'un push de `main` avec note sous 20 s.
- [ ] Durée médiane du pipeline de `main` à 3 min au plus sur 10 pushes avec note.
- [ ] Aucun commit déployé sans note sur son arbre ni QA verte en CI, sur les 10 pushes.
- [ ] Le push de la seule note ne lance aucun pipeline.
- [ ] Un `git push` à la main et un lancement manuel font toute la QA.
- [ ] Kill switch **testé** : après `git push tangled :refs/notes/qa`, le pipeline suivant fait toute la QA.
- [ ] Documentation projet alignée (`AGENTS.md`, commentaires de `ci.yml`).

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Un fichier ignoré par git change le résultat des tests en local | faible | Refus de la note avec `app/.env.test.local` ; les autres fichiers ignorés présents (`.env` de la racine, `compose.override.yaml`…) ne sont pas lus par les tests. |
| Une modification faite puis annulée pendant la QA échappe aux vérifications | très faible | Acceptée : seule une modification qui reste à la fin de la QA est visible. |
| Le checkout est rarement propre, à cause des sessions parallèles, et peu de pushes partent avec une note | moyenne | Part des pushes avec note relevée à l'étape 6 ; sous la moitié, rouvrir la QA dans un worktree. |
| Le push de la note lance un pipeline | faible | `when` filtre sur la branche `main` ; vérifié à l'étape 5. |
| Après un changement du flake, l'étape Deploy compile PHP et FrankenPHP faute de QA en CI, et dépasse 15 min | moyenne | `castor push` vérifie Cachix et le remplit avant de pousser. |
| Une faille est publiée entre le run local et le push | faible | `composer audit --locked` tourne en CI même quand la QA est sautée. |
| L'environnement local diffère de celui de la CI | faible | Même `flake.lock` ; les tests e2e ne sont pas relancés en local, donc plus stricts qu'en CI. |

## Questions ouvertes

- **Checkout modifié au moment de `castor push`**, souvent par le travail d'une autre session. Options : (a) pousser sans note, avec un avertissement, et la CI fait toute la QA ; (b) refuser, comme `prod:deploy` refuse des changements non commités ; (c) lancer la QA dans un worktree de `HEAD`. Recommandé : (a), une autre session ne bloque jamais un push, et ce n'est jamais pire qu'aujourd'hui.
