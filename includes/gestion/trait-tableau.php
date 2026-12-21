<?php
/**
 * Espace de gestion : Tableau de bord et statistiques.
 *
 * Méthodes de la classe ETR_Gestion, rangées par écran (trait).
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tableau de bord et statistiques.
 */
trait ETR_Gestion_Tableau {

	/* ------------------------------------------------------------------ */
	/* Tableau de bord                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Pilotage basé sur les demandes et les disponibilités actuelles.
	 */
	private static function vue_statistiques() {
		$stats = ETR_Statistiques::calculer( self::demandes(), self::aujourdhui() );
		self::entete(
			__( 'Statistiques', 'espace-traiteur' ),
			__( 'Demandes validées, livrées ou clôturées, regroupées par date d’événement.', 'espace-traiteur' )
		);
		$total       = array_sum( array_column( $stats['mois'], 'total' ) );
		$nb_demandes = array_sum( array_column( $stats['mois'], 'demandes' ) );
		$incomplets  = array_sum( array_column( $stats['mois'], 'incomplets' ) );

		echo '<div class="etr-stats">';
		echo '<section class="etr-stats__apercu" aria-labelledby="etr-stats-apercu">';
		echo '<div class="etr-stats__apercu-intro"><h2 id="etr-stats-apercu">' . esc_html__( 'Vue d’ensemble', 'espace-traiteur' ) . '</h2>';
		echo '<p>' . esc_html__( 'Toutes les demandes retenues, passées et à venir.', 'espace-traiteur' ) . '</p></div>';
		echo '<dl class="etr-stats__indicateurs">';
		echo '<div><dt>' . esc_html__( 'Total indicatif', 'espace-traiteur' ) . '</dt><dd>' . ( $stats['mois'] ? wp_kses_post( etr_format_prix( $total ) ) : '—' ) . '</dd></div>';
		echo '<div><dt>' . esc_html__( 'Demandes retenues', 'espace-traiteur' ) . '</dt><dd>' . esc_html( number_format_i18n( $nb_demandes ) ) . '</dd></div>';
		echo '<div><dt>' . esc_html__( 'Chiffrages à compléter', 'espace-traiteur' ) . '</dt><dd>' . esc_html( number_format_i18n( $incomplets ) ) . '</dd></div>';
		echo '</dl></section>';
		echo '<p class="etr-stats__note">' . esc_html__( 'Montants indicatifs calculés avec les prix actuels, les remises et les frais renseignés : ce ne sont pas des encaissements. Les besoins hors catalogue et les prix manquants ne sont pas chiffrés.', 'espace-traiteur' ) . '</p>';

		echo '<section class="etr-stats__section" aria-labelledby="etr-stats-mois"><div class="etr-stats__entete"><div><h2 id="etr-stats-mois" class="etr-section-titre">' . esc_html__( 'Chiffre d’affaires indicatif par mois', 'espace-traiteur' ) . '</h2>';
		echo '<p>' . esc_html__( 'Répartition selon le mois de l’événement.', 'espace-traiteur' ) . '</p></div></div>';
		if ( ! $stats['mois'] ) {
			echo '<p class="etr-stats__vide">' . esc_html__( 'Aucune demande validée, livrée ou clôturée à afficher.', 'espace-traiteur' ) . '</p>';
		} else {
			echo '<div class="etr-table-cadre" tabindex="0" role="region" aria-labelledby="etr-stats-mois"><table class="etr-table etr-stats__table etr-stats__table--mois"><thead><tr><th scope="col">' . esc_html__( 'Mois', 'espace-traiteur' ) . '</th><th scope="col" class="etr-table__nombre">' . esc_html__( 'Demandes', 'espace-traiteur' ) . '</th><th scope="col" class="etr-table__nombre">' . esc_html__( 'Total indicatif', 'espace-traiteur' ) . '</th><th scope="col" class="etr-table__nombre">' . esc_html__( 'Chiffrages à compléter', 'espace-traiteur' ) . '</th></tr></thead><tbody>';
			foreach ( $stats['mois'] as $mois => $ligne ) {
				$libelle_mois = date_i18n( 'F Y', strtotime( $mois . '-01' ) );
				$etat = $ligne['incomplets']
					? sprintf( __( '%s à compléter', 'espace-traiteur' ), number_format_i18n( $ligne['incomplets'] ) )
					: __( '0 — complet', 'espace-traiteur' );
				echo '<tr><td data-label="' . esc_attr__( 'Mois', 'espace-traiteur' ) . '"><time datetime="' . esc_attr( $mois ) . '">' . esc_html( $libelle_mois ) . '</time></td><td data-label="' . esc_attr__( 'Demandes', 'espace-traiteur' ) . '" class="etr-table__nombre">' . esc_html( number_format_i18n( $ligne['demandes'] ) ) . '</td><td data-label="' . esc_attr__( 'Total indicatif', 'espace-traiteur' ) . '" class="etr-table__nombre etr-stats__montant">' . wp_kses_post( etr_format_prix( $ligne['total'] ) ) . '</td><td data-label="' . esc_attr__( 'Chiffrages à compléter', 'espace-traiteur' ) . '" class="etr-table__nombre"><span class="etr-stats__etat' . ( $ligne['incomplets'] ? ' etr-stats__etat--attention' : '' ) . '">' . esc_html( $etat ) . '</span></td></tr>';
			}
			echo '</tbody></table></div>';
			echo '<p class="etr-stats__note">' . esc_html__( 'À compléter : prix ou frais de livraison manquants, ou besoins hors catalogue.', 'espace-traiteur' ) . '</p>';
		}
		echo '</section>';

		echo '<div class="etr-stats__classements"><div class="etr-stats__colonne">';
		echo '<section class="etr-stats__section" aria-labelledby="etr-stats-traiteurs"><div class="etr-stats__entete"><div><h2 id="etr-stats-traiteurs" class="etr-section-titre">' . esc_html__( 'Meilleurs traiteurs', 'espace-traiteur' ) . '</h2><p>' . esc_html__( 'Classés par total indicatif.', 'espace-traiteur' ) . '</p></div></div>';
		if ( ! $stats['traiteurs'] ) {
			echo '<p class="etr-stats__vide">' . esc_html__( 'Aucun traiteur à afficher.', 'espace-traiteur' ) . '</p>';
		} else {
			echo '<div class="etr-table-cadre" tabindex="0" role="region" aria-labelledby="etr-stats-traiteurs"><table class="etr-table etr-stats__table"><thead><tr><th scope="col">' . esc_html__( 'Traiteur', 'espace-traiteur' ) . '</th><th scope="col" class="etr-table__nombre">' . esc_html__( 'Demandes', 'espace-traiteur' ) . '</th><th scope="col" class="etr-table__nombre">' . esc_html__( 'Total indicatif', 'espace-traiteur' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $stats['traiteurs'], 0, 10, true ) as $id => $ligne ) {
				$user = get_userdata( $id );
				$nom  = $user ? etr_nom( $user ) : sprintf( __( 'Compte supprimé #%d', 'espace-traiteur' ), $id );
				echo '<tr><td>' . esc_html( $nom ) . '</td><td class="etr-table__nombre">' . esc_html( number_format_i18n( $ligne['demandes'] ) ) . '</td><td class="etr-table__nombre etr-stats__montant">' . wp_kses_post( etr_format_prix( $ligne['total'] ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</section>';

		echo '<section class="etr-stats__section" aria-labelledby="etr-stats-stock"><div class="etr-stats__entete"><div><h2 id="etr-stats-stock" class="etr-section-titre">' . esc_html__( 'Articles complets sur les réservations actives', 'espace-traiteur' ) . '</h2>';
		echo '<p>' . esc_html__( 'Demandes actives dont la période atteint ou dépasse le stock actuel.', 'espace-traiteur' ) . '</p></div></div>';
		if ( ! $stats['ruptures'] ) {
			echo '<p class="etr-stats__vide">' . esc_html__( 'Aucun article à stock suivi n’est complet sur les périodes actives.', 'espace-traiteur' ) . '</p>';
		} else {
			echo '<div class="etr-table-cadre" tabindex="0" role="region" aria-labelledby="etr-stats-stock"><table class="etr-table etr-stats__table"><thead><tr><th scope="col">' . esc_html__( 'Article', 'espace-traiteur' ) . '</th><th scope="col" class="etr-table__nombre">' . esc_html__( 'Demandes concernées', 'espace-traiteur' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $stats['ruptures'], 0, 10, true ) as $ligne ) {
				echo '<tr><td>' . esc_html( $ligne['titre'] ) . '</td><td class="etr-table__nombre">' . esc_html( number_format_i18n( $ligne['demandes'] ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '<p class="etr-stats__note">' . esc_html__( 'Les stocks non suivis sont exclus. Les chevauchements sont calculés prudemment ; ce n’est pas un historique des ruptures.', 'espace-traiteur' ) . '</p>';
		echo '</section></div>';

		echo '<section class="etr-stats__section" aria-labelledby="etr-stats-articles"><div class="etr-stats__entete"><div><h2 id="etr-stats-articles" class="etr-section-titre">' . esc_html__( 'Articles les plus demandés', 'espace-traiteur' ) . '</h2><p>' . esc_html__( 'Quantités cumulées sur les demandes retenues.', 'espace-traiteur' ) . '</p></div></div>';
		if ( ! $stats['articles'] ) {
			echo '<p class="etr-stats__vide">' . esc_html__( 'Aucun article à afficher.', 'espace-traiteur' ) . '</p>';
		} else {
			$maximum = max( array_column( $stats['articles'], 'quantite' ) );
			echo '<div class="etr-table-cadre" tabindex="0" role="region" aria-labelledby="etr-stats-articles"><table class="etr-table etr-stats__table"><thead><tr><th scope="col">' . esc_html__( 'Article', 'espace-traiteur' ) . '</th><th scope="col" class="etr-table__nombre">' . esc_html__( 'Quantité', 'espace-traiteur' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $stats['articles'], 0, 10, true ) as $ligne ) {
				$largeur = $maximum > 0 ? max( 0, min( 100, 100 * $ligne['quantite'] / $maximum ) ) : 0;
				echo '<tr><td><span class="etr-stats__article">' . esc_html( $ligne['titre'] ) . '</span><span class="etr-stats__barre" aria-hidden="true"><span style="width:' . esc_attr( number_format( $largeur, 2, '.', '' ) ) . '%"></span></span></td><td class="etr-table__nombre etr-stats__montant">' . esc_html( number_format_i18n( $ligne['quantite'] ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</section></div></div>';
		do_action( 'etr_gestion_statistiques' ); // Fonctions activables : pilotage du terrain.
	}

	/**
	 * Tableau de bord : chiffres du moment, semaine logistique, demandes à traiter.
	 */
	private static function vue_tableau() {
		$jour      = self::aujourdhui();
		$fin       = gmdate( 'Y-m-d', strtotime( $jour . ' +6 days' ) );
		$a_traiter = self::trier( self::filtrer_statut( 'en_attente' ) );
		$a_venir   = array_filter(
			self::filtrer_statut( 'validee' ),
			function ( $id ) use ( $jour ) {
				return self::date( $id, 'evenement' ) >= $jour;
			}
		);
		$semaine   = self::mouvements( $jour, $fin );
		$compte    = array(
			'livraison' => 0,
			'reprise'   => 0,
		);
		foreach ( $semaine as $liste ) {
			foreach ( $liste as $mvt ) {
				if ( isset( $compte[ $mvt['type'] ] ) ) {
					++$compte[ $mvt['type'] ];
				}
			}
		}

		$prenom = wp_get_current_user()->first_name ? wp_get_current_user()->first_name : etr_nom( wp_get_current_user() );
		/* translators: %s : prénom. */
		self::entete( sprintf( __( 'Bonjour %s', 'espace-traiteur' ), $prenom ), ucfirst( date_i18n( 'l j F Y' ) ) );

		$chiffres = array(
			array( count( $a_traiter ), __( 'demandes à traiter', 'espace-traiteur' ), self::url( array( 'vue' => 'demandes', 'statut' => 'en_attente' ) ), (bool) $a_traiter ),
			array( count( $a_venir ), __( 'événements validés à venir', 'espace-traiteur' ), self::url( array( 'vue' => 'demandes', 'statut' => 'validee' ) ), false ),
			array( $compte['livraison'], __( 'livraisons dans les 7 jours', 'espace-traiteur' ), self::url( array( 'vue' => 'planning' ) ), false ),
			array( $compte['reprise'], __( 'reprises dans les 7 jours', 'espace-traiteur' ), self::url( array( 'vue' => 'planning' ) ), false ),
		);
		echo '<ul class="etr-chiffres">';
		foreach ( $chiffres as $c ) {
			echo '<li' . ( $c[3] ? ' class="etr-chiffres--accent"' : '' ) . '><a href="' . esc_url( $c[2] ) . '"><strong>' . esc_html( number_format_i18n( $c[0] ) ) . '</strong><span>' . esc_html( $c[1] ) . '</span></a></li>';
		}
		echo '</ul>';

		// Où en sont les demandes : une case par étape, qui ouvre la liste filtrée.
		ETR_Parcours::compteurs(
			array_values(
				array_filter(
					self::demandes(),
					function ( $id ) {
						return in_array( etr_get_statut( $id ), array( 'en_attente', 'validee', 'livree' ), true );
					}
				)
			)
		);

		// Ce que le bureau doit faire : devis, acomptes, factures, incidents, messages…
		ETR_Fiche::a_faire(
			array_values(
				array_filter(
					self::demandes(),
					function ( $id ) {
						return in_array( etr_get_statut( $id ), array( 'en_attente', 'validee', 'livree', 'cloturee', 'annulee' ), true ); // Annulée : argent reçu à régler.
					}
				)
			)
		);

		// Semaine logistique.
		echo '<section class="etr-semaine" aria-labelledby="etr-semaine-titre">';
		echo '<div class="etr-section-entete"><h2 id="etr-semaine-titre" class="etr-section-titre">' . esc_html__( 'Les 7 prochains jours', 'espace-traiteur' ) . '</h2>';
		echo '<a class="etr-lien" href="' . esc_url( self::url( array( 'vue' => 'planning' ) ) ) . '">' . esc_html__( 'Voir le planning du mois', 'espace-traiteur' ) . '</a></div>';
		echo '<ol class="etr-semaine__jours">';
		for ( $i = 0; $i < 7; $i++ ) {
			$date = gmdate( 'Y-m-d', strtotime( $jour . ' +' . $i . ' days' ) );
			$ts   = strtotime( $date );
			echo '<li class="etr-semaine__jour' . ( 0 === $i ? ' etr-semaine__jour--aujourdhui' : '' ) . ( in_array( (int) gmdate( 'N', $ts ), array( 6, 7 ), true ) ? ' etr-semaine__jour--we' : '' ) . '">';
			echo '<p class="etr-semaine__date"><span>' . esc_html( 0 === $i ? __( 'Aujourd’hui', 'espace-traiteur' ) : ucfirst( date_i18n( 'l', $ts ) ) ) . '</span><time datetime="' . esc_attr( $date ) . '">' . esc_html( date_i18n( 'j', $ts ) ) . '</time></p>';
			if ( empty( $semaine[ $date ] ) ) {
				echo '<p class="etr-semaine__rien">' . esc_html__( 'Rien de prévu', 'espace-traiteur' ) . '</p>';
			} else {
				echo '<ul>';
				foreach ( $semaine[ $date ] as $mvt ) {
					echo '<li>' . self::mouvement_html( $mvt ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé.
				}
				echo '</ul>';
			}
			echo '</li>';
		}
		echo '</ol></section>';

		// Demandes à traiter.
		echo '<section class="etr-file" aria-labelledby="etr-file-titre">';
		echo '<div class="etr-section-entete"><h2 id="etr-file-titre" class="etr-section-titre">' . esc_html__( 'À traiter', 'espace-traiteur' ) . ' <span class="etr-compteur">' . esc_html( number_format_i18n( count( $a_traiter ) ) ) . '</span></h2>';
		if ( count( $a_traiter ) > 8 ) {
			echo '<a class="etr-lien" href="' . esc_url( self::url( array( 'vue' => 'demandes', 'statut' => 'en_attente' ) ) ) . '">' . esc_html__( 'Toutes les demandes à traiter', 'espace-traiteur' ) . '</a>';
		}
		echo '</div>';
		if ( ! $a_traiter ) {
			echo '<div class="etr-vide etr-vide--compact"><p>' . esc_html__( 'Aucune demande en attente. Les nouvelles demandes des traiteurs apparaîtront ici.', 'espace-traiteur' ) . '</p></div>';
		} else {
			self::table_demandes( array_slice( $a_traiter, 0, 8 ), true );
		}
		echo '</section>';
	}

	/**
	 * Tableau de demandes.
	 *
	 * @param int[] $ids         Demandes.
	 * @param bool  $avec_manque Signale le matériel insuffisant.
	 */
	private static function table_demandes( $ids, $avec_manque = false ) {
		echo '<div class="etr-table-cadre etr-table-cadre--demandes"><table class="etr-table etr-table--demandes">';
		echo '<thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Événement', 'espace-traiteur' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Traiteur', 'espace-traiteur' ) . '</th>';
		echo '<th scope="col" class="etr-table__logistique">' . esc_html__( 'Livraison et reprise', 'espace-traiteur' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Matériel', 'espace-traiteur' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Statut', 'espace-traiteur' ) . '</th>';
		echo '</tr></thead><tbody>';
		$jour = self::aujourdhui();
		foreach ( $ids as $id ) {
			$date   = self::date( $id, 'evenement' );
			$lieu   = ETR_Frontend::lieu_court( $id );
			$manque = $avec_manque ? self::manques( $id ) : array();
			echo '<tr' . ( $date && $date < $jour ? ' class="etr-table__passee"' : '' ) . '>';
			$actions = self::actions_glisser( $id );
			echo '<td><a class="etr-table__principal" href="' . esc_url( self::url_demande( $id ) ) . '">' . ETR_Frontend::bloc_date( $date ) . '<span><strong>' . esc_html( get_the_title( $id ) ) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput -- bloc échappé.
			echo '<small>' . esc_html( $lieu ? $lieu : __( 'Lieu non précisé', 'espace-traiteur' ) ) . '</small></span></a></td>';
			echo '<td>' . esc_html( self::traiteur( $id ) ) . '<small>' . esc_html(
				/* translators: %s : durée (« 2 jours »). */
				sprintf( __( 'Reçue il y a %s', 'espace-traiteur' ), human_time_diff( get_post_time( 'U', true, $id ), time() ) )
			) . '</small></td>';
			$livraison = self::date( $id, 'livraison' );
			$reprise   = self::date( $id, 'reprise' );
			echo '<td class="etr-table__logistique">' . esc_html( $livraison ? date_i18n( 'j M', strtotime( $livraison ) ) : '–' ) . '<span class="etr-table__fleche" aria-hidden="true"></span>' . esc_html( $reprise ? date_i18n( 'j M', strtotime( $reprise ) ) : '–' ) . '</td>';
			echo '<td>' . esc_html( ETR_Frontend::texte_articles( $id ) );
			if ( $manque ) {
				/* translators: %s : nombre d'articles. */
				echo '<small class="etr-manque">' . self::icone( 'alerte' ) . esc_html( sprintf( _n( '%s article insuffisant', '%s articles insuffisants', count( $manque ), 'espace-traiteur' ), number_format_i18n( count( $manque ) ) ) ) . '</small>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</td>';
			echo '<td class="etr-table__statut">' . etr_statut_badge( etr_get_statut( $id ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			if ( $actions ) {
				echo '<td class="etr-glisser__actions" aria-hidden="true">' . $actions . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans actions_glisser().
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Actions révélées en glissant une demande vers la gauche (téléphone) : appeler, itinéraire.
	 * Ce sont des raccourcis : les mêmes informations sont sur la fiche.
	 *
	 * @param int $id Demande.
	 * @return string HTML (vide si aucune action).
	 */
	private static function actions_glisser( $id ) {
		$html      = '';
		$telephone = (string) get_user_meta( (int) get_post_field( 'post_author', $id ), 'etr_telephone', true );
		$numero    = preg_replace( '/[^\d+]/', '', $telephone );
		$lieu      = trim( (string) get_post_meta( $id, '_etr_lieu', true ) );
		if ( strlen( $numero ) >= 6 ) {
			$html .= '<a class="etr-glisser__action etr-glisser__action--appel" href="tel:' . esc_attr( $numero ) . '" tabindex="-1">' . self::icone( 'telephone' ) . '<span>' . esc_html__( 'Appeler', 'espace-traiteur' ) . '</span></a>';
		}
		if ( '' !== $lieu ) {
			$html .= '<a class="etr-glisser__action etr-glisser__action--route" href="' . esc_url( ETR_Terrain::url_itineraire( $lieu ) ) . '" target="_blank" rel="noopener" tabindex="-1">' . self::icone( 'lieu' ) . '<span>' . esc_html__( 'Itinéraire', 'espace-traiteur' ) . '</span></a>';
		}
		return $html;
	}
}
