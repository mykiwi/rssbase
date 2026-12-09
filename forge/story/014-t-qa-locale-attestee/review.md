# Review — Sauter la QA de la CI pour un arbre validé en local, et auditer les dépendances chaque jour

> **But** : juger le diff au regard de l'intention — dire si on commite, et ce qui bloque.
> **Registre** : technique
> **Story** : `forge/story/014-t-qa-locale-attestee/`
> **Amont** : `plan.md`
> **Diff examiné** : les 12 commits de la story sur `main` depuis `b5d9620`, limités à `.castor/`, `.tangled/workflows/` et `AGENTS.md` : 8 fichiers, +599 −52 ; avec une relecture indépendante.

## Synthèse

- **Bloquants restants** : 0 / 0
- **Importants restants** : 0 / 3
- **Mineurs restants** : 0 / 8
- **Statut** : **PRÊT À COMMITER**

Les 11 findings sont corrigés et vérifiés par de vrais lancements ; les deux points de « Hors review » attendent la production. `/forge:sync`.

## Bloquants

_(aucun)_

## Importants

- [x] **[BUG] La QA qui pose la note réutilise les bases de test migrées en local** — `.castor/qa.php:57`, `app/Makefile:66-80` — les bases de test ne font que migrer en avant, et ne se refont que si un fichier de migration est plus récent : une migration modifiée après avoir tourné, ou supprimée, laisse une base que l'arbre ne produit plus. Les tests passent, la note est posée, la CI saute la QA, et la production migre un autre schéma. Supprimer `var/data_test.db`, `var/data_workers_test.db` et `var/data_e2e.db` avant le `make` d'une QA qui peut noter (quelques secondes avec SQLite). Corrigé : les trois bases sont supprimées avant le `make` ; une table témoin ajoutée à `data_test.db` disparaît.
- [x] **[ROBUSTESSE] Un `composer audit` en échec bloque tout `castor push` depuis un checkout propre** — `.castor/qa.php:73-75`, `.castor/push.php:42` — une faille sans version corrigée, ou un paquet abandonné, fait échouer la QA locale, donc aucun push ne part ; un checkout modifié, lui, pousse sans QA. C'est le défaut que le plan reprochait à l'audit dans la QA de la CI. Garder l'audit en local, mais en avertissement : son échec ne décide ni de la note ni du push. Corrigé : l'audit tourne après les suites et n'affiche qu'un avertissement ; sur un lock avec les 8 failles d'EasyAdmin, la QA passe et note l'arbre.
- [x] **[BUG] `castor push` pousse le nom de la branche, pas le commit vérifié** — `.castor/push.php:60-64` — le checkout est partagé : si une autre session commite pendant la QA, `note_passed` refuse bien la note, mais `git push tangled main` envoie la nouvelle pointe, un commit que la personne qui pousse n'a pas vu. Pousser `<commit vérifié>:refs/heads/<branche>` vers les deux remotes, et s'arrêter si `HEAD` a bougé depuis le début. Corrigé : `<commit>:refs/heads/<branche>` vers les deux remotes, et un avertissement quand la branche a bougé ; un commit fait pendant la QA reste en local.

## Mineurs

