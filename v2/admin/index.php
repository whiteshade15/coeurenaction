<?php
/* admin/ — tableau des dons passés par le site (SumUp : Bancontact et carte). Les virements n'y figurent pas.
   Accès par mot de passe. Mise en service : ouvrir https://coeurenaction.be/admin/, choisir un mot de passe,
   puis copier la ligne affichée dans prive/config.php (directement sur le serveur). */
declare(strict_types=1);
require __DIR__ . '/../api/commun.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$cfg = cea_config() + ['ADMIN_MDP_HASH' => ''];
$site = cea_site();
$projets = []; foreach ($site['projets'] ?? [] as $p) $projets[$p['id']] = $p['titre'];
$e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$eur = fn($n) => number_format((float) $n, 2, ',', ' ') . ' €';
$fuseau = new DateTimeZone('Europe/Brussels');

session_name('cea_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/admin/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
session_start();
if (empty($_SESSION['jeton'])) $_SESSION['jeton'] = bin2hex(random_bytes(16));
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$jetonOk = $post && hash_equals($_SESSION['jeton'], (string) ($_POST['jeton'] ?? ''));
$message = '';

/* Freins contre les essais de mot de passe : 5 erreurs en 15 minutes bloquent l'adresse IP 15 minutes. */
$fEssais = __DIR__ . '/../prive/admin-essais.json';
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'cea'); // adresse IP jamais stockée en clair
$essais = is_file($fEssais) ? (json_decode((string) file_get_contents($fEssais), true) ?: []) : [];
$essais = array_filter($essais, fn($v) => $v['t'] > time() - 900);
$bloque = ($essais[$ip]['n'] ?? 0) >= 5;

function page(string $titre, string $corps): void {
    echo '<!DOCTYPE html><html lang="fr-BE"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . $titre . ' — Cœur en Action</title>'
        . '<link rel="icon" href="../assets/favicon.png"><style>'
        . 'body{font-family:system-ui,sans-serif;margin:0;background:#f6f5f2;color:#1d1d1b;line-height:1.45}'
        . 'main{max-width:1100px;margin:0 auto;padding:1.2rem 16px 3rem}h1{font-size:1.6rem;margin:.4rem 0 1rem}h2{font-size:1.15rem;margin:2rem 0 .6rem}'
        . 'table{border-collapse:collapse;width:100%;background:#fff;font-size:.92rem}th,td{padding:.45rem .6rem;border-bottom:1px solid #e3e1dc;text-align:left}'
        . 'td.n,th.n{text-align:right;white-space:nowrap}tfoot td{font-weight:700}.defile{overflow-x:auto}'
        . '.tuiles{display:flex;flex-wrap:wrap;gap:.8rem}.tuile{background:#fff;padding:.8rem 1rem;border-radius:8px;min-width:180px}.tuile b{display:block;font-size:1.5rem}'
        . 'form.ligne{display:flex;flex-wrap:wrap;gap:.6rem;align-items:end;margin:.6rem 0}label{display:flex;flex-direction:column;font-size:.85rem}'
        . 'input,button,select{font:inherit;padding:.4rem .6rem}button{cursor:pointer}.discret{color:#666;font-size:.88rem}'
        . '.raccourcis a{margin-right:.8rem}.msg{background:#fff3cd;padding:.6rem .8rem;border-radius:6px}code{background:#fff;padding:.3rem .5rem;display:block;overflow-x:auto;word-break:break-all}'
        . '.st-PAID{color:#176b2c}.st-PENDING{color:#8a6100}.st-FAILED,.st-EXPIRED,.st-REMBOURSE{color:#a1261b}'
        . '</style></head><body><main>' . $corps . '</main></body></html>';
    exit;
}

