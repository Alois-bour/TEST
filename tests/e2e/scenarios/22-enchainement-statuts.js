// Statuts et frise : enchaînements permis, matériel vérifié à la réouverture, étape « Confirmée »
// qui n'est plus un retour en arrière.
module.exports = async ( t ) => {
	const attente = t.ids.demandes.attente;
	const validee = t.ids.demandes.validee;
	const statut = ( id ) => t.php( `echo etr_get_statut( ${ id } );` );

	// 1. Le panneau Statut ne propose que le statut actuel et ses suites possibles.
	const bureau = await t.connexion( 'bureau' );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + attente );
	const choix = ( v ) => bureau.locator( '.etr-decision input[name=etr_statut][value=' + v + ']' ).count();
	t.ok( 1 === await choix( 'validee' ) && 1 === await choix( 'refusee' ) && 1 === await choix( 'en_attente' ), 'en attente : validée, refusée et le statut actuel proposés' );
	t.ok( 0 === await choix( 'livree' ) && 0 === await choix( 'cloturee' ), 'en attente : « Livrée » et « Clôturée » non proposées' );

	// 2. Même forcé côté serveur : refus, statut inchangé, raison donnée.
	const refus = JSON.parse( t.php( `wp_set_current_user( get_user_by( "login", "bureau" )->ID ); ETR_Admin::appliquer_decision( ${ attente }, "livree", "" ); echo wp_json_encode( array( etr_get_statut( ${ attente } ), ETR_Admin::$refus_statut ) );` ) );
	t.ok( 'en_attente' === refus[ 0 ] && /livraison et la reprise/.test( refus[ 1 ] ), 'en attente → livrée refusé côté serveur, avec la raison' );
	const valide = t.php( `wp_set_current_user( get_user_by( "login", "bureau" )->ID ); ETR_Admin::appliquer_decision( ${ validee }, "cloturee", "" ); echo etr_get_statut( ${ validee } );` );
	t.ok( 'validee' === valide, 'validée → clôturée refusé (pas de reprise)' );

	// 3. Rouvrir une demande refusée : le matériel doit être disponible.
	const article = t.php( `echo (int) etr_get_lignes( ${ attente } )[0]["article_id"];` );
	t.php( `update_post_meta( ${ attente }, "_etr_statut", "refusee" ); update_post_meta( ${ article }, "_etr_stock", "0" );` );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + attente );
	await bureau.locator( '.etr-decision input[name=etr_statut][value=validee]' ).check( { force: true } );
	await Promise.all( [ bureau.waitForURL( /etr_msg=statut_refuse/ ), bureau.locator( '.etr-decision button[type=submit]' ).click() ] );
	t.ok( /insuffisant/.test( await bureau.locator( '.etr-notice' ).first().innerText() ), 'réouverture sans stock : refus expliqué' );
	t.ok( 'refusee' === statut( attente ), 'réouverture sans stock : statut inchangé' );
	t.php( `update_post_meta( ${ article }, "_etr_stock", "200" );` );
	await bureau.goto( t.url + '/gestion-traiteur/?vue=demande&id=' + attente );
	await bureau.locator( '.etr-decision input[name=etr_statut][value=validee]' ).check( { force: true } );
	await Promise.all( [ bureau.waitForURL( /etr_msg=/ ), bureau.locator( '.etr-decision button[type=submit]' ).click() ] );
	t.ok( 'validee' === statut( attente ), 'réouverture avec du stock : validée' );

	// 4. La frise ne recule pas quand l'accord du traiteur est à refaire.
	const r = JSON.parse( t.php( `
		$avant = get_option( "etr_modules", array() );
		update_option( "etr_modules", array( "devis" => "1" ) );
		wp_set_current_user( get_user_by( "login", "bureau" )->ID );
		delete_post_meta( ${ validee }, "_etr_preparation" ); delete_post_meta( ${ validee }, "_etr_colis" );
		ETR_Devis::envoyer_devis( ${ validee } );
		$d = ETR_Devis::devis( ${ validee } ); $d["accepte"] = array( "le" => time(), "nom" => "Test" ); update_post_meta( ${ validee }, "_etr_devis", $d );
		$l = etr_get_lignes( ${ validee } ); foreach ( $l as $i => $x ) { ETR_Operations::preparer( ${ validee }, $i, (int) $x["quantite"], 1 ); }
		ETR_Operations::marquer_prete( ${ validee }, true );
		$ok = array( "courante" => ETR_Parcours::courante( ${ validee } ), "manques" => count( ETR_Parcours::manques( ${ validee } ) ) );
		$d = ETR_Devis::devis( ${ validee } ); unset( $d["accepte"] ); update_post_meta( ${ validee }, "_etr_devis", $d ); // Accord à refaire.
		ETR_Parcours::oublier( 0, ${ validee } );
		$e = ETR_Parcours::etapes( ${ validee } ); $a = ETR_Parcours::action( ${ validee } );
		$ok += array( "courante2" => ETR_Parcours::courante( ${ validee } ), "manques2" => count( ETR_Parcours::manques( ${ validee } ) ), "conf" => $e["confirmee"][1], "detail" => $e["confirmee"][2], "prep" => $e["preparee"][1], "alerte" => $a["alerte"] );
		update_option( "etr_modules", $avant );
		echo wp_json_encode( $ok );` ) );
	t.ok( 0 === r.manques && 'confirmee' !== r.courante, 'départ : accord complet, étape suivante en cours (' + r.courante + ')' );
	t.ok( r.manques2 > 0 && r.prep && r.conf && 'confirmee' !== r.courante2, 'accord à refaire après la préparation : la frise ne recule pas (' + r.courante2 + ')' );
	t.ok( /Accord à refaire/.test( r.detail ) && /Accord du traiteur à refaire/.test( r.alerte ), 'accord à refaire : signalé dans la frise et par une alerte' );
};
