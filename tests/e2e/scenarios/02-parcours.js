// Parcours : le bureau valide une demande ; le traiteur est prévenu ; elle arrive chez le
// préparateur, avec l'étape à faire.
module.exports = async ( t ) => {
	const id = t.ids.demandes.attente;
	const bureau = await t.connexion( 'bureau' );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id );
	await bureau.locator( '.etr-decision input[name=etr_statut][value=validee]' ).check( { force: true } );
	await bureau.locator( '.etr-decision button[type=submit]' ).click();
	await bureau.waitForLoadState();
	t.ok( 'validee' === t.php( 'echo etr_get_statut(' + id + ');' ), 'bureau : demande validée' );
	t.ok( /traiteur1@example\.test/.test( t.mails() ), 'traiteur prévenu par e-mail' );

	const prep = await t.connexion( 'prep' );
	await prep.goto( t.url + '/gestion-traiteur/?vue=preparations' );
	t.ok( /Mariage Dupont/.test( await prep.locator( 'main, .etr-app__principal' ).first().innerText() ), 'préparateur : la demande est dans « À préparer »' );
	await prep.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id );
	const carte = ( await prep.locator( '.etr-parcours' ).innerText() ).replace( /\s+/g, ' ' );
	t.ok( /à vous de jouer/i.test( carte ), 'préparateur : « À vous de jouer » sur la fiche' );
};
