# Ajouter les photos et vidéos d'une nouvelle action

Une **action** est une campagne réalisée sur le terrain (un puits inauguré, une distribution de colis, une maraude…).
Chaque action a ses photos et vidéos, un pays, un projet lié, et éventuellement une date.
Le site s'en sert automatiquement à quatre endroits :

| Où | Ce qui s'affiche |
|---|---|
| Accueil, « Ce que vos dons ont déjà permis » | les 6 premières actions avec `"accueil": true` |
| Accueil, « Sur le terrain, en vidéo » | les vidéos marquées `"accueil": true` |
| Accueil, « Là où nous agissons » | un point par pays cité dans les actions |
| Page « Nos actions » (actions.html) | toutes les actions, classées par pays |
| Page du projet lié | la section « Sur le terrain » |

## Rangement des fichiers

- Photos : `assets/terrain/<action>-01.jpg`, `<action>-02.jpg`…
- Vidéos : `assets/videos/<action>-03.mp4` et leur aperçu `<action>-03.jpg`
- Les fiches des actions : `data/site.json`, rubrique `"actions"` (la plus récente en premier)

Les originaux restent sur votre PC. Sur le site, les photos font 1600 px maximum, sans données GPS.
Les vidéos sont réduites à un extrait de 60 secondes maximum, d'environ 3 Mo.

## Marche à suivre

1. Mettez les photos et vidéos de l'action dans un dossier.
2. Lancez la commande (nouvelle action) :
   ```
   python outils\ajouter_medias.py --action puits-togo-2026 --projet puits --titre "Un puits pour l'école de ..." --pays Togo --date 2026-03 "C:\Users\Utilisateur\Desktop\coeur media\puits-togo"
   ```
   Pour compléter une action existante, `--action` suffit, suivi des fichiers.
3. Dans `data/site.json`, remplissez les textes vides :
   - `"resume"` : une ou deux phrases sur l'action ;
   - `"alt"` de chaque photo : ce que montre la photo (lu aux personnes malvoyantes) ;
   - `"legende"` de chaque vidéo ;
   - `"accueil": true` sur les vidéos à montrer sur l'accueil.
   N'écrivez que ce qui est vrai et vérifiable : pas de chiffre sans source.
4. Régénérez le site : `python outils\build.py`
5. Envoyez sur l'hébergement les fichiers listés par la commande, plus les pages HTML,
   `js/data.js` et `data/site.json`.

## Options utiles dans data/site.json

- `"pays"` sur une photo ou vidéo : précise le pays quand l'action en couvre plusieurs.
- `"avantApres": {"avant": "videos/....mp4", "apres": "videos/....mp4"}` sur une action :
  alimente le bloc « Avant, après » de l'accueil.
- `"campagne"` (en bas du fichier) : le bandeau « Campagne en cours » de l'accueil.
  `"actif": false` pour le masquer.
- Nouveau pays sur la carte : ajoutez ses coordonnées dans `PAYS_GPS` (outils/build.py) s'il n'y est pas.

Besoins sur le PC : Python 3, `pip install pillow`, et ffmpeg pour les vidéos (`winget install ffmpeg`).
