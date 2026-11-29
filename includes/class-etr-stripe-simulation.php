<?php
/**
 * Paiement en ligne : mode simulation (bac à sable), sans compte Stripe.
 *
 * Quand l'administrateur l'active (Fonctions › Paiement en ligne), les appels à l'API Stripe sont
 * remplacés par une imitation locale : le traiteur est envoyé sur une page de paiement de test du
 * site (« Payer (simulation) », « Simuler un refus »), puis le plugin enregistre le paiement
 * exactement comme avec Stripe (retour, acompte reçu, empreinte de caution, débit, libération).
 * Aucun argent n'est jamais débité.
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stripe simulé.
 */
class ETR_Stripe_Simulation {

	const OPTION = 'etr_stripe_simulation';
	const PARAM  = 'etr_paiement_test';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'page' ), 3 );
		add_action( 'admin_notices', array( __CLASS__, 'avertissement_admin' ) );
	}

	/**
	 * Mode simulation actif ?
	 *
	 * @return bool
	 */
	public static function actif() {
		return ETR_Modules::actif( 'stripe' ) && ! empty( ETR_Stripe::parametres()['simulation'] );
	}

	/* ------------------------------------------------------------------ */
	/* Imitation de l'API                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Objets simulés (sessions, intentions de paiement), les plus récents gardés.
	 *
	 * @return array
	 */
	private static function etat() {
		$e = get_option( self::OPTION, array() );
		return is_array( $e ) ? $e : array();
	}

	/**
	 * Enregistre l'état (au plus 300 objets, les plus anciens oubliés).
	 *
	 * @param array $e État.
	 */
	private static function garder( $e ) {
		if ( count( $e ) > 300 ) {
			uasort(
				$e,
				function ( $a, $b ) {
					return (int) $a['created'] - (int) $b['created'];
				}
			);
			$e = array_slice( $e, -300, null, true );
		}
		update_option( self::OPTION, $e, false );
	}

	/**
	 * Réponse d'erreur au format de ETR_Stripe::api().
	 *
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function erreur( $message ) {
		return new WP_Error( 'etr_stripe', $message );
	}

	/**
	 * Appel simulé : mêmes chemins et mêmes réponses utiles que l'API Stripe.
	 *
	 * @param string $methode GET | POST.
	 * @param string $chemin  Chemin (checkout/sessions…).
	 * @param array  $params  Paramètres.
	 * @return array|WP_Error
	 */
	public static function api( $methode, $chemin, $params = array() ) {
		$e = self::etat();

		if ( 'customers' === $chemin ) {
			return array( 'id' => 'cus_sim_' . substr( md5( (string) ( $params['email'] ?? '' ) ), 0, 12 ) );
		}
		if ( 'checkout/sessions' === $chemin && 'POST' === $methode ) {
			$id       = 'cs_sim_' . strtolower( wp_generate_password( 16, false ) );
			$manuel   = isset( $params['payment_intent_data']['capture_method'] ) && 'manual' === $params['payment_intent_data']['capture_method'];
			$e[ $id ] = array(
				'objet'    => 'session',
				'created'  => time(),
				'statut'   => 'open',
				'mode'     => (string) ( $params['mode'] ?? 'payment' ),
				'manuel'   => $manuel,
				'montant'  => (int) ( $params['line_items'][0]['price_data']['unit_amount'] ?? 0 ),
				'libelle'  => (string) ( $params['line_items'][0]['price_data']['product_data']['name'] ?? __( 'Enregistrement de la carte (caution)', 'espace-traiteur' ) ),
				'metadata' => (array) ( $params['metadata'] ?? array() ),
				'customer' => (string) ( $params['customer'] ?? '' ),
				'succes'   => (string) ( $params['success_url'] ?? '' ),
				'annule'   => (string) ( $params['cancel_url'] ?? '' ),
			);
			self::garder( $e );
			return array(
				'id'  => $id,
				'url' => add_query_arg( self::PARAM, $id, home_url( '/' ) ),
			);
		}
		if ( preg_match( '#^checkout/sessions/([a-z0-9_]+)(/expire)?$#', $chemin, $m ) ) {
			$s = $e[ $m[1] ] ?? null;
			if ( ! $s || 'session' !== $s['objet'] ) {
				return self::erreur( 'No such checkout.session' );
			}
			if ( ! empty( $m[2] ) ) {
				if ( 'open' === $s['statut'] ) {
					$e[ $m[1] ]['statut'] = 'expired';
					self::garder( $e );
				}
				return array( 'id' => $m[1], 'status' => 'expired' );
			}
			$paye = 'paid' === $s['statut'];
			return array(
				'id'             => $m[1],
				'object'         => 'checkout.session',
				'mode'           => $s['mode'],
				'metadata'       => $s['metadata'],
				'customer'       => $s['customer'] ? $s['customer'] : null,
				'status'         => $paye ? 'complete' : $s['statut'],
				'payment_status' => $paye && ! $s['manuel'] && 'setup' !== $s['mode'] ? 'paid' : 'unpaid',
				'payment_intent' => 'setup' === $s['mode'] || ! $paye ? null : 'pi_sim_' . substr( $m[1], 7 ),
				'setup_intent'   => 'setup' === $s['mode'] && $paye ? 'seti_sim_' . substr( $m[1], 7 ) : null,
			);
		}
		if ( preg_match( '#^setup_intents/seti_sim_([a-z0-9]+)$#', $chemin, $m ) ) {
			$s = $e[ 'cs_sim_' . $m[1] ] ?? null;
			return $s ? array(
				'id'             => 'seti_sim_' . $m[1],
				'status'         => 'paid' === $s['statut'] ? 'succeeded' : 'requires_payment_method',
				'payment_method' => 'pm_sim_' . $m[1],
				'customer'       => $s['customer'],
			) : self::erreur( 'No such setup_intent' );
		}
		if ( preg_match( '#^payment_methods/(pm_sim_[a-z0-9]+)/detach$#', $chemin, $m ) ) {
			return array( 'id' => $m[1] );
		}
		if ( 'payment_intents' === $chemin && 'POST' === $methode ) {
			// Débit de la carte enregistrée (casse) : toujours accepté.
			$id       = 'pi_sim_off' . strtolower( wp_generate_password( 12, false ) );
			$e[ $id ] = array(
				'objet'   => 'pi',
				'created' => time(),
				'statut'  => 'succeeded',
				'montant' => (int) ( $params['amount'] ?? 0 ),
				'recu'    => (int) ( $params['amount'] ?? 0 ),
			);
			self::garder( $e );
			return self::pi( $id, $e[ $id ] );
		}
		if ( preg_match( '#^payment_intents/(pi_sim_([a-z0-9]+))(/(capture|cancel))?$#', $chemin, $m ) ) {
			$cle = isset( $e[ $m[1] ] ) ? $m[1] : 'cs_sim_' . $m[2];
			$o   = $e[ $cle ] ?? null;
			if ( ! $o ) {
				return self::erreur( 'No such payment_intent' );
			}
			if ( 'session' === $o['objet'] && ! isset( $o['pi_statut'] ) ) {
				$o['pi_statut'] = 'paid' !== $o['statut'] ? 'requires_payment_method' : ( $o['manuel'] ? 'requires_capture' : 'succeeded' );
				$o['recu']      = 'succeeded' === $o['pi_statut'] ? $o['montant'] : 0;
			}
			$statut = 'session' === $o['objet'] ? $o['pi_statut'] : $o['statut'];
			if ( ! empty( $m[4] ) ) {
				if ( 'requires_capture' !== $statut ) {
					return self::erreur( 'This PaymentIntent could not be ' . ( 'capture' === $m[4] ? 'captured' : 'canceled' ) . ' because it has a status of ' . $statut . '.' );
				}
				if ( 'capture' === $m[4] ) {
					$o['pi_statut'] = 'succeeded';
					$o['recu']      = min( (int) $o['montant'], (int) ( $params['amount_to_capture'] ?? $o['montant'] ) );
				} else {
					$o['pi_statut'] = 'canceled';
				}
				$e[ $cle ] = $o;
				self::garder( $e );
			}
			return self::pi( $m[1], $o );
		}
		return self::erreur( 'Simulation : appel non prévu (' . $chemin . ').' );
	}

	/**
	 * Intention de paiement au format Stripe.
	 *
	 * @param string $id Identifiant.
	 * @param array  $o  Objet simulé.
	 * @return array
	 */
	private static function pi( $id, $o ) {
		$statut = 'session' === $o['objet'] ? $o['pi_statut'] : $o['statut'];
		return array(
			'id'              => $id,
			'object'          => 'payment_intent',
			'status'          => $statut,
			'amount'          => (int) $o['montant'],
			'amount_received' => (int) ( $o['recu'] ?? 0 ),
			'created'         => (int) $o['created'],
		);
	}

	/* ------------------------------------------------------------------ */
	/* Page de paiement de test                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Page de paiement simulée (à la place de checkout.stripe.com).
	 */
	public static function page() {
		if ( ! isset( $_GET[ self::PARAM ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- simple affichage, l'envoi vérifie un jeton.
			return;
		}
		$id = sanitize_key( wp_unslash( $_GET[ self::PARAM ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$e  = self::etat();
		$s  = $e[ $id ] ?? null;
		// Seulement en mode simulation, et pour le traiteur de la demande.
		if ( ! self::actif() || ! $s || 'session' !== $s['objet'] || ! is_user_logged_in() || ! etr_peut_voir_demande( (int) ( $s['metadata']['demande'] ?? 0 ) ) ) {
			wp_die( esc_html__( 'Page de paiement introuvable.', 'espace-traiteur' ), '', array( 'response' => 404 ) );
		}
		$erreur = '';
		if ( isset( $_SERVER['REQUEST_METHOD'], $_POST['choix'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			check_admin_referer( 'etr_paiement_test_' . $id, 'etr_nonce' );
			$choix = sanitize_key( wp_unslash( $_POST['choix'] ) );
			if ( 'open' !== $s['statut'] ) {
				$erreur = __( 'Cette page de paiement n’est plus valable : revenez à votre demande et recommencez.', 'espace-traiteur' );
			} elseif ( 'refus' === $choix ) {
				$erreur = __( 'Votre carte a été refusée (simulation). Rien n’a été débité : essayez « Payer ».', 'espace-traiteur' );
			} else {
				$e[ $id ]['statut'] = 'paid';
				self::garder( $e );
				wp_safe_redirect( str_replace( '{CHECKOUT_SESSION_ID}', $id, $s['succes'] ) );
				exit;
			}
		}
		$montant = $s['montant'] / 100;
		$action  = 'setup' === $s['mode']
			? __( 'Enregistrer la carte', 'espace-traiteur' )
			/* translators: %s : montant. */
			: sprintf( $s['manuel'] ? __( 'Bloquer %s (empreinte)', 'espace-traiteur' ) : __( 'Payer %s', 'espace-traiteur' ), ETR_Devis::prix( $montant ) );
		nocache_headers();
		etr_entetes_securite();
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?php esc_html_e( 'Paiement de test', 'espace-traiteur' ); ?></title>
<style>
	:root { color-scheme: light; }
	* { box-sizing: border-box; }
	body { margin: 0; min-height: 100vh; background: #f6f9fc; color: #30313d; font: 16px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
	.bandeau { padding: 10px 16px; background: #fff4e5; color: #8a4b00; font-size: 14px; font-weight: 600; text-align: center; border-bottom: 1px solid #f5d9b0; }
	main { max-width: 440px; margin: 0 auto; padding: 32px 20px 48px; }
	.site { margin: 0 0 4px; color: #6a7383; font-size: 14px; }
	h1 { margin: 0 0 4px; font-size: 32px; font-weight: 600; font-variant-numeric: tabular-nums; }
	.libelle { margin: 0 0 28px; color: #6a7383; }
	.carte { padding: 20px; border: 1px solid #e3e8ee; border-radius: 12px; background: #fff; box-shadow: 0 2px 6px rgba(50, 50, 93, .06); }
	label { display: block; margin: 0 0 6px; font-size: 14px; font-weight: 500; }
	.champ { padding: 12px 14px; border: 1px solid #e3e8ee; border-radius: 8px; background: #f6f9fc; color: #6a7383; font-variant-numeric: tabular-nums; margin: 0 0 16px; }
	button { width: 100%; min-height: 48px; margin: 4px 0 0; border: 0; border-radius: 8px; background: #635bff; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
	button.second { background: #fff; color: #30313d; border: 1px solid #e3e8ee; }
	.erreur { margin: 0 0 16px; padding: 12px 14px; border-radius: 8px; background: #fde8e8; color: #a3242b; font-size: 14px; }
	.annuler { display: block; margin: 20px 0 0; color: #635bff; text-align: center; text-decoration: none; }
	.note { margin: 20px 0 0; color: #6a7383; font-size: 13px; text-align: center; }
</style></head>
<body>
<p class="bandeau"><?php esc_html_e( 'MODE TEST — paiement simulé, aucun argent n’est débité', 'espace-traiteur' ); ?></p>
<main>
	<p class="site"><?php echo esc_html( etr_nom_site() ); ?></p>
	<h1><?php echo esc_html( 'setup' === $s['mode'] ? __( 'Caution', 'espace-traiteur' ) : ETR_Devis::prix( $montant ) ); ?></h1>
	<p class="libelle"><?php echo esc_html( $s['libelle'] ); ?></p>
	<form method="post" class="carte">
		<?php wp_nonce_field( 'etr_paiement_test_' . $id, 'etr_nonce' ); ?>
		<?php if ( $erreur ) : ?>
			<p class="erreur" role="alert"><?php echo esc_html( $erreur ); ?></p>
		<?php endif; ?>
		<label><?php esc_html_e( 'Carte de test', 'espace-traiteur' ); ?></label>
		<p class="champ">4242 4242 4242 4242 · 12/34 · 123</p>
		<button type="submit" name="choix" value="payer"><?php echo esc_html( $action . ' ' . __( '(simulation)', 'espace-traiteur' ) ); ?></button>
		<button type="submit" name="choix" value="refus" class="second"><?php esc_html_e( 'Simuler un refus de carte', 'espace-traiteur' ); ?></button>
	</form>
	<a class="annuler" href="<?php echo esc_url( $s['annule'] ); ?>"><?php esc_html_e( '← Annuler et revenir', 'espace-traiteur' ); ?></a>
	<p class="note"><?php esc_html_e( 'Page de test du site, à la place de la page de paiement Stripe. Le mode test se désactive dans Espace traiteur › Fonctions › Paiement en ligne.', 'espace-traiteur' ); ?></p>
</main>
</body></html>
		<?php
		exit;
	}

	/**
	 * Rappel dans l'administration : le mode test est actif.
	 */
	public static function avertissement_admin() {
		if ( ! self::actif() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Espace traiteur : paiement en ligne en mode test.', 'espace-traiteur' ) . '</strong> ' . esc_html__( 'Les paiements sont simulés, aucun argent n’est encaissé. Désactivez le mode test (Fonctions › Paiement en ligne) avant d’ouvrir le paiement aux traiteurs.', 'espace-traiteur' ) . '</p></div>';
	}
}
