<?php
include 'config.php';
checkAuth();

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Handle Export to CSV
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    // Build query based on filters
    $search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
    $category_filter = isset($_GET['category']) ? sanitize($_GET['category']) : '';
    $stock_filter = isset($_GET['stock']) ? sanitize($_GET['stock']) : '';
    
    $where_clauses = ["user_id = $user_id"];
    
    if ($search) {
        $where_clauses[] = "(name LIKE '%$search%' OR sku LIKE '%$search%' OR description LIKE '%$search%')";
    }
    if ($category_filter) {
        $where_clauses[] = "category = '$category_filter'";
    }
    if ($stock_filter == 'low') {
        $where_clauses[] = "current_stock < reorder_level";
    } elseif ($stock_filter == 'out') {
        $where_clauses[] = "current_stock = 0";
    }
    
    $where_sql = implode(' AND ', $where_clauses);
    $export_products = $conn->query("SELECT * FROM products WHERE $where_sql ORDER BY created_at DESC");
    
    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=products_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    
    // Add CSV headers
    fputcsv($output, ['ID', 'Name', 'SKU', 'Category', 'Description', 'Price', 'Current Stock', 'Reorder Level', 'Created At']);
    
    // Add data rows
    while ($row = $export_products->fetch_assoc()) {
        fputcsv($output, [
            $row['id'],
            $row['name'],
            $row['sku'],
            $row['category'],
            $row['description'],
            $row['price'],
            $row['current_stock'],
            $row['reorder_level'],
            $row['created_at']
        ]);
    }
    
    fclose($output);
    exit();
}

// Handle Add Product
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_product'])) {
    $name = sanitize($_POST['name']);
    $sku = sanitize($_POST['sku']);
    $description = sanitize($_POST['description']);
    $category = sanitize($_POST['category']);
    $price = floatval($_POST['price']);
    $reorder_level = intval($_POST['reorder_level']);
    $current_stock = intval($_POST['current_stock']);
    
    $stmt = $conn->prepare("INSERT INTO products (user_id, name, sku, description, category, price, reorder_level, current_stock) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issssdii", $user_id, $name, $sku, $description, $category, $price, $reorder_level, $current_stock);
    
    if ($stmt->execute()) {
        $product_id = $conn->insert_id;
        // Create inventory record
        $inv = $conn->prepare("INSERT INTO inventory (product_id, user_id, current_stock, reorder_level) VALUES (?, ?, ?, ?)");
        $inv->bind_param("iiii", $product_id, $user_id, $current_stock, $reorder_level);
        $inv->execute();
        $message = "Product added successfully!";
    } else {
        $error = "Failed to add product: " . $conn->error;
    }
}

// Handle Edit Product
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_product'])) {
    $product_id = intval($_POST['product_id']);
    $name = sanitize($_POST['name']);
    $sku = sanitize($_POST['sku']);
    $description = sanitize($_POST['description']);
    $category = sanitize($_POST['category']);
    $price = floatval($_POST['price']);
    $reorder_level = intval($_POST['reorder_level']);
    $current_stock = intval($_POST['current_stock']);
    
    $stmt = $conn->prepare("UPDATE products SET name = ?, sku = ?, description = ?, category = ?, price = ?, reorder_level = ?, current_stock = ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ssssdiiii", $name, $sku, $description, $category, $price, $reorder_level, $current_stock, $product_id, $user_id);
    
    if ($stmt->execute()) {
        // Update inventory record
        $inv = $conn->prepare("UPDATE inventory SET current_stock = ?, reorder_level = ? WHERE product_id = ? AND user_id = ?");
        $inv->bind_param("iiii", $current_stock, $reorder_level, $product_id, $user_id);
        $inv->execute();
        $message = "Product updated successfully!";
        header('Location: products.php');
        exit();
    } else {
        $error = "Failed to update product: " . $conn->error;
    }
}

