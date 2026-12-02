<?php

use App\Helpers\SecurityHelper;

require_once __DIR__ . '/config/view_helpers.php';
require_once __DIR__ . '/config/pdo.php';
require_once __DIR__ . '/model/Category.php';
require_once __DIR__ . '/controller/HomeController.php';
require_once __DIR__ . '/controller/ProductController.php';
require_once __DIR__ . '/controller/ReviewController.php';

if (!defined('APP_PATH')) {
    define('APP_PATH', __DIR__ . '/view');
}

$route = $_GET['route'] ?? '/';
if (!is_string($route) || strlen($route) > 200) {
    http_response_code(400);
    exit('Route không hợp lệ');
}

$route = $route !== '/' ? rtrim($route, '/') : '/';
if ($route === '') {
    $route = '/';
}

$categoryModel = new Category($pdo);
$navCategories = $categoryModel->getVisible();

switch ($route) {
    case '/':
        (new HomeController($pdo))->index();
        break;

    case '/products':
        (new ProductController($pdo))->index();
        break;

    case '/logout':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                http_response_code(403);
                exit('CSRF không hợp lệ');
            }
            unset($_SESSION['user']);
            session_destroy();
        }
        header('Location: ' . SecurityHelper::url('/'), true, 302);
        exit;

    case '/cart':
    case '/checkout':
    case '/orders':
    case '/login':
    case '/register':
    case '/account':
    case '/account/edit':
        http_response_code(501);
        $pageTitle = 'Chức năng đang phát triển | ' . APP_NAME;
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
        if (preg_match('~^/category/([a-zA-Z0-9_-]+)$~', $route, $matches) === 1) {
            (new ProductController($pdo))->category($matches[1]);
            break;
        }

        if (preg_match('~^/product/([a-zA-Z0-9_-]+)/review$~', $route, $matches) === 1) {
            (new ReviewController($pdo))->store($matches[1]);
            break;
        }

        if (preg_match('~^/product/([a-zA-Z0-9_-]+)$~', $route, $matches) === 1) {
            (new ProductController($pdo))->detail($matches[1]);
            break;
        }

        if (preg_match('~^/orders/[1-9][0-9]*(?:/(?:qr|success))?$~', $route) === 1) {
            http_response_code(501);
            $pageTitle = 'Chức năng đang phát triển | ' . APP_NAME;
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
