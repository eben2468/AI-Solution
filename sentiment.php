<?php
include 'config.php';
checkAuth();

$user_id = $_SESSION['user_id'];
$sentiment_results = null;
$error = '';
$message = '';

// Analyze sentiment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['analyze_sentiment'])) {
    $reviews = sanitize($_POST['reviews']);
    $product_id = isset($_POST['product_id']) && $_POST['product_id'] != '' ? intval($_POST['product_id']) : null;
    
    if (empty($reviews)) {
        $error = "Please enter at least one review.";
    } else {
        // Split reviews by line
        $review_lines = array_filter(array_map('trim', explode("\n", $reviews)));
        
        if (count($review_lines) > 0) {
            $reviews_json = json_encode($review_lines);
            
            // Create a temporary file for the JSON data to avoid shell escaping issues
            $temp_file = tempnam(sys_get_temp_dir(), 'sentiment_');
            file_put_contents($temp_file, $reviews_json);
            
            // Call Python script using stdin
            $python_path = 'python';
            $script_path = 'src/python/sentiment_model.py';
            $command = "type \"$temp_file\" | $python_path $script_path 2>&1";
            $output = shell_exec($command);
            
            // Clean up temp file
            unlink($temp_file);
            
            $sentiment_results = json_decode($output, true);
            
            // Debug: Log the output if there's an issue
            if (!$sentiment_results || !isset($sentiment_results['success'])) {
                error_log("Sentiment Analysis Output: " . $output);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $error = "JSON Decode Error: " . json_last_error_msg() . " | Raw output: " . substr($output, 0, 200);
                } elseif (isset($sentiment_results['error'])) {
                    $error = "Analysis Error: " . $sentiment_results['error'];
                } else {
                    $error = "Unknown error occurred. Output: " . substr($output, 0, 200);
                }
            }
            
            if (isset($sentiment_results['success'])) {
                // Store results in database
                foreach ($sentiment_results['results'] as $idx => $result) {
                    $review_text = $review_lines[$idx];
                    $sentiment_score = $result['sentiment_score'];
                    $sentiment_label = $result['sentiment_label'];
                    $key_phrases = implode(',', $result['key_phrases'] ?? []);
                    
                    $stmt = $conn->prepare("INSERT INTO sentiment_results (user_id, product_id, review_text, sentiment_score, sentiment_label, key_phrases) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("iisdss", $user_id, $product_id, $review_text, $sentiment_score, $sentiment_label, $key_phrases);
                    $stmt->execute();
                }
                
                $message = "Successfully analyzed " . count($review_lines) . " review(s)!";
                logActivity($user_id, "SENTIMENT_ANALYSIS", "Analyzed " . count($review_lines) . " reviews");
            }
        }
    }
}