// Handle Delete Product
if (isset($_GET['delete'])) {
    $product_id = intval($_GET['delete']);
    // Delete from inventory first
    $stmt_inv = $conn->prepare("DELETE FROM inventory WHERE product_id = ? AND user_id = ?");
    $stmt_inv->bind_param("ii", $product_id, $user_id);
    $stmt_inv->execute();
    
    // Then delete product
    $stmt = $conn->prepare("DELETE FROM products WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $product_id, $user_id);
    if ($stmt->execute()) {
        $message = "Product deleted successfully!";
        header('Location: products.php');
        exit();
    }
}

// Handle Stock Adjustment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['adjust_stock'])) {
    $product_id = intval($_POST['product_id']);
    $adjustment = intval($_POST['adjustment']);
    $adjustment_type = $_POST['adjustment_type'];
    
    // Get current stock
    $result = $conn->query("SELECT current_stock FROM products WHERE id = $product_id AND user_id = $user_id");
    if ($row = $result->fetch_assoc()) {
        $new_stock = $adjustment_type == 'add' ? $row['current_stock'] + $adjustment : $row['current_stock'] - $adjustment;
        $new_stock = max(0, $new_stock); // Prevent negative stock
        
        // Update product stock
        $stmt = $conn->prepare("UPDATE products SET current_stock = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param("iii", $new_stock, $product_id, $user_id);
        $stmt->execute();
        
        // Update inventory stock
        $stmt_inv = $conn->prepare("UPDATE inventory SET current_stock = ? WHERE product_id = ? AND user_id = ?");
        $stmt_inv->bind_param("iii", $new_stock, $product_id, $user_id);
        $stmt_inv->execute();
        
        $message = "Stock adjusted successfully!";
        header('Location: products.php');
        exit();
    }
}

// Handle Bulk Delete
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_delete'])) {
    if (!empty($_POST['selected_products'])) {
        $selected = array_map('intval', $_POST['selected_products']);
        $placeholders = implode(',', array_fill(0, count($selected), '?'));
        
        // Delete from inventory
        $stmt_inv = $conn->prepare("DELETE FROM inventory WHERE product_id IN ($placeholders) AND user_id = ?");
        $types = str_repeat('i', count($selected)) . 'i';
        $params = array_merge($selected, [$user_id]);
        $stmt_inv->bind_param($types, ...$params);
        $stmt_inv->execute();
        
        // Delete products
        $stmt = $conn->prepare("DELETE FROM products WHERE id IN ($placeholders) AND user_id = ?");
        $stmt->bind_param($types, ...$params);
        if ($stmt->execute()) {
            $message = count($selected) . " product(s) deleted successfully!";
            header('Location: products.php');
            exit();
        }
    }
}

// Search and Filter
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$category_filter = isset($_GET['category']) ? sanitize($_GET['category']) : '';
$stock_filter = isset($_GET['stock']) ? sanitize($_GET['stock']) : '';

$where_clauses = ["user_id = $user_id"];

if ($search) {
    $where_clauses[] = "(name LIKE '%$search%' OR sku LIKE '%$search%' OR description LIKE '%$search%')";
}
if ($category_filter) {
    $where_clauses[] = "category = '$category_filter'";
}
if ($stock_filter == 'low') {
    $where_clauses[] = "current_stock < reorder_level";
} elseif ($stock_filter == 'out') {
    $where_clauses[] = "current_stock = 0";
}

$where_sql = implode(' AND ', $where_clauses);

// Get all products
$products = $conn->query("SELECT * FROM products WHERE $where_sql ORDER BY created_at DESC");

// Get categories for filter
$categories = $conn->query("SELECT DISTINCT category FROM products WHERE user_id = $user_id AND category IS NOT NULL AND category != '' ORDER BY category");

// Get statistics
$total_products = $conn->query("SELECT COUNT(*) as count FROM products WHERE user_id = $user_id")->fetch_assoc()['count'];
$low_stock_count = $conn->query("SELECT COUNT(*) as count FROM products WHERE user_id = $user_id AND current_stock < reorder_level")->fetch_assoc()['count'];
$out_of_stock_count = $conn->query("SELECT COUNT(*) as count FROM products WHERE user_id = $user_id AND current_stock = 0")->fetch_assoc()['count'];
$total_value = $conn->query("SELECT SUM(price * current_stock) as total FROM products WHERE user_id = $user_id")->fetch_assoc()['total'] ?? 0;

