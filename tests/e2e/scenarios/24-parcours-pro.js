// Parcours plus professionnel : devis jamais envoyé « à 0,00 € » sans confirmation, frise lisible sur un
// portable, bannière d'installation seulement à l'accueil, cartes espacées, acompte sans bouton en trop.
module.exports = async ( t ) => {
	const att = t.ids.demandes.attente;
	const val = t.ids.demandes.validee;
	const modules = ( liste ) => t.php( `update_option( "etr_modules", array_fill_keys( ${ JSON.stringify( liste ) }, "1" ) );` );
	const fiche = ( id, onglet ) => t.url + '/gestion-traiteur/?vue=demande&id=' + id + ( onglet ? '&onglet=' + onglet : '' );
	const statut = ( id ) => t.php( `echo etr_get_statut( ${ id } );` );
	t.php( 'delete_option( "etr_e2e_prix" );' );
	modules( [ 'devis', 'acompte' ] );
	t.php( `delete_post_meta( ${ att }, "_etr_devis" ); delete_post_meta( ${ val }, "_etr_devis" ); update_post_meta( ${ att }, "_etr_statut", "en_attente" ); delete_post_meta( ${ att }, "_etr_acompte" ); delete_post_meta( ${ val }, "_etr_acompte" );` );

	// 1. Devis sans prix : pas de bouton qui l'envoie tel quel.
	const bureau = await t.connexion( 'bureau' );
	await bureau.goto( fiche( att ) );
	const carte = bureau.locator( '.etr-parcours__carte' );
	t.ok( /Fixer le prix/.test( await carte.innerText() ) && 0 === await carte.locator( 'button:has-text("Valider et envoyer le devis")' ).count(), 'valider : « Fixer le prix » à la place de « Valider et envoyer le devis »' );
	t.ok( 1 === await carte.locator( 'button:has-text("Valider sans devis")' ).count(), 'valider sans devis reste possible' );
	t.ok( 0 === await bureau.locator( '.etr-decision input[name=etr_devis]' ).count(), 'panneau Statut : pas de case « envoyer aussi le devis »' );
	const groupe = await carte.locator( '.etr-parcours__plus' ).innerText();
	t.ok( /Valider sans devis/.test( groupe ) && /Refuser/.test( groupe ), 'boutons secondaires groupés (valider sans devis, refuser)' );

	// Formulaire forcé : validation et devis refusés côté serveur.
	await bureau.locator( '.etr-decision input[name=etr_statut][value=validee]' ).check( { force: true } );
	await bureau.locator( 'form.etr-decision' ).evaluate( ( f ) => { const i = document.createElement( 'input' ); i.type = 'hidden'; i.name = 'etr_devis'; i.value = '1'; f.appendChild( i ); } );
	await Promise.all( [ bureau.waitForNavigation(), bureau.locator( '.etr-decision button[type=submit]' ).click() ] );
	t.ok( 'en_attente' === statut( att ) && '' === t.php( `echo ETR_Devis::devis( ${ att } ) ? "x" : "";` ), 'devis forcé sur un prix à fixer : ni validation ni envoi' );

	// Finances : avertissement, puis « Envoyer quand même » avec confirmation.
	await bureau.goto( fiche( val, 'argent' ) );
	t.ok( /À vérifier avant l’envoi/.test( await bureau.locator( '.etr-devis' ).innerText().catch( async () => await bureau.locator( 'main' ).innerText() ) ), 'Finances : avertissement avant l’envoi' );
	const quandMeme = bureau.locator( 'form:has(input[name=etr_forcer_devis]) button:visible' ).first();
	t.ok( /quand même/.test( await quandMeme.innerText() ), 'Finances : « Envoyer quand même »' );
	await quandMeme.click();
	await bureau.locator( 'button[data-oui]' ).click();
	await bureau.waitForNavigation();
	t.ok( '1' === t.php( `echo ETR_Devis::devis( ${ val } ) ? "1" : "0";` ), 'envoyé quand même, après confirmation' );

	// « Modifier la commande » : la modification est enregistrée, mais le devis incomplet n'est pas renvoyé.
	const ajust = JSON.parse( t.php( `wp_set_current_user( get_user_by( "login", "bureau" )->ID );
		$l = etr_get_lignes( ${ val } ); $q = array(); foreach ( $l as $i => $x ) { $q[ $i ] = (int) $x["quantite"]; } $q[0]++;
		$r = ETR_Operations::sous_verrou( ${ val }, function () use ( $q ) { return ETR_Ajustement::appliquer( ${ val }, $q, array( "article" => 0, "qte" => 0 ), true ); } );
		echo wp_json_encode( array( $r, (int) etr_get_lignes( ${ val } )[0]["quantite"] - (int) $l[0]["quantite"], (bool) ETR_Devis::devis( ${ val } ) ) );` ) );
	t.ok( 'sans_devis' === ajust[ 0 ] && 1 === ajust[ 1 ] && false === ajust[ 2 ], 'commande modifiée sans prix : modification gardée, devis incomplet non renvoyé' );

	// Avec des prix et une livraison chiffrée : plus aucune réserve.
	t.php( `update_option( "etr_e2e_prix", 1 ); update_post_meta( ${ att }, "_etr_frais_livraison", 0 );` );
	t.ok( '0' === t.php( `echo count( ETR_Devis::reserves_prix( ${ att } ) );` ), 'prix fixés : aucune réserve, le devis part normalement' );
	await bureau.goto( fiche( att ) );
	t.ok( 1 === await bureau.locator( '.etr-parcours__carte button:has-text("Valider et envoyer le devis")' ).count(), 'prix fixés : « Valider et envoyer le devis » revient' );
	t.php( 'delete_option( "etr_e2e_prix" );' );

	// 2. Frise : les neuf étapes tiennent dans la carte à 1280 px.
	modules( [ 'devis', 'contrat', 'facture' ] );
	await bureau.setViewportSize( { width: 1280, height: 860 } );
	await bureau.goto( fiche( att ) );
	const frise = await bureau.locator( '.etr-parcours__frise' ).evaluate( ( f ) => ( { n: f.children.length, large: f.clientWidth, contenu: f.scrollWidth } ) );
	t.ok( frise.n >= 8 && frise.contenu <= frise.large + 1, 'frise : toutes les étapes tiennent à 1280 px (' + frise.n + ' étapes, ' + frise.contenu + ' / ' + frise.large + ')' );

	// 3. Bannière d'installation : à l'accueil seulement.
	const tel = await t.connexion( 'bureau', { telephone: true } );
	await tel.goto( t.url + '/gestion-traiteur/' );
	t.ok( 1 === await tel.locator( '#etr-installer' ).count(), 'bannière : présente sur le tableau de bord' );
	await tel.goto( fiche( att ) );
	t.ok( 0 === await tel.locator( '#etr-installer' ).count(), 'bannière : absente sur la fiche d’une demande' );
	await tel.goto( t.url + '/gestion-traiteur/?vue=preparer&id=' + val );
	t.ok( 0 === await tel.locator( '#etr-installer' ).count(), 'bannière : absente sur la préparation' );
	const tr = await t.connexion( 'traiteur1', { espace: 'espace-traiteur', telephone: true } );
	await tr.goto( t.url + '/espace-traiteur/' );
	t.ok( 1 === await tr.locator( '#etr-installer-traiteur' ).count(), 'espace traiteur : bannière sur la liste des demandes' );
	await tr.goto( t.url + '/espace-traiteur/?etr_vue=nouvelle' );
	t.ok( 0 === await tr.locator( '#etr-installer-traiteur' ).count(), 'espace traiteur : pas de bannière sur une page d’action' );

	// 4. Cartes espacées sous le détail d'une demande validée (traiteur).
	t.php( `update_post_meta( ${ val }, "_etr_statut", "validee" );` );
	await tr.goto( t.url + '/espace-traiteur/?etr_vue=demande&id=' + val );
	const ecart = await tr.evaluate( () => { const m = document.querySelector( '.etr-modif' ); const c = document.querySelector( '.etr-messages-panneau' ); const h = document.querySelector( '.etr-detail__materiel' ); return m && c && h ? [ m.getBoundingClientRect().top - h.getBoundingClientRect().bottom, c.getBoundingClientRect().top - m.getBoundingClientRect().bottom ] : null; } );
	t.ok( ecart && ecart[ 0 ] >= 16 && ecart[ 1 ] >= 16, 'cartes « Modifier ma commande » et « Messages » espacées (' + JSON.stringify( ecart ) + ' px)' );

	// 5. Acompte : pas de bouton « Renseigner » au-dessus d'un formulaire déjà ouvert.
	modules( [ 'acompte' ] );
	await bureau.goto( fiche( val, 'argent' ) );
	t.ok( 0 === await bureau.locator( '.etr-acompte summary' ).count() && await bureau.locator( '.etr-acompte input[name="etr_acompte[acompte]"]' ).isVisible(), 'acompte vide : formulaire direct, sans bouton « Renseigner »' );
	t.php( `update_post_meta( ${ val }, "_etr_acompte", array( "acompte" => 100 ) );` );
	await bureau.goto( fiche( val, 'argent' ) );
	t.ok( 1 === await bureau.locator( '.etr-acompte summary' ).count(), 'acompte renseigné : lecture d’abord, « Modifier » pour changer' );
	t.php( 'delete_option( "etr_modules" ); delete_option( "etr_e2e_prix" );' );
};
