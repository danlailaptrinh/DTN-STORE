<?php

class HomeController
{
    private Product $productModel;

    public function __construct(PDO $pdo)
    {
        require_once __DIR__ . '/../model/Product.php';
        $this->productModel = new Product($pdo);
    }

    public function index(): void
    {
        $navCategories       = $this->productModel->getNavCategories();
        $featuredProducts    = $this->productModel->getFeaturedProducts(8);
        $promoProducts       = $this->productModel->getPromoProducts(8);
        $newestProducts      = $this->productModel->getNewestProducts(8);
        $bestSellingProducts = $this->productModel->getBestSellingProducts(8);

        $pageTitle = APP_NAME . ' - Hệ thống bán lẻ điện thoại chính hãng';

        require APP_PATH . '/client/layout/header.php';
        require APP_PATH . '/client/home.php';
        require APP_PATH . '/client/layout/footer.php';
    }
}
