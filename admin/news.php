<?php
// admin/news.php
require_once 'inc/auth.php';
checkAuth();
require_once '../config.php';
require_once 'inc/layout.php';
require_once 'inc/image_helper.php';
require_once 'inc/icon_helper.php';
require_once 'inc/ai_news_helper.php';
require_once '../inc/sync_helper.php';

$pdo = getDB();
ensureAiNewsTrackingSchema($pdo);
ensureNewsSyncSchema($pdo);
$action = $_GET['action'] ?? 'list';
$msg = "";
$error = "";

$hasSortOrderColumn = false;
try {
    $pdo->query("SELECT sort_order FROM news_events LIMIT 1");
    $hasSortOrderColumn = true;
} catch (PDOException $e) {
    $hasSortOrderColumn = false;
}

$hasUseLatestCol = false;
try {
    $pdo->query("SELECT use_latest_gallery_image FROM news_events LIMIT 1");
    $hasUseLatestCol = true;
} catch (PDOException $e) {
    $hasUseLatestCol = false;
}

try {
    $pdo->query("SELECT start_date FROM news_events LIMIT 1");
} catch (PDOException $e) {
    $pdo->exec("ALTER TABLE news_events ADD COLUMN start_date DATETIME NULL AFTER event_date");
    $pdo->exec("ALTER TABLE news_events ADD COLUMN end_date DATETIME NULL AFTER start_date");
}

try {
    $pdo->query("SELECT image_author FROM news_events LIMIT 1");
} catch (PDOException $e) {
    $pdo->exec("ALTER TABLE news_events ADD COLUMN image_author VARCHAR(255) NULL AFTER image_caption");
}

try {
    $pdo->query("SELECT author FROM news_images LIMIT 1");
} catch (PDOException $e) {
    $pdo->exec("ALTER TABLE news_images ADD COLUMN author VARCHAR(255) NULL AFTER caption");
}

