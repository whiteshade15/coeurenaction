<?php
/* api/desinscription.php?d=<jeton> — désinscription des nouvelles par e-mail.
   GET : page avec un bouton de confirmation (les antivirus de messagerie qui ouvrent les liens ne désinscrivent personne).
   POST : désinscription immédiate (bouton de la page, ou bouton « Se désabonner » de Gmail/Outlook via List-Unsubscribe-Post). */
declare(strict_types=1);
require __DIR__ . '/commun.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$jeton = is_string($_GET['d'] ?? null) ? $_GET['d'] : '';
$valide = (bool) preg_match('/^[0-9a-f]{32}$/', $jeton);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fait = $valide && cea_abonne_retirer($jeton);
    $titre = 'Désinscription confirmée';
    $texte = $fait || $valide ? 'Vous ne recevrez plus de nouvelles par e-mail. Votre adresse a été effacée de notre liste.' : 'Ce lien n\'est pas valide.';
    $bouton = '';
} else {
    $titre = 'Ne plus recevoir de nouvelles';
    $texte = $valide ? 'Confirmez pour ne plus recevoir nos nouvelles du terrain par e-mail. Votre adresse sera effacée de notre liste.' : 'Ce lien n\'est pas valide.';
    $bouton = $valide ? '<form method="post"><button class="btn">Me désinscrire</button></form>' : '';
}
$e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
echo '<!DOCTYPE html><html lang="fr-BE"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<meta name="robots" content="noindex"><title>' . $e($titre) . ' — Cœur en Action ASBL</title>'
    . '<link rel="icon" href="../assets/favicon.png"><link rel="stylesheet" href="../css/style.css"></head><body>'
    . '<main class="cadre bloc confirmation"><h1>' . $e($titre) . '</h1><p style="margin:1rem 0 1.6rem">' . $e($texte) . '</p>' . $bouton
    . '<p style="margin-top:1.6rem"><a class="lien" href="../index.html">Retour au site</a> · Une question : <a class="lien" href="mailto:info@coeurenaction.be">info@coeurenaction.be</a></p></main></body></html>';
