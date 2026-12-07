
<?php
session_start();
require_once '../db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../menu.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Administrator';

if (isset($_POST['add_product'])) {
    $product_name = trim($_POST['product_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $image = trim($_POST['image'] ?? '');
    $stock = max(0, (int)($_POST['stock'] ?? 0));
    $is_available = isset($_POST['is_available']) ? 1 : 0;

    if ($product_name !== '' && $price > 0) {
        $stmt = $conn->prepare("
            INSERT INTO products
            (product_name, description, price, image, is_available, stock)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param("ssdsii", $product_name, $description, $price, $image, $is_available, $stock);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: manage_products.php?success=added");
    exit();
}

if (isset($_POST['update_product'])) {
    $id = (int)($_POST['id'] ?? 0);
    $product_name = trim($_POST['product_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $image = trim($_POST['image'] ?? '');
    $stock = max(0, (int)($_POST['stock'] ?? 0));
    $is_available = isset($_POST['is_available']) ? 1 : 0;

    if ($id > 0 && $product_name !== '' && $price > 0) {
        $stmt = $conn->prepare("
            UPDATE products
            SET product_name = ?,
                description = ?,
                price = ?,
                image = ?,
                is_available = ?,
                stock = ?
            WHERE id = ?
        ");

        $stmt->bind_param("ssdsiii", $product_name, $description, $price, $image, $is_available, $stock, $id);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: manage_products.php?success=updated");
    exit();
}

if (isset($_POST['set_stock'])) {
    $id = (int)($_POST['id'] ?? 0);
    $stock = filter_input(INPUT_POST, 'new_stock', FILTER_VALIDATE_INT);

    if ($id > 0 && $stock !== false && $stock !== null && $stock >= 0) {
        $stmt = $conn->prepare("UPDATE products SET stock = ? WHERE id = ?");
        $stmt->bind_param("ii", $stock, $id);
        $stmt->execute();
        $stmt->close();

        header("Location: manage_products.php?success=stock_set");
    } else {
        header("Location: manage_products.php?error=invalid_stock");
    }

    exit();
}

if (isset($_POST['stock_action'])) {
    $id = (int)($_POST['id'] ?? 0);
    $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
    $action = $_POST['stock_action'];

    if ($id > 0 && $quantity !== false && $quantity !== null && $quantity > 0) {
        if ($action === 'add_stock') {
            $stmt = $conn->prepare("
                UPDATE products
                SET stock = stock + ?
                WHERE id = ?
            ");

            $stmt->bind_param("ii", $quantity, $id);
            $stmt->execute();
            $stmt->close();

            header("Location: manage_products.php?success=stock_added");
            exit();
        }

        if ($action === 'reduce_stock') {
            $stmt = $conn->prepare("
                UPDATE products
                SET stock = stock - ?
                WHERE id = ? AND stock >= ?
            ");

            $stmt->bind_param("iii", $quantity, $id, $quantity);
            $stmt->execute();

            $updated = $stmt->affected_rows;
            $stmt->close();

            if ($updated > 0) {
                header("Location: manage_products.php?success=stock_reduced");
            } else {
                header("Location: manage_products.php?error=insufficient_stock");
            }

            exit();
        }
    }

    header("Location: manage_products.php?error=invalid_quantity");
    exit();
}

if (isset($_POST['delete_product'])) {
    $id = (int)($_POST['id'] ?? 0);

    if ($id > 0) {
        $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: manage_products.php?success=deleted");
    exit();
}

$edit_product = null;

if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];

    $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $edit_product = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$search = trim($_GET['search'] ?? '');

$stmt = $conn->prepare("
    SELECT *
    FROM products
    WHERE product_name LIKE ?
    ORDER BY id DESC
");

$searchTerm = "%$search%";
$stmt->bind_param("s", $searchTerm);
$stmt->execute();
$products = $stmt->get_result();

$totalProducts = $conn->query("SELECT COUNT(*) AS total FROM products")->fetch_assoc()['total'];

$availableProducts = $conn->query("
    SELECT COUNT(*) AS total FROM products WHERE is_available = 1
")->fetch_assoc()['total'];

$unavailableProducts = $conn->query("
    SELECT COUNT(*) AS total FROM products WHERE is_available = 0
")->fetch_assoc()['total'];

$lowStockProducts = $conn->query("
    SELECT COUNT(*) AS total FROM products WHERE stock > 0 AND stock <= 10
")->fetch_assoc()['total'];

$outOfStockProducts = $conn->query("
    SELECT COUNT(*) AS total FROM products WHERE stock <= 0
")->fetch_assoc()['total'];

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function stockStatus($stock) {
    if ((int)$stock <= 0) {
        return '<span class="status unavailable">Out of Stock</span>';
    }

    if ((int)$stock <= 10) {
        return '<span class="status low-stock">Low Stock</span>';
    }

    return '<span class="status available">In Stock</span>';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bean & Brew | Manage Products</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Segoe UI', sans-serif;
    background: #fffaf3;
    color: #4e342e;
}

header {
    background: #4e342e;
    color: white;
    padding: 20px 8%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

header a {
    color: white;
    text-decoration: none;
}

.layout {
    display: flex;
    min-height: calc(100vh - 70px);
}

.sidebar {
    width: 240px;
    min-width: 240px;
    background: #5d4037;
    padding: 30px 15px;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 10px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #8d6e63;
}

.main {
    flex: 1;
    padding: 35px;
    min-width: 0;
}

.welcome {
    margin-bottom: 30px;
}

.welcome h1 {
    margin-bottom: 8px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card,
.form-container,
.table-container {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.07);
}

.stat-card {
    padding: 22px;
}

.stat-card h3 {
    color: #795548;
    font-size: 15px;
    margin-bottom: 12px;
}

.stat-card p {
    font-size: 27px;
    font-weight: bold;
}

.form-container,
.table-container {
    margin-bottom: 30px;
}

.form-container h2,
.table-container h2 {
    margin-bottom: 20px;
    font-size: 21px;
}

.product-form {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group label {
    font-weight: 600;
    font-size: 14px;
}

.form-group input,
.form-group textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #ddd0c3;
    border-radius: 8px;
    font-family: inherit;
}

.form-group textarea {
    resize: vertical;
    min-height: 90px;
}

.full-width {
    grid-column: 1 / -1;
}

.availability {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 5px;
}

.availability input {
    width: auto;
}

.btn {
    display: inline-block;
    padding: 11px 17px;
    border: none;
    border-radius: 8px;
    background: #795548;
    color: white;
    font-weight: bold;
    cursor: pointer;
    text-decoration: none;
    text-align: center;
}

.btn:hover {
    background: #4e342e;
}

.btn-cancel {
    background: #999;
}

.search-form {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.search-form input {
    flex: 1;
    min-width: 0;
    padding: 12px;
    border: 1px solid #ddd0c3;
    border-radius: 8px;
}

.table-container {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1350px;
}

th, td {
    padding: 14px;
    text-align: left;
    border-bottom: 1px solid #eee;
    vertical-align: middle;
}

th {
    background: #f5eee7;
    color: #4e342e;
}

tr:hover td {
    background: #fffaf3;
}

.status {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    white-space: nowrap;
}

.available {
    background: #d1fae5;
    color: #065f46;
}

.unavailable {
    background: #fee2e2;
    color: #991b1b;
}

.low-stock {
    background: #fff3cd;
    color: #856404;
}

.edit-btn {
    color: #795548;
    text-decoration: none;
    font-weight: bold;
    margin-right: 8px;
}

.delete-btn {
    background: #c0392b;
    color: white;
    border: none;
    padding: 7px 11px;
    border-radius: 6px;
    cursor: pointer;
}

.alert {
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
    background: #d1fae5;
    color: #065f46;
}

.error-alert {
    background: #fee2e2;
    color: #991b1b;
}

.stock-form {
    display: flex;
    gap: 6px;
    align-items: center;
    margin-bottom: 7px;
}

.stock-form input {
    width: 75px;
    padding: 7px;
    border: 1px solid #ddd0c3;
    border-radius: 6px;
}

.stock-add {
    background: #2e7d32;
    padding: 7px 10px;
}

.stock-reduce {
    background: #c0392b;
    padding: 7px 10px;
}

.stock-set {
    background: #1565c0;
    padding: 7px 10px;
}

.stock-number {
    font-size: 17px;
    font-weight: bold;
}

.price-details {
    line-height: 1.8;
    white-space: nowrap;
}

@media(max-width: 1000px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 650px) {
    .layout {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
        min-width: 0;
    }

    .main {
        padding: 20px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .product-form {
        grid-template-columns: 1fr;
    }

    .full-width {
        grid-column: auto;
    }

    header {
        padding: 18px;
    }

    .search-form {
        flex-wrap: wrap;
    }
}
</style>
</head>

<body>

<header>
    <h2>☕ Bean & Brew Admin</h2>
    <a href="../logout.php">Logout</a>
</header>

<div class="layout">

    <aside class="sidebar">
        <a href="dashboard.php">Dashboard</a>
        <a href="manage_orders.php">Manage Orders</a>
        <a href="manage_products.php" class="active">Manage Products</a>
        <a href="../menu.php">View Customer Menu</a>
    </aside>

    <main class="main">

        <div class="welcome">
            <h1>Manage Products</h1>
            <p>Welcome, <?= h($fullname) ?>! Manage your products and inventory here.</p>
        </div>

        <?php if (isset($_GET['success'])): ?>
            <div class="alert">
                <?php
                $messages = [
                    'added' => 'Product added successfully!',
                    'updated' => 'Product updated successfully!',
                    'deleted' => 'Product deleted successfully!',
                    'stock_added' => 'Stock added successfully!',
                    'stock_reduced' => 'Stock reduced successfully!',
                    'stock_set' => 'Stock quantity updated successfully!'
                ];

                echo h($messages[$_GET['success']] ?? 'Operation completed.');
                ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['error'])): ?>
            <div class="alert error-alert">
                <?php
                $errors = [
                    'insufficient_stock' => 'Cannot reduce stock. The requested quantity is greater than the available stock.',
                    'invalid_quantity' => 'Please enter a valid stock quantity.',
                    'invalid_stock' => 'Please enter a valid stock value. Zero or higher is allowed.'
                ];

                echo h($errors[$_GET['error']] ?? 'Something went wrong.');
                ?>
            </div>
        <?php endif; ?>

        <div class="stats">

            <div class="stat-card">
                <h3>Total Products</h3>
                <p><?= number_format($totalProducts) ?></p>
            </div>

            <div class="stat-card">
                <h3>Available Products</h3>
                <p><?= number_format($availableProducts) ?></p>
            </div>

            <div class="stat-card">
                <h3>Unavailable Products</h3>
                <p><?= number_format($unavailableProducts) ?></p>
            </div>

            <div class="stat-card">
                <h3>Low Stock Products</h3>
                <p><?= number_format($lowStockProducts) ?></p>
            </div>

            <div class="stat-card">
                <h3>Out of Stock Products</h3>
                <p><?= number_format($outOfStockProducts) ?></p>
            </div>

        </div>

        <div class="form-container">

            <h2><?= $edit_product ? '✏️ Edit Product' : '➕ Add New Product' ?></h2>

            <form method="POST" class="product-form">

                <?php if ($edit_product): ?>
                    <input type="hidden" name="id" value="<?= (int)$edit_product['id'] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label>Product Name</label>
                    <input
                        type="text"
                        name="product_name"
                        placeholder="Enter product name"
                        value="<?= h($edit_product['product_name'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Base Price (₱)</label>
                    <input
                        type="number"
                        name="price"
                        step="0.01"
                        min="0.01"
                        placeholder="Enter base price"
                        value="<?= h($edit_product['price'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Initial / Current Stock Quantity</label>
                    <input
                        type="number"
                        name="stock"
                        min="0"
                        step="1"
                        value="<?= h($edit_product['stock'] ?? '0') ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Product Image Path</label>
                    <input
                        type="text"
                        name="image"
                        placeholder="Example: uploads/coffee.jpg"
                        value="<?= h($edit_product['image'] ?? '') ?>"
                    >
                </div>

                <div class="form-group full-width">
                    <label>Description</label>
                    <textarea name="description" placeholder="Enter product description"><?= h($edit_product['description'] ?? '') ?></textarea>
                </div>

                <div class="form-group full-width">
                    <label class="availability">
                        <input
                            type="checkbox"
                            name="is_available"
                            <?= (!$edit_product || $edit_product['is_available']) ? 'checked' : '' ?>
                        >
                        Product Available
                    </label>
                </div>

                <div class="form-group full-width">

                    <?php if ($edit_product): ?>

                        <button type="submit" name="update_product" class="btn">
                            Update Product
                        </button>

                        <a href="manage_products.php" class="btn btn-cancel">
                            Cancel
                        </a>

                    <?php else: ?>

                        <button type="submit" name="add_product" class="btn">
                            + Add Product
                        </button>

                    <?php endif; ?>

                </div>

            </form>

        </div>

        <div class="table-container">

            <h2>☕ Product Inventory</h2>

            <form method="GET" class="search-form">
                <input
                    type="text"
                    name="search"
                    placeholder="Search products..."
                    value="<?= h($search) ?>"
                >

                <button type="submit" class="btn">Search</button>
                <a href="manage_products.php" class="btn btn-cancel">Reset</a>
            </form>

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Product Name</th>
                        <th>Stock</th>
                        <th>Stock Status</th>
                        <th>Cup Prices</th>
                        <th>Base Price</th>
                        <th>Availability</th>
                        <th>Stock Management</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($products->num_rows > 0): ?>

                        <?php while ($row = $products->fetch_assoc()): ?>

                            <tr>

                                <td>#<?= (int)$row['id'] ?></td>

                                <td>
                                    <strong><?= h($row['product_name']) ?></strong>
                                    <br>
                                    <small><?= h($row['description'] ?? '') ?></small>
                                </td>

                                <td>
                                    <span class="stock-number"><?= (int)$row['stock'] ?></span>
                                </td>

                                <td>
                                    <?= stockStatus($row['stock']) ?>
                                </td>

                                <td class="price-details">
                                    Small: ₱<?= number_format((float)$row['price_small'], 2) ?><br>
                                    Medium: ₱<?= number_format((float)$row['price_medium'], 2) ?><br>
                                    Large: ₱<?= number_format((float)$row['price_large'], 2) ?>
                                </td>

                                <td>
                                    ₱<?= number_format((float)$row['price'], 2) ?>
                                </td>

                                <td>
                                    <?php if ($row['is_available']): ?>
                                        <span class="status available">Available</span>
                                    <?php else: ?>
                                        <span class="status unavailable">Unavailable</span>
                                    <?php endif; ?>
                                </td>

                                <td>

                                    <form method="POST" class="stock-form">
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <input type="number" name="new_stock" min="0" step="1" value="<?= (int)$row['stock'] ?>" required>

                                        <button
                                            type="submit"
                                            name="set_stock"
                                            class="btn stock-set"
                                            onclick="return confirm('Set this product stock to the entered quantity?');"
                                        >
                                            Set
                                        </button>
                                    </form>

                                    <form method="POST" class="stock-form">
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <input type="number" name="quantity" min="1" step="1" placeholder="Qty" required>

                                        <button
                                            type="submit"
                                            name="stock_action"
                                            value="add_stock"
                                            class="btn stock-add"
                                        >
                                            + Add
                                        </button>
                                    </form>

                                    <form
                                        method="POST"
                                        class="stock-form"
                                        onsubmit="return confirm('Are you sure you want to reduce this stock?');"
                                    >
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <input type="number" name="quantity" min="1" step="1" placeholder="Qty" required>

                                        <button
                                            type="submit"
                                            name="stock_action"
                                            value="reduce_stock"
                                            class="btn stock-reduce"
                                        >
                                            - Reduce
                                        </button>
                                    </form>

                                </td>

                                <td>

                                    <a
                                        class="edit-btn"
                                        href="manage_products.php?edit=<?= (int)$row['id'] ?>"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="POST"
                                        style="display:inline;"
                                        onsubmit="return confirm('Are you sure you want to delete this product?');"
                                    >
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">

                                        <button
                                            type="submit"
                                            name="delete_product"
                                            class="delete-btn"
                                        >
                                            Delete
                                        </button>
                                    </form>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" style="text-align:center;">
                                No products found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </main>

</div>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>
