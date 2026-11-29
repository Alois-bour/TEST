// Prestations libres : saisies par le bureau (libellé, quantité, prix), ajoutées au total, au devis
// (données figées et PDF), à la facture ; devis non accepté retiré quand elles changent.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	t.php( `update_option( "etr_e2e_prix", 1 ); delete_post_meta( ${ id }, "_etr_lignes_libres" ); delete_post_meta( ${ id }, "_etr_remise_pct" ); delete_post_meta( ${ id }, "_etr_frais_livraison" );
		wp_set_current_user( get_user_by( "login", "bureau" )->ID ); ETR_Devis::envoyer_devis( ${ id } );` );
	const base = Number( t.php( `echo etr_chiffrage( ${ id } )["total"];` ) );

	const bureau = await t.connexion( 'bureau' );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=argent' );
	const form = bureau.locator( 'form[data-tarif]' );
	t.ok( 1 === await form.locator( '.etr-prestation' ).count(), 'une ligne de prestation vide proposée' );

	// Deux prestations : montage 2 × 45,50 et nappage 1 × 30 ; total recalculé en direct.
	await form.locator( '.etr-prestation' ).nth( 0 ).locator( 'input' ).nth( 0 ).fill( 'Montage' );
	await form.locator( '.etr-prestation' ).nth( 0 ).locator( 'input' ).nth( 1 ).fill( '2' );
	await form.locator( '.etr-prestation' ).nth( 0 ).locator( 'input' ).nth( 2 ).fill( '45,50' );
	await form.locator( '[data-ajouter-prestation]' ).click();
	t.ok( 2 === await form.locator( '.etr-prestation' ).count(), '« Ajouter une prestation » crée une ligne' );
	await form.locator( '.etr-prestation' ).nth( 1 ).locator( 'input' ).nth( 0 ).fill( 'Nappage' );
	await form.locator( '.etr-prestation' ).nth( 1 ).locator( 'input' ).nth( 2 ).fill( '30' );
	t.ok( /121[.,]00/.test( await form.locator( '[data-tarif-prestations]' ).innerText() ), 'total des prestations calculé en direct (121,00)' );
	t.ok( await form.locator( '[data-tarif-etat]' ).innerText().then( ( x ) => /Pas encore enregistré/.test( x ) ), 'rappel « pas encore enregistré »' );
	await Promise.all( [ bureau.waitForURL( /etr_msg=tarif/ ), form.getByRole( 'button', { name: 'Enregistrer le prix' } ).click() ] );

	const apres = JSON.parse( t.php( `$c = etr_chiffrage( ${ id } ); echo wp_json_encode( array( "total" => $c["total"], "libres" => $c["libres"], "devis" => (bool) ETR_Devis::devis( ${ id } ), "hist" => implode( " / ", wp_list_pluck( ETR_Historique::entrees( ${ id } ), "text" ) ) ) );` ) );
	t.ok( 2 === apres.libres.length && 'Montage' === apres.libres[ 0 ].libelle && 91 === apres.libres[ 0 ].total, 'prestations enregistrées (Montage 2 × 45,50 = 91)' );
	t.ok( Math.abs( apres.total - ( base + 121 ) ) < 0.01, 'total de la location = matériel + prestations' );
	t.ok( false === apres.devis, 'devis non accepté retiré : le tarif a changé' );
	t.ok( /2 prestations/.test( apres.hist ), 'historique : « 2 prestations »' );

	// Devis renvoyé : copie figée avec les prestations ; PDF et facture les contiennent.
	const devis = JSON.parse( t.php( `ETR_Devis::envoyer_devis( ${ id } ); $d = ETR_Devis::devis( ${ id } ); echo wp_json_encode( array( "libres" => $d["chiffrage"]["libres"], "total_libres" => $d["chiffrage"]["total_libres"], "total" => $d["total"] ) );` ) );
	t.ok( 2 === devis.libres.length && 121 === devis.total_libres, 'devis envoyé : prestations figées dans la copie' );
	const pdf = t.php( `echo strlen( ETR_Devis::pdf( ${ id } , "devis" ) ) > 1000 ? "ok" : "vide";` );
	t.ok( 'ok' === pdf, 'PDF du devis généré avec les prestations' );
	const facture = JSON.parse( t.php( `$d = ETR_Devis::devis( ${ id } ); $d["accepte"] = array( "le" => time(), "nom" => "Traiteur Un" ); update_post_meta( ${ id }, "_etr_devis", $d ); $c = ETR_Facture::contenu( ${ id } ); echo wp_json_encode( array( "libelles" => wp_list_pluck( $c["lignes"], "libelle" ), "ttc" => $c["ttc"] ) );` ) );
	t.ok( facture.libelles.includes( 'Montage' ) && facture.libelles.includes( 'Nappage' ), 'facture : une ligne par prestation' );
	t.ok( Math.abs( facture.ttc - ( base + 121 ) ) < 0.02, 'facture : total TTC = matériel + prestations (' + facture.ttc + ')' );

	// Le traiteur voit les prestations dans le détail du prix.
	t.php( `update_option( "etr_afficher_prix", "1" );` );
	const tr = await t.connexion( 'traiteur1', { espace: 'espace-traiteur', telephone: true } );
	await tr.goto( t.url + '/espace-traiteur/?etr_vue=demande&id=' + id );
	const texte = await tr.locator( '.etr-app__principal' ).innerText();
	t.ok( /Montage/.test( texte ) && /Nappage/.test( texte ), 'espace traiteur : prestations visibles dans le prix' );
	t.php( `update_option( "etr_afficher_prix", "" );` );

	// Retirer les prestations : le total revient au matériel.
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=argent' );
	const f2 = bureau.locator( 'form[data-tarif]' );
	await f2.locator( '[data-retirer-prestation]' ).nth( 0 ).click();
	await f2.locator( '[data-retirer-prestation]' ).nth( 0 ).click();
	await Promise.all( [ bureau.waitForURL( /etr_msg=tarif/ ), f2.getByRole( 'button', { name: 'Enregistrer le prix' } ).click() ] );
	t.ok( 0 === JSON.parse( t.php( `echo wp_json_encode( etr_lignes_libres( ${ id } ) );` ) ).length, 'prestations retirées' );

	// Sur iPhone : le prix s'ouvre en feuille depuis la barre du bas ; les trois champs d'une prestation tiennent à l'écran.
	t.php( `update_post_meta( ${ id }, "_etr_lignes_libres", array( array( "libelle" => "Personnel de service", "quantite" => 3, "unitaire" => 120 ) ) );` );
	const tel = await t.connexion( 'bureau', { telephone: true } );
	await tel.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id );
	await tel.locator( '.etr-barre-action--feuilles button', { hasText: 'Prix de la location' } ).click();
	const ligne = tel.locator( '.etr-feuille[open] .etr-prestation' ).first();
	t.ok( await ligne.isVisible(), 'iPhone : la feuille « Prix de la location » montre les prestations' );
	const boites = await ligne.locator( 'input' ).evaluateAll( ( els ) => els.map( ( e ) => { const r = e.getBoundingClientRect(); return [ Math.round( r.left ), Math.round( r.right ) ]; } ) );
	t.ok( boites.every( ( b ) => b[ 0 ] >= 0 && b[ 1 ] <= 390 ), 'iPhone : libellé, quantité et prix dans l’écran (' + JSON.stringify( boites ) + ')' );
	t.php( `delete_post_meta( ${ id }, "_etr_lignes_libres" );` );
};
