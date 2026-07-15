/* assets/js/pos.js */

let products = [];
let categories = [];
let settings = { tax_rate: 10, currency: '$', store_name: 'The Sal Cafe', enable_receipt_printing: '1' };
let cart = [];
let activeCategory = 'all';
let searchPattern = '';
let currentShift = null;
let discountPercent = 0;
let discountFixed = 0;
let activePayMethod = 'cash';
let pendingProduct = null;
let selectedSize = 'S';

// On DOM Ready
$(document).ready(function() {
    initPOS();
});

// Initialization
async function initPOS() {
    await checkShiftStatus();
    await loadProducts();
    
    // Bind search input with jQuery
    $('#search-input').on('input', function() {
        searchPattern = $(this).val().toLowerCase();
        renderProducts();
    });

    // Poll settings every 30 seconds for live updates from backend
    setInterval(refreshSettings, 30000);
}

// Refresh settings from backend (polling for live updates)
async function refreshSettings() {
    try {
        const data = await $.getJSON('api/pos_api.php?action=get_settings');
        if (data.success) {
            const newSettings = data.settings;
            const changed = newSettings.store_name !== settings.store_name
                || newSettings.currency !== settings.currency
                || newSettings.tax_rate !== settings.tax_rate
                || newSettings.enable_receipt_printing !== settings.enable_receipt_printing;
            if (changed) {
                settings = newSettings;
                $('#pos-store-name').text(settings.store_name + ' POS');
                document.title = settings.store_name + ' - POS Register';
                updateCartSummary();
                renderProducts();
            }
        }
    } catch (e) {
        // silent fail on poll
    }
}

// 1. Shift Controls
async function checkShiftStatus() {
    try {
        const data = await $.getJSON('api/pos_api.php?action=check_shift');
        if (data.success) {
            if (data.has_open_shift) {
                currentShift = data.shift;
                $('#shift-info-display').html(`
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    Shift #${currentShift.id} | Cashier: ${data.shift.user_id}
                `).removeClass('bg-espresso-900 text-espresso-300').addClass('bg-emerald-950/40 text-emerald-450 border border-emerald-900/30');
                
                $('#close-shift-btn').removeClass('hidden').addClass('inline-flex');
                $('#pos-reports-btn').removeClass('hidden').addClass('inline-flex');
                $('#open-shift-btn').addClass('hidden');
            } else {
                currentShift = null;
                $('#shift-info-display').html(`
                    <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span> Register Closed
                `).removeClass('bg-emerald-950/40 text-emerald-450 border border-emerald-900/30').addClass('bg-espresso-900 text-espresso-300');
                
                $('#close-shift-btn').addClass('hidden');
                $('#pos-reports-btn').addClass('hidden');
                $('#open-shift-btn').removeClass('hidden').addClass('inline-flex');
                
                // Prompt Open Shift
                openShiftModal();
            }
        }
    } catch (e) {
        showToast('Error checking shift: ' + e.message, 'error');
    }
}

// Modal Animation Helpers using jQuery
function openModal(modalId) {
    const $modal = $(`#${modalId}`);
    const $card = $modal.find('div[id$="-card"], .modal-container');
    
    $modal.removeClass('hidden').addClass('flex');
    setTimeout(() => {
        $modal.removeClass('opacity-0').addClass('opacity-100');
        $card.removeClass('scale-95').addClass('scale-100');
    }, 50);
}

function closeModal(modalId) {
    const $modal = $(`#${modalId}`);
    const $card = $modal.find('div[id$="-card"], .modal-container');
    
    $card.removeClass('scale-100').addClass('scale-95');
    $modal.removeClass('opacity-100').addClass('opacity-0');
    setTimeout(() => {
        $modal.addClass('hidden').removeClass('flex');
    }, 300);
}

function openShiftModal() {
    openModal('open-shift-modal');
}

function closeOpenShiftModal() {
    closeModal('open-shift-modal');
}

