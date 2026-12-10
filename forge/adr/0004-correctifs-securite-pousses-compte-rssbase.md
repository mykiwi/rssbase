# ADR-0004 — Le compte de RssBase pousse les correctifs de sécurité de l'audit planifié

- **Statut** : accepted
- **Date** : 2026-12-10
- **Déciders** : auteur du projet
- **Story liée** : `forge/story/014-t-qa-locale-attestee/`

## Contexte

`composer audit` tournait dans chaque QA de la CI. Son résultat dépend de la date, pas du commit : il bloquait un déploiement pour une faille sans rapport, alors que ce déploiement pouvait être le correctif, et ne voyait rien les jours sans push. Une fois la QA sautée pour un arbre noté (ADR-0003), il fallait un autre endroit pour l'audit, et décider qui corrige. Tangled n'offre ni clé de déploiement par dépôt ni jeton d'écriture pour un workflow : un push SSH passe par une clé publiée dans le PDS d'un compte propriétaire ou collaborateur.

## Decision drivers

- **Détecter une faille en 2 h au plus**, push ou pas.
- **Corriger sans intervention** quand une version corrigée existe dans les contraintes de `composer.json`.
- **Limiter ce qu'une fuite du secret permettrait.**
- **Rester sur tangled**, le chemin qui déploie.

## Options considérées

### Option A — Compte collaborateur `@rssbase.io` avec une clé Ed25519

`audit.yml` tourne toutes les deux heures, lance `castor deps:fix` (mise à jour minimale, hashes Nix, commit) et pousse sur `main` avec la clé du compte de RssBase, collaborateur du dépôt, gardée en base64 dans le secret `RSSBASE_PUSH_SSH_KEY`. Le push lance la QA complète de `ci.yml`, le commit n'ayant pas de note, puis le déploiement.

- Aligne avec **détection** et **correction** : oui.
- Aligne avec **fuite** : oui, la clé ne pousse que sur les dépôts dont le compte est collaborateur ; on la révoque en retirant le collaborateur ou sa clé.
- Aligne avec **tangled** : oui.
- Coût / trade-off : une mise à jour que personne n'a relue part en production, gardée par toute la QA ; une version compromise pourrait lire la clé pendant `deps:fix`, d'où la clé retirée de l'environnement avant.

### Option B — Clé SSH du mainteneur en secret

La même chose avec la clé personnelle.

- Aligne avec **fuite** : non, tous les dépôts du mainteneur sur tangled seraient à portée de push.

### Option C — Mot de passe d'application et jeton de service en HTTPS

Un jeton `org.tangled.git.receivePack` obtenu avec un mot de passe d'application.

- Aligne avec **fuite** : non, un mot de passe d'application écrit aussi dans le PDS du compte.

### Option D — Audit planifié qui échoue seulement, correctif local

Le workflow échoue sur une faille, et `castor deps:fix` se lance à la main avant un `castor push`.

- Aligne avec **fuite** : oui, aucune clé d'écriture en CI ; et la mise à jour est relue.
- Aligne avec **correction sans intervention** : non, le correctif attend qu'un humain passe.

### Option E — Dependabot sur le miroir GitHub

- Aligne avec **tangled** : non, ses PR arrivent sur GitHub, hors du chemin qui déploie.

## Décision

**Option retenue : A**

C'est la seule option qui détecte et corrige sans intervention (deux premiers drivers) en restant sur tangled, avec une exposition limitée à ce dépôt en cas de fuite. L'absence de relecture est compensée par la mise à jour minimale (`--minimal-changes`, paquets touchés par une faille seulement, versions vulnérables écartées par Composer) et par la QA complète qui précède le déploiement.

## Conséquences

**Positives**

- Une faille corrigeable part en production en 2 h plus un pipeline, sans personne ; une faille sans version corrigée fait échouer l'audit, visible sur la page des pipelines.
- La QA de la CI n'audite plus : un déploiement n'est plus bloqué par une faille sans rapport.
- Kill switch sans commit : supprimer le secret dans Spindle ; le push échoue alors de façon visible.

**Négatives / coûts assumés**

- Le compte de RssBase, qui publie aussi le lexique, a le droit de pousser sur le dépôt.
- Une alerte n'existe que sur la page des pipelines : pas de moniteur cron.
- Une exécution toutes les deux heures occupe environ une minute de l'exécuteur partagé.
- La clé doit être une Ed25519 sans passphrase : la VM de Spindle ne connaît pas les clés ML-DSA, que tangled recommande.

**Suites obligatoires**

- [x] Clé Ed25519 publiée sur `@rssbase.io`, secret en base64, empreinte affichée par chaque exécution (vérifiée sur le run planifié de 22 h le 2026-12-09).

## Links

- Artifact source : `forge/story/014-t-qa-locale-attestee/plan.md`
- ADR liés : ADR-0003 (saut de la QA d'un arbre noté)
- Références externes : `tangled.org/docs/guides/access/`, `tangled.org/docs/spindles/secrets/`, Composer `policy.advisories.block` et `--minimal-changes`
