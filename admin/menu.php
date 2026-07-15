<?php
// admin/menu.php
require_once __DIR__ . '/header.php';

$message = '';
$messageType = 'success';

// Handle Category Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add_category') {
        $name = trim($_POST['name'] ?? '');
        if (!empty($name)) {
            try {
                $stmt = $db->prepare("INSERT INTO categories (name) VALUES (?)");
                $stmt->execute([$name]);
                $message = "Category '{$name}' created successfully!";
            } catch (PDOException $e) {
                $message = "Error: " . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
    
    if ($_POST['action'] === 'delete_category') {
        $cat_id = intval($_POST['category_id'] ?? 0);
        if ($cat_id > 0) {
            try {
                $stmt = $db->prepare("DELETE FROM categories WHERE id = ?");
                $stmt->execute([$cat_id]);
                $message = "Category deleted successfully!";
            } catch (PDOException $e) {
                $message = "Error: " . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
    
    // Handle Product Actions (Add / Edit)
    if ($_POST['action'] === 'save_product') {
        $product_id = intval($_POST['product_id'] ?? 0);
        $category_id = intval($_POST['category_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $cost = floatval($_POST['cost'] ?? 0.0);
        $price = floatval($_POST['price'] ?? 0.0);
        $track_stock = isset($_POST['track_stock']) ? 1 : 0;
        if (!$inventoryEnabled) $track_stock = 0;
        $stock = intval($_POST['stock'] ?? 0);
        $status = intval($_POST['status'] ?? 1);
        $sugar_pct = intval($_POST['sugar_pct'] ?? 0);
        $size = trim($_POST['size'] ?? '');
        
        // Handle Image Upload
        $image_url = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = dirname(__DIR__) . '/assets/images/products/';
            $file_ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $filename = uniqid('prod_') . '.' . $file_ext;
            $upload_path = $upload_dir . $filename;
            
            if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_path)) {
                $image_url = 'assets/images/products/' . $filename;
            }
        }

        if (!empty($name) && $price >= 0 && $category_id > 0) {
            try {
                if ($product_id > 0) {
                    // Get existing image if no new one uploaded
                    if (!$image_url) {
                        $stmtImg = $db->prepare("SELECT image_url FROM products WHERE id = ?");
                        $stmtImg->execute([$product_id]);
                        $image_url = $stmtImg->fetchColumn();
                    }

                    $stmt = $db->prepare("UPDATE products SET category_id = ?, name = ?, cost = ?, price = ?, track_stock = ?, stock = ?, sugar_pct = ?, size = ?, status = ?, image_url = ? WHERE id = ?");
                    $stmt->execute([$category_id, $name, $cost, $price, $track_stock, $stock, $sugar_pct, $size, $status, $image_url, $product_id]);
                    
                    if ($track_stock) {
                        $stmtLog = $db->prepare("INSERT INTO inventory_logs (product_id, change_qty, type, notes) VALUES (?, ?, 'adjustment', 'Manual adjustment during product update')");
                        $stmtLog->execute([$product_id, 0]);
                    }
                    $message = "Product updated successfully!";
                } else {
                    $stmt = $db->prepare("INSERT INTO products (category_id, name, cost, price, track_stock, stock, sugar_pct, size, status, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$category_id, $name, $cost, $price, $track_stock, $stock, $sugar_pct, $size, $status, $image_url]);
                    $new_id = $db->lastInsertId();
                    
                    if ($track_stock && $stock > 0) {
                        $stmtLog = $db->prepare("INSERT INTO inventory_logs (product_id, change_qty, type, notes) VALUES (?, ?, 'stock_in', 'Initial stock on creation')");
                        $stmtLog->execute([$new_id, $stock]);
                    }
                    $message = "Product created successfully!";
                }
            } catch (PDOException $e) {
                $message = "Error: " . $e->getMessage();
                $messageType = 'error';
            }
        } else {
            $message = "Please check all fields. Price must be greater than or equal to 0.";
            $messageType = 'error';
        }
    }
    
    if ($_POST['action'] === 'delete_product') {
        $product_id = intval($_POST['product_id'] ?? 0);
        if ($product_id > 0) {
            try {
                $stmt = $db->prepare("DELETE FROM products WHERE id = ?");
                $stmt->execute([$product_id]);
                $message = "Product deleted successfully!";
            } catch (PDOException $e) {
                $message = "Error: " . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
}

// Fetch all Categories
$categories = $db->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();

// Fetch all Products with category name
$products = $db->query("
    SELECT p.*, c.name as category_name 
    FROM products p 
    LEFT JOIN categories c ON p.category_id = c.id 
    ORDER BY c.name ASC, p.name ASC
")->fetchAll();

// Fetch inventory control setting
$invCtrlStmt = $db->prepare("SELECT value FROM settings WHERE key = 'control_inventory' LIMIT 1");
$invCtrlStmt->execute();
$inventoryEnabled = ($invCtrlStmt->fetchColumn() === '1');
?>

<!-- Section Header -->
<div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-8">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-stone-900 font-heading">Menu & Categories Setup</h1>
        <p class="text-sm text-stone-500 mt-1">Configure your coffee shop drinks, prices, categories, and inventory metrics.</p>
    </div>
    <button class="bg-espresso-700 hover:bg-espresso-600 text-white font-medium text-sm py-2.5 px-5 rounded-xl shadow-lg shadow-espresso-700/10 transition-all flex items-center gap-2 transform hover:-translate-y-0.5" 
            onclick="openProductModal()">
        <iconify-icon icon="lucide:plus"></iconify-icon>
        <span>Add New Product</span>
    </button>
</div>

<!-- Grid Layout -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
    
    <!-- Left Column: Categories management -->
    <div class="bg-white border border-stone-250/50 rounded-2xl p-6 shadow-sm flex flex-col justify-between">
        <div>
            <div class="flex items-center gap-2 mb-4">
                <iconify-icon icon="lucide:tags" class="text-xl text-espresso-500"></iconify-icon>
                <h4 class="font-heading text-lg font-bold text-stone-850">Categories</h4>
            </div>
            
            <form action="menu.php" method="POST" class="flex gap-2 mb-4">
                <input type="hidden" name="action" value="add_category">
                <input type="text" name="name" placeholder="Category Name" required
                       class="flex-1 bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                <button type="submit" class="bg-stone-900 hover:bg-stone-850 text-white font-medium text-sm px-4 rounded-xl transition-all">
                    Add
                </button>
            </form>

            <div class="border border-stone-150/70 rounded-xl overflow-hidden max-h-[220px] overflow-y-auto">
                <table class="w-full text-left border-collapse">
                    <tbody class="divide-y divide-stone-100">
                        <?php if (empty($categories)): ?>
                            <tr>
                                <td class="px-4 py-3.5 text-center text-sm text-stone-400">No categories found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($categories as $cat): ?>
                                <tr class="hover:bg-stone-50/50">
                                    <td class="px-4 py-3 text-sm font-semibold text-stone-700"><?php echo htmlspecialchars($cat['name']); ?></td>
                                    <td class="px-4 py-3 text-right">
                                        <button type="button" class="text-red-500 hover:text-red-600 transition-all"
                                                onclick="confirmDeleteCategory(<?php echo $cat['id']; ?>, '<?php echo addslashes($cat['name']); ?>')">
                                            <iconify-icon icon="lucide:trash-2" class="text-base"></iconify-icon>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Right Column: Visual overview cards -->
    <div class="lg:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="bg-white border border-stone-250/50 rounded-2xl p-6 shadow-sm flex flex-col justify-between relative overflow-hidden">
            <div class="absolute -top-6 -right-6 w-24 h-24 bg-espresso-500/5 rounded-full blur-xl"></div>
            <div>
                <span class="text-stone-400 text-xs font-semibold uppercase tracking-wider block">Menu Categories</span>
                <span class="text-4xl font-bold text-stone-850 font-heading block mt-2"><?php echo count($categories); ?></span>
            </div>
            <p class="text-xs text-stone-500 mt-4 leading-relaxed">Organize coffee blends, teas, and sweets to group items cleanly inside the active checkout panel.</p>
        </div>

        <div class="bg-white border border-stone-250/50 rounded-2xl p-6 shadow-sm flex flex-col justify-between relative overflow-hidden">
            <div class="absolute -top-6 -right-6 w-24 h-24 bg-emerald-500/5 rounded-full blur-xl"></div>
            <div>
                <span class="text-stone-400 text-xs font-semibold uppercase tracking-wider block">Active Products</span>
                <span class="text-4xl font-bold text-stone-850 font-heading block mt-2"><?php echo count($products); ?></span>
            </div>
            <p class="text-xs text-stone-500 mt-4 leading-relaxed">Keep track of retail rates and base ingredient costs to calculate net profits in reports.</p>
        </div>
    </div>
</div>

<!-- Products Table Card -->
<div class="bg-white border border-stone-250/50 rounded-2xl shadow-sm overflow-hidden">
    <div class="px-6 py-5 border-b border-stone-150/80 flex items-center justify-between">
        <div class="flex items-center gap-2">
            <iconify-icon icon="lucide:coffee" class="text-xl text-espresso-500"></iconify-icon>
            <h4 class="font-heading text-lg font-bold text-stone-850">Menu Catalog</h4>
        </div>
    </div>
    
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-stone-50 text-stone-500 text-xs font-semibold uppercase border-b border-stone-100">
                    <th class="px-6 py-4">Image</th>
                    <th class="px-6 py-4">Item Name</th>
                    <th class="px-6 py-4">Category</th>
                    <th class="px-6 py-4">Cost</th>
                    <th class="px-6 py-4">Price</th>
                    <th class="px-6 py-4">Margin</th>
                    <th class="px-6 py-4">Sugar</th>
                    <th class="px-6 py-4">Size</th>
                    <th class="px-6 py-4">Stock Status</th>
                    <th class="px-6 py-4">Status</th>
                    <th class="px-6 py-4 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                <?php if (empty($products)): ?>
                    <tr>
                        <td colspan="11" class="px-6 py-8 text-center text-stone-400 text-sm">No items in the menu catalog. Click "+ Add New Product" to start.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($products as $prod): 
                        $margin = 0;
                        if ($prod['price'] > 0) {
                            $margin = (($prod['price'] - $prod['cost']) / $prod['price']) * 100;
                        }
                    ?>
                        <tr class="hover:bg-stone-50/50 transition-colors">
                            <td class="px-6 py-4">
                                <?php if ($prod['image_url']): ?>
                                    <img src="../<?php echo htmlspecialchars($prod['image_url']); ?>" class="w-12 h-12 object-cover rounded-lg border border-stone-100 shadow-sm">
                                <?php else: ?>
                                    <div class="w-12 h-12 bg-stone-50 rounded-lg border border-stone-100 flex items-center justify-center">
                                        <iconify-icon icon="lucide:image" class="text-stone-300"></iconify-icon>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4">
                                <span class="font-semibold text-stone-800 text-sm block"><?php echo htmlspecialchars($prod['name']); ?></span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex items-center bg-stone-100 text-stone-700 text-xs px-2.5 py-1 rounded-full font-medium">
                                    <?php echo htmlspecialchars($prod['category_name'] ?? 'Uncategorized'); ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 text-stone-600 text-sm"><?php echo htmlspecialchars($currencySymbol) . number_format($prod['cost'], 2); ?></td>
                            <td class="px-6 py-4 text-stone-800 font-bold text-sm"><?php echo htmlspecialchars($currencySymbol) . number_format($prod['price'], 2); ?></td>
                            <td class="px-6 py-4">
                                <span class="text-sm font-semibold <?php echo $margin >= 50 ? 'text-emerald-600' : 'text-stone-500'; ?>">
                                    <?php echo number_format($margin, 1); ?>%
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="text-xs text-stone-600"><?php echo $prod['sugar_pct'] > 0 ? $prod['sugar_pct'] . '%' : '-'; ?></span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="text-xs font-semibold text-stone-600"><?php echo !empty($prod['size']) ? $prod['size'] : '-'; ?></span>
                            </td>
                            <td class="px-6 py-4">
                                <?php if ($prod['track_stock']): ?>
                                    <span class="inline-flex items-center text-xs font-semibold px-2.5 py-1 rounded-full <?php echo $prod['stock'] > 10 ? 'bg-emerald-50 text-emerald-700 border border-emerald-250/50' : 'bg-amber-50 text-amber-700 border border-amber-250/50'; ?>">
                                        Stock: <?php echo $prod['stock']; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center text-xs font-semibold bg-stone-50 text-stone-400 border border-stone-150 px-2.5 py-1 rounded-full">
                                        Unlimited
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4">
                                <?php if ($prod['status'] == 1): ?>
                                    <span class="inline-flex items-center gap-1 bg-emerald-50 text-emerald-700 text-xs font-semibold px-2 py-0.5 rounded-full border border-emerald-100">
                                        <span class="w-1 h-1 rounded-full bg-emerald-500"></span> Available
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 bg-stone-100 text-stone-400 text-xs font-semibold px-2 py-0.5 rounded-full border border-stone-200">
                                        <span class="w-1 h-1 rounded-full bg-stone-400"></span> Disabled
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <div class="inline-flex gap-2">
                                    <button class="bg-stone-100 hover:bg-stone-200 text-stone-700 text-xs font-medium py-1.5 px-3 rounded-lg border border-stone-200 transition-all" 
                                            onclick='editProduct(<?php echo json_encode($prod); ?>)'>
                                        Edit
                                    </button>
                                    <button class="bg-red-50 hover:bg-red-100 text-red-600 text-xs font-medium py-1.5 px-3 rounded-lg border border-red-200 transition-all"
                                            onclick="confirmDeleteProduct(<?php echo $prod['id']; ?>, '<?php echo addslashes($prod['name']); ?>')">
                                        Delete
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Forms specifically triggered programmatically by sweetalert -->
<form id="delete-cat-form" action="menu.php" method="POST" class="hidden">
    <input type="hidden" name="action" value="delete_category">
    <input type="hidden" name="category_id" id="delete-cat-id">
</form>

<form id="delete-prod-form" action="menu.php" method="POST" class="hidden">
    <input type="hidden" name="action" value="delete_product">
    <input type="hidden" name="product_id" id="delete-prod-id">
</form>

<!-- Add/Edit Product Modal Overlay (Tailwind & jQuery animated) -->
<div class="fixed inset-0 bg-stone-950/60 backdrop-blur-sm z-50 flex items-center justify-center hidden opacity-0 transition-all duration-300" id="product-modal-container">
    <div class="bg-white w-full max-w-lg rounded-3xl border border-stone-200 shadow-2xl overflow-hidden transform scale-95 transition-all duration-300" id="product-modal-card">
        <!-- Modal Header -->
        <div class="px-6 py-5 border-b border-stone-100 flex items-center justify-between">
            <h3 class="font-heading text-lg font-bold text-stone-900" id="modal-title">Add New Product</h3>
            <button class="text-stone-400 hover:text-stone-600 text-xl focus:outline-none" onclick="closeProductModal()">
                <iconify-icon icon="lucide:x"></iconify-icon>
            </button>
        </div>
        
        <form action="menu.php" method="POST" enctype="multipart/form-data" class="space-y-4">
            <div class="p-6 space-y-4">
                <input type="hidden" name="action" value="save_product">
                <input type="hidden" name="product_id" id="form-product-id" value="0">
                
                <div class="flex gap-6">
                    <!-- Image Preview & Upload -->
                    <div class="flex flex-col items-center gap-3">
                        <div class="w-32 h-32 rounded-2xl bg-stone-100 border-2 border-dashed border-stone-200 flex items-center justify-center overflow-hidden relative group">
                            <img id="img-preview" src="" class="w-full h-full object-cover hidden">
                            <iconify-icon id="img-placeholder" icon="lucide:image" class="text-3xl text-stone-300"></iconify-icon>
                            <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                <iconify-icon icon="lucide:camera" class="text-white text-xl"></iconify-icon>
                            </div>
                            <input type="file" name="image" id="form-image" accept="image/*" class="absolute inset-0 opacity-0 cursor-pointer" onchange="previewImage(this)">
                        </div>
                        <span class="text-[10px] font-bold text-stone-400 uppercase tracking-widest">Product Image</span>
                    </div>

                    <div class="flex-1 space-y-4">
                        <!-- Product Name -->
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Product Name</label>
                            <input type="text" name="name" id="form-name" placeholder="e.g. Espresso, Almond Croissant" required
                                class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                        </div>

                        <!-- Category -->
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Category</label>
                            <select name="category_id" id="form-category-id" required
                                    class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <!-- Cost -->
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Base Cost (<?php echo htmlspecialchars($currencySymbol); ?>)</label>
                        <input type="number" step="0.01" name="cost" id="form-cost" placeholder="0.00" min="0" value="0.00"
                               class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none text-right">
                    </div>

                    <!-- Retail Price -->
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Retail Price (<?php echo htmlspecialchars($currencySymbol); ?>)</label>
                        <input type="number" step="0.01" name="price" id="form-price" placeholder="0.00" min="0" required
                               class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none text-right">
                    </div>
                </div>
                
                <div class="grid grid-cols-2 gap-4">
                    <!-- Sugar % -->
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Sugar %</label>
                        <input type="number" name="sugar_pct" id="form-sugar-pct" placeholder="0" min="0" max="100" value="0"
                               class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none text-right">
                    </div>

                    <!-- Size -->
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Size</label>
                        <select name="size" id="form-size"
                                class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                            <option value="">None</option>
                            <option value="S">S (Small)</option>
                            <option value="M">M (Medium)</option>
                            <option value="L">L (Large)</option>
                            <option value="XL">XL (Extra Large)</option>
                        </select>
                    </div>
                </div>

                <!-- Track Stock Toggle -->
                <div class="py-1 <?php echo !$inventoryEnabled ? 'opacity-50 pointer-events-none' : ''; ?>">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <input type="checkbox" name="track_stock" id="form-track-stock" class="w-4 h-4 rounded text-espresso-600 border-stone-300 focus:ring-espresso-500/30" <?php echo !$inventoryEnabled ? 'disabled' : ''; ?>>
                        <span class="text-sm font-medium text-stone-600">Track stock count for this item</span>
                        <?php if (!$inventoryEnabled): ?>
                            <span class="text-[10px] text-stone-400 ml-1">(Global inventory control is off)</span>
                        <?php endif; ?>
                    </label>
                </div>

                <!-- Stock Count input (conditional) -->
                <div class="space-y-1.5 hidden" id="stock-field-wrapper" <?php echo !$inventoryEnabled ? 'style="display:none !important"' : ''; ?>>
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Current Stock Qty</label>
                    <input type="number" name="stock" id="form-stock" placeholder="0" min="0" value="0" <?php echo !$inventoryEnabled ? 'disabled' : ''; ?>
                           class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none text-right">
                </div>

                <!-- Status -->
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Availability Status</label>
                    <select name="status" id="form-status"
                            class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                        <option value="1">Available (Show on register)</option>
                        <option value="0">Disabled (Hide from register)</option>
                    </select>
                </div>
            </div>
            
            <!-- Modal Footer -->
            <div class="px-6 py-4 bg-stone-50 border-t border-stone-100 flex justify-end gap-3">
                <button type="button" class="bg-white hover:bg-stone-100 text-stone-500 font-medium py-2 px-4 border border-stone-200 rounded-xl text-sm transition-all" onclick="closeProductModal()">
                    Cancel
                </button>
                <button type="submit" class="bg-espresso-700 hover:bg-espresso-600 text-white font-medium py-2 px-6 rounded-xl text-sm transition-all shadow-lg shadow-espresso-700/10">
                    Save Product
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Scripts for Modal Controls and Alerts -->
<script>
$(document).ready(function() {
    // Stock checkbox toggle watcher
    $('#form-track-stock').on('change', function() {
        toggleStockField();
    });
});

function toggleStockField() {
    if ($('#form-track-stock').is(':checked')) {
        $('#stock-field-wrapper').removeClass('hidden').addClass('flex flex-col');
    } else {
        $('#stock-field-wrapper').addClass('hidden').removeClass('flex flex-col');
    }
}

function previewImage(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            $('#img-preview').attr('src', e.target.result).removeClass('hidden');
            $('#img-placeholder').addClass('hidden');
        }
        reader.readAsDataURL(input.files[0]);
    }
}

function openProductModal() {
    $('#modal-title').text('Add New Product');
    $('#form-product-id').val(0);
    $('#form-name').val('');
    $('#form-category-id').val('');
    $('#form-cost').val('0.00');
    $('#form-price').val('');
    $('#form-track-stock').prop('checked', false);
    $('#form-stock').val(0);
    $('#form-sugar-pct').val(0);
    $('#form-size').val('');
    $('#form-status').val(1);
    $('#img-preview').attr('src', '').addClass('hidden');
    $('#img-placeholder').removeClass('hidden');
    $('#form-image').val('');
    toggleStockField();
    
    // Show Modal with fade animations
    $('#product-modal-container').removeClass('hidden').addClass('flex');
    setTimeout(function() {
        $('#product-modal-container').removeClass('opacity-0').addClass('opacity-100');
        $('#product-modal-card').removeClass('scale-95').addClass('scale-100');
    }, 50);
}

function closeProductModal() {
    $('#product-modal-card').removeClass('scale-100').addClass('scale-95');
    $('#product-modal-container').removeClass('opacity-100').addClass('opacity-0');
    setTimeout(function() {
        $('#product-modal-container').addClass('hidden').removeClass('flex');
    }, 300);
}

function editProduct(product) {
    $('#modal-title').text('Edit Product Details');
    $('#form-product-id').val(product.id);
    $('#form-name').val(product.name);
    $('#form-category-id').val(product.category_id);
    $('#form-cost').val(parseFloat(product.cost).toFixed(2));
    $('#form-price').val(parseFloat(product.price).toFixed(2));
    $('#form-track-stock').prop('checked', product.track_stock == 1);
    $('#form-stock').val(product.stock);
    $('#form-sugar-pct').val(product.sugar_pct || 0);
    $('#form-size').val(product.size || '');
    $('#form-status').val(product.status);
    
    if (product.image_url) {
        $('#img-preview').attr('src', '../' + product.image_url).removeClass('hidden');
        $('#img-placeholder').addClass('hidden');
    } else {
        $('#img-preview').attr('src', '').addClass('hidden');
        $('#img-placeholder').removeClass('hidden');
    }
    $('#form-image').val('');
    toggleStockField();
    
    // Show Modal with fade animations
    $('#product-modal-container').removeClass('hidden').addClass('flex');
    setTimeout(function() {
        $('#product-modal-container').removeClass('opacity-0').addClass('opacity-100');
        $('#product-modal-card').removeClass('scale-95').addClass('scale-100');
    }, 50);
}

function confirmDeleteCategory(catId, catName) {
    Swal.fire({
        title: 'Delete Category?',
        text: `Are you sure you want to delete "${catName}"? This will clear the category from all products under it.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ab6c4a',
        cancelButtonColor: '#78716c',
        confirmButtonText: 'Yes, Delete',
        background: '#1c1917',
        color: '#f5f5f4'
    }).then((result) => {
        if (result.isConfirmed) {
            $('#delete-cat-id').val(catId);
            $('#delete-cat-form').submit();
        }
    });
}

function confirmDeleteProduct(prodId, prodName) {
    Swal.fire({
        title: 'Delete Product?',
        text: `Are you sure you want to delete "${prodName}" from the menu catalog?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ab6c4a',
        cancelButtonColor: '#78716c',
        confirmButtonText: 'Yes, Delete',
        background: '#1c1917',
        color: '#f5f5f4'
    }).then((result) => {
        if (result.isConfirmed) {
            $('#delete-prod-id').val(prodId);
            $('#delete-prod-form').submit();
        }
    });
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
