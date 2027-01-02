# Abonnement mensuel de Chorale Management

L’offre est de **2 000 FCFA (XOF) par mois et par chorale**, après l’essai gratuit de 72 heures. Le prix couvre l’espace et tous ses membres. L’application ne conserve aucun numéro de paiement ni aucune carte.

Deux prestataires sont pris en charge. **SasPay est utilisé dès que sa clé est renseignée** ; sinon l’écran reste celui de Chariow. Les droits déjà ouverts avec Chariow sont conservés dans tous les cas : l’échéance retenue est toujours la plus lointaine des périodes vérifiées.

## SasPay

### Ce que voit la chorale

1. L’administrateur ouvre **Mon accès** et appuie sur **Payer un mois**.
2. Il choisit son moyen de paiement (au Togo : Moov Money ou Togocel Money, selon les réseaux actifs du compte) sur la page de SasPay.
3. Il revient dans l’application, qui vérifie le paiement auprès de SasPay et ouvre un mois.

**Il n’y a pas de prélèvement automatique** : SasPay ne propose pas de paiement récurrent. Chaque mois est un nouveau paiement. Un bandeau prévient l’administrateur pendant les 10 derniers jours, période où il peut régler le mois suivant. Les jours restants, essai compris, ne sont jamais perdus : le nouveau mois commence à leur suite.

### Mise en service

1. Créer le compte marchand sur `app.saspay.me`, faire valider le dossier d’identité (KYC), puis créer une clé API limitée à l’encaissement (`PAYIN`). L’application n’effectue aucun retrait.
2. Choisir dans SasPay (Paramètres, Frais) qui paie les frais. S’ils s’ajoutent au montant, la chorale verra un total supérieur à 2 000 FCFA sur la page de paiement.
3. Renseigner `SASPAY_API_KEY` sur le serveur et laisser `SASPAY_SANDBOX=false`. Ne jamais mettre la clé dans le dépôt ou un message.
4. Appliquer la migration `php artisan migrate --force` et reconstruire le cache de configuration.
5. Faire un vrai paiement, puis contrôler l’échéance, la fiche de la chorale dans le portail propriétaire et le solde SasPay.

Pour un essai sans argent, utiliser hors production un compte Sandbox séparé, sa clé et `SASPAY_SANDBOX=true`. Ce mode est refusé lorsque `APP_ENV=production`, car des numéros fictifs y « paient » avec succès.

### Règles de sécurité

- Le retour du navigateur ne prouve rien. Le serveur lit la session puis la transaction, et n’ouvre un mois que pour un encaissement `SUCCESS` de 2 000 XOF.
- Une transaction ne sert qu’une fois. Répéter le retour n’ajoute aucun mois.
- Un second clic reprend la page déjà ouverte. Tant qu’un paiement précédent ne peut pas être vérifié, aucun nouveau paiement n’est proposé.
- Un montant inattendu, une session inconnue ou une confirmation absente après trois jours passe **À vérifier** dans le portail propriétaire, sans ouvrir d’accès.
- Une panne ne prolonge ni ne retire un droit.

Si la personne ferme la page après avoir payé, elle peut utiliser **J’ai payé : vérifier mon paiement**. La commande `php artisan chorale:sync-subscriptions` vérifie aussi les paiements en attente ; elle est lancée par le planificateur ou par le workflow GitHub **Rappels quotidiens**. Les webhooks SasPay ne sont pas nécessaires et ne sont pas utilisés. Un remboursement fait dans SasPay ne retire pas le mois automatiquement : utiliser la suspension du portail propriétaire si besoin.

