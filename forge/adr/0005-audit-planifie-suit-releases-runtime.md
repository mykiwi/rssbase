# ADR-0005 — L'audit planifié applique les releases de PHP et de FrankenPHP, et signale celles de Caddy et de Mercure

- **Statut** : proposed
- **Date** : 2026-12-24
- **Déciders** : auteur du projet

## Contexte

L'audit planifié (ADR-0004) ne regardait que `composer.lock`. Le runtime que le dépôt construit lui-même (ADR-0001) n'était suivi par personne : PHP dans `infra/packages/php.nix`, FrankenPHP dans `infra/packages/frankenphp.nix`, et Caddy et Mercure, des modules Go que le `go.mod` de FrankenPHP épingle. Le 2026-12-24, FrankenPHP 1.14.2, une release de sécurité sortie le 17, attendait depuis sept jours, et Mercure 1.1.10, une autre, n'était épinglé par aucune release de FrankenPHP. Les mises à jour précédentes (`90accba`, `1f9b8ca`) ont été faites à la main, avec la signature du tarball de PHP vérifiée à la main.

Trois contraintes cadrent le choix. Spindle arrête un workflow après 15 minutes, et PHP avec FrankenPHP se compilent en 9 à 11 minutes sur son exécuteur. La QA ne lance jamais FrankenPHP : seuls sa compilation et le déploiement le vérifient. Un échec ne se voit que sur la page des pipelines.

Le statut reste `proposed` : la demande était « l'audit ne vérifie pas les mises à jour de PHP, Caddy, FrankenPHP ni Mercure », sans dire ce qui s'applique sans relecture. Les trois branches ouvertes sont le périmètre de l'application automatique (les releases mineures de FrankenPHP en sont exclues), le délai de 7 jours avant l'échec pour Caddy et Mercure, et l'élargissement de l'ADR-0004 à des releases qui ne corrigent pas de faille. Hors périmètre : le Go qui compile FrankenPHP, les bibliothèques du jeu daté de nixpkgs, Ember.

## Decision drivers

1. **Une release de sécurité du runtime arrive en production sans attendre un humain**, comme un correctif de `composer.lock`.
2. **Un commit automatique ne casse ni `main` ni l'audit** : castor tourne sur le PHP du flake, un PHP qui ne compile pas bloquerait toutes les exécutions suivantes.
3. **Ce qui part sans relecture est authentifié et aussi petit que possible.**
4. **Un pipeline rouge appelle une action** : un échec sans rien à faire apprend à ne plus regarder la page.

## Options considérées

### Option A — Appliquer PHP et les patchs de FrankenPHP, signaler le reste

`castor runtime:update` tourne dans `audit.yml` après `castor deps:fix`, dans une exécution qui n'a poussé aucun correctif : un seul push par exécution. PHP : la dernière release de la branche sur php.net, une fois son tarball signé par un release manager dont l'empreinte est épinglée dans le dépôt, et ses sources vérifiées comme étant celles de cette release. FrankenPHP : la dernière release publiée sur GitHub, si c'est un patch. La tâche construit le shell de l'audit et FrankenPHP avant de committer, sous `cachix watch-exec`, et abandonne la mise à jour qui ne compile pas : deux mises à jour qui ne compilent pas ensemble sont construites une à une, FrankenPHP d'abord. Une release mineure ou majeure de FrankenPHP fait échouer l'exécution jusqu'à ce qu'un humain lance `castor runtime:update --all`. Caddy et Mercure sont comparés à leurs releases : un avertissement, puis un échec quand la première release que FrankenPHP n'a pas a 7 jours.

- Driver 1 : oui — détection en 2 h, puis une compilation et un pipeline.
- Driver 2 : oui — rien n'est poussé sans avoir compilé, et un arrêt à 15 minutes ne pousse rien.
- Driver 3 : partiel — PHP est signé et FrankenPHP limité aux patchs, mais un patch de FrankenPHP n'est vérifié par aucun test, et un tag GitHub n'est authentifié que par TLS.
- Driver 4 : partiel — FrankenPHP a repris 10 des 12 dernières releases de Caddy et de Mercure en moins de 4 jours ; une autre a attendu 13 jours, et aurait donc donné 6 jours d'échecs.
- Compromis : une exécution qui compile dure une dizaine de minutes, et `CACHIX_AUTH_TOKEN` entre dans l'environnement de la tâche.

