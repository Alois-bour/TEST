<?php
/**
 * Espace de gestion : Catalogue.
 *
 * Méthodes de la classe ETR_Gestion, rangées par écran (trait).
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Catalogue.
 */
trait ETR_Gestion_Catalogue {

	/* ------------------------------------------------------------------ */
	/* Catalogue                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Catalogue : stock et sorties du jour.
	 */
	private static function vue_catalogue() {
		$q        = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$articles = etr_catalogue();
		$total    = count( $articles );
		$cle      = self::cle_recherche( $q );
		$jour      = self::aujourdhui();
		$dehors    = etr_quantites_reservees( $jour, $jour );
		$woo       = etr_source_woocommerce();
		$gerer_url = $woo ? admin_url( 'edit.php?post_type=product' ) : admin_url( 'edit.php?post_type=etr_article' );
		$action    = ! ETR_Equipe::bureau() ? '' : '<a class="etr-btn etr-btn--discret" href="' . esc_url( $gerer_url ) . '">' . self::icone( 'externe' ) . '<span>' . esc_html( $woo ? __( 'Gérer les produits', 'espace-traiteur' ) : __( 'Gérer les articles', 'espace-traiteur' ) ) . '</span></a>';

		/* translators: %s : nombre d'articles. */
		self::entete( __( 'Catalogue', 'espace-traiteur' ), sprintf( _n( '%s article proposé aux traiteurs', '%s articles proposés aux traiteurs', $total, 'espace-traiteur' ), number_format_i18n( $total ) ), $action );
		do_action( 'etr_gestion_catalogue' ); // Fonctions activables : matériel en réparation.

		echo '<div class="etr-barre-outils"><form class="etr-recherche-gestion" method="get" action="' . esc_url( self::url() ) . '" role="search">';
		if ( ! get_option( 'permalink_structure' ) ) {
			echo '<input type="hidden" name="etr_gestion" value="1">';
		}
		echo '<input type="hidden" name="vue" value="catalogue"><span class="etr-recherche-gestion__champ">' . self::icone( 'recherche' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label class="screen-reader-text" for="etr-cat-q">' . esc_html__( 'Rechercher un article', 'espace-traiteur' ) . '</label>';
		echo '<input type="search" id="etr-cat-q" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Nom, référence, catégorie…', 'espace-traiteur' ) . '"></span>';
		echo '<button type="submit" class="screen-reader-text">' . esc_html__( 'Rechercher', 'espace-traiteur' ) . '</button></form></div>';

		if ( ! $articles ) {
			echo '<div class="etr-vide etr-vide--compact"><p>' . esc_html__( 'Le catalogue est vide. Ajoutez des articles depuis l’administration.', 'espace-traiteur' ) . '</p></div>';
			return;
		}

		// Toutes les lignes sont rendues ; la recherche masque celles qui ne correspondent pas (filtrage instantané en JS).
		$lignes = array();
		foreach ( $articles as $article ) {
			$texte    = self::cle_recherche( $article['titre'] . ' ' . $article['reference'] . ' ' . $article['categorie'] );
			$lignes[] = array( $article, $texte, self::correspond( $texte, $cle ) );
		}
		$visibles = count( array_filter( array_column( $lignes, 2 ) ) );

		echo '<p class="etr-vide etr-vide--compact" id="etr-cat-vide"' . ( $visibles ? ' hidden' : '' ) . '>' . esc_html__( 'Aucun article ne correspond à cette recherche.', 'espace-traiteur' ) . '</p>';
		echo '<div class="etr-table-cadre" id="etr-cat-table"' . ( $visibles ? '' : ' hidden' ) . '><table class="etr-table etr-table--catalogue">';
		echo '<thead><tr><th scope="col">' . esc_html__( 'Article', 'espace-traiteur' ) . '</th><th scope="col" class="etr-table__nombre">' . esc_html__( 'Stock', 'espace-traiteur' ) . '</th><th scope="col" class="etr-table__nombre">' . esc_html__( 'Sorti aujourd’hui', 'espace-traiteur' ) . '</th><th scope="col" class="etr-table__nombre">' . esc_html__( 'Disponible aujourd’hui', 'espace-traiteur' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Modifier', 'espace-traiteur' ) . '</span></th></tr></thead><tbody>';
		$categorie = null;
		$groupe    = 0;
		foreach ( $lignes as $ligne ) {
			list( $article, $texte, $visible ) = $ligne;
			if ( $article['categorie'] !== $categorie ) {
				$categorie = $article['categorie'];
				++$groupe;
				$groupe_visible = (bool) array_filter(
					$lignes,
					function ( $l ) use ( $categorie ) {
						return $l[2] && $l[0]['categorie'] === $categorie;
					}
				);
				echo '<tr class="etr-table__groupe" data-groupe="' . (int) $groupe . '"' . ( $groupe_visible ? '' : ' hidden' ) . '><th scope="rowgroup" colspan="5">' . esc_html( $categorie ? $categorie : __( 'Sans catégorie', 'espace-traiteur' ) ) . '</th></tr>';
			}
			$stock = etr_stock_total( $article['id'] );
			$sorti = isset( $dehors[ $article['id'] ] ) ? (int) $dehors[ $article['id'] ] : 0;
			$dispo = etr_disponibilite( $article['id'], $dehors );
			echo '<tr class="etr-cat-ligne" data-groupe="' . (int) $groupe . '" data-recherche="' . esc_attr( $texte ) . '"' . ( $visible ? '' : ' hidden' ) . '>';
			echo '<td><span class="etr-table__article">' . ( $article['image'] ? wp_kses_post( $article['image'] ) : '<span class="etr-article__img etr-article__img--vide">' . self::icone( 'image' ) . '</span>' ) . '<span><strong>' . esc_html( $article['titre'] ) . '</strong>' . ( $article['reference'] ? '<small>' . esc_html( $article['reference'] ) . '</small>' : '' ) . '</span></span></td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<td class="etr-table__nombre">' . ( null === $stock ? '<span class="etr-muted">' . esc_html__( 'Non suivi', 'espace-traiteur' ) . '</span>' : esc_html( number_format_i18n( $stock ) ) ) . '</td>';
			echo '<td class="etr-table__nombre">' . ( $sorti ? esc_html( number_format_i18n( $sorti ) ) : '<span class="etr-muted">–</span>' ) . '</td>';
			echo '<td class="etr-table__nombre">' . ( null === $dispo ? '<span class="etr-muted">–</span>' : '<span class="' . ( 0 === $dispo ? 'etr-manque' : '' ) . '">' . esc_html( number_format_i18n( $dispo ) ) . '</span>' ) . '</td>';
			$lien = get_edit_post_link( $article['id'], 'url' );
			echo '<td class="etr-table__actions">' . ( $lien ? '<a class="etr-btn-texte" href="' . esc_url( $lien ) . '">' . esc_html__( 'Modifier', 'espace-traiteur' ) . '</a>' : '' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Tous les mots de la recherche figurent-ils dans le texte ?
	 *
	 * @param string $texte Texte normalisé.
	 * @param string $cle   Recherche normalisée.
	 * @return bool
	 */
	private static function correspond( $texte, $cle ) {
		foreach ( array_filter( explode( ' ', $cle ), 'strlen' ) as $mot ) {
			if ( false === strpos( $texte, $mot ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Texte normalisé pour la recherche (minuscules, sans accents, espaces simples).
	 * Doit rester identique à la normalisation de assets/js/gestion.js.
	 *
	 * @param string $texte Texte.
	 * @return string
	 */
	private static function cle_recherche( $texte ) {
		$texte = strtolower( remove_accents( wp_strip_all_tags( (string) $texte ) ) );
		return trim( preg_replace( '/\s+/', ' ', $texte ) );
	}
}
