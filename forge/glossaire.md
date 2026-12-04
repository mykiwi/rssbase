# Glossaire — RssBase

> Les notions qu'on rencontre en utilisant RssBase, définies avec les mots de l'interface, pour qui l'utilise ou aide quelqu'un à l'utiliser. Chaque terme est donné tel que l'affiche fr.rssbase.io, suivi entre parenthèses du libellé de rssbase.io, la version anglaise.

_Document vivant — à tenir à jour quand une notion apparaît ou change dans l'application. Date de dernière mise à jour : 2026-12-04._

RssBase est un lecteur RSS : il rassemble au même endroit les articles des sites qu'on suit. On s'y connecte avec un compte de l'Atmosphere, et les abonnements restent dans ce compte, si bien qu'on les retrouve dans une autre application sans rien perdre.

## Le compte et la connexion

- **Atmosphere** (Atmosphere) — le réseau des comptes qui fonctionnent comme ceux de Bluesky. Un même compte de l'Atmosphere ouvre de nombreuses applications, dont RssBase.
- **Compte** (account) — votre compte de l'Atmosphere, celui de Bluesky ou d'un autre fournisseur. RssBase n'en crée pas : il vous demande de vous connecter avec le vôtre, et range vos abonnements dedans.
- **Fournisseur** (provider) — le service qui héberge votre compte et ses données, par exemple Bluesky ou Eurosky. On peut en changer plus tard sans rien perdre.
- **PDS** (PDS) — le serveur de votre fournisseur où sont rangées les données de votre compte, dont vos abonnements. La confirmation avant de rendre un abonnement public le nomme.
- **Handle** (Handle) — le nom de votre compte, sous la forme `vous.bsky.social`. C'est lui qu'on tape pour se connecter. En le tapant, des **Comptes suggérés** (Suggested accounts) s'affichent pour le choisir dans une liste.
- **Autoriser** / **Approuver** (approve) — donner à RssBase, sur le site de votre fournisseur, l'accès à votre compte. RssBase ne demande jamais votre mot de passe : il se donne chez le fournisseur. Si vous refusez, vous n'êtes pas connecté.
- **Approuver de nouveau** (Approve again) — refaire cette autorisation, quand le fournisseur ne laisse plus RssBase enregistrer vos abonnements ou lire vos abonnements privés. Le bouton s'affiche alors à côté du message qui l'explique.
- **Choisir un fournisseur** (Choose a provider) — la page proposée à qui n'a pas encore de compte. Elle liste des fournisseurs, avec un filtre **Lieu d'hébergement** (Hosting location) : **Tous**, **UE**, **US**.

## Les flux et les abonnements

- **Flux** (feed) — la liste des articles qu'un site publie dans un format que les lecteurs RSS savent lire (RSS ou Atom). Un site peut en proposer plusieurs.
- **Abonnement** (subscription) — un flux que vous suivez. Ses articles s'affichent dans **Articles**. Par défaut, un abonnement est public. Dans **Abonnements**, le nombre de ses articles non lus s'affiche à côté de son nom.
- **S'abonner** (Subscribe) — suivre un flux, en tapant dans **Abonnements** l'**Adresse d'un site ou d'un flux** (Address of a site or of a feed). L'adresse d'un site suffit : RssBase y trouve son flux.
- **Choisissez un flux** (Choose a feed) — la page qui s'affiche quand le site tapé propose plusieurs flux. On en coche un, puis **Suivre ce flux** (Follow this feed).
- **Public** (public) — un abonnement visible de tous sur l'Atmosphere : n'importe qui peut lire dans votre compte l'adresse du flux que vous suivez.
- **Privé** (Private) — un abonnement rangé dans un espace privé de votre compte, que seuls votre fournisseur et les applications que vous autorisez peuvent lire. « Privé » veut dire non public : l'accès est contrôlé, le contenu n'est pas chiffré. On le choisit en cochant la case **Privé** avant de s'abonner, ou ensuite. Un badge **Privé** le signale dans la liste.
- **Rendre privé** (Make private) / **Rendre public** (Make public) — changer la visibilité d'un abonnement. Rendre public demande une confirmation qui montre l'adresse publiée : une fois publiée, d'autres services ont pu l'enregistrer, même si vous la rendez privée ensuite.
- **Abonnements privés gardés chez RssBase** (Private subscriptions kept by RssBase) — quand votre fournisseur ne prend pas encore en charge les abonnements privés, RssBase les garde de son côté. Ils passent dans votre compte dès que votre fournisseur le permet, et un message l'annonce. En attendant, **Les exporter en OPML** (Export them as OPML) les télécharge dans un fichier que d'autres lecteurs RSS savent importer.
- **Importer un fichier OPML** (Import an OPML file) — dans **Abonnements**, reprend d'un coup les abonnements d'un autre lecteur RSS, à partir du fichier OPML qu'il exporte : 2 Mo et 10 000 nouveaux flux au plus. Rien n'est enregistré dans votre compte avant la revue.
- **Choisir quoi importer** (Choose what to import) — la revue des nouveaux flux du fichier, rangés par dossier ; les flux que vous suivez déjà n'y figurent pas. Chaque flux se règle en **Public**, **Privé** ou **Ignorer** (Ignore), public par défaut. **Tout en privé** (Make all private) règle tout le fichier ; chaque dossier a **Tout privé** (All private) et **Tout ignorer** (Ignore all). **Importer ces flux** (Import these feeds) valide. Si un flux est privé et que votre fournisseur demande votre accord, il est demandé avant tout enregistrement.
- **Import en cours** (Import in progress) / **Import terminé** (Import done) — la page de l'import, que le lien **Import en cours** d'**Abonnements** rouvre : « 12 flux importés sur 40 », puis le bilan, qui compte les flux suivis en public, en privé, gardés chez RssBase ou déjà suivis, et liste ceux qui ne répondent pas. Ceux-là sont suivis quand même. Les articles déjà parus des flux importés ne deviennent pas non lus. Page fermée, l'import attend votre retour sur cette page pour enregistrer les flux dans votre compte.
- **Se désabonner** (Unsubscribe) — arrêter de suivre un flux. Le message **Désabonné de…** (Unsubscribed from…) propose **Annuler** (Undo) pendant 8 secondes. Le délai attend tant que le pointeur ou le clavier est sur le message.
- **Ne répond plus depuis le…** (Not responding since…) / **Ne répond pas** (Not responding) — affiché sous un abonnement dont la dernière lecture a échoué. La date est celle de la dernière lecture réussie ; « Ne répond pas » veut dire qu'aucune n'a jamais réussi. La raison suit :
  - **injoignable** (unreachable) — le site ne répond pas, répond par une erreur ou refuse la lecture.
  - **illisible** (unreadable) — le site répond, mais avec autre chose qu'un flux, ou un flux trop gros.
  - **introuvable** (not found) — le site répond que le flux n'existe plus.

