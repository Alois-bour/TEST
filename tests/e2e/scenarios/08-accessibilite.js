// Accessibilité sur iPhone (règles du skill ui-ux-pro-max), en clair et en sombre :
// pas de défilement horizontal, champs avec libellé, boutons de 44 px, texte contrasté (4,5:1).
module.exports = async ( t ) => {
	const id = t.ids.demandes.validee;
	const ecrans = [ '', '?vue=demandes', '?vue=demande&id=' + id, '?vue=demande&id=' + id + '&onglet=argent', '?vue=planning', '?vue=finances' ];
	const sonde = () => {
		const lum = ( c ) => {
			const m = c.match( /[\d.]+/g );
			const [ r, g, b ] = m.slice( 0, 3 ).map( ( v ) => ( v /= 255, v <= 0.03928 ? v / 12.92 : ( ( v + 0.055 ) / 1.055 ) ** 2.4 ) );
			return { L: 0.2126 * r + 0.7152 * g + 0.0722 * b, a: m[ 3 ] === undefined ? 1 : +m[ 3 ] };
		};
		const fond = ( el ) => {
			for ( let e = el; e; e = e.parentElement ) {
				const s = getComputedStyle( e );
				if ( s.backgroundImage.includes( 'gradient' ) ) {
					return null;
				}
				const l = lum( s.backgroundColor );
				if ( l.a > 0.9 ) {
					return l;
				}
			}
			return lum( 'rgb(255,255,255)' );
		};
		const visible = ( el ) => {
			const r = el.getBoundingClientRect();
			const s = getComputedStyle( el );
			return r.width > 2 && r.height > 2 && s.visibility !== 'hidden' && +s.opacity > 0.05;
		};
		const nom = ( el ) => el.tagName.toLowerCase() + '.' + [ ...el.classList ].slice( 0, 2 ).join( '.' ) + ' « ' + ( el.innerText || '' ).trim().slice( 0, 25 ) + ' »';
		const pb = { debord: document.documentElement.scrollWidth - window.innerWidth, contraste: [], petit: [], libelle: [] };
		document.querySelectorAll( '.etr-app__principal *' ).forEach( ( el ) => {
			if ( ! visible( el ) || el.closest( '[disabled], .etr-stats' ) || ! [ ...el.childNodes ].some( ( n ) => n.nodeType === 3 && n.textContent.trim() ) ) {
				return;
			}
			const s = getComputedStyle( el );
			const f = lum( s.color );
			const b = fond( el );
			if ( b && f.a > 0.5 ) {
				const r = ( Math.max( f.L, b.L ) + 0.05 ) / ( Math.min( f.L, b.L ) + 0.05 );
				const grand = parseFloat( s.fontSize ) >= 24 || ( +s.fontWeight >= 700 && parseFloat( s.fontSize ) >= 18.66 );
				if ( r < ( grand ? 3 : 4.5 ) ) {
					pb.contraste.push( nom( el ) + ' ' + r.toFixed( 2 ) );
				}
			}
		} );
		document.querySelectorAll( '.etr-app__principal button, .etr-app__principal .etr-btn, .etr-app__principal select, .etr-app__principal input:not([type=hidden]):not([type=checkbox]):not([type=radio])' ).forEach( ( el ) => {
			if ( ! visible( el ) || el.disabled ) {
				return;
			}
			if ( el.getBoundingClientRect().height < 43.5 && ! el.classList.contains( 'etr-lien' ) && ! el.classList.contains( 'etr-btn-texte' ) ) {
				pb.petit.push( nom( el ) + ' ' + Math.round( el.getBoundingClientRect().height ) + ' px' );
			}
			if ( /INPUT|SELECT|TEXTAREA/.test( el.tagName ) && ! ( el.labels && el.labels.length ) && ! el.getAttribute( 'aria-label' ) && ! el.closest( 'label' ) && ! [ 'submit', 'button' ].includes( el.type ) ) {
				pb.libelle.push( nom( el ) );
			}
		} );
		return pb;
	};
	for ( const sombre of [ false, true ] ) {
		const page = await t.connexion( 'bureau', { telephone: true } );
		await page.emulateMedia( { colorScheme: sombre ? 'dark' : 'light' } );
		const tous = { debord: [], contraste: new Set(), petit: new Set(), libelle: new Set() };
		for ( const e of ecrans ) {
			await page.goto( t.url + '/gestion-traiteur/' + e );
			const pb = await page.evaluate( sonde );
			if ( pb.debord > 0 ) {
				tous.debord.push( e + ' (+' + pb.debord + ' px)' );
			}
			[ 'contraste', 'petit', 'libelle' ].forEach( ( k ) => pb[ k ].forEach( ( x ) => tous[ k ].add( x ) ) );
		}
		const mode = sombre ? 'mode sombre' : 'mode clair';
		t.ok( ! tous.debord.length, mode + ' : pas de défilement horizontal ' + tous.debord.join( ', ' ) );
		t.ok( ! tous.contraste.size, mode + ' : texte contrasté (4,5:1) ' + [ ...tous.contraste ].join( ' | ' ) );
		t.ok( ! tous.petit.size, mode + ' : boutons et champs de 44 px ' + [ ...tous.petit ].join( ' | ' ) );
		t.ok( ! tous.libelle.size, mode + ' : chaque champ a un libellé ' + [ ...tous.libelle ].join( ' | ' ) );
	}
};
