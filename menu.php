
<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Customer';

$dashboardUrl = (($_SESSION['role'] ?? '') === 'admin')
    ? 'admin/dashboard.php'
    : 'dashboard.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $product_id = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
    $size = $_POST['size'] ?? '';

    if ($product_id && $product_id > 0 && in_array($size, ['S', 'M', 'L'], true)) {
        $stmt = $conn->prepare("
            SELECT id, product_name, stock, price_small,
                   price_medium, price_large
            FROM products
            WHERE id = ? AND is_available = 1
            LIMIT 1
        ");

        if (!$stmt) {
            die("Database error: " . $conn->error);
        }

        $stmt->bind_param("i", $product_id);
        $stmt->execute();

        $result = $stmt->get_result();
        $product = $result->fetch_assoc();
        $stmt->close();

        if ($product) {
            $stock = max(0, (int)$product['stock']);

            $priceColumn = [
                'S' => 'price_small',
                'M' => 'price_medium',
                'L' => 'price_large'
            ];

            $selectedPrice = $product[$priceColumn[$size]];

            if ($selectedPrice === null || !is_numeric($selectedPrice) || (float)$selectedPrice < 0) {
                $message = "This cup size is currently unavailable.";
                $messageType = 'error';
            } elseif ($stock <= 0) {
                $message = $product['product_name'] . " is currently out of stock.";
                $messageType = 'error';
            } else {
                $productCartQuantity = 0;

                foreach ($_SESSION['cart'] as $key => $quantity) {
                    if (preg_match('/^' . preg_quote((string)$product_id, '/') . '_[SML]$/', (string)$key)) {
                        $productCartQuantity += max(0, (int)$quantity);
                    }
                }

                if ($productCartQuantity >= $stock) {
                    $message = "You cannot add more " . $product['product_name'] . ". Only " . $stock . " available in stock.";
                    $messageType = 'error';
                } else {
                    $cartKey = $product_id . '_' . $size;
                    $_SESSION['cart'][$cartKey] = (int)($_SESSION['cart'][$cartKey] ?? 0) + 1;

                    $message = $product['product_name'] . " (" . $size . ") added to your cart!";
                    $messageType = 'success';
                }
            }
        } else {
            $message = "Product is unavailable.";
            $messageType = 'error';
        }
    } else {
        $message = "Please select a valid cup size.";
        $messageType = 'error';
    }
}

