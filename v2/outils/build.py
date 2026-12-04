#!/usr/bin/env python3
"""Construit le HTML statique du site (pré-rendu pour les moteurs de recherche et les IA).

Source unique : data/site.json. Lancer après chaque modification :
    python3 outils/build.py
Ce script :
  - génère js/data.js (utilisé par le formulaire de don et le calculateur) ;
  - écrit l'en-tête, le pied de page et les balises <head> (canonical, Open Graph, X, JSON-LD) dans chaque page ;
  - écrit les cartes projets dans index.html et projets.html ;
  - génère une page projet-<id>.html par projet ;
  - génère robots.txt, sitemap.xml, llms.txt.
Pour la mise en ligne définitive : mettre "DEMO": false et "baseUrl" sur le vrai domaine dans data/site.json.
"""
import json, re, html, pathlib, datetime

R = pathlib.Path(__file__).resolve().parent.parent
D = json.loads((R / "data/site.json").read_text(encoding="utf-8"))
C, P = D["config"], D["projets"]
import os
BASE = os.environ.get("CEA_BASE", C["baseUrl"]).rstrip("/") + "/"  # CEA_BASE : adresse du déploiement (ex. one.com)
e = lambda s: html.escape(str(s), quote=True)

def eur(n):
    return f"{n:,.0f}".replace(",", " ") + " €"

# ---------- blocs communs ----------
LIENS = [("projets.html", "Nos projets", "projets"), ("actions.html", "Nos actions", "actions"), ("parrainage.html", "Parrainage", "parrainage"), ("zakat.html", "Zakat", "zakat"),
         ("a-propos.html", "Qui sommes-nous", "apropos"), ("a-propos.html#transparence", "Transparence", "transparence"),
         ("contact.html", "Contact", "contact")]

def entete(page):
    cur = ' aria-current="page"'
    nav = "".join(f'<a href="{h}"{cur if k == page else ""}>{t}</a>' for h, t, k in LIENS)
    return ('<header id="entete" class="entete"><div class="cadre">'
            '<a class="logo" href="index.html" aria-label="Cœur en Action, accueil"><img src="assets/logo.svg" alt="Cœur en Action" width="150" height="50"></a>'
            '<button class="menu-btn" aria-expanded="false" aria-controls="nav">Menu</button>'
            f'<nav class="nav" id="nav" aria-label="Navigation principale">{nav}<a class="btn btn-don" href="don.html">Faire un don</a></nav>'
            '</div></header>')

def pied():
    r = C["reseaux"]
    return ('<footer id="pied" class="pied"><div class="cadre"><div class="pied-grille">'
            '<div><img src="assets/logo-clair.svg" alt="Cœur en Action" width="150" height="50" loading="lazy">'
            "<p>Association humanitaire bruxelloise. De l'aide, du cœur, de l'action, en Belgique et à l'international.</p></div>"
            '<div><h2>Donner</h2><ul><li><a href="don.html">Faire un don</a></li><li><a href="don.html?frequence=mensuel">Don mensuel</a></li>'
            '<li><a href="parrainage.html">Parrainer un orphelin</a></li><li><a href="zakat.html">Calculateur de zakat</a></li><li><a href="don.html?type=sadaqa-jariya">Sadaqa jariya</a></li></ul></div>'
            "<div><h2>L'association</h2><ul><li><a href=\"projets.html\">Nos projets</a></li><li><a href=\"a-propos.html\">Qui sommes-nous</a></li>"
            '<li><a href="a-propos.html#transparence">Transparence</a></li><li><a href="contact.html#benevolat">Devenir bénévole</a></li></ul></div>'
            f'<div><h2>Nous suivre</h2><ul><li><a href="{r["facebook"]}" rel="noopener">Facebook</a></li><li><a href="{r["instagram"]}" rel="noopener">Instagram</a></li>'
            f'<li><a href="{r["tiktok"]}" rel="noopener">TikTok</a></li><li><a href="mailto:{C["email"]}">{C["email"]}</a></li></ul></div>'
            f'</div><small>© {datetime.date.today().year} {e(C["nom"])}{" — BCE " + C["bce"] if C.get("bce") else ""} — {e(C["adresse"])}. '
            f'IBAN {C["iban"]}' + (f' ({C["banque"]}, BIC {C["bic"]})' if C.get("bic") else '') + '. Tous droits réservés. · <a href="a-propos.html#confidentialite">Vie privée</a></small></div></footer>')

PAGE_DEDIEE = {"orphelins": "parrainage.html"}
lien_projet = lambda p: PAGE_DEDIEE.get(p["id"], f'projet-{p["id"]}.html')

