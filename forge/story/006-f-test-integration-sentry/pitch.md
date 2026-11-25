# Vérifier depuis l'administration que les erreurs de production arrivent dans Sentry, avec leur version

> **But** : figer l'intention de la page d'administration qui déclenche des erreurs de test, et de la version jointe à chaque erreur envoyée à Sentry.
> **Registre** : fonctionnel
> **Story** : `forge/story/006-f-test-integration-sentry/`
> **Amont** : aucun

Un administrateur ouvre `/admin/sentry`, voit si Sentry est actif et quelle version de RssBase il reçoit, puis déclenche à la demande une exception, un échec dans le traitement en arrière-plan ou une erreur journalisée, pour constater qu'ils arrivent dans Sentry. Chaque erreur de production porte désormais la version déployée, et les erreurs journalisées y arrivent aussi.

## Contexte

La production envoie ses erreurs à Sentry depuis le 2026-11-25. Rien ne permet pourtant de vérifier que la chaîne fonctionne : il faudrait attendre une vraie panne pour savoir si elle arrive, et on l'apprendrait au moment où on en a besoin. Une erreur reçue ne dit pas non plus de quel déploiement elle vient : on ne sait pas si elle a été corrigée par une livraison suivante ou si elle tient toujours.

Deux trous de plus. Les erreurs que RssBase journalise sans planter, comme un import de Skyreader resté partiel, n'arrivent pas dans Sentry : elles ne restent que dans les journaux du serveur, que personne ne lit sans raison. Et les traitements en arrière-plan (lectures de flux, import), où une panne passe le plus inaperçue, n'ont jamais été vérifiés de bout en bout.

## Alignement vision

- **Problème adressé** : aucun directement. C'est un outil d'exploitation : il protège la lecture quotidienne, dont dépend tout le reste, en faisant remonter ses pannes avant qu'un lecteur reparte vers son ancien lecteur.
- **Audience servie** : l'opérateur de RssBase, administrateur de la production. Les lecteurs ne voient rien.
- **Principes respectés** : le principe 1 n'est pas touché. Les erreurs envoyées sont des traces d'exploitation, comme les journaux, et ne portent ni compte ni adresse IP. Les erreurs de test portent un texte qui les désigne comme telles et aucune donnée du compte de l'administrateur.
- **Hypothèse testée** : aucune.
- **Impact North Star** : neutre.

## Utilisateurs concernés

- **Administrateur** (compte dont le DID figure dans la liste des administrateurs de la production) : nouvelle page `/admin/sentry`, et la version de chaque erreur dans Sentry.
- **Lecteur connecté ou visiteur** : aucun changement perçu ; la page lui est refusée.

## User Stories

- En tant qu'**administrateur**, je veux voir sur une page si Sentry est actif et quelle version il reçoit, afin de savoir d'un coup d'œil si la production est suivie et ce qu'elle exécute.
- En tant qu'**administrateur**, je veux déclencher une exception qui donne la page d'erreur, afin de vérifier qu'une erreur d'une page arrive dans Sentry.
- En tant qu'**administrateur**, je veux faire échouer un traitement en arrière-plan, afin de vérifier que les pannes des lectures de flux et de l'import arriveraient dans Sentry.
- En tant qu'**administrateur**, je veux journaliser une erreur de test, afin de vérifier que les erreurs qui ne plantent pas arrivent aussi dans Sentry.
- En tant qu'**administrateur**, je veux lire la version de RssBase sur chaque erreur reçue, afin de savoir de quel déploiement elle vient.
- En tant que **lecteur** ou **visiteur**, je ne veux pas pouvoir ouvrir cette page ni déclencher ces erreurs.

## Règles métier

1. La page et ses trois déclenchements sont réservés aux administrateurs, les mêmes que pour le tableau de bord des traitements en arrière-plan. Tout autre compte, ou un visiteur, est refusé.
2. La page indique si Sentry est actif, c'est-à-dire si sa clé de production est posée, et la version que RssBase lui envoie.
3. La version est l'identifiant court du commit déployé, le même que l'étiquette de l'image de production. RssBase n'a pas encore de numéro de version.
4. Toute erreur envoyée à Sentry par la production porte cette version, qu'elle vienne d'une page ou d'un traitement en arrière-plan.
5. Chaque déclenchement se fait par un bouton. Ouvrir, recharger ou précharger la page ne déclenche rien.
6. L'exception donne la page d'erreur habituelle du site, comme une vraie panne.
7. L'échec en arrière-plan produit un seul événement : le traitement de test n'est pas rejoué. L'administrateur revient sur la page avec un message disant que le traitement a été envoyé ; l'erreur arrive quand le traitement en arrière-plan le prend.
8. L'erreur journalisée revient sur la page avec un message qui confirme qu'elle a été journalisée.
9. En production, toute entrée de journal de niveau erreur ou plus grave part vers Sentry. Les avertissements restent dans les journaux seulement, sinon chaque flux d'un site tiers qui ne répond pas ferait une alerte.
10. Les trois erreurs de test portent un texte qui dit qu'elles sont des tests lancés depuis `/admin/sentry`, et aucune donnée du compte de l'administrateur.
11. Quand Sentry n'est pas actif, la page le dit ; les déclenchements restent possibles et ne produisent que la page d'erreur ou les messages, sans événement envoyé.

