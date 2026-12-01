
// Model trống.

<?php

class User
{
    private PDO $pdo;

    // Nhận kết nối database từ Router
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // Tìm người dùng theo email
    public function findByEmail(string $email): ?array
    {
        $sql = "SELECT u.*, r.role_name
                FROM users u
                INNER JOIN roles r ON u.role_id = r.role_id
                WHERE u.email = :email
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['email' => $email]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    // Lấy ID vai trò theo tên
    public function getRoleIdByName(string $roleName): ?int
    {
        $sql = "SELECT role_id
                FROM roles
                WHERE role_name = :role_name
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['role_name' => $roleName]);

        $roleId = $stmt->fetchColumn();

        return $roleId !== false ? (int) $roleId : null;
    }

    // Thêm tài khoản khách hàng
    public function createCustomer(
        string $fullName,
        string $email,
        string $passwordHash,
        string $phone,
        ?string $address
    ): bool {
        $roleId = $this->getRoleIdByName('customer');

        if ($roleId === null) {
            return false;
        }

        $sql = "INSERT INTO users
                (role_id, full_name, email, password_hash, phone, address)
                VALUES
                (:role_id, :full_name, :email, :password_hash, :phone, :address)";

        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute([
            'role_id' => $roleId,
            'full_name' => $fullName,
            'email' => $email,
            'password_hash' => $passwordHash,
            'phone' => $phone,
            'address' => $address
        ]);
    }
}

