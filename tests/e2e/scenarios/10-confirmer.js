// Page « Confirmer ma commande » du traiteur : devis, contrat, acompte, dans l'ordre, sur une page.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	t.php( `update_option( "etr_e2e_prix", 1 ); ETR_Devis::envoyer_devis( ${ id } );
		$a = ETR_Devis::acompte( ${ id } ); $a["acompte"] = 300.0; update_post_meta( ${ id }, "_etr_acompte", $a );` );
	const etape = async ( p ) => ( await p.locator( '.etr-confirmer__etape[aria-current="step"] strong' ).innerText().catch( () => '' ) ).trim();

	const tr = await t.connexion( 'traiteur1', { espace: 'espace-traiteur', telephone: true } );
	await tr.goto( t.url + '/espace-traiteur/?etr_vue=demande&id=' + id );
	const action = tr.locator( '.etr-a-faire-traiteur a' ).first();
	t.ok( /Confirmer ma commande \(3 étapes\)/.test( await action.innerText() ), 'demande : une seule action « Confirmer ma commande (3 étapes) »' );
	t.ok( 0 === await tr.locator( '.etr-a-faire-traiteur a', { hasText: /Accepter le devis|Signer le contrat/ } ).count(), 'plus d’actions séparées pour le devis et le contrat' );
	await action.click();
	await tr.waitForLoadState();
	t.ok( 'Accepter le devis' === await etape( tr ), 'étape 1 : accepter le devis' );

	// 1. Devis.
	await tr.locator( '#etr-devis-accepter input[name=etr_cgv]' ).check();
	await Promise.all( [ tr.waitForNavigation(), tr.locator( '#etr-devis-accepter button[type=submit]' ).click() ] );
	t.ok( /etr_vue=confirmer/.test( tr.url() ) && 'Signer le contrat de location' === await etape( tr ), 'devis accepté : retour sur la page, étape 2 « Signer le contrat »' );

	// 2. Contrat : signature au doigt.
	const toile = tr.locator( '.etr-contrat__toile' );
	await toile.scrollIntoViewIfNeeded();
	const r = await toile.boundingBox();
	await tr.mouse.move( r.x + 20, r.y + 30 );
	await tr.mouse.down();
	for ( let i = 1; i <= 10; i++ ) {
		await tr.mouse.move( r.x + 20 + i * 18, r.y + 30 + ( i % 2 ) * 25 );
	}
	await tr.mouse.up();
	await tr.locator( '.etr-contrat__signer input[name=accord]' ).check();
	await Promise.all( [ tr.waitForNavigation(), tr.locator( '.etr-contrat__signer button[type=submit]' ).click() ] );
	t.ok( /etr_vue=confirmer/.test( tr.url() ) && /acompte/i.test( await etape( tr ) ), 'contrat signé : retour sur la page, étape 3 « Régler l’acompte »' );
	t.ok( /virement/.test( await tr.locator( '#etr-paiement' ).innerText() ), 'sans paiement en ligne : instructions de virement' );

	// 3. Acompte reçu (noté par le bureau) : commande confirmée.
	t.php( `$a = ETR_Devis::acompte( ${ id } ); $a["acompte_recu"] = current_time( "Y-m-d" ); update_post_meta( ${ id }, "_etr_acompte", $a );` );
	await tr.reload();
	t.ok( /votre commande est confirmée/i.test( await tr.locator( '.etr-confirmer__fini' ).innerText() ), 'tout est fait : « votre commande est confirmée »' );
	t.ok( 'preparee' === t.php( `echo ETR_Parcours::courante( ${ id } );` ), 'côté équipe : étape « Confirmée » faite' );
	const deb = await tr.evaluate( () => document.documentElement.scrollWidth - window.innerWidth );
	t.ok( deb <= 0, 'iPhone : pas de défilement horizontal' );

	// Un autre traiteur ne peut pas ouvrir la page.
	const autre = await t.connexion( 'traiteur2', { espace: 'espace-traiteur' } );
	await autre.goto( t.url + '/espace-traiteur/?etr_vue=confirmer&id=' + id );
	t.ok( /n’existe pas ou n’est pas liée/.test( await autre.locator( '.etr-app__principal' ).innerText() ), 'autre traiteur : page refusée' );
};