// PROCESAR AJAX UPLOAD
if (isset($_POST['ajax_upload']) && isset($_POST['news_id'])) {
    $news_id = (int)$_POST['news_id'];
    $response = ['success' => false, 'files' => []];
    
    if (isset($_FILES['gallery_images'])) {
        $files = $_FILES['gallery_images'];
        $uploadDir = '../uploads/news/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        
        for ($i = 0; $i < count($files['name']); $i++) {
            if ($files['error'][$i] == UPLOAD_ERR_OK) {
                $filename = uniqid('newsg_') . '_' . basename($files['name'][$i]);
                $targetFile = $uploadDir . $filename;
                $fileExt = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $isVid = in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', '3gp']) ? 1 : 0;
                
                $success = false;
                if ($fileExt === 'pdf') {
                    $success = move_uploaded_file($files['tmp_name'][$i], $targetFile);
                } elseif ($isVid) {
                    $success = processUploadedVideo($files['tmp_name'][$i], $targetFile, true);
                } else {
                    $success = processUploadedImage($files['tmp_name'][$i], $targetFile, true, 1200, 85);
                }
                
                if ($success) {
                    $dbPath = 'uploads/news/' . $filename;
                    $mediaUuid = generateSyncUuid();
                    $stmtImg = $pdo->prepare("INSERT INTO news_images (news_id, image_path, sort_order, is_video, sync_media_uuid) VALUES (?, ?, ?, ?, ?)");
                    $stmtImg->execute([$news_id, $dbPath, 0, $isVid, $mediaUuid]);
                    $newId = (int)$pdo->lastInsertId();

                    $syncedRemote = false;
                    if (!empty($_POST['share_with_linked']) && $_POST['share_with_linked'] === '1') {
                        $syncRes = syncMediaToBanda($pdo, $newId, false);
                        $syncedRemote = !empty($syncRes['success']);
                    }
                    
                    $response['files'][] = [
                        'id' => $newId,
                        'path' => $dbPath,
                        'is_pdf' => ($fileExt === 'pdf'),
                        'is_video' => $isVid,
                        'synced_remote' => $syncedRemote
                    ];
                }
            }
        }
        if (count($response['files']) > 0) {
            $response['success'] = true;
        }
    }
    
    ob_clean(); // Limpiar cualquier output previo
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// PROCESAR ACCIONES DE GUARDADO (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action == 'add' || $action == 'edit') {
        if (empty($_POST) && isset($_SERVER['CONTENT_LENGTH']) && (int)$_SERVER['CONTENT_LENGTH'] > 0) {
            $id = isset($_GET['id']) ? $_GET['id'] : '';
            $msg = "Error: El archivo seleccionado es demasiado grande. Límite del servidor: " . ini_get('post_max_size');
            if ($id) {
                header("Location: news.php?action=edit&id=$id&error=" . urlencode($msg));
            } else {
                header("Location: news.php?action=add&error=" . urlencode($msg));
            }
            exit;
        }

        $id = $_POST['id'] ?? '';
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        // Sanitizar contenido: eliminar etiquetas <style>, <script>, <link> y envolturas doctype/html/body
        // para asegurar que las noticias no alteren la maqueta responsiva ni inyecten estilos globales
        $content = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $content);
        $content = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $content);
        $content = preg_replace('/<link\b[^>]*>/i', '', $content);
        $content = preg_replace('/<!DOCTYPE[^>]*>/i', '', $content);
        $content = preg_replace('/<\/?(?:html|head|body)[^>]*>/i', '', $content);
        $content = trim($content);
        $image_caption = trim($_POST['image_caption'] ?? '');
        $image_author = trim($_POST['image_author'] ?? '');
        $event_date = $_POST['event_date'] ?? null;
        $start_date = $_POST['start_date'] ?? null;
        $end_date = $_POST['end_date'] ?? null;
        $is_active_home = isset($_POST['is_active_home']) ? 1 : 0;
        $use_latest_gallery_image = isset($_POST['use_latest_gallery_image']) ? 1 : 0;
    
    if (empty($title)) {
        header("Location: news.php?msg=" . urlencode("Error: El título es obligatorio."));
        exit;
    }
        $category_id = $_POST['category_id'] ?? null;
        $category_id_2 = $_POST['category_id_2'] ?? null;
        $category_id_3 = $_POST['category_id_3'] ?? null;
        $is_active_category = isset($_POST['is_active_category']) ? 1 : 0;
        $sort_order_news = (int)($_POST['sort_order_news'] ?? 0);
        $icon = $_POST['icon'] ?? '📰';

        $uploadError = null;
        $uploadedIconName = handleIconUpload('icon_file', $uploadError);
        if ($uploadedIconName) {
            $icon = $uploadedIconName;
        } elseif ($uploadError) {
            $error = $uploadError;
        }
        
        if (empty($event_date)) {
            $event_date = null;
        } else {
            $parsedTs = parseSpanishDateStringToTimestamp($event_date);
            if ($parsedTs) {
                $event_date = date('Y-m-d', $parsedTs);
            }
        }
        if (empty($start_date)) {
            $start_date = null;
        } else {
            $parsedStartTs = parseSpanishDateStringToTimestamp($start_date);
            if ($parsedStartTs) {
                $start_date = (strlen(trim($start_date)) > 10) ? date('Y-m-d H:i:s', $parsedStartTs) : date('Y-m-d', $parsedStartTs);
            }
        }
        if (empty($end_date)) {
            $end_date = null;
        } else {
            $parsedEndTs = parseSpanishDateStringToTimestamp($end_date);
            if ($parsedEndTs) {
                $end_date = (strlen(trim($end_date)) > 10) ? date('Y-m-d H:i:s', $parsedEndTs) : date('Y-m-d', $parsedEndTs);
            }
        }
        if (empty($category_id)) {
            $category_id = null;
        }
        if (empty($category_id_2)) {
            $category_id_2 = null;
        }
        if (empty($category_id_3)) {
            $category_id_3 = null;
        }
        
        if (empty($title) || empty($content)) {
            $error = "El título y el contenido son obligatorios.";
        } else {
            // Guardar o Actualizar
            $image_path = null;
            
            // Si es edición, obtener la imagen existente primero
            if ($action == 'edit') {
                $stmt = $pdo->prepare("SELECT image_path FROM news_events WHERE id = ?");
                $stmt->execute([$id]);
                $image_path = $stmt->fetchColumn();
            }
            
            // Si el usuario marcó la casilla para borrar la imagen/vídeo principal
            if (isset($_POST['delete_main_image']) && $_POST['delete_main_image'] == '1') {
                if (!empty($image_path) && is_file('../' . $image_path)) {
                    @unlink('../' . $image_path);
                }
                $image_path = null;
            }
            
            // Si se seleccionó una imagen desde el Asistente IA (Opción A, B o C) y no se subió otra manual encima
            $preselected_image_path = trim($_POST['preselected_image_path'] ?? '');
            if ($preselected_image_path !== '' && strpos($preselected_image_path, 'uploads/') === 0 && is_file('../' . $preselected_image_path)) {
                $image_path = $preselected_image_path;
            }

            // Subida de imagen principal (o video) manual
            if (isset($_FILES['news_image']) && $_FILES['news_image']['error'] == UPLOAD_ERR_OK) {
                $uploadDir = '../uploads/news/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                
                // Si ya había imagen propia de news, borrarla
                if (!empty($image_path) && strpos($image_path, 'uploads/news/') === 0 && is_file('../' . $image_path)) {
                    @unlink('../' . $image_path);
                }
                
                $filename = uniqid('news_') . '_' . basename($_FILES['news_image']['name']);
                $targetFile = $uploadDir . $filename;
                
                $fileExt = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $isVid = in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', '3gp']) ? 1 : 0;
                
                if ($fileExt === 'pdf') {
                    if (move_uploaded_file($_FILES['news_image']['tmp_name'], $targetFile)) {
                        $image_path = 'uploads/news/' . $filename;
                    }
                } elseif ($isVid) {
                    if (processUploadedVideo($_FILES['news_image']['tmp_name'], $targetFile, true)) {
                        $image_path = 'uploads/news/' . $filename;
                    }
                } else {
                    if (processUploadedImage($_FILES['news_image']['tmp_name'], $targetFile, true, 1200, 85)) {
                        $image_path = 'uploads/news/' . $filename;
                    }
                }
            }

            $source_url = trim($_POST['source_url'] ?? '') ?: null;
            $ai_original_title = trim($_POST['ai_original_title'] ?? '');
            $ai_source_name = trim($_POST['ai_source_name'] ?? '');
            
            if ($action == 'add') {
                $columns = ['title', 'content', 'image_path', 'image_caption', 'image_author', 'event_date', 'start_date', 'end_date', 'is_active_home', 'category_id', 'category_id_2', 'category_id_3', 'is_active_category', 'icon', 'source_url'];
                $placeholders = ['?', '?', '?', '?', '?', '?', '?', '?', '?', '?', '?', '?', '?', '?', '?'];
                $params = [$title, $content, $image_path, $image_caption, $image_author, $event_date, $start_date, $end_date, $is_active_home, $category_id, $category_id_2, $category_id_3, $is_active_category, $icon, $source_url];
                
                if ($hasSortOrderColumn) {
                    $columns[] = 'sort_order';
                    $placeholders[] = '?';
                    $params[] = $sort_order_news;
                }
                
                if ($hasUseLatestCol) {
                    $columns[] = 'use_latest_gallery_image';
                    $placeholders[] = '?';
                    $params[] = $use_latest_gallery_image;
                }
                
                $colStr = implode(', ', $columns);
                $phStr = implode(', ', $placeholders);
                
                $stmt = $pdo->prepare("INSERT INTO news_events ($colStr) VALUES ($phStr)");
                $stmt->execute($params);
                
                $news_id = $pdo->lastInsertId();
                $msg = "Noticia/Evento creado con éxito.";
            } else {
                $setCols = ['title = ?', 'content = ?', 'image_path = ?', 'image_caption = ?', 'image_author = ?', 'event_date = ?', 'start_date = ?', 'end_date = ?', 'is_active_home = ?', 'category_id = ?', 'category_id_2 = ?', 'category_id_3 = ?', 'is_active_category = ?', 'icon = ?'];
                $params = [$title, $content, $image_path, $image_caption, $image_author, $event_date, $start_date, $end_date, $is_active_home, $category_id, $category_id_2, $category_id_3, $is_active_category, $icon];
                
                if ($source_url !== null) {
                    $setCols[] = 'source_url = ?';
                    $params[] = $source_url;
                }

                if ($hasSortOrderColumn) {
                    $setCols[] = 'sort_order = ?';
                    $params[] = $sort_order_news;
                }
                
                if ($hasUseLatestCol) {
                    $setCols[] = 'use_latest_gallery_image = ?';
                    $params[] = $use_latest_gallery_image;
                }
                
                $params[] = $id; // Para el WHERE
                $setStr = implode(', ', $setCols);
                
                $stmt = $pdo->prepare("UPDATE news_events SET $setStr WHERE id = ?");
                $stmt->execute($params);
                
                $news_id = $id;
                $msg = "Noticia/Evento actualizado con éxito.";
            }

            // Registrar la noticia en el control anti-redundancia (ai_processed_news) para no volver a ofrecerla como pendiente
            $pubDateFormatted = !empty($event_date) ? formatDateToSpanish($event_date) : null;
            markNewsAsProcessed($pdo, $source_url ?: $title, $ai_original_title ?: $title, $ai_source_name ?: 'Prensa', 'published', $news_id, null, null, $pubDateFormatted, $event_date);

            // Sincronización bidireccional con bandamusicamoratalla.com
            $stmtLinkCheck = $pdo->prepare("SELECT sync_uuid, linked_site FROM news_events WHERE id = ?");
            $stmtLinkCheck->execute([$news_id]);
            $linkInfo = $stmtLinkCheck->fetch(PDO::FETCH_ASSOC);
            $isAlreadyLinked = !empty($linkInfo['sync_uuid']) && !empty($linkInfo['linked_site']);
            $shouldSyncNews = $isAlreadyLinked || !empty($_POST['share_with_banda']);
            $shouldShareMedia = $shouldSyncNews && (!isset($_POST['share_media_with_banda']) || $_POST['share_media_with_banda'] == '1');

            if ($shouldSyncNews) {
                $syncRes = syncNewsToBanda($pdo, (int)$news_id);
                if (!empty($syncRes['success'])) {
                    $msg .= " Sincronizada con bandamusicamoratalla.com.";
                    if ($shouldShareMedia && !empty($image_path)) {
                        syncMainImageToBanda($pdo, (int)$news_id);
                    }
                } else {
                    $error .= " (Aviso de sincronización con Banda: " . ($syncRes['error'] ?? 'Error desconocido') . ")";
                }
            }

            // Procesar imágenes preseleccionadas para la galería desde las Opciones A, B o C
            if (!empty($_POST['preselected_gallery_paths']) && is_array($_POST['preselected_gallery_paths'])) {
                $prePaths = $_POST['preselected_gallery_paths'];
                $preCaps = $_POST['preselected_gallery_captions'] ?? [];
                $preAuths = $_POST['preselected_gallery_authors'] ?? [];
                $stmtPreImg = $pdo->prepare("INSERT INTO news_images (news_id, image_path, caption, author, sort_order, is_video, sync_media_uuid) VALUES (?, ?, ?, ?, ?, 0, ?)");
                foreach ($prePaths as $idx => $pPath) {
                    $pPath = trim($pPath);
                    if ($pPath !== '' && strpos($pPath, 'uploads/') === 0 && is_file('../' . $pPath)) {
                        $pCap = isset($preCaps[$idx]) ? trim($preCaps[$idx]) : null;
                        $pAuth = isset($preAuths[$idx]) ? trim($preAuths[$idx]) : null;
                        $stmtPreImg->execute([$news_id, $pPath, $pCap, $pAuth, $idx, generateSyncUuid()]);
                        if ($shouldShareMedia) {
                            syncMediaToBanda($pdo, (int)$pdo->lastInsertId(), false);
                        }
                    }
                }
            }

            // Procesar imágenes adicionales de la galería (para add y edit)
            if (isset($_FILES['gallery_images'])) {
                $files = $_FILES['gallery_images'];
                $uploadDir = '../uploads/news/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                
                for ($i = 0; $i < count($files['name']); $i++) {
                    if ($files['error'][$i] == UPLOAD_ERR_OK) {
                        $filename = uniqid('newsg_') . '_' . basename($files['name'][$i]);
                        $targetFile = $uploadDir . $filename;
                        
                        $fileExt = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                        $isVid = in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', '3gp']) ? 1 : 0;
                        
                        $success = false;
                        if ($fileExt === 'pdf') {
                            $success = move_uploaded_file($files['tmp_name'][$i], $targetFile);
                        } elseif ($isVid) {
                            $success = processUploadedVideo($files['tmp_name'][$i], $targetFile, true);
                        } else {
                            $success = processUploadedImage($files['tmp_name'][$i], $targetFile, true, 1200, 85);
                        }
                        
                        if ($success) {
                            $dbPath = 'uploads/news/' . $filename;
                            
                            $stmtImg = $pdo->prepare("INSERT INTO news_images (news_id, image_path, sort_order, is_video, sync_media_uuid) VALUES (?, ?, ?, ?, ?)");
                            $stmtImg->execute([$news_id, $dbPath, 0, $isVid, generateSyncUuid()]);
                            if ($shouldShareMedia) {
                                syncMediaToBanda($pdo, (int)$pdo->lastInsertId(), false);
                            }
                        }
                    }
                }
            }
            // Borrar imágenes de galería seleccionadas
            if (isset($_POST['delete_gallery']) && is_array($_POST['delete_gallery'])) {
                foreach ($_POST['delete_gallery'] as $delImgId) {
                    $stmtDel = $pdo->prepare("SELECT ni.image_path, ni.sync_media_uuid, ne.sync_uuid, ne.linked_site FROM news_images ni JOIN news_events ne ON ne.id = ni.news_id WHERE ni.id = ?");
                    $stmtDel->execute([(int)$delImgId]);
                    $delRow = $stmtDel->fetch(PDO::FETCH_ASSOC);
                    if ($delRow) {
                        if (!empty($delRow['image_path']) && is_file('../' . $delRow['image_path'])) {
                            @unlink('../' . $delRow['image_path']);
                        }
                        if (!empty($delRow['sync_uuid']) && !empty($delRow['linked_site']) && !empty($delRow['sync_media_uuid'])) {
                            syncDeleteMediaToBanda($delRow['sync_uuid'], $delRow['sync_media_uuid']);
                        }
                    }
                    $stmtDelDo = $pdo->prepare("DELETE FROM news_images WHERE id = ?");
                    $stmtDelDo->execute([(int)$delImgId]);
                }
            }

            // Actualizar órdenes, descripciones y autores de la galería existente
            if (isset($_POST['sort_order']) && is_array($_POST['sort_order'])) {
                foreach ($_POST['sort_order'] as $imgId => $orderVal) {
                    // Solo actualizar si no lo acabamos de borrar
                    if (!isset($_POST['delete_gallery']) || !in_array($imgId, $_POST['delete_gallery'])) {
                        $captionVal = isset($_POST['captions'][$imgId]) ? trim($_POST['captions'][$imgId]) : null;
                        $authorVal = isset($_POST['authors'][$imgId]) ? trim($_POST['authors'][$imgId]) : null;
                        $stmtOrder = $pdo->prepare("UPDATE news_images SET sort_order = ?, caption = ?, author = ? WHERE id = ?");
                        $stmtOrder->execute([(int)$orderVal, $captionVal, $authorVal, (int)$imgId]);
                        if ($shouldSyncNews) {
                            syncMediaToBanda($pdo, (int)$imgId, false);
                        }
                    }
                }
            }

            $action = 'list';
        }
    }
}

