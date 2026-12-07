
<?php

use App\Helpers\SessionHelper;
use App\Helpers\SecurityHelper;

class CartController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }
// Hiển thị giỏ hàng
public function index(): void
{
    // Kiểm tra đăng nhập
    if (!SessionHelper::isLoggedIn()) {
        header('Location: ' . SecurityHelper::url('/login'));
        exit;
    }

    // Nạp model Product
    require_once __DIR__ . '/../model/Product.php';

    $productModel = new Product($this->pdo);

    // Lấy giỏ hàng từ Session
    $cart = $_SESSION['cart'] ?? [];

    if (!is_array($cart)) {
        $cart = [];
    }

    // Lấy danh sách variant_id
    $variantIds = array_map('intval', array_keys($cart));

   // Khởi tạo Product model
require_once __DIR__ . '/../model/Product.php';

$productModel = new Product($this->pdo);

// Lấy thông tin sản phẩm từ database
$products = $productModel->getCartProducts($variantIds);

    $cartItems = [];
    $grandTotal = 0;

    foreach ($products as $product) {
        $variantId = (int) $product['variant_id'];

        // Lấy số lượng trong giỏ
        $quantity = (int) ($cart[$variantId]['quantity'] ?? 0);

        if ($quantity <= 0) {
            continue;
        }

        // Chọn giá bán
        $salePrice = (float) $product['sale_price'];
        $discountPrice = $product['discount_price'] !== null
            ? (float) $product['discount_price']
            : null;

        $unitPrice = (
            $discountPrice !== null
            && $discountPrice > 0
            && $discountPrice < $salePrice
        ) ? $discountPrice : $salePrice;

        // Tính thành tiền
        $subtotal = $unitPrice * $quantity;

        // Thêm vào danh sách giỏ hàng
        $cartItems[] = [
            'variant_id' => $variantId,
            'product_name' => $product['product_name'],
            'product_slug' => $product['product_slug'],
            'primary_image' => $product['primary_image'],
            'category_name' => $product['category_name'],
            'ram' => $product['ram'],
            'storage' => $product['storage'],
            'color' => $product['color'],
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'subtotal' => $subtotal,
            'stock_quantity' => (int) $product['stock_quantity']
        ];

        $grandTotal += $subtotal;
    }

    // Lấy danh mục cho header
    $navCategories = $productModel->getNavCategories();

    // Hiển thị giao diện
    require APP_PATH . '/client/layout/header.php';
    require APP_PATH . '/client/cart/index.php';
    require APP_PATH . '/client/layout/footer.php';
}


// Xóa sản phẩm khỏi giỏ hàng
public function remove(): void
{
    // Kiểm tra đăng nhập
    if (!SessionHelper::isLoggedIn()) {
        header('Location: ' . SecurityHelper::url('/login'));
        exit;
    }

    // Chỉ cho phép gửi dữ liệu bằng POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        return;
    }

    // Kiểm tra CSRF Token
    if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        SessionHelper::setFlash('error', 'Yêu cầu không hợp lệ.');
        header('Location: ' . SecurityHelper::url('/cart'));
        exit;
    }

    // Lấy variant_id
    $variantId = filter_var(
        $_POST['variant_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$variantId || $variantId < 1) {
        SessionHelper::setFlash('error', 'Sản phẩm không hợp lệ.');
        header('Location: ' . SecurityHelper::url('/cart'));
        exit;
    }

    // Kiểm tra sản phẩm có trong giỏ hàng không
    if (!isset($_SESSION['cart'][$variantId])) {
        SessionHelper::setFlash('error', 'Sản phẩm không có trong giỏ hàng.');
        header('Location: ' . SecurityHelper::url('/cart'));
        exit;
    }

    // Xóa sản phẩm khỏi Session
    unset($_SESSION['cart'][$variantId]);

    SessionHelper::setFlash('success', 'Đã xóa sản phẩm khỏi giỏ hàng.');

    header('Location: ' . SecurityHelper::url('/cart'));
    exit;
}


