# Référencement dans Google

## Ce que le site fournit

- `/` : page de présentation publique. Une personne connectée est envoyée directement vers son espace.
- `/creer-un-espace` : page d'inscription, elle aussi proposée à Google.
- `/sitemap.xml` et `/robots.txt` : produits par l'application, sans session ni accès à la base.
- Les pages de connexion, les adresses des chorales (`/c/…`) et les liens personnels portent `noindex` : elles ne doivent pas apparaître dans les résultats. Ne pas les bloquer dans `robots.txt`, sinon Google ne lirait plus cette consigne.
- L'adresse d'accueil de l'hébergeur renvoie (301) vers celle d'`APP_URL`.

Sans inscription ouverte (`TENANT_REGISTRATION_ENABLED=false`), l'accueil renvoie à la connexion et il n'y a pas de plan de site.

## Déclarer le site à Google

1. Ouvrir <https://search.google.com/search-console> et ajouter une propriété « Préfixe de l'URL » avec l'adresse du site.
2. Choisir « Balise HTML », copier la valeur de `content`, la mettre dans `GOOGLE_SITE_VERIFICATION` sur Render, redéployer, puis cliquer sur **Valider**.
3. Menu **Sitemaps** : envoyer `sitemap.xml`.
4. Menu **Inspection de l'URL** : coller l'adresse d'accueil, puis **Demander une indexation**.

L'apparition dans Google prend de quelques jours à quelques semaines. Ni la position ni l'indexation ne peuvent être garanties.

## Ce qui fait progresser ensuite

- Des liens depuis d'autres sites : paroisses, diocèse, page Facebook, fiche d'annuaire.
- Un service toujours éveillé : l'offre gratuite s'endort, et un robot qui attend trop longtemps repasse moins souvent.
