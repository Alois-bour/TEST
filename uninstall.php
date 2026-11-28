<?php
/**
 * Désinstallation : retire le rôle, les capacités et les options.
 * Les demandes et le catalogue sont conservés en base (historique).
 *
 * @package EspaceTraiteur
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

remove_role( 'traiteur' );
foreach ( array( 'etr_bureau', 'etr_preparateur', 'etr_livreur' ) as $etr_role ) {
	remove_role( $etr_role );
}

$etr_admin = get_role( 'administrator' );
if ( $etr_admin ) {
	$etr_admin->remove_cap( 'acceder_espace_traiteur' );
	$etr_admin->remove_cap( 'gerer_espace_traiteur' );
	foreach ( array( 'acceder_gestion', 'preparer_commandes', 'livrer_commandes' ) as $etr_cap ) {
		$etr_admin->remove_cap( $etr_cap );
	}
}

delete_option( 'etr_version' );
delete_option( 'etr_page_id' );
delete_option( 'etr_categories' );
delete_option( 'etr_journal_liens' );
foreach ( array( 'etr_modules', 'etr_hors_service', 'etr_relances_jour', 'etr_relances', 'etr_cgv_url', 'etr_devis_validite', 'etr_estimation', 'etr_estimation_depart', 'etr_couleurs', 'etr_logistique', 'etr_traiteur_plus', 'etr_stock_plus', 'etr_inventaires', 'etr_alerte_stock_jour', 'etr_facturation', 'etr_stripe', 'etr_acompte_defauts', 'etr_hors_service', 'etr_facture_compteur', 'etr_contrat', 'etr_stripe_simulation' ) as $etr_option ) {
	delete_option( $etr_option ); // Fonctions activables (2.7.0).
}
// Compteurs d'essais Face ID par adresse IP (3.0.3).
global $wpdb;
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'etr_echecs_cle_ip_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_option( 'etr_push_vapid' );
delete_option( 'etr_rappel_veille' );
delete_metadata( 'user', 0, 'etr_push_appareils', '', true );
delete_metadata( 'user', 0, 'etr_push_sans', '', true );
delete_metadata( 'user', 0, 'etr_cles_acces', '', true );
delete_option( 'etr_afficher_prix' );
delete_option( 'etr_email_equipe' );
delete_option( 'etr_logo' );
delete_option( 'etr_image_connexion' );
delete_option( 'etr_connexion_plein_ecran' );
delete_option( 'etr_espace_plein_ecran' );
delete_option( 'etr_journal_migrations' );
delete_option( 'etr_migration_echec' );
delete_option( 'etr_migration_verrou' );
wp_clear_scheduled_hook( 'etr_migration_suite' );
wp_clear_scheduled_hook( 'etr_rappels_horaires' );
