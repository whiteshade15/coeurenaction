<?php
/* Outils communs aux fonctions de paiement (hébergement PHP, ex. one.com). Aucune donnée personnelle journalisée. */
declare(strict_types=1);

function cea_config(): array {
    // Clés secrètes : prive/config.php (non versionné, accès web interdit). Modèle : prive/config.exemple.php
    $f = __DIR__ . '/../prive/config.php';
    $c = is_file($f) ? (array) require $f : [];
    return $c + ['SUMUP_API_KEY' => '', 'SUMUP_MERCHANT_CODE' => '', 'SITE_URL' => '', 'SUMUP_API' => 'https://api.sumup.com'];
}

function cea_site(): array {
    static $s = null;
    if ($s === null) $s = json_decode((string) file_get_contents(__DIR__ . '/../data/site.json'), true) ?: [];
    return $s;
}

function cea_json(int $code, array $data): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* Appel HTTP vers SumUp (cURL, délai 10 s). Renvoie [code HTTP, corps décodé]. */
function cea_sumup(string $methode, string $url, string $cle, ?array $corps = null): array {
    $ch = curl_init($url);
    $entetes = ['Authorization: Bearer ' . $cle, 'Accept: application/json'];
    if ($corps !== null) { $entetes[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE)); }
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_HTTPHEADER => $entetes, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_SSL_VERIFYPEER => true]);
    $rep = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, is_string($rep) ? (json_decode($rep, true) ?: []) : []];
}
