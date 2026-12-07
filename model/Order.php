
<?php

class Order
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // Lấy thông tin đơn hàng của khách hàng
    public function getOrderDetail(int $orderId, int $userId): ?array
    {
        // Lấy thông tin đơn hàng và thanh toán
        $sql = "SELECT
                    o.order_id AS id,
                    o.order_code,
                    o.recipient_name AS receiver_name,
                    o.recipient_phone AS receiver_phone,
                    o.shipping_address,
                    o.total_amount,
                    o.status,
                    o.note,
                    p.method AS payment_method,
                    p.status AS payment_status,
                    p.qr_content AS transfer_content,
                    p.paid_at AS payment_confirmed_at
                FROM orders o
                LEFT JOIN payments p ON p.order_id = o.order_id
                WHERE o.order_id = :order_id
                  AND o.user_id = :user_id
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':order_id' => $orderId,
            ':user_id' => $userId
        ]);

        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            return null;
        }

        // Lấy danh sách sản phẩm trong đơn hàng
        $sqlDetail = "SELECT
                        product_name,
                        configuration,
                        unit_price,
                        quantity,
                        category_name,
                        product_image
                      FROM order_details
                      WHERE order_id = :order_id";

        $stmtDetail = $this->pdo->prepare($sqlDetail);
        $stmtDetail->execute([
            ':order_id' => $orderId
        ]);

        $details = $stmtDetail->fetchAll(PDO::FETCH_ASSOC);

        // Chuẩn hóa dữ liệu sản phẩm cho giao diện
        foreach ($details as &$item) {
            $item['subtotal'] = (float) $item['unit_price'] * (int) $item['quantity'];
            $item['product_slug'] = '';
            $item['ram'] = '';
            $item['storage'] = '';
            $item['color'] = '';
        }
        unset($item);

        $order['created_at'] = '';
        $order['details'] = $details;

        return $order;
    }
  

// Lấy danh sách đơn hàng của khách hàng
public function getUserOrders(int $userId, int $limit = 10, int $offset = 0): array
{
    $sql = "SELECT
                o.order_id AS id,
                o.order_code,
                o.ordered_at AS created_at,
                o.total_amount,
                o.status,
                p.method AS payment_method,
                p.status AS payment_status
            FROM orders o
            LEFT JOIN payments p ON p.order_id = o.order_id
            WHERE o.user_id = :user_id
            ORDER BY o.ordered_at DESC
            LIMIT :limit OFFSET :offset";

    $stmt = $this->pdo->prepare($sql);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Đếm tổng số đơn hàng của khách hàng
public function countUserOrders(int $userId): int
{
    $sql = "SELECT COUNT(*) 
            FROM orders
            WHERE user_id = :user_id";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([
        ':user_id' => $userId
    ]);

    return (int) $stmt->fetchColumn();
}

// Hủy đơn hàng của khách hàng
public function cancelOrder(int $orderId, int $userId): bool
{
    $sql = "UPDATE orders
            SET status = 'da_huy',
                updated_at = NOW()
            WHERE order_id = :order_id
              AND user_id = :user_id
              AND status = 'cho_xac_nhan'
              AND EXISTS (
                  SELECT 1
                  FROM payments
                  WHERE payments.order_id = orders.order_id
                    AND payments.status = 'cho_thanh_toan'
              )";

    $stmt = $this->pdo->prepare($sql);

    $stmt->execute([
        ':order_id' => $orderId,
        ':user_id' => $userId
    ]);

    return $stmt->rowCount() > 0;
}

}
