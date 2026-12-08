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

    /**
     * Hiển thị chi tiết đơn hàng: GET /admin/orders/{id}
     */
    public function detail(int $id): void
    {
        $data = $this->orderModel->getById($id);

        if (!$data) {
            http_response_code(404);
            exit('Không tìm thấy đơn hàng');
        }

        $order             = $data['order'];
        $details           = $data['details'];
        $assignmentHistory = $data['assignmentHistory'];
        $employees         = $data['employees'];

        $pageTitle   = 'Chi tiết đơn #' . $order['order_code'] . ' | ' . (defined('APP_NAME') ? APP_NAME : 'DTD STORE');
        $activeMenu  = 'orders';
        $currentUser = \App\Helpers\SessionHelper::getUser();

        require __DIR__ . '/../view/layout/header.php';
        require __DIR__ . '/../view/orders/detail.php'; // Sửa thành /view/order/detail.php nếu thư mục của bạn là số ít
        require __DIR__ . '/../view/layout/footer.php';
    }

    /**
     * 1. Cập nhật trạng thái đơn hàng: POST /admin/orders/{id}/status
     */
    public function updateStatus(int $id): void
    {
        if (!\App\Helpers\SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF token không hợp lệ');
        }

        $newStatus     = trim($_POST['status'] ?? '');
        $validStatuses = ['pending', 'confirmed', 'shipping', 'delivered', 'cancelled'];

        if (!in_array($newStatus, $validStatuses, true)) {
            \App\Helpers\SessionHelper::setFlash('error', 'Trạng thái đơn hàng không hợp lệ.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/orders/' . $id), true, 302);
            exit;
        }

        $currentUser = \App\Helpers\SessionHelper::getUser();
        $adminId     = (int) ($currentUser['user_id'] ?? $currentUser['id'] ?? 1);

        $success = $this->orderModel->updateStatus($id, $newStatus, $adminId);

        if ($success) {
            \App\Helpers\SessionHelper::setFlash('success', 'Đã cập nhật trạng thái đơn hàng.');
        } else {
            \App\Helpers\SessionHelper::setFlash('error', 'Không thể cập nhật trạng thái đơn hàng.');
        }

        header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/orders/' . $id), true, 302);
        exit;
    }

    /**
     * 2. Cập nhật thanh toán COD: POST /admin/orders/{id}/payment
     */
    public function updatePayment(int $id): void
    {
        if (!\App\Helpers\SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF token không hợp lệ');
        }

        $paymentStatus = trim($_POST['payment_status'] ?? '');
        if (!in_array($paymentStatus, ['unpaid', 'paid'], true)) {
            \App\Helpers\SessionHelper::setFlash('error', 'Trạng thái thanh toán không hợp lệ.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/orders/' . $id), true, 302);
            exit;
        }

        $success = $this->orderModel->updateCodPayment($id, $paymentStatus);

        if ($success) {
            \App\Helpers\SessionHelper::setFlash('success', 'Đã cập nhật trạng thái thanh toán COD.');
        } else {
            \App\Helpers\SessionHelper::setFlash('error', 'Cập nhật thanh toán thất bại.');
        }

        header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/orders/' . $id), true, 302);
        exit;
    }

    /**
     * 3. Phân công / Chuyển giao nhân viên: POST /admin/orders/{id}/assign
     */
    public function assign(int $id): void
    {
        if (!\App\Helpers\SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF token không hợp lệ');
        }

        $employeeId = (int) ($_POST['employee_id'] ?? 0);
        $note       = trim($_POST['note'] ?? '');

        if ($employeeId <= 0) {
            \App\Helpers\SessionHelper::setFlash('error', 'Vui lòng chọn nhân viên phụ trách.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/orders/' . $id), true, 302);
            exit;
        }

        $currentUser = \App\Helpers\SessionHelper::getUser();
        $adminId     = (int) ($currentUser['user_id'] ?? $currentUser['id'] ?? 1);

        $success = $this->orderModel->assignEmployee($id, $employeeId, $adminId, $note);

        if ($success) {
            \App\Helpers\SessionHelper::setFlash('success', 'Đã phân công nhân viên xử lý đơn hàng.');
        } else {
            \App\Helpers\SessionHelper::setFlash('error', 'Phân công nhân viên thất bại.');
        }

        header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/orders/' . $id), true, 302);
        exit;
    }
}