// Get product for editing if edit parameter exists
$edit_product = null;
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $edit_result = $conn->query("SELECT * FROM products WHERE id = $edit_id AND user_id = $user_id");
    if ($edit_result->num_rows > 0) {
        $edit_product = $edit_result->fetch_assoc();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products - AIDFOS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background: linear-gradient(135deg, #e8f0f7 0%, #f0f5fb 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
        }
        
        .sidebar {
            background: linear-gradient(180deg, #0d3b66 0%, #1a5490 100%);
            color: white;
            min-height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            width: 250px;
            overflow-y: auto;
            box-shadow: 4px 0 15px rgba(13, 59, 102, 0.3);
            z-index: 1000;
            transition: transform 0.3s ease;
        }
        
        .sidebar.hidden {
            transform: translateX(-250px);
        }
        
        .sidebar-toggle {
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1001;
            background: linear-gradient(135deg, #2563eb 0%, #1e40af 100%);
            border: none;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 8px;
            cursor: pointer;
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(37,99,235,0.3);
            transition: all 0.3s ease;
        }
        
        .sidebar-toggle:hover {
            transform: scale(1.1);
            box-shadow: 0 6px 16px rgba(37,99,235,0.4);
        }
        
        .sidebar-toggle.sidebar-open {
            left: 270px;
        }
        
        .sidebar-header {
            padding: 30px 25px;
            border-bottom: 2px solid rgba(255,255,255,0.1);
            background: rgba(0,0,0,0.1);
        }
        
        .sidebar-header h5 {
            font-weight: 700;
            margin: 0;
            font-size: 1.5rem;
        }
        
        .sidebar-menu {
            list-style: none;
            padding: 20px 0;
        }
        
        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 15px 25px;
            color: rgba(255,255,255,0.7);
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
            font-weight: 500;
        }
        
        .sidebar-menu a:hover,
        .sidebar-menu a.active {
            background: rgba(255,255,255,0.15);
            color: white;
            border-left-color: #00bfff;
            padding-left: 30px;
        }
        
        .main-content {
            margin-left: 250px;
            padding: 40px 30px;
            transition: margin-left 0.3s ease;
        }
        
        .main-content.expanded {
            margin-left: 0;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 40px;
        }
        
        .header h1 {
            font-size: 2.5rem;
            font-weight: 800;
            color: #0d3b66;
            margin-bottom: 10px;
        }
        
        .content-section {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            border-top: 4px solid #2563eb;
        }
        
        .content-section h3 {
            font-size: 1.5rem;
            font-weight: 700;
            color: #0d3b66;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e3f2fd;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #2563eb 0%, #1e40af 100%);
            border: none;
            padding: 10px 25px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(37,99,235,0.4);
            color: white;
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #ff6b6b 0%, #ff5252 100%);
            border: none;
            color: white;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(255,107,107,0.4);
        }
        
        .btn-info {
            background: linear-gradient(135deg, #4ecdc4 0%, #44a08d 100%);
            border: none;
            color: white;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-info:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(78,205,196,0.4);
            color: white;
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #ffa726 0%, #fb8c00 100%);
            border: none;
            color: white;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(255,167,38,0.4);
            color: white;
        }
        
        .btn-secondary {
            background: linear-gradient(135deg, #95a5a6 0%, #7f8c8d 100%);
            border: none;
            color: white;
            font-weight: 600;
        }
        
        .product-card {
            border: none;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: white;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            border-left: 4px solid #2563eb;
        }
        
        .product-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px rgba(37,99,235,0.12);
        }
        
        .product-card h5 {
            color: #0d3b66;
            margin-bottom: 8px;
            font-weight: 700;
        }
        
        .product-card p {
            color: #666;
            font-size: 0.9rem;
            margin: 5px 0;
        }
        
        .modal-header {
            background: linear-gradient(135deg, #0d3b66 0%, #1a5490 100%);
            color: white;
            border: none;
        }
        
        .alert {
            border: none;
            border-radius: 12px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background: rgba(81, 207, 102, 0.1);
            color: #2e7d32;
        }
        
        .alert-danger {
            background: rgba(255, 107, 107, 0.1);
            color: #c62828;
        }
        
        .stat-card {
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
        }
        
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: fixed;
                transform: translateX(-100%);
            }
            
            .sidebar.hidden {
                transform: translateX(-100%);
            }
            
            .sidebar:not(.hidden) {
                transform: translateX(0);
            }
            
            .sidebar-toggle {
                display: flex;
            }
            
            .sidebar-toggle.sidebar-open {
                left: auto;
                right: 20px;
            }
            
            .main-content {
                margin-left: 0;
                padding: 20px;
            }
            
            .main-content.expanded {
                margin-left: 0;
            }
            
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .header h1 {
                font-size: 1.8rem;
            }
            
            .header > div:last-child {
                width: 100%;
                display: flex;
                gap: 10px;
            }
            
            .header > div:last-child .btn {
                flex: 1;
            }
            
            .product-card {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .product-card .d-flex.gap-2 {
                width: 100%;
                flex-wrap: wrap;
            }
            
            .product-card .btn-sm {
                flex: 1;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Toggle Button -->
    <button class="sidebar-toggle" id="sidebarToggle">
        <i class="fas fa-bars"></i>
    </button>
    
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h5>⚡ AIDFOS</h5>
        </div>
        <ul class="sidebar-menu">
            <li><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="products.php" class="active"><i class="fas fa-boxes"></i> Products</a></li>
            <li><a href="sales_upload.php"><i class="fas fa-upload"></i> Sales Upload</a></li>
            <li><a href="forecasting.php"><i class="fas fa-chart-line"></i> Forecasting</a></li>
            <li><a href="inventory_optimization.php"><i class="fas fa-cube"></i> Inventory</a></li>
            <li><a href="sentiment.php"><i class="fas fa-comments"></i> Sentiment</a></li>
            <li><a href="reports.php"><i class="fas fa-file-pdf"></i> Reports</a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
        </ul>
    </div>
    
    <div class="main-content" id="mainContent">
        <div class="header">
            <div>
                <h1>📦 Products Management</h1>
                <p style="color: #666; margin: 0;">Manage your product catalog</p>
            </div>
            <div>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addProductModal">
                    <i class="fas fa-plus"></i> Add Product
                </button>
                <button class="btn btn-info" onclick="exportProducts()" style="margin-left: 10px;">
                    <i class="fas fa-download"></i> Export
                </button>
            </div>
        </div>
        
        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="content-section stat-card" style="border-top-color: #2563eb;" title="Total number of products in inventory">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p style="margin: 0; color: #666; font-size: 14px;">Total Products</p>
                            <h2 style="margin: 10px 0 0 0; color: #2563eb; font-weight: 700;"><?php echo $total_products; ?></h2>
                        </div>
                        <i class="fas fa-boxes" style="font-size: 40px; color: rgba(37,99,235,0.2);"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="content-section stat-card" style="border-top-color: #ffa726;" title="Products below reorder level" onclick="window.location.href='?stock=low'">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p style="margin: 0; color: #666; font-size: 14px;">Low Stock</p>
                            <h2 style="margin: 10px 0 0 0; color: #ffa726; font-weight: 700;"><?php echo $low_stock_count; ?></h2>
                        </div>
                        <i class="fas fa-exclamation-triangle" style="font-size: 40px; color: rgba(255,167,38,0.2);"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="content-section stat-card" style="border-top-color: #ff6b6b;" title="Products with zero stock" onclick="window.location.href='?stock=out'">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p style="margin: 0; color: #666; font-size: 14px;">Out of Stock</p>
                            <h2 style="margin: 10px 0 0 0; color: #ff6b6b; font-weight: 700;"><?php echo $out_of_stock_count; ?></h2>
                        </div>
                        <i class="fas fa-times-circle" style="font-size: 40px; color: rgba(255,107,107,0.2);"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="content-section stat-card" style="border-top-color: #4ecdc4;" title="Total inventory value">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p style="margin: 0; color: #666; font-size: 14px;">Total Value</p>
                            <h2 style="margin: 10px 0 0 0; color: #4ecdc4; font-weight: 700;"><?php echo CURRENCY_SYMBOL; ?><?php echo number_format($total_value, 2); ?></h2>
                        </div>
                        <i class="fas fa-dollar-sign" style="font-size: 40px; color: rgba(78,205,196,0.2);"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Search and Filter Section -->
        <div class="content-section">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" placeholder="Search by name, SKU or description" value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Category</label>
                    <select name="category" class="form-control">
                        <option value="">All Categories</option>
                        <?php while ($cat = $categories->fetch_assoc()): ?>
                            <option value="<?php echo htmlspecialchars($cat['category']); ?>" <?php echo $category_filter == $cat['category'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['category']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Stock Status</label>
                    <select name="stock" class="form-control">
                        <option value="">All Stock</option>
                        <option value="low" <?php echo $stock_filter == 'low' ? 'selected' : ''; ?>>Low Stock</option>
                        <option value="out" <?php echo $stock_filter == 'out' ? 'selected' : ''; ?>>Out of Stock</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search"></i> Filter</button>
                </div>
            </form>
            <?php if ($search || $category_filter || $stock_filter): ?>
                <div class="mt-3">
                    <a href="products.php" class="btn btn-sm btn-secondary"><i class="fas fa-times"></i> Clear Filters</a>
                </div>
            <?php endif; ?>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show"><?php echo $message; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show"><?php echo $error; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        
        <div class="content-section">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-3">
                    <h3 style="margin: 0;">All Products (<?php echo $products->num_rows; ?>)</h3>
                    <?php if ($products->num_rows > 0): ?>
                        <label class="form-check-label" style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="checkbox" id="selectAll" class="form-check-input" style="width: 18px; height: 18px; cursor: pointer;">
                            <span style="font-size: 14px; color: #666;">Select All</span>
                        </label>
                    <?php endif; ?>
                </div>
                <button type="button" class="btn btn-sm btn-danger" onclick="bulkDelete()" id="bulkDeleteBtn" style="display: none;">
                    <i class="fas fa-trash"></i> Delete Selected
                </button>
            </div>
            
            <form method="POST" id="bulkForm">
            
            <?php
            if ($products->num_rows > 0) {
                while ($product = $products->fetch_assoc()) {
                    $stock_color = $product['current_stock'] < $product['reorder_level'] ? 'danger' : 'success';
                    ?>
                    <div class="product-card">
                        <div class="d-flex align-items-center gap-3" style="flex: 1;">
                            <input type="checkbox" name="selected_products[]" value="<?php echo $product['id']; ?>" class="form-check-input product-checkbox" style="width: 20px; height: 20px;">
                            <div style="flex: 1;">
                                <h5 style="margin: 0;"><?php echo htmlspecialchars($product['name']); ?></h5>
                                <p style="margin: 5px 0; color: #7f8c8d; font-size: 14px;">
                                    SKU: <?php echo htmlspecialchars($product['sku'] ?? 'N/A'); ?> | Category: <?php echo htmlspecialchars($product['category'] ?? 'N/A'); ?>
                                </p>
                                <p style="margin: 5px 0; color: #7f8c8d; font-size: 14px;">
                                    Price: <?php echo CURRENCY_SYMBOL; ?><?php echo number_format($product['price'], 2); ?> | 
                                    Stock: <span class="badge bg-<?php echo $stock_color; ?>"><?php echo $product['current_stock']; ?></span> |
                                    Reorder: <?php echo $product['reorder_level']; ?>
                                </p>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-info text-white edit-btn" 
                                data-id="<?php echo $product['id']; ?>"
                                data-name="<?php echo htmlspecialchars($product['name']); ?>"
                                data-sku="<?php echo htmlspecialchars($product['sku']); ?>"
                                data-category="<?php echo htmlspecialchars($product['category']); ?>"
                                data-description="<?php echo htmlspecialchars($product['description']); ?>"
                                data-price="<?php echo $product['price']; ?>"
                                data-stock="<?php echo $product['current_stock']; ?>"
                                data-reorder="<?php echo $product['reorder_level']; ?>">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                            <button type="button" class="btn btn-sm btn-warning text-white stock-btn"
                                data-id="<?php echo $product['id']; ?>"
                                data-name="<?php echo htmlspecialchars($product['name']); ?>"
                                data-stock="<?php echo $product['current_stock']; ?>">
                                <i class="fas fa-boxes"></i> Stock
                            </button>
                            <a href="?delete=<?php echo $product['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this product?');">
                                <i class="fas fa-trash"></i> Delete
                            </a>
                        </div>
                    </div>
                    <?php
                }
            } else {
                echo '<p style="text-align: center; padding: 40px; color: #7f8c8d;">No products found.</p>';
            }
            ?>
            </form>
        </div>
    </div>
    
    <!-- Add Product Modal -->
    <div class="modal fade" id="addProductModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Product</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Product Name *</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">SKU</label>
                            <input type="text" name="sku" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Category</label>
                            <input type="text" name="category" class="form-control" list="categoryList">
                            <datalist id="categoryList">
                                <?php
                                $cat_result = $conn->query("SELECT DISTINCT category FROM products WHERE user_id = $user_id AND category IS NOT NULL AND category != '' ORDER BY category");
                                while ($cat = $cat_result->fetch_assoc()): ?>
                                    <option value="<?php echo htmlspecialchars($cat['category']); ?>">
                                <?php endwhile; ?>
                            </datalist>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Price</label>
                            <input type="number" name="price" class="form-control" step="0.01" value="0" min="0">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Current Stock</label>
                            <input type="number" name="current_stock" class="form-control" value="0" min="0">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Reorder Level</label>
                            <input type="number" name="reorder_level" class="form-control" value="10" min="0">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_product" class="btn btn-primary">Add Product</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Edit Product Modal -->
    <div class="modal fade" id="editProductModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Product</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="product_id" id="edit_product_id">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Product Name *</label>
                            <input type="text" name="name" id="edit_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">SKU</label>
                            <input type="text" name="sku" id="edit_sku" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Category</label>
                            <input type="text" name="category" id="edit_category" class="form-control" list="categoryList">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Price</label>
                            <input type="number" name="price" id="edit_price" class="form-control" step="0.01" min="0">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Current Stock</label>
                            <input type="number" name="current_stock" id="edit_current_stock" class="form-control" min="0">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Reorder Level</label>
                            <input type="number" name="reorder_level" id="edit_reorder_level" class="form-control" min="0">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="edit_product" class="btn btn-primary">Update Product</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Stock Adjustment Modal -->
    <div class="modal fade" id="stockModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Adjust Stock</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="product_id" id="stock_product_id">
                    <div class="modal-body">
                        <h6 id="stock_product_name" class="mb-3"></h6>
                        <p>Current Stock: <strong id="stock_current"></strong></p>
                        <div class="mb-3">
                            <label class="form-label">Adjustment Type</label>
                            <select name="adjustment_type" class="form-control" required>
                                <option value="add">Add Stock</option>
                                <option value="subtract">Subtract Stock</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Quantity</label>
                            <input type="number" name="adjustment" class="form-control" min="1" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="adjust_stock" class="btn btn-primary">Adjust Stock</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Sidebar Toggle Functionality
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.getElementById('sidebar');
            const mainContent = document.getElementById('mainContent');
            const toggleBtn = document.getElementById('sidebarToggle');
            
            // Check if we're on mobile
            function isMobile() {
                return window.innerWidth <= 768;
            }
            
            // Initialize sidebar state
            if (isMobile()) {
                sidebar.classList.add('hidden');
                mainContent.classList.add('expanded');
            }
            
            // Toggle sidebar
            toggleBtn.addEventListener('click', function() {
                sidebar.classList.toggle('hidden');
                mainContent.classList.toggle('expanded');
                toggleBtn.classList.toggle('sidebar-open');
                
                // Change icon
                const icon = toggleBtn.querySelector('i');
                if (sidebar.classList.contains('hidden')) {
                    icon.className = 'fas fa-bars';
                } else {
                    icon.className = 'fas fa-times';
                }
            });
            
            // Handle window resize
            window.addEventListener('resize', function() {
                if (!isMobile()) {
                    sidebar.classList.remove('hidden');
                    mainContent.classList.remove('expanded');
                    toggleBtn.querySelector('i').className = 'fas fa-bars';
                }
            });
        });
        
        // Edit Product - Event Delegation
        document.addEventListener('click', function(e) {
            if (e.target.closest('.edit-btn')) {
                const btn = e.target.closest('.edit-btn');
                const product = {
                    id: btn.dataset.id,
                    name: btn.dataset.name,
                    sku: btn.dataset.sku,
                    category: btn.dataset.category,
                    description: btn.dataset.description,
                    price: btn.dataset.price,
                    current_stock: btn.dataset.stock,
                    reorder_level: btn.dataset.reorder
                };
                openEditModal(product);
            }
            
            // Stock Adjustment - Event Delegation
            if (e.target.closest('.stock-btn')) {
                const btn = e.target.closest('.stock-btn');
                openStockModal(btn.dataset.id, btn.dataset.name, btn.dataset.stock);
            }
        });
        
        // Open Edit Modal
        function openEditModal(product) {
            console.log('Opening edit modal with product:', product);
            
            document.getElementById('edit_product_id').value = product.id;
            document.getElementById('edit_name').value = product.name || '';
            document.getElementById('edit_sku').value = product.sku || '';
            document.getElementById('edit_category').value = product.category || '';
            document.getElementById('edit_description').value = product.description || '';
            document.getElementById('edit_price').value = product.price || 0;
            document.getElementById('edit_current_stock').value = product.current_stock || 0;
            document.getElementById('edit_reorder_level').value = product.reorder_level || 10;
            
            var editModal = new bootstrap.Modal(document.getElementById('editProductModal'));
            editModal.show();
        }
        
        // Open Stock Adjustment Modal
        function openStockModal(productId, productName, currentStock) {
            console.log('Opening stock modal:', productId, productName, currentStock);
            
            document.getElementById('stock_product_id').value = productId;
            document.getElementById('stock_product_name').textContent = productName;
            document.getElementById('stock_current').textContent = currentStock;
            
            var stockModal = new bootstrap.Modal(document.getElementById('stockModal'));
            stockModal.show();
        }
        
        // Handle bulk delete
        function bulkDelete() {
            const checkboxes = document.querySelectorAll('.product-checkbox:checked');
            if (checkboxes.length === 0) {
                alert('Please select at least one product to delete.');
                return;
            }
            
            if (confirm(`Are you sure you want to delete ${checkboxes.length} product(s)?`)) {
                const form = document.getElementById('bulkForm');
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'bulk_delete';
                input.value = '1';
                form.appendChild(input);
                form.submit();
            }
        }
        
        // Toggle bulk delete button visibility
        function updateBulkDeleteButton() {
            const checkedCount = document.querySelectorAll('.product-checkbox:checked').length;
            const bulkBtn = document.getElementById('bulkDeleteBtn');
            if (bulkBtn) {
                bulkBtn.style.display = checkedCount > 0 ? 'block' : 'none';
                if (checkedCount > 0) {
                    bulkBtn.innerHTML = `<i class="fas fa-trash"></i> Delete Selected (${checkedCount})`;
                }
            }
        }
        
        // DOM Ready
        document.addEventListener('DOMContentLoaded', function() {
            // Select All functionality
            const selectAllCheckbox = document.getElementById('selectAll');
            if (selectAllCheckbox) {
                selectAllCheckbox.addEventListener('change', function() {
                    const checkboxes = document.querySelectorAll('.product-checkbox');
                    checkboxes.forEach(checkbox => {
                        checkbox.checked = this.checked;
                    });
                    updateBulkDeleteButton();
                });
            }
            
            // Individual checkbox change
            const checkboxes = document.querySelectorAll('.product-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.addEventListener('change', function() {
                    // Update Select All checkbox state
                    if (selectAllCheckbox) {
                        const allChecked = Array.from(checkboxes).every(cb => cb.checked);
                        const someChecked = Array.from(checkboxes).some(cb => cb.checked);
                        selectAllCheckbox.checked = allChecked;
                        selectAllCheckbox.indeterminate = someChecked && !allChecked;
                    }
                    updateBulkDeleteButton();
                });
            });
            
            // Auto-dismiss alerts after 5 seconds
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                    bsAlert.close();
                }, 5000);
            });
        });
        
        // Export products to CSV
        function exportProducts() {
            const url = new URL(window.location.href);
            const params = new URLSearchParams(url.search);
            params.set('export', 'csv');
            window.location.href = '?' + params.toString();
        }
    </script>
</body>
</html>
