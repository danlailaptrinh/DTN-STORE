<?php

use App\Helpers\AuthMiddleware;
use App\Helpers\SecurityHelper;
use App\Helpers\SessionHelper;

require_once __DIR__ . '/../config/view_helpers.php';
require_once __DIR__ . '/../admin/helpers/AuthMiddleware.php';

SessionHelper::start();
defined('APP_NAME') || define('APP_NAME', 'DTD STORE');

$route  = $_GET['route'] ?? '/employee';
$method = $_SERVER['REQUEST_METHOD'];

if (!is_string($route) || strlen($route) > 200) {
    http_response_code(400);
    exit('Route không hợp lệ');
}

// 1. Xử lý đăng xuất
if ($route === '/logout') {
    if ($method === 'POST') {
        if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF không hợp lệ');
        }
        SessionHelper::logout();
    }
    header('Location: ' . SecurityHelper::url('/'), true, 302);
    exit;
}

AuthMiddleware::requireRole(['admin', 'employee']);

// Helper khởi tạo Controller & kiểm tra HTTP Method
$dispatch = function (string $controllerName, string $action, array $params = [], ?string $reqMethod = null) use ($method) {
    if ($reqMethod && $method !== $reqMethod) {
        http_response_code(405);
        exit("Chỉ chấp nhận $reqMethod");
    }
    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . "/controller/{$controllerName}.php";
    (new $controllerName($pdo))->$action(...$params);
    exit;
};

// 2. Điều hướng các route chính thức
switch (true) {
    // --- DASHBOARD ---
    case $route === '/employee' || $route === '/employee/':
        $dispatch('DashboardController', 'index', [], 'GET');

        // --- DANH SÁCH ĐƠN HÀNG ĐƯỢC GIAO ---
    case $route === '/employee/orders' || $route === '/employee/orders/':
        $dispatch('OrderController', 'index', [], 'GET');
    case (bool) preg_match('~^/employee/orders/(?:detail/)?([1-9][0-9]*)$~', $route, $m):
        $dispatch('OrderController', 'detail', [(int) $m[1]], 'GET');
    case (bool) preg_match('~^/employee/orders/([1-9][0-9]*)/status$~', $route, $m):
        $dispatch('OrderController', 'updateStatus', [(int) $m[1]], 'POST');
}

// 3. Các route chưa triển khai (501) hoặc không tồn tại (404)
$currentUser = SessionHelper::getUser();

$meta = match (true) {
    default => [
        'code'      => 404,
        'is501'     => false,
        'menu'      => '',
        'badge'     => 'bg-danger',
        'badgeText' => 'HTTP 404',
        'title'     => 'Không tìm thấy trang yêu cầu',
        'desc'      => 'Đường dẫn không tồn tại trong khu vực Nhân viên.',
    ],
};
http_response_code($meta['code']);
$activeMenu = $meta['menu'];
$pageTitle  = ($meta['is501'] ? $meta['title'] : '404 - Không tìm thấy trang') . ' | ' . APP_NAME;
require __DIR__ . '/view/layout/header.php';
?>
<div class="card border-0 shadow-sm my-3">
    <div class="card-body p-4 p-md-5 text-center">
        <span class="badge <?= $meta['badge'] ?> mb-3 px-3 py-2"><?= $meta['badgeText'] ?></span>
        <h1 class="h4 fw-bold mb-2"><?= SecurityHelper::e($meta['title']) ?></h1>
        <p class="text-muted mb-2"><?= SecurityHelper::e($meta['desc']) ?></p>
        <p class="text-muted small mb-4">Route hiện tại: <code><?= SecurityHelper::e($route) ?></code>.</p>
        <div class="d-flex flex-wrap justify-content-center gap-2">
            <a href="<?= SecurityHelper::url('/employee') ?>" class="btn btn-dtd">
                <i class="bi bi-speedometer2 me-1"></i>Về Tổng quan Nhân viên
            </a>
            <a href="<?= SecurityHelper::url('/') ?>" class="btn btn-outline-secondary">
                <i class="bi bi-shop me-1"></i>Trang chủ Client
            </a>
        </div>
    </div>
</div>
<?php require __DIR__ . '/view/layout/footer.php'; ?>