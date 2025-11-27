# AIDFOS System Architecture

## 🏗️ High-Level Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                         USER BROWSER                             │
│                    (HTML5/CSS3/JavaScript)                       │
└────────────────────────────┬────────────────────────────────────┘
                             │ HTTP/HTTPS
                             ▼
┌─────────────────────────────────────────────────────────────────┐
│                   APACHE WEB SERVER (XAMPP)                      │
│                          │                                        │
│  ┌──────────────────────────────────────────────────────────┐  │
│  │              PHP APPLICATION LAYER                       │  │
│  ├──────────────────────────────────────────────────────────┤  │
│  │  • Authentication (Login/Register)                       │  │
│  │  • Business Logic (CRUD Operations)                      │  │
│  │  • Request Routing                                       │  │
│  │  • Python Integration Layer                              │  │
│  └──────────────────────────────────────────────────────────┘  │
│                             │                                     │
│         ┌───────────────────┼───────────────────┐                │
│         ▼                   ▼                   ▼                │
│   ┌──────────┐      ┌──────────────┐      ┌──────────┐         │
│   │  SESSION │      │ INPUT HANDLER│      │ OUTPUT   │         │
│   │  MANAGER │      │  & VALIDATOR │      │ FORMATTER│         │
│   └──────────┘      └──────────────┘      └──────────┘         │
│                                                                   │
└─────────────────┬──────────────────────────┬────────────────────┘
                  │                          │
                  ▼                          ▼
        ┌──────────────────┐      ┌─────────────────────┐
        │   MySQL/MariaDB  │      │  Python AI Engine   │
        │    Database      │      │                     │
        │                  │      │  • Forecasting      │
        │ ┌──────────────┐ │      │  • Sentiment        │
        │ │ users        │ │      │  • Optimization     │
        │ │ products     │ │      │                     │
        │ │ sales        │ │      │ Libraries:          │
        │ │ inventory    │ │      │ • scikit-learn      │
        │ │ forecasts    │ │      │ • pandas            │
        │ │ sentiment    │ │      │ • TextBlob          │
        │ │ notifications│ │      │ • NumPy             │
        │ │ logs         │ │      └─────────────────────┘
        │ └──────────────┘ │
        └──────────────────┘
```

---

## 📱 Application Layer Architecture

```
┌────────────────────────────────────────────────────────────────┐
│                    PUBLIC ENTRY POINT                           │
│                                                                  │
│  index.php ◄─── Authentication Gateway                         │
│     ├─► Login Page                                             │
│     └─► Registration Page                                      │
└───────────┬──────────────────────────────────────────────────┘
            │ (Authenticated Session)
            ▼
┌────────────────────────────────────────────────────────────────┐
│                    APPLICATION PAGES                            │
│                                                                  │
│  ┌─────────────────────────────────────────────────────────┐  │
│  │  DASHBOARD (dashboard.php)                              │  │
│  │  - Real-time statistics                                 │  │
│  │  - Inventory health                                     │  │
│  │  - Recent notifications                                 │  │
│  └─────────────────────────────────────────────────────────┘  │
│                                                                  │
│  ┌─────────────────────────────────────────────────────────┐  │
│  │  PRODUCTS (products.php)                                │  │
│  │  - CRUD Operations                                      │  │
│  │  - Inventory tracking                                   │  │
│  │  - Reorder level management                             │  │
│  └─────────────────────────────────────────────────────────┘  │
│                                                                  │
│  ┌─────────────────────────────────────────────────────────┐  │
│  │  SALES (sales_upload.php)                               │  │
│  │  - CSV upload handler                                   │  │
│  │  - Data validation                                      │  │
│  │  - Batch import                                         │  │
│  └─────────────────────────────────────────────────────────┘  │
│                                                                  │
│  ┌─────────────────────────────────────────────────────────┐  │
│  │  FORECASTING (forecasting.php)                          │  │
│  │  - Calls Python ML model                                │  │
│  │  - Stores predictions                                   │  │
│  │  - Displays forecasts                                   │  │
│  └─────────────────────────────────────────────────────────┘  │
│                                                                  │
│  ┌─────────────────────────────────────────────────────────┐  │
│  │  INVENTORY (inventory_optimization.php)                 │  │
│  │  - Smart recommendations                                │  │
│  │  - Stockout predictions                                 │  │
│  │  - Priority alerting                                    │  │
│  └─────────────────────────────────────────────────────────┘  │
│                                                                  │
│  ┌─────────────────────────────────────────────────────────┐  │
│  │  SENTIMENT (sentiment.php)                              │  │
│  │  - Review batch processing                              │  │
│  │  - Calls Python NLP model                               │  │
│  │  - Sentiment visualization                              │  │
│  └─────────────────────────────────────────────────────────┘  │
│                                                                  │
│  ┌─────────────────────────────────────────────────────────┐  │
│  │  REPORTS (reports.php)                                  │  │
│  │  - Financial summary                                    │  │
│  │  - Product performance                                  │  │
│  │  - Data export                                          │  │
│  └─────────────────────────────────────────────────────────┘  │
│                                                                  │
│  ┌─────────────────────────────────────────────────────────┐  │
│  │  SETTINGS (settings.php)                                │  │
│  │  - User profile                                         │  │
│  │  - Password management                                  │  │
│  │  - Preferences                                          │  │
│  └─────────────────────────────────────────────────────────┘  │
└────────────────────────────────────────────────────────────────┘
```

---

## 🤖 AI/ML Pipeline

```
┌─────────────────────────────────────────────────────────────────┐
│                    DATA FLOW PIPELINE                            │
└─────────────────────────────────────────────────────────────────┘

