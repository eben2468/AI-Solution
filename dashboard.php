<?php
include 'config.php';
checkAuth();

$user_id = $_SESSION['user_id'];

// Get dashboard statistics
$stats = [];

// Total products
$result = $conn->query("SELECT COUNT(*) as count FROM products WHERE user_id = $user_id");
$stats['total_products'] = $result->fetch_assoc()['count'];

// Total sales (last 30 days)
$result = $conn->query("SELECT SUM(sale_amount) as total FROM sales WHERE user_id = $user_id AND sale_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
$row = $result->fetch_assoc();
$stats['total_sales'] = $row['total'] ?? 0;

// Low stock alerts
$result = $conn->query("SELECT COUNT(*) as count FROM inventory WHERE user_id = $user_id AND current_stock < reorder_level");
$stats['low_stock_alerts'] = $result->fetch_assoc()['count'];

// Recent forecasts
$result = $conn->query("SELECT COUNT(*) as count FROM forecast_results WHERE user_id = $user_id AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
$stats['recent_forecasts'] = $result->fetch_assoc()['count'];

// Get products for inventory health
$products = $conn->query("SELECT p.id, p.name, p.current_stock, p.reorder_level, IFNULL(SUM(s.quantity_sold), 0) as last_sales 
    FROM products p 
    LEFT JOIN sales s ON p.id = s.product_id AND s.sale_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    WHERE p.user_id = $user_id
    GROUP BY p.id
    LIMIT 5");

$recent_notifications = $conn->query("SELECT * FROM notifications WHERE user_id = $user_id ORDER BY created_at DESC LIMIT 5");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - AIDFOS</title>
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
        
        .sidebar-header small {
            display: block;
            opacity: 0.8;
            margin-top: 5px;
        }
        
        .sidebar-menu {
            list-style: none;
            padding: 20px 0;
        }
        
        .sidebar-menu li {
            padding: 0;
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
        
        .sidebar-menu a i {
            font-size: 1.1rem;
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
        
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 35px;
            gap: 20px;
        }
        
        .search-bar {
            flex: 1;
            max-width: 400px;
        }
        
        .search-bar input {
            width: 100%;
            padding: 12px 20px;
            border: 2px solid #e3f2fd;
            border-radius: 25px;
            background: white;
            color: #0d3b66;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        
        .search-bar input::placeholder {
            color: #aaa;
        }
        
        .search-bar input:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37,99,235,0.1);
        }
        
        .header {
            margin-bottom: 10px;
        }
        
        .header h1 {
            font-size: 2rem;
            font-weight: 800;
            color: #0d3b66;
            margin-bottom: 5px;
        }
        
        .header p {
            color: #7f8c8d;
            font-size: 0.95rem;
        }
        
        .categories-section {
            margin-bottom: 40px;
        }
        
        .categories-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: #0d3b66;
            margin-bottom: 20px;
        }
        
        .categories-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 18px;
            margin-bottom: 35px;
        }
        
        .category-card {
            border-radius: 18px;
            padding: 25px 20px;
            color: white;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            position: relative;
            overflow: hidden;
            box-shadow: 0 6px 20px rgba(0,0,0,0.12);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 160px;
        }
        
        .category-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 12px 30px rgba(0,0,0,0.18);
        }
        
        .category-card i {
            font-size: 2.5rem;
            margin-bottom: 12px;
            background: rgba(255,255,255,0.2);
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .category-card h5 {
            margin: 12px 0 8px 0;
            font-weight: 700;
            font-size: 1.1rem;
        }
        
        .category-card p {
            font-size: 0.85rem;
            opacity: 0.9;
            margin: 0;
        }
        
        .category-products { background: linear-gradient(135deg, #6C5CE7 0%, #5f4bd4 100%); }
        .category-low-stock { background: linear-gradient(135deg, #FF6B9D 0%, #ff5a8c 100%); }
        .category-sales { background: linear-gradient(135deg, #00B4D8 0%, #0096c1 100%); }
        .category-forecast { background: linear-gradient(135deg, #2563eb 0%, #1e40af 100%); }
        
        .content-section {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            border-top: 4px solid #2563eb;
        }
        
        .content-section h3 {
            font-size: 1.3rem;
            font-weight: 700;
            color: #0d3b66;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e3f2fd;
        }
        
        .inventory-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px;
            margin-bottom: 12px;
            background: linear-gradient(135deg, #f8f9ff 0%, #f0f5fb 100%);
            border-radius: 12px;
            border-left: 4px solid #2563eb;
            transition: all 0.3s ease;
        }
        
        .inventory-item:hover {
            transform: translateX(6px);
            box-shadow: 0 6px 16px rgba(37,99,235,0.12);
        }
        
        .inventory-item-info {
            flex: 1;
        }
        
        .inventory-item strong {
            color: #0d3b66;
            display: block;
            margin-bottom: 4px;
            font-size: 0.95rem;
        }
        
        .inventory-item small {
            color: #999;
            font-size: 0.85rem;
        }
        
        .stock-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 700;
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
        }
        
        .stock-badge:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 14px rgba(0,0,0,0.15);
        }
        
        .stock-low {
            background: linear-gradient(135deg, #ff6b6b 0%, #ff5252 100%);
            color: white;
        }
        
        .stock-normal {
            background: linear-gradient(135deg, #51cf66 0%, #40c057 100%);
            color: white;
        }
        
        .notification-item {
            padding: 16px;
            margin-bottom: 12px;
            background: linear-gradient(135deg, #f8f9ff 0%, #f0f5fb 100%);
            border-radius: 12px;
            border-left: 4px solid #2563eb;
            transition: all 0.3s ease;
        }
        
        .notification-item:hover {
            background: linear-gradient(135deg, #f0f7ff 0%, #e8f0f7 100%);
        }
        
        .notification-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 8px;
        }
        
        .notification-header strong {
            color: #0d3b66;
            font-size: 0.95rem;
        }
        
        .notification-date {
            color: #999;
            font-size: 0.8rem;
        }
        
        .notification-message {
            color: #666;
            font-size: 0.9rem;
            margin: 0;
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
            
            .header h1 {
                font-size: 1.6rem;
            }
            
            .top-bar {
                flex-direction: column;
            }
            
            .search-bar {
                max-width: 100%;
            }
            
            .categories-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar Toggle Button -->
    <button class="sidebar-toggle" id="sidebarToggle">
        <i class="fas fa-bars"></i>
    </button>
    
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h5>⚡ AIDFOS</h5>
            <small>Inventory AI</small>
        </div>
        <ul class="sidebar-menu">
            <li><a href="dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
            <li><a href="products.php"><i class="fas fa-boxes"></i> Products</a></li>
            <li><a href="sales_upload.php"><i class="fas fa-upload"></i> Sales Upload</a></li>
            <li><a href="forecasting.php"><i class="fas fa-chart-line"></i> Forecasting</a></li>
            <li><a href="inventory_optimization.php"><i class="fas fa-cube"></i> Inventory</a></li>
            <li><a href="sentiment.php"><i class="fas fa-comments"></i> Sentiment Analysis</a></li>
            <li><a href="reports.php"><i class="fas fa-file-pdf"></i> Reports</a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
        </ul>
    </div>
    
    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <div class="top-bar">
            <div class="header">
                <h1>Welcome back, <?php echo htmlspecialchars($_SESSION['username']); ?>! 👋</h1>
                <p>Here's what's happening with your inventory today</p>
            </div>
            <div class="search-bar">
                <input type="text" placeholder="Search products, sales, forecasts...">
            </div>
        </div>
        
        <!-- Categories Section -->
        <div class="categories-section">
            <h3 class="categories-title">Quick Categories</h3>
            <div class="categories-grid">
                <div class="category-card category-products">
                    <i class="fas fa-boxes"></i>
                    <h5>Total Products</h5>
                    <p><?php echo $stats['total_products']; ?> products</p>
                </div>
                <div class="category-card category-low-stock">
                    <i class="fas fa-bell"></i>
                    <h5>Alerts</h5>
                    <p><?php echo $stats['low_stock_alerts']; ?> low stock</p>
                </div>
                <div class="category-card category-sales">
                    <i class="fas fa-chart-line"></i>
                    <h5>Recent Sales</h5>
                    <p><?php echo CURRENCY_SYMBOL; ?><?php echo number_format($stats['total_sales'], 0); ?></p>
                </div>
                <div class="category-card category-forecast">
                    <i class="fas fa-star"></i>
                    <h5>Forecasts</h5>
                    <p><?php echo $stats['recent_forecasts']; ?> new</p>
                </div>
            </div>
        </div>
        
        <!-- Inventory Health -->
        <div class="content-section">
            <h3>📦 Inventory Health</h3>
            <?php
            if ($products->num_rows > 0) {
                while ($product = $products->fetch_assoc()) {
                    $status_class = $product['current_stock'] < $product['reorder_level'] ? 'stock-low' : 'stock-normal';
                    $status_text = $product['current_stock'] < $product['reorder_level'] ? 'Low Stock' : 'Healthy';
                    ?>
                    <div class="inventory-item">
                        <div class="inventory-item-info">
                            <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                            <small>Current: <?php echo $product['current_stock']; ?> | Reorder Level: <?php echo $product['reorder_level']; ?> | Last Sales: <?php echo $product['last_sales']; ?> units</small>
                        </div>
                        <span class="stock-badge <?php echo $status_class; ?>"><?php echo $status_text; ?></span>
                    </div>
                    <?php
                }
            } else {
                echo '<p style="color: #7f8c8d; text-align: center; padding: 20px;">No products yet. <a href="products.php" style="color: #2563eb; text-decoration: none; font-weight: 600;">Add products</a> to get started.</p>';
            }
            ?>
        </div>
        
        <!-- Recent Notifications -->
        <div class="content-section">
            <h3>🔔 Recent Notifications</h3>
            <?php
            if ($recent_notifications->num_rows > 0) {
                while ($notif = $recent_notifications->fetch_assoc()) {
                    ?>
                    <div class="notification-item">
                        <div class="notification-header">
                            <strong><?php echo htmlspecialchars($notif['title']); ?></strong>
                            <span class="notification-date"><?php echo date('M d, Y', strtotime($notif['created_at'])); ?></span>
                        </div>
                        <p class="notification-message"><?php echo htmlspecialchars($notif['message']); ?></p>
                    </div>
                    <?php
                }
            } else {
                echo '<p style="color: #7f8c8d; text-align: center; padding: 20px;">No notifications yet.</p>';
            }
            ?>
        </div>
    </div>
    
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
</body>
</html>