$stmt = $conn->prepare("
    SELECT *
    FROM products
    WHERE is_available = 1
    ORDER BY id ASC
");

if (!$stmt) {
    die("Product query failed: " . $conn->error);
}

$stmt->execute();
$products = $stmt->get_result();

$cartCount = array_sum(array_map('intval', $_SESSION['cart']));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bean & Brew | Coffee Menu</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --brown: #3b2419;
            --brown-light: #654331;
            --coffee: #8b5e43;
            --cream: #faf6ef;
            --gold: #c59a5b;
            --text: #35251d;
            --muted: #88786d;
            --white: #ffffff;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--cream);
            color: var(--text);
        }

        header {
            background: var(--brown);
            color: white;
            padding: 19px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
            box-shadow: 0 4px 20px rgba(0,0,0,0.12);
        }

        .brand {
            font-family: 'Playfair Display', serif;
            font-size: 26px;
            font-weight: 800;
            letter-spacing: 0.3px;
        }

        .brand span {
            color: var(--gold);
        }

        nav {
            display: flex;
            align-items: center;
            gap: 23px;
            flex-wrap: wrap;
        }

        nav a {
            color: #f5eee7;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: 0.2s;
        }

        nav a:hover {
            color: var(--gold);
        }

        .cart-link {
            background: var(--gold);
            color: var(--brown) !important;
            padding: 10px 16px;
            border-radius: 30px;
        }

        .cart-link:hover {
            background: #dfbd83;
        }

        .hero {
            min-height: 330px;
            padding: 65px 8%;
            display: flex;
            align-items: center;
            background:
                linear-gradient(90deg, rgba(35,20,13,0.92), rgba(35,20,13,0.55)),
                url('https://images.unsplash.com/photo-1442512595331-e89e73853f31?auto=format&fit=crop&w=1800&q=85');
            background-size: cover;
            background-position: center;
            color: white;
        }

        .hero-content {
            max-width: 650px;
        }

        .eyebrow {
            color: var(--gold);
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 3px;
            text-transform: uppercase;
            margin-bottom: 17px;
        }

        .hero h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(38px, 5vw, 58px);
            line-height: 1.15;
            margin-bottom: 17px;
        }

        .hero h1 span {
            color: #d7b47b;
        }

        .hero p {
            color: #eee1d5;
            line-height: 1.8;
            font-size: 15px;
            max-width: 510px;
        }

        .hero-button {
            display: inline-block;
            margin-top: 25px;
            background: var(--gold);
            color: var(--brown);
            text-decoration: none;
            padding: 13px 23px;
            border-radius: 7px;
            font-size: 13px;
            font-weight: 800;
            transition: 0.2s;
        }

        .hero-button:hover {
            background: #e0bd83;
            transform: translateY(-2px);
        }

        .container {
            max-width: 1450px;
            margin: auto;
            padding: 65px 7%;
        }

        .welcome-note {
            background: white;
            padding: 20px 25px;
            border-left: 4px solid var(--gold);
            border-radius: 10px;
            margin-bottom: 55px;
            box-shadow: 0 5px 20px rgba(59,36,25,0.04);
        }

        .welcome-note strong {
            color: var(--brown);
        }

        .welcome-note p {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        .section-heading {
            text-align: center;
            margin-bottom: 35px;
        }

        .section-heading .eyebrow {
            margin-bottom: 10px;
        }

        .section-heading h2 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(30px, 4vw, 40px);
            color: var(--brown);
            margin-bottom: 12px;
        }

        .section-heading p {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        .message {
            padding: 15px 18px;
            border-radius: 9px;
            margin-bottom: 25px;
            font-size: 14px;
            font-weight: 600;
        }

        .message.success {
            background: #e7f4e8;
            color: #276738;
            border: 1px solid #c7e5cb;
        }

        .message.error {
            background: #ffeded;
            color: #a52b2b;
            border: 1px solid #f2caca;
        }

        .products {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 28px;
        }

        .product-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            border: 1px solid #eee4d9;
            box-shadow: 0 8px 25px rgba(59,36,25,0.06);
            transition: transform 0.3s, box-shadow 0.3s;
        }

        .product-card:hover {
            transform: translateY(-7px);
            box-shadow: 0 16px 35px rgba(59,36,25,0.12);
        }

        .image-wrapper {
            height: 215px;
            background: #eadfd2;
            position: relative;
            overflow: hidden;
        }

        .product-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 0.4s;
        }

        .product-card:hover .product-image {
            transform: scale(1.06);
        }

        .product-image-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 65px;
            color: var(--coffee);
            background: linear-gradient(135deg, #f2e7d9, #dfc7ad);
        }

        .product-content {
            padding: 23px;
        }

        .product-name {
            font-family: 'Playfair Display', serif;
            font-size: 23px;
            color: var(--brown);
            margin-bottom: 9px;
        }

        .product-description {
            font-size: 13px;
            line-height: 1.7;
            color: var(--muted);
            margin-bottom: 17px;
            min-height: 42px;
        }

        .stock-badge {
            display: inline-block;
            padding: 7px 11px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.7px;
            margin-bottom: 17px;
        }

        .badge-available {
            background: #e8f5e9;
            color: #2e7d32;
        }

        .badge-low {
            background: #fff1dc;
            color: #a65a12;
        }

        .badge-out {
            background: #ffebee;
            color: #b71c1c;
        }

        .stock-info {
            font-size: 12px;
            font-weight: 600;
            margin-top: -10px;
            margin-bottom: 15px;
        }

        .stock-available {
            color: #43824b;
        }

        .stock-low {
            color: #bd721f;
        }

        .stock-out {
            color: #c62828;
        }

        .price-heading {
            font-size: 12px;
            color: var(--muted);
            font-weight: 700;
            margin-bottom: 8px;
        }

        .size-label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: var(--brown);
            margin-bottom: 8px;
        }

        .size-select {
            width: 100%;
            padding: 12px;
            border: 1px solid #e1d3c5;
            border-radius: 8px;
            background: #fcfaf7;
            color: var(--text);
            font-family: inherit;
            font-size: 13px;
            outline: none;
            margin-bottom: 13px;
        }

        .size-select:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(197,154,91,0.13);
        }

        .selected-price {
            font-size: 18px;
            font-weight: 800;
            color: var(--coffee);
            margin-bottom: 16px;
            min-height: 25px;
        }

        .add-button {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 8px;
            background: var(--brown);
            color: white;
            font-family: inherit;
            font-size: 13px;
            font-weight: 800;
            cursor: pointer;
            transition: 0.2s;
        }

        .add-button:hover {
            background: var(--coffee);
        }

        .add-button:disabled {
            background: #bdb5ae;
            cursor: not-allowed;
        }

        .empty {
            grid-column: 1 / -1;
            background: white;
            padding: 55px 25px;
            border-radius: 14px;
            text-align: center;
            border: 1px solid #eee4d9;
        }

        .empty .empty-icon {
            font-size: 45px;
            margin-bottom: 15px;
        }

        .empty h3 {
            font-family: 'Playfair Display', serif;
            font-size: 25px;
            margin-bottom: 10px;
            color: var(--brown);
        }

        .empty p {
            color: var(--muted);
            font-size: 14px;
        }

        .bottom-banner {
            margin-top: 65px;
            padding: 35px;
            border-radius: 14px;
            background: var(--brown);
            color: white;
            text-align: center;
        }

        .bottom-banner h3 {
            font-family: 'Playfair Display', serif;
            font-size: 27px;
            margin-bottom: 10px;
        }

        .bottom-banner p {
            color: #e0d1c3;
            font-size: 13px;
            line-height: 1.7;
        }

        footer {
            background: #29180f;
            color: #d9c9bb;
            text-align: center;
            padding: 25px 15px;
            font-size: 12px;
            line-height: 1.8;
        }

        @media(max-width: 700px) {
            header {
                padding: 18px 5%;
                flex-direction: column;
                align-items: flex-start;
            }

            nav {
                gap: 14px;
            }

            nav a {
                font-size: 12px;
            }

            .hero {
                min-height: 310px;
                padding: 50px 6%;
            }

            .container {
                padding: 40px 5%;
            }

            .products {
                grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
                gap: 18px;
            }

            .welcome-note {
                margin-bottom: 40px;
            }
        }

        @media(max-width: 420px) {
            .products {
                grid-template-columns: 1fr;
            }

            .brand {
                font-size: 23px;
            }

            nav {
                gap: 12px;
            }

            .bottom-banner {
                padding: 27px 18px;
            }
        }
    </style>
