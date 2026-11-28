// Cloche de l'espace traiteur : devis prêt, paiement reçu, partagés avec les comptes de la société.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	t.php( `foreach ( get_users( array( "fields" => "ID" ) ) as $u ) { delete_user_meta( $u, "etr_notifs" ); delete_user_meta( $u, "etr_notifs_vu" ); }
		$m = get_option( "etr_modules" ); $m["contrat"] = ""; $m["multi_comptes"] = "1"; update_option( "etr_modules", $m );
		update_user_meta( get_user_by( "login", "traiteur2" )->ID, "etr_societe", get_user_by( "login", "traiteur1" )->ID );
		update_option( "etr_stripe", array( "simulation" => 1, "acompte" => 1, "solde" => 1, "caution" => "carte" ) );
		update_option( "etr_e2e_prix", 1 );
		update_post_meta( ${ id }, "_etr_acompte", array( "acompte" => 300.0, "acompte_recu" => "", "caution" => 500.0, "caution_recue" => "", "caution_rendue" => "" ) );
		wp_set_current_user( get_user_by( "login", "bureau" )->ID ); ETR_Devis::envoyer_devis( ${ id } );` );

	const tr = await t.connexion( 'traiteur1', { espace: 'espace-traiteur', telephone: true } );
	const nombre = tr.locator( '.etr-app__cloche-traiteur [data-etr-non-lues]' );
	t.ok( await tr.locator( '.etr-app__cloche-traiteur' ).isVisible(), 'cloche visible dans l’en-tête sur iPhone' );
	t.ok( '1' === ( await nombre.textContent() ).trim() && await nombre.isVisible(), 'cloche : « 1 » (devis prêt)' );

	// Le traiteur accepte le devis et paie l'acompte (mode test) : reçu dans sa cloche.
	t.php( `$d = ETR_Devis::devis( ${ id } ); $d["accepte"] = array( "le" => time(), "nom" => "Traiteur Un" ); update_post_meta( ${ id }, "_etr_devis", $d );` );
	await tr.goto( t.url + '/espace-traiteur/?etr_vue=confirmer&id=' + id );
	await Promise.all( [ tr.waitForNavigation(), tr.locator( '#etr-paiement button', { hasText: /Payer l’acompte/ } ).click() ] );
	await Promise.all( [ tr.waitForURL( /etr_vue=confirmer/ ), tr.locator( 'button[value=payer]' ).click() ] );
	t.ok( '2' === ( await nombre.textContent() ).trim(), 'cloche : « 2 » après le paiement' );

	await Promise.all( [ tr.waitForNavigation(), tr.locator( '.etr-app__cloche-traiteur' ).click() ] );
	const texte = await tr.locator( '.etr-boite__liste' ).innerText();
	t.ok( /Votre devis est prêt/.test( texte ) && /Acompte reçu, merci/.test( texte ), 'liste : devis prêt, acompte reçu' );
	t.ok( 2 === await tr.locator( '.etr-boite__liste .est-nouvelle' ).count(), 'les deux marquées comme nouvelles' );
	t.ok( /etr_vue=(demande|confirmer)/.test( await tr.locator( '.etr-boite__liste a' ).first().getAttribute( 'href' ) ), 'une alerte ouvre la commande' );
	t.ok( await nombre.isHidden(), 'cloche ouverte : remise à zéro' );
	t.ok( 'page' === await tr.locator( '.etr-app__cloche-traiteur' ).getAttribute( 'aria-current' ), 'cloche marquée comme écran actif' );
	const largeur = await tr.evaluate( () => document.documentElement.scrollWidth - window.innerWidth );
	t.ok( largeur <= 0, 'pas de défilement horizontal' );

	// Collègue de la même société : mêmes nouvelles ; l'équipe n'a rien dans la cloche du traiteur.
	t.ok( '2' === t.php( 'echo ETR_Push::non_lues( get_user_by( "login", "traiteur2" )->ID );' ), 'collègue de la société : 2 alertes aussi' );
	t.php( 'delete_user_meta( get_user_by( "login", "traiteur2" )->ID, "etr_societe" );' );
};
