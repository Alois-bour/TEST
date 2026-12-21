<?php
/**
 * Annulation d'une commande avec acompte ou caution déjà reçus : que devient l'argent ?
 *
 * Quand une demande est annulée après réception d'un acompte (ou d'une caution), le bureau est prévenu
 * et la fiche, l'écran Finances et le tableau de bord signalent ce qui reste à régler :
 *   1. décider du sort de l'acompte : tout rembourser, tout conserver, ou retenir des frais d'annulation ;
 *   2. noter le remboursement quand il est fait ;
 *   3. rendre la caution (libérée sur Stripe si c'était une empreinte).
 * Le traiteur est prévenu de chaque décision et la retrouve sur sa demande. Tout est noté dans l'historique.
 * Nécessite la fonction « Acompte et caution ».
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Règlement d'une commande annulée.
 */
class ETR_Annulation {

	const META         = '_etr_annulation';
	const META_CAUTION = '_etr_annulation_caution';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'etr_statut_change', array( __CLASS__, 'statut_change' ), 20, 3 );
		add_action( 'etr_demande_annulee', array( __CLASS__, 'annulee_par_le_traiteur' ), 20 );
		add_action( 'etr_gestion_fiche_argent_haut', array( __CLASS__, 'panneau' ), 5 ); // En haut de Finances : l'essentiel d'une commande annulée.
		add_action( 'etr_gestion_action', array( __CLASS__, 'action' ) );
		add_action( 'etr_traiteur_demande_fin', array( __CLASS__, 'panneau_traiteur' ), 6 );
	}

	/**
	 * La fonction est-elle disponible ?
	 *
	 * @return bool
	 */
	public static function actif() {
		return ETR_Modules::actif( 'acompte' );
	}

	/**
	 * Ce qui a été reçu, et la décision éventuelle.
	 *
	 * @param int $id Demande.
	 * @return array { acompte : montant reçu, caution : montant détenu, decision : array|null }
	 */
	public static function situation( $id ) {
		$a        = ETR_Devis::acompte( $id );
		$decision = get_post_meta( $id, self::META, true );
		return array(
			'acompte'  => ( ! empty( $a['acompte_recu'] ) && (float) $a['acompte'] > 0 ) ? (float) $a['acompte'] : 0.0,
			'caution'  => ( ! empty( $a['caution_recue'] ) && empty( $a['caution_rendue'] ) && (float) $a['caution'] > 0 ) ? (float) $a['caution'] : 0.0,
			'decision' => is_array( $decision ) ? $decision : null,
		);
	}

	/**
	 * L'argent de l'annulation a-t-il été réglé (décision prise, ou caution rendue à l'annulation) ?
	 * Une commande réglée ne se rouvre plus : l'acompte remboursé ou conservé ne doit pas être
	 * déduit une seconde fois d'une facture, ni la caution rendue comptée comme encore détenue.
	 *
	 * @param int $id Demande.
	 * @return bool
	 */
	public static function reglee( $id ) {
		return (bool) get_post_meta( $id, self::META, true ) || (bool) get_post_meta( $id, self::META_CAUTION, true );
	}

	/**
	 * Ce qui reste à régler sur une commande annulée.
	 *
	 * @param int $id Demande.
	 * @return array clé => montant (decision, remboursement, caution) ; vide : rien à faire.
	 */
	public static function a_traiter( $id ) {
		if ( ! self::actif() || 'annulee' !== etr_get_statut( $id ) ) {
			return array();
		}
		$s = self::situation( $id );
		$r = array();
		if ( $s['acompte'] > 0 && ! $s['decision'] ) {
			$r['decision'] = $s['acompte'];
		}
		if ( $s['decision'] && (float) $s['decision']['a_rembourser'] > 0 && empty( $s['decision']['rembourse_le'] ) ) {
			$r['remboursement'] = (float) $s['decision']['a_rembourser'];
		}
		if ( $s['caution'] > 0 ) {
			$r['caution'] = $s['caution'];
		}
		return $r;
	}

	/**
	 * Tâches du bureau pour la fiche et le tableau de bord : { clé, texte }.
	 *
	 * @param int $id Demande.
	 * @return array[]
	 */
	public static function taches( $id ) {
		$t = array();
		foreach ( self::a_traiter( $id ) as $cle => $montant ) {
			if ( 'decision' === $cle ) {
				/* translators: %s : montant. */
				$t[] = array( 'annulation', sprintf( __( 'Annulée : décider du sort de l’acompte de %s', 'espace-traiteur' ), ETR_Devis::prix( $montant ) ) );
			} elseif ( 'remboursement' === $cle ) {
				/* translators: %s : montant. */
				$t[] = array( 'annulation_remboursement', sprintf( __( 'Annulée : rembourser %s au traiteur', 'espace-traiteur' ), ETR_Devis::prix( $montant ) ) );
			} else {
				/* translators: %s : montant. */
				$t[] = array( 'annulation_caution', sprintf( __( 'Annulée : rendre la caution de %s', 'espace-traiteur' ), ETR_Devis::prix( $montant ) ) );
			}
		}
		return $t;
	}

	/* ------------------------------------------------------------------ */
	/* À l'annulation                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Changement de statut : une annulation avec de l'argent reçu prévient le bureau.
	 *
	 * @param int    $id      Demande.
	 * @param string $ancien  Ancien statut.
	 * @param string $nouveau Nouveau statut.
	 */
	public static function statut_change( $id, $ancien, $nouveau ) {
		if ( 'annulee' === $nouveau ) {
			self::prevenir_bureau( $id );
		}
	}

	/**
	 * Annulation par le traiteur (avant validation, mais un acompte a pu être reçu).
	 *
	 * @param int $id Demande.
	 */
	public static function annulee_par_le_traiteur( $id ) {
		self::prevenir_bureau( $id );
	}

	/**
	 * Historique et alerte du bureau, si de l'argent a été reçu.
	 *
	 * @param int $id Demande.
	 */
	private static function prevenir_bureau( $id ) {
		if ( ! self::actif() ) {
			return;
		}
		$s = self::situation( $id );
		if ( $s['acompte'] <= 0 && $s['caution'] <= 0 ) {
			return;
		}
		$morceaux = array();
		if ( $s['acompte'] > 0 ) {
			/* translators: %s : montant. */
			$morceaux[] = sprintf( __( 'acompte de %s reçu', 'espace-traiteur' ), ETR_Devis::prix( $s['acompte'] ) );
		}
		if ( $s['caution'] > 0 ) {
			/* translators: %s : montant. */
			$morceaux[] = sprintf( __( 'caution de %s détenue', 'espace-traiteur' ), ETR_Devis::prix( $s['caution'] ) );
		}
		$texte = implode( ' · ', $morceaux );
		/* translators: %s : ce qui a été reçu. */
		ETR_Historique::ajouter( $id, 'annulation', sprintf( __( 'Commande annulée avec de l’argent reçu (%s) : à régler', 'espace-traiteur' ), $texte ) );
		ETR_Push::notifier(
			'bureau',
			/* translators: %s : traiteur. */
			sprintf( __( 'Annulation à régler : %s', 'espace-traiteur' ), ETR_Operations::traiteur( $id ) ),
			get_the_title( $id ) . ' · ' . $texte,
			$id,
			ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id, 'onglet' => 'argent' ) ),
			'annulation'
		);
	}

	/* ------------------------------------------------------------------ */
	/* Fiche du bureau (Finances)                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Panneau « Annulation : acompte et caution ».
	 *
	 * @param int $id Demande.
	 */
	public static function panneau( $id ) {
		if ( ! self::actif() || 'annulee' !== etr_get_statut( $id ) ) {
			return;
		}
		$s = self::situation( $id );
		if ( $s['acompte'] <= 0 && $s['caution'] <= 0 && ! $s['decision'] ) {
			return;
		}
		$url = ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id, 'onglet' => 'argent' ) );
		$d   = $s['decision'];
		$a   = ETR_Devis::acompte( $id );
		echo '<section class="etr-panneau etr-annulation" id="etr-annulation"><h2 class="etr-panneau__titre">' . esc_html__( 'Annulation : acompte et caution', 'espace-traiteur' ) . '</h2>';

		// 1. Acompte.
		$acompte = $d ? (float) $d['acompte'] : $s['acompte'];
		if ( $acompte > 0 ) {
			/* translators: 1 : montant, 2 : date. */
			echo '<p>' . esc_html( sprintf( __( 'Acompte reçu : %1$s (le %2$s).', 'espace-traiteur' ), ETR_Devis::prix( $acompte ), $a['acompte_recu'] ? etr_format_date( $a['acompte_recu'] ) : '—' ) ) . '</p>';
		}
		if ( ! $d && $s['acompte'] > 0 ) {
			echo '<form method="post" action="' . esc_url( $url ) . '">';
			wp_nonce_field( 'etr_annulation_' . $id, 'etr_nonce' );
			echo '<input type="hidden" name="etr_gestion_action" value="annulation_decision"><input type="hidden" name="demande_id" value="' . (int) $id . '">';
			echo '<p class="etr-champ"><label for="etr-annulation-retenu">' . esc_html__( 'Frais d’annulation retenus (€)', 'espace-traiteur' ) . '</label><input type="text" inputmode="decimal" id="etr-annulation-retenu" name="retenu" value="0"></p>';
			/* translators: %s : montant de l'acompte. */
			echo '<p class="etr-muted">' . esc_html( sprintf( __( '0 = tout rembourser. %s = tout conserver. Entre les deux : le reste est remboursé.', 'espace-traiteur' ), number_format_i18n( $s['acompte'], 2 ) ) ) . '</p>';
			echo '<p class="etr-champ"><label for="etr-annulation-note">' . esc_html__( 'Précision pour le traiteur (facultatif)', 'espace-traiteur' ) . '</label><textarea id="etr-annulation-note" name="note" rows="2" maxlength="500"></textarea></p>';
			echo '<button type="submit" class="etr-btn">' . esc_html__( 'Enregistrer la décision', 'espace-traiteur' ) . '</button></form>';
		} elseif ( $d ) {
			/* translators: 1 : montant retenu, 2 : montant à rembourser. */
			echo '<p><strong>' . esc_html( sprintf( __( 'Décision : %1$s conservés, %2$s à rembourser.', 'espace-traiteur' ), ETR_Devis::prix( $d['retenu'] ), ETR_Devis::prix( $d['a_rembourser'] ) ) ) . '</strong>';
			echo ! empty( $d['note'] ) ? '<br><em>' . esc_html( $d['note'] ) . '</em>' : '';
			echo '</p>';
			if ( (float) $d['a_rembourser'] > 0 ) {
				if ( ! empty( $d['rembourse_le'] ) ) {
					/* translators: %s : date. */
					echo '<p class="etr-pastille-etat">' . esc_html( sprintf( __( 'Remboursé le %s', 'espace-traiteur' ), etr_format_date( $d['rembourse_le'] ) ) ) . '</p>';
				} else {
					echo '<form method="post" action="' . esc_url( $url ) . '">';
					wp_nonce_field( 'etr_annulation_' . $id, 'etr_nonce' );
					echo '<input type="hidden" name="etr_gestion_action" value="annulation_remboursement"><input type="hidden" name="demande_id" value="' . (int) $id . '">';
					echo '<p class="etr-champ"><label for="etr-annulation-date">' . esc_html__( 'Remboursement effectué le', 'espace-traiteur' ) . '</label><input type="date" id="etr-annulation-date" name="date" value="' . esc_attr( current_time( 'Y-m-d' ) ) . '"></p>';
					echo '<p class="etr-muted">' . esc_html__( 'Par virement ou depuis le tableau de bord Stripe, puis notez ici la date.', 'espace-traiteur' ) . '</p>';
					echo '<button type="submit" class="etr-btn">' . esc_html__( 'Noter le remboursement', 'espace-traiteur' ) . '</button></form>';
				}
			}
		}

		// 2. Caution.
		if ( $s['caution'] > 0 ) {
			/* translators: %s : montant. */
			echo '<p>' . esc_html( sprintf( __( 'Caution détenue : %s.', 'espace-traiteur' ), ETR_Devis::prix( $s['caution'] ) ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( $url ) . '" data-confirmer="' . esc_attr__( 'Rendre la caution au traiteur ? Une empreinte bancaire est libérée.', 'espace-traiteur' ) . '">';
			wp_nonce_field( 'etr_annulation_' . $id, 'etr_nonce' );
			echo '<input type="hidden" name="etr_gestion_action" value="annulation_caution"><input type="hidden" name="demande_id" value="' . (int) $id . '">';
			echo '<button type="submit" class="etr-btn">' . esc_html__( 'Rendre la caution', 'espace-traiteur' ) . '</button></form>';
		} elseif ( ! empty( $a['caution_rendue'] ) && (float) $a['caution'] > 0 ) {
			/* translators: %s : date. */
			echo '<p class="etr-pastille-etat">' . esc_html( sprintf( __( 'Caution rendue le %s', 'espace-traiteur' ), etr_format_date( $a['caution_rendue'] ) ) ) . '</p>';
		}
		echo '</section>';
	}

	/**
	 * Enregistre les formulaires du bureau.
	 *
	 * @param string $action Action.
	 */
	public static function action( $action ) {
		if ( ! in_array( $action, array( 'annulation_decision', 'annulation_remboursement', 'annulation_caution' ), true ) ) {
			return;
		}
		$id = isset( $_POST['demande_id'] ) ? absint( $_POST['demande_id'] ) : 0;
		check_admin_referer( 'etr_annulation_' . $id, 'etr_nonce' );
		if ( ! $id || ! ETR_Equipe::bureau() || ! ETR_Gestion::demande_visible( $id ) || ! self::actif() || 'annulee' !== etr_get_statut( $id ) ) {
			wp_die( esc_html__( 'Cette commande n’est pas annulée : rien à régler ici.', 'espace-traiteur' ), '', array( 'response' => 409, 'back_link' => true ) );
		}
		$retour = static function ( $msg ) use ( $id ) {
			wp_safe_redirect( ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id, 'onglet' => 'argent', 'etr_msg' => $msg ) ) );
			exit;
		};
		$saisie = array(
			'retenu' => isset( $_POST['retenu'] ) ? sanitize_text_field( wp_unslash( $_POST['retenu'] ) ) : '0',
			'note'   => isset( $_POST['note'] ) ? mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) ), 0, 500 ) : '',
			'date'   => isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '',
		);
		// Tout sous le verrou de la commande : deux personnes ne décident pas en même temps.
		$resultat = ETR_Operations::sous_verrou(
			$id,
			function () use ( $id, $action, $saisie ) {
				return self::appliquer( $id, $action, $saisie );
			}
		);
		if ( is_wp_error( $resultat ) ) {
			set_transient( 'etr_erreur_dates_' . get_current_user_id(), $resultat->get_error_message(), 60 );
			$retour( 'annulation_erreur' );
		}
		$retour( $resultat );
	}

	/**
	 * Applique une décision (sous le verrou de la commande).
	 *
	 * @param int    $id     Demande.
	 * @param string $action Action.
	 * @param array  $saisie { retenu, note, date }.
	 * @return string|WP_Error Message de confirmation.
	 */
	private static function appliquer( $id, $action, $saisie ) {
		// Le verrou a pu faire attendre : un collègue a peut-être rouvert la commande entre-temps.
		if ( ! self::actif() || 'annulee' !== etr_get_statut( $id ) ) {
			return new WP_Error( 'etr_annulation_statut', __( 'La commande n’est plus annulée : rechargez la page.', 'espace-traiteur' ) );
		}
		$s = self::situation( $id );
		if ( 'annulation_decision' === $action ) {
			if ( $s['decision'] || $s['acompte'] <= 0 ) {
				return 'annulation_deja'; // Déjà décidée par un collègue.
			}
			$brut   = trim( (string) $saisie['retenu'] );
			$retenu = '' === $brut ? 0.0 : etr_lire_nombre( $brut ); // Champ vide : rien retenu.
			if ( null === $retenu || preg_match( '/^\s*-/', $brut ) || $retenu > $s['acompte'] ) { // Illisible, négatif ou trop grand : jamais pris pour « tout rembourser ».
				$retenu = null;
			}
			if ( null === $retenu ) {
				/* translators: %s : montant de l'acompte. */
				return new WP_Error( 'etr_retenu', sprintf( __( 'Le montant retenu doit être compris entre 0 et %s.', 'espace-traiteur' ), number_format_i18n( $s['acompte'], 2 ) ) );
			}
			$retenu   = round( (float) $retenu, 2 );
			$decision = array(
				'acompte'      => $s['acompte'],
				'retenu'       => $retenu,
				'a_rembourser' => round( $s['acompte'] - $retenu, 2 ),
				'note'         => $saisie['note'],
				'le'           => time(),
				'par'          => get_current_user_id(),
				'rembourse_le' => '',
			);
			update_post_meta( $id, self::META, $decision );
			/* translators: 1 : conservé, 2 : à rembourser. */
			ETR_Historique::ajouter( $id, 'annulation', sprintf( __( 'Annulation : acompte de %1$s, %2$s conservés, %3$s à rembourser', 'espace-traiteur' ), ETR_Devis::prix( $s['acompte'] ), ETR_Devis::prix( $retenu ), ETR_Devis::prix( $decision['a_rembourser'] ) ) );
			ETR_Traiteur_Direct::prevenir( $id, __( 'Votre commande est annulée : votre acompte', 'espace-traiteur' ), self::texte_traiteur( $id, $decision ) . ( '' !== $decision['note'] ? ' ' . $decision['note'] : '' ) );
			return 'annulation_decidee';
		}
		if ( 'annulation_remboursement' === $action ) {
			$d = $s['decision'];
			if ( ! $d || (float) $d['a_rembourser'] <= 0 || ! empty( $d['rembourse_le'] ) ) {
				return 'annulation_deja';
			}
			$date = etr_date_valide( $saisie['date'] ) ? $saisie['date'] : current_time( 'Y-m-d' );
			$d['rembourse_le'] = $date;
			update_post_meta( $id, self::META, $d );
			/* translators: 1 : montant, 2 : date. */
			ETR_Historique::ajouter( $id, 'annulation', sprintf( __( 'Annulation : remboursement de %1$s effectué le %2$s', 'espace-traiteur' ), ETR_Devis::prix( $d['a_rembourser'] ), etr_format_date( $date ) ) );
			/* translators: 1 : montant, 2 : date. */
			ETR_Traiteur_Direct::prevenir( $id, __( 'Votre remboursement a été effectué', 'espace-traiteur' ), sprintf( __( '%1$s : nous vous avons remboursé %2$s le %3$s.', 'espace-traiteur' ), get_the_title( $id ), ETR_Devis::prix( $d['a_rembourser'] ), etr_format_date( $date ) ) );
			return 'remboursement_note';
		}
		// Caution.
		if ( $s['caution'] <= 0 ) {
			return 'annulation_deja';
		}
		$stripe = class_exists( 'ETR_Stripe' ) ? ETR_Stripe::paiements( $id ) : array();
		if ( ! empty( $stripe['caution']['statut'] ) && in_array( $stripe['caution']['statut'], array( 'bloquee', 'enregistree' ), true ) ) {
			// Empreinte ou carte encore ouverte chez Stripe : on ne déclare rien rendu sans libération confirmée.
			if ( ! ETR_Modules::actif( 'stripe' ) ) {
				return new WP_Error( 'etr_caution', __( 'La caution est une empreinte bancaire Stripe encore ouverte : réactivez « Paiement en ligne (Stripe) » dans Fonctions pour la libérer, puis rendez-la.', 'espace-traiteur' ) );
			}
			$r = ETR_Stripe::liberer( $id );
			if ( is_wp_error( $r ) ) {
				return $r; // L'empreinte n'a pas pu être libérée : la caution reste à rendre.
			}
		}
		update_post_meta( $id, self::META_CAUTION, current_time( 'Y-m-d' ) ); // Règlement d'annulation fait : la commande ne se rouvre plus.
		$a                   = ETR_Devis::acompte( $id );
		$a['caution_rendue'] = current_time( 'Y-m-d' );
		update_post_meta( $id, ETR_Devis::META_ACOMPTE, $a );
		/* translators: %s : montant. */
		ETR_Historique::ajouter( $id, 'annulation', sprintf( __( 'Annulation : caution de %s rendue', 'espace-traiteur' ), ETR_Devis::prix( $s['caution'] ) ) );
		/* translators: 1 : événement, 2 : montant. */
		ETR_Traiteur_Direct::prevenir( $id, __( 'Votre caution est rendue', 'espace-traiteur' ), sprintf( __( '%1$s : votre caution de %2$s vous est rendue.', 'espace-traiteur' ), get_the_title( $id ), ETR_Devis::prix( $s['caution'] ) ) );
		return 'caution_rendue';
	}

	/**
	 * Ce que le traiteur lit de la décision.
	 *
	 * @param int   $id Demande.
	 * @param array $d  Décision.
	 * @return string
	 */
	public static function texte_traiteur( $id, $d ) {
		$titre = get_the_title( $id );
		if ( (float) $d['retenu'] <= 0 ) {
			/* translators: 1 : événement, 2 : montant. */
			$texte = sprintf( __( '%1$s : votre acompte de %2$s vous est intégralement remboursé.', 'espace-traiteur' ), $titre, ETR_Devis::prix( $d['acompte'] ) );
		} elseif ( (float) $d['a_rembourser'] <= 0 ) {
			/* translators: 1 : événement, 2 : montant. */
			$texte = sprintf( __( '%1$s : votre acompte de %2$s est conservé au titre des frais d’annulation.', 'espace-traiteur' ), $titre, ETR_Devis::prix( $d['acompte'] ) );
		} else {
			/* translators: 1 : événement, 2 : acompte, 3 : retenu, 4 : remboursé. */
			$texte = sprintf( __( '%1$s : sur votre acompte de %2$s, %3$s sont retenus au titre des frais d’annulation et %4$s vous sont remboursés.', 'espace-traiteur' ), $titre, ETR_Devis::prix( $d['acompte'] ), ETR_Devis::prix( $d['retenu'] ), ETR_Devis::prix( $d['a_rembourser'] ) );
		}
		return $texte;
	}

	/* ------------------------------------------------------------------ */
	/* Espace traiteur                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Ce que devient l'acompte, sur la demande annulée du traiteur.
	 *
	 * @param int $id Demande.
	 */
	public static function panneau_traiteur( $id ) {
		if ( ! self::actif() || 'annulee' !== etr_get_statut( $id ) || ! etr_peut_voir_demande( $id ) ) {
			return;
		}
		$d = self::situation( $id )['decision'];
		if ( ! $d ) {
			return;
		}
		echo '<section class="etr-panneau etr-annulation-traiteur"><h2 class="etr-panneau__titre">' . esc_html__( 'Votre acompte', 'espace-traiteur' ) . '</h2>';
		echo '<p>' . esc_html( self::texte_traiteur( $id, $d ) ) . '</p>';
		echo ! empty( $d['note'] ) ? '<p><em>' . esc_html( $d['note'] ) . '</em></p>' : '';
		if ( (float) $d['a_rembourser'] > 0 ) {
			echo '<p class="etr-muted">' . esc_html( ! empty( $d['rembourse_le'] ) ? sprintf( /* translators: %s : date. */ __( 'Remboursement effectué le %s.', 'espace-traiteur' ), etr_format_date( $d['rembourse_le'] ) ) : __( 'Remboursement en cours : nous vous prévenons dès qu’il est fait.', 'espace-traiteur' ) ) . '</p>';
		}
		echo '</section>';
	}
}
