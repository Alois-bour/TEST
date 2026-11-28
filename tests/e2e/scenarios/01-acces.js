// Accès : chaque rôle voit ses écrans ; un traiteur n'entre pas dans l'application de l'équipe ;
// un traiteur ne voit pas les demandes d'un autre.
module.exports = async ( t ) => {
	const menu = async ( page ) => ( await page.locator( '.etr-app__nav' ).innerText() ).replace( /\s+/g, ' ' );

	const bureau = await t.connexion( 'bureau' );
	const mb = await menu( bureau );
	t.ok( /Demandes/.test( mb ) && /Traiteurs/.test( mb ) && /Équipe/.test( mb ), 'bureau : demandes, traiteurs, équipe' );

	const prep = await t.connexion( 'prep' );
	const mp = await menu( prep );
	t.ok( /À préparer/.test( mp ) && ! /Traiteurs/.test( mp ), 'préparateur : « À préparer », pas les traiteurs' );
	const refus = await prep.goto( t.url + '/gestion-traiteur/?vue=traiteurs' );
	const connecte = refus.status() >= 400 || await prep.locator( '.etr-app__nav' ).count() > 0;
	t.ok( connecte && ! /Ajouter un traiteur/.test( await prep.content() ), 'préparateur : toujours connecté, écran Traiteurs fermé' );

	const liv = await t.connexion( 'liv' );
	t.ok( /Tournée/.test( await menu( liv ) ), 'livreur : tournée' );

	// Un traiteur reste dans son espace.
	const traiteur = await t.connexion( 'traiteur1', { espace: 'espace-traiteur' } );
	t.ok( /Mariage Dupont/.test( await traiteur.content() ), 'traiteur : voit sa demande' );
	await traiteur.goto( t.url + '/gestion-traiteur/?vue=traiteurs' );
	const ecran = await traiteur.content();
	t.ok( ! traiteur.url().includes( 'gestion-traiteur' ) || ( ! /Tableau de bord/.test( ecran ) && ! /Ajouter un traiteur/.test( ecran ) ), 'traiteur : renvoyé vers son espace, pas d’accès à l’application de l’équipe' );

	const autre = await t.connexion( 'traiteur2', { espace: 'espace-traiteur' } );
	await autre.goto( t.url + '/espace-traiteur/?etr_vue=demande&id=' + t.ids.demandes.attente );
	t.ok( ! /Mariage Dupont/.test( await autre.content() ), 'autre traiteur : ne voit pas la demande' );

	// Pas d'affichage dans le cadre d'un autre site (clickjacking).
	for ( const page of [ '/gestion-traiteur/', '/espace-traiteur/' ] ) {
		const r = await bureau.request.get( t.url + page );
		t.ok( 'SAMEORIGIN' === r.headers()[ 'x-frame-options' ] && /frame-ancestors 'self'/.test( r.headers()[ 'content-security-policy' ] || '' ), page + ' : protégée contre l’affichage dans un autre site' );
	}
};
