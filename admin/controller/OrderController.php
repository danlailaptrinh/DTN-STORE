<?php

class OrderController
{
    private $orderModel;

    public function __construct($pdo)
    {
        require_once __DIR__ . '/../model/Order.php';
        $this->orderModel = new Order($pdo);
    }

    public function index(): void
    {
        // 1. Lấy các tham số lọc từ URL ($_GET)
        $filters = [
            'keyword'        => trim($_GET['keyword'] ?? ''),
            'status'         => trim($_GET['status'] ?? ''),
            'payment_status' => trim($_GET['payment_status'] ?? ''),
            'assignment'     => trim($_GET['assignment'] ?? ''),
        ];

        // 2. Cấu hình phân trang
        $limit       = 10;
        $currentPage = max(1, (int) ($_GET['page'] ?? 1));
        $offset      = ($currentPage - 1) * $limit;

        // 3. Đếm tổng số đơn hàng và tính tổng số trang
        $totalItems = $this->orderModel->countAll(
            $filters['keyword'],
            $filters['status'],
            $filters['payment_status'],
            $filters['assignment']
        );
        $totalPages = max(1, (int) ceil($totalItems / $limit));

        // Đảm bảo trang hiện tại không vượt quá tổng số trang
        if ($currentPage > $totalPages) {
            $currentPage = $totalPages;
            $offset      = ($currentPage - 1) * $limit;
        }

        // Thông tin giao diện
        $pageTitle = 'Quản lý đơn hàng' . (defined('APP_NAME') ? APP_NAME : 'DTD STORE');
        $activeMenu = 'orders';
        $currentUser = \App\Helpers\SessionHelper::getUser();

        // 4. Lấy danh sách đơn hàng theo trang và bộ lọc
        $orders = $this->orderModel->getAll(
            $filters['keyword'],
            $filters['status'],
            $filters['payment_status'],
            $filters['assignment'],
            $limit,
            $offset
        );

        // 5. Gọi file View hiển thị
        require __DIR__ . '/../view/layout/header.php';
        require __DIR__ . '/../view/orders/index.php';
        require __DIR__ . '/../view/layout/footer.php';
    }

    public function detail(int $id): void
    {
        $data = $this->orderModel->getById($id);

        if (!$data) {
            http_response_code(404);
            exit('Không tìm thấy đơn hàng');
        }

        // Tách mảng thành các biến $order, $details, $assignmentHistory, $employees cho View
        $order             = $data['order'];
        $details           = $data['details'];
        $assignmentHistory = $data['assignmentHistory'];
        $employees         = $data['employees'];

        $pageTitle   = 'Chi tiết đơn #' . $order['order_code'] . ' | ' . (defined('APP_NAME') ? APP_NAME : 'DTD STORE');
        $activeMenu  = 'orders';
        $currentUser = \App\Helpers\SessionHelper::getUser();

        require __DIR__ . '/../view/layout/header.php';
        require __DIR__ . '/../view/orders/detail.php';
        require __DIR__ . '/../view/layout/footer.php';
    }
}
