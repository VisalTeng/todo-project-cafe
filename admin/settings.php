<?php
// admin/settings.php
require_once __DIR__ . '/header.php';

$message = '';
$messageType = 'success';

// Save Settings Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
    $settingsToSave = [
        'store_name' => trim($_POST['store_name'] ?? 'The Sal Cafe'),
        'store_address' => trim($_POST['store_address'] ?? ''),
        'store_phone' => trim($_POST['store_phone'] ?? ''),
        'currency_symbol' => trim($_POST['currency_symbol'] ?? '$'),
        'tax_rate' => strval(floatval($_POST['tax_rate'] ?? 0)),
        'control_inventory' => isset($_POST['control_inventory']) ? '1' : '0',
        // Receipt customization
        'enable_receipt_printing' => isset($_POST['enable_receipt_printing']) ? '1' : '0',
        'receipt_paper_size' => in_array($_POST['receipt_paper_size'] ?? '', ['58', '80']) ? $_POST['receipt_paper_size'] : '80',
        'receipt_header' => trim($_POST['receipt_header'] ?? ''),
        'receipt_show_header' => isset($_POST['receipt_show_header']) ? '1' : '0',
        'receipt_show_store_info' => isset($_POST['receipt_show_store_info']) ? '1' : '0',
        'receipt_show_footer' => isset($_POST['receipt_show_footer']) ? '1' : '0',
        'receipt_footer' => trim($_POST['receipt_footer'] ?? ''),
        'receipt_show_thank_you' => isset($_POST['receipt_show_thank_you']) ? '1' : '0',
        'receipt_custom_thank_you' => trim($_POST['receipt_custom_thank_you'] ?? 'Thank you!'),
        'receipt_show_payment_method' => isset($_POST['receipt_show_payment_method']) ? '1' : '0',
        'receipt_show_tax_summary' => isset($_POST['receipt_show_tax_summary']) ? '1' : '0',
        'receipt_show_order_number' => isset($_POST['receipt_show_order_number']) ? '1' : '0',
        'receipt_show_date' => isset($_POST['receipt_show_date']) ? '1' : '0',
        'receipt_show_cashier' => isset($_POST['receipt_show_cashier']) ? '1' : '0'
    ];

    try {
        $db->beginTransaction();
        $stmt = $db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)");
        foreach ($settingsToSave as $key => $val) {
            $stmt->execute([$key, $val]);
        }
        $db->commit();
        $message = "Settings updated successfully!";
    } catch (PDOException $e) {
        $db->rollBack();
        $message = "Error: " . $e->getMessage();
        $messageType = 'error';
    }
}

// Fetch current settings
$settings = [];
try {
    $rows = $db->query("SELECT * FROM settings")->fetchAll();
    foreach ($rows as $row) {
        $settings[$row['key']] = $row['value'];
    }
} catch (PDOException $e) {
    // fallback
}

// Assign settings with defaults
$store_name = $settings['store_name'] ?? 'The Sal Cafe';
$store_address = $settings['store_address'] ?? '123 Coffee Avenue, Espresso District';
$store_phone = $settings['store_phone'] ?? '+1 (555) 019-2834';
$currency_symbol = $settings['currency_symbol'] ?? '$';
$tax_rate = $settings['tax_rate'] ?? '10';
$control_inventory = $settings['control_inventory'] ?? '1';

$enable_receipt_printing = $settings['enable_receipt_printing'] ?? '1';
$receipt_paper_size = $settings['receipt_paper_size'] ?? '80';
$receipt_header = $settings['receipt_header'] ?? '';
$receipt_show_header = $settings['receipt_show_header'] ?? '1';
$receipt_show_store_info = $settings['receipt_show_store_info'] ?? '1';
$receipt_show_footer = $settings['receipt_show_footer'] ?? '1';
$receipt_footer = $settings['receipt_footer'] ?? 'Thank you for your visit! Follow us @TheSalCafe';
$receipt_show_thank_you = $settings['receipt_show_thank_you'] ?? '1';
$receipt_custom_thank_you = $settings['receipt_custom_thank_you'] ?? 'Thank you!';
$receipt_show_payment_method = $settings['receipt_show_payment_method'] ?? '1';
$receipt_show_tax_summary = $settings['receipt_show_tax_summary'] ?? '1';
$receipt_show_order_number = $settings['receipt_show_order_number'] ?? '1';
$receipt_show_date = $settings['receipt_show_date'] ?? '1';
$receipt_show_cashier = $settings['receipt_show_cashier'] ?? '1';
?>

