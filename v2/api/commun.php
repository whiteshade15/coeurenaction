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

/* ---------- Registre des dons en ligne (prive/dons.json, sans base de données) ----------
   Une ligne par paiement SumUp : date, montant, type de don, projet, moyen, statut, code de transaction SumUp.
   Aucune donnée bancaire, ni nom ni e-mail du donateur (le détail reste dans l'espace SumUp). */
const CEA_TYPES = ['sadaqa' => 'Sadaqa', 'zakat' => 'Zakat', 'sadaqa-jariya' => 'Sadaqa jariya', 'parrainage' => "Parrainage d'orphelin", 'zakat-fitr' => 'Zakat al-fitr'];

function cea_registre_fichier(): string { return __DIR__ . '/../prive/dons.json'; }

/* Lit le registre (tableau indexé par identifiant de paiement SumUp). */
function cea_registre_lire(): array {
    $f = cea_registre_fichier();
    if (!is_file($f)) return [];
    $h = fopen($f, 'rb'); if (!$h) return [];
    flock($h, LOCK_SH); $txt = stream_get_contents($h); flock($h, LOCK_UN); fclose($h);
    $d = json_decode((string) $txt, true);
    return is_array($d) ? $d : [];
}

/* Ajoute ou complète la ligne d'un paiement, sous verrou (deux notifications simultanées ne s'écrasent pas). */
function cea_registre_maj(string $id, array $champs): bool {
    $h = @fopen(cea_registre_fichier(), 'c+b');
    if (!$h) { error_log('registre: ouverture impossible'); return false; }
    flock($h, LOCK_EX);
    $d = json_decode((string) stream_get_contents($h), true); if (!is_array($d)) $d = [];
    $d[$id] = array_merge($d[$id] ?? [], array_filter($champs, fn($v) => $v !== null && $v !== ''));
    ftruncate($h, 0); rewind($h);
    $ok = fwrite($h, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)) !== false;
    fflush($h); flock($h, LOCK_UN); fclose($h);
    return $ok;
}

/* Retrouve type et projet depuis la référence « CEA-<type>-<projet>-<8 hex> ». */
function cea_ref_decoder(string $ref): array {
    if (!preg_match('/^CEA-(.+)-[0-9a-f]{8}$/', $ref, $m)) return ['type' => '', 'projet' => ''];
    $types = array_keys(CEA_TYPES); usort($types, fn($a, $b) => strlen($b) - strlen($a)); // « sadaqa-jariya » avant « sadaqa »
    foreach ($types as $t) if (strpos($m[1], $t . '-') === 0) return ['type' => $t, 'projet' => substr($m[1], strlen($t) + 1)];
    return ['type' => '', 'projet' => ''];
}

/* Champs du registre tirés d'un paiement relu chez SumUp. REMBOURSE si la transaction a été remboursée. */
function cea_registre_depuis_sumup(array $c): array {
    $t = $c['transactions'][0] ?? [];
    $statut = (string) ($c['status'] ?? '');
    if (in_array($t['status'] ?? '', ['REFUNDED', 'CHARGE_BACK'], true)) $statut = 'REMBOURSE';
    return ['ref' => (string) ($c['checkout_reference'] ?? ''), 'montant' => isset($c['amount']) ? round((float) $c['amount'], 2) : null,
        'statut' => $statut, 'code' => (string) ($t['transaction_code'] ?? ''), 'paye' => (string) ($t['timestamp'] ?? ''),
        'verifie' => gmdate('c')] + cea_ref_decoder((string) ($c['checkout_reference'] ?? ''));
}
