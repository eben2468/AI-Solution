# AIDFOS - Quick Start Guide

## ⚡ 5-Minute Setup

### Prerequisites
- ✅ XAMPP installed (Apache, PHP 7.4+, MySQL)
- ✅ Python 3.8+ installed
- ✅ pip (Python package manager)

---

## Step 1: Install Python Dependencies (2 minutes)

1. **Open Command Prompt** in the project folder:
   ```bash
   cd c:\xampp\htdocs\AI-Solution
   ```

2. **Install required packages**:
   ```bash
   pip install -r requirements.txt
   ```

3. **Download NLTK data** (needed for sentiment analysis):
   ```bash
   python -m textblob.download_corpora
   ```

---

## Step 2: Create Database (2 minutes)

1. **Start XAMPP**
   - Open XAMPP Control Panel
   - Click "Start" next to Apache and MySQL

2. **Open phpMyAdmin**
   - Go to: http://localhost/phpmyadmin
   - Log in with username: `root` (password: blank by default)

3. **Create Database**
   - Click "New" on the left
   - Database name: `aidfos_db`
   - Click "Create"

4. **Import Schema**
   - Click on `aidfos_db`
   - Go to "Import" tab
   - Click "Choose File" and select: `src/database/schema.sql`
   - Click "Import"

---

## Step 3: Verify Configuration (1 minute)

Open `config.php` and verify these credentials match your XAMPP setup:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');          // Leave blank if no password
define('DB_NAME', 'aidfos_db');
```

---

## ✅ Launch the System!

Open your browser and go to:
```
http://localhost/AI-Solution
```

### First Login
- **Email**: Use any email for registration
- **Password**: Create a strong password
- **Company Name**: Enter your company name (optional)

---

## 📚 How to Use Each Feature

### 1. **Products Page** 📦
- Click "Add Product" button
- Fill in: Name, SKU, Category, Price, Stock Level
- Set "Reorder Level" (quantity to trigger reorder alerts)
- Click "Add Product"

### 2. **Sales Upload** 📤
- Prepare a CSV file with columns:
  ```
  product_id,quantity_sold,sale_date,sale_amount
  1,10,2024-01-15,250.00
  2,5,2024-01-15,150.00
  ```
- Upload the CSV file
- The system will import all records

### 3. **Forecasting** 📈
- Click "Generate AI Forecast" button
- Select a product (optional - leave blank for all)
- Set days to forecast (30 days recommended)
- Click "Generate AI Forecast"
- View the prediction chart and recommendations

### 4. **Inventory Optimization** 🎯
- Go to "Inventory Optimization" page
- See AI recommendations for each product:
  - Green = Healthy stock
  - Yellow = Below reorder level
  - Red = Critical - may stockout soon

### 5. **Sentiment Analysis** 💬
- Copy customer reviews
- Paste one review per line
- Click "Analyze Sentiment"
- See sentiment breakdown (positive/neutral/negative)

---

## 🔧 Common Issues & Solutions

### "Python script not found"
**Problem**: Python scripts not executing
**Solution**:
1. Verify Python is in your PATH: `python --version`
2. Check file paths in config.php
3. Restart Apache after installing Python

### "Database connection failed"
**Problem**: Can't connect to MySQL
**Solution**:
1. Ensure MySQL is running in XAMPP
2. Check credentials in config.php
3. Verify database `aidfos_db` exists in phpMyAdmin

### "Module 'pandas' not found"
**Problem**: Python packages not installed
**Solution**:
```bash
pip install -r requirements.txt
```

### "Chart not displaying"
**Problem**: Forecast chart is blank
**Solution**:
1. Check browser console (F12)
2. Ensure Chart.js CDN is accessible
3. Upload sales data first before forecasting

---

## 📊 Example Workflow

1. **Create 2-3 products** in Products page
2. **Upload sample sales CSV** with data for last 60 days
3. **Generate forecast** to see 30-day predictions
4. **Check inventory** recommendations
5. **Analyze sample reviews** in Sentiment page
6. **View reports** to see all data

---

## 🎯 Key Features Explained

| Feature | Purpose | How to Use |
|---------|---------|-----------|
| **Dashboard** | Overview of your inventory health | View at a glance |
| **Forecasting** | AI predicts future demand | Upload sales data first |
| **Inventory** | Smart restocking recommendations | Check daily |
| **Sentiment** | Understand customer feedback | Paste reviews to analyze |
| **Reports** | Export data and metrics | Generate before meetings |

---

## 📝 Sample Data to Test

### Product Data
```
Name: Coffee Beans
SKU: COFFEE-001
Category: Beverages
Price: $12.50
Stock: 100 units
Reorder Level: 25 units
```

### Sales Data CSV
```csv
product_id,quantity_sold,sale_date,sale_amount
1,15,2024-01-01,187.50
1,12,2024-01-02,150.00
1,18,2024-01-03,225.00
1,10,2024-01-04,125.00
1,20,2024-01-05,250.00
```

### Sample Reviews for Sentiment
```
Great product, very satisfied with quality!
Not what I expected, disappointed.
It's okay, nothing special.
Amazing customer service and fast delivery!
Received damaged item, poor packaging.
```

---

## 🚀 Next Steps

1. ✅ Complete the 5-minute setup above
2. 📖 Read the full README.md for advanced features
3. 🔧 Customize settings in Settings page
4. 📊 Upload your real sales data
5. 🎯 Generate forecasts for your products

---

## 📞 Quick Reference

**Dashboard**: http://localhost/AI-Solution/dashboard.php
**Products**: http://localhost/AI-Solution/products.php
**Sales**: http://localhost/AI-Solution/sales_upload.php
**Forecasting**: http://localhost/AI-Solution/forecasting.php
**Inventory**: http://localhost/AI-Solution/inventory_optimization.php
**Sentiment**: http://localhost/AI-Solution/sentiment.php
**Reports**: http://localhost/AI-Solution/reports.php
**Settings**: http://localhost/AI-Solution/settings.php

---

## 💡 Pro Tips

✨ **Tip 1**: Upload at least 60 days of sales history for better forecasts
✨ **Tip 2**: Check inventory recommendations daily
✨ **Tip 3**: Analyze customer reviews monthly
✨ **Tip 4**: Use reports for stakeholder presentations
✨ **Tip 5**: Adjust reorder levels based on forecast trends

---

Enjoy using AIDFOS! 🎉
