<?php
/**
 * Customer List Page
 * 
 * Displays all customers with their contact info and balance.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('customer_list');

// Filters
$search = $_GET['search'] ?? '';

// Build Query
$query = "SELECT * FROM customers WHERE 1=1";
$params = [];

if ($search) {
    $query .= " AND (name LIKE :search1 OR phone LIKE :search2)";
    $params['search1'] = "%$search%";
    $params['search2'] = "%$search%";
}

$query .= " ORDER BY name ASC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$customers = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h2>👥 <?php echo trans('customer_list'); ?></h2>
    <a href="<?php echo url('/customers/add.php'); ?>" class="btn btn-primary">
        ➕ <?php echo trans('add_customer'); ?>
    </a>
</div>

<div class="card">
    <div class="card-header">
        <form method="GET" class="filter-form">
            <div class="form-group" style="flex: 1;">
                <input type="text" name="search" value="<?php echo escape($search); ?>"
                    placeholder="<?php echo trans('search'); ?>..." class="form-control">
            </div>
            <button type="submit" class="btn btn-secondary"><?php echo trans('search'); ?></button>
            <?php if ($search): ?>
                <a href="<?php echo url('/customers/list.php'); ?>" class="btn btn-light"><?php echo trans('reset'); ?></a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body">
        <?php if (empty($customers)): ?>
            <div class="alert alert-info"><?php echo trans('no_customers'); ?></div>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th><?php echo trans('name'); ?></th>
                        <th><?php echo trans('customer_phone'); ?></th>
                        <th><?php echo trans('customer_address'); ?></th>
                        <th><?php echo trans('balance'); ?></th>
                        <th><?php echo trans('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($customers as $customer): ?>
                        <tr>
                            <td><?php echo escape($customer['name']); ?></td>
                            <td><?php echo escape($customer['phone']); ?></td>
                            <td><?php echo escape($customer['address']); ?></td>
                            <td>
                                <?php
                                $balance = $customer['balance'];
                                $balanceClass = $balance > 0 ? 'text-danger' : 'text-success';
                                $balanceText = number_format(abs($balance), 2);
                                $balanceType = $balance > 0 ? trans('balance_positive') : ($balance < 0 ? trans('balance_negative') : '-');
                                ?>
                                <span class="<?php echo $balanceClass; ?>" style="font-weight: bold;">
                                    <?php echo $balanceText; ?>
                                </span>
                                <small class="text-muted">(<?php echo $balanceType; ?>)</small>
                            </td>
                            <td>
                                <a href="<?php echo url('/customers/edit.php?id=' . $customer['id']); ?>"
                                    class="btn btn-sm btn-secondary" title="<?php echo trans('edit'); ?>">✏️</a>
                                <a href="<?php echo url('/customers/payment.php?customer_id=' . $customer['id']); ?>"
                                    class="btn btn-sm btn-success" title="<?php echo trans('pay'); ?>">💰</a>
                                <a href="<?php echo url('/customers/history.php?customer_id=' . $customer['id']); ?>"
                                    class="btn btn-sm btn-info" title="<?php echo trans('transaction_history'); ?>">📜</a>
                                <a href="<?php echo url('/customers/delete.php?id=' . $customer['id']); ?>"
                                    class="btn btn-sm btn-danger" title="<?php echo trans('delete'); ?>">🗑️</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>