async function submitOpenShift(e) {
    e.preventDefault();
    const startingCash = $('#starting-cash-input').val();
    const notes = $('#open-notes-input').val();
    
    try {
        const data = await $.post('api/pos_api.php?action=open_shift', {
            starting_cash: startingCash,
            notes: notes
        });
        
        if (data.success) {
            closeOpenShiftModal();
            
            // Premium SweetAlert2 welcome popup
            Swal.fire({
                icon: 'success',
                title: 'Register Opened',
                text: `Shift started with float float value: ${settings.currency}${parseFloat(startingCash).toFixed(2)}`,
                confirmButtonColor: '#805137',
                background: '#1c1917',
                color: '#f5f5f4'
            });
            
            checkShiftStatus();
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Operation Failed',
                text: data.message,
                confirmButtonColor: '#805137',
                background: '#1c1917',
                color: '#f5f5f4'
            });
        }
    } catch (err) {
        showToast('Error opening shift: ' + err.message, 'error');
    }
}

function triggerCloseShift() {
    if (!currentShift) {
        showToast('Register is already closed.', 'error');
        return;
    }
    openModal('close-shift-modal');
}

function closeCloseShiftModal() {
    closeModal('close-shift-modal');
}

async function submitCloseShift(e) {
    e.preventDefault();
    const actualCash = $('#actual-cash-input').val();
    const notes = $('#close-notes-input').val();
    
    try {
        const data = await $.post('api/pos_api.php?action=close_shift', {
            actual_cash: actualCash,
            notes: notes
        });
        
        if (data.success) {
            closeCloseShiftModal();
            
            Swal.fire({
                icon: 'success',
                title: 'Shift Closed & Printed',
                text: 'Cash register logs saved. Redirecting to login...',
                confirmButtonColor: '#805137',
                background: '#1c1917',
                color: '#f5f5f4'
            }).then(() => {
                showReportPrintModal(data.report_text);
                setTimeout(() => {
                    window.location.href = 'logout.php';
                }, 500);
            });
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Audit Error',
                text: data.message,
                confirmButtonColor: '#805137',
                background: '#1c1917',
                color: '#f5f5f4'
            });
        }
    } catch (err) {
        showToast('Error closing shift: ' + err.message, 'error');
    }
}

// 2. Load Products and settings
async function loadProducts() {
    try {
        const data = await $.getJSON('api/pos_api.php?action=get_products');
        if (data.success) {
            products = data.products;
            categories = data.categories;
            settings = data.settings;
            $('#pos-store-name').text(settings.store_name + ' POS');
            document.title = settings.store_name + ' - POS Register';
            
            renderCategories();
            renderProducts();
            updateCartSummary();
        }
    } catch (e) {
        showToast('Error loading products: ' + e.message, 'error');
    }
}

// Render Horizontal Category Pills
function renderCategories() {
    const $container = $('#categories-container');
    $container.empty();
    
    // Add "All Drinks" pill
    const isAllActive = activeCategory === 'all';
    const $allPill = $('<button>')
        .addClass('category-pill' + (isAllActive ? ' active' : ''))
        .text('☕ All Items')
        .on('click', () => selectCategory('all'));
    $container.append($allPill);
    
    categories.forEach(cat => {
        const isCurrent = (activeCategory == cat.id);
        const $pill = $('<button>')
            .addClass('category-pill' + (isCurrent ? ' active' : ''))
            .text(cat.name)
            .on('click', () => selectCategory(cat.id));
        $container.append($pill);
    });
    
    // Ensure active pill is visible in scroll container
    const $activePill = $container.find('.category-pill.active');
    if ($activePill.length) {
        setTimeout(() => {
            const container = $container[0];
            const pill = $activePill[0];
            if (container && pill) {
                const pillLeft = pill.offsetLeft;
                const pillWidth = pill.offsetWidth;
                const containerWidth = container.offsetWidth;
                const scrollLeft = container.scrollLeft;
                
                if (pillLeft < scrollLeft || pillLeft + pillWidth > scrollLeft + containerWidth) {
                    container.scrollTo({
                        left: pillLeft - containerWidth / 2 + pillWidth / 2,
                        behavior: 'smooth'
                    });
                }
            }
        }, 50);
    }
}

