<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_role('owner');
$title = 'My listings';
$search = get('q');
$status = get('status');
if (!in_array($status, ['pending', 'approved', 'rejected'], true)) $status = '';

$where = 'd.owner_id=? AND d.deleted_at IS NULL';
$params = [$user['id']];
if ($search !== '') { $where .= ' AND d.name LIKE ?'; $params[] = '%' . $search . '%'; }
if ($status !== '') { $where .= ' AND d.status=?'; $params[] = $status; }
$total = (int)scalar('SELECT COUNT(*) FROM dormitories d WHERE ' . $where, $params);
$listings = rows(listing_select() . ' WHERE ' . $where . ' ORDER BY d.id DESC LIMIT 10 OFFSET ' . ((page_number() - 1) * 10), $params);
$filtered = $search !== '' || $status !== '';

require ROOT . '/includes/dashboard-start.php';
?>
<form class="panel owner-listings-toolbar" method="get" role="search" aria-label="Filter my listings">
    <div class="form-field">
        <label for="q">Search listings</label>
        <div class="input-icon">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input class="form-control" id="q" name="q" type="search" value="<?= e($search) ?>" placeholder="e.g., Sunroom Student Living">
        </div>
    </div>
    <?php select_field('Review status', 'status', [
        ['id' => 'pending', 'name' => 'Pending'],
        ['id' => 'approved', 'name' => 'Approved'],
        ['id' => 'rejected', 'name' => 'Rejected'],
    ], $status, empty: 'All statuses'); ?>
    <div class="owner-listing-controls">
        <button class="btn btn-outline-primary" type="submit">Filter</button>
        <?php if ($filtered): ?>
            <a class="btn btn-outline-primary" href="<?= url('owner/listings.php') ?>">Clear filters</a>
        <?php endif; ?>
    </div>
    <a class="btn btn-primary" href="<?= url('owner/add-listing.php') ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add a listing</a>
</form>

<?php if ($listings): ?>
    <p class="owner-listings-count"><?= number_format($total) ?> <?= $total === 1 ? 'listing' : 'listings' ?></p>
    <div class="panel table-panel owner-listings-results">
        <table class="table owner-listings-table" role="table">
            <caption class="visually-hidden">Your dormitory listings</caption>
            <thead class="owner-listings-head" role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Dormitory</th>
                    <th scope="col" role="columnheader">Monthly rent</th>
                    <th scope="col" role="columnheader">Available slots</th>
                    <th scope="col" role="columnheader">Review status</th>
                    <th scope="col" role="columnheader">Visibility</th>
                    <th scope="col" role="columnheader">Actions</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                <?php foreach ($listings as $d): $public = is_public($d); ?>
                    <tr role="row">
                        <th class="owner-listing-name" scope="row" role="rowheader">
                            <?= e($d['name']) ?>
                            <small class="d-block"><?= e($d['location']) ?></small>
                        </th>
                        <td role="cell">
                            <span class="owner-listing-label" aria-hidden="true">Monthly rent</span>
                            <?= money($d['monthly_rent']) ?>
                        </td>
                        <td role="cell">
                            <span class="owner-listing-label" aria-hidden="true">Available slots</span>
                            <?= (int)$d['available_slots'] ?> of <?= (int)$d['capacity'] ?>
                        </td>
                        <td role="cell">
                            <span class="owner-listing-label" aria-hidden="true">Review status</span>
                            <span class="status-badge <?= e($d['status']) ?>"><?= e(ucfirst($d['status'])) ?></span>
                            <?php if ($d['rejection_reason']): ?>
                                <small class="d-block text-danger"><?= e($d['rejection_reason']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td role="cell">
                            <span class="owner-listing-label" aria-hidden="true">Visibility</span>
                            <span class="owner-listing-visibility<?= $public ? ' is-public' : '' ?>">
                                <i class="bi <?= $public ? 'bi-eye' : 'bi-eye-slash' ?>" aria-hidden="true"></i>
                                <?= $public ? 'Public' : 'Hidden' ?>
                            </span>
                        </td>
                        <td class="owner-listing-action-cell" role="cell">
                            <div class="owner-listing-controls">
                                <a class="btn btn-sm btn-outline-primary" href="<?= url('owner/edit-listing.php?id=' . (int)$d['id']) ?>" aria-label="Edit <?= e($d['name']) ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Edit</a>
                                <a class="btn btn-sm btn-outline-primary" href="<?= url('dorm-details.php?id=' . (int)$d['id']) ?>" aria-label="Preview <?= e($d['name']) ?>"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Preview</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else: ?>
    <div class="panel owner-listings-empty">
        <h2><?= $total > 0 ? 'No listings on this page' : ($filtered ? 'No listings match your filters' : 'No listings yet') ?></h2>
    </div>
<?php endif; ?>
<?php paginate($total, 10); require ROOT . '/includes/dashboard-end.php'; ?>
