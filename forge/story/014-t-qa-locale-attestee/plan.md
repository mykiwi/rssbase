# Plan technique — Sauter la QA de la CI pour un arbre validé en local, et auditer les dépendances chaque jour

> **But** : figer le comment d'une attestation locale de la QA, une note git posée sur l'arbre d'un commit, que la CI lit pour ne pas refaire la QA avant de déployer, de `castor push`, qui la produit et la pousse, et d'un audit quotidien des dépendances, sorti de la QA, qui pousse lui-même la mise à jour d'une dépendance vulnérable.
> **Registre** : technique
> **Story** : `forge/story/014-t-qa-locale-attestee/`
> **Amont** : aucun
> **ADR** : `forge/adr/0003-qa-ci-sautee-arbre-note.md`
> **ADR** : `forge/adr/0004-correctifs-securite-pousses-compte-rssbase.md`

## Motivation

Chaque push sur `main` lançait dans Spindle `castor qa` en entier, puis le déploiement (`.tangled/workflows/ci.yml`). La QA a pourtant déjà tourné en local, avec le même flake, sur le même contenu : la CI refaisait le même travail, sur un exécuteur partagé (2 vCPU, jusqu'à 16 travaux par hôte, `forge/stack.md`) où les tests e2e doivent être relancés quand la machine est chargée (`.castor/qa.php:335-346`).

Sur les 18 derniers pipelines réussis de `main` avant ce chantier (de `d0570964` à `48e4b327`, page des pipelines de tangled.org, 2026-12-08), la durée médiane était de **4 min 24 s**, de 2 min 30 à 10 min 7. Spindle n'affiche que la durée totale ; l'instrumentation de l'étape 1 a mesuré la part de la QA : 134 à 135 s sur 3 min 36 s à 3 min 49 s, dont 27 à 31 s pour obtenir le shell de dev. Le dépôt compte 66 pipelines depuis la mise en place de la CI, le 2026-11-24.

Le push lui-même est fragile : il se fait à la main vers deux remotes, `origin` (GitHub) et `tangled`, et seul `tangled` déclenche la CI et le déploiement. Le 2026-12-05, quatre commits poussés vers `origin` seul ne sont jamais partis en production.

`composer audit` tournait dans chaque QA de la CI. Son résultat dépend de la date, pas du commit : il bloquait un déploiement pour une faille sans rapport avec lui, alors que ce déploiement pouvait être le correctif, et ne voyait rien les jours sans push. Une fois la QA sautée pour un arbre noté, il restait la seule chose que l'étape QA lançait.

**Pourquoi maintenant** : chaque commit attendait la QA de la CI avant d'arriver en production, plusieurs fois par jour, et cette attente grandit dès que l'exécuteur partagé est chargé. Après un changement du flake, la compilation de PHP et de FrankenPHP (environ 9 min) s'ajoute à la QA et rapproche le pipeline de la limite de 15 min de Spindle.

## Approche retenue

`castor qa` (alias `castor ci`) pose une note git dans la ref `refs/notes/qa`, attachée à l'**arbre** du commit (`HEAD^{tree}`), quand la QA a tourné sur un checkout propre et a réussi. L'arbre est le hash du contenu : tout changement d'un fichier donne un autre arbre, donc pas de note, alors qu'un changement de message, de date ou un rebase sans changement de contenu garde le même arbre, donc la note. Une note posée sur le commit serait perdue à chaque réécriture, et git ne recopie pas une note lors d'un amend (`notes.rewriteRef` n'est pas réglé). `flake.lock` fait partie de l'arbre : la clé couvre aussi les versions des outils.

`castor qa` prend trois comportements selon l'état du checkout au lancement :

