// Captures d'écran de la demande de modification (traiteur sur iPhone, puis bureau).
//   cd tests/e2e && WP_DIR=/chemin/wp OUT=/dossier/captures node captures.js
// Remet les données de test à neuf (donnees.php), puis écrit des PNG dans OUT.
const { chromium, devices } = require( 'playwright' );
const { execFileSync } = require( 'child_process' );
const fs = require( 'fs' );
const URL = 'http://127.0.0.1:8099', WP = process.env.WP_DIR, OUT = process.env.OUT;
const php = ( c ) => { const f = OUT + '/tmp.php'; fs.writeFileSync( f, '<?php require ' + JSON.stringify( WP + '/wp-load.php' ) + ';\n' + c ); return execFileSync( 'php', [ f ], { encoding: 'utf8' } ).trim(); };
( async () => {
	const ids = JSON.parse( execFileSync( 'php', [ '-r', 'require ' + JSON.stringify( WP + '/wp-load.php' ) + '; require ' + JSON.stringify( __dirname + '/donnees.php' ) + ';' ], { encoding: 'utf8' } ).trim().split( '\n' ).pop() );
	const id = ids.demandes.validee;
	const nav = await chromium.launch();
	const connect = async ( login, mdp, espace, tel ) => {
		const ctx = await nav.newContext( tel ? { ...devices[ 'iPhone 14' ], deviceScaleFactor: 2 } : { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 } );
		const p = await ctx.newPage();
		await p.goto( URL + '/' + espace + '/' ); await p.fill( '#user_login', login ); await p.fill( '#user_pass', mdp );
		await Promise.all( [ p.waitForNavigation(), p.click( 'button[type=submit]' ) ] );
		return p;
	};
	const tr = await connect( 'traiteur1', 'Traiteur1-12345', 'espace-traiteur', true );
	await tr.goto( URL + '/espace-traiteur/?etr_vue=demande&id=' + id );
	await tr.locator( '#etr-modif' ).scrollIntoViewIfNeeded();
	await tr.locator( '#etr-modif' ).screenshot( { path: OUT + '/1-traiteur-bloc.png' } );
	await tr.locator( '#etr-modif summary' ).click();
	await tr.locator( '#etr-modif input[name="qte[0]"]' ).fill( '60' );
	await tr.locator( '#etr-modif textarea' ).fill( 'Dix invités de plus, merci.' );
	await tr.locator( '#etr-modif' ).screenshot( { path: OUT + '/2-traiteur-formulaire.png' } );
	await Promise.all( [ tr.waitForURL( /etr_msg=modif_demandee/ ), tr.locator( '#etr-modif button[type=submit]' ).click() ] );
	await tr.locator( '#etr-modif' ).scrollIntoViewIfNeeded();
	await tr.screenshot( { path: OUT + '/3-traiteur-apres-envoi.png' } );
	const bu = await connect( 'bureau', 'Bureau-12345', 'gestion-traiteur', false );
	await bu.goto( URL + '/gestion-traiteur/?vue=demande&id=' + id + '&onglet=materiel' );
	await bu.locator( '#etr-modif-demandee' ).scrollIntoViewIfNeeded();
	await bu.locator( '#etr-modif-demandee' ).screenshot( { path: OUT + '/4-bureau-demande.png' } );
	await bu.screenshot( { path: OUT + '/5-bureau-fiche.png', fullPage: false } );
	await nav.close();
	console.log( fs.readdirSync( OUT ).filter( ( f ) => f.endsWith( '.png' ) ).join( '\n' ) );
} )();
