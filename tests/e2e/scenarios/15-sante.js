// Page « Santé de l'extension » : tâches planifiées, e-mails relevés (adresse masquée), accès réservé.
module.exports = async ( t ) => {
	const planifier = ( decalage ) => `wp_clear_scheduled_hook( "etr_rappels_horaires" ); wp_schedule_event( time() + ${ decalage }, "hourly", "etr_rappels_horaires" );`;
	t.php( `delete_option( "etr_sante_mails" ); delete_option( "etr_sante_evenements" ); ${ planifier( 1800 ) }
		ETR_Sante::evenement( "taches", true ); // Un passage des tâches est relevé.
		etr_envoyer_mail( "marie.durand@example.test", "Test de santé", "Bonjour,\\n\\nBonne journée." );` );
	const admin = await t.connexion( 'admin' );
	const adresse = t.url + '/wp-admin/edit.php?post_type=etr_demande&page=etr-sante';
	await admin.goto( adresse );
	const texte = await admin.locator( '.wrap' ).innerText();
	t.ok( /Santé de l’extension/.test( texte ) && /Tâches planifiées/.test( texte ) && /Dernier passage/.test( texte ), 'page Santé : tâches planifiées avec le dernier passage' );
	t.ok( /Test de santé/.test( texte ) && /m\*\*\*@example\.test/.test( texte ) && ! /marie\.durand/.test( texte ), 'e-mail relevé, adresse masquée' );
	t.ok( /Notifications iPhone/.test( texte ) && /Photos et signatures/.test( texte ) && /Version de l’extension/.test( texte ), 'notifications, photos et serveur affichés' );
	t.ok( ! /Tâches planifiées\s*● À corriger/.test( texte ), 'tâches à l’heure : pas d’alerte' );

	// Tâche en retard de plus de deux heures : signalée.
	t.php( `${ planifier( -5 * 3600 ) } update_option( "etr_sante_evenements", array( "taches" => array( "t" => time() - 5 * 3600, "ok" => true, "info" => "" ) ) );` );
	await admin.goto( adresse );
	t.ok( /Tâches planifiées\s*● À corriger/.test( await admin.locator( '.wrap' ).innerText() ), 'tâches en retard : « À corriger »' );
	t.php( planifier( 1800 ) );

	// Le bureau la voit (comme les Réglages) ; un livreur n'y accède pas.
	const bureau = await t.connexion( 'bureau' );
	t.ok( /Santé de l’extension/.test( await ( await bureau.request.get( adresse ) ).text() ), 'page ouverte au bureau, comme les Réglages' );
	const liv = await t.connexion( 'liv' );
	const reponse = await liv.request.get( adresse, { maxRedirects: 0 } );
	t.ok( 200 !== reponse.status() || ! /Santé de l’extension/.test( await reponse.text() ), 'page fermée au livreur' );
};
