<?php

namespace App\Helpers;

require_once __DIR__ . '/SessionHelper.php';
require_once __DIR__ . '/SecurityHelper.php';

class AuthMiddleware
{
    public static function requireLogin(): void
    {
        if (!SessionHelper::isLoggedIn()) {
            SessionHelper::setFlash('danger', 'Vui lòng đăng nhập để tiếp tục.');
            header('Location: ' . SecurityHelper::url('/login'), true, 302);
            exit;
        }
    }

    public static function requireRole(string|array $allowedRoles): void
    {
        self::requireLogin();

        if (!SessionHelper::hasRole($allowedRoles)) {
            SessionHelper::setFlash('danger', 'Bạn không có quyền truy cập khu vực này.');
            header('Location: ' . SecurityHelper::url('/'), true, 302);
            exit;
        }
    }
}
