// Processus complet : validation et devis en un seul e-mail, étape « Confirmée » (préparateur
// prévenu, pas bloqué), chargement sans scanner, facture après la reprise, clôture au paiement.
module.exports = async ( t ) => {
	const id = t.ids.demandes.attente;
	const meta = ( cle ) => t.php( `echo wp_json_encode( get_post_meta( ${ id }, '${ cle }', true ) );` );
	t.php( `update_post_meta( ${ id }, "_etr_frais_livraison", 40 );` ); // Livraison chiffrée : sinon le devis ne part pas avec la validation.
	t.php( 'update_option( "etr_e2e_prix", 1 ); $m = get_option( "etr_modules" ); $m["contrat"] = ""; update_option( "etr_modules", $m );' );

	// 1. Bureau : « Valider et envoyer le devis », un seul e-mail au traiteur.
	const bureau = await t.connexion( 'bureau' );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id );
	const valider = bureau.locator( '.etr-parcours button', { hasText: 'Valider et envoyer le devis' } );
	t.ok( await valider.count() === 1, 'bureau : bouton « Valider et envoyer le devis »' );
	await valider.click();
	await bureau.waitForLoadState();
	const mails = t.mails().split( '-----' ).filter( ( m ) => /traiteur1@example\.test/.test( m ) );
	t.ok( 'validee' === t.php( `echo etr_get_statut( ${ id } );` ) && meta( '_etr_devis' ) !== '""', 'demande validée et devis envoyé' );
	t.ok( 1 === mails.length && /validée/.test( mails[ 0 ] ) && /devis/i.test( mails[ 0 ] ), 'un seul e-mail au traiteur, qui annonce la validation et joint le devis (' + mails.length + ')' );

	// 2. Étape « Confirmée » en attente du traiteur.
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id );
	const courante = await bureau.locator( '.etr-parcours__etape[aria-current="step"] .etr-parcours__nom' ).innerText();
	t.ok( 'Confirmée' === courante.trim(), 'frise : étape en cours « Confirmée » (' + courante + ')' );
	const carte = ( await bureau.locator( '.etr-parcours__carte' ).innerText() ).replace( /\s+/g, ' ' );
	t.ok( /En attente : le traiteur/i.test( carte ) && /devis à accepter/i.test( carte ), 'bureau : en attente du traiteur (devis à accepter)' );

	// 3. Préparateur : prévenu, pas bloqué.
	const prep = await t.connexion( 'prep' );
	await prep.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id );
	const cp = ( await prep.locator( '.etr-parcours__carte' ).innerText() ).replace( /\s+/g, ' ' );
	t.ok( /à vous de jouer/i.test( cp ) && /pas encore confirmée/i.test( cp ) && await prep.locator( '.etr-parcours a', { hasText: /préparation/i } ).count() > 0, 'préparateur : peut préparer, avec l’avertissement « pas encore confirmée »' );
	await prep.goto( t.url + '/gestion-traiteur/?vue=preparations' );
	t.ok( /Pas encore confirmée/.test( await prep.locator( '.etr-app__principal' ).innerText() ), '« À préparer » : commande marquée « pas encore confirmée »' );

	// 4. Le traiteur accepte le devis, l'acompte est reçu : « Confirmée » est faite.
	t.php( `$d = ETR_Devis::devis( ${ id } ); $d["accepte"] = array( "le" => time(), "nom" => "Traiteur Un" ); update_post_meta( ${ id }, "_etr_devis", $d );
		$a = ETR_Devis::acompte( ${ id } ); $a["acompte_recu"] = current_time( "Y-m-d" ); update_post_meta( ${ id }, "_etr_acompte", $a );` );
	t.ok( 'preparee' === t.php( `echo ETR_Parcours::courante( ${ id } );` ), 'accord complet : on passe à la préparation' );

	// 5. Commande prête (2 colis) : chargement sans scanner.
	t.php( `update_post_meta( ${ id }, "_etr_preparation", array( "prete" => 1, "colis" => 2, "le" => time(), "lignes" => array( 10, 80, 80 ) ) );` );
	const liv = await t.connexion( 'liv' );
	await liv.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id );
	await liv.locator( '.etr-parcours button', { hasText: 'Tout est chargé' } ).click();
	await Promise.all( [ liv.waitForURL( /etr_msg=/ ), liv.locator( '.etr-feuille [data-oui]' ).click() ] );
	t.ok( '2' === t.php( `echo ETR_Operations::bilan_colis( ${ id } )["sortis"];` ), 'livreur : « Tout est chargé » sans scanner, 2 colis sur 2' );
	t.ok( 'livree' === t.php( `echo ETR_Parcours::courante( ${ id } );` ), 'étape suivante : la livraison' );

	// 6. Livrée puis reprise complète : la demande attend la facture, elle n'est pas clôturée.
	t.php( `update_post_meta( ${ id }, "_etr_livraison", array( "le" => time(), "signataire" => "Julie" ) ); etr_changer_statut( ${ id }, "livree" );
		ETR_Operations::reprendre( ${ id }, array(), "", array(), "Julie", "" );` );
	t.ok( 'livree' === t.php( `echo etr_get_statut( ${ id } );` ) && 'facturee' === t.php( `echo ETR_Parcours::courante( ${ id } );` ), 'reprise complète : pas de clôture, étape « Facturée »' );

	// 7. Facture établie, puis payée : clôture automatique.
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=argent' );
	await bureau.locator( '.etr-facture button' ).first().click();
	await Promise.all( [ bureau.waitForURL( /etr_msg=/ ), bureau.locator( '.etr-feuille [data-oui]' ).click() ] );
	t.ok( 'cloturee' === t.php( `echo ETR_Parcours::courante( ${ id } );` ), 'facture établie : il reste l’encaissement' );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + id );
	t.ok( /Encaisser la facture/.test( await bureau.locator( '.etr-parcours__carte' ).innerText() ), 'bureau : « Encaisser la facture »' );
	t.php( `ETR_Facture::marquer_payee( ${ id }, current_time( "Y-m-d" ) );` );
	t.ok( 'cloturee' === t.php( `echo etr_get_statut( ${ id } );` ), 'facture payée : demande clôturée d’elle-même' );
};
