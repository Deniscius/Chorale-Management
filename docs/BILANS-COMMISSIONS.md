# Activités réalisées et bilans par commission

Dans **Centre de rapports → Mes commissions → Préparer les activités et le bilan**, le responsable, son associé ou la direction renseigne les actions effectivement réalisées. Le carnet est également accessible depuis **Commissions → Activités et bilan**. Les autorisations sont contrôlées pour chaque action, sans donner accès aux activités des autres commissions.

Chaque fiche reprend la date, le lieu, le type d’activité, les actions réalisées, les participants ou bénéficiaires et les résultats obtenus. Le bilan est obligatoire. On peut ajouter un budget prévu, puis détailler les dépenses et recettes (objet, montant en FCFA et référence facultative du justificatif). Les montants sont additionnés en centimes, sans addition flottante. Les totaux des dépenses restent cohérents avec la fiche générale de l’activité.

Une activité antérieure peut être saisie, et la période affichée s’adapte si nécessaire. Pour éviter un doublon, une activité de l’agenda encore ouverte peut être reprise puis clôturée depuis le carnet. Ses inscriptions, écritures et autres données sont conservées. Les activités annulées ne peuvent pas être clôturées par ce parcours.

Le rapport de période reprend toutes les activités terminées et déjà réalisées de la commission, leur compte rendu et le détail des coûts. Il présente les budgets, dépenses, recettes et solde déclarés. Les recettes et dépenses comptables validées liées à ces activités sont indiquées séparément : les lignes déclarées ne créent aucune écriture et ne s’ajoutent pas aux montants comptables. Les mouvements comptables liés à une activité sont comparés dans leur ensemble, même si leur date de paiement se situe en dehors de la période de réalisation.

Les activités anciennes restent compatibles : leurs dépenses globales sont conservées lors du premier complément du bilan. Un compte rendu manquant est explicitement signalé dans le rapport. Les activités planifiées ou annulées ne sont pas présentées comme réalisées. Le rapport n’est pas limité aux 100 dernières activités.

Vérifications : `CommissionActivityJournalTest` couvre les totaux, la reprise sans doublon, la conservation des anciennes dépenses, les droits et leur révocation, les validations, les périodes et la séparation comptable. `IdorProtectionTest` contrôle également le refus entre chorales. Le parcours `tests/browser/commission-reviews.mjs` vérifie la saisie réelle, l’accessibilité et le PDF à 1440 et 390 pixels, sur la base locale préparée par `prepare.php` puis `prepare-commission-reviews.php`.
