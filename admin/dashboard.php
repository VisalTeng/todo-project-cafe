<?php
// admin/dashboard.php
require_once __DIR__ . '/header.php';

// Date range selection (defaults to today)
$start_date = $_GET['start_date'] ?? date('Y-m-d');
$end_date = $_GET['end_date'] ?? date('Y-m-d');

$start_datetime = $start_date . ' 00:00:00';
$end_datetime = $end_date . ' 23:59:59';
try {
    // 1. Sales Summary Metrics
    $stmtSummary = $db->prepare("
        SELECT 
            COUNT(id) as total_orders,
            SUM(total_amount) as gross_sales,
            SUM(discount_amount) as total_discounts,
            SUM(tax_amount) as total_tax,
            SUM(grand_total) as net_sales
        FROM orders 
        WHERE status = 'completed' 
          AND created_at BETWEEN ? AND ?
    ");
    $stmtSummary->execute([$start_datetime, $end_datetime]);
    $summary = $stmtSummary->fetch();
    
    $totalOrders = $summary['total_orders'] ?: 0;
    $grossSales = $summary['gross_sales'] ?: 0;
    $totalDiscounts = $summary['total_discounts'] ?: 0;
    $totalTax = $summary['total_tax'] ?: 0;
    $netSales = $summary['net_sales'] ?: 0;
    
    // Average Order Value (AOV)
    $aov = $totalOrders > 0 ? ($netSales / $totalOrders) : 0;
    
    // 2. Cost of Goods Sold (COGS) & Profit Margin
    $stmtCost = $db->prepare("
        SELECT SUM(oi.cost * oi.quantity) as total_cost
        FROM order_items oi
        INNER JOIN orders o ON oi.order_id = o.id
        WHERE o.status = 'completed'
          AND o.created_at BETWEEN ? AND ?
    ");
    $stmtCost->execute([$start_datetime, $end_datetime]);
    $totalCost = $stmtCost->fetchColumn() ?: 0.0;
    
    $grossProfit = $netSales - $totalCost;
    $profitMargin = $netSales > 0 ? (($grossProfit / $netSales) * 100) : 0;

    // 3. Payment Methods Distribution
    $stmtPayments = $db->prepare("
        SELECT payment_method, COUNT(id) as count, SUM(grand_total) as total
        FROM orders
        WHERE status = 'completed'
          AND created_at BETWEEN ? AND ?
        GROUP BY payment_method
    ");
    $stmtPayments->execute([$start_datetime, $end_datetime]);
    $payments = $stmtPayments->fetchAll();
    
    // 4. Top Selling Products (Dashboard Preview)
    $stmtTopProducts = $db->prepare("
        SELECT 
            product_name, 
            SUM(quantity) as qty_sold, 
            SUM(subtotal) as total_revenue,
            SUM(cost * quantity) as total_item_cost
        FROM order_items oi
        INNER JOIN orders o ON oi.order_id = o.id
        WHERE o.status = 'completed'
          AND o.created_at BETWEEN ? AND ?
        GROUP BY product_name
        ORDER BY qty_sold DESC
        LIMIT 10
    ");
    $stmtTopProducts->execute([$start_datetime, $end_datetime]);
    $topProducts = $stmtTopProducts->fetchAll();
    
    // 5. Shift Audits (Last 10 shifts)
    $shifts = $db->query("
        SELECT s.*, u.name as cashier_name
        FROM shifts s
        INNER JOIN users u ON s.user_id = u.id
        ORDER BY s.start_time DESC
        LIMIT 10
    ")->fetchAll();

    // 6. Detailed Sales By Product Report
    $stmtProductSales = $db->prepare("
        SELECT 
            oi.product_name, 
            c.name as category_name,
            SUM(oi.quantity) as qty_sold, 
            oi.price as retail_price,
            oi.cost as product_cost,
            SUM(oi.subtotal) as total_revenue,
            SUM(oi.cost * oi.quantity) as total_cost
        FROM order_items oi
        INNER JOIN orders o ON oi.order_id = o.id
        LEFT JOIN products p ON oi.product_id = p.id
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE o.status = 'completed'
          AND o.created_at BETWEEN ? AND ?
        GROUP BY oi.product_name, oi.price, oi.cost
        ORDER BY qty_sold DESC
    ");
    $stmtProductSales->execute([$start_datetime, $end_datetime]);
    $productSales = $stmtProductSales->fetchAll();
    
} catch (PDOException $e) {
    die("Error gathering report data: " . $e->getMessage());
}
?>

<!-- Section Header -->
<div class="flex flex-col xl:flex-row justify-between items-start xl:items-center gap-4 mb-8">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-stone-900 font-heading">Business Insights</h1>
        <p class="text-sm text-stone-500 mt-1">Review sales stats, calculate profit margins, and inspect checkout drawers.</p>
    </div>
    
    <!-- Date Filter Form -->
    <form action="dashboard.php" method="GET" class="flex flex-wrap items-center gap-3 bg-white border border-stone-200 p-3 rounded-2xl shadow-sm">
        <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-stone-400 uppercase tracking-wider">From</span>
            <input type="date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>"
                   class="bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-850 text-xs rounded-xl px-3 py-1.5 outline-none transition-all">
        </div>
        <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-stone-400 uppercase tracking-wider">To</span>
            <input type="date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>"
                   class="bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-850 text-xs rounded-xl px-3 py-1.5 outline-none transition-all">
        </div>
        <div class="flex gap-2">
            <button type="submit" class="bg-espresso-700 hover:bg-espresso-600 text-white font-medium text-xs py-2 px-4 rounded-xl transition-all shadow-sm">
                Filter
            </button>
            <a href="dashboard.php?start_date=<?php echo date('Y-m-d'); ?>&end_date=<?php echo date('Y-m-d'); ?>" 
               class="bg-stone-100 hover:bg-stone-200 text-stone-700 font-medium text-xs py-2 px-4 rounded-xl transition-all border border-stone-200">
                Today
            </a>
        </div>
    </form>
</div>

<!-- Tab Navigation Header -->
<div class="flex border-b border-stone-200 mb-8 bg-white p-2 rounded-2xl shadow-sm">
    <button type="button" class="flex-1 py-3 text-center text-xs font-bold uppercase tracking-wider text-espresso-700 border-b-2 border-espresso-600 focus:outline-none dashboard-tab-btn" data-tab="overview">
        <iconify-icon icon="lucide:layout-dashboard" class="inline text-sm mr-1.5"></iconify-icon>
        Summary Overview
    </button>
    <button type="button" class="flex-1 py-3 text-center text-xs font-bold uppercase tracking-wider text-stone-400 hover:text-stone-700 focus:outline-none dashboard-tab-btn" data-tab="productsales">
        <iconify-icon icon="lucide:shopping-bag" class="inline text-sm mr-1.5"></iconify-icon>
        Sales By Product
    </button>
</div>

<!-- TAB 1: SUMMARY OVERVIEW -->
<div id="tab-content-overview" class="dashboard-tab-content space-y-8">
    <!-- Statistical Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
        <div class="bg-white border border-stone-250/50 rounded-2xl p-6 shadow-sm flex flex-col justify-between relative overflow-hidden">
            <div class="absolute -top-6 -right-6 w-24 h-24 bg-espresso-500/5 rounded-full blur-xl"></div>
            <div>
                <span class="text-stone-400 text-xs font-semibold uppercase tracking-wider block">Total Sales Tickets</span>
                <span class="text-3xl font-bold text-stone-850 font-heading block mt-2"><?php echo $totalOrders; ?></span>
            </div>
            <p class="text-[11px] text-stone-400 mt-4 leading-normal">Completed invoices in defined range.</p>
        </div>

        <div class="bg-white border border-stone-250/50 rounded-2xl p-6 shadow-sm flex flex-col justify-between relative overflow-hidden">
            <div class="absolute -top-6 -right-6 w-24 h-24 bg-emerald-500/5 rounded-full blur-xl"></div>
            <div>
                <span class="text-stone-400 text-xs font-semibold uppercase tracking-wider block">Net Revenue</span>
                <span class="text-3xl font-bold text-stone-850 font-heading block mt-2"><?php echo htmlspecialchars($currencySymbol) . number_format($netSales, 2); ?></span>
            </div>
            <p class="text-[11px] text-stone-400 mt-4 leading-normal">Tax and discounts applied.</p>
        </div>

        <div class="bg-white border border-stone-250/50 rounded-2xl p-6 shadow-sm flex flex-col justify-between relative overflow-hidden">
            <div class="absolute -top-6 -right-6 w-24 h-24 bg-amber-500/5 rounded-full blur-xl"></div>
            <div>
                <span class="text-stone-400 text-xs font-semibold uppercase tracking-wider block">Base Item Cost (COGS)</span>
                <span class="text-3xl font-bold text-stone-850 font-heading block mt-2"><?php echo htmlspecialchars($currencySymbol) . number_format($totalCost, 2); ?></span>
            </div>
            <p class="text-[11px] text-stone-400 mt-4 leading-normal">Sum of menu cost inputs.</p>
        </div>

        <div class="bg-espresso-950 text-white rounded-2xl p-6 shadow-md flex flex-col justify-between relative overflow-hidden">
            <div class="absolute -top-6 -right-6 w-24 h-24 bg-white/5 rounded-full blur-xl"></div>
            <div>
                <span class="text-espresso-300 text-xs font-semibold uppercase tracking-wider block">Gross Profit</span>
                <span class="text-3xl font-bold text-white font-heading block mt-2"><?php echo htmlspecialchars($currencySymbol) . number_format($grossProfit, 2); ?></span>
            </div>
            <p class="text-[11px] text-espresso-200 mt-4 leading-normal font-semibold">
                Profit Margin: <?php echo number_format($profitMargin, 1); ?>%
            </p>
        </div>
    </div>

    <!-- Payments breakdown and preview items -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        <!-- Payment Breakdown -->
        <div class="bg-white border border-stone-250/50 rounded-2xl shadow-sm overflow-hidden flex flex-col justify-between h-fit">
            <div>
                <div class="px-6 py-5 border-b border-stone-150/80 flex items-center gap-2">
                    <iconify-icon icon="lucide:credit-card" class="text-xl text-espresso-500"></iconify-icon>
                    <h4 class="font-heading text-lg font-bold text-stone-850">Payment Methods</h4>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-stone-50 text-stone-500 text-xs font-semibold uppercase border-b border-stone-100">
                                <th class="px-6 py-4">Method</th>
                                <th class="px-6 py-4">Tickets count</th>
                                <th class="px-6 py-4 text-right">Sum</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100 text-sm">
                            <?php if (empty($payments)): ?>
                                <tr>
                                    <td colspan="3" class="px-6 py-6 text-center text-stone-400">No transactions recorded.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($payments as $pay): ?>
                                    <tr class="hover:bg-stone-50/50">
                                        <td class="px-6 py-4 font-semibold text-stone-700 uppercase"><?php echo htmlspecialchars($pay['payment_method']); ?></td>
                                        <td class="px-6 py-4 text-stone-550"><?php echo $pay['count']; ?></td>
                                        <td class="px-6 py-4 text-right font-bold text-stone-800"><?php echo htmlspecialchars($currencySymbol) . number_format($pay['total'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="p-6 bg-stone-50/60 border-t border-stone-100 space-y-2 text-xs text-stone-500">
                <div class="flex justify-between">
                    <span>Total discounts given:</span>
                    <span class="font-semibold text-stone-700">-<?php echo htmlspecialchars($currencySymbol) . number_format($totalDiscounts, 2); ?></span>
                </div>
                <div class="flex justify-between">
                    <span>Total tax collected:</span>
                    <span class="font-semibold text-stone-700"><?php echo htmlspecialchars($currencySymbol) . number_format($totalTax, 2); ?></span>
                </div>
                <div class="flex justify-between">
                    <span>Average order ticket:</span>
                    <span class="font-semibold text-stone-700"><?php echo htmlspecialchars($currencySymbol) . number_format($aov, 2); ?></span>
                </div>
            </div>
        </div>

        <!-- Top Selling Preview -->
        <div class="bg-white border border-stone-250/50 rounded-2xl shadow-sm overflow-hidden h-fit">
            <div class="px-6 py-5 border-b border-stone-150/80 flex items-center gap-2">
                <iconify-icon icon="lucide:star" class="text-xl text-espresso-500"></iconify-icon>
                <h4 class="font-heading text-lg font-bold text-stone-850">Top 10 Selling Products</h4>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-stone-50 text-stone-500 text-xs font-semibold uppercase border-b border-stone-100">
                            <th class="px-6 py-4">Menu Item</th>
                            <th class="px-6 py-4">Quantity Sold</th>
                            <th class="px-6 py-4 text-right">Gross Sales</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100 text-sm">
                        <?php if (empty($topProducts)): ?>
                            <tr>
                                <td colspan="3" class="px-6 py-6 text-center text-stone-400">No product sales statistics.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($topProducts as $item): ?>
                                <tr class="hover:bg-stone-50/50">
                                    <td class="px-6 py-4 font-semibold text-stone-700"><?php echo htmlspecialchars($item['product_name']); ?></td>
                                    <td class="px-6 py-4 text-stone-550"><?php echo $item['qty_sold']; ?> units</td>
                                    <td class="px-6 py-4 text-right font-bold text-stone-800"><?php echo htmlspecialchars($currencySymbol) . number_format($item['total_revenue'], 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Shift Logs -->
    <div class="bg-white border border-stone-250/50 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-5 border-b border-stone-150/80 flex items-center gap-2">
            <iconify-icon icon="lucide:book-open" class="text-xl text-espresso-500"></iconify-icon>
            <h4 class="font-heading text-lg font-bold text-stone-850">Cash Drawer shift logs (Last 10 shifts)</h4>
        </div>
        
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-stone-50 text-stone-500 text-xs font-semibold uppercase border-b border-stone-100">
                        <th class="px-6 py-4">Shift ID</th>
                        <th class="px-6 py-4">Cashier</th>
                        <th class="px-6 py-4">Opened</th>
                        <th class="px-6 py-4">Closed</th>
                        <th class="px-6 py-4">Starting cash</th>
                        <th class="px-6 py-4">Expected closing</th>
                        <th class="px-6 py-4">Actual counted</th>
                        <th class="px-6 py-4">Discrepancy</th>
                        <th class="px-6 py-4">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100 text-sm">
                    <?php if (empty($shifts)): ?>
                        <tr>
                            <td colspan="9" class="px-6 py-6 text-center text-stone-400">No registers shifts recorded.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($shifts as $shift): 
                            $cashSales = 0;
                            if ($shift['id']) {
                                $stmtCashSales = $db->prepare("
                                    SELECT SUM(grand_total) 
                                    FROM orders 
                                    WHERE shift_id = ? AND payment_method = 'cash' AND status = 'completed'
                                ");
                                $stmtCashSales->execute([$shift['id']]);
                                $cashSales = $stmtCashSales->fetchColumn() ?: 0.0;
                            }
                            $expectedCash = $shift['starting_cash'] + $cashSales;
                            $diff = $shift['ending_cash'] !== null ? ($shift['actual_cash'] - $expectedCash) : 0;
                        ?>
                            <tr class="hover:bg-stone-50/50 transition-colors">
                                <td class="px-6 py-4">
                                    <code class="text-xs font-mono text-stone-500 font-bold">#<?php echo $shift['id']; ?></code>
                                </td>
                                <td class="px-6 py-4 font-semibold text-stone-750"><?php echo htmlspecialchars($shift['cashier_name']); ?></td>
                                <td class="px-6 py-4 text-xs text-stone-400"><?php echo date('Y-m-d H:i', strtotime($shift['start_time'])); ?></td>
                                <td class="px-6 py-4 text-xs text-stone-400">
                                    <?php echo $shift['end_time'] ? date('Y-m-d H:i', strtotime($shift['end_time'])) : '-'; ?>
                                </td>
                                <td class="px-6 py-4 text-stone-600"><?php echo htmlspecialchars($currencySymbol) . number_format($shift['starting_cash'], 2); ?></td>
                                <td class="px-6 py-4 text-stone-600"><?php echo htmlspecialchars($currencySymbol) . number_format($expectedCash, 2); ?></td>
                                <td class="px-6 py-4 text-stone-750 font-semibold">
                                    <?php echo $shift['ending_cash'] !== null ? htmlspecialchars($currencySymbol) . number_format($shift['actual_cash'], 2) : '-'; ?>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if ($shift['ending_cash'] !== null): ?>
                                        <span class="font-bold text-sm <?php echo $diff == 0 ? 'text-emerald-600' : ($diff > 0 ? 'text-blue-600' : 'text-red-500'); ?>">
                                            <?php echo $diff >= 0 ? '+' : ''; ?><?php echo htmlspecialchars($currencySymbol) . number_format($diff, 2); ?>
                                        </span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if ($shift['status'] === 'open'): ?>
                                        <span class="inline-flex items-center gap-1 bg-emerald-50 text-emerald-700 text-xs font-semibold px-2 py-0.5 rounded-full border border-emerald-100">
                                            Open
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1 bg-stone-100 text-stone-400 text-xs font-semibold px-2 py-0.5 rounded-full border border-stone-200">
                                            Closed
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TAB 2: PRODUCT SALES REPORT -->
<div id="tab-content-productsales" class="dashboard-tab-content space-y-8 hidden">
    <div class="bg-white border border-stone-250/50 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-5 border-b border-stone-150/80 flex items-center gap-2">
            <iconify-icon icon="lucide:shopping-bag" class="text-xl text-espresso-500"></iconify-icon>
            <h4 class="font-heading text-lg font-bold text-stone-850">Detailed Product Sales Audit</h4>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-stone-50 text-stone-500 text-xs font-semibold uppercase border-b border-stone-100">
                        <th class="px-6 py-4">Product Name</th>
                        <th class="px-6 py-4">Category</th>
                        <th class="px-6 py-4 text-center">Qty Sold</th>
                        <th class="px-6 py-4">Retail Price</th>
                        <th class="px-6 py-4">Total Revenue</th>
                        <th class="px-6 py-4">Total Cost</th>
                        <th class="px-6 py-4">Net Profit</th>
                        <th class="px-6 py-4 text-right">Profit Margin</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100 text-sm">
                    <?php if (empty($productSales)): ?>
                        <tr>
                            <td colspan="8" class="px-6 py-8 text-center text-stone-450 text-sm">No menu item sales recorded in selected date range.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($productSales as $row): 
                            $cogs = floatval($row['total_cost'] ?: 0.0);
                            $rev = floatval($row['total_revenue'] ?: 0.0);
                            $profit = $rev - $cogs;
                            $margin = $rev > 0 ? ($profit / $rev) * 100 : 0.0;
                        ?>
                            <tr class="hover:bg-stone-50/50 transition-colors">
                                <td class="px-6 py-4 font-semibold text-stone-800"><?php echo htmlspecialchars($row['product_name']); ?></td>
                                <td class="px-6 py-4">
                                    <span class="bg-stone-100 text-stone-600 text-xs px-2.5 py-1 rounded-full font-medium">
                                        <?php echo htmlspecialchars($row['category_name'] ?? 'Uncategorized'); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center font-bold text-stone-750"><?php echo $row['qty_sold']; ?></td>
                                <td class="px-6 py-4 text-stone-500"><?php echo htmlspecialchars($currencySymbol) . number_format($row['retail_price'], 2); ?></td>
                                <td class="px-6 py-4 text-stone-850 font-bold"><?php echo htmlspecialchars($currencySymbol) . number_format($rev, 2); ?></td>
                                <td class="px-6 py-4 text-stone-500"><?php echo htmlspecialchars($currencySymbol) . number_format($cogs, 2); ?></td>
                                <td class="px-6 py-4 text-emerald-600 font-bold"><?php echo htmlspecialchars($currencySymbol) . number_format($profit, 2); ?></td>
                                <td class="px-6 py-4 text-right font-semibold text-stone-600"><?php echo number_format($margin, 1); ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    // Dashboard jQuery Tabs logic
    $('.dashboard-tab-btn').on('click', function() {
        const tab = $(this).data('tab');
        
        // Update tabs styling active indicators
        $('.dashboard-tab-btn').removeClass('text-espresso-700 border-b-2 border-espresso-600').addClass('text-stone-400');
        $(this).removeClass('text-stone-400').addClass('text-espresso-700 border-b-2 border-espresso-600');
        
        // Hide all blocks & fade in active one
        $('.dashboard-tab-content').addClass('hidden');
        $(`#tab-content-${tab}`).removeClass('hidden').addClass('animate__animated animate__fadeIn animate__faster');
    });
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
