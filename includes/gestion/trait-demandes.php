<?php
/**
 * Espace de gestion : Liste des demandes, recherche et fiche d’une demande.
 *
 * Méthodes de la classe ETR_Gestion, rangées par écran (trait).
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Liste des demandes, recherche et fiche d’une demande.
 */
trait ETR_Gestion_Demandes {

	/* ------------------------------------------------------------------ */
	/* Demandes                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Demandes filtrées (traiteur, recherche), puis par statut, triées.
	 *
	 * @param string $statut   Statut ('' = tous).
	 * @param int    $traiteur Traiteur (0 = tous).
	 * @param string $q        Recherche.
	 * @return array{0:int[],1:int[]} Demandes sans filtre de statut, liste finale triée.
	 */
	private static function filtrer_demandes( $statut, $traiteur, $q ) {
		$base  = array_filter(
			self::demandes(),
			function ( $id ) use ( $traiteur, $q ) {
				if ( $traiteur && (int) get_post_field( 'post_author', $id ) !== $traiteur ) {
					return false;
				}
				if ( '' === $q ) {
					return true;
				}
				$texte = implode( ' ', array( $id, get_the_title( $id ), self::traiteur( $id ), get_post_meta( $id, '_etr_lieu', true ), get_post_meta( $id, '_etr_contact', true ) ) );
				return false !== stripos( remove_accents( $texte ), remove_accents( $q ) );
			}
		);
		$liste = $statut ? array_filter(
			$base,
			function ( $id ) use ( $statut ) {
				return etr_get_statut( $id ) === $statut;
			}
		) : $base;
		return array( $base, self::trier( array_values( $liste ) ) );
	}

