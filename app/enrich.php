<?php
// Arricchimento della pagina: bandiere e nomi degli AS, marcatore ASPA, validità ROA,
// significato delle community. Tooltip solo HTML+CSS (niente JavaScript, CSP intatta):
// compaiono al passaggio del mouse e al tocco/focus. Ogni testo passa da h().
declare(strict_types=1);

/** Community ben note (RFC 1997, 3765, 7611, 7999, 8326, 9494), nel formato numerico e con il nome Junos. */
const LG_WELL_KNOWN = [
    'no-export'           => 'Well-known NO_EXPORT (RFC 1997): not advertised outside the AS or confederation.',
    '65535:65281'         => 'Well-known NO_EXPORT (RFC 1997): not advertised outside the AS or confederation.',
    'no-advertise'        => 'Well-known NO_ADVERTISE (RFC 1997): not advertised to any BGP peer.',
    '65535:65282'         => 'Well-known NO_ADVERTISE (RFC 1997): not advertised to any BGP peer.',
    'no-export-subconfed' => 'Well-known NO_EXPORT_SUBCONFED (RFC 1997): not advertised to external peers.',
    '65535:65283'         => 'Well-known NO_EXPORT_SUBCONFED (RFC 1997): not advertised to external peers.',
    'no-peer'             => 'Well-known NOPEER (RFC 3765): not to be advertised to bilateral peers.',
    '65535:65284'         => 'Well-known NOPEER (RFC 3765): not to be advertised to bilateral peers.',
    'graceful-shutdown'   => 'Well-known GRACEFUL_SHUTDOWN (RFC 8326): the session is being shut down gracefully.',
    '65535:0'             => 'Well-known GRACEFUL_SHUTDOWN (RFC 8326): the session is being shut down gracefully.',
    'accept-own'          => 'Well-known ACCEPT_OWN (RFC 7611).',
    '65535:1'             => 'Well-known ACCEPT_OWN (RFC 7611).',
    'llgr-stale'          => 'Well-known LLGR_STALE (RFC 9494): route kept as stale during long-lived graceful restart.',
    '65535:6'             => 'Well-known LLGR_STALE (RFC 9494): route kept as stale during long-lived graceful restart.',
    'no-llgr'             => 'Well-known NO_LLGR (RFC 9494): not to be retained during long-lived graceful restart.',
    '65535:7'             => 'Well-known NO_LLGR (RFC 9494): not to be retained during long-lived graceful restart.',
    'blackhole'           => 'Well-known BLACKHOLE (RFC 7999): the neighbour is asked to drop traffic to this prefix.',
    '65535:666'           => 'Well-known BLACKHOLE (RFC 7999): the neighbour is asked to drop traffic to this prefix.',
];

/** Le ricerche in uso (lg_enrich_default), sostituibili nei test con lg_enrich($finte). */
function lg_enrich(?array $set = null): array
{
    static $x = null;
    if ($set !== null) {
        $x = $set;
    }
    return $x ??= lg_enrich_default();
}

/** Id unico per un tooltip nella pagina. */
function lg_tip_id(): string
{
    static $n = 0;
    return 'tt' . (++$n);
}

/**
 * Tooltip CSS: $inner è già HTML, le righe sono testo semplice. Il testo è collegato con
 * aria-describedby, così i lettori di schermo lo leggono anche se è nascosto (WCAG 1.3.1, 4.1.2).
 * $id = null: id nuovo; un segnaposto serve a lg_render_asn, che rimette un id unico a ogni uso.
 */
function lg_tip(string $inner, array $lines, string $cls = '', ?string $id = null): string
{
    $id ??= lg_tip_id();
    $tt = implode('<br>', array_map(fn($l) => h((string)$l), $lines));
    return '<span class="tip ' . h($cls) . '" tabindex="0" aria-describedby="' . $id . '">' . $inner
        . '<span class="tt" id="' . $id . '" role="tooltip">' . $tt . '</span></span>';
}

function lg_country_name(string $cc): string
{
    if ($cc === '') {
        return '';
    }
    if (class_exists('Locale')) {
        $n = (string)Locale::getDisplayRegion('-' . $cc, 'en');
        if ($n !== '' && strtoupper($n) !== $cc) {
            return $n;
        }
    }
    return $cc;
}