- [x] **[ROBUSTESSE] L'audit quotidien compare `HEAD` à `TANGLED_SHA`** — `.tangled/workflows/audit.yml:65` — la documentation de Spindle donne `TANGLED_SHA` pour tous les déclencheurs, mais aucune exécution planifiée ne l'a encore prouvé ; sous `set -u`, son absence ferait échouer l'audit chaque jour. Retenir `HEAD` avant `castor deps:fix` et comparer à cette valeur. Corrigé : `HEAD` retenu avant `castor deps:fix`.
- [x] **[ROBUSTESSE] `app/phpunit.xml`, ignoré par git, peut changer les tests sans empêcher la note** — `.castor/qa.php:93` — PHPUnit et paratest le préfèrent à `phpunit.dist.xml` ; un fichier local qui retire une suite donne une QA verte et une note. Le refuser comme `app/.env.test.local`. `app/.env.local`, lu par les contrôles en environnement dev (lint:container, Igor, symfony-lsp), reste un risque accepté : corriger la ligne du tableau des risques du plan qui dit les fichiers ignorés hors des tests. Corrigé dans le code et `AGENTS.md` ; la ligne du tableau des risques du plan reste pour `/forge:sync`.
- [x] **[ROBUSTESSE] `castor deps:fix` commite des modifications sans rapport et peut oublier les fichiers d'une recette Flex** — `.castor/deps.php:41-45` — lancé en local sur un checkout modifié, son commit emporte toute modification de `composer.json` ; une nouvelle dépendance avec recette laisse ses fichiers hors du commit. Refuser un checkout modifié au départ, et échouer si le checkout n'est pas propre après le commit. Corrigé : refus d'un checkout modifié, échec quand le commit laisse des fichiers.
- [x] **[SECU] La clé de push est dans l'environnement pendant que le code mis à jour s'exécute** — `.tangled/workflows/audit.yml:41` — `composer update` (plugins) et l'installation du serveur Playwright font tourner les nouvelles versions avec `RSSBASE_PUSH_SSH_KEY` exporté. Lire la clé dans une variable non exportée et la retirer de l'environnement avant `castor deps:fix`. Corrigé : la clé passe dans une variable non exportée, retirée de l'environnement avant `castor deps:fix` ; vérifié à sec.
- [x] **[DOC] Deux commentaires de `ci.yml` sont devenus faux** — `.tangled/workflows/ci.yml:65`, `.tangled/workflows/ci.yml:88-89` — ils disent que la QA de la CI audite les dépendances, et qu'un arbre noté « only audits the dependencies » : depuis `0ccf10f`, la CI n'audite plus et un arbre noté ne lance rien. Corrigé.
- [x] **[STYLE] L'option `--locked` de `qa:security-audit` n'a plus d'appelant** — `.castor/qa.php:566-572` — ajoutée pour l'audit de la CI, retiré depuis ; `castor deps:fix` lance son propre audit. La retirer. Corrigé : option retirée.
- [x] **[ROBUSTESSE] Les remotes sont reconnus à un mot de leur adresse** — `.castor/push.php:76` — un second remote GitHub (un fork) dont le nom précède `origin` recevrait le push. Reconnaître le dépôt lui-même (`mykiwi/rssbase` sur GitHub, `mykiwi.dev/rssbase.io` sur tangled). Corrigé : chemin exact du dépôt sur chaque hôte ; un fork rangé avant `origin` n'est plus touché.
- [x] **[ROBUSTESSE] La vérification des caches évalue le flake du checkout, pas celui du commit poussé** — `.castor/push.php:52`, `.castor/nix.php` — avec un `flake.nix` modifié et non commité, elle vérifie un autre shell que celui de la CI. Vérifier sur le commit (`git+file:…?rev=`) ou ne pas vérifier quand ces fichiers ont des modifications. Corrigé : `git+file://…?rev=<commit>`, qui donne le même shell que le checkout propre.

## Points positifs

- **La clé de la note** : l'arbre plutôt que le commit, avec la double vérification de `note_passed` (checkout propre et même arbre à la fin) ; la réécriture des dates du jour l'a prouvé, toutes les notes sont restées valables.
- **Chaque échec retombe sur le chemin d'avant** : récupération des notes ratée, note absente, checkout modifié, push manuel : la CI refait toute la QA, jamais moins.
- **La manipulation de la clé** : clé d'hôte de tangled épinglée (empreinte vérifiée par `ssh-keyscan`), `IdentitiesOnly`, fichier dans un dossier temporaire supprimé par le trap, seule l'empreinte au log, push jamais forcé.
- **Des tests réels plutôt que des imitations** : remotes nus, clones jetables, une vraie faille d'EasyAdmin, des passages à sec qui ont reproduit la panne de `/etc/bash_logout` avant de la corriger.
- **Le shell des workflows** : `$watch` vide ne produit aucun mot, `set -e` traverse les fonctions appelées depuis `case` et `else`, les traps EXIT gardent le code de sortie.

## Hors review (à vérifier en environnement réel)

- Les exécutions planifiées d'`audit.yml` : la première, le 2026-12-09 à 20 h, a fini verte ; une exécution sans rien à pousser ne lit pas la clé, c'est la ligne « Push key: » de son log qui dit si le secret lui parvient.
- Un lancement manuel de `ci.yml` depuis l'interface de tangled : il doit faire toute la QA.
