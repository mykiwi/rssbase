# Retrouver son compte par suggestions et le confirmer avant de partir chez son fournisseur

> **But** : figer l'intention métier de la connexion guidée : ce que propose le champ handle pendant la saisie, et l'écran qui confirme le compte avant de partir chez le fournisseur.
> **Registre** : fonctionnel
> **Story** : `forge/story/004-f-connexion-guidee/`
> **Amont** : aucun

Pendant qu'il tape son handle, le visiteur voit les comptes qui y correspondent, avec leur avatar et leur nom : « myk » propose `mykiwi.dev`. Avant de partir chez son fournisseur, un écran « Est-ce vous ? » lui montre le compte trouvé, pour qu'il ne se connecte jamais avec le compte de quelqu'un d'autre.

## Contexte

La page de connexion livrée par `002-f-connexion-atproto` n'a qu'un champ, et il faut y taper son handle complet, sans faute. Un nom sans domaine est complété par `.bsky.social` : un titulaire de `mykiwi.dev` qui tape « mykiwi » part donc vers `mykiwi.bsky.social`, le compte d'un autre ou un compte qui n'existe pas, sans que rien le lui signale avant le départ chez le fournisseur. Les handles sur domaine personnel ou chez un fournisseur autre que Bluesky sont justement ceux qu'on retient mal.

La story 002 avait écarté les suggestions et l'écran de confirmation pour lancer la connexion au plus vite. Les deux restent dans la ligne de backlog `connexion-guidee` (capacités C1.2 et C1.3, parcours P1). Sans elles, une faute de frappe se découvre chez le fournisseur, au mieux par un message « Aucun compte n'a ce handle », au pire sur l'écran d'approbation d'un compte qui n'est pas le sien.

Les maquettes du cadrage (variantes A, B et C, et les états de la liste) sont sur le canevas « Connexion guidée » : `https://claude.ai/artifact/HLJ7ni28t5cPpkAFJBSjsj`. La variante A est retenue, suivie de l'écran C.

## Alignement vision

- **Problème adressé** : indirectement. La feature ne rend aucune donnée portable, elle fiabilise l'entrée dans le compte où ces données seront écrites.
- **Audience servie** : l'utilisateur principal, titulaire d'un compte AT Protocol chez Bluesky ou ailleurs, au moment de la connexion, et surtout celui dont le handle est sur un domaine personnel ou chez un autre fournisseur.
- **Principes respectés** : le principe 1 (« la donnée appartient au PDS ») n'est pas en jeu : rien n'est retenu, ni sur l'appareil, ni chez RssBase. La feature dépend d'un service de Bluesky pour les suggestions, ce que la vision n'interdit pas ; la connexion reste possible sans lui (règle 9), et un compte que l'annuaire ne connaît pas se connecte comme aujourd'hui.
- **Hypothèse testée** : aucune.
- **Impact North Star** : neutre. La feature sert la métrique d'acquisition en évitant les connexions manquées ou faites avec le mauvais compte.

## Utilisateurs concernés

- **Visiteur titulaire d'un compte AT Protocol** (non connecté, sur la page de connexion) : voit des suggestions pendant la saisie, puis confirme son compte avant de partir chez son fournisseur.
- **Visiteur sans compte** : aucun changement. Choisir un fournisseur l'envoie toujours directement chez lui, sans saisie de handle ni écran de confirmation.
- **Utilisateur connecté** : aucun changement, il n'arrive jamais sur la page de connexion.

## User Stories

