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

        // 1. Lọc theo từ khóa (mã đơn, tên người nhận, SĐT)
        if ($keyword !== '') {
            $conditions[] = '(o.order_code LIKE :kw1 OR o.recipient_name LIKE :kw2 OR o.recipient_phone LIKE :kw3)';
            $likeKeyword = '%' . $keyword . '%';
            $params[':kw1'] = $likeKeyword;
            $params[':kw2'] = $likeKeyword;
            $params[':kw3'] = $likeKeyword;
        }

        // 2. Lọc theo trạng thái đơn
        if ($status !== '') {
            $conditions[] = 'o.status = :status';
            $params[':status'] = $status;
        }

        // 3. Lọc theo trạng thái thanh toán
        if ($paymentStatus !== '') {
            $conditions[] = "COALESCE(p.status, 'unpaid') = :payment_status";
            $params[':payment_status'] = $paymentStatus;
        }

        // 4. Lọc theo trạng thái phân công nhân viên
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
            p.method AS payment_method,
            p.status AS payment_status,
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

        // Bind các tham số lọc động
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }

        // Bind tham số phân trang (bắt buộc dùng PDO::PARAM_INT)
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
        // COALESCE() là hàm SQL trả về giá trị đầu tiên khác NULL.
        if ($paymentStatus !== '') {
            $conditions[] = "COALESCE(p.status, 'unpaid') = :payment_status";
            $params[':payment_status'] = $paymentStatus;
        }

        if ($assignment === 'assigned') {
            $conditions[] = 'oa.assignment_id IS NOT NULL';
        } elseif ($assignment === 'unassigned') {
            $conditions[] = 'oa.assignment_id IS NULL';
        }
        // implode() là hàm PHP dùng để nối các phần tử của mảng thành một chuỗi.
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
        // 1. Lấy thông tin chính của đơn hàng + khách hàng + thanh toán mới nhất + nhân viên đang phụ trách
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

        // 2. Lấy danh sách sản phẩm trong đơn (kết hợp snapshot ở order_details & cấu hình từ product_variants)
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
            CONCAT(pv.ram, 'GB') AS ram,
            CONCAT(pv.storage, 'GB') AS storage,
            pv.color
        FROM order_details od
        LEFT JOIN product_variants pv ON pv.variant_id = od.variant_id
        WHERE od.order_id = :order_id
        ORDER BY od.order_detail_id ASC
    ";

        $stmtDetails = $this->pdo->prepare($sqlDetails);
        $stmtDetails->execute([':order_id' => $orderId]);
        $details = $stmtDetails->fetchAll(PDO::FETCH_ASSOC);

        // 3. Lấy lịch sử phân công nhân viên của đơn hàng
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

        // 4. Lấy danh sách nhân viên đang hoạt động (role_id = 2) để đổ vào dropdown phân công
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
}
