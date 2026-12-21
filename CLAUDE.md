# Notes pour Claude (à lire en début de session)

Plugin WordPress **« Espace Traiteur »** pour Maison Anamé (location de matériel de réception à des traiteurs partenaires). PHP 7.4+, WordPress 6.0+, textes et commentaires **en français** (domaine de traduction `espace-traiteur`). Version courante : constante `ETR_VERSION` dans `espace-traiteur.php` (en-tête et `define`, à garder identiques). Détail fonctionnel complet : `README.md`, une section par version.

## Le plugin en bref
- **Traiteur** (espace `/espace-traiteur/`, shortcode `[espace_traiteur]`, installable sur iPhone) : demande du matériel pour un événement (dates de livraison et de reprise, disponibilités), modifie sa demande tant qu'elle est « en attente », la suit, accepte le devis, signe le contrat, paie l'acompte, échange par messages, reçoit des notifications (cloche, e-mail, iPhone). Un traiteur n'a **aucun accès à WordPress** (`ETR_Access`).
- **Équipe** (application `/gestion-traiteur/`, installable) : rôles **Bureau** (tout : décisions, prix, devis, factures, équipe), **Préparateur** (préparation, colis, étiquettes QR) et **Livreur** (tournées, signature, photos, reprise). Une personne peut cumuler des rôles ; les droits sont vérifiés côté serveur.
- **Administration WordPress** : demandes, catalogue (produits WooCommerce repris tels quels si WooCommerce est actif, sinon catalogue interne), traiteurs, réglages, santé.
- **Statuts d'une demande** (`etr_statuts()`) : `en_attente`, `validee`, `refusee`, `livree`, `cloturee`, `annulee`. La préparation, les colis, la tournée et la reprise sont des étapes du parcours (`ETR_Parcours`, de 7 à 9 étapes selon les fonctions : *Confirmée* et *Facturée* sont facultatives), pas des statuts. **Enchaînements** : `etr_transitions_statut()` (table, filtre `etr_transitions_statut`) et `etr_verifier_transition()` (stock vérifié à la réouverture) ; « Livrée » et « Clôturée » ne se choisissent pas à la main, elles viennent de la livraison et de la reprise (`ETR_Operations` via `etr_changer_statut()`, qui reste interne et sans contrôle). Une commande **validée** se modifie ensuite de deux façons : le bureau « Modifier la commande » (3.11.0), ou le traiteur « Demander une modification » que le bureau accepte ou refuse (3.14.0).
- **Fonctions activables** (*Espace traiteur › Fonctions*, `ETR_Modules`) : devis PDF, acompte et caution, contrat signé, casse facturée, relances, facture finale, export comptable, paiement Stripe (mode simulation sans compte), messages, notifications iPhone du traiteur, créneaux, tournée optimisée, volume du camion, inventaire, avis… Chacune a un défaut (activée ou non) et ne montre rien quand elle est désactivée.

