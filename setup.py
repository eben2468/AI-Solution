#!/usr/bin/env python3
"""
AIDFOS System Initialization Script
Creates necessary directories and files for the system to run
"""

import os
import sys
from pathlib import Path

def create_directories():
    """Create necessary directories"""
    directories = [
        'uploads',
        'assets/css',
        'assets/js',
        'assets/images',
        'src/python',
        'src/php',
        'src/database',
        'logs'
    ]
    
    for dir_path in directories:
        Path(dir_path).mkdir(parents=True, exist_ok=True)
        print(f"✓ Created directory: {dir_path}")

def check_python_modules():
    """Check if required Python modules are installed"""
    required_modules = [
        'pandas',
        'numpy',
        'sklearn',
        'textblob',
        'nltk'
    ]
    
    missing = []
    for module in required_modules:
        try:
            __import__(module)
            print(f"✓ {module} is installed")
        except ImportError:
            missing.append(module)
            print(f"✗ {module} is NOT installed")
    
    if missing:
        print(f"\n⚠️  Missing modules: {', '.join(missing)}")
        print("Run: pip install -r requirements.txt")
        return False
    return True

def main():
    print("=" * 50)
    print("AIDFOS System Initialization")
    print("=" * 50)
    
    print("\n📁 Creating directories...")
    create_directories()
    
    print("\n📦 Checking Python modules...")
    modules_ok = check_python_modules()
    
    print("\n" + "=" * 50)
    if modules_ok:
        print("✓ System is ready!")
        print("\nNext steps:")
        print("1. Import schema.sql into MySQL (via phpMyAdmin)")
        print("2. Update database credentials in config.php")
        print("3. Start XAMPP (Apache + MySQL)")
        print("4. Open http://localhost/AI-Solution in browser")
    else:
        print("⚠️  Some modules are missing. Install them first.")
        print("Run: pip install -r requirements.txt")
    print("=" * 50)

if __name__ == "__main__":
    main()
