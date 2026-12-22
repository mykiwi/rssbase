# Le champ des catégories suggère où ranger un flux, d'après ses articles et les catégories du lecteur

> **But** : figer quand « Modifier l'abonnement » suggère des catégories pour un flux, lesquelles, ce qui part chez Google pour les trouver, et la liste qui les montre avec les catégories du lecteur.
> **Story** : `forge/story/020-f-categories-suggerees/`
> **Amont** : aucun
> **Statut** : livrée

## Contexte

Ranger un flux demande de se rappeler ses propres catégories et de décider où va le nouveau venu. Le champ des catégories propose déjà tous les noms que le lecteur utilise, mais sans dire lesquels conviennent à ce flux : avec une longue liste, le lecteur relit tout, crée un doublon proche (« Dev » à côté de « Développement »), ou laisse le flux sans catégorie.

Un modèle de langue lit déjà les articles de certains flux pour RssBase. Il peut lire les derniers titres d'un flux, les comparer aux catégories du lecteur, et en suggérer quelques-unes au moment où celui-ci s'apprête à en taper une. Le lecteur garde la main : une suggestion n'est rangée nulle part tant qu'il ne l'a pas choisie et enregistrée.

Les suggestions s'ouvrent d'abord aux administrateurs, le temps de juger leur qualité. La liste qui les accueille remplace celle du navigateur pour tous les lecteurs : elle dit combien de flux porte chaque catégorie, se filtre et se parcourt au clavier.

## Règles métier

**Qui et quand**

1. Seul un administrateur voit les suggestions de l'IA, signalées par le badge « Administration » comme l'analyse des articles. Les autres lecteurs ont la même liste de catégories (règles 23 à 28), sans ces suggestions, et rien n'est envoyé.
2. La recherche démarre quand le lecteur entre dans le champ des catégories, au clic ou au clavier. Ouvrir l'écran sans entrer dans le champ n'envoie rien.
3. Des suggestions déjà trouvées pour ce lecteur et ce flux s'affichent aussitôt, sans nouvel envoi. Elles servent 30 jours ; ensuite, la prochaine entrée dans le champ relance la recherche.
4. Aucune recherche ne démarre quand l'abonnement a déjà 10 catégories, quand RssBase n'a encore aucun article du flux, ou quand le modèle n'est pas configuré ou est arrêté. La liste s'ouvre alors sans suggestions de l'IA.
5. La recherche porte sur le flux suivi, pas sur une adresse tapée dans l'écran et pas encore enregistrée. Elle ne dépend pas de l'analyse des articles : elle marche que l'analyse du flux soit activée ou non, et ne l'active pas.

**L'attente**

6. Pendant la recherche, une barre de progression s'affiche en tête de la liste, avec le texte « Recherche de suggestions… ». Elle n'annonce ni pourcentage ni durée, que RssBase ne connaît pas.
7. La recherche ne bloque rien : le lecteur peut taper, ajouter ou retirer une catégorie, enregistrer ou quitter l'écran. L'arrivée des suggestions ne change ni le texte tapé, ni les catégories cochées, ni la position du curseur, et ne déplace aucune ligne de la liste.
8. Sans réponse au bout de 30 secondes, ou si le modèle échoue, « Suggestions indisponibles pour l'instant » remplace la barre. La recherche n'est pas relancée sur le même affichage : rouvrir l'écran puis entrer dans le champ en relance une.
9. Quand le modèle ne trouve rien qui convienne, « Aucune suggestion pour ce flux » remplace la barre. Ce résultat est gardé comme les autres (règle 3).

**Les suggestions**

10. RssBase affiche 3 suggestions au plus, à la place de la barre. Une catégorie déjà posée sur l'abonnement n'est jamais suggérée.
11. Les catégories que le lecteur utilise déjà passent d'abord. Un nom nouveau n'est suggéré que si aucune des siennes ne convient, et porte la mention « Nouvelle ». Une catégorie à lui qui convient mais que l'abonnement a déjà compte comme convenant : aucun nom nouveau n'est alors suggéré. Un lecteur sans catégorie peut donc recevoir jusqu'à 3 noms nouveaux.
12. RssBase compare chaque nom suggéré à toutes les catégories du lecteur, privées comprises, la casse ignorée. Un nom qu'il utilise déjà s'affiche avec son écriture à lui, sans « Nouvelle », même si le modèle ne connaissait pas cette catégorie.
13. Un nom nouveau est écrit dans la langue des catégories du lecteur, à défaut dans celle du site (français ou anglais). Il respecte la limite de 64 caractères.
14. « aggregator » n'est suggérée qu'à un lecteur qui l'utilise déjà, jamais comme nom nouveau, parce qu'elle change la façon dont le flux se lit.
15. Les suggestions de l'IA sont dans la liste du champ, en tête, visibles dès l'ouverture sans rien taper. L'intitulé « Suggestions de l'IA » et un signe sur chaque ligne les distinguent des catégories du lecteur, qui suivent sous « Vos catégories ». Une catégorie suggérée garde aussi sa place dans « Vos catégories ».
16. Choisir une suggestion l'ajoute aux catégories de l'abonnement comme si le lecteur l'avait tapée, et la retire des suggestions. Rien n'est enregistré avant « Enregistrer ». La limite de 10 catégories reste valable.

