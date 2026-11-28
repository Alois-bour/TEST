// Sur iPhone : la fiche s'ouvre, les panneaux du bureau passent en feuilles depuis la barre du bas.
module.exports = async ( t ) => {
	const page = await t.connexion( 'bureau', { telephone: true } );
	await page.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + t.ids.demandes.attente );
	const barre = page.locator( '.etr-barre-action--feuilles' );
	t.ok( await barre.isVisible(), 'barre d’actions en bas de l’écran' );
	await barre.locator( 'button', { hasText: 'Changer le statut' } ).click();
	t.ok( await page.locator( '.etr-feuille .etr-decision' ).isVisible(), '« Changer le statut » ouvert en feuille' );
	const largeur = await page.evaluate( () => document.documentElement.scrollWidth - window.innerWidth );
	t.ok( largeur <= 0, 'pas de défilement horizontal' );
};
