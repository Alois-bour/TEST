// Écran Finances du bureau : chiffre et encaissements du mois, factures, acomptes, cautions, devis.
module.exports = async ( t ) => {
	const { attente, validee } = t.ids.demandes;
	const traiteur = t.ids.comptes.traiteur1;
	const jour = 86400;
	t.php( `
		// Devis envoyé, en attente d'accord : 1 500 €.
		update_post_meta( ${ attente }, '_etr_devis', array( 'envoye' => time(), 'valable' => wp_date( 'Y-m-d', time() + 20 * ${ jour } ), 'total' => 1500.0, 'accepte' => '' ) );
		// Demande validée, livraison dans 5 jours : acompte de 300 € attendu.
		update_post_meta( ${ validee }, '_etr_date_livraison', wp_date( 'Y-m-d', time() + 5 * ${ jour } ) );
		update_post_meta( ${ validee }, '_etr_acompte', array( 'acompte' => 300.0, 'acompte_recu' => '', 'caution' => 0, 'caution_recue' => '', 'caution_rendue' => '' ) );
		// Demande clôturée, facturée ce mois-ci 2 400 € (échéance passée), acompte de 300 € reçu,
		// caution de 500 € reçue et pas encore rendue.
		$id = wp_insert_post( array( 'post_type' => 'etr_demande', 'post_status' => 'publish', 'post_title' => 'Anniversaire Leroy', 'post_author' => ${ traiteur } ) );
		update_post_meta( $id, '_etr_statut', 'cloturee' );
		update_post_meta( $id, '_etr_acompte', array( 'acompte' => 300.0, 'acompte_recu' => current_time( 'Y-m-d' ), 'caution' => 500.0, 'caution_recue' => current_time( 'Y-m-d' ), 'caution_rendue' => '' ) );
		update_post_meta( $id, '_etr_facture', array( 'numero' => 'F-TEST-0001', 'le' => time(), 'echeance' => wp_date( 'Y-m-d', time() - 2 * ${ jour } ), 'ttc' => 2400.0, 'payee' => '', 'client' => array( 'nom' => 'Traiteur Un' ) ) );
	` );

	const page = await t.connexion( 'bureau' );
	await page.goto( t.url + '/gestion-traiteur/' );
	t.ok( /Finances/.test( await page.locator( '.etr-app__nav' ).innerText() ), 'onglet « Finances » dans le menu du bureau' );
	await page.goto( t.url + '/gestion-traiteur/?vue=finances' );
	const chiffres = ( await page.locator( '.etr-chiffres--montants' ).innerText() ).replace( /[\s  ]+/g, ' ' );
	const montant = ( n, texte ) => new RegExp( n.replace( '.', '[ ,.]?' ) + '[.,]00 € ' + texte ).test( chiffres );
	t.ok( montant( '2.400', 'Chiffre du mois' ), 'chiffre du mois : 2 400 € (' + chiffres.slice( 0, 60 ) + '…)' );
	t.ok( montant( '300', 'Encaissé' ), 'encaissé ce mois-ci : 300 € (acompte reçu)' );
	t.ok( montant( '2.100', '1 facture à encaisser' ), 'reste à encaisser : 2 100 € (acompte déduit)' );
	t.ok( montant( '300', '1 acompte attendu' ), 'acompte attendu : 300 €' );
	t.ok( montant( '500', '1 caution détenue' ), 'caution détenue : 500 €' );

	const impayees = await page.locator( '#etr-impayees' ).innerText();
	t.ok( /F-TEST-0001/.test( impayees ) && /en retard/.test( impayees ), 'facture en retard signalée' );
	t.ok( /à rendre/.test( await page.locator( '#etr-cautions' ).innerText() ), 'caution d’une demande clôturée : « à rendre »' );
	t.ok( /Mariage Dupont/.test( await page.locator( '#etr-devis-attente' ).innerText() ), 'devis en attente d’accord listé' );
	t.ok( 6 === await page.locator( '.etr-finances-mois__barres li' ).count(), 'chiffre des six derniers mois' );

	await page.locator( '#etr-impayees a' ).first().click();
	await page.waitForLoadState();
	t.ok( /onglet=argent/.test( page.url() ), 'une ligne ouvre l’onglet Finances de la demande' );

	// Réservé au bureau.
	const prep = await t.connexion( 'prep' );
	await prep.goto( t.url + '/gestion-traiteur/?vue=finances' );
	t.ok( 0 === await prep.locator( '.etr-chiffres--montants' ).count(), 'préparateur : pas d’accès aux finances' );

	const tel = await t.connexion( 'bureau', { telephone: true } );
	await tel.goto( t.url + '/gestion-traiteur/?vue=finances' );
	t.ok( await tel.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ), 'iPhone : pas de défilement horizontal' );
	if ( process.env.ETR_CAPTURES ) {
		await page.goto( t.url + '/gestion-traiteur/?vue=finances' );
		await page.screenshot( { path: process.env.ETR_CAPTURES + '/finances-ordinateur.png', fullPage: true } );
		await tel.screenshot( { path: process.env.ETR_CAPTURES + '/finances-iphone.png', fullPage: true } );
	}
};
