<?php

declare(strict_types=1);

// php register-webhook.php [callback-url]

require __DIR__ . '/env.php';

function request(string $method, string $url, array $data = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($data) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    }
    $response = curl_exec($ch);
    curl_close($ch);

    return json_decode((string) $response, true) ?? [];
}

$env = loadEnv();
$key = $env['TRELLO_API_KEY'] ?? '';
$token = $env['TRELLO_TOKEN'] ?? '';
$board = $env['TRELLO_BOARD_ID'] ?? '';
$callback = $argv[1] ?? $env['TRELLO_CALLBACK_URL'] ?? '';

if (!$key || !$token || !$board || !$callback) {
    exit("Vul TRELLO_API_KEY, TRELLO_TOKEN, TRELLO_BOARD_ID en een callback-URL in.\n");
}

echo "Callback: {$callback}\n";

// Oude webhooks van dit board opruimen, anders krijg je dubbele berichten.
foreach (request('GET', "https://api.trello.com/1/tokens/{$token}/webhooks?key={$key}") as $hook) {
    if (($hook['idModel'] ?? '') === $board) {
        request('DELETE', "https://api.trello.com/1/webhooks/{$hook['id']}?key={$key}&token={$token}");
        echo "Verwijderd: {$hook['id']}\n";
    }
}

$result = request('POST', 'https://api.trello.com/1/webhooks', [
    'key' => $key,
    'token' => $token,
    'callbackURL' => $callback,
    'idModel' => $board,
    'description' => 'Discord relay',
]);

if (isset($result['id'])) {
    echo "Geregistreerd: {$result['id']} (actief: " . ($result['active'] ? 'ja' : 'nee') . ")\n";
} else {
    echo "Mislukt: " . json_encode($result) . "\n";
}
