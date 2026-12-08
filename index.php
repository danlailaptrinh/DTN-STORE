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

switch ($route) {

    // Trang chủ
    case '/':
    case '':
        require_once __DIR__ . '/controller/HomeController.php';
        (new HomeController($pdo))->index();
        break;

    // Đăng nhập
    case '/login':
        require_once __DIR__ . '/controller/AuthController.php';
        $authController = new AuthController($pdo);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $authController->login();
        } else {
            $authController->loginForm();
        }
        break;

    // Đăng ký
    case '/register':
        require_once __DIR__ . '/controller/AuthController.php';
        $authController = new AuthController($pdo);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $authController->register();
        } else {
            $authController->registerForm();
        }
        break;

    // Đăng xuất
    case '/logout':
        require_once __DIR__ . '/controller/AuthController.php';
        (new AuthController($pdo))->logout();
        break;

   
   // Hiển thị giỏ hàng
case '/cart':
    require_once __DIR__ . '/controller/CartController.php';
    (new CartController($pdo))->index();
    break;

// Thêm sản phẩm vào giỏ hàng
case '/cart/add':
    require_once __DIR__ . '/controller/CartController.php';
    (new CartController($pdo))->add();
    break;

// Cập nhật giỏ hàng
case '/cart/update':
    require_once __DIR__ . '/controller/CartController.php';
    (new CartController($pdo))->update();
    break;

// Xóa sản phẩm khỏi giỏ hàng
case '/cart/remove':
    require_once __DIR__ . '/controller/CartController.php';
    (new CartController($pdo))->remove();
    break;

// Hiển thị trang thanh toán
case '/checkout':
    require_once __DIR__ . '/controller/CartController.php';
    (new CartController($pdo))->checkout();
    break;

// Đặt hàng
case '/checkout/place':
    require_once __DIR__ . '/controller/CartController.php';
    (new CartController($pdo))->placeOrder();
    break;

    // Trang đặt hàng thành công
    default:
        if (preg_match('~^/orders/([1-9][0-9]*)/success$~', $route, $m) === 1) {
            require_once __DIR__ . '/controller/CartController.php';
            (new CartController($pdo))->success((int) $m[1]);

        // Thanh toán QR
        } elseif (preg_match('~^/orders/([1-9][0-9]*)/qr$~', $route, $m) === 1) {
            require_once __DIR__ . '/controller/CartController.php';
            (new CartController($pdo))->qrPayment((int) $m[1]);

        // Xác nhận thanh toán QR
        } elseif (preg_match('~^/orders/([1-9][0-9]*)/qr-confirm$~', $route, $m) === 1) {
            require_once __DIR__ . '/controller/CartController.php';
            (new CartController($pdo))->confirmQrPayment((int) $m[1]);

        // Chi tiết đơn hàng
        } elseif (preg_match('~^/orders/([1-9][0-9]*)$~', $route, $m) === 1) {
            require_once __DIR__ . '/controller/CartController.php';
            (new CartController($pdo))->detail((int) $m[1]);

        // Lịch sử đơn hàng
        } elseif ($route === '/orders') {
            require_once __DIR__ . '/controller/OrderController.php';
            (new OrderController($pdo))->index();

        // Hủy đơn hàng
        } elseif (preg_match('~^/orders/([1-9][0-9]*)/cancel$~', $route, $m) === 1) {
            require_once __DIR__ . '/controller/CartController.php';
            (new CartController($pdo))->cancel((int) $m[1]);

        // Chi tiết sản phẩm
        } elseif (preg_match('~^/product/([a-zA-Z0-9_-]+)$~', $route, $m) === 1) {
            require_once __DIR__ . '/controller/ProductController.php';
            (new ProductController($pdo))->detail($m[1]);

        // Trang đang phát triển
        } elseif (
            $route === '/account'
            || $route === '/account/edit'
            || preg_match('~^/category/[a-zA-Z0-9_-]+$~', $route) === 1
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
                    <p class="text-muted mb-4">
                        Đường dẫn <code><?= SecurityHelper::e($route) ?></code> chưa được kết nối Controller/Model.
                    </p>
                    <a href="<?= SecurityHelper::url('/') ?>" class="btn btn-danger px-4">Về trang chủ</a>
                </div>
            </div>
            <?php
            require APP_PATH . '/client/layout/footer.php';

        // Không tìm thấy trang
        } else {
            http_response_code(404);
            require APP_PATH . '/errors/404.php';
        }
        break;
}