## Critères d'acceptation

- [x] Un administrateur ouvre `/admin/sentry` et y lit si Sentry est actif et la version envoyée.
- [x] Un lecteur connecté qui n'est pas administrateur, ou un visiteur, est refusé sur `/admin/sentry` et sur ses trois déclenchements.
- [x] Le bouton « exception » affiche la page d'erreur du site et un événement de test arrive dans Sentry.
- [x] Le bouton « traitement en arrière-plan » ramène sur la page avec un message, et un seul événement de test arrive dans Sentry une fois le traitement pris.
- [x] Le bouton « erreur journalisée » ramène sur la page avec un message, et un événement de test arrive dans Sentry.
- [x] Chaque événement reçu dans Sentry porte l'identifiant court du commit déployé.
- [x] Une erreur journalisée par la production en dehors de la page, de niveau erreur, arrive dans Sentry ; un avertissement n'y arrive pas.
- [x] Ouvrir ou recharger `/admin/sentry` n'envoie aucun événement.
- [x] Les événements de test ne portent ni l'identité ni l'adresse IP de l'administrateur.
- [x] Les libellés de la page existent en français et en anglais.

## Hors scope

- **Lien vers la page dans l'interface** : comme `/admin/messenger`, la page s'atteint par son adresse ; un menu d'administration est un autre sujet.
- **Numéro de version sémantique** (vX.Y.Z) : RssBase n'a pas de releases ; le commit suffit à relier une erreur à un déploiement.
- **Avertissements dans Sentry** : ils restent dans les journaux (règle 9).
- **Affichage de l'identifiant de l'événement Sentry** sur la page : le texte de test suffit à retrouver l'événement.
- **Suivi des performances et traces** : désactivé, la story ne touche qu'aux erreurs.
- **Erreur de commande console et erreur PHP** : captées par l'intégration, pas déclenchables depuis la page.
- **Version affichée aux lecteurs** (pied de page) : sans besoin exprimé.

## Impacts transverses

- **Traduction / langues** : oui, les libellés de la page et ses messages, en français et en anglais.
- **Droits d'accès** : inchangés, la page reprend la règle des administrateurs existante.
- **Cloisonnement des données** : non, la page ne montre aucune donnée de compte.
- **Apparence / déclinaisons** : non.
- **Exposition à des tiers** : oui, Sentry reçoit en plus les erreurs journalisées de la production et la version ; sans compte ni adresse IP (règle 10, principe 1). Il ne reçoit plus les réponses du site à un visiteur (adresse inconnue, accès refusé, connexion demandée), ni l'adresse complète d'une page, le contenu d'un formulaire ou les données internes d'une erreur.
- **Emails / notifications** : non, les alertes éventuelles relèvent de la configuration de Sentry.
- **Données existantes** : non.
- **Comportement par défaut** : hors production, ou tant que la clé de Sentry n'est pas posée, rien n'est envoyé ; la page le dit.

## Questions ouvertes

_(aucune)_

---

## Annexe — Pistes pour le plan

- La version : `flake.nix:33` calcule déjà `self.shortRev or self.dirtyShortRev` pour le tag de l'image ; la passer à l'application au build (`infra/packages/app.nix`) ou dans l'environnement de l'image (`infra/packages/docker-image-prod.nix`), puis à l'option `release` de `sentry.yaml`. Hors Nix (dev, Docker de dev), une valeur de repli.
- Les erreurs journalisées : le handler Monolog du bundle Sentry, au niveau `error`, à côté du `fingers_crossed` de `config/packages/monolog.yaml` (prod), à vérifier qu'il ne double pas les exceptions déjà captées par l'`ErrorListener`.
- L'échec en arrière-plan : un message de test routé sur un transport à `max_retries: 0` (`config/packages/messenger.yaml`), dont le handler lève une exception ; l'événement part par le `MessengerListener` du bundle.
- L'accès : `#[IsGranted(AdminVoter::ADMIN)]`, comme `src/Controller/MessengerMonitorController.php` ; les boutons en formulaires POST avec jeton CSRF.
- « Sentry actif » : le client du hub a un DSN (`HubInterface::getClient()?->getOptions()->getDsn()`), le bundle n'étant chargé qu'en prod.
