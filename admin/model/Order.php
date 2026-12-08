<?php

class Order
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Lấy danh sách đơn hàng có lọc và phân trang
     */
    public function getAll(
        string $keyword = '',
        string $status = '',
        string $paymentStatus = '',
        string $assignment = '',
        int $limit = 10,
        int $offset = 0
    ): array {
        $conditions = ['1 = 1'];
        $params = [];

        if ($keyword !== '') {
            $conditions[] = '(o.order_code LIKE :kw1 OR o.recipient_name LIKE :kw2 OR o.recipient_phone LIKE :kw3)';
            $likeKeyword = '%' . $keyword . '%';
            $params[':kw1'] = $likeKeyword;
            $params[':kw2'] = $likeKeyword;
            $params[':kw3'] = $likeKeyword;
        }

        if ($status !== '') {
            $conditions[] = 'o.status = :status';
            $params[':status'] = $status;
        }

        if ($paymentStatus !== '') {
            $conditions[] = "COALESCE(p.status, 'unpaid') = :payment_status";
            $params[':payment_status'] = $paymentStatus;
        }

        if ($assignment === 'assigned') {
            $conditions[] = 'oa.assignment_id IS NOT NULL';
        } elseif ($assignment === 'unassigned') {
            $conditions[] = 'oa.assignment_id IS NULL';
        }

        $whereClause = implode(' AND ', $conditions);

        $sql = "
            SELECT 
                o.order_id AS id,
                o.order_code,
                o.recipient_name AS receiver_name,
                o.recipient_phone AS receiver_phone,
                o.total_amount,
                o.status,
                o.ordered_at AS created_at,
                COALESCE(p.method, 'cod') AS payment_method,
                COALESCE(p.status, 'unpaid') AS payment_status,
                u.full_name AS active_employee_name
            FROM orders o
            LEFT JOIN payments p ON p.payment_id = (
                SELECT MAX(p2.payment_id) 
                FROM payments p2 
                WHERE p2.order_id = o.order_id
            )
            LEFT JOIN order_assignments oa 
                ON oa.order_id = o.order_id AND oa.status = 'dang_xu_ly'
            LEFT JOIN users u 
                ON u.user_id = oa.employee_id
            WHERE {$whereClause}
            ORDER BY o.ordered_at DESC
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Đếm tổng số đơn hàng theo bộ lọc để tính $totalItems và $totalPages
     */
    public function countAll(
        string $keyword = '',
        string $status = '',
        string $paymentStatus = '',
        string $assignment = ''
    ): int {
        $conditions = ['1 = 1'];
        $params = [];

        if ($keyword !== '') {
            $conditions[] = '(o.order_code LIKE :kw1 OR o.recipient_name LIKE :kw2 OR o.recipient_phone LIKE :kw3)';
            $likeKeyword = '%' . $keyword . '%';
            $params[':kw1'] = $likeKeyword;
            $params[':kw2'] = $likeKeyword;
            $params[':kw3'] = $likeKeyword;
        }

        if ($status !== '') {
            $conditions[] = 'o.status = :status';
            $params[':status'] = $status;
        }

        if ($paymentStatus !== '') {
            // COALESCE() trả về giá trị đầu tiên khác NULL.
            $conditions[] = "COALESCE(p.status, 'unpaid') = :payment_status";
            $params[':payment_status'] = $paymentStatus;
        }

        if ($assignment === 'assigned') {
            $conditions[] = 'oa.assignment_id IS NOT NULL';
        } elseif ($assignment === 'unassigned') {
            $conditions[] = 'oa.assignment_id IS NULL';
        }

        // implode() là hàm PHP dùng để nối các phần tử trong mảng thành chuỗi.
        $whereClause = implode(' AND ', $conditions);

        $sql = "
            SELECT COUNT(o.order_id)
            FROM orders o
            LEFT JOIN payments p ON p.payment_id = (
                SELECT MAX(p2.payment_id) 
                FROM payments p2 
                WHERE p2.order_id = o.order_id
            )
            LEFT JOIN order_assignments oa 
                ON oa.order_id = o.order_id AND oa.status = 'dang_xu_ly'
            WHERE {$whereClause}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Lấy toàn bộ dữ liệu phục vụ trang Chi tiết đơn hàng (/admin/orders/{id})
     */
    public function getById(int $orderId): ?array
    {
        // 1. Thông tin chính đơn hàng + khách đặt + thanh toán mới nhất + nhân viên đang phụ trách
        $sqlOrder = "
            SELECT 
                o.order_id AS id,
                o.order_code,
                o.recipient_name AS receiver_name,
                o.recipient_phone AS receiver_phone,
                o.shipping_address,
                o.total_amount,
                o.status,
                o.ordered_at AS created_at,
                o.note,
                u_cust.full_name AS customer_name,
                u_cust.email AS customer_email,
                COALESCE(p.method, 'cod') AS payment_method,
                COALESCE(p.status, 'unpaid') AS payment_status,
                p.qr_content AS transfer_content,
                p.paid_at AS payment_confirmed_at,
                p.note AS payment_note,
                oa.employee_id AS active_employee_id,
                u_emp.full_name AS active_employee_name,
                u_emp.email AS active_employee_email
            FROM orders o
            INNER JOIN users u_cust ON u_cust.user_id = o.user_id
            LEFT JOIN payments p ON p.payment_id = (
                SELECT MAX(p2.payment_id) 
                FROM payments p2 
                WHERE p2.order_id = o.order_id
            )
            LEFT JOIN order_assignments oa 
                ON oa.order_id = o.order_id AND oa.status = 'dang_xu_ly'
            LEFT JOIN users u_emp 
                ON u_emp.user_id = oa.employee_id
            WHERE o.order_id = :order_id
            LIMIT 1
        ";

        $stmtOrder = $this->pdo->prepare($sqlOrder);
        $stmtOrder->execute([':order_id' => $orderId]);
        $order = $stmtOrder->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            return null;
        }

        // 2. Danh sách sản phẩm snapshot (ưu tiên dữ liệu order_details, lấy thêm ram/storage/color từ biến thể)
        $sqlDetails = "
            SELECT 
                od.order_detail_id AS id,
                od.variant_id,
                od.product_name,
                od.category_name,
                od.configuration,
                od.unit_price,
                od.quantity,
                od.line_total AS subtotal,
                od.product_image,
                COALESCE(CONCAT(pv.ram, 'GB'), 'N/A') AS ram,
                COALESCE(CONCAT(pv.storage, 'GB'), 'N/A') AS storage,
                COALESCE(pv.color, 'Mặc định') AS color
            FROM order_details od
            LEFT JOIN product_variants pv ON pv.variant_id = od.variant_id
            WHERE od.order_id = :order_id
            ORDER BY od.order_detail_id ASC
        ";

        $stmtDetails = $this->pdo->prepare($sqlDetails);
        $stmtDetails->execute([':order_id' => $orderId]);
        $details = $stmtDetails->fetchAll(PDO::FETCH_ASSOC);

        // 3. Lịch sử phân công nhân viên
        $sqlHistory = "
            SELECT 
                oa.assignment_id AS id,
                oa.assigned_at,
                oa.ended_at AS unassigned_at,
                oa.note,
                CASE WHEN oa.status = 'dang_xu_ly' THEN 1 ELSE 0 END AS is_active,
                u_emp.full_name AS employee_name,
                u_emp.email AS employee_email,
                u_admin.full_name AS assigned_by_name
            FROM order_assignments oa
            INNER JOIN users u_emp ON u_emp.user_id = oa.employee_id
            INNER JOIN users u_admin ON u_admin.user_id = oa.assigned_by_id
            WHERE oa.order_id = :order_id
            ORDER BY oa.assigned_at DESC, oa.assignment_id DESC
        ";

        $stmtHistory = $this->pdo->prepare($sqlHistory);
        $stmtHistory->execute([':order_id' => $orderId]);
        $assignmentHistory = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

        // 4. Danh sách nhân viên đang hoạt động (role_id = 2)
        $sqlEmployees = "
            SELECT 
                user_id AS id,
                full_name,
                email
            FROM users
            WHERE role_id = 2 AND status IN ('1', 'hoat_dong')
            ORDER BY full_name ASC
        ";
        $employees = $this->pdo->query($sqlEmployees)->fetchAll(PDO::FETCH_ASSOC);

        return [
            'order'             => $order,
            'details'           => $details,
            'assignmentHistory' => $assignmentHistory,
            'employees'         => $employees,
        ];
    }

    /**
     * 1. Cập nhật trạng thái đơn hàng & ghi lịch sử vào order_status_history
     */
    public function updateStatus(int $orderId, string $newStatus, int $updatedById, ?string $note = null): bool
    {
        try {
            $this->pdo->beginTransaction();

            $stmtGet = $this->pdo->prepare("SELECT status FROM orders WHERE order_id = :id FOR UPDATE");
            $stmtGet->execute([':id' => $orderId]);
            $oldStatus = $stmtGet->fetchColumn();

            if ($oldStatus === false || $oldStatus === $newStatus) {
                $this->pdo->rollBack();
                return false;
            }

            $stmtUpdate = $this->pdo->prepare("UPDATE orders SET status = :status WHERE order_id = :id");
            $stmtUpdate->execute([':status' => $newStatus, ':id' => $orderId]);

            $stmtLog = $this->pdo->prepare("
                INSERT INTO order_status_history (order_id, updated_by_id, old_status, new_status, note)
                VALUES (:order_id, :updated_by_id, :old_status, :new_status, :note)
            ");
            $stmtLog->execute([
                ':order_id'      => $orderId,
                ':updated_by_id' => $updatedById,
                ':old_status'    => $oldStatus,
                ':new_status'    => $newStatus,
                ':note'          => $note,
            ]);

            // Nếu đơn hàng hoàn tất hoặc bị hủy thì kết thúc phân công đang mở (nếu có)
            if (in_array($newStatus, ['delivered', 'cancelled', 'da_giao', 'da_huy'], true)) {
                $stmtEndAssign = $this->pdo->prepare("
                    UPDATE order_assignments 
                    SET status = 'ket_thuc', ended_at = NOW() 
                    WHERE order_id = :order_id AND status = 'dang_xu_ly'
                ");
                $stmtEndAssign->execute([':order_id' => $orderId]);
            }

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return false;
        }
    }

    /**
     * 2. Cập nhật trạng thái thanh toán COD
     */
    public function updateCodPayment(int $orderId, string $paymentStatus): bool
    {
        $paidAt = ($paymentStatus === 'paid') ? date('Y-m-d H:i:s') : null;

        // Kiểm tra xem đơn đã có bản ghi payment chưa
        $stmtCheck = $this->pdo->prepare("SELECT payment_id FROM payments WHERE order_id = :order_id ORDER BY payment_id DESC LIMIT 1");
        $stmtCheck->execute([':order_id' => $orderId]);
        $paymentId = $stmtCheck->fetchColumn();

        if ($paymentId) {
            $stmt = $this->pdo->prepare("
                UPDATE payments 
                SET status = :status, paid_at = :paid_at 
                WHERE payment_id = :payment_id
            ");
            return $stmt->execute([
                ':status'     => $paymentStatus,
                ':paid_at'    => $paidAt,
                ':payment_id' => $paymentId,
            ]);
        }

        // Nếu chưa có bản ghi trong bảng payments thì tạo mới từ tổng tiền đơn hàng
        $stmtOrder = $this->pdo->prepare("SELECT total_amount FROM orders WHERE order_id = :order_id");
        $stmtOrder->execute([':order_id' => $orderId]);
        $amount = $stmtOrder->fetchColumn();

        if ($amount === false) {
            return false;
        }

        $stmtInsert = $this->pdo->prepare("
            INSERT INTO payments (order_id, method, amount, status, paid_at)
            VALUES (:order_id, 'cod', :amount, :status, :paid_at)
        ");
        return $stmtInsert->execute([
            ':order_id' => $orderId,
            ':amount'   => $amount,
            ':status'   => $paymentStatus,
            ':paid_at'  => $paidAt,
        ]);
    }

    /**
     * 3. Phân công hoặc chuyển giao nhân viên xử lý đơn hàng
     */
    public function assignEmployee(int $orderId, int $employeeId, int $assignedById, ?string $note = null): bool
    {
        try {
            $this->pdo->beginTransaction();

            // Đóng bản ghi phân công cũ đang active (tránh vi phạm UNIQUE KEY uq_active_order_assignment)
            $stmtCloseOld = $this->pdo->prepare("
                UPDATE order_assignments 
                SET status = 'da_chuyen', ended_at = NOW() 
                WHERE order_id = :order_id AND status = 'dang_xu_ly'
            ");
            $stmtCloseOld->execute([':order_id' => $orderId]);

            // Tạo bản ghi phân công mới
            $stmtInsert = $this->pdo->prepare("
                INSERT INTO order_assignments (order_id, employee_id, assigned_by_id, status, note)
                VALUES (:order_id, :employee_id, :assigned_by_id, 'dang_xu_ly', :note)
            ");
            $stmtInsert->execute([
                ':order_id'       => $orderId,
                ':employee_id'    => $employeeId,
                ':assigned_by_id' => $assignedById,
                ':note'           => $note !== '' ? $note : null,
            ]);

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return false;
        }
    }
}
