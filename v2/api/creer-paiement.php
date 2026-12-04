<?php
/* POST api/creer-paiement.php — crée un paiement SumUp (page hébergée par SumUp) et renvoie son adresse.
   Mise en service sur one.com : copier prive/config.exemple.php en prive/config.php et y coller la clé SumUp
   (directement sur le serveur, jamais par message), puis "paiementEnLigne": true dans data/site.json.
   Les dons mensuels ne passent pas par ici : ordre permanent. Tout ce qui vient du navigateur est revérifié. */
declare(strict_types=1);
require __DIR__ . '/commun.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); cea_json(405, ['erreur' => 'Méthode non autorisée.']); }
if (strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) cea_json(415, ['erreur' => 'Format attendu : JSON.']);

$cfg = cea_config(); $site = cea_site();
$base = rtrim($cfg['SITE_URL'] ?: ($site['config']['baseUrl'] ?? ''), '/');
$origine = $_SERVER['HTTP_ORIGIN'] ?? '';
$p = parse_url($base);
$origineSite = ($p['scheme'] ?? '') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
if ($origine !== '' && $origine !== $origineSite) cea_json(403, ['erreur' => 'Origine non autorisée.']);

$d = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($d)) cea_json(400, ['erreur' => 'Requête illisible.']);

$types = CEA_TYPES;
$projets = []; foreach ($site['projets'] ?? [] as $pr) $projets[$pr['id']] = $pr;
$type = is_string($d['type'] ?? null) ? $d['type'] : ''; $pid = is_string($d['projet'] ?? null) ? $d['projet'] : '';
$projet = $projets[$pid] ?? null;
if (!isset($types[$type])) cea_json(400, ['erreur' => 'Type de don inconnu.']);
if (!$projet) cea_json(400, ['erreur' => 'Projet inconnu.']);
if ($type === 'zakat' && empty($projet['zakat'])) cea_json(400, ['erreur' => "Ce projet n'est pas éligible à la zakat."]);
if ($type === 'parrainage' && $projet['id'] !== 'orphelins') cea_json(400, ['erreur' => 'Le parrainage concerne le projet Orphelins.']);
if (($d['frequence'] ?? '') === 'mensuel') cea_json(400, ['erreur' => 'Le don mensuel se fait par ordre permanent.']);
if (!in_array($d['moyen'] ?? '', ['bancontact', 'carte'], true)) cea_json(400, ['erreur' => 'Moyen de paiement inconnu.']);
$montant = is_numeric($d['montant'] ?? null) ? round((float) $d['montant'], 2) : 0.0;
if ($montant < 2 || $montant > 25000) cea_json(400, ['erreur' => 'Montant entre 2 € et 25000 €.']); // minimum anti « card testing »
$texte = fn($v, $max) => is_string($v) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F<>]/u', '', $v)), 0, $max) : '';
$prenom = $texte($d['prenom'] ?? '', 60); $nom = $texte($d['nom'] ?? '', 60); $email = strtolower(trim((string) ($d['email'] ?? '')));
if ($prenom === '' || $nom === '' || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) cea_json(400, ['erreur' => 'Prénom, nom et e-mail valides sont obligatoires.']);
if ($cfg['SUMUP_API_KEY'] === '' || $cfg['SUMUP_MERCHANT_CODE'] === '') cea_json(503, ['erreur' => 'Paiement en ligne indisponible. Faites un virement.']);

$ref = substr('CEA-' . $type . '-' . $projet['id'] . '-' . bin2hex(random_bytes(4)), 0, 90);
[$code, $j] = cea_sumup('POST', rtrim($cfg['SUMUP_API'], '/') . '/v0.1/checkouts', $cfg['SUMUP_API_KEY'], [
    'checkout_reference' => $ref,
    'amount' => $montant,
    'currency' => 'EUR',
    'merchant_code' => $cfg['SUMUP_MERCHANT_CODE'],
    'description' => mb_substr($types[$type] . ' – ' . $projet['titre'], 0, 255),
    'redirect_url' => $base . '/merci.html?ref=' . rawurlencode($ref),
    'return_url' => $base . '/api/webhook-sumup.php',
    'hosted_checkout' => ['enabled' => true],
]);
if ($code < 200 || $code >= 300 || empty($j['hosted_checkout_url'])) {
    error_log('creer-paiement ' . $code . ' ' . ($j['error_code'] ?? '')); // jamais le corps de la requête
    cea_json(502, ['erreur' => "Le paiement n'a pas pu être créé. Réessayez ou faites un virement."]);
}
// Registre des dons : le paiement est noté « en attente », le webhook le passe à « payé » (voir admin/).
if (is_string($j['id'] ?? null)) cea_registre_maj($j['id'], ['ref' => $ref, 'cree' => gmdate('c'), 'montant' => $montant,
    'type' => $type, 'projet' => $projet['id'], 'moyen' => $d['moyen'], 'statut' => 'PENDING']);
// Coordonnées gardées à part le temps d'envoyer la confirmation, puis effacées ; gardées dans donateurs.json seulement si « nouvelles » est coché.
if (is_string($j['id'] ?? null)) cea_contact_garder($j['id'], $email, $prenom, $nom, $texte($d['dedicace'] ?? '', 80), ($d['news'] ?? false) === true);
cea_json(200, ['checkoutUrl' => $j['hosted_checkout_url']]);
