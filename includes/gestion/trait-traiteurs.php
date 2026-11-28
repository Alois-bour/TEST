<?php
/**
 * Espace de gestion : Traiteurs : liste, ajout, accès.
 *
 * Méthodes de la classe ETR_Gestion, rangées par écran (trait).
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Traiteurs : liste, ajout, accès.
 */
trait ETR_Gestion_Traiteurs {

	/* ------------------------------------------------------------------ */
	/* Traiteurs                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Comptes traiteurs et ajout.
	 */
	private static function vue_traiteurs() {
		$traiteurs = get_users(
			array(
				'role'    => 'traiteur',
				'orderby' => 'display_name',
				'order'   => 'ASC',
			)
		);
		$derniere  = array();
		$nombre    = array();
		foreach ( self::demandes() as $id ) {
			$auteur            = (int) get_post_field( 'post_author', $id );
			$nombre[ $auteur ] = ( isset( $nombre[ $auteur ] ) ? $nombre[ $auteur ] : 0 ) + 1;
			if ( ! isset( $derniere[ $auteur ] ) ) {
				$derniere[ $auteur ] = $id; // Demandes triées de la plus récente à la plus ancienne.
			}
		}

		/* translators: %s : nombre de traiteurs. */
		self::entete( __( 'Traiteurs', 'espace-traiteur' ), sprintf( _n( '%s traiteur partenaire', '%s traiteurs partenaires', count( $traiteurs ), 'espace-traiteur' ), number_format_i18n( count( $traiteurs ) ) ) );

		echo '<div class="etr-traiteurs-gestion">';
		echo '<div>';
		if ( ! $traiteurs ) {
			echo '<div class="etr-vide etr-vide--compact"><p>' . esc_html__( 'Aucun traiteur pour le moment. Ajoutez le premier avec le formulaire.', 'espace-traiteur' ) . '</p></div>';
		} else {
			echo '<div class="etr-table-cadre" tabindex="0" role="region" aria-label="' . esc_attr__( 'Liste des traiteurs', 'espace-traiteur' ) . '"><table class="etr-table etr-table--traiteurs">';
			echo '<thead><tr><th scope="col">' . esc_html__( 'Traiteur', 'espace-traiteur' ) . '</th><th scope="col">' . esc_html__( 'Coordonnées', 'espace-traiteur' ) . '</th><th scope="col">' . esc_html__( 'Demandes', 'espace-traiteur' ) . '</th><th scope="col">' . esc_html__( 'Accès', 'espace-traiteur' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'espace-traiteur' ) . '</span></th></tr></thead><tbody>';
			foreach ( $traiteurs as $user ) {
				$desactive = ETR_Comptes::est_desactive( $user->ID );
				$nb        = isset( $nombre[ $user->ID ] ) ? $nombre[ $user->ID ] : 0;
				$contact   = (string) get_user_meta( $user->ID, 'etr_contact', true );
				$tel       = (string) get_user_meta( $user->ID, 'etr_telephone', true );
				echo '<tr' . ( $desactive ? ' class="etr-table__passee"' : '' ) . '>';
				echo '<td><strong>' . esc_html( etr_nom( $user ) ) . '</strong><small>' . esc_html( $contact ? $contact : $user->user_login ) . '</small></td>';
				echo '<td><a class="etr-lien" href="mailto:' . esc_attr( $user->user_email ) . '">' . esc_html( $user->user_email ) . '</a>' . ( $tel ? '<small>' . esc_html( $tel ) . '</small>' : '' ) . '</td>';
				echo '<td data-label="' . esc_attr__( 'Demandes', 'espace-traiteur' ) . '">';
				if ( $nb ) {
					echo '<a class="etr-lien" href="' . esc_url( self::url( array( 'vue' => 'demandes', 'traiteur' => $user->ID ) ) ) . '">' . esc_html( number_format_i18n( $nb ) ) . '</a>';
					/* translators: %s : date. */
					echo '<small>' . esc_html( sprintf( __( 'Dernière le %s', 'espace-traiteur' ), get_the_date( 'j M Y', $derniere[ $user->ID ] ) ) ) . '</small>';
				} else {
					echo '<span class="etr-muted">' . esc_html__( 'Aucune', 'espace-traiteur' ) . '</span>';
				}
				echo '</td>';
				$invite_le = ETR_Traiteurs::date_invitation( $user->ID );
				echo '<td data-label="' . esc_attr__( 'Accès', 'espace-traiteur' ) . '">' . ETR_Traiteurs::badge_acces( $desactive, $invite_le ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé dans badge_acces().
				echo '<td class="etr-table__actions">';
				if ( ! $desactive ) {
					self::bouton_compte( 'inviter', $user->ID, $invite_le ? __( 'Renvoyer l’invitation', 'espace-traiteur' ) : __( 'Envoyer l’invitation', 'espace-traiteur' ), '', ! $invite_le );
				}
				self::bouton_compte( 'basculer', $user->ID, $desactive ? __( 'Réactiver', 'espace-traiteur' ) : __( 'Désactiver', 'espace-traiteur' ), $desactive ? '' : __( 'Désactiver l’accès de ce traiteur ? Il sera déconnecté immédiatement.', 'espace-traiteur' ) );
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '</div>';

		if ( ETR_Equipe::bureau() ) {
			self::formulaire_traiteur();
		}
		echo '</div>';
	}

	/**
	 * Petit formulaire d'action sur un compte.
	 *
	 * @param string $action   inviter|basculer.
	 * @param int    $user_id  Traiteur.
	 * @param string $libelle  Libellé.
	 * @param string $confirm  Confirmation (facultative).
	 * @param bool   $avant    Mettre l'action en avant (bouton plein).
	 */
	private static function bouton_compte( $action, $user_id, $libelle, $confirm = '', $avant = false ) {
		echo '<form method="post" action="' . esc_url( self::url( array( 'vue' => 'traiteurs' ) ) ) . '"' . ( $confirm ? ' data-confirmer="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		wp_nonce_field( 'etr_gestion_' . $action . '_' . $user_id, 'etr_nonce', false );
		echo '<input type="hidden" name="etr_gestion_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="user" value="' . (int) $user_id . '">';
		echo '<button type="submit" class="' . ( $avant ? 'etr-btn etr-btn--plein etr-btn--petit' : 'etr-btn-texte' ) . '">' . esc_html( $libelle ) . '</button>';
		echo '</form>';
	}

	/**
	 * Formulaire d'ajout d'un traiteur.
	 */
	private static function formulaire_traiteur() {
		$erreurs = array(
			'societe'            => array( 'societe', __( 'Indiquez le nom de la société.', 'espace-traiteur' ) ),
			'email'              => array( 'email', __( 'Cette adresse e-mail n’est pas valide.', 'espace-traiteur' ) ),
			'email_existe'       => array( 'email', __( 'Un compte existe déjà avec cette adresse e-mail.', 'espace-traiteur' ) ),
			'identifiant_existe' => array( 'identifiant', __( 'Cet identifiant est déjà pris. Choisissez-en un autre ou laissez vide.', 'espace-traiteur' ) ),
			'creation'           => array( '', __( 'Le compte n’a pas pu être créé. Réessayez.', 'espace-traiteur' ) ),
		);
		$code    = self::$erreurs_traiteur ? self::$erreurs_traiteur[0] : '';
		$erreur  = isset( $erreurs[ $code ] ) ? $erreurs[ $code ] : array( '', '' );
		$champs  = array(
			'societe'     => array( __( 'Société', 'espace-traiteur' ), 'text', true, 'organization' ),
			'contact'     => array( __( 'Personne à contacter', 'espace-traiteur' ), 'text', false, 'name' ),
			'email'       => array( __( 'E-mail', 'espace-traiteur' ), 'email', true, 'email' ),
			'telephone'   => array( __( 'Téléphone', 'espace-traiteur' ), 'tel', false, 'tel' ),
			'identifiant' => array( __( 'Identifiant', 'espace-traiteur' ), 'text', false, 'off' ),
		);

		echo '<form class="etr-panneau etr-ajout" method="post" action="' . esc_url( self::url( array( 'vue' => 'traiteurs' ) ) ) . '" id="ajouter">';
		echo '<h2 class="etr-panneau__titre">' . esc_html__( 'Ajouter un traiteur', 'espace-traiteur' ) . '</h2>';
		echo '<p class="etr-muted">' . esc_html__( 'Le compte est créé tout de suite. L’invitation (e-mail pour choisir son mot de passe) part maintenant ou plus tard, depuis la liste.', 'espace-traiteur' ) . '</p>';
		if ( $erreur[1] && '' === $erreur[0] ) {
			echo '<div class="etr-notice etr-notice--erreur" role="alert"><p>' . esc_html( $erreur[1] ) . '</p></div>';
		}
		wp_nonce_field( 'etr_gestion_creer_traiteur', 'etr_nonce' );
		echo '<input type="hidden" name="etr_gestion_action" value="creer_traiteur">';
		foreach ( $champs as $cle => $champ ) {
			$valeur = ( $code && isset( $_POST[ $cle ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ $cle ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- formulaire réaffiché après vérification.
			$fautif = $erreur[0] === $cle;
			echo '<div class="etr-champ' . ( $fautif ? ' etr-champ--erreur' : '' ) . '"><label for="etr-t-' . esc_attr( $cle ) . '">' . esc_html( $champ[0] ) . ( $champ[2] ? '' : ' <span class="etr-champ__option">' . esc_html__( '(facultatif)', 'espace-traiteur' ) . '</span>' ) . '</label>';
			echo '<input type="' . esc_attr( $champ[1] ) . '" id="etr-t-' . esc_attr( $cle ) . '" name="' . esc_attr( $cle ) . '" value="' . esc_attr( $valeur ) . '" autocomplete="' . esc_attr( $champ[3] ) . '"' . ( $champ[2] ? ' required' : '' ) . ( $fautif ? ' aria-invalid="true" aria-describedby="etr-t-' . esc_attr( $cle ) . '-erreur"' : '' ) . '>';
			if ( $fautif ) {
				echo '<p class="etr-champ__erreur" id="etr-t-' . esc_attr( $cle ) . '-erreur">' . esc_html( $erreur[1] ) . '</p>';
			} elseif ( 'identifiant' === $cle ) {
				echo '<p class="etr-champ__aide">' . esc_html__( 'Laissez vide pour le déduire de l’e-mail.', 'espace-traiteur' ) . '</p>';
			}
			echo '</div>';
		}
		$cocher = $code && ! empty( $_POST['envoyer_invitation'] ); // phpcs:ignore WordPress.Security.NonceVerification -- formulaire réaffiché après vérification.
		echo '<label class="etr-case"><input type="checkbox" name="envoyer_invitation" value="1"' . checked( $cocher, true, false ) . '><span>' . esc_html__( 'Envoyer l’invitation maintenant', 'espace-traiteur' ) . '<small>' . esc_html__( 'Sinon, vous l’enverrez plus tard depuis la liste.', 'espace-traiteur' ) . '</small></span></label>';
		echo '<button type="submit" class="etr-btn etr-btn--plein">' . esc_html__( 'Ajouter le traiteur', 'espace-traiteur' ) . '</button>';
		echo '</form>';
	}
}
