<?php
// The sidebar link "My orders" in includes/header.php points here.
// Track A built this content as my-orders.php, so send visitors there.
header('Location: my-orders.php', true, 302);
exit;
