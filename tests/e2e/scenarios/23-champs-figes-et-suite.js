// Champs figés selon le statut (prix, acompte et caution, estimation, rappels) et passage automatique
// à l'action suivante après une action.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	const attente = t.ids.demandes.attente;
	const statut = ( v ) => t.php( `update_post_meta( ${ id }, "_etr_statut", "${ v }" );` );
	const modules = ( liste ) => t.php( `update_option( "etr_modules", array_fill_keys( ${ JSON.stringify( liste ) }, "1" ) );` );
	modules( [ 'acompte', 'estimation_livraison', 'relances', 'facture', 'devis' ] );
	const bureau = await t.connexion( 'bureau' );
	const fiche = ( demande, onglet ) => t.url + '/gestion-traiteur/?vue=demande&id=' + demande + ( onglet ? '&onglet=' + onglet : '' );

	// 1. Prix : modifiable validée et livrée ; figé clôturée, refusée, annulée, facture établie.
	for ( const ouvert of [ 'validee', 'livree' ] ) {
		statut( ouvert );
		await bureau.goto( fiche( id, 'argent' ) );
		t.ok( 1 === await bureau.locator( 'form[data-tarif]' ).count(), 'prix modifiable : ' + ouvert );
	}
	for ( const ferme of [ 'cloturee', 'refusee', 'annulee' ] ) {
		statut( ferme );
		await bureau.goto( fiche( id, 'argent' ) );
		t.ok( 0 === await bureau.locator( 'form[data-tarif]' ).count() && 1 === await bureau.locator( '.etr-tarif--ferme' ).count(), 'prix figé : ' + ferme );
	}
	statut( 'livree' );
	t.php( `update_post_meta( ${ id }, "_etr_facture", array( "numero" => "F-TEST-9", "le" => time() ) );` );
	await bureau.goto( fiche( id, 'argent' ) );
	t.ok( /Facture établie/.test( await bureau.locator( '.etr-tarif--ferme' ).innerText().catch( () => '' ) ), 'prix figé une fois la facture établie' );
	const avant = t.php( `echo wp_json_encode( etr_tarif( ${ id } ) );` );
	const refus = t.php( `wp_set_current_user( get_user_by( "login", "bureau" )->ID ); $r = ETR_Admin::appliquer_tarif( ${ id }, "50", "999" ); echo wp_json_encode( array( $r, ETR_Admin::$refus_champ ) );` );
	t.ok( false === JSON.parse( refus )[ 0 ] && /figé/.test( JSON.parse( refus )[ 1 ] ) && avant === t.php( `echo wp_json_encode( etr_tarif( ${ id } ) );` ), 'prix figé : enregistrement refusé côté serveur, tarif inchangé' );
	t.php( `delete_post_meta( ${ id }, "_etr_facture" );` );

	// 2. Acompte et caution : champs ouverts selon le statut et ce qui est déjà reçu.
	const ouverts = ( s, extra ) => JSON.parse( t.php( `update_post_meta( ${ id }, "_etr_statut", "${ s }" ); update_post_meta( ${ id }, "_etr_acompte", array( ${ extra || '' } ) ); echo wp_json_encode( ETR_Devis::champs_acompte_ouverts( ${ id } )["ouverts"] );` ) );
	t.ok( 0 === ouverts( 'refusee' ).length, 'acompte : rien en refusée' );
	t.ok( 1 === ouverts( 'cloturee' ).length && 'caution_rendue' === ouverts( 'cloturee' )[ 0 ], 'acompte : seule la caution rendue après la clôture' );
	t.ok( ! ouverts( 'livree' ).includes( 'acompte' ) && ouverts( 'livree' ).includes( 'acompte_recu' ), 'acompte : montants figés dès la livraison, dates corrigeables' );
	t.ok( ouverts( 'validee' ).includes( 'acompte' ) && ouverts( 'validee' ).includes( 'caution' ), 'acompte : montants modifiables avant réception' );
	t.ok( ! ouverts( 'validee', '"acompte" => 100, "acompte_recu" => "2026-01-02"' ).includes( 'acompte' ) && ouverts( 'validee', '"acompte" => 100, "acompte_recu" => "2026-01-02"' ).includes( 'caution' ), 'acompte : montant figé une fois reçu, caution encore libre' );

	// Formulaire forcé : un montant figé garde sa valeur côté serveur.
	t.php( `update_post_meta( ${ id }, "_etr_statut", "validee" ); update_post_meta( ${ id }, "_etr_acompte", array( "acompte" => 100, "acompte_recu" => "2026-01-02" ) );` );
	await bureau.goto( fiche( id, 'argent' ) );
	await bureau.locator( '.etr-acompte summary' ).click();
	t.ok( await bureau.locator( '#etr-acompte-acompte' ).getAttribute( 'readonly' ) !== null, 'acompte reçu : montant en lecture seule' );
	await bureau.locator( '#etr-acompte-acompte' ).evaluate( ( e ) => { e.removeAttribute( 'readonly' ); e.value = '999'; } );
	await Promise.all( [ bureau.waitForNavigation(), bureau.locator( '.etr-acompte button[type=submit]' ).click() ] );
	t.ok( 100 === Number( t.php( `echo (float) ETR_Devis::acompte( ${ id } )["acompte"];` ) ), 'montant figé forcé : valeur gardée côté serveur' );

	// 3. Estimation et rappels : seulement pour une demande en cours.
	for ( const [ etat, present ] of [ [ 'validee', 1 ], [ 'livree', 1 ], [ 'refusee', 0 ], [ 'annulee', 0 ], [ 'cloturee', 0 ] ] ) {
		statut( etat );
		await bureau.goto( fiche( id, 'argent' ) );
		t.ok( present === await bureau.locator( '.etr-relances' ).count(), 'rappels ' + ( present ? 'affichés' : 'masqués' ) + ' : ' + etat );
	}

	// 4. Passage à l'action suivante.
	// 4a. Bureau : valider sans envoyer le devis → l'action suivante (envoyer le devis) s'ouvre sur Finances.
	t.php( `delete_post_meta( ${ attente }, "_etr_devis" ); update_post_meta( ${ attente }, "_etr_statut", "en_attente" );` );
	await bureau.goto( fiche( attente ) );
	await bureau.locator( '.etr-decision input[name=etr_statut][value=validee]' ).check( { force: true } );
	const caseDevis = bureau.locator( '.etr-decision input[name=etr_devis]' );
	if ( await caseDevis.count() ) {
		await caseDevis.uncheck( { force: true } );
	}
	await Promise.all( [ bureau.waitForURL( /onglet=argent/ ), bureau.locator( '.etr-decision button[type=submit]' ).click() ] );
	t.ok( /Statut enregistré/.test( await bureau.locator( '.etr-toast, .etr-notice' ).first().innerText() ), 'valider : on arrive sur Finances (envoyer le devis), message de confirmation gardé' );

	// 4b. Terrain : après « prête », le préparateur passe au chargement ; après la livraison, le livreur à la reprise.
	modules( [] );
	const suite = ( login, etat, prep ) => t.php( `
		update_post_meta( ${ id }, "_etr_statut", "${ etat }" ); delete_post_meta( ${ id }, "_etr_livraison" ); delete_post_meta( ${ id }, "_etr_preparation" ); delete_post_meta( ${ id }, "_etr_colis" );
		wp_set_current_user( get_user_by( "login", "bureau" )->ID );
		if ( ${ prep } ) { $l = etr_get_lignes( ${ id } ); foreach ( $l as $i => $x ) { ETR_Operations::preparer( ${ id }, $i, (int) $x["quantite"], 1 ); } ETR_Operations::marquer_prete( ${ id }, true ); }
		wp_set_current_user( get_user_by( "login", "${ login }" )->ID );
		echo ETR_Parcours::suite_url( ${ id }, "DEFAUT" );` );
	t.ok( /vue=scanner/.test( suite( 'prep', 'validee', 'true' ) ), 'préparateur : commande prête → chargement' );
	t.ok( 'DEFAUT' === suite( 'bureau', 'validee', 'true' ), 'bureau : reste sur la fiche (la carte « À vous de jouer » suffit)' );
	t.ok( 'DEFAUT' === suite( 'liv', 'validee', 'false' ), 'livreur : rien à faire encore → adresse prévue' );
	t.php( `update_option( "etr_modules", array() );` );
};
