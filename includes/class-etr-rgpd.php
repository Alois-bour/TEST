<?php
/**
 * RGPD : export et effacement des données d'un traiteur (Outils › Exporter / Effacer les données
 * personnelles de WordPress), et durée de conservation des photos et signatures de livraison.
 *
 * Ce qui doit être conservé reste : factures (10 ans), contrats signés, commandes en cours. L'effacement
 * le dit explicitement à la personne qui traite la demande.
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Données personnelles.
 */
class ETR_RGPD {

	const OPTION_CONSERVATION = 'etr_conservation_photos'; // Mois ; 0 : pour toujours.

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'declarer_export' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'declarer_effacement' ) );
		add_action( 'etr_rappels_horaires', array( __CLASS__, 'purger_fichiers' ), 60 );
	}

	/**
	 * Déclare l'exportateur.
	 *
	 * @param array $exportateurs Exportateurs.
	 * @return array
	 */
	public static function declarer_export( $exportateurs ) {
		$exportateurs['espace-traiteur'] = array(
			'exporter_friendly_name' => __( 'Espace traiteur', 'espace-traiteur' ),
			'callback'               => array( __CLASS__, 'exporter' ),
		);
		return $exportateurs;
	}

	/**
	 * Déclare l'effaceur.
	 *
	 * @param array $effaceurs Effaceurs.
	 * @return array
	 */
	public static function declarer_effacement( $effaceurs ) {
		$effaceurs['espace-traiteur'] = array(
			'eraser_friendly_name' => __( 'Espace traiteur', 'espace-traiteur' ),
			'callback'             => array( __CLASS__, 'effacer' ),
		);
		return $effaceurs;
	}

	/**
	 * Demandes d'un compte.
	 *
	 * @param int $user_id Compte.
	 * @return int[]
	 */
	private static function demandes( $user_id ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'     => 'etr_demande',
					'post_status'   => 'any',
					'author'        => (int) $user_id,
					'numberposts'   => -1,
					'fields'        => 'ids',
					'no_found_rows' => true,
				)
			)
		);
	}

	/**
	 * Export des données d'un traiteur.
	 *
	 * @param string $adresse E-mail.
	 * @return array { data, done }
	 */
	public static function exporter( $adresse ) {
		$user    = get_user_by( 'email', $adresse );
		$donnees = array();
		if ( ! $user ) {
			return array( 'data' => array(), 'done' => true );
		}
		$profil = array(
			array( 'name' => __( 'Nom', 'espace-traiteur' ), 'value' => etr_nom( $user ) ),
			array( 'name' => __( 'E-mail', 'espace-traiteur' ), 'value' => $user->user_email ),
		);
		foreach ( array( 'etr_telephone' => __( 'Téléphone', 'espace-traiteur' ), 'etr_contact' => __( 'Contact', 'espace-traiteur' ) ) as $cle => $libelle ) {
			$valeur = (string) get_user_meta( $user->ID, $cle, true );
			if ( '' !== $valeur ) {
				$profil[] = array( 'name' => $libelle, 'value' => $valeur );
			}
		}
		$donnees[] = array(
			'group_id'    => 'etr-profil',
			'group_label' => __( 'Espace traiteur : profil', 'espace-traiteur' ),
			'item_id'     => 'etr-profil-' . $user->ID,
			'data'        => $profil,
		);
		foreach ( self::demandes( $user->ID ) as $id ) {
			$lignes = array(
				array( 'name' => __( 'Demande', 'espace-traiteur' ), 'value' => get_the_title( $id ) ),
				array( 'name' => __( 'Statut', 'espace-traiteur' ), 'value' => etr_get_statut( $id ) ),
				array( 'name' => __( 'Reçue le', 'espace-traiteur' ), 'value' => get_the_date( 'Y-m-d H:i', $id ) ),
			);
			foreach ( etr_champs_demande() as $cle => $champ ) {
				$valeur = (string) get_post_meta( $id, '_etr_' . $cle, true );
				if ( '' !== $valeur ) {
					$lignes[] = array( 'name' => $champ['label'], 'value' => $valeur );
				}
			}
			$articles = array();
			foreach ( etr_get_lignes( $id ) as $ligne ) {
				$articles[] = $ligne['quantite'] . ' × ' . $ligne['titre'];
			}
			if ( $articles ) {
				$lignes[] = array( 'name' => __( 'Matériel', 'espace-traiteur' ), 'value' => implode( ', ', $articles ) );
			}
			$donnees[] = array(
				'group_id'    => 'etr-demandes',
				'group_label' => __( 'Espace traiteur : demandes', 'espace-traiteur' ),
				'item_id'     => 'etr-demande-' . $id,
				'data'        => $lignes,
			);
		}
		return array( 'data' => $donnees, 'done' => true );
	}

	/**
	 * Demande à conserver malgré une demande d'effacement : obligation légale ou commande en cours.
	 *
	 * @param int $id Demande.
	 * @return string Raison, ou '' si elle peut être effacée.
	 */
	private static function raison_de_conserver( $id ) {
		if ( class_exists( 'ETR_Facture' ) && ETR_Facture::facture( $id ) ) {
			return __( 'facture à conserver 10 ans (obligation comptable)', 'espace-traiteur' );
		}
		if ( class_exists( 'ETR_Contrat' ) && ETR_Contrat::signe( $id ) ) {
			return __( 'contrat de location signé', 'espace-traiteur' );
		}
		if ( in_array( etr_get_statut( $id ), array( 'en_attente', 'validee', 'livree' ), true ) ) {
			return __( 'commande en cours', 'espace-traiteur' );
		}
		return '';
	}

	/**
	 * Supprime les photos et signatures d'une demande.
	 *
	 * @param int $id Demande.
	 * @return int Nombre de fichiers supprimés.
	 */
	private static function supprimer_fichiers( $id ) {
		$dossier = ETR_Fichiers::dossier();
		$n       = 0;
		if ( ! $dossier ) {
			return 0;
		}
		foreach ( (array) glob( trailingslashit( $dossier ) . (int) $id . '-*.*' ) as $fichier ) {
			if ( is_file( $fichier ) && ETR_Fichiers::demande( basename( $fichier ) ) === (int) $id ) {
				wp_delete_file( $fichier );
				++$n;
			}
		}
		return $n;
	}

	/**
	 * Effacement des données d'un traiteur.
	 *
	 * Les demandes sans obligation de conservation sont supprimées avec leurs photos et signatures ;
	 * les autres sont gardées et signalées. Les informations du profil sont effacées. Le compte lui-même
	 * n'est pas supprimé (à faire depuis Utilisateurs, après vérification).
	 *
	 * @param string $adresse E-mail.
	 * @return array { items_removed, items_retained, messages, done }
	 */
	public static function effacer( $adresse ) {
		$resultat = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
		$user = get_user_by( 'email', $adresse );
		if ( ! $user ) {
			return $resultat;
		}
		foreach ( self::demandes( $user->ID ) as $id ) {
			$raison = self::raison_de_conserver( $id );
			if ( $raison ) {
				$resultat['items_retained'] = true;
				/* translators: 1 : titre, 2 : raison. */
				$resultat['messages'][] = sprintf( __( 'Demande « %1$s » conservée : %2$s.', 'espace-traiteur' ), get_the_title( $id ), $raison );
				continue;
			}
			self::supprimer_fichiers( $id );
			wp_delete_post( $id, true );
			$resultat['items_removed'] = true;
		}
		foreach ( array( 'etr_telephone', 'etr_contact', 'etr_societe', ETR_Push::META, ETR_Push::META_SANS, ETR_Push::META_SANS_TR, ETR_Push::META_BOITE, ETR_Push::META_VU, ETR_Cles_Acces::META ) as $cle ) {
			if ( metadata_exists( 'user', $user->ID, $cle ) ) {
				delete_user_meta( $user->ID, $cle );
				$resultat['items_removed'] = true;
			}
		}
		return $resultat;
	}

	/* ------------------------------------------------------------------ */
	/* Conservation des photos et signatures                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Durée de conservation choisie (mois ; 0 : pour toujours).
	 *
	 * @return int
	 */
	public static function mois_conservation() {
		return max( 0, (int) get_option( self::OPTION_CONSERVATION, 0 ) );
	}

	/**
	 * Supprime les photos et signatures plus anciennes que la durée choisie (une fois par jour, avec
	 * les tâches planifiées). Sont gardés : commandes en cours, signature du contrat de location.
	 */
	public static function purger_fichiers() {
		$mois = self::mois_conservation();
		if ( ! $mois || get_option( 'etr_purge_fichiers' ) === current_time( 'Y-m-d' ) ) {
			return;
		}
		update_option( 'etr_purge_fichiers', current_time( 'Y-m-d' ), false );
		$dossier = ETR_Fichiers::dossier();
		if ( ! $dossier ) {
			return;
		}
		$limite  = time() - $mois * 30 * DAY_IN_SECONDS;
		$retires = array();
		foreach ( (array) glob( trailingslashit( $dossier ) . '*.*' ) as $fichier ) {
			$nom = basename( $fichier );
			$id  = ETR_Fichiers::demande( $nom );
			if ( ! $id || ! is_file( $fichier ) || filemtime( $fichier ) > $limite ) {
				continue;
			}
			if ( 'etr_demande' === get_post_type( $id ) ) {
				if ( in_array( etr_get_statut( $id ), array( 'en_attente', 'validee', 'livree' ), true ) ) {
					continue;
				}
				$contrat = class_exists( 'ETR_Contrat' ) ? ETR_Contrat::signe( $id ) : array();
				if ( ! empty( $contrat['signature'] ) && $contrat['signature'] === $nom ) {
					continue; // Preuve du contrat signé.
				}
			}
			wp_delete_file( $fichier );
			$retires[ $id ] = isset( $retires[ $id ] ) ? $retires[ $id ] + 1 : 1;
		}
		foreach ( $retires as $id => $n ) {
			if ( 'etr_demande' === get_post_type( $id ) ) {
				/* translators: 1 : nombre de fichiers, 2 : mois. */
				ETR_Historique::ajouter( $id, 'fichiers', sprintf( _n( '%1$s photo ou signature supprimée (conservation de %2$s mois)', '%1$s photos ou signatures supprimées (conservation de %2$s mois)', $n, 'espace-traiteur' ), number_format_i18n( $n ), number_format_i18n( $mois ) ), 0 );
			}
		}
	}
}
