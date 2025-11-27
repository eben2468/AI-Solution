<?php
include 'config.php';
checkAuth();

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';

// Handle date range filter
$start_date = isset($_GET['start_date']) && !empty($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) && !empty($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');

// Export to CSV functionality
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    $export_type = $_GET['type'] ?? 'sales';
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=report_' . $export_type . '_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    
    if ($export_type == 'sales') {
        // Export sales report
        fputcsv($output, ['Product Name', 'SKU', 'Units Sold', 'Revenue', 'Avg Price']);
        
        $query = "SELECT p.name, p.sku, 
                  COALESCE(SUM(s.quantity_sold), 0) as qty_sold,
                  COALESCE(SUM(s.sale_amount), 0) as revenue
                  FROM products p
                  LEFT JOIN sales s ON p.id = s.product_id AND s.sale_date BETWEEN '$start_date' AND '$end_date'
                  WHERE p.user_id = $user_id
                  GROUP BY p.id
                  ORDER BY revenue DESC";
        
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            $avg_price = $row['qty_sold'] > 0 ? $row['revenue'] / $row['qty_sold'] : 0;
            fputcsv($output, [
                $row['name'],
                $row['sku'] ?? 'N/A',
                $row['qty_sold'],
                number_format($row['revenue'], 2),
                number_format($avg_price, 2)
            ]);
        }
    } elseif ($export_type == 'inventory') {
        // Export inventory report
        fputcsv($output, ['Product Name', 'SKU', 'Current Stock', 'Reorder Level', 'Status', 'Days Until Stockout']);
        
        $query = "SELECT p.name, p.sku, p.current_stock, p.reorder_level, i.days_until_stockout
                  FROM products p
                  LEFT JOIN inventory i ON p.id = i.product_id
                  WHERE p.user_id = $user_id
                  ORDER BY p.current_stock ASC";
        
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            $status = $row['current_stock'] <= $row['reorder_level'] ? 'Low Stock' : 'In Stock';
            fputcsv($output, [
                $row['name'],
                $row['sku'] ?? 'N/A',
                $row['current_stock'],
                $row['reorder_level'],
                $status,
                $row['days_until_stockout'] ?? 'N/A'
            ]);
        }
    } elseif ($export_type == 'sentiment') {
        // Export sentiment report
        fputcsv($output, ['Product', 'Review Text', 'Sentiment', 'Score', 'Date']);
        
        $query = "SELECT p.name, s.review_text, s.sentiment_label, s.sentiment_score, s.created_at
                  FROM sentiment_results s
                  LEFT JOIN products p ON s.product_id = p.id
                  WHERE s.user_id = $user_id AND DATE(s.created_at) BETWEEN '$start_date' AND '$end_date'
                  ORDER BY s.created_at DESC";
        
        $result = $conn->query($query);
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [
                $row['name'] ?? 'General',
                $row['review_text'],
                ucfirst($row['sentiment_label']),
                $row['sentiment_score'],
                $row['created_at']
            ]);
        }
    }
    
    fclose($output);
    exit();
}

// Get report data with date filter
$total_sales = $conn->query("SELECT SUM(sale_amount) as total FROM sales WHERE user_id = $user_id AND sale_date BETWEEN '$start_date' AND '$end_date'");
$sales_data = $total_sales->fetch_assoc();

$total_units = $conn->query("SELECT SUM(quantity_sold) as total FROM sales WHERE user_id = $user_id AND sale_date BETWEEN '$start_date' AND '$end_date'");
$units_data = $total_units->fetch_assoc();

