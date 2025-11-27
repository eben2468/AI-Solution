<?php
include 'config.php';

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . 'dashboard.php');
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['login'])) {
        $email = sanitize($_POST['email']);
        $password = $_POST['password'];
        
        $stmt = $conn->prepare("SELECT id, username, password FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                header('Location: ' . BASE_URL . 'dashboard.php');
                exit();
            } else {
                $error = "Invalid password";
            }
        } else {
            $error = "Email not found";
        }
    }
    
    if (isset($_POST['register'])) {
        $username = sanitize($_POST['username']);
        $email = sanitize($_POST['email']);
        $password = password_hash($_POST['password'], PASSWORD_BCRYPT);
        $company_name = sanitize($_POST['company_name']);
        
        // Check if user exists
        $check = $conn->prepare("SELECT id FROM users WHERE email = ? OR username = ?");
        $check->bind_param("ss", $email, $username);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $error = "Email or username already exists";
        } else {
            $stmt = $conn->prepare("INSERT INTO users (username, email, password, company_name) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $username, $email, $password, $company_name);
            
            if ($stmt->execute()) {
                $success = "Registration successful! Please login.";
            } else {
                $error = "Registration failed: " . $conn->error;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AIDFOS - Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0d3b66 0%, #1a5490 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .auth-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            max-width: 450px;
            width: 100%;
            padding: 40px;
        }
        .auth-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .auth-header h1 {
            color: #0d3b66;
            font-weight: 700;
            margin-bottom: 10px;
        }
        .auth-header p {
            color: #666;
            font-size: 14px;
        }
        .form-control {
            border-radius: 8px;
            border: 1px solid #e0e0e0;
            padding: 12px;
            margin-bottom: 15px;
        }
        .form-control:focus {
            border-color: #0d3b66;
            box-shadow: 0 0 0 0.2rem rgba(13, 59, 102, 0.25);
        }
        .btn-primary {
            background: #0d3b66;
            border: none;
            border-radius: 8px;
            padding: 12px;
            font-weight: 600;
            width: 100%;
            margin-top: 10px;
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            background: #1a5490;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(13, 59, 102, 0.3);
        }
        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 30px;
            border-bottom: 2px solid #f0f0f0;
        }
        .tab-btn {
            flex: 1;
            padding: 10px;
            border: none;
            background: none;
            cursor: pointer;
            font-weight: 600;
            color: #999;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
        }
        .tab-btn.active {
            color: #0d3b66;
            border-bottom-color: #0d3b66;
        }
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .alert {
            border-radius: 8px;
        }
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="auth-header">
            <h1>⚡ AIDFOS</h1>
            <p>AI-Powered Demand Forecasting & Inventory Optimization</p>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <div class="tabs">
            <button class="tab-btn active" onclick="switchTab(0)">Login</button>
            <button class="tab-btn" onclick="switchTab(1)">Register</button>
        </div>
        
        <!-- Login Tab -->
        <div class="tab-content active" id="tab-0">
            <form method="POST">
                <input type="email" name="email" class="form-control" placeholder="Email address" required>
                <input type="password" name="password" class="form-control" placeholder="Password" required>
                <button type="submit" name="login" class="btn btn-primary">Sign In</button>
            </form>
        </div>
        
        <!-- Register Tab -->
        <div class="tab-content" id="tab-1">
            <form method="POST">
                <input type="text" name="username" class="form-control" placeholder="Username" required>
                <input type="email" name="email" class="form-control" placeholder="Email address" required>
                <input type="text" name="company_name" class="form-control" placeholder="Company name">
                <input type="password" name="password" class="form-control" placeholder="Password" required>
                <button type="submit" name="register" class="btn btn-primary">Create Account</button>
            </form>
        </div>
    </div>
    
    <script>
        function switchTab(index) {
            document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));
            document.getElementById('tab-' + index).classList.add('active');
            document.querySelectorAll('.tab-btn')[index].classList.add('active');
        }
    </script>
</body>
</html>