function lg_flag_html(string $cc): string
{
    $cc = strtolower($cc);
    if (!preg_match('/^[a-z]{2}$/D', $cc) || !is_file(lg_cfg()['flags_dir'] . '/' . $cc . '.svg')) {
        return '';
    }
    return '<img class="flag" src="/flags/' . $cc . '.svg" alt="" width="16" height="12">';
}

/** Un numero di AS con bandiera, marcatore ASPA e tooltip (nome, paese di registrazione, ASPA). */
function lg_render_asn(int $asn): string
{
    static $memo = [];
    // le ricerche per regex possono ripetere lo stesso AS centinaia di volte: si memorizza l'HTML
    // con un segnaposto e a ogni uso si mette un id nuovo (gli id nella pagina devono essere unici)
    $memo[$asn] ??= lg_render_asn_uncached($asn);
    return str_replace('__TTID__', lg_tip_id(), $memo[$asn]);
}

function lg_render_asn_uncached(int $asn): string
{
    $x = lg_enrich();
    $tip = ['AS' . $asn];
    $flag = $pill = '';
    if (lg_asn_reserved($asn)) {
        $tip[] = 'Private or reserved AS number.';
    } else {
        $info = ($x['asinfo'])($asn);
        if ($info !== null) {
            $tip[0] .= ' — ' . lg_clean_text($info['name'], 120);
            if ($info['cc'] !== '') {
                $tip[] = 'Registered in ' . lg_country_name($info['cc']) . ' (' . $info['cc'] . ').';
                $flag = lg_flag_html($info['cc']);
            }
        }
        $a = ($x['aspa'])($asn);
        if ($a === null) {
            $tip[] = 'ASPA: not checked (RPKI data unavailable).';
            $pill = '<span class="pill nc">ASPA?<span class="sr"> not checked</span></span>';
        } elseif ($a === false) {
            $tip[] = 'ASPA: none published.';
            $pill = '<span class="pill no">ASPA<span class="sr"> none</span></span>';
        } else {
            $a = array_values(array_filter($a, fn($p) => $p > 0)); // AS0 = nessun fornitore
            $prov = $a ? implode(', ', array_map(fn($p) => 'AS' . $p, array_slice($a, 0, 12))) . (count($a) > 12 ? ', …' : '')
                : 'none (AS0: no upstream providers)';
            $tip[] = 'ASPA published. Authorized providers: ' . $prov . '.';
            $pill = '<span class="pill ok">ASPA<span class="sr"> published</span></span>';
        }
    }
    return lg_tip($flag . '<span class="n">' . $asn . '</span>' . $pill, $tip, 'asn', '__TTID__');
}

/** AS path con un elemento per AS; il codice d'origine in fondo ha un tooltip, gli AS set restano testo. */
function lg_render_aspath(string $aspath): string
{
    if ($aspath === '' || $aspath === 'I') {
        return '<span class="aspath">' . lg_render_asn(lg_asn()) . ' <span class="muted">(internal)</span></span>';
    }
    $out = [];
    $toks = preg_split('/\s+/', trim($aspath)) ?: [];
    $last = array_key_last($toks);
    foreach ($toks as $k => $tok) {
        if (preg_match('/^[0-9]{1,10}$/D', $tok)) {
            $out[] = lg_render_asn((int)$tok);
        } elseif ($k === $last && isset(LG_ORIGIN_CODES[$tok])) {
            $out[] = lg_render_origin_code($tok);
        } else {
            $out[] = '<span class="muted">' . h($tok) . '</span>';
        }
    }
    return '<span class="aspath">' . implode(' ', $out) . '</span>';
}

/** Codice d'origine BGP in fondo all'AS path di Junos. */
const LG_ORIGIN_CODES = ['I' => 'IGP', 'E' => 'EGP', '?' => 'incomplete'];

/** Il codice d'origine con il suo significato: la «I» di IGP non va scambiata per «invalid». */
function lg_render_origin_code(string $code): string
{
    return lg_tip('<span class="n">' . h($code) . '</span>',
        ['BGP origin attribute: ' . LG_ORIGIN_CODES[$code] . '.', 'It is not an RPKI state.'], 'orig');
}

/** AS d'origine: l'ultimo AS del percorso; null per percorsi interni o che finiscono con un AS set. */
function lg_origin_as(string $aspath): ?int
{
    $toks = preg_split('/\s+/', trim($aspath)) ?: [];
    while ($toks && in_array(end($toks), ['I', 'E', '?'], true)) {
        array_pop($toks);
    }
    $last = end($toks);
    return is_string($last) && preg_match('/^[0-9]{1,10}$/D', $last) ? (int)$last : null;
}