function selectCategory(catId) {
    activeCategory = catId;
    renderCategories();
    renderProducts();
    
    // Add pulse animation to the active pill
    const $activePill = $('.category-pill.active');
    $activePill.addClass('pulse-once');
    setTimeout(() => {
        $activePill.removeClass('pulse-once');
    }, 400);
}

// Render Products Grid Cards
function renderProducts() {
    const $container = $('#products-grid');
    $container.empty();
    
    const filtered = products.filter(p => {
        const matchesCategory = (activeCategory === 'all' || p.category_id == activeCategory);
        const matchesSearch = p.name.toLowerCase().includes(searchPattern);
        return matchesCategory && matchesSearch;
    });
    
    if (filtered.length === 0) {
        $container.html(`
            <div class="col-span-full py-16 text-center text-stone-400 text-sm">
                No matching café items found in menu.
            </div>
        `);
        return;
    }
    
    filtered.forEach(p => {
        const $card = $('<div>')
            .addClass('bg-white border border-stone-200 rounded-2xl p-2.5 text-center cursor-pointer flex flex-col items-center gap-2 relative shadow-sm hover:border-espresso-500 hover:shadow-md transition-all duration-200 transform hover:-translate-y-0.5 group');
        
        if (p.track_stock == 1 && p.stock <= 0) {
            $card.addClass('opacity-50 pointer-events-none');
        }
        
        // Stock badges
        let stockTag = '';
        if (p.track_stock == 1) {
            if (p.stock <= 0) {
                stockTag = `<span class="absolute top-2 right-2 z-10 text-[9px] font-bold bg-red-600 text-white px-2 py-0.5 rounded-lg shadow-sm">OUT</span>`;
            } else if (p.stock <= 10) {
                stockTag = `<span class="absolute top-2 right-2 z-10 text-[9px] font-bold bg-amber-500 text-white px-2 py-0.5 rounded-lg shadow-sm">${p.stock}</span>`;
            }
        }

        // Image or Placeholder
        let imageHtml = '';
        if (p.image_url) {
            imageHtml = `<div class="w-full aspect-[4/3] rounded-xl overflow-hidden mb-1 shadow-sm border border-stone-100 bg-stone-50">
                            <img src="${p.image_url}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                         </div>`;
        } else {
            imageHtml = `
                <div class="w-full aspect-[4/3] bg-stone-50 rounded-xl mb-1 flex items-center justify-center border border-stone-100">
                    <iconify-icon icon="lucide:coffee" class="text-3xl text-stone-200"></iconify-icon>
                </div>
            `;
        }
        
        $card.html(`
            ${stockTag}
            ${imageHtml}
            <div class="w-full px-1">
                <span class="font-bold text-stone-850 text-xs block truncate leading-tight select-none mb-1">${escapeHtml(p.name)}</span>
                <span class="font-bold text-espresso-700 text-sm block select-none">${settings.currency}${parseFloat(p.price).toFixed(2)}</span>
            </div>
        `);
        
        $card.on('click', () => addToCart(p));
        $container.append($card);
    });
}

// 3. Cart State Logic
function addToCart(product) {
    if (!currentShift) {
        showToast('Open cash register shift first.', 'error');
        openShiftModal();
        return;
    }
    
    if (product.track_stock == 1 && product.stock <= 0) {
        showToast(`'${product.name}' is out of stock.`, 'error');
        return;
    }
    
    pendingProduct = product;
    selectedSize = product.size || 'S';
    $('#sugar-size-product-name').text(product.name);
    $('#sugar-range').val(product.sugar_pct || 0);
    $('#sugar-display').text((product.sugar_pct || 0) + '%');
    
    // Update size buttons
    $('#size-options-container .size-option-btn').each(function() {
        const btnSize = $(this).data('size');
        if (btnSize === selectedSize) {
            $(this).removeClass('border-stone-200 bg-stone-50 text-stone-600').addClass('border-espresso-500 bg-espresso-50 text-espresso-700');
        } else {
            $(this).removeClass('border-espresso-500 bg-espresso-50 text-espresso-700').addClass('border-stone-200 bg-stone-50 text-stone-600');
        }
    });
    
    openModal('sugar-size-modal');
}