def carte(p, titre="h3"):
    pct = min(100, round(p["collecte"] / p["objectif"] * 100)) if C.get("compteurs") and p.get("objectif") else None
    vis = (f'<img src="assets/{p["image"]}" alt="" loading="lazy">' if p.get("image")
           else f'<div class="couverture" style="background:{p["couleur"]}">{e(p["domaine"])}</div>')
    et = (('<span class="etiquette">Urgent</span>' if p["urgence"] else "") +
          ('<span class="etiquette jariya">Sadaqa jariya</span>' if p["jariya"] else "") +
          ('<span class="etiquette">Éligible zakat</span>' if p["zakat"] else ""))
    jauge = (f'<div class="jauge" role="progressbar" aria-label="Collecte" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{pct}"><span data-pct="{pct}"></span></div>'
             f'<div class="chiffres"><span><strong>{eur(p["collecte"])}</strong> sur {eur(p["objectif"])}</span><span>{pct} %</span></div>') if pct is not None else ""
    return (f'<article class="projet" data-domaine="{e(p["domaine"])}" data-urgence="{str(p["urgence"]).lower()}" data-jariya="{str(p["jariya"]).lower()}">'
            f'<div class="projet-visuel">{vis}<div class="etiquettes">{et}</div></div>'
            f'<div class="projet-corps">' + (f'<span class="lieu">{e(p["lieu"])}</span>' if p.get("lieu") else "") +
            f'<{titre}><a href="{lien_projet(p)}">{e(p["titre"])}</a></{titre}><p>{e(p["resume"])}</p>{jauge}'
            f'<div class="projet-actions"><a class="btn btn-don" href="don.html?projet={p["id"]}">Donner</a>'
            f'<a class="btn" href="{lien_projet(p)}">Voir le projet</a></div></div></article>')

def org():
    o = {"@type": "NGO", "@id": BASE + "#asbl", "name": C["nom"], "url": BASE, "logo": BASE + "assets/logo.svg",
         "email": C["email"], "telephone": [t.replace(" ", "") for t in C["tel"]],
         "address": {"@type": "PostalAddress", "streetAddress": "Rue Stroobants 62 bte 86", "postalCode": "1140", "addressLocality": "Evere", "addressCountry": "BE"},
         "areaServed": ["Belgique", "International"], "sameAs": list(C["reseaux"].values())}
    if C.get("bce"): o["taxID"] = "BE" + C["bce"].replace(".", "")
    if C.get("creeLe"): o["foundingDate"] = C["creeLe"]
    return o

def faq_schema(doc):
    qs = []
    for m in re.finditer(r"<details><summary>(.*?)</summary><div>(.*?)</div></details>", doc, re.S):
        q = re.sub("<[^>]+>", "", m.group(1)).strip()
        a = re.sub(r"<span class=\"a-completer\">.*?</span>", "", m.group(2), flags=re.S)
        a = re.sub(r"\s+", " ", re.sub("<[^>]+>", " ", a)).strip()
        if a: qs.append({"@type": "Question", "name": q, "acceptedAnswer": {"@type": "Answer", "text": a}})
    return {"@type": "FAQPage", "mainEntity": qs} if qs else None

def tete(fichier, titre, desc, image="assets/partage.jpg", schemas=()):
    url = BASE + ("" if fichier == "index.html" else fichier)
    graph = [s for s in schemas if s]
    ld = f'<script type="application/ld+json">{json.dumps({"@context": "https://schema.org", "@graph": graph}, ensure_ascii=False)}</script>' if graph else ""
    return (f'<!--TETE-->\n<link rel="canonical" href="{url}">\n'
            + ('<meta name="robots" content="noindex,follow">\n' if C["DEMO"] else "")
            + f'<link rel="apple-touch-icon" href="assets/apple-touch-icon.png">\n'
            f'<meta property="og:type" content="website">\n<meta property="og:site_name" content="{e(C["nom"])}">\n<meta property="og:locale" content="fr_BE">\n'
            f'<meta property="og:url" content="{url}">\n<meta property="og:title" content="{e(titre)}">\n<meta property="og:description" content="{e(desc)}">\n'
            f'<meta property="og:image" content="{BASE + image}">\n<meta property="og:image:width" content="1200">\n<meta property="og:image:height" content="630">\n'
            f'<meta name="twitter:card" content="summary_large_image">\n{ld}\n<!--/TETE-->')

def remplacer(doc, debut, fin, contenu):
    return re.sub(re.escape(debut) + ".*?" + re.escape(fin), lambda m: contenu, doc, flags=re.S)

# ---------- pages existantes ----------
PAGES = {"index.html": "accueil", "projets.html": "projets", "parrainage.html": "parrainage", "don.html": "don", "zakat.html": "zakat",
         "a-propos.html": "apropos", "contact.html": "contact", "actions.html": "actions"}