</head>

<body>

<header>
    <div class="brand">☕ Bean <span>&</span> Brew</div>

    <nav>
        <a href="<?php echo htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8'); ?>">Dashboard</a>
        <a href="menu.php">Coffee Menu</a>
        <a href="cart.php" class="cart-link">My Cart (<?php echo (int)$cartCount; ?>)</a>
        <a href="orders.php">My Orders</a>
        <a href="logout.php">Logout</a>
    </nav>
</header>

<section class="hero">
    <div class="hero-content">
        <div class="eyebrow">Welcome to Bean & Brew</div>
        <h1>Every Cup Has a <span>Story.</span></h1>
        <p>
            Discover your next favorite coffee. Freshly prepared,
            carefully crafted, and made to make your day better.
        </p>
        <a href="#coffee-menu" class="hero-button">Explore Our Menu</a>
    </div>
</section>

<main class="container">

    <div class="welcome-note">
        <p>
            Welcome back, <strong><?php echo htmlspecialchars($fullname, ENT_QUOTES, 'UTF-8'); ?>!</strong>
            We're happy to serve you. Choose your favorite drink and enjoy every sip.
        </p>
    </div>

    <section id="coffee-menu">

        <div class="section-heading">
            <div class="eyebrow">Made With Love</div>
            <h2>Our Coffee Collection</h2>
            <p>Find your perfect cup. Choose your size and add your favorite drink to your cart.</p>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message <?php echo htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <div class="products">

            <?php if ($products->num_rows > 0): ?>

                <?php while ($product = $products->fetch_assoc()): ?>

                    <?php
                        $smallPrice = $product['price_small'];
                        $mediumPrice = $product['price_medium'];
                        $largePrice = $product['price_large'];
                        $stock = max(0, (int)$product['stock']);
                        $description = $product['description'] ?? '';
                    ?>

                    <article class="product-card">

                        <div class="image-wrapper">

                            <?php if (!empty($product['image'])): ?>
                                <img
                                    src="<?php echo htmlspecialchars($product['image'], ENT_QUOTES, 'UTF-8'); ?>"
                                    alt="<?php echo htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                    class="product-image"
                                    loading="lazy"
                                >
                            <?php else: ?>
                                <div class="product-image-placeholder">☕</div>
                            <?php endif; ?>

                        </div>

                        <div class="product-content">

                            <h3 class="product-name">
                                <?php echo htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </h3>

                            <p class="product-description">
                                <?php echo !empty($description)
                                    ? htmlspecialchars($description, ENT_QUOTES, 'UTF-8')
                                    : 'Enjoy a freshly prepared drink from Bean & Brew.'; ?>
                            </p>

                            <?php if ($stock <= 0): ?>

                                <span class="stock-badge badge-out">OUT OF STOCK</span>
                                <p class="stock-info stock-out">Currently unavailable</p>

                            <?php elseif ($stock <= 10): ?>

                                <span class="stock-badge badge-low">LOW STOCK</span>
                                <p class="stock-info stock-low">
                                    Only <?php echo $stock; ?> left in stock
                                </p>

                            <?php else: ?>

                                <span class="stock-badge badge-available">AVAILABLE</span>
                                <p class="stock-info stock-available">
                                    <?php echo $stock; ?> cups available
                                </p>

                            <?php endif; ?>

                            <p class="price-heading">SELECT YOUR CUP SIZE</p>

                            <form method="POST" action="menu.php">

                                <input
                                    type="hidden"
                                    name="product_id"
                                    value="<?php echo (int)$product['id']; ?>"
                                >

                                <label class="size-label">Cup Size</label>

                                <select
                                    name="size"
                                    class="size-select"
                                    required
                                    onchange="updatePrice(this)"
                                    <?php echo $stock <= 0 ? 'disabled' : ''; ?>
                                >

                                    <option value="" data-price="">Choose your size</option>

                                    <?php if ($smallPrice !== null && is_numeric($smallPrice)): ?>
                                        <option
                                            value="S"
                                            data-price="<?php echo htmlspecialchars((string)$smallPrice, ENT_QUOTES, 'UTF-8'); ?>"
                                        >
                                            Small - ₱<?php echo number_format((float)$smallPrice, 2); ?>
                                        </option>
                                    <?php endif; ?>

                                    <?php if ($mediumPrice !== null && is_numeric($mediumPrice)): ?>
                                        <option
                                            value="M"
                                            data-price="<?php echo htmlspecialchars((string)$mediumPrice, ENT_QUOTES, 'UTF-8'); ?>"
                                        >
                                            Medium - ₱<?php echo number_format((float)$mediumPrice, 2); ?>
                                        </option>
                                    <?php endif; ?>

                                    <?php if ($largePrice !== null && is_numeric($largePrice)): ?>
                                        <option
                                            value="L"
                                            data-price="<?php echo htmlspecialchars((string)$largePrice, ENT_QUOTES, 'UTF-8'); ?>"
                                        >
                                            Large - ₱<?php echo number_format((float)$largePrice, 2); ?>
                                        </option>
                                    <?php endif; ?>

                                </select>

                                <p class="price-heading">YOUR SELECTED PRICE</p>

                                <div class="selected-price">Select size</div>

                                <button
                                    type="submit"
                                    class="add-button"
                                    <?php echo $stock <= 0 ? 'disabled' : ''; ?>
                                >
                                    <?php echo $stock <= 0 ? 'Out of Stock' : '+ Add to Cart'; ?>
                                </button>

                            </form>

                        </div>

                    </article>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="empty">
                    <div class="empty-icon">☕</div>
                    <h3>No Coffee Available</h3>
                    <p>Our coffee collection is currently empty. Please check back later.</p>
                </div>

            <?php endif; ?>

        </div>

    </section>

    <section class="bottom-banner">
        <h3>Your Perfect Coffee Awaits.</h3>
        <p>Thank you for choosing Bean & Brew. Fresh coffee, fresh beginnings.</p>
    </section>

</main>

<footer>
    <p>&copy; <?php echo date('Y'); ?> Bean & Brew Coffee Shop.</p>
    <p>Fresh coffee, fresh beginnings. ☕</p>
</footer>

<script>
function updatePrice(select) {
    const form = select.closest('form');
    const selectedOption = select.options[select.selectedIndex];
    const priceDisplay = form.querySelector('.selected-price');
    const price = selectedOption.dataset.price;

    if (price !== undefined && price !== '') {
        priceDisplay.textContent = '₱' + Number(price).toFixed(2);
    } else {
        priceDisplay.textContent = 'Select size';
    }
}
</script>

</body>
</html>

<?php
$stmt->close();
?>
