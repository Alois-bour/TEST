<?php
/**
 * Tests de bout en bout : site de test isolé.
 *
 * - Aucun e-mail ne part : chacun est écrit dans wp-content/e2e-mails.log.
 * - Aucun appel vers Internet (cartographie, prix du gazole, Stripe, notifications) :
 *   seules les adresses locales répondent.
 * - Prix du catalogue simulé (12 € l'article) quand l'option « etr_e2e_prix » est active.
 *
 * Copié dans wp-content/mu-plugins par tests/e2e/installer.sh. Jamais sur le site réel.
 *
 * @package EspaceTraiteur
 */

add_filter(
	'pre_wp_mail',
	function ( $retour, $mail ) {
		$ligne = 'A: ' . implode( ', ', (array) $mail['to'] ) . "\nOBJET: " . $mail['subject'] . "\n" . wp_strip_all_tags( $mail['message'] ) . "\n-----\n";
		file_put_contents( WP_CONTENT_DIR . '/e2e-mails.log', $ligne, FILE_APPEND );
		do_action( 'wp_mail_succeeded', $mail ); // Comme un envoi réussi (relevé de la page Santé).
		return true;
	},
	10,
	2
);

add_filter(
	'pre_http_request',
	function ( $retour, $args, $url ) {
		$hote = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( in_array( $hote, array( 'localhost', '127.0.0.1' ), true ) ) {
			return $retour;
		}
		return new WP_Error( 'e2e_hors_ligne', 'Tests : pas d’accès à Internet (' . $hote . ').' );
	},
	10,
	3
);

add_filter(
	'etr_prix_unitaire',
	function ( $prix ) {
		return get_option( 'etr_e2e_prix' ) ? 12.0 : $prix;
	}
);
