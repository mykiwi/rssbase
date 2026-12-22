# Report — Le champ des catégories suggère où ranger un flux, d'après ses articles et les catégories du lecteur

> **But** : ce que la story n'a pas livré, et ce qui n'a pas trouvé d'autre place.
> **Story** : `forge/story/020-f-categories-suggerees/`
> **Amont** : `pitch.md` · `plan.md`

## Non livré

| Élément prévu | Raison | Suite |
|---|---|---|
| Critère de sortie : sur les 20 premières recherches en production, `category.suggestion.delay` sous 30 s au p95 et `failed` sous 5 % | Non mesuré : ne se mesure qu'après la mise en production | Lire les deux métriques dans Sentry, puis cocher le critère du plan |
| Critère d'acceptation : un lecteur d'écran annonce le début de la recherche, puis le nombre de suggestions ou l'échec | Livré et testé jusqu'au texte de la région d'état, pas vérifié avec un vrai lecteur d'écran | Essai avec VoiceOver ou NVDA, puis cocher le critère du pitch |

## Dette

Dans `forge/product-backlog.md`, section « Dette ».

## Leçons

- **playwright-php déclare `allTextContents()` et `allInnerTexts()`, mais son serveur ne les connaît pas (« Unknown action ») : boucler sur `nth()` et `textContent()`** — en écrivant un test de navigateur qui lit les textes d'une liste → règle sur `app/tests/E2E/**/*.php`
