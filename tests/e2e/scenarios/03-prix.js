// Prix de la location : total recalculé pendant la saisie, un seul bouton pour enregistrer.
module.exports = async ( t ) => {
	t.php( 'update_option( "etr_e2e_prix", 1 );' ); // 12 € l'article : 170 articles = 2 040 €.
	const id = t.ids.demandes.validee;
	const page = await t.connexion( 'bureau' );
	await page.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=argent' );
	const f = page.locator( '.etr-tarif' );
	await f.locator( '#etr-remise' ).fill( '10' );
	await f.locator( '#etr-livraison' ).fill( '150' );
	const total = await f.locator( '[data-tarif-total]' ).innerText();
	t.ok( /1[ ,.  ]?986[.,]00/.test( total ), 'total en direct : 2 040 − 10 % + 150 = 1 986 € (' + total + ')' );
	t.ok( /Pas encore enregistré/.test( await f.locator( '[data-tarif-etat]' ).innerText() ), 'rappel « Pas encore enregistré »' );
	await f.locator( 'button.etr-btn[type=submit]' ).click();
	await page.waitForLoadState();
	const tarif = JSON.parse( t.php( 'echo wp_json_encode( etr_tarif(' + id + ') );' ) );
	t.ok( 10 === tarif.remise_pct && 150 === tarif.livraison, 'enregistré : remise 10 %, livraison 150 €' );
	t.ok( '' === await page.locator( '[data-tarif-etat]' ).innerText(), 'après enregistrement : plus de rappel' );
};
