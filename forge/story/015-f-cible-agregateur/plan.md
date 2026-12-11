# Plan technique — Les flux de la catégorie « aggregator » mènent aux articles qu'ils relaient

> **But** : figer le comment technique de la cible des agrégateurs : où la cible se calcule et se garde, comment les articles déjà reçus la gagnent, comment le choix d'un lecteur change ses lignes sans toucher celles des autres, et dans quel ordre le livrer.
> **Registre** : technique
> **Story** : `forge/story/015-f-cible-agregateur/`
> **Amont** : `pitch.md`

## Approche retenue

La cible est une donnée publique de l'article, la même pour tous ses lecteurs, que le worker calcule à la lecture du flux, comme les compteurs des statistiques. Une colonne `article.target_url` garde, pour chaque article dont l'adresse reste sur le site du flux qui l'a lu, ou qui n'a pas d'adresse, le premier lien `a[href]` du contenu donné par le flux qui mène, une fois résolu, vers un autre site par une adresse http ou https. Les liens relatifs se résolvent sur l'adresse de l'entrée, à défaut sur le site du flux, comme `ArticleContent` le fait pour l'affichage. La notion d'« autre site » est celle de la ligne (`LinkedSite`). La cible se calcule pour les articles de tous les flux : un lecteur peut ranger un flux dans « aggregator » à tout moment, et la règle 14 veut que ses articles changent dès l'affichage suivant. `article.url` ne change pas. L'article complet, l'analyse, les rubriques des statistiques et la base des liens relatifs du contenu (`ReadableArticle::base()`) continuent de la lire.

Le choix du lecteur s'applique dans les requêtes des lignes. Un fragment commun de `ReadsArticleLines`, comme `STATE`, ne renvoie `target_url` que si le compte range le flux suivi (`account_feed.feed_id`) dans une catégorie dont la forme pliée est `aggregator`. C'est un `EXISTS` servi par l'index `(account_id, folded, feed_id)` de `account_feed_category`, qui indexe déjà les catégories des abonnements publics comme privés. La ligne porte alors deux adresses : celle de l'entrée et la cible. La ligne, « Original », `/articles/{id}/original` et « Lire l'original » prennent la cible quand elle est là. La page de l'article ajoute « Voir sur {site} », un lien direct vers l'entrée. Rien n'est écrit dans le compte, et un autre lecteur du flux n'en voit rien.

Les articles déjà reçus gagnent leur cible à la prochaine lecture de leur flux. `feed.targets_version` garde la version de la règle avec laquelle les cibles du flux ont été calculées, comparée à une constante de version, comme `AnalysisPrompt::VERSION`. Après chaque lecture, réussie, inchangée ou en échec, une fois finis tous les transferts de son lot (`ReadingResult::catchUp`, appelé après la boucle de `RefreshFeedsHandler` et par `FirstReading`), un flux en retard relit ses articles et leurs contenus dans son fichier (`ArticleBodies`), recalcule les cibles et écrit la version. Pendant la boucle, un long rattrapage compterait dans la durée des transferts encore en cours, qui expireraient. Un article sans contenu n'a pas de ligne dans le fichier ni de cible : le rattrapage le saute. La colonne vaut 0 par défaut : chaque flux est rattrapé à sa première lecture après le déploiement, dans l'heure pour un flux qu'un compte actif suit. Un changement du site du flux, à la lecture, remet sa version à 0. À la lecture d'un document qui a changé, une entrée inchangée reprend la cible gardée (`findKnown`) : seules les entrées nouvelles ou modifiées parsent leur contenu. Les icônes des sites cibles ne sont demandées que pour un flux qu'au moins un compte range dans « aggregator », pour les cibles des entrées de la lecture, comme `findLinkedSiteIcons` le fait pour les adresses. Un article plus ancien montre `/favicon.ico` du site par le relais, comme tout site pas encore cherché.

