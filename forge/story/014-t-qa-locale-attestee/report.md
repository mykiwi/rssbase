# Report — Sauter la QA de la CI pour un arbre validé en local, et auditer les dépendances chaque jour

> **But** : garder la trace de ce qui a dérivé entre l'intention et le livré, et de ce qui reste à faire.
> **Registre** : factuel
> **Story** : `forge/story/014-t-qa-locale-attestee/`
> **Amont** : `plan.md` · `review.md`

## Synthèse

- **Métriques** : pipeline de `main` 3 min 36 s à 4 min 22 s avec QA complète (médiane historique 4 min 24 s) → médiane 1 min 58 s sur 6 pushes avec note (cible ≤ 3 min sur 10, en cours) ; commits déployés sans QA passée : 0 ; délai de détection d'une faille : non mesuré, l'audit planifié n'a pas encore tourné.
- **Écarts** : 10 volontaires, 2 ajouts, tous réalignés dans le plan au fil de l'implémentation et de cette passe.
- **Critères de sortie** : 11 / 11 cochés, le dernier le 2026-12-10 ; à la clôture du 2026-12-09, restaient la médiane sur 10 pushes, le lancement manuel de `ci.yml` et la première exécution planifiée de l'audit.
- **Dette** : 3 points, aucun critique.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| `composer audit` gardé dans la QA de la CI | Sorti de la CI, gardé en local en avertissement, et un workflow planifié qui corrige et pousse | Décision en cours d'implémentation : l'audit dépend de la date, pas du commit ; puis review [ROBUSTESSE] audit local qui bloquait `castor push` | `plan.md` §Approche retenue (révision du 2026-12-09) |
| Audit quotidien à 4 h | Toutes les deux heures | Demande en clôture : détection en 2 h au lieu de 24 | `plan.md` §Approche retenue, §Périmètre, §Métriques, §Ordre d'exécution |
| Cible « étape QA < 20 s » | Cible retirée, durée donnée à titre indicatif | Le shell de dev (21 à 76 s) compte dans l'étape et sert au déploiement | `plan.md` §Métriques |
| `castor push` pousse la branche | Pousse le commit vérifié, remotes reconnus au chemin du dépôt, caches vérifiés sur le flake du commit | Review [BUG] push du nom de branche, [ROBUSTESSE] remotes, [ROBUSTESSE] flake du checkout | `plan.md` §Approche retenue |
| Bases de test laissées à `app/Makefile` | Migrées de zéro pour une QA qui peut noter | Review [BUG] bases de test migrées en avant sous la note | `plan.md` §Approche retenue |
| Note refusée avec `app/.env.test.local` seul | Aussi avec `app/phpunit.xml` | Review [ROBUSTESSE] `app/phpunit.xml` | `plan.md` §Approche retenue, §Risques et mitigations |
| Clé SSH du secret telle quelle | Clé Ed25519 en base64, empreinte au log | La clé ML-DSA n'est pas connue de l'OpenSSH de Spindle ; la clé collée arrivait illisible | `plan.md` §Approche retenue, `AGENTS.md` |
| Étapes des workflows finies par `exit` | Aucune étape ne passe par `exit` | `/etc/bash_logout` de l'image échoue sous `set -u` : l'audit sans faille et le Deploy des PR finissaient en échec | `plan.md` §Stratégie de test (passages à sec) ; non tracé ailleurs que les commits |
| Bascule par un premier `castor push` de l'implémentation | Faite par le `castor push` d'une autre session | Révélé l'effet de bord de `prod:deploy` (`4ec7776`) | `plan.md` §Approche retenue, §Ordre d'exécution étape 5 |
| Test du push par un lancement manuel | Déclencheur push sur une branche jetable | Le lancement manuel passe par l'interface de tangled | `plan.md` §Ordre d'exécution étape 11 |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Médiane du pipeline sur 10 pushes avec note | 6 pushes mesurés à ce jour | Dette n°1 |
| Lancement manuel de `ci.yml` qui fait toute la QA | Demande l'interface de tangled | Dette n°2 |
| Première exécution planifiée de l'audit (preuve des secrets) | Prévue à 20 h le 2026-12-09, après cette passe | Dette n°3 |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| Message de commit explicite de `castor deps:fix`, avec le résumé des changelogs au format de pyrech/composer-changelogs | Demande en cours d'implémentation | `AGENTS.md` ; le plan décrit déjà le commit |
| `castor deps:fix` refuse un checkout modifié et échoue sur des fichiers laissés hors du commit | Review [ROBUSTESSE] `deps:fix` sur un checkout modifié | — (détail d'implémentation) |

## Dette technique identifiée

1. ~~Relever la médiane du pipeline sur 10 pushes de `main` avec note~~ : levée le 2026-12-10, médiane de 1 min 56 s sur les 10 derniers pushes réussis, et les 13 pointes poussées depuis la mise en service avaient toutes leur note.
2. ~~Lancer `ci.yml` à la main depuis l'interface de tangled~~ : levée le 2026-12-10, le lancement manuel sur `2e10a30` a fait toute la QA.
3. ~~Lire la ligne « Push key: » d'une exécution planifiée d'`audit.yml`~~ : levée le 2026-12-09, l'exécution planifiée de 22 h affiche l'empreinte de la clé reçue.

## Décisions architecturales

- ADR-0003 — La CI saute la QA d'un arbre noté par une QA locale (accepted) — `forge/adr/0003-qa-ci-sautee-arbre-note.md`
- ADR-0004 — Le compte de RssBase pousse les correctifs de sécurité de l'audit planifié (accepted) — `forge/adr/0004-correctifs-securite-pousses-compte-rssbase.md`

## Leçons apprises

- Une étape qui suit la QA en CI peut dépendre de ses effets de bord : sauter la QA demande de vérifier ce que les étapes suivantes lisent (`prod:deploy` lisait le serveur Playwright installé par le `make` de la QA).
- Une note locale ne vaut que pour l'état que l'arbre produit : tout état local que Make ne reconstruit qu'en avant (bases migrées) doit repartir de zéro avant de noter.
- Sur Spindle, le shell des étapes est un shell de connexion : `exit` lance `/etc/bash_logout`, qui échoue sous `set -u`.
- Le knot de tangled n'accepte qu'une clé SSH publiée sur le compte, et la VM de Spindle ne connaît pas les clés ML-DSA : une clé de CI doit être une Ed25519 sans passphrase.