// PROCESAR ELIMINACIÓN DE IMAGEN DE GALERÍA (AJAX) - Mantenido solo por si las subidas AJAX necesitan borrar
if ($action == 'delete_img' && isset($_GET['img_id'])) {
    $img_id = $_GET['img_id'];
    
    // Obtener ruta de la imagen y datos de sincronización
    $stmt = $pdo->prepare("SELECT ni.image_path, ni.sync_media_uuid, ne.sync_uuid, ne.linked_site FROM news_images ni JOIN news_events ne ON ne.id = ni.news_id WHERE ni.id = ?");
    $stmt->execute([$img_id]);
    $imgRow = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($imgRow) {
        if (!empty($imgRow['image_path']) && is_file('../' . $imgRow['image_path'])) {
            @unlink('../' . $imgRow['image_path']);
        }
        if (!empty($imgRow['sync_uuid']) && !empty($imgRow['linked_site']) && !empty($imgRow['sync_media_uuid'])) {
            syncDeleteMediaToBanda($imgRow['sync_uuid'], $imgRow['sync_media_uuid']);
        }
    }
    
    $stmt = $pdo->prepare("DELETE FROM news_images WHERE id = ?");
    $stmt->execute([$img_id]);
    
    if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
        echo json_encode(['success' => true]);
        exit;
    } else {
        $news_id = $_GET['news_id'] ?? '';
        $msg = "Imagen eliminada de la galería.";
        header("Location: news.php?action=edit&id=" . $news_id);
        exit;
    }
}

// PROCESAR ELIMINACIÓN (GET)
if ($action == 'delete' && isset($_GET['id'])) {
    $id = $_GET['id'];
    
    // Obtener la imagen y datos de vinculación antes de borrar
    $stmt = $pdo->prepare("SELECT image_path, sync_uuid, linked_site FROM news_events WHERE id = ?");
    $stmt->execute([$id]);
    $newsDel = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($newsDel) {
        if (!empty($newsDel['image_path']) && is_file('../' . $newsDel['image_path'])) {
            @unlink('../' . $newsDel['image_path']);
        }
        if (!empty($newsDel['sync_uuid']) && !empty($newsDel['linked_site'])) {
            syncDeleteNewsToBanda($newsDel['sync_uuid']);
        }
    }
    
    // Borrar imágenes de la galería asociadas de la base de datos y disco
    $stmt = $pdo->prepare("SELECT image_path FROM news_images WHERE news_id = ?");
    $stmt->execute([$id]);
    $gallery_imgs = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($gallery_imgs as $gpath) {
        if (!empty($gpath) && is_file('../' . $gpath)) {
            @unlink('../' . $gpath);
        }
    }
    
    $stmt = $pdo->prepare("DELETE FROM news_events WHERE id = ?");
    $stmt->execute([$id]);
    $msg = "Noticia/Evento eliminado con éxito.";
    $action = 'list';
}