| État au lancement | Comportement |
|---|---|
| Propre (`git status --porcelain` vide, fichiers non suivis compris, ni `app/.env.test.local` ni `app/phpunit.xml`), sans note pour `HEAD^{tree}` | La QA tourne comme en CI : le format vérifie sans réécrire, et les bases de test sont migrées de zéro, `app/Makefile` ne les migrant qu'en avant ; `composer audit` tourne après les suites, en local seulement, et n'affiche qu'un avertissement. Si tout passe, que le checkout est toujours propre et que `HEAD^{tree}` n'a pas changé, la note est posée. Sinon, pas de note, avec la raison affichée. |
| Propre, note présente | Rien ne tourne, sauf avec `--force`. `--coverage-since` désactive le saut, son rapport ayant besoin des suites. |
| Modifié | Comme avant : le format corrige, la QA tourne, aucune note. |

En CI, le clone est neuf : seule la note compte. `app/.env.test.local` empêche la note, car ce fichier ignoré par git change l'environnement des tests sans changer l'arbre. Le contenu de la note (le commit testé, la durée de la QA) est informatif : c'est l'objet auquel elle est attachée qui fait foi.

`castor push`, une nouvelle tâche, remplace les deux `git push` faits à la main :

1. Il récupère la branche sur tangled et sur GitHub, et refuse si l'un d'eux a des commits que `HEAD` n'a pas, avant de lancer une QA qui finirait sur un push refusé.
2. Sans note pour `HEAD^{tree}`, il lance `castor qa` sur un checkout propre, et ne pousse rien si elle échoue. Sur un checkout modifié, il pousse sans QA, avec un avertissement : la CI la fait alors.
3. Quand l'arbre a sa note, il vérifie que Cachix ou cache.nixos.org ont les paquets du shell de dev et les téléchargements de `infra/packages/app.nix` (`nix path-info --store`). S'il en manque, il lance `castor nix:cache`, qui demande `CACHIX_AUTH_TOKEN`. L'environnement du shell lui-même n'est dans aucun cache, et la CI l'écrit en un instant.
4. Il pousse le commit vérifié (`<commit>:refs/heads/<branche>`) et `refs/notes/qa` vers tangled en un seul push (`git push --atomic`, la note en force), puis le même commit vers GitHub ; un commit fait entre-temps par une autre session reste en local. Les remotes sont repérés par le chemin du dépôt sur chaque hôte, pas par leur nom local. Les caches se vérifient sur le flake du commit (`git+file://…?rev=`).

Côté CI, l'étape QA d'un push sur `main` récupère `refs/notes/qa` depuis `origin`, le remote du clone de Spindle. `castor qa` trouve la note et ne lance rien. Une PR ou un lancement manuel ne récupère pas les notes et garde la QA complète, sans `composer audit`.

**Audit quotidien des dépendances.** Un second workflow, `.tangled/workflows/audit.yml`, tourne toutes les deux heures, heure de Paris (`event: schedule`, qui part de la révision de la branche par défaut), et à la demande. Il lance `castor deps:fix`, une tâche utilisable aussi en local :

