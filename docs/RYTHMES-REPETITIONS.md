# Rythmes des répétitions

Les rythmes se configurent dans **Répétitions → Rythmes habituels**. La période d’application détermine les jours programmés ; un remplacement avec une date future conserve l’ancien rythme jusqu’à la veille.

**Synchroniser les 45 prochains jours** crée les séances manquantes et vérifie les anciennes séances automatiques qui ont perdu leur rythme après sa suppression. Une séance intacte correspondant à un créneau actuel est rattachée à ce rythme. Une séance intacte devenue hors rythme est annulée, même si un rappel a été envoyé : les rappels déjà envoyés restent dans l’historique et les envois en attente vérifient le statut de la séance avant livraison. Les choristes déjà prévenus de cette séance reçoivent son annulation.

Les répétitions passées, les séances spéciales, les modifications individuelles, les présences, les œuvres et les cahiers sont conservés. Les exceptions protégées restent à vérifier individuellement. Les annulations sont consultables avec le filtre de statut des répétitions.

## Informer les choristes d’un changement

L’ajout, le remplacement, la modification ou l’arrêt d’un rythme actif informe automatiquement les choristes actifs rattachés à la chorale concernée. Le message précise l’ancien et le nouveau créneau, le lieu, la date d’application et la date de fin éventuelle. Il renvoie au carnet pour les séances particulières. Un enregistrement sans changement réel, une génération quotidienne et la réparation technique d’anciennes séances ne déclenchent pas de nouvelle annonce.

Les comptes reçoivent une notification dans l’application et, si leur appareil est abonné, une notification push. Quand l’envoi e-mail est activé, l’adresse de contact du choriste est utilisée, avec repli sur celle de son compte. Les choristes sans compte peuvent également recevoir le message à leur adresse de contact. Une personne sans compte ni adresse valide ne peut pas être jointe par ces canaux. Les destinataires ne sont jamais étendus à une autre chorale ou à un autre espace.

Le changement et la liste des annonces sont enregistrés dans la même transaction. Les envois commencent après sa validation ; un échec d’envoi n’annule pas le nouveau planning. Les premières annonces sont traitées immédiatement (jusqu’à 50), les suivantes et les refus certains reprenables passent par le planificateur de rappels existant. Chaque destinataire dispose d’un suivi séparé pour la copie applicative et l’e-mail ; un résultat e-mail incertain n’est pas renvoyé automatiquement. Le statut « accepté » indique une acceptation par le transport, pas une preuve de lecture ou de réception. Les personnes devenues inactives ou ayant quitté cette chorale avant l’envoi sont ignorées.

Le déploiement de cette fonction ne diffuse aucune annonce rétroactive. Seuls les nouveaux changements enregistrés déclenchent une annonce.

Pour une reprise ciblée par un administrateur du serveur, vérifier d’abord la bonne base de production et simuler :

```sh
php artisan chorale:repair-rehearsal-orphans --tenant=ID_ESPACE --choir=ID_CHORALE --dry-run
```

Après examen du résultat, reprendre la même commande sans `--dry-run`. La commande exige un espace actif et une chorale de cet espace ; elle ne supprime aucune séance et ne déclenche aucun nouvel envoi.

## Informations en bas de page

Dans **Paramètres → Informations de la chorale**, modifier le nom et le champ **Informations en bas de page**. Un aperçu montre le résultat avant enregistrement. L’année et le nom sont ajoutés automatiquement. Vider la mention pour afficher seulement l’année et le nom. Ces informations restent propres à chaque espace chorale.
