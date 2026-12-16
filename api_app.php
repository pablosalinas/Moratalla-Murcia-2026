<?php
// api_app.php
// Endpoint seguro para la app Android

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';
require_once 'inc/sync_helper.php';

$pdo = getDB();
ensureNewsSyncSchema($pdo);

// Autenticación básica (HTTP Basic Auth) con Fallback para servidores CGI/FastCGI
$username = $_SERVER['PHP_AUTH_USER'] ?? '';
$password = $_SERVER['PHP_AUTH_PW'] ?? '';

// Fallback si el servidor (Apache/IONOS) oculta las variables de PHP_AUTH
if (!$username || !$password) {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($authHeader && preg_match('/Basic\s+(.*)$/i', $authHeader, $matches)) {
        $decoded = base64_decode($matches[1]);
        if (strpos($decoded, ':') !== false) {
            list($username, $password) = explode(':', $decoded, 2);
        }
    }
}

if (!$username || !$password) {
    http_response_code(401);
    echo json_encode(['error' => 'No se proporcionaron credenciales']);
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
$stmt->execute([$username]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Credenciales inválidas']);
    exit;
}

$esSuper = !empty($user['es_superusuario']);
$accesoSistema = !empty($user['acceso_sistema']) ? $user['acceso_sistema'] : 'ambos';
if (!$esSuper && $accesoSistema === 'combustible') {
    http_response_code(403);
    echo json_encode(['error' => 'Tu usuario está asignado exclusivamente a la Gestión de Combustible.']);
    exit;
}

// Usuario autenticado correctamente.
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'login':
        // Solo para verificar que el login es correcto desde la app
        echo json_encode(['success' => true, 'message' => 'Autenticado correctamente', 'user' => $user['username']]);
        break;

    case 'news':
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            // Obtener noticias (incluyendo image_author y estado de vinculación)
            $stmt = $pdo->query("SELECT id, title, image_path, image_author, event_date, start_date, end_date, is_active_home, is_active_category, sync_uuid, linked_site, linked_news_id FROM news_events ORDER BY id DESC LIMIT 100");
            $news = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($news as &$item) {
                $item['is_linked'] = !empty($item['sync_uuid']) && !empty($item['linked_site']);
                $item['linked_site_label'] = $item['is_linked'] ? 'bandamusicamoratalla.com' : null;
            }
            unset($item);
            echo json_encode(['success' => true, 'news' => $news]);
        }
        break;

    case 'update_main_image':
    case 'set_main_image':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $news_id = $_POST['news_id'] ?? 0;
            $author = trim($_POST['author'] ?? '');

            if (!$news_id) {
                http_response_code(400);
                echo json_encode(['error' => 'ID de noticia requerido']);
                exit;
            }

            require_once 'admin/inc/image_helper.php';

            // Comprobar si se subió un archivo nuevo
            if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['file'];
                $uploadDir = 'uploads/news/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

                $filename = uniqid('news_main_') . '_' . basename($file['name']);
                $targetFile = $uploadDir . $filename;
                $fileExt = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $isVid = in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', '3gp']) ? 1 : 0;

                $success = false;
                if ($fileExt === 'pdf') {
                    $success = move_uploaded_file($file['tmp_name'], $targetFile);
                } elseif ($isVid) {
                    $success = processUploadedVideo($file['tmp_name'], $targetFile, true);
                } else {
                    $success = processUploadedImage($file['tmp_name'], $targetFile, true, 1200, 85);
                }

                if ($success) {
                    $dbPath = 'uploads/news/' . $filename;
                    $stmt = $pdo->prepare("UPDATE news_events SET image_path = ?, image_author = ? WHERE id = ?");
                    $stmt->execute([$dbPath, $author, $news_id]);

                    $syncedRemote = false;
                    if (!empty($_POST['sync_to_linked']) && $_POST['sync_to_linked'] == '1') {
                        $syncRes = syncMainImageToBanda($pdo, (int)$news_id, __DIR__);
                        $syncedRemote = !empty($syncRes['success']);
                    }

                    echo json_encode(['success' => true, 'image_path' => $dbPath, 'image_author' => $author, 'synced_to_linked' => $syncedRemote]);
                    exit;
                } else {
                    http_response_code(500);
                    echo json_encode(['error' => 'Error al procesar la imagen']);
                    exit;
                }
            } else {
                // Si no se envió archivo pero sí se quiere asignar una imagen existente de la galería como principal
                $image_path = trim($_POST['image_path'] ?? '');
                if ($image_path) {
                    $stmt = $pdo->prepare("UPDATE news_events SET image_path = ?, image_author = ? WHERE id = ?");
                    $stmt->execute([$image_path, $author, $news_id]);
                    $syncedRemote = false;
                    if (!empty($_POST['sync_to_linked']) && $_POST['sync_to_linked'] == '1') {
                        $syncRes = syncMainImageToBanda($pdo, (int)$news_id, __DIR__);
                        $syncedRemote = !empty($syncRes['success']);
                    }
                    echo json_encode(['success' => true, 'image_path' => $image_path, 'image_author' => $author, 'synced_to_linked' => $syncedRemote]);
                    exit;
                } elseif (isset($_POST['author'])) {
                    // Solo actualizar el autor de la imagen principal
                    $stmt = $pdo->prepare("UPDATE news_events SET image_author = ? WHERE id = ?");
                    $stmt->execute([$author, $news_id]);
                    syncMainImageToBanda($pdo, (int)$news_id, __DIR__);
                    echo json_encode(['success' => true, 'image_author' => $author]);
                    exit;
                } else {
                    http_response_code(400);
                    echo json_encode(['error' => 'Se requiere un archivo o una imagen para asignar']);
                    exit;
                }
            }
        }
        break;

    case 'toggle_news':
        // Cambiar la visibilidad de la noticia en la web (is_active_home e is_active_category)
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = json_decode(file_get_contents("php://input"), true);
            // Fallback para form-data
            $news_id = $data['id'] ?? $_POST['id'] ?? 0;
            $is_active = $data['is_active'] ?? $_POST['is_active'] ?? 0;
            
            if ($news_id) {
                $stmt = $pdo->prepare("UPDATE news_events SET is_active_home = ?, is_active_category = ? WHERE id = ?");
                $stmt->execute([$is_active, $is_active, $news_id]);
                $stmtChk = $pdo->prepare("SELECT sync_uuid, linked_site FROM news_events WHERE id = ?");
                $stmtChk->execute([$news_id]);
                $lnk = $stmtChk->fetch(PDO::FETCH_ASSOC);
                if (!empty($lnk['sync_uuid']) && !empty($lnk['linked_site'])) {
                    syncNewsToBanda($pdo, (int)$news_id, __DIR__);
                }
                echo json_encode(['success' => true]);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'ID de noticia requerido']);
            }
        }
        break;

    case 'media':
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            // Obtener medios de una noticia (incluyendo author)
            $news_id = $_GET['news_id'] ?? 0;
            $stmt = $pdo->prepare("SELECT id, image_path, is_video, caption, author, sort_order FROM news_images WHERE news_id = ? ORDER BY sort_order ASC, id DESC");
            $stmt->execute([$news_id]);
            $media = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'media' => $media]);
        } 
        elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Subir nuevo medio (soporta autor y descripción)
            $news_id = $_POST['news_id'] ?? 0;
            $author = trim($_POST['author'] ?? '');
            $caption = trim($_POST['caption'] ?? '');
            if (!$news_id || !isset($_FILES['file'])) {
                http_response_code(400);
                echo json_encode(['error' => 'Falta el ID de la noticia o el archivo']);
                exit;
            }

            require_once 'admin/inc/image_helper.php';

            $file = $_FILES['file'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                http_response_code(400);
                echo json_encode(['error' => 'Error al subir el archivo al servidor']);
                exit;
            }

            $uploadDir = 'uploads/news/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $filename = uniqid('newsg_api_') . '_' . basename($file['name']);
            $targetFile = $uploadDir . $filename;
            
            $fileExt = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $isVid = in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', '3gp']) ? 1 : 0;
            
            $success = false;
            if ($fileExt === 'pdf') {
                $success = move_uploaded_file($file['tmp_name'], $targetFile);
            } elseif ($isVid) {
                $success = processUploadedVideo($file['tmp_name'], $targetFile, true);
            } else {
                $success = processUploadedImage($file['tmp_name'], $targetFile, true, 1200, 85);
            }

            if ($success) {
                $dbPath = 'uploads/news/' . $filename;
                $mediaUuid = generateSyncUuid();
                $stmtImg = $pdo->prepare("INSERT INTO news_images (news_id, image_path, sort_order, is_video, author, caption, sync_media_uuid) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmtImg->execute([$news_id, $dbPath, 0, $isVid, $author ?: null, $caption ?: null, $mediaUuid]);
                $newId = (int)$pdo->lastInsertId();

                $syncedRemote = false;
                if (!empty($_POST['sync_to_linked']) && $_POST['sync_to_linked'] == '1') {
                    $syncRes = syncMediaToBanda($pdo, $newId, false, __DIR__);
                    $syncedRemote = !empty($syncRes['success']);
                }
                
                echo json_encode(['success' => true, 'synced_to_linked' => $syncedRemote, 'media' => [
                    'id' => $newId,
                    'image_path' => $dbPath,
                    'is_video' => $isVid,
                    'caption' => $caption ?: null,
                    'author' => $author ?: null,
                    'sort_order' => 0
                ]]);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Error al procesar el archivo']);
            }
        }
        elseif ($_SERVER['REQUEST_METHOD'] === 'PUT') {
            // Actualizar descripción (caption) y/o autor (author)
            $data = json_decode(file_get_contents("php://input"), true);
            $media_id = $data['id'] ?? 0;
            $caption = $data['caption'] ?? null;
            $author = isset($data['author']) ? trim($data['author']) : null;
            
            if ($media_id) {
                if ($author !== null && $caption !== null) {
                    $stmt = $pdo->prepare("UPDATE news_images SET caption = ?, author = ? WHERE id = ?");
                    $stmt->execute([$caption, $author ?: null, $media_id]);
                } elseif ($author !== null) {
                    $stmt = $pdo->prepare("UPDATE news_images SET author = ? WHERE id = ?");
                    $stmt->execute([$author ?: null, $media_id]);
                } else {
                    $stmt = $pdo->prepare("UPDATE news_images SET caption = ? WHERE id = ?");
                    $stmt->execute([$caption ?? '', $media_id]);
                }
                syncMediaToBanda($pdo, (int)$media_id, false, __DIR__);
                echo json_encode(['success' => true]);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'ID de medio requerido']);
            }
        }
        elseif ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
            // Borrar un medio
            $media_id = $_GET['id'] ?? 0;
            if ($media_id) {
                $stmt = $pdo->prepare("SELECT ni.image_path, ni.sync_media_uuid, ne.sync_uuid, ne.linked_site FROM news_images ni JOIN news_events ne ON ne.id = ni.news_id WHERE ni.id = ?");
                $stmt->execute([$media_id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($row) {
                    if (!empty($row['image_path']) && is_file($row['image_path'])) {
                        @unlink($row['image_path']);
                    }
                    if (!empty($row['sync_uuid']) && !empty($row['linked_site']) && !empty($row['sync_media_uuid'])) {
                        syncDeleteMediaToBanda($row['sync_uuid'], $row['sync_media_uuid']);
                    }
                }
                
                $stmt = $pdo->prepare("DELETE FROM news_images WHERE id = ?");
                $stmt->execute([$media_id]);
                echo json_encode(['success' => true]);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'ID de medio requerido']);
            }
        }
        break;

    case 'pages':
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            // Obtener páginas con su categoría y primera imagen de portada si tiene
            $stmt = $pdo->query("SELECT p.id, p.title, p.is_visible, p.category_id, c.name as category_name, 
                                 (SELECT image_path FROM page_images WHERE page_id = p.id AND is_video = 0 ORDER BY is_cover DESC, sort_order ASC, id ASC LIMIT 1) as cover_image 
                                 FROM pages p 
                                 LEFT JOIN categories c ON p.category_id = c.id 
                                 ORDER BY p.id DESC");
            $pages = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'pages' => $pages]);
        }
        break;

    case 'toggle_page':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = json_decode(file_get_contents("php://input"), true);
            $page_id = $data['id'] ?? $_POST['id'] ?? 0;
            $is_visible = $data['is_visible'] ?? $_POST['is_visible'] ?? 0;
            
            if ($page_id) {
                $stmt = $pdo->prepare("UPDATE pages SET is_visible = ? WHERE id = ?");
                $stmt->execute([$is_visible, $page_id]);
                echo json_encode(['success' => true]);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'ID de página requerido']);
            }
        }
        break;

    case 'page_media':
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $page_id = $_GET['page_id'] ?? 0;
            $stmt = $pdo->prepare("SELECT id, page_id, image_path, is_video, is_cover, caption, author, sort_order, is_visible FROM page_images WHERE page_id = ? ORDER BY sort_order ASC, id ASC");
            $stmt->execute([$page_id]);
            $media = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'media' => $media]);
        }
        elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $page_id = $_POST['page_id'] ?? 0;
            $author = trim($_POST['author'] ?? '');
            $caption = trim($_POST['caption'] ?? '');
            if (!$page_id || !isset($_FILES['file'])) {
                http_response_code(400);
                echo json_encode(['error' => 'Falta el ID de la página o el archivo']);
                exit;
            }

            require_once 'admin/inc/image_helper.php';

            $file = $_FILES['file'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                http_response_code(400);
                echo json_encode(['error' => 'Error al subir el archivo al servidor']);
                exit;
            }

            $uploadDir = 'uploads/galerias/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $filename = uniqid('pageg_api_') . '_' . basename($file['name']);
            $targetFile = $uploadDir . $filename;
            
            $fileExt = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $isVid = in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', '3gp']) ? 1 : 0;
            
            $success = false;
            if ($fileExt === 'pdf') {
                $success = move_uploaded_file($file['tmp_name'], $targetFile);
            } elseif ($isVid) {
                $success = processUploadedVideo($file['tmp_name'], $targetFile, true);
            } else {
                $success = processUploadedImage($file['tmp_name'], $targetFile, true, 1200, 85);
            }

            if ($success) {
                $dbPath = 'uploads/galerias/' . $filename;
                $stmtOrder = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM page_images WHERE page_id = ?");
                $stmtOrder->execute([$page_id]);
                $nextOrder = (int)$stmtOrder->fetchColumn();

                $stmtImg = $pdo->prepare("INSERT INTO page_images (page_id, image_path, is_cover, is_video, caption, author, sort_order, is_visible) VALUES (?, ?, 0, ?, ?, ?, ?, 1)");
                $stmtImg->execute([$page_id, $dbPath, $isVid, $caption ?: null, $author ?: null, $nextOrder]);
                $newId = $pdo->lastInsertId();
                
                echo json_encode(['success' => true, 'media' => [
                    'id' => $newId,
                    'page_id' => (int)$page_id,
                    'image_path' => $dbPath,
                    'is_video' => $isVid,
                    'caption' => $caption ?: null,
                    'author' => $author ?: null,
                    'sort_order' => $nextOrder,
                    'is_visible' => 1
                ]]);
            } else {
                http_response_code(500);
                echo json_encode(['error' => 'Error al procesar el archivo']);
            }
        }
        elseif ($_SERVER['REQUEST_METHOD'] === 'PUT') {
            $data = json_decode(file_get_contents("php://input"), true);
            $media_id = $data['id'] ?? 0;
            $caption = $data['caption'] ?? null;
            $author = isset($data['author']) ? trim($data['author']) : null;
            
            if ($media_id) {
                if ($author !== null && $caption !== null) {
                    $stmt = $pdo->prepare("UPDATE page_images SET caption = ?, author = ? WHERE id = ?");
                    $stmt->execute([$caption, $author ?: null, $media_id]);
                } elseif ($author !== null) {
                    $stmt = $pdo->prepare("UPDATE page_images SET author = ? WHERE id = ?");
                    $stmt->execute([$author ?: null, $media_id]);
                } else {
                    $stmt = $pdo->prepare("UPDATE page_images SET caption = ? WHERE id = ?");
                    $stmt->execute([$caption ?? '', $media_id]);
                }
                echo json_encode(['success' => true]);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'ID de medio requerido']);
            }
        }
        elseif ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
            $media_id = $_GET['id'] ?? 0;
            if ($media_id) {
                $stmt = $pdo->prepare("SELECT image_path FROM page_images WHERE id = ?");
                $stmt->execute([$media_id]);
                $path = $stmt->fetchColumn();
                
                if (!empty($path) && is_file($path)) {
                    @unlink($path);
                }
                
                $stmt = $pdo->prepare("DELETE FROM page_images WHERE id = ?");
                $stmt->execute([$media_id]);
                echo json_encode(['success' => true]);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'ID de medio requerido']);
            }
        }
        break;

    default:
        http_response_code(404);
        echo json_encode(['error' => 'Acción no encontrada']);
        break;
}
