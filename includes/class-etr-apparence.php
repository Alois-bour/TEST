<?php
/**
 * Couleurs de l'application de l'équipe et de l'espace traiteur, réglables dans
 * Espace traiteur › Réglages › Couleurs. Elles remplacent les variables CSS des feuilles
 * de style (mode clair ; le mode sombre garde ses couleurs), la couleur de la barre d'état
 * (manifestes) et celle des e-mails.
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Couleurs.
 */
class ETR_Apparence {

	const OPTION = 'etr_couleurs';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'reglages' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ), 30 );
		add_filter( 'etr_mail_couleurs', array( __CLASS__, 'couleurs_mail' ) );
	}

	/**
	 * Couleurs par défaut et libellés.
	 *
	 * @return array clé => { défaut, libellé, espace }
	 */
	public static function champs() {
		return array(
			'equipe_accent'   => array( '#4d5b3e', __( 'Couleur principale (boutons, liens, onglet actif)', 'espace-traiteur' ), 'equipe' ),
			'equipe_entete'   => array( '#2c3424', __( 'Menu et en-tête', 'espace-traiteur' ), 'equipe' ),
			'equipe_fond'     => array( '#faf9f6', __( 'Fond des pages', 'espace-traiteur' ), 'equipe' ),
			'traiteur_accent' => array( '#4d5b3e', __( 'Couleur principale (boutons, liens, étapes)', 'espace-traiteur' ), 'traiteur' ),
			'traiteur_menu'   => array( '#efebe4', __( 'Menu et en-tête', 'espace-traiteur' ), 'traiteur' ),
			'traiteur_encre'  => array( '#1d1d1b', __( 'Titres et texte foncé', 'espace-traiteur' ), 'traiteur' ),
			'attente'         => array( '#875c0d', __( 'À faire, en attente, reste à payer (ambre)', 'espace-traiteur' ), 'commun' ),
			'attente_fond'    => array( '#f8eedb', __( 'Fond des pastilles et alertes (ambre clair)', 'espace-traiteur' ), 'commun' ),
			'erreur'          => array( '#a3342a', __( 'Erreurs, manquants, casse (rouge)', 'espace-traiteur' ), 'commun' ),
			'secondaire'      => array( '#6b655f', __( 'Textes secondaires (gris)', 'espace-traiteur' ), 'commun' ),
			'livraison'       => array( '#8a9d68', __( 'Livraisons au planning (sauge)', 'espace-traiteur' ), 'commun' ),
			'reprise'         => array( '#3a6f96', __( 'Reprises au planning (bleu)', 'espace-traiteur' ), 'commun' ),
		);
	}

	/**
	 * Couleurs enregistrées.
	 *
	 * @return array<string,string>
	 */
	public static function couleurs() {
		$enreg  = get_option( self::OPTION, array() );
		$enreg  = is_array( $enreg ) ? $enreg : array();
		$retour = array();
		foreach ( self::champs() as $cle => $champ ) {
			$valeur         = isset( $enreg[ $cle ] ) ? sanitize_hex_color( $enreg[ $cle ] ) : '';
			$retour[ $cle ] = $valeur ? $valeur : $champ[0];
		}
		return $retour;
	}

	/**
	 * Déclare l'option (page Réglages).
	 */
	public static function reglages() {
		register_setting(
			'etr_reglages',
			self::OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => function ( $saisie ) {
					$propre = array();
					foreach ( self::champs() as $cle => $champ ) {
						$valeur = isset( $saisie[ $cle ] ) ? sanitize_hex_color( $saisie[ $cle ] ) : '';
						if ( $valeur && strtolower( $valeur ) !== $champ[0] ) { // Couleur d'origine : rien à garder.
							$propre[ $cle ] = $valeur;
						}
					}
					return ! empty( $saisie['reinitialiser'] ) ? array() : $propre;
				},
			)
		);
	}

	/**
	 * Champs de la page Réglages.
	 */
	public static function champs_reglages() {
		$c      = self::couleurs();
		$titres = array(
			'equipe'   => __( 'Application de l’équipe', 'espace-traiteur' ),
			'traiteur' => __( 'Espace traiteur (et e-mails)', 'espace-traiteur' ),
			'commun'   => __( 'États et planning (les deux espaces)', 'espace-traiteur' ),
		);
		echo '<tr><th scope="row" colspan="2"><h2 style="margin:16px 0 0">' . esc_html__( 'Couleurs', 'espace-traiteur' ) . '</h2></th></tr>';
		foreach ( $titres as $espace => $titre ) {
			echo '<tr><th scope="row">' . esc_html( $titre ) . '</th><td><fieldset class="etr-couleurs">';
			foreach ( self::champs() as $cle => $champ ) {
				if ( $champ[2] !== $espace ) {
					continue;
				}
				$modifiee = strtolower( $c[ $cle ] ) !== $champ[0];
				echo '<p class="etr-couleur"><label><input type="color" name="' . esc_attr( self::OPTION . '[' . $cle . ']' ) . '" value="' . esc_attr( $c[ $cle ] ) . '" data-defaut="' . esc_attr( $champ[0] ) . '" style="width:48px;height:32px;padding:0;vertical-align:middle"> ' . esc_html( $champ[1] ) . '</label> <code data-code>' . esc_html( $c[ $cle ] ) . '</code>';
				/* translators: %s : couleur d'origine. */
				echo ' <span class="description" data-origine' . ( $modifiee ? '' : ' hidden' ) . '>' . esc_html( sprintf( __( 'modifiée · d’origine %s', 'espace-traiteur' ), $champ[0] ) ) . '</span>';
				echo ' <button type="button" class="button-link" data-remettre' . ( $modifiee ? '' : ' hidden' ) . '>' . esc_html__( 'Remettre par défaut', 'espace-traiteur' ) . '</button></p>';
			}
			echo '</fieldset></td></tr>';
		}
		echo '<tr><th scope="row"></th><td><button type="submit" class="button" name="' . esc_attr( self::OPTION ) . '[reinitialiser]" value="1" data-tout-remettre>' . esc_html__( 'Remettre toutes les couleurs par défaut', 'espace-traiteur' ) . '</button>';
		echo '<p class="description">' . esc_html__( '« Remettre par défaut » sur une couleur prend effet en enregistrant la page. Les nuances (survol, fonds clairs) sont calculées à partir de ces couleurs. Le mode sombre de l’application garde ses propres couleurs.', 'espace-traiteur' ) . '</p></td></tr>';
		?>
		<script>
		( function () {
			document.querySelectorAll( '.etr-couleur' ).forEach( function ( ligne ) {
				var champ = ligne.querySelector( 'input[type=color]' );
				var maj   = function () {
					var modifiee = champ.value.toLowerCase() !== champ.getAttribute( 'data-defaut' );
					ligne.querySelector( '[data-code]' ).textContent = champ.value;
					ligne.querySelector( '[data-origine]' ).hidden = ! modifiee;
					ligne.querySelector( '[data-remettre]' ).hidden = ! modifiee;
				};
				champ.addEventListener( 'input', maj );
				ligne.querySelector( '[data-remettre]' ).addEventListener( 'click', function () {
					champ.value = champ.getAttribute( 'data-defaut' );
					maj();
				} );
			} );
			var tout = document.querySelector( '[data-tout-remettre]' );
			if ( tout ) {
				tout.addEventListener( 'click', function ( e ) {
					if ( ! window.confirm( <?php echo wp_json_encode( __( 'Remettre toutes les couleurs d’origine ? Les autres réglages de la page sont enregistrés tels quels.', 'espace-traiteur' ) ); ?> ) ) {
						e.preventDefault();
					}
				} );
			}
		}() );
		</script>
		<?php
	}

	/**
	 * Mélange deux couleurs.
	 *
	 * @param string $a     Couleur.
	 * @param string $b     Couleur.
	 * @param float  $poids Part de $b (0 à 1).
	 * @return string
	 */
	public static function melanger( $a, $b, $poids ) {
		$ca = sscanf( $a, '#%02x%02x%02x' );
		$cb = sscanf( $b, '#%02x%02x%02x' );
		$r  = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$r[] = (int) round( $ca[ $i ] * ( 1 - $poids ) + $cb[ $i ] * $poids );
		}
		return vsprintf( '#%02x%02x%02x', $r );
	}

	/**
	 * Variables CSS d'un espace.
	 *
	 * @param string $espace equipe | traiteur.
	 * @return string
	 */
	public static function variables( $espace ) {
		$c = self::couleurs();
		if ( 'equipe' === $espace ) {
			$v = array(
				'--etr-olive'       => $c['equipe_accent'],
				'--etr-olive-fonce' => self::melanger( $c['equipe_accent'], '#000000', 0.22 ),
				'--etr-olive-clair' => self::melanger( $c['equipe_accent'], '#ffffff', 0.9 ),
				'--etr-nuit'        => $c['equipe_entete'],
				'--etr-voile'       => $c['equipe_fond'],
			);
		} else {
			$v = array(
				'--etr-olive'       => $c['traiteur_accent'],
				'--etr-olive-fonce' => self::melanger( $c['traiteur_accent'], '#000000', 0.22 ),
				'--etr-olive-clair' => self::melanger( $c['traiteur_accent'], '#ffffff', 0.9 ),
				'--etr-lin'         => $c['traiteur_menu'],
				'--etr-encre'       => $c['traiteur_encre'],
			);
		}
		$v += array(
			'--etr-ambre'       => $c['attente'],
			'--etr-ambre-clair' => $c['attente_fond'],
			'--etr-rouge'       => $c['erreur'],
			'--etr-gris'        => $c['secondaire'],
			'--etr-sauge'       => $c['livraison'],
			'--etr-bleu'        => $c['reprise'],
		);
		$css = '';
		foreach ( $v as $nom => $valeur ) {
			$css .= $nom . ':' . $valeur . ';';
		}
		return $css;
	}

	/**
	 * Feuille de style des couleurs, après celles du plugin (mode clair seulement).
	 */
	public static function styles() {
		$defauts = array();
		foreach ( self::champs() as $cle => $champ ) {
			$defauts[ $cle ] = $champ[0];
		}
		if ( self::couleurs() === $defauts ) {
			return; // Couleurs d'origine : rien à ajouter.
		}
		if ( class_exists( 'ETR_Gestion' ) && ETR_Gestion::actif() && wp_style_is( 'espace-traiteur-gestion', 'enqueued' ) ) {
			wp_add_inline_style( 'espace-traiteur-gestion', '@media not all and (prefers-color-scheme: dark){body .etr-gestion,body .etr-gestion .etr-app{' . self::variables( 'equipe' ) . '}}' );
		} elseif ( wp_style_is( 'espace-traiteur', 'enqueued' ) ) {
			wp_add_inline_style( 'espace-traiteur', 'body .etr-app,body .etr-auth{' . self::variables( 'traiteur' ) . '}' );
		}
	}

	/**
	 * Couleur de la barre d'état de l'application installée.
	 *
	 * @param string $espace equipe | traiteur.
	 * @return string
	 */
	public static function barre( $espace ) {
		$c = self::couleurs();
		return 'equipe' === $espace ? $c['equipe_entete'] : $c['traiteur_menu'];
	}

	/**
	 * Couleurs des e-mails : celles de l'espace traiteur.
	 *
	 * @param array $couleurs Couleurs.
	 * @return array
	 */
	public static function couleurs_mail( $couleurs ) {
		$c                  = self::couleurs();
		$couleurs['accent'] = $c['traiteur_accent'];
		$couleurs['encre']  = $c['traiteur_encre'];
		$couleurs['fond']   = self::melanger( $c['traiteur_menu'], '#ffffff', 0.35 );
		$couleurs['clair']  = self::melanger( $c['traiteur_menu'], '#ffffff', 0.6 );
		return $couleurs;
	}
}
