<?php
/**
 * Espace traiteur : page « Confirmer ma commande ». Accepter le devis, signer le contrat et
 * régler l'acompte, dans cet ordre, sur une seule page guidée (selon les fonctions activées).
 *
 * Les formulaires sont ceux du devis, du contrat et du paiement en ligne (mêmes contrôles) ;
 * après chaque étape, le traiteur revient ici (champ « etr_retour »).
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Confirmation de la commande par le traiteur.
 */
class ETR_Confirmation {

	/**
	 * Page en cours d'affichage (les formulaires y ajoutent leur champ de retour).
	 *
	 * @var bool
	 */
	public static $en_cours = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'etr_traiteur_vue_confirmer', array( __CLASS__, 'vue' ) );
		add_filter( 'etr_traiteur_taches', array( __CLASS__, 'taches' ), 50, 2 );
	}

	/**
	 * Adresse de la page.
	 *
	 * @param int $id Demande.
	 * @return string
	 */
	public static function url( $id ) {
		return etr_url( array( 'etr_vue' => 'confirmer', 'id' => (int) $id ) );
	}

	/**
	 * Étapes de la confirmation : clé => { titre, fait, resume, pret }.
	 *
	 * « pret » : l'étape peut se faire maintenant (le contrat attend le devis accepté, le
	 * paiement en ligne de l'acompte attend le contrat signé).
	 *
	 * @param int $id Demande.
	 * @return array
	 */
	public static function etapes( $id ) {
		$e = array();
		if ( ETR_Modules::actif( 'devis' ) ) {
			$d          = ETR_Devis::devis( $id );
			$fait       = $d && ! empty( $d['accepte'] );
			$e['devis'] = array(
				'titre'  => __( 'Accepter le devis', 'espace-traiteur' ),
				'fait'   => $fait,
				'resume' => $fait
					/* translators: %s : date. */
					? sprintf( __( 'Accepté le %s', 'espace-traiteur' ), wp_date( 'j F', (int) $d['accepte']['le'] ) )
					: ( $d
						/* translators: 1 : montant, 2 : date. */
						? sprintf( __( '%1$s · valable jusqu’au %2$s', 'espace-traiteur' ), ETR_Devis::prix( $d['total'] ), etr_format_date( $d['valable'] ) )
						: __( 'En préparation par notre équipe', 'espace-traiteur' ) ),
				'pret'   => $d && ETR_Devis::acceptable( $id ),
			);
		}
		if ( ETR_Modules::actif( 'contrat' ) && class_exists( 'ETR_Contrat' ) ) {
			$etat         = ETR_Contrat::etat( $id );
			$signe        = ETR_Contrat::signe( $id );
			$e['contrat'] = array(
				'titre'  => __( 'Signer le contrat de location', 'espace-traiteur' ),
				'fait'   => 'signe' === $etat,
				'resume' => 'signe' === $etat && $signe
					/* translators: %s : date. */
					? sprintf( __( 'Signé le %s', 'espace-traiteur' ), wp_date( 'j F', (int) $signe['le'] ) )
					: ( 'attente' === $etat ? __( 'Après l’acceptation du devis', 'espace-traiteur' ) : __( 'À lire, puis à signer du doigt', 'espace-traiteur' ) ),
				'pret'   => in_array( $etat, array( 'a_signer', 'a_resigner' ), true ),
			);
		}
		if ( ETR_Modules::actif( 'acompte' ) ) {
			$a = ETR_Devis::acompte( $id );
			if ( (float) $a['acompte'] > 0 ) {
				$contrat      = ! isset( $e['contrat'] ) || $e['contrat']['fait'];
				$e['acompte'] = array(
					/* translators: %s : montant. */
					'titre'  => sprintf( __( 'Régler l’acompte de %s', 'espace-traiteur' ), ETR_Devis::prix( $a['acompte'] ) ),
					'fait'   => (bool) $a['acompte_recu'],
					'resume' => $a['acompte_recu']
						/* translators: %s : date. */
						? sprintf( __( 'Reçu le %s', 'espace-traiteur' ), etr_format_date( $a['acompte_recu'] ) )
						: ( $contrat ? ( self::paiement_en_ligne( $id ) ? __( 'Par carte, en ligne', 'espace-traiteur' ) : __( 'Par virement', 'espace-traiteur' ) ) : __( 'Après la signature du contrat', 'espace-traiteur' ) ),
					'pret'   => ! $a['acompte_recu'] && $contrat,
				);
			}
		}
		return $e;
	}

	/**
	 * L'acompte se paie-t-il en ligne ?
	 *
	 * @param int $id Demande.
	 * @return bool
	 */
	private static function paiement_en_ligne( $id ) {
		return class_exists( 'ETR_Stripe' ) && ETR_Stripe::pret() && ETR_Stripe::a_payer( $id, 'acompte', false ) > 0;
	}

	/**
	 * Reste-t-il quelque chose à confirmer ?
	 *
	 * @param int $id Demande.
	 * @return bool
	 */
	public static function a_confirmer( $id ) {
		if ( 'validee' !== etr_get_statut( $id ) ) {
			return false;
		}
		foreach ( self::etapes( $id ) as $e ) {
			if ( ! $e['fait'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * « Actions de votre part » : une seule action « Confirmer ma commande » à la place du devis,
	 * du contrat et de l'acompte (la caution, le solde et l'avis restent à part).
	 *
	 * @param array[] $t  Tâches { texte, lien }.
	 * @param int     $id Demande.
	 * @return array[]
	 */
	public static function taches( $t, $id ) {
		if ( ! self::a_confirmer( $id ) ) {
			return $t;
		}
		$acompte = strstr( __( 'Payer l’acompte de %s', 'espace-traiteur' ), '%', true );
		$t       = array_values(
			array_filter(
				$t,
				function ( $tache ) use ( $acompte ) {
					return ! in_array( $tache[1], array( '#etr-devis-accepter', '#etr-contrat' ), true ) && 0 !== strpos( $tache[0], (string) $acompte );
				}
			)
		);
		$restent = count( array_filter( self::etapes( $id ), function ( $e ) { return ! $e['fait']; } ) );
		/* translators: %s : nombre d'étapes. */
		array_unshift( $t, array( sprintf( _n( 'Confirmer ma commande (%s étape)', 'Confirmer ma commande (%s étapes)', $restent, 'espace-traiteur' ), number_format_i18n( $restent ) ), self::url( $id ) ) );
		return $t;
	}

	/**
	 * La page.
	 */
	public static function vue() {
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- simple affichage.
		$retour = '<a class="etr-retour" href="' . esc_url( etr_url( array( 'etr_vue' => 'demande', 'id' => $id ) ) ) . '">' . ETR_Frontend::icone( 'retour' ) . '<span>' . esc_html__( 'Ma demande', 'espace-traiteur' ) . '</span></a>';
		if ( ! $id || 'etr_demande' !== get_post_type( $id ) || ! etr_peut_voir_demande( $id ) ) {
			echo '<div class="etr-vide etr-vide--compact"><p>' . esc_html__( 'Cette demande n’existe pas ou n’est pas liée à votre compte.', 'espace-traiteur' ) . '</p></div>';
			return;
		}
		echo $retour; // phpcs:ignore WordPress.Security.EscapeOutput -- construit ci-dessus.
		echo '<header class="etr-page-entete"><div><h1 class="etr-page-entete__titre">' . esc_html__( 'Confirmer ma commande', 'espace-traiteur' ) . '</h1>';
		/* translators: 1 : événement, 2 : numéro. */
		echo '<p class="etr-page-entete__sous">' . esc_html( sprintf( __( '%1$s · demande n° %2$d', 'espace-traiteur' ), get_the_title( $id ), $id ) ) . '</p></div></header>';

		$statut = etr_get_statut( $id );
		$etapes = self::etapes( $id );
		if ( 'en_attente' === $statut ) {
			echo '<div class="etr-vide etr-vide--compact"><p>' . esc_html__( 'Notre équipe étudie votre demande. Dès qu’elle est validée, vous recevez le devis par e-mail et pouvez confirmer ici.', 'espace-traiteur' ) . '</p></div>';
			return;
		}
		if ( 'validee' !== $statut || ! $etapes ) {
			echo '<div class="etr-vide etr-vide--compact"><p>' . esc_html__( 'Rien à confirmer pour cette demande.', 'espace-traiteur' ) . '</p></div>';
			return;
		}

		// Étape en cours : la première pas encore faite.
		$courante = '';
		foreach ( $etapes as $cle => $e ) {
			if ( ! $e['fait'] ) {
				$courante = $cle;
				break;
			}
		}

		echo '<ol class="etr-confirmer__etapes">';
		$n = 0;
		foreach ( $etapes as $cle => $e ) {
			++$n;
			$etat = $e['fait'] ? 'est-fait' : ( $cle === $courante ? 'est-courant' : 'est-a-venir' );
			echo '<li class="etr-confirmer__etape ' . esc_attr( $etat ) . '"' . ( $cle === $courante ? ' aria-current="step"' : '' ) . '><span class="etr-confirmer__puce" aria-hidden="true">' . ( $e['fait'] ? ETR_Frontend::icone( 'coche' ) : (int) $n ) . '</span><span class="etr-confirmer__texte"><strong>' . esc_html( $e['titre'] ) . '</strong><small>' . esc_html( $e['resume'] ) . '</small></span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- icône statique.
		}
		echo '</ol>';

		self::$en_cours = true;
		if ( ! $courante ) {
			echo '<section class="etr-panneau etr-confirmer__fini"><h2 class="etr-panneau__titre">' . esc_html__( 'C’est tout bon : votre commande est confirmée', 'espace-traiteur' ) . '</h2><p>' . esc_html__( 'Merci ! Le matériel est réservé et notre équipe prépare votre commande. Vous suivez la livraison depuis votre demande.', 'espace-traiteur' ) . '</p>';
			if ( class_exists( 'ETR_Stripe' ) && ETR_Stripe::pret() && ETR_Stripe::a_payer( $id, 'caution' ) > 0 ) {
				echo '<p class="etr-muted">' . esc_html__( 'Il reste la caution, à déposer depuis votre demande (bloc « Paiement en ligne »).', 'espace-traiteur' ) . '</p>';
			}
			echo '<a class="etr-btn" href="' . esc_url( etr_url( array( 'etr_vue' => 'demande', 'id' => $id ) ) ) . '">' . esc_html__( 'Voir ma demande', 'espace-traiteur' ) . '</a></section>';
		} elseif ( ! $etapes[ $courante ]['pret'] ) {
			echo '<section class="etr-panneau"><p>' . esc_html( 'devis' === $courante ? __( 'Notre équipe prépare votre devis : vous le recevrez par e-mail et pourrez l’accepter ici.', 'espace-traiteur' ) : $etapes[ $courante ]['resume'] ) . '</p></section>';
		} elseif ( 'devis' === $courante ) {
			echo '<section class="etr-panneau etr-encart-traiteur">' . ETR_Devis::html_devis( $id ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans html_devis().
		} elseif ( 'contrat' === $courante ) {
			ETR_Contrat::encart_traiteur( $id );
		} else {
			self::acompte( $id );
		}
		self::$en_cours = false;
	}

	/**
	 * Étape « acompte » : paiement en ligne, sinon virement.
	 *
	 * @param int $id Demande.
	 */
	private static function acompte( $id ) {
		$a = ETR_Devis::acompte( $id );
		echo '<section class="etr-panneau etr-encart-traiteur" id="etr-paiement">';
		/* translators: %s : montant. */
		echo '<h2 class="etr-panneau__titre">' . esc_html( sprintf( __( 'Acompte de %s', 'espace-traiteur' ), ETR_Devis::prix( $a['acompte'] ) ) ) . '</h2>';
		echo '<p class="etr-muted">' . esc_html__( 'Il est déduit de la facture finale.', 'espace-traiteur' ) . '</p>';
		$montant = class_exists( 'ETR_Stripe' ) && ETR_Stripe::pret() ? ETR_Stripe::a_payer( $id, 'acompte' ) : 0;
		if ( $montant > 0 ) {
			/* translators: %s : montant. */
			echo ETR_Stripe::bandeau_test(); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans bandeau_test().
			echo ETR_Stripe::bouton( $id, 'acompte', sprintf( __( 'Payer l’acompte (%s) par carte', 'espace-traiteur' ), ETR_Devis::prix( $montant ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans bouton().
			echo '<p class="etr-muted etr-stripe__secure">' . esc_html__( 'Paiement sécurisé par Stripe : vos données bancaires ne passent pas par notre site.', 'espace-traiteur' ) . '</p>';
		} else {
			$iban = class_exists( 'ETR_Facture' ) ? (string) ETR_Facture::parametres()['iban'] : '';
			echo '<p>' . esc_html__( 'Réglez-le par virement (indiquez le numéro de la demande en référence) : notre équipe le note à réception et vous êtes prévenu.', 'espace-traiteur' ) . '</p>';
			if ( $iban ) {
				/* translators: 1 : IBAN, 2 : numéro. */
				echo '<p class="etr-confirmer__iban">' . esc_html( sprintf( __( 'IBAN : %1$s · référence : demande %2$d', 'espace-traiteur' ), $iban, $id ) ) . '</p>';
			}
		}
		echo '</section>';
	}
}
