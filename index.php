<?php
// GYMAWAYA API - front controller
declare(strict_types=1);

require __DIR__ . '/db.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Accept');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function respond($payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function body(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return $_POST ?: [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function gymOut(array $row): array
{
    $row['payments'] = json_decode((string) $row['payments'], true) ?: [];
    $row['gallery'] = json_decode((string) $row['gallery'], true) ?: [];
    $row['rating_value'] = (float) $row['rating_value'];
    $row['price_value'] = (int) $row['price_value'];
    $row['reviews'] = (int) $row['reviews'];
    $row['current_people'] = (int) $row['current_people'];
    $row['capacity'] = (int) $row['capacity'];
    return $row;
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . trim(str_replace('/gymawaya-api', '', $path), '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = db();

// GET /api/v1/health
if ($path === '/api/v1/health' || $path === '/health') {
    respond([
        'status' => 'ok',
        'service' => 'gymawaya-api',
        'time' => date('c'),
        'gyms' => (int) $pdo->query('SELECT COUNT(*) FROM gyms')->fetchColumn(),
        'products' => (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn(),
        'orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    ]);
}

// GET /api/v1/gyms
if ($path === '/api/v1/gyms' && $method === 'GET') {
    $search = trim((string) ($_GET['search'] ?? ''));
    $area = trim((string) ($_GET['area'] ?? ''));
    $sql = 'SELECT * FROM gyms';
    $where = [];
    $params = [];
    if ($search !== '') {
        $where[] = '(name_ar LIKE :search OR name_en LIKE :search OR area_ar LIKE :search OR address_ar LIKE :search)';
        $params[':search'] = '%' . $search . '%';
    }
    if ($area !== '') {
        $where[] = 'area_ar LIKE :area';
        $params[':area'] = '%' . $area . '%';
    }
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY current_people DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = array_map('gymOut', $stmt->fetchAll(PDO::FETCH_ASSOC));
    respond(['data' => $rows, 'count' => count($rows), 'source' => 'api']);
}

// /api/v1/gyms/{slug} and /api/v1/gyms/{slug}/checkin
if (preg_match('#^/api/v1/gyms/([^/]+)(/checkin)?$#', $path, $m)) {
    $slug = urldecode($m[1]);
    $stmt = $pdo->prepare('SELECT * FROM gyms WHERE url_slug = :slug');
    $stmt->execute([':slug' => $slug]);
    $gym = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$gym) {
        respond(['status' => false, 'message' => 'الجيم غير موجود'], 404);
    }

    if (!empty($m[2])) {
        if ($method !== 'POST') {
            respond(['status' => false, 'message' => 'Method not allowed'], 405);
        }
        $pdo->prepare('INSERT INTO checkins (gym_id, created_at) VALUES (:id, :at)')
            ->execute([':id' => $gym['id'], ':at' => date('c')]);
        $people = (int) $gym['current_people'] + 1;
        $cap = (int) $gym['capacity'];
        if ($cap > 0 && $people > $cap) {
            $people = $cap;
        }
        $pdo->prepare('UPDATE gyms SET current_people = :people WHERE id = :id')
            ->execute([':people' => $people, ':id' => $gym['id']]);
        respond([
            'status' => true,
            'success' => true,
            'message' => 'تم تسجيل دخولك بنجاح — الجيم عرف إنك جوه.',
            'current_people' => $people,
            'capacity' => $cap,
        ]);
    }

    respond(['data' => gymOut($gym)]);
}

// GET /api/v1/products
if ($path === '/api/v1/products' && $method === 'GET') {
    $rows = $pdo->query('SELECT * FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    respond(['data' => $rows, 'count' => count($rows), 'source' => 'api']);
}

// POST /api/v1/orders
if ($path === '/api/v1/orders' && $method === 'POST') {
    $in = body();
    $productId = (int) ($in['product_id'] ?? 0);
    $name = trim((string) ($in['customer_name'] ?? ''));
    $phone = trim((string) ($in['phone'] ?? ''));
    $notes = trim((string) ($in['notes'] ?? ''));

    if ($productId <= 0 || $name === '' || $phone === '') {
        respond(['status' => false, 'message' => 'من فضلك اكتب الاسم ورقم الموبايل واختار المنتج.'], 422);
    }

    $stmt = $pdo->prepare('SELECT id, name_ar, price FROM products WHERE id = :id');
    $stmt->execute([':id' => $productId]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$product) {
        respond(['status' => false, 'message' => 'المنتج غير موجود.'], 404);
    }

    $pdo->prepare('INSERT INTO orders (product_id, customer_name, phone, notes, status, created_at)
                   VALUES (:pid, :name, :phone, :notes, :status, :at)')
        ->execute([
            ':pid' => $productId,
            ':name' => $name,
            ':phone' => $phone,
            ':notes' => $notes,
            ':status' => 'new',
            ':at' => date('c'),
        ]);

    respond([
        'status' => true,
        'success' => true,
        'message' => 'تم استلام طلبك، هنكلمك على ' . $phone . ' لتأكيد التوصيل.',
        'order_id' => (int) $pdo->lastInsertId(),
        'product' => $product,
    ], 201);
}

respond([
    'status' => false,
    'message' => 'Not found',
    'path' => $path,
    'routes' => [
        'GET /api/v1/health',
        'GET /api/v1/gyms',
        'GET /api/v1/gyms/{slug}',
        'POST /api/v1/gyms/{slug}/checkin',
        'GET /api/v1/products',
        'POST /api/v1/orders',
    ],
], 404);
