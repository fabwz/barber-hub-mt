<?php
// Proveedor de IA FALSO para la prueba de concepto. No contacta ningún servicio externo.
// Control:  GET /__mode/fast|slow|429   GET /__stats   GET /__reset
// Cualquier otra ruta se trata como generateContent.
set_time_limit(0);
const STATE = '/tmp/fake_state.json';
const SLOW_SECONDS = 20;

function state(callable $change): mixed {
    $fp = fopen(STATE, 'c+');
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $s = $raw ? json_decode($raw, true) : ['mode' => 'fast', 'started' => 0, 'finished' => 0, 'log' => []];
    $result = $change($s);
    ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($s));
    flock($fp, LOCK_UN); fclose($fp);
    return $result;
}

function out(int $code, array $body): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (preg_match('#^/__mode/(fast|slow|429)$#', $path, $m)) {
    state(function (array &$s) use ($m) { $s['mode'] = $m[1]; });
    out(200, ['mode' => $m[1]]);
    return;
}
if ($path === '/__reset') {
    state(function (array &$s) { $s = ['mode' => 'fast', 'started' => 0, 'finished' => 0, 'log' => []]; });
    out(200, ['reset' => true]);
    return;
}
if ($path === '/__stats') {
    out(200, state(fn (array &$s) => $s));
    return;
}

$now = microtime(true);
$key = $_SERVER['HTTP_X_GOOG_API_KEY'] ?? '(sin clave)';
$mode = state(function (array &$s) use ($now, $path, $key) {
    $s['started']++;
    $s['log'][] = ['t_inicio' => round($now, 3), 'modo' => $s['mode'], 'ruta' => $path, 'clave' => $key];
    return $s['mode'];
});

if ($mode === '429') {
    out(429, ['error' => ['code' => 429, 'status' => 'RESOURCE_EXHAUSTED', 'message' => 'cuota agotada (falso)']]);
} else {
    if ($mode === 'slow') {
        sleep(SLOW_SECONDS);
    }
    out(200, ['candidates' => [[
        'content' => ['role' => 'model', 'parts' => [['text' => json_encode(['cliente' => null, 'metodo_pago' => 'efectivo', 'lineas' => [['producto' => 'leche', 'cantidad' => 1]]], JSON_UNESCAPED_UNICODE)]]],
        'finishReason' => 'STOP',
    ]], 'usageMetadata' => ['promptTokenCount' => 500, 'candidatesTokenCount' => 20, 'totalTokenCount' => 520]]);
}

state(function (array &$s) { $s['finished']++; });
