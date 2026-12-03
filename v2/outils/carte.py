#!/usr/bin/env python3
"""Génère assets/carte-fond.svg : fond de carte en points (Europe, Afrique, Moyen-Orient).
À lancer une seule fois (pip install global-land-mask). build.py place ensuite les pays
d'action par-dessus avec la même projection (voir CARTE dans build.py)."""
import pathlib
from global_land_mask import globe

LON0, LON1, LAT0, LAT1, PAS, K = -20, 60, 0, 60, 1.1, 10  # K : pixels par degré
pts = []
lat = LAT1
while lat >= LAT0:
    lon = LON0
    while lon <= LON1:
        if globe.is_land(lat, lon):
            pts.append(f"M{(lon - LON0) * K:.0f} {(LAT1 - lat) * K:.0f}h0")
        lon += PAS
    lat -= PAS
w, h = (LON1 - LON0) * K, (LAT1 - LAT0) * K
svg = (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}">'
       f'<path d="{"".join(pts)}" stroke="#c9bfae" stroke-width="6" stroke-linecap="round"/></svg>\n')
pathlib.Path(__file__).resolve().parent.parent.joinpath("assets/carte-fond.svg").write_text(svg, encoding="utf-8")
print(len(pts), "points")