// Cập nhật số lượng sản phẩm trong giỏ hàng
public function update(): void
{
    // Kiểm tra đăng nhập
    if (!SessionHelper::isLoggedIn()) {
        header('Location: ' . SecurityHelper::url('/login'));
        exit;
    }

    // Chỉ cho phép POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        return;
    }

    // Kiểm tra CSRF Token
    if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        SessionHelper::setFlash('error', 'Yêu cầu không hợp lệ.');
        header('Location: ' . SecurityHelper::url('/cart'));
        exit;
    }

    // Kiểm tra dữ liệu giỏ hàng
    if (
        !isset($_SESSION['cart'])
        || !is_array($_SESSION['cart'])
        || !isset($_POST['quantities'])
        || !is_array($_POST['quantities'])
    ) {
        SessionHelper::setFlash('error', 'Dữ liệu giỏ hàng không hợp lệ.');
        header('Location: ' . SecurityHelper::url('/cart'));
        exit;
    }

    $quantities = $_POST['quantities'];

    // Kiểm tra tất cả số lượng trước khi cập nhật
    foreach ($_SESSION['cart'] as $variantId => $item) {
        if (!isset($quantities[$variantId])) {
            continue;
        }

        $quantity = filter_var(
            $quantities[$variantId],
            FILTER_VALIDATE_INT
        );

        if ($quantity === false || $quantity < 1 || $quantity > 99) {
            SessionHelper::setFlash('error', 'Số lượng sản phẩm không hợp lệ.');
            header('Location: ' . SecurityHelper::url('/cart'));
            exit;
        }

      
    }

    // Cập nhật số lượng vào Session
    foreach ($_SESSION['cart'] as $variantId => &$item) {
        if (isset($quantities[$variantId])) {
            $item['quantity'] = (int) $quantities[$variantId];
        }
    }
    unset($item);

    SessionHelper::setFlash('success', 'Cập nhật giỏ hàng thành công.');

    header('Location: ' . SecurityHelper::url('/cart'));
    exit;
}

    // Thêm sản phẩm vào giỏ hàng
    public function add(): void
    {
        // Kiểm tra đăng nhập
        if (!SessionHelper::isLoggedIn()) {
            header('Location: ' . SecurityHelper::url('/login'));
            exit;
        }

        // Chỉ cho phép gửi dữ liệu bằng POST
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            return;
        }

        // Kiểm tra CSRF Token
        if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
            SessionHelper::setFlash('error', 'Yêu cầu không hợp lệ.');
            header('Location: ' . SecurityHelper::url('/cart'));
            exit;
        }

        // Lấy dữ liệu từ form
        $variantId = filter_var(
            $_POST['variant_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $quantity = filter_var(
            $_POST['quantity'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$variantId || !$quantity || $quantity < 1 || $quantity > 99) {
            SessionHelper::setFlash('error', 'Thông tin sản phẩm không hợp lệ.');
            header('Location: ' . SecurityHelper::url('/cart'));
            exit;
        }

        // Kiểm tra biến thể và số lượng tồn kho trong database
        $sql = "SELECT variant_id, stock_quantity
                FROM product_variants
                WHERE variant_id = :variant_id
                AND is_on_sale = 1
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'variant_id' => $variantId
        ]);

        $variant = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$variant) {
            SessionHelper::setFlash('error', 'Sản phẩm không tồn tại hoặc đã ngừng kinh doanh.');
            header('Location: ' . SecurityHelper::url('/cart'));
            exit;
        }

        $stock = (int) $variant['stock_quantity'];

        if ($stock <= 0) {
            SessionHelper::setFlash('error', 'Sản phẩm đã hết hàng.');
            header('Location: ' . SecurityHelper::url('/cart'));
            exit;
        }

        // Khởi tạo giỏ hàng nếu chưa có
        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }

        // Lấy số lượng hiện tại của biến thể trong giỏ
        $currentQuantity = (int) (
            $_SESSION['cart'][$variantId]['quantity'] ?? 0
        );

        $newQuantity = $currentQuantity + $quantity;

        // Kiểm tra tổng số lượng không vượt quá tồn kho
        if ($newQuantity > $stock) {
            SessionHelper::setFlash(
                'error',
                'Số lượng sản phẩm trong giỏ vượt quá số lượng tồn kho.'
            );

            header('Location: ' . SecurityHelper::url('/cart'));
            exit;
        }

        // Lưu sản phẩm vào Session
        $_SESSION['cart'][$variantId] = [
            'variant_id' => $variantId,
            'quantity' => $newQuantity
        ];

        SessionHelper::setFlash('success', 'Đã thêm sản phẩm vào giỏ hàng.');

        header('Location: ' . SecurityHelper::url('/'));
        exit;
    }
    // Hiển thị trang xác nhận đặt hàng
