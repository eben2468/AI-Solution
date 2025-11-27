<?php
include 'config.php';
checkAuth();

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';
$optimization_result = null;

// Run AI Optimization
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['run_optimization'])) {
    $product_id = isset($_POST['product_id']) && $_POST['product_id'] != '' ? intval($_POST['product_id']) : null;
    
    if ($product_id) {
        // Get product data
        $product_query = $conn->query("SELECT p.id, p.name, i.current_stock, i.reorder_level FROM products p LEFT JOIN inventory i ON p.id = i.product_id WHERE p.id = $product_id AND p.user_id = $user_id");
        
        if ($product_query->num_rows > 0) {
            $product_data = $product_query->fetch_assoc();
            
            // Get forecast data for this product
            $forecast_query = $conn->query("SELECT forecast_date, predicted_demand FROM forecast_results WHERE product_id = $product_id AND user_id = $user_id ORDER BY forecast_date ASC LIMIT 30");
            
            $forecast_data = [];
            while ($forecast = $forecast_query->fetch_assoc()) {
                $forecast_data[] = [
                    'date' => $forecast['forecast_date'],
                    'predicted_demand' => floatval($forecast['predicted_demand'])
                ];
            }
            
            // Check if we have forecast data
            if (empty($forecast_data)) {
                $error = "No forecast data available for this product. Please run demand forecasting first.";
            } else {
                // Call Python optimizer
                $product_json = json_encode($product_data);
                $forecast_json = json_encode($forecast_data);
                
                // Write JSON to temporary files to avoid shell escaping issues on Windows
                $temp_dir = sys_get_temp_dir();
                $product_file = tempnam($temp_dir, 'product_');
                $forecast_file = tempnam($temp_dir, 'forecast_');
                
                file_put_contents($product_file, $product_json);
                file_put_contents($forecast_file, $forecast_json);
                
                // Try different Python commands
                $python_paths = ['python', 'python3', 'py'];
                $output = '';
                $command_success = false;
                
                foreach ($python_paths as $python_cmd_name) {
                    // Pass file paths to Python script
                    $python_cmd = "$python_cmd_name src/python/inventory_optimizer.py " . 
                                 escapeshellarg($product_file) . " " . 
                                 escapeshellarg($forecast_file) . " 2>&1";
                    
                    $output = shell_exec($python_cmd);
                    
                    // Check if output looks like valid JSON
                    if ($output && (strpos(trim($output), '{') === 0 || strpos(trim($output), '[') === 0)) {
                        $command_success = true;
                        break;
                    }
                }
                
                // Clean up temp files
                @unlink($product_file);
                @unlink($forecast_file);
                
                if (!$command_success || empty($output)) {
                    $error = "Failed to execute Python script. Please ensure Python 3.8+ is installed and accessible from command line.";
                    // Add debug info
                    if (!empty($output)) {
                        $error .= " Debug output: " . htmlspecialchars(substr($output, 0, 300));
                    }
                } else {
                    // Extract JSON from output (in case there are warnings before/after)
                    $output = trim($output);
                    $json_start = strpos($output, '{');
                    if ($json_start !== false) {
                        $output = substr($output, $json_start);
                    }
                    
                    $optimization_result = json_decode($output, true);
                    
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        // More detailed error reporting
                        $json_error = json_last_error_msg();
                        $error = "Python script returned invalid JSON. Error: " . $json_error;
                        $error .= "<br><strong>Python Output:</strong> <pre>" . htmlspecialchars(substr($output, 0, 500)) . "</pre>";
                        $error .= "<br><strong>Suggestion:</strong> The product may not have forecast data. Please run demand forecasting first.";
                    } elseif (isset($optimization_result['success'])) {
                        // Store optimization result
                        $rec_text = implode('; ', $optimization_result['recommendations']);
                        $days_stockout = $optimization_result['days_until_stockout'] == 'N/A' ? 999 : $optimization_result['days_until_stockout'];
                        
                        $stmt = $conn->prepare("UPDATE inventory SET days_until_stockout = ?, recommendation = ? WHERE product_id = ? AND user_id = ?");
                        $stmt->bind_param("isii", $days_stockout, $rec_text, $product_id, $user_id);
                        $stmt->execute();
                        
                        $message = "Optimization completed successfully for " . htmlspecialchars($product_data['name']) . "!";
                    } elseif (isset($optimization_result['error'])) {
                        $error = "Optimization Error: " . $optimization_result['error'];
                    } else {
                        $error = "Unexpected response from optimizer. Please check Python installation.";
                    }
                }
            }
        } else {
            $error = "Product not found.";
        }
    } else {
        $error = "Please select a product to optimize.";
    }
}

