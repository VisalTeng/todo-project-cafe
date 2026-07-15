<?php
// pos.php

require_once __DIR__ . '/config/database.php';

session_start();

// Redirect to login if session does not exist
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$isAdmin = ($_SESSION['role'] === 'admin');
$cashierName = $_SESSION['name'];

// Fetch store name from settings
try {
    $stmtStore = $db->prepare("SELECT value FROM settings WHERE key = 'store_name' LIMIT 1");
    $stmtStore->execute();
    $storeName = $stmtStore->fetchColumn() ?: 'The Sal Cafe';
} catch (PDOException $e) {
    $storeName = 'The Sal Cafe';
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-stone-100 select-none">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title id="pos-page-title"><?php echo htmlspecialchars($storeName); ?> - POS Register</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        espresso: {
                            50: '#fcfaf9',
                            100: '#f7f2ef',
                            200: '#ebdcd3',
                            300: '#dfc6b8',
                            400: '#c59981',
                            500: '#ab6c4a',
                            600: '#9a6142',
                            700: '#805137',
                            800: '#66412c',
                            900: '#533524',
                            950: '#2d1c13',
                        },
                        matcha: {
                            50: '#f5f7f5',
                            100: '#ebefea',
                            200: '#cedad0',
                            300: '#b2c4b5',
                            400: '#799a80',
                            500: '#406f4b',
                            600: '#3a6443',
                            700: '#305338',
                            800: '#26432d',
                            900: '#1f3624',
                        }
                    }
                }
            }
        }
    </script>
    <!-- Iconify -->
    <script src="https://code.iconify.design/iconify-icon/1.0.7/iconify-icon.min.js"></script>
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <!-- Shared Styles -->
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/pos.css">
    <style>
        @media print {
            @page {
                size: 80mm auto;
                margin: 0;
            }
            body * { visibility: hidden !important; }
            #receipt-print-area, #receipt-print-area * { 
                visibility: visible !important; 
                display: block !important;
            }
            #receipt-print-area {
                position: absolute;
                left: 0;
                top: 0;
                width: 72mm;
                font-family: 'Courier New', Courier, monospace;
                font-size: 12px;
                line-height: 1.3;
                white-space: pre;
                padding: 4mm;
                margin: 0;
                background: white;
                color: black;
            }
        }
    </style>