function setSugarLevel(level) {
    $('#sugar-range').val(level);
    $('#sugar-display').text(level + '%');
}

function confirmAddToCart() {
    if (!pendingProduct) return;
    
    const sugar = parseInt($('#sugar-range').val()) || 0;
    const product = pendingProduct;
    
    const existing = cart.find(item => item.id === product.id && item.sugar === sugar && item.size === selectedSize);
    
    if (existing) {
        if (product.track_stock == 1 && existing.qty >= product.stock) {
            showToast(`Cannot add more. Max stock available is ${product.stock}.`, 'error');
            return;
        }
        existing.qty++;
    } else {
        cart.push({
            id: product.id,
            name: product.name,
            price: parseFloat(product.price),
            qty: 1,
            track_stock: product.track_stock,
            stock: product.stock,
            sugar: sugar,
            size: selectedSize
        });
    }
    
    pendingProduct = null;
    closeModal('sugar-size-modal');
    updateCartDOM();
}

function closeSugarSizeModal() {
    closeModal('sugar-size-modal');
    pendingProduct = null;
}

// Size button click handler
$(document).on('click', '.size-option-btn', function() {
    selectedSize = $(this).data('size');
    $('#size-options-container .size-option-btn').removeClass('border-espresso-500 bg-espresso-50 text-espresso-700').addClass('border-stone-200 bg-stone-50 text-stone-600');
    $(this).removeClass('border-stone-200 bg-stone-50 text-stone-600').addClass('border-espresso-500 bg-espresso-50 text-espresso-700');
});

function updateCartQty(prodId, sugar, size, change) {
    const item = cart.find(item => item.id === prodId && (item.sugar || 0) === (sugar || 0) && (item.size || '') === (size || ''));
    if (!item) return;
    
    item.qty += change;
    
    if (item.track_stock == 1 && item.qty > item.stock) {
        showToast(`Cannot exceed current stock level of ${item.stock}.`, 'error');
        item.qty = item.stock;
    }
    
    if (item.qty <= 0) {
        cart = cart.filter(x => x.id !== prodId);
    }
    
    updateCartDOM();
}

function clearCart() {
    cart = [];
    discountPercent = 0;
    discountFixed = 0;
    updateCartDOM();
}

function updateCartDOM() {
    const $container = $('#cart-items-container');
    $container.empty();
    
    if (cart.length === 0) {
        $container.html(`
            <div class="flex flex-col items-center justify-center text-center text-stone-400 py-12">
                <iconify-icon icon="lucide:shopping-cart" class="text-4xl text-stone-300 mb-2"></iconify-icon>
                <p class="text-xs">Ticket is empty.</p>
            </div>
        `);
        updateCartSummary();
        return;
    }
    
    cart.forEach(item => {
        const $row = $('<div>').addClass('flex items-center justify-between border-b border-stone-100 pb-3');
        const sizeLabel = item.size ? ` · ${item.size}` : '';
        const sugarLabel = item.sugar > 0 ? ` · ${item.sugar}%` : '';
        $row.html(`
            <div class="flex-1 min-w-0 pr-3">
                <span class="font-semibold text-stone-800 text-sm block truncate">${escapeHtml(item.name)}</span>
                <span class="text-[10px] text-stone-400 mt-0.5 block">${settings.currency}${item.price.toFixed(2)}${sizeLabel}${sugarLabel}</span>
            </div>
            <div class="flex items-center gap-2 flex-shrink-0">
                <button class="w-7 h-7 rounded-full bg-stone-100 text-stone-700 flex items-center justify-center hover:bg-stone-200 transition-all font-bold" onclick="updateCartQty(${item.id}, ${item.sugar || 0}, '${item.size || ''}', -1)">-</button>
                <span class="text-sm font-semibold w-6 text-center text-stone-800">${item.qty}</span>
                <button class="w-7 h-7 rounded-full bg-stone-100 text-stone-700 flex items-center justify-center hover:bg-stone-200 transition-all font-bold" onclick="updateCartQty(${item.id}, ${item.sugar || 0}, '${item.size || ''}', 1)">+</button>
            </div>
            <div class="w-20 text-right font-bold text-stone-800 text-sm flex-shrink-0">
                ${settings.currency}${(item.qty * item.price).toFixed(2)}
            </div>
        `);
        $container.append($row);
    });
    
    updateCartSummary();
}

