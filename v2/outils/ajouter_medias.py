#!/usr/bin/env python3
"""Ajoute les photos et vidéos d'une action de terrain au site Cœur en Action.

Une « action » = une campagne réalisée (ex. « hiver-maroc-2025 »). Ses médias sont
rangés dans assets/terrain/ (photos) et assets/videos/ (vidéos + aperçus), avec le
nom de l'action en préfixe : hiver-maroc-2025-01.jpg, hiver-maroc-2025-02.mp4…
L'action est ajoutée (ou complétée) dans data/site.json, rubrique "actions".

Exemples
  Nouvelle action :
    python outils/ajouter_medias.py --action hiver-maroc-2026 --projet colis \
        --titre "Colis d'hiver dans l'Atlas" --pays Maroc --date 2026-01 \
        "C:/Users/.../Bureau/coeur media/hiver/"
  Compléter une action existante :
    python outils/ajouter_medias.py --action hiver-maroc-2026 photo1.jpg video2.mp4

Ensuite : compléter les textes "alt"/"legende" dans data/site.json si besoin,
lancer outils/build.py, puis envoyer les fichiers listés à la fin.

Besoins : Python 3.9+, Pillow (pip install pillow) pour les photos,
ffmpeg dans le PATH pour les vidéos (winget install ffmpeg).
"""
import argparse, json, pathlib, re, shutil, subprocess, sys

R = pathlib.Path(__file__).resolve().parent.parent
PHOTO_EXT = {".jpg", ".jpeg", ".png", ".webp", ".heic"}
VIDEO_EXT = {".mp4", ".mov", ".m4v", ".3gp", ".webm"}
VIDEO_MAX_S = 60        # extrait conservé (les originaux restent sur votre PC)
VIDEO_CIBLE_MO = 3.3    # sous la limite d'envoi du gestionnaire de fichiers


def photo(src, dest):
    from PIL import Image, ImageOps
    with Image.open(src) as im:
        im = ImageOps.exif_transpose(im).convert("RGB")   # redresse, retire GPS et métadonnées
        im.thumbnail((1600, 1600))
        im.save(dest, "JPEG", quality=80, optimize=True, progressive=True)


def video(src, dest, apercu):
    if not shutil.which("ffmpeg"):
        sys.exit("ffmpeg introuvable : installez-le (winget install ffmpeg) puis relancez.")
    sortie = subprocess.run(["ffprobe", "-v", "error", "-show_entries", "format=duration", "-of", "csv=p=0", str(src)],
                            capture_output=True, text=True).stdout.strip()
    duree = min(float(sortie or VIDEO_MAX_S), VIDEO_MAX_S)
    kbps = max(250, min(1100, int(VIDEO_CIBLE_MO * 8192 / duree - 72)))
    subprocess.run(["ffmpeg", "-v", "error", "-y", "-i", str(src), "-t", f"{duree:.2f}", "-map_metadata", "-1",
                    "-vf", "scale='min(854,iw)':-2", "-c:v", "libx264", "-preset", "veryfast", "-b:v", f"{kbps}k",
                    "-maxrate", f"{int(kbps * 1.3)}k", "-bufsize", f"{kbps * 2}k", "-pix_fmt", "yuv420p",
                    "-c:a", "aac", "-b:a", "64k", "-ac", "1", "-movflags", "+faststart", str(dest)], check=True)
    subprocess.run(["ffmpeg", "-v", "error", "-y", "-ss", f"{min(3, duree / 3):.1f}", "-i", str(src), "-frames:v", "1",
                    "-vf", "scale=480:-2", "-q:v", "5", str(apercu)], check=True)
    return round(duree)


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--action", required=True, help="identifiant court, minuscules et tirets (ex. puits-togo-2026)")
    ap.add_argument("--projet", help="projet lié : puits, colis, ecole, sante, sans-abris, orphelins, general")
    ap.add_argument("--titre"); ap.add_argument("--resume", default="")
    ap.add_argument("--pays", action="append", default=[], help="répétable : --pays Bénin --pays Togo")
    ap.add_argument("--date", help="AAAA-MM (facultatif)")
    ap.add_argument("fichiers", nargs="+", help="fichiers ou dossiers")
    a = ap.parse_args()

    if not re.fullmatch(r"[a-z0-9]+(-[a-z0-9]+)*", a.action):
        sys.exit("--action : minuscules, chiffres et tirets uniquement.")
    chemin = R / "data/site.json"
    D = json.loads(chemin.read_text(encoding="utf-8"))
    actions = D.setdefault("actions", [])
    act = next((x for x in actions if x["id"] == a.action), None)
    if act is None:
        projets = {p["id"] for p in D["projets"]}
        if not a.titre or a.projet not in projets:
            sys.exit(f"Nouvelle action : --titre et --projet sont obligatoires (projets : {', '.join(sorted(projets))}).")
        act = {"id": a.action, "titre": a.titre, "projet": a.projet, "pays": a.pays, "date": a.date,
               "resume": a.resume, "accueil": True, "medias": []}
        actions.insert(0, act)   # la plus récente en premier
    else:
        for k in ("titre", "projet", "date"):
            if getattr(a, k): act[k] = getattr(a, k)
        if a.pays: act["pays"] = a.pays

    entrees = []
    for f in a.fichiers:
        p = pathlib.Path(f)
        entrees += sorted(x for x in p.iterdir() if x.is_file()) if p.is_dir() else [p]
    n = len(act["medias"])
    envoyer = {"assets/terrain": [], "assets/videos": []}
    for src in entrees:
        ext = src.suffix.lower()
        if ext not in PHOTO_EXT | VIDEO_EXT:
            print("ignoré :", src.name); continue
        n += 1
        nom = f"{a.action}-{n:02d}"
        if ext in PHOTO_EXT:
            photo(src, R / "assets/terrain" / f"{nom}.jpg")
            act["medias"].append({"type": "photo", "src": f"terrain/{nom}.jpg", "alt": ""})
            envoyer["assets/terrain"].append(f"{nom}.jpg")
        else:
            d = video(src, R / "assets/videos" / f"{nom}.mp4", R / "assets/videos" / f"{nom}.jpg")
            act["medias"].append({"type": "video", "src": f"videos/{nom}.mp4", "apercu": f"videos/{nom}.jpg",
                                  "legende": "", "duree": d, "accueil": False})
            envoyer["assets/videos"] += [f"{nom}.mp4", f"{nom}.jpg"]
        print("ok :", src.name, "->", nom)

    chemin.write_text(json.dumps(D, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print("\nÀ compléter dans data/site.json : les textes \"alt\" (photos) et \"legende\" (vidéos) vides.")
    print("Puis : python outils/build.py\nFichiers à envoyer sur l'hébergement :")
    for dossier, noms in envoyer.items():
        for x in noms: print(f"  {dossier}/{x}")
    print("  + index.html, actions.html, projets.html, projet-*.html, js/data.js, data/site.json")


if __name__ == "__main__":
    main()
