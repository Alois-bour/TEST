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
		// Demande de modification faite par le traiteur sur une commande validée.
		add_action( 'etr_traiteur_demande_fin', array( __CLASS__, 'panneau_traiteur' ), 5 );
		add_action( 'etr_traiteur_action', array( __CLASS__, 'action_traiteur' ) );
	}

	const META_DEMANDE = '_etr_modif_demandee';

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
		self::demande_en_attente( $id );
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
	 * La commande est modifiée mais le devis n'est pas renvoyé (prix incomplet) : la raison est donnée au bureau.
	 *
	 * @param int $id Demande.
	 */
	private static function devis_non_renvoye( $id ) {
		/* translators: %s : raisons. */
		set_transient( 'etr_champ_refuse_' . get_current_user_id(), sprintf( __( 'Commande modifiée, mais le devis n’a pas été renvoyé : %s. Fixez le prix, puis envoyez-le depuis l’onglet Finances.', 'espace-traiteur' ), implode( ', ', ETR_Devis::reserves_prix( $id ) ) ), 60 );
	}

	/**
	 * Enregistrement du formulaire.
	 *
	 * @param string $action Action.
	 */
	public static function action( $action ) {
		if ( 'appliquer_modif' === $action || 'refuser_modif' === $action ) {
			self::action_reponse( $action );
			return;
		}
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
		if ( 'sans_devis' === $resultat ) {
			self::devis_non_renvoye( $id );
		}
		wp_safe_redirect( ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id, 'etr_msg' => 'sans_devis' === $resultat ? 'devis_reserves' : ( $resultat ? 'commande_ajustee' : 'fait' ) ) ) );
		exit;
	}

	/**
	 * Applique la modification (sous le verrou de la commande).
	 *
	 * @param int   $id        Demande.
	 * @param array $quantites Index de ligne => nouvelle quantité.
	 * @param array $ajout     { article, qte }.
	 * @param bool  $renvoyer  Renvoyer le devis.
	 * @return bool|string|WP_Error Vrai si la commande a changé, faux si rien à faire, « sans_devis » si elle a changé mais que le devis n'a pas été renvoyé (prix à fixer).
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

		delete_post_meta( $id, self::META_DEMANDE ); // La demande du traiteur (s'il y en avait une) est traitée ou dépassée.
		$texte = implode( ' ; ', $changements );
		ETR_Historique::ajouter( $id, 'commande', sprintf( /* translators: %s : changements. */ __( 'Commande modifiée par le bureau : %s', 'espace-traiteur' ), $texte ) );
		if ( $devis_envoye ) {
			ETR_Devis::devis_perime( $id ); // Devis non accepté retiré ; accepté : à accepter de nouveau.
		}
		if ( class_exists( 'ETR_Estimation' ) ) {
			ETR_Estimation::planifier( $id ); // Volume et trajet recalculés.
		}

		$devis_renvoye = false;
		$reserves      = array();
		if ( $devis_envoye && $renvoyer ) {
			$reserves = ETR_Devis::reserves_prix( $id );
			if ( ! $reserves ) {
				$devis_renvoye = (bool) ETR_Devis::envoyer_devis( $id );
			} // Sinon : la modification reste enregistrée, mais le devis n'est pas renvoyé sans confirmation.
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
		return $reserves ? 'sans_devis' : true;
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

	/* ------------------------------------------------------------------ */
	/* Demande de modification du traiteur (commande validée)             */
	/* ------------------------------------------------------------------ */

	/**
	 * Demande en attente d'une commande (quantités, message, date), ou null.
	 *
	 * @param int $id Demande.
	 * @return array|null
	 */
	public static function demande( $id ) {
		$d = get_post_meta( $id, self::META_DEMANDE, true );
		return is_array( $d ) && isset( $d['qte'] ) && is_array( $d['qte'] ) ? $d : null;
	}

	/**
	 * Empreinte des lignes : une demande ne s'applique que sur les lignes qu'elle a vues.
	 *
	 * @param array $lignes Lignes.
	 * @return string
	 */
	private static function empreinte( $lignes ) {
		$simple = array();
		foreach ( $lignes as $ligne ) {
			$simple[] = array( (int) $ligne['article_id'], (int) $ligne['quantite'] );
		}
		return md5( wp_json_encode( $simple ) );
	}

	/**
	 * Lignes de la commande avec les quantités demandées.
	 *
	 * @param int   $id Demande.
	 * @param array $qte Index de ligne => quantité.
	 * @return array
	 */
	private static function lignes_demandees( $id, $qte ) {
		$nouvelles = array();
		foreach ( etr_get_lignes( $id ) as $index => $ligne ) {
			$q = isset( $qte[ $index ] ) ? min( 9999, (int) $qte[ $index ] ) : (int) $ligne['quantite'];
			if ( $q > 0 ) {
				$ligne['quantite'] = $q;
				$nouvelles[]       = $ligne;
			}
		}
		return $nouvelles;
	}

	/**
	 * Espace traiteur : « Demander une modification » sur une commande validée.
	 *
	 * @param int $id Demande.
	 */
	public static function panneau_traiteur( $id ) {
		if ( ! ETR_Modules::actif( 'modif_traiteur' ) || 'validee' !== etr_get_statut( $id ) || ! etr_peut_voir_demande( $id ) ) {
			return;
		}
		$lignes  = etr_get_lignes( $id );
		$demande = self::demande( $id );
		echo '<section class="etr-panneau etr-modif" id="etr-modif"><h2 class="etr-panneau__titre">' . esc_html__( 'Modifier ma commande', 'espace-traiteur' ) . '</h2>';
		if ( $demande ) {
			echo '<div class="etr-notice etr-notice--info" role="status"><p><strong>' . esc_html__( 'Demande de modification envoyée, en attente de réponse.', 'espace-traiteur' ) . '</strong><br>';
			$changements = self::differences( $lignes, self::lignes_demandees( $id, $demande['qte'] ) );
			echo esc_html( $changements ? implode( ' ; ', $changements ) : __( 'Aucun changement de quantité.', 'espace-traiteur' ) );
			if ( ! empty( $demande['message'] ) ) {
				echo '<br><em>' . esc_html( $demande['message'] ) . '</em>';
			}
			echo '</p></div>';
		} else {
			echo '<p class="etr-muted">' . esc_html__( 'Votre commande est validée. Pour changer une quantité ou retirer un article, envoyez-nous votre demande : nous vous répondons rapidement.', 'espace-traiteur' ) . '</p>';
		}
		echo '<details class="etr-replie"><summary class="etr-btn etr-btn--secondaire">' . esc_html( $demande ? __( 'Changer ma demande', 'espace-traiteur' ) : __( 'Demander une modification', 'espace-traiteur' ) ) . '</summary>';
		echo '<form method="post" action="' . esc_url( etr_url( array( 'etr_vue' => 'demande', 'id' => $id ) ) . '#etr-modif' ) . '">';
		wp_nonce_field( 'etr_modif_' . $id, 'etr_nonce' );
		echo '<input type="hidden" name="etr_action" value="demander_modification"><input type="hidden" name="demande_id" value="' . (int) $id . '"><input type="hidden" name="empreinte" value="' . esc_attr( self::empreinte( $lignes ) ) . '">';
		if ( $lignes ) {
			echo '<ul class="etr-ajustement__lignes">';
			foreach ( $lignes as $index => $ligne ) {
				$valeur = $demande && isset( $demande['qte'][ $index ] ) ? (int) $demande['qte'][ $index ] : (int) $ligne['quantite'];
				echo '<li><label for="etr-modif-' . (int) $index . '">' . esc_html( $ligne['titre'] ) . '</label><input type="number" min="0" max="9999" id="etr-modif-' . (int) $index . '" name="qte[' . (int) $index . ']" value="' . (int) $valeur . '" inputmode="numeric"></li>';
			}
			echo '</ul><p class="etr-muted">' . esc_html__( 'Mettez 0 pour retirer un article.', 'espace-traiteur' ) . '</p>';
		}
		echo '<p class="etr-champ"><label for="etr-modif-message">' . esc_html__( 'Précisions (autre article à ajouter, dates, etc.)', 'espace-traiteur' ) . '</label><textarea id="etr-modif-message" name="etr_modif_message" rows="3" maxlength="1000">' . esc_textarea( $demande && ! empty( $demande['message'] ) ? $demande['message'] : '' ) . '</textarea></p>';
		echo '<button type="submit" class="etr-btn">' . esc_html__( 'Envoyer la demande', 'espace-traiteur' ) . '</button></form></details></section>';
	}

	/**
	 * Enregistre la demande du traiteur et prévient le bureau.
	 *
	 * @param string $action Action du formulaire.
	 */
	public static function action_traiteur( $action ) {
		if ( 'demander_modification' !== $action || ! ETR_Modules::actif( 'modif_traiteur' ) ) {
			return;
		}
		$id = isset( $_POST['demande_id'] ) ? absint( $_POST['demande_id'] ) : 0;
		if ( ! isset( $_POST['etr_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['etr_nonce'] ) ), 'etr_modif_' . $id ) ) {
			wp_die( esc_html__( 'Lien expiré : rechargez la page.', 'espace-traiteur' ), '', array( 'response' => 403 ) );
		}
		if ( ! $id || 'etr_demande' !== get_post_type( $id ) || ! etr_peut_voir_demande( $id ) ) {
			wp_die( esc_html__( 'Demande introuvable.', 'espace-traiteur' ), '', array( 'response' => 404 ) );
		}
		$retour = static function ( $msg ) use ( $id ) {
			wp_safe_redirect( etr_url( array( 'etr_vue' => 'demande', 'id' => $id, 'etr_msg' => $msg ) ) . '#etr-modif' );
			exit;
		};
		$vue     = isset( $_POST['empreinte'] ) ? sanitize_key( wp_unslash( $_POST['empreinte'] ) ) : '';
		$brut    = isset( $_POST['qte'] ) && is_array( $_POST['qte'] ) ? array_map( 'absint', wp_unslash( $_POST['qte'] ) ) : array();
		$message = isset( $_POST['etr_modif_message'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['etr_modif_message'] ) ) ) : '';
		$message = mb_substr( $message, 0, 1000 );

		// Tout sous le verrou de la commande : lignes, demande en cours et réponse du bureau ne se croisent pas.
		$resultat = ETR_Operations::sous_verrou(
			$id,
			function () use ( $id, $vue, $brut, $message ) {
				if ( 'validee' !== etr_get_statut( $id ) ) {
					return 'modif_impossible'; // Pas (ou plus) une commande validée : un message suffit.
				}
				$lignes = etr_get_lignes( $id );
				if ( self::empreinte( $lignes ) !== $vue ) {
					return 'modif_perimee'; // Les lignes ont changé pendant que le formulaire était ouvert : les numéros ne correspondent plus.
				}
				$qte = array();
				foreach ( $lignes as $index => $ligne ) {
					$qte[ $index ] = isset( $brut[ $index ] ) ? min( 9999, $brut[ $index ] ) : (int) $ligne['quantite'];
				}
				$nouvelles   = self::lignes_demandees( $id, $qte );
				$changements = self::differences( $lignes, $nouvelles );
				if ( ! $changements && '' === $message ) {
					return 'modif_vide';
				}
				if ( ! $nouvelles && '' === trim( (string) get_post_meta( $id, '_etr_autres_besoins', true ) ) ) {
					return 'modif_vide_commande'; // Tout retirer : c'est une annulation, à demander par message.
				}
				update_post_meta(
					$id,
					self::META_DEMANDE,
					array(
						'qte'       => $qte,
						'message'   => $message,
						'date'      => time(),
						'empreinte' => self::empreinte( $lignes ),
						'rev'       => wp_generate_password( 12, false ), // Identifie cette version de la demande : le bureau répond à celle qu'il a lue.
					)
				);
				$texte = $changements ? implode( ' ; ', $changements ) : __( 'Pas de changement de quantité', 'espace-traiteur' );
				if ( '' !== $message ) {
					$texte .= ' — ' . $message;
				}
				return array( $texte );
			}
		);
		if ( is_wp_error( $resultat ) ) {
			$retour( 'modif_occupee' );
		}
		if ( is_string( $resultat ) ) {
			$retour( $resultat );
		}
		$texte = $resultat[0];
		ETR_Historique::ajouter( $id, 'modification', sprintf( /* translators: %s : changements. */ __( 'Modification demandée par le traiteur : %s', 'espace-traiteur' ), $texte ) );
		$nom  = etr_nom( wp_get_current_user() );
		$lien = ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id, 'onglet' => 'materiel' ) );
		/* translators: %s : traiteur. */
		ETR_Push::notifier( 'bureau', sprintf( __( 'Modification demandée par %s', 'espace-traiteur' ), $nom ), get_the_title( $id ) . ' · ' . $texte, $id, $lien, 'modif_demandee' );
		$equipe = apply_filters( 'etr_email_equipe', is_email( get_option( 'etr_email_equipe' ) ) ? get_option( 'etr_email_equipe' ) : get_option( 'admin_email' ) );
		/* translators: 1 : site, 2 : numéro, 3 : traiteur. */
		$objet = sprintf( __( '[%1$s] Demande #%2$d : modification demandée par %3$s', 'espace-traiteur' ), etr_nom_site(), $id, $nom );
		etr_envoyer_mail( $equipe, $objet, $texte . "\n\n" . __( 'Répondre :', 'espace-traiteur' ) . ' ' . $lien . "\n" );
		$retour( 'modif_demandee' );
	}

	/**
	 * Bureau : la demande du traiteur, avec « Appliquer » et « Refuser ».
	 *
	 * @param int $id Demande.
	 */
	private static function demande_en_attente( $id ) {
		$demande = self::demande( $id );
		if ( ! $demande ) {
			return;
		}
		$lignes      = etr_get_lignes( $id );
		$changements = self::differences( $lignes, self::lignes_demandees( $id, $demande['qte'] ) );
		$a_jour      = self::empreinte( $lignes ) === ( isset( $demande['empreinte'] ) ? $demande['empreinte'] : '' );
		echo '<section class="etr-panneau etr-modif-demandee" id="etr-modif-demandee"><h3 class="etr-panneau__titre">' . esc_html__( 'Modification demandée par le traiteur', 'espace-traiteur' ) . '</h3>';
		echo '<p class="etr-muted">' . esc_html( sprintf( /* translators: %s : date. */ __( 'Demandée le %s', 'espace-traiteur' ), wp_date( 'j F Y à H:i', (int) $demande['date'] ) ) ) . '</p>';
		echo '<p>' . esc_html( $changements ? implode( ' ; ', $changements ) : __( 'Aucun changement de quantité.', 'espace-traiteur' ) ) . '</p>';
		if ( ! empty( $demande['message'] ) ) {
			echo '<blockquote>' . esc_html( $demande['message'] ) . '</blockquote>';
		}
		$action = esc_url( ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id ) ) );
		if ( $changements && $a_jour ) {
			echo '<form method="post" action="' . $action . '">'; // phpcs:ignore WordPress.Security.EscapeOutput -- esc_url ci-dessus.
			wp_nonce_field( 'etr_modif_reponse_' . $id, 'etr_nonce' );
			echo '<input type="hidden" name="etr_gestion_action" value="appliquer_modif"><input type="hidden" name="demande_id" value="' . (int) $id . '"><input type="hidden" name="rev" value="' . esc_attr( isset( $demande['rev'] ) ? $demande['rev'] : '' ) . '">';
			if ( ETR_Modules::actif( 'devis' ) && ETR_Devis::devis( $id ) ) {
				echo '<label class="etr-case"><input type="checkbox" name="renvoyer_devis" value="1" checked><span>' . esc_html__( 'Renvoyer le devis mis à jour (il devra être accepté de nouveau)', 'espace-traiteur' ) . '</span></label>';
			}
			echo '<button type="submit" class="etr-btn">' . esc_html__( 'Accepter et appliquer', 'espace-traiteur' ) . '</button></form>';
		} elseif ( $changements ) {
			echo '<p class="etr-muted">' . esc_html__( 'La commande a changé depuis cette demande : modifiez-la à la main ci-dessous, ou refusez la demande.', 'espace-traiteur' ) . '</p>';
		} else {
			echo '<p class="etr-muted">' . esc_html__( 'Rien à appliquer automatiquement : répondez par message, puis modifiez la commande si besoin.', 'espace-traiteur' ) . '</p>';
		}
		echo '<form method="post" action="' . $action . '">'; // phpcs:ignore WordPress.Security.EscapeOutput -- esc_url ci-dessus.
		wp_nonce_field( 'etr_modif_reponse_' . $id, 'etr_nonce' );
		echo '<input type="hidden" name="etr_gestion_action" value="refuser_modif"><input type="hidden" name="demande_id" value="' . (int) $id . '"><input type="hidden" name="rev" value="' . esc_attr( isset( $demande['rev'] ) ? $demande['rev'] : '' ) . '">';
		echo '<p class="etr-champ"><label for="etr-modif-raison">' . esc_html__( 'Refuser : message au traiteur (facultatif)', 'espace-traiteur' ) . '</label><textarea id="etr-modif-raison" name="raison" rows="2" maxlength="500"></textarea></p>';
		echo '<button type="submit" class="etr-btn etr-btn--secondaire">' . esc_html__( 'Refuser la demande', 'espace-traiteur' ) . '</button></form></section>';
	}

	/**
	 * Réponse du bureau : appliquer ou refuser la demande du traiteur.
	 *
	 * @param string $action appliquer_modif|refuser_modif.
	 */
	private static function action_reponse( $action ) {
		$id = isset( $_POST['demande_id'] ) ? absint( $_POST['demande_id'] ) : 0;
		check_admin_referer( 'etr_modif_reponse_' . $id, 'etr_nonce' );
		if ( ! $id || ! ETR_Gestion::demande_visible( $id ) || ! self::modifiable( $id ) ) {
			wp_die( esc_html__( 'Cette commande ne peut plus être modifiée ici.', 'espace-traiteur' ), '', array( 'response' => 409, 'back_link' => true ) );
		}
		$retour = static function ( $msg ) use ( $id ) {
			wp_safe_redirect( ETR_Gestion::url( array( 'vue' => 'demande', 'id' => $id, 'etr_msg' => $msg ) ) );
			exit;
		};
		$rev      = isset( $_POST['rev'] ) ? sanitize_text_field( wp_unslash( $_POST['rev'] ) ) : '';
		$raison   = isset( $_POST['raison'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['raison'] ) ) ) : '';
		$renvoyer = ! empty( $_POST['renvoyer_devis'] );

		// Tout se décide sous le verrou, sur la demande que le bureau a lue : une demande remplacée
		// entre-temps n'est ni appliquée ni refusée sans avoir été vue.
		$resultat = ETR_Operations::sous_verrou(
			$id,
			function () use ( $id, $action, $rev, $raison, $renvoyer ) {
				$demande = self::demande( $id );
				if ( ! $demande ) {
					return 'fait'; // Déjà traitée par un collègue.
				}
				if ( ( isset( $demande['rev'] ) ? $demande['rev'] : '' ) !== $rev ) {
					return 'modif_changee';
				}
				if ( 'refuser_modif' === $action ) {
					delete_post_meta( $id, self::META_DEMANDE );
					return 'refusee';
				}
				if ( self::empreinte( etr_get_lignes( $id ) ) !== ( isset( $demande['empreinte'] ) ? $demande['empreinte'] : '' ) ) {
					return new WP_Error( 'etr_perimee', __( 'La commande a changé depuis la demande du traiteur.', 'espace-traiteur' ) );
				}
				// appliquer() classe la demande dans le même verrou.
				$fait = self::appliquer( $id, array_map( 'absint', $demande['qte'] ), array( 'article' => 0, 'qte' => 0 ), $renvoyer );
				if ( is_wp_error( $fait ) ) {
					return $fait;
				}
				delete_post_meta( $id, self::META_DEMANDE ); // Rien à changer : la demande est classée aussi.
				return 'sans_devis' === $fait ? 'appliquee_sans_devis' : 'appliquee';
			}
		);
		if ( is_wp_error( $resultat ) ) {
			set_transient( 'etr_erreur_dates_' . get_current_user_id(), $resultat->get_error_message(), 60 );
			$retour( 'ajustement_erreur' );
		}
		if ( 'refusee' === $resultat ) {
			ETR_Historique::ajouter( $id, 'modification', __( 'Demande de modification du traiteur refusée', 'espace-traiteur' ) . ( '' !== $raison ? ' : ' . $raison : '' ) );
			ETR_Traiteur_Direct::prevenir(
				$id,
				__( 'Modification non acceptée', 'espace-traiteur' ),
				sprintf( /* translators: %s : événement. */ __( '%s : nous ne pouvons pas modifier la commande comme demandé.', 'espace-traiteur' ), get_the_title( $id ) ) . ( '' !== $raison ? ' ' . $raison : '' )
			);
			$retour( 'modif_refusee' );
		}
		if ( 'appliquee_sans_devis' === $resultat ) {
			self::devis_non_renvoye( $id );
			$retour( 'devis_reserves' );
		}
		$retour( 'appliquee' === $resultat ? 'commande_ajustee' : $resultat );
	}
}
