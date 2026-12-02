<?php

require_once __DIR__ . '/BaseClientController.php';
require_once __DIR__ . '/../model/Product.php';
require_once __DIR__ . '/../model/ProductVariant.php';
require_once __DIR__ . '/../model/Review.php';

class ProductController extends BaseClientController
{
    private Product $productModel;
    private ProductVariant $variantModel;
    private Review $reviewModel;

    public function __construct(PDO $pdo)
    {
        parent::__construct($pdo);
        $this->productModel = new Product($pdo);
        $this->variantModel = new ProductVariant($pdo);
        $this->reviewModel  = new Review($pdo);
    }

    /**
     * Hiển thị danh sách sản phẩm, tìm kiếm và lọc theo tên, danh mục, khoảng giá, sắp xếp
     */
    public function index(?array $activeCategory = null): void
    {
        $keyword = trim((string) ($_GET['keyword'] ?? ''));

        if ($activeCategory !== null) {
            $selectedCatId = (int) $activeCategory['id'];
        } else {
            $selectedCatId = isset($_GET['category']) && ctype_digit((string) $_GET['category'])
                ? (int) $_GET['category']
                : 0;

            if ($selectedCatId > 0) {
                $activeCategory = $this->categoryModel->findById($selectedCatId);
                if ($activeCategory === null) {
                    $selectedCatId = 0;
                }
            }
        }

        $allowedPriceRanges = ['', 'under_20', '20_to_30', '30_to_40', 'over_40'];
        $priceRange = (string) ($_GET['price_range'] ?? '');
        if (!in_array($priceRange, $allowedPriceRanges, true)) {
            $priceRange = '';
        }

        $allowedSorts = ['newest', 'price_asc', 'price_desc'];
        $sort = (string) ($_GET['sort'] ?? 'newest');
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'newest';
        }

        $page = isset($_GET['page']) && ctype_digit((string) $_GET['page'])
            ? (int) $_GET['page']
            : 1;

        $result = $this->productModel->filter([
            'keyword'     => $keyword,
            'category'    => $selectedCatId,
            'price_range' => $priceRange,
            'sort'        => $sort,
        ], $page, 12);

        $pageTitle = $activeCategory
            ? 'Điện thoại ' . $activeCategory['name'] . ' | ' . APP_NAME
            : 'Danh sách điện thoại | ' . APP_NAME;

        $this->render('client/products/index.php', [
            'pageTitle'      => $pageTitle,
            'activeCategory' => $activeCategory,
            'keyword'        => $keyword,
            'selectedCatId'  => $selectedCatId,
            'priceRange'     => $priceRange,
            'sort'           => $sort,
            'products'       => $result['items'],
            'totalItems'     => $result['totalItems'],
            'totalPages'     => $result['totalPages'],
            'currentPage'    => $result['currentPage'],
        ]);
    }

    /**
     * Hiển thị danh sách sản phẩm theo slug danh mục (/category/{slug})
     */
    public function category(string $slug): void
    {
        $category = $this->categoryModel->findBySlug($slug);
        if ($category === null) {
            $this->render404();
            return;
        }

        $this->index($category);
    }

    /**
     * Hiển thị chi tiết sản phẩm, biến thể, thông số, đánh giá và sản phẩm liên quan
     */
    public function detail(string $slug): void
    {
        $product = $this->productModel->findBySlug($slug);
        if ($product === null) {
            $this->render404();
            return;
        }

        $productId = (int) $product['id'];
        $images = $product['images'] ?? $this->productModel->parseImageList($product['image_list'] ?? null);
        $specsList = $this->productModel->parseTechnicalSpecs($product);

        $oldPrice = $product['old_price'] !== null ? (float) $product['old_price'] : null;
        $variants = $this->variantModel->getAvailableByProductId($productId, $oldPrice);

        $ramOptions = array_values(array_unique(array_column($variants, 'ram')));
        $storageOptions = array_values(array_unique(array_column($variants, 'storage')));
        $colorOptions = array_values(array_unique(array_column($variants, 'color')));

        $reviews = $this->reviewModel->getPublicByProductId($productId);

        $currentUser = $_SESSION['user'] ?? null;
        $userId = is_array($currentUser)
            ? (int) ($currentUser['id'] ?? $currentUser['user_id'] ?? 0)
            : 0;
        $isLoggedIn = $userId > 0;
        $userReview = $isLoggedIn ? $this->reviewModel->findByUserAndProduct($userId, $productId) : null;
        $canReview = $isLoggedIn && $userReview === null
            ? $this->reviewModel->canUserReview($userId, $productId)
            : false;

        $relatedProducts = $this->productModel->getRelated((int) $product['category_id'], $productId, 4);

        $activeCategory = [
            'id'   => (int) $product['category_id'],
            'name' => $product['category_name'],
            'slug' => $product['category_slug'],
        ];

        $this->render('client/products/detail.php', [
            'pageTitle'       => $product['name'] . ' | ' . APP_NAME,
            'activeCategory'  => $activeCategory,
            'product'         => $product,
            'images'          => $images,
            'specsList'       => $specsList,
            'variants'        => $variants,
            'ramOptions'      => $ramOptions,
            'storageOptions'  => $storageOptions,
            'colorOptions'    => $colorOptions,
            'reviews'         => $reviews,
            'isLoggedIn'      => $isLoggedIn,
            'userReview'      => $userReview,
            'canReview'       => $canReview,
            'relatedProducts' => $relatedProducts,
        ]);
    }
}