FORECASTING PIPELINE:
━━━━━━━━━━━━━━━━━━━━

Sales Data (DB) 
     ▼
 CSV Export
     ▼
forecast_model.py (Python)
     │
     ├─ Load Data
     ├─ Feature Engineering
     │  ├─ Day of week
     │  ├─ Moving averages
     │  └─ Seasonality
     ├─ Train Random Forest Model
     ├─ Generate Predictions
     └─ Return JSON
     ▼
PHP Processes JSON
     ▼
Store in Database
     ▼
Display in Dashboard


SENTIMENT PIPELINE:
━━━━━━━━━━━━━━━━━━

Customer Reviews (User Input)
     ▼
sentiment_model.py (Python)
     │
     ├─ Clean Text
     ├─ Analyze with TextBlob
     │  ├─ Polarity (-1 to +1)
     │  └─ Subjectivity
     ├─ Extract Key Phrases
     └─ Return JSON
     ▼
PHP Processes JSON
     ▼
Store Results
     ▼
Generate Charts


INVENTORY PIPELINE:
━━━━━━━━━━━━━━━━━━

Forecast Data
     ▼
Current Inventory
     ▼
inventory_optimizer.py
     │
     ├─ Calculate Days Until Stockout
     ├─ Generate Recommendations
     ├─ Suggest Reorder Quantity
     └─ Assign Priority
     ▼
Display Recommendations
     ▼
User Takes Action
```

---

## 🗄️ Database Layer

```
┌─────────────────────────────────────────────────────────────────┐
│                    DATABASE SCHEMA                               │
│                     (MySQL/MariaDB)                              │
└─────────────────────────────────────────────────────────────────┘

┌──────────────────────┐
│      USERS (1)       │◄──┐
├──────────────────────┤   │
│ id (PK)              │   │
│ username             │   │
│ email                │   │
│ password (bcrypt)    │   │
│ company_name         │   │
│ phone                │   │
│ created_at           │   │
│ updated_at           │   │
└──────────────────────┘   │
         │                 │
    (FK) │                 │
         ▼                 │
┌──────────────────────┐   │
│   PRODUCTS (n)       │───┤
├──────────────────────┤   │
│ id (PK)              │   │
│ user_id (FK)         │   │
│ name                 │   │
│ sku                  │   │
│ category             │   │
│ price                │   │
│ reorder_level        │   │
│ current_stock        │   │
│ created_at           │   │
└──────────────────────┘   │
         │                 │
    (FK) │        ┌────────┴──────┐
         ▼        │               │
┌──────────────────────┐   ┌──────────────────────┐
│    SALES (n)         │   │   INVENTORY (n)      │
├──────────────────────┤   ├──────────────────────┤
│ id (PK)              │   │ id (PK)              │
│ user_id (FK)         │   │ product_id (FK)      │
│ product_id (FK)      │   │ user_id (FK)         │
│ quantity_sold        │   │ current_stock        │
│ sale_date            │   │ reorder_level        │
│ sale_amount          │   │ days_until_stockout  │
│ created_at           │   │ recommendation       │
└──────────────────────┘   │ updated_at           │
         │                 └──────────────────────┘
         │
    (FK) │
         ▼
