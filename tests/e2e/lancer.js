/*
 * Tests de bout en bout : chaque scénario de tests/e2e/scenarios/ part de données neuves
 * (donnees.php), puis pilote un navigateur (Chromium) sur le WordPress de test.
 *
 *   WP_DIR=/tmp/wp WP_URL=http://127.0.0.1:8099 node tests/e2e/lancer.js [filtre]
 *
 * Code de sortie 1 si une vérification échoue ; captures des pages dans tests/e2e/resultats/.
 */
'use strict';
const { chromium, devices } = require( 'playwright' );
const { execFileSync } = require( 'child_process' );
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );

const WP_DIR = process.env.WP_DIR;
const URL = ( process.env.WP_URL || 'http://127.0.0.1:8099' ).replace( /\/$/, '' );
if ( ! WP_DIR ) {
	console.error( 'WP_DIR manquant (dossier du WordPress de test).' );
	process.exit( 2 );
}
const RESULTATS = path.join( __dirname, 'resultats' );
fs.mkdirSync( RESULTATS, { recursive: true } );

// Mots de passe des comptes créés par donnees.php.
const COMPTES = {
	bureau: 'Bureau-12345', prep: 'Prep-12345', liv: 'Liv-12345',
	traiteur1: 'Traiteur1-12345', traiteur2: 'Traiteur2-12345', admin: 'adminpass',
};

/** Exécute du PHP dans WordPress ; renvoie la sortie. */
function php( code ) {
	const fichier = path.join( os.tmpdir(), 'etr-e2e-' + process.pid + '.php' );
	fs.writeFileSync( fichier, '<?php\nrequire ' + JSON.stringify( path.join( WP_DIR, 'wp-load.php' ) ) + ';\n' + code );
	try {
		return execFileSync( 'php', [ fichier ], { encoding: 'utf8' } ).trim();
	} finally {
		fs.unlinkSync( fichier );
	}
}

/** Données neuves ; renvoie les identifiants (comptes, articles, demandes). */
function donnees() {
	return JSON.parse( php( 'require ' + JSON.stringify( path.join( __dirname, 'donnees.php' ) ) + ';' ) );
}

/** E-mails interceptés depuis le début du scénario. */
function mails() {
	const f = path.join( WP_DIR, 'wp-content', 'e2e-mails.log' );
	return fs.existsSync( f ) ? fs.readFileSync( f, 'utf8' ) : '';
}

( async () => {
	const filtre = process.argv[ 2 ] || '';
	const fichiers = fs.readdirSync( path.join( __dirname, 'scenarios' ) ).filter( ( f ) => f.endsWith( '.js' ) && f.includes( filtre ) ).sort();
	const navigateur = await chromium.launch();
	let echecs = 0;
	let total = 0;

	for ( const fichier of fichiers ) {
		const nom = fichier.replace( /\.js$/, '' );
		console.log( '\n' + nom );
		const pages = [];
		const erreursJs = [];
		const avant = echecs;
		const ids = donnees();
		const t = {
			url: URL,
			ids,
			php,
			mails,
			devices,
			/** Vérification : affichée, comptée. */
			ok( condition, message ) {
				++total;
				if ( condition ) {
					console.log( '  ✓ ' + message );
				} else {
					++echecs;
					console.log( '  ✗ ' + message );
				}
				return !! condition;
			},
			/** Nouvelle page connectée (rôle de donnees.php), téléphone ou ordinateur. */
			async connexion( login, { telephone = false, espace = 'gestion-traiteur' } = {} ) {
				const contexte = await navigateur.newContext( telephone ? devices[ 'iPhone 14' ] : { viewport: { width: 1280, height: 900 } } );
				const page = await contexte.newPage();
				page.on( 'pageerror', ( e ) => {
					// Interruption d'une animation de page par une navigation : bruit de Chromium.
					if ( ! /Transition was (aborted|skipped)|ViewTransition/.test( e.message ) ) {
						erreursJs.push( login + ' : ' + e.message );
					}
				} );
				pages.push( page );
				if ( 'admin' === login ) {
					await page.goto( URL + '/wp-login.php' );
					await page.fill( '#user_login', 'admin' );
					await page.fill( '#user_pass', COMPTES.admin );
					await Promise.all( [ page.waitForURL( /wp-admin/ ), page.click( '#wp-submit' ) ] );
				} else {
					await page.goto( URL + '/' + espace + '/' );
					await page.fill( '#user_login', login );
					await page.fill( '#user_pass', COMPTES[ login ] );
					// Attendre la fin de la connexion (page suivante chargée, formulaire parti) :
					// sinon la navigation suivante du scénario interromprait l'envoi.
					await Promise.all( [ page.waitForNavigation(), page.click( 'button[type=submit]' ) ] );
				}
				await page.waitForLoadState();
				if ( await page.locator( '#user_login' ).count() ) {
					throw new Error( 'connexion refusée pour ' + login );
				}
				return page;
			},
		};
		try {
			await require( path.join( __dirname, 'scenarios', fichier ) )( t );
		} catch ( e ) {
			++echecs;
			++total;
			console.log( '  ✗ erreur : ' + ( e && e.message ? e.message.split( '\n' )[ 0 ] : e ) );
		}
		t.ok( 0 === erreursJs.length, 'aucune erreur JavaScript' + ( erreursJs.length ? ' : ' + erreursJs.join( ' | ' ) : '' ) );
		if ( echecs > avant ) {
			for ( const [ i, page ] of pages.entries() ) {
				// Où en était chaque page : utile quand seul le journal est lisible.
				const texte = await page.evaluate( () => document.body ? document.body.innerText : '' ).catch( () => '' );
				console.log( '    page ' + i + ' : ' + page.url() + '\n      « ' + String( texte ).replace( /\s+/g, ' ' ).slice( 0, 400 ) + ' »' );
				await page.screenshot( { path: path.join( RESULTATS, nom + '-' + i + '.png' ), fullPage: true } ).catch( () => {} );
			}
		}
		for ( const page of pages ) {
			await page.context().close();
		}
	}
	await navigateur.close();
	console.log( '\n' + ( total - echecs ) + ' / ' + total + ' vérifications réussies.' );
	process.exit( echecs ? 1 : 0 );
} )();
