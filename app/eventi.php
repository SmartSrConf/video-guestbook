<?php
/**
 * Video Guestbook - elenco degli eventi condiviso tra i dispositivi (PC, iPad).
 *  GET  -> restituisce gli eventi salvati (data/eventi.json)
 *  POST pw + dati -> salva gli eventi (serve password_amministrazione di config.php)
 * Il PIN è salvato solo come impronta (hash), mai in chiaro.
 * La cartella data/ non viene mai toccata dagli aggiornamenti.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(array $a) { echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

$cfg = is_file(__DIR__ . '/config.php') ? (array)(include __DIR__ . '/config.php') : [];
$dir = __DIR__ . '/data';
$file = $dir . '/eventi.json';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $d = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
    out(['ok' => true, 'dati' => is_array($d) ? $d : null]);
}

$pwc = (string)($cfg['password_amministrazione'] ?? '');
$pw  = (string)($_POST['pw'] ?? '');
if ($pwc === '' || $pwc === 'CAMBIAMI') out(['ok' => false, 'error' => 'Imposta password_amministrazione in config.php sul sito.']);
if (!hash_equals($pwc, $pw)) { sleep(1); out(['ok' => false, 'error' => 'Password del sito errata.']); }

$raw = (string)($_POST['dati'] ?? '');
if (strlen($raw) > 8 * 1024 * 1024) out(['ok' => false, 'error' => 'Dati troppo grandi (loghi troppo pesanti?).']);
$d = json_decode($raw, true);
if (!is_array($d) || !isset($d['eventi']) || !is_array($d['eventi'])) out(['ok' => false, 'error' => 'Dati non validi.']);

if (!is_dir($dir)) {
    if (!@mkdir($dir, 0755, true)) out(['ok' => false, 'error' => 'Non riesco a creare la cartella data sul sito.']);
}
if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");

if (is_file($file)) @copy($file, $dir . '/eventi.precedente.json');
$tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
if (file_put_contents($tmp, json_encode($d, JSON_UNESCAPED_UNICODE)) === false || !rename($tmp, $file)) {
    @unlink($tmp);
    out(['ok' => false, 'error' => 'Non riesco a salvare gli eventi sul sito.']);
}
out(['ok' => true, 'aggiornato' => $d['aggiornato'] ?? null]);
