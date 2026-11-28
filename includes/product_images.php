<?php
// Shared product image storage. Direct HTTP access to this directory is denied.
function productImageDirectory(): string {
    return __DIR__ . "/../assets/uploads/products";
}
function validProductImageName($name): bool {
    return is_string($name) && preg_match('/\A[a-f0-9]{32}\.(png|jpg)\z/', $name) === 1;
}
function productImageUrl(array $product): ?string {
    $name = $product["image"] ?? null;
    if (!validProductImageName($name) || !is_file(productImageDirectory() . "/" . $name)) {
        return null;
    }
    return "/OneDolphins/product_image.php?id=" . (int)$product["id"];
}
function deleteProductImage($name): void {
    if (validProductImageName($name)) {
        $path = productImageDirectory() . "/" . $name;
        if (is_file($path) && !@unlink($path)) { error_log("Could not remove old product image."); }
    }
}
function storeProductImage(): ?string {
    $file = $_FILES["image"] ?? null;
    if ($file === null) { return null; }
    if (!is_array($file) || !is_int($file["error"] ?? null)) {
        throw new DomainException("Invalid image upload.");
    }
    if ($file["error"] === UPLOAD_ERR_NO_FILE) { return null; }
    if ($file["error"] !== UPLOAD_ERR_OK || !is_string($file["tmp_name"] ?? null)
        || !is_uploaded_file($file["tmp_name"])) {
        throw new DomainException("Image upload failed. Check the file size and try again.");
    }
    $tmp = $file["tmp_name"];
    $size = filesize($tmp);
    if ($size === false || $size < 1 || $size > 2 * 1024 * 1024) {
        throw new DomainException("Product image must be no larger than 2 MB.");
    }
    $info = @getimagesize($tmp);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $types = ["image/png" => [IMAGETYPE_PNG, "png"], "image/jpeg" => [IMAGETYPE_JPEG, "jpg"]];
    if (!$info || !isset($types[$mime]) || $info[2] !== $types[$mime][0]) {
        throw new DomainException("Only valid PNG and JPEG images are accepted.");
    }
    if ($info[0] < 1 || $info[1] < 1 || $info[0] > 2048 || $info[1] > 2048) {
        throw new DomainException("Image dimensions must not exceed 2048 × 2048 pixels.");
    }
    if (!extension_loaded("gd")) { throw new DomainException("Enable PHP GD in XAMPP before uploading images."); }
    $directory = productImageDirectory();
    if (!is_dir($directory) || !is_writable($directory) || !is_file($directory . "/.htaccess")) {
        throw new DomainException("The product image storage folder or protection file is missing or not writable.");
    }
    $image = $mime === "image/png" ? @imagecreatefrompng($tmp) : @imagecreatefromjpeg($tmp);
    if ($image === false) { throw new DomainException("The product image could not be decoded."); }
    $name = bin2hex(random_bytes(16)) . "." . $types[$mime][1];
    $path = $directory . "/" . $name;
    $stream = @fopen($path, "xb");
    if (!$stream) { throw new DomainException("Could not save the product image."); }
    $written = false;
    try {
        if ($mime === "image/png") {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $written = @imagepng($image, $stream, 6);
        } else {
            $written = @imagejpeg($image, $stream, 90);
        }
    } finally {
        fclose($stream);
        if (!$written) { @unlink($path); }
    }
    if (!$written || !is_file($path) || filesize($path) < 1) {
        @unlink($path);
        throw new DomainException("Could not write the product image.");
    }
    return $name;
}
