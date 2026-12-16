<?php
// sync_api.php (moratalla-murcia.com)
// Endpoint receptor para sincronización bidireccional desde bandamusicamoratalla.com

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/inc/sync_helper.php';
require_once __DIR__ . '/admin/inc/image_helper.php';

$providedSecret = $_SERVER['HTTP_X_SYNC_SECRET'] ?? $_POST['sync_secret'] ?? '';
if (!defined('SYNC_SECRET') || !$providedSecret || !hash_equals(SYNC_SECRET, $providedSecret)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Acceso denegado: secreto de sincronización inválido']);
    exit;
}

$pdo = getDB();
ensureNewsSyncSchema($pdo);

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'upsert_news':
        $syncUuid = trim($_POST['sync_uuid'] ?? '');
        $sourceNewsId = (int)($_POST['source_news_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $eventDate = !empty($_POST['event_date']) ? date('Y-m-d', strtotime($_POST['event_date'])) : null;
        $startDate = !empty($_POST['start_date']) ? date('Y-m-d H:i:s', strtotime($_POST['start_date'])) : null;
        $endDate = !empty($_POST['end_date']) ? date('Y-m-d H:i:s', strtotime($_POST['end_date'])) : null;
        $isPublished = isset($_POST['is_published']) ? (int)$_POST['is_published'] : 1;

        if (!$syncUuid || !$title) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'sync_uuid y title son obligatorios']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT id, category_id FROM news_events WHERE sync_uuid = ? LIMIT 1");
        $stmt->execute([$syncUuid]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $newsId = (int)$existing['id'];
            $upd = $pdo->prepare("UPDATE news_events SET title = ?, content = ?, event_date = ?, start_date = ?, end_date = ?, is_active_home = ?, is_active_category = ?, linked_site = 'banda', linked_news_id = ? WHERE id = ?");
            $upd->execute([$title, $content, $eventDate, $startDate, $endDate, $isPublished, $isPublished, $sourceNewsId ?: null, $newsId]);
        } else {
            $bandaCatId = findBandaCategoryId($pdo);
            $ins = $pdo->prepare("INSERT INTO news_events (title, content, event_date, start_date, end_date, is_active_home, category_id, is_active_category, icon, sync_uuid, linked_site, linked_news_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, '🎵', ?, 'banda', ?)");
            $ins->execute([$title, $content, $eventDate, $startDate, $endDate, $isPublished, $bandaCatId, $isPublished, $syncUuid, $sourceNewsId ?: null]);
            $newsId = (int)$pdo->lastInsertId();
        }

        echo json_encode(['success' => true, 'remote_news_id' => $newsId, 'sync_uuid' => $syncUuid]);
        break;

    case 'delete_news':
        $syncUuid = trim($_POST['sync_uuid'] ?? '');
        if (!$syncUuid) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'sync_uuid requerido']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT id, image_path FROM news_events WHERE sync_uuid = ? LIMIT 1");
        $stmt->execute([$syncUuid]);
        $news = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($news) {
            if (!empty($news['image_path']) && is_file(__DIR__ . '/' . ltrim($news['image_path'], '/'))) {
                @unlink(__DIR__ . '/' . ltrim($news['image_path'], '/'));
            }
            $stmtImgs = $pdo->prepare("SELECT image_path FROM news_images WHERE news_id = ?");
            $stmtImgs->execute([$news['id']]);
            foreach ($stmtImgs->fetchAll(PDO::FETCH_COLUMN) as $gPath) {
                if (!empty($gPath) && is_file(__DIR__ . '/' . ltrim($gPath, '/'))) {
                    @unlink(__DIR__ . '/' . ltrim($gPath, '/'));
                }
            }
            $pdo->prepare("DELETE FROM news_events WHERE id = ?")->execute([$news['id']]);
        }

        echo json_encode(['success' => true]);
        break;

    case 'upsert_media':
        $syncUuid = trim($_POST['sync_uuid'] ?? '');
        $syncMediaUuid = trim($_POST['sync_media_uuid'] ?? '');
        $sourceMediaId = (int)($_POST['source_media_id'] ?? 0);
        $author = trim($_POST['author'] ?? '');
        $caption = trim($_POST['caption'] ?? '');
        $sortOrder = (int)($_POST['sort_order'] ?? 0);
        $isMain = !empty($_POST['is_main']) && $_POST['is_main'] !== '0';

        if (!$syncUuid || !$syncMediaUuid) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'sync_uuid y sync_media_uuid son obligatorios']);
            exit;
        }

        $stmtNews = $pdo->prepare("SELECT id FROM news_events WHERE sync_uuid = ? LIMIT 1");
        $stmtNews->execute([$syncUuid]);
        $newsId = (int)$stmtNews->fetchColumn();
        if (!$newsId) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Noticia vinculada no encontrada en moratalla-murcia.com']);
            exit;
        }

        $stmtExisting = $pdo->prepare("SELECT id, image_path FROM news_images WHERE news_id = ? AND sync_media_uuid = ? LIMIT 1");
        $stmtExisting->execute([$newsId, $syncMediaUuid]);
        $existingMedia = $stmtExisting->fetch(PDO::FETCH_ASSOC);

        $dbPath = $existingMedia['image_path'] ?? null;

        if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['file'];
            $uploadDir = __DIR__ . '/uploads/news/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file['name']));
            $filename = uniqid('sync_') . '_' . $safeName;
            $targetFile = $uploadDir . $filename;
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $isVid = in_array($ext, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', '3gp']) ? 1 : 0;

            $ok = false;
            if ($ext === 'pdf' || $isVid) {
                $ok = move_uploaded_file($file['tmp_name'], $targetFile);
            } else {
                $ok = processUploadedImage($file['tmp_name'], $targetFile, true, 1200, 85);
                if (!$ok) {
                    $ok = move_uploaded_file($file['tmp_name'], $targetFile);
                }
            }

            if (!$ok) {
                http_response_code(500);
                echo json_encode(['success' => false, 'error' => 'No se pudo guardar el archivo sincronizado']);
                exit;
            }
            $dbPath = 'uploads/news/' . $filename;
        }

        $isVidFlag = $dbPath && in_array(strtolower(pathinfo($dbPath, PATHINFO_EXTENSION)), ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', '3gp']) ? 1 : 0;

        if ($existingMedia) {
            $pdo->prepare("UPDATE news_images SET caption = ?, author = ?, sort_order = ?, linked_media_id = COALESCE(?, linked_media_id) WHERE id = ?")
                ->execute([$caption ?: null, $author ?: null, $sortOrder, $sourceMediaId ?: null, $existingMedia['id']]);
            $mediaId = (int)$existingMedia['id'];
        } else {
            if (!$dbPath) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Se requiere archivo para crear nuevo medio sincronizado']);
                exit;
            }
            $pdo->prepare("INSERT INTO news_images (news_id, image_path, sort_order, is_video, caption, author, sync_media_uuid, linked_media_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$newsId, $dbPath, $sortOrder, $isVidFlag, $caption ?: null, $author ?: null, $syncMediaUuid, $sourceMediaId ?: null]);
            $mediaId = (int)$pdo->lastInsertId();
        }

        if ($isMain && $dbPath) {
            $pdo->prepare("UPDATE news_events SET image_path = ?, image_author = ?, image_caption = ? WHERE id = ?")
                ->execute([$dbPath, $author ?: null, $caption ?: null, $newsId]);
        }

        echo json_encode(['success' => true, 'remote_media_id' => $mediaId, 'image_path' => $dbPath]);
        break;

    case 'delete_media':
        $syncUuid = trim($_POST['sync_uuid'] ?? '');
        $syncMediaUuid = trim($_POST['sync_media_uuid'] ?? '');
        if (!$syncUuid || !$syncMediaUuid) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Faltan parámetros']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT ni.id, ni.image_path FROM news_images ni JOIN news_events ne ON ne.id = ni.news_id WHERE ne.sync_uuid = ? AND ni.sync_media_uuid = ? LIMIT 1");
        $stmt->execute([$syncUuid, $syncMediaUuid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            if (!empty($row['image_path']) && is_file(__DIR__ . '/' . ltrim($row['image_path'], '/'))) {
                @unlink(__DIR__ . '/' . ltrim($row['image_path'], '/'));
            }
            $pdo->prepare("DELETE FROM news_images WHERE id = ?")->execute([$row['id']]);
        }
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Acción de sincronización no encontrada']);
        break;
}
