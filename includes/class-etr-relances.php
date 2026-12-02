<?php
/**
 * Relances automatiques (fonction « relances ») : chaque jour, rappels au traiteur pour un
 * devis sans réponse, un contrat non signé, un acompte non reçu avant la livraison ou une
 * facture impayée après l'échéance ; délais, intervalle et nombre de rappels réglables.
 * Le bureau est prévenu d'une reprise en retard.
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Relances.
 */
class ETR_Relances {

	const OPTION      = 'etr_relances';
	const OPTION_JOUR = 'etr_relances_jour';
	const META        = '_etr_relances';
	const META_PAUSE  = '_etr_relances_pause';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'etr_rappels_horaires', array( __CLASS__, 'quotidien' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'reglages' ) );
		add_action( 'etr_fonctions_reglages', array( __CLASS__, 'champs_reglages' ) );
		add_action( 'etr_gestion_fiche_argent', array( __CLASS__, 'panneau' ), 60 );
		add_action( 'etr_gestion_action', array( __CLASS__, 'action' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Réglages                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Réglages par défaut (en jours, sauf « max »).
	 *
	 * @return array
	 */
	public static function defauts() {
		return array(
			'devis'      => 3,  // Après l'envoi du devis.
			'contrat'    => 2,  // Après que le contrat est à signer.
			'acompte'    => 10, // Avant la livraison.
			'facture'    => 1,  // Après l'échéance de la facture.
			'intervalle' => 4,  // Entre deux rappels.
			'max'        => 3,  // Rappels au plus, par sujet.
		);
	}

	/**
	 * Réglages enregistrés.
	 *
	 * @return array
	 */
	public static function parametres() {
		$p = get_option( self::OPTION, array() );
		$p = is_array( $p ) ? $p : array();
		$r = array();
		foreach ( self::defauts() as $cle => $defaut ) {
			$r[ $cle ] = isset( $p[ $cle ] ) ? (int) $p[ $cle ] : $defaut;
		}
		return $r;
	}

	/**
	 * Déclare l'option (page Fonctions).
	 */
	public static function reglages() {
		register_setting(
			'etr_modules',
			self::OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => function ( $s ) {
					$p = self::parametres();
					if ( ! is_array( $s ) ) {
						return $p;
					}
					$bornes = array(
						'devis'      => array( 1, 60 ),
						'contrat'    => array( 1, 60 ),
						'acompte'    => array( 1, 60 ),
						'facture'    => array( 0, 60 ),
						'intervalle' => array( 1, 30 ),
						'max'        => array( 1, 10 ),
					);
					foreach ( $bornes as $cle => $b ) {
						if ( isset( $s[ $cle ] ) && '' !== $s[ $cle ] ) {
							$p[ $cle ] = min( $b[1], max( $b[0], absint( $s[ $cle ] ) ) );
						}
					}
					return $p;
				},
			)
		);
	}

	/**
	 * Champs sous la fonction « Relances automatiques ».
	 *
	 * @param string $cle Fonction.
	 */
	public static function champs_reglages( $cle ) {
		if ( 'relances' !== $cle ) {
			return;
		}
		$p      = self::parametres();
		$nombre = function ( $champ, $avant, $apres, $min = 1, $max = 60 ) use ( $p ) {
			echo '<p><label>' . esc_html( $avant ) . ' <input type="number" min="' . (int) $min . '" max="' . (int) $max . '" class="small-text" name="' . esc_attr( self::OPTION . '[' . $champ . ']' ) . '" value="' . (int) $p[ $champ ] . '"> ' . esc_html( $apres ) . '</label></p>';
		};
		echo '<fieldset style="margin-top:8px">';
		$nombre( 'devis', __( 'Devis sans réponse : premier rappel', 'espace-traiteur' ), __( 'jours après l’envoi', 'espace-traiteur' ) );
		$nombre( 'contrat', __( 'Contrat non signé : premier rappel', 'espace-traiteur' ), __( 'jours après qu’il est à signer', 'espace-traiteur' ) );
		$nombre( 'acompte', __( 'Acompte non reçu : premier rappel', 'espace-traiteur' ), __( 'jours avant la livraison', 'espace-traiteur' ) );
		$nombre( 'facture', __( 'Facture impayée : premier rappel', 'espace-traiteur' ), __( 'jours après l’échéance', 'espace-traiteur' ), 0 );
		$nombre( 'intervalle', __( 'Puis un rappel tous les', 'espace-traiteur' ), __( 'jours', 'espace-traiteur' ), 1, 30 );
		$nombre( 'max', __( 'Au plus', 'espace-traiteur' ), __( 'rappels par sujet', 'espace-traiteur' ), 1, 10 );
		echo '<p class="description">' . esc_html__( 'Les rappels partent par e-mail au traiteur (et en notification sur son iPhone si elle est activée), chaque jour à partir de 9 h. Le bureau peut relancer à la main ou mettre une demande en pause depuis l’onglet Finances.', 'espace-traiteur' ) . '</p>';
		echo '</fieldset>';
	}

	/* ------------------------------------------------------------------ */
	/* Sujets de relance                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Libellés des sujets.
	 *
	 * @return array
	 */
	public static function sujets() {
		return array(
			'devis'   => __( 'Devis à accepter', 'espace-traiteur' ),
			'contrat' => __( 'Contrat à signer', 'espace-traiteur' ),
			'acompte' => __( 'Acompte à régler', 'espace-traiteur' ),
			'facture' => __( 'Facture à régler', 'espace-traiteur' ),
		);
	}

	/**
	 * Sujets en attente du traiteur sur une demande, avec la date du premier rappel.
	 *
	 * « cle » identifie la situation : un nouveau devis, un autre contrat, une autre facture
	 * ou un autre montant d'acompte remet le compteur de rappels à zéro.
	 *
	 * @param int $id Demande.
	 * @return array sujet => { cle, debut (horodatage du premier rappel), texte }
	 */
	public static function en_attente( $id ) {
		$p      = self::parametres();
		$statut = etr_get_statut( $id );
		$suivi  = self::suivi( $id );
		$out    = array();
		$titre  = get_the_title( $id );

		// Devis envoyé, pas encore accepté.
		if ( ETR_Modules::actif( 'devis' ) && ETR_Devis::acceptable( $id ) ) {
			$d            = ETR_Devis::devis( $id );
			$out['devis'] = array(
				'cle'   => 'devis:' . (int) $d['envoye'],
				'debut' => (int) $d['envoye'] + $p['devis'] * DAY_IN_SECONDS,
				/* translators: 1 : événement, 2 : montant, 3 : date. */
				'texte' => sprintf( __( 'Le devis de « %1$s » (%2$s) attend votre accord. Il est valable jusqu’au %3$s ; vous pouvez l’accepter en ligne depuis votre espace.', 'espace-traiteur' ), $titre, ETR_Devis::prix( $d['total'] ), etr_format_date( $d['valable'] ) ),
			);
		}

		// Contrat à signer (ou à signer de nouveau).
		if ( class_exists( 'ETR_Contrat' ) && in_array( ETR_Contrat::etat( $id ), array( 'a_signer', 'a_resigner' ), true ) ) {
			$cle            = 'contrat:' . ETR_Contrat::etat( $id );
			$depuis         = isset( $suivi['contrat']['cle'], $suivi['contrat']['depuis'] ) && $suivi['contrat']['cle'] === $cle ? (int) $suivi['contrat']['depuis'] : time();
			$out['contrat'] = array(
				'cle'    => $cle,
				'depuis' => $depuis, // Première fois vu à signer : point de départ du délai.
				'debut'  => $depuis + $p['contrat'] * DAY_IN_SECONDS,
				/* translators: %s : événement. */
				'texte'  => sprintf( __( 'Le contrat de location de « %s » attend votre signature. Vous pouvez le signer en ligne depuis votre espace, en quelques secondes.', 'espace-traiteur' ), $titre ),
			);
		}

		// Acompte demandé, non reçu, livraison à venir.
		list( $livraison ) = ETR_Operations::jours( $id );
		$a                 = ETR_Devis::acompte( $id );
		if ( ETR_Modules::actif( 'acompte' ) && 'validee' === $statut && null !== $a['acompte'] && $a['acompte'] > 0 && ! $a['acompte_recu'] && $livraison && $livraison >= current_time( 'Y-m-d' ) ) {
			$debut          = strtotime( $livraison . ' 00:00:00 ' . wp_timezone_string() ) - $p['acompte'] * DAY_IN_SECONDS;
			$out['acompte'] = array(
				'cle'   => 'acompte:' . $a['acompte'] . ':' . $livraison,
				'debut' => $debut,
				/* translators: 1 : montant, 2 : événement, 3 : date. */
				'texte' => sprintf( __( 'L’acompte de %1$s pour « %2$s » n’est pas encore reçu. La livraison est prévue le %3$s : merci de le régler avant.', 'espace-traiteur' ), ETR_Devis::prix( $a['acompte'] ), $titre, etr_format_date( $livraison ) ),
			);
		}

		// Facture impayée.
		if ( ETR_Modules::actif( 'facture' ) ) {
			$f = ETR_Facture::facture( $id );
			if ( $f && empty( $f['payee'] ) ) {
				$reste = ETR_Facture::reglements( $id, $f )['reste'];
				if ( $reste > 0 ) {
					$out['facture'] = array(
						'cle'   => 'facture:' . $f['numero'],
						'debut' => strtotime( $f['echeance'] . ' 00:00:00 ' . wp_timezone_string() ) + $p['facture'] * DAY_IN_SECONDS,
						/* translators: 1 : numéro, 2 : événement, 3 : montant, 4 : date. */
						'texte' => sprintf( __( 'La facture %1$s pour « %2$s » n’est pas encore réglée : reste %3$s à payer (échéance du %4$s). Si le paiement est déjà parti, merci de ne pas tenir compte de ce message.', 'espace-traiteur' ), $f['numero'], $titre, ETR_Devis::prix( $reste ), etr_format_date( $f['echeance'] ) ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Suivi des rappels d'une demande.
	 *
	 * @param int $id Demande.
	 * @return array sujet => { cle, n, derniere, depuis }
	 */
	public static function suivi( $id ) {
		$s = get_post_meta( $id, self::META, true );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Où en est un sujet : rappels déjà envoyés et prochain rappel.
	 *
	 * @param array $sujet Sujet (en_attente()).
	 * @param array $suivi Suivi de ce sujet.
	 * @return array { n, derniere, prochain (horodatage, 0 si plus de rappel) }
	 */
	public static function etat( $sujet, $suivi ) {
		$p        = self::parametres();
		$meme     = isset( $suivi['cle'] ) && $suivi['cle'] === $sujet['cle'];
		$n        = $meme && isset( $suivi['n'] ) ? (int) $suivi['n'] : 0;
		$derniere = $meme && isset( $suivi['derniere'] ) ? (int) $suivi['derniere'] : 0;
		if ( $n >= $p['max'] ) {
			$prochain = 0;
		} elseif ( $derniere ) {
			$prochain = max( $sujet['debut'], $derniere + $p['intervalle'] * DAY_IN_SECONDS );
		} else {
			$prochain = $sujet['debut'];
		}
		return array(
			'n'        => $n,
			'derniere' => $derniere,
			'prochain' => $prochain,
		);
	}

	/**
	 * Envoie un rappel au traiteur et le note.
	 *
	 * @param int    $id      Demande.
	 * @param string $sujet   Sujet.
	 * @param array  $donnees Sujet (en_attente()).
	 * @param bool   $main    Relance à la main par le bureau.
	 */
	private static function envoyer( $id, $sujet, $donnees, $main = false ) {
		$suivi = self::suivi( $id );
		$etat  = self::etat( $donnees, isset( $suivi[ $sujet ] ) ? $suivi[ $sujet ] : array() );
		$noms  = self::sujets();
		/* translators: %s : sujet (Devis à accepter…). */
		$lien = 'facture' !== $sujet && ETR_Confirmation::a_confirmer( $id ) ? ETR_Confirmation::url( $id ) : '';
		ETR_Traiteur_Direct::prevenir( $id, sprintf( __( 'Rappel : %s', 'espace-traiteur' ), mb_strtolower( $noms[ $sujet ] ) ), $donnees['texte'], true, $lien, 'rappel' );
		$suivi[ $sujet ] = array(
			'cle'      => $donnees['cle'],
			'n'        => $etat['n'] + 1,
			'derniere' => time(),
			'depuis'   => isset( $donnees['depuis'] ) ? $donnees['depuis'] : 0,
		);
		update_post_meta( $id, self::META, $suivi );
		/* translators: 1 : sujet, 2 : numéro du rappel. */
		$texte = sprintf( __( 'Rappel envoyé au traiteur : %1$s (rappel n° %2$d)', 'espace-traiteur' ), mb_strtolower( $noms[ $sujet ] ), $etat['n'] + 1 );
		ETR_Historique::ajouter( $id, 'relance', $main ? $texte . ' · ' . __( 'à la main', 'espace-traiteur' ) : $texte, $main ? null : 0 );
	}

	/* ------------------------------------------------------------------ */
	/* Passage quotidien                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Relances du jour (à partir de 9 h, une fois par jour).
	 *
	 * @param bool $forcer Ignorer l'heure et le passage du jour (tests, WP-CLI).
	 * @return int Rappels envoyés.
	 */
	public static function quotidien( $forcer = false ) {
		if ( ! ETR_Modules::actif( 'relances' ) ) {
			return 0;
		}
		$maintenant = current_datetime();
		$jour       = $maintenant->format( 'Y-m-d' );
		if ( true !== $forcer && ( (int) $maintenant->format( 'G' ) < 9 || get_option( self::OPTION_JOUR ) === $jour ) ) {
			return 0;
		}
		update_option( self::OPTION_JOUR, $jour, false );

		$ids = get_posts(
			array(
				'post_type'     => 'etr_demande',
				'post_status'   => 'publish',
				'numberposts'   => -1,
				'fields'        => 'ids',
				'no_found_rows' => true,
				'meta_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- demandes en cours.
					array(
						'key'     => '_etr_statut',
						'value'   => array( 'en_attente', 'validee', 'livree', 'cloturee' ),
						'compare' => 'IN',
					),
				),
			)
		);
		$envoyes = 0;
		foreach ( $ids as $id ) {
			$envoyes += self::demande( $id );
			self::alertes_bureau( $id, $jour );
		}
		return $envoyes;
	}

	/**
	 * Rappels dus pour une demande.
	 *
	 * @param int $id Demande.
	 * @return int Rappels envoyés.
	 */
	public static function demande( $id ) {
		$sujets = self::en_attente( $id );
		$suivi  = self::suivi( $id );
		// Sujets réglés : on oublie leur suivi. Contrat à signer : on retient depuis quand.
		$garde = array_intersect_key( $suivi, $sujets );
		if ( isset( $sujets['contrat'] ) && ( ! isset( $garde['contrat']['cle'] ) || $garde['contrat']['cle'] !== $sujets['contrat']['cle'] ) ) {
			$garde['contrat'] = array(
				'cle'      => $sujets['contrat']['cle'],
				'n'        => 0,
				'derniere' => 0,
				'depuis'   => $sujets['contrat']['depuis'],
			);
		}
		if ( $garde !== $suivi ) {
			update_post_meta( $id, self::META, $garde );
		}
		if ( get_post_meta( $id, self::META_PAUSE, true ) ) {
			return 0;
		}
		$envoyes = 0;
		foreach ( $sujets as $sujet => $donnees ) {
			$etat = self::etat( $donnees, isset( $garde[ $sujet ] ) ? $garde[ $sujet ] : array() );
			if ( $etat['prochain'] && $etat['prochain'] <= time() ) {
				self::envoyer( $id, $sujet, $donnees );
				++$envoyes;
			}
		}
		return $envoyes;
	}

	/**
	 * Alertes au bureau : reprise en retard (une fois par date prévue), acompte toujours pas
	 * reçu à 7 jours de la livraison (une fois par date de livraison).
	 *
	 * @param int    $id   Demande.
	 * @param string $jour Aujourd'hui (Y-m-d).
	 */
	private static function alertes_bureau( $id, $jour ) {
		list( $livraison, $reprise ) = ETR_Operations::jours( $id );
		$a                           = ETR_Devis::acompte( $id );
		$dans_7                      = wp_date( 'Y-m-d', strtotime( $jour . ' 12:00:00 ' . wp_timezone_string() ) + 7 * DAY_IN_SECONDS );
		if ( ETR_Modules::actif( 'acompte' ) && 'validee' === etr_get_statut( $id ) && null !== $a['acompte'] && ! $a['acompte_recu'] && $livraison && $livraison <= $dans_7 && $livraison >= $jour && get_post_meta( $id, '_etr_relance_acompte', true ) !== $livraison ) {
			/* translators: 1 : événement, 2 : montant, 3 : date. */
			ETR_Push::notifier( 'bureau', __( 'Acompte non reçu', 'espace-traiteur' ), sprintf( __( '%1$s · %2$s · livraison le %3$s', 'espace-traiteur' ), get_the_title( $id ), ETR_Devis::prix( $a['acompte'] ), etr_format_date( $livraison ) ), $id, '', 'relance' );
			update_post_meta( $id, '_etr_relance_acompte', $livraison );
		}
		if ( 'livree' === etr_get_statut( $id ) && $reprise && $reprise < $jour && ! ETR_Operations::reprise( $id ) && get_post_meta( $id, '_etr_relance_reprise', true ) !== $reprise ) {
			/* translators: 1 : événement, 2 : date. */
			ETR_Push::notifier( 'bureau', __( 'Reprise en retard', 'espace-traiteur' ), sprintf( __( '%1$s · prévue le %2$s', 'espace-traiteur' ), get_the_title( $id ), etr_format_date( $reprise ) ), $id, '', 'relance' );
			update_post_meta( $id, '_etr_relance_reprise', $reprise );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Onglet Finances (bureau)                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Panneau « Rappels au traiteur ».
	 *
	 * @param int $id Demande.
	 */
	public static function panneau( $id ) {
		if ( ! ETR_Modules::actif( 'relances' ) || ! ETR_Equipe::bureau() || ! etr_demande_en_cours( $id ) ) {
			return; // Refusée, annulée, clôturée : plus de rappel à gérer.
		}
		$sujets = self::en_attente( $id );
		$suivi  = self::suivi( $id );
		$pause  = (bool) get_post_meta( $id, self::META_PAUSE, true );
		$noms   = self::sujets();
		$url    = ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id, 'onglet' => 'argent' ) );
		$bouton = function ( $quoi, $libelle, $classe = 'etr-btn etr-btn--discret' ) use ( $id, $url ) {
			return '<form method="post" action="' . esc_url( $url ) . '" class="etr-relances__form">' . wp_nonce_field( 'etr_relance_' . $id, 'etr_nonce', true, false ) . '<input type="hidden" name="etr_gestion_action" value="relance"><input type="hidden" name="demande_id" value="' . (int) $id . '"><input type="hidden" name="quoi" value="' . esc_attr( $quoi ) . '"><button type="submit" class="' . esc_attr( $classe ) . '">' . esc_html( $libelle ) . '</button></form>';
		};

		ETR_Fiche::titre_finances( ETR_Fiche::numero( 5 ), __( 'Rappels au traiteur', 'espace-traiteur' ), __( 'Envoyés tout seuls par e-mail tant qu’il reste quelque chose à faire de son côté.', 'espace-traiteur' ) );
		echo '<section class="etr-panneau etr-relances">';
		if ( ! $sujets ) {
			echo '<p class="etr-muted">' . esc_html__( 'Rien à rappeler au traiteur pour le moment.', 'espace-traiteur' ) . '</p>';
		} else {
			echo '<ul class="etr-relances__liste">';
			foreach ( $sujets as $sujet => $donnees ) {
				$etat = self::etat( $donnees, isset( $suivi[ $sujet ] ) ? $suivi[ $sujet ] : array() );
				if ( $etat['n'] ) {
					/* translators: 1 : nombre, 2 : date. */
					$fait = sprintf( _n( '%1$s rappel envoyé, le dernier le %2$s', '%1$s rappels envoyés, le dernier le %2$s', $etat['n'], 'espace-traiteur' ), number_format_i18n( $etat['n'] ), wp_date( 'j F', $etat['derniere'] ) );
				} else {
					$fait = __( 'Aucun rappel envoyé', 'espace-traiteur' );
				}
				if ( $pause ) {
					$suite = __( 'en pause', 'espace-traiteur' );
				} elseif ( ! $etat['prochain'] ) {
					$suite = __( 'plus de rappel automatique (maximum atteint)', 'espace-traiteur' );
				} elseif ( $etat['prochain'] <= time() ) {
					$suite = __( 'prochain rappel au prochain passage (chaque jour à 9 h)', 'espace-traiteur' );
				} else {
					/* translators: %s : date. */
					$suite = sprintf( __( 'prochain rappel le %s', 'espace-traiteur' ), wp_date( 'j F', $etat['prochain'] ) );
				}
				echo '<li class="etr-relances__sujet"><div><strong>' . esc_html( $noms[ $sujet ] ) . '</strong><small>' . esc_html( $fait . ' · ' . $suite ) . '</small></div>';
				echo $bouton( $sujet, __( 'Relancer maintenant', 'espace-traiteur' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans $bouton.
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '<div class="etr-relances__pause">';
		if ( $pause ) {
			echo '<p class="etr-notice">' . esc_html__( 'Rappels automatiques en pause pour cette demande.', 'espace-traiteur' ) . '</p>';
			echo $bouton( 'reprendre', __( 'Reprendre les rappels', 'espace-traiteur' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		} else {
			echo $bouton( 'pause', __( 'Mettre les rappels en pause pour cette demande', 'espace-traiteur' ), 'etr-lien etr-relances__lien' ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div></section>';
	}

	/**
	 * Relancer maintenant, pause, reprise (bureau).
	 *
	 * @param string $action Action.
	 */
	public static function action( $action ) {
		if ( 'relance' !== $action || ! ETR_Modules::actif( 'relances' ) ) {
			return;
		}
		$id = isset( $_POST['demande_id'] ) ? absint( $_POST['demande_id'] ) : 0;
		check_admin_referer( 'etr_relance_' . $id, 'etr_nonce' );
		if ( ! $id || ! ETR_Equipe::bureau() || ! ETR_Gestion::demande_visible( $id ) ) {
			wp_die( esc_html__( 'Demande introuvable.', 'espace-traiteur' ), '', array( 'response' => 403 ) );
		}
		if ( ! etr_demande_en_cours( $id ) ) {
			wp_die( esc_html__( 'Cette demande est terminée : il n’y a plus de rappel à gérer.', 'espace-traiteur' ), '', array( 'response' => 409, 'back_link' => true ) );
		}
		$quoi = isset( $_POST['quoi'] ) ? sanitize_key( wp_unslash( $_POST['quoi'] ) ) : '';
		$msg  = 'fait';
		if ( 'pause' === $quoi ) {
			update_post_meta( $id, self::META_PAUSE, 1 );
			ETR_Historique::ajouter( $id, 'relance', __( 'Rappels automatiques mis en pause', 'espace-traiteur' ) );
		} elseif ( 'reprendre' === $quoi ) {
			delete_post_meta( $id, self::META_PAUSE );
			ETR_Historique::ajouter( $id, 'relance', __( 'Rappels automatiques repris', 'espace-traiteur' ) );
		} else {
			$sujets = self::en_attente( $id );
			if ( ! isset( $sujets[ $quoi ] ) ) {
				$msg = 'relance_inutile';
			} else {
				self::envoyer( $id, $quoi, $sujets[ $quoi ], true );
				$msg = 'relance';
			}
		}
		wp_safe_redirect( ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id, 'onglet' => 'argent', 'etr_msg' => $msg ) ) );
		exit;
	}
}
