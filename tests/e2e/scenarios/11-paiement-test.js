// Paiement en ligne en mode test (sans compte Stripe) : acompte payé sur la page de paiement de
// test, refus simulé, empreinte de caution, débit de casse par le bureau ; page fermée aux autres.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	t.php( `$m = get_option( "etr_modules" ); $m["contrat"] = ""; update_option( "etr_modules", $m );
		update_option( "etr_stripe", array( "simulation" => 1, "acompte" => 1, "solde" => 1, "caution" => "empreinte" ) );
		update_option( "etr_e2e_prix", 1 ); ETR_Devis::envoyer_devis( ${ id } ); $d = ETR_Devis::devis( ${ id } ); $d["accepte"] = array( "le" => time(), "nom" => "Traiteur Un" ); update_post_meta( ${ id }, "_etr_devis", $d );
		update_post_meta( ${ id }, "_etr_date_livraison", wp_date( "Y-m-d", time() + 86400 ) ); update_post_meta( ${ id }, "_etr_date_evenement", wp_date( "Y-m-d", time() + 2 * 86400 ) ); update_post_meta( ${ id }, "_etr_date_reprise", wp_date( "Y-m-d", time() + 3 * 86400 ) );
		update_post_meta( ${ id }, "_etr_acompte", array( "acompte" => 300.0, "acompte_recu" => "", "caution" => 500.0, "caution_recue" => "", "caution_rendue" => "" ) );` );

	// 1. Acompte depuis « Confirmer ma commande ».
	const tr = await t.connexion( 'traiteur1', { espace: 'espace-traiteur', telephone: true } );
	await tr.goto( t.url + '/espace-traiteur/?etr_vue=confirmer&id=' + id );
	const bloc = tr.locator( '#etr-paiement' );
	t.ok( /Mode test/.test( await bloc.innerText() ), 'bandeau « Mode test » sur le paiement' );
	await Promise.all( [ tr.waitForNavigation(), bloc.locator( 'button', { hasText: /Payer l’acompte/ } ).click() ] );
	t.ok( /etr_paiement_test=cs_sim_/.test( tr.url() ) && /MODE TEST/.test( await tr.locator( '.bandeau' ).innerText() ), 'page de paiement de test du site (pas Stripe)' );
	const pageTest = tr.url();
	await Promise.all( [ tr.waitForNavigation(), tr.locator( 'button[value=refus]' ).click() ] );
	t.ok( /refusée/.test( await tr.locator( '.erreur' ).innerText() ) && '' === t.php( `echo ETR_Devis::acompte( ${ id } )["acompte_recu"];` ), 'refus simulé : rien d’enregistré' );
	await Promise.all( [ tr.waitForURL( /etr_vue=confirmer/ ), tr.locator( 'button[value=payer]' ).click() ] );
	t.ok( '' !== t.php( `echo ETR_Devis::acompte( ${ id } )["acompte_recu"];` ), 'payé : acompte noté reçu' );
	t.ok( /votre commande est confirmée/i.test( await tr.locator( '.etr-app__principal' ).innerText() ), 'retour sur « Confirmer ma commande » : commande confirmée' );
	t.ok( /payé en ligne/.test( t.php( `echo implode( " | ", wp_list_pluck( ETR_Historique::entrees( ${ id } ), "text" ) );` ) ), 'historique : acompte payé en ligne' );

	// 2. Empreinte de caution depuis la demande.
	await tr.goto( t.url + '/espace-traiteur/?etr_vue=demande&id=' + id );
	await Promise.all( [ tr.waitForNavigation(), tr.locator( '#etr-paiement button', { hasText: /empreinte/i } ).click() ] );
	t.ok( /Bloquer/.test( await tr.locator( 'button[value=payer]' ).innerText() ), 'caution : « Bloquer 500 € (empreinte) »' );
	await Promise.all( [ tr.waitForURL( /etr_vue=demande/ ), tr.locator( 'button[value=payer]' ).click() ] );
	t.ok( 'bloquee' === t.php( `echo ETR_Stripe::paiements( ${ id } )["caution"]["statut"];` ), 'empreinte bloquée' );

	// 3. Le bureau débite la casse sur l'empreinte.
	const bureau = await t.connexion( 'bureau' );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=argent' );
	t.ok( /Mode test/.test( await bureau.locator( '.etr-stripe' ).first().innerText() ), 'bureau : bandeau « Mode test »' );
	await bureau.locator( '.etr-stripe__debit input[name=montant]' ).fill( '45,50' );
	await bureau.locator( '.etr-stripe__debit button' ).click();
	await Promise.all( [ bureau.waitForURL( /etr_msg=/ ), bureau.locator( '.etr-feuille [data-oui]' ).click() ] );
	const c = JSON.parse( t.php( `echo wp_json_encode( ETR_Stripe::paiements( ${ id } )["caution"] );` ) );
	t.ok( 'debitee' === c.statut && 45.5 === c.debite, 'casse débitée sur l’empreinte : 45,50 € (' + c.statut + ')' );

	// 4. Page de test fermée à un autre traiteur, et sans le mode test.
	const autre = await t.connexion( 'traiteur2', { espace: 'espace-traiteur' } );
	t.ok( 404 === ( await autre.goto( pageTest ) ).status(), 'autre traiteur : page de paiement de test refusée' );
	t.php( 'update_option( "etr_stripe", array( "simulation" => 0 ) );' );
	t.ok( 404 === ( await tr.goto( pageTest ) ).status(), 'mode test désactivé : page refusée' );
};
