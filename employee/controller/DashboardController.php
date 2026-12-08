<?php

class DashboardController
{
    private EmployeeDashboardModel $dashboardModel;

    public function __construct(PDO $pdo)
    {
        require_once __DIR__ . '/../model/Dashboard.php';
        $this->dashboardModel = new EmployeeDashboardModel($pdo);
    }

    public function index(): void
    {
        $appName     = defined('APP_NAME') ? APP_NAME : 'DTD STORE';
        $pageTitle   = 'Tổng quan đơn hàng được phân công | ' . $appName;
        $activeMenu  = 'employee';
        $currentUser = \App\Helpers\SessionHelper::getUser();

        // Lấy employeeId an toàn từ $currentUser (hỗ trợ cả user_id lẫn id)
        $employeeId = (int) ($currentUser['user_id'] ?? $currentUser['id'] ?? $_SESSION['user']['user_id'] ?? 0);

        if ($employeeId <= 0) {
            header('Location: ' . \App\Helpers\SecurityHelper::url('/login'));
            exit;
        }

        // Lấy dữ liệu truyền sang View
        $stats        = $this->dashboardModel->getAssignedOrderStats($employeeId);
        $recentOrders = $this->dashboardModel->getRecentAssignedOrders($employeeId, 10);

        require __DIR__ . '/../view/layout/header.php';
        require __DIR__ . '/../view/dashboard.php';
        require __DIR__ . '/../view/layout/footer.php';
    }
}
