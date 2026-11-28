<?php
/**
 * Désinstallation (suppression de l'extension depuis l'administration).
 *
 * Toujours retirés : rôles et capacités, réglages et options de l'extension,
 * verrous, données temporaires, tâches planifiées, appareils de notification,
 * clés Face ID et autres données techniques des comptes.
 *
 * Gardés par défaut (historique, factures à conserver 10 ans) : demandes,
 * devis, factures, contrats, catalogue, packs, catégories, page « Espace
 * traiteur », photos et signatures, informations des profils traiteurs.
 * Effacés aussi si « Tout effacer à la désinstallation » est coché dans les
 * Réglages. Les comptes des utilisateurs ne sont jamais supprimés.
 *
 * @package EspaceTraiteur
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Lus avant d'effacer les options.
$etr_tout_effacer = '1' === (string) get_option( 'etr_tout_effacer', '0' );
$etr_page_id      = (int) get_option( 'etr_page_id' );

if ( $etr_tout_effacer ) {
	// Demandes (devis, factures, contrats), articles du catalogue, packs.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$etr_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( 'etr_demande', 'etr_article', 'etr_pack' )" );
	foreach ( $etr_ids as $etr_id ) {
		wp_delete_post( (int) $etr_id, true );
	}

	// Page « Espace traiteur » créée à l'activation.
	if ( $etr_page_id && 'page' === get_post_type( $etr_page_id ) ) {
		wp_delete_post( $etr_page_id, true );
	}

	// Catégories du catalogue (taxonomie non enregistrée pendant la désinstallation).
	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$etr_termes = $wpdb->get_results( $wpdb->prepare( "SELECT term_taxonomy_id, term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'etr_categorie' ) );
	foreach ( $etr_termes as $etr_terme ) {
		$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $etr_terme->term_taxonomy_id ) );
		$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => (int) $etr_terme->term_taxonomy_id ) );
		$etr_autres = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d", (int) $etr_terme->term_id ) );
		if ( ! $etr_autres ) {
			$wpdb->delete( $wpdb->termmeta, array( 'term_id' => (int) $etr_terme->term_id ) );
			$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $etr_terme->term_id ) );
		}
	}

	// Données de l'extension sur d'autres contenus (ex. prix de remplacement des produits WooCommerce).
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_etr_' ) . '%' ) );

	// Informations ajoutées aux profils (contact, téléphone, société…). Les comptes restent.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $wpdb->esc_like( 'etr_' ) . '%', $wpdb->esc_like( '_etr_' ) . '%' ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery

	// Photos et signatures privées (uploads/etr-prive).
	$etr_uploads = wp_upload_dir( null, false );
	if ( empty( $etr_uploads['error'] ) && ! empty( $etr_uploads['basedir'] ) ) {
		$etr_dossier = trailingslashit( $etr_uploads['basedir'] ) . 'etr-prive';
		if ( is_dir( $etr_dossier ) && ! is_link( $etr_dossier ) ) {
			$etr_contenu = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $etr_dossier, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $etr_contenu as $etr_element ) {
				if ( $etr_element->isDir() && ! $etr_element->isLink() ) {
					@rmdir( $etr_element->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				} else {
					@unlink( $etr_element->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				}
			}
			@rmdir( $etr_dossier ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
	}
}

// Rôles et capacités.
remove_role( 'traiteur' );
foreach ( array( 'etr_bureau', 'etr_preparateur', 'etr_livreur' ) as $etr_role ) {
	remove_role( $etr_role );
}
$etr_admin = get_role( 'administrator' );
if ( $etr_admin ) {
	foreach ( array( 'acceder_espace_traiteur', 'gerer_espace_traiteur', 'acceder_gestion', 'preparer_commandes', 'livrer_commandes' ) as $etr_cap ) {
		$etr_admin->remove_cap( $etr_cap );
	}
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery
// Toutes les options de l'extension : réglages, compteurs, journaux, verrous
// (etr_verrou_*, etr_stripe_*, etr_facture_verrou…), essais Face ID par IP.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'etr_' ) . '%' ) );
// Données temporaires (transients).
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_etr_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_etr_' ) . '%',
		$wpdb->esc_like( '_site_transient_etr_' ) . '%',
		$wpdb->esc_like( '_site_transient_timeout_etr_' ) . '%'
	)
);
// phpcs:enable WordPress.DB.DirectDatabaseQuery

// Données techniques des comptes (les informations de profil restent sauf « Tout effacer »).
foreach ( array( 'etr_push_appareils', 'etr_push_sans', 'etr_notifs', 'etr_notifs_vu', 'etr_cles_acces', 'etr_invitation_envoyee', 'etr_roles_retires', 'etr_role_retire', '_etr_desactive' ) as $etr_meta ) {
	delete_metadata( 'user', 0, $etr_meta, '', true );
}

// Tâches planifiées (y compris celles avec arguments, ex. estimation de trajet par demande).
foreach ( array( 'etr_migration_suite', 'etr_rappels_horaires', 'etr_estimer_trajet' ) as $etr_tache ) {
	wp_unschedule_hook( $etr_tache );
}

wp_cache_delete( 'alloptions', 'options' );
wp_cache_delete( 'notoptions', 'options' );
