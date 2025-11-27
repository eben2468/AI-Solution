-- AIDFOS Sample Test Data
-- Import this after importing the schema to test the system

USE aidfos_db;

-- Insert test user
INSERT INTO users (username, email, password, company_name, phone, is_active) VALUES
('testuser', 'test@example.com', '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcg7b3XeKeUxWdeS86E36DvDlFm', 'Test Company', '555-1234', TRUE);

SET @user_id = LAST_INSERT_ID();

-- Insert test products
INSERT INTO products (user_id, name, sku, description, category, price, reorder_level, current_stock) VALUES
(@user_id, 'Laptop', 'LAPTOP-001', 'High-performance laptop', 'Electronics', 999.99, 5, 12),
(@user_id, 'Mouse', 'MOUSE-001', 'Wireless mouse', 'Accessories', 29.99, 20, 45),
(@user_id, 'Keyboard', 'KEYBOARD-001', 'Mechanical keyboard', 'Accessories', 79.99, 10, 15),
(@user_id, 'Monitor', 'MONITOR-001', '27 inch 4K monitor', 'Electronics', 299.99, 3, 8),
(@user_id, 'USB Cable', 'CABLE-001', 'High-speed USB-C cable', 'Accessories', 9.99, 50, 150);

SET @laptop_id = LAST_INSERT_ID() - 4;
SET @mouse_id = LAST_INSERT_ID() - 3;
SET @keyboard_id = LAST_INSERT_ID() - 2;
SET @monitor_id = LAST_INSERT_ID() - 1;
SET @cable_id = LAST_INSERT_ID();

-- Insert test sales data (last 60 days)
INSERT INTO sales (user_id, product_id, quantity_sold, sale_date, sale_amount) VALUES
-- Laptop sales
(@user_id, @laptop_id, 1, DATE_SUB(NOW(), INTERVAL 59 DAY), 999.99),
(@user_id, @laptop_id, 1, DATE_SUB(NOW(), INTERVAL 57 DAY), 999.99),
(@user_id, @laptop_id, 2, DATE_SUB(NOW(), INTERVAL 55 DAY), 1999.98),
(@user_id, @laptop_id, 1, DATE_SUB(NOW(), INTERVAL 50 DAY), 999.99),
(@user_id, @laptop_id, 2, DATE_SUB(NOW(), INTERVAL 45 DAY), 1999.98),
(@user_id, @laptop_id, 1, DATE_SUB(NOW(), INTERVAL 40 DAY), 999.99),
(@user_id, @laptop_id, 3, DATE_SUB(NOW(), INTERVAL 35 DAY), 2999.97),
(@user_id, @laptop_id, 2, DATE_SUB(NOW(), INTERVAL 30 DAY), 1999.98),
(@user_id, @laptop_id, 2, DATE_SUB(NOW(), INTERVAL 25 DAY), 1999.98),
(@user_id, @laptop_id, 3, DATE_SUB(NOW(), INTERVAL 20 DAY), 2999.97),
(@user_id, @laptop_id, 2, DATE_SUB(NOW(), INTERVAL 15 DAY), 1999.98),
(@user_id, @laptop_id, 4, DATE_SUB(NOW(), INTERVAL 10 DAY), 3999.96),
(@user_id, @laptop_id, 3, DATE_SUB(NOW(), INTERVAL 5 DAY), 2999.97),
(@user_id, @laptop_id, 2, DATE_SUB(NOW(), INTERVAL 1 DAY), 1999.98),

