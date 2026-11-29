// Couleurs : modifiées dans les réglages, appliquées à l'application, remises par défaut.
module.exports = async ( t ) => {
	const admin = await t.connexion( 'admin' );
	const reglages = t.url + '/wp-admin/edit.php?post_type=etr_demande&page=etr-reglages';
	await admin.goto( reglages + '#couleurs' ); // Onglet « Couleurs ».
	t.ok( 12 === await admin.locator( '.etr-couleur' ).count(), '12 couleurs listées' );
	await admin.locator( 'input[name="etr_couleurs[equipe_accent]"]' ).evaluate( ( e ) => {
		e.value = '#8a3b2e';
		e.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
	await admin.click( '#submit' );
	await admin.waitForLoadState();
	t.ok( '#8a3b2e' === t.php( 'echo ETR_Apparence::couleurs()["equipe_accent"];' ), 'couleur enregistrée' );

	const bureau = await t.connexion( 'bureau' );
	const olive = await bureau.evaluate( () => getComputedStyle( document.querySelector( '.etr-app' ) ).getPropertyValue( '--etr-olive' ).trim() );
	t.ok( '#8a3b2e' === olive, 'appliquée dans l’application (' + olive + ')' );

	await admin.goto( reglages + '#couleurs' );
	admin.once( 'dialog', ( d ) => d.accept() );
	await admin.locator( '[data-tout-remettre]' ).click();
	await admin.waitForLoadState();
	t.ok( '[]' === t.php( 'echo wp_json_encode( get_option( "etr_couleurs" ) );' ), '« Remettre toutes les couleurs par défaut »' );
};
