// Fiabilité du terrain : préparation remise à zéro si la commande change, reprises prévues dans
// la tournée avant la livraison, fichiers privés jamais en cache, modifications non enregistrées.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;

	// 1. Préparation rangée par ligne : elle ne vaut plus si les lignes changent.
	const apres = JSON.parse( t.php( `ETR_Operations::preparer( ${ id }, 0, 2, 3 );
		$avant = ETR_Operations::preparation( ${ id } )["lignes"][0];
		$l = etr_get_lignes( ${ id } ); update_post_meta( ${ id }, "_etr_lignes", array_reverse( $l ) );
		$p = ETR_Operations::preparation( ${ id } );
		update_post_meta( ${ id }, "_etr_lignes", $l );
		echo wp_json_encode( array( "avant" => $avant, "apres" => array_sum( $p["lignes"] ), "colis" => $p["colis"] ) );` ) );
	t.ok( 2 === apres.avant && 0 === apres.apres && 0 === apres.colis, 'lignes changées : rien n’est compté sur le mauvais article' );
	const remise = t.php( `ETR_Operations::preparer( ${ id }, 0, 2, 3 ); update_post_meta( ${ id }, "_etr_colis", array( 1 => array( "sortie" => time() ) ) );
		do_action( "etr_demande_modifiee", ${ id } );
		echo ( get_post_meta( ${ id }, "_etr_preparation", true ) || get_post_meta( ${ id }, "_etr_colis", true ) ) ? "reste" : "vide";
		echo "|" . implode( " / ", wp_list_pluck( ETR_Historique::entrees( ${ id } ), "text" ) );` );
	t.ok( /^vide\|.*Préparation et comptage des colis remis à zéro/.test( remise ), 'commande modifiée : préparation et colis remis à zéro, noté dans l’historique' );

	// 2. Reprise prévue alors que la livraison n'est pas encore enregistrée : dans la tournée du jour.
	const jour = t.php( `$j = wp_date( "Y-m-d", time() + 3 * 86400 ); update_post_meta( ${ id }, "_etr_date_evenement", $j ); update_post_meta( ${ id }, "_etr_date_livraison", $j ); update_post_meta( ${ id }, "_etr_date_reprise", $j ); echo $j;` );
	t.ok( '1' === t.php( `echo (int) in_array( ${ id }, ETR_Operations::tournee( "${ jour }" )["reprises"], true );` ), 'tournée : reprise prévue avant la livraison' );
	const liv = await t.connexion( 'liv', { telephone: true } );
	await liv.goto( t.url + '/gestion-traiteur/?vue=tournee&jour=' + jour );
	const carte = liv.locator( `.etr-arret[data-etape="reprise"][data-demande="${ id }"]` );
	t.ok( /Après la livraison/.test( await carte.innerText() ) && 0 === await carte.locator( 'a[href*="vue=reprendre"]' ).count(), 'livreur : « Après la livraison », pas encore de reprise possible' );

	// 3. Signatures et photos privées : jamais gardées en cache.
	const nom = t.php( `$n = ${ id } . "-signature-" . str_repeat( "a", 24 ) . ".png"; $d = ETR_Fichiers::dossier(); wp_mkdir_p( $d ); file_put_contents( $d . $n, base64_decode( "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=" ) ); echo $n;` );
	const bureau = await t.connexion( 'bureau' );
	const reponse = await bureau.request.get( t.url + '/gestion-traiteur/?vue=fichier&f=' + nom );
	t.ok( 200 === reponse.status() && /no-store/.test( reponse.headers()[ 'cache-control' ] || '' ), 'fichier privé servi avec « no-store »' );
	t.php( `@unlink( ETR_Fichiers::dossier() . "${ nom }" );` );

	// 4. Statut envoyé alors que le prix a été modifié sans être enregistré : avertissement.
	// Prix changé dans l'onglet Finances, puis statut envoyé depuis le Résumé.
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + t.ids.demandes.attente + '&onglet=argent' );
	const tarif = bureau.locator( 'form[data-tarif]' );
	if ( await tarif.count() ) {
		const champ = tarif.locator( 'input[name="etr_frais_livraison"]' );
		await champ.focus();
		await bureau.keyboard.type( '5' );
		await bureau.locator( 'form.etr-decision button[type=submit]' ).evaluate( ( b ) => b.click() );
		await bureau.waitForTimeout( 400 );
		const feuille = bureau.locator( '.etr-feuille[open]' );
		t.ok( /Modifications non enregistrées|ne sont pas enregistrées/.test( await feuille.innerText().catch( () => '' ) ) && /vue=demande/.test( bureau.url() ) && ! /etr_msg=/.test( bureau.url() ), 'prix modifié non enregistré : avertissement avant d’envoyer le statut' );
	} else {
		t.ok( false, 'formulaire de prix introuvable' );
	}
};
