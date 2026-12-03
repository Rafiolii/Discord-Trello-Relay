<?php

declare(strict_types=1);

require __DIR__ . '/env.php';

const DISCORD_LIMIT = 1900; // Discord weigert berichten boven 2000 tekens

function formatMessage(array $action): ?string
{
    $who = $action['memberCreator']['fullName'] ?? 'Iemand';
    $card = $action['data']['card']['name'] ?? '';
    $from = $action['data']['listBefore']['name'] ?? null;
    $to = $action['data']['listAfter']['name'] ?? null;

    switch ($action['type'] ?? '') {
        case 'createCard':
            return "🆕 **{$who}** heeft **\"{$card}\"** aangemaakt";

        case 'updateCard':
            if ($from !== null && $to !== null) {
                return "➡️ **{$who}** heeft **\"{$card}\"** verplaatst van *{$from}* naar *{$to}*";
            }
            $done = $action['data']['card']['dueComplete'] ?? null;
            if ($done !== null && array_key_exists('dueComplete', $action['data']['old'] ?? [])) {
                return ($done ? '✅' : '↩️') . " **{$who}** heeft **\"{$card}\"** " . ($done ? 'afgerond' : 'heropend');
            }
            return null;

        case 'commentCard':
            $text = $action['data']['text'] ?? '';
            return "💬 **{$who}** reageerde op **\"{$card}\"**: {$text}";

        case 'archiveCard':
            return "🗄️ **{$who}** heeft **\"{$card}\"** gearchiveerd";

        default:
            return null;
    }
}

function truncate(string $text): string
{
    if (function_exists('mb_strlen') && mb_strlen($text) > DISCORD_LIMIT) {
        return mb_substr($text, 0, DISCORD_LIMIT - 1) . '…';
    }
    return strlen($text) > DISCORD_LIMIT * 2 ? substr($text, 0, DISCORD_LIMIT * 2) : $text;
}

function sendToDiscord(string $message, string $url): void
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['content' => truncate($message)]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    curl_exec($ch);

    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (curl_errno($ch)) {
        error_log('Discord: ' . curl_error($ch));
    } elseif ($status >= 400) {
        error_log("Discord antwoordde met HTTP {$status}");
    }
    curl_close($ch);
}

/**
 * Trello ondertekent elke POST: base64(HMAC-SHA1(body . callbackURL, API-secret)).
 */
function validSignature(string $body, string $callbackUrl, string $secret): bool
{
    $expected = base64_encode(hash_hmac('sha1', $body . $callbackUrl, $secret, true));
    return hash_equals($expected, $_SERVER['HTTP_X_TRELLO_WEBHOOK'] ?? '');
}

$env = loadEnv();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'HEAD' || $method === 'GET') {
    http_response_code(200);
    echo $method === 'GET' ? 'ok' : '';
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    exit;
}

$body = file_get_contents('php://input');
$secret = $env['TRELLO_API_SECRET'] ?? '';
$callbackUrl = $env['TRELLO_CALLBACK_URL'] ?? '';

if ($secret !== '' && $callbackUrl !== '' && !validSignature($body, $callbackUrl, $secret)) {
    http_response_code(401);
    exit;
}

// Trello wacht niet lang; eerst antwoorden, dan pas naar Discord.
http_response_code(200);
echo 'ok';
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}

$action = json_decode($body, true)['action'] ?? null;
$message = is_array($action) ? formatMessage($action) : null;
$discordUrl = $env['DISCORD_WEBHOOK_URL'] ?? '';

if ($message === null) {
    exit;
}
if ($discordUrl === '') {
    error_log('DISCORD_WEBHOOK_URL ontbreekt in .env');
    exit;
}

sendToDiscord($message, $discordUrl);
