# Stack technique — RssBase

> Dernière mise à jour : 2026-11-24 — cartographie factuelle de la stack, amorcée par la story `001-t-stack-hello-world`. Chaque entrée est prouvée par un fichier du dépôt (source entre parenthèses) ou marquée _non renseigné_. Contrainte déclarée et version résolue sont distinguées : « contrainte » vient d'un manifeste, « résolu » d'un lockfile ou d'une dérivation Nix.

## Vue d'ensemble

Monolithe Symfony servi par FrankenPHP en mode worker : un lecteur RSS adossé à AT Protocol (login, stockage des données utilisateur dans le PDS). Rendu côté serveur en Twig, base SQLite. Le développement tourne en natif dans un shell Nix ; une image Docker de développement ne porte que le runtime, une image de production porte l'application. La production tourne sur un VPS géré par Dokploy, déployé par la CI à chaque commit de `main`.

| Couche | Techno principale |
|---|---|
| Langage(s) | PHP 8.6.0 (build maison), Node 26 pour l'outillage |
| Backend | Symfony 8.2 (beta), FrankenPHP 1.13.6 en mode worker |
| Frontend | Twig Components, Live Components, AssetMapper, Tailwind 4, UX Toolkit (kit Shadcn) |
| Données | SQLite via Doctrine ORM |
| Ops | Images Docker construites par le flake (développement et production), Docker Compose en local, VPS avec Dokploy |
| DevOps | Spindle (Tangled) : un workflow, QA puis déploiement, cache Cachix |

## Langages & runtimes

- **PHP** `8.6.0` résolu, ZTS, `embed`, extensions limitées à ce que l'application exige (ctype, dom, filter, iconv, intl, mbstring, openssl, pdo, pdo_sqlite, session, simplexml, sodium, tokenizer, xmlwriter) — source de 8.6.0 surchargée sur la recette `php86` 8.6.0RC4 tant que l'index multiverse ne connaît pas 8.6.0 (`infra/packages/php.nix`, `flake.nix`). Contraintes applicatives `php >=8.6`, `ext-intl` et `ext-pdo_sqlite` (`app/composer.json`).
- **ICU** `79.1` résolu pour `intl`, au lieu de l'ICU 73 de nixpkgs (`flake.nix`, `infra/packages/php.nix`).
- **FrankenPHP** `1.13.6` résolu, Caddy 2.11.9, compilé contre le PHP maison, point d'entrée amont (Mercure et Vulcain inclus) (`infra/packages/frankenphp.nix`).
- **Node** `26.13.1` résolu, outillage seulement (Playwright, `npx`) (`flake.nix`).

## Backend

