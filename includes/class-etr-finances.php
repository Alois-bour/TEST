<?php
/**
 * Écran « Finances » du bureau : la vue d'ensemble de l'argent.
 *
 * Chiffre et encaissements du mois, puis ce qui reste à faire rentrer ou à rendre :
 * factures impayées, acomptes attendus, cautions encore détenues, devis en attente d'accord.
 * Visible quand une fonction d'argent est activée (devis, acompte, facture).
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tableau de bord financier.
 */
class ETR_Finances {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'etr_gestion_vues', array( __CLASS__, 'vues' ) );
		add_action( 'etr_gestion_vue_finances', array( __CLASS__, 'vue' ) );
	}

	/**
	 * Une fonction d'argent est-elle activée ?
	 *
	 * @return bool
	 */
	public static function disponible() {
		return ETR_Modules::actif( 'devis' ) || ETR_Modules::actif( 'acompte' ) || ETR_Modules::actif( 'facture' );
	}

	/**
	 * Onglet « Finances » (bureau), avant « Factures ».
	 *
	 * @param array $vues Vues.
	 * @return array
	 */
	public static function vues( $vues ) {
		if ( ! self::disponible() ) {
			return $vues;
		}
		$ajout  = array( 'finances' => array( __( 'Finances', 'espace-traiteur' ), 'finances' ) );
		$rang   = array_search( 'factures', array_keys( $vues ), true );
		return false === $rang ? $vues + $ajout : array_slice( $vues, 0, $rang, true ) + $ajout + array_slice( $vues, $rang, null, true );
	}

	/* ------------------------------------------------------------------ */
	/* Calculs                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Toutes les demandes qui comptent (ni refusées, ni annulées).
	 *
	 * @return int[]
	 */
	private static function demandes() {
		return get_posts(
			array(
				'post_type'     => 'etr_demande',
				'post_status'   => 'publish',
				'numberposts'   => -1,
				'fields'        => 'ids',
				'no_found_rows' => true,
				'meta_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- écran du bureau.
					array(
						'key'     => '_etr_statut',
						'value'   => array( 'en_attente', 'validee', 'livree', 'cloturee' ),
						'compare' => 'IN',
					),
				),
			)
		);
	}

	/**
	 * Tous les chiffres de l'écran.
	 *
	 * Chiffre d'un mois : factures établies ce mois-là ; sans la fonction « facture », prix des
	 * demandes livrées ce mois-là (estimation). Encaissé : acomptes reçus et factures payées ce
	 * mois-là (le reste payé, acompte et caution déduits).
	 *
	 * @param string $mois AAAA-MM.
	 * @return array
	 */
	public static function bilan( $mois ) {
		$factures = ETR_Modules::actif( 'facture' );
		$jour     = current_time( 'Y-m-d' );
		$mois_6   = array();
		for ( $i = 5; $i >= 0; $i-- ) {
			$mois_6[ wp_date( 'Y-m', strtotime( $mois . '-15 -' . $i . ' months' ) ) ] = 0.0;
		}
		$b = array(
			'chiffre'   => 0.0,
			'encaisse'  => 0.0,
			'mois'      => $mois_6,
			'impayees'  => array(),
			'acomptes'  => array(),
			'cautions'  => array(),
			'devis'     => array(),
			'estimation' => ! $factures,
		);
		foreach ( self::demandes() as $id ) {
			$statut = etr_get_statut( $id );
			$f      = $factures ? ETR_Facture::facture( $id ) : array();
			$a      = ETR_Devis::acompte( $id );
			list( $livraison, $reprise ) = ETR_Operations::jours( $id );

			// Chiffre par mois.
			if ( $f ) {
				$m = wp_date( 'Y-m', (int) $f['le'] );
				$v = (float) $f['ttc'];
			} elseif ( ! $factures && in_array( $statut, array( 'livree', 'cloturee' ), true ) && $livraison ) {
				$m = substr( $livraison, 0, 7 );
				$v = (float) etr_chiffrage( $id )['total'];
			} else {
				$m = '';
				$v = 0.0;
			}
			if ( isset( $b['mois'][ $m ] ) ) {
				$b['mois'][ $m ] += $v;
			}

			// Encaissé ce mois-ci.
			if ( ETR_Modules::actif( 'acompte' ) && $a['acompte'] && $a['acompte_recu'] && substr( $a['acompte_recu'], 0, 7 ) === $mois ) {
				$b['encaisse'] += (float) $a['acompte'];
			}
			if ( $f && ! empty( $f['payee'] ) && substr( $f['payee'], 0, 7 ) === $mois ) {
				$b['encaisse'] += ETR_Facture::reglements( $id, $f )['reste'];
			}

			// Factures impayées.
			if ( $f && empty( $f['payee'] ) ) {
				$reste = ETR_Facture::reglements( $id, $f )['reste'];
				if ( $reste > 0 ) {
					$b['impayees'][] = array(
						'id'       => $id,
						'numero'   => $f['numero'],
						'montant'  => $reste,
						'date'     => $f['echeance'],
						'retard'   => $f['echeance'] < $jour,
					);
				}
			}

			// Acomptes attendus.
			if ( ETR_Modules::actif( 'acompte' ) && in_array( $statut, array( 'en_attente', 'validee' ), true ) && $a['acompte'] > 0 && ! $a['acompte_recu'] ) {
				$b['acomptes'][] = array(
					'id'      => $id,
					'montant' => (float) $a['acompte'],
					'date'    => $livraison,
					'retard'  => $livraison && $livraison <= wp_date( 'Y-m-d', time() + 7 * DAY_IN_SECONDS ),
				);
			}

			// Cautions encore détenues (chèque reçu non rendu, empreinte ou carte Stripe).
			$s       = class_exists( 'ETR_Stripe' ) ? ETR_Stripe::paiements( $id ) : array();
			$stripe  = isset( $s['caution']['statut'] ) && in_array( $s['caution']['statut'], array( 'bloquee', 'enregistree' ), true );
			$detenue = ETR_Modules::actif( 'acompte' ) && $a['caution'] > 0 && $a['caution_recue'] && ! $a['caution_rendue'];
			if ( $stripe || $detenue ) {
				$b['cautions'][] = array(
					'id'      => $id,
					'montant' => (float) ( $stripe && isset( $s['caution']['montant'] ) ? $s['caution']['montant'] : $a['caution'] ),
					'date'    => $reprise,
					'forme'   => $stripe ? ( 'bloquee' === $s['caution']['statut'] ? __( 'empreinte bancaire', 'espace-traiteur' ) : __( 'carte enregistrée', 'espace-traiteur' ) ) : __( 'reçue', 'espace-traiteur' ),
					'retard'  => 'cloturee' === $statut || (bool) ETR_Operations::reprise( $id ), // Matériel revenu : la caution est à rendre.
				);
			}

			// Devis envoyés, pas encore acceptés.
			if ( ETR_Modules::actif( 'devis' ) && ETR_Devis::acceptable( $id ) ) {
				$d             = ETR_Devis::devis( $id );
				$b['devis'][] = array(
					'id'      => $id,
					'montant' => (float) $d['total'],
					'date'    => $d['valable'],
					'retard'  => false,
				);
			}
		}
		// Commandes annulées avec de l'argent reçu : ce qui reste à régler, et les frais d'annulation encaissés.
		$b['annulations'] = array();
		if ( class_exists( 'ETR_Annulation' ) && ETR_Annulation::actif() ) {
			$annulees = get_posts(
				array(
					'post_type'     => 'etr_demande',
					'post_status'   => 'publish',
					'numberposts'   => -1,
					'fields'        => 'ids',
					'no_found_rows' => true,
					'meta_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- écran du bureau.
						array(
							'key'   => '_etr_statut',
							'value' => 'annulee',
						),
					),
				)
			);
			foreach ( $annulees as $id ) {
				$reste = ETR_Annulation::a_traiter( $id );
				if ( $reste ) {
					$b['annulations'][] = array(
						'id'      => $id,
						'montant' => array_sum( $reste ),
						'date'    => '',
						'retard'  => false,
						'forme'   => implode( ', ', array_map( function ( $k ) {
							$noms = array( 'decision' => __( 'acompte à traiter', 'espace-traiteur' ), 'remboursement' => __( 'remboursement à faire', 'espace-traiteur' ), 'caution' => __( 'caution à rendre', 'espace-traiteur' ) );
							return $noms[ $k ];
						}, array_keys( $reste ) ) ),
					);
				}
				$d = ETR_Annulation::situation( $id )['decision'];
				if ( $d && (float) $d['retenu'] > 0 && wp_date( 'Y-m', (int) $d['le'] ) === $mois ) {
					$b['encaisse'] += (float) $d['retenu']; // Frais d'annulation conservés.
				}
			}
		}
		$b['chiffre'] = $b['mois'][ $mois ];
		foreach ( array( 'impayees', 'acomptes', 'cautions', 'devis', 'annulations' ) as $liste ) {
			usort(
				$b[ $liste ],
				function ( $x, $y ) {
					return strcmp( (string) $x['date'], (string) $y['date'] );
				}
			);
		}
		return $b;
	}

	/* ------------------------------------------------------------------ */
	/* Écran                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Écran « Finances ».
	 */
	public static function vue() {
		if ( ! self::disponible() || ! ETR_Equipe::bureau() ) {
			return;
		}
		$mois = isset( $_GET['mois'] ) ? sanitize_text_field( wp_unslash( $_GET['mois'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- simple affichage.
		$mois = preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $mois ) ? $mois : current_time( 'Y-m' );
		$b    = self::bilan( $mois );
		$nom  = ucfirst( date_i18n( 'F Y', strtotime( $mois . '-15' ) ) );
		$somme = function ( $liste ) {
			return array_sum( wp_list_pluck( $liste, 'montant' ) );
		};

		ETR_Gestion::entete( __( 'Finances', 'espace-traiteur' ), $nom );
		echo '<form method="get" class="etr-factures__filtre" action="' . esc_url( ETR_Gestion::url() ) . '">';
		if ( ! get_option( 'permalink_structure' ) ) {
			echo '<input type="hidden" name="etr_gestion" value="1">';
		}
		echo '<input type="hidden" name="vue" value="finances"><label>' . esc_html__( 'Mois', 'espace-traiteur' ) . ' <input type="month" name="mois" value="' . esc_attr( $mois ) . '" max="' . esc_attr( current_time( 'Y-m' ) ) . '" onchange="this.form.submit()"></label></form>';

		// Les chiffres clés.
		$cles = array(
			array( $b['chiffre'], $b['estimation'] ? __( 'Chiffre du mois (demandes livrées, estimation)', 'espace-traiteur' ) : __( 'Chiffre du mois (factures TTC)', 'espace-traiteur' ), '', false ),
			array( $b['encaisse'], __( 'Encaissé ce mois-ci (acomptes, factures, frais d’annulation)', 'espace-traiteur' ), '', false ),
		);
		if ( ETR_Modules::actif( 'facture' ) ) {
			$cles[] = array( $somme( $b['impayees'] ), sprintf( /* translators: %s : nombre. */ _n( '%s facture à encaisser', '%s factures à encaisser', count( $b['impayees'] ), 'espace-traiteur' ), number_format_i18n( count( $b['impayees'] ) ) ), '#etr-impayees', (bool) array_filter( wp_list_pluck( $b['impayees'], 'retard' ) ) );
		}
		if ( ETR_Modules::actif( 'acompte' ) ) {
			$cles[] = array( $somme( $b['acomptes'] ), sprintf( /* translators: %s : nombre. */ _n( '%s acompte attendu', '%s acomptes attendus', count( $b['acomptes'] ), 'espace-traiteur' ), number_format_i18n( count( $b['acomptes'] ) ) ), '#etr-acomptes', (bool) array_filter( wp_list_pluck( $b['acomptes'], 'retard' ) ) );
			$cles[] = array( $somme( $b['cautions'] ), sprintf( /* translators: %s : nombre. */ _n( '%s caution détenue', '%s cautions détenues', count( $b['cautions'] ), 'espace-traiteur' ), number_format_i18n( count( $b['cautions'] ) ) ), '#etr-cautions', false );
		}
		echo '<ul class="etr-chiffres etr-chiffres--montants">';
		foreach ( $cles as $c ) {
			$contenu = '<strong>' . esc_html( ETR_Devis::prix( $c[0] ) ) . '</strong><span>' . esc_html( $c[1] ) . '</span>';
			echo '<li' . ( $c[3] ? ' class="etr-chiffres--accent"' : '' ) . '>' . ( $c[2] ? '<a href="' . esc_attr( $c[2] ) . '">' . $contenu . '</a>' : '<div>' . $contenu . '</div>' ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé ci-dessus.
		}
		echo '</ul>';

		// Six derniers mois.
		$max = max( 1, max( $b['mois'] ) );
		echo '<section class="etr-panneau etr-finances-mois"><h2 class="etr-panneau__titre">' . esc_html__( 'Chiffre des six derniers mois', 'espace-traiteur' ) . '</h2><ol class="etr-finances-mois__barres">';
		foreach ( $b['mois'] as $m => $v ) {
			$url = ETR_Gestion::url( array( 'vue' => 'finances', 'mois' => $m ) );
			echo '<li' . ( $m === $mois ? ' class="est-courant"' : '' ) . '><a href="' . esc_url( $url ) . '"><span class="etr-finances-mois__valeur">' . esc_html( ETR_Devis::prix( $v ) ) . '</span><span class="etr-finances-mois__barre" style="--part:' . esc_attr( (string) round( $v / $max * 100, 1 ) ) . '%"></span><span class="etr-finances-mois__nom">' . esc_html( date_i18n( 'M', strtotime( $m . '-15' ) ) ) . '</span></a></li>';
		}
		echo '</ol></section>';

		// Ce qui reste à faire rentrer ou à rendre.
		if ( ETR_Modules::actif( 'facture' ) ) {
			self::liste( 'etr-impayees', __( 'Factures à encaisser', 'espace-traiteur' ), __( 'Échéance', 'espace-traiteur' ), $b['impayees'], __( 'en retard', 'espace-traiteur' ), __( 'Toutes les factures sont réglées.', 'espace-traiteur' ) );
		}
		if ( ETR_Modules::actif( 'acompte' ) ) {
			self::liste( 'etr-acomptes', __( 'Acomptes attendus', 'espace-traiteur' ), __( 'Livraison', 'espace-traiteur' ), $b['acomptes'], __( 'livraison proche', 'espace-traiteur' ), __( 'Aucun acompte en attente.', 'espace-traiteur' ) );
			self::liste( 'etr-annulations', __( 'Annulations à régler', 'espace-traiteur' ), __( 'Annulée', 'espace-traiteur' ), $b['annulations'], '', __( 'Aucune annulation à régler : tout l’argent reçu sur les commandes annulées est traité.', 'espace-traiteur' ) );
			self::liste( 'etr-cautions', __( 'Cautions détenues', 'espace-traiteur' ), __( 'Reprise', 'espace-traiteur' ), $b['cautions'], __( 'à rendre', 'espace-traiteur' ), __( 'Aucune caution détenue.', 'espace-traiteur' ) );
		}
		if ( ETR_Modules::actif( 'devis' ) ) {
			self::liste( 'etr-devis-attente', __( 'Devis en attente d’accord', 'espace-traiteur' ), __( 'Valable jusqu’au', 'espace-traiteur' ), $b['devis'], '', __( 'Aucun devis en attente.', 'espace-traiteur' ) );
		}
	}

	/**
	 * Une liste « à faire rentrer / à rendre ».
	 *
	 * @param string $ancre  Ancre.
	 * @param string $titre  Titre.
	 * @param string $quand  Libellé de la colonne date.
	 * @param array  $lignes Lignes { id, montant, date, retard, numero?, forme? }.
	 * @param string $alerte Pastille des lignes en retard.
	 * @param string $vide   Message sans ligne.
	 */
	private static function liste( $ancre, $titre, $quand, $lignes, $alerte, $vide ) {
		echo '<section class="etr-panneau etr-finances-liste" id="' . esc_attr( $ancre ) . '"><h2 class="etr-panneau__titre">' . esc_html( $titre ) . ( $lignes ? ' <span class="etr-compteur">' . esc_html( number_format_i18n( count( $lignes ) ) ) . '</span>' : '' ) . '</h2>';
		if ( ! $lignes ) {
			echo '<p class="etr-muted">' . esc_html( $vide ) . '</p></section>';
			return;
		}
		echo '<ul class="etr-finances-liste__lignes">';
		foreach ( $lignes as $l ) {
			$user  = get_userdata( (int) get_post_field( 'post_author', $l['id'] ) );
			$sous  = array_filter( array( isset( $l['numero'] ) ? $l['numero'] : '', $user ? etr_nom( $user ) : '', isset( $l['forme'] ) ? $l['forme'] : '', $l['date'] ? $quand . ' : ' . etr_format_date( $l['date'] ) : '' ) );
			$url   = ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $l['id'], 'onglet' => 'argent' ) );
			echo '<li><a href="' . esc_url( $url ) . '"><span class="etr-finances-liste__qui"><strong>' . esc_html( get_the_title( $l['id'] ) ) . '</strong><small>' . esc_html( implode( ' · ', $sous ) ) . '</small></span>';
			echo '<span class="etr-finances-liste__montant">' . esc_html( ETR_Devis::prix( $l['montant'] ) ) . ( $l['retard'] && $alerte ? '<span class="etr-pastille-etat etr-pastille-etat--alerte">' . esc_html( $alerte ) . '</span>' : '' ) . '</span></a></li>';
		}
		echo '</ul></section>';
	}
}