### Option B — Appliquer toute release de FrankenPHP

Comme A, sans la limite aux patchs.

- Driver 1 : oui.
- Driver 2 : oui.
- Driver 3 : non — une release mineure change le comportement du serveur, et rien ne la lance avant la production.
- Driver 4 : oui — plus aucun échec en attente d'un humain pour FrankenPHP.
- Compromis : le moins de code, le plus de risque en production.

### Option C — Détecter seulement

La tâche échoue quand une release existe, et un humain fait la mise à jour.

- Driver 1 : non — le correctif attend qu'un humain passe, sur une page que personne ne surveille.
- Driver 2 : oui.
- Driver 3 : oui — tout est relu.
- Driver 4 : oui.
- Compromis : c'est l'option D que l'ADR-0004 a écartée pour `composer.lock`.

### Option D — Surcharger Caddy ou Mercure dans FrankenPHP

Monter le module dans le `go.mod` de FrankenPHP sans attendre sa release.

- Driver 1 : oui pour ces deux modules.
- Driver 2 : partiel — la compilation reste la seule garde.
- Driver 3 : non — `go get` de Mercure 1.1.10 sur FrankenPHP 1.14.2 monte 16 autres modules, un ensemble qu'aucune release amont n'a testé.
- Driver 4 : oui.
- Compromis : un correctif de `go.mod` en conflit avec chaque release de FrankenPHP.

### Option E — Statu quo

- Driver 1 : non — FrankenPHP 1.14.2 a attendu sept jours.

## Décision

**Option retenue : A**

A est la seule à satisfaire le driver 1 sans lâcher le driver 3 : B envoie en production un serveur que rien n'a lancé, C et E laissent le correctif attendre, D livre des modules non testés. Le driver 4 n'est satisfait qu'en partie, ce qui est accepté : un échec après 7 jours dit qu'un correctif de Caddy ou de Mercure tarde assez pour qu'un humain lise ses notes de version.

## Conséquences

**Positives**

- Une release de PHP ou un patch de FrankenPHP part en production en 2 h, plus une compilation et un pipeline.
- La signature du tarball de PHP est vérifiée à chaque mise à jour, avec `sqv`, et non plus à la main.
- Le pipeline du push ne compile rien : l'exécution de l'audit a rempli Cachix.
- L'échec d'une tâche ne retient plus le push de l'autre, et une exécution ne pousse qu'une fois : deux pipelines de `ci.yml` côte à côte se ralentissent et déploient chacun leur commit.

**Négatives / coûts assumés**

- L'ADR-0004 compensait l'absence de relecture par une mise à jour limitée aux paquets touchés par une faille. Ici, toute release de la branche de PHP et tout patch de FrankenPHP partent sans relecture.
- Un nouveau FrankenPHP tourne pour la première fois en production.
- `PHP_RELEASE_MANAGERS` est à mettre à jour au changement de branche de PHP.
- Une release mineure de FrankenPHP, ou une release de Caddy ou de Mercure vieille de 7 jours, laisse l'audit en échec toutes les deux heures jusqu'à une action ou une release amont.
- `forge/stack.md` ne suit pas les commits automatiques.
- Une exécution qui pousse un correctif de `composer.lock` laisse le runtime à la suivante, deux heures plus tard.

**Suites obligatoires**

- [ ] Relire les trois branches ouvertes du contexte, puis passer cet ADR en `accepted`.
- [ ] Lancer `audit.yml` seul, à la main, après la fusion, et vérifier que `cachix watch-exec` et `sqv` fonctionnent dans la VM de Spindle.
- [ ] Synchroniser `forge/stack.md` (audit planifié, surcharge de PHP devenue permanente, `sqv`) par le skill forge.
- [ ] Mesurer avec `castor ci:timings --workflow=audit.yml` ce que la dépendance `cachix` et les requêtes ajoutent à une exécution sans mise à jour.

## Links

- ADR liés : ADR-0004 (push des correctifs par le compte de RssBase), ADR-0001 (PHP et FrankenPHP en paquets maison), ADR-0002 (sélection des versions)
- Références externes : `php.net/releases/index.php?json`, `php.net/gpg-keys.php`, `github.com/php/frankenphp/releases/latest`, `proxy.golang.org`
