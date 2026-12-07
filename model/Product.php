<?php

class Product
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Lấy danh sách danh mục đang hiển thị cho menu Client
     */
    public function getNavCategories(): array
    {
        $sql = "SELECT
                    category_id AS id,
                    category_name AS name,
                    slug
                FROM categories
                WHERE is_visible = 1
                ORDER BY category_id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getFeaturedProducts(int $limit = 8): array
    {
        return $this->fetchHomeProducts('p.is_featured = 1', 'p.product_id DESC', $limit);
    }

    public function getPromoProducts(int $limit = 8): array
    {
        $where = "(
            (p.old_price IS NOT NULL AND p.list_price IS NOT NULL AND p.old_price > p.list_price)
            OR (p.promotion_label IS NOT NULL AND p.promotion_label <> '')
            OR EXISTS (
                SELECT 1
                FROM product_variants pv
                WHERE pv.product_id = p.product_id
                  AND pv.discount_price IS NOT NULL
                  AND pv.discount_price > 0
                  AND pv.discount_price < pv.sale_price
            )
        )";

        return $this->fetchHomeProducts($where, 'p.product_id DESC', $limit);
    }

    public function getNewestProducts(int $limit = 8): array
    {
        return $this->fetchHomeProducts('1 = 1', 'p.product_id DESC', $limit);
    }

    public function getBestSellingProducts(int $limit = 8): array
    {
        $sql = "SELECT
                    p.product_id AS id,
                    p.product_name AS name,
                    p.slug,
                    p.brand,
                    p.image_list,
                    p.list_price,
                    p.old_price,
                    p.promotion_label,
                    p.is_featured,
                    c.category_name,
                    MIN(v.sale_price) AS min_variant_price,
                    MIN(CASE WHEN v.discount_price IS NOT NULL AND v.discount_price > 0 THEN v.discount_price ELSE NULL END) AS min_discount_price,
                    AVG(CASE WHEN r.status = 'da_duyet' THEN r.rating ELSE NULL END) AS avg_rating,
                    COUNT(DISTINCT CASE WHEN r.status = 'da_duyet' THEN r.review_id ELSE NULL END) AS review_count,
                    COALESCE(SUM(od.quantity), 0) AS sold_qty
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.category_id
                LEFT JOIN product_variants v ON p.product_id = v.product_id
                LEFT JOIN order_details od ON v.variant_id = od.variant_id
                LEFT JOIN reviews r ON p.product_id = r.product_id
                WHERE p.status = 'dang_ban'
                GROUP BY p.product_id, c.category_name
                ORDER BY sold_qty DESC, p.product_id DESC
                LIMIT :limit";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $this->normalizeProducts($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Lấy chi tiết sản phẩm đang bán theo slug hoặc ID
     */
    public function findBySlugOrId(string $slugOrId): ?array
    {
        $sql = "SELECT
                    p.product_id AS id,
                    p.product_name AS name,
                    p.slug,
                    p.brand,
                    p.description,
                    p.technical_specs,
                    p.screen,
                    p.chip,
                    p.image_list,
                    p.category_id,
                    c.category_name,
                    c.slug AS category_slug,
                    AVG(CASE WHEN r.status = 'da_duyet' THEN r.rating ELSE NULL END) AS avg_rating,
                    COUNT(DISTINCT CASE WHEN r.status = 'da_duyet' THEN r.review_id ELSE NULL END) AS review_count
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.category_id
                LEFT JOIN reviews r ON p.product_id = r.product_id
                WHERE p.status = 'dang_ban'
                  AND (p.slug = :slug OR p.product_id = :id)
                GROUP BY p.product_id, c.category_name, c.slug
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':slug' => $slugOrId,
            ':id'   => ctype_digit($slugOrId) ? (int) $slugOrId : 0,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $row['slug'] = !empty($row['slug']) ? (string) $row['slug'] : (string) $row['id'];
        $row['category_name'] = (string) ($row['category_name'] ?? $row['brand'] ?? '');
        $row['category_slug'] = (string) ($row['category_slug'] ?? '');

        return $row;
    }

    /**
     * Lấy danh sách biến thể đang mở bán của sản phẩm
     */
    public function getVariantsByProductId(int $productId): array
    {
        $sql = "SELECT
                    variant_id,
                    sku,
                    ram,
                    storage,
                    color,
                    sale_price,
                    discount_price,
                    stock_quantity
                FROM product_variants
                WHERE product_id = :product_id
                  AND is_on_sale = 1
                ORDER BY ram ASC, storage ASC, variant_id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':product_id' => $productId]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = [];

        foreach ($rows as $v) {
            $ramText = (int) $v['ram'] . 'GB';
            $storageInt = (int) $v['storage'];
            $storageText = $storageInt >= 1024 && $storageInt % 1024 === 0
                ? ($storageInt / 1024) . 'TB'
                : $storageInt . 'GB';

            $result[] = [
                'id'             => (int) $v['variant_id'],
                'sku'            => (string) $v['sku'],
                'ram'            => $ramText,
                'storage'        => $storageText,
                'color'          => (string) $v['color'],
                'price'          => (float) $v['sale_price'],
                'sale_price'     => $v['discount_price'] !== null ? (float) $v['discount_price'] : null,
                'stock_quantity' => (int) $v['stock_quantity'],
            ];
        }

        return $result;
    }

    /**
     * Lấy danh sách đánh giá công khai của sản phẩm
     */
    public function getReviewsByProductId(int $productId): array
    {
        $sql = "SELECT
                    r.review_id AS id,
                    r.rating,
                    r.content AS comment,
                    r.status,
                    r.reviewed_at AS created_at,
                    u.full_name
                FROM reviews r
                INNER JOIN users u ON r.user_id = u.user_id
                WHERE r.product_id = :product_id
                  AND r.status = 'da_duyet'
                ORDER BY r.reviewed_at DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':product_id' => $productId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lấy sản phẩm liên quan cùng danh mục
     */
    public function getRelatedProducts(int $categoryId, int $excludeProductId, int $limit = 4): array
    {
        $sql = "SELECT
                    p.product_id AS id,
                    p.product_name AS name,
                    p.slug,
                    p.brand,
                    p.image_list,
                    p.list_price,
                    p.old_price,
                    p.promotion_label,
                    p.is_featured,
                    c.category_name,
                    MIN(v.sale_price) AS min_variant_price,
                    MIN(CASE WHEN v.discount_price IS NOT NULL AND v.discount_price > 0 THEN v.discount_price ELSE NULL END) AS min_discount_price,
                    AVG(CASE WHEN r.status = 'da_duyet' THEN r.rating ELSE NULL END) AS avg_rating,
                    COUNT(DISTINCT CASE WHEN r.status = 'da_duyet' THEN r.review_id ELSE NULL END) AS review_count
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.category_id
                LEFT JOIN product_variants v ON p.product_id = v.product_id
                LEFT JOIN reviews r ON p.product_id = r.product_id
                WHERE p.status = 'dang_ban'
                  AND p.category_id = :category_id
                  AND p.product_id <> :exclude_id
                GROUP BY p.product_id, c.category_name
                ORDER BY p.product_id DESC
                LIMIT :limit";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
        $stmt->bindValue(':exclude_id', $excludeProductId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $this->normalizeProducts($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    private function fetchHomeProducts(string $whereClause, string $orderBy, int $limit): array
    {
        $sql = "SELECT
                    p.product_id AS id,
                    p.product_name AS name,
                    p.slug,
                    p.brand,
                    p.image_list,
                    p.list_price,
                    p.old_price,
                    p.promotion_label,
                    p.is_featured,
                    c.category_name,
                    MIN(v.sale_price) AS min_variant_price,
                    MIN(CASE WHEN v.discount_price IS NOT NULL AND v.discount_price > 0 THEN v.discount_price ELSE NULL END) AS min_discount_price,
                    AVG(CASE WHEN r.status = 'da_duyet' THEN r.rating ELSE NULL END) AS avg_rating,
                    COUNT(DISTINCT CASE WHEN r.status = 'da_duyet' THEN r.review_id ELSE NULL END) AS review_count
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.category_id
                LEFT JOIN product_variants v ON p.product_id = v.product_id
                LEFT JOIN reviews r ON p.product_id = r.product_id
                WHERE p.status = 'dang_ban' AND ({$whereClause})
                GROUP BY p.product_id, c.category_name
                ORDER BY {$orderBy}
                LIMIT :limit";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $this->normalizeProducts($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    private function normalizeProducts(array $rows): array
    {
        foreach ($rows as &$row) {
            $images = json_decode((string) ($row['image_list'] ?? '[]'), true);
            $imageList = [];
            if (is_array($images)) {
                $imageList = $images['anh_san_pham'] ?? $images;
            }
            $primary = is_array($imageList) ? (string) ($imageList[0] ?? '') : '';
            if ($primary !== '' && !str_contains($primary, '/')) {
                $primary = 'assets/images/products/' . $primary;
            }

            $basePrice = $row['min_variant_price'] !== null
                ? (float) $row['min_variant_price']
                : (float) ($row['list_price'] ?? 0);

            $oldPrice = $row['old_price'] !== null ? (float) $row['old_price'] : 0.0;
            $discountPrice = $row['min_discount_price'] !== null ? (float) $row['min_discount_price'] : null;

            if ($discountPrice !== null && $discountPrice > 0 && $discountPrice < $basePrice) {
                $row['display_original_price'] = $basePrice;
                $row['display_sale_price'] = $discountPrice;
            } elseif ($oldPrice > $basePrice && $basePrice > 0) {
                $row['display_original_price'] = $oldPrice;
                $row['display_sale_price'] = $basePrice;
            } else {
                $row['display_original_price'] = $basePrice;
                $row['display_sale_price'] = null;
            }

            $row['primary_image'] = $primary;
            $row['slug'] = !empty($row['slug']) ? (string) $row['slug'] : (string) $row['id'];
            $row['category_name'] = (string) ($row['category_name'] ?? $row['brand'] ?? '');
        }
        unset($row);

        return $rows;
    }
    // Lấy thông tin các sản phẩm trong giỏ hàng
// Lấy thông tin các sản phẩm trong giỏ hàng
public function getCartProducts(array $variantIds): array
{
    if (empty($variantIds)) {
        return [];
    }

    // Tạo danh sách dấu ? tương ứng với số lượng variant_id
    $placeholders = implode(',', array_fill(0, count($variantIds), '?'));

    $sql = "SELECT
                pv.variant_id,
                pv.ram,
                pv.storage,
                pv.color,
                pv.sale_price,
                pv.discount_price,
                pv.stock_quantity,
                p.product_id,
                p.product_name,
                p.slug,
                p.brand,
                p.image_list,
                c.category_name
            FROM product_variants pv
            JOIN products p ON pv.product_id = p.product_id
            LEFT JOIN categories c ON p.category_id = c.category_id
            WHERE pv.variant_id IN ($placeholders)
              AND pv.is_on_sale = 1
              AND p.status = 'dang_ban'";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($variantIds);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$row) {
        // Xử lý ảnh chính
        $images = json_decode((string) ($row['image_list'] ?? '[]'), true);
        $imageList = [];

        if (is_array($images)) {
            $imageList = $images['anh_san_pham'] ?? $images;
        }

        $primaryImage = is_array($imageList)
            ? (string) ($imageList[0] ?? '')
            : '';

        if ($primaryImage !== '' && !str_contains($primaryImage, '/')) {
            $primaryImage = 'assets/images/products/' . $primaryImage;
        }

        // Chuẩn hóa dữ liệu cho giao diện
        $row['primary_image'] = $primaryImage;
        $row['product_slug'] = !empty($row['slug'])
            ? (string) $row['slug']
            : (string) $row['product_id'];

        $row['category_name'] = (string) (
            $row['category_name'] ?? $row['brand'] ?? ''
        );
    }
    unset($row);

    return $rows;
}
}
