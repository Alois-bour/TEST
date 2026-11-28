<?php
/**
 * Espace de gestion : Équipe : membres, rôles, invitations.
 *
 * Méthodes de la classe ETR_Gestion, rangées par écran (trait).
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Équipe : membres, rôles, invitations.
 */
trait ETR_Gestion_Equipe {

	/* ------------------------------------------------------------------ */
	/* Équipe                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Membres de l'équipe : bureau, préparateurs, livreurs.
	 */
	private static function vue_equipe() {
		$membres = ETR_Equipe::membres();
		/* translators: %s : nombre de personnes. */
		self::entete( __( 'Équipe', 'espace-traiteur' ), sprintf( _n( '%s personne', '%s personnes', count( $membres ), 'espace-traiteur' ), number_format_i18n( count( $membres ) ) ) );

		echo '<div class="etr-traiteurs-gestion"><div>';
		echo '<p class="etr-muted etr-equipe__intro">' . esc_html__( 'Le bureau gère tout. Les préparateurs et les livreurs voient le planning, les demandes validées (sans prix) et les bons, sans accès à l’administration WordPress.', 'espace-traiteur' ) . '</p>';
		echo '<div class="etr-table-cadre" tabindex="0" role="region" aria-label="' . esc_attr__( 'Membres de l’équipe', 'espace-traiteur' ) . '"><table class="etr-table etr-table--traiteurs">';
		echo '<thead><tr><th scope="col">' . esc_html__( 'Personne', 'espace-traiteur' ) . '</th><th scope="col">' . esc_html__( 'Rôles', 'espace-traiteur' ) . '</th><th scope="col">' . esc_html__( 'Accès', 'espace-traiteur' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'espace-traiteur' ) . '</span></th></tr></thead><tbody>';
		$moi = get_current_user_id();
		foreach ( $membres as $user ) {
			$modifiable = ETR_Equipe::modifiable( $user->ID );
			$retire     = ETR_Equipe::acces_retire( $user->ID );
			$tel        = (string) get_user_meta( $user->ID, 'etr_telephone', true );
			$invite_le  = ETR_Traiteurs::date_invitation( $user->ID );
			echo '<tr' . ( $retire ? ' class="etr-table__passee"' : '' ) . '>';
			echo '<td><strong>' . esc_html( etr_nom( $user ) ) . ( $user->ID === $moi ? ' <small class="etr-muted">(' . esc_html__( 'vous', 'espace-traiteur' ) . ')</small>' : '' ) . '</strong>';
			echo '<small><a class="etr-lien" href="mailto:' . esc_attr( $user->user_email ) . '">' . esc_html( $user->user_email ) . '</a>' . ( $tel ? ' · ' . esc_html( $tel ) : '' ) . '</small></td>';
			echo '<td data-label="' . esc_attr__( 'Rôles', 'espace-traiteur' ) . '">';
			if ( $modifiable && ! $retire ) {
				self::formulaire_roles( $user->ID, ETR_Equipe::roles_equipe( $user ) );
			} else {
				$libelle = $retire ? ETR_Equipe::libelle_roles( ETR_Equipe::roles_retires( $user->ID ) ) : ETR_Equipe::libelle_role( $user );
				echo esc_html( $libelle ? $libelle : '—' );
			}
			echo '</td>';
			if ( $retire ) {
				$acces = '<span class="etr-statut etr-statut--refusee">' . esc_html__( 'Retiré', 'espace-traiteur' ) . '</span>';
			} elseif ( ! $modifiable && ! $invite_le ) {
				$acces = '<span class="etr-statut etr-statut--validee">' . esc_html__( 'Actif', 'espace-traiteur' ) . '</span>'; // Administrateur, ou soi-même.
			} else {
				$acces = ETR_Traiteurs::badge_acces( false, $invite_le );
			}
			echo '<td data-label="' . esc_attr__( 'Accès', 'espace-traiteur' ) . '">' . $acces . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- échappé ci-dessus et dans badge_acces().
			echo '<td class="etr-table__actions">';
			if ( $modifiable ) {
				if ( $retire ) {
					self::formulaire_membre( $user->ID, 'rendre', __( 'Rendre l’accès', 'espace-traiteur' ) );
				} else {
					self::formulaire_membre( $user->ID, 'inviter', $invite_le ? __( 'Renvoyer l’invitation', 'espace-traiteur' ) : __( 'Envoyer l’invitation', 'espace-traiteur' ), '', ! $invite_le );
					self::formulaire_membre( $user->ID, 'retirer', __( 'Retirer l’accès', 'espace-traiteur' ), __( 'Retirer l’accès de cette personne ? Elle sera déconnectée immédiatement.', 'espace-traiteur' ) );
				}
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div></div>';
		self::formulaire_ajout_membre();
		echo '</div>';
	}

	/**
	 * Petit formulaire d'action sur un membre.
	 *
	 * @param int    $user_id Membre.
	 * @param string $op      inviter|retirer|rendre.
	 * @param string $libelle Libellé du bouton.
	 * @param string $confirm Confirmation (facultative).
	 * @param bool   $avant   Bouton mis en avant.
	 */
	private static function formulaire_membre( $user_id, $op, $libelle, $confirm = '', $avant = false ) {
		echo '<form method="post" action="' . esc_url( self::url( array( 'vue' => 'equipe' ) ) ) . '"' . ( $confirm ? ' data-confirmer="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		wp_nonce_field( 'etr_gestion_membre_' . $user_id, 'etr_nonce', false );
		echo '<input type="hidden" name="etr_gestion_action" value="membre"><input type="hidden" name="user" value="' . (int) $user_id . '"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
		echo '<button type="submit" class="' . ( $avant ? 'etr-btn etr-btn--plein etr-btn--petit' : 'etr-btn-texte' ) . '">' . esc_html( $libelle ) . '</button>';
		echo '</form>';
	}

	/**
	 * Rôles d'un membre : une case par rôle, enregistrée dès qu'on la coche ou la décoche.
	 *
	 * @param int      $user_id Membre.
	 * @param string[] $roles   Rôles actuels.
	 */
	private static function formulaire_roles( $user_id, $roles ) {
		echo '<form method="post" action="' . esc_url( self::url( array( 'vue' => 'equipe' ) ) ) . '" class="etr-equipe__roles-liste">';
		wp_nonce_field( 'etr_gestion_membre_' . $user_id, 'etr_nonce', false );
		echo '<input type="hidden" name="etr_gestion_action" value="membre"><input type="hidden" name="user" value="' . (int) $user_id . '"><input type="hidden" name="op" value="roles">';
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Rôles', 'espace-traiteur' ) . '</legend>';
		foreach ( array_keys( ETR_Equipe::roles() ) as $slug ) {
			echo '<label class="etr-case etr-case--compacte"><input type="checkbox" name="roles[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, $roles, true ), true, false ) . ' onchange="this.form.submit()"><span>' . esc_html( ETR_Equipe::libelle_role_slug( $slug ) ) . '</span></label>';
		}
		echo '</fieldset><noscript><button type="submit" class="etr-btn-texte">' . esc_html__( 'Enregistrer', 'espace-traiteur' ) . '</button></noscript>';
		echo '</form>';
	}

	/**
	 * Formulaire d'ajout d'un membre.
	 */
	private static function formulaire_ajout_membre() {
		$erreurs = array(
			'nom'          => array( 'nom', __( 'Indiquez le nom.', 'espace-traiteur' ) ),
			'email'        => array( 'email', __( 'Cette adresse e-mail n’est pas valide.', 'espace-traiteur' ) ),
			'email_existe'   => array( 'email', __( 'Un compte existe déjà avec cette adresse e-mail.', 'espace-traiteur' ) ),
			'email_traiteur' => array( 'email', __( 'Cette adresse est celle d’un compte traiteur. Un traiteur garde uniquement son espace traiteur : utilisez une autre adresse pour le compte d’équipe.', 'espace-traiteur' ) ),
			'role'         => array( 'roles', __( 'Choisissez au moins un rôle.', 'espace-traiteur' ) ),
			'creation'     => array( '', __( 'Le compte n’a pas pu être créé. Réessayez.', 'espace-traiteur' ) ),
		);
		$code   = self::$erreurs_membre ? self::$erreurs_membre[0] : '';
		$erreur = isset( $erreurs[ $code ] ) ? $erreurs[ $code ] : array( '', '' );
		// phpcs:disable WordPress.Security.NonceVerification -- formulaire réaffiché après vérification.
		$valeur = function ( $cle ) use ( $code ) {
			return ( $code && isset( $_POST[ $cle ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ $cle ] ) ) : '';
		};
		// phpcs:enable

		echo '<form class="etr-panneau etr-ajout" method="post" action="' . esc_url( self::url( array( 'vue' => 'equipe' ) ) ) . '" id="ajouter">';
		echo '<h2 class="etr-panneau__titre">' . esc_html__( 'Ajouter une personne', 'espace-traiteur' ) . '</h2>';
		echo '<p class="etr-muted">' . esc_html__( 'Elle reçoit un e-mail pour choisir son mot de passe, puis se connecte à l’application.', 'espace-traiteur' ) . '</p>';
		if ( $erreur[1] && '' === $erreur[0] ) {
			echo '<div class="etr-notice etr-notice--erreur" role="alert"><p>' . esc_html( $erreur[1] ) . '</p></div>';
		}
		wp_nonce_field( 'etr_gestion_creer_membre', 'etr_nonce' );
		echo '<input type="hidden" name="etr_gestion_action" value="creer_membre">';
		$champs = array(
			'nom'       => array( __( 'Prénom et nom', 'espace-traiteur' ), 'text', true, 'name' ),
			'email'     => array( __( 'E-mail', 'espace-traiteur' ), 'email', true, 'email' ),
			'telephone' => array( __( 'Téléphone', 'espace-traiteur' ), 'tel', false, 'tel' ),
		);
		foreach ( $champs as $cle => $champ ) {
			$fautif = $erreur[0] === $cle;
			echo '<div class="etr-champ' . ( $fautif ? ' etr-champ--erreur' : '' ) . '"><label for="etr-m-' . esc_attr( $cle ) . '">' . esc_html( $champ[0] ) . ( $champ[2] ? '' : ' <span class="etr-champ__option">' . esc_html__( '(facultatif)', 'espace-traiteur' ) . '</span>' ) . '</label>';
			echo '<input type="' . esc_attr( $champ[1] ) . '" id="etr-m-' . esc_attr( $cle ) . '" name="' . esc_attr( $cle ) . '" value="' . esc_attr( $valeur( $cle ) ) . '" autocomplete="' . esc_attr( $champ[3] ) . '"' . ( $champ[2] ? ' required' : '' ) . ( $fautif ? ' aria-invalid="true" aria-describedby="etr-m-' . esc_attr( $cle ) . '-erreur"' : '' ) . '>';
			if ( $fautif ) {
				echo '<p class="etr-champ__erreur" id="etr-m-' . esc_attr( $cle ) . '-erreur">' . esc_html( $erreur[1] ) . '</p>';
			}
			echo '</div>';
		}
		// phpcs:disable WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- formulaire réaffiché après vérification ; les rôles sont filtrés par normaliser_roles().
		$coches = $code ? ETR_Equipe::normaliser_roles( isset( $_POST['roles'] ) ? wp_unslash( $_POST['roles'] ) : array() ) : array( 'etr_preparateur' );
		$inviter = $code ? ! empty( $_POST['envoyer_invitation'] ) : true; // Invitation envoyée à la création, sauf si on décoche.
		// phpcs:enable
		$fautif = 'roles' === $erreur[0];
		echo '<fieldset class="etr-champ etr-equipe__roles' . ( $fautif ? ' etr-champ--erreur' : '' ) . '"><legend>' . esc_html__( 'Rôles', 'espace-traiteur' ) . ' <span class="etr-champ__option">' . esc_html__( '(un ou plusieurs)', 'espace-traiteur' ) . '</span></legend>';
		if ( $fautif ) {
			echo '<p class="etr-champ__erreur">' . esc_html( $erreur[1] ) . '</p>';
		}
		$aides = ETR_Equipe::descriptions();
		foreach ( array_keys( ETR_Equipe::roles() ) as $slug ) {
			echo '<label class="etr-case"><input type="checkbox" name="roles[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, $coches, true ), true, false ) . '><span>' . esc_html( ETR_Equipe::libelle_role_slug( $slug ) ) . '<small>' . esc_html( $aides[ $slug ] ) . '</small></span></label>';
		}
		echo '</fieldset>';
		echo '<label class="etr-case"><input type="checkbox" name="envoyer_invitation" value="1"' . checked( $inviter, true, false ) . '><span>' . esc_html__( 'Envoyer l’invitation maintenant', 'espace-traiteur' ) . '<small>' . esc_html__( 'Décochez pour l’envoyer plus tard depuis la liste.', 'espace-traiteur' ) . '</small></span></label>';
		echo '<button type="submit" class="etr-btn etr-btn--plein">' . esc_html__( 'Ajouter', 'espace-traiteur' ) . '</button>';
		echo '</form>';
	}
}
