<?php
/**
 * منصة أثر — رابط الاستقبال المباشر لنتائج المقاييس.
 * يُرسل إليه سكربت جدول الردود عند كل إرسال: hook.php?k=<الرمز>&t=holland|disc|herrmann
 * الجسم JSON: {"email":"..","name":"..","mobile":"..","time":"..","answers":[..]} أو {"scores":{"R":..}}، أو نص CSV برأس أعمدة.
 */
declare(strict_types=1);
require __DIR__ . '/app/boot.php';
header('Content-Type: application/json; charset=UTF-8');
$out = function (int $code, array $d): void { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
if (!installed()) $out(503, ['ok' => false, 'error' => 'not_installed']);
$tok = setting('hook_token');
if ($tok === '' || !hash_equals($tok, (string) ($_GET['k'] ?? ''))) $out(403, ['ok' => false, 'error' => 'bad_token']);
$tool = (string) ($_GET['t'] ?? '');
if (!isset(TOOLS[$tool])) $out(400, ['ok' => false, 'error' => 'bad_tool']);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $out(405, ['ok' => false, 'error' => 'post_only']);
$body = (string) file_get_contents('php://input', false, null, 0, 2 * 1048576);
$j = json_decode($body, true);
try {
    if (is_array($j)) {
        $items = isset($j[0]) && is_array($j[0]) ? $j : [$j];
        $res = ['new' => 0, 'dup' => 0, 'bad' => 0];
        foreach (array_slice($items, 0, 500) as $it) {
            $payload = isset($it['scores']) && is_array($it['scores']) ? ['scores' => $it['scores']] : ['answers' => array_map('strval', (array) ($it['answers'] ?? []))];
            $res[ingest_result($tool, ['email' => (string) ($it['email'] ?? ''), 'name' => (string) ($it['name'] ?? ''), 'mobile' => (string) ($it['mobile'] ?? '')], parse_time((string) ($it['time'] ?? '')), $payload, 'hook')]++;
        }
    } else {
        $res = import_csv($tool, $body, 'hook');
    }
    $out(200, ['ok' => true] + $res);
} catch (Throwable $e) {
    error_log('[athar hook] ' . $e->getMessage());
    $out(500, ['ok' => false, 'error' => 'server']);
}
