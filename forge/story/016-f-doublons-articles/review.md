# Review — Un article qui arrive par plusieurs flux ne s'affiche qu'une fois

> **But** : juger le diff au regard de l'intention — dire si on commite, et ce qui bloque.
> **Registre** : technique
> **Story** : `forge/story/016-f-doublons-articles/`
> **Amont** : `plan.md` + `pitch.md`
> **Diff examiné** : `933d8fb..HEAD` sur `main`, 6 commits, 60 fichiers, +3 418 / −977 lignes

## Synthèse

- **Bloquants restants** : 0 / 1
- **Importants restants** : 0 / 1
- **Mineurs restants** : 1 / 2
- **Statut** : **PRÊT À COMMITER**

Corrigés dans `50e9fb1`, avec quatre tests de régression qui échouaient sans le correctif ; QA verte (996 tests `default`, 26 `e2e`). Prochaine étape : `/forge:sync`, puis `/forge:commit`.

## Bloquants

- [x] **[BUG] Une ligne garde une clé qui ne correspond plus à sa copie quand un flux revient dans l'index avec d'autres catégories** — `app/src/Repository/AccountFeedRows.php:81` — Seuls les flux déjà dans l'index sont re-clés (`recategorize`). Un flux qui entre n'a que `refreshFeeds()`, et `show()` laisse une ligne sans copie montrer son ancien article (`app/src/Repository/ArticleCopy.php:92`). Le flux étant de nouveau suivi, la ligne réapparaît dans les listes. Les actions du lecteur calculent la clé actuelle et ne l'atteignent jamais. Scénario vérifié : Alice suit un canal dans « aggregator », un message relaie un billet ; elle se désabonne puis se réabonne sans catégorie. « Articles » montre le message deux fois, et l'ouvrir laisse un non-lu définitif. Même chemin pour un changement d'adresse qui retire « aggregator » (`AccountFeedRows::moved()`), et pour le retour d'un compte absent 30 jours dont les catégories ont changé. Cela viole la règle 24 (rien ne redevient non lu par un changement de catégorie). Corrigé : `ArticleCopies::refreshFeeds()` re-clé par `rekey()` les lignes dont la copie montrée, de nouveau suivie, a pour le compte une autre clé que la leur (20 ms pour un flux de 8 000 articles). Tests : `ArticleCopiesKeyTest` (réabonnement hors « aggregator », changement d'adresse qui retire la catégorie).

## Importants

- [x] **[BUG] Une arrivée ne rafraîchit pas les lignes existantes des comptes qui sautent l'arriéré du flux, ni des comptes qui le suivent par un mémo d'ancienne adresse** — `app/src/Repository/ArticleCopies.php:43` — `addArrivals` écarte les comptes `skips_backlog = 1` (import, changement d'adresse vers un flux ancien) et ne joint que `account_feed.feed_id = article.feed_id`. Scénario vérifié : Alice suit un site qui relaie un billet, puis importe le blog jamais lu ; la première lecture du blog apporte l'original, mais la ligne reste sur le relais, sans « +1 source », et le compte du blog dans « Abonnements » l'omet. Corrigé : `ArticleCopies::addArrivals()` passe aussi à `show()` les lignes existantes de la clé de chaque arrivée pour ces comptes, sans en créer (2 ms pour 100 arrivées). Tests : `ArticleCopiesTest` (blog importé), `ArticleCopiesIndexTest` (ancienne adresse sous un mémo).

## Mineurs

- [x] **[STYLE] Commentaire qui paraphrase l'appel et le docblock** — `app/src/Repository/FeedRepository.php:243` — « The rows of the read state that show an article of the feeds show another copy, or go. » redit `ArticleCopies::forget()` et le docblock de `eraseForgotten`. Retiré.
- [ ] **[ARCHI] `ReadArticleRepository::connection()` n'existe que pour satisfaire le trait** — `app/src/Repository/ReadArticleRepository.php:126` — l'historique ne pagine pas par `pageOf()`, seul consommateur de `connection()`. Sortir `pageOf()` et sa dépendance du trait commun, ou l'accepter tel quel.

## Points positifs

- **Un invariant plutôt que des attentes au cas par cas** : `KeepsCopies::assertCopiesHold()` compare la table à un calcul à partir de zéro après chaque événement. C'est ce qui a permis de démontrer les deux défauts en quelques lignes.
- **Un seul fragment SQL pour la règle de la copie** (`ArticleCopy`) : listes, comptes, tenue à jour, conversion et sources lisent la même définition.
- **Mesures avant/après sur un banc avec doublons**, qui ont aussi trouvé et corrigé deux lenteurs antérieures des comptes (8,3 s et 1 s).
- **Isolation des comptes** : toutes les requêtes partent du compte de la session ; les sources ne nomment que les abonnements du lecteur ; le lien « Voir sur » n'apparaît que pour une adresse http(s).
- **Conversion réversible et testée** (`ReadStateConversionTest`, sur des tables temporaires homonymes).

## Hors review (à vérifier en environnement réel)

- Durée des deux migrations au démarrage du conteneur de production (22 s sur le banc), et sauvegarde de `/data` avant le déploiement : la seconde supprime trois tables.
