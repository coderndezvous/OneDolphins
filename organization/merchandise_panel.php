<?php
// This view is included only by the authenticated organization index.
if (!isset($pdo,$org,$orgAccess,$orgUser) || !function_exists('orgTokenField')) { http_response_code(404); exit; }
$merch=orgQuery($pdo,"SELECT p.*, (SELECT COUNT(*) FROM marketplace_reservations r WHERE r.product_id=p.id AND r.status IN ('pending','confirmed')) AS active_reservations FROM marketplace_products p WHERE p.organization_id=? AND p.category='Organization Merchandise' ORDER BY p.archived_at IS NOT NULL,p.created_at DESC,p.id DESC",[$org])->fetchAll();
$published=array_filter($merch,fn($p)=>$p['archived_at']===null && $p['status']==='approved');
$archived=array_filter($merch,fn($p)=>$p['archived_at']!==null);
$stock=array_sum(array_map(fn($p)=>(int)$p['quantity'],$published));
?>
<div class="od-merch">
    <div class="org-stat-grid od-merch-stats">
        <div class="org-stat">Published listings<strong><?= count($published) ?></strong><small>Visible in Marketplace</small></div>
        <div class="org-stat">Available units<strong><?= $stock ?></strong><small>Stock across published listings</small></div>
        <div class="org-stat">Archived listings<strong><?= count($archived) ?></strong><small>Hidden from students</small></div>
    </div>
    <section class="admin-section od-merch-section">
        <div class="od-merch-heading"><div><span class="od-merch-kicker">ORGANIZATION STORE</span><h2>Publish merchandise</h2><p>List official merchandise for your organization in the Student Marketplace.</p></div><span class="od-merch-pill">Organization Merchandise</span></div>
        <form method="post" action="index.php?tab=merchandise" enctype="multipart/form-data" class="org-form od-merch-form">
            <?php orgTokenField(); ?><input type="hidden" name="id" value="">
            <?php orgMerchFields(); ?>
            <button type="submit" name="action" value="merch_save" class="admin-primary-btn">+ Publish Merchandise</button>
        </form>
    </section>
    <section class="admin-section od-merch-section">
        <div class="od-merch-heading"><div><h2>My organization's merchandise</h2><p><?= count($merch) ?> listing<?= count($merch)===1?'':'s' ?> · Only products belonging to <?= orgEscape($orgAccess['name']) ?></p></div></div>
        <?php if (!$merch): ?>
            <div class="od-merch-empty"><span aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M4 8h16l1 13H3L4 8Z"/><path d="M8 9V6a4 4 0 0 1 8 0v3"/></svg></span><h3>No merchandise yet</h3><p>Publish your first product using the form above.</p></div>
        <?php else: foreach ($merch as $p): $isArchived=$p['archived_at']!==null; $approved=$p['status']==='approved'; $busy=(int)$p['active_reservations']>0; ?>
            <article class="od-merch-card">
                <div class="od-merch-product">
                    <div class="od-merch-photo"><?php if (productImageUrl($p)): ?><img src="merchandise_image.php?id=<?= (int)$p['id'] ?>&amp;v=<?= orgEscape(rawurlencode((string)$p['updated_at'])) ?>" alt="<?= orgEscape($p['name']) ?>" loading="lazy"><?php else: ?><span>No photo</span><?php endif; ?></div>
                    <div class="od-merch-info"><div class="od-merch-title"><h3><?= orgEscape($p['name']) ?></h3><span class="od-merch-pill <?= !$isArchived&&$approved?'is-live':'' ?>"><?= $isArchived?'Archived':($approved?'Published':orgEscape(ucfirst($p['status']))) ?></span></div><p class="od-merch-description"><?= orgEscape($p['description']) ?></p><div class="od-merch-meta"><strong>₱<?= number_format((float)$p['price'],2) ?></strong><span><?= (int)$p['quantity'] ?> available</span><span><?= orgEscape($p['item_condition']) ?></span></div>
                    <?php if ($busy): ?><p class="od-merch-hint">Active reservations: <?= (int)$p['active_reservations'] ?>. Main administrators must resolve these before you can edit or archive this product.</p><?php elseif (!$approved): ?><p class="od-merch-hint">Contact a main administrator about this listing.</p><?php endif; ?></div>
                </div>
                <?php if ($approved): ?>
                    <div class="od-merch-actions">
                        <?php if (!$isArchived && !$busy): ?><details class="org-detail od-merch-edit"><summary>Edit merchandise</summary><form method="post" action="index.php?tab=merchandise" enctype="multipart/form-data" class="org-form od-merch-form"><?php orgTokenField(); ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="version" value="<?= orgEscape(orgMerchVersion($p)) ?>"><?php orgMerchFields($p); ?><button name="action" value="merch_save" class="admin-primary-btn">Save Changes</button></form></details><?php endif; ?>
                        <?php if ($isArchived || !$busy): ?><form method="post" action="index.php?tab=merchandise" onsubmit="return confirm('<?= $isArchived?'Restore this listing to the Marketplace?':'Archive this listing and hide it from students?' ?>')"><?php orgTokenField(); ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="version" value="<?= orgEscape(orgMerchVersion($p)) ?>"><button name="action" value="<?= $isArchived?'merch_restore':'merch_archive' ?>" class="admin-secondary-btn"><?= $isArchived?'Restore':'Archive' ?></button></form><?php endif; ?>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; endif; ?>
        <p class="od-merch-foot">Reservations continue to be managed in the main Administrator Portal. Archiving hides a product without deleting its order history.</p>
    </section>
</div>