</head>
<body class="h-full flex flex-col overflow-hidden text-stone-800">

    <!-- POS Top Header -->
    <header class="h-16 bg-espresso-950 border-b-2 border-espresso-700/60 flex items-center justify-between px-6 flex-shrink-0 z-10 text-white shadow-md">
        <div class="flex items-center gap-2">
            <iconify-icon icon="lucide:coffee" class="text-2xl text-espresso-400 animate-pulse"></iconify-icon>
            <span id="pos-store-name" class="font-heading text-lg font-bold tracking-wide"><?php echo htmlspecialchars($storeName); ?> POS</span>
        </div>
        
        <div class="flex items-center gap-4">
            <!-- Active Cashier & Shift status info -->
            <div class="flex items-center gap-3">
                <span id="shift-info-display" class="bg-espresso-900 border border-espresso-800 text-espresso-300 text-xs font-semibold px-3 py-1.5 rounded-xl flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-espresso-400"></span> Loading register...
                </span>
            </div>
            
            <!-- Shift Reports & Reprint -->
            <button id="pos-reports-btn" class="bg-espresso-700 hover:bg-espresso-600 text-white font-medium text-xs py-2 px-4 rounded-xl border border-espresso-800 shadow-sm transition-all hidden" 
                    onclick="openShiftSalesModal()">
                <iconify-icon icon="lucide:file-text" class="inline text-sm mr-1"></iconify-icon>
                <span>Shift Reports & Reprint</span>
            </button>
            
            <!-- Close Register / End Day -->
            <button id="close-shift-btn" class="bg-red-700 hover:bg-red-650 text-white font-medium text-xs py-2 px-4 rounded-xl border border-red-800 shadow-sm transition-all hidden" 
                    onclick="triggerCloseShift()">
                <iconify-icon icon="lucide:door-closed" class="inline text-sm mr-1"></iconify-icon>
                <span>End Day / Close Shift</span>
            </button>
            
            <!-- Open Register -->
            <button id="open-shift-btn" class="bg-espresso-600 hover:bg-espresso-500 text-white font-medium text-xs py-2 px-4 rounded-xl shadow-sm transition-all hidden" 
                    onclick="openShiftModal()">
                <iconify-icon icon="lucide:door-open" class="inline text-sm mr-1"></iconify-icon>
                <span>Open Shift</span>
            </button>
            
            <?php if ($isAdmin): ?>
                <a href="admin/dashboard.php" class="bg-stone-900 hover:bg-stone-850 text-stone-300 text-xs py-2 px-4 border border-stone-800 rounded-xl transition-all font-medium">
                    Backend Panel
                </a>
            <?php endif; ?>
            
            <a href="logout.php" class="bg-red-950/20 hover:bg-red-950/40 text-red-400 text-xs py-2 px-3 border border-red-950/50 rounded-xl transition-all font-medium">
                Logout
            </a>
        </div>
    </header>

    <!-- Split Pane Workspace Layout -->
    <div class="flex-1 flex flex-col lg:flex-row overflow-hidden">
        
        <!-- Left Pane: Catalog Products (col-span-8) -->
        <main class="flex-1 flex flex-col bg-stone-100 p-6 overflow-hidden">
            <!-- Search & Filter bar -->
            <div class="relative mb-4">
                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-stone-400 pointer-events-none">
                    <iconify-icon icon="lucide:search" class="text-lg"></iconify-icon>
                </div>
                <input type="text" id="search-input" placeholder="Search drinks, pastries, breakfast items..."
                       class="w-full bg-white border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-2xl pl-10 pr-4 py-3 text-sm placeholder-stone-400 shadow-sm transition-all outline-none">
            </div>
            
            <!-- Horizontal scroll of category tabs -->
            <div class="flex gap-2 overflow-x-auto pb-2.5 mb-4 scrollbar-none flex-shrink-0" id="categories-container">
                <!-- Injected via AJAX on init -->
            </div>
            
            <!-- Grid list of products -->
            <div class="flex-1 overflow-y-auto pr-1">
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5 gap-4" id="products-grid">
                    <!-- Injected via AJAX on init -->
                </div>
            </div>
        </main>
        
        <!-- Right Pane: Active invoice panel (col-span-4) -->
        <aside class="w-full lg:w-96 bg-white border-t lg:border-t-0 lg:border-l border-stone-200 flex flex-col flex-shrink-0 shadow-xl relative z-10">
            <div class="px-5 py-4 border-b border-stone-150 flex items-center justify-between flex-shrink-0">
                <div class="flex items-center gap-1.5">
                    <iconify-icon icon="lucide:shopping-bag" class="text-xl text-espresso-600"></iconify-icon>
                    <span class="font-semibold text-stone-800">Current Order</span>
                </div>
                <button class="bg-stone-50 hover:bg-stone-100 text-stone-550 border border-stone-200 text-xs font-semibold py-1 px-3 rounded-lg transition-all" 
                        onclick="clearCart()">
                    Reset
                </button>
            </div>
            
            <!-- Cart items viewport -->
            <div class="flex-1 overflow-y-auto px-5 py-4 space-y-4" id="cart-items-container">
                <div class="flex flex-col items-center justify-center text-center text-stone-400 py-12">
                    <iconify-icon icon="lucide:shopping-cart" class="text-4xl text-stone-300 mb-2"></iconify-icon>
                    <p class="text-xs">Ticket is empty.</p>
                </div>
            </div>
            
            <!-- Checkout calculations footer -->
            <div class="p-5 border-t border-stone-200 bg-stone-50/60 space-y-3 flex-shrink-0">
                <div class="flex justify-between text-xs text-stone-500">
                    <span>Subtotal</span>
                    <span class="font-semibold text-stone-700" id="summary-subtotal">$0.00</span>
                </div>
                <div class="flex justify-between text-xs text-stone-500">
                    <span class="flex items-center gap-1">
                        Discount 
                        <a href="#" onclick="triggerDiscount()" class="text-espresso-600 hover:text-espresso-700 underline font-semibold">(Edit)</a>
                    </span>
                    <span class="font-semibold text-stone-700" id="summary-discount">-$0.00</span>
                </div>
                <div class="flex justify-between text-xs text-stone-500">
                    <span>Sales Tax</span>
                    <span class="font-semibold text-stone-700" id="summary-tax">$0.00</span>
                </div>
                
                <div class="flex justify-between items-center pt-3 border-t border-stone-200 text-stone-800">
                    <span class="text-sm font-semibold">Total Due</span>
                    <span class="text-2xl font-bold font-heading text-espresso-700" id="summary-grand-total">$0.00</span>
                </div>
                
                <button class="w-full bg-espresso-700 hover:bg-espresso-600 text-white font-bold py-3.5 px-4 rounded-xl shadow-lg shadow-espresso-700/10 transition-all transform hover:-translate-y-0.5 mt-2 text-sm uppercase tracking-wider" 
                        onclick="triggerCheckout()">
                    Pay & Checkout
                </button>
            </div>
        </aside>
    </div>

    <!-- Modals Layout Area (Tailwind & jQuery overlays) -->
    
    <!-- 1. Open Shift Modal -->
    <div class="fixed inset-0 bg-stone-950/60 backdrop-blur-sm z-50 flex items-center justify-center hidden opacity-0 transition-all duration-300" id="open-shift-modal">
        <div class="bg-white w-full max-w-sm rounded-3xl border border-stone-200 shadow-2xl overflow-hidden transform scale-95 transition-all duration-300" id="open-shift-modal-card">
            <div class="px-6 py-5 border-b border-stone-100 flex items-center gap-2">
                <iconify-icon icon="lucide:door-open" class="text-xl text-espresso-600"></iconify-icon>
                <h3 class="font-heading text-lg font-bold text-stone-900">Open Cash Register</h3>
            </div>
            <form onsubmit="submitOpenShift(event)">
                <div class="p-6 space-y-4">
                    <p class="text-xs text-stone-400 leading-normal">Count and input the starting cash float inside the cash drawer to open the POS shift.</p>
                    
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Starting Cash float</label>
                        <input type="number" step="0.01" id="starting-cash-input" placeholder="0.00" value="100.00" required min="0"
                               class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-850 rounded-xl px-4 py-2.5 text-sm transition-all outline-none text-right font-bold">
                    </div>
                    
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Register Notes</label>
                        <textarea id="open-notes-input" placeholder="e.g. Standard morning shift float" rows="2"
                                  class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-850 rounded-xl px-4 py-2.5 text-sm transition-all outline-none"></textarea>
                    </div>
                </div>
                <div class="px-6 py-4 bg-stone-50 border-t border-stone-100">
                    <button type="submit" class="w-full bg-espresso-700 hover:bg-espresso-600 text-white font-semibold py-2.5 rounded-xl text-sm transition-all shadow-lg shadow-espresso-700/10">
                        Open register shift
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- 2. Close Shift Modal -->
    <div class="fixed inset-0 bg-stone-950/60 backdrop-blur-sm z-50 flex items-center justify-center hidden opacity-0 transition-all duration-300" id="close-shift-modal">
        <div class="bg-white w-full max-w-sm rounded-3xl border border-stone-200 shadow-2xl overflow-hidden transform scale-95 transition-all duration-300" id="close-shift-modal-card">
            <div class="px-6 py-5 border-b border-stone-100 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <iconify-icon icon="lucide:door-closed" class="text-xl text-red-500"></iconify-icon>
                    <h3 class="font-heading text-lg font-bold text-stone-900">Close out Shift (End Day)</h3>
                </div>
                <button type="button" class="text-stone-400 hover:text-stone-600 text-xl focus:outline-none" onclick="closeCloseShiftModal()">
                    <iconify-icon icon="lucide:x"></iconify-icon>
                </button>
            </div>
            <form onsubmit="submitCloseShift(event)">
                <div class="p-6 space-y-4">
                    <p class="text-xs text-stone-400 leading-normal">Please audit the physical cash counted in the drawer to register end-day totals.</p>
                    
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Actual Cash Counted</label>
                        <input type="number" step="0.01" id="actual-cash-input" placeholder="0.00" required min="0"
                               class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-850 rounded-xl px-4 py-2.5 text-sm transition-all outline-none text-right font-bold text-red-650">
                    </div>
                    
                    <div class="space-y-1.5">
                        <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Drawer Notes</label>
                        <textarea id="close-notes-input" placeholder="e.g. Balanced drawer count" rows="2"
                                  class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-850 rounded-xl px-4 py-2.5 text-sm transition-all outline-none"></textarea>
                    </div>
                </div>
                <div class="px-6 py-4 bg-stone-50 border-t border-stone-100 flex justify-end gap-3">
                    <button type="button" class="bg-white hover:bg-stone-100 text-stone-500 font-medium py-2 px-4 border border-stone-200 rounded-xl text-sm transition-all" onclick="closeCloseShiftModal()">
                        Cancel
                    </button>
                    <button type="submit" class="bg-red-650 hover:bg-red-500 text-white font-semibold py-2 px-6 rounded-xl text-sm transition-all shadow-lg">
                        Confirm End Shift
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- 3. Discount Picker Modal -->
    <div class="fixed inset-0 bg-stone-950/60 backdrop-blur-sm z-50 flex items-center justify-center hidden opacity-0 transition-all duration-300" id="discount-modal">
        <div class="bg-white w-full max-w-xs rounded-3xl border border-stone-200 shadow-2xl overflow-hidden transform scale-95 transition-all duration-300" id="discount-modal-card">
            <div class="px-6 py-5 border-b border-stone-100 flex items-center justify-between">
                <h3 class="font-heading text-base font-bold text-stone-900">Apply Discount</h3>
                <button type="button" class="text-stone-400 hover:text-stone-600 text-xl focus:outline-none" onclick="closeDiscountModal()">
                    <iconify-icon icon="lucide:x"></iconify-icon>
                </button>
            </div>
            <div class="p-6 space-y-4">
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Discount Type</label>
                    <select id="discount-type-select"
                            class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-850 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                        <option value="percent">Percentage (%)</option>
                        <option value="fixed">Fixed cash discount</option>
                    </select>
                </div>
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Value</label>
                    <input type="number" id="discount-val-input" placeholder="0" min="0"
                           class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-850 rounded-xl px-4 py-2.5 text-sm transition-all outline-none text-right font-bold">
                </div>
            </div>
            <div class="px-6 py-4 bg-stone-50 border-t border-stone-100 flex justify-end gap-3">
                <button type="button" class="bg-white hover:bg-stone-100 text-stone-500 font-medium py-2 px-4 border border-stone-200 rounded-xl text-sm transition-all" onclick="closeDiscountModal()">
                    Cancel
                </button>
                <button type="button" class="bg-espresso-700 hover:bg-espresso-600 text-white font-medium py-2 px-5 rounded-xl text-sm transition-all" onclick="applyDiscount()">
                    Apply
                </button>
            </div>
        </div>
    </div>

    <!-- 4. Checkout Payment Modal -->
    <div class="fixed inset-0 bg-stone-950/60 backdrop-blur-sm z-50 flex items-center justify-center hidden opacity-0 transition-all duration-300" id="checkout-modal">
        <div class="bg-white w-full max-w-lg rounded-3xl border border-stone-200 shadow-2xl overflow-hidden transform scale-95 transition-all duration-300" id="checkout-modal-card">
            <!-- Modal Header -->
            <div class="px-6 py-5 border-b border-stone-100 flex items-center justify-between">
                <h3 class="font-heading text-lg font-bold text-stone-900">Receipt Checkout</h3>
                <button type="button" class="text-stone-400 hover:text-stone-600 text-xl focus:outline-none" onclick="closeCheckoutModal()">
                    <iconify-icon icon="lucide:x"></iconify-icon>
                </button>
            </div>
            
            <!-- Modal Body -->
            <div class="p-6 space-y-6">
                <!-- Totals -->
                <div class="text-center bg-stone-50 border border-stone-150 p-4 rounded-2xl">
                    <span class="text-xs font-semibold text-stone-400 uppercase tracking-wider block">Grand Total Due</span>
                    <h2 id="pay-grand-total-display" class="font-heading text-3xl font-bold text-espresso-700 mt-1">$0.00</h2>
                </div>
                
                <!-- Payment methods options -->
                <div class="grid grid-cols-3 gap-3">
                    <div class="pay-method-card border-2 border-stone-200 hover:border-espresso-500 rounded-2xl p-4 text-center cursor-pointer transition-all flex flex-col items-center justify-center gap-1 active" 
                         id="pay-card-cash" onclick="selectPayMethod('cash')">
                        <iconify-icon icon="lucide:banknote" class="text-2xl text-stone-700"></iconify-icon>
                        <span class="text-xs font-bold uppercase text-stone-600">Cash</span>
                    </div>
                    <div class="pay-method-card border-2 border-stone-200 hover:border-espresso-500 rounded-2xl p-4 text-center cursor-pointer transition-all flex flex-col items-center justify-center gap-1" 
                         id="pay-card-card" onclick="selectPayMethod('card')">
                        <iconify-icon icon="lucide:credit-card" class="text-2xl text-stone-700"></iconify-icon>
                        <span class="text-xs font-bold uppercase text-stone-600">Card</span>
                    </div>
                    <div class="pay-method-card border-2 border-stone-200 hover:border-espresso-500 rounded-2xl p-4 text-center cursor-pointer transition-all flex flex-col items-center justify-center gap-1" 
                         id="pay-card-qr" onclick="selectPayMethod('qr')">
                        <iconify-icon icon="lucide:qr-code" class="text-2xl text-stone-700"></iconify-icon>
                        <span class="text-xs font-bold uppercase text-stone-600">QR Scan</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
                    <!-- Left calc entries -->
                    <div class="space-y-4">
                        <div class="space-y-1.5">
                            <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Amount Paid</label>
                            <input type="number" step="0.01" id="pay-amount-paid" oninput="calculateChange()"
                                   class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-850 rounded-xl px-4 py-2.5 text-xl font-bold text-right outline-none">
                        </div>
                        
                        <!-- Cash shortcuts -->
                        <div class="grid grid-cols-2 gap-2" id="cash-shortcuts-wrapper">
                            <button class="bg-stone-100 hover:bg-stone-200 border border-stone-200 text-stone-700 text-xs py-2 px-3 rounded-lg font-medium transition-all" onclick="quickPayCash('exact')">Exact cash</button>
                            <button class="bg-stone-100 hover:bg-stone-200 border border-stone-200 text-stone-700 text-xs py-2 px-3 rounded-lg font-medium transition-all" onclick="quickPayCash('5.00')">+$5.00</button>
                            <button class="bg-stone-100 hover:bg-stone-200 border border-stone-200 text-stone-700 text-xs py-2 px-3 rounded-lg font-medium transition-all" onclick="quickPayCash('10.00')">+$10.00</button>
                            <button class="bg-stone-100 hover:bg-stone-200 border border-stone-200 text-stone-700 text-xs py-2 px-3 rounded-lg font-medium transition-all" onclick="quickPayCash('20.00')">+$20.00</button>
                            <button class="bg-stone-100 hover:bg-stone-200 border border-stone-200 text-stone-700 text-xs py-2 px-3 rounded-lg font-medium transition-all" onclick="quickPayCash('50.00')">+$50.00</button>
                            <button class="bg-stone-100 hover:bg-stone-200 border border-stone-200 text-stone-700 text-xs py-2 px-3 rounded-lg font-medium transition-all" onclick="quickPayCash('100.00')">+$100.00</button>
                        </div>
                    </div>
                    
                    <!-- Right keypad controls -->
                    <div class="space-y-4">
                        <div class="text-right">
                            <span class="text-[10px] font-semibold text-stone-400 uppercase tracking-wide">Change Due</span>
                            <h3 id="pay-change-due" class="text-xl font-bold text-emerald-600 mt-0.5">$0.00</h3>
                        </div>
                        
                        <div class="grid grid-cols-3 gap-2">
                            <button class="bg-stone-100 font-bold hover:bg-stone-200/80 py-2.5 rounded-xl text-stone-700 text-sm transition-all" onclick="appendKeypad('7')">7</button>
                            <button class="bg-stone-100 font-bold hover:bg-stone-200/80 py-2.5 rounded-xl text-stone-700 text-sm transition-all" onclick="appendKeypad('8')">8</button>
                            <button class="bg-stone-100 font-bold hover:bg-stone-200/80 py-2.5 rounded-xl text-stone-700 text-sm transition-all" onclick="appendKeypad('9')">9</button>
                            <button class="bg-stone-100 font-bold hover:bg-stone-200/80 py-2.5 rounded-xl text-stone-700 text-sm transition-all" onclick="appendKeypad('4')">4</button>
                            <button class="bg-stone-100 font-bold hover:bg-stone-200/80 py-2.5 rounded-xl text-stone-700 text-sm transition-all" onclick="appendKeypad('5')">5</button>
                            <button class="bg-stone-100 font-bold hover:bg-stone-200/80 py-2.5 rounded-xl text-stone-700 text-sm transition-all" onclick="appendKeypad('6')">6</button>
                            <button class="bg-stone-100 font-bold hover:bg-stone-200/80 py-2.5 rounded-xl text-stone-700 text-sm transition-all" onclick="appendKeypad('1')">1</button>
                            <button class="bg-stone-100 font-bold hover:bg-stone-200/80 py-2.5 rounded-xl text-stone-700 text-sm transition-all" onclick="appendKeypad('2')">2</button>
                            <button class="bg-stone-100 font-bold hover:bg-stone-200/80 py-2.5 rounded-xl text-stone-700 text-sm transition-all" onclick="appendKeypad('3')">3</button>
                            <button class="bg-stone-100 font-bold hover:bg-stone-200/80 py-2.5 rounded-xl text-stone-700 text-sm transition-all" onclick="appendKeypad('0')">0</button>
                            <button class="bg-stone-100 font-bold hover:bg-stone-200/80 py-2.5 rounded-xl text-stone-700 text-sm transition-all" onclick="appendKeypad('.')">.</button>
                            <button class="bg-red-500 font-bold text-white hover:bg-red-600 py-2.5 rounded-xl text-sm transition-all" onclick="appendKeypad('C')">C</button>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Footer -->
            <div class="px-6 py-4 bg-stone-50 border-t border-stone-100 flex justify-end gap-3">
                <button type="button" class="bg-white hover:bg-stone-100 text-stone-500 font-medium py-2 px-4 border border-stone-200 rounded-xl text-sm transition-all" onclick="closeCheckoutModal()">
                    Cancel
                </button>
                <button type="button" class="bg-espresso-700 hover:bg-espresso-600 text-white font-bold py-2 px-6 rounded-xl text-sm transition-all shadow-lg shadow-espresso-700/10" id="pay-confirm-btn" onclick="submitPaymentCheckout()">
                    Confirm Payment
                </button>
            </div>
        </div>
    </div>

    <!-- 6. Shift Sales & Reprint Modal -->
    <div class="fixed inset-0 bg-stone-950/60 backdrop-blur-sm z-50 flex items-center justify-center hidden opacity-0 transition-all duration-300" id="shift-sales-modal">
        <div class="bg-white w-full max-w-lg rounded-3xl border border-stone-200 shadow-2xl overflow-hidden transform scale-95 transition-all duration-300" id="shift-sales-modal-card">
            <!-- Modal Header -->
            <div class="px-6 py-4 border-b border-stone-100 flex items-center justify-between">
                <h3 class="font-heading text-lg font-bold text-stone-900">Shift Register Report</h3>
                <button type="button" class="text-stone-400 hover:text-stone-600 text-xl focus:outline-none" onclick="closeShiftSalesModal()">
                    <iconify-icon icon="lucide:x"></iconify-icon>
                </button>
            </div>
            
            <!-- Tab Navigation -->
            <div class="flex border-b border-stone-100 bg-stone-50/50">
                <button type="button" class="flex-1 py-3 text-center text-xs font-bold uppercase tracking-wider text-espresso-700 border-b-2 border-espresso-600 focus:outline-none" id="tab-report-btn" onclick="switchReportTab('report')">
                    Shift Sales Summary
                </button>
                <button type="button" class="flex-1 py-3 text-center text-xs font-bold uppercase tracking-wider text-stone-400 hover:text-stone-700 focus:outline-none" id="tab-reprint-btn" onclick="switchReportTab('reprint')">
                    Reprint Receipts
                </button>
            </div>

            <!-- Date Filter -->
            <div class="px-6 py-3 border-b border-stone-100 bg-stone-50/30 flex items-center gap-3">
                <label for="shift-report-date" class="text-[10px] font-bold uppercase tracking-wider text-stone-400">Filter by Date</label>
                <input type="date" id="shift-report-date" class="text-xs border border-stone-200 rounded-lg px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-espresso-500/30 focus:border-espresso-500 bg-white">
            </div>

            <!-- Modal Content -->
            <div class="p-6 overflow-y-auto max-h-[400px]">
                <!-- Tab 1: Sales Report View -->
                <div id="report-tab-content" class="space-y-4">
                    <div class="bg-espresso-50 border border-espresso-200 rounded-xl px-4 py-2.5 flex items-center gap-2">
                        <iconify-icon icon="lucide:calendar" class="text-espresso-600"></iconify-icon>
                        <span class="text-xs font-bold text-espresso-700" id="report-date-label">Loading...</span>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="bg-stone-50 border border-stone-200/60 p-4 rounded-2xl">
                            <span class="text-[10px] text-stone-400 font-semibold uppercase block">Starting float</span>
                            <span class="text-lg font-bold text-stone-750 block mt-1" id="report-starting-cash">$0.00</span>
                        </div>
                        <div class="bg-stone-50 border border-stone-200/60 p-4 rounded-2xl">
                            <span class="text-[10px] text-stone-400 font-semibold uppercase block">Expected Cash Drawer</span>
                            <span class="text-lg font-bold text-espresso-700 block mt-1" id="report-expected-cash">$0.00</span>
                        </div>
                    </div>
                    
                    <div class="border border-stone-150 rounded-2xl overflow-hidden shadow-sm bg-white">
                        <div class="bg-stone-50/80 px-4 py-3 border-b border-stone-150 text-xs font-bold text-stone-600 uppercase">Payment Methods Summary</div>
                        <div class="divide-y divide-stone-100 text-xs px-4">
                            <div class="py-2.5 flex justify-between">
                                <span class="text-stone-500 font-medium">Cash Sales:</span>
                                <span class="font-bold text-stone-750" id="report-cash-sales">$0.00</span>
                            </div>
                            <div class="py-2.5 flex justify-between">
                                <span class="text-stone-500 font-medium">Credit Card Sales:</span>
                                <span class="font-bold text-stone-750" id="report-card-sales">$0.00</span>
                            </div>
                            <div class="py-2.5 flex justify-between">
                                <span class="text-stone-500 font-medium">QR Scan Sales:</span>
                                <span class="font-bold text-stone-750" id="report-qr-sales">$0.00</span>
                            </div>
                        </div>
                    </div>

                    <div class="border border-stone-150 rounded-2xl overflow-hidden shadow-sm bg-white">
                        <div class="bg-stone-50/80 px-4 py-3 border-b border-stone-150 text-xs font-bold text-stone-600 uppercase">Tax & Discounts Audit</div>
                        <div class="divide-y divide-stone-100 text-xs px-4">
                            <div class="py-2.5 flex justify-between">
                                <span class="text-stone-500 font-medium">Completed Tickets count:</span>
                                <span class="font-bold text-stone-750" id="report-total-orders">0</span>
                            </div>
                            <div class="py-2.5 flex justify-between">
                                <span class="text-stone-500 font-medium">Total Discounts given:</span>
                                <span class="font-bold text-amber-600" id="report-total-discounts">-$0.00</span>
                            </div>
                            <div class="py-2.5 flex justify-between">
                                <span class="text-stone-500 font-medium">Total Tax Collected:</span>
                                <span class="font-bold text-stone-750" id="report-total-tax">$0.00</span>
                            </div>
                            <div class="py-2.5 flex justify-between bg-stone-50/30 -mx-4 px-4 border-t border-stone-150 font-bold">
                                <span class="text-stone-800">Grand Total sales:</span>
                                <span class="text-espresso-700" id="report-total-grand">$0.00</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab 2: Reprint Invoices View -->
                <div id="reprint-tab-content" class="hidden">
                    <div class="bg-espresso-50 border border-espresso-200 rounded-xl px-4 py-2.5 flex items-center gap-2 mb-4">
                        <iconify-icon icon="lucide:calendar" class="text-espresso-600"></iconify-icon>
                        <span class="text-xs font-bold text-espresso-700" id="reprint-date-label">Loading...</span>
                    </div>
                    <div class="border border-stone-150 rounded-2xl overflow-hidden shadow-sm bg-white">
                        <div class="overflow-x-auto max-h-[300px]">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="bg-stone-50 text-stone-500 font-semibold uppercase border-b border-stone-100">
                                        <th class="px-4 py-3">Order Number</th>
                                        <th class="px-4 py-3">Payment</th>
                                        <th class="px-4 py-3">Total</th>
                                        <th class="px-4 py-3 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-stone-100" id="reprint-orders-list">
                                    <!-- Injected via AJAX -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-6 py-4 bg-stone-50 border-t border-stone-100 flex justify-end">
                <button type="button" class="bg-white hover:bg-stone-100 text-stone-500 font-semibold py-2 px-5 border border-stone-200 rounded-xl text-sm transition-all shadow-sm" onclick="closeShiftSalesModal()">
                    Close
                </button>
            </div>
        </div>
    </div>

    <!-- 5. 80mm Receipt Print preview Modal -->
    <div class="fixed inset-0 bg-stone-950/70 backdrop-blur-md z-50 flex items-center justify-center hidden opacity-0 transition-all duration-300" id="receipt-modal">
        <div class="bg-white w-[300px] rounded-2xl border border-stone-200/60 shadow-2xl shadow-stone-950/20 overflow-hidden transform scale-95 transition-all duration-300" id="receipt-modal-card">
            <!-- Header -->
            <div class="px-4 py-3 border-b border-stone-100 flex items-center justify-between bg-gradient-to-r from-stone-50 to-white">
                <div class="flex items-center gap-2">
                    <div class="w-6 h-6 rounded-lg bg-espresso-50 flex items-center justify-center">
                        <iconify-icon icon="lucide:receipt" class="text-xs text-espresso-600"></iconify-icon>
                    </div>
                    <h3 class="font-heading text-xs font-bold text-stone-900">Receipt</h3>
                </div>
                <button type="button" class="w-6 h-6 rounded-full bg-stone-100 hover:bg-stone-200 flex items-center justify-center text-stone-400 hover:text-stone-600 transition-all focus:outline-none" onclick="closeReceiptModal()">
                    <iconify-icon icon="lucide:x" class="text-xs"></iconify-icon>
                </button>
            </div>

            <!-- Receipt Paper -->
            <div class="px-4 py-3 bg-gradient-to-b from-stone-50/50 to-stone-100/80 overflow-y-auto max-h-[320px] flex justify-center">
                <div class="bg-white border border-stone-200/80 rounded shadow-md w-[220px] relative overflow-hidden" style="font-family: 'Courier New', Courier, monospace;">
                    <div class="h-2 bg-stone-50 border-b border-stone-200/50 relative">
                        <div class="absolute bottom-0 left-0 right-0 flex justify-around translate-y-1/2">
                            <span class="block w-1.5 h-1.5 bg-stone-50 rounded-full border border-stone-200/50"></span>
                            <span class="block w-1.5 h-1.5 bg-stone-50 rounded-full border border-stone-200/50"></span>
                            <span class="block w-1.5 h-1.5 bg-stone-50 rounded-full border border-stone-200/50"></span>
                            <span class="block w-1.5 h-1.5 bg-stone-50 rounded-full border border-stone-200/50"></span>
                            <span class="block w-1.5 h-1.5 bg-stone-50 rounded-full border border-stone-200/50"></span>
                        </div>
                    </div>
                    <div class="px-3 py-3 text-[9px] leading-snug whitespace-pre-wrap text-stone-700" id="receipt-preview-content">
                    </div>
                    <div class="h-2 bg-stone-50 border-t border-stone-200/50 relative">
                        <div class="absolute top-0 left-0 right-0 flex justify-around -translate-y-1/2">
                            <span class="block w-1.5 h-1.5 bg-stone-50 rounded-full border border-stone-200/50"></span>
                            <span class="block w-1.5 h-1.5 bg-stone-50 rounded-full border border-stone-200/50"></span>
                            <span class="block w-1.5 h-1.5 bg-stone-50 rounded-full border border-stone-200/50"></span>
                            <span class="block w-1.5 h-1.5 bg-stone-50 rounded-full border border-stone-200/50"></span>
                            <span class="block w-1.5 h-1.5 bg-stone-50 rounded-full border border-stone-200/50"></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="px-4 py-3 bg-white border-t border-stone-100 flex justify-end gap-2">
                <button type="button" class="flex items-center gap-1 bg-stone-100 hover:bg-stone-200 text-stone-600 font-medium py-1.5 px-3 border border-stone-200 rounded-lg text-[10px] transition-all" onclick="closeReceiptModal()">
                    Close
                </button>
                <button type="button" class="flex items-center gap-1 bg-espresso-700 hover:bg-espresso-600 text-white font-bold py-1.5 px-3 rounded-lg text-[10px] transition-all shadow-sm" onclick="triggerBrowserPrint()">
                    <iconify-icon icon="lucide:printer" class="text-[10px]"></iconify-icon>
                    Print
                </button>
            </div>
        </div>
    </div>

    <!-- Hidden block targeted specifically on print media viewport -->
    <pre id="receipt-print-area"></pre>

    <!-- Sugar & Size Selection Modal -->
    <div class="fixed inset-0 bg-stone-950/60 backdrop-blur-sm z-50 flex items-center justify-center hidden opacity-0 transition-all duration-300" id="sugar-size-modal">
        <div class="bg-white w-full max-w-sm rounded-3xl border border-stone-200 shadow-2xl overflow-hidden transform scale-95 transition-all duration-300" id="sugar-size-modal-card">
            <div class="px-6 py-5 border-b border-stone-100 flex items-center justify-between">
                <h3 class="font-heading text-lg font-bold text-stone-900" id="sugar-size-product-name">Product</h3>
                <button type="button" class="text-stone-400 hover:text-stone-600 text-xl focus:outline-none" onclick="closeSugarSizeModal()">
                    <iconify-icon icon="lucide:x"></iconify-icon>
                </button>
            </div>
            <div class="p-6 space-y-5">
                <!-- Sugar Level -->
                <div class="space-y-2">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Sugar Level</label>
                    <div class="flex items-center gap-3">
                        <input type="range" id="sugar-range" min="0" max="100" value="0" step="5"
                               class="flex-1 h-2 bg-stone-200 rounded-lg appearance-none cursor-pointer accent-espresso-600"
                               oninput="$('#sugar-display').text(this.value + '%')">
                        <span class="text-sm font-bold text-stone-800 w-12 text-right" id="sugar-display">0%</span>
                    </div>
                    <div class="flex gap-2 mt-1">
                        <button type="button" class="sugar-quick-btn px-3 py-1 text-[10px] font-bold rounded-lg border border-stone-200 bg-stone-50 text-stone-600 hover:bg-espresso-50 hover:border-espresso-300 transition-all" onclick="setSugarLevel(0)">0%</button>
                        <button type="button" class="sugar-quick-btn px-3 py-1 text-[10px] font-bold rounded-lg border border-stone-200 bg-stone-50 text-stone-600 hover:bg-espresso-50 hover:border-espresso-300 transition-all" onclick="setSugarLevel(25)">25%</button>
                        <button type="button" class="sugar-quick-btn px-3 py-1 text-[10px] font-bold rounded-lg border border-stone-200 bg-stone-50 text-stone-600 hover:bg-espresso-50 hover:border-espresso-300 transition-all" onclick="setSugarLevel(50)">50%</button>
                        <button type="button" class="sugar-quick-btn px-3 py-1 text-[10px] font-bold rounded-lg border border-stone-200 bg-stone-50 text-stone-600 hover:bg-espresso-50 hover:border-espresso-300 transition-all" onclick="setSugarLevel(75)">75%</button>
                        <button type="button" class="sugar-quick-btn px-3 py-1 text-[10px] font-bold rounded-lg border border-stone-200 bg-stone-50 text-stone-600 hover:bg-espresso-50 hover:border-espresso-300 transition-all" onclick="setSugarLevel(100)">100%</button>
                    </div>
                </div>

                <!-- Size Selection -->
                <div class="space-y-2">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Size</label>
                    <div class="grid grid-cols-4 gap-2" id="size-options-container">
                        <button type="button" class="size-option-btn px-3 py-2.5 text-xs font-bold rounded-xl border-2 border-espresso-500 bg-espresso-50 text-espresso-700 transition-all" data-size="S">S</button>
                        <button type="button" class="size-option-btn px-3 py-2.5 text-xs font-bold rounded-xl border-2 border-stone-200 bg-stone-50 text-stone-600 hover:border-espresso-300 transition-all" data-size="M">M</button>
                        <button type="button" class="size-option-btn px-3 py-2.5 text-xs font-bold rounded-xl border-2 border-stone-200 bg-stone-50 text-stone-600 hover:border-espresso-300 transition-all" data-size="L">L</button>
                        <button type="button" class="size-option-btn px-3 py-2.5 text-xs font-bold rounded-xl border-2 border-stone-200 bg-stone-50 text-stone-600 hover:border-espresso-300 transition-all" data-size="XL">XL</button>
                    </div>
                </div>
            </div>
            <div class="px-6 py-4 bg-stone-50 border-t border-stone-100 flex justify-end gap-3">
                <button type="button" class="bg-white hover:bg-stone-100 text-stone-500 font-medium py-2 px-4 border border-stone-200 rounded-xl text-sm transition-all" onclick="closeSugarSizeModal()">Cancel</button>
                <button type="button" class="bg-espresso-700 hover:bg-espresso-600 text-white font-bold py-2 px-6 rounded-xl text-sm transition-all shadow-lg shadow-espresso-700/10" onclick="confirmAddToCart()">Add to Order</button>
            </div>
        </div>
    </div>

    <!-- Global Toast notification elements container -->
    <div id="toast-container" class="fixed top-4 right-4 z-50 flex flex-col gap-2 pointer-events-none"></div>

    <script src="assets/js/pos.js"></script>
</body>
</html>