function updateCartSummary() {
    let subtotal = 0;
    cart.forEach(item => {
        subtotal += item.price * item.qty;
    });
    
    let discountVal = 0;
    if (discountPercent > 0) {
        discountVal = subtotal * (discountPercent / 100);
    } else if (discountFixed > 0) {
        discountVal = discountFixed;
    }
    
    if (discountVal > subtotal) discountVal = subtotal;
    
    const afterDiscount = subtotal - discountVal;
    const taxVal = afterDiscount * (settings.tax_rate / 100);
    const grandTotal = afterDiscount + taxVal;
    
    $('#summary-subtotal').text(settings.currency + subtotal.toFixed(2));
    $('#summary-discount').text('-' + settings.currency + discountVal.toFixed(2));
    $('#summary-tax').text(settings.currency + taxVal.toFixed(2));
    $('#summary-grand-total').text(settings.currency + grandTotal.toFixed(2));
}

// 4. Discount modal
function triggerDiscount() {
    if (cart.length === 0) {
        showToast('Cart is empty. Add items first.', 'error');
        return;
    }
    openModal('discount-modal');
}

function closeDiscountModal() {
    closeModal('discount-modal');
}

function applyDiscount() {
    const val = parseFloat($('#discount-val-input').val()) || 0;
    const type = $('#discount-type-select').val();
    
    if (type === 'percent') {
        discountPercent = val;
        discountFixed = 0;
    } else {
        discountFixed = val;
        discountPercent = 0;
    }
    
    closeDiscountModal();
    updateCartSummary();
    showToast('Discount applied successfully.');
}

// 5. Checkout payment triggers
function triggerCheckout() {
    if (cart.length === 0) {
        showToast('Add items to cart before checking out.', 'error');
        return;
    }
    
    if (!currentShift) {
        showToast('Open cash register shift first.', 'error');
        openShiftModal();
        return;
    }
    
    const grandTotal = getGrandTotalVal();
    
    $('#pay-grand-total-display').text(settings.currency + grandTotal.toFixed(2));
    $('#pay-amount-paid').val(grandTotal.toFixed(2));
    $('#pay-change-due').text(settings.currency + '0.00');
    
    selectPayMethod('cash');
    openModal('checkout-modal');
    calculateChange();
}

function closeCheckoutModal() {
    closeModal('checkout-modal');
}

function selectPayMethod(method) {
    activePayMethod = method;
    $('.pay-method-card').removeClass('border-espresso-500 bg-espresso-50/50 text-espresso-700').addClass('border-stone-200');
    $(`#pay-card-${method}`).removeClass('border-stone-200').addClass('border-espresso-500 bg-espresso-50/50 text-espresso-700');
    
    // Hide keypad/cash shortcuts for card/QR methods to make checkout super sleek
    if (method !== 'cash') {
        $('#cash-shortcuts-wrapper').addClass('hidden');
        $('#pay-amount-paid').val(getGrandTotalVal().toFixed(2)).prop('disabled', true);
    } else {
        $('#cash-shortcuts-wrapper').removeClass('hidden');
        $('#pay-amount-paid').prop('disabled', false);
    }
    calculateChange();
}

