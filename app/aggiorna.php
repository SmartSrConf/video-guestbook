<?php
/**
 * Video Guestbook - aggiornamento dei file da GitHub (repository privato, token di sola lettura).
 * Si apre da  .../aggiorna.php  e chiede la password amministrazione (config.php).
 *
 * Regole:
 *  - api.php, config.php, .htaccess, la cartella data/ e backup/ non vengono MAI toccati;
 *  - prima di sostituire un file ne salva una copia in backup/AAAAMMGG-HHMMSS/;
 *  - si aggiornano solo i file cambiati (confronto con l'impronta di GitHub).
 */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

const PROTETTI = ['api.php', 'config.php', '.htaccess'];
const CARTELLE_PROTETTE = ['data', 'backup'];

function esc($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$cfg = is_file(__DIR__ . '/config.php') ? (array)(include __DIR__ . '/config.php') : [];
function cfg($k, $d = '') { global $cfg; return isset($cfg[$k]) && $cfg[$k] !== '' ? $cfg[$k] : $d; }

function protetto(string $rel): bool {
    if (str_contains($rel, '..')) return true;
    if (in_array($rel, PROTETTI, true)) return true;
    foreach (CARTELLE_PROTETTE as $c) if (str_starts_with($rel, $c . '/')) return true;
    return false;
}
function versione_installata(): string {
    $f = __DIR__ . '/versione.txt';
    return is_file($f) ? trim((string)file_get_contents($f)) : '—';
}
function github_configurato(): bool {
    return cfg('github_repo') !== '' && cfg('github_token') !== '' && cfg('github_token') !== 'INSERISCI_TOKEN_GITHUB';
}
function github_get(string $url, bool $raw = false): string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . cfg('github_token'),
            'Accept: ' . ($raw ? 'application/vnd.github.raw' : 'application/vnd.github+json'),
            'User-Agent: VideoGuestbook-Aggiorna', 'X-GitHub-Api-Version: 2022-11-28',
        ],
    ]);
    $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($body === false) throw new RuntimeException('GitHub non raggiungibile: ' . $err);
    if ($code === 401 || $code === 403) throw new RuntimeException("GitHub ha rifiutato il token (codice $code): controlla github_token in config.php e che includa questo repository.");
    if ($code === 404) throw new RuntimeException('Repository o cartella non trovati: controlla github_repo, github_cartella e github_ramo in config.php.');
    if ($code < 200 || $code >= 300) throw new RuntimeException("Errore GitHub $code.");
    return $body;
}
function elenco(string $cartella = ''): array {
    $repo = cfg('github_repo'); $ramo = rawurlencode(cfg('github_ramo', 'main'));
    $base = trim((string)cfg('github_cartella', ''), '/');
    $perc = trim($base . '/' . $cartella, '/');
    $voci = json_decode(github_get("https://api.github.com/repos/$repo/contents/" . str_replace('%2F', '/', rawurlencode($perc)) . "?ref=$ramo"), true);
    if (!is_array($voci)) throw new RuntimeException('Risposta di GitHub non valida.');
    $out = [];
    foreach ($voci as $v) {
        $rel = ltrim(substr($v['path'], strlen($base)), '/');
        if ($v['type'] === 'file') $out[$rel] = $v['sha'];
        elseif ($v['type'] === 'dir') $out += elenco($rel);
    }
    return $out;
}
function sha_locale(string $f): ?string {
    if (!is_file($f)) return null;
    $c = file_get_contents($f);
    return sha1('blob ' . strlen($c) . "\0" . $c);
}
function controlla(): array {
    if (!github_configurato()) throw new RuntimeException('GitHub non è configurato: manca config.php (o github_token).');
    $diff = [];
    foreach (elenco() as $rel => $sha) {
        if (protetto($rel)) continue;
        $loc = __DIR__ . '/' . $rel;
        $s = sha_locale($loc);
        if ($s !== $sha) $diff[] = ['file' => $rel, 'stato' => $s === null ? 'nuovo' : 'aggiornato'];
    }
    return $diff;
}
function aggiorna(): array {
    $diff = controlla();
    if (!$diff) return ['fatti' => [], 'backup' => ''];
    $repo = cfg('github_repo'); $ramo = rawurlencode(cfg('github_ramo', 'main')); $base = trim((string)cfg('github_cartella', ''), '/');
    $cont = [];
    foreach ($diff as $d) {
        $perc = trim($base . '/' . $d['file'], '/');
        $cont[$d['file']] = github_get("https://api.github.com/repos/$repo/contents/" . str_replace('%2F', '/', rawurlencode($perc)) . "?ref=$ramo", true);
    }
    foreach ($cont as $rel => $c) {
        if (str_ends_with($rel, '.php') && !str_starts_with(ltrim($c), '<?php')) throw new RuntimeException("Il file $rel scaricato non sembra valido: aggiornamento annullato.");
    }
    $cart = 'backup/' . date('Ymd-His'); $dirB = __DIR__ . '/' . $cart;
    if (!is_dir(__DIR__ . '/backup')) { @mkdir(__DIR__ . '/backup', 0755, true); file_put_contents(__DIR__ . '/backup/.htaccess', "Require all denied\n"); }
    foreach ($cont as $rel => $c) {
        $loc = __DIR__ . '/' . $rel;
        if (is_file($loc)) {
            $dest = $dirB . '/' . $rel; @mkdir(dirname($dest), 0755, true);
            if (!copy($loc, $dest)) throw new RuntimeException("Non riesco a fare la copia di sicurezza di $rel: aggiornamento annullato.");
        }
    }
    $fatti = [];
    foreach ($cont as $rel => $c) {
        $loc = __DIR__ . '/' . $rel; @mkdir(dirname($loc), 0755, true);
        $tmp = $loc . '.tmp-' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $c) === false || !rename($tmp, $loc)) {
            @unlink($tmp);
            throw new RuntimeException("Errore nella scrittura di $rel. Già aggiornati: " . implode(', ', $fatti) . ". Copie in $cart.");
        }
        $fatti[] = $rel;
    }
    return ['fatti' => $fatti, 'backup' => is_dir($dirB) ? $cart : ''];
}

