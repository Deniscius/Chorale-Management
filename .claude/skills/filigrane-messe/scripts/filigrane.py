#!/usr/bin/env python3
"""Compose le filigrane de la messe avec une année aux chiffres entrelacés.

Sorties dans --sortie : <nom>.png (transparent), <nom>-fond-noir.png, <nom>.svg
Dépendances : pip install pillow shapely uharfbuzz
"""
import argparse, base64, io, math
from pathlib import Path

import uharfbuzz as hb
from PIL import Image, ImageChops, ImageDraw, ImageFilter
from shapely import affinity
from shapely.geometry import LineString, Point, Polygon, box
from shapely.ops import unary_union

ASSETS = Path(__file__).resolve().parent.parent / "assets"

# ---------------------------------------------------------------- texte
_face = hb.Face(hb.Blob.from_file_path(str(ASSETS / "Montserrat-wght.ttf")))


class Plume:
    """Aplatit les contours d'un glyphe en polygones."""
    def __init__(self): self.contours = []
    def moveTo(self, p): self.c = [p]
    def lineTo(self, p): self.c.append(p)
    def qCurveTo(self, c, p):
        a = self.c[-1]
        self.c += [tuple((1-t)**2*a[i] + 2*t*(1-t)*c[i] + t*t*p[i] for i in (0, 1))
                   for t in (j / 12 for j in range(1, 13))]
    def curveTo(self, c, d, p):
        a = self.c[-1]
        self.c += [tuple((1-t)**3*a[i] + 3*t*(1-t)**2*c[i] + 3*t*t*(1-t)*d[i] + t**3*p[i] for i in (0, 1))
                   for t in (j / 16 for j in range(1, 17))]
    def closePath(self): self.contours.append(self.c)
    endPath = closePath


def texte(s, graisse, corps, approche=0):
    """Géométrie du texte, ligne de base à y=0, axe y vers le bas."""
    f = hb.Font(_face); f.set_variations({"wght": graisse})
    b = hb.Buffer(); b.add_str(s); b.guess_segment_properties()
    hb.shape(f, b, {"kern": True, "liga": False})
    k, x, geos = corps / _face.upem, 0, []
    for info, pos in zip(b.glyph_infos, b.glyph_positions):
        pl = Plume(); f.draw_glyph_with_pen(info.codepoint, pl)
        plein, creux = [], []
        for c in pl.contours:
            if len(c) < 3: continue
            aire = sum(c[i-1][0]*c[i][1] - c[i][0]*c[i-1][1] for i in range(len(c)))
            (plein if aire < 0 else creux).append(Polygon(c).buffer(0))
        if plein:
            g = unary_union(plein).difference(unary_union(creux))
            geos.append(affinity.affine_transform(g, [k, 0, 0, -k, x + pos.x_offset * k, 0]))
        x += pos.x_advance * k + approche
    return unary_union(geos)


def ligne(s, graisse, x, largeur, base, corps=None):
    """Texte justifié sur `largeur` : par l'approche si `corps` est donné, sinon par le corps."""
    if corps:
        g = texte(s, graisse, corps)
        manque = largeur - (g.bounds[2] - g.bounds[0])
        g = texte(s, graisse, corps, manque / max(1, len(s) - 1))
    else:
        g = texte(s, graisse, 100)
        r = largeur / (g.bounds[2] - g.bounds[0])
        g = affinity.scale(g, r, r, origin=(0, 0))
    return affinity.translate(g, x - g.bounds[0], base)

# ---------------------------------------------------------------- chiffres
# Unités du dessin : chiffre haut de 485, trait ~92.
H, TRAIT, JOUR = 485, 92, 24


def disque(cx, cy, rx, ry=None):
    return affinity.scale(Point(cx, cy).buffer(1, 128), rx, ry or rx, origin=(cx, cy))


def secteur(cx, cy, R, a0, a1):
    pts = [(cx, cy)] + [(cx + R*math.cos(math.radians(a0 + (a1-a0)*i/90)),
                         cy + R*math.sin(math.radians(a0 + (a1-a0)*i/90))) for i in range(91)]
    return Polygon(pts).buffer(0)


def deux():
    """-> corps (boucle + diagonale), pied."""
    cx, cy, R, r = 175, 173, 173, 78
    A, B = (0, H - TRAIT), (152, H - TRAIT)
    def tangente(p, ray):
        d, ang = math.dist(p, (cx, cy)), math.atan2(p[1]-cy, p[0]-cx)
        t = ang - math.acos(ray / d)
        return (cx + ray*math.cos(t), cy + ray*math.sin(t))
    Ti, To = tangente(A, r), tangente(B, R)
    anneau = disque(cx, cy, R).difference(disque(cx, cy, r))
    arc = anneau.intersection(secteur(cx, cy, 2*R, -210, 58))
    arc = arc.difference(Polygon([(-133, -10), (112, 182.5), (112, 330), (-133, 330)]))
    diag = Polygon([A, Ti, To, B, (152, H), (0, H)])
    return arc.union(diag), box(0, H - TRAIT, 345, H)