adminHeader("Noticias y Eventos");
?>

<?php if ($msg): ?>
    <div class="card" style="background: #e8f5e9; color: #2e7d32; padding: 1rem; margin-bottom: 2rem; border-top: 4px solid #2e7d32;">
        <i class="fas fa-check-circle"></i> <?php echo $msg; ?>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="card" style="background: #ffebee; color: #c62828; padding: 1rem; margin-bottom: 2rem; border-top: 4px solid #c62828;">
        <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
    </div>
<?php endif; ?>

<?php if ($action == 'list'): ?>
    <div class="card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem;">
            <div>
                <h3>Gestor de Noticias y Eventos</h3>
                <p style="color: #666; font-size: 0.9rem; margin-top: 0.3rem;">Administra las noticias y eventos que aparecen en la página de inicio o en las subsecciones.</p>
            </div>
            <div style="display: flex; gap: 0.7rem; flex-wrap: wrap;">
                <a href="?action=add&open_ai=1" class="btn" style="background: linear-gradient(135deg, #6d28d9, #4f46e5); color: white; border: 2px solid #4c1d95; box-shadow: 0 3px 10px rgba(109, 40, 217, 0.25);">
                    <i class="fas fa-magic"></i> Localizar Noticias en Internet (IA)
                </a>
                <a href="?action=add" class="btn btn-primary" style="border: 2px solid var(--primary-dark);">
                    <i class="fas fa-plus"></i> Nueva Noticia / Evento
                </a>
            </div>
        </div>

        <div style="position: sticky; top: 0; z-index: 100; background: white; padding: 1rem 0; margin-bottom: 1rem; border-bottom: 1px solid var(--gray-200);">
            <input type="text" id="searchInput" placeholder="Buscar por título, fecha o sección..." style="width: 100%; padding: 0.8rem; border: 1px solid var(--gray-300); border-radius: 6px; font-size: 1rem;">
        </div>

        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; margin-top: 1rem;">
                <thead>
                    <tr style="border-bottom: 2px solid var(--gray-200); text-align: left;">
                        <?php if ($hasSortOrderColumn): ?>
                            <th style="padding: 1rem;">Orden</th>
                        <?php endif; ?>
                        <th style="padding: 1rem;">Imagen</th>
                        <th style="padding: 1rem;">Título</th>
                        <th style="padding: 1rem;">Fecha Evento</th>
                        <th style="padding: 1rem;">Activa Inicio</th>
                        <th style="padding: 1rem;">Sección Asociada</th>
                        <th style="padding: 1rem;">Activa Sección</th>
                        <th style="padding: 1rem; text-align: right;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $queryStr = $hasSortOrderColumn
                        ? "SELECT ne.*, c.name as category_name FROM news_events ne LEFT JOIN categories c ON ne.category_id = c.id ORDER BY ne.is_active_home DESC, ne.is_active_category DESC, ne.sort_order ASC, ne.id DESC"
                        : "SELECT ne.*, c.name as category_name FROM news_events ne LEFT JOIN categories c ON ne.category_id = c.id ORDER BY ne.is_active_home DESC, ne.is_active_category DESC, ne.id DESC";
                    $stmt = $pdo->query($queryStr);
                    $hasItems = false;
                    while ($row = $stmt->fetch()) {
                        $hasItems = true;
                        ?>
                        <tr id="row-<?php echo $row['id']; ?>" style="border-bottom: 1px solid var(--gray-200); transition: background-color 0.2s;">
                            <?php if ($hasSortOrderColumn): ?>
                            <td style="padding: 0.5rem 1rem; text-align:center;">
                                <form method="POST" action="?action=edit" style="display:inline;">
                                    <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                                    <input type="hidden" name="title" value="<?php echo htmlspecialchars($row['title']); ?>">
                                    <input type="hidden" name="content" value="<?php echo htmlspecialchars($row['content']); ?>">
                                    <input type="hidden" name="event_date" value="<?php echo htmlspecialchars($row['event_date'] ?? ''); ?>">
                                    <input type="hidden" name="image_caption" value="<?php echo htmlspecialchars($row['image_caption'] ?? ''); ?>">
                                    <?php if($row['is_active_home']) echo '<input type="hidden" name="is_active_home" value="1">'; ?>
                                    <?php if($row['is_active_category']) echo '<input type="hidden" name="is_active_category" value="1">'; ?>
                                    <input type="hidden" name="category_id" value="<?php echo htmlspecialchars($row['category_id'] ?? ''); ?>">
                                    <input type="hidden" name="category_id_2" value="<?php echo htmlspecialchars($row['category_id_2'] ?? ''); ?>">
                                    <input type="hidden" name="category_id_3" value="<?php echo htmlspecialchars($row['category_id_3'] ?? ''); ?>">
                                    <input type="number" name="sort_order_news" value="<?php echo (int)($row['sort_order'] ?? 0); ?>"
                                           style="width:55px; padding:4px 6px; border:1px solid #ddd; border-radius:5px; text-align:center; font-size:0.85rem;"
                                           onchange="this.form.submit()" title="Cambiar orden (se aplica al perder el foco)">
                                </form>
                            </td>
                            <?php endif; ?>
                            <td style="padding: 1rem;">
                                <?php if ($row['image_path']): ?>
                                    <div style="display: flex; flex-direction: column; gap: 0.3rem;">
                                        <img src="../<?php echo htmlspecialchars($row['image_path']); ?>" style="width: 60px; height: 40px; object-fit: cover; border-radius: 4px;">
                                        <div style="font-family: monospace; font-size: 0.6rem; color: #777; word-break: break-all; max-width: 120px; line-height: 1.1;">
                                            /<?php echo htmlspecialchars($row['image_path']); ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div style="width: 60px; height: 40px; background: var(--gray-200); display: flex; align-items: center; justify-content: center; border-radius: 4px; color: var(--text-light); font-size: 0.7rem;">Sin foto</div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 1rem; font-weight: 600; color: var(--primary);">
                                <?php echo htmlspecialchars($row['title']); ?>
                                <?php if (!empty($row['sync_uuid']) && !empty($row['linked_site'])): ?>
                                    <div style="margin-top: 4px;">
                                        <span style="font-size: 0.72rem; font-weight: 700; color: #0369a1; background: #e0f2fe; border: 1px solid #bae6fd; padding: 2px 8px; border-radius: 10px; display: inline-flex; align-items: center; gap: 4px;">
                                            <i class="fas fa-link"></i> Vinculada con bandamusicamoratalla.com
                                        </span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($row['source_url'])): ?>
                                    <div style="margin-top: 4px;">
                                        <a href="<?php echo htmlspecialchars($row['source_url']); ?>" target="_blank" style="font-size: 0.72rem; font-weight: 600; color: #6d28d9; background: #f3e8ff; padding: 2px 7px; border-radius: 10px; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;">
                                            <i class="fas fa-robot"></i> Supervisada IA · Fuente original
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 1rem; color: var(--text-light); font-size: 0.9rem;">
                                <?php echo $row['event_date'] ? formatDateToSpanish($row['event_date']) : '<span style="color: var(--gray-400); font-style: italic;">No es evento</span>'; ?>
                            </td>
                            <td style="padding: 1rem;">
                                <?php if ($row['is_active_home']): ?>
                                    <span class="badge" style="background: #e8f5e9; color: #2e7d32;"><i class="fas fa-check"></i> Sí</span>
                                <?php else: ?>
                                    <span class="badge" style="background: #ffebee; color: #c62828;"><i class="fas fa-times"></i> No</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 1rem; font-size: 0.9rem;">
                                <?php echo $row['category_name'] ? htmlspecialchars($row['category_name']) : '<span style="color: var(--gray-400); font-style: italic;">Ninguna</span>'; ?>
                            </td>
                            <td style="padding: 1rem;">
                                <?php if ($row['is_active_category']): ?>
                                    <span class="badge" style="background: #e8f5e9; color: #2e7d32;"><i class="fas fa-check"></i> Sí</span>
                                <?php else: ?>
                                    <span class="badge" style="background: #ffebee; color: #c62828;"><i class="fas fa-times"></i> No</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 1rem; text-align: right; white-space: nowrap;">
                                <a href="?action=edit&id=<?php echo $row['id']; ?>" class="btn btn-sm btn-primary" style="padding: 0.4rem 0.8rem; font-size: 0.8rem;"><i class="fas fa-edit"></i> Modificar</a>
                                <?php $delConfirmMsg = (!empty($row['sync_uuid']) && !empty($row['linked_site'])) ? '¿Seguro que deseas eliminar esta noticia? ATENCIÓN: Está vinculada con bandamusicamoratalla.com y también se eliminará allí.' : '¿Seguro que deseas eliminar esta noticia/evento?'; ?>
                                <a href="?action=delete&id=<?php echo $row['id']; ?>" class="btn btn-sm" style="color: white; background: #e74c3c; padding: 0.4rem 0.8rem; font-size: 0.8rem;" onclick="return confirm('<?php echo $delConfirmMsg; ?>')"><i class="fas fa-trash"></i> Borrar</a>
                            </td>
                        <!-- cierra la td de acciones; la de orden ya está arriba -->
                        </tr>
                        <?php
                    }
                    if (!$hasItems) {
                        echo "<tr><td colspan='" . ($hasSortOrderColumn ? 8 : 7) . "' style='text-align: center; padding: 3rem; color: var(--text-light); font-style: italic;'>No hay noticias o eventos creados todavía.</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('searchInput');
        if (searchInput) {
            searchInput.addEventListener('keyup', function() {
                const term = this.value.toLowerCase();
                const rows = document.querySelectorAll('tbody tr');
                rows.forEach(row => {
                    const text = row.textContent.toLowerCase();
                    // Solo ocultar si la fila tiene celdas de datos, no el mensaje de vacío
                    if(row.cells.length > 1) {
                        row.style.display = text.includes(term) ? '' : 'none';
                    }
                });
            });
        }
    });
    </script>