/* 1. Pas encore de mot de passe : aide à créer la ligne à coller dans prive/config.php (rien n'est enregistré ici). */
if ($cfg['ADMIN_MDP_HASH'] === '') {
    $corps = '<h1>Dons en ligne : accès à configurer</h1>';
    $mdp = (string) ($_POST['mdp'] ?? '');
    if ($jetonOk && mb_strlen($mdp) >= 12) {
        $corps .= '<p>Ajoutez cette ligne dans <b>prive/config.php</b> sur le serveur (avant la ligne <code style="display:inline">];</code>), puis rechargez cette page :</p>'
            . '<code>\'ADMIN_MDP_HASH\' =&gt; \'' . $e(password_hash($mdp, PASSWORD_DEFAULT)) . '\',</code>'
            . '<p class="discret">Cette ligne contient une empreinte, pas le mot de passe. Le mot de passe lui-même n\'est enregistré nulle part : retenez-le.</p>';
    } else {
        if ($jetonOk) $corps .= '<p class="msg">12 caractères minimum.</p>';
        $corps .= '<p>Choisissez le mot de passe de cette page. La page affichera une ligne à coller dans <b>prive/config.php</b>.</p>'
            . '<form method="post" class="ligne"><input type="hidden" name="jeton" value="' . $e($_SESSION['jeton']) . '">'
            . '<label>Mot de passe (12 caractères minimum)<input type="password" name="mdp" minlength="12" required autocomplete="new-password"></label>'
            . '<button>Créer la ligne</button></form>';
    }
    page('Configuration', $corps);
}

/* 2. Connexion / déconnexion. Session coupée après 30 minutes sans activité. */
if (!empty($_SESSION['admin']) && ($_SESSION['vu'] ?? 0) < time() - 1800) { $_SESSION = []; session_regenerate_id(true); $_SESSION['jeton'] = bin2hex(random_bytes(16)); }
if ($jetonOk && isset($_POST['quitter'])) { $_SESSION = []; session_regenerate_id(true); header('Location: ./'); exit; }
if (empty($_SESSION['admin'])) {
    if ($jetonOk && isset($_POST['mdp'])) {
        if ($bloque) $message = 'Trop d\'essais. Réessayez dans 15 minutes.';
        elseif (password_verify((string) $_POST['mdp'], $cfg['ADMIN_MDP_HASH'])) {
            session_regenerate_id(true); $_SESSION['admin'] = true; $_SESSION['vu'] = time();
            unset($essais[$ip]); @file_put_contents($fEssais, json_encode($essais), LOCK_EX);
            header('Location: ./'); exit;
        } else {
            $essais[$ip] = ['n' => ($essais[$ip]['n'] ?? 0) + 1, 't' => time()];
            @file_put_contents($fEssais, json_encode($essais), LOCK_EX);
            sleep(1); $message = 'Mot de passe incorrect.';
        }
    }
    page('Connexion', '<h1>Dons en ligne</h1>' . ($message ? '<p class="msg">' . $e($message) . '</p>' : '')
        . '<form method="post" class="ligne"><input type="hidden" name="jeton" value="' . $e($_SESSION['jeton']) . '">'
        . '<label>Mot de passe<input type="password" name="mdp" required autocomplete="current-password" autofocus></label><button>Entrer</button></form>');
}
$_SESSION['vu'] = time();

/* 3. Revérifier chez SumUp les paiements en attente et les paiements récents (détecte aussi les remboursements). */
if ($jetonOk && isset($_POST['verifier'])) {
    $n = 0; $limite = time() - 60 * 86400;
    foreach (cea_registre_lire() as $id => $l) {
        if ($n >= 40) break;
        $recent = strtotime((string) ($l['cree'] ?? $l['paye'] ?? '')) > $limite;
        if (($l['statut'] ?? '') !== 'PENDING' && !(($l['statut'] ?? '') === 'PAID' && $recent)) continue;
        [$code, $c] = cea_sumup('GET', rtrim($cfg['SUMUP_API'], '/') . '/v0.1/checkouts/' . rawurlencode((string) $id), $cfg['SUMUP_API_KEY']);
        if ($code >= 200 && $code < 300 && ($c['merchant_code'] ?? '') === $cfg['SUMUP_MERCHANT_CODE']) { cea_traiter_paiement((string) $id, $c); $n++; }
    }
    $message = $n . ' paiement(s) revérifié(s) auprès de SumUp.';
}