def chiffre(c):
    """-> (forme, silhouette pleine qui entaille le voisin, chevauchement, corps qui passe devant)."""
    if c == "2":
        corps, pied = deux()
        f = corps.union(pied)
        return f, corps, 75, corps
    if c == "0":
        d = disque(237, H/2, 237, H/2)
        return d.difference(disque(237, H/2, 150, H/2 - 88)), d, 85, None
    if c == "6":
        cx, cy, R = 220, 232, 232
        bol = disque(196, 329, 180, 156)
        crosse = (disque(cx, cy, R).difference(disque(cx, cy, R - 97))
                  .intersection(secteur(cx, cy, 2*R, 165, 306)))
        f = crosse.union(bol).difference(disque(196, 329, 82, 70))
        return f, bol, 85, None
    if c == "7":
        g = Polygon([(0, 0), (338, 0), (338, 74), (162, H), (59, H), (226, TRAIT), (0, TRAIT)])
        return g, g, 72, None
    g = texte(c, 800, 100)
    x0, y0, x1, y1 = g.bounds
    k = H / (y1 - y0)
    g = affinity.scale(affinity.translate(g, -x0, -y0), k, k, origin=(0, 0))
    return g, g, 20, None


def annee(s, empile=True):
    """Entrelace les chiffres : chacun est entaillé, d'un jour constant, par son voisin."""
    poses, x, prec = [], 0, None
    for i, c in enumerate(s):
        f, sil, chev, devant = chiffre(c)
        y = 0
        if empile and i == 2:
            x, y, prec = 231, 462, None
        elif empile and i > 2:
            y = 462
        if prec is not None:
            # Sur une ligne, un 2 qui suit se niche dans l'arrondi du 0 sans l'entailler.
            x -= 6 if c == "2" and prec == "0" else chev
        tr = lambda g: affinity.translate(g, x, y) if g is not None else None
        poses.append([c, tr(f), tr(sil), tr(devant)])
        # Largeur utile du 2 : bord droit de sa boucle, pas son pied.
        x += (devant if devant is not None else f).bounds[2]
        prec = c
    formes = [p[1] for p in poses]
    n = len(poses)
    for i in range(n):
        for j in range(n):
            if i == j: continue
            voisins = abs(i - j) == 1 and not (empile and {i, j} == {1, 2})
            if voisins and j < i:
                # le précédent passe devant : seul le corps d'un 2, sinon toute sa forme
                if poses[j][3] is not None:
                    formes[i] = formes[i].difference(poses[j][3].buffer(JOUR))
                elif poses[i][3] is None:
                    formes[i] = formes[i].difference(poses[j][2].buffer(JOUR))
            elif voisins and j > i:
                if poses[i][3] is not None:
                    # le suivant entaille le pied du 2, jamais sa boucle
                    pied = formes[i].difference(poses[i][3])
                    formes[i] = poses[i][3].union(pied).difference(
                        poses[j][2].buffer(JOUR).difference(poses[i][3]))
                elif poses[j][3] is not None:
                    formes[i] = formes[i].difference(poses[j][1].buffer(JOUR))
            elif empile and i < 2 <= j:
                # la rangée du bas passe devant celle du haut
                formes[i] = formes[i].difference(poses[j][1].buffer(JOUR))
    # Retire les éclats laissés par les découpes.
    g = unary_union(formes)
    parts = [p for p in getattr(g, "geoms", [g]) if p.area > 1500]
    return unary_union(parts).buffer(.6).buffer(-.6)


def poser(g, x, y, hauteur):
    k = hauteur / (g.bounds[3] - g.bounds[1])
    g = affinity.scale(g, k, k, origin=(0, 0))
    return affinity.translate(g, x - g.bounds[0], y - g.bounds[1])

# ---------------------------------------------------------------- composition


def composer(a):
    """Coordonnées du filigrane d'origine (1024 x 1024)."""
    X, L = 385, 517
    if a.disposition == "empile":
        haut, bas = 403, 643
        geos = [box(364, haut, 370, bas),
                ligne(a.ligne1, 500, X, L, 480, corps=96),
                ligne(a.ligne2, 700, X, L, 554),
                ligne(a.ligne3, 600, X, L, 606, corps=28),
                ligne(a.ligne4, 600, X, L, 636)]
        geos.append(poser(annee(a.annee), X + L + 26, haut, bas - haut))
    else:
        geos = [box(364, 403, 370, 626),
                ligne(a.ligne1, 500, X, L, 480, corps=96),
                ligne(a.ligne2, 700, X, L, 546),
                poser(annee(a.annee, False), X, 563, 63),
                ligne(a.ligne3, 600, X, L, 653, corps=28),
                ligne(a.ligne4, 600, X, L, 680)]
    return unary_union(geos)