┌──────────────────────────────────┐
│   FORECAST_RESULTS (n)           │
├──────────────────────────────────┤
│ id (PK)                          │
│ user_id (FK) ──┐                │
│ product_id (FK)├──► PRODUCTS    │
│ forecast_date  │                │
│ predicted_demand                 │
│ confidence_score                 │
│ trend                            │
│ recommendation                   │
│ created_at                       │
└──────────────────────────────────┘

┌──────────────────────────────────┐
│   SENTIMENT_RESULTS (n)          │
├──────────────────────────────────┤
│ id (PK)                          │
│ user_id (FK) ──┐                │
│ product_id (FK)├──► PRODUCTS    │
│ review_text    │                │
│ sentiment_score                  │
│ sentiment_label                  │
│ key_phrases                      │
│ created_at                       │
└──────────────────────────────────┘

┌──────────────────────────────────┐  ┌──────────────────────────────────┐
│   NOTIFICATIONS (n)              │  │   SYSTEM_LOGS (n)                │
├──────────────────────────────────┤  ├──────────────────────────────────┤
│ id (PK)                          │  │ id (PK)                          │
│ user_id (FK)                     │  │ user_id (FK)                     │
│ title                            │  │ action                           │
│ message                          │  │ details                          │
│ type                             │  │ timestamp                        │
│ is_read                          │  │                                  │
│ created_at                       │  │                                  │
└──────────────────────────────────┘  └──────────────────────────────────┘
```

---

## 🔄 Data Flow Diagram

```
USER ACTIONS                    SYSTEM PROCESSING                   DATA STORAGE
═════════════════════════════════════════════════════════════════════════════════

Register/Login
    │
    ▼
┌─────────────┐               ┌──────────────┐                  ┌──────────────┐
│   HTML Form │──────────────►│ PHP Validate │─────────────────►│ MySQL users  │
└─────────────┘               │  & Sanitize  │                  │   TABLE      │
                              └──────────────┘                  └──────────────┘

Add Product
    │
    ▼
┌─────────────┐               ┌──────────────┐                  ┌──────────────┐
│   Form Data │──────────────►│  Insert to   │─────────────────►│ MySQL        │
└─────────────┘               │  products    │                  │ products/    │
                              │  inventory   │                  │ inventory    │
                              └──────────────┘                  └──────────────┘

Upload Sales CSV
    │
    ▼
┌─────────────┐               ┌──────────────┐                  ┌──────────────┐
│   CSV File  │──────────────►│  Parse CSV   │─────────────────►│ MySQL sales  │
└─────────────┘               │  Validate    │                  │   TABLE      │
                              │  Import      │                  └──────────────┘
                              └──────────────┘

Generate Forecast
    │
    ▼
┌──────────────────────────────────────────────────────────────────────────────┐
│ 1. Query sales data from DB                                                  │
│ 2. Export to CSV                                                             │
│ 3. Execute Python script: python forecast_model.py sales.csv                │
│ 4. Get JSON predictions from Python                                          │
│ 5. Parse JSON in PHP                                                         │
│ 6. Store predictions in forecast_results table                              │
│ 7. Display in Chart.js visualization                                        │
└──────────────────────────────────────────────────────────────────────────────┘

Analyze Sentiment
    │
    ▼
┌──────────────────────────────────────────────────────────────────────────────┐
│ 1. User pastes reviews in textarea                                          │
│ 2. PHP splits reviews and converts to JSON                                   │
│ 3. Execute Python: python sentiment_model.py '["review1", "review2"]'       │
│ 4. Get sentiment analysis from Python                                        │
│ 5. Parse and store in sentiment_results table                               │
│ 6. Display with sentiment charts                                            │
└──────────────────────────────────────────────────────────────────────────────┘
```

---

## 🔐 Security Architecture

```
┌─────────────────────────────────────────────────────────┐
│              SECURITY LAYERS                             │
└─────────────────────────────────────────────────────────┘

