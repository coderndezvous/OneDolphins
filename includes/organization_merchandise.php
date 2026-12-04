<?php
// Organization merchandise uses the existing marketplace tables and image storage.
require_once __DIR__.'/product_images.php';
require_once __DIR__.'/reservations.php';

function orgMerchVersion(array $p): string {
    $fields = ['id','seller_id','organization_id','category','name','description','price','quantity','image','item_condition','status','archived_at','updated_at','reviewed_by','reviewed_at','decline_reason'];
    $v=[]; foreach ($fields as $key) $v[$key] = $p[$key] ?? null;
    return hash('sha256', serialize($v));
}
function orgMerchInput(): array {
    $name=orgPost('name'); $description=orgPost('description'); $price=orgPost('price');
    $quantity=filter_var(orgPost('quantity'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>9999]]);
    $condition=orgPost('item_condition');
    if ($name==='' || mb_strlen($name,'UTF-8')>150) throw new DomainException('Enter a product name of up to 150 characters.');
    if ($description==='' || mb_strlen($description,'UTF-8')>5000) throw new DomainException('Enter a description of up to 5,000 characters.');
    if (!preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $price) || (float)$price<=0) throw new DomainException('Enter a positive price with up to two decimal places.');
    if ($quantity===false) throw new DomainException('Available stock must be a whole number from 0 to 9,999.');
    if (!in_array($condition,['New','Like New','Good','Fair'],true)) throw new DomainException('Choose a valid item condition.');
    return [$name,$description,$price,$quantity,$condition];
}
function orgMerchHandle(PDO $pdo,int $org,int $actor): string {
    $action=orgPost('action');
    if (!in_array($action,['merch_save','merch_archive','merch_restore'],true)) throw new DomainException('Invalid merchandise action.');
    $rawId=$_POST['id']??''; $id=orgId($rawId);
    if (($rawId!=='' && !$id) || ($action!=='merch_save' && !$id)) throw new DomainException('Invalid product reference.');
    $data=$action==='merch_save' ? orgMerchInput() : null;
    $newImage=null; $oldImage=null;
    try {
        $pdo->beginTransaction();
        // Match the existing reservation/admin lock order: product first, then organization.
        $old=$id ? orgQuery($pdo,"SELECT * FROM marketplace_products WHERE id=? AND organization_id=? AND category='Organization Merchandise' FOR UPDATE",[$id,$org])->fetch() : false;
        if ($id && (!$old || !hash_equals(orgMerchVersion($old),orgPost('version')))) throw new DomainException('Product not found or changed. Reload the page and try again.');
        if (!orgQuery($pdo,'SELECT id FROM organizations WHERE id=? AND archived_at IS NULL FOR UPDATE',[$org])->fetchColumn()) throw new DomainException('Organization is unavailable.');
        $role=orgQuery($pdo,"SELECT o.officer_role FROM organization_officers o JOIN users u ON u.id=o.user_id WHERE o.organization_id=? AND o.user_id=? AND u.role IN ('student','admin') AND o.officer_role IN ('president','officer') FOR UPDATE",[$org,$actor])->fetchColumn();
        if (!$role) throw new DomainException('Your organization access was removed.');
        if ($old && $old['status']!=='approved') throw new DomainException('This listing is not approved. Contact a main administrator.');
        if ($old && in_array($action,['merch_save','merch_archive'],true)) ensureNoActiveReservations($pdo,$id);
        if ($action==='merch_save') {
            if ($old && $old['archived_at']!==null) throw new DomainException('Restore this listing before editing it.');
            [$name,$description,$price,$quantity,$condition]=$data;
            $oldImage=$old['image']??null;
            $newImage=storeProductImage();
            $image=$newImage??$oldImage;
            if ($old) {
                orgQuery($pdo,"UPDATE marketplace_products SET name=?,description=?,price=?,quantity=?,item_condition=?,image=? WHERE id=? AND organization_id=? AND category='Organization Merchandise'",[$name,$description,$price,$quantity,$condition,$image,$id,$org]);
            } else {
                // Trusted organization officers publish official merchandise directly. Central admin can still manage it.
                orgQuery($pdo,"INSERT INTO marketplace_products (seller_id,organization_id,name,description,category,price,quantity,item_condition,image,status,reviewed_by,reviewed_at) VALUES (?,?,?,?,'Organization Merchandise',?,?,?,?,'approved',?,NOW())",[$actor,$org,$name,$description,$price,$quantity,$condition,$image,$actor]);
                $id=(int)$pdo->lastInsertId();
            }
            orgAudit($pdo,$org,$actor,$old?'org.merchandise_update':'org.merchandise_create','marketplace_product',$id,['name'=>$name,'price'=>$price,'quantity'=>$quantity]);
            $message=$old?'Merchandise updated.':'Merchandise published to the Student Marketplace.';
        } else {
            $archive=$action==='merch_archive';
            if ($archive===($old['archived_at']!==null)) throw new DomainException('This listing already has that visibility status.');
            $sql=$archive?"UPDATE marketplace_products SET archived_at=NOW() WHERE id=? AND organization_id=? AND category='Organization Merchandise'":"UPDATE marketplace_products SET archived_at=NULL WHERE id=? AND organization_id=? AND category='Organization Merchandise'";
            orgQuery($pdo,$sql,[$id,$org]);
            orgAudit($pdo,$org,$actor,$archive?'org.merchandise_archive':'org.merchandise_restore','marketplace_product',$id,['name'=>$old['name']]);
            $message=$archive?'Listing archived and hidden from students.':'Listing restored to the Student Marketplace.';
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        deleteProductImage($newImage);
        throw $ex;
    }
    if ($newImage!==null && $newImage!==$oldImage) deleteProductImage($oldImage);
    return $message;
}
function orgMerchFields(array $p=[]): void { ?>
    <div class="od-merch-fields">
        <label class="od-merch-wide">Product name<input name="name" maxlength="150" required placeholder="e.g. Computer Society shirt" value="<?= orgEscape($p['name']??'') ?>"></label>
        <label>Price (₱)<input type="number" name="price" min="0.01" max="99999999.99" step="0.01" required value="<?= orgEscape($p['price']??'') ?>" placeholder="0.00"></label>
        <label>Available stock<input type="number" name="quantity" min="0" max="9999" step="1" required value="<?= orgEscape($p['quantity']??1) ?>"></label>
        <label class="od-merch-wide">Item condition<select name="item_condition"><?php foreach(['New','Like New','Good','Fair'] as $c): ?><option <?= ($p['item_condition']??'New')===$c?'selected':'' ?>><?= orgEscape($c) ?></option><?php endforeach; ?></select></label>
        <label class="od-merch-wide">Description<textarea name="description" maxlength="5000" rows="4" required placeholder="Describe the item, sizes, and collection details."><?= orgEscape($p['description']??'') ?></textarea></label>
        <label class="od-merch-wide od-merch-upload">Product photo<input type="file" name="image" accept="image/png,image/jpeg"><small>PNG or JPG · up to 2 MB and 2048 × 2048 pixels. <?= $p?'Leave empty to keep the existing photo.':'Optional, but recommended.' ?></small></label>
    </div>
<?php }
