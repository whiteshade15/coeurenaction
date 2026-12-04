<?php
/* POST api/webhook-sumup.php — SumUp prévient ici quand le statut d'un paiement change.
   On relit TOUJOURS le paiement chez SumUp : une fausse notification échoue à la relecture et ne change rien.
   Chaque paiement relu est noté dans le registre prive/dons.json (consultable sur admin/),
   et le donateur reçoit un e-mail de confirmation une fois le paiement payé. */
declare(strict_types=1);
require __DIR__ . '/commun.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Allow: POST'); http_response_code(405); exit; }
$b = json_decode((string) file_get_contents('php://input', false, null, 0, 5000), true);
$id = is_array($b) && is_string($b['id'] ?? null) ? $b['id'] : '';
if (!preg_match('/^[A-Za-z0-9-]{8,64}$/', $id)) { http_response_code(400); exit; }

$cfg = cea_config();
[$code, $c] = cea_sumup('GET', rtrim($cfg['SUMUP_API'], '/') . '/v0.1/checkouts/' . rawurlencode($id), $cfg['SUMUP_API_KEY']);
if ($code === 404) { http_response_code(404); exit; }
if ($code < 200 || $code >= 300) { http_response_code(502); exit; } // SumUp réessaiera
if (($c['merchant_code'] ?? '') !== $cfg['SUMUP_MERCHANT_CODE'] || strpos((string) ($c['checkout_reference'] ?? ''), 'CEA-') !== 0) { http_response_code(404); exit; }
if (!cea_traiter_paiement($id, $c)) { http_response_code(500); exit; } // SumUp réessaiera
error_log('webhook ' . $c['checkout_reference'] . ' ' . ($c['status'] ?? '')); // référence et statut seulement
http_response_code(200);