site_ld = {"@type": "WebSite", "@id": BASE + "#site", "name": C["nom"], "url": BASE, "inLanguage": "fr-BE", "publisher": {"@id": BASE + "#asbl"}}

for f in ("404.html", "merci.html"):
    doc = (R / f).read_text(encoding="utf-8")
    doc = re.sub(r'<base href="[^"]*">', f'<base href="{BASE}">', doc)
    doc = re.sub(r'<header id="entete".*?</header>', lambda m: entete(""), doc, count=1, flags=re.S)
    doc = re.sub(r'<footer id="pied".*?</footer>', lambda m: pied(), doc, count=1, flags=re.S)
    (R / f).write_text(doc, encoding="utf-8")


# ---------- actions de terrain (photos/vidéos) : voir outils/ajouter_medias.py ----------
ACTIONS = D.get("actions", [])
CAMP = D.get("campagne") or {}
# position des pays sur la carte (degrés) ; ajouter ici un nouveau pays d'action si besoin
PAYS_GPS = {"Belgique": (50.8, 4.4), "Maroc": (31.6, -7.0), "Bénin": (9.3, 2.3), "Togo": (8.6, 1.0), "Sénégal": (14.5, -14.5),
            "Mali": (17.6, -4.0), "Niger": (17.6, 8.1), "Burkina Faso": (12.2, -1.6), "Guinée": (10.4, -10.9), "Côte d'Ivoire": (7.5, -5.5),
            "Mauritanie": (20.3, -10.3), "Algérie": (28.0, 2.6), "Tunisie": (34.0, 9.5), "Égypte": (26.8, 30.8), "Palestine": (31.9, 35.2),
            "Syrie": (35.0, 38.5), "Liban": (33.9, 35.9), "Turquie": (39.0, 35.2), "Yémen": (15.6, 48.5), "Soudan": (15.6, 30.2),
            "Tchad": (15.5, 18.7), "Cameroun": (5.7, 12.4), "Nigeria": (9.1, 8.7), "Ghana": (7.9, -1.0), "Somalie": (5.2, 46.2),
            "Bosnie-Herzégovine": (43.9, 17.7), "Libye": (26.3, 17.2)}
ETIQUETTE_A_GAUCHE = {"Togo", "Ghana", "Côte d'Ivoire", "Liban", "Guinée"}  # évite les chevauchements entre pays voisins
CARTE = {"lon0": -20, "lat1": 60, "k": 10, "w": 800, "h": 600}
def projet_de(a): return next((p for p in P if p["id"] == a["projet"]), None)
def lieu_action(a): return ", ".join(a.get("pays") or []) or (projet_de(a) or {}).get("lieu", "")
def mois(a):
    if not a.get("date"): return ""
    an, mo = a["date"].split("-")[:2]
    return ["janvier", "février", "mars", "avril", "mai", "juin", "juillet", "août", "septembre", "octobre", "novembre", "décembre"][int(mo) - 1] + " " + an
def alt_de(m, a): return m.get("alt") or f'{a["titre"]} ({lieu_action(a)})'.replace(" ()", "")
def media_html(m, a):
    if m["type"] == "photo":
        return f'<figure><img src="assets/{m["src"]}" alt="{e(alt_de(m, a))}" loading="lazy"></figure>'
    leg = m.get("legende") or a["titre"]
    return (f'<figure><video controls preload="none" playsinline poster="assets/{m["apercu"]}" src="assets/{m["src"]}" aria-label="{e(leg)}"></video>'
            f'<figcaption>{e(leg)}</figcaption></figure>')
def visuel_action(a):
    m = next((m for m in a["medias"] if m["type"] == "photo"), None) or next((m for m in a["medias"]), None)
    if not m: return ""
    src = m["src"] if m["type"] == "photo" else m["apercu"]
    return f'<img src="assets/{src}" alt="" loading="lazy">'
def galerie_action(a, niveau="h2"):
    date = f' · {mois(a)}' if a.get("date") else ""
    p = projet_de(a)
    lien = f'<p><a class="lien" href="{lien_projet(p)}">Soutenir le projet « {e(p["titre"])} »</a></p>' if p else ""
    return (f'<section class="action" id="{a["id"]}" aria-labelledby="t-{a["id"]}"><{niveau} id="t-{a["id"]}">{e(a["titre"])}</{niveau}>'
            f'<p class="lieu">{e(lieu_action(a))}{date}</p>' + (f'<p>{e(a["resume"])}</p>' if a.get("resume") else "")
            + f'<div class="galerie">{"".join(media_html(m, a) for m in a["medias"])}</div>{lien}</section>')
