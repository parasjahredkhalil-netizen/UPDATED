<?php
/**
 * AI Recommendation Helper for Community Bar & Cafe
 * This file provides functions to call the Flask recommendation API
 */

class AIRecommender {
    private $api_url = 'http://localhost:5000';
    private $cache_ttl = 300; // seconds
    private $session_key = 'ai_recommendations';

    public function __construct()
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
    }
    
    /**
     * Get AI recommendations based on user's last orders
     */
    public function getRecommendations($user_id, $conn) {
        // Get user's recent orders and total order count in a single query
        $stmt = $conn->prepare("
            SELECT 
                p.name, 
                o.created_at,
                (SELECT COUNT(DISTINCT o2.id) FROM orders o2 WHERE o2.user_id = ?) as total_orders
            FROM order_items oi 
            JOIN orders o ON oi.order_id = o.id 
            JOIN products p ON oi.product_id = p.productid 
            WHERE o.user_id = ? 
            ORDER BY o.created_at DESC 
            LIMIT 2
        ");
        $stmt->bind_param("ii", $user_id, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $last_item = null;
        $second_last_item = null;
        $total_orders = 0;
        $count = 0;
        
        while ($row = $result->fetch_assoc()) {
            if ($count == 0) {
                $last_item = $row['name'];
                $total_orders = $row['total_orders'] ?? 0;
            } else if ($count == 1) {
                $second_last_item = $row['name'];
            }
            $count++;
        }
        
        $stmt->close();
        
        // Determine time of day
        $hour = (int)date('H');
        if ($hour >= 5 && $hour < 12) {
            $time_of_day = 'Morning';
        } else if ($hour >= 12 && $hour < 18) {
            $time_of_day = 'Afternoon';
        } else {
            $time_of_day = 'Evening';
        }
        
        // Get day of week
        $day_of_week = date('D');
        
        // Build a short-lived cache key so we avoid calling the API on every page load
        $cacheData = [
            'last_item' => $last_item ?? '',
            'second_last_item' => $second_last_item ?? '',
            'total_orders' => $total_orders,
            'time_of_day' => $time_of_day,
            'day_of_week' => $day_of_week
        ];

        $cacheHash = md5(json_encode($cacheData));

        if (!isset($_SESSION[$this->session_key])) {
            $_SESSION[$this->session_key] = [];
        }

        // Return cached recommendations when available and fresh
        if (isset($_SESSION[$this->session_key][$user_id])) {
            $entry = $_SESSION[$this->session_key][$user_id];
            if (isset($entry['hash'], $entry['time'], $entry['recommendations']) && $entry['hash'] === $cacheHash && (time() - $entry['time']) < $this->cache_ttl) {
                return $entry['recommendations'];
            }
        }

        // If API isn't available, use fallback immediately to avoid delays
        if (!$this->isAPIAvailable()) {
            $recommendations = $this->getFallbackRecommendations($time_of_day);
        } else {
            // Call AI API
            $recommendations = $this->callRecommendationAPI([
                'user_id' => $user_id,
                'time_of_day' => $time_of_day,
                'day_of_week' => $day_of_week,
                'last_item' => $last_item,
                'second_last_item' => $second_last_item,
                'total_orders' => $total_orders
            ]);
        }

        if (!is_array($recommendations)) {
            $recommendations = (array)$recommendations;
        }

        // Cache result per-user
        $_SESSION[$this->session_key][$user_id] = [
            'hash' => $cacheHash,
            'time' => time(),
            'recommendations' => $recommendations
        ];

        return $recommendations;
    }
    
    /**
     * Get simple recommendations (no user context needed)
     */
    public function getSimpleRecommendations($time_of_day = null) {
        if (!$time_of_day) {
            $hour = (int)date('H');
            if ($hour >= 5 && $hour < 12) {
                $time_of_day = 'Morning';
            } else if ($hour >= 12 && $hour < 18) {
                $time_of_day = 'Afternoon';
            } else {
                $time_of_day = 'Evening';
            }
        }
        
        // Avoid network call if API is down — use cached availability check
        if (!$this->isAPIAvailable()) {
            return $this->getFallbackRecommendations($time_of_day);
        }

        $url = $this->api_url . '/api/recommend/simple?time=' . urlencode($time_of_day);

        try {
            $response = @file_get_contents($url);
            if ($response === false) {
                return $this->getFallbackRecommendations($time_of_day);
            }

            $data = json_decode($response, true);
            if (isset($data['recommendations'])) {
                return $data['recommendations'];
            }
        } catch (Exception $e) {
            return $this->getFallbackRecommendations($time_of_day);
        }

        return $this->getFallbackRecommendations($time_of_day);
    }
    
    /**
     * Call the recommendation API with short timeout
     */
    private function callRecommendationAPI($data) {
        $url = $this->api_url . '/api/recommend';
        
        // Use shorter timeout (2 seconds) to fail fast if API is slow
        $options = [
            'http' => [
                'header'  => "Content-type: application/json\r\n",
                'method'  => 'POST',
                'content' => json_encode($data),
                'timeout' => 2  // Reduced from 5 to 2 seconds
            ]
        ];
        
        $context  = stream_context_create($options);
        
        try {
            $response = @file_get_contents($url, false, $context);
            
            if ($response === false) {
                // API not available, use fallback
                return $this->getFallbackRecommendations($data['time_of_day']);
            }
            
            $result = json_decode($response, true);
            
            if (isset($result['recommendations'])) {
                return $result['recommendations'];
            }
        } catch (Exception $e) {
            // Error calling API, use fallback
        }
        
        return $this->getFallbackRecommendations($data['time_of_day']);
    }
    
    /**
     * Fallback recommendations when API is not available
     */
    private function getFallbackRecommendations($time_of_day) {
        $recommendations = [
            'Morning' => ['Bacon Sandwich', 'Iced Americano', 'French Fries'],
            'Afternoon' => ['Iced Spanish Latte', 'Beef Quesadilla', 'Nachos and Cheese'],
            'Evening' => ['Bacon Carbonara', 'Iced Caramel Macchiato', 'Mango Shake']
        ];
        
        return $recommendations[$time_of_day] ?? $recommendations['Afternoon'];
    }
    
    /**
     * Check if API is running (with caching to avoid repeated checks)
     */
    public function isAPIAvailable() {
        // Use session cache to avoid checking API on every page load
        if (isset($_SESSION['api_available_check'])) {
            $check = $_SESSION['api_available_check'];
            // Cache for 5 minutes
            if (time() - $check['time'] < 300) {
                return $check['available'];
            }
        }
        
        $url = $this->api_url . '/api/health';
        
        // Use a very short timeout (2 seconds) for the availability check
        $context = stream_context_create([
            'http' => ['timeout' => 2]
        ]);
        
        $response = @file_get_contents($url, false, $context);
        $available = $response !== false;
        
        // Cache the result
        $_SESSION['api_available_check'] = [
            'available' => $available,
            'time' => time()
        ];
        
        return $available;
    }
}
?>
