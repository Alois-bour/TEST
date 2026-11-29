// RGPD : export des données d'un traiteur, effacement (facture et commande en cours conservées),
// suppression automatique des photos et signatures anciennes.
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	// Export.
	const export_ = JSON.parse( t.php( `$r = ETR_RGPD::exporter( "traiteur1@example.test" ); echo wp_json_encode( $r );` ) );
	const noms = export_.data.map( ( d ) => d.item_id );
	t.ok( export_.done && noms.some( ( n ) => /^etr-profil-/.test( n ) ) && noms.filter( ( n ) => /^etr-demande-/.test( n ) ).length >= 2, 'export : profil et demandes du traiteur' );
	t.ok( JSON.stringify( export_ ).includes( 'Gala Martin' ), 'export : contenu de la demande' );
	t.ok( 0 === JSON.parse( t.php( 'echo wp_json_encode( ETR_RGPD::exporter( "inconnu@example.test" )["data"] );' ) ).length, 'export : adresse inconnue, rien' );

	// Effacement : une demande terminée sans obligation est supprimée, avec ses fichiers ; les autres restent.
	const r = JSON.parse( t.php( `$u = get_user_by( "login", "traiteur2" )->ID; update_user_meta( $u, "etr_telephone", "0600000000" );
		$vieille = wp_insert_post( array( "post_type" => "etr_demande", "post_title" => "Vieille fête", "post_status" => "publish", "post_author" => $u ) );
		update_post_meta( $vieille, "_etr_statut", "cloturee" );
		$d = ETR_Fichiers::dossier(); wp_mkdir_p( $d ); $f = $vieille . "-photo-" . str_repeat( "b", 24 ) . ".png"; file_put_contents( $d . $f, base64_decode( "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=" ) );
		$facturee = wp_insert_post( array( "post_type" => "etr_demande", "post_title" => "Fête facturée", "post_status" => "publish", "post_author" => $u ) );
		update_post_meta( $facturee, "_etr_statut", "cloturee" ); update_post_meta( $facturee, "_etr_facture", array( "numero" => "F-TEST-1" ) );
		$enc = wp_insert_post( array( "post_type" => "etr_demande", "post_title" => "Fête en cours", "post_status" => "publish", "post_author" => $u ) );
		update_post_meta( $enc, "_etr_statut", "validee" );
		$res = ETR_RGPD::effacer( "traiteur2@example.test" );
		echo wp_json_encode( array( "vieille" => (int) (bool) get_post( $vieille ), "fichier" => (int) file_exists( $d . $f ), "facturee" => (int) (bool) get_post( $facturee ), "enc" => (int) (bool) get_post( $enc ), "tel" => (string) get_user_meta( $u, "etr_telephone", true ), "compte" => (int) (bool) get_userdata( $u ), "retenus" => $res["items_retained"], "msgs" => $res["messages"] ) );
		wp_delete_post( $facturee, true ); wp_delete_post( $enc, true );` ) );
	t.ok( 0 === r.vieille && 0 === r.fichier, 'effacement : demande terminée supprimée avec sa photo' );
	t.ok( 1 === r.facturee && 1 === r.enc && true === r.retenus, 'effacement : facture et commande en cours conservées' );
	t.ok( r.msgs.some( ( m ) => /10 ans/.test( m ) ) && r.msgs.some( ( m ) => /commande en cours/.test( m ) ), 'effacement : la raison est indiquée' );
	t.ok( '' === r.tel && 1 === r.compte, 'effacement : profil vidé, compte conservé' );

	// Conservation : les fichiers anciens des commandes terminées sont supprimés, ceux d'une commande en cours restent.
	const p = JSON.parse( t.php( `$d = ETR_Fichiers::dossier(); $png = base64_decode( "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=" );
		$fin = wp_insert_post( array( "post_type" => "etr_demande", "post_title" => "Terminée", "post_status" => "publish", "post_author" => 1 ) ); update_post_meta( $fin, "_etr_statut", "cloturee" );
		$a = $fin . "-photo-" . str_repeat( "c", 24 ) . ".png"; $b = ${ id } . "-photo-" . str_repeat( "d", 24 ) . ".png"; $c = $fin . "-photo-" . str_repeat( "e", 24 ) . ".png";
		file_put_contents( $d . $a, $png ); file_put_contents( $d . $b, $png ); file_put_contents( $d . $c, $png );
		touch( $d . $a, time() - 800 * DAY_IN_SECONDS ); touch( $d . $b, time() - 800 * DAY_IN_SECONDS ); // $c : récent.
		delete_option( "etr_purge_fichiers" ); update_option( "etr_conservation_photos", 0 ); ETR_RGPD::purger_fichiers(); $jamais = (int) file_exists( $d . $a );
		update_option( "etr_conservation_photos", 24 ); ETR_RGPD::purger_fichiers();
		$res = array( "jamais" => $jamais, "ancienne" => (int) file_exists( $d . $a ), "encours" => (int) file_exists( $d . $b ), "recente" => (int) file_exists( $d . $c ), "hist" => implode( " / ", wp_list_pluck( ETR_Historique::entrees( $fin ), "text" ) ) );
		@unlink( $d . $b ); @unlink( $d . $c ); wp_delete_post( $fin, true ); update_option( "etr_conservation_photos", 0 ); delete_option( "etr_purge_fichiers" );
		echo wp_json_encode( $res );` ) );
	t.ok( 1 === p.jamais, 'conservation « pour toujours » : rien n’est supprimé' );
	t.ok( 0 === p.ancienne && 1 === p.encours && 1 === p.recente, 'conservation 24 mois : ancienne supprimée, commande en cours et récente gardées' );
	t.ok( /supprimée \(conservation de 24 mois\)/.test( p.hist ), 'suppression notée dans l’historique' );

	// Réglage dans l'administration.
	const admin = await t.connexion( 'admin' );
	await admin.goto( t.url + '/wp-admin/edit.php?post_type=etr_demande&page=etr-reglages#donnees' ); // Onglet « Données personnelles ».
	await admin.selectOption( '#etr-conservation', '36' );
	await Promise.all( [ admin.waitForNavigation(), admin.click( '#submit' ) ] );
	t.ok( '36' === t.php( 'echo ETR_RGPD::mois_conservation();' ), 'réglage de conservation enregistré (36 mois)' );
	t.php( 'update_option( "etr_conservation_photos", 0 );' );
};