/* 4. Période choisie (dates de Bruxelles). Par défaut : le mois en cours. */
$valide = fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '';
$auj = new DateTime('now', $fuseau);
$de = $valide($_GET['de'] ?? null); $a = $valide($_GET['a'] ?? null);
if (!isset($_GET['de']) && !isset($_GET['a'])) $de = $auj->format('Y-m-01');
$dateDon = function (array $l) use ($fuseau): ?DateTime {
    $t = $l['paye'] ?? $l['cree'] ?? ''; if ($t === '') return null;
    try { return (new DateTime($t))->setTimezone($fuseau); } catch (Exception $x) { return null; }
};
$lignes = [];
foreach (cea_registre_lire() as $id => $l) {
    $dt = $dateDon($l); $jour = $dt ? $dt->format('Y-m-d') : '';
    if (($de !== '' && $jour < $de) || ($a !== '' && $jour > $a)) continue;
    $l['id'] = $id; $l['dt'] = $dt; $lignes[] = $l;
}
usort($lignes, fn($x, $y) => ($y['dt'] ? $y['dt']->getTimestamp() : 0) <=> ($x['dt'] ? $x['dt']->getTimestamp() : 0));
$payes = array_filter($lignes, fn($l) => ($l['statut'] ?? '') === 'PAID');
$nomProjet = fn($id) => $projets[$id] ?? ($id !== '' ? $id : 'Inconnu');
$nomType = fn($t) => CEA_TYPES[$t] ?? ($t !== '' ? $t : 'Inconnu');
$libStatut = ['PAID' => 'Payé', 'PENDING' => 'En attente', 'FAILED' => 'Échoué', 'EXPIRED' => 'Expiré', 'REMBOURSE' => 'Remboursé'];

/* Export des donateurs qui ont accepté de recevoir des nouvelles (pour l'outil d'envoi de la lettre d'information). */
if (($_GET['format'] ?? '') === 'abonnes') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="donateurs-nouvelles-' . $auj->format('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['E-mail', 'Prénom', 'Nom', 'Accord donné le', 'Dernier don', 'Nombre de dons', 'Lien de désinscription'], ';', '"', '');
    $jour = fn($t) => $t ? (new DateTime($t))->setTimezone($fuseau)->format('Y-m-d') : '';
    foreach (cea_abonnes_lire() as $email => $ab) fputcsv($out, [$email, $ab['prenom'] ?? '', $ab['nom'] ?? '', $jour($ab['accord'] ?? ''),
        $jour($ab['dernierDon'] ?? ''), $ab['dons'] ?? '', cea_lien_desinscription((string) $email)], ';', '"', '');
    exit;
}

