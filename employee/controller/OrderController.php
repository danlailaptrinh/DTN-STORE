<?php

use App\Helpers\SecurityHelper;
use App\Helpers\SessionHelper;

class OrderController
{
    private EmployeeOrderModel $orderModel;

    public function __construct(PDO $pdo)
    {
        require_once __DIR__ . '/../model/Order.php';
        $this->orderModel = new EmployeeOrderModel($pdo);
    }

    // Danh sách đơn hàng được phân công cho nhân viên
    public function index(): void
    {
        $currentUser = SessionHelper::getUser();
        $employeeId  = (int) ($currentUser['user_id'] ?? $currentUser['id'] ?? 0);

        $filters = [
            'keyword' => trim((string) ($_GET['keyword'] ?? '')),
            'status'  => trim((string) ($_GET['status'] ?? '')),
        ];

        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
        $page = ($page !== false && $page > 0) ? (int) $page : 1;

        $result = $this->orderModel->getAssignedOrders($employeeId, $filters, $page, 10);
        extract($result, EXTR_SKIP);

        $appName    = defined('APP_NAME') ? APP_NAME : 'DTD STORE';
        $pageTitle  = 'Đơn hàng được giao | ' . $appName;
        $activeMenu = 'orders';

        require __DIR__ . '/../view/layout/header.php';
        require __DIR__ . '/../view/orders/index.php';
        require __DIR__ . '/../view/layout/footer.php';
    }

    // Chi tiết đơn hàng được giao
    public function detail(int $id): void
    {
        $currentUser = SessionHelper::getUser();
        $employeeId  = (int) ($currentUser['user_id'] ?? $currentUser['id'] ?? 0);

        $data = $this->orderModel->getAssignedOrderDetail($id, $employeeId);
        if (!$data) {
            SessionHelper::setFlash('danger', 'Không tìm thấy đơn hàng được phân công cho bạn.');
            header('Location: ' . SecurityHelper::url('/employee/orders'), true, 302);
            exit;
        }

        extract($data, EXTR_SKIP);

        $appName    = defined('APP_NAME') ? APP_NAME : 'DTD STORE';
        $pageTitle  = 'Xử lý đơn #' . $order['order_code'] . ' | ' . $appName;
        $activeMenu = 'orders';

        require __DIR__ . '/../view/layout/header.php';
        require __DIR__ . '/../view/orders/detail.php';
        require __DIR__ . '/../view/layout/footer.php';
    }

    // Cập nhật tiến độ xử lý đơn hàng
    public function updateStatus(int $id): void
    {
        if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF không hợp lệ');
        }

        $currentUser = SessionHelper::getUser();
        $employeeId  = (int) ($currentUser['user_id'] ?? $currentUser['id'] ?? 0);
        $newStatus   = trim((string) ($_POST['status'] ?? ''));

        if ($this->orderModel->updateAssignedOrderStatus($id, $employeeId, $newStatus)) {
            SessionHelper::setFlash('success', 'Đã cập nhật tiến độ xử lý đơn hàng!');
            if ($newStatus === 'delivered') {
                header('Location: ' . SecurityHelper::url('/employee/orders'), true, 302);
                exit;
            }
        } else {
            SessionHelper::setFlash('danger', 'Không thể cập nhật trạng thái đơn hàng này.');
        }

        header('Location: ' . SecurityHelper::url('/employee/orders/' . $id), true, 302);
        exit;
    }
}