public function checkout(): void
{
    // Kiểm tra đăng nhập
    if (!SessionHelper::isLoggedIn()) {
        header('Location: ' . SecurityHelper::url('/login'));
        exit;
    }

    // Nạp model Product
    require_once __DIR__ . '/../model/Product.php';

    $productModel = new Product($this->pdo);

    // Lấy giỏ hàng từ Session
    $cart = $_SESSION['cart'] ?? [];

    if (!is_array($cart) || empty($cart)) {
        SessionHelper::setFlash('error', 'Giỏ hàng của bạn đang trống.');
        header('Location: ' . SecurityHelper::url('/cart'));
        exit;
    }

    // Lấy danh sách variant_id
    $variantIds = array_map('intval', array_keys($cart));

    // Lấy thông tin sản phẩm từ database
    $products = $productModel->getCartProducts($variantIds);

    $items = [];
    $totalAmount = 0;

    foreach ($products as $product) {
        $variantId = (int) $product['variant_id'];

        $quantity = (int) ($cart[$variantId]['quantity'] ?? 0);

        if ($quantity < 1) {
            continue;
        }

        // Xác định giá bán thực tế
        $salePrice = (float) $product['sale_price'];

        $discountPrice = $product['discount_price'] !== null
            ? (float) $product['discount_price']
            : null;

        $unitPrice = (
            $discountPrice !== null
            && $discountPrice > 0
            && $discountPrice < $salePrice
        ) ? $discountPrice : $salePrice;

        // Tính thành tiền
        $subtotal = $unitPrice * $quantity;

        $items[] = [
            'variant_id' => $variantId,
            'product_name' => $product['product_name'],
            'primary_image' => $product['primary_image'],
            'category_name' => $product['category_name'],
            'ram' => $product['ram'] . 'GB',
            'storage' => $product['storage'] . 'GB',
            'color' => $product['color'],
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'subtotal' => $subtotal
        ];

        $totalAmount += $subtotal;
    }

    // Kiểm tra sản phẩm hợp lệ
    if (empty($items)) {
        SessionHelper::setFlash('error', 'Không có sản phẩm hợp lệ trong giỏ hàng.');
        header('Location: ' . SecurityHelper::url('/cart'));
        exit;
    }

    // Lấy thông tin người dùng
   $user = SessionHelper::getUser();
$userId = (int) ($user['user_id'] ?? 0);
    $sql = "SELECT full_name, phone, address
            FROM users
            WHERE user_id = :user_id
            LIMIT 1";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute(['user_id' => $userId]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Lấy danh mục cho header
    $navCategories = $productModel->getNavCategories();

    // Hiển thị giao diện Checkout
    require APP_PATH . '/client/layout/header.php';
    require APP_PATH . '/client/orders/checkout.php';
    require APP_PATH . '/client/layout/footer.php';
}
// Xử lý đặt hàng
public function placeOrder(): void
{
    // Kiểm tra đăng nhập
    if (!SessionHelper::isLoggedIn()) {
        header('Location: ' . SecurityHelper::url('/login'));
        exit;
    }

    // Chỉ chấp nhận POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Phương thức không hợp lệ');
    }

    // Kiểm tra CSRF
    if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('CSRF không hợp lệ');
    }

    // Kiểm tra giỏ hàng
    $cart = $_SESSION['cart'] ?? [];

    if (empty($cart) || !is_array($cart)) {
        SessionHelper::setFlash('error', 'Giỏ hàng đang trống');
        header('Location: ' . SecurityHelper::url('/cart'));
        exit;
    }
    // Lấy thông tin người đặt hàng
$user = SessionHelper::getUser();
$userId = (int) ($user['user_id'] ?? 0);

// Lấy dữ liệu từ form
$receiverName = trim($_POST['receiver_name'] ?? '');
$receiverPhone = trim($_POST['receiver_phone'] ?? '');
$shippingAddress = trim($_POST['shipping_address'] ?? '');
$note = trim($_POST['note'] ?? '');
$paymentMethod = $_POST['payment_method'] ?? '';