def bloc_realisations():
    acts = [a for a in ACTIONS if a.get("accueil") and a["medias"]][:6]
    if not acts: return ""
    cartes = "".join(f'<a class="realisation" href="actions.html#{a["id"]}"><span class="realisation-visuel">{visuel_action(a)}</span>'
                     f'<span class="realisation-lieu">{e(lieu_action(a))}</span><strong>{e(a["titre"])}</strong></a>' for a in acts)
    return ('\n  <section class="bloc cadre" aria-labelledby="titre-realisations"><div class="tete-bloc">'
            '<h2 id="titre-realisations">Ce que vos dons ont déjà permis</h2>'
            '<p>Chaque action est filmée et photographiée par nos bénévoles, sur place.</p></div>'
            f'<div class="realisations">{cartes}</div><p style="margin-top:2rem"><a class="btn" href="actions.html">Voir toutes nos actions</a></p></section>\n  ')
def bloc_avant_apres():
    a = next((a for a in ACTIONS if a.get("avantApres")), None)
    if not a: return ""
    av = next(m for m in a["medias"] if m["src"] == a["avantApres"]["avant"])
    ap = next(m for m in a["medias"] if m["src"] == a["avantApres"]["apres"])
    p = projet_de(a)
    return ('\n  <section class="bloc fond-sable" aria-labelledby="titre-avant-apres"><div class="cadre">'
            '<div class="tete-bloc"><h2 id="titre-avant-apres">Avant, après</h2>'
            f'<p>{e(lieu_action(a))} : ce que change un puits.</p></div><div class="avant-apres">'
            f'<div><span class="etiquette">Avant</span>{media_html(av, a)}</div><div><span class="etiquette etiquette-apres">Après</span>{media_html(ap, a)}</div></div>'
            + (f'<p style="margin-top:1.6rem"><a class="btn btn-don" href="{lien_projet(p)}">Financer un puits</a></p>' if p else "")
            + '</div></section>\n  ')
def bloc_carte():
    pays = []
    for a in ACTIONS:
        for x in a.get("pays") or []:
            if x in PAYS_GPS and x not in pays: pays.append(x)
    if not pays: return ""
    k, l0, la1 = CARTE["k"], CARTE["lon0"], CARTE["lat1"]
    xy = lambda x: ((PAYS_GPS[x][1] - l0) * k, (la1 - PAYS_GPS[x][0]) * k)
    def liaison(x, i):  # arc en pointillés depuis la Belgique (siège de l'ASBL), dévoilé par un masque animé
        (x0, y0), (x1, y1) = xy("Belgique"), xy(x)
        mx, my, dx, dy = (x0 + x1) / 2, (y0 + y1) / 2, x1 - x0, y1 - y0
        cx, cy = mx - dy * 0.25, my + dx * 0.25
        d = f"M{x0:.0f} {y0:.0f} Q{cx:.0f} {cy:.0f} {x1:.0f} {y1:.0f}"
        return (f'<mask id="trace-{i}" maskUnits="userSpaceOnUse" x="0" y="0" width="{CARTE["w"]}" height="{CARTE["h"]}">'
                f'<path class="trace" pathLength="1" d="{d}"/></mask><path class="liaison" mask="url(#trace-{i})" d="{d}"/>')
    dist = lambda x: (PAYS_GPS[x][0] - PAYS_GPS["Belgique"][0]) ** 2 + (PAYS_GPS[x][1] - PAYS_GPS["Belgique"][1]) ** 2
    loin = sorted((x for x in pays if x != "Belgique"), key=dist)
    liaisons = "".join(f'<g class="liaison-pays" data-pays="{e(x)}">{liaison(x, i)}</g>' for i, x in enumerate(loin)) if "Belgique" in pays else ""
    points = liaisons + "".join(f'<g class="point-pays" data-pays="{e(x)}"><circle cx="{(PAYS_GPS[x][1]-l0)*k:.0f}" cy="{(la1-PAYS_GPS[x][0])*k:.0f}" r="13"/>'
                     f'<text x="{(PAYS_GPS[x][1]-l0)*k + (-20 if x in ETIQUETTE_A_GAUCHE else 20):.0f}" y="{(la1-PAYS_GPS[x][0])*k+9:.0f}"'
                     f'{' text-anchor="end"' if x in ETIQUETTE_A_GAUCHE else ""}>{e(x)}</text></g>' for x in pays)
    return ('\n  <section class="bloc cadre" aria-labelledby="titre-carte"><div class="deux-col" style="align-items:center">'
            f'<div><h2 id="titre-carte">Là où nous agissons</h2><p>{e(", ".join(pays[:-1]) + " et " + pays[-1] if len(pays) > 1 else pays[0])}. '
            'Chaque pays a été visité par nos bénévoles.</p><p><a class="btn" href="actions.html">Voir nos actions par pays</a></p></div>'
            f'<svg class="carte" viewBox="0 0 {CARTE["w"]} {CARTE["h"]}" role="img" aria-label="Carte des pays où agit Cœur en Action : {e(", ".join(pays))}">'
            f'<image href="assets/carte-fond.svg" width="{CARTE["w"]}" height="{CARTE["h"]}"/>{points}</svg></div></section>\n  ')