$product_performance = $conn->query("
    SELECT p.id, p.name, p.sku,
    COALESCE(SUM(s.quantity_sold), 0) as qty_sold,
    COALESCE(SUM(s.sale_amount), 0) as revenue
    FROM products p
    LEFT JOIN sales s ON p.id = s.product_id AND s.sale_date BETWEEN '$start_date' AND '$end_date'
    WHERE p.user_id = $user_id
    GROUP BY p.id
    ORDER BY revenue DESC
    LIMIT 20
");

$forecast_accuracy = $conn->query("SELECT f.*, p.name as product_name FROM forecast_results f LEFT JOIN products p ON f.product_id = p.id WHERE f.user_id = $user_id ORDER BY f.created_at DESC LIMIT 10");

// Get inventory status
$low_stock_items = $conn->query("SELECT COUNT(*) as count FROM products WHERE user_id = $user_id AND current_stock <= reorder_level")->fetch_assoc()['count'];
$total_products = $conn->query("SELECT COUNT(*) as count FROM products WHERE user_id = $user_id")->fetch_assoc()['count'];

// Get sentiment summary
$sentiment_summary = $conn->query("
    SELECT 
        COUNT(*) as total_reviews,
        SUM(CASE WHEN sentiment_label = 'positive' THEN 1 ELSE 0 END) as positive,
        SUM(CASE WHEN sentiment_label = 'negative' THEN 1 ELSE 0 END) as negative,
        SUM(CASE WHEN sentiment_label = 'neutral' THEN 1 ELSE 0 END) as neutral,
        AVG(sentiment_score) as avg_score
    FROM sentiment_results 
    WHERE user_id = $user_id AND DATE(created_at) BETWEEN '$start_date' AND '$end_date'
")->fetch_assoc();

// Sales trend data for chart
$sales_trend = $conn->query("
    SELECT DATE(sale_date) as date, SUM(sale_amount) as total
    FROM sales
    WHERE user_id = $user_id AND sale_date BETWEEN '$start_date' AND '$end_date'
    GROUP BY DATE(sale_date)
    ORDER BY date ASC
");

$trend_dates = [];
$trend_amounts = [];
while ($row = $sales_trend->fetch_assoc()) {
    $trend_dates[] = date('M d', strtotime($row['date']));
    $trend_amounts[] = $row['total'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - AIDFOS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        
        .btn-primary {
            background: linear-gradient(135deg, #2563eb 0%, #1e40af 100%);
            border: none;
            margin-right: 10px;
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
        
        .stat-box {
            background: linear-gradient(135deg, #f0f7ff 0%, #f8f9ff 100%);
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 15px;
            border-left: 4px solid #2563eb;
            transition: all 0.3s ease;
        }
        
        .stat-box:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(37,99,235,0.12);
        }
        
        .stat-box p {
            color: #666;
            margin-bottom: 8px;
            font-weight: 500;
        }
        
        .stat-box h3 {
            margin: 0;
            color: #0d3b66;
            font-weight: 800;
            font-size: 2rem;
            border: none;
            padding: 0;
        }
        
        .table {
            margin-bottom: 0;
            border-radius: 12px;
            overflow: hidden;
        }
        
        .table thead {
            background: linear-gradient(135deg, #2563eb 0%, #1e40af 100%);
            color: white;
        }
        
        .table thead th {
            border: none;
            font-weight: 700;
            padding: 15px;
        }
        
        .table tbody tr {
            transition: background 0.3s ease;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .table tbody tr:hover {
            background: #f8f9ff;
        }
        
        .table tbody td {
            padding: 15px;
            vertical-align: middle;
        }
        
        .report-table {
            margin-top: 20px;
            overflow: hidden;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        
        .chart-container {
            position: relative;
            height: 350px;
            margin: 30px 0;
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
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
                padding-top: 80px;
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
        
        @media print {
            .sidebar {
                display: none;
            }
            
            .main-content {
                margin-left: 0;
                padding: 20px;
            }
            
            .header button,
            .content-section form {
                display: none;
            }
            
            .content-section {
                page-break-inside: avoid;
                box-shadow: none;
                border: 1px solid #ddd;
            }
            
            body {
                background: white;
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
            <li><a href="inventory_optimization.php"><i class="fas fa-cube"></i> Inventory</a></li>
            <li><a href="sentiment.php"><i class="fas fa-comments"></i> Sentiment</a></li>
            <li><a href="reports.php" class="active"><i class="fas fa-file-pdf"></i> Reports</a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
        </ul>
    </div>
    
    <div class="main-content" id="mainContent">
        <div class="header">
            <h1>📊 Reports & Analytics</h1>
            <div>
                <button type="button" class="btn btn-primary" onclick="showExportModal()">
                    <i class="fas fa-download"></i> Export
                </button>
                <button type="button" class="btn btn-primary" onclick="printReport()">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
        </div>
        
        <!-- Date Range Filter -->
        <div class="content-section">
            <form method="GET" action="reports.php" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" style="color: #0d3b66; font-weight: 600;">Start Date</label>
                    <input type="date" name="start_date" class="form-control" value="<?php echo $start_date; ?>" style="border: 2px solid #e3f2fd; border-radius: 8px;">
                </div>
                <div class="col-md-4">
                    <label class="form-label" style="color: #0d3b66; font-weight: 600;">End Date</label>
                    <input type="date" name="end_date" class="form-control" value="<?php echo $end_date; ?>" style="border: 2px solid #e3f2fd; border-radius: 8px;">
                </div>
                <div class="col-md-4">
                    <label class="form-label" style="visibility: hidden;">Filter</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter"></i> Apply Filter
                    </button>
                </div>
            </form>
            <p style="margin-top: 15px; color: #666; font-size: 14px;">
                <i class="fas fa-info-circle"></i> Showing data from <strong><?php echo date('M d, Y', strtotime($start_date)); ?></strong> to <strong><?php echo date('M d, Y', strtotime($end_date)); ?></strong>
            </p>
        </div>
        
        <!-- Financial Summary -->
        <div class="content-section">
            <h3>💰 Financial Summary</h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px;">
                <div class="stat-box">
                    <p>Total Revenue</p>
                    <h3><?php echo CURRENCY_SYMBOL; ?><?php echo number_format($sales_data['total'] ?? 0, 2); ?></h3>
                </div>
                <div class="stat-box">
                    <p>Total Units Sold</p>
                    <h3><?php echo number_format($units_data['total'] ?? 0); ?></h3>
                </div>
                <div class="stat-box">
                    <p>Total Products</p>
                    <h3><?php echo $total_products; ?></h3>
                </div>
                <div class="stat-box" style="border-left-color: <?php echo $low_stock_items > 0 ? '#ff6b6b' : '#51cf66'; ?>;">
                    <p>Low Stock Items</p>
                    <h3 style="color: <?php echo $low_stock_items > 0 ? '#ff6b6b' : '#51cf66'; ?>;"><?php echo $low_stock_items; ?></h3>
                </div>
            </div>
            
            <!-- Sales Trend Chart -->
            <?php if (count($trend_dates) > 0): ?>
            <h4 style="color: #0d3b66; font-weight: 700; margin-top: 30px; margin-bottom: 15px;">Sales Trend</h4>
            <div class="chart-container">
                <canvas id="salesTrendChart"></canvas>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Product Performance -->
        <div class="content-section">
            <h3>🏆 Product Performance</h3>
            
            <div class="table-responsive report-table">
                <table class="table">
                    <thead class="table-light">
                        <tr>
                            <th>Product Name</th>
                            <th>SKU</th>
                            <th>Units Sold</th>
                            <th>Revenue</th>
                            <th>Avg Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($product_performance->num_rows > 0) {
                            while ($product = $product_performance->fetch_assoc()) {
                                $avg_price = $product['qty_sold'] > 0 ? $product['revenue'] / $product['qty_sold'] : 0;
                                ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($product['name']); ?></strong></td>
                                    <td><span style="color: #666; font-size: 13px;"><?php echo htmlspecialchars($product['sku'] ?? 'N/A'); ?></span></td>
                                    <td><?php echo number_format($product['qty_sold']); ?></td>
                                    <td><strong><?php echo CURRENCY_SYMBOL; ?><?php echo number_format($product['revenue'], 2); ?></strong></td>
                                    <td><?php echo CURRENCY_SYMBOL; ?><?php echo number_format($avg_price, 2); ?></td>
                                </tr>
                                <?php
                            }
                        } else {
                            echo '<tr><td colspan="5" style="text-align: center; padding: 40px; color: #7f8c8d;">No sales data for selected period.</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Forecast History -->
        <div class="content-section">
            <h3>🎯 Forecast History</h3>
            
            <div class="table-responsive report-table">
                <table class="table">
                    <thead class="table-light">
                        <tr>
                            <th>Product</th>
                            <th>Forecast Date</th>
                            <th>Predicted Demand</th>
                            <th>Confidence</th>
                            <th>Trend</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($forecast_accuracy->num_rows > 0) {
                            while ($forecast = $forecast_accuracy->fetch_assoc()) {
                                $trend_color = '';
                                if ($forecast['trend'] == 'increasing') $trend_color = 'success';
                                elseif ($forecast['trend'] == 'decreasing') $trend_color = 'danger';
                                else $trend_color = 'secondary';
                                ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($forecast['product_name'] ?? 'N/A'); ?></strong></td>
                                    <td><?php echo date('M d, Y', strtotime($forecast['forecast_date'])); ?></td>
                                    <td><?php echo number_format($forecast['predicted_demand']); ?> units</td>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <div style="width: 100px; height: 8px; background: #e0e0e0; border-radius: 4px; overflow: hidden;">
                                                <div style="width: <?php echo round($forecast['confidence_score'] * 100); ?>%; height: 100%; background: linear-gradient(135deg, #51cf66 0%, #4ecdc4 100%);"></div>
                                            </div>
                                            <span style="font-weight: 600; color: #51cf66;"><?php echo round($forecast['confidence_score'] * 100, 1); ?>%</span>
                                        </div>
                                    </td>
                                    <td><span class="badge bg-<?php echo $trend_color; ?>"><?php echo ucfirst($forecast['trend']); ?></span></td>
                                </tr>
                                <?php
                            }
                        } else {
                            echo '<tr><td colspan="5" style="text-align: center; padding: 40px; color: #7f8c8d;">No forecasts generated yet.</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Sentiment Analysis Summary -->
        <?php if ($sentiment_summary && $sentiment_summary['total_reviews'] > 0): ?>
        <div class="content-section">
            <h3>💬 Customer Sentiment Summary</h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 20px; margin-bottom: 20px;">
                <div class="stat-box" style="border-left-color: #51cf66;">
                    <p>Positive</p>
                    <h3 style="color: #51cf66;"><?php echo $sentiment_summary['positive'] ?? 0; ?></h3>
                    <small style="color: #666;"><?php echo $sentiment_summary['total_reviews'] > 0 ? round(($sentiment_summary['positive'] / $sentiment_summary['total_reviews']) * 100, 1) : 0; ?>%</small>
                </div>
                <div class="stat-box" style="border-left-color: #ffd93d;">
                    <p>Neutral</p>
                    <h3 style="color: #ffd93d;"><?php echo $sentiment_summary['neutral'] ?? 0; ?></h3>
                    <small style="color: #666;"><?php echo $sentiment_summary['total_reviews'] > 0 ? round(($sentiment_summary['neutral'] / $sentiment_summary['total_reviews']) * 100, 1) : 0; ?>%</small>
                </div>
                <div class="stat-box" style="border-left-color: #ff6b6b;">
                    <p>Negative</p>
                    <h3 style="color: #ff6b6b;"><?php echo $sentiment_summary['negative'] ?? 0; ?></h3>
                    <small style="color: #666;"><?php echo $sentiment_summary['total_reviews'] > 0 ? round(($sentiment_summary['negative'] / $sentiment_summary['total_reviews']) * 100, 1) : 0; ?>%</small>
                </div>
                <div class="stat-box">
                    <p>Avg Sentiment Score</p>
                    <h3><?php echo round($sentiment_summary['avg_score'] ?? 0, 2); ?></h3>
                    <small style="color: #666;">Range: -1 to 1</small>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Export Modal -->
    <div class="modal fade" id="exportModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, #2563eb 0%, #1e40af 100%); color: white;">
                    <h5 class="modal-title"><i class="fas fa-download"></i> Export Report</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p style="color: #666; margin-bottom: 20px;">Select the type of report you want to export:</p>
                    <div class="d-grid gap-3">
                        <button type="button" class="btn btn-outline-primary" onclick="exportReport('sales')">
                            <i class="fas fa-chart-line"></i> Sales Performance Report
                        </button>
                        <button type="button" class="btn btn-outline-primary" onclick="exportReport('inventory')">
                            <i class="fas fa-boxes"></i> Inventory Status Report
                        </button>
                        <button type="button" class="btn btn-outline-primary" onclick="exportReport('sentiment')">
                            <i class="fas fa-comments"></i> Sentiment Analysis Report
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Show export modal
        function showExportModal() {
            const modal = new bootstrap.Modal(document.getElementById('exportModal'));
            modal.show();
        }
        
        // Export report to CSV
        function exportReport(type) {
            const startDate = '<?php echo $start_date; ?>';
            const endDate = '<?php echo $end_date; ?>';
            window.location.href = `reports.php?export=csv&type=${type}&start_date=${startDate}&end_date=${endDate}`;
            
            // Close modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('exportModal'));
            if (modal) modal.hide();
        }
        
        // Print report
        function printReport() {
            window.print();
        }
        
        // Sales trend chart
        <?php if (count($trend_dates) > 0): ?>
        const ctx = document.getElementById('salesTrendChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($trend_dates); ?>,
                datasets: [{
                    label: 'Sales Revenue (<?php echo CURRENCY_SYMBOL; ?>)',
                    data: <?php echo json_encode($trend_amounts); ?>,
                    borderColor: '#2563eb',
                    backgroundColor: 'rgba(37, 99, 235, 0.1)',
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointRadius: 5,
                    pointHoverRadius: 7,
                    pointBackgroundColor: '#2563eb',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                        labels: {
                            font: { size: 14, weight: '600' },
                            color: '#1a237e',
                            padding: 20,
                            usePointStyle: true
                        }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(0, 0, 0, 0.8)',
                        padding: 12,
                        titleFont: { size: 14, weight: 'bold' },
                        bodyFont: { size: 13 },
                        borderColor: '#2563eb',
                        borderWidth: 1,
                        callbacks: {
                            label: function(context) {
                                return 'Revenue: <?php echo CURRENCY_SYMBOL; ?>' + context.parsed.y.toFixed(2);
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return '<?php echo CURRENCY_SYMBOL; ?>' + value.toFixed(2);
                            },
                            font: { size: 12 },
                            color: '#666'
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        }
                    },
                    x: {
                        ticks: {
                            font: { size: 12 },
                            color: '#666'
                        },
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
        <?php endif; ?>
    </script>
    
    <script>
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
    </script>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
