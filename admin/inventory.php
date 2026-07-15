<?php
// admin/inventory.php
require_once __DIR__ . '/header.php';

$message = '';
$messageType = 'success';

// Handle Manual Stock Adjustment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'adjust_stock') {
        $product_id = intval($_POST['product_id'] ?? 0);
        $adjustment_qty = intval($_POST['qty'] ?? 0);
        $type = $_POST['type'] ?? 'adjustment'; // 'stock_in' or 'adjustment'
        $notes = trim($_POST['notes'] ?? '');
        
        if ($product_id > 0 && $adjustment_qty !== 0) {
            try {
                $db->beginTransaction();
                
                // Get current stock
                $stmt = $db->prepare("SELECT name, stock, track_stock FROM products WHERE id = ?");
                $stmt->execute([$product_id]);
                $product = $stmt->fetch();
                
                if ($product) {
                    if ($product['track_stock'] == 0) {
                        throw new Exception("Product '{$product['name']}' does not have stock tracking enabled.");
                    }
                    
                    $new_stock = $product['stock'] + $adjustment_qty;
                    if ($new_stock < 0) {
                        throw new Exception("Stock cannot fall below zero. Current stock is {$product['stock']}.");
                    }
                    
                    // Update stock
                    $updateStmt = $db->prepare("UPDATE products SET stock = ? WHERE id = ?");
                    $updateStmt->execute([$new_stock, $product_id]);
                    
                    // Log adjustment
                    $logStmt = $db->prepare("INSERT INTO inventory_logs (product_id, change_qty, type, notes) VALUES (?, ?, ?, ?)");
                    $logStmt->execute([$product_id, $adjustment_qty, $type, $notes]);
                    
                    $db->commit();
                    $message = "Adjusted stock for '{$product['name']}' by {$adjustment_qty}. New stock is {$new_stock}.";
                } else {
                    throw new Exception("Product not found.");
                }
            } catch (Exception $e) {
                $db->rollBack();
                $message = "Error: " . $e->getMessage();
                $messageType = 'error';
            }
        } else {
            $message = "Invalid quantity or product selected.";
            $messageType = 'error';
        }
    }
}

