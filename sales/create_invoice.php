<?php
/**
 * Create Invoice Page
 * 
 * Create new sales invoices with multiple products.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('new_invoice');

// Get all active products with stock
$stmt = $db->query("
    SELECT id, name, product_type, quantity, sale_price, cost_price 
    FROM products 
    WHERE is_active = 1 AND quantity > 0 
    ORDER BY name
");
$products = $stmt->fetchAll();

// Get all customers for dropdown
$stmt = $db->query("SELECT id, name, phone, address, balance FROM customers ORDER BY name");
$customers = $stmt->fetchAll();

$errors = [];

// Handle form submission
if (isPost()) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = trans('invalid_request');
    } else {
        $customerName = post('customer_name');
        $customerPhone = post('customer_phone');
        $customerAddress = post('customer_address');
        $paymentMethod = post('payment_method');
        $discount = (float) post('discount', 0);
        $notes = post('notes');

        // Get invoice items
        $itemProductIds = $_POST['item_product_id'] ?? [];
        $itemQuantities = $_POST['item_quantity'] ?? [];

        // Validation
        if (empty($itemProductIds)) {
            $errors[] = trans('add_product_error');
        }

        if (!in_array($paymentMethod, ['cash', 'credit'])) {
            $errors[] = trans('invalid_payment_method');
        }

        // Validate items
        $validItems = [];
        foreach ($itemProductIds as $index => $productId) {
            $productId = (int) $productId;
            $quantity = (int) ($itemQuantities[$index] ?? 0);

            if ($productId && $quantity > 0) {
                // Check product exists and has enough stock
                $stmt = $db->prepare("SELECT * FROM products WHERE id = :id AND is_active = 1");
                $stmt->execute(['id' => $productId]);
                $product = $stmt->fetch();

                if (!$product) {
                    $errors[] = trans('product_not_found');
                    continue;
                }

                if ($product['quantity'] < $quantity) {
                    $errors[] = sprintf(trans('insufficient_stock_dynamic'), $product['name'], $product['quantity']);
                    continue;
                }

                $validItems[] = [
                    'product_id' => $productId,
                    'product_name' => $product['name'],
                    'quantity' => $quantity,
                    'unit_price' => $product['sale_price'],
                    'cost_price' => $product['cost_price'],
                    'subtotal' => $product['sale_price'] * $quantity,
                    'profit' => ($product['sale_price'] - $product['cost_price']) * $quantity
                ];
            }
        }

        if (empty($validItems) && empty($errors)) {
            $errors[] = trans('items_added_error');
        }

        if (empty($errors)) {
            try {
                $db->beginTransaction();

                // Calculate totals
                $subtotal = array_sum(array_column($validItems, 'subtotal'));
                $totalProfit = array_sum(array_column($validItems, 'profit'));
                $totalCost = array_sum(array_map(function ($item) {
                    return $item['cost_price'] * $item['quantity'];
                }, $validItems));

                $totalAmount = $subtotal - $discount;
                $totalProfit = $totalProfit - $discount; // Discount reduces profit

                $paidAmount = 0;
                $remainingAmount = $totalAmount;

                $invoiceTransactionId = null;
                $paymentTransactionId = null;

                // Handle Payment Amounts
                if ($paymentMethod === 'cash') {
                    $paidAmount = $totalAmount;
                    $remainingAmount = 0;
                } elseif ($paymentMethod === 'credit') {
                    $paidAmount = (float) post('paid_amount', 0);
                    $remainingAmount = $totalAmount - $paidAmount;
                }

                // Handle Customer (Auto-create or Find)
                $customerId = null;
                if ($customerName) {
                    $stmt = $db->prepare("SELECT id, balance FROM customers WHERE name = :name");
                    $stmt->execute(['name' => $customerName]);
                    $customer = $stmt->fetch();

                    if ($customer) {
                        $customerId = $customer['id'];
                    } else {
                        // Auto-create new customer
                        $stmt = $db->prepare("INSERT INTO customers (name, phone, address, balance) VALUES (:name, :phone, :address, 0)");
                        $stmt->execute([
                            'name' => $customerName,
                            'phone' => $customerPhone ?: null,
                            'address' => $customerAddress ?: null
                        ]);
                        $customerId = $db->lastInsertId();
                    }

                    // For Credit invoices: Log full amount as debit, then log down payment as credit
                    // For Cash invoices: No balance change (fully paid)
                    if ($paymentMethod === 'credit' && $customerId) {
                        // First: Add full invoice amount to balance (Debit)
                        $stmt = $db->prepare("UPDATE customers SET balance = balance + :amount WHERE id = :id");
                        $stmt->execute(['amount' => $totalAmount, 'id' => $customerId]);

                        // Get balance after adding invoice
                        $stmt = $db->prepare("SELECT balance FROM customers WHERE id = :id");
                        $stmt->execute(['id' => $customerId]);
                        $balanceAfterInvoice = $stmt->fetchColumn();

                        // Log Invoice Transaction (Debit - Full Amount)
                        $stmt = $db->prepare("
                            INSERT INTO customer_transactions (
                                customer_id, transaction_type, amount, balance_after, 
                                reference_id, notes, created_by
                            ) VALUES (
                                :customer_id, 'invoice', :amount, :balance_after,
                                :reference_id, :notes, :created_by
                            )
                        ");
                        $stmt->execute([
                            'customer_id' => $customerId,
                            'amount' => $totalAmount,
                            'balance_after' => $balanceAfterInvoice,
                            'reference_id' => null, // Will be updated after invoice creation
                            'notes' => trans('invoice') . ' - ' . trans('debit'),
                            'created_by' => getCurrentUserId()
                        ]);
                        $invoiceTransactionId = $db->lastInsertId();

                        // If there's a down payment, log it as credit and subtract from balance
                        if ($paidAmount > 0) {
                            // Subtract down payment from balance
                            $stmt = $db->prepare("UPDATE customers SET balance = balance - :amount WHERE id = :id");
                            $stmt->execute(['amount' => $paidAmount, 'id' => $customerId]);

                            // Get balance after down payment
                            $stmt = $db->prepare("SELECT balance FROM customers WHERE id = :id");
                            $stmt->execute(['id' => $customerId]);
                            $balanceAfterPayment = $stmt->fetchColumn();

                            // Log Down Payment Transaction (Credit)
                            $stmt = $db->prepare("
                                INSERT INTO customer_transactions (
                                    customer_id, transaction_type, amount, balance_after, 
                                    reference_id, notes, created_by
                                ) VALUES (
                                    :customer_id, 'payment', :amount, :balance_after,
                                    :reference_id, :notes, :created_by
                                )
                            ");
                            $stmt->execute([
                                'customer_id' => $customerId,
                                'amount' => -$paidAmount, // Negative for credit
                                'balance_after' => $balanceAfterPayment,
                                'reference_id' => null,
                                'notes' => trans('paid_amount') . ' (' . trans('partial_payment') . ')',
                                'created_by' => getCurrentUserId()
                            ]);
                            $paymentTransactionId = $db->lastInsertId();
                        }
                    }
                }

                // Generate invoice number
                $invoiceNumber = generateInvoiceNumber($db);

                // Create invoice
                $stmt = $db->prepare("
                    INSERT INTO invoices (
                        invoice_number, customer_id, customer_name, customer_phone, customer_address,
                        subtotal, discount, total_amount, paid_amount, remaining_amount,
                        total_cost, total_profit, payment_method, notes, created_by
                    ) VALUES (
                        :invoice_number, :customer_id, :customer_name, :customer_phone, :customer_address,
                        :subtotal, :discount, :total_amount, :paid_amount, :remaining_amount,
                        :total_cost, :total_profit, :payment_method, :notes, :created_by
                    )
                ");

                $stmt->execute([
                    'invoice_number' => $invoiceNumber,
                    'customer_id' => $customerId,
                    'customer_name' => $customerName ?: null,
                    'customer_phone' => $customerPhone ?: null,
                    'customer_address' => $customerAddress ?: null,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'total_amount' => $totalAmount,
                    'paid_amount' => $paidAmount,
                    'remaining_amount' => $remainingAmount,
                    'total_cost' => $totalCost,
                    'total_profit' => $totalProfit,
                    'payment_method' => $paymentMethod,
                    'notes' => $notes ?: null,
                    'created_by' => getCurrentUserId()
                ]);

                $invoiceId = $db->lastInsertId();

                // Add invoice items and update stock
                foreach ($validItems as $item) {
                    // Insert invoice item
                    $stmt = $db->prepare("
                        INSERT INTO invoice_items (
                            invoice_id, product_id, product_name, quantity,
                            unit_price, cost_price, subtotal, profit
                        ) VALUES (
                            :invoice_id, :product_id, :product_name, :quantity,
                            :unit_price, :cost_price, :subtotal, :profit
                        )
                    ");

                    $stmt->execute([
                        'invoice_id' => $invoiceId,
                        'product_id' => $item['product_id'],
                        'product_name' => $item['product_name'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'cost_price' => $item['cost_price'],
                        'subtotal' => $item['subtotal'],
                        'profit' => $item['profit']
                    ]);

                    // Update product stock
                    $stmt = $db->prepare("SELECT quantity FROM products WHERE id = :id");
                    $stmt->execute(['id' => $item['product_id']]);
                    $currentQty = $stmt->fetch()['quantity'];

                    $newQty = $currentQty - $item['quantity'];

                    $stmt = $db->prepare("UPDATE products SET quantity = :quantity WHERE id = :id");
                    $stmt->execute([
                        'quantity' => $newQty,
                        'id' => $item['product_id']
                    ]);

                    // Log inventory movement
                    $stmt = $db->prepare("
                        INSERT INTO inventory_movements (
                            product_id, movement_type, quantity,
                            quantity_before, quantity_after,
                            reference_type, reference_id, notes, created_by
                        ) VALUES (
                            :product_id, 'out', :quantity,
                            :quantity_before, :quantity_after,
                            'sale', :reference_id, :notes, :created_by
                        )
                    ");

                    $stmt->execute([
                        'product_id' => $item['product_id'],
                        'quantity' => $item['quantity'],
                        'quantity_before' => $currentQty,
                        'quantity_after' => $newQty,
                        'reference_id' => $invoiceId,
                        'notes' => "Sale Invoice {$invoiceNumber}",
                        'created_by' => getCurrentUserId()
                    ]);
                }

                // Update transaction references
                if ($invoiceTransactionId) {
                    $stmt = $db->prepare("UPDATE customer_transactions SET reference_id = :invoice_id WHERE id = :id");
                    $stmt->execute(['invoice_id' => $invoiceId, 'id' => $invoiceTransactionId]);
                }
                if ($paymentTransactionId) {
                    $stmt = $db->prepare("UPDATE customer_transactions SET reference_id = :invoice_id WHERE id = :id");
                    $stmt->execute(['invoice_id' => $invoiceId, 'id' => $paymentTransactionId]);
                }

                $db->commit();

                setFlashMessage('success', sprintf(trans('invoice_created_success'), $invoiceNumber));
                redirect('/sales/view_invoice.php?id=' . $invoiceId);

            } catch (Exception $e) {
                $db->rollBack();
                error_log("Create Invoice Error: " . $e->getMessage());
                $errors[] = trans('invoice_creation_failed');
            }
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="page-actions">
    <a href="<?php echo url('/sales/invoices.php'); ?>" class="btn btn-secondary">📑
        <?php echo trans('view_all_invoices'); ?></a>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?php echo escape($error); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" id="invoiceForm" class="invoice-form">
    <?php echo csrfField(); ?>

    <div class="invoice-grid">
        <!-- Customer Info -->
        <div class="card">
            <div class="card-header">
                <h3>👤 <?php echo trans('customer_info'); ?> (<?php echo trans('optional'); ?>)</h3>
            </div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group" style="flex: 2;">
                        <label for="customer_search"><?php echo trans('customer_name'); ?></label>
                        <div class="customer-select-wrapper">
                            <input type="text" id="customer_search"
                                placeholder="<?php echo trans('search_customer'); ?>..." autocomplete="off"
                                onfocus="showCustomerDropdown()" oninput="filterCustomers()">
                            <input type="hidden" id="customer_id" name="customer_id" value="">
                            <input type="hidden" id="customer_name" name="customer_name" value="">
                            <div id="customer_dropdown" class="customer-dropdown">
                                <div class="customer-option new-customer" onclick="selectNewCustomer()">
                                    ➕ <?php echo trans('new_customer'); ?>
                                </div>
                                <?php foreach ($customers as $c): ?>
                                    <div class="customer-option" data-id="<?php echo $c['id']; ?>"
                                        data-name="<?php echo escape($c['name']); ?>"
                                        data-phone="<?php echo escape($c['phone']); ?>"
                                        data-address="<?php echo escape($c['address']); ?>"
                                        data-balance="<?php echo $c['balance']; ?>" onclick="selectCustomer(this)">
                                        <div class="customer-name"><?php echo escape($c['name']); ?></div>
                                        <div class="customer-meta">
                                            <?php if ($c['phone']): ?>
                                                <span>📞 <?php echo escape($c['phone']); ?></span>
                                            <?php endif; ?>
                                            <?php if ($c['balance'] != 0): ?>
                                                <span class="<?php echo $c['balance'] > 0 ? 'text-danger' : 'text-success'; ?>">
                                                    💰 <?php echo number_format(abs($c['balance']), 2); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <small id="selected_customer_info" class="text-muted"></small>
                    </div>
                    <div class="form-group">
                        <label for="customer_phone"><?php echo trans('customer_phone'); ?></label>
                        <input type="tel" id="customer_phone" name="customer_phone">
                    </div>
                </div>
                <div class="form-group">
                    <label for="customer_address"><?php echo trans('customer_address'); ?></label>
                    <input type="text" id="customer_address" name="customer_address">
                </div>
            </div>
        </div>

        <!-- Invoice Items -->
        <div class="card invoice-items-card">
            <div class="card-header">
                <h3>📦 <?php echo trans('invoice_items'); ?></h3>
                <button type="button" class="btn btn-success btn-sm" onclick="addInvoiceItem()">
                    ➕ <?php echo trans('add_item'); ?>
                </button>
            </div>
            <div class="card-body">
                <table class="table" id="invoiceItemsTable">
                    <thead>
                        <tr>
                            <th style="width: 40%;"><?php echo trans('product'); ?></th>
                            <th style="width: 15%;"><?php echo trans('stock'); ?></th>
                            <th style="width: 15%;"><?php echo trans('quantity'); ?></th>
                            <th style="width: 15%;"><?php echo trans('unit_price'); ?></th>
                            <th style="width: 15%;"><?php echo trans('subtotal'); ?></th>
                            <th style="width: 5%;"></th>
                        </tr>
                    </thead>
                    <tbody id="invoiceItems">
                        <!-- Items added dynamically -->
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="text-right"><strong><?php echo trans('subtotal'); ?>:</strong></td>
                            <td colspan="2"><span id="subtotalDisplay">0.00 <?php echo trans('currency'); ?></span></td>
                        </tr>
                        <tr>
                            <td colspan="4" class="text-right"><strong><?php echo trans('discount'); ?>:</strong></td>
                            <td colspan="2">
                                <input type="number" name="discount" id="discount" value="0" min="0" step="0.01"
                                    class="form-control-sm" onchange="calculateTotals()">
                            </td>
                        </tr>
                        <tr class="total-row">
                            <td colspan="4" class="text-right"><strong><?php echo trans('total'); ?>:</strong></td>
                            <td colspan="2"><strong id="totalDisplay">0.00 <?php echo trans('currency'); ?></strong>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Payment & Notes -->
        <div class="card">
            <div class="card-header">
                <h3>💳 <?php echo trans('payment'); ?></h3>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label><?php echo trans('payment_method'); ?> *</label>
                    <div class="radio-group">
                        <label class="radio-label">
                            <input type="radio" name="payment_method" value="cash" checked
                                onchange="togglePaidAmount()">
                            <span>💵 <?php echo trans('cash'); ?></span>
                        </label>
                        <label class="radio-label">
                            <input type="radio" name="payment_method" value="credit" onchange="togglePaidAmount()">
                            <span>💳 <?php echo trans('credit'); ?></span>
                        </label>
                    </div>
                </div>

                <div class="form-group" id="paidAmountGroup" style="display: none;">
                    <label><?php echo trans('paid_amount'); ?></label>
                    <input type="number" name="paid_amount" id="paid_amount" class="form-control" min="0" step="0.01"
                        placeholder="0.00">
                    <small class="text-muted"><?php echo trans('remaining_amount'); ?>: <span
                            id="remainingAmountDisplay">0.00</span></small>
                </div>

                <div class="form-group">
                    <label for="notes"><?php echo trans('notes'); ?></label>
                    <textarea id="notes" name="notes" rows="2"></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-lg">🧾 <?php echo trans('create_invoice'); ?></button>
        <a href="<?php echo url('/sales/invoices.php'); ?>"
            class="btn btn-secondary btn-lg"><?php echo trans('cancel'); ?></a>
    </div>
</form>

<!-- Products data for JavaScript -->
<script>
    const products = <?php echo json_encode($products); ?>;
    const TRANS = {
        selectProduct: "<?php echo trans('select_product'); ?>",
        currency: "<?php echo trans('currency'); ?>",
        balance: "<?php echo trans('balance'); ?>",
        debit: "<?php echo trans('debit'); ?>",
        credit: "<?php echo trans('credit'); ?>",
        new_customer: "<?php echo trans('new_customer'); ?>"
    };
    let itemIndex = 0;

    function addInvoiceItem(productId = null) {
        const tbody = document.getElementById('invoiceItems');
        const row = document.createElement('tr');
        row.id = 'item-row-' + itemIndex;

        row.innerHTML = `
        <td>
            <select name="item_product_id[]" class="form-control product-select" 
                    onchange="updateProductInfo(this, ${itemIndex})" required>
                <option value="">-- ${TRANS.selectProduct} --</option>
                ${products.map(p => `
                    <option value="${p.id}" 
                            data-stock="${p.quantity}" 
                            data-price="${p.sale_price}"
                            ${productId == p.id ? 'selected' : ''}>
                        ${escapeHtml(p.name)} (${p.product_type})
                    </option>
                `).join('')}
            </select>
        </td>
        <td class="available-stock" id="stock-${itemIndex}">-</td>
        <td>
            <input type="number" name="item_quantity[]" id="qty-${itemIndex}" 
                   class="form-control quantity-input" min="1" value="1"
                   onchange="calculateTotals()" required>
        </td>
        <td id="price-${itemIndex}">-</td>
        <td id="subtotal-${itemIndex}">-</td>
        <td>
            <button type="button" class="btn btn-sm btn-danger" onclick="removeInvoiceItem(${itemIndex})">
                🗑️
            </button>
        </td>
    `;

        tbody.appendChild(row);

        if (productId) {
            updateProductInfo(row.querySelector('.product-select'), itemIndex);
        }

        itemIndex++;
    }

    function removeInvoiceItem(index) {
        const row = document.getElementById('item-row-' + index);
        if (row) {
            row.remove();
            calculateTotals();
        }
    }

    function updateProductInfo(select, index) {
        const option = select.options[select.selectedIndex];
        const stock = option.dataset.stock || 0;
        const price = parseFloat(option.dataset.price) || 0;

        document.getElementById('stock-' + index).textContent = stock;
        document.getElementById('price-' + index).textContent = price.toFixed(2) + ' ' + TRANS.currency;

        // Set max quantity
        document.getElementById('qty-' + index).max = stock;

        calculateTotals();
    }

    function calculateTotals() {
        let subtotal = 0;

        document.querySelectorAll('#invoiceItems tr').forEach((row, i) => {
            const select = row.querySelector('.product-select');
            const qtyInput = row.querySelector('.quantity-input');
            const subtotalCell = row.querySelector('[id^="subtotal-"]');

            if (select && qtyInput && select.value) {
                const option = select.options[select.selectedIndex];
                const price = parseFloat(option.dataset.price) || 0;
                const qty = parseInt(qtyInput.value) || 0;
                const itemSubtotal = price * qty;

                subtotalCell.textContent = itemSubtotal.toFixed(2) + ' ' + TRANS.currency;
                subtotal += itemSubtotal;
            }
        });

        const discount = parseFloat(document.getElementById('discount').value) || 0;
        const total = Math.max(0, subtotal - discount);

        document.getElementById('subtotalDisplay').textContent = subtotal.toFixed(2) + ' ' + TRANS.currency;
        document.getElementById('totalDisplay').textContent = total.toFixed(2) + ' ' + TRANS.currency;

        // Update Remaining Amount if Credit
        const paymentMethod = document.querySelector('input[name="payment_method"]:checked').value;
        if (paymentMethod === 'credit') {
            const paidInput = document.getElementById('paid_amount');
            const paid = parseFloat(paidInput.value) || 0;
            const remaining = Math.max(0, total - paid);
            document.getElementById('remainingAmountDisplay').textContent = remaining.toFixed(2) + ' ' + TRANS.currency;
        }
    }

    // Add listener to paid amount input
    document.getElementById('paid_amount').addEventListener('input', calculateTotals);

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function togglePaidAmount() {
        const paymentMethod = document.querySelector('input[name="payment_method"]:checked').value;
        const paidGroup = document.getElementById('paidAmountGroup');
        const paidInput = document.getElementById('paid_amount');

        if (paymentMethod === 'credit') {
            paidGroup.style.display = 'block';
            paidInput.value = ''; // Default to empty or 0
        } else {
            paidGroup.style.display = 'none';
        }
        calculateTotals(); // Re-calculate to update remaining if needed
    }

    // ================== Customer Dropdown Functions ==================
    function showCustomerDropdown() {
        document.getElementById('customer_dropdown').style.display = 'block';
    }

    function hideCustomerDropdown() {
        setTimeout(() => {
            document.getElementById('customer_dropdown').style.display = 'none';
        }, 200);
    }

    function filterCustomers() {
        const search = document.getElementById('customer_search').value.toLowerCase();
        const options = document.querySelectorAll('#customer_dropdown .customer-option:not(.new-customer)');

        options.forEach(option => {
            const name = option.dataset.name.toLowerCase();
            const phone = option.dataset.phone ? option.dataset.phone.toLowerCase() : '';
            if (name.includes(search) || phone.includes(search)) {
                option.style.display = 'block';
            } else {
                option.style.display = 'none';
            }
        });
    }

    function selectCustomer(element) {
        const id = element.dataset.id;
        const name = element.dataset.name;
        const phone = element.dataset.phone;
        const address = element.dataset.address;
        const balance = parseFloat(element.dataset.balance) || 0;

        document.getElementById('customer_id').value = id;
        document.getElementById('customer_name').value = name;
        document.getElementById('customer_search').value = name;
        document.getElementById('customer_phone').value = phone;
        document.getElementById('customer_address').value = address;

        // Show balance info
        let balanceText = '';
        if (balance > 0) {
            balanceText = '⚠️ ' + TRANS.balance + ': ' + balance.toFixed(2) + ' (' + TRANS.debit + ')';
        } else if (balance < 0) {
            balanceText = '✅ ' + TRANS.balance + ': ' + Math.abs(balance).toFixed(2) + ' (' + TRANS.credit + ')';
        }
        document.getElementById('selected_customer_info').innerHTML = balanceText;

        hideCustomerDropdown();
    }

    function selectNewCustomer() {
        document.getElementById('customer_id').value = '';
        document.getElementById('customer_name').value = document.getElementById('customer_search').value;
        document.getElementById('customer_phone').value = '';
        document.getElementById('customer_address').value = '';
        document.getElementById('selected_customer_info').innerHTML = '➕ ' + TRANS.new_customer;
        hideCustomerDropdown();
    }

    // Close dropdown when clicking outside
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.customer-select-wrapper')) {
            document.getElementById('customer_dropdown').style.display = 'none';
        }
    });

    // Update hidden customer_name when search changes (for new customers)
    document.getElementById('customer_search').addEventListener('blur', function () {
        if (!document.getElementById('customer_id').value) {
            document.getElementById('customer_name').value = this.value;
        }
    });

    // Add first item row on load
    addInvoiceItem();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>