La question ouverte du pitch se tranche par construction en (a) : la cible d'un article d'une ancienne adresse a été calculée par l'ancien flux, contre le site de l'ancien flux.

### Mécanismes mobilisés

- **`ContentDom::parse()` et `elements('a[href]')`, `WebAddress::resolve()`** : le parcours des liens dans l'ordre du texte et leur résolution, déjà utilisés pour l'affichage du contenu. Le résultat suit le contenu, sans nouveau parseur.
- **`LinkedSite::of()` et `LinkedSite::web()`** : la même définition d'« autre site » que la ligne (`www.` ignoré, http et https seulement). Elle sert aux deux tests de la règle : l'adresse de l'entrée reste-t-elle sur le site du flux, et un lien en sort-il.
- **`EntryRow` et l'upsert de `ArticleRepository::record`** : la ligne d'un article telle qu'une lecture la calcule. La cible y entre comme l'adresse, et sa modification compte dans la condition de mise à jour.
- **`ReadingResult::catchUp`** : à côté d'`apply`, que passe chaque lecture, horaire, « Actualiser », nouvel abonnement ou ouverture d'un flux importé. Ses deux appelants l'appellent après la lecture, qu'elle ait changé, rien changé ou échoué : `RefreshFeedsHandler` après la boucle de son lot, `FirstReading` après son unique lecture. Le rattrapage recalcule tous les articles, y compris ceux que la lecture vient d'écrire.
- **Une constante de version de la règle**, sur le modèle de `AnalysisPrompt::VERSION` : un changement de la règle ne demande qu'un saut de version, et chaque flux se recalcule à sa lecture suivante.
- **Un fragment SQL de `ReadsArticleLines`**, comme `STATE` et `SHELVES` : les cinq requêtes des lignes (articles, flux, catégorie, historique, étagères) et la page de l'article l'ajoutent de la même façon.
- **`CategoryName::fold('aggregator')`** : la forme pliée qui fait de « Aggregator » la même catégorie, sans autre nom accepté.
- **`FindSiteIcon` et `SiteIcons::knows()`** : la recherche d'icône existante, sans doublon, que la lecture d'un flux en « aggregator » déclenche aussi pour ses cibles.
- **Une clé ICU `article.view_on` avec `{site}`** : le libellé « Voir sur t.me » dans les deux langues.

### Alternatives écartées

| Alternative | Pourquoi écartée |
|---|---|
| Cible calculée à l'affichage, depuis les fichiers de contenu | Chaque page et chaque nouveau rendu Live qui affiche des lignes d'agrégateur ouvrirait les fichiers des flux et parserait jusqu'à 50 contenus, alors que les listes ne lisent aucun contenu aujourd'hui. |
| Cible calculée seulement pour les flux rangés en « aggregator » | Les articles reçus avant le classement attendraient une lecture, et la règle 14 veut qu'ils changent dès l'affichage suivant. Le calcul pour tous ne coûte qu'un parse par article nouveau ou modifié. |
| Rattrapage planifié, un message par flux sur le transport `feeds` | Écarté au plan au profit de la lecture suivante : pas de nouveau message ni de nouvelle entrée du planificateur. Le prix est que les anciennes adresses que plus personne ne lit gardent l'adresse de l'entrée. |
| Rattrapage dans la migration (`postUp`, comme `StatisticsRebuild`) | Le conteneur ne démarrerait qu'après le parse de tous les contenus (migrations `--all-or-nothing` au démarrage), et la migration devrait trouver `ARTICLES_DIR` sans les services. |
| Commande `bin/console` à lancer à la main après le déploiement | Une étape manuelle en production qui s'oublie, et qu'il faudrait relancer à chaque changement de la règle. |
| Icônes demandées pour toutes les cibles | Des milliers de requêtes vers des sites qu'aucun lecteur n'affiche, renouvelées tous les 30 jours avec le cache des icônes. |
| Cible gardée par compte, dans une table compte × article | Inutile : la cible est la même pour tous, seule la décision de l'afficher dépend du compte, et l'index des catégories la porte déjà. |