// Update stock level
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_stock'])) {
    $product_id = intval($_POST['product_id']);
    $new_stock = intval($_POST['new_stock']);
    
    // Update product stock
    $stmt = $conn->prepare("UPDATE products SET current_stock = ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param("iii", $new_stock, $product_id, $user_id);
    $stmt->execute();
    
    // Update inventory stock
    $stmt_inv = $conn->prepare("UPDATE inventory SET current_stock = ? WHERE product_id = ? AND user_id = ?");
    $stmt_inv->bind_param("iii", $new_stock, $product_id, $user_id);
    $stmt_inv->execute();
    
    $message = "Stock level updated successfully!";
    header('Location: inventory_optimization.php');
    exit();
}

// Update reorder level
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_reorder'])) {
    $product_id = intval($_POST['product_id']);
    $new_reorder = intval($_POST['new_reorder']);
    
    // Update product reorder level
    $stmt = $conn->prepare("UPDATE products SET reorder_level = ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param("iii", $new_reorder, $product_id, $user_id);
    $stmt->execute();
    
    // Update inventory reorder level
    $stmt_inv = $conn->prepare("UPDATE inventory SET reorder_level = ? WHERE product_id = ? AND user_id = ?");
    $stmt_inv->bind_param("iii", $new_reorder, $product_id, $user_id);
    $stmt_inv->execute();
    
    $message = "Reorder level updated successfully!";
    header('Location: inventory_optimization.php');
    exit();
}

