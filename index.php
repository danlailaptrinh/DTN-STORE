<?php

use App\Helpers\SecurityHelper;

require_once __DIR__ . '/config/view_helpers.php';
require_once __DIR__ . '/config/pdo.php';

if (!defined('APP_PATH')) {
    define('APP_PATH', __DIR__ . '/view');
}

$route = $_GET['route'] ?? '/';
if (!is_string($route) || strlen($route) > 200) {
    http_response_code(400);
    exit('Route không hợp lệ');
}

 // Route giỏ hàng
if (in_array($route, ['/cart', '/cart/add', '/cart/update', '/cart/remove', '/checkout','/checkout/place'], true)) {
    require_once __DIR__ . '/controller/CartController.php';

    $cartController = new CartController($pdo);

    if ($route === '/cart') {
        $cartController->index();
    } elseif ($route === '/cart/add') {
        $cartController->add();
    } elseif ($route === '/cart/update') {
        $cartController->update();
    } elseif ($route === '/cart/remove') {
        $cartController->remove();
    } elseif ($route === '/checkout') {
        $cartController->checkout();
    } elseif ($route === '/checkout/place') {
        $cartController->placeOrder();
    }

    exit;
}
switch ($route) {
    case '/':
    case '':
        require_once __DIR__ . '/controller/HomeController.php';
        (new HomeController($pdo))->index();
        break;

    case '/login':
        require_once __DIR__ . '/controller/AuthController.php';
        $authController = new AuthController($pdo);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $authController->login();
        } else {
            $authController->loginForm();
        }
        break;

    case '/register':
        require_once __DIR__ . '/controller/AuthController.php';
        $authController = new AuthController($pdo);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $authController->register();
        } else {
            $authController->registerForm();
        }
        break;

    case '/logout':
        require_once __DIR__ . '/controller/AuthController.php';
        (new AuthController($pdo))->logout();
        break;


  

    case '/checkout':
   
    case '/account':
    case '/account/edit':
        http_response_code(501);
        $pageTitle = 'Chức năng đang phát triển | ' . APP_NAME;
        $navCategories = [];
        require APP_PATH . '/client/layout/header.php';
        ?>
        <div class="card border-0 shadow-sm my-4">
            <div class="card-body p-4 p-md-5 text-center">
                <span class="badge bg-warning text-dark mb-3 px-3 py-2">Đang phát triển</span>
                <h1 class="h4 fw-bold mb-2">Chức năng Client đang được hoàn thiện</h1>
                <p class="text-muted mb-4">Đường dẫn <code><?= SecurityHelper::e($route) ?></code> chưa được kết nối Controller/Model.</p>
                <a href="<?= SecurityHelper::url('/') ?>" class="btn btn-danger px-4">Về trang chủ</a>
            </div>
        </div>
        <?php
        require APP_PATH . '/client/layout/footer.php';
        break;

    default:
        if (preg_match('~^/product/([a-zA-Z0-9_-]+)$~', $route, $m) === 1) {
            require_once __DIR__ . '/controller/ProductController.php';
            (new ProductController($pdo))->detail($m[1]);
            break;
        }

// Trang đặt hàng thành công
if (preg_match('~^/orders/([1-9][0-9]*)/success$~', $route, $m) === 1) {
    require_once __DIR__ . '/controller/CartController.php';

    (new CartController($pdo))->success((int) $m[1]);
    break;
}

// Thanh toán QR
if (preg_match('~^/orders/([1-9][0-9]*)/qr$~', $route, $m) === 1) {
    require_once __DIR__ . '/controller/CartController.php';

    (new CartController($pdo))->qrPayment((int) $m[1]);
    break;
}
// Xác nhận thanh toán QR
if (preg_match('~^/orders/([1-9][0-9]*)/qr-confirm$~', $route, $m) === 1) {
    require_once __DIR__ . '/controller/CartController.php';

    (new CartController($pdo))->confirmQrPayment((int) $m[1]);
    break;
}

// Chi tiết đơn hàng
if (preg_match('~^/orders/([1-9][0-9]*)$~', $route, $m) === 1) {
    require_once __DIR__ . '/controller/CartController.php';

    (new CartController($pdo))->detail((int) $m[1]);
    break;
}


// Lịch sử đơn hàng
if ($route === '/orders') {
    require_once __DIR__ . '/controller/OrderController.php';

    (new OrderController($pdo))->index();
    break;
}
// Hủy đơn hàng
if (preg_match('~^/orders/([1-9][0-9]*)/cancel$~', $route, $m) === 1) {
    require_once __DIR__ . '/controller/CartController.php';

    (new CartController($pdo))->cancel((int) $m[1]);
    break;
}

        if (
            preg_match('~^/category/[a-zA-Z0-9_-]+$~', $route) === 1
            || preg_match('~^/orders/[1-9][0-9]*(?:/(?:qr|success))?$~', $route) === 1
        ) {
            http_response_code(501);
            $pageTitle = 'Chức năng đang phát triển | ' . APP_NAME;
            $navCategories = [];
            require APP_PATH . '/client/layout/header.php';
            ?>
            <div class="card border-0 shadow-sm my-4">
                <div class="card-body p-4 p-md-5 text-center">
                    <span class="badge bg-warning text-dark mb-3 px-3 py-2">Đang phát triển</span>
                    <h1 class="h4 fw-bold mb-2">Chức năng Client đang được hoàn thiện</h1>
                    <p class="text-muted mb-4">Đường dẫn <code><?= SecurityHelper::e($route) ?></code> chưa được kết nối Controller/Model.</p>
                    <a href="<?= SecurityHelper::url('/') ?>" class="btn btn-danger px-4">Về trang chủ</a>
                </div>
            </div>
            <?php
            require APP_PATH . '/client/layout/footer.php';
            break;
        }

        http_response_code(404);
        require APP_PATH . '/errors/404.php';
        break;
}