**Ce qui part chez Google**

17. RssBase envoie le titre du flux, l'adresse de son site, les titres de ses derniers articles, les noms des catégories publiques du lecteur et ceux des catégories de l'abonnement modifié. Une catégorie est publique quand au moins un abonnement public la porte.
18. Une catégorie que seuls d'autres abonnements privés portent ne part jamais. Le modèle ne la connaît pas : elle n'est suggérée que s'il propose de lui-même le même nom (règle 12).
19. L'envoi ne contient rien qui désigne le lecteur : ni son handle, ni l'identifiant de son compte, ni la visibilité de l'abonnement.
20. Une phrase sous le champ le dit avant toute recherche : entrer dans ce champ envoie à Google le titre, le site et les derniers titres du flux, avec les noms des catégories publiques du lecteur et de celles de cet abonnement.

**Ce que RssBase garde**

21. Les suggestions gardées ne sont visibles que du lecteur. Elles s'effacent au bout de 30 jours, et dès qu'il se désabonne du flux.
22. Le suivi des appels au modèle, dans l'administration, ne montre ni quel lecteur a demandé une suggestion, ni les noms de ses catégories.

**La liste des catégories, pour tous les lecteurs**

23. Entrer dans le champ ouvre sous lui la liste des catégories du lecteur, par ordre alphabétique, chacune avec son nombre de flux. Elle remplace celle du navigateur. Sans catégorie ni suggestion de l'IA à montrer, elle ne s'ouvre qu'à la saisie.
24. Une catégorie déjà posée sur l'abonnement n'y figure pas. La décocher la remet dans la liste.
25. Taper filtre toute la liste, suggestions de l'IA comprises, sans tenir compte de la casse ni des accents.
26. Quand le nom tapé n'est pas une catégorie du lecteur, une dernière ligne propose « Créer « {nom} » ».
27. Choisir une ligne ajoute la catégorie, vide le champ et laisse la liste ouverte, pour en ajouter plusieurs. À 10 catégories, la liste dit que la limite est atteinte et n'ajoute plus rien.
28. Les flèches parcourent la liste, Entrée choisit la ligne ou ajoute le nom tapé, Échap et la sortie du champ ferment la liste. Sans JavaScript, le champ reste celui d'aujourd'hui.

## Critères d'acceptation

- [x] Un administrateur qui clique dans le champ des catégories d'un flux jamais cherché voit la liste s'ouvrir avec une barre de progression en tête, puis 3 suggestions au plus à sa place, sans rien taper.
- [x] Entrer dans le champ au clavier produit le même résultat que le clic.
- [x] Ouvrir « Modifier l'abonnement » et l'enregistrer sans entrer dans le champ des catégories ne lance aucune recherche.
- [x] En rouvrant l'écran du même flux, les suggestions s'affichent dès l'entrée dans le champ, sans barre de progression.
- [x] Pour un flux qui correspond à une catégorie publique du lecteur, cette catégorie est suggérée sans la mention « Nouvelle ».
- [x] Pour un flux qui ne correspond à aucune catégorie du lecteur, un nom nouveau est suggéré avec la mention « Nouvelle ».
- [x] Un nom que le lecteur n'utilise que sur des abonnements privés, proposé par le modèle, s'affiche sans « Nouvelle ».
- [x] Une catégorie déjà posée sur l'abonnement n'apparaît pas dans les suggestions.
- [x] Choisir une suggestion l'ajoute aux catégories de l'écran ; quitter sans enregistrer laisse l'abonnement inchangé, « Enregistrer » la garde.
- [x] Taper une catégorie et l'enregistrer reste possible pendant la recherche, et le texte en cours de saisie ne bouge pas quand les suggestions arrivent.
- [x] Quand le modèle ne répond pas, « Suggestions indisponibles pour l'instant » s'affiche au bout de 30 secondes au plus, et le champ marche comme avant.
- [x] Le contenu envoyé au modèle ne contient ni le handle ni l'identifiant du lecteur, ni une catégorie portée seulement par d'autres abonnements privés.
- [x] La phrase sur l'envoi à Google est visible avant d'entrer dans le champ.
- [x] Un lecteur qui n'est pas administrateur a la liste de ses catégories, sans la phrase, la barre ni les suggestions de l'IA.
- [x] Se désabonner puis se réabonner au flux relance une recherche à la prochaine entrée dans le champ.
- [ ] Un lecteur d'écran annonce le début de la recherche, puis le nombre de suggestions ou l'échec, sans quitter le champ.
- [x] La liste montre les catégories du lecteur avec leur nombre de flux, sans celles déjà posées sur l'abonnement.
- [x] Taper « ecole » laisse « École » dans la liste, et un nom inconnu propose « Créer ».
- [x] Deux catégories s'ajoutent de suite sans rouvrir la liste, à la souris comme au clavier.
- [x] Avec 10 catégories, la liste dit que la limite est atteinte et n'en ajoute pas une onzième.
- [x] L'arrivée des suggestions ne déplace pas les lignes de « Vos catégories ».
- [x] Les textes existent en français et en anglais.

