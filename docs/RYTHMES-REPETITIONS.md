# Rythmes des répétitions

Les rythmes se configurent dans **Répétitions → Rythmes habituels**. La période d’application détermine les jours programmés ; un remplacement avec une date future conserve l’ancien rythme jusqu’à la veille.

**Synchroniser les 45 prochains jours** crée les séances manquantes et vérifie les anciennes séances automatiques qui ont perdu leur rythme après sa suppression. Une séance intacte correspondant à un créneau actuel est rattachée à ce rythme. Une séance intacte devenue hors rythme est annulée, même si un rappel a été envoyé : les rappels déjà envoyés restent dans l’historique et les envois en attente vérifient le statut de la séance avant livraison.

Les répétitions passées, les séances spéciales, les modifications individuelles, les présences, les œuvres et les cahiers sont conservés. Les exceptions protégées restent à vérifier individuellement. Les annulations sont consultables avec le filtre de statut des répétitions.

Pour une reprise ciblée par un administrateur du serveur, vérifier d’abord la bonne base de production et simuler :

```sh
php artisan chorale:repair-rehearsal-orphans --tenant=ID_ESPACE --choir=ID_CHORALE --dry-run
```

Après examen du résultat, reprendre la même commande sans `--dry-run`. La commande exige un espace actif et une chorale de cet espace ; elle ne supprime aucune séance et ne déclenche aucun nouvel envoi.

## Informations en bas de page

Dans **Paramètres → Informations de la chorale**, modifier le nom et le champ **Informations en bas de page**. Un aperçu montre le résultat avant enregistrement. L’année et le nom sont ajoutés automatiquement. Vider la mention pour afficher seulement l’année et le nom. Ces informations restent propres à chaque espace chorale.
