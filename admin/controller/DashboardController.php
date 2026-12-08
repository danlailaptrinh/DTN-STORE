<?php

class DashboardController
{
    private $dashboardModel;

    // Nhận kết nối database từ Router
    public function __construct($pdo)
    {
        require_once __DIR__ . '/../model/Dashboard.php';
        $this->dashboardModel = new DashboardModel($pdo);
    }

    public function index()
    {
        // Phải dùng $this->dashboardModel
        $stats        = $this->dashboardModel->getOverviewStats();
        $revenueChart = $this->dashboardModel->getDailyRevenueChart(7);
        $latestOrders = $this->dashboardModel->getLatestOrders(6);

        // Thông tin giao diện Admin
        $pageTitle = 'Tổng quan hệ thống' . (defined('APP_NAME') ? APP_NAME : 'DTD STORE');
        $activeMenu = 'dashboard';
        $currentUser = \App\Helpers\SessionHelper::getUser();
        // Render view dashboard

        require __DIR__ . '/../view/layout/header.php';
        require __DIR__ . '/../view/dashboard.php';
        require __DIR__ . '/../view/layout/footer.php';
    }
}
