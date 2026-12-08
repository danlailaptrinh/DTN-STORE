<?php

use App\Helpers\AuthMiddleware;
use App\Helpers\SecurityHelper;
use App\Helpers\SessionHelper;

require_once __DIR__ . '/helpers/SessionHelper.php';
require_once __DIR__ . '/helpers/SecurityHelper.php';
require_once __DIR__ . '/helpers/AuthMiddleware.php';

SessionHelper::start();
defined('APP_NAME') || define('APP_NAME', 'DTD STORE');

$route  = $_GET['route'] ?? '/admin';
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

AuthMiddleware::requireRole('admin');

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
    case $route === '/admin':
        $dispatch('DashboardController', 'index');

        // --- PRODUCTS ---
    case $route === '/admin/products':
        $dispatch('ProductController', 'index');
    case $route === '/admin/products/create':
        $dispatch('ProductController', 'create');
    case $route === '/admin/products/store':
        $dispatch('ProductController', 'store');
    case $route === '/admin/products/delete':
        $dispatch('ProductController', 'delete', [], 'POST');
    case (bool) preg_match('~^/admin/products/(edit|update)/([1-9][0-9]*)$~', $route, $m):
        $dispatch('ProductController', $m[1], [(int) $m[2]]);
    case (bool) preg_match('~^/admin/products/([1-9][0-9]*)/images(?:/(upload|primary|delete))?$~', $route, $m):
        $map = ['upload' => 'uploadImages', 'primary' => 'setPrimaryImage', 'delete' => 'deleteImage'];
        $dispatch('ProductController', $map[$m[2] ?? ''] ?? 'images', [(int) $m[1]]);
    case (bool) preg_match('~^/admin/products/([1-9][0-9]*)/variants(?:/store)?$~', $route, $m):
        $dispatch('ProductVariantController', str_ends_with($route, '/store') ? 'store' : 'index', [(int) $m[1]]);

        // --- VARIANTS ---
    case $route === '/admin/variants/delete':
        $dispatch('ProductVariantController', 'delete', [], 'POST');
    case (bool) preg_match('~^/admin/variants/(edit|update)/([1-9][0-9]*)$~', $route, $m):
        $dispatch('ProductVariantController', $m[1], [(int) $m[2]], $m[1] === 'edit' ? 'GET' : 'POST');

        // --- CATEGORIES ---
    case $route === '/admin/categories':
        $dispatch('CategoryController', 'index', [], 'GET');
    case $route === '/admin/categories/create':
        $dispatch('CategoryController', 'create', [], 'GET');
    case $route === '/admin/categories/store':
        $dispatch('CategoryController', 'store', [], 'POST');
    case $route === '/admin/categories/delete':
        $dispatch('CategoryController', 'delete', [], 'POST');
    case (bool) preg_match('~^/admin/categories/(edit|update)/([1-9][0-9]*)$~', $route, $m):
        $dispatch('CategoryController', $m[1], [(int) $m[2]], $m[1] === 'edit' ? 'GET' : 'POST');

        // --- USERS ---
    case $route === '/admin/users' || $route === '/admin/user':
        $dispatch('UserController', 'index', [], 'GET');
    case $route === '/admin/users/create':
        $dispatch('UserController', 'create', [], 'GET');
    case $route === '/admin/users/store':
        $dispatch('UserController', 'store', [], 'POST');
    case $route === '/admin/users/update-role':
        $dispatch('UserController', 'updateRole', [], 'POST');
    case $route === '/admin/users/toggle-status':
        $dispatch('UserController', 'toggleStatus', [], 'POST');
    case (bool) preg_match('~^/admin/users?/([1-9][0-9]*)$~', $route, $m):
        $dispatch('UserController', 'detail', [(int) $m[1]], 'GET');

        // --- ORDERS ---
    case $route === '/admin/orders':
        $dispatch('OrderController', 'index', [], 'GET');
    case (bool) preg_match('~^/admin/orders/([1-9][0-9]*)$~', $route, $m):
        $dispatch('OrderController', 'detail', [(int) $m[1]], 'GET');
    case (bool) preg_match('~^/admin/orders/([1-9][0-9]*)/(status|payment|assign)$~', $route, $m):
        $actionMap = [
            'status'  => 'updateStatus',
            'payment' => 'updatePayment',
            'assign'  => 'assign',
        ];
        $dispatch('OrderController', $actionMap[$m[2]], [(int) $m[1]], 'POST');
}

// 3. Các route chưa triển khai (501) hoặc không tồn tại (404)
$currentUser = SessionHelper::getUser();

$meta = match (true) {
    (bool) preg_match('~^/admin/reviews(?:$|/toggle)$~', $route) => [
        'code'      => 501,
        'is501'     => true,
        'menu'      => 'reviews',
        'badge'     => 'bg-warning text-dark',
        'badgeText' => 'Chức năng đang phát triển',
        'title'     => 'Đánh giá & Bình luận',
        'desc'      => 'ReviewController chưa được triển khai nghiệp vụ.',
    ],
    default => [
        'code'      => 404,
        'is501'     => false,
        'menu'      => '',
        'badge'     => 'bg-danger',
        'badgeText' => 'HTTP 404',
        'title'     => 'Không tìm thấy trang yêu cầu',
        'desc'      => 'Đường dẫn không tồn tại trong hệ thống quản trị.',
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
            <a href="<?= SecurityHelper::url('/admin/products') ?>" class="btn btn-dtd">
                <i class="bi bi-phone me-1"></i>Đi tới Quản lý sản phẩm
            </a>
            <?php if ($meta['is501']): ?>
                <a href="<?= SecurityHelper::url('/admin/categories') ?>" class="btn btn-outline-secondary">
                    <i class="bi bi-tags me-1"></i>Đi tới Quản lý danh mục
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/view/layout/footer.php'; ?>