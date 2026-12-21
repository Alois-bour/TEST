<?php
/**
 * Notifications sur téléphone (Web Push) pour l'équipe.
 *
 * Chaque appareil où une personne active les notifications (iPhone avec l'application
 * installée sur l'écran d'accueil, iOS 16.4 ou plus ; ordinateur avec Chrome, Edge, Firefox
 * ou Safari) est enregistré sur son compte. Les messages sont chiffrés pour l'appareil
 * (RFC 8291) et signés par le site (VAPID, RFC 8292), sans dépendance externe : seule
 * l'extension OpenSSL de PHP est utilisée.
 *
 * Qui reçoit quoi :
 * - bureau : nouvelle demande, demande annulée par un traiteur ;
 * - préparateurs et livreurs : demande validée (à préparer, à livrer), puis annulée ou refusée.
 * La personne qui fait l'action n'est jamais notifiée de sa propre action.
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Notifications Web Push.
 */
class ETR_Push {

	const OPTION_CLES   = 'etr_push_vapid';
	const META          = 'etr_push_appareils';
	const API           = 'etr/v1';
	const MAX_APPAREILS = 10;
	const META_SANS     = 'etr_push_sans'; // Types de notifications désactivés par la personne.
	const META_SANS_TR  = 'etr_push_sans_traiteur'; // Types de nouvelles désactivés par un traiteur.
	const META_BOITE    = 'etr_notifs'; // Une ligne par notification gardée (cloche de l'application).
	const META_VU       = 'etr_notifs_vu'; // Heure de la dernière ouverture de la cloche.
	const MAX_BOITE     = 60;
	const DUREE_BOITE   = 60; // Jours.

	/**
	 * Services de notification acceptés (pas d'envoi vers une adresse quelconque).
	 */
	const SERVICES = array( 'push.apple.com', 'fcm.googleapis.com', 'push.services.mozilla.com', 'notify.windows.com' );