- **Framework** : Symfony, contrainte `8.2.*` avec `minimum-stability: beta` et `prefer-stable`, résolu `v8.2.0-BETA2` (`app/composer.json`, `app/composer.lock`).
- **Runtime** : `symfony/runtime` `v8.2.0-BETA2`, `FrankenPhpWorkerRunner` embarqué, aucun runtime tiers (`app/composer.lock`, `infra/frankenphp/Caddyfile`).
- **ORM / données** : Doctrine ORM `3.8.0`, DoctrineBundle `3.4.2`, DoctrineMigrationsBundle `4.0.1` résolus ; migrations dans `app/src/Migrations/` ; une entité (`Account`, trace des connexions) et sa migration, types DBAL `did` et `handle` (`app/composer.lock`, `app/config/packages/doctrine*.yaml`, `app/src/Entity/Account.php`, `app/src/Doctrine/`).
- **Logs** : MonologBundle `v4.1.0` résolu, configuration de la recette (`app/composer.lock`, `app/config/packages/monolog.yaml`).
- **Sécurité** : SecurityBundle `v8.2.0-BETA2` (pare-feu en refus par défaut, authentificateur sur mesure), `symfony/security-csrf` `v8.2.0-BETA1` (jetons sans état) résolus (`app/composer.lock`, `app/config/packages/security.yaml`, `app/config/packages/csrf_protection.yaml`).
- **Messages asynchrones** : `symfony/messenger` et `symfony/doctrine-messenger` `v8.2.0-BETA2` résolus ; un transport `async` sur la base SQLite (table `messenger_messages`, migration `Version20261124173530`), sans nouvel essai, `sync://` en test ; seul message : l'import des abonnements Skyreader (`app/composer.lock`, `app/config/packages/messenger.yaml`, `app/src/Subscription/Import/`).
- **Mercure** : `symfony/mercure-bundle` `v0.7.0` et `symfony/mercure` `v0.10.0` (jetons par `lcobucci/jwt` `5.7.0`) résolus ; hub intégré à FrankenPHP, transport `local`, émetteur `https://rssbase.io` et JWT HS256 de publication et d'abonnement ; mise à jour privée de fin d'import, cookie d'abonné posé par « Mes flux » (`app/config/packages/mercure.yaml`, `infra/frankenphp/Caddyfile`).
- **Limitation de débit** : `symfony/rate-limiter` `v8.2.0-BETA2` résolu, fenêtres glissantes `login_suggestions` (60 par minute et par visiteur), `login_suggestions_total` (500 par minute pour tous) `avatars` (300 par minute et par visiteur), un visiteur IPv6 compté par son /64, et `feed_lookups` (30 adresses ouvertes par minute et par compte, clé : le DID) (`app/composer.lock`, `app/config/packages/rate_limiter.yaml`, `app/src/Security/VisitorAddress.php`).
- **Client AT Protocol** : maison, dans `app/src/AtProto/` (résolution d'identité, OAuth avec PAR, PKCE et DPoP, client confidentiel ou en boucle locale) ; aucun SDK AT Protocol. S'appuie sur `symfony/http-client` `v8.2.0-BETA2` (client scopé derrière `NoPrivateNetworkHttpClient`), la `DpopProofFactory` de `symfony/security-http` et `web-token/jwt-library` `4.2.7` (assertion du client, clés JWK), résolus (`app/composer.lock`, `app/config/services.yaml`, `app/config/packages/http_client.yaml`). Records : lus par `com.atproto.repo.listRecords` et `getRecord` anonymes, écrits par `com.atproto.repo.applyWrites` avec une preuve DPoP liée au jeton (`ath`) et le nonce propre au PDS ; une seule collection, `io.rssbase.feed.subscription`, dont le lexicon vit dans `lexicons/` (`app/src/AtProto/Repo/`, `app/config/services.yaml`, `lexicons/io/rssbase/feed/subscription.json`). Spaces : _non renseigné_. Client des flux à part, `feed.client` (même montage, 2 Mio, http et https), dont les recherches tiennent en 15 s (`app/src/Feed/`, `app/src/AtProto/Deadline.php`). L'annuaire public de Bluesky (`app.bsky.actor.searchActorsTypeahead` sur `public.api.bsky.app`) et son CDN (`cdn.bsky.app`) sont relayés par le serveur pour les suggestions de la page de connexion (`app/config/services.yaml`, `app/src/AtProto/Directory/`, `app/src/Controller/AvatarController.php`).

## Frontend

- **Composants** : Twig Components `v3.8.0` et Live Components `v3.8.1` résolus ; deux Live Components, `LoginForm` et `FeedList`, et leurs routes par hôte de langue (`app/composer.lock`, `app/src/Twig/Components/`, `app/config/routes/ux_live_component.yaml`).
- **Bundler / build** : AssetMapper avec importmap, Stimulus `3.2.2` via StimulusBundle `v3.7.0`, sans Node ni bundler JS (`app/importmap.php`, `app/composer.lock`).
- **CSS** : Tailwind `v4.3.5` (binaire épinglé), via `symfonycasts/tailwind-bundle` `v1.0.0` ; sources limitées à `assets`, `templates` et `src` par `@source` (`app/config/packages/symfonycasts_tailwind.yaml`, `app/assets/styles/app.css`).
- **UI kit** : UX Toolkit `v3.7.1` (dev), kit Shadcn ; composants copiés dans `app/templates/components/`, thème `shadcn` `4.23.0` et `tw-animate-css` `1.4.0` par l'importmap, extensions Twig `tales-from-a-dev/twig-tailwind-extra` `v1.5.0` et `twig/html-extra` `v3.31.1` (`app/composer.lock`, `app/importmap.php`).
- **UX CSS** : reporté, non installé (plan de la story 001).
- **TypeScript** : non.

## Données & stockage

- **Base de données** : SQLite, un fichier par environnement, `app/var/data_<environnement>.db` (`app/.env`, `DATABASE_URL`) ; la suite `e2e` a le sien, `app/var/data_e2e.db`, car `castor qa` la lance en même temps que la suite `default` (`app/Makefile`, `.castor/qa.php`). Porte aussi la file de Messenger (`messenger_messages`), vide une fois les messages consommés. Hébergera aussi le stockage local temporaire des données privées tant que les spaces AT Protocol ne sont pas utilisables (plan B acté dans l'atelier de vision).
- **Données utilisateur portables** : PDS AT Protocol de l'utilisateur (records publics, spaces pour le privé) — service externe, _source : atelier de vision_ ; lu pour l'identité et le profil ; RssBase y écrit les abonnements, publics, de la collection `io.rssbase.feed.subscription`. L'adresse du PDS est lue dans le document DID et gardée une heure dans le pool `cache.account_pds` (`app/config/packages/cache.yaml`, `app/src/Subscription/AccountPds.php`).
- **Volume de production** : l'image de production garde la base, les sessions et le cache partagé dans `/data`, à monter en volume (`infra/packages/docker-image-prod.nix`).
- **Sessions** : sessions PHP natives sur fichiers, `app/var/sessions/<environnement>`, 90 jours sans visite ; elles portent les jetons OAuth et la clé DPoP (`app/config/packages/framework.yaml`, `AGENTS.md`). La déconnexion d'une session et de ses copies est mémorisée dans `cache.app` (`app/src/Security/SessionRenewal.php`).

## Ops / Infrastructure

- **Conteneurisation** : deux images construites par `dockerTools.streamLayeredImage`, sans Dockerfile. `rssbase-dev` ne porte que le runtime (FrankenPHP, PHP, Caddyfile, certificats racine) et monte `app/` (`infra/packages/docker-image-dev.nix`, `.castor/docker.php`). `rssbase` porte l'application (`infra/packages/app.nix`) et son runtime : HTTP sur le port 8080, `SYMFONY_DECRYPTION_SECRET` obligatoire (le démarrage échoue quand il ne déchiffre pas le coffre de production), `DEFAULT_URI=https://rssbase.io` pour les URL générées hors requête, migrations Doctrine lancées au démarrage, `SYMFONY_TRUSTED_PROXIES=private_ranges`, utilisateur 1000, contrôle de santé sur l'endpoint d'administration de Caddy ; l'entrypoint révèle `MERCURE_JWT_SECRET` du coffre pour le hub de Caddy, et relance `messenger:consume async` en boucle, une heure par passe, à côté de FrankenPHP. `castor prod:build` la charge dans Docker, étiquetée du hachage court du commit puis `latest` (`infra/packages/docker-image-prod.nix`, `.castor/prod.php`).
- **Orchestration** : Docker Compose, service unique qui monte `./app`, tourne sous l'identifiant de l'utilisateur de l'hôte et publie le port sur la boucle locale (`compose.yaml`).
- **Serveur HTTP** : Caddyfile partagé par le shell de dev et l'image, piloté par variables d'environnement ; HTTP seulement, écoute sur la boucle locale ; le hub Mercure est le bloc `mercure_hub`, servi par `castor start` et l'image de production, tandis que `docker:up` garde le hub anonyme du rechargement à chaud (`infra/frankenphp/Caddyfile`).
- **Hébergement de production** : un VPS géré par Dokploy, qui reçoit l'image du registre du VPS ; le registre et Dokploy ne répondent que sur le tailnet, et leurs noms d'hôte restent hors du dépôt public (`AGENTS.md`, `.castor/prod.php`, `.env.dist`).
- **Registre d'images** : registre du VPS, alimenté par `skopeo copy` depuis une archive Docker, faute de démon Docker en CI (`.castor/prod.php`).
- **CDN / reverse proxy** : un proxy inverse en amont termine le TLS et relaie en HTTP vers le port 8080 ; son produit n'est pas nommé dans le dépôt (`infra/packages/docker-image-prod.nix`). _Produit non renseigné._
- **Gestion des secrets** : `app/.env` sans secret, secrets en `app/.env.local` non versionné (`app/.env`, `app/.gitignore`) ; secrets de production `APP_SECRET`, `MERCURE_JWT_SECRET` et `ATPROTO_CLIENT_PRIVATE_JWK` (clé privée du client OAuth confidentiel, vide par défaut) dans le coffre de Symfony, chiffré et versionné, sa clé de déchiffrement `prod.decrypt.private.php` hors de Git (`app/config/secrets/prod/`, `app/.gitignore`, `AGENTS.md`). Réglages de déploiement et de cache en `.env` à la racine, ignoré par Git, dont `.env.dist` donne la forme (`RSSBASE_REGISTRY`, `DOKPLOY_URL`, `DOKPLOY_APPLICATION_ID`, `DOKPLOY_API_KEY`, `CACHIX_CACHE`, `CACHIX_AUTH_TOKEN`, `RSSBASE_LEXICON_HANDLE`, `RSSBASE_LEXICON_APP_PASSWORD`). En CI, les mêmes valeurs sont des secrets du dépôt, avec `TS_OAUTH_SECRET` (`.env.dist`, `.tangled/workflows/ci.yml`). Seule variable secrète de la production : `SYMFONY_DECRYPTION_SECRET`, la clé du coffre, dans Dokploy ; une variable réelle l'emporte sur le coffre (`infra/packages/docker-image-prod.nix`).
- **Environnements** : `dev`, `test` et `prod` Symfony en local (`app/.env`, `app/.env.dev`, `app/.env.test`) ; un seul environnement distant, la production sur le VPS, sans préproduction (`.tangled/workflows/ci.yml`).

## DevOps / CI-CD

- **Pipeline CI** : Spindle, l'exécuteur de Tangled, un seul workflow `.tangled/workflows/ci.yml` en deux étapes, car les workflows d'un pipeline s'exécutent en parallèle et seules les étapes se suivent. Il tourne sur chaque push, sur les pull requests vers `main` et à la demande, dans une microVM `nixos` avec `cachix` et `tailscale`. L'étape QA lance `nix develop -c castor qa` avec `CI=1` : vérification du formatage au lieu de sa correction, `composer audit`, hachages de `infra/packages/` (`.castor/qa.php`). Spindle arrête un workflow à 15 minutes, limite de son opérateur (`AGENTS.md`).
- **Cache CI** : deux caches du workflow, `composer` (clé : `app/composer.lock`) et `nix` (clé : `flake.lock`) ; cache binaire Cachix `rssbase.cachix.org` pour le PHP et le FrankenPHP du projet, ajouté par `NIX_CONFIG` et non par `substituters` (le proxy de lecture de Spindle refuse les noms de nar de Cachix). Sur `main` et en lancement manuel, `cachix watch-exec` pousse chaque chemin construit ; `castor nix:cache` le fait à la main (`.tangled/workflows/ci.yml`, `.castor/nix.php`, `AGENTS.md`).
- **Tests** : PHPUnit `13.4.8` résolu, suites `default` (fonctionnel, intégration) et `e2e` ; navigateur par `playwright-php/playwright` `v1.6.0` et `playwright-php/playwright-symfony` `v0.12.0` dans le noyau de test, Chromium (headless shell) construit par Nix et épinglé par révision et hachage dans `playwright-browsers.json`, car celui que Playwright télécharge ne démarre pas sur NixOS, l'image de la CI ; ce navigateur tourne au fuseau `Pacific/Pago_Pago` (variable `TZ`), loin de l'UTC de PHP (`app/composer.lock`, `app/phpunit.dist.xml`, `infra/packages/playwright-browsers.nix`, `app/Makefile`).
- **Analyse statique / style** : Mago `1.60.2`, binaire officiel (format, lint, analyse, Twig), zéro signalement jusqu'au niveau note (`infra/packages/mago.nix`, `app/mago.toml`) ; symfony-lsp `0.24.2`, binaire officiel (`infra/packages/symfony-lsp.nix`).
- **DNS** : flarectl `0.119.0`, binaire officiel, pour les enregistrements de la zone Cloudflare `rssbase.io` (`infra/packages/flarectl.nix`, `flake.nix`).
- **Hooks git / automatisation deps** : aucun hook git. Hook Claude Code `PostToolUse` qui passe Mago sur chaque fichier PHP ou Twig édité (`.claude/settings.json`, `.claude/hooks/mago.sh`).
- **Déploiement** : chaque commit de `main`, et chaque lancement manuel, passe par l'étape Deploy du workflow. La microVM rejoint le tailnet comme nœud éphémère `tag:ci`, avec Tailscale en espace utilisateur (pas de TUN), puis `castor prod:deploy` construit l'image du dernier commit, refuse un arbre non commité, la pousse avec skopeo et lance le déploiement par l'API de Dokploy, dont il attend l'état `done` ou `error` pendant 10 minutes au plus (`.tangled/workflows/ci.yml`, `.castor/prod.php`).
- **Réseau privé** : tailnet Tailscale ; l'ACL limite `tag:ci` au registre et à Dokploy (`.tangled/workflows/ci.yml`).

## Monitoring / observabilité

- **Erreurs** : _non renseigné_ (production comprise)
- **Métriques / traces** : _non renseigné_
- **Logs** : Monolog, fichier par environnement en dev, `php://stderr` en prod, configuration de la recette (`app/config/packages/monolog.yaml`) ; aucune centralisation.

## Outillage de développement local

- **Environnement** : Nix, `flake.nix` avec `devShells.default` ; unique entrée `nixpkgs-multiverse`, jeu de paquets daté `2026-11-19` et pins par version (`flake.nix`, `flake.lock`). Flake limité à `x86_64-linux`.
- **Composer** : `2.11.2` résolu, du PHP maison (`flake.nix`).
- **Tâches** : castor `1.9.1` résolu (`flake.nix`), point d'entrée `castor.php` et un fichier par espace de noms dans `.castor/` (`app`, `qa`, `docker`, `lexicon`, `nix`, `prod`) ; castor demande à `app/Makefile` les fichiers générés (vendor, importmap, feuille de style, Chromium, base), reconstruits seulement quand une source change (`castor.php`, `.castor/`, `app/Makefile`).
- **Commandes QA / build** : `nix develop -c castor install`, `castor start` (port 8000 ou suivant libre, feuille de style reconstruite par `tailwind:build --watch`, worker de Messenger et clé du hub Mercure tirée à chaque démarrage), `castor qa`, `castor docker:up` (port 8080 ou suivant libre), `castor prod:build`, `castor prod:deploy`, `castor nix:cache`, `castor lexicon:publish` (`AGENTS.md`). Le serveur répond aussi sur `*.rssbase.localhost` (session commune aux deux langues, refusée par les navigateurs sur `localhost`) et `127.0.0.1` (retour OAuth en boucle locale) (`castor.php`, `infra/packages/docker-image-dev.nix`). `castor qa` construit les bases de test par les cibles `test-database` et `e2e-database` d'`app/Makefile` et limite le contrôle des traductions au domaine `messages` (`.castor/qa.php`).
- **Assistants IA** : Mate `v1.0.0-BETA1` (CLI, plus de serveur MCP), extensions Symfony et Monolog, invoqué par `nix develop -c castor mate` depuis tout dossier du dépôt ; skills générés dans `app/.agents/skills/` et `app/.claude/skills/` (`app/composer.lock`, `app/mate/`). Playwright MCP `@playwright/mcp` `0.0.86` par `nix develop -c npx`, profil en mémoire, sorties dans `.playwright-mcp/` ignoré par git (`.mcp.json`, `.gitignore`).
- **Services de dev** : aucun service externe ; SQLite est un fichier local.

## Contraintes & dette de stack connues

- **Symfony beta** : `minimum-stability: beta` à retirer au passage à Symfony 8.2.0 stable (`app/composer.json`).
- **Surcharges en attente de nixpkgs** : source de PHP 8.6.0 (`infra/packages/php.nix`), ICU de `intl` (`infra/packages/php.nix`), binaire de Mago (`infra/packages/mago.nix`), binaire de flarectl (`infra/packages/flarectl.nix`) ; chacune porte la condition de son retrait.
- **Paquets maison** : PHP ZTS et FrankenPHP absents du cache binaire de nixpkgs, recompilés à chaque changement d'extension ou de version (environ 3 minutes pour FrankenPHP en local, environ 8 à 9 minutes en CI sans cache). Le cache Cachix du projet les garde pour la CI et les machines qui lui font confiance (`.tangled/workflows/ci.yml`, `AGENTS.md`).
- **Binaires hors Nix** : Tailwind et `@playwright/mcp` sont téléchargés par leurs outils. Le Chromium de la suite e2e est épinglé par `playwright-browsers.json`, dont `castor prod:hashes` recopie la révision depuis le Playwright installé (`.castor/prod.php`).
- **Hachages à maintenir** : `infra/packages/app.nix` épingle par hachage ce que Composer et l'importmap téléchargent ; après un changement de `app/composer.lock` ou d'`app/importmap.php`, la construction s'arrête sur un hachage périmé, que `castor prod:build` réécrit avant de construire (`AGENTS.md`).
- **Limite de Spindle** : 15 minutes par workflow, hors de portée du dépôt. Après un changement de `flake.nix`, de `flake.lock`, de `infra/packages/` ou des lockfiles de `app/`, la compilation de PHP et de FrankenPHP (environ 9 minutes) peut dépasser le temps : `castor nix:cache` avant de pousser remplit le cache (`AGENTS.md`).
- **Production sans supervision documentée** : monitoring et sauvegarde du volume `/data` _non renseignés_.
- **Mode worker et E2E** : la suite `e2e` passe par le noyau de test, pas par FrankenPHP ; le mode worker n'est vérifié qu'à la main.
- **Nommage** : projet `rssbase`, dossier du dépôt `symfony-atproto`.
- **Dépendance protocole** : les spaces AT Protocol (données privées) ne sont pas garantis disponibles ni outillés en PHP ; le stockage SQLite temporaire en dépend.

## Changelog

- 2026-11-20 — Création — inventaire d'intention (stack cible, non amorcée)
- 2026-11-20 — Éditer — toutes couches — intentions remplacées par les preuves fichier après l'amorçage de la story 001 : versions résolues, runtime natif Nix, image limitée au runtime, UX CSS reporté, Doctrine et Monolog, Mate en CLI, Playwright MCP
- 2026-11-20 — Éditer — outillage — démarrage de Playwright MCP vérifié, dossier de sorties `.playwright-mcp/` ignoré
- 2026-11-20 — Éditer — outillage — Mate invoqué par `castor mate`, `castor start` reconstruit la feuille de style (correctifs de review)
- 2026-11-20 — Éditer — langages — `ext-intl` et `ext-pdo_sqlite` requis par `app/composer.json`, sync post-livraison de la story 001-t-stack-hello-world
- 2026-11-22 — Enrichir — backend, données, ops, outillage — SecurityBundle, client AT Protocol maison sur HttpClient et `web-token/jwt-library`, première entité, sessions sur fichiers, clé du client OAuth, noms d'hôte `rssbase.localhost` et `127.0.0.1`, sync post-livraison de la story 002-f-connexion-atproto
- 2026-11-22 — Enrichir — DevOps — flarectl 0.119.0 en paquet maison pour le DNS Cloudflare de `rssbase.io`, sync post-livraison de la story 003-f-abonnement-flux
- 2026-11-24 — Enrichir — DevOps, ops, données, outillage — CI Spindle en un workflow (QA puis déploiement), caches Composer, Nix et Cachix, déploiement par skopeo, Dokploy et tailnet, image de production, Chromium des tests épinglé par Nix, tâches castor `nix` et `prod` ; entrées « pas de CI », « aucun hébergement », « aucun environnement distant » et « Chromium non épinglé » corrigées
- 2026-11-24 — Enrichir — backend, frontend — `symfony/rate-limiter`, premier Live Component et routes de composants par langue, annuaire et CDN de Bluesky relayés ; versions de Twig et Live Components mises à jour, sync post-livraison de la story 004-f-connexion-guidee
- 2026-11-24 — Éditer — backend, frontend, DevOps — secrets de production dans le coffre de Symfony, extension `sodium`, `SYMFONY_DECRYPTION_SECRET` seule variable secrète de l'image, `DEFAULT_URI` de production, Live Components `v3.8.1` (CVE-2026-133774, CVE-2026-133778)
- 2026-11-24 — Éditer — données, outillage — base propre à la suite `e2e`, fuseau `TZ` de son navigateur, sync post-livraison de la story 004-f-connexion-guidee
- 2026-11-24 — Enrichir — backend, frontend, données, ops, outillage — Messenger et sa file SQLite, Mercure dans FrankenPHP, records écrits dans le PDS par `applyWrites`, client des flux et limite `feed_lookups`, second Live Component, secret `MERCURE_JWT_SECRET`, worker dans l'image, tâche `lexicon:publish` ; `twig/html-extra` `v3.31.1`, sync post-livraison de la story 003-f-abonnement-flux
