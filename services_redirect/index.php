<?php

use Psr\Http\Message\ServerRequestInterface;
use Google\CloudFunctions\FunctionsFramework;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Client;
use Google\Auth\ApplicationDefaultCredentials;
use Google\Auth\Middleware\AuthTokenMiddleware;
use GuzzleHttp\HandlerStack;

FunctionsFramework::http('start', 'redirectService');

define('PROJECT_ID', getenv('GOOGLE_CLOUD_PROJECT'));
define('FIRESTORE_BASE', 'https://firestore.googleapis.com/v1/projects/' . PROJECT_ID . '/databases/(default)/documents');

function getHttpClient(): Client
{
    $credentials = ApplicationDefaultCredentials::getCredentials('https://www.googleapis.com/auth/datastore');
    $middleware = new AuthTokenMiddleware($credentials);
    $stack = HandlerStack::create();
    $stack->push($middleware);
    return new Client(['handler' => $stack, 'auth' => 'google_auth']);
}

function firestoreGet(string $path): ?array
{
    try {
        $client = getHttpClient();
        $response = $client->get(FIRESTORE_BASE . '/' . $path);
        return json_decode($response->getBody()->getContents(), true);
    } catch (\GuzzleHttp\Exception\ClientException $e) {
        if ($e->getResponse()->getStatusCode() === 404) return null;
        throw $e;
    }
}

function firestoreSet(string $path, array $fields): array
{
    $client = getHttpClient();
    $response = $client->patch(FIRESTORE_BASE . '/' . $path, [
        'json' => ['fields' => $fields]
    ]);
    return json_decode($response->getBody()->getContents(), true);
}

function firestoreAdd(string $collectionPath, array $fields): void
{
    $client = getHttpClient();
    $client->post(FIRESTORE_BASE . '/' . $collectionPath, [
        'json' => ['fields' => $fields]
    ]);
}

function firestoreIncrement(string $docPath, string $field): void
{
    $client = getHttpClient();
    $client->post(
        'https://firestore.googleapis.com/v1/projects/' . PROJECT_ID . '/databases/(default)/documents:commit',
        ['json' => [
            'writes' => [[
                'transform' => [
                    'document' => 'projects/' . PROJECT_ID . '/databases/(default)/documents/' . $docPath,
                    'fieldTransforms' => [[
                        'fieldPath' => $field,
                        'increment' => ['integerValue' => 1]
                    ]]
                ]
            ]]
        ]]
    );
}

function redirectService(ServerRequestInterface $request)
{
    $path = trim(parse_url($request->getUri()->getPath(), PHP_URL_PATH), '/');

    if ($path === 'create' && $request->getMethod() === 'POST') {
        $body = json_decode($request->getBody()->getContents(), true);
        if (!is_array($body) || empty($body['long_url'])) {
            return new Response(400, [], "Missing required field: long_url");
        }
        return createShortUrl($body['long_url']);
    }

    if ($request->getMethod() === 'GET' && $path === 'stats') {
        $query = $request->getQueryParams();
        if (empty($query['short_id'])) {
            return new Response(400, [], "Missing required query parameter: short_id");
        }
        return getStats($query['short_id']);
    }
    
    if ($request->getMethod() === 'GET' && !empty($path)) {
        return redirectUrl($path, $request);
    }

    if($request->getMethod() === 'GET' && empty($path)){
        $html = file_get_contents(__DIR__ . '/dashboard.html');
        return new Response(200, ['Content-Type' => 'text/html'], $html);
    }
}

function generateShortId(): string
{
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $id = '';
    for ($i = 0; $i < 9; $i++) {
        $id .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $id;
}

function redirectUrl(string $shortId, ServerRequestInterface $request)
{
    try {
        $doc = firestoreGet('urls/' . $shortId);
        if (!$doc) {
            return new Response(404, [], "Error: Short ID $shortId not found.");
        }
        $targetUrl = $doc['fields']['long_url']['stringValue'];
        $ip        = $request->getHeaderLine('X-Forwarded-For') ?: 'unknown';
        $userAgent = $request->getHeaderLine('User-Agent') ?: 'unknown';
        $timestamp = (new \DateTime())->format('Y-m-d\TH:i:s.v\Z');

        firestoreSet('urls/' . $shortId . '/redirections/' . $timestamp, [
            'timestamp' => ['timestampValue' => $timestamp],
            'ip'        => ['stringValue' => $ip],
            'userAgent' => ['stringValue' => $userAgent],
        ]);

        firestoreIncrement('urls/' . $shortId, 'total_clicks');

        return new Response(302, ['Location' => $targetUrl]);

    } catch (\Exception $e) {
        return new Response(500, [], "Error: " . $e->getMessage());
    }
}

function createShortUrl(string $longUrl)
{
    if (!filter_var($longUrl, FILTER_VALIDATE_URL)) {
        return new Response(400, [], "Invalid URL format.");
    }

    try {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $shortId = generateShortId();
            $existing = firestoreGet('urls/' . $shortId);
            if ($existing) continue;

            firestoreSet('urls/' . $shortId, [
                'long_url'     => ['stringValue' => $longUrl],
                'short_id'     => ['stringValue' => $shortId],
                'created_at'   => ['timestampValue' => (new \DateTime())->format(\DateTime::RFC3339)],
                'total_clicks' => ['integerValue' => 0],
            ]);

            return new Response(201, ['Content-Type' => 'application/json'], json_encode([
                'short_id' => $shortId,
                'long_url'  => $longUrl,
            ]));
        }
        return new Response(500, [], "Failed to generate unique ID.");

    } catch (\Exception $e) {
        return new Response(500, [], "Error: " . $e->getMessage());
    }
}

function getStats(string $shortId): Response
{
    try {
        $doc = firestoreGet('urls/' . $shortId);
        if (!$doc) {
            return new Response(404, [], "Error: Short ID $shortId not found.");
        }

        $history = [];
        $totalClicks = (int)($doc['fields']['total_clicks']['integerValue'] ?? 0);

        // Optimization: Only fetch subcollection if there are actual clicks
        if ($totalClicks > 0) {
            $redirectionsData = firestoreGet('urls/' . $shortId . '/redirections');
            
            if (isset($redirectionsData['documents'])) {
                foreach ($redirectionsData['documents'] as $redirectionDoc) {
                    $fields = $redirectionDoc['fields'] ?? [];
                    $history[] = [
                        'timestamp' => $fields['timestamp']['timestampValue'] ?? null,
                        'ip'        => $fields['ip']['stringValue'] ?? 'unknown',
                        'userAgent' => $fields['userAgent']['stringValue'] ?? 'unknown'
                    ];
                }
            }
        }

        $stats = [
            'short_id'      => $shortId,
            'long_url'      => $doc['fields']['long_url']['stringValue'] ?? '',
            'created_at'    => $doc['fields']['created_at']['timestampValue'] ?? '',
            'total_clicks'  => $totalClicks,
            'click_history' => $history 
        ];

        return new Response(200, ['Content-Type' => 'application/json'], json_encode($stats));

    } catch (\Exception $e) {
        return new Response(500, [], "Error fetching stats: " . $e->getMessage());
    }
}
?>