-- Mouse sales
(@user_id, @mouse_id, 5, DATE_SUB(NOW(), INTERVAL 59 DAY), 149.95),
(@user_id, @mouse_id, 3, DATE_SUB(NOW(), INTERVAL 56 DAY), 89.97),
(@user_id, @mouse_id, 8, DATE_SUB(NOW(), INTERVAL 52 DAY), 239.92),
(@user_id, @mouse_id, 4, DATE_SUB(NOW(), INTERVAL 48 DAY), 119.96),
(@user_id, @mouse_id, 6, DATE_SUB(NOW(), INTERVAL 44 DAY), 179.94),
(@user_id, @mouse_id, 5, DATE_SUB(NOW(), INTERVAL 40 DAY), 149.95),
(@user_id, @mouse_id, 7, DATE_SUB(NOW(), INTERVAL 36 DAY), 209.93),
(@user_id, @mouse_id, 4, DATE_SUB(NOW(), INTERVAL 32 DAY), 119.96),
(@user_id, @mouse_id, 10, DATE_SUB(NOW(), INTERVAL 28 DAY), 299.90),
(@user_id, @mouse_id, 6, DATE_SUB(NOW(), INTERVAL 24 DAY), 179.94),
(@user_id, @mouse_id, 8, DATE_SUB(NOW(), INTERVAL 20 DAY), 239.92),
(@user_id, @mouse_id, 5, DATE_SUB(NOW(), INTERVAL 16 DAY), 149.95),
(@user_id, @mouse_id, 9, DATE_SUB(NOW(), INTERVAL 12 DAY), 269.91),
(@user_id, @mouse_id, 7, DATE_SUB(NOW(), INTERVAL 8 DAY), 209.93),
(@user_id, @mouse_id, 6, DATE_SUB(NOW(), INTERVAL 4 DAY), 179.94),

-- Keyboard sales
(@user_id, @keyboard_id, 2, DATE_SUB(NOW(), INTERVAL 58 DAY), 159.98),
(@user_id, @keyboard_id, 3, DATE_SUB(NOW(), INTERVAL 54 DAY), 239.97),
(@user_id, @keyboard_id, 2, DATE_SUB(NOW(), INTERVAL 50 DAY), 159.98),
(@user_id, @keyboard_id, 4, DATE_SUB(NOW(), INTERVAL 46 DAY), 319.96),
(@user_id, @keyboard_id, 1, DATE_SUB(NOW(), INTERVAL 42 DAY), 79.99),
(@user_id, @keyboard_id, 3, DATE_SUB(NOW(), INTERVAL 38 DAY), 239.97),
(@user_id, @keyboard_id, 2, DATE_SUB(NOW(), INTERVAL 34 DAY), 159.98),
(@user_id, @keyboard_id, 5, DATE_SUB(NOW(), INTERVAL 30 DAY), 399.95),
(@user_id, @keyboard_id, 2, DATE_SUB(NOW(), INTERVAL 26 DAY), 159.98),
(@user_id, @keyboard_id, 3, DATE_SUB(NOW(), INTERVAL 22 DAY), 239.97),

-- Monitor sales
(@user_id, @monitor_id, 1, DATE_SUB(NOW(), INTERVAL 57 DAY), 299.99),
(@user_id, @monitor_id, 2, DATE_SUB(NOW(), INTERVAL 51 DAY), 599.98),
(@user_id, @monitor_id, 1, DATE_SUB(NOW(), INTERVAL 47 DAY), 299.99),
(@user_id, @monitor_id, 1, DATE_SUB(NOW(), INTERVAL 43 DAY), 299.99),
(@user_id, @monitor_id, 2, DATE_SUB(NOW(), INTERVAL 39 DAY), 599.98),
(@user_id, @monitor_id, 1, DATE_SUB(NOW(), INTERVAL 33 DAY), 299.99),
(@user_id, @monitor_id, 3, DATE_SUB(NOW(), INTERVAL 27 DAY), 899.97),
(@user_id, @monitor_id, 1, DATE_SUB(NOW(), INTERVAL 21 DAY), 299.99),
(@user_id, @monitor_id, 2, DATE_SUB(NOW(), INTERVAL 14 DAY), 599.98),

-- Cable sales
(@user_id, @cable_id, 15, DATE_SUB(NOW(), INTERVAL 60 DAY), 149.85),
(@user_id, @cable_id, 10, DATE_SUB(NOW(), INTERVAL 55 DAY), 99.90),
(@user_id, @cable_id, 20, DATE_SUB(NOW(), INTERVAL 50 DAY), 199.80),
(@user_id, @cable_id, 12, DATE_SUB(NOW(), INTERVAL 45 DAY), 119.88),
(@user_id, @cable_id, 18, DATE_SUB(NOW(), INTERVAL 40 DAY), 179.82),
(@user_id, @cable_id, 14, DATE_SUB(NOW(), INTERVAL 35 DAY), 139.86),
(@user_id, @cable_id, 22, DATE_SUB(NOW(), INTERVAL 30 DAY), 219.78),
(@user_id, @cable_id, 16, DATE_SUB(NOW(), INTERVAL 25 DAY), 159.84),
(@user_id, @cable_id, 25, DATE_SUB(NOW(), INTERVAL 20 DAY), 249.75),
(@user_id, @cable_id, 13, DATE_SUB(NOW(), INTERVAL 15 DAY), 129.87),
(@user_id, @cable_id, 21, DATE_SUB(NOW(), INTERVAL 10 DAY), 209.79),
(@user_id, @cable_id, 17, DATE_SUB(NOW(), INTERVAL 5 DAY), 169.83);

