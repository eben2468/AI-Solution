<?php
/**
 * AIDFOS - API Documentation
 * 
 * This file documents all API endpoints and Python scripts used in the system
 */

// Note: This is a documentation file. Not meant to be executed.
// Serves as reference for developers.

/**
 * ============================================================================
 * PYTHON SCRIPTS API
 * ============================================================================
 */

/**
 * 1. FORECAST MODEL (forecast_model.py)
 * ============================================================================
 * Predicts future product demand using Random Forest ML model
 * 
 * Usage:
 *   python src/python/forecast_model.py <csv_file> [product_id] [days_ahead]
 * 
 * Parameters:
 *   - csv_file (required): Path to CSV file with sales data
 *   - product_id (optional): Filter by specific product ID
 *   - days_ahead (optional): Number of days to forecast (default: 30)
 * 
 * Input CSV Format:
 *   product_id, quantity_sold, sale_date
 *   1, 10, 2024-01-15
 *   2, 5, 2024-01-15
 * 
 * Output JSON:
 *   {
 *     "success": true,
 *     "forecasts": [
 *       {
 *         "date": "2024-01-16",
 *         "predicted_demand": 12,
 *         "confidence_score": 0.85
 *       }
 *     ],
 *     "trend": "increasing",
 *     "avg_demand": 15,
 *     "peak_day": "2024-01-20"
 *   }
 * 
 * Example Usage in PHP:
 *   $output = shell_exec("python src/python/forecast_model.py " . escapeshellarg($csv_file) . " 1 30");
 *   $result = json_decode($output, true);
 */

/**
 * 2. SENTIMENT MODEL (sentiment_model.py)
 * ============================================================================
 * Analyzes sentiment of customer reviews using TextBlob
 * 
 * Usage:
 *   - Single review: python src/python/sentiment_model.py "Review text here"
 *   - Batch: python src/python/sentiment_model.py '["review1", "review2"]'
 * 
 * Parameters:
 *   - review_text (string): Text to analyze, or JSON array for batch
 * 
 * Output JSON (Single):
 *   {
 *     "sentiment_score": 0.75,
 *     "sentiment_label": "positive",
 *     "polarity": 0.75,
 *     "subjectivity": 0.6,
 *     "key_phrases": ["great", "product", "quality"]
 *   }
 * 
 * Output JSON (Batch):
 *   {
 *     "success": true,
 *     "results": [...],
 *     "summary": {
 *       "total_reviews": 3,
 *       "positive_count": 2,
 *       "positive_percentage": 66.67,
 *       "negative_count": 1,
 *       "negative_percentage": 33.33,
 *       "neutral_count": 0,
 *       "neutral_percentage": 0.0,
 *       "average_sentiment": 0.25
 *     }
 *   }
 * 
 * Example Usage in PHP:
 *   $reviews = ["Great product!", "Not satisfied"];
 *   $json = json_encode($reviews);
 *   $output = shell_exec("python src/python/sentiment_model.py " . escapeshellarg($json));
 *   $result = json_decode($output, true);
 */

