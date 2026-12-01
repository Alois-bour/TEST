// Le traiteur demande une modification sur une commande validée ; le bureau l'accepte ou la refuse.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	t.php( `delete_post_meta( ${ id }, "_etr_modif_demandee" ); update_post_meta( ${ id }, "_etr_statut", "validee" );` );
	const avant = Number( t.php( `echo (int) etr_get_lignes( ${ id } )[0]["quantite"];` ) );

	const traiteur = await t.connexion( 'traiteur1', { espace: 'espace-traiteur' } );
	await traiteur.goto( t.url + '/espace-traiteur/?etr_vue=demande&id=' + id );
	const panneau = traiteur.locator( '#etr-modif' );
	t.ok( await panneau.count() === 1, 'traiteur : panneau « Modifier ma commande » sur une commande validée' );
	await panneau.locator( 'summary' ).click();
	await panneau.locator( 'input[name="qte[0]"]' ).fill( String( avant + 1 ) );
	await panneau.locator( 'textarea' ).fill( 'Un invité de plus' );
	await Promise.all( [ traiteur.waitForURL( /etr_msg=modif_demandee/ ), panneau.locator( 'button[type=submit]' ).click() ] );
	t.ok( /Demande de modification envoyée/.test( await traiteur.locator( '#etr-modif' ).innerText() ), 'traiteur : demande en attente affichée' );
	t.ok( /Modification demandée/.test( t.php( 'echo implode( " | ", wp_list_pluck( ETR_Push::boite( get_user_by( "login", "bureau" )->ID ), "titre" ) );' ) ), 'bureau : alerte dans la cloche' );

	// Refus : traiteur prévenu, commande inchangée.
	const bureau = await t.connexion( 'bureau' );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=materiel' );
	t.ok( await bureau.locator( '#etr-modif-demandee' ).count() === 1, 'bureau : demande visible sur la fiche' );
	await bureau.locator( '#etr-modif-raison' ).fill( 'Plus de stock ce jour-là' );
	await Promise.all( [ bureau.waitForURL( /etr_msg=modif_refusee/ ), bureau.locator( '#etr-modif-demandee button.etr-btn--secondaire' ).click() ] );
	t.ok( avant === Number( t.php( `echo (int) etr_get_lignes( ${ id } )[0]["quantite"];` ) ), 'refus : commande inchangée' );
	t.ok( /Modification non acceptée/.test( t.php( 'echo implode( " | ", wp_list_pluck( ETR_Push::boite( get_user_by( "login", "traiteur1" )->ID ), "titre" ) );' ) ), 'refus : traiteur prévenu' );

	// Nouvelle demande, acceptée : quantité appliquée.
	await traiteur.goto( t.url + '/espace-traiteur/?etr_vue=demande&id=' + id );
	await traiteur.locator( '#etr-modif summary' ).click();
	await traiteur.locator( '#etr-modif input[name="qte[0]"]' ).fill( String( avant + 1 ) );
	await Promise.all( [ traiteur.waitForURL( /etr_msg=modif_demandee/ ), traiteur.locator( '#etr-modif button[type=submit]' ).click() ] );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=materiel' );
	await Promise.all( [ bureau.waitForURL( /etr_msg=commande_ajustee/ ), bureau.locator( '#etr-modif-demandee button.etr-btn:not(.etr-btn--secondaire)' ).click() ] );
	t.ok( avant + 1 === Number( t.php( `echo (int) etr_get_lignes( ${ id } )[0]["quantite"];` ) ), 'accepté : quantité appliquée' );
	t.ok( '' === t.php( `echo get_post_meta( ${ id }, "_etr_modif_demandee", true ) ? "x" : "";` ), 'accepté : demande classée' );

	// Commande non validée : pas de panneau.
	t.php( `update_post_meta( ${ id }, "_etr_statut", "livree" );` );
	await traiteur.goto( t.url + '/espace-traiteur/?etr_vue=demande&id=' + id );
	t.ok( 0 === await traiteur.locator( '#etr-modif' ).count(), 'commande livrée : pas de demande possible' );
	t.php( `update_post_meta( ${ id }, "_etr_statut", "validee" );` );
};