/* Export CSV (tableur) de la période. */
if (($_GET['format'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="dons-en-ligne' . ($de ? '-' . $de : '') . ($a ? '-' . $a : '') . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Date', 'Montant (EUR)', 'Projet', 'Type de don', 'Moyen', 'Statut', 'Code transaction SumUp', 'Référence'], ';', '"', '');
    foreach ($lignes as $l) fputcsv($out, [$l['dt'] ? $l['dt']->format('Y-m-d H:i') : '', number_format((float) ($l['montant'] ?? 0), 2, ',', ''),
        $nomProjet($l['projet'] ?? ''), $nomType($l['type'] ?? ''), $l['moyen'] ?? '', $libStatut[$l['statut'] ?? ''] ?? ($l['statut'] ?? ''), $l['code'] ?? '', $l['ref'] ?? ''], ';', '"', '');
    exit;
}

$somme = fn(array $ls) => array_sum(array_map(fn($l) => (float) ($l['montant'] ?? 0), $ls));
$grouper = function (array $ls, string $cle) { $g = []; foreach ($ls as $l) { $k = (string) ($l[$cle] ?? ''); $g[$k][] = $l; } return $g; };
$tableTotaux = function (string $titre, array $groupes, callable $nom) use ($e, $eur, $somme, $payes) {
    uasort($groupes, fn($x, $y) => $somme($y) <=> $somme($x));
    $h = '<h2>' . $titre . '</h2><div class="defile"><table><thead><tr><th>' . $titre . '</th><th class="n">Dons</th><th class="n">Total</th></tr></thead><tbody>';
    foreach ($groupes as $k => $ls) $h .= '<tr><td>' . $e($nom((string) $k)) . '</td><td class="n">' . count($ls) . '</td><td class="n">' . $eur($somme($ls)) . '</td></tr>';
    if (!$groupes) $h .= '<tr><td colspan="3" class="discret">Aucun don payé sur cette période.</td></tr>';
    return $h . '</tbody><tfoot><tr><td>Total</td><td class="n">' . count($payes) . '</td><td class="n">' . $eur($somme($payes)) . '</td></tr></tfoot></table></div>';
};
$parMois = []; foreach ($payes as $l) $parMois[$l['dt'] ? $l['dt']->format('Y-m') : ''][] = $l; krsort($parMois);

$lien = fn($d, $f) => '?de=' . $d . '&amp;a=' . $f;
$moisDernier = (clone $auj)->modify('first day of last month');
$enAttente = count(array_filter($lignes, fn($l) => ($l['statut'] ?? '') === 'PENDING'));
$jeton = '<input type="hidden" name="jeton" value="' . $e($_SESSION['jeton']) . '">';

$c = '<form method="post" style="float:right">' . $jeton . '<button name="quitter" value="1">Se déconnecter</button></form>'
   . '<h1>Dons passés par le site</h1>'
   . '<p class="discret">Paiements SumUp (Bancontact et carte) faits sur coeurenaction.be. Les virements bancaires et ordres permanents n\'apparaissent pas ici. '
   . 'Le détail de chaque paiement reste consultable dans l\'espace SumUp (me.sumup.com).</p>'
   . ($message ? '<p class="msg">' . $e($message) . '</p>' : '')
   . '<form method="get" class="ligne"><label>Du<input type="date" name="de" value="' . $e($de) . '"></label><label>Au<input type="date" name="a" value="' . $e($a) . '"></label><button>Afficher</button></form>'
   . '<p class="raccourcis"><a href="' . $lien($auj->format('Y-m-01'), '') . '">Ce mois</a>'
   . '<a href="' . $lien($moisDernier->format('Y-m-01'), $moisDernier->format('Y-m-t')) . '">Mois dernier</a>'
   . '<a href="' . $lien($auj->format('Y-01-01'), '') . '">Cette année</a><a href="' . $lien('', '') . '">Tout</a>'
   . '<a href="?de=' . $e($de) . '&amp;a=' . $e($a) . '&amp;format=csv">Télécharger (tableur)</a></p>'
   . '<div class="tuiles"><div class="tuile">Total reçu<b>' . $eur($somme($payes)) . '</b></div><div class="tuile">Dons payés<b>' . count($payes) . '</b></div>'
   . '<div class="tuile">Don moyen<b>' . ($payes ? $eur($somme($payes) / count($payes)) : '—') . '</b></div><div class="tuile">En attente<b>' . $enAttente . '</b></div></div>'
   . $tableTotaux('Projet', $grouper($payes, 'projet'), $nomProjet)
   . $tableTotaux('Type de don', $grouper($payes, 'type'), $nomType)
   . $tableTotaux('Mois', $parMois, fn($k) => $k)
   . '<h2>Donateurs qui reçoivent les nouvelles</h2><p>' . count(cea_abonnes_lire()) . ' personne(s) ont coché « Recevoir des nouvelles » en donnant. '
   . '<a href="?format=abonnes">Télécharger la liste (tableur)</a></p>'
   . '<p class="discret">Chaque nouvelle envoyée doit contenir le lien de désinscription de la personne (colonne du tableur). Les donateurs qui n\'ont pas coché la case ne sont pas gardés.</p>'
   . '<h2>Tous les paiements de la période</h2>'
   . '<form method="post" class="ligne">' . $jeton . '<button name="verifier" value="1">Revérifier auprès de SumUp</button>'
   . '<span class="discret">Met à jour les paiements en attente et repère les remboursements des 60 derniers jours.</span></form>'
   . '<div class="defile"><table><thead><tr><th>Date</th><th class="n">Montant</th><th>Projet</th><th>Type</th><th>Moyen</th><th>Statut</th><th>Code SumUp</th></tr></thead><tbody>';
foreach ($lignes as $l) {
    $st = (string) ($l['statut'] ?? '');
    $c .= '<tr><td>' . ($l['dt'] ? $l['dt']->format('d/m/Y H:i') : '') . '</td><td class="n">' . $eur($l['montant'] ?? 0) . '</td><td>' . $e($nomProjet($l['projet'] ?? ''))
        . '</td><td>' . $e($nomType($l['type'] ?? '')) . '</td><td>' . $e(ucfirst((string) ($l['moyen'] ?? ''))) . '</td><td class="st-' . $e($st) . '">' . $e($libStatut[$st] ?? $st)
        . '</td><td>' . $e($l['code'] ?? '') . '</td></tr>';
}
if (!$lignes) $c .= '<tr><td colspan="7" class="discret">Aucun paiement enregistré sur cette période.</td></tr>';
$c .= '</tbody></table></div><p class="discret">Seuls les paiements « Payé » comptent dans les totaux. Enregistrement automatique depuis la mise en service de cette page : les paiements plus anciens (dont le test de 2 €) n\'y figurent pas.</p>';
page('Dons en ligne', $c);