function calculateChange() {
    const grandTotal = getGrandTotalVal();
    const paid = parseFloat($('#pay-amount-paid').val()) || 0;
    const change = paid - grandTotal;
    
    if (change >= 0) {
        $('#pay-change-due').text(settings.currency + change.toFixed(2)).removeClass('text-red-500').addClass('text-emerald-600');
    } else {
        $('#pay-change-due').text('-' + settings.currency + Math.abs(change).toFixed(2)).removeClass('text-emerald-600').addClass('text-red-500');
    }
}

function appendKeypad(num) {
    const $input = $('#pay-amount-paid');
    if ($input.prop('disabled')) return;
    
    if (num === 'C') {
        $input.val('');
    } else {
        $input.val($input.val() + num);
    }
    calculateChange();
}

function quickPayCash(amt) {
    const $input = $('#pay-amount-paid');
    const grandTotal = getGrandTotalVal();
    
    if (amt === 'exact') {
        $input.val(grandTotal.toFixed(2));
    } else {
        $input.val(parseFloat(amt).toFixed(2));
    }
    calculateChange();
}

function getGrandTotalVal() {
    let subtotal = 0;
    cart.forEach(item => subtotal += item.price * item.qty);
    let discountVal = 0;
    if (discountPercent > 0) discountVal = subtotal * (discountPercent / 100);
    else if (discountFixed > 0) discountVal = discountFixed;
    return (subtotal - discountVal) * (1 + settings.tax_rate / 100);
}

// 6. Submit checkout
async function submitPaymentCheckout() {
    const grandTotal = getGrandTotalVal();
    const paid = parseFloat($('#pay-amount-paid').val()) || 0;
    
    if (paid < grandTotal && activePayMethod === 'cash') {
        showToast('Insufficient cash provided.', 'error');
        return;
    }
    
    let subtotal = 0;
    cart.forEach(item => subtotal += item.price * item.qty);
    
    let discountVal = 0;
    if (discountPercent > 0) discountVal = subtotal * (discountPercent / 100);
    else if (discountFixed > 0) discountVal = discountFixed;
    
    const taxVal = (subtotal - discountVal) * (settings.tax_rate / 100);
    
    const payload = {
        cart: cart,
        total_amount: subtotal,
        discount_amount: discountVal,
        tax_amount: taxVal,
        grand_total: grandTotal,
        payment_method: activePayMethod
    };
    
    const $confirmBtn = $('#pay-confirm-btn');
    $confirmBtn.prop('disabled', true).text('Saving Order...');
    
    try {
        const data = await $.ajax({
            url: 'api/pos_api.php?action=checkout',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify(payload)
        });
        
        if (data.success) {
            closeCheckoutModal();

            // SweetAlert Order Success
            Swal.fire({
                icon: 'success',
                title: 'Order Approved',
                text: `Invoice: ${data.order_number}`,
                confirmButtonColor: '#805137',
                background: '#1c1917',
                color: '#f5f5f4'
            });

            // Show receipt modal only if receipt printing is enabled
            if (settings.enable_receipt_printing === '1') {
                showReceiptPrintModal(data.receipt_text);
            }
            clearCart();
            await loadProducts();
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Checkout Failed',
                text: data.message,
                confirmButtonColor: '#805137',
                background: '#1c1917',
                color: '#f5f5f4'
            });
        }
    } catch (err) {
        showToast('Checkout transaction error: ' + err.message, 'error');
    } finally {
        $confirmBtn.prop('disabled', false).text('Confirm Payment');
    }
}

// 7. Thermal 80mm Print Modal controllers
function showReceiptPrintModal(receiptText) {
    const $preview = $('#receipt-preview-content');
    $preview.empty();

    const lines = receiptText.split('\n');
    lines.forEach(function(line) {
        const trimmed = line.trimEnd();
        if (trimmed === '') {
            $preview.append('<div>&nbsp;</div>');
        } else {
            $preview.append($('<div>').text(trimmed));
        }
    });

    // Store receipt text for printing
    $('#receipt-print-area').text(receiptText);

    openModal('receipt-modal');
}

