---
name: filigrane-messe
description: Crée ou met à jour le filigrane (logo, watermark, habillage vidéo) des messes de la Commission Mass Media de la Paroisse Saint Pierre Apôtre de Bè-Bassadji, avec saint Pierre, le titre de la célébration et l'année en grands chiffres entrelacés (style « 2026 » du récap de Lourdes). À utiliser dès qu'on demande un filigrane ou un logo de messe, de le décliner pour une autre fête (Noël, Pâques, Saint-Sylvestre...) ou une autre année, ou de styliser une année en chiffres entrelacés ou empilés, même sans citer ce skill.
---

# Filigrane de messe à l'année entrelacée

Le script dessine tout en vectoriel (texte Montserrat, chiffres géométriques) et
n'utilise ni l'image de référence ni un générateur d'images : le texte reste donc
exact et le résultat identique d'une fois sur l'autre.

## Produire un filigrane

```bash
pip install pillow shapely uharfbuzz
python3 <dossier-du-skill>/scripts/filigrane.py --sortie <dossier> --nom sylvestre-2026
```

Trois fichiers : `<nom>.png` (transparent, à poser sur la vidéo ou la photo),
`<nom>-fond-noir.png` (carré, pour le partage) et `<nom>.svg` (texte et
chiffres vectoriels, portrait en image).

| Option | Défaut | Rôle |
|---|---|---|
| `--annee` | `2026` | quatre chiffres |
| `--disposition` | `empile` | `empile` : 20 au-dessus de 26, à droite du texte. `ligne` : 2026 sous le titre, comme le filigrane d'origine |
| `--ligne1` / `--ligne2` | `Messe de la` / `Saint-Sylvestre` | titre, léger puis gras |
| `--ligne3` / `--ligne4` | commission / paroisse | signature |
| `--portrait` | saint Pierre | autre PNG transparent |
| `--opacite` | `1` | `0.6` environ pour un filigrane discret |
| `--ombre` | `0.55` | `0` pour l'enlever |
| `--largeur` | `3000` | largeur en px ; `6000` pour la haute qualité |

Exemple : `--ligne2 "Nativité du Seigneur" --annee 2027`. Chaque ligne est
justifiée sur la même largeur : un mot court seul en `--ligne2` (« Noël ») devient
très haut et déborde sur ses voisines. Préférer alors une formule plus longue.

## Le style des chiffres

À respecter si l'on modifie `annee()` ou `chiffre()` :

- Le 0 est un cercle parfait, et tous les traits ont presque la même épaisseur (environ 19 % de la hauteur).
- Les chiffres se chevauchent, séparés par un **jour constant** (`JOUR`) qui suit le contour du voisin. Ce jour est réellement vide, pas une ombre grise : il reste lisible sur tout fond.
- L'entrelacement alterne : la boucle du 2 passe devant le chiffre suivant, qui entaille à son tour le pied du 2.
- La seconde rangée est décalée à droite d'une demi-largeur et mord sur le bas du 0.

Les chiffres 2, 0, 6 et 7 sont dessinés sur mesure ; les autres viennent de Montserrat
ExtraBold, avec les mêmes découpes. Ils sont donc un peu moins fidèles au style.

## Changer le portrait

Pour une illustration sur fond noir :

```bash
python3 <dossier-du-skill>/scripts/detourer_portrait.py source.jpg portrait.png \
  --zone 115,375,350,642 --graine 190,440 --graine 278,440
```

`--zone` cadre le buste (le bas au ras de la découpe) et chaque `--graine` vide une
zone noire enfermée, comme l'intérieur de l'auréole. Ces valeurs sont celles du
filigrane d'origine (1024 x 1024).

## Avant de livrer

1. Regarder le PNG transparent posé sur un fond clair **et** un fond sombre : les défauts de détourage ne se voient pas sur le noir.
2. Relire le texte lettre par lettre. L'usage est « la Saint-Sylvestre » (saint Sylvestre est un pape), orthographe validée par l'utilisateur (son premier logo portait « Sainte Sylvestre »). Signaler toute autre faute avant de la corriger.
3. Ne pas reprendre la photo ni le slogan de l'affiche de Lourdes : seul le style des chiffres sert d'inspiration.
