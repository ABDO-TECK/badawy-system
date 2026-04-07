<?php
/**
 * Supplier List Page
 * 
 * Displays all suppliers with their contact info and balance.
 */

require_once __DIR__ . '/../config/init.php';

requireLogin();

$db = getDB();
$pageTitle = trans('supplier_list');

// Filters
$search = $_GET['search'] ?? '';

// Build Query
$query = "SELECT * FROM suppliers WHERE 1=1";
$params = [];

if ($search) {
    $query .= " AND (name LIKE :search1 OR phone LIKE :search2)";
    $params['search1'] = "%$search%";
    $params['search2'] = "%$search%";
}

$query .= " ORDER BY name ASC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$suppliers = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <h2>🏭 <?php echo trans('supplier_list'); ?></h2>
    <a href="<?php echo url('/suppliers/add.php'); ?>" class="btn btn-primary">
        ➕ <?php echo trans('add_supplier'); ?>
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
                <a href="<?php echo url('/suppliers/list.php'); ?>" class="btn btn-light"><?php echo trans('reset'); ?></a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body">
        <?php if (empty($suppliers)): ?>
            <div class="alert alert-info"><?php echo trans('no_suppliers'); ?></div>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th><?php echo trans('name'); ?></th>
                        <th><?php echo trans('supplier_phone'); ?></th>
                        <th><?php echo trans('supplier_address'); ?></th>
                        <th><?php echo trans('balance'); ?></th>
                        <th><?php echo trans('actions'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($suppliers as $supplier): ?>
                        <tr>
                            <td><?php echo escape($supplier['name']); ?></td>
                            <td><?php echo escape($supplier['phone']); ?></td>
                            <td><?php echo escape($supplier['address']); ?></td>
                            <td>
                                <?php
                                $balance = $supplier['balance'];
                                $balanceClass = $balance > 0 ? 'text-danger' : ($balance < 0 ? 'text-success' : '');
                                $balanceText = number_format(abs($balance), 2);
                                $balanceType = $balance > 0 ? trans('we_owe_supplier') : ($balance < 0 ? trans('supplier_owes_us') : '-');
                                ?>
                                <span class="<?php echo $balanceClass; ?>" style="font-weight: bold;">
                                    <?php echo $balanceText; ?>
                                </span>
                                <small class="text-muted">(<?php echo $balanceType; ?>)</small>
                            </td>
                            <td>
                                <a href="<?php echo url('/suppliers/edit.php?id=' . $supplier['id']); ?>"
                                    class="btn btn-sm btn-secondary" title="<?php echo trans('edit'); ?>">✏️</a>
                                <a href="<?php echo url('/suppliers/payment.php?supplier_id=' . $supplier['id']); ?>"
                                    class="btn btn-sm btn-success" title="<?php echo trans('pay_supplier'); ?>">💰</a>
                                <a href="<?php echo url('/suppliers/history.php?supplier_id=' . $supplier['id']); ?>"
                                    class="btn btn-sm btn-info" title="<?php echo trans('transaction_history'); ?>">📜</a>
                                <a href="<?php echo url('/suppliers/delete.php?id=' . $supplier['id']); ?>"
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