<?php
// inc/sync_helper.php
// Utilidades para sincronización bidireccional de noticias y medios entre moratalla-murcia.com y bandamusicamoratalla.com

function ensureNewsSyncSchema(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        $pdo->query("SELECT sync_uuid FROM news_events LIMIT 1");
    } catch (PDOException $e) {
        try {
            $pdo->exec("ALTER TABLE news_events ADD COLUMN sync_uuid VARCHAR(64) NULL DEFAULT NULL, ADD COLUMN linked_site VARCHAR(50) NULL DEFAULT NULL, ADD COLUMN linked_news_id INT NULL DEFAULT NULL");
            $pdo->exec("ALTER TABLE news_events ADD INDEX idx_news_events_sync_uuid (sync_uuid)");
        } catch (PDOException $e2) {}
    }

    try {
        $pdo->query("SELECT sync_media_uuid FROM news_images LIMIT 1");
    } catch (PDOException $e) {
        try {
            $pdo->exec("ALTER TABLE news_images ADD COLUMN sync_media_uuid VARCHAR(64) NULL DEFAULT NULL, ADD COLUMN linked_media_id INT NULL DEFAULT NULL");
            $pdo->exec("ALTER TABLE news_images ADD INDEX idx_news_images_sync_media_uuid (sync_media_uuid)");
        } catch (PDOException $e2) {}
    }
}

function generateSyncUuid(): string {
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function findBandaCategoryId(PDO $pdo): ?int {
    // 1. Buscar coincidencia exacta o muy cercana a "Asociación Banda de musica moratalla"
    $queries = [
        "SELECT id FROM categories WHERE LOWER(name) LIKE '%asociac%' AND LOWER(name) LIKE '%banda%' LIMIT 1",
        "SELECT id FROM categories WHERE LOWER(name) LIKE '%banda%moratalla%' LIMIT 1",
        "SELECT id FROM categories WHERE id = 129 AND LOWER(name) LIKE '%banda%' LIMIT 1",
        "SELECT id FROM categories WHERE LOWER(name) LIKE '%banda%' ORDER BY id ASC LIMIT 1",
    ];
    foreach ($queries as $sql) {
        $stmt = $pdo->query($sql);
        $id = $stmt->fetchColumn();
        if ($id) return (int)$id;
    }
    return null;
}

function callBandaSyncApi(string $action, array $postFields = [], ?string $localFilePath = null): array {
    if (!defined('BANDA_SYNC_URL') || !BANDA_SYNC_URL) {
        return ['success' => false, 'error' => 'BANDA_SYNC_URL no configurada'];
    }
    if (!function_exists('curl_init')) {
        return ['success' => false, 'error' => 'La extensión cURL de PHP no está habilitada'];
    }

    $url = rtrim(BANDA_SYNC_URL, '/') . '/sync_api.php?action=' . urlencode($action);
    $ch = curl_init($url);

    $payload = $postFields;
    if ($localFilePath !== null && is_file($localFilePath)) {
        $payload['file'] = new CURLFile($localFilePath);
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER => [
            'X-Sync-Secret: ' . (defined('SYNC_SECRET') ? SYNC_SECRET : ''),
        ],
    ]);

    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return ['success' => false, 'error' => 'Error de conexión con bandamusicamoratalla.com: ' . $curlErr];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return ['success' => false, 'error' => "Respuesta inválida ($httpCode) de bandamusicamoratalla.com"];
    }
    if ($httpCode >= 400 || empty($decoded['success'])) {
        return ['success' => false, 'error' => $decoded['error'] ?? "Error HTTP $httpCode"];
    }
    return $decoded;
}