1. `composer audit --locked` ; sans faille, la tâche s'arrête là ;
2. `composer update <paquets touchés> --with-dependencies --minimal-changes` ;
3. `castor prod:hashes`, sans `CI`, qui sinon vérifierait au lieu d'écrire, pour mettre à jour `vendorHash` (et la révision du navigateur si Playwright a bougé) ;
4. un nouvel audit : la tâche échoue s'il reste une faille, ou si `composer.lock` n'a pas bougé (aucune version corrigée dans les contraintes de `composer.json`, ou paquet abandonné, qui fait échouer l'audit comme avant) ;
5. un commit.

Le workflow pousse ensuite ce commit sur la branche où il a tourné, `main` pour une exécution planifiée, avec la clé SSH du compte AT Protocol de RssBase, collaborateur du dépôt, gardée en secret de Spindle. Tangled n'a ni clé de déploiement par dépôt ni jeton d'écriture pour un workflow : un push SSH passe par une clé publiée dans le PDS d'un compte propriétaire ou collaborateur (`tangled.org/docs/guides/access/`). Ce push lance `ci.yml` comme tout push sur `main` : le commit n'a pas de note, donc toute la QA tourne, puis le déploiement si elle passe. Un échec de l'audit, de la mise à jour ou du push se voit sur la page des pipelines de tangled.

**Impact sur les clients existants** :

- `castor qa` sur un checkout modifié ne change pas. Sur un checkout propre, il vérifie le format sans le corriger et lance `composer audit`, qui demande le réseau.
- La QA de la CI ne lance plus `composer audit`, ni quand elle est sautée, ni quand elle tourne en entier.
- Un `git push` à la main reste possible : sans note poussée, la CI fait toute la QA.
- L'étape Deploy dépendait d'un effet de bord de la QA : `prod:deploy` vérifiait tous les hashes de téléchargement, dont celui du navigateur des tests, qui lit le serveur Playwright que seul le `make` de la QA installait. Le premier pipeline avec note (`4b109f6`) a échoué là ; `4ec7776` limite la vérification de `prod:deploy` aux téléchargements de l'image, et `castor prod:hashes`, que la QA lance, garde la vérification complète.
- Le compte de RssBase peut pousser sur ce dépôt, donc déclencher un déploiement après une QA complète.

### Mécanismes mobilisés

- **Pattern** : attestation par adressage de contenu (la note est attachée au hash du contenu testé), cache de résultat consulté avant le travail, repli sur la QA complète à chaque échec ; tâche planifiée qui corrige et repasse par le chemin normal du déploiement.
- **Lib / composant** : l'existant seulement : `git notes`, castor, Cachix, Spindle (déclencheur `schedule`, secrets), Composer 2.11 (`--minimal-changes`). Aucune nouvelle dépendance.
- **Mécanisme d'extension** : des tâches castor (`#[AsTask]`), des options de `qa:all` et `qa:security-audit`, une étape du workflow Spindle, un second fichier de workflow.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Note posée sur le commit, avec ou sans hash de l'arbre dans son contenu | Perdue à chaque reformulation, changement de date ou rebase sans changement, alors que le contenu testé est le même ; le hash dans le contenu n'ajoute rien, git ne recopiant pas les notes lors d'un amend. |
| Dagger | Le saut de la QA n'existe qu'avec un cache partagé (Dagger Cloud ou un engine commun) ; l'engine demande un runtime de conteneurs avec privilèges, que les étapes de Spindle n'ont pas ; il doublerait l'environnement Nix, contre ADR-0001. |
| Une dérivation `checks.qa` du flake, dont le résultat est mis en cache dans Cachix | Isolation plus forte (le sandbox ne voit que les fichiers suivis), mais toute la QA à faire tourner dans le sandbox Nix, sans l'incrémental du Makefile, et `composer audit` dehors faute de réseau. |
| QA dans un worktree détaché du commit | Indépendant des sessions qui modifient le checkout partagé, mais un second checkout à installer et une QA de plus en local. À reprendre si le checkout est trop rarement propre (§Risques et mitigations). |
| Refspec de la note dans la config git du remote, posé par une cible Make | `git push tangled main`, avec un argument, ignore le refspec configuré : la note ne partirait pas sans changer l'habitude de push. |
| Signature de la note | La note ne donne pas plus de pouvoir qu'un accès en push à `main`, qui permet déjà de changer `ci.yml`. |
| `composer audit` dans chaque QA de la CI | Bloque un déploiement pour une faille sans rapport avec le commit, et ne voit rien les jours sans push. |
| Audit planifié qui échoue seulement, et `castor deps:fix` lancé en local | Aucune clé d'écriture en CI et une mise à jour relue, mais le correctif attend qu'un humain passe : la cible de détection dépendrait de lui. |
| Clé SSH du compte du mainteneur en secret | En cas de fuite, tous ses dépôts sur tangled seraient à portée de push, au lieu de ce seul dépôt. |
| Push HTTPS par un jeton de service obtenu avec un mot de passe d'application | Un mot de passe d'application écrit aussi dans le PDS du compte : plus large qu'une clé SSH qui ne sert qu'à git. |
| Dependabot sur le miroir GitHub | Ses PR arrivent sur GitHub, hors du chemin qui déploie, celui de tangled. |
| Moniteur cron de Sentry pour l'audit | Il alerterait aussi d'une exécution manquée, mais demande un secret et une configuration de plus : la page des pipelines suffit pour l'instant. |

## Modèle de données

Aucun impact modèle. Les seules données nouvelles sont la ref git `refs/notes/qa` du dépôt et les commits de mise à jour du compte de RssBase.

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `.castor/push.php` | La tâche `castor push` : vérification de l'historique, QA si l'arbre n'a pas de note, remplissage de Cachix si besoin, push de la note et de la branche vers tangled puis de la branche vers GitHub. |
| `.castor/deps.php` | La tâche `castor deps:fix` : audit, mise à jour minimale des paquets touchés, `vendorHash`, nouvel audit, commit. |
| `.tangled/workflows/audit.yml` | Le workflow planifié toutes les deux heures, heure de Paris, et à la demande : `castor deps:fix`, puis le push du commit sur sa branche avec la clé du compte de RssBase. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `.castor/qa.php` | `qa:all` : les trois comportements selon le checkout, la pose et la lecture de la note, `--force`, le refus avec `app/.env.test.local` ; `composer audit` en local seulement. `qa:security-audit` : `--locked`. |
| `.castor/nix.php` | Une fonction qui dit si les caches binaires ont les paquets du shell de dev et les téléchargements, que `castor push` appelle avant `nix:cache`. |
| `.castor/prod.php` | `prod:deploy` ne vérifie que les téléchargements de l'image (`4ec7776`). |
| `.tangled/workflows/ci.yml` | La durée de chaque étape à la fin de son log, et le temps d'obtenir le shell de dev ; la récupération de `refs/notes/qa` pour un push sur `main`. |
| `AGENTS.md` | `castor push`, la note de `castor qa` et son saut en CI, le kill switch ; l'audit quotidien, `castor deps:fix`, le compte qui pousse et son kill switch. |

## Hors scope

- **Image de production pré-construite dans Cachix** : accélérerait l'étape Deploy (57 à 83 s mesurés) ; à rouvrir si la cible du pipeline n'est pas tenue.
- **QA dans un worktree quand le checkout est modifié** : alternative de repli, voir §Alternatives écartées.
- **Pull requests** : leur QA reste complète, avec le rapport de couverture des lignes changées.
- **Notes écrites depuis plusieurs machines** : la note est poussée en force ; une note écrasée coûte seulement une QA complète en CI.
- **PR de mise à jour au lieu d'un push direct** : le commit de l'audit part sur `main`, avec la QA complète pour garde-fou.
- **Miroir GitHub** : le compte de RssBase ne pousse que sur tangled ; GitHub reçoit le commit au `castor push` suivant, après que le mainteneur l'a récupéré.
- **Alerte hors de la page des pipelines** (moniteur cron, courriel) : voir §Alternatives écartées.

## Impacts transverses

- **Modules clients impactés** : l'étape QA du workflow, l'étape Deploy (`prod:deploy`, corrigé par `4ec7776`), le remplissage de Cachix après un changement du flake (déplacé de la CI de `main` vers `castor push`).
- **Migration de données** : aucune.
- **Impacts prod / infra** : une ref publique, `refs/notes/qa`, sur le dépôt de tangled. Le compte de RssBase devient collaborateur du dépôt et publie une clé SSH dans son PDS ; sa clé privée devient un secret du dépôt dans Spindle, et l'empreinte de la clé d'hôte de tangled s'écrit dans `audit.yml`. Rien côté Dokploy ni tailnet.
- **Droits d'accès** : le compte de RssBase peut pousser sur ce dépôt, donc déployer après une QA complète. La CI ne lit les notes que pour un push sur `main`, jamais pour la PR d'un fork, et les secrets ne vont pas aux PR des forks.
- **Sécurité** : nouveau vecteur, un secret qui donne le droit de pousser sur ce dépôt ; limité à ce dépôt par le compte collaborateur, révoqué en retirant le collaborateur ou sa clé. Une mise à jour automatique tire une version publiée que personne n'a relue : limitée aux paquets touchés par une faille et au minimum de changements, et gardée par toute la QA. La note ne donne pas plus de pouvoir qu'un push sur `main` ; elle est publique et ne contient que le commit et la durée.

## Rollback et kill switch

- **Kill switch du saut de la QA** : `git push tangled :refs/notes/qa` supprime les notes du dépôt, sans commit : les pipelines suivants font toute la QA, jusqu'au prochain `castor push`. Pour un seul commit : un `git push` à la main ne pousse pas de note, et un lancement manuel du pipeline ignore toujours les notes. Pour couper durablement : retirer la ligne qui récupère les notes dans `ci.yml`.
- **Kill switch du push automatique** : supprimer le secret de la clé dans Spindle, sans commit. L'audit tourne toujours, la mise à jour se fait, mais le push échoue et se voit sur la page des pipelines. Pour couper l'audit : retirer `audit.yml`.
- **Comportement en panne de dépendance** : la récupération des notes échoue en CI → toute la QA, comme avant. Cachix ne répond pas → `castor push` s'arrête avant de pousser, et un `git push` à la main reste possible. Tangled refuse la ref de notes → le push atomique échoue entièrement, et le message le dit. Packagist ne répond pas → l'audit planifié échoue, et le lendemain le relance.
- **Cohabitation ancienne/nouvelle version** : oui. Un push sans note suit le chemin de la QA complète, sans condition.
- **Sessions / cookies** : sans objet.

## Métriques (baseline → cible)

| Métrique | Baseline | Cible | Méthode de mesure |
|---|---|---|---|
| Durée médiane d'un pipeline de `main` | 4 min 24 s (18 runs, de `d0570964` à `48e4b327`) ; instrumentés avec QA complète : 3 min 49 s (`796a458`), 3 min 36 s (`87470e1`), 2 min 38 s (`8338cef`) | **≤ 3 min** sur 10 pushes avec note ; premier mesuré : 1 min 51 s (`4ec7776`) | page des pipelines de tangled.org, ou `ssh -t -p 3333 tangled.org <DID> <commit>` |
| Commits déployés sans QA passée | 0 | **0** | pour chaque déploiement `rssbase:<commit>` de Dokploy : une note sur son arbre, ou une étape QA complète et verte dans son pipeline |
| Délai entre la publication d'une faille et sa détection | jusqu'au push suivant, sans borne | **≤ 2 h** | une exécution planifiée toutes les deux heures, visible sur la page des pipelines |
| Délai jusqu'au correctif déployé, quand une version corrigée existe dans les contraintes | une intervention humaine | **≤ 2 h plus un pipeline**, sans intervention | heure du commit du compte de RssBase et de son déploiement |

À titre indicatif, sans cible : l'étape QA d'un push avec note a pris 33 s sur `4ec7776`, dont 25 s pour obtenir le shell de dev, dont l'étape Deploy a besoin de toute façon.

Mesures après, pushes de `main` avec note : 1 min 51 s (`4ec7776`), 3 min 39 s (`2bd1440`, shell de dev en 76 s et Deploy en 93 s sur un exécuteur chargé), 2 min 47 s (`71ba167`), 1 min 49 s (`4b7df37`), 2 min 2 s (`5af3985`), 1 min 54 s (`93187d2`), puis, page des pipelines du 2026-12-10, les 10 derniers pushes réussis de `93187d2` à `703440a`, tous notés : de 1 min 28 s à 3 min 18 s, médiane de 1 min 56 s ; un pipeline (`04b1b4c`) a échoué au clonage, une coupure du knot de tangled (`RPC failed; curl 92`), sans lien avec le saut ; la cible se lit sur 10 pushes (étape 6). Sans note, la QA complète sans audit : 4 min 22 s (`1512c38`, test du kill switch).

## Stratégie de test

Le dépôt n'a pas de tests automatisés pour les tâches castor, et le comportement à prouver est celui de git, de castor, de Composer et de Spindle réunis : les vérifications passent par de vrais lancements.

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `.castor/qa.php` | E2E (lancement local) | Checkout propre : QA, puis note lisible par `git notes --ref=qa show HEAD^{tree}` ; second lancement : rien ne tourne ; `--force` : tout tourne ; fichier ajouté pendant la QA : pas de note ; fichier non suivi : pas de note ; `app/.env.test.local` présent : pas de note ; `CI=1` sans note : toute la QA, sans audit, sans note écrite ; `CI=1` avec note : rien ne tourne. |
| `.castor/push.php` | E2E (lancement local, remotes nus) | Historique divergé : refus avant la QA ; QA en échec : rien n'est poussé ; arbre déjà noté : pas de QA ; caches complets : pas de `nix:cache` ; caches incomplets sans `CACHIX_AUTH_TOKEN` : arrêt avant le push ; checkout modifié : avertissement et push sans QA ; second lancement : rien à pousser. |
| `.castor/deps.php` | E2E (lancement local, clone jetable) | `composer.lock` sans faille : rien ne change ; un paquet ramené à une version qui a une faille connue : mise à jour minimale, `vendorHash` réécrit, audit vert, un commit ; faille sans version corrigée dans les contraintes : échec sans commit. |

**Hors scope tests** :

- Le comportement de Spindle et du knot ne se vérifie que sur le vrai dépôt (§Ordre d'exécution, étapes 5 et 11) : push de `main` avec note → QA sautée et déploiement ; `git push` à la main → QA complète ; lancement manuel → QA complète ; push de la seule note → aucun pipeline ; notes supprimées → QA complète ; secrets reçus par une exécution planifiée ; push du compte de RssBase, sur une branche jetable puis sur `main`.

## Ordre d'exécution

1. [x] **Mesurer la part de l'étape QA**
   - Objectif : chaque étape du workflow affiche sa durée à la fin de son log, et l'étape QA le temps d'obtenir le shell de dev.
   - Fichiers : `.tangled/workflows/ci.yml`.
   - Vérification : durées relevées sur les pipelines de `796a458`, `87470e1` et `8338cef`, reportées en baseline dans §Métriques.
   - Commitable seule : oui.

2. [x] **`castor qa` pose et lit la note**
   - Objectif : les trois comportements selon le checkout, `--force`, le refus avec `app/.env.test.local`. La note reste locale.
   - Fichiers : `.castor/qa.php`.
   - Vérification : les cas locaux de `.castor/qa.php` dans §Stratégie de test.
   - Commitable seule : oui.

3. [x] **La CI saute la QA d'un arbre noté**
   - Objectif : récupération de `refs/notes/qa` pour un push sur `main`, saut en CI. Sans note poussée, rien ne change.
   - Fichiers : `.tangled/workflows/ci.yml`, `.castor/qa.php`.
   - Vérification : les cas `CI=1` de `.castor/qa.php` ; passage à sec de l'étape avec de faux `nix` et `cachix`.
   - Commitable seule : oui.

4. [x] **`castor push`**
   - Objectif : la tâche complète, avec la vérification des caches.
   - Fichiers : `.castor/push.php`, `.castor/nix.php`.
   - Vérification : les cas de `.castor/push.php` dans §Stratégie de test.
   - Commitable seule : oui.

5. [x] **Bascule sur tangled**
   - Objectif : premier `castor push` réel ; pré-requis : le knot accepte `refs/notes/qa` (vérifié par `4b109f6`) et `prod:deploy` ne dépend plus de la QA (`4ec7776`).
   - Fichiers : aucun.
   - Vérification : le pipeline de `main` saute la QA et déploie (`4ec7776`, `2bd1440`) ; le push de la seule note ne lance pas de pipeline (« pipeline not found » pour `dc7041e`) ; après `git push tangled :refs/notes/qa`, le pipeline suivant fait toute la QA (`1512c38`). Un lancement manuel de `ci.yml` sur `2e10a30` a fait toute la QA (1 min 29 s, après 16 s de shell de dev), relevé par `castor ci:timings`.
   - Commitable seule : non, dépend de tangled.

6. [x] **Mesure après**
   - Objectif : relever les métriques sur 10 pushes de `main` faits par `castor push`, et la part des pushes partis avec une note.
   - Fichiers : `forge/story/014-t-qa-locale-attestee/plan.md` (§Métriques).
   - Vérification : cibles de §Métriques atteintes, ou écart expliqué.
   - Commitable seule : oui.

7. [x] **Documentation du saut de la QA**
   - Objectif : `castor push`, la note et son saut, le kill switch dans `AGENTS.md` ; les commentaires de `ci.yml`.
   - Fichiers : `AGENTS.md`, `.tangled/workflows/ci.yml`.
   - Vérification : relecture.
   - Commitable seule : oui.

8. [x] **Sortir `composer audit` de la QA de la CI**
   - Objectif : en CI, une QA sautée ne lance plus rien et une QA complète n'audite plus ; en local, un checkout propre audite toujours.
   - Fichiers : `.castor/qa.php`.
   - Vérification : `CI=1 castor qa` avec et sans note, sans audit ; `castor qa` sur un checkout propre, avec audit.
   - Commitable seule : oui. Les failles ne sont plus vues en CI jusqu'à l'étape 11 : à pousser avec les étapes 9 à 11, ou juste avant.

9. [x] **`castor deps:fix`**
   - Objectif : la tâche, utilisable en local et en CI.
   - Fichiers : `.castor/deps.php`.
   - Vérification : les cas de `.castor/deps.php` dans §Stratégie de test.
   - Commitable seule : oui.

10. [x] **Workflow `audit.yml`**
    - Objectif : toutes les deux heures, heure de Paris, et à la demande : `castor deps:fix`, puis le push du commit sur sa branche avec la clé du compte de RssBase, contre l'empreinte écrite de la clé d'hôte de tangled ; aucun push quand il n'y a rien à corriger.
    - Fichiers : `.tangled/workflows/audit.yml`.
    - Vérification : passage à sec des commandes avec de faux outils.
    - Commitable seule : oui ; sans le secret, une exécution qui a un commit à pousser échoue de façon visible.

11. [x] **Compte de RssBase et bascule de l'audit**
    - Objectif : le compte de RssBase devient collaborateur du dépôt et publie une clé SSH ; sa clé privée devient un secret de Spindle.
    - Fichiers : aucun.
    - Vérification : sur une branche jetable dont `composer.lock` avait `easycorp/easyadmin-bundle` v5.10.3 et un `audit.yml` déclenché par ses pushes, le compte de RssBase a poussé la mise à jour en v5.10.4, avec `vendorHash` ; le run suivant a fini vert sur « Nothing to push » ; une clé illisible ou non publiée fait échouer le push de façon visible. Les exécutions planifiées de 20 h et 22 h le 2026-12-09 ont fini vertes, et celle de 22 h affiche « Push key: … SHA256:uoBRInME… (ED25519) » : le secret leur parvient.
    - Commitable seule : non, dépend de tangled.

12. [x] **Documentation de l'audit**
    - Objectif : l'audit quotidien, `castor deps:fix`, le compte qui pousse, son secret et son kill switch dans `AGENTS.md`.
    - Fichiers : `AGENTS.md`.
    - Vérification : relecture.
    - Commitable seule : oui.

## Critères de sortie

- [x] `castor qa` vert.
- [x] Durée médiane du pipeline de `main` à 3 min au plus sur 10 pushes avec note.
- [x] Aucun commit déployé sans note sur son arbre ni QA complète et verte en CI, sur les 10 pushes.
- [x] Le push de la seule note ne lance aucun pipeline.
- [x] Un `git push` à la main et un lancement manuel font toute la QA.
- [x] Kill switch du saut **testé** : après `git push tangled :refs/notes/qa`, le pipeline suivant fait toute la QA.
- [x] La QA de la CI ne lance plus `composer audit`.
- [x] L'audit planifié tourne toutes les deux heures et finit vert quand `composer.lock` n'a pas de faille.
- [x] Une faille connue sur une branche jetable donne un commit de mise à jour poussé par le compte de RssBase, `vendorHash` compris.
- [x] Kill switch du push automatique **testé** : sans le secret, le push échoue de façon visible.
- [x] Documentation projet alignée (`AGENTS.md`, commentaires des workflows).

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Un fichier ignoré par git change le résultat des tests en local | faible | Refus de la note avec `app/.env.test.local` ou `app/phpunit.xml`, que PHPUnit lit à la place de `phpunit.dist.xml` ; `app/.env.local`, lu par les contrôles en environnement dev (lint:container, Igor, symfony-lsp), reste un risque accepté ; les bases de test sont migrées de zéro. |
| Une modification faite puis annulée pendant la QA échappe aux vérifications | très faible | Acceptée : seule une modification qui reste à la fin de la QA est visible. |
| Le checkout est rarement propre, à cause des sessions parallèles, et peu de pushes partent avec une note | moyenne | Part des pushes avec note relevée à l'étape 6 ; sous la moitié, rouvrir la QA dans un worktree. |
| Une étape après la QA dépend encore d'un effet de bord de la QA | faible depuis `4ec7776` | Le premier pipeline avec note a révélé celui de `prod:deploy` ; un pipeline avec note qui échoue après la QA se corrige comme lui, et le kill switch du saut couvre l'attente. |
| Après un changement du flake, l'étape Deploy compile PHP et FrankenPHP faute de QA en CI, et dépasse 15 min | moyenne | `castor push` vérifie les caches et remplit Cachix avant de pousser. |
| Le push du compte de RssBase et un `castor push` se croisent | faible | `castor push` refuse une branche que tangled a avancée ; l'audit qui trouve `main` avancé échoue et repasse deux heures plus tard. |
| Une mise à jour automatique casse l'application | faible | Toute la QA tourne avant le déploiement ; un échec laisse la production sur la version d'avant et `main` en rouge. |
| Une version compromise arrive par la mise à jour automatique | faible | Seulement les paquets touchés par une faille, avec le minimum de changements ; le kill switch coupe le push. |
| Le secret de la clé fuit | faible | Il ne permet de pousser que sur ce dépôt ; retirer le collaborateur ou sa clé le révoque. |
| Une exécution planifiée ne reçoit pas les secrets | moyenne | La documentation ne le dit pas ; vérifié à l'étape 11, et un push sans secret échoue de façon visible. |
| Une faille sans version corrigée, ou un paquet abandonné, fait échouer l'audit chaque jour | moyenne | Visible sur la page des pipelines ; la correction se fait à la main, comme avant. |

## Questions ouvertes

- **Checkout modifié au moment de `castor push`** : options (a) pousser sans note, avec un avertissement ; (b) refuser ; (c) QA dans un worktree de `HEAD`. Recommandé : (a). → tranché : (a), dans `.castor/push.php`.
- **Secrets d'une exécution planifiée** : la documentation de Spindle donne les secrets à tout workflow du dépôt sauf aux forks et aux PR approuvées, sans citer les exécutions planifiées. → tranché : l'exécution planifiée de 22 h le 2026-12-09 affiche l'empreinte de la clé reçue. Recommandé : si elles ne les reçoivent pas, garder l'audit planifié et pousser la mise à jour par un lancement manuel, qui les reçoit.
