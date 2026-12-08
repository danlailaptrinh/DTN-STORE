<?php

class EmployeeDashboardModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Lấy thống kê tổng quan các đơn hàng đang được phân công cho nhân viên
     * Khớp với mảng $stats trong View
     */
    public function getAssignedOrderStats(int $employeeId): array
    {
        $sql = "
            SELECT 
                COUNT(o.order_id) AS total_assigned,
                COALESCE(SUM(CASE WHEN o.status = 'cho_xac_nhan' THEN 1 ELSE 0 END), 0) AS pending_count,
                COALESCE(SUM(CASE WHEN o.status = 'da_xac_nhan' THEN 1 ELSE 0 END), 0) AS confirmed_count,
                COALESCE(SUM(CASE WHEN o.status = 'dang_giao' THEN 1 ELSE 0 END), 0) AS shipping_count,
                COALESCE(SUM(CASE WHEN o.status = 'da_giao' THEN 1 ELSE 0 END), 0) AS delivered_count
            FROM order_assignments oa
            INNER JOIN orders o ON oa.order_id = o.order_id
            WHERE oa.employee_id = :employee_id 
              AND oa.status = 'dang_xu_ly'
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['employee_id' => $employeeId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        // Đảm bảo luôn trả về đủ key với giá trị int kể cả khi chưa có dữ liệu
        return [
            'total_assigned'  => (int) ($result['total_assigned'] ?? 0),
            'pending_count'   => (int) ($result['pending_count'] ?? 0),
            'confirmed_count' => (int) ($result['confirmed_count'] ?? 0),
            'shipping_count'  => (int) ($result['shipping_count'] ?? 0),
            'delivered_count' => (int) ($result['delivered_count'] ?? 0),
        ];
    }

    /**
     * Lấy danh sách đơn hàng được phân công gần đây
     * Khớp với mảng $recentOrders trong View (alias tên cột cho khớp với View)
     */
    public function getRecentAssignedOrders(int $employeeId, int $limit = 10): array
    {
        $sql = "
            SELECT 
                o.order_id AS id,
                o.order_code,
                o.recipient_name AS receiver_name,
                o.recipient_phone AS receiver_phone,
                o.total_amount,
                o.status,
                COALESCE(p.status, 'cho_thanh_toan') AS payment_status
            FROM order_assignments oa
            INNER JOIN orders o ON oa.order_id = o.order_id
            LEFT JOIN (
                -- Lấy trạng thái thanh toán mới nhất của đơn hàng (tránh trùng lặp dòng nếu đơn thanh toán nhiều lần)
                SELECT p1.order_id, p1.status
                FROM payments p1
                INNER JOIN (
                    SELECT order_id, MAX(payment_id) AS max_id
                    FROM payments
                    GROUP BY order_id
                ) p2 ON p1.payment_id = p2.max_id
            ) p ON o.order_id = p.order_id
            WHERE oa.employee_id = :employee_id 
              AND oa.status = 'dang_xu_ly'
            ORDER BY oa.assigned_at DESC
            LIMIT :limit
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':employee_id', $employeeId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
