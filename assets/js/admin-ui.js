/*
 * Administration WordPress : onglets des Réglages, recherche dans les Fonctions, indication des
 * modifications non enregistrées. Sans JavaScript, tout reste affiché et utilisable.
 */
( function () {
	'use strict';

	/* ---------------------------- Onglets ---------------------------- */
	var conteneur = document.querySelector( '[data-etr-onglets]' );
	if ( conteneur ) {
		var sections = Array.prototype.slice.call( conteneur.querySelectorAll( '.etr-onglet' ) );
		var nav      = document.createElement( 'div' );
		nav.className = 'etr-onglets__nav';
		nav.setAttribute( 'role', 'tablist' );
		var boutons = sections.map( function ( section, i ) {
			var bouton = document.createElement( 'button' );
			bouton.type = 'button';
			bouton.setAttribute( 'role', 'tab' );
			bouton.id = 'etr-tab-' + i;
			bouton.setAttribute( 'aria-controls', section.id );
			bouton.textContent = section.getAttribute( 'data-titre' );
			bouton.addEventListener( 'click', function () {
				activer( i, true );
			} );
			bouton.addEventListener( 'keydown', function ( e ) {
				var cible = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : -1;
				if ( cible >= 0 && cible < boutons.length ) {
					e.preventDefault();
					activer( cible, true );
					boutons[ cible ].focus();
				}
			} );
			section.setAttribute( 'role', 'tabpanel' );
			section.setAttribute( 'aria-labelledby', bouton.id );
			nav.appendChild( bouton );
			return bouton;
		} );
		conteneur.insertBefore( nav, conteneur.firstChild );
		conteneur.classList.add( 'etr-onglets--actifs' );

		var activer = function ( i, memoriser ) {
			sections.forEach( function ( section, j ) {
				section.classList.toggle( 'est-actif', i === j );
				boutons[ j ].setAttribute( 'aria-selected', i === j ? 'true' : 'false' );
				boutons[ j ].tabIndex = i === j ? 0 : -1;
			} );
			conteneur.classList.toggle( 'est-sans-enregistrer', sections[ i ].hasAttribute( 'data-sans-enregistrer' ) );
			if ( memoriser && window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', '#' + sections[ i ].id.replace( 'etr-onglet-', '' ) );
			}
		};

		// Adresse #couleurs, #emails… (ou #etr-liens : un élément à l'intérieur d'un onglet).
		var depart = 0;
		var ancre  = window.location.hash.replace( '#', '' );
		if ( ancre ) {
			var cible = document.getElementById( 'etr-onglet-' + ancre ) || document.getElementById( ancre );
			var parent = cible && cible.closest ? cible.closest( '.etr-onglet' ) : null;
			if ( parent ) {
				depart = sections.indexOf( parent );
			}
		}
		activer( Math.max( 0, depart ), false );
		if ( ancre && document.getElementById( ancre ) && ! document.getElementById( ancre ).classList.contains( 'etr-onglet' ) ) {
			document.getElementById( ancre ).scrollIntoView();
		}
		window.addEventListener( 'hashchange', function () {
			var h = document.getElementById( 'etr-onglet-' + window.location.hash.replace( '#', '' ) );
			if ( h ) {
				activer( sections.indexOf( h ), false );
			}
		} );
	}

	/* ---------------------- Modifications non enregistrées ---------------------- */
	var formulaire = document.querySelector( '[data-etr-formulaire]' );
	if ( formulaire ) {
		var etat    = document.querySelector( '[data-etr-etat]' );
		var modifie = false;
		var noter   = function () {
			if ( ! modifie ) {
				modifie = true;
				if ( etat ) {
					etat.hidden = false;
				}
			}
		};
		formulaire.addEventListener( 'input', noter );
		formulaire.addEventListener( 'change', noter );
		formulaire.addEventListener( 'submit', function () {
			modifie = false;
		} );
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( modifie ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );
	}

	/* ---------------------- Recherche dans les Fonctions ---------------------- */
	var recherche = document.querySelector( '[data-etr-recherche]' );
	if ( recherche ) {
		var cartes  = Array.prototype.slice.call( document.querySelectorAll( '[data-etr-carte]' ) );
		var groupes = Array.prototype.slice.call( document.querySelectorAll( '[data-etr-groupe]' ) );
		var vide    = document.querySelector( '[data-etr-vide]' );
		var compte  = document.querySelector( '[data-etr-compte]' );
		var normaliser = function ( t ) {
			return String( t ).normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).toLowerCase().trim();
		};
		var majCompte = function () {
			if ( ! compte ) {
				return;
			}
			var actives = cartes.filter( function ( c ) {
				var i = c.querySelector( '.etr-interrupteur input[type="checkbox"]' );
				return i && i.checked;
			} ).length;
			compte.textContent = compte.getAttribute( 'data-modele' ).replace( '%1$s', actives ).replace( '%2$s', cartes.length );
		};
		recherche.addEventListener( 'input', function () {
			var mots  = normaliser( recherche.value ).split( /\s+/ ).filter( Boolean );
			var total = 0;
			cartes.forEach( function ( carte ) {
				var texte = carte.getAttribute( 'data-recherche' );
				var ok    = mots.every( function ( mot ) {
					return texte.indexOf( mot ) !== -1;
				} );
				carte.hidden = ! ok;
				total += ok ? 1 : 0;
			} );
			groupes.forEach( function ( groupe ) {
				groupe.hidden = ! groupe.querySelector( '[data-etr-carte]:not([hidden])' );
			} );
			if ( vide ) {
				vide.hidden = total > 0;
			}
		} );
		recherche.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault(); // Entrée ne doit pas enregistrer le formulaire.
			}
		} );
		document.addEventListener( 'change', function ( e ) {
			if ( e.target.closest && e.target.closest( '.etr-interrupteur' ) ) {
				majCompte();
			}
		} );
	}
}() );

/* Liens « Ajouter… » qui déplient le formulaire visé (<details>), puis y amènent. */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var lien = e.target.closest ? e.target.closest( '[data-etr-ouvrir]' ) : null;
		var cible = lien ? document.getElementById( lien.getAttribute( 'data-etr-ouvrir' ) ) : null;
		if ( cible ) {
			e.preventDefault();
			cible.open = true;
			cible.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			var champ = cible.querySelector( 'input:not([type="hidden"])' );
			if ( champ ) {
				champ.focus( { preventScroll: true } );
			}
		}
	} );
}() );
