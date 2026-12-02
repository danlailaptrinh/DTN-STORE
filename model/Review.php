<?php

class Review
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Lấy danh sách đánh giá công khai của sản phẩm
     */
    public function getPublicByProductId(int $productId): array
    {
        $sql = "SELECT
                    r.review_id AS id,
                    r.user_id,
                    r.product_id,
                    r.rating,
                    r.content AS comment,
                    1 AS status,
                    r.reviewed_at AS created_at,
                    u.full_name
                FROM reviews r
                INNER JOIN users u ON u.user_id = r.user_id
                WHERE r.product_id = :product_id
                  AND r.status IN ('da_duyet', 'hien_thi', 'approved', 'visible', '1')
                ORDER BY r.reviewed_at DESC, r.review_id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':product_id', $productId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy đánh giá hiện có của 1 người dùng cho 1 sản phẩm (nếu có)
     */
    public function findByUserAndProduct(int $userId, int $productId): ?array
    {
        $sql = "SELECT
                    review_id AS id,
                    user_id,
                    product_id,
                    rating,
                    content AS comment,
                    CASE
                        WHEN status IN ('da_duyet', 'hien_thi', 'approved', 'visible', '1') THEN 1
                        ELSE 0
                    END AS status,
                    status AS raw_status,
                    reviewed_at AS created_at
                FROM reviews
                WHERE user_id = :user_id
                  AND product_id = :product_id
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':product_id', $productId, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Tìm order_detail_id của đơn hàng đã giao thành công chứa sản phẩm này
     * Trả về null nếu khách hàng chưa mua & nhận hàng thành công
     */
    public function findDeliveredOrderDetailId(int $userId, int $productId): ?int
    {
        $sql = "SELECT od.order_detail_id
                FROM orders o
                INNER JOIN order_details od ON od.order_id = o.order_id
                INNER JOIN product_variants pv ON pv.variant_id = od.variant_id
                WHERE o.user_id = :user_id
                  AND pv.product_id = :product_id
                  AND o.status IN ('da_giao', 'hoan_thanh', 'delivered')
                ORDER BY o.ordered_at DESC, od.order_detail_id DESC
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':product_id', $productId, PDO::PARAM_INT);
        $stmt->execute();

        $value = $stmt->fetchColumn();

        return $value !== false ? (int) $value : null;
    }

    /**
     * Kiểm tra người dùng có đủ điều kiện gửi đánh giá sản phẩm hay không
     */
    public function canUserReview(int $userId, int $productId): bool
    {
        if ($userId <= 0 || $productId <= 0) {
            return false;
        }

        if ($this->findByUserAndProduct($userId, $productId) !== null) {
            return false;
        }

        return $this->findDeliveredOrderDetailId($userId, $productId) !== null;
    }

    /**
     * Tạo đánh giá mới cho sản phẩm
     */
    public function create(
        int $userId,
        int $productId,
        int $rating,
        string $content,
        ?int $orderDetailId = null
    ): int {
        $sql = "INSERT INTO reviews (
                    user_id,
                    product_id,
                    order_detail_id,
                    rating,
                    content,
                    status
                ) VALUES (
                    :user_id,
                    :product_id,
                    :order_detail_id,
                    :rating,
                    :content,
                    :status
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':product_id', $productId, PDO::PARAM_INT);
        if ($orderDetailId !== null) {
            $stmt->bindValue(':order_detail_id', $orderDetailId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue(':order_detail_id', null, PDO::PARAM_NULL);
        }
        $stmt->bindValue(':rating', $rating, PDO::PARAM_INT);
        $stmt->bindValue(':content', $content, PDO::PARAM_STR);
        $stmt->bindValue(':status', 'da_duyet', PDO::PARAM_STR);
        $stmt->execute();

        return (int) $this->pdo->lastInsertId();
    }
}