<?php elseif ($action == 'add' || $action == 'edit'): 
    $news_data = ['id' => '', 'title' => '', 'content' => '', 'image_path' => '', 'image_caption' => '', 'image_author' => '', 'event_date' => '', 'start_date' => '', 'end_date' => '', 'is_active_home' => 1, 'category_id' => '', 'category_id_2' => '', 'category_id_3' => '', 'is_active_category' => 0, 'use_latest_gallery_image' => 0, 'source_url' => ''];
    if ($action == 'edit' && isset($_GET['id'])) {
        $stmt = $pdo->prepare("SELECT * FROM news_events WHERE id = ?");
        $stmt->execute([$_GET['id']]);
        $fetched = $stmt->fetch();
        if ($fetched) {
            $news_data = array_merge($news_data, $fetched);
        } else {
            http_response_code(404);
            $_GET['code'] = 404;
            require dirname(__DIR__) . '/error.php';
            exit;
        }
    }
    
    // Obtener categorías para dropdown
    $cats = $pdo->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll();
    
    // Obtener iconos ya usados en noticias
    $usedIcons = $pdo->query("SELECT DISTINCT icon FROM news_events WHERE icon IS NOT NULL AND icon != ''")->fetchAll(PDO::FETCH_COLUMN);
    $allIconsOptions = getConsolidatedIconOptions($pdo, $usedIcons);
