# Activités réalisées et bilans par commission

Dans **Centre de rapports → Mes commissions → Préparer les activités et le bilan**, le responsable, son associé ou la direction renseigne les actions effectivement réalisées. Le carnet est également accessible depuis **Commissions → Activités et bilan**. Les autorisations sont contrôlées pour chaque action, sans donner accès aux activités des autres commissions.

Chaque fiche reprend la date, le lieu, le type d’activité, les actions réalisées, les participants ou bénéficiaires et les résultats obtenus. Le bilan est obligatoire. On peut ajouter un budget prévu, puis détailler les dépenses et recettes (objet, montant en FCFA et référence facultative du justificatif). Les montants sont additionnés en centimes, sans addition flottante. Les totaux des dépenses restent cohérents avec la fiche générale de l’activité.

Une activité antérieure peut être saisie. Si sa date est hors de la période affichée, un message invite à ajuster les dates ; les rubriques en cours de saisie restent conservées. Pour éviter un doublon, une activité de l’agenda encore ouverte peut être reprise puis clôturée depuis le carnet. Ses inscriptions, écritures et autres données sont conservées. Les activités annulées ne peuvent pas être clôturées par ce parcours.

Le rapport de période reprend toutes les activités terminées et déjà réalisées de la commission, leur compte rendu et le détail des coûts. Il présente les budgets, dépenses, recettes et solde déclarés. Les recettes et dépenses comptables validées liées à ces activités sont indiquées séparément : les lignes déclarées ne créent aucune écriture et ne s’ajoutent pas aux montants comptables. Les mouvements comptables liés à une activité sont comparés dans leur ensemble, même si leur date de paiement se situe en dehors de la période de réalisation.

Les activités anciennes restent compatibles : leurs dépenses globales sont conservées lors du premier complément du bilan. Un compte rendu manquant est explicitement signalé dans le rapport. Les activités planifiées ou annulées ne sont pas présentées comme réalisées. Le rapport n’est pas limité aux 100 dernières activités.

Vérifications : `CommissionActivityJournalTest` couvre les totaux, la reprise sans doublon, la conservation des anciennes dépenses, les droits et leur révocation, les validations, les périodes et la séparation comptable. `IdorProtectionTest` contrôle également le refus entre chorales. Le parcours `tests/browser/commission-reviews.mjs` vérifie la saisie réelle, l’accessibilité et le PDF à 1440 et 390 pixels, sur la base locale préparée par `prepare.php` puis `prepare-commission-reviews.php`.

## Rubriques libres et pages pointillées

Le carnet comporte un formulaire **Rubriques libres du rapport**. Pour la période affichée, le responsable ou son associé peut ajouter jusqu’à 20 rubriques (titre et texte), les réordonner et les retirer. Un saut de page et 0 à 12 lignes pointillées peuvent être prévus pour chaque rubrique. Un texte vide est accepté uniquement si des lignes sont prévues pour une saisie manuscrite.

On peut aussi joindre 0 à 5 pages pointillées à la fin, avec un titre personnalisable. Chaque feuille reprend le nom de la commission, les dates du bilan, le papier à en-tête et le pied de page. Les pointillés sont imprimés même quand l’impression des arrière-plans du navigateur est désactivée.

Il faut enregistrer les rubriques avant de générer le rapport. Un avertissement protège les modifications non enregistrées lors d’un changement de période ou d’une navigation. Les textes sont liés à la commission et à la période exacte : le dernier bilan préparé est retrouvé à la réouverture, même un autre jour. Les mises à jour concurrentes sont refusées pour ne pas écraser le texte d’un autre responsable.

Les rubriques complètent les fiches d’activités et la synthèse chiffrée ; elles ne modifient aucun montant comptable. `CommissionReportSectionsTest` couvre la conservation, les périodes, la concurrence, les validations et les droits. `commission-report-sections.mjs` vérifie la saisie et la pagination effective du PDF, avec papier à en-tête et deux feuilles supplémentaires, sur ordinateur et téléphone. Sa préparation locale utilise `prepare-report-sections.php` après les autres fixtures de commission.
