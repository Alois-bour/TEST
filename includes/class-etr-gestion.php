<?php
/**
 * Espace de gestion autonome (plein écran) pour l'équipe : tableau de bord,
 * demandes, planning, traiteurs et catalogue, hors de l'administration WordPress.
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/gestion/trait-exports.php';
require_once __DIR__ . '/gestion/trait-tableau.php';
require_once __DIR__ . '/gestion/trait-demandes.php';
require_once __DIR__ . '/gestion/trait-planning.php';
require_once __DIR__ . '/gestion/trait-traiteurs.php';
require_once __DIR__ . '/gestion/trait-equipe.php';
require_once __DIR__ . '/gestion/trait-catalogue.php';

/**
 * Espace de gestion, à l'adresse /gestion-traiteur/.
 */
class ETR_Gestion {
	use ETR_Gestion_Exports, ETR_Gestion_Tableau, ETR_Gestion_Demandes, ETR_Gestion_Planning, ETR_Gestion_Traiteurs, ETR_Gestion_Equipe, ETR_Gestion_Catalogue;

	const PAR_PAGE = 25;

	/**
	 * Erreurs du formulaire d'ajout de traiteur (réaffiché sans redirection).
	 *
	 * @var array
	 */
	private static $erreurs_traiteur = array();

	/**
	 * Erreurs du formulaire d'ajout d'un membre de l'équipe.
	 *
	 * @var array
	 */
	private static $erreurs_membre = array();

	/**
	 * Heure de la lecture précédente de la cloche (écran Notifications) : -1 hors de cet écran.
	 *
	 * @var float
	 */
	private static $notifs_vu_avant = -1.0;

