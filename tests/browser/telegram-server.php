<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

// Isolated browser server: no real provider traffic, no production registration hook.
if (PHP_SAPI !== 'cli-server' || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'harmoni_kas_browser_test') {
    http_response_code(403);
    exit;
}
$public = realpath(__DIR__.'/../../public');
$path = realpath($public.'/'.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($path && str_starts_with($path, $public.DIRECTORY_SEPARATOR) && is_file($path) && pathinfo($path, PATHINFO_EXTENSION) !== 'php') {
    return false;
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Http::preventStrayRequests();
Http::fake([
    'https://api.telegram.org/*' => function (Illuminate\Http\Client\Request $request) {
        if (str_ends_with($request->url(), '/getMe')) {
            if (! preg_match('~/bot(\d+):qa-token/getMe\z~', $request->url(), $match)) {
                return Http::response(['ok' => false], 401);
            }

            return Http::response(['ok' => true, 'result' => ['id' => (int) $match[1], 'is_bot' => true, 'username' => 'qa_'.$match[1].'_bot']]);
        }

        return Http::response(['ok' => true, 'result' => true]);
    },
    'https://api.groq.com/openai/v1/models' => Http::response(['data' => [['id' => 'test-model']]]),
]);
$app->handleRequest(Request::capture());