function closeReceiptModal() {
    closeModal('receipt-modal');
}

function triggerBrowserPrint() {
    const printContent = document.getElementById('receipt-print-area').innerText;
    const printWindow = window.open('', '_blank', 'width=320,height=600');
    printWindow.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <title>Print Receipt</title>
            <style>
                @page { size: 80mm auto; margin: 0; }
                body {
                    font-family: 'Courier New', Courier, monospace;
                    font-size: 12px;
                    line-height: 1.3;
                    margin: 0;
                    padding: 4mm;
                    white-space: pre;
                    width: 72mm;
                    background: white;
                    color: black;
                }
            </style>
        </head>
        <body>${printContent.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</body>
        </html>
    `);
    printWindow.document.close();
    printWindow.onload = function() {
        printWindow.focus();
        printWindow.print();
        setTimeout(function() { printWindow.close(); }, 500);
    };
    closeReceiptModal();
}

function showReportPrintModal(reportText) {
    showReceiptPrintModal(reportText);
}

// Utilities
function escapeHtml(text) {
    if (!text) return '';
    return text
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function showToast(message, type = 'success') {
    const $container = $('#toast-container');
    if ($container.length === 0) return;
    
    const icon = type === 'success' ? 'lucide:check-circle' : 'lucide:alert-circle';
    const colorClass = type === 'success' ? 'bg-emerald-950/80 text-emerald-300 border-emerald-800' : 'bg-red-950/80 text-red-400 border-red-900';
    
    const $toast = $('<div>')
        .addClass(`flex items-center gap-2 px-4 py-3 border rounded-xl text-xs font-semibold backdrop-blur-md shadow-lg pointer-events-auto transition-all transform translate-y-2 opacity-0 duration-300 ${colorClass}`)
        .html(`
            <iconify-icon icon="${icon}" class="text-base"></iconify-icon>
            <span>${message}</span>
        `);
    
    $container.append($toast);
    
    // Animate in
    setTimeout(() => {
        $toast.removeClass('translate-y-2 opacity-0').addClass('translate-y-0 opacity-100');
    }, 50);
    
    // Auto remove
    setTimeout(() => {
        $toast.removeClass('translate-y-0 opacity-100').addClass('translate-y-2 opacity-0');
        setTimeout(() => $toast.remove(), 300);
    }, 3500);
}

// POS Reports and Reprints modal control
async function openShiftSalesModal() {
    openModal('shift-sales-modal');
    switchReportTab('report');
    
    // Set default date to today
    const today = new Date().toISOString().split('T')[0];
    $('#shift-report-date').val(today);
    
    await loadShiftSalesReport();
    await loadRecentOrdersForReprint();
}

// Date filter change handler
$(document).on('change', '#shift-report-date', async function() {
    await loadShiftSalesReport();
    await loadRecentOrdersForReprint();
});

function closeShiftSalesModal() {
    closeModal('shift-sales-modal');
}

function switchReportTab(tab) {
    if (tab === 'report') {
        $('#tab-report-btn').removeClass('text-stone-400').addClass('text-espresso-700 border-b-2 border-espresso-600');
        $('#tab-reprint-btn').removeClass('text-espresso-700 border-b-2 border-espresso-600').addClass('text-stone-400');
        $('#report-tab-content').removeClass('hidden');
        $('#reprint-tab-content').addClass('hidden');
    } else {
        $('#tab-reprint-btn').removeClass('text-stone-400').addClass('text-espresso-700 border-b-2 border-espresso-600');
        $('#tab-report-btn').removeClass('text-espresso-700 border-b-2 border-espresso-600').addClass('text-stone-400');
        $('#reprint-tab-content').removeClass('hidden');
        $('#report-tab-content').addClass('hidden');
    }
}

async function loadShiftSalesReport() {
    try {
        const selectedDate = $('#shift-report-date').val();
        const params = selectedDate ? `action=get_shift_sales&date=${selectedDate}` : 'action=get_shift_sales';
        const data = await $.getJSON('api/pos_api.php?' + params);
        if (data.success) {
            // Update date label
            if (selectedDate) {
                const dateObj = new Date(selectedDate + 'T00:00:00');
                const formatted = dateObj.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
                $('#report-date-label').text(formatted);
            } else {
                $('#report-date-label').text('Current Open Shift');
            }

            $('#report-starting-cash').text(settings.currency + data.starting_cash.toFixed(2));
            $('#report-expected-cash').text(settings.currency + data.expected_cash.toFixed(2));
            $('#report-cash-sales').text(settings.currency + data.cash_sales.toFixed(2));
            $('#report-card-sales').text(settings.currency + data.card_sales.toFixed(2));
            $('#report-qr-sales').text(settings.currency + data.qr_sales.toFixed(2));
            $('#report-total-orders').text(data.total_orders);
            $('#report-total-discounts').text('-' + settings.currency + data.total_discounts.toFixed(2));
            $('#report-total-tax').text(settings.currency + data.total_tax.toFixed(2));
            $('#report-total-grand').text(settings.currency + data.total_grand.toFixed(2));
        } else {
            showToast(data.message, 'error');
        }
    } catch (e) {
        showToast('Failed to load shift sales: ' + e.message, 'error');
    }
}

async function loadRecentOrdersForReprint() {
    try {
        const selectedDate = $('#shift-report-date').val();
        const params = selectedDate ? `action=get_recent_orders&date=${selectedDate}` : 'action=get_recent_orders';
        const data = await $.getJSON('api/pos_api.php?' + params);
        if (data.success) {
            // Update date label
            if (selectedDate) {
                const dateObj = new Date(selectedDate + 'T00:00:00');
                const formatted = dateObj.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
                $('#reprint-date-label').text(formatted);
            } else {
                $('#reprint-date-label').text('Current Open Shift');
            }

            const $list = $('#reprint-orders-list');
            $list.empty();
            
            if (data.orders.length === 0) {
                $list.html(`
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-stone-400">No orders found for this date.</td>
                    </tr>
                `);
                return;
            }
            
            data.orders.forEach(order => {
                const dateObj = new Date(order.created_at);
                const timeStr = dateObj.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                
                const $row = $('<tr>').addClass('hover:bg-stone-50/50 transition-colors');
                $row.html(`
                    <td class="px-4 py-3 font-semibold text-stone-750">${escapeHtml(order.order_number)}</td>
                    <td class="px-4 py-3">
                        <span class="capitalize block text-[10px] text-stone-400 font-medium">${order.payment_method}</span>
                        <span class="text-[9px] text-stone-300">${timeStr}</span>
                    </td>
                    <td class="px-4 py-3 font-bold text-stone-800">${settings.currency}${parseFloat(order.grand_total).toFixed(2)}</td>
                    <td class="px-4 py-3 text-right">
                        <button class="bg-espresso-700 hover:bg-espresso-600 text-white text-[10px] font-bold py-1.5 px-3 rounded-lg transition-all"
                                onclick="reprintOrderReceipt(${order.id})">
                            Reprint
                        </button>
                    </td>
                `);
                $list.append($row);
            });
        }
    } catch (e) {
        showToast('Failed to load recent orders: ' + e.message, 'error');
    }
}

async function reprintOrderReceipt(orderId) {
    try {
        // Close reprint modal first
        closeShiftSalesModal();
        
        const data = await $.getJSON(`api/pos_api.php?action=get_order_receipt&order_id=${orderId}`);
        if (data.success) {
            showReceiptPrintModal(data.receipt_text);
            showToast('Receipt generated for reprint.');
        } else {
            showToast(data.message, 'error');
        }
    } catch (e) {
        showToast('Reprint failed: ' + e.message, 'error');
    }
}