- En tant que **visiteur titulaire d'un compte**, je veux voir les comptes qui correspondent aux premières lettres de mon handle, avec leur avatar et leur nom, afin de retrouver le mien sans me souvenir de son domaine exact.
- En tant que **visiteur titulaire d'un compte**, je veux parcourir les suggestions au clavier ou au doigt afin de remplir le champ sans taper le handle en entier.
- En tant que **visiteur titulaire d'un compte**, je veux voir ce que « Continuer » enverrait si je ne choisis aucune suggestion afin de ne pas être surpris par le complément `.bsky.social`.
- En tant que **visiteur titulaire d'un compte**, je veux voir l'avatar, le nom, le handle et le fournisseur du compte trouvé avant de partir chez lui afin de vérifier que c'est bien le mien.
- En tant que **visiteur titulaire d'un compte**, je veux revenir à ma saisie quand le compte trouvé n'est pas le mien afin de la corriger sans tout retaper.
- En tant que **visiteur titulaire d'un compte**, je veux que les lettres que je tape ne révèlent pas mon adresse à un service tiers afin de chercher mon compte sans être suivi.
- En tant que **visiteur titulaire d'un compte**, je veux pouvoir me connecter même quand les suggestions ne répondent pas afin de ne jamais être bloqué par elles.

## Règles métier

**Suggestions pendant la saisie**

1. La liste s'ouvre sous le champ dès que la saisie compte 2 caractères, une fois retirés le @ initial et les espaces autour. Sous 2 caractères, et quand le champ est vide, aucune liste.
2. Les suggestions viennent de l'annuaire public de Bluesky : au plus 5 comptes, ceux qu'il associe à la saisie, dans l'ordre où il les donne. La saisie y est cherchée telle que la story 002 la comprend (@ initial, espaces et majuscules ignorés).
3. Chaque suggestion montre l'avatar, le nom affiché et le handle du compte, avec la partie saisie mise en évidence dans le handle. Un compte sans avatar a l'image neutre de la story 002 (règle 14). Un compte sans nom affiché montre son handle seul.
4. La dernière ligne de la liste est toujours « Continuer avec « … » », qui montre le handle que Continuer enverrait, complément `.bsky.social` de la story 002 compris (règle 5) : « myk » y devient « myk.bsky.social ». Elle est présente même quand l'annuaire ne propose aucun compte, précédée de « Aucun compte trouvé pour « … » ».
5. Le focus reste dans le champ. Les flèches bas et haut parcourent la liste et préremplissent le champ avec le handle complet du compte parcouru. Un clic sur une suggestion préremplit le champ de la même façon et ferme la liste. Échap ferme la liste sans rien changer au champ.
6. Aucune suggestion n'est choisie d'office. Entrée et Continuer valident ce que montre le champ, rien d'autre.
7. Un compte choisi s'affiche dans le champ avec son avatar et son nom. Le départ chez le fournisseur attend Continuer, puis l'écran « Est-ce vous ? ».
8. La recherche et les avatars passent par RssBase : l'annuaire de Bluesky reçoit les lettres tapées et l'hébergeur d'un avatar sa demande, jamais l'adresse du visiteur. Vaut pour la liste comme pour l'écran « Est-ce vous ? ».
9. Si l'annuaire est injoignable ou trop lent, la liste ne s'affiche pas et aucun message n'apparaît : le champ se comporte comme aujourd'hui.
10. Rien n'est retenu sur l'appareil : ni les comptes choisis, ni les saisies. Une nouvelle visite repart d'un champ vide. Le navigateur retient seulement qu'une connexion y a réussi, sans nommer de compte (règle 22).
11. La page ne dit pas d'où viennent les suggestions.
12. N'est jamais suggéré un compte que l'annuaire ne connaît pas, ni un compte dont le titulaire a demandé à ne pas être montré aux visiteurs non connectés. Son titulaire tape son handle complet et se connecte comme aujourd'hui.

**Écran « Est-ce vous ? »**

