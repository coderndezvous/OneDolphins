<?php
// Compatibility for old bookmarks: the only administrative login is admin/login.php.
header('Cache-Control: no-store, private');
header('Location: /OneDolphins/admin/login.php', true, 303);
exit;
