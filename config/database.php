<?php
// config/database.php

define('DB_DIR', dirname(__DIR__) . '/database');
define('DB_FILE', DB_DIR . '/cozy_cardigan.db');

// Ensure database directory exists
if (!is_dir(DB_DIR)) {
    mkdir(DB_DIR, 0777, true);
}

try {
    $db = new PDO("sqlite:" . DB_FILE);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    // Enable Foreign Keys in SQLite
    $db->exec("PRAGMA foreign_keys = ON;");
    
    // Create tables if they do not exist
    
    // 1. Users
    $db->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT UNIQUE NOT NULL,
        password TEXT NOT NULL,
        name TEXT NOT NULL,
        role TEXT CHECK(role IN ('admin', 'cashier')) NOT NULL,
        status INTEGER DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    
    // 2. Categories
    $db->exec("CREATE TABLE IF NOT EXISTS categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT UNIQUE NOT NULL,
        status INTEGER DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    
    // 3. Products
    $db->exec("CREATE TABLE IF NOT EXISTS products (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        category_id INTEGER,
        name TEXT NOT NULL,
        cost REAL DEFAULT 0.0,
        price REAL NOT NULL,
        stock INTEGER DEFAULT 0,
        track_stock INTEGER DEFAULT 0,
        sugar_pct INTEGER DEFAULT 0,
        size TEXT DEFAULT '',
        status INTEGER DEFAULT 1,
        image_url TEXT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
    )");
    
    // 4. Shifts
    $db->exec("CREATE TABLE IF NOT EXISTS shifts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        start_time DATETIME DEFAULT CURRENT_TIMESTAMP,
        end_time DATETIME NULL,
        starting_cash REAL DEFAULT 0.0,
        ending_cash REAL NULL,
        actual_cash REAL NULL,
        status TEXT CHECK(status IN ('open', 'closed')) DEFAULT 'open',
        notes TEXT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");
    
    // 5. Orders
    $db->exec("CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        shift_id INTEGER,
        user_id INTEGER,
        order_number TEXT UNIQUE NOT NULL,
        total_amount REAL NOT NULL,
        discount_amount REAL DEFAULT 0.0,
        tax_amount REAL DEFAULT 0.0,
        grand_total REAL NOT NULL,
        payment_method TEXT CHECK(payment_method IN ('cash', 'card', 'qr')) NOT NULL,
        status TEXT CHECK(status IN ('completed', 'refunded')) DEFAULT 'completed',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (shift_id) REFERENCES shifts(id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");
    
    // 6. Order Items
    $db->exec("CREATE TABLE IF NOT EXISTS order_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id INTEGER,
        product_id INTEGER,
        product_name TEXT NOT NULL,
        price REAL NOT NULL,
        cost REAL NOT NULL,
        quantity INTEGER NOT NULL,
        subtotal REAL NOT NULL,
        sugar_pct INTEGER DEFAULT 0,
        size TEXT DEFAULT '',
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
    )");
    
    // 7. Inventory Logs
    $db->exec("CREATE TABLE IF NOT EXISTS inventory_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        product_id INTEGER,
        change_qty INTEGER NOT NULL,
        type TEXT CHECK(type IN ('stock_in', 'sale', 'adjustment', 'refund')) NOT NULL,
        notes TEXT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
    )");
    
    // 8. Settings
    $db->exec("CREATE TABLE IF NOT EXISTS settings (
        key TEXT UNIQUE NOT NULL,
        value TEXT NOT NULL
    )");
    
    // Add sugar_pct and size columns if missing (for existing databases)
    $columns = $db->query("PRAGMA table_info(products)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('sugar_pct', $columns)) {
        $db->exec("ALTER TABLE products ADD COLUMN sugar_pct INTEGER DEFAULT 0");
    }
    if (!in_array('size', $columns)) {
        $db->exec("ALTER TABLE products ADD COLUMN size TEXT DEFAULT ''");
    }
    
    // Add sugar_pct and size to order_items if missing
    $oiColumns = $db->query("PRAGMA table_info(order_items)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('sugar_pct', $oiColumns)) {
        $db->exec("ALTER TABLE order_items ADD COLUMN sugar_pct INTEGER DEFAULT 0");
    }
    if (!in_array('size', $oiColumns)) {
        $db->exec("ALTER TABLE order_items ADD COLUMN size TEXT DEFAULT ''");
    }
    
    // Seed default admin if no users exist
    $userCount = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($userCount == 0) {
        $stmt = $db->prepare("INSERT INTO users (username, password, name, role, status) VALUES (?, ?, ?, ?, ?)");
        // Password is 'admin123'
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt->execute(['admin', $hash, 'Administrator', 'admin', 1]);
        $stmt->execute(['cashier', password_hash('cashier123', PASSWORD_DEFAULT), 'Default Cashier', 'cashier', 1]);
    }
    
    // Seed default settings if empty
    $settingsCount = $db->query("SELECT COUNT(*) FROM settings")->fetchColumn();
    if ($settingsCount == 0) {
        $settings = [
            'store_name' => 'The Sal Cafe',
            'store_address' => '123 Coffee Avenue, Espresso District',
            'store_phone' => '+1 (555) 019-2834',
            'currency_symbol' => '$',
            'tax_rate' => '10', // percentage
            'control_inventory' => '1', // 1 = enabled, 0 = disabled
            'receipt_footer' => 'Thank you for your visit! Follow us @TheSalCafe',
            // Receipt customization
            'enable_receipt_printing' => '1',
            'receipt_paper_size' => '80',
            'receipt_header' => '',
            'receipt_show_header' => '1',
            'receipt_show_store_info' => '1',
            'receipt_show_footer' => '1',
            'receipt_show_thank_you' => '1',
            'receipt_custom_thank_you' => 'Thank you!',
            'receipt_show_payment_method' => '1',
            'receipt_show_tax_summary' => '1',
            'receipt_show_order_number' => '1',
            'receipt_show_date' => '1',
            'receipt_show_cashier' => '1'
        ];
        
        $stmt = $db->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)");
        foreach ($settings as $key => $val) {
            $stmt->execute([$key, $val]);
        }
    }
    
    // Seed default categories if empty
    $catCount = $db->query("SELECT COUNT(*) FROM categories")->fetchColumn();
    if ($catCount == 0) {
        $categories = ['Espresso Drinks', 'Teas & Matcha', 'Pastries & Sweets', 'All Day Breakfast'];
        $stmt = $db->prepare("INSERT OR IGNORE INTO categories (name) VALUES (?)");
        foreach ($categories as $cat) {
            $stmt->execute([$cat]);
        }
        
        // Seed some default products
        $espressoId = $db->query("SELECT id FROM categories WHERE name = 'Espresso Drinks'")->fetchColumn();
        if ($espressoId) {
            $products = [
                ['Cappuccino', 1.20, 3.50, 100, 0, ''],
                ['Café Latte', 1.30, 3.75, 100, 0, ''],
                ['Americano', 0.80, 3.00, 150, 0, ''],
                ['Espresso Macchiato', 0.90, 3.25, 80, 0, '']
            ];
            
            $stmtProd = $db->prepare("INSERT INTO products (category_id, name, cost, price, stock, track_stock, status, image_url) VALUES (?, ?, ?, ?, ?, ?, 1, ?)");
            foreach ($products as $p) {
                $stmtProd->execute([$espressoId, $p[0], $p[1], $p[2], $p[3], $p[4], $p[5]]);
            }
        }
    }
    
} catch (PDOException $e) {
    die("Database Connection failed: " . $e->getMessage());
}
?>
