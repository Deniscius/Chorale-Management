# Charte visuelle : turquoise et corail

## Audit avant intervention

L’application comprend un espace de chorale, un espace propriétaire distinct, les écrans d’accès, les fiches de gestion, les archives et cinq familles de documents imprimables. Les routes et les contrôles d’accès restent la référence fonctionnelle.

Les défauts observés : des cartes identiques pour les raccourcis, les chiffres et les contenus ; une navigation très dense ; des titres précédés de pictogrammes décoratifs ; des palettes froides ou multicolores selon le module ; des dégradés sans fonction ; une aide utile mais visuellement plus importante que le contenu ; des formulaires et documents qui ne partagent pas la même identité.

## Charte

- **Turquoise `#0a6f78`** : actions principales, titres de page, prochain rendez-vous. C’est la seule couleur de commande. Au survol : `#07565e`.
- **Turquoise clair `#dcf0f0`** : page ouverte dans le menu, conseils, élément non lu.
- **Corail `#ff8a70`** : un seul repère fort par écran, comme le carré de la date. Toujours en fond, avec un texte foncé ; jamais en texte (contraste insuffisant), jamais sur une erreur ou une commande.
- **Encre `#14292c`** : texte courant et chiffres. Texte secondaire : `#4e6061`.
- **Fond `#f5fbfb`** et **blanc `#ffffff`** : fond de travail et surfaces de saisie. **Ligne `#d0dddd`** : séparations.

Figtree pour toute l’interface : titres en graisse 700, libellés en 500 ou 600, texte en 400. Une seule famille allège le chargement et reste lisible en petite taille. Les fontes sont hébergées avec l’application : aucune requête vers un fournisseur de polices. Les tableaux conservent des chiffres tabulaires et des montants alignés. Les couleurs de statut (vert, orange, rouge) gardent leur sens et ne servent jamais de décoration.

Formes : boutons en gélule, champs à 12 px, cartes à 16 px, blocs de l’accueil à 20 px. Pas de dégradé.

## Composition

Une colonne de navigation blanche, où seule la page ouverte est colorée, un bandeau de contexte sobre, un titre typographique aligné à gauche et des actions à droite. Les chiffres se lisent dans des bandes de synthèse ouvertes ; les listes utilisent des séparations horizontales. Les formulaires et tableaux sont des surfaces blanches, avec des angles arrondis. Les raccourcis sont des liens lisibles avec de petites icônes fonctionnelles, sans grandes tuiles répétitives.

```
Navigation │ contexte, année, compte
           │ aide compacte et commandes de lecture
           │ Titre de la rubrique          Actions
           │ chiffres de synthèse
           │ filtres
           │ tableau ou contenu de travail
```

Sur téléphone : menu à ouverture explicite, actions qui passent à la ligne, zones tactiles d’au moins 44 px, tableaux présentés en fiches. Le grand texte, les explications audio, les guides, le focus clavier et les confirmations restent disponibles.

## Relecture du parti pris

Pas de dégradé, de pastilles multicolores pour chaque chiffre ou de faux vocabulaire musical dans les commandes. La référence au chœur se trouve dans la typographie et les couleurs ; les libellés restent ceux du travail réel. Les titres restent en casse de phrase. Les icônes servent la navigation et les actions, et non la décoration des titres.

## Périmètre et entretien

Les primitives partagées couvrent tous les modules : liturgie, membres, activités, instruments, secrétariat, comptabilité, paramètres, profils, rapports et administration propriétaire. Les écrans d’accès et les erreurs utilisent la même palette. Le papier à en-tête fourni par la chorale reste prioritaire ; les documents n’ajoutent pas de décoration qui le concurrence et conservent leur géométrie d’impression.

Utiliser les classes communes `btn`, `form-*`, `page-heading`, `metric`, `work-surface` et les composants Blade. Réserver les ombres aux éléments superposés. Ne pas ajouter de nouvelle carte lorsqu’un simple groupe ou une ligne suffit. Préserver les conditions `@can`, les paramètres des routes et les attributs Livewire/Alpine lors des changements de présentation.

## Vérification et aperçu local

1. Installer les dépendances, puis exécuter `npm run build`.
2. Créer une nouvelle base de démonstration avec `php tests/browser/prepare.php`. Ce script refuse de réinitialiser une base existante.
3. Ajouter les données fictives et un compte propriétaire avec `php tests/browser/prepare-design.php`. Ce script n’accepte que le fichier SQLite local de la fixture, désactive les envois et conserve les identifiants dans un fichier privé ignoré par Git.
4. Démarrer l’application avec les variables d’isolation du job d’accessibilité dans `.github/workflows/quality.yml`.
5. Avec `ACCESSIBILITY_CREDENTIALS_FILE` pointant vers le fichier privé, lancer `npm run test:design` et `npm run test:accessibility`. Le premier parcourt 39 rubriques sur ordinateur et téléphone, les formulaires d’intervenant et de cotisation, puis la plateforme via son authentification réelle avec code à usage unique. Il refuse les domaines distants et conserve les captures et résultats axe dans `test-results/design/`.
6. Exécuter `npm run test:reports` pour les huit mises en page imprimables et `php vendor/bin/phpunit` pour les permissions, l’isolation des chorales et les parcours fonctionnels.

