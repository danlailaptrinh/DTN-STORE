<?php

use App\Helpers\SessionHelper;

class ProductController
{
    private Product $productModel;

    public function __construct(PDO $pdo)
    {
        require_once __DIR__ . '/../model/Product.php';
        $this->productModel = new Product($pdo);
    }

    /**
     * Hiển thị chi tiết sản phẩm & chọn cấu hình mua
     */
    public function detail(string $slugOrId): void
    {
        $product = $this->productModel->findBySlugOrId($slugOrId);
        if (!$product) {
            http_response_code(404);
            require APP_PATH . '/errors/404.php';
            return;
        }

        $productId = (int) $product['id'];
        $navCategories = $this->productModel->getNavCategories();
        $variants = $this->productModel->getVariantsByProductId($productId);
        $reviews = $this->productModel->getReviewsByProductId($productId);
        $relatedProducts = $this->productModel->getRelatedProducts((int) $product['category_id'], $productId, 4);

        // Chuẩn hóa danh sách ảnh sản phẩm
        $rawImages = json_decode((string) ($product['image_list'] ?? '[]'), true);
        $imagePaths = [];
        if (is_array($rawImages)) {
            $imagePaths = $rawImages['anh_san_pham'] ?? $rawImages;
        }
        $images = [];
        if (is_array($imagePaths)) {
            foreach ($imagePaths as $path) {
                $path = trim((string) $path);
                if ($path === '') {
                    continue;
                }
                if (!str_contains($path, '/')) {
                    $path = 'assets/images/products/' . $path;
                }
                $images[] = ['image_path' => $path];
            }
        }

        // Các tùy chọn RAM, Bộ nhớ, Màu sắc duy nhất
        $ramOptions     = array_values(array_unique(array_column($variants, 'ram')));
        $storageOptions = array_values(array_unique(array_column($variants, 'storage')));
        $colorOptions   = array_values(array_unique(array_column($variants, 'color')));

        // Chuẩn hóa thông số kỹ thuật
        $specsList = [];
        $rawSpecs = trim((string) ($product['technical_specs'] ?? ''));
        if ($rawSpecs !== '') {
            $parts = preg_split('/[|\r\n]+/', $rawSpecs) ?: [];
            foreach ($parts as $part) {
                $part = trim($part);
                if ($part === '') {
                    continue;
                }
                if (str_contains($part, ':')) {
                    [$label, $val] = explode(':', $part, 2);
                    $specsList[] = ['label' => trim($label), 'value' => trim($val)];
                } else {
                    $specsList[] = ['label' => 'Thông số', 'value' => $part];
                }
            }
        } else {
            if (!empty($product['screen'])) {
                $specsList[] = ['label' => 'Màn hình', 'value' => (string) $product['screen']];
            }
            if (!empty($product['chip'])) {
                $specsList[] = ['label' => 'Chip xử lý', 'value' => (string) $product['chip']];
            }
            if (!empty($product['brand'])) {
                $specsList[] = ['label' => 'Thương hiệu', 'value' => (string) $product['brand']];
            }
        }

        $isLoggedIn = SessionHelper::isLoggedIn();
        $userReview = null;
        $canReview = false;
        $pageTitle = $product['name'] . ' | ' . APP_NAME;

        require APP_PATH . '/client/layout/header.php';
        require APP_PATH . '/client/products/detail.php';
        require APP_PATH . '/client/layout/footer.php';
    }
}