<!-- Page Header -->
<div class="mb-6">
    <h1 class="text-2xl font-bold tracking-tight text-stone-900 font-heading">Configurations</h1>
    <p class="text-sm text-stone-500 mt-1">Manage store profile, receipt layout, and system parameters.</p>
</div>

<!-- Unified Settings Form -->
<form action="settings.php" method="POST" id="settings-form">
    <input type="hidden" name="action" value="save_settings">

    <div class="flex flex-col xl:flex-row gap-6">

        <!-- LEFT: Settings Panels -->
        <div class="flex-1 space-y-6 min-w-0">

            <!-- Store Profile Card -->
            <div class="bg-white border border-stone-250/50 rounded-2xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-stone-150/80 flex items-center gap-2">
                    <iconify-icon icon="lucide:store" class="text-lg text-espresso-500"></iconify-icon>
                    <h4 class="font-heading text-base font-bold text-stone-850">Store Profile</h4>
                </div>
                <div class="p-6 space-y-4">
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Store Brand Name</label>
                        <input type="text" name="store_name" value="<?php echo htmlspecialchars($store_name); ?>" required placeholder="The Sal Cafe"
                               class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Store Location / Address</label>
                            <input type="text" name="store_address" value="<?php echo htmlspecialchars($store_address); ?>" placeholder="123 Coffee Ave"
                                   class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Store Phone Number</label>
                            <input type="text" name="store_phone" value="<?php echo htmlspecialchars($store_phone); ?>" placeholder="+1 (555) 019-2834"
                                   class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Currency Sign</label>
                            <input type="text" name="currency_symbol" value="<?php echo htmlspecialchars($currency_symbol); ?>" required placeholder="$"
                                   class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none text-center max-w-[140px]">
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Tax Percentage (%)</label>
                            <input type="number" step="0.1" name="tax_rate" value="<?php echo htmlspecialchars($tax_rate); ?>" required placeholder="10" min="0"
                                   class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none text-right max-w-[140px]">
                        </div>
                    </div>
                    <div class="flex items-center justify-between bg-stone-50 border border-stone-200 rounded-xl px-4 py-3">
                        <div>
                            <span class="text-sm font-semibold text-stone-800 block">Inventory Tracking</span>
                            <span class="text-[10px] text-stone-400">Track product stock levels and deduct on sale.</span>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="control_inventory" value="1" class="sr-only peer" <?php echo $control_inventory === '1' ? 'checked' : ''; ?>>
                            <div class="w-10 h-5 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-espresso-600"></div>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Receipt Layout Card -->
            <div class="bg-white border border-stone-250/50 rounded-2xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-stone-150/80 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <iconify-icon icon="lucide:receipt" class="text-lg text-espresso-500"></iconify-icon>
                        <h4 class="font-heading text-base font-bold text-stone-850">Receipt Layout</h4>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-[10px] font-semibold text-stone-400 uppercase">Printing</span>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="enable_receipt_printing" value="1" class="sr-only peer" id="toggle-receipt-printing" <?php echo $enable_receipt_printing === '1' ? 'checked' : ''; ?>>
                            <div class="w-10 h-5 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-espresso-600"></div>
                        </label>
                    </div>
                </div>

                <div class="p-6 space-y-5" id="receipt-settings-body">
                    <!-- Paper Size -->
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Paper Size</label>
                        <div class="flex gap-3">
                            <label class="flex-1 cursor-pointer">
                                <input type="radio" name="receipt_paper_size" value="80" class="sr-only peer" <?php echo $receipt_paper_size === '80' ? 'checked' : ''; ?>>
                                <div class="border-2 border-stone-200 peer-checked:border-espresso-500 peer-checked:bg-espresso-50 rounded-xl px-4 py-3 text-center transition-all hover:border-stone-300">
                                    <span class="text-sm font-bold text-stone-800 block">80mm</span>
                                    <span class="text-[10px] text-stone-400">Standard thermal</span>
                                </div>
                            </label>
                            <label class="flex-1 cursor-pointer">
                                <input type="radio" name="receipt_paper_size" value="58" class="sr-only peer" <?php echo $receipt_paper_size === '58' ? 'checked' : ''; ?>>
                                <div class="border-2 border-stone-200 peer-checked:border-espresso-500 peer-checked:bg-espresso-50 rounded-xl px-4 py-3 text-center transition-all hover:border-stone-300">
                                    <span class="text-sm font-bold text-stone-800 block">58mm</span>
                                    <span class="text-[10px] text-stone-400">Compact thermal</span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- Receipt Header -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Custom Header</label>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="receipt_show_header" value="1" class="sr-only peer" id="toggle-receipt-header" <?php echo $receipt_show_header === '1' ? 'checked' : ''; ?>>
                                <div class="w-8 h-4 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-espresso-600"></div>
                            </label>
                        </div>
                        <textarea name="receipt_header" rows="2" id="input-receipt-header" placeholder="Welcome to Our Cafe!&#10;Freshly Brewed Daily"
                                  class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none"><?php echo htmlspecialchars($receipt_header); ?></textarea>
                        <small class="text-[10px] text-stone-400 leading-normal block">Printed at the top of the receipt before store info.</small>
                    </div>

                    <!-- Store Info Toggle -->
                    <div class="flex items-center justify-between bg-stone-50 border border-stone-200 rounded-xl px-4 py-3">
                        <div>
                            <span class="text-sm font-semibold text-stone-800 block">Store Info</span>
                            <span class="text-[10px] text-stone-400">Show store name, address &amp; phone on receipt.</span>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" name="receipt_show_store_info" value="1" class="sr-only peer" id="toggle-store-info" <?php echo $receipt_show_store_info === '1' ? 'checked' : ''; ?>>
                            <div class="w-10 h-5 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-espresso-600"></div>
                        </label>
                    </div>

                    <!-- Info Display Toggles -->
                    <div class="grid grid-cols-3 gap-2">
                        <div class="flex items-center justify-between bg-stone-50 border border-stone-200 rounded-xl px-3 py-2.5">
                            <span class="text-[11px] font-semibold text-stone-700">Order #</span>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="receipt_show_order_number" value="1" class="sr-only peer" id="toggle-order-number" <?php echo $receipt_show_order_number === '1' ? 'checked' : ''; ?>>
                                <div class="w-7 h-3.5 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[1px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-2.5 after:w-2.5 after:transition-all peer-checked:bg-espresso-600"></div>
                            </label>
                        </div>
                        <div class="flex items-center justify-between bg-stone-50 border border-stone-200 rounded-xl px-3 py-2.5">
                            <span class="text-[11px] font-semibold text-stone-700">Date</span>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="receipt_show_date" value="1" class="sr-only peer" id="toggle-date" <?php echo $receipt_show_date === '1' ? 'checked' : ''; ?>>
                                <div class="w-7 h-3.5 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[1px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-2.5 after:w-2.5 after:transition-all peer-checked:bg-espresso-600"></div>
                            </label>
                        </div>
                        <div class="flex items-center justify-between bg-stone-50 border border-stone-200 rounded-xl px-3 py-2.5">
                            <span class="text-[11px] font-semibold text-stone-700">Cashier</span>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="receipt_show_cashier" value="1" class="sr-only peer" id="toggle-cashier" <?php echo $receipt_show_cashier === '1' ? 'checked' : ''; ?>>
                                <div class="w-7 h-3.5 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[1px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-2.5 after:w-2.5 after:transition-all peer-checked:bg-espresso-600"></div>
                            </label>
                        </div>
                    </div>

                    <!-- Summary Toggles -->
                    <div class="grid grid-cols-2 gap-2">
                        <div class="flex items-center justify-between bg-stone-50 border border-stone-200 rounded-xl px-3 py-2.5">
                            <span class="text-[11px] font-semibold text-stone-700">Tax Summary</span>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="receipt_show_tax_summary" value="1" class="sr-only peer" id="toggle-tax" <?php echo $receipt_show_tax_summary === '1' ? 'checked' : ''; ?>>
                                <div class="w-7 h-3.5 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[1px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-2.5 after:w-2.5 after:transition-all peer-checked:bg-espresso-600"></div>
                            </label>
                        </div>
                        <div class="flex items-center justify-between bg-stone-50 border border-stone-200 rounded-xl px-3 py-2.5">
                            <span class="text-[11px] font-semibold text-stone-700">Payment Method</span>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="receipt_show_payment_method" value="1" class="sr-only peer" id="toggle-payment" <?php echo $receipt_show_payment_method === '1' ? 'checked' : ''; ?>>
                                <div class="w-7 h-3.5 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[1px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-2.5 after:w-2.5 after:transition-all peer-checked:bg-espresso-600"></div>
                            </label>
                        </div>
                    </div>

                    <!-- Receipt Footer -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Custom Footer</label>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="receipt_show_footer" value="1" class="sr-only peer" id="toggle-receipt-footer" <?php echo $receipt_show_footer === '1' ? 'checked' : ''; ?>>
                                <div class="w-8 h-4 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-espresso-600"></div>
                            </label>
                        </div>
                        <textarea name="receipt_footer" rows="2" id="input-receipt-footer" placeholder="Thank you for dining with us!"
                                  class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none"><?php echo htmlspecialchars($receipt_footer); ?></textarea>
                    </div>

                    <!-- Thank You Message -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Closing Message</label>
                            <label class="relative inline-flex items-center cursor-pointer">
                                <input type="checkbox" name="receipt_show_thank_you" value="1" class="sr-only peer" id="toggle-thank-you" <?php echo $receipt_show_thank_you === '1' ? 'checked' : ''; ?>>
                                <div class="w-8 h-4 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-0.5 after:left-[2px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-espresso-600"></div>
                            </label>
                        </div>
                        <input type="text" name="receipt_custom_thank_you" value="<?php echo htmlspecialchars($receipt_custom_thank_you); ?>" id="input-thank-you" placeholder="Thank you!"
                               class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                    </div>
                </div>
            </div>

            <!-- Save Button -->
            <div class="flex justify-end">
                <button type="submit"
                        class="bg-espresso-700 hover:bg-espresso-600 text-white font-semibold py-2.5 px-8 rounded-xl text-sm transition-all shadow-lg shadow-espresso-700/10 transform hover:-translate-y-0.5">
                    Save All Settings
                </button>
            </div>
        </div>

        <!-- RIGHT: Live Receipt Preview -->
        <div class="xl:w-[320px] flex-shrink-0">
            <div class="sticky top-6">
                <div class="bg-white border border-stone-250/50 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-stone-150/80 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <iconify-icon icon="lucide:eye" class="text-lg text-espresso-500"></iconify-icon>
                            <h4 class="font-heading text-sm font-bold text-stone-850">Live Preview</h4>
                        </div>
                        <span class="text-[10px] font-semibold text-stone-400 bg-stone-100 px-2 py-0.5 rounded-full" id="preview-paper-label">80mm</span>
                    </div>

                    <!-- Receipt Paper Preview -->
                    <div class="p-4 bg-stone-100/50 flex justify-center">
                        <div class="bg-white border border-stone-200/80 rounded shadow-md overflow-hidden transition-all duration-300" id="receipt-preview-paper" style="font-family: 'Courier New', Courier, monospace; width: 220px;">
                            <div class="h-1.5 bg-stone-50 border-b border-stone-200/50 relative">
                                <div class="absolute bottom-0 left-0 right-0 flex justify-around translate-y-1/2">
                                    <span class="block w-1 h-1 bg-stone-50 rounded-full border border-stone-200/50"></span>
                                    <span class="block w-1 h-1 bg-stone-50 rounded-full border border-stone-200/50"></span>
                                    <span class="block w-1 h-1 bg-stone-50 rounded-full border border-stone-200/50"></span>
                                    <span class="block w-1 h-1 bg-stone-50 rounded-full border border-stone-200/50"></span>
                                    <span class="block w-1 h-1 bg-stone-50 rounded-full border border-stone-200/50"></span>
                                </div>
                            </div>
                            <div class="px-3 py-3 text-[8px] leading-[1.35] whitespace-pre-wrap text-stone-700" id="receipt-preview-content" style="min-height: 280px;">
                            </div>
                            <div class="h-1.5 bg-stone-50 border-t border-stone-200/50 relative">
                                <div class="absolute top-0 left-0 right-0 flex justify-around -translate-y-1/2">
                                    <span class="block w-1 h-1 bg-stone-50 rounded-full border border-stone-200/50"></span>
                                    <span class="block w-1 h-1 bg-stone-50 rounded-full border border-stone-200/50"></span>
                                    <span class="block w-1 h-1 bg-stone-50 rounded-full border border-stone-200/50"></span>
                                    <span class="block w-1 h-1 bg-stone-50 rounded-full border border-stone-200/50"></span>
                                    <span class="block w-1 h-1 bg-stone-50 rounded-full border border-stone-200/50"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="px-5 py-3 bg-stone-50 border-t border-stone-100">
                        <p class="text-[10px] text-stone-400 text-center">Preview updates live as you edit settings</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<?php if (!empty($message)): ?>
    <script>
        $(document).ready(function() {
            showToast("<?php echo addslashes($message); ?>", "<?php echo $messageType; ?>");
        });
    </script>