def bloc_campagne():
    if not CAMP.get("actif"): return ""
    p = next((p for p in P if p["id"] == CAMP.get("projet")), None)
    if not p: return ""
    return ('\n  <section class="campagne" aria-labelledby="titre-campagne"><div class="cadre campagne-grille">'
            f'<div><span class="lieu">Campagne en cours</span><h2 id="titre-campagne">{e(CAMP["titre"])}</h2><p>{e(CAMP["texte"])}</p></div>'
            f'<p><a class="btn btn-don" href="{lien_projet(p)}">Je donne pour cette campagne</a>'
            + (f' <a class="btn" href="actions.html#{CAMP["action"]}">Voir sur le terrain</a>' if CAMP.get("action") else "")
            + '</p></div></section>\n  ')
def rail_videos():
    vids = [(m, a) for a in ACTIONS for m in a["medias"] if m["type"] == "video" and m.get("accueil")]
    if not vids: return ""
    n = len(vids)
    rail = "".join(
        f'<button type="button" class="video" data-video="assets/{m["src"]}" aria-label="Lire la vidéo {k+1} sur {n} : {e(m.get("legende") or a["titre"])}, {m["duree"]//60} min {m["duree"]%60:02d} s">'
        f'<img src="assets/{m["apercu"]}" alt="" loading="lazy" width="300" height="533"><span class="video-play" aria-hidden="true"></span>'
        f'<span class="video-legende">{e(m.get("pays") or " / ".join(a.get("pays") or []) or lieu_action(a))} · {m["duree"]//60}:{m["duree"]%60:02d}</span></button>'
        for k, (m, a) in enumerate(vids))
    return ('\n  <section class="bloc fond-noir" aria-labelledby="titre-videos">\n    <div class="cadre">\n      <div class="tete-bloc">\n'
            '        <div><h2 id="titre-videos">Sur le terrain, en vidéo</h2><p class="discret" style="margin-top:.6rem">Nos campagnes, filmées par nos bénévoles.</p></div>\n'
            '        <div class="fleches"><button type="button" data-rail="-1" aria-label="Vidéos précédentes">‹</button><button type="button" data-rail="1" aria-label="Vidéos suivantes">›</button></div>\n'
            f'      </div>\n      <div class="rail" id="rail" tabindex="0" aria-label="Vidéos des campagnes, faites défiler horizontalement">{rail}</div>\n    </div>\n  </section>\n  ')
import unicodedata
def slug(x): return re.sub(r"[^a-z]+", "-", unicodedata.normalize("NFKD", x).encode("ascii", "ignore").decode().lower()).strip("-")
def zone(doc, nom, contenu): return remplacer(doc, f"<!--{nom}-->", f"<!--/{nom}-->", f"<!--{nom}-->{contenu}<!--/{nom}-->")

# ---------- infos à fournir par l'association (rubrique "infos" de site.json) ----------
# Champ vide ("" ou null) = rien n'est affiché sur le site. Remplir le champ puis relancer ce script.
INFOS = D.get("infos") or {}
def info(k):
    v = INFOS.get(k)
    return v.strip() if isinstance(v, str) else v
def lien_ext(url, texte): return f'<a href="{e(url)}" rel="noopener">{texte}</a>'
def zones_infos(doc, f):
    if f == "a-propos.html":
        liens = [lien_ext(info(k), t) for k, t in (("comptesLien", "Consulter nos comptes"), ("rapportActiviteLien", "Lire notre rapport d'activité")) if info(k)]
        doc = zone(doc, "COMPTES", (" " + " · ".join(liens)) if liens else "")
        part = info("partDonsTerrain")
        doc = zone(doc, "PART-TERRAIN", (f'<li><strong>Part des dons sur le terrain</strong><p><strong>{e(part)} %</strong> des dons vont directement sur le terrain'
                                         + (f' ({e(info("partDonsTerrainSource"))})' if info("partDonsTerrainSource") else "") + ".</p></li>") if part not in (None, "") else "")
        gouv = info("gouvernance")
        doc = zone(doc, "GOUVERNANCE", f'<li><strong>Gouvernance</strong><p>{e(gouv)}</p></li>' if gouv else "")
    if f == "parrainage.html":
        for nom, k in (("PRISE-EN-CHARGE", "parrainagePriseEnCharge"), ("NOUVELLES", "parrainageNouvelles"), ("ZAKAT-PARRAINAGE", "parrainageZakat")):
            doc = zone(doc, nom, (" " + e(info(k))) if info(k) else "")
    return doc

