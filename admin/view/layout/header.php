<?php

use App\Helpers\SecurityHelper;
use App\Helpers\SessionHelper;

$flash      = SessionHelper::getFlash();
$activeMenu = $activeMenu ?? 'dashboard';
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= SecurityHelper::e($pageTitle ?? 'Quản trị | ' . APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= SecurityHelper::asset('css/dashboard.css') ?>" rel="stylesheet">
</head>

<body>
    <div class="d-flex flex-column flex-lg-row dashboard-wrapper">
        <!-- SIDEBAR ADMIN -->
        <aside class="dashboard-sidebar p-3 d-flex flex-column">
            <div class="brand-box pb-3 mb-3 d-flex align-items-center justify-content-between">
                <a href="<?= SecurityHelper::url('/admin') ?>" class="text-white text-decoration-none d-inline-flex align-items-center gap-2">
                    <img src="<?= SecurityHelper::asset('images/logo_DTD.png') ?>" alt="<?= SecurityHelper::e(APP_NAME) ?>" height="50" class="rounded-2">
                    <div class="d-flex align-items-center">
                        <span class="fw-bold fs-5"><?= SecurityHelper::e(APP_NAME) ?></span>
                        <span class="ui-style-2 badge bg-danger ms-2">ADMIN</span>
                    </div>
                </a>
            </div>

            <nav class="nav flex-column flex-grow-1">
                <a class="nav-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>" href="<?= SecurityHelper::url('/admin') ?>">
                    <i class="bi bi-speedometer2 me-2"></i>Tổng quan
                </a>
                <a class="nav-link <?= $activeMenu === 'categories' ? 'active' : '' ?>" href="<?= SecurityHelper::url('/admin/categories') ?>">
                    <i class="bi bi-tags me-2"></i>Quản lý danh mục
                </a>
                <a class="nav-link <?= $activeMenu === 'products' ? 'active' : '' ?>" href="<?= SecurityHelper::url('/admin/products') ?>">
                    <i class="bi bi-phone me-2"></i>Quản lý sản phẩm
                </a>
                <a class="nav-link <?= $activeMenu === 'orders' ? 'active' : '' ?>" href="<?= SecurityHelper::url('/admin/orders') ?>">
                    <i class="bi bi-receipt me-2"></i>Quản lý đơn hàng
                </a>
                <a class="nav-link <?= $activeMenu === 'users' ? 'active' : '' ?>" href="<?= SecurityHelper::url('/admin/users') ?>">
                    <i class="bi bi-people me-2"></i>Người dùng & Phân quyền
                </a>
                <a class="nav-link <?= $activeMenu === 'reviews' ? 'active' : '' ?>" href="<?= SecurityHelper::url('/admin/reviews') ?>">
                    <i class="bi bi-chat-square-text me-2"></i>Đánh giá & Bình luận
                </a>
            </nav>

            <div class="border-top border-secondary pt-3 mt-3">
                <a class="nav-link" href="<?= SecurityHelper::url('/') ?>">
                    <i class="bi bi-shop me-2"></i>Xem trang bán hàng
                </a>
                <form action="<?= SecurityHelper::url('/logout') ?>" method="POST" class="mt-1">
                    <?= SecurityHelper::csrfField() ?>
                    <button type="submit" class="btn btn-outline-light btn-sm w-100 text-start">
                        <i class="bi bi-box-arrow-right me-2"></i>Đăng xuất
                    </button>
                </form>
            </div>
        </aside>

        <!-- KHU VỰC NỘI DUNG CHÍNH -->
        <div class="dashboard-main d-flex flex-column">
            <header class="dashboard-topbar px-4 py-3 d-flex justify-content-between align-items-center">
                <div class="fw-semibold text-secondary small">
                    Hệ thống quản trị bán hàng điện thoại <?= SecurityHelper::e(APP_NAME) ?>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-danger">ADMIN</span>
                    <span class="fw-semibold small"><?= SecurityHelper::e($currentUser['full_name'] ?? 'Quản trị viên') ?></span>
                </div>
            </header>

            <main class="p-4 flex-grow-1">
                <?php if ($flash): ?>
                    <div class="alert alert-<?= SecurityHelper::e($flash['type']) ?> alert-dismissible fade show shadow-sm" role="alert">
                        <?= SecurityHelper::e($flash['message']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
                    </div>
                <?php endif; ?>