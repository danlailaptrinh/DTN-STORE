<?php

class Product
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Truy vấn nền dùng chung cho danh sách sản phẩm đang bán phía Client
     */
    private function baseSelectSql(): string
    {
        return "
            SELECT
                p.product_id AS id,
                p.category_id,
                c.category_name,
                c.slug AS category_slug,
                p.product_name AS name,
                p.slug,
                p.brand,
                p.description,
                p.image_list,
                p.screen,
                p.chip,
                p.promotion_label,
                p.technical_specs,
                p.is_featured,
                p.added_at,
                p.list_price,
                p.old_price,
                CASE
                    WHEN vp.min_discount_price IS NOT NULL
                         AND vp.min_discount_price > 0
                         AND vp.min_discount_price < vp.min_sale_price
                        THEN vp.min_sale_price
                    WHEN p.old_price IS NOT NULL
                         AND p.old_price > COALESCE(vp.min_effective_price, p.list_price, 0)
                        THEN p.old_price
                    ELSE COALESCE(vp.min_effective_price, p.list_price, 0)
                END AS display_original_price,
                CASE
                    WHEN vp.min_discount_price IS NOT NULL
                         AND vp.min_discount_price > 0
                         AND vp.min_discount_price < vp.min_sale_price
                        THEN vp.min_discount_price
                    WHEN p.old_price IS NOT NULL
                         AND p.old_price > COALESCE(vp.min_effective_price, p.list_price, 0)
                        THEN COALESCE(vp.min_effective_price, p.list_price, 0)
                    ELSE NULL
                END AS display_sale_price,
                COALESCE(vp.min_effective_price, p.list_price, 0) AS effective_price,
                rv.avg_rating,
                COALESCE(rv.review_count, 0) AS review_count,
                COALESCE(bs.sold_qty, 0) AS sold_qty
            FROM products p
            INNER JOIN categories c
                ON p.category_id = c.category_id
               AND c.is_visible = 1
            LEFT JOIN (
                SELECT
                    product_id,
                    MIN(sale_price) AS min_sale_price,
                    MIN(
                        CASE
                            WHEN discount_price IS NOT NULL AND discount_price > 0 AND discount_price < sale_price
                                THEN discount_price
                            ELSE NULL
                        END
                    ) AS min_discount_price,
                    MIN(
                        CASE
                            WHEN discount_price IS NOT NULL AND discount_price > 0 AND discount_price < sale_price
                                THEN discount_price
                            ELSE sale_price
                        END
                    ) AS min_effective_price
                FROM product_variants
                WHERE is_on_sale = 1
                GROUP BY product_id
            ) vp ON vp.product_id = p.product_id
            LEFT JOIN (
                SELECT
                    product_id,
                    ROUND(AVG(rating), 1) AS avg_rating,
                    COUNT(*) AS review_count
                FROM reviews
                WHERE status IN ('da_duyet', 'hien_thi', 'approved', 'visible', '1')
                GROUP BY product_id
            ) rv ON rv.product_id = p.product_id
            LEFT JOIN (
                SELECT
                    pv.product_id,
                    SUM(od.quantity) AS sold_qty
                FROM order_details od
                INNER JOIN product_variants pv ON pv.variant_id = od.variant_id
                INNER JOIN orders o ON o.order_id = od.order_id
                WHERE o.status NOT IN ('da_huy', 'cancelled')
                GROUP BY pv.product_id
            ) bs ON bs.product_id = p.product_id
            WHERE p.status = 'dang_ban'
        ";
    }

    /**
     * Chuẩn hóa dữ liệu 1 dòng sản phẩm trước khi trả về View
     */
    private function normalizeRow(array $row): array
    {
        $slug = trim((string) ($row['slug'] ?? ''));
        $row['slug'] = $slug !== '' ? $slug : (string) ($row['id'] ?? '');

        $images = $this->parseImageList($row['image_list'] ?? null);
        $row['primary_image'] = $images[0]['image_path'] ?? null;
        $row['images'] = $images;

        return $row;
    }

    /**
     * Tách mảng ảnh từ cột JSON image_list
     */
    public function parseImageList(?string $imageList): array
    {
        if ($imageList === null || trim($imageList) === '') {
            return [];
        }

        $decoded = json_decode($imageList, true);
        if (is_array($decoded)) {
            $result = [];
            foreach ($decoded as $path) {
                $path = trim((string) $path);
                if ($path !== '') {
                    $result[] = ['image_path' => $path];
                }
            }
            return $result;
        }

        return [['image_path' => trim($imageList)]];
    }

    /**
     * Chuyển thông số kỹ thuật sang dạng danh sách [['label' => ..., 'value' => ...]]
     */
    public function parseTechnicalSpecs(array $product): array
    {
        $specs = [];
        $seenLabels = [];

        $addSpec = static function (string $label, string $value) use (&$specs, &$seenLabels): void {
            $label = trim($label);
            $value = trim($value);
            if ($label === '' || $value === '') {
                return;
            }
            $key = mb_strtolower($label, 'UTF-8');
            if (isset($seenLabels[$key])) {
                return;
            }
            $seenLabels[$key] = true;
            $specs[] = [
                'label' => $label,
                'value' => $value,
            ];
        };

        $rawSpecs = trim((string) ($product['technical_specs'] ?? ''));
        if ($rawSpecs !== '') {
            $decoded = json_decode($rawSpecs, true);
            if (is_array($decoded)) {
                foreach ($decoded as $k => $v) {
                    if (is_array($v) && isset($v['label'], $v['value'])) {
                        $addSpec((string) $v['label'], (string) $v['value']);
                    } elseif (is_string($k) && is_scalar($v)) {
                        $addSpec($k, (string) $v);
                    }
                }
            } else {
                $lines = preg_split('/\r\n|\r|\n/', $rawSpecs) ?: [];
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    if (str_contains($line, ':')) {
                        [$label, $value] = explode(':', $line, 2);
                        $addSpec($label, $value);
                    } else {
                        $addSpec('Thông số', $line);
                    }
                }
            }
        }

        if (!empty($product['brand'])) {
            $addSpec('Thương hiệu', (string) $product['brand']);
        }
        if (!empty($product['screen'])) {
            $addSpec('Màn hình', (string) $product['screen']);
        }
        if (!empty($product['chip'])) {
            $addSpec('Vi xử lý (Chip)', (string) $product['chip']);
        }
        if (!empty($product['promotion_label'])) {
            $addSpec('Ưu đãi nổi bật', (string) $product['promotion_label']);
        }

        return $specs;
    }

    /**
     * Lấy sản phẩm nổi bật cho trang chủ
     */
    public function getFeatured(int $limit = 8): array
    {
        $sql = $this->baseSelectSql() . "
            ORDER BY p.is_featured DESC, p.added_at DESC, p.product_id DESC
            LIMIT :limit
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map([$this, 'normalizeRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Lấy sản phẩm đang khuyến mãi (giá bán < giá gốc) cho trang chủ
     */
    public function getPromotional(int $limit = 8): array
    {
        $sql = "
            SELECT * FROM (" . $this->baseSelectSql() . ") t
            WHERE t.display_sale_price IS NOT NULL
              AND t.display_sale_price > 0
              AND t.display_sale_price < t.display_original_price
            ORDER BY ((t.display_original_price - t.display_sale_price) / t.display_original_price) DESC, t.id DESC
            LIMIT :limit
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map([$this, 'normalizeRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Lấy sản phẩm mới nhất cho trang chủ
     */
    public function getNewest(int $limit = 8): array
    {
        $sql = $this->baseSelectSql() . "
            ORDER BY p.added_at DESC, p.product_id DESC
            LIMIT :limit
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map([$this, 'normalizeRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Lấy sản phẩm bán chạy cho trang chủ
     */
    public function getBestSelling(int $limit = 8): array
    {
        $sql = $this->baseSelectSql() . "
            ORDER BY sold_qty DESC, p.is_featured DESC, p.product_id DESC
            LIMIT :limit
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map([$this, 'normalizeRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Tìm kiếm, lọc (tên, danh mục, khoảng giá), sắp xếp và phân trang sản phẩm
     */
    public function filter(array $filters, int $page = 1, int $perPage = 12): array
    {
        $where = ['1 = 1'];
        $params = [];

        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $where[] = "(t.name LIKE :kw_name OR t.brand LIKE :kw_brand OR t.category_name LIKE :kw_cat)";
            $likeValue = '%' . $keyword . '%';
            $params[':kw_name'] = $likeValue;
            $params[':kw_brand'] = $likeValue;
            $params[':kw_cat'] = $likeValue;
        }

        $categoryId = (int) ($filters['category'] ?? 0);
        if ($categoryId > 0) {
            $where[] = "t.category_id = :category_id";
            $params[':category_id'] = $categoryId;
        }

        $priceRange = (string) ($filters['price_range'] ?? '');
        switch ($priceRange) {
            case 'under_20':
                $where[] = "t.effective_price < 20000000";
                break;
            case '20_to_30':
                $where[] = "t.effective_price >= 20000000 AND t.effective_price <= 30000000";
                break;
            case '30_to_40':
                $where[] = "t.effective_price > 30000000 AND t.effective_price <= 40000000";
                break;
            case 'over_40':
                $where[] = "t.effective_price > 40000000";
                break;
        }

        $whereSql = implode(' AND ', $where);
        $baseSubquery = $this->baseSelectSql();

        // Đếm tổng số sản phẩm thỏa điều kiện lọc
        $countSql = "SELECT COUNT(*) FROM ({$baseSubquery}) t WHERE {$whereSql}";
        $countStmt = $this->pdo->prepare($countSql);
        foreach ($params as $key => $value) {
            $countStmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $countStmt->execute();
        $totalItems = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        $currentPage = max(1, min($page, $totalPages));
        $offset = ($currentPage - 1) * $perPage;

        $sort = (string) ($filters['sort'] ?? 'newest');
        $orderBy = match ($sort) {
            'price_asc'  => 't.effective_price ASC, t.id DESC',
            'price_desc' => 't.effective_price DESC, t.id DESC',
            default      => 't.added_at DESC, t.id DESC',
        };

        $dataSql = "
            SELECT * FROM ({$baseSubquery}) t
            WHERE {$whereSql}
            ORDER BY {$orderBy}
            LIMIT :limit OFFSET :offset
        ";

        $dataStmt = $this->pdo->prepare($dataSql);
        foreach ($params as $key => $value) {
            $dataStmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $dataStmt->execute();

        $items = array_map([$this, 'normalizeRow'], $dataStmt->fetchAll(PDO::FETCH_ASSOC));

        return [
            'items'       => $items,
            'totalItems'  => $totalItems,
            'totalPages'  => $totalPages,
            'currentPage' => $currentPage,
        ];
    }

    /**
     * Tìm chi tiết sản phẩm đang bán theo slug (hoặc fallback theo ID nếu sản phẩm chưa có slug)
     */
    public function findBySlug(string $slug): ?array
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }

        $isNumeric = ctype_digit($slug);
        $sql = $this->baseSelectSql() . "
            AND (p.slug = :slug OR (:is_numeric = 1 AND p.product_id = :id))
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':slug', $slug, PDO::PARAM_STR);
        $stmt->bindValue(':is_numeric', $isNumeric ? 1 : 0, PDO::PARAM_INT);
        $stmt->bindValue(':id', $isNumeric ? (int) $slug : 0, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->normalizeRow($row) : null;
    }

    /**
     * Lấy sản phẩm liên quan cùng danh mục
     */
    public function getRelated(int $categoryId, int $excludeProductId, int $limit = 4): array
    {
        $sql = $this->baseSelectSql() . "
            AND p.category_id = :category_id
            AND p.product_id != :exclude_id
            ORDER BY p.is_featured DESC, p.added_at DESC, p.product_id DESC
            LIMIT :limit
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
        $stmt->bindValue(':exclude_id', $excludeProductId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map([$this, 'normalizeRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
}