	/**
	 * Messages à envoyer en fin de requête : [ user_id, message ].
	 *
	 * @var array
	 */
	private static $file = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'etr_routes_api_equipe', array( __CLASS__, 'route_autorisee' ) );
		add_action( 'etr_demande_creee', array( __CLASS__, 'nouvelle_demande' ) );
		add_action( 'etr_demande_annulee', array( __CLASS__, 'demande_annulee' ) );
		add_action( 'etr_statut_change', array( __CLASS__, 'statut_change' ), 10, 3 );
		add_action( 'etr_demande_modifiee', array( __CLASS__, 'demande_modifiee' ) );
		add_action( 'etr_traiteur_action', array( __CLASS__, 'action_preferences_traiteur' ) );
		// Commande entièrement confirmée par le traiteur (devis, contrat, acompte) : vérifié en fin de requête.
		add_action( 'updated_post_meta', array( __CLASS__, 'surveiller_confirmation' ), 10, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'surveiller_confirmation' ), 10, 3 );
		add_action( 'shutdown', array( __CLASS__, 'verifier_confirmations' ), 10 );
		add_action( 'shutdown', array( __CLASS__, 'vider_file' ), 100 );
	}

	/**
	 * Types de notifications : type => { groupe destinataire, libellé }.
	 *
	 * @return array[]
	 */
	public static function types() {
		$types = array(
			'nouvelle'         => array( 'bureau', __( 'Nouvelle demande d’un traiteur', 'espace-traiteur' ) ),
			'modifiee'         => array( 'bureau', __( 'Demande modifiée par un traiteur', 'espace-traiteur' ) ),
			'modif_demandee'   => array( 'bureau', __( 'Modification demandée par un traiteur (commande validée)', 'espace-traiteur' ) ),
			'annulee_traiteur' => array( 'bureau', __( 'Demande annulée par un traiteur', 'espace-traiteur' ) ),
			'livree'           => array( 'bureau', __( 'Commande livrée et signée', 'espace-traiteur' ) ),
			'reprise'          => array( 'bureau', __( 'Matériel repris (avec ou sans écarts)', 'espace-traiteur' ) ),
			'incident'         => array( 'bureau', __( 'Incident signalé par le terrain', 'espace-traiteur' ) ),
			'validee'          => array( 'terrain', __( 'Commande validée par le bureau', 'espace-traiteur' ) ),
			'ajustee'          => array( 'terrain', __( 'Commande modifiée par le bureau (à revoir)', 'espace-traiteur' ) ),
			'annulee'          => array( 'terrain', __( 'Commande validée puis annulée', 'espace-traiteur' ) ),
			'prete'            => array( 'livreur', __( 'Commande prête à livrer', 'espace-traiteur' ) ),
			'affectation'      => array( 'livreur', __( 'Livraison ou reprise qui vous est confiée', 'espace-traiteur' ) ),
			'rappel'           => array( 'terrain', __( 'Rappels de la veille (vers 17 h)', 'espace-traiteur' ) ),
		);
		// Fonctions activables (Espace traiteur › Fonctions).
		if ( ETR_Modules::actif( 'messages' ) ) {
			$types['message'] = array( 'bureau', __( 'Message d’un traiteur', 'espace-traiteur' ) );
		}
		if ( ETR_Modules::actif( 'devis' ) ) {
			$types['devis'] = array( 'bureau', __( 'Devis accepté par un traiteur', 'espace-traiteur' ) );
		}
		if ( ETR_Modules::actif( 'devis' ) || ETR_Modules::actif( 'contrat' ) || ETR_Modules::actif( 'acompte' ) ) {
			$types['confirmee'] = array( 'bureau', __( 'Commande entièrement confirmée (devis, contrat, acompte)', 'espace-traiteur' ) );
		}
		if ( ETR_Modules::actif( 'acompte' ) ) {
			$types['annulation'] = array( 'bureau', __( 'Commande annulée avec acompte ou caution à régler', 'espace-traiteur' ) );
		}
		$types['paiement'] = array( 'bureau', __( 'Paiement reçu (acompte, caution, facture), en ligne ou noté par un collègue', 'espace-traiteur' ) );
		if ( ETR_Modules::actif( 'alertes_stock' ) ) {
			$types['stock'] = array( 'bureau', __( 'Stock bas à venir', 'espace-traiteur' ) );
		}
		if ( ETR_Modules::actif( 'contrat' ) ) {
			$types['contrat'] = array( 'bureau', __( 'Contrat de location signé par un traiteur', 'espace-traiteur' ) );
		}
		if ( ETR_Modules::actif( 'avis' ) ) {
			$types['avis'] = array( 'bureau', __( 'Avis d’un traiteur', 'espace-traiteur' ) );
		}
		if ( ETR_Modules::actif( 'relances' ) ) {
			$types['relance'] = array( 'bureau', __( 'Alertes : reprise en retard, acompte non reçu', 'espace-traiteur' ) );
		}
		return $types;
	}

	/**
	 * Types de nouvelles d'un traiteur : type => libellé (le choix coupe la cloche et l'iPhone).
	 *
	 * @return string[]
	 */
	public static function types_traiteur() {
		return array(
			'devis_pret' => __( 'Devis prêt à accepter', 'espace-traiteur' ),
			'statut'     => __( 'Demande validée, refusée ou terminée', 'espace-traiteur' ),
			'dates'      => __( 'Dates de livraison ou de reprise modifiées', 'espace-traiteur' ),
			'en_route'   => __( 'Livreur en route', 'espace-traiteur' ),
			'livree'     => __( 'Matériel livré', 'espace-traiteur' ),
			'message'    => __( 'Messages de notre équipe', 'espace-traiteur' ),
			'facture'    => __( 'Facture disponible', 'espace-traiteur' ),
			'paiement'   => __( 'Reçus de paiement et caution', 'espace-traiteur' ),
			'releve'     => __( 'Relevé de casse et de manquants', 'espace-traiteur' ),
			'rappel'     => __( 'Rappels (livraison, reprise, devis, facture)', 'espace-traiteur' ),
			'avis'       => __( 'Demande d’avis', 'espace-traiteur' ),
		);
	}

	/**
	 * Types de nouvelles qu'un traiteur a désactivés.
	 *
	 * @param int $user_id Compte.
	 * @return string[]
	 */
	public static function types_desactives_traiteur( $user_id ) {
		$sans = get_user_meta( $user_id, self::META_SANS_TR, true );
		return is_array( $sans ) ? $sans : array();
	}

	/**
	 * Enregistre les choix de nouvelles d'un traiteur (formulaire de l'écran Notifications).
	 *
	 * @param string $action Action du formulaire.
	 */
	public static function action_preferences_traiteur( $action ) {
		if ( 'preferences_traiteur' !== $action ) {
			return;
		}
		check_admin_referer( 'etr_preferences_traiteur', 'etr_nonce' );
		$gardes = isset( $_POST['recevoir'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['recevoir'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nettoyé par sanitize_key.
		$sans   = array_values( array_diff( array_keys( self::types_traiteur() ), $gardes ) );
		if ( $sans ) {
			update_user_meta( get_current_user_id(), self::META_SANS_TR, $sans );
		} else {
			delete_user_meta( get_current_user_id(), self::META_SANS_TR );
		}
		wp_safe_redirect( etr_url( array( 'etr_vue' => 'notifications', 'enregistre' => 1 ) ) );
		exit;
	}

	/**
	 * Types que la personne peut recevoir (selon ses rôles), avec son choix.
	 *
	 * @param int $user_id Compte.
	 * @return array[] type => { libellé, actif }
	 */
	public static function types_pour( $user_id ) {
		$sans  = self::types_desactives( $user_id );
		$types = array();
		foreach ( self::types() as $type => $config ) {
			if ( self::concerne( $user_id, $config[0] ) ) {
				$types[ $type ] = array(
					'libelle' => $config[1],
					'actif'   => ! in_array( $type, $sans, true ),
				);
			}
		}
		return $types;
	}

	/**
	 * Types désactivés par la personne.
	 *
	 * @param int $user_id Compte.
	 * @return string[]
	 */
	public static function types_desactives( $user_id ) {
		$sans = get_user_meta( $user_id, self::META_SANS, true );
		return is_array( $sans ) ? $sans : array();
	}

	/**
	 * Le serveur sait-il chiffrer et signer les notifications ?
	 *
	 * @return bool
	 */
	public static function disponible() {
		return function_exists( 'openssl_pkey_derive' ) && function_exists( 'openssl_pkey_new' ) && in_array( 'aes-128-gcm', openssl_get_cipher_methods(), true );
	}

	/* ------------------------------------------------------------------ */
	/* Clés du site (VAPID)                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Clés VAPID du site, créées au premier besoin.
	 *
	 * @return array|null { publique : clé publique brute en base64url, privee : PEM }
	 */
	public static function cles() {
		$cles = get_option( self::OPTION_CLES );
		if ( is_array( $cles ) && ! empty( $cles['publique'] ) && ! empty( $cles['privee'] ) ) {
			return $cles;
		}
		if ( ! self::disponible() ) {
			return null;
		}
		$paire = self::nouvelle_paire();
		if ( ! $paire ) {
			return null;
		}
		$cles = array(
			'publique' => self::b64( $paire['publique'] ),
			'privee'   => $paire['privee'],
		);
		update_option( self::OPTION_CLES, $cles, false );
		return $cles;
	}

	/**
	 * Clé publique du site (pour l'abonnement côté navigateur).
	 *
	 * @return string
	 */
	public static function cle_publique() {
		$cles = self::cles();
		return $cles ? $cles['publique'] : '';
	}

	/* ------------------------------------------------------------------ */
	/* Appareils                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Appareils d'une personne.
	 *
	 * @param int $user_id Compte.
	 * @return array[]
	 */
	public static function appareils( $user_id ) {
		$appareils = get_user_meta( $user_id, self::META, true );
		return is_array( $appareils ) ? $appareils : array();
	}

	/**
	 * Enregistre un appareil (un appareil n'appartient qu'à une personne à la fois).
	 *
	 * @param int    $user_id  Compte.
	 * @param string $endpoint Adresse du service de notification.
	 * @param string $p256dh   Clé publique de l'appareil (base64url).
	 * @param string $auth     Secret de l'appareil (base64url).
	 * @param string $nom      Appareil (ex. « iPhone »).
	 * @return true|WP_Error
	 */
	public static function ajouter_appareil( $user_id, $endpoint, $p256dh, $auth, $nom ) {
		if ( ! self::endpoint_valide( $endpoint ) ) {
			return new WP_Error( 'etr_push_endpoint', __( 'Service de notification non reconnu.', 'espace-traiteur' ), array( 'status' => 400 ) );
		}
		$cle = self::d64( $p256dh );
		$sec = self::d64( $auth );
		if ( 65 !== strlen( $cle ) || "\x04" !== $cle[0] || 16 !== strlen( $sec ) ) {
			return new WP_Error( 'etr_push_cles', __( 'Clés de l’appareil invalides.', 'espace-traiteur' ), array( 'status' => 400 ) );
		}

		// Appareil déjà rattaché à ce compte (rattachement automatique à chaque session) : le nom
		// et la date déjà enregistrés sont gardés.
		$nom    = sanitize_text_field( $nom );
		$depuis = time();
		foreach ( self::appareils( $user_id ) as $connu ) {
			if ( isset( $connu['endpoint'] ) && $connu['endpoint'] === $endpoint ) {
				$nom    = '' !== (string) ( $connu['nom'] ?? '' ) ? (string) $connu['nom'] : $nom;
				$depuis = (int) ( $connu['depuis'] ?? $depuis );
			}
		}

		self::retirer_partout( $endpoint );
		$appareils   = self::appareils( $user_id );
		$appareils[] = array(
			'endpoint' => $endpoint,
			'p256dh'   => $p256dh,
			'auth'     => $auth,
			'nom'      => $nom,
			'depuis'   => $depuis,
		);
		update_user_meta( $user_id, self::META, array_slice( $appareils, - self::MAX_APPAREILS ) );
		return true;
	}

	/**
	 * Retire un appareil d'une personne.
	 *
	 * @param int    $user_id  Compte.
	 * @param string $endpoint Adresse.
	 */
	public static function retirer_appareil( $user_id, $endpoint ) {
		$appareils = self::appareils( $user_id );
		$restants  = array_values(
			array_filter(
				$appareils,
				function ( $appareil ) use ( $endpoint ) {
					return $appareil['endpoint'] !== $endpoint;
				}
			)
		);
		if ( count( $restants ) === count( $appareils ) ) {
			return;
		}
		if ( $restants ) {
			update_user_meta( $user_id, self::META, $restants );
		} else {
			delete_user_meta( $user_id, self::META );
		}
	}

	/**
	 * Retire un appareil de tous les comptes (changement de personne sur un téléphone).
	 *
	 * @param string $endpoint Adresse.
	 */
	private static function retirer_partout( $endpoint ) {
		foreach ( self::comptes_avec_appareil() as $user_id ) {
			self::retirer_appareil( $user_id, $endpoint );
		}
	}

	/**
	 * Comptes qui ont au moins un appareil.
	 *
	 * @return int[]
	 */
	private static function comptes_avec_appareil() {
		return array_map(
			'intval',
			get_users(
				array(
					'meta_key' => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery -- quelques comptes d'équipe.
					'fields'   => 'ID',
				)
			)
		);
	}

	/**
	 * Adresse d'un service de notification connu, en HTTPS.
	 *
	 * @param string $endpoint Adresse.
	 * @return bool
	 */
	private static function endpoint_valide( $endpoint ) {
		$parties = wp_parse_url( (string) $endpoint );
		if ( empty( $parties['scheme'] ) || 'https' !== $parties['scheme'] || empty( $parties['host'] ) || strlen( $endpoint ) > 1000 ) {
			return false;
		}
		$hote = strtolower( $parties['host'] );
		foreach ( (array) apply_filters( 'etr_push_services', self::SERVICES ) as $service ) {
			if ( $hote === $service || substr( $hote, - strlen( '.' . $service ) ) === '.' . $service ) {
				return true;
			}
		}
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* API de l'application                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Routes : enregistrer / retirer cet appareil, envoyer une notification de test.
	 */
	public static function routes() {
		$droits = array( __CLASS__, 'droits' );
		register_rest_route(
			self::API,
			'/notifications/appareil',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'api_ajouter' ),
					'permission_callback' => $droits,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'api_retirer' ),
					'permission_callback' => $droits,
				),
			)
		);
		register_rest_route(
			self::API,
			'/notifications/preferences',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'api_preferences' ),
				'permission_callback' => $droits,
			)
		);
		register_rest_route(
			self::API,
			'/notifications/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'api_test' ),
				'permission_callback' => $droits,
			)
		);
	}

	/**
	 * Membre de l'équipe connecté (le jeton « wp_rest » est vérifié par WordPress).
	 *
	 * @return bool
	 */
	public static function droits() {
		return is_user_logged_in() && ETR_Equipe::acces();
	}

	/**
	 * Le terrain (préparateurs, livreurs) n'a accès qu'à quelques routes de l'API : on ajoute celles-ci.
	 *
	 * @param string[] $routes Préfixes autorisés.
	 * @return string[]
	 */
	public static function route_autorisee( $routes ) {
		$routes[] = '/' . self::API . '/notifications/';
		return $routes;
	}

	/**
	 * POST : enregistre cet appareil.
	 *
	 * @param WP_REST_Request $requete Requête.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function api_ajouter( $requete ) {
		$cles     = (array) $requete->get_param( 'keys' );
		$resultat = self::ajouter_appareil(
			get_current_user_id(),
			(string) $requete->get_param( 'endpoint' ),
			isset( $cles['p256dh'] ) ? (string) $cles['p256dh'] : '',
			isset( $cles['auth'] ) ? (string) $cles['auth'] : '',
			(string) $requete->get_param( 'appareil' )
		);
		if ( is_wp_error( $resultat ) ) {
			return $resultat;
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * DELETE : retire cet appareil.
	 *
	 * @param WP_REST_Request $requete Requête.
	 * @return WP_REST_Response
	 */
	public static function api_retirer( $requete ) {
		self::retirer_appareil( get_current_user_id(), (string) $requete->get_param( 'endpoint' ) );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * POST : types de notifications désactivés ({ sans: [type, …] }).
	 *
	 * @param WP_REST_Request $requete Requête.
	 * @return WP_REST_Response
	 */
	public static function api_preferences( $requete ) {
		$sans = array_values( array_intersect( array_keys( self::types() ), array_map( 'sanitize_key', (array) $requete->get_param( 'sans' ) ) ) );
		if ( $sans ) {
			update_user_meta( get_current_user_id(), self::META_SANS, $sans );
		} else {
			delete_user_meta( get_current_user_id(), self::META_SANS );
		}
		return rest_ensure_response( array( 'sans' => $sans ) );
	}

	/**
	 * POST : notification de test sur cet appareil.
	 *
	 * @param WP_REST_Request $requete Requête.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function api_test( $requete ) {
		$endpoint = (string) $requete->get_param( 'endpoint' );
		foreach ( self::appareils( get_current_user_id() ) as $appareil ) {
			if ( $appareil['endpoint'] !== $endpoint ) {
				continue;
			}
			$resultat = self::envoyer(
				$appareil,
				array(
					'title' => __( 'Notification de test', 'espace-traiteur' ),
					'body'  => __( 'Les alertes de l’application arrivent bien sur cet appareil.', 'espace-traiteur' ),
					'url'   => ETR_Gestion::url(),
					'tag'   => self::etiquette( 0 ),
				)
			);
			if ( true === $resultat ) {
				return rest_ensure_response( array( 'ok' => true ) );
			}
			if ( 'expire' === $resultat ) {
				self::retirer_appareil( get_current_user_id(), $endpoint );
			}
			/* translators: %s : raison technique. */
			return new WP_Error( 'etr_push_envoi', sprintf( __( 'La notification n’est pas partie (%s).', 'espace-traiteur' ), $resultat ), array( 'status' => 502 ) );
		}
		return new WP_Error( 'etr_push_inconnu', __( 'Cet appareil n’est pas enregistré. Réactivez les notifications.', 'espace-traiteur' ), array( 'status' => 404 ) );
	}

	/* ------------------------------------------------------------------ */
	/* Événements                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Nouvelle demande d'un traiteur → bureau.
	 *
	 * @param int $demande_id Demande.
	 */
	public static function nouvelle_demande( $demande_id ) {
		/* translators: %s : traiteur. */
		$titre = sprintf( __( 'Nouvelle demande de %s', 'espace-traiteur' ), self::traiteur( $demande_id ) );
		self::notifier( 'bureau', $titre, self::resume( $demande_id ), $demande_id, '', 'nouvelle' );
	}

	/**
	 * Demande annulée par le traiteur → bureau.
	 *
	 * @param int $demande_id Demande.
	 */
	public static function demande_annulee( $demande_id ) {
		/* translators: %s : traiteur. */
		$titre = sprintf( __( 'Demande annulée par %s', 'espace-traiteur' ), self::traiteur( $demande_id ) );
		self::notifier( 'bureau', $titre, self::resume( $demande_id ), $demande_id, '', 'annulee_traiteur' );
	}

	/**
	 * Changement de statut par le bureau → préparateurs et livreurs.
	 *
	 * @param int    $demande_id Demande.
	 * @param string $ancien     Ancien statut.
	 * @param string $nouveau    Nouveau statut.
	 */
	public static function statut_change( $demande_id, $ancien, $nouveau ) {
		if ( 'validee' === $nouveau ) {
			/* translators: %s : traiteur. */
			self::notifier( 'terrain', sprintf( __( 'Commande validée : %s', 'espace-traiteur' ), self::traiteur( $demande_id ) ), self::resume( $demande_id, true ), $demande_id, '', 'validee' );
		} elseif ( in_array( $ancien, array( 'validee', 'livree' ), true ) && in_array( $nouveau, array( 'annulee', 'refusee' ), true ) ) {
			/* translators: %s : traiteur. */
			self::notifier( 'terrain', sprintf( __( 'Commande annulée : %s', 'espace-traiteur' ), self::traiteur( $demande_id ) ), self::resume( $demande_id, true ), $demande_id, '', 'annulee' );
		}
	}

	/**
	 * Met une notification en file pour un groupe (envoi en fin de requête).
	 *
	 * @param string $groupe     bureau | terrain (préparateurs et livreurs) | preparateur | livreur.
	 * @param string $titre      Titre.
	 * @param string $texte      Texte.
	 * @param int    $demande_id Demande ouverte au toucher.
	 * @param string $url        Page ouverte au toucher (sinon la demande, ou l'accueil).
	 * @param string $type       Type (voir types()) : la personne peut l'avoir désactivé.
	 * @param int[]  $seulement  Seulement ces personnes du groupe (vide : tout le groupe).
	 */
	public static function notifier( $groupe, $titre, $texte, $demande_id = 0, $url = '', $type = '', $seulement = array() ) {
		if ( '' === $url ) {
			$url = $demande_id ? ETR_Gestion::url( array( 'vue' => 'demande', 'id' => (int) $demande_id ) ) : ETR_Gestion::url();
		}
		$message = array(
			'title' => wp_strip_all_tags( $titre ),
			'body'  => wp_strip_all_tags( $texte ),
			'url'   => $url,
			'tag'   => self::etiquette( $demande_id ),
		);
		$message['boite'] = 1; // Gardée dans la cloche : le service worker la compte (app.js).
		$moi              = get_current_user_id();
		$appareils        = self::comptes_avec_appareil();
		// Toute l'équipe concernée, avec ou sans téléphone (la notification est gardée dans la cloche),
		// et les comptes abonnés dont l'accès vient d'une capacité donnée à un autre rôle.
		$comptes = array_unique( array_merge( array_map( 'intval', wp_list_pluck( ETR_Equipe::membres(), 'ID' ) ), $appareils ) );
		foreach ( $comptes as $user_id ) {
			if ( $user_id === $moi || ! self::concerne( $user_id, $groupe ) ) {
				continue;
			}
			if ( $seulement && ! in_array( $user_id, array_map( 'intval', $seulement ), true ) ) {
				continue;
			}
			if ( $type && in_array( $type, self::types_desactives( $user_id ), true ) ) {
				continue; // Désactivé par la personne (page Notifications) : ni téléphone, ni cloche.
			}
			$telephone = in_array( $user_id, $appareils, true );
			$personnel = $message;
			if ( $telephone ) {
				// Pastille sur l'icône de l'application, mise à jour même application fermée.
				$personnel['badge'] = self::pastille( $user_id );
			}
			/** Permet d'écarter un destinataire ou d'adapter le message. */
			$personnel = apply_filters( 'etr_push_message', $personnel, $user_id, $groupe, $demande_id );
			if ( ! $personnel ) {
				continue;
			}
			self::ranger( $user_id, $personnel, $type, $demande_id );
			if ( $telephone ) {
				self::$file[] = array( $user_id, $personnel );
			}
		}
	}

	/**
	 * Demande modifiée par le traiteur (tant qu'elle est en attente).
	 *
	 * @param int $demande_id Demande.
	 */
	public static function demande_modifiee( $demande_id ) {
		/* translators: %s : traiteur. */
		self::notifier( 'bureau', sprintf( __( 'Demande modifiée : %s', 'espace-traiteur' ), self::traiteur( $demande_id ) ), self::resume( $demande_id ), $demande_id, '', 'modifiee' );
	}

	/**
	 * Demandes dont le devis, le contrat ou l'acompte ont changé pendant la requête.
	 *
	 * @var int[]
	 */
	private static $a_verifier = array();

	/**
	 * Note une demande à vérifier quand son devis, son contrat ou son acompte change.
	 *
	 * @param int    $meta_id  Identifiant (inutilisé).
	 * @param int    $post_id  Contenu.
	 * @param string $meta_key Clé.
	 */
	public static function surveiller_confirmation( $meta_id, $post_id, $meta_key ) {
		if ( in_array( $meta_key, array( '_etr_devis', '_etr_acompte', '_etr_contrat' ), true ) && 'etr_demande' === get_post_type( $post_id ) ) {
			self::$a_verifier[ (int) $post_id ] = true;
		}
	}

	/**
	 * Commande entièrement confirmée (toutes les étapes de « Confirmer ma commande » faites) :
	 * le bureau est prévenu une fois.
	 */
	public static function verifier_confirmations() {
		if ( ! self::$a_verifier || ! class_exists( 'ETR_Confirmation' ) ) {
			return;
		}
		foreach ( array_keys( self::$a_verifier ) as $id ) {
			$etapes  = ETR_Confirmation::etapes( $id );
			$complet = 'validee' === etr_get_statut( $id ) && $etapes && ! array_filter(
				$etapes,
				function ( $e ) {
					return ! $e['fait'];
				}
			);
			$deja    = get_post_meta( $id, '_etr_confirmee_notifiee', true );
			if ( $complet && ! $deja ) {
				update_post_meta( $id, '_etr_confirmee_notifiee', time() );
				/* translators: %s : traiteur. */
				self::notifier( 'bureau', sprintf( __( 'Commande confirmée : %s', 'espace-traiteur' ), self::traiteur( $id ) ), self::resume( $id, true ), $id, '', 'confirmee' );
			} elseif ( ! $complet && $deja ) {
				delete_post_meta( $id, '_etr_confirmee_notifiee' ); // Nouveau devis à accepter : à confirmer de nouveau.
			}
		}
		self::$a_verifier = array();
	}

	/**
	 * Paiement noté à la main par un membre du bureau (virement, chèque, espèces) :
	 * les autres membres du bureau sont prévenus.
	 *
	 * @param int    $demande_id Demande.
	 * @param string $quoi       acompte | caution | facture.
	 * @param float  $montant    Montant (0 : inconnu).
	 */
	public static function paiement_note( $demande_id, $quoi, $montant = 0.0 ) {
		$libelles = array(
			'acompte' => __( 'Acompte reçu', 'espace-traiteur' ),
			'caution' => __( 'Caution reçue', 'espace-traiteur' ),
			'facture' => __( 'Facture payée', 'espace-traiteur' ),
		);
		if ( ! isset( $libelles[ $quoi ] ) ) {
			return;
		}
		$texte = get_the_title( $demande_id ) . ( $montant > 0 ? ' · ' . ETR_Devis::prix( $montant ) : '' );
		$moi   = wp_get_current_user();
		if ( $moi->exists() ) {
			/* translators: %s : personne. */
			$texte .= ' · ' . sprintf( __( 'noté par %s', 'espace-traiteur' ), etr_nom( $moi ) );
		}
		/* translators: 1 : type de paiement, 2 : traiteur. */
		self::notifier( 'bureau', sprintf( __( '%1$s : %2$s', 'espace-traiteur' ), $libelles[ $quoi ], self::traiteur( $demande_id ) ), $texte, $demande_id, '', 'paiement' );
	}

	/**
	 * Garde une notification dans la cloche de la personne. Une ligne par notification : deux
	 * requêtes simultanées n'effacent pas la notification de l'autre.
	 *
	 * @param int    $user_id    Compte.
	 * @param array  $message    { title, body, url }.
	 * @param string $type       Type (voir types()).
	 * @param int    $demande_id Demande concernée.
	 */
	public static function ranger( $user_id, $message, $type = '', $demande_id = 0 ) {
		add_user_meta(
			$user_id,
			self::META_BOITE,
			array(
				't'       => microtime( true ),
				'titre'   => isset( $message['title'] ) ? (string) $message['title'] : '',
				'texte'   => isset( $message['body'] ) ? (string) $message['body'] : '',
				'url'     => isset( $message['url'] ) ? (string) $message['url'] : '',
				'type'    => sanitize_key( $type ),
				'demande' => (int) $demande_id,
			)
		);
		// Les plus anciennes au-delà de 60 jours ou de 60 notifications sont retirées.
		$toutes = self::lignes( $user_id );
		$limite = time() - self::DUREE_BOITE * DAY_IN_SECONDS;
		foreach ( $toutes as $rang => $n ) {
			if ( $rang >= self::MAX_BOITE || $n['t'] < $limite ) {
				delete_user_meta( $user_id, self::META_BOITE, $n );
			}
		}
	}

	/**
	 * Toutes les lignes gardées, les plus récentes d'abord.
	 *
	 * @param int $user_id Compte.
	 * @return array[]
	 */
	private static function lignes( $user_id ) {
		$lignes = array_values(
			array_filter(
				(array) get_user_meta( $user_id, self::META_BOITE ),
				function ( $n ) {
					return is_array( $n ) && isset( $n['t'] );
				}
			)
		);
		usort(
			$lignes,
			function ( $a, $b ) {
				return $b['t'] <=> $a['t'];
			}
		);
		return $lignes;
	}

	/**
	 * Notifications gardées pour la personne (60 jours, 60 au plus), les plus récentes d'abord.
	 *
	 * @param int $user_id Compte.
	 * @return array[] { t, titre, texte, url, type, demande }
	 */
	public static function boite( $user_id ) {
		$limite = time() - self::DUREE_BOITE * DAY_IN_SECONDS;
		return array_slice(
			array_values(
				array_filter(
					self::lignes( $user_id ),
					function ( $n ) use ( $limite ) {
						return $n['t'] >= $limite;
					}
				)
			),
			0,
			self::MAX_BOITE
		);
	}

	/**
	 * Cloche : dernières notifications (équipe et espace traiteur), les nouvelles marquées.
	 *
	 * @param int    $user_id Compte.
	 * @param float  $vu      Heure de la lecture précédente.
	 * @param string $vide    Texte sans notification.
	 */
	public static function afficher_boite( $user_id, $vu, $vide ) {
		$boite  = self::boite( $user_id );
		$types  = self::types();
		$icones = array(
			'nouvelle'         => 'demandes',
			'annulee_traiteur' => 'alerte',
			'annulee'          => 'alerte',
			'livree'           => 'camion',
			'affectation'      => 'camion',
			'reprise'          => 'reprise',
			'incident'         => 'alerte',
			'relance'          => 'alerte',
			'validee'          => 'coche',
			'prete'            => 'coche',
			'rappel'           => 'calendrier',
			'message'          => 'message',
			'devis'            => 'facture',
			'contrat'          => 'facture',
			'paiement'         => 'finances',
			'annulation'       => 'finances',
			'stock'            => 'inventaire',
			'avis'             => 'fete',
			// Espace traiteur.
			'devis_pret'       => 'facture',
			'statut'           => 'coche',
			'en_route'         => 'camion',
			'facture'          => 'facture',
			'releve'           => 'alerte',
			'dates'            => 'calendrier',
			'ajustee'          => 'alerte',
			'modif_demandee'   => 'alerte',
		);
		echo '<section class="etr-panneau etr-boite" aria-labelledby="etr-boite-titre"><h2 class="etr-panneau__titre" id="etr-boite-titre">' . esc_html__( 'Récentes', 'espace-traiteur' ) . '</h2>';
		if ( ! $boite ) {
			echo '<p class="etr-muted">' . esc_html( $vide ) . '</p></section>';
			return;
		}
		$jour = '';
		echo '<ul class="etr-boite__liste">';
		foreach ( $boite as $n ) {
			$t      = (int) $n['t'];
			$date   = wp_date( 'Y-m-d', $t );
			$groupe = current_time( 'Y-m-d' ) === $date ? __( 'Aujourd’hui', 'espace-traiteur' ) : ( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) === $date ? __( 'Hier', 'espace-traiteur' ) : wp_date( 'l j F', $t ) );
			if ( $groupe !== $jour ) {
				$jour = $groupe;
				echo '<li class="etr-boite__jour" aria-hidden="true">' . esc_html( $groupe ) . '</li>';
			}
			$nouvelle = (float) $n['t'] > $vu;
			$heure    = time() - $t < HOUR_IN_SECONDS ? sprintf( /* translators: %s : durée. */ __( 'il y a %s', 'espace-traiteur' ), human_time_diff( $t ) ) : wp_date( get_option( 'time_format', 'H:i' ), $t );
			$libelle  = isset( $types[ $n['type'] ] ) ? $types[ $n['type'] ][1] : '';
			$url      = $n['url'];
			echo '<li class="etr-boite__element' . ( $nouvelle ? ' est-nouvelle' : '' ) . ( 'paiement' === $n['type'] ? ' est-paiement' : '' ) . '">';
			echo $url ? '<a href="' . esc_url( $url ) . '">' : '<div>';
			echo '<span class="etr-boite__icone" aria-hidden="true">' . ETR_Frontend::icone( isset( $icones[ $n['type'] ] ) ? $icones[ $n['type'] ] : 'cloche' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- icône statique.
			echo '<span class="etr-boite__texte"><strong>' . esc_html( $n['titre'] ) . '</strong>' . ( $n['texte'] ? '<span>' . esc_html( $n['texte'] ) . '</span>' : '' ) . '</span>';
			echo '<time class="etr-boite__heure" datetime="' . esc_attr( wp_date( 'c', $t ) ) . '"' . ( $libelle ? ' title="' . esc_attr( $libelle ) . '"' : '' ) . '>' . ( $nouvelle ? '<span class="screen-reader-text">' . esc_html__( 'Nouvelle', 'espace-traiteur' ) . ' · </span>' : '' ) . esc_html( $heure ) . '</time>';
			echo $url ? '</a>' : '</div>';
			echo '</li>';
		}
		echo '</ul></section>';
	}

	/**
	 * Nombre de notifications arrivées depuis la dernière ouverture de la cloche.
	 *
	 * @param int $user_id Compte.
	 * @return int
	 */
	public static function non_lues( $user_id ) {
		$vu = (float) get_user_meta( $user_id, self::META_VU, true );
		return count(
			array_filter(
				self::boite( $user_id ),
				function ( $n ) use ( $vu ) {
					return (float) $n['t'] > $vu;
				}
			)
		);
	}

	/**
	 * La cloche est ouverte : tout ce qui est affiché est lu.
	 *
	 * @param int $user_id Compte.
	 * @return float Heure de la lecture précédente (pour marquer les nouveautés à l'affichage).
	 */
	public static function marquer_lues( $user_id ) {
		$avant = (float) get_user_meta( $user_id, self::META_VU, true );
		update_user_meta( $user_id, self::META_VU, (string) microtime( true ) );
		return $avant;
	}

	/**
	 * Notification à un traiteur : toujours gardée dans la cloche de son espace ; envoyée aussi sur
	 * son iPhone si la fonction « push_traiteur » est active et l'espace installé avec les alertes.
	 *
	 * @param int    $user_id    Traiteur.
	 * @param string $titre      Titre.
	 * @param string $texte      Texte.
	 * @param int    $demande_id Demande ouverte au toucher.
	 * @param string $type       Type (icône de la cloche) : devis_pret, statut, livree, message…
	 * @param string $url        Page ouverte au toucher (sinon la demande, ou l'accueil de l'espace).
	 */
	public static function notifier_traiteur( $user_id, $titre, $texte, $demande_id = 0, $type = '', $url = '' ) {
		$user_id = (int) $user_id;
		if ( ! $user_id ) {
			return;
		}
		// Une demande se partage entre les comptes de la société (fonction « multi_comptes ») :
		// chacun la voit, chacun est prévenu.
		foreach ( $demande_id ? etr_comptes_societe( $user_id ) : array( $user_id ) as $compte ) {
			self::notifier_traiteur_compte( (int) $compte, $titre, $texte, $demande_id, $type, $url );
		}
	}

	/**
	 * Notification à un compte traiteur (voir notifier_traiteur()).
	 *
	 * @param int    $user_id    Traiteur.
	 * @param string $titre      Titre.
	 * @param string $texte      Texte.
	 * @param int    $demande_id Demande.
	 * @param string $type       Type.
	 * @param string $url        Page ouverte au toucher.
	 */
	private static function notifier_traiteur_compte( $user_id, $titre, $texte, $demande_id, $type, $url ) {
		if ( ! etr_est_traiteur( $user_id ) ) {
			return;
		}
		$message = array(
			'title' => wp_strip_all_tags( $titre ),
			'body'  => wp_strip_all_tags( $texte ),
			'url'   => $url ? $url : ( $demande_id ? etr_url( array( 'etr_vue' => 'demande', 'id' => (int) $demande_id ) ) : etr_url() ),
			'tag'   => self::etiquette( $demande_id ),
			'boite' => 1,
		);
		/** Même filtre que pour l'équipe (groupe « traiteur »). */
		$message = apply_filters( 'etr_push_message', $message, $user_id, 'traiteur', $demande_id );
		if ( ! $message ) {
			return;
		}
		if ( $type && in_array( $type, self::types_desactives_traiteur( $user_id ), true ) ) {
			return; // Désactivé par le traiteur : ni cloche, ni iPhone.
		}
		self::ranger( $user_id, $message, $type, $demande_id );
		if ( ETR_Modules::actif( 'push_traiteur' ) && self::appareils( $user_id ) ) {
			self::$file[] = array( $user_id, $message );
		}
	}

	/**
	 * Nombre sur l'icône de l'application : demandes à traiter (bureau), étapes de la tournée
	 * du jour (livreurs). Même règle que les pastilles des onglets.
	 *
	 * @param int $user_id Compte.
	 * @return int
	 */
	private static function pastille( $user_id ) {
		if ( ETR_Equipe::bureau( $user_id ) ) {
			return count(
				get_posts(
					array(
						'post_type'     => 'etr_demande',
						'post_status'   => 'publish',
						'numberposts'   => -1,
						'fields'        => 'ids',
						'no_found_rows' => true,
						'meta_key'      => '_etr_statut', // phpcs:ignore WordPress.DB.SlowDBQuery
						'meta_value'    => 'en_attente', // phpcs:ignore WordPress.DB.SlowDBQuery
					)
				)
			);
		}
		$user = get_userdata( $user_id );
		if ( $user && in_array( 'etr_livreur', ETR_Equipe::roles_equipe( $user ), true ) ) {
			$tournee = ETR_Operations::tournee_de( current_datetime()->format( 'Y-m-d' ), $user_id );
			return count( $tournee['livraisons'] ) + count( $tournee['reprises'] );
		}
		return 0;
	}

	/**
	 * La personne fait-elle partie du groupe ?
	 *
	 * @param int    $user_id Compte.
	 * @param string $groupe  bureau | terrain | preparateur | livreur.
	 * @return bool
	 */
	private static function concerne( $user_id, $groupe ) {
		if ( ! ETR_Equipe::acces( $user_id ) || ETR_Equipe::acces_retire( $user_id ) ) {
			return false;
		}
		if ( 'bureau' === $groupe ) {
			return ETR_Equipe::bureau( $user_id );
		}
		// Rôles réellement donnés (le bureau a aussi les droits du terrain, sans en recevoir les alertes).
		$user     = get_userdata( $user_id );
		$attendus = array(
			'terrain'     => array( 'etr_preparateur', 'etr_livreur' ),
			'preparateur' => array( 'etr_preparateur' ),
			'livreur'     => array( 'etr_livreur' ),
		);
		return $user && isset( $attendus[ $groupe ] ) && array_intersect( $attendus[ $groupe ], ETR_Equipe::roles_equipe( $user ) );
	}

	/**
	 * Envoie la file (après le traitement de la page : l'action reste rapide).
	 */
	public static function vider_file() {
		if ( ! self::$file || ! self::cles() ) {
			return;
		}
		$file       = self::$file;
		self::$file = array();
		// La page est déjà envoyée au navigateur : l'envoi des notifications ne la ralentit pas.
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
		$ok     = 0;
		$echecs = array();
		foreach ( $file as $element ) {
			list( $user_id, $message ) = $element;
			foreach ( self::appareils( $user_id ) as $appareil ) {
				$resultat = self::envoyer( $appareil, $message );
				if ( true === $resultat ) {
					++$ok;
				} elseif ( 'expire' === $resultat ) {
					self::retirer_appareil( $user_id, $appareil['endpoint'] ); // Notifications désactivées ou app supprimée.
				} else {
					$echecs[] = (string) $resultat;
				}
			}
		}
		if ( $ok || $echecs ) {
			ETR_Sante::evenement( 'push', ! $echecs, $echecs ? reset( $echecs ) : '' ); // Relevé de la page Santé.
		}
	}

	/**
	 * Nom du traiteur d'une demande.
	 *
	 * @param int $demande_id Demande.
	 * @return string
	 */
	private static function traiteur( $demande_id ) {
		return etr_nom( get_userdata( (int) get_post_field( 'post_author', $demande_id ) ) );
	}

	/**
	 * Résumé court : événement, date, nombre d'articles.
	 *
	 * @param int  $demande_id Demande.
	 * @param bool $livraison  Mettre en avant la date de livraison.
	 * @return string
	 */
	private static function resume( $demande_id, $livraison = false ) {
		$parties   = array( get_the_title( $demande_id ) );
		$evenement = (string) get_post_meta( $demande_id, '_etr_date_evenement', true );
		$livree_le = (string) get_post_meta( $demande_id, '_etr_date_livraison', true );
		if ( $livraison && $livree_le ) {
			/* translators: %s : date. */
			$parties[] = sprintf( __( 'livraison le %s', 'espace-traiteur' ), etr_format_date( $livree_le ) );
		} elseif ( $evenement ) {
			$parties[] = etr_format_date( $evenement );
		}
		$articles = array_sum( wp_list_pluck( etr_get_lignes( $demande_id ), 'quantite' ) );
		if ( $articles ) {
			/* translators: %s : nombre d'articles. */
			$parties[] = sprintf( _n( '%s article', '%s articles', $articles, 'espace-traiteur' ), number_format_i18n( $articles ) );
		}
		return implode( ' · ', array_filter( $parties ) );
	}

	/* ------------------------------------------------------------------ */
	/* Envoi                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Envoie un message chiffré à un appareil.
	 *
	 * @param array $appareil Appareil.
	 * @param array $message  { title, body, url, tag }.
	 * @return true|string True, « expire » (appareil à retirer) ou raison de l'échec.
	 */
	public static function envoyer( $appareil, $message ) {
		$cles = self::cles();
		if ( ! $cles ) {
			return 'openssl';
		}
		$corps = self::chiffrer( wp_json_encode( $message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $appareil['p256dh'], $appareil['auth'] );
		$jeton = self::jeton( $appareil['endpoint'], $cles );
		if ( null === $corps || null === $jeton ) {
			return 'chiffrement';
		}
		$reponse = wp_remote_post(
			$appareil['endpoint'],
			array(
				'timeout' => 8,
				'headers' => array(
					'Content-Type'     => 'application/octet-stream',
					'Content-Encoding' => 'aes128gcm',
					'TTL'              => (string) DAY_IN_SECONDS,
					'Urgency'          => 'high',
					'Authorization'    => 'vapid t=' . $jeton . ', k=' . $cles['publique'],
				),
				'body'    => $corps,
			)
		);
		if ( is_wp_error( $reponse ) ) {
			return $reponse->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $reponse );
		if ( $code >= 200 && $code < 300 ) {
			return true;
		}
		if ( 404 === $code || 410 === $code ) {
			return 'expire';
		}
		return 'HTTP ' . $code . ' ' . substr( wp_strip_all_tags( (string) wp_remote_retrieve_body( $reponse ) ), 0, 120 );
	}

	/**
	 * Étiquette d'une notification : unique, pour que chaque alerte s'affiche avec son bandeau
	 * et son son (sur iPhone, une notification de même étiquette remplace l'ancienne sans bruit).
	 * Pas d'en-tête « Topic » non plus : le service de notification ne garderait que la dernière
	 * alerte en attente d'un même sujet.
	 *
	 * @param int $demande_id Demande.
	 * @return string
	 */
	private static function etiquette( $demande_id ) {
		return 'etr-' . ( $demande_id ? (int) $demande_id . '-' : '' ) . strtolower( wp_generate_password( 8, false ) );
	}

	/**
	 * Chiffre un message pour un appareil (RFC 8291, « aes128gcm »).
	 *
	 * @param string $texte  Message.
	 * @param string $p256dh Clé publique de l'appareil (base64url, 65 octets).
	 * @param string $auth   Secret de l'appareil (base64url, 16 octets).
	 * @return string|null Corps de la requête.
	 */
	public static function chiffrer( $texte, $p256dh, $auth ) {
		$cle_appareil = self::d64( $p256dh );
		$secret       = self::d64( $auth );
		$paire        = self::nouvelle_paire();
		$pub_appareil = openssl_pkey_get_public( self::pem_publique( $cle_appareil ) );
		if ( ! $paire || ! $pub_appareil ) {
			return null;
		}
		$partage = openssl_pkey_derive( $pub_appareil, openssl_pkey_get_private( $paire['privee'] ), 32 );
		if ( false === $partage ) {
			return null;
		}

		// Clé d'entrée (RFC 8291 §3.3), puis clé de contenu et nonce (RFC 8188 §2.2).
		$prk_cle = hash_hmac( 'sha256', $partage, $secret, true );
		$ikm     = hash_hmac( 'sha256', "WebPush: info\0" . $cle_appareil . $paire['publique'] . "\x01", $prk_cle, true );
		$sel     = random_bytes( 16 );
		$prk     = hash_hmac( 'sha256', $ikm, $sel, true );
		$cek     = substr( hash_hmac( 'sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true ), 0, 16 );
		$nonce   = substr( hash_hmac( 'sha256', "Content-Encoding: nonce\0\x01", $prk, true ), 0, 12 );

		$etiquette = '';
		$chiffre   = openssl_encrypt( $texte . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $etiquette, '', 16 );
		if ( false === $chiffre ) {
			return null;
		}
		// En-tête : sel, taille d'enregistrement (4096), longueur et clé publique de l'envoi.
		return $sel . pack( 'N', 4096 ) . chr( 65 ) . $paire['publique'] . $chiffre . $etiquette;
	}

	/**
	 * Jeton VAPID (JWT ES256) pour le service de l'appareil.
	 *
	 * @param string $endpoint Adresse du service.
	 * @param array  $cles     Clés du site.
	 * @return string|null
	 */
	public static function jeton( $endpoint, $cles ) {
		$parties = wp_parse_url( $endpoint );
		$entete  = self::b64( wp_json_encode( array( 'typ' => 'JWT', 'alg' => 'ES256' ) ) );
		$contenu = self::b64(
			wp_json_encode(
				array(
					'aud' => $parties['scheme'] . '://' . $parties['host'],
					'exp' => time() + 12 * HOUR_IN_SECONDS,
					'sub' => self::sujet(),
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		$signature = '';
		if ( ! openssl_sign( $entete . '.' . $contenu, $signature, $cles['privee'], OPENSSL_ALGO_SHA256 ) ) {
			return null;
		}
		$brute = self::signature_brute( $signature );
		return null === $brute ? null : $entete . '.' . $contenu . '.' . self::b64( $brute );
	}

	/**
	 * Contact du site pour les services de notification (adresse https du site, sinon e-mail).
	 *
	 * @return string
	 */
	private static function sujet() {
		$site = home_url( '/' );
		return (string) apply_filters( 'etr_push_sujet', 0 === strpos( $site, 'https://' ) ? untrailingslashit( $site ) : 'mailto:' . get_option( 'admin_email' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Outils cryptographiques                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Nouvelle paire de clés P-256.
	 *
	 * @return array|null { publique : 65 octets (04 || x || y), privee : PEM }
	 */
	private static function nouvelle_paire() {
		$cle = openssl_pkey_new(
			array(
				'curve_name'       => 'prime256v1',
				'private_key_type' => OPENSSL_KEYTYPE_EC,
			)
		);
		if ( ! $cle ) {
			return null;
		}
		$details = openssl_pkey_get_details( $cle );
		$privee  = '';
		if ( empty( $details['ec']['x'] ) || ! openssl_pkey_export( $cle, $privee ) ) {
			return null;
		}
		return array(
			'publique' => "\x04" . str_pad( $details['ec']['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $details['ec']['y'], 32, "\0", STR_PAD_LEFT ),
			'privee'   => $privee,
		);
	}

	/**
	 * Clé publique P-256 brute (65 octets) → PEM.
	 *
	 * @param string $brute Clé.
	 * @return string
	 */
	private static function pem_publique( $brute ) {
		$der = hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . $brute;
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- format PEM.
	}

	/**
	 * Signature ECDSA DER → r || s (64 octets), format attendu par JWT.
	 *
	 * @param string $der Signature DER.
	 * @return string|null
	 */
	private static function signature_brute( $der ) {
		$pos = 2; // SEQUENCE, longueur.
		if ( strlen( $der ) < 8 || "\x30" !== $der[0] ) {
			return null;
		}
		$brute = '';
		for ( $i = 0; $i < 2; $i++ ) {
			if ( "\x02" !== $der[ $pos ] ) {
				return null;
			}
			$longueur = ord( $der[ $pos + 1 ] );
			$entier   = substr( $der, $pos + 2, $longueur );
			$pos     += 2 + $longueur;
			$brute   .= str_pad( ltrim( $entier, "\0" ), 32, "\0", STR_PAD_LEFT );
		}
		return 64 === strlen( $brute ) ? $brute : null;
	}

	/**
	 * Base64url sans remplissage.
	 *
	 * @param string $donnees Octets.
	 * @return string
	 */
	public static function b64( $donnees ) {
		return rtrim( strtr( base64_encode( $donnees ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Base64url → octets.
	 *
	 * @param string $texte Texte.
	 * @return string
	 */
	public static function d64( $texte ) {
		$texte = strtr( (string) $texte, '-_', '+/' );
		return (string) base64_decode( $texte . str_repeat( '=', ( 4 - strlen( $texte ) % 4 ) % 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	}
}
