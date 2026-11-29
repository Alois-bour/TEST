<?php
/**
 * Modifier une commande validée sans la renvoyer « en attente » : le bureau change les quantités,
 * retire ou ajoute un article. Disponibilité vérifiée, préparation ajustée ligne par ligne (au lieu
 * d'être effacée), devis renvoyé si besoin, traiteur et préparateurs prévenus.
 *
 * @package EspaceTraiteur
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ajustement d'une commande validée.
 */
class ETR_Ajustement {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'etr_gestion_fiche_materiel', array( __CLASS__, 'panneau' ), 5 );
		add_action( 'etr_gestion_action', array( __CLASS__, 'action' ) );
	}

	/**
	 * La commande peut-elle être ajustée ? Validée, pas encore livrée, par le bureau.
	 *
	 * @param int $id Demande.
	 * @return bool
	 */
	public static function modifiable( $id ) {
		return ETR_Equipe::bureau() && 'validee' === etr_get_statut( $id );
	}

	/**
	 * Formulaire (fiche, onglet Matériel).
	 *
	 * @param int $id Demande.
	 */
	public static function panneau( $id ) {
		if ( ! self::modifiable( $id ) ) {
			return;
		}
		$lignes   = etr_get_lignes( $id );
		$presents = wp_list_pluck( $lignes, 'article_id' );
		echo '<details class="etr-panneau etr-replie etr-ajustement"><summary class="etr-btn etr-btn--discret">' . esc_html__( 'Modifier la commande', 'espace-traiteur' ) . '</summary>';
		echo '<form method="post" action="' . esc_url( ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id ) ) ) . '">';
		wp_nonce_field( 'etr_ajuster_' . $id, 'etr_nonce' );
		echo '<input type="hidden" name="etr_gestion_action" value="ajuster"><input type="hidden" name="demande_id" value="' . (int) $id . '">';
		echo '<p class="etr-muted">' . esc_html__( 'Changez une quantité (0 pour retirer l’article) ou ajoutez un article. La préparation déjà faite est conservée ligne par ligne ; le traiteur est prévenu.', 'espace-traiteur' ) . '</p>';
		if ( $lignes ) {
			echo '<ul class="etr-ajustement__lignes">';
			foreach ( $lignes as $index => $ligne ) {
				echo '<li><label for="etr-ajust-' . (int) $index . '">' . esc_html( $ligne['titre'] ) . '</label><input type="number" min="0" max="9999" id="etr-ajust-' . (int) $index . '" name="qte[' . (int) $index . ']" value="' . (int) $ligne['quantite'] . '" inputmode="numeric"></li>';
			}
			echo '</ul>';
		}
		echo '<p class="etr-champ"><label for="etr-ajust-ajout">' . esc_html__( 'Ajouter un article', 'espace-traiteur' ) . '</label><span class="etr-ajustement__ajout"><select id="etr-ajust-ajout" name="ajout_article"><option value="0">' . esc_html__( '— Aucun —', 'espace-traiteur' ) . '</option>';
		foreach ( etr_catalogue() as $article ) {
			if ( in_array( (int) $article['id'], array_map( 'intval', $presents ), true ) ) {
				continue;
			}
			echo '<option value="' . (int) $article['id'] . '">' . esc_html( $article['titre'] ) . '</option>';
		}
		echo '</select><input type="number" min="1" max="9999" name="ajout_qte" value="1" inputmode="numeric" aria-label="' . esc_attr__( 'Quantité à ajouter', 'espace-traiteur' ) . '"></span></p>';
		if ( ETR_Modules::actif( 'devis' ) && ETR_Devis::devis( $id ) ) {
			echo '<label class="etr-case"><input type="checkbox" name="renvoyer_devis" value="1" checked><span>' . esc_html__( 'Renvoyer le devis mis à jour au traiteur (il devra l’accepter de nouveau)', 'espace-traiteur' ) . '</span></label>';
		}
		echo '<button type="submit" class="etr-btn">' . esc_html__( 'Enregistrer la modification', 'espace-traiteur' ) . '</button>';
		echo '</form></details>';
	}

	/**
	 * Enregistrement du formulaire.
	 *
	 * @param string $action Action.
	 */
	public static function action( $action ) {
		if ( 'ajuster' !== $action ) {
			return;
		}
		$id = isset( $_POST['demande_id'] ) ? absint( $_POST['demande_id'] ) : 0;
		check_admin_referer( 'etr_ajuster_' . $id, 'etr_nonce' );
		if ( ! $id || ! ETR_Gestion::demande_visible( $id ) || ! self::modifiable( $id ) ) {
			wp_die( esc_html__( 'Cette commande ne peut plus être modifiée ici.', 'espace-traiteur' ), '', array( 'response' => 409, 'back_link' => true ) );
		}
		$quantites = isset( $_POST['qte'] ) && is_array( $_POST['qte'] ) ? array_map( 'absint', wp_unslash( $_POST['qte'] ) ) : array();
		$ajout     = array(
			'article' => isset( $_POST['ajout_article'] ) ? absint( $_POST['ajout_article'] ) : 0,
			'qte'     => isset( $_POST['ajout_qte'] ) ? absint( $_POST['ajout_qte'] ) : 0,
		);
		$renvoyer = ! empty( $_POST['renvoyer_devis'] );
		$resultat = ETR_Operations::sous_verrou(
			$id,
			function () use ( $id, $quantites, $ajout, $renvoyer ) {
				return self::appliquer( $id, $quantites, $ajout, $renvoyer );
			}
		);
		if ( is_wp_error( $resultat ) ) {
			set_transient( 'etr_erreur_dates_' . get_current_user_id(), $resultat->get_error_message(), 60 );
			wp_safe_redirect( ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id, 'etr_msg' => 'ajustement_erreur' ) ) );
			exit;
		}
		wp_safe_redirect( ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id, 'etr_msg' => $resultat ? 'commande_ajustee' : 'fait' ) ) );
		exit;
	}

	/**
	 * Applique la modification (sous le verrou de la commande).
	 *
	 * @param int   $id        Demande.
	 * @param array $quantites Index de ligne => nouvelle quantité.
	 * @param array $ajout     { article, qte }.
	 * @param bool  $renvoyer  Renvoyer le devis.
	 * @return bool|WP_Error Vrai si la commande a changé, faux si rien à faire.
	 */
	public static function appliquer( $id, $quantites, $ajout, $renvoyer ) {
		if ( 'validee' !== etr_get_statut( $id ) ) {
			return new WP_Error( 'etr_statut', __( 'La commande n’est plus « Validée » : rechargez la page.', 'espace-traiteur' ) );
		}
		$anciennes = etr_get_lignes( $id );
		$nouvelles = array();
		foreach ( $anciennes as $index => $ligne ) {
			$q = isset( $quantites[ $index ] ) ? min( 9999, (int) $quantites[ $index ] ) : (int) $ligne['quantite'];
			if ( $q > 0 ) {
				$ligne['quantite'] = $q;
				$nouvelles[]       = $ligne;
			}
		}
		if ( $ajout['article'] && $ajout['qte'] > 0 ) {
			$article = etr_get_article( $ajout['article'] );
			if ( ! $article ) {
				return new WP_Error( 'etr_article', __( 'Cet article n’est plus au catalogue.', 'espace-traiteur' ) );
			}
			$trouve = false;
			foreach ( $nouvelles as $i => $ligne ) {
				if ( (int) $ligne['article_id'] === (int) $article['id'] ) {
					$nouvelles[ $i ]['quantite'] += (int) $ajout['qte'];
					$trouve                      = true;
				}
			}
			if ( ! $trouve ) {
				$nouvelles[] = array(
					'article_id' => (int) $article['id'],
					'quantite'   => min( 9999, (int) $ajout['qte'] ),
					'titre'      => $article['titre'],
					'unite'      => $article['unite'],
				);
			}
		}
		if ( ! $nouvelles && '' === trim( (string) get_post_meta( $id, '_etr_autres_besoins', true ) ) ) {
			return new WP_Error( 'etr_vide', __( 'La commande ne peut pas être vide : annulez-la plutôt (statut).', 'espace-traiteur' ) );
		}
		$changements = self::differences( $anciennes, $nouvelles );
		if ( ! $changements ) {
			return false;
		}

		// Le matériel ajouté doit être disponible sur la période.
		list( $debut, $fin ) = etr_periode_demande( $id );
		if ( $debut ) {
			$reservees = etr_quantites_reservees( $debut, $fin, $id );
			$manques   = array();
			foreach ( $nouvelles as $ligne ) {
				$avant = 0;
				foreach ( $anciennes as $ancienne ) {
					if ( (int) $ancienne['article_id'] === (int) $ligne['article_id'] ) {
						$avant += (int) $ancienne['quantite'];
					}
				}
				$dispo = etr_disponibilite( (int) $ligne['article_id'], $reservees );
				if ( (int) $ligne['quantite'] > $avant && null !== $dispo && (int) $ligne['quantite'] > $dispo ) {
					/* translators: 1 : article, 2 : disponible. */
					$manques[] = sprintf( __( '%1$s (%2$s disponibles)', 'espace-traiteur' ), $ligne['titre'], number_format_i18n( $dispo ) );
				}
			}
			if ( $manques ) {
				/* translators: %s : articles. */
				return new WP_Error( 'etr_stock', sprintf( __( 'Matériel insuffisant sur ces dates : %s.', 'espace-traiteur' ), implode( ', ', $manques ) ) );
			}
		}

		$devis_envoye = class_exists( 'ETR_Devis' ) && ETR_Modules::actif( 'devis' ) && ETR_Devis::devis( $id );
		$preparation  = ETR_Operations::adapter_preparation( $id, $anciennes, $nouvelles ); // Avant le changement des lignes.
		update_post_meta( $id, '_etr_lignes', $nouvelles );
		ETR_Operations::enregistrer_preparation_adaptee( $id, $preparation );

		$texte = implode( ' ; ', $changements );
		ETR_Historique::ajouter( $id, 'commande', sprintf( /* translators: %s : changements. */ __( 'Commande modifiée par le bureau : %s', 'espace-traiteur' ), $texte ) );
		if ( $devis_envoye ) {
			ETR_Devis::devis_perime( $id ); // Devis non accepté retiré ; accepté : à accepter de nouveau.
		}
		if ( class_exists( 'ETR_Estimation' ) ) {
			ETR_Estimation::planifier( $id ); // Volume et trajet recalculés.
		}

		$devis_renvoye = false;
		if ( $devis_envoye && $renvoyer ) {
			$devis_renvoye = (bool) ETR_Devis::envoyer_devis( $id );
		}
		ETR_Traiteur_Direct::prevenir(
			$id,
			__( 'Votre commande a été modifiée', 'espace-traiteur' ),
			sprintf( /* translators: 1 : événement, 2 : changements. */ __( '%1$s : %2$s.', 'espace-traiteur' ), get_the_title( $id ), $texte ),
			! $devis_renvoye // L'e-mail du devis suit : un seul message par e-mail.
		);
		if ( $preparation ) {
			ETR_Push::notifier(
				'terrain',
				/* translators: %s : traiteur. */
				sprintf( __( 'Commande modifiée : %s', 'espace-traiteur' ), ETR_Operations::traiteur( $id ) ),
				get_the_title( $id ) . ' · ' . $texte,
				$id,
				'',
				'ajustee'
			);
		}
		return true;
	}

	/**
	 * Différences entre deux listes de lignes, en phrases courtes.
	 *
	 * @param array $anciennes Lignes avant.
	 * @param array $nouvelles Lignes après.
	 * @return string[]
	 */
	public static function differences( $anciennes, $nouvelles ) {
		$avant = array();
		foreach ( $anciennes as $ligne ) {
			$avant[ (int) $ligne['article_id'] ] = array( 'titre' => $ligne['titre'], 'q' => ( isset( $avant[ (int) $ligne['article_id'] ] ) ? $avant[ (int) $ligne['article_id'] ]['q'] : 0 ) + (int) $ligne['quantite'] );
		}
		$apres = array();
		foreach ( $nouvelles as $ligne ) {
			$apres[ (int) $ligne['article_id'] ] = array( 'titre' => $ligne['titre'], 'q' => ( isset( $apres[ (int) $ligne['article_id'] ] ) ? $apres[ (int) $ligne['article_id'] ]['q'] : 0 ) + (int) $ligne['quantite'] );
		}
		$phrases = array();
		foreach ( $apres as $article => $a ) {
			if ( ! isset( $avant[ $article ] ) ) {
				/* translators: 1 : article, 2 : quantité. */
				$phrases[] = sprintf( __( '%1$s ajouté (×%2$s)', 'espace-traiteur' ), $a['titre'], number_format_i18n( $a['q'] ) );
			} elseif ( $avant[ $article ]['q'] !== $a['q'] ) {
				/* translators: 1 : article, 2 : ancienne quantité, 3 : nouvelle. */
				$phrases[] = sprintf( __( '%1$s : %2$s → %3$s', 'espace-traiteur' ), $a['titre'], number_format_i18n( $avant[ $article ]['q'] ), number_format_i18n( $a['q'] ) );
			}
		}
		foreach ( $avant as $article => $a ) {
			if ( ! isset( $apres[ $article ] ) ) {
				/* translators: %s : article. */
				$phrases[] = sprintf( __( '%s retiré', 'espace-traiteur' ), $a['titre'] );
			}
		}
		return $phrases;
	}
}