┌─────────────────────────┐
│  INPUT VALIDATION LAYER │
├─────────────────────────┤
│ • Type checking         │
│ • Length validation     │
│ • Format validation     │
│ • Sanitization          │
└─────────────────────────┘
         ▼
┌─────────────────────────┐
│  SQL INJECTION DEFENSE  │
├─────────────────────────┤
│ • Prepared statements   │
│ • Parameter binding     │
│ • Query parameterization│
└─────────────────────────┘
         ▼
┌─────────────────────────┐
│  AUTHENTICATION LAYER   │
├─────────────────────────┤
│ • Bcrypt password hash  │
│ • Session management    │
│ • User verification     │
│ • Login enforcement     │
└─────────────────────────┘
         ▼
┌─────────────────────────┐
│  FILE UPLOAD SECURITY   │
├─────────────────────────┤
│ • Type validation       │
│ • Size limits           │
│ • Safe directory        │
│ • Name sanitization     │
└─────────────────────────┘
         ▼
┌─────────────────────────┐
│  DATA PROTECTION        │
├─────────────────────────┤
│ • Encrypted passwords   │
│ • HTTPS ready           │
│ • User data isolation   │
└─────────────────────────┘
```

---

## 🚀 Deployment Architecture

```
┌────────────────────────────────────────────────────────────┐
│              PRODUCTION ENVIRONMENT                         │
├────────────────────────────────────────────────────────────┤
│                                                              │
│  ┌────────────────────────────────────────────────────┐   │
│  │  XAMPP Stack                                       │   │
│  ├────────────────────────────────────────────────────┤   │
│  │  Apache Web Server (Port 80/443)                   │   │
│  │  │                                                  │   │
│  │  ├─ PHP 7.4+ Engine                               │   │
│  │  │  └─ Application files (.php)                   │   │
│  │  │                                                  │   │
│  │  ├─ MySQL/MariaDB Engine (Port 3306)              │   │
│  │  │  └─ Database files (.ibd, .myd)                │   │
│  │  │                                                  │   │
│  │  └─ Control Panel                                 │   │
│  │     └─ Web Admin Console                          │   │
│  └────────────────────────────────────────────────────┘   │
│                                                              │
│  ┌────────────────────────────────────────────────────┐   │
│  │  Python Runtime                                   │   │
│  ├────────────────────────────────────────────────────┤   │
│  │  • Python 3.8+                                    │   │
│  │  • scikit-learn (ML models)                       │   │
│  │  • pandas (Data processing)                       │   │
│  │  • TextBlob (NLP)                                 │   │
│  │  • NumPy (Numerics)                               │   │
│  └────────────────────────────────────────────────────┘   │
│                                                              │
│  ┌────────────────────────────────────────────────────┐   │
│  │  File System                                       │   │
│  ├────────────────────────────────────────────────────┤   │
│  │  /uploads/        (CSV files)                     │   │
│  │  /logs/           (System logs)                   │   │
│  │  /assets/         (CSS, JS, images)               │   │
│  │  /src/            (Source code)                   │   │
│  └────────────────────────────────────────────────────┘   │
│                                                              │
└────────────────────────────────────────────────────────────┘
```

---

## 📊 Performance Architecture

```
OPTIMIZATION STRATEGIES:
═══════════════════════

DATABASE LEVEL:
- Indexed columns (user_id, product_id, sale_date)
- Foreign key constraints
- Prepared statements
- Connection pooling ready

APPLICATION LEVEL:
- Session caching
- Query optimization
- CSV chunking
- Asynchronous Python execution

FRONTEND LEVEL:
- Bootstrap CDN (cached)
- Chart.js CDN (cached)
- Minimal JavaScript
- Form validation (client-side)
```

---

## 🎯 Scalability Architecture

```
HORIZONTAL SCALING:
- Stateless PHP sessions (can move to Redis)
- Database independent user data
- Python scripts are stateless
- Load balancer ready

VERTICAL SCALING:
- Database: Increase MySQL RAM/CPU
- Python: Multi-threading support
- Apache: Process pooling (mod_mpm)
- File storage: NAS/Cloud ready

CACHING LAYER:
- Database query caching
- Session caching
- Forecast result caching
- Template caching ready
```

---

This architecture supports:
✅ Multiple concurrent users
✅ Real-time data processing
✅ AI model integration
✅ High availability
✅ Easy maintenance
✅ Future scalability
