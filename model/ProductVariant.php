<?php
class ProductVariant
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Định dạng dung lượng RAM/Bộ nhớ thân thiện với người dùng
     */
    private function formatCapacity(int $gb): string
    {
        if ($gb >= 1024 && $gb % 1024 === 0) {
            return (int) ($gb / 1024) . 'TB';
        }

        return $gb . 'GB';
    }

    /**
     * Lấy danh sách biến thể đang mở bán của một sản phẩm
     * Khớp định dạng JSON mà assets/js/client.js sử dụng
     */
    public function getAvailableByProductId(int $productId, ?float $productOldPrice = null): array
    {
        $sql = "SELECT
                    variant_id,
                    product_id,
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
                ORDER BY ram ASC, storage ASC, sale_price ASC, variant_id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':product_id', $productId, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $variants = [];
        $seenCombinations = [];

        foreach ($rows as $row) {
            $ramLabel = $this->formatCapacity((int) $row['ram']);
            $storageLabel = $this->formatCapacity((int) $row['storage']);
            $colorLabel = trim((string) $row['color']);

            // Tránh hiển thị trùng tổ hợp cấu hình trên giao diện Client
            $comboKey = $ramLabel . '|' . $storageLabel . '|' . mb_strtolower($colorLabel, 'UTF-8');
            if (isset($seenCombinations[$comboKey])) {
                continue;
            }
            $seenCombinations[$comboKey] = true;

            $basePrice = (float) $row['sale_price'];
            $discountPrice = $row['discount_price'] !== null ? (float) $row['discount_price'] : null;

            if ($discountPrice !== null && $discountPrice > 0 && $discountPrice < $basePrice) {
                $displayPrice = $basePrice;
                $displaySalePrice = $discountPrice;
            } elseif ($productOldPrice !== null && $productOldPrice > $basePrice) {
                $displayPrice = $productOldPrice;
                $displaySalePrice = $basePrice;
            } else {
                $displayPrice = $basePrice;
                $displaySalePrice = null;
            }

            $variants[] = [
                'id'             => (int) $row['variant_id'],
                'sku'            => (string) $row['sku'],
                'ram'            => $ramLabel,
                'storage'        => $storageLabel,
                'color'          => $colorLabel,
                'price'          => $displayPrice,
                'sale_price'     => $displaySalePrice,
                'stock_quantity' => (int) $row['stock_quantity'],
            ];
        }

        return $variants;
    }

    /**
     * Tìm 1 biến thể đang mở bán theo ID
     */
    public function findById(int $variantId): ?array
    {
        $sql = "SELECT *
                FROM product_variants
                WHERE variant_id = :id
                  AND is_on_sale = 1
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':id', $variantId, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }
}