-- Create inventory records
INSERT INTO inventory (product_id, user_id, current_stock, reorder_level) VALUES
(@laptop_id, @user_id, 12, 5),
(@mouse_id, @user_id, 45, 20),
(@keyboard_id, @user_id, 15, 10),
(@monitor_id, @user_id, 8, 3),
(@cable_id, @user_id, 150, 50);

-- Add sample notifications
INSERT INTO notifications (user_id, title, message, type, is_read) VALUES
(@user_id, 'Low Stock Alert', 'Monitor stock is running low. Consider reordering.', 'warning', FALSE),
(@user_id, 'System Welcome', 'Welcome to AIDFOS! Your system is ready to use.', 'info', TRUE),
(@user_id, 'Forecast Generated', 'Latest demand forecast has been generated.', 'success', TRUE);

-- Add sample system logs
INSERT INTO system_logs (user_id, action, details, timestamp) VALUES
(@user_id, 'LOGIN', 'User logged in', NOW()),
(@user_id, 'PRODUCTS_ADDED', 'Added 5 test products', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(@user_id, 'SALES_UPLOADED', 'Imported 60 sales records', DATE_SUB(NOW(), INTERVAL 2 DAY));

-- Add sample sentiment results
INSERT INTO sentiment_results (user_id, product_id, review_text, sentiment_score, sentiment_label, key_phrases) VALUES
(@user_id, @laptop_id, 'Great laptop! Fast and reliable.', 0.8, 'positive', 'great,laptop,fast,reliable'),
(@user_id, @mouse_id, 'Good quality at a fair price.', 0.7, 'positive', 'good,quality,price'),
(@user_id, @laptop_id, 'Battery life could be better.', -0.3, 'negative', 'battery,life'),
(@user_id, @keyboard_id, 'Amazing mechanical switches!', 0.9, 'positive', 'amazing,mechanical,switches'),
(@user_id, @monitor_id, 'Crystal clear display, very satisfied.', 0.85, 'positive', 'crystal,clear,display'),
(@user_id, @cable_id, 'Standard cable, nothing special.', 0.2, 'neutral', 'standard,cable');

-- Add sample forecast results
INSERT INTO forecast_results (user_id, product_id, forecast_date, predicted_demand, confidence_score, trend, recommendation) VALUES
(@user_id, @laptop_id, DATE_ADD(NOW(), INTERVAL 1 DAY), 2, 0.85, 'increasing', 'Consider increasing stock'),
(@user_id, @laptop_id, DATE_ADD(NOW(), INTERVAL 5 DAY), 3, 0.82, 'increasing', 'Demand is increasing'),
(@user_id, @laptop_id, DATE_ADD(NOW(), INTERVAL 10 DAY), 3, 0.79, 'increasing', 'Demand remains high'),
(@user_id, @mouse_id, DATE_ADD(NOW(), INTERVAL 1 DAY), 6, 0.88, 'increasing', 'High demand expected'),
(@user_id, @mouse_id, DATE_ADD(NOW(), INTERVAL 5 DAY), 7, 0.85, 'increasing', 'Steady high demand'),
(@user_id, @monitor_id, DATE_ADD(NOW(), INTERVAL 1 DAY), 1, 0.75, 'stable', 'Stable demand'),
(@user_id, @cable_id, DATE_ADD(NOW(), INTERVAL 1 DAY), 16, 0.90, 'increasing', 'High accessory demand');

-- Summary
SELECT 'Sample Data Import Complete!' AS Status;
SELECT COUNT(*) AS Total_Users FROM users;
SELECT COUNT(*) AS Total_Products FROM products;
SELECT COUNT(*) AS Total_Sales FROM sales;
SELECT COUNT(*) AS Total_Sentiment_Records FROM sentiment_results;
SELECT COUNT(*) AS Total_Forecast_Records FROM forecast_results;
