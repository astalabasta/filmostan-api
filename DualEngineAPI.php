
<?php
// =========================================================
// MONEY PRINTING ENGINE V3.2
// CORS FIX + API IMPROVEMENTS
// =========================================================

// 1. SECURITY: CORS DOMAIN LOCKING

$ALLOWED_ORIGINS = [
    'https://filmyzillamoviedownloadlink.blogspot.com',
    'https://hdmovie2a.blogspot.com',
    'https://vegamoviedownloadhd.blogspot.com',
    'https://hindidubbedmoviesdownloadhd.blogspot.com',
    'https://khatrimazaorgmoviedownload.blogspot.com',
    'https://filmy4webmoviesdownload.blogspot.com'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

// Allow direct API requests without Origin.
// Browser cross-origin requests must match the allowlist.

if ($origin !== '') {

    if (in_array($origin, $ALLOWED_ORIGINS, true)) {

        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 86400');

    } else {

        http_response_code(403);
        header('Content-Type: application/json');

        echo json_encode([
            'status' => 'error',
            'message' => 'Origin not allowed'
        ]);

        exit;
    }
}

// Handle browser preflight requests.

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

// 2. CONFIGURATION

define('TMDB_API_KEY', '8eae704f07b29de6aaff3ed0ed45ccdf');
define('TMDB_BASE_URL', 'https://api.themoviedb.org/3');
define('CACHE_PATH', __DIR__ . '/cache/');

// 3. CACHE SYSTEM

function getCached($key, $duration = 3600) {

    $file = CACHE_PATH . md5($key) . '.json';

    if (file_exists($file)) {

        if ((time() - filemtime($file)) < $duration) {

            $content = file_get_contents($file);
            $data = json_decode($content, true);

            if (json_last_error() === JSON_ERROR_NONE) {
                return $data;
            }

        } else {

            @unlink($file);
        }
    }

    return null;
}

function saveCached($key, $data) {

    if (!is_dir(CACHE_PATH)) {
        @mkdir(CACHE_PATH, 0755, true);
    }

    if (!is_dir(CACHE_PATH) || !is_writable(CACHE_PATH)) {
        return;
    }

    // Garbage collection: 5% chance.

    if (rand(1, 100) <= 5) {

        $files = glob(CACHE_PATH . '*.json');
        $now = time();

        foreach ($files as $file) {

            if (
                is_file($file) &&
                ($now - filemtime($file) >= 86400)
            ) {
                @unlink($file);
            }
        }
    }

    file_put_contents(
        CACHE_PATH . md5($key) . '.json',
        json_encode($data),
        LOCK_EX
    );
}

// 4. ROUTER

$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$query = $_GET['query'] ?? '';
$type = $_GET['type'] ?? 'movie';

if (!in_array($type, ['movie', 'tv'], true)) {
    $type = 'movie';
}

switch ($action) {

    case 'discover':
        serveDiscover($page, $type);
        break;

    case 'search':
        serveSearch($query);
        break;

    case 'details':
        serveDetails($id, $type);
        break;

    case 'stream_sources':
        serveStreamSources(
            $id,
            $type,
            $_GET['s'] ?? 1,
            $_GET['e'] ?? 1
        );
        break;

    case 'season_details':
        serveSeasonDetails(
            $id,
            $_GET['s'] ?? 1
        );
        break;

    default:

        echo json_encode([
            'status' => 'error',
            'message' => 'Invalid API action'
        ]);
        break;
}

// 5. DISCOVER MOVIES AND SERIES

function serveDiscover($page, $type) {

    $cacheKey = "disc_{$type}_{$page}_" . http_build_query($_GET);

    $cached = getCached($cacheKey, 3600);

    if ($cached !== null) {
        echo json_encode($cached);
        return;
    }

    $endpoint = ($type === 'tv')
        ? '/discover/tv'
        : '/discover/movie';

    $params = [
        'api_key' => TMDB_API_KEY,
        'page' => $page,
        'language' => 'en-US',
        'sort_by' => $_GET['sort'] ?? 'popularity.desc',
        'include_adult' => false,
        'with_genres' => $_GET['genre'] ?? ''
    ];

    if (!empty($_GET['year'])) {

        if ($type === 'tv') {
            $params['first_air_date_year'] = $_GET['year'];
        } else {
            $params['primary_release_year'] = $_GET['year'];
        }
    }

    $data = fetchAPI($endpoint, $params);

    if ($data !== null) {
        saveCached($cacheKey, $data);
    }

    echo json_encode($data);
}

// 6. SEARCH

function serveSearch($query) {

    if (trim($query) === '') {

        echo json_encode([
            'page' => 1,
            'results' => []
        ]);

        return;
    }

    $params = [
        'api_key' => TMDB_API_KEY,
        'query' => $query,
        'include_adult' => false
    ];

    $data = fetchAPI('/search/multi', $params);

    if (isset($data['results'])) {

        $data['results'] = array_values(
            array_filter($data['results'], function($item) {

                return isset($item['media_type']) &&
                    in_array(
                        $item['media_type'],
                        ['movie', 'tv'],
                        true
                    );

            })
        );
    }

    echo json_encode($data);
}

// 7. MOVIE AND SERIES DETAILS

function serveDetails($id, $type) {

    if (!$id) {
        echo json_encode(['status' => 'error']);
        return;
    }

    $cacheKey = "det_{$type}_{$id}";

    $cached = getCached($cacheKey, 86400);

    if ($cached !== null) {
        echo json_encode($cached);
        return;
    }

    $endpoint = ($type === 'tv')
        ? "/tv/{$id}"
        : "/movie/{$id}";

    $params = [
        'api_key' => TMDB_API_KEY,
        'append_to_response' =>
            'videos,credits,similar,recommendations'
    ];

    $data = fetchAPI($endpoint, $params);

    if ($data !== null) {
        saveCached($cacheKey, $data);
    }

    echo json_encode($data);
}

// 8. SEASON DETAILS

function serveSeasonDetails($id, $season) {

    if (!$id) {
        echo json_encode(['status' => 'error']);
        return;
    }

    $season = max(1, (int)$season);

    $cacheKey = "sea_{$id}_{$season}";

    $cached = getCached($cacheKey, 86400);

    if ($cached !== null) {
        echo json_encode($cached);
        return;
    }

    $data = fetchAPI(
        "/tv/{$id}/season/{$season}",
        ['api_key' => TMDB_API_KEY]
    );

    if ($data !== null) {
        saveCached($cacheKey, $data);
    }

    echo json_encode($data);
}

// 9. STREAM SOURCES

function serveStreamSources($id, $type, $season, $episode) {

    if (!$id) {
        echo json_encode(['status' => 'error']);
        return;
    }

    $externalIds = fetchAPI(
        "/{$type}/{$id}/external_ids",
        ['api_key' => TMDB_API_KEY]
    );

    $imdbId = $externalIds['imdb_id'] ?? null;

    $servers = [];

    // SERVER 1

    $url1 = "https://vidsrc.xyz/embed/" .
        ($type === 'tv'
            ? "tv/{$id}/{$season}/{$episode}"
            : "movie/{$id}");

    $servers[] = [
        'label' => 'Server 1 (Fast HD)',
        'icon' => '🚀',
        'data' => base64_encode($url1)
    ];

    // SERVER 2

    $finalSuperEmbed = resolveSuperEmbed(
        $imdbId,
        $id,
        $season,
        $episode,
        $type
    );

    if ($finalSuperEmbed) {

        $servers[] = [
            'label' => 'Server 2 (Multi-Lang)',
            'icon' => '🌍',
            'data' => base64_encode($finalSuperEmbed)
        ];

    } else {

        $fallback = "https://vidsrc.to/embed/" .
            ($type === 'tv'
                ? "tv/{$id}/{$season}/{$episode}"
                : "movie/{$id}");

        $servers[] = [
            'label' => 'Server 2 (Backup)',
            'icon' => '⚡',
            'data' => base64_encode($fallback)
        ];
    }

    // SERVER 3

    if ($imdbId) {

        $url3 = "https://www.2embed.cc/embed/{$imdbId}";

        if ($type === 'tv') {
            $url3 .= "?s={$season}&e={$episode}";
        }

        $servers[] = [
            'label' => 'Server 3 (Stable)',
            'icon' => '🛡️',
            'data' => base64_encode($url3)
        ];
    }

    // SERVER 4

    $url4 = '';

    if ($type === 'movie' && $imdbId) {

        $url4 =
            "https://godriveplayer.com/player.php?imdb={$imdbId}";

    } elseif ($type === 'tv') {

        $url4 =
            "https://godriveplayer.com/player.php?type=series" .
            "&tmdb={$id}&season={$season}&episode={$episode}";
    }

    if ($url4) {

        $servers[] = [
            'label' => 'Server 4 (Premium)',
            'icon' => '💎',
            'data' => base64_encode($url4)
        ];
    }

    echo json_encode([
        'status' => 'success',
        'type' => $type,
        'imdb_id' => $imdbId,
        'servers' => $servers
    ]);
}

// 10. SUPEREMBED RESOLVER

function resolveSuperEmbed($imdb, $tmdb, $s, $e, $type) {

    if (!$imdb && !$tmdb) {
        return null;
    }

    $qs = [
        'video_id' => $imdb,
        'tmdb' => $tmdb,
        'player_sources_toggle_type' => 2
    ];

    if ($type === 'tv') {
        $qs['s'] = $s;
        $qs['e'] = $e;
    }

    $target =
        "https://getsuperembed.link/?" . http_build_query($qs);

    $ch = curl_init();

    curl_setopt_array($ch, [
        CURLOPT_URL => $target,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT =>
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36'
    ]);

    $response = curl_exec($ch);

    $finalUrl = curl_getinfo(
        $ch,
        CURLINFO_EFFECTIVE_URL
    );

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    curl_close($ch);

    if (
        $response !== false &&
        $httpCode >= 200 &&
        $httpCode < 400 &&
        $finalUrl &&
        filter_var($finalUrl, FILTER_VALIDATE_URL) &&
        $finalUrl !== $target
    ) {
        return $finalUrl;
    }

    return null;
}

// 11. TMDB API FETCH FUNCTION

function fetchAPI($endpoint, $params) {

    $url = TMDB_BASE_URL .
        $endpoint .
        '?' .
        http_build_query($params);

    $ch = curl_init();

    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json'
        ]
    ]);

    $res = curl_exec($ch);

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    curl_close($ch);

    if ($res === false || $httpCode < 200 || $httpCode >= 300) {
        return null;
    }

    $data = json_decode($res, true);

    return (json_last_error() === JSON_ERROR_NONE)
        ? $data
        : null;
}

?>