/**
 * 3. INVENTORY OPTIMIZER (inventory_optimizer.py)
 * ============================================================================
 * Generates inventory optimization recommendations
 * 
 * Usage:
 *   python src/python/inventory_optimizer.py '<product_json>' '[forecast_json]'
 * 
 * Parameters:
 *   - product_json: JSON object with product data
 *   - forecast_json: JSON array with forecast predictions
 * 
 * Product JSON Format:
 *   {
 *     "id": 1,
 *     "name": "Product Name",
 *     "current_stock": 50,
 *     "reorder_level": 20
 *   }
 * 
 * Forecast JSON Format:
 *   [
 *     {"date": "2024-01-16", "predicted_demand": 10},
 *     {"date": "2024-01-17", "predicted_demand": 15}
 *   ]
 * 
 * Output JSON:
 *   {
 *     "success": true,
 *     "product_id": 1,
 *     "product_name": "Product Name",
 *     "current_stock": 50,
 *     "reorder_level": 20,
 *     "predicted_30day_demand": 300,
 *     "average_daily_demand": 10.0,
 *     "days_until_stockout": 5.0,
 *     "priority": "critical",
 *     "recommendations": [
 *       "URGENT: Product will stock out in 5.0 days. Reorder immediately!"
 *     ],
 *     "suggested_reorder_quantity": 330,
 *     "optimal_stock_level": 450
 *   }
 * 
 * Example Usage in PHP:
 *   $product = json_encode(['id' => 1, 'current_stock' => 50, 'reorder_level' => 20]);
 *   $forecast = json_encode([['predicted_demand' => 10, 'date' => '2024-01-16']]);
 *   $output = shell_exec("python src/python/inventory_optimizer.py " . escapeshellarg($product) . " " . escapeshellarg($forecast));
 *   $result = json_decode($output, true);
 */

/**
 * ============================================================================
 * PHP FUNCTION DOCUMENTATION
 * ============================================================================
 */

/**
 * runPython($scriptName, $args = [])
 * 
 * Helper function to execute Python scripts and return JSON results
 * 
 * Parameters:
 *   - $scriptName: Name of Python script in src/python/ (without .py)
 *   - $args: Array of arguments to pass to script
 * 
 * Returns:
 *   Decoded JSON result as PHP array
 * 
 * Example:
 *   $result = runPython('forecast_model', ['sales_data.csv', '1', '30']);
 */

/**
 * logActivity($user_id, $action, $details = '')
 * 
 * Logs user actions to system_logs table
 * 
 * Parameters:
 *   - $user_id: ID of user performing action
 *   - $action: Action type (e.g., 'CSV_UPLOAD', 'FORECAST_GENERATED')
 *   - $details: Additional details about the action
 * 
 * Example:
 *   logActivity($user_id, 'CSV_UPLOAD', 'Uploaded 50 sales records');
 */

/**
 * sanitize($data)
 * 
 * Sanitizes user input by HTML escaping and trimming
 * 
 * Parameters:
 *   - $data: Input string to sanitize
 * 
 * Returns:
 *   Sanitized string
 * 
 * Example:
 *   $clean_name = sanitize($_POST['name']);
 */

/**
 * ============================================================================
 * DATABASE SCHEMA
 * ============================================================================
 */

/**
 * USERS TABLE
 * - id (INT, PRIMARY KEY)
 * - username (VARCHAR 50, UNIQUE)
 * - email (VARCHAR 100, UNIQUE)
 * - password (VARCHAR 255, hashed with bcrypt)
 * - company_name (VARCHAR 100)
 * - phone (VARCHAR 20)
 * - created_at (TIMESTAMP)
 * - updated_at (TIMESTAMP)
 * - is_active (BOOLEAN)
 */

/**
 * PRODUCTS TABLE
 * - id (INT, PRIMARY KEY)
 * - user_id (INT, FOREIGN KEY -> users.id)
 * - name (VARCHAR 100)
 * - sku (VARCHAR 50, UNIQUE)
 * - description (TEXT)
 * - category (VARCHAR 50)
 * - price (DECIMAL 10,2)
 * - reorder_level (INT)
 * - current_stock (INT)
 * - image_path (VARCHAR 255)
 * - created_at (TIMESTAMP)
 * - updated_at (TIMESTAMP)
 */

/**
 * SALES TABLE
 * - id (INT, PRIMARY KEY)
 * - user_id (INT, FOREIGN KEY -> users.id)
 * - product_id (INT, FOREIGN KEY -> products.id)
 * - quantity_sold (INT)
 * - sale_date (DATE)
 * - sale_amount (DECIMAL 10,2)
 * - created_at (TIMESTAMP)
 */