Références : [création d’une page de paiement](https://docs.saspay.me/api-reference/payments/checkout-create), [vérification d’un paiement](https://docs.saspay.me/api-reference/payments/verify), [mode test](https://docs.saspay.me/sandbox).

## Chariow

La souscription, l’autorisation de récurrence, le moyen de paiement et la résiliation relèvent du parcours Chariow.

### Configuration commerciale à terminer

Dans le compte marchand Chariow, créer un produit de licence avec une périodicité **mensuelle**, un tarif de **2 000 XOF**, et le renouvellement automatique. Vérifier que le moyen de paiement choisi prend effectivement en charge la récurrence. La prise en charge annoncée par Chariow ne remplace pas un essai sur le compte marchand et le moyen de paiement réels.

Renseigner sur le serveur `CHARIOW_PAYMENT_URL`, `CHARIOW_PRODUCT_ID` et `CHARIOW_API_KEY` avec le scope `licenses.read`. Ne jamais placer la clé d’API dans le frontend ou le dépôt. Le lien doit ouvrir la véritable offre commerciale ; l’URL générale chariow.com/fr ne suffit pas. L’API doit retourner le produit configuré, un prix de base de 2 000 avec la devise XOF et une échéance datée. Les licences permanentes ne sont plus acceptées lors des nouvelles activations. Les anciens droits permanents explicitement accordés restent inchangés : aucune conversion ou annulation automatique n’est effectuée.

Le responsable souscrit puis rattache sa clé une première fois dans **Mon accès**. Son adresse doit être vérifiée et correspondre à l’acheteur. Le même identifiant fournisseur ne peut être attribué à une seconde chorale. La clé n’est stockée qu’en empreinte. Une activation répétée ne rajoute aucun mois artificiel.

### Renouvellements et expiration

La commande `php artisan chorale:sync-subscriptions` relit les licences déjà rattachées **par leur identifiant public** auprès de Chariow. Elle reprend la date d’échéance actuelle du fournisseur, y compris pour une licence locale déjà expirée. Aucun ajout arbitraire de 30 jours n’est effectué : un mois calendaire et une période confirmée par le fournisseur peuvent avoir des durées différentes.

Le scheduler la lance toutes les cinq minutes si Chariow est configuré. Chaque licence est revérifiée lorsqu’elle n’a pas été vérifiée depuis quinze minutes. La commande traite par défaut 100 licences, dans l’ordre des dernières vérifications, et propose `--limit` de 1 à 1000. Elle s’arrête après trois erreurs consécutives du fournisseur. Cette borne protège l’API, mais un grand arriéré peut allonger le délai ; dimensionner les lots et les workers à partir des quotas API et du volume réel avant montée en production. Les refus de paiement et annulations restent traités dans Chariow ; l’application tient compte de la validité et des révocations renvoyées par l’API.

Sur l’hébergement Render sans planificateur, le workflow GitHub **Rappels quotidiens** déclenche aussi cette synchronisation, avant les cotisations, les répétitions et les rappels, par lots de 25 licences. GitHub peut espacer ses passages de plusieurs heures : le bouton **Actualiser mon abonnement** reste la voie immédiate. Une panne de Chariow est journalisée et signalée par `subscriptions_synced: false` dans la réponse, sans bloquer les rappels ; `null` signifie que Chariow n’est pas configuré ou qu’il s’agit d’une simulation.

Une révocation ou expiration confirmée retire le droit correspondant, en conservant les autres licences valides de la chorale. Une panne, une réponse incohérente ou une erreur de format ne prolonge jamais l’accès ; la période déjà vérifiée reste applicable jusqu’à son échéance. Le droit d’essai restant, les suspensions administratives et les anciens droits permanents gardent leurs règles propres.

Le bouton **Actualiser mon abonnement** permet à un responsable de demander une vérification immédiate de ses licences récentes, sans nouveau paiement. L’état de synchronisation et la date de dernière vérification sont visibles dans le portail propriétaire sur la fiche client. Les montants encaissés, frais, remboursements et revenus récurrents ne sont pas reconstruits à partir de droits d’accès : ils restent à consulter dans Chariow.

Lorsqu’une page restée ouverte atteint son ancienne échéance, le serveur revérifie l’accès. Si la synchronisation a déjà confirmé le renouvellement, le navigateur revient au tableau de bord avec la nouvelle échéance au lieu de demander de payer à nouveau. L’ouverture volontaire de **Mon accès** affiche toujours l’abonnement normalement.

Cette version synchronise les licences existantes, sans webhook de paiement. Si le produit marchand émet une **nouvelle clé et un nouvel identifiant à chaque échéance** au lieu de renouveler la licence existante, il faut rattacher la nouvelle clé, ou compléter le raccordement événementiel après vérification des événements réels du compte marchand. Ne pas annoncer de renouvellement transparent avant d’avoir validé ce comportement.

### Mise en service et recette

1. Sauvegarder et appliquer la migration additive : `php artisan migrate --force`.
2. Configurer l’offre réelle et les secrets ; reconstruire le cache de configuration et les assets.
3. Activer un seul scheduler de production, avec un cache de verrouillage adapté à l’hébergement, et surveiller les échecs de la commande. Les appels sont bornés en durée et sérialisés par chorale pour éviter qu’une réponse ancienne écrase une nouvelle échéance.
4. Vérifier un achat initial, le rattachement, un renouvellement réel, une résiliation, un paiement refusé, une panne API, l’échéance exacte et un retour après expiration. Ne pas forcer une licence fictive en production pour contourner ces contrôles.
5. Confirmer l’affichage du tarif et des conditions Chariow avant de rendre le paiement public.

Sans le lien produit, l’identifiant et la clé d’API réels, le paiement reste indisponible et aucun prélèvement n’est actif. Les tests automatisés emploient exclusivement des réponses Chariow fictives.

Références : [abonnements Chariow](https://chariow.com/fr/licenses), [lecture d’une licence par clé ou identifiant public](https://chariow.dev/api-reference/licenses/get-license).
