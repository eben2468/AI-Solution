<?php
include 'config.php';
checkAuth();

$user_id = $_SESSION['user_id'];
$message = '';
$error = '';
$imported_count = 0;
$skipped_count = 0;

// Create uploads directory if it doesn't exist
if (!is_dir(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0755, true);
}

// Handle CSV Upload
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['csv_file'])) {
    $file = $_FILES['csv_file'];
    
    // Validate file was uploaded without errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error_messages = [
            UPLOAD_ERR_INI_SIZE => 'File is larger than upload_max_filesize.',
            UPLOAD_ERR_FORM_SIZE => 'File is larger than form MAX_FILE_SIZE.',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            UPLOAD_ERR_EXTENSION => 'PHP extension blocked the file.'
        ];
        $error = isset($error_messages[$file['error']]) ? $error_messages[$file['error']] : 'Unknown upload error.';
    } elseif ($file['size'] == 0) {
        $error = "The uploaded file is empty.";
    } elseif ($file['size'] > 10 * 1024 * 1024) {
        $error = "File size exceeds 10MB limit.";
    } elseif (!in_array($file['type'], ['text/csv', 'application/vnd.ms-excel', 'application/csv', 'text/plain'])) {
        $error = "Please upload a valid CSV file (text/csv).";
    } else {
        $filename = basename($file['name']);
        $upload_path = UPLOAD_DIR . 'sales_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $filename);
        
        if (move_uploaded_file($file['tmp_name'], $upload_path)) {
            // Parse CSV and import data
            $row = 0;
            $errors_in_file = [];
            
            if (($handle = fopen($upload_path, "r")) !== FALSE) {
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    if ($row == 0) {
                        // Validate header
                        if (count($data) < 4) {
                            $error = "CSV must have at least 4 columns: product_id, quantity_sold, sale_date, sale_amount";
                            break;
                        }
                        $row++;
                        continue;
                    }
                    
                    // Skip empty rows
                    if (count($data) < 4 || empty($data[0])) {
                        $row++;
                        continue;
                    }
                    
                    // Trim all fields first to remove whitespace and BOM
                    $data[0] = trim($data[0], " \t\n\r\0\x0B\xEF\xBB\xBF");
                    $data[1] = trim($data[1], " \t\n\r\0\x0B\xEF\xBB\xBF");
                    $data[2] = trim($data[2], " \t\n\r\0\x0B\xEF\xBB\xBF");
                    $data[3] = trim($data[3], " \t\n\r\0\x0B\xEF\xBB\xBF");
                    
                    // Validate and parse data
                    $product_id = $data[0]; // Accept alphanumeric (e.g., PROD001, P1, etc.)
                    
                    // More robust integer validation
                    $quantity_str = $data[1];
                    $quantity = filter_var($quantity_str, FILTER_VALIDATE_INT, array("options" => array("min_range" => 1)));
                    
                    $sale_date = $data[2];
                    $sale_amount = filter_var($data[3], FILTER_VALIDATE_FLOAT);
                    
                    // Validate each field
                    // Product ID validation: must not be empty and contain only alphanumeric and hyphens/underscores
                    if (empty($product_id) || !preg_match('/^[a-zA-Z0-9\-_]+$/', $product_id)) {
                        $errors_in_file[] = "Row " . ($row + 1) . ": Invalid product_id (must be alphanumeric, can include hyphens and underscores).";
                        $skipped_count++;
                        $row++;
                        continue;
                    }
                    
                    if ($quantity === false || $quantity === null) {
                        $errors_in_file[] = "Row " . ($row + 1) . ": Invalid quantity_sold (must be positive integer). Got: '" . htmlspecialchars($quantity_str) . "'";
                        $skipped_count++;
                        $row++;
                        continue;
                    }
                    
                    if (!preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $sale_date, $matches)) {
                        // Try YYYY-MM-DD format (ISO 8601)
                        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $sale_date, $matches_iso)) {
                            $year = $matches_iso[1];
                            $month = $matches_iso[2];
                            $day = $matches_iso[3];
                            
                            // Validate the date
                            if (!checkdate($month, $day, $year)) {
                                $errors_in_file[] = "Row " . ($row + 1) . ": Invalid sale_date (invalid day/month/year combination).";
                                $skipped_count++;
                                $row++;
                                continue;
                            }
                            // Already in YYYY-MM-DD format for database storage
                            $sale_date = $year . '-' . str_pad($month, 2, '0', STR_PAD_LEFT) . '-' . str_pad($day, 2, '0', STR_PAD_LEFT);
                        } else {
                            $errors_in_file[] = "Row " . ($row + 1) . ": Invalid sale_date (use DD/MM/YYYY or YYYY-MM-DD format). Got: '" . htmlspecialchars($sale_date) . "'";
                            $skipped_count++;
                            $row++;
                            continue;
                        }
                    } else {
                        // DD/MM/YYYY format
                        $day = $matches[1];
                        $month = $matches[2];
                        $year = $matches[3];
                        // Validate day, month, year ranges
                        if (!checkdate($month, $day, $year)) {
                            $errors_in_file[] = "Row " . ($row + 1) . ": Invalid sale_date (invalid day/month/year combination).";
                            $skipped_count++;
                            $row++;
                            continue;
                        }
                        // Convert to YYYY-MM-DD format for database storage
                        $sale_date = $year . '-' . str_pad($month, 2, '0', STR_PAD_LEFT) . '-' . str_pad($day, 2, '0', STR_PAD_LEFT);
                    }
                    
                    if ($sale_amount === false || $sale_amount < 0) {
                        $errors_in_file[] = "Row " . ($row + 1) . ": Invalid sale_amount (must be a number).";
                        $skipped_count++;
                        $row++;
                        continue;
                    }
                    
                    // Verify product exists and belongs to user
                    // Check if product_id is numeric or string
                    $product_id_int = filter_var($product_id, FILTER_VALIDATE_INT);
                    
                    if ($product_id_int !== false) {
                        // Product ID is numeric, use integer comparison
                        $check = $conn->prepare("SELECT id FROM products WHERE id = ? AND user_id = ?");
                        if (!$check) {
                            $error = "Database error: " . $conn->error;
                            break;
                        }
                        $check->bind_param("ii", $product_id_int, $user_id);
                    } else {
                        // Product ID is string (SKU), search by SKU
                        $check = $conn->prepare("SELECT id FROM products WHERE sku = ? AND user_id = ?");
                        if (!$check) {
                            $error = "Database error: " . $conn->error;
                            break;
                        }
                        $check->bind_param("si", $product_id, $user_id);
                    }
                    
                    $check->execute();
                    $check_result = $check->get_result();
                    
                    if ($check_result->num_rows > 0) {
                        // Get the actual product ID from database
                        $product_row = $check_result->fetch_assoc();
                        $actual_product_id = $product_row['id'];
                        
                        // Insert sale record
                        $stmt = $conn->prepare("INSERT INTO sales (user_id, product_id, quantity_sold, sale_date, sale_amount) VALUES (?, ?, ?, ?, ?)");
                        if (!$stmt) {
                            $errors_in_file[] = "Row " . ($row + 1) . ": Database error.";
                            $skipped_count++;
                            $row++;
                            continue;
                        }
                        
                        $formatted_date = $sale_date; // Already converted to YYYY-MM-DD format above
                        $stmt->bind_param("iiiss", $user_id, $actual_product_id, $quantity, $formatted_date, $sale_amount);
                        
                        if ($stmt->execute()) {
                            $imported_count++;
                        } else {
                            $errors_in_file[] = "Row " . ($row + 1) . ": Failed to insert record - " . $stmt->error;
                            $skipped_count++;
                        }
                        $stmt->close();
                    } else {
                        $errors_in_file[] = "Row " . ($row + 1) . ": Product ID/SKU '" . htmlspecialchars($product_id) . "' not found in your products.";
                        $skipped_count++;
                    }
                    
                    $check->close();
                    $row++;
                }
                fclose($handle);
            } else {
                $error = "Failed to read CSV file.";
            }
            
            // Prepare success/warning message
            if ($imported_count > 0) {
                $message = "✅ Successfully imported " . $imported_count . " sales record" . ($imported_count != 1 ? "s" : "") . ".";
                if ($skipped_count > 0) {
                    $message .= " ⚠️ " . $skipped_count . " record" . ($skipped_count != 1 ? "s" : "") . " were skipped due to errors.";
                }
                logActivity($user_id, "CSV_UPLOAD", "Uploaded sales data with " . $imported_count . " valid records and " . $skipped_count . " skipped records");
            } elseif ($error === '') {
                $error = "No valid records found in the CSV file.";
            }
            
            // Display detailed errors if any
            if (!empty($errors_in_file) && count($errors_in_file) <= 10) {
                $error = ($error !== '' ? $error . ' ' : '') . implode(' ', $errors_in_file);
            } elseif (!empty($errors_in_file)) {
                $error = ($error !== '' ? $error . ' ' : '') . "Multiple errors found (showing first 10): " . implode(' ', array_slice($errors_in_file, 0, 10));
            }
            
            // Clean up uploaded file
            if (file_exists($upload_path)) {
                unlink($upload_path);
            }
        } else {
            $error = "Failed to upload file. Please check folder permissions.";
        }
    }
}