## Modèle de données

Les deux colonnes portent du contenu public des sites, partagé par les lecteurs du flux, jamais une donnée d'un compte. Aucun index : `target_url` n'est jamais filtrée, et `targets_version` se lit sur l'entité `Feed` que la lecture a déjà chargée. La migration est générée par `doctrine:migrations:diff` sur le gestionnaire d'entités de l'application. Son SQL est relu : chaque ajout doit rester un `ALTER TABLE ... ADD COLUMN`, sans copie de la table `article`.

### Modification de `Article`

`app/src/Entity/Article.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `targetUrl` | chaîne (`target_url`, 2048) | oui | adresse absolue http ou https du premier lien du contenu vers un autre site ; null quand l'adresse de l'article mène déjà ailleurs, que son contenu ne cite aucun autre site, ou que son flux n'est pas encore rattrapé. Même longueur maximale que `url` (`WebAddress`). Effacée avec l'article. |

### Modification de `Feed`

`app/src/Entity/Feed.php` :

| Champ | Type | Nullable | Contrainte |
|---|---|---|---|
| `targetsVersion` | petit entier (`targets_version`) | non | défaut 0 ; version de la règle des cibles avec laquelle les articles du flux ont été calculés ; remise à 0 quand une lecture change le site du flux |

## Périmètre

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `app/src/Article/ArticleTarget.php` | La règle et sa version : à partir de l'adresse de l'entrée, de son contenu et du site du flux, le premier lien du contenu vers un autre site, ou null. |
| `app/src/Feed/Refresh/ArticleTargets.php` | Le rattrapage d'un flux en retard : ses articles et leurs contenus relus, leurs cibles écrites par lots, puis la version du flux. |
| `app/src/Repository/ArticleTargetRows.php` | Les adresses des articles d'un flux, lues en flux, et l'écriture des cibles par lots, pour le rattrapage. |
| `app/src/Feed/Icon/LinkedSiteIcons.php` | La demande des icônes des sites liés, adresses et cibles, sortie d'`ArticleRecorder`. |
| `app/src/Migrations/` (nouvelle version) | Ajout de `article.target_url` et de `feed.targets_version`, générés puis relus. |
| `app/tests/Unit/Article/ArticleTargetTest.php` | Les cas de la règle, sur les entrées du canal de l'exemple et des cas limites. |
| `app/tests/Integration/Feed/ArticleTargetsTest.php` | La cible gardée à la lecture, le rattrapage après une lecture changée, inchangée ou en échec, le changement de site, les icônes. |
| `app/tests/Functional/AggregatorTest.php` | Les lignes, « Original », la page de l'article et les cas de catégorie, sur un flux copié du canal de l'exemple. |

### Fichiers à modifier

| Fichier | Modification |
|---|---|
| `app/src/Entity/Article.php` | Ajouter la colonne `target_url`. |
| `app/src/Entity/Feed.php` | Ajouter `targets_version`, sa lecture et son écriture ; `succeeded()` la remet à 0 quand le site du flux change. |
| `app/src/Feed/Refresh/EntryRow.php` | Ajouter la cible de l'entrée : celle que `findKnown` a gardée quand l'adresse et le contenu n'ont pas changé, sinon calculée avec le site du flux. |
| `app/src/Feed/Refresh/ArticleRecorder.php` | Passer le site du flux et les cibles connues à `EntryRow` ; demander les icônes des cibles quand le flux est rangé dans « aggregator » par au moins un compte. |
| `app/src/Feed/Refresh/ReadingResult.php` | Ajouter `catchUp()`, le rattrapage d'un flux en retard, à appeler après la lecture, échec compris, une fois les transferts du lot finis. |
| `app/src/Feed/Refresh/RefreshFeedsHandler.php` | Rattraper les flux lus après la boucle des lectures, puis les enregistrer. |
| `app/src/Subscription/Import/FirstReading.php` | Rattraper le flux d'une ligne d'import après sa lecture. |
| `app/src/Repository/ArticleRepository.php` | `findKnown` renvoie aussi `target_url` ; `record` l'écrit et compte sa modification  ; `findLines` et `findReadable` sélectionnent la cible par le fragment commun. |
| `app/src/Repository/ReadsArticleLines.php` | Ajouter le fragment qui renvoie `target_url` seulement pour un flux suivi que le compte range dans « aggregator », et le passer à `ArticleLine` dans `line()`. |
| `app/src/Repository/UnreadArticleRepository.php` | Sélectionner la cible par le fragment commun dans `findLines`. |
| `app/src/Repository/ShelvedArticleRepository.php` | Sélectionner la cible par le fragment commun dans `findLines`. |
| `app/src/Repository/ReadArticleRepository.php` | Sélectionner la cible par le fragment commun dans `findLines`. |
| `app/src/Repository/AccountFeedCategoryRepository.php` | Ajouter : un flux est-il rangé dans « aggregator » par au moins un compte. |
| `app/src/Article/ArticleBodies.php` | Ajouter la lecture des contenus d'un flux par une seule connexion au fichier, en flux, pour le rattrapage ; `forget()` filtre les fichiers existants au lieu de boucler, pour rester sous le seuil de complexité de Mago. |
| `app/src/Article/LinkedSite.php` | Ajouter `nameOf()`, le nom du site d'une adresse, pour « Voir sur ». |
| `app/src/Article/ArticleLine.php` | Ajouter la cible ; l'adresse montrée est la cible, sinon l'adresse de l'entrée ; `path()`, `origin()` et `linkedSite()` lisent l'adresse montrée ; le nom du site de l'entrée sert à « Voir sur ». `url` reste l'adresse de l'entrée. |
| `app/src/Controller/ArticleController.php` | `/original` redirige vers l'adresse montrée. |
| `app/templates/article/_line.html.twig` | Le lien de l'adresse et le site nommé suivent l'adresse montrée. |
| `app/templates/article/show.html.twig` | « Lire l'original » paraît dès qu'il y a une adresse montrée ; « Voir sur {site} » vers l'adresse de l'entrée quand la cible la remplace et que l'entrée a une adresse. |
| `app/translations/messages+intl-icu.fr.yaml` | Ajouter `article.view_on` : « Voir sur {site} ». |
| `app/translations/messages+intl-icu.en.yaml` | Ajouter `article.view_on` : « View on {site} ». |
| `app/tests/Unit/Article/ArticleLineTest.php` | Ajouter l'adresse montrée, le chemin et le site de la cible, et le nom du site de l'entrée. |
| `AGENTS.md` | Règle du domaine : la catégorie « aggregator », la cible calculée à la lecture pour tous, montrée au seul lecteur qui a la catégorie, et son rattrapage. |
| `forge/glossaire.md` | L'entrée « Catégorie » décrit « aggregator », par `/forge:glossary`. |

## Hors scope

- **Un seul parse du DOM pour `ArticleText` et la cible** : seulement si la mesure de la lecture le demande. La cible ne parse que les entrées nouvelles ou modifiées.
- **Rattrapage des anciennes adresses que plus personne ne lit** (`moved_feed`) : accepté avec le choix du rattrapage à la lecture.
- **Index `(folded, feed_id)` sur `account_feed_category`** : seulement si l'EXPLAIN de la question « flux en aggregator pour au moins un compte » montre un parcours coûteux sur la base représentative.
- **Cible tirée de l'article complet** : l'article complet vient de l'adresse de l'entrée, donc de la page de l'agrégateur (règle 13).
- **Icônes des cibles des articles déjà reçus** : ils montrent `/favicon.ico` du site jusqu'à ce qu'une lecture en demande l'icône.

## Impacts transverses

- **Cloisonnement des données** : la décision se prend dans le SQL de chaque ligne, sur le compte de la requête et le flux qu'il suit. `target_url` est du contenu public partagé. Aucune requête ne montre à un compte la catégorie d'un autre. Le rattrapage n'écrit aucune adresse de site dans les logs (`RedactSiteAddress`), et les spans de Doctrine n'ont pas les paramètres.
- **Déclinaisons / thèmes** : la ligne reprend l'affichage d'un article dont l'adresse mène ailleurs, sur les deux sites, en clair et en sombre, sur écran large et sur téléphone. « Voir sur … » reprend la classe des liens de l'en-tête de la page, cible tactile comprise (`pointer-coarse:min-h-11`).
- **Traduction / i18n** : une clé, `article.view_on`, en français et en anglais. « aggregator » ne se traduit pas : c'est la forme pliée comparée en SQL, la même sur les deux sites.
- **API / exposition externe** : non. Le lexicon ne change pas, rien n'est écrit dans le PDS ni dans la bibliothèque.
- **Droits d'accès** : inchangés. `/original` passe toujours par `findReadable` pour le compte, et l'adresse de la redirection vient de la base, jamais de la requête.
- **Emails / notifications** : non.
- **Migration de données** : deux colonnes ajoutées, sans reprise dans la migration. Le rattrapage se fait à la lecture suivante de chaque flux.
- **Comportement par défaut** : sans la catégorie, le fragment ne renvoie aucune cible et les lignes restent celles d'aujourd'hui. `target_url` se remplit pour tous les flux sans servir.

## Stratégie de test

| Code | Type | Ce qu'on vérifie |
|---|---|---|
| `app/src/Article/ArticleTarget.php` | unit | Premier lien dans l'ordre du texte ; lien relatif « 1.1.1.1 » résolu sur `t.me` et sauté, la cible de la première entrée de l'exemple est `blog.cloudflare.com` ; `www.` du site du flux sauté ; `mailto:`, `javascript:` et `tel:` sautés ; contenu sans autre site → null ; adresse de l'entrée déjà ailleurs → null même si le contenu cite un autre site ; entrée sans adresse → liens résolus sur le site du flux ; hôte international. |
| `app/src/Article/ArticleLine.php` | unit | L'adresse montrée, le chemin et le site nommé de la cible ; le nom du site de l'entrée ; sans cible, la ligne d'aujourd'hui. |
| `ArticleRecorder`, `ReadingResult`, `ArticleTargets` | intégration | Une lecture garde la cible des articles nouveaux et modifiés, et une entrée inchangée garde la sienne ; le rattrapage remplit les articles reçus avant, dont le contenu est dans `ArticleBodies`, et écrit la version, après une lecture changée, inchangée et en échec ; un nouveau site du flux recalcule ; `FindSiteIcon` part pour les cibles d'un flux rangé dans « aggregator » par un compte, pas pour celles d'un autre flux. |
| Requêtes des lignes, du rattrapage et des icônes | intégration (EXPLAIN) | Sur une base représentative, construite comme à la 011 (environ 250 000 articles, un compte qui suit quelques centaines de flux avec des catégories) : l'`EXISTS` passe par `idx_account_feed_category_account_folded`, les plans des cinq requêtes ne changent pas autrement, durée avant et après ; le rattrapage lit par l'index de `feed_id` ; plan de la question des icônes. |
| `/`, `/categories/{name}`, `/feeds/{key}`, `/history`, `/favorites`, `/later`, `/articles/{id}`, `/articles/{id}/original` | functional | Sur un flux copié d'entrées réelles du canal de l'exemple : avec « aggregator », les lignes nomment le site de l'article relayé, et le lien « Original » y mène ; `/original` redirige vers la cible et marque l'article lu ; la page montre « Lire l'original » et « Voir sur t.me » vers l'entrée ; un article sans autre site et un article dont l'adresse mène déjà ailleurs restent inchangés ; un autre compte sans la catégorie voit ses lignes inchangées ; « Aggregator » donne le même résultat, « aggregators » et « Agrégateurs » ne changent rien ; un abonnement privé donne le même résultat ; retirer ou renommer la catégorie remet les lignes ; un article sans adresse gagne « Original » sans « Voir sur » ; « Récupérer l'article complet » demande l'adresse de l'entrée. |

**Hors scope tests** :

- Pas de nouveau test e2e : le clic sur « Original » passe par le même contrôleur Stimulus, déjà couvert par `tests/E2E/ReadStateBrowserTest.php`. Seul le `href` change, et les tests fonctionnels le vérifient.
- L'apparence, en clair, en sombre, sur téléphone et sur les deux sites, se vérifie par des captures à la main.
- Les rubriques, l'analyse et l'article complet lisent `article.url`, que rien ne touche : leurs tests existants servent de filet.
- La durée du rattrapage du plus gros flux se mesure une fois sur la base représentative, sans test.

## Ordre d'exécution

1. [x] **Règle de la cible**
   - Objectif : la cible d'un article à partir de son adresse, de son contenu et du site de son flux, avec sa version.
   - Fichiers : `ArticleTarget`, `ArticleTargetTest`.
   - Vérification : tests unitaires, Mago.
   - Commitable seule : oui.

2. [x] **Cible gardée à la lecture**
   - Objectif : chaque lecture écrit la cible des articles nouveaux et modifiés, et garde celle des entrées inchangées.
   - Fichiers : migration, `Article`, `Feed` (colonne seule), `EntryRow`, `ArticleRecorder`, `ArticleRepository::findKnown` et `::record`, `ArticleTargetsTest` (partie lecture).
   - Vérification : tests d'intégration ; migration en `up`, `down` et `--dry-run` ; SQL relu, deux `ADD COLUMN` sans copie de table ; durée de la migration sur la base représentative.
   - Commitable seule : oui.

3. [x] **Rattrapage à la lecture suivante**
   - Objectif : un flux en retard gagne les cibles de tous ses articles après sa première lecture, réussie ou non, et un changement de site le remet en retard.
   - Fichiers : `ArticleTargets`, `ArticleTargetRows`, `ArticleBodies`, `Feed` (version et remise à 0), `ReadingResult`, `RefreshFeedsHandler`, `FirstReading`, `ArticleTargetsTest`.
   - Vérification : tests d'intégration ; durée du rattrapage du plus gros flux de la base représentative consignée ; EXPLAIN de ses requêtes.
   - Commitable seule : oui.

4. [x] **Icônes des cibles**
   - Objectif : la lecture d'un flux rangé dans « aggregator » par au moins un compte demande l'icône de chaque site cible inconnu.
   - Fichiers : `AccountFeedCategoryRepository`, `LinkedSiteIcons`, `ArticleRecorder`, `ArticleTargetsTest`.
   - Vérification : tests d'intégration ; EXPLAIN de la question sur la base représentative.
   - Commitable seule : oui.

5. [x] **Lignes et page de l'article**
   - Objectif : le lecteur qui a la catégorie voit le site de l'article relayé, « Original » l'ouvre et le marque lu, et la page garde « Voir sur … ».
   - Fichiers : `ReadsArticleLines`, `ArticleRepository`, `UnreadArticleRepository`, `ShelvedArticleRepository`, `ReadArticleRepository`, `ArticleLine`, `ArticleController`, `_line.html.twig`, `show.html.twig`, traductions, `ArticleLineTest`, `AggregatorTest`.
   - Vérification : tests unitaires et fonctionnels ; EXPLAIN des cinq requêtes avant et après sur la base représentative ; captures des deux sites, en clair et en sombre, sur écran large et à 390 points.
   - Commitable seule : oui.

6. [x] **Documentation et QA finale**
   - Objectif : la règle du domaine et le glossaire à jour, la QA complète verte.
   - Fichiers : `AGENTS.md`, `forge/glossaire.md` par `/forge:glossary`, `app/igor-baseline.json` si Igor relève un état gardé justifié.
   - Vérification : `nix develop -c castor qa`, puis `castor qa --coverage-since=main`.
   - Commitable seule : oui.

## Critères de sortie

- [x] Une lecture écrit `article.target_url` pour les articles nouveaux et modifiés dont l'adresse reste sur le site du flux ou manque, et null pour les autres.
- [x] Après la première lecture d'un flux qui suit le déploiement, réussie, inchangée ou en échec, chacun de ses articles a sa cible et `feed.targets_version` vaut la version de la règle.
- [x] Les cinq requêtes des lignes et la page de l'article ne renvoient la cible qu'à un compte qui range le flux suivi dans une catégorie de forme pliée `aggregator` (tests fonctionnels).
- [x] `article.url` n'est réécrite par aucun chemin de la cible, et les tests existants de l'article complet, de l'analyse et des statistiques restent verts.
- [x] EXPLAIN avant et après des cinq requêtes des lignes, du rattrapage et de la question des icônes consignés, sur la base représentative.
- [x] La migration passe en `up`, `down` et `--dry-run`, avec deux `ADD COLUMN` sans copie de table.
- [x] `nix develop -c castor qa` vert : Mago, symfony-lsp, `lint:*`, traductions, Igor, suites `default` et `e2e`.
- [x] Captures d'une ligne et de la page d'un article d'agrégateur, sur les deux sites, dans le thème sombre, le seul du site de lecture, sur écran large et sur téléphone.

## Risques et mitigations

| Risque | Probabilité | Mitigation |
|---|---|---|
| Le rattrapage d'un gros flux allonge une fois une lecture qu'un lecteur attend (« Actualiser », nouvel abonnement) | moyenne | Une fois par flux, et la plupart des flux sont rattrapés par les lectures horaires. Lecture des contenus en flux, par une seule connexion, et écritures par lots. Mesuré : 0,5 à 0,9 s pour un flux de 8 000 articles. Le rattrapage tourne après les transferts du lot, pour ne pas les faire expirer. |
| Le parse de la cible alourdit chaque lecture | faible | Seules les entrées nouvelles ou modifiées parsent leur contenu ; une entrée inchangée reprend la cible gardée. |
| Doctrine recopie la table `article` pour ajouter la colonne, et le démarrage du conteneur s'allonge | faible | SQL de la migration relu, deux `ADD COLUMN` ; mesuré : environ 0,2 s sur 247 600 articles. |
| L'`EXISTS` de chaque ligne ralentit les listes | faible | L'index `(account_id, folded, feed_id)` couvre la sous-requête ; l'EXPLAIN montre une recherche par ligne dans cet index, sans autre changement de plan ; écart de durée dans le bruit, de −0,2 à +0,4 ms par page, sur 247 600 articles. |
| La question « flux en aggregator pour au moins un compte » parcourt `account_feed_category` à chaque lecture | faible | L'index existant sur `feed_id` (`IDX_B9BFB2D551A5BC03`) sert, d'après l'EXPLAIN : aucun index ajouté. |
| Une cible mène vers un site malveillant | faible | Même confiance que l'adresse de l'entrée, que le flux choisit déjà : http et https seulement, redirection depuis la base et jamais depuis la requête, lien en `rel="noopener noreferrer"`. |
| Les articles d'une ancienne adresse que plus personne ne lit, reçus avant le déploiement, gardent l'adresse de l'entrée | certaine | Accepté avec le rattrapage à la lecture ; ne touche qu'un agrégateur dont l'adresse a changé avant le déploiement. |
| Le pitch n'est plus exact sur deux points | certaine | Réaligné : un article sans adresse cherche aussi sa cible (règle 4), sans « Voir sur » (règle 11), et la question de l'ancienne adresse est tranchée en (a). |

## Questions ouvertes

Aucune : la question du pitch sur les articles d'une ancienne adresse est tranchée en (a) au §Approche retenue.