?>
    <div class="card" style="max-width: 920px; margin: 0 auto;">
        <h3 style="color: var(--primary); margin-bottom: 0.5rem;">
            <?php echo $action == 'add' ? '<i class="fas fa-plus-circle"></i> Añadir Nueva Noticia / Evento' : '<i class="fas fa-edit"></i> Modificar Noticia / Evento'; ?>
        </h3>
        <p style="color: #666; font-size: 0.85rem; margin-bottom: 1.5rem;">Configura la información manualmente o utiliza el localizador supervisado con IA para buscar noticias de Moratalla y generar el borrador.</p>

        <?php require_once 'inc/ai_news_panel.php'; ?>

        <div id="supervisedDraftReadyBanner" style="display: none; background: #ecfdf5; border: 2px solid #10b981; color: #065f46; padding: 1rem 1.2rem; border-radius: 10px; margin-bottom: 1.5rem; font-size: 0.92rem;"></div>
        
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="id" value="<?php echo htmlspecialchars($news_data['id']); ?>">
            <input type="hidden" name="source_url" id="hiddenSourceUrl" value="<?php echo htmlspecialchars($news_data['source_url'] ?? ''); ?>">
            <input type="hidden" name="ai_original_title" id="hiddenAiOriginalTitle" value="">
            <input type="hidden" name="ai_source_name" id="hiddenAiSourceName" value="">
            <input type="hidden" name="preselected_image_path" id="preselectedImagePathInput" value="">
            
            <div style="margin-bottom: 1.5rem; display:flex; gap:1rem; align-items:flex-end;">
                <div style="flex:1;">
                    <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Título</label>
                    <input type="text" name="title" required value="<?php echo htmlspecialchars($news_data['title']); ?>" style="width:100%; padding:0.8rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 1rem;">
                </div>
                <div style="min-width:110px;">
                    <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);"><i class="fas fa-sort"></i> Orden</label>
                    <input type="number" name="sort_order_news" value="<?php echo (int)($news_data['sort_order'] ?? 0); ?>" style="width:100%; padding:0.8rem; border:1px solid var(--gray-300); border-radius:8px; font-size:1rem; text-align:center;">
                    <small style="color:#888; display:block; margin-top:0.3rem; font-size:0.75rem;">Menor = primero</small>
                </div>
            </div>
            
            <div style="margin-bottom: 1.5rem;">
                <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Contenido</label>
                <textarea id="news_content" name="content" style="width:100%; height: 200px; padding:0.8rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 1rem; font-family: inherit;"><?php echo htmlspecialchars($news_data['content']); ?></textarea>
            </div>
            
            <div style="margin-bottom: 1.5rem; display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div>
                    <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Fecha de la Noticia / Evento (Día/Mes/Año)</label>
                    <input type="date" name="event_date" id="newsEventDateInput" value="<?php echo htmlspecialchars($news_data['event_date'] ?? ''); ?>" style="width:100%; padding:0.8rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 1rem; background: white;">
                    <div id="aiDateDetectionNotice" style="margin-top: 6px;"></div>
                    <small style="color: #666; display: block; margin-top: 0.4rem;">Indica la fecha real en la que ocurrió o se publicó la noticia (la IA la detecta del artículo original; si no se localiza, debes indicarla aquí).</small>
                </div>
                <div>
                    <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Imagen Principal, Documento PDF o Vídeo</label>
                    <input type="file" name="news_image" accept="image/*,video/*,application/pdf" style="width:100%; padding:0.6rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 1rem; background: white;">
                    
                    <!-- Vista previa de Imagen Principal Preseleccionada desde el Asistente IA (Opciones A, B o C) -->
                    <div id="preselectedMainImagePreviewBox" style="display: none; margin-top: 0.6rem; padding: 0.6rem; background: #f5f3ff; border: 2px solid #8b5cf6; border-radius: 8px; align-items: center; gap: 10px;">
                        <img id="preselectedMainImageThumb" src="" style="width: 90px; height: 60px; object-fit: cover; border-radius: 6px; border: 1px solid #ddd6fe;">
                        <div style="flex: 1; display: flex; flex-direction: column; gap: 3px;">
                            <span id="preselectedMainImageOriginBadge" style="font-size: 0.74rem; font-weight: 700; color: #5b21b6; background: #ede9fe; padding: 2px 8px; border-radius: 10px; align-self: flex-start;">Imagen IA</span>
                            <small style="color: #4c1d95; font-size: 0.76rem;">Seleccionada como imagen principal (con marca de agua).</small>
                            <button type="button" onclick="clearPreselectedMainImage()" style="align-self: flex-start; background: #fee2e2; color: #b91c1c; border: none; padding: 2px 8px; border-radius: 4px; font-size: 0.74rem; font-weight: 700; cursor: pointer;">
                                <i class="fas fa-times"></i> Quitar selección
                            </button>
                        </div>
                    </div>

                    <?php if ($news_data['image_path']): 
                        $curExt = strtolower(pathinfo($news_data['image_path'], PATHINFO_EXTENSION));
                        $curIsVid = in_array($curExt, ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', '3gp']);
                    ?>
                        <div style="margin-top: 0.5rem; display: flex; align-items: center; gap: 10px;">
                            <?php if($curExt == 'pdf'): ?>
                                <div style="width: 80px; height: 50px; background: #e74c3c; color: white; display:flex; align-items:center; justify-content:center; border-radius: 4px;"><i class="fas fa-file-pdf fa-2x"></i></div>
                            <?php elseif($curIsVid): ?>
                                <div style="width: 80px; height: 50px; background: #333; color: white; display:flex; align-items:center; justify-content:center; border-radius: 4px;"><i class="fas fa-video fa-2x"></i></div>
                            <?php else: ?>
                                <img src="../<?php echo htmlspecialchars($news_data['image_path']); ?>" style="width: 80px; height: 50px; object-fit: cover; border-radius: 4px;">
                            <?php endif; ?>
                            <div style="display:flex; flex-direction:column; gap:4px;">
                                <small style="color: #666;">Archivo actual. Si subes otro, se reemplazará.</small>
                                <label style="color: #e74c3c; font-size: 0.85rem; cursor: pointer; display: flex; align-items: center; gap: 5px;">
                                    <input type="checkbox" name="delete_main_image" value="1"> <i class="fas fa-trash"></i> Eliminar este archivo
                                </label>
                            </div>
                        </div>
                    <?php endif; ?>
                    <input type="text" name="image_caption" value="<?php echo htmlspecialchars($news_data['image_caption'] ?? ''); ?>" placeholder="Descripción o pie de foto (opcional)" style="width:100%; padding:0.6rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 0.9rem; margin-top: 0.8rem; background: white;">
                    <input type="text" name="image_author" value="<?php echo htmlspecialchars($news_data['image_author'] ?? ''); ?>" placeholder="Autor/a de la foto (opcional)" style="width:100%; padding:0.6rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 0.9rem; margin-top: 0.5rem; background: white;">
                </div>
            </div>

            <div style="background: var(--gray-100); padding: 1.5rem; border-radius: 8px; margin-bottom: 1.5rem; border: 1px solid var(--gray-200);">
                <h4 style="margin-bottom: 1rem; color: var(--primary);"><i class="fas fa-globe"></i> Configuración de Visualización</h4>
                
                <div style="margin-bottom: 1.2rem; display: flex; align-items: center; gap: 10px;">
                    <input type="checkbox" name="is_active_home" id="is_active_home" value="1" <?php echo ($news_data['is_active_home'] ? 'checked' : ''); ?> style="transform: scale(1.3); cursor: pointer;">
                    <label for="is_active_home" style="font-weight: 600; color: var(--text); cursor: pointer; user-select: none;">Mostrar en la Página de Inicio</label>
                </div>

                <div style="margin-bottom: 1.2rem; display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                    <div>
                        <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Fecha de Inicio de Visibilidad (Opcional)</label>
                        <input type="datetime-local" name="start_date" value="<?php echo htmlspecialchars($news_data['start_date'] ?? ''); ?>" style="width:100%; padding:0.8rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 1rem; background: white;">
                    </div>
                    <div>
                        <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Fecha de Fin de Visibilidad (Opcional)</label>
                        <input type="datetime-local" name="end_date" value="<?php echo htmlspecialchars($news_data['end_date'] ?? ''); ?>" style="width:100%; padding:0.8rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 1rem; background: white;">
                    </div>
                </div>
                <small style="color: #666; display: block; margin-bottom: 1rem;">Si defines fechas y activas la casilla "Mostrar en la Página de Inicio", la noticia solo se mostrará dentro de ese periodo. Si dejas las fechas en blanco, se mostrará siempre que la casilla esté activa.</small>
                
                <div style="margin-bottom: 1.2rem; display: flex; align-items: center; gap: 10px;">
                    <input type="checkbox" name="use_latest_gallery_image" id="use_latest_gallery_image" value="1" <?php echo (!empty($news_data['use_latest_gallery_image']) ? 'checked' : ''); ?> style="transform: scale(1.3); cursor: pointer;">
                    <label for="use_latest_gallery_image" style="font-weight: 600; color: var(--text); cursor: pointer; user-select: none;">Usar la última imagen de galería subida como imagen principal</label>
                </div>
                
                <div style="border-top: 1px solid var(--gray-300); margin: 1rem 0; padding-top: 1rem;">
                    <div style="margin-bottom: 1rem; display: flex; gap: 1rem; flex-wrap: wrap;">
                        <div style="flex: 1; min-width: 200px;">
                            <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Vincular con una Categoría / Sección (Opcional)</label>
                            <select name="category_id" style="width:100%; padding:0.8rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 1rem; background: white;">
                                <option value="">-- No vincular a ninguna categoría --</option>
                                <?php foreach($cats as $c): ?>
                                    <option value="<?php echo $c['id']; ?>" <?php echo ($c['id'] == $news_data['category_id'] ? 'selected' : ''); ?>><?php echo htmlspecialchars($c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div style="flex: 1; min-width: 200px;">
                            <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Categoría 2 (Opcional)</label>
                            <select name="category_id_2" style="width:100%; padding:0.8rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 1rem; background: white;">
                                <option value="">-- Ninguna --</option>
                                <?php foreach($cats as $c): ?>
                                    <option value="<?php echo $c['id']; ?>" <?php echo ($c['id'] == $news_data['category_id_2'] ? 'selected' : ''); ?>><?php echo htmlspecialchars($c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div style="flex: 1; min-width: 200px;">
                            <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Categoría 3 (Opcional)</label>
                            <select name="category_id_3" style="width:100%; padding:0.8rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 1rem; background: white;">
                                <option value="">-- Ninguna --</option>
                                <?php foreach($cats as $c): ?>
                                    <option value="<?php echo $c['id']; ?>" <?php echo ($c['id'] == $news_data['category_id_3'] ? 'selected' : ''); ?>><?php echo htmlspecialchars($c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 1rem;">
                        <input type="checkbox" name="is_active_category" id="is_active_category" value="1" <?php echo ($news_data['is_active_category'] ? 'checked' : ''); ?> style="transform: scale(1.3); cursor: pointer;">
                        <label for="is_active_category" style="font-weight: 600; color: var(--text); cursor: pointer; user-select: none;">Mostrar en la categoría seleccionada (cuando no esté visible o activa en Inicio)</label>
                    </div>

                    <div style="margin-bottom: 1rem;">
                        <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Icono para el Menú (Aparecerá junto al título en el desplegable)</label>
                        <?php renderIconPickerField($news_data['icon'] ?? '📰', $allIconsOptions, 'icon', 'newsIconInput', 'Selecciona un emoji/icono de la lista, escribe uno manual o sube un archivo .svg o .png.'); ?>
                    </div>

                    <?php $isNewsLinked = !empty($news_data['sync_uuid']) && !empty($news_data['linked_site']); ?>
                    <div style="margin-top: 1.2rem; padding: 1rem 1.2rem; border-radius: 8px; border: 2px solid <?php echo $isNewsLinked ? '#0284c7' : '#cbd5e1'; ?>; background: <?php echo $isNewsLinked ? '#f0f9ff' : '#f8fafc'; ?>;">
                        <div style="display: flex; align-items: flex-start; gap: 10px;">
                            <input type="checkbox" name="share_with_banda" id="share_with_banda" value="1" <?php echo $isNewsLinked ? 'checked disabled' : ''; ?> style="transform: scale(1.3); margin-top: 3px; cursor: pointer;">
                            <?php if ($isNewsLinked): ?>
                                <input type="hidden" name="share_with_banda" value="1">
                            <?php endif; ?>
                            <div>
                                <label for="share_with_banda" style="font-weight: 700; color: <?php echo $isNewsLinked ? '#0369a1' : '#1e293b'; ?>; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                                    <i class="fas fa-link"></i>
                                    <?php echo $isNewsLinked ? 'Noticia VINCULADA con bandamusicamoratalla.com' : 'Compartir también en bandamusicamoratalla.com'; ?>
                                </label>
                                <small style="display: block; color: #475569; margin-top: 4px; line-height: 1.35;">
                                    <?php if ($isNewsLinked): ?>
                                        Esta noticia está enlazada bidireccionalmente (ID remoto: #<?php echo (int)($news_data['linked_news_id'] ?? 0); ?>). Cualquier modificación o eliminación aquí se propagará automáticamente a <b>bandamusicamoratalla.com</b>.
                                    <?php else: ?>
                                        Si marcas esta casilla, al guardar se publicará también en <b>bandamusicamoratalla.com</b> y quedarán vinculadas bidireccionalmente.
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>
                    </div>
                    </div>
                </div>
            </div>
            
            <!-- Galería de Imágenes Adicionales -->
            <div style="background: white; padding: 1.5rem; border-radius: 8px; margin-bottom: 1.5rem; border: 1px solid var(--gray-200);">
                <h4 style="margin-bottom: 1rem; color: var(--primary);"><i class="fas fa-images"></i> Galería de Imágenes Adicionales</h4>

                <!-- Contenedor de imágenes combinadas desde las Opciones A, B y C -->
                <div id="preselectedGalleryWrapper" style="display: none; margin-bottom: 1.5rem; padding: 1rem; background: #faf5ff; border: 1px dashed #a855f7; border-radius: 8px;">
                    <label style="display: block; margin-bottom: 0.6rem; font-weight: 700; color: #5b21b6; font-size: 0.9rem;">
                        <i class="fas fa-layer-group"></i> Imágenes combinadas desde el Asistente IA (Opciones A / B / C) listas para añadir a la galería al Guardar:
                    </label>
                    <div id="preselectedGalleryItemsContainer" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(145px, 1fr)); gap: 0.8rem;"></div>
                </div>
                
                <div style="margin-bottom: 1.5rem;">
                    <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Subir Imágenes, PDFs o Vídeos de Galería</label>
                    <?php if ($isNewsLinked): ?>
                        <div style="margin-bottom: 0.7rem; padding: 0.65rem 0.9rem; background: #e0f2fe; border: 1px solid #7dd3fc; border-radius: 6px; display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" id="shareGalleryWithBanda" name="share_media_with_banda" value="1" checked style="transform: scale(1.2); cursor: pointer;">
                            <label for="shareGalleryWithBanda" style="font-size: 0.88rem; font-weight: 600; color: #0369a1; cursor: pointer;">
                                <i class="fas fa-share-alt"></i> Noticia vinculada: compartir también estos archivos (imágenes, PDF, vídeos) con bandamusicamoratalla.com
                            </label>
                        </div>
                    <?php endif; ?>
                    <input type="file" id="ajaxGalleryUpload" name="gallery_images[]" multiple accept="image/*,application/pdf,video/*" style="width:100%; padding:0.6rem; border:1px solid var(--gray-300); border-radius:8px; font-size: 1rem; background: white;">
                    <small style="color: #666; display: block; margin-top: 0.4rem;">Puedes seleccionar múltiples archivos para la galería de esta noticia (las imágenes serán procesadas con marca de agua, los PDFs y vídeos se subirán tal cual).</small>
                    <div id="ajaxUploadProgress" style="display:none; margin-top:10px; color:var(--primary); font-size:0.95rem; font-weight:bold;"><i class="fas fa-spinner fa-spin"></i> Subiendo y procesando archivos, por favor espere...</div>
                </div>
                
                <?php if ($action == 'edit' && !empty($news_data['id'])): ?>
                    <label style="display:block; margin-bottom: 0.5rem; font-weight: 600; color: var(--primary);">Imágenes de la Galería Actual (Ajustar Orden y Borrar)</label>
                    <div id="galleryGrid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 1rem; margin-top: 1rem;">
                        <?php 
                        $stmtImg = $pdo->prepare("SELECT * FROM news_images WHERE news_id = ? ORDER BY sort_order ASC, id ASC");
                        $stmtImg->execute([$news_data['id']]);
                        $gallery = $stmtImg->fetchAll();
                        foreach ($gallery as $gimg): ?>
                            <div style="border: 1px solid var(--gray-200); border-radius: 8px; padding: 0.5rem; background: var(--gray-100); text-align: center; position: relative;">
                                <?php if(strtolower(pathinfo($gimg['image_path'], PATHINFO_EXTENSION)) == 'pdf'): ?>
                                    <div style="width: 100%; height: 80px; background: #e74c3c; color: white; display:flex; align-items:center; justify-content:center; border-radius: 4px; margin-bottom: 0.2rem;"><i class="fas fa-file-pdf fa-2x"></i></div>
                                <?php elseif ($gimg['is_video']): ?>
                                    <video src="../<?php echo htmlspecialchars($gimg['image_path']); ?>" style="width: 100%; height: 80px; object-fit: cover; border-radius: 4px; margin-bottom: 0.2rem; background: #000;" controls preload="metadata"></video>
                                <?php else: ?>
                                    <img src="../<?php echo htmlspecialchars($gimg['image_path']); ?>" style="width: 100%; height: 80px; object-fit: cover; border-radius: 4px; margin-bottom: 0.2rem;">
                                <?php endif; ?>
                                <div style="font-family: monospace; font-size: 0.6rem; color: #666; word-break: break-all; text-align: center; line-height: 1.1; margin-bottom: 0.5rem;">
                                    /<?php echo htmlspecialchars($gimg['image_path']); ?>
                                </div>
                                <div style="display: flex; align-items: center; justify-content: space-between; gap: 5px; margin-bottom: 0.3rem;">
                                    <span style="font-size: 0.75rem; color: var(--text-light);">Orden:</span>
                                    <input type="number" name="sort_order[<?php echo $gimg['id']; ?>]" value="<?php echo (int)$gimg['sort_order']; ?>" style="width: 50px; padding: 2px 4px; font-size: 0.75rem; border: 1px solid var(--gray-300); border-radius: 4px; text-align: center;">
                                </div>
                                <input type="text" name="captions[<?php echo $gimg['id']; ?>]" value="<?php echo htmlspecialchars($gimg['caption'] ?? ''); ?>" placeholder="Descripción" style="width: 100%; padding: 4px; font-size: 0.75rem; border: 1px solid var(--gray-300); border-radius: 4px; text-align: center; margin-bottom: 0.3rem;">
                                <input type="text" name="authors[<?php echo $gimg['id']; ?>]" value="<?php echo htmlspecialchars($gimg['author'] ?? ''); ?>" placeholder="Autor/a de la foto" style="width: 100%; padding: 4px; font-size: 0.75rem; border: 1px solid var(--gray-300); border-radius: 4px; text-align: center; margin-bottom: 0.5rem;">
                                <label style="display: flex; align-items: center; gap: 5px; font-size: 0.75rem; color: #e74c3c; cursor: pointer; justify-content: center; background: #fdf3f2; border: 1px solid #fbdad7; padding: 4px; border-radius: 4px;">
                                    <input type="checkbox" name="delete_gallery[]" value="<?php echo $gimg['id']; ?>"> <b>Borrar archivo</b>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <div style="display: flex; gap: 10px; margin-top: 2.5rem; border-top: 1px solid var(--gray-200); padding-top: 1.5rem;">
                <button type="submit" class="btn btn-primary" style="border: 2px solid var(--primary-dark);"><i class="fas fa-save"></i> Guardar</button>
                <a href="news.php<?php echo !empty($news_data['id']) ? '#row-'.$news_data['id'] : ''; ?>" class="btn" style="background: var(--gray-200); color: var(--text);"><i class="fas fa-times"></i> Cancelar</a>
            </div>
        </form>
    </div>
    
    <script>
    document.getElementById('ajaxGalleryUpload').addEventListener('change', function(e) {
        const newsId = '<?php echo $news_data['id'] ?? ''; ?>';
        // Si no hay newsId es que estamos creando una nueva noticia, en ese caso 
        // las imágenes se subirán al darle a Guardar Todo por el form normal.
        if (!newsId) return; 
        
        const files = e.target.files;
        if (files.length === 0) return;
        
        const formData = new FormData();
        formData.append('ajax_upload', '1');
        formData.append('news_id', newsId);
        const shareChk = document.getElementById('shareGalleryWithBanda');
        formData.append('share_with_linked', (shareChk && shareChk.checked) ? '1' : '0');
        
        for (let i = 0; i < files.length; i++) {
            formData.append('gallery_images[]', files[i]);
        }
        
        const progress = document.getElementById('ajaxUploadProgress');
        progress.style.display = 'block';
        
        fetch('news.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            progress.style.display = 'none';
            if (data.success) {
                // Insertar nuevas miniaturas al vuelo sin recargar la página
                const grid = document.getElementById('galleryGrid');
                if (grid) {
                    data.files.forEach(file => {
                        let content = '';
                        if (file.is_pdf) {
                            content = '<div style="width: 100%; height: 80px; background: #e74c3c; color: white; display:flex; align-items:center; justify-content:center; border-radius: 4px; margin-bottom: 0.5rem;"><i class="fas fa-file-pdf fa-2x"></i></div>';
                        } else if (file.is_video) {
                            content = '<video src="../' + file.path + '" style="width: 100%; height: 80px; object-fit: cover; border-radius: 4px; margin-bottom: 0.5rem; background: #000;" controls preload="metadata"></video>';
                        } else {
                            content = '<img src="../' + file.path + '" style="width: 100%; height: 80px; object-fit: cover; border-radius: 4px; margin-bottom: 0.5rem;">';
                        }
                        
                        const div = document.createElement('div');
                        div.style.cssText = 'border: 1px solid #10b981; border-radius: 8px; padding: 0.5rem; background: #ecfdf5; text-align: center; position: relative; animation: highlight 2s ease-out;';
                        div.innerHTML = content + 
                            '<div style="display: flex; align-items: center; justify-content: space-between; gap: 5px; margin-bottom: 0.3rem;">' +
                            '<span style="font-size: 0.75rem; color: var(--text-light);">Orden:</span>' +
                            '<input type="number" name="sort_order[' + file.id + ']" value="0" style="width: 50px; padding: 2px 4px; font-size: 0.75rem; border: 1px solid var(--gray-300); border-radius: 4px; text-align: center;">' +
                            '</div>' +
                            '<input type="text" name="captions[' + file.id + ']" value="" placeholder="Descripción" style="width: 100%; padding: 4px; font-size: 0.75rem; border: 1px solid var(--gray-300); border-radius: 4px; text-align: center; margin-bottom: 0.3rem;">' +
                            '<input type="text" name="authors[' + file.id + ']" value="" placeholder="Autor/a de la foto" style="width: 100%; padding: 4px; font-size: 0.75rem; border: 1px solid var(--gray-300); border-radius: 4px; text-align: center; margin-bottom: 0.5rem;">' +
                            '<label style="display: flex; align-items: center; gap: 5px; font-size: 0.75rem; color: #e74c3c; cursor: pointer; justify-content: center; background: #fdf3f2; border: 1px solid #fbdad7; padding: 4px; border-radius: 4px;">' +
                            '<input type="checkbox" name="delete_gallery[]" value="' + file.id + '"> <b>Borrar archivo</b>' +
                            '</label>';
                        
                        grid.appendChild(div);
                    });
                }
                
                // Limpiar input para permitir subir la misma imagen si hubo error
                e.target.value = '';
                
                // Mostrar alert opcional o feedback toast si hubiera
                alert('¡Archivos subidos y adjuntados con éxito a la galería!');
            } else {
                alert('Hubo un problema al subir los archivos.');
            }
        })
        .catch(err => {
            progress.style.display = 'none';
            console.error(err);
            alert('Error de conexión al intentar subir los archivos.');
        });
    });
    </script>
    <style>
    @keyframes highlight {
        from { background: #6ee7b7; border-color: #059669; }
        to { background: #ecfdf5; border-color: #10b981; }
    }
    </style>

    <!-- TinyMCE Visual Editor -->
    <script src="https://cdn.jsdelivr.net/npm/tinymce@6.8.3/tinymce.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        tinymce.init({
            selector: '#news_content',
            language: 'es',
            plugins: 'code lists link image table media help wordcount fullscreen',
            toolbar: 'undo redo | fontfamily fontsize blocks | bold italic forecolor backcolor | alignleft aligncenter alignright alignjustify | bullist numlist | link image media table | fullscreen code',
            height: 500,
            menubar: false,
            valid_elements: '*[*]',
            extended_valid_elements: '*[*]',
            valid_children: '+body[style],+div[style]',
            cleanup: false,
            verify_html: false,
            entity_encoding: "raw",
            promotion: false, // hide 'upgrade' button
            branding: false // hide 'Powered by TinyMCE'
        });
    });
    </script>
<?php endif; ?>

<?php adminFooter(); ?>