// Kiểm tra thông tin bắt buộc
if (
    $receiverName === '' ||
    $receiverPhone === '' ||
    $shippingAddress === ''
) {
    SessionHelper::setFlash('error', 'Vui lòng nhập đầy đủ thông tin nhận hàng');
    header('Location: ' . SecurityHelper::url('/checkout'));
    exit;
}

// Kiểm tra phương thức thanh toán
if (!in_array($paymentMethod, ['cod', 'qr_simulation'], true)) {
    SessionHelper::setFlash('error', 'Phương thức thanh toán không hợp lệ');
    header('Location: ' . SecurityHelper::url('/checkout'));
    exit;
}
// Lấy danh sách sản phẩm từ database
require_once __DIR__ . '/../model/Product.php';

$productModel = new Product($this->pdo);

$variantIds = array_map('intval', array_keys($cart));
$products = $productModel->getCartProducts($variantIds);

if (empty($products) || count($products) !== count($cart)) {
    SessionHelper::setFlash('error', 'Một số sản phẩm không còn khả dụng');
    header('Location: ' . SecurityHelper::url('/cart'));
    exit;
}

// Tính tổng tiền đơn hàng
$totalAmount = 0;

foreach ($products as &$product) {
    $variantId = (int) $product['variant_id'];
    $quantity = (int) ($cart[$variantId]['quantity'] ?? 0);

    if ($quantity < 1 || $quantity > 99) {
        SessionHelper::setFlash('error', 'Số lượng sản phẩm không hợp lệ');
        header('Location: ' . SecurityHelper::url('/cart'));
        exit;
    }

    $unitPrice = (float) (
        $product['discount_price'] > 0
            ? $product['discount_price']
            : $product['sale_price']
    );

    $product['quantity'] = $quantity;
    $product['unit_price'] = $unitPrice;
    $product['subtotal'] = $unitPrice * $quantity;

    $totalAmount += $product['subtotal'];
}
unset($product);
// Kiểm tra ID người dùng
if ($userId <= 0) {
    SessionHelper::setFlash('error', 'Thông tin tài khoản không hợp lệ');
    header('Location: ' . SecurityHelper::url('/login'));
    exit;
}

// Tạo mã đơn hàng
$orderCode = 'DTD' . date('YmdHis') . strtoupper(bin2hex(random_bytes(3)));

// Bắt đầu giao dịch
// Bắt đầu giao dịch
try {
    $this->pdo->beginTransaction();

// Lưu thông tin đơn hàng
$sql = "INSERT INTO orders (
            user_id,
            order_code,
            recipient_name,
            recipient_phone,
            shipping_address,
            total_amount,
            status,
            note
        ) VALUES (
            :user_id,
            :order_code,
            :recipient_name,
            :recipient_phone,
            :shipping_address,
            :total_amount,
            :status,
            :note
        )";

$stmt = $this->pdo->prepare($sql);

$stmt->execute([
    ':user_id' => $userId,
    ':order_code' => $orderCode,
    ':recipient_name' => $receiverName,
    ':recipient_phone' => $receiverPhone,
    ':shipping_address' => $shippingAddress,
    ':total_amount' => $totalAmount,
    ':status' => 'cho_xac_nhan',
    ':note' => $note
]);

// Lấy ID đơn hàng vừa tạo
$orderId = (int) $this->pdo->lastInsertId();
// Lưu chi tiết từng sản phẩm trong đơn hàng
$sqlDetail = "INSERT INTO order_details (
                order_id,
                variant_id,
                product_name,
                configuration,
                unit_price,
                quantity,
                category_name,
                product_image
            ) VALUES (
                :order_id,
                :variant_id,
                :product_name,
                :configuration,
                :unit_price,
                :quantity,
                :category_name,
                :product_image
            )";

$stmtDetail = $this->pdo->prepare($sqlDetail);

foreach ($products as $product) {
    $configuration = trim(
        ($product['ram'] ?? '') . ' ' .
        ($product['storage'] ?? '') . ' ' .
        ($product['color'] ?? '')
    );

    $stmtDetail->execute([
        ':order_id' => $orderId,
        ':variant_id' => $product['variant_id'],
        ':product_name' => $product['product_name'],
        ':configuration' => $configuration,
        ':unit_price' => $product['unit_price'],
        ':quantity' => $product['quantity'],
        ':category_name' => $product['category_name'],
        ':product_image' => $product['primary_image']
    ]);
}
// Tạo nội dung thanh toán
$qrContent = 'DTD ' . $orderCode;

