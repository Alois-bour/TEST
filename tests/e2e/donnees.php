<?php
/**
 * Données de test : remises à zéro avant chaque scénario (tests/e2e/lancer.js).
 *
 * - Comptes : admin (installation), bureau, prep (préparateur), liv (livreur), traiteur1, traiteur2.
 * - Catalogue : 3 articles.
 * - Demandes de traiteur1 : « Mariage Dupont » (en attente) et « Gala Martin » (validée).
 * - Toutes les fonctions activées.
 *
 * Affiche les identifiants utiles en JSON.
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/user.php';

/**
 * Compte de test (créé une fois, mot de passe remis à chaque fois).
 *
 * @param string $login Identifiant.
 * @param string $nom   Nom affiché.
 * @param array  $roles Rôles.
 * @param string $mdp   Mot de passe.
 * @return int
 */
function etr_e2e_compte( $login, $nom, $roles, $mdp ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		$id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => $mdp,
				'user_email'   => $login . '@example.test',
				'display_name' => $nom,
				'role'         => $roles[0],
			)
		);
		$user = get_user_by( 'id', $id );
	}
	$user->set_role( $roles[0] );
	foreach ( array_slice( $roles, 1 ) as $role ) {
		$user->add_role( $role );
	}
	delete_user_meta( $user->ID, 'etr_roles_retires' );
	delete_user_meta( $user->ID, 'etr_role_retire' );
	delete_user_meta( $user->ID, '_etr_desactive' );
	wp_set_password( $mdp, $user->ID );
	return (int) $user->ID;
}

$comptes = array(
	'bureau'    => etr_e2e_compte( 'bureau', 'Bea Bureau', array( 'etr_bureau' ), 'Bureau-12345' ),
	'prep'      => etr_e2e_compte( 'prep', 'Paul Prépa', array( 'etr_preparateur' ), 'Prep-12345' ),
	'liv'       => etr_e2e_compte( 'liv', 'Léo Livreur', array( 'etr_livreur' ), 'Liv-12345' ),
	'traiteur1' => etr_e2e_compte( 'traiteur1', 'Traiteur Un', array( 'traiteur' ), 'Traiteur1-12345' ),
	'traiteur2' => etr_e2e_compte( 'traiteur2', 'Traiteur Deux', array( 'traiteur' ), 'Traiteur2-12345' ),
);

// Fonctions : toutes activées, réglages d'origine.
update_option( 'etr_modules', array_fill_keys( array_keys( ETR_Modules::defauts() ), '1' ) );
foreach ( array( 'etr_couleurs', 'etr_relances', 'etr_relances_jour', 'etr_e2e_prix', 'etr_stripe' ) as $option ) {
	delete_option( $option );
}
update_option(
	'etr_facturation',
	array_merge(
		ETR_Facture::defauts(),
		array(
			'raison'  => 'Maison Test SAS',
			'adresse' => "1 rue des Tests\n54000 Nancy",
		)
	)
);

// Catalogue.
$articles = array();
foreach ( array( 'Table ronde 1,80 m' => 'Mobilier', 'Assiette plate 27 cm' => 'Vaisselle', 'Verre à vin' => 'Vaisselle' ) as $titre => $categorie ) {
	$existe = get_posts( array( 'post_type' => 'etr_article', 'title' => $titre, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) );
	$id     = $existe ? $existe[0] : wp_insert_post(
		array(
			'post_type'   => 'etr_article',
			'post_status' => 'publish',
			'post_title'  => $titre,
		)
	);
	$terme = get_term_by( 'name', $categorie, 'etr_categorie' );
	if ( $terme ) {
		wp_set_object_terms( $id, array( $terme->term_id ), 'etr_categorie' );
	}
	update_post_meta( $id, '_etr_stock', '200' );
	update_post_meta( $id, '_etr_unite', 'pièce(s)' );
	$articles[] = (int) $id;
}

// Demandes : supprimées puis recréées (état neuf à chaque scénario).
foreach ( get_posts( array( 'post_type' => 'etr_demande', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $ancienne ) {
	wp_delete_post( $ancienne, true );
}
$jour     = function ( $n ) {
	return wp_date( 'Y-m-d', time() + $n * DAY_IN_SECONDS );
};
$demandes = array();
foreach ( array(
	'attente' => array( 'Mariage Dupont', 'en_attente', 12 ),
	'validee' => array( 'Gala Martin', 'validee', 6 ),
) as $cle => $d ) {
	$id = wp_insert_post(
		array(
			'post_type'   => 'etr_demande',
			'post_status' => 'publish',
			'post_title'  => $d[0],
			'post_author' => $comptes['traiteur1'],
		)
	);
	update_post_meta( $id, '_etr_statut', $d[1] );
	update_post_meta( $id, '_etr_evenement', $d[0] );
	update_post_meta( $id, '_etr_date_evenement', $jour( $d[2] ) );
	update_post_meta( $id, '_etr_date_livraison', $jour( $d[2] - 1 ) );
	update_post_meta( $id, '_etr_date_reprise', $jour( $d[2] + 1 ) );
	update_post_meta( $id, '_etr_lieu', "Salle des fêtes\n5 place de la Mairie, 54000 Nancy" );
	update_post_meta( $id, '_etr_contact', 'Julie Martin 06 12 34 56 78' );
	update_post_meta(
		$id,
		'_etr_lignes',
		array(
			array( 'article_id' => $articles[0], 'quantite' => 10, 'titre' => 'Table ronde 1,80 m', 'unite' => 'pièce(s)' ),
			array( 'article_id' => $articles[1], 'quantite' => 80, 'titre' => 'Assiette plate 27 cm', 'unite' => 'pièce(s)' ),
			array( 'article_id' => $articles[2], 'quantite' => 80, 'titre' => 'Verre à vin', 'unite' => 'pièce(s)' ),
		)
	);
	$demandes[ $cle ] = (int) $id;
}

if ( file_exists( WP_CONTENT_DIR . '/e2e-mails.log' ) ) {
	file_put_contents( WP_CONTENT_DIR . '/e2e-mails.log', '' );
}

echo wp_json_encode(
	array(
		'comptes'  => $comptes,
		'articles' => $articles,
		'demandes' => $demandes,
	)
);