for f, page in PAGES.items():
    doc = zones_infos((R / f).read_text(encoding="utf-8"), f)
    # nettoyage des anciennes balises écrites à la main
    doc = re.sub(r'\s*<meta (property="og:[^"]+"|name="robots"|name="twitter:[^"]+")[^>]*>', "", doc)
    doc = re.sub(r'\s*<script type="application/ld\+json">.*?</script>', "", doc, flags=re.S)
    titre = re.search(r"<title>(.*?)</title>", doc).group(1)
    desc = html.unescape(re.search(r'<meta name="description" content="(.*?)">', doc).group(1))
    schemas = [org(), site_ld] if f == "index.html" else [{"@id": BASE + "#asbl", "@type": "NGO", "name": C["nom"]}]
    if f in ("a-propos.html", "zakat.html", "parrainage.html"): schemas.append(faq_schema(doc))
    bloc = tete(f, titre, desc, schemas=schemas)
    doc = remplacer(doc, "<!--TETE-->", "<!--/TETE-->", bloc) if "<!--TETE-->" in doc else doc.replace('<link rel="stylesheet"', bloc + '\n<link rel="stylesheet"', 1)
    doc = re.sub(r'<header id="entete".*?</header>', lambda m: entete(page), doc, count=1, flags=re.S)
    doc = re.sub(r'<footer id="pied".*?</footer>', lambda m: pied(), doc, count=1, flags=re.S)
    if f == "index.html":
        cartes = "".join(carte(next(p for p in P if p["id"] == i)) for i in ["colis", "sans-abris", "puits"])
        doc = re.sub(r'(<div class="grille-projets" id="projets-accueil">).*?(</div>\s*<p style="margin-top:2rem">)', lambda m: m.group(1) + cartes + m.group(2), doc, flags=re.S)
    if f == "index.html":
        doc = zone(doc, "VIDEOS", rail_videos())
        doc = zone(doc, "REALISATIONS", bloc_realisations())
        doc = zone(doc, "AVANT-APRES", bloc_avant_apres())
        doc = zone(doc, "CARTE", bloc_carte())
        doc = zone(doc, "CAMPAGNE", bloc_campagne())
    if f == "actions.html":
        pays = sorted({x for a in ACTIONS for x in (a.get("pays") or [])})
        filtres = "".join(f'<li><a href="#pays-{slug(x)}">{e(x)}</a></li>' for x in pays)
        corps = (f'<ul class="filtres-pays" aria-label="Aller à un pays">{filtres}</ul>' if pays else "")
        for x in pays + [""]:
            acts = [a for a in ACTIONS if x in (a.get("pays") or [])] if x else [a for a in ACTIONS if not a.get("pays")]
            if not acts: continue
            titre_p = e(x) if x else "Autres actions"
            ancre = slug(x) if x else "autres"
            corps += f'<h2 class="titre-pays" id="pays-{ancre}">{titre_p}</h2>' + "".join(galerie_action(a, "h3") for a in acts)
        doc = zone(doc, "JOURNAL", corps)
    if f == "parrainage.html":
        m, fam = C.get("parrainageMensuel"), C.get("parrainageFamille")
        doc = remplacer(doc, "<!--FAMILLE-->", "<!--/FAMILLE-->", "<!--FAMILLE-->" + (f"Pour une famille entière : <strong>{fam} € par mois</strong>." if fam else "") + "<!--/FAMILLE-->")
        lien = "don.html?type=parrainage&amp;projet=orphelins&amp;frequence=mensuel"
        boutons = f'<a class="btn btn-don" href="{lien}' + (f'&amp;montant={m}">Parrainer un orphelin ({m} €/mois)</a>' if m else '">Parrainer un orphelin</a>')
        if fam: boutons += f'<a class="btn btn-don" href="{lien}&amp;montant={fam}">Parrainer une famille ({fam} €/mois)</a>'
        doc = remplacer(doc, "<!--BOUTONS-PARRAINAGE-->", "<!--/BOUTONS-PARRAINAGE-->", "<!--BOUTONS-PARRAINAGE-->" + boutons + "<!--/BOUTONS-PARRAINAGE-->")
    if f == "projets.html":
        doc = re.sub(r'(<div class="grille-projets" id="liste" aria-live="polite">).*?(</div>\s*</main>)', lambda m: m.group(1) + "".join(carte(p, "h2") for p in P) + m.group(2), doc, flags=re.S)
    (R / f).write_text(doc, encoding="utf-8")