def polys(g): return [p for p in getattr(g, "geoms", [g]) if p.geom_type == "Polygon"]


def rendre(a):
    g = composer(a)
    por = Image.open(a.portrait).convert("RGBA")
    # Emplacement du portrait d'origine ; un autre portrait est calé dans la même hauteur.
    ph = 267; pw = ph * por.width / por.height; px, py = 350 - pw, 375
    x0, y0, x1, y1 = g.bounds
    m = 24
    x0, y0, x1, y1 = min(x0, px) - m, min(y0, py) - m, max(x1, px + pw) + m, max(y1, py + ph) + m
    e = a.largeur / (x1 - x0)
    W, Hh = a.largeur, round((y1 - y0) * e)
    ss = 3
    masque = Image.new("L", (W * ss, Hh * ss), 0); d = ImageDraw.Draw(masque)
    pt = lambda ring: [((x - x0) * e * ss, (y - y0) * e * ss) for x, y in ring.coords]
    for p in polys(g):
        d.polygon(pt(p.exterior), fill=255)
        for h in p.interiors: d.polygon(pt(h), fill=0)
    # Un contre-poinçon peut contenir une autre forme : on la redessine.
    for p in polys(g):
        for h in p.interiors:
            for q in polys(g):
                if q is not p and Polygon(h).contains(q): d.polygon(pt(q.exterior), fill=255)
    masque = masque.resize((W, Hh), Image.LANCZOS)
    logo = Image.new("RGBA", (W, Hh), (255, 255, 255, 0)); logo.putalpha(masque)
    por2 = por.resize((round(pw * e), round(ph * e)), Image.LANCZOS)
    logo.alpha_composite(por2, (round((px - x0) * e), round((py - y0) * e)))

    al = logo.getchannel("A")
    ombre = ImageChops.offset(al, round(1.2 * e), round(1.6 * e)).filter(ImageFilter.GaussianBlur(2.6 * e))
    transp = Image.new("RGBA", logo.size, (0, 0, 0, 0))
    transp.putalpha(ombre.point(lambda v: round(v * a.ombre)))
    transp.alpha_composite(logo)
    if a.opacite < 1:
        transp.putalpha(transp.getchannel("A").point(lambda v: round(v * a.opacite)))
    out = Path(a.sortie); out.mkdir(parents=True, exist_ok=True)
    transp.save(out / f"{a.nom}.png", optimize=True)

    c = a.largeur * 2 // 3
    v = logo.resize((round(c * .86), round(c * .86 * Hh / W)), Image.LANCZOS)
    noir = Image.new("RGBA", (c, c), "black")
    noir.alpha_composite(v, ((c - v.width) // 2, (c - v.height) // 2))
    noir.convert("RGB").save(out / f"{a.nom}-fond-noir.png", optimize=True)

    buf = io.BytesIO(); por.save(buf, "PNG", optimize=True)
    chemin = lambda r: "M" + "L".join(f"{x-x0:.2f} {y-y0:.2f}" for x, y in r.coords[:-1]) + "Z"
    dd = "".join(chemin(r) for p in polys(g) for r in [p.exterior, *p.interiors])
    (out / f"{a.nom}.svg").write_text(
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {x1-x0:.2f} {y1-y0:.2f}">'
        f'<image x="{px-x0:.2f}" y="{py-y0:.2f}" width="{pw:.2f}" height="{ph}" '
        f'href="data:image/png;base64,{base64.b64encode(buf.getvalue()).decode()}"/>'
        f'<path fill="#fff" fill-rule="evenodd" d="{dd}"/></svg>')
    print(*(str(out / (a.nom + s)) for s in (".png", "-fond-noir.png", ".svg")), sep="\n")


if __name__ == "__main__":
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    p.add_argument("--annee", default="2026")
    p.add_argument("--disposition", choices=["empile", "ligne"], default="empile")
    p.add_argument("--ligne1", default="Messe de la")
    p.add_argument("--ligne2", default="Saint-Sylvestre")
    p.add_argument("--ligne3", default="COMMISSION MASS MEDIA")
    p.add_argument("--ligne4", default="Paroisse Saint Pierre Apôtre de Bè-Bassadji")
    p.add_argument("--portrait", default=str(ASSETS / "saint-pierre.png"), help="PNG transparent")
    p.add_argument("--largeur", type=int, default=3000, help="largeur du PNG transparent, en px")
    p.add_argument("--opacite", type=float, default=1, help="0 à 1")
    p.add_argument("--ombre", type=float, default=.55, help="force de l'ombre portée, 0 = aucune")
    p.add_argument("--sortie", default="."); p.add_argument("--nom", default="filigrane")
    a = p.parse_args()
    if not (len(a.annee) == 4 and a.annee.isascii() and a.annee.isdigit()):
        p.error("--annee attend quatre chiffres")
    rendre(a)
