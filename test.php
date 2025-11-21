<?php
/**
 * Theme Color Test File
 * 
 * This file contains various PHP syntax elements to test theme colors:
 * - Classes, interfaces, traits
 * - Functions and methods
 * - Variables and constants
 * - Control structures
 * - Comments and documentation
 * - Strings, numbers, arrays
 * - Namespaces and use statements
 */

namespace App\Services;

use DateTime;
use PDO;
use Exception;
use InvalidArgumentException;

// Define constants
define('MAX_RETRY_COUNT', 3);
define('API_VERSION', '2.1.0');
const CACHE_ENABLED = true;
const DEBUG_MODE = false;

/**
 * User management class
 */
class UserManager
{
    private $connection;
    protected $cache = [];
    public $lastError = null;
    
    // Static property
    private static $instance = null;
    
    /**
     * Constructor
     * 
     * @param PDO $connection Database connection
     */
    public function __construct(PDO $connection)
    {
        $this->connection = $connection;
        echo "UserManager initialized\n";
    }
    
    /**
     * Get singleton instance
     * 
     * @return self
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self(createConnection());
        }
        return self::$instance;
    }
    
    /**
     * Find user by ID
     * 
     * @param int $userId User ID
     * @return array|null User data or null
     */
    public function findUserById(int $userId): ?array
    {
        // Check cache first
        if (isset($this->cache[$userId])) {
            return $this->cache[$userId];
        }
        
        $query = "SELECT * FROM users WHERE id = :id AND active = 1";
        $statement = $this->connection->prepare($query);
        $statement->bindParam(':id', $userId, PDO::PARAM_INT);
        $statement->execute();
        
        $user = $statement->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            $this->cache[$userId] = $user;
            return $user;
        }
        
        return null;
    }
    
    /**
     * Create new user
     */
    public function createUser(string $username, string $email, string $password): bool
    {
        try {
            $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
            
            $sql = <<<SQL
                INSERT INTO users (username, email, password, created_at) 
                VALUES (:username, :email, :password, NOW())
SQL;
            
            $stmt = $this->connection->prepare($sql);
            $result = $stmt->execute([
                'username' => $username,
                'email' => $email,
                'password' => $hashedPassword
            ]);
            
            return $result;
        } catch (Exception $e) {
            $this->lastError = $e->getMessage();
            error_log("Failed to create user: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Update user preferences
     */
    public function updatePreferences(int $userId, array $preferences): void
    {
        $allowedKeys = ['theme', 'language', 'notifications', 'timezone'];
        $filtered = array_filter(
            $preferences,
            fn($key) => in_array($key, $allowedKeys),
            ARRAY_FILTER_USE_KEY
        );
        
        foreach ($filtered as $key => $value) {
            echo "Setting $key = $value\n";
        }
    }
}

/**
 * Interface for cache implementations
 */
interface CacheInterface
{
    public function get(string $key): mixed;
    public function set(string $key, mixed $value, int $ttl = 3600): bool;
    public function delete(string $key): bool;
    public function clear(): bool;
}

/**
 * Redis cache implementation
 */
class RedisCache implements CacheInterface
{
    private $redis;
    private $prefix = 'app:';
    
    public function get(string $key): mixed
    {
        $value = $this->redis->get($this->prefix . $key);
        return $value ? unserialize($value) : null;
    }
    
    public function set(string $key, mixed $value, int $ttl = 3600): bool
    {
        return $this->redis->setex(
            $this->prefix . $key,
            $ttl,
            serialize($value)
        );
    }
    
    public function delete(string $key): bool
    {
        return (bool) $this->redis->del($this->prefix . $key);
    }
    
    public function clear(): bool
    {
        // Implementation here
        return true;
    }
}

/**
 * Trait for logging functionality
 */
trait Loggable
{
    protected $logLevel = 'info';
    
    protected function log(string $message, string $level = 'info'): void
    {
        $timestamp = date('Y-m-d H:i:s');
        $formatted = "[$timestamp] [$level] $message\n";
        file_put_contents('app.log', $formatted, FILE_APPEND);
    }
    
    protected function logError(string $message): void
    {
        $this->log($message, 'error');
    }
}

/**
 * API Client class
 */
class ApiClient
{
    use Loggable;
    
    private string $baseUrl;
    private array $headers = [];
    private int $timeout = 30;
    
    public function __construct(string $baseUrl, ?string $apiKey = null)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        
        if ($apiKey !== null) {
            $this->headers['Authorization'] = "Bearer $apiKey";
        }
        
        $this->headers['User-Agent'] = 'PHP-Client/1.0';
        $this->headers['Accept'] = 'application/json';
    }
    
    /**
     * Make GET request
     */
    public function get(string $endpoint, array $params = []): array
    {
        $url = $this->baseUrl . '/' . ltrim($endpoint, '/');
        
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }
        
        $this->log("GET request to: $url");
        
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTPHEADER => $this->buildHeaders(),
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return [
            'status' => $httpCode,
            'data' => json_decode($response, true),
            'success' => $httpCode >= 200 && $httpCode < 300
        ];
    }
    
    private function buildHeaders(): array
    {
        $formatted = [];
        foreach ($this->headers as $key => $value) {
            $formatted[] = "$key: $value";
        }
        return $formatted;
    }
}