	/**
	 * Cache des demandes.
	 *
	 * @var int[]|null
	 */
	private static $demandes = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'regle_reecriture' ) );
		add_filter( 'query_vars', array( __CLASS__, 'variables' ) );
		add_action( 'template_redirect', array( __CLASS__, 'controleur' ), 1 );
		add_filter( 'template_include', array( __CLASS__, 'gabarit' ), 100 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'body_class', array( __CLASS__, 'classe_body' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'barre_admin' ), 20 );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'titre_document' ), 20 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 5 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'noeud_barre_admin' ), 80 );
	}

	/**
	 * Identifiant d'URL de l'espace de gestion.
	 *
	 * @return string
	 */
	public static function slug() {
		return trim( (string) apply_filters( 'etr_gestion_slug', 'gestion-traiteur' ), '/' );
	}

	/**
	 * Règle de réécriture /gestion-traiteur/.
	 */
	public static function regle_reecriture() {
		add_rewrite_rule( '^' . preg_quote( self::slug(), '/' ) . '/?$', 'index.php?etr_gestion=1', 'top' );
	}

	/**
	 * Variable de requête.
	 *
	 * @param string[] $vars Variables.
	 * @return string[]
	 */
	public static function variables( $vars ) {
		$vars[] = 'etr_gestion';
		return $vars;
	}

	/**
	 * URL de l'espace de gestion.
	 *
	 * @param array $args Paramètres.
	 * @return string
	 */
	public static function url( $args = array() ) {
		$url = get_option( 'permalink_structure' )
			? home_url( user_trailingslashit( self::slug() ) )
			: add_query_arg( 'etr_gestion', '1', home_url( '/' ) );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	/**
	 * Sommes-nous dans l'espace de gestion ?
	 *
	 * @return bool
	 */
	public static function actif() {
		return (bool) get_query_var( 'etr_gestion' );
	}

	/* ------------------------------------------------------------------ */
	/* Accès, actions, gabarit                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Contrôle d'accès puis traitement des actions (redirection après envoi).
	 */
	public static function controleur() {
		if ( ! self::actif() ) {
			return;
		}
		nocache_headers();
		etr_entetes_securite();

		// Jeton frais pour renvoyer les saisies faites sans réseau (la page en cache a un jeton ancien).
		if ( isset( $_GET['etr_jeton'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- lecture seule.
			if ( ! is_user_logged_in() || ! ETR_Equipe::acces() ) {
				wp_send_json_error( array( 'message' => __( 'Reconnectez-vous pour envoyer les saisies en attente.', 'espace-traiteur' ) ), 401 );
			}
			wp_send_json_success( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
		}

		// Connexion, mot de passe oublié, choix du mot de passe : dans l'application même
		// (une app installée sur iPhone a ses propres cookies), voir ETR_Equipe_Acces.
		if ( ETR_Equipe_Acces::preparer() ) {
			self::page_trouvee();
			header( 'X-ETR-Page: connexion' ); // Le service worker efface alors les pages gardées.
			return;
		}
		if ( ETR_Access::traiteur_seulement( get_current_user_id() ) ) {
			wp_safe_redirect( etr_url() );
			exit;
		}
		if ( ! ETR_Equipe::acces() ) {
			wp_die( esc_html__( 'L’espace de gestion est réservé à l’équipe.', 'espace-traiteur' ), '', array( 'response' => 403 ) );
		}

		self::page_trouvee();
		// Personne de l'équipe : les pages autonomes (bons, étiquettes) ne touchent pas aux pages
		// gardées sur le téléphone ; les vraies pages de l'application remplacent cet en-tête plus bas.
		header( 'X-ETR-Page: document' );

		$action = isset( $_REQUEST['etr_gestion_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['etr_gestion_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- vérifié par action.
		// Actions du terrain (droits vérifiés par chaque action) ; toutes les autres sont au bureau.
		$terrain = (array) apply_filters( 'etr_gestion_actions_terrain', array( 'tout_compter' ) );
		if ( $action && ! ETR_Equipe::bureau() && ! in_array( $action, $terrain, true ) ) {
			wp_die( esc_html__( 'Cette action est réservée au bureau.', 'espace-traiteur' ), '', array( 'response' => 403 ) );
		}
		if ( 'decision' === $action ) {
			self::action_decision();
		} elseif ( 'tarif' === $action ) {
			self::action_tarif();
		} elseif ( 'creer_traiteur' === $action ) {
			self::action_creer_traiteur();
		} elseif ( 'inviter' === $action || 'basculer' === $action ) {
			self::action_compte( $action );
		} elseif ( 'export' === $action ) {
			self::action_export();
		} elseif ( 'creer_membre' === $action ) {
			self::action_creer_membre();
		} elseif ( 'membre' === $action ) {
			self::action_membre();
		} elseif ( $action ) {
			/** Actions du bureau ajoutées par les fonctions activables (ETR_Modules). */
			do_action( 'etr_gestion_action', $action );
		}

		// Photos et signatures (fichiers privés), étiquettes QR (page autonome).
		// phpcs:disable WordPress.Security.NonceVerification -- simples lectures, droits vérifiés.
		$vue_demandee = isset( $_GET['vue'] ) ? sanitize_key( wp_unslash( $_GET['vue'] ) ) : '';
		if ( 'fichier' === $vue_demandee ) {
			ETR_Fichiers::servir( isset( $_GET['f'] ) ? sanitize_file_name( wp_unslash( $_GET['f'] ) ) : '' );
		}
		if ( 'bon-livraison' === $vue_demandee && ETR_Modules::actif( 'bon_livraison' ) ) {
			$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			if ( ! self::demande_visible( $id ) || ! ETR_Operations::livraison( $id ) ) {
				wp_die( esc_html__( 'Bon de livraison introuvable.', 'espace-traiteur' ), '', array( 'response' => 404 ) );
			}
			ETR_Bon_Livraison::servir( $id );
		}
		if ( 'etiquettes' === $vue_demandee ) {
			ETR_Terrain::etiquettes( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
		}
		// phpcs:enable

		// Bons imprimables : page autonome, hors application.
		if ( isset( $_GET['vue'], $_GET['id'] ) && 'bon' === $_GET['vue'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$id = absint( $_GET['id'] ); // phpcs:ignore WordPress.Security.NonceVerification
			if ( ! self::demande_visible( $id ) ) {
				wp_die( esc_html__( 'Demande introuvable.', 'espace-traiteur' ), '', array( 'response' => 404 ) );
			}
			ETR_Bons::afficher( $id, isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '', self::url_demande( $id ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}

		// Seulement les vraies pages de l'application (pas les exports, PDF, photos, étiquettes,
		// qui partent plus haut) : gardables pour le hors connexion par le service worker.
		header( 'X-ETR-Page: app' );
	}

	/**
	 * L'espace de gestion est une vraie page (ni accueil, ni « introuvable »).
	 */
	private static function page_trouvee() {
		global $wp_query;
		$wp_query->is_home = false;
		$wp_query->is_404  = false;
		status_header( 200 );
	}

	/**
	 * Enregistre la décision sur une demande.
	 */
	private static function action_decision() {
		$id = isset( $_POST['demande_id'] ) ? absint( $_POST['demande_id'] ) : 0;
		check_admin_referer( 'etr_gestion_decision_' . $id, 'etr_nonce' );
		if ( ! $id || 'etr_demande' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'Demande introuvable.', 'espace-traiteur' ), '', array( 'response' => 403 ) );
		}
		$statut  = isset( $_POST['etr_statut'] ) ? sanitize_key( wp_unslash( $_POST['etr_statut'] ) ) : '';
		$reponse = isset( $_POST['etr_reponse'] ) ? sanitize_textarea_field( wp_unslash( $_POST['etr_reponse'] ) ) : '';
		// « Valider et envoyer le devis » : un seul e-mail au traiteur (le devis annonce la validation).
		$devis = ! empty( $_POST['etr_devis'] ) && 'validee' === $statut && ETR_Modules::actif( 'devis' ) && ! ETR_Devis::devis( $id ) && etr_get_lignes( $id );
		ETR_Notifications::$avec_devis = $devis;
		$change = ETR_Admin::appliquer_decision( $id, $statut, $reponse );
		ETR_Notifications::$avec_devis = false;
		if ( $devis && 'validee' === etr_get_statut( $id ) ) {
			ETR_Devis::envoyer_devis( $id, $change );
		}

		wp_safe_redirect(
			self::url(
				array(
					'vue'     => 'demande',
					'id'      => $id,
					'etr_msg' => $devis ? 'valide_devis' : ( $change ? 'statut' : 'enregistre' ),
				)
			)
		);
		exit;
	}

	/**
	 * Enregistre la remise et les frais de livraison d'une demande.
	 */
	private static function action_tarif() {
		$id = isset( $_POST['demande_id'] ) ? absint( $_POST['demande_id'] ) : 0;
		check_admin_referer( 'etr_gestion_tarif_' . $id, 'etr_nonce' );
		if ( ! $id || 'etr_demande' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'Demande introuvable.', 'espace-traiteur' ), '', array( 'response' => 403 ) );
		}
		$remise    = isset( $_POST['etr_remise_pct'] ) ? sanitize_text_field( wp_unslash( $_POST['etr_remise_pct'] ) ) : '';
		$livraison = isset( $_POST['etr_frais_livraison'] ) ? sanitize_text_field( wp_unslash( $_POST['etr_frais_livraison'] ) ) : '';
		ETR_Admin::appliquer_tarif( $id, $remise, $livraison );

		wp_safe_redirect(
			self::url(
				array(
					'vue'     => 'demande',
					'id'      => $id,
					'etr_msg' => 'tarif',
				)
			)
		);
		exit;
	}

	/**
	 * Création d'un traiteur : redirection si réussie, sinon formulaire réaffiché.
	 */
	private static function action_creer_traiteur() {
		check_admin_referer( 'etr_gestion_creer_traiteur', 'etr_nonce' );
		if ( ! ETR_Equipe::bureau() ) {
			wp_die( esc_html__( 'Vous n’avez pas le droit de créer des comptes.', 'espace-traiteur' ), '', array( 'response' => 403 ) );
		}
		$donnees = array();
		foreach ( array( 'societe', 'contact', 'email', 'telephone', 'identifiant' ) as $cle ) {
			$donnees[ $cle ] = isset( $_POST[ $cle ] ) ? wp_unslash( $_POST[ $cle ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- nettoyé par creer_compte().
		}
		$resultat = ETR_Traiteurs::creer_compte( $donnees, ! empty( $_POST['envoyer_invitation'] ) );
		if ( is_wp_error( $resultat ) ) {
			self::$erreurs_traiteur = array( $resultat->get_error_code() );
			return;
		}
		wp_safe_redirect(
			self::url(
				array(
					'vue'     => 'traiteurs',
					'etr_msg' => ETR_Traiteurs::code_creation( $resultat ),
				)
			)
		);
		exit;
	}

	/**
	 * Ajout d'un membre de l'équipe : redirection si réussi, sinon formulaire réaffiché.
	 */
	private static function action_creer_membre() {
		check_admin_referer( 'etr_gestion_creer_membre', 'etr_nonce' );
		$donnees = array();
		foreach ( array( 'nom', 'email', 'telephone' ) as $cle ) {
			$donnees[ $cle ] = isset( $_POST[ $cle ] ) ? wp_unslash( $_POST[ $cle ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- nettoyé par creer_membre().
		}
		$donnees['roles'] = isset( $_POST['roles'] ) ? (array) wp_unslash( $_POST['roles'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- liste blanche dans creer_membre().
		$resultat         = ETR_Equipe::creer_membre( $donnees, ! empty( $_POST['envoyer_invitation'] ) );
		if ( is_wp_error( $resultat ) ) {
			self::$erreurs_membre = array( $resultat->get_error_code() );
			return;
		}
		wp_safe_redirect(
			self::url(
				array(
					'vue'     => 'equipe',
					'etr_msg' => 'membre_' . ETR_Traiteurs::code_creation( $resultat ),
				)
			)
		);
		exit;
	}

	/**
	 * Action sur un membre de l'équipe : changer de rôle, inviter, retirer ou rendre l'accès.
	 */
	private static function action_membre() {
		$user_id = isset( $_POST['user'] ) ? absint( $_POST['user'] ) : 0;
		check_admin_referer( 'etr_gestion_membre_' . $user_id, 'etr_nonce' );
		$op    = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$roles = isset( $_POST['roles'] ) ? (array) wp_unslash( $_POST['roles'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- liste blanche dans modifier_membre().
		$msg   = ETR_Equipe::modifier_membre( $user_id, $op, $roles );
		if ( is_wp_error( $msg ) ) {
			wp_die( esc_html( $msg->get_error_message() ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect(
			self::url(
				array(
					'vue'     => 'equipe',
					'etr_msg' => $msg,
				)
			)
		);
		exit;
	}

	/**
	 * Renvoi d'invitation ou (dés)activation d'un accès.
	 *
	 * @param string $action inviter|basculer.
	 */
	private static function action_compte( $action ) {
		$user_id = isset( $_POST['user'] ) ? absint( $_POST['user'] ) : 0;
		check_admin_referer( 'etr_gestion_' . $action . '_' . $user_id, 'etr_nonce' );
		$user = get_userdata( $user_id );
		if ( ! $user || ! in_array( 'traiteur', (array) $user->roles, true ) ) {
			wp_die( esc_html__( 'Traiteur introuvable.', 'espace-traiteur' ), '', array( 'response' => 404 ) );
		}
		if ( 'inviter' === $action ) {
			$msg = ETR_Traiteurs::envoyer_invitation( $user ) ? 'invite' : 'mail_echec';
		} else {
			$msg = ETR_Traiteurs::basculer_acces( $user_id );
		}
		wp_safe_redirect(
			self::url(
				array(
					'vue'     => 'traiteurs',
					'etr_msg' => $msg,
				)
			)
		);
		exit;
	}

	/**
	 * Gabarit plein écran.
	 *
	 * @param string $gabarit Gabarit prévu.
	 * @return string
	 */
	public static function gabarit( $gabarit ) {
		return self::actif() ? ETR_DIR . 'templates/gestion.php' : $gabarit;
	}

	/**
	 * Styles et scripts.
	 */
	public static function assets() {
		if ( ! self::actif() ) {
			return;
		}
		wp_enqueue_style( 'espace-traiteur', ETR_URL . 'assets/css/espace-traiteur.css', array(), ETR_VERSION );
		wp_enqueue_style( 'espace-traiteur-gestion', ETR_URL . 'assets/css/gestion.css', array( 'espace-traiteur' ), ETR_VERSION );
		wp_enqueue_script( 'espace-traiteur-gestion', ETR_URL . 'assets/js/gestion.js', array(), ETR_VERSION, true );
		wp_enqueue_script( 'espace-traiteur-app', ETR_URL . 'assets/js/app.js', array(), ETR_VERSION, true );
		wp_enqueue_script( 'espace-traiteur-cookies', ETR_URL . 'assets/js/cookies.js', array(), ETR_VERSION, true );
		wp_localize_script( 'espace-traiteur-app', 'etrApp', ETR_PWA::config_script() );
		if ( ETR_Cles_Acces::disponible() && ( ETR_Equipe_Acces::ecran() || is_user_logged_in() ) ) {
			wp_enqueue_script( 'espace-traiteur-cles', ETR_URL . 'assets/js/cles-acces.js', array(), ETR_VERSION, true );
			wp_localize_script(
				'espace-traiteur-cles',
				'etrCles',
				array(
					'api'   => esc_url_raw( rest_url( ETR_Push::API . ETR_Cles_Acces::ROUTE ) ),
					'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				)
			);
		}
		if ( ETR_Equipe_Acces::ecran() ) {
			wp_enqueue_script( 'espace-traiteur-connexion', ETR_URL . 'assets/js/connexion.js', array(), ETR_VERSION, true );
		} elseif ( is_user_logged_in() ) {
			// Boîte d'envoi hors connexion d'abord : elle reçoit la configuration, terrain.js s'en sert.
			wp_enqueue_script( 'espace-traiteur-hors-ligne', ETR_URL . 'assets/js/hors-ligne.js', array(), ETR_VERSION, true );
			wp_enqueue_script( 'espace-traiteur-terrain', ETR_URL . 'assets/js/terrain.js', array( 'espace-traiteur-hors-ligne' ), ETR_VERSION, true );
			if ( ETR_Modules::actif( 'en_route' ) || ETR_Modules::actif( 'deplacer_dates' ) ) {
				wp_enqueue_script( 'espace-traiteur-modules', ETR_URL . 'assets/js/modules.js', array( 'espace-traiteur-hors-ligne', 'espace-traiteur-app' ), ETR_VERSION, true );
			}
			wp_localize_script(
				'espace-traiteur-hors-ligne',
				'etrTerrain',
				array(
					'api'       => esc_url_raw( rest_url( ETR_Push::API . '/terrain/' ) ),
					'nonce'     => wp_create_nonce( 'wp_rest' ),
					'jsqr'      => ETR_URL . 'assets/vendor/jsqr.min.js?ver=' . ETR_VERSION,
					'maxPhotos' => ETR_Operations::MAX_PHOTOS,
					'hote'      => (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
					'gestion'   => self::url(),
					'utilisateur' => get_current_user_id(), // Saisies hors connexion rejouées pour la même personne.
					'apiNotifs' => ETR_Push::disponible() ? esc_url_raw( rest_url( ETR_Push::API . '/notifications/' ) ) : '',
				)
			);
		}
		if ( ! ETR_Equipe_Acces::ecran() && is_user_logged_in() && ETR_Push::disponible() ) {
			wp_enqueue_script( 'espace-traiteur-notifications', ETR_URL . 'assets/js/notifications.js', array( 'espace-traiteur-app' ), ETR_VERSION, true );
			wp_localize_script(
				'espace-traiteur-notifications',
				'etrNotifs',
				array(
					'cle'   => ETR_Push::cle_publique(),
					'api'   => esc_url_raw( rest_url( ETR_Push::API . '/notifications/' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
					'utilisateur' => get_current_user_id(),
				)
			);
		}
	}

	/**
	 * Classes sur <body>.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public static function classe_body( $classes ) {
		if ( self::actif() ) {
			$classes[] = 'etr-plein-ecran';
			$classes[] = 'etr-page-gestion';
		}
		return $classes;
	}

	/**
	 * Pas de barre d'administration dans l'espace de gestion.
	 *
	 * @param bool $afficher Valeur par défaut.
	 * @return bool
	 */
	public static function barre_admin( $afficher ) {
		return self::actif() ? false : $afficher;
	}

	/**
	 * Titre de l'onglet.
	 *
	 * @param string $titre Titre.
	 * @return string
	 */
	public static function titre_document( $titre ) {
		if ( ! self::actif() ) {
			return $titre;
		}
		$vues = self::vues();
		$vue  = self::vue_courante();
		$nom  = isset( $vues[ $vue ] ) ? $vues[ $vue ][0] : __( 'Demande', 'espace-traiteur' );
		if ( ETR_Equipe_Acces::ecran() ) {
			$nom = ETR_Equipe_Acces::titre();
		}
		return $nom . ' – ' . __( 'Gestion', 'espace-traiteur' ) . ' – ' . etr_nom_site();
	}

	/**
	 * Lien dans le menu « Espace traiteur » de l'administration.
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=etr_demande',
			__( 'Espace de gestion', 'espace-traiteur' ),
			__( 'Espace de gestion', 'espace-traiteur' ),
			'gerer_espace_traiteur',
			self::url(),
			'',
			0
		);
	}

	/**
	 * Lien dans la barre d'administration.
	 *
	 * @param WP_Admin_Bar $barre Barre.
	 */
	public static function noeud_barre_admin( $barre ) {
		if ( ! etr_est_gestionnaire() ) {
			return;
		}
		$barre->add_node(
			array(
				'id'    => 'etr-gestion',
				'title' => __( 'Gestion traiteurs', 'espace-traiteur' ),
				'href'  => self::url(),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Données                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Statuts visibles par le préparateur et le livreur (le bureau voit tout).
	 *
	 * @return string[]
	 */
	private static function statuts_terrain() {
		return array( 'validee', 'livree', 'cloturee' );
	}

	/**
	 * La demande est-elle visible par l'utilisateur courant ?
	 *
	 * @param int $id Demande.
	 * @return bool
	 */
	public static function demande_visible( $id ) {
		return $id && 'etr_demande' === get_post_type( $id ) && 'publish' === get_post_status( $id )
			&& ( ETR_Equipe::bureau() || in_array( etr_get_statut( $id ), self::statuts_terrain(), true ) );
	}

	/**
	 * Demandes publiées visibles par l'utilisateur courant (méta préchargées).
	 * Préparateurs et livreurs ne voient que les demandes validées, livrées ou clôturées :
	 * planning, liste, fiche et bons en découlent.
	 *
	 * @return int[]
	 */
	private static function demandes() {
		if ( null === self::$demandes ) {
			self::$demandes = get_posts(
				array(
					'post_type'              => 'etr_demande',
					'post_status'            => 'publish',
					'numberposts'            => -1,
					'fields'                 => 'ids',
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				)
			);
			if ( self::$demandes ) {
				update_meta_cache( 'post', self::$demandes );
				_prime_post_caches( self::$demandes, false, false );
			}
			if ( ! ETR_Equipe::bureau() ) {
				self::$demandes = array_values( array_filter( self::$demandes, array( __CLASS__, 'demande_visible' ) ) );
			}
		}
		return self::$demandes;
	}

	/**
	 * Date d'une demande (méta).
	 *
	 * @param int    $id  ID.
	 * @param string $cle evenement|livraison|reprise.
	 * @return string
	 */
	private static function date( $id, $cle ) {
		$date = (string) get_post_meta( $id, '_etr_date_' . $cle, true );
		return etr_date_valide( $date ) ? $date : '';
	}

	/**
	 * Aujourd'hui (fuseau du site).
	 *
	 * @return string
	 */
	private static function aujourdhui() {
		return current_time( 'Y-m-d' );
	}

	/**
	 * Tri : à venir d'abord (de la plus proche à la plus lointaine), puis passées (de la plus récente à la plus ancienne).
	 *
	 * @param int[] $ids Demandes.
	 * @return int[]
	 */
	private static function trier( $ids ) {
		$jour = self::aujourdhui();
		usort(
			$ids,
			function ( $a, $b ) use ( $jour ) {
				$da = self::date( $a, 'evenement' );
				$db = self::date( $b, 'evenement' );
				$pa = ( ! $da || $da < $jour ) ? 1 : 0;
				$pb = ( ! $db || $db < $jour ) ? 1 : 0;
				if ( $pa !== $pb ) {
					return $pa - $pb;
				}
				return $pa ? strcmp( $db, $da ) : strcmp( $da, $db );
			}
		);
		return $ids;
	}

	/**
	 * Mouvements (livraisons, événements, reprises) entre deux dates, par jour.
	 *
	 * @param string $debut Début AAAA-MM-JJ.
	 * @param string $fin   Fin AAAA-MM-JJ.
	 * @return array<string,array[]> date => liste de { type, id }.
	 */
	private static function mouvements( $debut, $fin ) {
		$jours   = array();
		$actifs  = array( 'en_attente', 'validee', 'livree' );
		$ordre   = array(
			'livraison' => 0,
			'evenement' => 1,
			'reprise'   => 2,
		);
		foreach ( self::demandes() as $id ) {
			if ( ! in_array( etr_get_statut( $id ), $actifs, true ) ) {
				continue;
			}
			foreach ( $ordre as $type => $rang ) {
				$date = self::date( $id, $type );
				if ( $date && $date >= $debut && $date <= $fin ) {
					$jours[ $date ][] = array(
						'type' => $type,
						'id'   => $id,
					);
				}
			}
		}
		foreach ( $jours as &$liste ) {
			usort(
				$liste,
				function ( $a, $b ) use ( $ordre ) {
					return $ordre[ $a['type'] ] - $ordre[ $b['type'] ];
				}
			);
		}
		return $jours;
	}

	/**
	 * Articles d'une demande en quantité insuffisante sur sa période (hors cette demande).
	 *
	 * @param int $id Demande.
	 * @return array<int,int> article_id => quantité manquante.
	 */
	private static function manques( $id ) {
		$lignes = etr_get_lignes( $id );
		if ( ! $lignes ) {
			return array();
		}
		list( $debut, $fin ) = etr_periode_demande( $id );
		$reservees           = $debut ? etr_quantites_reservees( $debut, $fin, $id ) : array();
		$manques             = array();
		foreach ( $lignes as $ligne ) {
			$dispo = etr_disponibilite( (int) $ligne['article_id'], $reservees );
			if ( null !== $dispo && (int) $ligne['quantite'] > $dispo ) {
				$manques[ (int) $ligne['article_id'] ] = (int) $ligne['quantite'] - $dispo;
			}
		}
		return $manques;
	}

	/* ------------------------------------------------------------------ */
	/* Mise en page                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Vues de navigation : clé => { libellé, icône }.
	 *
	 * @return array
	 */
	private static function vues() {
		$toutes = array(
			'tableau'      => array( __( 'Tableau de bord', 'espace-traiteur' ), 'accueil' ),
			'demandes'     => array( __( 'Demandes', 'espace-traiteur' ), 'demandes' ),
			'planning'     => array( __( 'Planning', 'espace-traiteur' ), 'calendrier' ),
			'traiteurs'    => array( __( 'Traiteurs', 'espace-traiteur' ), 'invites' ),
			'catalogue'    => array( __( 'Catalogue', 'espace-traiteur' ), 'catalogue' ),
			'statistiques' => array( __( 'Statistiques', 'espace-traiteur' ), 'statistiques' ),
			'equipe'       => array( __( 'Équipe', 'espace-traiteur' ), 'equipe' ),
			'tournee'      => array( __( 'Tournée', 'espace-traiteur' ), 'camion' ),
			'scanner'      => array( __( 'Scanner', 'espace-traiteur' ), 'scan' ),
			'preparations' => array( __( 'À préparer', 'espace-traiteur' ), 'coche' ),
		);
		if ( ETR_Equipe::bureau() ) {
			$ordre = array( 'tableau', 'demandes', 'planning', 'traiteurs', 'tournee', 'preparations', 'scanner', 'catalogue', 'statistiques', 'equipe' );
			/** Écrans ajoutés par les fonctions activables (inventaire, factures…), après les autres. */
			return (array) apply_filters( 'etr_gestion_vues', array_merge( array_flip( $ordre ), $toutes ) );
		}
		// Livreur : la tournée d'abord ; préparateur : le planning. Sans prix ni gestion.
		// Chacun arrive sur son travail : le livreur sur sa tournée, le préparateur sur « À préparer ».
		$livreur = user_can( get_current_user_id(), ETR_Equipe::CAP_LIVRER );
		$prep    = user_can( get_current_user_id(), ETR_Equipe::CAP_PREPARER );
		$cles    = array();
		if ( $livreur ) {
			$cles[] = 'tournee';
		}
		if ( $prep ) {
			$cles[] = 'preparations';
		}
		$cles = array_merge( $cles, array( 'planning', 'demandes', 'scanner' ) );
		if ( $prep ) {
			$cles[] = 'catalogue';
		}
		$vues = array();
		foreach ( $cles as $cle ) {
			$vues[ $cle ] = $toutes[ $cle ];
		}
		return $vues;
	}

	/**
	 * Vue demandée.
	 *
	 * @return string
	 */
	private static function vue_courante() {
		$vues   = self::vues();
		$defaut = isset( $vues['tableau'] ) ? 'tableau' : (string) key( $vues );
		$vue    = isset( $_GET['vue'] ) ? sanitize_key( wp_unslash( $_GET['vue'] ) ) : $defaut; // phpcs:ignore WordPress.Security.NonceVerification
		if ( self::$erreurs_traiteur ) {
			return 'traiteurs';
		}
		if ( self::$erreurs_membre ) {
			return 'equipe';
		}
		if ( 'demande' === $vue ) {
			return isset( $_GET['id'] ) ? 'demande' : 'demandes'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		if ( 'notifications' === $vue ) {
			return 'notifications'; // Pour toute l'équipe, depuis la cloche (pas d'onglet).
		}
		// Écrans du terrain (hors onglets) : droits vérifiés ici, puis par l'API à l'enregistrement.
		$terrain = array(
			'preparer'  => ETR_Equipe::preparateur(),
			'livrer'    => ETR_Equipe::livreur(),
			'reprendre' => ETR_Equipe::livreur(),
			'colis'     => ETR_Equipe::preparateur() || ETR_Equipe::livreur(),
			'incident'  => true,
			'recherche' => true,
			'face-id'   => ETR_Cles_Acces::disponible(),
		);
		if ( ! empty( $terrain[ $vue ] ) ) {
			return $vue;
		}
		return array_key_exists( $vue, $vues ) ? $vue : $defaut;
	}

	/**
	 * Affiche l'application.
	 */
	public static function rendu() {
		if ( ETR_Equipe_Acces::ecran() ) {
			ETR_Equipe_Acces::afficher();
			return;
		}
		$vue    = self::vue_courante();
		$parent = array(
			'demande'   => 'demandes',
			'preparer'  => ETR_Equipe::bureau() ? 'demandes' : 'preparations', // Le préparateur vient de « À préparer ».
			'livrer'    => 'tournee',
			'reprendre' => 'tournee',
			'colis'     => 'scanner',
			'incident'  => 'demandes',
			'recherche' => '',
			'face-id'   => '',
		);
		$actif  = isset( $parent[ $vue ] ) ? $parent[ $vue ] : $vue;
		if ( 'notifications' === $vue ) {
			self::$notifs_vu_avant = ETR_Push::marquer_lues( get_current_user_id() ); // Avant l'en-tête : cloche à zéro.
		}

		echo '<div class="etr-app etr-gestion">';
		self::barre_laterale( $actif );
		echo '<main class="etr-app__principal" id="etr-contenu" data-vue="' . esc_attr( $vue ) . '">';
		self::aide_installation();
		if ( 'notifications' !== $vue ) {
			self::invitation_notifications();
		}
		if ( 'face-id' !== $vue && ETR_Cles_Acces::disponible() && ! ETR_Cles_Acces::cles( get_current_user_id() ) ) {
			echo '<aside class="etr-installer etr-notifs-invite" id="etr-cle-invite" hidden><span class="etr-notifs-invite__icone" aria-hidden="true">' . self::icone( 'visage' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<p><strong>' . esc_html__( 'Se connecter avec Face ID', 'espace-traiteur' ) . '</strong><span>' . esc_html__( 'Plus besoin de taper le mot de passe sur ce téléphone.', 'espace-traiteur' ) . '</span></p>';
			echo '<a class="etr-btn etr-btn--discret" href="' . esc_url( self::url( array( 'vue' => 'face-id' ) ) ) . '">' . esc_html__( 'Activer', 'espace-traiteur' ) . '</a>';
			echo '<button type="button" class="etr-installer__fermer" aria-label="' . esc_attr__( 'Plus tard', 'espace-traiteur' ) . '">×</button></aside>';
		}
		self::messages();

		switch ( $vue ) {
			case 'demandes':
				self::vue_demandes();
				break;
			case 'demande':
				self::vue_demande( absint( $_GET['id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
				break;
			case 'planning':
				self::vue_planning();
				break;
			case 'traiteurs':
				self::vue_traiteurs();
				break;
			case 'catalogue':
				self::vue_catalogue();
				break;
			case 'statistiques':
				self::vue_statistiques();
				break;
			case 'equipe':
				self::vue_equipe();
				break;
			case 'notifications':
				self::vue_notifications();
				break;
			case 'tournee':
				ETR_Terrain::vue_tournee();
				break;
			case 'preparations':
				ETR_Parcours::vue_preparations();
				break;
			case 'scanner':
				ETR_Terrain::vue_scanner();
				break;
			case 'colis':
				ETR_Terrain::vue_colis();
				break;
			case 'preparer':
				ETR_Terrain::vue_preparer( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
				break;
			case 'livrer':
				ETR_Terrain::vue_livrer( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
				break;
			case 'reprendre':
				ETR_Terrain::vue_reprendre( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
				break;
			case 'incident':
				ETR_Terrain::vue_incident( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification
				break;
			case 'recherche':
				self::vue_recherche();
				break;
			case 'face-id':
				self::vue_face_id();
				break;
			default:
				if ( has_action( 'etr_gestion_vue_' . $vue ) ) {
					do_action( 'etr_gestion_vue_' . $vue ); // Écrans des fonctions activables.
				} else {
					self::vue_tableau();
				}
		}

		echo '</main></div>';
	}

	/**
	 * Invitation à activer les notifications (affichée par notifications.js dans l'application
	 * installée, tant que la personne n'a ni accepté ni refusé).
	 */
	private static function invitation_notifications() {
		if ( ! ETR_Push::disponible() ) {
			return;
		}
		echo '<aside class="etr-installer etr-notifs-invite" id="etr-notifs-invite" hidden>';
		echo '<span class="etr-notifs-invite__icone" aria-hidden="true">' . self::icone( 'cloche' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- icône statique.
		echo '<p><strong>' . esc_html__( 'Recevoir les alertes sur ce téléphone', 'espace-traiteur' ) . '</strong>';
		echo '<span>' . esc_html( self::texte_alertes() ) . '</span></p>';
		echo '<a class="etr-btn etr-btn--discret" href="' . esc_url( self::url( array( 'vue' => 'notifications' ) ) ) . '">' . esc_html__( 'Activer', 'espace-traiteur' ) . '</a>';
		echo '<button type="button" class="etr-installer__fermer" aria-label="' . esc_attr__( 'Plus tard', 'espace-traiteur' ) . '">×</button>';
		echo '</aside>';
	}

	/**
	 * Ce que la personne recevra, selon ses rôles.
	 *
	 * @return string[]
	 */
	private static function alertes_recues() {
		$alertes = array();
		$roles   = ETR_Equipe::roles_equipe( wp_get_current_user() );
		if ( ETR_Equipe::bureau() ) {
			$alertes[] = __( 'Chaque nouvelle demande d’un traiteur, et chaque demande qu’un traiteur annule.', 'espace-traiteur' );
		}
		if ( array_intersect( array( 'etr_preparateur', 'etr_livreur' ), $roles ) ) {
			$alertes[] = __( 'Chaque commande validée par le bureau (à préparer, à livrer), et chaque commande validée puis annulée.', 'espace-traiteur' );
		}
		return $alertes;
	}

	/**
	 * Résumé d'une ligne des alertes reçues.
	 *
	 * @return string
	 */
	private static function texte_alertes() {
		$roles = ETR_Equipe::roles_equipe( wp_get_current_user() );
		$bureau = ETR_Equipe::bureau();
		$terrain = (bool) array_intersect( array( 'etr_preparateur', 'etr_livreur' ), $roles );
		if ( $bureau && $terrain ) {
			return __( 'Nouvelles demandes et commandes à préparer, même application fermée.', 'espace-traiteur' );
		}
		return $bureau
			? __( 'Nouvelles demandes des traiteurs, même application fermée.', 'espace-traiteur' )
			: __( 'Commandes validées à préparer et à livrer, même application fermée.', 'espace-traiteur' );
	}

	/**
	 * Page « Face ID » : activer sur cet appareil, voir et retirer ses appareils.
	 */
	private static function vue_face_id() {
		self::entete( __( 'Connexion par Face ID', 'espace-traiteur' ), __( 'Se connecter d’un regard, sans taper le mot de passe.', 'espace-traiteur' ) );
		$cles = ETR_Cles_Acces::cles( get_current_user_id() );
		echo '<section class="etr-panneau etr-notifs" data-etr-cles>';
		echo '<p class="etr-notifs__etat" data-cle-etat role="status">' . esc_html__( 'Vérification de cet appareil…', 'espace-traiteur' ) . '</p>';
		echo '<div class="etr-notifs__actions"><button type="button" class="etr-btn" data-cle-activer hidden>' . self::icone( 'visage' ) . '<span>' . esc_html__( 'Activer Face ID sur cet appareil', 'espace-traiteur' ) . '</span></button></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="etr-muted">' . esc_html__( 'Votre iPhone crée une clé d’accès pour ce site, gardée dans votre trousseau et protégée par Face ID. Le site n’en garde que la partie publique : aucune donnée de votre visage n’est transmise. Le mot de passe reste valable.', 'espace-traiteur' ) . '</p>';
		echo '</section>';

		echo '<section class="etr-panneau etr-notifs"><h2 class="etr-panneau__titre">' . esc_html__( 'Appareils enregistrés', 'espace-traiteur' ) . '</h2>';
		if ( ! $cles ) {
			echo '<p class="etr-muted">' . esc_html__( 'Aucun pour l’instant.', 'espace-traiteur' ) . '</p>';
		} else {
			echo '<ul class="etr-envois__liste">';
			foreach ( $cles as $cle ) {
				/* translators: 1 : date d'ajout, 2 : dernière utilisation. */
				$quand = sprintf( __( 'Ajouté le %1$s · %2$s', 'espace-traiteur' ), wp_date( 'j M Y', $cle['cree'] ), $cle['utilise'] ? sprintf( /* translators: %s : date. */ __( 'utilisé le %s', 'espace-traiteur' ), wp_date( 'j M Y, H:i', $cle['utilise'] ) ) : __( 'jamais utilisé', 'espace-traiteur' ) );
				echo '<li><strong>' . esc_html( $cle['nom'] ? $cle['nom'] : __( 'Appareil', 'espace-traiteur' ) ) . '</strong><small>' . esc_html( $quand ) . '</small><button type="button" class="etr-lien" data-cle-retirer="' . esc_attr( $cle['id'] ) . '">' . esc_html__( 'Retirer', 'espace-traiteur' ) . '</button></li>';
			}
			echo '</ul>';
		}
		echo '</section>';
	}

	/**
	 * Page « Notifications » : activer, tester ou désactiver sur cet appareil.
	 */
	private static function vue_notifications() {
		self::entete( __( 'Notifications', 'espace-traiteur' ), __( 'Les alertes des 60 derniers jours, et leur réception sur ce téléphone.', 'espace-traiteur' ) );

		self::boite_notifications();

		echo '<section class="etr-panneau etr-notifs" id="etr-notifs"><h2 class="etr-panneau__titre">' . esc_html__( 'Alertes sur ce téléphone', 'espace-traiteur' ) . '</h2>';
		if ( ! ETR_Push::disponible() ) {
			echo '<p class="etr-notifs__etat etr-notifs__etat--erreur">' . esc_html__( 'Le serveur du site ne peut pas envoyer de notifications : l’extension PHP OpenSSL est absente ou trop ancienne. Demandez à l’hébergeur de l’activer.', 'espace-traiteur' ) . '</p>';
			echo '</section>';
			return;
		}
		echo '<p class="etr-notifs__etat" id="etr-notifs-etat" role="status">' . esc_html__( 'Vérification de cet appareil…', 'espace-traiteur' ) . '</p>';
		echo '<noscript><p class="etr-notifs__etat etr-notifs__etat--erreur">' . esc_html__( 'Activez JavaScript pour gérer les notifications.', 'espace-traiteur' ) . '</p></noscript>';
		echo '<div class="etr-notifs__actions">';
		echo '<button type="button" class="etr-btn" id="etr-notifs-activer" hidden>' . self::icone( 'cloche' ) . '<span>' . esc_html__( 'Activer sur cet appareil', 'espace-traiteur' ) . '</span></button>'; // phpcs:ignore WordPress.Security.EscapeOutput -- icône statique.
		echo '<button type="button" class="etr-btn etr-btn--discret" id="etr-notifs-test" hidden>' . esc_html__( 'Envoyer une notification de test', 'espace-traiteur' ) . '</button>';
		echo '<button type="button" class="etr-btn etr-btn--discret" id="etr-notifs-desactiver" hidden>' . esc_html__( 'Désactiver sur cet appareil', 'espace-traiteur' ) . '</button>';
		echo '</div>';
		echo '</section>';

		$alertes = self::alertes_recues();
		echo '<section class="etr-panneau etr-notifs"><h2 class="etr-panneau__titre">' . esc_html__( 'Ce que vous recevez', 'espace-traiteur' ) . '</h2>';
		$types = ETR_Push::types_pour( get_current_user_id() );
		if ( $types ) {
			// Un interrupteur par type d'alerte (enregistré tout de suite, notifications.js).
			echo '<ul class="etr-interrupteurs" data-etr-preferences>';
			foreach ( $types as $type => $config ) {
				echo '<li><label><span>' . esc_html( $config['libelle'] ) . '</span><input type="checkbox" role="switch" value="' . esc_attr( $type ) . '"' . checked( $config['actif'], true, false ) . '></label></li>';
			}
			echo '</ul>';
		} elseif ( $alertes ) {
			echo '<ul class="etr-notifs__liste">';
			foreach ( $alertes as $alerte ) {
				echo '<li>' . esc_html( $alerte ) . '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p class="etr-muted">' . esc_html__( 'Aucune alerte pour vos rôles actuels.', 'espace-traiteur' ) . '</p>';
		}
		echo '<p class="etr-muted">' . esc_html__( 'Vous ne recevez jamais d’alerte pour vos propres actions. Toucher une alerte ouvre la demande.', 'espace-traiteur' ) . '</p>';

		$appareils = ETR_Push::appareils( get_current_user_id() );
		if ( $appareils ) {
			echo '<h3 class="etr-notifs__sous-titre">' . esc_html__( 'Vos appareils', 'espace-traiteur' ) . '</h3><ul class="etr-notifs__liste">';
			foreach ( $appareils as $appareil ) {
				/* translators: 1 : appareil, 2 : date. */
				echo '<li>' . esc_html( sprintf( __( '%1$s, depuis le %2$s', 'espace-traiteur' ), $appareil['nom'] ? $appareil['nom'] : __( 'Appareil', 'espace-traiteur' ), wp_date( 'j M Y', (int) $appareil['depuis'] ) ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</section>';
	}

	/**
	 * Dernières notifications reçues (les nouvelles depuis la dernière visite sont marquées).
	 */
	private static function boite_notifications() {
		$boite = ETR_Push::boite( get_current_user_id() );
		$vu    = max( 0, self::$notifs_vu_avant );
		$types  = ETR_Push::types();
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
			'stock'            => 'inventaire',
			'avis'             => 'fete',
		);
		echo '<section class="etr-panneau etr-boite" aria-labelledby="etr-boite-titre"><h2 class="etr-panneau__titre" id="etr-boite-titre">' . esc_html__( 'Récentes', 'espace-traiteur' ) . '</h2>';
		if ( ! $boite ) {
			echo '<p class="etr-muted">' . esc_html__( 'Aucune notification pour l’instant. Les alertes reçues (nouvelle demande, paiement, livraison…) s’affichent ici, même si elles n’ont pas pu arriver sur le téléphone.', 'espace-traiteur' ) . '</p></section>';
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
			$url      = $n['url'] ? $n['url'] : ( $n['demande'] ? self::url( array( 'vue' => 'demande', 'id' => (int) $n['demande'] ) ) : '' );
			echo '<li class="etr-boite__element' . ( $nouvelle ? ' est-nouvelle' : '' ) . ( 'paiement' === $n['type'] ? ' est-paiement' : '' ) . '">';
			echo $url ? '<a href="' . esc_url( $url ) . '">' : '<div>';
			echo '<span class="etr-boite__icone" aria-hidden="true">' . self::icone( isset( $icones[ $n['type'] ] ) ? $icones[ $n['type'] ] : 'cloche' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- icône statique.
			echo '<span class="etr-boite__texte"><strong>' . esc_html( $n['titre'] ) . '</strong>' . ( $n['texte'] ? '<span>' . esc_html( $n['texte'] ) . '</span>' : '' ) . '</span>';
			echo '<time class="etr-boite__heure" datetime="' . esc_attr( wp_date( 'c', $t ) ) . '"' . ( $libelle ? ' title="' . esc_attr( $libelle ) . '"' : '' ) . '>' . ( $nouvelle ? '<span class="screen-reader-text">' . esc_html__( 'Nouvelle', 'espace-traiteur' ) . ' · </span>' : '' ) . esc_html( $heure ) . '</time>';
			echo $url ? '</a>' : '</div>';
			echo '</li>';
		}
		echo '</ul></section>';
	}

	/**
	 * Aide à l'installation sur iPhone (affichée par app.js dans Safari, si l'app n'est pas installée).
	 */
	private static function aide_installation() {
		echo '<aside class="etr-installer" id="etr-installer" hidden>';
		echo '<span class="etr-installer__icone" aria-hidden="true"><img src="' . esc_url( ETR_PWA::icone( 180 ) ) . '" alt="" width="44" height="44"></span>';
		echo '<p><strong>' . esc_html__( 'Installer l’application sur l’iPhone', 'espace-traiteur' ) . '</strong>';
		/* translators: Les guillemets désignent les boutons de Safari. */
		echo '<span>' . esc_html__( 'Dans Safari, touchez « Partager » (carré avec une flèche), puis « Sur l’écran d’accueil ».', 'espace-traiteur' ) . '</span></p>';
		echo '<button type="button" class="etr-installer__fermer" aria-label="' . esc_attr__( 'Fermer', 'espace-traiteur' ) . '">×</button>';
		echo '</aside>';
	}

	/**
	 * Icône.
	 *
	 * @param string $nom Nom.
	 * @return string
	 */
	public static function icone( $nom ) {
		return ETR_Frontend::icone( $nom );
	}

	/**
	 * Nombre d'onglets visibles dans l'application installée sur téléphone (les autres vont dans « Plus »).
	 */
	const ONGLETS_TELEPHONE = 4;

	/**
	 * Pastilles des onglets : demandes à traiter (bureau), étapes de la tournée du jour (livreurs).
	 *
	 * @return int[] Vue => nombre.
	 */
	private static function pastilles() {
		$pastilles = array();
		if ( ETR_Equipe::bureau() ) {
			$pastilles['demandes'] = count( self::filtrer_statut( 'en_attente' ) );
		}
		if ( ETR_Equipe::livreur() && ! ETR_Equipe::bureau() ) {
			$tournee               = ETR_Operations::tournee_de( current_datetime()->format( 'Y-m-d' ), get_current_user_id() );
			$pastilles['tournee'] = count( $tournee['livraisons'] ) + count( $tournee['reprises'] );
		}
		if ( ETR_Equipe::preparateur() && ! ETR_Equipe::bureau() ) {
			$pastilles['preparations'] = ETR_Parcours::urgentes(); // Pour aujourd'hui et demain.
		}
		return array_filter( $pastilles );
	}

	/**
	 * Nombre affiché sur l'icône de l'application (iPhone) : même règle que les pastilles.
	 *
	 * @return int
	 */
	public static function pastille_app() {
		return (int) array_sum( self::pastilles() );
	}

	/**
	 * Pastille d'un lien du compte (notifications non lues).
	 *
	 * @param array $lien { url, libellé, icône, nombre }.
	 * @return string HTML échappé.
	 */
	private static function pastille_lien( $lien ) {
		if ( ! isset( $lien[3] ) ) {
			return ''; // Seul le lien « Notifications » a un compteur.
		}
		$n = (int) $lien[3];
		return '<span class="etr-gestion__pastille" data-etr-non-lues' . ( $n ? '' : ' hidden' ) . '>' . esc_html( $n > 99 ? '99+' : number_format_i18n( $n ) ) . '</span>';
	}

	/**
	 * Liens du compte (notifications, réglages, déconnexion…).
	 *
	 * @return array[] { url, libellé, icône }
	 */
	private static function liens_compte() {
		$liens = array(
			array( self::url( array( 'vue' => 'recherche' ) ), __( 'Rechercher', 'espace-traiteur' ), 'recherche' ),
			array( self::url( array( 'vue' => 'notifications' ) ), __( 'Notifications', 'espace-traiteur' ), 'cloche', ETR_Push::non_lues( get_current_user_id() ) ),
		);
		if ( ETR_Cles_Acces::disponible() ) {
			$liens[] = array( self::url( array( 'vue' => 'face-id' ) ), __( 'Connexion par Face ID', 'espace-traiteur' ), 'visage' );
		}
		if ( ETR_Equipe::bureau() ) {
			$liens[] = array( etr_url(), __( 'Voir l’espace traiteur', 'espace-traiteur' ), 'site' );
			$liens[] = array( admin_url( 'edit.php?post_type=etr_demande&page=etr-reglages' ), __( 'Réglages', 'espace-traiteur' ), 'reglages' );
			$liens[] = array( admin_url(), __( 'Administration WordPress', 'espace-traiteur' ), 'externe' );
		}
		// Choix des cookies : le bouton flottant de l'extension est masqué dans l'application (cookies.js).
		$liens[] = array( '#etr-cookies', __( 'Cookies', 'espace-traiteur' ), 'cookies' );
		$liens[] = array( wp_logout_url( self::url() ), __( 'Se déconnecter', 'espace-traiteur' ), 'sortie' );
		return $liens;
	}

	/**
	 * Barre latérale (ordinateur) ; sur téléphone : en-tête compact et barre d'onglets en bas,
	 * avec un onglet « Plus » pour le reste (comme les applications iPhone).
	 *
	 * @param string $actif Vue active.
	 */
	private static function barre_laterale( $actif ) {
		$user      = wp_get_current_user();
		$logo_id   = ETR_Comptes::logo_id();
		$site      = get_bloginfo( 'name' );
		$pastilles = self::pastilles();
		$vues      = self::vues();
		$cles      = array_keys( $vues );
		$dans_plus = ! in_array( $actif, array_slice( $cles, 0, self::ONGLETS_TELEPHONE ), true );

		echo '<header class="etr-app__barre">';
		echo '<a class="etr-app__logo" href="' . esc_url( self::url() ) . '">';
		if ( $logo_id ) {
			echo wp_get_attachment_image( $logo_id, 'medium', false, array( 'alt' => $site ) );
		} else {
			echo '<span class="etr-app__nom-site">' . esc_html( $site ) . '</span>';
		}
		echo '<span class="etr-gestion__marque">' . esc_html__( 'Gestion des traiteurs', 'espace-traiteur' ) . '</span>';
		echo '</a>';
		// Titre compact : affiché dans l'en-tête quand le grand titre de la page a défilé (app.js).
		echo '<p class="etr-app__titre-compact" aria-hidden="true"></p>';
		echo '<a class="etr-app__chercher" href="' . esc_url( self::url( array( 'vue' => 'recherche' ) ) ) . '" aria-label="' . esc_attr__( 'Rechercher', 'espace-traiteur' ) . '">' . self::icone( 'recherche' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
		// Cloche : dernières notifications, avec le nombre de non lues (mis à jour à l'arrivée d'une alerte, app.js).
		$non_lues = ETR_Push::non_lues( $user->ID );
		echo '<a class="etr-app__cloche" href="' . esc_url( self::url( array( 'vue' => 'notifications' ) ) ) . '" aria-label="' . esc_attr__( 'Notifications', 'espace-traiteur' ) . '"' . ( 'notifications' === $actif ? ' aria-current="page"' : '' ) . '>' . self::icone( 'cloche' ) . '<span class="etr-gestion__pastille" data-etr-non-lues' . ( $non_lues ? '' : ' hidden' ) . '>' . esc_html( $non_lues > 99 ? '99+' : number_format_i18n( $non_lues ) ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput

		// Libellés courts de la barre d'onglets (application installée sur téléphone).
		$courts = array(
			'tableau'      => __( 'Accueil', 'espace-traiteur' ),
			'statistiques' => __( 'Stats', 'espace-traiteur' ),
		);
		echo '<nav class="etr-app__nav" aria-label="' . esc_attr__( 'Gestion', 'espace-traiteur' ) . '"><ul>';
		foreach ( $cles as $rang => $cle ) {
			$vue   = $vues[ $cle ];
			$badge = isset( $pastilles[ $cle ] ) ? '<span class="etr-gestion__pastille">' . esc_html( number_format_i18n( $pastilles[ $cle ] ) ) . '</span>' : '';
			$court = isset( $courts[ $cle ] ) ? $courts[ $cle ] : $vue[0];
			echo '<li' . ( $rang >= self::ONGLETS_TELEPHONE ? ' class="etr-app__onglet-secondaire"' : '' ) . '><a href="' . esc_url( self::url( 'tableau' === $cle ? array() : array( 'vue' => $cle ) ) ) . '"' . ( $cle === $actif ? ' aria-current="page"' : '' ) . '>' . self::icone( $vue[1] ) . '<span class="etr-app__nav-libelle">' . esc_html( $vue[0] ) . '</span><span class="etr-app__nav-court" aria-hidden="true">' . esc_html( $court ) . '</span>' . $badge . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- icône statique, badge échappé.
		}
		// Onglet « Plus » (application installée sur téléphone seulement).
		echo '<li class="etr-app__onglet-plus"><button type="button" data-ouvrir-feuille="etr-plus"' . ( $dans_plus ? ' aria-current="page"' : '' ) . '>' . self::icone( 'plus-onglet' ) . '<span class="etr-app__nav-court">' . esc_html__( 'Plus', 'espace-traiteur' ) . '</span></button></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</ul></nav>';

		echo '<div class="etr-app__compte">';
		$role = ETR_Equipe::libelle_role( $user );
		echo '<p class="etr-app__societe">' . esc_html( etr_nom( $user ) ) . '<span>' . esc_html( $role ? $role : $user->user_email ) . '</span></p>';
		echo '<ul class="etr-app__liens">';
		foreach ( self::liens_compte() as $lien ) {
			echo '<li' . ( '#etr-cookies' === $lien[0] ? ' hidden' : '' ) . '><a href="' . esc_url( $lien[0] ) . '">' . self::icone( $lien[2] ) . '<span>' . esc_html( $lien[1] ) . '</span>' . self::pastille_lien( $lien ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul></div>';
		echo '</header>';

		// Feuille « Plus » : les autres écrans et le compte.
		echo '<dialog class="etr-feuille" id="etr-plus" aria-labelledby="etr-plus-titre"><div class="etr-feuille__poignee" aria-hidden="true"></div>';
		echo '<div class="etr-feuille__tete"><p class="etr-feuille__titre" id="etr-plus-titre">' . esc_html( etr_nom( $user ) ) . '<small>' . esc_html( $role ? $role : $user->user_email ) . '</small></p><button type="button" class="etr-feuille__fermer" data-fermer-feuille aria-label="' . esc_attr__( 'Fermer', 'espace-traiteur' ) . '">×</button></div>';
		$secondaires = array_slice( $cles, self::ONGLETS_TELEPHONE );
		// Écrans classés : le terrain, puis la gestion (les écrans ajoutés vont en gestion), puis le compte.
		$terrain = array( 'tournee', 'preparations', 'scanner', 'planning', 'demandes' );
		$groupes = array(
			__( 'Terrain', 'espace-traiteur' ) => array_values( array_intersect( $secondaires, $terrain ) ),
			__( 'Gestion', 'espace-traiteur' ) => array_values( array_diff( $secondaires, $terrain ) ),
		);
		foreach ( $groupes as $titre => $liste ) {
			if ( ! $liste ) {
				continue;
			}
			echo '<p class="etr-feuille__groupe">' . esc_html( $titre ) . '</p><ul class="etr-feuille__liste">';
			foreach ( $liste as $cle ) {
				$badge = isset( $pastilles[ $cle ] ) ? '<span class="etr-gestion__pastille">' . esc_html( number_format_i18n( $pastilles[ $cle ] ) ) . '</span>' : '';
				echo '<li><a href="' . esc_url( self::url( array( 'vue' => $cle ) ) ) . '"' . ( $cle === $actif ? ' aria-current="page"' : '' ) . '>' . self::icone( $vues[ $cle ][1] ) . '<span>' . esc_html( $vues[ $cle ][0] ) . '</span>' . $badge . self::icone( 'suite' ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</ul>';
		}
		echo '<p class="etr-feuille__groupe">' . esc_html__( 'Compte', 'espace-traiteur' ) . '</p><ul class="etr-feuille__liste">';
		foreach ( self::liens_compte() as $lien ) {
			echo '<li' . ( '#etr-cookies' === $lien[0] ? ' hidden' : '' ) . '><a href="' . esc_url( $lien[0] ) . '"' . ( 'sortie' === $lien[2] ? ' class="est-danger"' : '' ) . '>' . self::icone( $lien[2] ) . '<span>' . esc_html( $lien[1] ) . '</span>' . self::pastille_lien( $lien ) . ( 'sortie' === $lien[2] ? '' : self::icone( 'suite' ) ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul></dialog>';
	}

	/**
	 * En-tête de page.
	 *
	 * @param string $titre  Titre.
	 * @param string $sous   Sous-titre (texte brut).
	 * @param string $action HTML échappé (bouton, badge).
	 * @param string $retour HTML échappé (lien de retour).
	 */
	public static function entete( $titre, $sous = '', $action = '', $retour = '' ) {
		echo '<div class="etr-page-entete">';
		echo '<div class="etr-page-entete__texte">';
		echo $retour; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé par l'appelant.
		echo '<h1 class="etr-page-entete__titre">' . esc_html( $titre ) . '</h1>';
		if ( $sous ) {
			echo '<p class="etr-page-entete__sous">' . esc_html( $sous ) . '</p>';
		}
		echo '</div>';
		echo $action; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé par l'appelant.
		echo '</div>';
	}

	/**
	 * Messages après une action.
	 */
	private static function messages() {
		$msg    = isset( $_GET['etr_msg'] ) ? sanitize_key( wp_unslash( $_GET['etr_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$succes = array(
			'statut'     => __( 'Statut enregistré. Le traiteur a été prévenu par e-mail.', 'espace-traiteur' ),
			'livree'     => __( 'Livraison enregistrée : la demande est « Livrée », le bureau et le traiteur sont prévenus.', 'espace-traiteur' ),
			'reprise'    => __( 'Reprise enregistrée : tout est revenu, la demande est clôturée.', 'espace-traiteur' ),
			'reprise_facture' => __( 'Reprise enregistrée : tout est revenu. Prochaine étape : la facture.', 'espace-traiteur' ),
			'reprise_ecarts' => __( 'Reprise enregistrée avec des écarts : le bureau est prévenu.', 'espace-traiteur' ),
			'incident'   => __( 'Incident envoyé : le bureau est prévenu.', 'espace-traiteur' ),
			'enregistre' => __( 'Message enregistré. Le statut n’a pas changé : aucun e-mail n’a été envoyé.', 'espace-traiteur' ),
			'tarif'      => __( 'Prix enregistré.', 'espace-traiteur' ),
			'relance'    => __( 'Rappel envoyé au traiteur.', 'espace-traiteur' ),
			'valide_devis' => __( 'Demande validée et devis envoyé au traiteur, dans un seul e-mail.', 'espace-traiteur' ),
			'charge'     => __( 'Chargement noté : tous les colis sont dans le camion.', 'espace-traiteur' ),
			'revenu'     => __( 'Retour noté : tous les colis sont revenus.', 'espace-traiteur' ),
			'relance_inutile' => __( 'Plus rien à rappeler sur ce point : rien n’a été envoyé.', 'espace-traiteur' ),
			'cree'       => __( 'Traiteur ajouté. Il a reçu un e-mail pour choisir son mot de passe.', 'espace-traiteur' ),
			'cree_sans_invitation' => __( 'Traiteur ajouté, sans invitation. Cliquez sur « Envoyer l’invitation » dans la liste quand vous êtes prêt.', 'espace-traiteur' ),
			'invite'     => __( 'Invitation envoyée.', 'espace-traiteur' ),
			'role'       => __( 'Rôles enregistrés.', 'espace-traiteur' ),
			'membre_cree' => __( 'Personne ajoutée. Elle a reçu un e-mail pour choisir son mot de passe et installer l’application.', 'espace-traiteur' ),
			'membre_cree_sans_invitation' => __( 'Personne ajoutée, sans invitation. Cliquez sur « Envoyer l’invitation » dans la liste quand vous êtes prêt.', 'espace-traiteur' ),
			'retire'     => __( 'Accès retiré : la personne est déconnectée et ne peut plus entrer dans l’application.', 'espace-traiteur' ),
			'rendu'      => __( 'Accès rendu.', 'espace-traiteur' ),
			'desactive'  => __( 'Accès désactivé : le traiteur est déconnecté et ne peut plus se connecter.', 'espace-traiteur' ),
			'reactive'   => __( 'Accès réactivé.', 'espace-traiteur' ),
			'fait'       => __( 'Enregistré.', 'espace-traiteur' ),
			'ordre_optimise' => __( 'Ordre de passage optimisé.', 'espace-traiteur' ),
			'facture_envoyee' => __( 'Facture envoyée au traiteur.', 'espace-traiteur' ),
			'message_envoye' => __( 'Message envoyé : le traiteur est prévenu.', 'espace-traiteur' ),
			'dates'      => __( 'Dates enregistrées : le traiteur est prévenu.', 'espace-traiteur' ),
			'devis_envoye' => __( 'Devis envoyé au traiteur.', 'espace-traiteur' ),
			'releve_envoye' => __( 'Relevé de casse et de manquants envoyé au traiteur.', 'espace-traiteur' ),
		);
		$alertes = array(
			'cree_sans_mail' => __( 'Traiteur ajouté, mais l’e-mail d’invitation n’est pas parti. Renvoyez l’invitation depuis la liste.', 'espace-traiteur' ),
			'mail_echec'     => __( 'L’e-mail n’est pas parti. Vérifiez la configuration des e-mails du site.', 'espace-traiteur' ),
			'membre_cree_sans_mail' => __( 'Personne ajoutée, mais l’e-mail d’invitation n’est pas parti. Vérifiez la configuration des e-mails du site, puis renvoyez l’invitation depuis la liste.', 'espace-traiteur' ),
			'roles_vides'    => __( 'Une personne doit garder au moins un rôle. Pour lui fermer l’application, utilisez « Retirer l’accès ».', 'espace-traiteur' ),
			'dates_erreur'   => __( 'Dates non enregistrées.', 'espace-traiteur' ),
			'stripe_erreur'  => __( 'Opération Stripe non effectuée.', 'espace-traiteur' ),
			'ordre_impossible' => __( 'Optimisation impossible : adresse de départ introuvable (Espace traiteur › Fonctions › Estimation de la livraison).', 'espace-traiteur' ),
		);
		if ( isset( $succes[ $msg ] ) ) {
			echo '<div class="etr-notice etr-notice--succes" role="status">' . self::icone( 'coche' ) . '<p>' . esc_html( $succes[ $msg ] ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( isset( $alertes[ $msg ] ) ) {
			$raison = in_array( $msg, array( 'cree_sans_mail', 'mail_echec', 'membre_cree_sans_mail' ), true ) ? etr_raison_echec_mail() : '';
			if ( 'dates_erreur' === $msg || 'stripe_erreur' === $msg ) {
				$raison = (string) get_transient( 'etr_erreur_dates_' . get_current_user_id() );
				delete_transient( 'etr_erreur_dates_' . get_current_user_id() );
			}
			/* translators: %s : message d'erreur technique. */
			$raison = $raison ? '<br><small>' . esc_html( sprintf( __( 'Raison : %s', 'espace-traiteur' ), $raison ) ) . '</small>' : '';
			echo '<div class="etr-notice etr-notice--erreur" role="alert">' . self::icone( 'alerte' ) . '<p>' . esc_html( $alertes[ $msg ] ) . $raison . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/**
	 * Lien vers une demande.
	 *
	 * @param int $id Demande.
	 * @return string
	 */
	public static function url_demande( $id ) {
		return self::url(
			array(
				'vue' => 'demande',
				'id'  => $id,
			)
		);
	}

	/**
	 * Nom du traiteur d'une demande.
	 *
	 * @param int $id Demande.
	 * @return string
	 */
	private static function traiteur( $id ) {
		return etr_nom( get_userdata( (int) get_post_field( 'post_author', $id ) ) );
	}

	/**
	 * Libellés des mouvements logistiques.
	 *
	 * @return array
	 */
	private static function types_mouvement() {
		return array(
			'livraison' => __( 'Livraison', 'espace-traiteur' ),
			'evenement' => __( 'Événement', 'espace-traiteur' ),
			'reprise'   => __( 'Reprise', 'espace-traiteur' ),
		);
	}

	/**
	 * Un mouvement (lien compact).
	 *
	 * @param array $mvt { type, id }.
	 * @return string
	 */
	private static function mouvement_html( $mvt ) {
		$types   = self::types_mouvement();
		$attente = 'en_attente' === etr_get_statut( $mvt['id'] );
		$attrs   = (string) apply_filters( 'etr_planning_mouvement_attributs', '', $mvt );
		$html    = '<a class="etr-mvt etr-mvt--' . esc_attr( $mvt['type'] ) . ( $attente ? ' etr-mvt--attente' : '' ) . '" href="' . esc_url( self::url_demande( $mvt['id'] ) ) . '"' . $attrs . '>';
		$html   .= '<span class="etr-mvt__type">' . esc_html( $types[ $mvt['type'] ] ) . ( $attente ? ' <em>' . esc_html__( 'à confirmer', 'espace-traiteur' ) . '</em>' : '' ) . '</span>';
		$html   .= '<span class="etr-mvt__titre">' . esc_html( self::traiteur( $mvt['id'] ) ) . '</span>';
		$html   .= '<span class="etr-mvt__sous">' . esc_html( get_the_title( $mvt['id'] ) ) . '</span>';
		$html   .= '</a>';
		return $html;
	}

	/**
	 * Demandes d'un statut.
	 *
	 * @param string $statut Statut.
	 * @return int[]
	 */
	private static function filtrer_statut( $statut ) {
		return array_values(
			array_filter(
				self::demandes(),
				function ( $id ) use ( $statut ) {
					return etr_get_statut( $id ) === $statut;
				}
			)
		);
	}
}