function syncNewsToBanda(PDO $pdo, int $newsId, string $rootDir = __DIR__ . '/..'): array {
    ensureNewsSyncSchema($pdo);
    $stmt = $pdo->prepare("SELECT * FROM news_events WHERE id = ?");
    $stmt->execute([$newsId]);
    $news = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$news) {
        return ['success' => false, 'error' => 'Noticia local no encontrada'];
    }

    $syncUuid = $news['sync_uuid'] ?: generateSyncUuid();
    if (empty($news['sync_uuid'])) {
        $pdo->prepare("UPDATE news_events SET sync_uuid = ?, linked_site = 'banda' WHERE id = ?")
            ->execute([$syncUuid, $newsId]);
    }

    $res = callBandaSyncApi('upsert_news', [
        'sync_uuid' => $syncUuid,
        'source_site' => 'moratalla',
        'source_news_id' => $newsId,
        'title' => $news['title'],
        'content' => $news['content'],
        'event_date' => $news['event_date'] ?? '',
        'start_date' => $news['start_date'] ?? '',
        'end_date' => $news['end_date'] ?? '',
        'is_published' => (int)($news['is_active_home'] ?? 1),
    ]);

    if (!empty($res['success']) && !empty($res['remote_news_id'])) {
        $pdo->prepare("UPDATE news_events SET sync_uuid = ?, linked_site = 'banda', linked_news_id = ? WHERE id = ?")
            ->execute([$syncUuid, (int)$res['remote_news_id'], $newsId]);
    }

    return $res;
}

function syncDeleteNewsToBanda(string $syncUuid): array {
    if (!$syncUuid) return ['success' => false, 'error' => 'sync_uuid vacío'];
    return callBandaSyncApi('delete_news', ['sync_uuid' => $syncUuid]);
}

function syncMediaToBanda(PDO $pdo, int $mediaId, bool $isMain = false, string $rootDir = __DIR__ . '/..'): array {
    ensureNewsSyncSchema($pdo);
    $stmt = $pdo->prepare("SELECT ni.*, ne.sync_uuid, ne.linked_site FROM news_images ni JOIN news_events ne ON ne.id = ni.news_id WHERE ni.id = ?");
    $stmt->execute([$mediaId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || empty($row['sync_uuid']) || empty($row['linked_site'])) {
        return ['success' => false, 'error' => 'Medio o noticia no vinculada'];
    }

    $mediaUuid = $row['sync_media_uuid'] ?: generateSyncUuid();
    if (empty($row['sync_media_uuid'])) {
        $pdo->prepare("UPDATE news_images SET sync_media_uuid = ? WHERE id = ?")->execute([$mediaUuid, $mediaId]);
    }

    $absFile = rtrim($rootDir, '/\\') . '/' . ltrim($row['image_path'], '/\\');
    $fileToSend = is_file($absFile) ? $absFile : null;

    return callBandaSyncApi('upsert_media', [
        'sync_uuid' => $row['sync_uuid'],
        'sync_media_uuid' => $mediaUuid,
        'source_media_id' => $mediaId,
        'author' => $row['author'] ?? '',
        'caption' => $row['caption'] ?? '',
        'sort_order' => (int)($row['sort_order'] ?? 0),
        'is_main' => $isMain ? '1' : '0',
    ], $fileToSend);
}

function syncMainImageToBanda(PDO $pdo, int $newsId, string $rootDir = __DIR__ . '/..'): array {
    ensureNewsSyncSchema($pdo);
    $stmt = $pdo->prepare("SELECT id, sync_uuid, linked_site, image_path, image_author, image_caption FROM news_events WHERE id = ?");
    $stmt->execute([$newsId]);
    $news = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$news || empty($news['sync_uuid']) || empty($news['linked_site']) || empty($news['image_path'])) {
        return ['success' => false, 'error' => 'Noticia sin imagen principal o sin vincular'];
    }

    $absFile = rtrim($rootDir, '/\\') . '/' . ltrim($news['image_path'], '/\\');
    if (!is_file($absFile)) {
        return ['success' => false, 'error' => 'Archivo de imagen principal no encontrado en disco'];
    }

    $mediaUuid = 'main-' . $news['sync_uuid'];
    return callBandaSyncApi('upsert_media', [
        'sync_uuid' => $news['sync_uuid'],
        'sync_media_uuid' => $mediaUuid,
        'source_media_id' => 0,
        'author' => $news['image_author'] ?? '',
        'caption' => $news['image_caption'] ?? '',
        'sort_order' => 0,
        'is_main' => '1',
    ], $absFile);
}

function syncDeleteMediaToBanda(string $syncUuid, string $syncMediaUuid): array {
    if (!$syncUuid || !$syncMediaUuid) return ['success' => false, 'error' => 'Faltan identificadores'];
    return callBandaSyncApi('delete_media', [
        'sync_uuid' => $syncUuid,
        'sync_media_uuid' => $syncMediaUuid,
    ]);
}