## Impacts transverses

- **Exposition à des tiers** : les noms de catégories d'un lecteur partent chez Google pour la première fois ; jusqu'ici, seul le contenu public des sites y partait. L'offre gratuite de Google l'autorise à utiliser ce qu'il reçoit pour améliorer ses produits. Les catégories publiques sont déjà lisibles par tous ; celles d'un abonnement privé ne partent que lorsque le lecteur modifie cet abonnement.
- **Droits d'accès** : réservé aux administrateurs au lancement (règle 1).
- **Cloisonnement des données** : les suggestions dépendent des catégories du lecteur, donc elles ne se partagent pas entre les lecteurs d'un même flux.
- **Donnée non captive** : les suggestions gardées sont temporaires et se retrouvent par une nouvelle recherche. Elles ne demandent ni export ni migration. Les catégories choisies vivent dans le compte du lecteur, comme aujourd'hui.
- **Comportement par défaut** : tous les lecteurs gagnent la nouvelle liste dans « Modifier l'abonnement ». Les suggestions de l'IA restent réservées aux administrateurs.
- **Traduction / langues** : la phrase sur l'envoi, les intitulés, « Nouvelle », « Créer », le nombre de flux et les messages, sur les deux sites. Le glossaire gagne une entrée « Suggestions de l'IA », et l'entrée « Catégorie » décrit la liste.
- **Apparence / déclinaisons** : la liste, la barre et les suggestions sur téléphone, clavier ouvert, et sur écran large, dans les thèmes clair et sombre. La mention « Nouvelle » se lit sans la couleur, et la barre respecte le réglage qui réduit les animations.
- **Analyse des articles** : les suggestions passent par le même modèle et le même quota. Une recherche peut attendre le tour d'une analyse, et retarde d'autant la suivante.

## Hors scope

- **Ouverture à tous les lecteurs** : à décider une fois la qualité jugée. Elle demandera une limite de recherches par compte.
- **Suggestions ailleurs que dans « Modifier l'abonnement »** : ni à l'abonnement, ni à la revue d'un import OPML, ni en lot pour les flux sans catégorie.
- **Même liste ailleurs** : le champ de « Modifier la catégorie » et la revue d'un import gardent leur forme.
- **Rangement automatique** : aucune catégorie n'est posée sans un choix du lecteur.
- **Ménage dans les catégories** : fusionner des noms proches ou en renommer reste dans « Modifier la catégorie ».
- **Bouton pour relancer** : une recherche ne se relance pas à la demande avant 30 jours, sauf après un échec.
- **Avis sur une suggestion** : pas de « utile / pas utile », ni de refus gardé en mémoire.

## Questions ouvertes

- **Catégories modifiées pendant les 30 jours** : → tranché au plan : une catégorie créée après la recherche attend la suivante, 30 jours après. Une suggestion « Nouvelle » qui porte son nom devient une catégorie existante à l'affichage (règle 12).
- **Rendu des suggestions** : → tranché au plan : dans la liste du champ, en tête, une ligne par suggestion (règle 15).
- (plan) Le quota : le limiteur `language_models` laisse passer une requête toutes les 8 secondes, partagée avec le worker des analyses. Comment faire passer une recherche avant les analyses en attente pour tenir les 30 secondes, sans dépasser 16 000 tokens par minute. L'appel dans la requête HTTP occuperait un thread de FrankenPHP : à comparer avec un message et une mise à jour par Mercure ou une relecture périodique.
- (plan) Le journal des appels : `language_model_call` exige un article et garde la requête entière, que `/admin/language-model-call` affiche. Une suggestion n'a pas d'article et contient des catégories du lecteur (règle 22) : la journaliser sans ces noms, ou à part.
- (plan) `LanguageModels` et sa configuration vivent dans `App\Article\Analysis` : ce qui se partage (client, limiteur, interrupteur `ARTICLE_ANALYSIS`) et ce qui reste propre aux analyses. Dire si `ARTICLE_ANALYSIS=0` coupe aussi les suggestions.
- (plan) Où garder les suggestions par compte et par flux, avec leur date, et leur effacement au désabonnement, au changement d'adresse et à la fusion de deux abonnements.
- (plan) Les titres des articles sont du texte de tiers placé dans la requête : la réponse doit suivre un schéma, et chaque nom être vérifié (longueur, nombre, règles 10 à 14) avant de s'afficher.