## Les articles

- **Articles** (Articles) — la liste des articles non lus de tous vos abonnements, du plus récent au plus ancien, sans tri par popularité. Elle s'affiche par pages de 50 articles : **Plus récents** (Newer) et **Articles plus anciens** (Older articles) changent de page. Le nombre d'articles non lus s'affiche à côté de **Articles** dans le menu, « 999+ » au-delà de 999. Quand tout est lu, **Tout est lu** (Everything is read) s'affiche, avec **Voir l'historique** (See the history).
- **Non lu** / **lu** (unread / read) — un article reste non lu tant que vous ne l'avez ni ouvert ni marqué. L'ouvrir, dans RssBase ou par **Original**, le marque lu. Quand vous vous abonnez à un flux que RssBase lisait déjà pour d'autres lecteurs, seuls les articles que le flux publie encore sont non lus ; les plus anciens restent sur la page du flux. RssBase garde cet état de lecture de son côté, pas dans votre compte : il ne vous suit pas dans une autre application.
- **Marquer la page comme lue** (Mark this page as read) — marque lus les articles non lus affichés, puis montre ceux qui suivaient. Un article arrivé après l'affichage de la page n'est pas marqué. Le message **N articles marqués comme lus.** (N articles marked as read.) propose **Annuler** (Undo) pendant 8 secondes, et le délai attend tant que le pointeur ou le clavier est sur le message.
- **Marquer comme non lu** (Mark as unread) — remet un article lu dans **Articles**. Proposé sur la page d'un article et sur chaque ligne de l'**Historique**. Rouvrir l'article le marque lu de nouveau.
- **Historique** (History) — la liste des articles que vous avez lus, le dernier lu en tête, parmi les flux que vous suivez, par pages de 50 : **Lus avant** (Read before) et **Lus après** (Read after) changent de page. Les articles d'une page marquée lue d'un coup y restent dans l'ordre de leurs dates.
- **Vos articles arrivent** (Your articles are on their way) — s'affiche quand vous suivez des flux dont RssBase n'a pas encore lu les articles.
- **Actualiser** (Refresh) — relit tout de suite vos flux, sauf ceux lus dans les 5 dernières minutes. Sans lui, RssBase lit déjà chaque flux une fois par heure, tant qu'un de ses lecteurs est revenu dans les 30 derniers jours, et tout de suite après un abonnement ou à l'ouverture d'une page quand le flux n'a pas été lu depuis 2 heures. Pendant la lecture, le bouton affiche **Actualisation…** (Refreshing…) et les nouveaux articles s'ajoutent à la liste au fil de l'eau.
- **Date d'un article** — affichée en durée écoulée (« il y a 2 heures »). La date et l'heure exactes, en UTC, s'affichent au survol.
- **min de lecture** (min read) — le temps de lecture estimé, à raison de 265 mots par minute, arrondi à la minute supérieure et d'au moins 1 minute. Un article de 600 mots affiche « 3 min de lecture ».
- **Original** (Original) / **Lire l'original** (Read the original) — ouvre l'article sur le site qui l'a publié, dans un nouvel onglet, et le marque lu.
- **Page d'un flux** — s'ouvre en cliquant le nom d'un flux. Elle montre l'adresse de son site et tous ses articles, avec **Actualiser** pour ce flux. Les articles lus, et ceux parus avant votre abonnement, y sont en gris ; **Marquer la page comme lue** n'y marque que les non-lus, puis passe à la page suivante.
- **Page d'un article** — s'ouvre en cliquant son titre. Elle montre son flux, sa date, son auteur (**Par…**, By…), son temps de lecture et son contenu, puis **Précédent** (Previous) et **Suivant** (Next) pour passer aux articles voisins de la liste d'où l'on vient : les articles non lus, la page d'un flux ou l'**Historique**. L'ouvrir le marque lu ; **Marquer comme non lu** le remet dans **Articles**.
- **Récupérer l'article complet** (Get the full article) — beaucoup de flux ne publient qu'un résumé. Ce bouton va chercher l'article entier sur son site et l'affiche à la place du résumé, pour vous comme pour les autres lecteurs de ce flux. Si le site ne le permet pas, le contenu du flux reste affiché.
- **Voir la vidéo** (Watch the video) — remplace une vidéo d'un article que RssBase n'affiche pas lui-même. Les vidéos YouTube et Vimeo s'affichent dans l'article ; les autres s'ouvrent sur leur site par ce lien.