// Get uploaded sales records with proper error handling
$sales = null;
$query = "SELECT s.*, p.name as product_name FROM sales s JOIN products p ON s.product_id = p.id WHERE s.user_id = ? ORDER BY s.sale_date DESC LIMIT 100";
$stmt = $conn->prepare($query);
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $sales = $stmt->get_result();
    $stmt->close();
} else {
    $sales_error = "Could not retrieve sales records.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Upload - AIDFOS</title>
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
        
        .content-section p {
            color: #666;
        }
        
        .upload-box {
            border: 3px dashed #2563eb;
            border-radius: 15px;
            padding: 50px 40px;
            text-align: center;
            background: linear-gradient(135deg, #f0f7ff 0%, #f8f9ff 100%);
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .upload-box:hover {
            border-color: #1a5490;
            background: linear-gradient(135deg, #e8f0f7 0%, #f0f5fb 100%);
            box-shadow: 0 8px 24px rgba(37,99,235,0.12);
            transform: translateY(-4px);
        }
        
        .upload-box i {
            font-size: 3rem;
            color: #2563eb;
            margin-bottom: 20px;
            display: block;
            animation: float 3s ease-in-out infinite;
        }
        
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-10px); }
        }
        
        .upload-box strong {
            color: #0d3b66;
            font-weight: 700;
        }
        
        .upload-box small {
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
        
        hr {
            margin: 25px 0;
            border: none;
            border-top: 2px solid #f0f0f0;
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
            <li><a href="sales_upload.php" class="active"><i class="fas fa-upload"></i> Sales Upload</a></li>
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
            <h1>📤 Sales Data Upload</h1>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert"><?php echo $message; ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert"><?php echo $error; ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
        <?php endif; ?>
        
        <!-- Upload Section -->
        <div class="content-section">
            <h3>Upload Sales CSV</h3>
            <p style="color: #7f8c8d; margin-bottom: 20px;">Upload a CSV file with columns: <strong>product_id</strong> (numeric ID or SKU), <strong>quantity_sold</strong> (positive integer), <strong>sale_date</strong> (DD/MM/YYYY or YYYY-MM-DD), <strong>sale_amount</strong> (decimal number)</p>
            
            <form method="POST" enctype="multipart/form-data" id="uploadForm">
                <div class="upload-box" id="uploadBox">
                    <i class="fas fa-cloud-upload-alt" style="font-size: 48px; color: #3498db; margin-bottom: 15px;"></i>
                    <input type="file" name="csv_file" class="form-control" accept=".csv" style="display: none;" id="fileInput" required>
                    <label for="fileInput" style="cursor: pointer; margin-bottom: 15px; display: block;">
                        <strong id="uploadText">Click to select CSV file or drag and drop</strong>
                    </label>
                    <small id="fileInfo" style="color: #7f8c8d;">Maximum file size: 10MB</small>
                </div>
                <button type="submit" class="btn btn-primary mt-3" style="width: 100%;" id="submitBtn">
                    <i class="fas fa-upload"></i> Upload Sales Data
                </button>
            </form>
            
            <hr>
            <p style="color: #7f8c8d; font-size: 12px;">
                <strong>CSV Format Examples:</strong><br>
                <br>
                <em>Format 1: Using DD/MM/YYYY dates</em><br>
                product_id,quantity_sold,sale_date,sale_amount<br>
                1,10,15/01/2024,250.00<br>
                2,5,15/01/2024,150.00<br>
                <br>
                <em>Format 2: Using YYYY-MM-DD dates (ISO 8601)</em><br>
                product_id,quantity_sold,sale_date,sale_amount<br>
                1,10,2024-01-15,250.00<br>
                2,5,2024-01-15,150.00<br>
                <br>
                <strong>Note:</strong> Product ID can be either the numeric database ID or the product SKU. Make sure the products exist in your system before uploading sales data.
            </p>
        </div>
        
        <!-- Recent Sales -->
        <div class="content-section">
            <h3>📊 Recent Sales Records</h3>
            
            <div class="table-responsive">
                <table class="table">
                    <thead class="table-light">
                        <tr>
                            <th>Product</th>
                            <th>Quantity</th>
                            <th>Sale Date</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        if ($sales && $sales->num_rows > 0) {
                            while ($sale = $sales->fetch_assoc()) {
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($sale['product_name']); ?></td>
                                    <td><?php echo intval($sale['quantity_sold']); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($sale['sale_date'])); ?></td>
                                    <td><?php echo CURRENCY_SYMBOL; ?><?php echo number_format(floatval($sale['sale_amount']), 2); ?></td>
                                </tr>
                                <?php
                            }
                        } else {
                            echo '<tr><td colspan="4" style="text-align: center; padding: 40px; color: #7f8c8d;">No sales records yet. Upload a CSV file to get started.</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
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
    <script>
        // File input and drag-drop functionality
        const uploadBox = document.getElementById('uploadBox');
        const fileInput = document.getElementById('fileInput');
        const uploadText = document.getElementById('uploadText');
        const fileInfo = document.getElementById('fileInfo');
        const uploadForm = document.getElementById('uploadForm');
        const submitBtn = document.getElementById('submitBtn');
        
        // Handle click to select file
        uploadBox.addEventListener('click', () => fileInput.click());
        
        // Handle file selection
        fileInput.addEventListener('change', (e) => {
            const file = e.target.files[0];
            if (file) {
                updateUploadBoxUI(file);
            }
        });
        
        // Prevent default drag behaviors
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            uploadBox.addEventListener(eventName, preventDefaults, false);
        });
        
        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }
        
        // Highlight box when dragging over it
        ['dragenter', 'dragover'].forEach(eventName => {
            uploadBox.addEventListener(eventName, () => {
                uploadBox.style.borderColor = '#1a5490';
                uploadBox.style.background = 'linear-gradient(135deg, #d4e7f7 0%, #e8f0f7 100%)';
            }, false);
        });
        
        ['dragleave', 'drop'].forEach(eventName => {
            uploadBox.addEventListener(eventName, () => {
                uploadBox.style.borderColor = '#2563eb';
                uploadBox.style.background = 'linear-gradient(135deg, #f0f7ff 0%, #f8f9ff 100%)';
            }, false);
        });
        
        // Handle dropped files
        uploadBox.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            const files = dt.files;
            fileInput.files = files;
            
            if (files.length > 0) {
                updateUploadBoxUI(files[0]);
            }
        }, false);
        
        function updateUploadBoxUI(file) {
            const isCSV = file.type === 'text/csv' || file.type === 'application/vnd.ms-excel' || 
                         file.type === 'application/csv' || file.type === 'text/plain' ||
                         file.name.endsWith('.csv');
            const isValidSize = file.size <= 10 * 1024 * 1024;
            
            let statusText = '';
            let statusColor = '#2563eb';
            
            if (!isCSV) {
                statusText = '❌ Invalid file type. Please select a CSV file.';
                statusColor = '#c62828';
                submitBtn.disabled = true;
            } else if (!isValidSize) {
                statusText = '❌ File is too large (max 10MB).';
                statusColor = '#c62828';
                submitBtn.disabled = true;
            } else {
                statusText = `✅ Ready to upload: ${file.name} (${formatFileSize(file.size)})`;
                statusColor = '#2e7d32';
                submitBtn.disabled = false;
            }
            
            uploadText.textContent = statusText;
            uploadText.style.color = statusColor;
            fileInfo.style.color = statusColor;
        }
        
        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return Math.round((bytes / Math.pow(k, i)) * 100) / 100 + ' ' + sizes[i];
        }
        
        // Form submission handling
        uploadForm.addEventListener('submit', (e) => {
            if (!fileInput.files || fileInput.files.length === 0) {
                e.preventDefault();
                alert('Please select a CSV file to upload.');
                return;
            }
            
            const file = fileInput.files[0];
            const isCSV = file.type === 'text/csv' || file.type === 'application/vnd.ms-excel' || 
                         file.type === 'application/csv' || file.type === 'text/plain' ||
                         file.name.endsWith('.csv');
            const isValidSize = file.size <= 10 * 1024 * 1024;
            
            if (!isCSV || !isValidSize) {
                e.preventDefault();
                alert('Please select a valid CSV file (max 10MB).');
                return;
            }
            
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading...';
        });
        
        // Reset form on page load (in case of redirect back after submission)
        window.addEventListener('load', () => {
            uploadText.textContent = 'Click to select CSV file or drag and drop';
            uploadText.style.color = '#0d3b66';
            fileInfo.style.color = '#7f8c8d';
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-upload"></i> Upload Sales Data';
        });
    </script>
</body>
</html>