# ---------- pages projet ----------
modele = (R / "outils/modele-projet.html").read_text(encoding="utf-8")
for p in P:
    if p["id"] in PAGE_DEDIEE: continue
    pct = min(100, round(p["collecte"] / p["objectif"] * 100)) if C.get("compteurs") and p.get("objectif") else None
    vis = (f'<img src="assets/{p["image"]}" alt="{e(p.get("alt") or "Action de terrain de Cœur en Action : " + p["domaine"].lower())}">' if p.get("image")
           else f'<div class="couverture" style="background:{p["couleur"]};font-size:clamp(3rem,9vw,6rem)">{e(p["domaine"])}</div>')
    jauge = (f'<div class="jauge" role="progressbar" aria-label="Collecte" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{pct}"><span data-pct="{pct}"></span></div>'
             f'<div class="chiffres" style="margin-top:.5rem"><span><strong>{eur(p["collecte"])}</strong> sur {eur(p["objectif"])}</span><span>{p["donateurs"]} donateurs</span></div>') if pct is not None else ""
    vals = sorted(set([p["impacts"][0][0], p["impacts"][1][0], p["impacts"][1][0] * 2, p["impacts"][2][0]]))
    montants = "".join(f'<label><input type="radio" name="montant" value="{v}"{" checked" if v == p["impacts"][1][0] else ""}>{v} €</label>' for v in vals)
    titre = f'{p["titre"]} | Cœur en Action'
    if len(titre) > 60: titre = p["titre"]
    desc = f'{p["resume"]}{" Lieu : " + p["lieu"] + "." if p.get("lieu") else ""} Soutenez ce projet par Bancontact, carte ou virement.'[:160]
    fil = {"@type": "BreadcrumbList", "itemListElement": [
        {"@type": "ListItem", "position": 1, "name": "Nos projets", "item": BASE + "projets.html"},
        {"@type": "ListItem", "position": 2, "name": p["titre"], "item": BASE + f'projet-{p["id"]}.html'}]}
    acts = [a for a in ACTIONS if a["projet"] == p["id"] and a["medias"]]
    galerie = (f'<h2 style="font-size:2.2rem;margin:2rem 0 1rem">Sur le terrain</h2>' + "".join(galerie_action(a, "h3").replace(f'<p><a class="lien" href="{lien_projet(p)}">Soutenir le projet « {e(p["titre"])} »</a></p>', "") for a in acts)
               if acts else "")
    doc = (modele.replace("{{TITRE_PAGE}}", e(titre)).replace("{{GALERIE}}", galerie).replace("Photos et vidéos de la réalisation seront publiées ici dès que le projet est terminé. Les donateurs les reçoivent par e-mail. " if acts else "\0", "").replace("{{DESC}}", e(desc))
           .replace("{{TETE}}", tete(f'projet-{p["id"]}.html', titre, desc, schemas=[{"@id": BASE + "#asbl", "@type": "NGO", "name": C["nom"]}, fil]))
           .replace("{{ENTETE}}", entete("projets")).replace("{{PIED}}", pied())
           .replace("{{ID}}", p["id"]).replace("{{TITRE}}", e(p["titre"])).replace('<span class="lieu">{{LIEU}}</span>', f'<span class="lieu">{e(p["lieu"])}</span>' if p.get("lieu") else "")
           .replace("{{VISUEL}}", vis).replace("{{TEXTE}}", "".join(f"<p>{e(t)}</p>" for t in p["texte"]))
           .replace("{{IMPACTS}}", "".join(f'<li><strong>{a} €</strong><span>{e(b)}</span></li>' for a, b in p["impacts"]))
           .replace("{{JAUGE}}", jauge).replace("{{MONTANTS}}", montants)
           .replace("{{MAJ}}", datetime.date.fromisoformat(C["majLe"]).strftime("%d/%m/%Y")))
    (R / f'projet-{p["id"]}.html').write_text(doc, encoding="utf-8")

# ---------- données pour le navigateur ----------
(R / "js/data.js").write_text("/* Fichier généré par outils/build.py depuis data/site.json : ne pas modifier à la main. */\nwindow.CEA = "
                              + json.dumps(D, ensure_ascii=False, indent=1) + ";\n", encoding="utf-8")

# ---------- robots, sitemap, llms ----------
urls = [""] + [f for f in PAGES if f != "index.html"] + [f'projet-{p["id"]}.html' for p in P if p["id"] not in PAGE_DEDIEE]
(R / "sitemap.xml").write_text('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n'
                               + "".join(f"  <url><loc>{BASE + u}</loc><lastmod>{C['majLe']}</lastmod></url>\n" for u in urls) + "</urlset>\n", encoding="utf-8")
(R / "robots.txt").write_text(("# Version de démonstration : les pages portent une balise noindex tant que DEMO = true\n" if C["DEMO"] else "")
                              + ("# Moteurs de recherche et assistants IA (ChatGPT, Perplexity, Claude, Google, Bing) : bienvenus\nUser-agent: *\nAllow: /\n")
                              + f"\nSitemap: {BASE}sitemap.xml\n", encoding="utf-8")
