# Mettre une version en ligne

Le site tourne sur Render (service `chorale-management`, branche `main`) avec une base Neon. Le déploiement automatique est désactivé : fusionner ne met rien en ligne.

## 1. Avant

- [ ] Les contrôles GitHub de la demande de fusion sont verts : tests SQLite et PostgreSQL, parcours navigateur, image de production.
- [ ] Le service Render n'est pas suspendu. Les 750 heures gratuites sont partagées par tous les services de l'espace ; une fois dépassées, Render affiche « Service Suspended » et le déploiement est impossible. Voir [Tenir dans les 750 heures](RENDER-GRATUIT.md#tenir-dans-les-750-heures-gratuites).
- [ ] La base Neon est sauvegardée (branche ou point de restauration).
- [ ] Les nouvelles variables existent dans Render. `render.yaml` ne s'applique pas tout seul au service existant.

## 2. Simuler

Sur une base PostgreSQL **jetable**, jamais sur Neon :

1. se placer sur la version en ligne, migrer et remplir la base avec des données de démonstration ;
2. noter le nombre de lignes et les totaux d'argent ;
3. revenir à la nouvelle version et lancer `php artisan migrate --force` **deux fois** : la seconde ne doit rien faire ;
4. comparer les nombres et les totaux ;
5. démarrer avec `APP_ENV=production`, ouvrir les pages et lancer :

```bash
php artisan chorale:sync-contributions
php artisan chorale:sync-rehearsals
php artisan chorale:send-reminders --dry-run --inline
```

Régler `MAIL_DELIVERY_ENABLED=false` pendant toute la simulation.

## 3. Déployer

1. Fusionner la demande dans `main`.
2. Dans Render : **Manual Deploy → Deploy latest commit**. Les migrations s'exécutent au démarrage (`RUN_MIGRATIONS_ON_START=true`).
3. Attendre l'état **Live**.

## 4. Vérifier

- [ ] `/up` répond, la connexion fonctionne depuis l'adresse d'une chorale.
- [ ] Choristes, cotisations, répétitions et carnet s'ouvrent ; les totaux n'ont pas changé.
- [ ] Workflow GitHub **Rappels quotidiens** : lancement manuel avec simulation cochée.
- [ ] Un e-mail réel arrive (**Diagnostic des e-mails**).
- [ ] L'adresse des visiteurs est fiable : contrôle décrit dans [RENDER-GRATUIT.md](RENDER-GRATUIT.md).

## 5. En cas de problème

Dans Render, revenir au déploiement précédent. Le retour au code précédent ne défait pas les migrations ; ne pas lancer `migrate:rollback` en production, car il peut effacer des données. Si les données sont en cause, restaurer la sauvegarde Neon dans une branche séparée et la contrôler avant toute bascule.

## Version du 29 décembre 2026

En ligne avant cette version : `7b84810`. Cinq migrations s'ajoutent :

| Migration | Effet |
| --- | --- |
| `…000001_add_parish_name_to_tenants` | Nom de la paroisse reliée |
| `…000001_link_songs_to_scores_and_recordings` | Partitions et enregistrements liés aux chants |
| `…000002_fill_missing_contribution_periods` | Complète la période des anciennes cotisations |
| `…000003_remember_original_rehearsal_slot` | Mémorise la date d'origine d'une séance |
| `…000004_distinguish_rehearsal_announcements` | Distingue rappel, annulation et maintien |

Nouvelle variable : `CLIENT_IP_HEADER=CF-Connecting-IP`.

Simulation réalisée avec 71 choristes, 564 cotisations et 48 opérations : nombres et totaux identiques avant et après, et mêmes échéances créées par l'ancienne et la nouvelle version à partir des mêmes données.

À annoncer aux chorales : un choriste retiré perd son accès, les impayés d'une participation annulée disparaissent, un seul message de cotisation par semaine, et une séance à venir déjà annoncée ou issue du rythme s'annule au lieu d'être supprimée.