13. L'écran s'affiche à chaque Continuer de la page de connexion, que le handle vienne d'une suggestion ou de la saisie. Il s'affiche sur la même page, à la place du champ, sans changer d'adresse.
14. Il montre l'avatar, le nom affiché et le handle du compte trouvé, ses trois derniers posts sur une ligne chacun, leur date en chiffres, au fuseau horaire du visiteur (« 11/10/26 ») puis leur texte (sans les réponses ni les posts sans texte ; leur date mène au post dans l'application web de Bluesky, dans un nouvel onglet), et une ligne « Vous allez autoriser RssBase chez … » qui nomme le fournisseur où l'autorisation aura lieu : son nom suivi de son domaine quand il figure dans la liste des fournisseurs de RssBase (« Eurosky (eurosky.social) »), son domaine seul sinon. Son introduction nomme le domaine du fournisseur : « Vérifiez le compte avant de partir chez eurosky.social ». Un compte dont le titulaire a demandé à ne pas être montré aux visiteurs non connectés n'a pas de posts sur la carte.
15. Si le profil du compte ne peut pas être lu, l'écran s'affiche quand même, avec le handle, l'image neutre et le fournisseur.
16. « Oui, continuer » envoie chez le fournisseur, comme le faisait Continuer jusqu'ici. La suite (approbation, retour, échecs) suit les règles de la story 002.
17. « Ce n'est pas moi » ramène à la page de connexion avec la saisie gardée dans le champ et le focus dedans.
18. Un handle introuvable ou un fournisseur injoignable n'affiche pas l'écran : la page de connexion montre l'erreur actuelle, avec la saisie gardée (règle 10 de la story 002).
19. Choisir un fournisseur depuis l'écran « choisir un fournisseur » n'affiche pas l'écran : il n'y a pas de handle à confirmer.

**Sans scripts**

20. Quand le navigateur n'exécute pas les scripts de la page, la page de connexion marche exactement comme aujourd'hui : ni suggestions, ni écran « Est-ce vous ? », Continuer envoie directement chez le fournisseur.

**Après une première connexion**

21. L'écran « Est-ce vous ? » d'un compte qui s'est déjà connecté à RssBase, depuis n'importe quel navigateur, n'a plus son introduction « Vérifiez le compte… », ses posts ni la ligne « Vous allez autoriser … » : il garde l'avatar, le nom, le handle et les deux boutons. Tout visiteur qui tape le handle d'un compte voit donc si ce compte s'est déjà connecté à RssBase.
22. La page de connexion s'affiche avant qu'un handle soit tapé : elle ne dit plus que RssBase ne demande jamais le mot de passe une fois qu'une connexion a réussi sur ce navigateur. Le navigateur s'en souvient un an après la dernière connexion, même après une déconnexion, et pour les deux langues du site. Un autre navigateur, ou un navigateur dont les cookies ont été effacés, revoit cette ligne.

## Critères d'acceptation

- [x] Taper « myk » propose `mykiwi.dev` avec son avatar et son nom affiché.
- [x] Un seul caractère, ou un champ vide, n'ouvre aucune liste.
- [x] La liste montre au plus 5 comptes, suivis de la ligne « Continuer avec « … » ».
- [x] Taper « mykiwi » sans choisir de suggestion affiche « Continuer avec « mykiwi.bsky.social » », et Continuer mène à l'écran « Est-ce vous ? » de `mykiwi.bsky.social`.
- [x] Une saisie que l'annuaire ne connaît pas affiche « Aucun compte trouvé pour « … » » et la ligne « Continuer avec « … » ».
- [x] La flèche bas préremplit le champ avec le handle complet de la première suggestion ; Entrée mène alors à l'écran « Est-ce vous ? » de ce compte.
- [x] Taper « myk » puis Entrée, sans flèche ni clic, valide `myk.bsky.social`, pas la première suggestion.
- [x] Un clic sur une suggestion préremplit le champ avec son handle complet, son avatar et son nom, et ferme la liste sans partir chez le fournisseur.
- [x] Échap ferme la liste et laisse le champ tel quel.
- [x] Un compte sans avatar s'affiche, dans la liste comme sur l'écran « Est-ce vous ? », avec l'image neutre.
- [x] Pendant la recherche et sur l'écran « Est-ce vous ? », le navigateur du visiteur n'envoie aucune requête à Bluesky ni à l'hébergeur d'un avatar.
- [x] Quand l'annuaire ne répond pas, aucune liste ni aucun message n'apparaît, et la connexion par handle complet aboutit.
- [x] L'écran « Est-ce vous ? » montre l'avatar, le nom, le handle et le fournisseur du compte ; « Oui, continuer » ouvre l'approbation chez ce fournisseur.
- [x] La carte montre les trois derniers posts du compte, sans les réponses, sauf pour un compte masqué aux visiteurs non connectés ou un compte déjà connecté.
- [x] Un compte hébergé chez un fournisseur de la liste de RssBase montre son nom et son domaine (« Eurosky (eurosky.social) ») ; un compte hébergé ailleurs, le domaine seul.
- [x] « Ce n'est pas moi » ramène à la page de connexion avec la saisie dans le champ et le focus dedans.
- [x] Un handle introuvable affiche l'erreur actuelle sur la page de connexion, sans passer par l'écran « Est-ce vous ? ».
- [x] Choisir un fournisseur sur l'écran des fournisseurs l'ouvre directement, sans écran « Est-ce vous ? ».
- [x] Un compte que son titulaire a demandé à ne pas montrer aux visiteurs non connectés n'apparaît jamais dans la liste.
- [x] Sans scripts, la saisie d'un handle complet mène directement chez le fournisseur, comme avant cette feature.
- [ ] Après une connexion puis une déconnexion, la page de connexion ne propose ni ne préremplit aucun compte.
- [x] La carte d'un compte qui s'est déjà connecté n'a ni son introduction, ni ses posts, ni la ligne « Vous allez autoriser … », quel que soit le navigateur.
- [x] Après une connexion sur le site français puis une déconnexion, la page de connexion anglaise ne dit plus que RssBase ne demande pas le mot de passe.
- [x] La liste se parcourt entièrement au clavier, et un lecteur d'écran annonce le nombre de suggestions et celle qui est parcourue.
- [x] Tous les libellés de la liste et de l'écran « Est-ce vous ? » existent en français et en anglais.

