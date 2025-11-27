#!/usr/bin/env python3
"""
Inventory Optimization Engine
Provides recommendations based on forecasts and current stock levels
"""

import sys
import json
import pandas as pd
from datetime import datetime, timedelta

def optimize_inventory(product_data, forecast_data):
    """
    Generate inventory optimization recommendations
    
    Args:
        product_data: dict with product info {id, current_stock, reorder_level, name}
        forecast_data: list of forecast predictions {date, predicted_demand}
    """
    
    try:
        if not forecast_data:
            return {"error": "No forecast data provided"}
        
        # Convert to proper types to avoid type errors
        product_id = product_data.get('id')
        current_stock = float(product_data.get('current_stock', 0))
        reorder_level = float(product_data.get('reorder_level', 10))
        product_name = product_data.get('name', 'Unknown')
        
        # Calculate total demand for next period
        total_forecast = sum(float(f.get('predicted_demand', 0)) for f in forecast_data)
        avg_daily_demand = total_forecast / len(forecast_data) if forecast_data else 0
        
        # Calculate days until stockout
        if avg_daily_demand > 0:
            days_until_stockout = current_stock / avg_daily_demand
        else:
            days_until_stockout = float('inf')
        
        # Generate recommendations
        recommendations = []
        priority = "normal"
        
        # Critical: Stock running out
        if days_until_stockout < 3:
            recommendations.append(f"URGENT: {product_name} will stock out in {int(days_until_stockout)} days. Reorder immediately!")
            priority = "critical"
        
        # Warning: Below reorder level
        elif current_stock < reorder_level:
            recommended_quantity = int(total_forecast * 1.2)  # Order 20% extra
            recommendations.append(f"Stock below reorder level. Recommend ordering {recommended_quantity} units.")
            priority = "high"
        
        # Optimal: Stock is healthy
        elif current_stock > total_forecast * 1.5:
            recommendations.append(f"Current stock is sufficient. No immediate action needed. Monitor demand.")
            priority = "normal"
        
        # Growth opportunity
        if total_forecast > sum([float(f.get('predicted_demand', 0)) for f in forecast_data[:len(forecast_data)//2]] if forecast_data else [0]):
            recommendations.append(f"Demand trend is increasing. Consider increasing stock levels by 15-20%.")
        
        return {
            "success": True,
            "product_id": product_id,
            "product_name": product_name,
            "current_stock": int(current_stock),
            "reorder_level": int(reorder_level),
            "predicted_30day_demand": round(total_forecast, 2),
            "average_daily_demand": round(avg_daily_demand, 2),
            "days_until_stockout": round(days_until_stockout, 1) if days_until_stockout != float('inf') else "N/A",
            "priority": priority,
            "recommendations": recommendations,
            "suggested_reorder_quantity": int(total_forecast * 1.1),
            "optimal_stock_level": int(total_forecast * 1.5)
        }
    
    except Exception as e:
        return {"error": str(e)}

if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(json.dumps({"error": "Product data required"}))
        sys.exit(1)
    
    try:
        # Check if arguments are file paths or JSON strings
        arg1 = sys.argv[1]
        
        # Try to read as file first
        try:
            with open(arg1, 'r') as f:
                product_data = json.load(f)
            if len(sys.argv) > 2:
                with open(sys.argv[2], 'r') as f:
                    forecast_data = json.load(f)
            else:
                forecast_data = []
        except (FileNotFoundError, OSError):
            # If file doesn't exist, treat as JSON string
            product_data = json.loads(sys.argv[1])
            forecast_data = json.loads(sys.argv[2]) if len(sys.argv) > 2 else []
        
        result = optimize_inventory(product_data, forecast_data)
        print(json.dumps(result))
    except json.JSONDecodeError as e:
        print(json.dumps({"error": f"Invalid JSON: {str(e)}"}))
    except FileNotFoundError as e:
        print(json.dumps({"error": f"File not found: {str(e)}"}))
    except Exception as e:
        print(json.dumps({"error": f"Error: {str(e)}"}))