/**
 * INVENTORY TABLE
 * - id (INT, PRIMARY KEY)
 * - product_id (INT, FOREIGN KEY -> products.id)
 * - user_id (INT, FOREIGN KEY -> users.id)
 * - current_stock (INT)
 * - reorder_level (INT)
 * - last_restock_date (DATE)
 * - days_until_stockout (INT)
 * - recommendation (TEXT)
 * - updated_at (TIMESTAMP)
 */

/**
 * FORECAST_RESULTS TABLE
 * - id (INT, PRIMARY KEY)
 * - user_id (INT, FOREIGN KEY -> users.id)
 * - product_id (INT, FOREIGN KEY -> products.id)
 * - forecast_date (DATE)
 * - predicted_demand (INT)
 * - confidence_score (DECIMAL 3,2)
 * - peak_time (VARCHAR 50)
 * - trend (VARCHAR 20) - 'increasing', 'decreasing', 'stable'
 * - recommendation (TEXT)
 * - created_at (TIMESTAMP)
 */

/**
 * SENTIMENT_RESULTS TABLE
 * - id (INT, PRIMARY KEY)
 * - user_id (INT, FOREIGN KEY -> users.id)
 * - product_id (INT, FOREIGN KEY -> products.id)
 * - review_text (TEXT)
 * - sentiment_score (DECIMAL 3,2) - -1 to 1
 * - sentiment_label (VARCHAR 20) - 'positive', 'neutral', 'negative'
 * - key_phrases (TEXT) - Comma-separated
 * - created_at (TIMESTAMP)
 */

/**
 * NOTIFICATIONS TABLE
 * - id (INT, PRIMARY KEY)
 * - user_id (INT, FOREIGN KEY -> users.id)
 * - title (VARCHAR 200)
 * - message (TEXT)
 * - type (VARCHAR 20) - 'alert', 'info', 'warning', 'success'
 * - is_read (BOOLEAN)
 * - created_at (TIMESTAMP)
 */

/**
 * SYSTEM_LOGS TABLE
 * - id (INT, PRIMARY KEY)
 * - user_id (INT, FOREIGN KEY -> users.id)
 * - action (VARCHAR 100)
 * - details (TEXT)
 * - timestamp (TIMESTAMP)
 */

/**
 * ============================================================================
 * COMMON API INTEGRATION PATTERNS
 * ============================================================================
 */

// Pattern 1: Simple forecast generation
/*
$result = $conn->query("SELECT * FROM sales WHERE user_id = $user_id");
$csv_file = 'uploads/forecast_' . time() . '.csv';

// Export to CSV
// Call Python
$output = shell_exec("python forecast_model.py " . escapeshellarg($csv_file));
$forecast = json_decode($output, true);

// Store in database
foreach ($forecast['forecasts'] as $f) {
    $stmt = $conn->prepare("INSERT INTO forecast_results ... VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute();
}
*/

// Pattern 2: Batch sentiment analysis
/*
$reviews = ["Review 1", "Review 2", "Review 3"];
$json = json_encode($reviews);
$output = shell_exec("python sentiment_model.py " . escapeshellarg($json));
$results = json_decode($output, true);

foreach ($results['results'] as $idx => $sentiment) {
    $stmt = $conn->prepare("INSERT INTO sentiment_results ... VALUES (?, ?, ?, ?)");
    $stmt->execute();
}
*/

// Pattern 3: Inventory recommendations
/*
$product = $conn->query("SELECT * FROM products WHERE id = 1")->fetch_assoc();
$forecast = $conn->query("SELECT * FROM forecast_results WHERE product_id = 1 LIMIT 30");

$product_json = json_encode($product);
$forecast_json = json_encode($forecast->fetch_all(MYSQLI_ASSOC));

$output = shell_exec("python inventory_optimizer.py " . escapeshellarg($product_json) . " " . escapeshellarg($forecast_json));
$recommendation = json_decode($output, true);
*/

?>