/* modalità JSON: usata dalla sezione Service dentro l'app */
if (isset($_GET['json'])) {
    header('Content-Type: application/json; charset=utf-8');
    $out = function (array $a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    $az = (string)($_POST['az'] ?? $_GET['az'] ?? 'versione');
    $reg = is_file(__DIR__ . '/aggiornamenti.json') ? json_decode((string)file_get_contents(__DIR__ . '/aggiornamenti.json'), true) : [];
    if (!is_array($reg)) $reg = [];
    if ($az === 'versione') $out(['ok' => true, 'versione' => versione_installata(), 'registro' => array_slice($reg, 0, 8)]);
    $pwc = (string)cfg('password_amministrazione', '');
    $pw = (string)($_POST['pw'] ?? '');
    if ($pwc === '' || $pwc === 'CAMBIAMI') $out(['ok' => false, 'error' => 'Imposta password_amministrazione in config.php sul sito.']);
    if (!hash_equals($pwc, $pw)) { sleep(1); $out(['ok' => false, 'error' => 'Password errata.']); }
    try {
        if ($az === 'aggiorna') { $r = aggiorna(); $out(['ok' => true, 'fatti' => $r['fatti'], 'backup' => $r['backup'], 'versione' => versione_installata()]); }
        $out(['ok' => true, 'diff' => controlla()]);
    } catch (Throwable $e) { $out(['ok' => false, 'error' => $e->getMessage()]); }
}

$msg = ''; $err = ''; $diff = null; $res = null;
$pwCfg = (string)cfg('password_amministrazione', '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pw = (string)($_POST['pw'] ?? '');
    if ($pwCfg === '' || $pwCfg === 'CAMBIAMI' || !hash_equals($pwCfg, $pw)) {
        sleep(1);
        $err = ($pwCfg === '' || $pwCfg === 'CAMBIAMI') ? 'Imposta password_amministrazione in config.php.' : 'Password errata.';
    } else {
        try {
            if (($_POST['az'] ?? '') === 'aggiorna') $res = aggiorna();
            else $diff = controlla();
        } catch (Throwable $e) { $err = $e->getMessage(); }
    }
}
?><!doctype html>
<html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Video Guestbook · Aggiornamenti</title>
<style>body{font:16px/1.4 system-ui,sans-serif;background:#0d0d0f;color:#f4ead2;margin:0;padding:20px;max-width:520px;margin:auto}
h1{font-size:22px}input,button{font:inherit;padding:12px;border-radius:10px;border:0;width:100%;box-sizing:border-box;margin:6px 0}
button{background:#c9a45c;color:#0d0d0f;font-weight:700}.ok{background:#2a2a2e;padding:12px;border-radius:10px}.er{background:#7a1f1a;padding:12px;border-radius:10px}
li{margin:4px 0}small{opacity:.75}a{color:#c9a45c}</style></head><body>
<h1>Video Guestbook · Aggiornamenti</h1>
<p><small>Versione installata: <?= esc(versione_installata()) ?></small></p>
<?php if ($err): ?><p class="er"><?= esc($err) ?></p><?php endif; ?>
<?php if ($res !== null): ?>
  <p class="ok"><?= $res['fatti'] ? 'Aggiornati ' . count($res['fatti']) . ' file: ' . esc(implode(', ', $res['fatti'])) . '.' : 'Era già tutto aggiornato.' ?>
  <?php if ($res['backup']): ?><br><small>Copia dei file precedenti in <?= esc($res['backup']) ?>.</small><?php endif; ?></p>
  <p>Ora apri l'app e tocca <b>Aggiorna app</b>.</p>
<?php elseif (is_array($diff)): ?>
  <?php if (!$diff): ?><p class="ok">Nessun aggiornamento: il sito è già all'ultima versione.</p>
  <?php else: ?><p class="ok">Da installare (<?= count($diff) ?>):</p><ul><?php foreach ($diff as $d): ?><li><?= esc($d['file']) ?> <small>(<?= esc($d['stato']) ?>)</small></li><?php endforeach; ?></ul>
  <form method="post"><input type="hidden" name="az" value="aggiorna"><input type="password" name="pw" placeholder="Password amministrazione" required><button>Aggiorna da GitHub</button></form>
  <?php endif; ?>
<?php else: ?>
  <form method="post"><input type="password" name="pw" placeholder="Password amministrazione" required autocomplete="current-password"><button>Controlla aggiornamenti</button></form>
<?php endif; ?>
<p><a href="index.html">← Torna all'app</a></p>
</body></html>
