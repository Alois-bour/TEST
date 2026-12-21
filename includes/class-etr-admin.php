<?php
/**
 * Administration : traitement des demandes et gestion du catalogue.
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Écrans d'administration.
 */
class ETR_Admin {

	/**
	 * Raison du dernier refus de changement de statut (pendant la requête), ou ''.
	 *
	 * @var string
	 */
	public static $refus_statut = '';

	/**
	 * Raison du dernier refus d'enregistrement d'un champ figé (prix, acompte…), ou ''.
	 *
	 * @var string
	 */
	public static $refus_champ = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'avis_statut_refuse' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'enregistrer_reglages' ) );
		add_action( 'admin_post_etr_test_mail', array( __CLASS__, 'envoyer_mail_test' ) );
		add_action( 'admin_post_etr_test_lien', array( __CLASS__, 'lancer_test_lien' ) );
		add_action( 'admin_post_etr_vider_journal', array( __CLASS__, 'vider_journal' ) );

		// Champs « Espace traiteur » sur les produits WooCommerce.
		add_action( 'woocommerce_product_options_inventory_product_data', array( __CLASS__, 'champs_produit' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'enregistrer_produit' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'add_meta_boxes_etr_demande', array( __CLASS__, 'metaboxes_demande' ) );
		add_action( 'edit_form_after_title', array( __CLASS__, 'contenu_demande' ) );
		add_filter( 'get_user_option_meta-box-order_etr_demande', '__return_empty_array' );
		add_filter( 'get_user_option_screen_layout_etr_demande', array( __CLASS__, 'deux_colonnes' ) );
		add_action( 'add_meta_boxes_etr_article', array( __CLASS__, 'metaboxes_article' ) );
		add_action( 'save_post_etr_demande', array( __CLASS__, 'enregistrer_demande' ) );
		add_action( 'save_post_etr_article', array( __CLASS__, 'enregistrer_article' ) );

		add_filter( 'manage_etr_demande_posts_columns', array( __CLASS__, 'colonnes_demande' ) );
		add_action( 'manage_etr_demande_posts_custom_column', array( __CLASS__, 'colonne_demande' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filtre_statut' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'appliquer_filtre_statut' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'actions_ligne' ), 10, 2 );

		add_filter( 'manage_etr_article_posts_columns', array( __CLASS__, 'colonnes_article' ) );
		add_action( 'manage_etr_article_posts_custom_column', array( __CLASS__, 'colonne_article' ), 10, 2 );
	}

	/**
	 * Sous-menu « Catégories » (la taxonomie n'apparaît pas seule quand le CPT est en sous-menu).
	 */
	public static function menu() {
		if ( ! etr_source_woocommerce() ) {
			add_submenu_page(
				'edit.php?post_type=etr_demande',
				__( 'Catégories', 'espace-traiteur' ),
				__( 'Catégories', 'espace-traiteur' ),
				'gerer_espace_traiteur',
				'edit-tags.php?taxonomy=etr_categorie&post_type=etr_article'
			);
		}
		add_submenu_page(
			'edit.php?post_type=etr_demande',
			__( 'Réglages de l’espace traiteur', 'espace-traiteur' ),
			__( 'Réglages', 'espace-traiteur' ),
			'gerer_espace_traiteur',
			'etr-reglages',
			array( __CLASS__, 'page_reglages' )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Réglages                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Déclare les options.
	 */
	public static function enregistrer_reglages() {
		register_setting(
			'etr_reglages',
			'etr_categories',
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => function ( $valeur ) {
					return is_array( $valeur ) ? array_values( array_filter( array_map( 'absint', $valeur ) ) ) : array();
				},
			)
		);
		register_setting(
			'etr_reglages',
			'etr_afficher_prix',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => function ( $valeur ) {
					return $valeur ? '1' : '';
				},
			)
		);
		register_setting(
			'etr_reglages',
			'etr_espace_plein_ecran',
			array(
				'type'              => 'string',
				'default'           => '1',
				'sanitize_callback' => function ( $valeur ) {
					return $valeur ? '1' : '0';
				},
			)
		);
		register_setting(
			'etr_reglages',
			'etr_connexion_plein_ecran',
			array(
				'type'              => 'string',
				'default'           => '1',
				'sanitize_callback' => function ( $valeur ) {
					return $valeur ? '1' : '0';
				},
			)
		);
		foreach ( array( 'etr_logo', 'etr_image_connexion' ) as $option ) {
			register_setting(
				'etr_reglages',
				$option,
				array(
					'type'              => 'integer',
					'default'           => 0,
					'sanitize_callback' => 'absint',
				)
			);
		}
		register_setting(
			'etr_reglages',
			'etr_email_equipe',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_email',
			)
		);
		register_setting(
			'etr_reglages',
			ETR_RGPD::OPTION_CONSERVATION,
			array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => function ( $valeur ) {
					return in_array( (int) $valeur, array( 0, 12, 24, 36, 60 ), true ) ? (int) $valeur : 0;
				},
			)
		);
		register_setting(
			'etr_reglages',
			'etr_tout_effacer',
			array(
				'type'              => 'string',
				'default'           => '0',
				'sanitize_callback' => function ( $valeur ) {
					return $valeur ? '1' : '0';
				},
			)
		);
	}

	/**
	 * Page « Réglages ».
	 */
	public static function page_reglages() {
		if ( ! current_user_can( 'gerer_espace_traiteur' ) ) {
			return;
		}
		$taxonomie = etr_taxonomie_categories();
		$retenues  = etr_categories_retenues();
		$termes    = get_terms(
			array(
				'taxonomy'   => $taxonomie,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		$termes    = is_wp_error( $termes ) ? array() : $termes;

		echo '<div class="wrap etr-reglages"><h1>' . esc_html__( 'Réglages de l’espace traiteur', 'espace-traiteur' ) . '</h1>';
		settings_errors();
		echo '<div class="etr-onglets" data-etr-onglets>';
		echo '<form method="post" action="options.php" data-etr-formulaire>';
		settings_fields( 'etr_reglages' );
		ETR_Admin_UI::onglet( 'general', __( 'Général', 'espace-traiteur' ), array( __CLASS__, 'recapitulatif' ) );

		echo '<tr><th scope="row">' . esc_html__( 'Catalogue', 'espace-traiteur' ) . '</th><td>';
		if ( etr_source_woocommerce() ) {
			echo '<p>' . esc_html__( 'Les articles proposés aux traiteurs sont les produits WooCommerce publiés du site.', 'espace-traiteur' ) . '</p>';
			echo '<p class="description">' . esc_html__( 'Sur chaque produit (onglet « Inventaire »), vous pouvez indiquer la quantité possédée, l’unité, ou masquer le produit de l’espace traiteur.', 'espace-traiteur' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'WooCommerce n’est pas actif : le catalogue interne du plugin est utilisé (menu « Catalogue »).', 'espace-traiteur' ) . '</p>';
		}
		echo '</td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Catégories proposées', 'espace-traiteur' ) . '</th><td><fieldset>';
		echo '<p class="description">' . esc_html__( 'Aucune case cochée = toutes les catégories. Cocher une catégorie inclut ses sous-catégories.', 'espace-traiteur' ) . '</p>';
		self::cases_categories( $termes, 0, $retenues, 0 );
		echo '</fieldset></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Prix', 'espace-traiteur' ) . '</th><td><label><input type="checkbox" name="etr_afficher_prix" value="1"' . checked( get_option( 'etr_afficher_prix' ), '1', false ) . '> ' . esc_html__( 'Afficher les prix du site dans l’espace traiteur', 'espace-traiteur' ) . '</label></td></tr>';

		echo '<tr><th scope="row"><label for="etr_email_equipe">' . esc_html__( 'E-mail de l’équipe', 'espace-traiteur' ) . '</label></th><td>';
		echo '<input type="email" class="regular-text" id="etr_email_equipe" name="etr_email_equipe" value="' . esc_attr( get_option( 'etr_email_equipe' ) ) . '" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '">';
		echo '<p class="description">' . esc_html__( 'Reçoit les nouvelles demandes et les annulations. Vide = e-mail d’administration du site.', 'espace-traiteur' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Espace des traiteurs', 'espace-traiteur' ) . '</th><td><input type="hidden" name="etr_espace_plein_ecran" value="0"><label><input type="checkbox" name="etr_espace_plein_ecran" value="1"' . checked( get_option( 'etr_espace_plein_ecran', '1' ), '1', false ) . '> ' . esc_html__( 'Application plein écran une fois connecté (sans l’en-tête ni le pied de page du site)', 'espace-traiteur' ) . '</label></td></tr>';

		ETR_Apparence::champs_reglages();
		ETR_Admin_UI::onglet( 'connexion', __( 'Page de connexion', 'espace-traiteur' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Affichage', 'espace-traiteur' ) . '</th><td><input type="hidden" name="etr_connexion_plein_ecran" value="0"><label><input type="checkbox" name="etr_connexion_plein_ecran" value="1"' . checked( get_option( 'etr_connexion_plein_ecran', '1' ), '1', false ) . '> ' . esc_html__( 'Plein écran (sans l’en-tête ni le pied de page du site)', 'espace-traiteur' ) . '</label></td></tr>';
		self::champ_media( 'etr_logo', __( 'Logo', 'espace-traiteur' ), __( 'Affiché au-dessus du formulaire. Sans choix : le logo du site est utilisé automatiquement.', 'espace-traiteur' ), ETR_Comptes::logo_id( true ) );
		self::champ_media( 'etr_image_connexion', __( 'Photo d’ambiance', 'espace-traiteur' ), __( 'Grande photo à côté du formulaire (portrait ou carré, 1200 px de large conseillé). Sans choix : une photo d’ambiance du site est utilisée automatiquement.', 'espace-traiteur' ), ETR_Comptes::photo_id( true ) );

		ETR_Admin_UI::onglet( 'donnees', __( 'Données personnelles', 'espace-traiteur' ) );
		echo '<tr><th scope="row"><label for="etr-conservation">' . esc_html__( 'Photos et signatures', 'espace-traiteur' ) . '</label></th><td><select id="etr-conservation" name="' . esc_attr( ETR_RGPD::OPTION_CONSERVATION ) . '">';
		foreach ( array( 0 => __( 'Garder pour toujours', 'espace-traiteur' ), 12 => __( 'Supprimer après 12 mois', 'espace-traiteur' ), 24 => __( 'Supprimer après 24 mois', 'espace-traiteur' ), 36 => __( 'Supprimer après 36 mois', 'espace-traiteur' ), 60 => __( 'Supprimer après 5 ans', 'espace-traiteur' ) ) as $mois => $libelle ) {
			echo '<option value="' . (int) $mois . '"' . selected( ETR_RGPD::mois_conservation(), $mois, false ) . '>' . esc_html( $libelle ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Photos de livraison et de reprise, signatures de réception : supprimées automatiquement une fois la commande terminée et ce délai écoulé. Les factures (10 ans) et la signature du contrat de location sont gardées. Pour exporter ou effacer les données d’un traiteur : Outils › Exporter / Effacer les données personnelles.', 'espace-traiteur' ) . '</p></td></tr>';
		ETR_Admin_UI::onglet( 'desinstallation', __( 'Désinstallation', 'espace-traiteur' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Tout effacer', 'espace-traiteur' ) . '</th><td><input type="hidden" name="etr_tout_effacer" value="0"><label><input type="checkbox" name="etr_tout_effacer" value="1"' . checked( get_option( 'etr_tout_effacer', '0' ), '1', false ) . '> ' . esc_html__( 'Effacer toutes les données de l’extension quand elle est supprimée', 'espace-traiteur' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Décochée : seuls les réglages, les rôles et les données techniques sont retirés ; les demandes, devis, factures, contrats, le catalogue, les photos et les signatures restent dans la base (historique, factures à garder 10 ans).', 'espace-traiteur' ) . '</p>';
		echo '<p class="description" style="color:#b32d2e"><strong>' . esc_html__( 'Cochée : à la suppression de l’extension, les demandes, devis, factures, contrats signés, le catalogue, les packs, la page « Espace traiteur », les photos, les signatures et les informations ajoutées aux profils sont effacés définitivement. Exportez d’abord vos factures. Les comptes des utilisateurs ne sont jamais supprimés.', 'espace-traiteur' ) . '</strong></p></td></tr>';

		ETR_Admin_UI::onglet_fin();
		ETR_Admin_UI::barre_enregistrer();
		echo '</form>';
		// Hors du formulaire des réglages (ils ont les leurs) : onglets sans bouton « Enregistrer ».
		ETR_Admin_UI::section_libre(
			'emails',
			__( 'E-mails', 'espace-traiteur' ),
			function () {
				self::test_mail();
				self::test_lien();
				self::journal_liens();
			}
		);
		ETR_Admin_UI::section_libre( 'mises-a-jour', __( 'Mises à jour', 'espace-traiteur' ), array( __CLASS__, 'mises_a_jour' ) );
		echo '</div></div>';
	}

	/**
	 * Section « E-mails » : vérifier en un clic que le site sait envoyer des e-mails
	 * (invitations, notifications). Beaucoup d'hébergements les bloquent ou les font
	 * classer en indésirables sans configuration SMTP.
	 */
	private static function test_mail() {
		// phpcs:disable WordPress.Security.NonceVerification -- simple message après redirection.
		$etat = isset( $_GET['etr_test_mail'] ) ? sanitize_key( wp_unslash( $_GET['etr_test_mail'] ) ) : '';
		$a    = isset( $_GET['etr_a'] ) ? sanitize_email( wp_unslash( $_GET['etr_a'] ) ) : '';
		// phpcs:enable
		$user = wp_get_current_user();

		echo '<hr><h2 id="etr-emails">' . esc_html__( 'E-mails', 'espace-traiteur' ) . '</h2>';
		echo '<p>' . esc_html__( 'Les invitations (traiteurs, équipe) et les notifications partent par e-mail. Envoyez-vous un e-mail de test pour vérifier qu’ils arrivent.', 'espace-traiteur' ) . '</p>';

		if ( 'ok' === $etat ) {
			/* translators: %s : adresse e-mail. */
			echo '<div class="notice notice-success inline"><p><strong>' . esc_html( sprintf( __( 'E-mail de test remis au serveur d’envoi pour %s.', 'espace-traiteur' ), $a ) ) . '</strong><br>' . esc_html__( 'S’il n’arrive pas d’ici quelques minutes (regardez aussi les indésirables), le serveur d’envoi de l’hébergement n’est pas fiable : installez une extension SMTP (par exemple WP Mail SMTP ou FluentSMTP) reliée à une vraie boîte d’envoi, puis refaites le test.', 'espace-traiteur' ) . '</p></div>';
		} elseif ( 'echec' === $etat ) {
			$raison = etr_raison_echec_mail();
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'L’e-mail de test n’a pas pu partir : le site ne sait pas envoyer d’e-mails pour l’instant.', 'espace-traiteur' ) . '</strong>';
			if ( $raison ) {
				/* translators: %s : message d'erreur technique. */
				echo '<br>' . esc_html( sprintf( __( 'Raison : %s', 'espace-traiteur' ), $raison ) );
			}
			echo '<br>' . esc_html__( 'Installez une extension SMTP (par exemple WP Mail SMTP ou FluentSMTP) reliée à une vraie boîte d’envoi, ou demandez à l’hébergeur d’activer l’envoi d’e-mails.', 'espace-traiteur' ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'etr_test_mail' );
		echo '<input type="hidden" name="action" value="etr_test_mail">';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Expéditeur utilisé', 'espace-traiteur' ) . '</th><td><code>' . esc_html( etr_expediteur_mail() ) . '</code><p class="description">' . esc_html__( 'Adresse utilisée par WordPress (modifiable par une extension SMTP).', 'espace-traiteur' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="etr-test-a">' . esc_html__( 'Envoyer le test à', 'espace-traiteur' ) . '</label></th><td><input type="email" class="regular-text" id="etr-test-a" name="etr_a" value="' . esc_attr( $a ? $a : $user->user_email ) . '" required></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Envoyer un e-mail de test', 'espace-traiteur' ), 'secondary' );
		echo '</form>';
		if ( ETR_Modules::actif( 'mails_html' ) ) {
			echo '<p><a class="button" target="_blank" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=etr_apercu_mail' ), 'etr_apercu_mail' ) ) . '">' . esc_html__( 'Voir un aperçu des e-mails', 'espace-traiteur' ) . '</a> <span class="description">' . esc_html__( 'Logo : celui des réglages de la page de connexion, sinon le logo du site.', 'espace-traiteur' ) . '</span></p>';
		}
	}

	/**
	 * Test des liens « choisir mon mot de passe » (invitations, mot de passe oublié) :
	 * une clé est créée pour le compte connecté, puis vérifiée à la page suivante,
	 * comme lorsqu'on ouvre le lien d'un e-mail.
	 */
	private static function test_lien() {
		echo '<h3 id="etr-liens">' . esc_html__( 'Liens « choisir mon mot de passe »', 'espace-traiteur' ) . '</h3>';
		echo '<p>' . esc_html__( 'Vérifie que les liens des invitations sont acceptés par le site. Votre propre mot de passe ne change pas.', 'espace-traiteur' ) . '</p>';

		$resultat = self::resultat_test_lien();
		if ( $resultat ) {
			$classe = 'ok' === $resultat['code'] ? 'notice-success' : 'notice-error';
			echo '<div class="notice ' . esc_attr( $classe ) . ' inline"><p><strong>' . esc_html( $resultat['titre'] ) . '</strong><br>' . esc_html( $resultat['texte'] ) . '</p>';
			if ( $resultat['extensions'] ) {
				/* translators: %s : liste de fonctions. */
				echo '<p>' . esc_html( sprintf( __( 'Code d’autres extensions qui intervient à la création des liens : %s', 'espace-traiteur' ), implode( ', ', $resultat['extensions'] ) ) ) . '</p>';
			}
			echo '</div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'etr_test_lien' );
		echo '<input type="hidden" name="action" value="etr_test_lien">';
		submit_button( __( 'Tester les liens de mot de passe', 'espace-traiteur' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Crée une clé pour le compte connecté, vérifie qu'elle est acceptée tout de suite,
	 * puis revient sur les réglages pour la vérifier à nouveau (nouvelle requête).
	 */
	public static function lancer_test_lien() {
		check_admin_referer( 'etr_test_lien' );
		if ( ! current_user_can( 'gerer_espace_traiteur' ) ) {
			wp_die( esc_html__( 'Action non autorisée.', 'espace-traiteur' ), '', array( 'response' => 403 ) );
		}
		$user = wp_get_current_user();
		$cle  = get_password_reset_key( $user );
		if ( ! is_wp_error( $cle ) ) {
			set_transient(
				'etr_test_lien_' . $user->ID,
				array(
					'cle'       => $cle,
					'immediat'  => ! is_wp_error( check_password_reset_key( $cle, $user->user_login ) ),
					'cache_ext' => wp_using_ext_object_cache(),
				),
				10 * MINUTE_IN_SECONDS
			);
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type'     => 'etr_demande',
					'page'          => 'etr-reglages',
					'etr_test_lien' => is_wp_error( $cle ) ? 'erreur' : 'fait',
				),
				admin_url( 'edit.php' )
			) . '#etr-liens'
		);
		exit;
	}

	/**
	 * Résultat du test (lu une fois) ; la clé de test est ensuite effacée.
	 *
	 * @return array|null { code, titre, texte, extensions }
	 */
	private static function resultat_test_lien() {
		// phpcs:ignore WordPress.Security.NonceVerification -- simple message après redirection.
		$etat = isset( $_GET['etr_test_lien'] ) ? sanitize_key( wp_unslash( $_GET['etr_test_lien'] ) ) : '';
		if ( '' === $etat ) {
			return null;
		}
		$user = wp_get_current_user();
		$test = get_transient( 'etr_test_lien_' . $user->ID );
		delete_transient( 'etr_test_lien_' . $user->ID );
		if ( 'fait' !== $etat || ! is_array( $test ) ) {
			return array(
				'code'       => 'erreur',
				'titre'      => __( 'Le test n’a pas pu se faire.', 'espace-traiteur' ),
				'texte'      => __( 'WordPress n’a pas pu créer de lien. Relancez le test.', 'espace-traiteur' ),
				'extensions' => array(),
			);
		}

		// Vérification comme WordPress la fait (cache compris), puis depuis la base de données.
		$par_cache = ! is_wp_error( check_password_reset_key( $test['cle'], $user->user_login ) );
		$en_base   = ! is_wp_error( etr_verifier_cle( $test['cle'], $user->user_login ) );

		// Le compte n'a plus de clé en attente.
		global $wpdb;
		$wpdb->update( $wpdb->users, array( 'user_activation_key' => '' ), array( 'ID' => $user->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_user_cache( $user->ID );

		$extensions = self::extensions_sur_liens();
		$cache      = $test['cache_ext'] ? __( 'Un cache d’objets persistant est actif sur ce site.', 'espace-traiteur' ) : __( 'Aucun cache d’objets persistant n’est actif.', 'espace-traiteur' );

		if ( $test['immediat'] && $par_cache && $en_base ) {
			return array(
				'code'       => 'ok',
				'titre'      => __( 'Les liens fonctionnent.', 'espace-traiteur' ),
				'texte'      => __( 'Un lien tout juste créé est bien accepté. Si une personne voit encore un lien refusé, c’est qu’un lien plus récent lui a été envoyé : elle doit ouvrir le dernier e-mail.', 'espace-traiteur' ) . ' ' . $cache,
				'extensions' => array(),
			);
		}
		if ( $en_base ) {
			return array(
				'code'       => 'cache',
				'titre'      => __( 'Le site garde en cache d’anciennes copies des comptes.', 'espace-traiteur' ),
				'texte'      => __( 'Lu directement dans la base de données, le lien est accepté : l’espace traiteur contourne désormais ce cache pour ses liens et ses connexions. Pour le reste du site, videz le cache d’objets (LiteSpeed Cache › Boîte à outils › Purger tout) et vérifiez sa configuration (LiteSpeed Cache › Cache › Objet).', 'espace-traiteur' ),
				'extensions' => array(),
			);
		}
		return array(
			'code'       => 'efface',
			'titre'      => __( 'La clé du lien est effacée ou modifiée juste après sa création.', 'espace-traiteur' ),
			'texte'      => __( 'Une autre extension, ou un extrait de code (Code Snippets), intervient sur les comptes à ce moment-là. Désactivez-les une par une et relancez le test pour trouver laquelle.', 'espace-traiteur' ) . ' ' . $cache,
			'extensions' => $extensions,
		);
	}

	/**
	 * Fonctions d'autres extensions accrochées à la création des clés et à la mise à jour des comptes.
	 *
	 * @return string[]
	 */
	private static function extensions_sur_liens() {
		global $wp_filter;
		$noms = array();
		foreach ( array( 'retrieve_password_key', 'wp_pre_insert_user_data', 'profile_update', 'password_reset', 'after_password_reset' ) as $hook ) {
			if ( empty( $wp_filter[ $hook ] ) ) {
				continue;
			}
			foreach ( $wp_filter[ $hook ]->callbacks as $rappels ) {
				foreach ( $rappels as $rappel ) {
					$fn = $rappel['function'];
					if ( is_string( $fn ) ) {
						$nom = $fn;
					} elseif ( is_array( $fn ) ) {
						$nom = ( is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0] ) . '::' . $fn[1];
					} else {
						$nom = 'fonction anonyme';
					}
					if ( 0 !== strpos( $nom, 'ETR_' ) && 0 !== strpos( $nom, 'wp_' ) ) {
						$noms[] = $hook . ' → ' . $nom;
					}
				}
			}
		}
		return array_values( array_unique( $noms ) );
	}

	/**
	 * Journal des liens « choisir mon mot de passe » (derniers événements).
	 */
	private static function journal_liens() {
		$lignes = ETR_Journal_Liens::lignes();
		echo '<h3 id="etr-journal">' . esc_html__( 'Journal des liens', 'espace-traiteur' ) . '</h3>';
		echo '<p>' . esc_html__( 'Chaque nouvelle clé annule les liens envoyés avant pour ce compte. Si un lien tout juste reçu est refusé, ce journal montre ce qui a créé ou modifié la clé entre-temps. Les clés n’y figurent pas : seulement une empreinte pour les reconnaître.', 'espace-traiteur' ) . '</p>';
		if ( ! $lignes ) {
			echo '<p><em>' . esc_html__( 'Aucun événement pour l’instant.', 'espace-traiteur' ) . '</em></p>';
			return;
		}

		// Clés créées, pour dire de quelle clé parle un lien refusé.
		$creations = array();
		foreach ( $lignes as $ligne ) {
			if ( 'cle_creee' === $ligne['e'] ) {
				$creations[ $ligne['l'] . '|' . $ligne['d'] ] = $ligne['t'];
			}
		}
		$libelles = array(
			'cle_creee'     => __( 'Nouvelle clé (les liens précédents ne marchent plus)', 'espace-traiteur' ),
			'cle_effacee'   => __( 'Clé effacée', 'espace-traiteur' ),
			'cle_remplacee' => __( 'Clé remplacée directement', 'espace-traiteur' ),
			'connexion'     => __( 'Connexion : WordPress efface la clé en attente', 'espace-traiteur' ),
			'mot_de_passe'  => __( 'Mot de passe choisi', 'espace-traiteur' ),
			'lien_accepte'  => __( 'Lien ouvert : accepté', 'espace-traiteur' ),
			'lien_refuse'   => __( 'Lien ouvert : refusé', 'espace-traiteur' ),
		);

		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Heure', 'espace-traiteur' ), __( 'Identifiant', 'espace-traiteur' ), __( 'Événement', 'espace-traiteur' ), __( 'Empreinte de la clé', 'espace-traiteur' ), __( 'Origine', 'espace-traiteur' ) ) as $titre ) {
			echo '<th>' . esc_html( $titre ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $lignes as $ligne ) {
			$detail = $ligne['d'];
			if ( 'lien_refuse' === $ligne['e'] ) {
				$empreinte = strtok( $detail, ' ' );
				$cle       = $ligne['l'] . '|' . $empreinte;
				$detail   .= isset( $creations[ $cle ] )
					/* translators: %s : heure. */
					? ' — ' . sprintf( __( 'clé créée à %s, remplacée depuis', 'espace-traiteur' ), wp_date( 'H:i:s', $creations[ $cle ] ) )
					: ' — ' . __( 'clé inconnue du journal', 'espace-traiteur' );
			}
			echo '<tr>';
			echo '<td>' . esc_html( wp_date( 'j M H:i:s', $ligne['t'] ) ) . '</td>';
			echo '<td>' . esc_html( $ligne['l'] ) . '</td>';
			echo '<td>' . esc_html( isset( $libelles[ $ligne['e'] ] ) ? $libelles[ $ligne['e'] ] : $ligne['e'] ) . '</td>';
			echo '<td>' . ( '' !== $detail ? '<code>' . esc_html( $detail ) . '</code>' : '' ) . '</td>';
			echo '<td><small>' . esc_html( trim( $ligne['s'] . ( $ligne['s'] && $ligne['r'] ? ' · ' : '' ) . $ligne['r'] ) ) . '</small></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:8px">';
		wp_nonce_field( 'etr_vider_journal' );
		echo '<input type="hidden" name="action" value="etr_vider_journal">';
		submit_button( __( 'Vider le journal', 'espace-traiteur' ), 'secondary small', 'submit', false );
		echo '</form>';
	}

	/**
	 * Vide le journal des liens.
	 */
	public static function vider_journal() {
		check_admin_referer( 'etr_vider_journal' );
		if ( ! current_user_can( 'gerer_espace_traiteur' ) ) {
			wp_die( esc_html__( 'Action non autorisée.', 'espace-traiteur' ), '', array( 'response' => 403 ) );
		}
		ETR_Journal_Liens::vider();
		wp_safe_redirect( add_query_arg( array( 'post_type' => 'etr_demande', 'page' => 'etr-reglages' ), admin_url( 'edit.php' ) ) . '#etr-journal' );
		exit;
	}

	/**
	 * Envoie l'e-mail de test puis revient sur les réglages avec le résultat.
	 */
	public static function envoyer_mail_test() {
		check_admin_referer( 'etr_test_mail' );
		if ( ! current_user_can( 'gerer_espace_traiteur' ) ) {
			wp_die( esc_html__( 'Action non autorisée.', 'espace-traiteur' ), '', array( 'response' => 403 ) );
		}
		$a = isset( $_POST['etr_a'] ) ? sanitize_email( wp_unslash( $_POST['etr_a'] ) ) : '';
		if ( ! is_email( $a ) ) {
			$a = wp_get_current_user()->user_email;
		}
		$site = etr_nom_site();
		/* translators: %s : nom du site. */
		$objet  = sprintf( __( '[%s] E-mail de test de l’espace traiteur', 'espace-traiteur' ), $site );
		$corps  = __( 'Bonjour,', 'espace-traiteur' ) . "\n\n";
		$corps .= __( 'Cet e-mail confirme que le site sait envoyer les invitations et les notifications de l’espace traiteur.', 'espace-traiteur' ) . "\n\n";
		/* translators: %s : adresse d'expédition. */
		$corps .= sprintf( __( 'Expéditeur : %s', 'espace-traiteur' ), etr_expediteur_mail() ) . "\n";
		$envoye = etr_envoyer_mail( $a, $objet, $corps );

		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type'     => 'etr_demande',
					'page'          => 'etr-reglages',
					'etr_test_mail' => $envoye ? 'ok' : 'echec',
					'etr_a'         => rawurlencode( $a ),
				),
				admin_url( 'edit.php' )
			) . '#etr-emails'
		);
		exit;
	}

	/**
	 * Section « Mises à jour » : versions et journal des migrations.
	 */
	public static function mises_a_jour() {
		// phpcs:ignore WordPress.Security.NonceVerification -- simple message après redirection.
		$etat = isset( $_GET['etr_migration'] ) ? sanitize_key( wp_unslash( $_GET['etr_migration'] ) ) : '';
		$messages = array(
			'ok'         => array( 'success', __( 'Base de données à jour.', 'espace-traiteur' ) ),
			'erreur'     => array( 'error', __( 'La migration a de nouveau échoué : voir le journal ci-dessous.', 'espace-traiteur' ) ),
			'a_suivre'   => array( 'info', __( 'Traitement par lots en cours : il se poursuit en arrière-plan.', 'espace-traiteur' ) ),
			'verrouille' => array( 'warning', __( 'Une migration est déjà en cours. Réessayez dans quelques minutes.', 'espace-traiteur' ) ),
		);

		echo '<hr><h2 id="etr-mises-a-jour">' . esc_html__( 'Mises à jour du plugin', 'espace-traiteur' ) . '</h2>';
		if ( isset( $messages[ $etat ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $messages[ $etat ][0] ) . ' inline"><p>' . esc_html( $messages[ $etat ][1] ) . '</p></div>';
		}

		$attente = ETR_Migrations::etapes_en_attente();
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Version des fichiers', 'espace-traiteur' ) . '</th><td><code>' . esc_html( ETR_VERSION ) . '</code></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Version des données', 'espace-traiteur' ) . '</th><td><code>' . esc_html( ETR_Migrations::version_bdd() ) . '</code> ';
		echo ETR_Migrations::a_faire()
			? '<span class="etr-statut etr-statut--en_attente">' . esc_html__( 'Migration en attente', 'espace-traiteur' ) . '</span>'
			: '<span class="etr-statut etr-statut--validee">' . esc_html__( 'À jour', 'espace-traiteur' ) . '</span>';
		echo '</td></tr>';
		if ( $attente ) {
			echo '<tr><th scope="row">' . esc_html__( 'Étapes en attente', 'espace-traiteur' ) . '</th><td><ul style="margin:0">';
			foreach ( $attente as $version => $etape ) {
				echo '<li><code>' . esc_html( $version ) . '</code> ' . esc_html( $etape['description'] ) . '</li>';
			}
			echo '</ul>';
			$relancer = wp_nonce_url( admin_url( 'admin-post.php?action=etr_relancer_migration' ), 'etr_relancer_migration' );
			echo '<p><a class="button" href="' . esc_url( $relancer ) . '">' . esc_html__( 'Lancer la migration maintenant', 'espace-traiteur' ) . '</a></p></td></tr>';
		}
		echo '</tbody></table>';

		$journal = array_reverse( ETR_Migrations::journal() );
		if ( $journal ) {
			$statuts = array(
				'ok'       => array( 'validee', __( 'Réussie', 'espace-traiteur' ) ),
				'erreur'   => array( 'refusee', __( 'Échec', 'espace-traiteur' ) ),
				'en_cours' => array( 'en_attente', __( 'En cours', 'espace-traiteur' ) ),
			);
			echo '<h3>' . esc_html__( 'Journal des migrations', 'espace-traiteur' ) . '</h3>';
			echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Date', 'espace-traiteur' ) . '</th><th>' . esc_html__( 'Étape', 'espace-traiteur' ) . '</th><th>' . esc_html__( 'Résultat', 'espace-traiteur' ) . '</th><th>' . esc_html__( 'Lancée par', 'espace-traiteur' ) . '</th><th>' . esc_html__( 'Détail', 'espace-traiteur' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $journal, 0, 10 ) as $ligne ) {
				$statut = isset( $statuts[ $ligne['statut'] ] ) ? $statuts[ $ligne['statut'] ] : array( 'cloturee', $ligne['statut'] );
				echo '<tr><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' H:i', $ligne['date'] ) ) . '</td><td><code>' . esc_html( $ligne['version'] ) . '</code></td><td><span class="etr-statut etr-statut--' . esc_attr( $statut[0] ) . '">' . esc_html( $statut[1] ) . '</span></td><td>' . esc_html( $ligne['source'] ) . '</td><td>' . esc_html( $ligne['message'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Champ « image de la médiathèque ».
	 *
	 * @param string $option Nom de l'option (ID de pièce jointe).
	 * @param string $label  Libellé.
	 * @param string $aide   Aide.
	 * @param int    $defaut Image utilisée si rien n'est choisi.
	 */
	private static function champ_media( $option, $label, $aide, $defaut = 0 ) {
		$id      = (int) get_option( $option );
		$style   = array( 'style' => 'max-width:240px;max-height:160px;width:auto;height:auto;display:block' );
		$apercu  = $id ? wp_get_attachment_image( $id, 'medium', false, $style ) : '';
		if ( ! $id ) {
			$apercu = $defaut
				? wp_get_attachment_image( $defaut, 'medium', false, $style ) . '<p class="description">' . esc_html__( 'Image utilisée par défaut (trouvée sur le site).', 'espace-traiteur' ) . '</p>'
				: '<p class="description">' . esc_html__( 'Aucune image trouvée sur le site.', 'espace-traiteur' ) . '</p>';
		}
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><div class="etr-media" data-titre="' . esc_attr( $label ) . '">';
		echo '<input type="hidden" name="' . esc_attr( $option ) . '" value="' . (int) $id . '" class="etr-media__id">';
		echo '<div class="etr-media__apercu" style="margin-bottom:8px">' . $apercu . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML de wp_get_attachment_image().
		echo '<button type="button" class="button etr-media__choisir">' . esc_html__( 'Choisir une image', 'espace-traiteur' ) . '</button> ';
		echo '<button type="button" class="button-link etr-media__retirer"' . ( $id ? '' : ' hidden' ) . '>' . esc_html__( 'Retirer', 'espace-traiteur' ) . '</button>';
		echo '<p class="description">' . esc_html( $aide ) . '</p>';
		echo '</div></td></tr>';
	}

	/**
	 * Récapitulatif du catalogue proposé aux traiteurs.
	 */
	public static function recapitulatif() {
		$recap = etr_recapitulatif_catalogue();

		echo '<div class="etr-recap">';
		echo '<h2>' . esc_html__( 'Récapitulatif du catalogue', 'espace-traiteur' ) . '</h2>';
		echo '<p class="etr-recap__chiffres">';
		printf(
			/* translators: 1 : produits publiés, 2 : produits proposés, 3 : produits écartés. */
			esc_html__( '%1$s publiés · %2$s proposés aux traiteurs · %3$s écartés', 'espace-traiteur' ),
			'<strong>' . esc_html( number_format_i18n( $recap['publies'] ) ) . '</strong>',
			'<strong>' . esc_html( number_format_i18n( $recap['proposes'] ) ) . '</strong>',
			'<strong>' . esc_html( number_format_i18n( count( $recap['ecartes'] ) ) ) . '</strong>'
		);
		echo '</p>';

		if ( $recap['ecartes'] ) {
			echo '<h3>' . esc_html__( 'Produits écartés', 'espace-traiteur' ) . '</h3>';
			echo '<table class="widefat striped etr-recap__table"><thead><tr><th>' . esc_html__( 'Produit', 'espace-traiteur' ) . '</th><th>' . esc_html__( 'Raison', 'espace-traiteur' ) . '</th></tr></thead><tbody>';
			foreach ( $recap['ecartes'] as $ligne ) {
				echo '<tr><td>' . self::lien_produit( $ligne ) . '</td><td>' . esc_html( $ligne['raison'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans lien_produit().
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'Aucun produit écarté : tous les produits publiés sont proposés.', 'espace-traiteur' ) . '</p>';
		}

		if ( $recap['illimites'] ) {
			echo '<details class="etr-recap__illimites"><summary>';
			$nombre = count( $recap['illimites'] );
			printf(
				/* translators: %s : nombre de produits. */
				esc_html( _n( '%s produit proposé sans quantité possédée (réservable sans limite)', '%s produits proposés sans quantité possédée (réservables sans limite)', $nombre, 'espace-traiteur' ) ),
				esc_html( number_format_i18n( $nombre ) )
			);
			echo '</summary><p class="description">' . esc_html__( 'Renseignez la « Quantité possédée » (onglet Inventaire du produit) pour que les réservations soient limitées.', 'espace-traiteur' ) . '</p><ul>';
			foreach ( $recap['illimites'] as $ligne ) {
				echo '<li>' . self::lien_produit( $ligne ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans lien_produit().
			}
			echo '</ul></details>';
		}
		echo '</div><hr>';
	}

	/**
	 * Lien vers la fiche d'édition d'un produit.
	 *
	 * @param array $ligne Ligne du récapitulatif.
	 * @return string
	 */
	private static function lien_produit( $ligne ) {
		return $ligne['lien']
			? '<a href="' . esc_url( $ligne['lien'] ) . '">' . esc_html( $ligne['titre'] ) . '</a>'
			: esc_html( $ligne['titre'] );
	}

	/**
	 * Cases à cocher des catégories, en arbre.
	 *
	 * @param WP_Term[] $termes   Tous les termes.
	 * @param int       $parent   Parent courant.
	 * @param int[]     $retenues Termes cochés.
	 * @param int       $niveau   Profondeur.
	 */
	private static function cases_categories( $termes, $parent, $retenues, $niveau ) {
		foreach ( $termes as $terme ) {
			if ( (int) $terme->parent !== (int) $parent ) {
				continue;
			}
			printf(
				'<label style="display:block;padding-left:%1$dpx"><input type="checkbox" name="etr_categories[]" value="%2$d"%3$s> %4$s <span class="description">(%5$d)</span></label>',
				(int) $niveau * 20,
				(int) $terme->term_id,
				checked( in_array( (int) $terme->term_id, $retenues, true ), true, false ),
				esc_html( $terme->name ),
				(int) $terme->count
			);
			self::cases_categories( $termes, $terme->term_id, $retenues, $niveau + 1 );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Produits WooCommerce                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Champs de l'onglet « Inventaire » d'un produit.
	 */
	public static function champs_produit() {
		if ( ! current_user_can( 'gerer_espace_traiteur' ) || ! function_exists( 'woocommerce_wp_text_input' ) ) {
			return;
		}
		echo '<div class="options_group etr-produit">';
		echo '<p class="form-field"><strong>' . esc_html__( 'Espace traiteur', 'espace-traiteur' ) . '</strong></p>';
		wp_nonce_field( 'etr_produit', 'etr_produit_nonce' );
		woocommerce_wp_text_input(
			array(
				'id'                => '_etr_stock',
				'label'             => __( 'Quantité possédée', 'espace-traiteur' ),
				'type'              => 'number',
				'custom_attributes' => array(
					'min'  => '0',
					'step' => '1',
				),
				'desc_tip'          => true,
				'description'       => __( 'Nombre total de pièces que les traiteurs peuvent réserver (les réservations sur les mêmes dates sont déduites). Vide : stock WooCommerce s’il est géré, sinon illimité.', 'espace-traiteur' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => '_etr_unite',
				'label'       => __( 'Unité', 'espace-traiteur' ),
				'placeholder' => __( 'pièce(s), lot(s) de 10…', 'espace-traiteur' ),
			)
		);
		woocommerce_wp_checkbox(
			array(
				'id'          => '_etr_masquer',
				'label'       => __( 'Masquer', 'espace-traiteur' ),
				'description' => __( 'Ne pas proposer ce produit dans l’espace traiteur', 'espace-traiteur' ),
			)
		);
		echo '</div>';
	}

	/**
	 * Enregistre les champs « Espace traiteur » d'un produit.
	 *
	 * @param WC_Product $produit Produit.
	 */
	public static function enregistrer_produit( $produit ) {
		if ( ! isset( $_POST['etr_produit_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['etr_produit_nonce'] ) ), 'etr_produit' ) ) {
			return;
		}
		if ( ! current_user_can( 'gerer_espace_traiteur' ) ) {
			return;
		}
		$stock = isset( $_POST['_etr_stock'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['_etr_stock'] ) ) ) : '';
		$produit->update_meta_data( '_etr_stock', '' === $stock ? '' : (string) absint( $stock ) );
		$produit->update_meta_data( '_etr_unite', isset( $_POST['_etr_unite'] ) ? sanitize_text_field( wp_unslash( $_POST['_etr_unite'] ) ) : '' );
		$produit->update_meta_data( '_etr_masquer', isset( $_POST['_etr_masquer'] ) ? 'yes' : 'no' );
	}

	/**
	 * Feuille de style sur les écrans du plugin.
	 */
	public static function assets() {
		$ecran = get_current_screen();
		if ( $ecran && 'etr_demande_page_etr-reglages' === $ecran->id ) {
			wp_enqueue_media();
			wp_enqueue_script( 'espace-traiteur-reglages', ETR_URL . 'assets/js/admin-reglages.js', array( 'jquery' ), ETR_VERSION, true );
		}
		if ( $ecran && in_array( $ecran->post_type, array( 'etr_demande', 'etr_article' ), true ) ) {
			wp_enqueue_style( 'espace-traiteur', ETR_URL . 'assets/css/espace-traiteur.css', array(), ETR_VERSION );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Demandes                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Metaboxes de la demande.
	 */
	public static function metaboxes_demande() {
		add_meta_box( 'etr_mb_statut', __( 'Statut et réponse', 'espace-traiteur' ), array( __CLASS__, 'mb_statut' ), 'etr_demande', 'side', 'high' );
	}

	/**
	 * Détails et articles d'une demande, dans la colonne principale sous le titre.
	 *
	 * Ce ne sont pas des boîtes déplaçables : elles ne peuvent pas se retrouver
	 * dans l'étroite colonne latérale, quelle que soit la disposition enregistrée.
	 *
	 * @param WP_Post $post Demande.
	 */
	public static function contenu_demande( $post ) {
		if ( 'etr_demande' !== $post->post_type ) {
			return;
		}
		$panneaux = array(
			'details'    => array( __( 'Détails de la demande', 'espace-traiteur' ), 'mb_details' ),
			'lignes'     => array( __( 'Articles demandés', 'espace-traiteur' ), 'mb_lignes' ),
			'historique' => array( __( 'Historique', 'espace-traiteur' ), 'mb_historique' ),
		);
		echo '<div class="etr-panneaux-demande">';
		foreach ( $panneaux as $cle => $panneau ) {
			echo '<div class="postbox etr-panneau-demande" id="etr-panneau-' . esc_attr( $cle ) . '"><div class="postbox-header"><h2>' . esc_html( $panneau[0] ) . '</h2></div><div class="inside">';
			call_user_func( array( __CLASS__, $panneau[1] ), $post );
			echo '</div></div>';
		}
		echo '</div>';
	}

	/**
	 * Écran d'une demande toujours sur deux colonnes : les boxes larges (détails, articles)
	 * ne doivent pas se retrouver dans la colonne latérale, quelle que soit la disposition
	 * enregistrée par glisser-déposer (ignorée via get_user_option_meta-box-order_etr_demande).
	 *
	 * @return int
	 */
	public static function deux_colonnes() {
		return 2;
	}

	/**
	 * Metabox : détails.
	 *
	 * @param WP_Post $post Demande.
	 */
	public static function mb_details( $post ) {
		$user = get_userdata( $post->post_author );
		echo '<table class="form-table etr-details"><tbody>';
		echo '<tr><th>' . esc_html__( 'Référence', 'espace-traiteur' ) . '</th><td>#' . (int) $post->ID . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Traiteur', 'espace-traiteur' ) . '</th><td>';
		if ( $user ) {
			printf(
				'<a href="%1$s">%2$s</a> — <a href="mailto:%3$s">%3$s</a>',
				esc_url( get_edit_user_link( $user->ID ) ),
				esc_html( etr_nom( $user ) ),
				esc_html( $user->user_email )
			);
		} else {
			echo '—';
		}
		echo '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Envoyée le', 'espace-traiteur' ) . '</th><td>' . esc_html( get_the_date( '', $post ) . ' ' . get_the_time( '', $post ) ) . '</td></tr>';
		foreach ( etr_champs_demande() as $cle => $champ ) {
			echo '<tr><th>' . esc_html( $champ['label'] ) . '</th><td>' . etr_valeur_affichee( $post->ID, $cle, $champ['type'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé par etr_valeur_affichee().
		}
		echo '</tbody></table>';
	}

	/**
	 * Metabox : lignes.
	 *
	 * @param WP_Post $post Demande.
	 */
	public static function mb_lignes( $post ) {
		echo etr_lignes_html( $post->ID, true ); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans etr_lignes_html().
	}

	/**
	 * Panneau : historique.
	 *
	 * @param WP_Post $post Demande.
	 */
	public static function mb_historique( $post ) {
		echo ETR_Historique::html( $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans ETR_Historique::html().
	}

	/**
	 * Metabox : statut + réponse au traiteur.
	 *
	 * @param WP_Post $post Demande.
	 */
	public static function mb_statut( $post ) {
		wp_nonce_field( 'etr_enregistrer_demande', 'etr_admin_nonce' );
		$statut = etr_get_statut( $post->ID );
		echo '<p><label for="etr_statut"><strong>' . esc_html__( 'Statut', 'espace-traiteur' ) . '</strong></label><br>';
		echo '<select name="etr_statut" id="etr_statut" class="widefat">';
		$permis = array_merge( array( $statut ), etr_transitions_statut( $statut ) ); // Le statut actuel et ses suites possibles.
		foreach ( etr_statuts() as $slug => $label ) {
			if ( ! in_array( $slug, $permis, true ) ) {
				continue;
			}
			printf( '<option value="%s"%s>%s</option>', esc_attr( $slug ), selected( $statut, $slug, false ), esc_html( $label ) );
		}
		echo '</select></p>';
		echo '<p><label for="etr_reponse"><strong>' . esc_html__( 'Message au traiteur', 'espace-traiteur' ) . '</strong></label>';
		echo '<textarea name="etr_reponse" id="etr_reponse" rows="5" class="widefat">' . esc_textarea( get_post_meta( $post->ID, '_etr_reponse', true ) ) . '</textarea></p>';
		echo '<p class="description">' . esc_html__( 'Visible dans l’espace du traiteur. Un e-mail lui est envoyé à chaque changement de statut.', 'espace-traiteur' ) . '</p>';
		$tarif = etr_tarif( $post->ID );
		$ferme = etr_raison_tarif_ferme( $post->ID ); // Prix figé : champs en lecture seule, avec la raison.
		echo '<p><label for="etr_remise_pct"><strong>' . esc_html__( 'Remise (%)', 'espace-traiteur' ) . '</strong></label><br><input type="text" inputmode="decimal" name="etr_remise_pct" id="etr_remise_pct" class="widefat" value="' . esc_attr( $tarif['remise_pct'] ? (string) $tarif['remise_pct'] : '' ) . '" placeholder="0"' . ( '' !== $ferme ? ' readonly' : '' ) . '></p>';
		echo '<p><label for="etr_frais_livraison"><strong>' . esc_html__( 'Livraison et reprise (€)', 'espace-traiteur' ) . '</strong></label><br><input type="text" inputmode="decimal" name="etr_frais_livraison" id="etr_frais_livraison" class="widefat" value="' . esc_attr( null === $tarif['livraison'] ? '' : (string) $tarif['livraison'] ) . '"' . ( '' !== $ferme ? ' readonly' : '' ) . '></p>';
		echo '<p class="description">' . esc_html( '' !== $ferme ? $ferme : __( 'Ajoutés au prix final indicatif. Livraison vide = non chiffrée, 0 = offerte.', 'espace-traiteur' ) ) . '</p>';
	}

	/**
	 * Avis après un changement de statut refusé (administration WordPress).
	 */
	public static function avis_statut_refuse() {
		$figee = get_transient( 'etr_champ_refuse_' . get_current_user_id() );
		if ( $figee && isset( $_GET['post'] ) && 'etr_demande' === get_post_type( absint( $_GET['post'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- lecture seule.
			delete_transient( 'etr_champ_refuse_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Non enregistré.', 'espace-traiteur' ) . '</strong> ' . esc_html( $figee ) . '</p></div>';
		}
		$raison = get_transient( 'etr_statut_refuse_' . get_current_user_id() );
		if ( ! $raison || ! isset( $_GET['post'] ) || 'etr_demande' !== get_post_type( absint( $_GET['post'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- lecture seule.
			return;
		}
		delete_transient( 'etr_statut_refuse_' . get_current_user_id() );
		echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Statut non modifié.', 'espace-traiteur' ) . '</strong> ' . esc_html( $raison ) . '</p></div>';
	}

	/**
	 * Enregistre statut et réponse.
	 *
	 * @param int $post_id ID de la demande.
	 */
	public static function enregistrer_demande( $post_id ) {
		if ( ! isset( $_POST['etr_admin_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['etr_admin_nonce'] ) ), 'etr_enregistrer_demande' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'gerer_espace_traiteur' ) ) {
			return;
		}

		$statut  = isset( $_POST['etr_statut'] ) ? sanitize_key( wp_unslash( $_POST['etr_statut'] ) ) : '';
		$reponse = isset( $_POST['etr_reponse'] ) ? sanitize_textarea_field( wp_unslash( $_POST['etr_reponse'] ) ) : '';
		self::appliquer_decision( $post_id, $statut, $reponse );
		if ( isset( $_POST['etr_remise_pct'], $_POST['etr_frais_livraison'] ) && '' === etr_raison_tarif_ferme( $post_id ) ) { // Prix figé : champs en lecture seule, rien à enregistrer.
			self::appliquer_tarif( $post_id, sanitize_text_field( wp_unslash( $_POST['etr_remise_pct'] ) ), sanitize_text_field( wp_unslash( $_POST['etr_frais_livraison'] ) ) );
		}
	}

	/**
	 * Enregistre la remise et les frais de livraison d'une demande (journalisés s'ils changent).
	 *
	 * @param int    $post_id   ID de la demande.
	 * @param string $remise    Remise en % saisie (vide = aucune).
	 * @param string $livraison Frais de livraison et reprise saisis (vide = non chiffrés).
	 * @return bool Le tarif a-t-il changé ?
	 */
	public static function appliquer_tarif( $post_id, $remise, $livraison, $libres = null ) {
		$ferme = etr_raison_tarif_ferme( $post_id );
		if ( '' !== $ferme ) {
			self::$refus_champ = $ferme; // Prix figé : rien n'est enregistré.
			set_transient( 'etr_champ_refuse_' . get_current_user_id(), $ferme, 60 );
			return false;
		}
		$avant     = etr_tarif( $post_id );
		if ( is_array( $libres ) ) { // Null : les prestations ne changent pas (administration WordPress).
			$libres = etr_nettoyer_lignes_libres( $libres );
			if ( $libres ) {
				update_post_meta( $post_id, '_etr_lignes_libres', $libres );
			} else {
				delete_post_meta( $post_id, '_etr_lignes_libres' );
			}
		}
		$remise    = etr_lire_nombre( $remise );
		$livraison = etr_lire_nombre( $livraison );

		if ( $remise ) {
			update_post_meta( $post_id, '_etr_remise_pct', min( 100.0, $remise ) );
		} else {
			delete_post_meta( $post_id, '_etr_remise_pct' );
		}
		if ( null === $livraison ) {
			delete_post_meta( $post_id, '_etr_frais_livraison' );
		} else {
			update_post_meta( $post_id, '_etr_frais_livraison', $livraison );
		}

		$apres = etr_tarif( $post_id );
		if ( $avant == $apres ) { // phpcs:ignore Universal.Operators.StrictComparisons -- comparaison de valeurs (float).
			return false;
		}
		$texte = array();
		/* translators: %s : pourcentage. */
		$texte[] = $apres['remise_pct'] ? sprintf( __( 'remise %s %%', 'espace-traiteur' ), number_format_i18n( $apres['remise_pct'], fmod( $apres['remise_pct'], 1 ) ? 2 : 0 ) ) : __( 'sans remise', 'espace-traiteur' );
		if ( null === $apres['livraison'] ) {
			$texte[] = __( 'livraison non chiffrée', 'espace-traiteur' );
		} else {
			/* translators: %s : montant. */
			$texte[] = $apres['livraison'] ? sprintf( __( 'livraison %s', 'espace-traiteur' ), html_entity_decode( wp_strip_all_tags( etr_format_prix( $apres['livraison'] ) ) ) ) : __( 'livraison offerte', 'espace-traiteur' );
		}
		if ( ! empty( $apres['libres'] ) ) {
			/* translators: %s : nombre de prestations. */
			$texte[] = sprintf( _n( '%s prestation', '%s prestations', count( $apres['libres'] ), 'espace-traiteur' ), number_format_i18n( count( $apres['libres'] ) ) );
		}
		/* translators: %s : détail du tarif. */
		ETR_Historique::ajouter( $post_id, 'tarif', sprintf( __( 'Tarif : %s', 'espace-traiteur' ), implode( ', ', $texte ) ) );
		do_action( 'etr_tarif_change', $post_id, $apres );
		return true;
	}

	/**
	 * Enregistre le statut et le message au traiteur (administration WordPress et espace de gestion).
	 * Le traiteur est prévenu par e-mail si le statut change.
	 *
	 * @param int    $post_id ID de la demande.
	 * @param string $statut  Nouveau statut (ignoré s'il est inconnu).
	 * @param string $reponse Message au traiteur (déjà nettoyé).
	 * @return bool Le statut a-t-il changé ?
	 */
	public static function appliquer_decision( $post_id, $statut, $reponse ) {
		$ancien           = etr_get_statut( $post_id );
		$nouveau          = array_key_exists( $statut, etr_statuts() ) ? $statut : $ancien;
		self::$refus_statut = '';
		$verif            = etr_verifier_transition( $post_id, $nouveau );
		if ( is_wp_error( $verif ) ) {
			$nouveau            = $ancien; // Enchaînement impossible ou matériel manquant : le statut ne bouge pas.
			self::$refus_statut = $verif->get_error_message();
			set_transient( 'etr_statut_refuse_' . get_current_user_id(), self::$refus_statut, 60 );
		}
		$ancienne_reponse = (string) get_post_meta( $post_id, '_etr_reponse', true );

		update_post_meta( $post_id, '_etr_reponse', $reponse );
		update_post_meta( $post_id, '_etr_statut', $nouveau );

		if ( $ancien !== $nouveau ) {
			ETR_Notifications::$decision_bureau = true; // Le message du bureau accompagne l'e-mail.
			try {
				do_action( 'etr_statut_change', $post_id, $ancien, $nouveau );
			} finally {
				ETR_Notifications::$decision_bureau = false;
			}
		}
		if ( $ancienne_reponse !== (string) $reponse ) {
			do_action( 'etr_reponse_modifiee', $post_id, (string) $reponse );
		}
		return $ancien !== $nouveau;
	}

	/**
	 * Colonnes de la liste des demandes.
	 *
	 * @param array $colonnes Colonnes.
	 * @return array
	 */
	public static function colonnes_demande( $colonnes ) {
		return array(
			'cb'                 => $colonnes['cb'],
			'title'              => __( 'Événement', 'espace-traiteur' ),
			'etr_traiteur'       => __( 'Traiteur', 'espace-traiteur' ),
			'etr_date_evenement' => __( 'Date de l’événement', 'espace-traiteur' ),
			'etr_articles'       => __( 'Articles', 'espace-traiteur' ),
			'etr_statut'         => __( 'Statut', 'espace-traiteur' ),
			'date'               => __( 'Envoyée le', 'espace-traiteur' ),
		);
	}

	/**
	 * Contenu des colonnes.
	 *
	 * @param string $colonne Colonne.
	 * @param int    $post_id ID.
	 */
	public static function colonne_demande( $colonne, $post_id ) {
		switch ( $colonne ) {
			case 'etr_traiteur':
				$user = get_userdata( (int) get_post_field( 'post_author', $post_id ) );
				echo $user ? esc_html( etr_nom( $user ) ) : '—';
				break;
			case 'etr_date_evenement':
				echo esc_html( etr_format_date( get_post_meta( $post_id, '_etr_date_evenement', true ) ) );
				break;
			case 'etr_articles':
				$total = 0;
				foreach ( etr_get_lignes( $post_id ) as $ligne ) {
					$total += (int) $ligne['quantite'];
				}
				echo esc_html( number_format_i18n( $total ) );
				break;
			case 'etr_statut':
				echo etr_statut_badge( etr_get_statut( $post_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans etr_statut_badge().
				break;
		}
	}

	/**
	 * Menu déroulant de filtre par statut.
	 *
	 * @param string $post_type Type de contenu affiché.
	 */
	public static function filtre_statut( $post_type ) {
		if ( 'etr_demande' !== $post_type ) {
			return;
		}
		$courant = isset( $_GET['etr_statut'] ) ? sanitize_key( wp_unslash( $_GET['etr_statut'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<select name="etr_statut"><option value="">' . esc_html__( 'Tous les statuts', 'espace-traiteur' ) . '</option>';
		foreach ( etr_statuts() as $slug => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $slug ), selected( $courant, $slug, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Applique le filtre par statut.
	 *
	 * @param WP_Query $query Requête.
	 */
	public static function appliquer_filtre_statut( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'etr_demande' !== $query->get( 'post_type' ) ) {
			return;
		}
		$statut = isset( $_GET['etr_statut'] ) ? sanitize_key( wp_unslash( $_GET['etr_statut'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $statut && array_key_exists( $statut, etr_statuts() ) ) {
			$query->set(
				'meta_query',
				array(
					array(
						'key'   => '_etr_statut',
						'value' => $statut,
					),
				)
			);
		}
	}

	/**
	 * Retire la « Modification rapide » des demandes (le statut se gère dans l'écran de la demande).
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Contenu.
	 * @return array
	 */
	public static function actions_ligne( $actions, $post ) {
		if ( 'etr_demande' === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );
		}
		return $actions;
	}

	/* ------------------------------------------------------------------ */
	/* Catalogue                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Metabox des articles.
	 */
	public static function metaboxes_article() {
		add_meta_box( 'etr_mb_article', __( 'Informations article', 'espace-traiteur' ), array( __CLASS__, 'mb_article' ), 'etr_article', 'side', 'high' );
	}

	/**
	 * Metabox : référence, stock, unité.
	 *
	 * @param WP_Post $post Article.
	 */
	public static function mb_article( $post ) {
		wp_nonce_field( 'etr_enregistrer_article', 'etr_article_nonce' );
		$champs = array(
			'reference' => array( __( 'Référence', 'espace-traiteur' ), 'text', '' ),
			'stock'     => array( __( 'Quantité disponible', 'espace-traiteur' ), 'number', __( 'Vide = pas de limite.', 'espace-traiteur' ) ),
			'unite'     => array( __( 'Unité', 'espace-traiteur' ), 'text', __( 'Ex. : pièce(s), lot(s) de 10…', 'espace-traiteur' ) ),
		);
		foreach ( $champs as $cle => $champ ) {
			printf(
				'<p><label for="etr_%1$s"><strong>%2$s</strong></label><br><input type="%3$s" id="etr_%1$s" name="etr_article[%1$s]" value="%4$s" class="widefat"%5$s>%6$s</p>',
				esc_attr( $cle ),
				esc_html( $champ[0] ),
				esc_attr( $champ[1] ),
				esc_attr( get_post_meta( $post->ID, '_etr_' . $cle, true ) ),
				'number' === $champ[1] ? ' min="0" step="1"' : '',
				$champ[2] ? '<span class="description">' . esc_html( $champ[2] ) . '</span>' : ''
			);
		}
	}

	/**
	 * Enregistre les informations article.
	 *
	 * @param int $post_id ID de l'article.
	 */
	public static function enregistrer_article( $post_id ) {
		if ( ! isset( $_POST['etr_article_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['etr_article_nonce'] ) ), 'etr_enregistrer_article' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'gerer_espace_traiteur' ) ) {
			return;
		}
		$donnees = isset( $_POST['etr_article'] ) && is_array( $_POST['etr_article'] ) ? wp_unslash( $_POST['etr_article'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- assaini ci-dessous.

		update_post_meta( $post_id, '_etr_reference', sanitize_text_field( isset( $donnees['reference'] ) ? $donnees['reference'] : '' ) );
		update_post_meta( $post_id, '_etr_unite', sanitize_text_field( isset( $donnees['unite'] ) ? $donnees['unite'] : '' ) );

		$stock = isset( $donnees['stock'] ) ? trim( (string) $donnees['stock'] ) : '';
		update_post_meta( $post_id, '_etr_stock', '' === $stock ? '' : (string) absint( $stock ) );
	}

	/**
	 * Colonnes du catalogue.
	 *
	 * @param array $colonnes Colonnes.
	 * @return array
	 */
	public static function colonnes_article( $colonnes ) {
		$nouvelles = array();
		foreach ( $colonnes as $cle => $label ) {
			$nouvelles[ $cle ] = $label;
			if ( 'title' === $cle ) {
				$nouvelles['etr_reference'] = __( 'Référence', 'espace-traiteur' );
				$nouvelles['etr_stock']     = __( 'Disponible', 'espace-traiteur' );
			}
		}
		return $nouvelles;
	}

	/**
	 * Contenu des colonnes du catalogue.
	 *
	 * @param string $colonne Colonne.
	 * @param int    $post_id ID.
	 */
	public static function colonne_article( $colonne, $post_id ) {
		if ( 'etr_reference' === $colonne ) {
			$ref = get_post_meta( $post_id, '_etr_reference', true );
			echo esc_html( $ref ? $ref : '—' );
		} elseif ( 'etr_stock' === $colonne ) {
			$stock = get_post_meta( $post_id, '_etr_stock', true );
			echo '' === $stock ? esc_html__( 'Illimité', 'espace-traiteur' ) : esc_html( number_format_i18n( (int) $stock ) . ' ' . get_post_meta( $post_id, '_etr_unite', true ) );
		}
	}
}