// Helper functions

/**
 * Create database connection
 */
function createConnection(): PDO
{
    $host = getenv('DB_HOST') ?: 'localhost';
    $db = getenv('DB_NAME') ?: 'myapp';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') ?: '';
    
    $dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";
    
    return new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

/**
 * Format price with currency
 */
function formatPrice(float $amount, string $currency = 'USD'): string
{
    $symbols = [
        'USD' => '$',
        'EUR' => '€',
        'GBP' => '£',
        'TRY' => '₺'
    ];
    
    $symbol = $symbols[$currency] ?? $currency;
    return $symbol . number_format($amount, 2);
}

/**
 * Validate email address
 */
function validateEmail(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Calculate discount
 */
function calculateDiscount(float $price, int $percentage): float
{
    if ($percentage < 0 || $percentage > 100) {
        throw new InvalidArgumentException("Percentage must be between 0 and 100");
    }
    
    return $price * (1 - $percentage / 100);
}

// Main execution

$products = [
    ['id' => 1, 'name' => 'Laptop', 'price' => 1299.99, 'stock' => 15],
    ['id' => 2, 'name' => 'Mouse', 'price' => 29.99, 'stock' => 150],
    ['id' => 3, 'name' => 'Keyboard', 'price' => 89.99, 'stock' => 75],
    ['id' => 4, 'name' => 'Monitor', 'price' => 349.99, 'stock' => 30],
    ['id' => 5, 'name' => 'Headphones', 'price' => 159.99, 'stock' => 60],
];

echo "=== Product Catalog ===\n\n";

foreach ($products as $product) {
    $formattedPrice = formatPrice($product['price'], 'USD');
    $stockStatus = $product['stock'] > 50 ? 'In Stock' : 'Low Stock';
    
    echo "#{$product['id']}: {$product['name']}\n";
    echo "  Price: $formattedPrice\n";
    echo "  Status: $stockStatus ({$product['stock']} units)\n";
    
    if ($product['price'] > 100) {
        $discounted = calculateDiscount($product['price'], 10);
        echo "  10% OFF: " . formatPrice($discounted, 'USD') . "\n";
    }
    
    echo "\n";
}

// Test various control structures
$total = 0;
$count = 0;

for ($i = 0; $i < count($products); $i++) {
    $total += $products[$i]['price'];
    $count++;
}

$average = $count > 0 ? $total / $count : 0;
echo "Average price: " . formatPrice($average, 'USD') . "\n\n";

// Switch statement
$dayOfWeek = date('N');
$message = match ((int) $dayOfWeek) {
    1 => "It's Monday - Start of the week!",
    2, 3, 4 => "Midweek hustle",
    5 => "TGIF!",
    6, 7 => "Weekend!",
    default => "Unknown day"
};

echo $message . "\n\n";

// Array operations
$numbers = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];
$evens = array_filter($numbers, fn($n) => $n % 2 === 0);
$squares = array_map(fn($n) => $n ** 2, $evens);
$sum = array_reduce($squares, fn($carry, $item) => $carry + $item, 0);

echo "Even numbers: " . implode(', ', $evens) . "\n";
echo "Squared: " . implode(', ', $squares) . "\n";
echo "Sum of squares: $sum\n\n";

// String operations
$text = "  Hello, World!  ";
$processed = strtoupper(trim($text));
$reversed = strrev($processed);
$length = strlen($processed);

echo "Original: '$text'\n";
echo "Processed: '$processed'\n";
echo "Reversed: '$reversed'\n";
echo "Length: $length characters\n\n";

// Regular expressions
$emails = [
    'valid@example.com',
    'invalid.email',
    'another@test.co.uk',
    'bad@',
    'test@domain.com'
];

echo "Email validation:\n";
foreach ($emails as $email) {
    $isValid = validateEmail($email) ? '✓' : '✗';
    echo "  $isValid $email\n";
}

echo "\n=== End of test file ===\n";

?>