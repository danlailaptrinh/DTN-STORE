<?php

class User
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Lấy danh sách người dùng kèm tìm kiếm & lọc theo vai trò
     */
    public function getAll(string $keyword = '', string $roleFilter = ''): array
    {
        $sql = "SELECT
                    u.user_id AS id,
                    u.role_id,
                    u.full_name,
                    u.email,
                    u.phone,
                    u.address,
                    u.status,
                    u.created_at,
                    r.role_name
                FROM users u
                LEFT JOIN roles r ON u.role_id = r.role_id
                WHERE 1=1";

        $params = [];

        if ($keyword !== '') {
            $sql .= " AND (
                u.full_name LIKE :name
                OR u.email LIKE :email
                OR u.phone LIKE :phone
            )";
            $searchTerm = '%' . $keyword . '%';
            $params[':name']  = $searchTerm;
            $params[':email'] = $searchTerm;
            $params[':phone'] = $searchTerm;
        }

        if ($roleFilter !== '') {
            $sql .= " AND r.role_name = :role_name";
            $params[':role_name'] = $roleFilter;
        }

        $sql .= " ORDER BY u.user_id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy danh sách tất cả vai trò cho bộ lọc & form tạo/sửa
     */
    public function getAllRoles(): array
    {
        $sql = "SELECT
                    role_id AS id,
                    role_name AS name,
                    description
                FROM roles
                ORDER BY role_id ASC";

        $stmt = $this->pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById(int $id): array|false
    {
        $sql = "SELECT
                u.user_id AS id,
                u.role_id,
                u.full_name,
                u.email,
                u.phone,
                u.address,
                u.status,
                u.created_at,
                r.role_name
            FROM users u
            LEFT JOIN roles r ON u.role_id = r.role_id
            WHERE u.user_id = :id
            LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Cập nhật vai trò phân quyền cho người dùng
     */
    public function updateRole(int $userId, int $roleId): bool
    {
        $sql = "UPDATE users
                SET role_id = :role_id
                WHERE user_id = :user_id";

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            ':role_id' => $roleId,
            ':user_id' => $userId,
        ]);
    } 

    /**
     * Lấy trạng thái hiện tại của người dùng theo ID
     */
    public function getStatusById(int $userId): string|false
    {
        $sql = 'SELECT status FROM users WHERE user_id = :user_id LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':user_id' => $userId]);

        $status = $stmt->fetchColumn();
        return $status === false ? false : (string) $status;
    }

    /**
     * Cập nhật trạng thái tài khoản ('1' = hoạt động, '0' = đã khóa)
     */
    public function updateStatus(int $userId, string $status): bool
    {
        $sql = 'UPDATE users SET status = :status WHERE user_id = :user_id';
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            ':status'  => $status,
            ':user_id' => $userId,
        ]);
    }

    /**
     * Đảo trạng thái Khóa <-> Mở khóa nhanh cho nút trên giao diện
     */
    public function toggleStatus(int $userId): bool
    {
        $user = $this->getById($userId);
        if (!$user) {
            return false;
        }

        $isActive = ($user['status'] === 'hoat_dong' || (int) $user['status'] === 1);
        $newStatus = $isActive ? '0' : '1';
        return $this->updateStatus($userId, $newStatus);
    }

    /**
     * Kiểm tra email đã tồn tại trong hệ thống chưa
     */
    public function emailExists(string $email): bool
    {
        $sql = "SELECT COUNT(*) FROM users WHERE email = :email";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':email' => $email]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Tạo tài khoản người dùng / nhân viên mới
     */
    public function create(array $data): int
    {
        $sql = "INSERT INTO users (
                    role_id,
                    full_name,
                    email,
                    password_hash,
                    phone,
                    address,
                    status
                ) VALUES (
                    :role_id,
                    :full_name,
                    :email,
                    :password_hash,
                    :phone,
                    :address,
                    :status
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':role_id'       => (int) $data['role_id'],
            ':full_name'     => $data['full_name'],
            ':email'         => $data['email'],
            ':password_hash' => $data['password_hash'],
            ':phone'         => $data['phone'] !== '' ? $data['phone'] : null,
            ':address'       => $data['address'] !== '' ? $data['address'] : null,
            ':status'        => '1',
        ]);

        return (int) $this->pdo->lastInsertId();
    }
}