## Carte du code
| Zone | Fichiers (`includes/`) |
|---|---|
| Socle | `functions.php` (utilitaires, dates, disponibilités, `etr_get_lignes`, `etr_get_statut`, `etr_peut_voir_demande`), `catalogue.php`, `class-etr-post-types.php`, `class-etr-installer.php`, `class-etr-migrations.php`, `class-etr-modules.php`, `class-etr-cli.php` |
| Accès et comptes | `class-etr-access.php`, `class-etr-comptes.php`, `class-etr-equipe.php`, `class-etr-equipe-acces.php`, `class-etr-cles-acces.php` (Face ID), `class-etr-traiteurs.php`, `class-etr-journal-liens.php`, `class-etr-rgpd.php` |
| Espace traiteur | `class-etr-frontend.php` (demande, modification tant qu'en attente), `class-etr-traiteur-direct.php` (messages, « en route », recommander, `prevenir()`), `class-etr-traiteur-plus.php`, `class-etr-confirmation.php` |
| Application de l'équipe | `class-etr-gestion.php` + `gestion/trait-*.php` (un trait par écran), `class-etr-fiche.php`, `class-etr-parcours.php`, `class-etr-terrain.php`, `class-etr-operations.php` (préparation, colis, livraison, reprise, `sous_verrou()`), `class-etr-pwa.php` |
| Modifier une commande | `class-etr-ajustement.php` : « Modifier la commande » (bureau) et demande du traiteur (révision `rev` + empreinte des lignes, contrôles sous le verrou) |
| Argent | `class-etr-annulation.php` (argent reçu sur une commande annulée : décision, remboursement, caution), `class-etr-devis.php`, `class-etr-contrat.php`, `class-etr-facture.php`, `class-etr-finances.php`, `class-etr-stripe.php`, `class-etr-stripe-simulation.php`, `class-etr-relances.php`, `class-etr-estimation.php` |
| Matériel et logistique | `class-etr-materiel.php`, `class-etr-stock-plus.php`, `class-etr-logistique.php`, `class-etr-bons.php`, `class-etr-bon-livraison.php`, `class-etr-fichiers.php` |
| Notifications | `class-etr-notifications.php` (e-mails), `class-etr-mail.php` (HTML), `class-etr-push.php` (cloche + Web Push ; `types()` liste les types) |
| Administration WP | `class-etr-admin.php`, `class-etr-admin-ui.php`, `class-etr-apparence.php`, `class-etr-sante.php`, `class-etr-historique.php`, `class-etr-statistiques.php`, `class-etr-pilotage.php` |
| Autres | `class-etr-pdf.php` (PDF sans dépendance), `assets/js/*` (dont `sw*.js`), `assets/css/*`, `templates/*` |

## Conventions du code
- Classes `ETR_*` (statiques, `init()` qui branche les hooks, appelé depuis `espace-traiteur.php`), fonctions `etr_*`, options et métadonnées `etr_*` / `_etr_*`. Fichiers `class-etr-*.php` chargés par `require_once` dans `espace-traiteur.php` : **tout nouveau fichier y est ajouté**.
- Hooks propres : `etr_demande_creee`, `etr_demande_modifiee`, `etr_statut_change`, `etr_gestion_action` (formulaires du bureau, champ `etr_gestion_action`), `etr_traiteur_action` (formulaires du traiteur, champ `etr_action`), `etr_gestion_fiche_materiel`, `etr_traiteur_demande_fin`… Liste dans le README (« Personnalisation »).
- Sécurité (vérifiée par PHPCS sur chaque PR, `.phpcs.xml.dist`) : nonce sur chaque formulaire, entrées nettoyées, sorties échappées (`esc_html`, `esc_url`, `esc_attr`), requêtes SQL préparées, PHP 7.4 (pas de `match`, de propriétés typées, etc.). Droits vérifiés **côté serveur**, jamais seulement par l'affichage.
- Toute modification d'une commande qui doit rester cohérente passe par `ETR_Operations::sous_verrou( $id, $callback )` ; les contrôles (statut, empreinte, révision) se refont **dans** le verrou.
- Une fonction **facultative** : l'ajouter dans `ETR_Modules` (`groupes()` pour le libellé et `defauts()` pour l'état), et tester `ETR_Modules::actif( 'cle' )` côté affichage **et** côté traitement.
- Un changement de données existantes : une étape dans `ETR_Migrations::etapes()` + `ETR_VERSION` à jour.
- Un nouveau type de notification : l'ajouter dans `ETR_Push::types()` et l'icône dans la boîte (`class-etr-push.php`).
- Un changement de statut manuel passe par `ETR_Admin::appliquer_decision()` (refus : `ETR_Admin::$refus_statut`) ; un nouveau flux automatique utilise `etr_changer_statut()`. Éviter d'écrire `_etr_statut` à la main (seules la création et l'annulation par le traiteur le font) : les tests, eux, le posent directement pour préparer un état.
- **Champs figés** : `etr_raison_tarif_ferme()` (prix), `ETR_Devis::champs_acompte_ouverts()` (acompte et caution), `etr_demande_en_cours()` (estimation, rappels). Toujours doubler l'affichage en lecture seule d'un **refus côté serveur** (`ETR_Admin::$refus_champ`, message `etr_msg=champ_refuse`).
- **Après une action, aller à la suivante** : rediriger avec `ETR_Parcours::suite_url( $id, $adresse_prevue )` (écran de la prochaine action de la personne, sinon l'adresse prévue ; le bureau reste sur la fiche pour les étapes du terrain). `ETR_Parcours::action()` renseigne `url`. Le script `app.js` retire `etr_msg` de l'adresse après affichage : un test vérifie le message affiché, pas l'adresse.
- **Envoi d'un devis** : `ETR_Devis::reserves_prix()` (articles sans prix, livraison non chiffrée, total à 0) et `ETR_Devis::envoi_autorise()` ; sans réserve ou avec `etr_forcer_devis` (bouton « Envoyer quand même » confirmé). Tout nouvel envoi de devis passe par là.
- **Bannière d'installation** et cartes d'invitation : seulement sur les pages d'accueil (liste, tableau de bord), jamais sur un écran d'action. Un nouvel écran d'action s'ajoute à la liste d'exclusion de `ETR_Gestion` (affichage de `aide_installation()`).
- **Une décision prise sous verrou se revalide dans le verrou** (statut, activation de la fonction) : `ETR_Annulation::appliquer()` le fait. `ETR_Annulation::reglee()` bloque la réouverture d'une commande annulée dont l'argent est réglé (`etr_verifier_transition()`). Une caution Stripe ouverte ne se déclare jamais rendue sans `ETR_Stripe::liberer()` réussi. Un devis ne se renvoie jamais sans passer par `ETR_Devis::reserves_prix()` (aussi dans `ETR_Ajustement::appliquer()`).
- **Commande annulée avec argent reçu** : `ETR_Annulation` (`a_traiter()`, `taches()`, `situation()`) ; tâches branchées dans `ETR_Fiche::taches()`, le tableau de bord, `ETR_Parcours::action()` et `ETR_Finances::bilan()`. Le crochet `etr_gestion_fiche_argent_haut` place un panneau en tête de l'onglet Finances (avant « Fixer le prix »).
- Messages après redirection : paramètre `etr_msg` (liste dans `ETR_Frontend::messages()` côté traiteur, `ETR_Gestion` côté bureau).

## Tests
- `tests/executer.php` : tests unitaires sans WordPress (`php tests/executer.php`) ; autres fichiers `tests/*.php`.
- `tests/e2e/scenarios/NN-nom.js` : un scénario par fonctionnalité (Chromium sur un vrai WordPress, données neuves à chaque scénario, `donnees.php`). Il y en a 25 ; en ajouter un par fonctionnalité (suivant le numéro).
- **PHPCS en local** (la CI échoue sur une sortie non échappée, ce qu'un test e2e ne voit pas) : `composer install` d'un `composer.json` avec `squizlabs/php_codesniffer`, `wp-coding-standards/wpcs`, `phpcompatibility/phpcompatibility-wp` et `dealerdirect/phpcodesniffer-composer-installer` (`"preferred-install":"source"`, les archives GitHub sont bloquées) dans le scratchpad, puis `vendor/bin/phpcs --runtime-set installed_paths <chemins de vendor/ : wpcs, php-compatibility, phpcompatibility-paragonie, phpcompatibility-wp, phpcsutils, phpcsextra, séparés par des virgules> --standard=.phpcs.xml.dist -q` depuis la racine du dépôt. Écrire un attribut HTML variable avec un littéral dans un ternaire (`( $x ? ' readonly' : '' )`), pas avec une variable.
- `.github/workflows/tests.yml` : syntaxe PHP 7.4 et 8.3, tests unitaires, PHPCS (sécurité, compatibilité), e2e. Déploiement : `deployer.yml` (à chaque fusion dans `main`).

## Tenir ce fichier à jour (obligatoire)
À chaque fonctionnalité ou correction notable, **dans la même PR** :
1. Passer `ETR_VERSION` (en-tête et `define` de `espace-traiteur.php`) au numéro suivant.
2. Ajouter ou compléter une section de version dans `README.md` (ce que ça fait, en français, côté traiteur et côté bureau).
3. Mettre à jour ce fichier : « Le plugin en bref », « Carte du code » (nouveau fichier ou nouvelle responsabilité), « Conventions » (nouvelle règle apprise), le nombre de scénarios e2e, et le pense-bête ci-dessous.
4. Ajouter le scénario e2e et, si une fonction est facultative, l'entrée dans `ETR_Modules`.
Le README est la source détaillée ; ce fichier en garde l'essentiel pour démarrer vite. Ne pas y recopier le README.

## Dépôt et PR
- Branche de travail : celle indiquée par les instructions de la session (une branche `claude/…`). Pas de PR sans demande de l'utilisateur ; une fois une PR fusionnée (squash), repartir de `main` **sans `push -f`** (bloqué) : fusionner `main` dans la branche distante puis pousser normalement.
- Les tests e2e tournent sur GitHub Actions, **seulement sur les pull requests**. Un push sans PR n'est pas testé.
- Après une PR : lire aussi les **commentaires de revue** (Copilot), pas seulement les check-runs :
  `gh api repos/{owner}/{repo}/pulls/<n>/comments` et `.../reviews`. Ne pas résoudre les fils sans y répondre ; réponses avec le pied de page « Generated by Claude Code ».
- `gh pr …` est refusé ici : utiliser `gh api` (REST).

## Monter un WordPress de test ici (recette testée, voir l'historique git)
Le conteneur n'a ni MySQL ni accès à wordpress.org / aux zip GitHub (403). Ce qui marche : **git clone** + **SQLite**.
```bash
S=<scratchpad>/env; mkdir -p $S && cd $S
git clone -q --depth 1 --branch 6.8.3 https://github.com/WordPress/WordPress.git wp
git clone -q --depth 1 https://github.com/WordPress/sqlite-database-integration.git sqlite
curl -sSL -o wp-cli.phar https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
W=$S/wp; P=$W/wp-content/plugins; mkdir -p $P
cp -rL sqlite/packages/plugin-sqlite-database-integration $P/sqlite-database-integration
sed "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$P/sqlite-database-integration#; s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
  $P/sqlite-database-integration/db.copy > $W/wp-content/db.php
cat > $W/wp-config.php <<'PHP'
<?php
define('DB_NAME','wp');define('DB_USER','');define('DB_PASSWORD','');define('DB_HOST','');define('DB_CHARSET','utf8');define('DB_COLLATE','');
$table_prefix='wp_';
define('DISABLE_WP_CRON',true);
define('WP_DEBUG',true);define('WP_DEBUG_LOG',true);define('WP_DEBUG_DISPLAY',false);
if(!defined('ABSPATH')) define('ABSPATH',__DIR__.'/');
require_once ABSPATH.'wp-settings.php';
PHP
cd /home/user/TEST
WP_DIR=$W WP_CLI=$S/wp-cli.phar WP_URL=http://127.0.0.1:8099 bash tests/e2e/installer.sh   # installe + active le plugin
(cd tests/e2e && npm install --no-audit --no-fund)   # Chromium et Playwright sont déjà là
(nohup php -S 127.0.0.1:8099 -t $W tests/e2e/routeur.php > $S/serveur.log 2>&1 &)
```
Puis, depuis `/home/user/TEST` : `WP_DIR=$W WP_URL=http://127.0.0.1:8099 node tests/e2e/lancer.js <filtre>` (ex. `20-modification`).
Le lanceur ne photographie que les **échecs** (`tests/e2e/resultats/`).

## Captures d'écran
`cd tests/e2e && WP_DIR=$W WP_URL=http://127.0.0.1:8099 OUT=<dossier> node captures.js` : données neuves, puis PNG du traiteur (iPhone 14, ×2) et du bureau pour la demande de modification. Lire les PNG avec Read ; les envoyer avec SendUserFile (fichiers dans le scratchpad).
Pour d'autres écrans : copier `captures.js` (connexion = formulaire `#user_login` / `#user_pass` sur `/espace-traiteur/` ou `/gestion-traiteur/` ; mots de passe dans `lancer.js` › `COMPTES`).

## Pense-bête
- Un traiteur se connecte avec `{ espace: 'espace-traiteur' }` dans les scénarios (sinon « connexion refusée »).
- Site de test en anglais : les dates `wp_date` s'y affichent en anglais (« December »).
- Demande de modification du traiteur (3.14.0) : `includes/class-etr-ajustement.php` ; formulaires liés à l'empreinte des lignes et à la révision de la demande, contrôles sous le verrou de la commande ; tests `20-` et `21-`.
- Revue UX (3.17.0) : le site de test est en anglais, d'où des dates et des « 0.00 € » à l'anglaise ; sans prix de catalogue (`etr_e2e_prix`), beaucoup de totaux sont à 0.
- À faire si demandé : espacement de l'encadré « Modification demandée par le traiteur » côté bureau (boutons et champ collés).
