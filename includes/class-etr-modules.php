<?php
/**
 * Fonctions activables : chaque fonction facultative s'active ou se désactive dans
 * Espace traiteur › Fonctions. Une fonction désactivée n'affiche rien, n'envoie rien
 * et refuse ses routes.
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registre des fonctions activables.
 */
class ETR_Modules {

	const OPTION = 'etr_modules';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'reglages' ) );
	}

	/**
	 * Groupes de fonctions : groupe => { titre, fonctions : clé => { libellé, description } }.
	 *
	 * @return array
	 */
	public static function groupes() {
		return array(
			'materiel' => array(
				__( 'Matériel et planning', 'espace-traiteur' ),
				array(
					'deplacer_dates' => array( __( 'Déplacer une livraison ou une reprise', 'espace-traiteur' ), __( 'Planning : le bureau change la date d’une livraison ou d’une reprise (glisser sur ordinateur, « Changer la date » sur téléphone). Le stock est vérifié sur la nouvelle période et le traiteur est prévenu.', 'espace-traiteur' ) ),
					'reparation'     => array( __( 'Matériel en réparation', 'espace-traiteur' ), __( 'La casse constatée à la reprise sort du stock disponible jusqu’à ce que le bureau la remette en stock (écran Catalogue). Évite de louer du matériel cassé.', 'espace-traiteur' ) ),
				),
			),
			'stock' => array(
				__( 'Stock', 'espace-traiteur' ),
				array(
					'historique_casse' => array( __( 'Historique de casse par article', 'espace-traiteur' ), __( 'Statistiques : casse et manquants de chaque article sur 12 mois, taux de pertes, articles « à racheter ».', 'espace-traiteur' ) ),
					'inventaire'       => array( __( 'Inventaire', 'espace-traiteur' ), __( 'Onglet « Inventaire » (bureau) : on compte à l’entrepôt depuis le téléphone, l’écart avec le stock attendu (possédé − chez les traiteurs − en réparation) s’affiche, le stock est corrigé en un clic.', 'espace-traiteur' ) ),
					'alertes_stock'    => array( __( 'Alertes de stock bas', 'espace-traiteur' ), __( 'Articles dont la quantité libre passe sous un seuil dans les semaines à venir : encart dans le Catalogue et notification quotidienne au bureau.', 'espace-traiteur' ) ),
				),
			),
			'logistique' => array(
				__( 'Logistique', 'espace-traiteur' ),
				array(
					'volume'            => array( __( 'Volume du camion', 'espace-traiteur' ), __( 'Volume de chaque produit (fiche produit › Inventaire) ; sur chaque demande, volume total et part du camion, alerte quand il faut plusieurs trajets (compté aussi dans l’estimation de la livraison) ; volume à charger sur la tournée du jour.', 'espace-traiteur' ) ),
					'creneaux'          => array( __( 'Créneaux de livraison et de reprise', 'espace-traiteur' ), __( 'Le traiteur choisit un créneau (matin, après-midi…) ; nombre d’étapes limité par créneau et par jour si vous le souhaitez ; créneau affiché sur la fiche et la tournée.', 'espace-traiteur' ) ),
					'tournee_optimisee' => array( __( 'Tournée optimisée', 'espace-traiteur' ), __( 'Bouton « Optimiser l’ordre de passage » sur la tournée (bureau) : étapes rangées par créneau, puis au plus court depuis le dépôt (adresse de départ de l’estimation de la livraison).', 'espace-traiteur' ) ),
				),
			),
			'traiteur' => array(
				__( 'Le traiteur informé en direct', 'espace-traiteur' ),
				array(
					'push_traiteur' => array( __( 'Notifications sur l’iPhone du traiteur', 'espace-traiteur' ), __( 'Le traiteur qui a installé son espace peut recevoir les notifications : demande validée ou refusée, livreur en route, livré, repris, message de l’équipe, date déplacée.', 'espace-traiteur' ) ),
					'en_route'      => array( __( '« En route » avec heure d’arrivée', 'espace-traiteur' ), __( 'Sur la tournée, le livreur touche « En route » et choisit le temps de trajet : le traiteur reçoit l’heure d’arrivée estimée (e-mail et notification) et la voit dans son suivi.', 'espace-traiteur' ) ),
					'messages'      => array( __( 'Messages par demande', 'espace-traiteur' ), __( 'Fil de discussion entre le bureau et le traiteur sur chaque demande, à la place des échanges d’e-mails. Chaque message est signalé à l’autre partie.', 'espace-traiteur' ) ),
					'modif_traiteur' => array( __( 'Demander une modification d’une commande validée', 'espace-traiteur' ), __( 'Le traiteur envoie une demande de changement de quantités sur une commande validée ; le bureau l’accepte (la commande est alors modifiée) ou la refuse. Désactivée : le traiteur passe par les messages.', 'espace-traiteur' ) ),
					'recommander'   => array( __( 'Commander à nouveau', 'espace-traiteur' ), __( 'Le traiteur reprend une ancienne demande comme modèle : événement, lieu et matériel préremplis, seules les dates sont à choisir.', 'espace-traiteur' ) ),
					'packs'            => array( __( 'Packs prêts à commander', 'espace-traiteur' ), __( 'Vous composez des packs (« Mariage 100 personnes », « Cocktail »…), en quantités fixes ou par invité ; le traiteur en ajoute un en un clic dans sa demande.', 'espace-traiteur' ) ),
					'suggestions'      => array( __( 'Quantités suggérées', 'espace-traiteur' ), __( 'Bouton « Suggérer les quantités pour mes invités » : quantité conseillée par invité de chaque produit × nombre d’invités (quantités vides seulement, dans la limite du disponible).', 'espace-traiteur' ) ),
					'calendrier_dispo' => array( __( 'Calendrier des disponibilités', 'espace-traiteur' ), __( 'Écran « Disponibilités » de l’espace traiteur : pour un article, quantité encore libre jour par jour.', 'espace-traiteur' ) ),
					'multi_comptes'    => array( __( 'Plusieurs comptes par société', 'espace-traiteur' ), __( 'Les collaborateurs d’un traiteur ont leur propre accès et voient les demandes de toute la société (écran « Mon équipe »).', 'espace-traiteur' ) ),
					'avis'             => array( __( 'Avis après l’événement', 'espace-traiteur' ), __( 'Après la clôture, le traiteur reçoit une invitation à noter la location (1 à 5) et à laisser un commentaire ; le bureau est prévenu ; note moyenne dans les statistiques.', 'espace-traiteur' ) ),
					'avis_google'      => array( __( 'Avis Google après une bonne note', 'espace-traiteur' ), __( 'Quand le traiteur donne une bonne note dans son espace, il est invité à laisser aussi un avis sur votre fiche Google (lien et note minimale réglables ci-dessous). Le bureau voit qui a suivi le lien. Nécessite « Avis après l’événement ».', 'espace-traiteur' ) ),
				),
			),
			'argent'   => array(
				__( 'Livraison, devis, acompte et casse', 'espace-traiteur' ),
				array(
					'estimation_livraison' => array( __( 'Estimation du prix de la livraison', 'espace-traiteur' ), __( 'Sur chaque demande, pour le bureau et l’administration seulement (jamais le traiteur) : distance par la route depuis le dépôt, gazole, usage du camion, temps du personnel, et prix conseillé à facturer. Bouton « Utiliser ce prix » dans la tarification.', 'espace-traiteur' ) ),
					'devis'        => array( __( 'Devis PDF et acceptation en ligne', 'espace-traiteur' ), __( 'Le bureau envoie un devis PDF (matériel, remise, livraison, total) ; le traiteur l’accepte dans son espace en cochant les conditions générales. Nom, date et heure de l’acceptation sont gardés.', 'espace-traiteur' ) ),
					'acompte'      => array( __( 'Acompte et caution', 'espace-traiteur' ), __( 'Le bureau indique l’acompte et la caution demandés, puis reçus (et la caution rendue). Le traiteur les voit sur sa demande et sur le devis. Pas de paiement en ligne : les traiteurs n’ont pas accès au panier.', 'espace-traiteur' ) ),
					'contrat'      => array( __( 'Contrat de location signé en ligne', 'espace-traiteur' ), __( 'Après la validation (et l’acceptation du devis), le traiteur signe au doigt dans son espace un contrat : matériel et valeur de remplacement, dates, montants, conditions de location (texte réglable ci-dessous). PDF envoyé au traiteur et au bureau ; nouvelle signature si la demande change.', 'espace-traiteur' ) ),
					'casse'        => array( __( 'Casse et manquants facturés', 'espace-traiteur' ), __( 'Après une reprise avec écarts, le montant est calculé avec le « Prix de remplacement » de chaque produit ; le bureau vérifie puis envoie le relevé PDF au traiteur.', 'espace-traiteur' ) ),
					'relances'     => array( __( 'Relances automatiques', 'espace-traiteur' ), __( 'Chaque jour, rappels par e-mail au traiteur : devis sans réponse, contrat non signé, acompte non reçu avant la livraison, facture impayée après l’échéance (délais, intervalle et nombre de rappels ci-dessous). Suivi, « Relancer maintenant » et pause dans l’onglet Finances. Le bureau est prévenu d’une reprise en retard et d’un acompte non reçu à 7 jours de la livraison.', 'espace-traiteur' ) ),
					'facture'       => array( __( 'Facture finale', 'espace-traiteur' ), __( 'Facture numérotée (préfixe-année-numéro, sans trou), établie par le bureau après la livraison ou à la clôture : matériel (devis accepté ou chiffrage), remise, livraison, casse et manquants, TVA, acompte déduit. PDF envoyé au traiteur ; onglet « Factures » ; « payée le ».', 'espace-traiteur' ) ),
					'export_compta' => array( __( 'Export comptable', 'espace-traiteur' ), __( 'Onglet « Factures » : export CSV du mois (numéro, date, client, HT, TVA, TTC, acompte, reste, paiement), lisible par Excel et les logiciels comptables.', 'espace-traiteur' ) ),
					'stripe'        => array( __( 'Paiement en ligne (Stripe)', 'espace-traiteur' ), __( 'Acompte et solde de la facture payés en ligne ; caution par empreinte bancaire ou carte enregistrée, libérée ou débitée par le bureau, libérée automatiquement après une reprise complète. Nécessite « Acompte et caution ».', 'espace-traiteur' ) ),
				),
			),
			'pilotage' => array(
				__( 'Pilotage', 'espace-traiteur' ),
				array(
					'pilotage_terrain' => array( __( 'Statistiques du terrain', 'espace-traiteur' ), __( 'Onglet Statistiques : livraisons et reprises par livreur, taux de casse et de manquants, incidents par type, sur les 12 derniers mois.', 'espace-traiteur' ) ),
				),
			),
			'existant' => array(
				__( 'Fonctions déjà en place', 'espace-traiteur' ),
				array(
					'face_id'        => array( __( 'Connexion par Face ID', 'espace-traiteur' ), __( 'Clés d’accès de l’application de l’équipe. Désactivée : le bouton disparaît et les clés enregistrées sont refusées (elles restent gardées).', 'espace-traiteur' ) ),
					'mails_html'     => array( __( 'E-mails mis en page (HTML)', 'espace-traiteur' ), __( 'Tous les e-mails du plugin aux couleurs du site : logo, titre, informations en tableau, boutons. Une version texte est toujours jointe. Désactivée : e-mails en texte simple.', 'espace-traiteur' ) ),
					'bon_livraison'  => array( __( 'Bon de livraison PDF envoyé au traiteur', 'espace-traiteur' ), __( 'E-mail au traiteur avec le bon signé en pièce jointe à chaque livraison, et téléchargement du bon.', 'espace-traiteur' ) ),
				),
			),
		);
	}

	/**
	 * État par défaut de chaque fonction (sans traduction : lu très tôt, dès le chargement).
	 *
	 * @return array<string,bool>
	 */
	public static function defauts() {
		return array(
			'deplacer_dates'   => true,
			'volume'           => true,
			'creneaux'         => false,
			'tournee_optimisee' => true,
			'reparation'       => false,
			'historique_casse' => true,
			'inventaire'       => true,
			'alertes_stock'    => false,
			'push_traiteur'    => true,
			'en_route'         => true,
			'messages'         => true,
			'modif_traiteur'   => true,
			'recommander'      => true,
			'packs'            => true,
			'suggestions'      => true,
			'calendrier_dispo' => true,
			'multi_comptes'    => false,
			'avis'             => false,
			'avis_google'      => false,
			'estimation_livraison' => true,
			'devis'            => false,
			'acompte'          => false,
			'contrat'          => false,
			'casse'            => false,
			'relances'         => false,
			'facture'          => false,
			'export_compta'    => false,
			'stripe'           => false,
			'pilotage_terrain' => true,
			'face_id'          => true,
			'bon_livraison'    => true,
			'mails_html'       => true,
		);
	}

	/**
	 * Toutes les fonctions : clé => { libellé, description }.
	 *
	 * @return array
	 */
	public static function liste() {
		$liste = array();
		foreach ( self::groupes() as $groupe ) {
			$liste += $groupe[1];
		}
		return $liste;
	}

	/**
	 * La fonction est-elle active ?
	 *
	 * @param string $cle Fonction.
	 * @return bool
	 */
	public static function actif( $cle ) {
		$defauts = self::defauts();
		if ( ! isset( $defauts[ $cle ] ) ) {
			return false;
		}
		$choix = get_option( self::OPTION, array() );
		$actif = is_array( $choix ) && isset( $choix[ $cle ] ) ? '1' === $choix[ $cle ] : $defauts[ $cle ];
		/** Forcer une fonction depuis le code : add_filter( 'etr_module_actif', … ). */
		return (bool) apply_filters( 'etr_module_actif', $actif, $cle );
	}

	/**
	 * Option et réglages liés (conditions générales).
	 */
	public static function reglages() {
		register_setting(
			'etr_modules',
			self::OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( __CLASS__, 'nettoyer' ),
			)
		);
		register_setting(
			'etr_modules',
			'etr_cgv_url',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'esc_url_raw',
			)
		);
		register_setting(
			'etr_modules',
			'etr_devis_validite',
			array(
				'type'              => 'integer',
				'default'           => 30,
				'sanitize_callback' => function ( $valeur ) {
					return max( 1, min( 365, absint( $valeur ) ) );
				},
			)
		);
	}

	/**
	 * Garde seulement les fonctions connues (cases décochées = « 0 »).
	 *
	 * @param mixed $valeur Saisie.
	 * @return array
	 */
	public static function nettoyer( $valeur ) {
		$propre = array();
		foreach ( array_keys( self::defauts() ) as $cle ) {
			$propre[ $cle ] = is_array( $valeur ) && ! empty( $valeur[ $cle ] ) ? '1' : '0';
		}
		return $propre;
	}

	/**
	 * Sous-menu « Fonctions ».
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=etr_demande',
			__( 'Fonctions de l’espace traiteur', 'espace-traiteur' ),
			__( 'Fonctions', 'espace-traiteur' ),
			'gerer_espace_traiteur',
			'etr-fonctions',
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * Page « Fonctions » : une case par fonction, groupées.
	 */
	public static function page() {
		if ( ! current_user_can( 'gerer_espace_traiteur' ) ) {
			return;
		}
		$total  = 0;
		$actives = 0;
		foreach ( self::groupes() as $groupe ) {
			foreach ( array_keys( $groupe[1] ) as $cle ) {
				++$total;
				$actives += self::actif( $cle ) ? 1 : 0;
			}
		}
		echo '<div class="wrap etr-fonctions"><h1>' . esc_html__( 'Fonctions de l’espace traiteur', 'espace-traiteur' ) . '</h1>';
		echo '<p class="etr-intro">' . esc_html__( 'Activez seulement ce que vous utilisez. Une fonction désactivée disparaît de l’application de l’équipe et de l’espace des traiteurs ; ses données sont gardées et réapparaissent si vous la réactivez.', 'espace-traiteur' ) . '</p>';
		settings_errors();
		echo '<div class="etr-outil"><label class="screen-reader-text" for="etr-fonctions-q">' . esc_html__( 'Rechercher une fonction', 'espace-traiteur' ) . '</label><input type="search" id="etr-fonctions-q" placeholder="' . esc_attr__( 'Rechercher une fonction…', 'espace-traiteur' ) . '" data-etr-recherche>';
		/* translators: 1 : fonctions activées, 2 : total. */
		echo '<span class="etr-outil__compte" data-etr-compte data-modele="' . esc_attr__( '%1$s sur %2$s activées', 'espace-traiteur' ) . '">' . esc_html( sprintf( __( '%1$s sur %2$s activées', 'espace-traiteur' ), number_format_i18n( $actives ), number_format_i18n( $total ) ) ) . '</span></div>';
		echo '<form method="post" action="options.php" data-etr-formulaire>';
		settings_fields( 'etr_modules' );
		foreach ( self::groupes() as $groupe ) {
			echo '<section class="etr-groupe" data-etr-groupe><h2>' . esc_html( $groupe[0] ) . '</h2><div class="etr-cartes">';
			foreach ( $groupe[1] as $cle => $fonction ) {
				$nom = self::OPTION . '[' . $cle . ']';
				echo '<div class="etr-carte" data-etr-carte data-recherche="' . esc_attr( remove_accents( mb_strtolower( $fonction[0] . ' ' . $fonction[1] ) ) ) . '">';
				echo '<div class="etr-carte__tete"><h3>' . esc_html( $fonction[0] ) . '</h3>';
				echo '<label class="etr-interrupteur"><input type="hidden" name="' . esc_attr( $nom ) . '" value="0"><input type="checkbox" role="switch" name="' . esc_attr( $nom ) . '" value="1"' . checked( self::actif( $cle ), true, false ) . '><span class="etr-interrupteur__piste" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html( sprintf( /* translators: %s : fonction. */ __( 'Activer : %s', 'espace-traiteur' ), $fonction[0] ) ) . '</span></label></div>';
				echo '<p class="description">' . esc_html( $fonction[1] ) . '</p>';
				echo '<div class="etr-carte__reglages">';
				if ( 'devis' === $cle ) {
					echo '<p><label>' . esc_html__( 'Conditions générales (adresse de la page)', 'espace-traiteur' ) . '<br><input type="url" class="regular-text" name="etr_cgv_url" value="' . esc_attr( get_option( 'etr_cgv_url' ) ) . '" placeholder="https://"></label></p>';
					echo '<p><label>' . esc_html__( 'Validité du devis (jours)', 'espace-traiteur' ) . ' <input type="number" min="1" max="365" class="small-text" name="etr_devis_validite" value="' . esc_attr( (string) get_option( 'etr_devis_validite', 30 ) ) . '"></label></p>';
				}
				do_action( 'etr_fonctions_reglages', $cle ); // Réglages propres à une fonction (estimation de la livraison).
				if ( 'casse' === $cle ) {
					echo '<p class="description">' . esc_html__( 'Prix de remplacement : fiche produit WooCommerce › Inventaire › « Prix de remplacement (casse) ». Sans prix, la ligne est indiquée « à chiffrer ».', 'espace-traiteur' ) . '</p>';
				}
				echo '</div></div>';
			}
			echo '</div></section>';
		}
		echo '<p class="etr-vide" data-etr-vide hidden>' . esc_html__( 'Aucune fonction ne correspond à cette recherche.', 'espace-traiteur' ) . '</p>';
		ETR_Admin_UI::barre_enregistrer();
		echo '</form></div>';
	}
}