(R / "llms.txt").write_text(f"# {C['nom']}\n\n> Association humanitaire bruxelloise (ASBL) : eau potable, colis alimentaires, écoles, soins et aide aux sans-abris, "
                            "en Belgique et à l'international. Dons en ligne (Bancontact, carte, virement, ordre permanent), zakat, sadaqa et sadaqa jariya.\n\n"
                            "## Pages principales\n\n"
                            + "".join(f"- [{t}]({BASE}{h}): {d}\n" for h, t, d in [
                                ("projets.html", "Nos projets", "tous les projets en cours"),
                                ("don.html", "Faire un don", "don unique ou mensuel, zakat, sadaqa, sadaqa jariya"),
                                ("parrainage.html", "Parrainer un orphelin", "kafala : don mensuel pour la nourriture, la scolarité et les soins d'un enfant orphelin"),
                                ("zakat.html", "Calculateur de zakat", "calcul de la zakat al-maal (nisab, 2,5 %) et zakat al-fitr"),
                                ("a-propos.html", "Qui sommes-nous", "fondateurs, transparence, questions fréquentes"),
                                ("contact.html", "Contact", "téléphone, e-mail, adresse, bénévolat")])
                            + "\n## Projets\n\n" + "".join(f"- [{p['titre']}]({BASE}{lien_projet(p)}): {p['resume']}\n" for p in P), encoding="utf-8")
# ---------- en-têtes de sécurité (appliqués par Vercel) ----------
import hashlib, base64
hashes = set()
for page in R.glob("*.html"):
    for m in re.finditer(r"<script(?![^>]*\bsrc=)(?![^>]*application/ld\+json)[^>]*>(.*?)</script>", page.read_text(encoding="utf-8"), re.S):
        hashes.add("'sha256-" + base64.b64encode(hashlib.sha256(m.group(1).encode("utf-8")).digest()).decode() + "'")
csp = ("default-src 'self'; script-src 'self' " + " ".join(sorted(hashes)) + "; style-src 'self' 'unsafe-inline'; "
       "img-src 'self' data:; font-src 'self'; " + "frame-src https://player.vimeo.com; " + "connect-src 'self'; "
       "form-action 'self' mailto:; base-uri 'self' " + BASE.split('/')[0] + '//' + BASE.split('/')[2] + "; object-src 'none'; frame-ancestors 'none'; upgrade-insecure-requests")
entetes = [{"key": "Content-Security-Policy", "value": csp},
           {"key": "Strict-Transport-Security", "value": "max-age=63072000; includeSubDomains; preload"},
           {"key": "X-Content-Type-Options", "value": "nosniff"},
           {"key": "Referrer-Policy", "value": "strict-origin-when-cross-origin"},
           {"key": "Permissions-Policy", "value": "camera=(), microphone=(), geolocation=(), payment=()"},
           {"key": "X-Frame-Options", "value": "DENY"}]
chemin = "/" + BASE.split("/", 3)[3] if BASE.count("/") > 3 else "/"
lignes = "\n".join(f'  Header always set {h["key"]} "{h["value"]}"' for h in entetes)
(R / ".htaccess").write_text(f"""# Généré par outils/build.py — hébergement Apache (one.com)
ErrorDocument 404 {chemin}404.html
Options -Indexes
<IfModule mod_headers.c>
{lignes}
</IfModule>
<IfModule mod_rewrite.c>
  RewriteEngine On
  RewriteCond %{{HTTPS}} off
  RewriteRule ^ https://%{{HTTP_HOST}}%{{REQUEST_URI}} [L,R=301]
  # Adresse unique : www renvoie vers l'adresse sans www (sinon l'API de paiement refuse l'origine)
  RewriteCond %{{HTTP_HOST}} ^www\\.(.+)$ [NC]
  RewriteRule ^ https://%1%{{REQUEST_URI}} [L,R=301]
  # Dossiers internes : jamais servis
  RewriteRule ^(outils|prive)(/|$) - [F,L]
  RewriteRule ^api/commun\\.php$ - [F,L]
</IfModule>
<FilesMatch "\\.(py|md)$">
  Require all denied
</FilesMatch>
# Pages, styles et scripts : le navigateur redemande toujours s'ils ont changé (sinon il garde une ancienne version)
<IfModule mod_headers.c>
  <FilesMatch "\\.(html|css|js|json)$">
    Header set Cache-Control "no-cache"
  </FilesMatch>
</IfModule>
""", encoding="utf-8")

print("Construit :", len(PAGES), "pages,", len(P), "pages projet, sitemap", len(urls), "URL, DEMO =", C["DEMO"])
