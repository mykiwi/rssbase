# ADR-0003 — La CI saute la QA d'un arbre noté par une QA locale

- **Statut** : accepted
- **Date** : 2026-12-10
- **Déciders** : auteur du projet
- **Story liée** : `forge/story/014-t-qa-locale-attestee/`

## Contexte

Chaque push sur `main` lançait dans Spindle `castor qa` en entier avant le déploiement, alors que la même QA, avec le même flake, venait de passer en local sur le même contenu. Le pipeline prenait 3 min 36 s à 4 min 22 s, dont plus de deux minutes de QA, sur un exécuteur partagé par jusqu'à 16 travaux, où les tests e2e sont relancés quand la machine est chargée. Chaque commit attendait ce double travail avant d'arriver en production, plusieurs fois par jour. Il fallait décider sur quelle preuve la CI peut renoncer à la QA, et sans jamais déployer un contenu qu'aucune QA n'a vu.

## Decision drivers

- **Jamais de déploiement sans QA passée** sur exactement le contenu déployé.
- **Délai entre le push et la production** : la QA déjà faite en local ne se refait pas.
- **Aucune nouvelle infrastructure** : rien d'autre que git, castor, Cachix et Spindle.
- **Rester dans le shell Nix natif** de l'ADR-0001, sans second environnement à tenir.

## Options considérées

### Option A — Note git attachée à l'arbre du commit

Une QA locale réussie sur un checkout propre pose une note dans `refs/notes/qa`, attachée à `HEAD^{tree}`, le hash du contenu. `castor push` pousse la note avec la branche ; la CI la lit avec git seul, avant tout shell, et ne lance rien pour un arbre noté.

- Aligne avec **jamais sans QA** : oui, tout changement d'un fichier donne un autre arbre, donc pas de note ; un message ou une date réécrits gardent la note.
- Aligne avec **délai** : oui, l'étape QA d'un arbre noté prend 0 s.
- Aligne avec **aucune infrastructure** et **Nix natif** : oui.
- Coût / trade-off : la note atteste un état local ; un fichier ignoré par git ou une base migrée en avant peuvent la fausser, d'où les garde-fous (checkout propre, `app/.env.test.local` et `app/phpunit.xml` refusés, bases de test migrées de zéro).

### Option B — Note git attachée au commit

La même note, posée sur le SHA du commit.

- Aligne avec **jamais sans QA** : oui.
- Aligne avec **délai** : partiel, la note se perd à chaque reformulation, changement de date ou rebase sans changement de contenu, que l'historique du projet pratique.
- Coût / trade-off : un hash de l'arbre dans son contenu n'ajouterait rien, git ne recopiant pas les notes lors d'un amend.

### Option C — Dagger avec un cache partagé

Les étapes de la QA en conteneurs, dont le cache par hash des entrées sauterait ce qui a déjà tourné.

- Aligne avec **délai** : seulement avec un cache commun à la machine locale et à la CI (Dagger Cloud ou un engine partagé).
- Aligne avec **aucune infrastructure** : non ; l'engine demande un runtime de conteneurs avec privilèges, que les étapes de Spindle n'ont pas.
- Aligne avec **Nix natif** : non, un second environnement à côté du shell Nix.

### Option D — Dérivation `checks.qa` du flake, en cache dans Cachix

La QA comme dérivation Nix ; la CI la retrouverait dans Cachix sans la relancer.

- Aligne avec **jamais sans QA** : oui, et plus strictement : le sandbox ne voit que les fichiers suivis.
- Aligne avec **délai** : non en local : sans l'incrémental du Makefile, chaque QA repart de zéro.
- Coût / trade-off : toute la QA (paratest, Chromium, Igor, symfony-lsp, bases SQLite) à faire tourner dans le sandbox, et `composer audit` dehors faute de réseau.

### Option E — Statu quo

La CI refait toute la QA.

- Aligne avec **jamais sans QA** : oui.
- Aligne avec **délai** : non, c'est le problème de départ.

## Décision

**Option retenue : A**

C'est la seule option qui supprime la QA refaite (driver « délai ») sans infrastructure nouvelle ni second environnement. Attachée à l'arbre plutôt qu'au commit, elle garde la garantie de contenu du driver « jamais sans QA » tout en survivant aux réécritures de l'historique. La confiance qu'elle demande n'excède pas celle d'un accès en push à `main`, qui permet déjà de retirer la QA de `ci.yml` : la note n'est pas signée.

## Conséquences

**Positives**

- Médiane de 1 min 56 s sur les 10 derniers pipelines de `main`, contre 3 min 36 s à 4 min 22 s avec la QA complète ; les 13 pointes poussées depuis la mise en service avaient leur note.
- Chaque échec retombe sur la QA complète : note absente, récupération des notes ratée, `git push` sans `castor push`, lancement manuel, pull request.
- Kill switch sans commit : `git push tangled :refs/notes/qa`.

**Négatives / coûts assumés**

- La note atteste l'état d'une machine : `app/.env.local`, lu par les contrôles en environnement dev, reste un risque accepté.
- Une étape après la QA ne peut plus compter sur ses effets de bord : `prod:deploy` lisait le serveur Playwright installé par la QA et a cassé au premier pipeline avec note.
- Après un changement du flake, la CI ne remplit plus Cachix en sautant la QA : `castor push` le vérifie et le remplit avant de pousser.

**Suites obligatoires**

- [x] `castor push` comme moyen de pousser, qui produit et transporte la note.
- [ ] Un lancement manuel de `ci.yml` qui fait toute la QA, dernier critère de sortie de la story 014.

## Links

- Artifact source : `forge/story/014-t-qa-locale-attestee/plan.md`
- ADR liés : ADR-0001 (shell Nix natif, motif de l'écart de Dagger), ADR-0004 (audit planifié, sorti de la QA de la CI par la même story)
- Références externes : `git notes` ; documentation des workflows de Spindle (`tangled.org/docs/spindles/workflows/`)
