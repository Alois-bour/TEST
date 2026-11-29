<?php
/**
 * Santé de l'extension : une page (Demandes › Santé) qui montre si ce qui tourne en arrière-plan
 * tourne vraiment : tâches planifiées (relances, rappels de 17 h), derniers e-mails, notifications
 * iPhone, paiements Stripe, place prise par les photos.
 *
 * Les relevés sont gardés dans deux options (e-mails, événements) : aucune donnée personnelle
 * complète n'y est conservée (adresses masquées).
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Page de santé.
 */
class ETR_Sante {

	const OPTION_MAILS     = 'etr_sante_mails';
	const OPTION_EVENEMENT = 'etr_sante_evenements';
	const MAX_MAILS        = 20;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'etr_rappels_horaires', array( __CLASS__, 'passage_taches' ), 1 );
		add_filter( 'wp_mail', array( __CLASS__, 'reperer_mail' ), 5 ); // Avant la mise en forme, qui retire le marqueur.
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'mail_parti' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'mail_echoue' ) );
	}

	/**
	 * Sous-menu « Santé ».
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=etr_demande',
			__( 'Santé de l’extension', 'espace-traiteur' ),
			__( 'Santé', 'espace-traiteur' ),
			'gerer_espace_traiteur',
			'etr-sante',
			array( __CLASS__, 'page' )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Relevés                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Une exécution des tâches planifiées vient de commencer.
	 */
	public static function passage_taches() {
		self::evenement( 'taches', true );
	}

	/**
	 * Note un événement (dernière fois et résultat).
	 *
	 * @param string $nom Nom : taches, push, stripe, webhook.
	 * @param bool   $ok  Réussi ?
	 * @param string $info Précision (court).
	 */
	public static function evenement( $nom, $ok = true, $info = '' ) {
		$tous = get_option( self::OPTION_EVENEMENT, array() );
		$tous = is_array( $tous ) ? $tous : array();
		$tous[ $nom ] = array(
			't'    => time(),
			'ok'   => (bool) $ok,
			'info' => mb_substr( wp_strip_all_tags( (string) $info ), 0, 160 ),
		);
		update_option( self::OPTION_EVENEMENT, $tous, false );
	}

	/**
	 * Dernier événement noté.
	 *
	 * @param string $nom Nom.
	 * @return array|null { t, ok, info }
	 */
	public static function dernier( $nom ) {
		$tous = get_option( self::OPTION_EVENEMENT, array() );
		return is_array( $tous ) && isset( $tous[ $nom ] ) ? $tous[ $nom ] : null;
	}

	/**
	 * Adresse masquée : « m***@domaine.fr ».
	 *
	 * @param string $adresse Adresse.
	 * @return string
	 */
	private static function masquer( $adresse ) {
		$adresse = (string) $adresse;
		$pos     = strpos( $adresse, '@' );
		return false === $pos ? '…' : substr( $adresse, 0, 1 ) . '***' . substr( $adresse, $pos );
	}

	/**
	 * E-mails de l'extension de cette requête (empreinte du destinataire et de l'objet).
	 *
	 * @var bool[]
	 */
	private static $marques = array();

	/**
	 * Empreinte d'un e-mail.
	 *
	 * @param array $donnees Données de wp_mail().
	 * @return string
	 */
	private static function empreinte_mail( $donnees ) {
		$a = isset( $donnees['to'] ) ? $donnees['to'] : '';
		return md5( wp_json_encode( $a ) . '|' . ( isset( $donnees['subject'] ) ? $donnees['subject'] : '' ) );
	}

	/**
	 * Repère un e-mail de l'extension (en-tête « X-ETR-Mail ») avant sa mise en forme.
	 *
	 * @param array $donnees Données de wp_mail().
	 * @return array
	 */
	public static function reperer_mail( $donnees ) {
		$entetes = isset( $donnees['headers'] ) ? $donnees['headers'] : array();
		$texte   = is_array( $entetes ) ? implode( "\n", $entetes ) : (string) $entetes;
		if ( false !== stripos( $texte, 'X-ETR-Mail' ) ) {
			self::$marques[ self::empreinte_mail( $donnees ) ] = true;
		}
		return $donnees;
	}

	/**
	 * Un e-mail de l'extension est-il concerné ?
	 *
	 * @param array $donnees Données de wp_mail().
	 * @return bool
	 */
	private static function est_des_notres( $donnees ) {
		return isset( self::$marques[ self::empreinte_mail( $donnees ) ] );
	}

	/**
	 * Garde une ligne dans le relevé des e-mails.
	 *
	 * @param array  $donnees Données de wp_mail().
	 * @param bool   $ok      Parti ?
	 * @param string $erreur  Raison de l'échec.
	 */
	private static function noter_mail( $donnees, $ok, $erreur = '' ) {
		if ( ! self::est_des_notres( $donnees ) ) {
			return;
		}
		$a   = isset( $donnees['to'] ) ? $donnees['to'] : '';
		$a   = is_array( $a ) ? reset( $a ) : $a;
		$tous = get_option( self::OPTION_MAILS, array() );
		$tous = is_array( $tous ) ? $tous : array();
		array_unshift(
			$tous,
			array(
				't'      => time(),
				'ok'     => (bool) $ok,
				'a'      => self::masquer( $a ),
				'objet'  => mb_substr( wp_strip_all_tags( isset( $donnees['subject'] ) ? (string) $donnees['subject'] : '' ), 0, 90 ),
				'erreur' => mb_substr( wp_strip_all_tags( (string) $erreur ), 0, 160 ),
			)
		);
		update_option( self::OPTION_MAILS, array_slice( $tous, 0, self::MAX_MAILS ), false );
	}

	/**
	 * E-mail parti.
	 *
	 * @param array $donnees Données.
	 */
	public static function mail_parti( $donnees ) {
		self::noter_mail( (array) $donnees, true );
	}

	/**
	 * E-mail refusé.
	 *
	 * @param WP_Error $erreur Erreur.
	 */
	public static function mail_echoue( $erreur ) {
		if ( ! is_wp_error( $erreur ) ) {
			return;
		}
		$donnees = $erreur->get_error_data();
		self::noter_mail( is_array( $donnees ) ? $donnees : array(), false, $erreur->get_error_message() );
	}

	/* ------------------------------------------------------------------ */
	/* Contrôles                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Date relative lisible.
	 *
	 * @param int $t Horodatage.
	 * @return string
	 */
	private static function il_y_a( $t ) {
		/* translators: %s : durée (3 minutes). */
		return sprintf( __( 'il y a %s', 'espace-traiteur' ), human_time_diff( (int) $t ) );
	}

	/**
	 * Tâches planifiées : prochaine échéance et dernier passage.
	 *
	 * @return array { statut, titre, detail }
	 */
	private static function controle_taches() {
		$prochaine = wp_next_scheduled( 'etr_rappels_horaires' );
		$dernier   = self::dernier( 'taches' );
		if ( ! $prochaine ) {
			return array( 'erreur', __( 'Tâches planifiées', 'espace-traiteur' ), __( 'La tâche horaire (rappels, relances) n’est pas planifiée. Désactivez puis réactivez l’extension.', 'espace-traiteur' ) );
		}
		$detail = array();
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$detail[] = __( 'Le planificateur de WordPress est désactivé (DISABLE_WP_CRON) : il faut une tâche cron du serveur qui appelle wp-cron.php chaque heure ou plus souvent.', 'espace-traiteur' );
		}
		$retard = time() - (int) $prochaine;
		if ( $dernier ) {
			/* translators: %s : durée. */
			$detail[] = sprintf( __( 'Dernier passage %s.', 'espace-traiteur' ), self::il_y_a( $dernier['t'] ) );
		} else {
			$detail[] = __( 'Aucun passage relevé depuis la mise à jour.', 'espace-traiteur' );
		}
		$statut = 'ok';
		if ( $retard > 2 * HOUR_IN_SECONDS || ( $dernier && time() - (int) $dernier['t'] > 3 * HOUR_IN_SECONDS ) || ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON && $retard > HOUR_IN_SECONDS ) ) {
			$statut   = 'erreur';
			$detail[] = __( 'Les tâches sont en retard : les rappels de 17 h, les relances et les alertes de stock peuvent partir trop tard. Le planificateur de WordPress ne tourne que quand le site est visité.', 'espace-traiteur' );
		} elseif ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$statut = 'attention';
		}
		return array( $statut, __( 'Tâches planifiées', 'espace-traiteur' ), implode( ' ', $detail ) );
	}

	/**
	 * E-mails : derniers envois.
	 *
	 * @return array
	 */
	private static function controle_mails() {
		$tous = get_option( self::OPTION_MAILS, array() );
		$tous = is_array( $tous ) ? $tous : array();
		if ( ! $tous ) {
			return array( 'info', __( 'E-mails', 'espace-traiteur' ), __( 'Aucun e-mail de l’extension relevé depuis la mise à jour.', 'espace-traiteur' ) );
		}
		$echecs = count( array_filter( $tous, function ( $m ) {
			return empty( $m['ok'] );
		} ) );
		$statut = ! $tous[0]['ok'] ? 'erreur' : ( $echecs ? 'attention' : 'ok' );
		/* translators: 1 : nombre d'envois relevés, 2 : nombre d'échecs. */
		$detail = sprintf( __( '%1$s derniers envois relevés, %2$s en échec.', 'espace-traiteur' ), number_format_i18n( count( $tous ) ), number_format_i18n( $echecs ) );
		if ( ! $tous[0]['ok'] ) {
			$detail .= ' ' . __( 'Le dernier a échoué : vérifiez l’envoi d’e-mails du site (extension SMTP).', 'espace-traiteur' );
		}
		return array( $statut, __( 'E-mails', 'espace-traiteur' ), $detail );
	}

	/**
	 * Notifications iPhone.
	 *
	 * @return array
	 */
	private static function controle_push() {
		if ( ! ETR_Push::disponible() ) {
			return array( 'erreur', __( 'Notifications iPhone', 'espace-traiteur' ), __( 'Le serveur ne peut pas chiffrer les notifications : l’extension PHP OpenSSL est absente ou trop ancienne.', 'espace-traiteur' ) );
		}
		$appareils = (int) count( get_users( array( 'meta_key' => ETR_Push::META, 'fields' => 'ID' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- quelques comptes.
		$dernier   = self::dernier( 'push' );
		/* translators: %s : nombre de personnes. */
		$detail = sprintf( _n( '%s personne a activé les notifications.', '%s personnes ont activé les notifications.', $appareils, 'espace-traiteur' ), number_format_i18n( $appareils ) );
		if ( $dernier ) {
			/* translators: 1 : durée, 2 : résultat. */
			$detail .= ' ' . sprintf( __( 'Dernier envoi %1$s : %2$s.', 'espace-traiteur' ), self::il_y_a( $dernier['t'] ), $dernier['ok'] ? __( 'réussi', 'espace-traiteur' ) : __( 'échec', 'espace-traiteur' ) . ( $dernier['info'] ? ' (' . $dernier['info'] . ')' : '' ) );
		}
		return array( $dernier && ! $dernier['ok'] ? 'attention' : 'ok', __( 'Notifications iPhone', 'espace-traiteur' ), $detail );
	}

	/**
	 * Paiement en ligne.
	 *
	 * @return array|null
	 */
	private static function controle_stripe() {
		if ( ! ETR_Modules::actif( 'stripe' ) ) {
			return null;
		}
		$p = ETR_Stripe::parametres();
		if ( ! ETR_Stripe::pret() ) {
			return array( 'attention', __( 'Paiement en ligne (Stripe)', 'espace-traiteur' ), __( 'La fonction est activée mais pas prête : clé secrète absente ou mode non configuré.', 'espace-traiteur' ) );
		}
		$detail = array();
		$statut = 'ok';
		if ( empty( $p['webhook'] ) ) {
			$statut   = 'attention';
			$detail[] = __( 'Secret du webhook absent : un paiement n’est confirmé que si le traiteur revient sur le site.', 'espace-traiteur' );
		}
		$dernier = self::dernier( 'stripe' );
		$detail[] = $dernier
			/* translators: %s : durée. */
			? sprintf( __( 'Dernier paiement confirmé %s.', 'espace-traiteur' ), self::il_y_a( $dernier['t'] ) )
			: __( 'Aucun paiement confirmé relevé depuis la mise à jour.', 'espace-traiteur' );
		$hook = self::dernier( 'webhook' );
		if ( ! empty( $p['webhook'] ) ) {
			$detail[] = $hook
				/* translators: %s : durée. */
				? sprintf( __( 'Dernier appel de Stripe reçu %s.', 'espace-traiteur' ), self::il_y_a( $hook['t'] ) )
				: __( 'Aucun appel de Stripe reçu pour l’instant.', 'espace-traiteur' );
		}
		return array( $statut, __( 'Paiement en ligne (Stripe)', 'espace-traiteur' ), implode( ' ', $detail ) );
	}

	/**
	 * Place prise par les photos et signatures privées.
	 *
	 * @return array
	 */
	private static function controle_fichiers() {
		$dossier = ETR_Fichiers::dossier();
		$octets  = 0;
		$nombre  = 0;
		if ( $dossier && is_dir( $dossier ) ) {
			foreach ( (array) glob( trailingslashit( $dossier ) . '*.*' ) as $fichier ) {
				if ( is_file( $fichier ) ) {
					$octets += (int) filesize( $fichier );
					++$nombre;
				}
			}
		}
		/* translators: 1 : nombre de fichiers, 2 : taille. */
		$detail = sprintf( __( '%1$s photos et signatures, %2$s.', 'espace-traiteur' ), number_format_i18n( $nombre ), size_format( $octets ) );
		$statut = $octets > 2 * GB_IN_BYTES ? 'attention' : 'ok';
		if ( 'attention' === $statut ) {
			$detail .= ' ' . __( 'Prévoyez de réduire la durée de conservation.', 'espace-traiteur' );
		}
		return array( $statut, __( 'Photos et signatures', 'espace-traiteur' ), $detail );
	}

	/**
	 * Tous les contrôles.
	 *
	 * @return array[] { statut, titre, détail }
	 */
	public static function controles() {
		$liste = array(
			self::controle_taches(),
			self::controle_mails(),
			self::controle_push(),
			self::controle_stripe(),
			self::controle_fichiers(),
		);
		return array_values( array_filter( $liste ) );
	}

	/**
	 * La page.
	 */
	public static function page() {
		if ( ! current_user_can( 'gerer_espace_traiteur' ) ) {
			wp_die( esc_html__( 'Accès refusé.', 'espace-traiteur' ), '', array( 'response' => 403 ) );
		}
		$libelles = array(
			'ok'        => __( 'En ordre', 'espace-traiteur' ),
			'attention' => __( 'À surveiller', 'espace-traiteur' ),
			'erreur'    => __( 'À corriger', 'espace-traiteur' ),
			'info'      => __( 'Information', 'espace-traiteur' ),
		);
		$couleurs = array(
			'ok'        => '#1a7f37',
			'attention' => '#b26a00',
			'erreur'    => '#b32d2e',
			'info'      => '#50575e',
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'Santé de l’extension', 'espace-traiteur' ) . '</h1>';
		echo '<p>' . esc_html__( 'Ce qui tourne en arrière-plan, sans que personne le voie : rappels, relances, e-mails, notifications, paiements.', 'espace-traiteur' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:900px"><tbody>';
		foreach ( self::controles() as $c ) {
			echo '<tr><th scope="row" style="width:220px">' . esc_html( $c[1] ) . '</th>';
			echo '<td style="width:130px"><strong style="color:' . esc_attr( $couleurs[ $c[0] ] ) . '">● ' . esc_html( $libelles[ $c[0] ] ) . '</strong></td>';
			echo '<td>' . esc_html( $c[2] ) . '</td></tr>';
		}
		echo '</tbody></table>';

		$mails = get_option( self::OPTION_MAILS, array() );
		if ( is_array( $mails ) && $mails ) {
			echo '<h2>' . esc_html__( 'Derniers e-mails de l’extension', 'espace-traiteur' ) . '</h2>';
			echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Quand', 'espace-traiteur' ) . '</th><th>' . esc_html__( 'À', 'espace-traiteur' ) . '</th><th>' . esc_html__( 'Objet', 'espace-traiteur' ) . '</th><th>' . esc_html__( 'Résultat', 'espace-traiteur' ) . '</th></tr></thead><tbody>';
			foreach ( $mails as $m ) {
				echo '<tr><td>' . esc_html( wp_date( 'j M H:i', (int) $m['t'] ) ) . '</td><td>' . esc_html( $m['a'] ) . '</td><td>' . esc_html( $m['objet'] ) . '</td><td>' . ( $m['ok'] ? '<span style="color:#1a7f37">' . esc_html__( 'Parti', 'espace-traiteur' ) . '</span>' : '<span style="color:#b32d2e">' . esc_html__( 'Échec', 'espace-traiteur' ) . ( $m['erreur'] ? ' : ' . esc_html( $m['erreur'] ) : '' ) . '</span>' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- valeurs échappées.
			}
			echo '</tbody></table>';
		}
		echo '<h2>' . esc_html__( 'Serveur', 'espace-traiteur' ) . '</h2><table class="widefat striped" style="max-width:900px"><tbody>';
		$infos = array(
			__( 'Version de l’extension', 'espace-traiteur' ) => ETR_VERSION,
			'PHP'       => PHP_VERSION,
			'WordPress' => get_bloginfo( 'version' ),
			'OpenSSL'   => extension_loaded( 'openssl' ) ? 'oui' : 'non',
			'GD'        => extension_loaded( 'gd' ) ? 'oui' : 'non',
			__( 'Mémoire PHP', 'espace-traiteur' ) => ini_get( 'memory_limit' ),
			__( 'Cache d’objets persistant', 'espace-traiteur' ) => wp_using_ext_object_cache() ? __( 'oui', 'espace-traiteur' ) : __( 'non', 'espace-traiteur' ),
		);
		foreach ( $infos as $nom => $valeur ) {
			echo '<tr><th scope="row" style="width:220px">' . esc_html( $nom ) . '</th><td>' . esc_html( (string) $valeur ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