// Handle Toggle Track Stock
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_track_stock') {
    $product_id = intval($_POST['product_id'] ?? 0);
    $track_stock = intval($_POST['track_stock'] ?? 0);
    if ($product_id > 0) {
        try {
            $stmt = $db->prepare("UPDATE products SET track_stock = ? WHERE id = ?");
            $stmt->execute([$track_stock, $product_id]);
            $message = $track_stock ? "Stock tracking enabled." : "Stock tracking disabled.";
        } catch (PDOException $e) {
            $message = "Error: " . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Fetch all tracked products
$trackedProducts = $db->query("
    SELECT p.*, c.name as category_name 
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id
    ORDER BY p.track_stock DESC, p.stock ASC, p.name ASC
")->fetchAll();

// Filter low stock items (stock <= 10)
$lowStockItems = [];
foreach ($trackedProducts as $p) {
    if ($p['stock'] <= 10) {
        $lowStockItems[] = $p;
    }
}

// Fetch recent 30 inventory logs
$logs = $db->query("
    SELECT l.*, p.name as product_name
    FROM inventory_logs l
    LEFT JOIN products p ON l.product_id = p.id
    ORDER BY l.created_at DESC
    LIMIT 30
")->fetchAll();
?>

<!-- Section Header -->
<div class="mb-8">
    <h1 class="text-2xl font-bold tracking-tight text-stone-900 font-heading">Inventory Control</h1>
    <p class="text-sm text-stone-500 mt-1">Audit stock levels, update product counts, and inspect historical stock logs.</p>
</div>

<!-- Low Stock Alerts -->
<?php if (!empty($lowStockItems)): ?>
    <div class="bg-amber-50 border border-amber-250/50 rounded-2xl p-6 mb-8 shadow-sm">
        <div class="flex items-center gap-2 text-amber-850 mb-3">
            <iconify-icon icon="lucide:alert-triangle" class="text-xl"></iconify-icon>
            <h4 class="font-heading text-base font-bold">Low Stock Warning</h4>
        </div>
        <div class="flex flex-wrap gap-2.5">
            <?php foreach ($lowStockItems as $item): ?>
                <div class="bg-white border border-amber-200/60 rounded-xl px-3 py-1.5 text-xs text-stone-700 font-medium">
                    <span class="font-semibold text-stone-850"><?php echo htmlspecialchars($item['name']); ?></span>: 
                    <span class="text-amber-600 font-semibold"><?php echo $item['stock']; ?> left</span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Dashboard Summary Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-8">
    <div class="bg-white border border-stone-250/50 rounded-2xl p-6 shadow-sm flex flex-col justify-between relative overflow-hidden">
        <div class="absolute -top-6 -right-6 w-24 h-24 bg-espresso-500/5 rounded-full blur-xl"></div>
        <div>
            <span class="text-stone-400 text-xs font-semibold uppercase tracking-wider block">Tracked Inventory Items</span>
            <span class="text-4xl font-bold text-stone-850 font-heading block mt-2"><?php echo count($trackedProducts); ?></span>
        </div>
        <p class="text-xs text-stone-500 mt-4 leading-relaxed">System automatically syncs checkout receipts and deducts count for tracked products.</p>
    </div>

    <div class="bg-white border border-stone-250/50 rounded-2xl p-6 shadow-sm flex flex-col justify-between relative overflow-hidden">
        <div class="absolute -top-6 -right-6 w-24 h-24 bg-amber-500/5 rounded-full blur-xl"></div>
        <div>
            <span class="text-stone-400 text-xs font-semibold uppercase tracking-wider block">Low Stock Warnings</span>
            <span class="text-4xl font-bold text-stone-850 font-heading block mt-2 <?php echo count($lowStockItems) > 0 ? 'text-amber-600' : ''; ?>"><?php echo count($lowStockItems); ?></span>
        </div>
        <p class="text-xs text-stone-500 mt-4 leading-relaxed">Alert thresholds are active. Reorder stock for highlighted items.</p>
    </div>
</div>

<!-- Grid Layout: Split pane table and logs -->
<div class="grid grid-cols-1 lg:grid-cols-5 gap-8">
    
    <!-- Left Pane: Stock Levels Table -->
    <div class="lg:col-span-3 bg-white border border-stone-250/50 rounded-2xl shadow-sm overflow-hidden h-fit">
        <div class="px-6 py-5 border-b border-stone-150/80 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <iconify-icon icon="lucide:boxes" class="text-xl text-espresso-500"></iconify-icon>
                <h4 class="font-heading text-lg font-bold text-stone-850">Stock Counts</h4>
            </div>
        </div>
        
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-stone-50 text-stone-500 text-xs font-semibold uppercase border-b border-stone-100">
                        <th class="px-6 py-4">Product Details</th>
                        <th class="px-6 py-4">Stock Level</th>
                        <th class="px-6 py-4 text-center">Track Stock</th>
                        <th class="px-6 py-4 text-right">Adjust</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    <?php if (empty($trackedProducts)): ?>
                        <tr>
                            <td colspan="4" class="px-6 py-8 text-center text-stone-400 text-sm">No products found. Add products in Menu Setup.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($trackedProducts as $item): ?>
                            <tr class="hover:bg-stone-50/50 transition-colors">
                                <td class="px-6 py-4">
                                    <span class="font-semibold text-stone-800 text-sm block"><?php echo htmlspecialchars($item['name']); ?></span>
                                    <span class="text-xs text-stone-400 mt-0.5 block"><?php echo htmlspecialchars($item['category_name'] ?? 'Uncategorized'); ?></span>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center text-xs font-bold px-2.5 py-1 rounded-full <?php echo $item['track_stock'] && $item['stock'] > 10 ? 'bg-emerald-50 text-emerald-700 border border-emerald-100' : ($item['track_stock'] ? 'bg-amber-50 text-amber-700 border border-amber-100' : 'bg-stone-100 text-stone-400 border border-stone-200'); ?>">
                                        <?php echo $item['track_stock'] ? $item['stock'] . ' units' : 'N/A'; ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <label class="relative inline-flex items-center cursor-pointer">
                                        <input type="checkbox" class="sr-only peer" <?php echo $item['track_stock'] ? 'checked' : ''; ?>
                                               onchange="toggleTrackStock(<?php echo $item['id']; ?>, this.checked ? 1 : 0)">
                                        <div class="w-9 h-5 bg-stone-300 peer-focus:ring-2 peer-focus:ring-espresso-500/20 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-stone-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-espresso-600"></div>
                                    </label>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <?php if ($item['track_stock']): ?>
                                        <button class="bg-espresso-700 hover:bg-espresso-600 text-white text-xs font-medium py-1.5 px-3 rounded-lg border border-espresso-800 transition-all shadow-sm"
                                                onclick="openAdjustmentModal(<?php echo $item['id']; ?>, '<?php echo addslashes($item['name']); ?>', <?php echo $item['stock']; ?>)">
                                            Adjust
                                        </button>
                                    <?php else: ?>
                                        <span class="text-xs text-stone-400 italic">Disabled</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Right Pane: History logs -->
    <div class="lg:col-span-2 bg-white border border-stone-250/50 rounded-2xl shadow-sm overflow-hidden h-fit">
        <div class="px-6 py-5 border-b border-stone-150/80 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <iconify-icon icon="lucide:history" class="text-xl text-espresso-500"></iconify-icon>
                <h4 class="font-heading text-lg font-bold text-stone-850">Activity Logs</h4>
            </div>
        </div>
        
        <div class="overflow-y-auto max-h-[500px]">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-stone-50 text-stone-500 text-[10px] font-semibold uppercase border-b border-stone-100">
                        <th class="px-4 py-3">Timestamp</th>
                        <th class="px-4 py-3">Item / Notes</th>
                        <th class="px-4 py-3 text-right">Change</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100 text-xs">
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="3" class="px-4 py-6 text-center text-stone-400">No stock logs generated.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr class="hover:bg-stone-50/50">
                                <td class="px-4 py-3.5 text-stone-400">
                                    <?php echo date('m-d H:i', strtotime($log['created_at'])); ?>
                                </td>
                                <td class="px-4 py-3.5">
                                    <span class="font-bold text-stone-700 block"><?php echo htmlspecialchars($log['product_name'] ?? 'Deleted Item'); ?></span>
                                    <?php if (!empty($log['notes'])): ?>
                                        <span class="text-[10px] text-stone-400 mt-0.5 block italic truncate max-w-[160px]">"<?php echo htmlspecialchars($log['notes']); ?>"</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3.5 text-right font-bold <?php echo $log['change_qty'] >= 0 ? 'text-emerald-600' : 'text-amber-600'; ?>">
                                    <?php echo $log['change_qty'] >= 0 ? '+' : ''; ?><?php echo $log['change_qty']; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Stock Adjustment Modal Overlay -->
<form id="toggle-track-form" action="inventory.php" method="POST" class="hidden">
    <input type="hidden" name="action" value="toggle_track_stock">
    <input type="hidden" name="product_id" id="toggle-track-id">
    <input type="hidden" name="track_stock" id="toggle-track-value">
</form>

<div class="fixed inset-0 bg-stone-950/60 backdrop-blur-sm z-50 flex items-center justify-center hidden opacity-0 transition-all duration-300" id="adjust-modal-container">
    <div class="bg-white w-full max-w-md rounded-3xl border border-stone-200 shadow-2xl overflow-hidden transform scale-95 transition-all duration-300" id="adjust-modal-card">
        <!-- Modal Header -->
        <div class="px-6 py-5 border-b border-stone-100 flex items-center justify-between">
            <h3 class="font-heading text-lg font-bold text-stone-900">Adjust Inventory Qty</h3>
            <button class="text-stone-400 hover:text-stone-600 text-xl focus:outline-none" onclick="closeAdjustmentModal()">
                <iconify-icon icon="lucide:x"></iconify-icon>
            </button>
        </div>
        
        <form action="inventory.php" method="POST" class="space-y-4">
            <div class="p-6 space-y-4">
                <input type="hidden" name="action" value="adjust_stock">
                <input type="hidden" name="product_id" id="adj-product-id">
                
                <div class="bg-stone-50 border border-stone-150/70 p-4 rounded-xl space-y-2">
                    <span class="text-[11px] font-semibold text-stone-400 uppercase tracking-wide block">Product Selected</span>
                    <span class="font-bold text-stone-800 text-sm block" id="adj-product-name">Product Name</span>
                    <div class="flex items-center gap-2 mt-1">
                        <span class="text-xs text-stone-500">Current stock:</span>
                        <span id="adj-current-stock" class="bg-stone-200/60 text-stone-700 text-[10px] font-bold px-2.5 py-0.5 rounded-full">0 units</span>
                    </div>
                </div>
                
                <!-- Adjustment Type -->
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Adjustment Action</label>
                    <select name="type" id="adj-type" required
                            class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                        <option value="stock_in">Stock In (Purchase/Recieve +)</option>
                        <option value="adjustment">Stock Adjustment (Internal +/-)</option>
                    </select>
                </div>
                
                <!-- Qty Change -->
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Quantity Change (Use negative value to subtract)</label>
                    <input type="number" name="qty" id="adj-qty" placeholder="e.g. 50 or -10" required
                           class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none text-right">
                </div>
                
                <!-- Notes -->
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Audit Note / Reason</label>
                    <textarea name="notes" id="adj-notes" placeholder="e.g. Weekly audit count, broken boxes" rows="2"
                              class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none"></textarea>
                </div>
            </div>
            
            <!-- Modal Footer -->
            <div class="px-6 py-4 bg-stone-50 border-t border-stone-100 flex justify-end gap-3">
                <button type="button" class="bg-white hover:bg-stone-100 text-stone-500 font-medium py-2 px-4 border border-stone-200 rounded-xl text-sm transition-all" onclick="closeAdjustmentModal()">
                    Cancel
                </button>
                <button type="submit" class="bg-espresso-700 hover:bg-espresso-600 text-white font-medium py-2 px-6 rounded-xl text-sm transition-all shadow-lg shadow-espresso-700/10">
                    Apply Adjustment
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleTrackStock(productId, value) {
    $('#toggle-track-id').val(productId);
    $('#toggle-track-value').val(value);
    $('#toggle-track-form').submit();
}

function openAdjustmentModal(prodId, name, currentStock) {
    $('#adj-product-id').val(prodId);
    $('#adj-product-name').text(name);
    $('#adj-current-stock').text(currentStock + ' units');
    $('#adj-qty').val('');
    $('#adj-notes').val('');
    
    // Animate open modal
    $('#adjust-modal-container').removeClass('hidden').addClass('flex');
    setTimeout(function() {
        $('#adjust-modal-container').removeClass('opacity-0').addClass('opacity-100');
        $('#adjust-modal-card').removeClass('scale-95').addClass('scale-100');
    }, 50);
}

function closeAdjustmentModal() {
    $('#adjust-modal-card').removeClass('scale-100').addClass('scale-95');
    $('#adjust-modal-container').removeClass('opacity-100').addClass('opacity-0');
    setTimeout(function() {
        $('#adjust-modal-container').addClass('hidden').removeClass('flex');
    }, 300);
}
</script>

<?php if (!empty($message)): ?>
    <script>
        $(document).ready(function() {
            showToast("<?php echo addslashes($message); ?>", "<?php echo $messageType; ?>");
        });
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
