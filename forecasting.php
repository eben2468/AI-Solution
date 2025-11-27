<?php
include 'config.php';
checkAuth();

$user_id = $_SESSION['user_id'];
$forecast_data = null;
$error = '';
$message = '';
$selected_product_id = null;

// Generate forecast
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['generate_forecast'])) {
    $selected_product_id = isset($_POST['product_id']) && $_POST['product_id'] != '' ? intval($_POST['product_id']) : null;
    $days_ahead = isset($_POST['days_ahead']) ? intval($_POST['days_ahead']) : 30;
    
    // Build query based on product selection
    $where_clause = "user_id = $user_id";
    if ($selected_product_id) {
        $where_clause .= " AND product_id = $selected_product_id";
    }
    
    // Export sales to CSV
    $result = $conn->query("SELECT product_id, quantity_sold, sale_date FROM sales WHERE $where_clause ORDER BY sale_date");
    
    if ($result->num_rows > 0) {
        $csv_file = UPLOAD_DIR . 'forecast_' . $user_id . '_' . time() . '.csv';
        $csv_handle = fopen($csv_file, 'w');
        
        // Write header
        fputcsv($csv_handle, ['product_id', 'quantity_sold', 'sale_date']);
        
        // Write data
        while ($row = $result->fetch_assoc()) {
            fputcsv($csv_handle, [$row['product_id'], $row['quantity_sold'], $row['sale_date']]);
        }
        
        fclose($csv_handle);
        
        // Call Python script with parameters
        $python_cmd = "python src/python/forecast_model.py " . escapeshellarg($csv_file);
        if ($selected_product_id) {
            $python_cmd .= " " . escapeshellarg($selected_product_id);
        } else {
            $python_cmd .= " 0";  // 0 means all products
        }
        $python_cmd .= " " . escapeshellarg($days_ahead);
        $python_cmd .= " 2>&1";
        
        $output = shell_exec($python_cmd);
        $forecast_data = json_decode($output, true);
        
        if (isset($forecast_data['success']) && $forecast_data['success']) {
            // Store results in database only if a specific product was selected
            if ($selected_product_id) {
                foreach ($forecast_data['forecasts'] as $forecast) {
                    $forecast_date = $forecast['date'];
                    $predicted_demand = $forecast['predicted_demand'];
                    $confidence = $forecast['confidence_score'];
                    $trend = $forecast_data['trend'];
                    
                    $stmt = $conn->prepare("INSERT INTO forecast_results (user_id, product_id, forecast_date, predicted_demand, confidence_score, trend) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("iisids", $user_id, $selected_product_id, $forecast_date, $predicted_demand, $confidence, $trend);
                    $stmt->execute();
                    $stmt->close();
                }
                $message = "Forecast generated successfully and saved to history!";
            } else {
                // For "all products" forecast, just show results without saving
                $message = "Forecast generated successfully! (Note: Forecasts for all products are not saved to history. Select a specific product to save forecast results.)";
            }
        } elseif (isset($forecast_data['error'])) {
            $error = "Forecast Error: " . $forecast_data['error'];
        } else {
            $error = "Failed to generate forecast. Raw output: " . $output;
        }
        
        // Clean up CSV file
        if (file_exists($csv_file)) {
            unlink($csv_file);
        }
    } else {
        $error = "No sales data available for forecasting. Please upload sales data first.";
    }
}

// Delete forecast record
if (isset($_GET['delete_forecast'])) {
    $forecast_id = intval($_GET['delete_forecast']);
    $stmt = $conn->prepare("DELETE FROM forecast_results WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $forecast_id, $user_id);
    if ($stmt->execute()) {
        $message = "Forecast record deleted successfully!";
        header('Location: forecasting.php');
        exit();
    }
}

// Clear all forecasts
if (isset($_POST['clear_forecasts'])) {
    $stmt = $conn->prepare("DELETE FROM forecast_results WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    if ($stmt->execute()) {
        $message = "All forecast records cleared successfully!";
        header('Location: forecasting.php');
        exit();
    }
}

// Export forecasts to CSV
if (isset($_GET['export_forecasts'])) {
    $export_result = $conn->query("SELECT * FROM forecast_results WHERE user_id = $user_id ORDER BY created_at DESC");
    
    if ($export_result->num_rows > 0) {
        // Set headers for CSV download
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=forecasts_' . date('Y-m-d') . '.csv');
        
        $output = fopen('php://output', 'w');
        
        // Add CSV headers
        fputcsv($output, ['ID', 'Product ID', 'Forecast Date', 'Predicted Demand', 'Confidence Score', 'Trend', 'Created At']);
        
        // Add data rows
        while ($row = $export_result->fetch_assoc()) {
            fputcsv($output, [
                $row['id'],
                $row['product_id'],
                $row['forecast_date'],
                $row['predicted_demand'],
                round($row['confidence_score'] * 100, 2) . '%',
                $row['trend'],
                $row['created_at']
            ]);
        }
        
        fclose($output);
        exit();
    }
}

// Get products for dropdown
$products = $conn->query("SELECT id, name FROM products WHERE user_id = $user_id");

// Get forecast history
$forecast_history = $conn->query("SELECT * FROM forecast_results WHERE user_id = $user_id ORDER BY created_at DESC LIMIT 10");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forecasting - AIDFOS</title>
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
            padding: 12px 30px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(37,99,235,0.4);
            color: white;
        }
        
        .forecast-card {
            border-left: 4px solid #2563eb;
            padding: 20px;
            background: linear-gradient(135deg, #f0f7ff 0%, #f8f9ff 100%);
            border-radius: 12px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }
        
        .forecast-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(37,99,235,0.12);
        }
        
        .forecast-card strong {
            color: #0d3b66;
            font-weight: 700;
        }
        
        .chart-container {
            position: relative;
            height: 400px;
            margin: 30px 0;
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        
        .stat-box {
            background: linear-gradient(135deg, #f0f7ff 0%, #f8f9ff 100%);
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 15px;
            border-left: 4px solid #2563eb;
            transition: all 0.3s ease;
        }
        
        .stat-box:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(37,99,235,0.12);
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
            <li><a href="forecasting.php" class="active"><i class="fas fa-chart-line"></i> Forecasting</a></li>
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
                <h1>📈 AI Demand Forecasting</h1>
                <p style="color: #666; margin: 0;">Predict future product demand using machine learning</p>
            </div>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show"><?php echo $message; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show"><?php echo $error; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        
        <!-- Forecast Generation -->
        <div class="content-section">
            <h3>Generate Forecast</h3>
            <p style="color: #7f8c8d; margin-bottom: 20px;">Use AI to predict future demand for your products based on historical sales data.</p>
            
            <form method="POST">
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Select Product (Optional)</label>
                            <select name="product_id" class="form-control">
                                <option value="">All Products</option>
                                <?php
                                while ($product = $products->fetch_assoc()) {
                                    echo '<option value="' . $product['id'] . '">' . htmlspecialchars($product['name']) . '</option>';
                                }
                                ?>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label class="form-label">Forecast Days Ahead</label>
                            <input type="number" name="days_ahead" class="form-control" value="30" min="1" max="90">
                        </div>
                    </div>
                </div>
                
                <button type="submit" name="generate_forecast" class="btn btn-primary">
                    <i class="fas fa-magic"></i> Generate AI Forecast
                </button>
            </form>
        </div>
        
        <!-- Forecast Results -->
        <?php if ($forecast_data && isset($forecast_data['success'])): ?>
        <div class="content-section">
            <h3>📊 Forecast Results</h3>
            
            <div class="row">
                <div class="col-md-4">
                    <div class="stat-box">
                        <strong>📊 Trend:</strong> <span style="text-transform: uppercase; color: #2563eb; font-weight: 700;"><?php echo $forecast_data['trend']; ?></span>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-box">
                        <strong>📈 Avg Daily Demand:</strong> <span style="color: #2563eb; font-weight: 700;"><?php echo $forecast_data['avg_demand']; ?> units</span>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-box">
                        <strong>🎯 Peak Day:</strong> <span style="color: #2563eb; font-weight: 700;"><?php echo $forecast_data['peak_day']; ?></span>
                    </div>
                </div>
            </div>
            
            <div class="chart-container">
                <canvas id="forecastChart"></canvas>
            </div>
            
            <div style="max-height: 300px; overflow-y: auto;">
                <?php
                foreach (array_slice($forecast_data['forecasts'], 0, 10) as $forecast) {
                    ?>
                    <div class="forecast-card">
                        <strong><?php echo $forecast['date']; ?></strong><br>
                        Predicted Demand: <strong><?php echo $forecast['predicted_demand']; ?> units</strong><br>
                        <small style="color: #666;">Confidence: <?php echo ($forecast['confidence_score'] * 100); ?>%</small>
                    </div>
                    <?php
                }
                ?>
            </div>
        </div>
        
        <script>
            const forecastDates = <?php echo json_encode(array_map(fn($f) => $f['date'], array_slice($forecast_data['forecasts'], 0, 30))); ?>;
            const forecastValues = <?php echo json_encode(array_map(fn($f) => $f['predicted_demand'], array_slice($forecast_data['forecasts'], 0, 30))); ?>;
            
            const ctx = document.getElementById('forecastChart').getContext('2d');
            const gradient = ctx.createLinearGradient(0, 0, 0, 300);
            gradient.addColorStop(0, 'rgba(102, 126, 234, 0.3)');
            gradient.addColorStop(1, 'rgba(102, 126, 234, 0.0)');
            
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: forecastDates,
                    datasets: [{
                        label: 'Predicted Demand',
                        data: forecastValues,
                        borderColor: '#2563eb',
                        backgroundColor: gradient,
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4,
                        pointBackgroundColor: '#2563eb',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        pointRadius: 5,
                        pointHoverRadius: 7
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true,
                            labels: {
                                font: { size: 14, weight: '600' },
                                color: '#0d3b66',
                                padding: 20,
                                usePointStyle: true
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(0,0,0,0.05)',
                                drawBorder: false
                            },
                            ticks: {
                                color: '#666',
                                font: { size: 12 }
                            },
                            title: {
                                display: true,
                                text: 'Units',
                                color: '#1a237e',
                                font: { size: 14, weight: '600' }
                            }
                        },
                        x: {
                            grid: {
                                display: false,
                                drawBorder: false
                            },
                            ticks: {
                                color: '#666',
                                font: { size: 12 }
                            }
                        }
                    }
                }
            });
        </script>
        <?php endif; ?>
        
        <!-- Forecast History -->
        <div class="content-section">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h3 style="margin: 0;">📋 Forecast History</h3>
                <div>
                    <button class="btn btn-sm btn-info" onclick="exportForecasts()">
                        <i class="fas fa-download"></i> Export
                    </button>
                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to clear all forecast records?');">
                        <button type="submit" name="clear_forecasts" class="btn btn-sm btn-danger">
                            <i class="fas fa-trash"></i> Clear All
                        </button>
                    </form>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="table">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Forecast Date</th>
                            <th>Predicted Demand</th>
                            <th>Confidence</th>
                            <th>Trend</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($forecast_history->num_rows > 0) {
                            while ($record = $forecast_history->fetch_assoc()) {
                                ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($record['created_at'])); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($record['forecast_date'])); ?></td>
                                    <td><strong><?php echo $record['predicted_demand']; ?></strong> units</td>
                                    <td>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar" role="progressbar" style="width: <?php echo ($record['confidence_score'] * 100); ?>%" aria-valuenow="<?php echo ($record['confidence_score'] * 100); ?>" aria-valuemin="0" aria-valuemax="100">
                                                <?php echo round($record['confidence_score'] * 100); ?>%
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php
                                        $trend_color = 'info';
                                        if ($record['trend'] == 'increasing') $trend_color = 'success';
                                        if ($record['trend'] == 'decreasing') $trend_color = 'danger';
                                        ?>
                                        <span class="badge bg-<?php echo $trend_color; ?>"><?php echo ucfirst($record['trend']); ?></span>
                                    </td>
                                    <td>
                                        <a href="?delete_forecast=<?php echo $record['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this forecast record?');">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php
                            }
                        } else {
                            echo '<tr><td colspan="6" style="text-align: center; padding: 40px; color: #7f8c8d;">No forecasts generated yet.</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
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
        
        // Export forecasts to CSV
        function exportForecasts() {
            window.location.href = 'forecasting.php?export_forecasts=1';
        }
    </script>
</body>
</html>
