<?php
/**
 * Routeur du serveur PHP intégré (php -S) pour les tests : fichiers existants servis tels quels,
 * le reste par WordPress.
 *
 * @package EspaceTraiteur
 */

$racine = $_SERVER['DOCUMENT_ROOT'];
$chemin = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$cible  = $racine . $chemin;
if ( '/' !== $chemin && is_file( $cible ) ) {
	return false;
}
if ( '/' !== $chemin && is_dir( $cible ) && is_file( rtrim( $cible, '/' ) . '/index.php' ) ) {
	chdir( rtrim( $cible, '/' ) );
	$_SERVER['SCRIPT_NAME'] = rtrim( $chemin, '/' ) . '/index.php';
	$_SERVER['PHP_SELF']    = $_SERVER['SCRIPT_NAME'];
	require rtrim( $cible, '/' ) . '/index.php';
	return true;
}
chdir( $racine );
require $racine . '/index.php';
