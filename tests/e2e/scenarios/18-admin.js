// Administration WordPress : bandeau commun, onglets des Réglages, cartes des Fonctions avec recherche,
// filtres par statut de la liste des demandes.
module.exports = async ( t ) => {
	const admin = await t.connexion( 'admin' );
	const base = t.url + '/wp-admin/edit.php?post_type=etr_demande';

	// Bandeau et navigation sur les écrans de l'extension.
	await admin.goto( base );
	const bandeau = admin.locator( '.etr-bandeau' );
	t.ok( await bandeau.isVisible() && /Réglages/.test( await bandeau.innerText() ) && /Ouvrir l’application/.test( await bandeau.innerText() ), 'bandeau commun avec la navigation' );
	t.ok( 'Demandes' === ( await bandeau.locator( 'a[aria-current="page"]' ).innerText() ).trim(), 'écran courant repéré dans le bandeau' );
	const liste = await admin.locator( '.subsubsub' ).innerText();
	t.ok( /Toutes \(\d+\)/.test( liste ) && /(En attente|Validée) \(\d+\)/.test( liste ) && ! /Publi/.test( liste ), 'filtres par statut avec le nombre de demandes' );
	await Promise.all( [ admin.waitForNavigation(), admin.locator( '.subsubsub a', { hasText: /Validée/ } ).click() ] );
	t.ok( 1 <= await admin.locator( '#the-list tr.iedit' ).count() && ! ( await admin.locator( '#the-list' ).innerText() ).includes( 'Mariage Dupont' ), 'filtre « Validée » : seulement les demandes validées' );
	t.ok( /Ouvrir dans l’application/.test( await admin.locator( '#the-list' ).innerHTML() ), 'lien « Ouvrir dans l’application » sur chaque ligne' );

	// Réglages en onglets, un seul formulaire.
	await admin.goto( base + '&page=etr-reglages' );
	const onglets = await admin.locator( '.etr-onglets__nav button' ).allInnerTexts();
	t.ok( onglets.length >= 6 && onglets.includes( 'Couleurs' ) && onglets.includes( 'E-mails' ), 'Réglages : onglets (' + onglets.join( ', ' ) + ')' );
	t.ok( 1 === await admin.locator( '.etr-onglet.est-actif' ).count() && /Général/.test( await admin.locator( '.etr-onglets__nav [aria-selected="true"]' ).innerText() ), 'un seul onglet affiché, « Général » au départ' );
	await admin.locator( '.etr-onglets__nav button', { hasText: 'Couleurs' } ).click();
	t.ok( await admin.locator( '.etr-couleur' ).first().isVisible() && '#couleurs' === new URL( admin.url() ).hash, 'onglet Couleurs : contenu visible, adresse #couleurs' );
	await admin.locator( '.etr-onglets__nav button', { hasText: 'E-mails' } ).click();
	t.ok( await admin.locator( '.etr-barre-enregistrer' ).isHidden(), 'onglet E-mails : pas de bouton Enregistrer (formulaires propres)' );
	await admin.goto( base + '&page=etr-reglages#etr-liens' );
	t.ok( /E-mails/.test( await admin.locator( '.etr-onglets__nav [aria-selected="true"]' ).innerText() ), 'ancienne adresse #etr-liens : ouvre l’onglet E-mails' );

	// Modification non enregistrée signalée, puis enregistrée dans l'onglet Général.
	await admin.goto( base + '&page=etr-reglages' );
	await admin.fill( '#etr_email_equipe', 'equipe@example.test' );
	t.ok( await admin.locator( '[data-etr-etat]' ).isVisible(), 'modification non enregistrée signalée' );
	await Promise.all( [ admin.waitForNavigation(), admin.locator( '.etr-barre-enregistrer [type=submit]' ).click() ] );
	t.ok( 'equipe@example.test' === t.php( 'echo get_option( "etr_email_equipe" );' ), 'enregistrement depuis la barre du bas' );
	t.php( 'delete_option( "etr_email_equipe" );' );

	// Fonctions : cartes, recherche, interrupteurs, compteur.
	await admin.goto( base + '&page=etr-fonctions' );
	const total = await admin.locator( '[data-etr-carte]' ).count();
	t.ok( total >= 20 && /sur \d+ activées/.test( await admin.locator( '[data-etr-compte]' ).innerText() ), 'Fonctions : cartes et compteur (' + total + ')' );
	await admin.fill( '#etr-fonctions-q', 'inventaire' );
	const visibles = await admin.locator( '[data-etr-carte]:not([hidden])' ).count();
	t.ok( visibles >= 1 && visibles < total, 'recherche « inventaire » : ' + visibles + ' carte(s) sur ' + total );
	await admin.fill( '#etr-fonctions-q', 'zzzzzz' );
	t.ok( await admin.locator( '[data-etr-vide]' ).isVisible(), 'recherche sans résultat : message' );
	await admin.fill( '#etr-fonctions-q', '' );
	// Désactiver une fonction : enregistrée, compteur à jour.
	const carte = admin.locator( '[data-etr-carte]', { hasText: 'Inventaire' } ).first();
	await carte.locator( '.etr-interrupteur' ).click();
	await Promise.all( [ admin.waitForNavigation(), admin.locator( '.etr-barre-enregistrer [type=submit]' ).click() ] );
	t.ok( '' === t.php( 'echo ETR_Modules::actif( "inventaire" ) ? "1" : "";' ), 'fonction désactivée par l’interrupteur, enregistrée' );
	t.php( '$m = get_option( "etr_modules" ); $m["inventaire"] = "1"; update_option( "etr_modules", $m );' );

	// Fiche d'une demande : résumé, boîte « Enregistrer », statut modifiable depuis cette page.
	const attente = t.ids.demandes.attente;
	await admin.goto( t.url + '/wp-admin/post.php?post=' + attente + '&action=edit' );
	const resume = await admin.locator( '.etr-fiche-resume' ).innerText();
	t.ok( /Traiteur Un/i.test( resume ) && /En attente/i.test( resume ) && /Livraison/i.test( resume ) && /Reprise/i.test( resume ), 'fiche : résumé (statut, traiteur, dates)' );
	t.ok( await admin.locator( '.etr-fiche-resume__app' ).getAttribute( 'href' ).then( ( h ) => h.includes( 'vue=demande' ) && h.includes( 'id=' + attente ) ), 'fiche : lien « Ouvrir dans l’application » vers la demande' );
	t.ok( /Enregistrer/.test( await admin.locator( '#submitdiv h2' ).innerText() ) && await admin.locator( '#misc-publishing-actions' ).isHidden(), 'fiche : « Publier » devenu « Enregistrer », sans statut de publication ni visibilité' );
	await admin.selectOption( 'select[name="etr_statut"]', 'refusee' );
	await Promise.all( [ admin.waitForNavigation(), admin.locator( '#publish' ).click() ] );
	t.ok( 'refusee' === t.php( `echo etr_get_statut( ${ attente } );` ), 'fiche : statut changé et enregistré depuis la page' );
	// Une demande en brouillon (ou programmée) est republiée à l'enregistrement, avec un avertissement avant.
	t.php( `global $wpdb; $wpdb->update( $wpdb->posts, array( "post_status" => "draft" ), array( "ID" => ${ attente } ) ); clean_post_cache( ${ attente } );` );
	await admin.goto( t.url + '/wp-admin/post.php?post=' + attente + '&action=edit' );
	t.ok( /pas publiée/.test( await admin.locator( '.notice-warning' ).first().innerText() ), 'fiche : avertissement si la demande n’est pas publiée' );
	await Promise.all( [ admin.waitForNavigation(), admin.locator( '#publish' ).click() ] );
	t.ok( 'publish' === t.php( `clean_post_cache( ${ attente } ); echo get_post_status( ${ attente } );` ), 'fiche : demande brouillon republiée à l’enregistrement' );
	t.ok( 'publish' === t.php( `echo get_post_status( ${ attente } );` ), 'fiche : la demande reste publiée (visible du traiteur)' );

	// Traiteurs : bandeau repère l'écran, formulaire d'ajout replié puis déplié par le bouton.
	await admin.goto( base + '&page=etr-traiteurs' );
	t.ok( 'Traiteurs' === ( await admin.locator( '.etr-bandeau a[aria-current="page"]' ).innerText() ).trim(), 'Traiteurs : écran repéré dans le bandeau' );
	t.ok( await admin.locator( '#etr-ajout' ).evaluate( ( d ) => ! d.open ), 'Traiteurs : formulaire d’ajout replié' );
	await admin.locator( '[data-etr-ouvrir]' ).click();
	t.ok( await admin.locator( '#etr-ajout' ).evaluate( ( d ) => d.open ) && await admin.locator( '#etr-societe' ).isVisible(), 'Traiteurs : « Ajouter un traiteur » déplie le formulaire' );
	// Création refusée (e-mail déjà utilisé) : le formulaire se rouvre déplié et rempli.
	await admin.goto( base + '&page=etr-traiteurs' );
	await admin.locator( '[data-etr-ouvrir]' ).click();
	await admin.fill( '#etr-societe', 'Société test' );
	await admin.fill( '#etr-email', 'traiteur1@example.test' );
	await Promise.all( [ admin.waitForURL( /etr_erreur=email_existe/ ), admin.locator( '#etr-ajout [type=submit]' ).click() ] );
	t.ok( await admin.locator( '#etr-ajout' ).evaluate( ( d ) => d.open ), 'Traiteurs : formulaire déplié après une erreur' );
	t.ok( 'Société test' === await admin.inputValue( '#etr-societe' ) && 'traiteur1@example.test' === await admin.inputValue( '#etr-email' ), 'Traiteurs : ce qui a été saisi est conservé après l’erreur' );

	// Catégories : « Catégories » repéré dans le bandeau et dans le menu.
	await admin.goto( t.url + '/wp-admin/edit-tags.php?taxonomy=etr_categorie&post_type=etr_article' );
	t.ok( 'Catégories' === ( await admin.locator( '.etr-bandeau a[aria-current="page"]' ).innerText() ).trim(), 'Catégories : écran repéré dans le bandeau' );
	t.ok( /Catégories/.test( await admin.locator( '#adminmenu .wp-submenu li.current' ).innerText() ), 'Catégories : entrée du menu de gauche repérée' );

	// Santé : cartes.
	await admin.goto( base + '&page=etr-sante' );
	t.ok( 4 <= await admin.locator( '.etr-controle' ).count(), 'Santé : une carte par contrôle' );
};
