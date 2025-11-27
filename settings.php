<?php
include 'config.php';
checkAuth();

$user_id = $_SESSION['user_id'];

// Get user info
$user_result = $conn->query("SELECT * FROM users WHERE id = $user_id");
$user = $user_result->fetch_assoc();

$message = '';
$error = '';

// Update settings
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_settings'])) {
    $company_name = sanitize($_POST['company_name']);
    $phone = sanitize($_POST['phone']);
    
    $stmt = $conn->prepare("UPDATE users SET company_name = ?, phone = ? WHERE id = ?");
    $stmt->bind_param("ssi", $company_name, $phone, $user_id);
    
    if ($stmt->execute()) {
        $message = "Settings updated successfully!";
    } else {
        $error = "Failed to update settings.";
    }
}

// Change password
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (!password_verify($current_password, $user['password'])) {
        $error = "Current password is incorrect.";
    } elseif ($new_password !== $confirm_password) {
        $error = "New passwords do not match.";
    } elseif (strlen($new_password) < 6) {
        $error = "Password must be at least 6 characters.";
    } else {
        $hashed = password_hash($new_password, PASSWORD_BCRYPT);
        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $hashed, $user_id);
        
        if ($stmt->execute()) {
            $message = "Password changed successfully!";
        } else {
            $error = "Failed to change password.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - AIDFOS</title>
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
        
        .form-label {
            font-weight: 600;
            margin-bottom: 10px;
            color: #0d3b66;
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
        
        .form-control:disabled {
            background-color: #f3f4f6;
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
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .info-box {
            background: linear-gradient(135deg, #f0f7ff 0%, #f8f9ff 100%);
            padding: 20px;
            border-radius: 12px;
            border-left: 4px solid #2563eb;
            transition: all 0.3s ease;
        }
        
        .info-box:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(37,99,235,0.12);
        }
        
        .info-box p {
            color: #666;
            margin-bottom: 8px;
            font-weight: 500;
        }
        
        .info-box p:first-child {
            font-size: 0.9rem;
            color: #999;
        }
        
        .info-box p:last-child {
            font-size: 1.1rem;
            font-weight: 700;
            color: #0d3b66;
            margin-bottom: 0;
        }
        
        .badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 700;
        }
        
        .form-text {
            color: #666 !important;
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
            <li><a href="inventory_optimization.php"><i class="fas fa-cube"></i> Inventory</a></li>
            <li><a href="sentiment.php"><i class="fas fa-comments"></i> Sentiment</a></li>
            <li><a href="reports.php"><i class="fas fa-file-pdf"></i> Reports</a></li>
            <li><a href="settings.php" class="active"><i class="fas fa-cog"></i> Settings</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
        </ul>
    </div>
    
    <div class="main-content" id="mainContent">
        <div class="header">
            <h1>⚙️ Settings</h1>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert"><?php echo $message; ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert"><?php echo $error; ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>
        <?php endif; ?>
        
        <!-- Business Information -->
        <div class="content-section">
            <h3>🏢 Business Information</h3>
            
            <form method="POST">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['username']); ?>" disabled>
                        <small class="form-text">Username cannot be changed</small>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Email Address</label>
                        <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" disabled>
                        <small class="form-text">Email cannot be changed</small>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Company Name</label>
                        <input type="text" name="company_name" class="form-control" value="<?php echo htmlspecialchars($user['company_name'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Phone Number</label>
                        <input type="tel" name="phone" class="form-control" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                    </div>
                </div>
                
                <button type="submit" name="update_settings" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Changes
                </button>
            </form>
        </div>
        
        <!-- Change Password -->
        <div class="content-section">
            <h3>🔐 Change Password</h3>
            
            <form method="POST">
                <div class="mb-3">
                    <label class="form-label">Current Password</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">New Password</label>
                        <input type="password" name="new_password" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Confirm Password</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                </div>
                
                <button type="submit" name="change_password" class="btn btn-primary">
                    <i class="fas fa-key"></i> Change Password
                </button>
            </form>
        </div>
        
        <!-- System Information -->
        <div class="content-section">
            <h3>ℹ️ System Information</h3>
            
            <div class="info-grid">
                <div class="info-box">
                    <p>Member Since</p>
                    <p><?php echo date('M d, Y', strtotime($user['created_at'])); ?></p>
                </div>
                <div class="info-box">
                    <p>Account Status</p>
                    <p><span class="badge bg-success">Active</span></p>
                </div>
                <div class="info-box">
                    <p>System Version</p>
                    <p>1.0.0</p>
                </div>
                <div class="info-box">
                    <p>Currency</p>
                    <p><?php echo CURRENCY_NAME; ?> (<?php echo CURRENCY_SYMBOL; ?>)</p>
                </div>
            </div>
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
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