<?php endif; ?>

<script>
$(document).ready(function() {
    const previewState = {
        storeName: <?php echo json_encode($store_name); ?>,
        storeAddress: <?php echo json_encode($store_address); ?>,
        storePhone: <?php echo json_encode($store_phone); ?>,
        currency: <?php echo json_encode($currency_symbol); ?>,
        taxRate: <?php echo floatval($tax_rate); ?>,
        paperSize: <?php echo json_encode($receipt_paper_size); ?>
    };

    const w = 32;

    function pad(str, len, padChar, side) {
        str = String(str);
        if (side === 'center') {
            const padding = len - str.length;
            const left = Math.floor(padding / 2);
            const right = padding - left;
            return ' '.repeat(Math.max(0, left)) + str + ' '.repeat(Math.max(0, right));
        } else if (side === 'right') {
            return ' '.repeat(Math.max(0, len - str.length)) + str;
        }
        return str + ' '.repeat(Math.max(0, len - str.length));
    }

    function line(char) {
        return char.repeat(w);
    }

    function generatePreview() {
        const showHeader = $('#toggle-receipt-header').is(':checked');
        const showStoreInfo = $('#toggle-store-info').is(':checked');
        const showOrderNum = $('#toggle-order-number').is(':checked');
        const showDate = $('#toggle-date').is(':checked');
        const showCashier = $('#toggle-cashier').is(':checked');
        const showTax = $('#toggle-tax').is(':checked');
        const showPayment = $('#toggle-payment').is(':checked');
        const showFooter = $('#toggle-receipt-footer').is(':checked');
        const showThankYou = $('#toggle-thank-you').is(':checked');

        const headerText = $('#input-receipt-header').val();
        const footerText = $('#input-receipt-footer').val();
        const thankYouText = $('#input-thank-you').val() || 'Thank you!';

        let out = '';

        if (showHeader) {
            out += line('=') + '\n';
            if (headerText.trim()) {
                headerText.split('\n').forEach(function(l) {
                    out += pad(l.trim(), w, ' ', 'center') + '\n';
                });
            }
            if (showStoreInfo) {
                out += pad(previewState.storeName, w, ' ', 'center') + '\n';
                if (previewState.storeAddress) out += pad(previewState.storeAddress, w, ' ', 'center') + '\n';
                if (previewState.storePhone) out += pad('Tel: ' + previewState.storePhone, w, ' ', 'center') + '\n';
            }
            out += line('=') + '\n\n';
        }

        if (showOrderNum) out += 'Invoice #: CC-260709-0001\n';
        if (showDate) out += 'Date: ' + new Date().toLocaleString('sv-SV', {year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit'}) + '\n';
        if (showCashier) out += 'Cashier: Admin\n';
        if (showOrderNum || showDate || showCashier) out += '\n';

        out += line('-') + '\n';
        out += pad('Item', 14) + pad('Qty', 5) + pad('Price', 7) + pad('Total', 8, ' ', 'right') + '\n';
        out += line('-') + '\n';

        const sampleItems = [
            { name: 'Cappuccino', qty: 2, price: 3.50 },
            { name: 'Cafe Latte (M)', qty: 1, price: 3.75 },
            { name: 'Croissant', qty: 1, price: 2.50 }
        ];

        sampleItems.forEach(function(item) {
            let name = item.name;
            if (name.length > 14) name = name.substring(0, 12) + '..';
            const total = previewState.currency + (item.qty * item.price).toFixed(2);
            out += pad(name, 14) + pad(String(item.qty), 5) + pad(item.price.toFixed(2), 7) + pad(total, 8, ' ', 'right') + '\n';
        });

        out += line('-') + '\n\n';

        const subtotal = 13.25;
        const tax = showTax ? (subtotal * previewState.taxRate / 100) : 0;
        const grand = subtotal + tax;

        out += pad('Subtotal:', 22) + pad(previewState.currency + subtotal.toFixed(2), 10, ' ', 'right') + '\n';
        if (showTax && tax > 0) {
            out += pad('Tax (' + Math.round(previewState.taxRate) + '%):', 22) + pad(previewState.currency + tax.toFixed(2), 10, ' ', 'right') + '\n';
        }
        out += line('=') + '\n';
        out += pad('TOTAL:', 22) + pad(previewState.currency + grand.toFixed(2), 10, ' ', 'right') + '\n';
        out += line('=') + '\n\n';

        if (showPayment) out += 'Payment: CASH\n\n';

        if (showFooter && footerText.trim()) {
            out += line('-') + '\n';
            out += pad(footerText.trim(), w, ' ', 'center') + '\n';
        }

        if (showThankYou) {
            out += '\n';
            out += pad(thankYouText, w, ' ', 'center') + '\n';
        }

        $('#receipt-preview-content').text(out);
    }

    // Update preview on any input change
    function updatePreviewFromInputs() {
        previewState.storeName = $('[name="store_name"]').val() || previewState.storeName;
        previewState.storeAddress = $('[name="store_address"]').val() || '';
        previewState.storePhone = $('[name="store_phone"]').val() || '';
        previewState.currency = $('[name="currency_symbol"]').val() || '$';
        previewState.taxRate = parseFloat($('[name="tax_rate"]').val()) || 10;
        generatePreview();
    }

    // Paper size switch - just update preview, no form submit
    $('input[name="receipt_paper_size"]').on('change', function() {
        const size = $(this).val();
        previewState.paperSize = size;
        $('#preview-paper-label').text(size + 'mm');
        const paperWidth = size === '58' ? 180 : 220;
        $('#receipt-preview-paper').css('width', paperWidth + 'px');
        generatePreview();
    });

    // All checkboxes, radios, textareas, inputs trigger preview update
    $('#settings-form').on('change', 'input[type="checkbox"], input[type="radio"]', function() {
        updatePreviewFromInputs();
    });

    $('#settings-form').on('input', 'input[type="text"], input[type="number"], textarea', function() {
        updatePreviewFromInputs();
    });

    // Prevent Enter key from submitting form in text fields
    $('#settings-form').on('keydown', 'input[type="text"], input[type="number"], textarea', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
        }
    });

    // Prevent form submit on Enter anywhere
    $('#settings-form').on('keypress', function(e) {
        if (e.key === 'Enter' && e.target.tagName !== 'BUTTON') {
            e.preventDefault();
        }
    });

    // Initial preview render
    generatePreview();
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
