# Espace Traiteur — plugin WordPress

Un espace privé pour les traiteurs partenaires de [Maison Anamé](https://maisonaname.com). Chaque traiteur se connecte à **son** espace et demande du mobilier, de l'art de la table, du textile ou de la décoration pour ses événements. L'équipe traite les demandes depuis l'administration WordPress.

## Catalogue : les produits WooCommerce du site

Quand WooCommerce est actif (cas de maisonaname.com), le plugin **reprend directement les produits du site** : pas de double saisie.

- Sont proposés les produits **publiés** et visibles dans le catalogue, regroupés par famille et sous-catégorie (ex. *Mobilier › Tables*, *Art de la table › Verrerie*).
- *Espace traiteur › Réglages* : choisir les catégories proposées (toutes par défaut), afficher ou non les prix du site (catalogue, et prix de chaque ligne et total indicatif dans le détail d'une demande), e-mail de l'équipe.
- En haut de cette page, un **récapitulatif** indique le nombre de produits publiés, proposés et écartés, la liste des produits écartés avec la raison (non publié, visibilité « Masqué », case « Masquer » cochée, hors des catégories proposées), et les produits proposés sans quantité possédée.
- Sur chaque produit, onglet **Inventaire**, bloc « Espace traiteur » :
  - **Quantité possédée** : nombre de pièces réservables par les traiteurs ;
  - **Unité** (pièce(s), lot(s) de 10…) ;
  - **Masquer** : ne pas proposer ce produit aux traiteurs.
- Si « Quantité possédée » est vide : le stock WooCommerce est utilisé s'il est géré ; un produit « en rupture » est indisponible ; sinon la quantité est illimitée.
- Chaque article affiche sa photo, sa description, un lien « Voir la fiche » vers la page produit, et le prix si l'option est cochée.

Sans WooCommerce, le plugin utilise son propre catalogue (menu *Espace traiteur › Catalogue*).

## Installation

1. Copier le dossier du plugin dans `wp-content/plugins/espace-traiteur/` (ou zipper le dépôt et l'importer via *Extensions › Ajouter*).
2. Activer **Espace Traiteur**.

À l'activation, le plugin :

- crée le rôle **Traiteur** ;
- crée la page **Espace traiteur** (`/espace-traiteur/`) avec le shortcode `[espace_traiteur]` ;
- sans WooCommerce seulement : crée les catégories par défaut de son catalogue interne.

## Utilisation

### Côté équipe (administrateurs)

**Espace de gestion** (`/gestion-traiteur/`, lien « Espace de gestion » dans le menu *Espace traiteur* et « Gestion traiteurs » dans la barre d'admin) : un back-office plein écran, dans l'identité de l'espace traiteur, réservé à l'équipe (droit `gerer_espace_traiteur`). Les écrans WordPress restent disponibles.

- **Tableau de bord** : compteurs (demandes à traiter, événements validés, livraisons et reprises des 7 jours), agenda des 7 prochains jours, file « À traiter » avec alerte sur le matériel insuffisant.
- **Demandes** : liste classée par date d'événement, filtres par statut et par traiteur, recherche ; **export CSV** (filtres appliqués) : une ligne par demande (dates, statut, sous-total, remise, livraison, total) ou une ligne par article (référence, quantité, prix), pour Excel, Odoo ou la comptabilité.
- **Fiche d'une demande** : matériel et disponibilités sur la période, prix de chaque ligne et prix final indicatif (tarifs actuels du site) ; **tarification** : remise en % (ex. traiteur partenaire) et frais de livraison et reprise, intégrés au prix final (sous-total, remise, livraison, total), aussi modifiables dans l'administration WordPress ; **documents à imprimer** : bon de préparation (liste à cocher pour l'entrepôt, groupée par famille) et bon de retour (rendu OK, casse, manquants, observations, signatures), au format A4, informations de l'événement, coordonnées du traiteur ; choix du statut et message au traiteur (e-mail envoyé si le statut change) ; **historique** de la demande (envoi, changements de statut, messages, modifications et annulation : qui, quoi, quand), aussi visible dans l'administration WordPress.
- **Planning** : calendrier du mois avec livraisons, événements et reprises (en pointillés : demandes encore en attente) ; export CSV des mouvements du mois.
- **Traiteurs** : liste, nombre de demandes, ajout d'un traiteur (invitation envoyée tout de suite ou plus tard), envoi ou renvoi de l'invitation, désactivation et réactivation. Les traiteurs pas encore invités apparaissent « À inviter ».
- **Catalogue** : stock, quantités sorties et disponibles aujourd'hui, lien vers la fiche produit ; recherche instantanée (nom, référence, catégorie) pendant la frappe.

Sans permaliens, l'adresse est `/?etr_gestion=1`. Filtre `etr_gestion_slug` pour changer `gestion-traiteur`.

Écrans WordPress :

- **Espace traiteur › Traiteurs** : créer un traiteur (société, contact, e-mail, téléphone). L'invitation (e-mail pour choisir son mot de passe) n'est envoyée que si la case « Envoyer l'invitation maintenant » est cochée ; sinon le traiteur apparaît « À inviter » et on l'invite plus tard d'un clic. Depuis cette page : envoyer ou renvoyer l'invitation (date du dernier envoi affichée), désactiver ou réactiver un accès, voir ses demandes.
- **Produits WooCommerce** : renseigner la « Quantité possédée » des articles à limiter (voir ci-dessus).
- **Espace traiteur › Réglages** : catégories proposées, prix, e-mail de l'équipe, affichage de l'espace des traiteurs (application plein écran ou intégrée au site).
- **Espace traiteur › Demandes** : voir les demandes, filtrer par statut, changer le statut et écrire un message au traiteur.

Statuts : En attente, Validée, Refusée, Livrée, Clôturée, Annulée.

### Côté traiteur

Sur la page **Espace traiteur**, le traiteur :

- se connecte avec son identifiant (ou son e-mail) et son mot de passe, sur la page Espace traiteur uniquement ;
- arrive sur un tableau de bord : son **prochain événement** mis en avant (date, lieu, délai, statut), puis toutes **ses** demandes classées par date d'événement, filtrables par statut (il ne voit jamais celles des autres) ;
- crée une demande en quatre étapes : événement (nom, date, invités, lieu, contact), livraison et reprise, catalogue, compléments (besoins hors catalogue, commentaire). Un récapitulatif « Votre sélection » reste visible à côté du formulaire ;
- choisit parmi le mobilier et la vaisselle **disponibles à ses dates** : dès qu'il saisit la date, chaque article affiche la quantité encore libre et les articles complets sont grisés. Recherche par nom ou référence, filtre par famille, boutons − / + pour les quantités ;
- consulte le détail : suivi de la demande (Envoyée, Validée, Livrée, Reprise et clôturée), réponse de l'équipe, informations et matériel demandé ;
- peut annuler une demande tant qu'elle est « En attente ».

### Présentation de l'espace

Une fois connecté, le traiteur utilise l'espace comme une application : barre latérale (logo, navigation, compte, retour au site, déconnexion), contenu en pleine largeur, sans l'en-tête ni le pied de page du thème. Sur mobile, la barre latérale devient une barre en haut de l'écran.

- *Espace traiteur › Réglages › Espace des traiteurs* : décocher « Afficher l'espace en plein écran » pour l'afficher dans la mise en page du site (navigation en bandeau au-dessus du contenu).
- Mêmes polices que le site (serif italique pour les titres et les dates, Roboto pour le texte), couleurs sobres, un seul accent vert olive.
- Clavier, lecteurs d'écran (`aria-current`, libellés) et réglage « réduire les animations » pris en compte.

## Application de l'équipe (iPhone)

L'espace de gestion (`/gestion-traiteur/`) s'installe comme une application sur l'iPhone : icône sur l'écran d'accueil, plein écran, barre d'onglets en bas.

- **Installer** : ouvrir `/gestion-traiteur/` dans Safari, touchez « Partager » puis « Sur l'écran d'accueil ». Un encart l'explique dans l'application tant qu'elle n'est pas installée.
- **Connexion dans l'application** (identifiant ou e-mail, « Rester connecté » 14 jours). Indispensable sur iPhone : une application installée a ses propres cookies. Les traiteurs y sont refusés (ils ont leur espace).
- **Icône** : l'« Icône du site » de WordPress (Réglages › Général), sinon une icône fournie par le plugin.
- **Toujours à jour** : les pages ne sont jamais stockées sur le téléphone ; sans réseau, une page « Pas de connexion » propose de réessayer. Seuls les fichiers CSS/JS du plugin sont gardés en cache pour un démarrage rapide.
- Fichiers servis par le plugin : `manifest.webmanifest`, `sw.js` (service worker, limité à `/gestion-traiteur`) et `hors-ligne`.

### Rôles de l'équipe

| Rôle | Ce qu'il voit et fait |
|---|---|
| **Bureau** | Tout l'espace de gestion : demandes et décisions, prix et tarification, exports, traiteurs, statistiques, équipe. Accès à l'administration WordPress pour les demandes et les réglages du plugin. |
| **Préparateur** | Planning, demandes validées, livrées ou clôturées (sans prix), catalogue, bons de préparation et de retour. Pas d'administration WordPress. |
| **Livreur** | Planning, demandes validées, livrées ou clôturées (sans prix), bons. Pas d'administration WordPress. |

- **Une personne peut avoir plusieurs rôles** (par exemple Préparateur et Livreur) : elle cumule ce que chacun permet. Le rôle Bureau inclut déjà la préparation et la livraison.
- *Gestion › Équipe* (bureau) : ajouter une personne (nom, e-mail, téléphone, un ou plusieurs rôles), cocher ou décocher ses rôles directement dans la liste (au moins un rôle ; pour fermer l'application, « Retirer l'accès »), envoyer ou renvoyer l'invitation, **retirer l'accès** (déconnexion immédiate, rôles mis de côté) ou le rendre. Les administrateurs et son propre compte ne sont pas modifiables ici.
- **Invitation** : envoyée à la création (case « Envoyer l'invitation maintenant », cochée par défaut ; décochez pour l'envoyer plus tard). Le mail donne l'identifiant, un lien pour choisir le mot de passe et l'adresse de l'application à installer.
- **Mot de passe : tout se passe dans l'application**, jamais sur les écrans de WordPress (choix du mot de passe depuis l'invitation, « Mot de passe oublié ? », y compris si la demande part de `wp-login.php`). Un lien ne sert qu'une fois, expire après 24 h et est annulé par une invitation plus récente : l'application l'explique et propose d'en recevoir un nouveau.
- **Comptes jamais mélangés** : si un lien d'invitation est ouvert sur un appareil où quelqu'un d'autre est connecté (par exemple l'administrateur), l'application l'affiche (« Ce lien permet à … de choisir son mot de passe, mais cet appareil est connecté au compte de … ») et propose de déconnecter ce compte avant de continuer, ou d'annuler. Après l'enregistrement du mot de passe, la personne arrive sur la connexion, identifiant prérempli : aucune connexion automatique.
- Les droits sont vérifiés côté serveur : une demande en attente est introuvable pour le terrain (fiche, bons), toute action de gestion est refusée hors bureau.
- Les administrateurs WordPress ont tous les droits.

### Expérience d'application (2.1.0)

Dans l'application installée sur iPhone, l'espace de gestion se comporte comme une app native :

- **Barre d'onglets** en bas avec 4 onglets et **Plus** (feuille avec les autres écrans, les notifications, les réglages et la déconnexion). En-tête compact ; le **grand titre** de la page se replie dans l'en-tête quand on fait défiler.
- **Transitions** entre les écrans (glissement vers l'avant ou vers l'arrière, fondu entre onglets ; Safari 18.2+), **barre de chargement** fine pendant la navigation.
- **Feuilles qui montent du bas** : changer le statut et la remise d'une demande (barre d'action en bas de la fiche), confirmations (retirer un accès, commande prête incomplète). Fermeture en touchant le fond ou en tirant la feuille vers le bas.
- **Notifications temporaires** (« Statut enregistré ») à la place des bandeaux ; l'adresse est nettoyée pour qu'un rechargement ne les réaffiche pas.
- **Tirer pour actualiser** sur les listes et la tournée (pas sur les écrans de saisie).
- **Liste des demandes en cartes** sur téléphone : toute la carte ouvre la demande ; **glisser vers la gauche** révèle « Appeler » (traiteur) et « Itinéraire ».
- **Bouton principal fixe en bas**, à portée du pouce (préparation, livraison, reprise).
- **Mode sombre** automatique (réglage de l'iPhone ou de l'ordinateur).
- **Écran de démarrage** aux couleurs de l'application, avec l'icône (images générées par le plugin, extension GD).
- **Pastilles** : demandes à traiter (bureau) ou étapes de la tournée du jour (livreurs), sur l'onglet et sur l'icône de l'application (iOS 16.4+, notifications autorisées), mise à jour aussi par les notifications.

### Terrain sans réseau (2.2.0)

Dans un château, une cave ou une salle sans 4G, le terrain continue de travailler :

- **Pages gardées sur le téléphone** : chaque écran de l'application ouvert avec du réseau est gardé ; à l'ouverture de la tournée, les fiches, les écrans de livraison et de reprise du jour, le scanner et son lecteur de QR le sont aussi. Sans réseau, la dernière version s'affiche.
- **Saisies gardées puis envoyées** : scans, préparation, « commande prête », livraisons signées et reprises (photos et signature comprises) sont enregistrés sur le téléphone (IndexedDB) et partent **tout seuls, dans l'ordre**, dès le retour du réseau (au retour de la connexion, à l'ouverture d'un écran, puis toutes les 30 s). Les renvois sont sans risque : un jeton par formulaire empêche tout doublon.
- **Pastille d'état** : « Hors connexion », « 3 en attente », « 1 refusée » ; la toucher affiche le détail. Un envoi refusé par le serveur (commande livrée entre-temps par un collègue, étiquette périmée) est signalé avec la raison, et peut être retiré.
- **Livraison hors connexion** : confirmation sur place, puis retour à la tournée, où l'étape apparaît « Livrée sur le téléphone · envoi en attente ».
- **Sécurité** : seules les vraies pages de l'application sont gardées, jamais l'écran de connexion ; elles sont effacées à la déconnexion, ou dès que l'écran de connexion s'affiche (session terminée, autre personne). Le jeton de sécurité est renouvelé avant chaque envoi différé.

### Prestations libres sur le devis (3.13.0)

- **Prix de la location › Prestations** (bureau) : ce qui n'est pas dans le catalogue (montage, nappage, personnel de service…) se chiffre ligne par ligne : **libellé, quantité, prix unitaire** (20 lignes au plus, même convention de prix que le matériel : TTC ou HT selon les Réglages de facturation). Une ligne vide est toujours proposée, « Ajouter une prestation » en crée d'autres, « × » la retire. Le **total de la location se recalcule en direct** et un rappel signale ce qui n'est pas enregistré.
- **Les prestations suivent partout** : total de la location (la remise ne porte que sur le matériel), détail du prix vu par le traiteur, **devis** (copie figée, une ligne du tableau par prestation, montant « Prestations » dans les totaux du PDF), **contrat**, **facture** (une ligne par prestation, TVA et total TTC recalculés), fiche (onglet Finances), paiement Stripe.
- Modifier les prestations **retire le devis non accepté** (à renvoyer) ou, s'il est accepté, le marque à ré-accepter, comme pour la remise ou la livraison ; l'historique note « 2 prestations ».

### Administration WordPress plus claire (3.12.0)

- **Bandeau commun** sur tous les écrans de l'extension (demandes, catalogue, packs, réglages, fonctions, santé) : navigation d'un écran à l'autre, écran courant repéré, version, bouton « Ouvrir l'application ». Il prend la couleur du menu de l'application.
- **Réglages en onglets** (Général, Couleurs, Page de connexion, Données personnelles, Désinstallation, E-mails, Mises à jour) au lieu d'une longue page ; un seul formulaire, une **barre « Enregistrer » toujours visible** en bas, qui signale les modifications non enregistrées. Les adresses `#couleurs`, `#emails`… ouvrent le bon onglet.
- **Fonctions en cartes**, avec un interrupteur par fonction, une **recherche** et le nombre de fonctions activées ; les fonctions désactivées sont grisées.
- **Santé** : une carte par contrôle, colorée selon l'état.
- **Liste des demandes** : filtres par statut avec le nombre de demandes (à la place de « Tous | Publiés »), date « il y a … » lisible, lien « Ouvrir dans l'application » sur chaque ligne. La colonne « Date » du catalogue disparaît.
- **Fiche d'une demande dans WordPress** (3.12.1) : un **résumé en tête** (statut, numéro, traiteur et e-mail, date de l'événement avec « dans 6 jours », livraison, reprise, nombre d'articles) et un bouton **« Ouvrir dans l'application »** ; la boîte « Publier » devient **« Enregistrer »** (sans statut de publication, visibilité ni date, qui n'ont pas de sens pour une demande) ; le champ titre s'appelle « Nom de l'événement ». La colonne « Date » des Packs disparaît aussi.
- **Traiteurs et Catégories** (3.12.2) : « Traiteurs » et « Catégories » rejoignent le bandeau et y sont repérés ; sur Traiteurs, le formulaire d'ajout est replié (bouton « Ajouter un traiteur » en haut, déplié automatiquement après une erreur) et en deux colonnes ; sur Catégories, le menu de gauche reste déplié sur « Catégories ».

### Annulation avec acompte ou caution (3.18.0)

Quand une commande est **annulée alors que de l'argent est déjà reçu** (acompte, caution ; fonction « Acompte et caution »), le bureau n'a plus à y penser tout seul :

- **Le bureau est prévenu** (cloche, iPhone ; type « Commande annulée avec acompte ou caution à régler »), l'historique le note, et la commande apparaît dans **À faire** du tableau de bord et dans **Finances › Annulations à régler**. Après l'annulation, on arrive directement sur l'onglet Finances de la demande.
- **Panneau « Annulation : acompte et caution »**, en haut de Finances :
  1. **Décider du sort de l'acompte** : *frais d'annulation retenus* (0 = tout rembourser, le montant de l'acompte = tout conserver, entre les deux = le reste est remboursé) et une précision facultative pour le traiteur. Un montant supérieur à l'acompte est refusé.
  2. **Noter le remboursement** (date) une fois fait, par virement ou depuis Stripe.
  3. **Rendre la caution** (confirmation) : une empreinte bancaire Stripe est libérée.
- **Le traiteur est prévenu** à chaque étape (décision, remboursement effectué, caution rendue) et retrouve le résultat dans la carte « Votre acompte » de sa demande annulée.
- Les **frais d'annulation retenus** comptent dans « Encaissé ce mois-ci » de l'écran Finances.
- Une commande annulée **sans argent reçu** n'affiche rien et ne crée aucune tâche. Une décision déjà prise ne peut pas être refaite par un formulaire périmé.
- **Garde-fous** (revue de la PR) :
  - Le statut est relu **dans le verrou** : une commande rouverte pendant l'attente n'enregistre ni décision, ni remboursement, ni caution rendue.
  - Une **retenue illisible ou négative** (« abc », « -10 ») est refusée, jamais prise pour « tout rembourser ».
  - Une **commande réglée** (décision prise ou caution rendue) **ne se rouvre plus** : l'acompte remboursé ne serait sinon déduit une seconde fois d'une facture ; il faut créer une nouvelle demande.
  - Une **caution Stripe encore ouverte** (empreinte ou carte) n'est jamais déclarée rendue sans libération confirmée ; si le paiement en ligne est désactivé, il faut le réactiver pour la libérer.
- Scénario e2e `25-annulation-acompte`.

### Parcours plus professionnel (3.17.0)

Revue du parcours de chaque rôle (traiteur, bureau, préparateur, livreur) : six corrections.

- **Un devis ne part plus « à 0,00 € » sans confirmation.** Si des articles n'ont pas de prix, si la livraison n'est pas chiffrée ou si le total est à 0, la carte « À vous de jouer » propose **« Fixer le prix »** (et « Valider sans devis »), le panneau Statut n'offre plus la case « envoyer aussi le devis », et le panneau Devis de Finances affiche ce qui est à vérifier avec un bouton **« Envoyer quand même »** (confirmation, lignes « à chiffrer » listées). Le serveur refuse l'envoi sans cette confirmation, même sur un formulaire forcé.
- **La frise des neuf étapes tient sur un portable** (de 420 à 640 px de large pour la carte) : toutes les étapes sont visibles, seule l'étape en cours garde son détail. Sur iPhone, elle continue de défiler.
- **Bannière « Installer l'application sur l'iPhone »** (et carte des notifications du traiteur) **seulement à l'accueil** : plus sur la fiche d'une demande, la préparation, la livraison, la reprise, « Confirmer ma commande » ou une nouvelle demande, où elle repoussait l'action sous la ligne de flottaison.
- **Cartes espacées** côté traiteur (« Modifier ma commande », « Messages ») : 24 px comme les autres.
- **Fiche du bureau** : le bouton principal est seul sur sa ligne, les autres (« Fixer le prix », « Refuser »…) sont groupés dessous. Le panneau Statut reste à côté de la carte : la carte donne l'action du moment, le panneau tous les statuts possibles.
- **Acompte et caution** : plus de bouton « Renseigner » au-dessus d'un formulaire déjà ouvert ; le formulaire est direct quand rien n'est saisi, et « Modifier » apparaît une fois renseigné.
- **« Modifier la commande » ne renvoie pas un devis incomplet** : la modification est gardée, mais si des articles n'ont pas de prix (ou la livraison n'est pas chiffrée), le devis n'est pas renvoyé et un message l'explique ; il se renvoie ensuite depuis Finances (« Envoyer quand même » si besoin). Même règle quand le bureau accepte la demande de modification d'un traiteur.
- Scénario e2e `24-parcours-pro`.

### Champs figés et passage à l'action suivante (3.16.0)

- **Champs figés selon l'avancement** (fiche du bureau et administration WordPress ; le serveur refuse aussi un formulaire forcé) :

  | Champs | Modifiables quand |
  |---|---|
  | **Prix** (remise, livraison et reprise, prestations) | En attente, Validée, et Livrée tant que la facture n'est pas établie. Figé en Refusée, Annulée, Clôturée, ou facture établie : le panneau devient une lecture seule avec la raison. |
  | **Montants d'acompte et de caution** | En attente ou Validée. Chaque montant se fige une fois l'acompte ou la caution reçu, et dès la livraison. |
  | **Dates reçu / rendue** | Corrigeables jusqu'à la clôture ; ensuite seule « Caution rendue le » (la caution se rend après la clôture). Rien en Refusée ou Annulée. |
  | **Estimation de la livraison, rappels** | Seulement pour une demande en cours (En attente, Validée, Livrée). |
- **Après une action, on passe à l'action suivante.** Quand il en reste une à faire pour la personne connectée, on arrive directement sur son écran, avec le message de confirmation : après « Valider » sans devis, la fiche s'ouvre sur *Finances* pour l'envoyer ; après « Commande prête », le préparateur passe au *chargement* ; après la livraison, le livreur à la *reprise* ; après le devis envoyé ou un acompte noté, la facture, etc. Le bureau, qui peut aussi préparer et livrer, reste sur la fiche pour les étapes du terrain : la carte « À vous de jouer » lui montre la suite. Sinon (rien d'autre à faire pour cette personne), la page prévue s'affiche comme avant.
- Scénario e2e `23-champs-figes-et-suite`.

### Statuts et parcours remis d'équerre (3.15.0)

- **Le statut ne se choisit plus n'importe comment.** Le panneau Statut de l'application et le sélecteur de l'administration WordPress ne proposent que le statut actuel et ses suites possibles :

  | Statut actuel | Suites possibles |
  |---|---|
  | En attente | Validée, Refusée, Annulée |
  | Validée | En attente, Annulée |
  | Refusée, Annulée | En attente, Validée |
  | Livrée | Clôturée |
  | Clôturée | Livrée (réouverture) |

  « Livrée » et « Clôturée » viennent de la **livraison signée** et de la **reprise** faites dans l'application ; une demande ne passe plus « Livrée » sans livraison, ni « Clôturée » sans reprise (avant, la frise cochait alors des étapes jamais faites). Même un envoi forcé est refusé côté serveur, avec la raison. Les enchaînements se règlent par le filtre `etr_transitions_statut`.
- **Matériel vérifié à la réouverture.** Rouvrir une demande refusée ou annulée (en attente ou validée) réserve de nouveau le matériel : si une quantité manque sur ces dates, le changement est refusé et les articles en cause sont nommés.
- **La frise ne recule plus.** Quand le terrain a commencé (préparation, chargement, livraison) et que l'accord du traiteur est à refaire (commande modifiée, devis à accepter de nouveau, contrat à signer de nouveau), l'étape « Confirmée » reste cochée avec « Accord à refaire : … » et une alerte s'affiche sur la fiche pour toute l'équipe, au lieu de ramener l'étape courante en arrière.
- **Parcours de sept à neuf étapes** selon les fonctions : *Confirmée* (devis, contrat ou acompte activés) et *Facturée* (facture activée) s'ajoutent à Reçue, Validée, Préparée, Chargée, Livrée, Reprise, Clôturée (voir 3.5.0).
- Test unitaire des enchaînements et scénario e2e `22-enchainement-statuts`.

### Le traiteur demande une modification (3.14.0)

- **Espace traiteur › commande validée › « Modifier ma commande »** : le traiteur change des quantités (0 pour retirer un article) et ajoute une précision, puis envoie sa demande. Il peut la corriger tant qu'elle n'a pas été traitée.
- **Bureau** : alerte « Modification demandée » (cloche, iPhone, e-mail de l'équipe) et encadré sur la fiche › Matériel avec le détail. **Accepter et appliquer** reprend « Modifier la commande » (disponibilité vérifiée, préparation conservée, devis renvoyé au choix, traiteur prévenu) ; **Refuser** prévient le traiteur, avec un message facultatif.
- Fonction activable : *Espace traiteur › Fonctions › Le traiteur informé en direct › Demander une modification d'une commande validée* (activée par défaut). Désactivée, le bloc disparaît côté traiteur ; une demande déjà envoyée reste traitable par le bureau.
- Une demande ne s'applique que si la commande n'a pas changé depuis ; sinon le bureau la modifie à la main ou refuse. Tout est noté dans l'historique.

### Modifier une commande validée (3.11.0)

- **Fiche d'une demande validée › Matériel › « Modifier la commande »** (bureau) : changer une quantité, retirer un article (quantité 0) ou en ajouter un, sans repasser la demande « en attente ».
- **Disponibilité vérifiée** sur les dates de la commande : le matériel ajouté ou augmenté doit être disponible, sinon la modification est refusée avec la raison.
- **Préparation conservée ligne par ligne** : ce qui est déjà préparé reste, article par article (jamais plus que la nouvelle quantité) ; les colis comptés sont gardés ; une commande « prête » est rouverte. Les préparateurs et livreurs sont prévenus (« Commande modifiée »).
- **Devis** : si un devis avait été envoyé, case « Renvoyer le devis mis à jour » (cochée) : le traiteur doit l'accepter de nouveau. Sinon le devis est simplement retiré ou marqué à refaire.
- **Traiteur prévenu** (e-mail, cloche, iPhone) avec le détail des changements ; tout est noté dans l'historique. Impossible une fois la commande livrée.

### Santé, données personnelles, contrôle du code (3.10.0)

- **Demandes › Santé** : si ce qui tourne en arrière-plan tourne vraiment. Tâches planifiées (prochaine échéance, dernier passage, retard, planificateur WordPress désactivé), derniers e-mails de l'extension (adresses masquées, échecs signalés), notifications iPhone (OpenSSL, nombre de personnes abonnées, dernier envoi), paiement en ligne (secret du webhook, dernier paiement, dernier appel de Stripe), place prise par les photos, informations serveur. Chaque contrôle est « En ordre », « À surveiller » ou « À corriger ».
- **Choix des notifications côté traiteur** : sur l'écran Notifications de l'espace traiteur, un interrupteur par type de nouvelle (devis, statut, dates, livreur en route, livraison, messages, facture, paiement, relevé, rappels, avis). Une nouvelle décochée n'arrive ni dans la cloche ni sur l'iPhone, pour ce compte seulement.
- **Données personnelles (RGPD)** :
  - **Outils › Exporter / Effacer les données personnelles** de WordPress prennent en charge l'espace traiteur : export du profil et des demandes ; effacement des demandes terminées (avec leurs photos et signatures) et des informations du profil. Sont **conservés, avec la raison indiquée** : factures (10 ans), contrats signés, commandes en cours. Le compte n'est pas supprimé.
  - **Réglages › Données personnelles › Photos et signatures** : durée de conservation (jamais, 12, 24, 36 mois, 5 ans). Les photos de livraison et de reprise et les signatures de réception plus anciennes, d'une commande terminée, sont supprimées chaque jour ; la signature du contrat de location est gardée ; la suppression est notée dans l'historique.
- **Contrôle du code** : chaque pull request passe aussi un contrôle automatique (règles de sécurité WordPress : échappement, entrées, jetons, requêtes SQL ; compatibilité PHP 7.4). Voir `.phpcs.xml.dist`.

### Fiabilité du terrain (3.9.1)

- **Commande modifiée après coup** (repassée « en attente », modifiée par le traiteur) : la préparation et le comptage des colis repartent de zéro, noté dans l'historique. La préparation garde aussi une empreinte des lignes : elle n'est jamais comptée sur un autre article si les lignes changent.
- **Reprises prévues** : elles apparaissent dans la tournée de leur jour même si la livraison n'est pas encore enregistrée (répartition à l'avance, rappel de la veille) ; le livreur voit « Après la livraison » tant que le matériel n'est pas livré.
- **Photos et signatures privées** : jamais gardées dans le cache du téléphone (« no-store »), donc plus lisibles après la déconnexion.
- **Modifications non enregistrées** : envoyer un formulaire de la fiche (statut « Validée », devis…) alors qu'un autre panneau a été modifié sans « Enregistrer » (prix, acompte…) demande confirmation.
- **Historique et messages** : écrits sous un verrou court ; deux enregistrements simultanés (paiement Stripe pendant une livraison, deux messages) gardent chacun leur ligne.

### Cloche dans l'espace traiteur (3.9.0)

- **Cloche dans l'en-tête de l'espace traiteur** (à côté de « Retour au site » et « Se déconnecter » ; lien « Notifications » sur ordinateur), avec le nombre de nouvelles non lues, mis à jour en direct si l'espace est ouvert.
- **Écran Notifications** du traiteur : les nouvelles de ses commandes sur 60 jours, groupées par jour ; toucher une nouvelle ouvre la commande (ou « Confirmer ma commande »).
- **Ce qui y arrive** : devis prêt, demande validée ou refusée, dates de livraison ou de reprise modifiées, livreur en route, matériel livré, message de l'équipe, facture disponible, relevé de casse, caution débitée, rappels (livraison dans trois jours, reprise, relances), **paiement reçu** (acompte, facture, caution : un reçu à chaque paiement en ligne), dossier terminé, demande d'avis.
- Gardées **même sans les notifications sur l'iPhone** ; la fonction « Notifications sur l'iPhone du traiteur » ajoute l'alerte sur le téléphone.
- **Plusieurs comptes par société** : chaque compte de la société reçoit les nouvelles des commandes partagées.
- **Chaque alerte s'affiche** sur l'iPhone avec son bandeau et son son : une nouvelle alerte ne remplace plus en silence la précédente (même demande, notification de test répétée). Une alerte reçue pendant que l'application est à l'écran s'affiche aussi en bandeau dans l'application.
- **Notification de test** : « Envoi… » puis confirmation (ou la raison de l'échec) dès le toucher ; sans réponse après 20 s, un message l'indique.

### Cloche des notifications et alertes de paiement (3.8.0)

- **Cloche dans l'en-tête** de l'application (iPhone) avec le nombre d'alertes non lues ; sur ordinateur, pastille sur le lien « Notifications » du compte. Le nombre monte tout seul quand une alerte arrive pendant que l'application est ouverte.
- **Écran Notifications** : les alertes des 60 derniers jours (60 au plus), groupées par jour, les nouvelles marquées d'un point ; toucher une alerte ouvre la demande. L'ouvrir remet la cloche à zéro. Les réglages de réception sur le téléphone sont en dessous.
- Chaque alerte est **gardée pour toute l'équipe concernée, même sans téléphone abonné**. Un type d'alerte coupé sur la page Notifications (« Ce que vous recevez ») n'arrive ni sur le téléphone ni dans la cloche.
- **Nouvelles alertes du bureau** : demande modifiée par un traiteur, et **commande entièrement confirmée** (devis accepté, contrat signé et acompte reçu : toutes les étapes de « Confirmer ma commande »), une seule fois par commande. S'y ajoutent celles qui existaient : nouvelle demande, annulation, devis accepté, contrat signé, message, paiements, livraison, reprise, incident, avis, stock bas, relances.
- **Paiements** : en plus des paiements en ligne (acompte, solde, caution), le bureau est prévenu quand un collègue note un acompte reçu, une caution reçue ou une facture payée (virement, chèque…), avec le montant et le nom de la personne qui l'a noté. Ces alertes existent maintenant même sans le module Stripe.

### Désinstallation propre (3.7.1)

Quand l'extension est **supprimée** (Extensions › Désactiver › Supprimer) :

- **Toujours retirés** : rôles et droits, réglages et options de l'extension, verrous, données temporaires, tâches planifiées (dont l'estimation des trajets), appareils de notification, cloche, clés Face ID. Avec un cache d'objets (Redis…), les copies en cache sont retirées aussi.
- **Gardés par défaut** : demandes, devis, factures (à conserver 10 ans) et leur **compteur** (pas de numéro en double après une réinstallation), contrats signés, catalogue, packs, catégories, page « Espace traiteur », photos et signatures, informations des profils traiteurs (contact, téléphone, société) et **état des comptes** (un traiteur désactivé le reste). Réinstaller l'extension retrouve tout cet historique.
- **Réglages › Désinstallation › « Tout effacer »** (décochée par défaut) : à la suppression, efface aussi tout ce qui précède, y compris le dossier privé des photos et signatures. Exportez d'abord vos factures. Les **comptes des utilisateurs ne sont jamais supprimés**, ni les produits WooCommerce ou les médias du site.

### Paiement en ligne : mode test sans compte Stripe (3.7.0)

- **Mode test (bac à sable)**, à cocher dans Espace traiteur › Fonctions › Paiement en ligne (Stripe). Aucun compte Stripe ni aucune clé n'est nécessaire.
  - Le bouton de paiement du traiteur mène à une **page de paiement de test du site**, qui imite Stripe : « Payer (simulation) », « Simuler un refus de carte », « Annuler et revenir ». Elle est réservée au traiteur de la demande.
  - Tout le reste se passe comme avec Stripe : acompte noté reçu, retour sur « Confirmer ma commande », empreinte de caution ou carte enregistrée, débit de la casse et libération par le bureau, facture payée et clôture.
  - Un bandeau « Mode test » s'affiche chez le traiteur et dans la fiche, et un rappel apparaît dans l'administration tant que le mode est actif. Aucun argent n'est jamais débité.
  - Le mode test est prioritaire sur les clés : décochez-le avant d'ouvrir le vrai paiement.
- **Pour que le paiement apparaisse chez le traiteur**, il faut :
  - les fonctions « Acompte et caution » et « Paiement en ligne (Stripe) » activées ;
  - une clé Stripe ou le mode test ;
  - un montant d'acompte sur la demande (pourcentage par défaut : Fonctions › Acompte).

  Le traiteur paie depuis « Confirmer ma commande », ou depuis le bloc « Paiement en ligne » de sa demande.
- Nouveau scénario de test `11-paiement-test`.

### « Confirmer ma commande » et audit de sécurité (3.6.0)

- **Page « Confirmer ma commande »** dans l'espace traiteur. Le traiteur fait trois choses dans l'ordre, sur une seule page guidée :
  1. accepter le devis ;
  2. signer le contrat ;
  3. régler l'acompte (par carte si Stripe est prêt, sinon par virement, avec l'IBAN des réglages).

  Seule l'étape du moment est ouverte, et le traiteur revient sur la page après chacune, y compris au retour du paiement. Dans « Actions de votre part », une seule action « Confirmer ma commande (n étapes) ». L'e-mail du devis et les rappels mènent à cette page.
- **Audit de sécurité complet** (`docs/AUDIT-SECURITE.md`). Un seul point corrigé : l'application et l'espace traiteur ne peuvent plus être affichés dans un autre site (protection contre le « clickjacking »). Le reste est vérifié sans défaut : API, formulaires, documents, photos, Stripe, base de données, affichage, comptes, Face ID.
- Nouveau scénario de test `10-confirmer`.

### Processus remis dans l'ordre : confirmation, facture, chargement sans scan (3.5.0)

Le parcours d'une demande suit maintenant l'ordre réel du métier (les étapes s'adaptent aux fonctions activées) :

**Reçue → Validée → Confirmée → Préparée → Chargée → Livrée → Reprise → Facturée → Clôturée**

- **Validation et devis en une fois.** Le bureau a un bouton « Valider et envoyer le devis » (fiche et panneau Statut). Le traiteur reçoit un seul e-mail, qui annonce la validation et joint le devis.
- **Nouvelle étape « Confirmée »** (devis, contrat ou acompte activés) : l'accord du traiteur est complet quand le devis est accepté, le contrat signé et l'acompte reçu.
  - Le bureau voit ce qui manque et le bouton « Noter un paiement reçu ».
  - Le préparateur et le livreur sont **prévenus mais pas bloqués** : leur carte affiche « Pas encore confirmée par le traiteur (…) », et « À préparer » marque ces commandes.
- **Chargement sans scanner.** Le bouton « Tout est chargé (sans scanner) » apparaît sur la fiche, la tournée et l'écran du scanner. « Tout est revenu (sans scanner) » existe aussi pour le retour. Les colis sont notés « comptés sans étiquette » dans l'historique, et le scan reste possible.
- **Facture avant la clôture.** Avec la facture activée :
  - une reprise complète ne clôture plus la demande : l'étape suivante est « Facturée » ;
  - la facture part automatiquement si c'est réglé ainsi (Fonctions › Facture : « dès une reprise complète ») ;
  - la demande se **clôture d'elle-même quand la facture est payée** (marquée payée, ou paiement en ligne). Le bureau peut aussi « Clôturer sans attendre ».

  Sans la facture, rien ne change : clôture à la reprise complète.
- Caution « à rendre » dès la reprise. Filtres du bureau : « À confirmer », « À facturer », « À encaisser ». La frise défile sur iPhone, centrée sur l'étape en cours.
- Nouveau scénario de test `09-processus`, qui suit tout le parcours.

### Revue UI/UX : accessibilité et confort sur iPhone (3.4.1)

Revue faite avec le skill UI/UX Pro Max : 28 écrans des quatre rôles, sur iPhone et sur ordinateur, en mode clair et en mode sombre.
- **Contraste du texte** (4,5:1 au moins) :
  - ambre des « à faire » assombri (#875c0d) ;
  - « Rien de prévu » et les jours hors du mois plus foncés ;
  - en mode sombre, texte foncé sur le filtre choisi, sur les pastilles des onglets et sur les actions du glisser (illisibles avant).
- **Zones tactiles de 44 px** sur écran tactile, sans rien changer à la souris : boutons, filtres, onglets de la fiche, menu, icônes de l'en-tête, champs, quantités (−/+), liens isolés.
- **En-tête sur une seule ligne** sur iPhone dans Safari (plus bas qu'avant).
- **Textes de 12 px au moins** : frise du parcours, types du planning.
- **Champ « Filtrer les articles »** de l'inventaire nommé pour les lecteurs d'écran.
- **Mouvements réduits** (réglage de l'iPhone) : plus d'animations, de transitions de page ni de défilements animés.
- **Nouveau scénario de test** (08-accessibilite), qui bloque une PR si un de ces défauts revient.

### Relances automatiques, écran Finances, tests sur chaque PR, code rangé (3.4.0)

- **Relances automatiques** (Fonctions › Relances automatiques). Chaque jour à 9 h, un rappel par e-mail part au traiteur (et en notification sur son iPhone si elle est activée) pour :
  - un devis sans réponse ;
  - un contrat non signé ;
  - un acompte non reçu avant la livraison ;
  - une facture impayée après l'échéance.

  On règle le délai avant chaque premier rappel, l'intervalle entre deux rappels et le nombre maximal de rappels. Le compteur repart à zéro quand la situation change (nouveau devis, autre facture), et un sujet réglé n'est plus rappelé.
- **Onglet Finances, partie « Rappels au traiteur »** : rappels déjà envoyés, date du prochain, bouton « Relancer maintenant », pause pour une demande. Chaque rappel est noté dans l'historique.
- **Le bureau reste prévenu** d'une reprise en retard et d'un acompte non reçu à 7 jours de la livraison.
- **Écran « Finances » du bureau**, dans le menu, quand le devis, l'acompte ou la facture est activé :
  - les chiffres du mois : chiffre (factures TTC), encaissé (acomptes et factures payées), factures à encaisser, acomptes attendus, cautions détenues ;
  - le chiffre des six derniers mois ;
  - les listes à suivre : factures impayées (« en retard » après l'échéance), acomptes attendus (« livraison proche » à 7 jours), cautions détenues (« à rendre » une fois la demande clôturée), devis en attente d'accord.

  Chaque ligne ouvre l'onglet Finances de la demande. On peut choisir le mois.
- **Tests sur chaque pull request** (`.github/workflows/tests.yml`) :
  - syntaxe PHP (7.4 et 8.3) et tests unitaires ;
  - puis un vrai WordPress (MySQL) piloté par Chromium. Sept scénarios : accès par rôle, parcours bureau → préparateur, prix de la location, relances, couleurs, iPhone, écran Finances.

  En cas d'échec, les captures d'écran sont jointes au résultat sur GitHub. En local : `WP_DIR=… WP_CLI=… bash tests/e2e/installer.sh`, puis `WP_DIR=… node tests/e2e/lancer.js`.
- **Code de l'application de l'équipe rangé par écran** (`includes/gestion/`), sans changement visible.

### Toutes les couleurs dans les réglages (3.3.3)

- Réglages › Couleurs liste maintenant **toutes** les couleurs :
  - application de l'équipe ;
  - espace traiteur (et e-mails) ;
  - **états et planning** (nouveau, pour les deux espaces) : ambre « à faire / en attente », ambre clair, rouge des erreurs, gris des textes secondaires, sauge des livraisons, bleu des reprises.
- Une couleur changée affiche « modifiée · d'origine #… » et un lien **« Remettre par défaut »**. Le bouton **« Remettre toutes les couleurs par défaut »** remet tout d'un coup, après confirmation.
- Une couleur laissée à sa valeur d'origine n'est pas enregistrée.

### Logo à gauche dans l'application (3.3.2)

- Application de l'équipe installée sur iPhone : le logo (ou le nom du site) est aligné à gauche dans l'en-tête, la loupe reste à droite.

### Onglet « Finances » et corrections du parcours (3.3.1)

- L'onglet **Argent** de la fiche devient **Finances**. En tête, le **compte de la demande** :
  - à gauche, le **Prix** : matériel, remise, livraison et reprise, total de la location, plus la casse et la facture une fois établie, avec la source du chiffre (estimation, devis envoyé, devis accepté, facture) ;
  - à droite, les **Règlements** : acompte, caution (garantie, hors reste à payer), prélèvements sur la caution, puis **Reste à payer** ou « Facture réglée » ;
  - dessous, la frise « Où en est-on ».
- **Fixer le prix**, un seul formulaire « Prix de la location » qui se lit comme un calcul :
  - matériel (prix du catalogue) ;
  - remise en % (montant déduit affiché) ;
  - livraison et reprise ;
  - **total recalculé pendant la saisie**.

  Sous la livraison, le **prix conseillé** s'affiche en une ligne avec un bouton « Prendre 140 € » ; le détail est replié dans « Voir le calcul », qui contient aussi « Actualiser l'estimation ». Un seul bouton enregistre : **« Enregistrer le prix »**, avec « Pas encore enregistré » tant qu'une modification attend.
- La suite de l'onglet est rangée en **parties numérotées**, dans l'ordre du travail. Les numéros suivent les fonctions activées.
  1. Fixer le prix
  2. Devis et contrat
  3. Acompte et caution
  4. Après la reprise : casse et facture (la casse avant la facture)
- **Corrections du parcours** :
  - « Refaire la reprise » est proposé au livreur ;
  - le lien « Étiquettes » est proposé au préparateur et au livreur pour réimprimer ;
  - une commande prête sans colis passe l'étape « Chargée » ;
  - le filtre d'étape est gardé dans la recherche et l'export ;
  - « Établir la facture » n'apparaît qu'une fois la facture possible et n'est plus proposé deux fois ;
  - l'écran « À préparer » est rangé dans le bon onglet ;
  - le lien « Cookies » est masqué dans le menu de l'application.

### Parcours clair dans l'application de l'équipe (3.3.0)

- **Parcours en sept étapes** (neuf avec la confirmation et la facture, voir 3.5.0) en tête de chaque fiche : Reçue → Validée → Préparée → Chargée → Livrée → Reprise → Clôturée, chaque étape cochée avec sa date ou son état (« 0 / 255 articles », « 2 / 3 colis scannés », « prévue demain »).
- **« À vous de jouer »** : sous la frise, une seule carte dit à la personne connectée ce qu'elle doit faire maintenant, avec le bon bouton — bureau : « Valider la demande » ou « Refuser » (message au traiteur, confirmation), puis « Clôturer la demande » après une reprise avec écarts, puis « Établir la facture » ; préparateur : « Commencer / Continuer la préparation » ; livreur : « Scanner le chargement », « Livrer », « Reprendre le matériel ». Quand c'est à quelqu'un d'autre : « En attente : la préparation », « le livreur »… Le reste à faire du bureau (devis, acompte, incidents…) est listé dessous (« Aussi à faire ») ; le choix libre du statut reste dans « Changer le statut ».
- **Dans l'ordre** : « Livrer » n'est proposé qu'une fois la commande prête (« Pas encore prête » sinon ; le bureau garde « Livrer quand même », avec confirmation, et l'écran de livraison prévient). Une commande prête dont les colis ne sont pas tous scannés propose d'abord « Charger les colis ».
- **Accueil par métier** : le préparateur arrive sur « À préparer » (en retard, pour aujourd'hui, pour demain, plus tard ; barre de progression ; « Commencer », « Continuer » ; puis « Prêtes, à charger »), avec une pastille pour aujourd'hui et demain ; le livreur sur sa tournée, où chaque arrêt montre « Préparée › Chargée › Livrée » ; le bureau voit en haut de l'accueil les demandes par étape (À valider, À préparer, À charger et livrer, Chez le traiteur, À clôturer), chaque case ouvre la liste filtrée.
- **Écrans guidés** : préparation en 3 étapes numérotées (préparer le matériel, compter les colis, commande prête), livraison en 4 (vérifier le matériel, faire signer, photos, valider), reprise en 4 (compter le matériel rendu, photos, signature, valider). Le scanner s'ouvre sur la bonne commande et le bon mode (« Charger les colis », « Scanner les colis revenus »), numéro prérempli.
- Liens à confirmer (`data-confirmer` sur un lien) ; classe ETR_Parcours (étapes, action du moment, compteurs, écran « À préparer »).

### Bouton des cookies dans l'application (3.2.2)

- Sur téléphone, dans l'application de l'équipe et l'espace traiteur, le bouton flottant des extensions de cookies (CookieYes, Complianz, Cookie Notice, GDPR Cookie Compliance, Borlabs, iubenda, Axeptio, Cookiebot) recouvrait la barre d'onglets : il y est masqué. Le reste du site et l'ordinateur ne changent pas ; le bandeau de première visite s'affiche toujours.
- Le choix des cookies reste modifiable : lien « Cookies » dans la feuille « Plus » (équipe) et icône dans l'en-tête (espace traiteur), qui ouvrent le réglage de l'extension. Sans extension de cookies, le lien n'apparaît pas.

### Contrat et avis Google : corrections de la revue (3.2.1)

- **Nouveau devis pas encore accepté** : le contrat attend l'acceptation (plus de « Signer de nouveau » au-dessus de « Accepter le devis », signature refusée par le serveur) ; on ne signe jamais des montants non acceptés.
- **Paiement en ligne** (réglage « avant le paiement ») : ouvert seulement avec un contrat signé et à jour, quel que soit le statut (une demande en attente avec un acompte renseigné ne peut plus être payée sans contrat).
- **Catalogue** : changer le nom ou la valeur de remplacement d'un produit ne demande plus de nouvelle signature ; seuls les articles, quantités, dates, lieu et montants comptent. Les contrats signés en 3.2.0 restent valables.
- **Signature** : la toile se recale quand le cadre change de taille (barre de défilement, téléphone tourné), le trait reste sous le doigt et le tracé déjà fait est gardé.
- **PDF du contrat** : refusé pour une demande à la corbeille ou en brouillon, et quand la fonction est désactivée.
- **Rapidité** : l'état du contrat est calculé une fois par demande et par page.
- **Avis Google** : le panneau du bureau n'en parle que si l'invitation a vraiment été montrée (lien renseigné).
- Messages du script de signature traduisibles ; paramètre `$filtre` de `ETR_Stripe::a_payer()` documenté.

### Contrat de location signé en ligne, avis Google (3.2.0)

Deux fonctions activables (Espace traiteur › Fonctions), désactivées par défaut.

- **Contrat de location signé en ligne** (« contrat ») :
  - après la validation (et l'acceptation du devis si les devis sont actifs), le traiteur voit « Signer le contrat de location » en tête de sa fiche ; il lit le contrat (matériel et valeur de remplacement, dates, lieu, montant, acompte, caution, conditions de location), indique son nom, signe au doigt et accepte ;
  - le contrat signé est figé : contenu, nom, date et heure, adresse IP, navigateur, empreinte SHA-256 ; le PDF (signature comprise) est envoyé au traiteur et au bureau, téléchargeable par les deux ;
  - si le matériel, les dates, le lieu ou les montants changent, le contrat est « à signer de nouveau » (les versions précédentes sont gardées) ; si la demande change pendant la lecture, la signature est refusée ;
  - réglages : texte des conditions de location (un texte complet est proposé), « contrat à signer avant le paiement en ligne de l'acompte et de la caution » ;
  - bureau : panneau « Contrat de location » et étape « Contrat » dans l'onglet Argent, tâche « Contrat pas encore signé » dans « À faire », notification à la signature.
- **Avis Google après une bonne note** (« avis_google », avec « Avis après l'événement ») :
  - après une note égale ou supérieure au seuil réglé (5, 4 ou 3), le traiteur est invité à laisser aussi un avis sur votre fiche Google ;
  - le lien passe par le site (clic noté, puis redirection vers Google) ; le bureau voit sur la fiche si le traiteur l'a suivi, et les statistiques comptent les traiteurs envoyés vers Google ;
  - réglages : lien « Laisser un avis » de la fiche Google (https), note minimale.
- Extensions : filtre `etr_stripe_peut_payer` (paiement en ligne ouvert ou non), crochet `etr_traiteur_paiement` déjà utilisé par le contrat.

### Dates de livraison et de reprise : seulement les dates possibles (3.1.2)

- **Formulaire du traiteur** : la livraison et la reprise se choisissent dans une liste des seules dates cohérentes avec l'événement (« Samedi 5 décembre · la veille », « … · le jour de l'événement », « … · le lendemain »). Le calendrier de l'iPhone ignorait les limites et laissait choisir une livraison après l'événement. Sans date d'événement, la liste est désactivée ; si l'événement change, une date devenue impossible est retirée.
- **Fiche, « Changer les dates » (bureau)** : même liste, construite côté serveur ; la date actuelle reste proposée même hors limites.
- Le serveur refuse toujours une date incohérente envoyée autrement.
- **Fiches** (traiteur, équipe, administration) : la livraison et la reprise sont dites par rapport à l'événement (« 26 novembre 2026 · la veille de l'événement ») ; sans date choisie, « Le jour de l'événement (27 novembre 2026) » au lieu d'un tiret.

### Comptes traiteurs : uniquement l'espace traiteur (3.1.1)

- Un compte traiteur n'a accès qu'à son espace traiteur, jamais à l'application de l'équipe, même si un rôle d'équipe lui était ajouté (par exemple depuis wp-admin).
- **Connexion à l'application** avec un compte traiteur : message clair, lien vers l'espace traiteur ; un membre de l'équipe utilise son compte d'équipe, avec sa propre adresse.
- **Équipe › Ajouter** : l'adresse d'un compte traiteur est refusée avec un message dédié (« utilisez une autre adresse pour le compte d'équipe »).

### Application : fiche en onglets et « À faire » (3.1.0)

- **Fiche d'une demande en onglets** : Résumé · Matériel · Échanges · Argent (bureau) · Historique. Pastilles sur les onglets (point d'argent à traiter, incident ouvert, message du traiteur sans réponse). Les onglets sont de vrais liens (`?onglet=argent`), changent sans rechargement, restent en haut de l'écran, et le même onglet revient après un enregistrement.
- **Prochaine étape** en tête du résumé (bureau) : demande à étudier (« Valider ou refuser » ouvre le statut), devis à envoyer, acompte ou caution à recevoir, écarts de reprise, facture à établir ou à encaisser, paiement en double, débit à relancer, caution à libérer, incident, message sans réponse ; les autres points sont listés dessous.
- **Argent en un coup d'œil** : montant indicatif et frise devis → acompte → caution → facture. « Acompte et caution » s'affiche en lecture, le formulaire s'ouvre avec « Modifier ».
- **Historique** : les 12 derniers événements, les plus anciens repliés.
- **Accueil du bureau** : liste « À faire » de toutes les demandes en cours, l'urgent d'abord, chaque ligne ouvre la fiche sur le bon onglet.
- **Espace traiteur sur téléphone** : onglets en bas de l'écran (Demandes, Nouvelle, Dispos, Équipe), comme l'application de l'équipe ; l'en-tête garde sa hauteur sur les pages courtes.
- **Fiche du traiteur** : « Actions de votre part » tout en haut (accepter le devis, payer l'acompte, déposer l'empreinte ou enregistrer la carte, régler la facture, donner son avis), chaque bouton mène au bon endroit ; devis, acompte et caution, casse, paiement en ligne et facture réunis dans un seul bloc « Paiement ».
- **Mes demandes** : l'action attendue s'affiche sur la demande dans la liste.
- **Planning sur téléphone** : liste jour par jour (jour de la semaine, journées sans rien masquées, « Rien de prévu aujourd'hui », « Rien de prévu ce mois-ci ») au lieu d'une grille qui débordait ; inchangé sur ordinateur.
- **Carte de tournée** : « Livrer » / « Reprendre » en grand bouton, incident et itinéraire en icônes, « En route · arrivée 10:30 » (icône camion).
- **Menu « Plus »** classé en Terrain, Gestion et Compte ; icônes propres à Statistiques, Équipe, Inventaire et Factures.
- **Demandes** : les deux exports dans un menu « Exporter ».
- **Libellés** : « À préparer : 15 pièces » (préparation), pluriels corrects (articles manquants, quantités libres).
- Extensions : panneaux à placer avec `etr_gestion_fiche_resume`, `etr_gestion_fiche_materiel`, `etr_gestion_fiche_echanges`, `etr_gestion_fiche_argent` ; filtres `etr_gestion_fiche_onglets` et `etr_gestion_taches`. `etr_gestion_fiche` et `etr_gestion_fiche_cote` restent appelés dans le résumé.

### Corrections de la quatrième revue (3.0.5)

- **Stripe** : si le retour du traiteur enregistre déjà la session, le webhook demande à Stripe de renvoyer l'événement (rien n'est perdu si ce retour échoue) ; un paiement en ligne après un règlement noté à la main (facture payée, acompte reçu) est signalé en double, la date n'est pas changée ; la caution ne peut pas être libérée tant qu'un débit attend la réponse de Stripe.
- **Déconnexion de l'application** : faite d'abord sur le serveur ; sans réseau, rien n'est effacé (message) ; les saisies abandonnées et les pages gardées ne sont supprimées qu'une fois la déconnexion réussie.
- **Acompte et caution** : une date que la personne n'a pas touchée garde la valeur écrite entre-temps (Stripe) ; une date changée ou effacée volontairement est respectée.
- **Face ID** : une demande expirée (jeton invalide) ne fait plus reculer le compteur par adresse IP.
- **Créneaux** : une demande « livrée » (même à la main) ne compte plus dans la charge de son jour de livraison ; métadonnées lues en une requête.
- **Espace traiteur** : le retrait des notifications à la déconnexion vaut sur toutes les pages.
- **Appareils** : le nom enregistré est gardé au rattachement automatique.

### Corrections de la troisième revue (3.0.4)

- **Téléphone partagé** : à la déconnexion, seules les saisies de la personne qui part sont comptées et supprimées ; celles d'un collègue restent. Les saisies gardées avant la 3.0.3 (sans auteur) ne partent plus d'office : elles sont signalées et ne partent qu'avec « Réessayer ».
- **Stripe** : un second paiement n'est signalé « à rembourser » qu'une fois réussi (un SEPA en cours n'est pas compté) ; un acompte payé depuis un vieil onglet après le règlement de la facture est signalé en double ; démarrer le paiement du solde ferme la page d'acompte restée ouverte.
- **Caution** : une nouvelle caution repart de zéro (débit en attente, essais), la libération efface le débit en attente ; clé d'idempotence propre au site et à la caution.
- **Facture** : sans la fonction « casse », le débit de caution est déduit de la facture ; avec, la part non déduite est indiquée « hors facture » sur la fiche.
- **Compteur de factures** : un changement du prochain numéro impossible pendant une numérotation est signalé dans les réglages.
- **Face ID** : essais par adresse IP comptés de façon atomique, avant la vérification, par quart d'heure fixe.
- **Espace traiteur** : Cmd/Ctrl-clic sur « Se déconnecter » laissé au navigateur.

### Corrections de la seconde revue (3.0.3)

- **Terrain** : une saisie refusée par le serveur n'est plus envoyée une seconde fois ; une saisie laissée par une autre personne sur un téléphone partagé ne bloque plus les envois de la personne connectée ; déconnexion : un seul déroulé même si l'on touche plusieurs fois, 8 s d'attente au plus.
- **Téléphone partagé** : les pages gardées sont effacées dès qu'une page arrive d'un autre compte (renvoi vers l'espace traiteur, accès refusé) ; les bons imprimables n'y touchent pas.
- **Stripe** : le webhook ne demande un renvoi qu'en cas de panne passagère (un paiement SEPA en traitement est acquitté) ; débit de caution : une seule clé par demande, sans le montant ; après une coupure, seul le même montant peut être relancé ; un débit « en traitement » est relu, jamais recréé.
- **Face ID** : envoyer le numéro d'une autre personne ne bloque plus son Face ID (blocage par compte seulement pour une clé enregistrée de ce compte).
- **Stock** : après une reprise avec écarts, les manquants restent comptés « chez les traiteurs ».
- **Notifications** : le nom de l'appareil et la date sont gardés au rattachement automatique.
- **Itinéraires** : `ETR_Terrain::urls_itineraire_tournee()` renvoie tous les tronçons.

### Version 3.0.0 : couleurs, logistique, traiteur, stock, facturation, Stripe

Tout s'active et se règle dans **Espace traiteur › Fonctions** (couleurs : **Réglages › Couleurs**). Les fonctions qui changent le parcours du traiteur, envoient des e-mails ou touchent à l'argent sont désactivées par défaut.

**Couleurs** (Réglages) : couleur principale, menu/en-tête et fond de l'application de l'équipe ; couleur principale, menu et texte de l'espace traiteur (aussi utilisées par les e-mails). Nuances calculées, barre d'état de l'iPhone et écrans de démarrage assortis ; mode sombre inchangé ; retour aux couleurs d'origine.

| Groupe | Fonction | Par défaut | En bref |
|---|---|---|---|
| Logistique | Volume du camion | activée | Volume par produit (Inventaire), part du camion sur chaque demande, alerte plusieurs trajets (comptés dans l'estimation), volume à charger sur la tournée. Réglages : volume du camion, remplissage utile. |
| | Créneaux | désactivée | Le traiteur choisit un créneau de livraison et de reprise ; limite par créneau et par jour ; affiché sur la fiche et la tournée. |
| | Tournée optimisée | activée | « Optimiser l'ordre de passage » : par créneau, puis au plus court depuis le dépôt (plus proche voisin + 2-opt). |
| Traiteur | Packs | activée | Espace traiteur › Packs : quantités fixes ou par invité, ajoutées en un clic dans la limite du disponible. |
| | Quantités suggérées | activée | « Quantité conseillée par invité » (produits) × nombre d'invités. |
| | Calendrier des disponibilités | activée | Écran « Disponibilités » : quantité libre jour par jour d'un article. |
| | Plusieurs comptes par société | désactivée | « Mon équipe » : collaborateurs invités par le traiteur, demandes partagées, retrait d'accès. |
| | Avis après l'événement | désactivée | Invitation après la clôture, note sur 5 et commentaire, bureau prévenu, moyenne dans les statistiques. |
| Stock | Historique de casse | activée | Casse et manquants par article sur 12 mois, « à racheter » au-delà d'un seuil. |
| | Inventaire | activée | Onglet « Inventaire » : comptage au téléphone, écart avec l'attendu, correction du stock. |
| | Alertes de stock bas | désactivée | Quantité libre sous un seuil dans les semaines à venir : encart du catalogue et notification quotidienne. |
| Argent | Facture finale | désactivée | Numéro chronologique sans trou (préfixe-année-numéro), contenu figé, TVA, acompte déduit, PDF au traiteur, « payée le », onglet « Factures ». Réglages : émetteur, SIRET, TVA, prix TTC ou HT, mentions, IBAN. |
| | Export comptable | désactivée | CSV du mois pour Excel ou le logiciel comptable. |
| | Paiement en ligne (Stripe) | désactivée | Acompte et solde par Stripe Checkout ; caution par empreinte bancaire (7 jours au plus, proposée 6 jours avant la livraison) ou carte enregistrée ; libérer ou débiter depuis la fiche ; libération automatique après une reprise complète ; webhook signé. Clés : Fonctions › Paiement en ligne (la clé secrète n'est jamais réaffichée). |

**Stripe, mise en place** : clé secrète (Développeurs › Clés API), puis un webhook vers `…/wp-json/etr/v1/stripe/webhook` avec l'événement `checkout.session.completed`, et son secret de signature. Essayez d'abord avec une clé de test (`sk_test_…`).

**Tests automatiques** : `php tests/executer.php` (sans WordPress), lancés avant chaque déploiement.

### E-mails mis en page (2.9.0)

- **Tous les e-mails du plugin** (invitations, mots de passe, nouvelle demande, statut, rappels, messages, devis, bon de livraison, relevé, relances, e-mail de test) partent en **HTML aux couleurs du site** : logo (celui de la page de connexion, sinon du site), titre, salutation, informations de la demande en tableau, liste des articles, message de l'équipe encadré, **boutons** d'action (avec l'adresse en clair dessous), pied de page. Lisible sur iPhone, Gmail et Outlook (mise en page en tableaux, styles en ligne).
- **Version texte** toujours jointe (messageries sans HTML, filtres anti-indésirables).
- **Aperçu** : Réglages › E-mails › « Voir un aperçu des e-mails ». Désactivable (Fonctions › « E-mails mis en page ») : retour au texte simple.
- Personnalisation : filtres `etr_mail_couleurs` et `etr_mail_pied`. Les e-mails des autres extensions ne sont pas touchés.

### Estimation du prix de la livraison (2.8.0)

Sur chaque demande, **pour le bureau et l'administration seulement** (jamais le traiteur, ni les préparateurs et livreurs) : panneau « Tarification » de la fiche dans l'application, et boîte « Estimation de la livraison » dans l'administration WordPress. Fonction activable (Espace traiteur › Fonctions, activée par défaut).

- **Distance par la route** entre l'adresse de départ (par défaut *Frolois 54140*, modifiable dans Fonctions en cas de déménagement) et le lieu de livraison de la demande. Adresses : Base Adresse Nationale (api-adresse.data.gouv.fr) ; itinéraire : Géoplateforme IGN (data.geopf.fr), sinon OSRM, sinon vol d'oiseau × 1,3 (signalé). Services publics gratuits, sans clé.
- **Calcul** (camion 20 m³ avec hayon, gazole) : deux allers-retours (livraison puis reprise) ; gazole (14 L/100 km × **prix réel du marché** : moyenne des stations à moins de 30 km du dépôt, sinon du département, sinon de la France, d'après les données publiques « Prix des carburants » de data.economie.gouv.fr, mise à jour toutes les 6 heures ; ou prix saisi, 2,00 €/L par défaut, aussi utilisé si le prix du marché est indisponible) ; usage du camion (0,20 €/km : entretien, pneus, assurance, amortissement) ; personnel (temps de route + 30 min sur place à chaque passage, 30 €/h, 1 personne) ; autres frais ; **prix conseillé** = coût + marge (20 %), arrondi aux 5 € supérieurs, avec un minimum possible. Tous ces paramètres sont réglables.
- **« Utiliser ce prix »** reporte le montant dans les frais de livraison (à enregistrer) ; « Recalculer » relance le calcul.
- **Rapide** : calcul lancé juste après l'envoi de la demande, puis gardé tant que le lieu et le départ ne changent pas ; après un échec des services, nouvel essai au bout de 30 minutes ; une approximation à vol d'oiseau est retentée le lendemain.

### Dates cohérentes et sélecteur de dates (2.7.1)

- **Règles** (vérifiées dans le formulaire et sur le serveur) : événement à venir ; livraison au plus tard le jour de l'événement, au plus tôt 7 jours avant ; reprise au plus tôt le jour de l'événement, après la livraison, au plus tard 7 jours après. Écarts réglables : filtres `etr_jours_livraison_avant` et `etr_jours_reprise_apres`.
- **Sélecteur** : calendrier limité aux jours possibles, date écrite en toutes lettres (« Samedi 5 décembre 2026 »), raccourcis « La veille », « Le jour même », « Le lendemain », message d'erreur sous le champ. Si l'événement change, une livraison ou une reprise devenue impossible est retirée, avec un message.
- **Corrections** : devis figé à l'envoi (PDF et acceptation sur le montant envoyé ; retiré s'il n'est pas encore accepté et que la demande ou le tarif changent) ; matériel en réparation compté par demande (une reprise refaite ne remet jamais en stock la casse d'une autre demande) ; acompte de 1 000 € ou plus bien relu ; deux dates changées ensemble : tout ou rien ; relance d'acompte réarmée si la livraison est déplacée ; bon de livraison réglable par filtre ; notifications du traiteur seulement avec des permaliens ; l'historique note de nouveau les modifications du traiteur.

### Fonctions activables (2.7.0)

Chaque fonction ci-dessous s'active ou se désactive dans **Espace traiteur › Fonctions**. Désactivée, elle disparaît de l'application de l'équipe et de l'espace des traiteurs, et ses routes sont refusées. Ses données sont gardées. Les fonctions qui touchent à l'argent ou envoient des e-mails nouveaux sont désactivées par défaut.

| Fonction | Par défaut | Ce qu'elle fait |
|---|---|---|
| Déplacer une livraison ou une reprise | activée | Planning : glisser l'étape sur un autre jour (ordinateur) ; fiche : panneau « Changer les dates » (téléphone). Stock vérifié sur la nouvelle période, dates cohérentes avec l'événement, traiteur prévenu. |
| Matériel en réparation | désactivée | La casse constatée à la reprise sort du stock disponible (une reprise refaite ne compte que la différence). Écran Catalogue : « Remis en stock ». |
| Notifications sur l'iPhone du traiteur | activée | Espace traiteur installé : carte « Être prévenu sur cet iPhone ». Demande validée ou refusée, devis prêt, livreur en route, livré, clôturé, message, date déplacée. Service worker dédié (`/gestion-traiteur/sw-traiteur.js`, sans cache), abonnement par admin-ajax avec jeton. |
| « En route » | activée | Tournée : le livreur touche « En route » et choisit le temps de trajet ; le traiteur reçoit l'heure d'arrivée (e-mail et notification) et la voit dans son suivi. |
| Messages par demande | activée | Fil de discussion bureau ↔ traiteur sur la fiche ; chaque message prévient l'autre partie (e-mail, notification ; type « Message d'un traiteur » réglable par le bureau). |
| Commander à nouveau | activée | Le traiteur reprend une ancienne demande : événement, lieu, compléments et matériel préremplis, dates à choisir. |
| Devis PDF et acceptation en ligne | désactivée | Le bureau envoie le devis (PDF joint : matériel, remise, livraison, total, acompte) ; le traiteur l'accepte dans son espace en cochant les conditions générales (adresse et validité dans Fonctions). Nom, date, heure et adresse IP gardés ; bureau prévenu. Un devis renvoyé doit être accepté à nouveau. |
| Acompte et caution | désactivée | Montants demandés, dates de réception (et de restitution de la caution), visibles par le traiteur et sur le devis. Pas de paiement en ligne : les traiteurs n'ont pas accès au panier. |
| Casse et manquants facturés | désactivée | Après une reprise avec écarts : montant au « Prix de remplacement (casse) » du produit (WooCommerce › Inventaire), relevé PDF envoyé par le bureau, téléchargeable par le traiteur. |
| Relances automatiques | désactivée | Chaque jour à partir de 9 h : devis sans réponse après 3 jours (e-mail au traiteur, une fois), reprise en retard et acompte non reçu à 7 jours de la livraison (notification au bureau). |
| Statistiques du terrain | activée | Onglet Statistiques : livraisons et reprises par livreur, taux de casse et de manquants, incidents par type, sur 12 mois. |
| Connexion par Face ID | activée | Désactivée : bouton masqué, clés refusées (gardées). |
| Bon de livraison PDF | activée | Désactivé : plus d'e-mail ni de téléchargement du bon signé. |

Les devis, relevés et bons ne sont servis qu'au traiteur de la demande et au bureau (`?etr_document=devis|releve&id=…`).

### Espace traiteur installable, suivi détaillé (2.6.0)

- L'**espace traiteur s'installe sur l'iPhone** du traiteur (Safari › Partager › « Sur l'écran d'accueil ») : manifeste dédié (nom, icône, plein écran), aide à l'installation affichée dans Safari tant que ce n'est pas fait.
- **Suivi de la commande** sur la fiche de chaque demande : matériel préparé (heure), en route (premier colis chargé), livré (heure, personne qui a réceptionné), repris (complet ou écarts) ; dates prévues de livraison et de reprise tant qu'elles ne sont pas faites. Lien vers le **bon de livraison signé**.

### Connexion par Face ID (2.5.0)

- **Activer** : dans l'application, menu › « Connexion par Face ID » › « Activer Face ID sur cet appareil » (une invitation le propose aussi). L'iPhone crée une **clé d'accès** pour le site, gardée dans le trousseau et protégée par Face ID ; le site n'en garde que la partie publique. Aucune donnée du visage n'est transmise.
- **Se connecter** : « Se connecter avec Face ID » sur l'écran de connexion, sans identifiant ni mot de passe. Le mot de passe reste valable.
- **Gérer** : liste des appareils (ajout, dernière utilisation), « Retirer ».
- **Sécurité** (norme WebAuthn, vérifiée sur le serveur, sans dépendance) : défi à usage unique (5 min), origine et domaine du site, présence et vérification de l'utilisateur (Face ID) exigées, signature ES256 ou RS256, compteur anti-clonage, accès à l'application vérifié à chaque connexion (un accès retiré bloque aussi Face ID), essais limités par adresse IP.

### Tournées réparties, bon de livraison signé (2.4.0)

- **Répartition des tournées** (bureau, écran Tournée) : chaque livraison ou reprise est confiée à un livreur (il est prévenu), et l'**ordre de passage** se règle avec ↑ ↓. Un livreur voit **ses étapes** et celles **à répartir** ; sa pastille et ses rappels de la veille ne comptent que celles-ci. « Commande prête » ne prévient que le livreur de la livraison (tous s'il n'y en a pas encore).
- **Itinéraire de la tournée** : toutes les étapes dans l'ordre, en un toucher (Google Maps, départ de la position actuelle) ; l'itinéraire de chaque étape reste disponible (Plans).
- **Bon de livraison signé (PDF)** : matériel livré, colis, date et heure, livreur, personne qui a réceptionné, **signature** et **photos**. Envoyé automatiquement au traiteur par e-mail (pièce jointe) dès la livraison, téléchargeable depuis la fiche (équipe) et depuis l'espace traiteur (le traiteur de la demande uniquement). Généré par le plugin, sans dépendance (extension GD pour la signature et les photos).
- L'heure des rappels de la veille se règle avec le filtre `etr_heure_rappel_veille` (17 par défaut).

### Notes, incidents, recherche, préférences (2.3.0)

- **Notes de l'équipe** sur chaque demande (fiche) : visibles seulement par l'équipe, jamais par le traiteur ; ajoutées sans recharger la page, gardées sur le téléphone sans réseau.
- **Signaler un incident** (casse, retard, accès impossible, matériel manquant, autre) avec description et photos, depuis la fiche ou la tournée ; le bureau est notifié tout de suite. Le panneau « Incidents » liste les incidents ouverts d'abord ; le bureau les marque résolus. Fonctionne aussi hors connexion.
- **Recherche globale** (loupe de l'en-tête, ou « Rechercher » dans le menu) : demandes par n°, événement, traiteur, lieu ou contact ; traiteurs pour le bureau ; raccourci vers le scanner.
- **Préférences de notifications** : sur la page Notifications, un interrupteur par type d'alerte reçu (nouvelle demande, livrée, reprise, incident, commande prête, rappels…).

### Notifications (iPhone)

- Sur iPhone (iOS 16.4 ou plus), elles fonctionnent dans l'application **installée sur l'écran d'accueil**. Chacun les active depuis la cloche (page *Notifications*) : l'iPhone demande l'autorisation, puis une notification de test arrive. Une invitation à les activer s'affiche dans l'app tant que la personne n'a pas répondu. Elles marchent aussi sur ordinateur (Chrome, Edge, Firefox, Safari).
- Envoi standard Web Push : messages chiffrés pour chaque appareil (RFC 8291), signés par le site (VAPID, RFC 8292). Rien à configurer, aucun service tiers ni dépendance : il suffit de l'extension PHP OpenSSL. Les clés du site sont créées au premier usage.
- La personne qui fait l'action n'est jamais notifiée. Toucher une alerte ouvre la demande. Un appareil désactivé ou désinstallé est retiré automatiquement. L'envoi se fait après l'affichage de la page, sans la ralentir.
- Sécurité : envoi uniquement vers les services de notification connus (Apple, Google, Mozilla, Microsoft) ; enregistrement par l'API `etr/v1/notifications/` réservé à l'équipe connectée, avec jeton.

### Terrain : préparation, étiquettes, tournées (2.0.0)

Le parcours d'une commande validée, entièrement sur le téléphone :

1. **Préparation** (préparateurs) : depuis la fiche, « Préparer » ouvre la liste du matériel. Un toucher coche une ligne (tout est prêt), les boutons − / + règlent une quantité partielle ; chaque changement est enregistré aussitôt. On indique le **nombre de colis**, puis « Commande prête » : les livreurs reçoivent une notification. Une commande incomplète demande confirmation et le manque est noté dans l'historique.
2. **Étiquettes QR** : une par colis, planche A4 de 8 étiquettes (99 × 67 mm, type Avery L7165) avec le colis (2 / 5), le traiteur, l'événement, la date et le lieu de livraison.
3. **Scanner** (onglet) : la caméra lit les étiquettes, en mode « Chargement » ou « Retour ». Chaque colis est compté une fois (« 3 / 5 chargés »), avec un son et un message ; une étiquette d'une autre commande ou périmée est refusée. Saisie manuelle possible si l'étiquette est abîmée. Lue avec l'appareil photo de l'iPhone, l'étiquette ouvre la page du colis avec les mêmes boutons.
4. **Tournée** (livreurs, onglet par défaut) : livraisons et reprises du jour (jour suivant / précédent), adresse avec bouton **Itinéraire** (Plans), téléphone du contact cliquable, état de la préparation et des colis.
5. **Livraison** : nom de la personne qui réceptionne, **signature au doigt**, photos (réduites sur le téléphone avant l'envoi), remarque. La demande passe en « Livrée » ; le bureau reçoit une notification et le traiteur l'e-mail habituel.
6. **Reprise** : pour chaque article, quantité rendue et cassée (tout est prérempli), photos, remarque, signature facultative. Sans écart, la demande est clôturée ; sinon elle reste « Livrée » avec le détail des écarts et le bureau est prévenu. Une reprise peut être refaite (matériel retrouvé).
7. **Rappels de la veille** (vers 17 h) : « Demain : 2 livraisons, 1 reprise » aux livreurs, « À préparer pour demain : … » aux préparateurs pour les commandes pas encore prêtes.

La fiche d'une demande affiche en tête le **Suivi** (préparation, colis, livraison, reprise) et les actions possibles selon le rôle, puis les comptes rendus (signature, photos, écarts).

- **Droits** vérifiés par l'API (`etr/v1/terrain/`) : préparation par les préparateurs, livraison et reprise par les livreurs (le bureau peut tout faire), seulement sur les demandes visibles et au bon statut.
- **Photos et signatures** : rangées dans `wp-content/uploads/etr-prive/` (accès direct bloqué par un `.htaccess` Apache, noms aléatoires), servies uniquement par l'application à l'équipe qui voit la demande, supprimées avec la demande. Sur un serveur Nginx, ajouter une règle `location ^~ /wp-content/uploads/etr-prive/ { deny all; }`.
- **Bibliothèques** (dans `assets/vendor/`, licences jointes) : *QR Code Generator* (MIT) pour les étiquettes, *jsQR* (Apache 2.0) pour la lecture, chargée seulement sur l'écran Scanner.

### Feuille de route

1. ✅ Rôles et application installable (1.8.0).
2. ✅ Notifications sur l'iPhone (1.9.0) : nouvelle demande et demande annulée pour le bureau ; commande validée, puis annulée ou refusée, pour les préparateurs et les livreurs.
3. ✅ Préparation (2.0.0) : liste à cocher sur le téléphone, colis, étiquettes QR, scan au chargement et au retour.
4. ✅ Tournées (2.0.0) : livraisons et reprises du jour, itinéraire, signature, photos, comptage des retours et de la casse, rappels de la veille.

## Page de connexion

Écran en deux panneaux, dans l'esprit du site : à gauche une grande photo d'ambiance avec une accroche, à droite le logo, un titre en serif italique et un formulaire épuré (bouton « Afficher » le mot de passe, état de chargement, messages clairs). Les écrans « Mot de passe oublié » et « Choisir votre mot de passe » reprennent la même présentation. Adapté au mobile (la photo devient un bandeau).

- **Plein écran** par défaut : la page de connexion occupe toute la fenêtre, sans l'en-tête ni le pied de page du site, avec un lien « Retour au site ». Désactivable dans les réglages (l'espace connecté a son propre réglage, voir ci-dessus).
- **Logo et photo automatiques** : sans choix dans les réglages, le plugin utilise le logo du site (logo du thème, logo Elementor, ou fichier `maison-aname-logo1` de la médiathèque) et une photo d'ambiance du site (`location-art-de-la-table-mariage-nancy`, puis d'autres photos de la page d'accueil, l'image d'une catégorie de produits ou l'image de la page d'accueil). Filtres `etr_logos_par_defaut` et `etr_photos_par_defaut`.
- *Espace traiteur › Réglages › Page de connexion* : choisir un autre **logo** ou une autre **photo** dans la médiathèque ; l'image utilisée par défaut y est affichée.
- Polices : celles du site si elles sont chargées par le thème (Ethic Serif, Cormorant Garamond, Roboto), sinon des polices proches.
- Le titre de page du thème est masqué sur l'écran de connexion.
- Filtre `etr_slogan_connexion` pour changer l'accroche.

## Comptes traiteurs : aucun accès à WordPress

Les traiteurs sont techniquement des utilisateurs WordPress (rôle « Traiteur »), pour profiter de la sécurité de WordPress (mots de passe chiffrés, sessions), mais **ils n'ont accès qu'à leur espace** :

- **Connexion uniquement sur la page Espace traiteur.** Sur `wp-login.php`, le « Mon compte » WooCommerce ou XML-RPC, la connexion d'un traiteur est refusée, avec le même message que le mot de passe soit juste ou faux.
- **Choix du mot de passe et mot de passe oublié dans l'espace** : les liens envoyés par e-mail mènent à l'espace traiteur, jamais aux écrans WordPress (y compris si la demande part de `wp-login.php`). Liens valables 24 h et utilisables une seule fois.
- **Tentatives limitées** : après 5 échecs, le couple adresse IP + identifiant est bloqué 15 minutes, sans gêner les autres traiteurs.
- **Rien d'autre** : pas d'administration (`/wp-admin` renvoie vers l'espace, le rôle n'a même pas le droit « lecture »), pas de barre d'admin, pas de « Mon compte », panier, paiement ni commande WooCommerce, pas d'API WordPress (sauf la Store API publique nécessaire à l'affichage du site), pas de mots de passe d'application.
- **Désactivation** depuis *Espace traiteur › Traiteurs* : le traiteur est déconnecté immédiatement et ne peut plus se reconnecter ; ses demandes sont conservées.

## Disponibilités

- Le **stock total** d'un article est sa « Quantité possédée » (voir plus haut). 0 = indisponible (ex. : en réparation).
- Le matériel est bloqué de la **date de livraison** (ou du jour J) jusqu'à la **date de reprise** (ou au jour J).
- Les demandes **En attente**, **Validée** et **Livrée** bloquent le matériel. Une demande **Refusée**, **Annulée** ou **Clôturée** le libère.
- Le contrôle est fait deux fois : à l'affichage (mise à jour dès le choix des dates) et à l'envoi (le serveur refuse toute quantité supérieure à ce qui reste).
- Dans l'admin, la fiche d'une demande indique pour chaque article ce qui reste disponible sur la période, hors cette demande, et signale en rouge un manque.
- Calcul prudent : toute demande dont la période chevauche celle demandée est déduite, même si elles ne se chevauchent pas entre elles.

## Notifications e-mail

**Vérifier que le site envoie bien ses e-mails** : *Espace traiteur › Réglages › E-mails* affiche l'adresse d'expédition utilisée et propose « Envoyer un e-mail de test ». Si l'envoi échoue, la raison technique est affichée (aussi après une invitation qui n'est pas partie). Si l'envoi réussit mais que rien n'arrive (indésirables compris), l'hébergement n'envoie pas les e-mails de façon fiable : installer une extension SMTP (WP Mail SMTP, FluentSMTP…) reliée à une vraie boîte d'envoi.

**Un lien « choisir mon mot de passe » est refusé** : l'écran dit pourquoi (déjà utilisé ou remplacé par un plus récent, expiré, compte sans accès). *Espace traiteur › Réglages › E-mails › Tester les liens de mot de passe* vérifie qu'un lien tout juste créé est accepté. Les liens et les connexions sont toujours vérifiés dans la base de données : un cache d'objets (LiteSpeed Cache, Redis…) qui garderait une ancienne copie des comptes ne peut plus les faire refuser. Le *Journal des liens* (même page) montre chaque clé créée, chaque lien ouvert (accepté ou refusé) et chaque connexion, avec l'heure et l'extension ou la fonction à l'origine : on voit ce qui a remplacé une clé.


| Événement | Destinataire |
|---|---|
| Nouvelle demande | Équipe (e-mail des réglages, sinon e-mail d'administration du site) |
| Demande annulée par le traiteur | Équipe |
| Changement de statut | Traiteur concerné |
| Rappel de livraison (J-3) et de reprise (lendemain de l'événement) | Traiteur concerné |

Les rappels concernent les demandes validées ou livrées (pour la livraison, uniquement les demandes validées). Sans date de livraison, la date de l'événement est utilisée. Ils sont traités toutes les heures par WP-Cron, selon le fuseau horaire du site, avec une seule expédition réussie par date. Un échec est retenté le jour même et journalisé. WP-Cron nécessite des visites ou un déclenchement externe ; il ne rattrape pas les rappels dont la journée est passée.

Pour changer le destinataire côté équipe :

```php
add_filter( 'etr_email_equipe', fn() => 'logistique@exemple.fr' );
```

## Statistiques

Dans l'espace de gestion, l'onglet **Statistiques** regroupe les demandes validées, livrées et clôturées par mois d'événement, et classe les traiteurs par montant indicatif et les articles par quantité. Les prix sont ceux du catalogue actuel ; les frais non renseignés et besoins hors catalogue ne sont pas connus. Ce n'est pas un chiffre d'affaires encaissé. Les demandes sans date d'événement valide sont exclues.

Les articles complets sont classés par nombre de demandes actives, présentes ou futures, dont les périodes chevauchantes atteignent le stock actuel. Ce calcul prudent ne constitue pas un historique des ruptures.

## Personnalisation (hooks)

- `etr_statuts` : modifier la liste des statuts.
- `etr_champs_demande` : ajouter ou retirer des champs du formulaire.
- `etr_email_equipe` : destinataire(s) des e-mails côté équipe.
- `etr_statuts_reservant` : statuts qui bloquent le matériel.
- `etr_source_woocommerce` : forcer ou désactiver l'utilisation des produits WooCommerce.
- `etr_catalogue` : filtrer la liste des articles proposés.
- `etr_routes_api_traiteurs` : routes de l'API REST autorisées aux traiteurs connectés.
- `etr_migrations` : étapes de migration (par version).
- `etr_app_nom`, `etr_app_nom_court` : nom de l'application installée (« Gestion » sous l'icône).
- `etr_nom_site` : nom du site dans les e-mails et l'application (par défaut, le titre du site sans son slogan : « Maison Anamé »).
- `etr_gestion_slug` : adresse de l'espace de gestion (`gestion-traiteur` par défaut).
- `etr_prix_unitaire` : prix unitaire utilisé pour le chiffrage indicatif d'une demande (`$prix, $article_id`).
- Actions : `etr_demande_creee`, `etr_demande_annulee`, `etr_statut_change` (`$id, $ancien, $nouveau`), `etr_reponse_modifiee` (`$id, $message`), `etr_tarif_change` (`$id, $tarif`).
- `etr_export_csv` : lignes d'un export CSV avant écriture (`$lignes, $type` : demandes, articles ou planning).
- `etr_bon_signatures` : libellés des signatures en bas des bons (`$signatures, $type, $id`).
- Historique : `ETR_Historique::ajouter( $id, $type, $texte )` pour journaliser un événement personnalisé.

## Structure

```
espace-traiteur.php                       Fichier principal : version (`ETR_VERSION`), chargement des classes, démarrage
uninstall.php                             Nettoyage à la désinstallation

includes/functions.php                    Fonctions utilitaires : statuts, dates, lignes d'une demande, disponibilités, droits
includes/catalogue.php                    Catalogue : produits WooCommerce ou catalogue interne
includes/class-etr-post-types.php         Types de contenus (demandes, catalogue, catégories)
includes/class-etr-installer.php          Activation, rôles, page, catégories
includes/class-etr-migrations.php         Migrations de la base après mise à jour
includes/class-etr-modules.php            Fonctions activables (Espace traiteur › Fonctions)
includes/class-etr-cli.php                Commandes WP-CLI (`wp espace-traiteur …`)

includes/class-etr-access.php             Accès : traiteurs tenus hors de wp-admin, WooCommerce et API
includes/class-etr-comptes.php            Comptes traiteurs : connexion, mot de passe oublié, choix du mot de passe
includes/class-etr-traiteurs.php          Page « Traiteurs » : création, invitation, désactivation
includes/class-etr-equipe.php             Rôles de l'équipe (bureau, préparateur, livreur), page Équipe
includes/class-etr-equipe-acces.php       Connexion et mot de passe dans l'application de l'équipe
includes/class-etr-cles-acces.php         Connexion par Face ID / Touch ID (clés d'accès)
includes/class-etr-journal-liens.php      Journal des liens « choisir mon mot de passe »
includes/class-etr-rgpd.php               Export et effacement des données d'un traiteur

includes/class-etr-frontend.php           Espace traiteur (shortcode) : demande, modification, suivi
includes/class-etr-traiteur-direct.php    Le traiteur informé en direct : messages, « en route », commander à nouveau
includes/class-etr-traiteur-plus.php      Espace traiteur : fonctions activables (packs, suggestions, avis, disponibilités…)
includes/class-etr-confirmation.php       Page « Confirmer ma commande » (devis, contrat, acompte)

includes/class-etr-gestion.php            Application de l'équipe (`/gestion-traiteur/`)
includes/gestion/trait-*.php              Un fichier par écran de l'application : tableau, demandes, planning, catalogue, traiteurs, équipe, exports
includes/class-etr-fiche.php              Fiche d'une demande : onglets, prochaine étape, finances
includes/class-etr-parcours.php           Parcours d'une demande en sept étapes
includes/class-etr-terrain.php            Écrans du terrain : tournée, préparation, retours
includes/class-etr-operations.php         Opérations du terrain : préparation, colis, scans, livraison, reprise, verrou de commande
includes/class-etr-ajustement.php         Modifier une commande validée (bureau) et demande de modification du traiteur
includes/class-etr-pwa.php                Application installable : manifeste, service worker, hors ligne

includes/class-etr-devis.php              Devis PDF, acompte, casse
includes/class-etr-contrat.php            Contrat de location signé en ligne
includes/class-etr-facture.php            Facture finale numérotée, export comptable
includes/class-etr-finances.php           Écran « Finances » du bureau
includes/class-etr-stripe.php             Paiements Stripe : acompte, solde, caution
includes/class-etr-stripe-simulation.php  Paiement en ligne : mode simulation sans compte Stripe
includes/class-etr-relances.php           Relances automatiques
includes/class-etr-estimation.php         Estimation du prix de la livraison

includes/class-etr-materiel.php           Matériel et planning : dates déplaçables, matériel en réparation
includes/class-etr-stock-plus.php         Stock : inventaire, historique de casse, alertes de stock bas
includes/class-etr-logistique.php         Logistique : volume du camion, créneaux, tournée optimisée
includes/class-etr-bons.php               Bons de préparation et de retour imprimables
includes/class-etr-bon-livraison.php      Bon de livraison signé (PDF)
includes/class-etr-fichiers.php           Fichiers privés : photos et signatures
includes/class-etr-pdf.php                Générateur de PDF sans dépendance

includes/class-etr-notifications.php      E-mails
includes/class-etr-mail.php               E-mails mis en page (HTML)
includes/class-etr-push.php               Cloche et notifications sur téléphone (Web Push)
includes/class-etr-historique.php         Historique des demandes

includes/class-etr-admin.php              Administration WordPress : demandes, catalogue
includes/class-etr-admin-ui.php           Administration WordPress : bandeau, onglets, cartes
includes/class-etr-apparence.php          Couleurs réglables
includes/class-etr-sante.php              Page « Santé de l'extension »
includes/class-etr-statistiques.php       Calculs des statistiques
includes/class-etr-pilotage.php           Statistiques du terrain

templates/connexion.php                   Gabarit plein écran (connexion et espace connecté)
templates/gestion.php                     Gabarit plein écran de l'application de l'équipe
assets/css/                               `espace-traiteur.css` (espace traiteur), `gestion.css` (application), `admin-ui.css` (administration)
assets/js/                                Scripts par écran (`gestion.js`, `terrain.js`, `espace-traiteur.js`, `connexion.js`, `contrat.js`, `notifications.js`…) et service workers (`sw.js`, `sw-traiteur.js`)
assets/vendor/                            `jsqr` et `qrcode-generator` (scan et étiquettes QR), avec leurs licences
assets/img/                               Icônes de secours de l'application

tests/executer.php                        Tests unitaires sans WordPress (avec `bootstrap.php`)
tests/e2e/                                Tests de bout en bout : `scenarios/NN-*.js`, `donnees.php`, `lancer.js`, `installer.sh`, `captures.js`
docs/                                     `DEPLOIEMENT.md` (mise en place, retour arrière), `AUDIT-SECURITE.md`
.github/workflows/                        `tests.yml` (tests sur chaque PR), `deployer.yml` (déploiement à chaque fusion dans `main`)
CLAUDE.md                                 Résumé pour l'assistant de code : plugin en bref, carte, conventions
```

## Déploiement et mises à jour

- **Déploiement automatique** : à chaque fusion dans `main`, GitHub Actions vérifie le code, sauvegarde la base, envoie le plugin par SSH sur le serveur et met à jour la base. Mise en place et retour arrière : [docs/DEPLOIEMENT.md](docs/DEPLOIEMENT.md).
- **Migrations de la base** : quand une nouvelle version change des données, les étapes nécessaires s'exécutent une seule fois, dans l'ordre (`wp espace-traiteur migrer` au déploiement, sinon automatiquement à la première visite). Verrou contre les exécutions simultanées, traitement par lots, journal et alerte en cas d'échec dans *Espace traiteur › Réglages › Mises à jour du plugin*.
- Commandes WP-CLI : `wp espace-traiteur statut`, `wp espace-traiteur migrer`.

## Limites actuelles / pistes

- Dans l'**administration WordPress**, l'équipe ne modifie pas les quantités d'une demande (elle répond via le message). Elle le fait dans l'application : *fiche d'une commande validée › Matériel › « Modifier la commande »* (3.11.0), ou en acceptant la demande de modification du traiteur (3.14.0).