	/**
	 * Recherche globale : demandes (n°, événement, traiteur, lieu, contact) et, pour le bureau, traiteurs.
	 */
	private static function vue_recherche() {
		$q = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		self::entete( __( 'Rechercher', 'espace-traiteur' ), __( 'Une demande (n°, événement, traiteur, lieu, contact) ou un traiteur.', 'espace-traiteur' ) );

		echo '<form class="etr-recherche-globale" method="get" action="' . esc_url( self::url() ) . '" role="search">';
		if ( ! get_option( 'permalink_structure' ) ) {
			echo '<input type="hidden" name="etr_gestion" value="1">';
		}
		echo '<input type="hidden" name="vue" value="recherche">';
		echo '<span class="etr-recherche-gestion__champ">' . self::icone( 'recherche' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label class="screen-reader-text" for="etr-recherche-q">' . esc_html__( 'Rechercher', 'espace-traiteur' ) . '</label>';
		echo '<input type="search" id="etr-recherche-q" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'N°, traiteur, événement, lieu…', 'espace-traiteur' ) . '" enterkeyhint="search" autocomplete="off"' . ( '' === $q ? ' autofocus' : '' ) . '></span>';
		echo '<button type="submit" class="etr-btn">' . esc_html__( 'Rechercher', 'espace-traiteur' ) . '</button>';
		echo '</form>';
		if ( ETR_Equipe::preparateur() || ETR_Equipe::livreur() ) {
			echo '<p class="etr-recherche-globale__raccourci"><a class="etr-btn etr-btn--discret" href="' . esc_url( self::url( array( 'vue' => 'scanner' ) ) ) . '">' . self::icone( 'scan' ) . '<span>' . esc_html__( 'Scanner une étiquette', 'espace-traiteur' ) . '</span></a></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		if ( '' === $q ) {
			return;
		}

		list( , $demandes ) = self::filtrer_demandes( '', 0, $q );
		$traiteurs          = array();
		if ( ETR_Equipe::bureau() ) {
			$traiteurs = get_users(
				array(
					'role'           => 'traiteur',
					'search'         => '*' . $q . '*',
					'search_columns' => array( 'display_name', 'user_email', 'user_login', 'user_nicename' ),
					'number'         => 20,
				)
			);
		}
		if ( ! $demandes && ! $traiteurs ) {
			/* translators: %s : recherche. */
			echo '<div class="etr-vide etr-vide--compact"><p>' . esc_html( sprintf( __( 'Rien ne correspond à « %s ».', 'espace-traiteur' ), $q ) ) . '</p></div>';
			return;
		}
		if ( $demandes ) {
			/* translators: %s : nombre. */
			echo '<h2 class="etr-section-titre">' . esc_html__( 'Demandes', 'espace-traiteur' ) . ' <span class="etr-compteur">' . esc_html( number_format_i18n( count( $demandes ) ) ) . '</span></h2>';
			self::table_demandes( array_slice( $demandes, 0, 30 ) );
		}
		if ( $traiteurs ) {
			echo '<h2 class="etr-section-titre">' . esc_html__( 'Traiteurs', 'espace-traiteur' ) . ' <span class="etr-compteur">' . esc_html( number_format_i18n( count( $traiteurs ) ) ) . '</span></h2><ul class="etr-feuille__liste etr-recherche-globale__traiteurs">';
			foreach ( $traiteurs as $user ) {
				$tel = (string) get_user_meta( $user->ID, 'etr_telephone', true );
				echo '<li><a href="' . esc_url( self::url( array( 'vue' => 'demandes', 'traiteur' => $user->ID ) ) ) . '">' . self::icone( 'invites' ) . '<span>' . esc_html( etr_nom( $user ) ) . '<small>' . esc_html( $user->user_email . ( $tel ? ' · ' . $tel : '' ) ) . '</small></span>' . self::icone( 'suite' ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</ul>';
		}
	}

	/**
	 * Liste filtrable des demandes.
	 */
	private static function vue_demandes() {
		// phpcs:disable WordPress.Security.NonceVerification -- filtres de lecture.
		$statut   = isset( $_GET['statut'] ) ? sanitize_key( wp_unslash( $_GET['statut'] ) ) : '';
		$traiteur = isset( $_GET['traiteur'] ) ? absint( $_GET['traiteur'] ) : 0;
		$q        = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$page     = isset( $_GET['p'] ) ? max( 1, absint( $_GET['p'] ) ) : 1;
		// phpcs:enable
		$statuts = etr_statuts();
		if ( ! isset( $statuts[ $statut ] ) ) {
			$statut = '';
		}

		// Filtres traiteur + recherche, puis comptes par statut.
		list( $base, $liste ) = self::filtrer_demandes( $statut, $traiteur, $q );
		// Étape du parcours (compteurs de l'accueil) : « À préparer », « Chez le traiteur »…
		$etape   = isset( $_GET['etape'] ) ? sanitize_key( wp_unslash( $_GET['etape'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$etapes  = ETR_Parcours::filtres();
		if ( isset( $etapes[ $etape ] ) ) {
			$garder = function ( $id ) use ( $etape ) {
				return ETR_Parcours::correspond( $id, $etape );
			};
			$base   = array_values( array_filter( $base, $garder ) );
			$liste  = array_values( array_filter( $liste, $garder ) );
		} else {
			$etape = '';
		}
		$comptes              = array_fill_keys( array_keys( $statuts ), 0 );
		foreach ( $base as $id ) {
			$s = etr_get_statut( $id );
			if ( isset( $comptes[ $s ] ) ) {
				++$comptes[ $s ];
			}
		}
		$total = count( $liste );
		$pages = max( 1, (int) ceil( $total / self::PAR_PAGE ) );
		$page  = min( $page, $pages );

		$export = array_filter(
			array(
				'statut'   => $statut,
				'traiteur' => $traiteur,
				'q'        => $q,
				'etape'    => $etape,
			)
		);
		// Exports regroupés dans un petit menu : la liste des demandes remonte sur téléphone.
		$action = ! ETR_Equipe::bureau() ? '' : '<details class="etr-menu-export"><summary class="etr-btn etr-btn--discret">' . self::icone( 'telecharger' ) . '<span>' . esc_html__( 'Exporter', 'espace-traiteur' ) . '</span></summary><ul>'
			. '<li><a href="' . esc_url( self::url_export( 'demandes', $export ) ) . '">' . esc_html__( 'Les demandes (CSV)', 'espace-traiteur' ) . '<small>' . esc_html__( 'une ligne par demande, filtres appliqués', 'espace-traiteur' ) . '</small></a></li>'
			. '<li><a href="' . esc_url( self::url_export( 'articles', $export ) ) . '">' . esc_html__( 'Le détail des articles (CSV)', 'espace-traiteur' ) . '<small>' . esc_html__( 'une ligne par article demandé', 'espace-traiteur' ) . '</small></a></li>'
			. '</ul></details>';
		/* translators: %s : nombre de demandes. */
		self::entete( __( 'Demandes', 'espace-traiteur' ), sprintf( _n( '%s demande', '%s demandes', count( self::demandes() ), 'espace-traiteur' ), number_format_i18n( count( self::demandes() ) ) ), $action );

		$filtres = array_filter(
			array(
				'vue'      => 'demandes',
				'traiteur' => $traiteur,
				'q'        => $q,
				'etape'    => $etape,
			)
		);

		if ( $etape ) {
			/* translators: %s : étape. */
			echo '<p class="etr-filtre-etape">' . esc_html( sprintf( __( 'Étape : %s', 'espace-traiteur' ), $etapes[ $etape ] ) ) . ' · <a class="etr-lien" href="' . esc_url( self::url( array( 'vue' => 'demandes' ) ) ) . '">' . esc_html__( 'Voir toutes les demandes', 'espace-traiteur' ) . '</a></p>';
		}
		echo '<div class="etr-barre-outils">';
		echo '<nav class="etr-filtres" aria-label="' . esc_attr__( 'Filtrer par statut', 'espace-traiteur' ) . '"><ul>';
		echo '<li><a href="' . esc_url( self::url( $filtres ) ) . '" aria-current="' . ( '' === $statut ? 'true' : 'false' ) . '">' . esc_html__( 'Toutes', 'espace-traiteur' ) . ' <span>' . esc_html( number_format_i18n( count( $base ) ) ) . '</span></a></li>';
		foreach ( $statuts as $cle => $libelle ) {
			if ( ! $comptes[ $cle ] && $cle !== $statut ) {
				continue;
			}
			echo '<li><a href="' . esc_url( self::url( array_merge( $filtres, array( 'statut' => $cle ) ) ) ) . '" aria-current="' . ( $cle === $statut ? 'true' : 'false' ) . '">' . esc_html( $libelle ) . ' <span>' . esc_html( number_format_i18n( $comptes[ $cle ] ) ) . '</span></a></li>';
		}
		echo '</ul></nav>';

		echo '<form class="etr-recherche-gestion" method="get" action="' . esc_url( self::url() ) . '" role="search">';
		if ( ! get_option( 'permalink_structure' ) ) {
			echo '<input type="hidden" name="etr_gestion" value="1">';
		}
		echo '<input type="hidden" name="vue" value="demandes">';
		if ( $statut ) {
			echo '<input type="hidden" name="statut" value="' . esc_attr( $statut ) . '">';
		}
		if ( $etape ) {
			echo '<input type="hidden" name="etape" value="' . esc_attr( $etape ) . '">';
		}
		echo '<label class="screen-reader-text" for="etr-filtre-traiteur">' . esc_html__( 'Traiteur', 'espace-traiteur' ) . '</label>';
		echo '<select id="etr-filtre-traiteur" name="traiteur" onchange="this.form.submit()"><option value="">' . esc_html__( 'Tous les traiteurs', 'espace-traiteur' ) . '</option>';
		foreach ( get_users( array( 'role' => 'traiteur', 'orderby' => 'display_name' ) ) as $user ) {
			echo '<option value="' . (int) $user->ID . '"' . selected( $traiteur, $user->ID, false ) . '>' . esc_html( etr_nom( $user ) ) . '</option>';
		}
		echo '</select>';
		echo '<span class="etr-recherche-gestion__champ">' . self::icone( 'recherche' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<label class="screen-reader-text" for="etr-filtre-q">' . esc_html__( 'Rechercher', 'espace-traiteur' ) . '</label>';
		echo '<input type="search" id="etr-filtre-q" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Événement, lieu, n°…', 'espace-traiteur' ) . '"></span>';
		echo '<button type="submit" class="screen-reader-text">' . esc_html__( 'Rechercher', 'espace-traiteur' ) . '</button>';
		echo '</form>';
		echo '</div>';

		if ( ! $liste ) {
			echo '<div class="etr-vide etr-vide--compact"><p>' . esc_html__( 'Aucune demande ne correspond à ces filtres.', 'espace-traiteur' ) . '</p>';
			if ( $statut || $traiteur || $q || $etape ) {
				echo '<a class="etr-lien" href="' . esc_url( self::url( array( 'vue' => 'demandes' ) ) ) . '">' . esc_html__( 'Effacer les filtres', 'espace-traiteur' ) . '</a>';
			}
			echo '</div>';
			return;
		}

		self::table_demandes( array_slice( $liste, ( $page - 1 ) * self::PAR_PAGE, self::PAR_PAGE ), 'en_attente' === $statut );

		if ( $pages > 1 ) {
			$args = array_merge( $filtres, $statut ? array( 'statut' => $statut ) : array() );
			echo '<nav class="etr-pagination" aria-label="' . esc_attr__( 'Pages', 'espace-traiteur' ) . '">';
			if ( $page > 1 ) {
				echo '<a href="' . esc_url( self::url( array_merge( $args, array( 'p' => $page - 1 ) ) ) ) . '">' . self::icone( 'retour' ) . '<span>' . esc_html__( 'Précédentes', 'espace-traiteur' ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			/* translators: 1 : page courante, 2 : nombre de pages. */
			echo '<span>' . esc_html( sprintf( __( 'Page %1$s sur %2$s', 'espace-traiteur' ), number_format_i18n( $page ), number_format_i18n( $pages ) ) ) . '</span>';
			if ( $page < $pages ) {
				echo '<a href="' . esc_url( self::url( array_merge( $args, array( 'p' => $page + 1 ) ) ) ) . '"><span>' . esc_html__( 'Suivantes', 'espace-traiteur' ) . '</span>' . self::icone( 'suite' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</nav>';
		}
	}

	/**
	 * Détail d'une demande et décision.
	 *
	 * @param int $id Demande.
	 */
	private static function vue_demande( $id ) {
		$demande = get_post( $id );
		$retour  = '<a class="etr-retour" href="' . esc_url( self::url( array( 'vue' => 'demandes' ) ) ) . '">' . self::icone( 'retour' ) . '<span>' . esc_html__( 'Demandes', 'espace-traiteur' ) . '</span></a>';
		if ( ! $demande || ! self::demande_visible( $id ) ) {
			echo $retour; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<div class="etr-vide etr-vide--compact"><p>' . esc_html__( 'Cette demande n’existe pas ou a été supprimée.', 'espace-traiteur' ) . '</p></div>';
			return;
		}

		$statut = etr_get_statut( $id );
		$auteur = get_userdata( (int) $demande->post_author );
		/* translators: 1 : numéro, 2 : traiteur, 3 : date d'envoi. */
		$sous = sprintf( __( 'Demande n° %1$d de %2$s, reçue le %3$s', 'espace-traiteur' ), $id, etr_nom( $auteur ), get_the_date( '', $demande ) );
		self::entete( get_the_title( $demande ), $sous, '<div class="etr-page-entete__statut">' . etr_statut_badge( $statut ) . '</div>', $retour );

		// Fiche en onglets : Résumé, Matériel, Échanges, Finances (bureau), Historique.
		$onglets = ETR_Fiche::onglets( $id );
		$actif   = ETR_Fiche::onglet_actif( $onglets );
		ETR_Fiche::barre( $id, $onglets, $actif );

		ETR_Fiche::ouvrir( 'resume', $actif, 'etr-dossier' );
		echo '<div class="etr-dossier__principal">';
		// Parcours en sept étapes et ce que la personne doit faire maintenant (ou qui l'on attend).
		ETR_Parcours::panneau( $id );
		ETR_Fiche::prochaine_etape( $id ); // Le reste à faire du bureau (devis, acompte, incidents…).
		self::panneaux_infos( $id );
		do_action( 'etr_gestion_fiche', $id ); // Extensions (ancien emplacement).
		echo '</div><aside class="etr-dossier__cote">';
		if ( ETR_Equipe::bureau() ) {
			self::panneau_decision( $id, $statut );
		}
		/** Panneaux du résumé (dates de livraison et de reprise…). */
		do_action( 'etr_gestion_fiche_resume', $id );
		if ( ETR_Equipe::bureau() ) {
			do_action( 'etr_gestion_fiche_cote', $id ); // Extensions (ancien emplacement).
		}
		self::panneau_traiteur( $auteur );
		if ( current_user_can( 'edit_post', $id ) ) {
			echo '<p class="etr-dossier__wp"><a class="etr-lien" href="' . esc_url( get_edit_post_link( $id, 'url' ) ) . '">' . esc_html__( 'Ouvrir dans l’administration WordPress', 'espace-traiteur' ) . '</a></p>';
		}
		echo '</aside></div>';

		ETR_Fiche::ouvrir( 'materiel', $actif );
		self::panneau_materiel( $id );
		ETR_Terrain::panneaux_comptes_rendus( $id );
		/** Panneaux du matériel (volume…). */
		do_action( 'etr_gestion_fiche_materiel', $id );
		self::panneau_documents( $id );
		echo '</div>';

		ETR_Fiche::ouvrir( 'echanges', $actif );
		/** Échanges (messages avec le traiteur, avis…). */
		do_action( 'etr_gestion_fiche_echanges', $id );
		ETR_Terrain::panneau_incidents( $id );
		ETR_Terrain::panneau_notes( $id );
		echo '</div>';

		if ( isset( $onglets['argent'] ) ) {
			ETR_Fiche::ouvrir( 'argent', $actif );
			ETR_Fiche::resume_argent( $id );
			do_action( 'etr_gestion_fiche_argent_haut', $id ); // Ce qui presse avant le reste (ex. argent à régler sur une commande annulée).
			ETR_Fiche::titre_finances( 1, __( 'Fixer le prix', 'espace-traiteur' ), __( 'Le matériel suit le catalogue : ajoutez la remise et la livraison, vérifiez le total, puis enregistrez.', 'espace-traiteur' ) );
			self::panneau_tarif( $id );
			/** Finances (prix, devis, acompte, paiements en ligne, facture…). */
			do_action( 'etr_gestion_fiche_argent', $id );
			echo '</div>';
		}

		ETR_Fiche::ouvrir( 'historique', $actif );
		echo '<section class="etr-panneau"><h2 class="etr-panneau__titre">' . esc_html__( 'Historique', 'espace-traiteur' ) . '</h2>' . ETR_Historique::html( $id, 12 ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans ETR_Historique::html().
		echo '</div>';
	}

	/**
	 * Matériel demandé, avec disponibilité sur la période.
	 *
	 * @param int $id Demande.
	 */
	private static function panneau_materiel( $id ) {
		$lignes = etr_get_lignes( $id );
		echo '<section class="etr-panneau"><h2 class="etr-panneau__titre">' . esc_html__( 'Matériel demandé', 'espace-traiteur' ) . ' <span class="etr-compteur">' . esc_html( number_format_i18n( count( $lignes ) ) ) . '</span></h2>';
		if ( ! $lignes ) {
			echo '<p class="etr-muted">' . esc_html__( 'Aucun article du catalogue : voir les besoins hors catalogue ci-dessous.', 'espace-traiteur' ) . '</p></section>';
			return;
		}
		list( $debut, $fin ) = etr_periode_demande( $id );
		$reservees           = $debut ? etr_quantites_reservees( $debut, $fin, $id ) : array();
		if ( $debut ) {
			/* translators: 1 : début, 2 : fin. */
			echo '<p class="etr-muted etr-materiel__periode">' . esc_html( $debut === $fin ? sprintf( __( 'Disponibilités calculées pour le %s, hors cette demande.', 'espace-traiteur' ), etr_format_date( $debut ) ) : sprintf( __( 'Disponibilités calculées du %1$s au %2$s, hors cette demande.', 'espace-traiteur' ), etr_format_date( $debut ), etr_format_date( $fin ) ) ) . '</p>';
		}
		$manques   = 0;
		$avec_prix = ETR_Equipe::bureau(); // Prix réservés au bureau.
		$chiffrage = $avec_prix ? etr_chiffrage( $id ) : array();
		echo '<ul class="etr-lignes' . ( $avec_prix ? ' etr-lignes--prix' : '' ) . '">';
		foreach ( $lignes as $index => $ligne ) {
			$article = etr_get_article( $ligne['article_id'] );
			$dispo   = etr_disponibilite( (int) $ligne['article_id'], $reservees );
			$court   = null !== $dispo && (int) $ligne['quantite'] > $dispo;
			$manques += $court ? 1 : 0;
			echo '<li class="etr-ligne etr-ligne--gestion' . ( $court ? ' etr-ligne--manque' : '' ) . '">';
			echo ( $article && $article['image'] ) ? wp_kses_post( $article['image'] ) : '<span class="etr-article__img etr-article__img--vide">' . self::icone( 'image' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<span class="etr-ligne__nom">' . esc_html( $ligne['titre'] );
			if ( null === $dispo ) {
				echo '<span class="etr-muted">' . esc_html__( 'Stock non suivi', 'espace-traiteur' ) . '</span>';
			} elseif ( $court ) {
				/* translators: 1 : disponible, 2 : manquant. */
				echo '<span class="etr-manque">' . self::icone( 'alerte' ) . esc_html( sprintf( __( '%1$s disponibles, il en manque %2$s', 'espace-traiteur' ), number_format_i18n( $dispo ), number_format_i18n( (int) $ligne['quantite'] - $dispo ) ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				/* translators: %s : quantité disponible. */
				echo '<span class="etr-muted">' . esc_html( sprintf( __( '%s disponibles', 'espace-traiteur' ), number_format_i18n( $dispo ) ) ) . '</span>';
			}
			echo '</span>';
			echo '<span class="etr-ligne__qte">' . esc_html( number_format_i18n( $ligne['quantite'] ) ) . ( ! empty( $ligne['unite'] ) ? '<small>' . esc_html( $ligne['unite'] ) . '</small>' : '' ) . '</span>';
			if ( $avec_prix ) {
				echo etr_prix_ligne_html( $chiffrage['lignes'][ $index ], (int) $ligne['quantite'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans etr_prix_ligne_html().
			}
			echo '</li>';
		}
		echo '</ul>';
		if ( $avec_prix ) {
			echo etr_total_indicatif_html( $chiffrage ); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans etr_total_indicatif_html().
		}
		if ( $manques ) {
			echo '<p class="etr-materiel__bilan etr-materiel__bilan--manque">' . self::icone( 'alerte' ) . esc_html( // phpcs:ignore WordPress.Security.EscapeOutput -- icône statique.
				/* translators: %s : nombre d'articles. */
				sprintf( _n( '%s article n’est pas disponible en quantité suffisante sur ces dates.', '%s articles ne sont pas disponibles en quantité suffisante sur ces dates.', $manques, 'espace-traiteur' ), number_format_i18n( $manques ) )
			) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		} elseif ( $debut ) {
			echo '<p class="etr-materiel__bilan">' . self::icone( 'coche' ) . esc_html__( 'Tout le matériel est disponible sur ces dates.', 'espace-traiteur' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</section>';
	}

	/**
	 * Informations de l'événement.
	 *
	 * @param int $id Demande.
	 */
	private static function panneaux_infos( $id ) {
		$champs  = etr_champs_demande();
		$groupes = array(
			__( 'Événement', 'espace-traiteur' )            => array( 'date_evenement', 'nb_invites', 'lieu', 'contact' ),
			__( 'Livraison et reprise', 'espace-traiteur' ) => array( 'date_livraison', 'date_reprise' ),
		);
		$deja    = array_merge( array( 'evenement' ), ...array_values( $groupes ) );
		$autres  = array_filter(
			array_diff( array_keys( $champs ), $deja ),
			function ( $cle ) use ( $id ) {
				return '' !== (string) get_post_meta( $id, '_etr_' . $cle, true );
			}
		);
		if ( $autres ) {
			$groupes[ __( 'Compléments', 'espace-traiteur' ) ] = $autres;
		}
		echo '<div class="etr-dossier__infos">';
		foreach ( $groupes as $titre => $cles ) {
			echo '<section class="etr-panneau"><h2 class="etr-panneau__titre">' . esc_html( $titre ) . '</h2><dl class="etr-details' . ( count( $cles ) > 2 && __( 'Compléments', 'espace-traiteur' ) === $titre ? ' etr-details--empile' : '' ) . '">';
			foreach ( $cles as $cle ) {
				if ( isset( $champs[ $cle ] ) ) {
					echo '<div><dt>' . esc_html( $champs[ $cle ]['label'] ) . '</dt><dd>' . etr_valeur_affichee( $id, $cle, $champs[ $cle ]['type'] ) . '</dd></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
			}
			echo '</dl></section>';
		}
		echo '</div>';
	}

	/**
	 * Formulaire de décision : statut et message au traiteur.
	 *
	 * @param int    $id     Demande.
	 * @param string $statut Statut actuel.
	 */
	private static function panneau_decision( $id, $statut ) {
		$aides = array(
			'en_attente' => __( 'Reçue, pas encore étudiée.', 'espace-traiteur' ),
			'validee'    => __( 'Le matériel est réservé.', 'espace-traiteur' ),
			'refusee'    => __( 'Le matériel est libéré.', 'espace-traiteur' ),
			'livree'     => __( 'Le matériel est chez le traiteur.', 'espace-traiteur' ),
			'cloturee'   => ETR_Modules::actif( 'facture' ) ? __( 'Facture payée, dossier terminé.', 'espace-traiteur' ) : __( 'Matériel repris, dossier terminé.', 'espace-traiteur' ),
			'annulee'    => __( 'Annulée, le matériel est libéré.', 'espace-traiteur' ),
		);
		// Sur téléphone, ce panneau s'ouvre en feuille depuis la barre d'action du bas (app.js).
		echo '<form class="etr-panneau etr-decision" method="post" action="' . esc_url( self::url_demande( $id ) ) . '" data-feuille="' . esc_attr__( 'Changer le statut', 'espace-traiteur' ) . '">';
		wp_nonce_field( 'etr_gestion_decision_' . $id, 'etr_nonce' );
		echo '<input type="hidden" name="etr_gestion_action" value="decision"><input type="hidden" name="demande_id" value="' . (int) $id . '">';
		echo '<fieldset><legend class="etr-panneau__titre">' . esc_html__( 'Statut', 'espace-traiteur' ) . '</legend>';
		echo '<div class="etr-decision__choix">';
		$permis = array_merge( array( $statut ), etr_transitions_statut( $statut ) ); // Le statut actuel et ses suites possibles.
		foreach ( etr_statuts() as $cle => $libelle ) {
			if ( ! in_array( $cle, $permis, true ) ) {
				continue;
			}
			echo '<label class="etr-decision__option etr-decision__option--' . esc_attr( $cle ) . '"><input type="radio" name="etr_statut" value="' . esc_attr( $cle ) . '"' . checked( $statut, $cle, false ) . '>';
			echo '<span class="etr-decision__puce" aria-hidden="true"></span><span><strong>' . esc_html( $libelle ) . '</strong><small>' . esc_html( isset( $aides[ $cle ] ) ? $aides[ $cle ] : '' ) . '</small></span></label>';
		}
		echo '</div>';
		if ( in_array( $statut, array( 'validee', 'livree' ), true ) ) {
			echo '<p class="etr-muted">' . esc_html__( 'La livraison et la reprise se font depuis l’application (livrer, reprendre le matériel) : le statut suit tout seul.', 'espace-traiteur' ) . '</p>';
		}
		echo '</fieldset>';
		if ( 'en_attente' === $statut && ETR_Modules::actif( 'devis' ) && ! ETR_Devis::devis( $id ) ) {
			$reserves = ETR_Devis::reserves_prix( $id );
			if ( $reserves ) {
				/* translators: %s : raisons. */
				echo '<p class="etr-muted etr-decision__devis">' . esc_html( sprintf( __( 'Le devis ne part pas avec la validation : %s. Fixez d’abord le prix (onglet Finances).', 'espace-traiteur' ), implode( ', ', $reserves ) ) ) . '</p>';
			} else {
				echo '<label class="etr-case etr-decision__devis"><input type="checkbox" name="etr_devis" value="1" checked><span>' . esc_html__( 'En validant, envoyer aussi le devis (un seul e-mail au traiteur)', 'espace-traiteur' ) . '</span></label>';
			}
		}
		echo '<div class="etr-champ"><label for="etr-reponse">' . esc_html__( 'Message au traiteur', 'espace-traiteur' ) . ' <span class="etr-champ__option">' . esc_html__( '(facultatif)', 'espace-traiteur' ) . '</span></label>';
		echo '<textarea id="etr-reponse" name="etr_reponse" rows="4" placeholder="' . esc_attr__( 'Précisions sur la livraison, article remplacé…', 'espace-traiteur' ) . '">' . esc_textarea( (string) get_post_meta( $id, '_etr_reponse', true ) ) . '</textarea></div>';
		echo '<p class="etr-muted">' . esc_html__( 'Le traiteur voit ce message dans son espace. S’il change de statut, il reçoit aussi un e-mail.', 'espace-traiteur' ) . '</p>';
		echo '<button type="submit" class="etr-btn etr-btn--plein">' . esc_html__( 'Enregistrer', 'espace-traiteur' ) . '</button>';
		echo '</form>';
	}

	/**
	 * Remise et frais de livraison.
	 *
	 * @param int $id Demande.
	 */
	private static function panneau_tarif( $id ) {
		$tarif = etr_tarif( $id );
		$ch    = etr_chiffrage( $id );
		$euros = function ( $m ) {
			return number_format_i18n( $m, 2 ) . "\xc2\xa0€";
		};
		$liv   = null === $tarif['livraison'] ? __( 'à chiffrer', 'espace-traiteur' ) : ( $tarif['livraison'] ? '+ ' . $euros( $tarif['livraison'] ) : __( 'offertes', 'espace-traiteur' ) );
		$ferme = etr_raison_tarif_ferme( $id );
		if ( '' !== $ferme ) {
			// Prix figé : lecture seule, avec la raison.
			echo '<section class="etr-panneau etr-tarif etr-tarif--ferme"><h2 class="etr-panneau__titre">' . esc_html__( 'Prix de la location', 'espace-traiteur' ) . '</h2>';
			echo '<ul class="etr-liste-simple">';
			/* translators: %s : pourcentage. */
			echo '<li>' . esc_html( $tarif['remise_pct'] ? sprintf( __( 'Remise : %s %%', 'espace-traiteur' ), number_format_i18n( $tarif['remise_pct'], fmod( $tarif['remise_pct'], 1 ) ? 2 : 0 ) ) : __( 'Sans remise', 'espace-traiteur' ) ) . '</li>';
			/* translators: %s : livraison. */
			echo '<li>' . esc_html( sprintf( __( 'Livraison et reprise : %s', 'espace-traiteur' ), $liv ) ) . '</li>';
			foreach ( etr_lignes_libres( $id ) as $l ) {
				echo '<li>' . esc_html( sprintf( '%1$s × %2$s', $l['libelle'], number_format_i18n( $l['quantite'] ) ) ) . '</li>';
			}
			echo '</ul><p class="etr-muted">' . esc_html( $ferme ) . '</p></section>';
			return;
		}
		echo '<form class="etr-panneau etr-tarif" method="post" action="' . esc_url( self::url_demande( $id ) ) . '" data-feuille="' . esc_attr__( 'Prix de la location', 'espace-traiteur' ) . '" data-tarif data-sous-total="' . esc_attr( (string) $ch['sous_total'] ) . '">';
		wp_nonce_field( 'etr_gestion_tarif_' . $id, 'etr_nonce' );
		echo '<input type="hidden" name="etr_gestion_action" value="tarif"><input type="hidden" name="demande_id" value="' . (int) $id . '">';
		echo '<h2 class="etr-panneau__titre">' . esc_html__( 'Prix de la location', 'espace-traiteur' ) . '</h2>';
		echo '<div class="etr-tarif__calcul">';
		// Matériel : prix du catalogue, non modifiable ici.
		echo '<div class="etr-tarif__ligne"><span class="etr-tarif__libelle">' . esc_html__( 'Matériel', 'espace-traiteur' ) . '<small>' . esc_html( $ch['sans_prix'] ? sprintf( /* translators: %s : nombre d'articles. */ _n( 'prix du catalogue · %s article sans prix', 'prix du catalogue · %s articles sans prix', $ch['sans_prix'], 'espace-traiteur' ), number_format_i18n( $ch['sans_prix'] ) ) : __( 'prix du catalogue', 'espace-traiteur' ) ) . '</small></span><output class="etr-tarif__montant">' . esc_html( $euros( $ch['sous_total'] ) ) . '</output></div>';
		// Remise.
		echo '<div class="etr-tarif__ligne"><label class="etr-tarif__libelle" for="etr-remise">' . esc_html__( 'Remise', 'espace-traiteur' ) . '<small>' . esc_html__( 'sur le matériel, en %', 'espace-traiteur' ) . '</small></label><span class="etr-saisie-unite etr-tarif__saisie"><input type="text" inputmode="decimal" id="etr-remise" name="etr_remise_pct" value="' . esc_attr( $tarif['remise_pct'] ? str_replace( '.', ',', (string) $tarif['remise_pct'] ) : '' ) . '" placeholder="0"><span aria-hidden="true">%</span></span><output class="etr-tarif__montant" data-tarif-remise>' . esc_html( $ch['remise'] ? '− ' . $euros( $ch['remise'] ) : '—' ) . '</output></div>';
		// Livraison et reprise, avec le prix conseillé juste dessous.
		echo '<div class="etr-tarif__ligne"><label class="etr-tarif__libelle" for="etr-livraison">' . esc_html__( 'Livraison et reprise', 'espace-traiteur' ) . '<small>' . esc_html__( 'vide = à chiffrer, 0 = offertes', 'espace-traiteur' ) . '</small></label><span class="etr-saisie-unite etr-tarif__saisie"><input type="text" inputmode="decimal" id="etr-livraison" name="etr_frais_livraison" value="' . esc_attr( null === $tarif['livraison'] ? '' : str_replace( '.', ',', (string) $tarif['livraison'] ) ) . '" placeholder="—"><span aria-hidden="true">€</span></span><output class="etr-tarif__montant" data-tarif-livraison>' . esc_html( $liv ) . '</output></div>';
		do_action( 'etr_gestion_tarif_estimation', $id ); // Prix conseillé de la livraison (bureau seulement).
		self::prestations_libres( $id, $ch );
		echo '<div class="etr-tarif__ligne etr-tarif__ligne--total"><span class="etr-tarif__libelle">' . esc_html__( 'Total de la location', 'espace-traiteur' ) . '</span><output class="etr-tarif__montant" data-tarif-total>' . esc_html( $euros( $ch['total'] ) ) . '</output></div>';
		echo '</div>';
		echo '<div class="etr-tarif__pied"><button type="submit" class="etr-btn">' . esc_html__( 'Enregistrer le prix', 'espace-traiteur' ) . '</button><span class="etr-tarif__etat" data-tarif-etat aria-live="polite"></span></div>';
		echo '<p class="etr-muted etr-tarif__aide">' . esc_html__( 'Le traiteur voit ce prix dans son espace (si les prix sont affichés) et sur le devis.', 'espace-traiteur' ) . '</p>';
		echo '</form>';
	}

	/**
	 * Prestations libres (montage, nappage, personnel…) : lignes libellé, quantité, prix unitaire.
	 * Une ligne vide est toujours proposée ; « Ajouter » en crée d'autres (app.js).
	 *
	 * @param int   $id Demande.
	 * @param array $ch Chiffrage.
	 */
	private static function prestations_libres( $id, $ch ) {
		$euros  = function ( $m ) {
			return number_format_i18n( $m, 2 ) . "\xc2\xa0€";
		};
		$lignes = etr_lignes_libres( $id );
		$ligne  = function ( $i, $l ) {
			$pu = $l['unitaire'] ? number_format( (float) $l['unitaire'], 2, ',', '' ) : '';
			return '<li class="etr-prestation"><input type="text" name="libres[' . $i . '][libelle]" value="' . esc_attr( $l['libelle'] ) . '" placeholder="' . esc_attr__( 'Montage, nappage, personnel…', 'espace-traiteur' ) . '" maxlength="120" aria-label="' . esc_attr__( 'Prestation', 'espace-traiteur' ) . '">'
				. '<input type="number" name="libres[' . $i . '][quantite]" value="' . (int) $l['quantite'] . '" min="1" max="999" inputmode="numeric" aria-label="' . esc_attr__( 'Quantité', 'espace-traiteur' ) . '">'
				. '<input type="text" name="libres[' . $i . '][unitaire]" value="' . esc_attr( $pu ) . '" placeholder="0,00" inputmode="decimal" aria-label="' . esc_attr__( 'Prix unitaire (€)', 'espace-traiteur' ) . '">'
				. '<button type="button" class="etr-btn etr-btn--discret etr-btn--icone" data-retirer-prestation aria-label="' . esc_attr__( 'Retirer cette prestation', 'espace-traiteur' ) . '">×</button></li>';
		};
		echo '<div class="etr-tarif__prestations" data-prestations>';
		echo '<div class="etr-tarif__ligne"><span class="etr-tarif__libelle">' . esc_html__( 'Prestations', 'espace-traiteur' ) . '<small>' . esc_html__( 'montage, nappage, personnel… ajoutées au devis et à la facture', 'espace-traiteur' ) . '</small></span><output class="etr-tarif__montant" data-tarif-prestations>' . esc_html( $ch['total_libres'] ? '+ ' . $euros( $ch['total_libres'] ) : '—' ) . '</output></div>';
		echo '<ul class="etr-prestations" data-liste-prestations>';
		foreach ( $lignes as $i => $l ) {
			echo $ligne( $i, $l ); // phpcs:ignore WordPress.Security.EscapeOutput -- champs échappés dans la fonction.
		}
		echo $ligne( count( $lignes ), array( 'libelle' => '', 'quantite' => 1, 'unitaire' => 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</ul>';
		echo '<template data-modele-prestation>' . $ligne( '__N__', array( 'libelle' => '', 'quantite' => 1, 'unitaire' => 0 ) ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<button type="button" class="etr-btn etr-btn--discret" data-ajouter-prestation>+ ' . esc_html__( 'Ajouter une prestation', 'espace-traiteur' ) . '</button>';
		echo '</div>';
	}

	/**
	 * Bons imprimables.
	 *
	 * @param int $id Demande.
	 */
	private static function panneau_documents( $id ) {
		echo '<section class="etr-panneau etr-documents"><h2 class="etr-panneau__titre">' . esc_html__( 'Documents à imprimer', 'espace-traiteur' ) . '</h2><ul>';
		$aides = array(
			'preparation' => __( 'Liste à cocher pour l’entrepôt', 'espace-traiteur' ),
			'retour'      => __( 'Casse et manquants à la reprise', 'espace-traiteur' ),
		);
		foreach ( ETR_Bons::types() as $type => $libelle ) {
			$url = self::url(
				array(
					'vue'  => 'bon',
					'id'   => $id,
					'type' => $type,
				)
			);
			echo '<li><a class="etr-documents__lien" href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><strong>' . esc_html( $libelle ) . '</strong><small>' . esc_html( $aides[ $type ] ) . '</small><span class="screen-reader-text"> ' . esc_html__( '(nouvel onglet)', 'espace-traiteur' ) . '</span></a></li>';
		}
		echo '</ul></section>';
	}

	/**
	 * Coordonnées du traiteur.
	 *
	 * @param WP_User|false $user Traiteur.
	 */
	private static function panneau_traiteur( $user ) {
		if ( ! $user ) {
			return;
		}
		$tel     = (string) get_user_meta( $user->ID, 'etr_telephone', true );
		$contact = (string) get_user_meta( $user->ID, 'etr_contact', true );
		echo '<section class="etr-panneau etr-fiche"><h2 class="etr-panneau__titre">' . esc_html( etr_nom( $user ) ) . '</h2>';
		if ( $contact ) {
			echo '<p class="etr-muted">' . esc_html( $contact ) . '</p>';
		}
		echo '<ul class="etr-fiche__coord">';
		echo '<li>' . self::icone( 'courriel' ) . '<a class="etr-lien" href="mailto:' . esc_attr( $user->user_email ) . '">' . esc_html( $user->user_email ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( $tel ) {
			echo '<li>' . self::icone( 'telephone' ) . '<a class="etr-lien" href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $tel ) ) . '">' . esc_html( $tel ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</ul>';
		$nb = count_user_posts( $user->ID, 'etr_demande' );
		/* translators: %s : nombre de demandes. */
		echo '<a class="etr-lien" href="' . esc_url( self::url( array( 'vue' => 'demandes', 'traiteur' => $user->ID ) ) ) . '">' . esc_html( sprintf( _n( 'Voir sa demande', 'Voir ses %s demandes', $nb, 'espace-traiteur' ), number_format_i18n( $nb ) ) ) . '</a>';
		echo '</section>';
	}
}
