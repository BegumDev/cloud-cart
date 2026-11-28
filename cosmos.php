<?php
class CosmosClient {
    private string $endpoint;
    private string $key;
    private string $db = 'cloud-cart-catalog';
    private string $container = 'products';
    public ?string $lastError = null;

    public function __construct() {
        $this->endpoint = rtrim((string)getenv('COSMOS_ENDPOINT'), '/');
        $this->key      = (string)getenv('COSMOS_KEY');
    }

    public function isConfigured(): bool {
        return !empty($this->endpoint) && !empty($this->key);
    }

    private function authHeader(string $verb, string $resourceType, string $resourceId, string $date): string {
        $key = base64_decode($this->key);
        $payload = strtolower($verb) . "\n"
                 . strtolower($resourceType) . "\n"
                 . $resourceId . "\n"
                 . strtolower($date) . "\n\n";
        $sig = base64_encode(hash_hmac('sha256', $payload, $key, true));
        return urlencode("type=master&ver=1.0&sig=$sig");
    }

    private function request(string $verb, string $path, string $resourceType, string $resourceId, ?string $body = null, array $extraHeaders = []): array {
        if (!$this->isConfigured()) return [];

        $date = gmdate('D, d M Y H:i:s T');
        $auth = $this->authHeader($verb, $resourceType, $resourceId, $date);

        $headers = array_merge([
            "Authorization: $auth",
            "x-ms-date: $date",
            "x-ms-version: 2018-12-31",
            
        ], $extraHeaders);

        $ch = curl_init($this->endpoint . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $verb,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 10,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($httpCode >= 400 || $response === false) {
            $this->lastError = "HTTP $httpCode ($curlErr): $response";
            error_log("Cosmos DB Error on $verb $path: " . $this->lastError);
            return ['_error' => $httpCode, '_raw' => $response];
        }

        return json_decode($response, true) ?: [];
    }

    public function getAllProducts(): array {
        $resId = "dbs/{$this->db}/colls/{$this->container}";
        $path  = "/$resId/docs";
        $payload = json_encode(['query' => 'SELECT * FROM c']);

        $res = $this->request('POST', $path, 'docs', $resId, $payload, [
            'Content-Type: application/query+json',
            'x-ms-documentdb-isquery: True',
            'x-ms-documentdb-query-enablecrosspartition: True'
        ]);

        return $res['Documents'] ?? [];
    }

    public function upsertProduct(array $product): array {
        $resId = "dbs/{$this->db}/colls/{$this->container}";
        $path  = "/$resId/docs";
        $pk    = json_encode([$product['category']]);

        return $this->request('POST', $path, 'docs', $resId, json_encode($product), [
            "x-ms-documentdb-partitionkey: $pk",
            "x-ms-documentdb-is-upsert: True", "Content-Type: application/json"
        ]);
    }

    public function deleteProduct(string $id, string $category): bool {
        $resId = "dbs/{$this->db}/colls/{$this->container}/docs/$id";
        $path  = "/$resId";
        $pk    = json_encode([$category]);

        $res = $this->request('DELETE', $path, 'docs', $resId, null, [
            "x-ms-documentdb-partitionkey: $pk"
        ]);

        return !isset($res['_error']);
    }

    public function seedSampleTechProducts(): void {
        if (!$this->isConfigured()) return;
        $existing = $this->getAllProducts();
        if ($this->lastError !== null || count($existing) > 0) return;

        $samples = [
            [
                'id' => 'prod-macbook-pro-16',
                'name' => 'MacBook Pro 16" M4 Max',
                'category' => 'Laptops',
                'price' => 3199.00,
                'stock' => 14,
                'specs' => '16-Core CPU • 40-Core GPU • 48GB Unified RAM • 1TB SSD',
                'image' => 'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?auto=format&fit=crop&w=800&q=80'
            ],
            [
                'id' => 'prod-sony-xm5',
                'name' => 'Sony WH-1000XM5 ANC Headphones',
                'category' => 'Audio',
                'price' => 349.99,
                'stock' => 28,
                'specs' => 'Industry-Leading Noise Cancellation • 30-Hr Battery • LDAC',
                'image' => 'https://images.unsplash.com/photo-1618366712010-f4ae9c647dcb?auto=format&fit=crop&w=800&q=80'
            ],
            [
                'id' => 'prod-dell-ultrawide',
                'name' => 'Alienware 34" QD-OLED Curved Monitor',
                'category' => 'Monitors',
                'price' => 899.00,
                'stock' => 4,
                'specs' => '3440x1440 WQHD • 175Hz • 0.1ms GtG • DisplayHDR TrueBlack',
                'image' => 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=800&q=80'
            ],
            [
                'id' => 'prod-keychron-q1',
                'name' => 'Keychron Q1 Pro Wireless Mechanical Keyboard',
                'category' => 'Accessories',
                'price' => 199.00,
                'stock' => 19,
                'specs' => 'CNC Aluminum Body • Hot-Swappable Banana Switches • QMK/VIA',
                'image' => 'https://images.unsplash.com/photo-1595225476474-87563907a212?auto=format&fit=crop&w=800&q=80'
            ],
            [
                'id' => 'prod-asus-rog-zephyrus',
                'name' => 'ASUS ROG Zephyrus G16 OLED',
                'category' => 'Laptops',
                'price' => 2499.00,
                'stock' => 7,
                'specs' => 'Intel Core Ultra 9 • RTX 4080 • 240Hz OLED Nebula Display',
                'image' => 'https://images.unsplash.com/photo-1603302576837-37561b2e2302?auto=format&fit=crop&w=800&q=80'
            ],
            [
                'id' => 'prod-logitech-mx3s',
                'name' => 'Logitech MX Master 3S Performance Mouse',
                'category' => 'Accessories',
                'price' => 99.99,
                'stock' => 0,
                'specs' => '8K DPI Anywhere Sensor • Quiet Clicks • MagSpeed Scroll Wheel',
                'image' => 'https://images.unsplash.com/photo-1527864550417-7fd91fc51a46?auto=format&fit=crop&w=800&q=80'
            ]
        ];

        foreach ($samples as $item) {
            $this->upsertProduct($item);
        }
    }
}
