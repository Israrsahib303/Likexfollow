<?php
// All legacy catalog links now use the same pricing, branding and product details.
require_once __DIR__.'/includes/helpers.php';
header('Location: '.lfBase('products.php'),true,302);
exit;
