<?php

use App\Helpers\SecurityHelper;

require_once __DIR__ . '/../model/Category.php';

class BaseClientController
{
    protected PDO $pdo;
    protected Category $categoryModel;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->categoryModel = new Category($pdo);
    }

    /**
     * Lấy danh mục đang hiển thị cho thanh điều hướng Client
     */
    protected function getNavCategories(): array
    {
        return $this->categoryModel->getVisible();
    }

    /**
     * Render giao diện Client kèm layout header/footer
     */
    protected function render(string $viewRelativePath, array $data = []): void
    {
        if (!array_key_exists('navCategories', $data)) {
            $data['navCategories'] = $this->getNavCategories();
        }

        extract($data, EXTR_SKIP);

        require APP_PATH . '/client/layout/header.php';
        require APP_PATH . '/' . ltrim($viewRelativePath, '/');
        require APP_PATH . '/client/layout/footer.php';
    }

    /**
     * Hiển thị trang lỗi 404
     */
    protected function render404(): void
    {
        http_response_code(404);
        require APP_PATH . '/errors/404.php';
    }

    /**
     * Chuyển hướng theo Router MVC chính thức
     */
    protected function redirect(string $route): void
    {
        header('Location: ' . SecurityHelper::url($route), true, 302);
        exit;
    }
}