// Export inventory to CSV
if (isset($_GET['export_inventory'])) {
    $export_result = $conn->query("
        SELECT 
            p.id,
            p.name, 
            p.sku,
            i.current_stock, 
            i.reorder_level,
            i.days_until_stockout,
            i.recommendation,
            SUM(s.quantity_sold) as total_sales,
            AVG(s.quantity_sold) as avg_daily_sales
        FROM products p
        LEFT JOIN inventory i ON p.id = i.product_id
        LEFT JOIN sales s ON p.id = s.product_id AND s.sale_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        WHERE p.user_id = $user_id
        GROUP BY p.id
        ORDER BY i.current_stock ASC
    ");
    
    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=inventory_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    
    // Add CSV headers
    fputcsv($output, ['ID', 'Product Name', 'SKU', 'Current Stock', 'Reorder Level', 'Days Until Stockout', '30-Day Sales', 'Avg Daily Sales', 'Recommendations']);
    
    // Add data rows
    while ($row = $export_result->fetch_assoc()) {
        fputcsv($output, [
            $row['id'],
            $row['name'],
            $row['sku'] ?? 'N/A',
            $row['current_stock'],
            $row['reorder_level'],
            $row['days_until_stockout'] ?? 'N/A',
            round($row['total_sales'] ?? 0),
            round($row['avg_daily_sales'] ?? 0, 2),
            $row['recommendation'] ?? 'No recommendations yet'
        ]);
    }
    
    fclose($output);
    exit();
}

// Get inventory data with recommendations
$inventory = $conn->query("
    SELECT 
        p.id, 
        p.name, 
        i.current_stock, 
        i.reorder_level,
        i.days_until_stockout,
        i.recommendation,
        SUM(s.quantity_sold) as total_sales,
        AVG(s.quantity_sold) as avg_daily_sales
    FROM products p
    LEFT JOIN inventory i ON p.id = i.product_id
    LEFT JOIN sales s ON p.id = s.product_id AND s.sale_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    WHERE p.user_id = $user_id
    GROUP BY p.id
    ORDER BY i.current_stock ASC
");

// Get products for dropdown
$products = $conn->query("SELECT id, name FROM products WHERE user_id = $user_id ORDER BY name ASC");

// Get statistics
$total_products = $conn->query("SELECT COUNT(*) as count FROM products WHERE user_id = $user_id")->fetch_assoc()['count'];
$critical_items = $conn->query("SELECT COUNT(*) as count FROM inventory i JOIN products p ON i.product_id = p.id WHERE p.user_id = $user_id AND i.days_until_stockout < 3")->fetch_assoc()['count'];
$low_stock_items = $conn->query("SELECT COUNT(*) as count FROM inventory i JOIN products p ON i.product_id = p.id WHERE p.user_id = $user_id AND i.current_stock < i.reorder_level")->fetch_assoc()['count'];
$total_stock_value = $conn->query("SELECT SUM(p.price * i.current_stock) as total FROM products p LEFT JOIN inventory i ON p.id = i.product_id WHERE p.user_id = $user_id")->fetch_assoc()['total'] ?? 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Optimization - AIDFOS</title>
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
            margin-bottom: 0;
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
        
        .content-section > p {
            color: #666 !important;
            margin-bottom: 20px;
        }
        
        .inventory-item {
            border-left: 5px solid #2563eb;
            padding: 25px;
            background: linear-gradient(135deg, #f0f7ff 0%, #f8f9ff 100%);
            border-radius: 12px;
            margin-bottom: 20px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        
        .inventory-item:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(37,99,235,0.12);
        }
        
        .inventory-item.critical {
            border-left-color: #ff6b6b;
            background: linear-gradient(135deg, #ffe8e6 0%, #fff5f5 100%);
        }
        
        .inventory-item.warning {
            border-left-color: #ffd93d;
            background: linear-gradient(135deg, #fff8e6 0%, #fffef5 100%);
        }
        
        .priority-badge {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 700;
            margin-top: 15px;
        }
        
        .priority-critical {
            background: linear-gradient(135deg, #ff6b6b 0%, #ff5252 100%);
            color: white;
        }
        
        .priority-high {
            background: linear-gradient(135deg, #ffd93d 0%, #ffca2c 100%);
            color: #333;
        }
        
        .priority-normal {
            background: linear-gradient(135deg, #51cf66 0%, #40c057 100%);
            color: white;
        }
        
        .inventory-item h5 {
            color: #0d3b66;
            font-weight: 700;
            margin-bottom: 12px;
        }
        
        .inventory-item p {
            color: #666;
            margin: 5px 0;
            font-size: 0.95rem;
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
            }
            
            .header h1 {
                font-size: 1.8rem;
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
            <li><a href="products.php"><i class="fas fa-boxes"></i> Products</a></li>
            <li><a href="sales_upload.php"><i class="fas fa-upload"></i> Sales Upload</a></li>
            <li><a href="forecasting.php"><i class="fas fa-chart-line"></i> Forecasting</a></li>
            <li><a href="inventory_optimization.php" class="active"><i class="fas fa-cube"></i> Inventory</a></li>
            <li><a href="sentiment.php"><i class="fas fa-comments"></i> Sentiment</a></li>
            <li><a href="reports.php"><i class="fas fa-file-pdf"></i> Reports</a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
        </ul>
    </div>
    
    <div class="main-content" id="mainContent">
        <div class="header">
            <div>
                <h1>📦 Inventory Optimization</h1>
                <p style="color: #666; margin: 0;">AI-powered recommendations for optimal stock management</p>
            </div>
            <button class="btn btn-info" onclick="exportInventory()">
                <i class="fas fa-download"></i> Export Report
            </button>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show"><?php echo $message; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show"><?php echo $error; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        
        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="content-section stat-card" style="border-top-color: #2563eb;">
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
                <div class="content-section stat-card" style="border-top-color: #ff6b6b;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p style="margin: 0; color: #666; font-size: 14px;">Critical Items</p>
                            <h2 style="margin: 10px 0 0 0; color: #ff6b6b; font-weight: 700;"><?php echo $critical_items; ?></h2>
                        </div>
                        <i class="fas fa-exclamation-circle" style="font-size: 40px; color: rgba(255,107,107,0.2);"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="content-section stat-card" style="border-top-color: #ffa726;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p style="margin: 0; color: #666; font-size: 14px;">Low Stock</p>
                            <h2 style="margin: 10px 0 0 0; color: #ffa726; font-weight: 700;"><?php echo $low_stock_items; ?></h2>
                        </div>
                        <i class="fas fa-exclamation-triangle" style="font-size: 40px; color: rgba(255,167,38,0.2);"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="content-section stat-card" style="border-top-color: #4ecdc4;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p style="margin: 0; color: #666; font-size: 14px;">Stock Value</p>
                            <h2 style="margin: 10px 0 0 0; color: #4ecdc4; font-weight: 700;"><?php echo CURRENCY_SYMBOL; ?><?php echo number_format($total_stock_value, 2); ?></h2>
                        </div>
                        <i class="fas fa-dollar-sign" style="font-size: 40px; color: rgba(78,205,196,0.2);"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- AI Optimization Tool -->
        <div class="content-section">
            <h3>🤖 Run AI Optimization</h3>
            <p style="color: #7f8c8d; margin-bottom: 20px;">Get AI-powered inventory recommendations based on sales forecasts and current stock levels.</p>
            
            <form method="POST">
                <div class="row">
                    <div class="col-md-8">
                        <div class="mb-3">
                            <label class="form-label">Select Product</label>
                            <select name="product_id" class="form-control" required>
                                <option value="">Choose a product...</option>
                                <?php
                                while ($product = $products->fetch_assoc()) {
                                    echo '<option value="' . $product['id'] . '">' . htmlspecialchars($product['name']) . '</option>';
                                }
                                ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="submit" name="run_optimization" class="btn btn-primary w-100 mb-3">
                            <i class="fas fa-magic"></i> Run Optimization
                        </button>
                    </div>
                </div>
            </form>
            
            <?php if ($optimization_result && isset($optimization_result['success'])): ?>
            <div class="mt-4 p-4" style="background: linear-gradient(135deg, #f0f7ff 0%, #f8f9ff 100%); border-radius: 12px; border-left: 4px solid #2563eb;">
                <h5 style="color: #0d3b66; font-weight: 700; margin-bottom: 20px;">📊 Optimization Results for <?php echo htmlspecialchars($optimization_result['product_name']); ?></h5>
                
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <p style="margin: 0; color: #666; font-size: 13px;">Current Stock</p>
                        <h4 style="margin: 5px 0 0 0; color: #2563eb;"><?php echo $optimization_result['current_stock']; ?> units</h4>
                    </div>
                    <div class="col-md-3 mb-3">
                        <p style="margin: 0; color: #666; font-size: 13px;">Days Until Stockout</p>
                        <h4 style="margin: 5px 0 0 0; color: #ff6b6b;"><?php echo $optimization_result['days_until_stockout']; ?></h4>
                    </div>
                    <div class="col-md-3 mb-3">
                        <p style="margin: 0; color: #666; font-size: 13px;">Avg Daily Demand</p>
                        <h4 style="margin: 5px 0 0 0; color: #ffa726;"><?php echo $optimization_result['average_daily_demand']; ?> units</h4>
                    </div>
                    <div class="col-md-3 mb-3">
                        <p style="margin: 0; color: #666; font-size: 13px;">Priority Level</p>
                        <h4 style="margin: 5px 0 0 0; text-transform: uppercase; color: <?php echo $optimization_result['priority'] == 'critical' ? '#ff6b6b' : ($optimization_result['priority'] == 'high' ? '#ffa726' : '#51cf66'); ?>"><?php echo $optimization_result['priority']; ?></h4>
                    </div>
                </div>
                
                <div class="mt-3">
                    <h6 style="color: #0d3b66; font-weight: 700;">Recommendations:</h6>
                    <?php foreach ($optimization_result['recommendations'] as $rec): ?>
                        <p style="margin: 5px 0; color: #2c3e50; font-size: 14px;">• <?php echo htmlspecialchars($rec); ?></p>
                    <?php endforeach; ?>
                </div>
                
                <div class="mt-3" style="padding-top: 15px; border-top: 1px solid rgba(0,0,0,0.1);">
                    <p style="margin: 0; color: #666;"><strong>Suggested Reorder Quantity:</strong> <?php echo $optimization_result['suggested_reorder_quantity']; ?> units</p>
                    <p style="margin: 5px 0; color: #666;"><strong>Optimal Stock Level:</strong> <?php echo $optimization_result['optimal_stock_level']; ?> units</p>
                </div>
            </div>
            <?php endif; ?>
        </div>
        
        <div class="content-section">
            <h3>AI-Powered Recommendations</h3>
            <p style="color: #7f8c8d; margin-bottom: 20px;">Smart suggestions to optimize stock levels and prevent stockouts.</p>
            
            <?php
            if ($inventory->num_rows > 0) {
                while ($item = $inventory->fetch_assoc()) {
                    $avg_daily = $item['avg_daily_sales'] ?? 0;
                    $current = $item['current_stock'];
                    $reorder = $item['reorder_level'];
                    
                    // Calculate days until stockout
                    if ($avg_daily > 0) {
                        $days_until_stockout = $current / $avg_daily;
                    } else {
                        $days_until_stockout = 999;
                    }
                    
                    // Determine priority
                    if ($days_until_stockout < 3) {
                        $priority = 'critical';
                        $priority_class = 'inventory-item critical';
                    } elseif ($current < $reorder) {
                        $priority = 'high';
                        $priority_class = 'inventory-item warning';
                    } else {
                        $priority = 'normal';
                        $priority_class = 'inventory-item';
                    }
                    
                    // Generate recommendations
                    $recommendations = [];
                    if ($days_until_stockout < 3) {
                        $recommendations[] = "🚨 URGENT: Will stock out in " . round($days_until_stockout, 1) . " days. Reorder immediately!";
                    } elseif ($current < $reorder) {
                        $rec_qty = round($item['total_sales'] * 1.2);
                        $recommendations[] = "⚠️ Below reorder level. Recommend ordering " . $rec_qty . " units.";
                    } else {
                        $recommendations[] = "✓ Stock is healthy. Current level is sufficient.";
                    }
                    
                    if ($days_until_stockout < 3) {
                        $recommendations[] = "📦 Consider increasing your reorder level from " . $reorder . " to " . round($reorder * 1.5) . " units.";
                    }
                    ?>
                    
                    <div class="<?php echo $priority_class; ?>">
                        <div style="display: flex; justify-content: space-between; align-items: start;">
                            <div style="flex: 1;">
                                <h5 style="margin: 0;"><?php echo htmlspecialchars($item['name']); ?></h5>
                                <p style="margin: 10px 0 5px 0; color: #7f8c8d;">
                                    <strong>Current Stock:</strong> <?php echo $current; ?> units | 
                                    <strong>Reorder Level:</strong> <?php echo $reorder; ?> units
                                </p>
                                <p style="margin: 5px 0; color: #7f8c8d;">
                                    <strong>30-Day Sales:</strong> <?php echo round($item['total_sales'] ?? 0); ?> units | 
                                    <strong>Daily Avg:</strong> <?php echo round($avg_daily, 1); ?> units
                                </p>
                                <p style="margin: 5px 0; color: #7f8c8d;">
                                    <strong>Days Until Stockout:</strong> 
                                    <?php echo ($days_until_stockout == 999) ? 'Unknown' : round($days_until_stockout, 1) . ' days'; ?>
                                </p>
                                
                                <div style="margin-top: 15px;">
                                    <?php foreach ($recommendations as $rec): ?>
                                        <p style="margin: 5px 0; color: #2c3e50; font-size: 14px;">
                                            <?php echo $rec; ?>
                                        </p>
                                    <?php endforeach; ?>
                                </div>
                                
                                <span class="priority-badge priority-<?php echo $priority; ?>" style="margin-top: 10px;">
                                    <?php echo strtoupper($priority); ?> PRIORITY
                                </span>
                            </div>
                            <div style="display: flex; flex-direction: column; gap: 10px; margin-left: 20px;">
                                <button class="btn btn-sm btn-info" onclick="openStockModal(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars($item['name']); ?>', <?php echo $current; ?>)">
                                    <i class="fas fa-boxes"></i> Update Stock
                                </button>
                                <button class="btn btn-sm btn-warning" onclick="openReorderModal(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars($item['name']); ?>', <?php echo $reorder; ?>)">
                                    <i class="fas fa-sync"></i> Set Reorder
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php
                }
            } else {
                echo '<p style="text-align: center; padding: 40px; color: #7f8c8d;">No products found. <a href="products.php">Add products</a> to see recommendations.</p>';
            }
            ?>
        </div>
    </div>
    
    <!-- Stock Update Modal -->
    <div class="modal fade" id="stockModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, #0d3b66 0%, #1a5490 100%); color: white;">
                    <h5 class="modal-title">Update Stock Level</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="product_id" id="stock_product_id">
                    <div class="modal-body">
                        <h6 id="stock_product_name" class="mb-3"></h6>
                        <p>Current Stock: <strong id="stock_current"></strong> units</p>
                        <div class="mb-3">
                            <label class="form-label">New Stock Level</label>
                            <input type="number" name="new_stock" class="form-control" min="0" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_stock" class="btn btn-primary">Update Stock</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Reorder Level Modal -->
    <div class="modal fade" id="reorderModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, #0d3b66 0%, #1a5490 100%); color: white;">
                    <h5 class="modal-title">Set Reorder Level</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="product_id" id="reorder_product_id">
                    <div class="modal-body">
                        <h6 id="reorder_product_name" class="mb-3"></h6>
                        <p>Current Reorder Level: <strong id="reorder_current"></strong> units</p>
                        <div class="mb-3">
                            <label class="form-label">New Reorder Level</label>
                            <input type="number" name="new_reorder" class="form-control" min="1" required>
                            <small class="text-muted">When stock drops below this level, you'll be alerted to reorder.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_reorder" class="btn btn-primary">Update Reorder Level</button>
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
            
            // Auto-dismiss alerts after 5 seconds
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                    bsAlert.close();
                }, 5000);
            });
        });
        
        // Open Stock Update Modal
        function openStockModal(productId, productName, currentStock) {
            document.getElementById('stock_product_id').value = productId;
            document.getElementById('stock_product_name').textContent = productName;
            document.getElementById('stock_current').textContent = currentStock;
            
            var stockModal = new bootstrap.Modal(document.getElementById('stockModal'));
            stockModal.show();
        }
        
        // Open Reorder Level Modal
        function openReorderModal(productId, productName, currentReorder) {
            document.getElementById('reorder_product_id').value = productId;
            document.getElementById('reorder_product_name').textContent = productName;
            document.getElementById('reorder_current').textContent = currentReorder;
            
            var reorderModal = new bootstrap.Modal(document.getElementById('reorderModal'));
            reorderModal.show();
        }
        
        // Export inventory to CSV
        function exportInventory() {
            window.location.href = 'inventory_optimization.php?export_inventory=1';
        }
    </script>
</body>
</html>
