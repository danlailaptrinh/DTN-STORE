<?php

class EmployeeOrderModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getAssignedOrders(int $employeeId, array $filters = [], int $page = 1, int $limit = 10): array
    {
        $page   = max(1, $page);
        $limit  = max(1, $limit);
        $offset = ($page - 1) * $limit;

        $whereClauses = [
            "oa.employee_id = :employee_id",
            "oa.status = 'dang_xu_ly'",
        ];
        $params = [
            ':employee_id' => $employeeId,
        ];

        // 1. Lọc theo từ khóa (Mã đơn, Tên người nhận, SĐT)
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $whereClauses[] = "(o.order_code LIKE :kw_code OR o.recipient_name LIKE :kw_name OR o.recipient_phone LIKE :kw_phone)";
            $likeKeyword = '%' . $keyword . '%';
            $params[':kw_code']  = $likeKeyword;
            $params[':kw_name']  = $likeKeyword;
            $params[':kw_phone'] = $likeKeyword;
        }

        // 2. Lọc theo trạng thái đơn hàng
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $mappedStatuses = $this->mapFilterStatusToDb($status);
            $statusPlaceholders = [];
            foreach ($mappedStatuses as $idx => $st) {
                $ph = ':status_' . $idx;
                $statusPlaceholders[] = $ph;
                $params[$ph] = $st;
            }
            $whereClauses[] = "o.status IN (" . implode(', ', $statusPlaceholders) . ")";
        }

        $whereSql = implode(' AND ', $whereClauses);

        // 3. Đếm tổng số bản ghi khớp điều kiện để tính phân trang
        $countSql = "
            SELECT COUNT(o.order_id)
            FROM order_assignments oa
            INNER JOIN orders o ON oa.order_id = o.order_id
            WHERE {$whereSql}
        ";
        $countStmt = $this->pdo->prepare($countSql);
        $countStmt->execute($params);
        $totalItems = (int) $countStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($totalItems / $limit));

        if ($page > $totalPages) {
            $page   = $totalPages;
            $offset = ($page - 1) * $limit;
        }

        // 4. Truy vấn danh sách đơn hàng (alias cột khớp 100% với View)
        $dataSql = "
            SELECT 
                o.order_id AS id,
                o.order_code,
                o.recipient_name AS receiver_name,
                o.recipient_phone AS receiver_phone,
                o.total_amount,
                o.status,
                oa.assigned_at,
                COALESCE(p.method, 'cod') AS payment_method,
                COALESCE(p.status, 'unpaid') AS payment_status
            FROM order_assignments oa
            INNER JOIN orders o ON oa.order_id = o.order_id
            LEFT JOIN (
                SELECT p1.order_id, p1.method, p1.status
                FROM payments p1
                INNER JOIN (
                    SELECT order_id, MAX(payment_id) AS max_id
                    FROM payments
                    GROUP BY order_id
                ) p2 ON p1.payment_id = p2.max_id
            ) p ON o.order_id = p.order_id
            WHERE {$whereSql}
            ORDER BY oa.assigned_at DESC
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->pdo->prepare($dataSql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'orders'      => $orders,
            'totalItems'  => $totalItems,
            'totalPages'  => $totalPages,
            'currentPage' => $page,
        ];
    }

    /**
     * Hỗ trợ khớp cả giá trị tiếng Anh trên View lẫn tiếng Việt trong DB
     */
    private function mapFilterStatusToDb(string $status): array
    {
        return match ($status) {
            'pending', 'cho_xac_nhan'   => ['pending', 'cho_xac_nhan'],
            'confirmed', 'da_xac_nhan'  => ['confirmed', 'da_xac_nhan'],
            'shipping', 'dang_giao'     => ['shipping', 'dang_giao'],
            'delivered', 'da_giao'      => ['delivered', 'da_giao'],
            'cancelled', 'da_huy'       => ['cancelled', 'da_huy'],
            default                     => [$status],
        };
    }

    /**
     * Lấy chi tiết đơn hàng được phân công cho nhân viên
     */
    public function getAssignedOrderDetail(int $orderId, int $employeeId): ?array
    {
        $sqlOrder = "
            SELECT
                o.order_id AS id,
                o.order_code,
                o.recipient_name AS receiver_name,
                o.recipient_phone AS receiver_phone,
                o.shipping_address,
                o.total_amount,
                o.status,
                o.note,
                oa.assigned_at,
                oa.note AS assignment_note,
                COALESCE(admin_u.full_name, 'Quản trị viên') AS assigned_by_name,
                COALESCE(p.method, 'cod') AS payment_method,
                COALESCE(p.status, 'unpaid') AS payment_status,
                p.qr_content AS transfer_content
            FROM order_assignments oa
            INNER JOIN orders o ON oa.order_id = o.order_id
            LEFT JOIN users admin_u ON oa.assigned_by_id = admin_u.user_id
            LEFT JOIN (
                SELECT p1.order_id, p1.method, p1.status, p1.qr_content
                FROM payments p1
                INNER JOIN (
                    SELECT order_id, MAX(payment_id) AS max_id
                    FROM payments
                    GROUP BY order_id
                ) p2 ON p1.payment_id = p2.max_id
            ) p ON o.order_id = p.order_id
            WHERE oa.order_id = :order_id
              AND oa.employee_id = :employee_id
              AND oa.status = 'dang_xu_ly'
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sqlOrder);
        $stmt->execute([
            ':order_id'    => $orderId,
            ':employee_id' => $employeeId,
        ]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            return null;
        }

        $order['status'] = $this->normalizeOrderStatus((string) $order['status']);

        $sqlDetails = "
            SELECT
                od.product_name,
                od.configuration,
                od.unit_price,
                od.quantity,
                od.line_total AS subtotal,
                COALESCE(od.category_name, c.category_name, '') AS category_name,
                od.product_image,
                pv.ram,
                pv.storage,
                pv.color
            FROM order_details od
            LEFT JOIN product_variants pv ON od.variant_id = pv.variant_id
            LEFT JOIN products p ON pv.product_id = p.product_id
            LEFT JOIN categories c ON p.category_id = c.category_id
            WHERE od.order_id = :order_id
            ORDER BY od.order_detail_id ASC
        ";

        $stmtDetails = $this->pdo->prepare($sqlDetails);
        $stmtDetails->execute([':order_id' => $orderId]);
        $details = $stmtDetails->fetchAll(PDO::FETCH_ASSOC);

        foreach ($details as &$item) {
            $item['ram']     = $item['ram'] !== null ? ((int) $item['ram'] . 'GB') : '';
            $storageInt      = $item['storage'] !== null ? (int) $item['storage'] : 0;
            $item['storage'] = $storageInt > 0
                ? ($storageInt >= 1024 && $storageInt % 1024 === 0 ? ($storageInt / 1024) . 'TB' : $storageInt . 'GB')
                : '';
            $item['color']   = (string) ($item['color'] ?? '');
        }
        unset($item);

        return [
            'order'   => $order,
            'details' => $details,
        ];
    }

    /**
     * Cập nhật tiến độ xử lý đơn hàng được phân công cho nhân viên
     */
    public function updateAssignedOrderStatus(int $orderId, int $employeeId, string $newStatus): bool
    {
        $allowedMap = [
            'pending'   => ['confirmed', 'shipping', 'delivered'],
            'confirmed' => ['shipping', 'delivered'],
            'shipping'  => ['delivered'],
            'delivered' => [],
            'cancelled' => [],
        ];

        $normalizedTarget = $this->normalizeOrderStatus($newStatus);

        try {
            $this->pdo->beginTransaction();

            $stmtCheck = $this->pdo->prepare("
                SELECT o.status
                FROM order_assignments oa
                INNER JOIN orders o ON oa.order_id = o.order_id
                WHERE oa.order_id = :order_id
                  AND oa.employee_id = :employee_id
                  AND oa.status = 'dang_xu_ly'
                LIMIT 1
                FOR UPDATE
            ");
            $stmtCheck->execute([
                ':order_id'    => $orderId,
                ':employee_id' => $employeeId,
            ]);
            $oldStatus = $stmtCheck->fetchColumn();

            if ($oldStatus === false) {
                $this->pdo->rollBack();
                return false;
            }

            $normalizedOld = $this->normalizeOrderStatus((string) $oldStatus);
            $allowedNext   = $allowedMap[$normalizedOld] ?? [];

            if (!in_array($normalizedTarget, $allowedNext, true)) {
                $this->pdo->rollBack();
                return false;
            }

            $stmtUpdate = $this->pdo->prepare("UPDATE orders SET status = :status WHERE order_id = :order_id");
            $stmtUpdate->execute([
                ':status'   => $normalizedTarget,
                ':order_id' => $orderId,
            ]);

            $stmtLog = $this->pdo->prepare("
                INSERT INTO order_status_history (order_id, updated_by_id, old_status, new_status, note)
                VALUES (:order_id, :updated_by_id, :old_status, :new_status, :note)
            ");
            $stmtLog->execute([
                ':order_id'      => $orderId,
                ':updated_by_id' => $employeeId,
                ':old_status'    => (string) $oldStatus,
                ':new_status'    => $normalizedTarget,
                ':note'          => 'Nhân viên cập nhật tiến độ xử lý đơn hàng',
            ]);

            if ($normalizedTarget === 'delivered') {
                $stmtEnd = $this->pdo->prepare("
                    UPDATE order_assignments
                    SET status = 'ket_thuc', ended_at = NOW()
                    WHERE order_id = :order_id AND employee_id = :employee_id AND status = 'dang_xu_ly'
                ");
                $stmtEnd->execute([
                    ':order_id'    => $orderId,
                    ':employee_id' => $employeeId,
                ]);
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

    private function normalizeOrderStatus(string $status): string
    {
        return match ($status) {
            'cho_xac_nhan', 'pending'  => 'pending',
            'da_xac_nhan', 'confirmed' => 'confirmed',
            'dang_giao', 'shipping'    => 'shipping',
            'da_giao', 'delivered'     => 'delivered',
            'da_huy', 'cancelled'      => 'cancelled',
            default                    => $status,
        };
    }
}
