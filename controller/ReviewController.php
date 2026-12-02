<?php

use App\Helpers\SecurityHelper;
use App\Helpers\SessionHelper;

require_once __DIR__ . '/BaseClientController.php';
require_once __DIR__ . '/../model/Product.php';
require_once __DIR__ . '/../model/Review.php';

class ReviewController extends BaseClientController
{
    private Product $productModel;
    private Review $reviewModel;

    public function __construct(PDO $pdo)
    {
        parent::__construct($pdo);
        $this->productModel = new Product($pdo);
        $this->reviewModel  = new Review($pdo);
    }

    /**
     * Chuyển hướng về đúng khu vực #reviews của trang chi tiết sản phẩm
     */
    private function redirectToReviews(string $productSlug): void
    {
        header('Location: ' . SecurityHelper::url('/product/' . $productSlug) . '#reviews', true, 302);
        exit;
    }

    /**
     * Xử lý gửi bình luận & đánh giá sản phẩm (POST /product/{slug}/review)
     */
    public function store(string $slug): void
    {
        $product = $this->productModel->findBySlug($slug);
        if ($product === null) {
            $this->render404();
            return;
        }

        $productSlug = (string) $product['slug'];
        $productId = (int) $product['id'];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirectToReviews($productSlug);
        }

        if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            SessionHelper::setFlash('danger', 'Phiên làm việc không hợp lệ. Vui lòng thử lại.');
            $this->redirectToReviews($productSlug);
        }

        $currentUser = $_SESSION['user'] ?? null;
        $userId = is_array($currentUser)
            ? (int) ($currentUser['id'] ?? $currentUser['user_id'] ?? 0)
            : 0;

        if ($userId <= 0) {
            SessionHelper::setFlash('warning', 'Vui lòng đăng nhập để gửi đánh giá sản phẩm.');
            $this->redirectToReviews($productSlug);
        }

        if ($this->reviewModel->findByUserAndProduct($userId, $productId) !== null) {
            SessionHelper::setFlash('warning', 'Bạn đã gửi đánh giá cho sản phẩm này trước đó.');
            $this->redirectToReviews($productSlug);
        }

        $orderDetailId = $this->reviewModel->findDeliveredOrderDetailId($userId, $productId);
        if ($orderDetailId === null) {
            SessionHelper::setFlash(
                'danger',
                'Chỉ khách hàng đã đặt mua và nhận hàng thành công mới có thể đánh giá sản phẩm này.'
            );
            $this->redirectToReviews($productSlug);
        }

        $rating = isset($_POST['rating']) && ctype_digit((string) $_POST['rating'])
            ? (int) $_POST['rating']
            : 0;
        $comment = trim((string) ($_POST['comment'] ?? ''));
        $commentLen = mb_strlen($comment, 'UTF-8');

        if ($rating < 1 || $rating > 5) {
            SessionHelper::setFlash('danger', 'Vui lòng chọn số sao đánh giá hợp lệ (từ 1 đến 5 sao).');
            $this->redirectToReviews($productSlug);
        }

        if ($commentLen < 5 || $commentLen > 1000) {
            SessionHelper::setFlash('danger', 'Nội dung nhận xét phải từ 5 đến 1000 ký tự.');
            $this->redirectToReviews($productSlug);
        }

        try {
            $this->reviewModel->create($userId, $productId, $rating, $comment, $orderDetailId);
            SessionHelper::setFlash('success', 'Cảm ơn bạn đã gửi đánh giá sản phẩm!');
        } catch (PDOException $e) {
            SessionHelper::setFlash('danger', 'Không thể lưu đánh giá lúc này. Vui lòng thử lại sau.');
        }

        $this->redirectToReviews($productSlug);
    }
}
