<?php
/**
 * Espace de gestion : Planning.
 *
 * Méthodes de la classe ETR_Gestion, rangées par écran (trait).
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Planning.
 */
trait ETR_Gestion_Planning {

	/* ------------------------------------------------------------------ */
	/* Planning                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Calendrier mensuel des livraisons, événements et reprises.
	 */
	private static function vue_planning() {
		$mois = isset( $_GET['mois'] ) ? sanitize_text_field( wp_unslash( $_GET['mois'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $mois ) ) {
			$mois = current_time( 'Y-m' );
		}
		$premier   = $mois . '-01';
		$ts        = strtotime( $premier );
		$nb_jours  = (int) gmdate( 't', $ts );
		$decalage  = (int) gmdate( 'N', $ts ) - 1;
		$debut     = gmdate( 'Y-m-d', strtotime( $premier . ' -' . $decalage . ' days' ) );
		$cases     = (int) ( ceil( ( $decalage + $nb_jours ) / 7 ) * 7 );
		$fin       = gmdate( 'Y-m-d', strtotime( $debut . ' +' . ( $cases - 1 ) . ' days' ) );
		$jours     = self::mouvements( $debut, $fin );
		$jour      = self::aujourdhui();
		$precedent = gmdate( 'Y-m', strtotime( $premier . ' -1 month' ) );
		$suivant   = gmdate( 'Y-m', strtotime( $premier . ' +1 month' ) );

		$nav  = '<div class="etr-mois-nav">';
		$nav .= '<a class="etr-btn etr-btn--discret" href="' . esc_url( self::url( array( 'vue' => 'planning' ) ) ) . '">' . esc_html__( 'Ce mois-ci', 'espace-traiteur' ) . '</a>';
		$nav .= '<a class="etr-btn etr-btn--icone" href="' . esc_url( self::url( array( 'vue' => 'planning', 'mois' => $precedent ) ) ) . '" aria-label="' . esc_attr__( 'Mois précédent', 'espace-traiteur' ) . '">' . self::icone( 'retour' ) . '</a>';
		$nav .= '<a class="etr-btn etr-btn--icone" href="' . esc_url( self::url( array( 'vue' => 'planning', 'mois' => $suivant ) ) ) . '" aria-label="' . esc_attr__( 'Mois suivant', 'espace-traiteur' ) . '">' . self::icone( 'suite' ) . '</a>';
		if ( ETR_Equipe::bureau() ) {
			$nav .= '<a class="etr-btn etr-btn--discret" href="' . esc_url( self::url_export( 'planning', array( 'mois' => $mois ) ) ) . '">' . self::icone( 'telecharger' ) . '<span>' . esc_html__( 'Exporter', 'espace-traiteur' ) . '</span></a>';
		}
		$nav .= '</div>';
		self::entete( ucfirst( date_i18n( 'F Y', $ts ) ), __( 'Livraisons, événements et reprises des demandes en cours.', 'espace-traiteur' ), $nav );

		echo '<ul class="etr-legende">';
		foreach ( self::types_mouvement() as $type => $libelle ) {
			echo '<li class="etr-legende--' . esc_attr( $type ) . '">' . esc_html( $libelle ) . '</li>';
		}
		echo '<li class="etr-legende--attente">' . esc_html__( 'En attente de validation', 'espace-traiteur' ) . '</li>';
		echo '</ul>';

		echo '<div class="etr-calendrier" role="table" aria-label="' . esc_attr( date_i18n( 'F Y', $ts ) ) . '">';
		echo '<div class="etr-calendrier__semaine etr-calendrier__entete" role="row">';
		for ( $i = 0; $i < 7; $i++ ) {
			$nom = date_i18n( 'D', strtotime( '2024-01-01 +' . $i . ' days' ) );
			echo '<span role="columnheader">' . esc_html( $nom ) . '</span>';
		}
		echo '</div>';
		for ( $semaine = 0; $semaine < $cases / 7; $semaine++ ) {
			echo '<div class="etr-calendrier__semaine" role="row">';
			for ( $i = 0; $i < 7; $i++ ) {
				$date    = gmdate( 'Y-m-d', strtotime( $debut . ' +' . ( $semaine * 7 + $i ) . ' days' ) );
				$classes = array( 'etr-calendrier__jour' );
				if ( substr( $date, 0, 7 ) !== $mois ) {
					$classes[] = 'etr-calendrier__jour--hors';
				}
				if ( $date === $jour ) {
					$classes[] = 'etr-calendrier__jour--aujourdhui';
				}
				if ( empty( $jours[ $date ] ) ) {
					$classes[] = 'etr-calendrier__jour--vide'; // Masqué dans la liste du téléphone.
				}
				echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" role="cell" data-jour="' . esc_attr( $date ) . '">';
				// Jour de la semaine : affiché seulement dans la liste du téléphone.
				echo '<time datetime="' . esc_attr( $date ) . '"><span class="etr-calendrier__jsem">' . esc_html( date_i18n( 'D', strtotime( $date ) ) ) . '</span>' . esc_html( date_i18n( 'j', strtotime( $date ) ) ) . '</time>';
				if ( ! empty( $jours[ $date ] ) ) {
					echo '<ul>';
					foreach ( $jours[ $date ] as $mvt ) {
						echo '<li>' . self::mouvement_html( $mvt ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
					}
					echo '</ul>';
				} elseif ( $date === $jour ) {
					echo '<p class="etr-calendrier__rien-jour">' . esc_html__( 'Rien de prévu aujourd’hui', 'espace-traiteur' ) . '</p>';
				}
				echo '</div>';
			}
			echo '</div>';
		}
		echo '</div>';
		$dans_le_mois = array_filter(
			$jours,
			function ( $liste, $d ) use ( $mois ) {
				return $liste && substr( (string) $d, 0, 7 ) === $mois;
			},
			ARRAY_FILTER_USE_BOTH
		);
		if ( ! $dans_le_mois ) {
			echo '<p class="etr-calendrier__rien">' . esc_html__( 'Rien de prévu ce mois-ci.', 'espace-traiteur' ) . '</p>';
		}
	}
}