// Delete sentiment record
if (isset($_GET['delete_sentiment'])) {
    $sentiment_id = intval($_GET['delete_sentiment']);
    $stmt = $conn->prepare("DELETE FROM sentiment_results WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $sentiment_id, $user_id);
    if ($stmt->execute()) {
        $message = "Sentiment record deleted successfully!";
        header('Location: sentiment.php');
        exit();
    }
}

// Clear all sentiment records
if (isset($_POST['clear_sentiments'])) {
    $stmt = $conn->prepare("DELETE FROM sentiment_results WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    if ($stmt->execute()) {
        $message = "All sentiment records cleared successfully!";
        header('Location: sentiment.php');
        exit();
    }
}

// Export sentiments to CSV
if (isset($_GET['export_sentiments'])) {
    $export_result = $conn->query("SELECT * FROM sentiment_results WHERE user_id = $user_id ORDER BY created_at DESC");
    
    if ($export_result->num_rows > 0) {
        // Set headers for CSV download
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=sentiment_analysis_' . date('Y-m-d') . '.csv');
        
        $output = fopen('php://output', 'w');
        
        // Add CSV headers
        fputcsv($output, ['ID', 'Product ID', 'Review Text', 'Sentiment Score', 'Sentiment Label', 'Key Phrases', 'Created At']);
        
        // Add data rows
        while ($row = $export_result->fetch_assoc()) {
            fputcsv($output, [
                $row['id'],
                $row['product_id'] ?? 'N/A',
                $row['review_text'],
                $row['sentiment_score'],
                ucfirst($row['sentiment_label']),
                $row['key_phrases'] ?? '',
                $row['created_at']
            ]);
        }
        
        fclose($output);
        exit();
    }
}

// Get sentiment history
$history = $conn->query("SELECT * FROM sentiment_results WHERE user_id = $user_id ORDER BY created_at DESC LIMIT 20");

// Get products for dropdown
$products = $conn->query("SELECT id, name FROM products WHERE user_id = $user_id ORDER BY name ASC");

// Get statistics
$total_reviews = $conn->query("SELECT COUNT(*) as count FROM sentiment_results WHERE user_id = $user_id")->fetch_assoc()['count'];
$positive_reviews = $conn->query("SELECT COUNT(*) as count FROM sentiment_results WHERE user_id = $user_id AND sentiment_label = 'positive'")->fetch_assoc()['count'];
$negative_reviews = $conn->query("SELECT COUNT(*) as count FROM sentiment_results WHERE user_id = $user_id AND sentiment_label = 'negative'")->fetch_assoc()['count'];
$neutral_reviews = $conn->query("SELECT COUNT(*) as count FROM sentiment_results WHERE user_id = $user_id AND sentiment_label = 'neutral'")->fetch_assoc()['count'];
$avg_sentiment = $conn->query("SELECT AVG(sentiment_score) as avg FROM sentiment_results WHERE user_id = $user_id")->fetch_assoc()['avg'] ?? 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sentiment Analysis - AIDFOS</title>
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
        
        .content-section h4 {
            color: #0d3b66;
            font-weight: 700;
        }
        
        .content-section p {
            color: #666;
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
        
        .form-control {
            border: 2px solid #e3f2fd;
            border-radius: 8px;
            padding: 12px 15px;
            transition: all 0.3s ease;
            font-family: inherit;
        }
        
        .form-control:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37,99,235,0.1);
        }
        
        .form-label {
            color: #0d3b66;
            font-weight: 600;
            margin-bottom: 10px;
        }
        
        .sentiment-tag {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 700;
            margin-right: 8px;
        }
        
        .sentiment-positive {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            color: #155724;
        }
        
        .sentiment-neutral {
            background: linear-gradient(135deg, #e2e3e5 0%, #d6d8db 100%);
            color: #383d41;
        }
        
        .sentiment-negative {
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
            color: #721c24;
        }
        
        .review-item {
            border-left: 5px solid #2563eb;
            padding: 20px;
            background: linear-gradient(135deg, #f0f7ff 0%, #f8f9ff 100%);
            border-radius: 12px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }
        
        .review-item:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(102,126,234,0.15);
        }
        
        .review-item.positive {
            border-left-color: #51cf66;
            background: linear-gradient(135deg, #e8f5e9 0%, #f1f8f6 100%);
        }
        
        .review-item.negative {
            border-left-color: #ff6b6b;
            background: linear-gradient(135deg, #ffe8e6 0%, #fff5f5 100%);
        }
        
        .review-item.neutral {
            border-left-color: #ffd93d;
            background: linear-gradient(135deg, #fff8e6 0%, #fffef5 100%);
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
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-box {
            background: linear-gradient(135deg, #f0f7ff 0%, #f8f9ff 100%);
            padding: 25px;
            border-radius: 12px;
            text-align: center;
            border: 2px solid #f0f0f0;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        
        .stat-box:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(102,126,234,0.15);
        }
        
        .stat-box h4 {
            margin: 10px 0 8px 0;
            font-size: 2rem;
            font-weight: 800;
        }
        
        .stat-box p {
            margin: 0;
            color: #666;
            font-size: 0.9rem;
        }
        
        .stat-box p:last-child {
            margin-top: 8px;
            font-weight: 700;
            font-size: 0.95rem;
        }
        
        .alert {
            border: none;
            border-radius: 12px;
            margin-bottom: 20px;
        }
        
        .alert-danger {
            background: rgba(255, 107, 107, 0.1);
            color: #c62828;
        }
        
        .alert-success {
            background: rgba(81, 207, 102, 0.1);
            color: #2e7d32;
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
        
        .btn-danger {
            background: linear-gradient(135deg, #ff6b6b 0%, #ff5252 100%);
            border: none;
            color: white;
            font-weight: 600;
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
            
            .stats-grid {
                grid-template-columns: 1fr;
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
            <li><a href="sentiment.php" class="active"><i class="fas fa-comments"></i> Sentiment</a></li>
            <li><a href="reports.php"><i class="fas fa-file-pdf"></i> Reports</a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
        </ul>
    </div>
    
    <div class="main-content" id="mainContent">
        <div class="header">
            <div>
                <h1>💬 Sentiment Analysis</h1>
                <p style="color: #666; margin: 0;">AI-powered customer review sentiment analysis using Natural Language Processing</p>
            </div>
            <button type="button" class="btn btn-info" onclick="exportSentiments()">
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
                <div class="content-section" style="border-top-color: #2563eb;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p style="margin: 0; color: #666; font-size: 14px;">Total Reviews</p>
                            <h2 style="margin: 10px 0 0 0; color: #2563eb; font-weight: 700;"><?php echo $total_reviews; ?></h2>
                        </div>
                        <i class="fas fa-comments" style="font-size: 40px; color: rgba(37,99,235,0.2);"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="content-section" style="border-top-color: #51cf66;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p style="margin: 0; color: #666; font-size: 14px;">Positive</p>
                            <h2 style="margin: 10px 0 0 0; color: #51cf66; font-weight: 700;"><?php echo $positive_reviews; ?></h2>
                        </div>
                        <i class="fas fa-smile" style="font-size: 40px; color: rgba(81,207,102,0.2);"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="content-section" style="border-top-color: #ff6b6b;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p style="margin: 0; color: #666; font-size: 14px;">Negative</p>
                            <h2 style="margin: 10px 0 0 0; color: #ff6b6b; font-weight: 700;"><?php echo $negative_reviews; ?></h2>
                        </div>
                        <i class="fas fa-frown" style="font-size: 40px; color: rgba(255,107,107,0.2);"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="content-section" style="border-top-color: #ffd93d;">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p style="margin: 0; color: #666; font-size: 14px;">Avg Sentiment</p>
                            <h2 style="margin: 10px 0 0 0; color: #ffd93d; font-weight: 700;"><?php echo round($avg_sentiment, 2); ?></h2>
                        </div>
                        <i class="fas fa-chart-line" style="font-size: 40px; color: rgba(255,217,61,0.2);"></i>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Sentiment Input -->
        <div class="content-section">
            <h3>Analyze Customer Reviews</h3>
            <p style="color: #7f8c8d; margin-bottom: 20px;">Paste customer reviews or comments to analyze sentiment and extract insights.</p>
            
            <form method="POST" action="sentiment.php">
                <div class="row">
                    <div class="col-md-12 mb-3">
                        <label class="form-label">Link to Product (Optional)</label>
                        <select name="product_id" class="form-control">
                            <option value="">General Reviews (Not product-specific)</option>
                            <?php
                            while ($product = $products->fetch_assoc()) {
                                echo '<option value="' . $product['id'] . '">' . htmlspecialchars($product['name']) . '</option>';
                            }
                            ?>
                        </select>
                        <small class="form-text text-muted">Link reviews to a specific product for better tracking</small>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Enter Reviews (one per line)</label>
                    <textarea name="reviews" class="form-control" rows="6" placeholder="Customer review 1&#10;Customer review 2&#10;Customer review 3..." required></textarea>
                    <small class="form-text text-muted">Enter multiple reviews separated by line breaks</small>
                </div>
                
                <button type="submit" name="analyze_sentiment" class="btn btn-primary">
                    <i class="fas fa-brain"></i> Analyze Sentiment
                </button>
            </form>
        </div>
        
        <!-- Results -->
        <?php if ($sentiment_results && isset($sentiment_results['success'])): ?>
        <div class="content-section">
            <h3>📊 Analysis Results</h3>
            
            <!-- Summary Stats -->
            <div class="stats-grid">
                <div class="stat-box">
                    <h4 style="color: #27ae60;"><?php echo $sentiment_results['summary']['positive_count']; ?></h4>
                    <p>Positive</p>
                    <p style="font-weight: 600; color: #27ae60;"><?php echo $sentiment_results['summary']['positive_percentage']; ?>%</p>
                </div>
                <div class="stat-box">
                    <h4 style="color: #f39c12;"><?php echo $sentiment_results['summary']['neutral_count']; ?></h4>
                    <p>Neutral</p>
                    <p style="font-weight: 600; color: #f39c12;"><?php echo $sentiment_results['summary']['neutral_percentage']; ?>%</p>
                </div>
                <div class="stat-box">
                    <h4 style="color: #e74c3c;"><?php echo $sentiment_results['summary']['negative_count']; ?></h4>
                    <p>Negative</p>
                    <p style="font-weight: 600; color: #e74c3c;"><?php echo $sentiment_results['summary']['negative_percentage']; ?>%</p>
                </div>
                <div class="stat-box">
                    <h4><?php echo round($sentiment_results['summary']['average_sentiment'], 2); ?></h4>
                    <p>Avg Score</p>
                    <p style="font-weight: 600;">(-1 to 1)</p>
                </div>
            </div>
            
            <!-- Sentiment Chart -->
            <div class="chart-container">
                <canvas id="sentimentChart"></canvas>
            </div>
            
            <!-- Individual Results -->
            <h4 style="margin-top: 30px; margin-bottom: 15px;">Individual Reviews</h4>
            <?php
            foreach ($sentiment_results['results'] as $idx => $result) {
                $class = $result['sentiment_label'];
                $icon = ($class === 'positive') ? '😊' : (($class === 'negative') ? '😞' : '😐');
                $review_text = isset($review_lines[$idx]) ? htmlspecialchars($review_lines[$idx]) : 'N/A';
                ?>
                <div class="review-item <?php echo $class; ?>">
                    <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 10px;">
                        <div style="flex: 1;">
                            <p style="margin: 0; margin-bottom: 8px; font-size: 13px;">
                                <strong style="text-transform: uppercase;"><?php echo htmlspecialchars($result['sentiment_label'] ?? 'Unknown'); ?></strong>
                                <span class="sentiment-tag sentiment-<?php echo $class; ?>">
                                    Score: <?php echo round($result['sentiment_score'], 2); ?>
                                </span>
                            </p>
                        </div>
                        <div style="font-size: 24px;"><?php echo $icon; ?></div>
                    </div>
                    <p style="margin: 0; color: #2c3e50; font-size: 15px; line-height: 1.6;">
                        "<?php echo $review_text; ?>"
                    </p>
                    <?php if (!empty($result['key_phrases'])): ?>
                    <p style="margin-top: 10px; margin-bottom: 0; color: #7f8c8d; font-size: 12px;">
                        <i class="fas fa-tags"></i> Key phrases: <?php echo implode(', ', array_slice($result['key_phrases'], 0, 5)); ?>
                    </p>
                    <?php endif; ?>
                </div>
                <?php
            }
            ?>
        </div>
        
        <script>
            const ctx = document.getElementById('sentimentChart').getContext('2d');
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: ['Positive', 'Neutral', 'Negative'],
                    datasets: [{
                        data: [
                            <?php echo $sentiment_results['summary']['positive_count']; ?>,
                            <?php echo $sentiment_results['summary']['neutral_count']; ?>,
                            <?php echo $sentiment_results['summary']['negative_count']; ?>
                        ],
                        backgroundColor: [
                            '#51cf66',
                            '#ffd93d',
                            '#ff6b6b'
                        ],
                        borderWidth: 0,
                        hoverOffset: 10
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                font: { size: 14, weight: '600' },
                                color: '#1a237e',
                                padding: 20,
                                usePointStyle: true
                            }
                        }
                    }
                }
            });
        </script>
        <?php endif; ?>
        
        <!-- Sentiment History -->
        <div class="content-section">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h3 style="margin: 0;">📋 Analysis History</h3>
                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to clear all sentiment records?');">
                    <button type="submit" name="clear_sentiments" class="btn btn-sm btn-danger">
                        <i class="fas fa-trash"></i> Clear All
                    </button>
                </form>
            </div>
            
            <?php
            if ($history->num_rows > 0) {
                while ($record = $history->fetch_assoc()) {
                    $class = $record['sentiment_label'];
                    $icon = ($class === 'positive') ? '😊' : (($class === 'negative') ? '😞' : '😐');
                    ?>
                    <div style="padding: 12px 0; border-bottom: 1px solid #ecf0f1; display: flex; justify-content: space-between; align-items: center;">
                        <div style="flex: 1;">
                            <p style="margin: 0; margin-bottom: 5px; color: #2c3e50; word-break: break-word;">
                                <?php echo htmlspecialchars(substr($record['review_text'], 0, 100)); ?><?php echo strlen($record['review_text']) > 100 ? '...' : ''; ?>
                            </p>
                            <small style="color: #7f8c8d;">
                                <?php echo date('M d, Y h:i A', strtotime($record['created_at'])); ?>
                            </small>
                        </div>
                        <div style="text-align: right; margin-left: 20px; display: flex; align-items: center; gap: 10px;">
                            <div style="text-align: center;">
                                <span class="sentiment-tag sentiment-<?php echo $class; ?>">
                                    <?php echo ucfirst($class); ?>
                                </span>
                                <p style="margin: 5px 0 0 0; font-size: 12px; color: #7f8c8d;">
                                    <?php echo round($record['sentiment_score'], 2); ?>
                                </p>
                            </div>
                            <a href="?delete_sentiment=<?php echo $record['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this sentiment record?');">
                                <i class="fas fa-trash"></i>
                            </a>
                        </div>
                    </div>
                    <?php
                }
            } else {
                echo '<p style="text-align: center; padding: 40px; color: #7f8c8d;">No sentiment analysis yet. Submit reviews above to get started.</p>';
            }
            ?>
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
        
        // Export sentiments to CSV
        function exportSentiments() {
            window.location.href = 'sentiment.php?export_sentiments=1';
        }
    </script>
</body>
</html>
