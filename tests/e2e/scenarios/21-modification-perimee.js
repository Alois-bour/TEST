// Demande de modification du traiteur : cas périmés.
// A. formulaire ouvert pendant que la commande change : refus, rien d'enregistré ;
// B. demande remplacée pendant que le bureau lit l'ancienne : le bureau n'applique pas ce qu'il n'a pas vu.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	t.php( `delete_post_meta( ${ id }, "_etr_modif_demandee" ); update_post_meta( ${ id }, "_etr_statut", "validee" );` );
	const qte0 = () => Number( t.php( `echo (int) etr_get_lignes( ${ id } )[0]["quantite"];` ) );
	const demande = () => t.php( `$d = ETR_Ajustement::demande( ${ id } ); echo $d ? wp_json_encode( array( "q0" => (int) $d["qte"][0], "rev" => $d["rev"] ) ) : "";` );
	// Boutons repérés par l'action du formulaire, pas par leur style.
	const ACCEPTER = '#etr-modif-demandee form:has(input[value="appliquer_modif"]) button[type=submit]';
	const REFUSER = '#etr-modif-demandee form:has(input[value="refuser_modif"]) button[type=submit]';
	const lignesInitiales = t.php( `echo wp_json_encode( etr_get_lignes( ${ id } ) );` );
	const avant = qte0();

	const traiteur = await t.connexion( 'traiteur1', { espace: 'espace-traiteur' } );
	const url = t.url + '/espace-traiteur/?etr_vue=demande&id=' + id;

	// A. Formulaire ouvert, puis la commande change (le bureau retire ou ajoute une ligne).
	await traiteur.goto( url );
	await traiteur.locator( '#etr-modif summary' ).click();
	await traiteur.locator( '#etr-modif input[name="qte[0]"]' ).fill( String( avant + 5 ) );
	t.php( `$l = etr_get_lignes( ${ id } ); array_shift( $l ); update_post_meta( ${ id }, "_etr_lignes", array_values( $l ) );` );
	await Promise.all( [ traiteur.waitForURL( /etr_msg=modif_perimee/ ), traiteur.locator( '#etr-modif button[type=submit]' ).click() ] );
	t.ok( '' === demande(), 'formulaire périmé : aucune demande enregistrée' );
	t.ok( /pendant que vous prépariez/.test( await traiteur.locator( '.etr-notice' ).first().innerText() ), 'formulaire périmé : message expliqué' );

	// Retour exact aux lignes d'origine pour la suite (et pour les scénarios suivants).
	t.php( `update_post_meta( ${ id }, "_etr_lignes", json_decode( ${ JSON.stringify( lignesInitiales ) }, true ) );` );
	const base = qte0();

	// B. Une demande, lue par le bureau ; le traiteur la remplace ; le bureau répond à l'ancienne.
	await traiteur.goto( url );
	await traiteur.locator( '#etr-modif summary' ).click();
	await traiteur.locator( '#etr-modif input[name="qte[0]"]' ).fill( String( base + 1 ) );
	await Promise.all( [ traiteur.waitForURL( /etr_msg=modif_demandee/ ), traiteur.locator( '#etr-modif button[type=submit]' ).click() ] );
	const premiere = JSON.parse( demande() );

	const bureau = await t.connexion( 'bureau' );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=materiel' );
	t.ok( 1 === await bureau.locator( '#etr-modif-demandee' ).count(), 'bureau : demande lue' );

	await traiteur.goto( url );
	await traiteur.locator( '#etr-modif summary' ).click();
	await traiteur.locator( '#etr-modif input[name="qte[0]"]' ).fill( String( base + 40 ) );
	await Promise.all( [ traiteur.waitForURL( /etr_msg=modif_demandee/ ), traiteur.locator( '#etr-modif button[type=submit]' ).click() ] );
	const seconde = JSON.parse( demande() );
	t.ok( seconde.rev !== premiere.rev && seconde.q0 === base + 40, 'la demande remplacée a une nouvelle version' );

	// Le bureau accepte l'ancienne version (page non rechargée) : rien n'est appliqué.
	await Promise.all( [ bureau.waitForURL( /etr_msg=modif_changee/ ), bureau.locator( ACCEPTER ).click() ] );
	t.ok( base === qte0(), 'acceptation d’une version périmée : commande inchangée' );
	t.ok( JSON.parse( demande() ).rev === seconde.rev, 'acceptation périmée : la nouvelle demande est conservée' );

	// Idem pour un refus : le bureau lit la version en cours, le traiteur la remplace encore, le refus tombe à côté.
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=materiel' );
	await traiteur.goto( url );
	await traiteur.locator( '#etr-modif summary' ).click();
	await traiteur.locator( '#etr-modif input[name="qte[0]"]' ).fill( String( base + 3 ) );
	await Promise.all( [ traiteur.waitForURL( /etr_msg=modif_demandee/ ), traiteur.locator( '#etr-modif button[type=submit]' ).click() ] );
	const troisieme = JSON.parse( demande() );
	t.ok( troisieme.rev !== seconde.rev, 'troisième version de la demande' );
	await Promise.all( [ bureau.waitForURL( /etr_msg=modif_changee/ ), bureau.locator( REFUSER ).click() ] );
	t.ok( '' !== demande() && JSON.parse( demande() ).rev === troisieme.rev, 'refus d\u2019une version périmée : la demande en cours n\u2019est pas effacée' );

	// Réponse à la version à jour : appliquée.
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=materiel' );
	await Promise.all( [ bureau.waitForURL( /etr_msg=commande_ajustee/ ), bureau.locator( ACCEPTER ).click() ] );
	t.ok( base + 3 === qte0() && '' === demande(), 'version à jour : appliquée puis classée' );
};
