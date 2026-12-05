
<?php

use App\Helpers\SessionHelper;
use App\Helpers\SecurityHelper;

class OrderController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

  // Hiển thị lịch sử đơn hàng
public function index(): void
{
    // Kiểm tra đăng nhập
    if (!SessionHelper::isLoggedIn()) {
        header('Location: ' . SecurityHelper::url('/login'));
        exit;
    }

    // Lấy thông tin người dùng
    $user = SessionHelper::getUser();
    $userId = (int) ($user['user_id'] ?? 0);

    // Nạp model Order
    require_once __DIR__ . '/../model/Order.php';

    $orderModel = new Order($this->pdo);

    // Xử lý phân trang
    $perPage = 10;
    $totalItems = $orderModel->countUserOrders($userId);
    $totalPages = (int) ceil($totalItems / $perPage);

    $currentPage = max(1, (int) ($_GET['page'] ?? 1));
    $currentPage = min($currentPage, max(1, $totalPages));

    $offset = ($currentPage - 1) * $perPage;

    // Lấy danh sách đơn hàng
    $orders = $orderModel->getUserOrders($userId, $perPage, $offset);

    // Lấy danh mục cho header
    require_once __DIR__ . '/../model/Product.php';

    $productModel = new Product($this->pdo);
    $navCategories = $productModel->getNavCategories();

    // Hiển thị giao diện
    require APP_PATH . '/client/layout/header.php';
    require APP_PATH . '/client/orders/history.php';
    require APP_PATH . '/client/layout/footer.php';
}
}

