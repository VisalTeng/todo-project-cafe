<?php
// api/pos_api.php

header('Content-Type: application/json');
require_once dirname(__DIR__) . '/config/database.php';

session_start();

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Please log in.']);
    exit;
}

$userId = $_SESSION['user_id'];
$action = $_GET['action'] ?? '';

// Helper to send json error
function sendError($message, $extra = []) {
    echo json_encode(array_merge(['success' => false, 'message' => $message], $extra));
    exit;
}

// Helper to send json success
function sendSuccess($data = []) {
    echo json_encode(array_merge(['success' => true], $data));
    exit;
}

switch ($action) {
    case 'get_products':
        try {
            // Get categories
            $categories = $db->query("SELECT * FROM categories WHERE status = 1 ORDER BY name ASC")->fetchAll();
            
            // Get active products
            $products = $db->query("
                SELECT p.*, c.name as category_name 
                FROM products p
                INNER JOIN categories c ON p.category_id = c.id
                WHERE p.status = 1 
                ORDER BY p.name ASC
            ")->fetchAll();
            
            // Get settings (tax, currency)
            $rows = $db->query("SELECT * FROM settings")->fetchAll();
            $settings = [];
            foreach ($rows as $row) {
                $settings[$row['key']] = $row['value'];
            }
            
            sendSuccess([
                'categories' => $categories,
                'products' => $products,
                'settings' => [
                    'tax_rate' => floatval($settings['tax_rate'] ?? 10),
                    'currency' => $settings['currency_symbol'] ?? '$',
                    'store_name' => $settings['store_name'] ?? 'The Sal Cafe',
                    'store_address' => $settings['store_address'] ?? '',
                    'store_phone' => $settings['store_phone'] ?? '',
                    'receipt_footer' => $settings['receipt_footer'] ?? '',
                    'enable_receipt_printing' => $settings['enable_receipt_printing'] ?? '1',
                    'receipt_paper_size' => $settings['receipt_paper_size'] ?? '80',
                    'receipt_header' => $settings['receipt_header'] ?? '',
                    'receipt_show_header' => $settings['receipt_show_header'] ?? '1',
                    'receipt_show_store_info' => $settings['receipt_show_store_info'] ?? '1',
                    'receipt_show_footer' => $settings['receipt_show_footer'] ?? '1',
                    'receipt_show_thank_you' => $settings['receipt_show_thank_you'] ?? '1',
                    'receipt_custom_thank_you' => $settings['receipt_custom_thank_you'] ?? 'Thank you!',
                    'receipt_show_payment_method' => $settings['receipt_show_payment_method'] ?? '1',
                    'receipt_show_tax_summary' => $settings['receipt_show_tax_summary'] ?? '1',
                    'receipt_show_order_number' => $settings['receipt_show_order_number'] ?? '1',
                    'receipt_show_date' => $settings['receipt_show_date'] ?? '1',
                    'receipt_show_cashier' => $settings['receipt_show_cashier'] ?? '1'
                ]
            ]);
        } catch (PDOException $e) {
            sendError('Failed to fetch data: ' . $e->getMessage());
        }
        break;

    case 'check_shift':
        try {
            $today = date('Y-m-d');
            
            $db->prepare("UPDATE shifts SET status = 'closed', end_time = CURRENT_TIMESTAMP WHERE status = 'open' AND date(start_time) < ?")->execute([$today]);
            
            $stmt = $db->prepare("SELECT * FROM shifts WHERE user_id = ? AND status = 'open' LIMIT 1");
            $stmt->execute([$userId]);
            $shift = $stmt->fetch();
            
            if ($shift) {
                sendSuccess(['has_open_shift' => true, 'shift' => $shift]);
            } else {
                sendSuccess(['has_open_shift' => false]);
            }
        } catch (PDOException $e) {
            sendError('Database error: ' . $e->getMessage());
        }
        break;
        
    case 'open_shift':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            sendError('Invalid request method.');
        }
        
        $startingCash = floatval($_POST['starting_cash'] ?? 0.0);
        $notes = trim($_POST['notes'] ?? '');
        
        try {
            $today = date('Y-m-d');
            $db->prepare("UPDATE shifts SET status = 'closed', end_time = CURRENT_TIMESTAMP WHERE status = 'open' AND date(start_time) < ?")->execute([$today]);
            
            $stmt = $db->prepare("SELECT COUNT(*) FROM shifts WHERE user_id = ? AND status = 'open'");
            $stmt->execute([$userId]);
            if ($stmt->fetchColumn() > 0) {
                sendError('You already have an open shift.');
            }
            
            $stmtInsert = $db->prepare("INSERT INTO shifts (user_id, starting_cash, status, notes) VALUES (?, ?, 'open', ?)");
            $stmtInsert->execute([$userId, $startingCash, $notes]);
            $shiftId = $db->lastInsertId();
            
            sendSuccess([
                'message' => 'Shift opened successfully.', 
                'shift_id' => $shiftId,
                'starting_cash' => $startingCash
            ]);
        } catch (PDOException $e) {
            sendError('Failed to open shift: ' . $e->getMessage());
        }
        break;

    case 'close_shift':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            sendError('Invalid request method.');
        }
        
        $actualCash = floatval($_POST['actual_cash'] ?? 0.0);
        $notes = trim($_POST['notes'] ?? '');
        
        try {
            // Find active shift
            $stmt = $db->prepare("SELECT * FROM shifts WHERE user_id = ? AND status = 'open' LIMIT 1");
            $stmt->execute([$userId]);
            $shift = $stmt->fetch();
            
            if (!$shift) {
                sendError('No active open shift found to close.');
            }
            
            $shiftId = $shift['id'];
            
            // Calculate total cash sales in this shift
            $stmtSales = $db->prepare("
                SELECT SUM(grand_total) 
                FROM orders 
                WHERE shift_id = ? AND payment_method = 'cash' AND status = 'completed'
            ");
            $stmtSales->execute([$shiftId]);
            $cashSales = floatval($stmtSales->fetchColumn() ?: 0.0);
            
            // Calculate non-cash sales (card and QR)
            $stmtOtherSales = $db->prepare("
                SELECT payment_method, COUNT(id) as cnt, SUM(grand_total) as total
                FROM orders
                WHERE shift_id = ? AND payment_method != 'cash' AND status = 'completed'
                GROUP BY payment_method
            ");
            $stmtOtherSales->execute([$shiftId]);
            $otherSales = $stmtOtherSales->fetchAll();
            
            $expectedCash = $shift['starting_cash'] + $cashSales;
            $discrepancy = $actualCash - $expectedCash;
            
            // Update shift record
            $stmtUpdate = $db->prepare("
                UPDATE shifts 
                SET end_time = CURRENT_TIMESTAMP, 
                    ending_cash = ?, 
                    actual_cash = ?, 
                    status = 'closed', 
                    notes = ? 
                WHERE id = ?
            ");
            $stmtUpdate->execute([$expectedCash, $actualCash, $notes, $shiftId]);
            
            // Get user's details
            $stmtUser = $db->prepare("SELECT name FROM users WHERE id = ?");
            $stmtUser->execute([$userId]);
            $cashierName = $stmtUser->fetchColumn();
            
            // Format 80mm Shift Summary text
            $reportText = generateShiftReportText($shift, $cashierName, $cashSales, $otherSales, $expectedCash, $actualCash, $discrepancy, $notes);
            
            sendSuccess([
                'message' => 'Shift closed successfully.',
                'report_text' => $reportText
            ]);
        } catch (PDOException $e) {
            sendError('Failed to close shift: ' . $e->getMessage());
        }
        break;

    case 'checkout':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            sendError('Invalid request method.');
        }
        
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            sendError('Invalid payload data.');
        }
        
        $cart = $input['cart'] ?? [];
        $discountAmount = floatval($input['discount_amount'] ?? 0.0);
        $taxAmount = floatval($input['tax_amount'] ?? 0.0);
        $totalAmount = floatval($input['total_amount'] ?? 0.0); // before discount & tax
        $grandTotal = floatval($input['grand_total'] ?? 0.0);
        $paymentMethod = $input['payment_method'] ?? 'cash';
        
        if (empty($cart)) {
            sendError('Cart is empty.');
        }
        
        try {
            $db->beginTransaction();
            
            // 1. Verify active shift
            $stmtShift = $db->prepare("SELECT id FROM shifts WHERE user_id = ? AND status = 'open' LIMIT 1");
            $stmtShift->execute([$userId]);
            $shift = $stmtShift->fetch();
            if (!$shift) {
                throw new Exception('Sales register is closed. Please open a shift first.');
            }
            $shiftId = $shift['id'];
            
            // 2. Check global inventory control setting
            $stmtInvCtrl = $db->prepare("SELECT value FROM settings WHERE key = 'control_inventory' LIMIT 1");
            $stmtInvCtrl->execute();
            $inventoryEnabled = ($stmtInvCtrl->fetchColumn() === '1');

            // 3. Validate inventory stock first (only if enabled)
            if ($inventoryEnabled) {
                foreach ($cart as $item) {
                    $pid = intval($item['id']);
                    $qty = intval($item['qty']);
                    
                    $stmtCheck = $db->prepare("SELECT name, stock, track_stock FROM products WHERE id = ?");
                    $stmtCheck->execute([$pid]);
                    $prod = $stmtCheck->fetch();
                    
                    if (!$prod) {
                        throw new Exception("Product ID #{$pid} not found in database.");
                    }
                    
                    if ($prod['track_stock'] == 1 && $prod['stock'] < $qty) {
                        throw new Exception("Insufficient stock for '{$prod['name']}'. Only {$prod['stock']} remaining.");
                    }
                }
            }
            
            // 3. Generate sequential order number CC-yymmdd-xxxx
            $todayStart = date('Y-m-d') . ' 00:00:00';
            $stmtCount = $db->prepare("SELECT COUNT(*) FROM orders WHERE created_at >= ?");
            $stmtCount->execute([$todayStart]);
            $count = intval($stmtCount->fetchColumn()) + 1;
            $orderNumber = 'CC-' . date('ymd') . '-' . sprintf('%04d', $count);
            
            // 4. Create Order
            $stmtOrder = $db->prepare("
                INSERT INTO orders (shift_id, user_id, order_number, total_amount, discount_amount, tax_amount, grand_total, payment_method) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtOrder->execute([$shiftId, $userId, $orderNumber, $totalAmount, $discountAmount, $taxAmount, $grandTotal, $paymentMethod]);
            $orderId = $db->lastInsertId();
            
            // 5. Insert Items and update inventory
            $stmtItem = $db->prepare("
                INSERT INTO order_items (order_id, product_id, product_name, price, cost, quantity, subtotal, sugar_pct, size)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtDeduct = $db->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
            $stmtLog = $db->prepare("INSERT INTO inventory_logs (product_id, change_qty, type, notes) VALUES (?, ?, 'sale', ?)");
            
            foreach ($cart as $item) {
                $pid = intval($item['id']);
                $qty = intval($item['qty']);
                
                // Get product costs
                $stmtProdDetails = $db->prepare("SELECT cost, price, name, track_stock FROM products WHERE id = ?");
                $stmtProdDetails->execute([$pid]);
                $pInfo = $stmtProdDetails->fetch();
                
                $itemSubtotal = $pInfo['price'] * $qty;
                $itemSugar = intval($item['sugar'] ?? 0);
                $itemSize = trim($item['size'] ?? '');
                $stmtItem->execute([$orderId, $pid, $pInfo['name'], $pInfo['price'], $pInfo['cost'], $qty, $itemSubtotal, $itemSugar, $itemSize]);
                
                if ($inventoryEnabled && $pInfo['track_stock'] == 1) {
                    // Deduct stock
                    $stmtDeduct->execute([$qty, $pid]);
                    // Log movement
                    $stmtLog->execute([$pid, -$qty, "Sale Invoice #{$orderNumber}"]);
                }
            }
            
            $db->commit();
            
            // Fetch layout details for printing receipt
            $stmtSettings = $db->query("SELECT * FROM settings");
            $settings = [];
            foreach ($stmtSettings->fetchAll() as $row) {
                $settings[$row['key']] = $row['value'];
            }
            
            $stmtUser = $db->prepare("SELECT name FROM users WHERE id = ?");
            $stmtUser->execute([$userId]);
            $cashierName = $stmtUser->fetchColumn();
            
            // Build receipt text representation
            $receiptText = generateReceiptText($orderNumber, $cashierName, $cart, $totalAmount, $discountAmount, $taxAmount, $grandTotal, $paymentMethod, $settings);
            
            sendSuccess([
                'order_id' => $orderId,
                'order_number' => $orderNumber,
                'receipt_text' => $receiptText
            ]);
            
        } catch (Exception $e) {
            $db->rollBack();
            sendError($e->getMessage());
        }
        break;

    case 'get_shift_sales':
        try {
            $selectedDate = $_GET['date'] ?? '';
            
            if ($selectedDate) {
                // Find shifts that overlap with the selected date
                $dateStart = $selectedDate . ' 00:00:00';
                $dateEnd = $selectedDate . ' 23:59:59';
                
                $stmtShifts = $db->prepare("SELECT * FROM shifts WHERE user_id = ? AND start_time <= ? AND (end_time >= ? OR end_time IS NULL) ORDER BY start_time ASC");
                $stmtShifts->execute([$userId, $dateEnd, $dateStart]);
                $shifts = $stmtShifts->fetchAll();
                
                if (empty($shifts)) {
                    sendError('No shifts found for the selected date.');
                }
                
                // Collect all shift IDs
                $shiftIds = array_column($shifts, 'id');
                $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
                
                // Aggregate orders for the selected date across these shifts
                $params = array_merge($shiftIds, [$dateStart, $dateEnd]);
                
                $stmtCash = $db->prepare("SELECT SUM(grand_total) FROM orders WHERE shift_id IN ($placeholders) AND payment_method = 'cash' AND status = 'completed' AND created_at BETWEEN ? AND ?");
                $stmtCash->execute($params);
                $cashSales = floatval($stmtCash->fetchColumn() ?: 0.0);
                
                $stmtCard = $db->prepare("SELECT SUM(grand_total) FROM orders WHERE shift_id IN ($placeholders) AND payment_method = 'card' AND status = 'completed' AND created_at BETWEEN ? AND ?");
                $stmtCard->execute($params);
                $cardSales = floatval($stmtCard->fetchColumn() ?: 0.0);
                
                $stmtQr = $db->prepare("SELECT SUM(grand_total) FROM orders WHERE shift_id IN ($placeholders) AND payment_method = 'qr' AND status = 'completed' AND created_at BETWEEN ? AND ?");
                $stmtQr->execute($params);
                $qrSales = floatval($stmtQr->fetchColumn() ?: 0.0);
                
                $stmtTotals = $db->prepare("SELECT COUNT(id) as cnt, SUM(discount_amount) as disc, SUM(tax_amount) as tax, SUM(grand_total) as grand FROM orders WHERE shift_id IN ($placeholders) AND status = 'completed' AND created_at BETWEEN ? AND ?");
                $stmtTotals->execute($params);
                $totals = $stmtTotals->fetch();
                
                // Sum starting cash from all shifts that day
                $totalStartingCash = 0;
                foreach ($shifts as $s) {
                    $totalStartingCash += floatval($s['starting_cash']);
                }
                
                sendSuccess([
                    'shift_id' => $shiftIds[0],
                    'starting_cash' => $totalStartingCash,
                    'cash_sales' => $cashSales,
                    'card_sales' => $cardSales,
                    'qr_sales' => $qrSales,
                    'total_orders' => intval($totals['cnt'] ?: 0),
                    'total_discounts' => floatval($totals['disc'] ?: 0.0),
                    'total_tax' => floatval($totals['tax'] ?: 0.0),
                    'total_grand' => floatval($totals['grand'] ?: 0.0),
                    'expected_cash' => floatval($totalStartingCash + $cashSales)
                ]);
            } else {
                // Default: current open shift
                $stmt = $db->prepare("SELECT * FROM shifts WHERE user_id = ? AND status = 'open' LIMIT 1");
                $stmt->execute([$userId]);
                $shift = $stmt->fetch();
                
                if (!$shift) {
                    sendError('No active open shift found.');
                }
                
                $shiftId = $shift['id'];
                
                $stmtCash = $db->prepare("SELECT SUM(grand_total) FROM orders WHERE shift_id = ? AND payment_method = 'cash' AND status = 'completed'");
                $stmtCash->execute([$shiftId]);
                $cashSales = floatval($stmtCash->fetchColumn() ?: 0.0);
                
                $stmtCard = $db->prepare("SELECT SUM(grand_total) FROM orders WHERE shift_id = ? AND payment_method = 'card' AND status = 'completed'");
                $stmtCard->execute([$shiftId]);
                $cardSales = floatval($stmtCard->fetchColumn() ?: 0.0);
                
                $stmtQr = $db->prepare("SELECT SUM(grand_total) FROM orders WHERE shift_id = ? AND payment_method = 'qr' AND status = 'completed'");
                $stmtQr->execute([$shiftId]);
                $qrSales = floatval($stmtQr->fetchColumn() ?: 0.0);
                
                $stmtTotals = $db->prepare("SELECT COUNT(id) as cnt, SUM(discount_amount) as disc, SUM(tax_amount) as tax, SUM(grand_total) as grand FROM orders WHERE shift_id = ? AND status = 'completed'");
                $stmtTotals->execute([$shiftId]);
                $totals = $stmtTotals->fetch();
                
                sendSuccess([
                    'shift_id' => $shiftId,
                    'starting_cash' => floatval($shift['starting_cash']),
                    'cash_sales' => $cashSales,
                    'card_sales' => $cardSales,
                    'qr_sales' => $qrSales,
                    'total_orders' => intval($totals['cnt'] ?: 0),
                    'total_discounts' => floatval($totals['disc'] ?: 0.0),
                    'total_tax' => floatval($totals['tax'] ?: 0.0),
                    'total_grand' => floatval($totals['grand'] ?: 0.0),
                    'expected_cash' => floatval($shift['starting_cash'] + $cashSales)
                ]);
            }
        } catch (PDOException $e) {
            sendError('Failed to fetch shift report: ' . $e->getMessage());
        }
        break;

    case 'get_recent_orders':
        try {
            $selectedDate = $_GET['date'] ?? '';
            
            if ($selectedDate) {
                // Fetch orders for the selected date
                $dateStart = $selectedDate . ' 00:00:00';
                $dateEnd = $selectedDate . ' 23:59:59';
                $stmtOrders = $db->prepare("SELECT * FROM orders WHERE user_id = ? AND created_at BETWEEN ? AND ? AND status = 'completed' ORDER BY created_at DESC");
                $stmtOrders->execute([$userId, $dateStart, $dateEnd]);
            } else {
                // Find active shift
                $stmt = $db->prepare("SELECT id FROM shifts WHERE user_id = ? AND status = 'open' LIMIT 1");
                $stmt->execute([$userId]);
                $shift = $stmt->fetch();
                
                if ($shift) {
                    $stmtOrders = $db->prepare("SELECT * FROM orders WHERE shift_id = ? AND status = 'completed' ORDER BY created_at DESC");
                    $stmtOrders->execute([$shift['id']]);
                } else {
                    $todayStart = date('Y-m-d') . ' 00:00:00';
                    $stmtOrders = $db->prepare("SELECT * FROM orders WHERE user_id = ? AND created_at >= ? AND status = 'completed' ORDER BY created_at DESC");
                    $stmtOrders->execute([$userId, $todayStart]);
                }
            }
            $ordersList = $stmtOrders->fetchAll();
            sendSuccess(['orders' => $ordersList]);
        } catch (PDOException $e) {
            sendError('Failed to fetch orders: ' . $e->getMessage());
        }
        break;

    case 'get_order_receipt':
        $orderId = intval($_GET['order_id'] ?? 0);
        if ($orderId <= 0) {
            sendError('Invalid order ID.');
        }
        
        try {
            // Fetch order details
            $stmtOrder = $db->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
            $stmtOrder->execute([$orderId]);
            $order = $stmtOrder->fetch();
            
            if (!$order) {
                sendError('Order not found.');
            }
            
            // Fetch order items (cart-like format)
            $stmtItems = $db->prepare("SELECT product_name as name, price, quantity as qty, sugar_pct as sugar, size FROM order_items WHERE order_id = ?");
            $stmtItems->execute([$orderId]);
            $items = $stmtItems->fetchAll();
            
            // Fetch user who made transaction
            $stmtUser = $db->prepare("SELECT name FROM users WHERE id = ?");
            $stmtUser->execute([$order['user_id']]);
            $cashierName = $stmtUser->fetchColumn() ?: 'Cashier';
            
            // Fetch settings
            $stmtSettings = $db->query("SELECT * FROM settings");
            $settings = [];
            foreach ($stmtSettings->fetchAll() as $row) {
                $settings[$row['key']] = $row['value'];
            }
            
            $receiptText = generateReceiptText($order['order_number'], $cashierName, $items, $order['total_amount'], $order['discount_amount'], $order['tax_amount'], $order['grand_total'], $order['payment_method'], $settings);
            
            sendSuccess([
                'order_number' => $order['order_number'],
                'receipt_text' => $receiptText
            ]);
        } catch (PDOException $e) {
            sendError('Database error: ' . $e->getMessage());
        }
        break;

    case 'get_settings':
        try {
            $rows = $db->query("SELECT * FROM settings")->fetchAll();
            $settings = [];
            foreach ($rows as $row) {
                $settings[$row['key']] = $row['value'];
            }
            sendSuccess([
                'settings' => [
                    'tax_rate' => floatval($settings['tax_rate'] ?? 10),
                    'currency' => $settings['currency_symbol'] ?? '$',
                    'store_name' => $settings['store_name'] ?? 'The Sal Cafe',
                    'store_address' => $settings['store_address'] ?? '',
                    'store_phone' => $settings['store_phone'] ?? '',
                    'receipt_footer' => $settings['receipt_footer'] ?? '',
                    'enable_receipt_printing' => $settings['enable_receipt_printing'] ?? '1',
                    'receipt_paper_size' => $settings['receipt_paper_size'] ?? '80',
                    'receipt_header' => $settings['receipt_header'] ?? '',
                    'receipt_show_header' => $settings['receipt_show_header'] ?? '1',
                    'receipt_show_store_info' => $settings['receipt_show_store_info'] ?? '1',
                    'receipt_show_footer' => $settings['receipt_show_footer'] ?? '1',
                    'receipt_show_thank_you' => $settings['receipt_show_thank_you'] ?? '1',
                    'receipt_custom_thank_you' => $settings['receipt_custom_thank_you'] ?? 'Thank you!',
                    'receipt_show_payment_method' => $settings['receipt_show_payment_method'] ?? '1',
                    'receipt_show_tax_summary' => $settings['receipt_show_tax_summary'] ?? '1',
                    'receipt_show_order_number' => $settings['receipt_show_order_number'] ?? '1',
                    'receipt_show_date' => $settings['receipt_show_date'] ?? '1',
                    'receipt_show_cashier' => $settings['receipt_show_cashier'] ?? '1'
                ]
            ]);
        } catch (PDOException $e) {
            sendError('Failed to fetch settings: ' . $e->getMessage());
        }
        break;

    default:
        sendError('Action not found.');
        break;
}

// Helper: Generates 80mm styled receipt string representation
function generateReceiptText($orderNumber, $cashierName, $cart, $subtotal, $discount, $tax, $grandTotal, $payMethod, $settings) {
    $storeName = $settings['store_name'] ?? 'The Sal Cafe';
    $address = $settings['store_address'] ?? '';
    $phone = $settings['store_phone'] ?? '';
    $footer = $settings['receipt_footer'] ?? '';
    $symbol = $settings['currency_symbol'] ?? '$';

    // Receipt customization settings
    $showHeader = ($settings['receipt_show_header'] ?? '1') === '1';
    $showStoreInfo = ($settings['receipt_show_store_info'] ?? '1') === '1';
    $showFooter = ($settings['receipt_show_footer'] ?? '1') === '1';
    $showThankYou = ($settings['receipt_show_thank_you'] ?? '1') === '1';
    $customThankYou = $settings['receipt_custom_thank_you'] ?? 'Thank you!';
    $showPaymentMethod = ($settings['receipt_show_payment_method'] ?? '1') === '1';
    $showTaxSummary = ($settings['receipt_show_tax_summary'] ?? '1') === '1';
    $showOrderNumber = ($settings['receipt_show_order_number'] ?? '1') === '1';
    $showDate = ($settings['receipt_show_date'] ?? '1') === '1';
    $showCashier = ($settings['receipt_show_cashier'] ?? '1') === '1';
    $customHeader = $settings['receipt_header'] ?? '';

    $w = 32; // 80mm thermal printer width (fits ~32 chars)

    $out = "";

    // Header section
    if ($showHeader) {
        $out .= str_repeat("=", $w) . "\n";
        if (!empty($customHeader)) {
            $headerLines = explode("\n", $customHeader);
            foreach ($headerLines as $line) {
                $out .= str_pad(trim($line), $w, " ", STR_PAD_BOTH) . "\n";
            }
        }
        if ($showStoreInfo) {
            $out .= str_pad($storeName, $w, " ", STR_PAD_BOTH) . "\n";
            if (!empty($address)) {
                $out .= str_pad($address, $w, " ", STR_PAD_BOTH) . "\n";
            }
            if (!empty($phone)) {
                $out .= str_pad("Tel: " . $phone, $w, " ", STR_PAD_BOTH) . "\n";
            }
        }
        $out .= str_repeat("=", $w) . "\n";
        $out .= "\n";
    }

    // Info lines
    if ($showOrderNumber) {
        $out .= "Invoice #: " . $orderNumber . "\n";
    }
    if ($showDate) {
        $out .= "Date: " . date('Y-m-d H:i') . "\n";
    }
    if ($showCashier) {
        $out .= "Cashier: " . $cashierName . "\n";
    }
    if ($showOrderNumber || $showDate || $showCashier) {
        $out .= "\n";
    }

    $out .= str_repeat("-", $w) . "\n";
    $out .= str_pad("Item", 14) . str_pad("Qty", 5) . str_pad("Price", 7) . str_pad("Total", 8, " ", STR_PAD_LEFT) . "\n";
    $out .= str_repeat("-", $w) . "\n";

    // Items
    foreach ($cart as $item) {
        $itemName = $item['name'];
        $maxName = 13;

        // Append size/sugar info to item name
        $sugar = intval($item['sugar'] ?? 0);
        $size = trim($item['size'] ?? '');
        if ($sugar > 0 || !empty($size)) {
            $meta = [];
            if (!empty($size)) $meta[] = $size;
            if ($sugar > 0) $meta[] = $sugar . '%';
            $itemName .= ' (' . implode(' ', $meta) . ')';
        }

        $itemLen = strlen($itemName);
        if ($itemLen > $maxName + 8) {
            $itemName = substr($itemName, 0, $maxName + 6) . "..";
        }

        $qty = $item['qty'];
        $price = number_format($item['price'], 2);
        $total = $symbol . number_format($item['qty'] * $item['price'], 2);

        $line = str_pad($itemName, 14) . str_pad($qty, 5) . str_pad($price, 7) . str_pad($total, 8, " ", STR_PAD_LEFT);
        $out .= $line . "\n";
    }

    $out .= str_repeat("-", $w) . "\n";
    $out .= "\n";

    // Math Summary
    $out .= str_pad("Subtotal:", 22) . str_pad($symbol . number_format($subtotal, 2), 10, " ", STR_PAD_LEFT) . "\n";
    if ($discount > 0) {
        $out .= str_pad("Discount:", 22) . str_pad("-" . $symbol . number_format($discount, 2), 10, " ", STR_PAD_LEFT) . "\n";
    }
    if ($showTaxSummary && $tax > 0) {
        $out .= str_pad("Tax (" . number_format(floatval($settings['tax_rate'] ?? 10), 0) . "%):", 22) . str_pad($symbol . number_format($tax, 2), 10, " ", STR_PAD_LEFT) . "\n";
    }
    $out .= str_repeat("=", $w) . "\n";
    $out .= str_pad("TOTAL:", 22) . str_pad($symbol . number_format($grandTotal, 2), 10, " ", STR_PAD_LEFT) . "\n";
    $out .= str_repeat("=", $w) . "\n";
    $out .= "\n";

    if ($showPaymentMethod) {
        $out .= "Payment: " . strtoupper($payMethod) . "\n";
        $out .= "\n";
    }

    if ($showFooter && !empty($footer)) {
        $out .= str_repeat("-", $w) . "\n";
        $out .= str_pad($footer, $w, " ", STR_PAD_BOTH) . "\n";
    }

    if ($showThankYou) {
        $out .= "\n";
        $out .= str_pad($customThankYou, $w, " ", STR_PAD_BOTH) . "\n";
    }

    return $out;
}

// Helper: Generates 80mm styled shift end-day report representation
function generateShiftReportText($shift, $cashierName, $cashSales, $otherSales, $expectedCash, $actualCash, $discrepancy, $notes) {
    $w = 32;
    $symbol = '$';
    
    $out = "";
    $out .= str_repeat("=", $w) . "\n";
    $out .= str_pad("SHIFT END REPORT", $w, " ", STR_PAD_BOTH) . "\n";
    $out .= str_repeat("=", $w) . "\n";
    $out .= "\n";
    $out .= "Shift ID:  #" . $shift['id'] . "\n";
    $out .= "Cashier:   " . $cashierName . "\n";
    $out .= "Opened:    " . date('Y-m-d H:i', strtotime($shift['start_time'])) . "\n";
    $out .= "Closed:    " . date('Y-m-d H:i') . "\n";
    $out .= "\n";
    $out .= str_repeat("-", $w) . "\n";
    $out .= "\n";
    $out .= str_pad("Starting Cash:", 18) . str_pad($symbol . number_format($shift['starting_cash'], 2), 14, " ", STR_PAD_LEFT) . "\n";
    $out .= str_pad("Cash Sales:", 18) . str_pad($symbol . number_format($cashSales, 2), 14, " ", STR_PAD_LEFT) . "\n";
    $out .= str_repeat("-", $w) . "\n";
    $out .= str_pad("Expected Cash:", 18) . str_pad($symbol . number_format($expectedCash, 2), 14, " ", STR_PAD_LEFT) . "\n";
    $out .= str_pad("Actual Cash:", 18) . str_pad($symbol . number_format($actualCash, 2), 14, " ", STR_PAD_LEFT) . "\n";
    $out .= str_repeat("-", $w) . "\n";
    $out .= "\n";
    
    $statusText = $discrepancy == 0 ? "BALANCED" : ($discrepancy > 0 ? "SURPLUS" : "SHORTAGE");
    $out .= str_pad("Difference:", 18) . str_pad(($discrepancy >= 0 ? '+' : '') . $symbol . number_format($discrepancy, 2), 14, " ", STR_PAD_LEFT) . "\n";
    $out .= str_pad("Status:", 18) . str_pad($statusText, 14, " ", STR_PAD_LEFT) . "\n";
    $out .= "\n";
    
    if (!empty($otherSales)) {
        $out .= str_repeat("-", $w) . "\n";
        $out .= "OTHER PAYMENTS:\n";
        foreach ($otherSales as $os) {
            $out .= "  " . strtoupper($os['payment_method']) . ": " . $symbol . number_format($os['total'], 2) . "\n";
        }
        $out .= "\n";
    }
    
    if (!empty($notes)) {
        $out .= str_repeat("-", $w) . "\n";
        $out .= "Notes: " . $notes . "\n";
        $out .= "\n";
    }
    
    $out .= str_repeat("=", $w) . "\n";
    $out .= str_pad("SHIFT CLOSED", $w, " ", STR_PAD_BOTH) . "\n";
    $out .= str_repeat("=", $w) . "\n";
    
    return $out;
}

function alignRight($str, $w) {
    $spaces = $w - strlen($str);
    if ($spaces > 0) {
        return str_repeat(" ", $spaces) . $str;
    }
    return $str;
}
?>
