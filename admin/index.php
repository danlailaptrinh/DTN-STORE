<?php

use App\Helpers\AuthMiddleware;
use App\Helpers\SecurityHelper;
use App\Helpers\SessionHelper;

require_once __DIR__ . '/helpers/SessionHelper.php';
require_once __DIR__ . '/helpers/SecurityHelper.php';
require_once __DIR__ . '/helpers/AuthMiddleware.php';

SessionHelper::start();

if (!defined('APP_NAME')) {
    define('APP_NAME', 'DTD STORE');
}

$route = $_GET['route'] ?? '/admin';


if (!is_string($route) || strlen($route) > 200) {
    http_response_code(400);
    exit('Route không hợp lệ');
}

// 1. Xử lý đăng xuất
if ($route === '/logout') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF không hợp lệ');
        }
        SessionHelper::logout();
    }
    header('Location: ' . SecurityHelper::url('/'), true, 302);
    exit;
}

// Bảo vệ toàn bộ khu vực /admin
AuthMiddleware::requireRole('admin');

// 2. Các route MVC chính thức đã kết nối Controller & Model thật (MySQL)
if (preg_match('~^/admin/products(?:$|/(?:create|store|edit/[1-9][0-9]*|update/[1-9][0-9]*|[1-9][0-9]*/(?:variants(?:/store)?|images(?:/(?:upload|primary|delete))?)))$~', $route)) {
    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/ProductController.php';
    $controller = new ProductController($pdo);

    if ($route === '/admin/products') {
        $controller->index();
    } elseif ($route === '/admin/products/create') {
        $controller->create();
    } elseif ($route === '/admin/products/store') {
        $controller->store();
    } elseif (preg_match('~^/admin/products/edit/([1-9][0-9]*)$~', $route, $m)) {
        $controller->edit((int) $m[1]);
    } elseif (preg_match('~^/admin/products/update/([1-9][0-9]*)$~', $route, $m)) {
        $controller->update((int) $m[1]);
    } elseif (preg_match('~^/admin/products/([1-9][0-9]*)/images(?:/(upload|primary|delete))?$~', $route, $m)) {
        $action = $m[2] ?? '';
        if ($action === 'upload') $controller->uploadImages((int) $m[1]);
        elseif ($action === 'primary') $controller->setPrimaryImage((int) $m[1]);
        elseif ($action === 'delete') $controller->deleteImage((int) $m[1]);
        else $controller->images((int) $m[1]);
    } elseif (preg_match('~^/admin/products/([1-9][0-9]*)/variants(?:/store)?$~', $route, $m)) {
        require_once __DIR__ . '/controller/ProductVariantController.php';
        (new ProductVariantController($pdo))->{str_ends_with($route, '/store') ? 'store' : 'index'}((int) $m[1]);
    }
    exit;
}

// Route sửa biến thể sản phẩm
if (preg_match('~^/admin/variants/edit/([1-9][0-9]*)$~', $route, $m)) {

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        exit('Chỉ chấp nhận GET');
    }

    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/ProductVariantController.php';

    $controller = new ProductVariantController($pdo);

    $controller->edit((int) $m[1]);

    exit;
}

// Route cập nhật biến thể sản phẩm
if (preg_match('~^/admin/variants/update/([1-9][0-9]*)$~', $route, $m)) {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Chỉ chấp nhận POST');
    }

    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/ProductVariantController.php';
    $controller = new ProductVariantController($pdo);
    $controller->update((int) $m[1]);
    exit;
}
// Route xóa biến thể sản phẩm
if ($route === '/admin/variants/delete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Chỉ chấp nhận POST');
    }
    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/ProductVariantController.php';
    $controller = new ProductVariantController($pdo);
    $controller->delete();
    exit;
}
// Route xóa sản phẩm
if ($route === '/admin/products/delete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Chỉ chấp nhận POST');
    }
    require_once __DIR__ . '/../config/pdo.php';
    require_once __DIR__ . '/controller/ProductController.php';
    $controller = new ProductController($pdo);
    $controller->delete();
    exit;
}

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
$unimplementedMeta = null;

if ($route === '/admin' || $route === '/admin/') {
    $unimplementedMeta = ['menu' => 'dashboard', 'title' => 'Tổng quan hệ thống', 'desc' => 'DashboardController chưa được triển khai nghiệp vụ.'];
} elseif (preg_match('~^/admin/orders(?:$|/(?:assign|status|(?:detail/)?[1-9][0-9]*))$~', $route)) {
    $unimplementedMeta = ['menu' => 'orders', 'title' => 'Quản lý đơn hàng', 'desc' => 'OrderController chưa được triển khai nghiệp vụ.'];
} elseif (preg_match('~^/admin/reviews(?:$|/toggle)$~', $route)) {
    $unimplementedMeta = ['menu' => 'reviews', 'title' => 'Đánh giá & Bình luận', 'desc' => 'ReviewController chưa được triển khai nghiệp vụ.'];
}

if ($unimplementedMeta !== null) {
    http_response_code(501);
    $activeMenu = $unimplementedMeta['menu'];
    $pageTitle = $unimplementedMeta['title'] . ' | ' . APP_NAME;
    require __DIR__ . '/view/layout/header.php';
?>
    <div class="card border-0 shadow-sm my-3">
        <div class="card-body p-4 p-md-5 text-center">
            <span class="badge bg-warning text-dark mb-3 px-3 py-2">Chức năng đang phát triển</span>
            <h1 class="h4 fw-bold mb-2"><?= SecurityHelper::e($unimplementedMeta['title']) ?></h1>
            <p class="text-muted mb-2"><?= SecurityHelper::e($unimplementedMeta['desc']) ?></p>
            <p class="text-muted small mb-4">Route hiện tại: <code><?= SecurityHelper::e($route) ?></code>.</p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <a href="<?= SecurityHelper::url('/admin/products') ?>" class="btn btn-dtd">
                    <i class="bi bi-phone me-1"></i>Đi tới Quản lý sản phẩm
                </a>
                <a href="<?= SecurityHelper::url('/admin/categories') ?>" class="btn btn-outline-secondary">
                    <i class="bi bi-tags me-1"></i>Đi tới Quản lý danh mục
                </a>
            </div>
        </div>
    </div>
<?php
    require __DIR__ . '/view/layout/footer.php';
    exit;
}

// 4. Route không tồn tại -> 404
http_response_code(404);
$activeMenu = '';
$pageTitle = '404 - Không tìm thấy trang | ' . APP_NAME;
require __DIR__ . '/view/layout/header.php';
?>
<div class="card border-0 shadow-sm my-3">
    <div class="card-body p-4 p-md-5 text-center">
        <span class="badge bg-danger mb-3 px-3 py-2">HTTP 404</span>
        <h1 class="h4 fw-bold mb-2">Không tìm thấy trang yêu cầu</h1>
        <p class="text-muted mb-4">Đường dẫn <code><?= SecurityHelper::e($route) ?></code> không tồn tại trong hệ thống quản trị.</p>
        <a href="<?= SecurityHelper::url('/admin/products') ?>" class="btn btn-dtd">
            <i class="bi bi-arrow-left me-1"></i>Quay về Quản lý sản phẩm
        </a>
    </div>
</div>
<?php
require __DIR__ . '/view/layout/footer.php';