function lg_vrp_lines(array $list): array
{
    return array_map(fn($v) => 'AS' . $v['asn'] . ' ' . $v['prefix'] . ' max /' . $v['max'], $list);
}

/** Colonna ROA: copertura e validità per l'origine, dal Routinator di AS59715. */
function lg_render_roa(string $prefix, array $e): string
{
    $origin = lg_origin_as($e['aspath']);
    if (lg_is_blackhole($e) || $origin === null) {
        $why = lg_is_blackhole($e) || $e['aspath'] === '' || $e['aspath'] === 'I'
            ? 'Internal route, not announced to the Internet: no ROA check.'
            : 'The path ends with an AS set: no ROA check.';
        return lg_tip('<span class="muted">—</span>', [$why], 'roa');
    }
    $r = (lg_enrich()['roa'])($prefix, $origin);
    if ($r === null) {
        return lg_tip('<span class="pill nc">not checked</span>', [rtrim(lg_rpki_unanswered(), '.') . ': ROA not checked.'], 'roa');
    }
    $all = array_merge($r['matched'], $r['unmatched_as'], $r['unmatched_length']);
    if ($r['state'] === 'valid') {
        return lg_tip('<span class="pill ok">valid</span>',
            array_merge(["A ROA covers $prefix and authorizes AS$origin.", 'Matching ROAs:'], lg_vrp_lines($r['matched'])), 'roa');
    }
    if ($r['state'] === 'invalid') {
        $len = false;
        foreach ($r['unmatched_length'] as $v) {
            $len = $len || $v['asn'] === $origin;
        }
        $why = $len ? "A ROA authorizes AS$origin, but not for a prefix this specific (maxLength)."
            : "ROAs cover $prefix, but none authorizes AS$origin.";
        return lg_tip('<span class="pill bad">invalid</span>', array_merge([$why, 'Covering ROAs:'], lg_vrp_lines($all)), 'roa');
    }
    return lg_tip('<span class="pill nr">no ROA</span>', ["No ROA covers $prefix."], 'roa');
}

/**
 * Verifica ASPA di un AS path (draft-ietf-sidrops-aspa-verification), come la fa BIRD 3 con aspa_check_downstream
 * e aspa_check_upstream: provata sugli stessi cammini e sulle stesse ASPA di BIRD (tests/aspa.php).
 * Il cammino è quello ricevuto: il primo AS è il vicino, l'ultimo l'origine; un codice d'origine finale (I, E, ?)
 * si ignora. $down: verifica a valle (cammino ricevuto da un fornitore); null = si decide dal primo AS, a valle
 * se è tra i fornitori dichiarati nell'ASPA della nostra rete. $aspa(asn): array di fornitori (0 = nessuno),
 * false = nessun ASPA, null = dati non disponibili.
 * Restituisce null se non si può verificare, altrimenti ['state' => valid|invalid|unknown, 'down' => bool,
 * 'no' => [[cliente, fornitore], ...] (salti negati che decidono un invalid), 'none' => [AS senza ASPA]].
 */
