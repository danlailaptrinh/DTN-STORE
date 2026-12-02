<?php
class UserController
{
    private $userModel;
    public function __construct($pdo)
    {
        require_once __DIR__ . '/../model/User.php';
        $this->userModel = new User($pdo);
    }

    public function index(): void
    {
        $keyword = trim((string) ($_GET['keyword'] ?? ''));

        $roleFilter = trim((string) ($_GET['role'] ?? ''));

        // Lấy danh sách user & danh sách vai trò từ model
        $users = $this->userModel->getAll($keyword, $roleFilter);
        $roles = $this->userModel->getAllRoles();

        // Phân trang
        $perPage = 10;
        $totalItems = count($users);
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        $currentPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
        $currentPage = ($currentPage !== false && $currentPage > 0) ? $currentPage : 1;
        $currentPage = min($currentPage, $totalPages);
        $offset = ($currentPage - 1) * $perPage;
        $users = array_slice($users, $offset, $perPage);

        // Thông tin giao diện
        $pageTitle = 'Quản lý người dùng & Phân quyền | ' . (defined('APP_NAME') ? APP_NAME : 'DTD STORE');
        $activeMenu = 'users';
        $currentUser = \App\Helpers\SessionHelper::getUser();

        require __DIR__ . '/../view/layout/header.php';
        require __DIR__ . '/../view/users/index.php';
        require __DIR__ . '/../view/layout/footer.php';
    }

    // Hiển thị form tạo tài khoản mới
    public function create(): void
    {
        $roles = $this->userModel->getAllRoles();
        $pageTitle = 'Tạo tài khoản mới | ' . (defined('APP_NAME') ? APP_NAME : 'DTD STORE');
        $activeMenu = 'users';
        $currentUser = \App\Helpers\SessionHelper::getUser();

        require __DIR__ . '/../view/layout/header.php';
        require __DIR__ . '/../view/users/create.php';
        require __DIR__ . '/../view/layout/footer.php';
    }

    // Xử lý lưu tài khoản mới
    public function store(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Chỉ chấp nhận POST');
        }

        if (!\App\Helpers\SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF Token không hợp lệ');
        }

        $fullName = \App\Helpers\SecurityHelper::cleanInput($_POST['full_name'] ?? '');
        $email    = mb_strtolower(\App\Helpers\SecurityHelper::cleanInput($_POST['email'] ?? ''), 'UTF-8');
        $phone    = \App\Helpers\SecurityHelper::cleanInput($_POST['phone'] ?? '');
        $address  = \App\Helpers\SecurityHelper::cleanInput($_POST['address'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $roleId   = filter_var($_POST['role_id'] ?? 0, FILTER_VALIDATE_INT);

        if ($fullName === '' || mb_strlen($fullName, 'UTF-8') > 150) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Vui lòng nhập họ và tên hợp lệ (tối đa 150 ký tự).');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users/create'), true, 302);
            exit;
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 255) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Email không hợp lệ.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users/create'), true, 302);
            exit;
        }

        if ($this->userModel->emailExists($email)) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Email này đã tồn tại trong hệ thống.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users/create'), true, 302);
            exit;
        }

        if (mb_strlen($password, 'UTF-8') < 6) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Mật khẩu phải có ít nhất 6 ký tự.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users/create'), true, 302);
            exit;
        }

        $validRoleIds = array_map('intval', array_column($this->userModel->getAllRoles(), 'id'));
        if ($roleId === false || !in_array((int) $roleId, $validRoleIds, true)) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Vai trò phân quyền không hợp lệ.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users/create'), true, 302);
            exit;
        }

        $this->userModel->create([
            'role_id'       => (int) $roleId,
            'full_name'     => $fullName,
            'email'         => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'phone'         => $phone,
            'address'       => $address,
        ]);

        \App\Helpers\SessionHelper::setFlash('success', 'Tạo tài khoản mới thành công!');
        header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users'), true, 302);
        exit;
    }

    // Hiển thị chi tiết tài khoản & phân quyền
    public function detail(int $id): void
    {
        $targetUser = $this->userModel->getById($id);
        if (!$targetUser) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Không tìm thấy tài khoản.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users'), true, 302);
            exit;
        }

        $roles = $this->userModel->getAllRoles();
        $pageTitle = 'Chi tiết tài khoản | ' . (defined('APP_NAME') ? APP_NAME : 'DTD STORE');
        $activeMenu = 'users';
        $currentUser = \App\Helpers\SessionHelper::getUser();

        require __DIR__ . '/../view/layout/header.php';
        require __DIR__ . '/../view/users/detail.php';
        require __DIR__ . '/../view/layout/footer.php';
    }

    // Xử lý cập nhật vai trò phân quyền
    public function updateRole(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Chỉ chấp nhận POST');
        }

        if (!\App\Helpers\SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF Token không hợp lệ');
        }

        $userId = filter_var($_POST['user_id'] ?? 0, FILTER_VALIDATE_INT);
        $roleId = filter_var($_POST['role_id'] ?? 0, FILTER_VALIDATE_INT);

        if ($userId === false || $userId <= 0) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Tài khoản không hợp lệ.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users'), true, 302);
            exit;
        }

        $currentUser = \App\Helpers\SessionHelper::getUser();
        if ((int) $userId === (int) ($currentUser['id'] ?? 0)) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Không thể tự thay đổi phân quyền của chính mình.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users/' . (int) $userId), true, 302);
            exit;
        }

        if (!$this->userModel->getById((int) $userId)) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Không tìm thấy tài khoản.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users'), true, 302);
            exit;
        }

        $validRoleIds = array_map('intval', array_column($this->userModel->getAllRoles(), 'id'));
        if ($roleId === false || !in_array((int) $roleId, $validRoleIds, true)) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Vai trò được chọn không hợp lệ.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users/' . (int) $userId), true, 302);
            exit;
        }

        $this->userModel->updateRole((int) $userId, (int) $roleId);

        \App\Helpers\SessionHelper::setFlash('success', 'Cập nhật phân quyền thành công!');
        header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users/' . (int) $userId), true, 302);
        exit;
    }

    // Khóa / Mở khóa tài khoản người dùng
    public function toggleStatus(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Chỉ chấp nhận POST');
        }

        if (!\App\Helpers\SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            exit('CSRF không hợp lệ');
        }

        $userId = filter_var($_POST['user_id'] ?? 0, FILTER_VALIDATE_INT);
        $currentUser = \App\Helpers\SessionHelper::getUser();
        $currentUserId = (int) ($currentUser['id'] ?? 0);

        if ($userId === false || $userId <= 0) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Tài khoản không hợp lệ.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users'), true, 302);
            exit;
        }

        if ((int) $userId === $currentUserId) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Không thể tự khóa tài khoản của chính mình.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users'), true, 302);
            exit;
        }

        $currentStatus = $this->userModel->getStatusById((int) $userId);
        if ($currentStatus === false) {
            \App\Helpers\SessionHelper::setFlash('danger', 'Không tìm thấy tài khoản.');
            header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users'), true, 302);
            exit;
        }

        $isActive = ($currentStatus === 'hoat_dong' || (int) $currentStatus === 1);
        $newStatus = $isActive ? '0' : '1';
        $this->userModel->updateStatus((int) $userId, $newStatus);

        \App\Helpers\SessionHelper::setFlash(
            'success',
            $newStatus === '0' ? 'Đã khóa tài khoản thành công!' : 'Đã mở khóa tài khoản thành công!'
        );
        header('Location: ' . \App\Helpers\SecurityHelper::url('/admin/users'), true, 302);
        exit;
    }
}
