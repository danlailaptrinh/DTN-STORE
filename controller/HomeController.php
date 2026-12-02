<?php

require_once __DIR__ . '/BaseClientController.php';
require_once __DIR__ . '/../model/Product.php';

class HomeController extends BaseClientController
{
    private Product $productModel;

    public function __construct(PDO $pdo)
    {
        parent::__construct($pdo);
        $this->productModel = new Product($pdo);
    }

    /**
     * Hiển thị trang chủ Client với các nhóm sản phẩm từ database
     */
    public function index(): void
    {
        $this->render('client/home.php', [
            'pageTitle'           => APP_NAME . ' - Hệ thống bán lẻ điện thoại chính hãng',
            'featuredProducts'    => $this->productModel->getFeatured(8),
            'promoProducts'       => $this->productModel->getPromotional(8),
            'newestProducts'      => $this->productModel->getNewest(8),
            'bestSellingProducts' => $this->productModel->getBestSelling(8),
        ]);
    }
}
