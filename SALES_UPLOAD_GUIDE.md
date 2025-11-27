# Sales Upload Module - Complete Functionality Guide

## Overview
The `sales_upload.php` page is now fully functional with comprehensive file upload capabilities, validation, error handling, and user-friendly interface.

## Features Implemented

### 1. **File Upload Processing**
- ✅ CSV file validation (checks MIME type and file extension)
- ✅ File size validation (max 10MB)
- ✅ Automatic creation of uploads directory if missing
- ✅ Secure file naming with timestamp to prevent conflicts
- ✅ Safe file handling with proper error messages for upload failures

### 2. **CSV Data Validation**
- ✅ Header validation (must contain 4 columns minimum)
- ✅ Individual field validation:
  - `product_id`: Must be a positive integer
  - `quantity_sold`: Must be a positive integer
  - `sale_date`: Must be a valid date (supports multiple formats)
  - `sale_amount`: Must be a valid number (positive or zero)
- ✅ Row-by-row error reporting with specific error messages
- ✅ Product ownership verification (ensures products belong to the user)
- ✅ Automatic date format conversion to YYYY-MM-DD
- ✅ Empty row handling (skips blank rows gracefully)

### 3. **Database Integration**
- ✅ Prepared statements to prevent SQL injection
- ✅ Foreign key validation (checks product exists and belongs to user)
- ✅ Transaction-like behavior with error tracking per row
- ✅ Comprehensive error messages from database operations
- ✅ Activity logging for audit trail

### 4. **User Interface Enhancements**
- ✅ Drag-and-drop file upload functionality
- ✅ Click-to-select file input
- ✅ Real-time file validation feedback
- ✅ Visual feedback during upload process
- ✅ File size display in human-readable format
- ✅ Success/warning/error message alerts
- ✅ Recent sales records display with pagination (last 100 records)

### 5. **JavaScript Features**
- ✅ Drag-and-drop event handling
- ✅ File type and size validation before upload
- ✅ Visual feedback on drag operations
- ✅ Upload button state management
- ✅ File information display
- ✅ Form submission prevention for invalid files
- ✅ Responsive design for mobile devices

## CSV File Format

**Required Columns (in this order):**
```
product_id,quantity_sold,sale_date,sale_amount
```

**Example Data:**
```csv
product_id,quantity_sold,sale_date,sale_amount
1,10,2024-01-15,250.00
2,5,2024-01-15,150.00
3,15,2024-01-16,375.50
1,8,2024-01-16,200.00
4,20,2024-01-17,500.00
```

**Supported Date Formats:**
- YYYY-MM-DD (recommended: 2024-01-15)
- MM/DD/YYYY (01/15/2024)
- DD-MM-YYYY (15-01-2024)
- Any format that PHP's `strtotime()` function recognizes

## How to Use

1. **Navigate to Sales Upload page** - Click "Sales Upload" in the sidebar
2. **Select a CSV file** - Either:
   - Click the upload box to browse your files
   - Drag and drop a CSV file into the box
3. **Verify file** - Check that the selected file shows "✅ Ready to upload"
4. **Submit** - Click "Upload Sales Data" button
5. **Review results** - Check success/error messages
6. **View records** - See recently uploaded sales in the table below

## Error Handling

### Common Issues and Solutions

| Error | Cause | Solution |
|-------|-------|----------|
| File is not valid CSV | Wrong file type | Ensure file is .csv format |
| File is too large | Exceeds 10MB | Split file into smaller chunks |
| Invalid product_id | Product doesn't exist or missing column | Verify product exists and CSV has correct columns |
| Invalid quantity_sold | Not a positive integer | Ensure quantity is a whole number > 0 |
| Invalid sale_date | Wrong date format | Use YYYY-MM-DD or other standard date format |
| Invalid sale_amount | Not a number or negative | Ensure amount is a valid number |

## Sample CSV File

A sample file `sample_sales.csv` is provided in the root directory for testing purposes.

## Security Features

- ✅ User authentication check on page load
- ✅ SQL injection prevention via prepared statements
- ✅ File upload directory isolation
- ✅ Input sanitization for all user data
- ✅ Product ownership verification (users can only upload sales for their own products)
- ✅ CSRF protection through form methods
- ✅ Secure file naming to prevent directory traversal

## Performance Considerations

- Large CSV files (1000+ rows) are processed row-by-row to prevent memory issues
- Temporary uploaded files are cleaned up after processing
- Database indexes on sales table for fast querying
- Limit of 100 most recent records displayed to prevent slow page loads

## Technical Specifications

- **Max File Size:** 10MB
- **Supported File Types:** .csv (text/csv, application/csv, text/plain)
- **Database:** Uses prepared statements for all queries
- **Display:** Shows last 100 sales records ordered by sale_date descending
- **Date Format Storage:** YYYY-MM-DD (ISO 8601 standard)
- **Amount Format:** DECIMAL(10,2) - supports up to 99,999,999.99

## Troubleshooting

### "Failed to upload file. Please check folder permissions."
- Ensure the `uploads/` directory exists
- Check that the web server has write permissions to the uploads directory
- The application will automatically create the directory if it doesn't exist

### "Product ID X not found"
- Verify that the product exists in your Products list
- Ensure you own the product (logged in with correct user account)
- Check the product ID matches exactly

### "No valid records found in the CSV file"
- Verify CSV has correct column headers
- Ensure at least one data row exists (after headers)
- Check that all required fields are populated

## Future Enhancements

- Bulk edit functionality for uploaded records
- CSV download of recent sales
- Advanced filtering and search
- Data visualization charts
- Duplicate detection and handling
- Import history and rollback capability
