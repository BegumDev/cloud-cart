<?php
class CosmosClient {
    private string $endpoint;
    private string $key;
    private string $db = 'cloud-cart-catalog';
    private string $container = 'products';
    public ?string $lastError = null;
    private string $cacheFile;
    private int $cacheTtl = 30;

    public function __construct() {
        $this->endpoint = rtrim((string)getenv('COSMOS_ENDPOINT'), '/');
        $this->key       = (string)getenv('COSMOS_KEY');
        $this->cacheFile = sys_get_temp_dir() . '/cloudcart_products_cache.json';
    }

    private function invalidateCache(): void {
        if (is_file($this->cacheFile)) {
            @unlink($this->cacheFile);
        }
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
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $this->lastError = null;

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
        $this->lastError = null;
        if (is_file($this->cacheFile) && (time() - filemtime($this->cacheFile)) < $this->cacheTtl) {
            $cached = json_decode((string)@file_get_contents($this->cacheFile), true);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $resId = "dbs/{$this->db}/colls/{$this->container}";
        $path  = "/$resId/docs";
        $payload = json_encode(['query' => 'SELECT * FROM c']);

        $res = $this->request('POST', $path, 'docs', $resId, $payload, [
            'Content-Type: application/query+json',
            'x-ms-documentdb-isquery: True',
            'x-ms-documentdb-query-enablecrosspartition: True'
        ]);

        $docs = $res['Documents'] ?? [];
        if ($this->lastError === null && !empty($docs)) {
            @file_put_contents($this->cacheFile, json_encode($docs), LOCK_EX);
        }
        return $docs;
    }

    public function getProductsByCategory(string $category): array {
        $resId   = "dbs/{$this->db}/colls/{$this->container}";
        $payload = json_encode(['query' => 'SELECT * FROM c']);
        $pk      = json_encode([$category]);
        $res = $this->request('POST', "/$resId/docs", 'docs', $resId, $payload, [
            'Content-Type: application/query+json',
            'x-ms-documentdb-isquery: True',
            'x-ms-documentdb-query-enablecrosspartition: False',
            "x-ms-documentdb-partitionkey: $pk"
        ]);
        return $res['Documents'] ?? [];
    }

    public function getProductById(string $id, ?string $category = null): ?array {
        if ($category) {
            $resId = "dbs/{$this->db}/colls/{$this->container}/docs/$id";
            $pk    = json_encode([$category]);
            $res   = $this->request('GET', "/$resId", 'docs', $resId, null, [
                "x-ms-documentdb-partitionkey: $pk"
            ]);
            if (!isset($res['_error']) && !empty($res['id'])) {
                return $res;
            }
        }
        foreach ($this->getAllProducts() as $p) {
            if (($p['id'] ?? '') === $id) {
                return $p;
            }
        }
        return null;
    }

    public function upsertProduct(array $product): array {
        $resId = "dbs/{$this->db}/colls/{$this->container}";
        $path  = "/$resId/docs";
        $pk    = json_encode([$product['category']]);

        $res = $this->request('POST', $path, 'docs', $resId, json_encode($product), [
            "x-ms-documentdb-partitionkey: $pk",
            "x-ms-documentdb-is-upsert: True",
            "Content-Type: application/json"
        ]);
        $this->invalidateCache();
        return $res;
    }

    public function deleteProduct(string $id, string $category): bool {
        $resId = "dbs/{$this->db}/colls/{$this->container}/docs/$id";
        $path  = "/$resId";
        $pk    = json_encode([$category]);

        $res = $this->request('DELETE', $path, 'docs', $resId, null, [
            "x-ms-documentdb-partitionkey: $pk"
        ]);
        $this->invalidateCache();

        return !isset($res['_error']);
    }

    public function seedSampleTechProducts(?array $existing = null): void {
        if (!$this->isConfigured()) return;
        $existing = $existing ?? $this->getAllProducts();
        if ($this->lastError !== null) return;

        // Skip seeding once the expanded 50+ catalogue is already in Cosmos DB
        if (count($existing) >= 50) return;

        $existingIds = array_flip(array_column($existing, 'id'));

        $imgLaptop = [
            'https://images.unsplash.com/photo-1517336714731-489689fd1ca8?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1603302576837-37561b2e2302?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1496181133206-80ce9b88a853?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1525547719571-a2d4ac8945e2?auto=format&fit=crop&w=800&q=80'
        ];
        $imgAudio = [
            'https://images.unsplash.com/photo-1618366712010-f4ae9c647dcb?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1546435770-a3e426bf472b?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1590658268037-6bf12165a8df?auto=format&fit=crop&w=800&q=80'
        ];
        $imgMonitor = [
            'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1585792180666-f7347c490ee2?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1547119957-637f8679db1e?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1593640408182-31c70c8268f5?auto=format&fit=crop&w=800&q=80'
        ];
        $imgAcc = [
            'https://images.unsplash.com/photo-1595225476474-87563907a212?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1527864550417-7fd91fc51a46?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1587829741301-dc798b83add3?auto=format&fit=crop&w=800&q=80',
            'https://images.unsplash.com/photo-1615663245857-ac93bb7c39e7?auto=format&fit=crop&w=800&q=80'
        ];

        $catalogue = [
            // Original 6 + 50 New Flagship UK Tech Products = 56 Total
            ['id' => 'prod-macbook-pro-16', 'name' => 'MacBook Pro 16" M4 Max', 'category' => 'Laptops', 'price' => 3199.00, 'stock' => 14, 'specs' => '16-Core CPU • 40-Core GPU • 48GB Unified RAM • 1TB SSD', 'image' => $imgLaptop[0]],
            ['id' => 'prod-sony-xm5', 'name' => 'Sony WH-1000XM5 ANC Headphones', 'category' => 'Audio', 'price' => 349.99, 'stock' => 28, 'specs' => 'Industry-Leading Noise Cancellation • 30-Hr Battery • LDAC', 'image' => $imgAudio[0]],
            ['id' => 'prod-dell-ultrawide', 'name' => 'Alienware 34" QD-OLED Curved Monitor', 'category' => 'Monitors', 'price' => 899.00, 'stock' => 4, 'specs' => '3440x1440 WQHD • 175Hz • 0.1ms GtG • DisplayHDR TrueBlack', 'image' => $imgMonitor[0]],
            ['id' => 'prod-keychron-q1', 'name' => 'Keychron Q1 Pro Wireless Mechanical Keyboard', 'category' => 'Accessories', 'price' => 199.00, 'stock' => 19, 'specs' => 'CNC Aluminum Body • Hot-Swappable Banana Switches • QMK/VIA', 'image' => $imgAcc[0]],
            ['id' => 'prod-asus-rog-zephyrus', 'name' => 'ASUS ROG Zephyrus G16 OLED', 'category' => 'Laptops', 'price' => 2499.00, 'stock' => 7, 'specs' => 'Intel Core Ultra 9 • RTX 4080 • 240Hz OLED Nebula Display', 'image' => $imgLaptop[1]],
            ['id' => 'prod-logitech-mx3s', 'name' => 'Logitech MX Master 3S Performance Mouse', 'category' => 'Accessories', 'price' => 99.99, 'stock' => 15, 'specs' => '8K DPI Anywhere Sensor • Quiet Clicks • MagSpeed Scroll Wheel', 'image' => $imgAcc[1]],

            // 13 New Laptops
            ['id' => 'prod-macbook-air-15-m3', 'name' => 'MacBook Air 15" M3 Midnight', 'category' => 'Laptops', 'price' => 1499.00, 'stock' => 22, 'specs' => '8-Core CPU • 10-Core GPU • 16GB Unified Memory • 512GB SSD', 'image' => $imgLaptop[0]],
            ['id' => 'prod-dell-xps-14-oled', 'name' => 'Dell XPS 14 9440 OLED Workstation', 'category' => 'Laptops', 'price' => 1899.00, 'stock' => 11, 'specs' => 'Intel Core Ultra 7 155H • RTX 4050 • 32GB LPDDR5x • 3.2K Touch OLED', 'image' => $imgLaptop[2]],
            ['id' => 'prod-lenovo-x1-carbon-g12', 'name' => 'Lenovo ThinkPad X1 Carbon Gen 12', 'category' => 'Laptops', 'price' => 2149.00, 'stock' => 9, 'specs' => 'Intel Core Ultra 7 vPro • 32GB RAM • 1TB Gen4 SSD • 14" 2.8K OLED', 'image' => $imgLaptop[3]],
            ['id' => 'prod-razer-blade-16', 'name' => 'Razer Blade 16 Dual-Mode Mini-LED', 'category' => 'Laptops', 'price' => 3499.00, 'stock' => 5, 'specs' => 'Intel Core i9-14900HX • RTX 4090 16GB • 64GB DDR5 • UHD+ 120Hz', 'image' => $imgLaptop[1]],
            ['id' => 'prod-hp-spectre-x360-14', 'name' => 'HP Spectre x360 14 2-in-1 Convertible', 'category' => 'Laptops', 'price' => 1549.00, 'stock' => 13, 'specs' => 'Intel Core Ultra 7 • 16GB RAM • 1TB SSD • 14" 2.8K 120Hz OLED Touch', 'image' => $imgLaptop[2]],
            ['id' => 'prod-surface-laptop-7', 'name' => 'Microsoft Surface Laptop 7 15" Copilot+', 'category' => 'Laptops', 'price' => 1449.00, 'stock' => 18, 'specs' => 'Snapdragon X Elite 12-Core • 16GB RAM • 512GB SSD • PixelSense Flow', 'image' => $imgLaptop[0]],
            ['id' => 'prod-asus-zenbook-duo', 'name' => 'ASUS Zenbook DUO Dual 14" OLED', 'category' => 'Laptops', 'price' => 1699.00, 'stock' => 8, 'specs' => 'Dual 14" 3K 120Hz OLED Touchscreens • Core Ultra 9 • 32GB RAM • 1TB SSD', 'image' => $imgLaptop[3]],
            ['id' => 'prod-lenovo-legion-pro-7i', 'name' => 'Lenovo Legion Pro 7i Gen 9', 'category' => 'Laptops', 'price' => 2699.00, 'stock' => 6, 'specs' => 'Core i9-14900HX • RTX 4080 12GB • 32GB DDR5-5600 • 16" WQXGA 240Hz', 'image' => $imgLaptop[1]],
            ['id' => 'prod-framework-16-diy', 'name' => 'Framework Laptop 16 Modular Edition', 'category' => 'Laptops', 'price' => 1799.00, 'stock' => 10, 'specs' => 'Ryzen 9 7940HS • Radeon RX 7700S Module • 32GB DDR5 • 165Hz QHD+', 'image' => $imgLaptop[2]],
            ['id' => 'prod-msi-stealth-16-ai', 'name' => 'MSI Stealth 16 AI Studio', 'category' => 'Laptops', 'price' => 2199.00, 'stock' => 7, 'specs' => 'Core Ultra 9 185H • RTX 4070 • 32GB RAM • 2TB NVMe • 16" UHD+ MiniLED', 'image' => $imgLaptop[1]],
            ['id' => 'prod-acer-swift-go-14', 'name' => 'Acer Swift Go 14 OLED Ultrabook', 'category' => 'Laptops', 'price' => 849.00, 'stock' => 25, 'specs' => 'Intel Core Ultra 5 125H • 16GB LPDDR5X • 512GB SSD • 90Hz 2.8K OLED', 'image' => $imgLaptop[0]],
            ['id' => 'prod-lg-gram-17-pro', 'name' => 'LG gram Pro 17 Ultra-Lightweight', 'category' => 'Laptops', 'price' => 1649.00, 'stock' => 12, 'specs' => '1.29kg Chassis • Core Ultra 7 • 32GB RAM • 1TB SSD • 17" WQXGA 144Hz', 'image' => $imgLaptop[3]],
            ['id' => 'prod-samsung-galaxy-book4-ultra', 'name' => 'Samsung Galaxy Book4 Ultra 16"', 'category' => 'Laptops', 'price' => 2399.00, 'stock' => 6, 'specs' => 'Core Ultra 9 • RTX 4070 • 32GB RAM • 1TB SSD • Dynamic AMOLED 2X', 'image' => $imgLaptop[2]],

            // 12 New Audio Products
            ['id' => 'prod-bose-qc-ultra', 'name' => 'Bose QuietComfort Ultra Headphones', 'category' => 'Audio', 'price' => 379.00, 'stock' => 20, 'specs' => 'CustomTune Spatial Audio • World-Class ANC • 24-Hr Battery • Snapdragon Sound', 'image' => $imgAudio[1]],
            ['id' => 'prod-apple-airpods-max-usbc', 'name' => 'Apple AirPods Max (USB-C Midnight)', 'category' => 'Audio', 'price' => 499.00, 'stock' => 15, 'specs' => 'Apple H1 Audio • Personalised Spatial Audio • Adaptive EQ • Machined Aluminium', 'image' => $imgAudio[2]],
            ['id' => 'prod-sennheiser-momentum-4', 'name' => 'Sennheiser MOMENTUM 4 Wireless', 'category' => 'Audio', 'price' => 279.00, 'stock' => 31, 'specs' => '60-Hour Battery Life • 42mm Audiophile Transducers • aptX Adaptive', 'image' => $imgAudio[0]],
            ['id' => 'prod-sonos-ace-anc', 'name' => 'Sonos Ace Lossless Wireless Headphones', 'category' => 'Audio', 'price' => 449.00, 'stock' => 14, 'specs' => 'TV Audio Swap with Sonos Arc • Dolby Atmos Head Tracking • 30-Hr Battery', 'image' => $imgAudio[1]],
            ['id' => 'prod-bw-px8-flagship', 'name' => 'Bowers & Wilkins Px8 Flagship ANC', 'category' => 'Audio', 'price' => 549.00, 'stock' => 8, 'specs' => '40mm Carbon Cone Drivers • Nappa Leather & Cast Aluminium • 24-Bit DSP', 'image' => $imgAudio[2]],
            ['id' => 'prod-sony-wf1000xm5-buds', 'name' => 'Sony WF-1000XM5 True Wireless Earbuds', 'category' => 'Audio', 'price' => 219.00, 'stock' => 36, 'specs' => 'Dynamic Driver X • Integrated Processor V2 • IPX4 • Qi Wireless Charging', 'image' => $imgAudio[3]],
            ['id' => 'prod-shure-sm7db-mic', 'name' => 'Shure SM7dB Vocal Dynamic Microphone', 'category' => 'Audio', 'price' => 459.00, 'stock' => 12, 'specs' => 'Built-In +28dB Active Preamp • Cardioid Broadcast Capsule • XLR Output', 'image' => $imgAudio[2]],
            ['id' => 'prod-focusrite-scarlett-4i4', 'name' => 'Focusrite Scarlett 4i4 4th Gen Interface', 'category' => 'Audio', 'price' => 249.00, 'stock' => 17, 'specs' => '24-Bit/192kHz Converters • Ultra-Low-Noise Mic Preamps • Air Mode & Auto Gain', 'image' => $imgAudio[1]],
            ['id' => 'prod-kef-lsx-ii-lt', 'name' => 'KEF LSX II LT Wireless HiFi Speakers', 'category' => 'Audio', 'price' => 899.00, 'stock' => 6, 'specs' => '11th Gen Uni-Q Driver Array • 200W System Power • HDMI ARC & USB-C', 'image' => $imgAudio[0]],
            ['id' => 'prod-elgato-wave-dx', 'name' => 'Elgato Wave DX Studio Dynamic Mic', 'category' => 'Audio', 'price' => 99.99, 'stock' => 29, 'specs' => 'Precision Cardioid Capsule • Hardened Steel Chassis • Mono Swivel Mount', 'image' => $imgAudio[3]],
            ['id' => 'prod-beyerdynamic-dt900-prox', 'name' => 'Beyerdynamic DT 900 PRO X Studio Open-Back', 'category' => 'Audio', 'price' => 229.00, 'stock' => 16, 'specs' => 'STELLAR.45 48-Ohm Drivers • Handcrafted in Germany • Replaceable Velour Pads', 'image' => $imgAudio[2]],
            ['id' => 'prod-audioengine-a2-plus', 'name' => 'Audioengine A2+ Wireless Desktop Monitors', 'category' => 'Audio', 'price' => 269.00, 'stock' => 19, 'specs' => '60W Peak Class AB Amp • Aramid Fiber Woofers • Built-in 24-Bit DAC & aptX', 'image' => $imgAudio[1]],

            // 12 New Monitors
            ['id' => 'prod-lg-ultragear-32gs95ue', 'name' => 'LG UltraGear 32" 4K 240Hz OLED Dual-Mode', 'category' => 'Monitors', 'price' => 1199.00, 'stock' => 7, 'specs' => '4K 240Hz / FHD 480Hz Switchable • 0.03ms GtG • Pixel Sound • HDMI 2.1', 'image' => $imgMonitor[1]],
            ['id' => 'prod-asus-pg32ucdm', 'name' => 'ASUS ROG Swift OLED PG32UCDM 32"', 'category' => 'Monitors', 'price' => 1249.00, 'stock' => 5, 'specs' => '3840x2160 QD-OLED • 240Hz • 90W USB-C PD • Custom Heatsink & KVM', 'image' => $imgMonitor[0]],
            ['id' => 'prod-dell-u2723qe-4k', 'name' => 'Dell UltraSharp 27" 4K IPS Black U2723QE', 'category' => 'Monitors', 'price' => 549.00, 'stock' => 21, 'specs' => '2000:1 Contrast IPS Black • 98% DCI-P3 • 90W USB-C Hub & RJ45 Ethernet', 'image' => $imgMonitor[2]],
            ['id' => 'prod-samsung-odyssey-g9-oled', 'name' => 'Samsung Odyssey OLED G9 49" Super-Ultrawide', 'category' => 'Monitors', 'price' => 1399.00, 'stock' => 4, 'specs' => '5120x1440 Dual QHD • 1800R Curve • 240Hz • 0.03ms • Neo Quantum Processor', 'image' => $imgMonitor[3]],
            ['id' => 'prod-apple-studio-display', 'name' => 'Apple Studio Display 27" 5K Retina', 'category' => 'Monitors', 'price' => 1499.00, 'stock' => 9, 'specs' => '5120x2880 5K • 600 Nits • P3 Wide Colour • 12MP Center Stage Camera', 'image' => $imgMonitor[2]],
            ['id' => 'prod-benq-pd3225u-mac', 'name' => 'BenQ PD3225U 32" 4K Thunderbolt 3 Designer', 'category' => 'Monitors', 'price' => 949.00, 'stock' => 11, 'specs' => 'Factory Calibrated Delta E ≤ 2 • 98% P3 • Dual Thunderbolt 3 Daisy-Chain', 'image' => $imgMonitor[1]],
            ['id' => 'prod-msi-mpg-271qrx-oled', 'name' => 'MSI MPG 271QRX 27" 360Hz QD-OLED', 'category' => 'Monitors', 'price' => 799.00, 'stock' => 10, 'specs' => '2560x1440 WQHD • 360Hz • 0.03ms • Graphene Film Cooling • 90W USB-C', 'image' => $imgMonitor[0]],
            ['id' => 'prod-gigabyte-m28u-4k', 'name' => 'Gigabyte M28U 28" 4K 144Hz IPS Gaming', 'category' => 'Monitors', 'price' => 429.00, 'stock' => 18, 'specs' => '3840x2160 SuperSpeed IPS • 144Hz • 1ms MPRT • Built-In KVM Switch', 'image' => $imgMonitor[3]],
            ['id' => 'prod-asus-proart-pa279crv', 'name' => 'ASUS ProArt Display PA279CRV 27" 4K', 'category' => 'Monitors', 'price' => 449.00, 'stock' => 16, 'specs' => 'Calman Verified • 99% DCI-P3 & 99% Adobe RGB • 96W USB-C Power Delivery', 'image' => $imgMonitor[2]],
            ['id' => 'prod-lg-dualup-28mq780', 'name' => 'LG DualUp 28" 16:18 SDQHD Ergo Monitor', 'category' => 'Monitors', 'price' => 579.00, 'stock' => 8, 'specs' => '2560x2880 Vertical Productivity Display • Ergo C-Clamp Arm • 90W USB-C', 'image' => $imgMonitor[1]],
            ['id' => 'prod-corsair-xeneon-flex', 'name' => 'Corsair XENEON FLEX 45" Bendable OLED', 'category' => 'Monitors', 'price' => 1599.00, 'stock' => 3, 'specs' => 'Flat-to-800R Adjustable Curve • 3440x1440 • 240Hz • 0.03ms GtG', 'image' => $imgMonitor[3]],
            ['id' => 'prod-aoc-agon-pro-ag276qzd', 'name' => 'AOC AGON PRO 27" 240Hz OLED', 'category' => 'Monitors', 'price' => 649.00, 'stock' => 14, 'specs' => '2560x1440 QHD OLED • 240Hz • G-SYNC Compatible • Light FX RGB', 'image' => $imgMonitor[0]],

            // 13 New Accessories
            ['id' => 'prod-caldigit-ts4-dock', 'name' => 'CalDigit TS4 Thunderbolt 4 Dock (18 Ports)', 'category' => 'Accessories', 'price' => 369.00, 'stock' => 14, 'specs' => '98W Host Charging • 2.5GbE Ethernet • DisplayPort 1.4 • UHS-II SD/microSD', 'image' => $imgAcc[2]],
            ['id' => 'prod-wooting-60he-plus', 'name' => 'Wooting 60HE+ Analog Hall-Effect Keyboard', 'category' => 'Accessories', 'price' => 189.00, 'stock' => 12, 'specs' => 'Lekker Linear60 Magnetic Switches • 0.1mm Rapid Trigger • Screw-In Stabilizers', 'image' => $imgAcc[0]],
            ['id' => 'prod-logitech-gpro-superlight2', 'name' => 'Logitech G PRO X SUPERLIGHT 2 DEX', 'category' => 'Accessories', 'price' => 149.00, 'stock' => 24, 'specs' => '60g Ultralight • HERO 2 44K DPI Sensor • 8000Hz LIGHTSPEED Polling', 'image' => $imgAcc[1]],
            ['id' => 'prod-elgato-streamdeck-mk2', 'name' => 'Elgato Stream Deck MK.2 Studio Controller', 'category' => 'Accessories', 'price' => 139.00, 'stock' => 27, 'specs' => '15 Customisable LCD Keys • Detachable USB-C • Interchangeable Faceplate', 'image' => $imgAcc[3]],
            ['id' => 'prod-samsung-t9-2tb-ssd', 'name' => 'Samsung T9 2TB Portable NVMe SSD', 'category' => 'Accessories', 'price' => 189.00, 'stock' => 33, 'specs' => '2,000MB/s USB 3.2 Gen 2x2 • 3-Metre Drop Resistance • AES 256-Bit Encryption', 'image' => $imgAcc[2]],
            ['id' => 'prod-nuphy-air75-v2', 'name' => 'NuPhy Air75 V2 Low-Profile Mechanical', 'category' => 'Accessories', 'price' => 129.00, 'stock' => 21, 'specs' => '75% Ultra-Slim Aluminium • QMK/VIA • 1000Hz 2.4GHz Wireless • Moss Switches', 'image' => $imgAcc[0]],
            ['id' => 'prod-razer-viper-v3-pro', 'name' => 'Razer Viper V3 Pro Wireless Esports Mouse', 'category' => 'Accessories', 'price' => 159.00, 'stock' => 18, 'specs' => '54g Featherweight • Focus Pro 35K Optical Sensor Gen-2 • HyperPolling Dongle', 'image' => $imgAcc[1]],
            ['id' => 'prod-insta360-link-2', 'name' => 'Insta360 Link 2 4K AI Gimbal Webcam', 'category' => 'Accessories', 'price' => 199.00, 'stock' => 15, 'specs' => '1/2" Sensor • 2-Axis AI Auto-Tracking Gimbal • Phase Detection Auto Focus', 'image' => $imgAcc[3]],
            ['id' => 'prod-anker-prime-27650', 'name' => 'Anker Prime 27,650mAh 250W Power Bank', 'category' => 'Accessories', 'price' => 159.00, 'stock' => 22, 'specs' => '99.54Wh Airline-Safe • Dual 140W USB-C PD 3.1 • Smart OLED Telemetry Display', 'image' => $imgAcc[2]],
            ['id' => 'prod-ubiq-unifi-express', 'name' => 'Ubiquiti UniFi Express WiFi 6 Cloud Gateway', 'category' => 'Accessories', 'price' => 139.00, 'stock' => 16, 'specs' => 'Compact Cloud Gateway + WiFi 6 AP • Built-In UniFi Network Controller', 'image' => $imgAcc[3]],
            ['id' => 'prod-sandisk-extreme-pro-4tb', 'name' => 'SanDisk Extreme PRO 4TB Portable SSD', 'category' => 'Accessories', 'price' => 319.00, 'stock' => 9, 'specs' => '2,000MB/s Read/Write • Forged Aluminium Chassis • IP65 Water & Dust Resistant', 'image' => $imgAcc[2]],
            ['id' => 'prod-logitech-mx-brio-4k', 'name' => 'Logitech MX Brio 705 Ultra HD 4K Webcam', 'category' => 'Accessories', 'price' => 189.00, 'stock' => 20, 'specs' => 'Sony STARVIS 4K Sensor • Dual Beamforming Mics • Show Mode Tilt & Privacy Shutter', 'image' => $imgAcc[3]],
            ['id' => 'prod-ergotron-lx-monitor-arm', 'name' => 'Ergotron LX Single Monitor Desk Arm (Matte Black)', 'category' => 'Accessories', 'price' => 169.00, 'stock' => 13, 'specs' => 'Supports up to 34" / 11.3kg • Constant Force Lift Tech • 10-Year Warranty', 'image' => $imgAcc[1]],
        ];

        foreach ($catalogue as $item) {
            if (!isset($existingIds[$item['id']])) {
                $this->upsertProduct($item);
            }
        }
    }
}
