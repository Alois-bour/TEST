// Annulation d'une commande avec acompte et caution reçus : le bureau est prévenu, décide du sort de
// l'acompte, note le remboursement et rend la caution ; le traiteur est prévenu et voit le résultat.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	const sans = t.ids.demandes.attente;
	t.php( `update_option( "etr_modules", array( "acompte" => "1" ) );
		foreach ( get_users( array( "fields" => "ID" ) ) as $u ) { delete_user_meta( $u, "etr_notifs" ); delete_user_meta( $u, "etr_notifs_vu" ); }
		delete_post_meta( ${ id }, "_etr_annulation" );
		update_post_meta( ${ id }, "_etr_statut", "validee" );
		update_post_meta( ${ id }, "_etr_acompte", array( "acompte" => 400, "acompte_recu" => "2026-01-02", "caution" => 200, "caution_recue" => "2026-01-03", "caution_rendue" => "" ) );` );
	const fiche = ( demande, onglet ) => t.url + '/gestion-traiteur/?vue=demande&id=' + demande + ( onglet ? '&onglet=' + onglet : '' );
	const titres = ( login ) => t.php( `echo implode( " | ", wp_list_pluck( ETR_Push::boite( get_user_by( "login", "${ login }" )->ID ), "titre" ) );` );
	const decision = () => t.php( `$d = get_post_meta( ${ id }, "_etr_annulation", true ); echo $d ? wp_json_encode( $d ) : "";` );

	// 1. Annuler : on arrive sur Finances, où l'argent à régler est signalé.
	const bureau = await t.connexion( 'bureau' );
	await bureau.goto( fiche( id ) );
	await bureau.locator( '.etr-decision input[name=etr_statut][value=annulee]' ).check( { force: true } );
	await Promise.all( [ bureau.waitForNavigation(), bureau.locator( '.etr-decision button[type=submit]' ).click() ] );
	await bureau.waitForLoadState();
	t.ok( 1 === await bureau.locator( '#etr-annulation' ).count(), 'annulation : on arrive sur Finances, panneau « Annulation » présent' );
	const haut = await bureau.evaluate( () => { const a = document.querySelector( '#etr-annulation' ); const p = document.querySelector( '.etr-finances__titre' ); return a && p ? a.getBoundingClientRect().top < p.getBoundingClientRect().top : null; } );
	t.ok( true === haut, 'panneau « Annulation » en haut de Finances, avant « Fixer le prix »' );
	t.ok( /Annulation à régler/.test( titres( 'admin' ) ), 'un autre membre du bureau : alerte « Annulation à régler » dans la cloche' );
	t.ok( /acompte de 400/i.test( t.php( `echo implode( " | ", wp_list_pluck( ETR_Historique::entrees( ${ id } ), "text" ) );` ) ), 'historique : argent reçu noté' );

	// 2. Tableau de bord et Finances : à régler.
	await bureau.goto( t.url + '/gestion-traiteur/' );
	t.ok( /décider du sort de l.acompte/.test( await bureau.locator( '.etr-a-faire' ).innerText() ), 'tableau de bord : « décider du sort de l’acompte »' );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=finances' );
	t.ok( await bureau.locator( '#etr-annulations li' ).count() === 1, 'Finances : la commande figure dans « Annulations à régler »' );

	// 3. Décision : un montant retenu trop grand est refusé, un montant correct est enregistré.
	await bureau.goto( fiche( id, 'argent' ) );
	await bureau.locator( '#etr-annulation-retenu' ).fill( '999' );
	await Promise.all( [ bureau.waitForNavigation(), bureau.locator( '#etr-annulation form:has(input[value=annulation_decision]) button' ).click() ] );
	t.ok( '' === decision() && /entre 0 et/.test( await bureau.locator( '.etr-notice' ).first().innerText() ), 'retenue supérieure à l’acompte : refusée avec la raison' );
	for ( const mauvais of [ 'abc', '-10' ] ) {
		await bureau.goto( fiche( id, 'argent' ) );
		await bureau.locator( '#etr-annulation-retenu' ).fill( mauvais );
		await Promise.all( [ bureau.waitForNavigation(), bureau.locator( '#etr-annulation form:has(input[value=annulation_decision]) button' ).click() ] );
		t.ok( '' === decision(), 'retenue « ' + mauvais + ' » : refusée, jamais prise pour « tout rembourser »' );
	}
	await bureau.goto( fiche( id, 'argent' ) );
	await bureau.locator( '#etr-annulation-retenu' ).fill( '150' );
	await bureau.locator( '#etr-annulation-note' ).fill( 'Frais de dossier.' );
	await Promise.all( [ bureau.waitForNavigation(), bureau.locator( '#etr-annulation form:has(input[value=annulation_decision]) button' ).click() ] );
	const d = JSON.parse( decision() );
	t.ok( d.retenu === 150 && d.a_rembourser === 250, 'décision : 150 € retenus, 250 € à rembourser' );
	t.ok( /Votre commande est annulée/.test( titres( 'traiteur1' ) ), 'traiteur : prévenu de la décision' );

	// Décision déjà prise : un second envoi (formulaire périmé) ne change rien.
	await bureau.goto( fiche( id, 'argent' ) );
	const nonce = await bureau.locator( '#etr-annulation input[name=etr_nonce]' ).first().inputValue();
	await bureau.locator( '#etr-annulation' ).evaluate( ( s, n ) => { const f = document.createElement( 'form' ); f.method = 'post'; f.innerHTML = '<input name="etr_gestion_action" value="annulation_decision"><input name="demande_id" value="' + s.closest( 'main' ).querySelector( '[name=demande_id]' ).value + '"><input name="etr_nonce" value="' + n + '"><input name="retenu" value="0">'; document.body.appendChild( f ); f.submit(); }, nonce );
	await bureau.waitForNavigation();
	t.ok( JSON.parse( decision() ).retenu === 150, 'décision déjà prise : un second envoi ne la change pas' );

	// Commande rouverte pendant l'attente du verrou : rien n'est enregistré (statut relu dans le verrou).
	const sousVerrou = t.php( `update_post_meta( ${ id }, "_etr_statut", "validee" ); wp_set_current_user( get_user_by( "login", "bureau" )->ID );
		$m = new ReflectionMethod( "ETR_Annulation", "appliquer" ); $m->setAccessible( true );
		$r = $m->invoke( null, ${ id }, "annulation_remboursement", array( "retenu" => "0", "note" => "", "date" => "2026-12-01" ) );
		update_post_meta( ${ id }, "_etr_statut", "annulee" );
		echo is_wp_error( $r ) ? "refuse" : "accepte";` );
	t.ok( 'refuse' === sousVerrou && ! JSON.parse( decision() ).rembourse_le, 'commande rouverte entre-temps : décision, remboursement et caution refusés' );
	// Commande réglée : elle ne se rouvre plus (l'acompte remboursé ne serait pas déduit deux fois).
	const rouvrir = JSON.parse( t.php( `wp_set_current_user( get_user_by( "login", "bureau" )->ID ); ETR_Admin::appliquer_decision( ${ id }, "validee", "" ); echo wp_json_encode( array( etr_get_statut( ${ id } ), ETR_Admin::$refus_statut ) );` ) );
	t.ok( 'annulee' === rouvrir[ 0 ] && /ne peut plus être rouverte/.test( rouvrir[ 1 ] ), 'commande réglée : réouverture refusée, avec la raison' );

	// 4. Remboursement noté ; 5. caution rendue.
	await bureau.goto( fiche( id, 'argent' ) );
	t.ok( /Remboursement effectué le/.test( await bureau.locator( '#etr-annulation' ).innerText() ), 'remboursement à faire : formulaire proposé' );
	await Promise.all( [ bureau.waitForNavigation(), bureau.locator( '#etr-annulation form:has(input[value=annulation_remboursement]) button' ).click() ] );
	t.ok( /Remboursé le/.test( await bureau.locator( '#etr-annulation' ).innerText() ), 'remboursement noté : « Remboursé le … »' );
	// Empreinte Stripe encore ouverte alors que le paiement en ligne est désactivé : jamais « rendue » sans libération.
	t.php( `update_post_meta( ${ id }, ETR_Stripe::META, array( "caution" => array( "statut" => "bloquee", "pi" => "pi_test", "montant" => 200 ) ) );` );
	await bureau.locator( '#etr-annulation form:has(input[value=annulation_caution]) button' ).click();
	await bureau.locator( 'button[data-oui]' ).click();
	await bureau.waitForNavigation();
	t.ok( /Stripe/.test( await bureau.locator( '.etr-notice' ).first().innerText() ) && '' === t.php( `echo ETR_Devis::acompte( ${ id } )["caution_rendue"];` ), 'caution Stripe encore ouverte : refusée, non marquée rendue' );
	t.php( `delete_post_meta( ${ id }, ETR_Stripe::META );` );
	await bureau.goto( fiche( id, 'argent' ) );
	await bureau.locator( '#etr-annulation form:has(input[value=annulation_caution]) button' ).click();
	await bureau.locator( 'button[data-oui]' ).click();
	await bureau.waitForNavigation();
	t.ok( /Caution rendue le/.test( await bureau.locator( '#etr-annulation' ).innerText() ), 'caution rendue : date notée' );
	t.ok( 0 === Number( t.php( `echo count( ETR_Annulation::a_traiter( ${ id } ) );` ) ), 'plus rien à régler' );
	await bureau.goto( t.url + '/gestion-traiteur/' );
	t.ok( ! /décider du sort|rembourser|rendre la caution/.test( await bureau.locator( '.etr-a-faire' ).innerText() ), 'tableau de bord : plus rien à faire sur cette commande' );

	// 6. Le traiteur voit ce qui s'est passé.
	const tr = await t.connexion( 'traiteur1', { espace: 'espace-traiteur', telephone: true } );
	await tr.goto( t.url + '/espace-traiteur/?etr_vue=demande&id=' + id );
	const texte = await tr.locator( '.etr-annulation-traiteur' ).innerText();
	t.ok( /150/.test( texte ) && /250/.test( texte ) && /Remboursement effectué le/.test( texte ), 'traiteur : retenue, remboursement et date visibles' );
	const ecart = await tr.evaluate( () => { const c = document.querySelector( '.etr-annulation-traiteur' ); const h = document.querySelector( '.etr-detail__materiel' ); return c && h ? c.getBoundingClientRect().top - h.getBoundingClientRect().bottom : null; } );
	t.ok( ecart !== null && ecart >= 16, 'traiteur : carte « Votre acompte » espacée (' + ecart + ' px)' );

	// 7. Commande annulée sans argent reçu : rien à régler.
	t.php( `update_post_meta( ${ sans }, "_etr_statut", "annulee" ); delete_post_meta( ${ sans }, "_etr_acompte" );` );
	await bureau.goto( fiche( sans, 'argent' ) );
	t.ok( 0 === await bureau.locator( '#etr-annulation' ).count() && 0 === Number( t.php( `echo count( ETR_Annulation::a_traiter( ${ sans } ) );` ) ), 'annulée sans argent reçu : aucun panneau, aucune tâche' );
	t.php( 'delete_option( "etr_modules" );' );
};