// Lưu thông tin thanh toán
$sqlPayment = "INSERT INTO payments (
                    order_id,
                    method,
                    amount,
                    status,
                    qr_content,
                    is_simulated
                ) VALUES (
                    :order_id,
                    :method,
                    :amount,
                    :status,
                    :qr_content,
                    :is_simulated
                )";

$stmtPayment = $this->pdo->prepare($sqlPayment);

$stmtPayment->execute([
    ':order_id' => $orderId,
    ':method' => $paymentMethod,
    ':amount' => $totalAmount,
    ':status' => 'cho_thanh_toan',
    ':qr_content' => $paymentMethod === 'qr_simulation' ? $qrContent : null,
    ':is_simulated' => $paymentMethod === 'qr_simulation' ? 1 : 0
]);
// Hoàn tất giao dịch
$this->pdo->commit();

// Xóa giỏ hàng sau khi đặt hàng thành công
unset($_SESSION['cart']);

// Thông báo thành công
SessionHelper::setFlash('success', 'Đặt hàng thành công!');

// Chuyển đến trang kết quả
header('Location: ' . SecurityHelper::url('/orders/' . $orderId . '/success'));
exit;

} catch (\Throwable $e) {

    if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
    }

    error_log($e->getMessage());

    SessionHelper::setFlash('error', 'Đặt hàng thất bại. Vui lòng thử lại.');

    header('Location: ' . SecurityHelper::url('/checkout'));
    exit;
}
}

