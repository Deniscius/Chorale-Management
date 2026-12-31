#!/usr/bin/env python3
"""Détoure une illustration posée sur fond noir -> PNG transparent agrandi.

detourer_portrait.py source.jpg sortie.png --zone x0,y0,x1,y1 [--graine x,y ...]
--graine : point d'une zone noire enfermée (ex. l'intérieur de l'auréole) à vider aussi.
Coordonnées en pixels de l'image source.
"""
import argparse
import numpy as np
from PIL import Image, ImageDraw, ImageFilter

p = argparse.ArgumentParser()
p.add_argument("source"); p.add_argument("sortie")
p.add_argument("--zone", required=True)
p.add_argument("--graine", action="append", default=[])
p.add_argument("--echelle", type=int, default=4)
p.add_argument("--seuil", type=int, default=15, help="luminosité max considérée comme fond")
a = p.parse_args()

x0, y0, x1, y1 = map(int, a.zone.split(","))
k = a.echelle
im = Image.open(a.source).convert("RGB").crop((x0, y0, x1, y1))
im = im.resize((im.width * k, im.height * k), Image.LANCZOS)
rgb = np.asarray(im).astype(float)
lum = rgb.max(axis=2)
m = Image.fromarray(np.where(lum < a.seuil, 0, 255).astype("uint8"))
# Bordure ajoutée en haut et sur les côtés : le fond extérieur forme une seule zone.
# Pas en bas : cadrer --zone au ras du buste évite de vider ses plis sombres.
g = Image.new("L", (m.width + 2, m.height + 1), 0); g.paste(m, (1, 1))
ImageDraw.floodfill(g, (0, 0), 128)
for s in a.graine:
    sx, sy = map(int, s.split(","))
    pt = ((sx - x0) * k + 1, (sy - y0) * k + 1)
    if g.getpixel(pt) == 0:
        ImageDraw.floodfill(g, pt, 128)
fond = Image.fromarray(((np.asarray(g) == 128) * 255).astype("uint8")).crop((1, 1, m.width + 1, m.height + 1))
bord = np.asarray(fond.filter(ImageFilter.MaxFilter(2 * k + 1))) > 0
fond = np.asarray(fond) > 0
# Au contact du fond, le noir mélangé aux contours est converti en transparence.
alpha = np.ones_like(lum)
alpha[bord] = np.clip((lum[bord] - 8) / 40, 0, 1)
alpha[fond] = 0
coul = np.clip(rgb / np.maximum(alpha, .15)[..., None], 0, 255)
coul = np.where(bord[..., None], coul, rgb)
Image.fromarray(np.dstack([coul, alpha * 255]).astype("uint8"), "RGBA").save(a.sortie, optimize=True)
