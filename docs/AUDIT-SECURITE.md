# Audit de sécurité — Espace traiteur 3.6.0

Revue de tout le plugin (et pas seulement des derniers changements), faite le 28 novembre 2026.

## Résultat

**Un seul point à corriger, corrigé en 3.6.0 :** l'application de l'équipe et l'espace traiteur pouvaient être affichés dans le cadre invisible d'un autre site (« clickjacking »). Une page malveillante aurait pu faire cliquer une personne connectée sur un bouton. Le risque restait limité, car les actions sensibles demandent une confirmation.

Ces pages envoient maintenant les en-têtes suivants :
- `X-Frame-Options: SAMEORIGIN` ;
- `Content-Security-Policy: frame-ancestors 'self'` ;
- `Referrer-Policy: same-origin` ;
- `X-Content-Type-Options: nosniff`.

Le scénario de test `01-acces` le vérifie.

## Points vérifiés, sans défaut

| Domaine | Vérification |
|---|---|
| API REST (terrain, notifications, Face ID, déplacement de dates, « en route ») | Chaque route vérifie le rôle (bureau, préparateur, livreur) ; chaque action revérifie que la demande est visible par la personne. Jeton `wp_rest` exigé par WordPress (pas de CSRF). |
| Formulaires de l'application (bureau) | Jeton (nonce) et droits vérifiés par chaque action. Les actions non prévues sont réservées au bureau ; seule « Tout est chargé » est ouverte au terrain, avec ses propres contrôles. |
| Formulaires de l'espace traiteur | Jeton, et demande liée au compte ou à sa société (`etr_peut_voir_demande`) : impossible d'agir sur la demande d'un autre traiteur en changeant le numéro. |
| Administration (`admin-post`) | Jeton et capacité vérifiés partout. |
| Documents (devis, facture, contrat, relevé, bon de livraison) | Servis seulement au traiteur de la demande ou au bureau. |
| Photos et signatures | Noms aléatoires (96 bits), contenu d'image vérifié (pas seulement l'extension), dossier privé, droits vérifiés à chaque affichage, nom contrôlé par motif (pas de remontée de dossier). |
| Stripe | Signature du webhook vérifiée (`hash_equals`, 5 minutes de tolérance contre le rejeu), site et demande contrôlés, chaque paiement revérifié auprès de Stripe avant enregistrement, doublons signalés plutôt que comptés deux fois. Redirection vers Stripe limitée à son hôte. |
| Base de données | Toutes les requêtes directes passent par `$wpdb->prepare()`. |
| Affichage (XSS) | Sorties PHP échappées (`esc_html`, `esc_attr`, `esc_url`). Le JavaScript insère du HTML fixe, puis les données en texte (`textContent`). |
| Redirections | `wp_safe_redirect` partout ; les seules exceptions (Stripe, lien Google réglé par l'administrateur) sont justifiées. |
| Comptes | Un traiteur ne crée que des comptes « traiteur » (e-mail existant refusé, pas de prise de compte). Le bureau ne peut ni modifier un administrateur, ni se modifier lui-même, ni donner un rôle WordPress. |
| Face ID (clés d'accès) | Défi à usage unique de 5 minutes, origine et identifiant du site vérifiés ; chacun ne retire que ses propres appareils. |
| Export CSV | Cellules protégées contre l'injection de formules (Excel). |

## À garder en tête

- **Serveur Nginx :** le dossier privé des photos est protégé par `.htaccess` (Apache). Sur Nginx, les fichiers restent introuvables (noms aléatoires), mais une règle de refus sur `uploads/etr-prive` serait plus sûre.
- **Clés Stripe :** la clé secrète est stockée dans la base WordPress (masquée dans les réglages). Un accès à la base donne accès à la clé : utilisez une clé restreinte si Stripe le permet pour votre usage.
