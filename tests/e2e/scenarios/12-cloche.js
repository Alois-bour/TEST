// Cloche : les alertes restent visibles dans l'application (même sans téléphone abonné) ;
// paiement en ligne et paiement noté par un collègue préviennent le bureau.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	t.php( `foreach ( get_users( array( "fields" => "ID" ) ) as $u ) { delete_user_meta( $u, "etr_notifs" ); delete_user_meta( $u, "etr_notifs_vu" ); }
		$m = get_option( "etr_modules" ); $m["contrat"] = ""; update_option( "etr_modules", $m );
		update_option( "etr_stripe", array( "simulation" => 1, "acompte" => 1, "solde" => 1, "caution" => "carte" ) );
		update_option( "etr_e2e_prix", 1 ); ETR_Devis::envoyer_devis( ${ id } ); $d = ETR_Devis::devis( ${ id } ); $d["accepte"] = array( "le" => time(), "nom" => "Traiteur Un" ); update_post_meta( ${ id }, "_etr_devis", $d );
		update_post_meta( ${ id }, "_etr_acompte", array( "acompte" => 300.0, "acompte_recu" => "", "caution" => 500.0, "caution_recue" => "", "caution_rendue" => "" ) );` );

	// 1. Le traiteur paie l'acompte en ligne (mode test).
	const tr = await t.connexion( 'traiteur1', { espace: 'espace-traiteur', telephone: true } );
	await tr.goto( t.url + '/espace-traiteur/?etr_vue=confirmer&id=' + id );
	await Promise.all( [ tr.waitForNavigation(), tr.locator( '#etr-paiement button', { hasText: /Payer l’acompte/ } ).click() ] );
	await Promise.all( [ tr.waitForURL( /etr_vue=confirmer/ ), tr.locator( 'button[value=payer]' ).click() ] );
	t.ok( '' !== t.php( `echo ETR_Devis::acompte( ${ id } )["acompte_recu"];` ), 'acompte payé en ligne' );

	// 2. L'administrateur note la caution reçue à la main.
	const admin = await t.connexion( 'admin' );
	await admin.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=argent' );
	const bloc = admin.locator( '.etr-acompte' );
	if ( ! ( await bloc.locator( '#etr-acompte-caution_recue' ).isVisible() ) ) {
		await bloc.locator( 'summary' ).click();
	}
	await bloc.locator( '#etr-acompte-caution_recue' ).fill( t.php( 'echo current_time( "Y-m-d" );' ) );
	await Promise.all( [ admin.waitForURL( /etr_msg=/ ), bloc.locator( 'button[type=submit]' ).click() ] );

	// 3. Le bureau voit la cloche, sans avoir activé les notifications sur un téléphone.
	const bureau = await t.connexion( 'bureau', { telephone: true } );
	t.ok( '2' === t.php( 'echo ETR_Push::non_lues( get_user_by( "login", "bureau" )->ID );' ), 'bureau : 2 alertes non lues (acompte en ligne, caution notée)' );
	t.ok( ! /Caution/.test( t.php( 'echo implode( " | ", wp_list_pluck( ETR_Push::boite( get_user_by( "login", "admin" )->ID ), "titre" ) );' ) ), 'pas d’alerte pour sa propre action (admin)' );
	t.ok( '0' === t.php( 'echo count( ETR_Push::boite( get_user_by( "login", "liv" )->ID ) );' ), 'livreur : pas d’alerte de paiement' );
	const pastille = bureau.locator( '.etr-app__liens a[href*="vue=notifications"] [data-etr-non-lues]' );
	t.ok( '2' === ( await pastille.textContent() ).trim(), 'pastille « 2 » sur le lien Notifications' );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=notifications' );
	const liste = bureau.locator( '.etr-boite__liste' );
	const texte = await liste.innerText();
	t.ok( /Acompte payé : Traiteur Un/.test( texte ), 'liste : acompte payé en ligne' );
	t.ok( /Caution reçue : Traiteur Un/.test( texte ) && /noté par/.test( texte ), 'liste : caution notée, avec qui l’a notée' );
	t.ok( 2 === await liste.locator( '.est-nouvelle' ).count(), 'les deux marquées comme nouvelles' );
	t.ok( await liste.locator( 'a[href*="vue=demande"]' ).first().getAttribute( 'href' ), 'une alerte ouvre la demande' );
	t.ok( '0' === t.php( 'echo ETR_Push::non_lues( get_user_by( "login", "bureau" )->ID );' ), 'cloche ouverte : tout est lu' );
	t.ok( await bureau.locator( '.etr-app__liens [data-etr-non-lues]' ).first().isHidden(), 'pastille masquée' );
	const largeur = await bureau.evaluate( () => document.documentElement.scrollWidth - window.innerWidth );
	t.ok( largeur <= 0, 'pas de défilement horizontal' );
};