// Hiển thị trang đặt hàng thành công
public function success(int $orderId): void
{
    // Kiểm tra đăng nhập
    if (!SessionHelper::isLoggedIn()) {
        header('Location: ' . SecurityHelper::url('/login'));
        exit;
    }

    // Lấy thông tin người dùng
    $user = SessionHelper::getUser();
    $userId = (int) ($user['user_id'] ?? 0);

    // Lấy thông tin đơn hàng và thanh toán
    $sql = "SELECT
                o.order_id AS id,
                o.order_code,
                o.recipient_name AS receiver_name,
                o.recipient_phone AS receiver_phone,
                o.total_amount,
                o.status,
                p.method AS payment_method,
                p.status AS payment_status
            FROM orders o
            LEFT JOIN payments p ON p.order_id = o.order_id
            WHERE o.order_id = :order_id
              AND o.user_id = :user_id
            LIMIT 1";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([
        ':order_id' => $orderId,
        ':user_id' => $userId
    ]);

    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    // Kiểm tra đơn hàng
    if (!$order) {
        http_response_code(404);
        require APP_PATH . '/errors/404.php';
        return;
    }

    // Lấy danh mục cho header
    require_once __DIR__ . '/../model/Product.php';
    $productModel = new Product($this->pdo);
    $navCategories = $productModel->getNavCategories();

    // Hiển thị trang thành công
    require APP_PATH . '/client/layout/header.php';
    require APP_PATH . '/client/orders/success.php';
    require APP_PATH . '/client/layout/footer.php';
}
// Hiển thị chi tiết đơn hàng
public function detail(int $orderId): void
{
    // Kiểm tra đăng nhập
    if (!SessionHelper::isLoggedIn()) {
        header('Location: ' . SecurityHelper::url('/login'));
        exit;
    }

    // Lấy thông tin người dùng
    $user = SessionHelper::getUser();
    $userId = (int) ($user['user_id'] ?? 0);

    // Nạp Order model
    require_once __DIR__ . '/../model/Order.php';

    $orderModel = new Order($this->pdo);

    // Lấy chi tiết đơn hàng
    $order = $orderModel->getOrderDetail($orderId, $userId);
    $details = $order['details'] ?? [];

    if (!$order) {
        http_response_code(404);
        require APP_PATH . '/errors/404.php';
        return;
    }

    // Lấy danh mục cho header
    require_once __DIR__ . '/../model/Product.php';

    $productModel = new Product($this->pdo);
    $navCategories = $productModel->getNavCategories();

    // Hiển thị giao diện
    require APP_PATH . '/client/layout/header.php';
    require APP_PATH . '/client/orders/detail.php';
    require APP_PATH . '/client/layout/footer.php';
}
// Hủy đơn hàng
public function cancel(int $orderId): void
{
    // Kiểm tra đăng nhập
    if (!SessionHelper::isLoggedIn()) {
        header('Location: ' . SecurityHelper::url('/login'));
        exit;
    }

    // Chỉ chấp nhận POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Phương thức không hợp lệ');
    }

    // Kiểm tra CSRF
    if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('CSRF không hợp lệ');
    }

    // Lấy thông tin người dùng
    $user = SessionHelper::getUser();
    $userId = (int) ($user['user_id'] ?? 0);

    // Nạp Order model
    require_once __DIR__ . '/../model/Order.php';

    $orderModel = new Order($this->pdo);

    // Thực hiện hủy đơn
    $cancelled = $orderModel->cancelOrder($orderId, $userId);

    if (!$cancelled) {
        http_response_code(400);
        exit('Không thể hủy đơn hàng này');
    }

    // Quay lại trang chi tiết đơn hàng
    header('Location: ' . SecurityHelper::url('/orders/' . $orderId));
    exit;
}
// Hiển thị trang thanh toán QR
public function qrPayment(int $orderId): void
{
    // Kiểm tra đăng nhập
    if (!SessionHelper::isLoggedIn()) {
        header('Location: ' . SecurityHelper::url('/login'));
        exit;
    }

    // Lấy thông tin người dùng
    $user = SessionHelper::getUser();
    $userId = (int) ($user['user_id'] ?? 0);

    // Lấy thông tin đơn hàng và thanh toán
    $sql = "SELECT
                o.order_id AS id,
                o.order_code,
                o.total_amount,
                o.status,
                p.method AS payment_method,
                p.status AS payment_status,
                p.amount AS payment_amount,
                p.qr_content AS transfer_content,
                p.paid_at AS payment_confirmed_at
            FROM orders o
            INNER JOIN payments p ON p.order_id = o.order_id
            WHERE o.order_id = :order_id
              AND o.user_id = :user_id
            LIMIT 1";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([
        ':order_id' => $orderId,
        ':user_id' => $userId
    ]);

    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    // Không tìm thấy đơn hàng hoặc không phải thanh toán QR
    if (!$order || $order['payment_method'] !== 'qr_simulation') {
        http_response_code(404);
        exit('Không tìm thấy đơn hàng thanh toán QR.');
    }

    // Lấy danh mục hiển thị trên thanh điều hướng
    require_once __DIR__ . '/../model/Product.php';

    $productModel = new Product($this->pdo);
    $navCategories = $productModel->getNavCategories();

    // Hiển thị giao diện
    require APP_PATH . '/client/layout/header.php';
    require APP_PATH . '/client/orders/qr_payment.php';
    require APP_PATH . '/client/layout/footer.php';
}
// Xác nhận thanh toán QR mô phỏng
public function confirmQrPayment(int $orderId): void
{
    // Kiểm tra đăng nhập
    if (!SessionHelper::isLoggedIn()) {
        header('Location: ' . SecurityHelper::url('/login'));
        exit;
    }

    // Chỉ chấp nhận POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Phương thức không hợp lệ');
    }

    // Kiểm tra CSRF
    if (!SecurityHelper::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('CSRF không hợp lệ');
    }

    // Lấy thông tin người dùng
    $user = SessionHelper::getUser();
    $userId = (int) ($user['user_id'] ?? 0);

    // Chỉ xác nhận đơn hàng QR của chính người dùng
    // và đang ở trạng thái chờ thanh toán
    $sql = "UPDATE payments p
            INNER JOIN orders o ON o.order_id = p.order_id
            SET
                p.status = 'paid',
                p.is_simulated = 1,
                p.paid_at = NOW(),
                p.note = 'Thanh toán QR mô phỏng'
            WHERE o.order_id = :order_id
              AND o.user_id = :user_id
              AND o.status = 'cho_xac_nhan'
              AND p.method = 'qr_simulation'
              AND p.status = 'cho_thanh_toan'";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute([
        ':order_id' => $orderId,
        ':user_id' => $userId
    ]);

    // Quay lại trang QR
    header('Location: ' . SecurityHelper::url('/orders/' . $orderId . '/qr'));
    exit;
}

}
