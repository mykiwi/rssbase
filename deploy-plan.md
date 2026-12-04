# Plan de déploiement : RssBase sur Dokploy

> Document de cadrage, écrit le 2026-11-22. Rien n'est appliqué : ni serveur, ni DNS, ni code. Les faits sur Dokploy viennent de la documentation
> officielle lue ce jour (version 0.31.4, Traefik 3.7.19). Les faits sur le dépôt viennent des fichiers cités.

## En bref

- **Cible** : un VPS x86_64 en Europe, Dokploy auto-hébergé dessus, une application de type « Docker » qui tire une image publiée sur GHCR.
  Traefik (fourni par Dokploy) termine le TLS pour `rssbase.io` et `fr.rssbase.io`, FrankenPHP sert en HTTP sur le port 8080 du conteneur.
- **L'image se construit hors du serveur.** Le runtime est un PHP 8.6 et un FrankenPHP maison compilés par le flake (ADR-0001) : aucun des
  builders de Dokploy (Nixpacks, Railpack, Dockerfile sur image amont) ne sait le reproduire sans dupliquer la définition du runtime.
- **État à conserver** : un seul volume nommé monté sur `/app/var` (base SQLite, sessions qui portent les jetons OAuth, `cache.app`).
- **Avant d'ouvrir au public**, cinq points du dépôt sont à traiter (section « Prérequis applicatifs »), dont un bloquant découvert pendant ce
  cadrage : le coffre de secrets de Symfony ne peut rien chiffrer avec le PHP actuel, faute d'extension `sodium`.

```
navigateur ──https──> Traefik (80/443, Let's Encrypt) ──http──> conteneur rssbase:8080 (FrankenPHP worker)
                         │  réseau overlay dokploy-network          │
                         │                                          └── volume rssbase-var -> /app/var
panneau Dokploy (3000) <── tailnet uniquement                           (data_prod.db, sessions/prod, share/prod)

poste de dev ou CI : nix build runtime ─> docker build (COPY app) ─> push ghcr.io ─> POST /api/application.deploy
```

## Ce que le dépôt impose

| Constat | Source | Conséquence pour le déploiement |
|---|---|---|
| Flake limité à `x86_64-linux` | `flake.nix` | Le VPS doit être x86_64. Pas d'instance ARM. |
| L'image actuelle ne contient que le runtime, sans shell ni application | `infra/packages/docker-image-dev.nix`, ADR-0001 (« elle n'est pas déployable ») | Une image de production est à créer. L'ADR-0001 laisse cette décision ouverte. |
| Le `client_id` OAuth est `https://<domaine de la requête>/oauth-client-metadata.json` | `app/src/AtProto/OAuth/ClientIdentity.php` | Chaque nom d'hôte servi devient un client OAuth distinct. Ne router que `rssbase.io` et `fr.rssbase.io`, et refuser les autres (`SYMFONY_TRUSTED_HOSTS`). |
| Le cookie de session est posé sur le domaine racine | `app/src/EventListener/LocaleDomainListener.php` | Il est envoyé à tout sous-domaine de `rssbase.io`. Ne pas héberger le panneau Dokploy ni un service tiers sous `*.rssbase.io`. |
| Le document `oauth-client-metadata.json` est lu par les serveurs d'autorisation | `app/src/Controller/ClientMetadataController.php` | Il doit répondre en HTTPS public, sans défi anti-bot devant. |
| Les sessions portent les jetons OAuth et la clé DPoP, sur fichiers, 90 jours | `app/config/packages/framework.yaml` | Perdre `var/sessions/prod` déconnecte tout le monde. Changer la clé du client aussi (`invalid_client`). |
| SQLite, un fichier `var/data_<env>.db` ; `cache.app` dans `var/share/<env>` | `app/.env` | Un seul nœud, un seul réplica, volume local. |
| `SYMFONY_TRUSTED_PROXIES`, `SYMFONY_TRUSTED_HEADERS`, `SYMFONY_TRUSTED_HOSTS` sont lus sans configuration | `Configuration.php` du FrameworkBundle, déjà utilisé dans `compose.override.yaml` | Le passage derrière Traefik se règle par variables d'environnement. |
| Pas d'extension `sodium`, pas de polyfill dans `composer.lock` | `php -m`, `function_exists('sodium_crypto_box_keypair')` vaut `false` | `secrets:set`, que `AGENTS.md` prescrit pour `ATPROTO_CLIENT_PRIVATE_JWK`, ne peut pas chiffrer. Non rejoué jusqu'à l'erreur, déduit de `SodiumVault.php`. |
| Aucun `php.ini` chargé, `memory_limit` à 128M, OPcache intégré et actif | `php -i` dans le shell de dev | Réglages de production à poser (voir phase 1). |
| Tailwind télécharge son binaire, l'importmap télécharge ses paquets | `forge/stack.md`, « Binaires hors Nix » | La construction des fichiers de l'application a besoin du réseau : elle ne tient pas telle quelle dans une dérivation Nix pure. |
| Pas de CI | `forge/stack.md` | Le premier déploiement part du poste de dev. La CI vient ensuite. |

