# AIDFOS - AI-Powered Demand Forecasting and Inventory Optimization System

A comprehensive AI-powered system built with PHP and Python to help businesses accurately predict demand, optimize inventory, and analyze customer sentiment.

## 📋 Features

✅ **User Authentication** - Secure login and registration
✅ **Demand Forecasting** - AI-powered demand prediction using Random Forest
✅ **Inventory Optimization** - Smart recommendations to prevent stockouts
✅ **Sentiment Analysis** - Analyze customer reviews and feedback
✅ **Sales Management** - Upload and track sales data
✅ **Product Management** - Manage products and stock levels
✅ **Reports & Analytics** - Generate comprehensive reports
✅ **Real-time Dashboard** - Monitor key metrics and KPIs

## 🛠️ Technology Stack

### Frontend
- HTML5
- CSS3 / Bootstrap 5
- JavaScript
- Chart.js (for graphs)

### Backend
- PHP 7.4+
- MySQL/MariaDB

### AI/ML
- Python 3.8+
- scikit-learn (Machine Learning)
- TextBlob (Sentiment Analysis)
- Pandas & NumPy (Data Processing)

## 📦 Installation

### Prerequisites
- XAMPP (with PHP 7.4+, Apache, MySQL)
- Python 3.8+
- pip (Python package manager)

### Step 1: Database Setup

1. Open phpMyAdmin (http://localhost/phpmyadmin)
2. Create a new database named `aidfos_db`
3. Import the schema:
   - Go to Import tab
   - Select `src/database/schema.sql`
   - Click Import

Or run the SQL directly in phpMyAdmin.

### Step 2: Install Python Dependencies

Open Command Prompt/PowerShell and run:

```bash
cd c:\xampp\htdocs\AI-Solution
pip install -r requirements.txt

# Download NLTK data (for sentiment analysis)
python -m textblob.download_corpora
```

### Step 3: Update Configuration

Edit `config.php` and update:
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', ''); // Your MySQL password
define('DB_NAME', 'aidfos_db');
```

### Step 4: Start XAMPP

1. Open XAMPP Control Panel
2. Start Apache and MySQL
3. Open http://localhost/AI-Solution in your browser

## 🚀 Usage

### 1. Register Account
- Go to http://localhost/AI-Solution
- Click "Register" and create your account

### 2. Add Products
- Go to "Products" page
- Click "Add Product" and enter product details

### 3. Upload Sales Data
- Go to "Sales Upload"
- Upload a CSV with columns: `product_id, quantity_sold, sale_date, sale_amount`

### 4. Generate Forecasts
- Go to "Forecasting"
- Click "Generate AI Forecast"
- View predictions for next 30 days

### 5. Check Inventory Recommendations
- Go to "Inventory Optimization"
- Get AI-powered recommendations for stock levels

### 6. Analyze Sentiment
- Go to "Sentiment Analysis"
- Paste customer reviews
- Get sentiment scores and insights

## 📁 Project Structure

```
AI-Solution/
├── config.php                          # Configuration file
├── index.php                           # Login page
├── dashboard.php                       # Main dashboard
├── products.php                        # Product management
├── sales_upload.php                    # Sales data upload
├── forecasting.php                     # Forecasting engine
├── inventory_optimization.php          # Inventory recommendations
├── sentiment.php                       # Sentiment analysis
├── reports.php                         # Reports generation
├── settings.php                        # User settings
├── logout.php                          # Logout handler
├── src/
│   ├── python/
│   │   ├── forecast_model.py          # Demand forecasting ML model
│   │   ├── sentiment_model.py         # Sentiment analysis model
│   │   └── inventory_optimizer.py     # Inventory optimization logic
│   ├── database/
│   │   └── schema.sql                 # Database schema
│   └── php/                           # PHP utility functions
├── uploads/                            # CSV and data files
├── assets/
│   ├── css/                           # Stylesheets
│   ├── js/                            # JavaScript files
│   └── images/                        # Images
└── requirements.txt                   # Python dependencies
```

## 📊 Sample CSV Format

For sales upload, use this format:

```csv
product_id,quantity_sold,sale_date,sale_amount
1,10,2024-01-15,250.00
2,5,2024-01-15,150.00
1,15,2024-01-16,375.00
```

## 🔐 Security

- Passwords are hashed using bcrypt
- SQL injection prevention with prepared statements
- CSRF protection recommended
- Session-based authentication

## 📈 Performance Tips

- Archive old sales data regularly
- Run forecasting during off-peak hours
- Cache forecast results
- Index frequently searched columns

## 🐛 Troubleshooting

### Python script not found error
- Ensure Python is in your PATH
- Use absolute paths in shell_exec()
- Test Python separately: `python --version`

### Database connection error
- Check MySQL is running in XAMPP
- Verify credentials in config.php
- Ensure aidfos_db exists

### Chart not displaying
- Check Chart.js CDN is accessible
- Verify data format in JavaScript
- Check browser console for errors

## 📝 License

This project is provided as-is for educational and commercial use.

## 🤝 Support

For issues or questions, check:
- Database logs in phpMyAdmin
- PHP error logs in XAMPP
- Python console output
- Browser developer tools

## 🎯 Future Enhancements

- Advanced ML models (LSTM, Prophet)
- Email notifications
- Multi-warehouse support
- API endpoints
- Mobile app
- Advanced analytics
- Supplier integration

---

Built with ❤️ for AI-Powered Inventory Management
