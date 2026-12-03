<?php

use App\Helpers\SecurityHelper;
use App\Helpers\SessionHelper;

require_once __DIR__ . '/../admin/helpers/SessionHelper.php';
require_once __DIR__ . '/../admin/helpers/SecurityHelper.php';
require_once __DIR__ . '/../model/User.php';

class AuthController
{
    private User $user;

    public function __construct(PDO $pdo)
    {
        $this->user = new User($pdo);
    }

    // Hiển thị trang đăng nhập
    public function loginForm(): void
    {
        if (!empty($_SESSION['user'])) {
            header('Location: ' . SecurityHelper::url('/'));
            exit;
        }

        $pageTitle = 'Đăng nhập | DTD STORE';
        $navCategories = [];

        require __DIR__ . '/../view/client/layout/header.php';
        require __DIR__ . '/../view/client/auth/login.php';
        require __DIR__ . '/../view/client/layout/footer.php';
    }

    // Hiển thị trang đăng ký
    public function registerForm(): void
    {
        if (!empty($_SESSION['user'])) {
            header('Location: ' . SecurityHelper::url('/'));
            exit;
        }

        $pageTitle = 'Đăng ký | DTD STORE';
        $navCategories = [];

        require __DIR__ . '/../view/client/layout/header.php';
        require __DIR__ . '/../view/client/auth/register.php';
        require __DIR__ . '/../view/client/layout/footer.php';
    }

    // Xử lý đăng ký
    public function register(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . SecurityHelper::url('/register'));
            exit;
        }

        if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF không hợp lệ');
        }

        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (
            $fullName === '' ||
            $email === '' ||
            $phone === '' ||
            $password === '' ||
            $confirmPassword === ''
        ) {
            SessionHelper::setFlash('danger', 'Vui lòng nhập đầy đủ thông tin bắt buộc.');
            header('Location: ' . SecurityHelper::url('/register'));
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            SessionHelper::setFlash('danger', 'Email không hợp lệ.');
            header('Location: ' . SecurityHelper::url('/register'));
            exit;
        }

        if ($this->user->findByEmail($email)) {
            SessionHelper::setFlash('danger', 'Email đã được sử dụng.');
            header('Location: ' . SecurityHelper::url('/register'));
            exit;
        }

        if (strlen($password) < 6) {
            SessionHelper::setFlash('danger', 'Mật khẩu phải có ít nhất 6 ký tự.');
            header('Location: ' . SecurityHelper::url('/register'));
            exit;
        }

        if ($password !== $confirmPassword) {
            SessionHelper::setFlash('danger', 'Mật khẩu xác nhận không khớp.');
            header('Location: ' . SecurityHelper::url('/register'));
            exit;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        try {
            $result = $this->user->createCustomer(
                $fullName,
                $email,
                $passwordHash,
                $phone,
                $address !== '' ? $address : null
            );

            if ($result) {
                SessionHelper::setFlash('success', 'Đăng ký thành công. Hãy đăng nhập.');
                header('Location: ' . SecurityHelper::url('/login'));
                exit;
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
        }

        SessionHelper::setFlash('danger', 'Đăng ký thất bại. Vui lòng thử lại.');
        header('Location: ' . SecurityHelper::url('/register'));
        exit;
    }

    // Xử lý đăng nhập
    public function login(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . SecurityHelper::url('/login'));
            exit;
        }

        if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF không hợp lệ');
        }

        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            SessionHelper::setFlash('danger', 'Vui lòng nhập email và mật khẩu.');
            header('Location: ' . SecurityHelper::url('/login'));
            exit;
        }

        $user = $this->user->findByEmail($email);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            SessionHelper::setFlash('danger', 'Email hoặc mật khẩu không chính xác.');
            header('Location: ' . SecurityHelper::url('/login'));
            exit;
        }

        $isActive = ($user['status'] === 'hoat_dong' || (int) $user['status'] === 1);
        if (!$isActive) {
            SessionHelper::setFlash('danger', 'Tài khoản của bạn đã bị khóa.');
            header('Location: ' . SecurityHelper::url('/login'));
            exit;
        }

        SessionHelper::setUser($user);

        SessionHelper::setFlash('success', 'Đăng nhập thành công.');

        if ($user['role_name'] === 'admin') {
            header('Location: ' . SecurityHelper::url('/admin'));
        } elseif ($user['role_name'] === 'employee') {
            header('Location: ' . SecurityHelper::url('/employee'));
        } else {
            header('Location: ' . SecurityHelper::url('/'));
        }

        exit;
    }

    // Xử lý đăng xuất
    public function logout(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . SecurityHelper::url('/'), true, 302);
            exit;
        }

        if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF không hợp lệ');
        }

        SessionHelper::logout();
        SessionHelper::setFlash('success', 'Đã đăng xuất thành công.');
        header('Location: ' . SecurityHelper::url('/'), true, 302);
        exit;
    }
}
