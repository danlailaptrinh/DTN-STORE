<?php
class DashboardModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * 1. Lấy 6 chỉ số thống kê trên cùng
     */
    public function getOverviewStats(): array
    {
        $sql = "
            SELECT
                (SELECT COUNT(*) FROM products) AS total_products,
                (SELECT COUNT(*) FROM categories) AS total_categories,
                (SELECT COUNT(*) FROM orders) AS total_orders,
                (SELECT COUNT(*) FROM users WHERE role_id = 3) AS total_customers,
                (SELECT COUNT(*) FROM users WHERE role_id = 2) AS total_employees,
                (SELECT COALESCE(SUM(total_amount), 0) 
                 FROM orders 
                 WHERE status NOT IN ('da_huy', 'huy')) AS total_revenue
        ";
        return $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * 2. Lấy doanh thu 7 ngày gần nhất có đơn hàng (hoặc 7 ngày qua)
     */
    public function getDailyRevenueChart(int $days = 7): array
    {
        $sql = "
            SELECT 
                DATE(ordered_at) AS order_date,
                SUM(total_amount) AS daily_revenue
            FROM orders
            WHERE status NOT IN ('da_huy', 'huy')
              AND ordered_at >= DATE_SUB(CURDATE(), INTERVAL :days DAY)
            GROUP BY DATE(ordered_at)
            ORDER BY order_date ASC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * 3. Lấy danh sách đơn hàng mới nhất kèm trạng thái thanh toán & nhân viên xử lý
     */
    public function getLatestOrders(int $limit = 6): array
    {
        $sql = "
            SELECT 
                o.order_id,
                o.order_code,
                o.recipient_name,
                o.total_amount,
                o.status,
                p.status AS payment_status,
                emp.full_name AS employee_name
            FROM orders o
            LEFT JOIN payments p 
                ON p.payment_id = (
                    SELECT payment_id FROM payments 
                    WHERE order_id = o.order_id 
                    ORDER BY created_at DESC LIMIT 1
                )
            LEFT JOIN order_assignments oa 
                ON oa.order_id = o.order_id AND oa.status = 'dang_xu_ly'
            LEFT JOIN users emp 
                ON emp.user_id = oa.employee_id
            ORDER BY o.ordered_at DESC
            LIMIT :limit
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
