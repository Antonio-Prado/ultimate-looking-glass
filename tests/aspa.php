<?php
// Verifica ASPA del looking glass contro BIRD: php tests/aspa.php
// tests/aspa-rif/percorsi.tsv: cammini ricevuti dai transiti con il verdetto di BIRD 3.4.1 (aspa_check_downstream),
// presi l'8/12/2026 alle 12:43 sul BIRD che riceve i cammini dei transiti; aspa.json: le ASPA del Routinator di
// AS59715 nello stesso momento (identiche, oggetto per oggetto, alla tabella ASPA di BIRD). Ogni verdetto deve coincidere.
declare(strict_types=1);

$tmp = sys_get_temp_dir() . '/lgtest-' . bin2hex(random_bytes(4));
mkdir($tmp . '/var', 0700, true);
putenv('LG_BASE=' . $tmp);
require __DIR__ . '/../app/lg.php';
lg_cfg(require __DIR__ . '/config.php');

$dir = __DIR__ . '/aspa-rif';
$set = lg_parse_aspa_json((string)file_get_contents("$dir/aspa.json"));
if ($set === null || count($set['aspas']) < 4000) {
    fwrite(STDERR, "ASPA di riferimento illeggibili\n");
    exit(2);
}
$aspas = $set['aspas'];
$aspa = fn(int $as): array|false => $aspas[$as] ?? false;

$n = $bad = 0;
$by = [];
$examples = [];
foreach (file("$dir/percorsi.tsv", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    [$want, $path] = explode("\t", $line, 2);
    $r = lg_aspa_check($path, $aspa, true);
    $got = $r['state'] ?? 'null';
    $n++;
    $by[$want] = ($by[$want] ?? 0) + 1;
    if ($got !== $want) {
        $bad++;
        if (count($examples) < 15) {
            $examples[] = "BIRD $want, looking glass $got: $path";
        }
    }
}
ksort($by);
echo "cammini: $n (", implode(', ', array_map(fn($k, $v) => "$v $k", array_keys($by), $by)), ")\n";
foreach ($examples as $x) {
    echo "  DIVERSO $x\n";
}

// casi piccoli scritti a mano, con ASPA finte: 1 → [2], 2 → [3], 3 senza ASPA, 4 → [0] (nessun fornitore)
$f = fn(int $as): array|false|null => match ($as) { 1 => [2], 2 => [3], 4 => [0], 99 => null, default => false };
$cases = [
    ['2 1', true, 'valid'], ['3 2 1', true, 'valid'], ['5 3 2 1', true, 'valid'],      // salita completa
    ['9 8 1', true, 'unknown'], ['2 2 2 1 1 I', true, 'valid'],                         // prepend ignorati
    ['4 7 1', true, 'invalid'], ['7 4 1', true, 'unknown'],
    ['2 {7 8} 1', true, 'invalid'], ['1', false, 'valid'], ['2 1', false, 'valid'], ['7 1', false, 'invalid'],
    ['8 7', false, 'unknown'], ['99 1', true, null], ['', true, null], ['I', true, null], ['x 1', true, null],
];
foreach ($cases as [$path, $down, $want]) {
    $r = lg_aspa_check($path, $f, $down);
    $got = $r['state'] ?? null;
    $n++;
    if ($got !== $want) {
        $bad++;
        echo "  DIVERSO caso a mano '$path' ", $down ? 'downstream' : 'upstream', ': atteso ', $want ?? 'null', ', ottenuto ', $got ?? 'null', "\n";
    }
}
echo "$n controlli, $bad diversi.\n";
exec('rm -rf ' . escapeshellarg($tmp));
exit($bad > 0 ? 1 : 0);