## Décisions à trancher

Chaque ligne porte une recommandation. Le reste du plan suppose qu'elle est suivie.

| # | Décision | Recommandation | Alternative et son coût |
|---|---|---|---|
| D1 | Dokploy auto-hébergé ou Dokploy Cloud | **Auto-hébergé**, gratuit, panneau et application sur le même VPS. | Cloud à 4,50 $ par mois et par serveur : panneau géré et mis à jour, mais le plan Hobby limite à 1 sauvegarde et 1 tâche planifiée par application. |
| D2 | Où tourne le serveur | **VPS x86_64 en UE, 4 Go de RAM, 40 Go de disque**, Ubuntu 24.04 ou Debian 12. Dokploy demande 2 Go et 30 Go au minimum, avant l'application. | Machine du tailnet à la maison : pas d'IP publique stable, or le mode confidentiel exige un HTTPS joignable depuis Internet. |
| D3 | Comment se construit l'image | **Runtime par Nix, puis un Dockerfile de quelques lignes qui copie l'application construite** (détail en phase 1). | Tout en Nix pur : reproductible, mais demande trois hashes de plus (vendor Composer, paquets de l'importmap, binaire Tailwind) à rafraîchir à chaque montée de dépendance. |
| D4 | Qui déclenche le déploiement | **D'abord une tâche castor depuis le poste de dev, ensuite GitHub Actions.** | CI d'emblée : il faut un cache binaire Nix avant que ce soit vivable, sinon chaque run recompile PHP et FrankenPHP. |
| D5 | Où vivent les secrets | **Coffre Symfony `prod` versionné, clé de déchiffrement dans Dokploy** (`SYMFONY_DECRYPTION_SECRET`). C'est ce que `AGENTS.md` décrit. Coût : ajouter `sodium` à `infra/packages/php.nix`, donc une recompilation. | Variables d'environnement Dokploy seules : aucun changement de PHP, mais un JWK est du JSON avec des guillemets, fragile dans un champ d'environnement, et le secret n'existe plus que dans la base de Dokploy. |
| D6 | Accès au panneau Dokploy | **Par le tailnet uniquement**, port 3000 fermé au pare-feu du fournisseur. La doc Dokploy a un guide Tailscale. La 0.31.1 corrigeait un lot d'injections de commande et de SSRF : un panneau qui tient la socket Docker n'a rien à faire sur Internet. | Panneau public sur un domaine, avec 2FA : plus simple pour la CI, à condition de prendre un domaine hors de `rssbase.io` (constat sur le cookie). |
| D7 | Cloudflare devant ou non | **DNS seul (nuage gris) au départ.** Let's Encrypt en HTTP-01 fonctionne, les adresses IP des visiteurs arrivent telles quelles, aucun défi ne s'interpose devant le document du client OAuth. | Proxy Cloudflare : mode « Full (strict) », règle pour ne jamais défier `/oauth-client-metadata.json`, et Traefik à configurer pour faire confiance aux en-têtes de Cloudflare. |
| D8 | `www.rssbase.io` | **Redirection 301 vers `rssbase.io`** par le préréglage « www » de Dokploy. Ne jamais le servir par l'application : ce serait un second client OAuth. | Ne pas créer l'enregistrement du tout. |

## Prérequis applicatifs

À faire dans le dépôt avant la mise en ligne. Les quatre premiers sont déjà inscrits dans les stories comme « à traiter avec l'hébergement ».

1. **`sodium` dans le PHP maison** (si D5 est suivie). Ajouter `sodium` à la liste de `infra/packages/php.nix`, puis vérifier
   `bin/console secrets:set` en `prod`.
2. **Limitation du débit des tentatives de connexion.** Chaque tentative déclenche des appels sortants (DNS, `plc.directory`, PDS).
   `forge/story/002-f-connexion-atproto/plan.md` l'écarte « avant la mise en production, pas ici ». Deux voies : `symfony/rate-limiter` sur le
   pare-feu, ou un middleware `rateLimit` de Traefik sur `/login` et `/providers`. La première se teste dans la suite existante.
3. **Résolution DNS sans délai propre** (`app/src/AtProto/Identity/SystemDnsTxtRecords.php`, point ouvert de la review 002). Un serveur de
   noms muet occupe un worker. À traiter avec le point 2, ou à borner par le nombre de workers et le résolveur du conteneur.
4. **Rotation de la clé du client OAuth.** Un seul `kid` est publié aujourd'hui. Sans rotation, changer la clé déconnecte tous les comptes.
   Acceptable pour une première mise en ligne si la clé est sauvegardée hors du serveur ; à planifier ensuite.
5. **Hôtes de confiance.** `SYMFONY_TRUSTED_HOSTS='^(fr\.)?rssbase\.io$'` en production, pour que l'application refuse tout autre nom même si
   le routage de Traefik est mal réglé un jour.
6. **Point de santé.** Dokploy s'appuie sur le healthcheck de Swarm pour le zéro coupure et le retour arrière automatique. `GET /` avec
   l'en-tête `Host: rssbase.io` suffit pour commencer : la page d'accueil est publique et n'ouvre pas de session.

Hors de ce plan, mais à savoir : Symfony 8.2 est encore en beta (`minimum-stability: beta`), et le mode worker n'est couvert par aucun test
automatique. Un test de fumée après chaque déploiement compense le second.

## Phase 1 : image de production

Objectif : `ghcr.io/mykiwi/rssbase:<sha>` contient le runtime, l'application en `prod`, et de quoi exécuter une commande de console.

1. **Image de runtime par Nix** : `infra/packages/docker-image.nix`, à côté de l'image de dev. Par rapport à celle-ci :
   - ajoute le `php` du flake (pour `bin/console`), `dockerTools.binSh`, `dockerTools.usrBinEnv` et busybox. Raisons : le script d'entrée, les
     tâches planifiées de Dokploy (`docker exec` dans le conteneur) et le healthcheck (`wget` de busybox, l'image n'a pas `curl`) ;
   - utilisateur non privilégié (uid fixe, `dockerTools.fakeNss`), `/app/var` créé et possédé par lui pour que le volume nommé hérite des droits ;
   - `SERVER_NAME=:8080`, `SERVER_BIND=0.0.0.0`, aucun des extraits `watch_code` ni `hot_reload` ;
   - `APP_ENV=prod`, `APP_DEBUG=0`, `APP_CACHE_DIR=/app/cache` : le cache chauffé reste dans l'image, hors du volume monté sur `/app/var` ;
   - un `php.ini` de production : `opcache.validate_timestamps=0`, `opcache.preload=/app/config/preload.php`, `memory_limit`,
     `expose_php=Off`, `session.gc_*` laissés par défaut (le ramasse-miettes de PHP purge les sessions, choix de la story 002).
2. **Fichiers de l'application**, construits dans le shell de dev par une tâche castor (`image:build`) :
   - `git archive HEAD app` vers un dossier de travail : seul ce qui est commité part en production, et le `vendor/` de dev n'est pas touché ;
   - `composer install --no-dev --classmap-authoritative --no-scripts`, `composer dump-env prod` ;
   - `bin/console importmap:install`, `tailwind:build --minify`, `asset-map:compile`, `assets:install`.
3. **Dockerfile minimal** (`infra/docker/Dockerfile`) : `FROM` l'image de runtime, `COPY` du dossier de travail dans `/app`, puis
   `RUN ["bin/console", "cache:warmup"]` en forme exec pour chauffer le cache au bon chemin. Le runtime reste défini une seule fois, par le flake :
   ce Dockerfile ne compile rien.
4. **Script d'entrée** : `bin/console doctrine:migrations:migrate -n --allow-no-migration --all-or-nothing`, puis `exec frankenphp run`.
   La doc de Dokploy ne décrit pas de commande d'avant déploiement fiable, d'où la migration au démarrage.
5. **Vérification locale avant tout serveur** : `docker run` de l'image avec un volume, `SYMFONY_TRUSTED_HOSTS` et les secrets, puis
   `curl -H 'Host: rssbase.io' localhost:8080/` et `/oauth-client-metadata.json`. Redémarrer le conteneur et vérifier que la session survit.

Livrable annexe : un ADR (par `/forge:adr`) qui clôt la suite ouverte de l'ADR-0001, « décider comment se construit l'image autonome déployable ».

## Phase 2 : serveur et Dokploy

1. Créer le VPS (D2). Pare-feu **du fournisseur**, pas `ufw` : Docker contourne `ufw` pour les ports publiés. Ouvrir 80 et 443 à tous, 22 et
   3000 à personne depuis Internet une fois Tailscale en place.
2. Durcissement de base, repris du guide de Dokploy : clés SSH seulement, `PermitRootLogin no`, `unattended-upgrades`.
3. Installer Tailscale sur le VPS, vérifier l'accès SSH par le tailnet, puis fermer 22 côté public.
4. Installer Dokploy en épinglant la version : `curl -sL https://github.com/Dokploy/dokploy/releases/download/v0.31.4/install.sh | sh`.
   L'installeur exige les ports 80, 443 et 3000 libres, initialise Docker Swarm, crée le réseau `dokploy-network` et lance PostgreSQL, Dokploy
   et Traefik.
5. Ouvrir `http://<ip tailnet>:3000`, créer le compte administrateur, activer la 2FA (Settings, Profile).
6. Réglages du panneau :
   - une destination S3 pour les sauvegardes (Cloudflare R2 convient, le compte existe déjà pour le DNS) ;
   - la sauvegarde de Dokploy lui-même vers cette destination ;
   - une notification (ntfy, Telegram ou e-mail) sur « App Build Error », « Volume Backup » et « Server Threshold » ;
   - le registre `ghcr.io` (Registry) si le paquet GHCR est privé, avec un jeton GitHub dédié limité aux paquets.
7. Mises à jour : `curl -sSL https://dokploy.com/install.sh | sh -s update` pour Dokploy. Traefik ne se met pas à jour seul : Web Server,
   Traefik, « Check Version ».

## Phase 3 : DNS

Avec `flarectl`, déjà dans le shell de dev, et un jeton Cloudflare limité à la zone :

| Nom | Type | Valeur | Proxy |
|---|---|---|---|
| `rssbase.io` | A (et AAAA si le VPS a une IPv6) | IP du VPS | non |
| `fr.rssbase.io` | A / AAAA | IP du VPS | non |
| `www.rssbase.io` | CNAME | `rssbase.io` | non |

L'enregistrement `_lexicon.feed.rssbase.io` de la story 003 est indépendant et ne bouge pas. Attendre la propagation avant d'activer HTTPS
dans Dokploy : Let's Encrypt valide en HTTP-01 sur le port 80.

## Phase 4 : l'application dans Dokploy

1. Projet `rssbase`, environnement `production`, application `web`, fournisseur **Docker**, image `ghcr.io/mykiwi/rssbase:prod`.
2. **Volume** (Advanced, Volumes/Mounts) : Volume Mount, nom `rssbase-var`, chemin `/app/var`. Pas de bind mount : la sauvegarde de volumes
   de Dokploy ne couvre que les volumes nommés.
3. **Variables d'environnement** du service :
   - `SYMFONY_DECRYPTION_SECRET` (D5), seule valeur secrète ;
   - `SYMFONY_TRUSTED_PROXIES=private_ranges` et `SYMFONY_TRUSTED_HEADERS=x-forwarded-for,x-forwarded-host,x-forwarded-proto,x-forwarded-port`,
     les mêmes que dans `compose.override.yaml` : Traefik atteint le conteneur par le réseau overlay, en adressage privé ;
   - `SYMFONY_TRUSTED_HOSTS='^(fr\.)?rssbase\.io$'` ;
   - `DEFAULT_URI=https://rssbase.io`.
4. **Secrets** (D5), depuis le poste de dev, en `prod` : `secrets:generate-keys`, puis `APP_SECRET` et `ATPROTO_CLIENT_PRIVATE_JWK` par
   `secrets:set`, comme l'indique `AGENTS.md`. Les fichiers chiffrés de `config/secrets/prod/` se commitent, la clé de déchiffrement va dans
   Dokploy **et** dans le gestionnaire de mots de passe. Cette clé et le JWK sont les deux seules choses qu'aucune sauvegarde du serveur ne rend.
5. **Domaines** : `rssbase.io` et `fr.rssbase.io`, port du conteneur 8080, HTTPS activé, certificat `letsencrypt`. Puis `www.rssbase.io` avec
   la redirection « www » (Advanced, Redirects).
6. **Ressources** (Advanced) : limite mémoire à 1 Go pour commencer (`1073741824`, la valeur est en octets).
7. **Santé et mise à jour** (Advanced, Cluster Settings, Swarm Settings) :

   ```json
   {
     "Test": ["CMD", "wget", "-q", "--spider", "--header", "Host: rssbase.io", "http://127.0.0.1:8080/"],
     "Interval": 30000000000,
     "Timeout": 5000000000,
     "StartPeriod": 30000000000,
     "Retries": 3
   }
   ```

   ```json
   { "Parallelism": 1, "Delay": 10000000000, "FailureAction": "rollback", "Order": "start-first" }
   ```

   `start-first` fait tourner l'ancien et le nouveau conteneur sur le même volume pendant quelques secondes. SQLite et les sessions sur fichiers
   le supportent sur un même hôte, à condition que les migrations restent compatibles avec le code précédent. Pour une migration cassante,
   repasser en `stop-first` le temps d'un déploiement.
8. Un seul réplica, jamais plus tant que la base est SQLite.

## Phase 5 : première mise en ligne et vérifications

Dans l'ordre, chacune bloque la suivante :

1. `https://rssbase.io/` et `https://fr.rssbase.io/` répondent, certificat valide, `http://` redirige.
2. `https://rssbase.io/oauth-client-metadata.json` renvoie `client_id` et `redirect_uris` en `https://rssbase.io/...`. Un `client_id` en
   `http://localhost` signifie que le secret n'est pas lu.
3. Un hôte étranger (`curl -H 'Host: evil.example' https://<ip>`) est refusé.
4. **Connexion réelle en mode confidentiel** avec un compte `bsky.social`, puis avec Eurosky. C'est le point 1 du rapport de la story 002,
   « critique au premier usage réel », jamais vérifié faute d'adresse publique. Vérifier aussi que la permission restreinte de la story 003 est
   accordée.
5. La session vaut sur les deux langues, survit à un redéploiement, et la déconnexion fonctionne.
6. Test de fumée du mode worker : une vingtaine de requêtes enchaînées, puis lecture des logs (Dokploy, onglet Logs : Monolog écrit en JSON sur
   `stderr` en `prod`).
7. Retour arrière à blanc : redéployer l'étiquette du commit précédent et constater que le site répond.

## Phase 6 : automatisation

1. **Tâche castor `deploy`** (premier temps) : `image:build`, `docker push` des étiquettes `<sha>` et `prod`, puis
   `POST https://<panneau>/api/application.deploy` avec l'en-tête `x-api-key` et le corps `{"applicationId": "..."}`. La clé d'API se génère
   dans Settings, Profile, « API/CLI Keys » : une par usage, avec expiration.
   Le webhook de déploiement de Dokploy n'est documenté que pour Docker Hub, pas pour GHCR : d'où l'appel d'API.
2. **GitHub Actions** (second temps) : `CI=1 castor qa`, puis la même tâche `deploy` sur `main`. Deux conditions :
   - un cache binaire Nix (Cachix ou cache du store dans Actions), sinon PHP et FrankenPHP se recompilent à chaque run ;
   - l'accès au panneau depuis le runner. Avec D6, le runner rejoint le tailnet par une clé éphémère ; sinon il faut exposer l'API.
3. **Retour arrière** : chaque image garde son étiquette `<sha>`. Revenir en arrière consiste à repousser `prod` sur l'ancien `<sha>` et à
   redéployer. Le « rollback par registre » de Dokploy fait doublon ici.

À vérifier en phase 5 plutôt qu'à supposer : que `application.deploy` retire bien une étiquette mobile (`prod`) dont le contenu a changé. Si
ce n'est pas le cas, la tâche met à jour l'image par l'API (`save-docker-provider` existe côté CLI) avec l'étiquette `<sha>`.

## Phase 7 : sauvegardes et exploitation

- **Volume** : sauvegarde de volume Dokploy de `rssbase-var`, chaque nuit, vers la destination S3. Avec « Turn off Container », le conteneur
  s'arrête quelques secondes et la copie est cohérente ; sans, il faut d'abord une tâche planifiée
  `bin/console dbal:run-sql "VACUUM INTO '/app/var/backup/data.db'"`. La première option suffit aujourd'hui : la base ne contient que la trace des
  connexions (`account`), et une session perdue se répare par une reconnexion. À revoir le jour où SQLite porte des données privées en attente
  des spaces (plan B de la vision, règle « pas de données captives »).
- **Restauration** : à répéter une fois pour de vrai, sur un volume au nom différent (la cible ne doit pas exister).
- **Piège** : l'action « Clean unused volumes » du serveur supprime tout volume non attaché à un conteneur, y compris celui d'un service arrêté.
- **Tâches planifiées** : rien à planifier aujourd'hui. La récupération des articles (C3.1) en aura besoin : tâche d'application Dokploy
  (`docker exec`, le conteneur doit tourner) ou second service qui consomme une file, sur le même hôte à cause de SQLite.
- **Supervision** : la surveillance intégrée de Dokploy auto-hébergé est basique. Un contrôle externe de `https://rssbase.io/` et de
  l'expiration du certificat couvre l'essentiel. Suivi d'erreurs applicatives : non défini (`forge/stack.md`), hors de ce plan.

## Risques

| Risque | Parade |
|---|---|
| Panneau et application sur la même machine : une faille de Dokploy donne la machine | D6, mises à jour suivies, version épinglée à l'installation. |
| Perte du JWK ou de la clé du coffre | Copie dans le gestionnaire de mots de passe dès la phase 4. |
| Un nom d'hôte de trop devient un client OAuth et un domaine de cookie | D8, `SYMFONY_TRUSTED_HOSTS`, test 3 de la phase 5. |
| Mode confidentiel faux contre un vrai fournisseur | Test 4 de la phase 5 avant toute annonce. Le mode boucle locale reste le filet en dev. |
| Disque plein (images Docker empilées) | Nettoyage Docker planifié de Dokploy, seuil d'alerte serveur. |
| Dépendance à un seul nœud | Assumée : SQLite et sessions sur fichiers l'imposent. Le volume sauvegardé et l'image sur GHCR permettent de remonter ailleurs. |

## Ordre de travail proposé

1. Trancher D1 à D8.
2. Prérequis applicatifs 1, 5 et 6, puis phase 1 jusqu'à la vérification locale. Aucun serveur n'est nécessaire, tout se teste sur le poste.
3. Phases 2 à 5 en une séance : le serveur n'a de valeur qu'une fois la connexion réelle vérifiée.
4. Prérequis 2 et 3 (débit, DNS) avant de communiquer l'adresse.
5. Phases 6 et 7, puis prérequis 4 (rotation de clé).

Côté `forge/` : ce plan a la taille d'une story technique d'hébergement, avec un ADR pour D3. `forge/stack.md` se réaligne par les skills
`/forge:*` à la livraison, pas à la main.