function lg_aspa_check(string $aspath, ?callable $aspa = null, ?bool $down = null): ?array
{
    $aspa ??= lg_enrich()['aspa'];
    $toks = preg_split('/\s+/', trim($aspath)) ?: [];
    if ($toks && isset(LG_ORIGIN_CODES[end($toks)])) {
        array_pop($toks);
    }
    if (!$toks || $toks === ['']) {
        return null;
    }
    $set = false;
    foreach ($toks as $t) {
        if (str_contains($t, '{') || str_contains($t, '}')) {
            $set = true;
        } elseif (!preg_match('/^[0-9]{1,10}$/D', $t)) {
            return null; // forma sconosciuta (confederazioni, testo): non si verifica
        }
    }
    $memo = [];
    $prov = function (int $as) use ($aspa, &$memo): array|false|null {
        return array_key_exists($as, $memo) ? $memo[$as] : ($memo[$as] = $aspa($as));
    };
    if ($set) {
        // un AS set rende invalid il cammino in tutte e due le verifiche
        return ['state' => 'invalid', 'down' => (bool)$down, 'no' => [], 'none' => [], 'set' => true];
    }
    if ($down === null) {
        $ours = $prov(lg_asn());
        if ($ours === null) {
            return null;
        }
        $down = $ours !== false && in_array((int)$toks[0], $ours, true);
    }
    // dall'origine al vicino, senza le ripetizioni (prepend)
    $p = [];
    foreach (array_reverse($toks) as $t) {
        if (!$p || end($p) !== (int)$t) {
            $p[] = (int)$t;
        }
    }
    $n = count($p);
    // esito del salto cliente → fornitore: 'yes', 'no' (l'ASPA del cliente non lo elenca), 'none' (nessun ASPA)
    $hop = function (int $cust, int $provider) use ($prov): ?string {
        $a = $prov($cust);
        if ($a === null) {
            return null;
        }
        return $a === false ? 'none' : (in_array($provider, $a, true) ? 'yes' : 'no');
    };
    $up = [];   // salti in salita: $up[$i] = hop(p[i], p[i+1])
    $dn = [];   // salti in discesa visti dal vicino: $dn[$k] = hop(p[n-1-k], p[n-2-k])
    for ($i = 0; $i < $n - 1; $i++) {
        $up[$i] = $hop($p[$i], $p[$i + 1]);
        $dn[$i] = $hop($p[$n - 1 - $i], $p[$n - 2 - $i]);
        if ($up[$i] === null || $dn[$i] === null) {
            return null;
        }
    }
    $none = [];
    foreach ($p as $as) {
        if ($prov($as) === false) {
            $none[] = $as;
        }
    }
    $first = fn(array $hops, array $bad): int => ($k = array_search(true, array_map(fn($h) => in_array($h, $bad, true), $hops), true)) === false ? $n : $k + 1;
    if (!$down) {
        $maxUp = $first($up, ['no']);
        $minUp = $first($up, ['no', 'none']);
        $state = $n === 1 || $minUp >= $n ? 'valid' : ($maxUp < $n ? 'invalid' : 'unknown');
        $no = $state === 'invalid' ? [[$p[$maxUp - 1], $p[$maxUp]]] : [];
        return ['state' => $state, 'down' => false, 'no' => $no, 'none' => $none, 'set' => false];
    }
    if ($n <= 2) {
        return ['state' => 'valid', 'down' => true, 'no' => [], 'none' => $none, 'set' => false];
    }
    $maxUp = $first($up, ['no']);
    $minUp = $first($up, ['no', 'none']);
    $maxDown = $first($dn, ['no']);
    $minDown = $first($dn, ['no', 'none']);
    if ($maxUp + $maxDown < $n) {
        $no = [[$p[$maxUp - 1], $p[$maxUp]], [$p[$n - $maxDown], $p[$n - 1 - $maxDown]]];
        return ['state' => 'invalid', 'down' => true, 'no' => $no, 'none' => $none, 'set' => false];
    }
    return ['state' => $minUp + $minDown < $n ? 'unknown' : 'valid', 'down' => true, 'no' => [], 'none' => $none, 'set' => false];
}

/** Riga «ASPA (path)»: la verifica del looking glass, non quella del router. */
function lg_render_aspa_path(array $e): string
{
    $note = 'Checked by this looking glass against the published ASPA objects; it is not the router\'s own verdict.';
    if ($e['aspath'] === '' || $e['aspath'] === 'I') {
        return lg_tip('<span class="muted">—</span>', ['Internal route, not received from another network: no ASPA check.'], 'roa');
    }
    $r = lg_aspa_check($e['aspath']);
    if ($r === null) {
        return lg_tip('<span class="pill nc">not checked</span>', ['ASPA data unavailable for this path: not checked.'], 'roa');
    }
    $how = $r['down'] ? 'Received from an upstream provider of ' . lg_as() . ': the path may go up from the origin and then down.'
        : 'Received from a network that is not an upstream provider of ' . lg_as() . ': every hop must go up from the origin.';
    if ($r['set']) {
        return lg_tip('<span class="pill bad">invalid</span>', ['The path contains an AS set, which ASPA verification always treats as invalid.', $note], 'roa');
    }
    if ($r['state'] === 'valid') {
        return lg_tip('<span class="pill ok">valid</span>', ['The path matches the ASPA objects of the networks along it: it climbs from the origin through declared providers'
            . ($r['down'] ? ' and then comes down through declared customers.' : '.'), $how, $note], 'roa');
    }
    $noAspa = $r['none'] ? 'Without ASPA: ' . implode(', ', array_map(fn($a) => 'AS' . $a, array_slice($r['none'], 0, 8))) . (count($r['none']) > 8 ? ', …' : '') . '.' : null;
    if ($r['state'] === 'unknown') {
        return lg_tip('<span class="pill nr">unknown</span>', array_values(array_filter(['Nothing contradicts the path, but some networks along it publish no ASPA, so it cannot be fully checked.', $noAspa, $how, $note])), 'roa');
    }
    $lines = [];
    foreach ($r['no'] as [$c, $pv]) {
        $lines[] = "AS$c does not list AS$pv among its authorized providers.";
    }
    $lines = array_values(array_unique($lines));
    return lg_tip('<span class="pill bad">invalid</span>', array_merge(
        ['The AS path does not match the providers authorized in ASPA, so the route cannot have spread this way.'], $lines, [$how, $note]), 'roa');
}

