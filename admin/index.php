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

// 2. Điều hướng các route chính thức bằng switch(true)
switch (true) {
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
    case $route === '/admin/orders/assign':
        $dispatch('OrderController', 'assign', [], 'POST');
    case $route === '/admin/orders/status':
        $dispatch('OrderController', 'updateStatus', [], 'POST');
    case (bool) preg_match('~^/admin/orders/([1-9][0-9]*)$~', $route, $m):
        $dispatch('OrderController', 'detail', [(int) $m[1]], 'GET');
}

// 3. Các route chưa triển khai (501) hoặc không tồn tại (404)
// Route danh sách & thêm mới danh mục
if ($route === '/admin/categories') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        exit('Chỉ chấp nhận GET');
    }
    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/CategoryController.php';
    $controller = new CategoryController($pdo);
    $controller->index();
    exit;
}

if ($route === '/admin/categories/create') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        exit('Chỉ chấp nhận GET');
    }
    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/CategoryController.php';
    $controller = new CategoryController($pdo);
    $controller->create();
    exit;
}

if ($route === '/admin/categories/store') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Chỉ chấp nhận POST');
    }
    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/CategoryController.php';
    $controller = new CategoryController($pdo);
    $controller->store();
    exit;
}

if (preg_match('~^/admin/categories/edit/([1-9][0-9]*)$~', $route, $m)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        exit('Chỉ chấp nhận GET');
    }
    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/CategoryController.php';
    $controller = new CategoryController($pdo);
    $controller->edit((int) $m[1]);
    exit;
}

if (preg_match('~^/admin/categories/update/([1-9][0-9]*)$~', $route, $m)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Chỉ chấp nhận POST');
    }
    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/CategoryController.php';
    $controller = new CategoryController($pdo);
    $controller->update((int) $m[1]);
    exit;
}

if ($route === '/admin/categories/delete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Chỉ chấp nhận POST');
    }
    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/CategoryController.php';
    $controller = new CategoryController($pdo);
    $controller->delete();
    exit;
}

// Router quản lý người dùng & phân quyền (hỗ trợ cả /admin/users và /admin/user)
if (preg_match('~^/admin/users?(?:$|/(?:[1-9][0-9]*|create|store|update-role|edit/[1-9][0-9]*|update/[1-9][0-9]*|delete|toggle-status))$~', $route)) {
    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/UserController.php';
    $controller = new UserController($pdo);

    if ($route === '/admin/users' || $route === '/admin/user') {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            http_response_code(405);
            exit('Chỉ chấp nhận GET');
        }
        $controller->index();
    } elseif (preg_match('~^/admin/users?/([1-9][0-9]*)$~', $route, $m)) {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            http_response_code(405);
            exit('Chỉ chấp nhận GET');
        }
        $controller->detail((int) $m[1]);
    } elseif ($route === '/admin/users/update-role') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Chỉ chấp nhận POST');
        }
        $controller->updateRole();
    } elseif ($route === '/admin/users/create') {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            http_response_code(405);
            exit('Chỉ chấp nhận GET');
        }
        $controller->create();
    } elseif ($route === '/admin/users/store') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Chỉ chấp nhận POST');
        }
        $controller->store();
    } elseif ($route === '/admin/users/toggle-status') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Chỉ chấp nhận POST');
        }
        $controller->toggleStatus();
    }
    exit;
}
// 3. Các route Admin đã khai báo theo cấu trúc dự án nhưng chưa triển khai Controller/Model
$currentUser = SessionHelper::getUser();
$is501 = true;

if ($route === '/admin' || $route === '/admin/') {
    $unimplementedMeta = ['menu' => 'dashboard', 'title' => 'Tổng quan hệ thống', 'desc' => 'DashboardController chưa được triển khai nghiệp vụ.'];
} elseif (preg_match('~^/admin/orders(?:$|/(?:assign|status|(?:detail/)?[1-9][0-9]*))$~', $route)) {
    $unimplementedMeta = ['menu' => 'orders', 'title' => 'Quản lý đơn hàng', 'desc' => 'OrderController chưa được triển khai nghiệp vụ.'];
} elseif (preg_match('~^/admin/reviews(?:$|/toggle)$~', $route)) {
    $unimplementedMeta = ['menu' => 'reviews', 'title' => 'Đánh giá & Bình luận', 'desc' => 'ReviewController chưa được triển khai nghiệp vụ.'];
}

http_response_code($meta['code']);
$activeMenu = $meta['menu'];
$pageTitle  = ($is501 ? $meta['title'] : '404 - Không tìm thấy trang') . ' | ' . APP_NAME;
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
            <?php if ($is501): ?>
                <a href="<?= SecurityHelper::url('/admin/categories') ?>" class="btn btn-outline-secondary">
                    <i class="bi bi-tags me-1"></i>Đi tới Quản lý danh mục
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/view/layout/footer.php'; ?>