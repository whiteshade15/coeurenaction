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

/* ---------- E-mail de confirmation au donateur ----------
   L'adresse, le prénom et la dédicace sont gardés dans prive/a-confirmer.json seulement le temps que SumUp confirme
   le paiement, puis effacés (envoi fait, paiement échoué ou expiré, ou après 3 jours). Ils ne vont jamais dans dons.json.
   Envoi par la fonction mail() de PHP, recommandée par one.com : pas de mot de passe. L'expéditeur doit être
   une boîte active du domaine (par défaut info@coeurenaction.be, modifiable par MAIL_EXPEDITEUR dans prive/config.php). */
function cea_contacts(callable $modifier) {
    $h = @fopen(__DIR__ . '/../prive/a-confirmer.json', 'c+b');
    if (!$h) { error_log('contacts: ouverture impossible'); return null; }
    flock($h, LOCK_EX);
    $d = json_decode((string) stream_get_contents($h), true); if (!is_array($d)) $d = [];
    $d = array_filter($d, fn($v) => ($v['t'] ?? 0) > time() - 3 * 86400); // purge après 3 jours
    $res = $modifier($d);
    ftruncate($h, 0); rewind($h); fwrite($h, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    fflush($h); flock($h, LOCK_UN); fclose($h);
    return $res;
}

function cea_contact_garder(string $id, string $email, string $prenom, string $nom, string $dedicace, bool $news): void {
    cea_contacts(function (array &$d) use ($id, $email, $prenom, $nom, $dedicace, $news) {
        $d[$id] = ['email' => $email, 'prenom' => $prenom, 'nom' => $nom, 'dedicace' => $dedicace, 'news' => $news, 't' => time()]; });
}

/* Retire et renvoie le contact d'un paiement (null s'il n'y en a pas). */
function cea_contact_prendre(string $id): ?array {
    return cea_contacts(function (array &$d) use ($id) { $c = $d[$id] ?? null; unset($d[$id]); return $c; });
}

function cea_mail_confirmation(array $contact, array $l): bool {
    $cfg = cea_config(); $site = cea_site(); $C = $site['config'] ?? [];
    $de = ($cfg['MAIL_EXPEDITEUR'] ?? '') ?: ($C['email'] ?? 'info@coeurenaction.be');
    $titre = ''; foreach ($site['projets'] ?? [] as $p) if ($p['id'] === ($l['projet'] ?? '')) $titre = $p['titre'];
    $montant = number_format((float) ($l['montant'] ?? 0), 2, ',', ' ') . ' €';
    $date = ''; try { $date = (new DateTime((string) ($l['paye'] ?? 'now')))->setTimezone(new DateTimeZone('Europe/Brussels'))->format('d/m/Y à H:i'); } catch (Exception $x) {}
    $nom = $C['nom'] ?? 'Cœur en Action ASBL';
    $txt = 'Bonjour ' . $contact['prenom'] . ",\n\n"
        . "Nous avons bien reçu votre don. Merci pour votre confiance.\n\n"
        . 'Montant : ' . $montant . "\n"
        . 'Type de don : ' . (CEA_TYPES[$l['type'] ?? ''] ?? '') . "\n"
        . 'Projet : ' . $titre . "\n"
        . ($contact['dedicace'] !== '' ? 'Au nom de : ' . $contact['dedicace'] . "\n" : '')
        . 'Date : ' . $date . "\n"
        . 'Référence du paiement : ' . ($l['code'] ?? '') . "\n\n"
        . (empty($C['agrementFiscal']) ? "Ce courriel confirme votre paiement. Il ne s'agit pas d'une attestation fiscale : l'association n'est pas agréée par le SPF Finances.\n\n" : '')
        . "Une question ? Répondez simplement à ce courriel.\n\n"
        . $nom . "\n" . ($C['adresse'] ?? '') . "\nBCE " . ($C['bce'] ?? '') . "\n" . rtrim((string) ($cfg['SITE_URL'] ?: ($C['baseUrl'] ?? '')), '/') . "\n";
    $entetes = ['From' => mb_encode_mimeheader($nom, 'UTF-8') . ' <' . $de . '>', 'Reply-To' => $de, 'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => '8bit'];
    if (!empty($contact['news'])) { // abonné aux nouvelles : lien de désinscription dans le texte et en en-tête (bouton « Se désabonner » des messageries)
        $lien = cea_lien_desinscription($contact['email']);
        $txt .= "\nVous avez accepté de recevoir des nouvelles du terrain. Pour ne plus en recevoir : " . $lien . "\n";
        $entetes['List-Unsubscribe'] = '<' . $lien . '>'; $entetes['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';
    }
    return mail($contact['email'], mb_encode_mimeheader('Merci pour votre don à ' . $nom, 'UTF-8'), $txt, $entetes, '-f' . $de);
}

/* Après chaque relecture chez SumUp (webhook ou bouton de la page admin) : registre, puis e-mail une seule fois. */
function cea_traiter_paiement(string $id, array $c): bool {
    $champs = cea_registre_depuis_sumup($c);
    if (!cea_registre_maj($id, $champs)) return false;
    $st = $champs['statut'];
    if ($st === 'PAID' && empty((cea_registre_lire()[$id] ?? [])['mail'])) {
        $contact = cea_contact_prendre($id);
        if ($contact) {
            $l = cea_registre_lire()[$id] ?? $champs;
            if (!empty($contact['news'])) cea_abonne_ajouter($contact, (string) ($l['paye'] ?? ''));
            $ok = cea_mail_confirmation($contact, $l);
            cea_registre_maj($id, ['mail' => $ok ? gmdate('c') : 'echec']);
            if (!$ok) error_log('mail confirmation: échec ' . ($l['ref'] ?? '')); // jamais l'adresse
        }
    } elseif (in_array($st, ['FAILED', 'EXPIRED'], true)) {
        cea_contact_prendre($id);
    }
    return true;
}

/* ---------- Donateurs qui acceptent de recevoir des nouvelles (prive/donateurs.json) ----------
   Seuls les donateurs qui ont coché « Recevoir des nouvelles » y sont gardés (consentement), jusqu'à leur désinscription.
   Prénom, nom, e-mail, date de l'accord, date du dernier don et nombre de dons. Jamais de donnée bancaire. */
function cea_abonnes(callable $modifier) {
    $h = @fopen(__DIR__ . '/../prive/donateurs.json', 'c+b');
    if (!$h) { error_log('donateurs: ouverture impossible'); return null; }
    flock($h, LOCK_EX);
    $d = json_decode((string) stream_get_contents($h), true); if (!is_array($d)) $d = [];
    $res = $modifier($d);
    ftruncate($h, 0); rewind($h); fwrite($h, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    fflush($h); flock($h, LOCK_UN); fclose($h);
    return $res;
}

function cea_abonnes_lire(): array { return (array) (cea_abonnes(fn(array &$d) => $d) ?? []); }

function cea_abonne_ajouter(array $c, string $dateDon): void {
    $email = strtolower($c['email']); $date = $dateDon !== '' ? $dateDon : gmdate('c');
    cea_abonnes(function (array &$d) use ($c, $email, $date) {
        $a = $d[$email] ?? ['email' => $email, 'accord' => $date, 'dons' => 0];
        $d[$email] = ['prenom' => $c['prenom'], 'nom' => $c['nom'] ?? ''] + $a;
        $d[$email]['dernierDon'] = $date; $d[$email]['dons'] = (int) $a['dons'] + 1;
    });
}

/* Clé secrète des liens de désinscription : créée automatiquement au premier usage dans prive/ (jamais sur GitHub). */
function cea_secret(): string {
    $f = __DIR__ . '/../prive/secret.key';
    if (!is_file($f)) { @file_put_contents($f, bin2hex(random_bytes(32)), LOCK_EX); @chmod($f, 0600); }
    return trim((string) @file_get_contents($f));
}

/* Le lien ne contient pas l'adresse e-mail, seulement une signature qui ne permet pas de la retrouver. */
function cea_jeton_abonne(string $email): string { return substr(hash_hmac('sha256', strtolower($email), cea_secret()), 0, 32); }

function cea_lien_desinscription(string $email): string {
    $site = cea_site(); $cfg = cea_config();
    return rtrim((string) ($cfg['SITE_URL'] ?: ($site['config']['baseUrl'] ?? '')), '/') . '/api/desinscription.php?d=' . cea_jeton_abonne($email);
}

/* Retire l'abonné dont le jeton correspond. Renvoie true si quelqu'un a été retiré. */
function cea_abonne_retirer(string $jeton): bool {
    if (!preg_match('/^[0-9a-f]{32}$/', $jeton)) return false;
    return (bool) cea_abonnes(function (array &$d) use ($jeton) {
        foreach (array_keys($d) as $email) if (hash_equals(cea_jeton_abonne((string) $email), $jeton)) { unset($d[$email]); return true; }
        return false;
    });
}
