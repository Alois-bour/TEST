<?php
/**
 * Interface de l'administration WordPress : bandeau commun à tous les écrans de l'extension
 * (nom, navigation entre écrans, accès à l'application), filtres par statut sur la liste des
 * demandes, onglets des Réglages.
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Habillage de l'administration.
 */
class ETR_Admin_UI {

	/**
	 * Un onglet de Réglages est ouvert (tableau en cours).
	 *
	 * @var bool
	 */
	private static $ouvert = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'in_admin_header', array( __CLASS__, 'bandeau' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'classe_corps' ) );
		add_filter( 'views_edit-etr_demande', array( __CLASS__, 'vues_demandes' ) );
		add_filter( 'manage_etr_demande_posts_columns', array( __CLASS__, 'colonne_date' ), 20 );
		add_action( 'manage_etr_demande_posts_custom_column', array( __CLASS__, 'contenu_colonne_date' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'action_ouvrir' ), 20, 2 );
		add_filter( 'manage_etr_article_posts_columns', array( __CLASS__, 'sans_date' ), 20 );
		add_filter( 'manage_etr_pack_posts_columns', array( __CLASS__, 'sans_date' ), 20 );

		// Fiche d'une demande.
		add_action( 'edit_form_top', array( __CLASS__, 'resume_demande' ) );
		add_action( 'add_meta_boxes_etr_demande', array( __CLASS__, 'boite_enregistrer' ), 20 );
		add_filter( 'enter_title_here', array( __CLASS__, 'titre_demande' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'forcer_publication' ), 10, 2 );

		// Catégories : le menu de l'extension reste déplié et « Catégories » y est repéré.
		add_filter( 'parent_file', array( __CLASS__, 'menu_parent' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'menu_sous_menu' ) );
	}

	/**
	 * Écran des catégories : rattaché au menu « Espace traiteur ».
	 *
	 * @param string $parent Menu parent.
	 * @return string
	 */
	public static function menu_parent( $parent ) {
		global $taxonomy;
		return isset( $taxonomy ) && 'etr_categorie' === $taxonomy ? 'edit.php?post_type=etr_demande' : $parent;
	}

	/**
	 * Écran des catégories : entrée de sous-menu repérée.
	 *
	 * @param string|null $fichier Sous-menu.
	 * @return string|null
	 */
	public static function menu_sous_menu( $fichier ) {
		global $taxonomy;
		return isset( $taxonomy ) && 'etr_categorie' === $taxonomy ? 'edit-tags.php?taxonomy=etr_categorie&post_type=etr_article' : $fichier;
	}

	/**
	 * Une demande enregistrée depuis la fiche reste publiée (c'est ainsi que le traiteur la voit) :
	 * brouillon, en attente de relecture et publication programmée n'ont pas de sens ici.
	 *
	 * @param array $donnees Données du contenu.
	 * @param array $brut    Données reçues.
	 * @return array
	 */
	public static function forcer_publication( $donnees, $brut ) {
		if ( isset( $donnees['post_type'] ) && 'etr_demande' === $donnees['post_type'] && ! empty( $brut['ID'] ) && in_array( $donnees['post_status'], array( 'draft', 'pending', 'future' ), true ) ) {
			$donnees['post_status'] = 'publish';
			if ( 'future' === $brut['post_status'] ) {
				$donnees['post_date']     = current_time( 'mysql' );
				$donnees['post_date_gmt'] = current_time( 'mysql', true );
			}
		}
		return $donnees;
	}

	/**
	 * Invite du champ titre.
	 *
	 * @param string  $texte Texte.
	 * @param WP_Post $post  Contenu.
	 * @return string
	 */
	public static function titre_demande( $texte, $post ) {
		return $post && 'etr_demande' === $post->post_type ? __( 'Nom de l’événement', 'espace-traiteur' ) : $texte;
	}

	/**
	 * « Publier » devient « Enregistrer » : une demande n'est ni publiée ni programmée, seul son
	 * statut compte (boîte « Statut et réponse »). Les lignes Statut, Visibilité et Date sont masquées.
	 */
	public static function boite_enregistrer() {
		remove_meta_box( 'submitdiv', 'etr_demande', 'side' );
		add_meta_box( 'submitdiv', __( 'Enregistrer', 'espace-traiteur' ), 'post_submit_meta_box', 'etr_demande', 'side', 'high', array( '__back_compat_meta_box' => true ) );
	}

	/**
	 * Résumé en tête de la fiche : statut, traiteur, dates, articles, accès à l'application.
	 *
	 * @param WP_Post $post Demande.
	 */
	public static function resume_demande( $post ) {
		if ( ! $post || 'etr_demande' !== $post->post_type || 'auto-draft' === $post->post_status ) {
			return;
		}
		$id      = (int) $post->ID;
		$user    = get_userdata( (int) $post->post_author );
		$periode = etr_periode_demande( $id );
		$total   = 0;
		foreach ( etr_get_lignes( $id ) as $ligne ) {
			$total += (int) $ligne['quantite'];
		}
		$evenement = (string) get_post_meta( $id, '_etr_date_evenement', true );
		$jours     = etr_date_valide( $evenement ) ? (int) floor( ( strtotime( $evenement . ' 12:00:00 UTC' ) - strtotime( current_time( 'Y-m-d' ) . ' 12:00:00 UTC' ) ) / DAY_IN_SECONDS ) : null;
		$delai     = null === $jours ? '' : ( $jours < 0 ? __( 'passé', 'espace-traiteur' ) : ( 0 === $jours ? __( 'aujourd’hui', 'espace-traiteur' ) : sprintf( /* translators: %s : nombre de jours. */ _n( 'dans %s jour', 'dans %s jours', $jours, 'espace-traiteur' ), number_format_i18n( $jours ) ) ) );
		$faits     = array(
			array( __( 'Traiteur', 'espace-traiteur' ), $user ? etr_nom( $user ) : '—', $user ? $user->user_email : '' ),
			array( __( 'Événement', 'espace-traiteur' ), $evenement ? etr_format_date( $evenement ) : '—', $delai ),
			array( __( 'Livraison', 'espace-traiteur' ), $periode[0] ? etr_format_date( $periode[0] ) : '—', '' ),
			array( __( 'Reprise', 'espace-traiteur' ), $periode[1] ? etr_format_date( $periode[1] ) : '—', '' ),
			array( __( 'Articles', 'espace-traiteur' ), number_format_i18n( $total ), '' ),
		);
		if ( 'publish' !== $post->post_status ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Cette demande n’est pas publiée : le traiteur ne la voit pas. Elle sera publiée au prochain enregistrement.', 'espace-traiteur' ) . '</p></div>';
		}
		echo '<div class="etr-fiche-resume"><div class="etr-fiche-resume__tete">';
		echo etr_statut_badge( etr_get_statut( $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans etr_statut_badge().
		echo '<span class="etr-fiche-resume__ref">' . esc_html( sprintf( /* translators: %d : numéro. */ __( 'Demande n° %d', 'espace-traiteur' ), $id ) ) . '</span>';
		echo '<a class="button button-primary etr-fiche-resume__app" href="' . esc_url( ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ouvrir dans l’application', 'espace-traiteur' ) . ' <span aria-hidden="true">↗</span></a>';
		echo '</div><dl class="etr-fiche-resume__faits">';
		foreach ( $faits as $fait ) {
			echo '<div><dt>' . esc_html( $fait[0] ) . '</dt><dd>' . esc_html( $fait[1] ) . ( $fait[2] ? '<small>' . esc_html( $fait[2] ) . '</small>' : '' ) . '</dd></div>';
		}
		echo '</dl></div>';
	}

	/**
	 * Catalogue : la date de publication d'un article n'apporte rien.
	 *
	 * @param array $colonnes Colonnes.
	 * @return array
	 */
	public static function sans_date( $colonnes ) {
		unset( $colonnes['date'] );
		return $colonnes;
	}

	/**
	 * L'écran courant est-il un écran de l'extension ?
	 *
	 * @return string Clé de navigation (demandes, catalogue, packs, reglages, fonctions, sante, categories), ou ''.
	 */
	private static function ecran() {
		$ecran = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $ecran ) {
			return '';
		}
		$correspondances = array(
			'etr_demande_page_etr-reglages'  => 'reglages',
			'etr_demande_page_etr-fonctions' => 'fonctions',
			'etr_demande_page_etr-sante'     => 'sante',
			'etr_demande_page_etr-traiteurs' => 'traiteurs',
		);
		if ( isset( $correspondances[ $ecran->id ] ) ) {
			return $correspondances[ $ecran->id ];
		}
		if ( 'etr_categorie' === $ecran->taxonomy ) {
			return etr_source_woocommerce() ? '' : 'categories'; // Avant le type de contenu : cet écran est rattaché aux articles.
		}
		$types = array(
			'etr_demande' => 'demandes',
			'etr_article' => 'catalogue',
			'etr_pack'    => 'packs',
		);
		if ( isset( $types[ $ecran->post_type ] ) ) {
			return $types[ $ecran->post_type ];
		}
		return '';
	}

	/**
	 * Classe du corps de page sur les écrans de l'extension.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function classe_corps( $classes ) {
		return self::ecran() ? $classes . ' etr-admin-ui' : $classes;
	}

	/**
	 * Feuilles de style et scripts.
	 */
	public static function assets() {
		if ( ! self::ecran() ) {
			return;
		}
		wp_enqueue_style( 'espace-traiteur-admin', ETR_URL . 'assets/css/admin-ui.css', array(), ETR_VERSION );
		wp_enqueue_script( 'espace-traiteur-admin', ETR_URL . 'assets/js/admin-ui.js', array(), ETR_VERSION, true );
	}

	/**
	 * Bandeau commun : nom, navigation, application.
	 */
	public static function bandeau() {
		$actif = self::ecran();
		if ( ! $actif || ! current_user_can( 'gerer_espace_traiteur' ) ) {
			return;
		}
		$liens = array(
			'demandes'  => array( admin_url( 'edit.php?post_type=etr_demande' ), __( 'Demandes', 'espace-traiteur' ) ),
			'traiteurs' => array( admin_url( 'edit.php?post_type=etr_demande&page=etr-traiteurs' ), __( 'Traiteurs', 'espace-traiteur' ) ),
			'catalogue' => array( admin_url( 'edit.php?post_type=etr_article' ), __( 'Catalogue', 'espace-traiteur' ) ),
			'packs'     => array( admin_url( 'edit.php?post_type=etr_pack' ), __( 'Packs', 'espace-traiteur' ) ),
			'categories' => array( admin_url( 'edit-tags.php?taxonomy=etr_categorie&post_type=etr_article' ), __( 'Catégories', 'espace-traiteur' ) ),
			'reglages'  => array( admin_url( 'edit.php?post_type=etr_demande&page=etr-reglages' ), __( 'Réglages', 'espace-traiteur' ) ),
			'fonctions' => array( admin_url( 'edit.php?post_type=etr_demande&page=etr-fonctions' ), __( 'Fonctions', 'espace-traiteur' ) ),
			'sante'     => array( admin_url( 'edit.php?post_type=etr_demande&page=etr-sante' ), __( 'Santé', 'espace-traiteur' ) ),
		);
		if ( etr_source_woocommerce() ) {
			unset( $liens['catalogue'], $liens['packs'], $liens['categories'] ); // Le catalogue est celui de WooCommerce.
			if ( ETR_Modules::actif( 'packs' ) ) {
				$liens['packs'] = array( admin_url( 'edit.php?post_type=etr_pack' ), __( 'Packs', 'espace-traiteur' ) );
			}
		}
		if ( ! ETR_Modules::actif( 'packs' ) ) {
			unset( $liens['packs'] );
		}
		echo '<div class="etr-bandeau" style="--etr-bandeau:' . esc_attr( ETR_Apparence::barre( 'equipe' ) ) . '">';
		echo '<span class="etr-bandeau__nom">' . esc_html__( 'Espace traiteur', 'espace-traiteur' ) . '<small>' . esc_html( ETR_VERSION ) . '</small></span>';
		echo '<nav class="etr-bandeau__nav" aria-label="' . esc_attr__( 'Espace traiteur', 'espace-traiteur' ) . '">';
		foreach ( $liens as $cle => $lien ) {
			echo '<a href="' . esc_url( $lien[0] ) . '"' . ( $cle === $actif ? ' aria-current="page"' : '' ) . '>' . esc_html( $lien[1] ) . '</a>';
		}
		echo '</nav>';
		echo '<a class="etr-bandeau__app" href="' . esc_url( ETR_Gestion::url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ouvrir l’application', 'espace-traiteur' ) . ' <span aria-hidden="true">↗</span></a>';
		echo '</div>';
	}

	/* ------------------------------------------------------------------ */
	/* Liste des demandes                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Filtres de la liste : un par statut, avec le nombre de demandes (à la place de « Tous | Publiés »).
	 *
	 * @param array $vues Vues de WordPress.
	 * @return array
	 */
	public static function vues_demandes( $vues ) {
		$courant = isset( $_GET['etr_statut'] ) ? sanitize_key( wp_unslash( $_GET['etr_statut'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$base    = admin_url( 'edit.php?post_type=etr_demande' );
		$total   = (int) wp_count_posts( 'etr_demande' )->publish;
		$nouvelles = array(
			'all' => '<a href="' . esc_url( $base ) . '"' . ( '' === $courant ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html__( 'Toutes', 'espace-traiteur' ) . ' <span class="count">(' . esc_html( number_format_i18n( $total ) ) . ')</span></a>',
		);
		foreach ( etr_statuts() as $slug => $libelle ) {
			$n = (int) ( new WP_Query(
				array(
					'post_type'      => 'etr_demande',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => '_etr_statut', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'     => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			) )->found_posts;
			if ( ! $n && $courant !== $slug ) {
				continue;
			}
			$nouvelles[ 'etr-' . $slug ] = '<a href="' . esc_url( add_query_arg( 'etr_statut', $slug, $base ) ) . '"' . ( $courant === $slug ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $libelle ) . ' <span class="count">(' . esc_html( number_format_i18n( $n ) ) . ')</span></a>';
		}
		foreach ( array( 'trash', 'draft', 'pending', 'private', 'future' ) as $cle ) {
			if ( isset( $vues[ $cle ] ) ) {
				$nouvelles[ $cle ] = $vues[ $cle ]; // Corbeille et autres, s'il y en a.
			}
		}
		return $nouvelles;
	}

	/**
	 * Colonne « Envoyée le » : date lisible, sans « Publié ».
	 *
	 * @param array $colonnes Colonnes.
	 * @return array
	 */
	public static function colonne_date( $colonnes ) {
		if ( isset( $colonnes['date'] ) ) {
			$colonnes['etr_envoyee'] = $colonnes['date'];
			unset( $colonnes['date'] );
		}
		return $colonnes;
	}

	/**
	 * Contenu de la colonne « Envoyée le ».
	 *
	 * @param string $colonne Colonne.
	 * @param int    $post_id Demande.
	 */
	public static function contenu_colonne_date( $colonne, $post_id ) {
		if ( 'etr_envoyee' !== $colonne ) {
			return;
		}
		$t = (int) get_post_time( 'U', true, $post_id );
		echo '<time datetime="' . esc_attr( wp_date( 'c', $t ) ) . '" title="' . esc_attr( wp_date( 'j F Y H:i', $t ) ) . '">' . esc_html( human_time_diff( $t ) ? sprintf( /* translators: %s : durée. */ __( 'il y a %s', 'espace-traiteur' ), human_time_diff( $t ) ) : '' ) . '</time><br><small class="etr-discret">' . esc_html( wp_date( 'j M Y', $t ) ) . '</small>';
	}

	/**
	 * Lien « Ouvrir dans l'application » sur chaque ligne.
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Demande.
	 * @return array
	 */
	public static function action_ouvrir( $actions, $post ) {
		if ( 'etr_demande' === $post->post_type ) {
			$actions['etr_app'] = '<a href="' . esc_url( ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $post->ID ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ouvrir dans l’application', 'espace-traiteur' ) . '</a>';
		}
		return $actions;
	}

	/* ------------------------------------------------------------------ */
	/* Onglets des Réglages                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Ouvre un onglet (ferme le précédent) : une section et son tableau de champs.
	 *
	 * @param string        $id       Identifiant (adresse #id).
	 * @param string        $titre    Titre de l'onglet.
	 * @param callable|null $intro    Contenu avant le tableau (facultatif).
	 */
	public static function onglet( $id, $titre, $intro = null ) {
		self::onglet_fin();
		echo '<section class="etr-onglet" id="etr-onglet-' . esc_attr( $id ) . '" data-titre="' . esc_attr( $titre ) . '">';
		if ( $intro ) {
			call_user_func( $intro );
		}
		echo '<table class="form-table" role="presentation"><tbody>';
		self::$ouvert = true;
	}

	/**
	 * Ferme l'onglet ouvert.
	 */
	public static function onglet_fin() {
		if ( self::$ouvert ) {
			echo '</tbody></table></section>';
			self::$ouvert = false;
		}
	}

	/**
	 * Section d'onglet hors formulaire (contenu libre, sans bouton « Enregistrer »).
	 *
	 * @param string   $id     Identifiant.
	 * @param string   $titre  Titre de l'onglet.
	 * @param callable $rendu  Contenu.
	 */
	public static function section_libre( $id, $titre, $rendu ) {
		echo '<section class="etr-onglet" id="etr-onglet-' . esc_attr( $id ) . '" data-titre="' . esc_attr( $titre ) . '" data-sans-enregistrer>';
		call_user_func( $rendu );
		echo '</section>';
	}

	/**
	 * Barre d'enregistrement : reste visible en bas de l'écran.
	 */
	public static function barre_enregistrer() {
		echo '<div class="etr-barre-enregistrer" data-etr-barre><span class="etr-barre-enregistrer__etat" data-etr-etat hidden>' . esc_html__( 'Modifications non enregistrées', 'espace-traiteur' ) . '</span>';
		submit_button( __( 'Enregistrer les modifications', 'espace-traiteur' ), 'primary', 'submit', false );
		echo '</div>';
	}
}
