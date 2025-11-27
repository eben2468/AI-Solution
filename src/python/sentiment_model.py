#!/usr/bin/env python3
"""
Sentiment Analysis Model using TextBlob and NLTK
Analyzes customer reviews and comments for sentiment
"""

import sys
import json
import warnings
from textblob import TextBlob
import re

warnings.filterwarnings('ignore')

def clean_text(text):
    """Clean text data"""
    text = re.sub(r'http\S+|www\S+|https\S+', '', text, flags=re.MULTILINE)
    text = re.sub(r'@\w+|#\w+', '', text)
    text = re.sub(r'[^\w\s]', '', text)
    return text.lower().strip()

def analyze_sentiment(text):
    """Analyze sentiment of text"""
    try:
        text = clean_text(text)
        
        if not text:
            return {
                "sentiment_score": 0,
                "sentiment_label": "neutral",
                "polarity": 0,
                "subjectivity": 0
            }
        
        blob = TextBlob(text)
        polarity = blob.sentiment.polarity
        subjectivity = blob.sentiment.subjectivity
        
        # Classify sentiment
        if polarity > 0.1:
            label = "positive"
        elif polarity < -0.1:
            label = "negative"
        else:
            label = "neutral"
        
        # Extract key phrases (simplified - words with more than 3 letters)
        words = text.split()
        key_phrases = [w for w in words if len(w) > 3][:5]
        
        return {
            "sentiment_score": round(polarity, 3),
            "sentiment_label": label,
            "polarity": round(polarity, 3),
            "subjectivity": round(subjectivity, 3),
            "key_phrases": key_phrases
        }
    
    except Exception as e:
        return {"error": str(e)}

def batch_analyze(reviews):
    """Analyze multiple reviews"""
    results = []
    positive_count = 0
    negative_count = 0
    neutral_count = 0
    
    for review in reviews:
        result = analyze_sentiment(review)
        results.append(result)
        
        if result.get('sentiment_label') == 'positive':
            positive_count += 1
        elif result.get('sentiment_label') == 'negative':
            negative_count += 1
        else:
            neutral_count += 1
    
    total = len(results)
    
    return {
        "success": True,
        "results": results,
        "summary": {
            "total_reviews": total,
            "positive_count": positive_count,
            "positive_percentage": round((positive_count / total * 100) if total > 0 else 0, 2),
            "negative_count": negative_count,
            "negative_percentage": round((negative_count / total * 100) if total > 0 else 0, 2),
            "neutral_count": neutral_count,
            "neutral_percentage": round((neutral_count / total * 100) if total > 0 else 0, 2),
            "average_sentiment": round(sum(r.get('sentiment_score', 0) for r in results) / total if total > 0 else 0, 3)
        }
    }

if __name__ == "__main__":
    try:
        # Read from stdin if available
        if not sys.stdin.isatty():
            input_data = sys.stdin.read().strip()
            if input_data:
                reviews = json.loads(input_data)
                if isinstance(reviews, list):
                    result = batch_analyze(reviews)
                else:
                    result = analyze_sentiment(str(reviews))
                print(json.dumps(result))
                sys.stdout.flush()
                sys.exit(0)
        
        # Fallback to command line arguments
        if len(sys.argv) < 2:
            print(json.dumps({"error": "Review text required"}))
            sys.exit(1)
        
        # Try to parse as JSON array first (batch analysis)
        reviews = json.loads(sys.argv[1])
        if isinstance(reviews, list):
            result = batch_analyze(reviews)
        else:
            # Single review
            result = analyze_sentiment(str(reviews))
    except json.JSONDecodeError:
        # If not JSON, treat as single review text
        if len(sys.argv) >= 2:
            review_text = sys.argv[1]
            result = analyze_sentiment(review_text)
        else:
            result = {"error": "Invalid input format"}
    except Exception as e:
        result = {"error": str(e)}
    
    print(json.dumps(result))
    sys.stdout.flush()
