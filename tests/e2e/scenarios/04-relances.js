// Relances automatiques : devis et acompte rappelés selon les délais, intervalle, maximum,
// pause ; boutons de la fiche ; réservées au bureau.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	const jour = 86400;
	t.php( `update_post_meta( ${ id }, '_etr_acompte', array( 'acompte' => 100.0, 'acompte_recu' => '', 'caution' => 0, 'caution_recue' => '', 'caution_rendue' => '' ) );
		update_post_meta( ${ id }, '_etr_devis', array( 'envoye' => time() - 5 * ${ jour }, 'valable' => wp_date( 'Y-m-d', time() + 20 * ${ jour } ), 'total' => 1234.0, 'accepte' => '' ) );` );
	const rappels = () => ( t.mails().match( /OBJET:.*Rappel/g ) || [] ).length;

	t.ok( '2' === t.php( 'echo ETR_Relances::quotidien( true );' ) && 2 === rappels(), '1er passage : devis et acompte rappelés' );
	t.ok( '0' === t.php( 'echo ETR_Relances::quotidien( true );' ), 'même jour : rien de plus (intervalle)' );
	t.php( `$s = ETR_Relances::suivi( ${ id } ); foreach ( $s as &$x ) { $x['derniere'] -= 5 * ${ jour }; } update_post_meta( ${ id }, '_etr_relances', $s );` );
	t.ok( '2' === t.php( 'echo ETR_Relances::quotidien( true );' ), '5 jours après : 2e rappel' );
	t.php( `update_option( 'etr_relances', array( 'max' => 2 ) ); $s = ETR_Relances::suivi( ${ id } ); foreach ( $s as &$x ) { $x['derniere'] -= 9 * ${ jour }; } update_post_meta( ${ id }, '_etr_relances', $s );` );
	t.ok( '0' === t.php( 'echo ETR_Relances::quotidien( true );' ), 'maximum atteint : plus de rappel automatique' );

	const page = await t.connexion( 'bureau' );
	await page.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=argent' );
	const avant = rappels();
	await page.locator( '.etr-relances__sujet', { hasText: 'Acompte' } ).locator( 'button' ).click();
	await page.waitForLoadState();
	t.ok( rappels() === avant + 1, 'fiche : « Relancer maintenant » envoie un rappel' );
	await page.locator( '.etr-relances button', { hasText: 'pause' } ).click();
	await page.waitForLoadState();
	t.ok( '1' === t.php( `echo (int) get_post_meta( ${ id }, '_etr_relances_pause', true );` ), 'fiche : rappels en pause' );

	const prep = await t.connexion( 'prep' );
	await prep.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=argent' );
	t.ok( 0 === await prep.locator( '.etr-relances' ).count(), 'préparateur : pas de rappels' );
};