## Hors scope

- **Mémoire des comptes sur l'appareil** (comptes déjà utilisés en tête de liste, liste au focus du champ vide) : écartée au cadrage. Avec l'oubli à chaque déconnexion qu'elle aurait demandé, elle n'aurait servi qu'après une session expirée, cas que l'annuaire couvre déjà.
- **Complétion dans le champ, une seule suggestion validée par Tab** (variante B) : écartée, elle ne montre qu'un compte et Tab n'existe pas sur un clavier de téléphone.
- **Mention de la source des suggestions à l'écran** : écartée au cadrage.
- **Autres annuaires que celui de Bluesky**, ou annuaire propre à RssBase : l'annuaire de Bluesky est le seul qui couvre tout le réseau.
- **Suggestions ailleurs que sur la page de connexion** (écran des fournisseurs, recherche de comptes une fois connecté) : rien d'autre ne demande un handle.
- **Mesure chiffrée de l'effet de la feature** (compte des handles introuvables avant et après) : RssBase n'a pas d'outil de mesure ; ce serait une story technique à part.
- **Plusieurs comptes connectés, bascule d'un compte à l'autre** : toujours un seul compte par navigateur (règle 19 de la story 002).
- **Écran « Est-ce vous ? » sans scripts** : écarté au plan, il aurait demandé un second chemin de connexion pour une minorité de visiteurs (règle 20).

## Impacts transverses

- **Traduction / langues** : oui. Ligne « Continuer avec « … » », message « Aucun compte trouvé pour « … » », écran « Est-ce vous ? » (titre, phrase d'introduction, ligne du fournisseur, « Oui, continuer », « Ce n'est pas moi »), en français et en anglais.
- **Droits d'accès** : inchangés. La liste et l'écran ne concernent que les visiteurs non connectés ; un utilisateur connecté reste redirigé vers l'espace réservé.
- **Cloisonnement des données** : non. Les suggestions et l'écran ne montrent que des profils publics.
- **Apparence / déclinaisons** : non. Mêmes écrans sur les deux sites, seule la langue change.
- **Exposition à des tiers** : oui. Les lettres tapées sont transmises à l'annuaire de Bluesky, par RssBase, sans l'adresse du visiteur (règle 8).
- **Emails / notifications** : non.
- **Données existantes** : non, rien à reprendre ; rien n'est stocké.
- **Comportement par défaut** : sans scripts, la page de connexion marche exactement comme aujourd'hui. Sans annuaire, le champ marche comme aujourd'hui et l'écran « Est-ce vous ? » s'affiche avant le départ chez le fournisseur.

