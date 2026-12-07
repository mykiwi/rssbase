# Report — Voir à quel rythme un flux publie et dans quelles rubriques

> **But** : consigner ce qui n'a pas d'autre place après la livraison : écarts et où ils sont réalignés, non-livré, dette, leçons.
> **Registre** : factuel
> **Story** : `forge/story/011-f-statistiques-flux/`
> **Amont** : `pitch.md`, `plan.md`, `review.md`

## Synthèse

- **Écarts** : 10 — 8 réalignés dans `plan.md`/`pitch.md`, 2 laissés tels quels.
- **Critères** : 13 / 14 atteints, cochés dans `pitch.md` ; 7 / 8 critères de sortie cochés dans `plan.md`.
- **Non livré** : 2 vérifications (toucher et lecteur d'écran réel sur le calendrier, date du premier article d'une rubrique égale au recalcul).
- **Dette** : 2 items, dont 0 critique.

Le livré suit le plan, avec des classes de plus imposées par les seuils de Mago et des règles précisées par la review (dates d'avant 1991, segments datés). L'arbre d'un agrégateur reste à borner.

## Écarts avec le plan

### Écarts volontaires

| Prévu | Réalisé | Raison | Réaligné dans |
|---|---|---|---|
| `feed` en ManyToOne dans `FeedDay` et `FeedSection` | colonne `feed_id` simple | la clé étrangère ajoutait un index que l'index unique couvre déjà (implem) | `plan.md` §Modèle de données |
| `ArticleRecorder` relève les adresses changées | il passe les lignes de `findKnown()` à `record()`, `FeedStatisticsRepository::moveAddresses` compare | complexité cyclomatique d'`ArticleRecorder` au-delà du seuil de Mago (implem) | `plan.md` §Périmètre |
| un template pour le bloc | composant + partiels `feeds/_activity_calendar`, `_sections`, `_section` ; cases stylées par `app.css` | poids : 380 octets par case, bloc de 158 Ko ramené à 65 Ko (4,9 Ko compressés) (implem) | `plan.md` §Périmètre |
| bloc sans `before` ni `after` | bloc sur la page des articles les plus récents (`page.newer` nul) | « Plus récents » ramenait à la première page sans le bloc (review [BUG]) | `pitch.md` §Règles métier 1, `plan.md` §Périmètre |
| jours en UTC « comme les dates exactes du site » | UTC dit dans le texte du calendrier ; les dates exactes suivent le fuseau du navigateur | question ouverte du plan | `pitch.md` §Règles métier 4 |
| toutes les dates comptent | les jours d'avant le 1er janvier 1991 ne comptent ni dans la moyenne, ni le calendrier, ni les années | date nulle de Hugo et epoch Unix (review [BUG], plancher choisi par l'utilisateur) | `pitch.md` §Règles métier 4 |
| arrêt au segment fait seulement de chiffres | arrêt aussi au segment de chiffres avec tirets, points ou soulignés | `/news/2026-12-07/` devenait une rubrique (review [BUG]) | `pitch.md` §Règles métier 17 |
| un site se déplie sur ses rubriques | un site sans rubrique ne se déplie pas | une seule ligne « Sans rubrique » sous le site (captures) | `pitch.md` §Règles métier 23 |
| années précédentes du flux | années qui ont des articles | une date aberrante n'ajoute qu'une année (implem) | — |
| ouverture du calendrier sur les semaines récentes | par `dir="rtl"` sur le défileur, sans JavaScript | non tracée | — |

### Non implémenté

| Élément prévu | Raison | Action requise |
|---|---|---|
| Critère « un jour donne sa date au toucher et au lecteur d'écran » | libellés et clavier testés ; toucher et essai réel au lecteur d'écran non faits | essai manuel (VoiceOver, NVDA, téléphone) |
| Critère de sortie « compteurs égaux au recalcul, y compris après un changement d'adresse » | les nombres sont égaux ; la date du premier article d'une rubrique ne recule pas quand un article part, risque accepté par le plan | aucune, documenté dans `StatisticsRebuild` |

### Ajouts non prévus

| Élément ajouté | Raison | Réaligné dans |
|---|---|---|
| `SectionCounts`, `ActivityLevels`, `CalendarDay`, `Section` | partage entre remplissage et écriture ; seuils de méthodes et de paramètres de Mago | `plan.md` §Périmètre |
| `FeedStatisticsComponentTest`, `Unit/Feed/FeedStatisticsTest` | seuil de méthodes par classe de Mago | `plan.md` §Périmètre |
| Garde de `postUp()` quand `feed_section` manque | `--dry-run` appelle `postUp()` sans créer les tables (review [MIGRATION]) | — |

## Dette technique identifiée

1. **[PERF] L'arbre d'un agrégateur rend une ligne par site, des milliers en un an** — `app/src/Feed/Statistics/SectionTree.php:55` — `ln.ht` lie 18 sites différents en 20 entrées et 31 heures ; laissé en l'état par décision de l'utilisateur. Piste : les 20 premiers sites, puis « N autres sites ».
2. **Essai réel de la grille** — au toucher et au lecteur d'écran, et durée de la migration au démarrage de l'image de production sur la vraie base.

## Leçons apprises

- **Une date dans un `plural` ICU suit le fuseau de `TZ`** : PHP intl écrit une date de premier niveau dans le fuseau de l'objet, mais une date d'un `plural` dans le fuseau par défaut d'ICU. Garder les dates hors des `plural`.
- **ICU arrondit à l'entier pair** : 0,05 s'écrit 0,0 et 0,5 % s'écrit 0 %. Arrondir en Twig avant ICU quand un seuil décide du libellé.
- **Les Live Components réappliquent les attributs posés par JavaScript** (`ExternalMutationTracker`) : un élément dont le contenu change avec une action doit changer d'`id`.
- **Un `bin/phpunit` sans `TEST_TOKEN` écrit dans `var/data_test.db`** : make croit alors la base à jour malgré une nouvelle migration.
- **Les variantes de groupe de Tailwind suivent tout ancêtre ouvert** : un chevron de `<details>` imbriqué se cible par `[[open]>summary>&]`.