/** Significato di una community; per le nostre valgono le stesse regole delle etichette. */
function lg_comm_describe(string $cm, array $e): string
{
    $c = lg_cfg();
    if ($cm === $c['blackhole_community']) {
        return lg_as() . ' blackhole: traffic to this prefix is dropped by the ' . lg_as() . ' ' . lg_one_or_many('router', 'routers') . '.';
    }
    if ($cm === ($c['aspa_drop_community'] ?? '') && lg_is_aspa_drop($e)) {
        return lg_as() . ' ASPA filter: every path ' . lg_as() . ' receives for this prefix from its upstream providers is ASPA-invalid, so traffic to it is dropped.';
    }
    $feed = lg_entry_feed_label($e, $cm);
    if ($feed !== null) {
        return lg_as() . ' blackhole source: ' . $feed . '.';
    }
    if (str_starts_with($cm, lg_asn() . ':')) {
        return lg_as() . ' internal community.';
    }
    if (isset(LG_WELL_KNOWN[$cm])) {
        return LG_WELL_KNOWN[$cm];
    }
    if (preg_match('/^origin-validation(?:-state)?[:-](valid|invalid|unknown|not-found)$/D', $cm, $m)) {
        return 'Origin validation state extended community (RFC 8097): ' . $m[1] . '.';
    }
    $x = lg_enrich();
    $d = ($x['comm'])($cm);
    if ($d !== null) {
        return lg_clean_text($d) . ' (NLNOG community dictionary)';
    }
    if (preg_match('/^([0-9]{1,10}):/', $cm, $m)) {
        $info = lg_asn_reserved((int)$m[1]) ? null : ($x['asinfo'])((int)$m[1]);
        return 'Community of AS' . $m[1] . ($info !== null ? ' (' . lg_clean_text($info['name'], 80) . ')' : '')
            . ': no public description available.';
    }
    return 'No description available.';
}

function lg_render_sources(): string
{
    $s = (lg_enrich()['sources'])();
    $asn = isset($s['asn']) && ctype_digit((string)$s['asn']) ? gmdate('Y-m-d', (int)$s['asn']) : 'not available';
    $aspa = isset($s['aspa']) && $s['aspa'] !== '' ? lg_clean_text((string)$s['aspa'], 40) : 'not available';
    // il validatore pubblico non dice a quando risalgono i suoi dati: per quello si mostra quando l'elenco è stato letto
    $read = isset($s['aspa_fetched']) && ctype_digit((string)$s['aspa_fetched']) ? gmdate('Y-m-d H:i', (int)$s['aspa_fetched']) . ' UTC' : 'not available';
    $rpki = match (lg_rpki_source()['kind']) {
        'own'    => 'ROA and ASPA: ' . lg_rpki_name() . ' (ASPA data of ' . h($aspa) . '). ',
        'public' => 'ROA and ASPA: ' . lg_rpki_name() . ' (ASPA list read on ' . h($read) . '). ',
        default  => 'ROA and ASPA: not checked, this looking glass has no RPKI validator. ',
    };
    return '<p class="small muted">AS names and registration countries: RIPE NCC asn.txt (' . h($asn) . '). '
        . $rpki
        . 'Community descriptions: ' . lg_as() . ', IETF well-known communities and the NLNOG community dictionary (ISC licence). '
        . 'Flags: flag-icons (MIT licence).</p>';
}