## Questions ouvertes

- **Les avatars passent-ils par RssBase ?** La règle 8 protège l'adresse du visiteur pendant la recherche, mais le navigateur charge les avatars de la liste et de l'écran « Est-ce vous ? » chez leur hébergeur. Options : (a) les avatars passent aussi par RssBase, (b) ils se chargent directement chez leur hébergeur. Recommandé : (a), sinon la promesse de la règle 8 ne tient pas, l'avatar du premier compte suggéré révélant l'adresse à chaque frappe. Le plan dira s'il aligne l'avatar de l'en-tête de l'utilisateur connecté, qui se charge aujourd'hui directement. → tranché : (a), règle 8.
- **Quel nom pour le fournisseur sur l'écran « Est-ce vous ? »** (règle 14) : Options : (a) le nom de la liste des fournisseurs de RssBase quand il y figure (Eurosky, Bluesky…), sinon le domaine du site qui héberge le compte, (b) toujours le domaine. Recommandé : (a), « Eurosky » se lit mieux qu'un domaine technique ; le domaine reste juste pour un hébergement personnel. → tranché : le nom suivi du domaine entre parenthèses quand le fournisseur est dans la liste, le domaine seul sinon (règle 14).

---

## Annexe — Pistes pour le plan

- Annuaire : `app.bsky.actor.searchActorsTypeahead` de l'AppView publique de Bluesky (`public.api.bsky.app`), sans authentification, avec un paramètre `limit`. Paramètres et quotas à vérifier dans la documentation à jour, pas de mémoire.
- Proxy (décision du cadrage) : la recherche part du serveur RssBase. Une route publique qui relaie vers Bluesky peut être détournée : limiter le débit par visiteur et la longueur de la saisie.
- Délai entre deux frappes : 200 ms (décision du cadrage).
- Composant : Live Components et Twig Components, déjà dans `app/composer.json` sans composant interactif à ce jour (`forge/stack.md`). Le rendu serveur à chaque frappe sert aussi de proxy. Le formulaire actuel (`app/templates/login/index.html.twig`) doit continuer à marcher sans scripts (règle 20).
- Accessibilité : motif combobox avec liste (WAI-ARIA APG), focus dans le champ, `aria-activedescendant`, annonce du nombre de résultats. `AGENTS.md` impose les Human Interface Guidelines d'Apple. Le panneau du menu des langues (`app/templates/components/Site/Header.html.twig`) donne le style de la liste.
- Profil de l'écran « Est-ce vous ? » : le plan de la story 002 lit l'avatar sur le PDS (`app/src/AtProto/Profile/AvatarLocator.php`) et a écarté l'API de Bluesky pour l'avatar (`forge/story/002-f-connexion-atproto/plan.md:113`). Les suggestions viennent pourtant de Bluesky : choisir une source par écran, ou une seule.
- Avatars par RssBase (règle 8) : relayer l'image, pas seulement l'adresse, avec une taille et un type bornés. L'en-tête charge aujourd'hui l'avatar en direct, avec `referrerpolicy="no-referrer"` (`Header.html.twig:90`).
- Écran « Est-ce vous ? » : `LoginController::start` résout le handle puis lance l'autorisation dans la même requête (`app/src/Controller/LoginController.php:36`). L'écran s'intercale entre les deux ; l'identité résolue doit survivre jusqu'à « Oui, continuer » sans pouvoir être falsifiée, et le jeton CSRF couvrir les deux étapes. Le fournisseur se déduit du serveur d'autorisation du PDS ; son nom, du catalogue `app.atproto.providers` (`app/config/services.yaml`).
- Tests : `app/tests/Fake/FakeAtProtoNetwork.php` répond pour le DNS, les documents DID, le PDS et le serveur d'autorisation ; il lui faut un faux annuaire, y compris lent et injoignable. Suite `e2e` pour le clavier, le clic et l'absence de requête du navigateur vers Bluesky.
- Backlog : cette story couvre C1.2 et C1.3, la ligne `connexion-guidee` entière.
