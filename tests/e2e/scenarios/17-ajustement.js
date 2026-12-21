// Modifier une commande validée : quantités, retrait, ajout ; préparation conservée ligne par ligne ;
// stock vérifié ; traiteur et préparateurs prévenus ; devis renvoyé.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	t.php( `foreach ( get_users( array( "fields" => "ID" ) ) as $u ) { delete_user_meta( $u, "etr_notifs" ); delete_user_meta( $u, "etr_notifs_vu" ); }
		if ( ! get_posts( array( "post_type" => "etr_article", "title" => "Chaise pliante", "post_status" => "any", "numberposts" => 1, "fields" => "ids" ) ) ) { $n = wp_insert_post( array( "post_type" => "etr_article", "post_status" => "publish", "post_title" => "Chaise pliante" ) ); $c = get_term_by( "name", "Mobilier", "etr_categorie" ); if ( $c ) { wp_set_object_terms( $n, array( $c->term_id ), "etr_categorie" ); } update_post_meta( $n, "_etr_stock", "200" ); update_post_meta( $n, "_etr_unite", "pièce(s)" ); }
		update_option( "etr_e2e_prix", 1 ); update_post_meta( ${ id }, "_etr_frais_livraison", 40 ); delete_post_meta( ${ id }, "_etr_preparation" ); delete_post_meta( ${ id }, "_etr_colis" );
		wp_set_current_user( get_user_by( "login", "bureau" )->ID ); ETR_Devis::envoyer_devis( ${ id } );
		$l = etr_get_lignes( ${ id } ); ETR_Operations::preparer( ${ id }, 0, (int) $l[0]["quantite"], 2 ); ETR_Operations::preparer( ${ id }, 1, 1, null ); ETR_Operations::marquer_prete( ${ id }, true );` );
	const avant = JSON.parse( t.php( `$l = etr_get_lignes( ${ id } ); $p = ETR_Operations::preparation( ${ id } ); echo wp_json_encode( array( "n" => count( $l ), "q0" => (int) $l[0]["quantite"], "titre0" => $l[0]["titre"], "titre1" => $l[1]["titre"], "q1" => (int) $l[1]["quantite"], "prete" => $p["prete"], "fait0" => $p["lignes"][0], "fait1" => $p["lignes"][1] ) );` ) );
	t.ok( avant.n >= 2 && avant.prete && avant.fait1 === 1, 'départ : commande prête, préparation commencée' );

	const bureau = await t.connexion( 'bureau' );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=materiel' );
	const panneau = bureau.locator( '.etr-ajustement' );
	t.ok( await panneau.count() === 1, 'panneau « Modifier la commande » présent (commande validée)' );
	await panneau.locator( 'summary' ).click();

	// Réduire la 1re ligne d'une unité, retirer la 2e, ajouter un article.
	const nouvelleQte = Math.max( 1, avant.q0 - 1 );
	await panneau.locator( 'input[name="qte[0]"]' ).fill( String( nouvelleQte ) );
	await panneau.locator( 'input[name="qte[1]"]' ).fill( '0' );
	const option = await panneau.locator( 'select[name="ajout_article"] option:not([value="0"])' ).first().getAttribute( 'value' );
	await panneau.locator( 'select[name="ajout_article"]' ).selectOption( option );
	await panneau.locator( 'input[name="ajout_qte"]' ).fill( '2' );
	await Promise.all( [ bureau.waitForURL( /etr_msg=commande_ajustee/ ), panneau.locator( 'button[type=submit]' ).click() ] );
	t.ok( /Commande modifiée/.test( await bureau.locator( '.etr-toast, .etr-notice' ).first().innerText() ), 'message de confirmation' );

	const apres = JSON.parse( t.php( `$l = etr_get_lignes( ${ id } ); $p = ETR_Operations::preparation( ${ id } ); $h = implode( " / ", wp_list_pluck( ETR_Historique::entrees( ${ id } ), "text" ) );
		echo wp_json_encode( array( "n" => count( $l ), "q0" => (int) $l[0]["quantite"], "titres" => wp_list_pluck( $l, "titre" ), "prete" => $p["prete"], "fait0" => $p["lignes"][0], "colis" => $p["colis"], "total" => $p["total"], "hist" => $h, "devis" => (bool) ETR_Devis::devis( ${ id } ) ) );` ) );
	t.ok( apres.q0 === nouvelleQte && ! apres.titres.includes( avant.titre1 ), 'lignes : quantité changée, article retiré' );
	t.ok( apres.n === avant.n && apres.titres.length === apres.n, 'lignes : un article ajouté à la place' );
	t.ok( apres.fait0 === Math.min( avant.fait0, nouvelleQte ) && 2 === apres.colis, 'préparation gardée ligne par ligne (jamais plus que la nouvelle quantité), colis conservés' );
	t.ok( false === apres.prete, 'commande « prête » rouverte' );
	t.ok( /Commande modifiée par le bureau/.test( apres.hist ) && /Préparation rouverte/.test( apres.hist ), 'historique : modification et réouverture' );
	t.ok( apres.devis, 'devis renvoyé (nouvelle version)' );

	// Alertes : préparateur (commande à revoir), traiteur (commande modifiée).
	t.ok( /Commande modifiée/.test( t.php( 'echo implode( " | ", wp_list_pluck( ETR_Push::boite( get_user_by( "login", "prep" )->ID ), "titre" ) );' ) ), 'préparateur : alerte « Commande modifiée »' );
	t.ok( /Votre commande a été modifiée/.test( t.php( 'echo implode( " | ", wp_list_pluck( ETR_Push::boite( get_user_by( "login", "traiteur1" )->ID ), "titre" ) );' ) ), 'traiteur : nouvelle dans sa cloche' );

	// Stock insuffisant : refusé, rien ne change.
	const premier = t.php( `echo (int) etr_get_lignes( ${ id } )[0]["article_id"];` );
	t.php( `update_post_meta( ${ premier }, "_etr_stock", "${ apres.q0 + 1 }" );` );
	{
		await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=materiel' );
		await bureau.locator( '.etr-ajustement summary' ).click();
		await bureau.locator( '.etr-ajustement input[name="qte[0]"]' ).fill( '9999' );
		await Promise.all( [ bureau.waitForURL( /etr_msg=ajustement_erreur/ ), bureau.locator( '.etr-ajustement button[type=submit]' ).click() ] );
		t.ok( /insuffisant/.test( await bureau.locator( '.etr-toast, .etr-notice' ).first().innerText() ), 'stock insuffisant : refus expliqué' );
		t.ok( apres.q0 === Number( t.php( `echo (int) etr_get_lignes( ${ id } )[0]["quantite"];` ) ), 'stock insuffisant : commande inchangée' );
	}
	t.php( `update_post_meta( ${ premier }, "_etr_stock", "200" );` );

	// Commande livrée : plus de panneau.
	t.php( `update_post_meta( ${ id }, "_etr_statut", "livree" );` );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=materiel' );
	t.ok( 0 === await bureau.locator( '.etr-ajustement' ).count(), 'commande livrée : pas de modification possible' );
	t.php( `update_post_meta( ${ id }, "_etr_statut", "validee" );` );
};
