<?php
declare(strict_types=1);
/**
* ITCS333 Project starter — m2_catalog handler (module m2_catalog)
* Implement the endpoints in contracts/ for your module.
* The routing context is in $GLOBALS['__route'] ('area', 'module', 'rest').
* Use db() from src/db.php and the helpers in src/http.php.
*/
$rest = trim((string) ($GLOBALS['__route']['rest'] ?? ''), '/');
$method = strtoupper(http_method());
if ($method !== 'GET') {
   send_error(405, 'METHOD_NOT_ALLOWED');
}
$pdo = db();
$segments = $rest === '' ? [] : explode('/', $rest);
if ($segments === ['products']) {
   $sql = 'SELECT id, category_id, name, price, stock FROM products WHERE 1=1';
   $params = [];
   if (isset($_GET['category_id']) && $_GET['category_id'] !== '') {
       $categoryId = param_id((string) $_GET['category_id']);
       if ($categoryId === null) {
           send_error(400, 'INVALID_CATEGORY_ID');
       }
       $sql .= ' AND category_id = :category_id';
       $params[':category_id'] = $categoryId;
   }
   if (isset($_GET['q']) && trim((string) $_GET['q']) !== '') {
       $sql .= ' AND LOWER(name) LIKE :q';
       $params[':q'] = '%' . strtolower(trim((string) $_GET['q'])) . '%';
   }
   $sql .= ' ORDER BY id ASC';
   $stmt = $pdo->prepare($sql);
   $stmt->execute($params);
   $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
   foreach ($rows as &$row) {
       $row['id'] = (int) $row['id'];
       $row['category_id'] = (int) $row['category_id'];
       $row['price'] = is_numeric($row['price']) ? (float) $row['price'] : $row['price'];
       $row['stock'] = (int) $row['stock'];
   }
   unset($row);
   send_json(200, ['data' => $rows]);
}
if (count($segments) === 2 && $segments[0] === 'products') {
   $id = param_id($segments[1]);
   if ($id === null) {
       send_error(404, 'NOT_FOUND');
   }
   $stmt = $pdo->prepare('SELECT id, category_id, name, price, stock FROM products WHERE id = :id');
   $stmt->execute([':id' => $id]);
   $row = $stmt->fetch(PDO::FETCH_ASSOC);
   if (!$row) {
       send_error(404, 'NOT_FOUND');
   }
   $row['id'] = (int) $row['id'];
   $row['category_id'] = (int) $row['category_id'];
   $row['price'] = is_numeric($row['price']) ? (float) $row['price'] : $row['price'];
   $row['stock'] = (int) $row['stock'];
   send_json(200, $row);
}
if ($segments === ['categories']) {
   $stmt = $pdo->query('SELECT id, name FROM categories ORDER BY id ASC');
   $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
   foreach ($rows as &$row) {
       $row['id'] = (int) $row['id'];
   }
   unset($row);
   send_json(200, ['data' => $rows]);
}
send_error(404, 'NOT_FOUND');