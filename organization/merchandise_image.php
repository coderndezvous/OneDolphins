<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/../includes/product_images.php';
$id=orgId($_GET['id']??null);
if (!$id) { http_response_code(404); exit; }
$product=orgQuery($pdo,"SELECT image FROM marketplace_products WHERE id=? AND organization_id=? AND category='Organization Merchandise'",[$id,$org])->fetch();
if (!$product || !validProductImageName($product['image'])) { http_response_code(404); exit; }
$path=productImageDirectory().'/'.$product['image'];
$stream=is_file($path)?@fopen($path,'rb'):false;
if (!$stream) { http_response_code(404); exit; }
session_write_close();
header('Content-Type: '.(str_ends_with($product['image'],'.png')?'image/png':'image/jpeg'));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
fpassthru($stream); fclose($stream);