Les fontes locales sont distribuées sous SIL Open Font License ; leurs licences sont dans `public/fonts/`. Les captures et identifiants de démonstration ne sont jamais ajoutés au dépôt.

## Choix et formulaires

Les 163 sélecteurs des vues utilisent `x-choice` (y compris ceux de `x-select`). Les listes de plus de huit choix proposent automatiquement une recherche ; `data-searchable` la force pour une liste courte. Le champ natif conserve le nom, les options, les permissions, les validations et les liaisons Livewire. Sans JavaScript, il reste utilisable. Les petits choix (statuts, types, oui/non) restent natifs.

La recherche accepte plusieurs mots et ignore les accents. Les intitulés se répartissent sur plusieurs lignes ; le menu se place dans l’espace visible au-dessus ou au-dessous du champ, même dans une fenêtre de formulaire. Les flèches parcourent les résultats, Entrée choisit et Échap ferme sans changer la valeur. Tabulation poursuit le formulaire. Au-delà de 100 résultats visibles, un message invite à préciser la recherche ; toutes les options restent recherchables.

Les fiches de présence proposent d’abord les 30 jours passés et les 45 jours à venir, avec accès explicite à tout l’historique. Les choix indiquent jour, date, heure, lieu/intitulé et statut ; ils sont regroupés par aujourd’hui, à venir et passés. Les annulations sans données de présence sont masquées. Une fiche déjà renseignée ou directement sélectionnée reste accessible.

Vérifications : `tests/browser/design.mjs` parcourt les modules sur ordinateur et téléphone ; `tests/browser/choices.mjs` vérifie recherche, clavier, choix Livewire, accessibilité et limites du menu à 1440 et 390 pixels. Ces scripts utilisent exclusivement la base locale fictive créée par `tests/browser/prepare.php` et complétée par `tests/browser/prepare-design.php`.

## Listes sur téléphone

Sous 640 px, `x-data-table` présente chaque ligne en fiche : le titre d’abord, puis les valeurs avec leur libellé, puis les actions écrites en toutes lettres. Les libellés viennent de `headers`. La première colonne sert de titre ; ajouter `'primary' => true` à une autre colonne quand elle identifie mieux la ligne (l’activité plutôt que sa date). Ne pas créer de tableau à la main pour une liste.

`x-filter-bar` garde la recherche visible et replie les autres filtres derrière « Afficher les filtres », avec le nombre de filtres actifs. Placer les champs dans une première grille ; une seconde grille porte la classe `filter-extra`.

`x-page-header` garde l’action principale (`btn-primary`) visible et replie les autres sous « Autres actions » dès qu’il y en a deux. Une seule action principale par écran.

Pour un tableau écrit à la main, ajouter `{{ CardTable::attributes([...]) }}` et la classe `table-cards` : la même présentation s’applique.

## Formulaires

Par défaut, une fiche tient sur un seul écran (`form-compact`) : au plus sept ou huit champs visibles, les obligatoires en premier. Le reste va dans `x-optional-fields`, qui s’ouvre seul quand une information y est déjà saisie ou refusée. Un champ obligatoire ne doit jamais se trouver dans une partie masquée : le navigateur bloquerait l’enregistrement sans rien expliquer.

Préremplir ce qui se devine et proposer les valeurs déjà connues avec `x-past-values` et le trait `SuggestsPastValues`. Les confirmations passent par `x-confirm-action`, qui utilise l’unique fenêtre de la page.

## Formulaires longs

Les cotisations et les dons gardent des étapes. Dans ce cas, regrouper les champs dans des `x-form-step` titrés. Sur ordinateur, toutes les sections restent visibles. Sur téléphone, une seule s’affiche, avec la progression et le bouton « Continuer ». Les champs obligatoires se placent dans les premières étapes. Une erreur ouvre l’étape qui la contient. En modification, « Enregistrer » reste disponible à chaque étape.

## Choix répétés

Pour une saisie répétée sur chaque ligne, comme les présences, utiliser des boutons radio visibles (`status-choice`) plutôt qu’une liste à ouvrir.

## Accueil et navigation

L’accueil répond d’abord à « Que dois-je savoir aujourd’hui ? » : prochain rendez-vous (à côté de la photo du chœur sur ordinateur), travail en attente, cotisation, chants à préparer. Une rubrique sans contenu n’apparaît pas. Les raccourcis et les chiffres viennent ensuite.

Le menu montre les liens personnels ; les autres rubriques sont repliées, sauf celle de la page ouverte. Sur téléphone, la barre du bas porte cinq destinations au plus. Ne pas y ajouter de rubrique de gestion.

## Couleurs et visages

Une couleur par pupitre, la même partout : soprano rose, alto violet, contre-ténor orange, ténor bleu, basse bronze. Aucune ne reprend le turquoise de l’application ni le vert d’un statut. Les catégories (type de chant, d’activité, de célébration) et les rôles restent neutres. Le vert, l’orange et le rouge des statuts gardent leur sens et s’accompagnent toujours d’un mot.

`x-member-avatar` montre la photo seulement à qui peut ouvrir le dossier du choriste, sinon les initiales. La photo du chœur s’affiche après connexion uniquement : elle peut montrer des mineurs.
