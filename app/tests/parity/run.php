<?php
/**
 * Replays every scenario against the gateway at http://web.
 *   run.php record   writes baseline.json; run it on the code before a change
 *   run.php compare  fails if any response differs from baseline.json; run it on the changed code
 * Full responses go to output/<mode>/ so that a difference can be inspected with diff.
 * A second argument limits the run to scenarios whose name contains it.
 */

require __DIR__ . '/GatewayClient.php';

[$mode, $nameFilter] = [$argv[1], $argv[2] ?? ''];
$scenarios = require __DIR__ . '/scenarios.php';
$baselineFile = __DIR__ . '/baseline.json';
$outputDirectory = __DIR__ . "/output/$mode";
exec('rm -rf ' . escapeshellarg($outputDirectory));
mkdir($outputDirectory, 0777, true);

/** Removes what legitimately differs between two runs: clocks, random codes and host names of containers. */
function withoutVolatileParts(string $text): string
{
    $year = '20(?:2[5-9]|[3-9]\d)';
    return preg_replace([
        '/(?<!\d)1[7-9]\d{8}(?:\d{3})?(?!\d)/',
        "/$year-\d\d-\d\d[ T]?\d\d:\d\d:\d\d/",
        "/\b(\w{3}) \w{3} +\d+ \d\d:\d\d:\d\d( \w+)? $year/",
        "/\d+\/\d+\/$year,? \d+:\d+(:\d+)?( [AP]M)?/",
        '/(code=|name="code" type="hidden" value=")[0-9a-f]{13}\b/',
        '/_\d{8}_\d{6}\b/',
    ], ['EPOCH', 'DATE', 'DATE', 'DATE', '$1CODE', '_STAMP'], $text);
}

/** The page without scripts, styles and layout whitespace; links, forms and fields are kept. */
function contentOf(string $body): string
{
    $body = preg_replace('#<(script|style)\b.*?</\1>|<!--.*?-->|<link\b[^>]*>|<meta\b[^>]*>|<input type="hidden" name="_token"[^>]*>#si', '', $body);
    $body = preg_replace('/\s+/', ' ', $body);
    // An apostrophe or accented letter may be printed as itself or as an entity.
    $body = preg_replace_callback('/&(?!amp;|lt;|gt;|quot;)\w+;/', fn ($entity) => html_entity_decode($entity[0]), str_replace('&#039;', "'", $body));
    return trim(preg_replace('/> ?</', ">\n<", $body));
}

function recordOf(array $response): array
{
    // Nobody sees the body of a redirect, and the wording of an error page is the framework's.
    $isBodyShown = $response['status'] < 300 || $response['status'] === 404;
    $isHtml = str_starts_with((string) $response['type'], 'text/html');
    $content = withoutVolatileParts(!$isBodyShown ? '' : ($isHtml ? contentOf($response['body']) : $response['body']));
    preg_match_all('#<(title|h[1-4])\b[^>]*>(.*?)</\1>#s', $content, $headings);
    return array_filter([
        'status' => $response['status'],
        'location' => withoutVolatileParts((string) $response['location']),
        'type' => $isBodyShown ? str_replace('; ', ';', strtolower((string) $response['type'])) : null,
        'disposition' => str_replace('"', '', (string) $response['disposition']),
        'headings' => implode(' | ', array_filter(array_map(fn ($text) => trim(preg_replace('/\s+/', ' ', strip_tags($text))), $headings[2]))),
        'content' => $content,
        'thrift' => array_map(fn ($call) => "{$call['call']} {$call['bytes']} " . withoutVolatileParts(json_encode($call['arguments'], JSON_UNESCAPED_SLASHES)), $response['thrift']),
        'keycloak' => array_map(fn ($call) => withoutVolatileParts("{$call['call']} {$call['authorization']} {$call['body']}"), $response['keycloak']),
        'mail' => array_map(fn ($mail) => withoutVolatileParts(json_encode($mail, JSON_UNESCAPED_SLASHES)), $response['mail']),
    ]);
}

/** What baseline.json keeps: hashes stand for long values. */
function hashLongValues(array $record): array
{
    if (isset($record['content'])) {
        $record['content'] = strlen($record['content']) . ' ' . md5($record['content']);
    }
    foreach (['thrift', 'keycloak', 'mail'] as $backend) {
        if (isset($record[$backend])) {
            $record[$backend] = array_map(fn ($call) => preg_replace('/^(\S+ \S+).*/s', '$1', $call) . ' ' . substr(md5($call), 0, 8), $record[$backend]);
        }
    }
    return $record;
}

$client = new GatewayClient('http://web');
$records = [];
foreach ($scenarios as $name => $scenario) {
    if (!str_contains($name, $nameFilter)) {
        continue;
    }
    $client->startScenario($name, $scenario['config'] ?? []);
    foreach ($scenario['steps'] as $index => $step) {
        if (is_callable($step)) {
            $step();
            continue;
        }
        [$method, $path, $parameters, $options] = $step + [2 => [], 3 => []];
        $record = recordOf($response = $client->send($method, $path, $parameters, $options));
        $key = sprintf('%s #%02d %s %s', $name, $index, $method, $path);
        $file = "$outputDirectory/" . preg_replace('/[^\w#.-]+/', '_', $key);
        file_put_contents("$file.txt", print_r($record, true));
        file_put_contents("$file.raw.html", $response['body']);
        $records[$key] = hashLongValues($record);
    }
}

if (!$records) {
    fwrite(STDERR, "No scenario matches '$nameFilter'\n");
    exit(1);
}

$json = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
file_put_contents("$outputDirectory/records.json", $json);
$countByStatus = array_count_values(array_column($records, 'status'));
ksort($countByStatus);
echo count($records), ' responses, by status: ', json_encode($countByStatus), "\n";

if ($mode === 'record') {
    if ($nameFilter === '') {
        file_put_contents($baselineFile, "$json\n");
    }
    exit;
}

$baseline = json_decode(file_get_contents($baselineFile), true);
$differences = [];
foreach ($baseline as $key => $expected) {
    $name = strstr($key, ' #', true);
    if (!str_contains($name, $nameFilter)) {
        continue;
    }
    $actual = $records[$key] ?? ['status' => 'not requested'];
    foreach (array_keys($expected + $actual) as $field) {
        if (($expected[$field] ?? null) !== ($actual[$field] ?? null)) {
            $differences[$key][] = $field . (in_array($field, ['status', 'location']) ? ' ' . json_encode($expected[$field] ?? null) . ' -> ' . json_encode($actual[$field] ?? null) : '');
        }
    }
}
foreach (array_diff_key($records, $nameFilter === '' ? $baseline : $records) as $key => $record) {
    $differences[$key][] = 'not in the baseline';
}
foreach ($differences as $key => $fields) {
    echo "DIFFERS $key: ", implode('; ', $fields), "\n";
}
echo count($differences), " differences\n";
exit($differences ? 1 : 0);
